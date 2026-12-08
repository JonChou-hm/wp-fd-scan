<?php
if (!defined('ABSPATH')) exit; // Exit if accessed directly

/**
 * Callback function for the main "Direct Payment" page.
 */
function digages_dp_direct_payment_main_page() { 
$digages_page_title = "Dashboard";
    include_once(plugin_dir_path(__FILE__) . '../settings/header.php');
    include_once(plugin_dir_path(__FILE__) . 'report.php');
    
    ?> 
    <?php
    
    include_once(plugin_dir_path(__FILE__) . 'bulkaction.php'); // Process dashboard bulk actions before loading records.
    include_once(plugin_dir_path(__FILE__) . 'sqlcall.php'); //this line adds all the sql/database function
    include_once(plugin_dir_path(__FILE__) . 'desktopview.php'); //this line displays the desktop orders
    include_once(plugin_dir_path(__FILE__) . 'mobileview.php'); //this line displays the desktop orders
    include_once(plugin_dir_path(__FILE__) . 'orderpopup.php'); //this line displays the order popup modal view
    
    echo '</form>';
}
?>
