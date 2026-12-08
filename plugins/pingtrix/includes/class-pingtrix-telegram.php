<?php
/**
 * Telegram Bot API channel.
 *
 * @package Pingtrix
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sends messages with the Telegram Bot API (https://core.telegram.org/bots/api#sendmessage).
 */
class Pingtrix_Telegram {

	const API = 'https://api.telegram.org/bot';

	/** Telegram limit for the message text after entities parsing. */
	const LIMIT = 4096;

	/** Request timeout in seconds. */
	const TIMEOUT = 5;

	/**
	 * Whether the channel is enabled and has credentials.
	 *
	 * @param array $s Settings.
	 * @return bool
	 */
	public static function ready( array $s ) {
		return ! empty( $s['telegram_enabled'] ) && '' !== $s['telegram_token'] && '' !== $s['telegram_chat'];
	}

	/**
	 * Builds the sendMessage request.
	 *
	 * @param array  $s    Settings.
	 * @param string $text Plain message text.
	 * @return array array( url, args ) for wp_remote_post().
	 */
	public static function request( array $s, $text ) {
		$body = array(
			'chat_id'              => $s['telegram_chat'],
			'text'                 => Pingtrix_Message::to_telegram_html( $text, self::LIMIT ),
			'parse_mode'           => 'HTML',
			'link_preview_options' => array( 'is_disabled' => true ),
		);
		$args = array(
			'timeout' => self::TIMEOUT,
			'headers' => array( 'Content-Type' => 'application/json; charset=utf-8' ),
			'body'    => wp_json_encode( $body ),
		);
		/**
		 * Filters the Telegram request arguments.
		 *
		 * @param array $args wp_remote_post() arguments.
		 * @param array $body Request body before JSON encoding.
		 */
		$args = apply_filters( 'pingtrix_telegram_request_args', $args, $body );
		return array( self::API . $s['telegram_token'] . '/sendMessage', $args );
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
		return self::result( wp_remote_post( $url, $args ), $s['telegram_token'] );
	}

	/**
	 * Lists chats from the bot's recent updates (to help find the chat ID).
	 *
	 * @param array $s Settings.
	 * @return array|WP_Error List of array( id, title ).
	 */
	public static function chats( array $s ) {
		if ( '' === $s['telegram_token'] ) {
			return new WP_Error( 'pingtrix_no_token', __( 'Save the bot token first.', 'pingtrix' ) );
		}
		$response = wp_remote_get( self::API . $s['telegram_token'] . '/getUpdates?limit=100', array( 'timeout' => self::TIMEOUT ) );
		$data     = self::result( $response, $s['telegram_token'], true );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$chats = array();
		foreach ( (array) $data as $update ) {
			foreach ( array( 'message', 'channel_post', 'my_chat_member', 'edited_message' ) as $type ) {
				if ( empty( $update[ $type ]['chat']['id'] ) ) {
					continue;
				}
				$chat  = $update[ $type ]['chat'];
				$title = isset( $chat['title'] ) ? $chat['title'] : trim( ( $chat['first_name'] ?? '' ) . ' ' . ( $chat['last_name'] ?? '' ) );
				if ( ! empty( $chat['username'] ) ) {
					$title .= ' (@' . $chat['username'] . ')';
				}
				$chats[ (string) $chat['id'] ] = array(
					'id'    => (string) $chat['id'],
					'title' => trim( $title ) . ' — ' . ( $chat['type'] ?? '' ),
				);
			}
		}
		return array_values( $chats );
	}

	/**
	 * Interprets a Bot API response.
	 *
	 * @param array|WP_Error $response    Response.
	 * @param string         $token       Token (removed from error texts).
	 * @param bool           $want_result Return the "result" field instead of true.
	 * @return mixed|WP_Error
	 */
	private static function result( $response, $token, $want_result = false ) {
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'pingtrix_http', str_replace( $token, '***', $response->get_error_message() ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( 200 === $code && is_array( $data ) && ! empty( $data['ok'] ) ) {
			return $want_result ? ( $data['result'] ?? array() ) : true;
		}
		$text = is_array( $data ) && isset( $data['description'] ) ? (string) $data['description'] : 'HTTP ' . $code;
		return new WP_Error( 'pingtrix_telegram', 'Telegram: ' . str_replace( $token, '***', $text ) );
	}
}
