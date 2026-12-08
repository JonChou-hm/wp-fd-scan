<?php
/**
 * ZIP archive of the documents issued in a period, for the accountant or for
 * safekeeping: every document as PDF (in a folder per type), a CSV register
 * with the figures per VAT rate, and the Microinvest import file of the period.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Accounting;

use BulCommerce\Documents\Document;
use BulCommerce\Documents\DocumentPdf;
use BulCommerce\Documents\DocumentRepository;
use BulCommerce\Documents\DocumentType;
use BulCommerce\Shipping\Transliteration;
use BulCommerce\Vat\Money;

final class DocumentArchive {

	public const MAX_DOCUMENTS = 3000;

	private DocumentRepository $repository;

	public function __construct( ?DocumentRepository $repository = null ) {
		$this->repository = $repository ?? new DocumentRepository();
	}

	/**
	 * Writes the archive to a file.
	 *
	 * @param string[] $types document types to include
	 * @return array{file:string,documents:int,warnings:string[]}
	 * @throws \RuntimeException When the archive cannot be written or the period has too many documents.
	 */
	public function build( string $from, string $to, array $types, string $file ): array {
		if ( ! class_exists( \ZipArchive::class ) ) {
			throw new \RuntimeException( __( 'The PHP zip extension is not available on this server, so no archive can be built.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		$documents = $this->repository->issued_between( $from, $to, $types, self::MAX_DOCUMENTS + 1 );
		if ( count( $documents ) > self::MAX_DOCUMENTS ) {
			/* translators: %d: maximum number of documents */
			throw new \RuntimeException( sprintf( __( 'The period has more than %d documents; choose a shorter period.', 'bulcommerce' ), self::MAX_DOCUMENTS ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $file, \ZipArchive::CREATE | \ZipArchive::OVERWRITE ) ) {
			throw new \RuntimeException( __( 'The archive file could not be created.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}

		// Each PDF goes to a file first: the archive then holds files, not every PDF in memory until
		// it is closed (a month of thousands of documents), and the time limit is raised for them.
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 900 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- not allowed on every host.
		}
		$parts = $file . '-parts';
		if ( ! is_dir( $parts ) && ! @mkdir( $parts, 0700 ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
			throw new \RuntimeException( __( 'The archive file could not be created.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		// The PDFs hold customer data: removed even when the request is cut off (a timeout) midway.
		register_shutdown_function( array( self::class, 'remove_parts' ), $parts );
		$written  = array();
		$warnings = array();
		$pdf      = new DocumentPdf();
		foreach ( $documents as $i => $document ) {
			try {
				$part = $parts . '/' . $i . '.pdf';
				// A failed write (disk full, no quota) does not throw, so check it: otherwise a 0-byte
				// PDF is added to the archive and the accountant finds it empty weeks later.
				if ( false === file_put_contents( $part, $pdf->render( $document ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
					/* translators: %s: document */
					$warnings[] = sprintf( __( 'No PDF for %s: the file could not be written (the server may be out of disk space).', 'bulcommerce' ), $document->title() );
					continue;
				}
				$written[] = $part;
				$zip->addFile( $part, self::folder( $document ) . '/' . DocumentPdf::filename( $document ) );
			} catch ( \Throwable $e ) {
				/* translators: 1: document, 2: error */
				$warnings[] = sprintf( __( 'No PDF for %1$s: %2$s', 'bulcommerce' ), $document->title(), $e->getMessage() );
			}
		}
		// Annulled documents stay in the register, marked, and out of every total.
		$annulled = $this->repository->annulled_among( array_map( static fn( Document $d ) => $d->id, $documents ) );
		$zip->addFromString( 'documents.csv', self::csv( $documents, $annulled ) );

		$accounting = array_values( array_filter( $documents, static fn( Document $d ) => in_array( $d->type, array( DocumentType::INVOICE, DocumentType::CREDIT_NOTE ), true ) ) );
		if ( $accounting ) {
			// The same kinds of document as the archive (only credit notes chosen: only credit notes).
			$export = MicroinvestPage::export( $from, $to, array_values( array_intersect( $types, array( DocumentType::INVOICE, DocumentType::CREDIT_NOTE ) ) ) );
			if ( $export['lines'] > 0 ) {
				$zip->addFromString( 'microinvest/Import.txt', $export['content'] );
			}
			$warnings = array_merge( $warnings, $export['warnings'] );
		}
		$zip->addFromString( 'README.txt', self::readme( $from, $to, $documents, $warnings, $annulled ) );
		$closed = $zip->close();
		foreach ( $written as $part ) {
			wp_delete_file( $part );
		}
		@rmdir( $parts ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		if ( ! $closed ) {
			throw new \RuntimeException( __( 'The archive file could not be written.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		return array(
			'file'      => $file,
			'documents' => count( $documents ),
			'warnings'  => $warnings,
		);
	}

	/** Removes the folder of PDF parts, whatever is left in it. */
	public static function remove_parts( string $parts ): void {
		if ( ! is_dir( $parts ) ) {
			return;
		}
		foreach ( (array) glob( $parts . '/*.pdf' ) as $part ) {
			wp_delete_file( (string) $part );
		}
		@rmdir( $parts ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}

	/**
	 * Totals per document type: count, net, VAT and gross in euro (credit notes negative).
	 *
	 * @param Document[] $documents
	 * @return array<string,array{count:int,net:int,vat:int,gross:int,currency:string}>
	 */
	public static function summary( array $documents, array $annulled = array() ): array {
		$out = array();
		foreach ( $documents as $d ) {
			if ( isset( $annulled[ $d->id ] ) ) {
				continue; // annulled under Art. 116: kept in the register, but not a sale any more
			}
			$sign = DocumentType::CREDIT_NOTE === $d->type ? -1 : 1;
			$key  = $d->type . ':' . $d->currency;
			$out[ $key ] ??= array( 'type' => $d->type, 'count' => 0, 'net' => 0, 'vat' => 0, 'gross' => 0, 'currency' => $d->currency );
			++$out[ $key ]['count'];
			$out[ $key ]['net']   += $sign * $d->net_minor;
			$out[ $key ]['vat']   += $sign * $d->vat_minor;
			$out[ $key ]['gross'] += $sign * $d->gross_minor;
		}
		return $out;
	}

	/** @param Document[] $documents */
	public static function csv( array $documents, array $annulled = array() ): string {
		$rates = array( 2000, 900, 0 );
		$head  = array( 'Вид', 'Номер', 'Дата на издаване', 'Дата на данъчното събитие', 'Поръчка', 'Получател', 'ЕИК', 'ДДС №', 'Валута', 'Данъчна основа', 'ДДС', 'Общо', 'Към документ', 'Анулиран с протокол' );
		foreach ( $rates as $bp ) {
			$head[] = 'Основа ' . ( $bp / 100 ) . '%';
			$head[] = 'ДДС ' . ( $bp / 100 ) . '%';
		}
		$head[] = 'Режим ЕС (за VIES декларацията)';
		$csv = "\xEF\xBB\xBF" . self::csv_row( $head ); // UTF-8 BOM so spreadsheet programs read Cyrillic
		foreach ( $documents as $d ) {
			$sign   = DocumentType::CREDIT_NOTE === $d->type ? -1 : 1;
			$buyer  = (array) ( $d->payload['buyer'] ?? array() );
			$groups = array();
			foreach ( (array) ( $d->payload['groups'] ?? array() ) as $g ) {
				$groups[ (int) $g['rate_bp'] ] = $g;
			}
			$row = array(
				DocumentType::title_of( $d ),
				$d->formatted_number(),
				substr( $d->issued_at, 0, 10 ),
				(string) $d->tax_event_date,
				(string) ( $d->payload['order_number'] ?? $d->order_id ),
				(string) ( $buyer['name'] ?? '' ),
				(string) ( $buyer['eik'] ?? '' ),
				(string) ( $buyer['vat_number'] ?? '' ),
				$d->currency,
				self::amount( $sign * $d->net_minor ),
				self::amount( $sign * $d->vat_minor ),
				self::amount( $sign * $d->gross_minor ),
				(string) ( $d->payload['related']['number'] ?? '' ),
				(string) ( $annulled[ $d->id ] ?? '' ),
			);
			foreach ( $rates as $bp ) {
				$row[] = isset( $groups[ $bp ] ) ? self::amount( $sign * (int) $groups[ $bp ]['base_minor'] ) : '';
				$row[] = isset( $groups[ $bp ] ) ? self::amount( $sign * (int) $groups[ $bp ]['vat_minor'] ) : '';
			}
			$regime = (array) ( $d->payload['vat_regime'] ?? array() );
			$row[]  = implode(
				' + ',
				array_filter(
					array(
						\BulCommerce\Vat\EuVatRegime::SERVICE_RC === ( $regime['services'] ?? '' ) ? 'Услуги, обратно начисляване (чл. 21, ал. 2)' : '',
						\BulCommerce\Vat\EuVatRegime::ICS === ( $regime['goods'] ?? '' ) ? 'ВОД (чл. 7, чл. 53)' : '',
					)
				)
			);
			$csv .= self::csv_row( $row );
		}
		return $csv;
	}

	/** One CSV line: ";" separated, quoted when needed, formulas neutralised for spreadsheet programs. */
	/** An amount as Bulgarian spreadsheets read it: a decimal comma, like the plugin's other CSV files. */
	private static function amount( int $minor ): string {
		return str_replace( '.', ',', Money::to_decimal( $minor ) );
	}

	private static function csv_row( array $values ): string {
		$cells = array();
		foreach ( $values as $value ) {
			$value = (string) $value;
			// A formula is kept from running; an amount ("-6,00", with the decimal comma) stays a number.
			if ( preg_match( '/^[=+\-@\t\r]/', $value ) && ! is_numeric( $value ) && ! preg_match( '/^-\d+(,\d+)?$/', $value ) ) {
				$value = "'" . $value;
			}
			$cells[] = preg_match( '/[;"\r\n\s]/u', $value ) ? '"' . str_replace( '"', '""', $value ) . '"' : $value;
		}
		return implode( ';', $cells ) . "\r\n";
	}

	/** By the title the document was issued with, the same as its file name: a renamed sales document
	 * does not move what is already issued into a folder named after something else. */
	private static function folder( Document $document ): string {
		return strtolower( (string) preg_replace( '/[^A-Za-z0-9]+/', '-', Transliteration::latin( DocumentType::title_of( $document ) ) ) );
	}

	/** @param Document[] $documents */
	private static function readme( string $from, string $to, array $documents, array $warnings, array $annulled = array() ): string {
		$lines = array( 'Архив на документите', 'Период: ' . $from . ' - ' . $to, 'Създаден: ' . gmdate( 'Y-m-d H:i' ) . ' UTC', '' );
		foreach ( self::summary( $documents, $annulled ) as $row ) {
			$lines[] = sprintf( '%s: %d бр., основа %s, ДДС %s, общо %s %s', DocumentType::title_bg( $row['type'] ), $row['count'], Money::to_decimal( $row['net'] ), Money::to_decimal( $row['vat'] ), Money::to_decimal( $row['gross'] ), $row['currency'] );
		}
		if ( ! $documents ) {
			$lines[] = 'Няма издадени документи за периода.';
		}
		$lines[] = '';
		$lines[] = 'documents.csv - регистър на документите (разделител „;“, UTF-8); кредитните известия са с отрицателни суми.';
		$lines[] = 'microinvest/Import.txt - файл за импорт в Microinvest Делта Pro (ако има фактури или кредитни известия).';
		if ( $warnings ) {
			$lines[] = '';
			$lines[] = 'Предупреждения:';
			foreach ( $warnings as $w ) {
				$lines[] = '- ' . $w;
			}
		}
		return implode( "\r\n", $lines ) . "\r\n";
	}
}
