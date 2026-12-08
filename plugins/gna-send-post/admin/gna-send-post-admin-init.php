<?php
/* 
 * Inits the admin dashboard side of things.
 * Main admin file which loads all settings panels and sets up admin menus. 
 */
if (!class_exists('GNA_SendPost_Admin_Init')) {
	class GNA_SendPost_Admin_Init {
		var $main_menu_page;
		var $settings_menu;

		public function __construct() {
			$this->admin_includes();
			add_action('admin_menu', array(&$this, 'create_admin_menus'));

			if ( isset($_GET['page']) && (strpos($_GET['page'], GNA_SEND_POST_MENU_SLUG_PREFIX ) !== false) ) {
				add_action('admin_print_scripts', array(&$this, 'admin_menu_page_scripts'));
				add_action('admin_print_styles', array(&$this, 'admin_menu_page_styles'));
			}
		}

		public function admin_menu_page_scripts() {
			wp_enqueue_script('jquery');
			wp_enqueue_script('postbox');
			wp_enqueue_script('dashboard');
			wp_enqueue_script('thickbox');
			wp_enqueue_script('gna-sp-script', GNA_SEND_POST_URL. '/assets/js/gna-send-post.js', array(), GNA_SEND_POST_VERSION);
		}

		function admin_menu_page_styles() {
			wp_enqueue_style('dashboard');
			wp_enqueue_style('thickbox');
			wp_enqueue_style('global');
			wp_enqueue_style('wp-admin');
			wp_enqueue_style('gna-send-post-admin-css', GNA_SEND_POST_URL. '/assets/css/gna-send-post.css');
		}

		public function admin_includes() {
			include_once('gna-send-post-admin-menu.php');
		}

		public function create_admin_menus() {
			$this->main_menu_page = add_menu_page( __('GNA Send Post', 'gna-send-post'), __('GNA Send Post', 'gna-send-post'), 'manage_options', 'gna-sp-settings-menu', array(&$this, 'handle_settings_menu_rendering'), GNA_SEND_POST_URL . '/assets/images/gna_20x20.png' );

			add_submenu_page('gna-sp-settings-menu', __('Settings', 'gna-send-post'),  __('Settings', 'gna-send-post'), 'manage_options', 'gna-sp-settings-menu', array(&$this, 'handle_settings_menu_rendering'));

			add_action( 'admin_init', array(&$this, 'register_gna_send_post_settings') );
		}

		public function register_gna_send_post_settings() {
			register_setting( 'gna-send-post-setting-group', 'g_send_post_configs' );
		}

		public function handle_settings_menu_rendering() {
			include_once('gna-send-post-admin-settings-menu.php');
			$this->settings_menu = new GNA_SendPost_Settings_Menu();
		}
	}
}
