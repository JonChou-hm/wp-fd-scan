<?php
/**
 * Links to taxonomy archives consistent with the search_catalog input.
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Catalog_Archive_Links
 */
class Kinedio_Catalog_Archive_Links {

	/**
	 * Build up to N public links to terms used in the search filters.
	 *
	 * @param array $input search_catalog tool input (category_slugs, tag_slugs, attributes, …).
	 * @return array<int,array{url:string,label:string}>
	 */
	public static function build( array $input ) {
		$out       = array();
		$seen_urls = array();
		$max       = (int) apply_filters( 'kinedio_max_archive_links', 3 );
		$max       = max( 1, min( 8, $max ) );

		if ( ! empty( $input['category_slugs'] ) && is_array( $input['category_slugs'] ) ) {
			foreach ( $input['category_slugs'] as $slug ) {
				if ( count( $out ) >= $max ) {
					break;
				}
				self::push_term( $out, $seen_urls, 'product_cat', $slug );
			}
		}

		if ( count( $out ) < $max && ! empty( $input['tag_slugs'] ) && is_array( $input['tag_slugs'] ) ) {
			foreach ( $input['tag_slugs'] as $slug ) {
				if ( count( $out ) >= $max ) {
					break;
				}
				self::push_term( $out, $seen_urls, 'product_tag', $slug );
			}
		}

		if ( count( $out ) < $max && ! empty( $input['attributes'] ) && is_array( $input['attributes'] ) ) {
			foreach ( $input['attributes'] as $tax => $slugs ) {
				if ( count( $out ) >= $max ) {
					break;
				}
				$tax = sanitize_key( (string) $tax );
				if ( '' === $tax || ! is_array( $slugs ) ) {
					continue;
				}
				foreach ( $slugs as $slug ) {
					if ( count( $out ) >= $max ) {
						break 2;
					}
					self::push_term( $out, $seen_urls, $tax, $slug );
				}
			}
		}

		return apply_filters( 'kinedio_catalog_archive_links', $out, $input );
	}

	/**
	 * Add a term when its archive is browseable.
	 *
	 * @param array<int,array{url:string,label:string}> $out       In/out list.
	 * @param array<string,true>                        $seen_urls URLs already included.
	 * @param string                                    $taxonomy  Taxonomy.
	 * @param mixed                                     $slug      Term slug.
	 * @return void
	 */
	private static function push_term( array &$out, array &$seen_urls, $taxonomy, $slug ) {
		$slug = sanitize_title( (string) $slug );
		if ( '' === $slug ) {
			return;
		}
		if ( ! self::taxonomy_ok_for_products( $taxonomy ) ) {
			return;
		}
		$term = get_term_by( 'slug', $slug, $taxonomy );
		if ( ! $term || is_wp_error( $term ) ) {
			return;
		}
		$link = get_term_link( $term );
		if ( is_wp_error( $link ) ) {
			return;
		}
		$url = (string) $link;
		if ( isset( $seen_urls[ $url ] ) ) {
			return;
		}
		$seen_urls[ $url ] = true;
		$out[]             = array(
			'url'   => esc_url_raw( $url ),
			'label' => $term->name,
		);
	}

	/**
	 * Taxonomy registered, attached to products, with a browseable archive.
	 *
	 * Also used by search_catalog to align filters with archive links.
	 *
	 * @param string $taxonomy Taxonomy slug.
	 * @return bool
	 */
	public static function taxonomy_ok_for_products( $taxonomy ) {
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return false;
		}
		if ( ! is_object_in_taxonomy( 'product', $taxonomy ) ) {
			return false;
		}
		if ( class_exists( 'Kinedio_Catalog_Visibility' ) && ! Kinedio_Catalog_Visibility::is_taxonomy_allowed( $taxonomy ) ) {
			return false;
		}
		if ( function_exists( 'is_taxonomy_viewable' ) ) {
			return (bool) is_taxonomy_viewable( $taxonomy );
		}
		$obj = get_taxonomy( $taxonomy );
		return $obj && ! empty( $obj->public );
	}
}
