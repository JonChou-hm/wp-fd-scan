<?php
/**
 * Scrierea fișierului exportat, în bucăți (câte un lot pe cerere), ca un catalog mare să nu depășească memoria
 * sau timpul unei cereri: CSV (separator și encoding la alegere) sau Excel .xlsx (scris direct, fără biblioteci).
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport\Export;

use RuntimeException;
use ZipArchive;

defined( 'ABSPATH' ) || exit;

// Fișiere locale scrise în flux; WP_Filesystem nu are scriere în mod „append”.
// phpcs:disable WordPress.WP.AlternativeFunctions

/**
 * Scrie antetul, apoi rândurile pe bucăți, apoi închide fișierul.
 */
class Writer {

	/**
	 * Formatele.
	 */
	const FORMATS = array( 'csv', 'xlsx' );

	/**
	 * Encoding-urile CSV: UTF-8 cu BOM (Excel afișează corect diacriticele), UTF-8 fără BOM, Windows-1250.
	 */
	const ENCODINGS = array( 'utf-8-bom', 'utf-8', 'windows-1250' );

	/**
	 * Separatorii CSV.
	 */
	const DELIMITERS = array( ',', ';', "\t", '|' );

	/**
	 * Lungimea maximă a unei celule Excel.
	 */
	const XLSX_MAX_CELL = 32767;

	/**
	 * Formatul.
	 *
	 * @var string
	 */
	private $format;

	/**
	 * Calea fișierului final.
	 *
	 * @var string
	 */
	private $path;

	/**
	 * Encoding-ul CSV.
	 *
	 * @var string
	 */
	private $encoding;

	/**
	 * Separatorul CSV.
	 *
	 * @var string
	 */
	private $delimiter;

	/**
	 * Celulele Excel scurtate la limita de 32.767 de caractere (în bucata curentă).
	 *
	 * @var int
	 */
	public $truncated = 0;

	/**
	 * Constructor.
	 *
	 * @param string $path    Calea fișierului final.
	 * @param array  $options format, encoding, delimiter.
	 */
	public function __construct( $path, array $options ) {
		$options         = self::options( $options );
		$this->path      = $path;
		$this->format    = $options['format'];
		$this->encoding  = $options['encoding'];
		$this->delimiter = $options['delimiter'];
	}

	/**
	 * Opțiunile valide.
	 *
	 * @param array $options Opțiunile primite.
	 * @return array{format: string, encoding: string, delimiter: string}
	 */
	public static function options( array $options ) {
		return array(
			'format'    => isset( $options['format'] ) && in_array( $options['format'], self::FORMATS, true ) ? $options['format'] : 'csv',
			'encoding'  => isset( $options['encoding'] ) && in_array( $options['encoding'], self::ENCODINGS, true ) ? $options['encoding'] : 'utf-8-bom',
			'delimiter' => isset( $options['delimiter'] ) && in_array( $options['delimiter'], self::DELIMITERS, true ) ? $options['delimiter'] : ',',
		);
	}

	/**
	 * Extensia fișierului.
	 *
	 * @return string
	 */
	public function extension() {
		return $this->format;
	}

	/**
	 * Începe fișierul: șterge o versiune veche și scrie antetul.
	 *
	 * @param string[] $header Antetul.
	 * @throws RuntimeException Dacă fișierul nu poate fi scris.
	 */
	public function begin( array $header ) {
		foreach ( array( $this->path, self::sheet_file( $this->path ), self::body_file( $this->path ) ) as $f ) {
			if ( is_file( $f ) ) {
				unlink( $f );
			}
		}
		if ( 'csv' === $this->format && 'utf-8-bom' === $this->encoding ) {
			$this->put( $this->path, "\xEF\xBB\xBF" );
		}
		$this->rows( array( $header ), 1 );
	}

	/**
	 * Adaugă rânduri.
	 *
	 * @param array[] $rows  Rândurile (liste de valori, în ordinea antetului).
	 * @param int     $first Numărul primului rând în fișier (1 = antetul), pentru referințele Excel.
	 * @throws RuntimeException Dacă fișierul nu poate fi scris.
	 */
	public function rows( array $rows, $first ) {
		if ( 'xlsx' === $this->format ) {
			$xml = '';
			foreach ( array_values( $rows ) as $i => $row ) {
				$xml .= $this->xlsx_row( array_values( $row ), $first + $i );
			}
			$this->put( self::sheet_file( $this->path ), $xml );
			return;
		}
		$fh = fopen( 'php://temp', 'r+' );
		foreach ( $rows as $row ) {
			fputcsv( $fh, array_map( array( __CLASS__, 'escape' ), array_values( $row ) ), $this->delimiter, '"', '' );
		}
		rewind( $fh );
		$csv = (string) stream_get_contents( $fh );
		fclose( $fh );
		$this->put( $this->path, 'windows-1250' === $this->encoding ? self::to_1250( $csv ) : $csv );
	}

	/**
	 * Termină fișierul (pentru Excel: împachetează foaia în arhiva .xlsx).
	 *
	 * @throws RuntimeException Dacă fișierul nu poate fi scris.
	 */
	public function finish() {
		if ( 'xlsx' !== $this->format ) {
			return;
		}
		if ( ! class_exists( 'ZipArchive' ) ) {
			throw new RuntimeException( esc_html__( 'The PHP “zip” extension is missing on this server, so Excel files cannot be created. Choose CSV.', 'savu-marius-import-export' ) );
		}
		$sheet = self::sheet_file( $this->path );
		$body  = self::body_file( $this->path );
		$this->put( $body, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n" . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>', false );
		$in  = fopen( $sheet, 'rb' );
		$out = fopen( $body, 'ab' );
		if ( ! $in || ! $out ) {
			throw new RuntimeException( esc_html__( 'The export file could not be written. Check that wp-content/uploads is writable.', 'savu-marius-import-export' ) );
		}
		stream_copy_to_stream( $in, $out );
		fwrite( $out, '</sheetData></worksheet>' );
		fclose( $in );
		fclose( $out );

		$zip = new ZipArchive();
		if ( true !== $zip->open( $this->path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
			throw new RuntimeException( esc_html__( 'The export file could not be written. Check that wp-content/uploads is writable.', 'savu-marius-import-export' ) );
		}
		self::package( $zip, array( 'Products' ) );
		$zip->addFile( $body, 'xl/worksheets/sheet1.xml' );
		$ok = $zip->close();
		unlink( $body );
		unlink( $sheet );
		if ( ! $ok ) {
			throw new RuntimeException( esc_html__( 'The export file could not be written. Check that wp-content/uploads is writable.', 'savu-marius-import-export' ) );
		}
	}

	/**
	 * Un fișier Excel mic, scris dintr-o dată, cu mai multe foi (ex. fișierul model pentru import: „Produse” +
	 * „Instrucțiuni”). Fiecare foaie: name, rows (liste de valori), widths (lățimea coloanelor, în caractere),
	 * bold (indicii rândurilor îngroșate), wrap (indicii coloanelor cu text pe mai multe rânduri), freeze (primul rând
	 * rămâne vizibil la derulare).
	 *
	 * @param string  $path   Calea fișierului.
	 * @param array[] $sheets Foile.
	 * @throws RuntimeException Dacă fișierul nu poate fi scris.
	 */
	public static function workbook( $path, array $sheets ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			throw new RuntimeException( esc_html__( 'The PHP “zip” extension is missing on this server, so Excel files cannot be created. Choose CSV.', 'savu-marius-import-export' ) );
		}
		$zip = new ZipArchive();
		if ( true !== $zip->open( $path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
			throw new RuntimeException( esc_html__( 'The export file could not be written. Check that wp-content/uploads is writable.', 'savu-marius-import-export' ) );
		}
		$sheets = array_values( $sheets );
		self::package( $zip, wp_list_pluck( $sheets, 'name' ) );
		foreach ( $sheets as $n => $sheet ) {
			$bold = isset( $sheet['bold'] ) ? $sheet['bold'] : array();
			$wrap = isset( $sheet['wrap'] ) ? $sheet['wrap'] : array();
			$xml  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n" . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
			if ( ! empty( $sheet['freeze'] ) ) {
				$xml .= '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>';
			}
			if ( ! empty( $sheet['widths'] ) ) {
				$xml .= '<cols>';
				foreach ( array_values( $sheet['widths'] ) as $i => $w ) {
					$xml .= '<col min="' . ( $i + 1 ) . '" max="' . ( $i + 1 ) . '" width="' . (int) $w . '" customWidth="1"/>';
				}
				$xml .= '</cols>';
			}
			$xml      .= '<sheetData>';
			$truncated = 0;
			foreach ( array_values( $sheet['rows'] ) as $r => $row ) {
				$styles = array();
				foreach ( array_keys( array_values( $row ) ) as $i ) {
					$styles[ $i ] = ( in_array( $r, $bold, true ) ? 1 : 0 ) + ( in_array( $i, $wrap, true ) ? 2 : 0 );
				}
				$xml .= self::row_xml( array_values( $row ), $r + 1, $styles, $truncated );
			}
			$xml .= '</sheetData></worksheet>';
			$zip->addFromString( 'xl/worksheets/sheet' . ( $n + 1 ) . '.xml', $xml );
		}
		if ( ! $zip->close() ) {
			throw new RuntimeException( esc_html__( 'The export file could not be written. Check that wp-content/uploads is writable.', 'savu-marius-import-export' ) );
		}
	}

	/**
	 * Părțile comune ale arhivei .xlsx: tipurile, legăturile, registrul cu foile și stilurile
	 * (0 = normal, 1 = îngroșat, 2 = text pe mai multe rânduri, 3 = îngroșat + mai multe rânduri).
	 *
	 * @param ZipArchive $zip   Arhiva deschisă.
	 * @param string[]   $names Numele foilor, în ordine (foaia N este xl/worksheets/sheetN.xml).
	 */
	private static function package( ZipArchive $zip, array $names ) {
		$overrides = '';
		$sheets    = '';
		$rels      = '';
		foreach ( array_values( $names ) as $i => $name ) {
			$n          = $i + 1;
			$overrides .= '<Override PartName="/xl/worksheets/sheet' . $n . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
			$sheets    .= '<sheet name="' . htmlspecialchars( self::sheet_name( $name ), ENT_XML1 | ENT_QUOTES, 'UTF-8' ) . '" sheetId="' . $n . '" r:id="rId' . $n . '"/>';
			$rels      .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $n . '.xml"/>';
		}
		$styles = 'rId' . ( count( $names ) + 1 );
		$zip->addFromString( '[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n" . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>' . $overrides . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>' );
		$zip->addFromString( '_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n" . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>' );
		$zip->addFromString( 'xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n" . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>' . $sheets . '</sheets></workbook>' );
		$zip->addFromString( 'xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n" . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels . '<Relationship Id="' . $styles . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>' );
		$zip->addFromString( 'xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n" . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="4"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf></cellXfs></styleSheet>' );
	}

	/**
	 * Numele unei foi Excel: fără caracterele interzise, maximum 31 de caractere.
	 *
	 * @param string $name Numele dorit.
	 * @return string
	 */
	private static function sheet_name( $name ) {
		$name = trim( str_replace( array( '[', ']', ':', '*', '?', '/', '\\' ), ' ', (string) $name ) );
		$name = function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 31, 'UTF-8' ) : substr( $name, 0, 31 );
		return '' === $name ? 'Sheet' : $name;
	}

	/**
	 * Protecția împotriva formulelor în CSV (CSV injection): o celulă care începe cu = + @ (sau - urmat de altceva
	 * decât un număr) primește un apostrof în față. Importul plugin-ului și cel WooCommerce îl scot la citire.
	 *
	 * @param mixed $value Valoarea.
	 * @return string
	 */
	public static function escape( $value ) {
		$value = (string) $value;
		if ( '' === $value ) {
			return $value;
		}
		$first = $value[0];
		if ( false !== strpos( "=+@\t\r", $first ) || ( '-' === $first && ! is_numeric( $value ) ) ) {
			return "'" . $value;
		}
		return $value;
	}

	/**
	 * Un rând Excel: toate celulele ca text (inlineStr), ca SKU-urile „007” sau prețurile să rămână exact cum sunt.
	 * Textul nu e niciodată interpretat ca formulă.
	 *
	 * @param string[] $cells Celulele.
	 * @param int      $r     Numărul rândului.
	 * @return string
	 */
	private function xlsx_row( array $cells, $r ) {
		return self::row_xml( $cells, $r, array(), $this->truncated );
	}

	/**
	 * XML-ul unui rând Excel.
	 *
	 * @param string[] $cells     Celulele.
	 * @param int      $r         Numărul rândului.
	 * @param int[]    $styles    Stilul fiecărei celule (indice => stil, vezi package()).
	 * @param int      $truncated Celulele scurtate (crește).
	 * @return string
	 */
	private static function row_xml( array $cells, $r, array $styles, &$truncated ) {
		$xml = '<row r="' . $r . '">';
		foreach ( $cells as $i => $v ) {
			$v = (string) $v;
			if ( '' === $v ) {
				continue;
			}
			// Limita Excel e în caractere (nu în bytes).
			if ( strlen( $v ) > self::XLSX_MAX_CELL && ( ! function_exists( 'mb_strlen' ) || mb_strlen( $v, 'UTF-8' ) > self::XLSX_MAX_CELL ) ) {
				$v = function_exists( 'mb_substr' ) ? mb_substr( $v, 0, self::XLSX_MAX_CELL, 'UTF-8' ) : substr( $v, 0, self::XLSX_MAX_CELL );
				++$truncated;
			}
			// Caracterele de control (în afară de tab / rând nou) nu sunt permise în XML.
			$v     = (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $v );
			$style = empty( $styles[ $i ] ) ? '' : ' s="' . (int) $styles[ $i ] . '"';
			$xml  .= '<c r="' . self::column_letter( $i ) . $r . '"' . $style . ' t="inlineStr"><is><t xml:space="preserve">' . htmlspecialchars( $v, ENT_XML1 | ENT_QUOTES, 'UTF-8' ) . '</t></is></c>';
		}
		return $xml . '</row>';
	}

	/**
	 * Litera coloanei Excel (0 = A, 26 = AA).
	 *
	 * @param int $i Indexul.
	 * @return string
	 */
	private static function column_letter( $i ) {
		$s = '';
		for ( ++$i; $i > 0; $i = intdiv( $i - 1, 26 ) ) {
			$s = chr( 65 + ( $i - 1 ) % 26 ) . $s;
		}
		return $s;
	}

	/**
	 * Text UTF-8 → Windows-1250. „ș” / „ț” (cu virgulă) nu există în Windows-1250: devin „ş” / „ţ” (cu sedilă),
	 * cum le scrie Excel; alte caractere fără echivalent se transliterează sau se omit.
	 *
	 * @param string $s Textul.
	 * @return string
	 */
	private static function to_1250( $s ) {
		$s = strtr(
			$s,
			array(
				'ș' => 'ş',
				'Ș' => 'Ş',
				'ț' => 'ţ',
				'Ț' => 'Ţ',
			)
		);
		$c = function_exists( 'iconv' ) ? @iconv( 'UTF-8', 'WINDOWS-1250//TRANSLIT//IGNORE', $s ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		return false === $c ? $s : $c;
	}

	/**
	 * Fișierul temporar cu rândurile foii Excel (extensia .part: curățarea automată îl recunoaște).
	 *
	 * @param string $path Fișierul final.
	 * @return string
	 */
	public static function sheet_file( $path ) {
		return $path . '.sheet.part';
	}

	/**
	 * Fișierul temporar cu foaia Excel completă, înainte de împachetare.
	 *
	 * @param string $path Fișierul final.
	 * @return string
	 */
	public static function body_file( $path ) {
		return $path . '.body.part';
	}

	/**
	 * Scrie (implicit la final) într-un fișier.
	 *
	 * @param string $file   Fișierul.
	 * @param string $data   Datele.
	 * @param bool   $append La final.
	 * @throws RuntimeException Dacă fișierul nu poate fi scris.
	 */
	private function put( $file, $data, $append = true ) {
		if ( false === file_put_contents( $file, $data, $append ? FILE_APPEND : 0 ) ) {
			throw new RuntimeException( esc_html__( 'The export file could not be written. Check that wp-content/uploads is writable.', 'savu-marius-import-export' ) );
		}
	}
}
