<?php
/**
 * DS Mobile Menu — System Info Admin Page
 *
 * @package DSMobileMenu\Admin
 * @since   1.0.0
 */

declare( strict_types=1 );

namespace DSMobileMenu\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * System info page renderer.
 *
 * @package DSMobileMenu\Admin
 * @since   1.0.0
 */
class SystemInfo {

	/**
	 * Render the System Info page.
	 *
	 * @since 1.0.0
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'devstack-mobile-menu' ) );
		}

		$template = DSMM_TEMPLATES_PATH . 'admin/system-info.php';

		if ( file_exists( $template ) ) {
			$info = $this->collect();
			include $template;
		}
	}

	/**
	 * Collect environment and plugin diagnostics.
	 *
	 * @since  1.0.0
	 * @return array<string, mixed>
	 */
	public function collect(): array {
		global $wpdb;

		$theme   = wp_get_theme();
		$general = (array) get_option( 'dsmm_general_settings', array() );

		$info = array(
			'plugin_version'     => DSMM_VERSION,
			'db_version'         => (string) get_option( 'dsmm_db_version', '—' ),
			'activation_date'    => (string) get_option( 'dsmm_activation_date', '—' ),
			'wp_version'         => get_bloginfo( 'version' ),
			'php_version'        => PHP_VERSION,
			'php_memory_limit'   => ini_get( 'memory_limit' ),
			'php_max_exec'       => ini_get( 'max_execution_time' ),
			'mysql_version'      => $wpdb->db_version(),
			'server_software'    => isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '—',
			'active_theme'       => esc_html( $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ) ),
			'theme_type'         => wp_is_block_theme() ? esc_html__( 'Block Theme', 'devstack-mobile-menu' ) : esc_html__( 'Classic Theme', 'devstack-mobile-menu' ),
			'woocommerce'        => class_exists( 'WooCommerce' ) ? ( defined( 'WC_VERSION' ) ? WC_VERSION : esc_html__( 'Active (version unknown)', 'devstack-mobile-menu' ) ) : esc_html__( 'Not Active', 'devstack-mobile-menu' ),
			'multisite'          => is_multisite() ? esc_html__( 'Yes', 'devstack-mobile-menu' ) : esc_html__( 'No', 'devstack-mobile-menu' ),
			'debug_mode'         => ! empty( $general['debug_mode'] ),
			'generated_writable' => is_writable( wp_normalize_path( wp_upload_dir()['basedir'] . '/devstack-mobile-menu/' ) ), // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- Read-only diagnostic check, not a file write.
			'active_layout'      => (string) get_option( 'dsmm_active_layout', 'modern' ),
			'menu_items_count'   => count( (array) get_option( 'dsmm_menu_items', array() ) ),
			'permalink_structure' => get_option( 'permalink_structure' ) ?: esc_html__( 'Plain', 'devstack-mobile-menu' ),
			'site_url'           => get_site_url(),
			'home_url'           => get_home_url(),
			'locale'             => get_locale(),
			'rtl'                => is_rtl() ? esc_html__( 'Yes', 'devstack-mobile-menu' ) : esc_html__( 'No', 'devstack-mobile-menu' ),
			'wp_debug'           => defined( 'WP_DEBUG' ) && WP_DEBUG,
			'php_extensions'     => array(
				'mbstring' => extension_loaded( 'mbstring' ),
				'json'     => extension_loaded( 'json' ),
				'curl'     => extension_loaded( 'curl' ),
				'dom'      => extension_loaded( 'dom' ),
				'zip'      => extension_loaded( 'zip' ),
			),
		);

		/**
		 * Filter the system information data before display.
		 *
		 * @since 1.0.0
		 * @param array $info The system diagnostics data.
		 */
		return (array) apply_filters( 'dsmm_system_info_data', $info );
	}
}

