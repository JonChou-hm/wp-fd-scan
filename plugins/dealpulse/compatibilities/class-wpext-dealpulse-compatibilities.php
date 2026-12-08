<?php
/**
 * Compatibility registry and loader.
 *
 * Maps a slug to a class extending WPEXT_Dealpulse_Compatibility. Only
 * classes in the explicit map below (plus classes added through the
 * `wpext_dealpulse_compatibilities` filter) are loaded. A compatibility is
 * instantiated, then booted (init()) only when is_active() returns true.
 *
 * See docs/COMPATIBILITY.md.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/abstract-class-wpext-dealpulse-compatibility.php';

/**
 * Compatibility registry.
 */
final class WPEXT_Dealpulse_Compatibilities {

	/**
	 * Active (booted) compatibilities, keyed by slug.
	 *
	 * @var array<string, WPEXT_Dealpulse_Compatibility>
	 */
	private static $active = array();

	/**
	 * Instances waiting for their load action, keyed by slug.
	 *
	 * @var array<string, WPEXT_Dealpulse_Compatibility>
	 */
	private static $pending = array();

	/**
	 * Whether the registry has been built.
	 *
	 * @var bool
	 */
	private static $built = false;

	/**
	 * Hook the registry. Called once when this file loads.
	 *
	 * Priority 999 so every third-party plugin has finished loading
	 * (Lite's own engine boots later, on `init` priority 20).
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'plugins_loaded', array( __CLASS__, 'boot_plugins' ), 999 );
		add_action( 'after_setup_theme', array( __CLASS__, 'boot_themes' ), 999 );
	}

	/**
	 * Built-in compatibilities: slug => class. Each class lives in
	 * `compatibilities/class-wpext-dealpulse-compatibility-<slug>.php`.
	 *
	 * @return array<string, string>
	 */
	public static function get_default_map() {
		return array(
			// Currency switchers.
			'aelia-cs'                 => 'WPEXT_Dealpulse_Compatibility_Aelia_CS',
			'woocs'                    => 'WPEXT_Dealpulse_Compatibility_WOOCS',
			'woo-multi-currency'       => 'WPEXT_Dealpulse_Compatibility_Woo_Multi_Currency',
			'alg-wc-currency-switcher' => 'WPEXT_Dealpulse_Compatibility_Alg_WC_Currency_Switcher',
			'wcml'                     => 'WPEXT_Dealpulse_Compatibility_WCML',
			'wcpbc'                    => 'WPEXT_Dealpulse_Compatibility_WCPBC',
			'multi-currency-tivnet'    => 'WPEXT_Dealpulse_Compatibility_Multi_Currency_Tivnet',
			// Cart / product types.
			'yith-product-bundles'     => 'WPEXT_Dealpulse_Compatibility_YITH_Product_Bundles',
			// Multilingual.
			'polylang'                 => 'WPEXT_Dealpulse_Compatibility_Polylang',
			// Themes.
			'flatsome'                 => 'WPEXT_Dealpulse_Compatibility_Flatsome',
			// Caching.
			'wc-cache-handler'         => 'WPEXT_Dealpulse_Compatibility_WC_Cache_Handler',
			'wp-rocket'                => 'WPEXT_Dealpulse_Compatibility_WP_Rocket',
			'litespeed-cache'          => 'WPEXT_Dealpulse_Compatibility_LiteSpeed_Cache',
			'w3-total-cache'           => 'WPEXT_Dealpulse_Compatibility_W3_Total_Cache',
		);
	}

	/**
	 * Boot compatibilities that load on `plugins_loaded`.
	 *
	 * @return void
	 */
	public static function boot_plugins() {
		self::build();
		self::boot_stage( 'plugins_loaded' );
	}

	/**
	 * Boot compatibilities that load on `after_setup_theme`.
	 *
	 * @return void
	 */
	public static function boot_themes() {
		self::build();
		self::boot_stage( 'after_setup_theme' );

		/**
		 * Fires after all compatibilities were checked and booted.
		 *
		 * @param array<string, WPEXT_Dealpulse_Compatibility> $active Active compatibilities by slug.
		 */
		do_action( 'wpext_dealpulse_compatibilities_loaded', self::$active );
	}

	/**
	 * Get an active compatibility instance.
	 *
	 * @param string $slug Slug, e.g. 'aelia-cs'.
	 * @return WPEXT_Dealpulse_Compatibility|null Null when unknown or the third party is not active.
	 */
	public static function get( $slug ) {
		$slug = sanitize_key( (string) $slug );

		return isset( self::$active[ $slug ] ) ? self::$active[ $slug ] : null;
	}

	/**
	 * Whether a compatibility is active.
	 *
	 * @param string $slug Slug.
	 * @return bool
	 */
	public static function is_active( $slug ) {
		return null !== self::get( $slug );
	}

	/**
	 * All active compatibilities.
	 *
	 * @return array<string, WPEXT_Dealpulse_Compatibility>
	 */
	public static function get_all() {
		return self::$active;
	}

	/**
	 * Admin-only debug switch: `?wpext_dealpulse_disable=yes` skips all compatibilities.
	 *
	 * @return bool
	 */
	private static function is_disabled_by_request() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only debug switch, restricted to administrators.
		$disable = isset( $_GET['wpext_dealpulse_disable'] ) ? sanitize_key( wp_unslash( $_GET['wpext_dealpulse_disable'] ) ) : '';

		return 'yes' === $disable && is_user_logged_in() && current_user_can( 'manage_options' );
	}

	/**
	 * Build the registry: resolve classes and instantiate them (no hooks yet).
	 *
	 * @return void
	 */
	private static function build() {
		if ( self::$built ) {
			return;
		}
		self::$built = true;

		if ( self::is_disabled_by_request() ) {
			return;
		}

		$defaults = self::get_default_map();

		/**
		 * Filter the compatibility map (slug => class name).
		 *
		 * Pro and third parties add their own classes here. The class must
		 * extend WPEXT_Dealpulse_Compatibility and be loaded (or autoloadable)
		 * by the code that adds it. Only the built-in slugs are loaded from
		 * Lite's compatibilities/ folder.
		 *
		 * @param array<string, string> $map Slug => class name.
		 */
		$map = apply_filters( 'wpext_dealpulse_compatibilities', $defaults );
		if ( ! is_array( $map ) ) {
			return;
		}

		foreach ( $map as $slug => $class ) {
			$slug  = sanitize_key( (string) $slug );
			$class = is_string( $class ) ? $class : '';
			if ( '' === $slug || '' === $class ) {
				continue;
			}

			if ( ! class_exists( $class, false ) && isset( $defaults[ $slug ] ) && $defaults[ $slug ] === $class ) {
				$file = __DIR__ . '/class-wpext-dealpulse-compatibility-' . $slug . '.php';
				if ( is_readable( $file ) ) {
					require_once $file;
				}
			}

			if ( ! class_exists( $class ) || ! is_subclass_of( $class, 'WPEXT_Dealpulse_Compatibility' ) ) {
				continue;
			}

			$instance = new $class();
			$instance->set_slug( $slug );
			self::$pending[ $slug ] = $instance;
		}
	}

	/**
	 * Check and boot pending compatibilities for a load action.
	 *
	 * @param string $stage plugins_loaded|after_setup_theme.
	 * @return void
	 */
	private static function boot_stage( $stage ) {
		foreach ( self::$pending as $slug => $instance ) {
			$load_action = $instance->get_load_action();
			if ( 'after_setup_theme' !== $load_action ) {
				$load_action = 'plugins_loaded';
			}
			if ( $load_action !== $stage ) {
				continue;
			}

			unset( self::$pending[ $slug ] );

			if ( ! $instance->is_active() ) {
				continue;
			}

			$instance->init();
			self::$active[ $slug ] = $instance;
		}
	}
}

WPEXT_Dealpulse_Compatibilities::init();
