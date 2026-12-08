<?php
/**
 * Meta Tag Handler: SEO Title, Dual-Title (Discover/OG), Description, Open Graph, Twitter Card, Canonical URL, Robots.
 *
 * @package NeoTrends_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NeoTrends_SEO_Meta {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'register_meta_fields' ) );
		add_action( 'wp_head', array( $this, 'output_meta_tags' ), 1 );
		add_action( 'wp_head', array( $this, 'output_og_tags' ), 2 );
		add_action( 'wp_head', array( $this, 'output_twitter_tags' ), 3 );
		add_action( 'wp_head', array( $this, 'output_canonical' ), 4 );
		add_action( 'wp_head', array( $this, 'output_robots_meta' ), 5 );

		// Prevent duplicate core canonical and robots tags.
		remove_action( 'wp_head', 'rel_canonical' );
		remove_action( 'wp_head', 'wp_robots', 1 );

		add_filter( 'pre_get_document_title', array( $this, 'override_title' ), 999 );
	}

	/**
	 * Register post meta fields for REST API / Gutenberg.
	 */
	public function register_meta_fields() {
		$meta_fields = array(
			'_neotrends_seo_title'                   => 'sanitize_text_field',
			'_neotrends_seo_discover_title'          => 'sanitize_text_field',
			'_neotrends_seo_description'             => 'sanitize_textarea_field',
			'_neotrends_seo_focus_keyword'           => 'sanitize_text_field',
			'_neotrends_seo_og_image'                => 'esc_url_raw',
			'_neotrends_seo_canonical_url'           => 'esc_url_raw',
			'_neotrends_seo_robots'                  => 'sanitize_text_field',
			'_neotrends_seo_software_schema_enabled' => 'sanitize_text_field',
			'_neotrends_seo_software_name'           => 'sanitize_text_field',
			'_neotrends_seo_software_price'          => 'sanitize_text_field',
			'_neotrends_seo_software_currency'       => 'sanitize_text_field',
			'_neotrends_seo_software_os'             => 'sanitize_text_field',
			'_neotrends_seo_software_category'       => 'sanitize_text_field',
			'_neotrends_seo_software_rating_value'   => 'sanitize_text_field',
			'_neotrends_seo_software_review_count'   => 'sanitize_text_field',
			'_neotrends_seo_faq_items'               => array( $this, 'sanitize_faq_json' ),
			'_neotrends_seo_faq_render_html'         => 'sanitize_text_field',
		);

		foreach ( $meta_fields as $key => $sanitize_cb ) {
			register_post_meta(
				'',
				$key,
				array(
					'show_in_rest'      => true,
					'single'            => true,
					'type'              => 'string',
					'sanitize_callback' => $sanitize_cb,
					'auth_callback'     => function () {
						return current_user_can( 'edit_posts' );
					},
				)
			);
		}
	}

	/**
	 * Sanitize JSON-encoded FAQ items array.
	 *
	 * @param string $raw Raw JSON string.
	 * @return string Sanitized JSON string.
	 */
	public function sanitize_faq_json( $raw ) {
		if ( empty( $raw ) || ! is_string( $raw ) ) {
			return '[]';
		}

		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) ) {
			return '[]';
		}

		$clean = array();
		foreach ( $decoded as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$q = isset( $item['question'] ) ? sanitize_text_field( $item['question'] ) : '';
			$a = isset( $item['answer'] ) ? sanitize_textarea_field( $item['answer'] ) : '';
			if ( '' !== $q && '' !== $a ) {
				$clean[] = array(
					'question' => $q,
					'answer'   => $a,
				);
			}
		}

		return wp_json_encode( $clean );
	}

	/**
	 * Override document <title> with custom SEO title.
	 *
	 * @param string $title Default document title.
	 * @return string
	 */
	public function override_title( $title ) {
		if ( is_singular() ) {
			$custom_title = get_post_meta( get_the_ID(), '_neotrends_seo_title', true );
			if ( ! empty( $custom_title ) ) {
				return wp_strip_all_tags( $custom_title );
			}
		}
		return $title;
	}

	/**
	 * Output meta description tag.
	 */
	public function output_meta_tags() {
		if ( ! is_singular() ) {
			return;
		}

		$description = get_post_meta( get_the_ID(), '_neotrends_seo_description', true );
		if ( ! empty( $description ) ) {
			echo '<meta name="description" content="' . esc_attr( wp_strip_all_tags( $description ) ) . '">' . "\n";
		}
	}

	/**
	 * Output Open Graph meta tags (with Dual-Title support for Google Discover & social feeds).
	 */
	public function output_og_tags() {
		if ( ! is_singular() ) {
			return;
		}

		$post_id        = get_the_ID();
		$discover_title = get_post_meta( $post_id, '_neotrends_seo_discover_title', true );
		$seo_title      = get_post_meta( $post_id, '_neotrends_seo_title', true );
		$title          = ! empty( $discover_title ) ? $discover_title : ( ! empty( $seo_title ) ? $seo_title : get_the_title( $post_id ) );

		$description = get_post_meta( $post_id, '_neotrends_seo_description', true );
		if ( empty( $description ) ) {
			$description = wp_trim_words( get_the_excerpt( $post_id ), 25 );
		}

		$og_image   = get_post_meta( $post_id, '_neotrends_seo_og_image', true );
		$url        = get_permalink( $post_id );
		$img_width  = 0;
		$img_height = 0;
		$img_alt    = $title;

		$thumb_id = get_post_thumbnail_id( $post_id );
		if ( ! empty( $og_image ) && function_exists( 'attachment_url_to_postid' ) ) {
			$custom_att_id = attachment_url_to_postid( $og_image );
			if ( $custom_att_id ) {
				$thumb_id = $custom_att_id;
			}
		}

		if ( $thumb_id ) {
			$img_src = wp_get_attachment_image_src( $thumb_id, 'full' );
			if ( $img_src ) {
				if ( empty( $og_image ) ) {
					$og_image = $img_src[0];
				}
				$img_width  = ! empty( $img_src[1] ) ? absint( $img_src[1] ) : 0;
				$img_height = ! empty( $img_src[2] ) ? absint( $img_src[2] ) : 0;
			}
			$custom_alt = get_post_meta( $thumb_id, '_wp_attachment_image_alt', true );
			if ( ! empty( $custom_alt ) ) {
				$img_alt = $custom_alt;
			}
		}

		echo '<meta property="og:type" content="article">' . "\n";
		echo '<meta property="og:title" content="' . esc_attr( wp_strip_all_tags( $title ) ) . '">' . "\n";

		if ( ! empty( $description ) ) {
			echo '<meta property="og:description" content="' . esc_attr( wp_strip_all_tags( $description ) ) . '">' . "\n";
		}

		echo '<meta property="og:url" content="' . esc_url( $url ) . '">' . "\n";
		echo '<meta property="og:site_name" content="' . esc_attr( get_bloginfo( 'name' ) ) . '">' . "\n";

		if ( ! empty( $og_image ) ) {
			echo '<meta property="og:image" content="' . esc_url( $og_image ) . '">' . "\n";
			if ( $img_width > 0 && $img_height > 0 ) {
				echo '<meta property="og:image:width" content="' . esc_attr( $img_width ) . '">' . "\n";
				echo '<meta property="og:image:height" content="' . esc_attr( $img_height ) . '">' . "\n";
			}
			echo '<meta property="og:image:alt" content="' . esc_attr( wp_strip_all_tags( $img_alt ) ) . '">' . "\n";
		}

		echo '<meta property="article:published_time" content="' . esc_attr( get_the_date( 'c', $post_id ) ) . '">' . "\n";
		echo '<meta property="article:modified_time" content="' . esc_attr( get_the_modified_date( 'c', $post_id ) ) . '">' . "\n";
		echo '<meta property="article:author" content="' . esc_attr( get_the_author_meta( 'display_name', get_post_field( 'post_author', $post_id ) ) ) . '">' . "\n";

		$cats = get_the_category( $post_id );
		if ( ! empty( $cats ) ) {
			echo '<meta property="article:section" content="' . esc_attr( $cats[0]->name ) . '">' . "\n";
		}

		$tags = get_the_tags( $post_id );
		if ( ! empty( $tags ) && ! is_wp_error( $tags ) ) {
			foreach ( $tags as $tag ) {
				echo '<meta property="article:tag" content="' . esc_attr( $tag->name ) . '">' . "\n";
			}
		}
	}

	/**
	 * Output Twitter Card meta tags (with Dual-Title support).
	 */
	public function output_twitter_tags() {
		if ( ! is_singular() ) {
			return;
		}

		$post_id        = get_the_ID();
		$discover_title = get_post_meta( $post_id, '_neotrends_seo_discover_title', true );
		$seo_title      = get_post_meta( $post_id, '_neotrends_seo_title', true );
		$title          = ! empty( $discover_title ) ? $discover_title : ( ! empty( $seo_title ) ? $seo_title : get_the_title( $post_id ) );

		$description = get_post_meta( $post_id, '_neotrends_seo_description', true );
		if ( empty( $description ) ) {
			$description = wp_trim_words( get_the_excerpt( $post_id ), 25 );
		}

		$og_image = get_post_meta( $post_id, '_neotrends_seo_og_image', true );
		if ( empty( $og_image ) ) {
			$og_image = get_the_post_thumbnail_url( $post_id, 'full' );
		}

		echo '<meta name="twitter:card" content="summary_large_image">' . "\n";
		echo '<meta name="twitter:title" content="' . esc_attr( wp_strip_all_tags( $title ) ) . '">' . "\n";

		if ( ! empty( $description ) ) {
			echo '<meta name="twitter:description" content="' . esc_attr( wp_strip_all_tags( $description ) ) . '">' . "\n";
		}

		if ( ! empty( $og_image ) ) {
			echo '<meta name="twitter:image" content="' . esc_url( $og_image ) . '">' . "\n";
		}
	}

	/**
	 * Output canonical URL tag.
	 */
	public function output_canonical() {
		if ( ! is_singular() ) {
			return;
		}

		$post_id   = get_the_ID();
		$canonical = get_post_meta( $post_id, '_neotrends_seo_canonical_url', true );

		if ( empty( $canonical ) ) {
			$canonical = get_permalink( $post_id );
		}

		if ( ! empty( $canonical ) ) {
			echo '<link rel="canonical" href="' . esc_url( $canonical ) . '">' . "\n";
		}
	}

	/**
	 * Output robots meta tag with Google Discover large image preview directives.
	 */
	public function output_robots_meta() {
		if ( '0' === (string) get_option( 'blog_public' ) ) {
			echo '<meta name="robots" content="noindex, nofollow">' . "\n";
			return;
		}

		if ( is_singular() ) {
			$post_id = get_the_ID();
			$robots  = get_post_meta( $post_id, '_neotrends_seo_robots', true );
			$allowed = array( 'index,follow', 'noindex,follow', 'noindex,nofollow' );

			if ( ! empty( $robots ) && 'index,follow' !== $robots && in_array( $robots, $allowed, true ) ) {
				echo '<meta name="robots" content="' . esc_attr( $robots ) . '">' . "\n";
				return;
			}
		}

		echo '<meta name="robots" content="index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1">' . "\n";
	}
}

new NeoTrends_SEO_Meta();
