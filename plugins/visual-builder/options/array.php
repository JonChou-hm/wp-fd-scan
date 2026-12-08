<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Background Postions
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_background_position_options' ) ) {
add_filter('vb_control_options', 'vb_background_position_options');
function vb_background_position_options($control,$return='') {
	$control['background_position'] = [
		'' => __('Default', 'visual-builder'),
		'center' => __('Center', 'visual-builder'),
	
		'left'				=> is_rtl()?__('Right','visual-builder'):__('Left','visual-builder'), 
		'left top'			=> is_rtl()?__('Right Top','visual-builder'): __('Left Top','visual-builder'), 
		'left bottom'		=> is_rtl()?__('Right Bottom','visual-builder'):__('Left Bottom','visual-builder'), 
		'left center'		=> is_rtl()?__('Right Center','visual-builder'): __('Left Center','visual-builder'), 
		'right' 			=> is_rtl()? __('Left','visual-builder'):__('Right','visual-builder'), 
		'right top'			=> is_rtl()? __('Left Top','visual-builder'): __('Right Top','visual-builder'), 
		'right bottom'		=> is_rtl()? __('Left Bottom','visual-builder'): __('Right Bottom','visual-builder'), 
		'right center'		=> is_rtl()? __('Left Center','visual-builder'): __('Right Center','visual-builder'),
		'top' => __('Top', 'visual-builder'),
		'top center' => __('Top Center', 'visual-builder'),
		'bottom' => __('Bottom', 'visual-builder'),
		'bottom center' => __('Bottom Center', 'visual-builder'),
	];

  	 return !empty($return)?$control['background_position']:$control; 
} 
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Background Repeat
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_background_repeat_options' ) ) {
add_filter('vb_control_options', 'vb_background_repeat_options');
function vb_background_repeat_options($control,$return='') {
   	 $control['background_repeat'] = 
	[
		''					=> __('Default','visual-builder'),
		'no-repeat'			=> __('No Repeat','visual-builder'), 
		'repeat'			=> __('Repeat','visual-builder'),
		'repeat-x'			=> __('Repeat X','visual-builder'),
		'repeat-y'			=> __('Repeat Y','visual-builder'),
	];
	
  	 return !empty($return)?$control['background_repeat']:$control; 

} 
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Background Attachment
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_background_attachment_options' ) ) {
add_filter('vb_control_options', 'vb_background_attachment_options');
function vb_background_attachment_options($control,$return='') {
   	  $control['background_attachment'] = 
	[
		''					=> __('Default','visual-builder'),
  		'scroll'			=> __('Scroll','visual-builder'), 
		'fixed'				=> __('Fixed','visual-builder'),
		'local'				=> __('Local','visual-builder'),
		'local, scroll'		=> __('Local, Scroll','visual-builder'),
		'local,fixed'		=> __('Local, Fixed','visual-builder'),
 	];
	
  	 return !empty($return)?$control['background_attachment']:$control; 
} 
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Background Size
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_background_size_options' ) ) {
add_filter('vb_control_options', 'vb_background_size_options');
function vb_background_size_options($control,$return='') {
   	  $control['background_size'] = 
	[
		''					=> __('Default','visual-builder'),
		'auto'				=> __('Auto','visual-builder'), 
		'cover'				=> __('Cover','visual-builder'), 
		'contain'			=> __('Contain','visual-builder'),
		'custom'			=> __('Custom','visual-builder'),
   		'5%'				=> '5%', 
   		'10%'				=> '10%', 
   		'15%'				=> '15%', 
   		'20%'				=> '20%', 
   		'25%'				=> '25%', 
   		'30%'				=> '30%', 
   		'33%'				=> '33.33%', 
   		'35%'				=> '35%', 
   		'40%'				=> '40%', 
   		'45%'				=> '45%',  
   		'50%'				=> '50%',  
   		'55%'				=> '55%',  
   		'60%'				=> '60%',  
   		'65%'				=> '65%',  
   		'66%'				=> '66.66%',  
   		'70%'				=> '70%',  
   		'75%'				=> '75%',  
   		'80%'				=> '80%',  
   		'85%'				=> '85%',  
   		'90%'				=> '90%',  
   		'95%'				=> '95%',  
   		'100%'				=> '100%',  
   		'105%'				=> '105%',  
   		'110%'				=> '110%',  
   		'115%'				=> '115%',  
   		'120%'				=> '120%',  
	];
	
  	 return !empty($return)?$control['background_size']:$control; 
} 
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Ratio
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_html_tag_options' ) ) {
add_filter('vb_control_options', 'vb_html_tag_options');
function vb_html_tag_options($control,$return='') {
	$control['html_tag'] =
	[
		''		=>	 esc_html__('Default','visual-builder'),				
		'h1'	=> 'h1',						
		'h2' 	=> 'h2',						
		'h3' 	=> 'h3',						
		'h4' 	=> 'h4',						
		'h5' 	=> 'h5',						
		'h6' 	=> 'h6',						
		'p'		=> 'p',						
		'div'	=> 'div',						
		'span'	=> 'span',		
	];
  	 return !empty($return)?$control['html_tag']:$control; 
}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Ratio
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_ratio_options' ) ) {
add_filter('vb_control_options', 'vb_ratio_options');
function vb_ratio_options($control,$return='') {
	$control['ratio'] =
	[
		''							=>	__('Default','visual-builder'),
		'vb-ratio-30'				=>	'10:3',
		'vb-ratio-33'				=>	'3:1',
 		'vb-ratio-40'				=>	'5:2',
		'vb-ratio-45'				=>	'10:9',
		'vb-ratio-50'				=>	'2:1',
		'vb-ratio-56'				=>	'16:9',
		'vb-ratio-60'				=>	'5:3',
		'vb-ratio-66'				=>	'3:2',
		'vb-ratio-75'				=>	'4:3', 
		'vb-ratio-100'				=>	'1:1',
		'vb-ratio-135'				=>	'3:5',
		'vb-ratio-150'				=>	'1:2',
	];
  	 return !empty($return)?$control['ratio']:$control; 
}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Border
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_border_options' ) ) {
add_filter('vb_control_options', 'vb_border_options');
function vb_border_options($control,$return='') {

	$control['border'] =
	[
	
		'width'	=>	array(
						"name"				=> __('Width','visual-builder'),
						"type"				=> "multi_options",
						"side_full_width"	=>true,
						"name_bottom"		=>true,
						"flex"			 	=>true,
						"options"			=>  array(
													'block_start'	=>	array( 
																	"name"				=> __('Top','visual-builder'),			
																	"type"				=> "number",
 																),
													'inline_start'	=>	array( 
																	"name"				=> is_rtl()?__('Right','visual-builder'):__('Left','visual-builder'),		
																	"type"				=> "number",
 																),
													'block_end'=>	array( 
																	"name"				=> esc_html__('Bottom','visual-builder'),			
																	"type"				=> "number",
 																),
													'inline_end'	=>	array( 
																	"name"				=>is_rtl()?__('Left','visual-builder'):__('Right','visual-builder'),		
																	"type"				=> "number",
																),
													'unit'	=>	array( 
																	"name"				=> 	esc_html__('Unit','visual-builder'),
																	"type"				=> "select",
																	"width"				=> "45px",
																	"options"			=>  array(
																								''	=>	'px',
																								'%'	=>	'%', 
																								'em'=>	'em', 
																							),
																),	
													),
					),				
		'style'	=>	array( 
						"name"			=> 	esc_html__('Style','visual-builder'),
 						"type"			=> "select",
  						"options"		=>  array(
												''			=> __('Solid','visual-builder'), 
												'dotted'	=>  __('Dotted','visual-builder'), 
												'dashed'	=>  __('Dashed','visual-builder'), 
												'double'	=>  __('Double','visual-builder'), 
												'groove'	=>  __('Groove','visual-builder'),  
											),
					),			
 		'color'	=>	array( 
						"name"			=> 	esc_html__('Color','visual-builder'),
						"id"			=> "color",
 						"type"			=> "color",
 						"color_picker"			=> true,
					),	
	];
	
	 
  	 return !empty($return)?$control['border']:$control; 
} 
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Border
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_border_gradient_options' ) ) {
add_filter('vb_control_options', 'vb_border_gradient_options');
function vb_border_gradient_options($control,$return='') {

	$control['border_gradient'] =
	[
	
		'width'	=>	array(
						"name"				=> __('Width','visual-builder'),
						"type"				=> "multi_options",
						"side_full_width"	=>true,
						"name_bottom"		=>true,
						"flex"			 	=>true,
						"options"			=>  array(
													'block_start'	=>	array( 
																	"name"				=> __('Top','visual-builder'),			
																	"type"				=> "number",
 																),
													'inline_start'	=>	array( 
																	"name"				=> is_rtl()?__('Right','visual-builder'):__('Left','visual-builder'),		
																	"type"				=> "number",
 																),
													'block_end'=>	array( 
																	"name"				=> esc_html__('Bottom','visual-builder'),			
																	"type"				=> "number",
 																),
													'inline_end'	=>	array( 
																	"name"				=>is_rtl()?__('Left','visual-builder'):__('Right','visual-builder'),		
																	"type"				=> "number",
																),
													'unit'	=>	array( 
																	"name"				=> 	esc_html__('Unit','visual-builder'),
																	"type"				=> "select",
																	"width"				=> "45px",
																	"options"			=>  array(
																								''	=>	'px',
																								'%'	=>	'%', 
																								'em'=>	'em', 
																							),
																),	
													),
					),				
		'style'	=>	array( 
						"name"			=> 	esc_html__('Style','visual-builder'),
 						"type"			=> "select",
  						"options"		=>  array(
												''			=> __('Solid','visual-builder'), 
												'dotted'	=>  __('Dotted','visual-builder'), 
												'dashed'	=>  __('Dashed','visual-builder'), 
												'double'	=>  __('Double','visual-builder'), 
												'groove'	=>  __('Groove','visual-builder'),  
											),
					),			
 		'color'	=>	array( 
						"name"			=> 	esc_html__('Color','visual-builder'),
						"id"			=> "color",
 						"type"			=> "gradient_color",
 						"color_picker"			=> true,
					),	
	];
	
	 
  	 return !empty($return)?$control['border_gradient']:$control; 
} 
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Box Shadow
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_box_shadow_options' ) ) {
add_filter('vb_control_options', 'vb_box_shadow_options');
function vb_box_shadow_options($control,$return='') {
	
	
	$control['shadow'] = 
	[
		'horizontal'	=>	array( 
								"name"			=> esc_html__('Horizontal','visual-builder'),			
								"type"			=> "number",
								"range"			=> true,
								"min"			=> '-100',
								"max"			=> '100',
		),
		'vertical'		=>	array( 
								"name"			=> esc_html__('Vertical','visual-builder'),			
								"type"			=> "number",
								"range"			=> true,
								"min"			=> '-100',
								"max"			=> '100',
		),
		'blur'			=>	array( 
								"name"			=> esc_html__('Blur','visual-builder'),			
								"type"			=> "number",
								"range"			=> true,
								"max"			=> '100',
		),
		'spread'		=>	array( 
								"name"				=> esc_html__('Spread','visual-builder'),			
								"type"				=> "number",
								"range"			=> true,
								"max"			=> '100',
 		),
 		'color'			=> array( 
								"name"				=> esc_html__('Color','visual-builder'),			
								"type"				=> "color",
 						"color_picker"			=> true,
						),
 		'position'		=> array(
								"name"				=> 	esc_html__('Position','visual-builder'),
								"type"				=> "select",
 								"options"			=>  array( 
															""			=> esc_html__('Outset','visual-builder'),
															"inset"		=> esc_html__('Inset','visual-builder'),
														),
						)
	] ;
	 
  	 return !empty($return)?$control['shadow']:$control; 

}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Border Mini
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_border_mini_options' ) ) {
add_filter('vb_control_options', 'vb_border_mini_options');
function vb_border_mini_options($control,$return='') {

	$control['border_mini'] =
	[
		'width'	=>	array(
						"name"				=> __('Width','visual-builder'),
						"type"				=> "number",
 						"unit"	=>'px',
						"range"	=>true,
						"max"	=>'100',
					 
						 
					),					
		'style'	=>	array( 
						"name"			=> 	esc_html__('Style','visual-builder'),
 						"type"			=> "select",
  						"options"		=>  array(
												''			=> __('Solid','visual-builder'), 
												'dotted'	=>  __('Dotted','visual-builder'), 
												'dashed'	=>  __('Dashed','visual-builder'), 
												'double'	=>  __('Double','visual-builder'), 
												'groove'	=>  __('Groove','visual-builder'),  
											),
					),			
 		'color'	=>	array( 
						"name"			=> 	esc_html__('Color','visual-builder'),
						"id"			=> "color",
 						"type"			=> "color",
 						"color_picker"			=> true,
					),	
	];
  	 return !empty($return)?$control['border_mini']:$control; 
} 
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Border Mini
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_border_gradient_mini_options' ) ) {
add_filter('vb_control_options', 'vb_border_gradient_mini_options');
function vb_border_gradient_mini_options($control,$return='') {

	$control['border_gradient_mini'] =
	[
		'width'	=>	array(
						"name"				=> __('Width','visual-builder'),
						"type"				=> "number",
 						"unit"	=>'px',
						"range"	=>true,
						"max"	=>'100',
					 
						 
					),				
 		'color'	=>	array( 
						"name"			=> 	esc_html__('Color','visual-builder'),
  						"type"			=> "gradient_color",
 						"color_picker"	 => true,
					),	
	];
  	 return !empty($return)?$control['border_gradient_mini']:$control; 
} 
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Radius
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_radius_options' ) ) {
add_filter('vb_control_options', 'vb_radius_options');
function vb_radius_options($control,$return='') {

	$control['radius'] =
	[
		'top_left'		=>	array( 
								"name"				=>is_rtl()? esc_html__('Top Right','visual-builder'): esc_html__('Top Left','visual-builder'),			
								"type"				=> "number",
 							),
		'top_right'		=> array( 
								"name"			=> is_rtl()?  esc_html__('Top Left','visual-builder'): esc_html__('Top Right','visual-builder'),
								"type"			=> "number",
 							),
		'bottom_right'	=>	array( 
								"name"			=> is_rtl()?   esc_html__('Bottom Left','visual-builder'):esc_html__('Buttom Right','visual-builder'),			
								"type"			=> "number",
 							),
		'bottom_left'	=>	array( 
								"name"			=>  is_rtl()?  esc_html__('Bottom Right','visual-builder'):esc_html__('Bottom Left','visual-builder'),	
								"type"			=> "number",
 							),
 		'unit'			=>	array( 
								"name"				=> 	esc_html__('Unit','visual-builder'),
								"type"				=> "select",
								"width"				=> "45px",
 								"options"			=>  array(
														''				=>	'px',
														'%'				=>	'%', 
														'em'			=>	'em', 
														),
							),						
		 
	];
 
  	 return !empty($return)?$control['radius']:$control; 
} 
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Radius
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_global_radius_options' ) ) {
add_filter('vb_control_options', 'vb_global_radius_options');
function vb_global_radius_options($control,$return='') {

	$control['global_radius'] =
	[
		''							=> 	esc_html__('Default','visual-builder'),
 		"0px"						=>  '0px',
		"3px"						=> '3px',
		"5px"						=> '5px',
		"7px"						=> '7px',
		"10px"						=> '10px',
		"15px"						=> '15px',
		"20px"						=> '20px',
		"25px"						=> '25px',
		"30px"						=> '30px',
		"1000px"					=> __('Round','visual-builder'),
   		"var(--vb-global-rd)" 		=> 	__('Global Border Radius','visual-builder'),
 		"var(--vb-global-btn-rd)" 	=> 	__('Global Button Border Radius','visual-builder'),

		
		 
	];
  	 return !empty($return)?$control['global_radius']:$control; 
} 
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Padding
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_padding_options' ) ) {
add_filter('vb_control_options', 'vb_padding_options');
function vb_padding_options($control,$return='') {

	$control['padding'] =
	[
		'block_start'	=> array( 
						"name"			=> esc_html__('Top','visual-builder'),			
 						"type"			=> "number",
 						"size_picker"	=> "space_size",						
 						"preview"		=> true,
 					),
		'inline_start'	=>	array( 
						"name"				=>  is_rtl()? esc_html__('Right','visual-builder'):__('Left','visual-builder'),		
 						"preview"			=> true,
 						"size_picker"	=> "space_size",
 						"type"				=> "number",
 					),
		'block_end'=>	array( 
						"name"				=> esc_html__('Bottom','visual-builder'),			
 						"type"				=> "number",
 						"size_picker"	=> "space_size",
 						"preview"			=> true,
 					),
		'inline_end'	=>	array( 
						"name"				=> is_rtl()?esc_html__('Left','visual-builder'):esc_html__('Right','visual-builder'),			
 						"type"				=> "number",
 						"size_picker"	=> "space_size",
 						"preview"			=> true,
  
					),
		'unit'	=>	array( 
						"name"				=> 	esc_html__('Unit','visual-builder'),
						"type"				=> "select",
 						"preview"			=> true,
  						"width"				=> "45px",
						"options"			=>  array(
													''	=>	'px',
													'%'	=>	'%', 
													'em'=>	'em', 
												),
					),					
		 
	];
	 
	return !empty($return)?$control['padding']:$control; 
 } 
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Padding Space
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_padding_space_options' ) ) {
add_filter('vb_control_options', 'vb_padding_space_options');
function vb_padding_space_options($control,$return='') {

	$control['padding_space'] =
	[
		'block_start'	=> array( 
						"name"			=> esc_html__('Top','visual-builder'),			
 						"type"			=> "select",
 						"options"			=>  !empty($return)?vb_space_size_options([],true):"space_size",
  						"width"				=> "150px",
 						"size_picker"	=> "space_size",
 						"preview"		=> true,
 					),
		'inline_start'	=>	array( 
						"name"				=>   is_rtl()? esc_html__('Right','visual-builder'):__('Left','visual-builder'),	
 						"type"				=> "select",
 						"options"			=>  !empty($return)?vb_space_size_options([],true):"space_size",
  						"width"				=> "150px",
 						"size_picker"	=> "space_size",
 						"preview"			=> true,
  					),
		'block_end'=>	array( 
						"name"				=> esc_html__('Bottom','visual-builder'),			
 						"type"				=> "select",
 						"options"			=>  !empty($return)?vb_space_size_options([],true):"space_size",
 						"size_picker"	=> "space_size",
  						"width"				=> "150px",
 						"preview"			=> true,
 					),
		'inline_end'	=>	array( 
						"name"				=> is_rtl()?esc_html__('Left','visual-builder'):esc_html__('Right','visual-builder'),	
  						"type"				=> "select",
 						"options"			=>  !empty($return)?vb_space_size_options([],true):"space_size",
  						"width"				=> "150px",
 						"size_picker"	=> "space_size",
 						"preview"			=> true,
  
					),
 				
		 
	];
  	 return !empty($return)?$control['padding_space']:$control; 
} 
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Padding horizontal
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_padding_horizontal_options' ) ) {
add_filter('vb_control_options', 'vb_padding_horizontal_options');
function vb_padding_horizontal_options($control,$return='') {

	$control['padding_horizontal'] =
	[
 
		'inline_start'	=>	array( 
						"name"			=>   is_rtl()? esc_html__('Right','visual-builder'):__('Left','visual-builder'),	
 						"preview"			=> true,
 						"type"				=> "number",
 						"size_picker"	=> "space_size",
 					),
	'inline_end'	=>	array( 
						"name"				=> is_rtl()?esc_html__('Left','visual-builder'):esc_html__('Right','visual-builder'),		
 						"type"				=> "number",
 						"size_picker"	=> "space_size",
 						"preview"			=> true,
  
					),
		'unit'	=>	array( 
						"name"				=> 	esc_html__('Unit','visual-builder'),
						"type"				=> "select",
						"width"				=> "auto",
						"preview"			=> true,
						"width"		=> "45px",
						"options"			=>  array(
													''	=>	'px',
													'%'	=>	'%', 
													'em'=>	'em', 
												),
					),					
		 
	];
  	 return !empty($return)?$control['background_position']:$control; 
} 
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Background Repeat
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_between_options' ) ) {
add_filter('vb_control_options', 'vb_between_options');
function vb_between_options($control,$return='') {
	$control['between'] = 
	[
		""				=> 	esc_html__('Default','visual-builder'),

		"0px" 	=> '0px',
		"2px" 	=> '2px', 
		"5px" 	=> '5px', 
		"10px" 	=> '10px', 
		"15px" 	=> '15px', 
		"20px" 	=> '20px', 
		"30px" 	=> '30px', 
		"40px" 	=> '40px', 
		"50px" 	=> '50px', 
		"60px" 	=> '60px',
					
 	];
	
  	 return !empty($return)?$control['between']:$control; 
} 
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Background Repeat
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_gap_options' ) ) {
add_filter('vb_control_options', 'vb_gap_options');
function vb_gap_options($control,$return='') {
	$control['gap'] = 
	[
		'column'		=> array( 
								"name"			=> __('Column','visual-builder'),			
								"type"			=> "number",
								"unit"			=> "px",
							),
		'row'			=> array( 
								"name"			=> __('Row','visual-builder'),			
								"type"			=> "number",
								"unit"			=> "px",
 						),
 	];
	
  	 return !empty($return)?$control['background_position']:$control; 
} 
}



/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Background Repeat
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_animation_options' ) ) {
add_filter('vb_control_options', 'vb_animation_options');
function vb_animation_options($control,$return='') {
	
	$control['animation']=
	[
		'' 							=> __('Default','visual-builder'), 
		'none' 							=> __('None','visual-builder'), 
		'fade' 						=> __('Fade','visual-builder'), 
		'fade-up' 					=> __('Fade Up','visual-builder'), 
		'fade-down'					=> __('Fade down','visual-builder'), 
		'fade-left' 				=> is_rtl() ? __('Fade Right','visual-builder'): __('Fade Left','visual-builder'), 
		'fade-right' 				=> is_rtl() ? __('Fade Left','visual-builder'):__('Fade Right','visual-builder'), 
		'flip-up' 					=> __('Flip Up','visual-builder'),
		'flip-down'					=> __('Flip Down','visual-builder'),
		'flip-left'					=> is_rtl() ? __('Flip Right','visual-builder'):__('Flip Left','visual-builder'),
		'flip-right'				=> is_rtl() ? __('Flip Left','visual-builder'):__('Flip Right','visual-builder'),
		'slide-up' 					=> __('Slide Up','visual-builder'),
		'slide-down'				=> __('Slide Down','visual-builder'),
		'slide-left'				=> is_rtl() ? __('Slide Right','visual-builder'):__('Slide Left','visual-builder'),
		'slide-right'				=> is_rtl() ? __('Slide Left','visual-builder'):__('Slide Right','visual-builder'),	
		'zoom-in'					=> __('Zoom In','visual-builder'),
		'zoom-in-up'				=> __('Zoom In Up','visual-builder'),
		'zoom-in-down'				=> __('Zoom In Down','visual-builder'),
		'zoom-in-left'				=> is_rtl() ? __('Zoom In Right','visual-builder'): __('Zoom In Left','visual-builder'),
		'zoom-in-right'				=> is_rtl() ? __('Zoom In Left','visual-builder'):__('Zoom In Right','visual-builder'), 
		'zoom-out'					=> __('Zoom Out','visual-builder'),
		'zoom-out-up'				=> __('Zoom Out Up','visual-builder'),
		'zoom-out-down'				=> __('Zoom Out Down','visual-builder'),
		'zoom-out-left'				=> is_rtl() ? __('Zoom Out Right','visual-builder'):__('Zoom Out Left','visual-builder'),
		'zoom-out-right'			=> is_rtl() ? __('Zoom Out Left','visual-builder'):__('Zoom Out Right','visual-builder'),
  	];

  	 return !empty($return)?$control['animation']:$control; 
 
} 
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Background Repeat
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_url_options' ) ) {
add_filter('vb_control_options', 'vb_url_options');
function vb_url_options($control,$return='') {
   	 $control['url'] = 
	[
 		'is_external'	=> array( 
								"name"			=> __('Open in new window','visual-builder'),			
								"type"			=> "checkbox",
  							),
		'nofollow'		=> array( 
								"name"			=> __('Add nofollow','visual-builder'),			
								"type"			=> "checkbox",
  							),
			 
 	];
	
  	 return !empty($return)?$control['url']:$control; 
} 
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Background Repeat
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_text_align_options' ) ) {
add_filter('vb_control_options', 'vb_text_align_options');
function vb_text_align_options($control,$return='') {
	
	if($return==='elementor'){
 		return [
			'' 				=>   'eicon-ban',
			
			'start' 		=> is_rtl() ?'eicon-text-align-right':'eicon-text-align-left',
			'center' 		=>  'eicon-text-align-center',
			'end' 			=>  is_rtl() ? 'eicon-text-align-left':'eicon-text-align-right',
			'justify' 		=>   'eicon-text-align-justify',
  		];
	}else{
		$control['text_align'] = 
		[
			''				=> 'none',		
			'start'				=> 'text-start',		
			'center'			=> 'text-center',
			'end'				=> 'text-end',
			'justify'			=> 'text-justify',
		];
	}
	

  	 return !empty($return)?$control['text_align']:$control; 
} 
}

/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Background Repeat
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Background Repeat
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_align_between_options' ) ) {
add_filter('vb_control_options', 'vb_align_between_options');
function vb_align_between_options($control,$return='') {
	
	if($return==='elementor'){
 		return [
			'' 				=>   'eicon-ban',
			'start'			=> is_rtl() ? 'eicon-align-end-h':'eicon-align-start-h',
			'center'		=>  'eicon-align-center-h',
			'end'			=>  is_rtl() ? 'eicon-align-start-h':'eicon-align-end-h',
			'space-between' =>  'eicon-align-stretch-h',
  		];
	}else{
		$control['align_between'] = 
		[
			''				=> 'none',		
			'start'				=> 'horizontal-start',		
			'center'			=> 'horizontal-center',
			'end'				=> 'horizontal-end',
			'space-between'		=> 'horizontal-space-between',
		];
	}
	

  	 return !empty($return)?$control['align_between']:$control; 
} 
}
 
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Background Repeat
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_align_options' ) ) {

add_filter('vb_control_options', 'vb_align_options');
function vb_align_options($control,$return='') {
	if($return==='elementor'){
		return  [
				'' =>  'eicon-ban',
 				'start' =>  is_rtl() ? 'eicon-align-end-h': 'eicon-align-start-h',
 				'center' => 'eicon-align-center-h',
 				'end' =>  is_rtl() ? 'eicon-align-start-h':'eicon-align-end-h',
 				 
 		];
	}else{
		$control['align'] = 
		[
			''				=> 'none',		
			'start'				=> 'text-start',		
			'center'			=> 'text-center',
			'end'				=> 'text-end',
 		];
	}
	

  	 return !empty($return)?$control['align']:$control; 
}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Background Repeat
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_vertical_options' ) ) {

add_filter('vb_control_options', 'vb_align_vertical_options');
function vb_align_vertical_options($control,$return='') {
	if($return==='elementor'){
		return  [
				'' =>  'eicon-ban',
 				'start' =>  'eicon-align-start-v',
 				'center' => 'eicon-align-center-v',
 				'end' => 'eicon-align-end-v',
 				 
 		];
	}else{
		$control['align_vertical'] = 
		[
			''				=> 'none',		
			'start'				=> 'text-top',		
			'center'			=> 'text-middle',
			'end'				=> 'text-bottom',
 		];
	}
	

  	 return !empty($return)?$control['align_vertical']:$control; 
}
}

/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Background Repeat
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_nav_layout_options' ) ) {
add_filter('vb_control_options', 'vb_nav_layout_options');
function vb_nav_layout_options($control,$return='') {
 
		$control['nav_layout'] = 
		[
			'start'			=> is_rtl()?VISUALBUILDER_DIR.'framework/assets/image/nav-layout/layout-end.jpg':VISUALBUILDER_DIR.'framework/assets/image/nav-layout/layout-start.jpg',
			'top'			=> VISUALBUILDER_DIR.'framework/assets/image/nav-layout/layout-top.jpg',
			'end'			=> is_rtl()?VISUALBUILDER_DIR.'framework/assets/image/nav-layout/layout-start.jpg':VISUALBUILDER_DIR.'framework/assets/image/nav-layout/layout-end.jpg',
 		];
 	

  	 return !empty($return)?$control['nav_layout']:$control; 
}
}
 
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Nav Box
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_nav_box_options' ) ) {
add_filter('vb_control_options', 'vb_nav_box_options');
function vb_nav_box_options($control,$return='') {
 
		$control['nav_box'] = 
		[
			'none'		=>is_rtl()? VISUALBUILDER_DIR.'framework/assets/image/nav-layout/nav_none_rtl.jpg': VISUALBUILDER_DIR.'framework/assets/image/nav-layout/nav_none.jpg',
			'boxed'		=> is_rtl()?VISUALBUILDER_DIR.'framework/assets/image/nav-layout/nav_boxed_rtl.jpg': VISUALBUILDER_DIR.'framework/assets/image/nav-layout/nav_boxed.jpg',
 		];
 	

  	 return !empty($return)?$control['nav_box']:$control; 
}
}
 
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Nav Box
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_nav_icon_box_options' ) ) {
add_filter('vb_control_options', 'vb_nav_icon_box_options');
function vb_nav_icon_box_options($control,$return='') {
 
		$control['nav_icon_box'] = 
		[
			'none'		=> VISUALBUILDER_DIR.'framework/assets/image/nav-layout/icon_none.jpg',
			'boxed'		=> VISUALBUILDER_DIR.'framework/assets/image/nav-layout/icon_boxed.jpg'
 		];
 	

  	 return !empty($return)?$control['nav_icon_box']:$control; 
}
}
 
 
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Background Repeat
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 if( ! function_exists( 'vb_float_align_options' ) ) {
add_filter('vb_control_options', 'vb_float_align_options');
function vb_float_align_options($control,$return='') {
   	 $control['float_align'] = 
	[
		''					=> 'none',		
		'inline-start'		=> 'text-start',		
		'none'				=> 'text-center',
		'inline-end'		=> 'text-end',
  	];
	

  	 return !empty($return)?$control['float_align']:$control; 
}
}

/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Background Repeat
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 if( ! function_exists( 'vb_align_content_options' ) ) {
add_filter('vb_control_options', 'vb_align_content_options');
function vb_align_content_options($control,$return='') {
	if($return=='elementor'){
	 return [
				'' 		  	=> 'eicon-ban',
 				'start'		=> is_rtl()? 'eicon-align-end-h' :'eicon-align-start-h',
 				'center'	=>  'eicon-align-center-h',
 				'end'		=>   is_rtl()? 'eicon-align-start-h' :'eicon-align-end-h',
 				'space-between' =>  'eicon-align-stretch-h',
  		];
	}else{
   	 $control['align_content'] = 
	[
		''					=> 'none',		
		'start'				=> 'horizontal-start',		
		'center'			=> 'horizontal-center',
		'end'				=> 'horizontal-end',
		'space-between'		=> 'horizontal-space-between',
		'space-around'		=> 'horizontal-space-around',
		'space-evenly'		=> 'horizontal-space-evenly',
  	];
	}
  	 return !empty($return)?$control['align_content']:$control; 
}
}

/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Background Repeat
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_text_shadow_options' ) ) {
add_filter('vb_control_options', 'vb_text_shadow_options');
function vb_text_shadow_options($control,$return='') {
	$control['text_shadow'] = 
	[
		'horizontal'	=>	array( 
								"name"			=> esc_html__('Horizontal','visual-builder'),			
								"type"			=> "number",
								"range"			=> true,
								"min"			=> '-100',
								"max"			=> '100',
  							),
		'vertical'		=>	array( 
								"name"			=> esc_html__('Vertical','visual-builder'),			
 								"type"			=> "number",
  								"range"			=> true,
  								"min"			=> '-100',
  								"max"			=> '100',
  							),
		'blur'			=>	array( 
								"name"			=> esc_html__('Blur','visual-builder'),			
 								"type"			=> "number",
  								"range"			=> true,
   								"max"			=> '100',
  							),
 		 
		'color'			=>	array( 
								"name"			=> esc_html__('Color','visual-builder'),			
 								"type"			=> "color",
 								"color_picker"	=>true,
  							),
 		 
 			  
 	];
	
  	 return !empty($return)?$control['text_shadow']:$control; 
} 
}

/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Background Repeat
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_text_stroke_options' ) ) {
add_filter('vb_control_options', 'vb_text_stroke_options');
function vb_text_stroke_options($control,$return='') {
   	  $control['text_stroke'] = 
	[
		'size'			=>	array( 
								"name"			=> esc_html__('Stroke','visual-builder'),			
 								"type"			=> "number",
 								"range"			=> true,
 								"max"			=> '5',
							),
			 
		'color'			=>	array( 
								"name"			=> esc_html__('Color','visual-builder'),			
 								"type"			=> "color",
 								"color_picker"	=>true,
  							),
 		 
 			  
 	];
	

  	 return !empty($return)?$control['text_stroke']:$control; 
} 
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Background Repeat
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_font_weight_options' ) ) {
add_filter('vb_control_options', 'vb_font_weight_options');
function vb_font_weight_options($control,$return='') {
   	  $control['font_weight'] = 
	[
  		 ''				=>	__('Default','visual-builder'), 
 		 '100'			=>	__('100 (Thin)','visual-builder'), 
   		 '200'			=> __('200 (Extra Light)','visual-builder'), 
   		 '300'			=> __('300 (Light)','visual-builder'), 
   		 '400'			=> __('400 (Normal)','visual-builder'), 
   		 '500'			=> __('500 (Medium)','visual-builder'), 
   		 '600'			=> __('600 (Semi Bold)','visual-builder'), 
   		 '700'			=> __('700 (Bold)','visual-builder'), 
   		 '800'			=> __('800 (Extra Bold)','visual-builder'), 
   		 '900'			=> __('900 (Black)','visual-builder'), 
   		 'normal'			=> __('Normal','visual-builder'), 
   		 'bold'			=> __('Bold','visual-builder'), 
   			  
 	];
	

  	 return !empty($return)?$control['font_weight']:$control; }
} 

/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Background Repeat
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_icon_weight_options' ) ) {
add_filter('vb_control_options', 'vb_icon_weight_options');
function vb_icon_weight_options($control,$return='') {
   	  $control['icon_weight'] = 
	[
  		 ''				=>	__('Default','visual-builder'), 
 		 '0.01em'			=>	__('0.01em','visual-builder'),  
 		 '0.02em'			=>	__('0.02em','visual-builder'),  
 		 '0.03em'			=>	__('0.03em','visual-builder'),  
 		 '0.04em'			=>	__('0.04em','visual-builder'),  
 		 '0.05em'			=>	__('0.05em','visual-builder'),  
 		 '0.06em'			=>	__('0.06em','visual-builder'),  
 		 '0.07em'			=>	__('0.07em','visual-builder'),  
 		 '0.08em'			=>	__('0.08em','visual-builder'),  
 		 '0.09em'			=>	__('0.09em','visual-builder'),  
 		 '0.1em'			=>	__('0.1em','visual-builder'),  
 		 '0.12em'			=>	__('0.12em','visual-builder'),  
 		 '0.14em'			=>	__('0.14em','visual-builder'),  
 		 '0.16em'			=>	__('0.16em','visual-builder'),  
 		 '0.18em'			=>	__('0.18em','visual-builder'),  
 		 '0.2em'			=>	__('0.2em','visual-builder'),  
   			  
 	];
	

  	 return !empty($return)?$control['font_weight']:$control; }
} 

/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Background Repeat
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_text_transform_options' ) ) {
add_filter('vb_control_options', 'vb_text_transform_options');
function vb_text_transform_options($control,$return='') {
   	  $control['text_transform'] = 
	[
  		 ''				=>	__('Default','visual-builder'), 
 		 'uppercase'			=>	__('Uppercase','visual-builder'), 
   		 'lowercase'			=> __('Lowercase','visual-builder'), 
   		 'capitalize'			=> __('Capitalize','visual-builder'), 
   		 'normal'			=> __('Normal','visual-builder'), 
 
   			  
 	]; 

  	 return !empty($return)?$control['text_transform']:$control; } 
}

/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Background Repeat
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_font_style_options' ) ) {
add_filter('vb_control_options', 'vb_font_style_options');
function vb_font_style_options($control,$return='') {
	$control['font_style'] = 
	[
		''				=>	__('Default','visual-builder'), 
 		 'normal'			=>	__('Normal','visual-builder'), 
   		 'italic'			=> __('Italic','visual-builder'), 
   		 'oblique'			=> __('Oblique','visual-builder'), 
  	]; 
  	 return !empty($return)?$control['font_style']:$control; 
} 
}

/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Background Repeat
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_space_size_options' ) ) {
add_filter('vb_control_options', 'vb_space_size_options');
function vb_space_size_options($control,$return='') {
	$control['space_size'] = 
	[
		''				=>	__('Default','visual-builder'), 
 
 		 'var(--vb-sp-xs)'			=>	__('Extra Small (Repsonsive)','visual-builder'), 
   		 'var(--vb-sp-s)'			=> __('Small (Repsonsive)','visual-builder'), 
    	 'var(--vb-sp-m)'			=> __('Medium (Repsonsive)','visual-builder'), 
   		 'var(--vb-sp-l)'			=> __('Large (Repsonsive)','visual-builder'), 
   		 'var(--vb-sp-xl)'			=> __('Extra Large (Repsonsive)','visual-builder'), 
   		 'var(--vb-sp-xxl)'			=> __('XX-Large (Repsonsive)','visual-builder'), 
  	]; 
  	 return !empty($return)?$control['space_size']:$control; 
} 
}

/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Background Repeat
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_font_size_options' ) ) {
add_filter('vb_control_options', 'vb_font_size_options');
function vb_font_size_options($control,$return='') {
	$control['font_size'] = 
	[
	
		''				=>	__('Default','visual-builder'), 
		/*
		'11px'		=> __('11px','visual-builder'), 
		'12px'		=> __('12px','visual-builder'), 
		'13px'		=> __('13px','visual-builder'), 
		'14px'		=> __('14px','visual-builder'), 
		'15px'		=> __('15px','visual-builder'), 
		'16px'		=> __('16px','visual-builder'), 
		'17px'		=> __('17px','visual-builder'), 
		'18px'		=> __('18px','visual-builder'), 
		'19px'		=> __('19px','visual-builder'), 
		'20px'		=> __('20px','visual-builder'), */


		'var(--vb-fn-sz-xs)'		=>	__('Extra Small','visual-builder'), 
		'var(--vb-fn-sz-s)'			=> __('Small','visual-builder'), 
		'var(--vb-fn-sz-m)'			=> __('Medium','visual-builder'), 
		'var(--vb-fn-sz-l)'			=> __('Large','visual-builder'), 
		'var(--vb-fn-sz-xl)'		=> __('Extra Large','visual-builder'), 
		'var(--vb-fn-sz-xxl)'		=> __('XX-Large','visual-builder'), 
		'var(--vb-p-fn-sz)'			=> __('Paragraph','visual-builder'), 
		'var(--vb-h6-fn-sz)'		=> __('Heading 6','visual-builder'), 
		'var(--vb-h5-fn-sz)'		=> __('Heading 5','visual-builder'), 
		'var(--vb-h4-fn-sz)'		=> __('Heading 4','visual-builder'), 
		'var(--vb-h3-fn-sz)'		=> __('Heading 3','visual-builder'), 
		'var(--vb-h2-fn-sz)'		=> __('Heading 2','visual-builder'), 
		'var(--vb-h1-fn-sz)'		=> __('Heading 1','visual-builder'), 
		
		'var(--vb-global-fn-sz)'			=> __('Custom Paragraph','visual-builder'), 
		'var(--vb-custom-h6-fn-sz)'		=> __('Custom Heading 6','visual-builder'), 
		'var(--vb-custom-h5-fn-sz)'		=> __('Custom Heading 5','visual-builder'), 
		'var(--vb-custom-h4-fn-sz)'		=> __('Custom Heading 4','visual-builder'), 
		'var(--vb-custom-h3-fn-sz)'		=> __('Custom Heading 3','visual-builder'), 
		'var(--vb-custom-h2-fn-sz)'		=> __('Custom Heading 2','visual-builder'), 
		'var(--vb-custom-h1-fn-sz)'		=> __('Custom Heading 1','visual-builder'), 
 		
		
		
  	]; 
  	 return !empty($return)?$control['font_size']:$control; 
} 
}


/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Background Repeat
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_line_height_options' ) ) {
add_filter('vb_control_options', 'vb_line_height_options');
function vb_line_height_options($control,$return='') {
	$control['line_height'] = 
	[
	
		''				=>	__('Default','visual-builder'), 
 
 
 		'var(--vb-li-ht-sm)'			=> __('Small','visual-builder').' '.__('Line Height','visual-builder'), 
		'var(--vb-p-li-ht)'			=> __('Paragraph','visual-builder').' '.__('Line Height','visual-builder'), 
		'var(--vb-h6-li-ht)'		=> __('Heading 6','visual-builder').' '.__('Line Height','visual-builder'),
		'var(--vb-h5-li-ht)'		=> __('Heading 5','visual-builder').' '.__('Line Height','visual-builder'),
		'var(--vb-h4-li-ht)'		=> __('Heading 4','visual-builder').' '.__('Line Height','visual-builder'),
		'var(--vb-h3-li-ht)'		=> __('Heading 3','visual-builder').' '.__('Line Height','visual-builder'), 
		'var(--vb-h2-li-ht)'		=> __('Heading 2','visual-builder').' '.__('Line Height','visual-builder'),
		'var(--vb-h1-li-ht)'		=> __('Heading 1','visual-builder').' '.__('Line Height','visual-builder'), 
 		
  	]; 
  	 return !empty($return)?$control['font_size']:$control; 
} 
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Background Repeat
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_icon_size_options' ) ) {
add_filter('vb_control_options', 'vb_icon_size_options');
function vb_icon_size_options($control,$return='') {
	$control['icon_size'] = 
	[
	
		''				=>	__('Default','visual-builder'), 
		/*
		'11px'		=> __('11px','visual-builder'), 
		'12px'		=> __('12px','visual-builder'), 
		'13px'		=> __('13px','visual-builder'), 
		'14px'		=> __('14px','visual-builder'), 
		'15px'		=> __('15px','visual-builder'), 
		'16px'		=> __('16px','visual-builder'), 
		'17px'		=> __('17px','visual-builder'), 
		'18px'		=> __('18px','visual-builder'), 
		'19px'		=> __('19px','visual-builder'), 
		'20px'		=> __('20px','visual-builder'), */


		'0.8em'		=>	'0.8em', 
		'0.9em'		=>	'0.9em', 
		'1em'		=>	'1em', 
		'1.1em'		=>	'1.1em', 
		'1.2em'		=>	'1.2em', 
		'1.25em'	=>	'1.25em', 
		'1.3em'		=>	'1.3em', 
		'1.4em'		=>	'1.4em', 
		'1.4em'		=>	'1.4em', 

 		
		
		
  	]; 
  	 return !empty($return)?$control['font_size']:$control; 
} 
}

/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Background Repeat
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_text_decoration_options' ) ) {
add_filter('vb_control_options', 'vb_text_decoration_options');
function vb_text_decoration_options($control,$return='') {
	$control['text_decoration'] = 
	[
		''						=>	__('Default','visual-builder'), 
		'underline'			=>	__('Underline','visual-builder'), 
		'overline'				=> __('Overline','visual-builder'), 
		'line-through'			=> __('Line Through','visual-builder'), 
		'none'					=> __('None','visual-builder'), 
   	]; 

  	 return !empty($return)?$control['text_decoration']:$control; } 
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Background Repeat
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_object_position_options' ) ) {
add_filter('vb_control_options', 'vb_object_position_options');
function vb_object_position_options($control,$return='') {
   	  $control['object_position'] = 
	[
  		 ''						=>	__('Default','visual-builder'), 
 		 'center center'		=>	__('Center Center','visual-builder'), 
   		 'center left'			=> __('Center Left','visual-builder'), 
   		 'center right'			=> __('Center Right','visual-builder'), 
   		 'top center'			=> __('Top Center','visual-builder'), 
   		 'top left'				=> __('Top Left','visual-builder'), 
   		 'top right'			=> __('Top Right','visual-builder'), 
   		 'bottom center'		=> __('Bottom Center','visual-builder'), 
   		 'bottom left'			=> __('Bottom Left','visual-builder'), 
   		 'bottom right'			=> __('Bottom Right','visual-builder'), 
 		 
  	]; 
  	 return !empty($return)?$control['object_position']:$control; 
} 
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Background Repeat
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_separator_options' ) ) {
add_filter('vb_control_options', 'vb_separator_options');
function vb_separator_options($control,$return='') {
	$control['separator'] = 
	[
		''=>__('Default','visual-builder'),
		'none'=>__('None','visual-builder'),
		'space'=>__('Space','visual-builder'),
		"separator_1"=>__(',','visual-builder'),
		"separator_2"=>__('/','visual-builder'),
		"separator_3"=>__('-','visual-builder'),
		"separator_4"=>__('|','visual-builder'),
   	]; 

  	 return !empty($return)?$control['separator']:$control;
} 
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Background Repeat
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_all_image_sizes' ) ) {
add_filter('vb_control_options', 'vb_all_image_sizes');
  function vb_all_image_sizes($control,$return='') {
    global $_wp_additional_image_sizes;
    $default_image_sizes = get_intermediate_image_sizes();

    foreach ( $default_image_sizes as $size ) {
        $image_sizes[ $size ][ 'width' ] = intval( get_option( "{$size}_size_w" ) );
        $image_sizes[ $size ][ 'height' ] = intval( get_option( "{$size}_size_h" ) );
        $image_sizes[ $size ][ 'crop' ] = get_option( "{$size}_crop" ) ? get_option( "{$size}_crop" ) : false;
    }

    if ( isset( $_wp_additional_image_sizes ) && count( $_wp_additional_image_sizes ) ) {
        $image_sizes = array_merge( $image_sizes, $_wp_additional_image_sizes );
    } 
	 
 	$image = array( ''	=>	esc_html__('Default','visual-builder'));
 	
  	foreach ($image_sizes as $key => $value) {
     	$image[esc_html($key)] = esc_html($key).' '.$value['width'].' x '.$value['height'];
	}	
 	$image['full'] = esc_html__('Full','visual-builder');
	 
 	$control['image_size'] = $image;

  	 return !empty($return)?$control['image_size']:$control; 
	
}
}
 
 
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																Post Type
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_get_post_types' ) ) {
function vb_get_post_types() {
 	$post_type=array();

	if(!empty(get_post_type_object( 'post' )->labels->singular_name)){
		$post_type['post'] =get_post_type_object('post' )->labels->singular_name;	
	}
	
	if(!empty(get_post_type_object( 'page' )->labels->singular_name)){
		$post_type['page'] =get_post_type_object('page' )->labels->singular_name;	
	}
 
	if(!empty(get_post_type_object( 'product' )->labels->singular_name)){
		$post_type['product'] =get_post_type_object('product' )->labels->singular_name;	
	}
 
	return $post_type;	
}
}

/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Background Repeat
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_column_carousel_options' ) ) {
add_filter('vb_control_options', 'vb_column_carousel_options');
function vb_column_carousel_options($control,$return='') {
	$dragscroll=__('Dragscroll','visual-builder');
	$control['column_carousel'] = 
	[ 
 		'' 				 => __('Default','visual-builder'),
		'1' 				 => '1',
		'2' 				 => '2',
		'3' 				 => '3',
		'4' 				 => '4',
		'5' 				 => '5',
		'6' 				 => '6',
		'7' 				 => '7',
		'8' 				 => '8',
		'9' 				 => '9',
		'10' 				 => '10',
		'11' 				 => '11',
		'12' 				 => '12',
 		'50px' 					 => '50px '.$dragscroll,
  		'75px' 				 	 => '75px '.$dragscroll,
  		'100px' 				 => '100px '.$dragscroll,
 		'125px' 				 => '125px '.$dragscroll,
  		'150px' 				 => '150px '.$dragscroll,
 		'175px' 				 => '175px '.$dragscroll,
 		'200px' 				 => '200px '.$dragscroll,
 		'225px' 				 => '225px '.$dragscroll,
 		'250px' 				 => '250px '.$dragscroll,
 		'300px' 				 => '300px '.$dragscroll,
 		'350px' 				 => '350px '.$dragscroll,
 		'400px' 				 => '400px '.$dragscroll,
 		'450px' 				 => '450px '.$dragscroll,
 		'500px' 				 => '500px '.$dragscroll,
 		 
 	];
	
  	 return !empty($return)?$control['column_carousel']:$control; 
} 
}

/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Background Repeat
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_column_width_options' ) ) {
add_filter('vb_control_options', 'vb_column_width_options');
function vb_column_width_options($control,$return='') {
 	$control['column_width'] = 
	[ 
 		'' 				 => __('Default','visual-builder'),
		'1' 				 => '1',
		'2' 				 => '2',
		'3' 				 => '3',
		'4' 				 => '4',
		'5' 				 => '5',
		'6' 				 => '6',
		'7' 				 => '7',
		'8' 				 => '8',
		'9' 				 => '9',
		'10' 				 => '10',
		'11' 				 => '11',
		'12' 				 => '12',
 		'50px' 					 => '50px',
  		'75px' 				 	 => '75px',
  		'100px' 				 => '100px',
 		'125px' 				 => '125px',
  		'150px' 				 => '150px',
 		'175px' 				 => '175px',
 		'200px' 				 => '200px',
 		'225px' 				 => '225px',
 		'250px' 				 => '250px',
 		'300px' 				 => '300px',
 		'350px' 				 => '350px',
 		'400px' 				 => '400px',
 		'450px' 				 => '450px',
 		'500px' 				 => '500px',
 		 
 	];
	
  	 return !empty($return)?$control['column_width']:$control; 
} 
}

/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Background Repeat
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 