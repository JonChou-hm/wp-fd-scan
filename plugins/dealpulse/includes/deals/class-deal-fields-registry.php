<?php
/**
 * Deal tab field schemas (PHP-driven, dependent fields via depends_on).
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Field schemas per tab.
 */
class WPEXT_Dealpulse_Deal_Fields_Registry {

	/** @var array<string, mixed>|null */
	private static $default_settings_cache = null;

	/**
	 * Preserve Dynamic Tags flags for REST / admin UI.
	 *
	 * @param array<string, mixed> $field Field schema.
	 * @return array<string, mixed>
	 */
	public static function normalize_field_for_rest( $field ) {
		if ( ! is_array( $field ) ) {
			return $field;
		}

		if (
			! empty( $field['dynamic_tags'] )
			|| ! empty( $field['dealpulse_dynamic_tag'] )
			|| ! empty( $field['dynamic_tag_context'] )
		) {
			$field['dynamic_tags']          = true;
			$field['dealpulse_dynamic_tag'] = true;
		}

		return $field;
	}

	/**
	 * Summary.
	 * @param array<int, array<string, mixed>> $sections Sections.
	 * @return array<int, array<string, mixed>>
	 */
	public static function normalize_sections_for_rest( $sections ) {
		foreach ( $sections as $index => $section ) {
			if ( empty( $section['fields'] ) || ! is_array( $section['fields'] ) ) {
				continue;
			}
			foreach ( $section['fields'] as $field_index => $field ) {
				$sections[ $index ]['fields'][ $field_index ] = self::normalize_field_for_rest( $field );
			}
		}

		return $sections;
	}

	/**
	 * Summary.
	 * @param string $tab_id Tab id.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_sections( $tab_id ) {
		$map      = self::get_all_sections();
		$sections = isset( $map[ $tab_id ] ) ? $map[ $tab_id ] : array();

		$sections = apply_filters( 'wpext_dealpulse_deal_tab_sections', $sections, $tab_id );

		return self::normalize_sections_for_rest( $sections );
	}

	/**
	 * Summary.
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	public static function get_all_sections() {
		$sections = array(
			'schedule'  => wpext_dealpulse_deal_schedule_sections(),
			'discount'  => wpext_dealpulse_deal_discount_sections(),
			'inventory' => wpext_dealpulse_deal_inventory_sections(),
			'elements'  => wpext_dealpulse_deal_elements_sections(),
			'rules'     => array(),
		);

		return apply_filters( 'wpext_dealpulse_deal_fields_registry', $sections );
	}

	/**
	 * Summary.
	 * @return array<string, mixed>
	 */
	public static function default_settings() {
		if ( null !== self::$default_settings_cache ) {
			return self::$default_settings_cache;
		}

		$defaults = array();

		foreach ( self::get_all_sections() as $tab_id => $sections ) {
			$defaults[ $tab_id ] = array();
			foreach ( $sections as $section ) {
				foreach ( $section['fields'] ?? array() as $field ) {
					if ( empty( $field['id'] ) ) {
						continue;
					}
					if ( isset( $field['store'] ) && false === $field['store'] ) {
						continue;
					}
					$defaults[ $tab_id ][ $field['id'] ] = isset( $field['default'] ) ? $field['default'] : '';
				}
			}
		}

		self::$default_settings_cache = apply_filters( 'wpext_dealpulse_deal_default_settings', $defaults );

		return self::$default_settings_cache;
	}

	/**
	 * Merge saved settings with schema defaults (missing keys only).
	 *
	 * @param array<string, mixed>|null $settings Stored settings.
	 * @return array<string, mixed>
	 */
	public static function merge_settings_with_defaults( $settings ) {
		$defaults = self::default_settings();
		$merged   = is_array( $settings ) ? $settings : array();

		foreach ( $defaults as $tab_id => $tab_defaults ) {
			if ( ! is_array( $tab_defaults ) ) {
				continue;
			}
			if ( ! isset( $merged[ $tab_id ] ) || ! is_array( $merged[ $tab_id ] ) ) {
				$merged[ $tab_id ] = $tab_defaults;
				continue;
			}
			foreach ( $tab_defaults as $field_id => $default_value ) {
				if ( ! array_key_exists( $field_id, $merged[ $tab_id ] ) ) {
					$merged[ $tab_id ][ $field_id ] = $default_value;
					continue;
				}
				$current = $merged[ $tab_id ][ $field_id ];
				if ( ( '' === $current || null === $current ) && '' !== $default_value && null !== $default_value ) {
					$merged[ $tab_id ][ $field_id ] = $default_value;
				}
			}
		}

		return $merged;
	}
}
