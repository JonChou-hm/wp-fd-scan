<?php
/**
 * Private sitemap of every media-library PDF, for the ADAComply crawler.
 *
 * @package ADAComply_PDF_Connector
 */

defined( 'ABSPATH' ) || exit;

/**
 * GET /pdfs?expires=<unix>&sig=<hex>. Streams XML in pages so big libraries fit in memory.
 */
final class ADAComply_Pdf_List {

	const ROUTE       = '/adacomply/v1/pdfs';
	const PAGE_SIZE   = 500;
	const MAX_FUTURE  = 691200; // 8 days.

	/**
	 * Check expires and sig. The XML is sent by maybe_serve().
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function authorize( WP_REST_Request $request ) {
		$expires = (string) $request->get_param( 'expires' );
		$sig     = (string) $request->get_param( 'sig' );
		$now     = time();
		$valid   = ADAComply_Settings::is_connected() && ctype_digit( $expires ) && '' !== $sig
			&& (int) $expires >= $now && (int) $expires <= $now + self::MAX_FUTURE
			&& ADAComply_Signature::verify_list( $expires, $sig );
		if ( ! $valid ) {
			ADAComply_Logger::warning( 'PDF list refused: bad, expired, or too-far signature' );
			return new WP_Error( 'adacomply_forbidden', 'Forbidden', array( 'status' => 403 ) );
		}
		return new WP_REST_Response( array( 'adacomply_stream' => true ), 200 );
	}

	/**
	 * Hooked to rest_pre_serve_request: send XML instead of JSON.
	 *
	 * @param bool             $served  Already served.
	 * @param WP_HTTP_Response $result  Result.
	 * @param WP_REST_Request  $request Request.
	 * @return bool
	 */
	public static function maybe_serve( $served, $result, $request ) {
		if ( $served || ! ( $request instanceof WP_REST_Request ) || self::ROUTE !== $request->get_route() ) {
			return $served;
		}
		if ( ! ( $result instanceof WP_HTTP_Response ) || 200 !== $result->get_status() ) {
			return $served;
		}
		$data = $result->get_data();
		if ( ! is_array( $data ) || empty( $data['adacomply_stream'] ) ) {
			return $served;
		}
		if ( ! headers_sent() ) {
			header( 'Content-Type: application/xml; charset=UTF-8' );
			header( 'X-Robots-Tag: noindex, nofollow' );
			header( 'Cache-Control: no-store' );
		}
		self::stream();
		return true;
	}

	/**
	 * Echo the sitemap, one page of attachment IDs at a time.
	 */
	private static function stream() {
		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
		$page = 1;
		do {
			$ids = self::page_ids( $page );
			if ( function_exists( '_prime_post_caches' ) ) {
				_prime_post_caches( $ids, false, true );
			}
			foreach ( $ids as $id ) {
				$url = wp_get_attachment_url( $id );
				if ( $url ) {
					echo '<url><loc>' . esc_xml( $url ) . "</loc></url>\n";
				}
			}
			if ( function_exists( 'wp_cache_flush_runtime' ) ) {
				wp_cache_flush_runtime();
			}
			++$page;
		} while ( count( $ids ) === self::PAGE_SIZE );
		echo "</urlset>\n";
	}

	/**
	 * One page of PDF attachment IDs.
	 *
	 * @param int $page Page number, from 1.
	 * @return int[]
	 */
	private static function page_ids( $page ) {
		$query = new WP_Query(
			array(
				'post_type'              => 'attachment',
				'post_status'            => 'inherit',
				'post_mime_type'         => 'application/pdf',
				'fields'                 => 'ids',
				'posts_per_page'         => self::PAGE_SIZE,
				'paged'                  => $page,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'update_post_meta_cache' => false,
			)
		);
		return array_map( 'intval', $query->posts );
	}
}
