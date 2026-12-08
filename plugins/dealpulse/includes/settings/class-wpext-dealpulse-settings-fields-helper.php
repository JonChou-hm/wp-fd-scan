<?php
/**
 * Settings field schema helpers (depends_on, defaults).
 *
 * Visibility rules match JS: src/admin/utils/field-visibility.js
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings field helpers.
 */
class WPEXT_Dealpulse_Settings_Fields_Helper {

	/**
	 * Depends on exact value (radio, select, text, …).
	 *
	 * @param string $field_id Controlling field id.
	 * @param mixed  $value    Expected value.
	 * @return array<string, mixed>
	 */
	public static function dep_value( $field_id, $value ) {
		return array(
			'field' => $field_id,
			'value' => $value,
		);
	}

	/**
	 * Depends on toggle/checkbox = true.
	 *
	 * @param string $field_id Field id.
	 * @return array<string, mixed>
	 */
	public static function dep_enabled( $field_id ) {
		return self::dep_value( $field_id, true );
	}

	/**
	 * Depends on toggle/checkbox = false.
	 *
	 * @param string $field_id Field id.
	 * @return array<string, mixed>
	 */
	public static function dep_disabled( $field_id ) {
		return self::dep_value( $field_id, false );
	}

	/**
	 * Depends on checkbox_group containing a value.
	 *
	 * @param string $field_id Field id.
	 * @param string $value    Option value that must be selected.
	 * @return array<string, mixed>
	 */
	public static function dep_contains( $field_id, $value ) {
		return array(
			'field'    => $field_id,
			'operator' => 'contains',
			'value'    => $value,
		);
	}

	/**
	 * Depends on value not equal.
	 *
	 * @param string $field_id Field id.
	 * @param mixed  $value    Value to exclude.
	 * @return array<string, mixed>
	 */
	public static function dep_not( $field_id, $value ) {
		return array(
			'field'    => $field_id,
			'operator' => '!=',
			'value'    => $value,
		);
	}
}

if ( ! function_exists( 'wpext_dealpulse_settings_match_dep_rule' ) ) :
	/**
	 * Match one depends_on rule against flat tab values.
	 *
	 * @param array<string, mixed> $rule   Rule (field, value, optional operator).
	 * @param array<string, mixed> $values Tab values.
	 * @return bool
	 */
	function wpext_dealpulse_settings_match_dep_rule( $rule, $values ) {
		if ( empty( $rule['field'] ) ) {
			return true;
		}

		$field_id = (string) $rule['field'];
		$actual   = isset( $values[ $field_id ] ) ? $values[ $field_id ] : null;
		$expected = $rule['value'] ?? null;
		$operator = isset( $rule['operator'] ) ? (string) $rule['operator'] : '==';

		if ( '!=' === $operator ) {
			return ! wpext_dealpulse_settings_match_dep_value( $actual, $expected, '==' );
		}

		if ( 'contains' === $operator ) {
			if ( is_array( $actual ) ) {
				return in_array( (string) $expected, array_map( 'strval', $actual ), true );
			}

			return false;
		}

		if ( 'in' === $operator && is_array( $expected ) ) {
			return in_array( $actual, $expected, true );
		}

		return wpext_dealpulse_settings_match_dep_value( $actual, $expected, $operator );
	}
endif;

if ( ! function_exists( 'wpext_dealpulse_settings_match_dep_value' ) ) :
	/**
	 * Compare actual vs expected for visibility.
	 *
	 * @param mixed  $actual   Stored value.
	 * @param mixed  $expected Expected value.
	 * @param string $operator Operator (==, default).
	 * @return bool
	 */
	function wpext_dealpulse_settings_match_dep_value( $actual, $expected, $operator = '==' ) {
		if ( is_array( $expected ) ) {
			return in_array( $actual, $expected, true );
		}

		if ( is_bool( $expected ) ) {
			return rest_sanitize_boolean( $actual ) === $expected;
		}

		if ( is_array( $actual ) ) {
			return in_array( (string) $expected, array_map( 'strval', $actual ), true );
		}

		return (string) $actual === (string) $expected;
	}
endif;

if ( ! function_exists( 'wpext_dealpulse_settings_field_is_visible' ) ) :
	/**
	 * Whether a settings field should render / be editable (PHP + JS parity).
	 *
	 * @param array<string, mixed> $field  Field schema.
	 * @param array<string, mixed> $values Resolved tab values (with defaults).
	 * @return bool
	 */
	function wpext_dealpulse_settings_field_is_visible( $field, $values ) {
		if ( empty( $field['depends_on'] ) || ! is_array( $field['depends_on'] ) ) {
			return true;
		}

		$rules = isset( $field['depends_on']['field'] )
			? array( $field['depends_on'] )
			: $field['depends_on'];

		foreach ( $rules as $rule ) {
			if ( ! is_array( $rule ) || ! wpext_dealpulse_settings_match_dep_rule( $rule, $values ) ) {
				return false;
			}
		}

		return true;
	}
endif;

if ( ! function_exists( 'wpext_dealpulse_settings_resolve_tab_values' ) ) :
	/**
	 * Merge stored tab values with schema defaults (for visibility + display).
	 *
	 * @param string               $tab_slug Tab slug.
	 * @param array<string, mixed> $stored   Saved values for tab.
	 * @return array<string, mixed>
	 */
	function wpext_dealpulse_settings_resolve_tab_values( $tab_slug, $stored = array() ) {
		$tab_slug = sanitize_key( $tab_slug );
		$stored   = is_array( $stored ) ? $stored : array();
		$out      = $stored;

		foreach ( wpext_dealpulse_get_settings_tabs_registry() as $tab ) {
			if ( sanitize_key( $tab['slug'] ?? '' ) !== $tab_slug ) {
				continue;
			}
			foreach ( wpext_dealpulse_tab_iter_sections( $tab ) as $section ) {
				foreach ( $section['fields'] ?? array() as $field ) {
					$fid = sanitize_key( $field['id'] ?? '' );
					if ( '' === $fid || ! array_key_exists( 'default', $field ) ) {
						continue;
					}
					if ( ! array_key_exists( $fid, $out ) || ( '' === $out[ $fid ] && false !== $field['default'] && 0 !== $field['default'] && '0' !== $field['default'] ) ) {
						if ( ! array_key_exists( $fid, $out ) ) {
							$out[ $fid ] = $field['default'];
						}
					}
				}
			}
			break;
		}

		return $out;
	}
endif;
