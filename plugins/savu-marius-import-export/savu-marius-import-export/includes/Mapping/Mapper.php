<?php
/**
 * Maparea coloanelor: din orice fișier (CSV / XLSX) în rândurile pe care le înțelege motorul (formatul WP Imp Exp).
 *
 * Motorul portat din v1.1 rămâne neschimbat: Mapper-ul produce un tabel cu antetele lui (Engine\Row::ALIASES),
 * inclusiv rândurile de variații generate dintr-o coloană (modul B).
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport\Mapping;

use SavuMarius\ImportExport\Engine\Dataset;
use SavuMarius\ImportExport\Engine\Row;
use SavuMarius\ImportExport\Files\Table;
use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * Aplică o mapare pe rândurile unui fișier.
 *
 * Structura unei mapări (JSON, salvată în job și în șabloane):
 *     fields:     { cheie câmp: Spec }                         — vezi Fields::DEFS
 *     variations: { mode: rows | column | none, … }            — modurile A / B / C din PRD
 *     attributes: [ { label, name, values, separator, variation, visible, global, position } ]
 *     meta:       [ { key, value: Spec } ]
 *
 * Spec = { sources: [chei coloane], separator, template, transforms: [], list, hier } sau un text fix.
 * - sources: coloanele concatenate cu `separator` (cele goale se omit);
 * - template: dacă e completat, înlocuiește sources: text fix cu {cheie coloană}, ex. „{COD}-RED”;
 * - transforms: lanțul din Transforms;
 * - list: separatorul elementelor dintr-o celulă la câmpurile listă (categorii, etichete, imagini), implicit „|”;
 * - hier: separatorul ierarhiei la categorii, implicit „>”.
 */
class Mapper {

	/**
	 * Modurile de variații.
	 */
	const MODES = array( 'rows', 'column', 'none' );

	/**
	 * Separatorii impliciți ai valorilor din modul B (PRD §5).
	 */
	const VALUE_SEPARATORS = array( ', ', ';', ' și ', ' si ', ' SI ' );

	/**
	 * Prefixul coloanelor de meta în tabelul motorului.
	 */
	const META_PREFIX = 'meta:';

	/**
	 * Maparea normalizată.
	 *
	 * @var array
	 */
	private $mapping;

	/**
	 * Opțiunile importului (mode, images, download).
	 *
	 * @var array
	 */
	private $options;

	/**
	 * Indexul coloanelor: cheie => poziție.
	 *
	 * @var array<string, int>
	 */
	private $index = array();

	/**
	 * Constructor.
	 *
	 * @param array $mapping Maparea.
	 * @param array $options Opțiunile importului: mode (skip | update | update_only), match (sku | title | id),
	 *                       images (auto | title | filename | url | id), download.
	 */
	public function __construct( array $mapping, array $options = array() ) {
		$this->mapping = self::normalize( $mapping );
		$this->options = wp_parse_args(
			$options,
			array(
				'mode'     => 'skip',
				'match'    => 'sku',
				'images'   => 'auto',
				'download' => true,
			)
		);
	}

	// Structura mapării.

	/**
	 * Maparea completată cu valorile implicite și curățată de chei necunoscute.
	 *
	 * @param array $m Maparea primită.
	 * @return array
	 */
	public static function normalize( array $m ) {
		$out = array(
			'fields'     => array(),
			'variations' => self::normalize_variations( isset( $m['variations'] ) && is_array( $m['variations'] ) ? $m['variations'] : array() ),
			'attributes' => array(),
			'meta'       => array(),
		);
		foreach ( isset( $m['fields'] ) && is_array( $m['fields'] ) ? $m['fields'] : array() as $key => $spec ) {
			if ( Fields::exists( $key ) ) {
				$spec = self::spec( $spec, Fields::default_separator( $key ) );
				if ( self::is_mapped( $spec ) ) {
					$out['fields'][ $key ] = $spec;
				}
			}
		}
		foreach ( isset( $m['attributes'] ) && is_array( $m['attributes'] ) ? $m['attributes'] : array() as $a ) {
			if ( ! is_array( $a ) ) {
				continue;
			}
			$out['attributes'][] = array(
				'label'     => isset( $a['label'] ) ? trim( (string) $a['label'] ) : '',
				'name'      => self::spec( isset( $a['name'] ) ? $a['name'] : '' ),
				'values'    => self::spec( isset( $a['values'] ) ? $a['values'] : '' ),
				'separator' => isset( $a['separator'] ) && '' !== $a['separator'] ? (string) $a['separator'] : 'auto',
				'variation' => self::spec( isset( $a['variation'] ) ? $a['variation'] : '' ),
				'visible'   => self::spec( isset( $a['visible'] ) ? $a['visible'] : 'yes' ),
				'global'    => self::spec( isset( $a['global'] ) ? $a['global'] : '' ),
				'position'  => self::spec( isset( $a['position'] ) ? $a['position'] : '' ),
			);
		}
		foreach ( isset( $m['meta'] ) && is_array( $m['meta'] ) ? $m['meta'] : array() as $meta ) {
			if ( is_array( $meta ) && isset( $meta['key'] ) && '' !== trim( (string) $meta['key'] ) ) {
				$out['meta'][] = array(
					'key'   => trim( (string) $meta['key'] ),
					'value' => self::spec( isset( $meta['value'] ) ? $meta['value'] : '' ),
				);
			}
		}
		return $out;
	}

	/**
	 * Setările modului de variații, cu valorile implicite.
	 *
	 * @param array $v Setările primite.
	 * @return array
	 */
	private static function normalize_variations( array $v ) {
		$v                          = wp_parse_args(
			$v,
			array(
				'mode'                  => 'rows',
				'source'                => '',
				'attribute'             => '',
				'label'                 => '',
				'global'                => true,
				'visible'               => true,
				'separators'            => self::VALUE_SEPARATORS,
				'extract_number'        => false,
				'single_value_variable' => true,
				'sku_pattern'           => '{SKU}-{slug}',
			)
		);
		$v['mode']                  = in_array( $v['mode'], self::MODES, true ) ? $v['mode'] : 'rows';
		$v['source']                = self::spec( $v['source'] );
		$v['attribute']             = trim( (string) $v['attribute'] );
		$v['label']                 = trim( (string) $v['label'] );
		$v['global']                = (bool) $v['global'];
		$v['visible']               = (bool) $v['visible'];
		$v['separators']            = array_values( array_filter( array_map( 'strval', (array) $v['separators'] ), 'strlen' ) );
		$v['extract_number']        = (bool) $v['extract_number'];
		$v['single_value_variable'] = (bool) $v['single_value_variable'];
		$v['sku_pattern']           = (string) $v['sku_pattern'];
		return $v;
	}

	/**
	 * Un Spec complet. Un text simplu devine text fix (template).
	 *
	 * @param mixed  $spec      Spec-ul primit.
	 * @param string $separator Separatorul implicit între coloane.
	 * @return array
	 */
	public static function spec( $spec, $separator = ' ' ) {
		if ( is_bool( $spec ) ) {
			$spec = $spec ? 'yes' : 'no';
		}
		if ( ! is_array( $spec ) ) {
			$spec = array( 'template' => (string) $spec );
		}
		$sources = isset( $spec['sources'] ) ? (array) $spec['sources'] : array();
		return array(
			'sources'    => array_values( array_filter( array_map( 'strval', $sources ), 'strlen' ) ),
			'separator'  => isset( $spec['separator'] ) ? (string) $spec['separator'] : $separator,
			'template'   => isset( $spec['template'] ) ? (string) $spec['template'] : '',
			'transforms' => isset( $spec['transforms'] ) && is_array( $spec['transforms'] ) ? array_values( array_filter( $spec['transforms'], 'is_array' ) ) : array(),
			'list'       => isset( $spec['list'] ) && '' !== $spec['list'] ? (string) $spec['list'] : '|',
			'hier'       => isset( $spec['hier'] ) && '' !== $spec['hier'] ? (string) $spec['hier'] : '>',
		);
	}

	/**
	 * Spec-ul are o sursă: coloane sau text fix.
	 *
	 * @param array $spec Spec-ul.
	 * @return bool
	 */
	public static function is_mapped( array $spec ) {
		return $spec['sources'] || '' !== $spec['template'];
	}

	/**
	 * Maparea normalizată.
	 *
	 * @return array
	 */
	public function mapping() {
		return $this->mapping;
	}

	// Validare.

	/**
	 * Erorile opțiunilor pasului 3 care depind de mapare (ex. „Statusul din fișier” fără coloană).
	 *
	 * @return string[]
	 */
	public function validate_options() {
		$errors = array();
		$f      = $this->mapping['fields'];
		$mode   = $this->options['mode'];
		$match  = isset( $this->options['match'] ) ? $this->options['match'] : 'sku';

		// Coloanele obligatorii depind de mod și de cheia de potrivire alese în pasul 3. Titlul nu e obligatoriu la mapare:
		// lipsa lui la un produs nou e eroare pe rândul respectiv, în previzualizare.
		if ( 'id' === $match && 'skip' !== $mode && empty( $f['id'] ) ) {
			$errors[] = __( 'Map the ID column to find existing products by ID, or choose another matching key in step 3.', 'savu-marius-import-export' );
		}
		if ( 'title' === $match && 'skip' !== $mode && empty( $f['title'] ) ) {
			$errors[] = __( 'Map the Title column to find existing products by their exact title, or choose another matching key in step 3.', 'savu-marius-import-export' );
		}
		if ( 'sku' === $match && 'update_only' === $mode && empty( $f['sku'] ) ) {
			$errors[] = __( 'Map the SKU column (the products to update are found by SKU).', 'savu-marius-import-export' );
		}
		if ( 'sku' === $match && 'update' === $mode && empty( $f['sku'] ) ) {
			$errors[] = __( 'Map the SKU column to update existing products (they are matched by SKU), or choose “Exact title” as the matching key in step 3.', 'savu-marius-import-export' );
		}
		if ( ! $errors && empty( $f['title'] ) && empty( $f['sku'] ) && ! ( 'id' === $match && ! empty( $f['id'] ) ) ) {
			$errors[] = __( 'Map the Title column (needed for new products) or the SKU column (to find existing products).', 'savu-marius-import-export' );
		}
		if ( isset( $this->options['status'] ) && 'file' === $this->options['status'] && 'update_only' !== $mode && empty( $f['status'] ) ) {
			$errors[] = __( 'You chose “Status from the file” for new products: choose the column with the status, or choose Published or Draft.', 'savu-marius-import-export' );
		}
		return $errors;
	}

	/**
	 * Toate erorile: ale mapării și ale opțiunilor (înainte de preview și de pornirea importului).
	 *
	 * @param array[] $columns Coloanele fișierului.
	 * @return string[]
	 */
	public function validate_all( array $columns ) {
		return array_merge( $this->validate( $columns ), $this->validate_options() );
	}

	/**
	 * Erorile mapării (pasul 2). Erorile care țin de opțiunile pasului 3 (inclusiv coloanele obligatorii, care depind de
	 * mod și de cheia de potrivire) sunt în validate_options(), ca să nu blocheze trecerea la pasul 3.
	 *
	 * @param array[] $columns Coloanele fișierului.
	 * @return string[]
	 */
	public function validate( array $columns ) {
		$errors = array();
		$m      = $this->mapping;
		$keys   = array_column( $columns, 'key' );
		$labels = Fields::labels();

		$v = $m['variations'];
		if ( 'column' === $v['mode'] ) {
			if ( ! self::is_mapped( $v['source'] ) ) {
				$errors[] = __( 'Variations from a column: choose the column that contains the values (for example “Size”).', 'savu-marius-import-export' );
			}
			if ( '' === $v['attribute'] ) {
				$errors[] = __( 'Variations from a column: choose the attribute the values belong to (an existing one or a new one).', 'savu-marius-import-export' );
			} elseif ( $v['global'] && strlen( wc_sanitize_taxonomy_name( $v['attribute'] ) ) > 28 ) {
				/* translators: %s: attribute name */
				$errors[] = sprintf( __( 'The attribute name “%s” is too long (maximum 28 characters for a global attribute).', 'savu-marius-import-export' ), $v['attribute'] );
			}
		}

		$specs = array();
		foreach ( $m['fields'] as $key => $spec ) {
			$specs[ $labels[ $key ] ] = $spec;
		}
		if ( 'column' === $v['mode'] ) {
			$specs[ __( 'Variation values', 'savu-marius-import-export' ) ] = $v['source'];
		}
		foreach ( $m['attributes'] as $i => $a ) {
			/* translators: %d: attribute number */
			$name = '' !== $a['label'] ? $a['label'] : sprintf( __( 'Attribute %d', 'savu-marius-import-export' ), $i + 1 );
			if ( ! self::is_mapped( $a['values'] ) ) {
				/* translators: %s: attribute name */
				$errors[] = sprintf( __( 'Attribute “%s”: choose the column with the values.', 'savu-marius-import-export' ), $name );
			}
			if ( '' === $a['label'] && ! self::is_mapped( $a['name'] ) ) {
				/* translators: %d: attribute number */
				$errors[] = sprintf( __( 'Attribute %d: enter a name or choose the column with the name.', 'savu-marius-import-export' ), $i + 1 );
			}
			$specs[ $name ] = $a['values'];
		}
		foreach ( $m['meta'] as $meta ) {
			if ( in_array( strtolower( $meta['key'] ), Dataset::META_BLACKLIST, true ) ) {
				/* translators: %s: meta key */
				$errors[] = sprintf( __( 'The custom field “%s” is managed by WooCommerce and cannot be imported. Remove it from the mapping.', 'savu-marius-import-export' ), $meta['key'] );
			}
			$specs[ $meta['key'] ] = $meta['value'];
		}

		foreach ( $specs as $label => $spec ) {
			foreach ( $spec['sources'] as $src ) {
				if ( ! in_array( $src, $keys, true ) ) {
					/* translators: 1: field label, 2: column name */
					$errors[] = sprintf( __( '%1$s: the column “%2$s” does not exist in this file. Choose another column.', 'savu-marius-import-export' ), $label, $src );
				}
			}
			foreach ( $spec['transforms'] as $t ) {
				if ( isset( $t['type'] ) && 'replace' === $t['type'] && ! empty( $t['regex'] ) && null === Transforms::regex( (string) ( isset( $t['search'] ) ? $t['search'] : '' ), ! empty( $t['case_sensitive'] ) ) ) {
					/* translators: %s: field label */
					$errors[] = sprintf( __( '%s: the regular expression in “Find and replace” is not valid.', 'savu-marius-import-export' ), $label );
				}
			}
		}
		return array_values( array_unique( $errors ) );
	}

	// Aplicarea mapării.

	/**
	 * Aplică maparea pe un fișier.
	 *
	 * @param Table $table Fișierul.
	 * @return array{header: string[], rows: array<int, string[]>, meta: array, ignored: int, ignored_rows: int[], products: int}
	 */
	public function apply( Table $table ) {
		$this->index  = $table->column_index();
		$assoc        = array();
		$ignored      = array();
		$products     = 0;
		$by_id        = 'id' === $this->options['match'];
		$meta_columns = array();
		$out_n        = 0;

		foreach ( $table->rows() as $n => $cells ) {
			$row  = $this->map_row( $cells );
			$type = isset( $row['product type'] ) ? $row['product type'] : '';
			// Un rând fără titlu rămâne dacă are SKU (sau ID, cu cheia ID) luat din fișier: actualizează un produs existent,
			// iar dacă produsul nu există, previzualizarea arată eroarea „lipsește titlul” pe rândul lui.
			$keep = '' !== ( isset( $row['title'] ) ? $row['title'] : '' )
				|| ( '' !== ( isset( $row['sku'] ) ? $row['sku'] : '' ) && $this->from_file( 'sku', $cells ) )
				|| ( $by_id && '' !== ( isset( $row['id'] ) ? $row['id'] : '' ) && $this->from_file( 'id', $cells ) )
				|| ( 'variation' === $type && '' !== ( isset( $row['parent'] ) ? $row['parent'] : '' ) );
			if ( ! $keep ) {
				$ignored[] = $n;
				continue;
			}
			foreach ( $this->expand( $row, $n ) as $r ) {
				// Rândurile generate (variațiile din modul B) primesc numărul rândului produsului.
				$assoc[] = array( $n, $r );
			}
			if ( 'variation' !== $type ) {
				++$products;
			}
		}

		$header = array( 'title' );
		$seen   = array( 'title' => true );
		foreach ( $assoc as $pair ) {
			foreach ( array_keys( $pair[1] ) as $k ) {
				if ( ! isset( $seen[ $k ] ) ) {
					$seen[ $k ] = true;
					$header[]   = $k;
				}
			}
		}
		foreach ( $this->mapping['meta'] as $meta ) {
			$meta_columns[ strtolower( self::META_PREFIX . $meta['key'] ) ] = $meta['key'];
		}

		$rows = array();
		foreach ( $assoc as $pair ) {
			$cells = array();
			foreach ( $header as $k ) {
				$cells[] = isset( $pair[1][ $k ] ) ? (string) $pair[1][ $k ] : '';
			}
			// Cheia unică păstrează ordinea; numărul rândului din fișier e în __row (vezi to_dataset).
			$rows[ ++$out_n ] = array(
				'n'     => $pair[0],
				'cells' => $cells,
			);
		}

		return array(
			'header'       => $header,
			'rows'         => $rows,
			'meta'         => $meta_columns,
			'ignored'      => count( $ignored ),
			'ignored_rows' => $ignored,
			'products'     => $products,
		);
	}

	/**
	 * Setul de date pentru motor.
	 *
	 * @param Table $table Fișierul.
	 * @return array{dataset: Dataset, ignored: int, ignored_rows: int[], products: int}
	 * @throws RuntimeException Dacă niciun rând nu devine produs.
	 */
	public function to_dataset( Table $table ) {
		$res = $this->apply( $table );
		if ( ! $res['rows'] ) {
			throw new RuntimeException(
				/* translators: %d: number of ignored rows */
				esc_html( sprintf( __( 'No row became a product: all %d rows have no title and no SKU. Check the mapping of the Title and SKU columns and the header row.', 'savu-marius-import-export' ), $res['ignored'] ) )
			);
		}
		$rows = array();
		foreach ( $res['rows'] as $i => $r ) {
			$rows[ $i ] = $r['cells'];
		}
		$ds = Dataset::from_table( $res['header'], $rows, $res['meta'] );
		// Numărul rândului din fișier (nu poziția în tabelul generat), pentru mesaje.
		foreach ( $ds->rows as $k => $row ) {
			$ds->rows[ $k ]['__row'] = $res['rows'][ $row['__row'] ]['n'];
		}
		return array(
			'dataset'      => $ds,
			'ignored'      => $res['ignored'],
			'ignored_rows' => $res['ignored_rows'],
			'products'     => $res['products'],
		);
	}

	/**
	 * Un rând din fișier → rândul motorului (chei = coloanele motorului).
	 *
	 * @param string[] $cells Celulele.
	 * @return array
	 */
	public function map_row( array $cells ) {
		$row    = array();
		$fields = $this->mapping['fields'];

		foreach ( $fields as $key => $spec ) {
			if ( in_array( $key, array( 'image', 'gallery' ), true ) ) {
				continue;
			}
			$value = self::normalize_value( $key, $this->value( $spec, $cells ), $spec );
			if ( '' !== $value ) {
				$row[ Fields::column( $key ) ] = $value;
			}
		}

		// Imagini: principala + galeria într-o singură listă (prima = principală), în coloanele căutării alese.
		$images = array();
		foreach ( array( 'image', 'gallery' ) as $key ) {
			if ( isset( $fields[ $key ] ) ) {
				$images = array_merge( $images, self::split( $this->value( $fields[ $key ], $cells ), $fields[ $key ]['list'] ) );
			}
		}
		$images = array_values( array_unique( $images ) );
		if ( $images ) {
			foreach ( $this->image_columns() as $col ) {
				$row[ $col ] = implode( '||', $images );
			}
		}

		foreach ( $this->mapping['attributes'] as $a ) {
			$this->add_attribute( $row, $a, $cells );
		}
		foreach ( $this->mapping['meta'] as $meta ) {
			$value = $this->value( $meta['value'], $cells );
			if ( '' !== $value ) {
				$row[ self::META_PREFIX . strtolower( $meta['key'] ) ] = $value;
			}
		}

		$mode = $this->mapping['variations']['mode'];
		if ( 'none' === $mode ) {
			// Modul C: toate rândurile devin produse simple. Un rând fără tip rămâne fără tip: produsele noi se creează
			// tot simple, iar cele existente își păstrează tipul de pe site (Grouper::type_unknown).
			if ( isset( $row['product type'] ) && 'external' !== $row['product type'] ) {
				$row['product type'] = 'simple';
			}
			unset( $row['parent'] );
		}
		if ( 'column' === $mode ) {
			$row['__values'] = $this->variation_values( $this->value( $this->mapping['variations']['source'], $cells ) );
		}
		return $row;
	}

	/**
	 * Rândul unui produs → rândurile motorului: produsul și, în modul B, variațiile lui.
	 *
	 * @param array $row Rândul mapat.
	 * @param int   $n   Numărul rândului din fișier.
	 * @return array[]
	 */
	private function expand( array $row, $n ) {
		if ( ! isset( $row['__values'] ) ) {
			return array( $row );
		}
		$values = $row['__values'];
		unset( $row['__values'] );
		$v = $this->mapping['variations'];

		$single = 1 === count( $values ) && ! $v['single_value_variable'];
		if ( ! $values || $single ) {
			if ( ! isset( $row['product type'] ) || in_array( $row['product type'], array( 'variable', 'variation' ), true ) ) {
				$row['product type'] = 'simple';
			}
			if ( $single ) {
				// O singură valoare, fără variație: rămâne atribut vizibil pe produsul simplu.
				$this->set_attribute( $row, $this->variation_label(), $v['attribute'], $values, false, $v['visible'], $v['global'] ? 'yes' : 'no', '' );
			}
			return array( $row );
		}

		$label               = $this->variation_label();
		$row['product type'] = 'variable';
		unset( $row['parent'] );
		$this->set_attribute( $row, $label, $v['attribute'], $values, true, $v['visible'], $v['global'] ? 'yes' : 'no', '' );

		// Variațiile se leagă de părinte prin SKU; fără SKU, printr-un ID intern (doar pentru gruparea din fișier).
		$parent = isset( $row['sku'] ) ? $row['sku'] : '';
		if ( '' === $parent ) {
			$parent    = 'smie-row-' . $n;
			$row['id'] = $parent;
		}

		$out = array( $row );
		foreach ( array_values( $values ) as $i => $value ) {
			$var = array(
				'title'        => '',
				'product type' => 'variation',
				'parent'       => $parent,
				'order'        => (string) ( $i + 1 ),
				'tax class'    => 'parent',
			);
			foreach ( Fields::VARIATION_FIELDS as $key ) {
				$col = Fields::column( $key );
				if ( isset( $row[ $col ] ) ) {
					$var[ $col ] = $row[ $col ];
				}
			}
			$sku = isset( $row['sku'] ) ? $this->variation_sku( $row['sku'], $value, $i + 1 ) : '';
			if ( '' !== $sku ) {
				$var['sku'] = $sku;
			}
			$this->set_attribute( $var, $label, $v['attribute'], array( $value ), true, $v['visible'], $v['global'] ? 'yes' : 'no', '' );
			$out[] = $var;
		}
		return $out;
	}

	/**
	 * Eticheta atributului din modul B (numele afișat).
	 *
	 * @return string
	 */
	private function variation_label() {
		$v = $this->mapping['variations'];
		return '' !== $v['label'] ? $v['label'] : $v['attribute'];
	}

	/**
	 * SKU-ul unei variații generate: tiparul cu {SKU}, {value}, {slug} (valoarea ca slug: 56.5 → 56-5) și {n}.
	 *
	 * @param string $sku   SKU-ul produsului.
	 * @param string $value Valoarea.
	 * @param int    $i     Poziția (de la 1).
	 * @return string
	 */
	private function variation_sku( $sku, $value, $i ) {
		if ( '' === $sku ) {
			return '';
		}
		return strtr(
			$this->mapping['variations']['sku_pattern'],
			array(
				'{SKU}'   => $sku,
				'{sku}'   => $sku,
				'{value}' => $value,
				'{slug}'  => sanitize_title( $value ),
				'{n}'     => (string) $i,
			)
		);
	}

	/**
	 * Valorile pentru variații dintr-o celulă (modul B): separate după separatorii aleși, fără duplicate.
	 * „56,5” (virgulă fără spațiu, între cifre) e număr zecimal → „56.5”.
	 *
	 * @param string $text Textul.
	 * @return string[]
	 */
	public function variation_values( $text ) {
		$v = $this->mapping['variations'];
		return self::parse_values( $text, $v['separators'], $v['extract_number'] );
	}

	/**
	 * Separă o listă de valori de atribut.
	 *
	 * @param string   $text           Textul.
	 * @param string[] $separators     Separatorii (comparați fără a ține cont de majuscule).
	 * @param bool     $extract_number Păstrează doar numărul din fiecare valoare.
	 * @param bool     $decimal_dot    Virgula zecimală devine punct („56,5” → „56.5”, modul B); false = rămâne ca în fișier.
	 * @return string[]
	 */
	public static function parse_values( $text, array $separators, $extract_number = false, $decimal_dot = true ) {
		$text = trim( (string) $text );
		if ( '' === $text ) {
			return array();
		}
		// Virgula zecimală (cifră,cifră) este protejată înainte de separare.
		$text  = (string) preg_replace( '/(\d),(\d)/', "$1\x01$2", $text );
		$parts = array( $text );
		if ( $separators ) {
			$quoted = array_map(
				static function ( $s ) {
					return preg_quote( $s, '/' );
				},
				$separators
			);
			usort(
				$quoted,
				static function ( $a, $b ) {
					return strlen( $b ) - strlen( $a );
				}
			);
			$parts = preg_split( '/' . implode( '|', $quoted ) . '/iu', $text );
		}
		$out  = array();
		$seen = array();
		foreach ( $parts as $p ) {
			$p = trim( str_replace( "\x01", $decimal_dot ? '.' : ',', $p ) );
			if ( $extract_number ) {
				$p = Transforms::extract_number( $p );
			}
			$p = trim( $p, " \t,;" );
			if ( '' === $p ) {
				continue;
			}
			$k = Row::norm( $p ); // „2,5 ml” și „25 ml” sunt valori diferite.
			if ( ! isset( $seen[ $k ] ) ) {
				$seen[ $k ] = true;
				$out[]      = $p;
			}
		}
		return $out;
	}

	/**
	 * Adaugă un atribut mapat (A / B / C) pe rând.
	 *
	 * @param array    $row   Rândul (modificat).
	 * @param array    $a     Atributul din mapare.
	 * @param string[] $cells Celulele.
	 */
	private function add_attribute( array &$row, array $a, array $cells ) {
		$name = $this->value( $a['name'], $cells );
		$name = '' !== $name ? $name : $a['label'];
		if ( '' === $name ) {
			return;
		}
		$text = $this->value( $a['values'], $cells );
		if ( 'auto' === $a['separator'] ) {
			// Formatul WP Imp Exp folosește „~|~” sau „|”; CSV-ul WooCommerce folosește virgula.
			$seps = preg_match( '/~\|~|\|/', $text ) ? array( '~|~', '|' ) : array( ',' );
		} else {
			$seps = array( $a['separator'] );
		}
		// Valorile rămân exact ca în fișier („2/2,5 ml”), la produs și la variații.
		$values = self::parse_values( $text, $seps, false, false );
		if ( ! $values ) {
			return;
		}
		$label = '' !== $a['label'] ? $a['label'] : $name;
		$this->set_attribute(
			$row,
			$label,
			$name,
			$values,
			self::yes_no( $this->value( $a['variation'], $cells ) ),
			'' === $this->value( $a['visible'], $cells ) ? true : self::yes_no( $this->value( $a['visible'], $cells ) ),
			self::global_cell( $this->value( $a['global'], $cells ) ),
			$this->value( $a['position'], $cells )
		);
	}

	/**
	 * Scrie coloanele unui atribut în formatul motorului: „attribute name (Etichetă)” etc.
	 *
	 * @param array    $row       Rândul (modificat).
	 * @param string   $label     Eticheta (numele grupului de coloane).
	 * @param string   $name      Numele atributului (din care rezultă slug-ul).
	 * @param string[] $values    Valorile.
	 * @param bool     $variation Folosit în variații.
	 * @param bool     $visible   Vizibil pe pagina produsului.
	 * @param string   $is_global yes | no | '' (automat: global dacă există atributul).
	 * @param string   $position  Poziția.
	 */
	private function set_attribute( array &$row, $label, $name, array $values, $variation, $visible, $is_global, $position ) {
		// Antetele păstrează eticheta cu majuscule: Dataset o citește din „Attribute Name (Etichetă)”.
		$row[ 'Attribute Name (' . $label . ')' ]          = $name;
		$row[ 'Attribute Value (' . $label . ')' ]         = implode( '~|~', $values );
		$row[ 'Attribute In Variations (' . $label . ')' ] = $variation ? 'yes' : 'no';
		$row[ 'Attribute Is Visible (' . $label . ')' ]    = $visible ? 'yes' : 'no';
		if ( '' !== $is_global ) {
			$row[ 'Attribute Is Taxonomy (' . $label . ')' ] = $is_global;
		}
		if ( '' !== $position && is_numeric( $position ) ) {
			$row[ 'Attribute Position (' . $label . ')' ] = $position;
		}
	}

	/**
	 * Valoarea „global” a unui atribut: yes | no | '' (automat).
	 *
	 * @param string $v Valoarea.
	 * @return string
	 */
	private static function global_cell( $v ) {
		$v = strtolower( trim( $v ) );
		if ( '' === $v || 'auto' === $v ) {
			return '';
		}
		return self::yes_no( $v ) ? 'yes' : 'no';
	}

	/**
	 * Da / nu.
	 *
	 * @param string $v Valoarea.
	 * @return bool
	 */
	private static function yes_no( $v ) {
		return in_array( strtolower( trim( (string) $v ) ), array( 'yes', 'y', '1', 'true', 'da', 'on' ), true );
	}

	/**
	 * Coloanele motorului în care se scriu imaginile, după căutarea aleasă la pasul 3.
	 *
	 * @return string[]
	 */
	private function image_columns() {
		$map  = array(
			'title'    => array( 'images title' ),
			'filename' => array( 'images filename' ),
			'url'      => array( 'image url' ),
			'id'       => array( 'images id' ),
			'auto'     => array( 'images title', 'images filename', 'image url' ),
		);
		$cols = isset( $map[ $this->options['images'] ] ) ? $map[ $this->options['images'] ] : $map['auto'];
		if ( ! empty( $this->options['download'] ) && ! in_array( 'image url', $cols, true ) ) {
			$cols[] = 'image url';
		}
		return $cols;
	}

	/**
	 * Previzualizarea unui singur câmp (PRD §5: „preview live al rezultatului pe primele 3 rânduri”):
	 * valoarea din fișier (fără transformări) și valoarea finală, pe primele rânduri care au o valoare.
	 *
	 * @param Table  $table Fișierul.
	 * @param string $key   Câmpul (cheie din Fields) sau '' pentru atribute / meta / sursa variațiilor.
	 * @param mixed  $spec  Spec-ul.
	 * @param int    $limit Numărul de rânduri.
	 * @return array[] [row, raw, value]
	 */
	public function preview_field( Table $table, $key, $spec, $limit = 3 ) {
		$this->index = $table->column_index();
		$spec        = self::spec( $spec, Fields::exists( $key ) ? Fields::default_separator( $key ) : ' ' );
		$raw_spec    = $spec;

		$raw_spec['transforms'] = array();

		$out = array();
		foreach ( $table->rows() as $n => $cells ) {
			$raw = $this->value( $raw_spec, $cells );
			if ( '' === $raw ) {
				continue;
			}
			$value = $this->value( $spec, $cells );
			if ( Fields::exists( $key ) ) {
				$value = self::normalize_value( $key, $value, $spec );
			}
			$out[] = array(
				'row'   => $n,
				'raw'   => $raw,
				'value' => $value,
			);
			if ( count( $out ) >= $limit ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Valoarea unui Spec pentru un rând: coloanele (sau textul fix), apoi transformările.
	 *
	 * @param array    $spec  Spec-ul.
	 * @param string[] $cells Celulele.
	 * @return string
	 */
	public function value( array $spec, array $cells ) {
		if ( '' !== $spec['template'] ) {
			$value = $this->template( $spec['template'], $cells );
		} else {
			$parts = array();
			foreach ( $spec['sources'] as $src ) {
				$v = $this->cell( $src, $cells );
				if ( '' !== trim( $v ) ) {
					$parts[] = $v;
				}
			}
			$value = implode( $spec['separator'], $parts );
		}
		if ( $spec['transforms'] ) {
			$value = Transforms::apply(
				$value,
				$spec['transforms'],
				array(
					'hier' => $spec['hier'],
					'list' => $spec['list'],
				)
			);
		}
		return trim( $value );
	}

	/**
	 * Câmpul are date în celulele rândului (nu doar textul fix al unui șablon, ex. „{COD}-RED” cu COD gol), ca rândurile
	 * „gunoi” să nu devină produse.
	 *
	 * @param string   $key   Câmpul.
	 * @param string[] $cells Celulele.
	 * @return bool
	 */
	private function from_file( $key, array $cells ) {
		if ( empty( $this->mapping['fields'][ $key ] ) ) {
			return false;
		}
		$spec = $this->mapping['fields'][ $key ];
		$cols = $spec['sources'];
		if ( '' !== $spec['template'] ) {
			$cols = array();
			foreach ( array_keys( $this->index ) as $col ) {
				if ( false !== strpos( $spec['template'], '{' . $col . '}' ) ) {
					$cols[] = $col;
				}
			}
		}
		foreach ( $cols as $col ) {
			if ( '' !== trim( $this->cell( $col, $cells ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Valoarea unei celule după cheia coloanei.
	 *
	 * @param string   $key   Cheia.
	 * @param string[] $cells Celulele.
	 * @return string
	 */
	private function cell( $key, array $cells ) {
		if ( ! isset( $this->index[ $key ] ) ) {
			return '';
		}
		$i = $this->index[ $key ];
		return isset( $cells[ $i ] ) ? (string) $cells[ $i ] : '';
	}

	/**
	 * Textul fix cu {cheie coloană} înlocuite.
	 *
	 * @param string   $template Textul.
	 * @param string[] $cells    Celulele.
	 * @return string
	 */
	private function template( $template, array $cells ) {
		if ( false === strpos( $template, '{' ) ) {
			return $template;
		}
		$repl = array();
		foreach ( $this->index as $key => $i ) {
			$repl[ '{' . $key . '}' ] = isset( $cells[ $i ] ) ? trim( (string) $cells[ $i ] ) : '';
		}
		return strtr( $template, $repl );
	}

	/**
	 * Separă o listă (imagini, etichete) după separatorul ales și după „|”, „||”, „~|~”.
	 *
	 * @param string $value Valoarea.
	 * @param string $sep   Separatorul ales.
	 * @return string[]
	 */
	public static function split( $value, $sep = '|' ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return array();
		}
		$pattern = '/~\|~|\|' . ( '|' !== $sep && '' !== $sep ? '|' . preg_quote( $sep, '/' ) : '' ) . '/u';
		return array_values( array_filter( array_map( 'trim', preg_split( $pattern, $value ) ), 'strlen' ) );
	}

	// Normalizarea valorilor după tipul câmpului.

	/**
	 * Valoarea în forma așteptată de motor.
	 *
	 * @param string $key   Câmpul.
	 * @param string $value Valoarea.
	 * @param array  $spec  Spec-ul (separatorii listelor).
	 * @return string
	 */
	public static function normalize_value( $key, $value, array $spec ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		if ( 'parent' === $key && preg_match( '/^id:\s*(\d+)$/i', $value, $m ) ) {
			return $m[1]; // CSV-ul WooCommerce: „id:123”.
		}
		switch ( Fields::kind( $key ) ) {
			case 'number':
				return Transforms::number( $value );
			case 'category':
				return Transforms::join_categories( Transforms::parse_categories( $value, $spec['hier'], $spec['list'] ), '>', '|' );
			case 'list':
				return implode( '|', self::split( $value, $spec['list'] ) );
			case 'bool':
				return self::normalize_bool( $key, $value );
			case 'enum':
				return self::normalize_enum( $key, $value );
		}
		return $value;
	}

	/**
	 * Da / nu în forma motorului (comentariile: open / closed).
	 *
	 * @param string $key   Câmpul.
	 * @param string $value Valoarea.
	 * @return string
	 */
	private static function normalize_bool( $key, $value ) {
		$v   = self::plain( $value );
		$yes = in_array( $v, array( 'yes', 'y', '1', 'true', 'da', 'on', 'open' ), true );
		$no  = in_array( $v, array( 'no', 'n', '0', 'false', 'nu', 'off', 'closed' ), true );
		if ( ! $yes && ! $no ) {
			return $value;
		}
		if ( 'reviews' === $key ) {
			return $yes ? 'open' : 'closed';
		}
		return $yes ? 'yes' : 'no';
	}

	/**
	 * Valorile cu listă fixă: sinonime uzuale (engleză, română, CSV-ul WooCommerce) → valoarea WooCommerce.
	 *
	 * @param string $key   Câmpul.
	 * @param string $value Valoarea.
	 * @return string
	 */
	private static function normalize_enum( $key, $value ) {
		$v   = self::plain( $value );
		$map = array();
		switch ( $key ) {
			case 'type':
				// CSV-ul WooCommerce: „variable, downloadable” → primul tip cunoscut.
				foreach ( array_map( 'trim', explode( ',', $v ) ) as $token ) {
					$types = array(
						'simple'          => 'simple',
						'simplu'          => 'simple',
						'produs simplu'   => 'simple',
						'variable'        => 'variable',
						'variabil'        => 'variable',
						'produs variabil' => 'variable',
						'variation'       => 'variation',
						'variatie'        => 'variation',
						'external'        => 'external',
						'extern'          => 'external',
						'affiliate'       => 'external',
					);
					if ( isset( $types[ $token ] ) ) {
						return $types[ $token ];
					}
				}
				return strtolower( $value );
			case 'stock_status':
				$map = array(
					'instock'      => 'instock',
					'in stock'     => 'instock',
					'in stoc'      => 'instock',
					'stoc'         => 'instock',
					'disponibil'   => 'instock',
					'1'            => 'instock',
					'yes'          => 'instock',
					'da'           => 'instock',
					'outofstock'   => 'outofstock',
					'out of stock' => 'outofstock',
					'stoc epuizat' => 'outofstock',
					'epuizat'      => 'outofstock',
					'indisponibil' => 'outofstock',
					'0'            => 'outofstock',
					'no'           => 'outofstock',
					'nu'           => 'outofstock',
					'onbackorder'  => 'onbackorder',
					'on backorder' => 'onbackorder',
					'backorder'    => 'onbackorder',
					'precomanda'   => 'onbackorder',
					'la comanda'   => 'onbackorder',
				);
				break;
			case 'status':
				// CSV-ul WooCommerce: Published = 1 / 0 / -1.
				$map = array(
					'publish'   => 'publish',
					'published' => 'publish',
					'publicat'  => 'publish',
					'1'         => 'publish',
					'draft'     => 'draft',
					'ciorna'    => 'draft',
					'-1'        => 'draft',
					'pending'   => 'pending',
					'private'   => 'private',
					'privat'    => 'private',
					'0'         => 'private',
				);
				break;
			case 'backorders':
				$map = array(
					'no'     => 'no',
					'0'      => 'no',
					'nu'     => 'no',
					'yes'    => 'yes',
					'1'      => 'yes',
					'da'     => 'yes',
					'notify' => 'notify',
				);
				break;
			case 'tax_status':
				$map = array(
					'taxable'  => 'taxable',
					'shipping' => 'shipping',
					'none'     => 'none',
				);
				break;
		}
		return isset( $map[ $v ] ) ? $map[ $v ] : $value;
	}

	/**
	 * Text pentru comparații: minuscule, fără diacritice, cu spațiile comprimate.
	 *
	 * @param string $s Textul.
	 * @return string
	 */
	public static function plain( $s ) {
		$s = remove_accents( (string) $s );
		$s = function_exists( 'mb_strtolower' ) ? mb_strtolower( $s, 'UTF-8' ) : strtolower( $s );
		return trim( (string) preg_replace( '/[\s_]+/u', ' ', $s ) );
	}
}
