<?php
/**
 * Where the solution25 gateway lives, and the calls the plugin makes to it.
 *
 * @package Solution25\AiConnector
 */

namespace Solution25\AiConnector;

defined( 'ABSPATH' ) || exit;

/**
 * Gateway address and its plugin API.
 *
 * Shop keys are only ever sent to this one address. It is not a setting on
 * the admin page on purpose: only a developer can change it, with the
 * S25_AIC_GATEWAY_URL constant (for example in wp-config.php). The constant
 * is used only when it is an https address; otherwise the live gateway is used.
 *
 * Redirects are never followed, so a key cannot be sent anywhere else.
 */
final class Gateway {

	/**
	 * The live gateway.
	 */
	public const DEFAULT_URL = 'https://mcp.solution25.com';

	/**
	 * Path of the WooCommerce MCP endpoint that AI assistants connect to.
	 */
	public const MCP_PATH = '/woocommerce';

	private const TIMEOUT_SECONDS = 15;

	private const UNINSTALL_TIMEOUT_SECONDS = 5;

	private const MAX_ANSWER_BYTES = 65536;

	/**
	 * Returns the gateway address without a trailing slash.
	 */
	public static function url(): string {
		if ( defined( 'S25_AIC_GATEWAY_URL' ) && is_string( S25_AIC_GATEWAY_URL ) && 'https' === strtolower( (string) wp_parse_url( S25_AIC_GATEWAY_URL, PHP_URL_SCHEME ) ) ) {
			return untrailingslashit( S25_AIC_GATEWAY_URL );
		}

		return self::DEFAULT_URL;
	}

	/**
	 * The address merchants add as a connector in their AI assistant.
	 */
	public static function mcp_url(): string {
		return self::url() . self::MCP_PATH;
	}

	/**
	 * Whether a developer pointed the plugin at another gateway.
	 */
	public static function is_overridden(): bool {
		return self::DEFAULT_URL !== self::url();
	}

	/**
	 * Asks what the AI assistant behind a code wants. Leaves the code valid.
	 *
	 * @param string $code Normalised connection code.
	 * @return Gateway_Answer|\WP_Error
	 */
	public static function request_pairing( string $code ) {
		return self::post( '/api/v1/pairing/request', array( 'code' => $code ) );
	}

	/**
	 * Connects the shop with the code, its key and what was granted.
	 *
	 * @param array<string, mixed> $pairing Code, shop, credentials, accessLevel and permissions.
	 * @return Gateway_Answer|\WP_Error
	 */
	public static function complete_pairing( array $pairing ) {
		return self::post( '/api/v1/pairing/complete', $pairing );
	}

	/**
	 * Tells the gateway what the assistant may do now.
	 *
	 * @param string       $connection_id Gateway connection id.
	 * @param string       $secret        Connection secret.
	 * @param string       $access_level  read or read_write.
	 * @param list<string> $permissions   Granted keys.
	 * @return Gateway_Answer|\WP_Error
	 */
	public static function change_permissions( string $connection_id, string $secret, string $access_level, array $permissions ) {
		return self::post(
			'/api/v1/connections/' . rawurlencode( $connection_id ) . '/permissions',
			array(
				'accessLevel' => $access_level,
				'permissions' => $permissions,
			),
			$secret
		);
	}

	/**
	 * Ends a connection at the gateway, which drops the assistant's tokens.
	 *
	 * @param string $connection_id Gateway connection id.
	 * @param string $secret        Connection secret.
	 * @param bool   $uninstalling  Whether the plugin is being deleted, which waits less.
	 * @return Gateway_Answer|\WP_Error
	 */
	public static function disconnect( string $connection_id, string $secret, bool $uninstalling = false ) {
		return self::post(
			'/api/v1/connections/' . rawurlencode( $connection_id ) . '/disconnect',
			array(),
			$secret,
			$uninstalling ? self::UNINSTALL_TIMEOUT_SECONDS : self::TIMEOUT_SECONDS
		);
	}

	/**
	 * Sends JSON to the gateway.
	 *
	 * @param string               $path    Path below the gateway address.
	 * @param array<string, mixed> $body    JSON body.
	 * @param string               $secret  Connection secret, for the connection calls.
	 * @param int                  $timeout Seconds to wait.
	 * @return Gateway_Answer|\WP_Error
	 */
	private static function post( string $path, array $body, string $secret = '', int $timeout = self::TIMEOUT_SECONDS ) {
		$headers = array(
			'Content-Type' => 'application/json',
			'Accept'       => 'application/json',
		);
		if ( '' !== $secret ) {
			$headers['Authorization'] = 'Bearer ' . $secret;
		}

		$response = wp_remote_post(
			self::url() . $path,
			array(
				'timeout'             => $timeout,
				'redirection'         => 0,
				'limit_response_size' => self::MAX_ANSWER_BYTES,
				'headers'             => $headers,
				'body'                => (string) wp_json_encode( (object) $body ),
				'user-agent'          => 'solution25-AI-Connector/' . ( defined( 'S25_AIC_VERSION' ) ? S25_AIC_VERSION : '' ) . ' WordPress/' . get_bloginfo( 'version' ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$decoded = json_decode( wp_remote_retrieve_body( $response ), true );

		return new Gateway_Answer( (int) wp_remote_retrieve_response_code( $response ), is_array( $decoded ) ? $decoded : array() );
	}
}
