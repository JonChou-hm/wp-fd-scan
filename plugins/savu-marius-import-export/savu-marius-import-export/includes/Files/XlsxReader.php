<?php
/**
 * Citirea unui fișier Excel (.xlsx) în flux (streaming), cu ZipArchive + XMLReader, fără biblioteci externe.
 *
 * Motiv (decizia lui Marius): nicio versiune OpenSpout nu acoperă PHP 8.0 – 8.5.
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport\Files;

use RuntimeException;
use XMLReader;
use ZipArchive;

defined( 'ABSPATH' ) || exit;

// Proprietățile native XMLReader (nodeType, localName, isEmptyElement) nu sunt în snake_case.
// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase

/**
 * Foile unui registru și rândurile unei foi, numerotate ca în Excel (primul rând = 1), cu celulele indexate de la 0.
 */
class XlsxReader {

	/**
	 * ID-urile formatelor numerice predefinite care sunt date calendaristice.
	 */
	const DATE_FORMAT_IDS = array( 14, 15, 16, 17, 18, 19, 20, 21, 22, 27, 30, 36, 45, 46, 47, 50, 57 );

	/**
	 * Calea fișierului.
	 *
	 * @var string
	 */
	private $path;

	/**
	 * Arhiva.
	 *
	 * @var ZipArchive
	 */
	private $zip;

	/**
	 * Foile: [name, path].
	 *
	 * @var array[]
	 */
	private $sheets = array();

	/**
	 * Registrul folosește sistemul de date 1904 (Excel vechi pentru Mac).
	 *
	 * @var bool
	 */
	private $date1904 = false;

	/**
	 * Textele comune (sharedStrings), încărcate la prima citire a unei foi.
	 *
	 * @var string[]|null
	 */
	private $strings = null;

	/**
	 * Pentru fiecare stil de celulă (indexul din cellXfs): este format de dată.
	 *
	 * @var bool[]|null
	 */
	private $date_styles = null;

	/**
	 * Extensiile PHP necesare sunt disponibile.
	 *
	 * @return bool
	 */
	public static function available() {
		return class_exists( 'ZipArchive' ) && class_exists( 'XMLReader' );
	}

	/**
	 * Deschide registrul.
	 *
	 * @param string $path Calea fișierului.
	 * @throws RuntimeException Dacă extensiile lipsesc sau fișierul nu este un .xlsx valid.
	 */
	public function __construct( $path ) {
		if ( ! self::available() ) {
			throw new RuntimeException( esc_html__( 'This server cannot read Excel files (the PHP “zip” extension is missing). Open the file in Excel and save it as CSV (UTF-8), then upload the CSV.', 'savu-marius-import-export' ) );
		}
		$this->path = $path;
		$this->zip  = new ZipArchive();
		if ( true !== $this->zip->open( $path, ZipArchive::RDONLY ) ) {
			throw new RuntimeException( esc_html__( 'The file is not a valid Excel (.xlsx) file. If it is an old .xls file, open it in Excel and save it as .xlsx or CSV.', 'savu-marius-import-export' ) );
		}
		$this->load_workbook();
	}

	/**
	 * Închide arhiva.
	 */
	public function __destruct() {
		if ( $this->zip instanceof ZipArchive ) {
			@$this->zip->close(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- poate fi deja închisă.
		}
	}

	/**
	 * Numele foilor, în ordinea din registru.
	 *
	 * @return string[]
	 */
	public function sheet_names() {
		return array_column( $this->sheets, 'name' );
	}

	/**
	 * Rândurile unei foi.
	 *
	 * @param int $sheet Indexul foii (0 = prima).
	 * @param int $limit Numărul maxim de rânduri nevide (0 = toate).
	 * @return array<int, string[]> Numărul rândului din Excel => celulele (index de coloană de la 0). Rândurile goale lipsesc.
	 * @throws RuntimeException Dacă foaia nu există sau nu poate fi citită.
	 */
	public function rows( $sheet = 0, $limit = 0 ) {
		if ( ! isset( $this->sheets[ $sheet ] ) ) {
			throw new RuntimeException( esc_html__( 'The selected sheet does not exist in this Excel file.', 'savu-marius-import-export' ) );
		}
		$this->load_strings();
		$this->load_styles();

		$xml = $this->open_xml( $this->sheets[ $sheet ]['path'] );
		if ( ! $xml ) {
			throw new RuntimeException( esc_html__( 'The Excel sheet could not be read. Save the file again in Excel and retry.', 'savu-marius-import-export' ) );
		}

		$rows    = array();
		$row_num = 0;
		while ( $xml->read() ) {
			if ( XMLReader::ELEMENT !== $xml->nodeType || 'row' !== $xml->localName ) {
				continue;
			}
			$r       = $xml->getAttribute( 'r' );
			$row_num = null !== $r && '' !== $r ? (int) $r : $row_num + 1;
			$cells   = $this->read_row( $xml );
			if ( $cells ) {
				$rows[ $row_num ] = $cells;
				if ( $limit && count( $rows ) >= $limit ) {
					break;
				}
			}
		}
		$xml->close();
		return $rows;
	}

	/**
	 * Celulele unui element <row>; cursorul rămâne pe sfârșitul rândului.
	 *
	 * @param XMLReader $xml Cititorul, poziționat pe <row>.
	 * @return string[] Doar celulele nevide, completate cu '' între ele; [] pentru un rând gol.
	 */
	private function read_row( XMLReader $xml ) {
		$cells = array();
		if ( $xml->isEmptyElement ) {
			return $cells;
		}
		$col = -1;
		while ( $xml->read() ) {
			if ( XMLReader::END_ELEMENT === $xml->nodeType && 'row' === $xml->localName ) {
				break;
			}
			if ( XMLReader::ELEMENT !== $xml->nodeType || 'c' !== $xml->localName ) {
				continue;
			}
			$ref   = (string) $xml->getAttribute( 'r' );
			$col   = '' !== $ref ? self::column_index( $ref ) : $col + 1;
			$type  = (string) $xml->getAttribute( 't' );
			$style = (int) $xml->getAttribute( 's' );
			$value = $this->read_cell( $xml, $type, $style );
			if ( '' !== $value ) {
				$cells[ $col ] = $value;
			}
		}
		if ( ! $cells ) {
			return array();
		}
		$out = array_fill( 0, max( array_keys( $cells ) ) + 1, '' );
		foreach ( $cells as $i => $v ) {
			$out[ $i ] = $v;
		}
		return $out;
	}

	/**
	 * Valoarea unei celule <c>; cursorul rămâne pe sfârșitul celulei.
	 *
	 * @param XMLReader $xml   Cititorul, poziționat pe <c>.
	 * @param string    $type  Atributul t: s | inlineStr | str | b | e | n | d.
	 * @param int       $style Indexul stilului (atributul s).
	 * @return string
	 */
	private function read_cell( XMLReader $xml, $type, $style ) {
		if ( $xml->isEmptyElement ) {
			return '';
		}
		$raw    = '';
		$inline = '';
		$depth  = $xml->depth;
		while ( $xml->read() ) {
			if ( XMLReader::END_ELEMENT === $xml->nodeType && 'c' === $xml->localName && $xml->depth === $depth ) {
				break;
			}
			if ( XMLReader::ELEMENT !== $xml->nodeType ) {
				continue;
			}
			if ( 'v' === $xml->localName ) {
				$raw = $xml->readString();
			} elseif ( 't' === $xml->localName && 'inlineStr' === $type ) {
				$inline .= $xml->readString();
			} elseif ( 'rPh' === $xml->localName ) {
				$xml->next(); // Textul fonetic (japoneză) nu face parte din valoare.
			}
		}

		switch ( $type ) {
			case 's':
				return isset( $this->strings[ (int) $raw ] ) ? $this->strings[ (int) $raw ] : '';
			case 'inlineStr':
				return $inline;
			case 'str':
			case 'd':
				return $raw;
			case 'b':
				return '1' === $raw ? '1' : '0';
			case 'e':
				return ''; // Erori de formulă (#N/A, #REF! ...).
			default:
				return $this->number( $raw, $style );
		}
	}

	/**
	 * Un număr Excel ca text: data calendaristică (după stil) sau numărul fără erori de virgulă mobilă.
	 *
	 * @param string $raw   Valoarea din XML.
	 * @param int    $style Indexul stilului.
	 * @return string
	 */
	private function number( $raw, $style ) {
		if ( '' === $raw || ! is_numeric( $raw ) ) {
			return $raw;
		}
		if ( ! empty( $this->date_styles[ $style ] ) ) {
			return $this->date( (float) $raw );
		}
		// Excel salvează uneori 0.30000000000000004 în loc de 0.3: 15 cifre semnificative, ca în Excel.
		$f = (float) $raw;
		if ( is_finite( $f ) && ( strlen( $raw ) > 15 || false !== stripos( $raw, 'e' ) ) ) {
			$g = sprintf( '%.15G', $f );
			if ( false === stripos( $g, 'e' ) ) {
				return $g;
			}
		}
		return $raw;
	}

	/**
	 * Numărul serial Excel ca dată: Y-m-d sau Y-m-d H:i:s.
	 *
	 * @param float $serial Numărul serial.
	 * @return string
	 */
	private function date( $serial ) {
		$base = $this->date1904 ? 24107 : 25569; // Zilele dintre epoca Excel și 1970-01-01.
		$ts   = (int) round( ( $serial - $base ) * 86400 );
		return floor( $serial ) === $serial ? gmdate( 'Y-m-d', $ts ) : gmdate( 'Y-m-d H:i:s', $ts );
	}

	/**
	 * Indexul coloanei (de la 0) dintr-o referință de celulă: A1 → 0, K8 → 10, AA3 → 26.
	 *
	 * @param string $ref Referința.
	 * @return int
	 */
	public static function column_index( $ref ) {
		$n   = 0;
		$len = strlen( $ref );
		for ( $i = 0; $i < $len; $i++ ) {
			$c = ord( strtoupper( $ref[ $i ] ) );
			if ( $c < 65 || $c > 90 ) {
				break;
			}
			$n = $n * 26 + ( $c - 64 );
		}
		return max( 0, $n - 1 );
	}

	/**
	 * Foile din workbook.xml și căile lor (din workbook.xml.rels).
	 *
	 * @throws RuntimeException Dacă registrul nu are foi.
	 */
	private function load_workbook() {
		$rels = array();
		$xml  = $this->open_xml( 'xl/_rels/workbook.xml.rels' );
		if ( $xml ) {
			while ( $xml->read() ) {
				if ( XMLReader::ELEMENT === $xml->nodeType && 'Relationship' === $xml->localName ) {
					$target                                      = (string) $xml->getAttribute( 'Target' );
					$target                                      = '/' === substr( $target, 0, 1 ) ? ltrim( $target, '/' ) : 'xl/' . $target;
					$rels[ (string) $xml->getAttribute( 'Id' ) ] = $target;
				}
			}
			$xml->close();
		}

		$xml = $this->open_xml( 'xl/workbook.xml' );
		if ( $xml ) {
			while ( $xml->read() ) {
				if ( XMLReader::ELEMENT !== $xml->nodeType ) {
					continue;
				}
				if ( 'workbookPr' === $xml->localName ) {
					$this->date1904 = in_array( (string) $xml->getAttribute( 'date1904' ), array( '1', 'true' ), true );
				} elseif ( 'sheet' === $xml->localName ) {
					$rid  = (string) $xml->getAttributeNs( 'id', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships' );
					$path = isset( $rels[ $rid ] ) ? $rels[ $rid ] : 'xl/worksheets/sheet' . ( count( $this->sheets ) + 1 ) . '.xml';
					if ( false !== $this->zip->locateName( $path ) ) {
						$this->sheets[] = array(
							'name' => (string) $xml->getAttribute( 'name' ),
							'path' => $path,
						);
					}
				}
			}
			$xml->close();
		}

		if ( ! $this->sheets ) {
			throw new RuntimeException( esc_html__( 'The Excel file contains no sheets with data.', 'savu-marius-import-export' ) );
		}
	}

	/**
	 * Textele comune.
	 */
	private function load_strings() {
		if ( null !== $this->strings ) {
			return;
		}
		$this->strings = array();
		$xml           = $this->open_xml( 'xl/sharedStrings.xml' );
		if ( ! $xml ) {
			return;
		}
		$current = null;
		while ( $xml->read() ) {
			if ( XMLReader::ELEMENT === $xml->nodeType ) {
				if ( 'si' === $xml->localName ) {
					$current = '';
					if ( $xml->isEmptyElement ) {
						$this->strings[] = '';
						$current         = null;
					}
				} elseif ( 't' === $xml->localName && null !== $current ) {
					$current .= $xml->readString();
				} elseif ( 'rPh' === $xml->localName ) {
					$xml->next();
				}
			} elseif ( XMLReader::END_ELEMENT === $xml->nodeType && 'si' === $xml->localName ) {
				$this->strings[] = (string) $current;
				$current         = null;
			}
		}
		$xml->close();
	}

	/**
	 * Stilurile care afișează o dată calendaristică.
	 */
	private function load_styles() {
		if ( null !== $this->date_styles ) {
			return;
		}
		$this->date_styles = array();
		$xml               = $this->open_xml( 'xl/styles.xml' );
		if ( ! $xml ) {
			return;
		}
		$custom = array();
		$in_xfs = false;
		while ( $xml->read() ) {
			if ( XMLReader::ELEMENT === $xml->nodeType ) {
				if ( 'numFmt' === $xml->localName ) {
					$custom[ (int) $xml->getAttribute( 'numFmtId' ) ] = self::is_date_format( (string) $xml->getAttribute( 'formatCode' ) );
				} elseif ( 'cellXfs' === $xml->localName ) {
					$in_xfs = true;
				} elseif ( 'xf' === $xml->localName && $in_xfs ) {
					$id                  = (int) $xml->getAttribute( 'numFmtId' );
					$this->date_styles[] = isset( $custom[ $id ] ) ? $custom[ $id ] : in_array( $id, self::DATE_FORMAT_IDS, true );
				}
			} elseif ( XMLReader::END_ELEMENT === $xml->nodeType && 'cellXfs' === $xml->localName ) {
				break;
			}
		}
		$xml->close();
	}

	/**
	 * Un cod de format personalizat afișează o dată (conține d / m / y / h / s în afara textelor și culorilor).
	 *
	 * @param string $code Codul formatului.
	 * @return bool
	 */
	public static function is_date_format( $code ) {
		$code = preg_replace( '/"[^"]*"|\[[^\]]*\]|\\\\.|_.|\*./', '', $code );
		return (bool) preg_match( '/[dmyhs]/i', (string) $code ) && ! preg_match( '/^[#0.,%E+\- ]*$/i', (string) $code );
	}

	/**
	 * Un fișier XML din arhivă, citit în flux.
	 *
	 * @param string $name Calea din arhivă.
	 * @return XMLReader|null
	 */
	private function open_xml( $name ) {
		if ( false === $this->zip->locateName( $name ) ) {
			return null;
		}
		$xml = new XMLReader();
		// Fluxul zip:// citește direct din arhivă, fără să extragă fișierul în memorie.
		if ( @$xml->open( 'zip://' . $this->path . '#' . $name, null, LIBXML_NONET | LIBXML_COMPACT ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return $xml;
		}
		$content = $this->zip->getFromName( $name );
		if ( false === $content || ! $xml->XML( $content, null, LIBXML_NONET | LIBXML_COMPACT ) ) {
			return null;
		}
		return $xml;
	}
}
