<?php

/**
 * The admin-specific functionality of the plugin.
 *
 * @since      1.0.0
 *
 * @package    Driftweb_Emails_Confirmados
 * @subpackage Driftweb_Emails_Confirmados/admin
 */

/**
 * The admin-specific functionality of the plugin.
 *
 * Defines the plugin name, version, and hooks.
 *
 * @package    Drift_HI_Admin
 * @subpackage Drift_HI_Admin/admin
 * @author     DriftWeb Team
 */
class Drift_HI_Admin_Dashboard {

	/**
	 * The ID of this plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      string    $plugin_name    The ID of this plugin.
	 */
	private $plugin_name;

	/**
	 * The version of this plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      string    $version    The current version of this plugin.
	 */
	private $version;

	/**
	 * The name of the plugin options.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      string    $version    The name of the plugin options.
	 */
	private $option_name;

	/**
	 * Initialize the class and set its properties.
	 *
	 * @since    1.0.0
	 * @param      string    $plugin_name       The name of this plugin.
	 * @param      string    $version    The version of this plugin.
	 */
	public function __construct( $plugin_name, $version, $option_name ) {

		$this->plugin_name = $plugin_name;
		$this->version = $version;
		$this->option_name = $option_name;

    }

    /**
	 * Register the stylesheets for the admin area.
	 *
	 * @since    1.0.0
	 */
	public function enqueue_styles() {

		if($this->is_dashboard_page() ) 
			wp_enqueue_style( 'dhi-dashboard-css',  plugins_url( '../css/dhi-dashboard.css', __FILE__ ) );

	}

	/**
	 * Register the JavaScript for the admin area.
	 *
	 * @since    1.0.0
	 */
	public function enqueue_scripts() {

		if( $this->is_dashboard_page() ) 
			wp_enqueue_script( 'dhi-dashboard-js', DRIFT_HI_ROOT_URL . 'admin/js/dhi-dashboard.js',  array(), $this->version, true ); 

	}

    /**
	 * Removes the default desahboard metaboxes
	 *
	 * @since    1.0.0
	 */
    public function dashboard_explode_metaboxes() {

        remove_meta_box( 'dashboard_right_now', 'dashboard', 'normal' );
        remove_meta_box( 'dashboard_recent_comments', 'dashboard', 'normal' );
        remove_meta_box( 'dashboard_incoming_links', 'dashboard', 'normal' );
        remove_meta_box( 'dashboard_plugins', 'dashboard', 'normal' );
        remove_meta_box( 'dashboard_activity', 'dashboard', 'normal' );
        remove_meta_box( 'dashboard_quick_press', 'dashboard', 'side' );
        remove_meta_box( 'dashboard_recent_drafts', 'dashboard', 'side' );
        remove_meta_box( 'dashboard_primary', 'dashboard', 'side' );
        remove_meta_box( 'dashboard_secondary', 'dashboard', 'side' );

    }

    
    /**
	 * Check if is dashboard page
	 *
	 * @since    1.0.0
     * @return bool 
	 */
    private function is_dashboard_page() {
        $tela = get_current_screen();   
        if ($tela->id === 'dashboard') {
            return true;
        }
        return false;
    }
    
    /**
	 * Adds custom dashboard 
	 *
	 * @since    1.0.0
	 */
    function custom_dashboard_widgets() {
		global $wp_meta_boxes;
		
        
        wp_add_dashboard_widget(
            'custom_dhi_widget', 
            'Theme Support', 
            [$this, 'custom_dashboard_page']
        );
    }
    
    /**
	 * Creates HTMl for dashboard page
	 *
	 * @since    1.0.0
	 */
    public function custom_dashboard_page() {

        include_once DRIFT_HI_ADMIN_PATH . 'partials/drift-hi-dashboard-display.php' ;

    }

    /**
	 * Enable/Disable warnings display
	 *
	 * @since    1.0.0
	 */
    public function admin_only_warnings() {
        if( is_admin() && $this->get_plugin_option('admin_hide_notices', false) ) {
          echo '<style>
                    .warning, .error, .notice-warning, .updated, .notice-info{display:none !important;}
                </style>';
        }
    }
	   
	function get_plugin_option($name, $default) {
		$option = get_option( $this->option_name );
		return isset( $option[$name] ) ? $option[$name] : $default;
	}
        

}
