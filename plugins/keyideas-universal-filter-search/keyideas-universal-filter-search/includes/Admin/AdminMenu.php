<?php
/**
 * Admin menu registration.
 *
 * @package KeyideasUniversalFilterSearch
 */

namespace KeyideasUniversalFilterSearch\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Registers admin screens.
 */
class AdminMenu {

	/**
	 * Admin page slug.
	 *
	 * @var string
	 */
	const PAGE_SLUG = 'kufs-dashboard';

	/**
	 * Setup wizard page slug.
	 *
	 * @var string
	 */
	const SETUP_PAGE_SLUG = 'kufs-setup-wizard';

	/**
	 * Data scanner page slug.
	 *
	 * @var string
	 */
	const DATA_SCANNER_PAGE_SLUG = 'kufs-data-scanner';

	/**
	 * Filter sets page slug.
	 *
	 * @var string
	 */
	const FILTER_SETS_PAGE_SLUG = 'kufs-filter-sets';

	/**
	 * Icon packs page slug.
	 *
	 * @var string
	 */
	const ICON_PACKS_PAGE_SLUG = 'kufs-icon-packs';

	/**
	 * Smart Search page slug.
	 *
	 * @var string
	 */
	const SMART_SEARCH_PAGE_SLUG = 'kufs-smart-search';
/**
	 * Registered admin page hooks.
	 *
	 * @var array<int, string>
	 */
	private $page_hooks = array();

	/**
	 * Wire admin hooks.
	 *
	 * @return void
	 */
	public function register() {
		_deprecated_function( __METHOD__, '0.1.11', 'includes/hooks.php' );
	}

	/**
	 * Add the sample admin page.
	 *
	 * @return void
	 */
	public function add_menu_page() {
		$is_setup_completed = SetupWizardPage::is_completed();
		$is_setup_skipped   = SetupWizardPage::is_skipped();
		$is_setup_resolved  = $is_setup_completed || $is_setup_skipped;
		$home_page_slug     = $is_setup_completed ? self::PAGE_SLUG : self::SETUP_PAGE_SLUG;
$home_page_title    = $this->get_home_page_title( $home_page_slug );
		$home_page_callback = $this->get_home_page_callback( $home_page_slug );

		$this->page_hooks[] = add_menu_page(
			__( 'Keyideas Universal Filter & Search', 'keyideas-universal-filter-search' ),
			__( 'Keyideas Universal Filter & Search', 'keyideas-universal-filter-search' ),
			'manage_options',
			$home_page_slug,
			array( $this, $home_page_callback ),
			$this->get_menu_icon(),
			58.5 // After the WooCommerce block (WooCommerce 55.5 … Marketing 58), before Appearance (60).
		);
$this->page_hooks[] = add_submenu_page(
			$home_page_slug,
			$home_page_title,
			$home_page_title,
			'manage_options',
			$home_page_slug,
			array( $this, $home_page_callback )
		);
$this->page_hooks[] = add_submenu_page(
			! $is_setup_completed && self::SETUP_PAGE_SLUG !== $home_page_slug ? $home_page_slug : null,
			__( 'Setup Wizard', 'keyideas-universal-filter-search' ),
			__( 'Setup Wizard', 'keyideas-universal-filter-search' ),
			'manage_options',
			self::SETUP_PAGE_SLUG,
			array( $this, 'render_setup_wizard_page' )
		);

		$this->page_hooks[] = add_submenu_page(
			$is_setup_resolved && self::PAGE_SLUG !== $home_page_slug ? $home_page_slug : null,
			__( 'Overview', 'keyideas-universal-filter-search' ),
			__( 'Overview', 'keyideas-universal-filter-search' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_dashboard_page' )
		);

		// Hidden from the admin menu; page stays reachable via direct URL (e.g. Dashboard next steps).
		$this->page_hooks[] = add_submenu_page(
			null,
			__( 'Data Scanner', 'keyideas-universal-filter-search' ),
			__( 'Data Scanner', 'keyideas-universal-filter-search' ),
			'manage_options',
			self::DATA_SCANNER_PAGE_SLUG,
			array( $this, 'render_data_scanner_page' )
		);

		$this->page_hooks[] = add_submenu_page(
			$is_setup_resolved ? $home_page_slug : null,
			__( 'Filter Sets', 'keyideas-universal-filter-search' ),
			__( 'Filter Sets', 'keyideas-universal-filter-search' ),
			'manage_options',
			self::FILTER_SETS_PAGE_SLUG,
			array( $this, 'render_filter_sets_page' )
		);

		$this->page_hooks[] = add_submenu_page(
			$is_setup_resolved ? $home_page_slug : null,
			__( 'Smart Search', 'keyideas-universal-filter-search' ),
			__( 'Smart Search', 'keyideas-universal-filter-search' ),
			'manage_options',
			self::SMART_SEARCH_PAGE_SLUG,
			array( $this, 'render_smart_search_page' )
		);
$this->page_hooks[] = add_submenu_page(
			$is_setup_resolved ? $home_page_slug : null,
			__( 'Icon Packs', 'keyideas-universal-filter-search' ),
			__( 'Icon Packs', 'keyideas-universal-filter-search' ),
			'manage_options',
			self::ICON_PACKS_PAGE_SLUG,
			array( $this, 'render_icon_packs_page' )
		);
}
/**
	 * Return the visible label for the page backing the top-level admin item.
	 *
	 * @param string $home_page_slug Top-level admin page slug.
	 * @return string
	 */
	private function get_home_page_title( $home_page_slug ) {
if ( self::SETUP_PAGE_SLUG === $home_page_slug ) {
			return __( 'Setup Wizard', 'keyideas-universal-filter-search' );
		}

		return __( 'Overview', 'keyideas-universal-filter-search' );
	}

	/**
	 * Admin menu icon: the plugin's funnel-and-sliders mark as a base64 SVG data URI.
	 *
	 * WordPress recolors the SVG fill to match the admin color scheme.
	 *
	 * @return string
	 */
	private function get_menu_icon() {
		$svg_path = KUFS_PLUGIN_PATH . 'assets/images/kufs-menu-icon.svg';
		$svg      = file_exists( $svg_path ) ? file_get_contents( $svg_path ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local plugin file.

		if ( false === $svg || '' === $svg ) {
			return 'dashicons-filter';
		}

		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Admin menu icons need a data URI.
	}

	/**
	 * Return the tabs shown in the plugin header, in menu order.
	 *
	 * Only pages registered for this build and license state are listed.
	 *
	 * @return array<string, array{label: string, url: string}>
	 */
	private function get_app_tabs() {
$tabs = array(
			'overview'     => array(
				'label' => __( 'Overview', 'keyideas-universal-filter-search' ),
				'url'   => admin_url( 'admin.php?page=' . self::PAGE_SLUG ),
			),
			'filter-sets'  => array(
				'label' => __( 'Filter Sets', 'keyideas-universal-filter-search' ),
				'url'   => admin_url( 'admin.php?page=' . self::FILTER_SETS_PAGE_SLUG ),
			),
			'smart-search' => array(
				'label' => __( 'Smart Search', 'keyideas-universal-filter-search' ),
				'url'   => admin_url( 'admin.php?page=' . self::SMART_SEARCH_PAGE_SLUG ),
			),
		);
$tabs += array(
			'icon-packs'   => array(
				'label' => __( 'Icon Packs', 'keyideas-universal-filter-search' ),
				'url'   => admin_url( 'admin.php?page=' . self::ICON_PACKS_PAGE_SLUG ),
			),
		);
return $tabs;
	}

	/**
	 * Open the plugin app shell: the shared header with the section tabs.
	 *
	 * Each page's own markup renders after it; close_app_shell() ends the shell.
	 *
	 * @param string $active Key of the current tab from get_app_tabs().
	 * @return void
	 */
	private function open_app_shell( $active ) {
		$plan_name = '';
		$plan_url  = '';
$recommended_apps_url = '';
echo '<div class="kufs-app">';

		\kufs_render_admin_template(
			'admin-settings/shared/app-header',
			array(
				'active'               => $active,
				'tabs'                 => $this->get_app_tabs(),
				'icon_url'             => KUFS_PLUGIN_URL . 'assets/images/kufs-app-icon.png',
				'version'              => KUFS_VERSION,
				'plan_name'            => $plan_name,
				'plan_url'             => $plan_url,
				'docs_url'             => \kufs_get_docs_url(),
				'support_url'          => \kufs_get_support_url(),
				'recommended_apps_url' => $recommended_apps_url,
			)
		);
	}

	/**
	 * Close the plugin app shell opened by open_app_shell().
	 *
	 * @return void
	 */
	private function close_app_shell() {
		echo '</div>';
	}

	/**
	 * Return the renderer for the page backing the top-level admin item.
	 *
	 * @param string $home_page_slug Top-level admin page slug.
	 * @return string
	 */
	private function get_home_page_callback( $home_page_slug ) {
if ( self::SETUP_PAGE_SLUG === $home_page_slug ) {
			return 'render_setup_wizard_page';
		}

		return 'render_dashboard_page';
	}

	/**
	 * Load admin assets only on this plugin page.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( ! in_array( $hook_suffix, $this->page_hooks, true ) ) {
			return;
		}

		$admin_css_source_path = KUFS_PLUGIN_PATH . 'assets/admin/css/admin.css';
		$admin_css_path        = KUFS_PLUGIN_PATH . 'assets/admin/css/admin.min.css';
		$admin_js_path         = KUFS_PLUGIN_PATH . 'assets/admin/js/admin.js';
		$draggable_js_path     = KUFS_PLUGIN_PATH . 'assets/vendor/shopify-draggable/index.min.js';

		if ( file_exists( $admin_css_source_path ) && ( ! file_exists( $admin_css_path ) || filemtime( $admin_css_source_path ) > filemtime( $admin_css_path ) ) ) {
			$admin_css_path = $admin_css_source_path;
		}

		$admin_css_ver  = file_exists( $admin_css_path ) ? (string) filemtime( $admin_css_path ) : KUFS_VERSION;
		$admin_js_ver   = file_exists( $admin_js_path ) ? (string) filemtime( $admin_js_path ) : KUFS_VERSION;
		$admin_js_dependencies = array();

		if ( file_exists( $draggable_js_path ) ) {
			wp_enqueue_script(
				'kufs-shopify-draggable',
				KUFS_PLUGIN_URL . 'assets/vendor/shopify-draggable/index.min.js',
				array(),
				(string) filemtime( $draggable_js_path ),
				true
			);

			$admin_js_dependencies[] = 'kufs-shopify-draggable';
		}
wp_enqueue_style(
			'kufs-admin',
			str_replace( KUFS_PLUGIN_PATH, KUFS_PLUGIN_URL, $admin_css_path ),
			array(),
			$admin_css_ver
		);

		// App shell look: header, section tabs, Overview and sticky save bars. Loads after admin.css.
		$admin_theme_css_path = KUFS_PLUGIN_PATH . 'assets/admin/css/admin-theme.css';
		wp_enqueue_style(
			'kufs-admin-theme',
			KUFS_PLUGIN_URL . 'assets/admin/css/admin-theme.css',
			array( 'kufs-admin' ),
			file_exists( $admin_theme_css_path ) ? (string) filemtime( $admin_theme_css_path ) : KUFS_VERSION
		);

		// App shell: in-place page loads, unsaved-changes guard and plan refresh. Loads before admin.js.
		$admin_shell_js_path = KUFS_PLUGIN_PATH . 'assets/admin/js/admin-shell.js';
		wp_enqueue_script(
			'kufs-admin-shell',
			KUFS_PLUGIN_URL . 'assets/admin/js/admin-shell.js',
			array(),
			file_exists( $admin_shell_js_path ) ? (string) filemtime( $admin_shell_js_path ) : KUFS_VERSION,
			true
		);
		wp_localize_script(
			'kufs-admin-shell',
			'kufsAdminShell',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'i18n'    => array(
					'unsaved'      => __( 'Unsaved changes', 'keyideas-universal-filter-search' ),
					'leaveTitle'   => __( 'Leave without saving?', 'keyideas-universal-filter-search' ),
					'leaveText'    => __( 'You have changes that are not saved. If you leave now, they will be lost.', 'keyideas-universal-filter-search' ),
					'stay'         => __( 'Stay on page', 'keyideas-universal-filter-search' ),
					'leave'        => __( 'Leave without saving', 'keyideas-universal-filter-search' ),
					'saveAndLeave' => __( 'Save and leave', 'keyideas-universal-filter-search' ),
					'refreshing'   => __( 'Refreshing...', 'keyideas-universal-filter-search' ),
					'refreshError' => __( 'Could not refresh the plan. Please try again.', 'keyideas-universal-filter-search' ),
				),
			)
		);
		$admin_js_dependencies[] = 'kufs-admin-shell';

		wp_enqueue_script(
			'kufs-admin',
			KUFS_PLUGIN_URL . 'assets/admin/js/admin.js',
			$admin_js_dependencies,
			$admin_js_ver,
			true
		);
wp_localize_script(
			'kufs-admin',
			'kufsAdmin',
			array(
				'ajaxUrl'                => admin_url( 'admin-ajax.php' ),
				'setupPreviewNonce'     => wp_create_nonce( 'kufs_setup_wizard_preview' ),
				'filterSetStatusNonce'  => wp_create_nonce( 'kufs_filter_set_status' ),
				'smartSearchNonce'      => wp_create_nonce( 'kufs_smart_search_toggle' ),
				'searchFormStatusNonce' => wp_create_nonce( 'kufs_search_form_status' ),
				'smartSearchViewNonce'  => wp_create_nonce( 'kufs_smart_search_view' ),
				'searchPreviewProducts' => SmartSearchPage::get_preview_products(),
				'searchPreviewSuggest'  => SmartSearchPage::get_preview_suggestions(),
'iconBaseUrl'           => KUFS_PLUGIN_URL . 'assets/icons/',
				'iconPacks'             => \kufs_get_icon_packs(),
				'defaultIconSet'        => \kufs_normalize_icon_set( '' ),
				'i18n'                  => array(
					'uiCouldNotRefreshTheSelected' => __( 'Could not refresh the selected industry preview.', 'keyideas-universal-filter-search' ),
					'uiCreateSource' => __( 'Create source', 'keyideas-universal-filter-search' ),
					'uiSuggestionSaved' => __( 'Suggestion saved', 'keyideas-universal-filter-search' ),
					'uiOption1' => __( 'Option 1', 'keyideas-universal-filter-search' ),
					'uiOption2' => __( 'Option 2', 'keyideas-universal-filter-search' ),
					'uiOption3' => __( 'Option 3', 'keyideas-universal-filter-search' ),
					'uiPreviewMinimumRangeValue' => __( 'Preview minimum range value', 'keyideas-universal-filter-search' ),
					'uiPreviewMaximumRangeValue' => __( 'Preview maximum range value', 'keyideas-universal-filter-search' ),
					'uiSelectAnOption' => __( 'Select an option', 'keyideas-universal-filter-search' ),
					'uiEnabled' => __( 'Enabled', 'keyideas-universal-filter-search' ),
					'uiUntitledItem' => __( 'Untitled item', 'keyideas-universal-filter-search' ),
					'uiNewItem' => __( 'New item', 'keyideas-universal-filter-search' ),
					'uiDragItemToReorder' => __( 'Drag item to reorder', 'keyideas-universal-filter-search' ),
					'uiEditItemLabelAndValue' => __( 'Edit item label and value', 'keyideas-universal-filter-search' ),
					'uiRemoveItem' => __( 'Remove item', 'keyideas-universal-filter-search' ),
					'uiLabel' => __( 'Label', 'keyideas-universal-filter-search' ),
					'uiValueSlug' => __( 'Value / slug', 'keyideas-universal-filter-search' ),
					'uiIcon' => __( 'Icon', 'keyideas-universal-filter-search' ),
					'uiAutoMatch' => __( 'Auto match', 'keyideas-universal-filter-search' ),
					'uiStep1' => __( 'Step 1', 'keyideas-universal-filter-search' ),
					'uiStep2' => __( 'Step 2', 'keyideas-universal-filter-search' ),
					'uiPreviewMinimumStep' => __( 'Preview minimum step', 'keyideas-universal-filter-search' ),
					'uiPreviewMaximumStep' => __( 'Preview maximum step', 'keyideas-universal-filter-search' ),
					'uiChooseIcon' => __( 'Choose icon', 'keyideas-universal-filter-search' ),
					'uiCloseIconGallery' => __( 'Close icon gallery', 'keyideas-universal-filter-search' ),
					'uiCancel' => __( 'Cancel', 'keyideas-universal-filter-search' ),
					'uiOK' => __( 'OK', 'keyideas-universal-filter-search' ),
					'uiAddMore' => __( 'Add more', 'keyideas-universal-filter-search' ),
					'uiAdd' => __( 'Add', 'keyideas-universal-filter-search' ),
					'uiEdit' => __( 'Edit', 'keyideas-universal-filter-search' ),
					'uiOff' => __( 'Off', 'keyideas-universal-filter-search' ),
					'uiSelectTaxonomies' => __( 'Select taxonomies', 'keyideas-universal-filter-search' ),
					'uiOpenSearch' => __( 'Open search', 'keyideas-universal-filter-search' ),
					'uiSearch' => __( 'Search', 'keyideas-universal-filter-search' ),
					'uiSearchProducts' => __( 'Search products', 'keyideas-universal-filter-search' ),
					'uiQueuedForCreation' => __( 'Queued for creation', 'keyideas-universal-filter-search' ),
					'uiSaveSuggestion' => __( 'Save suggestion', 'keyideas-universal-filter-search' ),
					'uiBestMatch' => __( 'Best match', 'keyideas-universal-filter-search' ),
					'uiSelectCategories' => __( 'Select categories', 'keyideas-universal-filter-search' ),
					'uiAdded' => __( 'Added', 'keyideas-universal-filter-search' ),
					'uiDone' => __( 'Done', 'keyideas-universal-filter-search' ),
					'uiOn' => __( 'On', 'keyideas-universal-filter-search' ),
					/* translators: %s: product SKU. */
					'uiSku' => __( 'SKU: %s', 'keyideas-universal-filter-search' ),
					/* translators: %s: item name. */
					'uiRemove' => __( 'Remove %s', 'keyideas-universal-filter-search' ),
					'saving'       => __( 'Saving filter set...', 'keyideas-universal-filter-search' ),
					'saved'        => __( 'Filter set saved.', 'keyideas-universal-filter-search' ),
					'saveError'    => __( 'Could not save the filter set. Please try again.', 'keyideas-universal-filter-search' ),
					'statusSaving' => __( 'Updating status...', 'keyideas-universal-filter-search' ),
					'statusError'  => __( 'Could not update the filter set status. Please try again.', 'keyideas-universal-filter-search' ),
					'active'       => __( 'Active', 'keyideas-universal-filter-search' ),
					'inactive'     => __( 'Inactive', 'keyideas-universal-filter-search' ),
					'smartSearchOn'    => __( 'On', 'keyideas-universal-filter-search' ),
					'smartSearchOff'   => __( 'Off', 'keyideas-universal-filter-search' ),
					'smartSearchError' => __( 'Could not switch Smart Search. Please try again.', 'keyideas-universal-filter-search' ),
					'searchFormStatusError' => __( 'Could not update the search form status. Please try again.', 'keyideas-universal-filter-search' ),
					'searchFormDelete'      => __( 'Delete this search form? Its shortcode will stop showing a search box.', 'keyideas-universal-filter-search' ),
					'copied'                => __( 'Copied', 'keyideas-universal-filter-search' ),
					'searchFormWorking'     => __( 'Saving...', 'keyideas-universal-filter-search' ),
'searchFormError'       => __( 'Something went wrong. Please try again.', 'keyideas-universal-filter-search' ),
					'searchFormSaving'      => __( 'Saving search form...', 'keyideas-universal-filter-search' ),
					'themeSearchOn'         => __( 'Replaces it', 'keyideas-universal-filter-search' ),
					'themeSearchOff'        => __( 'Not used', 'keyideas-universal-filter-search' ),
					/* translators: %d: minimum number of characters to type. */
					'previewTypeMore'       => __( 'Type at least %d characters to see results.', 'keyideas-universal-filter-search' ),
					'previewLoading'        => __( 'Searching...', 'keyideas-universal-filter-search' ),
					'previewHint'           => __( 'Type in the search bar above to try it.', 'keyideas-universal-filter-search' ),
					'previewInStock'        => __( 'In stock', 'keyideas-universal-filter-search' ),
					'previewOutOfStock'     => __( 'Out of stock', 'keyideas-universal-filter-search' ),
					'previewRecent'         => __( 'Recent searches', 'keyideas-universal-filter-search' ),
					'previewTrending'       => __( 'Trending', 'keyideas-universal-filter-search' ),
					'previewPopularCats'    => __( 'Popular categories', 'keyideas-universal-filter-search' ),
					'previewEmptyProducts'  => array(
						'best_sellers' => __( 'Best sellers', 'keyideas-universal-filter-search' ),
						'featured'     => __( 'Featured', 'keyideas-universal-filter-search' ),
						'new'          => __( 'New arrivals', 'keyideas-universal-filter-search' ),
					),
					/* translators: %d: number of matching products. */
					'previewViewAll'        => __( 'View all %d results', 'keyideas-universal-filter-search' ),
					'previewCategories'     => __( 'Categories:', 'keyideas-universal-filter-search' ),
),
			)
		);
	}

	/**
	 * Render the sample dashboard page.
	 *
	 * @return void
	 */
	public function render_dashboard_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'keyideas-universal-filter-search' ) );
		}

		$page = new DashboardPage();
		$this->open_app_shell( 'overview' );
		$page->render();
		$this->close_app_shell();
	}

	/**
	 * Render the setup wizard page.
	 *
	 * @return void
	 */
	public function render_setup_wizard_page() {
		$page = new SetupWizardPage();
		$this->open_app_shell( 'overview' );
		$page->render();
		$this->close_app_shell();
	}

	/**
	 * Render the data scanner page.
	 *
	 * @return void
	 */
	public function render_data_scanner_page() {
		$page = new DataScannerPage();
		$this->open_app_shell( 'overview' );
		$page->render();
		$this->close_app_shell();
	}

	/**
	 * Render the filter sets page.
	 *
	 * @return void
	 */
	public function render_filter_sets_page() {
		$page = new FilterSetsPage();
		$this->open_app_shell( 'filter-sets' );
		$page->render();
		$this->close_app_shell();
	}

	/**
	 * Render the Smart Search page.
	 *
	 * @return void
	 */
	public function render_smart_search_page() {
		$page = new SmartSearchPage();
		$this->open_app_shell( 'smart-search' );
		$page->render();
		$this->close_app_shell();
	}
/**
	 * Render the icon packs page.
	 *
	 * @return void
	 */
	public function render_icon_packs_page() {
		$page = new IconPacksPage();
		$this->open_app_shell( 'icon-packs' );
		$page->render();
		$this->close_app_shell();
	}

	
	/**
	 * Save setup wizard submissions.
	 *
	 * @return void
	 */
	public function handle_setup_wizard_submission() {
		$page = new SetupWizardPage();
		$page->handle_submission();
	}

	/**
	 * Save filter set submissions.
	 *
	 * @return void
	 */
	public function handle_filter_set_submission() {
		$page = new FilterSetsPage();
		$page->handle_submission();
	}

	/**
	 * Save filter set AJAX submissions.
	 *
	 * @return void
	 */
	public function handle_ajax_filter_set_submission() {
		$page = new FilterSetsPage();
		$page->handle_ajax_submission();
	}

	/**
	 * Save a filter set status toggle over AJAX.
	 *
	 * @return void
	 */
	public function handle_ajax_filter_set_status_toggle() {
		$page = new FilterSetsPage();
		$page->handle_ajax_status_toggle();
	}

	/**
	 * Save the Smart Search on/off switch over AJAX.
	 *
	 * @return void
	 */
	public function handle_ajax_smart_search_toggle() {
		$page = new SmartSearchPage();
		$page->handle_ajax_toggle();
	}

	/**
	 * Handle search form create, duplicate and delete submissions.
	 *
	 * @return void
	 */
	public function handle_search_form_action() {
		$page = new SmartSearchPage();
		$page->handle_form_action();
	}

	/**
	 * Handle search form create, duplicate and delete over AJAX.
	 *
	 * @return void
	 */
	public function handle_ajax_search_form_action() {
		$page = new SmartSearchPage();
		$page->handle_ajax_form_action();
	}

	/**
	 * Save the search form editor (fallback when JavaScript is off).
	 *
	 * @return void
	 */
	public function handle_save_search_form() {
		$page = new SmartSearchPage();
		$page->handle_save_form();
	}

	/**
	 * Save the search form editor over AJAX.
	 *
	 * @return void
	 */
	public function handle_ajax_save_search_form() {
		$page = new SmartSearchPage();
		$page->handle_ajax_save_form();
	}

	/**
	 * Return another Smart Search view over AJAX.
	 *
	 * @return void
	 */
	public function handle_ajax_smart_search_view() {
		$page = new SmartSearchPage();
		$page->handle_ajax_view();
	}

	/**
	 * Save the Smart Search Performance tab (fallback when JavaScript is off).
	 *
	 * @return void
	 */
	public function handle_save_smart_search_settings() {
		$page = new SmartSearchPage();
		$page->handle_save_settings();
	}

	/**
	 * Save the Smart Search Performance tab over AJAX.
	 *
	 * @return void
	 */
	public function handle_ajax_save_smart_search_settings() {
		$page = new SmartSearchPage();
		$page->handle_ajax_save_settings();
	}

	/**
	 * Save one search form's status over AJAX.
	 *
	 * @return void
	 */
	public function handle_ajax_search_form_status() {
		$page = new SmartSearchPage();
		$page->handle_ajax_form_status();
	}
/**
	 * Refresh setup wizard industry preview over AJAX.
	 *
	 * @return void
	 */
	public function handle_ajax_setup_wizard_preview() {
		$page = new SetupWizardPage();
		$page->handle_ajax_industry_preview();
	}

	/**
	 * Run scanner submissions.
	 *
	 * @return void
	 */
	public function handle_run_data_scan() {
		$page = new DataScannerPage();
		$page->handle_run_scan();
	}

	/**
	 * Create missing data submissions.
	 *
	 * @return void
	 */
	public function handle_create_missing_data() {
		$page = new DataScannerPage();
		$page->handle_create_missing_data();
	}
}
