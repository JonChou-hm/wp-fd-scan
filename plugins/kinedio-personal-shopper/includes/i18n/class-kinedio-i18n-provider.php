<?php
/**
 * Translations / locale provider contract (WPML/Polylang in v2).
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Interface Kinedio_I18n_Provider
 */
interface Kinedio_I18n_Provider {

	/**
	 * User language for this request (BCP47 or WP locale).
	 *
	 * @return string
	 */
	public function get_user_locale();

	/**
	 * Store default language.
	 *
	 * @return string
	 */
	public function get_store_locale();

	/**
	 * Taxonomy snapshot text for the system prompt (already formatted).
	 * The v1 Noop returns a string in the store language.
	 *
	 * @param array $raw_snapshot Data from Kinedio_Taxonomy_Snapshot::get_data().
	 * @return string
	 */
	public function format_taxonomy_snapshot_block( array $raw_snapshot );

	/**
	 * Localized product URL when available.
	 *
	 * @param int $product_id Product ID.
	 * @return string
	 */
	public function get_product_permalink( $product_id );
}
