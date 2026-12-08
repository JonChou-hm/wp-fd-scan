<?php
/**
 * Plugin Name: Multixor – Multisite Sync & Manager
 * Description: Manage content copying, full-site cloning, one-way synchronization and logs across a WordPress Multisite network.
 * Version: 1.2.1
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Author: TheLeoPress
 * Author URI: https://theleopress.com/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Network: true
 * Text Domain: multixor-multisite-sync
 */
if ( ! defined( 'ABSPATH' ) ) exit;

define( 'MULTIXOR_VERSION', '1.2.1' );
define( 'MULTIXOR_FILE', __FILE__ );
define( 'MULTIXOR_DIR', plugin_dir_path( __FILE__ ) );
define( 'MULTIXOR_URL', plugin_dir_url( __FILE__ ) );

require_once MULTIXOR_DIR . 'includes/class-multixor-storage.php';
require_once MULTIXOR_DIR . 'includes/class-multixor-logger.php';
require_once MULTIXOR_DIR . 'includes/class-multixor-media.php';
require_once MULTIXOR_DIR . 'includes/class-multixor-copier.php';
require_once MULTIXOR_DIR . 'includes/class-multixor-verifier.php';
require_once MULTIXOR_DIR . 'includes/class-multixor-preflight.php';
require_once MULTIXOR_DIR . 'includes/class-multixor-site-cloner.php';
require_once MULTIXOR_DIR . 'includes/class-multixor-sync.php';
require_once MULTIXOR_DIR . 'includes/class-multixor-background.php';
require_once MULTIXOR_DIR . 'includes/class-multixor-full-site-background.php';
require_once MULTIXOR_DIR . 'includes/class-multixor-admin.php';

register_deactivation_hook( __FILE__, array( 'Multixor_Sync', 'deactivate' ) );
register_deactivation_hook( __FILE__, array( 'Multixor_Background', 'deactivate' ) );
register_deactivation_hook( __FILE__, array( 'Multixor_Full_Site_Background', 'deactivate' ) );



/**
 * Migrate legacy settings from pre-directory builds.
 */
function multixor_migrate_legacy_options() {
    if ( ! is_multisite() ) {
        return;
    }

    $map = array(
        'ncc_db_version'      => 'multixor_db_version',
        'ncc_background_jobs' => 'multixor_background_jobs',
        'ncc_full_site_jobs'  => 'multixor_full_site_jobs',
        'ncc_copy_log'        => 'multixor_copy_log',
        'ncc_sync_settings'   => 'multixor_sync_settings',
    );

    foreach ( $map as $old_key => $new_key ) {
        $old_value = get_site_option( $old_key, null );
        $new_value = get_site_option( $new_key, null );

        if ( null !== $old_value && null === $new_value ) {
            update_site_option( $new_key, $old_value );
        }
    }
}
add_action( 'admin_init', 'multixor_migrate_legacy_options' );

/**
 * Activate cleanly on both single-site and Multisite WordPress.
 */
function multixor_activate() {
    Multixor_Logger::activate();

    if ( ! is_multisite() ) {
        return;
    }

    Multixor_Storage::install();
    Multixor_Sync::activate();
}
register_activation_hook( __FILE__, 'multixor_activate' );

/**
 * Bootstrap network features only when Multisite is available.
 */
function multixor_plugins_loaded() {
    if ( ! is_multisite() ) {
        if ( is_admin() ) {
            add_action( 'admin_notices', array( 'Multixor_Logger', 'single_site_notice' ) );
        }
        return;
    }

    delete_option( 'multixor_requires_multisite_notice' );

    Multixor_Storage::maybe_install();
    Multixor_Media::init();
    Multixor_Sync::init();
    Multixor_Background::init();
    Multixor_Full_Site_Background::init();

    if ( is_admin() ) {
        Multixor_Admin::init();
    }
}
add_action( 'plugins_loaded', 'multixor_plugins_loaded' );
