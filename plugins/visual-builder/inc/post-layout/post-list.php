<?php
/*****************************************************************************************************************************************************
																Post List Glider Start
 *////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if( ! function_exists( 'vb_post_count' ) ) {
function vb_post_count(){
 	global $post_data;
	$count=0;
	$layout=vb_empty($post_data,'layout','top');
 
	if($layout=='glider_start'){
		$count=vb_post_glider_start_count();
			
 	}else if($layout=='glider_top'){
		$count=vb_post_glider_top_count();
 				
	}else if($layout=='glider_end'){
		$count=vb_post_glider_end_count();
	
	}else if($layout=='glider_center'){
		$count=vb_post_glider_center_count();
		
	}else if($layout=='glider_top_start'){
		$count=vb_post_glider_top_start_count();
 		
	}else if($layout=='glider_top_end'){
		$count=vb_post_glider_top_end_count();
 		
	}else if($layout=='glider_center_start'){
		$count=vb_post_glider_center_start_count();
 		
	} else if($layout=='glider_center_end'){
		$count=vb_post_glider_center_end_count();
 		
	} else if($layout=='glider_center_top'){ 
 		$count=vb_post_glider_center_top_count();
	} 	
	 
	return $count;
}
}

/*****************************************************************************************************************************************************
																Post List Glider Start
 *////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if( ! function_exists( 'vb_post_layout' ) ) {
function vb_post_layout($count=0){
 	global $post_data;
 	$layout=vb_empty($post_data,'layout','top');
	$carousel=vb_empty($post_data,'carousel');
	if(!empty($carousel)){
		vb_post_layout_carousel($count);
			
	}else if($layout=='start'){
		vb_post_module_start();
			
	}else if($layout=='top'){
		vb_post_module_top();
			
	}else if($layout=='end'){
		vb_post_module_end();
			
	}else if($layout=='center'){			
		vb_post_module_center();
			
	}elseif($layout=='glider_start'){
		vb_post_glider_start($count);
			
 	}else if($layout=='glider_top'){
		vb_post_glider_top($count);
 				
	}else if($layout=='glider_end'){
		vb_post_glider_end($count);
	
	}else if($layout=='glider_center'){
		vb_post_glider_center($count);
		
	}else if($layout=='glider_top_start'){
		vb_post_glider_top_start($count);
 		
	}else if($layout=='glider_top_end'){
		vb_post_glider_top_end($count);
 		
	}else if($layout=='glider_center_start'){
		vb_post_glider_center_start($count);
 		
	} else if($layout=='glider_center_end'){
		vb_post_glider_center_end($count);
 		
	} else if($layout=='glider_center_top'){ 
 		vb_post_glider_center_top($count);
	} 	
}
}
/*****************************************************************************************************************************************************
																Post List Glider Start
 *////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if( ! function_exists( 'vb_post_after' ) ) {
function vb_post_after($count=0){
 	global $post_data;
 	$layout=vb_empty($post_data,'layout','top');
 	$carousel=vb_empty($post_data,'carousel');
 
	if(!empty($carousel)){
		$count=vb_post_carousel_after($count);
 		
	}elseif($layout=='glider_top_start'){
		$count=vb_post_glider_top_start_after($count);
 		
	}else if($layout=='glider_top_end'){
		$count=vb_post_glider_top_end_after($count);
 		
	}else if($layout=='glider_center_start'){
		$count=vb_post_glider_center_start_after($count);
 		
	} else if($layout=='glider_center_end'){
		$count=vb_post_glider_center_end_after($count);
 		
	}
	 
	return $count;
}
}