<?php
/*
Plugin Name: Disable Add New Plugins
Plugin URI: http://www.nikunjsoni.co.in/
Description: This plugin will disable the functionalities of add new plugins and file editing in your WordPress admin panel. It will also give security to file being edited from the backend.
Version: 1.7
Author: Nikunj Soni
Author URI: http://www.nikunjsoni.co.in/
Text Domain: Disable-Add-New-Plugins
*/


if ( ! defined( 'ABSPATH' ) ){
	exit; // Exit if accessed this file directly
} 

if( !defined('DISALLOW_FILE_MODS') ){
	define( 'DISALLOW_FILE_MODS', true );
}

?>