<?php
/**
 * Renders the accordion markup (shared by block, shortcode and widget).
 *
 * @package CategoryAccordionForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Tpcafw_Renderer {

	/**
	 * Number of accordions rendered during this request (for unique IDs).
	 *
	 * @var int
	 */
	private static $instances = 0;

	/**
	 * Render an accordion.
	 *
	 * @param array $args Raw settings; they are sanitized here.
	 * @return string HTML (every dynamic part is escaped while building).
	 */
	public static function render( $args ) {
		$args = apply_filters( 'tpcafw_args', Tpcafw_Options::sanitize( $args ) );

		wp_enqueue_style( 'tpcafw-frontend' );
		wp_enqueue_script( 'tpcafw-frontend' );

		++self::$instances;
		$uid  = 'tpcafw-' . self::$instances;
		$data = Tpcafw_Tree::get( $args );
		$flat = $data['flat'];

		// Which top-level items to start from.
		if ( '' !== $args['include'] ) {
			$roots = array();
			foreach ( explode( ',', $args['include'] ) as $id ) {
				if ( isset( $flat[ (int) $id ] ) ) {
					$roots[] = (int) $id;
				}
			}
			$roots = Tpcafw_Tree::sort_ids( $roots, $args, $flat );
		} else {
			$roots = isset( $data['children'][ $args['parent'] ] ) ? $data['children'][ $args['parent'] ] : array();
		}

		$excluded = array_map( 'intval', array_filter( explode( ',', $args['exclude'] ) ) );
		if ( $args['hide_uncategorized'] ) {
			$excluded[] = (int) get_option( 'default_product_cat' );
		}

		// Current category / ancestors for auto-open + active state.
		$current   = self::current_ids();
		$ancestors = array();
		foreach ( $current as $current_id ) {
			$parent_id = isset( $flat[ $current_id ] ) ? $flat[ $current_id ]['parent'] : 0;
			$guard     = 0;
			while ( $parent_id && isset( $flat[ $parent_id ] ) && $guard < 20 ) {
				$ancestors[ $parent_id ] = true;
				$parent_id               = $flat[ $parent_id ]['parent'];
				++$guard;
			}
		}

		$ctx = array(
			'args'       => $args,
			'data'       => $data,
			'uid'        => $uid,
			'excluded'   => $excluded,
			'current'    => array_flip( $current ),
			'ancestors'  => $ancestors,
			'is_archive' => is_tax( 'product_cat' ),
		);

		$items = '';
		foreach ( $roots as $root_id ) {
			$items .= self::node( $root_id, 0, $ctx );
		}

		if ( '' === $items ) {
			return '<p class="tpcafw-empty">' . esc_html__( 'No categories found.', 'category-accordion-for-woocommerce' ) . '</p>';
		}

		$style = sprintf(
			'--tpcafw-font-size:%dpx;--tpcafw-text:%s;--tpcafw-hover:%s;--tpcafw-active:%s;--tpcafw-border:%s;--tpcafw-speed:%dms;',
			$args['font_size'],
			$args['text_color'],
			$args['hover_color'],
			$args['active_color'],
			$args['border_color'],
			$args['speed']
		);

		$html  = '<div id="' . esc_attr( $uid ) . '" class="tpcafw tpcafw--icon-' . esc_attr( $args['icon'] ) . '"';
		$html .= ' data-speed="' . esc_attr( $args['speed'] ) . '" data-multiple="' . ( $args['multiple'] ? '1' : '0' ) . '"';
		$html .= ' style="' . esc_attr( $style ) . '">';
		$html .= '<ul class="tpcafw-list tp-woo-category-accordion">' . $items . '</ul>';
		$html .= '</div>';

		return apply_filters( 'tpcafw_html', $html, $args );
	}

	/**
	 * Term IDs of the category (archive) or product categories (single product) being viewed.
	 *
	 * @return int[]
	 */
	private static function current_ids() {
		$ids = array();
		if ( is_tax( 'product_cat' ) ) {
			$ids[] = (int) get_queried_object_id();
		} elseif ( is_singular( 'product' ) ) {
			$terms = wp_get_post_terms( get_queried_object_id(), 'product_cat', array( 'fields' => 'ids' ) );
			if ( ! is_wp_error( $terms ) ) {
				$ids = array_map( 'intval', $terms );
			}
		}
		return $ids;
	}

	/**
	 * Render one category and (recursively) its children.
	 *
	 * @param int   $id    Term ID.
	 * @param int   $depth Depth, 0 for top level.
	 * @param array $ctx   Render context.
	 * @return string
	 */
	private static function node( $id, $depth, array $ctx ) {
		$args = $ctx['args'];
		$flat = $ctx['data']['flat'];

		if ( ! isset( $flat[ $id ] ) || in_array( $id, $ctx['excluded'], true ) ) {
			return '';
		}
		if ( $args['hide_empty'] && empty( $ctx['data']['totals'][ $id ] ) ) {
			return '';
		}

		$term = $flat[ $id ];

		// Children (respecting max depth).
		$kids_html = '';
		$can_nest  = ( 0 === $args['max_depth'] || ( $depth + 1 ) < $args['max_depth'] );
		if ( $can_nest && ! empty( $ctx['data']['children'][ $id ] ) ) {
			foreach ( $ctx['data']['children'][ $id ] as $child_id ) {
				$kids_html .= self::node( $child_id, $depth + 1, $ctx );
			}
		}
		$has_children = ( '' !== $kids_html );

		$url = get_term_link( $id, 'product_cat' );
		if ( is_wp_error( $url ) ) {
			$url = '#';
		}

		$is_current  = isset( $ctx['current'][ $id ] );
		$is_ancestor = isset( $ctx['ancestors'][ $id ] );
		$is_open     = $has_children && ( 'all' === $args['default_open'] || ( 'current' === $args['default_open'] && ( $is_current || $is_ancestor ) ) );

		$classes = array( 'tpcafw-item' );
		if ( $has_children ) {
			$classes[] = 'has-children';
			$classes[] = 'has-subcategories';
		}
		if ( $is_current ) {
			$classes[] = 'is-current';
		}
		if ( $is_ancestor ) {
			$classes[] = 'is-ancestor';
		}
		if ( $is_open ) {
			$classes[] = 'is-open';
		}

		$label = '';
		if ( $args['show_image'] && $term['thumb'] ) {
			$label .= wp_get_attachment_image(
				$term['thumb'],
				array( 28, 28 ),
				false,
				array(
					'class'   => 'tpcafw-thumb',
					'alt'     => '',
					'loading' => 'lazy',
				)
			);
		}
		$label .= '<span class="tpcafw-label">' . esc_html( $term['name'] ) . '</span>';
		if ( $args['show_count'] ) {
			$label .= '<span class="tpcafw-count">(' . (int) $term['count'] . ')</span>';
		}

		$html  = '<li class="' . esc_attr( implode( ' ', $classes ) ) . '">';
		$html .= '<div class="tpcafw-row">';
		$html .= '<a class="tpcafw-link" href="' . esc_url( $url ) . '"' . ( ( $is_current && $ctx['is_archive'] ) ? ' aria-current="page"' : '' ) . '>' . $label . '</a>';

		if ( $has_children ) {
			$sub_id = $ctx['uid'] . '-sub-' . $id;

			/* translators: %s: category name. */
			$aria = sprintf( __( 'Toggle subcategories of %s', 'category-accordion-for-woocommerce' ), wp_specialchars_decode( $term['name'] ) );

			$html .= '<button type="button" class="tpcafw-toggle" aria-expanded="' . ( $is_open ? 'true' : 'false' ) . '" aria-controls="' . esc_attr( $sub_id ) . '" aria-label="' . esc_attr( $aria ) . '"><span class="tpcafw-icon" aria-hidden="true"></span></button>';
			$html .= '</div>';

			$html .= '<ul class="tpcafw-sub" id="' . esc_attr( $sub_id ) . '"' . ( $is_open ? '' : ' hidden' ) . '>';
			if ( $args['show_view_all'] ) {
				$html .= '<li class="tpcafw-item tpcafw-view-all"><div class="tpcafw-row"><a class="tpcafw-link" href="' . esc_url( $url ) . '">' . esc_html__( 'View all', 'category-accordion-for-woocommerce' ) . '</a></div></li>';
			}
			$html .= $kids_html . '</ul>';
		} else {
			$html .= '</div>';
		}

		$html .= '</li>';

		return $html;
	}
}
