<?php
/**
 * Executes feeds.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Feeds;

use Webkul\SalesforceConnector\Accounts\Account;
use Webkul\SalesforceConnector\Api\Client;
use Webkul\SalesforceConnector\Api\Soql;
use Webkul\SalesforceConnector\Api\Web_To_Lead;
use Webkul\SalesforceConnector\Logs\Notifier;
use Webkul\SalesforceConnector\Sync\Order_Line_Items;
use Webkul\SalesforceConnector\Sync\Order_Notes;

defined( 'ABSPATH' ) || exit;

/**
 * Pipeline for one feed + one record:
 * filters → payload (mapping + links) → `wksfc_sync_data` → duplicate lookup → create/update
 * → object map → line items → entry note → log → `wksfc_after_sync`.
 */
class Feed_Runner {

	/**
	 * Feeds whose records are deleted in Salesforce when an order is trashed (others like Accounts are kept).
	 *
	 * @return string[]
	 */
	private static function deletable_objects_excluded() {
		/**
		 * Objects never deleted when an order is trashed.
		 *
		 * @since 1.0.0
		 * @param string[] $objects SObject names.
		 */
		return (array) apply_filters( 'wksfc_trash_keep_objects', array( 'Account', 'Contact', 'Lead', 'User', 'Product2', 'PricebookEntry' ) );
	}

	/**
	 * Order feeds for an event, dependency-sorted.
	 *
	 * @param \WC_Order $order Order.
	 * @param string    $event Event.
	 * @param array     $opts  manual, feed_ids.
	 * @return Feed[]
	 */
	public function feeds_for_order( \WC_Order $order, $event, array $opts = array() ) {
		$feed_ids = array_map( 'intval', (array) ( $opts['feed_ids'] ?? array() ) );
		if ( $feed_ids ) {
			$feeds = array_filter( array_map( array( wksfc()->feeds(), 'get' ), $feed_ids ) );
		} else {
			$feeds = wksfc()->feeds()->all(
				array(
					'status' => 'active',
					'entity' => 'order',
				)
			);
		}
		$map      = wksfc()->object_map();
		$selected = array();
		foreach ( $feeds as $feed ) {
			if ( ! empty( $opts['manual'] ) || $feed_ids ) {
				$selected[] = $feed;
				continue;
			}
			if ( 'order_updated' === $event ) {
				if ( $map->sf_id( $feed->account_id, $feed->id, $feed->wc_type(), 'order' === $feed->wc_type() ? $order->get_id() : 0 ) || 'order_item' === $feed->wc_type() ) {
					$selected[] = $feed;
				}
				continue;
			}
			if ( 'order_restored' === $event ) {
				if ( array_intersect( $feed->events, array( 'order_created', 'status:' . $order->get_status() ) ) ) {
					$selected[] = $feed;
				}
				continue;
			}
			if ( in_array( $event, $feed->events, true ) ) {
				$selected[] = $feed;
			}
		}

		/**
		 * Filter the feeds that will run for an order event.
		 *
		 * @since 1.0.0
		 * @param Feed[]    $selected Feeds.
		 * @param \WC_Order $order    Order.
		 * @param string    $event    Event.
		 */
		$selected = (array) apply_filters( 'wksfc_feeds_for_order', $selected, $order, $event );
		return $this->sort_by_dependencies( $selected );
	}

	/**
	 * Feeds referenced by others (Account/Contract links) run first.
	 *
	 * @param Feed[] $feeds Feeds.
	 * @return Feed[]
	 */
	public function sort_by_dependencies( array $feeds ) {
		$by_id = array();
		foreach ( $feeds as $feed ) {
			$by_id[ $feed->id ] = $feed;
		}
		$sorted = array();
		$visit  = function ( Feed $feed, $depth = 0 ) use ( &$visit, &$sorted, $by_id ) {
			if ( isset( $sorted[ $feed->id ] ) || $depth > 10 ) {
				return;
			}
			foreach ( array( 'link_account_feed', 'link_contract_feed' ) as $opt ) {
				$dep = (int) $feed->option( $opt, 0 );
				if ( $dep && isset( $by_id[ $dep ] ) ) {
					$visit( $by_id[ $dep ], $depth + 1 );
				}
			}
			/**
			 * Filter extra feed dependencies (ids of feeds that must run before this one).
			 *
			 * @since 1.0.0
			 * @param int[] $deps Feed ids.
			 * @param Feed  $feed Feed.
			 */
			foreach ( (array) apply_filters( 'wksfc_feed_dependencies', array(), $feed ) as $dep ) {
				if ( isset( $by_id[ (int) $dep ] ) ) {
					$visit( $by_id[ (int) $dep ], $depth + 1 );
				}
			}
			$sorted[ $feed->id ] = $feed;
		};
		usort( $feeds, static fn( $a, $b ) => $a->priority <=> $b->priority ?: $a->id <=> $b->id );
		foreach ( $feeds as $feed ) {
			$visit( $feed );
		}
		return array_values( $sorted );
	}

	/**
	 * Run all matching feeds for an order.
	 *
	 * @param \WC_Order $order Order.
	 * @param string    $event Event id.
	 * @param array     $opts  { @type bool $manual, @type bool $force (skip filters), @type int[] $feed_ids }.
	 * @return array[] Results.
	 */
	public function run_for_order( \WC_Order $order, $event, array $opts = array() ) {
		$context = Context::for_order( $order, $event );

		/**
		 * Fires before feeds run for an order event.
		 *
		 * @since 1.0.0
		 * @param \WC_Order $order Order.
		 * @param string    $event Event.
		 * @param Context   $context Context.
		 */
		do_action( 'wksfc_order_event', $order, $event, $context );

		$results = array();
		foreach ( $this->feeds_for_order( $order, $event, $opts ) as $feed ) {
			if ( $feed->option( 'per_line_item' ) ) {
				foreach ( $order->get_items( 'line_item' ) as $item ) {
					if ( $item instanceof \WC_Order_Item_Product ) {
						$results[] = $this->run( $feed, $context->with_item( $item ), $opts );
					}
				}
			} else {
				$results[] = $this->run( $feed, $context, $opts );
			}
		}
		return $results;
	}

	/**
	 * Run feeds of a non-order entity (e.g. "customer") for an event.
	 *
	 * @param string  $entity  Entity.
	 * @param Context $context Context.
	 * @param string  $event   Event id.
	 * @param array   $opts    manual, force, feed_ids.
	 * @return array[] Results.
	 */
	public function run_for_entity( $entity, Context $context, $event, array $opts = array() ) {
		$feed_ids = array_map( 'intval', (array) ( $opts['feed_ids'] ?? array() ) );
		$feeds    = $feed_ids
			? array_filter( array_map( array( wksfc()->feeds(), 'get' ), $feed_ids ) )
			: wksfc()->feeds()->all(
				array(
					'status' => 'active',
					'entity' => $entity,
				)
			);
		$results  = array();
		foreach ( $this->sort_by_dependencies( $feeds ) as $feed ) {
			if ( $feed->entity !== $entity ) {
				continue;
			}
			if ( empty( $opts['manual'] ) && ! $feed_ids && ! in_array( $event, $feed->events, true ) ) {
				continue;
			}
			$results[] = $this->run( $feed, $context, $opts );
		}
		return $results;
	}

	/**
	 * Run one feed for one record.
	 *
	 * @param Feed    $feed    Feed.
	 * @param Context $context Context.
	 * @param array   $opts    Options (force).
	 * @return array{feed_id:int,status:string,action:string,sf_id:string,message:string}
	 */
	public function run( Feed $feed, Context $context, array $opts = array() ) {
		$start   = microtime( true );
		$wc_type = $feed->wc_type();
		$wc_id   = $context->wc_id( $wc_type );
		$log     = array(
			'account_id' => $feed->account_id,
			'feed_id'    => $feed->id,
			'wc_type'    => 'order_item' === $wc_type ? 'order' : $wc_type,
			'wc_id'      => 'order_item' === $wc_type && $context->order ? $context->order->get_id() : $wc_id,
			'sf_object'  => $feed->sf_object,
			'event'      => $context->event,
		);
		$extra   = array( 'feed' => $feed->name );
		if ( 'order_item' === $wc_type ) {
			$extra['line_item'] = $wc_id;
		}

		$account = wksfc()->accounts()->get( $feed->account_id );
		if ( ! $account || ! $account->is_connected() ) {
			return $this->finish(
				$feed,
				$context,
				$log + array(
					'status'  => 'error',
					'action'  => 'skipped',
					'message' => __( 'The Salesforce account of this feed is not connected.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
					'extra'   => $extra,
				),
				$start
			);
		}

		// Filters.
		if ( empty( $opts['force'] ) ) {
			$filter = Filter_Evaluator::evaluate( $feed->filters, $context, wksfc()->field_sources() );
			if ( ! $filter['pass'] ) {
				$extra['filters'] = $filter['details'];
				return $this->finish(
					$feed,
					$context,
					$log + array(
						'status'  => 'filtered',
						'action'  => 'filtered',
						'message' => __( 'Skipped: the record did not match the feed conditions.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
						'extra'   => $extra,
					),
					$start
				);
			}
		}

		/**
		 * Whether this record should be synced by the feed.
		 *
		 * @since 1.0.0
		 * @param bool|\WP_Error $should  True to continue, false or WP_Error to skip.
		 * @param Feed           $feed    Feed.
		 * @param Context        $context Context.
		 */
		$should = apply_filters( 'wksfc_should_sync', true, $feed, $context );
		if ( true !== $should ) {
			$message = is_wp_error( $should ) ? $should->get_error_message() : __( 'Skipped by an extension.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' );
			return $this->finish(
				$feed,
				$context,
				$log + array(
					'status'  => 'skipped',
					'action'  => 'skipped',
					'message' => $message,
					'extra'   => $extra,
				),
				$start
			);
		}

		$mapper = new Mapper( wksfc()->field_sources() );

		// Web-to-Lead / Web-to-Case accounts.
		if ( ! $account->is_api() ) {
			$built  = $mapper->build( $feed, $context, Web_To_Lead::describe( $feed->sf_object ) );
			$fields = (array) apply_filters( 'wksfc_sync_data', $built['fields'], $feed, $context, array() ); // phpcs:ignore WordPress.NamingConventions.ValidHookName -- documented below.
			$result = Web_To_Lead::send( $account, $feed->sf_object, $fields );
			return $this->finish(
				$feed,
				$context,
				$log + array(
					'status'  => is_wp_error( $result ) ? 'error' : 'success',
					'action'  => 'create',
					'message' => is_wp_error( $result ) ? $result->get_error_message() : __( 'Submitted with Web-to-Lead / Web-to-Case.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
					'request' => $fields,
					'extra'   => $extra,
				),
				$start
			);
		}

		$client = wksfc()->client( $account->id );
		if ( is_wp_error( $client ) ) {
			return $this->finish(
				$feed,
				$context,
				$log + array(
					'status'  => 'error',
					'action'  => 'skipped',
					'message' => $client->get_error_message(),
				),
				$start
			);
		}
		$describe = $client->describe( $feed->sf_object );
		if ( is_wp_error( $describe ) ) {
			return $this->finish(
				$feed,
				$context,
				$log + array(
					'status'  => 'error',
					'action'  => 'skipped',
					'message' => $describe->get_error_message(),
					'extra'   => $extra,
				),
				$start
			);
		}

		$map    = wksfc()->object_map();
		$sf_id  = $map->sf_id( $account->id, $feed->id, $wc_type, $wc_id );
		$built  = $mapper->build( $feed, $context, $describe, '' !== $sf_id );
		$fields = $built['fields'];
		if ( $built['skipped'] ) {
			$extra['skipped_fields'] = $built['skipped'];
		}

		// Links to records created by other feeds.
		$links = $this->apply_links( $feed, $context, $account, $describe, $fields );
		if ( is_wp_error( $links ) ) {
			return $this->finish(
				$feed,
				$context,
				$log + array(
					'status'  => 'error',
					'action'  => 'skipped',
					'message' => $links->get_error_message(),
					'request' => $fields,
					'extra'   => $extra,
				),
				$start
			);
		}
		$fields = $links;

		// Order Products need a price book on the Order.
		$line_items = 'Order' === $feed->sf_object && $feed->option( 'line_items.enabled' ) && $context->order;
		$pricebook  = '';
		if ( $line_items ) {
			$pricebook = $this->order_pricebook( $client, $feed, $context, $fields );
			if ( is_wp_error( $pricebook ) ) {
				return $this->finish(
					$feed,
					$context,
					$log + array(
						'status'  => 'error',
						'action'  => 'skipped',
						'message' => $pricebook->get_error_message(),
						'extra'   => $extra,
					),
					$start
				);
			}
			if ( '' === $sf_id ) {
				$fields['Pricebook2Id'] = $pricebook;
			}
		}

		/**
		 * Filter the Salesforce payload before it is sent.
		 *
		 * @since 1.0.0
		 * @param array   $fields   Field => value.
		 * @param Feed    $feed     Feed.
		 * @param Context $context  Context.
		 * @param array   $describe Describe of the target object.
		 */
		$fields = (array) apply_filters( 'wksfc_sync_data', $fields, $feed, $context, $describe );

		if ( ! empty( $fields['Id'] ) && Soql::is_id( $fields['Id'] ) ) {
			$sf_id = (string) $fields['Id'];
		}
		unset( $fields['Id'] );

		/**
		 * Fires before a record is sent to Salesforce.
		 *
		 * @since 1.0.0
		 * @param Feed    $feed    Feed.
		 * @param Context $context Context.
		 * @param array   $fields  Payload.
		 */
		do_action( 'wksfc_before_sync', $feed, $context, $fields );

		// Duplicate lookup by primary key.
		if ( '' === $sf_id ) {
			$found = $this->lookup( $client, $feed, $describe, $fields, $extra );
			if ( is_wp_error( $found ) ) {
				return $this->finish(
					$feed,
					$context,
					$log + array(
						'status'  => 'error',
						'action'  => 'skipped',
						'message' => $found->get_error_message(),
						'request' => $fields,
						'extra'   => $extra,
					),
					$start
				);
			}
			$sf_id = $found;
		}

		$action = '';
		$result = true;
		if ( '' !== $sf_id ) {
			if ( $feed->option( 'no_update' ) ) {
				$action = 'skipped';
			} else {
				$update = $this->only_updateable( $fields, $describe );
				$result = $client->update( $feed->sf_object, $sf_id, $update, $this->headers() );
				$action = 'update';
				if ( is_wp_error( $result ) && in_array( $result->get_error_code(), array( 'wksfc_sf_not_found', 'wksfc_sf_entity_is_deleted' ), true ) ) {
					$sf_id  = '';
					$result = true;
				}
			}
		}
		if ( '' === $sf_id && true === $result ) {
			if ( $feed->option( 'no_create' ) ) {
				return $this->finish(
					$feed,
					$context,
					$log + array(
						'status'  => 'skipped',
						'action'  => 'skipped',
						'message' => __( 'No matching record found and creating new records is disabled for this feed.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
						'request' => $fields,
						'extra'   => $extra,
					),
					$start
				);
			}
			$result = $client->create( $feed->sf_object, $fields, $this->headers() );
			$action = 'create';
			if ( ! is_wp_error( $result ) ) {
				$sf_id  = $result;
				$result = true;
			}
		}

		if ( is_wp_error( $result ) ) {
			$map->set(
				array(
					'account_id' => $account->id,
					'feed_id'    => $feed->id,
					'wc_type'    => $wc_type,
					'wc_id'      => $wc_id,
					'sf_object'  => $feed->sf_object,
					'sf_id'      => $sf_id,
					'status'     => 'error',
					'last_error' => $result->get_error_message(),
				)
			);
			return $this->finish(
				$feed,
				$context,
				$log + array(
					'status'   => 'error',
					'action'   => $action,
					'sf_id'    => $sf_id,
					'message'  => $result->get_error_message(),
					'request'  => $fields,
					'response' => $result->get_error_data(),
					'extra'    => $extra,
				),
				$start
			);
		}

		$map->set(
			array(
				'account_id' => $account->id,
				'feed_id'    => $feed->id,
				'wc_type'    => $wc_type,
				'wc_id'      => $wc_id,
				'sf_object'  => $feed->sf_object,
				'sf_id'      => $sf_id,
			)
		);
		$context->results[ $feed->id ] = $sf_id;

		/**
		 * Whether Order Products should be created/updated for this run (Pro skips updates on
		 * activated Orders, which Salesforce does not allow).
		 *
		 * @since 1.0.0
		 * @param bool    $sync    Sync line items.
		 * @param Feed    $feed    Feed.
		 * @param Context $context Context.
		 * @param string  $sf_id   Salesforce Order id.
		 * @param string  $action  create|update|skipped.
		 */
		if ( $line_items && $pricebook && apply_filters( 'wksfc_sync_order_line_items', true, $feed, $context, $sf_id, $action ) ) {
			$summary             = ( new Order_Line_Items() )->sync( $client, $feed, $context->order, $sf_id, $pricebook );
			$extra['line_items'] = $summary;
		}

		if ( 'create' === $action && $feed->option( 'note.enabled' ) && '' !== trim( (string) $feed->option( 'note.template' ) ) ) {
			$extra['note'] = $this->add_entry_note( $client, $feed, $context, $sf_id );
		}

		/**
		 * Fires after a record was synced (Pro hooks contracts, opportunities, status mapping here).
		 *
		 * @since 1.0.0
		 * @param Feed    $feed    Feed.
		 * @param Context $context Context.
		 * @param string  $sf_id   Salesforce id.
		 * @param string  $action  create|update|skipped.
		 * @param Client  $client  Client.
		 */
		do_action( 'wksfc_after_sync', $feed, $context, $sf_id, $action, $client );

		$messages = array(
			/* translators: %s: Salesforce object. */
			'create'  => sprintf( __( 'Created %s in Salesforce.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), $feed->sf_object ),
			/* translators: %s: Salesforce object. */
			'update'  => sprintf( __( 'Updated %s in Salesforce.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), $feed->sf_object ),
			/* translators: %s: Salesforce object. */
			'skipped' => sprintf( __( 'Matching %s exists; updating is disabled for this feed.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), $feed->sf_object ),
		);
		$status   = ! empty( $extra['line_items']['errors'] ) ? 'error' : 'success';
		$message  = $messages[ $action ] ?? '';
		if ( 'error' === $status ) {
			$message .= ' ' . __( 'Some order products failed:', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) . ' ' . implode( ' | ', $extra['line_items']['errors'] );
		}
		return $this->finish(
			$feed,
			$context,
			$log + array(
				'status'  => $status,
				'action'  => $action,
				'sf_id'   => $sf_id,
				'message' => $message,
				'request' => $fields,
				'extra'   => $extra,
			),
			$start
		);
	}

	/**
	 * Request headers for writes.
	 *
	 * @return array
	 */
	private function headers() {
		/**
		 * Headers for create/update calls. Default allows saving when duplicate rules only alert.
		 *
		 * @since 1.0.0
		 * @param array $headers Headers.
		 */
		return (array) apply_filters( 'wksfc_write_headers', array( 'Sforce-Duplicate-Rule-Header' => 'allowSave=true' ) );
	}

	/**
	 * Remove fields that cannot be updated.
	 *
	 * @param array $fields   Fields.
	 * @param array $describe Describe.
	 * @return array
	 */
	private function only_updateable( array $fields, array $describe ) {
		foreach ( $fields as $name => $value ) {
			if ( isset( $describe['fields'][ $name ] ) && empty( $describe['fields'][ $name ]['updateable'] ) ) {
				unset( $fields[ $name ] );
			}
		}
		return $fields;
	}

	/**
	 * Apply AccountId / ContractId from linked feeds.
	 *
	 * @param Feed    $feed     Feed.
	 * @param Context $context  Context.
	 * @param Account $account  Account.
	 * @param array   $describe Describe.
	 * @param array   $fields   Payload.
	 * @return array|\WP_Error
	 */
	private function apply_links( Feed $feed, Context $context, Account $account, array $describe, array $fields ) {
		$links = array(
			'link_account_feed'  => 'AccountId',
			'link_contract_feed' => 'ContractId',
		);
		foreach ( $links as $option => $field ) {
			$link_id = (int) $feed->option( $option, 0 );
			$needed  = ( 'AccountId' === $field && in_array( $feed->sf_object, array( 'Order', 'Contract' ), true ) );
			if ( ! $link_id ) {
				if ( $needed && empty( $fields[ $field ] ) ) {
					return new \WP_Error( 'wksfc_link_missing', __( 'Salesforce Orders and Contracts need an Account. Link an Account feed in the feed settings.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) );
				}
				continue;
			}
			if ( ! isset( $describe['fields'][ $field ] ) ) {
				continue;
			}
			$sf_id = $context->results[ $link_id ] ?? '';
			if ( '' === $sf_id ) {
				$linked = wksfc()->feeds()->get( $link_id );
				if ( $linked ) {
					$type  = $linked->wc_type();
					$sf_id = wksfc()->object_map()->sf_id( $account->id, $link_id, $type, $context->wc_id( 'order_item' === $type ? 'order' : $type ) );
				}
			}
			if ( '' !== $sf_id ) {
				$fields[ $field ] = $sf_id;
			} elseif ( $needed ) {
				return new \WP_Error( 'wksfc_link_missing', __( 'The linked Account feed has not created an Account for this order yet (check its conditions and logs).', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) );
			}
		}
		return $fields;
	}

	/**
	 * Price book used for Order Products.
	 *
	 * @param Client  $client  Client.
	 * @param Feed    $feed    Feed.
	 * @param Context $context Context.
	 * @param array   $fields  Payload.
	 * @return string|\WP_Error
	 */
	private function order_pricebook( Client $client, Feed $feed, Context $context, array $fields ) {
		$pricebook = ! empty( $fields['Pricebook2Id'] ) ? (string) $fields['Pricebook2Id'] : '';
		if ( '' === $pricebook ) {
			$pricebook = wksfc()->product_sync()->standard_pricebook_id( $client );
		}

		/**
		 * Filter the price book used for a Salesforce Order (Pro: custom price books).
		 *
		 * @since 1.0.0
		 * @param string|\WP_Error $pricebook Pricebook2 id.
		 * @param Feed             $feed      Feed.
		 * @param Context          $context   Context.
		 * @param Client           $client    Client.
		 */
		return apply_filters( 'wksfc_order_pricebook_id', $pricebook, $feed, $context, $client );
	}

	/**
	 * Find an existing record by primary key(s).
	 *
	 * @param Client $client   Client.
	 * @param Feed   $feed     Feed.
	 * @param array  $describe Describe.
	 * @param array  $fields   Payload.
	 * @param array  $extra    Log details (by reference).
	 * @return string|\WP_Error Id or ''.
	 */
	private function lookup( Client $client, Feed $feed, array $describe, array $fields, array &$extra ) {
		$clauses = array();
		foreach ( array( 'primary_key', 'primary_key_2' ) as $opt ) {
			$keys = (array) $feed->option( $opt, array() );
			if ( ! $keys ) {
				continue;
			}
			$parts = array();
			foreach ( $keys as $key ) {
				$field = $describe['fields'][ $key ] ?? null;
				if ( ! $field || empty( $field['filterable'] ) || ! array_key_exists( $key, $fields ) ) {
					$parts = array();
					break;
				}
				$parts[] = $key . ' = ' . $this->literal( $fields[ $key ], $field['type'] );
			}
			if ( $parts ) {
				$clauses[] = '(' . implode( ' AND ', $parts ) . ')';
			}
		}

		/**
		 * Filter the duplicate lookup. Return a Salesforce id to use it, '' to continue,
		 * or a SOQL WHERE condition list to replace Lite's primary-key clauses (Pro: advanced matching).
		 *
		 * @since 1.0.0
		 * @param string[] $clauses  OR-joined WHERE clauses.
		 * @param Feed     $feed     Feed.
		 * @param array    $fields   Payload.
		 * @param array    $describe Describe.
		 */
		$clauses = apply_filters( 'wksfc_upsert_lookup', $clauses, $feed, $fields, $describe );
		if ( is_string( $clauses ) ) {
			return $clauses; // An extension resolved the id.
		}
		if ( ! $clauses ) {
			return '';
		}
		$where = implode( ' OR ', (array) $clauses );
		if ( 'Lead' === $feed->sf_object && isset( $describe['fields']['IsConverted'] ) ) {
			$where = '(' . $where . ') AND IsConverted = false';
		}
		$soql            = 'SELECT Id FROM ' . $feed->sf_object . ' WHERE ' . $where . ' ORDER BY CreatedDate DESC LIMIT 1';
		$extra['search'] = $soql;
		$rows            = $client->query( $soql, 1 );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$extra['search_result'] = $rows ? $rows[0]['Id'] : '';
		return $rows ? (string) $rows[0]['Id'] : '';
	}

	/**
	 * SOQL literal by field type.
	 *
	 * @param mixed  $value Value.
	 * @param string $type  Type.
	 * @return string
	 */
	private function literal( $value, $type ) {
		switch ( $type ) {
			case 'boolean':
				return $value ? 'true' : 'false';
			case 'int':
			case 'double':
			case 'currency':
			case 'percent':
				return (string) ( 0 + $value );
			case 'date':
				return preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $value ) ? (string) $value : Soql::quote( $value );
			case 'datetime':
				return preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', (string) $value ) ? (string) $value : Soql::quote( $value );
		}
		return Soql::quote( $value );
	}

	/**
	 * Entry note.
	 *
	 * @param Client  $client  Client.
	 * @param Feed    $feed    Feed.
	 * @param Context $context Context.
	 * @param string  $sf_id   Parent id.
	 * @return string Result.
	 */
	private function add_entry_note( Client $client, Feed $feed, Context $context, $sf_id ) {
		$text  = wksfc()->field_sources()->render_template( (string) $feed->option( 'note.template' ), $context );
		$parts = explode( '?', $text, 2 );
		$title = 2 === count( $parts ) ? trim( $parts[0] ) : __( 'WooCommerce order', 'webkul-commerce-sync-for-salesforce-and-woocommerce' );
		$body  = 2 === count( $parts ) ? trim( $parts[1] ) : $text;
		$id    = Order_Notes::create( $client, $sf_id, $title, $body, (string) $feed->option( 'note.object', 'Note' ) );
		return is_wp_error( $id ) ? $id->get_error_message() : $id;
	}

	/**
	 * Log + notify and return the result.
	 *
	 * @param Feed    $feed    Feed.
	 * @param Context $context Context.
	 * @param array   $log     Log data.
	 * @param float   $start   Start.
	 * @return array
	 */
	private function finish( Feed $feed, Context $context, array $log, $start ) {
		$log['duration_ms'] = (int) ( ( microtime( true ) - $start ) * 1000 );
		wksfc()->logger()->log( $log );
		if ( 'error' === $log['status'] ) {
			/**
			 * Fires when a feed run failed.
			 *
			 * @since 1.0.0
			 * @param Feed    $feed    Feed.
			 * @param Context $context Context.
			 * @param array   $log     Log entry.
			 */
			do_action( 'wksfc_sync_failed', $feed, $context, $log );
			Notifier::sync_error( $feed, $log );
		}
		return array(
			'feed_id' => $feed->id,
			'feed'    => $feed->name,
			'status'  => $log['status'],
			'action'  => $log['action'] ?? '',
			'sf_id'   => $log['sf_id'] ?? '',
			'message' => $log['message'] ?? '',
		);
	}

	/**
	 * Delete Salesforce records created for an order (trash).
	 *
	 * @param int $order_id Order.
	 */
	public function delete_for_order( $order_id ) {
		$order    = wc_get_order( $order_id );
		$item_ids = $order ? array_keys( $order->get_items() ) : array();
		$map      = wksfc()->object_map();
		$keep     = self::deletable_objects_excluded();
		$rows     = array_merge( $map->for_wc( 'order', array( $order_id ) ), $map->for_wc( 'order_item', $item_ids ) );
		foreach ( $rows as $row ) {
			if ( '' === $row->sf_id || in_array( $row->sf_object, $keep, true ) ) {
				continue;
			}
			$client = wksfc()->client( $row->account_id );
			if ( is_wp_error( $client ) ) {
				continue;
			}
			$result = $client->delete( $row->sf_object, $row->sf_id );
			wksfc()->logger()->log(
				array(
					'account_id' => (int) $row->account_id,
					'feed_id'    => (int) $row->feed_id,
					'wc_type'    => 'order',
					'wc_id'      => $order_id,
					'sf_object'  => $row->sf_object,
					'sf_id'      => $row->sf_id,
					'action'     => 'delete',
					'event'      => 'order_trashed',
					'status'     => is_wp_error( $result ) ? 'error' : 'success',
					/* translators: %s: Salesforce object. */
					'message'    => is_wp_error( $result ) ? $result->get_error_message() : sprintf( __( 'Deleted %s in Salesforce because the order was trashed.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), $row->sf_object ),
				)
			);
			if ( ! is_wp_error( $result ) ) {
				$map->delete( $row->account_id, $row->feed_id, $row->wc_type, $row->wc_id );
				foreach ( $item_ids as $item_id ) {
					$map->delete( $row->account_id, $row->feed_id, 'order_line', $item_id );
				}
			}
		}

		/**
		 * Fires after Salesforce records of a trashed order were deleted (extensions clean up their links).
		 *
		 * @since 1.0.0
		 * @param int   $order_id Order id.
		 * @param int[] $item_ids Line item ids.
		 */
		do_action( 'wksfc_order_records_deleted', (int) $order_id, $item_ids );
	}
}
