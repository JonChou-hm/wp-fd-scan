<?php
/**
 * Optional subscription service: hosted catalogs, refreshed every day, at a stable private address.
 *
 * @package LynxCatalog
 */

defined( 'ABSPATH' ) || exit;

/**
 * Activation (shop ID and licence key delivered by the gateway), signed uploads, daily publication.
 * Nothing is sent to the gateway before the merchant clicks "Activate".
 */
final class Lynx_Catalog_Service {

	const GATEWAY   = 'https://api.lynx-market.cloud';
	const OPTION    = 'lynx_catalog_service';
	const LOG       = 'lynx_catalog_published';
	const CHALLENGE = 'lynx_catalog_challenge';
	const ACTIVATE  = 'lynx_catalog_activate';
	const PUBLISH   = 'lynx_catalog_publish';
	const HOSTED    = 'lynx_catalog_hosted';
	const CRON      = 'lynx_catalog_daily';

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( self::class, 'route' ) );
		add_action( 'admin_post_' . self::ACTIVATE, array( self::class, 'activate' ) );
		add_action( 'admin_post_' . self::PUBLISH, array( self::class, 'publish_now' ) );
		add_action( 'admin_post_' . self::HOSTED, array( self::class, 'save_hosted' ) );
		add_action( self::CRON, array( self::class, 'publish' ) );
	}

	/**
	 * Stored service settings.
	 *
	 * @return array{shop_id: string, licence_key: string, hosted: string[]}
	 */
	public static function get(): array {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		return array(
			'shop_id'     => (string) ( $saved['shop_id'] ?? '' ),
			'licence_key' => (string) ( $saved['licence_key'] ?? '' ),
			'hosted'      => array_values( array_intersect( (array) ( $saved['hosted'] ?? array() ), array_keys( Lynx_Catalog_Export::FORMATS ) ) ),
		);
	}

	/**
	 * Save settings (not autoloaded: they hold the licence key).
	 *
	 * @param array $changes Keys to change.
	 */
	private static function update( array $changes ): void {
		update_option( self::OPTION, array_merge( self::get(), $changes ), false );
	}

	/**
	 * Route called back by the gateway with the shop ID and licence key (public: the challenge is the proof).
	 */
	public static function route(): void {
		register_rest_route(
			'lynx-catalog/v1',
			'/activate',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'receive' ),
				'permission_callback' => array( self::class, 'can_receive' ),
				'args'                => array(
					'challenge'   => array( 'type' => 'string', 'required' => true ),
					'shop_id'     => array( 'type' => 'string', 'required' => true, 'pattern' => '^[a-z0-9-]{2,40}$' ),
					'licence_key' => array( 'type' => 'string', 'required' => true, 'pattern' => '^[A-Za-z0-9_-]{20,100}$' ),
				),
			)
		);
	}

	/**
	 * Only the gateway knows the challenge this site is waiting for.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public static function can_receive( WP_REST_Request $request ) {
		$challenge = get_transient( self::CHALLENGE );
		if ( is_string( $challenge ) && '' !== $challenge && hash_equals( $challenge, (string) $request->get_param( 'challenge' ) ) ) {
			return true;
		}
		return new WP_Error( 'lynx_catalog_forbidden', __( 'Unknown activation request.', 'lynx-catalog' ), array( 'status' => 403 ) );
	}

	/**
	 * Key delivered by the gateway.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function receive( WP_REST_Request $request ): WP_REST_Response {
		if ( true !== self::can_receive( $request ) ) {
			return new WP_REST_Response( array( 'ok' => false ), 403 );
		}
		delete_transient( self::CHALLENGE );
		self::update( array( 'shop_id' => (string) $request->get_param( 'shop_id' ), 'licence_key' => (string) $request->get_param( 'licence_key' ) ) );
		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}

	/**
	 * "Activate" button: ask the gateway to create the shop; it calls this site back before answering.
	 */
	public static function activate(): void {
		self::guard( self::ACTIVATE );
		$challenge = wp_generate_password( 40, false );
		set_transient( self::CHALLENGE, $challenge, 10 * MINUTE_IN_SECONDS );
		$response = wp_remote_post(
			self::GATEWAY . '/v1/register',
			array(
				'timeout' => 30,
				'headers' => array( 'content-type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'url'       => home_url(),
						'name'      => wp_strip_all_tags( get_bloginfo( 'name' ) ) ?: wp_parse_url( home_url(), PHP_URL_HOST ),
						'challenge' => $challenge,
						'product'   => 'catalog',
					)
				),
			)
		);
		delete_transient( self::CHALLENGE );
		$status = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		$trial  = ! empty( json_decode( (string) wp_remote_retrieve_body( $response ), true )['trial'] );
		if ( 200 === $status ) {
			self::flash( $trial ? __( 'Hosted catalogs are activated: your 14-day free trial has started.', 'lynx-catalog' ) : __( 'Hosted catalogs are activated. No free trial is available for this site: subscribe below.', 'lynx-catalog' ) );
		} elseif ( 403 === $status ) {
			self::flash( __( 'The Lynx gateway could not reach this site to deliver the licence key. Check that the REST API is not blocked (security plugin, firewall), then try again.', 'lynx-catalog' ), 'error' );
		} else {
			/* translators: %s: technical error. */
			self::flash( sprintf( __( 'Lynx gateway unreachable (%s).', 'lynx-catalog' ), is_wp_error( $response ) ? $response->get_error_message() : 'HTTP ' . $status ), 'error' );
		}
		self::back();
	}

	/**
	 * Save the formats to host, and schedule the daily publication.
	 */
	public static function save_hosted(): void {
		self::guard( self::HOSTED );
		$formats = array_map( 'sanitize_key', (array) wp_unslash( $_POST['hosted'] ?? array() ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked by guard() above.
		self::update( array( 'hosted' => array_values( array_intersect( $formats, array_keys( Lynx_Catalog_Export::FORMATS ) ) ) ) );
		self::schedule();
		self::publish();
		self::back();
	}

	/**
	 * "Publish now" button.
	 */
	public static function publish_now(): void {
		self::guard( self::PUBLISH );
		delete_option( self::LOG ); // Forces a fresh upload even if nothing changed.
		self::publish();
		self::back();
	}

	/**
	 * Daily task when formats are hosted; removed otherwise.
	 */
	public static function schedule(): void {
		$hosted = self::get()['hosted'];
		if ( $hosted && ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		} elseif ( ! $hosted ) {
			wp_clear_scheduled_hook( self::CRON );
		}
	}

	/**
	 * Build and upload every hosted format whose contents changed; record the outcome.
	 */
	public static function publish(): void {
		$service = self::get();
		if ( '' === $service['licence_key'] ) {
			return;
		}
		$log = get_option( self::LOG, array() );
		$log = is_array( $log ) ? $log : array();
		foreach ( $service['hosted'] as $format ) {
			$previous    = $log[ $format ] ?? array();
			$fingerprint = '';
			$file        = Lynx_Catalog_Export::build( $format, Lynx_Catalog_Export::get(), $fingerprint, (string) ( $previous['fingerprint'] ?? '' ) );
			if ( null === $file ) {
				continue;
			}
			$result           = is_wp_error( $file ) ? $file : self::post( '/v1/catalogs/' . $format, array( 'content' => $file ) );
			$log[ $format ]   = is_wp_error( $result )
				? array_merge( $previous, array( 'time' => time(), 'error' => self::message( $result ), 'fingerprint' => '' ) )
				: array( 'time' => time(), 'error' => '', 'url' => (string) $result['url'], 'version' => (int) $result['version'], 'fingerprint' => $fingerprint );
		}
		update_option( self::LOG, array_intersect_key( $log, array_flip( $service['hosted'] ) ), false );
	}

	/**
	 * Signed POST to the gateway: HMAC-SHA256( licence key, timestamp + "\n" + body ).
	 *
	 * @param string $path    Gateway path.
	 * @param array  $payload Data to send.
	 * @return array|WP_Error Decoded response, or an error carrying the HTTP status.
	 */
	private static function post( string $path, array $payload ) {
		$service   = self::get();
		$body      = (string) wp_json_encode( $payload );
		$timestamp = time();
		$response  = wp_remote_post(
			self::GATEWAY . $path,
			array(
				'timeout' => 60,
				'headers' => array(
					'content-type'     => 'application/json',
					'x-lynx-shop'      => $service['shop_id'],
					'x-lynx-timestamp' => (string) $timestamp,
					'x-lynx-signature' => hash_hmac( 'sha256', $timestamp . "\n" . $body, $service['licence_key'] ),
				),
				'body'    => $body,
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		$data   = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $status || ! is_array( $data ) ) {
			return new WP_Error( 'lynx_catalog_http', 'HTTP ' . $status, array( 'status' => $status ) );
		}
		return $data;
	}

	/**
	 * Message for the merchant.
	 *
	 * @param WP_Error $error Failure.
	 */
	private static function message( WP_Error $error ): string {
		$status = (int) ( $error->get_error_data()['status'] ?? 0 );
		if ( 402 === $status ) {
			return __( 'Subscription expired: the hosted catalog is no longer updated nor served.', 'lynx-catalog' );
		}
		if ( 413 === $status ) {
			return __( 'Catalog too large to be hosted (10 MB maximum): download it from this page instead.', 'lynx-catalog' );
		}
		if ( 401 === $status ) {
			return __( 'Licence key refused: activate the hosted catalogs again.', 'lynx-catalog' );
		}
		return $error->get_error_message();
	}

	/**
	 * Capability and nonce check for the buttons.
	 *
	 * @param string $action Nonce action.
	 */
	private static function guard( string $action ): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Access denied.', 'lynx-catalog' ), 403 );
		}
		check_admin_referer( $action );
	}

	/**
	 * Message shown once on the settings page.
	 *
	 * @param string $message Translated message.
	 * @param string $type    success or error.
	 */
	private static function flash( string $message, string $type = 'success' ): void {
		set_transient( 'lynx_catalog_flash_' . get_current_user_id(), array( $type, $message ), 60 );
	}

	/**
	 * Back to the settings page.
	 */
	private static function back(): void {
		wp_safe_redirect( admin_url( 'admin.php?page=' . Lynx_Catalog_Export::PAGE ) );
		exit;
	}

	/**
	 * Small form posting to admin-post.php.
	 *
	 * @param string $action Action and nonce name.
	 * @param string $label  Button label.
	 * @param string $inner  Extra fields (already escaped).
	 * @param string $class  Button class.
	 */
	private static function form( string $action, string $label, string $inner = '', string $class = 'button' ): void {
		printf( '<form method="post" action="%s">', esc_url( admin_url( 'admin-post.php' ) ) );
		printf( '<input type="hidden" name="action" value="%s">', esc_attr( $action ) );
		wp_nonce_field( $action );
		echo $inner; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts by render().
		printf( '<p><button type="submit" class="%s">%s</button></p></form>', esc_attr( $class ), esc_html( $label ) );
	}

	/**
	 * "Hosted catalogs" section of the settings page.
	 */
	public static function render(): void {
		$service = self::get();
		$flash   = get_transient( 'lynx_catalog_flash_' . get_current_user_id() );
		delete_transient( 'lynx_catalog_flash_' . get_current_user_id() );
		echo '<h2>' . esc_html__( 'Hosted catalogs (subscription)', 'lynx-catalog' ) . '</h2>';
		if ( is_array( $flash ) ) {
			printf( '<div class="notice notice-%s"><p>%s</p></div>', esc_attr( $flash[0] ), esc_html( $flash[1] ) );
		}
		echo '<p>' . esc_html__( 'Lynx hosts your catalogs at a stable private address, refreshed every day from your shop. Give the address to your customer\'s procurement system once: it always gets the current catalog. 9 € / month or 90 € / year, 14-day free trial.', 'lynx-catalog' ) . '</p>';
		if ( '' === $service['licence_key'] ) {
			self::form( self::ACTIVATE, __( 'Activate hosted catalogs', 'lynx-catalog' ), '', 'button button-primary' );
			echo '<p class="description">' . esc_html__( 'Activation sends your site address and name to the Lynx gateway (api.lynx-market.cloud).', 'lynx-catalog' ) . '</p>';
			return;
		}
		$boxes = '';
		foreach ( Lynx_Catalog_Export::FORMATS as $key => $format ) {
			$boxes .= sprintf( '<label style="margin-right:1.5em"><input type="checkbox" name="hosted[]" value="%s"%s> %s</label>', esc_attr( $key ), checked( in_array( $key, $service['hosted'], true ), true, false ), esc_html( $format[0] ) );
		}
		self::form( self::HOSTED, __( 'Save and publish', 'lynx-catalog' ), '<p>' . $boxes . '</p>', 'button button-primary' );

		$log = get_option( self::LOG, array() );
		if ( $service['hosted'] ) {
			echo '<table class="widefat striped" style="max-width:60em"><thead><tr><th>' . esc_html__( 'Format', 'lynx-catalog' ) . '</th><th>' . esc_html__( 'Address to give to your customer', 'lynx-catalog' ) . '</th><th>' . esc_html__( 'Last publication', 'lynx-catalog' ) . '</th></tr></thead><tbody>';
			foreach ( $service['hosted'] as $key ) {
				$entry = is_array( $log ) ? ( $log[ $key ] ?? array() ) : array();
				printf(
					'<tr><td>%s</td><td>%s</td><td>%s%s</td></tr>',
					esc_html( Lynx_Catalog_Export::FORMATS[ $key ][0] ),
					empty( $entry['url'] ) ? '—' : '<code>' . esc_html( $entry['url'] ) . '</code>',
					empty( $entry['time'] ) ? '—' : esc_html( wp_date( get_option( 'date_format' ) . ' H:i', (int) $entry['time'] ) . ( empty( $entry['version'] ) ? '' : ' · v' . (int) $entry['version'] ) ),
					empty( $entry['error'] ) ? '' : '<br><strong>' . esc_html( $entry['error'] ) . '</strong>'
				);
			}
			echo '</tbody></table>';
			self::form( self::PUBLISH, __( 'Publish now', 'lynx-catalog' ) );
		}
		$subscribe = self::GATEWAY . '/billing/' . rawurlencode( $service['shop_id'] ) . '/subscribe';
		printf(
			'<p>%s <a class="button button-primary" target="_blank" rel="noopener" href="%s">%s</a> <a class="button" target="_blank" rel="noopener" href="%s">%s</a></p>',
			esc_html__( 'Subscription, paid with PayPal (billing starts at the end of the free trial):', 'lynx-catalog' ),
			esc_url( $subscribe . '?plan=yearly' ),
			esc_html__( 'Yearly: 90 € (2 months free)', 'lynx-catalog' ),
			esc_url( $subscribe ),
			esc_html__( 'Monthly: 9 €', 'lynx-catalog' )
		);
	}
}
