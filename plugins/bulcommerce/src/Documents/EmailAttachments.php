<?php
/**
 * Optionally attaches document PDFs to WooCommerce's customer emails: the
 * current invoice or sales document to the processing, completed and
 * "invoice / order details" emails, and the credit note of the refund to the
 * refund email.
 *
 * Documents are issued before WooCommerce sends the matching email (see
 * Automation), so the email about an event carries the document of that
 * event. A PDF that cannot be generated never stops the email: it goes out
 * without the attachment and the merchant is alerted.
 *
 * The PDFs themselves are written and removed by PdfFiles, which the FluentCart
 * side of this attaches through as well.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Documents;

use BulCommerce\Settings;
use BulCommerce\Support\Alerts;

final class EmailAttachments {

	private const SALE_EMAILS = array( 'customer_processing_order', 'customer_completed_order', 'customer_invoice' );

	private PdfFiles $files;

	public function __construct(
		private ?DocumentRepository $repository = null,
		private ?DocumentService $service = null
	) {
		$this->files = new PdfFiles();
	}

	/** Built on first use, so merely registering the module never constructs the document graph. */
	private function repository(): DocumentRepository {
		return $this->repository ??= new DocumentRepository();
	}

	private function service(): DocumentService {
		return $this->service ??= new DocumentService();
	}

	public function register(): void {
		add_filter( 'woocommerce_email_attachments', array( $this, 'attach' ), 10, 4 );
		add_action( 'woocommerce_email_sent', array( $this, 'cleanup' ) );
		add_action( 'shutdown', array( $this, 'cleanup' ) );
	}

	/**
	 * @param mixed $attachments
	 * @param mixed $email_id
	 * @param mixed $object
	 * @param mixed $email
	 * @return mixed
	 */
	public function attach( $attachments, $email_id = '', $object = null, $email = null ) {
		if ( ! Settings::yes( 'email_attach_pdf' ) || ! $object instanceof \WC_Order || $object instanceof \WC_Order_Refund ) {
			return $attachments;
		}
		$attachments = is_array( $attachments ) ? $attachments : array();
		$this->files->sweep();
		try {
			$documents = $this->documents_for( (string) $email_id, $object, $email );
		} catch ( \Throwable $e ) {
			return $attachments; // never block the order e-mail over a document lookup
		}
		foreach ( $documents as $document ) {
			try {
				$attachments[] = $this->files->write( $document );
			} catch ( \Throwable $e ) {
				Alerts::raise(
					sprintf(
						/* translators: 1: document title, 2: error */
						__( 'The email to the customer was sent without the PDF of %1$s, because the PDF could not be generated: %2$s', 'bulcommerce' ),
						$document->title(),
						$e->getMessage()
					),
					$object
				);
			}
		}
		return $attachments;
	}

	/** @return Document[] */
	public function documents_for( string $email_id, \WC_Order $order, $email = null ): array {
		if ( in_array( $email_id, self::SALE_EMAILS, true ) ) {
			$sale = $this->service()->sale_record( $order->get_id() );
			// A fully credited invoice (e.g. the order was cancelled, then reopened) is not sent again.
			if ( ! $sale || ( DocumentType::INVOICE === $sale->type && $this->service()->is_fully_credited( $sale ) ) ) {
				return array();
			}
			return array( $sale );
		}
		if ( in_array( $email_id, array( 'customer_refunded_order', 'customer_partially_refunded_order' ), true ) ) {
			// The refund this email is about — from the email object (a WC_Order_Refund, or its id in some
			// WooCommerce versions). Only if that is missing do we fall back, and then only to the sole refund:
			// with several we cannot tell which one the email is for, so attach none rather than the wrong one.
			$refund = null;
			if ( is_object( $email ) && isset( $email->refund ) ) {
				$refund = $email->refund instanceof \WC_Order_Refund ? $email->refund : ( is_numeric( $email->refund ) ? wc_get_order( (int) $email->refund ) : null );
			}
			if ( ! $refund instanceof \WC_Order_Refund ) {
				$refunds = $order->get_refunds();
				$refund  = 1 === count( $refunds ) ? $refunds[0] : null;
			}
			$note = $refund instanceof \WC_Order_Refund ? $this->repository()->find_by_source_key( 'credit:refund:' . $refund->get_id() ) : null;
			return $note ? array( $note ) : array();
		}
		return array();
	}

	public function cleanup(): void {
		$this->files->cleanup();
	}
}
