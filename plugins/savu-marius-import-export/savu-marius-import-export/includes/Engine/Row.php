<?php
/**
 * Accesul la valorile unui rând normalizat și utilitare de conversie (port din v1.1: SMIE_Parser / SMIE_Importer).
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport\Engine;

defined( 'ABSPATH' ) || exit;

/**
 * Un rând este un array cu chei lowercase (doar valorile nevide) + `__row` (numărul rândului din fișier).
 */
class Row {

	/**
	 * Alias-uri acceptate pentru fiecare câmp (cheile sunt în lowercase).
	 */
	const ALIASES = array(
		'id'                    => array( 'id' ),
		'title'                 => array( 'title', 'name', 'post_title' ),
		'content'               => array( 'content', 'description', 'post_content' ),
		'excerpt'               => array( 'excerpt', 'short description', 'post_excerpt' ),
		'post type'             => array( 'post type' ),
		'product type'          => array( 'product type', 'type' ),
		'product visibility'    => array( 'product visibility', 'visibility in catalog' ),
		'visibility'            => array( 'visibility' ),
		'categories'            => array( 'product categories', 'categories' ),
		'tags'                  => array( 'product tags', 'tags' ),
		'shipping class'        => array( 'product shipping classes', 'shipping class' ),
		'image url'             => array( 'image url', 'images' ),
		'images filename'       => array( 'images filename' ),
		'images id'             => array( 'images id' ),
		'images title'          => array( 'images title' ),
		'status'                => array( 'status' ),
		'slug'                  => array( 'slug' ),
		'parent'                => array( 'parent', 'parent sku' ),
		'parent slug'           => array( 'parent slug' ),
		'order'                 => array( 'order', 'position' ),
		'comment status'        => array( 'comment status' ),
		'stock status'          => array( 'stock status' ),
		'downloadable'          => array( 'downloadable' ),
		'virtual'               => array( 'virtual' ),
		'regular price'         => array( 'regular price' ),
		'sale price'            => array( 'sale price' ),
		'purchase note'         => array( 'purchase note' ),
		'featured'              => array( 'featured', 'is featured?' ),
		'weight'                => array( 'weight', 'weight (kg)' ),
		'length'                => array( 'length', 'length (cm)' ),
		'width'                 => array( 'width', 'width (cm)' ),
		'height'                => array( 'height', 'height (cm)' ),
		'sku'                   => array( 'sku' ),
		'sale from'             => array( 'sale price dates from', 'date sale price starts' ),
		'sale to'               => array( 'sale price dates to', 'date sale price ends' ),
		'sold individually'     => array( 'sold individually', 'sold individually?' ),
		'manage stock'          => array( 'manage stock' ),
		'stock'                 => array( 'stock' ),
		'product url'           => array( 'product url', 'external url' ),
		'button text'           => array( 'button text' ),
		'backorders'            => array( 'backorders', 'backorders allowed?' ),
		'tax status'            => array( 'tax status' ),
		'tax class'             => array( 'tax class' ),
		'variation description' => array( 'variation description' ),
	);

	/**
	 * Valoarea unui câmp, după alias-uri.
	 *
	 * @param array  $row   Rândul.
	 * @param string $field Numele câmpului (cheie din ALIASES sau numele coloanei, lowercase).
	 * @return string
	 */
	public static function get( array $row, $field ) {
		$keys = isset( self::ALIASES[ $field ] ) ? self::ALIASES[ $field ] : array( $field );
		foreach ( $keys as $k ) {
			if ( isset( $row[ $k ] ) && '' !== trim( (string) $row[ $k ] ) ) {
				return trim( (string) $row[ $k ] );
			}
		}
		return '';
	}

	/**
	 * Separă o listă: „~|~” (formatul WP Imp Exp), „||” sau „|”.
	 *
	 * @param string $value Valoarea.
	 * @return string[]
	 */
	public static function split( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return array();
		}
		$parts = preg_split( '/~\|~|\|/', $value );
		$parts = array_map( 'trim', $parts );
		return array_values( array_filter( $parts, 'strlen' ) );
	}

	/**
	 * Valoare de tip da/nu.
	 *
	 * @param string $value   Valoarea.
	 * @param bool   $fallback Valoarea pentru celulă goală.
	 * @return bool
	 */
	public static function yes( $value, $fallback = false ) {
		$value = strtolower( trim( (string) $value ) );
		if ( '' === $value ) {
			return $fallback;
		}
		return in_array( $value, array( 'yes', 'y', '1', 'true', 'da', 'on', 'open' ), true );
	}

	/**
	 * Număr din fișier: elimină apostroful pus de Excel ('-1), spațiile și virgula zecimală.
	 *
	 * @param string $v Valoarea.
	 * @return string Numărul sau '' dacă nu e numeric.
	 */
	public static function num( $v ) {
		$v = str_replace( array( ' ', "\xC2\xA0" ), '', ltrim( trim( (string) $v ), "'" ) );
		if ( '' === $v ) {
			return '';
		}
		if ( false !== strpos( $v, ',' ) && false === strpos( $v, '.' ) ) {
			$v = str_replace( ',', '.', $v );
		}
		return is_numeric( $v ) ? $v : '';
	}

	/**
	 * Cheie de comparare pentru valori de atribute: „56.5” == „56-5” == „56,5”.
	 *
	 * @param string $v Valoarea.
	 * @return string
	 */
	public static function norm( $v ) {
		return sanitize_title( str_replace( ',', '.', (string) $v ) );
	}
}
