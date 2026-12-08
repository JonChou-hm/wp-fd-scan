<?php
/**
 * The invoice reaches the buyer of a FluentCart order.
 *
 * The documents were being issued, numbered and recorded for FluentCart orders from the start, and
 * they went into the audit file and the accountant's archive - but the buyer never saw one. The
 * attachment was hung on WooCommerce's own e-mail filter, and the customer link answers only
 * WooCommerce orders, so a shop selling through FluentCart issued invoices nobody received.
 *
 * FluentCart hands every notification to "fluent_cart/email_notification/mailer" just before it
 * sends, with the order it is about, so the PDF goes on there: the sale document (invoice or sales
 * receipt) on the two e-mails about a new order, and the credit note on the e-mail about a refund.
 *
 * The buyer's links to the same documents go in as well, which WooCommerce's e-mails have had all
 * along. Those have to be added a step later: FluentCart's Mailer gives no way to read the body it
 * has built, and wp_mail is the one place the finished message passes through afterwards. So the
 * block is prepared here, beside the attachment, and put into the message there - for the one
 * message going to this buyer, and never for a later one.
 *
 * The same two switches as on the WooCommerce side decide it (Invoices and documents → PDF
 * attachments, and the links switch beside it), and the same promise holds: a PDF that cannot be
 * made never stops the e-mail. It goes out without the attachment and the merchant is told.
 *
 * @package BulCommerce
 */

namespace BulCommerce\FluentCart\Documents;

use BulCommerce\Documents\Document;
use BulCommerce\Documents\DocumentService;
use BulCommerce\Documents\DocumentType;
use BulCommerce\Documents\PdfFiles;
use BulCommerce\Documents\Viewer;
use BulCommerce\Settings;
use BulCommerce\Store;
use BulCommerce\Support\Alerts;

final class EmailAttachments {

	/** FluentCart's notifications to the buyer about a new order: both carry the sale document. */
	private const SALE_MAILS = array( 'order_placed_customer', 'order_paid_customer' );

	/** And the one about money given back, which carries the credit note of that refund. */
	private const REFUND_MAIL = 'order_refunded_customer';

	/** @var array<int,Document[]> credit notes issued in this request, by FluentCart order id */
	private array $credited = array();

	/**
	 * The links block waiting for the message it belongs to, and the address that message must go to.
	 *
	 * @var array{to:string,html:string,text:string}|null
	 */
	private ?array $links = null;

	private PdfFiles $files;

	public function __construct( private ?DocumentService $service = null ) {
		$this->files = new PdfFiles();
	}

	private function service(): DocumentService {
		return $this->service ??= new DocumentService();
	}

	public function register(): void {
		add_filter( 'fluent_cart/email_notification/mailer', array( $this, 'attach' ), 10, 2 );
		// Which credit note the refund e-mail is about: the one just issued for this refund, in this
		// same request. DocumentEvents issues it on fluent_cart/order_refunded at priority 5 and
		// FluentCart sends the e-mail at 999, so by the time this is asked the note is here. Reading
		// "the newest credit note of the order" instead would send the wrong one to a buyer whose
		// second refund failed to produce a note.
		add_action( 'bulcommerce_document_issued', array( $this, 'remember' ), 10, 1 );
		add_filter( 'wp_mail', array( $this, 'add_links' ), 10, 1 );
		add_action( 'shutdown', array( $this, 'cleanup' ) );
	}

	/**
	 * FluentCart's Mailer for one notification, with the PDFs of this order's documents added.
	 *
	 * @param mixed $mailer  \FluentCart\App\Services\Email\Mailer
	 * @param mixed $context event, mail_name, recipient, notification, data
	 * @return mixed the mailer, always - this filter must never swallow the e-mail
	 */
	public function attach( $mailer, $context = array() ) {
		if ( ! is_object( $mailer ) || ! method_exists( $mailer, 'addAttachment' ) ) {
			return $mailer;
		}
		$context = is_array( $context ) ? $context : array();
		$name    = (string) ( $context['mail_name'] ?? '' );
		if ( 'customer' !== (string) ( $context['recipient'] ?? '' ) ) {
			return $mailer; // the merchant's own copy goes through DocumentCopies, not here
		}
		$this->files->sweep();
		try {
			$order = $this->order_of( $context );
			if ( ! $order ) {
				return $mailer;
			}
			// The two are separate switches, as they are on the WooCommerce side: a shop may want the
			// PDF in the e-mail, or the links, or both, or neither.
			$this->arm_links( $name, $order );
			if ( ! Settings::yes( 'email_attach_pdf' ) ) {
				return $mailer;
			}
			foreach ( $this->documents_for( $name, $order ) as $document ) {
				try {
					$mailer->addAttachment( $this->files->write( $document ) );
				} catch ( \Throwable $e ) {
					Alerts::raise(
						sprintf(
							/* translators: 1: document title, 2: error */
							__( 'The email to the customer was sent without the PDF of %1$s, because the PDF could not be generated: %2$s', 'bulcommerce' ),
							$document->title(),
							$e->getMessage()
						),
						$order
					);
				}
			}
		} catch ( \Throwable $e ) {
			return $mailer; // never hold up the buyer's e-mail over a document lookup
		}
		return $mailer;
	}

	/**
	 * Prepare the links block for the message this notification is about to become.
	 *
	 * Only for the e-mails that are about the order itself, which is where a buyer looks for their
	 * invoice, and never for a notification the merchant has pointed at some other address: the link
	 * carries the order's own secret, so it goes to the buyer or it does not go at all.
	 */
	private function arm_links( string $mail_name, FluentOrder $order ): void {
		$this->links = null;
		if ( ! in_array( $mail_name, array_merge( self::SALE_MAILS, array( self::REFUND_MAIL ) ), true ) ) {
			return;
		}
		if ( ! Settings::yes( 'email_document_links' ) || ! Viewer::links_shown( $order ) ) {
			return;
		}
		$to = strtolower( trim( (string) ( $order->buyer_address()['email'] ?? '' ) ) );
		if ( '' === $to ) {
			return;
		}
		$viewer = new Viewer();
		$html   = $viewer->customer_list( $order );
		$text   = $viewer->customer_list( $order, true );
		if ( '' === $html ) {
			return;
		}
		$this->links = array( 'to' => $to, 'html' => $html, 'text' => $text );
	}

	/**
	 * The finished message, with the buyer's document links in it.
	 *
	 * FluentCart calls wp_mail() immediately after the filter that armed this, so the next message is
	 * that one. It is still checked against the buyer's own address, because a message to anybody else
	 * must not carry the order's secret - and the block is dropped either way, so it can never end up
	 * on a message prepared later in the same request.
	 *
	 * @param mixed $args what wp_mail() was called with
	 * @return mixed
	 */
	public function add_links( $args ) {
		if ( null === $this->links || ! is_array( $args ) ) {
			return $args;
		}
		$links       = $this->links;
		$this->links = null;
		$recipients  = is_array( $args['to'] ?? null ) ? $args['to'] : array( (string) ( $args['to'] ?? '' ) );
		$found       = false;
		foreach ( $recipients as $recipient ) {
			// "Name <address>" as well as a bare address, which is how the Mailer writes a recipient.
			$address = strtolower( trim( (string) $recipient ) );
			if ( str_contains( $address, '<' ) ) {
				$address = trim( substr( $address, strpos( $address, '<' ) + 1 ), '> ' );
			}
			$found = $found || $address === $links['to'];
		}
		if ( ! $found ) {
			return $args;
		}
		$headers = $args['headers'] ?? array();
		$headers = is_array( $headers ) ? implode( "\n", array_map( 'strval', $headers ) ) : (string) $headers;
		$message = (string) ( $args['message'] ?? '' );
		if ( str_contains( strtolower( $headers ), 'text/plain' ) ) {
			$args['message'] = $message . "\n" . $links['text'];
			return $args;
		}
		// Inside the document rather than after it: a mail client is free to ignore anything that
		// follows </body>, and some do.
		$close = strripos( $message, '</body>' );
		$args['message'] = false === $close
			? $message . $links['html']
			: substr( $message, 0, $close ) . $links['html'] . substr( $message, $close );
		return $args;
	}

	/**
	 * The documents this notification should carry.
	 *
	 * @return Document[]
	 */
	public function documents_for( string $mail_name, FluentOrder $order ): array {
		if ( in_array( $mail_name, self::SALE_MAILS, true ) ) {
			$sale = $this->service()->sale_record( $order->get_id(), Store::FLUENT );
			// A fully credited invoice (the order was cancelled, then taken up again) is not sent again.
			if ( ! $sale || ( DocumentType::INVOICE === $sale->type && $this->service()->is_fully_credited( $sale ) ) ) {
				return array();
			}
			return array( $sale );
		}
		if ( self::REFUND_MAIL === $mail_name ) {
			return $this->credited[ $order->get_id() ] ?? array();
		}
		return array();
	}

	/** A document was just issued: a FluentCart credit note is the one its refund e-mail will carry. */
	public function remember( $document = null ): void {
		if ( ! $document instanceof Document || DocumentType::CREDIT_NOTE !== $document->type || Store::FLUENT !== $document->shop ) {
			return;
		}
		$this->credited[ (int) $document->order_id ][] = $document;
	}

	public function cleanup(): void {
		$this->files->cleanup();
		$this->links = null;
	}

	/** @param array<string,mixed> $context */
	private function order_of( array $context ): ?FluentOrder {
		$data = is_array( $context['data'] ?? null ) ? $context['data'] : array();
		if ( ! class_exists( '\FluentCart\App\Models\Order' ) ) {
			return null;
		}
		$order = $data['order'] ?? null;
		if ( ! $order instanceof \FluentCart\App\Models\Order ) {
			return null;
		}
		$id = (int) ( $order->id ?? 0 );
		return $id > 0 ? FluentOrder::find( $id ) : null;
	}
}
