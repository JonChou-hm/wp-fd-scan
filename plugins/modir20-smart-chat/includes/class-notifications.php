<?php
/**
 * E-mail notifications (new conversation + unanswered reminder).
 *
 * @package Modir20_Smart_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Modir20_SC_Notifications
 */
class Modir20_SC_Notifications {

	/**
	 * Recipients from settings, falling back to the site admin e-mail.
	 *
	 * @return array
	 */
	public static function recipients() {
		$raw   = (string) Modir20_SC_Settings::get( 'email', 'recipients', '' );
		$list  = array();
		$parts = preg_split( '/[,;\s]+/', $raw );

		foreach ( (array) $parts as $part ) {
			$email = sanitize_email( trim( $part ) );
			if ( $email && is_email( $email ) && ! in_array( $email, $list, true ) ) {
				$list[] = $email;
			}
		}

		if ( empty( $list ) ) {
			$admin_email = sanitize_email( get_option( 'admin_email' ) );
			if ( $admin_email && is_email( $admin_email ) ) {
				$list[] = $admin_email;
			}
		}

		/**
		 * Filter the notification recipients.
		 *
		 * @param array $list E-mail addresses.
		 */
		return array_values( array_unique( (array) apply_filters( 'm20sc_notification_recipients', $list ) ) );
	}

	/**
	 * Send the "new conversation" e-mail exactly once per conversation.
	 *
	 * @param object $conversation Conversation row.
	 * @return bool
	 */
	public static function notify_new_conversation( $conversation ) {
		if ( ! $conversation ) {
			return false;
		}

		if ( ! Modir20_SC_Settings::get( 'email', 'enabled', 1 ) ) {
			return false;
		}

		$conversation_id = (int) $conversation->id;

		// Atomic claim prevents duplicates when two requests race.
		if ( ! Modir20_SC_DB::claim_timestamp( $conversation_id, 'notified_at' ) ) {
			return false;
		}

		$recipients = self::recipients();
		if ( empty( $recipients ) ) {
			return false;
		}

		$messages = Modir20_SC_DB::get_messages(
			$conversation_id,
			array(
				'limit'        => 1,
				'order'        => 'ASC',
				'visible_only' => true,
			)
		);

		$first_message = ! empty( $messages ) ? (string) $messages[0]->content : '';

		$admin_link = add_query_arg(
			array(
				'page' => 'm20sc-conversations',
				'view' => $conversation_id,
			),
			admin_url( 'admin.php' )
		);

		$subject_template = (string) Modir20_SC_Settings::get( 'email', 'subject', '' );
		if ( '' === $subject_template ) {
			$subject_template = 'گفتگوی جدید در {site_name} – {conversation_id}';
		}

		$subject = str_replace(
			array( '{site_name}', '{conversation_id}', '{visitor_name}' ),
			array(
				wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
				self::short_reference( $conversation ),
				'' !== $conversation->visitor_name ? $conversation->visitor_name : __( 'مهمان', 'modir20-smart-chat' ),
			),
			$subject_template
		);

		$subject = wp_strip_all_tags( $subject );

		$rows = array(
			array( __( 'شناسه گفتگو', 'modir20-smart-chat' ), self::short_reference( $conversation ) ),
			array( __( 'شناسه کامل', 'modir20-smart-chat' ), (string) $conversation->public_id ),
			array( __( 'زمان شروع', 'modir20-smart-chat' ), Modir20_SC_Text::format_datetime( $conversation->created_at ) ),
			array( __( 'نام بازدیدکننده', 'modir20-smart-chat' ), '' !== $conversation->visitor_name ? $conversation->visitor_name : '—' ),
			array( __( 'ایمیل', 'modir20-smart-chat' ), '' !== $conversation->visitor_email ? $conversation->visitor_email : '—' ),
			array( __( 'تلفن', 'modir20-smart-chat' ), '' !== $conversation->visitor_phone ? $conversation->visitor_phone : '—' ),
			array( __( 'صفحه مبدأ', 'modir20-smart-chat' ), '' !== $conversation->source_url ? $conversation->source_url : '—' ),
		);

		$body  = '<div dir="rtl" style="font-family:Tahoma,Arial,sans-serif;font-size:14px;color:#111827;line-height:1.9">';
		$body .= '<h2 style="margin:0 0 12px;font-size:18px">' . esc_html__( 'گفتگوی جدید در سایت', 'modir20-smart-chat' ) . '</h2>';
		$body .= '<p style="margin:0 0 16px">' . esc_html__( 'یک بازدیدکننده گفتگوی جدیدی با پشتیبانی آغاز کرده است.', 'modir20-smart-chat' ) . '</p>';
		$body .= '<table cellpadding="6" cellspacing="0" style="border-collapse:collapse;width:100%;max-width:620px;border:1px solid #e5e7eb">';

		foreach ( $rows as $row ) {
			$body .= '<tr>';
			$body .= '<th style="text-align:right;background:#f9fafb;border-bottom:1px solid #e5e7eb;width:140px">' . esc_html( $row[0] ) . '</th>';
			$body .= '<td style="border-bottom:1px solid #e5e7eb">' . esc_html( $row[1] ) . '</td>';
			$body .= '</tr>';
		}

		$body .= '</table>';
		$body .= '<h3 style="margin:20px 0 8px;font-size:15px">' . esc_html__( 'پیام نخست', 'modir20-smart-chat' ) . '</h3>';
		$body .= '<div style="background:#f9fafb;border:1px solid #e5e7eb;border-radius:8px;padding:12px;white-space:pre-wrap">' . esc_html( $first_message ) . '</div>';
		$body .= '<p style="margin:20px 0 0">';
		$body .= '<a href="' . esc_url( $admin_link ) . '" style="display:inline-block;background:#111827;color:#ffffff;text-decoration:none;padding:10px 18px;border-radius:8px">';
		$body .= esc_html__( 'مشاهده گفتگو در پیشخوان', 'modir20-smart-chat' );
		$body .= '</a></p>';
		$body .= '<p style="margin:16px 0 0;font-size:12px;color:#6b7280">' . esc_html( get_bloginfo( 'name' ) ) . '</p>';
		$body .= '</div>';

		/**
		 * Filter the new-conversation notification e-mail.
		 *
		 * @param array  $email         subject, body, headers.
		 * @param object $conversation  Conversation row.
		 */
		$email = apply_filters(
			'm20sc_notification_email',
			array(
				'subject' => $subject,
				'body'    => $body,
				'headers' => array( 'Content-Type: text/html; charset=UTF-8' ),
			),
			$conversation
		);

		return self::send( $recipients, $email, $conversation_id );
	}

	/**
	 * Remind admins about conversations still waiting for a human.
	 *
	 * @param int $limit Maximum conversations per run.
	 * @return int Number of e-mails sent.
	 */
	public static function notify_unanswered( $limit = 10 ) {
		if ( ! Modir20_SC_Settings::get( 'email', 'enabled', 1 ) ) {
			return 0;
		}

		if ( ! Modir20_SC_Settings::get( 'email', 'unanswered_enabled', 0 ) ) {
			return 0;
		}

		$hours     = (int) Modir20_SC_Settings::get( 'email', 'unanswered_after_hours', 6 );
		$candidates = Modir20_SC_DB::unanswered_candidates( $hours, $limit );
		$sent       = 0;

		foreach ( $candidates as $conversation ) {
			$conversation_id = (int) $conversation->id;

			if ( ! Modir20_SC_DB::claim_timestamp( $conversation_id, 'unanswered_notified_at' ) ) {
				continue;
			}

			$recipients = self::recipients();
			if ( empty( $recipients ) ) {
				continue;
			}

			$admin_link = add_query_arg(
				array(
					'page' => 'm20sc-conversations',
					'view' => $conversation_id,
				),
				admin_url( 'admin.php' )
			);

			$subject = sprintf(
				/* translators: 1: hours, 2: reference. */
				__( 'یادآوری: گفتگوی بی‌پاسخ (%1$s ساعت) – %2$s', 'modir20-smart-chat' ),
				number_format_i18n( $hours ),
				self::short_reference( $conversation )
			);

			$body  = '<div dir="rtl" style="font-family:Tahoma,Arial,sans-serif;font-size:14px;line-height:1.9;color:#111827">';
			$body .= '<h2 style="font-size:18px;margin:0 0 12px">' . esc_html__( 'گفتگوی بی‌پاسخ', 'modir20-smart-chat' ) . '</h2>';
			$body .= '<p>' . sprintf(
				/* translators: %s: hours. */
				esc_html__( 'این گفتگو بیش از %s ساعت است که بدون پاسخ کارشناس مانده است.', 'modir20-smart-chat' ),
				esc_html( number_format_i18n( $hours ) )
			) . '</p>';
			$body .= '<p>' . esc_html__( 'شناسه:', 'modir20-smart-chat' ) . ' ' . esc_html( self::short_reference( $conversation ) ) . '</p>';
			$body .= '<p>' . esc_html__( 'آخرین فعالیت:', 'modir20-smart-chat' ) . ' ' . esc_html( Modir20_SC_Text::format_datetime( $conversation->last_message_at ) ) . '</p>';
			$body .= '<p><a href="' . esc_url( $admin_link ) . '" style="display:inline-block;background:#111827;color:#fff;text-decoration:none;padding:10px 18px;border-radius:8px">' . esc_html__( 'پاسخ‌دهی در پیشخوان', 'modir20-smart-chat' ) . '</a></p>';
			$body .= '</div>';

			$email = array(
				'subject' => $subject,
				'body'    => $body,
				'headers' => array( 'Content-Type: text/html; charset=UTF-8' ),
			);

			if ( self::send( $recipients, $email, $conversation_id ) ) {
				++$sent;
			}
		}

		return $sent;
	}

	/**
	 * Send the conversation transcript to the visitor's stored address.
	 *
	 * @param object $conversation Conversation row.
	 * @return bool
	 */
	public static function send_transcript( $conversation ) {
		if ( ! $conversation ) {
			return false;
		}

		$email = sanitize_email( (string) $conversation->visitor_email );
		if ( ! $email || ! is_email( $email ) ) {
			return false;
		}

		$rows = Modir20_SC_DB::get_messages(
			(int) $conversation->id,
			array(
				'limit'        => 200,
				'order'        => 'ASC',
				'visible_only' => true,
			)
		);

		$site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$subject   = sprintf(
			/* translators: %s: site name. */
			__( 'رونوشت گفتگوی شما با %s', 'modir20-smart-chat' ),
			$site_name
		);

		$body  = '<div dir="rtl" style="font-family:Tahoma,Arial,sans-serif;font-size:14px;color:#111827;line-height:1.9">';
		$body .= '<h2 style="margin:0 0 8px;font-size:18px">' . esc_html__( 'رونوشت گفتگوی پشتیبانی', 'modir20-smart-chat' ) . '</h2>';
		$body .= '<p style="margin:0 0 16px;font-size:12px;color:#6b7280">';
		$body .= sprintf(
			/* translators: 1: conversation reference, 2: start date. */
			esc_html__( 'شناسه گفتگو: %1$s — شروع: %2$s', 'modir20-smart-chat' ),
			esc_html( self::short_reference( $conversation ) ),
			esc_html( Modir20_SC_Text::format_datetime( $conversation->created_at ) )
		);
		$body .= '</p>';

		if ( empty( $rows ) ) {
			$body .= '<p>' . esc_html__( 'پیامی در این گفتگو ثبت نشده است.', 'modir20-smart-chat' ) . '</p>';
		}

		foreach ( $rows as $row ) {
			$who = ( 'visitor' === $row->sender )
				? __( 'شما', 'modir20-smart-chat' )
				: __( 'کارشناس پشتیبانی', 'modir20-smart-chat' );

			$body .= '<div style="border:1px solid #e5e7eb;border-radius:8px;padding:10px 12px;margin:0 0 10px;background:' . ( 'visitor' === $row->sender ? '#f8fafc' : '#ffffff' ) . '">';
			$body .= '<p style="margin:0 0 6px;font-size:11px;color:#6b7280">' . esc_html( $who ) . ' · ' . esc_html( Modir20_SC_Text::format_datetime( $row->created_at ) ) . '</p>';
			$body .= '<div style="white-space:pre-wrap">' . esc_html( (string) $row->content ) . '</div>';
			$body .= '</div>';
		}

		$body .= '<p style="margin:18px 0 0;font-size:12px;color:#6b7280">' . esc_html( $site_name ) . '</p>';
		$body .= '</div>';

		/**
		 * Filter the visitor transcript e-mail.
		 *
		 * @param array  $email        subject, body, headers.
		 * @param object $conversation Conversation row.
		 */
		$payload = apply_filters(
			'm20sc_transcript_email',
			array(
				'subject' => wp_strip_all_tags( $subject ),
				'body'    => $body,
				'headers' => array( 'Content-Type: text/html; charset=UTF-8' ),
			),
			$conversation
		);

		return self::send( array( $email ), $payload, (int) $conversation->id );
	}

	/**
	 * Send one e-mail with the optional From overrides.
	 *
	 * @param array $recipients Recipients.
	 * @param array $email      subject/body/headers.
	 * @param int   $context_id Conversation id (for logging).
	 * @return bool
	 */
	private static function send( array $recipients, array $email, $context_id = 0 ) {
		$from_email = sanitize_email( (string) Modir20_SC_Settings::get( 'email', 'from_email', '' ) );
		$from_name  = sanitize_text_field( (string) Modir20_SC_Settings::get( 'email', 'from_name', '' ) );

		$filter_from_email = null;
		$filter_from_name  = null;

		if ( $from_email && is_email( $from_email ) ) {
			$filter_from_email = function () use ( $from_email ) {
				return $from_email;
			};
			add_filter( 'wp_mail_from', $filter_from_email, 99 );
		}

		if ( '' !== $from_name ) {
			$filter_from_name = function () use ( $from_name ) {
				return $from_name;
			};
			add_filter( 'wp_mail_from_name', $filter_from_name, 99 );
		}

		// Allow shortcodes to be resolved? No: keep the body plain and safe.
		$sent = wp_mail(
			$recipients,
			(string) $email['subject'],
			(string) $email['body'],
			isset( $email['headers'] ) ? $email['headers'] : array()
		);

		if ( $filter_from_email ) {
			remove_filter( 'wp_mail_from', $filter_from_email, 99 );
		}
		if ( $filter_from_name ) {
			remove_filter( 'wp_mail_from_name', $filter_from_name, 99 );
		}

		if ( ! $sent ) {
			error_log( 'Modir20 Smart Chat: wp_mail failed for conversation ' . (int) $context_id ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
		}

		return (bool) $sent;
	}

	/**
	 * Short human friendly conversation reference for e-mails.
	 *
	 * @param object $conversation Conversation row.
	 * @return string
	 */
	private static function short_reference( $conversation ) {
		$public_id = isset( $conversation->public_id ) ? (string) $conversation->public_id : '';

		return '#' . strtoupper( substr( $public_id, 0, 8 ) );
	}
}
