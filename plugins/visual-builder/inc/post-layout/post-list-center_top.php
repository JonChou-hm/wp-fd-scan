<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/***************************************************************************************************************************************************** 
																Glider Center Top Class
 *//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_glider_center_top_class' ) ) {
function vb_glider_center_top_class($data=''){
	
 	$glider_center_top =vb_empty($data,'glider_center_top','center_top_1');
  	$glider_class='vb-flex vb-flex-tab vb-flex-mob ';
	
	$class='';

	if($glider_center_top=='center_top_2'){
 		$class ='vb-grid_2 vb-grid_2-tab vb-grid_2-mob';
 
	}  elseif($glider_center_top=='center_top_3'){
 		$class =' vb-grid_3 vb-grid_3-tab vb-grid_2-mob vb-ju-cu-center-mob ';
 
	}elseif($glider_center_top=='center_top_4'){
 		$class ='  vb-grid_4 vb-grid_2-tab vb-grid_2-mob ';
 
	} elseif($glider_center_top=='center_top_5'){
 		$class =' vb-grid_5 vb-grid_3-tab vb-grid_2-mob  vb-ju-cu-center-tab  vb-ju-cu-center-mob ';
 
	}  elseif($glider_center_top=='center_top_6'){
 		$class =' vb-grid_6 vb-grid_3-tab vb-grid_2-mob vb-ju-cu-center-mob';
 
	}  elseif($glider_center_top=='center_top_7'){
 		$glider_class ='vb-glider vb-flex-tab vb-flex-mob';
 		$class ='vb-grid_3 vb-grid_2-tab vb-grid_2-mob';
 
	}  elseif($glider_center_top=='center_top_8'){
 		$glider_class ='vb-glider vb-flex-tab vb-flex-mob';
 		$class ='vb-grid_4 vb-grid_2-tab vb-grid_2-mob';
 
	} elseif($glider_center_top=='center_top_9'){
 		$glider_class ='vb-glider vb-flex-tab vb-flex-mob';
 		$class ='vb-grid_4 vb-grid_2-tab vb-grid_2-mob';
 
	}  elseif($glider_center_top=='center_top_10'){
 		$class =' vb-grid_3 vb-grid_3-tab vb-grid_2-mob vb-ju-cu-center-mob ';
 
	}elseif($glider_center_top=='center_top_11'){
 		$class ='  vb-grid_4 vb-grid_2-tab vb-grid_2-mob ';
 
	} elseif($glider_center_top=='center_top_12'){
 		$class =' vb-grid_5 vb-grid_3-tab vb-grid_2-mob  vb-ju-cu-center-tab  vb-ju-cu-center-mob ';
	
	}elseif($glider_center_top=='center_top_13'){
 		$class ='  vb-grid_4 vb-grid_2-tab vb-grid_2-mob ';
 
	} elseif($glider_center_top=='center_top_14'){
 		$class =' vb-grid_5 vb-grid_3-tab vb-grid_2-mob  vb-ju-cu-center-tab  vb-ju-cu-center-mob ';
		
	} elseif($glider_center_top=='center_top_15'){
		
 		$glider_class ='vb-glider vb-glider-tab vb-flex-mob';
 		$class =' vb-grid_2 vb-grid_2-tab vb-grid_2-mob ';
		
	} elseif($glider_center_top=='center_top_16'){
		
 		$glider_class ='vb-glider vb-glider-tab vb-flex-mob';
 		$class =' vb-grid_3 vb-grid_2-tab vb-grid_2-mob ';
	} elseif($glider_center_top=='center_top_17'){
		
 		$glider_class ='vb-glider vb-glider-tab vb-flex-mob';
 		$class =' vb-grid_3 vb-grid_2-tab vb-grid_2-mob ';
	}  elseif($glider_center_top=='center_top_18'){
		
 		$glider_class ='vb-glider vb-flex-tab vb-flex-mob';
 		$class =' vb-grid_4 vb-grid_2-tab vb-grid_2-mob ';
	}
	$class.=' '.$glider_class.' vb-bw-none ';

	return $class;
}
}
 
/***************************************************************************************************************************************************** 
																Post List Glider Center Top
 *//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_glider_center_top_count' ) ) {
function vb_post_glider_center_top_count(){
 	global $post_data;
	
	$count=0;
	$ajaxcount=0;
	$ppp_count=0;
 	$glider_center_top=vb_empty($post_data,'glider_center_top','center_top_1');
	

	if( $glider_center_top ==='center_top_1' ){
 		$ajaxcount=3; 
		
	}elseif( $glider_center_top ==='center_top_2'){
 		$ajaxcount=3;
		
	}elseif($glider_center_top ==='center_top_3' ){
 		$ajaxcount=4;
		
	}elseif($glider_center_top ==='center_top_4' ){
 		$ajaxcount=5;

	}elseif($glider_center_top ==='center_top_5' ){
 		$ajaxcount=6;
				
	}elseif($glider_center_top ==='center_top_6' ){
 		$ajaxcount=7;
			 
	} elseif( $glider_center_top ==='center_top_7'){
 		$ajaxcount=6;
		
	} elseif( $glider_center_top ==='center_top_8'){
 		$ajaxcount=8;
		$ppp_count=-1;

	} elseif( $glider_center_top ==='center_top_9' ){
 		$ajaxcount=9;
		$ppp_count=-1;
	
	}elseif( $glider_center_top ==='center_top_10'){
 		$ajaxcount=5;
		$ppp_count=1;

	}elseif($glider_center_top ==='center_top_11'){
 		$ajaxcount=6;
		$ppp_count=-2;


	}elseif($glider_center_top ==='center_top_12' ){
 		$ajaxcount=7;
		$ppp_count=-2;
	
	}elseif( $glider_center_top ==='center_top_13'){
 		$ajaxcount=7;
		$ppp_count=1; 
		
	}elseif($glider_center_top ==='center_top_14'){
 		$ajaxcount=8;
		$ppp_count=-3;
		
	}elseif( $glider_center_top ==='center_top_15'){
 		$ajaxcount=5;
		$ppp_count=1;
		
	}elseif($glider_center_top ==='center_top_16' ){
 		$ajaxcount=8;
		$ppp_count=1;
		
	}elseif( $glider_center_top ==='center_top_17'  ){
 		$ajaxcount=8;
		$ppp_count=1;
		
	} elseif( $glider_center_top ==='center_top_18'  ){
 		$ajaxcount=7;
		$ppp_count=1;
	
	} 
	if(!empty(filter_input(INPUT_POST, 'ajaxcount', FILTER_VALIDATE_BOOLEAN))){
		$count=$ajaxcount;
		if(!empty($ppp_count)){
		$post_data['posts_per_page']=(int) vb_empty($post_data,'posts_per_page',6) + $ppp_count;
		}
	} 	
	return $count;
}
}
/***************************************************************************************************************************************************** 
																Post List Glider Center Top
 *//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_glider_center_top' ) ) {
function vb_post_glider_center_top($count=0){
 	global $post_data;
 	$glider_center_top=vb_empty($post_data,'glider_center_top','center_top_1');

	if( $glider_center_top ==='center_top_1' ){
		vb_post_gilder_center_top_1($count);
				
	}elseif( $glider_center_top ==='center_top_2'){
		vb_post_gilder_center_top_2($count); 
			 
	}elseif($glider_center_top ==='center_top_3' ){
		vb_post_gilder_center_top_3($count); 
			
	}elseif($glider_center_top ==='center_top_4' ){
		vb_post_gilder_center_top_4($count); 
	 
	}elseif($glider_center_top ==='center_top_5' ){
		vb_post_gilder_center_top_5($count); 
					
	}elseif($glider_center_top ==='center_top_6' ){
		vb_post_gilder_center_top_6($count); 
				 
	} elseif( $glider_center_top ==='center_top_7'){
		vb_post_gilder_center_top_7($count);
			
	} elseif( $glider_center_top ==='center_top_8'){
		vb_post_gilder_center_top_8($count);
	
	} elseif( $glider_center_top ==='center_top_9' ){
		vb_post_gilder_center_top_9($count);
	
	}elseif( $glider_center_top ==='center_top_10'){
		vb_post_gilder_center_top_10($count);
	
	}elseif($glider_center_top ==='center_top_11'){
		vb_post_gilder_center_top_11($count);
	
	}elseif($glider_center_top ==='center_top_12' ){
		vb_post_gilder_center_top_12($count);
		
	}elseif( $glider_center_top ==='center_top_13'){
		vb_post_gilder_center_top_13($count);
	
			  
	}elseif($glider_center_top ==='center_top_14'){
		vb_post_gilder_center_top_14($count);
		
	}elseif( $glider_center_top ==='center_top_15'){
		vb_post_gilder_center_top_15($count);
			
	}elseif($glider_center_top ==='center_top_16' ){
		vb_post_gilder_center_top_16($count);
		
	}elseif( $glider_center_top ==='center_top_17'  ){
		vb_post_gilder_center_top_17($count);
		
	} elseif( $glider_center_top ==='center_top_18'  ){
		vb_post_gilder_center_top_18($count);
		
	} 
 
 
}
}
/*****************************************************************************************************************************************************
																Post List Center Top 1
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_gilder_center_top_1' ) ) {
function vb_post_gilder_center_top_1($count=0){
	
	if($count==1){
			
		vb_post_module_center();
		 
 	}else{
			
		$post_class='';
		if ($count >= 3) {
			$post_class.=' vb-bw-bl-st vb-bw-bl-st-tab vb-bw-bl-st-mob ';
		} 
			
		vb_post_module_top([
			'class' 				=> 'vb-second'.$post_class,
			'image_second'			=> true,
			'image_size_second'		=> true,
			'excerpt_second'		=> true,
			'post_meta_second'		=> true,
			'read_more_second'		=> true,
			'ratio_second'			=> true,
 		]); 
 			
 	}
		
}
}
/*****************************************************************************************************************************************************
																Post List Center Top 2
 *//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_gilder_center_top_2' ) ) {
function vb_post_gilder_center_top_2($count=0){


	if($count==1){
			
		vb_post_module_center(['class' 		=>'vb-grid_1 vb-grid_1-tab vb-grid_1-mob']);
		 
 	}else{
			
			$post_class='';
			if ($count >= 4) {
				$post_class.=' vb-bw-bl-st vb-bw-bl-st-tab vb-bw-bl-st-mob ';
			} 
 			if ($count % 2 == 1) {
				$post_class.=' vb-bw-in-st vb-bw-in-st-tab vb-bw-in-st-mob ';
			} 
			vb_post_module_top([
				'class' 				=> 'vb-second'.$post_class,
				'image_second'			=> true,
				'image_size_second'		=> true,
				'excerpt_second'		=> true,
				'post_meta_second'		=> true,
				'read_more_second'		=> true,
 			]); 
			
	}

}
}
/***************************************************************************************************************************************************** 
																Post List Center Top 3
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_gilder_center_top_3' ) ) {
function vb_post_gilder_center_top_3($count=0){
	
	if($count==1){
			
		vb_post_module_center(['class' =>'vb-grid_1 vb-grid_1-tab vb-grid_1-mob']);
		 
	}else{ 
		$post_class='';
		if ($count >= 5) {
			$post_class.=' vb-bw-bl-st vb-bw-bl-st-tab ';
		} 
		if ($count >= 4) {
			$post_class.=' vb-bw-bl-st-mob ';
		} 
 		if ($count % 3 == 1 || $count % 3 == 0) {
			$post_class.=' vb-bw-in-st vb-bw-in-st-tab ';
		} 
		if ($count % 2 == 1) {
			$post_class.=' vb-bw-in-st-mob ';
		} 
		vb_post_module_top([
			'class' 				=> 'vb-second'.$post_class,
			'image_second'			=> true,
			'image_size_second'		=> true,
			'excerpt_second'		=> true,
			'post_meta_second'		=> true,
			'read_more_second'		=> true,
 		]); 
			
	}
		
}
}
/***************************************************************************************************************************************************** 
																Post List Center Top 4
 *//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_gilder_center_top_4' ) ) {
function vb_post_gilder_center_top_4($count=0){
 	
	if($count==1){
			
		vb_post_module_center(['class' =>'vb-grid_1 vb-grid_1-tab vb-grid_1-mob']);
		 
	}else{
			
		$post_class='';
		if ($count >= 6) {
			$post_class.=' vb-bw-bl-st ';
		} 
 		if ($count >= 4) {
			$post_class.=' vb-bw-bl-st-tab vb-bw-bl-st-mob ';
		} 
 		if ($count % 4 == 1 || $count % 4 == 0 || $count % 4 == 3) {
			$post_class.=' vb-bw-in-st ';
		} 
 		if ($count % 2 == 1) {
			$post_class.=' vb-bw-in-st-tab vb-bw-in-st-mob ';
		}  
			
		vb_post_module_top([
			'class' 				=> 'vb-second'.$post_class,
			'image_second'			=> true,
			'image_size_second'		=> true,
			'excerpt_second'		=> true,
			'post_meta_second'		=> true,
			'read_more_second'		=> true,
 		]); 
	}			
}
}
/*****************************************************************************************************************************************************
																Post List Center Top 5
 *//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_gilder_center_top_5' ) ) {
function vb_post_gilder_center_top_5($count=0){
	
	if($count==1){
			
		vb_post_module_center(['class' =>'vb-grid_1 vb-grid_1-tab vb-grid_1-mob']);
		 
 	} else {
			
		$post_class='';
		if ($count >= 7) {
			$post_class.=' vb-bw-bl-st ';
		} 
			 
		if ($count >= 5) {
			$post_class.=' vb-bw-bl-st-tab ';
		}  
		if ($count >= 4) {
			$post_class.=' vb-bw-bl-st-mob ';
		}  
		if ($count % 5 == 1 || $count % 5 == 0 || $count % 5 == 3 || $count % 5 == 4) {
			$post_class.=' vb-bw-in-st ';
		} 
		if ($count % 3 == 1 || $count % 3 == 0) {
			$post_class.=' vb-bw-in-st-tab ';
		} 
 		if ($count % 2 == 1) {
			$post_class.=' vb-bw-in-st-mob ';
		}  
			
		vb_post_module_top([
			'class' 				=> 'vb-second'.$post_class,
			'image_second'			=> true,
			'image_size_second'		=> true,
			'excerpt_second'		=> true,
			'post_meta_second'		=> true,
			'read_more_second'		=> true,
 		]); 
			
	}
	
}
}
/*****************************************************************************************************************************************************
																Post List Center Top 6
 *//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_gilder_center_top_6' ) ) {
function vb_post_gilder_center_top_6($count=0){


	if($count==1){
	
			 vb_post_module_center(['class' =>'vb-grid_1 vb-grid_1-tab vb-grid_1-mob']);
		 
 	}else{
		$post_class='';
		if ($count >= 8) {
			$post_class.=' vb-bw-bl-st ';
		} 
			 
		if ($count >= 5) {
			$post_class.=' vb-bw-bl-st-tab ';
		}  
		if ($count >= 4) {
			$post_class.=' vb-bw-bl-st-mob ';
		}  
			  
		if ($count % 6 == 1 || $count % 6 == 0 || $count % 6 == 3 || $count % 6 == 4 || $count % 6 == 5) {
			$post_class.=' vb-bw-in-st ';
		} 
		if ($count % 3 == 1 || $count % 3 == 0) {
			$post_class.=' vb-bw-in-st-tab ';
		} 
			
		if ($count % 2 == 1) {
			$post_class.=' vb-bw-in-st-mob ';
		}  
		vb_post_module_top([
			'class' 				=> 'vb-second'.$post_class,
			'image_second'			=> true,
			'image_size_second'		=> true,
			'excerpt_second'		=> true,
			'post_meta_second'		=> true,
			'read_more_second'		=> true,
 		]); 
			
	}
		
}
}
/***************************************************************************************************************************************************** 
																Post List Center Top 7
 *//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_gilder_center_top_7' ) ) {
function vb_post_gilder_center_top_7($count=0){
 
  	if($count==1){
			
		vb_post_module_center(['class'   =>'vb-module-full-height-desktop 
			 								 vb-col-start-1 vb-col-end-3 vb-row-start-1 vb-row-end-3 
											 vb-grid_1-tab vb-grid_1-mob']);
		 
 	}else{
			
		$post_class='';
		if ($count >= 6 || $count==3) {
			$post_class.=' vb-bw-bl-st ';
		} 
		if ($count >= 4) {
			$post_class.=' vb-bw-bl-st-tab vb-bw-bl-st-mob ';
		} 		
				 
		if ($count > 3 && ($count % 3 == 2 || $count % 3 == 0)) {
			$post_class.=' vb-bw-in-st vb-bw-in-st-tab ';
		} 
		if ($count % 2 == 1) {
			$post_class.=' vb-bw-in-st-tab vb-bw-in-st-mob ';
		} 	
		vb_post_module_top([
			'class' 				=> 'vb-second'.$post_class,
			'image_second'			=> true,
			'image_size_second'		=> true,
			'excerpt_second'		=> true,
			'post_meta_second'		=> true,
			'read_more_second'		=> true,
		]); 
			
	}	
		
}
}
/***************************************************************************************************************************************************** 
																Post List Center Top 8
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_gilder_center_top_8' ) ) {
function vb_post_gilder_center_top_8($count=0){


	if($count==1){
		 vb_post_module_center(['class'   =>'vb-module-full-height-desktop 
			 								 vb-col-start-1 vb-col-end-3 vb-row-start-1 vb-row-end-3 
											 vb-grid_1-tab vb-grid_1-mob']);
		 
 	}else{
			
		$post_class='';
		if ($count >= 4 && $count !== 7 &&  $count !== 6 ) {
			$post_class.=' vb-bw-bl-st  ';
		}  
		if ($count >= 4 ) {
			$post_class.=' vb-bw-bl-st-tab vb-bw-bl-st-mob ';
		}  
		if ($count == 3 || $count  == 5) {
			$post_class.=' vb-bw-in-st vb-bw-bl-st-mob ';
		} 
			
		if ($count > 6 && ($count % 4 == 1 || $count % 4 == 0 || $count % 4 == 3) ) {
			$post_class.=' vb-bw-in-st ';
		} 
		if ($count % 2 == 1) {
			$post_class.=' vb-bw-in-st-tab vb-bw-in-st-mob ';
		} 	
		vb_post_module_top([
			'class' 				=> 'vb-second'.$post_class,
			'image_second'			=> true,
			'image_size_second'		=> true,
			'excerpt_second'		=> true,
			'post_meta_second'		=> true,
			'read_more_second'		=> true,
 		]); 
			
	}	
		
}
}
/***************************************************************************************************************************************************** 
																Post List Center Top 9
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_gilder_center_top_9' ) ) {
function vb_post_gilder_center_top_9($count=0){

	if($count==1){
			
		vb_post_module_center(['class'       =>'vb-module-full-height-desktop 
			 									vb-col-start-2 vb-col-end-4
			 									vb-row-start-1 vb-row-end-3
												vb-grid_1-tab vb-grid_1-mob']);
		 
 	}else{
			
		$post_class='';
		if ($count == 5 || $count == 4  ) {
			$post_class.=' vb-bw-bl-st ';
		}
		if ($count > 5 && $count !== 7 &&  $count !== 8 ) {
			 $post_class.=' vb-bw-bl-st ';
		} 
		if ($count >= 4 ) {
			 $post_class.=' vb-bw-bl-st-tab vb-bw-bl-st-mob ';
		} 
 		if ($count > 6 && ($count % 4 == 1 || $count % 4 == 0 || $count % 4 == 3) ) {
			$post_class.=' vb-bw-in-st ';
		} 
		if ($count % 2 == 1) {
			$post_class.=' vb-bw-in-st-tab vb-bw-in-st-mob ';
		} 	
		vb_post_module_top([
			'class' 				=> 'vb-second'.$post_class,
			'image_second'			=> true,
			'image_size_second'		=> true,
			'excerpt_second'		=> true,
			'post_meta_second'		=> true,
			'read_more_second'		=> true,
 		]); 
 
  	}
	
}
}
/***************************************************************************************************************************************************** 
																Post List Center Top 10
 *//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_gilder_center_top_10' ) ) {
function vb_post_gilder_center_top_10($count=0){

	if($count==1 || $count==2){
			
 		vb_post_module_center(['class' =>'vb-grid_2 vb-grid_2-tab vb-grid_1-mob']);
			
  	}else{
			
		$post_class='';		 
		if ($count > 3 && ($count % 3 == 1 || $count % 3 == 2 ) ) {
			$post_class.=' vb-bw-in-st vb-bw-in-st-tab ';
		} 
		if ($count >= 6 ) {
			 $post_class.=' vb-bw-bl-st vb-bw-bl-st-tab ';
		} 
		if ($count >= 5 ) {
			 $post_class.=' vb-bw-bl-st-mob ';
		} 
		if ($count % 2 == 0) {
			$post_class.='  vb-bw-in-st-mob ';
		} 	
			
		vb_post_module_top([
			'class' 				=> 'vb-second'.$post_class,
			'image_second'			=> true,
			'image_size_second'		=> true,
			'excerpt_second'		=> true,
			'post_meta_second'		=> true,
			'read_more_second'		=> true,
 		]); 
			
	}
		
}
}
/***************************************************************************************************************************************************** 
																Post List Center Top 11
 *//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_gilder_center_top_11' ) ) {
function vb_post_gilder_center_top_11(){
	
	if($count==1 || $count==2){
						
	 	vb_post_module_center(['class' =>'vb-grid_2 vb-grid_2-tab vb-grid_1-mob']);
		 
 	}else{
		$post_class='';		 
		if ( $count % 4 == 1 || $count % 4 == 2 || $count % 4 == 0  ) {
			$post_class.=' vb-bw-in-st ';
		} 
		if ($count >= 7 ) {
			 $post_class.=' vb-bw-bl-st ';
		} 
		if ($count >= 5 ) {
			 $post_class.=' vb-bw-bl-st-tab vb-bw-bl-st-mob ';
		} 			
		if ($count % 2 == 0) {
			$post_class.=' vb-bw-in-st-tab vb-bw-in-st-mob ';
		} 	
		vb_post_module_top([
			'class' 				=> 'vb-second'.$post_class,
			'image_second'			=> true,
			'image_size_second'		=> true,
			'excerpt_second'		=> true,
			'post_meta_second'		=> true,
			'read_more_second'		=> true,
 		]); 
			
	}
}
}
/***************************************************************************************************************************************************** 
																Post List Center Top 12
 *//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_gilder_center_top_12' ) ) {
function vb_post_gilder_center_top_12($count=0){

 	
	if($count==1 || $count==2){
			
		vb_post_module_center(['class'       =>'vb-grid_2 vb-grid_2-tab vb-grid_1-mob']);
		 
 	}else{
			$post_class='';		 
		if ( $count % 5 == 0 || $count % 5 == 1 || $count % 5 == 2 || $count % 5 == 4  ) {
			$post_class.=' vb-bw-in-st ';
		} 
		if ($count % 3 == 1 || $count % 3 == 2  ) {
			$post_class.=' vb-bw-in-st-tab ';
		} 
		if ($count % 2 == 0) {
			$post_class.=' vb-bw-in-st-mob ';
		} 
		if ($count >= 8 ) {
			 $post_class.=' vb-bw-bl-st ';
		}
		if ($count >= 6 ) {
			 $post_class.=' vb-bw-bl-st-tab ';
		} 
		if ($count >= 6 ) {
			 $post_class.=' vb-bw-bl-st-tab ';
		} 
		if ($count >= 5 ) {
			 $post_class.=' vb-bw-bl-st-mob ';
		} 
			
				
		vb_post_module_top([
			'class' 				=> 'vb-second'.$post_class,
			'image_second'			=> true,
			'image_size_second'		=> true,
			'excerpt_second'		=> true,
			'post_meta_second'		=> true,
			'read_more_second'		=> true,
 		]); 
			
	}
		
}
}
/*****************************************************************************************************************************************************
																Post List Center Top 13
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_gilder_center_top_13' ) ) {
function vb_post_gilder_center_top_13($count=0){

	if($count==1 || $count==2 || $count==3){
			
		vb_post_module_center(['class'       =>'vb-grid_3 vb-grid_3-tab vb-grid_1-mob']);
		 
 	}else{
			
		$post_class='';		 
		if ( $count % 4 == 1 || $count % 4 == 2 || $count % 4 == 3  ) {
			$post_class.=' vb-bw-in-st ';
		} 			
		if ($count >= 8 ) {
			 $post_class.=' vb-bw-bl-st ';
		} 
		if ($count >= 6 ) {
			 $post_class.=' vb-bw-bl-st-tab vb-bw-bl-st-mob ';
		} 
		if ($count % 2 == 1) {
			$post_class.=' vb-bw-in-st-tab vb-bw-in-st-mob ';
		} 	
			
		vb_post_module_top([
			'class' 				=> 'vb-second'.$post_class,
			'image_second'			=> true,
			'image_size_second'		=> true,
			'excerpt_second'		=> true,
			'post_meta_second'		=> true,
			'read_more_second'		=> true,
 		]); 
	}
}
}
/*****************************************************************************************************************************************************
																Post List Center Top 14
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_gilder_center_top_14' ) ) {
function vb_post_gilder_center_top_14(){

	if($count==1 || $count==2 || $count==3){
			
		vb_post_module_center(['class' => 'vb-grid_3 vb-grid_3-tab vb-grid_1-mob']);
					 
 	}else{

		$post_class='';		 
		if ( $count % 5 == 1 || $count % 5 == 2 || $count % 5 == 3 || $count % 5 == 0  ) {
			$post_class.=' vb-bw-in-st ';
		} 
		if ($count % 3 == 2 || $count % 3 == 0  ) {
			$post_class.=' vb-bw-in-st-tab ';
		} 
		if ($count >= 9 ) {
			 $post_class.=' vb-bw-bl-st ';
		} 
		if ($count >= 7 ) {
			 $post_class.=' vb-bw-bl-st-tab ';
		} 
		if ($count >= 6 ) {
				 $post_class.=' vb-bw-bl-st-mob ';
		} 
		if ($count % 2 == 1) {
			$post_class.=' vb-bw-in-st-tab vb-bw-in-st-mob ';
		} 	
		vb_post_module_top([
			'class' 				=> 'vb-second'.$post_class,
			'image_second'			=> true,
			'image_size_second'		=> true,
			'excerpt_second'		=> true,
			'post_meta_second'		=> true,
			'read_more_second'		=> true,
 		]); 
	}
}
}
/*****************************************************************************************************************************************************
																Post List Center Top 15
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_gilder_center_top_15' ) ) {
function vb_post_gilder_center_top_15($count=0){
	
	if($count==1){
		vb_post_module_center(['class'       =>'vb-module-full-height-desktop vb-module-full-height-tab
												vb-row-start-1 vb-row-end-3 vb-row-start-1-tab vb-row-end-3-tab
												vb-grid_1-mob']);
 		 
 	}else{
		
		$post_class='';
		if ( $count==3 || $count >= 5 ) {
			$post_class.=' vb-bw-bl-st vb-bw-bl-st-tab ';
		} 	 
		if ($count >= 4) {
			$post_class.=' vb-bw-bl-st-mob ';
		} 		
		if ($count > 3 && $count % 2 == 1) {
			$post_class.=' vb-bw-in-st vb-bw-in-st-tab ';
		} 	
 		if ($count % 2 == 1) {
			$post_class.=' vb-bw-in-st-mob ';
		} 
		vb_post_module_top([
			'class' 				=> 'vb-second'.$post_class,
			'image_second'			=> true,
			'image_size_second'		=> true,
			'excerpt_second'		=> true,
			'post_meta_second'		=> true,
			'read_more_second'		=> true,
 		]); 
	}
}
}
/*****************************************************************************************************************************************************
																Post List Center Top 16
 *//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_gilder_center_top_16' ) ) {
function vb_post_gilder_center_top_16($count=0){
	
	if($count==1){
			
		vb_post_module_center(['class'       =>'vb-module-full-height-desktop vb-module-full-height-tab
												vb-row-start-1 vb-row-end-3 vb-row-start-1-tab vb-row-end-3-tab
												vb-grid_1-mob']);
 		 
 	}else{
			
		$post_class='';
		if ($count == 4 || $count  == 5 || $count >= 7 ) {
			$post_class.=' vb-bw-bl-st  ';
		} 			
		if ($count == 3 || $count  == 5  ) {
			$post_class.=' vb-bw-in-st  ';
		} 
		if ($count > 5 && ($count % 3 == 1 || $count % 3 == 2)) {
			$post_class.=' vb-bw-in-st ';
		} 	
		if ($count >= 5 || $count == 3) {
			$post_class.=' vb-bw-bl-st-tab ';
		} 	
		if ($count >= 4) {
			$post_class.=' vb-bw-bl-st-mob ';
		} 		
		if ($count > 3 && $count % 2 == 1) {
			$post_class.='  vb-bw-in-st-tab ';
		} 	
 		if ($count % 2 == 1) {
			$post_class.=' vb-bw-in-st-mob  ';
		} 
		vb_post_module_top([
			'class' 				=> 'vb-second'.$post_class,
			'image_second'			=> true,
			'image_size_second'		=> true,
			'excerpt_second'		=> true,
			'post_meta_second'		=> true,
			'read_more_second'		=> true,
		]); 
	}
 		
	
}
}
/*****************************************************************************************************************************************************
																Post List Center Top 17
 *//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_gilder_center_top_17' ) ) {
function vb_post_gilder_center_top_17($count=0){
	
	if($count==1){
			
		vb_post_module_center(['class'       =>'vb-module-full-height-desktop vb-module-full-height-tab
												vb-row-start-1 vb-row-end-3 vb-row-start-1-tab vb-row-end-3-tab
												vb-col-start-2 vb-col-end-3
												vb-grid_1-mob']);
				 
 	}else{
			
		$post_class='';
		if ($count == 5 || $count == 4  ) {
			$post_class.=' vb-bw-bl-st ';
		}
		if ($count > 5 && $count !== 7  ) {
			 $post_class.=' vb-bw-bl-st ';
		} 
		if ($count== 3 || $count == 4 ||  $count > 5) {
			$post_class.=' vb-bw-bl-st-tab ';
		} 
		if ($count >= 4) {
			$post_class.=' vb-bw-bl-st-mob ';
		} 
				  
		if ($count > 6 && ($count % 3 == 1 || $count % 3 == 2) ) {
			$post_class.=' vb-bw-in-st ';
		} 
		if ($count % 2 == 1) {
			$post_class.=' vb-bw-in-st-tab vb-bw-in-st-mob ';
		} 	
		vb_post_module_top([
			'class' 				=> 'vb-second'.$post_class,
			'image_second'			=> true,
			'image_size_second'		=> true,
			'excerpt_second'		=> true,
			'post_meta_second'		=> true,
			'read_more_second'		=> true,
 		]); 
			
	}
}
} 
/*****************************************************************************************************************************************************
																Post List Center Top 18
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_gilder_center_top_18' ) ) {
function vb_post_gilder_center_top_18($count=0){

	if($count==1){
			
		vb_post_module_center(['class'       =>'vb-module-full-height-desktop 
												vb-row-start-1 vb-row-end-3
												vb-col-start-1 vb-col-end-4 
												vb-grid_1-tab vb-grid_1-mob']);
  	}else{
			
		$post_class='';
		if ($count >= 7 || $count==3) {
			$post_class.=' vb-bw-bl-st ';
		} 
		if ($count >= 4) {
			$post_class.=' vb-bw-bl-st-tab vb-bw-bl-st-mob ';
		} 		
 		if ($count > 4 && ($count % 4 == 2 || $count % 4 == 3 || $count % 4 == 1)) {
			$post_class.=' vb-bw-in-st vb-bw-in-st-tab ';
		} 
		if ($count % 2 == 1) {
			$post_class.=' vb-bw-in-st-tab vb-bw-in-st-mob ';
		} 	
 		vb_post_module_top([
			'class' 				=> 'vb-second'.$post_class,
			'image_second'			=> true,
			'image_size_second'		=> true,
			'excerpt_second'		=> true,
			'post_meta_second'		=> true,
			'read_more_second'		=> true,
 		]); 
			
	}		
}
} 