<?php
/**
 * WooCommerce products → Salesforce Product2 + standard PricebookEntry.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Sync;

use Webkul\SalesforceConnector\Accounts\Account;
use Webkul\SalesforceConnector\Api\Client;
use Webkul\SalesforceConnector\Api\Soql;

defined( 'ABSPATH' ) || exit;

/**
 * Product catalogue sync. Also used on demand by order line items.
 */
class Product_Sync {

	/**
	 * Hook.
	 */
	public function register() {
		add_action( 'woocommerce_new_product', array( $this, 'on_save' ), 20, 1 );
		add_action( 'woocommerce_update_product', array( $this, 'on_save' ), 20, 1 );
		add_action( 'woocommerce_new_product_variation', array( $this, 'on_save' ), 20, 1 );
		add_action( 'woocommerce_update_product_variation', array( $this, 'on_save' ), 20, 1 );
		add_filter( 'wksfc_product_sync_types', array( $this, 'variation_type' ), 5 );
	}

	/**
	 * Whether each variation is synced as its own Product2.
	 *
	 * @return bool
	 */
	public static function variations_enabled() {
		return (bool) wksfc()->settings()->get( 'product_sync_variations' );
	}

	/**
	 * Add "variation" to the synced types when variation sync is on.
	 *
	 * @param string[] $types Types.
	 * @return string[]
	 */
	public function variation_type( $types ) {
		$types = (array) $types;
		if ( self::variations_enabled() && ! in_array( 'variation', $types, true ) ) {
			$types[] = 'variation';
		}
		return $types;
	}

	/**
	 * Product or variation saved.
	 *
	 * @param int $product_id Product.
	 */
	public function on_save( $product_id ) {
		$s = wksfc()->settings();
		if ( ! $s->get( 'product_sync_enabled' ) || ! $s->get( 'product_sync_on_save' ) || ! Order_Events::realtime_enabled() ) {
			return;
		}
		$product = wc_get_product( $product_id );
		if ( ! $this->is_syncable( $product ) ) {
			return;
		}
		wksfc()->queue()->push( 'wksfc_sync_product', array( (int) $product_id ), 5 );

		// A variable product was saved: its variations may have changed too.
		if ( $product->is_type( 'variable' ) && self::variations_enabled() ) {
			foreach ( $product->get_children() as $child_id ) {
				if ( $this->is_syncable( wc_get_product( $child_id ) ) ) {
					wksfc()->queue()->push( 'wksfc_sync_product', array( (int) $child_id ), 5 );
				}
			}
		}
	}

	/**
	 * Product types synced as their own Product2.
	 *
	 * @param \WC_Product|false|null $product Product.
	 * @return bool
	 */
	public function is_syncable( $product ) {
		if ( ! $product instanceof \WC_Product ) {
			return false;
		}
		/**
		 * Filter product types synced as Product2 ("variation" is added when variation sync is on).
		 *
		 * @since 1.0.0
		 * @param string[] $types Product types.
		 */
		$types = (array) apply_filters( 'wksfc_product_sync_types', array( 'simple', 'variable', 'grouped', 'external' ) );
		if ( ! in_array( $product->get_type(), $types, true ) ) {
			return false;
		}
		return 'publish' === get_post_status( $product->get_parent_id() ?: $product->get_id() ) || wksfc()->settings()->get( 'product_sync_inactive' );
	}

	/**
	 * Account used for catalogue sync.
	 *
	 * @return Account|null
	 */
	public function account() {
		$id      = (int) wksfc()->settings()->get( 'product_sync_account' );
		$account = $id ? wksfc()->accounts()->get( $id ) : null;
		if ( $account && $account->is_connected() && $account->is_api() ) {
			return $account;
		}
		return null;
	}

	/**
	 * Standard price book id (activated if needed).
	 *
	 * @param Client $client Client.
	 * @return string|\WP_Error
	 */
	public function standard_pricebook_id( Client $client ) {
		$account = $client->account();
		$cached  = $account->cache['standard_pricebook_id'] ?? '';
		if ( $cached ) {
			return $cached;
		}
		$rows = $client->query( 'SELECT Id, IsActive FROM Pricebook2 WHERE IsStandard = true LIMIT 1' );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		if ( empty( $rows[0]['Id'] ) ) {
			return new \WP_Error( 'wksfc_no_standard_pricebook', __( 'No standard price book was found in Salesforce.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) );
		}
		if ( empty( $rows[0]['IsActive'] ) ) {
			$client->update( 'Pricebook2', $rows[0]['Id'], array( 'IsActive' => true ) );
		}
		wksfc()->accounts()->update( $account->id, array( 'cache' => array( 'standard_pricebook_id' => $rows[0]['Id'] ) ) );
		return (string) $rows[0]['Id'];
	}

	/**
	 * Sync one product with the configured account.
	 *
	 * @param int      $product_id Product.
	 * @param int|null $account_id Account override.
	 * @return array|\WP_Error {product2_id, pricebook_entry_id}
	 */
	public function sync( $product_id, $account_id = null ) {
		$account = $account_id ? wksfc()->accounts()->get( $account_id ) : $this->account();
		if ( ! $account ) {
			return new \WP_Error( 'wksfc_product_sync_account', __( 'Choose a connected Salesforce account for product sync.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) );
		}
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return new \WP_Error( 'wksfc_product_not_found', __( 'Product not found.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) );
		}
		$client = wksfc()->client( $account->id );
		if ( is_wp_error( $client ) ) {
			return $client;
		}
		$update   = (bool) wksfc()->settings()->get( 'product_update_existing' );
		$product2 = $this->upsert_product2( $client, $product, $update, 'product_saved' );
		if ( is_wp_error( $product2 ) ) {
			return $product2;
		}
		$pb = $this->standard_pricebook_id( $client );
		if ( is_wp_error( $pb ) ) {
			return $pb;
		}
		$pbe = $this->upsert_pricebook_entry( $client, $product, $product2, $pb, (float) $product->get_price(), $update );
		if ( is_wp_error( $pbe ) ) {
			return $pbe;
		}

		/**
		 * Fires after a product was synced (Pro syncs images, categories, extra price books here).
		 *
		 * @since 1.0.0
		 * @param \WC_Product $product     Product.
		 * @param string      $product2_id Product2 id.
		 * @param Client      $client      Client.
		 */
		do_action( 'wksfc_product_synced', $product, $product2, $client );
		return array(
			'product2_id'        => $product2,
			'pricebook_entry_id' => $pbe,
		);
	}

	/**
	 * Product2 payload.
	 *
	 * @param \WC_Product $product Product.
	 * @return array
	 */
	public function product2_data( \WC_Product $product ) {
		$desc = wp_strip_all_tags( $product->get_short_description() ?: $product->get_description() );
		$data = array(
			'Name'        => wp_html_excerpt( $product->get_name(), 255 ),
			'ProductCode' => $product->get_sku( 'edit' ) ?: 'WC-' . $product->get_id(),
			'Description' => wp_html_excerpt( $desc, 4000 ),
			'IsActive'    => 'publish' === get_post_status( $product->get_parent_id() ?: $product->get_id() ),
		);
		if ( $product->is_type( 'variation' ) ) {
			// "Parent – Attribute, Attribute"; ProductCode already uses the variation's own SKU (or WC-<id>).
			$parent = wc_get_product( $product->get_parent_id() );
			$attrs  = wp_strip_all_tags( (string) wc_get_formatted_variation( $product, true, false, false ) );
			$name   = $parent ? $parent->get_name() : $product->get_name();
			if ( '' !== trim( $attrs ) ) {
				$name .= ' – ' . $attrs;
			}
			$data['Name'] = wp_html_excerpt( $name, 255 );
			if ( '' === trim( $data['Description'] ) && $parent ) {
				$data['Description'] = wp_html_excerpt( wp_strip_all_tags( $parent->get_short_description() ?: $parent->get_description() ), 4000 );
			}
		}

		/**
		 * Filter the Product2 payload.
		 *
		 * @since 1.0.0
		 * @param array       $data    Fields.
		 * @param \WC_Product $product Product.
		 */
		return (array) apply_filters( 'wksfc_product_sync_data', $data, $product );
	}

	/**
	 * Create or update the Product2.
	 *
	 * @param Client      $client  Client.
	 * @param \WC_Product $product Product.
	 * @param bool        $update  Update when it exists.
	 * @param string      $event   Event for logs.
	 * @return string|\WP_Error Product2 id.
	 */
	public function upsert_product2( Client $client, \WC_Product $product, $update, $event ) {
		$account = $client->account();
		$map     = wksfc()->object_map();
		$data    = $this->product2_data( $product );
		$sf_id   = $map->sf_id( $account->id, 0, 'product', $product->get_id() );
		$start   = microtime( true );
		$action  = 'update';

		if ( '' === $sf_id && '' !== $product->get_sku( 'edit' ) ) {
			$rows = $client->query( 'SELECT Id FROM Product2 WHERE ProductCode = ' . Soql::quote( $product->get_sku( 'edit' ) ) . ' ORDER BY CreatedDate ASC LIMIT 1' );
			if ( ! is_wp_error( $rows ) && ! empty( $rows[0]['Id'] ) ) {
				$sf_id = $rows[0]['Id'];
			}
		}

		if ( '' !== $sf_id ) {
			if ( $update ) {
				$result = $client->update( 'Product2', $sf_id, $data );
				if ( is_wp_error( $result ) && in_array( $result->get_error_code(), array( 'wksfc_sf_not_found', 'wksfc_sf_entity_is_deleted' ), true ) ) {
					$sf_id = '';
				} elseif ( is_wp_error( $result ) ) {
					return $this->fail( $account, $product, 'Product2', $sf_id, $result, $data, $event, $start );
				}
			} else {
				$action = 'skipped';
			}
		}
		if ( '' === $sf_id ) {
			$action = 'create';
			$sf_id  = $client->create( 'Product2', $data );
			if ( is_wp_error( $sf_id ) ) {
				return $this->fail( $account, $product, 'Product2', '', $sf_id, $data, $event, $start );
			}
		}
		$map->set(
			array(
				'account_id' => $account->id,
				'wc_type'    => 'product',
				'wc_id'      => $product->get_id(),
				'sf_object'  => 'Product2',
				'sf_id'      => $sf_id,
			)
		);
		if ( 'skipped' !== $action ) {
			wksfc()->logger()->log(
				array(
					'account_id'  => $account->id,
					'wc_type'     => 'product',
					'wc_id'       => $product->get_id(),
					'sf_object'   => 'Product2',
					'sf_id'       => $sf_id,
					'action'      => $action,
					'event'       => $event,
					'status'      => 'success',
					'message'     => 'create' === $action ? __( 'Product created in Salesforce.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) : __( 'Product updated in Salesforce.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
					'request'     => $data,
					'duration_ms' => (int) ( ( microtime( true ) - $start ) * 1000 ),
				)
			);
		}
		return $sf_id;
	}

	/**
	 * Create / update a PricebookEntry.
	 *
	 * @param Client      $client       Client.
	 * @param \WC_Product $product      Product.
	 * @param string      $product2_id  Product2.
	 * @param string      $pricebook_id Pricebook2.
	 * @param float       $price        Unit price.
	 * @param bool        $update       Update price when it exists.
	 * @return string|\WP_Error PricebookEntry id.
	 */
	public function upsert_pricebook_entry( Client $client, \WC_Product $product, $product2_id, $pricebook_id, $price, $update = true ) {
		$account = $client->account();
		$map     = wksfc()->object_map();
		$type    = 'pbe:' . $pricebook_id;
		$sf_id   = $map->sf_id( $account->id, 0, $type, $product->get_id() );
		$start   = microtime( true );
		$data    = array(
			'UnitPrice' => round( (float) $price, 2 ),
			'IsActive'  => true,
		);

		if ( '' === $sf_id ) {
			$rows = $client->query( 'SELECT Id FROM PricebookEntry WHERE Pricebook2Id = ' . Soql::quote( $pricebook_id ) . ' AND Product2Id = ' . Soql::quote( $product2_id ) . ' LIMIT 1' );
			if ( ! is_wp_error( $rows ) && ! empty( $rows[0]['Id'] ) ) {
				$sf_id = $rows[0]['Id'];
			}
		}
		if ( '' !== $sf_id && $update ) {
			$result = $client->update( 'PricebookEntry', $sf_id, $data );
			if ( is_wp_error( $result ) ) {
				if ( in_array( $result->get_error_code(), array( 'wksfc_sf_not_found', 'wksfc_sf_entity_is_deleted' ), true ) ) {
					$sf_id = '';
				} else {
					return $this->fail( $account, $product, 'PricebookEntry', $sf_id, $result, $data, 'price_book', $start );
				}
			}
		}
		if ( '' === $sf_id ) {
			$create = array_merge(
				$data,
				array(
					'Pricebook2Id' => $pricebook_id,
					'Product2Id'   => $product2_id,
				)
			);

			/**
			 * Filter a new PricebookEntry (e.g. add CurrencyIsoCode on multi-currency orgs).
			 *
			 * @since 1.0.0
			 * @param array       $create  Fields.
			 * @param \WC_Product $product Product.
			 */
			$create = (array) apply_filters( 'wksfc_pricebook_entry_data', $create, $product );
			$sf_id  = $client->create( 'PricebookEntry', $create );
			if ( is_wp_error( $sf_id ) ) {
				return $this->fail( $account, $product, 'PricebookEntry', '', $sf_id, $create, 'price_book', $start );
			}
		}
		$map->set(
			array(
				'account_id' => $account->id,
				'wc_type'    => $type,
				'wc_id'      => $product->get_id(),
				'sf_object'  => 'PricebookEntry',
				'sf_id'      => $sf_id,
			)
		);
		return $sf_id;
	}

	/**
	 * Ensure Product2 + PricebookEntry exist for an order line (does not overwrite existing products).
	 *
	 * @param Client      $client       Client.
	 * @param \WC_Product $product      Product.
	 * @param string      $pricebook_id Price book of the Salesforce Order.
	 * @param float       $price        Unit price for a new entry.
	 * @return string|\WP_Error PricebookEntry id.
	 */
	public function ensure_pricebook_entry( Client $client, \WC_Product $product, $pricebook_id, $price ) {
		$account  = $client->account();
		$map      = wksfc()->object_map();
		$existing = $map->sf_id( $account->id, 0, 'pbe:' . $pricebook_id, $product->get_id() );
		if ( $existing ) {
			return $existing;
		}
		$product2 = $this->upsert_product2( $client, $product, false, 'order_line_item' );
		if ( is_wp_error( $product2 ) ) {
			return $product2;
		}
		$standard = $this->standard_pricebook_id( $client );
		if ( is_wp_error( $standard ) ) {
			return $standard;
		}
		// A product needs a standard price before it can have prices in other books.
		$std_entry = $this->upsert_pricebook_entry( $client, $product, $product2, $standard, (float) $product->get_price() ?: $price, false );
		if ( is_wp_error( $std_entry ) || $standard === $pricebook_id ) {
			return $std_entry;
		}
		return $this->upsert_pricebook_entry( $client, $product, $product2, $pricebook_id, $price, false );
	}

	/**
	 * Record a failure.
	 *
	 * @param Account     $account  Account.
	 * @param \WC_Product $product  Product.
	 * @param string      $object   Object.
	 * @param string      $sf_id    Id.
	 * @param \WP_Error   $error    Error.
	 * @param array       $request  Payload.
	 * @param string      $event    Event.
	 * @param float       $start    Start time.
	 * @return \WP_Error
	 */
	private function fail( Account $account, \WC_Product $product, $object, $sf_id, \WP_Error $error, array $request, $event, $start ) {
		if ( 'Product2' === $object ) {
			wksfc()->object_map()->set(
				array(
					'account_id' => $account->id,
					'wc_type'    => 'product',
					'wc_id'      => $product->get_id(),
					'sf_object'  => 'Product2',
					'sf_id'      => $sf_id,
					'status'     => 'error',
					'last_error' => $error->get_error_message(),
				)
			);
		}
		wksfc()->logger()->log(
			array(
				'account_id'  => $account->id,
				'wc_type'     => 'product',
				'wc_id'       => $product->get_id(),
				'sf_object'   => $object,
				'sf_id'       => $sf_id,
				'action'      => $sf_id ? 'update' : 'create',
				'event'       => $event,
				'status'      => 'error',
				'message'     => $error->get_error_message(),
				'request'     => $request,
				'response'    => $error->get_error_data(),
				'duration_ms' => (int) ( ( microtime( true ) - $start ) * 1000 ),
			)
		);
		return $error;
	}
}
