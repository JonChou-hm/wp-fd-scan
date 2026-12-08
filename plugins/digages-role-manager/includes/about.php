<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Role Manager admin page slugs.
 *
 * @return string[]
 */
function digages_rm_admin_pages() {
	return array( 'digages-role-manager', 'digages-rm-roles', 'digages-rm-edit-role', 'digages-rm-audit-log', 'digages-rm-role-templates', 'digages-rm-settings', 'digages-rm-about' );
}

/**
 * Callback for the Help Center submenu page.
 */
function digages_role_manager_help_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Permission denied.', 'digages-role-manager' ), '', array( 'response' => 403 ) );
	}

	$digages_rm_page_title = __( 'Help Center', 'digages-role-manager' );
	include plugin_dir_path( __FILE__ ) . 'header2.php';
	echo '<div class="wrap">';
	include plugin_dir_path( __FILE__ ) . 'about1.php';
	include plugin_dir_path( __FILE__ ) . 'fetch.php';
	echo '</div>';
}

/**
 * Check whether a plugin from the bundled DDI catalog is installed.
 *
 * @param string $plugin_path Plugin basename from fetch.json.
 * @return bool
 */
function digages_role_manager_is_plugin_installed( $plugin_path ) {
	if ( empty( $plugin_path ) ) {
		return false;
	}

	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}

	return array_key_exists( $plugin_path, get_plugins() );
}
