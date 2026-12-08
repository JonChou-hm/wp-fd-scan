<?php
/*
Plugin Name: Softgarden Job List
Description: Display the job listings from your <a href="http://softgarden.de">softgarden</a> recruiting account on your Wordpress site.
Version: 1.1
Author: Softgarden
Author URI: http://softgarden.de
Plugin URI: http://dev.softgarden.de/plugins/wordpress-plugin
*/

/*
    Define constants
 */
define('SOFTGARDEN_JOBLIST_DIR', plugin_dir_path(__FILE__));
define('SOFTGARDEN_JOBLIST_URL', plugin_dir_url(__FILE__));

/*
    Load files
 */
function softgarden_joblist_load(){
    if(is_admin()) {//load admin files only in admin
        require_once(SOFTGARDEN_JOBLIST_DIR.'includes/admin.php');
    }
    require_once(SOFTGARDEN_JOBLIST_DIR.'includes/core.php');
    //require_once(SOFTGARDEN_JOBLIST_DIR.'includes/jobad.php');
}

softgarden_joblist_load();

register_activation_hook(__FILE__, 'sg_joblist_activation');
register_deactivation_hook(__FILE__, 'sg_joblist_deactivation');

function sg_joblist_activation() {
    
    //register uninstaller
    register_uninstall_hook(__FILE__, 'sg_joblist_uninstall');
    
}

function sg_joblist_deactivation() {    
	// actions to perform once on plugin deactivation

        wp_clear_scheduled_hook( 'sg_joblist_refresh');
        
}

register_activation_hook(__FILE__, 'sg_joblist_activation');


function sg_joblist_uninstall(){
            
        delete_option( 'sg_plugin_config' );
        delete_option( 'sg_board_display_settings' );
        delete_option( 'sg_joblist_info' );
        
    //actions to perform once on plugin uninstall go here	    
}


        
        function full_job_ad_page() {
            global $wpdb; // this is how you get access to the database

            // do what ever you want with the ability to access WordPress functions.
            // Here is an example including a file:
            
            include( plugin_dir_path( __FILE__ )  . 'includes/jobad.php' );
        
            die(); // this is required to return a proper result
        }
        
        add_action('wp_ajax_full_job_ad_page', 'full_job_ad_page');
        add_action('wp_ajax_nopriv_full_job_ad_page', 'full_job_ad_page');
        


?>