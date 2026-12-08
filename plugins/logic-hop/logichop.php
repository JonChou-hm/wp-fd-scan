<?php
declare(strict_types=1);
/**
 * Plugin Name: Logic Hop - Content Personalization for WordPress- CMP Connector
 * Plugin URI:	https://logichop.com
 * Description: Dynamic content personalization for WordPress. Easily create powerful personalized experiences in minutes. Create dynamic content for Elementor, Divi, Beaver Builder or Gutenberg. match segments you already built with your favorite CMS.
 * Version:		3.9.2
 * Author:		Logic Hop
 * Author URI:	https://logichop.com/
 * License:     GPL-2.0+
 * License URI: http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain: logichop
 * Domain Path: includes/languages
 *
 * Logic Hop is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 2 of the License, or
 * any later version.
 *
 * Logic Hop is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 */
CONST Version ="3.9.2";
if (!defined('LOGICHOP_VERSION')) {
    define('LOGICHOP_VERSION', Version);
}

if (!defined('ABSPATH')) { header('location: /'); die; }
/*
if ( ! function_exists('write_log')) {
    function write_log ( $log )  {
        //error_log(wp_debug_backtrace_summary( ));
        if ( is_array( $log ) || is_object( $log ) ) {
            error_log( print_r( $log, true ) );
        } else {
            error_log( $log );
        }
    }
}*/
function logichop_activate(): void {
	update_option('logichop_activated', true);
	require_once plugin_dir_path(__FILE__) . 'includes/activate.php';
	LogicHop_Activate::activate();
}

function logichop_deactivate(): void {
	require_once plugin_dir_path(__FILE__) . 'includes/deactivate.php';
	LogicHop_Deactivate::deactivate();

    if ( ! class_exists( 'LogicHop_LS_Setup' ) ) {
        require_once('includes/setup.php');
    }

	LogicHop_LS_Setup::deactivate();

	require_once plugin_dir_path(__FILE__) . 'includes/Measurement.php';
	LogicHop_Measurement::getInstance()->measure( "installation", "deactivate",false);

}
function logichop_uninstall(): void {

	require_once plugin_dir_path(__FILE__) . 'includes/Measurement.php';
	LogicHop_Measurement::getInstance()->measure( "installation", "uninstall",false);

    if (function_exists('is_multisite') && is_multisite()) {
        if (is_super_admin() === false) {
            return;
        }
        $blogs = get_sites();
        foreach ($blogs as $blog) {
            switch_to_blog( (int) $blog['blog_id'] );
            logichop_delete_plugin();
            restore_current_blog();
        }
    } else {
        if (!current_user_can( 'activate_plugins' )) {
            return;
        }
        logichop_delete_plugin();
    }
}

function logichop_delete_plugin(): void {
	delete_transient('logichop');
	$options = [
		'logichop-settings',
		'logichop_trial',
		'logichop_checkcount',
		'logichop_instance',
		'logichop-settings',
		'logichop_expiration_lastseen',
		'logichop_data',
		'logichop_local_storage',
		'logichop_version',
		'logichop_checkcount'
	];
	
	if ($options) {
		foreach ($options as $option) {
			delete_option($option);
		}
	}
	
	$postTypes = [
		'logichop-conditions' => ['type' => 'logichop-conditions'],
		'logichop-logicblocks' => ['type' => 'logichop-logicblocks'],
		'logichop-logic-bars' => ['type' => 'logichop-logic-bars'],
		'logichop-goals' => ['type' => 'logichop-goals', 'tax' => 'logichop_goal_group'],
		'logichop-redirects' => ['type' => 'logichop-redirects']
	];
	foreach ($postTypes as $postType) {
		$pts = get_posts(array('numberposts' => -1, 'post_type' => $postType['type']));
		if ($pts) {
            foreach ($pts as $post) {
			    wp_delete_post($post->ID, true);
		    }
        }
		unregister_post_type( $postType['type'] );
		if ( isset($postType['tax'])  ) {
				unregister_taxonomy_for_object_type( $postType['tax'], $postType['type'] );
		}
	}
	global $wpdb;
	$sql = sprintf( 'DROP TABLE IF EXISTS %slogichop_local_storage', $wpdb->prefix );
	$wpdb->query( $sql );
	delete_option( 'logichop_local_storage' );
	if ( wp_next_scheduled( 'logichop_local_delete_storage' ) ) {
		wp_clear_scheduled_hook( 'logichop_local_delete_storage' );
	}
}

register_activation_hook(__FILE__, 'logichop_activate');
register_deactivation_hook(__FILE__, 'logichop_deactivate');
register_uninstall_hook(__FILE__, 'logichop_uninstall');

function check_version(): void {
	$version = get_option('logichop_version');
	if (!$version) {
		update_option('logichop_version', Version);
		// No Version it might be an update or an install
		require_once plugin_dir_path(__FILE__) . 'includes/Measurement.php';
		LogicHop_Measurement::getInstance()->measure("installation", "new", true);
	} else {
		if (Version !== get_option('logichop_version')) {
			update_option('logichop_version', Version);
			require_once plugin_dir_path(__FILE__) . 'includes/Measurement.php';
			LogicHop_Measurement::getInstance()->measure("installation", "update", true);
		}
	}
}

add_action('plugins_loaded', 'check_version');


require plugin_dir_path(__FILE__) . 'includes/LogicHop.php';

function logichop_load(): bool {
	$action = $_REQUEST['action'] ?? '';

	if (
		(isset($_GET['action']) && in_array($action, [
			'fetch-list', 'wp-compression-test', 'imgedit-preview', 'oembed-cache',
			'autocomplete-user', 'dashboard-widgets', 'logged-in', 'rest-nonce'
		], true)) ||
		(isset($_POST['action']) && in_array($action, [
			'fetch-list', 'wp-compression-test', 'imgedit-preview', 'oembed-cache',
			'autocomplete-user', 'dashboard-widgets', 'logged-in', 'rest-nonce'
		], true))
	) {
		return false; // WP ADMIN AJAX CORE REQUEST
	}

	if (
		(defined('REST_REQUEST') && REST_REQUEST) ||
		(isset($_SERVER['REQUEST_URI']) && strpos($_SERVER['REQUEST_URI'], 'wp-json') !== false) ||
		(isset($_SERVER['REQUEST_URI']) && strpos($_SERVER['REQUEST_URI'], 'wp-cron.php') !== false) ||
		(isset($_GET['doing_wp_cron']))
	) {
		return false; // WP REST API REQUEST or WP CRON JOB
	}

	return true;
}
function logichop_init(): ?LogicHop {
    $logichop = new LogicHop(plugin_basename(__FILE__));
    $logichop->init();
    do_action('logichop_after_plugin_init', $logichop);

    if (is_admin() && get_option('logichop_activated')) {
        delete_option('logichop_activated');
        require_once plugin_dir_path(__FILE__) . 'includes/Measurement.php';
        LogicHop_Measurement::getInstance()->measure("installation", "active", true);
    }

    if (!class_exists('LogicHop_LS_Setup')) {
        require_once('includes/setup.php');
    }

    LogicHop_LS_Setup::disable();

    if ($logichop->logic->data_plan()) {
        return $logichop;
    }

    LogicHop_LS_Setup::activate($logichop->get_version());
    if (!class_exists('LogicHop_LocalStorage')) {
        require_once('includes/local_storage.php');
    }
    $localstorage = new LogicHop_LocalStorage($logichop->get_version());

    return $logichop;
}

if (logichop_load()) {
    $logichop = logichop_init();
}

