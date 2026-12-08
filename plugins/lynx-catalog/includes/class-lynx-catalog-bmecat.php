<?php
/**
 * BMEcat 1.2 and 2005 writer (T_NEW_CATALOG).
 *
 * @package LynxCatalog
 */

defined( 'ABSPATH' ) || exit;

/**
 * Neutral catalog lines → BMEcat XML. Pure: no WordPress calls. Both versions share the structure;
 * 2005 renames ARTICLE to PRODUCT and AID to PID.
 */
final class Lynx_Catalog_Bmecat {

	const NAMESPACES = array(
		'1.2'  => 'http://www.bmecat.org/XMLSchema/1.2/bmecat_new_catalog',
		'2005' => 'http://www.bmecat.org/bmecat/2005fd',
	);

	/**
	 * Build the file.
	 *
	 * @param array  $header  catalog_id, catalog_version, catalog_name, supplier_name, buyer_name, language (ISO 639-2: fra),
	 *                        currency, timestamp (Y-m-d H:i:s), classification_system (ECLASS-5.1, UNSPSC-13.0…).
	 * @param array  $lines   Neutral lines: sku, name, description, price, tax (rate or null), unit, classification, image, manufacturer, mpn.
	 * @param string $version 1.2 or 2005.
	 * @throws InvalidArgumentException On an unknown version or a product without classification.
	 */
	public static function write( array $header, array $lines, string $version ): string {
		if ( ! isset( self::NAMESPACES[ $version ] ) ) {
			throw new InvalidArgumentException( "Unknown BMEcat version {$version}." ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- never printed raw: Lynx_Catalog_Export escapes it.
		}
		$v12 = '1.2' === $version;
		// Limit: whole file in memory; switch to XMLWriter::openUri() if catalogs outgrow the PHP memory limit.
		$w = new XMLWriter();
		$w->openMemory();
		$w->setIndent( true );
		$w->startDocument( '1.0', 'UTF-8' );
		$w->startElement( 'BMECAT' );
		$w->writeAttribute( 'version', $version );
		$w->writeAttribute( 'xmlns', self::NAMESPACES[ $version ] );
		self::header( $w, $header, $v12 );
		$w->startElement( 'T_NEW_CATALOG' );
		foreach ( $lines as $line ) {
			self::item( $w, $header, $line, $v12 );
		}
		$w->endElement();
		$w->endElement();
		$w->endDocument();
		return $w->outputMemory();
	}

	/**
	 * HEADER block.
	 *
	 * @param XMLWriter $w      Writer.
	 * @param array     $header File header.
	 * @param bool      $v12    BMEcat 1.2.
	 */
	private static function header( XMLWriter $w, array $header, bool $v12 ): void {
		[ $date, $time ] = explode( ' ', $header['timestamp'] );
		$w->startElement( 'HEADER' );
		$w->startElement( 'CATALOG' );
		$w->writeElement( 'LANGUAGE', $header['language'] );
		$w->writeElement( 'CATALOG_ID', $header['catalog_id'] );
		$w->writeElement( 'CATALOG_VERSION', $header['catalog_version'] );
		$w->writeElement( 'CATALOG_NAME', mb_substr( (string) $header['catalog_name'], 0, 100 ) );
		$w->startElement( $v12 ? 'DATETIME' : 'GENERATION_DATE' );
		if ( $v12 ) {
			$w->writeAttribute( 'type', 'generation_date' );
			$w->writeElement( 'DATE', $date );
			$w->writeElement( 'TIME', $time );
		} else {
			$w->text( $date . 'T' . $time );
		}
		$w->endElement();
		$w->writeElement( 'CURRENCY', $header['currency'] );
		$w->endElement();
		if ( '' !== (string) $header['buyer_name'] ) {
			$w->startElement( 'BUYER' );
			$w->writeElement( 'BUYER_NAME', mb_substr( (string) $header['buyer_name'], 0, 50 ) );
			$w->endElement();
		}
		$w->startElement( 'SUPPLIER' );
		$w->writeElement( 'SUPPLIER_NAME', mb_substr( (string) $header['supplier_name'], 0, 50 ) );
		$w->endElement();
		$w->endElement();
	}

	/**
	 * ARTICLE (1.2) or PRODUCT (2005).
	 *
	 * @param XMLWriter $w      Writer.
	 * @param array     $header File header.
	 * @param array     $line   Neutral line.
	 * @param bool      $v12    BMEcat 1.2.
	 * @throws InvalidArgumentException On a product without classification.
	 */
	private static function item( XMLWriter $w, array $header, array $line, bool $v12 ): void {
		$p   = $v12 ? 'ARTICLE' : 'PRODUCT';
		$sku = (string) $line['sku'];
		if ( '' === (string) $line['classification'] ) {
			throw new InvalidArgumentException( "Product {$sku}: a classification code is required." ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- never printed raw: Lynx_Catalog_Export escapes it.
		}
		if ( mb_strlen( $sku ) > 32 ) {
			throw new InvalidArgumentException( "Product {$sku}: BMEcat references are limited to 32 characters." ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- never printed raw: Lynx_Catalog_Export escapes it.
		}
		$w->startElement( $p );
		$w->writeAttribute( 'mode', 'new' );
		$w->writeElement( $v12 ? 'SUPPLIER_AID' : 'SUPPLIER_PID', $sku );

		$w->startElement( $p . '_DETAILS' );
		$w->writeElement( 'DESCRIPTION_SHORT', mb_substr( (string) $line['name'], 0, 80 ) );
		if ( '' !== (string) $line['description'] ) {
			$w->writeElement( 'DESCRIPTION_LONG', $line['description'] );
		}
		if ( '' !== (string) $line['mpn'] ) {
			$w->writeElement( $v12 ? 'MANUFACTURER_AID' : 'MANUFACTURER_PID', mb_substr( (string) $line['mpn'], 0, 50 ) );
		}
		if ( $v12 && '' !== (string) $line['manufacturer'] ) {
			$w->writeElement( 'MANUFACTURER_NAME', mb_substr( (string) $line['manufacturer'], 0, 50 ) );
		}
		$w->endElement();

		$w->startElement( $p . '_FEATURES' );
		$w->writeElement( 'REFERENCE_FEATURE_SYSTEM_NAME', $header['classification_system'] );
		$w->writeElement( 'REFERENCE_FEATURE_GROUP_ID', $line['classification'] );
		$w->endElement();

		$w->startElement( $p . '_ORDER_DETAILS' );
		$w->writeElement( 'ORDER_UNIT', $line['unit'] );
		$w->writeElement( 'CONTENT_UNIT', $line['unit'] );
		$w->writeElement( 'NO_CU_PER_OU', '1' );
		$w->endElement();

		$w->startElement( $p . '_PRICE_DETAILS' );
		$w->startElement( $p . '_PRICE' );
		$w->writeAttribute( 'price_type', 'net_list' );
		$w->writeElement( 'PRICE_AMOUNT', Lynx_Catalog_Cif::price( (float) $line['price'] ) );
		$w->writeElement( 'PRICE_CURRENCY', $header['currency'] );
		if ( null !== $line['tax'] ) {
			$w->writeElement( 'TAX', rtrim( rtrim( sprintf( '%.4F', $line['tax'] ), '0' ), '.' ) );
		}
		$w->endElement();
		$w->endElement();

		if ( '' !== (string) $line['image'] && strlen( (string) $line['image'] ) <= 250 ) {
			$w->startElement( 'MIME_INFO' );
			$w->startElement( 'MIME' );
			$w->writeElement( 'MIME_TYPE', self::mime_type( (string) $line['image'] ) );
			$w->writeElement( 'MIME_SOURCE', $line['image'] );
			$w->writeElement( 'MIME_PURPOSE', 'normal' );
			$w->endElement();
			$w->endElement();
		}
		$w->endElement();
	}

	/**
	 * Image MIME type from its extension.
	 *
	 * @param string $url Image address.
	 */
	private static function mime_type( string $url ): string {
		$ext = preg_match( '/\.(png|gif|webp)(?:[?#]|$)/i', $url, $m ) ? strtolower( $m[1] ) : '';
		return array( 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp' )[ $ext ] ?? 'image/jpeg';
	}
}
