<?php
/**
 * Bale (پیام‌رسان بله) Bot API client.
 *
 * Bale exposes a Telegram-compatible bot API at https://tapi.bale.ai/bot<token>/<method>.
 * Every call returns JSON with an `ok` flag and, on success, a `result` field.
 *
 * @package Modir20_Smart_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Modir20_SC_Bale
 */
class Modir20_SC_Bale {

	const API_BASE = 'https://tapi.bale.ai/bot';

	/**
	 * Decrypted bot token.
	 *
	 * @return string
	 */
	public static function token() {
		$encrypted = (string) Modir20_SC_Settings::get( 'bale', 'token_enc', '' );

		if ( '' === $encrypted ) {
			return '';
		}

		$token = (string) Modir20_SC_Security::decrypt( $encrypted );

		return self::normalize_token( $token );
	}

	/**
	 * Accept tokens pasted in any common shape and reduce them to "123:AA..".
	 *
	 * Handles a full API URL, an accidental "bot" prefix and stray whitespace.
	 *
	 * @param string $raw Pasted value.
	 * @return string
	 */
	public static function normalize_token( $raw ) {
		$token = preg_replace( '/\s+/', '', trim( (string) $raw ) );

		if ( '' === $token ) {
			return '';
		}

		// "https://tapi.bale.ai/bot123:AAA/getMe" or "bot123:AAA".
		if ( preg_match( '#([0-9]{4,}:[A-Za-z0-9_-]+)#', $token, $matches ) ) {
			return $matches[1];
		}

		return $token;
	}

	/**
	 * Is the bale integration switched on?
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		return (bool) Modir20_SC_Settings::get( 'bale', 'enabled', 0 );
	}

	/**
	 * Are token and target chat available?
	 *
	 * @return bool
	 */
	public static function is_configured() {
		$chat = (string) Modir20_SC_Settings::get( 'bale', 'chat_id', '' );

		return '' !== self::token() && '' !== $chat;
	}

	/**
	 * Configured target chat id.
	 *
	 * @return string
	 */
	public static function chat_id() {
		return (string) Modir20_SC_Settings::get( 'bale', 'chat_id', '' );
	}

	/**
	 * Call one Bot API method.
	 *
	 * @param string $method  Method name (sendMessage, getUpdates, …).
	 * @param array  $payload Request body.
	 * @param int    $timeout Timeout seconds.
	 * @return array|WP_Error Decoded `result` field.
	 */
	public static function api( $method, array $payload = array(), $timeout = 20, $explicit_token = null ) {
		$token = is_string( $explicit_token ) && '' !== $explicit_token
			? self::normalize_token( $explicit_token )
			: self::token();

		if ( '' === $token ) {
			return new WP_Error( 'm20sc_bale_no_token', __( 'توکن ربات بله تنظیم نشده است.', 'modir20-smart-chat' ) );
		}

		$url    = self::API_BASE . $token . '/' . rawurlencode( $method );
		$result = self::request( $url, $payload, $timeout );

		if ( is_wp_error( $result ) ) {
			self::record_fail( $result->get_error_message(), $result->get_error_code() );
			return $result;
		}

		self::record_ok();

		return $result;
	}

	/**
	 * Perform one HTTP call, retrying once on network failures or 5xx replies.
	 *
	 * @param string $url     Full API URL.
	 * @param array  $payload Request body.
	 * @param int    $timeout Timeout seconds.
	 * @return array|WP_Error Decoded `result` field.
	 */
	private static function request( $url, array $payload, $timeout ) {
		$response = null;
		$attempt  = 0;

		do {
			$attempt++;

			$response = wp_remote_post(
				$url,
				array(
					'timeout'     => max( 5, min( 40, (int) $timeout ) ),
					'redirection' => 2,
					'headers'     => array(
						'Content-Type' => 'application/json',
						'Accept'       => 'application/json',
					),
					'body'        => wp_json_encode( $payload ),
					'data_format' => 'body',
				)
			);

			if ( is_wp_error( $response ) ) {
				break; // Network level failure: retried by the loop below.
			}

			if ( (int) wp_remote_retrieve_response_code( $response ) < 500 ) {
				break;
			}
		} while ( $attempt < 2 );

		if ( is_wp_error( $response ) ) {
			$code = strtolower( (string) $response->get_error_code() );

			if ( false !== strpos( $code, 'timeout' ) ) {
				return new WP_Error( 'm20sc_bale_timeout', __( 'پیام‌رسان بله در زمان مجاز پاسخ نداد.', 'modir20-smart-chat' ) );
			}

			return new WP_Error( 'm20sc_bale_network', __( 'ارتباط با پیام‌رسان بله برقرار نشد.', 'modir20-smart-chat' ) );
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $body ) ) {
			return new WP_Error(
				'm20sc_bale_body',
				sprintf(
					/* translators: %d: HTTP status. */
					__( 'پاسخ نامعتبر از بله (کد %d).', 'modir20-smart-chat' ),
					$status
				),
				array( 'status' => $status )
			);
		}

		if ( empty( $body['ok'] ) ) {
			$description = isset( $body['description'] ) ? sanitize_text_field( (string) $body['description'] ) : '';
			$data        = array(
				'status'      => $status,
				'description' => $description,
			);

			if ( 401 === $status || 404 === $status || false !== stripos( $description, 'unauthorized' ) ) {
				return new WP_Error(
					'm20sc_bale_token_invalid',
					__( 'توکن ربات بله نامعتبر است. توکن را دوباره از @botfather بگیرید.', 'modir20-smart-chat' ),
					$data
				);
			}

			if ( 409 === $status || false !== stripos( $description, 'conflict' ) ) {
				return new WP_Error(
					'm20sc_bale_conflict',
					__( 'دریافت هم‌زمان با Webhook ممکن نیست؛ پلاگین در حال بازگرداندن حالت کرون است.', 'modir20-smart-chat' ),
					$data
				);
			}

			if ( 429 === $status || false !== stripos( $description, 'too many' ) ) {
				return new WP_Error(
					'm20sc_bale_rate',
					__( 'بله موقتاً محدودیت ارسال اعمال کرده است؛ چند لحظه بعد دوباره تلاش میشود.', 'modir20-smart-chat' ),
					$data
				);
			}

			return new WP_Error(
				'm20sc_bale_error',
				sprintf(
					/* translators: 1: HTTP status, 2: provider description. */
					__( 'بله خطا برگرداند (کد %1$d): %2$s', 'modir20-smart-chat' ),
					$status,
					Modir20_SC_Text::truncate( $description, 160 )
				),
				$data
			);
		}

		return isset( $body['result'] ) ? $body['result'] : array();
	}

	/**
	 * Basic bot information (optionally with an unverified token).
	 *
	 * @param string|null $explicit_token Token to test before saving.
	 * @return array|WP_Error
	 */
	public static function get_me( $explicit_token = null ) {
		return self::api( 'getMe', array(), 15, $explicit_token );
	}

	/**
	 * Validate a candidate token against the provider.
	 *
	 * @param string $candidate Raw token as pasted by the administrator.
	 * @return true|WP_Error True when the token answers getMe.
	 */
	public static function verify_token( $candidate ) {
		$token = self::normalize_token( $candidate );

		if ( '' === $token ) {
			return new WP_Error( 'm20sc_bale_token_empty', __( 'توکن ربات خالی است.', 'modir20-smart-chat' ) );
		}

		if ( ! preg_match( '/^[0-9]{4,}:[A-Za-z0-9_-]+$/', $token ) ) {
			return new WP_Error(
				'm20sc_bale_token_shape',
				__( 'ساختار توکن درست نیست. توکن باید مانند 123456789:AA… باشد (لینک کامل یا پیشوند bot هم پذیرفته میشود).', 'modir20-smart-chat' )
			);
		}

		$result = self::get_me( $token );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return true;
	}

	/**
	 * Send a text message to the configured chat.
	 *
	 * @param string $text  Message text.
	 * @param array  $extra Extra payload (reply_markup, …).
	 * @return array|WP_Error
	 */
	public static function send_message( $text, array $extra = array() ) {
		$chat_id = self::chat_id();

		if ( '' === $chat_id ) {
			return new WP_Error( 'm20sc_bale_no_chat', __( 'شناسه چت بله تنظیم نشده است.', 'modir20-smart-chat' ) );
		}

		$payload = array_merge(
			array(
				'chat_id' => $chat_id,
				'text'    => self::truncate( (string) $text, 3800 ),
			),
			$extra
		);

		return self::api( 'sendMessage', $payload, 20 );
	}

	/**
	 * Send to an explicit chat (used for setup replies).
	 *
	 * @param string $chat_id Chat id.
	 * @param string $text    Text.
	 * @return array|WP_Error
	 */
	public static function send_to( $chat_id, $text ) {
		return self::api(
			'sendMessage',
			array(
				'chat_id' => (string) $chat_id,
				'text'    => self::truncate( (string) $text, 3800 ),
			),
			20
		);
	}

	/**
	 * Fetch updates (long polling or offset based).
	 *
	 * @param int $offset  Last processed update id + 1.
	 * @param int $timeout Long-poll timeout seconds (0 = immediate).
	 * @return array|WP_Error
	 */
	public static function get_updates( $offset = 0, $timeout = 0 ) {
		return self::api(
			'getUpdates',
			array(
				'offset'  => (int) $offset,
				'timeout' => max( 0, min( 30, (int) $timeout ) ),
				'limit'   => 50,
			),
			25
		);
	}

	/**
	 * Register the webhook for this site.
	 *
	 * @param string $url HTTPS endpoint.
	 * @return array|WP_Error
	 */
	public static function set_webhook( $url ) {
		return self::api(
			'setWebhook',
			array(
				'url'             => (string) $url,
				'max_connections' => 1,
			),
			20
		);
	}

	/**
	 * Remove the webhook (returns to polling).
	 *
	 * @return array|WP_Error
	 */
	public static function delete_webhook() {
		return self::api( 'deleteWebhook', array(), 15 );
	}

	/**
	 * Public webhook endpoint for this site.
	 *
	 * @return string
	 */
	public static function webhook_url() {
		$secret = (string) Modir20_SC_Settings::get( 'bale', 'webhook_secret', '' );

		if ( '' === $secret ) {
			return '';
		}

		return rest_url( Modir20_SC_REST::NAMESPACE_V1 . '/bale/' . $secret );
	}

	/**
	 * Current connection health (stored in its own non-autoloaded option).
	 *
	 * @return array{last_ok_at:int,last_error:string,last_error_at:int,fails:int,last_code:string,last_mode:string}
	 */
	public static function health() {
		$stored = (array) get_option( 'm20sc_bale_health', array() );

		return wp_parse_args(
			$stored,
						array(
				'last_ok_at'     => 0,
				'last_error'     => '',
				'last_error_at'  => 0,
				'fails'          => 0,
				'delivery_fails' => 0,
				'last_code'      => '',
				'last_mode'      => '',
			)
		);
	}

	/**
	 * Persist a health patch.
	 *
	 * @param array $patch Values to merge.
	 * @return array Updated health.
	 */
	private static function set_health( array $patch ) {
		$health = array_merge( self::health(), $patch );
		update_option( 'm20sc_bale_health', $health, false );

		return $health;
	}

	/**
	 * Mark the last API interaction as successful.
	 *
	 * @param string $mode cron|webhook|probe|test.
	 * @return void
	 */
	public static function record_ok( $mode = '' ) {
		self::set_health(
			array(
				'last_ok_at' => time(),
				'last_error' => '',
				'fails'      => 0,
				'last_mode'  => $mode ? $mode : self::mode(),
			)
		);

		Modir20_SC_Settings::set( 'bale', 'last_poll_at', current_time( 'mysql', true ) );
		Modir20_SC_Settings::set( 'bale', 'last_error', '' );
	}

	/**
	 * Mark the last API interaction as failed.
	 *
	 * @param string $message Human readable error.
	 * @param string $code    Error code.
	 * @return void
	 */
	public static function record_fail( $message, $code = '' ) {
		$health = self::health();

		self::set_health(
			array(
				'last_error'    => (string) $message,
				'last_error_at' => time(),
				'fails'         => (int) $health['fails'] + 1,
				'last_code'     => (string) $code,
				'last_mode'     => self::mode(),
			)
		);

		Modir20_SC_Settings::set( 'bale', 'last_error', (string) $message );
	}

	/**
	 * Count a provider reported webhook delivery failure.
	 *
	 * Kept separate from `fails`: outbound calls can still succeed while
	 * inbound traffic never reaches the site.
	 *
	 * @param string $message Delivery error from the provider.
	 * @return void
	 */
	public static function record_delivery_fail( $message ) {
		$health = self::health();

		self::set_health(
			array(
				'delivery_fails' => (int) $health['delivery_fails'] + 1,
				'last_error'     => (string) $message,
				'last_error_at'  => time(),
				'last_code'      => 'm20sc_bale_webhook_delivery',
			)
		);

		Modir20_SC_Settings::set( 'bale', 'last_error', (string) $message );
	}

	/**
	 * The provider confirms webhook deliveries are healthy again.
	 *
	 * @return void
	 */
	public static function record_delivery_ok() {
		$health = self::health();

		$patch = array( 'delivery_fails' => 0 );

		if ( 'm20sc_bale_webhook_delivery' === $health['last_code'] ) {
			$patch['last_error'] = '';
			$patch['last_code']  = '';
		}

		self::set_health( $patch );

		if ( isset( $patch['last_error'] ) ) {
			Modir20_SC_Settings::set( 'bale', 'last_error', '' );
		}
	}

	/**
	 * Forget health history (used when a new token is saved).
	 *
	 * @return void
	 */
	public static function reset_health() {
		delete_option( 'm20sc_bale_health' );
		Modir20_SC_Settings::set( 'bale', 'last_error', '' );
	}

	/**
	 * Coarse status used by the admin screen.
	 *
	 * @return string off|ok|stale|down
	 */
	public static function health_status() {
		if ( ! self::is_enabled() ) {
			return 'off';
		}

		if ( ! self::is_configured() ) {
			return 'stale';
		}

		$health = self::health();

		if ( 'm20sc_bale_token_invalid' === $health['last_code'] || (int) $health['delivery_fails'] >= 3 ) {
			return 'down';
		}

		$age = time() - (int) $health['last_ok_at'];

		if ( $health['last_ok_at'] && $age <= 15 * MINUTE_IN_SECONDS ) {
			return 'ok';
		}

		if ( (int) $health['fails'] >= 3 || ( $health['last_ok_at'] && $age > 6 * HOUR_IN_SECONDS ) || ! $health['last_ok_at'] ) {
			return 'down';
		}

		return 'stale';
	}

	/**
	 * Active delivery mode.
	 *
	 * @return string cron|webhook
	 */
	public static function mode() {
		return ( 'webhook' === Modir20_SC_Settings::get( 'bale', 'mode', 'cron' ) ) ? 'webhook' : 'cron';
	}

	/**
	 * Read the webhook currently registered at the provider.
	 *
	 * @return array{url:string,active:bool}|WP_Error
	 */
	public static function get_webhook_info() {
		$result = self::api( 'getWebhookInfo', array(), 15 );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array(
			'url'         => isset( $result['url'] ) ? (string) $result['url'] : '',
			'active'      => ! empty( $result['url'] ),
			'last_error'  => isset( $result['last_error_message'] ) ? (string) $result['last_error_message'] : '',
			'pending'     => isset( $result['pending_update_count'] ) ? (int) $result['pending_update_count'] : 0,
		);
	}

	/**
	 * Fetch updates, self-healing a provider side webhook conflict.
	 *
	 * @param int $offset  Update offset.
	 * @param int $timeout Long-poll timeout.
	 * @return array|WP_Error
	 */
	public static function get_updates_safe( $offset = 0, $timeout = 0 ) {
		$result = self::get_updates( $offset, $timeout );

		if ( is_wp_error( $result ) && 'm20sc_bale_conflict' === $result->get_error_code() ) {
			self::delete_webhook();
			$result = self::get_updates( $offset, $timeout );
		}

		return $result;
	}

	/**
	 * Make the provider side match the configured mode (and the cron event).
	 *
	 * Called on save, from the hourly watchdog and after mode buttons.
	 *
	 * @return array|WP_Error|null
	 */
	public static function sync_mode() {
		Modir20_SC_Cron::sync_bale_poll();

		if ( ! self::is_enabled() ) {
			// Disabled: remove any webhook registered at the provider so Bale
			// stops pushing updates to a site that no longer accepts them.
			if ( self::is_configured() ) {
				$info = self::get_webhook_info();

				if ( ! is_wp_error( $info ) && ! empty( $info['url'] ) ) {
					return self::delete_webhook();
				}
			}

			return null;
		}

		if ( ! self::is_configured() ) {
			return null;
		}

		if ( 'webhook' === self::mode() ) {
			$url  = self::webhook_url();
			$info = self::get_webhook_info();

			if ( is_wp_error( $info ) ) {
				return $info;
			}

			// The provider reports failed deliveries here; that is the only
			// signal that inbound traffic is broken while outbound still works.
			if ( ! empty( $info['last_error'] ) ) {
				self::record_delivery_fail(
					sprintf(
						/* translators: %s: provider delivery error. */
						__( 'تحویل Webhook ناموفق بوده است: %s', 'modir20-smart-chat' ),
						Modir20_SC_Text::truncate( $info['last_error'], 160 )
					)
				);
			} else {
				self::record_delivery_ok();
			}

			if ( $url && $info['url'] !== $url ) {
				return self::set_webhook( $url );
			}

			return null;
		}

		// Cron mode: any registered webhook would kill getUpdates (HTTP 409).
		$info = self::get_webhook_info();

		if ( ! is_wp_error( $info ) && ! empty( $info['url'] ) ) {
			return self::delete_webhook();
		}

		return null;
	}

	/**
	 * Trim text on a character boundary.
	 *
	 * @param string $text  Text.
	 * @param int    $limit Maximum characters.
	 * @return string
	 */
	public static function truncate( $text, $limit ) {
		$text = (string) $text;

		if ( Modir20_SC_Text::strlen( $text, 'UTF-8' ) <= $limit ) {
			return $text;
		}

		return Modir20_SC_Text::substr( $text, 0, max( 1, $limit - 1 ), 'UTF-8' ) . '…';
	}
}
