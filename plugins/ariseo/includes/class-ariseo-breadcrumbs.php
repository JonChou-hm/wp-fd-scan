<?php
/**
 * Breadcrumbs: trail builder, HTML, shortcode and block.
 *
 * @package AriSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Breadcrumbs.
 */
class AriSEO_Breadcrumbs {

	/**
	 * Cached trail for the main query.
	 *
	 * @var array|null
	 */
	private static $trail = null;

	/**
	 * Hook in.
	 */
	public static function init() {
		add_shortcode( 'ariseo_breadcrumbs', array( __CLASS__, 'shortcode' ) );
		add_action( 'init', array( __CLASS__, 'register_block' ) );
		// Keep breadcrumbs working after switching from Rank Math or Yoast SEO.
		add_action( 'init', array( __CLASS__, 'legacy_shortcodes' ), 99 );
	}

	/**
	 * Forget the cached trail.
	 */
	public static function reset() {
		self::$trail = null;
	}

	/**
	 * Shortcodes other SEO plugins used, registered only when those plugins are gone.
	 */
	public static function legacy_shortcodes() {
		foreach ( array( 'rank_math_breadcrumb', 'wpseo_breadcrumb', 'aioseo_breadcrumbs', 'seopress_breadcrumbs' ) as $tag ) {
			if ( ! shortcode_exists( $tag ) ) {
				add_shortcode( $tag, array( __CLASS__, 'shortcode' ) );
			}
		}
	}

	/**
	 * Register the block (server rendered).
	 */
	public static function register_block() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		register_block_type(
			ARISEO_DIR . 'blocks/breadcrumbs',
			array(
				'render_callback' => array( __CLASS__, 'render_block' ),
			)
		);
	}

	/**
	 * Block render callback.
	 *
	 * @param array $attributes Attributes.
	 * @return string
	 */
	public static function render_block( $attributes = array() ) {
		$html = self::render();
		if ( '' === $html ) {
			if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
				// Editor preview in a template has no real page; show an example.
				return '<nav class="ariseo-breadcrumbs"><ol><li><a href="#">' . esc_html( self::home_label() ) . '</a></li><li><span class="ariseo-breadcrumbs__sep" aria-hidden="true">' . esc_html( AriSEO_Options::get( 'bc_sep' ) ) . '</span> <span aria-current="page">' . esc_html__( 'Current page', 'ariseo' ) . '</span></li></ol></nav>';
			}
			return '';
		}
		$wrapper = function_exists( 'get_block_wrapper_attributes' ) ? get_block_wrapper_attributes() : '';
		return '<div ' . $wrapper . '>' . $html . '</div>';
	}

	/**
	 * Shortcode callback.
	 *
	 * @return string
	 */
	public static function shortcode() {
		return self::render();
	}

	/**
	 * Home label.
	 *
	 * @return string
	 */
	public static function home_label() {
		$label = trim( (string) AriSEO_Options::get( 'bc_home' ) );
		return '' !== $label ? $label : __( 'Home', 'ariseo' );
	}

	/**
	 * Trail for the current page.
	 *
	 * @return array[] List of [ 'label' => string, 'url' => string ].
	 */
	public static function trail() {
		if ( null !== self::$trail ) {
			return self::$trail;
		}
		$ctx   = AriSEO_Context::current();
		$trail = array();

		if ( AriSEO_Options::get( 'bc_show_home' ) || 'front' === $ctx['kind'] ) {
			$trail[] = array(
				'label' => self::home_label(),
				'url'   => AriSEO_Multilingual::home_url(),
			);
		}

		switch ( $ctx['kind'] ) {
			case 'blog':
				$trail[] = self::post_crumb( $ctx['post'] );
				break;
			case 'singular':
				$trail = array_merge( $trail, self::post_parents( $ctx['post'] ) );
				$trail[] = self::post_crumb( $ctx['post'] );
				break;
			case 'term':
				$term  = $ctx['term'];
				$trail = array_merge( $trail, self::taxonomy_root( $term->taxonomy ) );
				foreach ( array_reverse( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) ) as $parent_id ) {
					$parent = get_term( $parent_id, $term->taxonomy );
					if ( $parent instanceof WP_Term ) {
						$trail[] = self::term_crumb( $parent );
					}
				}
				$trail[] = self::term_crumb( $term );
				break;
			case 'pt_archive':
				$trail[] = array(
					'label' => $ctx['pt']->labels->name,
					'url'   => (string) get_post_type_archive_link( $ctx['pt']->name ),
				);
				break;
			case 'author':
				$trail[] = array(
					'label' => $ctx['user']->display_name,
					'url'   => get_author_posts_url( $ctx['user']->ID ),
				);
				break;
			case 'date':
				$year    = (int) get_query_var( 'year' );
				$month   = (int) get_query_var( 'monthnum' );
				$day     = (int) get_query_var( 'day' );
				$trail[] = array(
					'label' => (string) $year,
					'url'   => get_year_link( $year ),
				);
				if ( $month ) {
					$trail[] = array(
						'label' => wp_date( 'F', mktime( 0, 0, 0, $month, 1, $year ) ),
						'url'   => get_month_link( $year, $month ),
					);
				}
				if ( $day ) {
					$trail[] = array(
						'label' => (string) $day,
						'url'   => get_day_link( $year, $month, $day ),
					);
				}
				break;
			case 'search':
				$trail[] = array(
					/* translators: %s: search phrase */
					'label' => sprintf( __( 'Search results for “%s”', 'ariseo' ), $ctx['search'] ),
					'url'   => get_search_link( $ctx['search'] ),
				);
				break;
			case '404':
				$trail[] = array(
					'label' => __( 'Page not found', 'ariseo' ),
					'url'   => '',
				);
				break;
		}

		if ( $ctx['paged'] > 1 && in_array( $ctx['kind'], array( 'blog', 'term', 'pt_archive', 'author', 'date', 'search' ), true ) ) {
			$trail[] = array(
				/* translators: %d: page number */
				'label' => sprintf( __( 'Page %d', 'ariseo' ), $ctx['paged'] ),
				'url'   => $ctx['url'],
			);
		}

		/**
		 * Filter the breadcrumb trail.
		 *
		 * @param array[] $trail Items with label and url.
		 * @param array   $ctx   Context.
		 */
		self::$trail = apply_filters( 'ariseo_breadcrumb_trail', $trail, $ctx );
		return self::$trail;
	}

	/**
	 * Crumb for a post.
	 *
	 * @param WP_Post $post Post.
	 * @return array
	 */
	private static function post_crumb( WP_Post $post ) {
		$label = AriSEO_Meta::post( $post->ID, 'bc_title' );
		return array(
			'label' => '' !== $label ? $label : AriSEO_Vars::post_title( $post ),
			'url'   => get_permalink( $post ),
		);
	}

	/**
	 * Crumb for a term.
	 *
	 * @param WP_Term $term Term.
	 * @return array
	 */
	private static function term_crumb( WP_Term $term ) {
		$label = AriSEO_Meta::term( $term->term_id, 'bc_title' );
		$link  = get_term_link( $term );
		return array(
			'label' => '' !== $label ? $label : AriSEO_Vars::term_name( $term ),
			'url'   => is_wp_error( $link ) ? '' : $link,
		);
	}

	/**
	 * Blog page or post type archive that sits above a taxonomy.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return array[]
	 */
	private static function taxonomy_root( $taxonomy ) {
		$tax = get_taxonomy( $taxonomy );
		if ( ! $tax || empty( $tax->object_type ) ) {
			return array();
		}
		return self::post_type_root( reset( $tax->object_type ) );
	}

	/**
	 * Blog page for posts, archive for custom post types.
	 *
	 * @param string $post_type Post type.
	 * @return array[]
	 */
	private static function post_type_root( $post_type ) {
		if ( 'post' === $post_type ) {
			$blog = (int) get_option( 'page_for_posts' );
			if ( $blog && 'page' === get_option( 'show_on_front' ) && AriSEO_Options::get( 'bc_show_blog' ) ) {
				$page = get_post( $blog );
				if ( $page ) {
					return array( self::post_crumb( $page ) );
				}
			}
			return array();
		}
		$obj = get_post_type_object( $post_type );
		if ( $obj && $obj->has_archive ) {
			$link = get_post_type_archive_link( $post_type );
			if ( $link ) {
				return array(
					array(
						'label' => $obj->labels->name,
						'url'   => $link,
					),
				);
			}
		}
		return array();
	}

	/**
	 * Items between Home and a post.
	 *
	 * @param WP_Post $post Post.
	 * @return array[]
	 */
	private static function post_parents( WP_Post $post ) {
		$trail = array();

		if ( 'attachment' === $post->post_type ) {
			if ( $post->post_parent ) {
				$parent = get_post( $post->post_parent );
				if ( $parent ) {
					$trail   = self::post_parents( $parent );
					$trail[] = self::post_crumb( $parent );
				}
			}
			return $trail;
		}

		if ( is_post_type_hierarchical( $post->post_type ) ) {
			$trail = self::post_type_root( $post->post_type );
			foreach ( array_reverse( get_post_ancestors( $post ) ) as $ancestor_id ) {
				$ancestor = get_post( $ancestor_id );
				if ( $ancestor ) {
					$trail[] = self::post_crumb( $ancestor );
				}
			}
			return $trail;
		}

		$trail = self::post_type_root( $post->post_type );
		$tax   = AriSEO_Vars::main_taxonomy( $post->post_type );
		$main  = $tax ? AriSEO_Meta::primary_term( $post->ID, $tax ) : null;
		if ( $main ) {
			foreach ( array_reverse( get_ancestors( $main->term_id, $main->taxonomy, 'taxonomy' ) ) as $parent_id ) {
				$parent = get_term( $parent_id, $main->taxonomy );
				if ( $parent instanceof WP_Term ) {
					$trail[] = self::term_crumb( $parent );
				}
			}
			$trail[] = self::term_crumb( $main );
		}
		return $trail;
	}

	/**
	 * Breadcrumb HTML for the current page.
	 *
	 * @return string
	 */
	public static function render() {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return '';
		}
		$trail = self::trail();
		if ( count( $trail ) < 2 ) {
			return '';
		}
		$show_current = (bool) AriSEO_Options::get( 'bc_show_current' );
		$sep          = (string) AriSEO_Options::get( 'bc_sep' );
		$prefix       = trim( (string) AriSEO_Options::get( 'bc_prefix' ) );
		$last         = count( $trail ) - 1;

		$items = '';
		foreach ( $trail as $i => $crumb ) {
			$is_last = $i === $last;
			if ( $is_last && ! $show_current ) {
				break;
			}
			$items .= '<li class="ariseo-breadcrumbs__item">';
			if ( $i > 0 ) {
				$items .= '<span class="ariseo-breadcrumbs__sep" aria-hidden="true">' . esc_html( $sep ) . '</span> ';
			}
			if ( $is_last || '' === $crumb['url'] ) {
				$items .= '<span' . ( $is_last ? ' aria-current="page"' : '' ) . '>' . esc_html( $crumb['label'] ) . '</span>';
			} else {
				$items .= '<a href="' . esc_url( $crumb['url'] ) . '">' . esc_html( $crumb['label'] ) . '</a>';
			}
			$items .= '</li>';
		}

		self::enqueue_style();
		$html  = '<nav class="ariseo-breadcrumbs" aria-label="' . esc_attr__( 'Breadcrumbs', 'ariseo' ) . '">';
		$html .= '' !== $prefix ? '<span class="ariseo-breadcrumbs__prefix">' . esc_html( $prefix ) . '</span> ' : '';
		$html .= '<ol class="ariseo-breadcrumbs__list">' . $items . '</ol></nav>';

		/**
		 * Filter the breadcrumb HTML.
		 *
		 * @param string  $html  HTML.
		 * @param array[] $trail Trail.
		 */
		return apply_filters( 'ariseo_breadcrumbs_html', $html, $trail );
	}

	/**
	 * Tiny, zero-specificity layout CSS so themes can restyle freely.
	 */
	private static function enqueue_style() {
		if ( wp_style_is( 'ariseo-breadcrumbs', 'enqueued' ) ) {
			return;
		}
		wp_register_style( 'ariseo-breadcrumbs', false, array(), ARISEO_VERSION );
		wp_add_inline_style( 'ariseo-breadcrumbs', ':where(.ariseo-breadcrumbs){display:flex;flex-wrap:wrap;gap:.35em}:where(.ariseo-breadcrumbs__list){list-style:none;margin:0;padding:0;display:flex;flex-wrap:wrap;gap:.35em}:where(.ariseo-breadcrumbs__item){margin:0}' );
		wp_enqueue_style( 'ariseo-breadcrumbs' );
	}
}
