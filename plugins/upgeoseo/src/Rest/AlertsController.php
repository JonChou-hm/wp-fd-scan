<?php
/**
 * REST routes for Pro alert channels.
 *
 * @package UPGeoSEO
 */

namespace UPGeoSEO\Rest;

use UPGeoSEO\Google\Api;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Routes under upgeoseo/v1/alerts. Channels live on UPGeoSEO: the plugin passes a target through once and keeps
 * nothing, and the backend shows targets back only as hints. Each route requires manage_options.
 */
final class AlertsController {

	/**
	 * Channel types.
	 */
	const TYPES = array( 'email', 'slack', 'telegram' );

	/**
	 * Registers the routes. Runs on rest_api_init.
	 */
	public static function register(): void {
		$permission = array( GoogleController::class, 'can_manage' );
		register_rest_route(
			GoogleController::NAMESPACE,
			'/alerts',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'index' ),
				'permission_callback' => $permission,
			)
		);
		register_rest_route(
			GoogleController::NAMESPACE,
			'/alerts/channels',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'add' ),
				'permission_callback' => $permission,
				'args'                => array(
					'type'   => array(
						'type'     => 'string',
						'enum'     => self::TYPES,
						'required' => true,
					),
					'target' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);
		register_rest_route(
			GoogleController::NAMESPACE,
			'/alerts/channels/(?P<id>[A-Za-z0-9_-]{1,64})',
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => array( self::class, 'delete' ),
				'permission_callback' => $permission,
			)
		);
		register_rest_route(
			GoogleController::NAMESPACE,
			'/alerts/test',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'test' ),
				'permission_callback' => $permission,
			)
		);
	}

	/**
	 * The channels and the events they report.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function index() {
		$result = Api::alerts();
		if ( is_wp_error( $result ) ) {
			return self::error( $result );
		}
		$channels = array();
		foreach ( (array) ( $result['body']['channels'] ?? array() ) as $channel ) {
			$channel = is_array( $channel ) ? self::channel( $channel ) : null;
			if ( null !== $channel ) {
				$channels[] = $channel;
			}
		}
		return new WP_REST_Response(
			array(
				'channels' => $channels,
				'events'   => array_values( array_map( 'sanitize_key', array_filter( (array) ( $result['body']['events'] ?? array() ), 'is_string' ) ) ),
			)
		);
	}

	/**
	 * Adds a channel. Telegram answers with the bot link to open.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function add( WP_REST_Request $request ) {
		$type   = (string) $request->get_param( 'type' );
		$target = trim( (string) $request->get_param( 'target' ) );
		if ( 'email' === $type ) {
			$target = sanitize_email( $target );
		} elseif ( 'slack' === $type ) {
			$target = esc_url_raw( $target, array( 'https' ) );
		}
		if ( 'telegram' !== $type && '' === $target ) {
			return new WP_Error( 'upgeoseo_api_invalid_target', __( 'Enter an email address or a Slack incoming-webhook URL.', 'upgeoseo' ), array( 'status' => 422 ) );
		}
		$result = Api::add_alert_channel( $type, $target );
		if ( is_wp_error( $result ) ) {
			return self::error( $result );
		}
		$body    = $result['body'];
		$channel = isset( $body['channel'] ) && is_array( $body['channel'] ) ? self::channel( $body['channel'] ) : self::channel( $body );
		$connect = isset( $body['connect_url'] ) && is_string( $body['connect_url'] ) && 0 === strpos( $body['connect_url'], 'https://t.me/' )
			? esc_url_raw( $body['connect_url'] )
			: '';
		return new WP_REST_Response(
			array(
				'channel'     => $channel,
				'connect_url' => $connect,
			),
			201
		);
	}

	/**
	 * Removes a channel.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete( WP_REST_Request $request ) {
		$result = Api::delete_alert_channel( (string) $request->get_param( 'id' ) );
		return is_wp_error( $result ) ? self::error( $result ) : new WP_REST_Response( array( 'deleted' => true ) );
	}

	/**
	 * Sends a test message to every active channel.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function test() {
		$result = Api::test_alerts();
		return is_wp_error( $result ) ? self::error( $result ) : new WP_REST_Response( array( 'sent' => true ), 202 );
	}

	/**
	 * A channel as the screen shows it, or null when malformed.
	 *
	 * @param array<string, mixed> $channel Channel from the backend.
	 * @return array<string, string>|null
	 */
	private static function channel( array $channel ): ?array {
		if ( empty( $channel['id'] ) || ! is_scalar( $channel['id'] ) || ! in_array( $channel['type'] ?? '', self::TYPES, true ) ) {
			return null;
		}
		return array(
			'id'               => sanitize_text_field( (string) $channel['id'] ),
			'type'             => (string) $channel['type'],
			'target_hint'      => isset( $channel['target_hint'] ) && is_string( $channel['target_hint'] ) ? sanitize_text_field( $channel['target_hint'] ) : '',
			'status'           => in_array( $channel['status'] ?? '', array( 'pending_confirm', 'active', 'failing' ), true ) ? (string) $channel['status'] : 'pending_confirm',
			'last_delivery_at' => isset( $channel['last_delivery_at'] ) && is_string( $channel['last_delivery_at'] ) ? sanitize_text_field( $channel['last_delivery_at'] ) : '',
		);
	}

	/**
	 * An API error as a REST error, with the backend's status and details.
	 *
	 * @param WP_Error $error Error from Api.
	 */
	private static function error( WP_Error $error ): WP_Error {
		$status = Api::error_status( $error );
		return new WP_Error(
			$error->get_error_code(),
			$error->get_error_message(),
			array(
				'status'  => $status >= 400 && $status < 600 ? $status : 502,
				'details' => Api::error_details( $error ),
			)
		);
	}
}
