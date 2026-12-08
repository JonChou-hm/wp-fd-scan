<?php
/**
 * Builds and outputs the JSON-LD (@graph) for the current page.
 *
 * Output: Organization / WebSite / WebPage / BreadcrumbList / BlogPosting / FAQPage.
 *
 * @package Simple_LLMO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Returns the name of an active SEO plugin that outputs its own structured data.
 *
 * @return string Plugin name, or an empty string when none is active.
 */
function simple_llmo_detect_seo_plugin() {
	if ( defined( 'WPSEO_VERSION' ) ) {
		return 'Yoast SEO';
	}
	if ( defined( 'RANK_MATH_VERSION' ) ) {
		return 'Rank Math';
	}
	if ( defined( 'AIOSEO_VERSION' ) || class_exists( 'AIOSEO\\Plugin\\AIOSEO', false ) ) {
		return 'All in One SEO';
	}
	if ( defined( 'SEOPRESS_VERSION' ) ) {
		return 'SEOPress';
	}
	if ( defined( 'THE_SEO_FRAMEWORK_VERSION' ) ) {
		return 'The SEO Framework';
	}
	return '';
}

/**
 * Whether this plugin should output JSON-LD.
 * Off when an SEO plugin is active, to avoid duplicate structured data.
 *
 * @return bool
 */
function simple_llmo_is_enabled() {
	$enabled = '' === simple_llmo_detect_seo_plugin();

	/**
	 * Filters whether the structured data is output.
	 *
	 * @param bool $enabled Default: true unless an SEO plugin is active.
	 */
	return (bool) apply_filters( 'simple_llmo_enabled', $enabled );
}

/**
 * Converts a value to single-line plain text.
 *
 * @param mixed $value Raw value.
 * @return string
 */
function simple_llmo_plain_text( $value ) {
	if ( ! is_scalar( $value ) ) {
		return '';
	}
	$value = wp_strip_all_tags( (string) $value );
	$value = html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	return trim( preg_replace( '/\s+/u', ' ', $value ) );
}

/**
 * Returns the organization settings with defaults applied.
 *
 * @return array<string, string>
 */
function simple_llmo_get_organization_settings() {
	$defaults = array(
		'name'        => '',
		'description' => '',
		'logo'        => '',
		'telephone'   => '',
		'postal_code' => '',
		'region'      => '',
		'locality'    => '',
		'street'      => '',
		'country'     => '',
		'same_as'     => '',
	);

	$saved = get_option( 'simple_llmo_organization', array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}

	$settings = array();
	foreach ( $defaults as $key => $default ) {
		$settings[ $key ] = ( isset( $saved[ $key ] ) && is_string( $saved[ $key ] ) ) ? $saved[ $key ] : $default;
	}
	return $settings;
}

/**
 * Describes the page being viewed.
 *
 * @return array{url:string,name:string,post:?WP_Post,term:?WP_Term}|null Null when no WebPage should be output.
 */
function simple_llmo_get_page_context() {
	$context = array(
		'url'  => '',
		'name' => '',
		'post' => null,
		'term' => null,
	);
	$object  = get_queried_object();

	if ( is_front_page() ) {
		$context['url']  = home_url( '/' );
		$context['name'] = simple_llmo_plain_text( get_bloginfo( 'name' ) );
		if ( is_page() && $object instanceof WP_Post ) {
			$context['post'] = $object;
		}
		return $context;
	}

	if ( is_home() ) {
		$posts_page = (int) get_option( 'page_for_posts' );
		if ( ! $posts_page ) {
			return null;
		}
		$context['url']  = (string) get_permalink( $posts_page );
		$context['name'] = simple_llmo_plain_text( get_post_field( 'post_title', $posts_page ) );
		return $context['url'] ? $context : null;
	}

	if ( is_singular() && $object instanceof WP_Post ) {
		$context['url']  = (string) get_permalink( $object );
		$context['name'] = simple_llmo_plain_text( $object->post_title );
		$context['post'] = $object;
		return $context['url'] ? $context : null;
	}

	if ( ( is_category() || is_tag() || is_tax() ) && $object instanceof WP_Term ) {
		$link = get_term_link( $object );
		if ( is_wp_error( $link ) ) {
			return null;
		}
		$context['url']  = $link;
		$context['name'] = simple_llmo_plain_text( $object->name );
		$context['term'] = $object;
		return $context;
	}

	if ( is_author() && $object instanceof WP_User ) {
		$context['url']  = get_author_posts_url( $object->ID );
		$context['name'] = simple_llmo_plain_text( $object->display_name );
		return $context;
	}

	if ( is_post_type_archive() && $object instanceof WP_Post_Type ) {
		$link = get_post_type_archive_link( $object->name );
		if ( ! $link ) {
			return null;
		}
		$context['url']  = $link;
		$context['name'] = simple_llmo_plain_text( $object->labels->name );
		return $context;
	}

	// Date archives, search results and so on: no WebPage node.
	return null;
}

/**
 * Builds the breadcrumb trail for the current page.
 *
 * @param array $context Page context from simple_llmo_get_page_context().
 * @return array<int, array{name:string,url:string}>
 */
function simple_llmo_get_breadcrumb_trail( $context ) {
	if ( is_front_page() ) {
		return array();
	}

	$trail = array(
		array(
			'name' => __( 'Home', 'astrowave-simple-llmo' ),
			'url'  => home_url( '/' ),
		),
	);

	$post = $context['post'];
	$term = $context['term'];

	if ( $post instanceof WP_Post ) {
		if ( is_post_type_hierarchical( $post->post_type ) ) {
			foreach ( array_reverse( get_post_ancestors( $post ) ) as $ancestor_id ) {
				$trail[] = array(
					'name' => simple_llmo_plain_text( get_post_field( 'post_title', $ancestor_id ) ),
					'url'  => (string) get_permalink( $ancestor_id ),
				);
			}
		} elseif ( 'post' === $post->post_type ) {
			$posts_page = (int) get_option( 'page_for_posts' );
			if ( $posts_page ) {
				$trail[] = array(
					'name' => simple_llmo_plain_text( get_post_field( 'post_title', $posts_page ) ),
					'url'  => (string) get_permalink( $posts_page ),
				);
			}
			$category = simple_llmo_get_main_category( $post->ID );
			if ( $category ) {
				$trail = array_merge( $trail, simple_llmo_get_term_crumbs( $category ) );
			}
		} else {
			$archive = get_post_type_archive_link( $post->post_type );
			$type    = get_post_type_object( $post->post_type );
			if ( $archive && $type ) {
				$trail[] = array(
					'name' => simple_llmo_plain_text( $type->labels->name ),
					'url'  => $archive,
				);
			}
		}
	} elseif ( $term instanceof WP_Term ) {
		$crumbs = simple_llmo_get_term_crumbs( $term );
		array_pop( $crumbs ); // The term itself is added below.
		$trail = array_merge( $trail, $crumbs );
	}

	$trail[] = array(
		'name' => $context['name'],
		'url'  => $context['url'],
	);

	return $trail;
}

/**
 * Returns the category used for a post's breadcrumb and articleSection.
 * Other categories come before the default one. The default category is used
 * only when it has been renamed from "Uncategorized" (slug "uncategorized").
 *
 * @param int $post_id Post ID.
 * @return WP_Term|null
 */
function simple_llmo_get_main_category( $post_id ) {
	$categories = get_the_category( $post_id );
	if ( empty( $categories ) || is_wp_error( $categories ) ) {
		return null;
	}

	$default  = (int) get_option( 'default_category' );
	$fallback = null;
	foreach ( $categories as $category ) {
		if ( (int) $category->term_id !== $default ) {
			return $category;
		}
		if ( 'uncategorized' !== $category->slug ) {
			$fallback = $category;
		}
	}
	return $fallback;
}

/**
 * Returns breadcrumb items for a term: its ancestors, then the term itself.
 *
 * @param WP_Term $term Term.
 * @return array<int, array{name:string,url:string}>
 */
function simple_llmo_get_term_crumbs( $term ) {
	$ids   = array_reverse( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) );
	$ids[] = $term->term_id;

	$crumbs = array();
	foreach ( $ids as $term_id ) {
		$item = get_term( $term_id, $term->taxonomy );
		$link = ( $item instanceof WP_Term ) ? get_term_link( $item ) : null;
		if ( ! $item instanceof WP_Term || is_wp_error( $link ) ) {
			continue;
		}
		$crumbs[] = array(
			'name' => simple_llmo_plain_text( $item->name ),
			'url'  => $link,
		);
	}
	return $crumbs;
}

/**
 * Returns a short description of a post: the excerpt, or the start of the content.
 *
 * @param WP_Post $post Post.
 * @return string
 */
function simple_llmo_get_post_description( $post ) {
	if ( post_password_required( $post ) ) {
		return '';
	}

	if ( '' !== trim( $post->post_excerpt ) ) {
		return simple_llmo_plain_text( $post->post_excerpt );
	}

	$text = simple_llmo_plain_text( strip_shortcodes( $post->post_content ) );
	if ( mb_strlen( $text ) > 120 ) {
		$text = mb_substr( $text, 0, 120 ) . '…';
	}
	return $text;
}

/**
 * Builds the Organization node.
 *
 * @param string $org_id Node @id.
 * @return array<string, mixed>
 */
function simple_llmo_build_organization( $org_id ) {
	$settings = simple_llmo_get_organization_settings();
	$name     = '' !== $settings['name'] ? $settings['name'] : simple_llmo_plain_text( get_bloginfo( 'name' ) );

	$node = array(
		'@type' => 'Organization',
		'@id'   => $org_id,
		'name'  => $name,
		'url'   => home_url( '/' ),
	);

	if ( '' !== $settings['description'] ) {
		$node['description'] = $settings['description'];
	}

	$logo = '' !== $settings['logo'] ? $settings['logo'] : get_site_icon_url( 512 );
	if ( $logo ) {
		$node['logo'] = array(
			'@type' => 'ImageObject',
			'url'   => $logo,
		);
	}

	if ( '' !== $settings['telephone'] ) {
		$node['telephone'] = $settings['telephone'];
	}

	$address = array_filter(
		array(
			'postalCode'      => $settings['postal_code'],
			'addressRegion'   => $settings['region'],
			'addressLocality' => $settings['locality'],
			'streetAddress'   => $settings['street'],
			'addressCountry'  => $settings['country'],
		),
		'strlen'
	);
	// A country code alone is not an address.
	if ( array_diff_key( $address, array( 'addressCountry' => '' ) ) ) {
		$node['address'] = array_merge( array( '@type' => 'PostalAddress' ), $address );
	}

	$same_as = simple_llmo_parse_urls( $settings['same_as'] );
	if ( $same_as ) {
		$node['sameAs'] = $same_as;
	}

	return $node;
}

/**
 * Splits text with one URL per line into a list of http(s) URLs.
 *
 * @param string $text One URL per line.
 * @return string[]
 */
function simple_llmo_parse_urls( $text ) {
	$urls = array();
	foreach ( preg_split( '/\R/', (string) $text ) as $line ) {
		$url = esc_url_raw( trim( $line ), array( 'http', 'https' ) );
		if ( '' !== $url && ! in_array( $url, $urls, true ) ) {
			$urls[] = $url;
		}
	}
	return $urls;
}

/**
 * Builds the BlogPosting node for a blog post.
 *
 * @param WP_Post $post       Post.
 * @param string  $url        Post URL.
 * @param string  $webpage_id WebPage node @id.
 * @param string  $org_id     Organization node @id.
 * @param string  $language   Language code.
 * @return array<string, mixed>
 */
function simple_llmo_build_blog_posting( $post, $url, $webpage_id, $org_id, $language ) {
	$node = array(
		'@type'            => 'BlogPosting',
		'@id'              => $url . '#article',
		'isPartOf'         => array( '@id' => $webpage_id ),
		'mainEntityOfPage' => array( '@id' => $webpage_id ),
		'headline'         => simple_llmo_plain_text( $post->post_title ),
		'inLanguage'       => $language,
		'datePublished'    => get_the_date( DATE_W3C, $post ),
		'dateModified'     => get_the_modified_date( DATE_W3C, $post ),
		'publisher'        => array( '@id' => $org_id ),
	);

	$description = simple_llmo_get_post_description( $post );
	if ( '' !== $description ) {
		$node['description'] = $description;
	}

	$author_name = simple_llmo_plain_text( get_the_author_meta( 'display_name', (int) $post->post_author ) );
	if ( '' !== $author_name ) {
		$node['author'] = array(
			'@type' => 'Person',
			'name'  => $author_name,
			'url'   => get_author_posts_url( (int) $post->post_author ),
		);
	}

	$image = get_the_post_thumbnail_url( $post, 'full' );
	if ( $image ) {
		$node['image'] = array(
			'@type' => 'ImageObject',
			'url'   => $image,
		);
	}

	$category = simple_llmo_get_main_category( $post->ID );
	if ( $category ) {
		$node['articleSection'] = simple_llmo_plain_text( $category->name );
	}

	$tags = get_the_tags( $post->ID );
	if ( $tags && ! is_wp_error( $tags ) ) {
		$node['keywords'] = implode( ', ', array_map( 'simple_llmo_plain_text', wp_list_pluck( $tags, 'name' ) ) );
	}

	return $node;
}

/**
 * Builds the @graph nodes for the current page.
 *
 * @return array<int, array<string, mixed>>
 */
function simple_llmo_build_graph() {
	$home       = home_url( '/' );
	$org_id     = $home . '#organization';
	$website_id = $home . '#website';
	$language   = get_bloginfo( 'language' );

	$website = array(
		'@type'      => 'WebSite',
		'@id'        => $website_id,
		'url'        => $home,
		'name'       => simple_llmo_plain_text( get_bloginfo( 'name' ) ),
		'inLanguage' => $language,
		'publisher'  => array( '@id' => $org_id ),
	);
	$tagline = simple_llmo_plain_text( get_bloginfo( 'description' ) );
	if ( '' !== $tagline ) {
		$website['description'] = $tagline;
	}

	$graph   = array( simple_llmo_build_organization( $org_id ), $website );
	$context = simple_llmo_get_page_context();

	if ( $context ) {
		$post       = $context['post'];
		$webpage_id = $context['url'] . '#webpage';

		$webpage = array(
			'@type'      => 'WebPage',
			'@id'        => $webpage_id,
			'url'        => $context['url'],
			'name'       => $context['name'],
			'isPartOf'   => array( '@id' => $website_id ),
			'inLanguage' => $language,
		);

		if ( is_front_page() ) {
			$webpage['about'] = array( '@id' => $org_id );
		}

		if ( $post instanceof WP_Post ) {
			$webpage['datePublished'] = get_the_date( DATE_W3C, $post );
			$webpage['dateModified']  = get_the_modified_date( DATE_W3C, $post );
		}

		$trail      = simple_llmo_get_breadcrumb_trail( $context );
		$breadcrumb = null;
		if ( count( $trail ) >= 2 ) {
			$elements = array();
			foreach ( $trail as $index => $crumb ) {
				$elements[] = array(
					'@type'    => 'ListItem',
					'position' => $index + 1,
					'name'     => $crumb['name'],
					'item'     => $crumb['url'],
				);
			}
			$breadcrumb            = array(
				'@type'           => 'BreadcrumbList',
				'@id'             => $context['url'] . '#breadcrumb',
				'itemListElement' => $elements,
			);
			$webpage['breadcrumb'] = array( '@id' => $breadcrumb['@id'] );
		}

		// FAQ: one set per page (pages and custom post types). FAQPage is a kind of WebPage, so the same node carries both types.
		if ( $post instanceof WP_Post && in_array( $post->post_type, simple_llmo_faq_post_types(), true ) && ! post_password_required( $post ) && ! simple_llmo_is_faq_hidden( $post->ID ) ) {
			$questions = array();
			foreach ( simple_llmo_get_faq( $post->ID ) as $item ) {
				$questions[] = array(
					'@type'          => 'Question',
					'name'           => $item['q'],
					'acceptedAnswer' => array(
						'@type' => 'Answer',
						'text'  => $item['a'],
					),
				);
			}
			if ( $questions ) {
				$webpage['@type']      = array( 'WebPage', 'FAQPage' );
				$webpage['mainEntity'] = $questions;
			}
		}

		$graph[] = $webpage;
		if ( $breadcrumb ) {
			$graph[] = $breadcrumb;
		}

		if ( $post instanceof WP_Post && 'post' === $post->post_type ) {
			$graph[] = simple_llmo_build_blog_posting( $post, $context['url'], $webpage_id, $org_id, $language );
		}
	}

	/**
	 * Filters the @graph nodes before output.
	 *
	 * @param array<int, array<string, mixed>> $graph Schema nodes.
	 */
	return apply_filters( 'simple_llmo_graph', $graph );
}

/**
 * Prints the JSON-LD in <head>.
 */
function simple_llmo_output() {
	if ( is_feed() || is_404() || ! simple_llmo_is_enabled() ) {
		return;
	}

	// Pages switched off in the page list on the settings screen.
	if ( is_page() && get_post_meta( get_queried_object_id(), '_simple_llmo_disabled', true ) ) {
		return;
	}

	$graph = simple_llmo_build_graph();
	if ( empty( $graph ) || ! is_array( $graph ) ) {
		return;
	}

	$payload = array(
		'@context' => 'https://schema.org',
		'@graph'   => array_values( $graph ),
	);

	// JSON_HEX_TAG and JSON_HEX_AMP keep "</script>" and "&" from breaking out of the script element.
	$json = wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP );
	if ( ! $json ) {
		return;
	}

	echo "\n" . '<script type="application/ld+json">' . $json . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON encoded above with JSON_HEX_TAG.
}
add_action( 'wp_head', 'simple_llmo_output', 20 );
