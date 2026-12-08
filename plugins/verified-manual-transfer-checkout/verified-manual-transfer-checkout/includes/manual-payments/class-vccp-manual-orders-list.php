<?php
/**
 * WooCommerce → Orders list integration for manual payments:
 *  - a coloured "Zelle — Awaiting payment" / "Cash App — Customer says sent" /
 *    "… — Confirmed" badge under the order status, and
 *  - a filter dropdown ("Zelle — awaiting payment", "Cash App — awaiting payment", …).
 *
 * Works with both order storage modes:
 *  - HPOS (admin.php?page=wc-orders): woocommerce_order_list_table_* hooks.
 *  - Legacy posts (edit.php?post_type=shop_order): restrict_manage_posts + request.
 *
 * @package VerifiedPayPalVenmoZelleCashAppCheckout
 * @since   1.0.0
 */

defined( 'ABSPATH' ) || exit;

final class VVZC_Manual_Orders_List {

	private const BADGE_HTML = array(
		'mark' => array( 'class' => true, 'title' => true ),
		'span' => array( 'class' => true ),
	);

	const QUERY_VAR = 'vccp_manual_filter';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function bootstrap() {
		// Badge under the status pill.
		add_action( 'manage_shop_order_posts_custom_column', array( __CLASS__, 'render_legacy_column' ), 20, 2 );
		add_action( 'admin_init', array( __CLASS__, 'register_hpos_column_hook' ) );

		// Filter dropdown.
		add_action( 'woocommerce_order_list_table_restrict_manage_orders', array( __CLASS__, 'render_hpos_filter' ), 20, 2 );
		add_action( 'restrict_manage_posts', array( __CLASS__, 'render_legacy_filter' ), 20, 2 );

		// Apply filter.
		add_filter( 'woocommerce_order_list_table_prepare_items_query_args', array( __CLASS__, 'filter_hpos_query' ) );
		add_filter( 'request', array( __CLASS__, 'filter_legacy_query' ) );
	}

	/**
	 * Filter options.
	 *
	 * @return array<string,string>
	 */
	public static function filter_options() {
		$options = array(
			'zelle_awaiting'   => __( 'Zelle — awaiting payment', 'verified-manual-transfer-checkout' ),
			'cashapp_awaiting' => __( 'Cash App — awaiting payment', 'verified-manual-transfer-checkout' ),
			'venmo_awaiting'   => __( 'Venmo — awaiting payment', 'verified-manual-transfer-checkout' ),
			'paypal_awaiting'  => __( 'PayPal — awaiting payment', 'verified-manual-transfer-checkout' ),
			'interac_awaiting' => __( 'Interac e-Transfer — awaiting payment', 'verified-manual-transfer-checkout' ),
			'reported'         => __( 'VERIFIED payments — customer says sent', 'verified-manual-transfer-checkout' ),
			'all_awaiting'     => __( 'VERIFIED payments — all awaiting', 'verified-manual-transfer-checkout' ),
		);

		/**
		 * Extra Orders-list filter options from add-ons (key => label).
		 *
		 * @since 1.57.2
		 * @param array $options Built-in options.
		 */
		return (array) apply_filters( 'vccp_manual_filter_options', $options );
	}

	/**
	 * Currently selected filter (validated).
	 *
	 * @return string
	 */
	private static function current_filter() {
		$value = isset( $_GET[ self::QUERY_VAR ] ) ? sanitize_key( wp_unslash( $_GET[ self::QUERY_VAR ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return array_key_exists( $value, self::filter_options() ) ? $value : '';
	}

	/**
	 * Translate a filter key into payment methods + whether only "reported" orders match.
	 *
	 * @param string $filter Filter key.
	 * @return array{0:string[],1:bool,2:array}
	 */
	private static function filter_spec( $filter ) {
		/**
		 * Let an add-on define its own filter: return [ methods[], reported_only, extra meta_query clauses[] ].
		 *
		 * @since 1.57.2
		 * @param array|null $spec   Null for built-in filters.
		 * @param string     $filter Filter key.
		 */
		$custom = apply_filters( 'vccp_manual_filter_spec', null, $filter );
		if ( is_array( $custom ) && isset( $custom[0], $custom[1] ) ) {
			return array( (array) $custom[0], (bool) $custom[1], isset( $custom[2] ) ? (array) $custom[2] : array() );
		}
		switch ( $filter ) {
			case 'zelle_awaiting':
				return array( array( VVZC_Manual_Payments::ZELLE_ID ), false, array() );
			case 'cashapp_awaiting':
				return array( array( VVZC_Manual_Payments::CASH_APP_ID ), false, array() );
			case 'venmo_awaiting':
				return array( array( VVZC_Manual_Payments::VENMO_ID ), false, array() );
			case 'paypal_awaiting':
				return array( array( VVZC_Manual_Payments::PAYPAL_ID ), false, array() );
			case 'interac_awaiting':
				return array( array( VVZC_Manual_Payments::INTERAC_ID ), false, array() );
			case 'reported':
				return array( VVZC_Manual_Payments::gateway_ids(), true, array() );
			default:
				return array( VVZC_Manual_Payments::gateway_ids(), false, array() );
		}
	}

	/*
	|--------------------------------------------------------------------------
	| Badge
	|--------------------------------------------------------------------------
	*/

	/**
	 * Badge HTML for an order ('' for non-manual or closed orders).
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public static function badge_html( $order ) {
		if ( ! $order || ! VVZC_Manual_Payments::is_manual_gateway( $order->get_payment_method() ) ) {
			return '';
		}
		$service = VVZC_Manual_Payments::service_name( $order->get_payment_method() );
		$brands  = array(
			VVZC_Manual_Payments::ZELLE_ID    => 'zelle',
			VVZC_Manual_Payments::CASH_APP_ID => 'cashapp',
			VVZC_Manual_Payments::VENMO_ID    => 'venmo',
			VVZC_Manual_Payments::PAYPAL_ID   => 'paypal',
			VVZC_Manual_Payments::INTERAC_ID  => 'interac',
		);
		$brand   = $brands[ $order->get_payment_method() ];

		if ( $order->is_paid() ) {
			$state = 'confirmed';
			$text  = __( 'Confirmed', 'verified-manual-transfer-checkout' );
		} elseif ( VVZC_Manual_Payments::is_awaiting_payment( $order ) ) {
			if ( 'reported' === $order->get_meta( '_vccp_manual_payment_state', true ) ) {
				$state = 'reported';
				$text  = __( 'Customer says sent', 'verified-manual-transfer-checkout' );
			} else {
				$state = 'awaiting';
				$text  = __( 'Awaiting payment', 'verified-manual-transfer-checkout' );
			}
		} else {
			return '';
		}

		/**
		 * Filter the Orders-list badge. Return [ 'state' => css modifier, 'text' => label ].
		 *
		 * @since 1.57.2
		 * @param array    $badge Badge.
		 * @param WC_Order $order Order.
		 */
		$badge = apply_filters( 'vccp_manual_badge', array( 'state' => $state, 'text' => $text ), $order );
		if ( is_array( $badge ) && isset( $badge['state'], $badge['text'] ) ) {
			$state = sanitize_html_class( (string) $badge['state'] );
			$text  = (string) $badge['text'];
		}

		return sprintf(
			'<mark class="vccp-mp-badge is-%1$s is-%2$s" title="%3$s"><span class="vccp-mp-badge__svc">%4$s</span> — %5$s</mark>',
			esc_attr( $brand ),
			esc_attr( $state ),
			esc_attr( sprintf( /* translators: %s: memo */ __( 'Payment memo: %s', 'verified-manual-transfer-checkout' ), VVZC_Manual_Payments::get_reference( $order ) ) ),
			esc_html( $service ),
			esc_html( $text )
		);
	}

	/**
	 * Legacy (posts) list: append the badge to the status column.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Order ID.
	 * @return void
	 */
	public static function render_legacy_column( $column, $post_id ) {
		if ( 'order_status' !== $column ) {
			return;
		}
		echo wp_kses( self::badge_html( wc_get_order( $post_id ) ), self::BADGE_HTML );
	}

	/**
	 * HPOS list: the hook name contains the screen ID, which is only known after WooCommerce loads.
	 *
	 * @return void
	 */
	public static function register_hpos_column_hook() {
		if ( ! function_exists( 'wc_get_page_screen_id' ) ) {
			return;
		}
		add_action( 'manage_' . wc_get_page_screen_id( 'shop-order' ) . '_custom_column', array( __CLASS__, 'render_hpos_column' ), 20, 2 );
	}

	/**
	 * HPOS list: append the badge to the status column.
	 *
	 * @param string   $column Column key.
	 * @param WC_Order $order  Order.
	 * @return void
	 */
	public static function render_hpos_column( $column, $order ) {
		if ( 'order_status' !== $column || ! is_a( $order, 'WC_Order' ) ) {
			return;
		}
		echo wp_kses( self::badge_html( $order ), self::BADGE_HTML );
	}

	/*
	|--------------------------------------------------------------------------
	| Filter dropdown
	|--------------------------------------------------------------------------
	*/

	/**
	 * Print the dropdown.
	 *
	 * @return void
	 */
	private static function render_filter_select() {
		$current = self::current_filter();
		?>
		<label class="screen-reader-text" for="vccp-manual-filter"><?php echo esc_html__( 'Filter by manual payment', 'verified-manual-transfer-checkout' ); ?></label>
		<select name="<?php echo esc_attr( self::QUERY_VAR ); ?>" id="vccp-manual-filter">
			<option value=""><?php echo esc_html__( 'All payment types', 'verified-manual-transfer-checkout' ); ?></option>
			<?php foreach ( self::filter_options() as $key => $label ) : ?>
				<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $current, $key ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	/**
	 * HPOS filter area.
	 *
	 * @param string $order_type Order type.
	 * @param string $which      top|bottom.
	 * @return void
	 */
	public static function render_hpos_filter( $order_type = 'shop_order', $which = 'top' ) {
		if ( 'shop_order' === $order_type && 'top' === $which ) {
			self::render_filter_select();
		}
	}

	/**
	 * Legacy filter area.
	 *
	 * @param string $post_type Post type.
	 * @param string $which     top|bottom.
	 * @return void
	 */
	public static function render_legacy_filter( $post_type = '', $which = 'top' ) {
		if ( 'shop_order' === $post_type && 'top' === $which ) {
			self::render_filter_select();
		}
	}

	/**
	 * HPOS: narrow the list query.
	 *
	 * @param array $args wc_get_orders-style args.
	 * @return array
	 */
	public static function filter_hpos_query( $args ) {
		$filter = self::current_filter();
		if ( '' === $filter ) {
			return $args;
		}
		list( $methods, $reported_only, $extra_meta ) = self::filter_spec( $filter );
		$args['payment_method'] = $methods;
		$args['status']         = array( 'wc-on-hold', 'wc-pending' );
		if ( $reported_only || $extra_meta ) {
			$meta_query = isset( $args['meta_query'] ) && is_array( $args['meta_query'] ) ? $args['meta_query'] : array(); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			if ( $reported_only ) {
				$meta_query[] = array(
					'key'   => '_vccp_manual_payment_state',
					'value' => 'reported',
				);
			}
			foreach ( $extra_meta as $clause ) {
				$meta_query[] = $clause;
			}
			$args['meta_query'] = $meta_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		}
		return $args;
	}

	/**
	 * Legacy: narrow the edit.php?post_type=shop_order query.
	 *
	 * @param array $vars Query vars.
	 * @return array
	 */
	public static function filter_legacy_query( $vars ) {
		global $typenow;
		if ( ! is_admin() || 'shop_order' !== $typenow ) {
			return $vars;
		}
		$filter = self::current_filter();
		if ( '' === $filter ) {
			return $vars;
		}
		list( $methods, $reported_only, $extra_meta ) = self::filter_spec( $filter );
		$meta_query   = isset( $vars['meta_query'] ) && is_array( $vars['meta_query'] ) ? $vars['meta_query'] : array(); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		$meta_query[] = array(
			'key'     => '_payment_method',
			'value'   => $methods,
			'compare' => 'IN',
		);
		if ( $reported_only ) {
			$meta_query[] = array(
				'key'   => '_vccp_manual_payment_state',
				'value' => 'reported',
			);
		}
		foreach ( $extra_meta as $clause ) {
			$meta_query[] = $clause;
		}
		$vars['meta_query']  = $meta_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		$vars['post_status'] = array( 'wc-on-hold', 'wc-pending' );
		return $vars;
	}
}
