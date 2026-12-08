<?php
/**
 * Email alerting for dead-lettered submissions.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Admin;

use OddevenLeadRouting\Data\SubmissionRepository;
use OddevenLeadRouting\DTO\Submission;

defined( 'ABSPATH' ) || exit;

/**
 * Tells somebody when leads stop arriving, without waiting for them to look.
 *
 * The failure this addresses is specific: a dead-letter queue is only useful to
 * someone who checks it, and nobody checks a queue that is usually empty. A mapping
 * breaks on a Friday, every submission dead-letters, and the first person to notice
 * is a salesperson wondering where the week's leads went.
 *
 * **This is not a nag and does not weaken the zero-nag policy.** It is off by
 * default, it only fires on a state that is actively wrong, it names what to do, and
 * every message is about the site's own data. Zero-nag governs promotion, review
 * prompts and interruptions for our benefit; this is a failure alarm the
 * administrator switched on for theirs.
 *
 * Rate limited to one message an hour, carrying a count. An integration that breaks
 * usually breaks for every submission, and a plugin that emails per failure turns a
 * broken mapping into an inbox flood — after which the alerts get filtered, and the
 * next real one is never seen.
 */
final class DeadLetterAlert {

	/**
	 * Option holding whether alerts are sent.
	 */
	public const OPTION_ENABLED = 'lbsf_alert_enabled';

	/**
	 * Option holding the recipient address.
	 */
	public const OPTION_RECIPIENT = 'lbsf_alert_recipient';

	/**
	 * Transient holding failures seen inside the current window.
	 */
	private const PENDING = 'lbsf_alert_pending';

	/**
	 * Transient marking that a message has been sent recently.
	 */
	private const SENT = 'lbsf_alert_sent';

	/**
	 * How long one alert suppresses the next.
	 */
	private const WINDOW = HOUR_IN_SECONDS;

	/**
	 * Submission store.
	 *
	 * @var SubmissionRepository
	 */
	private $submissions;

	/**
	 * Constructor.
	 *
	 * @param SubmissionRepository $submissions Submission store.
	 */
	public function __construct( SubmissionRepository $submissions ) {
		$this->submissions = $submissions;
	}

	/**
	 * Listen for dead-lettered submissions.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'lbsf_submission_dead', array( $this, 'record' ), 10, 2 );
	}

	/**
	 * Record a failure, and send if the window has elapsed.
	 *
	 * Runs inside the queue worker, so it must not throw: an alert that took the
	 * worker down would stop the retries that might still succeed.
	 *
	 * @param int    $id   Submission id.
	 * @param string $code Stable error code.
	 * @return void
	 */
	public function record( $id, $code = '' ): void {
		try {
			if ( ! $this->is_enabled() ) {
				return;
			}

			$pending = get_transient( self::PENDING );
			$pending = is_array( $pending ) ? $pending : array();

			$pending['count'] = isset( $pending['count'] ) ? (int) $pending['count'] + 1 : 1;
			$pending['codes'] = isset( $pending['codes'] ) && is_array( $pending['codes'] ) ? $pending['codes'] : array();

			$code = (string) $code;

			if ( '' !== $code ) {
				$pending['codes'][ $code ] = ( $pending['codes'][ $code ] ?? 0 ) + 1;
			}

			// Kept longer than the window so a failure arriving just after a send is
			// still counted into the next message rather than lost.
			set_transient( self::PENDING, $pending, 2 * self::WINDOW );

			if ( false !== get_transient( self::SENT ) ) {
				return;
			}

			$this->send( $pending );
		} catch ( \Throwable $error ) {
			unset( $error );
		}
	}

	/**
	 * Whether alerting is on and has somewhere to send to.
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		return (bool) get_option( self::OPTION_ENABLED, 0 ) && '' !== $this->recipient();
	}

	/**
	 * Where alerts go.
	 *
	 * @return string
	 */
	public function recipient(): string {
		$configured = get_option( self::OPTION_RECIPIENT, '' );
		$configured = is_string( $configured ) ? trim( $configured ) : '';

		return is_email( $configured ) ? $configured : '';
	}

	/**
	 * Send one alert covering everything seen in this window.
	 *
	 * @param array<string, mixed> $pending Accumulated failures.
	 * @return void
	 */
	private function send( array $pending ): void {
		$count = isset( $pending['count'] ) ? (int) $pending['count'] : 0;
		$codes = isset( $pending['codes'] ) && is_array( $pending['codes'] ) ? $pending['codes'] : array();

		$subject = sprintf(
			/* translators: 1: site name, 2: number of failed submissions. */
			__( '[%1$s] %2$d form submission(s) did not reach Salesforce', 'oddeven-lead-routing-for-salesforce' ),
			wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
			$count
		);

		$lines = array(
			sprintf(
				/* translators: %d: number of failed submissions. */
				_n(
					'%d form submission could not be delivered to Salesforce and is in the dead-letter queue.',
					'%d form submissions could not be delivered to Salesforce and are in the dead-letter queue.',
					$count,
					'oddeven-lead-routing-for-salesforce'
				),
				$count
			),
			'',
			__( 'The leads are not lost. They are stored and can be replayed once the cause is fixed.', 'oddeven-lead-routing-for-salesforce' ),
			'',
		);

		if ( array() !== $codes ) {
			$lines[] = __( 'Reasons:', 'oddeven-lead-routing-for-salesforce' );

			foreach ( $codes as $code => $times ) {
				$lines[] = sprintf( '  %s (%d)', (string) $code, (int) $times );
			}

			$lines[] = '';
		}

		$total = (int) ( $this->submissions->count_by_status_since( 24 )[ Submission::STATUS_DEAD ] ?? 0 );

		if ( $total > $count ) {
			$lines[] = sprintf(
				/* translators: %d: total failures in the last 24 hours. */
				__( 'In the last 24 hours, %d have failed in total.', 'oddeven-lead-routing-for-salesforce' ),
				$total
			);
			$lines[] = '';
		}

		$lines[] = __( 'Each one records exactly what went wrong, and what to change:', 'oddeven-lead-routing-for-salesforce' );
		$lines[] = admin_url( 'admin.php?page=oddeven-lead-routing&status=' . Submission::STATUS_DEAD );
		$lines[] = '';
		$lines[] = sprintf(
			/* translators: %d: number of minutes. */
			__( 'You will not get another of these for %d minutes, however many more fail. Turn these off under Oddeven Lead Routing settings.', 'oddeven-lead-routing-for-salesforce' ),
			(int) ( self::WINDOW / MINUTE_IN_SECONDS )
		);

		wp_mail( $this->recipient(), $subject, implode( "\n", $lines ) );

		set_transient( self::SENT, time(), self::WINDOW );
		delete_transient( self::PENDING );
	}
}
