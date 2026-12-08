<?php
/**
 * Adds a Profit column to the orders list (HPOS and legacy screens)
 * and a Cost column + "missing cost" filter to the products list.
 */

defined( 'ABSPATH' ) || exit;

class TFML_List_Columns {

	public static function init(): void {
		// Orders list — HPOS screen.
		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( __CLASS__, 'add_order_column' ) );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( __CLASS__, 'render_order_column_hpos' ), 10, 2 );

		// Orders list — legacy post table.
		add_filter( 'manage_edit-shop_order_columns', array( __CLASS__, 'add_order_column' ) );
		add_action( 'manage_shop_order_posts_custom_column', array( __CLASS__, 'render_order_column_legacy' ), 10, 2 );

		// Products list. Priority 99 so WooCommerce core's own Cost column
		// (added in newer WC when COGS is enabled) is already present and we
		// can avoid duplicating it.
		add_filter( 'manage_edit-product_columns', array( __CLASS__, 'add_product_column' ), 99 );
		add_action( 'manage_product_posts_custom_column', array( __CLASS__, 'render_product_column' ), 10, 2 );
		add_action( 'restrict_manage_posts', array( __CLASS__, 'product_filter_dropdown' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'apply_product_filter' ) );

		// Quick edit support for the cost field.
		add_action( 'woocommerce_product_quick_edit_end', array( __CLASS__, 'quick_edit_field' ) );
		add_action( 'woocommerce_product_quick_edit_save', array( __CLASS__, 'quick_edit_save' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_quick_edit_script' ) );
	}

	/* ---------------- Orders ---------------- */

	public static function add_order_column( array $columns ): array {
		if ( ! TFML_Cogs_Status::is_enabled() ) {
			return $columns;
		}

		$new = array();
		foreach ( $columns as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'order_total' === $key ) {
				$new['tfml_profit'] = __( 'Profit', 'tendforge-margin-lens-for-woocommerce' );
			}
		}

		if ( ! isset( $new['tfml_profit'] ) ) {
			$new['tfml_profit'] = __( 'Profit', 'tendforge-margin-lens-for-woocommerce' );
		}

		return $new;
	}

	public static function render_order_column_hpos( string $column, $order ): void {
		if ( 'tfml_profit' !== $column ) {
			return;
		}

		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order );
		}

		self::echo_order_profit( $order );
	}

	public static function render_order_column_legacy( string $column, int $post_id ): void {
		if ( 'tfml_profit' !== $column ) {
			return;
		}

		self::echo_order_profit( wc_get_order( $post_id ) );
	}

	private static function echo_order_profit( $order ): void {
		if ( ! $order instanceof WC_Order ) {
			echo '&mdash;';
			return;
		}

		// _cogs_value / _cogs_total_value are WC internal meta keys, so get_meta()
		// would return CRUD props (and warn when the feature is off). Sum the raw
		// item meta instead; it is stored identically under HPOS and legacy.
		if ( ! self::order_has_item_cogs( $order ) ) {
			echo '<span class="tfml-no-data" title="' . esc_attr__( 'No cost data for this order. Costs are recorded on new orders; Margin Lens Pro can backfill past orders.', 'tendforge-margin-lens-for-woocommerce' ) . '">&mdash;</span>';
			return;
		}

		$cogs = self::sum_item_cogs( $order );

		// Net sales (matches WooCommerce Analytics): total minus tax, shipping and
		// refunds — with the refunded tax/shipping added back so they are not
		// subtracted twice (they are already inside the full tax/shipping totals).
		$revenue = (float) $order->get_total() - (float) $order->get_total_tax()
			- (float) $order->get_shipping_total()
			- ( (float) $order->get_total_refunded() - (float) $order->get_total_tax_refunded() - (float) $order->get_total_shipping_refunded() );
		$profit  = $revenue - (float) $cogs;
		$margin  = $revenue > 0 ? round( $profit / $revenue * 100 ) : null;

		printf(
			'<span class="tfml-profit-amount %1$s">%2$s</span>%3$s',
			$profit < 0 ? 'tfml-negative' : '',
			wp_kses_post( wc_price( $profit, array( 'currency' => $order->get_currency() ) ) ),
			null !== $margin ? ' <small class="tfml-margin">(' . esc_html( $margin ) . '%)</small>' : ''
		);
	}

	private static function order_has_item_cogs( WC_Order $order ): bool {
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			if ( '' !== (string) get_metadata( 'order_item', $item->get_id(), '_cogs_value', true ) ) {
				return true;
			}
		}

		return false;
	}

	private static function sum_item_cogs( WC_Order $order ): float {
		$total = 0.0;
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			$total += (float) get_metadata( 'order_item', $item->get_id(), '_cogs_value', true );
		}

		// Refund line items store their cost as a negative value; subtract its
		// absolute value to mirror WC_Order::calculate_cogs_total_value_core().
		foreach ( $order->get_refunds() as $refund ) {
			foreach ( $refund->get_items( 'line_item' ) as $item ) {
				$total -= abs( (float) get_metadata( 'order_item', $item->get_id(), '_cogs_value', true ) );
			}
		}

		return $total;
	}

	/* ---------------- Products ---------------- */

	/**
	 * Whether WooCommerce core provides its own Cost column and quick edit
	 * field on the products list (it does on newer versions when COGS is on).
	 */
	private static $core_cogs_ui = false;

	public static function add_product_column( array $columns ): array {
		if ( ! TFML_Cogs_Status::is_enabled() ) {
			return $columns;
		}

		if ( isset( $columns['cogs_value'] ) ) {
			self::$core_cogs_ui = true;
			return $columns;
		}

		$new = array();
		foreach ( $columns as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'price' === $key ) {
				$new['tfml_cost'] = __( 'Cost', 'tendforge-margin-lens-for-woocommerce' );
			}
		}

		return $new;
	}

	public static function render_product_column( string $column, int $post_id ): void {
		if ( 'tfml_cost' !== $column ) {
			return;
		}

		$cost = get_post_meta( $post_id, '_cogs_total_value', true );

		if ( '' !== (string) $cost ) {
			echo '<span class="tfml-cost-value" data-cost="' . esc_attr( $cost ) . '">' . wp_kses_post( wc_price( (float) $cost ) ) . '</span>';
			return;
		}

		// Variable products may define costs on variations instead.
		$product = wc_get_product( $post_id );
		if ( $product && $product->is_type( 'variable' ) ) {
			global $wpdb;
			$has_variation_cost = (bool) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT 1 FROM {$wpdb->posts} v
					 INNER JOIN {$wpdb->postmeta} vm ON vm.post_id = v.ID
					 WHERE v.post_parent = %d
					   AND v.post_type = 'product_variation'
					   AND vm.meta_key = '_cogs_total_value'
					   AND vm.meta_value <> ''
					 LIMIT 1",
					$post_id
				)
			);

			if ( $has_variation_cost ) {
				echo '<span class="tfml-varies">' . esc_html__( 'Varies', 'tendforge-margin-lens-for-woocommerce' ) . '</span>';
				return;
			}
		}

		echo '<span class="tfml-no-data tfml-cost-value" data-cost="" title="' . esc_attr__( 'No cost set — this product is reported as 100% margin.', 'tendforge-margin-lens-for-woocommerce' ) . '">&mdash;</span>';
	}

	/* ---------------- Quick edit ---------------- */

	public static function quick_edit_field(): void {
		// Core renders its own _cogs_value quick edit field when it owns the column.
		if ( ! TFML_Cogs_Status::is_enabled() || self::$core_cogs_ui ) {
			return;
		}
		?>
		<div class="inline-edit-group">
			<label class="alignleft">
				<span class="title"><?php esc_html_e( 'Cost of goods', 'tendforge-margin-lens-for-woocommerce' ); ?></span>
				<span class="input-text-wrap">
					<input type="text" name="_tfml_cogs_value" class="text wc_input_price" placeholder="<?php esc_attr_e( 'Cost of goods', 'tendforge-margin-lens-for-woocommerce' ); ?>" value="">
				</span>
			</label>
		</div>
		<?php
	}

	/**
	 * Runs on WooCommerce's quick edit save, after WC has verified the
	 * woocommerce_quick_edit_nonce and edit_post capability.
	 *
	 * @param WC_Product $product The product being quick-edited.
	 */
	public static function quick_edit_save( $product ): void {
		if ( ! TFML_Cogs_Status::is_enabled() || ! isset( $_REQUEST['_tfml_cogs_value'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		$raw = sanitize_text_field( wp_unslash( $_REQUEST['_tfml_cogs_value'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( '' === $raw ) {
			$product->set_cogs_value( null );
		} else {
			// Strip thousand separators so "1,234.56" saves instead of silently failing.
			$raw   = str_replace( wc_get_price_thousand_separator(), '', $raw );
			$value = wc_format_decimal( $raw );
			if ( ! is_numeric( $value ) ) {
				return;
			}
			$product->set_cogs_value( (float) $value );
		}

		$product->save();
	}

	public static function enqueue_quick_edit_script( string $hook ): void {
		if ( ! TFML_Cogs_Status::is_enabled() ) {
			return;
		}

		$screen     = get_current_screen();
		$is_orders  = $screen && in_array( $screen->id, array( 'woocommerce_page_wc-orders', 'edit-shop_order' ), true );
		$is_products = 'edit.php' === $hook && $screen && 'product' === $screen->post_type;

		if ( ! $is_orders && ! $is_products ) {
			return;
		}

		wp_enqueue_style(
			'tfml-admin',
			TFML_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			TFML_VERSION
		);

		if ( $is_products ) {
			wp_enqueue_script(
				'tfml-quick-edit',
				TFML_PLUGIN_URL . 'assets/js/quick-edit.js',
				array( 'jquery', 'inline-edit-post' ),
				TFML_VERSION,
				true
			);
		}
	}

	public static function product_filter_dropdown( string $post_type ): void {
		if ( 'product' !== $post_type || ! TFML_Cogs_Status::is_enabled() ) {
			return;
		}

		$current = isset( $_GET['tfml_cost'] ) ? sanitize_key( wp_unslash( $_GET['tfml_cost'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		?>
		<select name="tfml_cost">
			<option value=""><?php esc_html_e( 'Cost of goods: any', 'tendforge-margin-lens-for-woocommerce' ); ?></option>
			<option value="missing" <?php selected( $current, 'missing' ); ?>><?php esc_html_e( 'Cost of goods: missing', 'tendforge-margin-lens-for-woocommerce' ); ?></option>
			<option value="set" <?php selected( $current, 'set' ); ?>><?php esc_html_e( 'Cost of goods: set', 'tendforge-margin-lens-for-woocommerce' ); ?></option>
		</select>
		<?php
	}

	public static function apply_product_filter( WP_Query $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() || 'product' !== $query->get( 'post_type' ) ) {
			return;
		}

		$filter = isset( $_GET['tfml_cost'] ) ? sanitize_key( wp_unslash( $_GET['tfml_cost'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $filter ) {
			return;
		}

		$meta_query   = (array) $query->get( 'meta_query' );
		$meta_query[] = 'missing' === $filter
			? array(
				'key'     => '_cogs_total_value',
				'compare' => 'NOT EXISTS',
			)
			: array(
				'key'     => '_cogs_total_value',
				'value'   => '',
				'compare' => '!=',
			);

		$query->set( 'meta_query', $meta_query );

		// Variable products may be costed at the variation level: exclude them
		// from "missing" so the list matches the dashboard's missing count.
		if ( 'missing' === $filter ) {
			global $wpdb;
			$costed_parents = $wpdb->get_col(
				"SELECT DISTINCT v.post_parent FROM {$wpdb->posts} v
				 INNER JOIN {$wpdb->postmeta} vm ON vm.post_id = v.ID
				 WHERE v.post_type = 'product_variation'
				   AND vm.meta_key = '_cogs_total_value'
				   AND vm.meta_value <> ''
				   AND v.post_parent > 0"
			);

			if ( $costed_parents ) {
				$query->set( 'post__not_in', array_merge( (array) $query->get( 'post__not_in' ), array_map( 'intval', $costed_parents ) ) );
			}
		}
	}
}
