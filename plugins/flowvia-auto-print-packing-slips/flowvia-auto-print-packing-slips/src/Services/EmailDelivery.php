<?php
/**
 * Sends print jobs for email printers: the packing slip as a PDF attachment to the printer's
 * email address, through the site's normal mail (wp_mail). The printer maker's cloud service
 * (e.g. Epson Connect) then prints the attachment.
 *
 * The PDF is created in memory and attached directly; no file is written to disk.
 * Sending runs in the background (Action Scheduler), so checkout never waits for email.
 * A failed send is retried twice (after 1 and 5 minutes) and then marked failed.
 * "Sent" means the mail server accepted the email; the printer service gives no confirmation.
 *
 * @package Flowvia\AutoPrintPackingSlips
 */

namespace Flowvia\AutoPrintPackingSlips\Services;

use Flowvia\AutoPrintPackingSlips\Framework\Plugin;
use Flowvia\AutoPrintPackingSlips\Slip\PackingSlip;
use Flowvia\AutoPrintPackingSlips\Storage\Jobs;
use Flowvia\AutoPrintPackingSlips\Storage\Printers;

defined( 'ABSPATH' ) || exit;

final class EmailDelivery {

	public const JOB = 'send_email';

	/** Seconds to wait before each retry. */
	private const RETRY_DELAYS = array( MINUTE_IN_SECONDS, 5 * MINUTE_IN_SECONDS );

	public function __construct( private Plugin $plugin ) {}

	public function register(): void {
		$this->plugin->queue()->handle( self::JOB, array( $this, 'handle' ) );
	}

	/** Queues sending of a job in the background. */
	public function dispatch( int $job_id, int $attempt = 0, int $delay = 0 ): void {
		$this->plugin->queue()->dispatch(
			self::JOB,
			array(
				'job'     => $job_id,
				'attempt' => $attempt,
			),
			$delay
		);
	}

	/** @param array{job?: int, attempt?: int} $payload */
	public function handle( array $payload ): void {
		$job = Jobs::get( (int) ( $payload['job'] ?? 0 ) );
		if ( ! $job || 'pending' !== $job['status'] ) {
			return; // Deleted, cancelled or already sent.
		}
		$printer = Printers::get( $job['printer_id'] );
		if ( ! $printer ) {
			$this->fail( $job, $printer, __( 'The printer no longer exists.', 'flowvia-auto-print-packing-slips' ) );
			return;
		}
		if ( ! $printer['enabled'] ) {
			return; // Stays waiting; the job can be reprinted once the printer is enabled.
		}
		if ( ! PackingSlip::is_payload( (string) $job['payload'] ) ) {
			$this->fail( $job, $printer, __( 'This job has no packing slip to send.', 'flowvia-auto-print-packing-slips' ) );
			return;
		}

		if ( ! Jobs::claim( (int) $job['id'] ) ) {
			return; // Another worker claimed it, or the job was cancelled/deleted.
		}

		Jobs::update( (int) $job['id'], array( 'printer_name' => (string) $printer['name'] ) );
		$error = $this->send( $printer, PackingSlip::from_payload( (string) $job['payload'] ) );
		if ( '' === $error ) {
			Jobs::update(
				$job['id'],
				array(
					'status'     => 'sent',
					'printed_at' => current_time( 'mysql', true ),
					'error'      => '',
				)
			);
			$this->plugin->logger()->info(
				'Sent job {job} to printer {printer} by email.',
				array(
					'job'     => $job['id'],
					'printer' => $printer['name'],
				)
			);
			$this->order_note( $job, $printer, '' );
			do_action( 'flowvia_auto_print_packing_slips_job_printed', $job, $printer, 'sent' );
			return;
		}

		$attempt = (int) ( $payload['attempt'] ?? 0 );
		if ( isset( self::RETRY_DELAYS[ $attempt ] ) ) {
			Jobs::update(
				$job['id'],
				array(
					'status' => 'pending',
					/* translators: %s: error message */
					'error'  => mb_substr( sprintf( __( 'Sending failed, retrying: %s', 'flowvia-auto-print-packing-slips' ), $error ), 0, 255 ),
				)
			);
			$this->plugin->logger()->warning(
				'Could not send job {job} to printer {printer}, retrying: {error}',
				array(
					'job'     => $job['id'],
					'printer' => $printer['name'],
					'error'   => $error,
				)
			);
			$this->dispatch( $job['id'], $attempt + 1, self::RETRY_DELAYS[ $attempt ] );
			return;
		}
		$this->fail( $job, $printer, $error );
	}

	/**
	 * The email address the site sends from, as far as WordPress knows it. Mail plugins and
	 * some hosts change it later, so the admin screen shows it as a hint only.
	 */
	public static function sender(): string {
		$host = (string) wp_parse_url( network_home_url(), PHP_URL_HOST );
		$host = str_starts_with( $host, 'www.' ) ? substr( $host, 4 ) : $host;
		return (string) apply_filters( 'wp_mail_from', 'wordpress@' . $host ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- core filter.
	}

	/**
	 * Sends the packing slip. The PDF is created in memory and attached to the email directly
	 * (PHPMailer string attachment), so no file is ever written to disk.
	 *
	 * @return string Empty on success, else the error.
	 */
	private function send( array $printer, PackingSlip $slip ): string {
		$pdf      = $slip->to_pdf();
		$name     = $slip->file_name();
		$attached = false;
		$error    = '';

		$capture = static function ( \WP_Error $e ) use ( &$error ): void {
			$error = $e->get_error_message();
		};
		$prepare = static function ( $phpmailer ) use ( $pdf, $name, &$attached ): void {
			if ( ! is_object( $phpmailer ) || $attached || ! method_exists( $phpmailer, 'addStringAttachment' ) ) {
				return;
			}
			// PHPMailer refuses an email without text unless told otherwise.
			if ( property_exists( $phpmailer, 'AllowEmpty' ) ) {
				$phpmailer->AllowEmpty = true; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
			}
			$attached = (bool) $phpmailer->addStringAttachment( $pdf, $name, 'base64', 'application/pdf' );
		};

		/**
		 * Filters the email sent to an email printer.
		 *
		 * @param array{to: string, subject: string, message: string, headers: string[]} $mail
		 * @param array       $printer
		 * @param PackingSlip $slip
		 */
		$mail = (array) apply_filters(
			'flowvia_auto_print_packing_slips_printer_email',
			array(
				'to'      => $printer['email'],
				'subject' => $slip->title(),
				// Printer services print the email text too: an empty body prints only the PDF.
				'message' => '',
				'headers' => array( 'Content-Type: text/plain; charset=UTF-8' ),
			),
			$printer,
			$slip
		);

		add_action( 'wp_mail_failed', $capture );
		add_action( 'phpmailer_init', $prepare );
		try {
			$sent = wp_mail( (string) $mail['to'], (string) $mail['subject'], (string) $mail['message'], (array) $mail['headers'] );
		} catch ( \Throwable $e ) {
			return $e->getMessage();
		} finally {
			remove_action( 'wp_mail_failed', $capture );
			remove_action( 'phpmailer_init', $prepare );
		}

		if ( ! $sent ) {
			return '' !== $error ? $error : __( 'The site could not send the email. Check that your site can send email (an SMTP plugin often helps).', 'flowvia-auto-print-packing-slips' );
		}
		if ( ! $attached ) {
			// A mail plugin replaced WordPress's mailer, so the PDF could not be attached.
			return __( 'The email was sent without the packing slip, because a mail plugin on your site replaces the WordPress mailer. Use an SMTP plugin that works with the WordPress mailer.', 'flowvia-auto-print-packing-slips' );
		}
		return '';
	}

	private function fail( array $job, ?array $printer, string $error ): void {
		Jobs::update(
			$job['id'],
			array(
				'status' => 'failed',
				'error'  => mb_substr( $error, 0, 255 ),
			)
		);
		$this->plugin->logger()->error(
			'Could not send job {job} by email: {error}',
			array(
				'job'   => $job['id'],
				'error' => $error,
			)
		);
		if ( $printer ) {
			$this->order_note( $job, $printer, $error );
			do_action( 'flowvia_auto_print_packing_slips_job_failed', $job, $printer, $error );
		}
	}

	private function order_note( array $job, array $printer, string $error ): void {
		if ( ! $job['order_id'] || 'test' === $job['source'] || ! $this->plugin->settings()->get( 'order_notes' ) ) {
			return;
		}
		$order = wc_get_order( $job['order_id'] );
		if ( ! $order ) {
			return;
		}
		$order->add_order_note(
			'' === $error
				/* translators: %s: printer name */
				? sprintf( __( 'Packing slip sent to %s by email.', 'flowvia-auto-print-packing-slips' ), $printer['name'] )
				/* translators: 1: printer name, 2: error message */
				: sprintf( __( 'Packing slip could not be sent to %1$s: %2$s', 'flowvia-auto-print-packing-slips' ), $printer['name'], $error )
		);
	}
}
