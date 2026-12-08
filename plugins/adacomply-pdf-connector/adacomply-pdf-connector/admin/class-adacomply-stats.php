<?php
/**
 * Counts and lists for the admin page.
 *
 * @package ADAComply_PDF_Connector
 */

defined( 'ABSPATH' ) || exit;

/**
 * Read-only queries.
 */
final class ADAComply_Stats {

	/**
	 * PDFs in the media library.
	 *
	 * @return int
	 */
	public static function pdf_count() {
		$counts = (array) wp_count_attachments( 'application/pdf' );
		return isset( $counts['application/pdf'] ) ? (int) $counts['application/pdf'] : 0;
	}

	/**
	 * Attachments with a given _adacomply_status.
	 *
	 * @param string $status placed|restored.
	 * @return int
	 */
	public static function status_count( $status ) {
		$query = new WP_Query(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'fields'         => 'ids',
				'posts_per_page' => 1,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'meta_query'     => array(
					array(
						'key'   => ADAComply_File_Placer::META_STATUS,
						'value' => $status,
					),
				),
			)
		);
		return (int) $query->found_posts;
	}

	/**
	 * Attachments ADAComply has touched, newest first.
	 *
	 * @param int $limit Max rows.
	 * @return int[]
	 */
	public static function replaced_ids( $limit = 200 ) {
		$query = new WP_Query(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'fields'         => 'ids',
				'posts_per_page' => (int) $limit,
				'no_found_rows'  => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_key'       => ADAComply_File_Placer::META_PLACED_AT,
				'orderby'        => 'meta_value_num',
				'order'          => 'DESC',
			)
		);
		return array_map( 'intval', $query->posts );
	}
}
