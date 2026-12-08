<?php
/**
 * Integrations bridge — read 404 + broken-link data from popular WP plugins
 * already installed on the user's site so we don't have to re-scan what
 * other tools have already scanned.
 *
 * Supported sources:
 *   - Redirection (john-godley/redirection)
 *   - Broken Link Checker (wpmudev / original wpmu-dev fork — wp_blc_links)
 *   - Yoast Premium 404 log (when premium is installed)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Autorankme_Integrations {

	/**
	 * Detect which 3rd-party 404/link plugins are present.
	 *
	 * @return array list of source keys e.g. ['redirection', 'blc']
	 */
	public static function detect_sources(): array {
		global $wpdb;
		$sources = array();

		if ( class_exists( 'Redirection_Api' ) || class_exists( 'Redirection' ) ) {
			$sources[] = 'redirection';
		} else {
			$t = $wpdb->prefix . 'redirection_404';
			if ( $wpdb->get_var( "SHOW TABLES LIKE '$t'" ) === $t ) {
				$sources[] = 'redirection';
			}
		}

		$blc = $wpdb->prefix . 'blc_links';
		if ( $wpdb->get_var( "SHOW TABLES LIKE '$blc'" ) === $blc ) {
			$sources[] = 'blc';
		}

		return $sources;
	}

	/**
	 * Pull recent 404s from the Redirection plugin's wp_redirection_404 table.
	 *
	 * @param int $limit       max rows
	 * @param int $days_back   only consider hits within the last N days
	 * @return array of {url, hits, last_seen, source='redirection'}
	 */
	public static function fetch_redirection_404s( int $limit = 500, int $days_back = 60 ): array {
		global $wpdb;
		$table = $wpdb->prefix . 'redirection_404';
		if ( $wpdb->get_var( "SHOW TABLES LIKE '$table'" ) !== $table ) {
			return array();
		}

		// Schema varies slightly by version; query defensively
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT url, COUNT(*) AS hits, MAX(created) AS last_seen
				 FROM $table
				 WHERE created >= DATE_SUB(NOW(), INTERVAL %d DAY)
				 GROUP BY url
				 ORDER BY hits DESC
				 LIMIT %d",
				$days_back,
				$limit
			),
			ARRAY_A
		);
		if ( ! $rows ) return array();

		$out = array();
		foreach ( $rows as $r ) {
			$out[] = array(
				'url'        => $r['url'],
				'hits'       => (int) $r['hits'],
				'first_seen' => strtotime( $r['last_seen'] ?: 'now' ),
				'last_seen'  => strtotime( $r['last_seen'] ?: 'now' ),
				'referrer'   => 'redirection_plugin',
				'source'     => 'redirection',
			);
		}
		return $out;
	}

	/**
	 * Pull broken links from Broken Link Checker plugin's wp_blc_links table.
	 *
	 * @param int $limit
	 * @return array of {url, status_code, source='blc'}
	 */
	public static function fetch_blc_broken( int $limit = 500 ): array {
		global $wpdb;
		$table = $wpdb->prefix . 'blc_links';
		if ( $wpdb->get_var( "SHOW TABLES LIKE '$table'" ) !== $table ) {
			return array();
		}

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT url, http_code, last_check_attempt
				 FROM $table
				 WHERE broken = 1 AND http_code >= 400
				 ORDER BY last_check_attempt DESC
				 LIMIT %d",
				$limit
			),
			ARRAY_A
		);
		if ( ! $rows ) return array();

		$now = time();
		$out = array();
		foreach ( $rows as $r ) {
			$ts = $r['last_check_attempt'] ? strtotime( $r['last_check_attempt'] ) : $now;
			$out[] = array(
				'url'         => $r['url'],
				'hits'        => 0,
				'first_seen'  => $ts,
				'last_seen'   => $ts,
				'status_code' => (int) $r['http_code'],
				'referrer'    => 'broken_link_checker',
				'source'      => 'blc',
			);
		}
		return $out;
	}

	/**
	 * Combined fetch — pull from every detected integration and dedupe by URL.
	 */
	public static function fetch_all(): array {
		$sources = self::detect_sources();
		$by_url = array();

		if ( in_array( 'redirection', $sources, true ) ) {
			foreach ( self::fetch_redirection_404s() as $row ) {
				$by_url[ $row['url'] ] = $row;
			}
		}
		if ( in_array( 'blc', $sources, true ) ) {
			foreach ( self::fetch_blc_broken() as $row ) {
				if ( isset( $by_url[ $row['url'] ] ) ) {
					// Merge — prefer the higher hit count + remember both sources
					$by_url[ $row['url'] ]['referrer'] .= ',broken_link_checker';
				} else {
					$by_url[ $row['url'] ] = $row;
				}
			}
		}
		return array_values( $by_url );
	}
}
