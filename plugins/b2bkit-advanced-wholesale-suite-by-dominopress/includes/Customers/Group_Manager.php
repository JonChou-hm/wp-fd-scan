<?php
/**
 * Group Manager
 *
 * @package B2BKit\Customers
 */

namespace B2BKit\Customers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Group_Manager {

	/**
	 * Initialize hooks.
	 */
	public function init() {
		// Admin menus are now centralized in includes/Admin/Settings.php
	}

	/**
	 * Register the Customer Groups submenu.
	 */
	public function register_menu() {
		add_submenu_page(
			'b2bkit-dashboard',
			__( 'Customer Groups', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
			__( 'Customer Groups', 'b2bkit-advanced-wholesale-suite-by-dominopress' ),
			'manage_options',
			'b2bkit-groups',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Render the Customer Groups page.
	 */
	public function render_page() {
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Customer Groups', 'b2bkit-advanced-wholesale-suite-by-dominopress' ); ?></h1>
			<a href="#" class="page-title-action"><?php esc_html_e( 'Add New', 'b2bkit-advanced-wholesale-suite-by-dominopress' ); ?></a>
			<hr class="wp-header-end">
			
			<p><?php esc_html_e( 'Manage customer groups here. (CRUD Interface placeholder)', 'b2bkit-advanced-wholesale-suite-by-dominopress' ); ?></p>
		</div>
		<?php
	}
}
