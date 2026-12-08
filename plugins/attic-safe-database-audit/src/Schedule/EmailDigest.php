<?php
namespace Attic\Schedule;

use Attic\Admin\Menu;

defined( 'ABSPATH' ) || exit;

/**
 * Sends an email digest after a scheduled scan completes.
 *
 * Contains: summary (findings count, autoload total), new vs resolved
 * findings comparison, and a link to the full report.
 */
final class EmailDigest {

	/**
	 * Send the digest email for a completed scan.
	 *
	 * @param int         $scan_id   Completed scan ID.
	 * @param string|null $recipient Override recipient for this send only;
	 *                               falls back to the saved setting.
	 */
	public static function send( int $scan_id, ?string $recipient = null ): void {
		global $wpdb;

		$recipient = null !== $recipient && is_email( $recipient )
			? $recipient
			: self::recipient();

		if ( ! $recipient ) {
			return;
		}

		// One row read; status is checked from the same result.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own tables; single scan lookup, not cacheable.
		$scan = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, started_at, finished_at, status, stats
				FROM {$wpdb->prefix}attic_scans WHERE id = %d",
				$scan_id
			)
		);

		if ( ! $scan || 'done' !== $scan->status ) {
			return;
		}

		$stats = json_decode( (string) $scan->stats, true ) ?? [];

		$previous_id = Comparison::previous_scan_id( $scan_id );
		$comparison  = $previous_id
			? Comparison::compare( $scan_id, $previous_id )
			: [ 'new' => [], 'resolved' => [], 'unchanged' => [] ];

		$site_name  = get_bloginfo( 'name' );
		$site_url   = home_url();
		$report_url = admin_url( 'tools.php?page=' . Menu::PAGE_SLUG . '&view=findings&scan=' . $scan_id );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own tables; per-scan count, not cacheable.
		$findings_count = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->prefix}attic_findings WHERE scan_id = %d",
				$scan_id
			)
		);

		$autoload_bytes = (int) ( $stats['autoload_bloat']['total_bytes'] ?? 0 );
		$autoload_count = (int) ( $stats['autoload_bloat']['total_count'] ?? 0 );

		$new_count      = count( $comparison['new'] );
		$resolved_count = count( $comparison['resolved'] );

		$duration = '';
		if ( $scan->started_at && $scan->finished_at ) {
			$started = strtotime( $scan->started_at );
			$finished = strtotime( $scan->finished_at );
			if ( $started && $finished && $finished > $started ) {
				$seconds = $finished - $started;
				$duration = $seconds >= 60
					? sprintf( '%dm %ds', (int) floor( $seconds / 60 ), $seconds % 60 )
					: sprintf( '%ds', $seconds );
			}
		}

		$body = self::render_body(
			$site_name,
			$scan_id,
			$scan->finished_at,
			$duration,
			$findings_count,
			$autoload_bytes,
			$autoload_count,
			$new_count,
			$resolved_count,
			$comparison['new'],
			$comparison['resolved'],
			$report_url,
			$previous_id
		);

		$subject = sprintf(
			/* translators: 1: site name, 2: scan ID */
			__( '[%1$s] Attic scan #%2$d complete', 'attic-safe-database-audit' ),
			$site_name,
			$scan_id
		);

		$headers = [
			'Content-Type: text/plain; charset=UTF-8',
			sprintf( 'From: %s <%s>', $site_name, get_option( 'admin_email' ) ),
		];

		wp_mail( $recipient, $subject, $body, $headers );
	}

	/**
	 * @param string $site_name
	 * @param int    $scan_id
	 * @param string $finished_at
	 * @param string $duration
	 * @param int    $findings_count
	 * @param int    $autoload_bytes
	 * @param int    $autoload_count
	 * @param int    $new_count
	 * @param int    $resolved_count
	 * @param array  $new_findings
	 * @param array  $resolved_findings
	 * @param string $report_url
	 * @param int|null $previous_id
	 */
	private static function render_body(
		string $site_name,
		int $scan_id,
		string $finished_at,
		string $duration,
		int $findings_count,
		int $autoload_bytes,
		int $autoload_count,
		int $new_count,
		int $resolved_count,
		array $new_findings,
		array $resolved_findings,
		string $report_url,
		?int $previous_id
	): string {
		$lines = [];
		$lines[] = sprintf( 'Attic — Database Audit scan #%d complete', $scan_id );
		$lines[] = str_repeat( '-', 50 );
		$lines[] = '';
		$lines[] = sprintf( 'Site:       %s (%s)', $site_name, home_url() );
		$lines[] = sprintf( 'Completed:  %s', $finished_at ?: 'unknown' );
		if ( $duration ) {
			$lines[] = sprintf( 'Duration:   %s', $duration );
		}
		$lines[] = '';

		$lines[] = 'Summary';
		$lines[] = str_repeat( '-', 50 );
		$lines[] = sprintf( '  Findings:   %d', $findings_count );
		$lines[] = sprintf( '  Autoload:   %s across %d options', size_format( $autoload_bytes ), $autoload_count );
		if ( $previous_id ) {
			$lines[] = sprintf( '  New:        %d finding(s)', $new_count );
			$lines[] = sprintf( '  Resolved:   %d finding(s)', $resolved_count );
		}
		$lines[] = '';

		if ( $new_findings ) {
			$lines[] = 'New findings';
			$lines[] = str_repeat( '-', 50 );
			foreach ( $new_findings as $f ) {
				$size = (int) ( $f['size_bytes'] ?? 0 );
				$lines[] = sprintf(
					'  [%s] %s %s — %s (%s)',
					$f['confidence'] ?? 'review',
					$f['rule'] ?? '',
					$f['target_type'] ?? '',
					$f['target_key'] ?? '',
					size_format( $size )
				);
			}
			$lines[] = '';
		}

		if ( $resolved_findings ) {
			$lines[] = 'Resolved findings';
			$lines[] = str_repeat( '-', 50 );
			foreach ( $resolved_findings as $f ) {
				$size = (int) ( $f['size_bytes'] ?? 0 );
				$lines[] = sprintf(
					'  [%s] %s %s — %s (%s)',
					$f['confidence'] ?? 'review',
					$f['rule'] ?? '',
					$f['target_type'] ?? '',
					$f['target_key'] ?? '',
					size_format( $size )
				);
			}
			$lines[] = '';
		}

		$lines[] = 'Full report: ' . $report_url;
		$lines[] = '';
		$lines[] = '---';
		$lines[] = sprintf( 'Attic %s — %s', \Attic\ATTIC_VERSION, \Attic\ATTIC_URL );

		return implode( "\n", $lines );
	}

	/**
	 * Send a test email to verify the mail system is working.
	 *
	 * @param string|null $override_email Optional email to use instead of saved settings.
	 * @return array{success: bool, message: string}
	 */
	public static function send_test( ?string $override_email = null ): array {
		$recipient = null !== $override_email ? trim( $override_email ) : self::recipient();

		if ( ! $recipient || ! is_email( $recipient ) ) {
			return [
				'success' => false,
				'message' => __( 'Enter a valid email address to send a test email.', 'attic-safe-database-audit' ),
			];
		}

		$site_name = get_bloginfo( 'name' );
		$subject   = sprintf(
			/* translators: %s: site name */
			__( '[%s] Attic — Test email', 'attic-safe-database-audit' ),
			$site_name
		);

		$body = sprintf(
			"Attic — Test email\n%s\n\n%s\n\n%s: %s\n%s: %s",
			str_repeat( '-', 50 ),
			__( 'This is a test email from the Attic plugin. If you received this message, your mail system is working correctly.', 'attic-safe-database-audit' ),
			__( 'Site', 'attic-safe-database-audit' ),
			$site_name . ' (' . home_url() . ')',
			__( 'Time', 'attic-safe-database-audit' ),
			wp_date( 'Y-m-d H:i:s' )
		);

		$headers = [
			'Content-Type: text/plain; charset=UTF-8',
			sprintf( 'From: %s <%s>', $site_name, get_option( 'admin_email' ) ),
		];

		$sent = wp_mail( $recipient, $subject, $body, $headers );

		return $sent
			? [
				'success' => true,
				'message' => sprintf(
					/* translators: %s: recipient email address */
					__( 'WordPress accepted the test email for %s. Check your inbox or mail catcher to confirm delivery.', 'attic-safe-database-audit' ),
					$recipient
				),
			]
			: [
				'success' => false,
				'message' => __( 'wp_mail() returned false. Check your site\'s mail configuration.', 'attic-safe-database-audit' ),
			];
	}

	/**
	 * Handle the AJAX request for sending a test email.
	 */
	public static function ajax_send_test(): void {
		check_ajax_referer( 'attic_admin', 'nonce' );

		if ( ! \Attic\Support\Caps::current_user_can() ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'attic-safe-database-audit' ) ], 403 );
		}

		$test_email = isset( $_POST['test_email'] ) && is_string( $_POST['test_email'] )
			? sanitize_email( wp_unslash( $_POST['test_email'] ) )
			: '';

		$result = self::send_test( $test_email );

		if ( $result['success'] ) {
			wp_send_json_success( $result );
		} else {
			wp_send_json_error( $result );
		}
	}

	/**
	 * Get the email recipient from settings.
	 *
	 * @return string|null Email address, or null if not configured.
	 */
	public static function recipient(): ?string {
		$data = get_option( \Attic\Support\Settings::OPTION, [] );
		$email = is_array( $data ) ? (string) ( $data['schedule_email'] ?? '' ) : '';
		return is_email( $email ) ? $email : null;
	}

	/**
	 * Get the configured schedule frequency.
	 *
	 * @return string 'daily'|'weekly'|'monthly'|'none'
	 */
	public static function frequency(): string {
		$data = get_option( \Attic\Support\Settings::OPTION, [] );
		$freq = is_array( $data ) ? (string) ( $data['schedule_frequency'] ?? 'none' ) : 'none';
		return in_array( $freq, [ 'daily', 'weekly', 'monthly', 'none' ], true ) ? $freq : 'none';
	}

	/**
	 * Register or clear the WP-Cron event based on settings.
	 */
	public static function update_schedule(): void {
		$frequency = self::frequency();
		$event = wp_get_scheduled_event( 'attic_scheduled_scan' );
		if ( 'none' === $frequency ) {
			if ( $event ) {
				wp_clear_scheduled_hook( 'attic_scheduled_scan' );
			}
			return;
		}

		// Preserve the next run on ordinary requests and unrelated settings saves.
		if ( $event && $event->schedule === $frequency ) {
			return;
		}
		$schedules = wp_get_schedules();
		if ( ! isset( $schedules[ $frequency ] ) ) {
			return;
		}
		wp_clear_scheduled_hook( 'attic_scheduled_scan' );
		wp_schedule_event( time() + $schedules[ $frequency ]['interval'], $frequency, 'attic_scheduled_scan' );
	}
}
