<?php
/**
 * Publishing a post emails it: one Broadcast to the General segment,
 * created and sent in one call. That is all.
 *
 * Send is send, sync is sync. Sending knows nothing about sync: no pull of
 * unsubscribes, no diff first. It sends to whatever the segment holds, and
 * Resend skips every contact with unsubscribed: true. Keeping the segment
 * right is Owldraft_Newsletter_Sync's job alone.
 *
 * _owldraft_newsletter_sent is the lock and the record: {status, time, broadcast,
 * count, error}. It is written before Resend is called, so a post is
 * never sent twice, and editing a published post never sends it again. The
 * one way to send again is "Try again" after a failure, by hand.
 *
 * A post published without its email can still get it, once, by hand:
 * "Email this post" in the editor (send_published()), behind the same
 * lock. A post that was emailed is never emailed to everyone again.
 *
 *   sending  the call is in flight (only for the length of one request)
 *   sent     Resend took it: broadcast id, and N = active subscribers, as
 *            WordPress counted them then
 *   failed   nothing to show for it; error says why
 *
 * @package Owldraft_Newsletter
 */

defined( 'ABSPATH' ) || exit;

final class Owldraft_Newsletter_Send {

	const META = '_owldraft_newsletter_sent';

	/** A "sending" older than this died with its request: treat it as failed. */
	const STALE = 10 * MINUTE_IN_SECONDS;

	public function __construct() {
		// After meta and terms: the block editor saves the toggle in the same
		// request as the status, after transition_post_status has fired. Cron
		// (scheduled posts), wp-cli and the classic editor fire it too.
		add_action( 'wp_after_insert_post', array( __CLASS__, 'on_publish' ), 10, 4 );
	}

	/**
	 * @param int          $post_id
	 * @param WP_Post      $post
	 * @param bool         $update
	 * @param WP_Post|null $before
	 */
	public static function on_publish( $post_id, $post, $update, $before ) {
		if ( 'post' !== $post->post_type || 'publish' !== $post->post_status ) {
			return;
		}

		if ( $before && 'publish' === $before->post_status ) {
			return;
		}

		if ( ! get_post_meta( $post_id, Owldraft_Newsletter_Editor::META_SEND, true ) ) {
			return;
		}

		// The lock: add_post_meta( unique ) fails if any record exists.
		if ( ! add_post_meta( $post_id, self::META, array( 'status' => 'sending', 'time' => time() ), true ) ) {
			return;
		}

		self::send( $post );
	}

	/**
	 * Try again after a failure. Only a failed (or dead) send can be retried,
	 * and only one request wins the swap from failed to sending.
	 *
	 * @return array|WP_Error The new record.
	 */
	public static function retry( $post_id ) {
		$post = get_post( $post_id );
		$raw  = get_post_meta( $post_id, self::META, true );
		$sent = self::record( $post_id );

		if ( ! $post || 'publish' !== $post->post_status ) {
			return new WP_Error( 'owldraft_newsletter_not_published', __( 'Only a published post can be sent.', 'owldraft-newsletter' ) );
		}

		if ( ! $sent || 'failed' !== $sent['status'] ) {
			return new WP_Error( 'owldraft_newsletter_not_failed', __( 'This post has already been sent, or is being sent.', 'owldraft-newsletter' ) );
		}

		// Compare-and-swap: the UPDATE matches only the value read above.
		if ( ! update_post_meta( $post_id, self::META, array( 'status' => 'sending', 'time' => time() ), $raw ) ) {
			return new WP_Error( 'owldraft_newsletter_not_failed', __( 'This post is being sent already.', 'owldraft-newsletter' ) );
		}

		return self::send( $post );
	}

	/**
	 * Email a post that was published without it: "Email this post" in the
	 * editor. Same lock as publishing, so only a post never sent, and only
	 * one request wins.
	 *
	 * @return array|WP_Error The new record.
	 */
	public static function send_published( $post_id ) {
		$post = get_post( $post_id );

		if ( ! $post || 'post' !== $post->post_type || 'publish' !== $post->post_status ) {
			return new WP_Error( 'owldraft_newsletter_not_published', __( 'Only a published post can be emailed this way.', 'owldraft-newsletter' ) );
		}

		if ( '' !== $post->post_password ) {
			return new WP_Error( 'owldraft_newsletter_password', __( 'Password-protected posts are not emailed.', 'owldraft-newsletter' ) );
		}

		if ( ! add_post_meta( $post_id, self::META, array( 'status' => 'sending', 'time' => time() ), true ) ) {
			return new WP_Error( 'owldraft_newsletter_already_sent', __( 'This post has already been emailed, or is being emailed.', 'owldraft-newsletter' ) );
		}

		// The switch says what happened, as on a post emailed when published.
		update_post_meta( $post_id, Owldraft_Newsletter_Editor::META_SEND, true );

		return self::send( $post );
	}

	/**
	 * The record, with a dead "sending" read as failed.
	 *
	 * @return array|null Null when the post was never sent.
	 */
	public static function record( $post_id ) {
		$sent = get_post_meta( $post_id, self::META, true );

		if ( ! is_array( $sent ) || empty( $sent['status'] ) ) {
			return null;
		}

		if ( 'sending' === $sent['status'] && time() - (int) $sent['time'] > self::STALE ) {
			$sent['status'] = 'failed';
			$sent['error']  = __( 'The send stopped before Resend answered. Check Resend → Broadcasts before trying again.', 'owldraft-newsletter' );
		}

		return $sent;
	}

	/**
	 * One Broadcast, and the record of it. The lock is already held.
	 *
	 * @return array The record.
	 */
	private static function send( WP_Post $post ) {
		$segment = Owldraft_Newsletter_Setup::segment_id();
		$from    = Owldraft_Newsletter_Addresses::get( 'nl' );
		$error   = null;

		if ( '' === $segment ) {
			$error = __( 'Setup has not run: there is no list to send to. Run it in Newsletter → Setup → 3. Your list in Resend.', 'owldraft-newsletter' );
		} elseif ( '' === $from ) {
			$error = __( 'Set the newsletter email address in Newsletter → Setup → 4. Sender addresses first.', 'owldraft-newsletter' );
		} elseif ( '' !== $post->post_password ) {
			$error = __( 'Password-protected posts are not emailed.', 'owldraft-newsletter' );
		}

		$record = array(
			'status' => 'failed',
			'time'   => time(),
		);

		if ( null === $error ) {
			$count = Owldraft_Newsletter_Subscribers::counts()['active'];
			$email = Owldraft_Newsletter_Email::build( $post, array( 'mode' => 'send' ) );
			$id    = Owldraft_Newsletter_Resend::send_broadcast(
				array(
					'from'       => $from,
					'segment_id' => $segment,
					'subject'    => $email['subject'],
					'html'       => $email['html'],
					'text'       => $email['text'],
					'name'       => $email['subject'],
				)
			);

			if ( is_wp_error( $id ) ) {
				$error = 'http_request_failed' === $id->get_error_code()
					/* translators: %s: error message. */
					? sprintf( __( 'Resend did not answer (%s). It may have sent anyway: check Resend → Broadcasts before trying again.', 'owldraft-newsletter' ), $id->get_error_message() )
					: $id->get_error_message();
			} else {
				$record = array(
					'status'    => 'sent',
					'time'      => time(),
					'broadcast' => $id,
					'count'     => $count,
				);
			}
		}

		if ( null !== $error ) {
			$record['error'] = $error;
		}

		update_post_meta( $post->ID, self::META, $record );

		// Webhook events name the Broadcast: this finds the post they count for.
		if ( ! empty( $record['broadcast'] ) ) {
			update_post_meta( $post->ID, Owldraft_Newsletter_Stats::META, $record['broadcast'] );
		}

		/**
		 * A newsletter went out, or failed to. Owldraft_Newsletter_Watch sends
		 * its report from here, when the owner asked for reports.
		 *
		 * @param WP_Post $post
		 * @param array   $record {status, time, broadcast, count, error}.
		 */
		do_action( 'owldraft_newsletter_sent', $post, $record );

		return $record;
	}
}
