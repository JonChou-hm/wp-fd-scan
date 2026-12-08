<?php
/*
 Plugin Name: Hamyar Ticketing System
 Plugin URI: http://www.hamyar.org
 Description: With This simple plugin you manage,send ticket easily with ShortCodes !
 Version: 3.4.1.1
 Author: Hamyar Programming Team
 Author URI: http://hamyar.org
 License: GPL2
 */
//check access
if (!function_exists('is_admin')) {
	header('Status: 403 Forbidden');
	header('HTTP/1.1 403 Forbidden');
	exit();
}
//load language
load_plugin_textdomain('hts', 'wp-content/plugins/hamyar-ticketing-system/lang');
//register install hook
register_activation_hook(__FILE__, 'hamyar_ticket_install');
//include functions
require_once (dirname(__FILE__) . '/include/function.php');
//include pluggable.php
require_once (ABSPATH . "wp-includes/pluggable.php");
//include system file for add-search-answer and close tickets
require_once (dirname(__FILE__) . '/include/system.php');
//include admin panel
require_once dirname(__FILE__) . '/include/admin.php';
//include shortcode
require_once dirname(__FILE__) . '/include/shortcode.php';
?>