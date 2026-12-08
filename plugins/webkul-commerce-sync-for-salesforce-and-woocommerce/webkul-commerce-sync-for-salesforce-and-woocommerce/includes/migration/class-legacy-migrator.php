<?php
/**
 * Migration from the v4.x "WooCommerce Salesforce Connector" (woosfrest) plugin.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Migration;

use Webkul\SalesforceConnector\Accounts\Account;
use Webkul\SalesforceConnector\Feeds\Starter_Mappings;

defined( 'ABSPATH' ) || exit;

/**
 * Step-based, idempotent migration. Legacy data is only read, never modified, so a rollback
 * to v4.x is always possible.
 *
 * Steps: setup (account, feeds, settings) → orders → order_items → products → customers → done.
 */
class Legacy_Migrator {

	const STATE_OPTION = 'wksfc_migration_state';
	const BATCH        = 200;

	/**
	 * Read a legacy option as array (they are stored as stdClass).
	 *
	 * @param string $name Option.
	 * @return array
	 */
	public static function legacy_option( $name ) {
		$value = get_option( $name, array() );
		if ( is_object( $value ) ) {
			$value = json_decode( wp_json_encode( $value ), true );
		}
		return is_array( $value ) ? $value : array();
	}

	/**
	 * Whether legacy data exists.
	 *
	 * @return bool
	 */
	public static function has_legacy_data() {
		$config = self::legacy_option( 'wooSfRestConfig' );
		return ! empty( $config['instance_url'] ) || ! empty( $config['consumer_key'] );
	}

	/**
	 * State.
	 *
	 * @return array
	 */
	public function state() {
		$state = get_option( self::STATE_OPTION, array() );
		return wp_parse_args(
			is_array( $state ) ? $state : array(),
			array(
				'step'       => 'setup',
				'offset'     => 0,
				'account_id' => 0,
				'feeds'      => array(),
				'counts'     => array(),
				'notes'      => array(),
				'done'       => false,
			)
		);
	}

	/**
	 * Detection summary for the UI.
	 *
	 * @return array
	 */
	public function detect() {
		global $wpdb;
		$config = self::legacy_option( 'wooSfRestConfig' );
		$sfdata = self::legacy_option( 'wksalesforce_data' );
		$count  = static function ( $table, $key ) use ( $wpdb ) {
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE meta_key = %s AND meta_value <> ''", $table, $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		};
		$orders = $count( $wpdb->postmeta, 'wk_sf_order_id' );
		if ( $this->hpos_table_exists() ) {
			$orders = max( $orders, $count( $wpdb->prefix . 'wc_orders_meta', 'wk_sf_order_id' ) );
		}
		return array(
			'available'     => self::has_legacy_data(),
			'legacy_active' => class_exists( 'WooSfRest' ),
			'connected'     => ! empty( $config['refresh_token'] ),
			'instance_url'  => (string) ( $config['instance_url'] ?? '' ),
			'org_name'      => (string) ( $sfdata['orgDetails']['Name'] ?? '' ),
			'counts'        => array(
				'orders'    => $orders,
				'products'  => $count( $wpdb->postmeta, 'wk_sf_product_id' ),
				'customers' => $count( $wpdb->usermeta, 'wk_sf_contact_id' ) + $count( $wpdb->usermeta, 'wk_sf_account_id' ),
			),
			'state'         => $this->state(),
		);
	}

	/**
	 * Whether orders are stored in HPOS tables.
	 *
	 * @return bool
	 */
	private function hpos_table_exists() {
		return class_exists( \Automattic\WooCommerce\Utilities\OrderUtil::class ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
	}

	/**
	 * Run the next step.
	 *
	 * @return array State.
	 */
	public function run_step() {
		$state = $this->state();
		switch ( $state['step'] ) {
			case 'setup':
				$state = $this->setup( $state );
				break;
			case 'orders':
				$state = $this->migrate_meta_links( $state, 'orders' );
				break;
			case 'order_items':
				$state = $this->migrate_item_links( $state );
				break;
			case 'products':
				$state = $this->migrate_meta_links( $state, 'products' );
				break;
			case 'customers':
				$state = $this->migrate_meta_links( $state, 'customers' );
				break;
			default:
				$state['done'] = true;
		}
		update_option( self::STATE_OPTION, $state, false );
		return $state;
	}

	/**
	 * Reset (to run again).
	 */
	public function reset() {
		delete_option( self::STATE_OPTION );
	}

	/**
	 * Account, feeds and settings.
	 *
	 * @param array $state State.
	 * @return array
	 */
	private function setup( array $state ) {
		$config   = self::legacy_option( 'wooSfRestConfig' );
		$instance = get_option( 'wooSfRestInstance', 'production' );
		$account  = $state['account_id'] ? wksfc()->accounts()->get( $state['account_id'] ) : null;

		if ( ! $account ) {
			$sfdata  = self::legacy_option( 'wksalesforce_data' );
			$account = wksfc()->accounts()->create(
				array(
					/* translators: %s: org name. */
					'name'        => ! empty( $sfdata['orgDetails']['Name'] ) ? sprintf( __( '%s (migrated)', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), $sfdata['orgDetails']['Name'] ) : __( 'Migrated account', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
					'environment' => 'testing' === $instance || 'sandbox' === $instance ? 'sandbox' : 'production',
					'auth_type'   => Account::AUTH_OAUTH,
					'credentials' => array_filter(
						array(
							'client_id'     => (string) ( $config['consumer_key'] ?? '' ),
							'client_secret' => (string) ( $config['consumer_secret'] ?? '' ),
							'access_token'  => (string) ( $config['access_token'] ?? '' ),
							'refresh_token' => (string) ( $config['refresh_token'] ?? '' ),
							'instance_url'  => (string) ( $config['instance_url'] ?? '' ),
							'identity_url'  => (string) ( $config['id'] ?? '' ),
						)
					),
				)
			);
			if ( is_wp_error( $account ) ) {
				$state['notes'][] = $account->get_error_message();
				$state['step']    = 'done';
				return $state;
			}
			$state['account_id'] = $account->id;
			if ( ! empty( $config['refresh_token'] ) ) {
				wksfc()->accounts()->update(
					$account->id,
					array(
						'status'       => Account::STATUS_CONNECTED,
						'connected_at' => current_time( 'mysql', true ),
					)
				);
				$test = wksfc()->oauth()->test( $account->id );
				if ( is_wp_error( $test ) ) {
					$state['notes'][] = sprintf( /* translators: %s: error. */ __( 'The migrated connection could not be verified (%s). Reconnect the account under WooCommerce → Settings → Salesforce Integration.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), $test->get_error_message() );
				}
			}
		}

		$order_cfg   = self::legacy_option( 'wooSfRestOrderConfig' );
		$product_cfg = self::legacy_option( 'wooSfRestProductConfig' );
		$auto        = ! empty( $order_cfg['order_auto_sync'] );
		$events      = $auto ? array( 'order_created', 'status:processing', 'status:completed' ) : array( 'manual' );

		if ( empty( $state['feeds'] ) ) {
			$feeds        = array();
			$account_feed = wksfc()->feeds()->create(
				array(
					'account_id' => $account->id,
					'name'       => __( 'Customer account (migrated)', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
					'sf_object'  => 'Account',
					'status'     => $auto ? 'active' : 'inactive',
					'events'     => $events,
					'mapping'    => $this->translate_mapping( 'wkaccount_field_multiple_data', 'Account', $state ),
					'options'    => array(
						'primary_key' => array( 'Name' ),
						'no_update'   => empty( self::legacy_option( 'wooSfRestAccountConfig' )['update_account'] ),
					),
					'priority'   => 1,
				)
			);
			if ( ! is_wp_error( $account_feed ) ) {
				$feeds['account'] = $account_feed->id;
			}
			$contact_feed = wksfc()->feeds()->create(
				array(
					'account_id' => $account->id,
					'name'       => __( 'Customer contact (migrated)', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
					'sf_object'  => 'Contact',
					'status'     => $auto ? 'active' : 'inactive',
					'events'     => $events,
					'mapping'    => $this->translate_mapping( 'wkcontact_field_multiple_data', 'Contact', $state ),
					'options'    => array(
						'primary_key'       => array( 'Email' ),
						'link_account_feed' => $feeds['account'] ?? 0,
					),
					'priority'   => 2,
				)
			);
			if ( ! is_wp_error( $contact_feed ) ) {
				$feeds['contact'] = $contact_feed->id;
			}
			if ( ! isset( $order_cfg['create_order'] ) || ! empty( $order_cfg['create_order'] ) ) {
				$order_feed = wksfc()->feeds()->create(
					array(
						'account_id' => $account->id,
						'name'       => __( 'Order (migrated)', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
						'sf_object'  => 'Order',
						'status'     => $auto ? 'active' : 'inactive',
						'events'     => $events,
						'mapping'    => $this->translate_mapping( 'wkorder_field_multiple_data', 'Order', $state ),
						'options'    => array(
							'link_account_feed' => $feeds['account'] ?? 0,
							'line_items'        => array( 'enabled' => true ),
						),
						'priority'   => 3,
					)
				);
				if ( ! is_wp_error( $order_feed ) ) {
					$feeds['order'] = $order_feed->id;
				}
			}
			$state['feeds']   = $feeds;
			$state['notes'][] = __( 'Feeds were created from your previous mappings. Review them under Salesforce Integration → Feeds before relying on them.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' );
		}

		wksfc()->settings()->update(
			array(
				'product_sync_enabled'    => ! empty( $product_cfg['auto_product_sync'] ),
				'product_sync_account'    => $account->id,
				'product_update_existing' => ! isset( $product_cfg['update_product'] ) || ! empty( $product_cfg['update_product'] ),
			)
		);

		/**
		 * Fires during the setup step of a v4.x migration (Pro migrates Opportunity, status mapping,
		 * customer sync and matching settings).
		 *
		 * @since 1.0.0
		 * @param int   $account_id New account id.
		 * @param array $feeds      Created feed ids keyed by role (account, contact, order).
		 * @param array $state      Migration state (by reference via return value of the filter below).
		 */
		do_action( 'wksfc_migrate_legacy', $account->id, $state['feeds'], $state );

		$state['step']   = 'orders';
		$state['offset'] = 0;
		return $state;
	}

	/**
	 * Copy legacy meta links into the object map.
	 *
	 * @param array  $state State.
	 * @param string $what  orders|products|customers.
	 * @return array
	 */
	private function migrate_meta_links( array $state, $what ) {
		global $wpdb;
		$map     = wksfc()->object_map();
		$account = (int) $state['account_id'];
		$offset  = (int) $state['offset'];
		$rows    = array();

		if ( 'orders' === $what ) {
			$table = $this->hpos_table_exists() ? $wpdb->prefix . 'wc_orders_meta' : $wpdb->postmeta;
			$id    = $this->hpos_table_exists() ? 'order_id' : 'post_id';
			$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT %i AS wc_id, meta_value AS sf_id FROM %i WHERE meta_key = 'wk_sf_order_id' AND meta_value <> '' ORDER BY %i LIMIT %d OFFSET %d", $id, $table, $id, self::BATCH, $offset ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$feed  = (int) ( $state['feeds']['order'] ?? 0 );
			foreach ( $rows as $row ) {
				if ( $feed ) {
					$map->set(
						array(
							'account_id' => $account,
							'feed_id'    => $feed,
							'wc_type'    => 'order',
							'wc_id'      => (int) $row->wc_id,
							'sf_object'  => 'Order',
							'sf_id'      => (string) $row->sf_id,
						)
					);
				}
			}
			$next = 'order_items';
		} elseif ( 'products' === $what ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_id AS wc_id, meta_value AS sf_id FROM {$wpdb->postmeta} WHERE meta_key = 'wk_sf_product_id' AND meta_value <> '' ORDER BY post_id LIMIT %d OFFSET %d", self::BATCH, $offset ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			foreach ( $rows as $row ) {
				$map->set(
					array(
						'account_id' => $account,
						'wc_type'    => 'product',
						'wc_id'      => (int) $row->wc_id,
						'sf_object'  => 'Product2',
						'sf_id'      => (string) $row->sf_id,
					)
				);
			}
			$next = 'customers';
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT user_id AS wc_id, meta_key, meta_value AS sf_id FROM {$wpdb->usermeta} WHERE meta_key IN ('wk_sf_contact_id','wk_sf_account_id') AND meta_value <> '' ORDER BY umeta_id LIMIT %d OFFSET %d", self::BATCH, $offset ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			foreach ( $rows as $row ) {
				// Feed id 0 + wc_type customer_contact / customer_account: used by Pro customer sync.
				$type   = 'wk_sf_contact_id' === $row->meta_key ? 'customer_contact' : 'customer_account';
				$object = 'wk_sf_contact_id' === $row->meta_key ? 'Contact' : 'Account';
				$map->set(
					array(
						'account_id' => $account,
						'wc_type'    => $type,
						'wc_id'      => (int) $row->wc_id,
						'sf_object'  => $object,
						'sf_id'      => (string) $row->sf_id,
					)
				);
			}
			$next = 'done';
		}

		$state['counts'][ $what ] = (int) ( $state['counts'][ $what ] ?? 0 ) + count( $rows );
		if ( count( $rows ) < self::BATCH ) {
			$state['step']   = $next;
			$state['offset'] = 0;
			$state['done']   = 'done' === $next;
		} else {
			$state['offset'] = $offset + self::BATCH;
		}
		return $state;
	}

	/**
	 * Order item → OrderItem links.
	 *
	 * @param array $state State.
	 * @return array
	 */
	private function migrate_item_links( array $state ) {
		global $wpdb;
		$feed   = (int) ( $state['feeds']['order'] ?? 0 );
		$offset = (int) $state['offset'];
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT order_item_id AS wc_id, meta_value AS sf_id FROM {$wpdb->prefix}woocommerce_order_itemmeta WHERE meta_key = 'wk_salesforce_orderItem_Id' AND meta_value <> '' ORDER BY order_item_id LIMIT %d OFFSET %d", self::BATCH, $offset ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( $rows as $row ) {
			if ( $feed ) {
				wksfc()->object_map()->set(
					array(
						'account_id' => (int) $state['account_id'],
						'feed_id'    => $feed,
						'wc_type'    => 'order_line',
						'wc_id'      => (int) $row->wc_id,
						'sf_object'  => 'OrderItem',
						'sf_id'      => (string) $row->sf_id,
					)
				);
			}
		}
		$state['counts']['order_items'] = (int) ( $state['counts']['order_items'] ?? 0 ) + count( $rows );
		if ( count( $rows ) < self::BATCH ) {
			$state['step']   = 'products';
			$state['offset'] = 0;
		} else {
			$state['offset'] = $offset + self::BATCH;
		}
		return $state;
	}

	/**
	 * Translate a legacy mapping option to feed mapping rows.
	 *
	 * @param string $option Legacy option.
	 * @param string $object SObject (fallback to starter mapping).
	 * @param array  $state  State (notes are appended).
	 * @return array
	 */
	public function translate_mapping( $option, $object, array &$state ) {
		$legacy  = get_option( $option, array() );
		$legacy  = is_object( $legacy ) ? (array) $legacy : ( is_array( $legacy ) ? $legacy : array() );
		$mapping = array();
		$skipped = array();
		foreach ( $legacy as $row ) {
			$row = (array) $row;
			if ( 'A' !== ( $row['isactive'] ?? 'A' ) || empty( $row['sffield'] ) ) {
				continue;
			}
			$sf    = (string) $row['sffield'];
			$entry = self::translate_source( (string) ( $row['woofield'] ?? '' ) );
			if ( ! $entry ) {
				$skipped[] = $sf;
				continue;
			}
			$mapping[] = array( 'sf_field' => $sf ) + $entry;
		}
		if ( $skipped ) {
			/* translators: 1: object, 2: field list. */
			$state['notes'][] = sprintf( __( '%1$s: these mapped fields need Webkul Commerce Data Sync for Salesforce and WooCommerce Pro or could not be translated and were skipped: %2$s', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), $object, implode( ', ', array_unique( $skipped ) ) );
		}
		if ( ! $mapping ) {
			$mapping = Starter_Mappings::get( $object )['mapping'];
		}
		// Required defaults the legacy plugin set implicitly.
		$fields = wp_list_pluck( $mapping, 'sf_field' );
		if ( 'Order' === $object ) {
			if ( ! in_array( 'EffectiveDate', $fields, true ) ) {
				$mapping[] = array(
					'sf_field' => 'EffectiveDate',
					'type'     => 'field',
					'source'   => 'order_date',
				);
			}
			if ( ! in_array( 'Status', $fields, true ) ) {
				$mapping[] = array(
					'sf_field' => 'Status',
					'type'     => 'value',
					'source'   => 'Draft',
				);
			}
		}
		if ( 'Account' === $object && ! in_array( 'Name', $fields, true ) ) {
			$mapping[] = array(
				'sf_field' => 'Name',
				'type'     => 'field',
				'source'   => 'billing_company_or_name',
			);
		}
		if ( 'Contact' === $object && ! in_array( 'LastName', $fields, true ) ) {
			$mapping[] = array(
				'sf_field' => 'LastName',
				'type'     => 'field',
				'source'   => 'billing_last_name',
			);
		}
		return $mapping;
	}

	/**
	 * Translate a legacy "woofield" key.
	 *
	 * @param string $key Legacy key.
	 * @return array|null {type, source}
	 */
	public static function translate_source( $key ) {
		$key = trim( $key );
		if ( '' === $key ) {
			return null;
		}
		$field        = static fn( $s ) => array(
			'type'   => 'field',
			'source' => $s,
		);
		$address_cols = array( 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country', 'email', 'phone' );

		if ( preg_match( '/^(billing|shipping)-(.+)$/', $key, $m ) && in_array( $m[2], $address_cols, true ) ) {
			return $field( $m[1] . '_' . $m[2] );
		}
		if ( preg_match( '/^_?(billing|shipping)_(.+)$/', $key, $m ) && in_array( $m[2], $address_cols, true ) ) {
			return $field( $m[1] . '_' . $m[2] );
		}
		$direct = array(
			'order-total_amount'         => 'total',
			'order-tax_amount'           => 'tax_total',
			'order-currency'             => 'currency',
			'order-status'               => 'order_status',
			'order-date_created_gmt'     => 'order_date',
			'order-date_updated_gmt'     => 'order_date',
			'order-payment_method'       => 'payment_method',
			'order-payment_method_title' => 'payment_method_title',
			'order-transaction_id'       => 'transaction_id',
			'order-customer_note'        => 'customer_note',
			'order-ip_address'           => 'customer_ip',
			'order-user_agent'           => 'customer_user_agent',
			'order-id'                   => 'order_id',
			'post-ID'                    => 'order_id',
			'post-post_date'             => 'order_date',
			'post-post_date_gmt'         => 'order_date',
			'post-post_status'           => 'order_status',
			'post-post_excerpt'          => 'customer_note',
			'post-status'                => 'order_status_label',
			'ext-shipping_method'        => 'shipping_method',
			'ext-order_number'           => 'order_number',
			'ext-actual_order_number'    => 'order_id',
			'dc-discount_amount'         => 'discount_total',
			'dc-coupon_id'               => 'coupons',
			'Tax : total_tax'            => 'tax_total',
			'Tax : shipping_tax'         => 'shipping_tax',
			'_order_total'               => 'total',
			'_order_tax'                 => 'tax_total',
			'_order_shipping'            => 'shipping_total',
			'_order_shipping_tax'        => 'shipping_tax',
			'_cart_discount'             => 'discount_total',
			'_order_currency'            => 'currency',
			'_payment_method'            => 'payment_method',
			'_payment_method_title'      => 'payment_method_title',
			'_transaction_id'            => 'transaction_id',
			'_customer_ip_address'       => 'customer_ip',
			'user-user_email'            => 'user_email',
			'user-user_login'            => 'user_login',
			'user-display_name'          => 'user_display_name',
			'user-user_url'              => 'user_url',
			'user-user_registered'       => 'user_registered',
			'user-ID'                    => 'customer_id',
			'first_name'                 => 'user_first_name',
			'last_name'                  => 'user_last_name',
		);
		if ( isset( $direct[ $key ] ) ) {
			return $field( $direct[ $key ] );
		}
		// Line-item and per-rate tax sources are Pro "advanced sources".
		if ( preg_match( '/^(woi-|woim-|Tax : )/', $key ) ) {
			return null;
		}
		if ( preg_match( '/^(order|post|user|dc)-/', $key ) ) {
			return null;
		}
		return array(
			'type'   => 'meta',
			'source' => $key,
		);
	}
}
