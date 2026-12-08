<?php
/**
 * Order helpers: invoice data snapshot, numbering, VAT number lookup.
 *
 * All reads and writes go through the WC_Order object, so the plugin works with both
 * the legacy posts storage and High-Performance Order Storage (HPOS).
 *
 * @package Invoice_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Invoice data for orders.
 */
class IFW_Order {

	/**
	 * Order meta keys of the invoice snapshot. The names are kept from version 2.x so
	 * existing invoices keep their data.
	 */
	const SNAPSHOT_KEYS = array(
		'get_date_created',
		'get_date_complate',
		'ifv_customer',
		'ifv_city',
		'ifv_address',
		'ifv_order_id',
		'ifv_customer_name',
		'ifv_customer_product',
		'ifv_get_total',
		'ifv_get_price',
		'ifv_get_fee',
		'ifv_get_procent',
		'ifv_place',
		'ifv_get_payment_method',
		'ifv_get_base_price',
		'ifv_get_footer_all_country',
	);

	/**
	 * Order statuses (without "wc-" prefix) for which invoices can be issued.
	 *
	 * @return string[]
	 */
	public static function allowed_statuses() {
		$statuses = get_option( 'ifw_invoice_statuses', array( 'completed' ) );
		if ( ! is_array( $statuses ) || empty( $statuses ) ) {
			$statuses = array( 'completed' );
		}
		return (array) apply_filters( 'ifw_invoice_statuses', $statuses );
	}

	/**
	 * Whether an invoice can be created for the order.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	public static function can_invoice( $order ) {
		return $order instanceof WC_Order && $order->has_status( self::allowed_statuses() );
	}

	/**
	 * Invoice number of an order.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public static function invoice_number( $order ) {
		return (string) $order->get_meta( 'invoice_number' );
	}

	/**
	 * Whether the invoice is activated (shown in the orders list / stored as a file).
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	public static function is_active( $order ) {
		return in_array( $order->get_meta( 'ifv_activate_invoice' ), array( 'yes', 'yes_order_list' ), true );
	}

	/**
	 * Find other orders that already use an invoice number.
	 *
	 * @param string $number     Invoice number.
	 * @param int    $exclude_id Order ID to ignore.
	 * @return int[]
	 */
	public static function orders_with_number( $number, $exclude_id = 0 ) {
		if ( '' === (string) $number ) {
			return array();
		}
		if ( self::hpos_enabled() ) {
			$ids = wc_get_orders(
				array(
					'type'       => 'shop_order',
					'status'     => array_merge( array_keys( wc_get_order_statuses() ), array( 'trash' ) ),
					'limit'      => 5,
					'return'     => 'ids',
					'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
						array(
							'key'   => 'invoice_number',
							'value' => (string) $number,
						),
					),
				)
			);
		} else {
			global $wpdb;
			$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"SELECT pm.post_id FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
					WHERE pm.meta_key = 'invoice_number' AND pm.meta_value = %s AND p.post_type = 'shop_order' LIMIT 5",
					(string) $number
				)
			);
		}
		return array_values( array_diff( array_map( 'intval', (array) $ids ), array( (int) $exclude_id ) ) );
	}

	/**
	 * Whether WooCommerce uses High-Performance Order Storage.
	 *
	 * @return bool
	 */
	public static function hpos_enabled() {
		return class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
	}

	/**
	 * Increment an invoice number, keeping prefix and leading zeros ("0000000009" -> "0000000010", "INV-099" -> "INV-100").
	 *
	 * @param string $number Number.
	 * @return string
	 */
	public static function increment_number( $number ) {
		$number = (string) $number;
		if ( ! preg_match( '/^(.*?)(\d+)$/', $number, $m ) ) {
			return $number . '1';
		}
		$digits = $m[2];
		$next   = (string) ( (int) ltrim( $digits, '0' ) + 1 );
		return $m[1] . str_pad( $next, strlen( $digits ), '0', STR_PAD_LEFT );
	}

	/**
	 * Compare two invoice numbers that share the same prefix.
	 *
	 * @param string $a Number.
	 * @param string $b Number.
	 * @return int|null Comparison result, or null when they are not comparable.
	 */
	private static function compare_numbers( $a, $b ) {
		if ( ! preg_match( '/^(.*?)(\d+)$/', (string) $a, $ma ) || ! preg_match( '/^(.*?)(\d+)$/', (string) $b, $mb ) || $ma[1] !== $mb[1] ) {
			return null;
		}
		$na = ltrim( $ma[2], '0' );
		$nb = ltrim( $mb[2], '0' );
		if ( strlen( $na ) !== strlen( $nb ) ) {
			return strlen( $na ) <=> strlen( $nb );
		}
		return strcmp( $na, $nb );
	}

	/**
	 * Suggested next invoice number.
	 *
	 * @return string
	 */
	public static function next_number() {
		return (string) get_option( 'ifw_next_number', '' );
	}

	/**
	 * After a number is used, move the counter past it.
	 *
	 * @param string $used Number that was assigned.
	 */
	public static function bump_counter( $used ) {
		$next = self::next_number();
		$cmp  = self::compare_numbers( $used, $next );
		if ( '' === $next || ( null !== $cmp && $cmp >= 0 ) ) {
			update_option( 'ifw_next_number', self::increment_number( $used ), false );
		}
	}

	/**
	 * Assign the next free invoice number to an order (used by automatic numbering).
	 *
	 * @param WC_Order $order Order.
	 * @return string Assigned number or empty string.
	 */
	public static function assign_next_number( $order ) {
		if ( '' !== self::invoice_number( $order ) ) {
			return self::invoice_number( $order );
		}
		if ( ! self::lock() ) {
			return '';
		}
		$number = self::next_number();
		if ( '' === $number ) {
			$number = '0000000001';
		}
		// Skip numbers that are already used (e.g. entered manually).
		$guard = 0;
		while ( self::orders_with_number( $number, $order->get_id() ) && $guard < 1000 ) {
			$number = self::increment_number( $number );
			++$guard;
		}
		$order->update_meta_data( 'invoice_number', $number );
		$order->save();
		update_option( 'ifw_next_number', self::increment_number( $number ), false );
		self::unlock();
		return $number;
	}

	/**
	 * Simple cross-request lock for invoice numbering.
	 *
	 * @return bool
	 */
	private static function lock() {
		for ( $i = 0; $i < 50; $i++ ) {
			if ( add_option( 'ifw_number_lock', time(), '', 'no' ) ) {
				return true;
			}
			$since = (int) get_option( 'ifw_number_lock' );
			if ( $since && time() - $since > 30 ) {
				delete_option( 'ifw_number_lock' );
				continue;
			}
			usleep( 100000 );
			wp_cache_delete( 'ifw_number_lock', 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}
		return false;
	}

	/**
	 * Release the numbering lock.
	 */
	private static function unlock() {
		delete_option( 'ifw_number_lock' );
	}

	/**
	 * Customer VAT number, looking at all places it may have been stored.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public static function vat_number( $order ) {
		foreach ( array( 'vat_number', '_vat_number', '_wc_other/invoice-for-woocommerce/vat-number', '_billing_vat_number' ) as $key ) {
			$value = $order->get_meta( $key );
			if ( is_string( $value ) && '' !== trim( $value ) ) {
				return trim( $value );
			}
		}
		return '';
	}

	/**
	 * Country name for a WooCommerce country code.
	 *
	 * @param string $code Country code.
	 * @return string
	 */
	public static function country_name( $code ) {
		$countries = WC()->countries ? WC()->countries->get_countries() : array();
		return isset( $countries[ $code ] ) ? html_entity_decode( $countries[ $code ], ENT_QUOTES, 'UTF-8' ) : (string) $code;
	}

	/**
	 * VAT rate(s) of the order as text, e.g. "20%" or "20%, 9%". "0%" when there is no tax.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public static function tax_percent( $order ) {
		if ( (float) $order->get_total_tax() <= 0 ) {
			return '0%';
		}
		$rates = array();
		foreach ( $order->get_taxes() as $tax ) {
			$percent = null;
			if ( is_callable( array( $tax, 'get_rate_percent' ) ) && null !== $tax->get_rate_percent() && '' !== $tax->get_rate_percent() ) {
				$percent = (float) $tax->get_rate_percent();
			} elseif ( $tax->get_rate_id() ) {
				$percent = (float) WC_Tax::get_rate_percent_value( $tax->get_rate_id() );
			}
			if ( null !== $percent ) {
				$rates[] = rtrim( rtrim( number_format( $percent, 2, '.', '' ), '0' ), '.' ) . '%';
			}
		}
		$rates = array_unique( $rates );
		if ( $rates ) {
			return implode( ', ', $rates );
		}
		// Fallback: effective rate.
		$base = (float) $order->get_total() - (float) $order->get_total_tax();
		return $base > 0 ? number_format( ( (float) $order->get_total_tax() * 100 ) / $base, 0, '.', '' ) . '%' : '0%';
	}

	/**
	 * Invoice lines calculated from the order: products, shipping, fees and discount.
	 * Unit prices are without tax, so the lines add up to the tax base.
	 *
	 * @param WC_Order $order Order.
	 * @return array<int,array{name:string,qty:string,price:string}>
	 */
	public static function build_items( $order ) {
		$lines = array();
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			$lines[] = array(
				'name'  => wp_strip_all_tags( $item->get_name() ),
				'qty'   => (string) wc_stock_amount( $item->get_quantity() ),
				'price' => ifw_format_amount( $order->get_item_subtotal( $item, false, false ) ),
			);
		}
		foreach ( $order->get_items( 'shipping' ) as $item ) {
			if ( (float) $item->get_total() == 0.0 ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual
				continue;
			}
			$lines[] = array(
				'name'  => wp_strip_all_tags( $item->get_name() ),
				'qty'   => '1',
				'price' => ifw_format_amount( $item->get_total() ),
			);
		}
		foreach ( $order->get_items( 'fee' ) as $item ) {
			$lines[] = array(
				'name'  => wp_strip_all_tags( $item->get_name() ),
				'qty'   => '1',
				'price' => ifw_format_amount( $item->get_total() ),
			);
		}
		$discount = (float) $order->get_total_discount( true );
		if ( $discount > 0 ) {
			$lines[] = array(
				'name'  => (string) get_option( 'ifw_label_discount', 'Discount' ),
				'qty'   => '1',
				'price' => ifw_format_amount( -$discount ),
			);
		}
		return apply_filters( 'ifw_invoice_items', $lines, $order );
	}

	/**
	 * Invoice lines: the stored snapshot if there is one, otherwise calculated live
	 * (invoices created with version 2.x have no stored lines).
	 *
	 * @param WC_Order $order Order.
	 * @return array
	 */
	public static function items( $order ) {
		$stored = $order->get_meta( '_ifw_items' );
		if ( is_string( $stored ) && '' !== $stored ) {
			$decoded = json_decode( $stored, true );
			if ( is_array( $decoded ) ) {
				return $decoded;
			}
		}
		return self::build_items( $order );
	}

	/**
	 * Whether the order already has invoice data saved.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	public static function has_snapshot( $order ) {
		return '' !== (string) $order->get_meta( 'ifv_get_total' ) || '' !== (string) $order->get_meta( '_ifw_items' );
	}

	/**
	 * Save the invoice data (customer, totals, lines) from the current order state.
	 * Uses the same meta keys as version 2.x.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function snapshot( $order ) {
		$created   = $order->get_date_created();
		$completed = $order->get_date_completed() ? $order->get_date_completed() : ( $order->get_date_paid() ? $order->get_date_paid() : $created );
		$company   = $order->get_billing_company();
		$name      = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
		$country   = $order->get_billing_country();
		$base      = (float) $order->get_total() - (float) $order->get_total_tax();
		$product_names = array();
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			$product_names[] = $item->get_name();
		}

		$data = array(
			'get_date_created'           => $created ? $created->date_i18n( 'd-m-Y' ) : '',
			'get_date_complate'          => $completed ? $completed->date_i18n( 'd-m-Y' ) : '',
			'ifv_customer'               => '' !== $company ? $company : $name,
			'ifv_city'                   => '' !== $order->get_billing_city() ? $order->get_billing_city() . ( $country ? ', ' . self::country_name( $country ) : '' ) : '',
			'ifv_address'                => trim( $order->get_billing_address_1() . ' ' . $order->get_billing_address_2() . ' ' . $order->get_billing_postcode() ),
			'ifv_order_id'               => (string) $order->get_order_number(),
			'ifv_customer_name'          => $name,
			'ifv_customer_product'       => implode( ', ', $product_names ),
			'ifv_get_total'              => (string) $order->get_total(),
			'ifv_get_price'              => ifw_format_amount( $base ),
			'ifv_get_base_price'         => ifw_format_amount( $base ),
			'ifv_get_fee'                => ifw_format_amount( $order->get_total_tax() ),
			'ifv_get_procent'            => self::tax_percent( $order ),
			'ifv_place'                  => $country ? self::country_name( $country ) : '',
			'ifv_get_payment_method'     => $order->get_payment_method_title() ? $order->get_payment_method_title() : $order->get_payment_method(),
			'ifv_get_footer_all_country' => (string) get_option( 'field_48', '' ),
		);
		$data = apply_filters( 'ifw_invoice_snapshot', $data, $order );

		foreach ( $data as $key => $value ) {
			$order->update_meta_data( $key, sanitize_text_field( (string) $value ) );
		}
		$order->update_meta_data( '_ifw_items', wp_json_encode( self::build_items( $order ), JSON_UNESCAPED_UNICODE ) );
		$order->save_meta_data();
	}
}
