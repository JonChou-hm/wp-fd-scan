<?php
if (!defined('ABSPATH')) exit; // Exit if accessed directly

/**
 * Callback function for the main "Direct Payment" page.
 */

    include_once(plugin_dir_path(__FILE__) . 'view-sql.php'); //this line adds all the sql/database function
    include_once(plugin_dir_path(__FILE__) . 'desktopview.php'); //this line displays the desktop orders
    //include_once(plugin_dir_path(__FILE__) . 'mobileview.php'); //this line displays the desktop orders 
    //include_once(plugin_dir_path(__FILE__) . 'orderpopup.php'); //this line displays the order popup modal view
    
    echo '</form>';
?>