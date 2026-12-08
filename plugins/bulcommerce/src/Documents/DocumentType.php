<?php
/**
 * Document types, their numbering series and legal titles.
 *
 * Titles are Bulgarian constants, not gettext strings: fiscal documents must
 * be issued in Bulgarian regardless of the site or admin language.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Documents;

use BulCommerce\Settings;

final class DocumentType {

	public const INVOICE      = 'invoice';
	public const CREDIT_NOTE  = 'credit_note';
	public const PROFORMA     = 'proforma';
	public const RECEIPT      = 'receipt';
	public const CONFIRMATION = 'confirmation';

	/** Art. 116 of the VAT Act: a wrong document is not corrected or deleted, it is annulled with a protocol. */
	public const ANNULMENT = 'annulment';

	public static function all(): array {
		return array( self::INVOICE, self::CREDIT_NOTE, self::PROFORMA, self::RECEIPT, self::CONFIRMATION, self::ANNULMENT );
	}

	public static function is_valid( string $type ): bool {
		return in_array( $type, self::all(), true );
	}

	/** Documents that record a sale and can be corrected by a credit note. */
	public static function is_sale_record( string $type ): bool {
		return self::INVOICE === $type || self::RECEIPT === $type;
	}

	public static function series( string $type ): string {
		if ( self::CREDIT_NOTE === $type && Settings::yes( 'shared_invoice_series' ) ) {
			return self::INVOICE;
		}
		return $type;
	}

	/** @return string[] distinct series in use */
	public static function all_series(): array {
		return array_values( array_unique( array_map( array( self::class, 'series' ), self::all() ) ) );
	}

	/** Whether the shop calls its sales document a goods note. Without WordPress: the default name. */
	public static function goods_note(): bool {
		return function_exists( 'get_option' ) && Settings::SALES_TITLE_GOODS_NOTE === Settings::get( 'sales_document_title' );
	}

	/**
	 * The title of a document as it was issued.
	 *
	 * Every document carries its own title in its payload, so renaming the sales document later never
	 * renames what is already issued, printed and archived.
	 */
	public static function title_of( Document $document ): string {
		$title = (string) ( $document->payload['title'] ?? '' );
		return '' !== $title ? $title : self::title_bg( $document->type );
	}

	public static function title_bg( string $type ): string {
		return match ( $type ) {
			self::INVOICE      => 'ФАКТУРА',
			self::CREDIT_NOTE  => 'КРЕДИТНО ИЗВЕСТИЕ',
			self::PROFORMA     => 'ПРОФОРМА ФАКТУРА',
			self::RECEIPT      => self::goods_note() ? 'СТОКОВА РАЗПИСКА' : 'ДОКУМЕНТ ЗА ПРОДАЖБА',
			self::CONFIRMATION => 'ПОТВЪРЖДЕНИЕ НА ПОРЪЧКА',
			self::ANNULMENT    => 'ПРОТОКОЛ ЗА АНУЛИРАНЕ',
			default            => '',
		};
	}

	/** Admin-facing, translatable label. */
	public static function label( string $type ): string {
		return match ( $type ) {
			self::INVOICE      => __( 'Invoice', 'bulcommerce' ),
			self::CREDIT_NOTE  => __( 'Credit note', 'bulcommerce' ),
			self::PROFORMA     => __( 'Proforma invoice', 'bulcommerce' ),
			self::RECEIPT      => self::goods_note() ? __( 'Goods note (non-fiscal)', 'bulcommerce' ) : __( 'Sales document (non-fiscal)', 'bulcommerce' ),
			self::CONFIRMATION => __( 'Order confirmation', 'bulcommerce' ),
			self::ANNULMENT    => __( 'Annulment protocol', 'bulcommerce' ),
			default            => $type,
		};
	}

	/** Short label for lists and chips, where the full name does not fit. */
	public static function short_label( string $type ): string {
		return match ( $type ) {
			self::RECEIPT      => self::goods_note() ? __( 'Goods note', 'bulcommerce' ) : __( 'Sales document', 'bulcommerce' ),
			self::PROFORMA     => __( 'Proforma', 'bulcommerce' ),
			self::CONFIRMATION => __( 'Confirmation', 'bulcommerce' ),
			self::ANNULMENT    => __( 'Annulment', 'bulcommerce' ),
			default            => self::label( $type ),
		};
	}

	public static function series_label( string $series ): string {
		if ( self::INVOICE === $series && Settings::yes( 'shared_invoice_series' ) ) {
			return __( 'Invoices and credit notes', 'bulcommerce' );
		}
		return self::label( $series );
	}

	public static function format_number( int $number ): string {
		return str_pad( (string) $number, 10, '0', STR_PAD_LEFT );
	}
}
