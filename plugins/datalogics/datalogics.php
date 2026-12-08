<?php
/*
    Plugin Name: Datalogics Ecommerce Delivery - Datalogics
    Plugin URI: https://www.datalogics.co.il
    Description: Datalogics - Ecommerce Delivery Plugin
    Author: datalogics
    Author URI: 
    Text Domain: datalogics
    Domain Path: /languages
    License: GPLv2 or later
    License URI: https://www.gnu.org/licenses/gpl-2.0.html
    Version: 2.6.66
*/

if ( ! defined( 'WPINC' ) ) {
    die;
}


$datalogics_plugin_data = get_file_data(__FILE__, array('Version' => 'Version'));
$token = get_option('datalogics_token', '');
$datalogics_site_url = get_site_url();
define('datalogics_IFRAME',"https://connect.datalogics.co.il/templates/apps/datalogics/datalogics.php?token=$token&site=$datalogics_site_url");
define('datalogics_REST_API',"https://connect.datalogics.co.il/rest");
define('datalogics_PRINT_URL',datalogics_REST_API."/label?token=$token&order_id=");
define('datalogics_ID','0');
define('datalogics_version',$datalogics_plugin_data['Version']);
define('DATALOGICS_COMPANY','');



include_once "table.php";
include_once "data.php";
include_once "actions.php";
include_once "orders.php";
include_once "api.php";
include_once "shipping_class.php";


function datalogics_activate_plugin() {
    //datalogics_register_api_routes();
    //flush_rewrite_rules();
}
register_activation_hook(__FILE__, 'datalogics_activate_plugin');

