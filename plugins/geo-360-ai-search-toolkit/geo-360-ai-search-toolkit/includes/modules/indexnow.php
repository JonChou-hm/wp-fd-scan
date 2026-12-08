<?php
/**
 * Module: IndexNow (Bing, Yandex, Seznam and other participating engines).
 *
 * Opt-in. When a public post type item is published or updated, its URL is sent to
 * api.indexnow.org together with this site's key. The key file is served at /<key>.txt.
 * Google does not use IndexNow.
 *
 * @package GEO_360_AI_Search_Toolkit
 */

defined( 'ABSPATH' ) || exit;

/**
 * IndexNow client.
 */
final class GK360_IndexNow {

	const OPT_KEY = 'gk360_indexnow_key';
	const OPT_LOG = 'gk360_indexnow_log';
	const API     = 'https://api.indexnow.org/indexnow';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'serve_key_file' ), 1 );
		add_action( 'transition_post_status', array( __CLASS__, 'on_status' ), 10, 3 );
	}

	/**
	 * Public post types that are submitted.
	 *
	 * @return array
	 */
	public static function post_types() {
		$types = get_post_types( array( 'public' => true ), 'names' );
		unset( $types['attachment'] );
		return (array) apply_filters( 'gk360_indexnow_post_types', array_values( $types ) );
	}

	/**
	 * Site key (32 hex characters), created on first use.
	 *
	 * @return string
	 */
	public static function key() {
		$k = (string) get_option( self::OPT_KEY, '' );
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $k ) ) {
			$k = strtolower( bin2hex( random_bytes( 16 ) ) );
			update_option( self::OPT_KEY, $k, false );
		}
		return $k;
	}

	/**
	 * Serves /<key>.txt, which IndexNow fetches to confirm ownership.
	 */
	public static function serve_key_file() {
		if ( empty( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}
		$path = trim( (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ), '/' );
		if ( ! preg_match( '/^[a-f0-9]{32}\.txt$/', $path ) ) {
			return;
		}
		$k = self::key();
		if ( $path === $k . '.txt' ) {
			header( 'Content-Type: text/plain; charset=utf-8' );
			header( 'X-Robots-Tag: noindex' );
			echo esc_html( $k );
			exit;
		}
	}

	/**
	 * Submits an item when it becomes (or stays) published.
	 *
	 * @param string  $new_status New status.
	 * @param string  $old_status Old status.
	 * @param WP_Post $post       Post.
	 */
	public static function on_status( $new_status, $old_status, $post ) {
		if ( 'publish' !== $new_status || wp_is_post_revision( $post->ID ) || ! in_array( $post->post_type, self::post_types(), true ) ) {
			return;
		}
		if ( ! empty( $post->post_password ) || get_transient( 'gk360_in_' . $post->ID ) ) {
			return;
		}
		set_transient( 'gk360_in_' . $post->ID, 1, MINUTE_IN_SECONDS );
		self::send( array( get_permalink( $post->ID ) ) );
	}

	/**
	 * Sends URLs to IndexNow.
	 *
	 * @param array $urls URLs.
	 * @return array {ok: bool, code: int|string}
	 */
	public static function send( array $urls ) {
		$urls = array_values( array_unique( array_filter( $urls ) ) );
		if ( ! $urls ) {
			return array(
				'ok'   => false,
				'code' => 0,
			);
		}
		$key = self::key();
		$r   = wp_remote_post(
			self::API,
			array(
				'timeout' => 12,
				'headers' => array( 'Content-Type' => 'application/json; charset=utf-8' ),
				'body'    => wp_json_encode(
					array(
						'host'        => wp_parse_url( home_url(), PHP_URL_HOST ),
						'key'         => $key,
						'keyLocation' => home_url( '/' . $key . '.txt' ),
						'urlList'     => array_slice( $urls, 0, 10000 ),
					)
				),
			)
		);
		$code = is_wp_error( $r ) ? $r->get_error_code() : (int) wp_remote_retrieve_response_code( $r );
		$ok   = in_array( $code, array( 200, 202 ), true );
		$log  = get_option( self::OPT_LOG, array() );
		$log  = is_array( $log ) ? $log : array();
		array_unshift(
			$log,
			array(
				'time'  => time(),
				'count' => count( $urls ),
				'code'  => $code,
			)
		);
		update_option( self::OPT_LOG, array_slice( $log, 0, 50 ), false );
		return array(
			'ok'   => $ok,
			'code' => $code,
		);
	}
}

GK360_IndexNow::init();
