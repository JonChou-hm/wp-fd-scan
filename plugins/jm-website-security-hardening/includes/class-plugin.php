<?php
/**
 * Plugin bootstrap.
 *
 * @package Jmwsh
 * @since   1.0.0
 */

namespace Jmwsh;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers hooks for the public site and the settings screen.
 *
 * @since 1.0.0
 */
class Plugin {

	/**
	 * Wires the plugin into WordPress.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function boot(): void {
		register_activation_hook( FILE, array( Settings::class, 'activate' ) );
		register_deactivation_hook( FILE, array( Hotlink::class, 'remove_rules' ) );

		add_action( 'admin_init', array( Settings::class, 'register' ) );
		add_action( 'admin_menu', array( Admin::class, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( Admin::class, 'assets' ) );
		add_action( 'admin_notices', array( Admin::class, 'notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( FILE ), array( Admin::class, 'links' ) );

		add_action( 'update_option_' . OPTION, array( Hotlink::class, 'sync_updated' ), 10, 2 );
		add_action( 'add_option_' . OPTION, array( Hotlink::class, 'sync_added' ), 10, 2 );
		add_action( 'admin_init', array( Hotlink::class, 'maybe_refresh_rules' ), 20 );
		add_action( 'jmwsh_restore_batch', array( Hotlink::class, 'cron_restore_batch' ) );
		Hotlink::register();

		add_filter( 'wp_headers', array( Headers::class, 'filter_wp_headers' ) );
		add_action( 'login_init', array( Headers::class, 'emit' ) );
		add_action( 'admin_init', array( Headers::class, 'emit_admin' ) );
		add_filter( 'rest_pre_serve_request', array( Headers::class, 'on_rest' ) );

		add_action( 'init', array( Hotlink::class, 'guard_request' ) );
		add_action( 'rest_api_init', array( Reports::class, 'register_route' ) );
		add_action( 'admin_post_jmwsh_clear_reports', array( Reports::class, 'clear' ) );
		if ( htaccess_debug_enabled() ) {
			add_action( 'admin_post_jmwsh_htaccess_debug', array( Admin::class, 'handle_htaccess_debug' ) );
		}
		add_action( 'wp_ajax_jmwsh_scan_queue', array( Scan::class, 'queue' ) );
		add_action( 'wp_ajax_jmwsh_scan_log', array( Scan::class, 'log' ) );
		add_action( 'wp_ajax_jmwsh_scan_stop', array( Scan::class, 'stop' ) );
		Scan::prepare_visit();
	}
}
