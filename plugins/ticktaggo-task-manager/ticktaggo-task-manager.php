<?php
/**
 * Plugin Name: TickTagGO Task Manager
 * Description: Personal task management in the WordPress dashboard, with encrypted file import and export.
 * Version: 1.2.1
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * Author: skymiis
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: ticktaggo-task-manager
 * Domain Path: /languages
 */

defined( 'ABSPATH' ) || exit;
define( 'TICKTAGGO_TM_VERSION', '1.2.1' );
define( 'TICKTAGGO_TM_FILE', __FILE__ );
require_once __DIR__ . '/includes/class-ticktaggo-tm-schema.php';
require_once __DIR__ . '/includes/class-ticktaggo-tm-plugin.php';
register_activation_hook( __FILE__, array( 'TickTagGO_TM_Plugin', 'install' ) );
TickTagGO_TM_Plugin::boot();
