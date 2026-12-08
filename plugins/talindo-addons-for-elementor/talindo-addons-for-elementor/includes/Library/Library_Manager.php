<?php
namespace Xtra\Addons\Library;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Library Manager — bootstraps CPT, both template sources, REST API, and editor UI.
 */
final class Library_Manager {

	private static ?Library_Manager $instance = null;

	public static function instance(): self {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {}

	/**
	 * Attach all hooks. Called from Plugin.php.
	 */
	public function init(): void {
		add_action( 'init', array( $this, 'register_post_type' ) );
		add_action( 'elementor/init', array( $this, 'load_sources' ) );
		add_action( 'rest_api_init', array( $this, 'register_api' ) );
		add_action( 'elementor/editor/after_enqueue_scripts', array( $this, 'enqueue_editor_ui' ) );
		add_action( 'admin_menu', array( $this, 'register_admin_page' ), 11 );
		add_action( 'admin_menu', array( $this, 'reorder_admin_menu' ), 99 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_ui' ) );

	}

	// -------------------------------------------------------------------------
	// CPT
	// -------------------------------------------------------------------------

	/**
	 * Register the xtra_template custom post type.
	 */
	public function register_post_type(): void {
		register_post_type(
			'xtra_template',
			array(
				'labels'          => array(
					'name'          => esc_html__( 'Xtra Templates', 'talindo-addons-for-elementor' ),
					'singular_name' => esc_html__( 'Xtra Template', 'talindo-addons-for-elementor' ),
					'add_new'       => esc_html__( 'Add New', 'talindo-addons-for-elementor' ),
					'add_new_item'  => esc_html__( 'Add New Template', 'talindo-addons-for-elementor' ),
					'edit_item'     => esc_html__( 'Edit Template', 'talindo-addons-for-elementor' ),
					'not_found'     => esc_html__( 'No templates found.', 'talindo-addons-for-elementor' ),
				),
				'public'          => false,
				'show_ui'         => false,
				'show_in_rest'    => false, // Only Xtra's own REST routes (with per-post capability checks) expose these.
				'capability_type' => 'post',
				'supports'        => array( 'title', 'editor', 'thumbnail', 'custom-fields' ),
				'rewrite'         => false,
			)
		);
	}

	// -------------------------------------------------------------------------
	// Template Sources
	// -------------------------------------------------------------------------

	/**
	 * Load the saved-template classes. They are deliberately NOT registered with Elementor's template manager:
	 * saved templates are only reachable through this plugin's REST routes, which check capabilities per template.
	 */
	public function load_sources(): void {
		require_once XTRA_INC . 'Library/Saver.php';
		require_once XTRA_INC . 'Library/Local_Source.php';
	}

	// -------------------------------------------------------------------------
	// REST API
	// -------------------------------------------------------------------------

	/**
	 * Boot the REST API class.
	 */
	public function register_api(): void {
		require_once XTRA_INC . 'Library/Catalog.php';
		require_once XTRA_INC . 'Library/Api.php';
		Api::instance()->register_routes();
	}

	// -------------------------------------------------------------------------
	// Editor UI
	// -------------------------------------------------------------------------

	/**
	 * Enqueue the library editor script inside the Elementor editor.
	 */
	public function enqueue_editor_ui(): void {
		wp_enqueue_style( 'xtra-library-editor', XTRA_ASSETS . 'dist/css/admin/library-editor.min.css', array(), XTRA_VERSION );
		wp_enqueue_script( 'xtra-library-editor', XTRA_ASSETS . 'dist/js/admin/library-editor.min.js', array( 'elementor-editor' ), XTRA_VERSION, true );
		wp_localize_script( 'xtra-library-editor', 'XtraLibrary', $this->localized_data() );
	}

	// -------------------------------------------------------------------------
	// Admin page (Xtra Addons → Xtra Library)
	// -------------------------------------------------------------------------

	/** @var string|false */
	private $admin_hook = false;

	public function register_admin_page(): void {
		$this->admin_hook = add_submenu_page(
			'xtra-addons-for-elementor',
			esc_html__( 'Xtra Library', 'talindo-addons-for-elementor' ),
			esc_html__( 'Xtra Library', 'talindo-addons-for-elementor' ),
			'edit_pages',
			'xtra-library',
			array( $this, 'render_admin_page' )
		);
	}

	/** Put "Xtra Library" right after "Settings". */
	public function reorder_admin_menu(): void {
		global $submenu;

		$parent = 'xtra-addons-for-elementor';
		if ( empty( $submenu[ $parent ] ) ) {
			return;
		}

		$items = array_values( $submenu[ $parent ] );
		$index = null;
		foreach ( $items as $i => $item ) {
			if ( 'xtra-library' === ( $item[2] ?? '' ) ) {
				$index = $i;
			}
		}
		if ( null === $index || $index <= 1 ) {
			return;
		}

		$library = array_splice( $items, $index, 1 );
		array_splice( $items, 1, 0, $library );
		$submenu[ $parent ] = $items; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- reordering our own submenu.
	}

	public function render_admin_page(): void {
		if ( ! current_user_can( 'edit_pages' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'talindo-addons-for-elementor' ) );
		}

		// The screen-reader heading + wp-header-end marker keep other plugins' admin notices above our layout.
		echo '<div class="wrap"><h1 class="screen-reader-text">' . esc_html__( 'Xtra Library', 'talindo-addons-for-elementor' ) . '</h1><hr class="wp-header-end"><div id="xtra-library-admin"></div><noscript>' . esc_html__( 'Xtra Library needs JavaScript.', 'talindo-addons-for-elementor' ) . '</noscript></div>';
	}

	public function enqueue_admin_ui( string $hook ): void {
		if ( ! $this->admin_hook || $hook !== $this->admin_hook ) {
			return;
		}

		wp_enqueue_style( 'xtra-library-admin', XTRA_ASSETS . 'dist/css/admin/library-admin.min.css', array(), XTRA_VERSION );
		wp_enqueue_script( 'xtra-library-admin', XTRA_ASSETS . 'dist/js/admin/library-admin.min.js', array(), XTRA_VERSION, true );
		wp_localize_script( 'xtra-library-admin', 'XtraLibrary', $this->localized_data() );
	}

	/**
	 * Data shared by the editor and the admin entry.
	 *
	 * @return array
	 */
	private function localized_data(): array {
		return array(
			'restUrl' => rest_url( 'xtra/v1/' ),
			'nonce'   => wp_create_nonce( 'wp_rest' ),
			'canUpload'      => current_user_can( 'upload_files' ),
			'canCreatePages' => current_user_can( 'edit_pages' ),
			'logo'    => '<polygon points="9,3 12,6.5 15,3 21,9 17.5,12 21,15 15,21 12,17.5 9,21 3,15 6.5,12 3,9"/>',
			'i18n'    => array(
				'sections'        => esc_html__( 'Sections', 'talindo-addons-for-elementor' ),
				'pages'           => esc_html__( 'Pages', 'talindo-addons-for-elementor' ),
				'page'            => esc_html__( 'page', 'talindo-addons-for-elementor' ),
				'saved'           => esc_html__( 'Saved', 'talindo-addons-for-elementor' ),
				'all'             => esc_html__( 'All', 'talindo-addons-for-elementor' ),
				'allSections'     => esc_html__( 'All sections', 'talindo-addons-for-elementor' ),
				'allPages'        => esc_html__( 'All pages', 'talindo-addons-for-elementor' ),
				'categories'      => esc_html__( 'Categories', 'talindo-addons-for-elementor' ),
				'kits'            => esc_html__( 'Page designs', 'talindo-addons-for-elementor' ),
				'search'          => esc_html__( 'Search templates…', 'talindo-addons-for-elementor' ),
				'insert'          => esc_html__( 'Insert', 'talindo-addons-for-elementor' ),
				'newPage'         => esc_html__( 'Create page', 'talindo-addons-for-elementor' ),
				'preview'         => esc_html__( 'Preview', 'talindo-addons-for-elementor' ),
				'back'            => esc_html__( 'Back', 'talindo-addons-for-elementor' ),
				'close'           => esc_html__( 'Close', 'talindo-addons-for-elementor' ),
				'templates'       => esc_html__( 'templates', 'talindo-addons-for-elementor' ),
				'mine'            => esc_html__( 'My template', 'talindo-addons-for-elementor' ),
				'matchColors'     => esc_html__( 'Match my site colors', 'talindo-addons-for-elementor' ),
				'importImages'    => esc_html__( 'Import images to Media Library', 'talindo-addons-for-elementor' ),
				'noResults'       => esc_html__( 'No templates found', 'talindo-addons-for-elementor' ),
				'noResultsHint'   => esc_html__( 'Try another category or search term.', 'talindo-addons-for-elementor' ),
				'noSaved'         => esc_html__( 'Nothing saved yet', 'talindo-addons-for-elementor' ),
				'noSavedHint'     => esc_html__( 'Right-click any section and choose “Save to Xtra Library”.', 'talindo-addons-for-elementor' ),
				'loadError'       => esc_html__( 'Could not load the library.', 'talindo-addons-for-elementor' ),
				'tryAgain'        => esc_html__( 'Please reload the page and try again.', 'talindo-addons-for-elementor' ),
				'insertError'     => esc_html__( 'Could not insert this template.', 'talindo-addons-for-elementor' ),
				'pageCreated'     => esc_html__( 'Draft page created — opened in a new tab.', 'talindo-addons-for-elementor' ),
				'adminIntro'      => esc_html__( 'Ready-made sections and full-page designs for Elementor — all free, built with Xtra widgets and motion.', 'talindo-addons-for-elementor' ),
				'adminTip'        => esc_html__( 'Tip: inside the Elementor editor, click the purple “Xtra Library” button next to the folder icon to insert any section or page straight into the page you are editing.', 'talindo-addons-for-elementor' ),
				'browsePages'     => esc_html__( 'Browse page designs', 'talindo-addons-for-elementor' ),
				'browseSections'  => esc_html__( 'Browse sections', 'talindo-addons-for-elementor' ),
				'save'            => esc_html__( 'Save', 'talindo-addons-for-elementor' ),
				'cancel'          => esc_html__( 'Cancel', 'talindo-addons-for-elementor' ),
				'saveTitle'       => esc_html__( 'Save to Xtra Library', 'talindo-addons-for-elementor' ),
				'savedSuccess'    => esc_html__( 'Template saved!', 'talindo-addons-for-elementor' ),
				'savedError'      => esc_html__( 'Save failed. Please try again.', 'talindo-addons-for-elementor' ),
				'namePlaceholder' => esc_html__( 'Template name…', 'talindo-addons-for-elementor' ),
			),
		);
	}

}
