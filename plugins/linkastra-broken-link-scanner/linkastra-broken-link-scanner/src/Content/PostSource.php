<?php
/**
 * Which posts are scanned, in what order, and their raw stored content.
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Content;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Batched, resumable access to published content.
 *
 * Reads post_content straight from the database instead of WP_Post objects,
 * so long scans do not fill the object cache, and nothing runs content filters.
 */
final class PostSource {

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
	 * Post types to scan: the selected public types (default: all, never attachments),
	 * plus Elementor library items when Elementor and template scanning are on.
	 *
	 * @return string[]
	 */
	public function post_types() {
		$types    = \Linkastra\BrokenLinkScanner\Settings::public_post_types();
		$selected = (array) \Linkastra\BrokenLinkScanner\Settings::get( 'post_types' );

		if ( array() !== $selected ) {
			$types = array_values( array_intersect( $types, $selected ) );
		}

		// Elementor Theme Builder parts and popups are displayed site-wide by themselves.
		if ( ElementorAdapter::is_active() && \Linkastra\BrokenLinkScanner\Settings::get( 'elementor_templates' ) ) {
			$types[] = 'elementor_library';
		}

		/**
		 * Filters the post types Linkastra scans.
		 *
		 * @param string[] $types Post type names.
		 */
		$types = apply_filters( 'linkastra_bls_post_types', $types );

		return array_values( array_filter( array_map( 'sanitize_key', (array) $types ) ) );
	}

	/**
	 * Next batch of published post IDs after $after_id, ascending (resumable cursor).
	 *
	 * @param int $after_id Last ID already processed (0 to start).
	 * @param int $limit    Batch size.
	 * @return int[]
	 */
	public function next_ids( $after_id, $limit ) {
		$wpdb  = $this->wpdb;
		$types = $this->post_types();

		if ( array() === $types ) {
			return array();
		}

		$in   = implode( ', ', array_fill( 0, count( $types ), '%s' ) );
		$args = array_merge( array( (int) $after_id ), $types, array( max( 1, (int) $limit ) ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One %s placeholder per post type (args passed as one array); uses the primary key range.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE ID > %d AND post_status = 'publish' AND post_type IN ({$in}) ORDER BY ID ASC LIMIT %d", $args ) );

		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Number of published posts that will be scanned.
	 *
	 * @return int
	 */
	public function count() {
		$wpdb  = $this->wpdb;
		$types = $this->post_types();

		if ( array() === $types ) {
			return 0;
		}

		$in = implode( ', ', array_fill( 0, count( $types ), '%s' ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One %s placeholder per post type.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ({$in})", $types ) );
	}

	/**
	 * Raw content and type of a scannable post, or null if it is not published
	 * or not a scanned type.
	 *
	 * @param int $post_id Post ID.
	 * @return array{content:string, type:string}|null
	 */
	public function get( $post_id ) {
		$wpdb = $this->wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Deliberately bypasses WP_Post caching to keep long scans lean.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT post_content, post_type, post_status FROM {$wpdb->posts} WHERE ID = %d", $post_id ) );

		if ( ! $row || 'publish' !== $row->post_status || ! in_array( $row->post_type, $this->post_types(), true ) ) {
			return null;
		}

		return array(
			'content' => (string) $row->post_content,
			'type'    => (string) $row->post_type,
		);
	}
}
