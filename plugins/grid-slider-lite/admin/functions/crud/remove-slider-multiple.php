<?php 
if( !defined( 'ABSPATH') ) { exit(); }
function cyt_remove_slider_multiple($sliders){ 	
		foreach($sliders as $item){
			wp_delete_post($item);			
		}
}