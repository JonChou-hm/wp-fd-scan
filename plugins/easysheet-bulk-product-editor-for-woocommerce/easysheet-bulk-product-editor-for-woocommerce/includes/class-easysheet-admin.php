<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EasySheet_Admin {
	private $easysheet_page_hook = '';

	public function easysheet_init() {
		add_action( 'admin_menu', array( $this, 'easysheet_register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'easysheet_enqueue_assets' ) );
	}

	public function easysheet_register_menu() {
		$this->easysheet_page_hook = add_submenu_page(
			'woocommerce',
			__( 'EasySheet', 'easysheet-bulk-product-editor-for-woocommerce' ),
			__( 'EasySheet', 'easysheet-bulk-product-editor-for-woocommerce' ),
			'manage_woocommerce',
			'easysheet-bulk-product-editor',
			array( $this, 'easysheet_render_page' )
		);
	}

	public function easysheet_enqueue_assets( $hook_suffix ) {
		if ( $this->easysheet_page_hook !== $hook_suffix ) {
			return;
		}

		wp_register_style( 'easysheet-jsuites', EASYSHEET_URL . 'assets/css/jsuites.min.css', array(), EASYSHEET_VERSION );
		wp_register_style( 'easysheet-jspreadsheet', EASYSHEET_URL . 'assets/css/jspreadsheet.min.css', array( 'easysheet-jsuites' ), EASYSHEET_VERSION );
		wp_register_style( 'easysheet-admin', EASYSHEET_URL . 'assets/css/admin-sheet.css', array( 'easysheet-jspreadsheet' ), EASYSHEET_VERSION );
		wp_enqueue_style( 'easysheet-jsuites' );
		wp_enqueue_style( 'easysheet-jspreadsheet' );
		wp_enqueue_style( 'easysheet-admin' );

		wp_register_script( 'easysheet-jsuites', EASYSHEET_URL . 'assets/js/jsuites.min.js', array(), EASYSHEET_VERSION, true );
		wp_register_script( 'easysheet-jspreadsheet', EASYSHEET_URL . 'assets/js/jspreadsheet.min.js', array( 'easysheet-jsuites' ), EASYSHEET_VERSION, true );
		wp_register_script( 'easysheet-admin', EASYSHEET_URL . 'assets/js/admin-sheet.js', array( 'easysheet-jspreadsheet' ), EASYSHEET_VERSION, true );
		wp_enqueue_script( 'easysheet-jsuites' );
		wp_enqueue_script( 'easysheet-jspreadsheet' );
		wp_enqueue_script( 'easysheet-admin' );

		$easysheet_categories = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
			)
		);
		$easysheet_category_data = array();

		if ( ! is_wp_error( $easysheet_categories ) ) {
			foreach ( $easysheet_categories as $easysheet_category ) {
				$easysheet_category_data[] = array(
					'id'   => (int) $easysheet_category->term_id,
					'name' => $easysheet_category->name,
				);
			}
		}

		wp_localize_script(
			'easysheet-admin',
			'easysheet_admin',
			array(
				'ajax_url'   => admin_url( 'admin-ajax.php' ),
				'nonce'      => wp_create_nonce( 'easysheet_nonce' ),
				'categories' => $easysheet_category_data,
				'strings'    => array(
					'loading'       => __( 'Loading products…', 'easysheet-bulk-product-editor-for-woocommerce' ),
					'loadError'     => __( 'Products could not be loaded. Please try again.', 'easysheet-bulk-product-editor-for-woocommerce' ),
					'saveError'     => __( 'Changes could not be saved. Please try again.', 'easysheet-bulk-product-editor-for-woocommerce' ),
					'saved'         => __( 'Changes saved successfully.', 'easysheet-bulk-product-editor-for-woocommerce' ),
					'noChanges'     => __( 'There are no unsaved changes.', 'easysheet-bulk-product-editor-for-woocommerce' ),
					'unsavedPrompt' => __( 'You have unsaved changes. Save or discard them before continuing.', 'easysheet-bulk-product-editor-for-woocommerce' ),
					'page'          => __( 'Page', 'easysheet-bulk-product-editor-for-woocommerce' ),
					'of'            => __( 'of', 'easysheet-bulk-product-editor-for-woocommerce' ),
					'products'      => __( 'products', 'easysheet-bulk-product-editor-for-woocommerce' ),
					'updated'       => __( 'updated', 'easysheet-bulk-product-editor-for-woocommerce' ),
					'productErrors' => __( 'Some products could not be updated:', 'easysheet-bulk-product-editor-for-woocommerce' ),
					'variationStatus' => __( 'Variations can only be published or private.', 'easysheet-bulk-product-editor-for-woocommerce' ),
					'previousPage'  => __( 'Previous page', 'easysheet-bulk-product-editor-for-woocommerce' ),
					'nextPage'      => __( 'Next page', 'easysheet-bulk-product-editor-for-woocommerce' ),
					'columns'       => array(
						'id'             => __( 'ID', 'easysheet-bulk-product-editor-for-woocommerce' ),
						'name'           => __( 'Name', 'easysheet-bulk-product-editor-for-woocommerce' ),
						'sku'            => __( 'SKU', 'easysheet-bulk-product-editor-for-woocommerce' ),
						'type'           => __( 'Type', 'easysheet-bulk-product-editor-for-woocommerce' ),
						'regular_price'  => __( 'Regular price', 'easysheet-bulk-product-editor-for-woocommerce' ),
						'sale_price'     => __( 'Sale price', 'easysheet-bulk-product-editor-for-woocommerce' ),
						'stock_quantity' => __( 'Stock quantity', 'easysheet-bulk-product-editor-for-woocommerce' ),
						'stock_status'   => __( 'Stock status', 'easysheet-bulk-product-editor-for-woocommerce' ),
						'status'         => __( 'Status', 'easysheet-bulk-product-editor-for-woocommerce' ),
					),
				),
			)
		);
	}

	public function easysheet_render_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'easysheet-bulk-product-editor-for-woocommerce' ) );
		}

		$easysheet_categories = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
			)
		);
		$easysheet_columns = array(
			'id'             => __( 'ID', 'easysheet-bulk-product-editor-for-woocommerce' ),
			'name'           => __( 'Name', 'easysheet-bulk-product-editor-for-woocommerce' ),
			'sku'            => __( 'SKU', 'easysheet-bulk-product-editor-for-woocommerce' ),
			'type'           => __( 'Type', 'easysheet-bulk-product-editor-for-woocommerce' ),
			'regular_price'  => __( 'Regular price', 'easysheet-bulk-product-editor-for-woocommerce' ),
			'sale_price'     => __( 'Sale price', 'easysheet-bulk-product-editor-for-woocommerce' ),
			'stock_quantity' => __( 'Stock quantity', 'easysheet-bulk-product-editor-for-woocommerce' ),
			'stock_status'   => __( 'Stock status', 'easysheet-bulk-product-editor-for-woocommerce' ),
			'status'         => __( 'Status', 'easysheet-bulk-product-editor-for-woocommerce' ),
		);
		?>
		<div class="wrap easysheet-wrap">
			<header class="easysheet-header">
				<div>
					<h1><?php esc_html_e( 'EasySheet', 'easysheet-bulk-product-editor-for-woocommerce' ); ?></h1>
					<p><?php esc_html_e( 'Edit your WooCommerce products in a spreadsheet.', 'easysheet-bulk-product-editor-for-woocommerce' ); ?></p>
				</div>
			</header>

			<section class="easysheet-toolbar" aria-label="<?php esc_attr_e( 'Product filters', 'easysheet-bulk-product-editor-for-woocommerce' ); ?>">
				<label class="easysheet-field easysheet-search-field">
					<span><?php esc_html_e( 'Search title or SKU', 'easysheet-bulk-product-editor-for-woocommerce' ); ?></span>
					<input type="search" id="easysheet-search" placeholder="<?php esc_attr_e( 'Product name or SKU', 'easysheet-bulk-product-editor-for-woocommerce' ); ?>">
				</label>
				<label class="easysheet-field">
					<span><?php esc_html_e( 'Category', 'easysheet-bulk-product-editor-for-woocommerce' ); ?></span>
					<select id="easysheet-category">
						<option value=""><?php esc_html_e( 'All categories', 'easysheet-bulk-product-editor-for-woocommerce' ); ?></option>
						<?php if ( ! is_wp_error( $easysheet_categories ) ) : ?>
							<?php foreach ( $easysheet_categories as $easysheet_category ) : ?>
								<option value="<?php echo esc_attr( $easysheet_category->term_id ); ?>"><?php echo esc_html( $easysheet_category->name ); ?></option>
							<?php endforeach; ?>
						<?php endif; ?>
					</select>
				</label>
				<label class="easysheet-field">
					<span><?php esc_html_e( 'Product type', 'easysheet-bulk-product-editor-for-woocommerce' ); ?></span>
					<select id="easysheet-type">
						<option value="all"><?php esc_html_e( 'All types', 'easysheet-bulk-product-editor-for-woocommerce' ); ?></option>
						<option value="simple"><?php esc_html_e( 'Simple product', 'easysheet-bulk-product-editor-for-woocommerce' ); ?></option>
						<option value="variable"><?php esc_html_e( 'Variable product', 'easysheet-bulk-product-editor-for-woocommerce' ); ?></option>
						<option value="variation"><?php esc_html_e( 'Product variation', 'easysheet-bulk-product-editor-for-woocommerce' ); ?></option>
					</select>
				</label>
				<label class="easysheet-field">
					<span><?php esc_html_e( 'Stock status', 'easysheet-bulk-product-editor-for-woocommerce' ); ?></span>
					<select id="easysheet-stock-filter">
						<option value="all"><?php esc_html_e( 'All stock statuses', 'easysheet-bulk-product-editor-for-woocommerce' ); ?></option>
						<option value="instock"><?php esc_html_e( 'In stock', 'easysheet-bulk-product-editor-for-woocommerce' ); ?></option>
						<option value="outofstock"><?php esc_html_e( 'Out of stock', 'easysheet-bulk-product-editor-for-woocommerce' ); ?></option>
						<option value="onbackorder"><?php esc_html_e( 'On backorder', 'easysheet-bulk-product-editor-for-woocommerce' ); ?></option>
					</select>
				</label>
				<div class="easysheet-toolbar-actions">
					<button type="button" class="button button-primary" id="easysheet-filter"><?php esc_html_e( 'Filter', 'easysheet-bulk-product-editor-for-woocommerce' ); ?></button>
					<button type="button" class="button" id="easysheet-reset"><?php esc_html_e( 'Reset', 'easysheet-bulk-product-editor-for-woocommerce' ); ?></button>
				</div>
			</section>

			<section class="easysheet-actionbar" aria-label="<?php esc_attr_e( 'Spreadsheet actions', 'easysheet-bulk-product-editor-for-woocommerce' ); ?>">
				<div class="easysheet-actionbar-primary">
					<button type="button" class="button button-primary easysheet-save-button" id="easysheet-save" disabled>
						<?php esc_html_e( 'Save Changes', 'easysheet-bulk-product-editor-for-woocommerce' ); ?>
						<span class="easysheet-change-count" id="easysheet-change-count">0</span>
					</button>
					<button type="button" class="button" id="easysheet-reload"><?php esc_html_e( 'Reload Sheet', 'easysheet-bulk-product-editor-for-woocommerce' ); ?></button>
				</div>
				<details class="easysheet-column-menu">
					<summary class="button"><?php esc_html_e( 'Columns', 'easysheet-bulk-product-editor-for-woocommerce' ); ?></summary>
					<div class="easysheet-column-options">
						<?php foreach ( $easysheet_columns as $easysheet_column_key => $easysheet_column_label ) : ?>
							<label>
								<input type="checkbox" class="easysheet-column-toggle" data-column="<?php echo esc_attr( $easysheet_column_key ); ?>" checked>
								<?php echo esc_html( $easysheet_column_label ); ?>
							</label>
						<?php endforeach; ?>
					</div>
				</details>
				<div class="easysheet-pagination" id="easysheet-pagination">
					<label for="easysheet-per-page"><?php esc_html_e( 'Per page', 'easysheet-bulk-product-editor-for-woocommerce' ); ?></label>
					<select id="easysheet-per-page">
						<option value="25">25</option>
						<option value="50">50</option>
						<option value="100">100</option>
					</select>
					<div class="easysheet-page-controls" id="easysheet-page-controls"></div>
				</div>
			</section>

			<div class="easysheet-status" id="easysheet-status" role="status" aria-live="polite"></div>
			<div class="easysheet-grid-wrap">
				<div id="easysheet-grid" aria-label="<?php esc_attr_e( 'Product spreadsheet', 'easysheet-bulk-product-editor-for-woocommerce' ); ?>"></div>
			</div>
			<div class="easysheet-footer" id="easysheet-results"></div>
		</div>
		<?php
	}
}