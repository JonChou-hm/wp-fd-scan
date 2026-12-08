<?php

/**
 * Plugin Name:       Fluentor
 * Plugin URI:        https://fluentor.thebrandplace.com/
 * Description:       AI translation and multilingual content management for Elementor-powered WordPress sites.
 * Version:           1.1.3
 * Author:            tresv
 * Author URI:        https://profiles.wordpress.org/tresv/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       fluentor
 * Domain Path:       /languages
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Elementor tested up to: 4.2
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
define( 'FLUENTOR_PLUGIN_MODE', 'fluentor' );
define( 'FLUENTOR_VERSION', '1.1.3' );
define( 'FLUENTOR_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'FLUENTOR_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'FLUENTOR_PLUGIN_FILE', __FILE__ );
define( 'FLUENTOR_TEXT_DOMAIN', 'fluentor' );
// File system protection: 0=off, 1=warn+redirect (default), 2=block
if ( !defined( 'FLUENTOR_FS_PROTECT' ) ) {
    define( 'FLUENTOR_FS_PROTECT', 1 );
}
// Max backups per PO file (default 5)
if ( !defined( 'FLUENTOR_BACKUP_COUNT' ) ) {
    define( 'FLUENTOR_BACKUP_COUNT', 5 );
}
require_once FLUENTOR_PLUGIN_DIR . 'includes/plugin-context.php';
require_once FLUENTOR_PLUGIN_DIR . 'includes/freemius-bridge.php';
require_once FLUENTOR_PLUGIN_DIR . 'includes/admin-plugin-links.php';
require_once FLUENTOR_PLUGIN_DIR . 'includes/i18n.php';
require_once FLUENTOR_PLUGIN_DIR . 'includes/activation.php';
require_once FLUENTOR_PLUGIN_DIR . 'includes/functions.php';
require_once FLUENTOR_PLUGIN_DIR . 'includes/polylang-bridge.php';
require_once FLUENTOR_PLUGIN_DIR . 'includes/multilingual.php';
require_once FLUENTOR_PLUGIN_DIR . 'includes/language-switcher.php';
require_once FLUENTOR_PLUGIN_DIR . 'includes/translation-providers.php';
require_once FLUENTOR_PLUGIN_DIR . 'includes/translation-admin.php';
require_once FLUENTOR_PLUGIN_DIR . 'includes/translation-files.php';
add_action( 'init', 'fluentor_load_textdomain' );
add_action( 'plugins_loaded', 'fluentor_maybe_migrate_hide_default_language_setting', 5 );
register_activation_hook( FLUENTOR_PLUGIN_FILE, 'fluentor_activate_fluentor' );
register_deactivation_hook( FLUENTOR_PLUGIN_FILE, 'fluentor_deactivate_fluentor' );
add_action( 'admin_init', 'fluentor_handle_backup_download' );
