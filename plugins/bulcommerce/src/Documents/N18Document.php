<?php
/**
 * What Ordinance Н-18 adds to the document of a card payment in an e-shop that
 * uses the alternative regime (Art. 52о): the financial transaction reference,
 * the tax group of each line and the QR code of Appendix 18а.
 *
 * The data is stored in the document snapshot when it is issued; the QR text is
 * built from the snapshot, so it always matches the printed number, date and total.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Documents;

use BulCommerce\Nra\AuditSettings;
use BulCommerce\Settings;
use BulCommerce\Vat\Money;

final class N18Document {

	/** Payment codes of the NRA audit file that are card payments: virtual POS and payment service provider. */
	public const CARD_PAYMENTS = array( 2, 4 );

	/**
	 * Tax groups as Ordinance Н-18 defines them: А — exempt supplies, 0% and
	 * supplies with no VAT charged; Б — 20%; В — liquid fuels; Г — 9%.
	 * Liquid fuels (В) are not something the plugin can tell from a VAT rate;
	 * shops that sell them map their products with the filter below.
	 */
	private const GROUPS = array(
		0    => 'А',
		2000 => 'Б',
		900  => 'Г',
	);

	/** Whether a document of this type for this order gets the Н-18 data. */
	public static function applies( \BulCommerce\Orders\SaleOrder $order, string $type ): bool {
		if ( ! Settings::yes( 'n18_documents' ) || ! in_array( $type, array( DocumentType::INVOICE, DocumentType::RECEIPT ), true ) ) {
			return false;
		}
		$gateway = AuditSettings::gateway( $order->get_payment_method() );
		return $gateway && in_array( $gateway['paym'], self::CARD_PAYMENTS, true );
	}

	/**
	 * The Н-18 part of the snapshot, or null when the e-shop number is missing
	 * (the caller raises an alert; the document is still issued without it).
	 *
	 * @param array<int,array> $lines payload lines
	 * @return array{e_shop_n:string,order_number:string,transaction:string,groups:array<int,string>}|null
	 */
	public static function snapshot( \BulCommerce\Orders\SaleOrder $order, array $lines, bool $vat_registered ): ?array {
		$e_shop = (string) ( AuditSettings::all()['e_shop_n'] ?? '' );
		if ( '' === $e_shop ) {
			return null;
		}
		$groups = array();
		foreach ( $lines as $line ) {
			$bp = (int) ( is_array( $line ) ? ( $line['rate_bp'] ?? 0 ) : 0 );
			if ( ! isset( $groups[ $bp ] ) ) {
				$groups[ $bp ] = self::group_letter( $bp, $vat_registered );
			}
		}
		return array(
			'e_shop_n'     => $e_shop,
			'order_number' => (string) $order->get_order_number(),
			'transaction'  => trim( (string) $order->get_transaction_id() ),
			// The sale as it was paid: for an order in another currency the invoice is converted to euro,
			// but the QR code is reconciled against the financial transaction.
			'total_minor'  => Money::to_minor( (float) $order->get_total() ),
			'currency'     => (string) $order->get_currency(),
			'groups'       => $groups,
		);
	}

	/**
	 * Tax group letter of a VAT rate under Ordinance Н-18 ("" for a rate the
	 * ordinance has no group for, e.g. the VAT rate of another EU country).
	 * A seller who is not registered for VAT charges none, so group А.
	 */
	public static function group_letter( int $rate_bp, bool $vat_registered ): string {
		$letter = $vat_registered ? ( self::GROUPS[ $rate_bp ] ?? '' ) : 'А';
		if ( ! function_exists( 'apply_filters' ) ) {
			return $letter;
		}
		/**
		 * Tax group letter of a VAT rate: А exempt / 0%, Б 20%, В liquid fuels, Г 9%.
		 *
		 * @param string $letter
		 * @param int    $rate_bp        VAT rate in basis points (2000 = 20%).
		 * @param bool   $vat_registered
		 */
		$filtered = (string) apply_filters( 'bulcommerce_n18_tax_group', $letter, $rate_bp, $vat_registered );
		return in_array( $filtered, self::GROUPS, true ) || 'В' === $filtered || '' === $filtered ? $filtered : $letter;
	}

	/**
	 * Requisites of Art. 52о, par. 1, items 3–6 that the document does not carry.
	 * An invoice may replace the separate document only when it has them all
	 * (Art. 52о, par. 3), so what is missing is reported to the merchant.
	 *
	 * @return string[]
	 */
	public static function missing_requisites( array $payload ): array {
		$missing = array();
		$n18     = (array) ( $payload['n18'] ?? array() );
		if ( '' === trim( (string) ( $n18['order_number'] ?? '' ) ) ) {
			$missing[] = __( 'the unique order number', 'bulcommerce' );
		}
		if ( '' === trim( (string) ( $n18['transaction'] ?? '' ) ) ) {
			$missing[] = __( 'the reference number of the financial transaction', 'bulcommerce' );
		}
		if ( '' === trim( (string) ( $payload['payment']['title'] ?? '' ) ) ) {
			$missing[] = __( 'the payment method', 'bulcommerce' );
		}
		$lines = (array) ( $payload['lines'] ?? array() );
		if ( ! $lines ) {
			$missing[] = __( 'the goods or services sold', 'bulcommerce' );
		}
		foreach ( $lines as $line ) {
			if ( '' === self::line_group( $payload, (array) $line ) ) {
				$missing[] = __( 'the tax group of every line', 'bulcommerce' );
				break;
			}
		}
		if ( '' === self::qr_text( $payload ) ) {
			$missing[] = __( 'the QR code', 'bulcommerce' );
		}
		return $missing;
	}

	/**
	 * The QR code text of Appendix 18а for software under Art. 52т:
	 * e-shop number * (empty) * order number * transaction reference * date * time * total.
	 */
	public static function qr_text( array $payload ): string {
		$n18 = (array) ( $payload['n18'] ?? array() );
		if ( empty( $n18['e_shop_n'] ) ) {
			return '';
		}
		$issued = (string) ( $payload['issued_at'] ?? '' );
		$fields = array(
			(string) $n18['e_shop_n'],
			'',
			(string) ( $n18['order_number'] ?? '' ),
			(string) ( $n18['transaction'] ?? '' ),
			substr( $issued, 0, 10 ),
			substr( $issued, 11, 8 ),
			Money::to_decimal( (int) ( $n18['total_minor'] ?? $payload['gross_minor'] ?? 0 ) ),
		);
		// The code is ASCII: anything else in the free-form fields is left out rather than garbled.
		return (string) preg_replace( '/[^\x20-\x7E]/', '', implode( '*', array_map( static fn( string $f ) => str_replace( '*', '', $f ), $fields ) ) );
	}

	/** Tax group letter of a payload line ("" when none). */
	public static function line_group( array $payload, array $line ): string {
		return (string) ( $payload['n18']['groups'][ (int) ( $line['rate_bp'] ?? 0 ) ] ?? '' );
	}
}
