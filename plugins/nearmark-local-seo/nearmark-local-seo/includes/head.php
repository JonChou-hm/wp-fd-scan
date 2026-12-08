<?php
/**
 * <head> output: titles, meta description, social tags, robots, verification.
 *
 * @package NearmarkLocalSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Is this request the site's front page?
 *
 * @return bool
 */
function nearmark_is_home() {
	return is_front_page() || ( is_home() && ! get_option( 'page_on_front' ) );
}

/**
 * The page whose Nearmark box applies to this request: the post/page itself, or
 * the page behind the WooCommerce Shop listing or the blog's Posts page.
 *
 * @return int Post ID, or 0.
 */
function nearmark_seo_page_id() {
	if ( is_singular() ) {
		return (int) get_queried_object_id();
	}
	if ( function_exists( 'is_shop' ) && function_exists( 'wc_get_page_id' ) && is_shop() && ! is_search() ) {
		$id = (int) wc_get_page_id( 'shop' );
		return $id > 0 ? $id : 0;
	}
	if ( is_home() && ! is_front_page() && get_option( 'page_for_posts' ) && ! is_paged() ) {
		return (int) get_option( 'page_for_posts' );
	}
	return 0;
}

add_filter( 'pre_get_document_title', 'nearmark_document_title', 20 );

/**
 * Homepage title from the settings, or a page's own search title.
 *
 * @param string $title Title so far.
 * @return string
 */
function nearmark_document_title( $title ) {
	if ( ! nearmark_meta_enabled() ) {
		return $title;
	}
	if ( nearmark_is_home() && trim( (string) nearmark_opt( 'home_title' ) ) ) {
		return esc_html( nearmark_opt( 'home_title' ) );
	}
	if ( nearmark_seo_page_id() ) {
		$own = trim( nearmark_post_meta( nearmark_seo_page_id(), 'title' ) );
		if ( '' !== $own ) {
			return esc_html( $own );
		}
	}
	return $title;
}

add_filter( 'document_title_parts', 'nearmark_title_parts', 20 );

/**
 * Use the business name as the site part of titles.
 *
 * @param array $parts Title parts.
 * @return array
 */
function nearmark_title_parts( $parts ) {
	if ( ! nearmark_meta_enabled() ) {
		return $parts;
	}
	if ( nearmark_opt( 'title_brand' ) && trim( (string) nearmark_opt( 'name' ) ) ) {
		if ( isset( $parts['site'] ) ) {
			$parts['site'] = nearmark_opt( 'name' );
		} elseif ( isset( $parts['title'] ) && ! isset( $parts['page'] ) && nearmark_is_home() ) {
			$parts['title'] = nearmark_opt( 'name' );
		}
	}
	return $parts;
}

add_filter( 'document_title_separator', 'nearmark_title_separator' );

/**
 * Title separator.
 *
 * @param string $sep Separator.
 * @return string
 */
function nearmark_title_separator( $sep ) {
	return nearmark_meta_enabled() && nearmark_opt( 'title_sep' ) ? nearmark_opt( 'title_sep' ) : $sep;
}

/**
 * The description for the current page ('' if none).
 *
 * @return string
 */
function nearmark_current_description() {
	$d = '';
	if ( nearmark_is_home() ) {
		$d = nearmark_opt( 'home_desc' );
		if ( ! $d ) {
			$d = nearmark_opt( 'description' );
		}
	} elseif ( nearmark_seo_page_id() ) {
		$id = nearmark_seo_page_id();
		$d  = nearmark_post_meta( $id, 'desc' );
		if ( ! $d && has_excerpt( $id ) ) {
			$d = get_the_excerpt( $id );
		}
		if ( ! $d ) {
			$d = nearmark_auto_description( get_post_field( 'post_content', $id ) );
		}
		if ( ! $d && nearmark_page_has_faq() && nearmark_faq() ) {
			$qs = wp_list_pluck( nearmark_faq(), 0 );
			$d  = nearmark_auto_description( nearmark_name() . ': ' . implode( ' ', $qs ) );
		}
	} elseif ( is_category() || is_tag() || is_tax() ) {
		$d = term_description();
	}
	return trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $d ) ) );
}

/**
 * First ~155 characters of real text in some content.
 *
 * @param string $content Post content.
 * @return string
 */
function nearmark_auto_description( $content ) {
	$content = strip_shortcodes( (string) $content );
	// Also drop shortcodes from plugins that aren't active, e.g. [old_gallery id="3"].
	$content = preg_replace( '/\[\/?[a-z][a-z0-9_\-]*(?:\s[^\]]*)?\]/i', ' ', $content );
	$content = preg_replace( '/<!--.*?-->/s', ' ', $content );
	$content = preg_replace( '#<(script|style|figure|figcaption)[^>]*>.*?</\1>#is', ' ', $content );
	$text    = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $content ) ) );
	if ( strlen( $text ) < 50 ) {
		return '';
	}
	if ( function_exists( 'mb_strlen' ) && mb_strlen( $text ) > 155 ) {
		$cut  = mb_substr( $text, 0, 155 );
		$text = preg_replace( '/\s+\S*$/u', '', $cut ) . '…';
	}
	return $text;
}

/**
 * Share image for the current page.
 *
 * @return string
 */
function nearmark_current_image() {
	if ( nearmark_seo_page_id() ) {
		$id  = nearmark_seo_page_id();
		$own = absint( nearmark_post_meta( $id, 'image' ) );
		if ( $own && nearmark_img( $own ) ) {
			return nearmark_img( $own );
		}
		if ( ! nearmark_is_home() && has_post_thumbnail( $id ) ) {
			return (string) get_the_post_thumbnail_url( $id, 'full' );
		}
	}
	if ( nearmark_img( nearmark_opt( 'image' ) ) ) {
		return nearmark_img( nearmark_opt( 'image' ) );
	}
	return nearmark_img( nearmark_opt( 'logo' ) );
}

add_action( 'wp_head', 'nearmark_print_head', 2 );

/**
 * Print verification codes, description and social tags.
 */
function nearmark_print_head() {
	$verify_google = (string) nearmark_opt( 'verify_google' );
	$verify_bing   = (string) nearmark_opt( 'verify_bing' );
	$meta          = nearmark_meta_enabled();
	if ( ! $meta && '' === $verify_google && '' === $verify_bing ) {
		return;
	}

	echo "\n<!-- Nearmark Local SEO -->\n";
	if ( '' !== $verify_google ) {
		printf( '<meta name="google-site-verification" content="%s">' . "\n", esc_attr( $verify_google ) );
	}
	if ( '' !== $verify_bing ) {
		printf( '<meta name="msvalidate.01" content="%s">' . "\n", esc_attr( $verify_bing ) );
	}
	if ( ! $meta ) {
		return;
	}

	$desc  = nearmark_current_description();
	$title = wp_specialchars_decode( wp_get_document_title(), ENT_QUOTES );
	$url   = nearmark_is_home() ? home_url( '/' ) : ( nearmark_seo_page_id() ? get_permalink( nearmark_seo_page_id() ) : '' );
	$img   = nearmark_current_image();

	if ( $desc ) {
		printf( '<meta name="description" content="%s">' . "\n", esc_attr( $desc ) );
	}
	printf( '<meta property="og:site_name" content="%s">' . "\n", esc_attr( nearmark_name() ) );
	printf( '<meta property="og:type" content="%s">' . "\n", esc_attr( is_singular( 'post' ) ? 'article' : 'website' ) );
	printf( '<meta property="og:title" content="%s">' . "\n", esc_attr( $title ) );
	if ( $desc ) {
		printf( '<meta property="og:description" content="%s">' . "\n", esc_attr( $desc ) );
	}
	if ( $url ) {
		printf( '<meta property="og:url" content="%s">' . "\n", esc_url( $url ) );
	}
	printf( '<meta property="og:locale" content="%s">' . "\n", esc_attr( get_locale() ) );
	if ( $img ) {
		printf( '<meta property="og:image" content="%s">' . "\n", esc_url( $img ) );
	}
	printf( '<meta name="twitter:card" content="%s">' . "\n", esc_attr( $img ? 'summary_large_image' : 'summary' ) );
}

add_filter( 'wp_robots', 'nearmark_robots' );

/**
 * Robots: per-page "hide from Google", thin archives, author pages.
 *
 * @param array $robots Robots directives.
 * @return array
 */
function nearmark_robots( $robots ) {
	$hide = false;
	if ( nearmark_seo_page_id() && nearmark_post_meta( nearmark_seo_page_id(), 'noindex' ) ) {
		$hide = true;
	}
	if ( nearmark_opt( 'noindex_thin' ) && ( is_search() || is_tag() || is_date() ) ) {
		$hide = true;
	}
	if ( nearmark_opt( 'hide_users' ) && is_author() ) {
		$hide = true;
	}
	if ( $hide ) {
		$robots['noindex'] = true;
		if ( empty( $robots['nofollow'] ) ) {
			$robots['follow'] = true;
		}
		unset( $robots['max-image-preview'] );
	}
	return $robots;
}

add_filter( 'wp_sitemaps_posts_query_args', 'nearmark_sitemap_query' );

/**
 * Pages marked "hide from Google" leave the sitemap too.
 *
 * @param array $args WP_Query args.
 * @return array
 */
function nearmark_sitemap_query( $args ) {
	$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- sitemap pages only, cached by WordPress.
		'relation' => 'OR',
		array(
			'key'     => '_nearmark_noindex',
			'compare' => 'NOT EXISTS',
		),
		array(
			'key'     => '_nearmark_noindex',
			'value'   => '1',
			'compare' => '!=',
		),
	);
	return $args;
}

add_filter( 'wp_sitemaps_add_provider', 'nearmark_sitemap_providers', 10, 2 );

/**
 * Drop the users sitemap.
 *
 * @param WP_Sitemaps_Provider $provider Provider.
 * @param string               $name     Provider name.
 * @return WP_Sitemaps_Provider|false
 */
function nearmark_sitemap_providers( $provider, $name ) {
	return ( 'users' === $name && nearmark_opt( 'hide_users' ) ) ? false : $provider;
}

add_action( 'template_redirect', 'nearmark_attachment_redirect', 5 );

/**
 * Attachment pages → the file (only when the file is on an allowed host, so
 * media served from a CDN never sends visitors to the login screen).
 */
function nearmark_attachment_redirect() {
	if ( ! nearmark_opt( 'attach_redir' ) || ! is_attachment() ) {
		return;
	}
	$url = wp_get_attachment_url( get_queried_object_id() );
	if ( $url && wp_validate_redirect( $url, '' ) ) {
		wp_safe_redirect( $url, 301, 'Nearmark Local SEO' );
		exit;
	}
}
