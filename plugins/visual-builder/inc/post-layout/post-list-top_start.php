<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/***************************************************************************************************************************************************** 
																Glider Top Start Class
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 if( ! function_exists( 'vb_glider_top_start_class' ) ) {
function vb_glider_top_start_class($data=''){
 	$glider_top_start =vb_empty($data,'glider_top_start','top_start_1');
  	$glider_class='vb-flex vb-flex-tab vb-flex-mob ';
	$class='';
  
	 if($glider_top_start=='top_start_2'){
 		$class ='vb-grid_2 vb-grid_2-tab';
  
	}elseif($glider_top_start=='top_start_4'){
 		$class ='vb-grid_2 vb-grid_2-tab vb-grid_1-mob';
 
	} elseif($glider_top_start=='top_start_5'){
 		$class ='vb-grid_2 vb-grid_2-tab vb-grid_1-mob';
 
	}  elseif($glider_top_start=='top_start_6'){
 		$class ='vb-grid_3 vb-grid_1-tab vb-grid_1-mob';
 
	}  elseif($glider_top_start=='top_start_7'){
 		$class ='vb-grid_3 vb-grid_1-tab vb-grid_1-mob';
 
	}  elseif($glider_top_start=='top_start_8'){
 		$class ='vb-grid_4 vb-grid_1-tab vb-grid_1-mob ';
 
	}
	$class.=' '.$glider_class.' vb-bw-none ';

	return $class;
}
}
/***************************************************************************************************************************************************** 
																Post List Glider Top Start
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_glider_top_start_count' ) ) {
function vb_post_glider_top_start_count(){
 	global $post_data;
 	$glider_top_start=vb_empty($post_data,'glider_top_start','top_start_1');
 	$count=0;
	$ajaxcount=0;
	$ppp_count=0;
	$ppp = (int) vb_empty($post_data, 'posts_per_page', 6);

	if( $glider_top_start ==='top_start_1' ){
  		$ajaxcount=3;		
		
	}elseif( $glider_top_start ==='top_start_2' ){
 		$ajaxcount=5;		
 		$ppp_count=(int) vb_empty($post_data,'posts_per_page',6) - 1;
		
	} elseif( $glider_top_start ==='top_start_3' ){
		$ajaxcount=3;		
 				
	} elseif( $glider_top_start ==='top_start_4' ){
		$ajaxcount=4;		
 				
	}  elseif( $glider_top_start ==='top_start_5' ){
		$ajaxcount=10;
		$ppp_count=$ppp - ($ppp % 2);	
			
	} elseif( $glider_top_start ==='top_start_6' ){
		$ajaxcount=12;
		$ppp_count=$ppp - ($ppp % 3);	
 				
	} elseif( $glider_top_start ==='top_start_7' ){
		$ajaxcount=10;
		$ppp_count=$ppp - ($ppp % 3);	
		
	} elseif( $glider_top_start ==='top_start_8' ){
		$ajaxcount=10;
		$ppp_count=$ppp - ($ppp % 4);
			
	}
	
		
 	if(!empty(filter_input(INPUT_POST, 'ajaxcount', FILTER_VALIDATE_BOOLEAN))){
		$count=$ajaxcount;
 		if(!empty($ppp_count)){
  		$post_data['posts_per_page']=$ppp_count;
		}
 	} 
	return $count;
}
}

/***************************************************************************************************************************************************** 
																Post List Glider Top Start
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_glider_top_start' ) ) {
function vb_post_glider_top_start($count=0){
 	global $post_data;
 	$glider_top_start=vb_empty($post_data,'glider_top_start','top_start_1');
	if( $glider_top_start ==='top_start_1' ){
 		vb_post_glider_top_start_1($count);
				
	}elseif( $glider_top_start ==='top_start_2' ){
 		vb_post_glider_top_start_2($count);
				
	} elseif( $glider_top_start ==='top_start_3' ){
		vb_post_glider_top_start_3($count);
				
	} elseif( $glider_top_start ==='top_start_4' ){
		vb_post_glider_top_start_4($count);
				
	}  elseif( $glider_top_start ==='top_start_5' ){
		vb_post_glider_top_start_5($count);
				
	} elseif( $glider_top_start ==='top_start_6' ){
		vb_post_glider_top_start_6($count);
				
	} elseif( $glider_top_start ==='top_start_7' ){
 		vb_post_glider_top_start_7($count);
				
	}  elseif( $glider_top_start ==='top_start_8' ){
 		vb_post_glider_top_start_8($count);
		
	}
}
}
/***************************************************************************************************************************************************** 
																Post List Glider Top Start After
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_glider_top_start_after' ) ) {
function vb_post_glider_top_start_after($count=0){
 	global $post_data;
 	$glider_top_start=vb_empty($post_data,'glider_top_start','top_start_1');
	if($glider_top_start ==='top_start_5' || $glider_top_start ==='top_start_7' || $glider_top_start ==='top_start_8'  ){
		if($count>1 && $count<10 ){
			echo'</div>';
		}
	}else if($glider_top_start ==='top_start_6'   ){
		if($count>1 && $count<12 ){
			echo'</div>';
		}

	}
}
}
/*****************************************************************************************************************************************************
																Post List Top Start 1
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_glider_top_start_1' ) ) {
function vb_post_glider_top_start_1($count=0){
 	
	if($count==1){
			
		vb_post_module_top(['class' =>' vb-bw-bl-en vb-bw-bl-en-tab vb-bw-in-en-mob ']);
		 
	}else{
		$post_class='';
		if($count >=3){
			$post_class.=' vb-bw-bl-st vb-bw-bl-st-tab vb-bw-in-st-mob ';
		}
		vb_post_module_start([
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
																Post List Top Start 2
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_glider_top_start_2' ) ) {
function vb_post_glider_top_start_2($count=0){

 	if($count==1){
			
		vb_post_module_top(['class' => 'vb-grid_1 vb-grid_1-tab vb-grid_1-mob  vb-bw-bl-en vb-bw-bl-en-tab vb-bw-in-en-mob ']);
		 
	}else{
		$post_class='';
		if ($count >= 4) {
			$post_class.=' vb-bw-bl-st vb-bw-bl-st-tab ';
		}	
		if ($count % 2 == 1) {
			$post_class.=' vb-bw-in-st vb-bw-in-st-tab ';
		} 
		$post_class.=' vb-bw-bl-st-mob';
		
		vb_post_module_start([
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
																Post List Top Start 3
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_glider_top_start_3' ) ) {
function vb_post_glider_top_start_3($count=0){
 
	if($count==1|| $count==2){
		$post_class='';
		if ($count >= 2) {
			$post_class.=' vb-bw-in-st vb-bw-in-st-tab vb-bw-bl-st-mob ';
		} 
		vb_post_module_top(['class' => 'vb-grid_2 vb-grid_2-tab vb-grid_1-mob '.$post_class]);
		 
	}else{
			
		$post_class='';
		if ($count >= 3) {
			$post_class.=' vb-bw-bl-st vb-bw-bl-st-tab vb-bw-bl-st-mob ';
		} 
		vb_post_module_start([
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
																Post List Top Start 4
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_glider_top_start_4' ) ) {
function vb_post_glider_top_start_4($count=0){
 	
	$post_class='';
	if ($count % 2 == 0) {
		$post_class.=' vb-bw-in-st vb-bw-in-st-tab ';
	} 
	if($count==1|| $count==2){
			
		if ($count ==2) {
			$post_class.=' vb-bw-bl-st-mob ';
		} 
		vb_post_module_top(['class'=> $post_class.' ']);
			 
	}else{
		vb_post_module_start([
			'class' 				=> 'vb-second  vb-bw-bl-st vb-bw-bl-st-tab vb-bw-bl-st-mob '.$post_class,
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
																Post List Top Start 5
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_glider_top_start_5' ) ) {
function vb_post_glider_top_start_5($count=0){


	if($count==1 ){
			
		 vb_post_module_top(['class'=>'vb-bw-in-en vb-bw-in-en-tab']);
 
	}elseif($count<10 ){

		if($count==2 ){
 			echo'<div class="vb-item vb-item-list  vb-bw-none vb-flex vb-flex-tab vb-flex-mob">';
		}
		$post_class='';
		if ($count >= 3) {
			$post_class.=' vb-bw-bl-st vb-bw-bl-st-tab ';
		} 
		if ($count >= 2) {
			$post_class.=' vb-bw-bl-st-mob ';
		} 
 		vb_post_module_start([
			'class' 				=> 'vb-second vb-grid_1 vb-grid_1-tab vb-grid_1-mob'.$post_class,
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
 			
			
	}else{
			
		$post_class='';
		if ($count % 2 == 0) {
			$post_class.=' vb-bw-in-st  vb-bw-in-st-tab ';
		} 
 		vb_post_module_start([
			'class' 				=> 'vb-second vb-bw-bl-st vb-bw-bl-st-tab vb-bw-bl-st-mob '.$post_class,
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
																Post List Top Start 6
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_glider_top_start_6' ) ) {
function vb_post_glider_top_start_6($count=0){
	
	if($count==1 ){
			
		 vb_post_module_top(['class'=>'vb-bw-in-en vb-bw-bl-en-tab']);
 
	}elseif($count<12 ){
			
		if($count==2 ){
 			echo'<div class="vb-item  vb-item-list vb-bw-none vb-flex vb-flex-tab vb-flex-mob  vb-grid_2_3 vb-grid_1-tab vb-grid_1-mob vb-ju-cu-start vb-ju-cu-center-tab vb-ju-cu-center-mob">';
		}
		$post_class='';
		if ($count % 2 == 1) {
			$post_class.=' vb-bw-in-st vb-bw-in-st-tab ';
		}
			
		if ($count >= 4) {
			$post_class.=' vb-bw-bl-st vb-bw-bl-st-tab ';
		} 

		$post_class.=' vb-bw-bl-st-mob ';
		vb_post_module_start([
			'class' 				=> 'vb-second vb-grid_2 vb-grid_2-tab vb-grid_1-mob'.$post_class,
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
			
	}else{
		$post_class='';
		if ($count % 3 == 0 || $count % 3 == 2) {
			$post_class.=' vb-bw-in-st ';
		} 
			 
 		vb_post_module_start([
			'class' 				=> 'vb-second vb-bw-bl-st  vb-grid_2-tab  vb-bw-bl-st-tab vb-bw-bl-st-mob '.$post_class,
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
																Post List Top Start 7
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_glider_top_start_7' ) ) {
function vb_post_glider_top_start_7($count=0){
 
	if($count==1 ){
		vb_post_module_top(['class' => 'vb-grid_2_3 vb-grid_1-mob vb-bw-in-en vb-bw-bl-en-tab']);
 
	}elseif($count<10 ){
			
		if($count==2 ){
 			echo'<div class="vb-item vb-item-list vb-bw-none vb-flex vb-flex-tab vb-flex-mobvb-grid_3">';
		}
		 
		$post_class='';
		if ($count >= 3) {
			$post_class.=' vb-bw-bl-st ';
		} 
		if ($count % 2 == 1) {
			$post_class.=' vb-bw-in-st-tab ';
		}
		if ($count >= 4) {
			$post_class.=' vb-bw-bl-st-tab ';
		} 
		$post_class.=' vb-bw-bl-st-mob';
		vb_post_module_start([
			'class' 				=> 'vb-second vb-grid_1 vb-grid_2-tab vb-grid_1-mob '.$post_class,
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
			
	}else{
		$post_class='';
		if ($count % 3 == 1 || $count % 3 == 0) {
			$post_class.=' vb-bw-in-st ';
		} 
			 
 		vb_post_module_start([
			'class' 				=> 'vb-second vb-grid_2-tab vb-bw-bl-st vb-bw-bl-st-tab vb-bw-bl-st-mob '.$post_class,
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
																Post List Top Start 8
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_glider_top_start_8' ) ) {
function vb_post_glider_top_start_8($count=0){

 	if($count==1 ){
			
		vb_post_module_top(['class' => 'vb-grid_3_4 vb-grid_1-mob vb-bw-in-en vb-bw-bl-en-tab']);
 
	} elseif($count<10 ){
			
		if($count==2 ){
 			echo'<div class="vb-item vb-item-list  vb-bw-none vb-flex vb-flex-tab vb-flex-mob vb-grid_4">';
		}
		$post_class='';
		if ($count >= 3) {
			$post_class.=' vb-bw-bl-st ';
		} 
		if ($count % 2 == 1) {
			$post_class.=' vb-bw-in-st-tab ';
		}
		if ($count >= 4) {
			$post_class.=' vb-bw-bl-st-tab ';
		} 
		$post_class.=' vb-bw-bl-st-mob';
		vb_post_module_start([
			'class' 				=> 'vb-second vb-grid_1 vb-grid_2-tab vb-grid_1-mob'.$post_class,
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
 		 
 		
	}else{
		$post_class='';
		if ($count % 4 == 0 || $count % 4 == 1  || $count % 4 == 2) {
			$post_class.=' vb-bw-in-st ';
		} 
			 
 		vb_post_module_start([
			'class' 				=> 'vb-second vb-grid_2-tab vb-bw-bl-st vb-bw-bl-st-tab vb-bw-bl-st-mob '.$post_class,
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