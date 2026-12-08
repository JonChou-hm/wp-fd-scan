<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly      
function ELIA_load_scripts()
{
    wp_enqueue_style('rv-style', plugin_dir_url(__FILE__) . 'css/elia_wpml.css');
}

add_action('wp_enqueue_scripts', 'ELIA_load_scripts');