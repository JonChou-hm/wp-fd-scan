<?php
/**
 * Activity Logger
 *
 * Records plugin events for the Activity Log feature.
 * Storage: custom DB table with 30-day retention.
 *
 * @package Neuroon_Search
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
	exit;
}

class Neuroon_Activity_Logger {

	const TABLE_NAME = 'neuroon_activity_log';

	/**
	 * Valid event types
	 */
	const EVENT_TYPES = array(
		'sync_started',
		'sync_completed',
		'sync_failed',
		'sync_batch',
		'config_changed',
		'plugin_activated',
		'plugin_deactivated',
		'key_verified',
		'key_disconnected',
		'key_unreadable',
		'conversion_tracked',
		'conversion_failed',
		'conversion_rejected',
		'index_reconciled',
		'remote_index_audited',
	);

	/**
	 * Valid event levels
	 */
	const EVENT_LEVELS = array( 'info', 'success', 'warning', 'error' );

	/**
	 * Log an event to the activity log table.
	 *
	 * @param string $event_type One of the EVENT_TYPES constants.
	 * @param string $message    Human-readable message.
	 * @param array  $context    Optional JSON-serializable metadata.
	 * @param string $level      One of: info, success, warning, error.
	 */
	/**
	 * Defensive redactor — strip any secret-bearing keys from the
	 * `$context` payload before it's persisted as JSON. Keys are matched
	 * case-insensitively against a regex (api_key, apikey, secret,
	 * token, password, x-shop-api-key). Walks nested arrays. The value
	 * itself is never inspected — only the key name.
	 *
	 * Today's call sites do NOT pass secrets in `$context`, but
	 * defending here means a future contributor adding a log entry with
	 * `array( 'request' => $req )` (where $req may contain headers)
	 * cannot accidentally leak credentials to the admin Activity Log.
	 *
	 * Public so the unit test can exercise it directly.
	 *
	 * @param mixed $value Either an array (walked recursively) or a
	 *                     scalar (returned unchanged).
	 * @return mixed       Same shape as $value with secret keys
	 *                     replaced by the string "[REDACTED]".
	 */
	public static function redact_secrets( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		$pattern = '/^(?:x-)?(?:shop[-_])?(api[-_]?key|apikey|secret|token|password|auth(?:orization)?)$/i';
		$out = array();
		foreach ( $value as $k => $v ) {
			if ( is_string( $k ) && preg_match( $pattern, $k ) ) {
				$out[ $k ] = '[REDACTED]';
				continue;
			}
			$out[ $k ] = is_array( $v ) ? self::redact_secrets( $v ) : $v;
		}
		return $out;
	}

	public static function log( $event_type, $message, $context = array(), $level = 'info' ) {
		global $wpdb;

		$table = $wpdb->prefix . self::TABLE_NAME;

		// Validate level
		if ( ! in_array( $level, self::EVENT_LEVELS, true ) ) {
			$level = 'info';
		}

		// Silently bail if table does not exist (avoid fatal during activation)
		if ( ! self::table_exists() ) {
			return;
		}

		// Defense-in-depth: scrub any secret-bearing keys before
		// persisting the JSON payload.
		$context = self::redact_secrets( $context );

		// Cap the serialised context size at 4 KB. A larger payload
		// risks bloating the table and breaking the Activity Log page
		// render (which decodes JSON for every row). When the limit is
		// crossed, replace the context with a stub that records the
		// original size + the truncated start of the JSON for triage.
		$json = ! empty( $context ) ? wp_json_encode( $context ) : null;
		if ( $json !== null && strlen( $json ) > 4096 ) {
			$json = wp_json_encode( array(
				'_truncated'   => true,
				'_original_size' => strlen( $json ),
				'_preview'     => substr( $json, 0, 2048 ),
			) );
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$table,
			array(
				'event_type'  => sanitize_key( $event_type ),
				'event_level' => $level,
				'message'     => sanitize_text_field( $message ),
				'context'     => $json,
				'created_at'  => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%s', '%s', '%s' )
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery
	}

	/**
	 * Get paginated log entries with optional filters.
	 *
	 * @param array $args {
	 *     Optional. Query arguments.
	 *
	 *     @type string $event_type Filter by event type.
	 *     @type string $level      Filter by event level.
	 *     @type string $date_from  Start date (Y-m-d).
	 *     @type string $date_to    End date (Y-m-d).
	 *     @type int    $per_page   Entries per page. Default 50.
	 *     @type int    $offset     Offset for pagination. Default 0.
	 * }
	 * @return array { entries: array, total: int }
	 */
	public static function get_entries( $args = array() ) {
		global $wpdb;

		$defaults = array(
			'event_type' => '',
			'level'      => '',
			'date_from'  => '',
			'date_to'    => '',
			'per_page'   => 50,
			'offset'     => 0,
		);

		$args  = wp_parse_args( $args, $defaults );
		$table = $wpdb->prefix . self::TABLE_NAME;

		$where  = array( '1=1' );
		$values = array();

		if ( ! empty( $args['event_type'] ) ) {
			$where[]  = 'event_type = %s';
			$values[] = sanitize_key( $args['event_type'] );
		}

		if ( ! empty( $args['level'] ) ) {
			$where[]  = 'event_level = %s';
			$values[] = sanitize_key( $args['level'] );
		}

		if ( ! empty( $args['date_from'] ) ) {
			$where[]  = 'created_at >= %s';
			$values[] = sanitize_text_field( $args['date_from'] ) . ' 00:00:00';
		}

		if ( ! empty( $args['date_to'] ) ) {
			$where[]  = 'created_at <= %s';
			$values[] = sanitize_text_field( $args['date_to'] ) . ' 23:59:59';
		}

		$where_sql = implode( ' AND ', $where );

		// Count total matching
		$count_sql = "SELECT COUNT(*) FROM {$wpdb->prefix}neuroon_activity_log WHERE {$where_sql}";
		if ( ! empty( $values ) ) {
			// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
			$total = (int) $wpdb->get_var( $wpdb->prepare( $count_sql, $values ) );
			// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
		} else {
			// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
			$total = (int) $wpdb->get_var( $count_sql );
			// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
		}

		// Fetch entries
		$per_page = max( 1, min( 200, (int) $args['per_page'] ) );
		$offset   = max( 0, (int) $args['offset'] );

		$query_values   = $values;
		$query_values[] = $per_page;
		$query_values[] = $offset;

		$entries_sql = "SELECT * FROM {$wpdb->prefix}neuroon_activity_log WHERE {$where_sql} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d";

		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
		$entries = $wpdb->get_results( $wpdb->prepare( $entries_sql, $query_values ) );
		// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared

		return array(
			'entries' => $entries ? $entries : array(),
			'total'   => $total,
		);
	}

	/**
	 * Delete entries older than N days.
	 *
	 * @param int $days Number of days to keep. Default 30.
	 * @return int Number of deleted rows.
	 */
	public static function prune( $days = 30 ) {
		global $wpdb;

		$table    = $wpdb->prefix . self::TABLE_NAME;
		$days     = max( 1, (int) $days );
		$cutoff   = gmdate( 'Y-m-d H:i:s', strtotime( "-{$days} days" ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$deleted = $wpdb->query(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal admin operation, table from prefix
			$wpdb->prepare( "DELETE FROM {$wpdb->prefix}neuroon_activity_log WHERE created_at < %s", $cutoff )
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

		return (int) $deleted;
	}

	/**
	 * Create the activity_log table using dbDelta.
	 */
	public static function create_table() {
		global $wpdb;

		$table           = $wpdb->prefix . self::TABLE_NAME;
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$wpdb->prefix}neuroon_activity_log (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			event_type VARCHAR(30) NOT NULL,
			event_level VARCHAR(10) NOT NULL DEFAULT 'info',
			message TEXT NOT NULL,
			context TEXT NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			KEY event_type (event_type),
			KEY event_level (event_level),
			KEY created_at (created_at)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	/**
	 * Check if the activity log table exists.
	 *
	 * @return bool
	 */
	public static function table_exists() {
		global $wpdb;

		$table = $wpdb->prefix . self::TABLE_NAME;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->get_var(
			$wpdb->prepare( 'SHOW TABLES LIKE %s', $table )
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

		return $result === $table;
	}

	/**
	 * Get Lucide icon name for an event type.
	 *
	 * @param string $event_type The event type.
	 * @return string Lucide icon name.
	 */
	public static function get_event_icon( $event_type ) {
		$icons = array(
			'sync_started'       => 'play',
			'sync_completed'     => 'check-circle',
			'sync_failed'        => 'x-circle',
			'sync_batch'         => 'package',
			'config_changed'     => 'settings',
			'drift_detected'     => 'alert-triangle',
			'drift_resolved'     => 'check-circle-2',
			'autosync_run'       => 'refresh-cw',
			'autosync_skipped'   => 'skip-forward',
			'api_error'          => 'cloud-off',
			'rate_limited'       => 'clock',
			'widget_updated'     => 'palette',
			'plugin_activated'   => 'power',
			'plugin_deactivated' => 'power-off',
			'key_verified'       => 'key',
			'key_disconnected'   => 'unlink',
			'key_unreadable'     => 'lock',
			'conversion_tracked' => 'shopping-cart',
			'conversion_failed'  => 'shopping-cart',
			'conversion_rejected' => 'shopping-cart',
		);

		return isset( $icons[ $event_type ] ) ? $icons[ $event_type ] : 'activity';
	}

	/**
	 * Get CSS class for an event level.
	 *
	 * @param string $level The event level.
	 * @return string CSS class name.
	 */
	public static function get_level_class( $level ) {
		$classes = array(
			'info'    => 'is-info',
			'success' => 'is-success',
			'warning' => 'is-warning',
			'error'   => 'is-error',
		);

		return isset( $classes[ $level ] ) ? $classes[ $level ] : 'is-info';
	}

	/**
	 * Get human-readable label for an event type.
	 *
	 * @param string $event_type The event type.
	 * @return string Translated label.
	 */
	public static function get_event_label( $event_type ) {
		$labels = array(
			'sync_started'       => __( 'Sync Started', 'neuroon-search' ),
			'sync_completed'     => __( 'Sync Completed', 'neuroon-search' ),
			'sync_failed'        => __( 'Sync Failed', 'neuroon-search' ),
			'sync_batch'         => __( 'Sync Batch', 'neuroon-search' ),
			'config_changed'     => __( 'Config Changed', 'neuroon-search' ),
			'drift_detected'     => __( 'Drift Detected', 'neuroon-search' ),
			'drift_resolved'     => __( 'Drift Resolved', 'neuroon-search' ),
			'autosync_run'       => __( 'Auto-sync Run', 'neuroon-search' ),
			'autosync_skipped'   => __( 'Auto-sync Skipped', 'neuroon-search' ),
			'api_error'          => __( 'API Error', 'neuroon-search' ),
			'rate_limited'       => __( 'Rate Limited', 'neuroon-search' ),
			'widget_updated'     => __( 'Widget Updated', 'neuroon-search' ),
			'plugin_activated'   => __( 'Plugin Activated', 'neuroon-search' ),
			'plugin_deactivated' => __( 'Plugin Deactivated', 'neuroon-search' ),
			'key_verified'       => __( 'Key Verified', 'neuroon-search' ),
			'key_disconnected'   => __( 'Key Disconnected', 'neuroon-search' ),
			'key_unreadable'     => __( 'Key Unreadable', 'neuroon-search' ),
			'conversion_tracked' => __( 'Conversion Tracked', 'neuroon-search' ),
			'conversion_failed'  => __( 'Conversion Failed', 'neuroon-search' ),
			'conversion_rejected' => __( 'Conversion rejected', 'neuroon-search' ),
			'index_reconciled'   => __( 'Index Reconciled', 'neuroon-search' ),
			'remote_index_audited' => __( 'Remote Index Audited', 'neuroon-search' ),
		);

		return isset( $labels[ $event_type ] ) ? $labels[ $event_type ] : $event_type;
	}
}
