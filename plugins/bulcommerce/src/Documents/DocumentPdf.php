<?php
/**
 * PDF version of an issued document, laid out from the same stored snapshot
 * as the printable HTML page (templates/document.php) and with the same
 * content. Long line lists continue on further pages with the table header
 * repeated; every page carries the document number and "page x of y".
 *
 * @package BulCommerce
 */

namespace BulCommerce\Documents;

use BulCommerce\Pdf\PdfImage;
use BulCommerce\Pdf\PdfWriter;
use BulCommerce\Pdf\QrCode;
use BulCommerce\Pdf\TrueTypeFont;
use BulCommerce\Shipping\Transliteration;
use BulCommerce\Vat\AmountInWords;
use BulCommerce\Vat\Money;
use BulCommerce\Vat\Rate;

final class DocumentPdf {

	private const LEFT   = 42.0;
	private const RIGHT  = 553.28;
	private const TOP    = 42.0;
	private const BOTTOM = 790.0;

	private const INK   = array( 0.114, 0.114, 0.122 );
	private const MUTED = array( 0.373, 0.388, 0.408 );
	private const RULE  = array( 0.843, 0.851, 0.863 );
	private const SOFT  = array( 0.957, 0.961, 0.965 );
	private const RED   = array( 0.702, 0.176, 0.180 );

	private PdfWriter $pdf;
	private float $y = self::TOP;
	/** @var array<int,array{label:string,width:float,align:string}> */
	private array $columns = array();

	public function __construct( private string $font_dir = '' ) {}

	public static function filename( Document $document ): string {
		$slug = strtolower( (string) preg_replace( '/[^A-Za-z0-9]+/', '-', Transliteration::latin( DocumentType::title_of( $document ) ) ) );
		return trim( $slug, '-' ) . '-' . $document->formatted_number() . '.pdf';
	}

	/**
	 * @param Document|null $annulment the protocol that annulled the document; looked up when not given,
	 *                                 so an annulled document is never printed without saying so
	 */
	public function render( Document $document, ?\DateTimeInterface $created = null, ?Document $annulment = null ): string {
		if ( ! $annulment && $document->id > 0 && DocumentType::ANNULMENT !== $document->type && isset( $GLOBALS['wpdb'] ) ) {
			$annulment = ( new DocumentRepository() )->annulment_for( $document->id );
		}
		$dir     = '' !== $this->font_dir ? rtrim( $this->font_dir, '/' ) : dirname( __DIR__, 2 ) . '/assets/fonts';
		$payload = $document->payload;
		$title   = DocumentType::title_of( $document );

		$this->pdf = new PdfWriter(
			array(
				'r' => TrueTypeFont::from_file( $dir . '/Inter-Regular.ttf' ),
				'b' => TrueTypeFont::from_file( $dir . '/Inter-Bold.ttf' ),
			),
			$title . ' № ' . $document->formatted_number(),
			(string) ( $payload['seller']['name'] ?? '' ),
			$created
		);
		$this->pdf->add_page();
		$this->y = self::TOP;

		$vat_reg  = ! empty( $payload['vat_registered'] );
		$sign     = DocumentType::CREDIT_NOTE === $document->type ? -1 : 1;
		$currency = (string) ( $payload['currency'] ?? $document->currency );

		$this->header( $document, $payload, $title );
		$this->related( $payload );
		$this->parties( $payload );
		if ( DocumentType::ANNULMENT === $document->type ) {
			$this->annulment( $payload, $currency );
			$this->footer_text( $payload );
			$this->page_footers( $title . ' № ' . $document->formatted_number() );
			return $this->pdf->output();
		}
		$this->lines( $payload, $vat_reg, $sign );
		$this->summary( $document, $payload, $vat_reg, $sign, $currency );
		$this->disclaimer( $document );
		$this->qr_code( $payload );
		$this->signatures( $payload );
		$this->footer_text( $payload );
		$this->page_footers( $title . ' № ' . $document->formatted_number() );
		if ( $annulment ) {
			// Art. 116 of the VAT Act: the annulled document is kept, marked on every page.
			$mark = 'АНУЛИРАН с протокол № ' . $annulment->formatted_number() . ' от ' . self::date( $annulment->payload['issue_date'] ?? $annulment->issued_at );
			for ( $i = 0, $pages = $this->pdf->page_count(); $i < $pages; $i++ ) {
				$this->pdf->select_page( $i );
				$this->pdf->text( ( self::LEFT + self::RIGHT ) / 2, 30, $mark, 'b', 10, self::RED, 'center' );
			}
		}

		return $this->pdf->output();
	}

	private function header( Document $document, array $payload, string $title ): void {
		$top  = $this->y;
		$base = $top;
		$logo = self::logo( $payload );
		if ( $logo ) {
			// At most 150 × 44 pt, keeping the proportions.
			$scale = min( 150 / $logo['width'], 44 / $logo['height'] );
			$this->pdf->image( 'logo', $logo, self::LEFT, $top, $logo['width'] * $scale, $logo['height'] * $scale );
			$base = $top + $logo['height'] * $scale + 8;
		}
		$this->pdf->text( self::LEFT, $base + 20, $title, 'b', 19, self::INK );
		$left = $base + 26;
		if ( in_array( $document->type, array( DocumentType::INVOICE, DocumentType::CREDIT_NOTE ), true ) ) {
			$this->pdf->text( self::LEFT, $base + 36, 'ОРИГИНАЛ', 'r', 7.5, self::MUTED );
			$left = $base + 40;
		}

		$number = $document->formatted_number();
		$this->pdf->text( self::RIGHT, $top + 12, $number, 'b', 11, self::INK, 'right' );
		$this->pdf->text( self::RIGHT - $this->pdf->width( $number, 'b', 11 ) - 3, $top + 12, '№', 'r', 9, self::INK, 'right' );
		$meta = array( 'Дата на издаване: ' . self::date( $payload['issue_date'] ?? $document->issued_at ) );
		if ( ! empty( $payload['tax_event_date'] ) ) {
			$meta[] = 'Дата на данъчното събитие: ' . self::date( $payload['tax_event_date'] );
		}
		$meta[] = 'Поръчка № ' . ( $payload['order_number'] ?? $document->order_id ) . ( ! empty( $payload['order_date'] ) ? ' от ' . self::date( $payload['order_date'] ) : '' );
		if ( ! empty( $payload['due_date'] ) ) {
			$meta[] = 'Падеж: ' . self::date( $payload['due_date'] );
		}
		$right  = $top + 12;
		foreach ( $meta as $line ) {
			$right += 12.5;
			$this->pdf->text( self::RIGHT, $right, $line, 'r', 8.5, self::INK, 'right' );
		}

		$this->y = max( $left, $right ) + 9;
		$this->pdf->line( self::LEFT, $this->y, self::RIGHT, $this->y, 1.5, self::INK );
		$this->y += 16;
	}

	private function related( array $payload ): void {
		if ( empty( $payload['related'] ) ) {
			return;
		}
		$text = 'Към ' . mb_strtolower( (string) $payload['related']['title'], 'UTF-8' ) . ' № ' . $payload['related']['number'] . ' от ' . self::date( $payload['related']['issue_date'] ?? '' ) . '.';
		if ( ! empty( $payload['reason'] ) ) {
			$text .= ' Основание: ' . $payload['reason'];
		}
		$lines  = $this->pdf->wrap( $text, 'r', 9, self::RIGHT - self::LEFT - 16 );
		$height = count( $lines ) * 12 + 10;
		if ( $this->fits_on_a_page( $height ) ) {
			$this->ensure( $height );
			$this->pdf->rect( self::LEFT, $this->y - 4, self::RIGHT - self::LEFT, $height, self::SOFT );
		}
		$this->flow_lines( $lines, self::LEFT + 8, 'r', 9, self::INK, 12, 9 );
		$this->y += 12;
	}

	private function parties( array $payload ): void {
		$gap    = 24;
		$width  = ( self::RIGHT - self::LEFT - $gap ) / 2;
		$blocks = array(
			$this->party_block( $payload['seller'] ?? array(), 'ДОСТАВЧИК', $width ),
			$this->party_block( $payload['buyer'] ?? array(), 'ПОЛУЧАТЕЛ', $width ),
		);
		$height = max( array_column( $blocks, 'height' ) );
		if ( $this->fits_on_a_page( $height ) ) {
			$this->ensure( $height );
			foreach ( $blocks as $i => $block ) {
				$x = self::LEFT + $i * ( $width + $gap );
				foreach ( $block['ops'] as [ $dx, $dy, $text, $font, $size, $color ] ) {
					$this->pdf->text( $x + $dx, $this->y + $dy, $text, $font, $size, $color );
				}
			}
			$this->y += $height + 14;
			return;
		}
		// Too tall for one page (very long details): one party after the other, continuing on the next pages.
		foreach ( $blocks as $block ) {
			$this->flow_ops( $block['ops'], self::LEFT );
			$this->y += 14;
		}
	}

	/** @return array{height:float,ops:array} */
	private function party_block( array $party, string $heading, float $width ): array {
		$ops   = array( array( 0, 0, $heading, 'b', 7.5, self::MUTED ) );
		$y     = 14.0;
		foreach ( $this->pdf->wrap( (string) ( $party['name'] ?? '' ), 'b', 10.5, $width ) as $line ) {
			$ops[] = array( 0, $y, $line, 'b', 10.5, self::INK );
			$y    += 13.5;
		}
		$rows    = array();
		$address = trim( implode( ', ', array_filter( array( $party['city'] ?? '', $party['address'] ?? '' ) ) ) );
		foreach ( array(
			'ЕИК'   => $party['eik'] ?? '',
			'ДДС №' => $party['vat_number'] ?? '',
			'Адрес' => $address,
			'МОЛ'   => $party['mol'] ?? '',
			'IBAN'  => ! empty( $party['iban'] ) ? $party['iban'] . ( ! empty( $party['bank'] ) ? ' (' . $party['bank'] . ')' : '' ) : '',
		) as $label => $value ) {
			if ( '' !== (string) $value ) {
				$rows[ $label ] = (string) $value;
			}
		}
		$label_width = 42;
		foreach ( $rows as $label => $value ) {
			$ops[] = array( 0, $y, $label, 'r', 8.5, self::MUTED );
			foreach ( $this->pdf->wrap( $value, 'r', 8.5, $width - $label_width ) as $line ) {
				$ops[] = array( $label_width, $y, $line, 'r', 8.5, self::INK );
				$y    += 11.5;
			}
		}
		return array(
			'height' => $y,
			'ops'    => $ops,
		);
	}

	private function lines( array $payload, bool $vat_reg, int $sign ): void {
		$suffix        = $vat_reg ? ' без ДДС' : '';
		$fixed         = array(
			array( '№', 20, 'left' ),
			array( 'Наименование', 0, 'left' ),
			array( 'Кол.', 42, 'right' ),
			array( 'Мярка', 38, 'left' ),
			array( 'Ед. цена' . $suffix, 74, 'right' ),
		);
		if ( $vat_reg ) {
			$fixed[] = array( 'ДДС %', 36, 'right' );
		}
		$groups = ! empty( $payload['n18']['groups'] );
		if ( $groups ) {
			$fixed[] = array( 'Дан. група', 34, 'right' );
		}
		$fixed[]       = array( 'Стойност' . $suffix, 78, 'right' );
		$flex          = self::RIGHT - self::LEFT - array_sum( array_column( $fixed, 1 ) );
		$this->columns = array_map(
			static fn( array $c ) => array(
				'label' => $c[0],
				'width' => 0 === $c[1] ? $flex : (float) $c[1],
				'align' => $c[2],
			),
			$fixed
		);

		$this->table_header();
		foreach ( Subtotals::lines( $payload, $vat_reg ) as $i => $line ) {
			$cells = array(
				array( (string) ( $i + 1 ) ),
				$this->pdf->wrap( (string) ( $line['name'] ?? '' ), 'r', 9, $this->columns[1]['width'] - 8 ),
				array( str_replace( '.', ',', (string) ( $line['quantity'] ?? '' ) ) ),
				$this->pdf->wrap( (string) ( $line['unit'] ?? '' ), 'r', 9, $this->columns[3]['width'] - 8 ),
				array( Money::format( $sign * (int) ( $line['unit_net_minor'] ?? 0 ) ) ),
			);
			if ( $vat_reg ) {
				$cells[] = array( \BulCommerce\Vat\EuVatRegime::rate_cell( (array) $line ) ?? Rate::label( (int) ( $line['rate_bp'] ?? 0 ) ) );
			}
			if ( $groups ) {
				$cells[] = array( N18Document::line_group( $payload, $line ) );
			}
			$cells[] = array( Money::format( $sign * (int) ( $line['net_minor'] ?? 0 ) ) );
			$sku     = ! empty( $line['sku'] ) ? $this->pdf->wrap( (string) $line['sku'], 'r', 7.5, $this->columns[1]['width'] - 8 ) : array();

			$rows    = max( array_map( 'count', $cells ) );
			$height  = max( count( $cells[1] ) * 11.5 + count( $sku ) * 9.5, $rows * 11.5 ) + 9;
			$page    = self::BOTTOM - self::TOP - $this->table_header_height();
			if ( $this->y + $height > self::BOTTOM && $height <= $page ) {
				$this->new_page();
				$this->table_header();
			}
			// A row taller than a page continues line by line on the next pages.
			$ops = array();
			$x   = self::LEFT;
			foreach ( $this->columns as $c => $column ) {
				foreach ( $cells[ $c ] as $k => $text ) {
					$ops[] = array( $x, $column, 12 + 11.5 * $k, $text, 'r', 9, self::INK );
				}
				if ( 1 === $c ) {
					foreach ( $sku as $k => $text ) {
						$ops[] = array( $x, $column, 12 + 11.5 * count( $cells[1] ) + 9.5 * $k - 1, $text, 'r', 7.5, self::MUTED );
					}
				}
				$x += $column['width'];
			}
			usort( $ops, static fn( array $a, array $b ) => $a[2] <=> $b[2] );
			$base = $this->y;
			$last = 0.0;
			foreach ( $ops as [ $cx, $column, $dy, $text, $font, $size, $color ] ) {
				if ( $base + $dy > self::BOTTOM - 4 ) {
					$this->pdf->line( self::LEFT, $base + $last + 5, self::RIGHT, $base + $last + 5, 0.6, self::RULE );
					$this->new_page();
					$this->table_header();
					$base = $this->y - $dy + 12;
				}
				$this->cell( $cx, $column, $base + $dy, $text, $font, $size, $color );
				$last = $dy;
			}
			$this->y = max( $this->y, $base + $height );
			$this->pdf->line( self::LEFT, $this->y, self::RIGHT, $this->y, 0.6, self::RULE );
		}
		$this->y += 14;
	}

	private function table_header_height(): float {
		return max( array_map( fn( array $c ) => count( $this->pdf->wrap( $c['label'], 'b', 7.5, $c['width'] - 8 ) ), $this->columns ) ) * 9.5 + 8;
	}

	private function table_header(): void {
		$wrapped = array_map( fn( array $c ) => $this->pdf->wrap( $c['label'], 'b', 7.5, $c['width'] - 8 ), $this->columns );
		$height  = $this->table_header_height();
		$this->ensure( $height + 30 );
		$x = self::LEFT;
		foreach ( $this->columns as $c => $column ) {
			foreach ( $wrapped[ $c ] as $k => $text ) {
				$this->cell( $x, $column, $this->y + 9 + 9.5 * $k, $text, 'b', 7.5, self::MUTED );
			}
			$x += $column['width'];
		}
		$this->y += $height;
		$this->pdf->line( self::LEFT, $this->y, self::RIGHT, $this->y, 0.9, self::INK );
	}

	private function cell( float $x, array $column, float $y, string $text, string $font, float $size, array $color ): void {
		if ( 'right' === $column['align'] ) {
			$this->pdf->text( $x + $column['width'] - 4, $y, $text, $font, $size, $color, 'right' );
		} else {
			$this->pdf->text( $x + 4, $y, $text, $font, $size, $color );
		}
	}

	private function summary( Document $document, array $payload, bool $vat_reg, int $sign, string $currency ): void {
		$totals_width = 240;
		$notes_width  = self::RIGHT - self::LEFT - $totals_width - 24;

		$notes = array();
		if ( ! empty( $payload['payment']['title'] ) ) {
			$paid    = ! empty( $payload['payment']['paid_date'] ) && in_array( $document->type, array( DocumentType::INVOICE, DocumentType::RECEIPT, DocumentType::CONFIRMATION ), true );
			$notes[] = 'Начин на плащане: ' . $payload['payment']['title'] . ( $paid ? ' (платено на ' . self::date( $payload['payment']['paid_date'] ) . ')' : '' );
		}
		if ( ! empty( $payload['refund_method'] ) ) {
			$notes[] = 'Начин на връщане на сумата: ' . $payload['refund_method'];
		}
		if ( ! empty( $payload['n18'] ) ) {
			$notes[] = 'Референтен номер на финансовата трансакция: ' . ( '' !== (string) ( $payload['n18']['transaction'] ?? '' ) ? $payload['n18']['transaction'] : '-' );
		}
		foreach ( $payload['vat_notes'] ?? array() as $note ) {
			$notes[] = (string) $note;
		}
		$note_lines = array();
		foreach ( $notes as $note ) {
			foreach ( $this->pdf->wrap( $note, 'r', 8.5, $notes_width ) as $line ) {
				$note_lines[] = $line;
			}
			$note_lines[] = '';
		}

		$rows = array();
		foreach ( Subtotals::rows( $payload, $vat_reg ) as [ $label, $minor ] ) {
			$rows[] = array( $label, Money::format( $sign * (int) $minor ) . ' ' . $currency );
		}
		if ( $vat_reg ) {
			foreach ( \BulCommerce\Vat\EuVatRegime::summary_rows( $payload ) as [ $label, $minor ] ) {
				$rows[] = array( $label, Money::format( $sign * (int) $minor ) . ' ' . $currency );
			}
		}
		// With part of it met by a voucher, "the amount to pay" is the row under the breakdown, not this
		// one: this is what the sale came to.
		$grand_label = DocumentType::CREDIT_NOTE === $document->type
			? 'Обща сума на корекцията'
			: ( Settlements::settled( $payload ) ? 'Обща сума' : 'Сума за плащане' );
		$grand       = Money::format( $sign * (int) ( $payload['gross_minor'] ?? $document->gross_minor ) ) . ' ' . $currency;

		$words = ! empty( $payload['amount_in_words'] ) ? AmountInWords::text( (int) ( $payload['gross_minor'] ?? $document->gross_minor ), $currency ) : '';
		$words = '' !== $words ? $this->pdf->wrap( 'Словом: ' . $words, 'r', 8.5, $totals_width ) : array();

		// What settled part of the order without being charged, and what is left to pay: under the
		// amount, because it says how that amount was met, not what it is made of.
		$paid = array();
		foreach ( Settlements::payment_rows( $payload ) as [ $label, $minor ] ) {
			$paid[] = array( $label, Money::format( $sign * (int) $minor ) . ' ' . $currency );
		}

		$totals_height = count( $rows ) * 14 + 30 + ( $words ? count( $words ) * 11 + 6 : 0 ) + count( $paid ) * 13;
		$height        = max( $totals_height, count( $note_lines ) * 11.5 );
		$this->ensure( $this->fits_on_a_page( $height ) ? $height : $totals_height );
		$start = $this->y;

		$x = self::RIGHT - $totals_width;
		$y = $this->y;
		foreach ( $rows as [ $label, $amount ] ) {
			$this->pdf->text( $x, $y + 10, $label, 'r', 9, self::INK );
			$this->pdf->text( self::RIGHT, $y + 10, $amount, 'r', 9, self::INK, 'right' );
			$y += 14;
		}
		$y += 4;
		$this->pdf->line( $x, $y, self::RIGHT, $y, 1.5, self::INK );
		$this->pdf->text( $x, $y + 16, $grand_label, 'b', 10.5, self::INK );
		$this->pdf->text( self::RIGHT, $y + 16, $grand, 'b', 11.5, self::INK, 'right' );
		foreach ( $words as $k => $line ) {
			$this->pdf->text( $x, $y + 34 + 11 * $k, $line, 'r', 8.5, self::MUTED );
		}
		$y += 30 + ( $words ? count( $words ) * 11 + 4 : 0 );
		foreach ( $paid as $i => [ $label, $amount ] ) {
			$bold = count( $paid ) - 1 === $i ? 'b' : 'r';
			$this->pdf->text( $x, $y + 10, $label, $bold, 9, self::INK );
			$this->pdf->text( self::RIGHT, $y + 10, $amount, $bold, 9, self::INK, 'right' );
			$y += 13;
		}

		$page    = $this->pdf->page_count();
		$this->y = $start;
		$this->flow_lines( $note_lines, self::LEFT, 'r', 8.5, self::INK, 11.5, 10 );
		$this->y = ( $this->pdf->page_count() === $page ? max( $this->y, $start + $totals_height ) : $this->y ) + 12;
	}

	private function disclaimer( Document $document ): void {
		$text = match ( $document->type ) {
			DocumentType::PROFORMA     => 'Проформа фактурата не е данъчен документ и не поражда задължение за ДДС.',
			DocumentType::CONFIRMATION => 'Потвърждението на поръчка не е данъчен или фискален документ.',
			DocumentType::RECEIPT      => 'Документът не е фискален бон.',
			default                    => '',
		};
		if ( '' === $text ) {
			return;
		}
		$lines  = $this->pdf->wrap( $text, 'r', 8.5, self::RIGHT - self::LEFT - 16 );
		$height = count( $lines ) * 11.5 + 10;
		$this->ensure( $height );
		$this->pdf->rect( self::LEFT, $this->y, self::RIGHT - self::LEFT, $height, null, self::MUTED, 0.6, array( 3, 2 ) );
		$this->flow_lines( $lines, self::LEFT + 8, 'r', 8.5, self::INK, 11.5, 13 );
		$this->y += 12;
	}

	/** QR code of Ordinance Н-18 (Appendix 18а), at least 18 × 18 mm. */
	private function qr_code( array $payload ): void {
		$text = N18Document::qr_text( $payload );
		if ( '' === $text ) {
			return;
		}
		try {
			$matrix = QrCode::matrix( $text );
		} catch ( \InvalidArgumentException $e ) {
			return;
		}
		$module = max( 62 / count( $matrix ), 1.7 ); // 62 pt ≈ 22 mm
		$size   = count( $matrix ) * $module;
		$this->ensure( $size + 16 );
		$this->y += 10; // quiet zone above the code
		$this->pdf->modules( $matrix, self::LEFT, $this->y, $module );
		$this->pdf->text( self::LEFT + $size + 12, $this->y + $size / 2 - 2, 'Документ по чл. 52о от Наредба № Н-18', 'r', 8, self::MUTED );
		$this->pdf->text( self::LEFT + $size + 12, $this->y + $size / 2 + 10, 'Уникален номер на електронния магазин: ' . ( $payload['n18']['e_shop_n'] ?? '' ), 'r', 8, self::MUTED );
		$this->y += $size + 6;
	}

	/** The body of an annulment protocol: what is annulled, why, what replaced it, and room for both signatures. */
	private function annulment( array $payload, string $currency ): void {
		$annulled    = (array) ( $payload['annulled'] ?? array() );
		$replacement = $payload['replacement'] ?? null;
		$date        = static fn( string $ymd ): string => $ymd ? implode( '.', array_reverse( explode( '-', substr( $ymd, 0, 10 ) ) ) ) : '';
		$paragraphs  = array(
			sprintf(
				'На основание чл. 116 от ЗДДС се анулира %s № %s от %s на стойност %s %s.',
				mb_strtolower( (string) ( $annulled['title'] ?? '' ) ),
				(string) ( $annulled['number'] ?? '' ),
				$date( (string) ( $annulled['issue_date'] ?? '' ) ),
				Money::format( (int) ( $annulled['gross_minor'] ?? 0 ) ),
				$currency
			),
			'Основание за анулирането: ' . (string) ( $payload['reason'] ?? '' ),
			is_array( $replacement )
				? sprintf( 'Вместо него е издаден(а) %s № %s от %s.', mb_strtolower( (string) $replacement['title'] ), (string) $replacement['number'], $date( (string) $replacement['issue_date'] ) )
				: 'Нов документ не е издаван.',
			'Анулираният документ се съхранява при издателя. Протоколът се съставя в два екземпляра - по един за всяка от страните.',
		);
		$this->y += 10;
		foreach ( $paragraphs as $n => $paragraph ) {
			$lines = $this->pdf->wrap( $paragraph, 'r', 3 === $n ? 8.5 : 10, self::RIGHT - self::LEFT );
			$this->ensure( count( $lines ) * 14 + 8 );
			$this->flow_lines( $lines, self::LEFT, 'r', 3 === $n ? 8.5 : 10, 3 === $n ? self::MUTED : self::INK, 14, 11 );
			$this->y += count( $lines ) * 14 + 6;
		}

		$receiver = ! empty( $payload['buyer']['is_company'] ) ? (string) ( $payload['buyer']['mol'] ?? '' ) : (string) ( $payload['buyer']['name'] ?? '' );
		$this->ensure( 70 );
		$this->y += 30;
		$half     = ( self::RIGHT - self::LEFT ) / 2 - 12;
		foreach ( array( array( self::LEFT, 'За доставчика: ' . (string) ( $payload['author'] ?? '' ) ), array( self::LEFT + $half + 24, 'За получателя: ' . $receiver ) ) as $side ) {
			$this->pdf->text( $side[0], $this->y, $side[1], 'r', 8.5, self::MUTED );
			$this->pdf->line( $side[0], $this->y + 26, $side[0] + $half, $this->y + 26, 0.6, self::MUTED );
		}
		$this->y += 40;
	}

	private function signatures( array $payload ): void {
		$receiver = ! empty( $payload['buyer']['is_company'] ) ? ( $payload['buyer']['mol'] ?? '' ) : ( $payload['buyer']['name'] ?? '' );
		$this->ensure( 44 );
		$this->y += 14;
		$this->pdf->text( self::LEFT, $this->y, 'Съставил: ' . ( $payload['author'] ?? '' ), 'r', 8.5, self::MUTED );
		$this->pdf->text( self::RIGHT, $this->y, 'Получател: ' . $receiver, 'r', 8.5, self::MUTED, 'right' );
		if ( ! empty( $payload['id_code'] ) ) {
			$this->y += 12;
			$this->pdf->text( self::LEFT, $this->y, 'Идентификационен код: ' . $payload['id_code'], 'r', 8.5, self::MUTED );
		}
	}

	private function footer_text( array $payload ): void {
		if ( empty( $payload['footer'] ) ) {
			return;
		}
		$lines = $this->pdf->wrap( (string) $payload['footer'], 'r', 7.5, self::RIGHT - self::LEFT );
		$this->ensure( count( $lines ) * 10 + 22 );
		$this->y += 16;
		$this->pdf->line( self::LEFT, $this->y - 6, self::RIGHT, $this->y - 6, 0.5, self::RULE );
		$this->flow_lines( $lines, self::LEFT, 'r', 7.5, self::MUTED, 10, 6 );
	}

	/** The logo image of the snapshot, when the file is still there. */
	private static function logo( array $payload ): ?array {
		$id   = (int) ( $payload['logo'] ?? 0 );
		$kept = (string) ( $payload['logo_file'] ?? '' );
		if ( ! $id && '' === $kept ) {
			return null;
		}
		$uploads = function_exists( 'wp_get_upload_dir' ) ? (string) ( wp_get_upload_dir()['basedir'] ?? '' ) : '';
		// The file the document was issued with, if it is still there; otherwise today's logo.
		foreach ( array( '' !== $kept && '' !== $uploads ? $uploads . '/' . $kept : '', $id && function_exists( 'get_attached_file' ) ? (string) get_attached_file( $id ) : '' ) as $file ) {
			if ( '' !== $file && is_readable( $file ) ) {
				$image = PdfImage::from_file( $file );
				if ( $image ) {
					return $image;
				}
			}
		}
		return null;
	}

	private function page_footers( string $label ): void {
		$pages = $this->pdf->page_count();
		for ( $i = 0; $i < $pages; $i++ ) {
			$this->pdf->select_page( $i );
			$this->pdf->line( self::LEFT, 806, self::RIGHT, 806, 0.5, self::RULE );
			$this->pdf->text( self::LEFT, 818, $label, 'r', 7.5, self::MUTED );
			$this->pdf->text( self::RIGHT, 818, 'Страница ' . ( $i + 1 ) . ' от ' . $pages, 'r', 7.5, self::MUTED, 'right' );
		}
	}

	private function fits_on_a_page( float $height ): bool {
		return $height <= self::BOTTOM - self::TOP;
	}

	/**
	 * Draws lines one below the other from the current position, continuing on a
	 * new page whenever the next line would pass the bottom margin; leaves the
	 * cursor below the last line.
	 *
	 * @param string[] $lines
	 * @param float[]  $color
	 */
	private function flow_lines( array $lines, float $x, string $font, float $size, array $color, float $leading, float $first_baseline ): void {
		$ops = array();
		foreach ( array_values( $lines ) as $i => $line ) {
			$ops[] = array( 0, $first_baseline + $leading * $i, $line, $font, $size, $color );
		}
		$this->flow_ops( $ops, $x );
	}

	/** @param array<int,array{0:float,1:float,2:string,3:string,4:float,5:float[]}> $ops dx, dy (baseline below the cursor), text, font, size, colour */
	private function flow_ops( array $ops, float $x ): void {
		if ( ! $ops ) {
			return;
		}
		$base = $this->y;
		$last = $this->y;
		foreach ( $ops as [ $dx, $dy, $text, $font, $size, $color ] ) {
			if ( '' === $text ) {
				continue; // spacing only: never starts a page
			}
			if ( $base + $dy > self::BOTTOM ) {
				$this->new_page();
				$base = self::TOP - $dy + $size + 2;
				$last = self::TOP;
			}
			$this->pdf->text( $x + $dx, $base + $dy, $text, $font, $size, $color );
			$last = max( $last, $base + $dy ); // ops share a page here, so this is the lowest line so far
		}
		$this->y = $last + 4;
	}

	private function ensure( float $height ): void {
		if ( $this->y + $height > self::BOTTOM && $this->y > self::TOP + 1 ) {
			$this->new_page();
		}
	}

	private function new_page(): void {
		$this->pdf->add_page();
		$this->y = self::TOP;
	}

	private static function date( ?string $ymd ): string {
		return $ymd ? implode( '.', array_reverse( explode( '-', substr( $ymd, 0, 10 ) ) ) ) : '';
	}
}
