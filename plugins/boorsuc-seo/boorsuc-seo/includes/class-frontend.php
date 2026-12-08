<?php
/**
 * Optional front-end outputs (no AI): meta description + JSON-LD.
 *
 * @package BoorsucSEO
 */

namespace BoorsucSEO;

defined( 'ABSPATH' ) || exit;

class Frontend {

	public function __construct() {
		add_action( 'wp_head', array( $this, 'maybe_output_meta_description' ), 5 );
		add_action( 'wp_head', array( $this, 'maybe_output_jsonld' ), 6 );
		add_action( 'wp_head', array( $this, 'maybe_output_faq_jsonld' ), 6 );
	}

	public function maybe_output_meta_description(): void {
		if ( is_admin() || is_feed() || is_robots() ) {
			return;
		}

		if ( ! is_singular() ) {
			return;
		}

		$settings = Settings::get();
		if ( empty( $settings['auto_meta_description'] ) ) {
			return;
		}

		$post = get_queried_object();
		if ( ! $post instanceof \WP_Post ) {
			return;
		}

		// If another SEO plugin is active, prefer not to output duplicates.
		if ( has_action( 'wp_head', 'wpseo_head' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' ) ) {
			return;
		}

		$desc = self::generate_meta_description( $post );
		if ( '' === $desc ) {
			return;
		}

		printf( "<meta name=\"description\" content=\"%s\" />\n", esc_attr( $desc ) );
	}

	public function maybe_output_jsonld(): void {
		if ( is_admin() || is_feed() || is_robots() ) {
			return;
		}

		if ( ! is_singular() ) {
			return;
		}

		$settings = Settings::get();
		if ( empty( $settings['auto_jsonld'] ) ) {
			return;
		}

		$post = get_queried_object();
		if ( ! $post instanceof \WP_Post ) {
			return;
		}

		// Avoid competing markup with major SEO plugins.
		if ( has_action( 'wp_head', 'wpseo_head' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' ) ) {
			return;
		}

		$data = self::build_jsonld( $post );
		if ( empty( $data ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-LD encoded via encode_jsonld_for_script().
		echo '<script type="application/ld+json">' . self::encode_jsonld_for_script( $data ) . "</script>\n";
	}

	public function maybe_output_faq_jsonld(): void {
		if ( is_admin() || is_feed() || is_robots() ) {
			return;
		}

		if ( ! is_singular() ) {
			return;
		}

		$settings = Settings::get();
		if ( ! empty( $settings['auto_jsonld'] ) ) {
			// FAQPage is included in the main JSON-LD graph when auto JSON-LD is enabled.
			return;
		}

		$post = get_queried_object();
		if ( ! $post instanceof \WP_Post ) {
			return;
		}

		if ( has_action( 'wp_head', 'wpseo_head' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' ) ) {
			return;
		}

		if ( Faq_Parser::has_third_party_faq_schema( $post ) ) {
			return;
		}

		$pairs = Faq_Parser::get_stored_pairs( (int) $post->ID );
		if ( count( $pairs ) < Faq_Parser::MIN_PAIRS_FOR_SCHEMA ) {
			return;
		}

		$url = get_permalink( $post );
		if ( ! is_string( $url ) || '' === $url ) {
			return;
		}

		$data = array(
			'@context'   => 'https://schema.org',
			'@type'      => 'FAQPage',
			'mainEntity' => Faq_Parser::build_schema_entities( $pairs ),
		);

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-LD encoded via encode_jsonld_for_script().
		echo '<script type="application/ld+json">' . self::encode_jsonld_for_script( $data ) . "</script>\n";
	}

	/**
	 * Encode JSON-LD safely for embedding inside a <script> tag.
	 *
	 * @param array<string, mixed> $data Structured data payload.
	 */
	private static function encode_jsonld_for_script( array $data ): string {
		$json = wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( ! is_string( $json ) || '' === $json ) {
			return '{}';
		}

		// Prevent </script> breakouts in HTML script context.
		return str_replace( '</', '\u003c/', $json );
	}

	/**
	 * Append FAQPage node to an existing JSON-LD graph when FAQ meta exists.
	 *
	 * @param array<string, mixed> $data
	 * @return array<string, mixed>
	 */
	public static function append_faq_to_jsonld( array $data, \WP_Post $post ): array {
		if ( Faq_Parser::has_third_party_faq_schema( $post ) ) {
			return $data;
		}

		$pairs = Faq_Parser::get_stored_pairs( (int) $post->ID );
		if ( count( $pairs ) < Faq_Parser::MIN_PAIRS_FOR_SCHEMA ) {
			return $data;
		}

		$graph = is_array( $data['@graph'] ?? null ) ? $data['@graph'] : array();
		$graph[] = array(
			'@type'      => 'FAQPage',
			'mainEntity' => Faq_Parser::build_schema_entities( $pairs ),
		);
		$data['@graph'] = $graph;

		return $data;
	}

	/**
	 * Deterministic meta description:
	 * - Prefer excerpt when available (manual control)
	 * - Fallback to first paragraph/text from content
	 */
	public static function generate_meta_description( \WP_Post $post ): string {
		$excerpt = trim( wp_strip_all_tags( (string) $post->post_excerpt ) );
		if ( '' !== $excerpt ) {
			return self::clip_description( $excerpt, 160 );
		}

		$extracted = Content_Extractor::extract_text_for_post( $post );
		if ( '' !== $extracted ) {
			return self::clip_description( $extracted, 160 );
		}

		$content = trim( wp_strip_all_tags( (string) $post->post_content ) );
		if ( '' === $content ) {
			return '';
		}

		return self::clip_description( $content, 160 );
	}

	public static function clip_description( string $text, int $max_len ): string {
		return self::clip( $text, $max_len );
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function build_jsonld( \WP_Post $post ): array {
		$url   = get_permalink( $post );
		$title = get_the_title( $post );

		if ( ! is_string( $url ) || '' === $url ) {
			return array();
		}

		$site_name = (string) get_bloginfo( 'name' );
		$desc      = self::generate_meta_description( $post );
		$img       = get_the_post_thumbnail_url( $post, 'full' );

		$type = 'Article';
		if ( 'post' === $post->post_type ) {
			$type = 'BlogPosting';
		}

		$org = array(
			'@type' => 'Organization',
			'name'  => $site_name,
			'url'   => home_url( '/' ),
		);

		$article = array(
			'@type'            => $type,
			'mainEntityOfPage' => array(
				'@type' => 'WebPage',
				'@id'   => $url,
			),
			'headline'         => $title,
			'description'      => $desc,
			'datePublished'    => get_the_date( DATE_W3C, $post ),
			'dateModified'     => get_the_modified_date( DATE_W3C, $post ),
			'author'           => array(
				'@type' => 'Person',
				'name'  => get_the_author_meta( 'display_name', (int) $post->post_author ),
			),
			'publisher'        => $org,
		);

		if ( is_string( $img ) && '' !== $img ) {
			$article['image'] = array( $img );
		}

		return self::append_faq_to_jsonld(
			array(
				'@context' => 'https://schema.org',
				'@graph'   => array( $org, $article ),
			),
			$post
		);
	}

	private static function clip( string $text, int $max_len ): string {
		$text = preg_replace( '/\s+/', ' ', trim( $text ) );
		$text = is_string( $text ) ? $text : '';

		if ( mb_strlen( $text ) <= $max_len ) {
			return $text;
		}

		return rtrim( mb_substr( $text, 0, $max_len - 1 ) ) . '…';
	}
}

