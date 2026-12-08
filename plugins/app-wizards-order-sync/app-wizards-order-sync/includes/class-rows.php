<?php
/**
 * Column definitions and turning an order into a sheet row.
 *
 * @package AppWizards\OrdersToGoogleSheets
 */

namespace AppWizards\OrdersToGoogleSheets;

defined( 'ABSPATH' ) || exit;

/**
 * Row builder.
 */
class Rows {

	const KEY = 'order_id';


	/** Columns that hold identifiers, not amounts: always sent as text. */

	const TEXT_COLUMNS = array( 'phone', 'transaction_id' );

	/**
	 * Every available column: key => [header, callback( WC_Order ): mixed].
	 *
	 * @return array
	 */
	public static function columns() {
		$money = static function ( $value ) {
			return round( (float) $value, wc_get_price_decimals() );
		};
		$date  = static function ( $dt ) {
			return $dt instanceof \WC_DateTime ? $dt->date_i18n( 'Y-m-d H:i:s' ) : '';
		};
		$cols = array(
			'order_id'         => array( __( 'Order ID', 'app-wizards-order-sync' ), static function ( $o ) { return $o->get_id(); } ),
			'order_number'     => array( __( 'Order number', 'app-wizards-order-sync' ), static function ( $o ) { return (string) $o->get_order_number(); } ),
			'date'             => array( __( 'Date', 'app-wizards-order-sync' ), static function ( $o ) use ( $date ) { return $date( $o->get_date_created() ); } ),
			'status'           => array( __( 'Status', 'app-wizards-order-sync' ), static function ( $o ) { return wc_get_order_status_name( $o->get_status() ); } ),
			'customer'         => array( __( 'Customer', 'app-wizards-order-sync' ), static function ( $o ) { return trim( $o->get_formatted_billing_full_name() ); } ),
			'email'            => array( __( 'Email', 'app-wizards-order-sync' ), static function ( $o ) { return $o->get_billing_email(); } ),
			'phone'            => array( __( 'Phone', 'app-wizards-order-sync' ), static function ( $o ) { return (string) $o->get_billing_phone(); } ),
			'country'          => array( __( 'Country', 'app-wizards-order-sync' ), static function ( $o ) { return $o->get_billing_country(); } ),
			'city'             => array( __( 'City', 'app-wizards-order-sync' ), static function ( $o ) { return $o->get_billing_city(); } ),
			'items'            => array( __( 'Items', 'app-wizards-order-sync' ), array( __CLASS__, 'items_summary' ) ),
			'item_count'       => array( __( 'Item count', 'app-wizards-order-sync' ), static function ( $o ) { return (int) $o->get_item_count(); } ),
			'subtotal'         => array( __( 'Subtotal', 'app-wizards-order-sync' ), static function ( $o ) use ( $money ) { return $money( $o->get_subtotal() ); } ),
			'discount'         => array( __( 'Discount', 'app-wizards-order-sync' ), static function ( $o ) use ( $money ) { return $money( $o->get_total_discount() ); } ),
			'shipping'         => array( __( 'Shipping', 'app-wizards-order-sync' ), static function ( $o ) use ( $money ) { return $money( $o->get_shipping_total() ); } ),
			'tax'              => array( __( 'Tax', 'app-wizards-order-sync' ), static function ( $o ) use ( $money ) { return $money( $o->get_total_tax() ); } ),
			'refunded'         => array( __( 'Refunded', 'app-wizards-order-sync' ), static function ( $o ) use ( $money ) { return $money( $o->get_total_refunded() ); } ),
			'total'            => array( __( 'Total', 'app-wizards-order-sync' ), static function ( $o ) use ( $money ) { return $money( $o->get_total() ); } ),
			'currency'         => array( __( 'Currency', 'app-wizards-order-sync' ), static function ( $o ) { return $o->get_currency(); } ),
			'payment_method'   => array( __( 'Payment method', 'app-wizards-order-sync' ), static function ( $o ) { return $o->get_payment_method_title(); } ),
			'shipping_method'  => array( __( 'Shipping method', 'app-wizards-order-sync' ), static function ( $o ) { return $o->get_shipping_method(); } ),
			'customer_note'    => array( __( 'Customer note', 'app-wizards-order-sync' ), static function ( $o ) { return $o->get_customer_note(); } ),
		);
		/**
		 * Every column an order can be sent with: key => [header, callback( WC_Order ): mixed].
		 *
		 * @param array $cols Columns.
		 */
		return apply_filters( 'otgs_columns', $cols );
	}

	/**
	 * The columns sent unless something chooses others.
	 *
	 * @return string[]
	 */
	public static function default_columns() {
		return array( 'order_id', 'order_number', 'date', 'status', 'customer', 'email', 'phone', 'country', 'city', 'items', 'item_count', 'subtotal', 'discount', 'shipping', 'tax', 'refunded', 'total', 'currency', 'payment_method', 'shipping_method', 'customer_note' );
	}

	/**
	 * Columns in use, Order ID always first.
	 *
	 * @return string[]
	 */
	public static function selected() {
		$all = self::columns();
		/**
		 * The column keys to send, in order. Order ID is always sent first and need not be listed.
		 *
		 * @param string[] $keys Column keys.
		 */
		$chosen = apply_filters( 'otgs_selected_columns', self::default_columns() );
		$chosen = array_values( array_filter( is_array( $chosen ) ? $chosen : array(), static function ( $key ) use ( $all ) {
			return is_string( $key ) && isset( $all[ $key ] ) && self::KEY !== $key;
		} ) );
		return array_merge( array( self::KEY ), $chosen );
	}

	/**
	 * Extra columns read from order meta: meta key => header.
	 *
	 * @return array
	 */
	public static function meta_columns() {
		/**
		 * Order meta fields to send as extra columns, after the chosen ones.
		 *
		 * @param array $columns meta key => column header.
		 */
		$columns = apply_filters( 'otgs_meta_columns', array() );
		$out     = array();
		foreach ( is_array( $columns ) ? $columns : array() as $key => $header ) {
			if ( is_string( $key ) && '' !== $key && is_string( $header ) && '' !== $header ) {
				$out[ $key ] = $header;
			}
		}
		return $out;
	}

	/**
	 * Header labels in order.
	 *
	 * @return string[]
	 */
	public static function headers() {
		$all     = self::columns();
		$headers = array();
		foreach ( self::selected() as $key ) {
			$headers[] = $all[ $key ][0];
		}
		return array_merge( $headers, array_values( self::meta_columns() ) );
	}

	/**
	 * Header of the key column.
	 *
	 * @return string
	 */
	public static function key_header() {
		return self::columns()[ self::KEY ][0];
	}

	/**
	 * One order as header => value.
	 *
	 * @param \WC_Order $order Order.
	 * @return array
	 */
	public static function row( $order ) {
		$all = self::columns();
		$row = array();
		foreach ( self::selected() as $key ) {
			$row[ $all[ $key ][0] ] = self::cell( call_user_func( $all[ $key ][1], $order ), in_array( $key, self::TEXT_COLUMNS, true ) );
		}
		foreach ( self::meta_columns() as $meta_key => $header ) {
			$value          = $order->get_meta( $meta_key );
			$row[ $header ] = self::cell( is_scalar( $value ) ? $value : wp_json_encode( $value ) );
		}
		return apply_filters( 'otgs_row', $row, $order );
	}

	/**
	 * Make a value safe for a spreadsheet cell. Numbers stay numbers; text that a spreadsheet would
	 * treat as a formula or mangle as a number (=…, +…, -…, @…, leading-zero digits, more digits than a
	 * sheet can hold, 1E5) is forced to text. Identifier columns (phone, transaction ID) are always text.
	 *
	 * @param mixed $value Value.
	 * @param bool  $text  Always send as text.
	 * @return mixed
	 */
	public static function cell( $value, $text = false ) {
		if ( is_int( $value ) || is_float( $value ) ) {
			return $value;
		}
		$value = (string) $value;
		// WooCommerce returns some values HTML-escaped (formatted addresses, titles); a sheet wants plain text.
		$value = mb_substr( html_entity_decode( wp_strip_all_tags( $value ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ), 0, 5000 );
		if ( '' === $value ) {
			return '';
		}
		if ( in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) || preg_match( '/^0\d+$/', $value ) ) {
			return "'" . $value;
		}
		// A sheet keeps 15 digits of a number and reads 1E5 as 100000.
		if ( $text || preg_match( '/^\d{16,}$/', $value ) || preg_match( '/^\d+[eE]\d+$/', $value ) ) {
			return "'" . $value;
		}
		return $value;
	}

	/**
	 * "2 × Hoodie (Blue, L), 1 × Cap".
	 *
	 * @param \WC_Order $order Order.
	 * @return string
	 */
	public static function items_summary( $order ) {
		$parts = array();
		foreach ( $order->get_items() as $item ) {
			$parts[] = $item->get_quantity() . ' × ' . $item->get_name();
		}
		return implode( ', ', $parts );
	}
}
