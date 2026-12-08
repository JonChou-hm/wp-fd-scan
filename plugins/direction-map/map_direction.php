<?php
/*
Contributors: softy.5454
Plugin Name: Map Direction 
Plugin URI: http://www.creativedev.in
Description: plugin for get google map direction from source to destination value.
Version: 1.2
Author: Bhumi Shah
Author URI: http://www.creativedev.in
*/
wp_register_style('mapStyle',plugins_url('map.css',__FILE__));
wp_enqueue_style('mapStyle');
wp_register_script('mapjs','http://maps.googleapis.com/maps/api/js?sensor=false');
wp_enqueue_script('mapjs');
/*wp_register_script('mapScript',plugins_url('map.js',__FILE__));
wp_enqueue_script('mapScript');*/
include "map.php";
 
function map_direction($atts,$content=null)
{
			$data = '<div id="mapentry">
					Start : <input type="text" id="start" value="">  End : <input type="text" id="end" value="">
					<input type="button" value="Submit" onclick="calcRoute();"> 
					</div>';
    				$data.='<div id="map_canvas" style="width:'.get_option('dm_width').'px;height:'.get_option('dm_height').'px"></div>';
			return $data;
}
add_shortcode('map-data','map_direction');

function map_direction_admin() {
	include('map_direction_admin.php');
}
function map_direction_admin_actions() {
	add_options_page("Direction Map", "Direction Map", 'manage_options', "Map-Direction", "map_direction_admin");
}
add_action('admin_menu', 'map_direction_admin_actions');
?>