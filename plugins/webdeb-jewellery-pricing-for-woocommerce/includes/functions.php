<?php
/**
 * Shared helpers — defaults, settings access, formatting, rate versioning.
 *
 * @package WDJP_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/* ── Add-on detection ───────────────────────────────────────────────────── */

/**
 * TRUE when the separate AJP Pro add-on is installed and reports itself active.
 * The free plugin never locks its own features — this only changes upgrade links.
 */
function wdjp_is_pro(): bool {
	return (bool) apply_filters( 'wdjp_is_pro', false );
}

/* ── General settings (new in 3.0) ──────────────────────────────────────── */

function wdjp_default_settings(): array {
	return [
		// Which price WooCommerce shows on shop + product pages.
		//  display_total = metal + wastage + stones + making + GST − discount
		//  before_tax    = metal + wastage + stones + making
		//  material      = metal + wastage + stones
		'display_price_mode' => 'display_total',
		'gst_default'        => 3,
		'gst_as_fee'         => '0',   // add GST as a checkout fee (when WC taxes are off)
		'gst_fee_label'      => 'GST',
		'making_fee_label'   => 'Making Charge',
		'cart_breakdown'     => '1',
		'savings_banner'     => '1',
		'cart_item_meta'     => '1',
		'table_position'     => 'summary', // summary | before_cart | after_summary | shortcode
		'table_title'        => 'Price Breakup',
		'table_collapsed'    => '0',
		'show_rate_note'     => '1',
		'rate_note_text'     => 'Price calculated on today’s metal rate. Final value may vary slightly with actual weight.',
		'show_header_total'  => '1',
		'block_zero_price'   => '1',
	];
}

function wdjp_settings( bool $reset = false ): array {
	static $cache = null;
	if ( $cache === null || $reset ) {
		$cache = array_merge( wdjp_default_settings(), (array) get_option( 'wdjp_settings', [] ) );
	}
	return $cache;
}
add_action( 'update_option_wdjp_settings', function () { wdjp_settings( true ); }, 1, 0 );
add_action( 'add_option_wdjp_settings', function () { wdjp_settings( true ); }, 1, 0 );

function wdjp_setting( string $key, $fallback = null ) {
	$s = wdjp_settings();
	return array_key_exists( $key, $s ) ? $s[ $key ] : $fallback;
}

/* ── Table style ────────────────────────────────────────────────────────── */

function wdjp_default_table_style(): array {
	return [
		'preset'           => 'royal',
		'header_bg'        => '#1f2a5a',
		'header_color'     => '#ffffff',
		'header_font_size' => '12',
		'row_odd_bg'       => '#ffffff',
		'row_even_bg'      => '#f7f8fc',
		'row_color'        => '#2b3040',
		'row_font_size'    => '14',
		'subtotal_bg'      => '#eef1fb',
		'subtotal_color'   => '#1f2a5a',
		'total_bg'         => '#1f2a5a',
		'total_color'      => '#ffffff',
		'total_font_size'  => '17',
		'gst_info_color'   => '#6b7280',
		'border_color'     => '#e5e7ef',
		'border_radius'    => '14',
		'font_family'      => 'inherit',
		'accent_color'     => '#c29b40',
		'toggle_bg'        => '#ffffff',
		'toggle_color'     => '#1f2a5a',
		'cell_padding_v'   => '10',
		'cell_padding_h'   => '14',
		'header_padding_v' => '10',
		'header_padding_h' => '14',
		'total_padding_v'  => '14',
		'total_padding_h'  => '14',
		'row_font_mobile'   => '13',
		'row_font_tablet'   => '13',
		'head_font_mobile'  => '11',
		'head_font_tablet'  => '12',
		'total_font_mobile' => '16',
		'total_font_tablet' => '16',
		'cell_pad_v_mobile' => '8',
		'cell_pad_h_mobile' => '12',
		'cell_pad_v_tablet' => '9',
		'cell_pad_h_tablet' => '12',
		'header_bg_mobile'  => '',
		'row_color_mobile'  => '',
		'show_subtotal_row'  => '1',
		'show_rate_per_unit' => '1',
		'show_icons'         => '1',
	];
}

/**
 * Colour presets for the Appearance screen.
 */
function wdjp_style_presets(): array {
	return [
		'royal'   => [ 'label' => __( 'Royal Navy', 'webdeb-jewellery-pricing-for-woocommerce' ),   'header_bg' => '#1f2a5a', 'header_color' => '#ffffff', 'row_even_bg' => '#f7f8fc', 'row_color' => '#2b3040', 'subtotal_bg' => '#eef1fb', 'subtotal_color' => '#1f2a5a', 'total_bg' => '#1f2a5a', 'total_color' => '#ffffff', 'accent_color' => '#c29b40', 'toggle_bg' => '#ffffff', 'toggle_color' => '#1f2a5a', 'border_color' => '#e5e7ef' ],
		'gold'    => [ 'label' => __( 'Classic Gold', 'webdeb-jewellery-pricing-for-woocommerce' ), 'header_bg' => '#7a5a12', 'header_color' => '#fffaf0', 'row_even_bg' => '#fdf9ef', 'row_color' => '#3b2f16', 'subtotal_bg' => '#f8efd8', 'subtotal_color' => '#6b4e0e', 'total_bg' => '#a07a1e', 'total_color' => '#ffffff', 'accent_color' => '#c29b40', 'toggle_bg' => '#fffaf0', 'toggle_color' => '#6b4e0e', 'border_color' => '#eadfc4' ],
		'rose'    => [ 'label' => __( 'Rose Gold', 'webdeb-jewellery-pricing-for-woocommerce' ),    'header_bg' => '#8c4a52', 'header_color' => '#ffffff', 'row_even_bg' => '#fdf6f6', 'row_color' => '#3d2629', 'subtotal_bg' => '#f8e9ea', 'subtotal_color' => '#7a3b43', 'total_bg' => '#b76e79', 'total_color' => '#ffffff', 'accent_color' => '#b76e79', 'toggle_bg' => '#ffffff', 'toggle_color' => '#7a3b43', 'border_color' => '#f0dcdf' ],
		'emerald' => [ 'label' => __( 'Emerald', 'webdeb-jewellery-pricing-for-woocommerce' ),      'header_bg' => '#0f4c3a', 'header_color' => '#ffffff', 'row_even_bg' => '#f4faf7', 'row_color' => '#1d2e28', 'subtotal_bg' => '#e3f2ec', 'subtotal_color' => '#0f4c3a', 'total_bg' => '#0f4c3a', 'total_color' => '#ffffff', 'accent_color' => '#2f9e74', 'toggle_bg' => '#ffffff', 'toggle_color' => '#0f4c3a', 'border_color' => '#d8ebe3' ],
		'mono'    => [ 'label' => __( 'Minimal Mono', 'webdeb-jewellery-pricing-for-woocommerce' ),  'header_bg' => '#111111', 'header_color' => '#ffffff', 'row_even_bg' => '#fafafa', 'row_color' => '#222222', 'subtotal_bg' => '#f1f1f1', 'subtotal_color' => '#111111', 'total_bg' => '#111111', 'total_color' => '#ffffff', 'accent_color' => '#111111', 'toggle_bg' => '#ffffff', 'toggle_color' => '#111111', 'border_color' => '#e6e6e6' ],
	];
}

function wdjp_table_style(): array {
	return array_merge( wdjp_default_table_style(), (array) get_option( 'wdjp_table_style', [] ) );
}

/* ── Formatting ─────────────────────────────────────────────────────────── */

/**
 * HTML price using WooCommerce currency settings.
 */
function wdjp_price( float $amount ): string {
	return function_exists( 'wc_price' ) ? wc_price( $amount ) : '&#8377;' . number_format( $amount, 2 );
}

/**
 * Plain-text price (for order meta, notes, CSV).
 */
function wdjp_plain_price( float $amount ): string {
	return html_entity_decode( wp_strip_all_tags( wdjp_price( $amount ) ), ENT_QUOTES, 'UTF-8' );
}

function wdjp_currency_symbol(): string {
	return function_exists( 'get_woocommerce_currency_symbol' )
		? html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' )
		: '₹';
}

function wdjp_weight( float $w, string $unit = 'g' ): string {
	$s = rtrim( rtrim( number_format( $w, 3, '.', '' ), '0' ), '.' );
	return ( $s === '' ? '0' : $s ) . ' ' . $unit;
}

/* ── Rates version (cache busting + auto recalculation) ─────────────────── */

function wdjp_rates_version(): string {
	return (string) get_option( 'wdjp_rates_version', '1' );
}

function wdjp_bump_rates_version(): void {
	update_option( 'wdjp_rates_version', (string) microtime( true ), false );
	if ( class_exists( 'WDJP_Price_Calculator' ) ) {
		WDJP_Price_Calculator::flush();
	}
	do_action( 'wdjp_rates_changed' );
}

foreach ( [ 'wdjp_metals', 'wdjp_karat_purities', 'wdjp_stones', 'wdjp_settings' ] as $wdjp_opt ) {
	add_action( 'update_option_' . $wdjp_opt, 'wdjp_bump_rates_version', 10, 0 );
	add_action( 'add_option_' . $wdjp_opt, 'wdjp_bump_rates_version', 10, 0 );
}
unset( $wdjp_opt );

/* ── Rate history (for dashboard sparklines) ────────────────────────────── */

add_action( 'update_option_wdjp_metals', 'wdjp_record_rate_history', 5, 2 );
function wdjp_record_rate_history( $old, $new ): void {
	$old_rates = [];
	foreach ( (array) $old as $m ) {
		if ( isset( $m['id'] ) ) { $old_rates[ $m['id'] ] = (float) ( $m['rate'] ?? 0 ); }
	}
	$history = (array) get_option( 'wdjp_rate_history', [] );
	$changed = false;
	foreach ( (array) $new as $m ) {
		if ( empty( $m['id'] ) ) { continue; }
		$rate = (float) ( $m['rate'] ?? 0 );
		if ( ! isset( $old_rates[ $m['id'] ] ) || abs( $old_rates[ $m['id'] ] - $rate ) > 0.0001 ) {
			$series   = (array) ( $history[ $m['id'] ] ?? [] );
			if ( empty( $series ) && isset( $old_rates[ $m['id'] ] ) ) {
				$series[] = [ time() - 60, $old_rates[ $m['id'] ] ];
			}
			$series[] = [ time(), $rate ];
			$history[ $m['id'] ] = array_slice( $series, -60 );
			$changed  = true;
		}
	}
	if ( $changed ) {
		update_option( 'wdjp_rate_history', $history, false );
	}
}

/* ── Misc ───────────────────────────────────────────────────────────────── */

function wdjp_admin_url( string $tab = 'dashboard', array $args = [] ): string {
	return add_query_arg( array_merge( [ 'page' => 'wdjp-jewellery-pricing', 'tab' => $tab ], $args ), admin_url( 'admin.php' ) );
}

function wdjp_time_ago( int $ts ): string {
	if ( $ts <= 0 ) { return __( 'never', 'webdeb-jewellery-pricing-for-woocommerce' ); }
	/* translators: %s: human time difference */
	return sprintf( __( '%s ago', 'webdeb-jewellery-pricing-for-woocommerce' ), human_time_diff( $ts ) );
}
