<?php
/**
 * Slug redirect helper.
 *
 * @package RankProSEO
 */

namespace RankProSEO\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates redirects when a published slug changes.
 */
final class Slug_Redirects {
	/**
	 * Maybe add a redirect for old slug.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post.
	 * @param bool     $update  Whether update.
	 * @return void
	 */
	public static function maybe_offer_redirect( int $post_id, \WP_Post $post, bool $update ): void {
		if ( ! $update || 'publish' !== $post->post_status || wp_is_post_revision( $post_id ) || ! rank_pro_seo_is_module_enabled( 'redirects' ) ) {
			return;
		}

		$old_slug = get_post_meta( $post_id, '_rank_pro_seo_last_slug', true );
		if ( $old_slug && $old_slug !== $post->post_name ) {
			global $wpdb;
			$old_url = '/' . ltrim( str_replace( home_url(), '', get_permalink( $post_id ) ), '/' );
			$old_url = str_replace( $post->post_name, $old_slug, $old_url );
			$table   = $wpdb->prefix . 'rank_pro_seo_redirects';
			$exists  = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE source_url = %s LIMIT 1", $old_url ) );
			if ( ! $exists ) {
				$wpdb->insert(
					$table,
					array(
						'source_url'      => $old_url,
						'destination_url' => get_permalink( $post_id ),
						'redirect_type'   => 301,
						'match_type'      => 'exact',
						'status'          => 1,
						'created_at'      => current_time( 'mysql' ),
					),
					array( '%s', '%s', '%d', '%s', '%d', '%s' )
				);
			}
		}
		update_post_meta( $post_id, '_rank_pro_seo_last_slug', $post->post_name );
	}
}
