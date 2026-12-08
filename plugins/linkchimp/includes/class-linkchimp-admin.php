<?php
/**
 * Admin Class for LinkChimp (Free Version)
 *
 * @package           LinkChimp
 * @subpackage        LinkChimp/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LinkChimp_Admin {

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'admin_init', array( $this, 'handle_form_actions' ) );
		add_action( 'admin_init', array( $this, 'register_plugin_settings' ) );
	}

	public function add_admin_menu() {
		// Main Menu Page with standard working Dashicon
		add_menu_page(
			esc_html__( 'LinkChimp – Dashboard', 'linkchimp' ),
			esc_html__( 'LinkChimp', 'linkchimp' ),
			'manage_options',
			'linkchimp',
			array( $this, 'render_dashboard_page' ),
			'dashicons-admin-links', 
			30
		);

		// Submenu 1: Dashboard
		add_submenu_page(
			'linkchimp',
			esc_html__( 'Dashboard – LinkChimp', 'linkchimp' ),
			esc_html__( 'Dashboard', 'linkchimp' ),
			'manage_options',
			'linkchimp',
			array( $this, 'render_dashboard_page' )
		);

		// Submenu 2: Settings
		add_submenu_page(
			'linkchimp',
			esc_html__( 'Settings – LinkChimp', 'linkchimp' ),
			esc_html__( 'Settings', 'linkchimp' ),
			'manage_options',
			'linkchimp-settings',
			array( $this, 'render_settings_page' )
		);

		// Submenu 3: Upgrade to Pro
		add_submenu_page(
			'linkchimp',
			esc_html__( 'Upgrade to Pro ⚡', 'linkchimp' ),
			'<span style="color:#f59e0b; font-weight:700;">' . esc_html__( 'Upgrade to Pro ⚡', 'linkchimp' ) . '</span>',
			'manage_options',
			'linkchimp-upgrade-pro',
			array( $this, 'render_upgrade_pro_page' )
		);
	}

	public function enqueue_admin_assets( $hook ) {
		if ( strpos( $hook, 'linkchimp' ) === false ) {
			return;
		}

		wp_enqueue_style(
			'linkchimp-admin-css',
			LINKCHIMP_URL . 'assets/css/admin.css',
			array(),
			LINKCHIMP_VERSION
		);

		// Upgrade Pro 
		if ( strpos( $hook, 'linkchimp-upgrade-pro' ) !== false ) {
			wp_enqueue_style(
				'linkchimp-upgrade-pro-css',
				LINKCHIMP_URL . 'assets/css/upgrade-pro.css',
				array(),
				LINKCHIMP_VERSION
			);
		}
	}

	/**
	 * Register Plugin Settings via WP Settings API.
	 */
	public function register_plugin_settings() {
		register_setting( 'linkchimp_settings_group', 'linkchimp_max_links_per_post', array(
			'type'              => 'integer',
			'sanitize_callback' => 'absint',
			'default'           => 3,
		) );

		register_setting( 'linkchimp_settings_group', 'linkchimp_open_new_tab', array(
			'type'              => 'integer',
			'sanitize_callback' => 'absint',
			'default'           => 1,
		) );

		register_setting( 'linkchimp_settings_group', 'linkchimp_default_rel', array(
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_text_field',
			'default'           => 'dofollow',
		) );
	}

	public function handle_form_actions() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Handle Add Keyword
		if ( isset( $_POST['linkchimp_add_keyword_nonce'] ) ) {
			if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['linkchimp_add_keyword_nonce'] ) ), 'linkchimp_add_keyword_action' ) ) {
				wp_die( esc_html__( 'Security check failed.', 'linkchimp' ) );
			}

			if ( ! empty( $_POST['keyword'] ) && ! empty( $_POST['target_url'] ) ) {
				LinkChimp_DB::insert_keyword( array(
					'keyword'      => sanitize_text_field( wp_unslash( $_POST['keyword'] ) ),
					'target_url'   => esc_url_raw( wp_unslash( $_POST['target_url'] ) ),
					'rel_type'     => isset( $_POST['rel_type'] ) ? sanitize_text_field( wp_unslash( $_POST['rel_type'] ) ) : 'dofollow',
					'open_new_tab' => isset( $_POST['open_new_tab'] ) ? 1 : 0,
				) );

				wp_safe_redirect( admin_url( 'admin.php?page=linkchimp&message=added' ) );
				exit;
			}
		}

		// Handle Delete Keyword
		if ( isset( $_GET['action'] ) && 'delete' === $_GET['action'] && isset( $_GET['id'] ) ) {
			$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';

			if ( ! wp_verify_nonce( $nonce, 'linkchimp_delete_keyword_' . absint( $_GET['id'] ) ) ) {
				wp_die( esc_html__( 'Security check failed.', 'linkchimp' ) );
			}

			LinkChimp_DB::delete_keyword( absint( $_GET['id'] ) );
			wp_safe_redirect( admin_url( 'admin.php?page=linkchimp&message=deleted' ) );
			exit;
		}
	}

	public function render_dashboard_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		require_once LINKCHIMP_PATH . 'templates/admin-dashboard.php';
	}

	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		require_once LINKCHIMP_PATH . 'templates/admin-settings.php';
	}

	public function render_upgrade_pro_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		require_once LINKCHIMP_PATH . 'templates/admin-upgrade-pro.php';
	}
}

new LinkChimp_Admin();