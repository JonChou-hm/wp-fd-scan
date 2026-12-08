<?php 
if( !defined( 'ABSPATH') ) { exit(); }
function cyt_remove_slider_grid_key($remove_id, $edit_slider){ 
		
		$array = get_post_meta($edit_slider, 'grid_itens', true);		
		foreach ($array as $index => $data) {
			if ( $index == $remove_id ) {
				unset($array[$index]);
			}
		}
		$grid_property_new = array_values($array);
		update_post_meta( $edit_slider, 'grid_itens', $grid_property_new );			
		
}