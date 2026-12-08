<?php
/**
 * Frontend metadata.
 *
 * @package RankProSEO
 */

namespace RankProSEO\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Generates SEO, robots, canonical, social, verification, and analytics tags.
 */
final class Meta {
	/**
	 * Get normalized post meta.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string,mixed>
	 */
	public static function get_post_meta( int $post_id ): array {
		$robots = get_post_meta( $post_id, '_rank_pro_seo_robots', true );
		return array(
			'title'       => (string) get_post_meta( $post_id, '_rank_pro_seo_title', true ),
			'description' => (string) get_post_meta( $post_id, '_rank_pro_seo_description', true ),
			'keywords'    => array_values( array_filter( (array) get_post_meta( $post_id, '_rank_pro_seo_keywords', true ) ) ),
			'canonical'   => (string) get_post_meta( $post_id, '_rank_pro_seo_canonical', true ),
			'robots'      => is_array( $robots ) && ! empty( $robots ) ? $robots : (array) rank_pro_seo_get_option( 'default_robots', array( 'index', 'follow' ) ),
			'schema_type' => (string) ( get_post_meta( $post_id, '_rank_pro_seo_schema_type', true ) ?: 'Article' ),
			'social_title'       => (string) get_post_meta( $post_id, '_rank_pro_seo_social_title', true ),
			'social_description' => (string) get_post_meta( $post_id, '_rank_pro_seo_social_description', true ),
			'social_image'       => (string) get_post_meta( $post_id, '_rank_pro_seo_social_image', true ),
		);
	}

	/**
	 * Filter WordPress document title.
	 *
	 * @param string $title Existing title.
	 * @return string
	 */
	public static function document_title( string $title ): string {
		if ( ! is_singular() || ! rank_pro_seo_is_module_enabled( 'meta' ) ) {
			return $title;
		}

		$post = get_post();
		if ( ! $post instanceof \WP_Post ) {
			return $title;
		}

		$data      = self::get_post_meta( $post->ID );
		$seo_title = $data['title'] ?: rank_pro_seo_replace_vars( (string) rank_pro_seo_get_option( 'title_template', '%title% %separator% %sitename%' ), $post );

		return $seo_title ? apply_filters( 'rank_pro_seo_title', wp_strip_all_tags( $seo_title ) ) : $title;
	}

	/**
	 * Output tags.
	 *
	 * @return void
	 */
	public static function output(): void {
		if ( is_admin() || ! rank_pro_seo_is_module_enabled( 'meta' ) ) {
			return;
		}

		$title       = '';
		$description = '';
		$canonical   = '';
		$robots      = (array) rank_pro_seo_get_option( 'default_robots', array( 'index', 'follow' ) );
		$social_title       = '';
		$social_description = '';
		$social_image       = '';

		if ( is_singular() ) {
			$post = get_post();
			if ( ! $post instanceof \WP_Post ) {
				return;
			}
			$data        = self::get_post_meta( $post->ID );
			$title       = $data['title'] ?: rank_pro_seo_replace_vars( (string) rank_pro_seo_get_option( 'title_template', '%title% %separator% %sitename%' ), $post );
			$description = $data['description'] ?: rank_pro_seo_replace_vars( (string) rank_pro_seo_get_option( 'description_template', '%excerpt%' ), $post );
			$canonical   = $data['canonical'] ?: get_permalink( $post );
			$robots      = $data['robots'];
			$social_title       = $data['social_title'] ?: $title;
			$social_description = $data['social_description'] ?: $description;
			$social_image       = $data['social_image'] ?: get_the_post_thumbnail_url( $post, 'full' );
		} elseif ( is_home() || is_front_page() ) {
			$title       = get_bloginfo( 'name' ) . ' ' . rank_pro_seo_get_option( 'separator', '-' ) . ' ' . get_bloginfo( 'description' );
			$description = get_bloginfo( 'description' );
			$canonical   = home_url( add_query_arg( array(), $GLOBALS['wp']->request ?? '' ) );
			$social_title       = $title;
			$social_description = $description;
		} elseif ( is_archive() ) {
			$title       = wp_get_document_title();
			$description = get_the_archive_description();
			$canonical   = get_pagenum_link( max( 1, get_query_var( 'paged' ) ) );
			$social_title       = $title;
			$social_description = $description;
		}

		$title       = apply_filters( 'rank_pro_seo_title', wp_strip_all_tags( $title ) );
		$description = apply_filters( 'rank_pro_seo_description', wp_strip_all_tags( $description ) );
		$canonical   = apply_filters( 'rank_pro_seo_canonical', esc_url_raw( $canonical ) );
		$robots      = apply_filters( 'rank_pro_seo_robots', array_unique( array_map( 'sanitize_key', $robots ) ) );
		$social_image = $social_image ?: (string) rank_pro_seo_get_option( 'social_fallback_image', '' );

		if ( $title ) {
			echo '<meta name="rank-pro-seo-title" content="' . esc_attr( $title ) . '" />' . "\n";
		}
		if ( $description ) {
			echo '<meta name="description" content="' . esc_attr( $description ) . '" />' . "\n";
			echo '<meta property="og:description" content="' . esc_attr( $social_description ?: $description ) . '" />' . "\n";
			echo '<meta name="twitter:description" content="' . esc_attr( $social_description ?: $description ) . '" />' . "\n";
		}
		if ( $canonical ) {
			echo '<link rel="canonical" href="' . esc_url( $canonical ) . '" />' . "\n";
			echo '<meta property="og:url" content="' . esc_url( $canonical ) . '" />' . "\n";
		}
		if ( ! empty( $robots ) ) {
			echo '<meta name="robots" content="' . esc_attr( implode( ', ', $robots ) ) . '" />' . "\n";
		}

		echo '<meta property="og:title" content="' . esc_attr( $social_title ?: ( $title ?: wp_get_document_title() ) ) . '" />' . "\n";
		echo '<meta property="og:site_name" content="' . esc_attr( get_bloginfo( 'name' ) ) . '" />' . "\n";
		echo '<meta property="og:type" content="' . ( is_singular() ? 'article' : 'website' ) . '" />' . "\n";
		echo '<meta name="twitter:card" content="summary_large_image" />' . "\n";
		if ( $social_image ) {
			echo '<meta property="og:image" content="' . esc_url( $social_image ) . '" />' . "\n";
			echo '<meta name="twitter:image" content="' . esc_url( $social_image ) . '" />' . "\n";
		}

		$verification = (array) rank_pro_seo_get_option( 'webmaster_verification', array() );
		if ( ! empty( $verification['google'] ) ) {
			echo '<meta name="google-site-verification" content="' . esc_attr( $verification['google'] ) . '" />' . "\n";
		}
		if ( ! empty( $verification['bing'] ) ) {
			echo '<meta name="msvalidate.01" content="' . esc_attr( $verification['bing'] ) . '" />' . "\n";
		}
		if ( ! empty( $verification['pinterest'] ) ) {
			echo '<meta name="p:domain_verify" content="' . esc_attr( $verification['pinterest'] ) . '" />' . "\n";
		}
		if ( ! empty( $verification['yandex'] ) ) {
			echo '<meta name="yandex-verification" content="' . esc_attr( $verification['yandex'] ) . '" />' . "\n";
		}
	}

	/**
	 * Enqueue frontend scripts (Google Analytics GA4).
	 *
	 * @return void
	 */
	public static function enqueue_scripts(): void {
		if ( is_admin() || ! rank_pro_seo_is_module_enabled( 'analytics' ) ) {
			return;
		}

		$ga4 = (string) rank_pro_seo_get_option( 'analytics_id', '' );
		if ( ! $ga4 ) {
			return;
		}

		wp_register_script(
			'rank-pro-seo-gtag',
			'https://www.googletagmanager.com/gtag/js?id=' . rawurlencode( $ga4 ),
			array(),
			null,
			array(
				'strategy'  => 'async',
				'in_footer' => false,
			)
		);

		$inline_script = "window.dataLayer = window.dataLayer || [];\nfunction gtag(){dataLayer.push(arguments);}\ngtag('js', new Date());\ngtag('config', '" . esc_js( $ga4 ) . "');";
		wp_add_inline_script( 'rank-pro-seo-gtag', $inline_script, 'after' );

		wp_enqueue_script( 'rank-pro-seo-gtag' );
	}
}
