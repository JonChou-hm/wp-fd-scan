<?php
/**
 * Single read/write point for PersoNailit's "Element Sets" (style
 * presets).
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A set is a list of elements (the same structure saved in a
 * product's '_personailit_elements') saved with a name, so it can be
 * reapplied to other products without manually repeating the
 * configuration.
 *
 * Like PersoNailit_Settings, stores everything in a single option:
 * - personailit_style_presets (array of presets: id, name, elements[])
 *
 * This class has no UI of its own — the product panel
 * (PersoNailit_Products_Style_Presets) and the admin tab
 * (PersoNailit_Admin_Style_Presets) render forms and call this
 * class's read/write methods.
 */
class PersoNailit_Style_Presets {

	const OPTION = 'personailit_style_presets';

	/**
	 * All saved sets.
	 *
	 * @return array
	 */
	public static function get_presets() {

		$presets = get_option( self::OPTION, array() );

		return is_array( $presets ) ? $presets : array();
	}

	/**
	 * A specific set, by its id.
	 *
	 * @param string $id Set id.
	 * @return array|null
	 */
	public static function get_preset( $id ) {

		foreach ( self::get_presets() as $preset ) {
			if ( $preset['id'] === $id ) {
				return $preset;
			}
		}

		return null;
	}

	/**
	 * True if a set with this name already exists (case-insensitive
	 * comparison, so "Summer" and "summer" can't accidentally become
	 * different sets). Used to block duplicate names when saving (see
	 * PersoNailit_Products_Style_Presets::ajax_save_preset()).
	 *
	 * @param string $name       Name to check.
	 * @param string $ignore_id  Id of a set to ignore in the comparison (when renaming an existing one).
	 * @return bool
	 */
	public static function name_exists( $name, $ignore_id = '' ) {

		foreach ( self::get_presets() as $preset ) {

			if ( '' !== $ignore_id && $preset['id'] === $ignore_id ) {
				continue;
			}

			if ( 0 === strcasecmp( $preset['name'], $name ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Saves a new set. The caller is responsible for sanitizing
	 * $elements (see
	 * PersoNailit_Products_Elements::sanitize_submitted_elements())
	 * and for confirming beforehand, via name_exists(), that the name
	 * is still free — this class only persists, to stay symmetric with
	 * PersoNailit_Settings::save_global_settings().
	 *
	 * @param string $name     Set name.
	 * @param array  $elements Already-sanitized element list.
	 * @return string Id of the created set.
	 */
	public static function save_preset( $name, $elements ) {

		$presets = self::get_presets();
		$id      = uniqid( 'preset_', true );

		$presets[] = array(
			'id'       => $id,
			'name'     => $name,
			'elements' => $elements,
		);

		update_option( self::OPTION, $presets );

		return $id;
	}

	/**
	 * Deletes a set by id. Silent if the id doesn't exist.
	 *
	 * @param string $id Set id.
	 * @return void
	 */
	public static function delete_preset( $id ) {

		$presets = array_values(
			array_filter(
				self::get_presets(),
				function ( $preset ) use ( $id ) {
					return $preset['id'] !== $id;
				}
			)
		);

		update_option( self::OPTION, $presets );
	}
}
