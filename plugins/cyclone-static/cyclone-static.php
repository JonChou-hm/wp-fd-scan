<?php
/**
 * Plugin Name:  Cyclone Static
 * Plugin URI:   https://kryptonmediagroup.com/cyclone-static
 * Description:  Generates fully-rendered static HTML files for WordPress pages and serves them directly via Apache — bypassing PHP and the database for anonymous visitors. Integrates with W3 Total Cache and Divi/Extra. Deactivating removes the .htaccess rules and WordPress resumes normal operation.
 * Version:      1.1.40
 * Author:       Krypton Media Group
 * Author URI:   https://kryptonmediagroup.com
 * License:      GPL-2.0+
 * License URI:  https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:  cyclone-static
 * Requires PHP: 8.0
 * Requires at least: 6.0
 */

defined( 'ABSPATH' ) || exit;

// -------------------------------------------------------------------------
// Constants
// -------------------------------------------------------------------------

define( 'CYCLONE_VERSION',              '1.1.40' );
define( 'CYCLONE_PLUGIN_FILE',          __FILE__ );
define( 'CYCLONE_PLUGIN_DIR',           plugin_dir_path( __FILE__ ) );
define( 'CYCLONE_PLUGIN_URL',           plugin_dir_url( __FILE__ ) );
define( 'CYCLONE_CACHE_DEFAULT_SUBDIR', 'cyclone-static' );

// -------------------------------------------------------------------------
// Load classes
// -------------------------------------------------------------------------

$cyclone_classes = [
	'includes/class-cyclone-options.php',
	'includes/class-cyclone-stats.php',
	'includes/class-cyclone-license.php',
	'includes/class-cyclone-queue.php',
	'includes/class-cyclone-generator.php',
	'includes/class-cyclone-htaccess.php',
	'includes/class-cyclone-cron.php',
	'includes/class-cyclone-hooks.php',
];

foreach ( $cyclone_classes as $cyclone_file ) {
	require_once CYCLONE_PLUGIN_DIR . $cyclone_file;
}

if ( is_admin() ) {
	require_once CYCLONE_PLUGIN_DIR . 'admin/class-cyclone-pages-list-table.php';
	require_once CYCLONE_PLUGIN_DIR . 'admin/class-cyclone-admin.php';
}

// -------------------------------------------------------------------------
// Register WP-Cron custom interval
// Must be registered early (before cron_schedules filter is called).
// -------------------------------------------------------------------------

add_filter( 'cron_schedules', function ( array $schedules ) {
	$interval = max( 30, (int) Cyclone_Options::get( 'cron_interval', 60 ) );
	$schedules['cyclone_interval'] = [
		'interval' => $interval,
		/* translators: %d: interval in seconds */
		'display'  => sprintf( __( 'Every %d seconds (Cyclone Static)', 'cyclone-static' ), $interval ),
	];
	return $schedules;
} );

// -------------------------------------------------------------------------
// Activation — creates cache directory, installs .htaccess rules, schedules cron.
// -------------------------------------------------------------------------

register_activation_hook( __FILE__, function () {
	$cache_dir = Cyclone_Options::get_cache_dir();
	if ( ! is_dir( $cache_dir ) ) {
		wp_mkdir_p( $cache_dir );
	}
	Cyclone_Htaccess::write_cache_htaccess();
	Cyclone_Queue::create_table();
	Cyclone_Htaccess::write_rules();
	update_option( 'cyclone_htaccess_version', CYCLONE_VERSION, false );
	Cyclone_Cron::schedule();
} );

// -------------------------------------------------------------------------
// Deactivation — removes .htaccess rules so WordPress resumes normal operation.
// Reads the cache action chosen in the deactivation modal (if shown).
// -------------------------------------------------------------------------

register_deactivation_hook( __FILE__, function () {
	Cyclone_Htaccess::remove_rules();
	Cyclone_Cron::unschedule();

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- deactivation URL is nonce-protected by WordPress; this is a supplemental GET param
	$choice = isset( $_GET['cyclone_cache_action'] ) ? sanitize_key( $_GET['cyclone_cache_action'] ) : '';
	if ( in_array( $choice, [ 'keep', 'delete' ], true ) ) {
		update_option( 'cyclone_deactivation_cache_choice', $choice, false );
	}
	if ( 'delete' === $choice ) {
		Cyclone_Generator::delete_all();
	}
} );

// -------------------------------------------------------------------------
// Boot on plugins_loaded
// -------------------------------------------------------------------------

add_action( 'plugins_loaded', function () {
	Cyclone_Hooks::register();
	Cyclone_Cron::register();

	if ( is_admin() ) {
		Cyclone_Admin::init();
	}

	// Reconcile the root .htaccess block, but at most once per site per interval.
	// plugins_loaded fires on EVERY request — including every cache MISS, which boots
	// PHP (and the cron loopback generator issues bursts of them). Without this gate,
	// any site where block_exists() stays false (root .htaccess not writable, a
	// "WordPress in its own directory" path mismatch, or a concurrent truncating write
	// observed by the unlocked read in block_exists()) rewrites .htaccess on every one
	// of those requests and thrashes the disk.
	if ( ! get_transient( 'cyclone_htaccess_check' ) ) {
		set_transient( 'cyclone_htaccess_check', 1, 15 * MINUTE_IN_SECONDS );

		// Rewrite if the version stamp is stale (in-place upgrade) or the block is
		// missing entirely (e.g. .htaccess was deleted and regenerated via Permalinks).
		if ( get_option( 'cyclone_htaccess_version' ) !== CYCLONE_VERSION || ! Cyclone_Htaccess::block_exists() ) {
			// Only clear the cache-.htaccess rate-limit and stamp the version when the
			// root rules were ACTUALLY rewritten. Busting the transient unconditionally
			// let a persistently failing rewrite defeat ensure_cache_htaccess()'s own
			// 6-hour throttle, turning every request into a cache-dir re-inspection.
			if ( Cyclone_Htaccess::write_rules() ) {
				Cyclone_Htaccess::bust_cache_htaccess_transient();
				update_option( 'cyclone_htaccess_version', CYCLONE_VERSION, false );
			}
		}
	}

	// Repair the cache-directory .htaccess if a security plugin (e.g. Wordfence)
	// has replaced it with a blanket "Deny from all" or removed it entirely.
	Cyclone_Htaccess::ensure_cache_htaccess();

	// After a plugin update WordPress calls flush_rewrite_rules() which can regenerate
	// the WordPress .htaccess block and displace ours. Re-insert our block immediately
	// after the upgrader finishes so the ordering is always correct.
	add_action( 'upgrader_process_complete', function ( $upgrader, $hook_extra ) {
		if ( ( $hook_extra['action'] ?? '' ) !== 'update' ) {
			return;
		}
		if ( ( $hook_extra['type'] ?? '' ) !== 'plugin' ) {
			return;
		}
		$plugins = (array) ( $hook_extra['plugins'] ?? [ $hook_extra['plugin'] ?? '' ] );
		if ( ! in_array( plugin_basename( CYCLONE_PLUGIN_FILE ), $plugins, true ) ) {
			return;
		}
		flush_rewrite_rules();
		Cyclone_Htaccess::write_rules();
		update_option( 'cyclone_htaccess_version', CYCLONE_VERSION, false );
	}, 10, 2 );
} );
