<?php
/**
 * Limy Agent Analytics — Uninstall.
 *
 * Delegates to Core so cleanup logic lives with the code that created the data.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

require_once plugin_dir_path( __FILE__ ) . 'includes/bootstrap.php';
LimyAnalytics\Core::on_uninstall();
