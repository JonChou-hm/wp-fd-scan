<?php
defined( 'ABSPATH' ) || exit;

function hupiko_on( $option ) {
	return 'yes' === get_option( $option, 'no' );
}

function hupiko_sanitize_label( $value, $keep_newlines = false ) {
	$str = wp_check_invalid_utf8( (string) $value );
	if ( false !== strpos( $str, '<' ) ) {
		$str = wp_pre_kses_less_than( $str );
		$str = wp_strip_all_tags( $str, false );

		$str = str_replace( "<\n", "&lt;\n", $str );
	}
	if ( ! $keep_newlines ) {
		$str = preg_replace( '/[\r\n\t ]+/', ' ', $str );
	}
	return trim( $str );
}

function hupiko_money( $amount ) {
	$amount   = round( (float) $amount, 2 );
	$negative = $amount < 0;
	$abs      = abs( $amount );
	$decimals = abs( $abs - floor( $abs ) ) >= 0.005 ? 2 : 0;
	$number   = number_format( $abs, $decimals, ',', '.' );
	$symbol   = function_exists( 'get_woocommerce_currency_symbol' )
		? html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' )
		: '₺';
	return ( $negative ? '-' : '' ) . $number . "\u{00A0}" . $symbol;
}

function hupiko_price_rounding() {
	return 'end059' === get_option( 'hupiko_price_rounding', 'whole' ) ? 'end059' : 'whole';
}

function hupiko_round_discounted( $value ) {
	$value = (float) $value;
	$whole = floor( $value );
	if ( $whole < 1 ) {
		return $value;
	}
	if ( $whole >= 10 && 'end059' === hupiko_price_rounding() ) {
		$digit  = (int) fmod( $whole, 10 );
		$whole -= 9 === $digit ? 0 : ( $digit >= 5 ? $digit - 5 : $digit );
	}
	return $whole;
}

function hupiko_brand_color() {
	$color = sanitize_hex_color( (string) get_option( 'hupiko_general_brand_color', '' ) );
	return $color ? $color : '#66cc00';
}

function hupiko_corner_style() {
	$style = get_option( 'hupiko_general_corner_style', 'rounded' );
	return in_array( $style, array( 'sharp', 'rounded', 'pill' ), true ) ? $style : 'rounded';
}

function hupiko_brand_vars_css() {
	$corners = array(
		'sharp'   => array( '0', '0', '2px', '0' ),
		'rounded' => array( '14px', '8px', '999px', '11px' ),
		'pill'    => array( '24px', '14px', '999px', '999px' ),
	);
	list( $radius, $radius_s, $radius_full, $radius_btn ) = $corners[ hupiko_corner_style() ];
	$hex  = ltrim( hupiko_brand_color(), '#' );
	$r    = hexdec( substr( $hex, 0, 2 ) );
	$g    = hexdec( substr( $hex, 2, 2 ) );
	$b    = hexdec( substr( $hex, 4, 2 ) );
	$dark = sprintf(
		'#%02x%02x%02x',
		(int) round( $r * 0.86 ),
		(int) round( $g * 0.86 ),
		(int) round( $b * 0.86 )
	);

	$luma = ( 0.299 * $r + 0.587 * $g + 0.114 * $b );
	$ink  = ( $luma >= 150 )
		? sprintf( '#%02x%02x%02x', (int) round( $r * 0.18 ), (int) round( $g * 0.18 ), (int) round( $b * 0.18 ) )
		: '#ffffff';

	$soft_ink = ( $luma >= 150 )
		? sprintf( '#%02x%02x%02x', (int) round( $r * 0.35 ), (int) round( $g * 0.35 ), (int) round( $b * 0.35 ) )
		: '#' . $hex;
	return sprintf(
		':root{--hupiko-color:#%s;--hupiko-color-dark:%s;--hupiko-color-rgb:%d,%d,%d;--hupiko-color-ink:%s;--hupiko-color-soft-ink:%s;--hupiko-radius:%s;--hupiko-radius-s:%s;--hupiko-radius-full:%s;--hupiko-radius-btn:%s;}',
		$hex,
		$dark,
		$r,
		$g,
		$b,
		$ink,
		$soft_ink,
		$radius,
		$radius_s,
		$radius_full,
		$radius_btn
	);
}

function hupiko_remove_field_error( $errors, $field_id, $label = '' ) {
	if ( ! is_wp_error( $errors ) ) {
		return;
	}

	$errors->remove( $field_id . '_required' );
	$errors->remove( $field_id . '_validation' );

	foreach ( $errors->get_error_codes() as $code ) {
		$messages = $errors->get_error_messages( $code );
		$datas    = $errors->get_all_error_data( $code );

		$aligned = count( $messages ) === count( $datas );
		$keep    = array();
		$removed = false;
		foreach ( $messages as $i => $message ) {
			$data     = $aligned && isset( $datas[ $i ] ) ? $datas[ $i ] : '';
			$is_field = ( $aligned && is_array( $data ) && isset( $data['id'] ) && $data['id'] === $field_id )
				|| ( '' !== $label && false !== mb_stripos( $message, $label ) );
			if ( $is_field ) {
				$removed = true;
			} else {
				$keep[] = array( $message, $data );
			}
		}
		if ( ! $removed ) {
			continue;
		}
		$errors->remove( $code );
		foreach ( $keep as $pair ) {
			$errors->add( $code, $pair[0], $pair[1] );
		}
	}
}

function hupiko_is_account_address_context() {

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- yalnız bağlam tespiti; nonce'u uç kendisi doğrular.
	if ( isset( $_GET['wc-ajax'] ) && 'hupiko_ab_save' === $_GET['wc-ajax'] ) {
		return true;
	}
	return ! is_admin() && function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'edit-address' );
}

final class Hupiko {

	private static $instance = null;

	private $modules = array(
		'general'        => 'Hupiko_General',
		'orders'         => 'Hupiko_Orders',
		'order_search'   => 'Hupiko_Order_Search',
		'checkout'       => 'Hupiko_Checkout',
		'catalog'        => 'Hupiko_Catalog',
		'catalog_mode'   => 'Hupiko_Catalog_Mode',
		'shipping'         => 'Hupiko_Shipping',
		'shipping_message' => 'Hupiko_Shipping_Message',
		'address_picker'   => 'Hupiko_Address_Picker',
		'address_book'     => 'Hupiko_Address_Book',
		'shortcodes'     => 'Hupiko_Shortcodes',
		'whatsapp'       => 'Hupiko_Whatsapp',
		'buyer_chat'     => 'Hupiko_Buyer_Chat',
		'reviews'        => 'Hupiko_Reviews',
		'coupons'        => 'Hupiko_Coupons',
		'compliance'     => 'Hupiko_Compliance',
		'returns'        => 'Hupiko_Returns',

		'promo'          => 'Hupiko_Promo',
		'gift_cards'     => 'Hupiko_Gift_Cards',
		'bundles'        => 'Hupiko_Bundles',
		'gift_unlocks'   => 'Hupiko_Gift_Unlocks',
		'set_options'    => 'Hupiko_Set_Options',
		'campaigns'      => 'Hupiko_Campaigns',

		'discounts_hub'  => 'Hupiko_Discounts_Hub',
		'complete_look'  => 'Hupiko_Complete_Look',
		'companions'     => 'Hupiko_Companions',

		'change_log'     => 'Hupiko_Change_Log',

		'tools'          => 'Hupiko_Tools',

	);

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		require_once HUPIKO_DIR . 'includes/class-hupiko-settings.php';

		require_once HUPIKO_DIR . 'includes/class-hupiko-rule-accordion.php';

		add_filter( 'woocommerce_rest_is_request_to_rest_api', array( __CLASS__, 'extend_wc_rest_auth' ) );

		foreach ( $this->modules as $key => $class ) {
			require_once HUPIKO_DIR . 'includes/modules/' . $key . '.php';
			$class::init();
		}

		Hupiko_Settings::init();

		self::purge_legacy_sms();

		add_action( 'admin_notices', array( __CLASS__, 'blocks_checkout_notice' ) );

		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_brand_vars' ), 1 );
	}

	private static function purge_legacy_sms() {
		if ( get_option( 'hupiko_legacy_sms_purged' ) ) {
			return;
		}
		global $wpdb;
		$names = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'hupiko\\_sms\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- tek seferlik geçiş; seçenek adları dinamik (form/olay başına).
		foreach ( $names as $name ) {
			delete_option( $name );
		}
		delete_transient( 'hupiko_sms_last_detail' );
		delete_metadata( 'user', 0, '_hupiko_cart_reminder', '', true );
		wp_clear_scheduled_hook( 'hupiko_sms_cart_scan' );
		wp_unschedule_hook( 'hupiko_sms_send' );
		wp_unschedule_hook( 'hupiko_sms_return_send' );
		update_option( 'hupiko_legacy_sms_purged', '1', true );
	}

	public static function extend_wc_rest_auth( $is_wc_api ) {
		if ( $is_wc_api || empty( $_SERVER['REQUEST_URI'] ) ) {
			return $is_wc_api;
		}
		$prefix = trailingslashit( rest_get_url_prefix() );
		return false !== strpos( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), $prefix . 'hupiko/v1/' );
	}

	public static function enqueue_brand_vars() {
		wp_register_style( 'hupiko-brand-vars', false, array(), HUPIKO_VERSION );
		wp_enqueue_style( 'hupiko-brand-vars' );
		wp_add_inline_style( 'hupiko-brand-vars', hupiko_brand_vars_css() );
	}

	public static function purge_page_caches() {
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}
		do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own purge hook.
		if ( class_exists( '\FlyingPress\Purge' ) ) {
			if ( is_callable( array( '\FlyingPress\Purge', 'purge_everything' ) ) ) {
				\FlyingPress\Purge::purge_everything();
			} elseif ( is_callable( array( '\FlyingPress\Purge', 'purge_pages' ) ) ) {
				\FlyingPress\Purge::purge_pages();
			}
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
		}
		if ( function_exists( 'w3tc_flush_posts' ) ) {
			w3tc_flush_posts();
		}
		if ( function_exists( 'wpfc_clear_all_cache' ) ) {
			wpfc_clear_all_cache( true );
		}
		do_action( 'cache_enabler_clear_complete_cache' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Cache Enabler's own purge hook.
		do_action( 'hupiko_purge_page_caches' );
	}

	private static function classic_checkout_options() {
		return array(
			'hupiko_compliance_preinfo_enabled',
			'hupiko_compliance_agreement_enabled',
			'hupiko_address_picker_enabled',
			'hupiko_checkout_phone_normalize',
			'hupiko_checkout_phone_required',
			'hupiko_checkout_field_order',
			'hupiko_checkout_invoice_fields',
			'hupiko_checkout_address_textarea',
			'hupiko_checkout_hide_postcode',
			'hupiko_checkout_payment_fee_enabled',
			'hupiko_address_book_enabled',
		);
	}

	public static function blocks_checkout_notice() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! function_exists( 'get_current_screen' ) ) {
			return;
		}
		$screen  = get_current_screen();
		$screens = array( 'woocommerce_page_hupiko', 'woocommerce_page_wc-settings', 'plugins' );
		if ( ! $screen || ! in_array( $screen->id, $screens, true ) ) {
			return;
		}

		if ( ! array_filter( self::classic_checkout_options(), 'hupiko_on' ) ) {
			return;
		}

		$page_id = wc_get_page_id( 'checkout' );
		$page    = $page_id > 0 ? get_post( $page_id ) : null;
		if ( ! $page || ! has_block( 'woocommerce/checkout', $page ) ) {
			return;
		}

		echo '<div class="notice notice-error"><p><strong>Hupiko:</strong> '
			. wp_kses_post( __( 'Your checkout page uses the WooCommerce <em>block checkout</em>. Hupiko\'s checkout page features (agreement consents, address picker, invoice type, phone standardization, payment method fee...) only work on the classic <code>[woocommerce_checkout]</code> shortcode page and are currently <strong>disabled</strong> - orders may be placed without agreement consent. Switch the checkout page to the classic shortcode or turn off the related Hupiko settings.', 'hupiko' ) )
			. '</p></div>';
	}
}
