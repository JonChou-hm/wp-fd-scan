<?php
/**
 * Seamless Integration
 *
 * Automatically replaces default WordPress and WooCommerce search forms
 * with the Neuroon Search widget.
 *
 * @package Neuroon_Search
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Neuroon_Widget_Seamless {

	const OPTION_ENABLED = 'neuroon_seamless_enabled';
	const OPTION_MODE = 'neuroon_seamless_mode';
	const OPTION_CUSTOM_SELECTORS = 'neuroon_seamless_custom_selectors';
	const OPTION_EXCLUDE_SELECTORS = 'neuroon_seamless_exclude_selectors';
	const OPTION_LAYOUT = 'neuroon_seamless_layout';

	/**
	 * Full selector list for 'all' mode (Fix #1)
	 *
	 * Removed dangerous generic selectors that cause conflicts:
	 * - '.search-form' - Too generic, matches Divi/Elementor internal elements
	 * - 'form.searchform' - Common class name, causes false positives
	 * - '#searchform' - ID selector, can only exist once, causes unpredictable behavior
	 *
	 * Kept only high-specificity selectors that reliably identify search forms.
	 */
	private static $default_selectors = array(
		'form[role="search"]',
		'.woocommerce-product-search',
		'.widget_product_search form',
		'form.wc-product-search',
		'.widget_search form',
		'[data-block-name="core/search"]',
	);

	/**
	 * WooCommerce-only selectors
	 */
	private static $woocommerce_selectors = array(
		'.woocommerce-product-search',
		'.widget_product_search form',
		'form.wc-product-search',
	);

	/**
	 * Conservative selectors (Fix #6)
	 *
	 * Minimal, high-specificity selectors less likely to conflict with themes.
	 * Use this mode if 'all' mode causes layout issues or unwanted replacements.
	 *
	 * Only targets:
	 * - Standard WooCommerce product search class
	 * - WordPress widget search form in sidebar
	 */
	private static $conservative_selectors = array(
		'.woocommerce-product-search',
		'.widget_search form',
	);

	private static $replacement_count = 0;

	private static $request_prefix = '';

	public static function init() {
		if ( ! self::is_enabled() ) {
			return;
		}

		if ( ! Neuroon_Widget_Token::is_valid_config() || Neuroon_Widget_Token::store_has_no_gem() ) {
			return;
		}

		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );

		add_filter( 'get_search_form', array( __CLASS__, 'filter_search_form' ), 999 );
		add_filter( 'get_product_search_form', array( __CLASS__, 'filter_search_form' ), 999 );

		if ( self::get_mode() !== 'custom' ) {
			add_filter( 'render_block', array( __CLASS__, 'filter_search_block' ), 10, 2 );
		}
	}

	public static function is_enabled() {
		return (bool) get_option( self::OPTION_ENABLED, false );
	}

	public static function get_mode() {
		// Default to 'conservative' for maximum theme compatibility (Fix #1)
		return get_option( self::OPTION_MODE, 'conservative' );
	}

	public static function get_layout() {
		return get_option( self::OPTION_LAYOUT, 'compact' );
	}

	public static function get_theme() {
		return get_option( 'neuroon_widget_theme', 'auto' );
	}

	public static function get_selectors() {
		$mode = self::get_mode();

		switch ( $mode ) {
			case 'woocommerce':
				$selectors = self::$woocommerce_selectors;
				break;

			case 'conservative':
				$selectors = self::$conservative_selectors;
				break;

			case 'custom':
				$selectors = array();
				break;

			case 'all':
			default:
				$selectors = self::$default_selectors;
				break;
		}

		// Custom selectors are additive in ALL modes
		$custom = get_option( self::OPTION_CUSTOM_SELECTORS, '' );
		if ( ! empty( $custom ) ) {
			$selectors = array_merge( $selectors, self::parse_selectors( $custom ) );
		}

		$exclude = self::get_exclude_selectors();
		if ( ! empty( $exclude ) ) {
			$selectors = array_diff( $selectors, $exclude );
		}

		return apply_filters( 'neuroon_seamless_selectors', array_unique( $selectors ) );
	}

	/**
	 * Get parsed exclude selectors list.
	 *
	 * @return string[]
	 */
	public static function get_exclude_selectors() {
		$exclude = get_option( self::OPTION_EXCLUDE_SELECTORS, '' );
		if ( empty( $exclude ) ) {
			return array();
		}
		return self::parse_selectors( $exclude );
	}

	private static function parse_selectors( $text ) {
		if ( empty( $text ) ) {
			return array();
		}

		$lines = preg_split( '/[\r\n,]+/', $text );
		$selectors = array();

		foreach ( $lines as $line ) {
			$selector = trim( $line );
			if ( ! empty( $selector ) && self::is_valid_selector( $selector ) ) {
				$selectors[] = $selector;
			}
		}

		return $selectors;
	}

	/**
	 * Validate CSS selector using whitelist approach
	 *
	 * Only allows characters that are valid in CSS selectors.
	 * This prevents XSS through malicious selector injection.
	 *
	 * @param string $selector The selector to validate.
	 * @return bool True if valid, false otherwise.
	 */
	private static function is_valid_selector( $selector ) {
		// Max length check
		if ( strlen( $selector ) > 200 || strlen( $selector ) < 1 ) {
			return false;
		}

		// Whitelist: Only allow valid CSS selector characters (Fix #11)
		// Allowed: alphanumeric, hyphen, underscore, dot, hash, brackets, quotes,
		// colon, asterisk, combinators (>, +, ~), namespace (|), space, equals,
		// parentheses (for :not(), :has(), etc.), comma (for selector lists)
		$whitelist_pattern = '/^[a-zA-Z0-9\-_\.\#\[\]\=\"\'\:\*\>\+\~\|\s\^\(\)\,]+$/';

		if ( ! preg_match( $whitelist_pattern, $selector ) ) {
			return false;
		}

		// Validate balanced quotes - reject unbalanced or mismatched quotes
		// Count quotes and ensure they're balanced
		$double_quotes = substr_count( $selector, '"' );
		$single_quotes = substr_count( $selector, "'" );

		// Quotes should come in pairs (for attribute selectors like [data-x="value"])
		if ( $double_quotes % 2 !== 0 || $single_quotes % 2 !== 0 ) {
			return false;
		}

		// Validate balanced brackets
		$open_brackets = substr_count( $selector, '[' );
		$close_brackets = substr_count( $selector, ']' );
		if ( $open_brackets !== $close_brackets ) {
			return false;
		}

		// Validate balanced parentheses (Fix #11 - for :not(), :has(), etc.)
		$open_parens = substr_count( $selector, '(' );
		$close_parens = substr_count( $selector, ')' );
		if ( $open_parens !== $close_parens ) {
			return false;
		}

		// Additional safety: reject anything that looks like JS injection attempts
		// even if it passed the whitelist (belt and suspenders)
		$dangerous_patterns = array(
			'javascript',
			'expression',
			'behavior',
			'binding',
			'moz-binding',
		);

		$lower_selector = strtolower( $selector );
		foreach ( $dangerous_patterns as $pattern ) {
			if ( strpos( $lower_selector, $pattern ) !== false ) {
				return false;
			}
		}

		return true;
	}

	public static function enqueue_assets() {
		Neuroon_Widget_Manager::enqueue_assets();

		wp_enqueue_style( 'neuroon-widget-wrapper' );
		wp_add_inline_style( 'neuroon-widget-wrapper', '.neuroon-seamless-js, .neuroon-seamless-replacement { width: 100%; }' );

		wp_enqueue_script(
			'neuroon-seamless',
			NEUROON_PLUGIN_URL . 'assets/js/widget-seamless.js',
			array( 'neuroon-widget', 'neuroon-widget-init' ),
			NEUROON_VERSION,
			true
		);

		self::add_inline_config();
	}

	/**
	 * Attach seamless config as inline script BEFORE widget-seamless.js
	 *
	 * Uses wp_add_inline_script with 'before' position so WordPress outputs
	 * the config immediately before the IIFE executes. This guarantees
	 * window.neuroonSeamless exists when the script reads it.
	 */
	private static function add_inline_config() {
		$token = Neuroon_Widget_Token::generate();
		if ( is_wp_error( $token ) ) {
			return;
		}

		$config = Neuroon_Widget_Config::build( array(
			'theme' => self::get_theme(),
		) );
		$js_config = Neuroon_Widget_Config::to_js_config( $config, $token );

		$json = Neuroon_Widget_Config::to_safe_json( self::build_seamless_config( $js_config ) );
		if ( empty( $json ) || $json === 'null' ) {
			return;
		}

		wp_add_inline_script(
			'neuroon-seamless',
			'window.neuroonSeamless = ' . $json . ';',
			'before'
		);
	}

	public static function build_seamless_config( $js_config ) {
		$mode = self::get_mode();

		return array(
			'selectors'         => self::get_selectors(),
			'excludeSelectors'  => array_values( self::get_exclude_selectors() ),
			'config'            => $js_config,
			'layout'            => self::get_layout(),
			'trackingEnabled'   => Neuroon_Widget_Config::is_tracking_consent_granted() && (bool) get_option( 'neuroon_widget_click_tracking', true ),
			'mode'              => $mode,
			'universalFallback' => (bool) apply_filters( 'neuroon_seamless_universal_fallback', 'all' === $mode, $mode ),
		);
	}

	public static function filter_search_form( $form ) {
		$mode = self::get_mode();

		if ( $mode === 'custom' ) {
			return $form;
		}

		// In woocommerce mode, only replace WooCommerce product search forms
		if ( $mode === 'woocommerce' && current_filter() === 'get_search_form' ) {
			return $form;
		}

		$replacement = self::get_replacement_html();

		// Fall back to original form if replacement is empty (safety net).
		// get_replacement_html() already passes the widget HTML through
		// wp_kses() with the widget whitelist.
		return ! empty( $replacement ) ? $replacement : $form;
	}

	public static function filter_search_block( $block_content, $block ) {
		$search_blocks = array( 'core/search', 'woocommerce/product-search' );

		if ( ! in_array( $block['blockName'], $search_blocks, true ) ) {
			return $block_content;
		}

		$mode = self::get_mode();
		if ( in_array( $mode, array( 'woocommerce', 'conservative' ), true ) && $block['blockName'] === 'core/search' ) {
			return $block_content;
		}

		$replacement = self::get_replacement_html();

		// get_replacement_html() returns wp_kses()-escaped output; safe to
		// return directly from this filter callback.
		return ! empty( $replacement ) ? $replacement : $block_content;
	}

	private static function get_replacement_html() {
		if ( ! class_exists( 'Neuroon_Widget_Manager' ) ) {
			return '';
		}

		self::$replacement_count++;

		// render_safe() wraps the widget HTML in wp_kses() with the widget
		// whitelist so callers can use the output in callback returns.
		return Neuroon_Widget_Manager::render_safe( array(
			'layout' => self::get_layout(),
			'theme'  => self::get_theme(),
			'id'     => 'neuroon-seamless-' . self::get_request_prefix() . '-' . self::$replacement_count,
			'class'  => 'neuroon-seamless-replacement',
		) );
	}

	private static function get_request_prefix() {
		if ( '' === self::$request_prefix ) {
			self::$request_prefix = dechex( random_int( 0x100000, 0xffffff ) );
		}

		return self::$request_prefix;
	}

	public static function save_settings( $data ) {
		$enabled = isset( $data['enabled'] ) && $data['enabled'];
		update_option( self::OPTION_ENABLED, $enabled );

		$mode = isset( $data['mode'] ) ? sanitize_text_field( $data['mode'] ) : 'conservative';
		if ( ! in_array( $mode, array( 'all', 'woocommerce', 'conservative', 'custom' ), true ) ) {
			$mode = 'conservative';
		}
		update_option( self::OPTION_MODE, $mode );

		$custom = isset( $data['custom_selectors'] ) ? sanitize_textarea_field( $data['custom_selectors'] ) : '';
		update_option( self::OPTION_CUSTOM_SELECTORS, $custom );

		$exclude = isset( $data['exclude_selectors'] ) ? sanitize_textarea_field( $data['exclude_selectors'] ) : '';
		update_option( self::OPTION_EXCLUDE_SELECTORS, $exclude );

		$layout = isset( $data['layout'] ) ? sanitize_text_field( $data['layout'] ) : 'compact';
		if ( ! in_array( $layout, array( 'full', 'compact', 'minimal', 'icon' ), true ) ) {
			$layout = 'compact';
		}
		update_option( self::OPTION_LAYOUT, $layout );

		return true;
	}

	public static function get_settings() {
		return array(
			'enabled'           => self::is_enabled(),
			'mode'              => self::get_mode(),
			'custom_selectors'  => get_option( self::OPTION_CUSTOM_SELECTORS, '' ),
			'exclude_selectors' => get_option( self::OPTION_EXCLUDE_SELECTORS, '' ),
			'layout'            => self::get_layout(),
			'theme'             => self::get_theme(),
		);
	}
}
