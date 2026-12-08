<?php
/**
 * Builds ErpNet.FP receipt and reversal requests from document lines.
 *
 * Request fields follow ErpNet.FP's published protocol (PROTOCOL.md):
 * uniqueSaleNumber, items {text, quantity, unitPrice, taxGroup}, payments
 * {amount, paymentType}, operator / operatorPassword; a reversal adds reason,
 * receiptNumber, receiptDateTime and fiscalMemorySerialNumber of the original.
 *
 * Prices on a fiscal receipt include VAT. The items must add up to exactly
 * what is paid, so a line whose total is not quantity × a price in cents is
 * printed as one item "name × quantity" at its total.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Fiscal;

use BulCommerce\Vat\CalculationException;
use BulCommerce\Vat\Money;

final class ReceiptBuilder {

	public const USN_PATTERN = '/^[A-Z]{2}[0-9]{6}-[A-Z0-9]{4}-[0-9]{7}$/';

	/**
	 * @param array<int,int> $tax_groups rate in basis points => device tax group (1–8)
	 */
	public function __construct(
		private array $tax_groups,
		private int $text_max = 22,
		private string $operator = '',
		private string $operator_password = ''
	) {}

	/** Unique sale number: device serial, 4-character point-of-sale code, 7-digit sequence. */
	public static function usn( string $device_serial, string $pos_code, int $sequence ): string {
		$usn = strtoupper( trim( $device_serial ) ) . '-' . strtoupper( trim( $pos_code ) ) . '-' . str_pad( (string) $sequence, 7, '0', STR_PAD_LEFT );
		if ( ! preg_match( self::USN_PATTERN, $usn ) ) {
			throw new CalculationException( sprintf( 'The unique sale number %s is not valid: the device serial must be 2 letters and 6 digits and the point-of-sale code 4 letters or digits.', $usn ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		return $usn;
	}

	/**
	 * @param array<int,array{name:string,quantity:string,rate_bp:int,gross_minor:int}> $lines document lines
	 */
	public function receipt( string $usn, array $lines, string $payment_type ): array {
		$items = $this->items( $lines );
		$total = array_sum( array_column( $items, '_minor' ) );
		return $this->credentials(
			array(
				'uniqueSaleNumber' => $usn,
				'items'            => array_map( static fn( array $i ) => array_diff_key( $i, array( '_minor' => 0 ) ), $items ),
				'payments'         => array(
					array(
						'amount'      => (float) Money::to_decimal( $total ),
						'paymentType' => $payment_type,
					),
				),
			)
		);
	}

	/**
	 * Reversal of a printed receipt with exactly the items and payments it had.
	 *
	 * @param array{usn:string,receipt_number:string,receipt_datetime:string,fiscal_memory:string,items:array,payments:array} $original
	 */
	public function reversal( array $original, string $reason ): array {
		if ( ! in_array( $reason, array( 'operator-error', 'refund', 'tax-base-reduction' ), true ) ) {
			throw new \InvalidArgumentException( 'Unknown reversal reason.' );
		}
		if ( empty( $original['items'] ) || empty( $original['payments'] ) ) {
			throw new CalculationException( 'The printed receipt\'s items are not recorded, so it cannot be reversed from here.' );
		}
		return $this->credentials(
			array(
				'uniqueSaleNumber'         => $original['usn'],
				'reason'                   => $reason,
				'receiptNumber'            => $original['receipt_number'],
				'receiptDateTime'          => $original['receipt_datetime'],
				'fiscalMemorySerialNumber' => $original['fiscal_memory'],
				'items'                    => array_values( $original['items'] ),
				'payments'                 => array_values( $original['payments'] ),
			)
		);
	}

	/**
	 * Reversal of part of a printed receipt: the lines given back, paid back the way the
	 * receipt was paid.
	 *
	 * @param array<int,array{name:string,quantity:string,rate_bp:int,gross_minor:int}> $lines
	 */
	public function partial_reversal( array $original, array $lines, string $reason ): array {
		if ( ! in_array( $reason, array( 'operator-error', 'refund', 'tax-base-reduction' ), true ) ) {
			throw new \InvalidArgumentException( 'Unknown reversal reason.' );
		}
		$items = $this->items( $lines );
		$total = array_sum( array_column( $items, '_minor' ) );
		return $this->credentials(
			array(
				'uniqueSaleNumber'         => $original['usn'],
				'reason'                   => $reason,
				'receiptNumber'            => $original['receipt_number'],
				'receiptDateTime'          => $original['receipt_datetime'],
				'fiscalMemorySerialNumber' => $original['fiscal_memory'],
				'items'                    => array_map( static fn( array $i ) => array_diff_key( $i, array( '_minor' => 0 ) ), $items ),
				'payments'                 => array(
					array(
						'amount'      => (float) Money::to_decimal( $total ),
						'paymentType' => (string) ( $original['payments'][0]['paymentType'] ?? 'cash' ),
					),
				),
			)
		);
	}

	/** @return array<int,array<string,mixed>> */
	private function items( array $lines ): array {
		$items = array();
		foreach ( $lines as $line ) {
			$gross = (int) $line['gross_minor'];
			if ( 0 === $gross ) {
				continue;
			}
			if ( $gross < 0 ) {
				throw new CalculationException( sprintf( 'The line "%s" is negative; a fiscal receipt cannot print it. Put the discount into the product prices.', $line['name'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
			}
			$group = $this->tax_groups[ (int) $line['rate_bp'] ] ?? null;
			if ( null === $group || $group < 1 || $group > 8 ) {
				throw new CalculationException( sprintf( 'No fiscal tax group is set for %s%% VAT.', rtrim( rtrim( number_format( $line['rate_bp'] / 100, 2, '.', '' ), '0' ), '.' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
			}
			$quantity = (float) $line['quantity'];
			$name     = self::text( (string) $line['name'] );
			$exact    = $quantity > 0 && abs( $quantity * 1000 - round( $quantity * 1000 ) ) < 0.0001;
			$unit     = $exact ? (int) round( $gross / $quantity ) : 0;
			if ( $exact && Money::div_round( (int) round( $unit * $quantity * 1000 ), 1000 ) === $gross ) {
				$item = array(
					'text'      => rtrim( mb_substr( $name, 0, $this->text_max ) ),
					'quantity'  => round( $quantity, 3 ),
					'unitPrice' => (float) Money::to_decimal( $unit ),
				);
			} else {
				$suffix = ' x' . rtrim( rtrim( number_format( $quantity, 3, '.', '' ), '0' ), '.' );
				$item   = array(
					'text'      => rtrim( mb_substr( $name, 0, max( 1, $this->text_max - mb_strlen( $suffix ) ) ) ) . $suffix,
					'quantity'  => 1,
					'unitPrice' => (float) Money::to_decimal( $gross ),
				);
			}
			$items[] = $item + array(
				'taxGroup' => $group,
				'_minor'   => $gross,
			);
		}
		if ( ! $items ) {
			throw new CalculationException( 'There is nothing to print on the receipt.' );
		}
		return $items;
	}

	private function credentials( array $request ): array {
		if ( '' !== $this->operator ) {
			$request['operator']         = $this->operator;
			$request['operatorPassword'] = $this->operator_password;
		}
		return $request;
	}

	private static function text( string $text ): string {
		$text = (string) preg_replace( '/[\x00-\x1F\x7F]+|\s+/u', ' ', function_exists( 'wp_strip_all_tags' ) ? wp_strip_all_tags( $text ) : (string) preg_replace( '/<[^>]*>/', '', $text ) );
		return '' !== trim( $text ) ? trim( $text ) : '-';
	}
}
