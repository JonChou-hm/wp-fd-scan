<?php
/**
 * A copy of every invoice and credit note to the accountant, as soon as it is issued.
 *
 * The e-mail goes out in a background action, so issuing a document (at the
 * checkout, on a status change or a refund) never waits for the mail server.
 * The invoice copy can carry the order confirmation of the same order when one
 * was issued. A copy that cannot be sent is reported on the order and in the
 * alerts; the document itself is not affected.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Accounting;

use BulCommerce\Documents\Document;
use BulCommerce\Documents\DocumentPdf;
use BulCommerce\Documents\DocumentRepository;
use BulCommerce\Documents\DocumentType;
use BulCommerce\Support\Alerts;
use BulCommerce\Vat\Money;

final class DocumentCopies {

	public const HOOK = 'bulcom_accountant_document_copy';

	public function __construct( private ?DocumentRepository $repository = null ) {}

	/** Built on first use, so merely registering the module never constructs the repository. */
	private function repository(): DocumentRepository {
		return $this->repository ??= new DocumentRepository();
	}

	public function register(): void {
		add_action( 'bulcommerce_document_issued', array( $this, 'queue' ), 20, 2 );
		add_action( self::HOOK, array( $this, 'send_queued' ) );
	}

	/** Whether the settings ask for a copy of this document. */
	public static function wanted( Document $document, ?array $settings = null ): bool {
		$s = $settings ?? AccountantDigest::settings();
		if ( ! AccountantDigest::recipients( $s ) ) {
			return false;
		}
		return match ( $document->type ) {
			DocumentType::INVOICE     => 'yes' === $s['copy_invoice'],
			DocumentType::CREDIT_NOTE => 'yes' === $s['copy_credit_note'],
			// The protocol belongs with the invoice it annuls: the accountant needs both.
			DocumentType::ANNULMENT   => 'yes' === $s['copy_invoice'],
			default                   => false,
		};
	}

	/**
	 * @param mixed $document
	 * @param mixed $order
	 */
	public function queue( $document, $order = null ): void {
		if ( ! $document instanceof Document || ! self::wanted( $document ) ) {
			return;
		}
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::HOOK, array( 'document_id' => $document->id ), 'bulcommerce' );
			return;
		}
		wp_schedule_single_event( time(), self::HOOK, array( $document->id ) );
	}

	/** @param int|array $document_id */
	public function send_queued( $document_id ): void {
		$id       = is_array( $document_id ) ? (int) ( $document_id['document_id'] ?? 0 ) : (int) $document_id;
		$document = $id > 0 ? $this->repository()->find( $id ) : null;
		if ( $document && self::wanted( $document ) ) {
			$this->send( $document );
		}
	}

	/** @return bool sent */
	public function send( Document $document ): bool {
		$s     = AccountantDigest::settings();
		$order = \BulCommerce\Orders\SaleOrders::for_document( $document );
		$dir   = trailingslashit( get_temp_dir() ) . 'bulcom-copy-' . wp_generate_password( 16, false );
		try {
			if ( ! AccountantDigest::recipients( $s ) ) {
				throw new \RuntimeException( __( 'No e-mail address is set for the accountant.', 'bulcommerce' ) );
			}
			// Private to the web server's user: other accounts on a shared /tmp must not read invoices.
			if ( ! @mkdir( $dir, 0700 ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
				throw new \RuntimeException( __( 'The temporary directory is not writable.', 'bulcommerce' ) );
			}
			$files = array( self::write( $dir, $document ) );
			$notes = array();
			if ( DocumentType::INVOICE === $document->type && 'yes' === $s['copy_order_pdf'] ) {
				$confirmation = $this->confirmation( $document->order_id, $document->shop );
				if ( $confirmation ) {
					$files[] = self::write( $dir, $confirmation );
				} else {
					$notes[] = __( 'No order confirmation was issued for this order, so none is attached.', 'bulcommerce' );
				}
			}
			$sent = wp_mail( AccountantDigest::recipients( $s ), self::subject( $s, $document, $order ), self::body( $s, $document, $order, $files, $notes ), AccountantDigest::headers( $s ), $files );
			if ( ! $sent ) {
				throw new \RuntimeException( __( 'WordPress could not send the e-mail.', 'bulcommerce' ) );
			}
			if ( $order ) {
				/* translators: %s: document title */
				$order->add_order_note( sprintf( __( '[BulCommerce] A copy of %s was e-mailed to the accountant.', 'bulcommerce' ), $document->title() ) );
			}
			return true;
		} catch ( \Throwable $e ) {
			/* translators: 1: document title, 2: error */
			Alerts::raise( sprintf( __( 'The copy of %1$s was not e-mailed to the accountant: %2$s', 'bulcommerce' ), $document->title(), $e->getMessage() ), $order );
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

	/** The merchant's subject with its placeholders filled in, or the default one. */
	public static function subject( array $s, Document $document, ?\BulCommerce\Orders\SaleOrder $order ): string {
		$template = trim( (string) $s['copy_subject'] );
		$template = '' !== $template ? $template : '{document_type} № {document_number} - {site_title}';
		$subject  = strtr(
			$template,
			array(
				'{document_type}'   => DocumentType::label( $document->type ),
				'{document_number}' => $document->formatted_number(),
				'{order_number}'    => $order ? (string) $order->get_order_number() : (string) $document->order_id,
				'{site_title}'      => wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
			)
		);
		return trim( (string) preg_replace( '/[\r\n]+/', ' ', $subject ) );
	}

	/** @param string[] $files */
	private static function body( array $s, Document $document, ?\BulCommerce\Orders\SaleOrder $order, array $files, array $notes ): string {
		$cell = 'padding:4px 12px 4px 0;vertical-align:top';
		$rows = array(
			__( 'Document', 'bulcommerce' ) => $document->title(),
			__( 'Order', 'bulcommerce' )    => '№ ' . ( $order ? $order->get_order_number() : $document->order_id ),
			__( 'Issued', 'bulcommerce' )   => $document->issued_at,
			__( 'Total', 'bulcommerce' )    => Money::format( $document->gross_minor ) . ' ' . $document->currency,
		);
		$html = '<div style="font-family:Arial,sans-serif;font-size:14px;color:#1d1d1f">' . AccountantDigest::intro_html( $s ) . '<table style="border-collapse:collapse">';
		foreach ( $rows as $label => $value ) {
			$html .= '<tr><td style="' . $cell . ';color:#64748b">' . esc_html( $label ) . '</td><td style="' . $cell . '">' . esc_html( $value ) . '</td></tr>';
		}
		$html .= '</table><p>' . esc_html__( 'Attached:', 'bulcommerce' ) . ' ' . esc_html( implode( ', ', array_map( 'basename', $files ) ) ) . '</p>';
		foreach ( $notes as $note ) {
			$html .= '<p style="color:#b32d2e">' . esc_html( $note ) . '</p>';
		}
		return $html . '</div>';
	}

	private function confirmation( int $order_id, string $shop = \BulCommerce\Store::WOO ): ?Document {
		$found = null;
		foreach ( $this->repository()->for_order( $order_id, $shop ) as $document ) {
			if ( DocumentType::CONFIRMATION === $document->type ) {
				$found = $document;
			}
		}
		return $found;
	}

	private static function write( string $dir, Document $document ): string {
		$file = $dir . '/' . DocumentPdf::filename( $document );
		if ( false === file_put_contents( $file, ( new DocumentPdf() )->render( $document ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			throw new \RuntimeException( __( 'The temporary file could not be written.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- caught in send() and escaped where it is displayed.
		}
		@chmod( $file, 0600 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_chmod
		return $file;
	}
}
