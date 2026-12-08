<?php 
if( !defined( 'ABSPATH') ) { exit(); }
function cyt_modify_status_slider_grid_key($modify_key, $modify_status, $edit_slider){ 
		
		if($modify_status != 'disabled'){ $status = 'disabled'; } else { $status = 'activated'; }
		$array = get_post_meta($edit_slider, 'grid_itens', true);		
		foreach ($array as $index => $data) {
			if ( $index == $modify_key ) {				
				$array [$index]['property']['grid_status'] = $status;
			}
		}		
		$grid_property_new = array_values($array);
		update_post_meta( $edit_slider, 'grid_itens', $grid_property_new );			
		
		
									
}