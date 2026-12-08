<?php
/**
 * Plugin Name: Cron Zombies
 * Description: Manage, delete, and run WordPress cron jobs. Includes bulk deletion.
 * Version: 1.0.2
 * Author: Noah Stewart
 * Text Domain: cron-zombies
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 7.2
 * License: GPLv2 or later
 *
 * @package CronZombies
 */

namespace CronZombies;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const VERSION = '1.0.2';

// Load dependencies.
if ( is_admin() ) {
	require_once plugin_dir_path( __FILE__ ) . 'includes/class-cron-list-table.php';
}
require_once plugin_dir_path( __FILE__ ) . 'includes/class-cron-manager.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-cron-zombies-admin.php';

// Initialize plugin.
add_action(
	'plugins_loaded',
	function () {
		Cron_Zombies_Admin::init();
	}
);
