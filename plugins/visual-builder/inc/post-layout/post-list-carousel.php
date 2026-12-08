<?php

/***************************************************************************************************************************************************** 
																Post List Glider Top end After
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////

if( ! function_exists( 'vb_post_layout_carousel' ) ) {
function vb_post_layout_carousel($count=0){
	global $post_data;
	$row= vb_empty($post_data,'row');	
	$layout= vb_empty($post_data,'layout');	

	if(($row==='2' && $count % 2 == 1 ) || ($row==='3' && $count % 3 == 1)){
		echo'<div class="vb-item">';
	}
	
	if($layout=='start'){
		vb_post_module_start();
			
	}else if($layout=='top'){
		vb_post_module_top();
			
	}else if($layout=='end'){
		vb_post_module_end();
			
	}else if($layout=='center'){			
		vb_post_module_center();
	}
	
 
	if(($row==='2' && $count % 2 == 0 ) || ($row==='3' && $count % 3 == 0)){
		echo'</div>';
	}
}
}

if( ! function_exists( 'vb_post_layout_carousel_after' ) ) {
function vb_post_carousel_after($count=0){
	global $post_data;

	$row= vb_empty($post_data,'row');	

  	if(($row==='2' && $count % 2 == 1 ) || ($row==='3' && $count % 3 == 2 )){
		echo'<div class="vb-item"></div>';
		echo'</div>';
	}elseif($row==='3' &&   $count % 3 == 1){
		echo'<div class="vb-item"></div>';
		echo'<div class="vb-item"></div>';
 		echo'</div>';
 	}	
}
}
 