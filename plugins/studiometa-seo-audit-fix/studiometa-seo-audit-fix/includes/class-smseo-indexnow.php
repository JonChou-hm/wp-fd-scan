<?php
/**
 * IndexNow: tell Bing (and Yandex, Seznam, Naver, Yep) a page changed.
 *
 * A fix the plugin applies is worth little until a search engine re-reads the
 * page. Google has no public equivalent for ordinary pages; Bing and the other
 * IndexNow engines re-crawl within minutes of a ping instead of days.
 *
 * The key is served by WordPress itself, from a query on the home page:
 * nothing is written to disk. A site can have more than one IndexNow key; one
 * set up by another plugin keeps working alongside this one.
 *
 * @package StudioMeta_SEO_Audit_Fix
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SMSEO_IndexNow {

	const ENDPOINT = 'https://api.indexnow.org/indexnow';
	const QUERY    = 'smseo-indexnow-key';

	public static function init() {
		add_action( 'parse_request', array( __CLASS__, 'maybe_serve_key' ), 0 );
	}

	/** Off until the owner turns it on (it sends page URLs to a third party); never on a site hidden from search engines. */
	public static function enabled() {
		return (bool) get_option( 'smseo_indexnow', 0 ) && '0' !== (string) get_option( 'blog_public', '1' );
	}

	public static function key() {
		$key = (string) get_option( 'smseo_indexnow_key', '' );
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $key ) ) {
			$key = bin2hex( random_bytes( 16 ) );
			update_option( 'smseo_indexnow_key', $key, false );
		}
		return $key;
	}

	/**
	 * The address search engines read the key from.
	 *
	 * A query on the home page rather than /{key}.txt: nothing is written to
	 * disk, it works with plain permalinks, and no caching rule answers it
	 * with a 404 before WordPress runs (hosts do that for a missing .txt). It
	 * sits at the site's root, so the key covers every page.
	 */
	public static function key_url() {
		return add_query_arg( self::QUERY, self::key(), home_url( '/' ) );
	}

	/** Answer the key's address with the key, as the protocol requires. */
	public static function maybe_serve_key() {
		$key = (string) get_option( 'smseo_indexnow_key', '' );
		if ( '' === $key || ! self::enabled() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a public address search engines read; nothing is changed.
		$asked = isset( $_GET[ self::QUERY ] ) ? sanitize_key( wp_unslash( $_GET[ self::QUERY ] ) ) : '';
		if ( $asked !== $key ) {
			return;
		}
		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		echo esc_html( $key );
		exit;
	}

	/**
	 * Ping for changed URLs.
	 *
	 * @param string[] $urls     Public URLs on this site.
	 * @param bool     $blocking Wait for the answer (used by the settings test).
	 * @return array{ok:bool,status:int,message:string}
	 */
	public static function ping( array $urls, $blocking = false ) {
		if ( ! self::enabled() ) {
			return array( 'ok' => false, 'status' => 0, 'message' => 'disabled' );
		}
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		$urls = array_values(
			array_unique(
				array_filter(
					$urls,
					function ( $u ) use ( $host ) {
						return is_string( $u ) && wp_parse_url( $u, PHP_URL_HOST ) === $host;
					}
				)
			)
		);
		if ( ! $urls ) {
			return array( 'ok' => false, 'status' => 0, 'message' => 'no_urls' );
		}

		$response = wp_remote_post(
			self::ENDPOINT,
			array(
				'timeout'  => $blocking ? 10 : 3,
				'blocking' => $blocking,
				'headers'  => array( 'Content-Type' => 'application/json; charset=utf-8' ),
				'body'     => wp_json_encode(
					array(
						'host'        => $host,
						'key'         => self::key(),
						'keyLocation' => self::key_url(),
						'urlList'     => array_slice( $urls, 0, 100 ),
					)
				),
			)
		);

		if ( ! $blocking ) {
			update_option( 'smseo_indexnow_last', array( 'at' => time(), 'urls' => count( $urls ), 'status' => 'sent' ), false );
			return array( 'ok' => true, 'status' => 0, 'message' => 'sent' );
		}

		$status = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		// 200 = accepted, 202 = accepted, key still being verified.
		$ok = in_array( $status, array( 200, 202 ), true );
		update_option( 'smseo_indexnow_last', array( 'at' => time(), 'urls' => count( $urls ), 'status' => $status ), false );
		return array(
			'ok'      => $ok,
			'status'  => $status,
			'message' => is_wp_error( $response ) ? $response->get_error_message() : (string) wp_remote_retrieve_body( $response ),
		);
	}

	/** Ping for the page a post or term change is visible on. */
	public static function ping_post( $post_id ) {
		$url = get_permalink( (int) $post_id );
		return $url ? self::ping( array( $url ) ) : null;
	}

	public static function ping_term( $term_id, $taxonomy ) {
		$url = get_term_link( (int) $term_id, $taxonomy );
		return is_wp_error( $url ) ? null : self::ping( array( $url ) );
	}
}
