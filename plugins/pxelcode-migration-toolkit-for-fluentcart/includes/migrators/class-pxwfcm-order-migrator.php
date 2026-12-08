<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Migrates WooCommerce orders — line items, addresses, transactions,
 * refunds, and applied coupon codes — into FluentCart's order tables.
 * Works with both HPOS and legacy post-based order storage since it
 * goes through wc_get_orders()/WC_Order, never raw postmeta.
 */
class PXWFCM_Order_Migrator extends PXWFCM_Migrator_Base {

	public function key() {
		return 'order';
	}

	public function total() {
		$ids = wc_get_orders( array( 'limit' => -1, 'return' => 'ids' ) );
		return is_array( $ids ) ? count( $ids ) : 0;
	}

	public function process_batch( $offset, $batch_size ) {
		$result = array( 'processed' => 0, 'skipped' => 0, 'errors' => 0 );

		$order_ids = wc_get_orders(
			array(
				'limit'   => $batch_size,
				'offset'  => $offset,
				'orderby' => 'ID',
				'order'   => 'ASC',
				'return'  => 'ids',
			)
		);

		foreach ( $order_ids as $wc_order_id ) {
			try {
				$order = wc_get_order( $wc_order_id );
				if ( ! $order || ! PXWFCM_Helper::is_real_order_status( $order->get_status() ) ) {
					$result['skipped']++;
					continue;
				}

				$existing_fc_id = PXWFCM_Helper::get_mapped_id( 'order', $wc_order_id );
				if ( $existing_fc_id ) {
					$result['skipped']++;
					continue;
				}

				$fc_order_id = $this->migrate_order( $order );
				PXWFCM_Helper::set_mapped_id( 'order', $wc_order_id, $fc_order_id );
				PXWFCM_Writer::update_post_meta( $wc_order_id, '_fcart_migrated_id', $fc_order_id );

				if ( PXWFCM_Writer::is_dry_run() ) {
					$this->log( '[DRY RUN] Would migrate order #' . $wc_order_id . ' (' . $order->get_status() . ')' );
				}

				$result['processed']++;
			} catch ( Exception $e ) {
				$result['errors']++;
				$this->log( 'Order #' . $wc_order_id . ': ' . $e->getMessage(), 'error' );
			}
		}

		return $result;
	}

	protected function migrate_order( $order ) {
		$email = strtolower( trim( $order->get_billing_email() ) );
		$customer_id = PXWFCM_Helper::get_mapped_id( 'customer_by_email_hash', crc32( $email ) );
		if ( ! $customer_id ) {
			$customer_id = PXWFCM_Customer_Migrator::ensure_customer_for_email(
				$email,
				trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() )
			);
		}

		$has_refunds     = $order->get_total_refunded() > 0;
		$is_full_refund  = $has_refunds && $order->get_total_refunded() >= $order->get_total();
		$status          = $has_refunds
			? ( $is_full_refund ? 'refunded' : 'partial-refund' )
			: PXWFCM_Helper::map_order_status( $order->get_status() );
		$payment_status  = $has_refunds
			? PXWFCM_Helper::map_payment_status( 'refunded', ! $is_full_refund )
			: PXWFCM_Helper::map_payment_status( $order->get_status() );

		$fulfillment_types = array();
		foreach ( $order->get_items() as $item ) {
			$product = $item->get_product();
			$fulfillment_types[] = PXWFCM_Helper::fulfillment_type_for_product( $product );
		}
		$fulfillment_types = array_unique( $fulfillment_types );
		$fulfillment       = count( $fulfillment_types ) > 1 ? 'mixed' : ( $fulfillment_types ? $fulfillment_types[0] : 'physical' );

		$orders_table = PXWFCM_Helper::table( 'orders' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input).
		$fc_order_id = PXWFCM_Writer::db_insert(
			$orders_table,
			array(
				'status'                 => $status,
				'invoice_no'             => (string) $order->get_order_number(),
				'fulfillment_type'       => $fulfillment,
				'type'                   => 'payment',
				'mode'                   => 'live',
				'shipping_status'        => $order->has_shipping_address() ? 'unshipped' : '',
				'customer_id'            => $customer_id,
				'payment_method'         => $order->get_payment_method() ?: 'manual',
				'payment_status'         => $payment_status,
				'payment_method_title'   => $order->get_payment_method_title(),
				'currency'               => $order->get_currency(),
				'subtotal'               => PXWFCM_Helper::to_cents( $order->get_subtotal() ),
				'discount_tax'           => 0,
				'manual_discount_total'  => 0,
				'coupon_discount_total'  => PXWFCM_Helper::to_cents( $order->get_total_discount() ),
				'shipping_tax'           => PXWFCM_Helper::to_cents( $order->get_shipping_tax() ),
				'shipping_total'         => PXWFCM_Helper::to_cents( $order->get_shipping_total() ),
				'tax_total'              => PXWFCM_Helper::to_cents( $order->get_total_tax() ),
				'total_amount'           => PXWFCM_Helper::to_cents( $order->get_total() ),
				'total_paid'             => PXWFCM_Helper::to_cents( $order->get_total() - $order->get_total_refunded() ),
				'total_refund'           => PXWFCM_Helper::to_cents( $order->get_total_refunded() ),
				'rate'                   => 1.0000,
				'tax_behavior'           => 1,
				'note'                   => '',
				'ip_address'             => $order->get_customer_ip_address(),
				'completed_at'           => $order->get_date_completed() ? $order->get_date_completed()->date( 'Y-m-d H:i:s' ) : null,
				'refunded_at'            => $has_refunds ? current_time( 'mysql' ) : null,
				'uuid'                   => PXWFCM_Helper::uuid(),
				'created_at'             => $order->get_date_created() ? $order->get_date_created()->date( 'Y-m-d H:i:s' ) : current_time( 'mysql' ),
				'updated_at'             => current_time( 'mysql' ),
			)
		);

		$this->insert_addresses( $fc_order_id, $order );
		$this->insert_items( $fc_order_id, $order );
		$this->insert_transactions( $fc_order_id, $order );
		$this->insert_coupons( $fc_order_id, $customer_id, $order );

		return $fc_order_id;
	}

	protected function insert_addresses( $fc_order_id, $order ) {
		$table = PXWFCM_Helper::table( 'order_addresses' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input).
		PXWFCM_Writer::db_insert(
			$table,
			array(
				'order_id'  => $fc_order_id,
				'type'      => 'billing',
				'name'      => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
				'address_1' => $order->get_billing_address_1(),
				'address_2' => $order->get_billing_address_2(),
				'city'      => $order->get_billing_city(),
				'state'     => $order->get_billing_state(),
				'postcode'  => $order->get_billing_postcode(),
				'country'   => $order->get_billing_country(),
				'created_at' => current_time( 'mysql' ),
				'updated_at' => current_time( 'mysql' ),
			)
		);

		if ( $order->has_shipping_address() ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input).
			PXWFCM_Writer::db_insert(
				$table,
				array(
					'order_id'  => $fc_order_id,
					'type'      => 'shipping',
					'name'      => trim( $order->get_shipping_first_name() . ' ' . $order->get_shipping_last_name() ),
					'address_1' => $order->get_shipping_address_1(),
					'address_2' => $order->get_shipping_address_2(),
					'city'      => $order->get_shipping_city(),
					'state'     => $order->get_shipping_state(),
					'postcode'  => $order->get_shipping_postcode(),
					'country'   => $order->get_shipping_country(),
					'created_at' => current_time( 'mysql' ),
					'updated_at' => current_time( 'mysql' ),
				)
			);
		}
	}

	protected function insert_items( $fc_order_id, $order ) {
		$table = PXWFCM_Helper::table( 'order_items' );
		$index = 0;

		foreach ( $order->get_items() as $item ) {
			/** @var WC_Order_Item_Product $item */
			$wc_product_id   = $item->get_product_id();
			$wc_variation_id = $item->get_variation_id();

			$fc_post_id = PXWFCM_Helper::get_mapped_id( 'product', $wc_product_id );
			$fc_var_id  = $wc_variation_id
				? PXWFCM_Helper::get_mapped_id( 'product_variation', $wc_variation_id )
				: PXWFCM_Helper::get_mapped_id( 'product_variation', $wc_product_id ); // simple product's own variation row

			$product     = $item->get_product();
			$fulfillment = PXWFCM_Helper::fulfillment_type_for_product( $product );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input).
			PXWFCM_Writer::db_insert(
				$table,
				array(
					'order_id'         => $fc_order_id,
					'post_id'          => $fc_post_id,
					'fulfillment_type' => $fulfillment,
					'payment_type'     => 'onetime',
					'post_title'       => $item->get_name(),
					'title'            => $item->get_name(),
					'object_id'        => $fc_var_id ?: null,
					'cart_index'       => $index,
					'quantity'         => (int) $item->get_quantity(),
					'unit_price'       => $item->get_quantity() ? PXWFCM_Helper::to_cents( $item->get_subtotal() / $item->get_quantity() ) : 0,
					'subtotal'         => PXWFCM_Helper::to_cents( $item->get_subtotal() ),
					'tax_amount'       => PXWFCM_Helper::to_cents( $item->get_total_tax() ),
					'discount_total'   => PXWFCM_Helper::to_cents( $item->get_subtotal() - $item->get_total() ),
					'line_total'       => PXWFCM_Helper::to_cents( $item->get_total() ),
					'refund_total'     => 0,
					'rate'             => 1,
					'created_at'       => current_time( 'mysql' ),
					'updated_at'       => current_time( 'mysql' ),
				)
			);
			$index++;
		}
	}

	protected function insert_transactions( $fc_order_id, $order ) {
		$table = PXWFCM_Helper::table( 'order_transactions' );

		$paid_amount = $order->get_total() - $order->get_total_refunded();
		if ( $paid_amount > 0 || $order->get_transaction_id() ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input).
			PXWFCM_Writer::db_insert(
				$table,
				array(
					'order_id'          => $fc_order_id,
					'order_type'        => 'payment',
					'transaction_type'  => 'charge',
					'vendor_charge_id'  => $order->get_transaction_id(),
					'payment_method'    => $order->get_payment_method() ?: 'manual',
					'payment_mode'      => 'live',
					'status'            => in_array( $order->get_status(), array( 'completed', 'processing' ), true ) ? 'paid' : $order->get_status(),
					'currency'          => $order->get_currency(),
					'total'             => PXWFCM_Helper::to_cents( $order->get_total() ),
					'rate'              => 1,
					'uuid'              => PXWFCM_Helper::uuid(),
					'created_at'        => $order->get_date_paid() ? $order->get_date_paid()->date( 'Y-m-d H:i:s' ) : current_time( 'mysql' ),
					'updated_at'        => current_time( 'mysql' ),
				)
			);
		}

		foreach ( $order->get_refunds() as $refund ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input).
			PXWFCM_Writer::db_insert(
				$table,
				array(
					'order_id'          => $fc_order_id,
					'order_type'        => 'payment',
					'transaction_type'  => 'refund',
					'payment_method'    => $order->get_payment_method() ?: 'manual',
					'payment_mode'      => 'live',
					'status'            => 'refunded',
					'currency'          => $order->get_currency(),
					'total'             => PXWFCM_Helper::to_cents( abs( $refund->get_amount() ) ),
					'rate'              => 1,
					'uuid'              => PXWFCM_Helper::uuid(),
					'created_at'        => $refund->get_date_created() ? $refund->get_date_created()->date( 'Y-m-d H:i:s' ) : current_time( 'mysql' ),
					'updated_at'        => current_time( 'mysql' ),
				)
			);
		}
	}

	protected function insert_coupons( $fc_order_id, $customer_id, $order ) {
		$table = PXWFCM_Helper::table( 'applied_coupons' );

		foreach ( $order->get_items( 'coupon' ) as $coupon_item ) {
			/** @var WC_Order_Item_Coupon $coupon_item */
			$code      = $coupon_item->get_code();
			$coupon_id = wc_get_coupon_id_by_code( $code );
			$fc_coupon_id = $coupon_id ? PXWFCM_Helper::get_mapped_id( 'coupon', $coupon_id ) : null;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- FluentCart's own table, name built from PXWFCM_Helper::table() (not user input).
			PXWFCM_Writer::db_insert(
				$table,
				array(
					'order_id'    => $fc_order_id,
					'coupon_id'   => $fc_coupon_id ?: null,
					'customer_id' => $customer_id,
					'code'        => $code,
					'amount'      => (float) $coupon_item->get_discount(),
					'created_at'  => current_time( 'mysql' ),
					'updated_at'  => current_time( 'mysql' ),
				)
			);
		}
	}
}
