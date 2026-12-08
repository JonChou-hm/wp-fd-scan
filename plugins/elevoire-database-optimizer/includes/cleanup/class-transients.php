<?php
/**
 * Expired transients cleanup module.
 *
 * Only removes transients whose own `_transient_timeout_*` /
 * `_site_transient_timeout_*` marker has passed. Non-expiring and
 * still-valid transients are left untouched. On multisite this cleans
 * network-wide site transients (stored in sitemeta) and, for the
 * current site's own options table, that site's regular transients only
 * — it never reaches into another site's options table.
 *
 * @package Elevoire_Database_Optimizer
 */

defined( 'ABSPATH' ) || exit;

class EDBO_Cleanup_Transients extends EDBO_Cleanup_Module {

	public function get_slug() {
		return 'transients';
	}

	public function get_label() {
		return __( 'Expired Transients', 'elevoire-database-optimizer' );
	}

	public function get_description() {
		return __( 'Removes cached transient data that has already expired according to WordPress\'s own expiration timestamps. Transients that have not expired are left untouched.', 'elevoire-database-optimizer' );
	}

	public function is_destructive() {
		return false; // Expired cache data is inherently safe/regenerable.
	}

	/**
	 * Find expired transient option names for the current site.
	 *
	 * @param int $limit
	 * @return array List of base transient names (without prefix).
	 */
	private function get_expired_site_option_names( $limit = 0 ) {
		global $wpdb;

		$now  = time();
		$like = $wpdb->esc_like( '_transient_timeout_' ) . '%';

		if ( $limit > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT option_name FROM {$wpdb->options}
					 WHERE option_name LIKE %s
					 AND option_value < %d
					 LIMIT %d",
					$like,
					$now,
					$limit
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT option_name FROM {$wpdb->options}
					 WHERE option_name LIKE %s
					 AND option_value < %d",
					$like,
					$now
				)
			);
		}

		return array_map(
			function ( $name ) {
				return str_replace( '_transient_timeout_', '', $name );
			},
			$rows
		);
	}

	/**
	 * Find expired network site-transient names (multisite only).
	 *
	 * @param int $limit
	 * @return array
	 */
	private function get_expired_network_option_names( $limit = 0 ) {
		global $wpdb;

		if ( ! is_multisite() ) {
			return array();
		}

		$now    = time();
		$like   = $wpdb->esc_like( '_site_transient_timeout_' ) . '%';
		$net_id = get_current_network_id();

		if ( $limit > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT meta_key FROM {$wpdb->sitemeta}
					 WHERE meta_key LIKE %s
					 AND meta_value < %d
					 AND site_id = %d
					 LIMIT %d",
					$like,
					$now,
					$net_id,
					$limit
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT meta_key FROM {$wpdb->sitemeta}
					 WHERE meta_key LIKE %s
					 AND meta_value < %d
					 AND site_id = %d",
					$like,
					$now,
					$net_id
				)
			);
		}

		return array_map(
			function ( $name ) {
				return str_replace( '_site_transient_timeout_', '', $name );
			},
			$rows
		);
	}

	public function scan() {
		$site_names    = $this->get_expired_site_option_names();
		$network_names = $this->get_expired_network_option_names();

		$count = count( $site_names ) + count( $network_names );

		// Transients vary widely in size; a flat conservative estimate
		// avoids an expensive per-row LENGTH() scan across two option
		// name patterns.
		$estimated_bytes = $count * 1024;

		return array(
			'count'           => $count,
			'estimated_bytes' => $estimated_bytes,
		);
	}

	/**
	 * Returns a combined, tagged list: each entry is "site:{name}" or
	 * "network:{name}" so clean_batch() knows how to remove it via the
	 * appropriate WordPress API.
	 *
	 * @param int $limit
	 * @param int $offset
	 * @return array
	 */
	public function get_batch_ids( $limit, $offset = 0 ) {
		$site_names = $this->get_expired_site_option_names( $limit );
		$ids        = array();

		foreach ( $site_names as $name ) {
			$ids[] = 'site:' . $name;
		}

		if ( count( $ids ) < $limit ) {
			$remaining      = $limit - count( $ids );
			$network_names  = $this->get_expired_network_option_names( $remaining );
			foreach ( $network_names as $name ) {
				$ids[] = 'network:' . $name;
			}
		}

		return $ids;
	}

	public function clean_batch( array $ids ) {
		$processed = 0;

		foreach ( $ids as $tagged ) {
			if ( 0 === strpos( $tagged, 'site:' ) ) {
				$name = substr( $tagged, 5 );
				// Fire core hook and clear object cache.
				delete_transient( $name );

				// Always ensure the database options (both timeout and value) are deleted.
				// This handles external object cache (Redis/Memcached) and orphaned timeouts.
				$deleted_timeout = delete_option( '_transient_timeout_' . $name );
				$deleted_option  = delete_option( '_transient_' . $name );

				if ( $deleted_timeout || $deleted_option ) {
					++$processed;
				}
			} elseif ( 0 === strpos( $tagged, 'network:' ) ) {
				$name = substr( $tagged, 8 );
				delete_site_transient( $name );

				$deleted_timeout = delete_site_option( '_site_transient_timeout_' . $name );
				$deleted_option  = delete_site_option( '_site_transient_' . $name );

				if ( $deleted_timeout || $deleted_option ) {
					++$processed;
				}
			}
		}

		return $processed;
	}
}
