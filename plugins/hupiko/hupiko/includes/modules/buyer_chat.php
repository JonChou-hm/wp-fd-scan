<?php
defined( 'ABSPATH' ) || exit;

class Hupiko_Buyer_Chat {

	const HANDLE = 'hupiko-buyer-chat';

	const API_BASE = 'https://app.hupiko.com';

	const KEY_PATTERN = '/^bc_[A-Za-z0-9_-]{16,40}$/';

	const MAX_REF_IDS = 5;

	const BUTTON  = 56;
	const GAP     = 12;
	const WA_DESK = 24;
	const WA_MOB  = 16;
	const WA_BAR  = 71;

	public static function init() {
		add_filter( 'woocommerce_admin_settings_sanitize_option_hupiko_buyer_chat_site_key', array( __CLASS__, 'sanitize_site_key' ), 10, 3 );
		add_filter( 'woocommerce_admin_settings_sanitize_option_hupiko_buyer_chat_bottom_offset', array( __CLASS__, 'sanitize_offset' ), 10, 3 );

		if ( ! hupiko_on( 'hupiko_buyer_chat_enabled' ) || '' === self::site_key() ) {
			return;
		}

		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 99999 );
		add_filter( 'script_loader_tag', array( __CLASS__, 'script_tag' ), 10, 2 );
	}

	public static function site_key() {
		$key = trim( (string) get_option( 'hupiko_buyer_chat_site_key', '' ) );
		return preg_match( self::KEY_PATTERN, $key ) ? $key : '';
	}

	public static function api_base() {
		$base = (string) apply_filters( 'hupiko_buyer_chat_api_base', self::API_BASE );
		return untrailingslashit( esc_url_raw( $base ) );
	}

	private static function scope_matches() {
		$scope = get_option( 'hupiko_buyer_chat_pages', 'all' );
		if ( 'product' === $scope ) {
			return function_exists( 'is_product' ) && is_product();
		}
		if ( 'no_cart_checkout' === $scope ) {
			return ! ( ( function_exists( 'is_cart' ) && is_cart() ) || ( function_exists( 'is_checkout' ) && is_checkout() ) );
		}
		return true;
	}

	public static function enqueue() {
		if ( is_admin() || ! self::scope_matches() ) {
			return;
		}
		$file = HUPIKO_DIR . 'assets/buyer-chat/buyer-chat.js';
		$ver  = HUPIKO_VERSION . ( file_exists( $file ) ? '.' . filemtime( $file ) : '' );
		wp_enqueue_script(
			self::HANDLE,
			HUPIKO_URL . 'assets/buyer-chat/buyer-chat.js',
			array(),
			$ver,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		$css = self::mobile_offset_css();
		if ( '' !== $css ) {
			wp_register_style( self::HANDLE, false, array(), HUPIKO_VERSION );
			wp_enqueue_style( self::HANDLE );
			wp_add_inline_style( self::HANDLE, $css );
		}
	}

	public static function script_tag( $tag, $handle ) {
		if ( self::HANDLE !== $handle ) {
			return $tag;
		}
		$attrs = array(
			'data-site-key' => self::site_key(),
			'data-api-base' => self::api_base(),
		);
		$ref = self::product_ref();
		if ( '' !== $ref ) {
			$attrs['data-product-ref'] = $ref;
		}
		$privacy = self::privacy_url();
		if ( '' !== $privacy ) {
			$attrs['data-privacy-url'] = $privacy;
		}
		$offset = self::desktop_offset();
		if ( $offset > 0 ) {
			$attrs['data-bottom-offset'] = (string) $offset;
		}
		$urls = array( 'data-api-base', 'data-privacy-url' );
		$html = '';
		foreach ( $attrs as $name => $value ) {
			$html .= ' ' . $name . '="' . ( in_array( $name, $urls, true ) ? esc_url( $value ) : esc_attr( $value ) ) . '"';
		}
		return preg_replace( '/<script\b/', '<script' . $html, $tag, 1 );
	}

	public static function product_ref() {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return '';
		}
		$product = wc_get_product( get_queried_object_id() );
		if ( ! $product instanceof WC_Product ) {
			return '';
		}
		$ids = array( $product->get_id() );
		if ( $product->is_type( 'variable' ) && is_callable( array( $product, 'get_visible_children' ) ) ) {
			$ids = array_merge( $ids, $product->get_visible_children() );
		} elseif ( $product->is_type( 'grouped' ) ) {
			$ids = array_merge( $ids, $product->get_children() );
		}
		$ids = array_slice( array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) ), 0, self::MAX_REF_IDS );
		return implode( '-', $ids );
	}

	public static function privacy_url() {
		$url = get_privacy_policy_url();
		if ( '' === $url && function_exists( 'wc_privacy_policy_page_id' ) ) {
			$page_id = wc_privacy_policy_page_id();
			$url     = $page_id > 0 ? (string) get_permalink( $page_id ) : '';
		}
		return (string) $url;
	}

	private static function custom_offset() {
		$raw = trim( (string) get_option( 'hupiko_buyer_chat_bottom_offset', '' ) );
		return '' === $raw ? null : max( 0, min( 399, (int) $raw ) );
	}

	private static function shares_corner_with_whatsapp() {
		return class_exists( 'Hupiko_Whatsapp' ) && 'right' === Hupiko_Whatsapp::float_corner();
	}

	public static function desktop_offset() {
		$custom = self::custom_offset();
		if ( null !== $custom ) {
			return $custom;
		}
		return self::shares_corner_with_whatsapp() ? self::WA_DESK + self::BUTTON + self::GAP : 0;
	}

	private static function mobile_offset_css() {
		if ( null !== self::custom_offset() ) {
			return '';
		}
		$sel = 'buyer-chat-widget[data-bc-host]';
		if ( self::shares_corner_with_whatsapp() ) {
			$plain = self::WA_MOB + self::BUTTON + self::GAP;
			$bar   = self::WA_BAR + self::BUTTON + self::GAP;
			return '@media screen and (max-width:782px){' . $sel . '{--bc-bottom:' . $plain . 'px!important;}'
				. 'body:has(.wd-toolbar) ' . $sel . '{--bc-bottom:' . $bar . 'px!important;}}';
		}
		return '@media screen and (max-width:782px){body:has(.wd-toolbar) ' . $sel . '{--bc-bottom:' . self::WA_BAR . 'px!important;}}';
	}

	public static function sanitize_site_key( $value, $option, $raw_value ) {
		$key = trim( sanitize_text_field( (string) $raw_value ) );
		if ( '' === $key || preg_match( self::KEY_PATTERN, $key ) ) {
			return $key;
		}
		Hupiko_Settings::note_save_correction( __( 'Chat bot: the site key was not saved - copy it again from Hupiko > Settings > AI > Site Chat Bot (it starts with "bc_").', 'hupiko' ) );
		return '';
	}

	public static function sanitize_offset( $value, $option, $raw_value ) {
		$raw = trim( sanitize_text_field( (string) $raw_value ) );
		if ( '' === $raw || ! is_numeric( $raw ) ) {
			return '';
		}
		return (string) max( 0, min( 399, (int) $raw ) );
	}

	public static function settings_fields() {
		if ( 'buyer_chat' !== Hupiko_Settings::current_tab() ) {
			return array();
		}
		return array(
			array(
				'title' => __( 'Chat Bot', 'hupiko' ),
				'type'  => 'title',
				'desc'  => __( 'Adds your store\'s chat assistant to the corner of your site. Visitors can ask about their order and shipping status, returns and exchanges, and products and stock; the answers come from the Hupiko service. The assistant is set up in the Hupiko panel (Settings > AI > Site Chat Bot): turn it on there, then copy the site key here.', 'hupiko' ),
				'id'    => 'hupiko_buyer_chat_section',
			),
			array(
				'title'       => __( 'Chat bot', 'hupiko' ),
				'desc'        => __( 'Enable', 'hupiko' ),
				'desc_tip'    => __( 'Shows the chat button in the bottom right corner of the pages chosen below. Nothing is loaded while it is off or the site key is empty.', 'hupiko' ),
				'hupiko_more' => __( 'Messages written in the chat window go directly from the visitor\'s browser to Hupiko (app.hupiko.com); your site\'s server sends nothing.', 'hupiko' ),
				'id'          => 'hupiko_buyer_chat_enabled',
				'type'        => 'checkbox',
				'default'     => 'no',
			),
			array(
				'title'       => __( 'Site key', 'hupiko' ),
				'desc'        => __( 'Copy it from Hupiko > Settings > AI > Site Chat Bot. It starts with <code>bc_</code>.', 'hupiko' ),
				'hupiko_more' => __( 'The key only tells Hupiko which store the chat belongs to; it is not a password. If you renew the key in Hupiko, paste the new one here.', 'hupiko' ),
				'id'          => 'hupiko_buyer_chat_site_key',
				'type'        => 'text',
				'default'     => '',
				'css'         => 'min-width:360px;',
				'custom_attributes' => array(
					'autocomplete' => 'off',
					'spellcheck'   => 'false',
				),
			),
			array(
				'title'   => __( 'Visible pages', 'hupiko' ),
				'id'      => 'hupiko_buyer_chat_pages',
				'type'    => 'select',
				'default' => 'all',
				'options' => array(
					'all'              => __( 'All pages', 'hupiko' ),
					'no_cart_checkout' => __( 'All pages except cart and checkout', 'hupiko' ),
					'product'          => __( 'Only product pages', 'hupiko' ),
				),
				'css'               => 'min-width:280px;',
				'custom_attributes' => array( 'data-hupiko-requires' => 'hupiko_buyer_chat_enabled' ),
			),
			array(
				'title'       => __( 'Distance from bottom', 'hupiko' ),
				'desc'        => __( 'In pixels. Leave empty to place the button automatically.', 'hupiko' ),
				'hupiko_more' => __( 'Automatic placement puts the chat button above the floating WhatsApp button when both are in the bottom right corner, and above the mobile bottom toolbar of the Woodmart theme. Enter a number only if another floating element still overlaps it.', 'hupiko' ),
				'id'          => 'hupiko_buyer_chat_bottom_offset',
				'type'        => 'number',
				'default'     => '',
				'placeholder' => __( 'Automatic', 'hupiko' ),
				'css'         => 'width:110px;',
				'custom_attributes' => array(
					'min'                  => '0',
					'max'                  => '399',
					'step'                 => '1',
					'data-hupiko-requires' => 'hupiko_buyer_chat_enabled',
				),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'hupiko_buyer_chat_section',
			),
		);
	}

	public static function settings_extra() {
		if ( 'buyer_chat' !== Hupiko_Settings::current_tab() ) {
			return;
		}
		if ( ! hupiko_on( 'hupiko_buyer_chat_enabled' ) ) {
			$text = __( 'The chat bot is off - nothing is loaded on your site.', 'hupiko' );
		} elseif ( '' === self::site_key() ) {
			$text = __( 'The chat bot is on but the site key is empty, so it is not shown yet.', 'hupiko' );
		} else {
			$text = __( 'The chat button is shown on your site. If it does not open, check that the assistant is turned on for this site in Hupiko and that the site address there matches this site.', 'hupiko' );
		}
		echo '<h2>' . esc_html__( 'Status', 'hupiko' ) . '</h2><p class="description">' . esc_html( $text ) . '</p>';
	}
}
