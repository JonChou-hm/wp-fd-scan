<?php
/**
 * Widget Configuration Builder
 *
 * Builds and validates widget configuration from options and shortcode attributes.
 *
 * @package Neuroon_Search
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Neuroon_Widget_Config {

	const DEFAULTS = array(
		'theme'            => 'auto',
		'locale'           => 'auto',
		'layout'           => 'grid',
		'display_mode'     => 'fullscreen',
		'placeholder'      => '',
		'primary_color'    => '#0e7490',
		'results_per_page' => 20,
		'show_suggestions' => true,
		'show_filters'     => true,
		'show_voice'       => true,
		'show_image'       => true,
		'show_ai'          => true,
		'show_comparison'  => true,
		'show_prices'      => true,
		'show_brands'      => true,
		'show_cart'        => true,
		'show_shipping'    => true,
		'click_tracking'   => true,
		'agent_search'     => true,
		'fast_search'      => false,
		'show_mentions'    => true,
		'launcher_style'   => 'inline',
		'fab_position'     => 'bottom-right',
		'show_fab_hint'    => true,
		'fab_hint'         => '',
	);

	const VALID_THEMES = array( 'auto', 'light', 'dark' );
	const VALID_LAUNCHER_STYLES = array( 'inline', 'bubble' );
	const VALID_FAB_POSITIONS = array( 'bottom-right', 'bottom-left', 'bottom-center' );
	const FAB_HINT_MAX_LENGTH = 120;
	const VALID_LOCALES = array( 'es', 'en', 'fr', 'de', 'it', 'pt', 'ca', 'eu', 'gl', 'auto' );
	const SUPPORTED_WIDGET_LOCALES = array( 'es', 'en', 'fr', 'de', 'it', 'pt', 'ca', 'eu', 'gl' );

	/**
	 * Whether the site administrator has granted explicit consent for visitor
	 * tracking (click cookie + conversion events). Disables widget click/conversion
	 * tracking entirely when false. Set during plugin activation; editable in Settings.
	 *
	 * @return bool
	 */
	public static function is_tracking_consent_granted() {
		return (bool) get_option( 'neuroon_tracking_consent', false );
	}

	const VISITOR_CONSENT_CATEGORY = 'statistics';

	public static function is_visitor_tracking_allowed() {
		if ( ! self::is_tracking_consent_granted() ) {
			return false;
		}

		$allowed = true;
		if ( function_exists( 'wp_has_consent' ) ) {
			$allowed = (bool) wp_has_consent( self::VISITOR_CONSENT_CATEGORY );
		}

		return (bool) apply_filters(
			'neuroon_visitor_tracking_allowed',
			$allowed,
			self::VISITOR_CONSENT_CATEGORY
		);
	}
	const VALID_LAYOUTS = array( 'full', 'compact', 'minimal', 'icon', 'grid', 'list' );
	const VALID_RESULT_LAYOUTS = array( 'grid', 'list' );
	const VALID_DISPLAY_MODES = array( 'fullscreen', 'panel', 'modal' );

	private static function resolve_locale( $configured_locale ) {
		if ( 'auto' !== $configured_locale ) {
			return $configured_locale;
		}
		$wp_locale = substr( get_locale(), 0, 2 );
		if ( in_array( $wp_locale, self::SUPPORTED_WIDGET_LOCALES, true ) ) {
			return $wp_locale;
		}
		return 'es';
	}

	public static function get_defaults() {
		return apply_filters( 'neuroon_widget_config_defaults', self::DEFAULTS );
	}

	public static function build( $atts = array() ) {
		$saved_options = self::get_saved_options();
		$defaults      = self::get_defaults();

		$merged = array_merge( $defaults, $saved_options, $atts );

		$config = self::validate( $merged );

		return apply_filters( 'neuroon_widget_config', $config );
	}

	public static function sanitize_atts_layout( $atts ) {
		if ( isset( $atts['layout'] ) && ! in_array( $atts['layout'], self::VALID_RESULT_LAYOUTS, true ) ) {
			unset( $atts['layout'] );
		}
		return $atts;
	}

	public static function get_saved_options() {
		$styles_json = get_option( 'neuroon_widget_styles', '{}' );
		$styles      = is_string( $styles_json ) ? json_decode( $styles_json, true ) : array();
		if ( ! is_array( $styles ) ) {
			$styles = array();
		}

		// Migrate legacy flat styles to themed format { light: {...}, dark: {...} }
		if ( class_exists( 'Neuroon_Widget_Colors' ) && ! Neuroon_Widget_Colors::is_themed_styles( $styles ) ) {
			$styles = Neuroon_Widget_Colors::migrate_to_themed( $styles );
		}

		$dimensions_json = get_option( 'neuroon_widget_dimensions', '{}' );
		$dimensions      = is_string( $dimensions_json ) ? json_decode( $dimensions_json, true ) : array();
		if ( ! is_array( $dimensions ) ) {
			$dimensions = array();
		}

		// For themed styles, dimensions are merged at the root level (not inside light/dark)
		// Final structure: { light: {...}, dark: {...}, cardWidth: "...", ... }
		// Dimensions are theme-independent
		if ( ! empty( $dimensions ) ) {
			$styles = array_merge( $styles, $dimensions );
		}

		return array(
			'theme'            => get_option( 'neuroon_widget_theme', 'auto' ),
			'locale'           => get_option( 'neuroon_widget_locale', 'auto' ),
			'layout'           => get_option( 'neuroon_widget_layout', 'grid' ),
			'display_mode'     => get_option( 'neuroon_widget_display_mode', 'fullscreen' ),
			'placeholder'      => get_option( 'neuroon_widget_placeholder', '' ),
			'primary_color'    => get_option( 'neuroon_widget_primary_color', '#0e7490' ),
			'results_per_page' => (int) get_option( 'neuroon_widget_results_per_page', 20 ),
			'show_suggestions' => (bool) get_option( 'neuroon_widget_show_suggestions', true ),
			'show_filters'     => (bool) get_option( 'neuroon_widget_show_filters', true ),
			'show_voice'       => (bool) get_option( 'neuroon_widget_show_voice', true ),
			'show_image'       => (bool) get_option( 'neuroon_widget_show_image', true ),
			'show_ai'          => (bool) get_option( 'neuroon_widget_show_ai', true ),
			'show_comparison'  => (bool) get_option( 'neuroon_widget_show_comparison', true ),
			'show_prices'      => (bool) get_option( 'neuroon_widget_show_prices', true ),
			'show_brands'      => (bool) get_option( 'neuroon_widget_show_brands', true ),
			'show_cart'        => (bool) get_option( 'neuroon_widget_show_cart', true ),
			'show_shipping'    => (bool) get_option( 'neuroon_widget_show_shipping', true ),
			'click_tracking'   => (bool) get_option( 'neuroon_widget_click_tracking', true ),
			'agent_search'     => (bool) get_option( 'neuroon_widget_agent_search', true ),
			'fast_search'      => (bool) get_option( 'neuroon_widget_fast_search', false ),
			'show_mentions'    => (bool) get_option( 'neuroon_widget_show_mentions', true ),
			'launcher_style'   => get_option( 'neuroon_widget_launcher_style', 'inline' ),
			'fab_position'     => get_option( 'neuroon_widget_fab_position', 'bottom-right' ),
			'show_fab_hint'    => (bool) get_option( 'neuroon_widget_show_fab_hint', true ),
			'fab_hint'         => (string) get_option( 'neuroon_widget_fab_hint', '' ),
			'styles'           => $styles,
		);
	}

	/**
	 * Normalize options from nested widget-page.php structure to flat structure.
	 *
	 * Accepts both nested and flat structures for backward compatibility.
	 *
	 * @param array $options Input options (may be nested or flat).
	 * @return array Flattened options ready for validation.
	 */
	private static function normalize_options( $options ) {
		$normalized = array();

		// Copy top-level scalar values
		$scalar_keys = array( 'theme', 'locale', 'layout', 'display_mode', 'placeholder', 'primary_color', 'results_per_page', 'launcher_style', 'fab_position', 'fab_hint' );
		foreach ( $scalar_keys as $key ) {
			if ( isset( $options[ $key ] ) ) {
				$normalized[ $key ] = $options[ $key ];
			}
		}

		// Handle nested features structure from widget-page.php
		if ( isset( $options['features'] ) && is_array( $options['features'] ) ) {
			$feature_map = array(
				'suggestions' => 'show_suggestions',
				'filters'     => 'show_filters',
				'voiceSearch' => 'show_voice',
				'imageSearch' => 'show_image',
				'aiAssistant' => 'show_ai',
				'comparison'  => 'show_comparison',
				'cart'        => 'show_cart',
				'shipping'    => 'show_shipping',
				'prices'      => 'show_prices',
				'brands'      => 'show_brands',
				'clickTrack'  => 'click_tracking',
				'agentSearch' => 'agent_search',
				'fastSearch'  => 'fast_search',
				'mentions'    => 'show_mentions',
			);
			foreach ( $feature_map as $nested_key => $flat_key ) {
				if ( isset( $options['features'][ $nested_key ] ) ) {
					$normalized[ $flat_key ] = $options['features'][ $nested_key ];
				}
			}
		}

		// Also accept flat show_* keys directly (backward compatibility)
		$show_keys = array( 'show_suggestions', 'show_filters', 'show_voice', 'show_image', 'show_ai', 'show_comparison', 'show_cart', 'show_shipping', 'show_prices', 'show_brands', 'click_tracking', 'agent_search', 'fast_search', 'show_mentions', 'show_fab_hint' );
		foreach ( $show_keys as $key ) {
			if ( isset( $options[ $key ] ) && ! isset( $normalized[ $key ] ) ) {
				$normalized[ $key ] = $options[ $key ];
			}
		}

		// Handle nested styles structure
		if ( isset( $options['styles'] ) && is_array( $options['styles'] ) ) {
			$normalized['styles'] = $options['styles'];
			// Extract primary color if present in styles
			if ( isset( $options['styles']['primary'] ) ) {
				$normalized['primary_color'] = $options['styles']['primary'];
			}
		}

		return $normalized;
	}

	private static function validate( $config ) {
		if ( ! isset( $config['theme'] ) || ! in_array( $config['theme'], self::VALID_THEMES, true ) ) {
			$config['theme'] = 'auto';
		}

		if ( ! isset( $config['locale'] ) || ! in_array( $config['locale'], self::VALID_LOCALES, true ) ) {
			$config['locale'] = 'auto';
		}

		if ( ! isset( $config['layout'] ) || ! in_array( $config['layout'], self::VALID_LAYOUTS, true ) ) {
			$config['layout'] = 'grid';
		}

		if ( ! isset( $config['display_mode'] ) || ! in_array( $config['display_mode'], self::VALID_DISPLAY_MODES, true ) ) {
			$config['display_mode'] = 'fullscreen';
		}

		$config['results_per_page'] = isset( $config['results_per_page'] ) ? max( 1, min( 50, (int) $config['results_per_page'] ) ) : 20;

		$config['primary_color'] = isset( $config['primary_color'] ) ? sanitize_text_field( $config['primary_color'] ) : '';
		if ( mb_strlen( $config['primary_color'] ) > 20 || ! preg_match( '/^#[a-fA-F0-9]{3,8}$/', $config['primary_color'] ) ) {
			$config['primary_color'] = '#0e7490';
		}

		$config['show_suggestions'] = self::to_bool( $config['show_suggestions'] ?? true );
		$config['show_filters']     = self::to_bool( $config['show_filters'] ?? true );
		$config['show_voice']       = self::to_bool( $config['show_voice'] ?? true );
		$config['show_image']       = self::to_bool( $config['show_image'] ?? true );
		$config['show_ai']          = self::to_bool( $config['show_ai'] ?? true );
		$config['show_comparison']  = self::to_bool( $config['show_comparison'] ?? true );
		$config['show_prices']      = self::to_bool( $config['show_prices'] ?? true );
		$config['show_brands']      = self::to_bool( $config['show_brands'] ?? true );
		$config['show_cart']        = self::to_bool( $config['show_cart'] ?? true );
		$config['show_shipping']    = self::to_bool( $config['show_shipping'] ?? true );
		$config['click_tracking']   = self::to_bool( $config['click_tracking'] ?? true );
		$config['agent_search']     = self::to_bool( $config['agent_search'] ?? true );
		$config['fast_search']      = self::to_bool( $config['fast_search'] ?? false );
		$config['show_mentions']    = self::to_bool( $config['show_mentions'] ?? true );

		if ( ! $config['agent_search'] && ! $config['fast_search'] ) {
			$config['agent_search'] = true;
		}

		if ( ! isset( $config['launcher_style'] ) || ! in_array( $config['launcher_style'], self::VALID_LAUNCHER_STYLES, true ) ) {
			$config['launcher_style'] = 'inline';
		}

		if ( ! isset( $config['fab_position'] ) || ! in_array( $config['fab_position'], self::VALID_FAB_POSITIONS, true ) ) {
			$config['fab_position'] = 'bottom-right';
		}

		$config = self::validate_fab_hint( $config );

		$config['placeholder'] =isset( $config['placeholder'] ) ? sanitize_text_field( $config['placeholder'] ) : '';
		if ( mb_strlen( $config['placeholder'] ) > 200 ) {
			$config['placeholder'] = mb_substr( $config['placeholder'], 0, 200 );
		}

		// Validate styles array
		if ( isset( $config['styles'] ) && is_array( $config['styles'] ) ) {
			$config['styles'] = self::validate_styles( $config['styles'] );
		} else {
			$config['styles'] = array();
		}

		return $config;
	}

	private static function validate_fab_hint( $config ) {
		$config['show_fab_hint'] = self::to_bool( $config['show_fab_hint'] ?? true );

		$config['fab_hint'] = isset( $config['fab_hint'] ) ? sanitize_text_field( $config['fab_hint'] ) : '';
		if ( mb_strlen( $config['fab_hint'] ) > self::FAB_HINT_MAX_LENGTH ) {
			$config['fab_hint'] = mb_substr( $config['fab_hint'], 0, self::FAB_HINT_MAX_LENGTH );
		}

		return $config;
	}

	/**
	 * Validate styles array - ensure all values are valid (colors or dimensions).
	 * Supports both legacy flat format and new themed format { light: {...}, dark: {...} }
	 *
	 * @param array $styles Raw styles array.
	 * @return array Validated styles.
	 */
	private static function validate_styles( $styles ) {
		$validated = array();

		// Get valid keys from both colors and dimensions
		$color_keys     = class_exists( 'Neuroon_Widget_Colors' ) ? Neuroon_Widget_Colors::get_color_keys() : array();
		$dimension_keys = class_exists( 'Neuroon_Widget_Layout' ) ? Neuroon_Widget_Layout::get_dimension_keys() : array();

		$is_themed = class_exists( 'Neuroon_Widget_Colors' ) && Neuroon_Widget_Colors::is_themed_styles( $styles );

		foreach ( $styles as $key => $value ) {
			// Handle themed structure - validate nested light/dark arrays
			if ( 'light' === $key || 'dark' === $key ) {
				if ( is_array( $value ) ) {
					$validated[ $key ] = self::validate_flat_styles( $value, $color_keys, $dimension_keys );
				}
				continue;
			}

			// Validate flat styles (dimensions at root level, or legacy flat colors)
			$validated_value = self::validate_single_style( $key, $value, $color_keys, $dimension_keys );
			if ( null !== $validated_value ) {
				$validated[ $key ] = $validated_value;
			}
		}

		return $validated;
	}

	/**
	 * Validate a flat styles array (used for light/dark nested arrays).
	 *
	 * @param array $styles       Flat styles array.
	 * @param array $color_keys   Valid color keys.
	 * @param array $dimension_keys Valid dimension keys.
	 * @return array Validated styles.
	 */
	private static function validate_flat_styles( $styles, $color_keys, $dimension_keys ) {
		$validated = array();

		foreach ( $styles as $key => $value ) {
			$validated_value = self::validate_single_style( $key, $value, $color_keys, $dimension_keys );
			if ( null !== $validated_value ) {
				$validated[ $key ] = $validated_value;
			}
		}

		return $validated;
	}

	/**
	 * Validate a single style value (color or dimension).
	 *
	 * @param string $key           Style key.
	 * @param mixed  $value         Style value.
	 * @param array  $color_keys    Valid color keys.
	 * @param array  $dimension_keys Valid dimension keys.
	 * @return string|null Validated value or null if invalid.
	 */
	private static function validate_single_style( $key, $value, $color_keys, $dimension_keys ) {
		// Sanitize key preserving camelCase (WordPress sanitize_key() lowercases everything)
		$key = preg_replace( '/[^a-zA-Z0-9_]/', '', $key );

		// Skip empty values
		if ( empty( $value ) || ! is_string( $value ) ) {
			return null;
		}

		// Validate based on key type
		if ( in_array( $key, $color_keys, true ) ) {
			// Validate as hex color
			if ( preg_match( '/^#[a-fA-F0-9]{6}$/', $value ) ) {
				return strtoupper( $value );
			}
		} elseif ( in_array( $key, $dimension_keys, true ) ) {
			// Validate as CSS dimension
			$clean = Neuroon_Widget_Layout::sanitize_dimension( $value );
			if ( false !== $clean ) {
				return $clean;
			}
		}

		return null;
	}

	private static function to_bool( $value ) {
		if ( is_bool( $value ) ) {
			return $value;
		}
		if ( is_string( $value ) ) {
			return in_array( strtolower( $value ), array( 'true', '1', 'yes', 'on' ), true );
		}
		return (bool) $value;
	}

	private static function default_primary_for_mode( $mode, $config, $brand_chosen ) {
		$mode_default = Neuroon_Widget_Colors::get_defaults( $mode );

		return ( $brand_chosen || ! isset( $mode_default['primary'] ) ) ? $config['primary_color'] : $mode_default['primary'];
	}

	/**
	 * Convert config to JavaScript-ready format
	 *
	 * @param array  $config The widget configuration
	 * @param string $token  The authentication token
	 * @return array JavaScript config object
	 */
	public static function to_js_config( $config, $token ) {
		// Build styles object - supports themed format { light: {...}, dark: {...} }
		$styles = isset( $config['styles'] ) && is_array( $config['styles'] ) ? $config['styles'] : array();

		$is_themed = class_exists( 'Neuroon_Widget_Colors' ) && Neuroon_Widget_Colors::is_themed_styles( $styles );
		if ( $is_themed ) {
			$defecto_marca = self::get_defaults();
			$marca_elegida = isset( $defecto_marca['primary_color'] )
				&& 0 !== strcasecmp( $config['primary_color'], $defecto_marca['primary_color'] );
			foreach ( array( 'light', 'dark' ) as $modo ) {
				if ( ! isset( $styles[ $modo ] ) ) {
					continue;
				}
				if ( ! isset( $styles[ $modo ]['primary'] ) ) {
					$styles[ $modo ]['primary'] = self::default_primary_for_mode( $modo, $config, $marca_elegida );
					continue;
				}
				if ( ! $marca_elegida ) {
					continue;
				}
				$defecto_modo = Neuroon_Widget_Colors::get_defaults( $modo );
				if ( isset( $defecto_modo['primary'] )
					&& 0 === strcasecmp( $styles[ $modo ]['primary'], $defecto_modo['primary'] ) ) {
					$styles[ $modo ]['primary'] = $config['primary_color'];
				}
			}
		} else {
			// Legacy flat format - add at root level
			$styles['primary'] = $config['primary_color'];
		}

		// Dimensions are theme-independent but stored at the root level of styles.
		// The widget's injectCustomStyles() ignores root-level keys in themed mode
		// (it only reads overrides[theme]), so copy dimensions into each theme object.
		if ( $is_themed && class_exists( 'Neuroon_Widget_Layout' ) ) {
			$dimension_keys = Neuroon_Widget_Layout::get_dimension_keys();
			foreach ( $dimension_keys as $dim_key ) {
				if ( isset( $styles[ $dim_key ] ) ) {
					if ( isset( $styles['light'] ) ) {
						$styles['light'][ $dim_key ] = $styles[ $dim_key ];
					}
					if ( isset( $styles['dark'] ) ) {
						$styles['dark'][ $dim_key ] = $styles[ $dim_key ];
					}
				}
			}
		}

		$js_config = array(
			'token'            => $token,
			'tokenExpiry'      => Neuroon_Widget_Token::get_expiry(),
			'refreshEndpoint'  => admin_url( 'admin-ajax.php?action=neuroon_refresh_token' ),
			'apiUrl'           => preg_replace('#/api$#', '', neuroon_get_api_url()),
			'theme'       => $config['theme'],
			'locale'      => self::resolve_locale( $config['locale'] ),
			'styles'      => $styles,
			'features'    => array(
				'suggestions' => $config['show_suggestions'],
				'filters'     => $config['show_filters'],
				'voiceSearch' => $config['show_voice'],
				'imageSearch' => $config['show_image'],
				'aiAssistant' => $config['show_ai'],
				'comparison'  => $config['show_comparison'],
				'agentSearch' => $config['agent_search'],
				'fastSearch'  => $config['fast_search'],
				'mentions'    => $config['show_mentions'],
			),
			'ui'          => array(
				'placeholder'    => $config['placeholder'],
				'resultsPerPage' => $config['results_per_page'],
				'displayMode'    => $config['display_mode'],
				'showPrices'     => $config['show_prices'],
				'showBrands'     => $config['show_brands'],
				'layout'         => self::map_layout( $config['layout'] ),
				'clickTracking'  => $config['click_tracking'] && self::is_visitor_tracking_allowed(),
				'launcherStyle'  => $config['launcher_style'],
				'fabPosition'    => $config['fab_position'],
			),
			'tracking'    => array(
				'clicks'      => $config['click_tracking'] && self::is_visitor_tracking_allowed(),
				'conversions' => self::is_visitor_tracking_allowed(),
			),
		);

		$js_config['ui'] = array_merge( $js_config['ui'], self::fab_hint_ui( $config ) );

		$js_config['cart'] = self::build_cart_config();

		return apply_filters( 'neuroon_widget_js_config', $js_config, $config );
	}

	private static function fab_hint_ui( $config ) {
		if ( ! $config['show_fab_hint'] ) {
			return array( 'showFabHint' => false );
		}

		if ( '' !== $config['fab_hint'] ) {
			return array( 'fabHint' => $config['fab_hint'] );
		}

		return array();
	}

	/**
	 * Build cart configuration for widget
	 *
	 * Returns cart config that the JS bridge in widget-manager transforms into live callbacks.
	 * When WooCommerce is not active, returns { enabled: false } and no cart UI is rendered.
	 *
	 * @return array Cart configuration.
	 */
	private static function build_cart_config() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return array( 'enabled' => false );
		}

		if ( ! (bool) get_option( 'neuroon_widget_show_cart', true ) ) {
			return array( 'enabled' => false );
		}

		$initial_count = isset( $_COOKIE['neuroon_cart_count'] )
			? absint( wp_unslash( $_COOKIE['neuroon_cart_count'] ) )
			: 0;

		if ( $initial_count > 0 && empty( $_COOKIE['woocommerce_items_in_cart'] ) ) {
			$initial_count = 0;
		}

		return array(
			'enabled'            => true,
			'initialCount'       => $initial_count,
			'ajaxUrl'            => admin_url( 'admin-ajax.php' ),
			'checkoutUrl'        => wc_get_checkout_url(),
			'externalUpdateEvent' => 'neuroon:cart-update',
			'cookiePath'          => defined( 'COOKIEPATH' ) ? COOKIEPATH : '/',
		);
	}

	/**
	 * Encode config as JSON with security flags
	 *
	 * Uses JSON_HEX_* flags to prevent XSS when embedding in HTML attributes
	 *
	 * @param array $config The config to encode
	 * @return string JSON string safe for HTML embedding
	 */
	public static function to_safe_json( $config ) {
		return wp_json_encode(
			$config,
			JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
		);
	}

	private static function map_layout( $layout ) {
		$map = array(
			'full'    => 'grid',
			'compact' => 'list',
			'minimal' => 'grid',
			'icon'    => 'grid',
		);
		return isset( $map[ $layout ] ) ? $map[ $layout ] : $layout;
	}

	private static function save_fab_hint_options( $sanitized ) {
		update_option( 'neuroon_widget_show_fab_hint', $sanitized['show_fab_hint'] ? '1' : '0' );
		update_option( 'neuroon_widget_fab_hint', $sanitized['fab_hint'] );
	}

	/**
	 * Save widget options.
	 *
	 * Accepts both nested structure (from widget-page.php) and flat structure.
	 *
	 * @param array $options Options to save.
	 * @return bool True on success.
	 */
	public static function save_options( $options ) {
		$normalized = self::normalize_options( $options );

		// Merge with defaults and validate
		$sanitized = self::validate( array_merge( self::get_defaults(), $normalized ) );

		// Save individual options
		update_option( 'neuroon_widget_theme', $sanitized['theme'] );
		update_option( 'neuroon_widget_locale', $sanitized['locale'] );
		update_option( 'neuroon_widget_layout', $sanitized['layout'] );
		update_option( 'neuroon_widget_display_mode', $sanitized['display_mode'] );
		update_option( 'neuroon_widget_placeholder', $sanitized['placeholder'] );
		update_option( 'neuroon_widget_primary_color', $sanitized['primary_color'] );
		update_option( 'neuroon_widget_results_per_page', $sanitized['results_per_page'] );
		// Store booleans as '1'/'0' strings — WordPress update_option(key, false)
		// silently no-ops when the option doesn't exist yet (false === false).
		update_option( 'neuroon_widget_show_suggestions', $sanitized['show_suggestions'] ? '1' : '0' );
		update_option( 'neuroon_widget_show_filters', $sanitized['show_filters'] ? '1' : '0' );
		update_option( 'neuroon_widget_show_voice', $sanitized['show_voice'] ? '1' : '0' );
		update_option( 'neuroon_widget_show_image', $sanitized['show_image'] ? '1' : '0' );
		update_option( 'neuroon_widget_show_ai', $sanitized['show_ai'] ? '1' : '0' );
		update_option( 'neuroon_widget_show_comparison', $sanitized['show_comparison'] ? '1' : '0' );
		update_option( 'neuroon_widget_show_prices', $sanitized['show_prices'] ? '1' : '0' );
		update_option( 'neuroon_widget_show_brands', $sanitized['show_brands'] ? '1' : '0' );
		update_option( 'neuroon_widget_show_cart', $sanitized['show_cart'] ? '1' : '0' );
		update_option( 'neuroon_widget_show_shipping', $sanitized['show_shipping'] ? '1' : '0' );
		update_option( 'neuroon_widget_click_tracking', $sanitized['click_tracking'] ? '1' : '0' );
		update_option( 'neuroon_widget_agent_search', $sanitized['agent_search'] ? '1' : '0' );
		update_option( 'neuroon_widget_fast_search', $sanitized['fast_search'] ? '1' : '0' );
		update_option( 'neuroon_widget_show_mentions', $sanitized['show_mentions'] ? '1' : '0' );
		update_option( 'neuroon_widget_launcher_style', $sanitized['launcher_style'] );
		update_option( 'neuroon_widget_fab_position', $sanitized['fab_position'] );
		self::save_fab_hint_options( $sanitized );

		// Separate colors (with light/dark structure) from dimensions (at root level)
		$all_styles    = isset( $sanitized['styles'] ) ? $sanitized['styles'] : array();
		$color_styles  = array();
		$dim_styles    = array();

		$dimension_keys = class_exists( 'Neuroon_Widget_Layout' ) ? Neuroon_Widget_Layout::get_dimension_keys() : array();

		foreach ( $all_styles as $key => $value ) {
			// Light/dark are color theme containers
			if ( 'light' === $key || 'dark' === $key ) {
				$color_styles[ $key ] = is_array( $value ) ? $value : array();
			} elseif ( in_array( $key, $dimension_keys, true ) ) {
				// Dimensions stay at root level (theme-independent)
				$dim_styles[ $key ] = $value;
			} else {
				// Legacy flat color key - should be migrated but handle just in case
				// This shouldn't happen with new UI, but for safety during migration
				if ( ! isset( $color_styles['light'] ) ) {
					$color_styles['light'] = array();
				}
				if ( ! isset( $color_styles['dark'] ) ) {
					$color_styles['dark'] = array();
				}
				$color_styles['light'][ $key ] = $value;
				$color_styles['dark'][ $key ]  = $value;
			}
		}

		// Save colors (themed structure) and dimensions as separate JSON options
		update_option( 'neuroon_widget_styles', wp_json_encode( $color_styles ) );
		update_option( 'neuroon_widget_dimensions', wp_json_encode( $dim_styles ) );

		return true;
	}
}
