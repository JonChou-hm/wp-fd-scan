<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
																Glider end Class
*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if( ! function_exists( 'vb_glider_end_class' ) ) {
function vb_glider_end_class($data=[]){
 	global $post_data;
  	$glider_end =vb_empty($data,'glider_end','end_1');
   	$glider_class='vb-flex vb-flex-tab vb-flex-mob ';
 	$class="";

 	if($glider_end==='end_1'){
		$class ='vb-grid_2 vb-grid_2-tab vb-grid_1-mob vb-ju-cu-center-tab ' ;
		
	}elseif($glider_end==='end_2'){
		$class ='vb-grid_3 vb-grid_2-tab vb-grid_1-mob vb-ju-cu-center-tab ' ;
		
	}elseif($glider_end==='end_3'){
		$class ='vb-grid_4 vb-grid_2-tab vb-grid_1-mob vb-ju-cu-center-tab ' ;
		
	}	
	$class.='  '.$glider_class.' vb-bw-none ';
	
	return $class;
}
}

/*****************************************************************************************************************************************************
																Post List Glider end
 *////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if( ! function_exists( 'vb_post_glider_end_count' ) ) {
function vb_post_glider_end_count(){
	global $post_data;
	$count=0;
	$ajaxcount=0;
	$ppp_count=0;
 
 	$glider_end=vb_empty($post_data,'glider_end','end_1');
 	if( $glider_end ==='end_1'   ){
		$ajaxcount=5;
  	 		
	}elseif($glider_end ==='end_2'){
		$ajaxcount=7;
  	 		
	} elseif($glider_end ==='end_3'){
		$ajaxcount=9;
  	} 
	
	if(!empty(filter_input(INPUT_POST, 'ajaxcount', FILTER_VALIDATE_BOOLEAN))){
		$count=$ajaxcount;
		$post_data['posts_per_page']=(int) vb_empty($post_data,'posts_per_page',6) - 1;
	}
	return $count;
}
}
 
 
 /*****************************************************************************************************************************************************
																Post List Glider end
 *////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if( ! function_exists( 'vb_post_glider_end' ) ) {
function vb_post_glider_end($count=0){
	global $post_data;
	$glider_end=vb_empty($post_data,'glider_end','end_1');
	if( $glider_end ==='end_1'   ){
		vb_post_glider_end_1($count);
				
	}elseif($glider_end ==='end_2'){
		vb_post_glider_end_2($count);
				
	} elseif($glider_end ==='end_3'){
		vb_post_glider_end_3($count);
				
 	}
}
}
 /***************************************************************************************************************************************************** 
																Post Glider End 1
 *////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 

if( ! function_exists( 'vb_post_glider_end_1' ) ) {
function vb_post_glider_end_1($count=0){ 
		
	if($count==1 ){
			
		vb_post_module_end(['class' => 'vb-bw-bl-en vb-bw-bl-en-tab vb-grid_1 vb-grid_1-tab vb-grid_1-mob']);
  		 
	}else {
			
		$post_class='';
		if ($count >= 4) {
			$post_class.=' vb-bw-bl-st vb-bw-bl-st-tab ';
		} 
		if ($count % 2 == 1) {
			$post_class.=' vb-bw-in-st vb-bw-in-st-tab ';
		} 
		$post_class.=' vb-bw-bl-st-mob';
		
		vb_post_module_end([
			'class' 				=> 'vb-second'.$post_class,
 			'second'				=> true,
			'image_second'			=> true,
			'image_size_second'		=> true,
			'excerpt_second'		=> true,
			'post_meta_second'		=> true,
			'read_more_second'		=> true,
			'countdown_second'		=> true,
			'rating_second'			=> true,
			'button_second'			=> true,
			'stock_second'			=> true,			

		]);
	}  
		 
	 
}
}
 /***************************************************************************************************************************************************** 
																Post Glider End 2
 *//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////  

if( ! function_exists( 'vb_post_glider_end_2' ) ) {
function vb_post_glider_end_2($count=0){
 
		
	if($count==1 ){
			
		vb_post_module_end(['class' => 'vb-bw-bl-en vb-bw-bl-en-tab vb-grid_1 vb-grid_1-tab vb-grid_1-mob']);
  		 
	}else {
		$post_class='';
		if ($count >= 5) {
			$post_class.=' vb-bw-bl-st ';
		} 
		if ($count >= 4) {
			$post_class.=' vb-bw-bl-st-tab ';
		} 
		if ($count % 3 == 0 || $count % 3 == 1) {
			$post_class.=' vb-bw-in-st ';
		} 
		if ($count % 2 == 1) {
			$post_class.=' vb-bw-in-st-tab ';
		} 
		$post_class.=' vb-bw-bl-st-mob';
			
		vb_post_module_end([
			'class' 				=> 'vb-second'.$post_class,
 			'second'				=> true,
			'image_second'			=> true,
			'image_size_second'		=> true,
			'excerpt_second'		=> true,
			'post_meta_second'		=> true,
			'read_more_second'		=> true,
			'countdown_second'		=> true,
			'rating_second'			=> true,
			'button_second'			=> true,
			'stock_second'			=> true,
		]);
	}  
	 
	
}
}
 /***************************************************************************************************************************************************** 
																Post Glider End 3
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_glider_end_3' ) ) {
function vb_post_glider_end_3($count=0){
 		
	if($count==1 ){
			
		vb_post_module_end(['class' => 'vb-bw-bl-en vb-bw-bl-en-tab vb-grid_1 vb-grid_1-tab vb-grid_1-mob']);
  		 
	}else {
			
		$post_class='';
		if ($count >= 5) {
			$post_class.=' vb-bw-bl-st ';
		} 
		if ($count >= 4) {
			$post_class.=' vb-bw-bl-st-tab ';
		} 
		if ($count % 4 == 3 || $count % 4 == 0 || $count % 4 == 1) {
			$post_class.=' vb-bw-in-st ';
		} 
		if ($count % 2 == 1) {
			$post_class.=' vb-bw-in-st-tab ';
		} 
		$post_class.=' vb-bw-bl-st-mob';
			
		vb_post_module_end([
			'class' 				=> 'vb-second'.$post_class,
 			'second'				=> true,
			'image_second'			=> true,
			'image_size_second'		=> true,
			'excerpt_second'		=> true,
			'post_meta_second'		=> true,
			'read_more_second'		=> true,
			'countdown_second'		=> true,
			'rating_second'			=> true,
			'button_second'			=> true,
			'stock_second'			=> true,			
		]);
	}
}
} 