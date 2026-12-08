<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Menu Section Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_menu_section_options' ) ) {
add_filter('vb_menu_options', 'vb_menu_section_options');
function vb_menu_section_options($global) {
 	 
	$global['section'] = 
	[
		'name'					=> 	esc_html__('Section','visual-builder'),
		'classes'					=> 	'vb-menu-depth-1 vb-menu-remove-options',
		'type'					=>  'container',

  		
   	]; 
	
 	$option=[]; 
  	$image= VISUALBUILDER_DIR.'framework/assets/image/column/';
	$option['column']=
	[	
 		"name"					=> __('Column','visual-builder'),
 		"type"					=> "radio_image",
  		"preview"				=> true,
 		"column_width"			=> 	 '100px',
		"column_400"			=> 	 '3',
		"column_500"			=> 	 '3',
		"column_700"			=> 	 '4',
		"column_900"			=> 	 '5',
		"column_1200"			=> 	'6',
		"default"				=> 	'1',
   		"options" 				=>  array( 
										'1'				=> $image.'1.jpg',
										'2' 			=> $image.'2.jpg',
										'3' 			=> $image.'3.jpg',
										'2-3_1-3'		=> is_rtl() ? $image.'1-3_2-3.jpg' : $image.'2-3_1-3.jpg',
										'1-3_2-3' 		=> is_rtl() ? $image.'2-3_1-3.jpg' : $image.'1-3_2-3.jpg',
										
										'4' 			=> $image.'4.jpg',
										'3-4_1-4'		=> is_rtl() ? $image.'1-4_3-4.jpg' : $image.'3-4_1-4.jpg',
										'1-4_3-4'		=> is_rtl() ? $image.'3-4_1-4.jpg' : $image.'1-4_3-4.jpg',
										'2-4_1-4_1-4'	=> is_rtl() ? $image.'1-4_1-4_2-4.jpg' : $image.'2-4_1-4_1-4.jpg',
										'1-4_2-4_1-4'	=>  $image.'1-4_2-4_1-4.jpg',
										'1-4_1-4_2-4'		=> is_rtl() ? $image.'2-4_1-4_1-4.jpg' : $image.'1-4_1-4_2-4.jpg',

										
										'5'				=> $image.'5.jpg',
										'4-5_1-5'		=> is_rtl() ? $image.'1-5_4-5.jpg' : $image.'4-5_1-5.jpg',
										'1-5_4-5'		=> is_rtl() ? $image.'4-5_1-5.jpg' : $image.'1-5_4-5.jpg',
										'3-5_2-5'		=> is_rtl() ? $image.'2-5_3-5.jpg' : $image.'3-5_2-5.jpg',
										'2-5_3-5'		=> is_rtl() ? $image.'3-5_2-5.jpg' : $image.'2-5_3-5.jpg',
										
										'6'				=> $image.'6.jpg',
										'5-6_1-6'		=> is_rtl() ? $image.'1-6_5-6.jpg' : $image.'5-6_1-6.jpg',
										'1-6_5-6'		=> is_rtl() ? $image.'5-6_1-6.jpg' : $image.'1-6_5-6.jpg',
										
										
  									 
																											
   								), 
    ];  
	$option["between"]=
	[
		"name"					=> __('Space Between','visual-builder'),
		"type"					=> "number",
		"unit"					=> 'px',
		"range"					=> true,
		"max"					=> '100',
 	];					
	$option["padding"]= 
	[
		"name"					=> __('Padding','visual-builder'),
		"type"					=> "multi_options",
		"name_bottom"			 =>true,
		"flex"		 			=>true,
		"number_set"			=>true,	
		"options"				=> 'padding',
 	];	
				
 	$global['section']['options']=$option;
     return $global;
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Menu Section Start
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_menu_section_start_config' ) ) {
add_filter('vb_menu_start_section', 'vb_menu_section_start_config', 10, 4);
function vb_menu_section_start_config($item,$depth,$args,$id) {
	$data= vb_decode(vb_menu_data($item,'vb_data'),'dt');
	$new_data=vb_menu_section_data($item,$data);
  	echo '<div class="vb-menu-section vb-menu-section-'.esc_attr(vb_menu_data($item,'ID')).' vb-grid-columns_'.esc_attr(vb_empty($new_data,'column','1')).'">';
  	echo '<div class="vb-menu-section-middle">';
 	vb_menu_section_style_css($item,$depth,$args,$data);
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Menu Section End
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_menu_section_end_config' ) ) {
add_filter('vb_menu_end_section', 'vb_menu_section_end_config',10, 3);
function vb_menu_section_end_config($item,$depth,$args) {
  echo "</div>";
  echo "</div>";

} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Menu Section Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_menu_section_style_css' ) ) {
function vb_menu_section_style_css($item,$depth,$args,$data=[]) {
	$fallback= !empty($args->fallback_cb)?$args->fallback_cb:'';
 	$wrapper=vb_empty($fallback,'wrapper').' .vb-menu-section-'.vb_menu_data($item,'ID');
 
	$css='';
	$item_css="";
	
 	$new_data=vb_menu_section_data($item,$data);

 	$item_css.=vb_var_unit('--vb-menu-gap',$new_data,'between','px');
	$item_css.=vb_var_padding('--vb-menu-sec-pd',$new_data,'padding','px');

	$css.=vb_item_css($wrapper,$item_css);
 	
	 if(!empty($css)){
 		echo '<style>'.wp_kses($css,vb_kses()).'</style>';	
 
	 }
}
}


/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Menu Section Start
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_menu_section_data' ) ) {
function vb_menu_section_data($item,$data=[]) {

    if (!is_array($data)) {
        $data = [];
    }

	$new_data=$data;
 	$column = vb_menu_data($item,'hexwp_menu_sub_column');
	if($column =='1-1') $new_data['column']='1';
	if($column =='1-2') $new_data['column']= '2';
	if($column =='1-3') $new_data['column']= '3';
	if($column =='2-3') $new_data['column']= '2-3_1-3';
	if($column =='1-3-2-3') $new_data['column']= '1-3_2-3';
	if($column =='1-4') $new_data['column']= '4';
	if($column =='3-4') $new_data['column']= '3-4_1-4';
	if($column =='1-4-3-4') $new_data['column']= '1-4_3-4'; 
	if($column =='4-5') $new_data['column']= '5'; 
	if($column =='4-5') $new_data['column']= '4-5_1-5'; 
	if($column =='3-5') $new_data['column']= '3-5_2-5'; 
	if($column =='2-5-3-5') $new_data['column']= '2-5_3-5'; 
	if($column =='1-6') $new_data['column']= '6'; 
	if($column =='5-6') $new_data['column']= '5-6_1-6'; 
	if($column =='1-6-5-6') $new_data['column']= '1-6_5-6'; 
	if($column =='1-7') $new_data['column']= ''; 
	if($column =='1-8') $new_data['column']= ''; 
	
	if(vb_empty($data,'column')){
		$new_data['column'] =vb_empty($data,'column','1');
	}

 
	$new_data['padding']=[];
 	$new_data['padding']['block_start'] =vb_menu_data($item,'hexwp_menu_padding_top');
 	$new_data['padding']['block_end'] =vb_menu_data($item,'hexwp_menu_padding_bottom');
 	$new_data['padding']['inline_start'] =vb_menu_data($item,'hexwp_menu_padding_left');
 	$new_data['padding']['inline_end'] =vb_menu_data($item,'hexwp_menu_padding_right'); 
	
	$padding=vb_empty($data,'padding');
	$top= vb_isset($padding,'block_start');
	$bottom= vb_isset($padding,'block_end');
	$left=vb_isset($padding,'inline_start');		
	$right= vb_isset($padding,'inline_end');
	if(is_numeric($top) ||
		is_numeric($left) || 
		is_numeric($bottom) || 
		is_numeric($right)){
 		$new_data['padding'] =$padding;
	}
	
	
	$new_data['between']= vb_menu_data($item,'hexwp_menu_gap');
	if(vb_empty($data,'between')){
		$new_data['between'] =vb_empty($data,'between');
	}
 
	
	return $new_data;
 
}
}