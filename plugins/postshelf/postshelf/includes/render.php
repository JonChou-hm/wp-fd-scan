<?php
/**
 * Front-end output of a list.
 *
 * The markup and CSS classes intentionally match WP Show Posts 1.1.6
 * (`wp-show-posts`, `wp-show-posts-single`, `wpsp-col-6`, ...) so existing theme
 * CSS keeps working. The legacy filters (`wpsp_query_args`, `wpsp_date_output`,
 * ...) are applied as before; the legacy actions (`wpsp_after_title`, ...) are
 * fired only when the original plugin is inactive (see compat.php).
 *
 * @package PostShelf
 */

defined( 'ABSPATH' ) || exit;

add_action( 'wp_enqueue_scripts', 'postshelf_enqueue_style' );
/**
 * Load the front-end CSS on every page, like the original did.
 *
 * The handle is `wp-show-posts` so a theme that dequeues the old stylesheet
 * keeps doing so. If the original plugin is active, its identical CSS is used.
 * Return false from `postshelf_load_css_everywhere` to load it only on pages
 * that show a list.
 */
function postshelf_enqueue_style() {
	if ( postshelf_original_active() || ! apply_filters( 'postshelf_load_css_everywhere', true ) ) {
		return;
	}
	wp_enqueue_style( 'wp-show-posts', POSTSHELF_URL . 'assets/css/postshelf.css', array(), POSTSHELF_VERSION );
}

/**
 * Enqueue the list stylesheet for a page that shows a list, unless it is already
 * enqueued (by postshelf_enqueue_style() or by WP Show Posts itself).
 */
function postshelf_enqueue_list_style() {
	if ( ! wp_style_is( 'wp-show-posts', 'enqueued' ) ) {
		wp_enqueue_style( 'wp-show-posts', POSTSHELF_URL . 'assets/css/postshelf.css', array(), POSTSHELF_VERSION );
	}
}

/**
 * Render a list and return its HTML.
 *
 * @param int          $list_id   ID of a `wp_show_posts` post.
 * @param array|string $overrides Optional setting overrides.
 * @return string
 */
function postshelf_render_list( $list_id, $overrides = array() ) {
	ob_start();
	postshelf_print_list( $list_id, $overrides );
	return (string) ob_get_clean();
}

/**
 * Print a list. Every part is escaped where it is printed (see postshelf_output_list()).
 *
 * @param int          $list_id   ID of a `wp_show_posts` post.
 * @param array|string $overrides Optional setting overrides.
 */
function postshelf_print_list( $list_id, $overrides = array() ) {
	static $rendering = array();

	$list_id = absint( $list_id );
	if ( ! $list_id || 'wp_show_posts' !== get_post_type( $list_id ) ) {
		return;
	}

	// Guard against a list that shows a page which contains the same list.
	if ( in_array( $list_id, $rendering, true ) ) {
		return;
	}

	if ( did_action( 'wp_enqueue_scripts' ) ) {
		postshelf_enqueue_list_style();
	} else {
		// Block themes render content before wp_head(): enqueue at the usual moment so the
		// stylesheet keeps its usual place (after core styles), as with the original.
		add_action( 'wp_enqueue_scripts', 'postshelf_enqueue_list_style', 11 );
	}

	$rendering[] = $list_id;
	try {
		postshelf_output_list( $list_id, postshelf_get_list_settings( $list_id, $overrides ) );
	} finally {
		array_pop( $rendering );
	}
}

/**
 * Turn list settings into WP_Query arguments.
 *
 * @param array $settings Sanitized settings.
 * @return array
 */
function postshelf_build_query_args( $settings ) {
	$args = array(
		'order'          => $settings['order'],
		'orderby'        => $settings['orderby'],
		'post_type'      => '' !== $settings['post_type'] ? $settings['post_type'] : 'post',
		'posts_per_page' => $settings['posts_per_page'],
	);

	// Stable random order across pages, as in the original.
	if ( 'rand' === $settings['orderby'] && $settings['pagination'] ) {
		$args['orderby'] = 'RAND(' . absint( $settings['list_id'] ) . ')';
	}
	if ( $settings['ignore_sticky_posts'] ) {
		$args['ignore_sticky_posts'] = true;
	}
	if ( '' !== $settings['meta_key'] ) {
		$args['meta_key'] = $settings['meta_key']; // phpcs:ignore WordPress.DB.SlowDBQuery
	}
	if ( '' !== $settings['meta_value'] ) {
		$args['meta_value'] = $settings['meta_value']; // phpcs:ignore WordPress.DB.SlowDBQuery
	}
	if ( $settings['offset'] > 0 ) {
		$args['offset'] = $settings['offset'];
	}
	if ( '' !== $settings['author'] ) {
		$args['author'] = $settings['author'];
	}
	if ( $settings['pagination'] && ! is_single() ) {
		$args['paged'] = get_query_var( is_front_page() ? 'page' : 'paged' );
	}

	// Post status: only known values; visitors who cannot read private posts only get published ones.
	$allowed  = array( 'publish', 'pending', 'draft', 'auto-draft', 'future', 'private', 'inherit', 'trash', 'any' );
	$statuses = array_intersect( array_map( 'trim', explode( ',', $settings['post_status'] ) ), $allowed );
	if ( $statuses ) {
		$args['post_status'] = current_user_can( 'read_private_posts' ) ? array_values( $statuses ) : array( 'publish' );
	}

	// Taxonomy query.
	$terms = $settings['tax_term'];
	if ( ! is_array( $terms ) ) {
		$terms = array_filter( array_map( 'trim', explode( ',', (string) $terms ) ) );
	}
	if ( '' !== $settings['taxonomy'] && $terms ) {
		if ( array( 'current' ) === array_values( $terms ) ) {
			$current = wp_get_post_terms( get_the_ID(), $settings['taxonomy'], array( 'fields' => 'slugs' ) );
			$terms   = is_wp_error( $current ) ? array() : $current;
		}
		$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
			array(
				'taxonomy' => $settings['taxonomy'],
				'field'    => 'slug',
				'terms'    => $terms,
				'operator' => $settings['tax_operator'],
			),
		);
	}

	if ( ! empty( $settings['post_id'] ) ) {
		// Like the original, a "Post IDs" value without any valid ID matches nothing (instead of everything).
		$post_in          = array_values( array_filter( array_map( 'intval', explode( ',', $settings['post_id'] ) ) ) );
		$args['post__in'] = $post_in ? $post_in : array( 0 );
	}

	$exclude = '' !== $settings['exclude_post_id'] ? array_map( 'intval', explode( ',', $settings['exclude_post_id'] ) ) : array();
	// Like the original, the current post is always left out on single posts.
	if ( ( is_singular() && $settings['exclude_current'] ) || is_single() ) {
		$exclude[] = get_the_ID();
	}
	$exclude = array_filter( $exclude );
	if ( $exclude ) {
		$args['post__not_in'] = array_values( array_unique( $exclude ) ); // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- User setting, same as the original.
	}

	$args = apply_filters( 'wp_show_posts_shortcode_args', $args, $settings ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Legacy hook name kept on purpose.
	$args = apply_filters( 'wpsp_query_args', $args, $settings ); // Legacy.
	return apply_filters( 'postshelf_query_args', $args, $settings );
}

/**
 * Fire a legacy `wpsp_*` action, but only when the original plugin is inactive.
 *
 * @param string $hook     Action name.
 * @param array  $settings List settings.
 */
function postshelf_legacy_action( $hook, $settings ) {
	if ( postshelf_legacy_hooks_enabled() ) {
		do_action( $hook, $settings ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Always a legacy wpsp_* hook.
	}
}

/**
 * HTML allowed in list parts that developer filters can change (meta line, featured image).
 *
 * The tags and attributes of wp_kses_allowed_html( 'post' ), plus what the list markup
 * uses itself: schema.org attributes (`itemprop`, `itemscope`, `itemtype`) and the
 * responsive image attributes core adds (`srcset`, `sizes`, `decoding`, `fetchpriority`).
 *
 * @return array
 */
function postshelf_allowed_html() {
	$allowed = wp_kses_allowed_html( 'post' );
	$schema  = array(
		'itemprop'  => true,
		'itemscope' => true,
		'itemtype'  => true,
	);
	foreach ( $allowed as $tag => $attributes ) {
		if ( is_array( $attributes ) ) {
			$allowed[ $tag ] = array_merge( $attributes, $schema );
		}
	}

	$image = array(
		'srcset'        => true,
		'sizes'         => true,
		'decoding'      => true,
		'fetchpriority' => true,
		'loading'       => true,
		'width'         => true,
		'height'        => true,
	);

	$allowed['img']     = array_merge( isset( $allowed['img'] ) ? $allowed['img'] : array(), $image );
	$allowed['picture'] = isset( $allowed['picture'] ) ? $allowed['picture'] : array();
	$allowed['source']  = array_merge(
		isset( $allowed['source'] ) ? $allowed['source'] : array(),
		array(
			'srcset' => true,
			'sizes'  => true,
			'type'   => true,
			'media'  => true,
			'width'  => true,
			'height' => true,
		)
	);

	return $allowed;
}

/**
 * HTML allowed in the featured image.
 *
 * postshelf_allowed_html() plus the markup that lazy-load and image optimisation plugins
 * add to the image (through `post_thumbnail_html` or `wp_get_attachment_image_attributes`):
 * a `<noscript>` fallback (its content is filtered with the same list) and the common
 * attributes (`class`, `style`, `data-*`, `aria-*`, ...) on the `<picture>` and `<source>`
 * elements of WebP/AVIF markup. Scripts and event handlers stay blocked.
 *
 * @return array
 */
function postshelf_allowed_image_html() {
	$allowed = postshelf_allowed_html();
	$common  = isset( $allowed['span'] ) ? $allowed['span'] : array();
	unset( $common['align'] );

	$allowed['noscript'] = array();
	$allowed['picture']  = array_merge( $common, $allowed['picture'] );
	$allowed['source']   = array_merge( $common, $allowed['source'] );

	return $allowed;
}

/**
 * True for an image `src` that kses would damage but that is safe in an `<img>`:
 * a `data:` image placeholder (gif, png, jpeg, webp, avif or svg; an image loaded
 * through `<img>` cannot run scripts) or a protocol-relative URL with a port
 * (`//example.com:8080/x.gif`), which kses reads as an unknown protocol.
 *
 * @param string $src Attribute value (entities decoded).
 * @return bool
 */
function postshelf_is_kept_image_src( $src ) {
	return (bool) preg_match( '#^data:image/(?:gif|png|jpe?g|webp|avif|svg\+xml)[;,]#i', $src )
		|| (bool) preg_match( '#^//[a-z0-9.-]+:[0-9]+/#i', $src );
}

/**
 * Protocols allowed in the featured image HTML: wp_allowed_protocols() plus `data`.
 *
 * Only used on HTML from postshelf_prepare_image_html(), where the only `data:` URLs
 * left are the `<img src>` image placeholders that postshelf_is_kept_image_src() accepts.
 *
 * @return string[]
 */
function postshelf_image_protocols() {
	return array_merge( wp_allowed_protocols(), array( 'data' ) );
}

/**
 * Prepare the featured image HTML for the final wp_kses() call at output.
 *
 * Images changed by lazy-load and image optimisation plugins often have a placeholder
 * `src` (`data:image/...` or a protocol-relative URL with a port) that kses with the
 * default protocols would empty or cut. Here the HTML first goes through wp_kses() with
 * the default protocols, so every other `data:` URL in any attribute is removed; only the
 * placeholder `src` values, swapped for a one-time token before that pass, are put back
 * (data: images through esc_url() with the `data` protocol, port URLs with the page scheme).
 * The result is printed with wp_kses( ..., postshelf_allowed_image_html(), postshelf_image_protocols() ).
 *
 * @param string $html Featured image HTML.
 * @return string
 */
function postshelf_prepare_image_html( $html ) {
	if ( ! is_string( $html ) || '' === $html ) {
		return '';
	}

	$kept   = array();
	$prefix = 'https://postshelf.invalid/' . md5( uniqid( (string) wp_rand(), true ) ) . '-';
	$html   = preg_replace_callback(
		'#(<img\b[^>]*?\ssrc\s*=\s*)(?:"([^"]*)"|\'([^\']*)\')#i',
		function ( $found ) use ( &$kept, $prefix ) {
			$value = trim( html_entity_decode( isset( $found[3] ) && '' !== $found[3] ? $found[3] : $found[2], ENT_QUOTES, 'UTF-8' ) );
			if ( ! postshelf_is_kept_image_src( $value ) ) {
				return $found[0];
			}
			$kept[] = $value;
			return $found[1] . '"' . $prefix . ( count( $kept ) - 1 ) . 'z"';
		},
		$html
	);

	$html = wp_kses( (string) $html, postshelf_allowed_image_html() );

	foreach ( $kept as $index => $value ) {
		$value = 0 === stripos( $value, 'data:' ) ? esc_url( $value, array( 'data' ) ) : esc_url( set_url_scheme( $value ) );
		$html  = str_replace( $prefix . $index . 'z', $value, $html );
	}

	return $html;
}

/**
 * Print extra HTML attributes returned by a developer filter (`wpsp_wrapper_atts`,
 * `wpsp_image_data`), escaped one by one.
 *
 * The filter returns a string such as ` data-foo="bar" rel="nofollow"`. It is parsed
 * with wp_kses_hair() and every attribute is printed again as ` name="value"` with
 * esc_attr() (esc_url() for URL attributes). Dropped: event handlers (`on*`), `style`
 * and `srcdoc`, names that are not plain attribute names, and the attributes the
 * plugin prints itself on that element ($reserved).
 *
 * @param mixed    $raw      Filter result.
 * @param string[] $reserved Attribute names the element already has.
 */
function postshelf_print_attributes( $raw, $reserved = array() ) {
	if ( ! is_string( $raw ) || '' === trim( $raw ) ) {
		return;
	}

	$blocked = array_merge( array( 'style', 'srcdoc' ), $reserved );
	$uris    = wp_kses_uri_attributes();

	foreach ( wp_kses_hair( $raw, wp_allowed_protocols() ) as $attribute ) {
		$name = strtolower( (string) $attribute['name'] );
		if ( ! preg_match( '/^[a-z_][a-z0-9_.:-]*$/', $name ) || 0 === strpos( $name, 'on' ) || in_array( $name, $blocked, true ) ) {
			continue;
		}
		if ( 'y' === $attribute['vless'] ) {
			echo ' ' . esc_attr( $name );
		} elseif ( in_array( $name, $uris, true ) ) {
			echo ' ' . esc_attr( $name ) . '="' . esc_url( $attribute['value'] ) . '"';
		} else {
			echo ' ' . esc_attr( $name ) . '="' . esc_attr( $attribute['value'] ) . '"';
		}
	}
}

/**
 * The column gutter of a list as a CSS length, or an empty string.
 *
 * Only a plain non-negative length such as `2em`, `20px` or `5%` (or `0`) is used;
 * anything else means "no gutter". The gutter is printed as inline `style`
 * attributes on the list (see postshelf_output_list()), with the same rules the
 * original printed in a style tag: `margin-left: -<gutter>` on the wrapper and
 * `margin: 0 0 <gutter> <gutter>` on each `.wp-show-posts-inner`.
 *
 * @param array $settings List settings.
 * @return string
 */
function postshelf_column_gutter( $settings ) {
	$gutter = trim( (string) $settings['columns_gutter'] );
	if ( '0' === $gutter || preg_match( '/^(?:\d+|\d*\.\d+)(?:px|em|rem|%|vw|vh|vmin|vmax|ch|ex|pt|pc|cm|mm|in|q)$/i', $gutter ) ) {
		return $gutter;
	}
	return '';
}

/**
 * True if any meta item (author/date/terms[/comments]) is shown at $location.
 *
 * @param array  $settings         List settings.
 * @param string $location         `below-title` or `below-post`.
 * @param bool   $include_comments Whether to count the comments link.
 * @return bool
 */
function postshelf_has_meta( $settings, $location, $include_comments = true ) {
	return ( $settings['include_author'] && $location === $settings['author_location'] )
		|| ( $settings['include_date'] && $location === $settings['date_location'] )
		|| ( $settings['include_terms'] && $location === $settings['terms_location'] )
		|| ( $include_comments && $settings['include_comments'] && $location === $settings['comments_location'] );
}

/**
 * Read a saved on/off setting that only WP Show Posts Pro could set (`wpsp_masonry`,
 * `wpsp_featured_post`). Same rule as WP Show Posts 1.1.6: a saved row wins, otherwise off.
 * There is no UI for these; existing values are only read, never changed.
 *
 * @param int    $list_id List ID.
 * @param string $key     Meta key.
 * @return bool
 */
function postshelf_saved_flag( $list_id, $key ) {
	return metadata_exists( 'post', $list_id, $key ) && wp_validate_boolean( get_post_meta( $list_id, $key, true ) );
}

/**
 * Column class of the first ("featured") post, as in WP Show Posts 1.1.6:
 * twice as wide as the other posts. Empty for other column values (the original added none).
 *
 * @param string $columns Column setting, e.g. `col-4`.
 * @return string
 */
function postshelf_featured_column_class( $columns ) {
	$wide = array(
		'col-6'  => 'wpsp-col-12',
		'col-4'  => 'wpsp-col-8',
		'col-3'  => 'wpsp-col-6',
		'col-20' => 'wpsp-col-6',
	);
	return isset( $wide[ $columns ] ) ? $wide[ $columns ] : '';
}

/**
 * Load WordPress's bundled Masonry (and imagesLoaded) for a list with a saved masonry setting.
 *
 * Same steps as WP Show Posts 1.1.6: wait until all images in the masonry lists have
 * loaded, then lay them out with `.grid-sizer` as column width. Plain JavaScript instead
 * of the jQuery wrapper; the classes the wrapper added (`masonry`, `masonry-brick`) and
 * `opacity: 1` are kept so the result is the same.
 */
function postshelf_enqueue_masonry() {
	static $added = false;

	wp_enqueue_script( 'masonry' );
	if ( $added ) {
		return;
	}
	$added = true;

	// Unlike the original, the layout also waits for web fonts (and is redone when a font loads
	// later): otherwise text can grow after measuring and posts overlap.
	wp_add_inline_script(
		'masonry',
		'(function(){var fonts=document.fonts;function lay(list){var m=Masonry.data(list);if(m){m.layout();return;}'
		. 'new Masonry(list,{itemSelector:".wp-show-posts-masonry-block",columnWidth:".grid-sizer"});list.classList.add("masonry");'
		. 'list.querySelectorAll(".wp-show-posts-masonry-block").forEach(function(item){item.classList.add("masonry-brick");});list.style.opacity="1";}'
		. 'function run(){var lists=document.querySelectorAll(".wp-show-posts-masonry");if(!lists.length){return;}'
		. 'imagesLoaded(lists,function(){Promise.resolve(fonts&&fonts.ready).then(function(){lists.forEach(lay);'
		. 'if(fonts){fonts.addEventListener("loadingdone",function(){lists.forEach(lay);});}});});}'
		. 'if("loading"===document.readyState){document.addEventListener("DOMContentLoaded",run);}else{run();}})();'
	);
}

/**
 * Echo the whole list: wrapper, loop, no-results message and pagination.
 *
 * @param int   $list_id  List ID.
 * @param array $settings Sanitized settings.
 */
function postshelf_output_list( $list_id, $settings ) {
	$columns  = $settings['columns'];
	$multi    = 'col-12' !== $columns;
	$masonry  = postshelf_saved_flag( $list_id, 'wpsp_masonry' );
	$featured = $multi && postshelf_saved_flag( $list_id, 'wpsp_featured_post' );

	$wrapper_classes = $settings['wrapper_class'];
	if ( $multi ) {
		$wrapper_classes[] = 'wp-show-posts-columns';
	}
	if ( $masonry ) {
		$wrapper_classes[] = 'wp-show-posts-masonry';
		postshelf_enqueue_masonry();
	}
	$wrapper_classes[] = 'wp-show-posts';

	$inner_classes = $settings['inner_wrapper_class'];
	if ( $masonry ) {
		$inner_classes[] = 'wp-show-posts-masonry-' . $columns;
		$inner_classes[] = 'wp-show-posts-masonry-block';
	}
	$inner_classes[] = 'wp-show-posts-single';
	if ( ! $multi ) {
		$inner_classes[] = 'wpsp-clearfix';
	}

	$wrapper = $settings['wrapper'];
	$inner   = $settings['inner_wrapper'];

	// Column gutter as inline styles (no style tag). The list's own style settings come
	// after it, so they still win, as before.
	$gutter      = in_array( 'wp-show-posts-columns', $wrapper_classes, true ) ? postshelf_column_gutter( $settings ) : '';
	$wrapper_css = trim( ( '' !== $gutter ? 'margin-left: -' . $gutter . '; ' : '' ) . $settings['wrapper_style'] );
	$inner_css   = trim( ( '' !== $gutter ? 'margin: 0 0 ' . $gutter . ' ' . $gutter . '; ' : '' ) . $settings['inner_wrapper_style'] );

	postshelf_legacy_action( 'wpsp_before_wrapper', $settings );

	printf(
		'<%1$s id="wpsp-%2$d" class="%3$s"',
		tag_escape( $wrapper ),
		absint( $list_id ),
		esc_attr( implode( ' ', $wrapper_classes ) )
	);
	if ( '' !== $wrapper_css ) {
		echo ' style="' . esc_attr( $wrapper_css ) . '"';
	}
	// Extra attributes from the legacy filter; id, class and style belong to the plugin.
	postshelf_print_attributes( apply_filters( 'wpsp_wrapper_atts', '', $settings ), array( 'id', 'class' ) );
	echo '>';

	postshelf_legacy_action( 'wpsp_inside_wrapper', $settings );

	if ( $masonry ) {
		echo '<div class="grid-sizer wpsp-' . esc_attr( $columns ) . '"></div>';
	}

	$query = new WP_Query( postshelf_build_query_args( $settings ) );
	$page  = max( 1, intval( get_query_var( is_front_page() ? 'page' : 'paged' ) ) );

	if ( $query->have_posts() ) {
		while ( $query->have_posts() ) {
			$query->the_post();

			// Avoid GeneratePress Premium blog classes, as the original did.
			$had_gp_filter = has_filter( 'post_class', 'generate_blog_post_classes' );
			if ( $had_gp_filter ) {
				remove_filter( 'post_class', 'generate_blog_post_classes' );
			}
			$classes = array_merge( $inner_classes, get_post_class() );
			if ( $had_gp_filter ) {
				add_filter( 'post_class', 'generate_blog_post_classes' );
			}
			if ( $featured && 0 === $query->current_post && 1 === $page ) {
				// Saved "featured post": the first post on the first page is wider.
				$classes[] = 'featured-column';
				if ( postshelf_featured_column_class( $columns ) ) {
					$classes[] = postshelf_featured_column_class( $columns );
				}
			} elseif ( $multi ) {
				$classes[] = 'wpsp-' . $columns;
			}

			printf(
				'<%1$s class="%2$s" itemtype="http://schema.org/%3$s" itemscope>',
				tag_escape( $inner ),
				esc_attr( implode( ' ', array_unique( $classes ) ) ),
				esc_attr( $settings['itemtype'] )
			);
			echo '<div class="wp-show-posts-inner"';
			if ( '' !== $inner_css ) {
				echo ' style="' . esc_attr( $inner_css ) . '"';
			}
			echo '>';

			if ( 'above-title' === $settings['image_location'] ) {
				postshelf_post_image( $settings );
			}
			postshelf_legacy_action( 'wpsp_before_header', $settings );

			postshelf_post_header( $settings );

			if ( 'below-title' === $settings['image_location'] ) {
				postshelf_post_image( $settings );
			}
			postshelf_legacy_action( 'wpsp_before_content', $settings );

			postshelf_post_content( $settings );

			postshelf_read_more( $settings );
			if ( postshelf_has_meta( $settings, 'below-post' ) ) {
				postshelf_meta( 'below-post', $settings );
			}
			postshelf_legacy_action( 'wpsp_after_content', $settings );

			echo '</div><!-- wp-show-posts-inner -->';
			if ( ! $multi ) {
				echo '<div class="wpsp-clear"></div>';
			}
			echo '</' . tag_escape( $inner ) . '>';
		}
	} else {
		echo $multi ? '<div class="wpsp-no-results" style="margin-left: ' . esc_attr( $settings['columns_gutter'] ) . ';">' : '';
		echo wp_kses_post( wpautop( $settings['no_results'] ) );
		echo $multi ? '</div>' : '';
	}

	if ( $multi ) {
		echo '<div class="wpsp-clear"></div>';
	}

	echo '</' . tag_escape( $wrapper ) . '><!-- .wp-show-posts -->';

	postshelf_legacy_action( 'wpsp_after_wrapper', $settings );

	if ( $settings['pagination'] && $query->post_count > 0 && ! is_single() ) {
		postshelf_pagination( $query->max_num_pages );
	}

	wp_reset_postdata();
}

/**
 * Echo the post header: title plus any meta placed below the title.
 *
 * @param array $settings List settings.
 */
function postshelf_post_header( $settings ) {
	if ( ! $settings['include_title'] && ! postshelf_has_meta( $settings, 'below-title', false ) ) {
		return;
	}

	echo '<header class="wp-show-posts-entry-header">';
	postshelf_legacy_action( 'wpsp_before_title', $settings );

	if ( $settings['include_title'] ) {
		$tag = tag_escape( $settings['title_element'] );
		if ( apply_filters( 'wpsp_disable_title_link', false, $settings ) ) {
			the_title( '<' . $tag . ' class="wp-show-posts-entry-title" itemprop="headline">', '</' . $tag . '>' );
		} else {
			the_title(
				sprintf( '<%1$s class="wp-show-posts-entry-title" itemprop="headline"><a href="%2$s" rel="bookmark">', $tag, esc_url( get_permalink() ) ),
				'</a></' . $tag . '>'
			);
		}
	}

	if ( postshelf_has_meta( $settings, 'below-title' ) ) {
		postshelf_meta( 'below-title', $settings );
	}
	postshelf_legacy_action( 'wpsp_after_title', $settings );

	echo '</header><!-- .entry-header -->';
}

/**
 * Echo the excerpt or full content, following the original rules
 * (a `<!--more-->` tag always switches to full content).
 *
 * @param array $settings List settings.
 */
function postshelf_post_content( $settings ) {
	if ( 'none' === $settings['content_type'] ) {
		return;
	}

	$post     = get_post();
	$more_tag = apply_filters( 'wpsp_more_tag', strpos( (string) $post->post_content, '<!--more-->' ) );

	if ( 'excerpt' === $settings['content_type'] && $settings['excerpt_length'] && ! $more_tag ) {
		echo '<div class="wp-show-posts-entry-summary" itemprop="text">';
		postshelf_excerpt( $settings['excerpt_length'] );
		echo '</div><!-- .entry-summary -->';
	} elseif ( 'full' === $settings['content_type'] || $more_tag ) {
		echo '<div class="wp-show-posts-entry-content" itemprop="text">';
		the_content( false, false );
		echo '</div><!-- .entry-content -->';
	}
}

/**
 * Holds the excerpt length for the excerpt filters below.
 *
 * @param int|null $set New value, or null to read.
 * @return int
 */
function postshelf_excerpt_length_value( $set = null ) {
	static $length = 30;
	if ( null !== $set ) {
		$length = absint( $set );
	}
	return $length;
}

/**
 * Filter callback: excerpt length while a list is rendering.
 *
 * @return int
 */
function postshelf_filter_excerpt_length() {
	return postshelf_excerpt_length_value();
}

/**
 * Filter callback: the "..." after a trimmed excerpt.
 *
 * @return string
 */
function postshelf_filter_excerpt_more() {
	return wp_kses_post( apply_filters( 'wpsp_ellipses', '...' ) );
}

/**
 * Echo the excerpt with a custom length.
 *
 * @param int $length Number of words.
 */
function postshelf_excerpt( $length ) {
	postshelf_excerpt_length_value( $length );
	add_filter( 'excerpt_length', 'postshelf_filter_excerpt_length', 999 );
	add_filter( 'excerpt_more', 'postshelf_filter_excerpt_more', 999 );
	the_excerpt();
	remove_filter( 'excerpt_length', 'postshelf_filter_excerpt_length', 999 );
	remove_filter( 'excerpt_more', 'postshelf_filter_excerpt_more', 999 );
}

/**
 * Echo the "read more" button if a text is set.
 *
 * @param array $settings List settings.
 */
function postshelf_read_more( $settings ) {
	if ( '' === $settings['read_more_text'] ) {
		return;
	}

	$html = sprintf(
		'<div class="wpsp-read-more"><a title="%1$s" class="%4$s" href="%2$s">%3$s</a></div>',
		the_title_attribute( 'echo=0' ),
		esc_url( get_permalink() ),
		wp_kses_post( $settings['read_more_text'] ),
		esc_attr( $settings['read_more_class'] )
	);

	echo wp_kses_post( apply_filters( 'wpsp_read_more_output', $html, $settings ) );
}

/**
 * Work out the box WP Show Posts gave a featured image for a width/height setting.
 *
 * Same rules as the original (wpsp_image_attributes() + its resizer): 0 or 9999
 * means "no limit", a crop happens only when both are set, a box larger than the
 * image is used only when both are set, and if nothing would change the full
 * image is shown at its natural size.
 *
 * @param int $attachment_id Featured image ID.
 * @param int $width         Width setting.
 * @param int $height        Height setting.
 * @return array|null `array( width, height, crop )`, or null for "full image, no box".
 */
function postshelf_image_box( $attachment_id, $width, $height ) {
	$full = wp_get_attachment_image_src( $attachment_id, 'full' );
	if ( ! $full || empty( $full[1] ) || empty( $full[2] ) ) {
		return null;
	}
	list( , $orig_w, $orig_h ) = $full;

	$w = in_array( $width, array( 0, 9999 ), true ) ? 9999 : $width;
	$h = in_array( $height, array( 0, 9999 ), true ) ? 9999 : $height;

	$atts = array();
	if ( 9999 !== $w || 9999 !== $h ) {
		$grow_w = $w > $orig_w && $w < 9999;
		$grow_h = $h > $orig_h && $h < 9999;
		$atts   = array(
			'width'   => $w,
			'height'  => $h,
			'crop'    => 9999 !== $w && 9999 !== $h,
			'upscale' => ( $grow_w && $h < 9999 ) || ( $grow_h && $w < 9999 ),
		);
		if ( ( $grow_w && 9999 === $h ) || ( $grow_h && 9999 === $w ) ) {
			$atts = array();
		}
	}
	$atts = apply_filters( 'wpsp_image_attributes', $atts ); // Legacy filter name, kept on purpose.

	if ( empty( $atts['width'] ) || empty( $atts['height'] ) ) {
		return null;
	}
	if ( ! empty( $atts['upscale'] ) ) {
		return array( (int) $atts['width'], (int) $atts['height'], true );
	}

	$dims = image_resize_dimensions( $orig_w, $orig_h, (int) $atts['width'], (int) $atts['height'], ! empty( $atts['crop'] ) );
	return $dims ? array( (int) $dims[4], (int) $dims[5], ! empty( $atts['crop'] ) ) : null;
}

/**
 * Echo the featured image using core image functions (srcset, lazy loading,
 * width/height attributes) instead of the old on-the-fly resizer.
 *
 * When a width and/or height is set, the image gets the same box as in the
 * original (see postshelf_image_box()); core picks a registered size and CSS
 * (`aspect-ratio` + `object-fit: cover`) gives the same visual crop. Like the
 * original's resized files, the box shrinks proportionally in narrow columns.
 *
 * @param array $settings List settings.
 */
function postshelf_post_image( $settings ) {
	if ( ! $settings['image'] || ! has_post_thumbnail() ) {
		return;
	}

	$attr = array( 'itemprop' => 'image' );
	$size = apply_filters( 'wpsp_default_image_size', 'full' );
	$box  = postshelf_image_box( get_post_thumbnail_id(), $settings['image_width'], $settings['image_height'] );

	if ( $box ) {
		list( $box_w, $box_h, $crop ) = $box;

		$attr['class'] = $settings['image_alignment'];
		$attr['alt']   = the_title_attribute( 'echo=0' );
		$attr['sizes'] = '(max-width: ' . $box_w . 'px) 100vw, ' . $box_w . 'px';
		$attr['style'] = 'width:' . $box_w . 'px;max-width:100%;height:auto;aspect-ratio:' . $box_w . '/' . $box_h . ';object-fit:cover';
		$size          = $crop ? array( $box_w, $box_h ) : 'full';
	}

	$disable_link = apply_filters( 'wpsp_disable_image_link', false, $settings );

	echo '<div class="wp-show-posts-image ' . esc_attr( 'wpsp-image-' . $settings['image_alignment'] ) . ' ">';
	postshelf_legacy_action( 'wpsp_inside_image_container', $settings );

	if ( ! $disable_link ) {
		echo '<a href="' . esc_url( apply_filters( 'wpsp_image_href', get_the_permalink(), $settings ) ) . '" ';
		// Extra attributes from the legacy filter; href and title belong to the plugin.
		postshelf_print_attributes( apply_filters( 'wpsp_image_data', '', $settings ), array( 'href', 'title' ) );
		echo ' title="' . esc_attr( apply_filters( 'wpsp_image_title', the_title_attribute( 'echo=0' ), $settings ) ) . '">';
	}

	echo wp_kses( postshelf_prepare_image_html( get_the_post_thumbnail( null, $size, $attr ) ), postshelf_allowed_image_html(), postshelf_image_protocols() );

	if ( ! $disable_link ) {
		echo '</a>';
	}
	echo '</div>';
}

/**
 * Echo the meta line (author, date, terms, comments link) for one location.
 *
 * @param string $location `below-title` or `below-post`.
 * @param array  $settings List settings.
 */
function postshelf_meta( $location, $settings ) {
	$style  = 'below-post' === $location ? $settings['post_meta_bottom_style'] : $settings['post_meta_top_style'];
	$output = array();

	if ( $settings['include_author'] && $location === $settings['author_location'] ) {
		$output[] = apply_filters(
			'wpsp_author_output',
			sprintf(
				'<span class="wp-show-posts-byline wp-show-posts-meta"><span class="wp-show-posts-author vcard" itemtype="http://schema.org/Person" itemscope="itemscope" itemprop="author"><a class="url fn n" href="%1$s" title="%2$s" rel="author" itemprop="url"><span class="author-name" itemprop="name">%3$s</span></a></span></span>',
				esc_url( get_author_posts_url( get_the_author_meta( 'ID' ) ) ),
				/* translators: %s: author name. */
				esc_attr( sprintf( __( 'View all posts by %s', 'postshelf' ), get_the_author() ) ),
				esc_html( get_the_author() )
			)
		);
	}

	if ( $settings['include_date'] && $location === $settings['date_location'] ) {
		$time = sprintf(
			'<time class="wp-show-posts-entry-date published" datetime="%1$s" itemprop="datePublished">%2$s</time>',
			esc_attr( get_the_date( 'c' ) ),
			esc_html( get_the_date() )
		);
		if ( get_the_time( 'U' ) !== get_the_modified_time( 'U' ) ) {
			$time .= sprintf(
				'<time class="wp-show-posts-updated" datetime="%1$s" itemprop="dateModified">%2$s</time>',
				esc_attr( get_the_modified_date( 'c' ) ),
				esc_html( get_the_modified_date() )
			);
		}
		$output[] = apply_filters(
			'wpsp_date_output',
			sprintf(
				'<span class="wp-show-posts-posted-on wp-show-posts-meta"><a href="%1$s" title="%2$s" rel="bookmark">%3$s</a></span>',
				esc_url( get_permalink() ),
				esc_attr( get_the_time() ),
				$time
			)
		);
	}

	if ( $settings['include_terms'] && $location === $settings['terms_location'] ) {
		$terms = get_the_term_list( get_the_ID(), $settings['taxonomy'], '', apply_filters( 'wpsp_term_separator', ', ' ) );
		if ( is_wp_error( $terms ) ) {
			$terms = '';
		}
		$output[] = apply_filters( 'wpsp_terms_output', '<span class="wp-show-posts-terms wp-show-posts-meta">' . $terms . '</span>' );
	}

	if ( $settings['include_comments'] && $location === $settings['comments_location'] && ! is_single() && ! post_password_required() && ( comments_open() || get_comments_number() ) ) {
		ob_start();
		comments_popup_link( __( 'Leave a comment', 'postshelf' ), __( '1 Comment', 'postshelf' ), __( '% Comments', 'postshelf' ) );
		$output[] = '<span class="wp-show-posts-comments-link wp-show-posts-meta">' . ob_get_clean() . '</span>';
	}

	$separator = 'inline' === $style ? ' <span class="wp-show-posts-separator">|</span> ' : '<br />';

	printf(
		'<div class="wp-show-posts-entry-meta wp-show-posts-entry-meta-%1$s post-meta-%2$s">%3$s</div>',
		esc_attr( $location ),
		esc_attr( $style ),
		wp_kses( implode( $separator, $output ), postshelf_allowed_html() )
	);
}

/**
 * Echo numbered pagination links (same markup as the original).
 *
 * @param int $max_num_pages Total pages.
 */
function postshelf_pagination( $max_num_pages ) {
	if ( $max_num_pages < 2 ) {
		return;
	}

	global $wp_rewrite;

	$paged        = max( 1, intval( get_query_var( is_front_page() ? 'page' : 'paged' ) ) );
	$pagenum_link = html_entity_decode( get_pagenum_link() );
	$query_args   = array();
	$url_parts    = explode( '?', $pagenum_link );

	if ( isset( $url_parts[1] ) ) {
		wp_parse_str( $url_parts[1], $query_args );
	}

	$pagenum_link = trailingslashit( remove_query_arg( array_keys( $query_args ), $pagenum_link ) ) . '%_%';

	$format  = $wp_rewrite->using_index_permalinks() && ! strpos( $pagenum_link, 'index.php' ) ? 'index.php/' : '';
	$format .= $wp_rewrite->using_permalinks() ? user_trailingslashit( 'page/%#%', 'paged' ) : '?paged=%#%';

	$links = paginate_links(
		array(
			'base'      => $pagenum_link,
			'format'    => $format,
			'total'     => $max_num_pages,
			'current'   => $paged,
			'mid_size'  => apply_filters( 'wpsp_pagination_mid_size', 1 ),
			'add_args'  => urlencode_deep( $query_args ), // Handles array query args too.
			'prev_text' => __( '&larr; Previous', 'postshelf' ),
			'next_text' => __( 'Next &rarr;', 'postshelf' ),
		)
	);

	if ( $links ) {
		echo '<div class="wpsp-load-more">' . wp_kses_post( $links ) . '</div>';
	}
}
