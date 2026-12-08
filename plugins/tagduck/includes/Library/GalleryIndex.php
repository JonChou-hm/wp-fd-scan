<?php
/**
 * Which images are in a WooCommerce product gallery.
 *
 * @package TagDuck
 */

namespace TagDuck\Library;

use TagDuck\Options;

defined( 'ABSPATH' ) || exit;

/**
 * `_product_image_gallery` is a comma separated list of attachment IDs on each product, so it cannot be
 * joined cheaply. The whole map (image ID → first product ID) is read once, kept in a transient and
 * dropped whenever a gallery changes. Only used when WooCommerce registered the `product` post type.
 */
class GalleryIndex {

	public const META_KEY = '_product_image_gallery';

	/** Safety limit of the ID list put into a query. */
	public const MAX_IDS = 20000;

	private const TTL = DAY_IN_SECONDS;

	/**
	 * Hooks that invalidate the cached map.
	 *
	 * @return void
	 */
	public function register(): void {
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( $this, 'on_meta' ), 10, 3 );
		}
		add_action( 'deleted_post', array( $this, 'forget' ) );
		add_action( 'trashed_post', array( $this, 'forget' ) );
		add_action( 'untrashed_post', array( $this, 'forget' ) );
	}

	/**
	 * Meta hooks pass (meta ID, post ID, key).
	 *
	 * @param mixed $meta_id Meta ID.
	 * @param mixed $post_id Post ID.
	 * @param mixed $key     Meta key.
	 * @return void
	 */
	public function on_meta( $meta_id, $post_id, $key ): void {
		unset( $meta_id, $post_id );
		if ( self::META_KEY === $key ) {
			$this->forget();
		}
	}

	/**
	 * Drops the cached map.
	 *
	 * @return void
	 */
	public function forget(): void {
		delete_transient( Options::GALLERY_INDEX );
	}

	/**
	 * Image ID → ID of the first product whose gallery holds it.
	 *
	 * @return array<int,int>
	 */
	public function map(): array {
		$cached = get_transient( Options::GALLERY_INDEX );
		if ( is_array( $cached ) ) {
			return array_map( 'intval', $cached );
		}

		global $wpdb;
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One aggregate read, cached in a transient below.
			$wpdb->prepare(
				"SELECT pm.post_id AS product, pm.meta_value AS gallery FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND pm.meta_value <> '' AND p.post_type = 'product' AND p.post_status <> 'trash' ORDER BY pm.post_id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Core table names.
				self::META_KEY
			),
			ARRAY_A
		);
		$map  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['product'], $row['gallery'] ) ) {
				continue;
			}
			foreach ( explode( ',', (string) $row['gallery'] ) as $image ) {
				$image = (int) trim( $image );
				if ( $image > 0 && ! isset( $map[ $image ] ) && count( $map ) < self::MAX_IDS ) {
					$map[ $image ] = (int) $row['product'];
				}
			}
		}
		set_transient( Options::GALLERY_INDEX, $map, self::TTL );

		return $map;
	}
}
