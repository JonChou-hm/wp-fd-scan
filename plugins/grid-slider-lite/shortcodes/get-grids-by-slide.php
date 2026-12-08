<?php 
//if( !defined( 'ABSPATH') ) { exit(); }

function cyt_get_grids_by_slide( $slider_id, $grid ){ 
	
	$var = get_post_meta($slider_id, 'grid_itens', true);
	$grid_layout = $var [$grid]['property']['grid_layout'];
	
	switch ($grid_layout) {
	 case 1:
        echo cyt_grid_layout_01( $slider_id, $grid );
        break;
	 default:
       echo cyt_grid_layout_01( $slider_id, $grid );
		
	}

}
	
?>
