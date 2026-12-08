<?php
/**
 * Single read/write point for PersoNailit's global settings and
 * per-element defaults.
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Foundation with no UI of its own — the admin menu's "Global
 * Settings" and "Element Settings" tabs (later steps) are what will
 * render forms and call this class's write methods.
 *
 * Options managed by this class:
 * - personailit_global_settings   (simple key => value array)
 * - personailit_element_defaults  (array keyed by element type:
 *   'text', 'image', 'color')
 */
class PersoNailit_Settings {

	const GLOBAL_OPTION           = 'personailit_global_settings';
	const ELEMENT_DEFAULTS_OPTION = 'personailit_element_defaults';

	// ------------------------------------------------------------------
	// Per-element defaults (personailit_element_defaults)
	// ------------------------------------------------------------------

	/**
	 * Single read point for an element default. Cascade:
	 *
	 * 1) value saved in personailit_element_defaults[$type][$key], if
	 *    that key exists there (even if the value is '' or 0 — an
	 *    explicit save counts, it's not treated as "doesn't exist");
	 * 2) the element's own get_default_settings()[$key], if the type
	 *    exists and implements PersoNailit_Element_Defaults_Interface;
	 * 3) null.
	 *
	 * @param string                     $type     Element type (e.g. 'text', 'image', 'color').
	 * @param string                     $key      Config key within that type.
	 * @param PersoNailit_Elements|null  $registry Element registry to use (injectable for tests; defaults to the real PersoNailit_Elements).
	 * @return mixed|null
	 */
	public static function get_element_default( $type, $key, $registry = null ) {

		$stored = self::get_stored_element_defaults( $type );

		if ( array_key_exists( $key, $stored ) ) {
			return $stored[ $key ];
		}

		$fallback = self::get_element_fallback_defaults( $type, $registry );

		return array_key_exists( $key, $fallback ) ? $fallback[ $key ] : null;
	}

	/**
	 * Returns all of an element type's already-resolved defaults:
	 * the element's get_default_settings() as a base, with whatever is
	 * saved in personailit_element_defaults layered on top. Meant to
	 * pre-populate the "Element Settings" form (Step 6).
	 *
	 * @param string                     $type     Element type.
	 * @param PersoNailit_Elements|null  $registry Element registry to use (injectable for tests).
	 * @return array
	 */
	public static function get_element_defaults( $type, $registry = null ) {
		return array_merge(
			self::get_element_fallback_defaults( $type, $registry ),
			self::get_stored_element_defaults( $type )
		);
	}

	/**
	 * Validates and saves an element type's defaults.
	 *
	 * Delegates all validation to the element's own
	 * sanitize_default_settings() — this class never decides, on its
	 * own, what a valid value is, so it can never save a default that's
	 * more "permissive" than what the element would accept per product.
	 *
	 * @param string                     $type         Element type.
	 * @param array                      $raw_settings Raw data (already wp_unslash-ed).
	 * @param PersoNailit_Elements|null  $registry     Element registry to use (injectable for tests).
	 * @return bool True if saved, false if the type doesn't exist or doesn't support defaults.
	 */
	public static function save_element_defaults( $type, $raw_settings, $registry = null ) {

		$instance = self::get_element_instance( $type, $registry );

		if ( ! $instance instanceof PersoNailit_Element_Defaults_Interface ) {
			return false;
		}

		$all = get_option( self::ELEMENT_DEFAULTS_OPTION, array() );

		if ( ! is_array( $all ) ) {
			$all = array();
		}

		$all[ $type ] = $instance->sanitize_default_settings( (array) $raw_settings );

		update_option( self::ELEMENT_DEFAULTS_OPTION, $all );

		return true;
	}

	/**
	 * Variant of get_element_default() meant to be called from INSIDE
	 * the element's own methods (sanitize(), render_frontend()), where
	 * the instance already has its own get_default_settings() at hand
	 * and doesn't need the type → registry → instance round-trip that
	 * get_element_default()/get_element_defaults() do for external
	 * callers (e.g. the admin screen, which doesn't have an instance to
	 * start with).
	 *
	 * Same cascade as get_element_default(): value saved in
	 * personailit_element_defaults[$type][$key] if it exists, otherwise
	 * the $fallback_value passed by the element itself (typically
	 * $this->get_default_settings()[$key]).
	 *
	 * @param string $type          Element type (e.g. 'text', 'image', 'color').
	 * @param string $key           Config key within that type.
	 * @param mixed  $fallback_value Value to return if nothing is saved.
	 * @return mixed
	 */
	public static function resolve_element_default( $type, $key, $fallback_value ) {

		$stored = self::get_stored_element_defaults( $type );

		return array_key_exists( $key, $stored ) ? $stored[ $key ] : $fallback_value;
	}

	/**
	 * Already-saved value (no fallback) for an element type.
	 *
	 * @param string $type Element type.
	 * @return array Empty array if nothing is saved for this type.
	 */
	private static function get_stored_element_defaults( $type ) {

		$all = get_option( self::ELEMENT_DEFAULTS_OPTION, array() );

		if ( ! is_array( $all ) || empty( $all[ $type ] ) || ! is_array( $all[ $type ] ) ) {
			return array();
		}

		return $all[ $type ];
	}

	/**
	 * The element's own get_default_settings().
	 *
	 * @param string                     $type     Element type.
	 * @param PersoNailit_Elements|null  $registry Element registry to use (injectable for tests).
	 * @return array Empty array if the type doesn't exist or doesn't implement the interface.
	 */
	private static function get_element_fallback_defaults( $type, $registry = null ) {

		$instance = self::get_element_instance( $type, $registry );

		if ( ! $instance instanceof PersoNailit_Element_Defaults_Interface ) {
			return array();
		}

		return $instance->get_default_settings();
	}

	/**
	 * Resolves an element type into an instance, via the element
	 * registry (PersoNailit_Elements by default, or a registry injected
	 * in tests — any object with a get_element_class( $type ) method
	 * works).
	 *
	 * @param string                     $type     Element type.
	 * @param PersoNailit_Elements|null  $registry Element registry to use.
	 * @return object|null Element instance, or null if the type doesn't exist.
	 */
	private static function get_element_instance( $type, $registry = null ) {

		if ( null === $registry ) {
			$registry = new PersoNailit_Elements();
		}

		$class = $registry->get_element_class( $type );

		if ( ! $class || ! class_exists( $class ) ) {
			return null;
		}

		return new $class();
	}

	// ------------------------------------------------------------------
	// Global settings (personailit_global_settings)
	// ------------------------------------------------------------------

	/**
	 * Reads a global setting.
	 *
	 * Unlike the per-element defaults, there's no code-level
	 * get_default_settings() here to fall back to as a last resort —
	 * it returns the explicit $default passed by the caller when the
	 * key hasn't been saved yet.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Value to return if the key doesn't exist.
	 * @return mixed
	 */
	public static function get_global_setting( $key, $default = null ) {

		$settings = get_option( self::GLOBAL_OPTION, array() );

		if ( ! is_array( $settings ) || ! array_key_exists( $key, $settings ) ) {
			return $default;
		}

		return $settings[ $key ];
	}

	/**
	 * Returns all saved global settings.
	 *
	 * @return array
	 */
	public static function get_global_settings() {

		$settings = get_option( self::GLOBAL_OPTION, array() );

		return is_array( $settings ) ? $settings : array();
	}

	/**
	 * Saves the global settings.
	 *
	 * Unlike save_element_defaults(), there isn't yet a centralized
	 * validation here equivalent to sanitize_default_settings() —
	 * the global settings don't have an "owning" element to validate
	 * each field. The caller (the "Global Settings" tab, in Step 5) is
	 * responsible for sanitizing before saving; this class only
	 * persists.
	 *
	 * @param array $settings Already-sanitized global settings.
	 * @return void
	 */
	public static function save_global_settings( $settings ) {
		update_option( self::GLOBAL_OPTION, (array) $settings );
	}
}
