<?php
/**
 * Runs when the plugin is deleted from the Plugins screen.
 *
 * @package YeappLogin
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once plugin_dir_path( __FILE__ ) . 'includes/class-yeapplogin-login.php';

// Remove the lockout counters (transients) and both the current and the legacy option.
Yeapplogin_Login::clear_all_lockouts();
delete_option( 'yeapplogin_settings' );
delete_option( 'cld_settings' );
