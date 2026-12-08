<?php
/**
 * Coloanele exportului (PRD §13): toate câmpurile posibile, pe grupuri, cu antetele pe care importul plugin-ului le
 * recunoaște automat (stil WP Imp Exp), ca un export să se reimporte fără mapare.
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport\Export;

use SavuMarius\ImportExport\Mapping\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Catalogul coloanelor de export.
 */
class Columns {

	/**
	 * Coloanele fixe, în ordinea din fișier: cheie => [grup, antetul plugin-ului, bifată implicit].
	 * Atributele și meta-urile sunt coloane dinamice (depind de produse), vezi RowBuilder.
	 */
	const FIXED = array(
		'id'                    => array( 'identification', 'ID', true ),
		'type'                  => array( 'identification', 'Product Type', true ),
		'sku'                   => array( 'identification', 'SKU', true ),
		'parent'                => array( 'identification', 'Parent', true ),
		'title'                 => array( 'content', 'Title', true ),
		'content'               => array( 'content', 'Content', true ),
		'excerpt'               => array( 'content', 'Excerpt', true ),
		'slug'                  => array( 'content', 'Slug', true ),
		'status'                => array( 'content', 'Status', true ),
		'date'                  => array( 'content', 'Date', false ),
		'permalink'             => array( 'content', 'Permalink', false ),
		'regular_price'         => array( 'price_stock', 'Regular Price', true ),
		'sale_price'            => array( 'price_stock', 'Sale Price', true ),
		'sale_from'             => array( 'price_stock', 'Sale Price Dates From', true ),
		'sale_to'               => array( 'price_stock', 'Sale Price Dates To', true ),
		'manage_stock'          => array( 'price_stock', 'Manage Stock', true ),
		'stock'                 => array( 'price_stock', 'Stock', true ),
		'stock_status'          => array( 'price_stock', 'Stock Status', true ),
		'backorders'            => array( 'price_stock', 'Backorders', true ),
		'categories'            => array( 'taxonomies', 'Product categories', true ),
		'tags'                  => array( 'taxonomies', 'Product tags', true ),
		'image_url'             => array( 'images', 'Image URL', true ),
		'images_filename'       => array( 'images', 'Images Filename', true ),
		'images_title'          => array( 'images', 'Images Title', false ),
		'images_id'             => array( 'images', 'Images ID', false ),
		'attributes'            => array( 'attributes', '', true ),
		'weight'                => array( 'shipping', 'Weight', true ),
		'length'                => array( 'shipping', 'Length', true ),
		'width'                 => array( 'shipping', 'Width', true ),
		'height'                => array( 'shipping', 'Height', true ),
		'shipping_class'        => array( 'shipping', 'Product shipping classes', true ),
		'tax_status'            => array( 'shipping', 'Tax Status', true ),
		'tax_class'             => array( 'shipping', 'Tax Class', true ),
		'visibility'            => array( 'advanced', 'Product Visibility', true ),
		'featured'              => array( 'advanced', 'Featured', true ),
		'purchase_note'         => array( 'advanced', 'Purchase Note', true ),
		'product_url'           => array( 'advanced', 'Product URL', true ),
		'button_text'           => array( 'advanced', 'Button Text', true ),
		'menu_order'            => array( 'advanced', 'Order', true ),
		'reviews'               => array( 'advanced', 'Comment Status', true ),
		'sold_individually'     => array( 'advanced', 'Sold Individually', true ),
		'virtual'               => array( 'advanced', 'Virtual', true ),
		'downloadable'          => array( 'advanced', 'Downloadable', true ),
		'variation_description' => array( 'advanced', 'Variation Description', true ),
		'upsells'               => array( 'advanced', 'Up-Sells', false ),
		'cross_sells'           => array( 'advanced', 'Cross-Sells', false ),
		'author'                => array( 'personal', 'Author Username', false ),
		'author_email'          => array( 'personal', 'Author Email', false ),
		'images_path'           => array( 'personal', 'Images Path', false ),
		'password'              => array( 'personal', 'Post Password', false ),
	);

	/**
	 * Coloanele exportate mereu: fără ele, fișierul nu se poate reimporta (titlul e obligatoriu, iar variațiile se
	 * leagă de părinte prin tip + SKU / ID).
	 */
	const REQUIRED = array( 'id', 'type', 'sku', 'parent', 'title' );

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
			'meta'           => __( 'Custom fields (meta)', 'savu-marius-import-export' ),
			'personal'       => __( 'Personal and server data', 'savu-marius-import-export' ),
		);
	}

	/**
	 * Etichetele coloanelor pentru interfață (aceleași ca la import, unde câmpul e același).
	 *
	 * @return array cheie => etichetă.
	 */
	public static function labels() {
		$import = Fields::labels();
		$own    = array(
			'id'              => __( 'ID', 'savu-marius-import-export' ),
			'sku'             => __( 'SKU', 'savu-marius-import-export' ),
			'parent'          => __( 'Parent (SKU or ID)', 'savu-marius-import-export' ),
			'date'            => __( 'Date created', 'savu-marius-import-export' ),
			'permalink'       => __( 'Product link', 'savu-marius-import-export' ),
			'image_url'       => __( 'Image URLs', 'savu-marius-import-export' ),
			'images_filename' => __( 'Image file names', 'savu-marius-import-export' ),
			'images_title'    => __( 'Image titles', 'savu-marius-import-export' ),
			'images_id'       => __( 'Image IDs', 'savu-marius-import-export' ),
			'attributes'      => __( 'Attributes and variation values', 'savu-marius-import-export' ),
			'upsells'         => __( 'Upsells (SKUs)', 'savu-marius-import-export' ),
			'cross_sells'     => __( 'Cross-sells (SKUs)', 'savu-marius-import-export' ),
			'author'          => __( 'Author username', 'savu-marius-import-export' ),
			'author_email'    => __( 'Author email', 'savu-marius-import-export' ),
			'images_path'     => __( 'Image paths on the server', 'savu-marius-import-export' ),
			'password'        => __( 'Password (protected products)', 'savu-marius-import-export' ),
		);
		$out    = array();
		foreach ( self::keys() as $key ) {
			if ( isset( $own[ $key ] ) ) {
				$out[ $key ] = $own[ $key ];
			} elseif ( isset( $import[ $key ] ) ) {
				$out[ $key ] = $import[ $key ];
			} else {
				$out[ $key ] = self::FIXED[ $key ][1];
			}
		}
		return $out;
	}

	/**
	 * Toate cheile fixe.
	 *
	 * @return string[]
	 */
	public static function keys() {
		return array_keys( self::FIXED );
	}

	/**
	 * Selecția validă: doar chei cunoscute, în ordinea catalogului, plus cele obligatorii.
	 *
	 * @param mixed $selected Cheile alese.
	 * @return string[]
	 */
	public static function normalize( $selected ) {
		$selected = is_array( $selected ) ? array_map( 'strval', $selected ) : array();
		$out      = array();
		foreach ( self::keys() as $key ) {
			if ( in_array( $key, self::REQUIRED, true ) || in_array( $key, $selected, true ) ) {
				$out[] = $key;
			}
		}
		return $out;
	}

	/**
	 * Selecția implicită.
	 *
	 * @return string[]
	 */
	public static function defaults() {
		$out = array();
		foreach ( self::FIXED as $key => $def ) {
			if ( $def[2] ) {
				$out[] = $key;
			}
		}
		return $out;
	}
}
