<?php
/**
 * Rândurile unui fișier, normalizate pentru motor: chei lowercase, doar valorile nevide, plus coloanele de atribute
 * și meta detectate din antet (port din v1.1: SMIE_Parser).
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport\Engine;

use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * Datele de intrare ale motorului de import.
 */
class Dataset {

	/**
	 * Coloane meta care NU se importă niciodată (sunt specifice site-ului sursă sau calculate de WooCommerce).
	 */
	const META_BLACKLIST = array( '_thumbnail_id', '_wp_old_slug', '_wp_old_date', '_price', '_edit_lock', '_edit_last', '_product_attributes', '_smie_job' );

	/**
	 * Antetul original.
	 *
	 * @var string[]
	 */
	public $header = array();

	/**
	 * Atributele: cheie lowercase => [name, value, in variations, is visible, is taxonomy, position, label] (nume coloane lowercase).
	 *
	 * @var array
	 */
	public $attr_columns = array();

	/**
	 * Coloanele meta (încep cu „_”): cheie lowercase => numele original al meta-ului.
	 *
	 * @var array
	 */
	public $meta_columns = array();

	/**
	 * Rândurile (chei lowercase, doar valori nevide, + __row).
	 *
	 * @var array[]
	 */
	public $rows = array();

	/**
	 * Construiește setul de date dintr-un tabel (antet + rânduri brute numerotate).
	 *
	 * @param string[]             $header Antetul.
	 * @param array<int, string[]> $rows   Rândurile brute, cheia = numărul rândului din fișier.
	 * @param array                $meta   Coloane meta suplimentare, mapate explicit: antet (lowercase) => cheia meta.
	 * @return self
	 * @throws RuntimeException Dacă lipsește coloana de titlu sau nu există rânduri.
	 */
	public static function from_table( array $header, array $rows, array $meta = array() ) {
		$ds         = new self();
		$ds->header = array_map(
			static function ( $h ) {
				return trim( (string) $h );
			},
			$header
		);
		$keys       = array_map( 'strtolower', $ds->header );

		if ( ! in_array( 'title', $keys, true ) && ! in_array( 'name', $keys, true ) ) {
			throw new RuntimeException( esc_html__( 'The “Title” column is missing.', 'savu-marius-import-export' ) );
		}

		$attr_columns = array();
		foreach ( $keys as $ki => $k ) {
			if ( preg_match( '/^attribute (name|value|in variations|is visible|is taxonomy|position) \((.+)\)$/u', $k, $m ) ) {
				$attr_columns[ $m[2] ][ $m[1] ] = $k;
			} elseif ( '_' === substr( $k, 0, 1 ) && ! in_array( $k, self::META_BLACKLIST, true ) ) {
				$ds->meta_columns[ $k ] = $ds->header[ $ki ];
			}
		}
		foreach ( $meta as $k => $meta_key ) {
			$k = strtolower( $k );
			if ( in_array( $k, $keys, true ) && ! in_array( strtolower( $meta_key ), self::META_BLACKLIST, true ) ) {
				$ds->meta_columns[ $k ] = $meta_key;
			}
		}
		// Eticheta originală (cu majuscule) pentru fiecare atribut.
		$labels = array();
		foreach ( $ds->header as $h ) {
			if ( preg_match( '/^Attribute Name \((.+)\)$/iu', $h, $m ) ) {
				$labels[ strtolower( $m[1] ) ] = $m[1];
			}
		}
		foreach ( $attr_columns as $lk => $cols ) {
			if ( isset( $cols['value'] ) ) {
				$cols['label']           = isset( $labels[ $lk ] ) ? $labels[ $lk ] : $lk;
				$ds->attr_columns[ $lk ] = $cols;
			}
		}

		foreach ( $rows as $n => $data ) {
			$row = array();
			foreach ( $keys as $i => $k ) {
				if ( '' === $k || ! isset( $data[ $i ] ) ) {
					continue;
				}
				$v = (string) $data[ $i ];
				if ( '' !== trim( $v ) ) {
					$row[ $k ] = $v;
				}
			}
			if ( ! $row ) {
				continue;
			}
			$row['__row'] = (int) $n;
			$ds->rows[]   = $row;
		}

		if ( ! $ds->rows ) {
			throw new RuntimeException( esc_html__( 'The file contains no product rows.', 'savu-marius-import-export' ) );
		}
		return $ds;
	}

	/**
	 * Atributele unui rând.
	 *
	 * @param array $row Rândul.
	 * @return array[] Lista de ['label','name','values','variation','visible','taxonomy','position'].
	 */
	public function row_attributes( array $row ) {
		$out = array();
		foreach ( $this->attr_columns as $cols ) {
			$values = isset( $row[ $cols['value'] ] ) ? Row::split( $row[ $cols['value'] ] ) : array();
			if ( ! $values ) {
				continue;
			}
			$name     = isset( $cols['name'], $row[ $cols['name'] ] ) ? trim( $row[ $cols['name'] ] ) : '';
			$name     = '' !== $name ? $name : $cols['label'];
			$tax_cell = isset( $cols['is taxonomy'], $row[ $cols['is taxonomy'] ] ) ? $row[ $cols['is taxonomy'] ] : '';
			$is_tax   = '' === trim( $tax_cell ) ? taxonomy_exists( 'pa_' . wc_sanitize_taxonomy_name( $name ) ) : Row::yes( $tax_cell );
			$out[]    = array(
				'label'     => $cols['label'],
				'name'      => $name,
				'values'    => $values,
				'variation' => isset( $cols['in variations'], $row[ $cols['in variations'] ] ) ? Row::yes( $row[ $cols['in variations'] ] ) : false,
				'visible'   => isset( $cols['is visible'], $row[ $cols['is visible'] ] ) ? Row::yes( $row[ $cols['is visible'] ] ) : true,
				'taxonomy'  => $is_tax,
				'position'  => isset( $cols['position'], $row[ $cols['position'] ] ) ? max( 0, (int) $row[ $cols['position'] ] ) : 0,
			);
		}
		return $out;
	}

	/**
	 * SKU-urile care apar de mai multe ori în fișier.
	 *
	 * @return array SKU lowercase => true.
	 */
	public function duplicate_skus() {
		$counts = array();
		foreach ( $this->rows as $row ) {
			$s = strtolower( Row::get( $row, 'sku' ) );
			if ( '' !== $s ) {
				$counts[ $s ] = isset( $counts[ $s ] ) ? $counts[ $s ] + 1 : 1;
			}
		}
		$dups = array();
		foreach ( $counts as $s => $c ) {
			if ( $c > 1 ) {
				$dups[ $s ] = true;
			}
		}
		return $dups;
	}
}
