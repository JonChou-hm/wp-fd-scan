<?php
/**
 * Storage for link occurrences per scan job (linkastra_bls_links).
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One row per (job, post, URL), with an occurrence count.
 */
final class LinkRepository {

	/** Max characters kept for anchor text and context. */
	const MAX_TEXT_CHARS = 255;

	/**
	 * Database object.
	 *
	 * @var \wpdb|object
	 */
	private $wpdb;

	/**
	 * Constructor.
	 *
	 * @param \wpdb|object|null $wpdb Database object; defaults to the global $wpdb.
	 */
	public function __construct( $wpdb = null ) {
		$this->wpdb = null === $wpdb ? $GLOBALS['wpdb'] : $wpdb;
	}

	/**
	 * Full table name.
	 *
	 * @return string
	 */
	public function table() {
		$wpdb = $this->wpdb;
		return $wpdb->prefix . 'linkastra_bls_links';
	}

	/**
	 * Record that a post links to a URL in a job. Repeat calls for the same
	 * (job, post, URL) increment the occurrence count instead of adding rows;
	 * the first anchor text/context seen is kept.
	 *
	 * @param int         $job_id      Job ID.
	 * @param int         $url_id      URL ID.
	 * @param int         $post_id     Post ID.
	 * @param string      $anchor_text Anchor text (plain text).
	 * @param string      $context     Surrounding text (plain text).
	 * @param string|null $now         UTC datetime; defaults to now.
	 * @param int         $occurrences Occurrences to add (≥ 1).
	 * @param string      $source      Where the link was found: html|block|elementor.
	 * @return bool
	 */
	public function record( $job_id, $url_id, $post_id, $anchor_text = '', $context = '', $now = null, $occurrences = 1, $source = 'html' ) {
		$wpdb  = $this->wpdb;
		$table = esc_sql( $this->table() );
		$now   = null === $now ? gmdate( 'Y-m-d H:i:s' ) : $now;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Internal table name; values prepared.
		$result = $wpdb->query( $wpdb->prepare( "INSERT INTO `{$table}` (job_id, url_id, post_id, anchor_text, context, occurrences, source, found_at) VALUES (%d, %d, %d, %s, %s, %d, %s, %s) ON DUPLICATE KEY UPDATE occurrences = LEAST(occurrences + VALUES(occurrences), 65535)", $job_id, $url_id, $post_id, self::clip( $anchor_text ), self::clip( $context ), max( 1, min( 65535, (int) $occurrences ) ), in_array( $source, array( 'html', 'block', 'elementor' ), true ) ? $source : 'html', $now ) );

		return false !== $result;
	}

	/**
	 * Number of link rows in a job.
	 *
	 * @param int $job_id Job ID.
	 * @return int
	 */
	public function count_for_job( $job_id ) {
		$wpdb  = $this->wpdb;
		$table = esc_sql( $this->table() );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Internal table name; values prepared.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$table}` WHERE job_id = %d", $job_id ) );
	}

	/**
	 * Delete up to $limit link rows of a job (chunked to keep locks short).
	 *
	 * @param int $job_id Job ID.
	 * @param int $limit  Max rows to delete.
	 * @return int Rows deleted.
	 */
	public function delete_for_job( $job_id, $limit = 5000 ) {
		$wpdb  = $this->wpdb;
		$table = esc_sql( $this->table() );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Internal table name; values prepared.
		$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM `{$table}` WHERE job_id = %d LIMIT %d", $job_id, max( 1, (int) $limit ) ) );

		return (int) $deleted;
	}

	/**
	 * Delete a post's link rows within a job (makes re-processing a post idempotent).
	 *
	 * @param int $job_id  Job ID.
	 * @param int $post_id Post ID.
	 * @return int Rows deleted.
	 */
	public function delete_for_job_post( $job_id, $post_id ) {
		$wpdb  = $this->wpdb;
		$table = esc_sql( $this->table() );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Internal table name; values prepared; uses the job_post_url index prefix.
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM `{$table}` WHERE job_id = %d AND post_id = %d", $job_id, $post_id ) );
	}

	/**
	 * Trim and cut text to the column size, multibyte-safe.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function clip( $text ) {
		$text = trim( preg_replace( '/\s+/u', ' ', (string) $text ) );

		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $text, 0, self::MAX_TEXT_CHARS, 'UTF-8' );
		}

		return substr( $text, 0, self::MAX_TEXT_CHARS );
	}
}
