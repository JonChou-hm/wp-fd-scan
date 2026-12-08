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
class Drift_HI_Admin_Options {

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

        if(isset($_GET['page']) && $_GET['page'] == 'drift-hi-menu'){

            wp_enqueue_media();
			wp_enqueue_style( 'wp-color-picker' );
			wp_enqueue_style( 'dhi-options-css', plugins_url( '../css/dhi-options.css', __FILE__ ) );

        }

	}

	/**
	 * Register the JavaScript for the admin area.
	 *
	 * @since    1.0.0
	 */
	public function enqueue_scripts() {

        if(isset($_GET['page']) && $_GET['page'] == 'drift-hi-menu'){
            
            wp_enqueue_script( 'wp-color-picker-alpha',  plugins_url( '../js/vendor/wp-color-picker-alpha.min.js', __FILE__ ), array( 'wp-color-picker' ) ); 
            wp_enqueue_script( 'dhi-options-js',  plugins_url( '../js/dhi-options.js', __FILE__ ) );
			wp_localize_script('dhi-options-js', 'ajaxinfo', array( 'ajaxurl' => admin_url('admin-ajax.php') ) );
			
        }

    }

    public function register_options_page() {
        add_menu_page(
			__("Drift HI", 'drift-hi'),
			__("Drift HI", 'drift-hi'), 
			'manage_options',
			'drift-hi-menu', 
			[$this, 'localize_theme_options_page']
		);
    }

    /**
	 * Get the PHP file with HTML content to menu page.
	 *
	 * @since    1.0.0
	 */
    function localize_theme_options_page() {

		include_once DRIFT_HI_ADMIN_PATH . 'partials/drift-hi-options-display.php';
		
    }
    
    function save_options_async() {
        $status = 200;
        $response = '';

        if( isset( $_POST['action'] )  && $_POST['action'] == 'save_options_async' ) {
            try {

				$this->save_plugin_option( 'login_background_color', sanitize_text_field( $_POST['login_background_color'] ) );
				$this->save_plugin_option( 'login_background_logo', sanitize_text_field( $_POST['login_background_logo'] ) );
				$this->save_plugin_option( 'admin_hide_notices', sanitize_text_field( $_POST['admin_hide_notices'] ) );
				$this->save_plugin_option( 'admin_menu_title', sanitize_text_field( $_POST['admin_menu_title'] ) );

                $response = array(
                    'status'    => 'success',
                    'message'   => __("Os dados foram atualizados com sucesso!", "drift-hi")
                );
                $status = 200;

            } catch(Exception $e) {
                $response = array(
                    'status'    => 'server_error',
                    'message'   => $e->getMessage()
                );
                $status = 500;
            }
        } else {
            $response = 400;
            $response = array(
                'status'    => 'client_error',
                'message'   => 'error in the request'
            );
		}
		
		http_response_code( $status );
		echo json_encode( $response );
		wp_die();
	}
	
	
	/**
	 * 
	 * Get a specific setting of the plugin
	 * 
	 * @param string $name The name of the settings
	 * @param any $default The default value
	 */
	public function get_plugin_option($name, $default) {

		$option = get_option( $this->option_name );
		return isset( $option[$name] ) ? $option[$name] : $default;

	}

	
	/**
	 * 
	 * Get a specific setting of the plugin
	 * 
	 * @param string $name The name of the settings
	 * @param any $default The default value
	 */
	public function save_plugin_option($name, $value ) {

		$option = get_option( $this->option_name );
		if( empty($option) )
			$option = array();
		$option[ $name ] = $value;
		return update_option( $this->option_name , $option );

	}


    
}
