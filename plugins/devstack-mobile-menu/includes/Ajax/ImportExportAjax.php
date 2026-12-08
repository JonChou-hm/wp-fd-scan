<?php
/**
 * DS Mobile Menu — Import / Export / Reset AJAX Handler
 *
 * @package DSMobileMenu\Ajax
 * @since   1.0.0
 */

declare( strict_types=1 );

namespace DSMobileMenu\Ajax;

defined( 'ABSPATH' ) || exit;

/**
 * AJAX handlers for settings import, export, and reset.
 *
 * @package DSMobileMenu\Ajax
 * @since   1.0.0
 */
class ImportExportAjax {

	/**
	 * All option keys managed by this plugin.
	 *
	 * @since 1.0.0
	 * @var   string[]
	 */
	private const OPTION_KEYS = array(
		'dsmm_active_layout',
		'dsmm_menu_items',
		'dsmm_style_settings',
		'dsmm_visibility_rules',
		'dsmm_wc_settings',
		'dsmm_general_settings',
	);

	/**
	 * Handle: dsmm_export_settings — send all settings as a JSON payload.
	 *
	 * @since 1.0.0
	 */
	public function handle_export(): void {
		check_ajax_referer( 'dsmm_admin_nonce', 'nonce' );
		$this->require_capability();

		$export = array(
			'_plugin'   => 'devstack-mobile-menu',
			'_version'  => DSMM_VERSION,
			'_exported' => gmdate( 'Y-m-d H:i:s' ),
		);

		foreach ( self::OPTION_KEYS as $key ) {
			$export[ $key ] = get_option( $key );
		}

		/**
		 * Filter the data array before it is encoded into the export JSON.
		 *
		 * @since 1.0.0
		 * @param array $export The associative array of plugin data.
		 */
		$export = (array) apply_filters( 'dsmm_export_data', $export );

		$json = wp_json_encode( $export, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );

		if ( false === $json ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Failed to encode settings.', 'devstack-mobile-menu' ) ), 500 );
		}

		wp_send_json_success( array( 'json' => $json ) );
	}

	/**
	 * Handle: dsmm_import_settings — validate JSON and apply settings.
	 *
	 * @since 1.0.0
	 */
	public function handle_import(): void {
		check_ajax_referer( 'dsmm_admin_nonce', 'nonce' );
		$this->require_capability();

		$raw_json = isset( $_POST['json'] ) ? wp_unslash( $_POST['json'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON is decoded then validated/sanitized per-item in import logic.

		if ( empty( $raw_json ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'No JSON data received.', 'devstack-mobile-menu' ) ), 400 );
		}

		$data = json_decode( (string) $raw_json, true );

		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $data ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Invalid JSON format.', 'devstack-mobile-menu' ) ), 400 );
		}

		if ( ! $this->validate_schema( $data ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'This file does not appear to be a valid DS Mobile Menu export.', 'devstack-mobile-menu' ) ), 400 );
		}

		$updated = 0;

		$sanitized_data = array();

		// Sanitize each known key
		if ( isset( $data['dsmm_active_layout'] ) ) {
			$allowed_layouts = array( 'minimal', 'modern', 'glassmorphism', 'floating', 'center-fab', 'premium-app' );
			if ( in_array( $data['dsmm_active_layout'], $allowed_layouts, true ) ) {
				$sanitized_data['dsmm_active_layout'] = $data['dsmm_active_layout'];
			}
		}

		if ( isset( $data['dsmm_menu_items'] ) && is_array( $data['dsmm_menu_items'] ) ) {
			$menu_ajax = new \DSMobileMenu\Ajax\MenuItemsAjax();
			$sanitized_data['dsmm_menu_items'] = $menu_ajax->sanitize_items( $data['dsmm_menu_items'] );
		}

		if ( isset( $data['dsmm_style_settings'] ) && is_array( $data['dsmm_style_settings'] ) ) {
			$style_ajax = new \DSMobileMenu\Ajax\StyleAjax( new \DSMobileMenu\Core\StyleGenerator() );
			$sanitized_data['dsmm_style_settings'] = $style_ajax->sanitize( $data['dsmm_style_settings'] );
		}

		if ( isset( $data['dsmm_visibility_rules'] ) && is_array( $data['dsmm_visibility_rules'] ) ) {
			$menu_ajax = new \DSMobileMenu\Ajax\MenuItemsAjax();
			$sanitized_data['dsmm_visibility_rules'] = $menu_ajax->sanitize_visibility_rules( $data['dsmm_visibility_rules'] );
		}

		if ( isset( $data['dsmm_general_settings'] ) && is_array( $data['dsmm_general_settings'] ) ) {
			$menu_ajax = new \DSMobileMenu\Ajax\MenuItemsAjax();
			$sanitized_data['dsmm_general_settings'] = $menu_ajax->sanitize_general_settings( $data['dsmm_general_settings'] );
		}

		if ( isset( $data['dsmm_wc_settings'] ) && is_array( $data['dsmm_wc_settings'] ) ) {
			$wc_raw = $data['dsmm_wc_settings'];
			$sanitized_data['dsmm_wc_settings'] = array(
				'show_cart_count'     => ! empty( $wc_raw['show_cart_count'] ),
				'show_wishlist_count' => ! empty( $wc_raw['show_wishlist_count'] ),
				'wishlist_plugin'     => sanitize_key( $wc_raw['wishlist_plugin'] ?? 'none' ),
				'cart_fragments'      => ! empty( $wc_raw['cart_fragments'] ),
			);
		}

		/**
		 * Fires before imported settings are saved to the database.
		 *
		 * @since 1.0.0
		 * @param array $sanitized_data The sanitized data ready to be saved.
		 */
		do_action( 'dsmm_before_import_settings', $sanitized_data );

		foreach ( self::OPTION_KEYS as $key ) {
			if ( array_key_exists( $key, $sanitized_data ) ) {
				update_option( $key, $sanitized_data[ $key ] );
				$updated++;
			}
		}

		/**
		 * Fires after imported settings have been saved.
		 *
		 * @since 1.0.0
		 * @param array $sanitized_data The sanitized data that was saved.
		 */
		do_action( 'dsmm_after_import_settings', $sanitized_data );

		// Regenerate dynamic CSS with imported styles.
		( new \DSMobileMenu\Core\StyleGenerator() )->generate();

		wp_send_json_success( array(
			'message' => sprintf(
				/* translators: %d: number of settings groups updated. */
				esc_html__( 'Import successful. %d setting groups updated.', 'devstack-mobile-menu' ),
				$updated
			),
		) );
	}

	/**
	 * Handle: dsmm_reset_settings — delete all options and re-apply defaults.
	 *
	 * @since 1.0.0
	 */
	public function handle_reset(): void {
		check_ajax_referer( 'dsmm_admin_nonce', 'nonce' );
		$this->require_capability();

		/**
		 * Fires before plugin settings are reset to defaults.
		 *
		 * @since 1.0.0
		 */
		do_action( 'dsmm_before_reset_settings' );

		foreach ( self::OPTION_KEYS as $key ) {
			delete_option( $key );
		}

		// Re-run activation to restore defaults.
		\DSMobileMenu\Activator::activate();

		/**
		 * Fires after plugin settings are reset to defaults.
		 *
		 * @since 1.0.0
		 */
		do_action( 'dsmm_after_reset_settings' );

		wp_send_json_success( array( 'message' => esc_html__( 'All settings have been reset to defaults.', 'devstack-mobile-menu' ) ) );
	}

	// ---------------------------------------------------------------------------
	// Helpers
	// ---------------------------------------------------------------------------

	/**
	 * Validate that imported data has the expected plugin export signature.
	 *
	 * @since  1.0.0
	 *
	 * @param  array<string, mixed> $data Decoded JSON.
	 * @return bool True if the data looks like a valid export.
	 */
	private function validate_schema( array $data ): bool {
		// Must have our signature key.
		if ( empty( $data['_plugin'] ) || 'devstack-mobile-menu' !== $data['_plugin'] ) {
			return false;
		}

		// Must have at least one recognised option key.
		return ! empty( array_intersect( array_keys( $data ), self::OPTION_KEYS ) );
	}

	/**
	 * Send a 403 JSON error if current user lacks manage_options.
	 *
	 * @since 1.0.0
	 */
	private function require_capability(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Permission denied.', 'devstack-mobile-menu' ) ), 403 );
		}
	}
}

