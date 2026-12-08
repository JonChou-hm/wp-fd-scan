<?php
/**
 * DS Mobile Menu — Style AJAX Handler
 *
 * Saves appearance settings and triggers dynamic CSS regeneration.
 *
 * @package DSMobileMenu\Ajax
 * @since   1.0.0
 */

declare( strict_types=1 );

namespace DSMobileMenu\Ajax;

defined( 'ABSPATH' ) || exit;

use DSMobileMenu\Core\StyleGenerator;

/**
 * AJAX handler for saving style/appearance settings.
 *
 * @package DSMobileMenu\Ajax
 * @since   1.0.0
 */
class StyleAjax {

	/**
	 * Style generator instance.
	 *
	 * @since 1.0.0
	 * @var   StyleGenerator
	 */
	private StyleGenerator $style_gen;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param StyleGenerator $style_gen Style generator.
	 */
	public function __construct( StyleGenerator $style_gen ) {
		$this->style_gen = $style_gen;
	}

	/**
	 * Handle: dsmm_save_style — persist style settings and regenerate CSS.
	 *
	 * @since 1.0.0
	 */
	public function handle(): void {
		check_ajax_referer( 'dsmm_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Permission denied.', 'devstack-mobile-menu' ) ), 403 );
		}

		$raw = isset( $_POST['settings'] ) ? (array) wp_unslash( $_POST['settings'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized via sanitize() immediately below.

		if ( empty( $raw ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'No settings received.', 'devstack-mobile-menu' ) ), 400 );
		}

		$sanitized = $this->sanitize( $raw );

		/**
		 * Fires before style settings are saved.
		 *
		 * @since 1.0.0
		 * @param array $sanitized The sanitized style settings.
		 */
		do_action( 'dsmm_before_save_style_settings', $sanitized );

		update_option( 'dsmm_style_settings', $sanitized );

		/**
		 * Fires after style settings are saved.
		 *
		 * @since 1.0.0
		 * @param array $sanitized The sanitized style settings.
		 */
		do_action( 'dsmm_after_save_style_settings', $sanitized );

		$generated = $this->style_gen->generate( $sanitized );

		wp_send_json_success( array(
			'message'       => esc_html__( 'Appearance settings saved.', 'devstack-mobile-menu' ),
			'css_generated' => $generated,
		) );
	}

	/**
	 * Sanitize raw style settings.
	 *
	 * Every value is explicitly validated against its expected type or enum.
	 * No raw user input reaches update_option() or the CSS file.
	 *
	 * @since  1.0.0
	 *
	 * @param  array<string, mixed> $raw Raw POST data.
	 * @return array<string, mixed> Sanitized settings.
	 */
	public function sanitize( array $raw ): array {
		$sanitized = array();

		// Colour fields.
		$color_keys = array(
			'primary_color', 'primary_hover', 'secondary_color', 'background_color',
			'text_color', 'text_muted_color', 'active_color', 'inactive_color',
			'border_color', 'badge_bg', 'badge_color',
			'dark_bg', 'dark_text', 'dark_text_muted', 'dark_border', 'dark_primary', 'dark_active',
		);

		foreach ( $color_keys as $key ) {
			if ( isset( $raw[ $key ] ) ) {
				$val = sanitize_text_field( (string) $raw[ $key ] );
				$sanitized[ $key ] = sanitize_hex_color( $val ) ?: $val;
			}
		}

		// Integer / pixel fields.
		$int_keys = array( 'nav_height', 'icon_size', 'font_size', 'padding_x', 'padding_y', 'border_radius', 'border_width', 'blur', 'z_index' );
		foreach ( $int_keys as $key ) {
			if ( isset( $raw[ $key ] ) ) {
				$sanitized[ $key ] = absint( $raw[ $key ] );
			}
		}

		// Float.
		if ( isset( $raw['background_opacity'] ) ) {
			$sanitized['background_opacity'] = max( 0.0, min( 1.0, (float) $raw['background_opacity'] ) );
		}

		// Font family (allow letters, numbers, spaces, commas, quotes, hyphens).
		if ( isset( $raw['font_family'] ) ) {
			$family = sanitize_text_field( (string) $raw['font_family'] );
			if ( preg_match( '/^[a-zA-Z0-9\s,\-\'"]+$/', $family ) ) {
				$sanitized['font_family'] = $family;
			}
		}

		// Font weight (enum).
		$allowed_weights = array( '100', '200', '300', '400', '500', '600', '700', '800', '900', 'bold', 'normal' );
		if ( isset( $raw['font_weight'] ) && in_array( (string) $raw['font_weight'], $allowed_weights, true ) ) {
			$sanitized['font_weight'] = (string) $raw['font_weight'];
		}

		// Border style (enum).
		$allowed_borders = array( 'none', 'solid', 'dashed', 'dotted' );
		if ( isset( $raw['border_style'] ) && in_array( (string) $raw['border_style'], $allowed_borders, true ) ) {
			$sanitized['border_style'] = (string) $raw['border_style'];
		}

		// Transition easing (enum).
		$allowed_easings = array( 'ease', 'ease-in', 'ease-out', 'ease-in-out', 'linear' );
		if ( isset( $raw['transition_easing'] ) && in_array( (string) $raw['transition_easing'], $allowed_easings, true ) ) {
			$sanitized['transition_easing'] = (string) $raw['transition_easing'];
		}

		// Transition duration (e.g. '0.2s', '200ms'). Strictly allow numeric with s or ms.
		if ( isset( $raw['transition_duration'] ) ) {
			$duration = strtolower( trim( sanitize_text_field( (string) $raw['transition_duration'] ) ) );
			if ( preg_match( '/^\d+(?:\.\d+)?(?:s|ms)$/', $duration ) ) {
				$sanitized['transition_duration'] = $duration;
			}
		}

		// Shadow preset. Allow numbers, px, rgba, hex, spaces, minus signs, and commas.
		if ( isset( $raw['shadow'] ) ) {
			$shadow = sanitize_text_field( (string) $raw['shadow'] );
			if ( preg_match( '/^[a-zA-Z0-9\s,\-\.\#\(\)]+$/', $shadow ) ) {
				$sanitized['shadow'] = $shadow;
			}
		}

		// Booleans.
		$sanitized['safe_area_support'] = ! empty( $raw['safe_area_support'] );

		return $sanitized;
	}
}

