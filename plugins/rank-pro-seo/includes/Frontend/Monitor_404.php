<?php
/**
 * 404 monitor.
 *
 * @package RankProSEO
 */

namespace RankProSEO\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Logs 404s without storing personal data.
 */
final class Monitor_404 {
	/**
	 * Log current 404.
	 *
	 * @return void
	 */
	public static function log(): void {
		if ( ! is_404() || ! rank_pro_seo_is_module_enabled( 'monitor-404' ) ) {
			return;
		}

		global $wpdb;
		$url   = esc_url_raw( home_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) ) ) );
		$ref   = esc_url_raw( sanitize_text_field( wp_unslash( $_SERVER['HTTP_REFERER'] ?? '' ) ) );
		$now   = current_time( 'mysql' );

		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->prefix}rank_pro_seo_404_logs (requested_url, referrer, hit_count, first_detected, last_accessed, status)
				VALUES (%s, %s, 1, %s, %s, 'active')
				ON DUPLICATE KEY UPDATE hit_count = hit_count + 1, last_accessed = VALUES(last_accessed), referrer = VALUES(referrer)",
				$url,
				$ref,
				$now,
				$now
			)
		);
	}
}
