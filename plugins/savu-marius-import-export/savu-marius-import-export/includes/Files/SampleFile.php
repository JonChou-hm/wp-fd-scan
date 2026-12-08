<?php
/**
 * Fișierul model pentru import (pasul 1, „Descarcă un fișier model”): toate coloanele pe care importul le recunoaște
 * automat, cu exemple (un produs simplu, un produs variabil cu două variații, un produs extern) și, în Excel, foaia
 * „Instrucțiuni” cu explicația fiecărei coloane. Decizia lui Marius, 2026-10-07.
 *
 * Exemplele se importă fără erori și fără avertizări (testat): coloanele care ar cere date existente pe site
 * (imagini, clasă de livrare) rămân goale în exemple și sunt explicate în instrucțiuni.
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport\Files;

use SavuMarius\ImportExport\Export\Columns;
use SavuMarius\ImportExport\Export\Writer;
use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * Construiește fișierul model (CSV sau Excel).
 */
class SampleFile {

	/**
	 * Coloanele fixe din model, în ordinea exportului (aceleași antete): cele pe care importul le citește.
	 * Lipsesc cele doar de export (data, link, ID-urile / titlurile imaginilor, up-sells, date personale) și
	 * „Images Filename” (aceeași informație ca „Image URL”; importul ar folosi doar una dintre ele).
	 */
	const COLUMNS = array( 'id', 'type', 'sku', 'parent', 'title', 'content', 'excerpt', 'slug', 'status', 'regular_price', 'sale_price', 'sale_from', 'sale_to', 'manage_stock', 'stock', 'stock_status', 'backorders', 'categories', 'tags', 'image_url', 'attributes', 'weight', 'length', 'width', 'height', 'shipping_class', 'tax_status', 'tax_class', 'visibility', 'featured', 'purchase_note', 'product_url', 'button_text', 'menu_order', 'reviews', 'sold_individually', 'virtual', 'downloadable', 'variation_description' );

	/**
	 * Părțile unui grup de atribute, în ordinea din fișier (formatul exportului: „Attribute Name (Culoare)” …).
	 */
	const ATTRIBUTE_PARTS = array( 'Name', 'Value', 'In Variations', 'Is Visible', 'Is Taxonomy', 'Position' );

	/**
	 * Numele fișierului descărcat.
	 *
	 * @param string $format csv | xlsx.
	 * @return string
	 */
	public static function file_name( $format ) {
		/* translators: file name of the sample import file, without extension (lowercase, dashes, no spaces) */
		return sanitize_file_name( _x( 'product-import-sample', 'file name', 'savu-marius-import-export' ) ) . '.' . ( 'xlsx' === $format ? 'xlsx' : 'csv' );
	}

	/**
	 * Atributele din exemplu: cheie => eticheta din antet.
	 *
	 * @return array
	 */
	private static function attributes() {
		return array(
			'color' => __( 'Color', 'savu-marius-import-export' ),
			'size'  => __( 'Size', 'savu-marius-import-export' ),
		);
	}

	/**
	 * Antetul: coloanele fixe, cu grupurile de atribute în locul coloanei „attributes”.
	 *
	 * @return string[]
	 */
	public static function header() {
		$out = array();
		foreach ( self::COLUMNS as $key ) {
			if ( 'attributes' !== $key ) {
				$out[] = Columns::FIXED[ $key ][1];
				continue;
			}
			foreach ( self::attributes() as $label ) {
				foreach ( self::ATTRIBUTE_PARTS as $part ) {
					$out[] = 'Attribute ' . $part . ' (' . $label . ')';
				}
			}
		}
		return $out;
	}

	/**
	 * Rândurile de exemplu, ca antet => valoare.
	 *
	 * @return array[]
	 */
	public static function rows() {
		$attr  = self::attributes();
		$a     = static function ( $key, array $parts ) use ( $attr ) {
			$out = array();
			foreach ( array_combine( self::ATTRIBUTE_PARTS, $parts ) as $part => $value ) {
				$out[ 'Attribute ' . $part . ' (' . $attr[ $key ] . ')' ] = $value;
			}
			return $out;
		};
		$shirt = __( 'Cotton T-shirt', 'savu-marius-import-export' );
		$base  = array(
			'Status'             => 'publish',
			'Tax Status'         => 'taxable',
			'Tax Class'          => 'standard',
			'Product Visibility' => 'visible',
			'Featured'           => 'no',
			'Order'              => '0',
			'Comment Status'     => 'open',
			'Sold Individually'  => 'no',
			'Virtual'            => 'no',
			'Downloadable'       => 'no',
		);
		$rows  = array(
			// Produs simplu, cu reducere programată și un atribut doar informativ (nu face variații).
			$base + array(
				'ID'                    => '1',
				'Product Type'          => 'simple',
				'SKU'                   => 'SAMPLE-MUG',
				'Title'                 => __( 'Ceramic mug 330 ml', 'savu-marius-import-export' ),
				'Content'               => '<p>' . __( 'Glazed ceramic mug, dishwasher safe.', 'savu-marius-import-export' ) . '</p>',
				'Excerpt'               => __( 'White ceramic mug, 330 ml.', 'savu-marius-import-export' ),
				'Slug'                  => sanitize_title( __( 'Ceramic mug 330 ml', 'savu-marius-import-export' ) ),
				'Regular Price'         => '39.90',
				'Sale Price'            => '29.90',
				'Sale Price Dates From' => '2030-11-01',
				'Sale Price Dates To'   => '2030-11-30',
				'Manage Stock'          => 'yes',
				'Stock'                 => '25',
				'Stock Status'          => 'instock',
				'Backorders'            => 'no',
				/* translators: sample category path: parent>child */
				'Product categories'    => __( 'Kitchen>Mugs', 'savu-marius-import-export' ),
				/* translators: sample tags separated by | */
				'Product tags'          => __( 'ceramic|gift', 'savu-marius-import-export' ),
				'Weight'                => '0.4',
				'Length'                => '12',
				'Width'                 => '9',
				'Height'                => '10',
				'Purchase Note'         => __( 'Thank you for your order!', 'savu-marius-import-export' ),
			) + $a( 'color', array( __( 'Color', 'savu-marius-import-export' ), __( 'White', 'savu-marius-import-export' ), 'no', 'yes', 'yes', '0' ) ),
			// Produs variabil: variațiile sunt pe rândurile de sub el, legate prin „Parent” = SKU-ul lui.
			$base + array(
				'ID'                 => '2',
				'Product Type'       => 'variable',
				'SKU'                => 'SAMPLE-TSHIRT',
				'Title'              => $shirt,
				'Content'            => '<p>' . __( '100% cotton T-shirt, regular fit.', 'savu-marius-import-export' ) . '</p>',
				'Excerpt'            => __( 'Cotton T-shirt, two sizes.', 'savu-marius-import-export' ),
				'Slug'               => sanitize_title( $shirt ),
				'Manage Stock'       => 'no',
				'Stock Status'       => 'instock',
				'Product categories' => __( 'Clothing>T-shirts', 'savu-marius-import-export' ),
				'Product tags'       => __( 'cotton', 'savu-marius-import-export' ),
			) + $a( 'color', array( __( 'Color', 'savu-marius-import-export' ), __( 'Black', 'savu-marius-import-export' ), 'no', 'yes', 'yes', '0' ) )
				+ $a( 'size', array( __( 'Size', 'savu-marius-import-export' ), 'S|M', 'yes', 'yes', 'yes', '1' ) ),
		);
		foreach ( array( 'S', 'M' ) as $i => $size ) {
			$rows[] = array(
				'ID'                    => (string) ( 3 + $i ),
				'Product Type'          => 'variation',
				'SKU'                   => 'SAMPLE-TSHIRT-' . $size,
				'Parent'                => 'SAMPLE-TSHIRT',
				'Title'                 => $shirt . ' - ' . $size,
				'Status'                => 'publish',
				'Regular Price'         => 'S' === $size ? '59' : '64',
				'Manage Stock'          => 'yes',
				'Stock'                 => 'S' === $size ? '10' : '8',
				'Stock Status'          => 'instock',
				'Backorders'            => 'no',
				'Weight'                => '0.2',
				'Tax Class'             => 'parent',
				'Order'                 => (string) ( $i + 1 ),
				'Virtual'               => 'no',
				'Downloadable'          => 'no',
				/* translators: %s: size (S, M) */
				'Variation Description' => sprintf( __( 'Size %s, chest width 50 cm.', 'savu-marius-import-export' ), $size ),
			) + $a( 'size', array( __( 'Size', 'savu-marius-import-export' ), $size, '', '', '', '' ) );
		}
		// Produs extern (afiliere): se cumpără pe alt site, prin butonul cu link.
		$rows[] = $base + array(
			'ID'                 => '5',
			'Product Type'       => 'external',
			'SKU'                => 'SAMPLE-BOOK',
			'Title'              => __( 'Cookbook (sold by our partner)', 'savu-marius-import-export' ),
			'Content'            => '<p>' . __( '120 recipes for every day.', 'savu-marius-import-export' ) . '</p>',
			'Slug'               => sanitize_title( __( 'Cookbook (sold by our partner)', 'savu-marius-import-export' ) ),
			'Regular Price'      => '79',
			'Product categories' => __( 'Books', 'savu-marius-import-export' ),
			'Product URL'        => 'https://example.com/cookbook',
			'Button Text'        => __( 'Buy from our partner', 'savu-marius-import-export' ),
		);
		return $rows;
	}

	/**
	 * Explicația fiecărei coloane: antet => [ce este, valori acceptate, exemplu, obligatorie].
	 *
	 * @return array[]
	 */
	public static function help() {
		$yes_no = __( 'yes / no (also: 1 / 0, da / nu)', 'savu-marius-import-export' );
		$list   = __( 'Several values separated by | (vertical bar).', 'savu-marius-import-export' );
		$no     = __( 'No', 'savu-marius-import-export' );
		$out    = array(
			'ID'                       => array( __( 'A number of your choice that identifies the row in this file. Optional: variations can also be linked by the SKU of the parent.', 'savu-marius-import-export' ), __( 'Any number, unique in the file. It is not the product ID on the site.', 'savu-marius-import-export' ), '2', $no ),
			'Product Type'             => array( __( 'The product type. The variations of a variable product go on the rows below it.', 'savu-marius-import-export' ), 'simple / variable / variation / external', 'variable', __( 'Recommended (empty = simple)', 'savu-marius-import-export' ) ),
			'SKU'                      => array( __( 'The product code. It is the key used to find the product on the next imports: same SKU = the product is updated, not created again.', 'savu-marius-import-export' ), __( 'Unique text.', 'savu-marius-import-export' ), 'SAMPLE-TSHIRT', __( 'Recommended', 'savu-marius-import-export' ) ),
			'Parent'                   => array( __( 'Only on variation rows: the SKU (or the ID from this file) of the variable product.', 'savu-marius-import-export' ), __( 'The SKU of the parent product.', 'savu-marius-import-export' ), 'SAMPLE-TSHIRT', __( 'Yes, for variations', 'savu-marius-import-export' ) ),
			'Title'                    => array( __( 'The product name.', 'savu-marius-import-export' ), __( 'Text.', 'savu-marius-import-export' ), __( 'Cotton T-shirt', 'savu-marius-import-export' ), __( 'Yes, for new products', 'savu-marius-import-export' ) ),
			'Content'                  => array( __( 'The long description.', 'savu-marius-import-export' ), __( 'Text or HTML.', 'savu-marius-import-export' ), '<p>100% cotton.</p>', $no ),
			'Excerpt'                  => array( __( 'The short description.', 'savu-marius-import-export' ), __( 'Text or HTML.', 'savu-marius-import-export' ), __( 'Cotton T-shirt, two sizes.', 'savu-marius-import-export' ), $no ),
			'Slug'                     => array( __( 'The end of the product link. Empty = made from the title. Existing products keep their slug.', 'savu-marius-import-export' ), __( 'Lowercase letters, digits and dashes.', 'savu-marius-import-export' ), 'cotton-t-shirt', $no ),
			'Status'                   => array( __( 'Used only if you choose “Status from the file” in step 3.', 'savu-marius-import-export' ), 'publish / draft / pending / private', 'publish', $no ),
			'Regular Price'            => array( __( 'The price. For variable products it goes on each variation.', 'savu-marius-import-export' ), __( 'Number; decimals with a dot or a comma.', 'savu-marius-import-export' ), '59.90', $no ),
			'Sale Price'               => array( __( 'The reduced price.', 'savu-marius-import-export' ), __( 'Number, lower than the regular price.', 'savu-marius-import-export' ), '49.90', $no ),
			'Sale Price Dates From'    => array( __( 'The day the reduced price starts. Empty = from now.', 'savu-marius-import-export' ), __( 'Date, YYYY-MM-DD.', 'savu-marius-import-export' ), '2030-11-01', $no ),
			'Sale Price Dates To'      => array( __( 'The day the reduced price ends. Empty = no end.', 'savu-marius-import-export' ), __( 'Date, YYYY-MM-DD.', 'savu-marius-import-export' ), '2030-11-30', $no ),
			'Manage Stock'             => array( __( 'Whether WooCommerce counts the stock of this product.', 'savu-marius-import-export' ), $yes_no, 'yes', $no ),
			'Stock'                    => array( __( 'The quantity in stock (counted only if “Manage Stock” is yes).', 'savu-marius-import-export' ), __( 'Whole number.', 'savu-marius-import-export' ), '10', $no ),
			'Stock Status'             => array( __( 'Whether the product can be bought.', 'savu-marius-import-export' ), 'instock / outofstock / onbackorder', 'instock', $no ),
			'Backorders'               => array( __( 'Whether customers can order when the stock is 0.', 'savu-marius-import-export' ), 'no / notify / yes', 'no', $no ),
			'Product categories'       => array( __( 'The categories. Missing categories are created.', 'savu-marius-import-export' ), __( 'Subcategories with > (Parent>Child). Several categories separated by |.', 'savu-marius-import-export' ), __( 'Clothing>T-shirts|Sale', 'savu-marius-import-export' ), $no ),
			'Product tags'             => array( __( 'The tags. Missing tags are created.', 'savu-marius-import-export' ), $list, __( 'cotton|summer', 'savu-marius-import-export' ), $no ),
			'Image URL'                => array( __( 'The images: the first is the main image, the others go to the gallery. Images already in the Media Library are found by title, file name or link; images with a link that are not in the Media Library are downloaded automatically (option in step 3). Left empty in the examples, because the images do not exist on your site.', 'savu-marius-import-export' ), $list, 'https://example.com/photos/t-shirt.jpg|t-shirt-back.jpg', $no ),
			'Weight'                   => array( __( 'The weight, in the unit set in WooCommerce.', 'savu-marius-import-export' ), __( 'Number.', 'savu-marius-import-export' ), '0.2', $no ),
			'Length'                   => array( __( 'The length, in the unit set in WooCommerce.', 'savu-marius-import-export' ), __( 'Number.', 'savu-marius-import-export' ), '30', $no ),
			'Width'                    => array( __( 'The width.', 'savu-marius-import-export' ), __( 'Number.', 'savu-marius-import-export' ), '20', $no ),
			'Height'                   => array( __( 'The height.', 'savu-marius-import-export' ), __( 'Number.', 'savu-marius-import-export' ), '2', $no ),
			'Product shipping classes' => array( __( 'The shipping class. It must already exist in WooCommerce → Settings → Shipping → Classes. Left empty in the examples.', 'savu-marius-import-export' ), __( 'The name of the class.', 'savu-marius-import-export' ), __( 'Heavy items', 'savu-marius-import-export' ), $no ),
			'Tax Status'               => array( __( 'Whether tax applies.', 'savu-marius-import-export' ), 'taxable / shipping / none', 'taxable', $no ),
			'Tax Class'                => array( __( 'The tax class. On variations, “parent” = the same as the product.', 'savu-marius-import-export' ), __( 'standard, parent, or the name of a tax class from WooCommerce', 'savu-marius-import-export' ), 'standard', $no ),
			'Product Visibility'       => array( __( 'Where the product appears.', 'savu-marius-import-export' ), __( 'visible (shop and search) / catalog (shop only) / search (search only) / hidden', 'savu-marius-import-export' ), 'visible', $no ),
			'Featured'                 => array( __( 'Featured product.', 'savu-marius-import-export' ), $yes_no, 'no', $no ),
			'Purchase Note'            => array( __( 'A note sent to the customer after the purchase.', 'savu-marius-import-export' ), __( 'Text or HTML.', 'savu-marius-import-export' ), __( 'Thank you for your order!', 'savu-marius-import-export' ), $no ),
			'Product URL'              => array( __( 'Only for external products: the link where the product is bought.', 'savu-marius-import-export' ), __( 'Full link (https://…).', 'savu-marius-import-export' ), 'https://example.com/cookbook', __( 'Yes, for external products', 'savu-marius-import-export' ) ),
			'Button Text'              => array( __( 'Only for external products: the text of the buy button.', 'savu-marius-import-export' ), __( 'Text.', 'savu-marius-import-export' ), __( 'Buy from our partner', 'savu-marius-import-export' ), $no ),
			'Order'                    => array( __( 'The position in the lists (custom sorting); for variations, their order.', 'savu-marius-import-export' ), __( 'Whole number.', 'savu-marius-import-export' ), '0', $no ),
			'Comment Status'           => array( __( 'Whether customers can write reviews.', 'savu-marius-import-export' ), 'open / closed', 'open', $no ),
			'Sold Individually'        => array( __( 'Maximum one item per order.', 'savu-marius-import-export' ), $yes_no, 'no', $no ),
			'Virtual'                  => array( __( 'Virtual product (no shipping).', 'savu-marius-import-export' ), $yes_no, 'no', $no ),
			'Downloadable'             => array( __( 'Downloadable product.', 'savu-marius-import-export' ), $yes_no, 'no', $no ),
			'Variation Description'    => array( __( 'Only on variation rows: the description of the variation.', 'savu-marius-import-export' ), __( 'Text.', 'savu-marius-import-export' ), __( 'Size S, chest width 50 cm.', 'savu-marius-import-export' ), $no ),
		);
		$label  = __( 'Size', 'savu-marius-import-export' );
		$parts  = array(
			'Name'          => array( __( 'The attribute name. On variation rows: the name of the attribute that varies.', 'savu-marius-import-export' ), __( 'Text.', 'savu-marius-import-export' ), $label, __( 'Yes, if the group is used', 'savu-marius-import-export' ) ),
			'Value'         => array( __( 'On the product row: all its values. On a variation row: the value of that variation.', 'savu-marius-import-export' ), $list, 'S|M', __( 'Yes, if the group is used', 'savu-marius-import-export' ) ),
			'In Variations' => array( __( 'On the variable product row: yes = the variations are made from this attribute.', 'savu-marius-import-export' ), $yes_no, 'yes', $no ),
			'Is Visible'    => array( __( 'The attribute is shown on the product page (“Additional information”).', 'savu-marius-import-export' ), $yes_no, 'yes', $no ),
			'Is Taxonomy'   => array( __( 'yes = global attribute (Products → Attributes, usable in filters); no = only for this product.', 'savu-marius-import-export' ), $yes_no, 'yes', $no ),
			'Position'      => array( __( 'The order of the attributes on the product page.', 'savu-marius-import-export' ), __( 'Whole number, from 0.', 'savu-marius-import-export' ), '1', $no ),
		);
		foreach ( $parts as $part => $info ) {
			$out[ 'Attribute ' . $part . ' (' . $label . ')' ] = $info;
		}
		return $out;
	}

	/**
	 * Rândurile foii „Instrucțiuni”: regulile generale, apoi tabelul coloanelor.
	 *
	 * @return array{rows: array[], bold: int[]}
	 */
	public static function instructions() {
		$rows = array(
			array( __( 'How to fill in this file', 'savu-marius-import-export' ) ),
			array( '1. ' . __( 'One row per product. The variations of a variable product go on the rows below it, with “Parent” = the SKU of the product.', 'savu-marius-import-export' ) ),
			array( '2. ' . __( 'Delete the sample rows from the “Products” sheet, then add your products. You can import the file as it is first, to see how it works (the samples have SKUs that start with SAMPLE-).', 'savu-marius-import-export' ) ),
			array( '3. ' . __( 'Do not rename the columns: with these names the import recognizes them automatically, without mapping. You can delete the columns you do not need.', 'savu-marius-import-export' ) ),
			array( '4. ' . __( 'Attributes: each attribute has a group of 6 columns, like “Attribute Name (Size)”. For another attribute, copy the 6 columns and change the text in brackets in all of them.', 'savu-marius-import-export' ) ),
			array( '5. ' . __( 'Other columns (custom fields, other plugins) can be added with any name and mapped by hand in step 2.', 'savu-marius-import-export' ) ),
			array( '6. ' . __( 'Empty cell = the field is not changed on existing products. Products are never deleted by an import.', 'savu-marius-import-export' ) ),
			array( '' ),
			array( __( 'Column', 'savu-marius-import-export' ), __( 'What it is', 'savu-marius-import-export' ), __( 'Accepted values', 'savu-marius-import-export' ), __( 'Example', 'savu-marius-import-export' ), __( 'Required', 'savu-marius-import-export' ) ),
		);
		$bold = array( 0, count( $rows ) - 1 );
		$help = self::help();
		foreach ( self::header() as $h ) {
			$info = isset( $help[ $h ] ) ? $help[ $h ] : null;
			if ( ! $info && preg_match( '/^Attribute (.+) \(.+\)$/', $h, $m ) ) {
				// Al doilea grup de atribute: aceeași explicație ca primul.
				$info = $help[ 'Attribute ' . $m[1] . ' (' . __( 'Size', 'savu-marius-import-export' ) . ')' ];
			}
			if ( $info ) {
				$rows[] = array_merge( array( $h ), $info );
			}
		}
		return array(
			'rows' => $rows,
			'bold' => $bold,
		);
	}

	/**
	 * Scrie fișierul model.
	 *
	 * @param string $path   Calea fișierului.
	 * @param string $format csv | xlsx.
	 * @throws RuntimeException Dacă fișierul nu poate fi scris.
	 */
	public static function write( $path, $format ) {
		$header = self::header();
		$cells  = array();
		foreach ( self::rows() as $row ) {
			$cells[] = array_map(
				static function ( $h ) use ( $row ) {
					return isset( $row[ $h ] ) ? $row[ $h ] : '';
				},
				$header
			);
		}
		if ( 'xlsx' !== $format ) {
			$writer = new Writer( $path, array( 'format' => 'csv' ) );
			$writer->begin( $header );
			$writer->rows( $cells, 2 );
			$writer->finish();
			return;
		}
		$help = self::instructions();
		Writer::workbook(
			$path,
			array(
				array(
					'name'   => __( 'Products', 'savu-marius-import-export' ),
					'rows'   => array_merge( array( $header ), $cells ),
					'widths' => array_map(
						static function ( $h ) {
							return max( 12, min( 40, strlen( $h ) + 4 ) );
						},
						$header
					),
					'bold'   => array( 0 ),
					'freeze' => true,
				),
				array(
					'name'   => __( 'Instructions', 'savu-marius-import-export' ),
					'rows'   => $help['rows'],
					'widths' => array( 34, 70, 40, 34, 22 ),
					'bold'   => $help['bold'],
					'wrap'   => array( 1, 2, 3 ),
				),
			)
		);
	}
}
