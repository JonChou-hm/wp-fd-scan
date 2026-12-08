<?php
/**
 * Lists a BooknTalk user's public events, so the block can offer them as a choice instead of a typed name.
 *
 * The editor asks WordPress (wp-json/bookntalk/v1/events), and WordPress asks BooknTalk's public listing,
 * the same list the user's public booking page shows. Fetching it on the server keeps the browser out of
 * cross-origin rules and lets the answer be cached for a few minutes.
 *
 * @package BooknTalk
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Event list for the editor.
 */
class BooknTalk_Events {

	const CACHE_SECONDS = 300;

	/**
	 * Hooks the REST route in.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * GET /wp-json/bookntalk/v1/events?username=...
	 */
	public static function routes() {
		register_rest_route(
			'bookntalk/v1',
			'/events',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest' ),
				'permission_callback' => function () {
					return current_user_can( 'edit_posts' );
				},
				'args'                => array(
					'username' => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_title',
					),
				),
			)
		);
	}

	/**
	 * Answers the editor.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest( $request ) {
		$username = (string) $request->get_param( 'username' );
		if ( '' === $username ) {
			$username = (string) get_option( BooknTalk_Settings::OPTION_USERNAME, '' );
		}
		if ( '' === $username ) {
			return new WP_Error( 'bookntalk_no_username', __( 'Set your BooknTalk username under Settings › BooknTalk.', 'bookntalk-booking-widget' ), array( 'status' => 400 ) );
		}
		$events = self::fetch( $username );
		if ( is_wp_error( $events ) ) {
			return $events;
		}
		return rest_ensure_response(
			array(
				'username' => $username,
				'events'   => $events,
			)
		);
	}

	/**
	 * The user's listed events: short name, title and length.
	 *
	 * @param string $username BooknTalk username.
	 * @return array<int,array{slug:string,title:string,minutes:int}>|WP_Error
	 */
	public static function fetch( $username ) {
		$key    = 'bookntalk_events_' . md5( BooknTalk_Widget::origin() . '|' . $username );
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$response = wp_remote_get(
			BooknTalk_Widget::origin() . '/' . rawurlencode( $username ) . '/api/events',
			array(
				'timeout' => 8,
				'headers' => array( 'Accept' => 'application/json' ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'bookntalk_unreachable', __( 'BooknTalk could not be reached. Try again in a moment.', 'bookntalk-booking-widget' ), array( 'status' => 502 ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 404 === $code ) {
			return new WP_Error( 'bookntalk_unknown_user', __( 'No BooknTalk account has this username. Check it under Settings › BooknTalk.', 'bookntalk-booking-widget' ), array( 'status' => 404 ) );
		}
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $code || ! is_array( $body ) ) {
			return new WP_Error( 'bookntalk_unreachable', __( 'BooknTalk could not be reached. Try again in a moment.', 'bookntalk-booking-widget' ), array( 'status' => 502 ) );
		}

		$events = array();
		foreach ( $body as $event ) {
			$slug = sanitize_title( (string) ( $event['eventDetail']['url'] ?? '' ) );
			if ( '' === $slug ) {
				continue;
			}
			$events[] = array(
				'slug'    => $slug,
				'title'   => sanitize_text_field( (string) ( $event['title'] ?? $slug ) ),
				'minutes' => self::minutes( (string) ( $event['duration'] ?? '' ) ),
			);
		}

		set_transient( $key, $events, self::CACHE_SECONDS );
		return $events;
	}

	/**
	 * BooknTalk sends lengths as names (HALF_HOUR, ONE_HOUR_QUARTER, ...); the editor shows minutes.
	 *
	 * @param string $duration Duration name.
	 * @return int Minutes, 0 when unknown.
	 */
	private static function minutes( $duration ) {
		$map = array(
			'QUARTER_HOUR'           => 15,
			'HALF_HOUR'              => 30,
			'THREE_QUARTERS_HOUR'    => 45,
			'ONE_HOUR'               => 60,
			'ONE_HOUR_QUARTER'       => 75,
			'ONE_HOUR_HALF'          => 90,
			'ONE_HOUR_THREE_QUARTERS' => 105,
			'TWO_HOURS'              => 120,
		);
		return $map[ $duration ] ?? 0;
	}
}
