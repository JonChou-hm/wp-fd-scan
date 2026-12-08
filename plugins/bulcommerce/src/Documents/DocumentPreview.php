<?php
/**
 * A sample document, drawn the way a real one is drawn, for the settings screen.
 *
 * The seller fills in a logo, a footer, an identification code and two or three switches and has
 * no idea what any of it does to the paper until an order comes in and a document is issued. This
 * builds a document that was never issued - the shop's own seller details, a buyer that does not
 * exist, two lines and a delivery - and renders it with the same template every printed document
 * and every PDF goes through. Nothing is written anywhere; the document has no number of its own
 * and never reaches the table.
 *
 * It takes the settings rather than reading them, so the screen can draw what is typed but not yet
 * saved. The rules that turn those settings into the look of a document live in one place
 * (DocumentService::layout_of()), which both this and every issued document go through.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Documents;

use BulCommerce\Settings;
use BulCommerce\Vat\Line;
use BulCommerce\Vat\Money;

final class DocumentPreview {

	/**
	 * The screen asks for the drawing over AJAX, so it has to be registered where an AJAX request
	 * reaches: the settings screen's own controller is not loaded on admin-ajax.php at all.
	 */
	public function register(): void {
		add_action( 'wp_ajax_bulcom_document_preview', array( $this, 'ajax' ) );
	}

	/**
	 * The sample document, drawn from what is on the screen right now.
	 *
	 * Nothing is saved: the values come from the form as it stands, so the seller sees what the
	 * logo, the footer and the switches do to the paper before deciding to keep them.
	 */
	public function ajax(): void {
		if ( ! current_user_can( \BulCommerce\Admin\AdminApp::CAPABILITY ) || ! check_ajax_referer( 'bulcom_document_preview', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'bulcommerce' ) ), 403 );
		}
		$values = array();
		foreach ( self::FIELDS as $field ) {
			if ( isset( $_POST[ $field ] ) ) {
				$values[ $field ] = sanitize_text_field( wp_unslash( (string) $_POST[ $field ] ) );
			}
		}
		$asked = sanitize_key( wp_unslash( $_POST['doc_type'] ?? '' ) );
		wp_send_json_success( array( 'html' => self::html( $values, DocumentType::is_valid( $asked ) ? $asked : DocumentType::INVOICE ) ) );
	}

	/** The look-related settings: a change to one of these is a change to the paper. */
	public const FIELDS = array( 'document_logo', 'document_footer', 'document_id_code', 'payment_due_days', 'amount_in_words', 'document_subtotals', 'sales_document_title', 'seller_vat_registered', 'n18_documents' );

	/**
	 * The sample document as printable HTML.
	 *
	 * @param array<string,mixed> $values settings in the shape Settings::all() has them; what is
	 *                                    missing is taken from the saved ones, so the screen can
	 *                                    hand over only the fields it shows.
	 * @param string              $type   which document to draw.
	 */
	public static function html( array $values, string $type = DocumentType::INVOICE ): string {
		$document = self::sample( $values, $type );
		$payload  = $document->payload;
		$pdf_url  = ''; // No file behind it: the preview is drawn, not issued.
		$toolbar  = false;
		ob_start();
		include \BULCOMMERCE_DIR . 'templates/document.php';
		return (string) ob_get_clean();
	}

	/**
	 * The document itself: never stored, never numbered out of the real series.
	 *
	 * @param array<string,mixed> $values
	 */
	public static function sample( array $values, string $type = DocumentType::INVOICE ): Document {
		$values    = array_merge( Settings::all(), $values );
		$vat_reg   = Settings::ticked( $values['seller_vat_registered'] ?? '' );
		$rate_bp   = $vat_reg ? 2000 : 0;
		$today     = function_exists( 'current_datetime' ) ? current_datetime()->format( 'Y-m-d' ) : gmdate( 'Y-m-d' );
		$lines     = self::lines( $rate_bp );
		$net       = array_sum( array_column( $lines, 'net_minor' ) );
		$vat       = array_sum( array_column( $lines, 'vat_minor' ) );
		$gross     = array_sum( array_column( $lines, 'gross_minor' ) );
		$title     = DocumentType::title_bg( $type );
		$seller    = array();
		foreach ( array( 'name', 'eik', 'vat_number', 'city', 'address', 'mol', 'iban', 'bank', 'phone', 'email' ) as $key ) {
			$seller[ $key ] = is_scalar( $values[ 'seller_' . $key ] ?? null ) ? (string) $values[ 'seller_' . $key ] : '';
		}
		if ( ! $vat_reg ) {
			$seller['vat_number'] = '';
		}
		// A seller who has filled in nothing yet still gets a document that reads like one.
		$seller['name'] = '' !== trim( $seller['name'] ) ? $seller['name'] : __( 'Your company Ltd', 'bulcommerce' );
		$seller['eik']  = '' !== trim( $seller['eik'] ) ? $seller['eik'] : '831919992';

		$days    = (int) ( is_scalar( $values['payment_due_days'] ?? null ) ? $values['payment_due_days'] : 0 );
		$payload = array(
			'title'          => $title,
			'issue_date'     => $today,
			'tax_event_date' => $today,
			'order_number'   => '4567',
			'order_date'     => $today,
			'currency'       => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'BGN',
			'vat_registered' => $vat_reg,
			'seller'         => $seller,
			'buyer'          => array(
				'is_company' => true,
				'name'       => __( 'Buyer Ltd', 'bulcommerce' ),
				'eik'        => '175074752',
				'vat_number' => $vat_reg ? 'BG175074752' : '',
				'city'       => __( 'Sofia', 'bulcommerce' ),
				'address'    => __( 'Vitosha blvd. 1', 'bulcommerce' ),
				'mol'        => __( 'Ivan Petrov', 'bulcommerce' ),
			),
			'lines'          => $lines,
			'payment'        => array(
				'title'     => __( 'Card', 'bulcommerce' ),
				'paid_date' => $today,
			),
			'author'         => is_scalar( $values['document_author'] ?? null ) ? (string) $values['document_author'] : '',
			'net_minor'      => $net,
			'vat_minor'      => $vat,
			'gross_minor'    => $gross,
		) + DocumentService::layout_of( $values, $type );

		// The due date is the order's business when a document is issued; here the setting alone says it.
		if ( $days > 0 && in_array( $type, array( DocumentType::INVOICE, DocumentType::PROFORMA ), true ) ) {
			$payload['due_date'] = gmdate( 'Y-m-d', strtotime( $today . ' +' . $days . ' days' ) ?: time() );
			unset( $payload['payment']['paid_date'] ); // an invoice with a term is not a paid one
		}

		return Document::from_row(
			array(
				'id'             => 0,
				'doc_type'       => $type,
				'series'         => DocumentType::series( $type ),
				'number'         => 123,
				'order_id'       => 0,
				'shop'           => \BulCommerce\Store::WOO,
				'refund_id'      => null,
				'related_id'     => null,
				'source_key'     => 'preview',
				'issued_at'      => $today . ' 10:30:00',
				'tax_event_date' => $today,
				'currency'       => (string) $payload['currency'],
				'net_minor'      => $net,
				'vat_minor'      => $vat,
				'gross_minor'    => $gross,
				'payload'        => (string) wp_json_encode( $payload ),
			)
		);
	}

	/**
	 * Two goods and a delivery: enough for the subtotals to have something to add up and for the
	 * VAT column to show a rate.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function lines( int $rate_bp ): array {
		$line = static function ( string $name, string $kind, int $gross_minor, float $qty, string $unit ) use ( $rate_bp ): array {
			$net = (int) round( $gross_minor / ( 1 + $rate_bp / 10000 ) );
			return array(
				'name'           => $name,
				'kind'           => $kind,
				'sku'            => '',
				'quantity'       => $qty,
				'unit'           => $unit,
				'rate_bp'        => $rate_bp,
				'unit_net_minor' => (int) round( $net / max( 0.01, $qty ) ),
				'net_minor'      => $net,
				'vat_minor'      => $gross_minor - $net,
				'gross_minor'    => $gross_minor,
			);
		};
		return array(
			$line( __( 'Sample product', 'bulcommerce' ), Line::KIND_PRODUCT, Money::to_minor( 49.90 ), 2, __( 'pcs.', 'bulcommerce' ) ),
			$line( __( 'Another product', 'bulcommerce' ), Line::KIND_PRODUCT, Money::to_minor( 19.90 ), 1, __( 'pcs.', 'bulcommerce' ) ),
			$line( __( 'Delivery by courier', 'bulcommerce' ), Line::KIND_SHIPPING, Money::to_minor( 5.90 ), 1, __( 'pcs.', 'bulcommerce' ) ),
		);
	}
}
