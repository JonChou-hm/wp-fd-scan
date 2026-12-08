<?php
/**
 * The connection to MenoBridge: the site secret, connect, the cached status,
 * the dashboard link, the owner's preview token and disconnect.
 *
 * @package MenoBridge_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Everything the plugin says to MenoBridge goes through this class.
 *
 * Storefront page loads never call MenoBridge (spec E13), with one exception:
 * the owner's preview token, for a logged-in shop manager on "Only me", at
 * most once in 11 hours (D27, D40, D50).
 */
final class MenoBridge_WC_Connection {

	const SETTINGS = 'menobridge_wc_settings';
	const SECRET   = 'menobridge_wc_site_secret';
	const PREVIEW  = 'menobridge_wc_preview';
	const CRON     = 'menobridge_wc_daily_refresh';
	const API      = '/api/storefront/woocommerce/';

	/** Seconds the settings page trusts its copy of the status (D50). */
	const REFRESH_AFTER = 60;

	/** Twice the connect state's 30 minutes (D5), for two clocks that differ (D48). */
	const PENDING_DROP_AFTER = 3600;

	/** WooCommerce names the key it makes "<app name> - API (<date>)" (WC_Auth::create_keys). */
	const KEY_DESCRIPTION = 'MenoBridge - API';

	/** Where MenoBridge's own webhooks deliver (D16). */
	const WEBHOOK_PATH = '/api/storefront/woocommerce/webhooks/';

	/**
	 * Hooks the daily refresh.
	 */
	public static function boot() {
		add_action( self::CRON, array( __CLASS__, 'refresh' ) );
	}

	/**
	 * Schedules the daily refresh.
	 */
	public static function activate() {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
	}

	/**
	 * Deactivating pauses the chat (spec E12): nothing is printed while the
	 * plugin is inactive. MenoBridge keeps its access until Disconnect.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON );
	}

	/**
	 * The settings before the first connect.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'service_url'     => MENOBRIDGE_WC_DEFAULT_SERVICE,
			'store_id'        => '',
			'status'          => '',
			'unserved_reason' => '',
			'multi_country'   => false,
			'live'            => 0,
			'capped'          => 0,
			'terms_accepted'  => false,
			'key_id'          => 0,
			'webhook_ids'     => array(),
			'chat_mode'       => 'owner',
			'refreshed_at'    => 0,
		);
	}

	/**
	 * The stored settings over the defaults.
	 *
	 * @return array
	 */
	public static function settings() {
		$stored = get_option( self::SETTINGS, array() );
		return array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
	}

	/**
	 * Writes some settings, keeping the rest.
	 *
	 * @param array $changes The settings to change.
	 */
	public static function update_settings( array $changes ) {
		update_option( self::SETTINGS, array_merge( self::settings(), $changes ), true );
	}

	/**
	 * MenoBridge's address: the one its last status answer named, or the default.
	 *
	 * @return string
	 */
	public static function service_url() {
		$url = self::settings()['service_url'];
		return self::acceptable_service_url( $url ) ? $url : MENOBRIDGE_WC_DEFAULT_SERVICE;
	}

	/**
	 * A bare origin: https, or http on a site that says it is local or in
	 * development (D44). No path, query, fragment or credentials.
	 *
	 * @param mixed $url The address to check.
	 * @return bool
	 */
	public static function acceptable_service_url( $url ) {
		if ( ! is_string( $url ) || '' === $url || strlen( $url ) > 200 ) {
			return false;
		}
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return false;
		}
		foreach ( array( 'user', 'pass', 'path', 'query', 'fragment' ) as $part ) {
			if ( isset( $parts[ $part ] ) ) {
				return false;
			}
		}
		if ( 'https' === $parts['scheme'] ) {
			return true;
		}
		return 'http' === $parts['scheme'] && in_array( wp_get_environment_type(), array( 'local', 'development' ), true );
	}

	/**
	 * The site secrets (D48).
	 *
	 * @return array { current, pending, pending_at }
	 */
	private static function site_secrets() {
		$stored = get_option( self::SECRET, array() );
		$stored = is_array( $stored ) ? $stored : array();
		return array(
			'current'    => isset( $stored['current'] ) && is_string( $stored['current'] ) ? $stored['current'] : '',
			'pending'    => isset( $stored['pending'] ) && is_string( $stored['pending'] ) ? $stored['pending'] : '',
			'pending_at' => isset( $stored['pending_at'] ) ? (int) $stored['pending_at'] : 0,
		);
	}

	/**
	 * Keeps the site secrets out of autoload: they are read only when the plugin calls MenoBridge.
	 *
	 * @param array $secrets { current, pending, pending_at }.
	 */
	private static function save_site_secrets( array $secrets ) {
		update_option( self::SECRET, $secrets, false );
	}

	/**
	 * One call to a site-secret route (D8). Never follows a redirect.
	 *
	 * @param string $method  GET or POST.
	 * @param string $path    The route below /api/storefront/woocommerce/.
	 * @param string $secret  The site secret.
	 * @param int    $timeout Seconds.
	 * @return array|WP_Error
	 */
	private static function send( $method, $path, $secret, $timeout ) {
		return wp_safe_remote_request(
			self::service_url() . self::API . $path,
			array(
				'method'      => $method,
				'timeout'     => $timeout,
				'redirection' => 0,
				'headers'     => array(
					'X-MenoBridge-Site' => home_url(),
					'Authorization'     => 'Bearer ' . $secret,
					'Accept'            => 'application/json',
					'Content-Type'      => 'application/json',
				),
				'body'        => 'GET' === $method ? null : '{}',
			)
		);
	}

	/**
	 * A call authenticated by the site secret. Tries the current secret, then
	 * a pending one from a reconnect, and promotes the pending one when the
	 * server accepts it. Drops a stale pending one only after the server has
	 * answered without accepting it (D48).
	 *
	 * @param string $method  GET or POST.
	 * @param string $path    The route below /api/storefront/woocommerce/.
	 * @param int    $timeout Seconds.
	 * @return array|WP_Error The answer, the last refusal, or why no call was made.
	 */
	private static function request( $method, $path, $timeout = 15 ) {
		$secrets = self::site_secrets();
		$tries   = array_filter(
			array(
				'current' => $secrets['current'],
				'pending' => $secrets['pending'],
			),
			'strlen'
		);
		$last    = new WP_Error( 'menobridge_not_connected', 'No site secret.' );
		$settled = false;
		foreach ( $tries as $which => $secret ) {
			$last = self::send( $method, $path, $secret, $timeout );
			if ( is_wp_error( $last ) ) {
				return $last;
			}
			$code = (int) wp_remote_retrieve_response_code( $last );
			if ( 401 === $code ) {
				$settled = 'pending' === $which;
				continue;
			}
			if ( $code >= 200 && $code < 300 ) {
				if ( 'pending' === $which ) {
					self::save_site_secrets(
						array(
							'current'    => $secret,
							'pending'    => '',
							'pending_at' => 0,
						)
					);
					return $last;
				}
				$settled = true;
			}
			break;
		}
		if ( $settled && '' !== $secrets['pending'] && time() - $secrets['pending_at'] > self::PENDING_DROP_AFTER ) {
			self::save_site_secrets(
				array(
					'current'    => $secrets['current'],
					'pending'    => '',
					'pending_at' => 0,
				)
			);
		}
		return $last;
	}

	/**
	 * Reads the status (Task 8's WooSiteStatus) into the settings. A 401
	 * means not connected (D9). Anything else changes nothing and is retried
	 * at the next refresh (spec, Errors).
	 */
	public static function refresh() {
		$response = self::request( 'GET', 'status' );
		if ( is_wp_error( $response ) ) {
			return;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 401 === $code ) {
			self::update_settings(
				array(
					'status'       => 'not_connected',
					'refreshed_at' => time(),
				)
			);
			delete_transient( self::PREVIEW );
			return;
		}
		if ( 200 !== $code ) {
			return;
		}
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $body ) || ! isset( $body['storeId'], $body['status'] ) || ! is_string( $body['storeId'] ) ) {
			return;
		}
		if ( ! preg_match( '/^[A-Za-z0-9_-]{1,64}$/', $body['storeId'] ) || ! in_array( $body['status'], array( 'active', 'unserved', 'needs_reconnect' ), true ) ) {
			return;
		}
		$reason  = isset( $body['unservedReason'] ) ? $body['unservedReason'] : '';
		$ids     = isset( $body['webhookIds'] ) && is_array( $body['webhookIds'] ) ? $body['webhookIds'] : array();
		$changes = array(
			'store_id'        => $body['storeId'],
			'status'          => $body['status'],
			'unserved_reason' => in_array( $reason, array( 'country', 'currency' ), true ) ? $reason : '',
			'multi_country'   => isset( $body['multiCountry'] ) && true === $body['multiCountry'],
			'live'            => isset( $body['products']['live'] ) ? absint( $body['products']['live'] ) : 0,
			'capped'          => isset( $body['products']['capped'] ) ? absint( $body['products']['capped'] ) : 0,
			'terms_accepted'  => isset( $body['termsAccepted'] ) && true === $body['termsAccepted'],
			'key_id'          => isset( $body['keyId'] ) ? absint( $body['keyId'] ) : 0,
			'webhook_ids'     => array_values( array_filter( array_map( 'absint', $ids ) ) ),
			'refreshed_at'    => time(),
		);
		if ( isset( $body['serviceUrl'] ) && self::acceptable_service_url( $body['serviceUrl'] ) ) {
			$changes['service_url'] = $body['serviceUrl'];
		}
		self::update_settings( $changes );
	}

	/**
	 * Refreshes when the copy is older than a minute (D50).
	 */
	public static function maybe_refresh() {
		if ( time() - (int) self::settings()['refreshed_at'] >= self::REFRESH_AFTER ) {
			self::refresh();
		}
	}

	/**
	 * This shop's WooCommerce approval screen, as WC_Auth serves it for the
	 * permalinks in use.
	 *
	 * @return string
	 */
	public static function authorize_endpoint() {
		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			return add_query_arg(
				array(
					'wc-auth-route'   => 'authorize',
					'wc-auth-version' => 1,
				),
				home_url( '/' )
			);
		}
		return home_url( '/wc-auth/v1/authorize' );
	}

	/**
	 * Starts a connect (D8, D48). A new secret is kept as pending; MenoBridge
	 * signs a state carrying its hash and answers this shop's own approval
	 * screen. MenoBridge rebuilds the endpoint it was sent as a parsed URL, so
	 * the answer is compared part by part (is_own_authorize_url), not as a
	 * prefix; wp_safe_redirect then checks the host a second time.
	 *
	 * @return string|WP_Error The approval screen's address, or why not.
	 */
	public static function connect() {
		$secret                = wp_generate_password( 48, false, false );
		$secrets               = self::site_secrets();
		$secrets['pending']    = $secret;
		$secrets['pending_at'] = time();
		self::save_site_secrets( $secrets );
		$authorize = self::authorize_endpoint();
		$response  = wp_safe_remote_post(
			self::service_url() . self::API . 'connect',
			array(
				'timeout'     => 15,
				'redirection' => 0,
				'headers'     => array(
					'Accept'       => 'application/json',
					'Content-Type' => 'application/json',
				),
				'body'        => wp_json_encode(
					array(
						'site'              => home_url(),
						'restRoot'          => get_rest_url(),
						'authorizeEndpoint' => $authorize,
						'adminUrl'          => admin_url( 'admin.php?page=menobridge' ),
						'siteSecret'        => $secret,
					)
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			return self::connect_error( 0, '' );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 === $code && is_array( $body ) && isset( $body['authorizeUrl'] ) && is_string( $body['authorizeUrl'] ) ) {
			if ( self::is_own_authorize_url( $body['authorizeUrl'], $authorize ) ) {
				return $body['authorizeUrl'];
			}
			return new WP_Error( 'menobridge_bad_answer', __( 'MenoBridge answered, but not with this shop\'s approval screen. Please contact MenoBridge.', 'menobridge-for-woocommerce' ) );
		}
		return self::connect_error( $code, is_array( $body ) && isset( $body['reason'] ) && is_string( $body['reason'] ) ? $body['reason'] : '' );
	}

	/**
	 * Whether MenoBridge's answer is this shop's approval screen. MenoBridge
	 * parses the endpoint it was sent and rebuilds it, which lowercases the
	 * host, drops a default port and percent-encodes the path, so the two are
	 * compared part by part: the same scheme and host (any case), the same
	 * port (absent read as 443 for https, 80 for http), the same decoded path,
	 * every query pair the endpoint carries (the plain-permalink wc-auth-route
	 * and wc-auth-version), and no credentials or fragment in the answer.
	 *
	 * @param string $url       MenoBridge's answer.
	 * @param string $authorize The endpoint this shop sent.
	 * @return bool
	 */
	private static function is_own_authorize_url( $url, $authorize ) {
		$got  = wp_parse_url( $url );
		$sent = wp_parse_url( $authorize );
		if ( ! is_array( $got ) || ! is_array( $sent ) ) {
			return false;
		}
		foreach ( array( $got, $sent ) as $parts ) {
			if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
				return false;
			}
		}
		foreach ( array( 'user', 'pass', 'fragment' ) as $part ) {
			if ( isset( $got[ $part ] ) ) {
				return false;
			}
		}
		$scheme = strtolower( $got['scheme'] );
		if ( strtolower( $sent['scheme'] ) !== $scheme || strtolower( $got['host'] ) !== strtolower( $sent['host'] ) ) {
			return false;
		}
		$default = 'https' === $scheme ? 443 : ( 'http' === $scheme ? 80 : 0 );
		$port    = isset( $got['port'] ) ? (int) $got['port'] : $default;
		if ( ( isset( $sent['port'] ) ? (int) $sent['port'] : $default ) !== $port ) {
			return false;
		}
		if ( rawurldecode( isset( $got['path'] ) ? $got['path'] : '/' ) !== rawurldecode( isset( $sent['path'] ) ? $sent['path'] : '/' ) ) {
			return false;
		}
		$wanted = array();
		$given  = array();
		wp_parse_str( isset( $sent['query'] ) ? $sent['query'] : '', $wanted );
		wp_parse_str( isset( $got['query'] ) ? $got['query'] : '', $given );
		foreach ( $wanted as $key => $value ) {
			if ( ! array_key_exists( $key, $given ) || $given[ $key ] !== $value ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Why a connect did not start, in one sentence (spec, Errors).
	 *
	 * @param int    $code   The HTTP status, or 0 when MenoBridge was not reached.
	 * @param string $reason Task 7's refusal reason.
	 * @return WP_Error
	 */
	private static function connect_error( $code, $reason ) {
		if ( 400 === $code && 'not_https' === $reason ) {
			return new WP_Error( 'menobridge_not_https', __( 'Your shop needs a secure (https) address.', 'menobridge-for-woocommerce' ) );
		}
		if ( 400 === $code && 'different_site' === $reason ) {
			return new WP_Error( 'menobridge_different_site', __( 'Your shop\'s address, its REST API and its admin pages must all be on the same web address for MenoBridge to connect it.', 'menobridge-for-woocommerce' ) );
		}
		if ( 400 === $code ) {
			return new WP_Error( 'menobridge_invalid', __( 'MenoBridge could not use your shop\'s address. It needs an https address with no port number, such as https://shop.example.', 'menobridge-for-woocommerce' ) );
		}
		if ( 429 === $code ) {
			return new WP_Error( 'menobridge_busy', __( 'Too many attempts. Please wait a minute and try again.', 'menobridge-for-woocommerce' ) );
		}
		if ( 503 === $code ) {
			return new WP_Error( 'menobridge_unavailable', __( 'MenoBridge cannot take new connections right now. Please try again later.', 'menobridge-for-woocommerce' ) );
		}
		return new WP_Error( 'menobridge_unreachable', __( 'MenoBridge could not be reached. Please try again in a few minutes.', 'menobridge-for-woocommerce' ) );
	}

	/**
	 * The owner's preview token (Task 10, D40): cached for 11 hours of its 12;
	 * after a failure, none for 5 minutes. A manager's page load that asks
	 * waits for one call of at most 5 seconds, or, while a reconnect's secret
	 * is pending, two (the current secret, then the pending one): 10 seconds
	 * at worst.
	 *
	 * @return string The token, or '' when there is none.
	 */
	public static function preview_token() {
		$cached = get_transient( self::PREVIEW );
		if ( is_string( $cached ) && '' !== $cached ) {
			return '-' === $cached ? '' : $cached;
		}
		$token    = '';
		$response = self::request( 'POST', 'preview-token', 5 );
		if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
			$body = json_decode( wp_remote_retrieve_body( $response ), true );
			if ( is_array( $body ) && isset( $body['token'] ) && is_string( $body['token'] ) && strlen( $body['token'] ) <= 2000 && preg_match( '/^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/', $body['token'] ) ) {
				$token = $body['token'];
			}
		}
		set_transient( self::PREVIEW, '' === $token ? '-' : $token, '' === $token ? 5 * MINUTE_IN_SECONDS : 11 * HOUR_IN_SECONDS );
		return $token;
	}

	/**
	 * A one-time sign-in link to the shop's MenoBridge page (Task 8). Only a
	 * link to MenoBridge's own page is ever opened.
	 *
	 * @return string The link, or '' when there is none.
	 */
	public static function dashboard_link() {
		$response = self::request( 'POST', 'dashboard-link' );
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return '';
		}
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		$url  = is_array( $body ) && isset( $body['url'] ) && is_string( $body['url'] ) ? $body['url'] : '';
		return 0 === strpos( $url, self::service_url() . '/shops/connected#token=' ) ? $url : '';
	}

	/**
	 * Disconnect (spec E12, D18): MenoBridge purges the shop and answers its
	 * key and webhooks; the plugin then deletes them from this shop and
	 * forgets the connection. A 401 means MenoBridge has already let go, so
	 * the local clean-up still runs. A failure to reach MenoBridge changes
	 * nothing, so the owner can try again.
	 *
	 * @param int $timeout Seconds.
	 * @return bool Whether the shop is now disconnected.
	 */
	public static function disconnect( $timeout = 15 ) {
		$settings    = self::settings();
		$key_id      = absint( $settings['key_id'] );
		$webhook_ids = is_array( $settings['webhook_ids'] ) ? $settings['webhook_ids'] : array();
		$response    = self::request( 'POST', 'disconnect', $timeout );
		if ( is_wp_error( $response ) && 'menobridge_not_connected' !== $response->get_error_code() ) {
			return false;
		}
		if ( ! is_wp_error( $response ) ) {
			$code = (int) wp_remote_retrieve_response_code( $response );
			if ( 200 !== $code && 401 !== $code ) {
				return false;
			}
			$body = 200 === $code ? json_decode( wp_remote_retrieve_body( $response ), true ) : null;
			if ( is_array( $body ) && isset( $body['keyId'] ) ) {
				$key_id = absint( $body['keyId'] );
			}
			if ( is_array( $body ) && isset( $body['webhookIds'] ) && is_array( $body['webhookIds'] ) ) {
				$webhook_ids = array_merge( $webhook_ids, $body['webhookIds'] );
			}
		}
		self::delete_local( $key_id, $webhook_ids );
		self::forget();
		return true;
	}

	/**
	 * Deletes MenoBridge's API key and webhooks from this shop. Webhooks
	 * outlive their key (spec E12), so they are deleted by id and by search.
	 * Only what is recognisably MenoBridge's is ever deleted: the key by its
	 * id and WooCommerce's name for it, a webhook by its name and its delivery
	 * path.
	 *
	 * @param int   $key_id      The key's id, from the last status.
	 * @param array $webhook_ids Webhook ids MenoBridge named.
	 */
	public static function delete_local( $key_id, array $webhook_ids ) {
		global $wpdb;
		if ( $key_id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WooCommerce has no public function to delete one API key; the table is WooCommerce's own, and the values are prepared.
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}woocommerce_api_keys WHERE key_id = %d AND description LIKE %s", $key_id, $wpdb->esc_like( self::KEY_DESCRIPTION ) . '%' ) );
		}
		if ( ! class_exists( 'WC_Data_Store' ) || ! function_exists( 'wc_get_webhook' ) ) {
			return;
		}
		$found = WC_Data_Store::load( 'webhook' )->search_webhooks(
			array(
				'search' => 'MenoBridge',
				'limit'  => -1,
			)
		);
		$ids   = array_unique( array_filter( array_map( 'absint', array_merge( $webhook_ids, is_array( $found ) ? $found : array() ) ) ) );
		foreach ( $ids as $id ) {
			$webhook = wc_get_webhook( $id );
			if ( $webhook && self::owns_webhook( $webhook ) ) {
				$webhook->delete( true );
			}
		}
	}

	/**
	 * Whether a webhook is MenoBridge's (D16): named "MenoBridge <topic>" and
	 * delivering to MenoBridge's webhook path on any host.
	 *
	 * @param WC_Webhook $webhook The webhook.
	 * @return bool
	 */
	private static function owns_webhook( $webhook ) {
		$path = (string) wp_parse_url( $webhook->get_delivery_url(), PHP_URL_PATH );
		return 0 === strpos( $webhook->get_name(), 'MenoBridge ' ) && false !== strpos( $path, self::WEBHOOK_PATH );
	}

	/**
	 * Forgets the connection, keeping the address MenoBridge last named.
	 */
	private static function forget() {
		$service = self::service_url();
		delete_option( self::SECRET );
		delete_transient( self::PREVIEW );
		$settings                = self::defaults();
		$settings['service_url'] = $service;
		update_option( self::SETTINGS, $settings, true );
	}

	/**
	 * Deleting the plugin (spec E12): best effort. Tells MenoBridge, deletes
	 * MenoBridge's key and webhooks here, then every option the plugin made.
	 */
	public static function uninstall() {
		$settings = self::settings();
		if ( ! self::disconnect( 5 ) ) {
			self::delete_local( absint( $settings['key_id'] ), is_array( $settings['webhook_ids'] ) ? $settings['webhook_ids'] : array() );
		}
		delete_option( self::SETTINGS );
		delete_option( self::SECRET );
		delete_transient( self::PREVIEW );
		wp_clear_scheduled_hook( self::CRON );
	}
}
