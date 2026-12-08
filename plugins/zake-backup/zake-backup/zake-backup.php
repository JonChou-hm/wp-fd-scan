<?php
/**
 * Plugin Name:       Zake Backup
 * Plugin URI:        https://www.zake.pro/demo-zake-backup-pro/
 * Description:       Back up your entire WordPress site (files + database) in one click. ZIP + SQL export, downloadable locally.
 * Version:           1.0.5
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Zake
 * Author URI:        https://zake.pro
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       zake-backup
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Zake_Plugin_Editions', false ) ) {
	require_once __DIR__ . '/includes/class-zake-plugin-editions.php';
}
if ( ! Zake_Plugin_Editions::register( 'backup', 'lite', __FILE__, defined( 'ZAKE_BACKUP_FILE' ), null, array( 'zake_backup_scheduled_run', 'zake_pro_license_check' ) ) ) {
	return;
}

if ( ! defined( 'ZAKE_BACKUP_VERSION' ) ) {
	define( 'ZAKE_BACKUP_VERSION', '1.0.5' );
}
if ( ! defined( 'ZAKE_BACKUP_FILE' ) ) {
	define( 'ZAKE_BACKUP_FILE', __FILE__ );
}
if ( ! defined( 'ZAKE_BACKUP_DIR' ) ) {
	define( 'ZAKE_BACKUP_DIR', plugin_dir_path( __FILE__ ) );
}
if ( ! defined( 'ZAKE_BACKUP_URL' ) ) {
	define( 'ZAKE_BACKUP_URL', plugin_dir_url( __FILE__ ) );
}

if ( ! class_exists( 'Zake_Backup_Core' ) ) {
	require_once ZAKE_BACKUP_DIR . 'includes/class-zake-backup-core.php';
}
if ( ! class_exists( 'Zake_Backup_Admin' ) ) {
	require_once ZAKE_BACKUP_DIR . 'includes/class-zake-backup-admin.php';
}

function zake_backup_init() {
	load_plugin_textdomain( 'zake-backup', false, dirname( plugin_basename( ZAKE_BACKUP_FILE ) ) . '/languages' );
	new Zake_Backup_Admin();
}
add_action( 'plugins_loaded', 'zake_backup_init' );

add_filter( 'plugin_row_meta', function( $links, $file ) {
	if ( $file === plugin_basename( __FILE__ ) ) {
		$links[] = '<a href="https://www.zake.pro/support/" target="_blank" rel="noopener">Support</a>';
	}
	return $links;
}, 10, 2 );
