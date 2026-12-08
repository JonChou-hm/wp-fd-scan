<?php
/**
 * Which images are WooCommerce product images, and which product they belong to.
 *
 * @package TagDuck
 */

namespace TagDuck\Woo;

use TagDuck\Library\GalleryIndex;

defined( 'ABSPATH' ) || exit;

/**
 * A product image is: an attachment whose `post_parent` is a product, a product's featured image, a product's
 * gallery image, or the featured image of one of its variations. Read straight from posts and post meta (no
 * WooCommerce classes), in batched queries on the IDs given, so a big selection costs a handful of queries.
 *
 * An image used by several products belongs to the product that is its `post_parent`, else the one with the lowest ID.
 * An image that is only a variation image belongs to the parent product of the variations using it; those variations
 * are returned too, so the context can name what they share.
 *
 * The gallery map is the cached one of GalleryIndex (it stops at its safety limit on very large shops).
 */
class ProductImages {

	/** IDs per query. */
	private const CHUNK = 500;

	/** Up to this many images the featured-image owners are looked up by image ID; a larger selection reads the products' own thumbnails once instead. */
	private const LOOKUP_LIMIT = 50;

	/**
	 * Gallery map.
	 *
	 * @var GalleryIndex
	 */
	private GalleryIndex $gallery;

	/**
	 * Constructor.
	 *
	 * @param GalleryIndex|null $gallery Gallery map.
	 */
	public function __construct( ?GalleryIndex $gallery = null ) {
		$this->gallery = $gallery ?? new GalleryIndex();
	}

	/**
	 * Product of each product image among the given images.
	 *
	 * @param int[] $image_ids Attachment IDs.
	 * @return array<int,array{product:int,variations:list<int>}> Image ID → product, and the variations that use the image when the image is not a product image of that product itself (otherwise empty). Images that are no product images are left out.
	 */
	public function resolve( array $image_ids ): array {
		$image_ids = array_values( array_unique( array_filter( array_map( 'intval', $image_ids ), static fn( int $id ): bool => $id > 0 ) ) );
		if ( array() === $image_ids ) {
			return array();
		}
		$parents = array();
		$owners  = array();
		$gallery = $this->gallery->map();
		foreach ( array_chunk( $image_ids, self::CHUNK ) as $chunk ) {
			foreach ( $this->product_parents( $chunk ) as $image => $product ) {
				$parents[ $image ] = $product;
			}
		}
		// `meta_value` has no index: matching many image IDs against every `_thumbnail_id` row of the site is slow on a
		// big shop, while all products' own thumbnails are few. A big selection therefore reads those once and filters here.
		$wanted = array_flip( $image_ids );
		if ( count( $image_ids ) <= self::LOOKUP_LIMIT ) {
			$rows = $this->featured_owners( $image_ids );
		} else {
			$rows = array_filter( $this->all_featured_owners(), static fn( array $row ): bool => isset( $wanted[ $row['image'] ] ) );
		}
		foreach ( $rows as $row ) {
			$owners[ $row['image'] ][] = $row;
		}

		$out = array();
		foreach ( $image_ids as $image ) {
			$direct     = array();
			$variations = array();
			foreach ( $owners[ $image ] ?? array() as $row ) {
				if ( 'product' === $row['type'] ) {
					$direct[] = $row['product'];
				} elseif ( $row['product'] > 0 ) {
					$variations[ $row['product'] ][] = $row['owner'];
				}
			}
			if ( isset( $gallery[ $image ] ) ) {
				$direct[] = $gallery[ $image ];
			}
			if ( isset( $parents[ $image ] ) ) {
				// The parent product wins over any other product that uses the image.
				$out[ $image ] = array(
					'product'    => $parents[ $image ],
					'variations' => array(),
				);
			} elseif ( array() !== $direct ) {
				$out[ $image ] = array(
					'product'    => min( $direct ),
					'variations' => array(),
				);
			} elseif ( array() !== $variations ) {
				$product       = min( array_keys( $variations ) );
				$out[ $image ] = array(
					'product'    => $product,
					'variations' => array_values( array_unique( $variations[ $product ] ) ),
				);
			}
		}

		return $out;
	}

	/**
	 * How many of the given images are product images (no per-image lookups).
	 *
	 * @param int[] $image_ids Attachment IDs.
	 * @return int
	 */
	public function count( array $image_ids ): int {
		return count( $this->resolve( $image_ids ) );
	}

	/**
	 * Attachments whose `post_parent` is a product that is not in the trash (image ID → product ID).
	 *
	 * @param int[] $ids Attachment IDs.
	 * @return array<int,int>
	 */
	protected function product_parents( array $ids ): array {
		global $wpdb;
		$list = implode( ',', array_map( 'intval', $ids ) );
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One batched read on the given IDs.
			"SELECT a.ID AS image, a.post_parent AS product FROM {$wpdb->posts} a INNER JOIN {$wpdb->posts} p ON p.ID = a.post_parent WHERE a.ID IN ( {$list} ) AND p.post_type = 'product' AND p.post_status <> 'trash'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Core table names and integer IDs.
			ARRAY_A
		);
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( is_array( $row ) && isset( $row['image'], $row['product'] ) ) {
				$out[ (int) $row['image'] ] = (int) $row['product'];
			}
		}

		return $out;
	}

	/**
	 * Every product and variation with a featured image (one read, for big selections).
	 *
	 * @return list<array{image:int,owner:int,type:string,product:int}>
	 */
	protected function all_featured_owners(): array {
		global $wpdb;
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One read of the products' thumbnails for a big selection.
			"SELECT pm.meta_value AS image, p.ID AS owner, p.post_type AS type, p.post_parent AS parent FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_thumbnail_id' LEFT JOIN {$wpdb->posts} pp ON pp.ID = p.post_parent WHERE pm.meta_value <> '' AND p.post_status <> 'trash' AND ( p.post_type = 'product' OR ( p.post_type = 'product_variation' AND pp.post_type = 'product' AND pp.post_status <> 'trash' ) )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Core table names, no user input.
			ARRAY_A
		);

		return $this->owner_rows( $rows );
	}

	/**
	 * Products and variations that have one of the images as featured image.
	 *
	 * @param int[] $ids Attachment IDs.
	 * @return list<array{image:int,owner:int,type:string,product:int}> `product` = the product itself, or the parent of a variation.
	 */
	protected function featured_owners( array $ids ): array {
		global $wpdb;
		$list = "'" . implode( "','", array_map( 'intval', $ids ) ) . "'";
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One batched read on the given IDs.
			"SELECT pm.meta_value AS image, p.ID AS owner, p.post_type AS type, p.post_parent AS parent FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id LEFT JOIN {$wpdb->posts} pp ON pp.ID = p.post_parent WHERE pm.meta_key = '_thumbnail_id' AND pm.meta_value IN ( {$list} ) AND p.post_status <> 'trash' AND ( p.post_type = 'product' OR ( p.post_type = 'product_variation' AND pp.post_type = 'product' AND pp.post_status <> 'trash' ) )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Core table names and integer IDs.
			ARRAY_A
		);

		return $this->owner_rows( $rows );
	}

	/**
	 * Normalises rows of the featured-owner queries.
	 *
	 * @param mixed $rows Rows (`image`, `owner`, `type`, `parent`).
	 * @return list<array{image:int,owner:int,type:string,product:int}>
	 */
	private function owner_rows( $rows ): array {
		$out = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['image'], $row['owner'], $row['type'] ) ) {
				continue;
			}
			$type  = (string) $row['type'];
			$out[] = array(
				'image'   => (int) $row['image'],
				'owner'   => (int) $row['owner'],
				'type'    => $type,
				'product' => 'product' === $type ? (int) $row['owner'] : (int) ( $row['parent'] ?? 0 ),
			);
		}

		return $out;
	}
}
