<?php
/**
 * Bale bridge: forwards conversations to a chat and turns replies into admin answers.
 *
 * Outbound: a new conversation (and, optionally, every visitor message) is sent
 * to the configured chat. The returned message id is stored so a Reply in Bale
 * can be mapped back to the conversation.
 *
 * Inbound: updates arrive by WP-Cron polling or by the signed REST webhook.
 *
 * @package Modir20_Smart_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Modir20_SC_Bale_Bridge
 */
class Modir20_SC_Bale_Bridge {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'm20sc_new_conversation', array( __CLASS__, 'on_new_conversation' ), 10, 1 );
		add_action( 'm20sc_visitor_message', array( __CLASS__, 'on_visitor_message' ), 10, 2 );
	}

	/**
	 * Short reference shown to the operator.
	 *
	 * @param object $conversation Conversation row.
	 * @return string
	 */
	private static function ref( $conversation ) {
		return strtoupper( substr( (string) $conversation->public_id, 0, 8 ) );
	}

	/**
	 * Visitor label for message text.
	 *
	 * @param object $conversation Conversation row.
	 * @return string
	 */
	private static function visitor( $conversation ) {
		$full = trim( ( isset( $conversation->visitor_name ) ? $conversation->visitor_name : '' ) . ' ' . ( isset( $conversation->visitor_family ) ? $conversation->visitor_family : '' ) );

		if ( '' !== $full ) {
			return $full;
		}
		if ( ! empty( $conversation->visitor_phone ) ) {
			return (string) $conversation->visitor_phone;
		}
		return __( 'مهمان ناشناس', 'modir20-smart-chat' );
	}

	/**
	 * Send one forwarded message and remember the mapping.
	 *
	 * @param object $conversation Conversation row.
	 * @param string $text         Message body.
	 * @return void
	 */
	private static function forward( $conversation, $text ) {
		if ( ! $conversation || ! Modir20_SC_Bale::is_configured() ) {
			return;
		}

		$result = Modir20_SC_Bale::send_message( $text );

		if ( is_wp_error( $result ) ) {
			Modir20_SC_Bale::record_fail( $result->get_error_message(), $result->get_error_code() );
			return;
		}

		Modir20_SC_Bale::record_ok( 'outbound' );

		if ( isset( $result['message_id'] ) ) {
			Modir20_SC_DB::add_bale_link(
				(int) $conversation->id,
				Modir20_SC_Bale::chat_id(),
				(string) $result['message_id']
			);
		}
	}

	/**
	 * New conversation notification.
	 *
	 * @param object $conversation Conversation row.
	 * @return void
	 */
	public static function on_new_conversation( $conversation ) {
		if ( ! Modir20_SC_Bale::is_enabled() || ! Modir20_SC_Bale::is_configured() ) {
			return;
		}

		if ( ! Modir20_SC_Settings::get( 'bale', 'notify_new', 1 ) || ! $conversation ) {
			return;
		}

		$messages = Modir20_SC_DB::get_messages(
			(int) $conversation->id,
			array(
				'limit' => 1,
				'order' => 'ASC',
			)
		);

		$first = isset( $messages[0] ) ? (string) $messages[0]->content : '';

		$lines = array(
			'🗨 گفتگوی جدید — #' . self::ref( $conversation ),
			'',
			'👤 ' . self::visitor( $conversation ),
		);

		if ( ! empty( $conversation->visitor_email ) ) {
			$lines[] = '📧 ' . $conversation->visitor_email;
		}
		if ( ! empty( $conversation->visitor_phone ) ) {
			$lines[] = '📱 ' . $conversation->visitor_phone;
		}
		if ( ! empty( $conversation->source_url ) ) {
			$lines[] = '🔗 ' . $conversation->source_url;
		}

		$lines[] = '';
		$lines[] = '💬 ' . Modir20_SC_Bale::truncate( $first, 1200 );
		$lines[] = '';
		$lines[] = '↩️ برای پاسخ، روی همین پیام Reply بزنید.';

		self::forward( $conversation, implode( "\n", $lines ) );
	}

	/**
	 * Every visitor message (except the first one, already forwarded).
	 *
	 * @param object $conversation Conversation row.
	 * @param string $message      Message text.
	 * @return void
	 */
	public static function on_visitor_message( $conversation, $message ) {
		if ( ! Modir20_SC_Bale::is_enabled() || ! Modir20_SC_Bale::is_configured() ) {
			return;
		}

		if ( ! Modir20_SC_Settings::get( 'bale', 'notify_every', 1 ) || ! $conversation ) {
			return;
		}

		$lines = array(
			'💬 #' . self::ref( $conversation ) . ' — ' . self::visitor( $conversation ),
			'',
			Modir20_SC_Bale::truncate( (string) $message, 1500 ),
			'',
			'↩️ برای پاسخ، روی همین پیام Reply بزنید.',
		);

		self::forward( $conversation, implode( "\n", $lines ) );
	}

	/**
	 * Poll Bale for updates (WP-Cron, once a minute).
	 *
	 * @return void
	 */
	public static function poll() {
		if ( ! Modir20_SC_Bale::is_enabled() || ! Modir20_SC_Bale::is_configured() ) {
			return;
		}

		if ( 'cron' !== (string) Modir20_SC_Settings::get( 'bale', 'mode', 'cron' ) ) {
			return;
		}

		// Overlap guard: a slow tick must never run next to the following one.
		if ( get_transient( 'm20sc_bale_poll_lock' ) ) {
			return;
		}

		set_transient( 'm20sc_bale_poll_lock', 1, MINUTE_IN_SECONDS );

		$offset  = (int) Modir20_SC_Settings::get( 'bale', 'poll_offset', 0 );
		$updates = Modir20_SC_Bale::get_updates_safe( $offset, 0 );

		if ( is_wp_error( $updates ) ) {
			Modir20_SC_Bale::record_fail( $updates->get_error_message(), $updates->get_error_code() );
			delete_transient( 'm20sc_bale_poll_lock' );
			return;
		}

		$max = $offset;

		foreach ( (array) $updates as $update ) {
			if ( is_array( $update ) && isset( $update['update_id'] ) ) {
				$max = max( $max, (int) $update['update_id'] + 1 );
			}
			self::handle_update( $update );
		}

		Modir20_SC_Settings::set( 'bale', 'poll_offset', $max );
		Modir20_SC_Bale::record_ok( 'cron' );
		delete_transient( 'm20sc_bale_poll_lock' );
	}

	/**
	 * Hourly watchdog: keep the provider side aligned with the chosen mode,
	 * probe a silent connection and fall back to cron when webhooks keep failing.
	 *
	 * @return void
	 */
	public static function watchdog() {
		if ( ! Modir20_SC_Bale::is_enabled() || ! Modir20_SC_Bale::is_configured() ) {
			return;
		}

		$sync = Modir20_SC_Bale::sync_mode();

		if ( is_wp_error( $sync ) ) {
			Modir20_SC_Bale::record_fail( $sync->get_error_message(), $sync->get_error_code() );
		}

		$health = Modir20_SC_Bale::health();
		$age    = time() - (int) $health['last_ok_at'];

		if ( ! $health['last_ok_at'] || $age > 10 * MINUTE_IN_SECONDS ) {
			$probe = Modir20_SC_Bale::get_me();

			if ( is_wp_error( $probe ) ) {
				Modir20_SC_Bale::record_fail( $probe->get_error_message(), $probe->get_error_code() );
			} else {
				Modir20_SC_Bale::record_ok( 'probe' );
			}
		}

		// Re-read: the probe above may have added a failure.
		$health = Modir20_SC_Bale::health();

		// Webhook mode with three straight delivery failures: fall back to polling
		// automatically so the administrator never loses incoming messages.
		if ( 'webhook' === Modir20_SC_Bale::mode() && (int) $health['delivery_fails'] >= 3 ) {
			Modir20_SC_Settings::set( 'bale', 'mode', 'cron' );
			Modir20_SC_Bale::sync_mode();

			set_transient(
				'm20sc_bale_notice',
				__( 'اتصال Webhook چند بار ناموفق بود؛ پلاگین خودکار به حالت دریافت با WP-Cron برگشت تا پیامها قطع نشوند.', 'modir20-smart-chat' ),
				6 * HOUR_IN_SECONDS
			);
		}
	}

	/**
	 * Signed REST webhook used when mode is "webhook".
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error
	 */
	public static function rest_webhook( $request ) {
		// A disabled integration accepts nothing: no update is processed and the
		// bot never answers, even if the provider still posts to this URL.
		if ( ! Modir20_SC_Bale::is_enabled() ) {
			return new WP_Error( 'm20sc_bale_disabled', __( 'اتصال پیام‌رسان غیرفعال است.', 'modir20-smart-chat' ), array( 'status' => 403 ) );
		}

		$secret = (string) Modir20_SC_Settings::get( 'bale', 'webhook_secret', '' );
		$given  = (string) $request->get_param( 'secret' );

		if ( '' === $secret || ! hash_equals( $secret, $given ) ) {
			return new WP_Error( 'm20sc_bale_forbidden', __( 'مسیر دریافت بله نامعتبر است.', 'modir20-smart-chat' ), array( 'status' => 403 ) );
		}

		$payload = $request->get_json_params();

		if ( ! is_array( $payload ) ) {
			$payload = $request->get_params();
		}

		if ( is_array( $payload ) && ! empty( $payload ) ) {
			self::handle_update( $payload );
			Modir20_SC_Bale::record_ok( 'webhook' );
		}

		return array( 'ok' => true );
	}

	/**
	 * Process one Bale update.
	 *
	 * @param mixed $update Update payload.
	 * @return void
	 */
	public static function handle_update( $update ) {
		if ( ! Modir20_SC_Bale::is_enabled() ) {
			return;
		}

		if ( ! is_array( $update ) || ! isset( $update['message'] ) || ! is_array( $update['message'] ) ) {
			return;
		}

		$message = $update['message'];
		$chat_id = isset( $message['chat']['id'] ) ? (string) $message['chat']['id'] : '';

		if ( '' === $chat_id ) {
			return;
		}

		$text     = isset( $message['text'] ) ? trim( (string) $message['text'] ) : '';
		$is_start = ( 0 === strpos( $text, '/start' ) ) || ( 0 === strpos( $text, '/chatid' ) );

		// Before (or instead of) a configured chat, only answer /start so the
		// administrator can discover the chat id. No conversation data is sent.
		if ( ! Modir20_SC_Bale::is_configured() || $chat_id !== Modir20_SC_Bale::chat_id() ) {
			if ( $is_start ) {
				Modir20_SC_Bale::send_to(
					$chat_id,
					"شناسه این چت:\n" . $chat_id . "\n\nاین شناسه را در تنظیمات «پیام‌رسان بله» وارد کنید تا گفتگوها همین‌جا ارسال شوند."
				);
			}
			return;
		}

		if ( ! self::authorized( $message ) ) {
			return;
		}

		// 1) Reply to a forwarded message.
		if ( isset( $message['reply_to_message']['message_id'] ) ) {
			$target_id       = (string) $message['reply_to_message']['message_id'];
			$conversation_id = Modir20_SC_DB::get_bale_conversation( $chat_id, $target_id );

			if ( ! $conversation_id ) {
				Modir20_SC_Bale::send_to( $chat_id, '⚠️ این پیام به گفتگویی متصل نیست (شاید گفتگو حذف شده است).' );
				return;
			}

			if ( '' === $text ) {
				Modir20_SC_Bale::send_to( $chat_id, '⚠️ فقط متن پشتیبانی می‌شود.' );
				return;
			}

			self::deliver( $chat_id, $conversation_id, $text );
			return;
		}

		// 2) Explicit command: /reply A1B2C3D4 متن پاسخ
		if ( preg_match( '/^\/reply\s+([A-Fa-f0-9]{6,32})\s+([\s\S]+)$/u', $text, $matches ) ) {
			$conversation = Modir20_SC_DB::find_conversation_by_prefix( strtolower( $matches[1] ) );

			if ( ! $conversation ) {
				Modir20_SC_Bale::send_to( $chat_id, '⚠️ گفتگویی با این شناسه پیدا نشد.' );
				return;
			}

			self::deliver( $chat_id, (int) $conversation->id, trim( $matches[2] ) );
			return;
		}

		if ( 0 === strpos( $text, '/chatid' ) ) {
			Modir20_SC_Bale::send_to( $chat_id, "شناسه این چت:\n" . $chat_id );
			return;
		}

		if ( $is_start ) {
			self::send_help( $chat_id );
			return;
		}

		if ( 0 === strpos( $text, '/help' ) ) {
			self::send_help( $chat_id );
			return;
		}
	}

	/**
	 * Store the reply and confirm it in Bale.
	 *
	 * @param string $chat_id         Chat id.
	 * @param int    $conversation_id Conversation id.
	 * @param string $text            Reply text.
	 * @return void
	 */
	private static function deliver( $chat_id, $conversation_id, $text ) {
		$result = Modir20_SC_Conversations::admin_reply( $conversation_id, $text );

		if ( is_wp_error( $result ) ) {
			Modir20_SC_Bale::send_to( $chat_id, '⚠️ پاسخ ثبت نشد: ' . $result->get_error_message() );
			return;
		}

		Modir20_SC_Bale::send_to( $chat_id, '✅ پاسخ در ویجت بازدیدکننده ثبت شد.' );
	}

	/**
	 * Short usage instructions.
	 *
	 * @param string $chat_id Chat id.
	 * @return void
	 */
	private static function send_help( $chat_id ) {
		$lines = array(
			'🤖 ربات پشتیبانی Modir20 Smart Chat',
			'',
			'• روی پیام ارسال‌شده Reply بزنید تا پاسخ برای بازدیدکننده ثبت شود.',
			'• یا بنویسید: /reply شناسه متن',
			'• /chatid — نمایش شناسه این چت',
			'',
			'وضعیت: ' . ( Modir20_SC_Bale::is_configured() ? 'متصل ✅' : 'تنظیم‌نشده ⚠️' ),
		);

		Modir20_SC_Bale::send_to( $chat_id, implode( "\n", $lines ) );
	}

	/**
	 * Is this sender allowed to answer?
	 *
	 * An empty allow-list means every member of the configured chat may reply.
	 *
	 * @param array $message Bale message.
	 * @return bool
	 */
	private static function authorized( $message ) {
		$allowed = (string) Modir20_SC_Settings::get( 'bale', 'allowed_users', '' );

		if ( '' === trim( $allowed ) ) {
			return true;
		}

		$ids   = preg_split( '/[\s,;]+/', $allowed );
		$from  = isset( $message['from']['id'] ) ? (string) $message['from']['id'] : '';
		$value = array_map( 'strval', array_filter( (array) $ids ) );

		return '' !== $from && in_array( $from, $value, true );
	}
}
