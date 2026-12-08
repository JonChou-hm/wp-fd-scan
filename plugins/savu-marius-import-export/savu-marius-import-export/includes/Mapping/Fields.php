<?php
/**
 * Câmpurile WooCommerce pe care se poate mapa (PRD §5, pasul 2 — coloana centrală).
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport\Mapping;

defined( 'ABSPATH' ) || exit;

/**
 * Fiecare câmp are: grupul, coloana motorului (numele din Engine\Row::ALIASES), tipul valorii și separatorul implicit
 * când i se atribuie mai multe coloane.
 */
class Fields {

	/**
	 * Definițiile, fără etichete (etichetele sunt traductibile, în labels()).
	 * kind: text | html | number | list | category | bool | enum | date.
	 */
	const DEFS = array(
		'sku'                   => array( 'identification', 'sku', 'text' ),
		'type'                  => array( 'identification', 'product type', 'enum' ),
		'parent'                => array( 'identification', 'parent', 'text' ),
		'id'                    => array( 'identification', 'id', 'text' ),
		'title'                 => array( 'content', 'title', 'text' ),
		'content'               => array( 'content', 'content', 'html' ),
		'excerpt'               => array( 'content', 'excerpt', 'html' ),
		'slug'                  => array( 'content', 'slug', 'text' ),
		'status'                => array( 'content', 'status', 'enum' ),
		'regular_price'         => array( 'price_stock', 'regular price', 'number' ),
		'sale_price'            => array( 'price_stock', 'sale price', 'number' ),
		'sale_from'             => array( 'price_stock', 'sale price dates from', 'date' ),
		'sale_to'               => array( 'price_stock', 'sale price dates to', 'date' ),
		'manage_stock'          => array( 'price_stock', 'manage stock', 'bool' ),
		'stock'                 => array( 'price_stock', 'stock', 'number' ),
		'stock_status'          => array( 'price_stock', 'stock status', 'enum' ),
		'backorders'            => array( 'price_stock', 'backorders', 'enum' ),
		'categories'            => array( 'taxonomies', 'product categories', 'category' ),
		'tags'                  => array( 'taxonomies', 'product tags', 'list' ),
		'image'                 => array( 'images', '', 'list' ),
		'gallery'               => array( 'images', '', 'list' ),
		'weight'                => array( 'shipping', 'weight', 'number' ),
		'length'                => array( 'shipping', 'length', 'number' ),
		'width'                 => array( 'shipping', 'width', 'number' ),
		'height'                => array( 'shipping', 'height', 'number' ),
		'shipping_class'        => array( 'shipping', 'product shipping classes', 'text' ),
		'tax_status'            => array( 'shipping', 'tax status', 'enum' ),
		'tax_class'             => array( 'shipping', 'tax class', 'text' ),
		'visibility'            => array( 'advanced', 'product visibility', 'enum' ),
		'featured'              => array( 'advanced', 'featured', 'bool' ),
		'purchase_note'         => array( 'advanced', 'purchase note', 'html' ),
		'product_url'           => array( 'advanced', 'product url', 'text' ),
		'button_text'           => array( 'advanced', 'button text', 'text' ),
		'menu_order'            => array( 'advanced', 'order', 'number' ),
		'reviews'               => array( 'advanced', 'comment status', 'bool' ),
		'sold_individually'     => array( 'advanced', 'sold individually', 'bool' ),
		'virtual'               => array( 'advanced', 'virtual', 'bool' ),
		'downloadable'          => array( 'advanced', 'downloadable', 'bool' ),
		'variation_description' => array( 'advanced', 'variation description', 'html' ),
	);

	/**
	 * Câmpurile care se copiază de la produs la variațiile generate dintr-o coloană (modul B).
	 */
	const VARIATION_FIELDS = array( 'regular_price', 'sale_price', 'sale_from', 'sale_to', 'manage_stock', 'stock', 'stock_status', 'backorders' );

	/**
	 * Cheile câmpurilor.
	 *
	 * @return string[]
	 */
	public static function keys() {
		return array_keys( self::DEFS );
	}

	/**
	 * Un câmp există.
	 *
	 * @param string $key Cheia.
	 * @return bool
	 */
	public static function exists( $key ) {
		return isset( self::DEFS[ $key ] );
	}

	/**
	 * Coloana motorului pentru un câmp ('' pentru imagini, tratate separat).
	 *
	 * @param string $key Cheia.
	 * @return string
	 */
	public static function column( $key ) {
		return isset( self::DEFS[ $key ] ) ? self::DEFS[ $key ][1] : '';
	}

	/**
	 * Tipul valorii unui câmp.
	 *
	 * @param string $key Cheia.
	 * @return string
	 */
	public static function kind( $key ) {
		return isset( self::DEFS[ $key ] ) ? self::DEFS[ $key ][2] : 'text';
	}

	/**
	 * Separatorul implicit când un câmp primește mai multe coloane.
	 *
	 * @param string $key Cheia.
	 * @return string
	 */
	public static function default_separator( $key ) {
		return in_array( self::kind( $key ), array( 'list', 'category' ), true ) ? '|' : ' ';
	}

	/**
	 * Grupurile, în ordinea din interfață.
	 *
	 * @return array cheie => etichetă.
	 */
	public static function groups() {
		return array(
			'identification' => __( 'Identification', 'savu-marius-import-export' ),
			'content'        => __( 'Content', 'savu-marius-import-export' ),
			'price_stock'    => __( 'Price and stock', 'savu-marius-import-export' ),
			'taxonomies'     => __( 'Categories and tags', 'savu-marius-import-export' ),
			'images'         => __( 'Images', 'savu-marius-import-export' ),
			'attributes'     => __( 'Attributes and variations', 'savu-marius-import-export' ),
			'shipping'       => __( 'Shipping and tax', 'savu-marius-import-export' ),
			'advanced'       => __( 'Advanced', 'savu-marius-import-export' ),
		);
	}

	/**
	 * Etichetele câmpurilor.
	 *
	 * @return array cheie => etichetă.
	 */
	public static function labels() {
		return array(
			'sku'                   => __( 'SKU (matching key)', 'savu-marius-import-export' ),
			'type'                  => __( 'Product type', 'savu-marius-import-export' ),
			'parent'                => __( 'Parent (SKU or ID from file)', 'savu-marius-import-export' ),
			'id'                    => __( 'ID from file (links variations; matching key if chosen in step 3)', 'savu-marius-import-export' ),
			'title'                 => __( 'Title', 'savu-marius-import-export' ),
			'content'               => __( 'Description', 'savu-marius-import-export' ),
			'excerpt'               => __( 'Short description', 'savu-marius-import-export' ),
			'slug'                  => __( 'Slug', 'savu-marius-import-export' ),
			'status'                => __( 'Status', 'savu-marius-import-export' ),
			'regular_price'         => __( 'Regular price', 'savu-marius-import-export' ),
			'sale_price'            => __( 'Sale price', 'savu-marius-import-export' ),
			'sale_from'             => __( 'Sale price starts', 'savu-marius-import-export' ),
			'sale_to'               => __( 'Sale price ends', 'savu-marius-import-export' ),
			'manage_stock'          => __( 'Manage stock', 'savu-marius-import-export' ),
			'stock'                 => __( 'Stock quantity', 'savu-marius-import-export' ),
			'stock_status'          => __( 'Stock status', 'savu-marius-import-export' ),
			'backorders'            => __( 'Backorders', 'savu-marius-import-export' ),
			'categories'            => __( 'Categories', 'savu-marius-import-export' ),
			'tags'                  => __( 'Tags', 'savu-marius-import-export' ),
			'image'                 => __( 'Main image', 'savu-marius-import-export' ),
			'gallery'               => __( 'Gallery', 'savu-marius-import-export' ),
			'weight'                => __( 'Weight', 'savu-marius-import-export' ),
			'length'                => __( 'Length', 'savu-marius-import-export' ),
			'width'                 => __( 'Width', 'savu-marius-import-export' ),
			'height'                => __( 'Height', 'savu-marius-import-export' ),
			'shipping_class'        => __( 'Shipping class', 'savu-marius-import-export' ),
			'tax_status'            => __( 'Tax status', 'savu-marius-import-export' ),
			'tax_class'             => __( 'Tax class', 'savu-marius-import-export' ),
			'visibility'            => __( 'Catalog visibility', 'savu-marius-import-export' ),
			'featured'              => __( 'Featured', 'savu-marius-import-export' ),
			'purchase_note'         => __( 'Purchase note', 'savu-marius-import-export' ),
			'product_url'           => __( 'External URL', 'savu-marius-import-export' ),
			'button_text'           => __( 'Button text', 'savu-marius-import-export' ),
			'menu_order'            => __( 'Menu order', 'savu-marius-import-export' ),
			'reviews'               => __( 'Allow reviews', 'savu-marius-import-export' ),
			'sold_individually'     => __( 'Sold individually', 'savu-marius-import-export' ),
			'virtual'               => __( 'Virtual', 'savu-marius-import-export' ),
			'downloadable'          => __( 'Downloadable', 'savu-marius-import-export' ),
			'variation_description' => __( 'Variation description', 'savu-marius-import-export' ),
		);
	}

	/**
	 * Catalogul complet pentru interfață.
	 *
	 * @return array[] [key, label, group, kind, separator]
	 */
	public static function catalog() {
		$labels = self::labels();
		$out    = array();
		foreach ( self::DEFS as $key => $def ) {
			$out[] = array(
				'key'       => $key,
				'label'     => $labels[ $key ],
				'group'     => $def[0],
				'kind'      => $def[2],
				'separator' => self::default_separator( $key ),
			);
		}
		return $out;
	}
}
