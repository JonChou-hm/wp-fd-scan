<?php
/**
 * DS Mobile Menu — Menu Items AJAX Handler
 *
 * Handles AJAX requests for saving menu items, layout, general, and visibility settings.
 * Every handler verifies a nonce and checks the manage_options capability.
 *
 * @package DSMobileMenu\Ajax
 * @since   1.0.0
 */

declare( strict_types=1 );

namespace DSMobileMenu\Ajax;

defined( 'ABSPATH' ) || exit;

/**
 * AJAX handlers for menu items and settings persistence.
 *
 * @package DSMobileMenu\Ajax
 * @since   1.0.0
 */
class MenuItemsAjax {

	// ---------------------------------------------------------------------------
	// Handlers
	// ---------------------------------------------------------------------------

	/**
	 * Handle: dsmm_save_menu_items — persist the menu items array.
	 *
	 * @since 1.0.0
	 */
	public function handle(): void {
		check_ajax_referer( 'dsmm_admin_nonce', 'nonce' );
		$this->require_capability();

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitize_items() handles all sanitization.
		$raw_items = isset( $_POST['items'] ) ? wp_unslash( $_POST['items'] ) : array();

		if ( ! is_array( $raw_items ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Invalid data format.', 'devstack-mobile-menu' ) ), 400 );
		}

		$sanitized = $this->sanitize_items( $raw_items );

		/**
		 * Fires before menu items are saved to the database.
		 *
		 * @since 1.0.0
		 * @param array $sanitized The sanitized items array.
		 */
		do_action( 'dsmm_before_save_menu_items', $sanitized );

		update_option( 'dsmm_menu_items', $sanitized );

		/**
		 * Fires after menu items are saved to the database.
		 *
		 * @since 1.0.0
		 * @param array $sanitized The sanitized items array.
		 */
		do_action( 'dsmm_after_save_menu_items', $sanitized );

		wp_send_json_success( array(
			'message' => esc_html__( 'Menu saved successfully.', 'devstack-mobile-menu' ),
			'count'   => count( $sanitized ),
		) );
	}

	/**
	 * Handle: dsmm_save_general — persist general plugin settings.
	 *
	 * @since 1.0.0
	 */
	public function handle_general(): void {
		check_ajax_referer( 'dsmm_admin_nonce', 'nonce' );
		$this->require_capability();

		$raw = isset( $_POST['settings'] ) ? (array) wp_unslash( $_POST['settings'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized field-by-field below.

		$sanitized = $this->sanitize_general_settings( $raw );

		/**
		 * Fires before general settings are saved.
		 *
		 * @since 1.0.0
		 * @param array $sanitized The sanitized general settings.
		 */
		do_action( 'dsmm_before_save_general_settings', $sanitized );

		update_option( 'dsmm_general_settings', $sanitized );

		/**
		 * Fires after general settings are saved.
		 *
		 * @since 1.0.0
		 * @param array $sanitized The sanitized general settings.
		 */
		do_action( 'dsmm_after_save_general_settings', $sanitized );

		wp_send_json_success( array( 'message' => esc_html__( 'General settings saved.', 'devstack-mobile-menu' ) ) );
	}

	/**
	 * Handle: dsmm_save_visibility — persist visibility rules.
	 *
	 * @since 1.0.0
	 */
	public function handle_visibility(): void {
		check_ajax_referer( 'dsmm_admin_nonce', 'nonce' );
		$this->require_capability();

		$raw = isset( $_POST['settings'] ) ? (array) wp_unslash( $_POST['settings'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized field-by-field below.

		$sanitized = $this->sanitize_visibility_rules( $raw );

		/**
		 * Fires before visibility rules are saved.
		 *
		 * @since 1.0.0
		 * @param array $sanitized The sanitized visibility rules.
		 */
		do_action( 'dsmm_before_save_visibility_rules', $sanitized );

		update_option( 'dsmm_visibility_rules', $sanitized );

		/**
		 * Fires after visibility rules are saved.
		 *
		 * @since 1.0.0
		 * @param array $sanitized The sanitized visibility rules.
		 */
		do_action( 'dsmm_after_save_visibility_rules', $sanitized );

		// Regenerate CSS to apply new breakpoints.
		( new \DSMobileMenu\Core\StyleGenerator() )->generate();

		wp_send_json_success( array( 'message' => esc_html__( 'Visibility settings saved.', 'devstack-mobile-menu' ) ) );
	}

	/**
	 * Handle: dsmm_save_layout — change the active layout preset.
	 *
	 * @since 1.0.0
	 */
	public function handle_layout(): void {
		check_ajax_referer( 'dsmm_admin_nonce', 'nonce' );
		$this->require_capability();

		$layout = isset( $_POST['layout'] ) ? sanitize_key( wp_unslash( $_POST['layout'] ) ) : '';

		$allowed = array( 'minimal', 'modern', 'glassmorphism', 'floating', 'center-fab', 'premium-app' );

		if ( ! in_array( $layout, $allowed, true ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Invalid layout.', 'devstack-mobile-menu' ) ), 400 );
		}

		/**
		 * Fires before the active layout is saved.
		 *
		 * @since 1.0.0
		 * @param string $layout The sanitized layout slug.
		 */
		do_action( 'dsmm_before_save_layout', $layout );

		update_option( 'dsmm_active_layout', $layout );

		/**
		 * Fires after the active layout is saved.
		 *
		 * @since 1.0.0
		 * @param string $layout The new active layout slug.
		 */
		do_action( 'dsmm_after_save_layout', $layout );

		wp_send_json_success( array(
			'message' => esc_html__( 'Layout updated.', 'devstack-mobile-menu' ),
			'layout'  => $layout,
		) );
	}

	// ---------------------------------------------------------------------------
	// Helpers
	// ---------------------------------------------------------------------------

	/**
	 * Sanitize an array of raw menu items from $_POST.
	 *
	 * @since  1.0.0
	 *
	 * @param  mixed[] $raw_items Raw items array.
	 * @return array<int, array<string, mixed>>
	 */
	public function sanitize_items( array $raw_items ): array {
		$sanitized = array();

		foreach ( $raw_items as $index => $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$sanitized[] = array(
				'id'            => sanitize_key( $item['id'] ?? ( 'dsmm_item_' . absint( $index ) ) ),
				'label'         => sanitize_text_field( $item['label'] ?? '' ),
				'url'           => esc_url_raw( $item['url'] ?? '' ),
				'url_type'      => sanitize_key( $item['url_type'] ?? 'custom' ),
				'icon_type'     => sanitize_key( $item['icon_type'] ?? 'dashicons' ),
				'icon'          => sanitize_html_class( $item['icon'] ?? '' ),
				'custom_svg'    => wp_kses( $item['custom_svg'] ?? '', $this->svg_allowed_tags() ),
				'badge'         => sanitize_text_field( $item['badge'] ?? '' ),
				'badge_dynamic' => sanitize_key( $item['badge_dynamic'] ?? '' ),
				'tooltip'       => sanitize_text_field( $item['tooltip'] ?? '' ),
				'hide_label'    => in_array( $item['hide_label'] ?? false, array( true, 1, '1', 'true' ), true ),
				'target'        => in_array( $item['target'] ?? '_self', array( '_self', '_blank' ), true ) ? $item['target'] : '_self',
				'rel'           => sanitize_text_field( $item['rel'] ?? '' ),
				'css_class'     => sanitize_html_class( $item['css_class'] ?? '' ),
				'icon_size'     => absint( $item['icon_size'] ?? 24 ),
				'font_size'     => absint( $item['font_size'] ?? 11 ),
				'padding'       => preg_match( '/^[a-zA-Z0-9\s,\-\.\%]+$/', sanitize_text_field( $item['padding'] ?? '' ) ) ? sanitize_text_field( $item['padding'] ?? '' ) : '',
				'border_radius' => preg_match( '/^[a-zA-Z0-9\s,\-\.\%]+$/', sanitize_text_field( $item['border_radius'] ?? '' ) ) ? sanitize_text_field( $item['border_radius'] ?? '' ) : '',
				'shadow'        => preg_match( '/^[a-zA-Z0-9\s,\-\.\#\(\)]+$/', sanitize_text_field( $item['shadow'] ?? '' ) ) ? sanitize_text_field( $item['shadow'] ?? '' ) : '',
				'animation'     => sanitize_key( $item['animation'] ?? 'none' ),
				'visibility'    => sanitize_key( $item['visibility'] ?? 'all' ),
				'order'         => absint( $item['order'] ?? $index ),
				'enabled'       => (bool) ( $item['enabled'] ?? true ),
			);
		}

		return $sanitized;
	}

	/**
	 * Sanitize general settings.
	 *
	 * @since  1.0.0
	 *
	 * @param  mixed[] $raw Raw settings array.
	 * @return array<string, mixed>
	 */
	public function sanitize_general_settings( array $raw ): array {
		return array(
			'enable_plugin'            => ! empty( $raw['enable_plugin'] ),
			'debug_mode'               => ! empty( $raw['debug_mode'] ),
			'delete_data_on_uninstall' => ! empty( $raw['delete_data_on_uninstall'] ),
			'enable_font_awesome'      => ! empty( $raw['enable_font_awesome'] ),
			'font_awesome_version'     => sanitize_text_field( $raw['font_awesome_version'] ?? '6' ),
		);
	}

	/**
	 * Sanitize visibility rules.
	 *
	 * @since  1.0.0
	 *
	 * @param  mixed[] $raw Raw settings array.
	 * @return array<string, mixed>
	 */
	public function sanitize_visibility_rules( array $raw ): array {
		return array(
			'hide_on_scroll'     => ! empty( $raw['hide_on_scroll'] ),
			'hide_on_desktop'    => ! empty( $raw['hide_on_desktop'] ),
			'hide_on_tablet'     => ! empty( $raw['hide_on_tablet'] ),
			'hide_on_mobile'     => ! empty( $raw['hide_on_mobile'] ),
			'show_logged_in'     => ! empty( $raw['show_logged_in'] ),
			'show_logged_out'    => ! empty( $raw['show_logged_out'] ),
			'user_roles'         => array_map( 'sanitize_text_field', (array) ( $raw['user_roles'] ?? array() ) ),
			'hide_on_pages'      => array_map( 'absint', (array) ( $raw['hide_on_pages'] ?? array() ) ),
			'show_on_404'        => ! empty( $raw['show_on_404'] ),
			'show_on_search'     => ! empty( $raw['show_on_search'] ),
			'show_on_archive'    => ! empty( $raw['show_on_archive'] ),
			'desktop_breakpoint' => absint( $raw['desktop_breakpoint'] ?? 1024 ),
			'tablet_breakpoint'  => absint( $raw['tablet_breakpoint'] ?? 768 ),
		);
	}

	/**
	 * Allowed SVG HTML tags for wp_kses sanitization.
	 *
	 * @since  1.0.0
	 * @return array<string, array<string, bool>>
	 */
	private function svg_allowed_tags(): array {
		return array(
			'svg'      => array( 'xmlns' => true, 'viewBox' => true, 'width' => true, 'height' => true, 'fill' => true, 'class' => true, 'aria-hidden' => true, 'focusable' => true, 'role' => true ),
			'path'     => array( 'd' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'fill-rule' => true, 'clip-rule' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true ),
			'circle'   => array( 'cx' => true, 'cy' => true, 'r' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true ),
			'rect'     => array( 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'ry' => true, 'fill' => true, 'stroke' => true ),
			'line'     => array( 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true, 'stroke' => true, 'stroke-width' => true ),
			'polyline' => array( 'points' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true ),
			'polygon'  => array( 'points' => true, 'fill' => true, 'stroke' => true ),
			'g'        => array( 'fill' => true, 'stroke' => true, 'transform' => true ),
			'defs'     => array(),
			'title'    => array(),
		);
	}

	/**
	 * Abort with a 403 JSON error if the current user lacks manage_options.
	 *
	 * @since 1.0.0
	 */
	private function require_capability(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Permission denied.', 'devstack-mobile-menu' ) ), 403 );
		}
	}
}

