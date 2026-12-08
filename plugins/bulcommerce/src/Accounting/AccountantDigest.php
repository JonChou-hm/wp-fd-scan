<?php
/**
 * Monthly e-mail to the accountant: a summary of the previous month's
 * documents with the document archive (PDF, CSV, Microinvest file) and the NRA
 * audit file attached.
 *
 * Sent once per month, on the chosen day or the first daily run after it; a
 * failed send is reported to the merchant and retried the next day.
 *
 * The same settings hold what every e-mail to the accountant shares (addresses,
 * a copy to the shop administrator, an introduction) and the copies of each
 * issued document (see DocumentCopies).
 *
 * @package BulCommerce
 */

namespace BulCommerce\Accounting;

use BulCommerce\Documents\DocumentRepository;
use BulCommerce\Documents\DocumentType;
use BulCommerce\Nra\AuditCollector;
use BulCommerce\Support\Alerts;
use BulCommerce\Vat\Money;

final class AccountantDigest {

	public const OPTION = 'bulcom_accountant';
	public const CRON   = 'bulcom_accountant_digest';
	public const MAX_ATTACHMENT_BYTES = 15000000;

	public static function settings(): array {
		$stored = get_option( self::OPTION, array() );
		return array_merge(
			array(
				'enabled'          => 'no',
				'emails'           => '',
				'day'              => '3',
				'types'            => array( DocumentType::INVOICE, DocumentType::CREDIT_NOTE, DocumentType::RECEIPT ),
				'nra'              => 'yes',
				'cc_admin'         => 'no',
				'intro'            => '',
				'copy_invoice'     => 'no',
				'copy_credit_note' => 'no',
				'copy_order_pdf'   => 'no',
				'copy_subject'     => '',
				'last_sent'        => '',
				'last_at'          => '',
				'last_error'       => '',
				'failed_month'     => '',
				'failures'         => '0',
			),
			is_array( $stored ) ? $stored : array()
		);
	}

	public static function sanitize( $input ): array {
		$input   = is_array( $input ) ? $input : array();
		$current = self::settings();
		$emails  = array_filter( array_map( 'sanitize_email', preg_split( '/[\s,;]+/', (string) ( $input['emails'] ?? '' ) ) ?: array() ), 'is_email' );
		$out     = array(
			'enabled'          => \BulCommerce\Settings::ticked( $input['enabled'] ?? '' ) ? 'yes' : 'no',
			'emails'           => implode( ', ', array_unique( $emails ) ),
			'day'              => (string) max( 1, min( 28, (int) ( $input['day'] ?? 3 ) ) ),
			// Nothing ticked means every kind, as it does elsewhere: a digest of no documents at all would
			// tell the accountant that a month with invoices in it had none, and the switch above is what
			// turns the digest off.
			'types'            => array_values( array_intersect( (array) ( $input['types'] ?? array() ), DocumentType::all() ) )
				?: array( DocumentType::INVOICE, DocumentType::CREDIT_NOTE, DocumentType::RECEIPT ),
			'nra'              => \BulCommerce\Settings::ticked( $input['nra'] ?? '' ) ? 'yes' : 'no',
			'cc_admin'         => \BulCommerce\Settings::ticked( $input['cc_admin'] ?? '' ) ? 'yes' : 'no',
			'intro'            => mb_substr( sanitize_textarea_field( (string) ( $input['intro'] ?? '' ) ), 0, 2000 ),
			'copy_invoice'     => \BulCommerce\Settings::ticked( $input['copy_invoice'] ?? '' ) ? 'yes' : 'no',
			'copy_credit_note' => \BulCommerce\Settings::ticked( $input['copy_credit_note'] ?? '' ) ? 'yes' : 'no',
			'copy_order_pdf'   => \BulCommerce\Settings::ticked( $input['copy_order_pdf'] ?? '' ) ? 'yes' : 'no',
			'copy_subject'     => mb_substr( sanitize_text_field( (string) ( $input['copy_subject'] ?? '' ) ), 0, 200 ),
			// The settings form does not post these; a send records them through the same option.
			'last_sent'        => array_key_exists( 'last_sent', $input ) ? sanitize_text_field( (string) $input['last_sent'] ) : $current['last_sent'],
			'last_at'          => array_key_exists( 'last_at', $input ) ? sanitize_text_field( (string) $input['last_at'] ) : $current['last_at'],
			'last_error'       => array_key_exists( 'last_error', $input ) ? sanitize_text_field( (string) $input['last_error'] ) : $current['last_error'],
			'failed_month'     => array_key_exists( 'failed_month', $input ) ? sanitize_text_field( (string) $input['failed_month'] ) : (string) ( $current['failed_month'] ?? '' ),
			'failures'         => array_key_exists( 'failures', $input ) ? (string) absint( $input['failures'] ) : (string) ( $current['failures'] ?? '0' ),
		);
		// Switched on again after a pause: from last month on, not every month of the pause at once.
		if ( 'yes' === $out['enabled'] && 'yes' !== $current['enabled'] && ! array_key_exists( 'last_sent', $input ) ) {
			$out['last_sent'] = current_datetime()->modify( 'first day of last month' )->modify( '-1 month' )->format( 'Y-m' );
		}
		if ( '' === $out['emails'] && ( 'yes' === $out['enabled'] || 'yes' === $out['copy_invoice'] || 'yes' === $out['copy_credit_note'] ) ) {
			if ( function_exists( 'add_settings_error' ) ) {
				add_settings_error( self::OPTION, 'bulcom_accountant_emails', __( 'Enter at least one valid e-mail address for the accountant.', 'bulcommerce' ) );
			}
			$out['enabled']          = 'no';
			$out['copy_invoice']     = 'no';
			$out['copy_credit_note'] = 'no';
		}
		return $out;
	}

	/** @return string[] the accountant's addresses */
	public static function recipients( array $s ): array {
		return array_values( array_filter( array_map( 'trim', explode( ',', (string) $s['emails'] ) ), 'is_email' ) );
	}

	/**
	 * Headers of every e-mail to the accountant: HTML, and the shop administrator in copy when chosen.
	 *
	 * @return string[]
	 */
	public static function headers( array $s ): array {
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		$admin   = (string) get_option( 'admin_email', '' );
		if ( 'yes' === $s['cc_admin'] && is_email( $admin ) && ! in_array( strtolower( $admin ), array_map( 'strtolower', self::recipients( $s ) ), true ) ) {
			$headers[] = 'Cc: ' . $admin;
		}
		return $headers;
	}

	/** The merchant's introduction at the top of an e-mail to the accountant. */
	public static function intro_html( array $s ): string {
		$intro = trim( (string) $s['intro'] );
		return '' !== $intro ? wpautop( esc_html( $intro ) ) : '';
	}

	public function register(): void {
		add_action( self::CRON, array( $this, 'maybe_send' ) );
		add_action(
			'init',
			static function () {
				$scheduled = wp_next_scheduled( self::CRON );
				if ( 'yes' === self::settings()['enabled'] ) {
					if ( ! $scheduled ) {
						wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
					}
				} elseif ( $scheduled ) {
					wp_unschedule_hook( self::CRON ); // switched off: nothing to wake up for
				}
			}
		);
	}

	/** Days a month's e-mail is tried before it is skipped. */
	private const MAX_TRIES = 3;

	/**
	 * Writes what a send found out into the settings as they are now (the merchant may have saved
	 * them while the archive was being built).
	 *
	 * @param array<string,string> $changes
	 */
	private static function record( array $changes ): void {
		update_option( self::OPTION, array_merge( self::settings(), $changes ), true ); // small, read on every request
	}

	/** Daily: send last month's e-mail once the chosen day has come. */
	public function maybe_send(): void {
		$s   = self::settings();
		$now = current_datetime();
		if ( 'yes' !== $s['enabled'] || (int) $now->format( 'j' ) < (int) $s['day'] ) {
			return;
		}
		$previous = $now->modify( 'first day of last month' );
		if ( $previous->format( 'Y-m' ) <= $s['last_sent'] ) {
			return;
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 900 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- not allowed on every host; building the archive takes time.
		}
		// Months missed since the last successful send (e.g. mail failed for weeks), oldest first, at most a year.
		$month = '' !== $s['last_sent'] ? new \DateTimeImmutable( $s['last_sent'] . '-01' ) : $previous->modify( '-1 month' );
		for ( $i = 0; $i < 12; $i++ ) {
			$month = $month->modify( 'first day of next month' );
			if ( $month->format( 'Y-m' ) > $previous->format( 'Y-m' ) || ! $this->send( (int) $month->format( 'Y' ), (int) $month->format( 'n' ) ) ) {
				return;
			}
		}
	}

	/** @return bool sent */
	public function send( int $year, int $month ): bool {
		$s     = self::settings();
		$from  = sprintf( '%04d-%02d-01', $year, $month );
		$to    = gmdate( 'Y-m-t', (int) strtotime( $from . ' 00:00:00 UTC' ) );
		$label = sprintf( '%02d.%04d', $month, $year );
		$dir   = trailingslashit( get_temp_dir() ) . 'bulcom-digest-' . wp_generate_password( 16, false );
		$files = array();
		try {
			if ( '' === $s['emails'] ) {
				throw new \RuntimeException( __( 'No e-mail address is set for the accountant.', 'bulcommerce' ) );
			}
			if ( ! @mkdir( $dir, 0700 ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
				throw new \RuntimeException( __( 'The temporary directory is not writable.', 'bulcommerce' ) );
			}
			$documents = ( new DocumentRepository() )->issued_between( $from, $to, $s['types'] );
			$notes     = array();
			// 'built' is filled in as each file is produced, so whatever decides about the links weighs
			// exactly the same files this digest weighed when it decided about the attachments.
			$period    = array( 'from' => $from, 'to' => $to, 'types' => $s['types'], 'year' => $year, 'month' => $month, 'built' => array() );

			try {
				$archive = ( new DocumentArchive() )->build( $from, $to, $s['types'], $dir . '/documents-' . sprintf( '%04d-%02d', $year, $month ) . '.zip' );
				$period['built']['archive'] = $archive['file'];
				// Not attaching means the paid edition is sending a link to it instead (bulcommerce_digest_links),
				// so there is nothing to say about the size.
				if ( self::attach( 'archive', $archive['file'], $period ) ) {
					if ( filesize( $archive['file'] ) <= self::MAX_ATTACHMENT_BYTES ) {
						$files[] = $archive['file'];
					} else {
						$notes[] = __( 'The document archive is too large to attach; download it from BulCommerce → Settings → Document archive.', 'bulcommerce' );
					}
				}
				$notes = array_merge( $notes, $archive['warnings'] );
			} catch ( \RuntimeException $e ) {
				// The summary still goes out (e.g. a month with more documents than one archive holds).
				$notes[] = $e->getMessage() . ' ' . __( 'Download the documents from BulCommerce → Settings → Document archive in shorter periods.', 'bulcommerce' );
			}

			if ( 'yes' === $s['nra'] ) {
				$nra = ( new AuditCollector() )->build( $year, $month );
				if ( $nra->ok() ) {
					// Only attach the file if it was actually written: a failed write (disk full/quota) must not
						// put a missing/empty path into the mail and fail the whole digest — note it instead.
						$nra_path = $dir . '/' . sprintf( 'audit_%04d_%02d.xml', $year, $month );
					if ( false !== file_put_contents( $nra_path, (string) $nra->xml ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
						$period['built']['nra'] = $nra_path;
						if ( self::attach( 'nra', $nra_path, $period ) ) {
							$files[] = $nra_path;
						}
					} else {
						$notes[] = __( 'The NRA audit file could not be saved to attach it (the server disk may be full); the rest of the digest was sent.', 'bulcommerce' );
					}
				} else {
					/* translators: %s: errors */
					$notes[] = sprintf( __( 'The NRA audit file could not be built: %s', 'bulcommerce' ), implode( ' ', $nra->errors ) );
				}
			}

			$sent = wp_mail(
				self::recipients( $s ),
				/* translators: 1: month, 2: shop name */
				sprintf( __( 'Documents for %1$s - %2$s', 'bulcommerce' ), $label, wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ),
				self::body( $label, $documents, $notes, self::intro_html( $s ), self::links( $period ) ),
				self::headers( $s ),
				$files
			);
			if ( ! $sent ) {
				throw new \RuntimeException( __( 'WordPress could not send the e-mail.', 'bulcommerce' ) );
			}
			self::record(
				array(
					'last_sent'    => sprintf( '%04d-%02d', $year, $month ),
					'last_at'      => current_datetime()->format( 'Y-m-d H:i' ),
					'last_error'   => '',
					'failed_month' => '',
					'failures'     => '0',
				)
			);
			return true;
		} catch ( \Throwable $e ) {
			$key      = sprintf( '%04d-%02d', $year, $month );
			$fresh    = self::settings();
			$failures = (string) ( $fresh['failed_month'] ?? '' ) === $key ? (int) ( $fresh['failures'] ?? 0 ) + 1 : 1;
			$record   = array(
				'last_error'   => $e->getMessage(),
				'failed_month' => $key,
				'failures'     => (string) $failures,
			);
			if ( $failures >= self::MAX_TRIES ) {
				// Tried on several days: the next months are not held back by this one any longer.
				$record['last_sent'] = $key;
				/* translators: 1: month, 2: error */
				Alerts::raise( sprintf( __( 'The monthly e-mail to the accountant for %1$s could not be sent after several tries and is skipped; send that month from BulCommerce → Settings → Document archive. Last error: %2$s', 'bulcommerce' ), $label, $e->getMessage() ) );
			} else {
				/* translators: 1: month, 2: error */
				Alerts::raise( sprintf( __( 'The monthly e-mail to the accountant for %1$s was not sent: %2$s', 'bulcommerce' ), $label, $e->getMessage() ) );
			}
			self::record( $record );
			return false;
		} finally {
			foreach ( glob( $dir . '/*' ) ?: array() as $file ) {
				wp_delete_file( $file );
			}
			if ( is_dir( $dir ) ) {
				@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
			}
		}
	}

	/** @param \BulCommerce\Documents\Document[] $documents */
	/**
	 * Whether a file the digest built still travels as an attachment.
	 *
	 * The paid edition answers no for anything it is sending a link to instead, which is how a month too
	 * big for an e-mail still reaches the accountant. The free edition attaches, up to the size an
	 * e-mail can carry.
	 *
	 * @param array<string,mixed> $period
	 */
	private static function attach( string $kind, string $file, array $period ): bool {
		/**
		 * Whether this file is attached to the digest.
		 *
		 * @param bool                $attach
		 * @param string              $kind   'archive' or 'nra'
		 * @param string              $file   the built file
		 * @param array<string,mixed> $period from, to, types, year, month
		 */
		return (bool) apply_filters( 'bulcommerce_digest_attach', true, $kind, $file, $period );
	}

	/**
	 * Files the digest offers as a link rather than as an attachment.
	 *
	 * @param array<string,mixed> $period
	 * @return array<int,array{label:string,url:string}>
	 */
	private static function links( array $period ): array {
		/**
		 * Links the digest carries, each shown as its own line in the e-mail.
		 *
		 * @param array<int,array{label:string,url:string}> $links
		 * @param array<string,mixed>                       $period from, to, types, year, month
		 */
		$links = (array) apply_filters( 'bulcommerce_digest_links', array(), $period );
		return array_values(
			array_filter(
				$links,
				static fn( $link ): bool => is_array( $link ) && '' !== (string) ( $link['label'] ?? '' ) && '' !== (string) ( $link['url'] ?? '' )
			)
		);
	}

	/** @param array<int,array{label:string,url:string}> $links */
	private static function body( string $label, array $documents, array $notes, string $intro = '', array $links = array() ): string {
		$rows = '';
		foreach ( DocumentArchive::summary( $documents, ( new DocumentRepository() )->annulled_among( array_map( static fn( $d ) => $d->id, $documents ) ) ) as $row ) {
			$rows .= sprintf(
				'<tr><td style="padding:4px 8px;border-bottom:1px solid #ddd">%1$s</td><td style="padding:4px 8px;border-bottom:1px solid #ddd;text-align:right">%2$d</td><td style="padding:4px 8px;border-bottom:1px solid #ddd;text-align:right">%3$s</td><td style="padding:4px 8px;border-bottom:1px solid #ddd;text-align:right">%4$s</td><td style="padding:4px 8px;border-bottom:1px solid #ddd;text-align:right">%5$s %6$s</td></tr>',
				esc_html( DocumentType::title_bg( $row['type'] ) ),
				$row['count'],
				esc_html( Money::format( $row['net'] ) ),
				esc_html( Money::format( $row['vat'] ) ),
				esc_html( Money::format( $row['gross'] ) ),
				esc_html( $row['currency'] )
			);
		}
		$html  = '<div style="font-family:Arial,sans-serif;font-size:14px;color:#1d1d1f">' . $intro;
		/* translators: %s: month */
		$html .= '<p>' . esc_html( sprintf( __( 'Documents issued in %s:', 'bulcommerce' ), $label ) ) . '</p>';
		if ( $rows ) {
			$html .= '<table style="border-collapse:collapse"><tr><th style="text-align:left;padding:4px 8px">' . esc_html__( 'Document', 'bulcommerce' ) . '</th><th style="padding:4px 8px">' . esc_html__( 'Count', 'bulcommerce' ) . '</th><th style="padding:4px 8px">' . esc_html__( 'Tax base', 'bulcommerce' ) . '</th><th style="padding:4px 8px">' . esc_html__( 'VAT', 'bulcommerce' ) . '</th><th style="padding:4px 8px">' . esc_html__( 'Total', 'bulcommerce' ) . '</th></tr>' . $rows . '</table>';
		} else {
			$html .= '<p>' . esc_html__( 'No documents were issued.', 'bulcommerce' ) . '</p>';
		}
		// What the e-mail actually carries: attachments, links, or both. Saying "attached" about a link
		// sends the accountant looking for a paperclip that is not there.
		$html .= '<p>' . esc_html(
			$links
				? __( 'The documents as PDF with a register (documents.csv) and the Microinvest import file, and the NRA audit file when it could be built, are behind the links below. Credit notes are counted with negative amounts.', 'bulcommerce' )
				: __( 'Attached: the documents as PDF with a register (documents.csv) and the Microinvest import file, and the NRA audit file when it could be built. Credit notes are counted with negative amounts.', 'bulcommerce' )
		) . '</p>';
		foreach ( $links as $link ) {
			$html .= '<p><a href="' . esc_url( $link['url'] ) . '" style="color:#2563eb">' . esc_html( $link['label'] ) . '</a></p>';
		}
		foreach ( $notes as $note ) {
			$html .= '<p style="color:#b32d2e">' . esc_html( $note ) . '</p>';
		}
		return $html . '</div>';
	}
}
