<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}
/**
 * Callback function for the "About" submenu page.
 */
function digages_dp_direct_payment_about_page() {

$digages_page_title = "Help Center";
include_once(plugin_dir_path(__FILE__) . 'settings/header.php');
echo '<div class="wrap">';
include_once(plugin_dir_path(__FILE__) . 'about1.php');
include_once(plugin_dir_path(__FILE__) . 'fetch.php'); 
echo '</div>';

}


        // Check if plugin is installed
        function digages_aplwoo_is_plugin_installed($plugin_path) {
            if (empty($plugin_path)) {
                return false;
            }
        
            // Get all installed plugins
            $all_plugins = get_plugins();
            
            // Check if the exact plugin path exists in the list of installed plugins
            return array_key_exists($plugin_path, $all_plugins);
        }

        
?>