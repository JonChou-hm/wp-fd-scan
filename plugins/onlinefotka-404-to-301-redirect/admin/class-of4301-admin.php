<?php
defined( 'ABSPATH' ) || exit;

class OF4301_Admin {

	private static ?OF4301_Admin $instance = null;

	public static function instance(): OF4301_Admin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		require_once OF4301_PATH . 'admin/class-of4301-admin-dashboard.php';
		require_once OF4301_PATH . 'admin/class-of4301-admin-logs.php';
		require_once OF4301_PATH . 'admin/class-of4301-admin-redirects.php';
		require_once OF4301_PATH . 'admin/class-of4301-admin-settings.php';
		require_once OF4301_PATH . 'admin/class-of4301-admin-gsc.php';
		require_once OF4301_PATH . 'includes/class-of4301-ajax.php';

		OF4301_Ajax::init();

		add_action( 'admin_menu',             [ $this, 'register_menu' ] );
		add_action( 'admin_enqueue_scripts',  [ $this, 'enqueue_assets' ] );
		add_action( 'plugin_action_links_' . OF4301_BASENAME, [ $this, 'action_links' ] );
		add_action( 'wp_dashboard_setup',    [ $this, 'register_dashboard_widget' ] );
	}

	public function register_menu(): void {
		add_menu_page(
			__( '404 to 301 Redirect', 'onlinefotka-404-to-301-redirect' ),
			__( '404 to 301', 'onlinefotka-404-to-301-redirect' ),
			'manage_options',
			'of4301',
			[ OF4301_Admin_Dashboard::class, 'render' ],
			'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor"><path d="M10 2a8 8 0 100 16A8 8 0 0010 2zm1 11H9V9h2v4zm0-6H9V5h2v2z"/></svg>' ),
			58
		);
		add_submenu_page(
			'of4301',
			__( 'Dashboard', 'onlinefotka-404-to-301-redirect' ),
			__( 'Dashboard', 'onlinefotka-404-to-301-redirect' ),
			'manage_options',
			'of4301',
			[ OF4301_Admin_Dashboard::class, 'render' ]
		);
		add_submenu_page(
			'of4301',
			__( 'Error Logs', 'onlinefotka-404-to-301-redirect' ),
			__( 'Error Logs', 'onlinefotka-404-to-301-redirect' ),
			'manage_options',
			'of4301-logs',
			[ OF4301_Admin_Logs::class, 'render' ]
		);
		add_submenu_page(
			'of4301',
			__( 'Redirect Rules', 'onlinefotka-404-to-301-redirect' ),
			__( 'Redirect Rules', 'onlinefotka-404-to-301-redirect' ),
			'manage_options',
			'of4301-redirects',
			[ OF4301_Admin_Redirects::class, 'render' ]
		);
		add_submenu_page(
			'of4301',
			__( 'Settings', 'onlinefotka-404-to-301-redirect' ),
			__( 'Settings', 'onlinefotka-404-to-301-redirect' ),
			'manage_options',
			'of4301-settings',
			[ OF4301_Admin_Settings::class, 'render' ]
		);
		add_submenu_page(
			'of4301',
			__( 'Search Console', 'onlinefotka-404-to-301-redirect' ),
			__( 'Search Console', 'onlinefotka-404-to-301-redirect' ),
			'manage_options',
			'of4301-gsc',
			[ OF4301_Admin_GSC::class, 'render' ]
		);
	}

	public function enqueue_assets( string $hook ): void {
		$page     = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$our_pages = [ 'of4301', 'of4301-logs', 'of4301-redirects', 'of4301-settings', 'of4301-gsc' ];
		if ( ! in_array( $page, $our_pages, true ) ) {
			return;
		}
		wp_enqueue_style(
			'of4301-admin',
			OF4301_URL . 'assets/css/admin.css',
			[],
			(string) filemtime( OF4301_PATH . 'assets/css/admin.css' )
		);
		// Chart.js loaded locally (only on dashboard).
		if ( $page === 'of4301' ) {
			wp_enqueue_script(
				'of4301-chartjs',
				OF4301_URL . 'assets/js/chart.min.js',
				[],
				(string) filemtime( OF4301_PATH . 'assets/js/chart.min.js' ),
				true
			);
		}

		wp_enqueue_script(
			'of4301-lucide',
			OF4301_URL . 'assets/js/lucide.min.js',
			[],
			(string) filemtime( OF4301_PATH . 'assets/js/lucide.min.js' ),
			true
		);
		wp_enqueue_script(
			'of4301-admin',
			OF4301_URL . 'assets/js/admin.js',
			[ 'jquery', 'of4301-lucide' ],
			(string) filemtime( OF4301_PATH . 'assets/js/admin.js' ),
			true
		);
		wp_localize_script( 'of4301-admin', 'OF4301', [
			'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
			'nonce'     => wp_create_nonce( 'of4301_nonce' ),
			'strings'   => [
				'confirm_delete'      => __( 'Are you sure you want to delete this?', 'onlinefotka-404-to-301-redirect' ),
				'confirm_clear'       => __( 'Clear ALL logs? This cannot be undone.', 'onlinefotka-404-to-301-redirect' ),
				'saved'               => __( 'Saved!', 'onlinefotka-404-to-301-redirect' ),
				'deleted'             => __( 'Deleted!', 'onlinefotka-404-to-301-redirect' ),
				'error'               => __( 'Something went wrong. Please try again.', 'onlinefotka-404-to-301-redirect' ),
				'source_required'     => __( 'Source URL is required.', 'onlinefotka-404-to-301-redirect' ),
				'dest_required'       => __( 'Destination URL is required.', 'onlinefotka-404-to-301-redirect' ),
				'import_success'      => __( 'Import completed!', 'onlinefotka-404-to-301-redirect' ),
			],
		] );
	}

	public function action_links( array $links ): array {
		$custom = [
			'<a href="' . esc_url( admin_url( 'admin.php?page=of4301' ) ) . '">' . __( 'Dashboard', 'onlinefotka-404-to-301-redirect' ) . '</a>',
			'<a href="' . esc_url( admin_url( 'admin.php?page=of4301-settings' ) ) . '">' . __( 'Settings', 'onlinefotka-404-to-301-redirect' ) . '</a>',
			'<a href="https://www.paypal.com/donate?business=info%40onlinefotka.sk&currency_code=EUR" target="_blank" rel="noopener noreferrer">&#9749; Buy me a coffee</a>',
		];
		return array_merge( $custom, $links );
	}

	public function register_dashboard_widget(): void {
		wp_add_dashboard_widget(
			'of4301_widget',
			__( '404 Errors Overview', 'onlinefotka-404-to-301-redirect' ),
			[ OF4301_Admin_Dashboard::class, 'render_widget' ]
		);
	}
}
