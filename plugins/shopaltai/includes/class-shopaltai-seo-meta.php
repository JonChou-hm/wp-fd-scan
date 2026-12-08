<?php
/**
 * SEO plugin field writer.
 *
 * @package ShopAltAI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Writes SEO title/description to whichever SEO plugin is active, so
 * generated SEO fields aren't silently dropped on sites running neither
 * Yoast nor RankMath — falls back to a plugin-owned meta key in that case.
 */
class ShopAltAI_Seo_Meta {

	/**
	 * Writes the given SEO title/description to the active SEO plugin's
	 * own meta keys (Yoast, then RankMath, then a plugin-owned fallback).
	 *
	 * @param int    $post_id         Post (or product) ID to write to.
	 * @param string $seo_title       Generated SEO title, or ''.
	 * @param string $seo_description Generated SEO meta description, or ''.
	 * @return void
	 */
	public static function write( $post_id, $seo_title, $seo_description ) {
		$seo_title       = sanitize_text_field( $seo_title );
		$seo_description = sanitize_text_field( $seo_description );

		if ( '' === $seo_title && '' === $seo_description ) {
			return;
		}

		if ( defined( 'WPSEO_VERSION' ) ) {
			if ( '' !== $seo_title ) {
				update_post_meta( $post_id, '_yoast_wpseo_title', $seo_title );
			}
			if ( '' !== $seo_description ) {
				update_post_meta( $post_id, '_yoast_wpseo_metadesc', $seo_description );
			}
			return;
		}

		if ( defined( 'RANK_MATH_VERSION' ) ) {
			if ( '' !== $seo_title ) {
				update_post_meta( $post_id, 'rank_math_title', $seo_title );
			}
			if ( '' !== $seo_description ) {
				update_post_meta( $post_id, 'rank_math_description', $seo_description );
			}
			return;
		}

		if ( '' !== $seo_title ) {
			update_post_meta( $post_id, '_shopaltai_seo_title', $seo_title );
		}
		if ( '' !== $seo_description ) {
			update_post_meta( $post_id, '_shopaltai_seo_description', $seo_description );
		}
	}
}
