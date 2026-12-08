<?php
/**
 * Issued invoices and credit notes as a Microinvest Делта operations import
 * file (Import.txt), following Microinvest's published "Описание на файл за
 * обмен на операции с Microinvest Делта, версия 5".
 *
 * One line per VAT rate of each document (a document with 20% and 9% lines
 * gives two lines with the same number) or, if chosen, one line per document
 * with its totals and the code of its main rate; 16 fields separated by "|",
 * windows-1251, CRLF line ends, dates dd.MM.yyyy, decimal point ".".
 *
 * Pure: takes normalised documents, returns the file and warnings.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Accounting;

use BulCommerce\Vat\Money;

final class MicroinvestExport {

	/** VAT operation codes of the specification (field 6) by rate in basis points. */
	public const DEFAULT_CODES = array(
		2000 => '16', // Дост20 — облагаеми доставки с 20% ДДС
		900  => '20', // облагаеми доставки с намалена ставка (in the 2008 table "Дост 7")
		0    => '21', // Дост 0 — облагаеми доставки с 0% ДДС
	);

	/** Code for sellers not registered for VAT (Осв. — освободени доставки). */
	public const EXEMPT_CODE = '26';

	/** Code of intra-Community supplies of goods (ВОД). */
	public const ICS_CODE = '22';

	/** @var string[] */
	private array $warnings = array();

	/**
	 * @param array<int,array{type:string,number:int,date:string,order_number:string,groups:array<int,array{rate_bp:int,base_minor:int,vat_minor:int,gross_minor:int}>,buyer:array,city?:string,related_number?:string}> $documents
	 * @param array{operation:string,codes:array<int,string>,vat_registered:bool,negative_credit_notes:bool,split_rates?:bool} $options
	 * @return array{content:string,lines:int,warnings:string[]}
	 */
	public function build( array $documents, array $options ): array {
		$this->warnings = array();
		$rows           = array();
		$operation      = self::field( $options['operation'] );
		if ( ! preg_match( '/^(\d{1,2}|\d{3}(\/\d+)?%?-\d{3}(\/\d+)?%?)$/', $operation ) ) {
			$this->warnings[] = __( 'The operation type is neither a predefined Microinvest operation (e.g. 2) nor an account pair (e.g. 411-702%).', 'bulcommerce' );
		}

		foreach ( $documents as $document ) {
			$credit = 'credit_note' === $document['type'];
			$sign   = $credit && $options['negative_credit_notes'] ? -1 : 1;
			$buyer  = (array) $document['buyer'];
			$groups = array_values( array_filter( (array) $document['groups'], static fn( $g ) => 0 !== (int) $g['gross_minor'] ) );
			if ( ! $groups ) {
				$this->warnings[] = sprintf( /* translators: %s: document number */ __( 'Document %s has no amounts and was skipped.', 'bulcommerce' ), self::number( $document['number'] ) );
				continue;
			}
			if ( count( $groups ) > 1 && false === ( $options['split_rates'] ?? true ) ) {
				// One line with the document totals, coded by the rate with the largest amount.
				usort( $groups, static fn( $a, $b ) => (int) $b['gross_minor'] <=> (int) $a['gross_minor'] );
				$groups = array(
					array(
						'rate_bp'     => (int) $groups[0]['rate_bp'],
						'base_minor'  => array_sum( array_map( 'intval', array_column( $groups, 'base_minor' ) ) ),
						'vat_minor'   => array_sum( array_map( 'intval', array_column( $groups, 'vat_minor' ) ) ),
						'gross_minor' => array_sum( array_map( 'intval', array_column( $groups, 'gross_minor' ) ) ),
					),
				);
				$this->warnings[] = sprintf( /* translators: %s: document number */ __( 'Document %s has several VAT rates and is exported as one line with the code of its main rate; check its VAT ledger entry in Microinvest.', 'bulcommerce' ), self::number( $document['number'] ) );
			}
			// Each document with the VAT status and EU regime it was issued with, not today's settings.
			$vat_registered = isset( $document['vat_registered'] ) ? (bool) $document['vat_registered'] : (bool) $options['vat_registered'];
			// The 0% part of an EU invoice, split by what each line is: intra-Community supply (its own
			// code) apart from reverse-charged services and any other 0% line.
			$split = array();
			foreach ( (array) ( $document['lines'] ?? array() ) as $line ) {
				$line = (array) $line;
				$tag  = (string) ( $line['vat_regime'] ?? '' );
				if ( '' !== $tag && 0 === (int) ( $line['rate_bp'] ?? 0 ) ) {
					$split[ $tag ] = ( $split[ $tag ] ?? 0 ) + (int) ( $line['gross_minor'] ?? $line['net_minor'] ?? 0 );
				}
			}
			if ( $split ) {
				$parts = array();
				foreach ( $groups as $group ) {
					// Only a group that really carries no VAT is split into regimes: the parts below are
					// written as 0% supplies with no VAT at all. A document collapsed into one line keeps
					// the rate of its largest part, which can be 0% while the sum still holds the VAT of the
					// other rates - splitting that one wrote the VAT away and reported taxable supply as 0%.
					if ( 0 !== (int) $group['rate_bp'] || 0 !== (int) $group['vat_minor'] ) {
						$parts[] = $group;
						continue;
					}
					$rest = (int) $group['gross_minor'];
					foreach ( $split as $tag => $amount ) {
						$parts[] = array( 'rate_bp' => 0, 'base_minor' => $amount, 'vat_minor' => 0, 'gross_minor' => $amount, 'regime' => $tag );
						$rest   -= $amount;
					}
					if ( 0 !== $rest ) {
						$parts[] = array( 'rate_bp' => 0, 'base_minor' => $rest, 'vat_minor' => 0, 'gross_minor' => $rest );
					}
				}
				$groups = $parts;
			}
			foreach ( $groups as $group ) {
				$rate           = (int) $group['rate_bp'];
				$tag            = (string) ( $group['regime'] ?? '' );
				$regime         = (array) ( $document['vat_regime'] ?? array() );
				$ics            = '' !== $tag ? 'eu_intra_community_supply' === $tag : ( 'eu_intra_community_supply' === ( $regime['goods'] ?? '' ) && ! $split && 'eu_service_reverse_charge' !== ( $regime['services'] ?? '' ) );
				$reverse_charge = '' !== $tag ? 'eu_service_reverse_charge' === $tag : ( ! $split && 'eu_service_reverse_charge' === ( $regime['services'] ?? '' ) );
				if ( 0 === $rate && $vat_registered ) {
					if ( $reverse_charge ) {
						$this->warnings[] = sprintf( /* translators: %s: document number */ __( 'Document %s has services to an EU company without VAT (art. 21, par. 2, reverse charge); give its 0%% line the operation code your accountant uses for them in Microinvest.', 'bulcommerce' ), self::number( $document['number'] ) );
					} elseif ( ! $ics ) {
						$this->warnings[] = __( '0% lines are exported with one VAT operation code; intra-EU supplies (22) and exports (6) need their own code - review them in Microinvest.', 'bulcommerce' );
					}
				}
				if ( ! $vat_registered ) {
					$code = self::EXEMPT_CODE;
				} elseif ( 0 === $rate && $ics ) {
					$code = self::ICS_CODE;
				} elseif ( isset( $options['codes'][ $rate ] ) && '' !== $options['codes'][ $rate ] ) {
					$code = (string) $options['codes'][ $rate ];
				} else {
					$code             = (string) ( self::DEFAULT_CODES[ $rate ] ?? '' );
					if ( '' === $code ) {
						$this->warnings[] = sprintf( /* translators: 1: rate, 2: document number */ __( 'There is no VAT operation code for the rate %1$s on document %2$s; set one in the export settings.', 'bulcommerce' ), ( $rate / 100 ) . '%', self::number( $document['number'] ) );
					}
				}
				$description = $credit
					? sprintf( 'Кредитно известие към фактура № %s, поръчка № %s', (string) ( $document['related_number'] ?? '' ), $document['order_number'] )
					: sprintf( 'Продажба по поръчка № %s', $document['order_number'] );

				$rows[] = implode(
					'|',
					array(
						$operation,
						self::date( $document['date'] ),
						self::number( $document['number'] ),
						$credit ? 'КИ' : 'Ф-ра',
						Money::to_decimal( $sign * (int) $group['gross_minor'] ),
						$code,
						$this->text( (string) ( $buyer['name'] ?? '' ), $document ),
						$this->text( (string) ( $buyer['mol'] ?? '' ), $document ),
						$this->text( (string) ( $document['city'] ?? '' ), $document ),
						$this->text( (string) ( $buyer['address'] ?? '' ), $document ),
						$this->text( (string) ( $buyer['vat_number'] ?? '' ), $document ),
						$this->text( (string) ( $buyer['eik'] ?? '' ), $document ),
						'',
						$this->text( $description, $document ),
						$this->text( 1 === count( $groups ) ? '' : sprintf( 'ДДС %s%%', rtrim( rtrim( number_format( $rate / 100, 2, '.', '' ), '0' ), '.' ) ), $document ),
						Money::to_decimal( $sign * (int) $group['vat_minor'] ),
					)
				);
			}
		}

		$content = $rows ? implode( "\r\n", $rows ) . "\r\n" : '';
		return array(
			'content'  => (string) mb_convert_encoding( $content, 'Windows-1251', 'UTF-8' ),
			'lines'    => count( $rows ),
			'warnings' => array_values( array_unique( $this->warnings ) ),
		);
	}

	/** A text field: no separators or line breaks, only windows-1251 characters; changes are reported. */
	private function text( string $value, array $document ): string {
		$clean = self::field( $value );
		$out   = '';
		foreach ( preg_split( '//u', $clean, -1, PREG_SPLIT_NO_EMPTY ) ?: array() as $char ) {
			$encoded = mb_convert_encoding( $char, 'Windows-1251', 'UTF-8' );
			if ( '?' === $encoded && '?' !== $char ) {
				continue;
			}
			$out .= $char;
		}
		if ( $out !== $clean || trim( (string) preg_replace( '/\s+/u', ' ', $value ) ) !== $clean ) {
			$this->warnings[] = sprintf( /* translators: %s: document number */ __( 'Characters that Microinvest cannot read ("|", line breaks or characters outside windows-1251) were removed from document %s.', 'bulcommerce' ), self::number( $document['number'] ) );
		}
		return trim( (string) preg_replace( '/\s+/u', ' ', $out ) );
	}

	private static function field( string $value ): string {
		$value = mb_check_encoding( $value, 'UTF-8' ) ? $value : mb_scrub( $value, 'UTF-8' );
		return trim( (string) preg_replace( '/\s+/u', ' ', str_replace( '|', '/', $value ) ) );
	}

	private static function number( int $number ): string {
		return str_pad( (string) $number, 10, '0', STR_PAD_LEFT );
	}

	/** YYYY-MM-DD → dd.MM.yyyy */
	private static function date( string $date ): string {
		return preg_match( '/^(\d{4})-(\d{2})-(\d{2})/', $date, $m ) ? $m[3] . '.' . $m[2] . '.' . $m[1] : $date;
	}
}
