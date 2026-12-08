<?php
/**
 * Reads and writes global settings through the Schema (docs/redevelopment/PLAN.md §6.2–6.3, §7).
 *
 * - `legacy_view()` is exactly what 1.1.7's frontend computed (stored option merged with
 *   Helper::$defaults). Code that still renders the 1.x way uses it, so output stays identical.
 * - `get()` / `all()` return typed, normalised values by canonical key for 2.0 code.
 * - `update()` validates through the Schema, writes legacy-backed fields in their 1.x format,
 *   writes 2.0 fields to their own option, keeps legacy shapes in sync (write-through), never
 *   drops keys it does not know, and fires the 1.x framework save hooks.
 *
 * @package smart-swatches
 * @since   2.0.0
 */

namespace ShapedPlugin\SmartSwatches\Settings;

use ShapedPlugin\SmartSwatches\Core\Edition;
use ShapedPlugin\SmartSwatches\Frontend\Helper;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings repository.
 */
final class Repository {

	/**
	 * Per-request cache, cleared whenever one of the options changes.
	 *
	 * @var array
	 */
	private static $memo = array();

	/**
	 * Constructor.
	 */
	public function __construct() {
		// Checked on the hook itself (not a static flag) so a reset of all hooks re-registers them.
		if ( false === has_action( 'update_option_' . Schema::LEGACY_OPTION, array( __CLASS__, 'flush' ) ) ) {
			foreach ( array( Schema::LEGACY_OPTION, Schema::OPTION, Schema::META_OPTION ) as $option ) {
				add_action( "add_option_{$option}", array( __CLASS__, 'flush' ) );
				add_action( "update_option_{$option}", array( __CLASS__, 'flush' ) );
				add_action( "delete_option_{$option}", array( __CLASS__, 'flush' ) );
			}
		}
	}

	/**
	 * Forget cached values.
	 */
	public static function flush() {
		self::$memo = array();
	}

	/**
	 * Keep the 1.x settings framework, still loaded on every request, from saving its defaults into the
	 * empty 1.x option of a fresh install: they are 1.1.7's, and would then be read as saved values instead
	 * of the new defaults. Upgraded stores keep 1.x's behaviour. Hooked on
	 * `smart_swatches_framework_ssp_settings_args` while the 2.0 interface is on.
	 *
	 * @param array $args Framework arguments.
	 * @return array
	 */
	public static function legacy_framework_args( $args ) {
		if ( InstallProfile::FRESH === ( new self() )->profile() ) {
			$args['save_defaults'] = false;
		}
		return $args;
	}

	/**
	 * The stored 1.x option as-is.
	 *
	 * @return mixed
	 */
	public function legacy_raw() {
		return get_option( Schema::LEGACY_OPTION, array() );
	}

	/**
	 * Exactly what 1.1.7's Frontend used as `$this->settings`.
	 *
	 * @return array
	 */
	public function legacy_view() {
		if ( ! isset( self::$memo['legacy_view'] ) ) {
			$helper                    = new Helper();
			self::$memo['legacy_view'] = $helper->wp_parse_args_recursive( $this->legacy_raw(), $helper->defaults );
		}
		return self::$memo['legacy_view'];
	}

	/**
	 * The 1.x settings as this edition renders them: legacy_view() with every Pro setting (and Pro
	 * option) replaced by its free value, in the 1.x format. The storefront reads this, so a Pro value
	 * left in the database (a store that moved from Pro to the free plugin) never shows.
	 *
	 * @return array
	 */
	public function edition_view() {
		if ( Edition::is_pro() ) {
			return $this->legacy_view();
		}
		if ( ! isset( self::$memo['edition_view'] ) ) {
			$view = $this->legacy_view();
			foreach ( Schema::fields() as $key => $field ) {
				if ( isset( $field['legacy'] ) && ( ! empty( $field['pro'] ) || ! empty( $field['pro_options'] ) ) ) {
					$view = $this->write_legacy( $view, $field, $this->get( $key ) );
				}
			}
			self::$memo['edition_view'] = $view;
		}
		return self::$memo['edition_view'];
	}

	/**
	 * Fresh or upgraded.
	 *
	 * @return string
	 */
	public function profile() {
		if ( ! isset( self::$memo['profile'] ) ) {
			self::$memo['profile'] = InstallProfile::current();
		}
		return self::$memo['profile'];
	}

	/**
	 * Normalised value of one setting.
	 *
	 * @param string $key Canonical key.
	 * @return mixed
	 */
	public function get( $key ) {
		$field = Schema::field( $key );
		if ( null === $field ) {
			_doing_it_wrong( __METHOD__, esc_html( "Unknown Smart Swatches setting '{$key}'." ), '2.0.0' );
			return null;
		}
		$value = Types::normalize( $field, $this->resolve( $field ) );
		if ( Edition::is_pro() || ( empty( $field['pro'] ) && empty( $field['pro_options'] ) ) ) {
			return $value;
		}
		// Free edition: Pro settings and options render as their free value (the stored value stays).
		return Types::normalize( $field, Edition::value( $field, $value, $this->resolve( $field, true ) ) );
	}

	/**
	 * All settings by canonical key.
	 *
	 * @param bool $include_internal Also return internal fields the settings app does not read.
	 * @return array
	 */
	public function all( $include_internal = false ) {
		$out = array();
		foreach ( Schema::fields() as $key => $field ) {
			if ( $include_internal || Schema::readable( $field ) ) {
				$out[ $key ] = $this->get( $key );
			}
		}
		return $out;
	}

	/**
	 * Save settings by canonical key. Nothing is written if any value is invalid.
	 *
	 * @param array $values           Canonical key => new value.
	 * @param bool  $include_internal Allow every internal field (migrations, tests), not only `ui = write` ones.
	 * @return true|WP_Error
	 */
	public function update( array $values, $include_internal = false ) {
		$legacy = $this->legacy_raw();
		$legacy = is_array( $legacy ) ? $legacy : array();
		$v2     = $this->v2_raw();
		$errors = new WP_Error();
		$later  = array();

		foreach ( $values as $key => $value ) {
			$field = Schema::field( $key );
			if ( null === $field || ( ! $include_internal && ! Schema::writable( $field ) ) ) {
				$errors->add( 'ssw_unknown_setting', sprintf( 'Unknown setting "%s".', $key ), array( 'field' => $key ) );
				continue;
			}
			$clean = Types::sanitize( $field, $value );
			if ( is_wp_error( $clean ) ) {
				$errors->add( $clean->get_error_code(), $clean->get_error_message(), array( 'field' => $key ) );
				continue;
			}
			// Free edition: a Pro setting keeps its stored value. Re-sending the value it already shows is
			// fine (the settings app sends whole groups); anything else is refused.
			if ( ! $include_internal && ( Edition::locks( $field ) || Edition::locks_option( $field, $clean ) ) ) {
				if ( $clean === $this->get( $key ) ) {
					continue;
				}
				$errors->add( 'ssw_pro_setting', __( 'This setting is part of Smart Swatches Pro.', 'smart-swatches' ), array( 'field' => $key ) );
				continue;
			}
			// Free edition: a field showing the fallback of a stored Pro option keeps that option until
			// the value really changes.
			if ( ! $include_internal && ! Edition::is_pro() && ! empty( $field['pro_options'] ) && $clean === $this->get( $key ) ) {
				continue;
			}
			// A field with `enable_cap` is switched on only by users with that capability (off, or
			// re-sending the stored value, stays open to everyone who may save settings).
			if ( ! $include_internal && isset( $field['enable_cap'] ) && true === $clean && ! $this->get( $key ) && ! current_user_can( $field['enable_cap'] ) ) {
				$errors->add( 'ssw_setting_forbidden', __( 'Only an administrator can turn this setting on.', 'smart-swatches' ), array( 'field' => $key ) );
				continue;
			}
			if ( isset( $field['legacy'] ) ) {
				$legacy = $this->write_legacy( $legacy, $field, $clean );
			} else {
				$v2[ $key ] = $clean;
			}
			if ( isset( $field['write_through'] ) ) {
				$later[] = array( $field['write_through'], $clean );
			}
		}

		if ( $errors->has_errors() ) {
			return $errors;
		}
		// An unsaved 2.0 field derived from a 1.x key that this save rewrites keeps its value
		// (`pin_with`: upgraded stores' Shop / Archive stock info follows 1.x's single switch).
		foreach ( Schema::fields() as $key => $field ) {
			if ( isset( $field['pin_with'] ) && array_key_exists( $field['pin_with'], $values ) && ! array_key_exists( $key, $values ) && ! array_key_exists( $key, $v2 ) ) {
				$v2[ $key ] = $this->get( $key );
			}
		}
		// Write-through runs after every plain write, so the result does not depend on the patch order.
		foreach ( $later as $write ) {
			$legacy = call_user_func( $write[0], $write[1], $legacy );
		}

		if ( $legacy !== $this->legacy_raw() ) {
			// Same sequence the 1.x settings framework fires, so existing integrations keep working.
			// The second argument used to be the framework instance; it is now this repository.
			$legacy = apply_filters( 'smart_swatches_framework_ssp_settings_save', $legacy, $this );
			do_action( 'smart_swatches_framework_ssp_settings_save_before', $legacy, $this );
			update_option( Schema::LEGACY_OPTION, $legacy );
			do_action( 'smart_swatches_framework_ssp_settings_saved', $legacy, $this );
			do_action( 'smart_swatches_framework_ssp_settings_save_after', $legacy, $this );
		}
		update_option( Schema::OPTION, $v2 );
		self::flush();

		return true;
	}

	/**
	 * The stored 2.0 option.
	 *
	 * @return array
	 */
	public function v2_raw() {
		$value = get_option( Schema::OPTION, array() );
		return is_array( $value ) ? $value : array();
	}

	/**
	 * Raw (not yet normalised) value of a field, following the profile rules.
	 *
	 * @param array $field   Field definition.
	 * @param bool  $unsaved Ignore saved values (the free edition's fallback for Pro settings).
	 * @return mixed
	 */
	private function resolve( array $field, $unsaved = false ) {
		$upgraded = InstallProfile::UPGRADED === $this->profile();

		if ( $unsaved ) {
			// The value with nothing saved: the 1.x runtime default (upgraded legacy fields), the
			// upgraded value of a 2.0 field, or the fresh default.
			if ( isset( $field['legacy'] ) && $upgraded ) {
				$helper = new Helper();
				$value  = $this->read_legacy( $helper->defaults, $field );
				return null === $value ? $field['default'] : $value;
			}
			if ( ! isset( $field['legacy'] ) && $upgraded && array_key_exists( 'upgraded', $field ) ) {
				return is_callable( $field['upgraded'] ) ? call_user_func( $field['upgraded'], $this->legacy_view() ) : $field['upgraded'];
			}
			return $field['default'];
		}

		if ( isset( $field['legacy'] ) ) {
			$raw = $this->legacy_raw();
			$raw = is_array( $raw ) ? $raw : array();
			if ( ! $upgraded && ! $this->has_path( $raw, $field['legacy'] ) ) {
				return $field['default'];
			}
			// Upgraded stores read the merged view, so keys missing from old installs take the
			// 1.1.7 runtime defaults they have actually been rendering.
			$value = $this->read_legacy( $upgraded ? $this->legacy_view() : $raw, $field );
			return null === $value ? $field['default'] : $value;
		}

		$v2 = $this->v2_raw();
		if ( array_key_exists( $field['key'], $v2 ) ) {
			// A saved 2.0 value that must agree with a 1.x key other code may rewrite (`reconcile`).
			return isset( $field['reconcile'] ) ? call_user_func( $field['reconcile'], $v2[ $field['key'] ], $this->legacy_view() ) : $v2[ $field['key'] ];
		}
		if ( $upgraded && array_key_exists( 'upgraded', $field ) ) {
			return is_callable( $field['upgraded'] ) ? call_user_func( $field['upgraded'], $this->legacy_view() ) : $field['upgraded'];
		}
		return $field['default'];
	}

	/**
	 * Read a legacy-backed field from a 1.x settings array.
	 *
	 * @param array $source 1.x settings.
	 * @param array $field  Field definition.
	 * @return mixed|null
	 */
	private function read_legacy( array $source, array $field ) {
		$value = $this->get_path( $source, $field['legacy'] );
		if ( null === $value ) {
			return null;
		}
		if ( isset( $field['legacy_keys'] ) ) {
			$out = array();
			foreach ( $field['legacy_keys'] as $state => $legacy_key ) {
				$out[ $state ] = is_array( $value ) && isset( $value[ $legacy_key ] ) ? $value[ $legacy_key ] : null;
			}
			return $out;
		}
		if ( isset( $field['map'] ) ) {
			$key = array_search( $value, $field['map'], true );
			return false === $key ? null : $key;
		}
		return $value;
	}

	/**
	 * Write a sanitised value into the 1.x settings array, in the format the 1.x settings form saves
	 * (booleans as '1'/'0', numbers as strings).
	 *
	 * @param array $legacy 1.x settings.
	 * @param array $field  Field definition.
	 * @param mixed $value  Sanitised value.
	 * @return array
	 */
	private function write_legacy( array $legacy, array $field, $value ) {
		$path = $field['legacy'];

		if ( isset( $field['legacy_keys'] ) ) {
			$group = $this->get_path( $legacy, $path );
			$group = is_array( $group ) ? $group : array();
			foreach ( $field['legacy_keys'] as $state => $legacy_key ) {
				$group[ $legacy_key ] = $value[ $state ];
			}
			return $this->set_path( $legacy, $path, $group );
		}

		switch ( $field['type'] ) {
			case 'bool':
				$value = $value ? '1' : '0';
				break;
			case 'int':
				$value = (string) $value;
				break;
			case 'enum':
				$value = isset( $field['map'][ $value ] ) ? $field['map'][ $value ] : $value;
				break;
			case 'sides':
			case 'size':
				$existing = $this->get_path( $legacy, $path );
				$existing = is_array( $existing ) ? $existing : array();
				foreach ( $value as $part => $number ) {
					$existing[ $part ] = 'unit' === $part ? $number : (string) $number;
				}
				if ( ! isset( $existing['unit'] ) ) {
					$existing['unit'] = 'px';
				}
				$value = $existing;
				break;
		}
		return $this->set_path( $legacy, $path, $value );
	}

	/**
	 * Whether a dot path exists.
	 *
	 * @param array  $data Data.
	 * @param string $path Dot path.
	 * @return bool
	 */
	private function has_path( array $data, $path ) {
		foreach ( explode( '.', $path ) as $segment ) {
			if ( ! is_array( $data ) || ! array_key_exists( $segment, $data ) ) {
				return false;
			}
			$data = $data[ $segment ];
		}
		return true;
	}

	/**
	 * Value at a dot path, or null.
	 *
	 * @param array  $data Data.
	 * @param string $path Dot path.
	 * @return mixed|null
	 */
	private function get_path( array $data, $path ) {
		foreach ( explode( '.', $path ) as $segment ) {
			if ( ! is_array( $data ) || ! array_key_exists( $segment, $data ) ) {
				return null;
			}
			$data = $data[ $segment ];
		}
		return $data;
	}

	/**
	 * Set a value at a dot path. A non-array parent (e.g. advanced_tabbed stored as '') becomes an array.
	 *
	 * @param array  $data  Data.
	 * @param string $path  Dot path.
	 * @param mixed  $value Value.
	 * @return array
	 */
	private function set_path( array $data, $path, $value ) {
		$segments = explode( '.', $path );
		$key      = array_shift( $segments );
		if ( empty( $segments ) ) {
			$data[ $key ] = $value;
			return $data;
		}
		$child        = isset( $data[ $key ] ) && is_array( $data[ $key ] ) ? $data[ $key ] : array();
		$data[ $key ] = $this->set_path( $child, implode( '.', $segments ), $value );
		return $data;
	}
}
