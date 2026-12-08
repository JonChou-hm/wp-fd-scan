<?php
/**
 * Plugin Name:       Baken
 * Description:       Find what makes AI assistants retell your articles wrong: past events, stale "details will follow", names spelled in different ways, broken links. Plus AI traffic, crawler control and llms.txt.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Baken
 * Author URI:        https://profiles.wordpress.org/dimaxk/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       baken
 *
 * @package Baken
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'BAKEN_VERSION', '1.0.0' );
define( 'BAKEN_FILE', __FILE__ );
define( 'BAKEN_DIR', plugin_dir_path( __FILE__ ) );
define( 'BAKEN_URL', plugin_dir_url( __FILE__ ) );
define( 'BAKEN_DB_VERSION', '5' );

require_once BAKEN_DIR . 'includes/class-baken-settings.php';
require_once BAKEN_DIR . 'includes/class-baken-bots.php';
require_once BAKEN_DIR . 'includes/class-baken-markdown.php';
require_once BAKEN_DIR . 'includes/class-baken-llms.php';
require_once BAKEN_DIR . 'includes/class-baken-robots.php';
require_once BAKEN_DIR . 'includes/class-baken-schema.php';
require_once BAKEN_DIR . 'includes/class-baken-logger.php';
require_once BAKEN_DIR . 'includes/class-baken-sources.php';
require_once BAKEN_DIR . 'includes/class-baken-referrals.php';
require_once BAKEN_DIR . 'includes/class-baken-watchdog.php';

if ( is_admin() ) {
	require_once BAKEN_DIR . 'includes/class-baken-admin.php';
}

/**
 * Boot the plugin.
 */
function baken_init() {
	BAKEN_LLMS::init();
	BAKEN_Robots::init();
	BAKEN_Schema::init();
	BAKEN_Logger::init();
	BAKEN_Referrals::init();
	BAKEN_Watchdog::init();

	if ( is_admin() ) {
		BAKEN_Admin::init();
	}
}
add_action( 'plugins_loaded', 'baken_init' );

/**
 * Activation: create tables, register rewrite rules, schedule cleanup.
 */
function baken_activate() {
	BAKEN_Logger::install();
	BAKEN_LLMS::add_rewrite_rules();
	flush_rewrite_rules();

	if ( ! wp_next_scheduled( 'baken_daily_cleanup' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'baken_daily_cleanup' );
	}
}
register_activation_hook( __FILE__, 'baken_activate' );

/**
 * Deactivation: remove rewrite rules and scheduled events. Data is kept.
 */
function baken_deactivate() {
	wp_clear_scheduled_hook( 'baken_daily_cleanup' );
	wp_clear_scheduled_hook( 'baken_rebuild_llms' );
	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'baken_deactivate' );
