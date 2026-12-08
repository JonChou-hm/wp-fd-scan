<?php
/**
 * Plugin-owned access log.
 *
 * @package NeutropeWPAgentBridge
 */

defined( 'ABSPATH' ) || exit;

/**
 * Persist and prune sanitized access logs.
 */
final class NWAB_Logger {

	/**
	 * Append a sanitized entry to the plugin-owned access log.
	 *
	 * @param WP_REST_Request $request Current REST request.
	 * @param int             $status HTTP response status.
	 * @param array           $context Request timing and sanitized authentication metadata.
	 *
	 * @return void No return value.
	 */
	public function write( WP_REST_Request $request, int $status, array $context ): bool {
		global $wpdb;
		$method = strtoupper( $request->get_method() );
		$method = in_array( $method, array( 'GET', 'HEAD', 'OPTIONS', 'POST', 'PUT', 'PATCH', 'DELETE' ), true ) ? $method : 'OTHER';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Append-only private log; identifiers and values are prepared, with no cached query results to invalidate.
		return false !== $wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (created_at, token_id, method, route, status, result, ip_hash, user_agent, duration_ms, page_id) VALUES (%s, NULLIF(%s, %s), %s, %s, %d, %s, %s, %s, %d, %d)',
				$wpdb->prefix . 'nwab_access_log',
				gmdate( 'Y-m-d H:i:s' ),
				$context['token_id'] ?? '',
				'',
				$method,
				NWAB_Sanitizer::log_route( $request->get_route() ),
				$status,
				$context['result'],
				NWAB_Sanitizer::client_ip_hash(),
				NWAB_Sanitizer::user_agent(),
				min( 4294967295, max( 0, (int) round( ( microtime( true ) - $context['started'] ) * 1000 ) ) ),
				(int) ( $context['page_id'] ?? 0 )
			)
		);
	}

	/**
	 * Read the latest fifty private access rows.
	 *
	 * @return array Requested records or metadata.
	 */
	public function recent(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin screen requires the latest private access entries.
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT created_at, token_id, method, route, status, result, page_id FROM %i ORDER BY id DESC LIMIT %d', $wpdb->prefix . 'nwab_access_log', 50 ), ARRAY_A );
	}

	/**
	 * Remove expired rows and retain at most ten thousand.
	 *
	 * @return void No return value.
	 */
	public function prune(): void {
		global $wpdb;
		$table = $wpdb->prefix . 'nwab_access_log';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Delete only expired rows in the plugin-owned log.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', $table, gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ) ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Find the retention boundary without loading the log into memory.
		$boundary = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i ORDER BY id DESC LIMIT %d OFFSET %d', $table, 1, 9999 ) );
		if ( null !== $boundary ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Enforce the plugin's maximum retained row count at daily pruning.
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id < %d', $table, (int) $boundary ) );
		}
	}
}
