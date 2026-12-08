<?php
/**
 * Plugin Name:       FocusWeb AI Visibility
 * Plugin URI:        https://www.focusweb.co.il/ai-visibility/
 * Description:       AI SEO & GEO toolkit: llms.txt, schema & AI bot analytics — see which AI systems (ChatGPT, Gemini, Perplexity, Claude) read and cite your site.
 * Version:           1.6.2
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            FocusWeb
 * Author URI:        https://www.focusweb.co.il/?lang=en
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       focusweb-ai-visibility
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'FOCUAIVI_VERSION', '1.6.2' );
define( 'FOCUAIVI_DB_VERSION', '4' );
define( 'FOCUAIVI_PLUGIN_FILE', __FILE__ );
define( 'FOCUAIVI_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'FOCUAIVI_FREE_LOG_RETENTION_DAYS', 7 ); // Pro: unlimited history.

require_once FOCUAIVI_PLUGIN_DIR . 'includes/class-aiv-i18n.php';
require_once FOCUAIVI_PLUGIN_DIR . 'includes/class-aiv-mode.php';
require_once FOCUAIVI_PLUGIN_DIR . 'includes/class-aiv-llms-txt.php';
require_once FOCUAIVI_PLUGIN_DIR . 'includes/class-aiv-schema.php';
require_once FOCUAIVI_PLUGIN_DIR . 'includes/class-aiv-schema-check.php';
require_once FOCUAIVI_PLUGIN_DIR . 'includes/class-aiv-schema-faq.php';
require_once FOCUAIVI_PLUGIN_DIR . 'includes/class-aiv-seo-sync.php';
require_once FOCUAIVI_PLUGIN_DIR . 'includes/class-aiv-schema-scan.php';
require_once FOCUAIVI_PLUGIN_DIR . 'includes/class-aiv-schema-editor.php';
require_once FOCUAIVI_PLUGIN_DIR . 'includes/class-aiv-rest.php';
require_once FOCUAIVI_PLUGIN_DIR . 'includes/class-aiv-agent-log.php';
require_once FOCUAIVI_PLUGIN_DIR . 'includes/class-aiv-raw-log.php';
require_once FOCUAIVI_PLUGIN_DIR . 'includes/class-aiv-insights.php';
require_once FOCUAIVI_PLUGIN_DIR . 'includes/class-aiv-ga.php';
require_once FOCUAIVI_PLUGIN_DIR . 'includes/class-aiv-content-signals.php';
require_once FOCUAIVI_PLUGIN_DIR . 'includes/class-aiv-mcp.php';
require_once FOCUAIVI_PLUGIN_DIR . 'includes/class-aiv-review-notice.php';
require_once FOCUAIVI_PLUGIN_DIR . 'includes/class-aiv-admin-widgets.php';
require_once FOCUAIVI_PLUGIN_DIR . 'includes/class-aiv-admin-status.php';
require_once FOCUAIVI_PLUGIN_DIR . 'includes/class-aiv-admin.php';

/**
 * Create/upgrade the agent log table (dbDelta adds missing columns on upgrade).
 */
function focuaivi_create_log_table() {
	global $wpdb;

	$table           = $wpdb->prefix . 'focuaivi_agent_log';
	$charset_collate = $wpdb->get_charset_collate();

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	$sql = "CREATE TABLE {$table} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		event VARCHAR(16) NOT NULL DEFAULT 'page',
		bot VARCHAR(64) NOT NULL,
		request_uri VARCHAR(2048) NOT NULL DEFAULT '',
		query VARCHAR(512) NOT NULL DEFAULT '',
		visited_at DATETIME NOT NULL,
		PRIMARY KEY  (id),
		KEY event (event),
		KEY bot (bot),
		KEY visited_at (visited_at)
	) {$charset_collate};";

	dbDelta( $sql );

	update_option( 'focuaivi_db_version', FOCUAIVI_DB_VERSION );
}

/**
 * Create/upgrade the raw bot access-log table (broader crawler capture for
 * export as a Combined Log Format file — see FOCUAIVI_Raw_Log).
 */
function focuaivi_create_raw_log_table() {
	global $wpdb;

	$table           = $wpdb->prefix . 'focuaivi_raw_bot_log';
	$charset_collate = $wpdb->get_charset_collate();

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	$sql = "CREATE TABLE {$table} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		ip VARCHAR(45) NOT NULL DEFAULT '',
		bot VARCHAR(64) NOT NULL DEFAULT '',
		method VARCHAR(8) NOT NULL DEFAULT 'GET',
		request_uri VARCHAR(2048) NOT NULL DEFAULT '',
		protocol VARCHAR(16) NOT NULL DEFAULT 'HTTP/1.1',
		status SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
		referrer VARCHAR(2048) NOT NULL DEFAULT '',
		user_agent VARCHAR(512) NOT NULL DEFAULT '',
		logged_at DATETIME NOT NULL,
		PRIMARY KEY  (id),
		KEY bot (bot),
		KEY logged_at (logged_at)
	) {$charset_collate};";

	dbDelta( $sql );
}

/**
 * Activation: create the log tables, register rewrite, schedule cleanup.
 */
function focuaivi_activate() {
	focuaivi_create_log_table();
	focuaivi_create_raw_log_table();

	FOCUAIVI_Llms_Txt::add_rewrite_rule();
	flush_rewrite_rules();

	if ( ! wp_next_scheduled( 'focuaivi_daily_cleanup' ) ) {
		wp_schedule_event( time(), 'daily', 'focuaivi_daily_cleanup' );
	}
}
register_activation_hook( __FILE__, 'focuaivi_activate' );

/**
 * One-time migration from the old "aiv" prefix (pre-release versions up to
 * 0.7.x) to the "focuaivi" prefix required by the WordPress.org plugin
 * review. Every option, post-meta key, and the analytics table name changed,
 * so without this, anyone upgrading from an "aiv"-prefixed install loses
 * their settings, per-post schema overrides, and bot-visit history.
 */
function focuaivi_migrate_legacy_aiv_data() {
	if ( get_option( 'focuaivi_migrated_from_aiv' ) ) {
		return;
	}

	global $wpdb;

	// Settings + diagnostic snapshots: copy across only if not already set.
	$option_map = array(
		'aiv_settings'      => 'focuaivi_settings',
		'aiv_sample_last'   => 'focuaivi_sample_last',
		'aiv_selftest_last' => 'focuaivi_selftest_last',
		'aiv_selftest_log'  => 'focuaivi_selftest_log',
	);
	foreach ( $option_map as $old_key => $new_key ) {
		$old_value = get_option( $old_key, null );
		if ( null !== $old_value && false === get_option( $new_key, false ) ) {
			update_option( $new_key, $old_value );
		}
		delete_option( $old_key );
	}
	delete_option( 'aiv_db_version' );

	// Per-post custom schema overrides: rename the meta keys in place.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time migration of the plugin's own meta keys.
	$wpdb->query( "UPDATE {$wpdb->postmeta} SET meta_key = '_focuaivi_schema_mode' WHERE meta_key = '_aiv_schema_mode'" );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time migration of the plugin's own meta keys.
	$wpdb->query( "UPDATE {$wpdb->postmeta} SET meta_key = '_focuaivi_schema_json' WHERE meta_key = '_aiv_schema_json'" );

	// Analytics history table: rename if the new table doesn't exist yet,
	// otherwise copy the old rows across (the new table may already hold
	// rows logged since an earlier, still-broken 0.8.x install) then drop it.
	$old_table = esc_sql( $wpdb->prefix . 'aiv_agent_log' );
	$new_table = esc_sql( $wpdb->prefix . 'focuaivi_agent_log' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time existence check on the plugin's own table.
	$old_exists = (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $old_table ) );
	if ( $old_exists ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time existence check on the plugin's own table.
		$new_exists = (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $new_table ) );
		if ( ! $new_exists ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- one-time rename of the plugin's own table; identifiers can't be bound via $wpdb->prepare(), and both names are already esc_sql()'d above.
			$wpdb->query( "RENAME TABLE {$old_table} TO {$new_table}" );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- one-time migration copy into the plugin's own table; identifiers can't be bound via $wpdb->prepare(), and both names are already esc_sql()'d above.
			$wpdb->query( "INSERT INTO {$new_table} (event, bot, request_uri, query, visited_at) SELECT event, bot, request_uri, query, visited_at FROM {$old_table}" );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- one-time cleanup of the now-migrated legacy table; identifier can't be bound via $wpdb->prepare(), and it's already esc_sql()'d above.
			$wpdb->query( "DROP TABLE {$old_table}" );
		}
	}

	update_option( 'focuaivi_migrated_from_aiv', true );
}
add_action( 'plugins_loaded', 'focuaivi_migrate_legacy_aiv_data', 4 );

/**
 * Self-healing DB upgrade: when the plugin is updated by file replacement
 * (no activation hook fires), bring the table schema up to date.
 */
function focuaivi_maybe_upgrade() {
	$installed = get_option( 'focuaivi_db_version' );
	if ( FOCUAIVI_DB_VERSION !== $installed ) {
		focuaivi_create_log_table();
		focuaivi_create_raw_log_table();

		// DB version 4: REST/MCP API calls used to be logged as AI-bot page
		// visits. They are no longer counted, so drop the rows already written.
		if ( false !== $installed && version_compare( (string) $installed, '4', '<' ) ) {
			global $wpdb;
			$table = esc_sql( $wpdb->prefix . 'focuaivi_agent_log' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- one-time cleanup of the plugin's own analytics table.
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE event = 'page' AND ( request_uri LIKE %s OR request_uri LIKE %s )", '%' . $wpdb->esc_like( '/wp-json/' ) . '%', '%' . $wpdb->esc_like( 'rest_route=' ) . '%' ) );
		}
	}
}
add_action( 'plugins_loaded', 'focuaivi_maybe_upgrade', 5 );

/**
 * Deactivation: unschedule cron, flush rewrites.
 */
function focuaivi_deactivate() {
	wp_clear_scheduled_hook( 'focuaivi_daily_cleanup' );
	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'focuaivi_deactivate' );

/**
 * Boot the plugin.
 */
function focuaivi_init() {
	FOCUAIVI_I18n::init();
	FOCUAIVI_Llms_Txt::init();
	FOCUAIVI_Schema::init();
	FOCUAIVI_Rest::init();
	FOCUAIVI_Agent_Log::init();
	FOCUAIVI_Raw_Log::init();
	FOCUAIVI_GA::init();
	FOCUAIVI_Content_Signals::init();
	FOCUAIVI_MCP::init();

	if ( is_admin() ) {
		FOCUAIVI_Admin::init();
		FOCUAIVI_Review_Notice::init();
		FOCUAIVI_Schema_Editor::init();
		FOCUAIVI_Schema_Check::init();
		FOCUAIVI_Schema_Faq::init();
		FOCUAIVI_Schema_Scan::init();
	}
}
add_action( 'plugins_loaded', 'focuaivi_init' );

/**
 * Free tier keeps a rolling window of agent-visit history.
 */
function focuaivi_daily_cleanup_handler() {
	global $wpdb;
	$table  = esc_sql( $wpdb->prefix . 'focuaivi_agent_log' );
	$cutoff = gmdate( 'Y-m-d H:i:s', time() - FOCUAIVI_FREE_LOG_RETENTION_DAYS * DAY_IN_SECONDS );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- scheduled purge of the plugin's own analytics table; caching is not applicable to DELETE.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE visited_at < %s", $cutoff ) );

	FOCUAIVI_Raw_Log::cleanup();
}
add_action( 'focuaivi_daily_cleanup', 'focuaivi_daily_cleanup_handler' );

/**
 * URL of the Pro upgrade page. Filterable for white-label use.
 *
 * @return string
 */
function focuaivi_pro_url() {
	return apply_filters( 'focuaivi_pro_url', 'https://focusweb.co.il/ai-visibility-pro' );
}
