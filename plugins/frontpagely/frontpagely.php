<?php
/**
 * Plugin Name:       Frontpagely
 * Plugin URI:        https://frontpagely.com
 * Description:        On-site fulfillment surface for Frontpagely: publishes generated articles via a hardened SiteAdapter REST contract, applies reversible SEO edits (llms.txt, sitemap, redirects, meta/schema), and surfaces your SeenRate inside wp-admin.
 * Version:           1.4.4
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            Parameter LLC
 * Author URI:        https://parameterllc.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       frontpagely
 *
 * @package Frontpagely
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// ---------------------------------------------------------------------------
// Constants
// ---------------------------------------------------------------------------

define( 'FRONTPAGELY_VERSION', '1.4.4' );
define( 'FRONTPAGELY_PLUGIN_FILE', __FILE__ );
define( 'FRONTPAGELY_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'FRONTPAGELY_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'FRONTPAGELY_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

/** REST namespace for the SiteAdapter contract (§4). */
define( 'FRONTPAGELY_REST_NS', 'frontpagely/v1' );

/** Single options blob (§2). */
define( 'FRONTPAGELY_OPT', 'frontpagely_settings' );

/** Dedicated capability bound to adapter actions (§3) — never a WP user session. */
define( 'FRONTPAGELY_CAP', 'frontpagely_adapter' );

/** Idempotency replay TTL (§8) — 24h. */
define( 'FRONTPAGELY_IDEM_TTL', DAY_IN_SECONDS );

/** DB schema version, bumped when table DDL changes. */
define( 'FRONTPAGELY_DB_VERSION', '2' );
define( 'FRONTPAGELY_DB_OPT', 'frontpagely_db_version' );

// Post meta keys (all namespaced `_frontpagely_*`, protected). ---------------------
define( 'FRONTPAGELY_META_MANAGED', '_frontpagely_managed' );        // 1 when Frontpagely owns the post.
define( 'FRONTPAGELY_META_REVISION', '_frontpagely_revision_id' );   // current ETag / revision_id.
define( 'FRONTPAGELY_META_REVISION_AT', '_frontpagely_revision_at' ); // gmt unix ts of last generator write.
define( 'FRONTPAGELY_META_LAST_EDITOR', '_frontpagely_last_editor' ); // 'generator' | 'operator'.
define( 'FRONTPAGELY_META_PRIMARY_KW', '_frontpagely_primary_keyword' );
define( 'FRONTPAGELY_META_TITLE', '_frontpagely_title' );
define( 'FRONTPAGELY_META_META_DESC', '_frontpagely_meta_description' );
define( 'FRONTPAGELY_META_CANONICAL', '_frontpagely_canonical_url' );
define( 'FRONTPAGELY_META_SCHEMA', '_frontpagely_schema_jsonld' );
define( 'FRONTPAGELY_META_SCHEMA_TYPE', '_frontpagely_schema_type' );
define( 'FRONTPAGELY_META_ALT', '_frontpagely_alt' );
define( 'FRONTPAGELY_META_OG_TITLE', '_frontpagely_og_title' );
define( 'FRONTPAGELY_META_OG_DESC', '_frontpagely_og_description' );
define( 'FRONTPAGELY_META_TARGETED', '_frontpagely_remediation_targeted' );

/**
 * Fully-qualified custom table name.
 *
 * @param string $name Bare table name (idempotency|redirects|log).
 * @return string
 */
function frontpagely_table( $name ) {
	global $wpdb;
	return $wpdb->prefix . 'frontpagely_' . $name;
}

// ---------------------------------------------------------------------------
// Autoload
// ---------------------------------------------------------------------------

require_once FRONTPAGELY_PLUGIN_DIR . 'includes/class-fp-logger.php';
require_once FRONTPAGELY_PLUGIN_DIR . 'includes/class-fp-settings.php';
require_once FRONTPAGELY_PLUGIN_DIR . 'includes/class-fp-auth.php';
require_once FRONTPAGELY_PLUGIN_DIR . 'includes/class-fp-markdown.php';
require_once FRONTPAGELY_PLUGIN_DIR . 'includes/class-fp-content.php';
require_once FRONTPAGELY_PLUGIN_DIR . 'includes/class-fp-seo.php';
require_once FRONTPAGELY_PLUGIN_DIR . 'includes/class-fp-remediation.php';
require_once FRONTPAGELY_PLUGIN_DIR . 'includes/class-fp-metrics.php';
require_once FRONTPAGELY_PLUGIN_DIR . 'includes/class-fp-connect.php';
require_once FRONTPAGELY_PLUGIN_DIR . 'includes/class-fp-rest-adapter.php';

// ---------------------------------------------------------------------------
// Upgrade from 1.3.x (stored data used a short `fp_` prefix before 1.4.0)
// ---------------------------------------------------------------------------

/**
 * One-time move of data saved by plugin versions up to 1.3.2 to the
 * `frontpagely_` names: settings, tables, post meta, capability and cron.
 * Runs before install() so the renamed tables are kept, not recreated empty.
 * Safe to call on every request: it returns at once when there is nothing to move.
 */
function frontpagely_migrate_legacy_names() {
	if ( false !== get_option( FRONTPAGELY_DB_OPT ) ) {
		return; // Already on the new names (or a fresh install that ran activation).
	}
	$legacy_settings = get_option( 'fp_settings' );
	if ( false === $legacy_settings ) {
		return; // Fresh install: nothing to move.
	}
	global $wpdb;

	if ( false === get_option( FRONTPAGELY_OPT ) ) {
		update_option( FRONTPAGELY_OPT, $legacy_settings );
	}
	$legacy_last_seen = get_option( 'fp_last_seen' );
	if ( false !== $legacy_last_seen ) {
		update_option( FRONTPAGELY_Settings::LAST_SEEN_OPT, $legacy_last_seen );
	}

	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
	foreach ( array( 'idempotency', 'redirects', 'log', 'apply_log' ) as $frontpagely_name ) {
		$old_table = $wpdb->prefix . 'fp_' . $frontpagely_name;
		$new_table = frontpagely_table( $frontpagely_name );
		$has_old   = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $old_table ) ) );
		$has_new   = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $new_table ) ) );
		if ( $has_old && ! $has_new ) {
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i RENAME TO %i', $old_table, $new_table ) );
		}
	}
	$wpdb->query(
		$wpdb->prepare(
			'UPDATE %i SET meta_key = CONCAT( %s, SUBSTRING( meta_key, 5 ) ) WHERE meta_key LIKE %s',
			$wpdb->postmeta,
			'_frontpagely_',
			$wpdb->esc_like( '_fp_' ) . '%'
		)
	);
	// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
	wp_cache_flush_group( 'post_meta' );

	$role = get_role( 'administrator' );
	if ( $role ) {
		$role->remove_cap( 'fp_adapter' );
		$role->add_cap( FRONTPAGELY_CAP );
	}
	wp_clear_scheduled_hook( 'fp_idem_gc' );
	delete_metadata( 'user', 0, 'fp_connect_pending', '', true );
	delete_transient( 'fp_metrics_snapshots' );
	delete_transient( 'fp_metrics_status' );
	delete_option( 'fp_settings' );
	delete_option( 'fp_last_seen' );
	delete_option( 'fp_db_version' );
}

// ---------------------------------------------------------------------------
// Activation / deactivation
// ---------------------------------------------------------------------------

/**
 * Create custom tables, seed defaults, grant the adapter capability, flush rewrites.
 */
function frontpagely_activate() {
	frontpagely_migrate_legacy_names();
	FRONTPAGELY_Auth::install();
	FRONTPAGELY_SEO::install();
	FRONTPAGELY_Logger::install();
	FRONTPAGELY_Remediation::install();

	// Seed the options blob with everything OFF until the admin opts in (§10).
	$existing = get_option( FRONTPAGELY_OPT );
	if ( ! is_array( $existing ) ) {
		add_option( FRONTPAGELY_OPT, FRONTPAGELY_Settings::defaults() );
	}

	// Grant the dedicated capability to admins (the REST layer still verifies the
	// Bearer key independently — the cap gates the wp-admin surface, §3/§8).
	$role = get_role( 'administrator' );
	if ( $role && ! $role->has_cap( FRONTPAGELY_CAP ) ) {
		$role->add_cap( FRONTPAGELY_CAP );
	}

	update_option( FRONTPAGELY_DB_OPT, FRONTPAGELY_DB_VERSION );

	// llms.txt / IndexNow key file / redirect routes rely on rewrite tags.
	FRONTPAGELY_SEO::register_rewrites();
	flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'frontpagely_activate' );

/**
 * Best-effort cleanup on deactivate — flush rewrites, drop scheduled events.
 * Never drops tables or content (that is an explicit uninstall opt-in, §9).
 */
function frontpagely_deactivate() {
	flush_rewrite_rules();
	wp_clear_scheduled_hook( 'frontpagely_idem_gc' );
}
register_deactivation_hook( __FILE__, 'frontpagely_deactivate' );

// ---------------------------------------------------------------------------
// Boot
// ---------------------------------------------------------------------------

/**
 * Wire up runtime hooks after all plugins are loaded so SEO-plugin detection
 * (Yoast / Rank Math) is reliable.
 */
function frontpagely_boot() {
	// Translations load automatically from translate.wordpress.org (WP 4.6+);
	// no load_plugin_textdomain() call is needed for a WordPress.org-hosted plugin.

	// Move data saved under the pre-1.4.0 names, then run a lightweight
	// migration if the DB schema version drifted.
	frontpagely_migrate_legacy_names();
	if ( get_option( FRONTPAGELY_DB_OPT ) !== FRONTPAGELY_DB_VERSION ) {
		FRONTPAGELY_Auth::install();
		FRONTPAGELY_SEO::install();
		FRONTPAGELY_Logger::install();
		FRONTPAGELY_Remediation::install();
		update_option( FRONTPAGELY_DB_OPT, FRONTPAGELY_DB_VERSION );
	}

	FRONTPAGELY_Content::init();
	FRONTPAGELY_SEO::init();
	FRONTPAGELY_Settings::init();
	FRONTPAGELY_Metrics::init();
	FRONTPAGELY_Connect::init();
	FRONTPAGELY_Remediation::init();

	add_action( 'rest_api_init', array( 'FRONTPAGELY_Rest_Adapter', 'register' ) );
	add_action( 'rest_api_init', array( 'FRONTPAGELY_Connect', 'register_routes' ) );
	add_filter( 'rest_post_dispatch', array( 'FRONTPAGELY_Rest_Adapter', 'no_store' ), 10, 3 );

	// Daily GC for expired idempotency rows.
	if ( ! wp_next_scheduled( 'frontpagely_idem_gc' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'frontpagely_idem_gc' );
	}
	add_action( 'frontpagely_idem_gc', array( 'FRONTPAGELY_Auth', 'gc_idempotency' ) );
}
add_action( 'plugins_loaded', 'frontpagely_boot' );

