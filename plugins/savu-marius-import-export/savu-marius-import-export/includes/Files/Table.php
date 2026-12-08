<?php
/**
 * Un fișier încărcat (CSV sau XLSX) văzut ca tabel: antet, coloane, rânduri de date (PRD §5, pasul 1).
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport\Files;

use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * Citește fișierul o singură dată și expune antetul, coloanele (cu chei stabile) și rândurile de date.
 */
class Table {

	/**
	 * Tipurile acceptate.
	 */
	const TYPES = array( 'csv', 'xlsx' );

	/**
	 * Tipul fișierului: csv | xlsx.
	 *
	 * @var string
	 */
	public $type = 'csv';

	/**
	 * Foile (doar XLSX).
	 *
	 * @var string[]
	 */
	public $sheets = array();

	/**
	 * Foaia aleasă (index de la 0).
	 *
	 * @var int
	 */
	public $sheet = 0;

	/**
	 * Separatorul (doar CSV).
	 *
	 * @var string
	 */
	public $delimiter = '';

	/**
	 * Encoding-ul detectat (doar CSV).
	 *
	 * @var string
	 */
	public $encoding = '';

	/**
	 * Numărul rândului de antet (ca în fișier, de la 1).
	 *
	 * @var int
	 */
	public $header_row = 1;

	/**
	 * Toate rândurile nevide: numărul rândului => celulele.
	 *
	 * @var array<int, string[]>
	 */
	private $raw = array();

	/**
	 * Coloanele, calculate o singură dată.
	 *
	 * @var array[]|null
	 */
	private $columns = null;

	/**
	 * Tipul unui fișier după extensie.
	 *
	 * @param string $name Numele fișierului.
	 * @return string csv | xlsx | ''
	 */
	public static function type_from_name( $name ) {
		$ext = strtolower( (string) pathinfo( (string) $name, PATHINFO_EXTENSION ) );
		if ( in_array( $ext, array( 'csv', 'txt', 'tsv' ), true ) ) {
			return 'csv';
		}
		return 'xlsx' === $ext ? 'xlsx' : '';
	}

	/**
	 * Deschide un fișier.
	 *
	 * @param string $path     Calea.
	 * @param string $type     csv | xlsx.
	 * @param array  $settings sheet (int), header_row (int, 0 = automat), delimiter (string, '' = automat).
	 * @return self
	 * @throws RuntimeException Dacă fișierul nu poate fi citit sau nu are date.
	 */
	public static function open( $path, $type, array $settings = array() ) {
		$t       = new self();
		$t->type = in_array( $type, self::TYPES, true ) ? $type : 'csv';

		if ( 'xlsx' === $t->type ) {
			$reader    = new XlsxReader( $path );
			$t->sheets = $reader->sheet_names();
			$t->sheet  = isset( $settings['sheet'] ) ? max( 0, min( count( $t->sheets ) - 1, (int) $settings['sheet'] ) ) : 0;
			$t->raw    = $reader->rows( $t->sheet );
		} else {
			$res          = CsvReader::read_rows( $path, isset( $settings['delimiter'] ) ? (string) $settings['delimiter'] : '' );
			$t->raw       = $res['rows'];
			$t->delimiter = $res['delimiter'];
			$t->encoding  = $res['encoding'];
		}
		// Rândurile cu toate celulele goale (ex. doar spații) nu contează.
		$t->raw = array_filter(
			$t->raw,
			static function ( $cells ) {
				return '' !== trim( implode( '', $cells ) );
			}
		);
		if ( ! $t->raw ) {
			throw new RuntimeException( esc_html__( 'The file contains no data. Check that you uploaded the right file (and, for Excel, the right sheet).', 'savu-marius-import-export' ) );
		}

		$first         = (int) array_key_first( $t->raw );
		$wanted        = isset( $settings['header_row'] ) ? (int) $settings['header_row'] : 0;
		$t->header_row = $wanted > 0 ? $wanted : $first;
		if ( ! isset( $t->raw[ $t->header_row ] ) ) {
			throw new RuntimeException(
				/* translators: %d: row number */
				esc_html( sprintf( __( 'Row %d is empty and cannot be the header row. Choose the row that contains the column names.', 'savu-marius-import-export' ), $t->header_row ) )
			);
		}
		return $t;
	}

	/**
	 * Antetul (celulele rândului de antet, fără spații la capete).
	 *
	 * @return string[]
	 */
	public function header() {
		return array_map( 'trim', $this->raw[ $this->header_row ] );
	}

	/**
	 * Rândurile de date: cele de după antet.
	 *
	 * @return array<int, string[]>
	 */
	public function rows() {
		$out = array();
		foreach ( $this->raw as $n => $cells ) {
			if ( $n > $this->header_row ) {
				$out[ $n ] = $cells;
			}
		}
		return $out;
	}

	/**
	 * Coloanele. Cheia folosită în mapare este numele din antet; pentru o coloană fără nume sau cu nume repetat,
	 * cheia este „#N” (N = poziția coloanei, de la 1).
	 *
	 * @return array[] [key, label, index, letter, samples]
	 */
	public function columns() {
		if ( null !== $this->columns ) {
			return $this->columns;
		}
		$header = $this->header();
		$width  = count( $header );
		$rows   = $this->rows();
		foreach ( $rows as $cells ) {
			// Coloanele fără antet, dar cu date (ex. o notă scrisă lângă tabel), apar și ele.
			for ( $i = count( $cells ) - 1; $i >= $width; $i-- ) {
				if ( '' !== trim( $cells[ $i ] ) ) {
					$width = $i + 1;
					break;
				}
			}
		}

		$seen = array();
		foreach ( $header as $h ) {
			$k          = self::lower( $h );
			$seen[ $k ] = isset( $seen[ $k ] ) ? $seen[ $k ] + 1 : 1;
		}

		$this->columns = array();
		for ( $i = 0; $i < $width; $i++ ) {
			$label   = isset( $header[ $i ] ) ? $header[ $i ] : '';
			$unique  = '' !== $label && 1 === $seen[ self::lower( $label ) ] && '#' !== substr( $label, 0, 1 );
			$samples = array();
			foreach ( $rows as $cells ) {
				if ( isset( $cells[ $i ] ) && '' !== trim( $cells[ $i ] ) ) {
					$samples[] = $cells[ $i ];
					if ( count( $samples ) >= 3 ) {
						break;
					}
				}
			}
			$this->columns[] = array(
				'key'     => $unique ? $label : '#' . ( $i + 1 ),
				'label'   => $label,
				'index'   => $i,
				'letter'  => self::letter( $i ),
				'samples' => $samples,
			);
		}
		return $this->columns;
	}

	/**
	 * Indexul fiecărei chei de coloană.
	 *
	 * @return array<string, int>
	 */
	public function column_index() {
		$out = array();
		foreach ( $this->columns() as $c ) {
			$out[ $c['key'] ] = $c['index'];
		}
		return $out;
	}

	/**
	 * Informațiile pentru pasul 1: foi, separator, encoding, antet, coloane, primele rânduri și totaluri.
	 *
	 * @param int $preview Numărul de rânduri de previzualizare.
	 * @return array
	 */
	public function inspect( $preview = 10 ) {
		$rows = $this->rows();
		$out  = array();
		foreach ( array_slice( $rows, 0, $preview, true ) as $n => $cells ) {
			$out[] = array(
				'row'   => $n,
				'cells' => $cells,
			);
		}
		$candidates = array();
		foreach ( array_slice( array_keys( $this->raw ), 0, 10 ) as $n ) {
			$candidates[] = array(
				'row'   => $n,
				'cells' => array_slice( $this->raw[ $n ], 0, 12 ),
			);
		}
		return array(
			'type'           => $this->type,
			'sheets'         => $this->sheets,
			'sheet'          => $this->sheet,
			'delimiter'      => $this->delimiter,
			'encoding'       => $this->encoding,
			'header_row'     => $this->header_row,
			'header_options' => $candidates,
			'columns'        => $this->columns(),
			'preview'        => $out,
			'total_rows'     => count( $rows ),
			'total_columns'  => count( $this->columns() ),
		);
	}

	/**
	 * Litera coloanei, ca în Excel: 0 → A, 26 → AA.
	 *
	 * @param int $i Indexul.
	 * @return string
	 */
	public static function letter( $i ) {
		$s = '';
		for ( $n = $i + 1; $n > 0; $n = intdiv( $n - 1, 26 ) ) {
			$s = chr( 65 + ( $n - 1 ) % 26 ) . $s;
		}
		return $s;
	}

	/**
	 * Minuscule, cu diacritice.
	 *
	 * @param string $s Textul.
	 * @return string
	 */
	private static function lower( $s ) {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $s, 'UTF-8' ) : strtolower( $s );
	}
}
