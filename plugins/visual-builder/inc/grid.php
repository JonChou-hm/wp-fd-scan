<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
																		
																 Item List Class
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_item_list_class' ) ) {
function vb_item_list_class($data='',$type='',$dragscroll=''){
	$class='';
 	$layout =vb_empty($data,'layout','top');
 	if($layout=='start' || $layout=='top' || $layout=='end'|| $layout=='center' ){
 		$grid = floatval(vb_empty($data,'grid',3));
		$grid_tablet = floatval(vb_empty($data,'grid_tablet',vb_grid_responsive($grid,'tablet',$type)));
		$grid_mobile = floatval(vb_empty($data,'grid_mobile',vb_grid_responsive($grid,'mobile',$type)));
		
		if(!empty(vb_column_width_class($data,'desktop',$dragscroll))){
  			$class.=vb_column_width_class($data,'desktop',$dragscroll);
		}else{
  			$class.=' vb-flex vb-grid_'.$grid.' ' ;
		} 
		
		if(!empty(vb_column_width_class($data,'tablet',$dragscroll))){
  			$class.=vb_column_width_class($data,'tablet',$dragscroll);
		}else{
  			$class.=' vb-flex-tab vb-grid_'.$grid_tablet.'-tab ' ;
		} 
		
		if(!empty(vb_column_width_class($data,'mobile',$dragscroll))){
  			$class.=vb_column_width_class($data,'mobile',$dragscroll);
		}else{
  			$class.=' vb-flex-mob vb-grid_'.$grid_mobile.'-mob ';
		} 	
		
   		$class.=vb_column_width_class($data,'custom',$dragscroll);
		
		
		
	}else if($layout==='glider_start'){
		$class =vb_glider_start_class($data);	 	 
			
	}elseif($layout==='glider_end'){
		$class =vb_glider_end_class($data);	 	 
			
	}elseif($layout==='glider_top'){
 		$class =vb_glider_top_class($data);	 	 
 		 
	}elseif($layout==='glider_center'){
 		$class =vb_glider_center_class($data);	 	 
	
	}elseif($layout==='glider_top_start'){
		$class =vb_glider_top_start_class($data);	 	 
	
	}elseif($layout==='glider_top_end'){
		$class =vb_glider_top_end_class($data);	 	 
	
	}elseif($layout==='glider_center_start'){
		$class =vb_glider_center_start_class($data);	 	 
	
	}elseif($layout==='glider_center_end'){
		$class =vb_glider_center_end_class($data);	 
			 
	} elseif($layout==='glider_center_top'){
		$class =vb_glider_center_top_class($data);	
		 	 
	} 
	
	
	return  $class;  
}
}  
if( ! function_exists( 'vb_column_width_class' ) ) {
function vb_column_width_class($data='',$return='',$dragscroll=''){
	$class='';
	$grid=vb_empty($data,'grid');
	$grid_tablet=vb_empty($data,'grid_tablet');
	$grid_mobile=vb_empty($data,'grid_mobile');

	$desktop_class='';
	$tablet_class='';
	$mobile_class='';
	$custom_class='';
	if(vb_empty($data,'hide_scrollbar') && !empty($dragscroll)){
		$custom_class.=' vb-hide-scrollbar ';
	}	
 	if (strpos($grid, 'px')!==false) {
		if(!empty($dragscroll)){
 			$desktop_class=' vb-dragscroll vb-grid_'.$grid.' ';
 		}else{
 			$desktop_class=' vb-flex-width vb-grid_'.$grid.' ';
 		}
 		
		if($grid=='500px'){
			$grid_tablet=vb_empty($data,'grid_tablet','450px');
			$grid_mobile=vb_empty($data,'grid_mobile','400px');
  			
		}elseif($grid=='450px'){
			$grid_tablet=vb_empty($data,'grid_tablet','400px');
			$grid_mobile=vb_empty($data,'grid_mobile','350px');
			
		}elseif($grid=='400px'){
			$grid_tablet=vb_empty($data,'grid_tablet','350px');
			$grid_mobile=vb_empty($data,'grid_mobile','300px');
			
		}elseif($grid=='350px'){
			$grid_tablet=vb_empty($data,'grid_tablet','300px');
			$grid_mobile=vb_empty($data,'grid_mobile','250px');
			
		}elseif($grid=='300px'){
			$grid_tablet=vb_empty($data,'grid_tablet','250px');
			$grid_mobile=vb_empty($data,'grid_mobile','250px');
			
		}elseif($grid=='250px'){
			$grid_tablet=vb_empty($data,'grid_tablet','225px');
			$grid_mobile=vb_empty($data,'grid_mobile','225px');
			
		}else {
			$grid_tablet=vb_empty($data,'grid_tablet',$grid);
			$grid_mobile=vb_empty($data,'grid_mobile',$grid);
			
		} 
  	} 
	
	if (strpos($grid_tablet, 'px')!==false) {
		
		if(!empty($dragscroll)){
			$tablet_class=' vb-dragscroll-tab vb-grid_'.$grid_tablet.'-tab ';
 		}else{
			$tablet_class=' vb-flex-width-tab vb-grid_'.$grid_tablet.'-tab ';
 		}
		
		if($grid=='500px'){
			$grid_mobile=vb_empty($data,'grid_tablet','450px');
   			
		}elseif($grid=='450px'){
 			$grid_mobile=vb_empty($data,'grid_tablet','350px');
			
		}elseif($grid=='400px'){
 			$grid_mobile=vb_empty($data,'grid_tablet','450px');
			
		}elseif($grid=='350px'){
			$grid_mobile=vb_empty($data,'grid_tablet','300px');
			
		}elseif($grid=='300px'){
			$grid_mobile=vb_empty($data,'grid_tablet','250px');
  		}else {
 			$grid_mobile=vb_empty($data,'grid_mobile',$grid_tablet);
			
		} 
		
 	} 
	if (strpos($grid_mobile, 'px')!==false) {
		if(!empty($dragscroll)){
			$mobile_class=' vb-dragscroll-mob vb-grid_'.$grid_mobile.'-mob ';
 		}else{
			$mobile_class=' vb-flex-width-mob vb-grid_'.$grid_mobile.'-tab ';
 		}
		
  	} 
	if($return=='desktop'){
		return $desktop_class;	
	}elseif($return=='tablet'){
		return $tablet_class;	
	}elseif($return=='mobile'){
		return $mobile_class;	
	} elseif($return=='custom'){
		return $custom_class;	
	}else{
		return  $desktop_class.' '.$tablet_class.' '.$mobile_class.' '.$custom_class;  
	}
}
}  
if( ! function_exists( 'vb_dragscroll_responsive' ) ) {
function vb_dragscroll_responsive($desktop='500px'){
	$class='';
  
	
	if($res==='tablet'){
		return $tablet;
	}elseif($res==='mobile'){
		return $mobile;
	}
	
	return  $class;  
}
}  
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
																		
																Grid Responsive
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_grid_responsive' ) ) {
function vb_grid_responsive($grid=1,$res='tablet',$type=''){
	if($grid==1){
		if($type=='gallery'){
			$tablet=1;
			$mobile=1;
		}else{
			$tablet=1;
			$mobile=1;
		}
	}else if($grid==2){
		
		if($type=='gallery'){
			$tablet=2;
			$mobile=2;
		}else{
			$tablet=2;
			$mobile=1;
		}
		
	}else if($grid==3){
		if($type=='gallery'){
			$tablet=3;
			$mobile=3;
		}else{
			$tablet=3;
			$mobile=1;
		}
	 
		
	}else if($grid==4){
		if($type=='gallery'){
			$tablet=4;
			$mobile=4;
		}else{
			$tablet=2;
			$mobile=1;
		}
		
	}else if($grid==5){
		if($type=='gallery'){
			$tablet=5;
			$mobile=4;
		}else{
			$tablet=3;
			$mobile=2;
		}
		
	}else if($grid==6){
		if($type=='gallery'){
			$tablet=6;
			$mobile=4;
		}else{
			$tablet=3;
			$mobile=2;
		}
 
		
	}else if($grid==7){
		
		if($type=='gallery'){
			$tablet=5;
			$mobile=4;
		}else{
			$tablet=4;
			$mobile=2;
		}
 
		
	}else if($grid==8){
		
		
		if($type=='gallery'){
			$tablet=6;
			$mobile=4;
		}else{
			$tablet=4;
			$mobile=2;
		}
	}else if($grid==9){
		
		if($type=='gallery'){
			$tablet=6;
			$mobile=4;
		}else{
			$tablet=5;
			$mobile=2;
		}
	}else if($grid==10){
		if($type=='gallery'){
			$tablet=8;
			$mobile=4;
		}else{
			$tablet=6;
			$mobile=3;
		}
	}else if($grid==11){
		if($type=='gallery'){
			$tablet=8;
			$mobile=4;
		}else{
			$tablet=5;
			$mobile=3;
		}
	}else if($grid==12){
		if($type=='gallery'){
			$tablet=8;
			$mobile=4;
		}else{
			$tablet=6;
			$mobile=3;
		}
	}else{
		
		$tablet=1;
		$mobile=1;
		
	}
	if($res==='tablet'){
		return $tablet;
	}elseif($res==='mobile'){
		return $mobile;
	}
	
	
}
}