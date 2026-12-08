<?php
/**
 * Taxonomy snapshot for the system prompt + version invalidation.
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Taxonomy_Snapshot
 */
class Kinedio_Taxonomy_Snapshot {

	/**
	 * Transient key prefix.
	 */
	const CACHE_KEY = 'kinedio_taxonomy_snapshot_v2';

	/**
	 * Build snapshot data (categories, tags, pa_* attributes, custom taxonomies on product).
	 *
	 * @return array { version, categories[], tags[], attributes[], custom_taxonomies[], truncated }
	 */
	public function get_data() {
		$cached = get_transient( self::CACHE_KEY );
		if ( is_array( $cached ) && isset( $cached['version'] ) ) {
			return $cached;
		}
		$built = $this->build();
		set_transient( self::CACHE_KEY, $built, 12 * HOUR_IN_SECONDS );
		return $built;
	}

	/**
	 * Invalidate cache (save term hook / optional cron).
	 *
	 * @return void
	 */
	public static function bump_and_delete() {
		delete_transient( self::CACHE_KEY );
	}

	/**
	 * Build snapshot.
	 *
	 * @return array
	 */
	private function build() {
		$max_cat    = class_exists( 'Kinedio_Catalog_Visibility' ) ? Kinedio_Catalog_Visibility::snapshot_limit( 'categories' ) : 80;
		$max_tag    = class_exists( 'Kinedio_Catalog_Visibility' ) ? Kinedio_Catalog_Visibility::snapshot_limit( 'tags' ) : 80;
		$max_attr   = class_exists( 'Kinedio_Catalog_Visibility' ) ? Kinedio_Catalog_Visibility::snapshot_limit( 'attr' ) : 30;
		$max_custom = class_exists( 'Kinedio_Catalog_Visibility' ) ? Kinedio_Catalog_Visibility::snapshot_limit( 'custom' ) : 80;

		$categories = array();
		if ( ! class_exists( 'Kinedio_Catalog_Visibility' ) || Kinedio_Catalog_Visibility::is_taxonomy_allowed( 'product_cat' ) ) {
			$terms = get_terms(
				array(
					'taxonomy'   => 'product_cat',
					'hide_empty' => true,
					'number'     => max( 10, min( 200, $max_cat ) ),
					'orderby'    => 'count',
					'order'      => 'DESC',
				)
			);
			if ( ! is_wp_error( $terms ) && is_array( $terms ) ) {
				foreach ( $terms as $t ) {
					$categories[] = array(
						'slug'  => $t->slug,
						'label' => $t->name,
						'count' => (int) $t->count,
					);
				}
			}
		}

		$tags = array();
		if ( ! class_exists( 'Kinedio_Catalog_Visibility' ) || Kinedio_Catalog_Visibility::is_taxonomy_allowed( 'product_tag' ) ) {
			$tterms = get_terms(
				array(
					'taxonomy'   => 'product_tag',
					'hide_empty' => true,
					'number'     => max( 10, min( 200, $max_tag ) ),
					'orderby'    => 'count',
					'order'      => 'DESC',
				)
			);
			if ( ! is_wp_error( $tterms ) && is_array( $tterms ) ) {
				foreach ( $tterms as $t ) {
					$tags[] = array(
						'slug'  => $t->slug,
						'label' => $t->name,
						'count' => (int) $t->count,
					);
				}
			}
		}

		$attributes = array();
		foreach ( wc_get_attribute_taxonomies() as $attr ) {
			$tax = wc_attribute_taxonomy_name( $attr->attribute_name );
			if ( ! taxonomy_exists( $tax ) ) {
				continue;
			}
			if ( class_exists( 'Kinedio_Catalog_Visibility' ) && ! Kinedio_Catalog_Visibility::is_taxonomy_allowed( $tax ) ) {
				continue;
			}
			$vals = get_terms(
				array(
					'taxonomy'   => $tax,
					'hide_empty' => true,
					'number'     => max( 5, min( 100, $max_attr ) ),
					'orderby'    => 'count',
					'order'      => 'DESC',
				)
			);
			$list = array();
			if ( ! is_wp_error( $vals ) && is_array( $vals ) ) {
				foreach ( $vals as $v ) {
					$list[] = $v->slug;
				}
			}
			if ( ! empty( $list ) ) {
				$attributes[ $tax ] = $list;
			}
		}

		$custom_taxonomies = $this->build_custom_taxonomies( $max_custom );
		$custom_taxonomies = apply_filters( 'kinedio_snapshot_custom_taxonomies', $custom_taxonomies );

		$hash_src = wp_json_encode( array( $categories, $tags, $attributes, $custom_taxonomies ) );
		$version  = substr( sha1( (string) $hash_src ), 0, 12 );

		$truncated = count( $categories ) >= $max_cat - 1 || count( $tags ) >= $max_tag - 1;
		if ( ! $truncated ) {
			foreach ( $custom_taxonomies as $rows ) {
				if ( count( (array) $rows ) >= $max_custom - 1 ) {
					$truncated = true;
					break;
				}
			}
		}

		return array(
			'version'           => $version,
			'categories'        => $categories,
			'tags'              => $tags,
			'attributes'        => $attributes,
			'custom_taxonomies' => $custom_taxonomies,
			'truncated'         => $truncated,
		);
	}

	/**
	 * Terms for custom taxonomies registered on `product` (e.g. author, series), excluding cat/tag/pa_*.
	 *
	 * @param int $max_terms Term limit per taxonomy.
	 * @return array<string, array<int, array{slug:string,label:string,count:int}>>
	 */
	private function build_custom_taxonomies( $max_terms ) {
		$exclude = apply_filters(
			'kinedio_taxonomy_snapshot_exclude',
			array(
				'product_cat',
				'product_tag',
				'product_type',
				'product_visibility',
				'product_shipping_class',
				'pos_product_visibility',
			)
		);
		$exclude = array_map( 'sanitize_key', (array) $exclude );
		$out     = array();

		foreach ( get_object_taxonomies( 'product', 'names' ) as $tax ) {
			$tax = sanitize_key( (string) $tax );
			if ( '' === $tax || in_array( $tax, $exclude, true ) ) {
				continue;
			}
			if ( 0 === strpos( $tax, 'pa_' ) ) {
				continue;
			}
			if ( ! taxonomy_exists( $tax ) ) {
				continue;
			}
			if ( class_exists( 'Kinedio_Catalog_Visibility' ) && ! Kinedio_Catalog_Visibility::is_taxonomy_allowed( $tax ) ) {
				continue;
			}

			$terms = get_terms(
				array(
					'taxonomy'   => $tax,
					'hide_empty' => true,
					'number'     => max( 10, min( 200, (int) $max_terms ) ),
					'orderby'    => 'count',
					'order'      => 'DESC',
				)
			);
			if ( is_wp_error( $terms ) || empty( $terms ) || ! is_array( $terms ) ) {
				continue;
			}

			$rows = array();
			foreach ( $terms as $t ) {
				$rows[] = array(
					'slug'  => $t->slug,
					'label' => $t->name,
					'count' => (int) $t->count,
				);
			}
			$out[ $tax ] = $rows;
		}

		return $out;
	}
}

/**
 * Invalidate on taxonomy term changes.
 */
add_action(
	'saved_term',
	function ( $term_id, $tt_id, $taxonomy ) {
		if ( is_string( $taxonomy ) && is_object_in_taxonomy( 'product', $taxonomy ) ) {
			Kinedio_Taxonomy_Snapshot::bump_and_delete();
		}
	},
	10,
	3
);
