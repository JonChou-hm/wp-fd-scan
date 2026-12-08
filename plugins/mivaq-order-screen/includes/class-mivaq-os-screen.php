<?php
/**
 * The order screen page.
 *
 * @package Mivaq_Order_Screen
 */

defined( 'ABSPATH' ) || exit;

/**
 * Serves the standalone order screen at /order-screen/.
 */
class Mivaq_OS_Screen {

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'add_rewrite_rule' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render' ), 0 );
	}

	/**
	 * Register the pretty URL.
	 */
	public static function add_rewrite_rule() {
		add_rewrite_rule( '^' . MIVAQ_OS_SLUG . '/?$', 'index.php?' . MIVAQ_OS_QUERY_VAR . '=1', 'top' );
	}

	/**
	 * Allow our query var.
	 *
	 * @param array $vars Query vars.
	 * @return array
	 */
	public static function query_vars( $vars ) {
		$vars[] = MIVAQ_OS_QUERY_VAR;
		return $vars;
	}

	/**
	 * URL of the order screen.
	 *
	 * @return string
	 */
	public static function url() {
		if ( get_option( 'permalink_structure' ) ) {
			return home_url( '/' . MIVAQ_OS_SLUG . '/' );
		}
		return add_query_arg( MIVAQ_OS_QUERY_VAR, '1', home_url( '/' ) );
	}

	/**
	 * Render the screen when our URL is requested.
	 */
	public static function maybe_render() {
		if ( '1' !== (string) get_query_var( MIVAQ_OS_QUERY_VAR ) ) {
			return;
		}

		// Never cache this page (core, LiteSpeed and other page caches).
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard constant that page cache plugins read.
		}
		do_action( 'litespeed_control_set_nocache', 'mivaq order screen' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own hook to skip caching this page.
		nocache_headers();

		if ( ! headers_sent() ) {
			header( 'X-Robots-Tag: noindex, nofollow', true );
			header( 'X-Frame-Options: SAMEORIGIN', true );
			header( 'X-Content-Type-Options: nosniff', true );
			header( 'Referrer-Policy: same-origin', true );
		}

		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( self::url() ) );
			exit;
		}

		if ( ! current_user_can( MIVAQ_OS_CAP ) ) {
			wp_die(
				esc_html__( 'Your account does not have access to the order screen. Please ask the shop owner.', 'mivaq-order-screen' ),
				esc_html__( 'Access denied', 'mivaq-order-screen' ),
				array( 'response' => 403 )
			);
		}

		$user = wp_get_current_user();
		$s    = mivaq_os_settings();

		$accept_label   = '' !== $s['accept_label'] ? $s['accept_label'] : __( 'Accept order', 'mivaq-order-screen' );
		$complete_label = '' !== $s['complete_label'] ? $s['complete_label'] : __( 'Sent / Collected', 'mivaq-order-screen' );

		$config = array(
			'restUrl'         => esc_url_raw( rest_url( 'mivaq-os/v1/' ) ),
			'nonce'           => wp_create_nonce( 'wp_rest' ),
			'lateMinutes'     => (int) $s['late_minutes'],
			'pollSeconds'     => (int) $s['poll_seconds'],
			'settingsVersion' => Mivaq_OS_Rest::settings_version(),
			'workerUrl'       => esc_url_raw( add_query_arg( 'ver', MIVAQ_OS_VERSION . '.' . (int) filemtime( MIVAQ_OS_DIR . 'assets/worker.js' ), plugins_url( 'assets/worker.js', MIVAQ_OS_FILE ) ) ),
			'options'         => array(
				'alarmSound'      => $s['alarm_sound'],
				'alarmVolume'     => (int) $s['alarm_volume'],
				'alarmRepeat'     => (bool) $s['alarm_repeat'],
				'notifications'   => (bool) $s['notifications'],
				'usePreparing'    => (bool) $s['use_preparing'],
				'confirmComplete' => (bool) $s['confirm_complete'],
				'showPrint'       => (bool) $s['show_print'],
				'showStats'       => (bool) $s['show_stats'],
			),
			'i18n'            => array(
				'newOrders'      => __( 'New orders', 'mivaq-order-screen' ),
				'orders'         => __( 'Orders', 'mivaq-order-screen' ),
				'preparing'      => __( 'Preparing', 'mivaq-order-screen' ),
				'accept'         => $accept_label,
				'complete'       => $complete_label,
				'confirm'        => __( 'Tap again to confirm', 'mivaq-order-screen' ),
				'noNew'          => __( 'No new orders. Waiting…', 'mivaq-order-screen' ),
				'noPreparing'    => __( 'Nothing being prepared.', 'mivaq-order-screen' ),
				'note'           => __( 'Note', 'mivaq-order-screen' ),
				'acceptedBy'     => __( 'Accepted by', 'mivaq-order-screen' ),
				'live'           => __( 'Live', 'mivaq-order-screen' ),
				'offline'        => __( 'Connection lost – retrying…', 'mivaq-order-screen' ),
				'actionFailed'   => __( 'That did not work. Please try again.', 'mivaq-order-screen' ),
				'orderGone'      => __( 'This order was already updated.', 'mivaq-order-screen' ),
				'titleNew'       => __( 'NEW ORDER', 'mivaq-order-screen' ),
				'late'           => __( 'LATE', 'mivaq-order-screen' ),
				'onHold'         => __( 'On hold', 'mivaq-order-screen' ),
				'print'          => __( 'Print', 'mivaq-order-screen' ),
				'items'          => __( 'items', 'mivaq-order-screen' ),
				'statsToday'     => __( 'orders today', 'mivaq-order-screen' ),
				'statsSent'      => __( 'sent', 'mivaq-order-screen' ),
				'statsAvg'       => __( 'avg', 'mivaq-order-screen' ),
				'statsMin'       => __( 'min', 'mivaq-order-screen' ),
				'wakeLockFailed' => __( 'Keep this screen on: turn on "stay awake" in the device settings.', 'mivaq-order-screen' ),
				'soundBlocked'   => __( 'New order! The alarm sound was paused by the device. Tap the button to turn it back on.', 'mivaq-order-screen' ),
				'loginAgain'     => __( 'The screen has stopped updating. Please reload this page or log in again.', 'mivaq-order-screen' ),
			),
		);

		// Asset version follows the file's last change, so browsers and caches always load the newest file.
		$css_ver = MIVAQ_OS_VERSION . '.' . (int) filemtime( MIVAQ_OS_DIR . 'assets/screen.css' );
		$js_ver  = MIVAQ_OS_VERSION . '.' . (int) filemtime( MIVAQ_OS_DIR . 'assets/screen.js' );
		wp_register_style( 'mivaq-os-screen', plugins_url( 'assets/screen.css', MIVAQ_OS_FILE ), array(), $css_ver );
		wp_add_inline_style( 'mivaq-os-screen', self::custom_css( $s ) );
		wp_register_script( 'mivaq-os-screen', plugins_url( 'assets/screen.js', MIVAQ_OS_FILE ), array(), $js_ver, true );
		wp_add_inline_script(
			'mivaq-os-screen',
			'window.MivaqOS = ' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';',
			'before'
		);

		$screen_title    = '' !== $s['screen_title'] ? $s['screen_title'] : get_bloginfo( 'name' );
		$logo_url        = self::logo_url( $s );
		$show_title_text = '' === $logo_url || '' !== $s['screen_title'];
		$user_name       = $user->display_name;
		$logout_url      = wp_logout_url( self::url() );
		$website_layout  = 'website' === self::layout_for( $user, $s );
		$app_classes     = array(
			'mos-app',
			$website_layout ? 'mos-layout-website' : 'mos-layout-standalone',
			'mos-theme-' . $s['theme'],
			'mos-size-' . $s['card_size'],
			'mos-font-' . $s['font_size'],
			$s['use_preparing'] ? 'mos-two-step' : 'mos-one-step',
			sanitize_hex_color( (string) $s['brand_color'] ) ? 'mos-has-brand' : 'mos-no-brand',
		);
		$show_stats      = (bool) $s['show_stats'];
		$show_fullscreen = (bool) $s['show_fullscreen'];
		$show_credit     = (bool) $s['show_credit'];

		if ( $website_layout ) {
			// "Inside your website": the theme's own header and footer around the board.
			wp_enqueue_style( 'mivaq-os-screen' );
			wp_enqueue_script( 'mivaq-os-screen' );
			add_filter(
				'pre_get_document_title',
				static function () use ( $screen_title ) {
					return esc_html( __( 'Order Screen', 'mivaq-order-screen' ) . ' – ' . $screen_title );
				},
				99
			);
			add_filter(
				'body_class',
				static function ( $classes ) {
					$classes[] = 'mos-in-website';
					return $classes;
				}
			);
			add_filter( 'wp_robots', 'wp_robots_no_robots' );
			get_header();
			require MIVAQ_OS_DIR . 'templates/app.php';
			get_footer();
			exit;
		}

		require MIVAQ_OS_DIR . 'templates/screen.php';
		exit;
	}

	/**
	 * CSS variables from the colour settings (values are validated hex colours).
	 *
	 * @param array $s Settings.
	 * @return string
	 */
	private static function custom_css( array $s ) {
		$accent = sanitize_hex_color( $s['accent_color'] ) ? $s['accent_color'] : '#22c55e';
		$late   = sanitize_hex_color( $s['late_color'] ) ? $s['late_color'] : '#ef4444';
		$css    = '--mos-accent:' . $accent . ';--mos-accent-text:' . self::text_on( $accent ) . ';--mos-late:' . $late . ';--mos-late-text:' . self::text_on( $late ) . ';';
		$brand  = sanitize_hex_color( (string) $s['brand_color'] );
		if ( $brand ) {
			$css .= '--mos-brand:' . $brand . ';--mos-brand-text:' . self::text_on( $brand ) . ';';
		}
		return '#mos-app.mos-app{' . $css . '}';
	}

	/**
	 * Black or white text, whichever reads better on a colour.
	 *
	 * @param string $hex Hex colour.
	 * @return string
	 */
	private static function text_on( $hex ) {
		$hex = ltrim( $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		$r = hexdec( substr( $hex, 0, 2 ) );
		$g = hexdec( substr( $hex, 2, 2 ) );
		$b = hexdec( substr( $hex, 4, 2 ) );
		return ( ( $r * 299 + $g * 587 + $b * 114 ) / 1000 ) > 150 ? '#111418' : '#ffffff';
	}

	/**
	 * Layout for a user: their own choice from the screen, otherwise the site setting.
	 *
	 * @param WP_User $user User.
	 * @param array   $s    Settings.
	 * @return string
	 */
	public static function layout_for( $user, array $s ) {
		$choice = (string) get_user_meta( $user->ID, 'mivaq_os_layout', true );
		return in_array( $choice, array( 'standalone', 'website' ), true ) ? $choice : $s['layout'];
	}

	/**
	 * Logo: the one chosen in the settings, otherwise the site logo from the theme.
	 * Returns an empty string when there is none (the site name is shown instead).
	 *
	 * @param array $s Settings.
	 * @return string
	 */
	private static function logo_url( array $s ) {
		$logo_id = (int) $s['logo_id'];
		if ( ! $logo_id ) {
			$logo_id = (int) get_theme_mod( 'custom_logo' );
		}
		if ( ! $logo_id ) {
			// Elementor "Site Logo" (Site Settings of the active kit).
			$kit_id = (int) get_option( 'elementor_active_kit' );
			$kit    = $kit_id ? get_post_meta( $kit_id, '_elementor_page_settings', true ) : array();
			if ( is_array( $kit ) && ! empty( $kit['site_logo']['id'] ) ) {
				$logo_id = (int) $kit['site_logo']['id'];
			}
		}
		if ( ! $logo_id || ! wp_attachment_is_image( $logo_id ) ) {
			return '';
		}
		$url = wp_get_attachment_image_url( $logo_id, 'medium' );
		return $url ? (string) $url : '';
	}
}
