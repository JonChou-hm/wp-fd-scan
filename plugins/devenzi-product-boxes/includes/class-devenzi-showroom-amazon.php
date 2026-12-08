<?php
/**
 * Amazon Creators API credentials, token handling and connection test.
 * Credentials live in a non-autoloaded option; the secret is never sent back to the browser.
 *
 * @package Showroom
 */

defined( 'ABSPATH' ) || exit;

class Devenzi_Showroom_Amazon {

	const OPTION = 'devenzi_showroom_amazon_api';
	// The credentials before the last change, so a wrong file or a typo never loses ones that worked:
	// Amazon shows a secret only once.
	const PREVIOUS = 'devenzi_showroom_amazon_api_prev';
	const API      = 'https://creatorsapi.amazon/catalog/v1/';

	/**
	 * Token endpoint per region (3.1 NA, 3.2 EU, 3.3 FE). Like Amazon's SDK, 3.x uses Login with
	 * Amazon (JSON, scope creatorsapi::default), 2.x uses Cognito (form, scope creatorsapi/default).
	 */
	const TOKEN = array(
		'na' => 'https://api.amazon.com/auth/o2/token',
		'eu' => 'https://api.amazon.co.uk/auth/o2/token',
		'fe' => 'https://api.amazon.co.jp/auth/o2/token',
	);

	const COGNITO = array(
		'na' => 'https://creatorsapi.auth.us-east-1.amazoncognito.com/oauth2/token',
		'eu' => 'https://creatorsapi.auth.eu-south-2.amazoncognito.com/oauth2/token',
		'fe' => 'https://creatorsapi.auth.us-west-2.amazoncognito.com/oauth2/token',
	);

	const VERSION_REGION = array(
		'2.1' => 'na',
		'2.2' => 'eu',
		'2.3' => 'fe',
		'3.1' => 'na',
		'3.2' => 'eu',
		'3.3' => 'fe',
	);

	/** Region of each marketplace in Devenzi_Showroom_Settings::MARKETS. */
	const MARKET_REGION = array(
		'de'    => 'eu',
		'at'    => 'eu',
		'co.uk' => 'eu',
		'fr'    => 'eu',
		'it'    => 'eu',
		'es'    => 'eu',
		'nl'    => 'eu',
		'com'   => 'na',
		'ca'    => 'na',
	);

	private static function raw() {
		$o = get_option( self::OPTION, array() );
		return wp_parse_args(
			is_array( $o ) ? $o : array(),
			array(
				'id'      => '',
				'secret'  => '',
				'version' => '',
				'last'    => null,
				'saved'   => 0, // New credentials can take up to 48 hours to activate.
			)
		);
	}

	/** Everything but the secret, for the settings page. */
	public static function public_state() {
		$o    = self::raw();
		$prev = self::previous();
		return array(
			'id'        => $o['id'],
			'hasSecret' => '' !== $o['secret'],
			'version'   => $o['version'],
			'last'      => $o['last'],
			// Only the ID and when it last worked; the secret stays on the server.
			'previous'  => $prev ? array(
				'id'     => $prev['id'],
				'worked' => ! empty( $prev['last']['ok'] ) ? (int) $prev['last']['at'] : 0,
			) : null,
		);
	}

	/** The credentials before the last change, if they differ from the current ones. */
	private static function previous() {
		$p = get_option( self::PREVIOUS );
		$o = self::raw();
		if ( ! is_array( $p ) || empty( $p['id'] ) || empty( $p['secret'] ) || ( $p['id'] === $o['id'] && $p['secret'] === $o['secret'] ) ) {
			return null;
		}
		return $p;
	}

	public static function save( $in ) {
		$o   = self::raw();
		$in  = is_array( $in ) ? $in : array();
		$was = $o['id'] . '|' . $o['secret'];
		$old = $o;
		if ( isset( $in['id'] ) ) {
			$o['id'] = substr( preg_replace( '/[^A-Za-z0-9._\-]/', '', (string) $in['id'] ), 0, 128 );
		}
		// An empty secret field keeps the stored one.
		if ( isset( $in['secret'] ) && '' !== trim( (string) $in['secret'] ) ) {
			// The limit is generous on purpose: a truncated secret fails without a useful error.
			$o['secret'] = substr( preg_replace( '/\s+/', '', (string) $in['secret'] ), 0, 4096 );
		}
		if ( isset( $in['version'] ) ) {
			$o['version'] = preg_match( '/^\d(\.\d{1,2})?$/', trim( (string) $in['version'] ) ) ? trim( (string) $in['version'] ) : '';
		}
		if ( $o['id'] . '|' . $o['secret'] !== $was ) {
			$o['saved'] = time();
			// Keep the replaced credentials, unless they never worked and a working copy is kept already.
			$kept = get_option( self::PREVIOUS );
			if ( '' !== $old['id'] && '' !== $old['secret'] && ( ! empty( $old['last']['ok'] ) || ! is_array( $kept ) || empty( $kept['last']['ok'] ) ) ) {
				update_option( self::PREVIOUS, $old, false );
			}
		}
		$o['last'] = null;
		update_option( self::OPTION, $o, false );
		delete_transient( 'devenzi_showroom_amazon_token' );
		return self::public_state();
	}

	/** Back to the credentials before the last change. */
	public static function restore() {
		$p = self::previous();
		if ( ! $p ) {
			return new WP_Error( 'devenzi_showroom_no_previous', __( 'There are no earlier credentials to restore.', 'devenzi-product-boxes' ), array( 'status' => 404 ) );
		}
		update_option( self::OPTION, $p, false );
		delete_option( self::PREVIOUS );
		delete_transient( 'devenzi_showroom_amazon_token' );
		return self::public_state();
	}

	public static function remove() {
		delete_option( self::OPTION );
		delete_option( self::PREVIOUS );
		delete_transient( 'devenzi_showroom_amazon_token' );
		return self::public_state();
	}

	/** A secret sealed by a security program instead of Amazon's own, like ?SIEGE|…!EGEIS?. */
	public static function wrapped( $secret ) {
		return 1 === preg_match( '/^\?[A-Z]{3,}\|.*![A-Z]{3,}\?$/s', (string) $secret );
	}

	/**
	 * Tests step by step to pinpoint the problem: credential format, token, then product
	 * access with the partner tag.
	 */
	public static function test() {
		$o      = self::raw();
		$market = Devenzi_Showroom_Settings::get( 'amazonMarket' );
		$tag    = Devenzi_Showroom_Settings::get( 'amazonTag' );
		$steps  = array();

		if ( '' === $o['id'] || '' === $o['secret'] ) {
			return self::result( false, 'missing', __( 'Enter the Credential ID and the Credential Secret first.', 'devenzi-product-boxes' ), $steps );
		}
		// Old PA-API keys are AWS access keys (AKIA...).
		if ( preg_match( '/^(AKIA|ASIA)[A-Z0-9]{12,}$/', $o['id'] ) ) {
			return self::result( false, 'old_keys', __( 'These are the old PA-API keys (AWS access keys). Amazon switched that interface off in 2026. In Associates Central, go to Tools → Creators API, create an application and a credential, and enter the new Credential ID and Secret here.', 'devenzi-product-boxes' ), $steps );
		}
		// Security programs on some computers swap secrets for a sealed copy (?SIEGE|…!EGEIS?). Amazon can never accept it.
		if ( self::wrapped( $o['secret'] ) ) {
			return self::result( false, 'wrapped', __( 'The stored secret is not the one from Amazon: a security program on the computer it came from has replaced it with a sealed copy (it starts with “?…|” and ends with “!…?”). A real secret starts with “amzn1.oa2-cs.v1.”. Waiting will not help. On a device without this program, create a new credential in Associates Central under Tools → Creators API and enter its secret here directly – or ask your IT to make an exception for Amazon.', 'devenzi-product-boxes' ), $steps );
		}

		// Trying every region tells "wrong region" apart from "wrong keys".
		$want    = isset( self::VERSION_REGION[ $o['version'] ] ) ? self::VERSION_REGION[ $o['version'] ] : self::MARKET_REGION[ $market ];
		// 2.x credentials belong to a single Cognito pool.
		$regions = self::cognito( $o['version'] ) ? array( $want ) : array_unique( array_merge( array( $want ), array_keys( self::TOKEN ) ) );
		$token   = null;
		$error   = null;
		foreach ( $regions as $region ) {
			$r = self::token( $o, $region );
			if ( is_string( $r ) ) {
				$token = $r;
				$found = $region;
				break;
			}
			if ( null === $error ) {
				$error = $r;
			}
			// Only invalid_client is worth trying in the next region.
			if ( 'invalid_client' !== $r['code'] ) {
				break;
			}
		}
		if ( ! $token ) {
			$steps[] = array( 'credentials', false );
			if ( 'http' === $error['code'] ) {
				return self::result( false, 'network', sprintf( /* translators: %s: error message */ __( 'Amazon could not be reached from this server: %s', 'devenzi-product-boxes' ), $error['message'] ), $steps );
			}
			$msg = 'invalid_client' === $error['code']
				? __( 'Amazon does not know this Credential ID and Secret. Check both for typos – the secret is only shown once when it is created; if in doubt, create a new credential.', 'devenzi-product-boxes' )
				: sprintf( /* translators: 1: error code, 2: message from Amazon */ __( 'Amazon refused the credentials (%1$s): %2$s', 'devenzi-product-boxes' ), $error['code'], $error['message'] );
			// New credentials can need 48 hours. After that, a secret without Amazon's documented prefix
			// was most likely altered while copying (some password managers wrap clipboard text).
			$fresh = $o['saved'] && time() - (int) $o['saved'] < 2 * DAY_IN_SECONDS;
			if ( 'invalid_client' === $error['code'] && $fresh ) {
				$msg = sprintf(
					/* translators: %s: date and time 48 hours after the credentials were entered */
					__( 'Amazon does not accept these credentials yet. New credentials can take up to 48 hours to become active – test again after %s.', 'devenzi-product-boxes' ),
					wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $o['saved'] + 2 * DAY_IN_SECONDS )
				);
			} elseif ( 'invalid_client' === $error['code'] && 0 !== strpos( $o['secret'], 'amzn1.oa2-cs.' ) ) {
				$msg = __( 'Amazon still refuses these credentials, so waiting will not help. In Amazon’s documentation a Credential Secret starts with “amzn1.oa2-cs.v1.” – the stored one does not. It was probably changed while copying (some password managers and security programs wrap copied text). In Associates Central under Tools → Creators API, download the credential as a CSV file and paste the secret from that file. If the file shows the same, contact Amazon Associates support and give them the request ID below.', 'devenzi-product-boxes' );
			} elseif ( 'invalid_client' === $error['code'] ) {
				$msg = __( 'Amazon does not accept this Credential ID with the stored secret. Paste the secret again in full, exactly as Amazon showed it (no spaces, nothing missing at the start or end). If that does not help, add a new credential in Associates Central – the secret is only shown once.', 'devenzi-product-boxes' );
			}
			if ( ! empty( $error['request'] ) ) {
				/* translators: %s: request ID from Amazon */
				$msg .= ' ' . sprintf( __( 'Request ID: %s', 'devenzi-product-boxes' ), $error['request'] );
			}
			if ( self::cognito( $o['version'] ) ) {
				$msg .= ' ' . __( 'Your credential version is older than 3.x – Amazon now documents only 3.x credentials, so creating a new credential is the likely fix.', 'devenzi-product-boxes' );
			}
			return self::result( false, 'credentials', $msg, $steps );
		}
		$steps[] = array( 'credentials', true );
		$region_note = $found !== self::MARKET_REGION[ $market ]
			/* translators: %s: region name */
			? sprintf( __( 'These credentials belong to the region %s, but your marketplace is in another region. Product data for your marketplace needs credentials from that region.', 'devenzi-product-boxes' ), self::region_name( $found ) )
			: '';
		if ( $region_note ) {
			$steps[] = array( 'region', false );
			return self::result( false, 'region', $region_note, $steps );
		}

		// "Not found" for the test ASIN still proves access.
		if ( '' === $tag ) {
			return self::result( false, 'tag', __( 'The credentials work. Enter your partner tag above to test access to product data.', 'devenzi-product-boxes' ), $steps );
		}
		$asin = self::some_asin();
		$host = 'www.' . Devenzi_Showroom_Settings::MARKETS[ $market ];
		$res  = wp_remote_post(
			self::API . 'getItems',
			array(
				'timeout' => 15,
				'headers' => array(
					'Authorization' => self::auth( $token, self::version_of( $o['version'], $found ) ),
					'Content-Type'  => 'application/json',
					'x-marketplace' => $host,
				),
				'body'    => wp_json_encode(
					array(
						'itemIds'     => array( $asin ),
						'itemIdType'  => 'ASIN',
						'marketplace' => $host,
						'partnerTag'  => $tag,
						'resources'   => array( 'itemInfo.title', 'images.primary.medium', 'offersV2.listings.price' ),
					)
				),
			)
		);
		if ( is_wp_error( $res ) ) {
			return self::result( false, 'network', sprintf( /* translators: %s: error message */ __( 'Amazon could not be reached from this server: %s', 'devenzi-product-boxes' ), $res->get_error_message() ), $steps );
		}
		$status = (int) wp_remote_retrieve_response_code( $res );
		$body   = json_decode( wp_remote_retrieve_body( $res ), true );
		$body   = is_array( $body ) ? $body : array();
		$err    = self::first_error( $body );
		$item   = self::first_item( $body );

		if ( $item ) {
			$steps[] = array( 'access', true );
			return self::result( true, 'ok', __( 'Everything works: Amazon delivers product data for your partner tag.', 'devenzi-product-boxes' ), $steps, $item );
		}
		if ( $status < 400 && $err && preg_match( '/ItemNotAccessible|InvalidParameterValue|NotFound/i', $err['code'] ) ) {
			$steps[] = array( 'access', true );
			return self::result( true, 'ok', __( 'Everything works: Amazon answers with your partner tag. (The test product is not sold in this marketplace – that is fine.)', 'devenzi-product-boxes' ), $steps );
		}
		$steps[] = array( 'access', false );
		$code    = $err && '' !== $err['code'] ? $err['code'] : 'HTTP ' . $status;
		$text    = $err ? $err['message'] : '';
		if ( preg_match( '/InvalidPartnerTag|PartnerTag/i', $code . ' ' . $text ) ) {
			return self::result( false, 'tag', __( 'The credentials work, but Amazon does not accept the partner tag for them. Use a tag of the same Associates account and marketplace.', 'devenzi-product-boxes' ), $steps );
		}
		if ( preg_match( '/NotEligible/i', $code . ' ' . $text ) ) {
			return self::result( false, 'access', __( 'The credentials work, but Amazon has not unlocked product data for this account (AssociateNotEligible). After creating credentials this can take up to 48 hours; after that, Amazon requires at least 10 qualifying sales in the last 30 days.', 'devenzi-product-boxes' ), $steps );
		}
		if ( 401 === $status || 403 === $status || preg_match( '/AccessDenied|Unauthorized/i', $code ) ) {
			return self::result( false, 'access', __( 'The credentials are valid, but Amazon does not let this account read product data yet. Usually the account needs recent qualifying sales – check the Creators API page in Associates Central.', 'devenzi-product-boxes' ) . ( $text ? ' (' . $code . ': ' . $text . ')' : '' ), $steps );
		}
		if ( 429 === $status ) {
			return self::result( false, 'limit', __( 'Amazon says: too many requests. Wait a minute and test again.', 'devenzi-product-boxes' ), $steps );
		}
		return self::result( false, 'unknown', sprintf( /* translators: 1: error code, 2: message from Amazon */ __( 'Amazon answered with an error (%1$s): %2$s', 'devenzi-product-boxes' ), $code, $text ), $steps );
	}

	/** Cached token, as Amazon asks not to request one per call. Returns the token or [code, message]. */
	public static function access_token( $fresh = false ) {
		$o = self::raw();
		if ( '' === $o['id'] || '' === $o['secret'] ) {
			return array(
				'code'    => 'missing',
				'message' => '',
			);
		}
		$t = get_transient( 'devenzi_showroom_amazon_token' );
		if ( $t && ! $fresh ) {
			return $t;
		}
		$region = isset( self::VERSION_REGION[ $o['version'] ] ) ? self::VERSION_REGION[ $o['version'] ] : self::MARKET_REGION[ Devenzi_Showroom_Settings::get( 'amazonMarket' ) ];
		$r      = self::token( $o, $region );
		if ( is_string( $r ) ) {
			set_transient( 'devenzi_showroom_amazon_token', $r, 50 * MINUTE_IN_SECONDS );
		}
		return $r;
	}

	/** 2.x credentials sign in with Cognito. */
	private static function cognito( $version ) {
		return '2.' === substr( (string) $version, 0, 2 );
	}

	/** Credential version for the Authorization header, falling back to the token region's 3.x. */
	private static function version_of( $version, $region ) {
		if ( isset( self::VERSION_REGION[ $version ] ) ) {
			return $version;
		}
		return '3.' . ( array_search( $region, array( 1 => 'na', 2 => 'eu', 3 => 'fe' ), true ) ?: 2 );
	}

	/**
	 * Authorization header as sent by Amazon's SDK: "Bearer <token>, Version <x.y>".
	 *
	 * @param string $token   Access token.
	 * @param string $version Credential version; empty for the one of the stored credentials.
	 */
	public static function auth( $token, $version = '' ) {
		if ( '' === $version ) {
			$o       = self::raw();
			$version = self::version_of( $o['version'], self::MARKET_REGION[ Devenzi_Showroom_Settings::get( 'amazonMarket' ) ] );
		}
		return 'Bearer ' . $token . ', Version ' . $version;
	}

	/** Access token, or [code, message]. */
	private static function token( $o, $region ) {
		$fields = array(
			'grant_type'    => 'client_credentials',
			'client_id'     => $o['id'],
			'client_secret' => $o['secret'],
			'scope'         => self::cognito( $o['version'] ) ? 'creatorsapi/default' : 'creatorsapi::default',
		);
		$res    = wp_remote_post(
			self::cognito( $o['version'] ) ? self::COGNITO[ $region ] : self::TOKEN[ $region ],
			array(
				'timeout' => 15,
				'headers' => array( 'Content-Type' => self::cognito( $o['version'] ) ? 'application/x-www-form-urlencoded' : 'application/json' ),
				'body'    => self::cognito( $o['version'] ) ? $fields : wp_json_encode( $fields ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return array(
				'code'    => 'http',
				'message' => $res->get_error_message(),
			);
		}
		$body = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( is_array( $body ) && ! empty( $body['access_token'] ) ) {
			return (string) $body['access_token'];
		}
		return array(
			'code'    => is_array( $body ) && ! empty( $body['error'] ) ? sanitize_key( $body['error'] ) : 'http_' . (int) wp_remote_retrieve_response_code( $res ),
			'message' => is_array( $body ) && ! empty( $body['error_description'] ) ? sanitize_text_field( $body['error_description'] ) : '',
			// Amazon support asks for the request ID.
			'request' => sanitize_text_field( (string) wp_remote_retrieve_header( $res, 'x-amzn-requestid' ) ),
		);
	}

	private static function first_error( $body ) {
		foreach ( array( 'errors', 'Errors' ) as $k ) {
			if ( ! empty( $body[ $k ][0] ) && is_array( $body[ $k ][0] ) ) {
				$e = array_change_key_case( $body[ $k ][0], CASE_LOWER );
				return array(
					'code'    => sanitize_text_field( isset( $e['code'] ) ? (string) $e['code'] : '' ),
					'message' => sanitize_text_field( isset( $e['message'] ) ? (string) $e['message'] : '' ),
				);
			}
		}
		// Top-level refusals { type, message, reason }; the reason (e.g. AssociateNotEligible) is most specific.
		if ( ! empty( $body['reason'] ) || ! empty( $body['type'] ) || ! empty( $body['__type'] ) || ! empty( $body['message'] ) ) {
			$code = '';
			foreach ( array( 'reason', 'type', '__type' ) as $k ) {
				if ( '' === $code && ! empty( $body[ $k ] ) && is_string( $body[ $k ] ) && 'Other' !== $body[ $k ] ) {
					$code = $body[ $k ];
				}
			}
			return array(
				'code'    => sanitize_text_field( $code ),
				'message' => sanitize_text_field( isset( $body['message'] ) ? (string) $body['message'] : '' ),
			);
		}
		return null;
	}

	/** Title, image and price of the first item. */
	private static function first_item( $body ) {
		$items = isset( $body['itemsResult']['items'] ) ? $body['itemsResult']['items'] : ( isset( $body['ItemsResult']['Items'] ) ? $body['ItemsResult']['Items'] : array() );
		if ( empty( $items[0] ) || ! is_array( $items[0] ) ) {
			return null;
		}
		$i     = $items[0];
		$title = isset( $i['itemInfo']['title']['displayValue'] ) ? $i['itemInfo']['title']['displayValue'] : '';
		$image = isset( $i['images']['primary']['medium']['url'] ) ? $i['images']['primary']['medium']['url'] : '';
		$price = isset( $i['offersV2']['listings'][0]['price']['money']['displayAmount'] ) ? $i['offersV2']['listings'][0]['price']['money']['displayAmount'] : '';
		return array(
			'asin'  => sanitize_text_field( isset( $i['asin'] ) ? (string) $i['asin'] : '' ),
			'title' => sanitize_text_field( (string) $title ),
			'image' => esc_url_raw( (string) $image ),
			'price' => sanitize_text_field( (string) $price ),
		);
	}

	/** An ASIN from the products of this site, or a placeholder. */
	private static function some_asin() {
		foreach ( Devenzi_Showroom_Store::get_products() as $p ) {
			if ( ! empty( $p['asin'] ) ) {
				return $p['asin'];
			}
		}
		return 'B0000TEST0';
	}

	private static function region_name( $region ) {
		$names = array(
			'na' => __( 'North America', 'devenzi-product-boxes' ),
			'eu' => __( 'Europe', 'devenzi-product-boxes' ),
			'fe' => __( 'Far East', 'devenzi-product-boxes' ),
		);
		return $names[ $region ];
	}

	private static function result( $ok, $code, $message, $steps, $item = null ) {
		$out = array(
			'ok'      => $ok,
			'code'    => $code,
			'message' => $message,
			'steps'   => $steps,
			'item'    => $item,
			'at'      => time(),
		);
		$o         = self::raw();
		$o['last'] = array(
			'ok'   => $ok,
			'code' => $code,
			'at'   => $out['at'],
		);
		update_option( self::OPTION, $o, false );
		return $out;
	}

	/* REST API, admins only */

	public static function register_rest() {
		register_rest_route(
			Devenzi_Showroom_Rest::NS,
			'/amazon-api',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => static function ( WP_REST_Request $req ) {
						return self::save( $req->get_json_params() );
					},
					'permission_callback' => static function () {
						return current_user_can( 'manage_options' );
					},
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( __CLASS__, 'remove' ),
					'permission_callback' => static function () {
						return current_user_can( 'manage_options' );
					},
				),
			)
		);
		register_rest_route(
			Devenzi_Showroom_Rest::NS,
			'/amazon-api/restore',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'restore' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
			)
		);
		register_rest_route(
			Devenzi_Showroom_Rest::NS,
			'/amazon-api/test',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'test' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
			)
		);
	}
}
