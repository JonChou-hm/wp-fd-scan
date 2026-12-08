<?php
/**
 * Export tab and Upgrade tab for Nextrays Bulk Product Manager.
 *
 * FREE VERSION (wordpress.org): the Export tab exports all products to
 * CSV (a selection export lives in the bulk panel on the Products tab,
 * where the selection actually exists); the Upgrade tab is the ONLY
 * upgrade surface in the free version — a Free vs Pro comparison table
 * plus a link to the store. CSV import, bulk delete, duplication, undo
 * and change history are Pro features and are not present in this code
 * at all.
 *
 * The bulk panel itself is built by bulk.js on the Products tab
 * (buildPanel), exactly as in the Pro version — it is not rendered
 * server-side.
 *
 * @package Bulk_Product_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NXTBPM_Tabs {

	/**
	 * Store URL for the Pro version (the Upgrade tab's only link).
	 */
	const UPGRADE_URL = 'https://market.nextrays.com/product/bulk-product-manager/';

	/**
	 * Guard against double registration.
	 *
	 * @var bool
	 */
	private static $registered = false;

	/**
	 * Register tab hooks + asset enqueue.
	 *
	 * @return void
	 */
	public static function init() {
		if ( self::$registered ) {
			return;
		}
		self::$registered = true;

		add_action( 'nxtbpm_tab_export', array( __CLASS__, 'render_export' ) );
		add_action( 'nxtbpm_tab_upgrade', array( __CLASS__, 'render_upgrade' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
	}

	/**
	 * Plugin base URL (from the main file's constant, with a fallback
	 * that does not depend on it).
	 *
	 * @return string
	 */
	private static function plugin_url() {
		if ( defined( 'NXTBPM_PLUGIN_URL' ) ) {
			return trailingslashit( NXTBPM_PLUGIN_URL );
		}
		// __FILE__ is in includes/; go one level up.
		return trailingslashit( dirname( untrailingslashit( plugin_dir_url( __FILE__ ) ) ) );
	}

	/**
	 * Plugin version for cache-busting.
	 *
	 * @return string
	 */
	private static function version() {
		return defined( 'NXTBPM_VERSION' ) ? NXTBPM_VERSION : '1.0.0';
	}

	/**
	 * Enqueue the bulk panel JS/CSS on the plugin admin page only.
	 *
	 * @return void
	 */
	public static function enqueue_assets() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended — read-only page detection.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( 'nxtbpm-products' !== $page ) {
			return;
		}

		wp_enqueue_style(
			'nxtbpm-bulk',
			self::plugin_url() . 'admin/css/bulk.css',
			array(),
			self::version()
		);

		wp_enqueue_script(
			'nxtbpm-bulk',
			self::plugin_url() . 'admin/js/bulk.js',
			array( 'jquery' ),
			self::version(),
			true
		);

		wp_localize_script(
			'nxtbpm-bulk',
			'nxtbpmBulkData',
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'nxtbpm_nonce' ),
				'fields'    => self::localised_fields(),
				'chunkSize' => class_exists( 'NXTBPM_Bulk' ) ? NXTBPM_Bulk::CHUNK_SIZE : 25,
				'i18n'      => self::localised_strings(),
			)
		);
	}

	/**
	 * Bulk field definitions for the bulk panel (from the bulk engine
	 * when loaded, otherwise a hardcoded fallback matching the free
	 * contract: all 10 editable fields).
	 *
	 * @return array
	 */
	private static function localised_fields() {
		if ( class_exists( 'NXTBPM_Bulk' ) && method_exists( 'NXTBPM_Bulk', 'get_bulk_fields' ) ) {
			$fields = NXTBPM_Bulk::get_bulk_fields();
			if ( is_array( $fields ) && ! empty( $fields ) ) {
				return $fields;
			}
		}

		$stock_statuses = class_exists( 'NXTBPM_Product_Service' ) && method_exists( 'NXTBPM_Product_Service', 'get_stock_statuses' )
			? NXTBPM_Product_Service::get_stock_statuses()
			: array(
				'instock'     => __( 'In stock', 'nextrays-bulk-product-manager' ),
				'outofstock'  => __( 'Out of stock', 'nextrays-bulk-product-manager' ),
				'onbackorder' => __( 'On backorder', 'nextrays-bulk-product-manager' ),
			);
		$statuses = class_exists( 'NXTBPM_Product_Service' ) && method_exists( 'NXTBPM_Product_Service', 'get_statuses' )
			? NXTBPM_Product_Service::get_statuses()
			: array(
				'publish' => __( 'Published', 'nextrays-bulk-product-manager' ),
				'draft'   => __( 'Draft', 'nextrays-bulk-product-manager' ),
				'pending' => __( 'Pending review', 'nextrays-bulk-product-manager' ),
				'private' => __( 'Private', 'nextrays-bulk-product-manager' ),
			);

		return array(
			'title'          => array(
				'label' => __( 'Title', 'nextrays-bulk-product-manager' ),
				'type'  => 'text',
			),
			'regular_price'  => array(
				'label' => __( 'Regular price', 'nextrays-bulk-product-manager' ),
				'type'  => 'price',
			),
			'sale_price'     => array(
				'label' => __( 'Sale price', 'nextrays-bulk-product-manager' ),
				'type'  => 'price',
			),
			'sku'            => array(
				'label' => __( 'SKU', 'nextrays-bulk-product-manager' ),
				'type'  => 'text',
			),
			'stock_quantity' => array(
				'label' => __( 'Stock quantity', 'nextrays-bulk-product-manager' ),
				'type'  => 'number',
			),
			'stock_status'   => array(
				'label'   => __( 'Stock status', 'nextrays-bulk-product-manager' ),
				'type'    => 'select',
				'options' => $stock_statuses,
			),
			'categories'     => array(
				'label' => __( 'Categories', 'nextrays-bulk-product-manager' ),
				'type'  => 'multi',
			),
			'tags'           => array(
				'label' => __( 'Tags', 'nextrays-bulk-product-manager' ),
				'type'  => 'multi',
			),
			'featured'       => array(
				'label' => __( 'Featured', 'nextrays-bulk-product-manager' ),
				'type'  => 'checkbox',
			),
			'status'         => array(
				'label'   => __( 'Status', 'nextrays-bulk-product-manager' ),
				'type'    => 'select',
				'options' => $statuses,
			),
		);
	}

	/**
	 * UI strings for bulk.js.
	 *
	 * @return array
	 */
	private static function localised_strings() {
		return array(
			'bulkPanelTitle'  => __( 'Bulk edit', 'nextrays-bulk-product-manager' ),
			'applyToSelected' => __( 'Apply to selected', 'nextrays-bulk-product-manager' ),
			'exportSelected'  => __( 'Export selected', 'nextrays-bulk-product-manager' ),
			'noSelection'     => __( 'Select at least one product first.', 'nextrays-bulk-product-manager' ),
			'addOperation'    => __( 'Add operation', 'nextrays-bulk-product-manager' ),
			'removeOperation' => __( 'Remove', 'nextrays-bulk-product-manager' ),
			'applying'        => __( 'Applying…', 'nextrays-bulk-product-manager' ),
			'done'            => __( 'Done.', 'nextrays-bulk-product-manager' ),
			'failed'          => __( 'Something went wrong.', 'nextrays-bulk-product-manager' ),
			'exporting'       => __( 'Preparing export…', 'nextrays-bulk-product-manager' ),
			'productsCount'   => __( 'products', 'nextrays-bulk-product-manager' ),
		);
	}

	// ------------------------------------------------------------------
	// Export tab
	// ------------------------------------------------------------------

	/**
	 * Render the Export tab.
	 *
	 * @return void
	 */
	public static function render_export() {
		?>
		<div class="nxtbpm-tab-section nxtbpm-export">
			<h2><?php esc_html_e( 'Export', 'nextrays-bulk-product-manager' ); ?></h2>

			<div class="nxtbpm-card">
				<h3><?php esc_html_e( 'Export products (CSV)', 'nextrays-bulk-product-manager' ); ?></h3>
				<p class="description">
					<?php esc_html_e( 'Exports the free fields: id, sku, type, title, regular price, sale price, stock quantity, stock status, categories, tags, featured and status — one row per product.', 'nextrays-bulk-product-manager' ); ?>
				</p>
				<p>
					<button type="button" class="button button-primary" id="nxtbpm-export-all">
						<?php esc_html_e( 'Export all products', 'nextrays-bulk-product-manager' ); ?>
					</button>
				</p>
				<p class="description">
					<?php esc_html_e( 'To export only some products, select them on the Products tab and use the "Export selected" button in the bulk panel.', 'nextrays-bulk-product-manager' ); ?>
				</p>
				<p class="description" id="nxtbpm-export-status" aria-live="polite"></p>
			</div>
		</div>
		<?php
	}

	// ------------------------------------------------------------------
	// Upgrade tab
	// ------------------------------------------------------------------

	/**
	 * Upgrade tab — the only upgrade surface in the free version: a
	 * Free vs Pro comparison table plus a link to the store.
	 *
	 * @return void
	 */
	public static function render_upgrade() {
		$rows = array(
			array( __( 'Spreadsheet-style grid with inline editing', 'nextrays-bulk-product-manager' ), true, true ),
			array( __( '10 editable fields: title, prices, SKU, stock, categories, tags, featured, status', 'nextrays-bulk-product-manager' ), true, true ),
			array( __( 'Filters: search, category, tag, brand, type, stock, status, price range, on-sale, featured', 'nextrays-bulk-product-manager' ), true, true ),
			array( __( 'Bulk editing of all 10 fields (set; increase / decrease for prices and stock)', 'nextrays-bulk-product-manager' ), true, true ),
			array( __( 'CSV export of the selection or all products', 'nextrays-bulk-product-manager' ), true, true ),
			array( __( 'All 22 editable fields (descriptions, brands, visibility, weight, dimensions, shipping and tax class, featured image)', 'nextrays-bulk-product-manager' ), false, true ),
			array( __( 'Variable products: expand and edit variations inline', 'nextrays-bulk-product-manager' ), true, true ),
			array( __( 'Bulk delete and duplication', 'nextrays-bulk-product-manager' ), false, true ),
			array( __( 'CSV import with row-by-row validation', 'nextrays-bulk-product-manager' ), false, true ),
			array( __( 'Undo any bulk run and full change history', 'nextrays-bulk-product-manager' ), false, true ),
			array( __( 'Custom columns: choose which of the 22 columns the grid shows', 'nextrays-bulk-product-manager' ), false, true ),
			array( __( 'Find & replace across titles and descriptions', 'nextrays-bulk-product-manager' ), false, true ),
		);
		?>
		<h2><?php esc_html_e( 'Bulk Product Manager Pro', 'nextrays-bulk-product-manager' ); ?></h2>
		<p><?php esc_html_e( 'The free version is a complete bulk editor. Pro adds the extras below — and upgrading keeps everything working, because both versions share the same settings and data.', 'nextrays-bulk-product-manager' ); ?></p>
		<table class="widefat striped" style="max-width: 760px;">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Feature', 'nextrays-bulk-product-manager' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Free', 'nextrays-bulk-product-manager' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Pro', 'nextrays-bulk-product-manager' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $rows as $row ) : ?>
					<tr>
						<td><?php echo esc_html( $row[0] ); ?></td>
						<td><?php echo $row[1] ? esc_html__( 'Yes', 'nextrays-bulk-product-manager' ) : '—'; ?></td>
						<td><?php echo $row[2] ? esc_html__( 'Yes', 'nextrays-bulk-product-manager' ) : '—'; ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<p>
			<a href="<?php echo esc_url( self::UPGRADE_URL ); ?>" class="button button-primary" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Get Bulk Product Manager Pro', 'nextrays-bulk-product-manager' ); ?></a>
		</p>
		<p class="description"><?php esc_html_e( 'Upgrading is a file replacement: upload the Pro ZIP over this plugin and your products keep working with the same settings.', 'nextrays-bulk-product-manager' ); ?></p>
		<?php
	}
}
