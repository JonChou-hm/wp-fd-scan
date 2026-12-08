<?php
/**
 * White-label display name helper.
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Resolves the plugin display name for admin chrome, blocks, and system emails.
 */
final class Sobiforms_Branding {

	const OPTION_NAME = 'sobiforms_white_label_name';

	const OPTION_HIDE_PROMOTIONAL = 'sobiforms_white_label_hide_promotional';

	const MAX_NAME_LENGTH = 50;

	/**
	 * Default product name (plugin list, legal).
	 *
	 * @return string
	 */
	public static function get_default_name() {
		return __( 'Sobi Forms', 'sobi-forms' );
	}

	/**
	 * Display name shown in wp-admin, block inserter, builder hints, and emails.
	 *
	 * Custom stored names are never passed through __().
	 *
	 * @return string
	 */
	public static function get_display_name() {
		$name = self::get_stored_name();
		if ( '' !== $name ) {
			/**
			 * Filter the resolved white-label display name.
			 *
			 * @param string $name Sanitized custom name.
			 */
			return (string) apply_filters( 'sobiforms_display_name', $name );
		}

		return self::get_default_name();
	}

	/**
	 * Whether a custom (non-default) stored name is active.
	 *
	 * @return bool
	 */
	public static function has_custom_name() {
		return '' !== self::get_stored_name();
	}

	/**
	 * Whether promotional CTAs (reviews, roadmap, support links) should be hidden.
	 *
 * True whenever a custom display name is active — renaming Sobi Forms also
 * removes sobiforms.com links, Settings help links, and other product prompts.
	 *
	 * @return bool
	 */
	public static function hide_promotional_ui() {
		return self::has_custom_name();
	}

	/**
	 * Whether white-label settings may be applied on the current site.
	 *
	 * Freemius activates Pro per site on multisite; sobiforms_has_feature() reflects that.
	 *
	 * @return bool
	 */
	public static function can_apply_white_label() {
		return function_exists( 'sobiforms_has_feature' ) && sobiforms_has_feature( 'white_label' );
	}

	/**
	 * Block inserter description for the contact block.
	 *
	 * @return string
	 */
	public static function get_block_description() {
		return sprintf(
			/* translators: %s: plugin display name */
			__( 'Insert a %s form.', 'sobi-forms' ),
			self::get_display_name()
		);
	}

	/**
	 * Block editor select control label.
	 *
	 * @return string
	 */
	public static function get_block_field_label() {
		return sprintf(
			/* translators: %s: plugin display name */
			__( '%s form', 'sobi-forms' ),
			self::get_display_name()
		);
	}

	/**
	 * Sanitize a raw display name from settings input.
	 *
	 * @param string $raw Raw input.
	 * @return string Empty string clears the override.
	 */
	public static function sanitize_display_name( $raw ) {
		$name = sanitize_text_field( (string) $raw );
		$name = trim( $name );

		if ( '' === $name ) {
			return '';
		}

		if ( function_exists( 'mb_substr' ) ) {
			$name = mb_substr( $name, 0, self::MAX_NAME_LENGTH );
		} else {
			$name = substr( $name, 0, self::MAX_NAME_LENGTH );
		}

		return $name;
	}

	/**
	 * Persist the display name for the current context.
	 *
	 * @param string $name Sanitized name (may be empty).
	 * @return bool
	 */
	public static function save_display_name( $name ) {
		$saved = self::save_stored_value( self::OPTION_NAME, $name );

		// Legacy toggle — promotional chrome now follows has_custom_name().
		if ( function_exists( 'delete_option' ) ) {
			delete_option( self::OPTION_HIDE_PROMOTIONAL );
		}

		return $saved;
	}

	/**
	 * Read stored custom name when white_label is enabled.
	 *
	 * @return string Sanitized custom name, or empty when inactive / unset.
	 */
	private static function get_stored_name() {
		if ( ! self::can_apply_white_label() ) {
			return '';
		}

		$raw = self::read_stored_value( self::OPTION_NAME );
		if ( ! is_string( $raw ) ) {
			return '';
		}

		return self::sanitize_display_name( $raw );
	}

	/**
	 * @param string $option Option key.
	 * @return mixed
	 */
	private static function read_stored_value( $option ) {
		return get_option( $option, '' );
	}

	/**
	 * @param string $option Option key.
	 * @param mixed  $value  Value to persist.
	 * @return bool
	 */
	private static function save_stored_value( $option, $value ) {
		return update_option( $option, $value, false );
	}
}
