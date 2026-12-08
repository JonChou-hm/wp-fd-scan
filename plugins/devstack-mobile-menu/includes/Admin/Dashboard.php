<?php
/**
 * DS Mobile Menu — Dashboard Page
 *
 * @package DSMobileMenu\Admin
 * @since   1.0.0
 */

declare( strict_types=1 );

namespace DSMobileMenu\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Dashboard overview page renderer.
 *
 * @package DSMobileMenu\Admin
 * @since   1.0.0
 */
class Dashboard {

	/**
	 * Render the dashboard page.
	 *
	 * @since 1.0.0
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'devstack-mobile-menu' ) );
		}

		$template = DSMM_TEMPLATES_PATH . 'admin/dashboard.php';

		if ( file_exists( $template ) ) {
			$stats = $this->get_stats();
			include $template;
		}
	}

	/**
	 * Collect overview statistics for the dashboard.
	 *
	 * @since  1.0.0
	 * @return array<string, mixed>
	 */
	private function get_stats(): array {
		$items   = (array) get_option( 'dsmm_menu_items', array() );
		$enabled = array_filter( $items, static fn( array $i ): bool => ! empty( $i['enabled'] ) );
		$general = (array) get_option( 'dsmm_general_settings', array() );

		$stats = array(
			'total_items'     => count( $items ),
			'enabled_items'   => count( $enabled ),
			'active_layout'   => get_option( 'dsmm_active_layout', 'modern' ),
			'plugin_enabled'  => ! isset( $general['enable_plugin'] ) || $general['enable_plugin'],
			'woo_active'      => class_exists( 'WooCommerce' ),
			'plugin_version'  => DSMM_VERSION,
			'activation_date' => (string) get_option( 'dsmm_activation_date', '—' ),
		);

		/**
		 * Filter the dashboard statistics array.
		 *
		 * @since 1.0.0
		 * @param array $stats The dashboard stats.
		 */
		return (array) apply_filters( 'dsmm_dashboard_stats', $stats );
	}
}

