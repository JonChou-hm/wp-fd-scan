<?php
/**
 * Plugin Name: Clientleaf Guided Tasks
 * Description: Record a real WordPress workflow and guide clients through it in their own dashboard.
 * Version: 1.7.10
 * Author: Vex Media Ltd
 * License: GPL-2.0-or-later
 * Text Domain: guided-tasks
 * Requires at least: 7.1
 * Requires PHP: 8.1
 *
 * @package GuidedTasks
 */

defined( 'ABSPATH' ) || exit;
define( 'GUIDED_TASKS_VERSION', '1.7.10' );
define( 'GUIDED_TASKS_FILE', __FILE__ );
foreach ( array( 'storage', 'privacy', 'images', 'schema', 'guides', 'runs', 'rest', 'admin', 'checkout' ) as $guided_tasks_module ) {
	require_once __DIR__ . '/includes/' . $guided_tasks_module . '.php';
}
add_action( 'init', 'VexMedia\GuidedTasks\migrate_storage', 1 );
add_action( 'init', 'VexMedia\GuidedTasks\register_content' );
add_action( 'admin_notices', 'VexMedia\GuidedTasks\pro_upgrade_notice' );
add_action( 'rest_api_init', 'VexMedia\GuidedTasks\register_api' );
add_action( 'admin_bar_menu', 'VexMedia\GuidedTasks\recorder_toolbar', 95 );
add_action( 'wp_dashboard_setup', 'VexMedia\GuidedTasks\dashboard_setup' );
add_action( 'admin_menu', 'VexMedia\GuidedTasks\menu' );
add_action( 'wp_enqueue_scripts', 'VexMedia\GuidedTasks\assets' );
add_action( 'admin_enqueue_scripts', 'VexMedia\GuidedTasks\assets' );
add_action( 'wp_after_insert_post', 'VexMedia\GuidedTasks\observe_post', 100, 3 );
add_action( 'created_term', 'VexMedia\GuidedTasks\observe_term', 20, 3 );
add_action( 'edited_term', 'VexMedia\GuidedTasks\observe_term', 20, 3 );
add_action( 'add_attachment', 'VexMedia\GuidedTasks\observe_attachment' );
add_action( 'guided_tasks_cleanup', 'VexMedia\GuidedTasks\cleanup' );
add_action(
	'init',
	static function () {
		if ( ! wp_next_scheduled( 'guided_tasks_cleanup' ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', 'guided_tasks_cleanup' );
		}
	}
);
register_deactivation_hook(
	__FILE__,
	static function () {
		wp_clear_scheduled_hook( 'guided_tasks_cleanup' );
	}
);
