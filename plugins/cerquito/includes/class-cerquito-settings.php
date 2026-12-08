<?php
/**
 * Settings page (WooCommerce > Cerquito), connection state, activity log and the small helpers
 * every other class shares (secret, store id, signing, API address).
 *
 * @package Cerquito_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Cerquito_Settings {

	const OPT_CONNECTION = 'cerquito_wc_connection';
	const OPT_PENDING    = 'cerquito_wc_pending';
	const OPT_LOG        = 'cerquito_wc_log';
	const LOG_MAX        = 20;
	const PENDING_TTL    = 900;

	/**
	 * Hook the admin screens.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_cerquito_connect', array( __CLASS__, 'handle_connect' ) );
		add_action( 'admin_post_cerquito_test', array( __CLASS__, 'handle_test' ) );
		add_action( 'admin_post_cerquito_disconnect', array( __CLASS__, 'handle_disconnect' ) );
	}

	// ------------------------------------------------------------------ state

	/**
	 * The saved connection: array( secret, store, api, connected_at, status ).
	 *
	 * @return array
	 */
	public static function connection() {
		$c = get_option( self::OPT_CONNECTION, array() );
		return is_array( $c ) ? $c : array();
	}

	/**
	 * The per-store secret, or an empty string. Never printed anywhere.
	 *
	 * @return string
	 */
	public static function secret() {
		$c = self::connection();
		return ( isset( $c['secret'] ) && is_string( $c['secret'] ) ) ? $c['secret'] : '';
	}

	/**
	 * Secrets a signed request from Cerquito may use: the active one, plus the one being
	 * connected right now (Cerquito pings the site BEFORE it confirms the connection).
	 *
	 * @return string[]
	 */
	public static function secrets() {
		$out = array();
		$s   = self::secret();
		if ( '' !== $s ) {
			$out[] = $s;
		}
		$p = get_option( self::OPT_PENDING, array() );
		if ( is_array( $p ) && ! empty( $p['secret'] ) && isset( $p['created'] ) && ( time() - (int) $p['created'] ) < self::PENDING_TTL ) {
			$out[] = (string) $p['secret'];
		}
		return $out;
	}

	/**
	 * Is the store connected and not asked to reconnect?
	 *
	 * @return bool
	 */
	public static function is_connected() {
		$c = self::connection();
		return ! empty( $c['secret'] ) && isset( $c['status'] ) && 'connected' === $c['status'];
	}

	/**
	 * Flag the connection as rejected by Cerquito (the seller must connect again).
	 */
	public static function mark_needs_reconnect() {
		$c = self::connection();
		if ( ! empty( $c['secret'] ) ) {
			$c['status'] = 'needs_reconnect';
			update_option( self::OPT_CONNECTION, $c, false );
		}
	}

	/**
	 * The store id Cerquito uses: this site's host name, lower case.
	 *
	 * @return string
	 */
	public static function store_id() {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		return is_string( $host ) ? strtolower( $host ) : '';
	}

	/**
	 * Full URL of a Cerquito edge function.
	 *
	 * @param string $path Function path, for example channel-webhook/woocommerce.
	 * @return string
	 */
	public static function api_url( $path ) {
		$base = defined( 'CERQUITO_API_URL' ) ? CERQUITO_API_URL : '';
		return rtrim( $base, '/' ) . '/' . ltrim( $path, '/' );
	}

	/**
	 * Is the API address a real https address (not the build placeholder)?
	 *
	 * @return bool
	 */
	public static function api_configured() {
		$base = defined( 'CERQUITO_API_URL' ) ? (string) CERQUITO_API_URL : '';
		return 0 === strpos( $base, 'https://' ) && false === strpos( $base, 'PROJECT-REF' );
	}

	/**
	 * Signature of a delivery: HMAC-SHA256 over "timestamp.rawBody".
	 *
	 * @param string $secret    Per-store secret.
	 * @param string $timestamp Unix seconds, as text.
	 * @param string $body      The exact request body.
	 * @return string
	 */
	public static function sign( $secret, $timestamp, $body ) {
		return 'sha256=' . hash_hmac( 'sha256', $timestamp . '.' . $body, $secret );
	}

	/**
	 * A fresh random secret (64 hex characters).
	 *
	 * @return string
	 */
	public static function generate_secret() {
		try {
			return bin2hex( random_bytes( 32 ) );
		} catch ( Exception $e ) {
			return wp_generate_password( 64, false, false );
		}
	}

	// ------------------------------------------------------------------ log

	/**
	 * Append one line to the activity log (last 20 kept, never autoloaded).
	 *
	 * @param string $level  ok, error or info.
	 * @param string $event  Event code, see event_label().
	 * @param string $detail Short detail (order number, HTTP status). No buyer data.
	 */
	public static function log( $level, $event, $detail = '' ) {
		$log = get_option( self::OPT_LOG, array() );
		if ( ! is_array( $log ) ) {
			$log = array();
		}
		array_unshift(
			$log,
			array(
				't'      => time(),
				'level'  => (string) $level,
				'event'  => (string) $event,
				'detail' => substr( (string) $detail, 0, 120 ),
			)
		);
		update_option( self::OPT_LOG, array_slice( $log, 0, self::LOG_MAX ), false );
	}

	/**
	 * Human text of an event code.
	 *
	 * @param string $event Event code.
	 * @return string
	 */
	private static function event_label( $event ) {
		$labels = array(
			'delivery_ok'        => __( 'Order sent to Cerquito', 'cerquito' ),
			'delivery_retry'     => __( 'Sending failed, will retry', 'cerquito' ),
			'delivery_rejected'  => __( 'Cerquito rejected the key, connect again', 'cerquito' ),
			'delivery_failed'    => __( 'Order could not be sent', 'cerquito' ),
			'delivery_gave_up'   => __( 'Gave up sending after several tries', 'cerquito' ),
			'connected'          => __( 'Store connected', 'cerquito' ),
			'connect_failed'     => __( 'Connection failed', 'cerquito' ),
			'test_ok'            => __( 'Connection test passed', 'cerquito' ),
			'test_failed'        => __( 'Connection test failed', 'cerquito' ),
			'disconnected'       => __( 'Store disconnected', 'cerquito' ),
			'fulfillment_marked' => __( 'Order marked as shipped by Cerquito', 'cerquito' ),
			'delivered_marked'   => __( 'Order marked as delivered by Cerquito', 'cerquito' ),
			'test_flag_set'      => __( 'Order marked as a Cerquito test order', 'cerquito' ),
			'test_flag_cleared'  => __( 'Cerquito test mark removed from the order', 'cerquito' ),
			'product_created'    => __( 'Product created by Cerquito', 'cerquito' ),
			'product_updated'    => __( 'Product updated by Cerquito', 'cerquito' ),
			'product_failed'     => __( 'A Cerquito product could not be saved', 'cerquito' ),
		);
		return isset( $labels[ $event ] ) ? $labels[ $event ] : $event;
	}

	// ------------------------------------------------------------------ screens

	/**
	 * WooCommerce > Cerquito.
	 */
	public static function menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Cerquito', 'cerquito' ),
			__( 'Cerquito', 'cerquito' ),
			'manage_woocommerce',
			'cerquito',
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Remember a message for the next page load of this user.
	 *
	 * @param string $type    success or error.
	 * @param string $message Already translated text.
	 */
	private static function notice( $type, $message ) {
		set_transient(
			'cerquito_wc_notice_' . get_current_user_id(),
			array(
				'type'    => $type,
				'message' => $message,
			),
			120
		);
	}

	/**
	 * Back to the settings page.
	 */
	private static function back() {
		wp_safe_redirect( admin_url( 'admin.php?page=cerquito' ) );
		exit;
	}

	/**
	 * Common guard for the three admin-post actions.
	 *
	 * @param string $action Nonce action.
	 */
	private static function guard( $action ) {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'cerquito' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	/**
	 * "Conectar": paste the key from the Cerquito dashboard.
	 */
	public static function handle_connect() {
		self::guard( 'cerquito_connect' );
		// Nonce and capability were verified by guard() on the line above.
		$key = isset( $_POST['cerquito_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['cerquito_key'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$res = self::connect( $key );
		self::notice( $res['ok'] ? 'success' : 'error', $res['message'] );
		self::back();
	}

	/**
	 * Register this store with Cerquito. The plugin generates the per-store secret, keeps it as
	 * "pending" (so it can answer Cerquito's ownership ping) and promotes it once Cerquito says yes.
	 *
	 * @param string $key Connection key from the Cerquito dashboard.
	 * @return array array( ok => bool, message => string ).
	 */
	public static function connect( $key ) {
		if ( ! preg_match( '/^cqwc_[A-Za-z0-9_-]{20,128}$/', $key ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'That connection key is not valid. Copy it in full from your Cerquito dashboard.', 'cerquito' ),
			);
		}
		if ( ! self::api_configured() ) {
			return array(
				'ok'      => false,
				'message' => __( 'This copy of the plugin has no Cerquito address configured. Download it again from your Cerquito dashboard.', 'cerquito' ),
			);
		}
		$parts = wp_parse_url( home_url() );
		$path  = isset( $parts['path'] ) ? trim( $parts['path'], '/' ) : '';
		if ( ! isset( $parts['scheme'] ) || 'https' !== $parts['scheme'] || isset( $parts['port'] ) || '' !== $path ) {
			return array(
				'ok'      => false,
				'message' => __( 'Your store address must use https and live at the root of its domain (not in a sub-folder).', 'cerquito' ),
			);
		}

		$secret = self::generate_secret();
		update_option(
			self::OPT_PENDING,
			array(
				'secret'  => $secret,
				'created' => time(),
			),
			false
		);

		$body = wp_json_encode(
			array(
				'connectionKey'  => $key,
				'siteUrl'        => untrailingslashit( home_url() ),
				'storeName'      => get_bloginfo( 'name' ),
				'currency'       => get_woocommerce_currency(),
				'adminEmail'     => get_option( 'admin_email' ),
				'callbackSecret' => $secret,
				'pluginVersion'  => CERQUITO_WC_VERSION,
			)
		);
		$res  = wp_remote_post(
			self::api_url( 'channel-connect/register' ),
			array(
				'timeout'     => 30,
				'redirection' => 0,
				'headers'     => array(
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json',
				),
				'body'        => $body,
				'data_format' => 'body',
			)
		);
		delete_option( self::OPT_PENDING );

		if ( is_wp_error( $res ) ) {
			self::log( 'error', 'connect_failed', 'network' );
			return array(
				'ok'      => false,
				'message' => __( 'We could not reach Cerquito. Check that your server can make outgoing https connections and try again.', 'cerquito' ),
			);
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( 200 === $code && is_array( $data ) && ! empty( $data['ok'] ) ) {
			update_option(
				self::OPT_CONNECTION,
				array(
					'secret'       => $secret,
					'store'        => self::store_id(),
					'api'          => rtrim( CERQUITO_API_URL, '/' ),
					'connected_at' => time(),
					'status'       => 'connected',
				),
				false
			);
			self::log( 'ok', 'connected', self::store_id() );
			return array(
				'ok'      => true,
				'message' => __( 'Your store is connected to Cerquito.', 'cerquito' ),
			);
		}
		self::log( 'error', 'connect_failed', 'HTTP ' . $code );
		$message = ( is_array( $data ) && ! empty( $data['message'] ) && is_string( $data['message'] ) )
			? sanitize_text_field( $data['message'] )
			: __( 'We could not connect your store. Try again in a few minutes.', 'cerquito' );
		return array(
			'ok'      => false,
			'message' => $message,
		);
	}

	/**
	 * "Probar conexión": a signed test delivery that Cerquito verifies and does not store.
	 */
	public static function handle_test() {
		self::guard( 'cerquito_test' );
		if ( '' === self::secret() ) {
			self::notice( 'error', __( 'This store is not connected yet.', 'cerquito' ) );
			self::back();
		}
		$id  = 'ping-' . time() . '-' . wp_rand( 1000, 9999 );
		$res = Cerquito_Webhooks::post(
			'store.ping',
			$id,
			array(
				'topic'       => 'store.ping',
				'delivery_id' => $id,
				'sent_at'     => time(),
			)
		);
		if ( $res['ok'] ) {
			$c = self::connection();
			if ( isset( $c['status'] ) && 'connected' !== $c['status'] ) {
				$c['status'] = 'connected';
				update_option( self::OPT_CONNECTION, $c, false );
			}
			self::log( 'ok', 'test_ok' );
			self::notice( 'success', __( 'The connection works: Cerquito received and verified the test.', 'cerquito' ) );
		} elseif ( 401 === $res['status'] || 403 === $res['status'] ) {
			self::mark_needs_reconnect();
			self::log( 'error', 'test_failed', 'HTTP ' . $res['status'] );
			self::notice( 'error', __( 'Cerquito did not accept this store key. Disconnect and connect again with a new key.', 'cerquito' ) );
		} else {
			self::log( 'error', 'test_failed', $res['status'] ? 'HTTP ' . $res['status'] : 'network' );
			self::notice( 'error', __( 'The test failed. Check your internet connection and try again.', 'cerquito' ) );
		}
		self::back();
	}

	/**
	 * "Desconectar": tell Cerquito (best effort), then forget the key.
	 */
	public static function handle_disconnect() {
		self::guard( 'cerquito_disconnect' );
		if ( '' !== self::secret() ) {
			$id = 'disc-' . time() . '-' . wp_rand( 1000, 9999 );
			Cerquito_Webhooks::post(
				'app.disconnected',
				$id,
				array(
					'topic'       => 'app.disconnected',
					'delivery_id' => $id,
					'sent_at'     => time(),
				)
			);
		}
		delete_option( self::OPT_CONNECTION );
		delete_option( self::OPT_PENDING );
		self::log( 'info', 'disconnected' );
		self::notice( 'success', __( 'The store was disconnected from Cerquito.', 'cerquito' ) );
		self::back();
	}

	/**
	 * Render the settings page.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$conn      = self::connection();
		$connected = ! empty( $conn['secret'] );
		$needs     = $connected && isset( $conn['status'] ) && 'connected' !== $conn['status'];

		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'Cerquito', 'cerquito' ) . '</h1>';

		$nkey   = 'cerquito_wc_notice_' . get_current_user_id();
		$notice = get_transient( $nkey );
		if ( is_array( $notice ) && ! empty( $notice['message'] ) ) {
			delete_transient( $nkey );
			$class = ( isset( $notice['type'] ) && 'success' === $notice['type'] ) ? 'notice-success' : 'notice-error';
			echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible"><p>' . esc_html( $notice['message'] ) . '</p></div>';
		}
		if ( ! self::api_configured() ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'This copy of the plugin has no Cerquito address configured, so it cannot connect. Download it again from your Cerquito dashboard.', 'cerquito' ) . '</p></div>';
		}
		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Your permalinks are set to Plain. Cerquito needs a different option (for example Post name) under Settings > Permalinks to reach your store.', 'cerquito' ) . '</p></div>';
		}
		if ( 'MXN' !== get_woocommerce_currency() ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Cerquito currently works with stores priced in Mexican pesos (MXN). Your store currency is different.', 'cerquito' ) . '</p></div>';
		}

		echo '<h2>' . esc_html__( 'Status', 'cerquito' ) . '</h2>';
		echo '<table class="widefat striped" style="max-width:720px"><tbody>';
		if ( $needs ) {
			$status = __( 'Reconnection needed', 'cerquito' );
		} elseif ( $connected ) {
			$status = __( 'Connected', 'cerquito' );
		} else {
			$status = __( 'Not connected', 'cerquito' );
		}
		echo '<tr><th scope="row">' . esc_html__( 'Connection', 'cerquito' ) . '</th><td><strong>' . esc_html( $status ) . '</strong></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Store', 'cerquito' ) . '</th><td>' . esc_html( self::store_id() ) . '</td></tr>';
		if ( $connected && ! empty( $conn['connected_at'] ) ) {
			echo '<tr><th scope="row">' . esc_html__( 'Connected since', 'cerquito' ) . '</th><td>' . esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $conn['connected_at'] ) ) . '</td></tr>';
		}
		echo '<tr><th scope="row">' . esc_html__( 'Plugin version', 'cerquito' ) . '</th><td>' . esc_html( CERQUITO_WC_VERSION ) . '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'WooCommerce version', 'cerquito' ) . '</th><td>' . esc_html( defined( 'WC_VERSION' ) ? WC_VERSION : '' ) . '</td></tr>';
		echo '</tbody></table>';

		$action_url = admin_url( 'admin-post.php' );
		if ( ! $connected || $needs ) {
			echo '<h2>' . esc_html__( 'Connect your store', 'cerquito' ) . '</h2>';
			echo '<ol style="max-width:720px">';
			echo '<li>' . esc_html__( 'In your Cerquito dashboard, open Stores and choose Connect WooCommerce.', 'cerquito' ) . '</li>';
			echo '<li>' . esc_html__( 'Copy the connection key it shows you (it works once and expires in one hour).', 'cerquito' ) . '</li>';
			echo '<li>' . esc_html__( 'Paste it here and press Connect.', 'cerquito' ) . '</li>';
			echo '</ol>';
			echo '<form method="post" action="' . esc_url( $action_url ) . '">';
			echo '<input type="hidden" name="action" value="cerquito_connect" />';
			wp_nonce_field( 'cerquito_connect' );
			echo '<p><label for="cerquito_key"><strong>' . esc_html__( 'Connection key', 'cerquito' ) . '</strong></label><br />';
			echo '<input type="text" id="cerquito_key" name="cerquito_key" class="regular-text" autocomplete="off" spellcheck="false" placeholder="cqwc_..." /></p>';
			echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Connect', 'cerquito' ) . '</button></p>';
			echo '</form>';
		}
		if ( $connected ) {
			echo '<h2>' . esc_html__( 'Tools', 'cerquito' ) . '</h2>';
			echo '<div style="display:flex;gap:8px;flex-wrap:wrap">';
			echo '<form method="post" action="' . esc_url( $action_url ) . '">';
			echo '<input type="hidden" name="action" value="cerquito_test" />';
			wp_nonce_field( 'cerquito_test' );
			echo '<button type="submit" class="button">' . esc_html__( 'Test connection', 'cerquito' ) . '</button>';
			echo '</form>';
			echo '<form method="post" action="' . esc_url( $action_url ) . '">';
			echo '<input type="hidden" name="action" value="cerquito_disconnect" />';
			wp_nonce_field( 'cerquito_disconnect' );
			echo '<button type="submit" class="button" onclick="return confirm(\'' . esc_js( __( 'Disconnect this store from Cerquito?', 'cerquito' ) ) . '\');">' . esc_html__( 'Disconnect', 'cerquito' ) . '</button>';
			echo '</form>';
			echo '</div>';
		}

		echo '<h2>' . esc_html__( 'Recent activity', 'cerquito' ) . '</h2>';
		$log = get_option( self::OPT_LOG, array() );
		if ( ! is_array( $log ) || empty( $log ) ) {
			echo '<p>' . esc_html__( 'Nothing yet.', 'cerquito' ) . '</p>';
		} else {
			echo '<table class="widefat striped" style="max-width:720px"><thead><tr>';
			echo '<th>' . esc_html__( 'When', 'cerquito' ) . '</th><th>' . esc_html__( 'Event', 'cerquito' ) . '</th><th>' . esc_html__( 'Detail', 'cerquito' ) . '</th>';
			echo '</tr></thead><tbody>';
			foreach ( array_slice( $log, 0, self::LOG_MAX ) as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$when  = isset( $row['t'] ) ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $row['t'] ) : '';
				$label = isset( $row['event'] ) ? self::event_label( (string) $row['event'] ) : '';
				$color = ( isset( $row['level'] ) && 'error' === $row['level'] ) ? '#b32d2e' : 'inherit';
				echo '<tr><td>' . esc_html( $when ) . '</td><td style="color:' . esc_attr( $color ) . '">' . esc_html( $label ) . '</td><td>' . esc_html( isset( $row['detail'] ) ? (string) $row['detail'] : '' ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div>';
	}
}
