<?php
/**
 * Rows from real posts, for any list widget that has a `source` control.
 *
 * The Ledger widget could already read the restaurant menu (`MenuRows`) but nothing else —
 * its sources were `manual`, `menu_item` and `specials`, all of them restaurant-shaped. So
 * outside that vertical a list was whatever an author retyped into a repeater, which is the
 * whole reason a demo's "eight fares" or "six projects" could not be filtered, sorted, paged
 * or kept up to date: there was no query behind them to filter.
 *
 * This is the generic half. A row is built from a post through a small token language, so a
 * site's own post type and its own meta can drive a list without a widget per vertical:
 *
 *   {title} {excerpt} {date} {date:j M} {link} {author} {id}
 *   {meta:flight_depart}       a post meta value
 *   {term:destination}         the post's terms in a taxonomy, comma separated
 *   {price}                    WooCommerce price html, when the post is a product
 *
 * Anything not recognised is left alone, so "LIS → {meta:arrival}" is a template and a bare
 * "Direct" is a constant.
 *
 * The templates and the post type are widget settings, which Elementor lets roles without
 * `unfiltered_html` save, and the rows render for every visitor. So the query only reads
 * viewable post types (see ViewablePostType), and `{meta:…}` refuses protected keys — the
 * underscore-prefixed ones `is_protected_meta()` reports, where WooCommerce keeps order and
 * coupon internals and plugins keep tokens — unless the calling widget whitelists the key.
 * A refused token is left as typed, like an unknown one.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Services;

/**
 * Query posts, map them onto ledger rows.
 */
final class PostRows {

	/**
	 * The row keys a mapping may fill. `group` drives the sticky group heading.
	 *
	 * @var array<int, string>
	 */
	public const FIELDS = array( 'group', 'lead', 'title', 'meta', 'chip', 'value' );

	/**
	 * Build the rows.
	 *
	 * @param array<string, mixed> $args {
	 *     @type string               $post_type Post type. Default 'post'.
	 *     @type string               $taxonomy  Taxonomy to filter by. Optional.
	 *     @type array<int, string>   $terms     Term slugs/ids. Optional.
	 *     @type int                  $limit     Max rows. Default 10, 0 = all.
	 *     @type string               $orderby   date|title|menu_order|rand|meta_value|meta_value_num.
	 *     @type string               $order     ASC|DESC.
	 *     @type string               $meta_key  Ordering meta key, for the meta_value orders.
	 *     @type array<string,string> $map          Row key => template.
	 *     @type bool                 $image        Use the featured image.
	 *     @type bool                 $link         Link the row to the post.
	 *     @type array<int, string>   $allowed_meta Protected (underscore) meta keys `{meta:…}`
	 *                                              may read anyway. Default none.
	 * }
	 * @return array<int, array<string, mixed>>
	 */
	public static function rows( array $args = array() ): array {
		$a = array_merge(
			array(
				'post_type'    => 'post',
				'taxonomy'     => '',
				'terms'        => array(),
				'limit'        => 10,
				'orderby'      => 'date',
				'order'        => 'DESC',
				'meta_key'     => '',
				'map'          => array( 'title' => '{title}', 'meta' => '{excerpt}' ),
				'image'        => true,
				'link'         => true,
				'allowed_meta' => array(),
			),
			$args
		);

		$limit        = (int) $a['limit'];
		$allowed_meta = array_values( array_filter( (array) $a['allowed_meta'], 'is_string' ) );

		$q = array(
			'post_type'           => ViewablePostType::resolve( $a['post_type'] ),
			'post_status'         => 'publish',
			'posts_per_page'      => $limit > 0 ? $limit : -1,
			'orderby'             => (string) $a['orderby'],
			'order'               => 'ASC' === strtoupper( (string) $a['order'] ) ? 'ASC' : 'DESC',
			'ignore_sticky_posts' => true,
			// A list widget is chrome on a page that has already run its own query; without
			// this a paged archive silently shows page 2 of the ledger.
			'no_found_rows'       => true,
		);

		if ( in_array( $a['orderby'], array( 'meta_value', 'meta_value_num' ), true ) && '' !== $a['meta_key'] ) {
			$q['meta_key'] = (string) $a['meta_key']; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- the author chose to order by it.
		}

		$terms = array_values( array_filter( array_map( 'strval', (array) $a['terms'] ) ) );

		if ( '' !== $a['taxonomy'] && ! empty( $terms ) ) {
			$q['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- a filtered list is the point.
				array(
					'taxonomy' => (string) $a['taxonomy'],
					'field'    => is_numeric( $terms[0] ) ? 'term_id' : 'slug',
					'terms'    => $terms,
				),
			);
		}

		$posts = get_posts( $q );
		$rows  = array();

		foreach ( $posts as $post ) {
			$row = array();

			foreach ( self::FIELDS as $field ) {
				$template = (string) ( $a['map'][ $field ] ?? '' );

				if ( '' === $template ) {
					continue;
				}

				$value = self::resolve( $template, $post, $allowed_meta );

				if ( '' !== $value ) {
					$row[ $field ] = $value;
				}
			}

			if ( empty( $row ) ) {
				continue;
			}

			if ( $a['image'] ) {
				$thumb = (int) get_post_thumbnail_id( $post->ID );

				if ( $thumb > 0 ) {
					$row['image'] = array( 'id' => $thumb, 'url' => (string) wp_get_attachment_image_url( $thumb, 'medium' ) );
				}
			}

			if ( $a['link'] ) {
				$row['link'] = (string) get_permalink( $post );
			}

			$row['post_id'] = $post->ID;
			$rows[]         = $row;
		}

		return $rows;
	}

	/**
	 * Replace the tokens in one template against one post.
	 *
	 * @param string             $template     Template.
	 * @param \WP_Post           $post         Post.
	 * @param array<int, string> $allowed_meta Protected meta keys the caller whitelisted.
	 * @return string
	 */
	private static function resolve( string $template, \WP_Post $post, array $allowed_meta = array() ): string {
		if ( ! str_contains( $template, '{' ) ) {
			return $template;
		}

		$out = preg_replace_callback(
			'/\{([a-z_]+)(?::([^}]*))?\}/',
			static function ( array $m ) use ( $post, $allowed_meta ): string {
				$arg = $m[2] ?? '';

				switch ( $m[1] ) {
					case 'title':
						return get_the_title( $post );
					case 'excerpt':
						return wp_strip_all_tags( get_the_excerpt( $post ) );
					case 'date':
						return (string) get_the_date( '' !== $arg ? $arg : '', $post );
					case 'link':
						return (string) get_permalink( $post );
					case 'author':
						return (string) get_the_author_meta( 'display_name', (int) $post->post_author );
					case 'id':
						return (string) $post->ID;
					case 'meta':
						if ( '' === $arg ) {
							return '';
						}

						// Protected meta is internal state, not content: left as typed unless
						// the widget named the key.
						if ( is_protected_meta( $arg, 'post' ) && ! in_array( $arg, $allowed_meta, true ) ) {
							return $m[0];
						}

						$value = get_post_meta( $post->ID, $arg, true );

						return is_scalar( $value ) ? (string) $value : '';
					case 'term':
						$names = get_the_terms( $post, $arg );

						return is_array( $names ) ? implode( ', ', wp_list_pluck( $names, 'name' ) ) : '';
					case 'price':
						if ( function_exists( 'wc_get_product' ) ) {
							$product = wc_get_product( $post->ID );

							if ( $product instanceof \WC_Product ) {
								return wp_strip_all_tags( $product->get_price_html() );
							}
						}

						return '';
				}

				// An unknown token is left as the author typed it: silently blanking it is how
				// a typo becomes an empty column nobody can explain.
				return $m[0];
			},
			$template
		);

		return trim( (string) $out );
	}

	/**
	 * Public post types, for the widget's SELECT.
	 *
	 * @return array<string, string>
	 */
	public static function post_type_choices(): array {
		$out = array();

		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( 'attachment' === $type->name ) {
				continue;
			}

			$out[ $type->name ] = $type->labels->singular_name ?? $type->name;
		}

		return $out;
	}

	/**
	 * Public taxonomies, for the widget's SELECT.
	 *
	 * @return array<string, string>
	 */
	public static function taxonomy_choices(): array {
		$out = array( '' => __( 'No filter', 'sweipe-widgets-for-elementor' ) );

		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $tax ) {
			$out[ $tax->name ] = $tax->labels->singular_name ?? $tax->name;
		}

		return $out;
	}
}
