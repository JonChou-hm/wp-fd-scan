<?php
/**
 * Shared breadcrumb items and rendering.
 *
 * @package EMIANO_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Builds and renders breadcrumbs. */
class EMIANO_SEO_Breadcrumbs {
	/** Register assets and the dynamic block. */
	public static function register() {
		wp_register_style( 'emiano-seo-breadcrumbs', EMIANO_SEO_PLUGIN_URL . 'assets/css/breadcrumbs.css', array(), EMIANO_SEO_VERSION );
		register_block_type( EMIANO_SEO_PLUGIN_DIR . 'blocks/breadcrumbs', array( 'render_callback' => array( __CLASS__, 'render' ) ) );
		wp_set_script_translations( 'emiano-seo-breadcrumbs-editor-script', 'emiano-seo', EMIANO_SEO_PLUGIN_DIR . 'languages' );
		$settings = EMIANO_SEO_Settings::get();
		wp_add_inline_script(
			'emiano-seo-breadcrumbs-editor-script',
			'window.emiano_seo_breadcrumbs = ' . wp_json_encode(
				array(
					'home'      => '' !== $settings['breadcrumb_home'] ? $settings['breadcrumb_home'] : __( 'Home', 'emiano-seo' ),
					'separator' => $settings['breadcrumb_separator'],
				),
				JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
			) . ';',
			'before'
		);
	}

	/** Return a published page ID, or zero.
	 * @param mixed $value Page ID.
	 */
	public static function page_id( $value ) {
		$id = is_scalar( $value ) ? filter_var( $value, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) ) : false;
		return $id && 'page' === get_post_type( $id ) && 'publish' === get_post_status( $id ) ? (int) $id : 0;
	}

	/** Return a page and its ancestors.
	 * @param int $id Page ID.
	 */
	private static function pages( $id ) {
		$items = array();
		foreach ( array_merge( array_reverse( get_post_ancestors( $id ) ), array( $id ) ) as $page_id ) {
			$items[] = array( 'name' => wp_strip_all_tags( get_the_title( $page_id ) ), 'url' => get_permalink( $page_id ) );
		}
		return $items;
	}

	/** Return a term and its hierarchical ancestors.
	 * @param WP_Term $term Current term.
	 */
	private static function terms( $term ) {
		$items = array();
		$ids = is_taxonomy_hierarchical( $term->taxonomy ) ? array_reverse( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) ) : array();
		$ids[] = $term->term_id;
		foreach ( $ids as $id ) {
			$object = get_term( $id, $term->taxonomy );
			$url = get_term_link( $object );
			if ( ! is_wp_error( $url ) ) {
				$items[] = array( 'name' => $object->name, 'url' => $url );
			}
		}
		return $items;
	}

	/** Return breadcrumb names and first-page URLs for the current query. */
	public static function items() {
		if ( is_front_page() ) {
			return array();
		}
		$settings = EMIANO_SEO_Settings::get();
		$items = array( array( 'name' => '' !== $settings['breadcrumb_home'] ? $settings['breadcrumb_home'] : __( 'Home', 'emiano-seo' ), 'url' => home_url( '/' ) ) );
		$object = get_queried_object();
		if ( is_home() ) {
			$id = (int) get_option( 'page_for_posts' );
			if ( $id ) {
				$items[] = array( 'name' => wp_strip_all_tags( get_the_title( $id ) ), 'url' => get_permalink( $id ) );
			}
		} elseif ( is_singular() && $object instanceof WP_Post ) {
			if ( 'page' === $object->post_type ) {
				$items = array_merge( $items, self::pages( $object->ID ) );
			} else {
				if ( 'post' === $object->post_type ) {
					$categories = get_the_category( $object->ID );
					if ( $categories ) {
						usort( $categories, static function ( $a, $b ) { return $a->term_id <=> $b->term_id; } );
						$items = array_merge( $items, self::terms( $categories[0] ) );
					}
				} else {
					$type = get_post_type_object( $object->post_type );
					$url = $type && $type->has_archive ? get_post_type_archive_link( $type->name ) : false;
					if ( $url ) {
						$items[] = array( 'name' => $type->labels->name, 'url' => $url );
					}
				}
				$items[] = array( 'name' => wp_strip_all_tags( get_the_title( $object ) ), 'url' => get_permalink( $object ) );
			}
		} elseif ( ( is_category() || is_tag() || is_tax() ) && $object instanceof WP_Term ) {
			$items = array_merge( $items, self::terms( $object ) );
		} elseif ( is_post_type_archive() && $object instanceof WP_Post_Type ) {
			$items[] = array( 'name' => $object->labels->name, 'url' => get_post_type_archive_link( $object->name ) );
		} elseif ( is_author() && $object instanceof WP_User ) {
			$id = self::page_id( $settings['breadcrumb_author_page'] );
			if ( $id ) {
				$items = array_merge( $items, self::pages( $id ) );
			}
			$items[] = array( 'name' => $object->display_name, 'url' => get_author_posts_url( $object->ID ) );
		} elseif ( is_date() ) {
			$year = (int) get_query_var( 'year' );
			$month = (int) get_query_var( 'monthnum' );
			$day = (int) get_query_var( 'day' );
			$date = (string) get_query_var( 'm' );
			if ( preg_match( '/^(?:[0-9]{4}|[0-9]{6}|[0-9]{8})$/D', $date ) ) {
				$year = $year ? $year : (int) substr( $date, 0, 4 );
				$month = $month ? $month : (int) substr( $date, 4, 2 );
				$day = $day ? $day : (int) substr( $date, 6, 2 );
			}
			if ( $year ) {
				/* translators: Breadcrumb date format showing only the year, e.g. Y. */
				$items[] = array( 'name' => wp_date( _x( 'Y', 'breadcrumb year format', 'emiano-seo' ), gmmktime( 0, 0, 0, 1, 1, $year ), new DateTimeZone( 'UTC' ) ), 'url' => get_year_link( $year ) );
				if ( $month ) {
					/* translators: Breadcrumb date format showing only the month name, e.g. F. */
					$items[] = array( 'name' => wp_date( _x( 'F', 'breadcrumb month format', 'emiano-seo' ), gmmktime( 0, 0, 0, $month, 1, $year ), new DateTimeZone( 'UTC' ) ), 'url' => get_month_link( $year, $month ) );
					if ( $day ) {
						/* translators: Breadcrumb date format showing only the day of the month, e.g. j. */
						$items[] = array( 'name' => wp_date( _x( 'j', 'breadcrumb day format', 'emiano-seo' ), gmmktime( 0, 0, 0, $month, $day, $year ), new DateTimeZone( 'UTC' ) ), 'url' => get_day_link( $year, $month, $day ) );
					}
				}
			}
		} elseif ( is_search() ) {
			/* translators: %s: Search query. */
			$items[] = array( 'name' => sprintf( __( 'Search results for %s', 'emiano-seo' ), get_search_query( false ) ), 'url' => '' );
		} elseif ( is_404() ) {
			$items[] = array( 'name' => __( 'Page not found', 'emiano-seo' ), 'url' => '' );
		}
		return count( $items ) > 1 ? $items : array();
	}

	/** Return escaped breadcrumb HTML. */
	public static function render() {
		$items = self::items();
		if ( ! $items ) {
			return '';
		}
		$settings = EMIANO_SEO_Settings::get();
		$html = '<nav class="emiano-seo-breadcrumbs" aria-label="' . esc_attr__( 'Breadcrumbs', 'emiano-seo' ) . '"><ol>';
		$last = count( $items ) - 1;
		foreach ( $items as $index => $item ) {
			$html .= '<li>';
			if ( $index ) {
				$html .= '<span class="emiano-seo-breadcrumbs__sep" aria-hidden="true">' . esc_html( $settings['breadcrumb_separator'] ) . '</span>';
			}
			$html .= $index === $last ? '<span aria-current="page">' . esc_html( $item['name'] ) . '</span>' : '<a href="' . esc_url( $item['url'] ) . '">' . esc_html( $item['name'] ) . '</a>';
			$html .= '</li>';
		}
		return $html . '</ol></nav>';
	}
}

/** Output breadcrumbs at the call site. */
function emiano_seo_breadcrumbs() {
	$html = EMIANO_SEO_Breadcrumbs::render();
	if ( '' !== $html ) {
		wp_enqueue_style( 'emiano-seo-breadcrumbs' );
		// All dynamic values are escaped in render().
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $html;
	}
}
