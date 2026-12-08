<?php
/**
 * Small client for the Guve API (https://guve.io/api/).
 *
 * @package GuveShortLinks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Talks to the Guve API with the site owner's personal API key.
 */
class GuveSL_API {

	const BASE = 'https://guve.io/api/';

	/**
	 * Personal API key.
	 *
	 * @var string
	 */
	private $key;

	/**
	 * @param string $key Personal API key. Defaults to the saved one.
	 */
	public function __construct( $key = null ) {
		$this->key = null === $key ? (string) get_option( 'guvesl_api_key', '' ) : (string) $key;
	}

	/**
	 * Account that owns the key.
	 *
	 * @return array|WP_Error
	 */
	public function get_user() {
		return $this->request( 'GET', 'user' );
	}

	/**
	 * Domains the account can use for links (only enabled ones).
	 *
	 * @return array|WP_Error List of domains: id, host, url.
	 */
	public function get_domains() {
		$response = $this->request( 'GET', 'domains/available', array( 'results_per_page' => 100 ) );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$domains = array();
		foreach ( (array) $response as $row ) {
			if ( empty( $row['id'] ) || empty( $row['host'] ) ) {
				continue;
			}
			$domains[] = array(
				'id'   => (int) $row['id'],
				'host' => (string) $row['host'],
				'url'  => (string) $row['url'],
			);
		}

		/*
		 * The main domain (guve.io) is only for accounts allowed to use it, such as the Guve team.
		 * The API does not say it directly, so it is offered when the account already has links there.
		 */
		$main = $this->request( 'GET', 'links', array( 'domain_id' => 0 ) );
		if ( ! is_wp_error( $main ) && ! empty( $main ) ) {
			$domains[] = array(
				'id'   => 0,
				'host' => 'guve.io',
				'url'  => 'https://guve.io/',
			);
		}

		return $domains;
	}

	/**
	 * Creates a short link.
	 *
	 * @param string $location_url Destination.
	 * @param int    $domain_id    Domain id on Guve.
	 * @param string $alias        Wanted alias, empty for a random one.
	 * @return array|WP_Error Link data from the API.
	 */
	public function create_link( $location_url, $domain_id, $alias = '' ) {
		$body = array(
			'location_url' => $location_url,
			'domain_id'    => (int) $domain_id,
		);

		if ( '' !== $alias ) {
			$body['url'] = $alias;
		}

		return $this->request( 'POST', 'links', $body );
	}

	/**
	 * Points an existing short link to a new destination.
	 *
	 * @param int    $link_id      Link id on Guve.
	 * @param string $location_url New destination.
	 * @return array|WP_Error
	 */
	public function update_link_destination( $link_id, $location_url ) {
		return $this->request( 'POST', 'links/' . (int) $link_id, array( 'location_url' => $location_url ) );
	}

	/**
	 * Sends a request and returns the "data" part of the answer.
	 *
	 * @param string $method GET or POST.
	 * @param string $path   Path after /api/.
	 * @param array  $args   Query (GET) or form body (POST).
	 * @return array|WP_Error
	 */
	private function request( $method, $path, $args = array() ) {
		if ( '' === $this->key ) {
			return new WP_Error( 'guvesl_no_key', __( 'This site is not connected to Guve yet.', 'guve-short-links' ) );
		}

		$url    = self::BASE . $path;
		$params = array(
			'timeout' => 15,
			'headers' => array(
				'Authorization' => 'Bearer ' . $this->key,
				'Accept'        => 'application/json',
			),
		);

		if ( 'GET' === $method ) {
			$response = wp_remote_get( add_query_arg( $args, $url ), $params );
		} else {
			$params['body'] = $args;
			$response       = wp_remote_post( $url, $params );
		}

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$json = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code >= 200 && $code < 300 && is_array( $json ) && array_key_exists( 'data', $json ) ) {
			return $json['data'];
		}

		$message = '';
		if ( is_array( $json ) && ! empty( $json['errors'][0]['title'] ) ) {
			$message = wp_strip_all_tags( (string) $json['errors'][0]['title'] );
		}

		if ( '' === $message ) {
			/* translators: %d: HTTP status code. */
			$message = sprintf( __( 'Guve did not answer as expected (HTTP %d).', 'guve-short-links' ), $code );
		}

		return new WP_Error( 'guvesl_api_' . $code, $message, array( 'status' => $code ) );
	}
}
