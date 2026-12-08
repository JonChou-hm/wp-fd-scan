<?php
/**
 * Conversation logic: quick-answer matching, automatic replies and email alerts.
 *
 * @package Magna_Website_Chat
 */

defined( 'ABSPATH' ) || exit;

/**
 * Chat logic shared by the REST API and the admin screens.
 */
class Magna_WSC_Chat {

	/**
	 * Lower-case text with punctuation turned into spaces.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function normalize( $text ) {
		$text = mb_strtolower( wp_strip_all_tags( (string) $text ) );
		$text = preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $text );
		return ' ' . trim( (string) $text ) . ' ';
	}

	/**
	 * Finds the quick answer that fits a typed message best.
	 *
	 * A quick answer matches when the message is its question, or contains one of its
	 * comma-separated keywords as whole words. The most keyword hits wins.
	 *
	 * @param string $text Visitor message.
	 * @param array  $faqs Quick answers (q, a, k).
	 * @return int Index, or -1 for no match.
	 */
	public static function match_faq( $text, $faqs ) {
		$msg  = self::normalize( $text );
		$best = -1;
		$top  = 0;
		foreach ( array_values( (array) $faqs ) as $i => $faq ) {
			if ( trim( self::normalize( $faq['q'] ) ) === trim( $msg ) ) {
				return $i;
			}
			$hits = 0;
			foreach ( explode( ',', (string) $faq['k'] ) as $word ) {
				$word = trim( self::normalize( $word ) );
				if ( '' !== $word && false !== strpos( $msg, ' ' . $word . ' ' ) ) {
					++$hits;
				}
			}
			if ( $hits > $top ) {
				$top  = $hits;
				$best = $i;
			}
		}
		return $best;
	}

	/**
	 * Fills the {hours}, {phone}, {email} and {business} placeholders in an answer.
	 *
	 * @param string $answer Answer text.
	 * @return string
	 */
	public static function fill( $answer ) {
		$s = Magna_WSC_Settings::get();
		return strtr(
			(string) $answer,
			array(
				'{hours}'    => Magna_WSC_Hours::summary(),
				'{phone}'    => (string) $s['phone'],
				'{email}'    => (string) $s['public_email'],
				'{business}' => (string) $s['business_name'],
			)
		);
	}

	/**
	 * Saves a visitor message and adds any automatic replies.
	 *
	 * @param array  $thread  Thread row.
	 * @param string $text    Clean message.
	 * @param array  $context lang, online, faqs (already translated list), first (bool).
	 * @return int Visitor message id.
	 */
	public static function visitor_message( $thread, $text, $context ) {
		$thread_id = (int) $thread['id'];
		$msg_id    = Magna_WSC_DB::add_message( $thread_id, 'visitor', $text );
		$s         = Magna_WSC_Settings::get();
		$faqs      = isset( $context['faqs'] ) ? $context['faqs'] : $s['faqs'];
		$online    = ! empty( $context['online'] );
		$first     = ! empty( $context['first'] );

		/**
		 * Fires after a visitor message is saved.
		 *
		 * @param int    $thread_id Thread id.
		 * @param int    $msg_id    Message id.
		 * @param string $text      Message.
		 */
		do_action( 'magna_wsc_message_received', $thread_id, $msg_id, $text );

		$reply = null;
		$index = self::match_faq( $text, $faqs );
		if ( $index >= 0 ) {
			$faqs  = array_values( $faqs );
			$reply = array(
				'text'   => self::fill( $faqs[ $index ]['a'] ),
				'source' => 'faq',
			);
			Magna_WSC_DB::add_event( 'faq', $faqs[ $index ]['q'] );
		}

		/**
		 * Filters the automatic reply to a typed message. Add-ons can answer here.
		 * Return null for no automatic reply, or an array with 'text' and 'source'.
		 *
		 * @param array|null $reply   Reply from the quick answers, or null.
		 * @param string     $text    Visitor message.
		 * @param array      $thread  Thread row.
		 * @param array      $context lang, online, first.
		 */
		$reply = apply_filters( 'magna_wsc_auto_reply', $reply, $text, $thread, $context );

		if ( is_array( $reply ) && ! empty( $reply['text'] ) ) {
			$source = isset( $reply['source'] ) ? sanitize_key( $reply['source'] ) : 'auto';
			Magna_WSC_DB::add_message( $thread_id, 'bot', mb_substr( sanitize_textarea_field( $reply['text'] ), 0, 4000 ), 0, $source );
		} elseif ( $first ) {
			$note = $online ? $s['thanks_message'] : $s['away_message'];
			if ( isset( $context['texts'] ) ) {
				$note = $online ? $context['texts']['thanks_message'] : $context['texts']['away_message'];
			}
			if ( '' !== trim( (string) $note ) ) {
				Magna_WSC_DB::add_message( $thread_id, 'bot', $note, 0, $online ? 'thanks' : 'away' );
			}
		}

		self::notify_team( Magna_WSC_DB::get_thread( $thread_id ), $text );
		return $msg_id;
	}

	/**
	 * Admin link to a conversation.
	 *
	 * @param int $thread_id Thread id.
	 * @return string
	 */
	public static function admin_link( $thread_id ) {
		return admin_url( 'admin.php?page=magna-website-chat&thread=' . (int) $thread_id );
	}

	/**
	 * Emails the team about a visitor message. At most one email per conversation every 10 minutes.
	 *
	 * @param array  $thread Thread row.
	 * @param string $text   Message.
	 * @return bool Sent.
	 */
	public static function notify_team( $thread, $text ) {
		$s = Magna_WSC_Settings::get();
		if ( ! $thread || empty( $s['notify'] ) ) {
			return false;
		}
		if ( ! empty( $thread['notified_at'] ) && strtotime( $thread['notified_at'] . ' UTC' ) > time() - 10 * MINUTE_IN_SECONDS ) {
			return false;
		}
		/**
		 * Filters who gets new-message emails.
		 *
		 * @param string[] $emails Addresses.
		 * @param array    $thread Thread row.
		 */
		$to = array_filter( array_map( 'sanitize_email', (array) apply_filters( 'magna_wsc_notify_recipients', array( $s['notify_email'] ), $thread ) ), 'is_email' );
		if ( ! $to ) {
			return false;
		}
		$who = '' !== $thread['name'] ? $thread['name'] : __( 'A visitor', 'magna-website-chat' );
		/* translators: 1: visitor name, 2: site name. */
		$subject = sprintf( __( 'New chat message from %1$s on %2$s', 'magna-website-chat' ), $who, wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
		$lines   = array(
			$text,
			'',
			/* translators: %s: visitor name. */
			sprintf( __( 'Name: %s', 'magna-website-chat' ), '' !== $thread['name'] ? $thread['name'] : '-' ),
			/* translators: %s: visitor email. */
			sprintf( __( 'Email: %s', 'magna-website-chat' ), '' !== $thread['email'] ? $thread['email'] : '-' ),
			/* translators: %s: visitor phone. */
			sprintf( __( 'Phone: %s', 'magna-website-chat' ), '' !== $thread['phone'] ? $thread['phone'] : '-' ),
			/* translators: %s: page address. */
			sprintf( __( 'Page: %s', 'magna-website-chat' ), '' !== $thread['page_url'] ? $thread['page_url'] : '-' ),
			'',
			/* translators: %s: admin link. */
			sprintf( __( 'Reply in your dashboard: %s', 'magna-website-chat' ), self::admin_link( (int) $thread['id'] ) ),
		);
		$headers = array();
		if ( is_email( $thread['email'] ) ) {
			$headers[] = 'Reply-To: ' . $thread['email'];
		}
		/**
		 * Filters the headers of emails sent by the plugin.
		 *
		 * @param string[] $headers Headers.
		 * @param string   $type    team|visitor.
		 */
		$headers = (array) apply_filters( 'magna_wsc_email_headers', $headers, 'team' );
		Magna_WSC_DB::update_thread( (int) $thread['id'], array( 'notified_at' => current_time( 'mysql', true ) ) );
		return (bool) wp_mail( $to, $subject, implode( "\n", $lines ), $headers );
	}

	/**
	 * Saves a team reply and, if allowed, emails it to the visitor.
	 *
	 * @param int    $thread_id Thread id.
	 * @param string $text      Clean reply.
	 * @param int    $user_id   Author.
	 * @return int Message id.
	 */
	public static function agent_reply( $thread_id, $text, $user_id ) {
		$thread = Magna_WSC_DB::get_thread( $thread_id );
		if ( ! $thread || '' === trim( $text ) ) {
			return 0;
		}
		$id = Magna_WSC_DB::add_message( $thread_id, 'agent', $text, $user_id );
		Magna_WSC_DB::update_thread( $thread_id, array( 'status' => 'open' ) );
		$s = Magna_WSC_Settings::get();
		if ( $id && ! empty( $s['email_replies'] ) && is_email( $thread['email'] ) ) {
			$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
			/* translators: %s: site name. */
			$subject = sprintf( __( 'Reply to your message to %s', 'magna-website-chat' ), $site );
			$lines   = array(
				'' !== $thread['name'] ? sprintf( /* translators: %s: visitor first name. */ __( 'Hi %s,', 'magna-website-chat' ), strtok( $thread['name'], ' ' ) ) : __( 'Hi,', 'magna-website-chat' ),
				'',
				$text,
				'',
				'- ' . $site,
			);
			if ( '' !== $thread['page_url'] ) {
				$lines[] = '';
				/* translators: %s: page address. */
				$lines[] = sprintf( __( 'You can also keep chatting on our site: %s', 'magna-website-chat' ), $thread['page_url'] );
			}
			$headers = array();
			if ( is_email( $s['notify_email'] ) ) {
				$headers[] = 'Reply-To: ' . $s['notify_email'];
			}
			$headers = (array) apply_filters( 'magna_wsc_email_headers', $headers, 'visitor' );
			wp_mail( $thread['email'], $subject, implode( "\n", $lines ), $headers );
		}
		/**
		 * Fires after a team member replies.
		 *
		 * @param int $thread_id Thread id.
		 * @param int $id        Message id.
		 * @param int $user_id   User id.
		 */
		do_action( 'magna_wsc_agent_replied', $thread_id, $id, $user_id );
		return $id;
	}

	/**
	 * Message rows prepared for the chat window (no internal fields).
	 *
	 * @param array $rows Message rows.
	 * @return array
	 */
	public static function public_messages( $rows ) {
		$out = array();
		foreach ( (array) $rows as $row ) {
			$name = '';
			if ( 'agent' === $row['sender'] && $row['author_id'] ) {
				$user = get_userdata( (int) $row['author_id'] );
				$name = $user ? $user->first_name : '';
				if ( $user && '' === $name ) {
					$name = $user->display_name;
				}
			}
			$out[] = array(
				'id'   => (int) $row['id'],
				'from' => $row['sender'],
				'name' => (string) apply_filters( 'magna_wsc_agent_display_name', $name, $row ),
				'text' => $row['body'],
				'at'   => gmdate( 'c', (int) strtotime( $row['created_at'] . ' UTC' ) ),
			);
		}
		return $out;
	}
}
