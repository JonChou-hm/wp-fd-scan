<?php
/**
 * MAX Bot API channel.
 *
 * Kept separate from the Telegram channel on purpose: MAX is a young platform and its API
 * may change. Based on the official schema https://github.com/max-messenger/api-schema
 * (documentation: https://dev.max.ru/docs-api):
 * - base URL https://platform-api2.max.ru (platform-api.max.ru is deprecated);
 * - the token is sent in the "Authorization: <token>" header (query parameters are no longer supported);
 * - POST /messages?chat_id=… or ?user_id=… with a JSON NewMessageBody, text up to 4000 characters.
 *
 * @package Pingtrix
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sends messages with the MAX Bot API.
 */
class Pingtrix_Max {

	const API = 'https://platform-api2.max.ru';

	/** Maximum text length of NewMessageBody. */
	const LIMIT = 4000;

	/** Request timeout in seconds. */
	const TIMEOUT = 5;

	/**
	 * Whether the channel is enabled and has credentials.
	 *
	 * @param array $s Settings.
	 * @return bool
	 */
	public static function ready( array $s ) {
		return ! empty( $s['max_enabled'] ) && '' !== $s['max_token'] && '' !== $s['max_recipient'];
	}

	/**
	 * Builds the POST /messages request. Text is sent as plain text (no markup), so nothing
	 * in user data can be interpreted as formatting.
	 *
	 * @param array  $s    Settings.
	 * @param string $text Plain message text.
	 * @return array array( url, args ) for wp_remote_post().
	 */
	public static function request( array $s, $text ) {
		$param = 'user' === $s['max_target'] ? 'user_id' : 'chat_id';
		$url   = self::API . '/messages?' . $param . '=' . rawurlencode( $s['max_recipient'] ) . '&disable_link_preview=true';
		$body  = array(
			'text'   => Pingtrix_Message::cut( $text, self::LIMIT ),
			'notify' => true,
		);
		$args  = array(
			'timeout' => self::TIMEOUT,
			'headers' => array(
				'Authorization' => $s['max_token'],
				'Content-Type'  => 'application/json; charset=utf-8',
			),
			'body'    => wp_json_encode( $body ),
		);
		/**
		 * Filters the MAX request arguments (for example, to set "sslcertificates" to a CA bundle
		 * that includes the Russian Trusted Root CA).
		 *
		 * @param array $args wp_remote_post() arguments.
		 * @param array $body Request body before JSON encoding.
		 */
		$args = apply_filters( 'pingtrix_max_request_args', $args, $body );
		return array( $url, $args );
	}

	/**
	 * Sends a message.
	 *
	 * @param array  $s    Settings.
	 * @param string $text Plain message text.
	 * @return true|WP_Error
	 */
	public static function send( array $s, $text ) {
		list( $url, $args ) = self::request( $s, $text );

		$data = self::result( wp_remote_post( $url, $args ), $s['max_token'] );
		return is_wp_error( $data ) ? $data : true;
	}

	/**
	 * Lists chats and users from the bot's recent updates (to help find the ID).
	 * Note: it fails when the bot has a webhook subscription, because MAX allows only one way.
	 *
	 * @param array $s Settings.
	 * @return array|WP_Error List of array( id, title, target ).
	 */
	public static function chats( array $s ) {
		if ( '' === $s['max_token'] ) {
			return new WP_Error( 'pingtrix_no_token', __( 'Save the bot token first.', 'pingtrix' ) );
		}
		$args = apply_filters(
			'pingtrix_max_request_args',
			array(
				'timeout' => self::TIMEOUT,
				'headers' => array( 'Authorization' => $s['max_token'] ),
			),
			array()
		);
		$data = self::result( wp_remote_get( self::API . '/updates?limit=100&timeout=0&types=message_created,bot_started,bot_added', $args ), $s['max_token'] );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$found = array();
		$add   = static function ( $target, $id, $title ) use ( &$found ) {
			if ( '' !== (string) $id ) {
				$found[ $target . $id ] = array(
					'id'     => (string) $id,
					'title'  => trim( (string) $title ),
					'target' => $target,
				);
			}
		};
		foreach ( (array) ( $data['updates'] ?? array() ) as $update ) {
			if ( isset( $update['message']['recipient'] ) ) {
				$recipient = $update['message']['recipient'];
				$sender    = $update['message']['sender'] ?? array();
				$name      = $sender['name'] ?? trim( ( $sender['first_name'] ?? '' ) . ' ' . ( $sender['last_name'] ?? '' ) );
				$type      = $recipient['chat_type'] ?? '';
				$add( 'chat', $recipient['chat_id'] ?? '', ( 'dialog' === $type ? $name : __( 'Group chat or channel', 'pingtrix' ) ) . ' — ' . $type );
				if ( 'dialog' === $type && isset( $sender['user_id'] ) ) {
					$add( 'user', $sender['user_id'], $name );
				}
			} elseif ( isset( $update['chat_id'] ) ) {
				$user = $update['user'] ?? array();
				$add( 'chat', $update['chat_id'], ( $user['name'] ?? '' ) . ' — ' . ( $update['update_type'] ?? '' ) );
				if ( 'bot_started' === ( $update['update_type'] ?? '' ) && isset( $user['user_id'] ) ) {
					$add( 'user', $user['user_id'], $user['name'] ?? '' );
				}
			}
		}
		return array_values( $found );
	}

	/**
	 * Interprets a MAX API response.
	 *
	 * @param array|WP_Error $response Response.
	 * @param string         $token    Token (removed from error texts).
	 * @return array|WP_Error Decoded body.
	 */
	private static function result( $response, $token ) {
		if ( is_wp_error( $response ) ) {
			$message = str_replace( $token, '***', $response->get_error_message() );
			if ( false !== stripos( $message, 'ssl' ) || false !== strpos( $message, 'cURL error 60' ) ) {
				$message .= ' ' . __( 'The server does not trust the MAX certificate: install the Russian Trusted Root CA on the server or set a CA bundle with the pingtrix_max_request_args filter.', 'pingtrix' );
			}
			return new WP_Error( 'pingtrix_http', $message );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( 200 === $code && is_array( $data ) ) {
			return $data;
		}
		$text = is_array( $data ) && isset( $data['message'] ) ? (string) $data['message'] : 'HTTP ' . $code;
		if ( is_array( $data ) && isset( $data['code'] ) ) {
			$text = $data['code'] . ': ' . $text;
		}
		return new WP_Error( 'pingtrix_max', 'MAX: ' . str_replace( $token, '***', $text ) );
	}
}
