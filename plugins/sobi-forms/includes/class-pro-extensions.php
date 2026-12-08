<?php
/**
 * Core extension points for the Sobi Forms Pro add-on.
 *
 * Pro implementation lives in sobi-forms-pro/; core only exposes hooks and lock UI.
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stable Pro extension API (core side).
 */
final class Sobiforms_Pro_Extensions {

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'plugins_loaded', array( __CLASS__, 'load_pro_modules' ), 20 );
	}

	/**
	 * Let the Pro add-on register modules after core is loaded.
	 */
	public static function load_pro_modules() {
		/**
		 * Fires when Pro add-on modules should register (picker, handlers, …).
		 */
		do_action( 'sobiforms_register_pro_modules' );
	}

	/**
	 * Extra builder picker items supplied by the Pro add-on.
	 *
	 * @param array<int, array<string, mixed>> $items Picker item definitions.
	 * @return array<int, array<string, mixed>>
	 */
	public static function builder_pro_picker_items( array $items = array() ) {
		/**
		 * Filter Pro-only field types shown in the builder picker.
		 *
		 * @param array<int, array<string, mixed>> $items Picker item definitions.
		 */
		return apply_filters( 'sobiforms_builder_pro_picker_items', $items );
	}

	/**
	 * Sanitize form schema after core validation (save-layer gate).
	 *
	 * @param array<string, mixed> $schema  Sanitized form payload subset.
	 * @param array<string, mixed> $context Context (e.g. form_id, source).
	 * @return array<string, mixed>
	 */
	public static function sanitize_form_schema( array $schema, array $context = array() ) {
		/**
		 * Filter sanitized form schema before persistence.
		 *
		 * @param array<string, mixed> $schema  Sanitized form data.
		 * @param array<string, mixed> $context Save context.
		 */
		return apply_filters( 'sobiforms_form_schema_sanitize', $schema, $context );
	}
}
