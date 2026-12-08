<?php
/**
 * Ajutorul din plugin: tab-urile „Ajutor” ale WordPress (colțul din dreapta sus), pe fiecare pagină a plugin-ului,
 * și pagina „Ajutor” din meniu, cu toate textele pe un singur ecran.
 * Textele sunt traductibile; documentația completă e pe pagina plugin-ului de pe wordpress.org.
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Tab-urile de ajutor, pe pagini (rutele din Menu::pages()).
 */
class Help {

	/**
	 * Pagina plugin-ului pe wordpress.org.
	 */
	const PLUGIN_URL = 'https://wordpress.org/plugins/savu-marius-import-export/';

	/**
	 * Forumul de suport de pe wordpress.org.
	 */
	const SUPPORT_URL = 'https://wordpress.org/support/plugin/savu-marius-import-export/';

	/**
	 * Tutorialul video (YouTube): doar un link, nimic nu se încarcă din alt site.
	 */
	const VIDEO_URL = 'https://youtu.be/WD1gFIOfSiM';

	/**
	 * Adaugă tab-urile pe ecranul curent.
	 *
	 * @param string $route Ruta din aplicație (import, export, history, templates, settings).
	 */
	public static function add( $route ) {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}
		foreach ( self::tabs( $route ) as $id => $tab ) {
			$screen->add_help_tab(
				array(
					'id'      => 'smie-' . $id,
					'title'   => $tab[0],
					'content' => self::render( $tab[1] ),
				)
			);
		}
		$screen->set_help_sidebar( self::sidebar() );
	}

	/**
	 * Tab-urile unei pagini: id => [titlu, blocuri].
	 *
	 * @param string $route Ruta.
	 * @return array
	 */
	public static function tabs( $route ) {
		switch ( $route ) {
			case 'export':
				$tabs = self::export_tabs();
				break;
			case 'history':
				$tabs = self::history_tabs();
				break;
			case 'templates':
				$tabs = self::templates_tabs();
				break;
			case 'settings':
				$tabs = self::settings_tabs();
				break;
			default:
				$tabs = self::import_tabs();
		}
		$tabs['troubleshooting'] = array( __( 'Troubleshooting', 'savu-marius-import-export' ), self::troubleshooting() );
		return $tabs;
	}

	/**
	 * Pagina „Ajutor” din meniu: tot ajutorul pe un singur ecran, pe secțiuni, cu cuprins.
	 *
	 * @return string HTML-ul paginii (tot textul e escapat).
	 */
	public static function page() {
		$sections = array();
		foreach ( Menu::pages() as $page ) {
			if ( 'help' === $page[1] ) {
				continue;
			}
			$tabs = self::tabs( $page[1] );
			unset( $tabs['troubleshooting'] );
			$sections[ $page[1] ] = array( $page[0], $tabs );
		}
		$sections['troubleshooting'] = array(
			__( 'Troubleshooting', 'savu-marius-import-export' ),
			array( 'list' => array( '', self::troubleshooting() ) ),
		);

		$html  = '<div class="smie smie-help-page">';
		$html .= '<h1 class="smie__title">' . esc_html__( 'Import Export', 'savu-marius-import-export' ) . ' <span class="smie__subtitle">' . esc_html__( 'Help', 'savu-marius-import-export' ) . '</span></h1>';
		$html .= Menu::tabs_html( 'help' );
		$html .= '<div class="smie-help-page__intro">' . self::sidebar() . '<p><strong>' . esc_html__( 'On this page', 'savu-marius-import-export' ) . '</strong></p><ul>';
		foreach ( $sections as $id => $section ) {
			$html .= '<li><a href="#smie-help-' . esc_attr( $id ) . '">' . esc_html( $section[0] ) . '</a></li>';
		}
		$html .= '</ul></div>';
		foreach ( $sections as $id => $section ) {
			$html .= '<section class="smie-help-page__section" id="smie-help-' . esc_attr( $id ) . '">';
			$html .= '<h2>' . esc_html( $section[0] ) . '</h2>';
			foreach ( $section[1] as $tab ) {
				if ( '' !== $tab[0] ) {
					$html .= '<h3>' . esc_html( $tab[0] ) . '</h3>';
				}
				$html .= self::render( $tab[1] );
			}
			$html .= '</section>';
		}
		return $html . '</div>';
	}

	/**
	 * Blocurile în HTML. Un bloc e un paragraf (string), o listă (['ul', [...]]) sau o listă de termeni
	 * (['dl', [[termen, explicație], ...]]); tot textul se escapează.
	 *
	 * @param array $blocks Blocurile.
	 * @return string
	 */
	public static function render( array $blocks ) {
		$html = '';
		foreach ( $blocks as $block ) {
			if ( is_string( $block ) ) {
				$html .= '<p>' . esc_html( $block ) . '</p>';
				continue;
			}
			$html .= '<ul>';
			foreach ( $block[1] as $item ) {
				$html .= 'dl' === $block[0]
					? '<li><strong>' . esc_html( $item[0] ) . '</strong> – ' . esc_html( $item[1] ) . '</li>'
					: '<li>' . esc_html( $item ) . '</li>';
			}
			$html .= '</ul>';
		}
		return $html;
	}

	/**
	 * Bara laterală: link-urile spre documentație și suport.
	 *
	 * @return string
	 */
	private static function sidebar() {
		return '<p><strong>' . esc_html__( 'More help', 'savu-marius-import-export' ) . '</strong></p>'
			. '<p><a href="' . esc_url( self::VIDEO_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Video tutorial (3 minutes)', 'savu-marius-import-export' ) . '</a></p>'
			. '<p><a href="' . esc_url( self::PLUGIN_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Documentation and FAQ', 'savu-marius-import-export' ) . '</a></p>'
			. '<p><a href="' . esc_url( self::SUPPORT_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Support forum', 'savu-marius-import-export' ) . '</a></p>';
	}

	/**
	 * Pagina „Import nou”.
	 *
	 * @return array
	 */
	private static function import_tabs() {
		return array(
			'overview'   => array(
				__( 'Overview', 'savu-marius-import-export' ),
				array(
					__( 'This plugin imports WooCommerce products (simple, variable and external) from any CSV or Excel (.xlsx) file, in four steps: File, Mapping, Options, Review and import.', 'savu-marius-import-export' ),
					__( 'Nothing is written to your shop until you press “Start import” in step 4. Your work is saved as you go: if you reload the page or come back later, the unfinished import is offered again.', 'savu-marius-import-export' ),
					array(
						'dl',
						array(
							array( __( '1. File', 'savu-marius-import-export' ), __( 'upload the file and check how it was read.', 'savu-marius-import-export' ) ),
							array( __( '2. Mapping', 'savu-marius-import-export' ), __( 'tell the plugin which column goes into which product field.', 'savu-marius-import-export' ) ),
							array( __( '3. Options', 'savu-marius-import-export' ), __( 'choose what happens to new and existing products.', 'savu-marius-import-export' ) ),
							array( __( '4. Review and import', 'savu-marius-import-export' ), __( 'check every product in the preview, then start the import.', 'savu-marius-import-export' ) ),
						),
					),
					__( 'Tip: the first time, run a test import with 2–3 products (step 3, “Test import”), check them in the shop, undo the test from History if needed, then import the whole file.', 'savu-marius-import-export' ),
				),
			),
			'step-file'  => array(
				__( 'Step 1: File', 'savu-marius-import-export' ),
				array(
					__( 'Drag a .csv or .xlsx file onto the upload area, or press “Choose file”. Old Excel files (.xls) must first be saved as .xlsx or CSV. The maximum file size is set by your server and is shown under the upload area.', 'savu-marius-import-export' ),
					__( 'Not sure how to prepare the file? Download the sample file (Excel or CSV): it has every column the plugin recognizes automatically, with a simple product, a variable product and an external product as examples. The Excel sample also has an “Instructions” sheet.', 'savu-marius-import-export' ),
					__( 'After the upload, the plugin shows the first rows of the file and the number of rows and columns. Check them and adjust if needed:', 'savu-marius-import-export' ),
					array(
						'dl',
						array(
							array( __( 'Sheet', 'savu-marius-import-export' ), __( 'for Excel files with several sheets, the sheet with the products.', 'savu-marius-import-export' ) ),
							array( __( 'Separator', 'savu-marius-import-export' ), __( 'for CSV files; detected automatically (comma, semicolon, tab or vertical bar).', 'savu-marius-import-export' ) ),
							array( __( 'Header row', 'savu-marius-import-export' ), __( 'the row with the column names, usually the first row that is not empty.', 'savu-marius-import-export' ) ),
							array( __( 'Encoding', 'savu-marius-import-export' ), __( 'detected automatically, so letters with diacritics are read correctly.', 'savu-marius-import-export' ) ),
						),
					),
					__( '“Choose another file” starts over with a different file. Press “Next: mapping” to continue.', 'savu-marius-import-export' ),
				),
			),
			'step-map'   => array(
				__( 'Step 2: Mapping', 'savu-marius-import-export' ),
				array(
					__( 'On the left are the columns of your file, each with an example value. On the right are the product fields, grouped (Identification, Content, Price and stock, Categories and tags, Images, Attributes and variations, Shipping and tax, Advanced). Columns whose names are recognized are mapped automatically; check the result.', 'savu-marius-import-export' ),
					array(
						'dl',
						array(
							array( __( 'Map a column', 'savu-marius-import-export' ), __( 'drag it onto a field, or use the “+ column” list of the field. Several columns on one field are joined with a separator (for example two description columns).', 'savu-marius-import-export' ) ),
							array( __( 'Keyboard', 'savu-marius-import-export' ), __( 'focus a column, press space or enter, move it with the arrow keys, then press space or enter to drop it (escape cancels).', 'savu-marius-import-export' ) ),
							array( __( 'Auto-map', 'savu-marius-import-export' ), __( 'maps again every column whose name is recognized.', 'savu-marius-import-export' ) ),
							array( __( 'Field settings (⚙)', 'savu-marius-import-export' ), __( 'where the value comes from (columns or a fixed text such as {CODE}-SHOP), the separators (between categories, images or values; “>” for the category hierarchy) and the transformations. A table shows the result on the first rows.', 'savu-marius-import-export' ) ),
							array( __( 'Product preview', 'savu-marius-import-export' ), __( 'shows how the first products will look; browse them with the arrows. It also shows how many images were found in the Media Library and which categories or attributes are new.', 'savu-marius-import-export' ) ),
							array( __( 'Templates', 'savu-marius-import-export' ), __( '“Save as template” keeps the mapping, the transformations and the options of step 3; “Load template” applies them to a new file with the same columns.', 'savu-marius-import-export' ) ),
						),
					),
					__( 'The mapping is saved automatically (“Saved” next to the title). No field is required here: the Title is recommended (new products need one), and when you update products, the column of the matching key chosen in step 3 (usually the SKU) is needed. Any problem is listed under “Before the next step”. Press “Next: options” to continue.', 'savu-marius-import-export' ),
				),
			),
			'fields'     => array(
				__( 'Product fields', 'savu-marius-import-export' ),
				array(
					array(
						'dl',
						array(
							array( __( 'SKU', 'savu-marius-import-export' ), __( 'the key used to find existing products. Recommended: with a SKU, importing the same file again updates the products instead of creating duplicates.', 'savu-marius-import-export' ) ),
							array( __( 'Product type, Parent, ID from file', 'savu-marius-import-export' ), __( 'for files where variations are on their own rows (simple / variable / variation). A variation points to its product by the parent’s SKU or by the ID from the file.', 'savu-marius-import-export' ) ),
							array( __( 'Status', 'savu-marius-import-export' ), __( 'used only when the status of new products is “Status from the file” in step 3, or when “Status” is checked for updates.', 'savu-marius-import-export' ) ),
							array( __( 'Prices', 'savu-marius-import-export' ), __( 'numbers such as 1234.50 or 1 234,50 are read correctly. A sale price can have start and end dates.', 'savu-marius-import-export' ) ),
							array( __( 'Stock', 'savu-marius-import-export' ), __( 'the stock quantity is saved when “Manage stock” is yes (in the file or already on the product); the stock status (in stock, out of stock, on backorder) can also be set directly.', 'savu-marius-import-export' ) ),
							array( __( 'Categories', 'savu-marius-import-export' ), __( 'write the path with “>”, e.g. Clothing>T-shirts, and separate several categories with a comma or “|”. A category written without a path that exists exactly once as a subcategory is used, instead of creating a duplicate.', 'savu-marius-import-export' ) ),
							array( __( 'Images', 'savu-marius-import-export' ), __( 'an image title, a file name (tshirt.jpg) or a link (https://…). Images already in the Media Library are reused; links are downloaded if the option is on in step 3.', 'savu-marius-import-export' ) ),
							array( __( 'External products', 'savu-marius-import-export' ), __( 'use the External URL and Button text fields.', 'savu-marius-import-export' ) ),
							array( __( 'Custom fields', 'savu-marius-import-export' ), __( 'in “Advanced”, add a meta key for each custom field (e.g. a field used by your theme). They are imported only when “Import the custom fields” is on in step 3.', 'savu-marius-import-export' ) ),
						),
					),
				),
			),
			'variations' => array(
				__( 'Attributes and variations', 'savu-marius-import-export' ),
				array(
					__( 'In the “Attributes and variations” group, first choose how the variations are written in your file:', 'savu-marius-import-export' ),
					array(
						'dl',
						array(
							array( __( 'A. Variations on separate rows', 'savu-marius-import-export' ), __( 'like the WooCommerce CSV: a “Type” column (simple / variable / variation) and a “Parent” column, mapped in “Identification”. Each variation row has its own price, stock and SKU.', 'savu-marius-import-export' ) ),
							array( __( 'B. Generate variations from a column', 'savu-marius-import-export' ), __( 'each value in a cell becomes a variation, e.g. sizes “54, 57, 59” give 3 variations. Choose the column, the attribute and the separators. The variations get the price and stock of the product; their SKU follows a pattern such as {SKU}-{slug}.', 'savu-marius-import-export' ) ),
							array( __( 'C. No variations', 'savu-marius-import-export' ), __( 'every row becomes a simple product.', 'savu-marius-import-export' ) ),
						),
					),
					__( 'For each attribute, set its name (or take it from a column), the column with the values, and whether it is used for variations, visible on the product page and global (shared by all products, under Products → Attributes). Missing attributes and values are created when the import runs.', 'savu-marius-import-export' ),
				),
			),
			'transforms' => array(
				__( 'Transformations', 'savu-marius-import-export' ),
				array(
					__( 'Transformations clean up a value before it is saved, without changing your file. Add them from the field settings (⚙); they run in order, and you can copy them from another field.', 'savu-marius-import-export' ),
					array(
						'ul',
						array(
							__( 'Trim spaces at the ends; clean up multiple spaces.', 'savu-marius-import-export' ),
							__( 'Find and replace (also with a regular expression).', 'savu-marius-import-export' ),
							__( 'Value lookup table: replace whole values, e.g. “XL” → “Extra large”, and choose what happens to values not in the table.', 'savu-marius-import-export' ),
							__( 'Upper / lower case.', 'savu-marius-import-export' ),
							__( 'Number: decimal comma, Excel apostrophe and spaces (“1 234,50” → “1234.50”); extract the number only (“approx. 15cm” → “15”).', 'savu-marius-import-export' ),
							__( 'Categories: reverse the hierarchy, add a fixed parent category, or move a category to a new path by one of its segments.', 'savu-marius-import-export' ),
						),
					),
				),
			),
			'step-opt'   => array(
				__( 'Step 3: Options', 'savu-marius-import-export' ),
				array(
					array(
						'dl',
						array(
							array( __( 'Mode', 'savu-marius-import-export' ), __( 'new products only (existing ones are skipped), new products + update existing ones, or update only (no product is created; e.g. a file with SKU and price).', 'savu-marius-import-export' ) ),
							array( __( 'Find existing products by', 'savu-marius-import-export' ), __( 'SKU (recommended), exact title, or ID (only for files exported from this same site; the SKU is tried when the ID is not found). Variations are found by the ID from the file, the SKU, the attribute values, or — after renaming an attribute — by the values alone, when the match is certain.', 'savu-marius-import-export' ) ),
							array( __( 'Fields to update', 'savu-marius-import-export' ), __( 'only the checked fields change on existing products. The SKU and the slug never change, and an empty cell never clears an existing value. “Attributes and variations” also rewrites the attributes of the existing variations (for example after renaming an attribute); new variations are added only if “Add new variations” is checked too.', 'savu-marius-import-export' ) ),
							array( __( 'Status of new products', 'savu-marius-import-export' ), __( 'Published (they appear in the shop right away), Draft (you publish them after checking) or Status from the file (a column you choose; an empty or unknown value gives a draft).', 'savu-marius-import-export' ) ),
							array( __( 'Create missing terms', 'savu-marius-import-export' ), __( 'categories, tags, attributes and values that do not exist are created.', 'savu-marius-import-export' ) ),
							array( __( 'Images', 'savu-marius-import-export' ), __( 'how images are found in the Media Library (automatic, file name or URL), and whether images with a link that are not found are downloaded.', 'savu-marius-import-export' ) ),
							array( __( 'Test import', 'savu-marius-import-export' ), __( 'import only a few products (search them by SKU or title). A variable product comes with all its variations.', 'savu-marius-import-export' ) ),
							array( __( 'Products per batch', 'savu-marius-import-export' ), __( 'lower it if the server is slow or runs out of time.', 'savu-marius-import-export' ) ),
							array( __( 'Processing', 'savu-marius-import-export' ), __( 'in the background (recommended: it continues if you close the page) or in the browser (keep the page open; for hosts where background tasks do not run).', 'savu-marius-import-export' ) ),
						),
					),
					__( 'The options start from the defaults in Settings. Press “Next: review and import” to continue.', 'savu-marius-import-export' ),
				),
			),
			'step-run'   => array(
				__( 'Step 4: Review and import', 'savu-marius-import-export' ),
				array(
					__( 'The preview checks every product with the real import engine, without saving anything. The summary shows how many products will be created, updated or skipped, the variations, the errors, the warnings and the new categories or attributes.', 'savu-marius-import-export' ),
					array(
						'ul',
						array(
							__( 'Click a summary box to filter the table; search by SKU, title, category or message.', 'savu-marius-import-export' ),
							__( 'New main categories are listed separately: they are often a typo or a reversed path in the file.', 'savu-marius-import-export' ),
							__( '“Export preview report (CSV)” saves the table, e.g. to send it to the supplier of the file. “Check again” runs the preview again after a change.', 'savu-marius-import-export' ),
							__( 'Products with errors are left out; the others can be imported.', 'savu-marius-import-export' ),
						),
					),
					__( '“Start import” asks for a confirmation that says how many products will be created (and with which status) and updated. During the import you see the progress and the log (with an “Edit” link to each product), and you can pause, resume or stop it. At the end, the summary links to the imported products.', 'savu-marius-import-export' ),
				),
			),
			'safety'     => array(
				__( 'Undo and safety', 'savu-marius-import-export' ),
				array(
					array(
						'ul',
						array(
							__( 'The preview never writes anything. Products are created only after “Start import”.', 'savu-marius-import-export' ),
							__( 'Existing products are never deleted. On update, the SKU and the slug never change, the status changes only if “Status” is checked, and empty cells never clear values.', 'savu-marius-import-export' ),
							__( '“Undo import” (at the end of the import or in History) permanently deletes only the products and variations created by that import. Updated products, images, categories and attributes are kept: the old values of updated products are not brought back, so make a backup of the database before a large update.', 'savu-marius-import-export' ),
							__( 'Uploaded files are kept in a protected folder under random names and deleted automatically after the number of days set in Settings.', 'savu-marius-import-export' ),
						),
					),
				),
			),
		);
	}

	/**
	 * Pagina „Export”.
	 *
	 * @return array
	 */
	private static function export_tabs() {
		return array(
			'overview' => array(
				__( 'Overview', 'savu-marius-import-export' ),
				array(
					__( 'Export your products to a CSV or Excel file: choose which products, which columns and the file format, then press “Start the export”. The number of matching products is shown before you start.', 'savu-marius-import-export' ),
					array(
						'dl',
						array(
							array( __( 'Which products', 'savu-marius-import-export' ), __( 'filter by status, product type and categories (a checked category includes its subcategories; none checked = all). Variations are exported together with their variable product. Products in the Trash are exported only if you check “Trash”.', 'savu-marius-import-export' ) ),
							array( __( 'Column names', 'savu-marius-import-export' ), __( 'This plugin (recommended: the file can be imported again with this plugin, on this or another site, without mapping) or WooCommerce (for “Products → Import” in WooCommerce; CSV only).', 'savu-marius-import-export' ) ),
							array( __( 'Format, encoding, separator', 'savu-marius-import-export' ), __( 'Excel (.xlsx) or CSV; for CSV, UTF-8 opens correctly in Excel.', 'savu-marius-import-export' ) ),
							array( __( 'Columns', 'savu-marius-import-export' ), __( 'check the groups of columns you need. Custom fields (meta) are exported only if you check them. Some columns contain personal or server data (author email, image paths, passwords): share such files only with people you trust.', 'savu-marius-import-export' ) ),
						),
					),
				),
			),
			'progress' => array(
				__( 'Progress and download', 'savu-marius-import-export' ),
				array(
					__( 'In the background, the export continues if you close the page; the file can be downloaded later from History. In the browser, keep the page open. You can pause, resume or stop the export; stopping does not create a file and never changes your products.', 'savu-marius-import-export' ),
					__( 'When the file is ready, press “Download”. It stays available in History until it is deleted automatically (see Settings).', 'savu-marius-import-export' ),
				),
			),
			'tpl'      => array(
				__( 'Export templates', 'savu-marius-import-export' ),
				array(
					__( '“Save as template” keeps the product filters, the columns and the file options under a name. Next time, choose it from “Load template” and start the export with one click. Templates are managed on the Templates page.', 'savu-marius-import-export' ),
				),
			),
		);
	}

	/**
	 * Pagina „Istoric”.
	 *
	 * @return array
	 */
	private static function history_tabs() {
		return array(
			'overview' => array(
				__( 'Overview', 'savu-marius-import-export' ),
				array(
					__( 'History lists every import and export, newest first, with the date, the user, the results and the duration. Filter by type, status and dates.', 'savu-marius-import-export' ),
					__( 'Actions, depending on the status:', 'savu-marius-import-export' ),
					array(
						'dl',
						array(
							array( __( 'Show progress / Continue', 'savu-marius-import-export' ), __( 'for an import or export that is running, paused or waiting.', 'savu-marius-import-export' ) ),
							array( __( 'View log / Download log (CSV)', 'savu-marius-import-export' ), __( 'every message of the import, with its row and SKU.', 'savu-marius-import-export' ) ),
							array( __( 'Repeat with the same template', 'savu-marius-import-export' ), __( 'starts a new import with the same mapping and options; you only upload the new file.', 'savu-marius-import-export' ) ),
							array( __( 'Undo import', 'savu-marius-import-export' ), __( 'deletes the products and variations created by that import (after a confirmation).', 'savu-marius-import-export' ) ),
							array( __( 'Download file / Export again', 'savu-marius-import-export' ), __( 'for exports.', 'savu-marius-import-export' ) ),
						),
					),
					__( 'Detailed logs and files are deleted automatically after the number of days set in Settings; the summary of each import stays, and it can still be undone.', 'savu-marius-import-export' ),
				),
			),
		);
	}

	/**
	 * Pagina „Șabloane”.
	 *
	 * @return array
	 */
	private static function templates_tabs() {
		return array(
			'overview' => array(
				__( 'Overview', 'savu-marius-import-export' ),
				array(
					__( 'An import template keeps the mapping, the transformations and the options of step 3. An export template keeps the product filters, the columns and the file options. Templates are saved from “New import” (step 2 or 3) and from “Export products”.', 'savu-marius-import-export' ),
					array(
						'dl',
						array(
							array( __( 'Use', 'savu-marius-import-export' ), __( 'for an import template, start a new import and choose “Load template” in step 2 or 3; an export template has a “Use” link that opens the export with it.', 'savu-marius-import-export' ) ),
							array( __( 'Rename, Duplicate, Delete', 'savu-marius-import-export' ), __( 'deleting a template does not affect the imports, products or files made with it.', 'savu-marius-import-export' ) ),
							array( __( 'Export / Import', 'savu-marius-import-export' ), __( 'save templates as a .json file and load them on another site.', 'savu-marius-import-export' ) ),
						),
					),
				),
			),
		);
	}

	/**
	 * Pagina „Setări”.
	 *
	 * @return array
	 */
	private static function settings_tabs() {
		return array(
			'overview' => array(
				__( 'Overview', 'savu-marius-import-export' ),
				array(
					array(
						'dl',
						array(
							array( __( 'Default options for new imports', 'savu-marius-import-export' ), __( 'every new import starts with these options in step 3; you can still change them for each import.', 'savu-marius-import-export' ) ),
							array( __( 'Files and logs', 'savu-marius-import-export' ), __( 'how many days uploaded files and log messages are kept (0 = never delete). The cleanup runs once a day and never deletes products.', 'savu-marius-import-export' ) ),
							array( __( 'Debug mode', 'savu-marius-import-export' ), __( 'writes a detailed technical log in WooCommerce → Status → Logs (source “savu-marius-import-export”), useful when asking for support.', 'savu-marius-import-export' ) ),
							array( __( 'Uninstall', 'savu-marius-import-export' ), __( 'when checked, history, logs, templates and settings are deleted together with the plugin. Products are never deleted.', 'savu-marius-import-export' ) ),
							array( __( 'System', 'savu-marius-import-export' ), __( 'the plugin version and the server limits, useful when asking for support.', 'savu-marius-import-export' ) ),
						),
					),
				),
			),
		);
	}

	/**
	 * Tab-ul comun „Probleme frecvente”.
	 *
	 * @return array
	 */
	private static function troubleshooting() {
		return array(
			array(
				'dl',
				array(
					array( __( 'The progress does not move', 'savu-marius-import-export' ), __( 'some hosts turn off WordPress scheduled tasks (WP-Cron). After a short wait, a “Continue in the browser” button appears; keep the page open until the end. You can also choose “In the browser” in step 3.', 'savu-marius-import-export' ) ),
					array( __( 'The server runs out of time or memory', 'savu-marius-import-export' ), __( 'lower “Products per batch” in step 3 or in Settings.', 'savu-marius-import-export' ) ),
					array( __( 'The Excel file cannot be read', 'savu-marius-import-export' ), __( 'the server needs the PHP “zip” extension for .xlsx files. Without it, save the file as CSV (UTF-8).', 'savu-marius-import-export' ) ),
					array( __( 'The file is too large', 'savu-marius-import-export' ), __( 'save it as CSV (smaller than Excel) or split it into several files.', 'savu-marius-import-export' ) ),
					array( __( 'Images are not found', 'savu-marius-import-export' ), __( 'the name in the file must match the image title or file name in the Media Library (upper / lower case does not matter, spaces do). Missing images are listed in the preview.', 'savu-marius-import-export' ) ),
					array( __( 'Strange characters instead of diacritics', 'savu-marius-import-export' ), __( 'save the CSV as “CSV UTF-8” from Excel.', 'savu-marius-import-export' ) ),
					array( __( 'Your session has expired', 'savu-marius-import-export' ), __( 'reload the page; your work is saved.', 'savu-marius-import-export' ) ),
				),
			),
		);
	}
}
