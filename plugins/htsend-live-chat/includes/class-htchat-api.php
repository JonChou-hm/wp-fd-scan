<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Server-to-server calls to the HTchat API over HTTPS. The token is sent only in
 * the Authorization header and never included in returned error messages.
 */
class HTchat_API {

	public static function app_url( $path = '' ) {
		return rtrim( HTCHAT_APP_URL, '/' ) . $path;
	}

	private static function request( $method, $path, $body = null, $token = '', $timeout = 8 ) {
		$args = array(
			'method'      => $method,
			'timeout'     => $timeout,
			'redirection' => 2,
			'headers' => array(
				'Accept'       => 'application/json',
				'Content-Type' => 'application/json',
				'User-Agent'   => 'HTchat-WordPress/' . HTCHAT_VERSION . '; ' . home_url( '/' ),
			),
		);
		if ( $token ) {
			$args['headers']['Authorization'] = 'Bearer ' . $token;
		}
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		try {
			$res = wp_remote_request( self::app_url( '/api/public/wp/' . $path ), $args );
		} catch ( \Throwable $e ) {
			$res = new WP_Error( 'htchat_request', 'request failed' );
		}
		if ( is_wp_error( $res ) ) {
			return array(
				'ok'     => false,
				'status' => 0,
				'error'  => __( 'Could not reach HTchat. Check that your server can make outgoing HTTPS requests.', 'htsend-live-chat' ),
			);
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $data ) ) {
			$data = array();
		}
		$data['status'] = $code;
		$data['ok']     = $code >= 200 && $code < 300 && empty( $data['error'] );
		if ( ! $data['ok'] && empty( $data['error'] ) ) {
			/* translators: %d: HTTP status code */
			$data['error'] = sprintf( __( 'HTchat returned an unexpected response (%d).', 'htsend-live-chat' ), $code );
		}
		return $data;
	}

	private static function site_meta() {
		global $wp_version;
		return array(
			'site_url'       => home_url( '/' ),
			'plugin_version' => HTCHAT_VERSION,
			'wp_version'     => $wp_version,
		);
	}



	/** Sign in with HTchat email + password. The password is not stored. */
	public static function login( $email, $password ) {
		return self::request( 'POST', 'login', array_merge( self::site_meta(), array( 'email' => $email, 'password' => $password ) ) );
	}

	/**
	 * Connection test: checks this server can reach HTchat and explains failures.
	 * Returns array of checks: label, ok, detail.
	 */
	public static function diagnose() {
		$checks = array();
		$url    = self::app_url( '/api/public/wp/ping' );
		$host   = wp_parse_url( $url, PHP_URL_HOST );

		$checks[] = array(
			'label'  => __( 'Secure connections (HTTPS) supported', 'htsend-live-chat' ),
			'ok'     => function_exists( 'openssl_version_text' ) || extension_loaded( 'openssl' ),
			'detail' => extension_loaded( 'openssl' ) ? ( defined( 'OPENSSL_VERSION_TEXT' ) ? OPENSSL_VERSION_TEXT : 'OpenSSL' ) : __( 'The PHP OpenSSL extension is missing. Ask your host to enable it.', 'htsend-live-chat' ),
		);

		if ( defined( 'WP_HTTP_BLOCK_EXTERNAL' ) && WP_HTTP_BLOCK_EXTERNAL ) {
			$allowed  = defined( 'WP_ACCESSIBLE_HOSTS' ) ? (string) WP_ACCESSIBLE_HOSTS : '';
			$ok       = $host && false !== strpos( $allowed, $host );
			$checks[] = array(
				'label'  => __( 'WordPress allows outgoing requests to HTchat', 'htsend-live-chat' ),
				'ok'     => $ok,
				/* translators: %s: host name */
				'detail' => $ok ? '' : sprintf( __( 'wp-config.php blocks external requests (WP_HTTP_BLOCK_EXTERNAL). Add %s to WP_ACCESSIBLE_HOSTS.', 'htsend-live-chat' ), $host ),
			);
		}

		$ip       = $host ? gethostbyname( $host ) : '';
		$dns_ok   = $ip && $ip !== $host;
		$checks[] = array(
			/* translators: %s: host name */
			'label'  => sprintf( __( 'Server can find %s (DNS)', 'htsend-live-chat' ), $host ),
			'ok'     => $dns_ok,
			'detail' => $dns_ok ? $ip : __( 'Your server could not look up HTchat\'s address. Ask your host to check the server\'s DNS settings.', 'htsend-live-chat' ),
		);

		$start = microtime( true );
		$res   = wp_remote_get(
			$url,
			array(
				'timeout' => 8,
				'headers' => array( 'User-Agent' => 'HTchat-WordPress/' . HTCHAT_VERSION . '; ' . home_url( '/' ) ),
			)
		);
		$ms = (int) round( ( microtime( true ) - $start ) * 1000 );

		if ( is_wp_error( $res ) ) {
			$raw = $res->get_error_message();
			$low = strtolower( $raw );
			if ( false !== strpos( $low, 'timed out' ) || false !== strpos( $low, 'timeout' ) ) {
				$why = __( 'The request timed out. A firewall on your host may be blocking outgoing connections to HTchat.', 'htsend-live-chat' );
			} elseif ( false !== strpos( $low, 'ssl' ) || false !== strpos( $low, 'certificate' ) ) {
				$why = __( 'A secure-connection (SSL) error happened. Your server\'s certificate bundle may be outdated; ask your host to update it.', 'htsend-live-chat' );
			} elseif ( false !== strpos( $low, 'resolve' ) ) {
				$why = __( 'Your server could not find HTchat\'s address (DNS problem).', 'htsend-live-chat' );
			} elseif ( false !== strpos( $low, 'refused' ) ) {
				$why = __( 'The connection was refused. A firewall may be blocking outgoing HTTPS (port 443).', 'htsend-live-chat' );
			} elseif ( false !== strpos( $low, 'blocked' ) ) {
				$why = __( 'WordPress or a security plugin blocked the request.', 'htsend-live-chat' );
			} else {
				$why = __( 'Your server could not connect to HTchat.', 'htsend-live-chat' );
			}
			$checks[] = array(
				'label'  => __( 'Website can reach HTchat', 'htsend-live-chat' ),
				'ok'     => false,
				'detail' => $why . ' (' . $raw . ')',
			);
			return $checks;
		}

		$code = (int) wp_remote_retrieve_response_code( $res );
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( 200 === $code && is_array( $data ) && ! empty( $data['ok'] ) ) {
			/* translators: %d: milliseconds */
			$detail = sprintf( __( 'Response in %d ms', 'htsend-live-chat' ), $ms );
			$ok     = true;
		} elseif ( $code >= 500 ) {
			/* translators: %d: HTTP status */
			$detail = sprintf( __( 'HTchat had a server problem (%d). Please try again in a few minutes.', 'htsend-live-chat' ), $code );
			$ok     = false;
		} elseif ( 403 === $code || 429 === $code ) {
			/* translators: %d: HTTP status */
			$detail = sprintf( __( 'The request was refused (%d). A proxy or firewall between your host and HTchat may be blocking it.', 'htsend-live-chat' ), $code );
			$ok     = false;
		} else {
			/* translators: %d: HTTP status */
			$detail = sprintf( __( 'Unexpected response (%d). A proxy on your host may be changing requests.', 'htsend-live-chat' ), $code );
			$ok     = false;
		}
		$checks[] = array(
			'label'  => __( 'Website can reach HTchat', 'htsend-live-chat' ),
			'ok'     => $ok,
			'detail' => $detail,
		);
		return $checks;
	}

	public static function status() {
		$token = HTchat_Settings::get_token();
		if ( ! $token ) {
			return array( 'ok' => false, 'status' => 401 );
		}
		return self::request( 'POST', 'status', self::site_meta(), $token, 4 );
	}

	public static function verify( $enabled ) {
		$token = HTchat_Settings::get_token();
		if ( ! $token ) {
			return array( 'ok' => false, 'status' => 401, 'error' => __( 'This website is not connected to HTchat.', 'htsend-live-chat' ) );
		}
		return self::request( 'POST', 'verify', array_merge( self::site_meta(), array( 'enabled' => (bool) $enabled, 'plugin_check' => self::plugin_check() ) ), $token );
	}

	/** What the plugin itself injects — lets HTchat confirm installs even when a firewall blocks outside checks. */
	private static function plugin_check() {
		$s = HTchat_Settings::get();
		return array(
			'widget_key'    => (string) $s['widget_key'],
			'injecting'     => ! empty( $s['enabled'] ) && HTchat_Settings::is_valid_widget_key( $s['widget_key'] ),
			'display_pages' => (string) $s['display_pages'],
			'cache_plugins' => HTchat_Cache::detected(),
		);
	}

	public static function disconnect() {
		$token = HTchat_Settings::get_token();
		if ( ! $token ) {
			return array( 'ok' => true );
		}
		return self::request( 'POST', 'disconnect', self::site_meta(), $token );
	}
}
