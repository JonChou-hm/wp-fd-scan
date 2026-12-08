<?php
/**
 * Loads the product category tree with a single query and caches it.
 *
 * @package CategoryAccordionForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Tpcafw_Tree {

	const VERSION_OPTION = 'tpcafw_cache_ver';

	/**
	 * Whether the cache was already invalidated during this request.
	 *
	 * @var bool
	 */
	private static $flushed = false;

	/**
	 * Hook cache invalidation.
	 */
	public static function init() {
		add_action( 'created_product_cat', array( __CLASS__, 'flush' ) );
		add_action( 'edited_product_cat', array( __CLASS__, 'flush' ) );
		add_action( 'delete_product_cat', array( __CLASS__, 'flush' ) );
		add_action( 'set_object_terms', array( __CLASS__, 'maybe_flush_on_terms' ), 10, 4 );
		add_action( 'transition_post_status', array( __CLASS__, 'maybe_flush_on_status' ), 10, 3 );
		add_action( 'added_term_meta', array( __CLASS__, 'maybe_flush_on_meta' ), 10, 3 );
		add_action( 'updated_term_meta', array( __CLASS__, 'maybe_flush_on_meta' ), 10, 3 );
	}

	/**
	 * Invalidate the cached tree by bumping its version.
	 */
	public static function flush() {
		if ( self::$flushed ) {
			return;
		}
		self::$flushed = true;
		update_option( self::VERSION_OPTION, (string) microtime( true ) );
	}

	/**
	 * Flush when a product's categories change.
	 *
	 * @param int    $object_id Object ID.
	 * @param array  $terms     Terms.
	 * @param array  $tt_ids    Term taxonomy IDs.
	 * @param string $taxonomy  Taxonomy.
	 */
	public static function maybe_flush_on_terms( $object_id, $terms, $tt_ids, $taxonomy ) {
		if ( 'product_cat' === $taxonomy ) {
			self::flush();
		}
	}

	/**
	 * Flush when a product is published, unpublished or trashed (counts change).
	 *
	 * @param string  $new_status New status.
	 * @param string  $old_status Old status.
	 * @param WP_Post $post       Post.
	 */
	public static function maybe_flush_on_status( $new_status, $old_status, $post ) {
		if ( $new_status !== $old_status && $post instanceof WP_Post && 'product' === $post->post_type ) {
			self::flush();
		}
	}

	/**
	 * Flush when relevant category meta (count, order, image) changes.
	 *
	 * @param int    $meta_id  Meta ID.
	 * @param int    $term_id  Term ID.
	 * @param string $meta_key Meta key.
	 */
	public static function maybe_flush_on_meta( $meta_id, $term_id, $meta_key ) {
		if ( in_array( $meta_key, array( 'product_count_product_cat', 'order', 'thumbnail_id' ), true ) ) {
			self::flush();
		}
	}

	/**
	 * Current language key (WPML / Polylang) so translated trees don't mix.
	 *
	 * @return string
	 */
	private static function language() {
		$lang = apply_filters( 'wpml_current_language', null );
		if ( ! $lang && function_exists( 'pll_current_language' ) ) {
			$lang = pll_current_language();
		}
		return is_scalar( $lang ) ? (string) $lang : '';
	}

	/**
	 * All product categories as a flat, cached array keyed by term ID.
	 *
	 * @return array
	 */
	public static function get_flat() {
		static $request_cache = null;
		if ( null !== $request_cache ) {
			return $request_cache;
		}

		$key  = 'tpcafw_' . md5( get_option( self::VERSION_OPTION, '1' ) . '|' . get_locale() . '|' . self::language() );
		$data = get_transient( $key );

		if ( ! is_array( $data ) ) {
			$data  = array();
			$terms = get_terms(
				array(
					'taxonomy'   => 'product_cat',
					'hide_empty' => false,
					'orderby'    => 'name',
					'order'      => 'ASC',
				)
			);

			if ( ! is_wp_error( $terms ) ) {
				foreach ( $terms as $term ) {
					$count = get_term_meta( $term->term_id, 'product_count_product_cat', true );

					$data[ (int) $term->term_id ] = array(
						'id'     => (int) $term->term_id,
						'parent' => (int) $term->parent,
						'name'   => $term->name,
						'slug'   => $term->slug,
						'count'  => ( '' !== $count && false !== $count ) ? (int) $count : (int) $term->count,
						'order'  => (int) get_term_meta( $term->term_id, 'order', true ),
						'thumb'  => (int) get_term_meta( $term->term_id, 'thumbnail_id', true ),
					);
				}
			}

			set_transient( $key, $data, HOUR_IN_SECONDS );
		}

		$request_cache = $data;
		return $data;
	}

	/**
	 * Sort term IDs by the requested field and direction.
	 *
	 * @param int[]      $ids  Term IDs.
	 * @param array      $args Sanitized args (orderby, order).
	 * @param array|null $flat Flat term list.
	 * @return int[]
	 */
	public static function sort_ids( array $ids, array $args, $flat = null ) {
		if ( null === $flat ) {
			$flat = self::get_flat();
		}
		$orderby = $args['orderby'];

		usort(
			$ids,
			function ( $a, $b ) use ( $flat, $orderby ) {
				$x = $flat[ $a ];
				$y = $flat[ $b ];

				switch ( $orderby ) {
					case 'name':
						return strnatcasecmp( $x['name'], $y['name'] );
					case 'slug':
						return strcmp( $x['slug'], $y['slug'] );
					case 'id':
						return $x['id'] - $y['id'];
					case 'count':
						return $x['count'] - $y['count'];
					default:
						$result = $x['order'] - $y['order'];
						return 0 !== $result ? $result : strnatcasecmp( $x['name'], $y['name'] );
				}
			}
		);

		if ( 'DESC' === $args['order'] ) {
			$ids = array_reverse( $ids );
		}

		return $ids;
	}

	/**
	 * Build the data needed to render: flat list, sorted children map, totals.
	 *
	 * @param array $args Sanitized args.
	 * @return array
	 */
	public static function get( array $args ) {
		static $memo = array();

		$flat = self::get_flat();
		$key  = $args['orderby'] . '|' . $args['order'];

		if ( ! isset( $memo[ $key ] ) ) {
			$children = array();
			foreach ( $flat as $term ) {
				$children[ $term['parent'] ][] = $term['id'];
			}
			foreach ( $children as $parent_id => $ids ) {
				$children[ $parent_id ] = self::sort_ids( $ids, $args, $flat );
			}
			$memo[ $key ] = $children;
		}
		$children = $memo[ $key ];

		$totals = array();
		if ( ! empty( $args['hide_empty'] ) ) {
			foreach ( array_keys( $flat ) as $id ) {
				self::total( $id, $totals, $children, $flat );
			}
		}

		return array(
			'flat'     => $flat,
			'children' => $children,
			'totals'   => $totals,
		);
	}

	/**
	 * Product count of a category plus all its descendants (used for "hide empty").
	 *
	 * @param int   $id       Term ID.
	 * @param array $totals   Memo, by reference.
	 * @param array $children Children map.
	 * @param array $flat     Flat list.
	 * @return int
	 */
	private static function total( $id, array &$totals, array $children, array $flat ) {
		if ( isset( $totals[ $id ] ) ) {
			return $totals[ $id ];
		}
		$sum = $flat[ $id ]['count'];
		if ( ! empty( $children[ $id ] ) ) {
			foreach ( $children[ $id ] as $child_id ) {
				$sum += self::total( $child_id, $totals, $children, $flat );
			}
		}
		$totals[ $id ] = $sum;
		return $sum;
	}

	/**
	 * Indented category list for admin selects.
	 *
	 * @return array term ID => label.
	 */
	public static function indented_list() {
		$children = array();
		foreach ( self::get_flat() as $term ) {
			$children[ $term['parent'] ][] = $term;
		}
		$out = array();
		self::walk( 0, 0, $children, $out );
		return $out;
	}

	/**
	 * Depth-first walk used by indented_list().
	 *
	 * @param int   $parent_id Parent ID.
	 * @param int   $depth     Depth.
	 * @param array $children  Children map of term arrays.
	 * @param array $out       Output, by reference.
	 */
	private static function walk( $parent_id, $depth, array $children, array &$out ) {
		if ( empty( $children[ $parent_id ] ) || $depth > 10 ) {
			return;
		}
		foreach ( $children[ $parent_id ] as $term ) {
			$out[ $term['id'] ] = str_repeat( '— ', $depth ) . wp_specialchars_decode( $term['name'] );
			self::walk( $term['id'], $depth + 1, $children, $out );
		}
	}
}
