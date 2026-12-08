<?php 
if( !defined( 'ABSPATH') ) { exit(); }
function cyt_activate_grid_sliders($sliders){ 		
		foreach($sliders as $item){
			$var = get_post_meta($item, 'grid_settings', true); // get settings for the grid
			$a1 = $var;
			$a2 = array( 'slider_status' => 'slider_status_activated' );
			$grid_settings = array_replace($a1,$a2);			
			update_post_meta( $item, 'grid_settings', $grid_settings );				
		}		
}