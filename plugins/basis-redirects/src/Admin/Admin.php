<?php
namespace BasisRedirects\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


use function add_action;
use function add_menu_page;
use function add_submenu_page;
use function wp_enqueue_style;
use function plugin_dir_url;
use function wp_enqueue_script;
use function wp_localize_script;
use function admin_url;
use function wp_create_nonce;

use function current_user_can;
use function wp_die;
use function plugin_dir_path;
use function get_current_screen;


use BasisRedirects\Admin\Controllers\RedirectsController;
use BasisRedirects\Admin\Controllers\ImportExportController;
use BasisRedirects\Admin\Controllers\LinkScannerController;

class Admin {

	const CAPABILITY = 'manage_options';
	const MENU_SLUG  = 'basis-redirects';

	private RedirectsController $redirectsController;
	private ImportExportController $importExportController;
	private LinkScannerController $linkScannerController;

	public function __construct() {
		$this->redirectsController    = new RedirectsController();
		$this->importExportController = new ImportExportController();
		$this->linkScannerController  = new LinkScannerController();
	}

	public function register(): void {
		\add_action( 'admin_menu', array( $this, 'register_menus' ) );
		\add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		$this->redirectsController->register();
		$this->importExportController->register();
		$this->linkScannerController->register();
		\add_action( 'load-toplevel_page_' . self::MENU_SLUG, array( $this, 'add_help_tabs' ) );
	}

	public function register_menus(): void {
		\add_menu_page(
			\__( 'Basis Redirects', 'basis-redirects' ),
			\__( 'Redirects', 'basis-redirects' ),
			self::CAPABILITY,
			self::MENU_SLUG,
			array( $this, 'render_redirects_page' ),
			'dashicons-randomize',
			80
		);

		\add_submenu_page(
			self::MENU_SLUG,
			\__( 'Redirects', 'basis-redirects' ),
			\__( 'Redirects', 'basis-redirects' ),
			self::CAPABILITY,
			self::MENU_SLUG,
			array( $this, 'render_redirects_page' )
		);

		\add_submenu_page(
			self::MENU_SLUG,
			\__( 'Import / Export', 'basis-redirects' ),
			\__( 'Import / Export', 'basis-redirects' ),
			self::CAPABILITY,
			'basis-redirects-import-export',
			array( $this, 'render_import_export_page' )
		);

		\add_submenu_page(
			self::MENU_SLUG,
			\__( 'Logs', 'basis-redirects' ),
			\__( 'Logs', 'basis-redirects' ),
			self::CAPABILITY,
			'basis-redirects-logs',
			array( $this, 'render_logs_page' )
		);

		\add_submenu_page(
			self::MENU_SLUG,
			\__( 'Analytics', 'basis-redirects' ),
			\__( 'Analytics', 'basis-redirects' ),
			self::CAPABILITY,
			'basis-redirects-analytics',
			array( $this, 'render_analytics_page' )
		);

		\add_submenu_page(
			self::MENU_SLUG,
			\__( 'Settings', 'basis-redirects' ),
			\__( 'Settings', 'basis-redirects' ),
			self::CAPABILITY,
			'basis-redirects-settings',
			array( $this, 'render_settings_page' )
		);

		\add_submenu_page(
			self::MENU_SLUG,
			\__( 'Link Scanner', 'basis-redirects' ),
			\__( 'Link Scanner', 'basis-redirects' ),
			self::CAPABILITY,
			'basis-redirects-link-scanner',
			array( $this, 'render_link_scanner_page' )
		);
	}

	public function enqueue_assets( $hook ): void {
		if ( strpos( $hook, self::MENU_SLUG ) === false ) {
			return;
		}
		\wp_enqueue_style( 'basis-redirects-admin', \plugin_dir_url( BASIS_REDIRECTS_FILE ) . 'assets/css/admin.css', array(), BASIS_REDIRECTS_VERSION );
		\wp_enqueue_script( 'basis-redirects-admin', \plugin_dir_url( BASIS_REDIRECTS_FILE ) . 'assets/js/admin.js', array( 'jquery' ), BASIS_REDIRECTS_VERSION, true );
		\wp_localize_script(
			'basis-redirects-admin',
			'BasisRedirects',
			array(
				'ajaxUrl' => \admin_url( 'admin-ajax.php' ),
				'nonce'   => \wp_create_nonce( 'basis_redirects_ajax' ),
				'i18n'    => array(
					'confirmDelete' => \__( 'Are you sure you want to delete this redirect?', 'basis-redirects' ),
					'enabledYes'    => \__( 'Yes', 'basis-redirects' ),
					'enabledNo'     => \__( 'No', 'basis-redirects' ),
					'enable'        => \__( 'Enable', 'basis-redirects' ),
					'disable'       => \__( 'Disable', 'basis-redirects' ),
					'deleted'       => \__( 'Redirect deleted.', 'basis-redirects' ),
					'updated'       => \__( 'Redirect updated.', 'basis-redirects' ),
					'updateFailed'  => \__( 'Update failed. Please try again.', 'basis-redirects' ),
					'requestFailed' => \__( 'Request failed. Please check your connection.', 'basis-redirects' ),
					'confirmTitle'  => \__( 'Please Confirm', 'basis-redirects' ),
					'ok'            => \__( 'OK', 'basis-redirects' ),
					'cancel'        => \__( 'Cancel', 'basis-redirects' ),
				),
			)
		);
	}

	public function render_redirects_page(): void {
		if ( ! \current_user_can( self::CAPABILITY ) ) {
			\wp_die( \esc_html__( 'You do not have sufficient permissions to access this page.', 'basis-redirects' ) );
		}
		$this->redirectsController->render();
	}

	public function render_import_export_page(): void {
		if ( ! \current_user_can( self::CAPABILITY ) ) {
			\wp_die( \esc_html__( 'You do not have sufficient permissions to access this page.', 'basis-redirects' ) );
		}
		include \plugin_dir_path( BASIS_REDIRECTS_FILE ) . 'views/admin/import-export.php';
	}

	public function render_link_scanner_page(): void {
		if ( ! \current_user_can( self::CAPABILITY ) ) {
			\wp_die( \esc_html__( 'You do not have sufficient permissions to access this page.', 'basis-redirects' ) );
		}
		include \plugin_dir_path( BASIS_REDIRECTS_FILE ) . 'views/admin/link-scanner.php';
	}

	public function render_logs_page(): void {
		if ( ! \current_user_can( self::CAPABILITY ) ) {
			\wp_die( \esc_html__( 'You do not have sufficient permissions to access this page.', 'basis-redirects' ) );
		}
		include \plugin_dir_path( BASIS_REDIRECTS_FILE ) . 'views/admin/logs.php';
	}

	public function render_analytics_page(): void {
		if ( ! \current_user_can( self::CAPABILITY ) ) {
			\wp_die( \esc_html__( 'You do not have sufficient permissions to access this page.', 'basis-redirects' ) );
		}
		include \plugin_dir_path( BASIS_REDIRECTS_FILE ) . 'views/admin/analytics.php';
	}

	public function render_settings_page(): void {
		if ( ! \current_user_can( self::CAPABILITY ) ) {
			\wp_die( \esc_html__( 'You do not have sufficient permissions to access this page.', 'basis-redirects' ) );
		}
		include \plugin_dir_path( BASIS_REDIRECTS_FILE ) . 'views/admin/settings.php';
	}

	public function add_help_tabs(): void {
		$screen = \get_current_screen();
		if ( ! $screen || $screen->id !== 'toplevel_page_' . self::MENU_SLUG ) {
			return;
		}
		$screen->add_help_tab(
			array(
				'id'      => 'basis-redirects-overview',
				'title'   => \__( 'Overview', 'basis-redirects' ),
				'content' => '<p>' . \esc_html__( 'Manage URL redirects. Create rules, set status codes, prioritize, and test changes.', 'basis-redirects' ) . '</p>',
			)
		);
		$screen->add_help_tab(
			array(
				'id'      => 'basis-redirects-wildcards',
				'title'   => \__( 'Wildcards', 'basis-redirects' ),
				'content' => '<p>' . \esc_html__( 'Wildcard match supports * as a placeholder for any characters, e.g., /blog/* matches /blog/2020/post. Use $1, $2 in Target to reuse captures.', 'basis-redirects' ) . '</p>',
			)
		);
		$screen->add_help_tab(
			array(
				'id'      => 'basis-redirects-regex',
				'title'   => \__( 'Regex', 'basis-redirects' ),
				'content' => '<p>' . \esc_html__( 'Regex match uses PHP patterns with delimiters, e.g., /old-(.*)/i. Capturing groups $1, $2 can be used in the Target.', 'basis-redirects' ) . '</p>',
			)
		);
		$screen->set_help_sidebar(
			'<p><strong>' . \esc_html__( 'Tips', 'basis-redirects' ) . '</strong></p>' .
			'<p>' . \esc_html__( '301 for permanent moves; 302/307 for temporary.', 'basis-redirects' ) . '</p>' .
			'<p>' . \esc_html__( 'Lower priority value wins when multiple rules match.', 'basis-redirects' ) . '</p>'
		);
	}
}
