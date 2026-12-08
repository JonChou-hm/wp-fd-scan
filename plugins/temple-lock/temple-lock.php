<?php

/**
 * Plugin Name:       Temple
 * Plugin URI:        https://temple.fans
 * Description:       Temple allows creators to lock content so that it can only be accessed by holders of their NFTs or social tokens.
 * Version:           1.2.0
 * Author:         	  Temple
 * Author URI:        https://temple.fans/
 */

use Inc\Base\Activate;
use Inc\Base\Deactivate;


defined('WPINC') or die();

// Useful constants
define('TEMPLE_API_URL', 'https://core.temple.fans/api');
define('TEMPLE_WEB_URL', 'https://temple.fans/');

if (file_exists(dirname(__FILE__) . '/vendor/autoload.php')) {
	require_once dirname(__FILE__) . '/vendor/autoload.php';
}

if (class_exists('Inc\\Init')) {
	Inc\Init::register_services();
}
