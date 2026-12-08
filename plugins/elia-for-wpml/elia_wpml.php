<?php
/*
Plugin Name: Elia for WPML
Plugin URI: https://elia.eus
Description: A plugin to enable Elia translation service in WPML.
Version: 1.2
Author: Elhuyar
Author URI: https://elhuyar.eus
License: GPL2
*/
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly      
//if ( ! defined( 'ABSPATH' ) ) define('ABSPATH', dirname(__FILE__) . '/');


// Includes
include 'includes/elia_wpml-includes.php';
include 'includes/elia_wpml-options.php';

if (defined('ICL_SITEPRESS_VERSION')) {
    // WPML is active, proceed with WPML-specific logic.
} else {
    add_action('admin_notices', function () {
        echo '<div class="notice notice-warning"><p>' .
             __('WPML plugina ez dago instalatuta edo aktibatuta. Gogoratu Elia erabiltzeko ezibestekoa dela WPML aktibatuta eta instalatuta izatea.', 'elia-wpml') .
             '</p></div>';
    });
}

?>