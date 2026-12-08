<?php
/**
 * SEO 301 Redirect Manager & Salla/Zid Old Sitemap Auto-Matcher.
 *
 * Keeps Salla (/p123456 & Arabic slugs) and Zid (/products/...) Google traffic alive
 * automatically after moving to WooCommerce.
 *
 * @package NaqlaSallaZid\SEO
 */

declare(strict_types=1);

namespace NaqlaSallaZid\SEO;

use NaqlaSallaZid\Core\Database;
use NaqlaSallaZid\Core\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RedirectManager {

	public static function init(): void {
		if ( ! is_admin() && Settings::get( 'redirects.enabled', true ) ) {
			add_action( 'template_redirect', array( __CLASS__, 'maybe_redirect' ), 1 );
		}
	}

	/**
	 * Fire fast 301 redirect for matched old Salla/Zid URLs.
	 */
	public static function maybe_redirect(): void {
		// Never redirect an already-resolved WooCommerce product or category page.
		if ( ( function_exists( 'is_singular' ) && is_singular( 'product' ) ) || ( function_exists( 'is_tax' ) && is_tax( 'product_cat' ) ) ) {
			return;
		}

		$raw_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REQUEST_URI'] ) ) : '';
		$path    = self::normalize_path( $raw_uri );

		if ( '' === $path || '/' === $path ) {
			return;
		}

		// Fast short-circuit unless 404 or matching Salla /p{digits} or Zid /products/ prefix.
		$is_salla_p = (bool) preg_match( '#^/p\d+$#i', $path );
		$zid_pref   = (string) Settings::get( 'redirects.zid_product_prefix', '/products/' );
		if ( ! is_404() && ! $is_salla_p && ! str_starts_with( $path, $zid_pref ) ) {
			return;
		}

		global $wpdb;
		$table = Database::table( 'redirects' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT id, target_url, status_code FROM %i WHERE is_active = 1 AND (source_path = %s OR source_path = %s) LIMIT 1',
				$table,
				$path,
				rawurldecode( $path )
			),
			ARRAY_A
		);

		if ( ! is_array( $row ) || empty( $row['target_url'] ) ) {
			return;
		}

		// Prevent infinite redirect loops if old path equals new target path.
		$target_path = self::normalize_path( (string) $row['target_url'] );
		if ( $target_path === $path || rawurldecode( $target_path ) === rawurldecode( $path ) ) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET hits = hits + 1 WHERE id = %d', $table, (int) $row['id'] ) );

		$code = in_array( (int) $row['status_code'], array( 301, 302, 307 ), true ) ? (int) $row['status_code'] : 301;
		wp_safe_redirect( esc_url_raw( (string) $row['target_url'] ), $code, 'Naqla Migrator for Salla & Zid' );
		exit;
	}

	/**
	 * Register or update a 301 redirect rule.
	 */
	public static function register( string $source, string $target, string $platform = 'salla', string $entity = 'product', int $wc_id = 0, int $batch_id = 0, int $code = 301 ): int {
		global $wpdb;

		$path = self::normalize_path( $source );
		$dest = esc_url_raw( trim( $target ) );
		if ( '' === $path || '/' === $path || '' === $dest ) {
			return 0;
		}

		$table = Database::table( 'redirects' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$existing = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE source_path = %s LIMIT 1', $table, $path ) );

		if ( $existing ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$table,
				array( 'target_url' => $dest, 'status_code' => $code, 'is_active' => 1 ),
				array( 'id' => (int) $existing ),
				array( '%s', '%d', '%d' ),
				array( '%d' )
			);
			return (int) $existing;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$table,
			array(
				'platform'    => sanitize_key( $platform ),
				'source_path' => $path,
				'target_url'  => $dest,
				'status_code' => $code,
				'entity_type' => sanitize_key( $entity ),
				'wc_id'       => $wc_id,
				'batch_id'    => $batch_id,
				'hits'        => 0,
				'is_active'   => 1,
				'created_at'  => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%s', '%d', '%s', '%d', '%d', '%d', '%d', '%s' )
		);

		return (int) $wpdb->insert_id;
	}

	/**
	 * Fetch an old Salla/Zid sitemap.xml (user-initiated) and auto-match URLs to WooCommerce products.
	 *
	 * @return array{ok: bool, scanned: int, matched: int, message: string}
	 */
	public static function scan_sitemap_and_match( string $sitemap_url, string $platform = 'salla' ): array {
		$url = esc_url_raw( trim( $sitemap_url ) );
		if ( '' === $url || ! wp_http_validate_url( $url ) ) {
			return array(
				'ok'      => false,
				'scanned' => 0,
				'matched' => 0,
				'message' => __( 'Please enter a valid sitemap.xml URL.', 'naqla-for-salla-zid' ),
			);
		}

		$resp = wp_safe_remote_get( $url, array( 'timeout' => 20 ) );
		if ( is_wp_error( $resp ) ) {
			return array(
				'ok'      => false,
				'scanned' => 0,
				'matched' => 0,
				'message' => $resp->get_error_message(),
			);
		}

		$xml_body = (string) wp_remote_retrieve_body( $resp );
		if ( '' === trim( $xml_body ) ) {
			return array(
				'ok'      => false,
				'scanned' => 0,
				'matched' => 0,
				'message' => __( 'Sitemap response was empty.', 'naqla-for-salla-zid' ),
			);
		}

		preg_match_all( '#<loc>\s*(https?://[^<\s]+)\s*</loc>#i', $xml_body, $matches );
		$urls    = array_slice( array_values( array_unique( $matches[1] ?? array() ) ), 0, 500 );
		$matched = 0;

		foreach ( $urls as $old_url ) {
			$path = self::normalize_path( $old_url );
			$seg  = rawurldecode( basename( $path ) );

			// Match Salla product ID pattern `/p123456`.
			$wc_id = 0;
			if ( preg_match( '/^p(\d+)$/i', $seg, $pm ) ) {
				$wc_id = Database::find_mapped_wc_id( 'salla', 'product', $pm[1] );
			}

			// Fallback: match WooCommerce product slug directly.
			if ( 0 === $wc_id && '' !== $seg ) {
				$post = get_page_by_path( sanitize_title( $seg ), OBJECT, 'product' );
				if ( $post instanceof \WP_Post ) {
					$wc_id = (int) $post->ID;
				}
			}

			if ( $wc_id > 0 ) {
				$target = get_permalink( $wc_id );
				if ( is_string( $target ) && '' !== $target ) {
					self::register( $path, $target, $platform, 'product', $wc_id, 0, 301 );
					++$matched;
				}
			}
		}

		return array(
			'ok'      => true,
			'scanned' => count( $urls ),
			'matched' => $matched,
			'message' => sprintf(
				/* translators: 1: scanned count, 2: matched count */
				__( 'Scanned %1$d sitemap URLs and created %2$d automatic 301 redirects.', 'naqla-for-salla-zid' ),
				count( $urls ),
				$matched
			),
		);
	}

	public static function delete( int $id ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (bool) $wpdb->delete( Database::table( 'redirects' ), array( 'id' => $id ), array( '%d' ) );
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public static function list_redirects( int $limit = 150 ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d', Database::table( 'redirects' ), max( 1, min( 500, $limit ) ) ),
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : array();
	}

	public static function stream_csv( string $format = 'rankmath' ): void {
		$rows = self::list_redirects( 5000 );

		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="naqla-salla-zid-redirects-' . sanitize_key( $format ) . '-' . gmdate( 'Y-m-d' ) . '.csv"' );
		echo "\xEF\xBB\xBF";

		$out = fopen( 'php://output', 'w' );
		if ( ! $out ) {
			return;
		}

		if ( 'rankmath' === $format ) {
			fputcsv( $out, array( 'id', 'source', 'matching', 'destination', 'type', 'category', 'status' ) );
			foreach ( $rows as $r ) {
				fputcsv( $out, array( $r['id'], ltrim( (string) $r['source_path'], '/' ), 'exact', $r['target_url'], $r['status_code'], $r['platform'] . '-migration', 'active' ) );
			}
		} else {
			fputcsv( $out, array( 'platform', 'source', 'target', 'code', 'hits' ) );
			foreach ( $rows as $r ) {
				fputcsv( $out, array( $r['platform'], $r['source_path'], $r['target_url'], $r['status_code'], $r['hits'] ) );
			}
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $out );
	}

	public static function normalize_path( string $url_or_path ): string {
		$parsed = wp_parse_url( trim( $url_or_path ), PHP_URL_PATH );
		$path   = is_string( $parsed ) ? $parsed : trim( $url_or_path );
		$path   = '/' . ltrim( $path, '/' );
		if ( strlen( $path ) > 1 ) {
			$path = untrailingslashit( $path );
		}
		return $path;
	}
}
