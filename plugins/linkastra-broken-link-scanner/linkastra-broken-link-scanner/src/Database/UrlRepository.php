<?php
/**
 * Storage for unique URLs (linkastra_bls_urls).
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Deduplicated URL records and their latest check result.
 *
 * Identity: SHA-256 of the normalized URL. A hash match is always confirmed
 * by comparing the full URL. In the (astronomically unlikely) event of a
 * collision, the URL is stored under a re-hash ("probe" n: SHA-256 of
 * "n:" . url) so two different URLs are never merged and the unique index
 * on url_hash stays intact.
 */
final class UrlRepository {

	/** Maximum stored URL length in bytes; longer URLs are rejected. */
	const MAX_URL_BYTES = 4096;

	/** Hash probes tried before giving up. */
	const MAX_PROBES = 4;

	/** Columns update_check() may write. */
	const CHECK_COLUMNS = array( 'status', 'http_code', 'final_url', 'error_code', 'checked_method', 'fail_count', 'first_failed_at', 'last_checked_at', 'next_check_at' );

	/**
	 * Database object.
	 *
	 * @var \wpdb|object
	 */
	private $wpdb;

	/**
	 * Hash function: callable( string $input ): string (64 hex chars).
	 *
	 * @var callable
	 */
	private $hasher;

	/**
	 * Constructor.
	 *
	 * @param \wpdb|object|null $wpdb   Database object; defaults to the global $wpdb.
	 * @param callable|null     $hasher Hash function (tests inject collisions); defaults to SHA-256.
	 */
	public function __construct( $wpdb = null, $hasher = null ) {
		$this->wpdb   = null === $wpdb ? $GLOBALS['wpdb'] : $wpdb;
		$this->hasher = null === $hasher ? array( __CLASS__, 'sha256' ) : $hasher;
	}

	/**
	 * Full table name.
	 *
	 * @return string
	 */
	public function table() {
		$wpdb = $this->wpdb;
		return $wpdb->prefix . 'linkastra_bls_urls';
	}

	/**
	 * Default hash function.
	 *
	 * @param string $input Input.
	 * @return string
	 */
	public static function sha256( $input ) {
		return hash( 'sha256', $input );
	}

	/**
	 * Hash used for a URL at a given probe.
	 *
	 * @param string $url   Normalized URL.
	 * @param int    $probe Probe number (0 = primary).
	 * @return string
	 */
	public function hash_for( $url, $probe = 0 ) {
		return (string) call_user_func( $this->hasher, 0 === $probe ? $url : $probe . ':' . $url );
	}

	/**
	 * Return the ID of a URL, inserting it if new. Safe under concurrency:
	 * INSERT IGNORE plus re-read means two workers adding the same URL get
	 * the same row.
	 *
	 * @param string      $url Normalized URL (normalization happens in Phase 5).
	 * @param string|null $now UTC datetime 'Y-m-d H:i:s'; defaults to now.
	 * @return int Row ID, or 0 if the URL is empty/too long or could not be stored.
	 */
	public function find_or_create( $url, $now = null ) {
		$wpdb = $this->wpdb;
		$url  = (string) $url;

		if ( '' === $url || strlen( $url ) > self::MAX_URL_BYTES ) {
			return 0;
		}

		$now   = null === $now ? gmdate( 'Y-m-d H:i:s' ) : $now;
		$table = esc_sql( $this->table() );

		for ( $probe = 0; $probe < self::MAX_PROBES; $probe++ ) {
			$hash = $this->hash_for( $url, $probe );
			$row  = $this->row_by_hash( $hash );

			if ( null === $row ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Internal table name; values prepared.
				$inserted = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO `{$table}` (url_hash, url, host, status, next_check_at, created_at) VALUES (%s, %s, %s, 'pending', %s, %s)", $hash, $url, self::host_of( $url ), $now, $now ) );

				if ( 1 === (int) $inserted ) {
					return (int) $wpdb->insert_id;
				}

				// Lost a race (or a write error): read again.
				$row = $this->row_by_hash( $hash );

				if ( null === $row ) {
					return 0;
				}
			}

			if ( (string) $row->url === $url ) {
				return (int) $row->id;
			}

			// Same hash, different URL: collision. Try the next probe.
		}//end for

		return 0;
	}

	/**
	 * Look up a URL's ID without inserting.
	 *
	 * @param string $url Normalized URL.
	 * @return int Row ID or 0.
	 */
	public function find_id( $url ) {
		for ( $probe = 0; $probe < self::MAX_PROBES; $probe++ ) {
			$row = $this->row_by_hash( $this->hash_for( (string) $url, $probe ) );

			if ( null === $row ) {
				return 0;
			}

			if ( (string) $row->url === (string) $url ) {
				return (int) $row->id;
			}
		}

		return 0;
	}

	/**
	 * Fetch one URL row.
	 *
	 * @param int $id Row ID.
	 * @return object|null
	 */
	public function get( $id ) {
		$wpdb  = $this->wpdb;
		$table = esc_sql( $this->table() );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Internal table name; values prepared.
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE id = %d", $id ) );
	}

	/**
	 * Store a check result. Only whitelisted columns are written.
	 *
	 * @param int                  $id     Row ID.
	 * @param array<string, mixed> $fields Column => value.
	 * @return bool
	 */
	public function update_check( $id, array $fields ) {
		$wpdb = $this->wpdb;
		$data = array_intersect_key( $fields, array_flip( self::CHECK_COLUMNS ) );

		if ( array() === $data ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; $wpdb->update() prepares values.
		return false !== $wpdb->update( $this->table(), $data, array( 'id' => (int) $id ) );
	}

	/**
	 * URLs whose next check is due, oldest first (uses KEY next_check_at).
	 *
	 * @param int         $limit Max rows.
	 * @param string|null $now   UTC datetime; defaults to now.
	 * @return object[] Rows with id and url.
	 */
	public function due_for_check( $limit, $now = null ) {
		$wpdb  = $this->wpdb;
		$table = esc_sql( $this->table() );
		$now   = null === $now ? gmdate( 'Y-m-d H:i:s' ) : $now;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Internal table name; values prepared.
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, url FROM `{$table}` WHERE next_check_at <= %s AND ignored = 0 ORDER BY next_check_at ASC LIMIT %d", $now, max( 1, (int) $limit ) ) );
	}

	/**
	 * Due URLs that a job links to, oldest due first.
	 *
	 * @param int    $job_id Job ID.
	 * @param string $now    UTC datetime.
	 * @param int    $limit  Max rows.
	 * @return object[] Rows with id, url, host.
	 */
	public function due_for_job( $job_id, $now, $limit ) {
		$wpdb  = $this->wpdb;
		$urls  = esc_sql( $this->table() );
		$links = esc_sql( $wpdb->prefix . 'linkastra_bls_links' );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Internal tables; next_check_at range + url_job lookup.
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT u.id, u.url, u.host FROM `{$urls}` u WHERE u.next_check_at <= %s AND u.ignored = 0 AND EXISTS (SELECT 1 FROM `{$links}` l WHERE l.url_id = u.id AND l.job_id = %d) ORDER BY u.next_check_at ASC LIMIT %d", $now, $job_id, max( 1, (int) $limit ) ) );
	}

	/**
	 * Due URLs still linked from any stored scan (used when no scan is running:
	 * confirmation rechecks, back-off retries and manual "recheck" requests).
	 *
	 * @param string $now   UTC datetime.
	 * @param int    $limit Max rows.
	 * @return object[] Rows with id, url, host.
	 */
	public function due_referenced( $now, $limit ) {
		$wpdb  = $this->wpdb;
		$urls  = esc_sql( $this->table() );
		$links = esc_sql( $wpdb->prefix . 'linkastra_bls_links' );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Internal tables; next_check_at range + url_job lookup.
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT u.id, u.url, u.host FROM `{$urls}` u WHERE u.next_check_at <= %s AND u.ignored = 0 AND EXISTS (SELECT 1 FROM `{$links}` l WHERE l.url_id = u.id) ORDER BY u.next_check_at ASC LIMIT %d", $now, max( 1, (int) $limit ) ) );
	}

	/**
	 * Mark URLs as ignored (not checked, listed under "Ignored") or back to normal.
	 *
	 * @param int[] $ids     URL IDs.
	 * @param bool  $ignored Ignore (true) or un-ignore (false).
	 * @return int Rows changed.
	 */
	public function set_ignored( array $ids, $ignored ) {
		$wpdb  = $this->wpdb;
		$table = esc_sql( $this->table() );
		$ids   = \Linkastra\BrokenLinkScanner\Support\Ids::many( $ids );

		if ( array() === $ids ) {
			return 0;
		}

		$in   = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
		$args = array_merge( array( $ignored ? 1 : 0 ), $ids );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Internal table; one %d per ID.
		return (int) $wpdb->query( $wpdb->prepare( "UPDATE `{$table}` SET ignored = %d WHERE id IN ({$in})", $args ) );
	}

	/**
	 * Row counts per status; ignored URLs are counted under "ignored" only.
	 *
	 * @return array<string, int>
	 */
	public function count_by_status() {
		$wpdb  = $this->wpdb;
		$table = esc_sql( $this->table() );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Internal table name, no input.
		$rows = (array) $wpdb->get_results( "SELECT IF(ignored = 1, 'ignored', status) AS status, COUNT(*) AS n FROM `{$table}` GROUP BY 1" );
		$out  = array();

		foreach ( $rows as $row ) {
			$out[ (string) $row->status ] = (int) $row->n;
		}

		return $out;
	}

	/**
	 * Make links on the given hosts due now (own-site links: a scan re-checks them, cheaply, inside WordPress).
	 *
	 * @param string[] $hosts Lowercase host names.
	 * @param string   $at    Due time (SQL datetime).
	 * @return int Rows changed.
	 */
	public function make_hosts_due( array $hosts, $at ) {
		$wpdb  = $this->wpdb;
		$table = esc_sql( $this->table() );
		$hosts = array_values( array_filter( array_map( 'strval', $hosts ) ) );

		if ( array() === $hosts ) {
			return 0;
		}

		$in = implode( ',', array_fill( 0, count( $hosts ), '%s' ) );

		// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Internal table; $in is only placeholders; host index.
		return (int) $wpdb->query( $wpdb->prepare( "UPDATE `{$table}` SET next_check_at = %s WHERE host IN ( {$in} ) AND ignored = 0", array_merge( array( (string) $at ), $hosts ) ) );
	}

	/**
	 * Links to this site that could not be checked because the server cannot reach itself.
	 *
	 * @return int
	 */
	public function count_own_site_unreachable() {
		$wpdb  = $this->wpdb;
		$table = esc_sql( $this->table() );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Internal table name, no input; status index.
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}` WHERE status = 'skipped' AND ignored = 0 AND error_code = 'own_site_unreachable'" );
	}

	/**
	 * Lowercased host of a URL ('' if none), capped to the column size.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function host_of( $url ) {
		// Locale-independent; see Support\UrlParts.
		$host = \Linkastra\BrokenLinkScanner\Support\UrlParts::host( $url );

		return is_string( $host ) ? substr( \Linkastra\BrokenLinkScanner\Support\Ascii::lower( $host ), 0, 255 ) : '';
	}

	/**
	 * Row for a hash.
	 *
	 * @param string $hash Hash.
	 * @return object|null
	 */
	private function row_by_hash( $hash ) {
		$wpdb  = $this->wpdb;
		$table = esc_sql( $this->table() );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Internal table name; values prepared.
		return $wpdb->get_row( $wpdb->prepare( "SELECT id, url FROM `{$table}` WHERE url_hash = %s", $hash ) );
	}
}
