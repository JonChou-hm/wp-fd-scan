<?php
/**
 * Rândurile exportului cu antetele importatorului nativ WooCommerce (PRD §13, decizia lui Marius 2026-10-07).
 * Folosește chiar exportatorul WooCommerce (WC_Product_CSV_Exporter, din WooCommerce 3.1), ca fișierul să fie
 * compatibil cu „Produse → Import” din WooCommerce și după actualizările lor. Doar CSV (importatorul nativ citește CSV).
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport\Export;

use WC_Product;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WC_Product_CSV_Exporter', false ) && defined( 'WC_ABSPATH' ) ) {
	include_once WC_ABSPATH . 'includes/export/class-wc-product-csv-exporter.php';
}

/**
 * Produs → rânduri (ID coloană WooCommerce => valoare formatată), plus antetele lor.
 */
class WooRows extends \WC_Product_CSV_Exporter {

	/**
	 * Coloanele noastre → coloanele WooCommerce corespunzătoare (cele care lipsesc într-o versiune WooCommerce
	 * mai veche sunt ignorate). Fără echivalent: data, link-ul, datele personale.
	 */
	const MAP = array(
		'id'                => array( 'id' ),
		'type'              => array( 'type', 'grouped_products' ),
		'sku'               => array( 'sku', 'global_unique_id' ),
		'parent'            => array( 'parent_id' ),
		'title'             => array( 'name' ),
		'content'           => array( 'description' ),
		'excerpt'           => array( 'short_description' ),
		'status'            => array( 'published' ),
		'regular_price'     => array( 'regular_price' ),
		'sale_price'        => array( 'sale_price' ),
		'sale_from'         => array( 'date_on_sale_from' ),
		'sale_to'           => array( 'date_on_sale_to' ),
		'stock'             => array( 'stock', 'low_stock_amount' ),
		'stock_status'      => array( 'stock_status' ),
		'backorders'        => array( 'backorders' ),
		'categories'        => array( 'category_ids' ),
		'tags'              => array( 'tag_ids' ),
		'image_url'         => array( 'images' ),
		'images_filename'   => array( 'images' ),
		'images_title'      => array( 'images' ),
		'images_id'         => array( 'images' ),
		'attributes'        => array( 'attributes' ),
		'weight'            => array( 'weight' ),
		'length'            => array( 'length' ),
		'width'             => array( 'width' ),
		'height'            => array( 'height' ),
		'shipping_class'    => array( 'shipping_class_id' ),
		'tax_status'        => array( 'tax_status' ),
		'tax_class'         => array( 'tax_class' ),
		'visibility'        => array( 'catalog_visibility' ),
		'featured'          => array( 'featured' ),
		'purchase_note'     => array( 'purchase_note' ),
		'product_url'       => array( 'product_url' ),
		'button_text'       => array( 'button_text' ),
		'menu_order'        => array( 'menu_order' ),
		'reviews'           => array( 'reviews_allowed' ),
		'sold_individually' => array( 'sold_individually' ),
		'downloadable'      => array( 'downloads', 'download_limit', 'download_expiry' ),
		'upsells'           => array( 'upsell_ids' ),
		'cross_sells'       => array( 'cross_sell_ids' ),
	);

	/**
	 * Meta-urile alese.
	 *
	 * @var string[]
	 */
	private $meta_keys;

	/**
	 * Constructor.
	 *
	 * @param string[] $columns Coloanele alese (cheile noastre).
	 * @param string[] $meta    Meta-urile alese.
	 */
	public function __construct( array $columns, array $meta = array() ) {
		parent::__construct();
		$this->meta_keys = array_values( array_diff( array_map( 'strval', $meta ), RowBuilder::META_SKIP ) );
		$default         = $this->get_default_column_names();
		$export          = array();
		foreach ( Columns::normalize( $columns ) as $key ) {
			foreach ( isset( self::MAP[ $key ] ) ? self::MAP[ $key ] : array() as $wc ) {
				if ( isset( $default[ $wc ] ) || in_array( $wc, array( 'attributes', 'downloads' ), true ) ) {
					$export[ $wc ] = true;
				}
			}
		}
		$this->set_column_names( $default );
		$this->set_columns_to_export( array_keys( $export ) );
		$this->enable_meta_export( (bool) $this->meta_keys );
	}

	/**
	 * Rândurile unui produs: produsul, apoi variațiile lui, cu valorile formatate ca în exportul WooCommerce.
	 *
	 * @param WC_Product $product Produsul (nu o variație).
	 * @return array[] ID coloană => valoare.
	 */
	public function rows( WC_Product $product ) {
		$products = array( $product );
		foreach ( RowBuilder::variation_ids( $product ) as $vid ) {
			$variation = wc_get_product( $vid );
			if ( $variation ) {
				$products[] = $variation;
			}
		}
		$rows = array();
		foreach ( $products as $p ) {
			$rows[] = array_map( array( $this, 'format_data' ), $this->generate_row_data( $p ) );
		}
		return $rows;
	}

	/**
	 * Antetele coloanelor folosite până acum (inclusiv cele dinamice: atribute, descărcări, meta).
	 *
	 * @return array ID coloană => antet.
	 */
	public function headers() {
		$out = array();
		foreach ( $this->get_column_names() as $id => $name ) {
			$base = strstr( $id, ':' ) ? current( explode( ':', $id ) ) : $id;
			if ( $this->is_column_exporting( $base ) || 'meta' === $base ) {
				$out[ $id ] = $name;
			}
		}
		return $out;
	}

	/**
	 * Doar meta-urile alese (exportatorul WooCommerce le-ar exporta pe toate).
	 *
	 * @param WC_Product $product Produsul.
	 * @param array      $row     Rândul.
	 */
	protected function prepare_meta_for_export( $product, &$row ) {
		foreach ( $this->meta_keys as $key ) {
			$value = get_post_meta( $product->get_id(), $key, true );
			if ( ! is_scalar( $value ) ) {
				continue;
			}
			$column = 'meta:' . esc_attr( $key );
			/* translators: %s: meta data name */
			$this->column_names[ $column ] = sprintf( __( 'Meta: %s', 'woocommerce' ), $key ); // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- antetul trebuie să fie exact cel al WooCommerce.
			$row[ $column ]                = $value;
		}
	}
}
