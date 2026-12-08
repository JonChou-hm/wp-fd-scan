<?php
/**
 * Grupează rândurile: un produs (simplu / variabil / extern) + variațiile lui (port din v1.1: SMIE_Parser::build_groups).
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport\Engine;

defined( 'ABSPATH' ) || exit;

/**
 * Fiecare grup e o unitate de import: ['type', 'row', 'variations'].
 */
class Grouper {

	/**
	 * Tipul normalizat al unui rând.
	 *
	 * @param array $row Rândul.
	 * @return string simple | variable | variation | external | unsupported:{tip}
	 */
	public static function row_type( array $row ) {
		$t = strtolower( Row::get( $row, 'product type' ) );
		if ( '' === $t ) {
			$t = 'product_variation' === strtolower( Row::get( $row, 'post type' ) ) ? 'variation' : 'simple';
		}
		$map = array(
			'simple'    => 'simple',
			'variable'  => 'variable',
			'variation' => 'variation',
			'external'  => 'external',
		);
		return isset( $map[ $t ] ) ? $map[ $t ] : 'unsupported:' . $t;
	}

	/**
	 * Tipul nu vine din fișier (coloana „Product Type” nemapată sau goală și nici „Post Type”): row_type() dă „simple”,
	 * dar la un produs existent motorul folosește tipul de pe site (simplu, variabil, variație etc.).
	 *
	 * @param array $row Rândul.
	 * @return bool
	 */
	public static function type_unknown( array $row ) {
		return '' === Row::get( $row, 'product type' ) && '' === Row::get( $row, 'post type' );
	}

	/**
	 * Fiecare produs non-variație = un grup; variațiile se atașează părintelui găsit în fișier după SKU, ID (din fișier)
	 * sau slug. Variațiile fără părinte devin grupuri „orphan” (raportate ca eroare).
	 *
	 * @param Dataset $dataset Datele.
	 * @return array[]
	 */
	public static function build( Dataset $dataset ) {
		$groups  = array();
		$index   = array();
		$orphans = array();

		foreach ( $dataset->rows as $row ) {
			$type = self::row_type( $row );
			if ( 'variation' === $type ) {
				continue;
			}
			$gi            = count( $groups );
			$groups[ $gi ] = array(
				'type'       => $type,
				'row'        => $row,
				'variations' => array(),
				'auto'       => self::type_unknown( $row ),
			);
			foreach ( array( 'sku', 'id', 'slug' ) as $field ) {
				$v = Row::get( $row, $field );
				if ( '' !== $v && ! isset( $index[ $field . ':' . strtolower( $v ) ] ) ) {
					$index[ $field . ':' . strtolower( $v ) ] = $gi;
				}
			}
		}

		foreach ( $dataset->rows as $row ) {
			if ( 'variation' !== self::row_type( $row ) ) {
				continue;
			}
			$parent   = strtolower( Row::get( $row, 'parent' ) );
			$pslug    = strtolower( Row::get( $row, 'parent slug' ) );
			$found    = null;
			$keys_try = array();
			if ( '' !== $parent ) {
				$keys_try[] = 'sku:' . $parent;
				$keys_try[] = 'id:' . $parent;
			}
			if ( '' !== $pslug ) {
				$keys_try[] = 'slug:' . $pslug;
			}
			foreach ( $keys_try as $key ) {
				if ( isset( $index[ $key ] ) ) {
					$found = $index[ $key ];
					break;
				}
			}
			if ( null === $found ) {
				$orphans[] = $row;
			} else {
				$groups[ $found ]['variations'][] = $row;
			}
		}

		foreach ( $orphans as $row ) {
			$groups[] = array(
				'type'       => 'orphan',
				'row'        => $row,
				'variations' => array(),
			);
		}
		return $groups;
	}

	/**
	 * Filtrul pentru importul de test: doar anumite produse (după SKU sau după rândul din fișier) și/sau
	 * doar primele N produse. Un produs ales prin SKU sau prin rând intră, oricare dintre ele.
	 *
	 * @param array[]         $groups Grupurile.
	 * @param string|string[] $only   SKU-uri (separate prin virgulă, punct și virgulă sau spațiu).
	 * @param int             $limit  Doar primele N produse (0 = toate).
	 * @param int[]           $rows   Rândurile din fișier ale produselor alese în pasul 3 (rândul produsului părinte).
	 * @return array{groups: array[], skus: string[], missing: string[], rows: int[], missing_rows: int[], limit: int}
	 */
	public static function filter( array $groups, $only, $limit, array $rows = array() ) {
		$only       = is_array( $only ) ? implode( ',', $only ) : (string) $only;
		$skus       = array_values( array_unique( array_filter( array_map( 'strtolower', array_map( 'trim', preg_split( '/[\s,;]+/', $only ) ) ), 'strlen' ) ) );
		$rows       = array_values( array_unique( array_filter( array_map( 'intval', $rows ) ) ) );
		$found      = array();
		$found_rows = array();
		if ( $skus || $rows ) {
			$groups = array_values(
				array_filter(
					$groups,
					static function ( $g ) use ( $skus, $rows, &$found, &$found_rows ) {
						if ( 'orphan' === $g['type'] ) {
							return false;
						}
						$sku = strtolower( Row::get( $g['row'], 'sku' ) );
						$row = isset( $g['row']['__row'] ) ? (int) $g['row']['__row'] : 0;
						$hit = false;
						if ( '' !== $sku && in_array( $sku, $skus, true ) ) {
							$found[] = $sku;
							$hit     = true;
						}
						if ( $row && in_array( $row, $rows, true ) ) {
							$found_rows[] = $row;
							$hit          = true;
						}
						return $hit;
					}
				)
			);
		}
		$limit = max( 0, (int) $limit );
		if ( $limit && count( $groups ) > $limit ) {
			$groups = array_slice( $groups, 0, $limit );
		}
		return array(
			'groups'       => $groups,
			'skus'         => $skus,
			'missing'      => array_values( array_diff( $skus, $found ) ),
			'rows'         => $rows,
			'missing_rows' => array_values( array_diff( $rows, $found_rows ) ),
			'limit'        => $limit,
		);
	}
}
