<?php

namespace SearchDesk;

defined( 'ABSPATH' ) || exit;

class Assets {

	const HANDLE = 'search-desk';

	private static $done = false;

	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register' ), 5 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_for_selector' ), 20 );
		add_action( 'elementor/frontend/after_enqueue_scripts', array( __CLASS__, 'enqueue_for_elementor' ) );
	}

	public static function enqueue_for_elementor() {
		if ( self::elementor_on() ) {
			self::enqueue();
		}
	}

	public static function elementor_on() {
		return Settings::get( 'attach_elementor' ) && did_action( 'elementor/loaded' ) && Settings::get( 'suggestions' ) && Plugin::storefront_on() && ! is_admin();
	}

	public static function register() {
		wp_register_script( self::HANDLE, SEARCH_DESK_URL . 'assets/js/search-desk.js', array(), SEARCH_DESK_VERSION, true );
		wp_register_style( self::HANDLE, SEARCH_DESK_URL . 'assets/css/search-desk.css', array(), SEARCH_DESK_VERSION );
	}

	public static function enqueue_for_selector() {
		if ( '' !== self::selectors() ) {
			self::enqueue();
		}
	}

	public static function enqueue() {
		if ( self::$done ) {
			return;
		}
		if ( ! wp_script_is( self::HANDLE, 'registered' ) ) {
			self::register();
		}
		self::$done = true;
		wp_enqueue_script( self::HANDLE );
		wp_enqueue_style( self::HANDLE );
		$config = apply_filters( 'search_desk_frontend_config', self::config() );
		wp_add_inline_script( self::HANDLE, 'window.searchDeskConfig = ' . wp_json_encode( $config ) . ';', 'before' );
	}

	public static function is_enqueued() {
		return self::$done;
	}

	public static function selectors() {
		$list = array_filter( array( (string) Settings::get( 'custom_selector' ) ) );
		$more = apply_filters( 'search_desk_attach_selectors', array() );
		foreach ( is_array( $more ) ? $more : array() as $selector ) {
			$selector = is_string( $selector ) ? Settings::selector( $selector ) : '';
			if ( '' !== $selector ) {
				$list[] = $selector;
			}
		}
		return implode( ',', array_unique( $list ) );
	}

	public static function config() {
		$config = array(
			'restUrl'   => esc_url_raw( rest_url( Suggest_Endpoint::NAMESPACE_V1 . Suggest_Endpoint::ROUTE ) ),
			'ajaxUrl'   => esc_url_raw( add_query_arg( 'action', Suggest_Endpoint::AJAX_ACTION, admin_url( 'admin-ajax.php' ) ) ),
			'searchUrl' => esc_url_raw( home_url( '/' ) ),
			'lang'      => Languages::current(),
			'minChars'  => (int) Settings::get( 'min_chars' ),
			'ga'        => (bool) Settings::get( 'ga_event' ),
			'selector'  => self::selectors(),
			'elementor' => self::elementor_on() ? Forms::ELEMENTOR_SELECTOR : '',
			'labels'    => array(
				'search'     => __( 'Search products', 'search-desk' ),
				'categories' => __( 'Categories', 'search-desk' ),
				'tags'       => __( 'Tags', 'search-desk' ),
				/* translators: %s: what the shopper typed */
				'all'        => __( 'See all results for “%s”', 'search-desk' ),
				'none'       => __( 'No products found. Check the spelling or try fewer words.', 'search-desk' ),
				/* translators: %d: number of products */
				'found'      => __( 'Products found: %d', 'search-desk' ),
			),
		);
		if ( is_user_logged_in() ) {
			$config['nonce'] = wp_create_nonce( 'wp_rest' );
		}
		return $config;
	}
}
