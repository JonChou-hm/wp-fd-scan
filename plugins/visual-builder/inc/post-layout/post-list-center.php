<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
 
 /***************************************************************************************************************************************************** 
																Glider Top Class
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_glider_center_class' ) ) {
function vb_glider_center_class($data=''){
	
 	$glider_center =vb_empty($data,'glider_center','center_1');
 	
	$glider_class='vb-flex vb-flex-tab vb-flex-mob ';
	$class='';

	if($glider_center=='center_1'){
 		$class ='vb-grid_4 vb-grid_2-tab vb-grid_2-mob ';
 
	} elseif($glider_center=='center_2'){
  		$class ='vb-grid_3 vb-grid_3-tab vb-grid_2-mob ';
 
	} elseif($glider_center=='center_3'){
  		$class ='vb-grid_4 vb-grid_2-tab vb-grid_2-mob ';
 				
	} elseif($glider_center=='center_4'){
 		$glider_class='vb-glider vb-glider-tab vb-flex-mob vb-ju-cu-center-mob';
  		$class ='vb-grid_3 vb-grid_3-tab vb-grid_2-mob';
					
	} elseif($glider_center=='center_5'){
 		$glider_class='vb-glider vb-flex-tab vb-flex-mob  ';		
		$class ='vb-grid_4 vb-grid_2-tab vb-grid_2-mob ';
 
 	} elseif($glider_center=='center_6'){
 		$glider_class='vb-glider vb-flex-tab vb-flex-mob';		
		$class ='vb-grid_5 vb-grid_3-tab vb-grid_2-mob';
	
	} elseif($glider_center=='center_7'){
 		$glider_class='vb-glider vb-glider-tab vb-flex-mob  ';				
		$class ='vb-grid_6 vb-grid_3-tab vb-grid_2-mob ';
		
	} elseif($glider_center=='center_8'){
 		$glider_class='vb-glider vb-flex-tab vb-flex-mob  ';				
		$class ='vb-grid_4 vb-grid_2-tab vb-grid_2-mob';
 
 	} elseif($glider_center=='center_9'){
		$class ='vb-grid_2 vb-grid_2-tab vb-grid_2-mob ';
 
 	} elseif($glider_center=='center_10'){
		$class ='vb-grid_3 vb-grid_3-tab vb-grid_2-mob vb-ju-cu-center-mob';
 
 	} elseif($glider_center=='center_11'){
		$class ='vb-grid_4 vb-grid_2-tab vb-grid_2-mob ';
 
 	} elseif($glider_center=='center_12'){
 		$class ='vb-grid_5 vb-grid_3-tab vb-grid_2-mob vb-ju-cu-center-tab vb-ju-cu-center-mob ';
 	 
 	} elseif($glider_center=='center_13'){
		$class ='vb-grid_3 vb-grid_3-tab vb-grid_2-mob vb-ju-cu-center-mob';
 
  	} elseif($glider_center=='center_14'){
		$class ='vb-grid_4 vb-grid_2-tab vb-grid_2-mob ';
 
 	} elseif($glider_center=='center_15'){
		$class ='vb-grid_5 vb-grid_3-tab vb-grid_2-mob vb-ju-cu-center-tab vb-ju-cu-center-mob';
 
 	} elseif($glider_center=='center_16'){
		$class.='vb-grid_4  vb-grid_3-tab vb-grid_2-mob vb-ju-cu-center-tab vb-ju-cu-center-mob';
 
 	} elseif($glider_center=='center_17'){
		$class.='vb-grid_5  vb-grid_3-tab vb-grid_2-mob vb-ju-cu-center-tab vb-ju-cu-center-mob';
 
 	} elseif($glider_center=='center_18'){
 		$glider_class='vb-glider vb-glider-tab vb-flex-mob  vb-ju-cu-center-mob';				
		$class.=' vb-grid_4 vb-grid_3-tab vb-grid_2-mob';
 
 	} elseif($glider_center=='center_19'){
 		$glider_class='vb-glider vb-glider-tab vb-flex-mob  vb-ju-cu-center-mob';				
		$class.=' vb-grid_4 vb-grid_2-tab vb-grid_2-mob ';
 
 	} elseif($glider_center=='center_20'){
 		$glider_class='vb-glider vb-glider-tab vb-glider-mob';				
		$class=' vb-grid_4 vb-grid_2-tab vb-grid_2-mob ';
 
 	} elseif($glider_center=='center_21'){
   		$glider_class='vb-glider vb-flex-tab vb-flex-mob';				
		$class=' vb-grid_4 vb-grid_2-tab vb-grid_2-mob '; 
		
 	} elseif($glider_center=='center_22'){
  		$glider_class='vb-glider vb-glider-tab vb-flex-mob ';				
		$class=' vb-grid_3 vb-grid_3-tab vb-grid_2-mob vb-ju-cu-center-mob'; 
 
 	} elseif($glider_center=='center_23'){
  		$glider_class='vb-glider vb-flex-tab vb-flex-mob ';				
		$class =' vb-grid_4 vb-grid_2-tab vb-grid_2-mob  vb-ju-cu-center-mob';
 
 	} elseif($glider_center=='center_24'){
  		$glider_class='vb-glider vb-grid-tab vb-grid-mob  ';				
		$class =' vb-grid_2 vb-grid_2-tab vb-grid_2-mob vb-ju-cu-center-mob';
 
 	} elseif( $glider_center=='center_25'){
  		$glider_class='vb-glider vb-grid-tab vb-flex-mob ';				
		$class =' vb-grid_3 vb-grid_3-tab vb-grid_2-mob vb-ju-cu-center-mob ';
			
	} elseif($glider_center=='center_26'){
		$glider_class='vb-glider vb-grid-tab vb-flex-mob ';				
		$class =' vb-grid_3 vb-grid_3-tab vb-grid_2-mob vb-ju-cu-center-mob ';
		
	} elseif( $glider_center=='center_27'){
		$glider_class='vb-glider vb-grid-tab vb-flex-mob ';				
		$class =' vb-grid_3 vb-grid_3-tab vb-grid_2-mob vb-ju-cu-center-mob ';
		
	} elseif( $glider_center=='center_28'){
		$glider_class='vb-glider vb-grid-tab vb-flex-mob ';				
		$class =' vb-grid_3 vb-grid_3-tab vb-grid_2-mob vb-ju-cu-center-mob ';
	
	} elseif($glider_center=='center_29'){		
		$glider_class='vb-glider vb-grid-tab vb-flex-mob ';				
		$class =' vb-grid_3 vb-grid_3-tab vb-grid_2-mob vb-ju-cu-center-mob ';
 
	} elseif($glider_center=='center_30'){
		$class ='vb-glider vb-grid_4 vb-glider-tab vb-grid_2-tab vb-glider-mob vb-grid_2-mob ';
	} 
	 
 	$class.=' '.$glider_class.' vb-bw-none  ';

	return $class;
}
} 
 
/***************************************************************************************************************************************************** 
																Post List Glider Center
 *////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if( ! function_exists( 'vb_post_glider_center_count' ) ) {
function vb_post_glider_center_count(){
 	global $post_data;
  	$count=0;
	$ajaxcount=0;
	$ppp_count=0;
	
	$glider_center=vb_empty($post_data,'glider_center','center_1');
	if( $glider_center ==='center_1' ){
		$ajaxcount=2;
		$ppp_count=2;
				
	} elseif( $glider_center ==='center_2' ){
		$ajaxcount=2;
		$ppp_count=1;				
	} elseif( $glider_center ==='center_3'){
		$ajaxcount=3;
		$ppp_count=1;
			
	} elseif( $glider_center ==='center_4'){
		$ajaxcount=4;
 		
	} elseif ($glider_center ==='center_5'){
		$ajaxcount=5;
		$ppp_count=-1;
		
	} elseif($glider_center ==='center_6'){
		$ajaxcount=7;
		$ppp_count=-2;
		
	} elseif($glider_center ==='center_7'){
		$ajaxcount=9;
		$ppp_count=-3;
		
	} elseif($glider_center ==='center_8'){
		$ajaxcount=5;
		$ppp_count=-1;
				
	} elseif( $glider_center ==='center_9'  ||
				  $glider_center ==='center_10' ||
				  $glider_center ==='center_11' ||
				  $glider_center ==='center_12' ){
		$ajaxcount=2;
		$ppp_count=-2;
	 
	} elseif( $glider_center ==='center_13' ||
				  $glider_center ==='center_14' || 
				  $glider_center ==='center_15' ){
		$ajaxcount=2;
		$ppp_count=-2;
				
	} elseif( $glider_center ==='center_16' ||
				  $glider_center ==='center_17'){
		$ajaxcount=3;
		$ppp_count=-3;
				
	} elseif( $glider_center ==='center_18' ){
		$ajaxcount=4;
 				
	} elseif( $glider_center ==='center_19' ){
		$ajaxcount=4;
 				
	} elseif( $glider_center ==='center_20' ){
		$ajaxcount=4;
 
				
	} elseif( $glider_center ==='center_21' ){
		$ajaxcount=7;
 		
	} elseif( $glider_center ==='center_22' ){
		$ajaxcount=7;
 		
	} elseif( $glider_center ==='center_23' ){
		$ajaxcount=8;
 				
	} elseif( $glider_center ==='center_24' ){
		$ajaxcount=3;
		$ppp_count=-1;
		
	} elseif( $glider_center ==='center_25' ){
		$ajaxcount=4;
		$ppp_count=-1;
		 
	} elseif( $glider_center ==='center_26' ){
		$ajaxcount=4;
		$ppp_count=-1;
				
	} elseif( $glider_center ==='center_27'){
		$ajaxcount=5;
		$ppp_count=1;
				
	} elseif( $glider_center ==='center_28') {
		$ajaxcount=5;
		$ppp_count=1;		
	} elseif( $glider_center ==='center_29'){
		$ajaxcount=5;
		$ppp_count=1;
				
	} elseif( $glider_center ==='center_30'){
		$ajaxcount=6;
		$ppp_count=-2;	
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
																Post List Glider Center
 *////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if( ! function_exists( 'vb_post_glider_center' ) ) {
function vb_post_glider_center($count=0){
	global $post_data;
	$glider_center=vb_empty($post_data,'glider_center','center_1');

	if( $glider_center ==='center_1' ){
		vb_post_glider_center_1($count);
				
	} elseif( $glider_center ==='center_2' ){
		vb_post_glider_center_2($count);
				
	} elseif( $glider_center ==='center_3'){
		vb_post_glider_center_3($count);
			
	} elseif( $glider_center ==='center_4'){
		vb_post_glider_center_4($count);
		
	} elseif ($glider_center ==='center_5'){
		vb_post_glider_center_5($count);
		
	} elseif($glider_center ==='center_6'){
		vb_post_glider_center_6($count);
		
	} elseif($glider_center ==='center_7'){
		vb_post_glider_center_7($count);
		
	} elseif($glider_center ==='center_8'){
		vb_post_glider_center_8($count);
				
	} elseif( $glider_center ==='center_9'  ||
				  $glider_center ==='center_10' ||
				  $glider_center ==='center_11' ||
				  $glider_center ==='center_12' ){
		vb_post_glider_center_9($count);
	 
	} elseif( $glider_center ==='center_13' ||
				  $glider_center ==='center_14' || 
				  $glider_center ==='center_15' ){
		vb_post_glider_center_13($count);
				
	} elseif( $glider_center ==='center_16' ||
				  $glider_center ==='center_17'){
		vb_post_glider_center_16($count);
				
	} elseif( $glider_center ==='center_18' ){
		vb_post_glider_center_18($count);
				
	} elseif( $glider_center ==='center_19' ){
		vb_post_glider_center_19($count);
				
	} elseif( $glider_center ==='center_20' ){
		vb_post_glider_center_20($count);
	
	} elseif( $glider_center ==='center_21' ){
		vb_post_glider_center_21($count);
		
	} elseif( $glider_center ==='center_22' ){
		vb_post_glider_center_22($count);
		
	} elseif( $glider_center ==='center_23' ){
		vb_post_glider_center_23($count);
				
	} elseif( $glider_center ==='center_24' ){
		vb_post_glider_center_24($count);
		
	} elseif( $glider_center ==='center_25' ){
		vb_post_glider_center_25($count);
		 
	} elseif( $glider_center ==='center_26' ){
		vb_post_glider_center_26($count);
				
	} elseif( $glider_center ==='center_27'){
		vb_post_glider_center_27($count);
				
	} elseif( $glider_center ==='center_28') {
		vb_post_glider_center_28($count);
		
	} elseif( $glider_center ==='center_29'){
		vb_post_glider_center_29($count);
				
	} elseif( $glider_center ==='center_30'){
		vb_post_glider_center_30($count);
		
	} 
	
}
}
/***************************************************************************************************************************************************** 
																Post List Center 1 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_glider_center_1' ) ) {
function vb_post_glider_center_1($count=0){
 
	if($count==1){
			
		vb_post_module_center(['class'=>'vb-grid_3_4 vb-grid_2_3-tab vb-grid_1-mob']);
			 
	} elseif($count==2){
			
		vb_post_module_center([
			'class' 				=> 'vb-grid_3-tab vb-grid_last-mob
											vb-cof-ratio-3 vb-cof-ratio-2-tab  vb-cof-ratio-1-mob   
											vb-second-font-size vb-second-font-size_tablet vb-second-font-size_mobile
											vb-second-width_mobile vb-second-stretch_mobile',
  			'excerpt_second'		=> true,
			'post_meta_second'		=> true,
			'read_more_second'		=> true,
 		]);
			
	}else{
			
		vb_post_module_center([
			'class' 				=> 'vb-second',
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
																Post List Center 2 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_glider_center_2' ) ) {
function vb_post_glider_center_2($count=0){
 
	if($count==1){
			
		vb_post_module_center(['class'=>'vb-grid_2_3 vb-grid_2_3-tab vb-grid_1-mob']);
	
	}elseif($count==2){
			
		vb_post_module_center([
			'class' 				=> 'vb-grid_last-mob
										vb-cof-ratio-2 vb-cof-ratio-2-tab  vb-cof-ratio-1-mob
										vb-second-font-size vb-second-font-size_tablet vb-second-font-size_mobile
										vb-second-stretch_mobile vb-second-width_mobile ',
  			'excerpt_second'		=> true,
			'post_meta_second'		=> true,
			'read_more_second'		=> true,
		]);
			
	}else{
			
 		vb_post_module_center([
			'class' 				=> 'vb-second',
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
																Post List Center 3 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_glider_center_3' ) ) {
function vb_post_glider_center_3($count=0){

	if($count==1){
			
		vb_post_module_center(['class'=>'vb-grid_2 vb-grid_1-tab vb-grid_1-mob']);

	}else if($count==2 || $count==3){
 	 
		vb_post_module_center([
			'class' 				=> 'vb-cof-ratio-2 vb-cof-ratio-1-tab vb-cof-ratio-1-mob
											vb-second-font-size vb-second-font-size_tablet vb-second-font-size_mobile
											vb-second-width_tablet vb-second-width_mobile
											vb-second-stretch_tablet vb-second-stretch_mobile ',
  			'excerpt_second'		=> true,
			'post_meta_second'		=> true,
			'read_more_second'		=> true,
 		]);
 			
	}else{
			
 		vb_post_module_center([
			'class' 				=> 'vb-second',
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
																Post List Center 4 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_glider_center_4' ) ) {
function vb_post_glider_center_4($count=0){
 
	if($count==1){
			
		vb_post_module_center(['class'=>'vb-row-start-1 vb-row-end-3 vb-col-start-1 vb-col-end-3 vb-grid_1-mob']);
 
	}else if($count==2 || $count==3){
  
		vb_post_module_center([
			'class' 				=> 'vb-second-font-size vb-second-font-size_tablet vb-second-font-size_mobile
											vb-second-width_mobile vb-second-stretch_mobile ',
  			'image_second'			=> true,
  			'image_size_second'		=> true,
  			'excerpt_second'		=> true,
			'post_meta_second'		=> true,
			'read_more_second'		=> true,
 		]);
			
 	}else{
 
  		vb_post_module_center([
			'class' 				=> 'vb-second',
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
																Post List Center 5 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_glider_center_5' ) ) {
function vb_post_glider_center_5($count=0){

		
		if($count==1){
			
			vb_post_module_center(['class'=>'vb-col-start-1 vb-col-end-3  vb-row-start-1 vb-row-end-3 vb-grid_1-tab vb-grid_1-mob']);
		 
		 }else if($count==2 || $count==3||  $count==4|| $count==5){
			 
			 vb_post_module_center([
				'class' 				=> 'vb-second-font-size vb-second-font-size_tablet vb-second-font-size_mobile
			 								vb-second-stretch_tablet vb-second-stretch_mobile
											vb-second-width_tablet vb-second-width_mobile ',
  				'image_second'			=> true,
  				'image_size_second'		=> true,
  				'excerpt_second'		=> true,
				'post_meta_second'		=> true,
				'read_more_second'		=> true,
 			]);
 			 
		}else{
			
 			vb_post_module_center([
				'class' 				=> 'vb-second',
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
																Post List Center 6 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_glider_center_6' ) ) {
function vb_post_glider_center_6($count=0){
 
	if($count==1){
		
		vb_post_module_center(['class'=>'vb-col-start-1 vb-col-end-3 vb-row-start-1 vb-row-end-3 vb-grid_1-tab vb-grid_1-mob']);
			 
	}else if($count==2 || $count==3||  $count==4|| $count==5|| $count==6|| $count==7){
 	 
	 	 vb_post_module_center([
			'class' 				=> 'vb-second-font-size vb-second-font-size_tablet vb-second-font-size_mobile
											vb-second-stretch_tablet vb-second-stretch_mobile 
											vb-second-width_tablet vb-second-width_mobile ',
  			'image_second'			=> true,
  			'image_size_second'		=> true,
  			'excerpt_second'		=> true,
			'post_meta_second'		=> true,
			'read_more_second'		=> true,
 		]);
 			 
 			 
	} else{

 		vb_post_module_center([
			'class' 				=> 'vb-second',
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
																Post List Center 7
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_glider_center_7' ) ) {
function vb_post_glider_center_7($count=0){
 
	if($count==1){
			
		vb_post_module_center(['class' =>'vb-col-start-1 vb-col-end-3  vb-row-start-1 vb-row-end-3  vb-grid_1-mob']);
  			
	}elseif($count==2 || $count==3){
			
		vb_post_module_center([
			'class' 				=> 'vb-second-font-size vb-second-font-size_tablet vb-second-font-size_mobile
											vb-second-stretch_mobile 
											vb-second-width_tablet vb-second-width_mobile ',
  			'image_second'			=> true,
  			'image_size_second'		=> true,
  			'excerpt_second'		=> true,
			'post_meta_second'		=> true,
			'read_more_second'		=> true,
		]);
 			
	} elseif($count==4 || $count==5 || $count==6||$count==7 || $count==8 || $count==9){
			
 		vb_post_module_center([
			'class' 				=> 'vb-second-font-size vb-second-font-size_tablet vb-second-font-size_mobile
											vb-second-stretch_tablet vb-second-stretch_mobile 
											vb-second-width_tablet vb-second-width_mobile ',
  			'image_second'			=> true,
  			'image_size_second'		=> true,
  			'excerpt_second'		=> true,
			'post_meta_second'		=> true,
			'read_more_second'		=> true,
 		]);
 			
	} else{
			
		vb_post_module_center([
			'class' 				=> 'vb-second',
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
																Post List Center 8 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_glider_center_8' ) ) {
function vb_post_glider_center_8($count=0){
 
	if($count==1){
			
		vb_post_module_center([
				'class' 				=> 'vb-col-start-2 vb-col-end-4  vb-row-start-1 vb-row-end-3 vb-grid_1-tab  vb-grid_1-mob '
		]);
			
	 }else if($count==2 || $count==3||  $count==4|| $count==5){
			 
		vb_post_module_center([
			'class' 				=> 'vb-second-font-size vb-second-font-size_tablet vb-second-font-size_mobile
											vb-second-stretch_tablet vb-second-stretch_mobile 
											vb-second-width_tablet vb-second-width_mobile ',
  			'image_second'			=> true,
  			'image_size_second'		=> true,
  			'excerpt_second'		=> true,
			'post_meta_second'		=> true,
			'read_more_second'		=> true,
		]);
			
	}else{
			
		vb_post_module_center([
			'class' 				=> 'vb-second',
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
																Post List Center 9
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_glider_center_9' ) ) {
function vb_post_glider_center_9($count=0){
 
	if($count==1){
			
		vb_post_module_center([ 'class'=> 'vb-grid_1 vb-grid_1-tab vb-grid_1-mob ']);
 	 
	}else{
			
		vb_post_module_center([
			'class' 				=> 'vb-second',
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
																Post List Center 13 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_glider_center_13' ) ) {
function vb_post_glider_center_13($count=0){
 
	if($count==1 ||$count==2){
			
		vb_post_module_center([ 'class'=> 'vb-grid_2 vb-grid_2-tab vb-grid_1-mob']);

   	}else{
			
 		vb_post_module_center([
			'class' 				=> 'vb-second',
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
																Post List Center 16
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_glider_center_16' ) ) {
function vb_post_glider_center_16($count=0){

	if($count==1||$count==2||$count==3 ){
			
		vb_post_module_center(['class' => 'vb-grid_3 vb-grid_1-tab vb-grid_1-mob']); 
			
 	}else{
			
		vb_post_module_center([
			'class' 				=> 'vb-second',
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
																Post List Center 18
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_glider_center_18' ) ) {
function vb_post_glider_center_18($count=0){
 
	if($count==1){
		
		vb_post_module_center(['class' => 'vb-col-start-1 vb-col-end-4 vb-row-start-1 vb-row-end-4 vb-grid_1-mob']); 
 
	}else if($count==2 || $count==3||  $count==4){
			 
		vb_post_module_center([
			'class' 				=> 'vb-second-font-size vb-second-font-size_tablet vb-second-font-size_mobile
											vb-second-stretch_tablet vb-second-stretch_mobile 
											vb-second-width vb-second-width_tablet vb-second-width_mobile ',
			'image_second'			=> true,
  			'image_size_second'		=> true,
  			'excerpt_second'		=> true,
			'post_meta_second'		=> true,
			'read_more_second'		=> true,
 		]);
 		 
	}else{
			
		vb_post_module_center([
			'class' 				=> 'vb-second',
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
																Post List Center 19
 *//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////  
if( ! function_exists( 'vb_post_glider_center_19' ) ) {
function vb_post_glider_center_19($count=0){
 
	if($count==1 ){
			
		vb_post_module_center(['class' => 'vb-col-start-1 vb-col-end-3  vb-row-start-1 vb-row-end-3 vb-grid_1-mob']); 
  
	}elseif($count==2 ){
 			 
		vb_post_module_center([
			'class' 				=> 'vb-col-end-span-2 vb-cof-ratio-half vb-grid_1-mob vb-cof-ratio-1-mob ',
   			'excerpt_second'		=> true,
			'post_meta_second'		=> true,
			'read_more_second'		=> true,
 		]);
  			
	}elseif($count==3 || $count==4 ){
 			 
		vb_post_module_center([
			'class' 				=> 'vb-second-font-size vb-second-font-size_tablet vb-second-font-size_mobile
											vb-second-stretch_tablet vb-second-stretch_mobile 
											vb-second-width vb-second-width_tablet vb-second-width_mobile ',
  			'image_second'			=> true,
  			'image_size_second'		=> true,
  			'excerpt_second'		=> true,
			'post_meta_second'		=> true,
			'read_more_second'		=> true,
 		]); 
 			
	} else{
 		 vb_post_module_center([
			'class' 				=> 'vb-second',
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
																Post List Center 20
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_glider_center_20' ) ) {
function vb_post_glider_center_20($count=0){
 
	if($count==1 ){
			
		vb_post_module_center(['class' => 'vb-col-start-1 vb-col-end-3  vb-row-start-1 vb-row-end-3  vb-row-end-2-tab vb-row-end-2-mob vb-grid_1-mob']); 
	
 	}elseif($count==2 ){
 			
		 vb_post_module_center([
			'class' 				=> 'vb-row-start-1 vb-row-end-3
											vb-row-start-2-tab vb-row-end-4-tab
											vb-row-start-2-mob vb-row-end-4-mob
											vb-cof-ratio-2 vb-grid_1-mob 
											vb-second-font-size vb-second-font-size_tablet vb-second-font-size_mobile
											vb-second-stretch_tablet vb-second-stretch_mobile
											vb-second-width vb-second-width_tablet vb-second-width_mobile',
   			'excerpt_second'		=> true,
 			'read_more_second'		=> true,
 		]); 
 			 
 			
	}elseif($count==3 || $count==4 ){
			
		 vb_post_module_center([
			'class' 				=> 'vb-second-font-size vb-second-font-size_tablet vb-second-font-size_mobile
											vb-second-stretch_tablet vb-second-stretch_mobile 
											vb-second-width vb-second-width_tablet vb-second-width_mobile 
											',
			'image_second'			=> true,
			'image_size_second'		=> true,
			'excerpt_second'		=> true,
			'post_meta_second'		=> true,
			'read_more_second'		=> true,
 		]); 
  			
	} else{
		vb_post_module_center([
			'class' 				=> 'vb-second',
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
																Post List Center 21
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////    
if( ! function_exists( 'vb_post_glider_center_21' ) ) {
function vb_post_glider_center_21($count=0){
	
	 if($count==1){
			
		vb_post_module_center(['class' => 'vb-col-start-1 vb-col-end-3  vb-row-start-1 vb-row-end-3 vb-grid_1-tab vb-grid_1-mob']); 
			
 	}elseif($count==2){
			
 		vb_post_module_center([
			'class' 				=> 'vb-col-end-span-2 vb-cof-ratio-half vb-cof-ratio-1-tab vb-cof-ratio-1-mob
											vb-second-font-size vb-second-font-size_tablet vb-second-font-size_mobile
											vb-second-stretch_tablet vb-second-stretch_mobile',
   			'excerpt_second'		=> true,
 			'read_more_second'		=> true,
 		]); 
    		 	 
    }elseif($count==3 || $count==4||$count==5 || $count==6){
			
 		vb_post_module_center([
			'class' 				=> 'vb-second-font-size vb-second-font-size_tablet vb-second-font-size_mobile
			 								vb-second-stretch_tablet vb-second-stretch_mobile',
			'image_second'			=> true,
			'image_size_second'		=> true,
			'excerpt_second'		=> true,
			'post_meta_second'		=> true,
			'read_more_second'		=> true,

 		]);
 			
   	}elseif($count==7){
			
		vb_post_module_center([
			'class' 				=> 'vb-row-start-2 vb-row-end-4 vb-col-start-4 vb-col-end-5 vb-cof-ratio-2
											vb-cof-ratio-1-tab vb-cof-ratio-1-mob
 											vb-second-font-size vb-second-font-size_tablet vb-second-font-size_mobile
											vb-second-stretch_tablet vb-second-stretch_mobile',
														
			'excerpt_second'		=> true,
 			'read_more_second'		=> true,
		]);
			
   	}else{
			
		vb_post_module_center([
			'class' 				=> 'vb-second',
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
																Post List Center 22
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_glider_center_22' ) ) {
function vb_post_glider_center_22($count=0){
 
		
	if($count==1){

		vb_post_module_center(['class' =>  'vb-row-start-1 vb-row-end-3 vb-row-start-1-tab vb-row-end-3-tab
			 									vb-grid_1-mob
 												vb-cof-ratio-2 vb-cof-ratio-1-mob']); 
 
    }elseif($count==2 || $count==3 || $count==4||$count==5 || $count==6){
			
		vb_post_module_center([
			'class' 				=> 'vb-second-font-size vb-second-font-size_tablet vb-second-font-size_mobile
			 								vb-second-width vb-second-width_tablet vb-second-width_mobile
											vb-second-stretch_mobile',
														
			'image_second'			=> true,
			'image_size_second'		=> true,
			'excerpt_second'		=> true,
 			'read_more_second'		=> true,
		]);
 
   	}elseif($count==7){
 
		vb_post_module_center([
			'class' 				=> 'vb-row-start-2 vb-row-end-4 vb-row-start-2-tab vb-row-end-4-tab
										vb-col-start-3 vb-col-end-4  vb-col-start-3-tab vb-col-end-4-tab
										vb-cof-ratio-2 vb-cof-ratio-1-mob
										vb-second-stretch_mobile',
														
 		]);
			 
	}else{
			
		vb_post_module_center([
			'class' 				=> 'vb-second',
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
																Post List Center 23
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_glider_center_23' ) ) {
function vb_post_glider_center_23($count=0){
		
	if($count==1){
			
		vb_post_module_center(['class'		=>'vb-row-start-1 vb-row-end-3 vb-cof-ratio-2 vb-cof-ratio-1-tab vb-cof-ratio-1-mob']);
			
 	}elseif($count==3){
			
		vb_post_module_center(['class' 		=> 'vb-row-start-1 vb-row-end-3 vb-cof-ratio-2 
													vb-col-start-3 vb-col-end-4 
													vb-cof-ratio-2 vb-cof-ratio-1-tab vb-cof-ratio-1-mob'
		]);
			
 	}elseif($count==6){
			
		vb_post_module_center(['class' 		=> 'vb-row-start-2 vb-row-end-4  
													vb-col-start-2 vb-col-end-3 
													vb-cof-ratio-2 vb-cof-ratio-1-tab vb-cof-ratio-1-mob']
		);
			
 	}elseif($count==8){
			
		vb_post_module_center(['class' 		=> 'vb-row-start-2 vb-row-end-4
													vb-col-start-4 vb-col-end-5 
													vb-cof-ratio-2 vb-cof-ratio-1-tab vb-cof-ratio-1-mob']);

	}else if($count==2 || $count==4 || $count==5||$count==7  ){
			
		vb_post_module_center([
			'class' 				=> 'vb-second-width vb-second-width_tablet vb-second-width_mobile
											vb-second-font-size vb-second-font-size_tablet vb-second-font-size_mobile ',
			'image_second'			=> true,
			'image_size_second'		=> true,
			'excerpt_second'		=> true,
			'post_meta_second'		=> true,
			'read_more_second'		=> true,
				
 		]);	
			
			
   	}else {
		
		vb_post_module_center([
			'class' 				=> 'vb-second',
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
																Post List Center 24
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_glider_center_24' ) ) {
function vb_post_glider_center_24($count=0){
 
	if($count==1 ){
		
		vb_post_module_center(['class'		=>'vb-row-start-1 vb-row-end-3 vb-cof-ratio-2 ']);

 	}elseif($count==2 || $count==3   ){
			
		vb_post_module_center([
			'class' 				=> 'vb-second-width vb-second-width_tablet vb-second-width_mobile
											vb-second-font-size vb-second-font-size_tablet vb-second-font-size_mobile ',
			'image_second'			=> true,
			'image_size_second'		=> true,
			'excerpt_second'		=> true,
			'post_meta_second'		=> true,
			'read_more_second'		=> true,
 		]);	
			
	 
 	}else {
		vb_post_module_center([
			'class' 				=> 'vb-second',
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
																Post List Center 25
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_glider_center_25' ) ) {
function vb_post_glider_center_25($count=0){

	if($count==1 ){
			
		vb_post_module_center(['class'		=>'vb-row-start-1 vb-row-end-3 vb-cof-ratio-2 vb-grid_1-mob vb-cof-ratio-1-mob']);
 	
	}elseif($count==2 ){
			
		vb_post_module_center([
			'class' 				=> 'vb-col-end-span-2 vb-cof-ratio-half  vb-cof-ratio-1-mob vb-grid_1-mob',
			'excerpt_second'		=> true,
   			'post_meta_second'		=> true,
			'read_more_second'		=> true,
				
 		]);			
		 
			
	} elseif($count==3 || $count==4 ){
			
		vb_post_module_center([
			'class' 				=> 'vb-second-stretch_mobile',
			'image_second'			=> true,
			'image_size_second'		=> true,
			'excerpt_second'		=> true,
			'post_meta_second'		=> true,
			'read_more_second'		=> true,
 		]);
			
			
 	} else{
		vb_post_module_center([
			'class' 				=> 'vb-second',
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
																Post List Center 26
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_list_center_26' ) ) {
function vb_post_list_center_26($count=0){

	if($count==1 ){

		vb_post_module_center(['class'		=>'vb-row-start-1 vb-row-end-3 vb-cof-ratio-2 vb-grid_1-mob vb-cof-ratio-1-mob']);
		
	}elseif($count==2 || $count==3 ){
			
		vb_post_module_center([
			'class' 				=> 'vb-second-stretch_mobile',
			'image_second'			=> true,
			'image_size_second'		=> true,
			'excerpt_second'		=> true,
			'post_meta_second'		=> true,
			'read_more_second'		=> true,
 		]);
			
 	}elseif($count==4 ){
			
		vb_post_module_center(['class' 		=> 'vb-row-start-1 vb-row-end-3 vb-col-start-3 vb-col-end-4
												vb-cof-ratio-2 vb-grid_1-mob vb-cof-ratio-1-mob'
		]);
			
	} else{
			
		vb_post_module_center([
			'class' 				=> 'vb-second',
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
																Post List Center 27
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_glider_center_27' ) ) {
function vb_post_glider_center_27($count=0){
 
	if($count==1 ){
			
		vb_post_module_center(['class' =>'vb-row-start-1 vb-row-end-3 vb-cof-ratio-2 vb-grid_1-mob vb-cof-ratio-1-mob']);
			
	}elseif($count==2 || $count==3 ||  $count==4 ||  $count==5 ){
			
		vb_post_module_center([
			'class' 				=> 'vb-second-font-size vb-second-font-size_tablet vb-second-font-size_mobile
										vb-second-width vb-second-width_tablet vb-second-width_mobile
										vb-second-stretch_mobile',
			'image_second'			=> true,
			'image_size_second'		=> true,
			'excerpt_second'		=> true,
			'post_meta_second'		=> true,
			'read_more_second'		=> true,

 		]);
		 
	} else{
			
		vb_post_module_center([
			'class' 				=> 'vb-second',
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
																Post List Center 28
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_glider_center_28' ) ) {
function vb_post_glider_center_28($count=0){

	if($count==1 ){
			
		vb_post_module_center(['class'		=>'vb-row-start-1 vb-row-end-3 vb-col-start-2 vb-col-end-3 vb-cof-ratio-2 vb-grid_1-mob vb-cof-ratio-1-mob']);
 
	}elseif($count==2 || $count==3 ||  $count==4 ||  $count==5 ){
			
		vb_post_module_center([
			'class' 				=> 'vb-second-font-size vb-second-font-size_tablet vb-second-font-size_mobile
										vb-second-width vb-second-width_tablet vb-second-width_mobile
										vb-second-stretch_mobile',
			'image_second'			=> true,
			'image_size_second'		=> true,
			'excerpt_second'		=> true,
			'post_meta_second'		=> true,
			'read_more_second'		=> true,

 		]);
	
 	} else{
		vb_post_module_center([
			'class' 				=> 'vb-second',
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
																Post List Center 29
 *//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_glider_center_29' ) ) {
function vb_post_glider_center_29($count=0){

	if($count==5 ){
			
		vb_post_module_center(['class'=>'vb-row-start-1 vb-row-end-3 vb-col-start-3 vb-col-end-4 vb-cof-ratio-2 vb-grid_1-mob vb-cof-ratio-1-mob']);

	}elseif($count==1 || $count==2 ||  $count==3 ||  $count==4 ){
			
				
		vb_post_module_center([
			'class' 				=> 'vb-second-font-size vb-second-font-size_tablet vb-second-font-size_mobile
											vb-second-width vb-second-width_tablet vb-second-width_mobile
											vb-second-stretch_mobile',
			'image_second'			=> true,
			'image_size_second'		=> true,
			'excerpt_second'		=> true,
			'post_meta_second'		=> true,
			'read_more_second'		=> true,
  		]);
 			
	} else{
			
		vb_post_module_center([
			'class' 				=> 'vb-second',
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
																Post List Center 30
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_post_glider_center_30' ) ) {
function vb_post_glider_center_30($count=0){

	if($count==1 ){
  		vb_post_module_center(['class' =>'vb-row-start-1 vb-row-end-3 vb-cof-ratio-2']);

	}elseif($count==4){
		 
		vb_post_module_center([
			'class' 				=> 'vb-row-start-1 vb-row-end-3 vb-row-start-3-tab vb-row-end-5-tab vb-row-start-3-mob vb-row-end-5-mob 
											vb-col-start-3 vb-col-end-4 vb-col-start-1-tab vb-col-end-2-tab vb-col-start-1-mob vb-col-end-2-mob 
											vb-cof-ratio-2',
 
 		]);  
			 
			 
	}elseif($count==2||$count==3 || $count==5|| $count==6){
 
		vb_post_module_center([
			'class' 				=> 'vb-second-width vb-second-width_tablet vb-second-width_mobile
											vb-second-font-size vb-second-font-size_tablet vb-second-font-size_mobile',
 			'excerpt_second'		=> true,
			'post_meta_second'		=> true,
			'read_more_second'		=> true,

 		]);  
	}else{
 		vb_post_module_center([
			'class' 				=> 'vb-second',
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

