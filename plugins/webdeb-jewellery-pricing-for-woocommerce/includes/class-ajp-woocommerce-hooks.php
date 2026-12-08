<?php
/**
 * WooCommerce integration — prices, cart, fees, orders, admin list column.
 *
 * Cart model (unchanged from 2.x):
 *   cart line price  = Material (metal + wastage + stones)
 *   "Making Charge"  = fee (net of MC discount)
 *   "Discount"       = negative fee (overall discount, if any)
 *   GST              = WooCommerce tax engine, or an optional "GST" fee (Pricing & Tax setting)
 *
 * 3.0 changes:
 *   • Cart items are recognised by object, not by page context — fixes wrong prices when
 *     adding to cart from the product page or via mini-cart fragments.
 *   • Variable products show a correct live price range.
 *   • Sale price is ignored for jewellery-priced items (prevents strike-through mismatches).
 *   • Products whose price calculates to zero are made non-purchasable (safety net).
 *
 * @package WDJP_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class WDJP_WooCommerce_Hooks {

	/** @var array<string,array{0:object,1:float}> cart product objects → line price */
	private static $cart_prices = [];

	public function __construct() {
		foreach ( [ 'woocommerce_product_get_price', 'woocommerce_product_get_regular_price',
		            'woocommerce_product_variation_get_price', 'woocommerce_product_variation_get_regular_price' ] as $f ) {
			add_filter( $f, [ $this, 'filter_price' ], 99, 2 );
		}
		add_filter( 'woocommerce_product_get_sale_price',           [ $this, 'filter_sale_price' ], 99, 2 );
		add_filter( 'woocommerce_product_variation_get_sale_price', [ $this, 'filter_sale_price' ], 99, 2 );

		add_filter( 'woocommerce_variation_prices_price',         [ $this, 'filter_variation_prices' ], 99, 2 );
		add_filter( 'woocommerce_variation_prices_regular_price', [ $this, 'filter_variation_prices' ], 99, 2 );
		add_filter( 'woocommerce_variation_prices_sale_price',    [ $this, 'filter_variation_prices' ], 99, 2 );
		add_filter( 'woocommerce_get_variation_prices_hash',      [ $this, 'variation_prices_hash' ], 99 );

		add_filter( 'woocommerce_is_purchasable',           [ $this, 'block_zero_price' ], 20, 2 );
		add_filter( 'woocommerce_variation_is_purchasable', [ $this, 'block_zero_price' ], 20, 2 );

		add_filter( 'woocommerce_get_cart_item_from_session', [ $this, 'cart_item_from_session' ], 20 );
		add_action( 'woocommerce_before_calculate_totals',    [ $this, 'set_cart_item_prices' ], 20 );
		add_action( 'woocommerce_cart_calculate_fees',        [ $this, 'add_fees' ], 10 );
		add_filter( 'woocommerce_add_cart_item_data',         [ $this, 'add_breakdown_to_cart' ], 10, 3 );
		add_filter( 'woocommerce_get_item_data',              [ $this, 'display_metal_in_cart' ], 10, 2 );

		add_action( 'woocommerce_cart_totals_before_order_total',  [ $this, 'render_cart_totals_breakdown' ] );
		add_action( 'woocommerce_review_order_before_order_total', [ $this, 'render_cart_totals_breakdown' ] );
		add_action( 'woocommerce_before_cart_totals',          [ $this, 'render_savings_notice' ] );
		add_action( 'woocommerce_review_order_before_payment', [ $this, 'render_savings_notice' ] );

		add_action( 'woocommerce_checkout_create_order_line_item', [ $this, 'save_breakdown_to_order' ], 10, 4 );
		add_filter( 'woocommerce_hidden_order_itemmeta',           [ $this, 'hide_raw_order_meta' ] );

		add_filter( 'manage_edit-product_columns',        [ $this, 'add_price_column' ], 20 );
		add_action( 'manage_product_posts_custom_column', [ $this, 'render_price_column' ], 10, 2 );

		add_filter( 'woocommerce_available_variation',          [ $this, 'expose_variation_wdjp_data' ], 10, 3 );
		add_action( 'woocommerce_product_object_updated_props', [ $this, 'sync_wdjp_enabled_on_type_change' ], 10, 2 );
	}

	/* ── Helpers ────────────────────────────────────────────────────────── */

	private static function is_enabled( int $id ): bool {
		return $id > 0 && (string) get_post_meta( $id, '_wdjp_enabled', true ) === '1';
	}

	private static function valid_breakdown( int $id ): array {
		if ( ! self::is_enabled( $id ) ) { return []; }
		$b = WDJP_Price_Calculator::calculate( $id );
		return ( ! empty( $b ) && ! empty( $b['is_valid'] ) && $b['display_total'] > 0 ) ? $b : [];
	}

	private static function register_cart_price( $product, float $price ): void {
		if ( is_object( $product ) ) {
			self::$cart_prices[ spl_object_hash( $product ) ] = [ $product, $price ];
		}
	}

	private static function cart_price_for( $product ): ?float {
		$h = spl_object_hash( $product );
		return isset( self::$cart_prices[ $h ] ) ? self::$cart_prices[ $h ][1] : null;
	}

	/* ── Price filters ──────────────────────────────────────────────────── */

	public function filter_price( $price, $product ) {
		$cart_price = self::cart_price_for( $product );
		if ( $cart_price !== null ) { return $cart_price; }

		$b = self::valid_breakdown( (int) $product->get_id() );
		return $b ? $b['display_price'] : $price;
	}

	public function filter_sale_price( $price, $product ) {
		return self::is_enabled( (int) $product->get_id() ) ? '' : $price;
	}

	public function filter_variation_prices( $price, $variation ) {
		$b = self::valid_breakdown( (int) $variation->get_id() );
		return $b ? $b['display_price'] : $price;
	}

	public function variation_prices_hash( $hash ) {
		$hash   = (array) $hash;
		$hash[] = 'ajp-' . wdjp_rates_version() . '-' . wdjp_setting( 'display_price_mode' );
		return $hash;
	}

	public function block_zero_price( $purchasable, $product ) {
		if ( ! $purchasable || wdjp_setting( 'block_zero_price' ) !== '1' ) { return $purchasable; }
		$id = (int) $product->get_id();
		if ( ! self::is_enabled( $id ) ) { return $purchasable; }
		return (bool) self::valid_breakdown( $id );
	}

	/* ── Cart ───────────────────────────────────────────────────────────── */

	private static function cart_meta_id( array $item ): int {
		$var = (int) ( $item['variation_id'] ?? 0 );
		return $var > 0 ? $var : (int) ( $item['product_id'] ?? 0 );
	}

	public function cart_item_from_session( $item ) {
		$b = self::valid_breakdown( self::cart_meta_id( (array) $item ) );
		if ( $b && isset( $item['data'] ) ) {
			self::register_cart_price( $item['data'], (float) $b['material_total'] );
			$item['wdjp_breakdown'] = $b;
		}
		return $item;
	}

	public function set_cart_item_prices( $cart ): void {
		if ( is_admin() && ! wp_doing_ajax() ) { return; }
		foreach ( $cart->get_cart() as $key => $item ) {
			$b = self::valid_breakdown( self::cart_meta_id( $item ) );
			if ( ! $b ) { continue; }
			$price = (float) $b['material_total'];
			self::register_cart_price( $item['data'], $price );
			$item['data']->set_price( $price );
			$cart->cart_contents[ $key ]['wdjp_breakdown'] = $b;
		}
	}

	public function add_fees( $cart ): void {
		if ( is_admin() && ! wp_doing_ajax() ) { return; }
		$t = self::cart_totals();
		if ( ! $t['has_ajp'] ) { return; }

		$net_making = $t['making_charge'] - $t['mc_discount'];
		if ( $net_making > 0 ) {
			$cart->add_fee( (string) wdjp_setting( 'making_fee_label', __( 'Making Charge', 'webdeb-jewellery-pricing-for-woocommerce' ) ), $net_making, false );
		}
		if ( $t['overall_discount'] > 0 ) {
			$cart->add_fee( __( 'Discount', 'webdeb-jewellery-pricing-for-woocommerce' ), -$t['overall_discount'], false );
		}
		if ( wdjp_setting( 'gst_as_fee' ) === '1' && $t['gst'] > 0 ) {
			$cart->add_fee( (string) wdjp_setting( 'gst_fee_label', 'GST' ), $t['gst'], false );
		}
	}

	public function add_breakdown_to_cart( $data, $product_id, $variation_id = 0 ) {
		$b = self::valid_breakdown( (int) $variation_id > 0 ? (int) $variation_id : (int) $product_id );
		if ( $b ) { $data['wdjp_breakdown'] = $b; }
		return $data;
	}

	public function display_metal_in_cart( $item_data, $cart_item ) {
		if ( empty( $cart_item['wdjp_breakdown'] ) || wdjp_setting( 'cart_item_meta' ) !== '1' ) { return $item_data; }
		$b = $cart_item['wdjp_breakdown'];
		if ( ! empty( $b['metal_name'] ) ) {
			$item_data[] = [
				'key'   => __( 'Metal', 'webdeb-jewellery-pricing-for-woocommerce' ),
				'value' => esc_html( trim( $b['karat'] . ' ' . $b['metal_name'] ) . ' · ' . wdjp_weight( (float) $b['metal_weight'] ) ),
			];
		}
		if ( ! empty( $b['stone_carats'] ) ) {
			$item_data[] = [
				'key'   => __( 'Stones', 'webdeb-jewellery-pricing-for-woocommerce' ),
				'value' => esc_html( wdjp_weight( (float) $b['stone_carats'], 'ct' ) ),
			];
		}
		return $item_data;
	}

	/**
	 * Aggregate jewellery values across the cart.
	 */
	public static function cart_totals(): array {
		$t = [ 'material' => 0.0, 'making_charge' => 0.0, 'mc_discount' => 0.0, 'price_before_tax' => 0.0,
		       'overall_discount' => 0.0, 'gst' => 0.0, 'has_ajp' => false ];
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) { return $t; }

		foreach ( WC()->cart->get_cart() as $item ) {
			$b = self::valid_breakdown( self::cart_meta_id( $item ) );
			if ( ! $b ) { continue; }
			$q = (int) $item['quantity'];
			$t['has_ajp']           = true;
			$t['material']         += $b['material_total'] * $q;
			$t['making_charge']    += $b['making_charges'] * $q;
			$t['mc_discount']      += $b['mc_discount_amount'] * $q;
			$t['price_before_tax'] += $b['price_before_tax'] * $q;
			$t['overall_discount'] += $b['overall_discount'] * $q;
			$t['gst']              += $b['gst_amount'] * $q;
		}
		return $t;
	}

	public function render_cart_totals_breakdown(): void {
		if ( wdjp_setting( 'cart_breakdown' ) !== '1' ) { return; }
		$t = self::cart_totals();
		if ( ! $t['has_ajp'] ) { return; }
		?>
		<tr class="ajp-tr-heading"><th colspan="2"><?php esc_html_e( 'Jewellery price breakup', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></th></tr>
		<tr class="ajp-tr"><th><?php esc_html_e( 'Metal + Stones', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></th><td><?php echo wp_kses_post( wdjp_price( $t['material'] ) ); ?></td></tr>
		<?php if ( $t['making_charge'] > 0 ) : ?>
		<tr class="ajp-tr"><th><?php esc_html_e( 'Making Charge', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></th><td><?php echo wp_kses_post( wdjp_price( $t['making_charge'] ) ); ?></td></tr>
		<?php endif; ?>
		<?php if ( $t['mc_discount'] > 0 ) : ?>
		<tr class="ajp-tr ajp-tr--save"><th><?php esc_html_e( 'Making Charge Discount', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></th><td>&minus; <?php echo wp_kses_post( wdjp_price( $t['mc_discount'] ) ); ?></td></tr>
		<?php endif; ?>
		<tr class="ajp-tr ajp-tr--strong"><th><?php esc_html_e( 'Price Before Tax', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></th><td><?php echo wp_kses_post( wdjp_price( $t['price_before_tax'] ) ); ?></td></tr>
		<?php if ( $t['overall_discount'] > 0 ) : ?>
		<tr class="ajp-tr ajp-tr--save"><th><?php esc_html_e( 'Overall Discount', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></th><td>&minus; <?php echo wp_kses_post( wdjp_price( $t['overall_discount'] ) ); ?></td></tr>
		<?php endif; ?>
		<tr class="ajp-tr-end"><td colspan="2"></td></tr>
		<?php
	}

	public function render_savings_notice(): void {
		if ( wdjp_setting( 'savings_banner' ) !== '1' ) { return; }
		$t     = self::cart_totals();
		$saved = $t['mc_discount'] + $t['overall_discount'];
		if ( $saved < 0.01 ) { return; }
		echo '<div class="ajp-savings-notice" role="status"><span class="ajp-savings-dot" aria-hidden="true"></span><span>';
		printf(
			/* translators: %s: amount saved */
			wp_kses( __( 'You saved <strong>%s</strong> on this order.', 'webdeb-jewellery-pricing-for-woocommerce' ), [ 'strong' => [] ] ),
			wp_kses_post( wdjp_price( $saved ) )
		);
		echo '</span></div>';
	}

	/* ── Orders ─────────────────────────────────────────────────────────── */

	public function save_breakdown_to_order( $item, $cart_item_key, $values, $order ): void {
		if ( empty( $values['wdjp_breakdown'] ) ) { return; }
		$b = $values['wdjp_breakdown'];
		$p = static function ( $v ) { return wdjp_plain_price( (float) $v ); };

		$item->add_meta_data( __( 'Metal', 'webdeb-jewellery-pricing-for-woocommerce' ), trim( $b['karat'] . ' ' . $b['metal_name'] ), true );
		$item->add_meta_data( __( 'Metal Weight', 'webdeb-jewellery-pricing-for-woocommerce' ), wdjp_weight( (float) $b['metal_weight'] ), true );
		$item->add_meta_data( __( 'Karat Rate', 'webdeb-jewellery-pricing-for-woocommerce' ), $p( $b['karat_rate'] ) . '/g', true );
		$item->add_meta_data( __( 'Metal Price', 'webdeb-jewellery-pricing-for-woocommerce' ), $p( $b['metal_price'] ), true );
		if ( $b['wastage_amount'] > 0 ) {
			$item->add_meta_data( __( 'Wastage', 'webdeb-jewellery-pricing-for-woocommerce' ), $b['wastage_percent'] . '% = ' . $p( $b['wastage_amount'] ), true );
		}
		foreach ( (array) $b['stone_breakdown'] as $s ) {
			$item->add_meta_data( $s['name'] . ' (' . wdjp_weight( (float) $s['weight'], 'ct' ) . ')', $p( $s['price'] ), true );
		}
		$item->add_meta_data( __( 'Making Charge', 'webdeb-jewellery-pricing-for-woocommerce' ), $p( $b['making_charges'] ), true );
		if ( $b['mc_discount_amount'] > 0 ) {
			$item->add_meta_data( __( 'Making Charge Discount', 'webdeb-jewellery-pricing-for-woocommerce' ), '−' . $p( $b['mc_discount_amount'] ), true );
		}
		$item->add_meta_data( __( 'Price Before Tax', 'webdeb-jewellery-pricing-for-woocommerce' ), $p( $b['price_before_tax'] ), true );
		$item->add_meta_data( __( 'GST', 'webdeb-jewellery-pricing-for-woocommerce' ), $b['gst_percent'] . '% = ' . $p( $b['gst_amount'] ), true );
		if ( $b['overall_discount'] > 0 ) {
			$item->add_meta_data( __( 'Overall Discount', 'webdeb-jewellery-pricing-for-woocommerce' ), '−' . $p( $b['overall_discount'] ), true );
		}
		$item->add_meta_data( __( 'Display Total', 'webdeb-jewellery-pricing-for-woocommerce' ), $p( $b['display_total'] ), true );
		// Machine-readable copy for reports / invoices.
		$item->add_meta_data( '_wdjp_breakdown', $b, true );
	}

	public function hide_raw_order_meta( $keys ) {
		$keys[] = '_wdjp_breakdown';
		return $keys;
	}

	/* ── Admin products list ────────────────────────────────────────────── */

	public function add_price_column( $columns ) {
		$new = [];
		foreach ( $columns as $k => $v ) {
			$new[ $k ] = $v;
			if ( $k === 'price' ) { $new['wdjp_calc_price'] = __( 'Jewellery', 'webdeb-jewellery-pricing-for-woocommerce' ); }
		}
		if ( ! isset( $new['wdjp_calc_price'] ) ) { $new['wdjp_calc_price'] = __( 'Jewellery', 'webdeb-jewellery-pricing-for-woocommerce' ); }
		return $new;
	}

	public function render_price_column( $column, $post_id ): void {
		if ( $column !== 'wdjp_calc_price' ) { return; }
		$product = wc_get_product( $post_id );
		if ( $product && $product->is_type( 'variable' ) ) {
			$count = 0;
			foreach ( $product->get_children() as $vid ) { if ( self::is_enabled( (int) $vid ) ) { $count++; } }
			echo $count
				? '<span class="ajp-col-chip">' . esc_html( sprintf( /* translators: %d: variations */ _n( '%d variation', '%d variations', $count, 'webdeb-jewellery-pricing-for-woocommerce' ), $count ) ) . '</span>'
				: '<span class="na">&ndash;</span>';
			return;
		}
		if ( ! self::is_enabled( (int) $post_id ) ) { echo '<span class="na">&ndash;</span>'; return; }
		$b = WDJP_Price_Calculator::calculate( (int) $post_id );
		if ( empty( $b['is_valid'] ) ) {
			echo '<span class="ajp-col-chip ajp-col-chip--warn">' . esc_html__( 'Incomplete', 'webdeb-jewellery-pricing-for-woocommerce' ) . '</span>';
			return;
		}
		echo '<span class="ajp-col-chip">' . esc_html( trim( $b['karat'] . ' ' . $b['metal_name'] ) ) . ' · ' . esc_html( wdjp_weight( (float) $b['metal_weight'] ) ) . '</span>';
	}

	/* ── Variations JSON ────────────────────────────────────────────────── */

	public function expose_variation_wdjp_data( $data, $product, $variation ) {
		$vid                      = (int) $variation->get_id();
		$enabled                  = self::is_enabled( $vid );
		$data['wdjp_enabled']      = $enabled;
		$data['wdjp_metal_weight'] = $enabled ? (float) get_post_meta( $vid, '_wdjp_metal_weight', true ) : '';
		return $data;
	}

	public function sync_wdjp_enabled_on_type_change( $product, $updated_props ): void {
		if ( in_array( 'product_type', (array) $updated_props, true ) && $product->is_type( 'variable' ) ) {
			delete_post_meta( $product->get_id(), '_wdjp_enabled' );
		}
	}
}
