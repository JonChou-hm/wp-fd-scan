<?php
/**
 * Serves /llms.txt (https://llmstxt.org/) built from the site's pages and posts.
 *
 * The file is not written to disk. WordPress answers the request directly,
 * so there are no file permission issues and the charset is always UTF-8.
 *
 * @package Simple_LLMO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bump when the rewrite rule changes, so it is flushed once on the next request.
 */
const SIMPLE_LLMO_REWRITE_VERSION = '1';

/**
 * Number of recent posts listed in llms.txt.
 */
const SIMPLE_LLMO_LLMS_POSTS = 20;

/**
 * Whether the llms.txt setting is on. On by default.
 *
 * @return bool
 */
function simple_llmo_llms_txt_setting_on() {
	return '1' === (string) get_option( 'simple_llmo_llms_txt', '1' );
}

/**
 * Whether this plugin should serve llms.txt.
 *
 * @return bool
 */
function simple_llmo_llms_txt_is_enabled() {
	$enabled = simple_llmo_llms_txt_setting_on() && '' === simple_llmo_detect_seo_plugin();

	/**
	 * Filters whether llms.txt is served.
	 *
	 * @param bool $enabled Default: the setting, and off when an SEO plugin is active.
	 */
	return (bool) apply_filters( 'simple_llmo_llms_txt_enabled', $enabled );
}

/**
 * Whether a real llms.txt file exists in the site root.
 * The web server returns that file directly, so this plugin's llms.txt is never reached.
 *
 * @return bool
 */
function simple_llmo_llms_txt_file_exists() {
	return file_exists( ABSPATH . 'llms.txt' );
}

/**
 * Registers the /llms.txt URL.
 */
function simple_llmo_llms_txt_rewrite() {
	add_rewrite_rule( '^llms\.txt$', 'index.php?simple_llmo_llms_txt=1', 'top' );

	// The plugin can be updated by replacing files, without the activation hook running.
	if ( get_option( 'simple_llmo_rewrite_version' ) !== SIMPLE_LLMO_REWRITE_VERSION ) {
		flush_rewrite_rules( false );
		update_option( 'simple_llmo_rewrite_version', SIMPLE_LLMO_REWRITE_VERSION );
	}
}
add_action( 'init', 'simple_llmo_llms_txt_rewrite' );

/**
 * Registers the query variable.
 *
 * @param string[] $vars Query variables.
 * @return string[]
 */
function simple_llmo_llms_txt_query_var( $vars ) {
	$vars[] = 'simple_llmo_llms_txt';
	return $vars;
}
add_filter( 'query_vars', 'simple_llmo_llms_txt_query_var' );

/**
 * Formats one link line: "- [Title](URL): description".
 *
 * @param WP_Post $post Post or page.
 * @return string
 */
function simple_llmo_llms_txt_line( $post ) {
	$title = simple_llmo_plain_text( $post->post_title );
	if ( '' === $title ) {
		return '';
	}
	// Square brackets would break the Markdown link.
	$title = str_replace( array( '[', ']' ), array( '(', ')' ), $title );

	$line        = '- [' . $title . '](' . get_permalink( $post ) . ')';
	$description = simple_llmo_get_post_description( $post );
	if ( '' !== $description ) {
		$line .= ': ' . $description;
	}
	return $line . "\n";
}

/**
 * Most custom post type items with an FAQ listed in the FAQ section.
 */
const SIMPLE_LLMO_LLMS_FAQ_ITEMS = 100;

/**
 * Formats the FAQ of a page as link lines: "- [Question](page URL): answer".
 * Uses the same saved FAQ as the page and the FAQPage markup.
 *
 * @param WP_Post $page Page or custom post type item.
 * @return string Empty when the page has no FAQ or the FAQ is hidden.
 */
function simple_llmo_llms_txt_faq_lines( $page ) {
	if ( simple_llmo_is_faq_hidden( $page->ID ) ) {
		return '';
	}

	$lines = '';
	$url   = get_permalink( $page );
	foreach ( simple_llmo_get_faq( $page->ID ) as $item ) {
		$question = simple_llmo_plain_text( $item['q'] );
		$answer   = simple_llmo_plain_text( $item['a'] );
		if ( '' === $question || '' === $answer ) {
			continue;
		}
		// Square brackets would break the Markdown link.
		$question = str_replace( array( '[', ']' ), array( '(', ')' ), $question );
		$lines   .= '- [' . $question . '](' . $url . '): ' . $answer . "\n";
	}
	return $lines;
}

/**
 * Builds the llms.txt text.
 *
 * @return string
 */
function simple_llmo_build_llms_txt() {
	$organization = simple_llmo_get_organization_settings();
	$text         = '# ' . simple_llmo_plain_text( get_bloginfo( 'name' ) ) . "\n\n";

	$tagline = simple_llmo_plain_text( get_bloginfo( 'description' ) );
	if ( '' !== $tagline ) {
		$text .= '> ' . $tagline . "\n\n";
	}
	if ( '' !== $organization['description'] ) {
		$text .= $organization['description'] . "\n\n";
	}

	// Pages: all published pages, except password-protected ones and pages switched off in the settings.
	$pages = get_pages(
		array(
			'post_status' => 'publish',
			'sort_column' => 'menu_order,post_title',
		)
	);
	$lines     = '';
	$faq_lines = '';
	foreach ( $pages as $page ) {
		if ( post_password_required( $page ) || get_post_meta( $page->ID, '_simple_llmo_disabled', true ) ) {
			continue;
		}
		$lines     .= simple_llmo_llms_txt_line( $page );
		$faq_lines .= simple_llmo_llms_txt_faq_lines( $page );
	}
	if ( '' !== $lines ) {
		$text .= "## Pages\n\n" . $lines . "\n";
	}

	// Custom post types (products, works and so on): one section each, the most recent items.
	$custom_types = simple_llmo_custom_post_types();
	foreach ( $custom_types as $type ) {
		$object = get_post_type_object( $type );
		if ( ! $object ) {
			continue;
		}
		$items = get_posts(
			array(
				'post_type'        => $type,
				'post_status'      => 'publish',
				'posts_per_page'   => SIMPLE_LLMO_LLMS_POSTS,
				'has_password'     => false,
				'suppress_filters' => false,
			)
		);
		$lines = '';
		foreach ( $items as $item ) {
			$lines .= simple_llmo_llms_txt_line( $item );
		}
		if ( '' !== $lines ) {
			$text .= '## ' . simple_llmo_plain_text( $object->labels->name ) . "\n\n" . $lines . "\n";
		}
	}

	// FAQs of custom post type items, also older ones that are not listed above.
	if ( $custom_types ) {
		$items = get_posts(
			array(
				'post_type'        => $custom_types,
				'post_status'      => 'publish',
				'posts_per_page'   => SIMPLE_LLMO_LLMS_FAQ_ITEMS,
				'has_password'     => false,
				'meta_key'         => '_simple_llmo_faq', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Only items with an FAQ, at most SIMPLE_LLMO_LLMS_FAQ_ITEMS.
				'suppress_filters' => false,
			)
		);
		foreach ( $items as $item ) {
			$faq_lines .= simple_llmo_llms_txt_faq_lines( $item );
		}
	}

	// FAQ: the questions and answers entered on pages and custom post types, each linked to its page.
	if ( '' !== $faq_lines ) {
		$text .= "## FAQ\n\n" . $faq_lines . "\n";
	}

	// Posts: the most recent ones.
	$posts = get_posts(
		array(
			'post_type'        => 'post',
			'post_status'      => 'publish',
			'posts_per_page'   => SIMPLE_LLMO_LLMS_POSTS,
			'has_password'     => false,
			'suppress_filters' => false,
		)
	);
	$lines = '';
	foreach ( $posts as $post ) {
		$lines .= simple_llmo_llms_txt_line( $post );
	}
	if ( '' !== $lines ) {
		$text .= "## Recent posts\n\n" . $lines . "\n";
	}

	/**
	 * Filters the llms.txt text before output.
	 *
	 * @param string $text llms.txt content (Markdown).
	 */
	return (string) apply_filters( 'simple_llmo_llms_txt', rtrim( $text ) . "\n" );
}

/**
 * Answers requests for /llms.txt.
 * Runs before redirect_canonical, so no trailing slash is added.
 */
function simple_llmo_llms_txt_serve() {
	if ( ! get_query_var( 'simple_llmo_llms_txt' ) ) {
		return;
	}

	if ( ! simple_llmo_llms_txt_is_enabled() ) {
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
		return;
	}

	status_header( 200 );
	header( 'Content-Type: text/plain; charset=utf-8' );
	echo simple_llmo_build_llms_txt(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain text response, not HTML.
	exit;
}
add_action( 'template_redirect', 'simple_llmo_llms_txt_serve', 0 );
