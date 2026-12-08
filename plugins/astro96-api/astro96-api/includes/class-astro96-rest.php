<?php
/**
 * REST routes behind the kundli and matching forms: /wp-json/astro96/v1/{place,kundli,match}.
 *
 * Public on purpose (the forms are for visitors), so each visitor address gets a small hourly budget
 * (Settings → 96Astro API) and identical requests are answered from cache: the owner's credits cannot be
 * drained by repeating a form. Inputs are validated here before anything is sent to the API.
 *
 * @package Astro96_API
 */

defined( 'ABSPATH' ) || exit;

/**
 * Routes.
 */
class Astro96_Rest {

	const NS = 'astro96/v1';

	/** Hooks. */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/** Register the routes. */
	public static function routes() {
		register_rest_route(
			self::NS,
			'/place',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'place' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'q' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/kundli',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'kundli' ),
				'permission_callback' => '__return_true',
			)
		);
		foreach ( array( 'western', 'numerology' ) as $route ) {
			register_rest_route(
				self::NS,
				'/' . $route,
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, $route ),
					'permission_callback' => '__return_true',
				)
			);
		}
		register_rest_route(
			self::NS,
			'/match',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'match' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * The visitor's address. Behind a proxy or CDN, a site can supply the real one with the filter.
	 *
	 * @return string
	 */
	private static function visitor() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		return (string) apply_filters( 'astro96_client_ip', $ip );
	}

	/**
	 * Count one use of `$bucket` for this visitor this hour; false when the budget is spent.
	 *
	 * @param string $bucket Bucket name.
	 * @param int    $limit  Uses an hour.
	 * @return bool
	 */
	private static function allow( $bucket, $limit ) {
		$key  = 'astro96_rl_' . $bucket . '_' . md5( self::visitor() . gmdate( 'YmdH' ) );
		$used = (int) get_transient( $key );
		if ( $used >= $limit ) {
			return false;
		}
		set_transient( $key, $used + 1, HOUR_IN_SECONDS );
		return true;
	}

	/**
	 * A JSON error the forms show as is.
	 *
	 * @param string $message Message.
	 * @param int    $status  HTTP status.
	 * @return WP_REST_Response
	 */
	private static function fail( $message, $status = 400 ) {
		return new WP_REST_Response( array( 'html' => Astro96_Render::error( $message ) ), $status );
	}

	/**
	 * One birth from the request, or a message saying what is wrong.
	 *
	 * @param array  $p     Raw values: date, time, lat, lon, tz.
	 * @param string $whose For the message ("" or "Groom: ").
	 * @return array|string
	 */
	public static function birth( $p, $whose = '' ) {
		$date = isset( $p['date'] ) ? (string) $p['date'] : '';
		$time = isset( $p['time'] ) ? (string) $p['time'] : '';
		$lat  = isset( $p['lat'] ) && is_numeric( $p['lat'] ) ? (float) $p['lat'] : null;
		$lon  = isset( $p['lon'] ) && is_numeric( $p['lon'] ) ? (float) $p['lon'] : null;
		$tz   = isset( $p['tz'] ) ? (string) $p['tz'] : '';
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) || ! checkdate( (int) substr( $date, 5, 2 ), (int) substr( $date, 8, 2 ), (int) substr( $date, 0, 4 ) ) ) {
			return $whose . __( 'Enter the date of birth.', 'astro96-api' );
		}
		if ( ! preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $time ) ) {
			return $whose . __( 'Enter the time of birth (hours and minutes).', 'astro96-api' );
		}
		if ( null === $lat || null === $lon || $lat < -90 || $lat > 90 || $lon < -180 || $lon > 180 || ! in_array( $tz, timezone_identifiers_list(), true ) ) {
			return $whose . __( 'Choose the place of birth from the list.', 'astro96-api' );
		}
		return array(
			'datetime'  => $date . 'T' . $time . ':00',
			'timezone'  => $tz,
			'latitude'  => round( $lat, 4 ),
			'longitude' => round( $lon, 4 ),
		);
	}

	/**
	 * Place search for the forms' place field.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function place( WP_REST_Request $req ) {
		$q = trim( sanitize_text_field( (string) $req->get_param( 'q' ) ) );
		if ( strlen( $q ) < 2 || strlen( $q ) > 100 ) {
			return new WP_REST_Response( array( 'places' => array() ) );
		}
		if ( ! self::allow( 'place', 120 ) ) {
			return new WP_REST_Response( array( 'places' => array() ), 429 );
		}
		$data = Astro96_Client::call( 'utilities', 'geo-search', array( 'name' => $q ), DAY_IN_SECONDS );
		if ( is_wp_error( $data ) ) {
			return new WP_REST_Response( array( 'places' => array() ) );
		}
		$places = array();
		foreach ( isset( $data['places'] ) && is_array( $data['places'] ) ? array_slice( $data['places'], 0, 8 ) : array() as $p ) {
			$places[] = array(
				'label' => implode( ', ', array_filter( array( isset( $p['city'] ) ? $p['city'] : '', isset( $p['state'] ) ? $p['state'] : '', isset( $p['country'] ) ? $p['country'] : '' ) ) ),
				'lat'   => isset( $p['latitude'] ) ? (float) $p['latitude'] : null,
				'lon'   => isset( $p['longitude'] ) ? (float) $p['longitude'] : null,
				'tz'    => isset( $p['timezone'] ) ? (string) $p['timezone'] : '',
			);
		}
		return new WP_REST_Response( array( 'places' => $places ) );
	}

	/**
	 * Kundli: planet positions and the D1/D9 chart images.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function kundli( WP_REST_Request $req ) {
		$p     = (array) $req->get_json_params();
		$birth = self::birth( $p );
		if ( is_string( $birth ) ) {
			return self::fail( $birth );
		}
		if ( ! self::allow( 'form', (int) Astro96_Settings::get( 'form_per_hour' ) ) ) {
			return self::fail( __( 'You have made several requests in a short time. Please try again in an hour.', 'astro96-api' ), 429 );
		}
		$style = isset( $p['style'] ) && in_array( $p['style'], array( 'north', 'south', 'east' ), true ) ? $p['style'] : Astro96_Settings::get( 'chart_style' );
		$ttl   = (int) Astro96_Settings::get( 'cache_hours' ) * HOUR_IN_SECONDS;

		$planets = Astro96_Client::call( 'vedic-charts', 'planet-positions', $birth, $ttl );
		if ( is_wp_error( $planets ) ) {
			return self::fail( $planets->get_error_message(), 502 );
		}
		$images = Astro96_Client::call( 'vedic-charts', 'chart-image-styles', $birth + array( 'style' => $style, 'charts' => array( 'D1', 'D9' ) ), $ttl );
		$name   = isset( $p['name'] ) ? sanitize_text_field( (string) $p['name'] ) : '';
		return new WP_REST_Response( array( 'html' => Astro96_Render::kundli( $planets, is_wp_error( $images ) ? null : $images, substr( $name, 0, 80 ) ) ) );
	}

	/**
	 * A checked birth within the visitor's allowance, or the error response to return.
	 *
	 * @param array $p Raw values.
	 * @return array|WP_REST_Response
	 */
	private static function form_birth( array $p ) {
		$birth = self::birth( $p );
		if ( is_string( $birth ) ) {
			return self::fail( $birth );
		}
		if ( ! self::allow( 'form', (int) Astro96_Settings::get( 'form_per_hour' ) ) ) {
			return self::fail( __( 'You have made several requests in a short time. Please try again in an hour.', 'astro96-api' ), 429 );
		}
		return $birth;
	}

	/**
	 * Western natal chart: the wheel and the Big Three (Sun, Moon, rising). Tropical, so no ayanamsha is sent.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function western( WP_REST_Request $req ) {
		$p     = (array) $req->get_json_params();
		$birth = self::form_birth( $p );
		if ( $birth instanceof WP_REST_Response ) {
			return $birth;
		}
		$ttl   = (int) Astro96_Settings::get( 'cache_hours' ) * HOUR_IN_SECONDS;
		$three = Astro96_Client::call( 'reports', 'report-big-three', $birth, $ttl );
		if ( is_wp_error( $three ) ) {
			return self::fail( $three->get_error_message(), 502 );
		}
		$wheel = Astro96_Client::call( 'western', 'western-natal-wheel', $birth, $ttl );
		$name  = isset( $p['name'] ) ? substr( sanitize_text_field( (string) $p['name'] ), 0, 80 ) : '';
		return new WP_REST_Response( array( 'html' => Astro96_Render::western( $three, is_wp_error( $wheel ) ? null : $wheel, $name ) ) );
	}

	/**
	 * Numerology: radical, destiny and name numbers, Kua and the lucky details. Needs the name.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function numerology( WP_REST_Request $req ) {
		$p    = (array) $req->get_json_params();
		$name = isset( $p['name'] ) ? substr( sanitize_text_field( (string) $p['name'] ), 0, 80 ) : '';
		if ( strlen( trim( $name ) ) < 2 ) {
			return self::fail( __( 'Enter the full name: the name number is calculated from it.', 'astro96-api' ) );
		}
		$birth = self::form_birth( $p );
		if ( $birth instanceof WP_REST_Response ) {
			return $birth;
		}
		$data = Astro96_Client::call( 'numerology', 'numerology-bundle', $birth + array( 'name' => $name ), (int) Astro96_Settings::get( 'cache_hours' ) * HOUR_IN_SECONDS );
		if ( is_wp_error( $data ) ) {
			return self::fail( $data->get_error_message(), 502 );
		}
		return new WP_REST_Response( array( 'html' => Astro96_Render::numerology( $data, $name ) ) );
	}

	/**
	 * Kundli matching (Ashtakoot and Manglik).
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function match( WP_REST_Request $req ) {
		$p     = (array) $req->get_json_params();
		$groom = self::birth( isset( $p['groom'] ) ? (array) $p['groom'] : array(), __( 'Groom: ', 'astro96-api' ) );
		if ( is_string( $groom ) ) {
			return self::fail( $groom );
		}
		$bride = self::birth( isset( $p['bride'] ) ? (array) $p['bride'] : array(), __( 'Bride: ', 'astro96-api' ) );
		if ( is_string( $bride ) ) {
			return self::fail( $bride );
		}
		if ( ! self::allow( 'form', (int) Astro96_Settings::get( 'form_per_hour' ) ) ) {
			return self::fail( __( 'You have made several requests in a short time. Please try again in an hour.', 'astro96-api' ), 429 );
		}
		$data = Astro96_Client::call(
			'matching',
			'ayu-milan',
			array(
				'groom'       => $groom,
				'bride'       => $bride,
				'report_type' => 'half',
			),
			(int) Astro96_Settings::get( 'cache_hours' ) * HOUR_IN_SECONDS
		);
		if ( is_wp_error( $data ) ) {
			return self::fail( $data->get_error_message(), 502 );
		}
		return new WP_REST_Response( array( 'html' => Astro96_Render::match( $data ) ) );
	}
}
