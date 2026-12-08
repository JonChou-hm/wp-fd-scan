<?php
/**
 * Admin page: Nextrays Bulk Product Manager under Products.
 *
 * FREE VERSION (wordpress.org): tabs are Products | Export | Settings |
 * Upgrade. The Products tab is rendered here; the Export and Upgrade
 * tabs fire do_action() hooks that the bulk-operations module hooks its
 * content into. The Settings tab holds the "Delete data on uninstall"
 * option (nxtbpm_settings, default OFF) that gates uninstall.php, so
 * deleting the free plugin during an upgrade to Pro never wipes data.
 * The free grid has a fixed column set — custom columns are a Pro
 * feature — and the free version never reads or writes the per-user
 * column preferences a Pro install may have saved, so a Pro → free →
 * Pro round trip keeps the merchant's column selection intact.
 *
 * @package Bulk_Product_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NXTBPM_Admin {

	/**
	 * Page slug.
	 */
	const PAGE_SLUG = 'nxtbpm-products';

	/**
	 * Settings option name. Holds the delete_data_on_uninstall flag
	 * (default OFF); uninstall.php reads it to decide whether to
	 * remove plugin data.
	 */
	const SETTINGS_OPTION = 'nxtbpm_settings';

	/**
	 * Hook menu + assets + settings save.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_init', array( $this, 'handle_settings_save' ) );
	}

	/**
	 * Default settings. Single source of truth — every reader merges
	 * over these, so a missing or partial option can never break the
	 * plugin.
	 *
	 * delete_data_on_uninstall defaults to OFF (0): deleting the
	 * plugin keeps the settings, so a free → Pro upgrade is safe even
	 * if the free version is deleted after Pro is active. An admin must
	 * explicitly turn it on (Settings tab) for uninstall to remove
	 * data.
	 *
	 * @return array
	 */
	public static function get_default_settings() {
		return array(
			'delete_data_on_uninstall' => 0,
		);
	}

	/**
	 * Get the merged settings array.
	 *
	 * @return array
	 */
	public static function get_settings() {
		$saved = get_option( self::SETTINGS_OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return array_merge( self::get_default_settings(), $saved );
	}

	/**
	 * Sanitise settings input. Merges over the saved option so any
	 * unknown keys survive; the checkbox casts to 1 when ticked and
	 * 0 when absent (unchecked), so both ON and OFF save correctly.
	 *
	 * @param mixed $input Raw settings input.
	 * @return array
	 */
	public static function sanitize_settings( $input ) {
		$saved = get_option( self::SETTINGS_OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		$output = array_merge( self::get_default_settings(), $saved );
		if ( ! is_array( $input ) ) {
			$input = array();
		}
		$output['delete_data_on_uninstall'] = ! empty( $input['delete_data_on_uninstall'] ) ? 1 : 0;
		return $output;
	}

	/**
	 * Handle the Settings tab form submission (admin_init, before any
	 * output). Same capability as the admin page itself
	 * (manage_woocommerce), nonce-checked; saves via
	 * sanitize_settings() and redirects back with a confirmation.
	 *
	 * @return void
	 */
	public function handle_settings_save() {
		if ( ! isset( $_POST['nxtbpm_settings_save'] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- page detection only.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( self::PAGE_SLUG !== $page ) {
			return;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'nextrays-bulk-product-manager' ) );
		}
		check_admin_referer( 'nxtbpm_save_settings' );
		$input = isset( $_POST['nxtbpm_settings'] ) ? wp_unslash( $_POST['nxtbpm_settings'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised by sanitize_settings().
		update_option( self::SETTINGS_OPTION, self::sanitize_settings( $input ) );
		// Build the redirect from admin_url(), NOT menu_page_url():
		// menu_page_url() returns an esc_url()'d string with &#038;
		// entities, which a Location header would treat as a fragment.
		wp_safe_redirect(
			add_query_arg(
				array(
					'tab'              => 'settings',
					'settings-updated' => '1',
				),
				admin_url( 'edit.php?post_type=product&page=' . self::PAGE_SLUG )
			)
		);
		exit;
	}

	/**
	 * Submenu under Products.
	 */
	public function add_menu() {
		if ( ! post_type_exists( 'product' ) ) {
			return;
		}
		add_submenu_page(
			'edit.php?post_type=product',
			__( 'Nextrays Bulk Product Manager', 'nextrays-bulk-product-manager' ),
			__( 'Bulk Products', 'nextrays-bulk-product-manager' ),
			'manage_woocommerce',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Available grid columns: key => [label, field (editable field key or null), default].
	 *
	 * Free version: 12 fixed columns — every column is shown, always.
	 * The image column is display-only (featured-image editing is Pro).
	 *
	 * @return array
	 */
	public static function get_available_columns() {
		return array(
			'image'          => array(
				'label'   => __( 'Image', 'nextrays-bulk-product-manager' ),
				'field'   => null,
				'default' => true,
			),
			'title'          => array(
				'label'   => __( 'Product', 'nextrays-bulk-product-manager' ),
				'field'   => 'title',
				'default' => true,
			),
			'sku'            => array(
				'label'   => __( 'SKU', 'nextrays-bulk-product-manager' ),
				'field'   => 'sku',
				'default' => true,
			),
			'type'           => array(
				'label'   => __( 'Type', 'nextrays-bulk-product-manager' ),
				'field'   => null,
				'default' => true,
			),
			'regular_price'  => array(
				'label'   => __( 'Regular price', 'nextrays-bulk-product-manager' ),
				'field'   => 'regular_price',
				'default' => true,
			),
			'sale_price'     => array(
				'label'   => __( 'Sale price', 'nextrays-bulk-product-manager' ),
				'field'   => 'sale_price',
				'default' => true,
			),
			'stock_quantity' => array(
				'label'   => __( 'Stock', 'nextrays-bulk-product-manager' ),
				'field'   => 'stock_quantity',
				'default' => true,
			),
			'stock_status'   => array(
				'label'   => __( 'Stock status', 'nextrays-bulk-product-manager' ),
				'field'   => 'stock_status',
				'default' => true,
			),
			'status'         => array(
				'label'   => __( 'Status', 'nextrays-bulk-product-manager' ),
				'field'   => 'status',
				'default' => true,
			),
			'categories'     => array(
				'label'   => __( 'Categories', 'nextrays-bulk-product-manager' ),
				'field'   => 'categories',
				'default' => true,
			),
			'tags'           => array(
				'label'   => __( 'Tags', 'nextrays-bulk-product-manager' ),
				'field'   => 'tags',
				'default' => true,
			),
			'featured'       => array(
				'label'   => __( 'Featured', 'nextrays-bulk-product-manager' ),
				'field'   => 'featured',
				'default' => true,
			),
		);
	}

	/**
	 * The grid column keys, in display order (fixed in the free version).
	 *
	 * @return array
	 */
	public static function get_columns() {
		return array_keys( self::get_available_columns() );
	}

	/**
	 * Enqueue CSS/JS on this plugin's page only.
	 *
	 * @param string $hook Current admin page hook suffix.
	 */
	public function enqueue_assets( $hook ) {
		if ( 'product_page_' . self::PAGE_SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style(
			'nxtbpm-admin',
			NXTBPM_PLUGIN_URL . 'admin/css/admin.css',
			array(),
			NXTBPM_VERSION
		);
		wp_enqueue_script(
			'nxtbpm-admin',
			NXTBPM_PLUGIN_URL . 'admin/js/admin.js',
			array( 'jquery' ),
			NXTBPM_VERSION,
			true
		);
		wp_localize_script( 'nxtbpm-admin', 'nxtbpmAdmin', $this->get_localised_data() );
	}

	/**
	 * Data passed to admin.js.
	 *
	 * @return array
	 */
	protected function get_localised_data() {
		return array(
			'ajaxUrl'          => admin_url( 'admin-ajax.php' ),
			'nonce'            => wp_create_nonce( 'nxtbpm_nonce' ),
			'perPage'          => 20,
			'columns'          => self::get_columns(),
			'availableColumns' => self::get_available_columns(),
			'fields'           => class_exists( 'NXTBPM_Product_Service' ) ? NXTBPM_Product_Service::get_editable_fields() : array(),
			'filterData'       => $this->get_filter_data(),
			'currencySymbol'   => function_exists( 'get_woocommerce_currency_symbol' ) ? get_woocommerce_currency_symbol() : '$',
			'i18n'             => array(
				'loading'          => __( 'Loading products…', 'nextrays-bulk-product-manager' ),
				'noProducts'       => __( 'No products match your filters.', 'nextrays-bulk-product-manager' ),
				'selectAllPage'    => __( 'Select all on this page', 'nextrays-bulk-product-manager' ),
				/* translators: %d: number of selected products. */
				'selected'         => __( '%d product(s) selected', 'nextrays-bulk-product-manager' ),
				/* translators: %d: number of matching products. */
				'selectAllMatching' => __( 'Select all %d matching products', 'nextrays-bulk-product-manager' ),
				/* translators: %d: number of matching products. */
				'allMatchingSelected' => __( 'All %d matching products are selected.', 'nextrays-bulk-product-manager' ),
				'clearSelection'   => __( 'Clear selection', 'nextrays-bulk-product-manager' ),
				'save'             => __( 'Save', 'nextrays-bulk-product-manager' ),
				'cancel'           => __( 'Cancel', 'nextrays-bulk-product-manager' ),
				'saved'            => __( 'Saved.', 'nextrays-bulk-product-manager' ),
				'saveFailed'       => __( 'Could not save: ', 'nextrays-bulk-product-manager' ),
				'any'              => __( 'Any', 'nextrays-bulk-product-manager' ),
				/* translators: 1: current page, 2: total pages. */
				'pageOf'           => __( 'Page %1$d of %2$d', 'nextrays-bulk-product-manager' ),
				/* translators: 1: first product shown, 2: last product shown, 3: total products. */
				'showing'          => __( 'Showing %1$d–%2$d of %3$d products', 'nextrays-bulk-product-manager' ),
				'confirmClear'     => __( 'Clear all filters?', 'nextrays-bulk-product-manager' ),
				'loadingVariations' => __( 'Loading variations…', 'nextrays-bulk-product-manager' ),
				'noVariations'     => __( 'This product has no variations yet.', 'nextrays-bulk-product-manager' ),
		 ),
		);
	}

	/**
	 * Filter dropdown data: terms + option lists for selects.
	 *
	 * @return array
	 */
	protected function get_filter_data() {
		$data = array(
			'categories'    => $this->get_term_options( 'product_cat', true ),
			'tags'          => $this->get_term_options( 'product_tag', false ),
			'brands'        => taxonomy_exists( 'product_brand' ) ? $this->get_term_options( 'product_brand', true ) : array(),
			'stockStatuses' => class_exists( 'NXTBPM_Product_Service' ) ? NXTBPM_Product_Service::get_stock_statuses() : array(),
			'statuses'      => class_exists( 'NXTBPM_Product_Service' ) ? NXTBPM_Product_Service::get_statuses() : array(),
		);
		return $data;
	}

	/**
	 * Flat term list for a taxonomy, with depth for hierarchical ones.
	 *
	 * @param string $taxonomy   Taxonomy slug.
	 * @param bool   $hierarchical Whether to indent child terms.
	 * @return array [['id'=>, 'slug'=>, 'name'=>, 'depth'=>]]
	 */
	protected function get_term_options( $taxonomy, $hierarchical ) {
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'orderby'    => 'name',
			)
		);
		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return array();
		}
		$options = array();
		if ( ! $hierarchical ) {
			foreach ( $terms as $term ) {
				$options[] = array(
					'id'    => (int) $term->term_id,
					'slug'  => $term->slug,
					'name'  => $term->name,
					'depth' => 0,
				);
			}
			return $options;
		}
		// Hierarchical walk so children appear under their parents.
		$by_parent = array();
		foreach ( $terms as $term ) {
			$by_parent[ (int) $term->parent ][] = $term;
		}
		$walk = function ( $parent_id, $depth ) use ( &$walk, &$by_parent, &$options ) {
			if ( empty( $by_parent[ $parent_id ] ) ) {
				return;
			}
			foreach ( $by_parent[ $parent_id ] as $term ) {
				$options[] = array(
					'id'    => (int) $term->term_id,
					'slug'  => $term->slug,
					'name'  => $term->name,
					'depth' => $depth,
				);
				$walk( (int) $term->term_id, $depth + 1 );
			}
		};
		$walk( 0, 0 );
		return $options;
	}

	/**
	 * Render the admin page with tabs.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'nextrays-bulk-product-manager' ) );
		}
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'products'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tabs = array(
			'products' => __( 'Products', 'nextrays-bulk-product-manager' ),
			'export'   => __( 'Export', 'nextrays-bulk-product-manager' ),
			'settings' => __( 'Settings', 'nextrays-bulk-product-manager' ),
			'upgrade'  => __( 'Upgrade', 'nextrays-bulk-product-manager' ),
		);
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'products';
		}
		?>
		<div class="wrap nxtbpm-wrap">
			<h1><?php esc_html_e( 'Nextrays Bulk Product Manager', 'nextrays-bulk-product-manager' ); ?></h1>
			<p class="nxtbpm-subtitle"><?php esc_html_e( 'Edit WooCommerce products in a spreadsheet-style grid. Click any cell to edit it inline.', 'nextrays-bulk-product-manager' ); ?></p>

			<?php if ( isset( $_GET['settings-updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only. ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'nextrays-bulk-product-manager' ); ?></p></div>
			<?php endif; ?>

			<nav class="nav-tab-wrapper nxtbpm-tabs">
				<?php foreach ( $tabs as $slug => $label ) : ?>
					<a href="<?php echo esc_url( add_query_arg( 'tab', $slug, menu_page_url( self::PAGE_SLUG, false ) ) ); ?>"
						class="nav-tab <?php echo $tab === $slug ? 'nav-tab-active' : ''; ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>

			<?php if ( 'products' === $tab ) : ?>
				<?php $this->render_products_tab(); ?>
			<?php elseif ( 'export' === $tab ) : ?>
				<?php
				/**
				 * Export tab content (bulk-operations module).
				 */
				do_action( 'nxtbpm_tab_export' );
				if ( ! has_action( 'nxtbpm_tab_export' ) ) {
					?>
					<div class="notice notice-info inline"><p><?php esc_html_e( 'Export tools will appear here once the bulk operations module is active.', 'nextrays-bulk-product-manager' ); ?></p></div>
					<?php
				}
				?>
			<?php elseif ( 'settings' === $tab ) : ?>
				<?php $this->render_settings_tab(); ?>
			<?php elseif ( 'upgrade' === $tab ) : ?>
				<?php
				/**
				 * Upgrade tab content — the only upgrade surface in the
				 * free version (bulk-operations module).
				 */
				do_action( 'nxtbpm_tab_upgrade' );
				?>
			<?php endif; ?>

			<p class="nxtbpm-footer"><?php esc_html_e( 'Nextrays Bulk Product Manager — by Nextrays · Powered by nextrays.com', 'nextrays-bulk-product-manager' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Render the Settings tab: the "Delete data on uninstall" option.
	 * Defaults to OFF (keep data) — deleting the free plugin during
	 * an upgrade to Pro is safe unless an admin turns this on.
	 */
	protected function render_settings_tab() {
		$settings = self::get_settings();
		?>
		<div class="nxtbpm-tab-section nxtbpm-settings">
			<h2><?php esc_html_e( 'Settings', 'nextrays-bulk-product-manager' ); ?></h2>
			<form method="post" action="<?php echo esc_url( add_query_arg( 'tab', 'settings', admin_url( 'edit.php?post_type=product&page=' . self::PAGE_SLUG ) ) ); ?>">
				<?php wp_nonce_field( 'nxtbpm_save_settings' ); ?>
				<input type="hidden" name="nxtbpm_settings_save" value="1" />
				<h3><?php esc_html_e( 'Uninstall', 'nextrays-bulk-product-manager' ); ?></h3>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Delete data on uninstall', 'nextrays-bulk-product-manager' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="nxtbpm_settings[delete_data_on_uninstall]" value="1" <?php checked( $settings['delete_data_on_uninstall'], 1 ); ?> />
								<?php esc_html_e( 'Delete all plugin data when the plugin is deleted (default: keep data)', 'nextrays-bulk-product-manager' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Deactivating the plugin never deletes data. Uninstalling with this box ticked removes all settings. Leave it unticked to keep your data when upgrading to Pro.', 'nextrays-bulk-product-manager' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button( __( 'Save Settings', 'nextrays-bulk-product-manager' ) ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Render the Products tab: filter bar, grid, pagination.
	 */
	protected function render_products_tab() {
		$filter_data = $this->get_filter_data();
		?>
		<div id="nxtbpm-products-wrap">
		<div id="nxtbpm-notice" class="nxtbpm-notice" role="status" aria-live="polite"></div>

		<div class="nxtbpm-filter-bar" id="nxtbpm-filter-bar">
			<div class="nxtbpm-filter-row">
				<label class="nxtbpm-filter nxtbpm-filter-search">
					<span class="screen-reader-text"><?php esc_html_e( 'Search products', 'nextrays-bulk-product-manager' ); ?></span>
					<input type="search" id="nxtbpm-search" placeholder="<?php esc_attr_e( 'Search by title or SKU…', 'nextrays-bulk-product-manager' ); ?>" autocomplete="off" />
				</label>
				<label class="nxtbpm-filter">
					<span><?php esc_html_e( 'Category', 'nextrays-bulk-product-manager' ); ?></span>
					<select id="nxtbpm-filter-category">
						<option value=""><?php esc_html_e( 'All categories', 'nextrays-bulk-product-manager' ); ?></option>
						<?php foreach ( $filter_data['categories'] as $term ) : ?>
							<option value="<?php echo esc_attr( $term['slug'] ); ?>"><?php echo esc_html( str_repeat( '— ', $term['depth'] ) . $term['name'] ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label class="nxtbpm-filter">
					<span><?php esc_html_e( 'Tag', 'nextrays-bulk-product-manager' ); ?></span>
					<select id="nxtbpm-filter-tag">
						<option value=""><?php esc_html_e( 'All tags', 'nextrays-bulk-product-manager' ); ?></option>
						<?php foreach ( $filter_data['tags'] as $term ) : ?>
							<option value="<?php echo esc_attr( $term['slug'] ); ?>"><?php echo esc_html( $term['name'] ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label class="nxtbpm-filter">
					<span><?php esc_html_e( 'Brand', 'nextrays-bulk-product-manager' ); ?></span>
					<select id="nxtbpm-filter-brand">
						<option value=""><?php esc_html_e( 'All brands', 'nextrays-bulk-product-manager' ); ?></option>
						<?php foreach ( $filter_data['brands'] as $term ) : ?>
							<option value="<?php echo esc_attr( $term['slug'] ); ?>"><?php echo esc_html( str_repeat( '— ', $term['depth'] ) . $term['name'] ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label class="nxtbpm-filter">
					<span><?php esc_html_e( 'Type', 'nextrays-bulk-product-manager' ); ?></span>
					<select id="nxtbpm-filter-type">
						<option value=""><?php esc_html_e( 'All types', 'nextrays-bulk-product-manager' ); ?></option>
						<option value="simple"><?php esc_html_e( 'Simple', 'nextrays-bulk-product-manager' ); ?></option>
						<option value="variable"><?php esc_html_e( 'Variable', 'nextrays-bulk-product-manager' ); ?></option>
					</select>
				</label>
				<label class="nxtbpm-filter">
					<span><?php esc_html_e( 'Stock', 'nextrays-bulk-product-manager' ); ?></span>
					<select id="nxtbpm-filter-stock-status">
						<option value=""><?php esc_html_e( 'Any stock status', 'nextrays-bulk-product-manager' ); ?></option>
						<?php foreach ( $filter_data['stockStatuses'] as $slug => $label ) : ?>
							<option value="<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label class="nxtbpm-filter">
					<span><?php esc_html_e( 'Status', 'nextrays-bulk-product-manager' ); ?></span>
					<select id="nxtbpm-filter-status">
						<option value=""><?php esc_html_e( 'Any status', 'nextrays-bulk-product-manager' ); ?></option>
						<?php foreach ( $filter_data['statuses'] as $slug => $label ) : ?>
							<option value="<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
			</div>
			<div class="nxtbpm-filter-row">
				<label class="nxtbpm-filter nxtbpm-filter-price">
					<span><?php esc_html_e( 'Price min', 'nextrays-bulk-product-manager' ); ?></span>
					<input type="number" id="nxtbpm-filter-price-min" min="0" step="0.01" placeholder="0.00" />
				</label>
				<label class="nxtbpm-filter nxtbpm-filter-price">
					<span><?php esc_html_e( 'Price max', 'nextrays-bulk-product-manager' ); ?></span>
					<input type="number" id="nxtbpm-filter-price-max" min="0" step="0.01" placeholder="0.00" />
				</label>
				<label class="nxtbpm-filter nxtbpm-filter-check">
					<input type="checkbox" id="nxtbpm-filter-on-sale" />
					<?php esc_html_e( 'On sale', 'nextrays-bulk-product-manager' ); ?>
				</label>
				<label class="nxtbpm-filter nxtbpm-filter-check">
					<input type="checkbox" id="nxtbpm-filter-featured" />
					<?php esc_html_e( 'Featured', 'nextrays-bulk-product-manager' ); ?>
				</label>
				<label class="nxtbpm-filter">
					<span><?php esc_html_e( 'Sort by', 'nextrays-bulk-product-manager' ); ?></span>
					<select id="nxtbpm-orderby">
						<option value="date"><?php esc_html_e( 'Date', 'nextrays-bulk-product-manager' ); ?></option>
						<option value="title"><?php esc_html_e( 'Title', 'nextrays-bulk-product-manager' ); ?></option>
						<option value="price"><?php esc_html_e( 'Price', 'nextrays-bulk-product-manager' ); ?></option>
						<option value="id"><?php esc_html_e( 'ID', 'nextrays-bulk-product-manager' ); ?></option>
						<option value="menu_order"><?php esc_html_e( 'Menu order', 'nextrays-bulk-product-manager' ); ?></option>
					</select>
				</label>
				<label class="nxtbpm-filter">
					<span><?php esc_html_e( 'Order', 'nextrays-bulk-product-manager' ); ?></span>
					<select id="nxtbpm-order">
						<option value="DESC"><?php esc_html_e( 'Descending', 'nextrays-bulk-product-manager' ); ?></option>
						<option value="ASC"><?php esc_html_e( 'Ascending', 'nextrays-bulk-product-manager' ); ?></option>
					</select>
				</label>
				<label class="nxtbpm-filter">
					<span><?php esc_html_e( 'Per page', 'nextrays-bulk-product-manager' ); ?></span>
					<select id="nxtbpm-per-page">
						<option value="10">10</option>
						<option value="20" selected>20</option>
						<option value="50">50</option>
						<option value="100">100</option>
					</select>
				</label>
				<button type="button" class="button" id="nxtbpm-clear-filters"><?php esc_html_e( 'Clear all filters', 'nextrays-bulk-product-manager' ); ?></button>
			</div>
		</div>

		<div class="nxtbpm-toolbar">
			<div class="nxtbpm-selection-banner" id="nxtbpm-selection-banner" hidden>
				<span id="nxtbpm-selection-text"></span>
				<button type="button" class="button-link" id="nxtbpm-select-all-matching"></button>
				<button type="button" class="button-link" id="nxtbpm-clear-selection"><?php esc_html_e( 'Clear selection', 'nextrays-bulk-product-manager' ); ?></button>
			</div>
		</div>

		<?php
		/**
		 * Bulk actions panel (bulk-operations module).
		 * Fires above the grid; the panel listens for the
		 * `nxtbpm:selectionChanged` jQuery event for the selected IDs.
		 */
		do_action( 'nxtbpm_before_grid' );
		?>

		<table class="wp-list-table widefat fixed striped nxtbpm-grid" id="nxtbpm-grid">
			<thead id="nxtbpm-grid-head"></thead>
			<tbody id="nxtbpm-grid-body">
				<tr><td colspan="13" class="nxtbpm-loading-cell"><?php esc_html_e( 'Loading products…', 'nextrays-bulk-product-manager' ); ?></td></tr>
			</tbody>
		</table>

		<?php
		/**
		 * After-grid hook (bulk-operations module).
		 */
		do_action( 'nxtbpm_after_grid' );
		?>

		<div class="nxtbpm-pagination" id="nxtbpm-pagination">
			<span id="nxtbpm-showing"></span>
			<span class="nxtbpm-pagination-buttons">
				<button type="button" class="button" id="nxtbpm-prev-page">&lsaquo; <?php esc_html_e( 'Previous', 'nextrays-bulk-product-manager' ); ?></button>
				<span id="nxtbpm-page-label"></span>
				<button type="button" class="button" id="nxtbpm-next-page"><?php esc_html_e( 'Next', 'nextrays-bulk-product-manager' ); ?> &rsaquo;</button>
			</span>
		</div>
		</div><!-- #nxtbpm-products-wrap -->
		<?php
	}
}
