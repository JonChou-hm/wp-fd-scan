<?php
/*
 * Plugin Name: Sound Money Info Quotes Widget
 * Description: Displays a compact, scrolling or non-scrolling ticker of sound money and precious-metals quotes. Fetches the latest values from a remote API on a 5‑minute schedule, caches them locally, and refreshes the front end via simple AJAX.
 * Plugin URI: https://soundmoneyinfo.com/
 * Version: 2.1.6
 * Author: Ideal Managed Solutions
 * Author URI: https://www.idealmsp.com/
 * License: GPLv2 or later
 * Requires at least: 5.2
 * Tested up to: 6.9
 * Requires PHP: 7.4
 * Text Domain: sound-money-info-quotes-widget
 * Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class SMIQW_Plugin {
    const OPTION_KEY   = 'smiqw_latest_payload';
    const CRON_HOOK    = 'smiqw_fetch_event';
    const REST_NS      = 'smiqw/v1';
    const REST_ROUTE   = '/ticker';
    const REST_RENDER  = '/render';
    const API_URL      = 'https://api.idealmsp.com/webhook/c4sm/';	
    const TICKER_SLUG  = 'smiqw_ticker';

    public static function init() {
        add_shortcode( self::TICKER_SLUG, [ __CLASS__, 'shortcode' ] );
        add_action( 'wp_enqueue_scripts', [ __CLASS__, 'register_assets' ] );
        add_action( 'rest_api_init', [ __CLASS__, 'register_rest' ] );
        add_filter( 'cron_schedules', [ __CLASS__, 'add_5min_schedule' ] );
        add_action( self::CRON_HOOK, [ __CLASS__, 'fetch_and_store' ] );
        add_action( 'init', [ __CLASS__, 'maybe_schedule_cron' ] );
        add_action( 'init', [ __CLASS__, 'maybe_lazy_fetch' ] );
    }

    public static function activate() {
        self::maybe_schedule_cron( true );
        self::fetch_and_store();
    }

    public static function deactivate() {
        $timestamp = wp_next_scheduled( self::CRON_HOOK );
        if ( $timestamp ) {
            wp_unschedule_event( $timestamp, self::CRON_HOOK );
        }
    }

    public static function maybe_schedule_cron( $force = false ) {
        if ( ! $force && wp_next_scheduled( self::CRON_HOOK ) ) { return; }

        $tz   = new DateTimeZone('America/New_York');
        $now  = new DateTime('now', $tz);
        $secOffset = 5; // 5 seconds after each 5-min mark (:00:05, :05:05, :10:05, ...)

        // Find the current 5-min block start (00, 05, 10, ..., 55)
        $blockMinute = (int) (floor(((int)$now->format('i')) / 5) * 5);

        // Candidate = current hour at blockMinute and secOffset
        $next = clone $now;
        $next->setTime((int)$now->format('H'), $blockMinute, $secOffset);

        // If we've already passed this block+offset, move to the next 5-min slot
        if ( $next <= $now ) {
            $next->modify('+5 minutes');
            $next->setTime((int)$next->format('H'), (int)$next->format('i'), $secOffset);
        }

        // Convert to UTC for wp_schedule_event()
        $next_utc = clone $next;
        $next_utc->setTimezone(new DateTimeZone('UTC'));

        // Recurs exactly every 300s
        wp_schedule_event( $next_utc->getTimestamp(), 'smiqw_every_5_minutes', self::CRON_HOOK );
    }

    public static function add_5min_schedule( $schedules ) {
        $schedules['smiqw_every_5_minutes'] = [ 'interval' => 300, 'display' => __( 'Every 5 Minutes (Sound Money Quotes)', 'sound-money-info-quotes-widget' ) ];
        return $schedules;
    }

    public static function maybe_lazy_fetch() {
        $opt = get_option( self::OPTION_KEY );
        if ( empty( $opt ) || empty( $opt['updated_at_est'] ) ) {
            self::fetch_and_store();
        }
    }

    public static function fetch_and_store() {
        $response = wp_remote_get( self::API_URL, [ 'timeout' => 15 ] );
        if ( is_wp_error( $response ) ) { return false; }
        $code = wp_remote_retrieve_response_code( $response );
        if ( $code !== 200 ) { return false; }
        $body = wp_remote_retrieve_body( $response );
        if ( empty( $body ) ) { return false; }
        $data = json_decode( $body, true );
        if ( ! is_array( $data ) || empty( $data[0] ) ) { return false; }
        $row = $data[0];

        $AUSpot       = isset( $row['AUSpot'] ) ? (float) $row['AUSpot'] : null;
        $AGSpot       = isset( $row['AGSpot'] ) ? (float) $row['AGSpot'] : null;
        $PTSpot       = isset( $row['PTSpot'] ) ? (float) $row['PTSpot'] : null;
        $PDSpot       = isset( $row['PDSpot'] ) ? (float) $row['PDSpot'] : null;
        $CUSpot       = isset( $row['CUSpot'] ) ? (float) $row['CUSpot'] : null;
        $GoldDollar   = isset( $row['GoldDollar'] ) ? (float) $row['GoldDollar'] : null;
        $SilverDollar = isset( $row['SilverDollar'] ) ? (float) $row['SilverDollar'] : null;
        $PlatinumDollar = isset( $row['PlatinumDollar'] ) ? (float) $row['PlatinumDollar'] : null;
        $JunkSilver   = isset( $row['JunkSilver'] ) ? (float) $row['JunkSilver'] : null;
        $GB           = isset( $row['GB'] ) ? (float) $row['GB'] : null;
        $AUSpotGram   = isset ( $row['AUSpotGram']) ? (float) $row['AUSpotGram'] : null;
        $AGSpotGram   = isset ( $row['AGSpotGram']) ? (float) $row['AGSpotGram'] : null;
        $PTSpotGram   = isset ( $row['PTSpotGram']) ? (float) $row['PTSpotGram'] : null;
        $PDSpotGram   = isset ( $row['PDSpotGram']) ? (float) $row['PDSpotGram'] : null;
        $CUSpotOunce  = isset ( $row['CUSpotOunce']) ? (float) $row['CUSpotOunce'] : null;
        $AUMG         = isset( $row['AUMG'] ) ? (float) $row['AUMG'] : null;
        $KAU          = isset( $row['KAU'] ) ? (float) $row['KAU'] : null;
        $KAG          = isset( $row['KAG'] ) ? (float) $row['KAG'] : null;
        $updatedAt    = isset( $row['updatedAt'] ) ? $row['updatedAt'] : null;

        $updated_est_fmt = null;
        if ( $updatedAt ) {
            try {
                $dt = new DateTime( $updatedAt, new DateTimeZone( 'UTC' ) );
                $dt->setTimezone( new DateTimeZone( 'America/New_York' ) );
                $updated_est_fmt = $dt->format( 'Y-m-d g:i:s A T' );
            } catch ( Exception $e ) { $updated_est_fmt = null; }
        }

        $payload = [
            'AUSpot'         => $AUSpot,
            'AGSpot'         => $AGSpot,
            'PTSpot'         => $PTSpot,
            'PDSpot'         => $PDSpot,
            'CUSpot'         => $CUSpot,
            'GoldDollar'     => $GoldDollar,
            'SilverDollar'   => $SilverDollar,
            'PlatinumDollar' => $PlatinumDollar,
            'JunkSilver'     => $JunkSilver,
            'GB'             => $GB,
            'AUSpotGram'     => $AUSpotGram,
            'AGSpotGram'     => $AGSpotGram,
            'PTSpotGram'     => $PTSpotGram,
            'PDSpotGram'     => $PDSpotGram,
            'CUSpotOunce'     => $CUSpotOunce,
            'AUMG'           => $AUMG,
            'KAU'            => $KAU,
            'KAG'            => $KAG,
            'updated_at_est' => $updated_est_fmt,
            'cached_gmt'     => current_time( 'timestamp', true ),
        ];

        update_option( self::OPTION_KEY, $payload, false );
        return true;
    }

    public static function register_rest() {
        register_rest_route( self::REST_NS, self::REST_ROUTE, [
            'methods'  => 'GET',
            'callback' => [ __CLASS__, 'rest_get_ticker' ],
            'permission_callback' => '__return_true',
        ] );
        register_rest_route( self::REST_NS, self::REST_RENDER, [
            'methods'  => 'GET',
            'callback' => [ __CLASS__, 'rest_render' ],
            'permission_callback' => '__return_true',
        ] );
    }

    public static function rest_get_ticker( $request ) {
        $opt = get_option( self::OPTION_KEY );
        if ( empty( $opt ) || empty( $opt['cached_gmt'] ) || ( time() - (int) $opt['cached_gmt'] ) > 300 ) {
            self::fetch_and_store();
            $opt = get_option( self::OPTION_KEY );
        }
        return rest_ensure_response( [ 'success' => (bool) $opt, 'data' => $opt ] );
    }

    private static function ensure_fresh_data() {
        $opt = get_option( self::OPTION_KEY );
        if ( empty( $opt ) || empty( $opt['cached_gmt'] ) || ( time() - (int) $opt['cached_gmt'] ) > 300 ) {
            self::fetch_and_store();
            $opt = get_option( self::OPTION_KEY );
        }
        return is_array( $opt ) ? $opt : [];
    }

    // Return cached option without triggering a network fetch (used by REST render for "stored values only").
    public static function ensure_cached_data() {
        $opt = get_option( self::OPTION_KEY );
        return is_array( $opt ) ? $opt : [];
    }

    /**
     * Renders the ticker line HTML.
     * Labels have been removed: we now show only icons + values.
     */
    private static function render_line_html( $atts, $data ) {
        $precision = isset($atts['precision']) ? (int)$atts['precision'] : 2;
        $fmt = function( $n ) use ( $precision ) {
            if ( $n === null || $n === '' ) return '—';
	            // Escape late: ensure any formatted value is safe for HTML output.
	            return esc_html( number_format_i18n( (float) $n, $precision ) );
        };

        $icon_gold         = sprintf( '<span class="smiqw-icon smiqw-rect smiqw-gold smiqw-texticon" aria-hidden="true">%s</span>', esc_html__( 'SPOT GOLD 1OZT', 'sound-money-info-quotes-widget' ) );
        $icon_gold_gram    = sprintf( '<span class="smiqw-icon smiqw-rect smiqw-gold smiqw-texticon" aria-hidden="true">%s</span>', esc_html__( 'SPOT GOLD GRAM', 'sound-money-info-quotes-widget' ) );
        $icon_silver       = sprintf( '<span class="smiqw-icon smiqw-rect smiqw-silver smiqw-texticon" aria-hidden="true">%s</span>', esc_html__( 'SPOT SILVER 1OZT', 'sound-money-info-quotes-widget' ) );
        $icon_silver_gram  = sprintf( '<span class="smiqw-icon smiqw-rect smiqw-silver smiqw-texticon" aria-hidden="true">%s</span>', esc_html__( 'SPOT SILVER GRAM', 'sound-money-info-quotes-widget' ) );
        $icon_platinum     = sprintf( '<span class="smiqw-icon smiqw-rect smiqw-plat smiqw-texticon" aria-hidden="true">%s</span>', esc_html__( 'SPOT PLATINUM 1OZT', 'sound-money-info-quotes-widget' ) );
        $icon_platinum_gram  = sprintf( '<span class="smiqw-icon smiqw-rect smiqw-plat smiqw-texticon" aria-hidden="true">%s</span>', esc_html__( 'SPOT PLATINUM GRAM', 'sound-money-info-quotes-widget' ) );
        $icon_palladium    = sprintf( '<span class="smiqw-icon smiqw-rect smiqw-pall smiqw-texticon" aria-hidden="true">%s</span>', esc_html__( 'SPOT PALLADIUM 1OZT', 'sound-money-info-quotes-widget' ) );
        $icon_palladium_gram  = sprintf( '<span class="smiqw-icon smiqw-rect smiqw-pall smiqw-texticon" aria-hidden="true">%s</span>', esc_html__( 'SPOT PALLADIUM GRAM', 'sound-money-info-quotes-widget' ) );
        $icon_copper        = sprintf( '<span class="smiqw-icon smiqw-rect smiqw-copper smiqw-texticon" aria-hidden="true">%s</span>', esc_html__( 'SPOT COPPER 1LB', 'sound-money-info-quotes-widget' ) );
        $icon_copper_ounce  = sprintf( '<span class="smiqw-icon smiqw-rect smiqw-copper smiqw-texticon" aria-hidden="true">%s</span>', esc_html__( 'SPOT COPPER 1OZ', 'sound-money-info-quotes-widget' ) );
        $icon_gold_dollar  = sprintf( '<span class="smiqw-icon smiqw-rect smiqw-gold smiqw-texticon" aria-hidden="true">%s</span>', esc_html__( 'GOLD EAGLE', 'sound-money-info-quotes-widget' ) );
        $icon_silver_dollar = sprintf( '<span class="smiqw-icon smiqw-rect smiqw-silver smiqw-texticon" aria-hidden="true">%s</span>', esc_html__( 'SILVER EAGLE', 'sound-money-info-quotes-widget' ) );
        $icon_platinum_dollar   = sprintf( '<span class="smiqw-icon smiqw-rect smiqw-plat smiqw-texticon" aria-hidden="true">%s</span>', esc_html__( 'PLATINUM EAGLE', 'sound-money-info-quotes-widget' ) );
        $icon_junk_silver  = sprintf( '<span class="smiqw-icon smiqw-rect smiqw-silver smiqw-texticon" aria-hidden="true">%s</span>', esc_html__( '$1 FACE JUNK', 'sound-money-info-quotes-widget' ) );
        $icon_goldback     = sprintf( '<span class="smiqw-icon smiqw-rect smiqw-gold smiqw-texticon" aria-hidden="true">%s</span>', esc_html__( '1 GOLDBACK', 'sound-money-info-quotes-widget' ) );
        $icon_aurum        = sprintf( '<span class="smiqw-icon smiqw-rect smiqw-gold smiqw-texticon" aria-hidden="true">%s</span>', esc_html__( 'AURUM', 'sound-money-info-quotes-widget' ) );
        $icon_kau          = sprintf( '<span class="smiqw-icon smiqw-rect smiqw-gold smiqw-texticon" aria-hidden="true">%s</span>', esc_html__( 'KINESIS KAU', 'sound-money-info-quotes-widget' ) );
        $icon_kag          = sprintf( '<span class="smiqw-icon smiqw-rect smiqw-silver smiqw-texticon" aria-hidden="true">%s</span>', esc_html__( 'KINESIS KAG', 'sound-money-info-quotes-widget' ) );
        $sep = '<span class="smiqw-sep" aria-hidden="true">|</span>';

	        $aurum_val = isset( $data['AUMG'] )
	            ? esc_html( number_format_i18n( (float) $data['AUMG'], 5 ) ) . '<span class="smiqw-unit">/mg</span>'
	            : '—';
		$cuoz_val = isset($data['CUSpotOunce'])
	            ? esc_html( number_format_i18n( (float) $data['CUSpotOunce'], 5 ) ) . '<span class="smiqw-unit">/oz</span>'
            : '—';

        $entries = [];

/**
 * Each entry is assigned to a metal group so the shortcode can filter via show_metals.
 * Groups: AU, AG, PT, PD, CU, GB, AURUM, KINESIS
 */
$entries[] = [ 'group' => 'AU', 'html' => '<span class="smiqw-entry">' . $icon_gold        . '<span class="smiqw-text">$' . (isset($data['AUSpot'])       ? $fmt($data['AUSpot'])       : '—') . '</span></span>' ];
$entries[] = [ 'group' => 'AU', 'html' => '<span class="smiqw-entry">' . $icon_gold_gram   . '<span class="smiqw-text">$' . (isset($data['AUSpotGram'])   ? $fmt($data['AUSpotGram'])   : '—') . '</span></span>' ];

$entries[] = [ 'group' => 'AG', 'html' => '<span class="smiqw-entry">' . $icon_silver      . '<span class="smiqw-text">$' . (isset($data['AGSpot'])       ? $fmt($data['AGSpot'])       : '—') . '</span></span>' ];
$entries[] = [ 'group' => 'AG', 'html' => '<span class="smiqw-entry">' . $icon_silver_gram . '<span class="smiqw-text">$' . (isset($data['AGSpotGram'])   ? $fmt($data['AGSpotGram'])   : '—') . '</span></span>' ];

$entries[] = [ 'group' => 'PT', 'html' => '<span class="smiqw-entry">' . $icon_platinum    . '<span class="smiqw-text">$' . (isset($data['PTSpot'])       ? $fmt($data['PTSpot'])       : '—') . '</span></span>' ];
$entries[] = [ 'group' => 'PT', 'html' => '<span class="smiqw-entry">' . $icon_platinum_gram . '<span class="smiqw-text">$' . (isset($data['PTSpotGram'])   ? $fmt($data['PTSpotGram'])   : '—') . '</span></span>' ];

$entries[] = [ 'group' => 'PD', 'html' => '<span class="smiqw-entry">' . $icon_palladium     . '<span class="smiqw-text">$' . (isset($data['PDSpot'])       ? $fmt($data['PDSpot'])       : '—') . '</span></span>' ];
$entries[] = [ 'group' => 'PD', 'html' => '<span class="smiqw-entry">' . $icon_palladium_gram . '<span class="smiqw-text">$' . (isset($data['PDSpotGram'])   ? $fmt($data['PDSpotGram'])   : '—') . '</span></span>' ];

$entries[] = [ 'group' => 'CU', 'html' => '<span class="smiqw-entry">' . $icon_copper        . '<span class="smiqw-text">$' . (isset($data['CUSpot'])       ? $fmt($data['CUSpot'])       : '—') . '</span></span>' ];
$entries[] = [ 'group' => 'CU', 'html' => '<span class="smiqw-entry">' . $icon_copper_ounce  . '<span class="smiqw-text">$' . $cuoz_val . '</span></span>' ];

$entries[] = [ 'group' => 'AU', 'html' => '<span class="smiqw-entry">' . $icon_gold_dollar     . '<span class="smiqw-text">$' . (isset($data['GoldDollar'])     ? $fmt($data['GoldDollar'])     : '—') . '</span></span>' ];
$entries[] = [ 'group' => 'AG', 'html' => '<span class="smiqw-entry">' . $icon_silver_dollar   . '<span class="smiqw-text">$' . (isset($data['SilverDollar'])   ? $fmt($data['SilverDollar'])   : '—') . '</span></span>' ];
$entries[] = [ 'group' => 'PT', 'html' => '<span class="smiqw-entry">' . $icon_platinum_dollar . '<span class="smiqw-text">$' . (isset($data['PlatinumDollar']) ? $fmt($data['PlatinumDollar']) : '—') . '</span></span>' ];

$entries[] = [ 'group' => 'AG', 'html' => '<span class="smiqw-entry">' . $icon_junk_silver   . '<span class="smiqw-text">$' . (isset($data['JunkSilver'])   ? $fmt($data['JunkSilver'])   : '—') . '</span></span>' ];

$entries[] = [ 'group' => 'GB', 'html' => '<span class="smiqw-entry">' . $icon_goldback . '<span class="smiqw-text">$' . (isset($data['GB']) ? $fmt($data['GB']) : '—') . '</span></span>' ];

$entries[] = [ 'group' => 'AURUM', 'html' => '<span class="smiqw-entry">' . $icon_aurum . '<span class="smiqw-text">$' . $aurum_val . '</span></span>' ];

$entries[] = [ 'group' => 'KINESIS', 'html' => '<span class="smiqw-entry">' . $icon_kau . '<span class="smiqw-text">$' . (isset($data['KAU']) ? $fmt($data['KAU']) : '—') . '</span></span>' ];
$entries[] = [ 'group' => 'KINESIS', 'html' => '<span class="smiqw-entry">' . $icon_kag . '<span class="smiqw-text">$' . (isset($data['KAG']) ? $fmt($data['KAG']) : '—') . '</span></span>' ];

// Filter by show_metals if provided.
$show_metals_raw = isset($atts['show_metals']) ? (string) $atts['show_metals'] : '';
$show_metals_raw = strtoupper( trim( preg_replace( '/[^A-Za-z0-9_,\s-]/', '', $show_metals_raw ) ) );

$allowed_groups = [];
if ( $show_metals_raw !== '' ) {
    $parts = preg_split( '/[\s,]+/', $show_metals_raw, -1, PREG_SPLIT_NO_EMPTY );
    $valid = [ 'AU' => true, 'AG' => true, 'PT' => true, 'PD' => true, 'CU' => true, 'GB' => true, 'AURUM' => true, 'KINESIS' => true ];
    foreach ( $parts as $p ) {
        $p = strtoupper( trim( $p ) );
        if ( isset( $valid[ $p ] ) ) $allowed_groups[ $p ] = true;
    }
}

// Flatten to HTML in order, letting CSS handle wrapping/flow.
$out = [];
foreach ( $entries as $entry ) {
    if ( ! empty( $allowed_groups ) && empty( $allowed_groups[ $entry['group'] ] ) ) {
        continue;
    }
    $out[] = $entry['html'];
}

return implode( '', $out );
    }

    /**
     * REST render endpoint
     */
    public static function rest_render( $request ) {
		$precision = (int) ($request->get_param('precision') ?: 2);
		$show_metals_raw = (string) ($request->get_param('show_metals') ?: '');
		$show_metals_raw = preg_replace( '/[^A-Za-z0-9_,\s-]/', '', $show_metals_raw );
		$show_metals_raw = trim( $show_metals_raw );

		$data   = self::ensure_cached_data();
		$line   = self::render_line_html( [ 'precision' => $precision, 'show_metals' => $show_metals_raw ], $data );
		$updated = ! empty( $data['updated_at_est'] )
			/* translators: %s: Last updated timestamp in Eastern Time (e.g. "Jan 28, 2026 3:15 PM ET"). */
			? sprintf( esc_html__( 'Updated %s', 'sound-money-info-quotes-widget' ), esc_html( $data['updated_at_est'] ) )
			: '';

		return rest_ensure_response( [ 'line_html' => $line, 'updated' => $updated ] );
	}

    public static function register_assets() {
        wp_register_style(
            'smiqw-ticker-css',
            plugins_url( 'assets/smiqw-ticker.css', __FILE__ ),
            [],
            @filemtime( plugin_dir_path( __FILE__ ) . 'assets/smiqw-ticker.css' )
        );
        wp_register_script(
            'smiqw-ticker',
            plugins_url( 'assets/smiqw-ticker.js', __FILE__ ),
            [],
            @filemtime( plugin_dir_path( __FILE__ ) . 'assets/smiqw-ticker.js' ),
            true
        );

wp_register_style(
    'smiqw-marquee-css',
    plugins_url( 'assets/smiqw-marquee.css', __FILE__ ),
    [],
    @filemtime( plugin_dir_path( __FILE__ ) . 'assets/smiqw-marquee.css' )
);
wp_register_script(
    'smiqw-marquee',
    plugins_url( 'assets/smiqw-marquee.js', __FILE__ ),
    [],
    @filemtime( plugin_dir_path( __FILE__ ) . 'assets/smiqw-marquee.js' ),
    true
);
    }

    private static function sanitize_css_color( $val ) {
        $val = trim( (string) $val );
        if ( $val === '' ) return '';
        if ( preg_match( '/^(transparent|inherit|currentColor)$/i', $val ) ) return $val;
        if ( preg_match( '/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/', $val ) ) return $val;
        if ( preg_match( '/^(rgb|hsl)a?\([^\)]+\)$/i', $val ) ) return $val;
        if ( preg_match( '/^[a-zA-Z]+$/', $val ) ) return $val;
        return '';
    }

    private static function sanitize_font_size( $val ) {
        $val = trim( (string) $val );
        if ( $val === '' ) return '';
        if ( preg_match( '/^[0-9]+(\.[0-9]+)?$/', $val ) ) return $val . 'px';
        if ( preg_match( '/^[0-9]+(\.[0-9]+)?(px|em|rem|%)$/', $val ) ) return $val;
        return '';
    }

    public static function shortcode( $atts, $content = '' ) {
        $atts = shortcode_atts( [
			'precision'    => 2,
			'bg'           => '#0f172a',
			'color'        => '#e2e8f0',
			'border_color' => '#e2e8f0',
			'font_size'    => '16',
			'debug'        => '',
			'refresh_sec'  => '60',
			'scroll'       => '',
			'scroll_speed' => '60',
			'show_metals'  => '',
		        ], $atts, self::TICKER_SLUG );

        $container_id = 'smiqw-ticker-' . wp_generate_uuid4();

        $scroll_raw = strtolower( trim( (string) ( $atts['scroll'] ?? '' ) ) );
        $scroll_enabled = in_array( $scroll_raw, [ '1','true','yes','on','smooth','scroll' ], true );
        $scroll_speed = max( 10, (int) ( $atts['scroll_speed'] ?? 60 ) ); // pixels per second

        wp_enqueue_style( 'smiqw-ticker-css' );
        wp_enqueue_script( 'smiqw-ticker' );
        if ( $scroll_enabled ) {
            wp_enqueue_style( 'smiqw-marquee-css' );
            wp_enqueue_script( 'smiqw-marquee' );
        }


        // Front-end configuration is stored directly on the container element as data-* attributes.
        // This makes the widget resilient on HTML-cached pages and avoids relying on inline bootstrap scripts.
        $endpoint_render = rest_url( self::REST_NS . self::REST_RENDER );
        $precision       = (int) $atts['precision'];
        $refresh_sec     = max( 5, (int) $atts['refresh_sec'] );
        $debug           = ! empty( $atts['debug'] ) ? '1' : '';

        $show_metals_raw = isset( $atts['show_metals'] ) ? (string) $atts['show_metals'] : '';
        $show_metals_raw = preg_replace( '/[^A-Za-z0-9_,\s-]/', '', $show_metals_raw );
        $show_metals_raw = trim( $show_metals_raw );

        $bg   = self::sanitize_css_color( $atts['bg'] );
        $fg   = self::sanitize_css_color( $atts['color'] );
        $bd   = trim( (string) $atts['border_color'] );
        $bd   = strtolower( $bd ) === 'none' ? 'none' : self::sanitize_css_color( $bd );
        $fs   = self::sanitize_font_size( $atts['font_size'] );
        if ( $bg === '' ) $bg = '#0f172a';
        if ( $fg === '' ) $fg = '#e2e8f0';
        if ( $bd === '' ) $bd = '#e2e8f0';
        if ( $fs === '' ) $fs = '16px';

        $style  = 'style="';
        $style .= '--smiqw-bg:' . esc_attr( $bg ) . ';';
        $style .= '--smiqw-fg:' . esc_attr( $fg ) . ';';
        $style .= ($bd === 'none' ? 'border:none;' : '--smiqw-border-color:' . esc_attr( $bd ) . ';');
        $style .= '--smiqw-font-size:' . esc_attr( $fs ) . ';';
        $style .= '"';

        // Server-side prime
        $data = get_option( self::OPTION_KEY );
        if ( empty( $data ) ) {
            self::fetch_and_store();
            $data = get_option( self::OPTION_KEY );
        }

        $args = [
			'precision' => (int) $atts['precision'],
		];
		$line = self::render_line_html( $args, is_array($data)?$data:[] );
        $updated = ! empty( $data['updated_at_est'] )
            /* translators: %s: Last updated timestamp in Eastern Time (e.g. "Jan 28, 2026 3:15 PM ET"). */
            ? sprintf( esc_html__( 'Updated %s', 'sound-money-info-quotes-widget' ), esc_html( $data['updated_at_est'] ) )
            : '';

        $html  = '<div id="' . esc_attr( $container_id ) . '" class="smiqw-container ' . ( $scroll_enabled ? 'smiqw-scroll' : 'smiqw-static' ) . '" ' . $style . ' aria-live="polite"'
              . ' data-endpoint-render="' . esc_url( $endpoint_render ) . '"'
              . ' data-precision="' . esc_attr( $precision ) . '"'
              . ' data-refresh-sec="' . esc_attr( $refresh_sec ) . '"'
              . ' data-debug="' . esc_attr( $debug ) . '"'
              . ' data-scroll="' . esc_attr( $scroll_enabled ? '1' : '' ) . '"'
              . ' data-scroll-speed="' . esc_attr( $scroll_speed ) . '"'
              . ' data-show-metals="' . esc_attr( $show_metals_raw ) . '"'
              . '>';
        $html .= $scroll_enabled
            ? '  <div class="smiqw-line smiqw-marquee" role="region" aria-label="Sound money quotes ticker" aria-roledescription="marquee"><div class="smiqw-marquee__track"><div class="smiqw-marquee__content">' . $line . '</div><div class="smiqw-marquee__content" aria-hidden="true">' . $line . '</div></div></div>'
            : '  <div class="smiqw-line">' . $line . '</div>';
        $html .= '  <div class="smiqw-updated-row"><div class="smiqw-updated">' . $updated . '</div></div>';
        $html .= '</div>';

        return $html;
    }
}

add_action( 'plugins_loaded', [ 'SMIQW_Plugin', 'init' ] );
register_activation_hook( __FILE__, [ 'SMIQW_Plugin', 'activate' ] );
register_deactivation_hook( __FILE__, [ 'SMIQW_Plugin', 'deactivate' ] );