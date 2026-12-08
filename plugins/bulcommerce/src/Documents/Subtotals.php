<?php
/**
 * The goods, the delivery and the fees of a document, each added up on its own.
 *
 * Shops whose accountant wants the goods totalled first and the delivery added to that subtotal ask
 * for these rows above the amount to pay. Both renderers (the PDF and the printable page) read them
 * from here, so the two always say the same thing.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Documents;

use BulCommerce\Vat\Line;

final class Subtotals {

	/**
	 * Rows to print above the amount to pay, in the order they are printed.
	 *
	 * Nothing is printed unless the shop asked for it (the flag is frozen on the document as it is
	 * issued) and unless there is something besides the goods: on an order without delivery or a fee
	 * the subtotal would only repeat the total.
	 *
	 * The amounts are in the same terms as the lines above them - net where the seller charges VAT,
	 * the paid amount where it does not - so the rows add up to what follows them: the tax bases, or
	 * the amount to pay.
	 *
	 * @param array $payload the document's payload
	 * @param bool  $vat_reg whether the document was issued with VAT
	 * @return array<int,array{0:string,1:int}>
	 */
	/**
	 * The lines to print in the table of the document.
	 *
	 * With the goods and the delivery shown apart, the delivery and the fees are added up in the rows
	 * above the amount to pay; printed in the table as well, the reader sees them twice and the table
	 * no longer adds up to the subtotal under it. Without that block everything is printed, as always.
	 *
	 * An order that is nothing but delivery keeps its line: a table with no rows at all would be a
	 * document that says what was paid and not for what.
	 *
	 * @param array $payload the document's payload
	 * @param bool  $vat_reg whether the document was issued with VAT
	 * @return array<int,mixed>
	 */
	public static function lines( array $payload, bool $vat_reg ): array {
		$all = array_values( (array) ( $payload['lines'] ?? array() ) );
		if ( ! self::rows( $payload, $vat_reg ) ) {
			return $all;
		}
		$goods = array_values(
			array_filter(
				$all,
				static fn( $line ): bool => Line::KIND_PRODUCT === (string) ( ( (array) $line )['kind'] ?? Line::KIND_PRODUCT )
			)
		);
		return $goods ?: $all;
	}

	public static function rows( array $payload, bool $vat_reg ): array {
		if ( empty( $payload['subtotals'] ) ) {
			return array();
		}
		$key    = $vat_reg ? 'net_minor' : 'gross_minor';
		$suffix = $vat_reg ? ' без ДДС' : '';
		$sums   = array( Line::KIND_PRODUCT => 0, Line::KIND_SHIPPING => 0, Line::KIND_FEE => 0 );
		foreach ( (array) ( $payload['lines'] ?? array() ) as $line ) {
			$line = (array) $line;
			$kind = (string) ( $line['kind'] ?? Line::KIND_PRODUCT );
			if ( isset( $sums[ $kind ] ) ) {
				$sums[ $kind ] += (int) ( $line[ $key ] ?? 0 );
			}
		}
		if ( 0 === $sums[ Line::KIND_SHIPPING ] && 0 === $sums[ Line::KIND_FEE ] ) {
			return array();
		}
		$rows = array( array( 'Стойност на стоките' . $suffix, $sums[ Line::KIND_PRODUCT ] ) );
		if ( 0 !== $sums[ Line::KIND_SHIPPING ] ) {
			$rows[] = array( 'Доставка' . $suffix, $sums[ Line::KIND_SHIPPING ] );
		}
		if ( 0 !== $sums[ Line::KIND_FEE ] ) {
			$rows[] = array( 'Такси' . $suffix, $sums[ Line::KIND_FEE ] );
		}
		return $rows;
	}
}
