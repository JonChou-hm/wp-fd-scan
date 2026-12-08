<?php
/**
 * CIF 3.0 writer (SAP Ariba static catalogs).
 *
 * @package LynxCatalog
 */

defined( 'ABSPATH' ) || exit;

/**
 * Neutral catalog lines → CIF 3.0 text. Pure: no WordPress calls.
 */
final class Lynx_Catalog_Cif {

	const FIELDS = array( 'Supplier ID', 'Supplier Part ID', 'Manufacturer Part ID', 'Item Description', 'SPSC Code', 'Unit Price', 'Unit of Measure', 'Manufacturer Name', 'Supplier URL', 'Image', 'Short Name', 'Language', 'Currency' );

	/**
	 * Build the file.
	 *
	 * @param array $header supplier_id, supplier_id_domain, currency, language (en_US form), timestamp (Y-m-d H:i:s).
	 * @param array $lines  Neutral lines: sku, name, description, price, unit, classification, url, image, manufacturer, mpn.
	 * @throws InvalidArgumentException When a value Ariba requires is missing or malformed.
	 */
	public static function write( array $header, array $lines ): string {
		if ( '' === (string) ( $header['supplier_id'] ?? '' ) ) {
			throw new InvalidArgumentException( 'Supplier ID is required.' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- never printed raw: Lynx_Catalog_Export escapes it.
		}
		$rows = '';
		foreach ( $lines as $line ) {
			$rows .= implode( ',', array_map( array( self::class, 'csv' ), self::row( $header, $line ) ) ) . "\r\n";
		}

		$head = array(
			'CIF_I_V3.0',
			'LOADMODE: F',
			'CODEFORMAT: UNSPSC',
			'CURRENCY: ' . $header['currency'],
			'SUPPLIERID_DOMAIN: ' . $header['supplier_id_domain'],
			'CHARSET: UTF-8',
			'ITEMCOUNT: ' . count( $lines ),
			'TIMESTAMP: ' . $header['timestamp'],
			'UNUOM: TRUE',
			'FIELDNAMES: ' . implode( ',', self::FIELDS ),
			'DATA',
		);
		return implode( "\r\n", $head ) . "\r\n" . $rows . "ENDOFDATA\r\n";
	}

	/**
	 * One CSV record, in FIELDS order.
	 *
	 * @param array $header File header.
	 * @param array $line   Neutral line.
	 * @throws InvalidArgumentException On a missing UNSPSC code or a negative price.
	 */
	private static function row( array $header, array $line ): array {
		$sku = (string) $line['sku'];
		if ( ! preg_match( '/^\d{8}$/', (string) $line['classification'] ) ) {
			throw new InvalidArgumentException( "Product {$sku}: an 8-digit UNSPSC code is required." ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- never printed raw: Lynx_Catalog_Export escapes it.
		}
		if ( ! is_finite( (float) $line['price'] ) || $line['price'] < 0 ) {
			throw new InvalidArgumentException( "Product {$sku}: invalid price." ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- never printed raw: Lynx_Catalog_Export escapes it.
		}
		$name = (string) $line['name'];
		return array(
			$header['supplier_id'],
			$sku,
			$line['mpn'],
			'' !== (string) $line['description'] ? $line['description'] : $name,
			$line['classification'],
			self::price( (float) $line['price'] ),
			$line['unit'],
			$line['manufacturer'],
			$line['url'],
			$line['image'],
			mb_substr( $name, 0, 50 ),
			$header['language'],
			$header['currency'],
		);
	}

	/**
	 * One CSV value (RFC 4180): quoted when it holds a comma, a quote, a line break or a space.
	 *
	 * @param mixed $value Value.
	 */
	private static function csv( $value ): string {
		$value = (string) $value;
		return preg_match( '/[",\r\n ]/', $value ) ? '"' . str_replace( '"', '""', $value ) . '"' : $value;
	}

	/**
	 * Price with 2 to 4 decimals, dot separator: 12.50, 0.0425.
	 *
	 * @param float $price Net unit price.
	 */
	public static function price( float $price ): string {
		return preg_replace( '/(\.\d{2}\d*?)0+$/', '$1', sprintf( '%.4F', $price ) );
	}
}
