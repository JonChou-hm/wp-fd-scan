<?php
/**
 * DS Mobile Menu — Import & Export Admin Page
 *
 * @package DSMobileMenu\Admin
 * @since   1.0.0
 */

declare( strict_types=1 );

namespace DSMobileMenu\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Import & Export page renderer.
 *
 * @package DSMobileMenu\Admin
 * @since   1.0.0
 */
class ImportExport {

	/**
	 * Render the Import & Export page.
	 *
	 * @since 1.0.0
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'devstack-mobile-menu' ) );
		}

		$template = DSMM_TEMPLATES_PATH . 'admin/import-export.php';

		if ( file_exists( $template ) ) {
			include $template;
		}
	}
}

