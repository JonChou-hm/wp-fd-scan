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
class Drift_HI_Admin {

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
	 * @param      string    $version    		The version of this plugin.
	 * @param      string    $option_name    	The name of the plugin options.
	 */
	public function __construct( $plugin_name, $version,  $option_name) {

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

		wp_enqueue_style( 'roboto-font', '//fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap' ); 

		wp_enqueue_style( 'dhi-general-css', DRIFT_HI_ROOT_URL . 'admin/css/dhi-general.css' ); 
		wp_enqueue_style( 'dhi-notices-css', DRIFT_HI_ROOT_URL . 'admin/css/dhi-notices.css' ); 

		
	}

	/**
	 * Register the stylesheets for the admin login area.
	 *
	 * @since    1.0.0
	 */
	public function enqueue_Login_styles() {

		wp_enqueue_style( 'roboto-font', '//fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap' ); 

		wp_enqueue_style( 'dhi-login-css', DRIFT_HI_ROOT_URL . 'admin/css/dhi-login.css' ); 

	}

	/**
	 * Register the JavaScript for the admin area.
	 *
	 * @since    1.0.0
	 */
	public function enqueue_scripts() {

		wp_enqueue_script( 'dhi-general-js', plugins_url( 'js/dhi-general.js', __FILE__ ) , array(), $this->version, true ); 
		wp_enqueue_script( 'dhi-notices-js', DRIFT_HI_ROOT_URL . 'admin/js/dhi-notices.js', array(), $this->version, false );
		
		wp_localize_script( 'dhi-general-js', 'DHI',  array(                
				'resourcesURL' => DRIFT_HI_ROOT_URL . 'admin',
				'ajaxUrl' => admin_url('admin-ajax.php')            
			)
		);
		
	}

	/**
	 * Register the JavaScript for the admin login area.
	 *
	 * @since    1.0.0
	 */
	public function enqueue_login_scripts() {

		wp_enqueue_script( 'dhi-login-js',  DRIFT_HI_ROOT_URL . 'admin/js/dhi-login.js' ); 
		
	}

	public function login_logo_url() {
		return "#";
	}

	public function login_header_text($headertext) {
		$headertext = esc_html__( 'Entrar', 'drift-hi' );
		return $headertext;	
	}

	/**
	 * Register a sub menu page.
	 *
	 * @since    1.0.0
	 */
	public function register_menu_pages() {

		/**
		 * 
		 * Adds a custom button 'View Site' for the lateral menu
		 * 
		 */
		$view_site_title = apply_filters("dhi_menu_view_site_title", __("Ver site", 'drift-hi'));
		add_menu_page( 
			"Ver site - Drift", 
			$view_site_title, 
			'read', 
			'ver-site-menu', 
			null, 
			'dashicons-admin-site', 
			1 
		);

		/**
		 * 
		 * Adds a custom button 'Logout' for the lateral menu
		 * 
		 */
		$logout_title = apply_filters("dhi_menu_logout_title", __("Sair", 'drift-hi'));
		add_menu_page( 
			"Sair - Drift", 
			$logout_title, 
			'read', 
			'sair-dhi', 
			null, 
			'dashicons-migrate', 
			1000
		);

    	// Faz o Ver site abrir em nova aba o home do site
		global $menu;
		$menu[1][2] = get_home_url();
		$menu[1000][2] = wp_logout_url();
	
	}


	/**
	 * Add the class 'drift-hi' to the body tag
	 *
	 * @since    1.0.0
	 */
    function add_dhi_body_class($classes) {
	
		return $classes .= ' drift-hi ';

	}

	/**
	 * Add a title for the menu.
	 *
	 * @since    1.0.0
	 */
    function add_menu_title() {
		
		echo '<div class="titulo-menu">' . $this->get_plugin_option('admin_menu_title', 'Drift Web') . '</div>';

	}

	

	
	/**
	 * Changes the login appearance.
	 *
	 * @since    1.0.0
	 */
	function change_login_layout() {
		echo '<div id="dft-form-login">' .
				'<div id="lateral-cliente-container">' . 
					'<div class="logo-cliente">' .
					'</div>' .
				'</div>';
	}

	/**
	 * Changes the login appearance.
	 *
	 * @since    1.0.0
	 */
	function add_login_styles() {
		//muda a url do BG no container do cliente
		?>
			<style>
				#lateral-cliente-container { <?php
					$bgLogin = $this->get_plugin_option("login_background_logo", DRIFT_HI_ROOT_URL . 'admin/images/logo-clean.png');
					$bgColor = $this->get_plugin_option("login_background_color", '#000');
					$checagem = substr($bgLogin, 0, 4);
						
					if ( $checagem === 'http' ) { ?>
						background: url("<?= $bgLogin ?>");
						background-position: center;
						background-repeat: no-repeat;
						background-color: <?= $bgColor ?>;
						<?php
					} else { ?>
						background: <?= $bgLogin ?>;
						background-color: <?= $bgColor ?>;
					<?php
					}
					?>
				}
			</style>
		<?php
	
	}

	/**
	 * Changes the login appearance.
	 *
	 * @since    1.0.0
	 */
	function add_login_copywrite() {

		echo '</div><div class="padrao-drift">Desenvolvido por Drift Web &#xae;</div>';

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

}
