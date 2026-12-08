<?php
/**
 * Frontend redirects.
 *
 * @package RankProSEO
 */

namespace RankProSEO\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Executes redirects.
 */
final class Redirects {
	/**
	 * Maybe redirect current request.
	 *
	 * @return void
	 */
	public static function maybe_redirect(): void {
		if ( ! rank_pro_seo_is_module_enabled( 'redirects' ) || is_admin() ) {
			return;
		}

		global $wpdb;
		$path  = '/' . ltrim( (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ?? '/' ), PHP_URL_PATH ), '/' );

		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}rank_pro_seo_redirects WHERE source_url = %s AND status = 1 AND match_type = 'exact' LIMIT 1", $path ) );
		if ( ! $row ) {
			return;
		}

		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}rank_pro_seo_redirects SET hits = hits + 1, last_accessed = %s WHERE id = %d", current_time( 'mysql' ), (int) $row->id ) );

		if ( 410 === (int) $row->redirect_type || 451 === (int) $row->redirect_type ) {
			status_header( (int) $row->redirect_type );
			exit;
		}

		wp_safe_redirect( esc_url_raw( $row->destination_url ), (int) $row->redirect_type );
		exit;
	}
}
