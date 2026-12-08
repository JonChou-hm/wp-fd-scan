<?php
/*
Plugin Name: DBD Fire Fighter
Plugin URI: http://developer.documentbd.com/
Description: After active this plugin a DBD fire fighter will visible at the top left side of your website. 
Author: Md Nurullah Hussain 
Version: 1.0
Author URI: http://www.documentbd.com/
License: GPLv2 or later
*/


function my_image() {
	$image_url = plugins_url( 'ribbon.gif', __FILE__ );
	echo "<img src='{$image_url}' alt='DBD Fire Fiter Working Now' style='position: fixed; top: 10px; left: 0; height:250px; width: 200px;cursor: pointer;' />";
}
add_action( 'wp_footer', 'my_image' );
