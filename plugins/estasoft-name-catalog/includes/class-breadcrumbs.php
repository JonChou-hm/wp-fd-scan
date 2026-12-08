<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Breadcrumbs for name pages, browse pages, and gender/origin/root pages.
 *
 * The trail is built ONCE and used for both the visible navigation and the
 * BreadcrumbList structured data. That is deliberate: search engines expect
 * structured data to describe what visitors can actually see on the page,
 * so the two must never drift apart. Previously the trail existed only on
 * name pages, hand-written inside the template.
 */
class WPNED_Breadcrumbs {

	/**
	 * The trail for whatever page is being viewed.
	 *
	 * @return array[] Each: array('name' => string, 'url' => string). The
	 *                 last entry is the current page. Empty on other pages.
	 */
	public static function trail() {
		$home = array(
			'name' => __( 'Home', 'estasoft-name-catalog' ),
			'url'  => home_url( '/' ),
		);

		if ( is_singular( 'wpned_name' ) ) {
			$post  = get_queried_object();
			$trail = array( $home );

			if ( $post instanceof WP_Post ) {
				$genders = get_the_terms( $post->ID, 'wpned_gender' );
				if ( $genders && ! is_wp_error( $genders ) && ! empty( $genders ) ) {
					$link = get_term_link( $genders[0] );
					if ( ! is_wp_error( $link ) ) {
						$trail[] = array(
							/* translators: %s: gender term name, e.g. "Female" */
							'name' => sprintf( __( '%s Names', 'estasoft-name-catalog' ), $genders[0]->name ),
							'url'  => $link,
						);
					}
				}
				$trail[] = array(
					'name' => get_the_title( $post ),
					'url'  => get_permalink( $post ),
				);
			}

			return $trail;
		}

		if ( is_tax( WPNED_Taxonomies::browse_taxonomies() ) ) {
			$term = get_queried_object();
			if ( ! $term instanceof WP_Term ) {
				return array();
			}
			$link = get_term_link( $term );

			return array(
				$home,
				array(
					'name' => __( 'Browse Names', 'estasoft-name-catalog' ),
					'url'  => (string) get_post_type_archive_link( 'wpned_name' ),
				),
				array(
					'name' => $term->name,
					'url'  => is_wp_error( $link ) ? '' : $link,
				),
			);
		}

		if ( is_post_type_archive( 'wpned_name' ) ) {
			return array(
				$home,
				array(
					'name' => __( 'Browse Names', 'estasoft-name-catalog' ),
					'url'  => (string) get_post_type_archive_link( 'wpned_name' ),
				),
			);
		}

		return array();
	}

	/**
	 * The visible breadcrumb navigation.
	 *
	 * @param array[] $trail From trail().
	 * @return string Escaped HTML ('' for fewer than two entries).
	 */
	public static function render( array $trail ) {
		if ( count( $trail ) < 2 ) {
			return '';
		}

		$html = '<nav class="wpned-breadcrumbs" aria-label="' . esc_attr__( 'Breadcrumb', 'estasoft-name-catalog' ) . '">';
		$last = count( $trail ) - 1;

		foreach ( $trail as $i => $crumb ) {
			if ( $i > 0 ) {
				$html .= '<span aria-hidden="true"> / </span>';
			}
			if ( $i === $last || '' === $crumb['url'] ) {
				$html .= '<span class="wpned-breadcrumb-current">' . esc_html( $crumb['name'] ) . '</span>';
			} else {
				$html .= '<a href="' . esc_url( $crumb['url'] ) . '">' . esc_html( $crumb['name'] ) . '</a>';
			}
		}

		return $html . '</nav>';
	}

	/**
	 * The BreadcrumbList schema.org node for a trail.
	 *
	 * @param array[] $trail From trail().
	 * @return array|null Null when there is nothing worth marking up.
	 */
	public static function schema_node( array $trail ) {
		if ( count( $trail ) < 2 ) {
			return null;
		}

		$items = array();
		foreach ( array_values( $trail ) as $i => $crumb ) {
			$item = array(
				'@type'    => 'ListItem',
				'position' => $i + 1,
				'name'     => $crumb['name'],
			);
			if ( '' !== $crumb['url'] ) {
				$item['item'] = $crumb['url'];
			}
			$items[] = $item;
		}

		return array(
			'@type'           => 'BreadcrumbList',
			'itemListElement' => $items,
		);
	}
}
