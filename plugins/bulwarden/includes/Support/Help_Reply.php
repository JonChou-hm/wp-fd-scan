<?php
/**
 * Receives the provider's answer to a help request and puts it in front of
 * the person who asked.
 *
 * `Help_Request` is a notification, not a mailbox, and that stays true: this
 * site never asks the hub whether anybody answered. The hub **pushes** an
 * answer here, over the same signed channel as every other call
 * (`POST /jgm/v1/support-reply`), once, when somebody at the agency writes it.
 * Until 1.73.0 the answer could only leave the hub as an email the agency
 * wrote by hand to an address taken from a WordPress profile.
 *
 * Two things happen with an answer, and both use only what this site knows:
 *
 *  - it is kept (the newest `MAX_KEPT`, for `KEEP_DAYS`) and shown on the
 *    dashboard support card to the person who asked and to administrators;
 *  - it is mailed with `wp_mail()` to the **account** that pressed the button
 *    (`remember_asker()`), at the address WordPress holds for it. The hub
 *    never names a recipient: an address in the request would make this route
 *    a way to send mail from the site to anybody.
 *
 * Answers are ids and facts for the hub (`outcome`, `mailed`, `recipient`);
 * the text is plain, clipped, and escaped where it is shown.
 *
 * @package JGMaintenance
 */

namespace JGMaintenance\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Stores, shows and mails the provider's answers to help requests.
 */
class Help_Reply {

	/** Option holding the kept answers (a list, newest first; not autoloaded). */
	const OPTION = 'bulw_help_replies';

	/** Option naming the account that last asked for help: `{user_id, at}`. */
	const ASKER_OPTION = 'bulw_help_asker';

	/** Longest answer kept, in characters. */
	const MAX_BODY = 4000;

	/** Longest "who answered" label, in characters. */
	const MAX_FROM = 120;

	/** Most answers kept. */
	const MAX_KEPT = 10;

	/** Days an answer stays on the card. */
	const KEEP_DAYS = 30;

	/** Days after a request during which its sender is still "the asker". */
	const ASKER_DAYS = 90;

	/**
	 * Remember which account just asked for help, so an answer can reach it.
	 *
	 * Called by `Help_Request::send()` after the hub accepted the request.
	 *
	 * @param int $user_id The acting user's id (0 = nobody to remember).
	 * @return void
	 */
	public static function remember_asker( $user_id ) {
		$user_id = (int) $user_id;
		if ( $user_id < 1 ) {
			return;
		}
		update_option(
			self::ASKER_OPTION,
			array(
				'user_id' => $user_id,
				'at'      => time(),
			),
			false
		);
	}

	/**
	 * Handle `POST /support-reply`.
	 *
	 * @param mixed $message The hub's id for this answer (positive integer).
	 * @param mixed $body    The answer, plain text.
	 * @param mixed $from    Who answered, for display (optional).
	 * @param mixed $thread  The hub's id for the conversation (optional).
	 * @return array `{ok, outcome: stored|already_stored, mailed, recipient:
	 *               requester|none}` or `{ok: false, refused: bad_message|empty}`.
	 */
	public static function handle( $message, $body, $from = '', $thread = 0 ) {
		$message = is_numeric( $message ) ? (int) $message : 0;
		if ( $message < 1 ) {
			return self::refuse( 'bad_message' );
		}
		$body = self::clip( sanitize_textarea_field( (string) $body ), self::MAX_BODY );
		if ( '' === $body ) {
			return self::refuse( 'empty' );
		}

		$kept = self::stored();
		foreach ( $kept as $row ) {
			if ( $message === (int) $row['id'] ) {
				// The hub asking twice (a lost answer to its first call) must
				// not mail the person twice.
				return array(
					'ok'        => true,
					'outcome'   => 'already_stored',
					'mailed'    => false,
					'recipient' => $row['user_id'] ? 'requester' : 'none',
				);
			}
		}

		$from = self::clip( sanitize_text_field( (string) $from ), self::MAX_FROM );
		$user = self::asker();
		$row  = array(
			'id'      => $message,
			'thread'  => is_numeric( $thread ) ? max( 0, (int) $thread ) : 0,
			'body'    => $body,
			'from'    => $from,
			'at'      => time(),
			'user_id' => $user ? (int) $user->ID : 0,
		);
		array_unshift( $kept, $row );
		update_option( self::OPTION, array_slice( $kept, 0, self::MAX_KEPT ), false );

		$mailed = $user ? self::mail( $user, $row ) : false;

		Audit_Log::record(
			Audit_Log::HELP_REPLY_RECEIVED,
			array(
				'message'   => $message,
				'mailed'    => $mailed,
				'recipient' => $user ? 'requester' : 'none',
			)
		);

		return array(
			'ok'        => true,
			'outcome'   => 'stored',
			'mailed'    => $mailed,
			'recipient' => $user ? 'requester' : 'none',
		);
	}

	/**
	 * The answers to show a user on the support card, newest first.
	 *
	 * The person who asked sees the answers to their own requests;
	 * administrators see all of them (they see the audit log too). Nobody else
	 * does: an answer may say something about the site meant for its owner.
	 *
	 * @param int  $user_id  The reader.
	 * @param bool $is_admin Whether the reader administers the site.
	 * @return array Rows `{id, body, from, at}`.
	 */
	public static function visible_for( $user_id, $is_admin ) {
		$user_id = (int) $user_id;
		$oldest  = time() - self::KEEP_DAYS * DAY_IN_SECONDS;
		$out     = array();
		foreach ( self::stored() as $row ) {
			if ( $row['at'] < $oldest ) {
				continue;
			}
			if ( ! $is_admin && ( $user_id < 1 || $user_id !== (int) $row['user_id'] ) ) {
				continue;
			}
			$out[] = $row;
		}
		return $out;
	}

	/**
	 * The kept answers, each checked for its shape.
	 *
	 * @return array
	 */
	private static function stored() {
		$kept = get_option( self::OPTION, array() );
		$out  = array();
		foreach ( is_array( $kept ) ? $kept : array() as $row ) {
			if ( ! is_array( $row ) || empty( $row['id'] ) || ! isset( $row['body'] ) ) {
				continue;
			}
			$out[] = array(
				'id'      => (int) $row['id'],
				'thread'  => isset( $row['thread'] ) ? (int) $row['thread'] : 0,
				'body'    => (string) $row['body'],
				'from'    => isset( $row['from'] ) ? (string) $row['from'] : '',
				'at'      => isset( $row['at'] ) ? (int) $row['at'] : 0,
				'user_id' => isset( $row['user_id'] ) ? (int) $row['user_id'] : 0,
			);
		}
		return $out;
	}

	/**
	 * The account that asked, while it still exists and the request is recent.
	 *
	 * @return \WP_User|null
	 */
	private static function asker() {
		$asker = get_option( self::ASKER_OPTION, array() );
		if ( ! is_array( $asker ) || empty( $asker['user_id'] ) || empty( $asker['at'] ) ) {
			return null;
		}
		if ( (int) $asker['at'] < time() - self::ASKER_DAYS * DAY_IN_SECONDS ) {
			return null;
		}
		$user = get_userdata( (int) $asker['user_id'] );
		if ( ! $user || empty( $user->user_email ) || ! is_email( $user->user_email ) ) {
			return null;
		}
		return $user;
	}

	/**
	 * Mail one answer to the account that asked.
	 *
	 * @param \WP_User $user The asker.
	 * @param array    $row  The stored answer.
	 * @return bool Whether WordPress accepted the message for sending.
	 */
	private static function mail( $user, array $row ) {
		$provider = '' !== $row['from'] ? $row['from'] : __( 'Your maintenance provider', 'bulwarden' );
		$subject  = sprintf(
			/* translators: 1: the site's name, 2: the agency / provider name. */
			__( '[%1$s] %2$s answered your help request', 'bulwarden' ),
			wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			$provider
		);
		$lines = array(
			$row['body'],
			'',
			'-- ',
			sprintf(
				/* translators: %s: address of the WordPress dashboard. */
				__( 'You asked for help from the dashboard of your website. This answer is also shown there: %s', 'bulwarden' ),
				admin_url( 'index.php' )
			),
		);
		return (bool) wp_mail( $user->user_email, $subject, implode( "\n", $lines ) );
	}

	/**
	 * Trim and clip text to a number of characters.
	 *
	 * @param string $text  Text.
	 * @param int    $limit Characters kept.
	 * @return string
	 */
	private static function clip( $text, $limit ) {
		$text = trim( (string) $text );
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $text, 0, $limit );
		}
		return substr( $text, 0, $limit );
	}

	/**
	 * A refusal answer.
	 *
	 * @param string $reason Refusal id.
	 * @return array
	 */
	private static function refuse( $reason ) {
		return array(
			'ok'      => false,
			'refused' => $reason,
		);
	}
}
