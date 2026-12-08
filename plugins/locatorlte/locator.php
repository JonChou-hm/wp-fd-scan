<?php

/*
	Plugin Name: LocatorLTE - Premium Store Locator
	Plugin URI: www.themegeek.io
	Description: Easiest and Fastest Map plugin ever
	Version: 1.3
	Author: themegeekio
	Author URI: themegeek.io
*/

if ( !function_exists( 'add_action' ) ) {
    echo 'Hi there!  I\'m just a plugin, not much I can do when called directly.';
    exit;
}



$pluginUrl = ( realpath( dirname( __FILE__ ) ) );
$vendorPath = '/vendor/flowpress/particles';
$appPath = '/app';



require_once("app/Init/LocatorInit.php");

add_action('init', function(){
    new LocatorInit();
});