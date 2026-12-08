<?php
/**
 * Plugin Name:       Versionsafe – Code Scanner for PHP Upgrades
 * Description:       Find out whether your plugins and themes will break before your host upgrades PHP. Scans for code removed or deprecated in PHP 8.0–8.6.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            TrendPilot
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       versionsafe-code-scanner-for-php-upgrades
 *
 * @package Versionsafe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'VERSIONSAFE_VERSION', '1.0.0' );
define( 'VERSIONSAFE_FILE', __FILE__ );
define( 'VERSIONSAFE_DIR', plugin_dir_path( __FILE__ ) );

require_once VERSIONSAFE_DIR . 'includes/class-scanner.php';
require_once VERSIONSAFE_DIR . 'includes/class-job.php';
require_once VERSIONSAFE_DIR . 'includes/class-plugin.php';

Versionsafe\Plugin::instance()->hooks();
