<?php
/**
 * Common contract for every vector store (flow 2b — RAG).
 *
 * @package AI House
 */

defined( 'ABSPATH' ) || exit;

/**
 * Interface MYBOT_Vector_Store
 */
interface MYBOT_Vector_Store {

	/**
	 * Store ID, for example 'supabase'.
	 *
	 * @return string
	 */
	public function get_id();

	/**
	 * Display name.
	 *
	 * @return string
	 */
	public function get_label();

	/**
	 * Whether the store is configured well enough to be used.
	 *
	 * @return bool
	 */
	public function is_configured();

	/**
	 * Writes or updates vectors.
	 *
	 * @param array $records Array of records: id, values, content, metadata.
	 * @return true|WP_Error
	 */
	public function upsert( $records );

	/**
	 * Finds the chunks closest to the query vector.
	 *
	 * @param array $vector    Query vector.
	 * @param int   $top_k     Number of results.
	 * @param float $min_score Minimum score threshold.
	 * @return array|WP_Error Array containing id, score, content and metadata.
	 */
	public function query( $vector, $top_k = 4, $min_score = 0.0 );

	/**
	 * Deletes by a list of IDs.
	 *
	 * @param array $ids List of IDs.
	 * @return true|WP_Error
	 */
	public function delete( $ids );

	/**
	 * Deletes every vector that belongs to one content source.
	 *
	 * @param int $source_id Post or page ID.
	 * @return true|WP_Error
	 */
	public function delete_by_source( $source_id );
}
