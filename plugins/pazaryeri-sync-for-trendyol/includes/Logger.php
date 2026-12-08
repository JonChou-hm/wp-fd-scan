<?php
namespace WooTrendyolSync;

/** Logs to a custom table (shown in the admin "Logs" tab) and to WC_Logger (source: trendyol-sync). */
class Logger {
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'tysync_logs';
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			'CREATE TABLE ' . self::table() . " (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			created_at DATETIME NOT NULL,
			level VARCHAR(10) NOT NULL,
			context VARCHAR(40) NOT NULL,
			message TEXT NOT NULL,
			PRIMARY KEY  (id),
			KEY created_at (created_at)
		) $charset;"
		);
	}

	public static function log( $level, $context, $message ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Plugin's own log table.
		$wpdb->insert(
			self::table(),
			array(
				'created_at' => current_time( 'mysql', true ),
				'level'      => $level,
				'context'    => $context,
				'message'    => $message,
			)
		);
		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->log( $level, "[$context] $message", array( 'source' => 'trendyol-sync' ) );
		}
	}

	public static function info( $ctx, $msg ) {
		self::log( 'info', $ctx, $msg ); }
	public static function error( $ctx, $msg ) {
		self::log( 'error', $ctx, $msg ); }

	public static function recent( $limit = 200 ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin's own log table, always fresh.
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d', self::table(), $limit ) );
	}

	/** Keep 30 days. */
	public static function prune() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin's own log table.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', self::table(), gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ) ) );
	}
}
