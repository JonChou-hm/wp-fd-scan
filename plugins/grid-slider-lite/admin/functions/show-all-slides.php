<?php 
if( !defined( 'ABSPATH') ) { exit(); }
function cyt_show_all_slides(){ 
$type = get_option('gridslider_layout_type', 'list'); 
	if($type == 'grid'){		
		echo cyt_show_slides_types_grid($type);
	} else {		
		echo cyt_show_slides_types_list($type);
	}
}