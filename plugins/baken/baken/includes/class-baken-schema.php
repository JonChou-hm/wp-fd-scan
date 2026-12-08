<?php
/**
 * JSON-LD structured data.
 *
 * @package Baken
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Outputs a compact schema.org graph that AI systems and search engines read.
 */
class BAKEN_Schema {

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'wp_head', array( __CLASS__, 'output' ), 5 );
	}

	/**
	 * Name of an active SEO plugin that already prints schema, if any.
	 *
	 * @return string
	 */
	public static function conflicting_plugin() {
		$map = array(
			'WPSEO_VERSION'             => 'Yoast SEO',
			'RANK_MATH_VERSION'         => 'Rank Math',
			'AIOSEO_VERSION'            => 'All in One SEO',
			'SEOPRESS_VERSION'          => 'SEOPress',
			'THE_SEO_FRAMEWORK_VERSION' => 'The SEO Framework',
		);
		foreach ( $map as $constant => $name ) {
			if ( defined( $constant ) ) {
				return $name;
			}
		}
		return '';
	}

	/**
	 * Whether output is active for this request.
	 *
	 * With an SEO plugin installed we stay silent only if it really prints JSON-LD:
	 * its schema module can be switched off, and then the site has no structured data at all.
	 *
	 * @return bool
	 */
	public static function is_active() {
		if ( ! BAKEN_Settings::get( 'schema_enabled' ) ) {
			return false;
		}
		if ( '' === self::conflicting_plugin() || BAKEN_Settings::get( 'schema_force' ) ) {
			return true;
		}
		return 'no' === get_option( 'baken_external_schema' );
	}

	/**
	 * Check a real article page for JSON-LD printed by anything other than this plugin.
	 * Stores 'yes', 'no' or 'unknown' in the baken_external_schema option.
	 *
	 * @return string
	 */
	public static function detect_external() {
		if ( '' === self::conflicting_plugin() ) {
			update_option( 'baken_external_schema', 'unknown', false );
			return 'unknown';
		}

		$posts = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'has_password'   => false,
			)
		);
		$url   = $posts ? get_permalink( $posts[0] ) : home_url( '/' );

		$response = wp_remote_get(
			add_query_arg( 'baken_check', time(), $url ),
			array(
				'timeout'    => 10,
				'user-agent' => 'Baken-SelfCheck',
			)
		);
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return (string) get_option( 'baken_external_schema', 'unknown' );
		}

		$found = false;
		if ( preg_match_all( '/<script[^>]+application\/ld\+json[^>]*>/i', wp_remote_retrieve_body( $response ), $tags ) ) {
			foreach ( $tags[0] as $tag ) {
				if ( false === strpos( $tag, 'baken-schema' ) ) {
					$found = true;
					break;
				}
			}
		}

		$state = $found ? 'yes' : 'no';
		update_option( 'baken_external_schema', $state, false );
		return $state;
	}

	/**
	 * Print the JSON-LD block.
	 */
	public static function output() {
		if ( ! self::is_active() || is_404() || is_search() ) {
			return;
		}
		$graph = self::graph();
		if ( ! $graph ) {
			return;
		}
		$json = wp_json_encode(
			array(
				'@context' => 'https://schema.org',
				'@graph'   => $graph,
			),
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
		);
		wp_print_inline_script_tag(
			str_replace( '</', '<\/', $json ),
			array(
				'type'  => 'application/ld+json',
				'class' => 'baken-schema',
			)
		);
	}

	/**
	 * Build the graph for the current request.
	 *
	 * @return array
	 */
	public static function graph() {
		$home    = home_url( '/' );
		$org_id  = $home . '#publisher';
		$site_id = $home . '#website';
		$lang    = get_bloginfo( 'language' );
		$graph   = array();

		$publisher = array(
			'@type' => BAKEN_Settings::get( 'org_type' ),
			'@id'   => $org_id,
			'name'  => BAKEN_Settings::get( 'org_name' ) ? BAKEN_Settings::get( 'org_name' ) : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'url'   => $home,
		);
		$logo      = self::logo_url();
		if ( $logo ) {
			$publisher[ 'Person' === $publisher['@type'] ? 'image' : 'logo' ] = $logo;
		}
		$same_as = array_filter( array_map( 'trim', explode( "\n", (string) BAKEN_Settings::get( 'org_same_as' ) ) ) );
		if ( $same_as ) {
			$publisher['sameAs'] = array_values( $same_as );
		}
		$graph[] = $publisher;

		$website = array(
			'@type'      => 'WebSite',
			'@id'        => $site_id,
			'url'        => $home,
			'name'       => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'publisher'  => array( '@id' => $org_id ),
			'inLanguage' => $lang,
		);
		$tagline = get_bloginfo( 'description' );
		if ( $tagline ) {
			$website['description'] = wp_specialchars_decode( $tagline, ENT_QUOTES );
		}
		$graph[] = $website;

		if ( is_singular() ) {
			$post = get_queried_object();
			if ( $post instanceof WP_Post ) {
				$graph[] = self::entity_for_post( $post, $site_id, $org_id, $lang );
			}
		}

		/**
		 * Filter the schema graph.
		 *
		 * @param array $graph Graph nodes.
		 */
		return apply_filters( 'baken_schema_graph', $graph );
	}

	/**
	 * Article / WebPage node for a post.
	 *
	 * @param WP_Post $post    Post.
	 * @param string  $site_id WebSite @id.
	 * @param string  $org_id  Publisher @id.
	 * @param string  $lang    Language.
	 * @return array
	 */
	private static function entity_for_post( $post, $site_id, $org_id, $lang ) {
		$url  = get_permalink( $post );
		$type = 'post' === $post->post_type ? 'BlogPosting' : ( 'page' === $post->post_type ? 'WebPage' : 'Article' );

		$node = array(
			'@type'         => $type,
			'@id'           => $url . '#main',
			'url'           => $url,
			'headline'      => wp_strip_all_tags( get_the_title( $post ) ),
			'datePublished' => get_the_date( DATE_W3C, $post ),
			'dateModified'  => get_the_modified_date( DATE_W3C, $post ),
			'inLanguage'    => $lang,
			'isPartOf'      => array( '@id' => $site_id ),
			'publisher'     => array( '@id' => $org_id ),
		);
		if ( 'WebPage' === $type ) {
			$node['name'] = $node['headline'];
			unset( $node['headline'] );
		}

		$excerpt = has_excerpt( $post ) ? $post->post_excerpt : wp_trim_words( wp_strip_all_tags( strip_shortcodes( excerpt_remove_blocks( $post->post_content ) ) ), 40, '…' );
		if ( $excerpt ) {
			$node['description'] = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $excerpt ) ) );
		}

		$image = get_the_post_thumbnail_url( $post, 'full' );
		if ( $image ) {
			$node['image'] = $image;
		}

		if ( 'WebPage' !== $type ) {
			$author = get_userdata( (int) $post->post_author );
			if ( $author ) {
				$node['author'] = array(
					'@type' => 'Person',
					'name'  => $author->display_name,
					'url'   => get_author_posts_url( $author->ID ),
				);
			}
			$node['mainEntityOfPage'] = $url;
		}

		return $node;
	}

	/**
	 * Logo from settings, Customizer or site icon.
	 *
	 * @return string
	 */
	private static function logo_url() {
		$logo = BAKEN_Settings::get( 'org_logo' );
		if ( $logo ) {
			return $logo;
		}
		$custom = get_theme_mod( 'custom_logo' );
		if ( $custom ) {
			$src = wp_get_attachment_image_url( $custom, 'full' );
			if ( $src ) {
				return $src;
			}
		}
		$icon = get_site_icon_url( 512 );
		return $icon ? $icon : '';
	}
}
