<?php
/**
 * Render-time meta injector.
 *
 * Background: ARM's surgical fixer writes meta description / OG / schema
 * values to Yoast/RankMath/SEOPress post_meta keys, expecting one of
 * those plugins to render the tags. On WP installs without any of them
 * (the dominant case for fresh sites adopting our plugin first), the
 * values land in post_meta but no <meta name="description"> ever shows
 * on the page. The audit then correctly re-flags the missing tag and
 * the user sees fixes "succeed" but never stick.
 *
 * This injector closes the gap: when no other SEO plugin is detected,
 * we emit the tags ourselves on wp_head. Detection is deliberately
 * narrow — if Yoast/RankMath/SEOPress is active, we stay out of the
 * way to avoid duplicate tags.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Autorankme_Meta_Injector {

	const PRIORITY = 1; // emit early so caches honour our tags first

	public static function init() {
		add_action( 'wp_head', array( __CLASS__, 'inject' ), self::PRIORITY );
		// language_attributes runs ALWAYS, on every page, so we hook it
		// even when other SEO plugins are present — those plugins
		// generally don't fight over the html-lang attribute. Users can
		// always set this via Settings → General → Site Language too.
		add_filter( 'language_attributes', array( __CLASS__, 'filter_language_attributes' ), 10, 2 );
	}

	/**
	 * Override <html lang="..."> when the user has set a value via the
	 * remove_noindex / set_lang fix or any other ARM-driven path.
	 */
	public static function filter_language_attributes( $output, $doctype = 'html' ) {
		$lang = get_option( 'autorankme_html_lang', '' );
		if ( ! is_string( $lang ) || $lang === '' ) {
			return $output;
		}
		// Replace existing lang="..." or append if missing.
		if ( preg_match( '/lang="[^"]*"/', $output ) ) {
			$output = preg_replace( '/lang="[^"]*"/', 'lang="' . esc_attr( $lang ) . '"', $output );
		} else {
			$output = trim( $output ) . ' lang="' . esc_attr( $lang ) . '"';
		}
		return $output;
	}

	/**
	 * Returns true if some other SEO plugin is active and likely to
	 * render meta tags itself. We bail in that case to avoid duplicates.
	 */
	private static function other_seo_plugin_active(): bool {
		// Yoast SEO
		if ( defined( 'WPSEO_VERSION' ) ) {
			return true;
		}
		// RankMath
		if ( class_exists( 'RankMath' ) || defined( 'RANK_MATH_VERSION' ) ) {
			return true;
		}
		// SEOPress
		if ( defined( 'SEOPRESS_VERSION' ) ) {
			return true;
		}
		// All-in-One SEO
		if ( defined( 'AIOSEO_VERSION' ) || defined( 'AIOSEOP_VERSION' ) ) {
			return true;
		}
		// The SEO Framework
		if ( defined( 'THE_SEO_FRAMEWORK_VERSION' ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Get the first non-empty meta value across the SEO-plugin keys we
	 * mirror writes into. Order = ARM-native (most reliable when ARM is
	 * the only writer) → Yoast → RankMath → SEOPress.
	 */
	private static function get_first( int $post_id, array $keys ): string {
		foreach ( $keys as $k ) {
			$v = get_post_meta( $post_id, $k, true );
			if ( is_string( $v ) && trim( $v ) !== '' ) {
				return $v;
			}
		}
		return '';
	}

	public static function inject() {
		// Front-end singular pages only. WP-admin, feeds, REST, embeds
		// all have their own meta handling and shouldn't get our tags.
		if ( is_admin() || ! is_singular() ) {
			return;
		}
		if ( self::other_seo_plugin_active() ) {
			return;
		}

		$post_id = get_queried_object_id();
		if ( ! $post_id ) {
			return;
		}

		$desc = self::get_first( $post_id, array(
			'_autorankme_metadesc',
			'_yoast_wpseo_metadesc',
			'rank_math_description',
			'_seopress_titles_desc',
		) );
		$title = self::get_first( $post_id, array(
			'_autorankme_metatitle',
			'_yoast_wpseo_title',
			'rank_math_title',
			'_seopress_titles_title',
		) );
		$canonical = self::get_first( $post_id, array(
			'_autorankme_canonical',
			'_yoast_wpseo_canonical',
			'rank_math_canonical_url',
		) );
		$og_title = self::get_first( $post_id, array(
			'_autorankme_og_title',
			'_yoast_wpseo_opengraph-title',
			'rank_math_facebook_title',
		) );
		$og_description = self::get_first( $post_id, array(
			'_autorankme_og_description',
			'_yoast_wpseo_opengraph-description',
			'rank_math_facebook_description',
		) );
		$og_image = self::get_first( $post_id, array(
			'_autorankme_og_image',
			'_yoast_wpseo_opengraph-image',
			'rank_math_facebook_image',
		) );

		// Sensible fallbacks: og_title → page title, og_description → desc.
		if ( $og_title === '' ) {
			$og_title = $title !== '' ? $title : get_the_title( $post_id );
		}
		if ( $og_description === '' ) {
			$og_description = $desc;
		}
		if ( $og_image === '' ) {
			$thumb_id = get_post_thumbnail_id( $post_id );
			if ( $thumb_id ) {
				$src = wp_get_attachment_image_src( $thumb_id, 'full' );
				if ( is_array( $src ) && ! empty( $src[0] ) ) {
					$og_image = $src[0];
				}
			}
		}
		if ( $canonical === '' ) {
			$canonical = get_permalink( $post_id );
		}

		echo "\n<!-- AutoRankMe SEO meta -->\n";
		if ( $desc !== '' ) {
			printf(
				"<meta name=\"description\" content=\"%s\" />\n",
				esc_attr( $desc )
			);
		}
		if ( $canonical !== '' ) {
			printf(
				"<link rel=\"canonical\" href=\"%s\" />\n",
				esc_url( $canonical )
			);
		}
		if ( $og_title !== '' ) {
			printf(
				"<meta property=\"og:title\" content=\"%s\" />\n",
				esc_attr( $og_title )
			);
		}
		if ( $og_description !== '' ) {
			printf(
				"<meta property=\"og:description\" content=\"%s\" />\n",
				esc_attr( $og_description )
			);
		}
		if ( $og_image !== '' ) {
			printf(
				"<meta property=\"og:image\" content=\"%s\" />\n",
				esc_url( $og_image )
			);
		}
		if ( $canonical !== '' ) {
			printf(
				"<meta property=\"og:url\" content=\"%s\" />\n",
				esc_url( $canonical )
			);
		}
		printf(
			"<meta property=\"og:type\" content=\"%s\" />\n",
			esc_attr( is_single() ? 'article' : 'website' )
		);
		echo "<!-- /AutoRankMe SEO meta -->\n\n";
	}
}
