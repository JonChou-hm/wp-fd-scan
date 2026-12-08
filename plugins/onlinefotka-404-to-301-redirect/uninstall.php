<?php
// Uninstall hook is called only by WordPress when the plugin is deleted via the admin.
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once plugin_dir_path( __FILE__ ) . 'includes/class-of4301-installer.php';
OF4301_Installer::uninstall();
