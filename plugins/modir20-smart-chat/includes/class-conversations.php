<?php
/**
 * Conversation business logic used by both REST and the admin screens.
 *
 * Every conversation is answered by a human; the widget only records messages
 * and polls for replies.
 *
 * @package Modir20_Smart_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Modir20_SC_Conversations
 */
class Modir20_SC_Conversations {

	/**
	 * Start a new conversation with the visitor's first message.
	 *
	 * @param array $input Raw request data.
	 * @return array|WP_Error
	 */
	public static function start( array $input ) {
		if ( ! Modir20_SC_Settings::is_enabled() ) {
			return new WP_Error( 'm20sc_disabled', __( 'گفتگوی زنده در حال حاضر غیرفعال است.', 'modir20-smart-chat' ), array( 'status' => 403 ) );
		}

		$general_max = (int) Modir20_SC_Settings::get( 'general', 'max_message_length', 1500 );
		$max_length  = max( 100, min( 5000, $general_max ) );

		// Honeypot + timing guard (bots fill hidden fields and submit instantly).
		$honeypot = isset( $input['hp'] ) ? trim( (string) $input['hp'] ) : '';
		if ( '' !== $honeypot ) {
			return new WP_Error( 'm20sc_spam', __( 'درخواست نامعتبر است.', 'modir20-smart-chat' ), array( 'status' => 400 ) );
		}

		$elapsed = isset( $input['elapsed'] ) ? (int) $input['elapsed'] : 1000;
		if ( $elapsed > 0 && $elapsed < 400 ) {
			return new WP_Error( 'm20sc_spam', __( 'درخواست نامعتبر است.', 'modir20-smart-chat' ), array( 'status' => 400 ) );
		}

		if ( ! Modir20_SC_Security::is_same_origin() ) {
			return new WP_Error( 'm20sc_origin', __( 'درخواست از مبدأ نامعتبر رد شد.', 'modir20-smart-chat' ), array( 'status' => 403 ) );
		}

		// A visitor that still holds an active thread may never open a second
		// one: the message is appended to the existing conversation instead.
		$existing_id      = isset( $input['existing_id'] ) ? (string) $input['existing_id'] : '';
		$existing_session = isset( $input['existing_session'] ) ? (string) $input['existing_session'] : '';

		if ( '' !== $existing_id && '' !== $existing_session ) {
			$existing = self::authorize( $existing_id, $existing_session );

			if ( ! is_wp_error( $existing ) && ! in_array( (string) $existing->status, array( 'resolved', 'closed' ), true ) ) {
				return self::post_message( $existing_id, $existing_session, isset( $input['message'] ) ? $input['message'] : '' );
			}
		}

		$message = self::sanitize_message( isset( $input['message'] ) ? $input['message'] : '', $max_length );
		if ( is_wp_error( $message ) ) {
			return $message;
		}

		$per_hour = (int) Modir20_SC_Settings::get( 'general', 'rate_conversations_per_hour', 6 );
		if ( ! Modir20_SC_Security::rate_limit( Modir20_SC_Security::ip_bucket( 'conv_hour' ), $per_hour, HOUR_IN_SECONDS ) ) {
			return new WP_Error(
				'm20sc_rate_conversation',
				__( 'تعداد گفتگوهای جدید از این دستگاه زیاد است. لطفاً بعداً تلاش کنید.', 'modir20-smart-chat' ),
				array(
					'status'      => 429,
					'retry_after' => Modir20_SC_Security::retry_after( Modir20_SC_Security::ip_bucket( 'conv_hour' ), HOUR_IN_SECONDS ),
				)
			);
		}

		if ( ! Modir20_SC_Security::rate_limit( Modir20_SC_Security::ip_bucket( 'msg_minute' ), (int) Modir20_SC_Settings::get( 'general', 'rate_messages_per_minute', 8 ), MINUTE_IN_SECONDS ) ) {
			return new WP_Error( 'm20sc_rate_message', __( 'سرعت ارسال پیام زیاد است. کمی صبر کنید.', 'modir20-smart-chat' ), array( 'status' => 429 ) );
		}

		// Repeat detection runs after the request limits so an over-limit
		// request never writes a transient for a unique message.
		if ( Modir20_SC_Security::is_repeated_flood( 'new_' . Modir20_SC_Security::visitor_ip_hash(), $message ) ) {
			return new WP_Error( 'm20sc_flood', __( 'پیام‌های تکراری بیش از حد؛ کمی صبر کنید.', 'modir20-smart-chat' ), array( 'status' => 429 ) );
		}

		$name   = isset( $input['name'] ) ? sanitize_text_field( Modir20_SC_Text::substr( (string) $input['name'], 0, 60 ) ) : '';
		$family = isset( $input['family'] ) ? sanitize_text_field( Modir20_SC_Text::substr( (string) $input['family'], 0, 60 ) ) : '';
		$email  = isset( $input['email'] ) ? sanitize_email( (string) $input['email'] ) : '';
		$phone  = isset( $input['phone'] ) ? self::sanitize_phone( $input['phone'] ) : '';

		// Contact identity is mandatory before a conversation may start.
		if ( '' === $name ) {
			return self::contact_error( 'name', __( 'لطفاً نام خود را وارد کنید.', 'modir20-smart-chat' ) );
		}
		if ( '' === $family ) {
			return self::contact_error( 'family', __( 'لطفاً نام خانوادگی خود را وارد کنید.', 'modir20-smart-chat' ) );
		}
		if ( '' === $email || ! is_email( $email ) ) {
			return self::contact_error( 'email', __( 'لطفاً یک ایمیل معتبر وارد کنید.', 'modir20-smart-chat' ) );
		}
		if ( strlen( preg_replace( '/[^0-9]/', '', $phone ) ) < 8 ) {
			return self::contact_error( 'phone', __( 'لطفاً شماره تماس معتبر وارد کنید.', 'modir20-smart-chat' ) );
		}

		$locale    = Modir20_SC_Text::resolve_locale( isset( $input['locale'] ) ? $input['locale'] : '' );
		$page_url  = isset( $input['page_url'] ) ? esc_url_raw( (string) $input['page_url'] ) : '';
		$page_url  = Modir20_SC_Text::substr( $page_url, 0, 255 );
		$session   = Modir20_SC_Security::random_id( 24 );
		$public_id = Modir20_SC_Security::random_id( 16 );

		$conversation_id = Modir20_SC_DB::insert_conversation(
			array(
				'public_id'     => $public_id,
				'session_hash'  => Modir20_SC_Security::hash_session_key( $session ),
				'visitor_name'  => $name,
				'visitor_family' => $family,
				'visitor_email' => $email,
				'visitor_phone' => $phone,
				'locale'        => $locale,
				'source_url'    => $page_url,
				'user_agent'    => Modir20_SC_Security::visitor_user_agent(),
				'ip_hash'       => Modir20_SC_Security::visitor_ip_hash(),
				'status'        => 'pending',
				'handled_by'    => 'human',
			)
		);

		if ( ! $conversation_id ) {
			return new WP_Error( 'm20sc_insert', __( 'ایجاد گفتگو ممکن نشد. لطفاً دوباره تلاش کنید.', 'modir20-smart-chat' ), array( 'status' => 500 ) );
		}

		Modir20_SC_DB::add_message( $conversation_id, 'visitor', $message );

		$conversation = Modir20_SC_DB::get_conversation( $conversation_id );

		Modir20_SC_Notifications::notify_new_conversation( $conversation );

		/**
		 * Fires after a new conversation and its first message are stored.
		 *
		 * @param object $conversation Conversation row.
		 */
		do_action( 'm20sc_new_conversation', $conversation );

		$payload = self::conversation_payload( Modir20_SC_DB::get_conversation( $conversation_id ), true );

		// The session key is only ever returned to the visitor who created the conversation.
		$payload['session'] = $session;

		return $payload;
	}

	/**
	 * Field specific validation error for the contact gate.
	 *
	 * @param string $field   name|family|email|phone.
	 * @param string $message Human readable message.
	 * @return WP_Error
	 */
	private static function contact_error( $field, $message ) {
		return new WP_Error(
			'm20sc_contact_' . $field,
			$message,
			array(
				'status' => 400,
				'field'  => $field,
			)
		);
	}

	/**
	 * Add a visitor message to an existing conversation.
	 *
	 * @param string $public_id   Public conversation id.
	 * @param string $session_key Visitor session key.
	 * @param string $text        Message text.
	 * @return array|WP_Error
	 */
	public static function post_message( $public_id, $session_key, $text ) {
		$conversation = self::authorize( $public_id, $session_key );
		if ( is_wp_error( $conversation ) ) {
			return $conversation;
		}

		$max_length = max( 100, min( 5000, (int) Modir20_SC_Settings::get( 'general', 'max_message_length', 1500 ) ) );

		$message = self::sanitize_message( $text, $max_length );
		if ( is_wp_error( $message ) ) {
			return $message;
		}

		if ( ! Modir20_SC_Security::is_same_origin() ) {
			return new WP_Error( 'm20sc_origin', __( 'درخواست از مبدأ نامعتبر رد شد.', 'modir20-smart-chat' ), array( 'status' => 403 ) );
		}

		$minute_limit = (int) Modir20_SC_Settings::get( 'general', 'rate_messages_per_minute', 8 );
		if ( ! Modir20_SC_Security::rate_limit( Modir20_SC_Security::ip_bucket( 'msg_minute' ), $minute_limit, MINUTE_IN_SECONDS ) ) {
			return new WP_Error( 'm20sc_rate_message', __( 'سرعت ارسال پیام زیاد است. کمی صبر کنید.', 'modir20-smart-chat' ), array( 'status' => 429 ) );
		}

		if ( ! Modir20_SC_Security::rate_limit( 'conv_' . $conversation->id, 20, 5 * MINUTE_IN_SECONDS ) ) {
			return new WP_Error( 'm20sc_rate_conversation', __( 'تعداد پیام‌های این گفتگو زیاد است. کمی صبر کنید.', 'modir20-smart-chat' ), array( 'status' => 429 ) );
		}

		// Repeat detection runs after the request limits so an over-limit
		// request never writes a transient for a unique message.
		if ( Modir20_SC_Security::is_repeated_flood( $public_id, $message ) ) {
			return new WP_Error( 'm20sc_flood', __( 'پیام‌های تکراری بیش از حد؛ کمی صبر کنید.', 'modir20-smart-chat' ), array( 'status' => 429 ) );
		}

		Modir20_SC_DB::add_message( (int) $conversation->id, 'visitor', $message );

		/**
		 * Fires after a visitor message is stored (not the first one of a thread).
		 *
		 * @param object $conversation Conversation row.
		 * @param string $message      Message text.
		 */
		do_action( 'm20sc_visitor_message', Modir20_SC_DB::get_conversation( (int) $conversation->id ), $message );

		// A visitor message always brings the thread back into the reply queue.
		Modir20_SC_DB::update_conversation(
			(int) $conversation->id,
			array(
				'status'     => 'pending',
				'handled_by' => 'human',
			)
		);

		return self::conversation_payload( Modir20_SC_DB::get_conversation( (int) $conversation->id ), true );
	}

	/**
	 * Fetch new messages for the widget.
	 *
	 * @param string $public_id   Public id.
	 * @param string $session_key Session key.
	 * @param int    $after_id    Last message id the client already has.
	 * @return array|WP_Error
	 */
	public static function get_updates( $public_id, $session_key, $after_id = 0 ) {
		$conversation = self::authorize( $public_id, $session_key );
		if ( is_wp_error( $conversation ) ) {
			return $conversation;
		}

		$rows = Modir20_SC_DB::get_messages(
			(int) $conversation->id,
			array(
				'after_id'     => max( 0, (int) $after_id ),
				'limit'        => 60,
				'order'        => 'ASC',
				'visible_only' => true,
			)
		);

		if ( (int) $conversation->unread_visitor > 0 ) {
			Modir20_SC_DB::mark_read( (int) $conversation->id, false );
		}

		$payload                = self::conversation_payload( Modir20_SC_DB::get_conversation( (int) $conversation->id ), false );
		$payload['messages']    = self::format_messages( $rows );
		$payload['server_time'] = time();

		return $payload;
	}

	/**
	 * Visitor closes the conversation from the widget.
	 *
	 * @param string $public_id   Public id.
	 * @param string $session_key Session key.
	 * @return array|WP_Error
	 */
	public static function close( $public_id, $session_key ) {
		$conversation = self::authorize( $public_id, $session_key );
		if ( is_wp_error( $conversation ) ) {
			return $conversation;
		}

		Modir20_SC_DB::update_conversation( (int) $conversation->id, array( 'status' => 'resolved' ) );

		return array( 'closed' => true );
	}

	/**
	 * Store the visitor satisfaction score for a closed conversation.
	 *
	 * @param string $public_id   Public id.
	 * @param string $session_key Session key.
	 * @param int    $rating      Score 1-5.
	 * @param string $note        Optional comment.
	 * @return array|WP_Error
	 */
	public static function rate( $public_id, $session_key, $rating, $note = '' ) {
		$conversation = self::authorize( $public_id, $session_key );
		if ( is_wp_error( $conversation ) ) {
			return $conversation;
		}

		if ( ! in_array( (string) $conversation->status, array( 'resolved', 'closed' ), true ) ) {
			return new WP_Error( 'm20sc_rating_open', __( 'امتیازدهی پس از بسته‌شدن گفتگو ممکن است.', 'modir20-smart-chat' ), array( 'status' => 409 ) );
		}

		if ( ! Modir20_SC_Security::is_same_origin() ) {
			return new WP_Error( 'm20sc_origin', __( 'درخواست از مبدأ نامعتبر رد شد.', 'modir20-smart-chat' ), array( 'status' => 403 ) );
		}

		$rating = (int) $rating;
		if ( $rating < 1 || $rating > 5 ) {
			return new WP_Error( 'm20sc_rating_value', __( 'امتیاز باید عددی بین ۱ تا ۵ باشد.', 'modir20-smart-chat' ), array( 'status' => 400 ) );
		}

		$note = sanitize_textarea_field( wp_unslash( (string) $note ) );
		$note = Modir20_SC_Text::substr( trim( $note ), 0, 500 );

		if ( ! Modir20_SC_DB::set_rating( (int) $conversation->id, $rating, $note ) ) {
			return new WP_Error( 'm20sc_rating_exists', __( 'امتیاز این گفتگو قبلاً ثبت شده است.', 'modir20-smart-chat' ), array( 'status' => 409 ) );
		}

		return array(
			'ok'     => true,
			'rating' => $rating,
		);
	}

	/**
	 * E-mail a transcript to the address stored on the conversation.
	 *
	 * @param string $public_id   Public id.
	 * @param string $session_key Session key.
	 * @return array|WP_Error
	 */
	public static function send_transcript( $public_id, $session_key ) {
		$conversation = self::authorize( $public_id, $session_key );
		if ( is_wp_error( $conversation ) ) {
			return $conversation;
		}

		if ( ! in_array( (string) $conversation->status, array( 'resolved', 'closed' ), true ) ) {
			return new WP_Error( 'm20sc_transcript_open', __( 'رونوشت فقط پس از بسته‌شدن گفتگو ارسال می‌شود.', 'modir20-smart-chat' ), array( 'status' => 409 ) );
		}

		if ( ! Modir20_SC_Security::is_same_origin() ) {
			return new WP_Error( 'm20sc_origin', __( 'درخواست از مبدأ نامعتبر رد شد.', 'modir20-smart-chat' ), array( 'status' => 403 ) );
		}

		$email = sanitize_email( (string) $conversation->visitor_email );
		if ( ! $email || ! is_email( $email ) ) {
			return new WP_Error( 'm20sc_transcript_email', __( 'ایمیلی برای این گفتگو ثبت نشده است.', 'modir20-smart-chat' ), array( 'status' => 400 ) );
		}

		// The recipient is always the stored address, never a request parameter.
		if ( ! Modir20_SC_Security::rate_limit( 'transcript_' . (int) $conversation->id, 3, HOUR_IN_SECONDS ) ) {
			return new WP_Error( 'm20sc_transcript_rate', __( 'درخواست‌های ارسال رونوشت زیاد است؛ کمی بعد تلاش کنید.', 'modir20-smart-chat' ), array( 'status' => 429 ) );
		}

		if ( ! Modir20_SC_Notifications::send_transcript( $conversation ) ) {
			return new WP_Error( 'm20sc_transcript_failed', __( 'ارسال ایمیل ممکن نشد؛ بعداً دوباره تلاش کنید.', 'modir20-smart-chat' ), array( 'status' => 500 ) );
		}

		Modir20_SC_DB::update_conversation(
			(int) $conversation->id,
			array( 'transcript_sent_at' => current_time( 'mysql', true ) )
		);

		return array(
			'ok'    => true,
			'email' => self::mask_email( $email ),
		);
	}

	/**
	 * Mask an address for the confirmation message (never expose it in full).
	 *
	 * @param string $email E-mail address.
	 * @return string
	 */
	private static function mask_email( $email ) {
		$parts = explode( '@', (string) $email );
		if ( 2 !== count( $parts ) ) {
			return '';
		}

		$name    = $parts[0];
		$visible = function_exists( 'mb_substr' ) ? Modir20_SC_Text::substr( $name, 0, 1 ) : substr( $name, 0, 1 );

		return $visible . str_repeat( '*', 3 ) . '@' . $parts[1];
	}

	/**
	 * Admin reply.
	 *
	 * @param int    $conversation_id Conversation id.
	 * @param string $text            Reply text.
	 * @return true|WP_Error
	 */
	public static function admin_reply( $conversation_id, $text ) {
		$conversation = Modir20_SC_DB::get_conversation( $conversation_id );
		if ( ! $conversation ) {
			return new WP_Error( 'm20sc_missing', __( 'گفتگو یافت نشد.', 'modir20-smart-chat' ) );
		}

		$message = self::sanitize_message( $text, 5000 );
		if ( is_wp_error( $message ) ) {
			return $message;
		}

		$inserted = Modir20_SC_DB::add_message( (int) $conversation_id, 'admin', $message );
		if ( ! $inserted ) {
			return new WP_Error( 'm20sc_message_failed', __( 'ثبت پاسخ ممکن نشد.', 'modir20-smart-chat' ) );
		}

		Modir20_SC_DB::update_conversation(
			(int) $conversation_id,
			array(
				'handled_by' => 'human',
				'status'     => 'open',
			)
		);

		Modir20_SC_DB::mark_read( (int) $conversation_id, true );

		/**
		 * Fires after a human reply is stored.
		 *
		 * @param int    $conversation_id Conversation id.
		 * @param string $message         Reply text.
		 */
		do_action( 'm20sc_admin_reply', (int) $conversation_id, $message );

		return true;
	}

	/**
	 * Change conversation status.
	 *
	 * @param int    $conversation_id Conversation id.
	 * @param string $status          open|pending|resolved|closed.
	 * @return bool
	 */
	public static function set_status( $conversation_id, $status ) {
		if ( ! in_array( $status, array( 'open', 'pending', 'resolved', 'closed' ), true ) ) {
			return false;
		}

		return Modir20_SC_DB::update_conversation( (int) $conversation_id, array( 'status' => $status ) );
	}

	/**
	 * Verify the visitor session key belongs to the conversation.
	 *
	 * @param string $public_id   Public id.
	 * @param string $session_key Session key.
	 * @return object|WP_Error
	 */
	public static function authorize( $public_id, $session_key ) {
		$conversation = Modir20_SC_DB::get_conversation_by_public_id( $public_id );

		if ( ! $conversation ) {
			return new WP_Error( 'm20sc_not_found', __( 'گفتگو یافت نشد.', 'modir20-smart-chat' ), array( 'status' => 404 ) );
		}

		if ( ! Modir20_SC_Security::verify_session_key( $session_key, $conversation->session_hash ) ) {
			return new WP_Error( 'm20sc_forbidden', __( 'دسترسی به این گفتگو مجاز نیست.', 'modir20-smart-chat' ), array( 'status' => 403 ) );
		}

		return $conversation;
	}

	/**
	 * Sanitise a message body.
	 *
	 * @param mixed $text       Raw text.
	 * @param int   $max_length Maximum characters.
	 * @return string|WP_Error
	 */
	public static function sanitize_message( $text, $max_length = 1500 ) {
		$text = is_string( $text ) ? $text : '';
		$text = wp_unslash( $text );
		$text = wp_strip_all_tags( $text );
		$text = Modir20_SC_Text::normalize_display( $text );

		// Collapse blank runs but keep intentional line breaks.
		$text = preg_replace( '/\n{3,}/u', "\n\n", $text );
		$text = trim( (string) $text );

		if ( Modir20_SC_Text::strlen( $text, 'UTF-8' ) < 2 ) {
			return new WP_Error( 'm20sc_message_short', __( 'متن پیام بسیار کوتاه است.', 'modir20-smart-chat' ), array( 'status' => 400 ) );
		}

		$max_length = max( 100, min( 5000, (int) $max_length ) );
		if ( Modir20_SC_Text::strlen( $text, 'UTF-8' ) > $max_length ) {
			return new WP_Error(
				'm20sc_message_long',
				sprintf(
					/* translators: %d: maximum characters. */
					__( 'متن پیام بیش از حد مجاز (%d نویسه) است.', 'modir20-smart-chat' ),
					$max_length
				),
				array( 'status' => 400 )
			);
		}

		return $text;
	}

	/**
	 * Normalise a phone number to digits, +, spaces and dashes.
	 *
	 * @param mixed $phone Raw phone.
	 * @return string
	 */
	public static function sanitize_phone( $phone ) {
		$phone = (string) $phone;
		$phone = Modir20_SC_Text::normalize_display( $phone );
		$phone = preg_replace( '/[^0-9+\- ]/', '', $phone );
		$phone = trim( (string) $phone );

		return Modir20_SC_Text::substr( $phone, 0, 40 );
	}

	/**
	 * Serialise a conversation for the widget.
	 *
	 * @param object|null $conversation  Conversation row.
	 * @param bool        $with_messages Include the full message list.
	 * @return array
	 */
	public static function conversation_payload( $conversation, $with_messages = false ) {
		if ( ! $conversation ) {
			return array();
		}

		$payload = array(
			'id'          => (string) $conversation->public_id,
			'status'      => (string) $conversation->status,
			'handled_by'  => (string) $conversation->handled_by,
			'created_at'  => (int) strtotime( $conversation->created_at . ' UTC' ),
			'last_at'     => (int) ( $conversation->last_message_at ? strtotime( $conversation->last_message_at . ' UTC' ) : strtotime( $conversation->created_at . ' UTC' ) ),
			'unread'      => (int) $conversation->unread_visitor,
			'rating'      => isset( $conversation->rating ) ? (int) $conversation->rating : 0,
			'can_rate'    => in_array( (string) $conversation->status, array( 'resolved', 'closed' ), true ) && empty( $conversation->rating ),
			'server_time' => time(),
		);

		if ( $with_messages ) {
			$rows = Modir20_SC_DB::get_messages(
				(int) $conversation->id,
				array(
					'limit'        => 60,
					'order'        => 'ASC',
					'visible_only' => true,
				)
			);
			$payload['messages'] = self::format_messages( $rows );
		}

		return $payload;
	}

	/**
	 * Serialise message rows for JSON.
	 *
	 * @param array $rows Message rows.
	 * @return array
	 */
	public static function format_messages( array $rows ) {
		$out = array();

		foreach ( $rows as $row ) {
			$timestamp = strtotime( (string) $row->created_at . ' UTC' );

			$out[] = array(
				'id'      => (int) $row->id,
				'role'    => ( 'visitor' === $row->sender ) ? 'visitor' : 'assistant',
				'sender'  => (string) $row->sender,
				'content' => (string) $row->content,
				'ts'      => (int) $timestamp,
				'time'    => $timestamp ? wp_date( get_option( 'time_format' ), $timestamp ) : '',
			);
		}

		return $out;
	}
}
