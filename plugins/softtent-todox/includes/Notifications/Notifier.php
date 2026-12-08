<?php

namespace SoftTent\TodoX\Notifications;

defined( 'ABSPATH' ) || exit;

use SoftTent\TodoX\Frontend\App;
use SoftTent\TodoX\Helpers\Keys;
use SoftTent\TodoX\Models\Notification;

/**
 * Turns task events into in-app notifications and email alerts.
 *
 * Subscribes to the `st_todox_task_*` action hooks fired by the REST
 * controllers. In-app notifications are always created; emails are sent
 * only when the `email_notifications` setting is enabled. The actor who
 * triggered the event is never notified about their own action.
 *
 * @since 0.2.0
 */
class Notifier {

	/**
	 * Mailer instance.
	 *
	 * @var Mailer
	 */
	private Mailer $mailer;

	/**
	 * Constructor — registers event listeners.
	 *
	 * @since 0.2.0
	 */
	public function __construct() {
		$this->mailer = new Mailer();

		add_action( 'st_todox_task_created', [ $this, 'on_task_created' ], 10, 3 );
		add_action( 'st_todox_task_updated', [ $this, 'on_task_updated' ], 10, 4 );
		add_action( 'st_todox_task_comment_added', [ $this, 'on_comment_added' ], 10, 4 );
		add_action( 'st_todox_subtask_created', [ $this, 'on_subtask_created' ], 10, 4 );
		add_action( 'st_todox_subtask_updated', [ $this, 'on_subtask_updated' ], 10, 5 );
	}

	/**
	 * Notify the assignee when a task is created with an assignee.
	 *
	 * @since 0.2.0
	 *
	 * @param int   $task_id  Task ID.
	 * @param array $task     Formatted task array.
	 * @param int   $actor_id User who created the task.
	 */
	public function on_task_created( int $task_id, array $task, int $actor_id ): void {
		$assignee_id = (int) ( $task['assignee_id'] ?? 0 );

		if ( $assignee_id && $assignee_id !== $actor_id ) {
			$this->send_assignment_notice( $task_id, $task, $assignee_id, $actor_id );
		}
	}

	/**
	 * Notify on assignee or status changes.
	 *
	 * @since 0.2.0
	 *
	 * @param int   $task_id  Task ID.
	 * @param array $before   Formatted task before the update.
	 * @param array $after    Formatted task after the update.
	 * @param int   $actor_id User who performed the update.
	 */
	public function on_task_updated( int $task_id, array $before, array $after, int $actor_id ): void {
		$old_assignee = (int) ( $before['assignee_id'] ?? 0 );
		$new_assignee = (int) ( $after['assignee_id'] ?? 0 );

		if ( $new_assignee && $new_assignee !== $old_assignee && $new_assignee !== $actor_id ) {
			$this->send_assignment_notice( $task_id, $after, $new_assignee, $actor_id );
		}

		$old_status = (string) ( $before['status'] ?? '' );
		$new_status = (string) ( $after['status'] ?? '' );

		if ( $new_status !== $old_status ) {
			$title = __( 'Task status updated', 'softtent-todox' );

			$message = sprintf(
				/* translators: 1: task title, 2: new status, 3: user name. */
				__( '"%1$s" was moved to %2$s by %3$s.', 'softtent-todox' ),
				$after['title'] ?? '',
				self::humanize( $new_status ),
				$this->actor_name( $actor_id )
			);

			foreach ( $this->recipients_for( $after, $actor_id ) as $user_id ) {
				$this->notify( $user_id, $title, $message, $task_id );
			}
		}
	}

	/**
	 * Notify task participants about a new comment.
	 *
	 * @since 0.2.0
	 *
	 * @param int    $task_id  Task ID.
	 * @param array  $task     Formatted task array.
	 * @param int    $actor_id User who commented.
	 * @param string $content  Comment content (may contain HTML).
	 */
	public function on_comment_added( int $task_id, array $task, int $actor_id, string $content = '' ): void {
		$title = __( 'New comment', 'softtent-todox' );

		$message = sprintf(
			/* translators: 1: user name, 2: task title. */
			__( '%1$s commented on "%2$s".', 'softtent-todox' ),
			$this->actor_name( $actor_id ),
			$task['title'] ?? ''
		);

		$args = [
			'link'   => '/tasks/' . $task_id . '?tab=comments',
			'button' => __( 'View Comments', 'softtent-todox' ),
			'quote'  => wp_html_excerpt( wp_strip_all_tags( $content ), 300, '…' ),
		];

		foreach ( $this->recipients_for( $task, $actor_id ) as $user_id ) {
			$this->notify( $user_id, $title, $message, $task_id, $args );
		}
	}

	/**
	 * Notify the assignee when a subtask is created with an assignee.
	 *
	 * @since 0.2.0
	 *
	 * @param int   $subtask_id Subtask ID.
	 * @param array $subtask    Formatted subtask array.
	 * @param array $task       Formatted parent task array.
	 * @param int   $actor_id   User who created the subtask.
	 */
	public function on_subtask_created( int $subtask_id, array $subtask, array $task, int $actor_id ): void {
		$assignee_id = (int) ( $subtask['assignee_id'] ?? 0 );

		if ( $assignee_id && $assignee_id !== $actor_id ) {
			$this->send_subtask_assignment_notice( $subtask, $task, $assignee_id, $actor_id );
		}
	}

	/**
	 * Notify when a subtask is reassigned.
	 *
	 * @since 0.2.0
	 *
	 * @param int   $subtask_id Subtask ID.
	 * @param array $before     Formatted subtask before the update.
	 * @param array $after      Formatted subtask after the update.
	 * @param array $task       Formatted parent task array.
	 * @param int   $actor_id   User who performed the update.
	 */
	public function on_subtask_updated( int $subtask_id, array $before, array $after, array $task, int $actor_id ): void {
		$old_assignee = (int) ( $before['assignee_id'] ?? 0 );
		$new_assignee = (int) ( $after['assignee_id'] ?? 0 );

		if ( $new_assignee && $new_assignee !== $old_assignee && $new_assignee !== $actor_id ) {
			$this->send_subtask_assignment_notice( $after, $task, $new_assignee, $actor_id );
		}
	}

	/**
	 * Send a "subtask assigned to you" notice, linking to the parent task.
	 *
	 * @since 0.2.0
	 *
	 * @param array $subtask     Formatted subtask array.
	 * @param array $task        Formatted parent task array.
	 * @param int   $assignee_id New assignee.
	 * @param int   $actor_id    User who assigned the subtask.
	 */
	private function send_subtask_assignment_notice( array $subtask, array $task, int $assignee_id, int $actor_id ): void {
		$title = __( 'Subtask assigned to you', 'softtent-todox' );

		$message = sprintf(
			/* translators: 1: subtask title, 2: task title, 3: user name. */
			__( 'Subtask "%1$s" on "%2$s" was assigned to you by %3$s.', 'softtent-todox' ),
			$subtask['title'] ?? '',
			$task['title'] ?? '',
			$this->actor_name( $actor_id )
		);

		$this->notify( $assignee_id, $title, $message, (int) ( $task['id'] ?? 0 ) );
	}

	/**
	 * Create the in-app notification and, if enabled, send the email.
	 *
	 * @since 0.2.0
	 *
	 * @param int    $user_id Recipient user ID.
	 * @param string $title   Notification title.
	 * @param string $message Notification message.
	 * @param int    $task_id Related task ID (used to build the link).
	 * @param array  $args    Optional overrides: 'link' (SPA router path),
	 *                        'button' (email button label), 'quote' (plain
	 *                        text quoted in the email, e.g. a comment).
	 */
	private function notify( int $user_id, string $title, string $message, int $task_id, array $args = [] ): void {
		// Relative router path — the SPA notification list navigates with it.
		$link   = $args['link'] ?? '/tasks/' . $task_id;
		$button = $args['button'] ?? __( 'View Task', 'softtent-todox' );
		$quote  = $args['quote'] ?? '';

		Notification::create( $user_id, $title, $message, 'info', $link );

		if ( ! $this->emails_enabled() ) {
			return;
		}

		$user = get_userdata( $user_id );

		if ( ! $user || ! is_email( $user->user_email ) ) {
			return;
		}

		$url  = App::get_page_url() . '#' . $link;
		$font = 'font-family:Helvetica,Arial,sans-serif;';

		// Rows + td padding instead of margins, bgcolor button cell — keeps
		// the markup working across email clients (Outlook included).
		$body  = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">';
		$body .= '<tr><td style="padding:0 0 16px;' . $font . 'font-size:14px;line-height:22px;color:#111827;">' . esc_html( $message ) . '</td></tr>';

		if ( '' !== $quote ) {
			$body .= '<tr><td style="padding:0 0 16px;">';
			$body .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>';
			$body .= '<td width="3" bgcolor="#4f46e5" style="border-radius:3px;">&nbsp;</td>';
			$body .= '<td bgcolor="#f4f5f7" style="padding:12px 16px;border-radius:0 6px 6px 0;' . $font . 'font-size:13px;line-height:20px;color:#374151;">' . esc_html( $quote ) . '</td>';
			$body .= '</tr></table>';
			$body .= '</td></tr>';
		}

		$body .= '<tr><td><table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr><td bgcolor="#4f46e5" style="border-radius:6px;">';
		$body .= '<a href="' . esc_url( $url ) . '" style="display:inline-block;padding:10px 18px;' . $font . 'font-size:13px;color:#ffffff;text-decoration:none;"><strong>' . esc_html( $button ) . '</strong></a>';
		$body .= '</td></tr></table></td></tr></table>';

		$this->mailer->send( $user->user_email, $title, $body );
	}

	/**
	 * Assignee + creator of a task, excluding the actor, deduplicated.
	 *
	 * @since 0.2.0
	 *
	 * @param array $task     Formatted task array.
	 * @param int   $actor_id User to exclude.
	 * @return array<int, int>
	 */
	private function recipients_for( array $task, int $actor_id ): array {
		$ids = array_filter(
			[
				(int) ( $task['assignee_id'] ?? 0 ),
				(int) ( $task['creator_id'] ?? 0 ),
			]
		);

		return array_values( array_unique( array_diff( $ids, [ $actor_id ] ) ) );
	}

	/**
	 * Send a "you were assigned" notice.
	 *
	 * @since 0.2.0
	 *
	 * @param int   $task_id     Task ID.
	 * @param array $task        Formatted task array.
	 * @param int   $assignee_id New assignee.
	 * @param int   $actor_id    User who assigned the task.
	 */
	private function send_assignment_notice( int $task_id, array $task, int $assignee_id, int $actor_id ): void {
		$title = __( 'Task assigned to you', 'softtent-todox' );

		$message = sprintf(
			/* translators: 1: task title, 2: user name. */
			__( '"%1$s" was assigned to you by %2$s.', 'softtent-todox' ),
			$task['title'] ?? '',
			$this->actor_name( $actor_id )
		);

		$this->notify( $assignee_id, $title, $message, $task_id );
	}

	/**
	 * Whether email notifications are enabled in settings.
	 *
	 * @since 0.2.0
	 */
	private function emails_enabled(): bool {
		$settings = (array) get_option( Keys::SETTINGS, [] );

		// Default ON so notifications work out of the box.
		return ! isset( $settings['email_notifications'] ) || ! empty( $settings['email_notifications'] );
	}

	/**
	 * Display name for the acting user.
	 *
	 * @since 0.2.0
	 *
	 * @param int $actor_id User ID.
	 */
	private function actor_name( int $actor_id ): string {
		$user = get_userdata( $actor_id );

		return $user ? $user->display_name : __( 'Someone', 'softtent-todox' );
	}

	/**
	 * Turn a status slug into a readable label (in_progress → In Progress).
	 *
	 * @since 0.2.0
	 *
	 * @param string $slug Status slug.
	 */
	private static function humanize( string $slug ): string {
		return ucwords( str_replace( [ '_', '-' ], ' ', $slug ) );
	}
}
