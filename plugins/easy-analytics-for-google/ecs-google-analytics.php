<?php
/**
 * @package Easy Analytics for WordPress
 * @version 1.1
 */
/*
/*
  Plugin Name: 		Easy Analytics for WordPress
  Plugin URI: 		https://easycodesamples.com
  Description: 		This is a simple plugin to integrate your Google Analytics code directly to the header section. It is a very lightweight plugin which makes easy to add your Google Analytics Tracking Code to your WordPress site.
  Version: 			1.1
  Author: 			Austin Walker
  License:          GPL-2.0+
  License URI:      http://www.gnu.org/licenses/gpl-2.0.txt
*/

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

class EAFW_Easy_Analytics_Admin{

	// Constructor
    function __construct() {
		add_action( 'admin_menu', array( $this, 'eafw_add_menu' ));
		add_action( 'wp_head', array( $this, 'eafw_add_analytics_code') );
		register_activation_hook( __FILE__, array( $this, 'eafw_install' ) );
        register_deactivation_hook( __FILE__, array( $this, 'eafw_uninstall' ) );
    }

    /*
	 * Actions perform at loading of admin menu
	 */
    function eafw_add_menu() {

        add_menu_page( 'Easy Analytics', 'Easy Analytics', 'manage_options', 'ecs-settings', array(
                          __CLASS__,
                         'eafw_page_file_path'
                        ), '','11');

        add_submenu_page( 'ecs-settings', 'Easy Analytics' . ' Settings', '<b style="color:#f9845b">Settings</b>', 'manage_options', 'ecs-settings', array(
						  __CLASS__,
						 'eafw_page_file_path'
						));
    }
	/*
     * Actions perform on loading of menu pages
     */
    static function eafw_page_file_path() {
      
        $screen = get_current_screen();

        if ( strpos( $screen->base, 'ecs-settings' ) !== false ) {
            include( dirname(__FILE__) . '/includes/ecs-settings.php' );
        } 
        

    }
       
			 
	public function eafw_add_analytics_code() {
		$tracking_id = get_option( 'access_code');
		?>
			<script async src="https://www.googletagmanager.com/gtag/js?id=<?php echo esc_attr($tracking_id); ?>"></script>
			<script>
				window.dataLayer = window.dataLayer || [];
				function gtag(){dataLayer.push(arguments);}
				gtag('js', new Date());
				gtag('config', '<?php echo esc_attr($tracking_id); ?>');
			</script>
		<?php
	}

    /*
     * Actions perform on activation of plugin
     */
    function eafw_install() {



    }

    /*
     * Actions perform on de-activation of plugin
     */
    function eafw_uninstall() {



    }
	public function eafw_save_analytics_data( $access_code ) {
		$access_code = sanitize_text_field($access_code);
        update_option( 'access_code', $access_code );
        return true;
    }
}

new EAFW_Easy_Analytics_Admin();
?>