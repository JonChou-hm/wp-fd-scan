<?php
/**
 * DS Mobile Menu — Visibility Settings Admin Page
 *
 * @package DSMobileMenu\Admin
 * @since   1.0.0
 */

declare( strict_types=1 );

namespace DSMobileMenu\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Visibility settings page renderer.
 *
 * @package DSMobileMenu\Admin
 * @since   1.0.0
 */
class VisibilitySettings {

	/**
	 * Render the Visibility Settings page.
	 *
	 * @since 1.0.0
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'devstack-mobile-menu' ) );
		}

		$template = DSMM_TEMPLATES_PATH . 'admin/visibility.php';

		if ( file_exists( $template ) ) {
			$visibility_rules = (array) get_option( 'dsmm_visibility_rules', array() );
			$all_pages        = get_pages( array( 'post_status' => 'publish', 'sort_column' => 'post_title' ) );
			$all_roles        = wp_roles()->get_names();
			include $template;
		}
	}
}

