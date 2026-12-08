<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
 
/***************************************************************************************************************************************************** 
																Glider Top Class
 *//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_glider_top_class' ) ) {
function vb_glider_top_class($data=''){
 	$glider_top =vb_empty($data,'glider_top','top_1');
  	$glider_class='vb-flex vb-flex-tab vb-flex-mob ';
	$class='';
	
	if($glider_top=='top_1'){
  		$glider_class='vb-glider vb-glider-tab vb-flex-mob vb-ju-cu-center-mob ';
  		$class ='vb-grid_3  vb-grid_3-tab  vb-grid_2-mob  ';
		
	}elseif($glider_top=='top_2'){
  		$glider_class='vb-glider vb-glider-tab vb-glider-mob  ';		
		$class ='vb-grid_4  vb-grid_2-tab vb-grid_2-mob ';
 
	}elseif($glider_top=='top_3'){
  		$glider_class='vb-glider vb-glider-tab vb-glider-mob  ';		
		$class ='vb-grid_5 vb-grid_3-tab vb-grid_2-mob ';
 				
	}elseif($glider_top=='top_4'){
  		$glider_class='vb-glider vb-glider-tab vb-glider-mob  ';				
		$class ='vb-grid_6 vb-grid_3-tab vb-grid_2-mob ';
					
	}elseif($glider_top=='top_5'){
  		$glider_class='vb-glider vb-glider-tab vb-glider-mob  ';				
		$class ='vb-grid_4 vb-grid_2-tab vb-grid_2-mob';
 
 	}elseif($glider_top=='top_6'){
 		$class ='vb-grid_2 vb-grid_2-tab vb-grid_2-mob vb-ju-cu-center-mob';
	}elseif($glider_top=='top_7'){
 		$class ='vb-grid_3 vb-grid_3-tab vb-grid_2-mob vb-ju-cu-center-mob';
	
	}elseif($glider_top=='top_8'){
 		$class ='vb-grid_4 vb-grid_2-tab vb-grid_2-mob vb-ju-cu-center-tab vb-ju-cu-center-mob';
		
	}elseif($glider_top=='top_9'){
  		$glider_class='vb-glider vb-glider-tab vb-glider-mob  ';				
		
 		$class ='vb-grid_6 vb-grid_3-tab vb-grid_2-mob';
		
	}
	$class.='  '.$glider_class.' vb-bw-none ';

	return $class;
}
}

   
/***************************************************************************************************************************************************** 
																Post List Glider Top
 *////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if( ! function_exists( 'vb_post_glider_top_count' ) ) {
function vb_post_glider_top_count(){
 	global $post_data;
   	$count=0;
	$ajaxcount=0;
	$ppp_count=0;
	
 	$glider_top=vb_empty($post_data,'glider_top','top_1');
  	if( $glider_top ==='top_1' ){
		$ajaxcount=3;
		
 	}else if( $glider_top ==='top_2' ){
		$ajaxcount=5;
		$ppp_count=-1;
		
	}elseif( $glider_top ==='top_3'){
		$ajaxcount=7;
		$ppp_count=-2;
 			
	}elseif( $glider_top ==='top_4'){
		$ajaxcount=9;
		$ppp_count=-3;
		
	}elseif ($glider_top ==='top_5'){
		$ajaxcount=5;
		$ppp_count=-1;
 			
	}elseif($glider_top ==='top_6'){
		$ajaxcount=5;
	
	}elseif($glider_top ==='top_7'){
		$ajaxcount=5;
		$ppp_count=+1;		
	}elseif($glider_top ==='top_8'){
 		$ppp_count=+1;	
	}elseif($glider_top ==='top_9'){
		$ajaxcount=9;
		$ppp_count=-3;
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
																Post List Glider Top
 *////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if( ! function_exists( 'vb_post_glider_top' ) ) {
function vb_post_glider_top($count=0){
	global $post_data;
	$glider_top=vb_empty($post_data,'glider_top','top_1');
 	if( $glider_top ==='top_1' ){
		vb_post_glider_top_1($count);
				
	}else if( $glider_top ==='top_2' ){
		vb_post_glider_top_2($count);
				
	}elseif( $glider_top ==='top_3'){
		vb_post_glider_top_3($count);
			
	}elseif( $glider_top ==='top_4'){
		vb_post_glider_top_4($count);
				
	}elseif ($glider_top ==='top_5'){
		vb_post_glider_top_5($count);
			
	}elseif($glider_top ==='top_6'){
		vb_post_glider_top_6($count);
				
	}elseif($glider_top ==='top_7'){
		vb_post_glider_top_7($count);
			
	}elseif($glider_top ==='top_8'){
		vb_post_glider_top_8($count);
			
	}elseif($glider_top ==='top_9'){
		vb_post_glider_top_9($count);
			
	}
}
}
/***************************************************************************************************************************************************** 
																Post List Top 1
 *////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
 if( ! function_exists( 'vb_post_glider_top_1' ) ) {
function vb_post_glider_top_1($count=0){
		
	if($count==1){
			
 		vb_post_module_top(['class' => 'vb-row-start-1 vb-row-end-3 vb-col-start-1 vb-col-end-3 vb-grid_1-mob vb-bw-in-en vb-bw-in-en-tab vb-bw-bl-en-mob']);
 		 
 	}else{
			
		$post_class='';
		if ($count >= 3) {
			$post_class.=' vb-bw-bl-st vb-bw-bl-st-tab ';
		} 
		if ($count >= 4) {
			$post_class.=' vb-bw-bl-st-mob ';
		} 		
			 
		if ($count % 3 == 2 || $count % 3 == 0) {
			$post_class.=' vb-bw-in-st vb-bw-in-st-tab ';
		} 
		if ($count % 2 == 1) {
			$post_class.=' vb-bw-in-st-mob ';
		} 	
 		vb_post_module_top([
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
																Post List Top 2
 *////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if( ! function_exists( 'vb_post_glider_top_2' ) ) {
function vb_post_glider_top_2($count=0){
 
	if($count==1){
		
		vb_post_module_top(['class' => 'vb-row-start-1 vb-row-end-3 vb-col-start-1 vb-col-end-3 vb-grid_1-mob vb-bw-in-en vb-bw-bl-en-tab vb-bw-bl-en-mob ']);
			 
	}else{
			
		$post_class='';
		if ($count >= 4) {
			$post_class.=' vb-bw-bl-st vb-bw-bl-st-tab vb-bw-bl-st-mob ';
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
																Post List Top 3
 *////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if( ! function_exists( 'vb_post_glider_top_3' ) ) {
function vb_post_glider_top_3($count=0){
 	if($count==1){
			
		vb_post_module_top([
			'class' 				=> ' vb-row-start-1 vb-row-end-3 vb-col-start-1 vb-col-end-3 vb-col-end-4-tab vb-bw-in-en vb-bw-bl-en-tab vb-bw-bl-en-mob '
		]);
			 
	}else{
		$post_class='';
		if ($count >= 5) {
			$post_class.=' vb-bw-bl-st vb-bw-bl-st-tab ';
		}  
		if ($count >= 4) {
			$post_class.=' vb-bw-bl-st-mob ';
		}  		
		if ($count == 3 || $count  == 4||$count == 6 || $count  == 7 ) {
			$post_class.=' vb-bw-in-st ';
		} 
		if ($count > 7 && ($count % 5 == 4 || $count % 5 == 0 || $count % 5 == 1 || $count % 5 == 2 ) ) {
			$post_class.=' vb-bw-in-st ';
		} 
		if ($count > 2 && ($count % 3 == 0 || $count % 3 == 1)) {
			$post_class.=' vb-bw-in-st-tab ';
		} 
		if ($count % 2 == 1) {
			$post_class.=' vb-bw-in-st-mob ';
		} 	
		vb_post_module_top([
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
																Post List Glider Top 4
*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if( ! function_exists( 'vb_post_glider_top_4' ) ) {
function vb_post_glider_top_4($count=0){
 
	if($count==1){
			
		vb_post_module_top(['class' => 'vb-row-start-1 vb-row-end-3 vb-col-start-1 vb-col-end-3  vb-bw-in-en vb-bw-in-en-tab  vb-bw-bl-en-mob ']);
	
	} else{
			
		$post_class='';
		if ($count >= 6) {
			$post_class.=' vb-bw-bl-st  ';
		}  
		if ($count >= 4) {
			$post_class.=' vb-bw-bl-st-tab vb-bw-bl-st-mob ';
		}  		
		if ($count == 3 || $count  == 4||$count == 5 || $count  == 7 || $count  == 8 || $count  == 9 ) {
			$post_class.=' vb-bw-in-st ';
		}
		if ($count == 3 ) {
			$post_class.=' vb-bw-bl-st-tab ';
		} 
			
		if ($count > 9 && ($count % 6 == 0 || $count % 6 == 1 || $count % 6 == 2 || $count % 6 == 3|| $count % 6 == 5 ) ) {
			$post_class.=' vb-bw-in-st ';
		} 
		if ($count > 4 && ($count % 3 == 0 || $count % 3 == 2)) {
			$post_class.=' vb-bw-in-st-tab ';
		} 
		if ($count % 2 == 1) {
			$post_class.=' vb-bw-in-st-mob ';
		} 	
		vb_post_module_top([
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
																Post List Glider Top 5
*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if( ! function_exists( 'vb_post_glider_top_5' ) ) {
function vb_post_glider_top_5($count=0){
 
 	if($count==1){
			
			vb_post_module_top([
			 	'class'					=>' vb-row-start-1 vb-row-end-3
											vb-col-start-2 vb-col-end-4
 											vb-col-start-1-tab vb-col-end-3-tab 
 				 							vb-col-start-1-mob vb-col-end-3-mob
											vb-bw-in-st vb-bw-in-en vb-bw-bl-en-tab vb-bw-bl-en-mob '
			]);
		 
	}else{
		$post_class='';
		if ($count == 3 || $count >= 5  ) {
			$post_class.=' vb-bw-bl-st ';
		}
		if ($count >= 4) {
			$post_class.='  vb-bw-bl-st-tab vb-bw-bl-st-mob';
		} 
			
				 
		if ($count > 6 && ($count % 4 == 1 || $count % 4 == 0 || $count % 4 == 3) ) {
			$post_class.=' vb-bw-in-st ';
		} 
		if ($count % 2 == 1) {
			$post_class.=' vb-bw-in-st-tab vb-bw-in-st-mob ';
		} 	
		vb_post_module_top([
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
																Post List Glider Top 6
*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if( ! function_exists( 'vb_post_glider_top_6' ) ) {
function vb_post_glider_top_6($count=0){
 
	if($count==1 ){
			
		vb_post_module_top(['class' => 'vb-bw-bl-en vb-bw-bl-en-tab vb-grid_1 vb-grid_1-tab vb-grid_1-mob']);
  		 
	}else {
			
		$post_class='';
		if ($count >= 4) {
			$post_class.=' vb-bw-bl-st vb-bw-bl-st-tab vb-bw-bl-st-mob ';
		} 
		if ($count % 2 == 1) {
			$post_class.=' vb-bw-in-st vb-bw-in-st-tab vb-bw-in-st-mob ';
		} 
 		
		vb_post_module_top([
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
																Post List Glider Top 6
*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if( ! function_exists( 'vb_post_glider_top_7' ) ) {
function vb_post_glider_top_7($count=0){
 
	if($count==1 ||$count==2){
		$post_class='';
		if ($count == 2) {
			$post_class.=' vb-bw-in-st vb-bw-in-st-tab   ';
		}
		vb_post_module_top([
			'class'					=>'vb-grid_2 vb-grid_2-tab vb-grid_1-mob  vb-bw-bl-en  vb-bw-bl-en-tab vb-bw-bl-en-mob   '.$post_class
		]);
			
	}else{
			
		$post_class='';
		if ($count > 3 && ( $count % 3 == 1 || $count % 3 == 2) ) {
			$post_class.=' vb-bw-in-st vb-bw-in-st-tab ';
		} 
		if ($count >= 6) {
			$post_class.=' vb-bw-bl-st vb-bw-bl-st-tab ';
		} 
		if ($count >= 4) {
			$post_class.=' vb-bw-bl-st-mob ';
		} 
		if ($count > 2 && $count % 2 == 0) {
			$post_class.=' vb-bw-in-st-mob ';
		} 
		vb_post_module_top([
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
																Post List Glider Top 7
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////   
if( ! function_exists( 'vb_post_glider_top_8' ) ) {
function vb_post_glider_top_8($count=0){
 
	if($count==1 || $count==2||$count==3 ){
		$post_class=''; 
 		if ($count == 2 || $count == 3) {
			$post_class.=' vb-bw-in-st ';
		}
		vb_post_module_top(['class' =>'vb-grid_3 vb-grid_1-tab vb-grid_1-mob vb-bw-bl-en vb-bw-bl-en-tab vb-bw-bl-en-mob '.$post_class]);
  			 
 	}else{
		
		$post_class='';
 		if ($count > 4 && ( $count % 4 == 1 || $count % 4 == 2 || $count % 4 == 3) ) {
			$post_class.=' vb-bw-in-st  ';
		} 
		 
		if ($count >= 8) {
			$post_class.=' vb-bw-bl-st ';
		} 

		if ($count >= 5) {
			$post_class.=' vb-bw-bl-st-tab  vb-bw-bl-st-mob ';
		} 			
		 if ($count > 2 && $count % 2 == 1) {
			$post_class.=' vb-bw-in-st-tab  vb-bw-in-st-mob ';
		} 
 		vb_post_module_top([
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
																Post List Glider Top 5
*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if( ! function_exists( 'vb_post_glider_top_9' ) ) {
function vb_post_glider_top_9($count=0){
 
 	if($count==1){
			
			vb_post_module_top([
			 	'class'					=>' vb-row-start-1 vb-row-end-3
											vb-col-start-3 vb-col-end-5
 											vb-col-start-1-tab vb-col-end-4-tab 
 				 							vb-col-start-1-mob vb-col-end-3-mob
											vb-bw-in-st vb-bw-in-en vb-bw-bl-en-tab vb-bw-bl-en-mob '
			]);
		 
	}else{
			
		$post_class='';
		if ($count >= 6) {
			$post_class.=' vb-bw-bl-st  ';
		}  
		if ($count >= 4) {
			$post_class.='   vb-bw-bl-st-mob ';
		}  	
		 	
		if ($count == 3 ||  $count == 5 || $count  == 7 ||  $count  == 9 ) {
			$post_class.=' vb-bw-in-st ';
		}
		if ($count >= 5) {
			$post_class.=' vb-bw-bl-st-tab ';
		}  
			
		if ($count > 9 && ($count % 6 == 0 || $count % 6 == 1 || $count % 6 == 2 || $count % 6 == 3|| $count % 6 == 5 ) ) {
			$post_class.=' vb-bw-in-st ';
		} 
		if ($count > 2 && ($count % 3 == 0 || $count % 3 == 1)) {
			$post_class.=' vb-bw-in-st-tab ';
		} 
		if ($count % 2 == 1) {
			$post_class.=' vb-bw-in-st-mob ';
		}
		vb_post_module_top([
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