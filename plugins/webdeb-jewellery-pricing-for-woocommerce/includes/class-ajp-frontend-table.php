<?php
/**
 * Frontend — product-page Price Breakup card, shortcodes, AJAX for variations.
 *
 * Shortcodes:
 *   [wdjp_price_table]                  current product
 *   [wdjp_price_table id="123"]         any product / variation
 *   [wdjp_metal_rates]                  today's rates for all metals & purities
 *   [wdjp_metal_rates metal="Gold" karats="22KT,18KT" title="Today's Gold Rate" per="10"]
 *
 * @package WDJP_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class WDJP_Frontend_Table {

	/** @var array<int,bool> products already rendered on this request */
	private static $rendered = [];

	public function __construct() {
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_assets' ] );

		switch ( wdjp_setting( 'table_position', 'summary' ) ) {
			case 'before_cart':
				add_action( 'woocommerce_before_add_to_cart_form', [ $this, 'render_product_breakdown' ], 5 );
				break;
			case 'after_summary':
				add_action( 'woocommerce_after_single_product_summary', [ $this, 'render_product_breakdown' ], 5 );
				break;
			case 'shortcode':
				break;
			default:
				add_action( 'woocommerce_single_product_summary',  [ $this, 'render_product_breakdown' ], 25 );
				add_action( 'woocommerce_before_add_to_cart_form', [ $this, 'render_product_breakdown' ], 5 ); // builders that skip the summary hook
				add_action( 'wp_footer',                           [ $this, 'maybe_inject_via_footer' ], 5 ); // last resort
		}

		add_shortcode( 'wdjp_price_table', [ $this, 'render_shortcode' ] );
		add_shortcode( 'wdjp_metal_rates', [ $this, 'render_rates_shortcode' ] );
		add_filter( 'woocommerce_available_variation', [ $this, 'add_variation_breakdown' ], 20, 3 );
	}

	/* ── Assets ─────────────────────────────────────────────────────────── */

	public function enqueue_assets(): void {
		wp_register_style( 'wdjp-frontend', WDJP_PLUGIN_URL . 'assets/frontend.css', [], WDJP_VERSION );
		wp_register_script( 'wdjp-frontend', WDJP_PLUGIN_URL . 'assets/frontend.js', [ 'jquery' ], WDJP_VERSION, true );
		wp_localize_script( 'wdjp-frontend', 'WDJP_Front', [
			'i18n'    => [
				'choose'  => __( 'Select options to see the price breakup.', 'webdeb-jewellery-pricing-for-woocommerce' ),
			],
		] );
		wp_add_inline_style( 'wdjp-frontend', self::css_vars() );

		if ( is_product() || is_cart() || is_checkout() ) {
			wp_enqueue_style( 'wdjp-frontend' );
			wp_enqueue_script( 'wdjp-frontend' );
		}
	}

	private static function enqueue_now(): void {
		wp_enqueue_style( 'wdjp-frontend' );
		wp_enqueue_script( 'wdjp-frontend' );
	}

	/**
	 * CSS custom properties from the Appearance settings (same keys as 2.x).
	 */
	public static function css_vars( ?array $s = null, string $selector = ':root' ): string {
		$s     = $s ?? wdjp_table_style();
		$color = static function ( $v, $d ) { $c = sanitize_hex_color( (string) $v ); return $c ?: $d; };
		$px    = static function ( $v, $d ) { return absint( $v === '' || $v === null ? $d : $v ) . 'px'; };
		$d     = wdjp_default_table_style();

		$fonts = [ 'inherit', 'serif', 'sans-serif', 'monospace', "'Playfair Display', serif", "'Lato', sans-serif", "'Roboto', sans-serif", "'Cormorant Garamond', serif", "'Poppins', sans-serif" ];
		$ff    = in_array( $s['font_family'] ?? 'inherit', $fonts, true ) ? $s['font_family'] : 'inherit';

		$vars = [
			'--ajp-toggle-bg'        => $color( $s['toggle_bg'], $d['toggle_bg'] ),
			'--ajp-toggle-color'     => $color( $s['toggle_color'], $d['toggle_color'] ),
			'--ajp-header-bg'        => $color( $s['header_bg'], $d['header_bg'] ),
			'--ajp-header-color'     => $color( $s['header_color'], $d['header_color'] ),
			'--ajp-row-odd-bg'       => $color( $s['row_odd_bg'], $d['row_odd_bg'] ),
			'--ajp-row-even-bg'      => $color( $s['row_even_bg'], $d['row_even_bg'] ),
			'--ajp-row-color'        => $color( $s['row_color'], $d['row_color'] ),
			'--ajp-subtotal-bg'      => $color( $s['subtotal_bg'], $d['subtotal_bg'] ),
			'--ajp-subtotal-color'   => $color( $s['subtotal_color'], $d['subtotal_color'] ),
			'--ajp-total-bg'         => $color( $s['total_bg'], $d['total_bg'] ),
			'--ajp-total-color'      => $color( $s['total_color'], $d['total_color'] ),
			'--ajp-gst-color'        => $color( $s['gst_info_color'], $d['gst_info_color'] ),
			'--ajp-border-color'     => $color( $s['border_color'], $d['border_color'] ),
			'--ajp-accent'           => $color( $s['accent_color'], $d['accent_color'] ),
			'--ajp-font-family'      => $ff,
			'--ajp-header-font-size' => $px( $s['header_font_size'], 12 ),
			'--ajp-row-font-size'    => $px( $s['row_font_size'], 14 ),
			'--ajp-total-font-size'  => $px( $s['total_font_size'], 17 ),
			'--ajp-border-radius'    => $px( $s['border_radius'], 14 ),
			'--ajp-cell-pad-v'       => $px( $s['cell_padding_v'], 10 ),
			'--ajp-cell-pad-h'       => $px( $s['cell_padding_h'], 14 ),
			'--ajp-head-pad-v'       => $px( $s['header_padding_v'], 10 ),
			'--ajp-head-pad-h'       => $px( $s['header_padding_h'], 14 ),
			'--ajp-total-pad-v'      => $px( $s['total_padding_v'], 14 ),
			'--ajp-total-pad-h'      => $px( $s['total_padding_h'], 14 ),
			'--ajp-row-font-mob'     => $px( $s['row_font_mobile'], 13 ),
			'--ajp-row-font-tab'     => $px( $s['row_font_tablet'], 13 ),
			'--ajp-head-font-mob'    => $px( $s['head_font_mobile'], 11 ),
			'--ajp-head-font-tab'    => $px( $s['head_font_tablet'], 12 ),
			'--ajp-total-font-mob'   => $px( $s['total_font_mobile'], 16 ),
			'--ajp-total-font-tab'   => $px( $s['total_font_tablet'], 16 ),
			'--ajp-cell-pad-v-mob'   => $px( $s['cell_pad_v_mobile'], 8 ),
			'--ajp-cell-pad-h-mob'   => $px( $s['cell_pad_h_mobile'], 12 ),
			'--ajp-cell-pad-v-tab'   => $px( $s['cell_pad_v_tablet'], 9 ),
			'--ajp-cell-pad-h-tab'   => $px( $s['cell_pad_h_tablet'], 12 ),
		];
		if ( ! empty( $s['header_bg_mobile'] ) && sanitize_hex_color( $s['header_bg_mobile'] ) ) {
			$vars['--ajp-header-bg-mob'] = sanitize_hex_color( $s['header_bg_mobile'] );
		}
		if ( ! empty( $s['row_color_mobile'] ) && sanitize_hex_color( $s['row_color_mobile'] ) ) {
			$vars['--ajp-row-color-mob'] = sanitize_hex_color( $s['row_color_mobile'] );
		}

		$css = $selector . '{';
		foreach ( $vars as $k => $v ) {
			$css .= $k . ':' . str_replace( [ '<', '>', '{', '}', ';' ], '', (string) $v ) . ';';
		}
		return $css . '}';
	}

	/* ── Product page ───────────────────────────────────────────────────── */

	private static function current_product_id(): int {
		if ( ! empty( $GLOBALS['product'] ) && is_a( $GLOBALS['product'], 'WC_Product' ) ) {
			$p = $GLOBALS['product'];
			return (int) ( $p->is_type( 'variation' ) ? $p->get_parent_id() : $p->get_id() );
		}
		return (int) get_queried_object_id();
	}

	private static function is_variable( int $pid ): bool {
		$product = wc_get_product( $pid );
		return $product && $product->is_type( 'variable' );
	}

	private static function variable_has_ajp( int $pid ): bool {
		$product = wc_get_product( $pid );
		if ( ! $product ) { return false; }
		foreach ( $product->get_children() as $vid ) {
			if ( (string) get_post_meta( $vid, '_wdjp_enabled', true ) === '1' ) { return true; }
		}
		return false;
	}

	public function render_product_breakdown(): void {
		if ( ! is_product() ) { return; }
		$pid = self::current_product_id();
		if ( ! $pid || ! empty( self::$rendered[ $pid ] ) ) { return; }
		if ( $pid !== (int) get_queried_object_id() ) { return; } // not the main product (related / upsell loops)

		if ( self::is_variable( $pid ) ) {
			if ( ! self::variable_has_ajp( $pid ) ) { return; }
			self::$rendered[ $pid ] = true;
			$this->render_variable_breakdown_wrapper( $pid );
		} elseif ( (string) get_post_meta( $pid, '_wdjp_enabled', true ) === '1' ) {
			self::$rendered[ $pid ] = true;
			$this->render_full_block( $pid, 'product' );
		}
	}

	public function maybe_inject_via_footer(): void {
		if ( ! is_product() ) { return; }
		$pid = (int) get_queried_object_id();
		if ( ! $pid || ! empty( self::$rendered[ $pid ] ) ) { return; }

		// The theme never fired the summary hook: render the card into a <template>
		// in the footer, and frontend.js moves it next to the add-to-cart form.
		if ( self::is_variable( $pid ) ) {
			if ( ! self::variable_has_ajp( $pid ) ) { return; }
			self::$rendered[ $pid ] = true;
			echo '<template id="ajp-footer-inject">';
			$this->render_variable_breakdown_wrapper( $pid );
			echo '</template>';
		} elseif ( '1' === (string) get_post_meta( $pid, '_wdjp_enabled', true ) ) {
			$b = WDJP_Price_Calculator::calculate( $pid );
			if ( empty( $b ) || empty( $b['is_valid'] ) ) { return; }
			self::$rendered[ $pid ] = true;
			echo '<template id="ajp-footer-inject">';
			$this->render_full_block( $pid, 'product' );
			echo '</template>';
		}
	}

	public function render_variable_breakdown_wrapper( int $product_id ): void {
		self::enqueue_now();
		$title = (string) wdjp_setting( 'table_title', __( 'Price Breakup', 'webdeb-jewellery-pricing-for-woocommerce' ) );
		?>
		<div class="ajp-breakdown-wrapper ajp-pb ajp-ctx-variable is-waiting" data-ajp-variable="1" data-product-id="<?php echo esc_attr( $product_id ); ?>">
			<div class="ajp-card-head">
				<span class="ajp-card-title"><?php self::the_title_icon(); ?><?php echo esc_html( $title ); ?></span>
				<span class="ajp-card-head-total" data-ajp-total></span>
			</div>
			<div class="ajp-card-body">
				<div class="ajp-table-wrap" data-ajp-table>
					<p class="ajp-empty"><?php esc_html_e( 'Select options to see the price breakup.', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></p>
				</div>
			</div>
		</div>
		<?php
	}

	public function render_shortcode( $atts ): string {
		$atts = shortcode_atts( [ 'id' => 0, 'collapsed' => '' ], $atts, 'wdjp_price_table' );
		$id   = (int) $atts['id'];
		if ( ! $id && is_product() ) { $id = (int) get_queried_object_id(); }
		if ( ! $id ) { return ''; }

		ob_start();
		if ( self::is_variable( $id ) ) {
			if ( self::variable_has_ajp( $id ) && empty( self::$rendered[ $id ] ) ) {
				self::$rendered[ $id ] = true;
				$this->render_variable_breakdown_wrapper( $id );
			}
		} elseif ( (string) get_post_meta( $id, '_wdjp_enabled', true ) === '1' ) {
			if ( is_product() && $id === (int) get_queried_object_id() ) { self::$rendered[ $id ] = true; }
			$this->render_full_block( $id, 'shortcode', $atts['collapsed'] );
		}
		return (string) ob_get_clean();
	}

	/* ── Card ───────────────────────────────────────────────────────────── */

	private static function dot( string $kind, bool $icons ): void {
		if ( $icons ) {
			echo '<i class="ajp-dot ajp-dot--' . esc_attr( $kind ) . '" aria-hidden="true"></i>';
		}
	}

	private static function the_title_icon(): void {
		echo wp_kses( self::title_icon(), WDJP_Admin_Settings::svg_kses() );
	}

	private static function title_icon(): string {
		return '<svg class="ajp-title-icon" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h12l4 6-10 12L2 9z"/><path d="M11 3 8 9l4 12 4-12-3-6"/><path d="M2 9h20"/></svg>';
	}

	public function render_full_block( int $product_id, string $context = 'product', string $collapsed = '' ): void {
		$b = WDJP_Price_Calculator::calculate( $product_id );
		if ( empty( $b ) || empty( $b['is_valid'] ) ) { return; }
		self::enqueue_now();

		$is_collapsed = $collapsed !== '' ? in_array( $collapsed, [ '1', 'yes', 'true' ], true ) : wdjp_setting( 'table_collapsed' ) === '1';
		$uid          = 'ajp-' . $product_id . '-' . $context . '-' . wp_rand( 100, 999 );
		$title        = (string) wdjp_setting( 'table_title', __( 'Price Breakup', 'webdeb-jewellery-pricing-for-woocommerce' ) );
		?>
		<div class="ajp-breakdown-wrapper ajp-pb ajp-ctx-<?php echo esc_attr( $context ); ?><?php echo $is_collapsed ? ' is-collapsed' : ''; ?>" data-product-id="<?php echo esc_attr( $product_id ); ?>" id="<?php echo esc_attr( $uid ); ?>">
			<button type="button" class="ajp-card-head ajp-toggle-btn" aria-expanded="<?php echo $is_collapsed ? 'false' : 'true'; ?>" aria-controls="<?php echo esc_attr( $uid . '-body' ); ?>">
				<span class="ajp-card-title"><?php self::the_title_icon(); ?><?php echo esc_html( $title ); ?></span>
				<?php if ( wdjp_setting( 'show_header_total' ) === '1' ) : ?>
					<span class="ajp-card-head-total"><?php echo wp_kses_post( wdjp_price( (float) $b['display_total'] ) ); ?></span>
				<?php endif; ?>
				<span class="ajp-chevron" aria-hidden="true"></span>
			</button>
			<div class="ajp-card-body" id="<?php echo esc_attr( $uid . '-body' ); ?>" <?php echo $is_collapsed ? 'hidden' : ''; ?>>
				<div class="ajp-table-wrap">
					<?php $this->render_breakdown_table( $b ); ?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Breakdown table. $is_backend adds formula details (used by admin previews).
	 */
	public function render_breakdown_table( array $b, bool $is_backend = false ): void {
		if ( empty( $b ) ) { return; }
		$style     = wdjp_table_style();
		$show_sub  = $is_backend || ( $style['show_subtotal_row'] ?? '1' ) === '1';
		$show_rate = $is_backend || ( $style['show_rate_per_unit'] ?? '1' ) === '1';
		$icons     = ( $style['show_icons'] ?? '1' ) === '1';
		$sym       = wdjp_currency_symbol();
		?>
		<table class="ajp-price-table">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Component', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></th>
					<th scope="col" class="ajp-th-details"><?php esc_html_e( 'Purity / Rate', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></th>
					<th scope="col" class="ajp-th-weight"><?php esc_html_e( 'Weight', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></th>
					<th scope="col" class="ajp-th-amount"><?php esc_html_e( 'Amount', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<tr class="ajp-row">
					<td class="ajp-td-name" data-label=""><?php self::dot( 'metal', $icons ); ?><?php echo esc_html( $b['metal_name'] ); ?></td>
					<td class="ajp-td-details" data-label="<?php esc_attr_e( 'Purity / Rate', 'webdeb-jewellery-pricing-for-woocommerce' ); ?>">
						<?php echo esc_html( $b['karat'] ); ?>
						<?php if ( $show_rate ) : ?><span class="ajp-sub"><?php echo esc_html( $sym . number_format_i18n( (float) $b['karat_rate'], 2 ) ); ?>/g</span><?php endif; ?>
					</td>
					<td class="ajp-td-weight" data-label="<?php esc_attr_e( 'Weight', 'webdeb-jewellery-pricing-for-woocommerce' ); ?>"><?php echo esc_html( wdjp_weight( (float) $b['metal_weight'] ) ); ?></td>
					<td class="ajp-td-amount"><?php echo wp_kses_post( wdjp_price( (float) $b['metal_price'] ) ); ?></td>
				</tr>

				<?php if ( $b['wastage_amount'] > 0 ) : ?>
				<tr class="ajp-row">
					<td class="ajp-td-name"><?php self::dot( 'wastage', $icons ); ?><?php esc_html_e( 'Wastage', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></td>
					<td class="ajp-td-details" data-label="<?php esc_attr_e( 'Rate', 'webdeb-jewellery-pricing-for-woocommerce' ); ?>"><?php echo esc_html( rtrim( rtrim( number_format( (float) $b['wastage_percent'], 2 ), '0' ), '.' ) . '%' ); ?></td>
					<td class="ajp-td-weight"></td>
					<td class="ajp-td-amount"><?php echo wp_kses_post( wdjp_price( (float) $b['wastage_amount'] ) ); ?></td>
				</tr>
				<?php endif; ?>

				<?php foreach ( (array) $b['stone_breakdown'] as $s ) : ?>
				<tr class="ajp-row">
					<td class="ajp-td-name"><?php self::dot( 'stone', $icons ); ?><?php echo esc_html( $s['name'] ); ?></td>
					<td class="ajp-td-details" data-label="<?php esc_attr_e( 'Rate', 'webdeb-jewellery-pricing-for-woocommerce' ); ?>"><?php if ( $show_rate ) : ?><span class="ajp-sub"><?php echo esc_html( $sym . number_format_i18n( (float) $s['rate'] ) ); ?>/ct</span><?php endif; ?></td>
					<td class="ajp-td-weight" data-label="<?php esc_attr_e( 'Weight', 'webdeb-jewellery-pricing-for-woocommerce' ); ?>"><?php echo esc_html( wdjp_weight( (float) $s['weight'], 'ct' ) ); ?></td>
					<td class="ajp-td-amount"><?php echo wp_kses_post( wdjp_price( (float) $s['price'] ) ); ?></td>
				</tr>
				<?php endforeach; ?>

				<tr class="ajp-row">
					<td class="ajp-td-name"><?php self::dot( 'making', $icons ); ?><?php esc_html_e( 'Making Charge', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></td>
					<td class="ajp-td-details">
						<?php
						if ( $is_backend ) {
							echo $b['making_type'] === 'percentage'
								? esc_html( $b['making_value'] . '% ' . __( 'of metal + stones', 'webdeb-jewellery-pricing-for-woocommerce' ) )
								: esc_html__( 'Fixed per piece', 'webdeb-jewellery-pricing-for-woocommerce' );
						}
						?>
					</td>
					<td class="ajp-td-weight"></td>
					<td class="ajp-td-amount"><?php echo wp_kses_post( wdjp_price( (float) $b['making_charges'] ) ); ?></td>
				</tr>

				<?php if ( $b['mc_discount_amount'] > 0 ) : ?>
				<tr class="ajp-row ajp-row-discount">
					<td class="ajp-td-name"><?php self::dot( 'save', $icons ); ?><?php esc_html_e( 'Making Charge Discount', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></td>
					<td class="ajp-td-details"></td>
					<td class="ajp-td-weight"></td>
					<td class="ajp-td-amount">&minus;<?php echo wp_kses_post( wdjp_price( (float) $b['mc_discount_amount'] ) ); ?></td>
				</tr>
				<?php endif; ?>

				<?php if ( $show_sub ) : ?>
				<tr class="ajp-subtotal-row">
					<td colspan="3"><?php esc_html_e( 'Subtotal', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></td>
					<td class="ajp-td-amount"><?php echo wp_kses_post( wdjp_price( (float) $b['price_before_tax'] ) ); ?></td>
				</tr>
				<?php endif; ?>

				<tr class="ajp-gst-row">
					<td class="ajp-td-name" colspan="3">
						<?php
						/* translators: %s: GST percent */
						echo esc_html( sprintf( __( 'GST (%s%%)', 'webdeb-jewellery-pricing-for-woocommerce' ), rtrim( rtrim( number_format( (float) $b['gst_percent'], 2 ), '0' ), '.' ) ) );
						?>
					</td>
					<td class="ajp-td-amount"><?php echo wp_kses_post( wdjp_price( (float) $b['gst_amount'] ) ); ?></td>
				</tr>

				<?php if ( $b['overall_discount'] > 0 ) : ?>
				<tr class="ajp-row ajp-row-discount">
					<td class="ajp-td-name" colspan="3"><?php esc_html_e( 'Discount', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></td>
					<td class="ajp-td-amount">&minus;<?php echo wp_kses_post( wdjp_price( (float) $b['overall_discount'] ) ); ?></td>
				</tr>
				<?php endif; ?>
			</tbody>
			<tfoot>
				<tr class="ajp-total-row">
					<td colspan="3"><?php esc_html_e( 'Total Price', 'webdeb-jewellery-pricing-for-woocommerce' ); ?></td>
					<td class="ajp-td-amount"><?php echo wp_kses_post( wdjp_price( (float) $b['display_total'] ) ); ?></td>
				</tr>
			</tfoot>
		</table>
		<?php if ( ! $is_backend && wdjp_setting( 'show_rate_note' ) === '1' ) : ?>
			<p class="ajp-rate-note">
				<?php echo esc_html( (string) wdjp_setting( 'rate_note_text', '' ) ); ?>
				<?php if ( ! empty( $b['metal_updated'] ) ) : ?>
					<span class="ajp-rate-updated">
						<?php
						/* translators: %s: date/time */
						echo esc_html( sprintf( __( 'Rate updated %s', 'webdeb-jewellery-pricing-for-woocommerce' ), wp_date( get_option( 'date_format' ) . ', ' . get_option( 'time_format' ), (int) $b['metal_updated'] ) ) );
						?>
					</span>
				<?php endif; ?>
			</p>
		<?php endif; ?>
		<?php
	}

	public function render_backend_preview_table( array $b ): void {
		$this->render_breakdown_table( $b, true );
	}

	/* ── Rates shortcode ────────────────────────────────────────────────── */

	public function render_rates_shortcode( $atts ): string {
		$atts = shortcode_atts( [
			'metal'  => '',
			'karats' => '',
			'title'  => __( 'Today’s Metal Rates', 'webdeb-jewellery-pricing-for-woocommerce' ),
			'per'    => '1',
		], $atts, 'wdjp_metal_rates' );

		$metals = WDJP_Metal_Manager::get_metals();
		if ( $atts['metal'] !== '' ) {
			$want   = array_map( 'strtolower', array_map( 'trim', explode( ',', $atts['metal'] ) ) );
			$metals = array_filter( $metals, static function ( $m ) use ( $want ) { return in_array( strtolower( $m['name'] ), $want, true ); } );
		}
		$karats = WDJP_Metal_Manager::get_karat_purities();
		if ( $atts['karats'] !== '' ) {
			$want   = array_map( 'trim', explode( ',', $atts['karats'] ) );
			$karats = array_intersect_key( $karats, array_flip( $want ) );
		}
		if ( empty( $metals ) ) { return ''; }
		$per = max( 1, (int) $atts['per'] );

		self::enqueue_now();
		$latest = 0;
		ob_start();
		?>
		<div class="ajp-rates">
			<div class="ajp-rates-head">
				<span class="ajp-rates-title"><?php self::the_title_icon(); ?><?php echo esc_html( $atts['title'] ); ?></span>
				<span class="ajp-rates-unit"><?php echo esc_html( sprintf( /* translators: %d: grams */ __( 'per %d g', 'webdeb-jewellery-pricing-for-woocommerce' ), $per ) ); ?></span>
			</div>
			<div class="ajp-rates-grid">
				<?php foreach ( $metals as $m ) :
					$latest = max( $latest, (int) ( $m['updated'] ?? 0 ) ); ?>
					<div class="ajp-rate-card">
						<div class="ajp-rate-metal"><?php echo esc_html( $m['name'] ); ?></div>
						<ul>
							<?php foreach ( $karats as $k => $pct ) : ?>
								<li><span><?php echo esc_html( $k ); ?></span><strong><?php echo wp_kses_post( wdjp_price( (float) $m['rate'] * ( (float) $pct / 100 ) * $per ) ); ?></strong></li>
							<?php endforeach; ?>
						</ul>
					</div>
				<?php endforeach; ?>
			</div>
			<?php if ( $latest ) : ?>
				<div class="ajp-rates-foot"><?php echo esc_html( sprintf( /* translators: %s: date/time */ __( 'Last updated %s', 'webdeb-jewellery-pricing-for-woocommerce' ), wp_date( get_option( 'date_format' ) . ', ' . get_option( 'time_format' ), $latest ) ) ); ?></div>
			<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/* ── Variations: breakup HTML travels with WooCommerce's own variation data ─ */

	public function add_variation_breakdown( $data, $product, $variation ) {
		$vid = (int) $variation->get_id();
		if ( (string) get_post_meta( $vid, '_wdjp_enabled', true ) !== '1' ) { return $data; }
		$b = WDJP_Price_Calculator::calculate( $vid );
		if ( empty( $b ) || empty( $b['is_valid'] ) ) { return $data; }
		ob_start();
		$this->render_breakdown_table( $b, false );
		$data['wdjp_breakdown_html'] = (string) ob_get_clean();
		$data['wdjp_total_html']     = wdjp_price( (float) $b['display_total'] );
		return $data;
	}
}
