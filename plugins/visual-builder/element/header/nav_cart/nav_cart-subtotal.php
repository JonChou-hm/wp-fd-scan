<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Nav Cart - Subtotal
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
 	$option['tab_group'][__('Subtotal','visual-builder')]=array(
		 'or_fold'	=>	array(
 		 					'show' =>'subtotal'
  						 ),
 
	 );
	 
	$option['subtotal_heading']=
	[
		"name"					=> __('Subtotal Style','visual-builder'),
		"type"					=> "heading",
		"group"					=>  __('Subtotal','visual-builder'),
		 
	]; 	
  	$option['subtotal_margin']= 
	[
		"name"					=> __('Subtotal Margin Top','visual-builder'),
		"type"					=> "size",
 		"unit"					=> [''=>'px','em'=>'em','%'=>'%' ],
 		"range"					=>  true,
 		"max"					=>  100,
 		"range_em"				=>  true,
 		"max_em"				=>  10,
 		"step_em"				=>  0.1,
 		"range_%"				=>  true,
 		"max_%"					=>  200,
 		"step_%"				=>  1,
  		"preview"				=>true,
		"group"					=>  __('Subtotal','visual-builder'),
  	];		
		
	$option['subtotal_padding']= 
	[
			"name"					=> __('Subtotal Padding','visual-builder'),
			"type"					=> "multi_options" ,
			"name_bottom"			=> true,
			"side_full_width"		=> true,
			"flex"		 		=> true,
			"preview"				=> true,
 			"options"				=> 'padding' ,
		"group"					=>  __('Subtotal','visual-builder'),
	];		
 
	$option['subtotal_align']=
	[
		"name"					=> __('Alignment','visual-builder'),
   		"type"					=> "choose",
  		"preview"				=> true,
 		"group"					=>  __('Subtotal','visual-builder'),
 		"options"				=>   array(
										''				=> 'none',		
										'start'				=> 'text-start',		
										'center'			=> 'text-center',
										'end'				=> 'text-end',
										'space-between'				=> 'text-justify',
 									),
  	];
	$option['subtotal_border']= [
			"name"					=> __('Subtotal Border','visual-builder'),
			"type"					=> "popover",
			"preview"				=>true,
			"side_full_width" 	 		=>true,
 			"options"				=>  'border',	
			"group"					=>  __('Subtotal','visual-builder'),
	]; 	
   
   
 	$option['subtotal_color']=
	[
		"name"					=> __('Subtotal Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
		"separator"				=> 'before',
		 
		"group"					=>  __('Subtotal','visual-builder'),

	]; 
	$option['subtotal_typography']=
	 [
		"name"				=> __('Subtotal Typography','visual-builder'),
   		"type"				=> "popover",
  		"preview"			=> true,
  		"side_full_width"		=> true,
		"group"					=>  __('Subtotal','visual-builder'),
  		"options"			=> 'typography_mini',
 
  	];		
 
 	$option['subtotal_price_color']=
	[
		"name"					=> __('Subtotal Price Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
		"separator"				=> 'before',
		"group"					=>  __('Subtotal','visual-builder'),

	]; 	
 
 
  
   
	$option['subtotal_price_typography']=
	 [
		"name"				=> __('Subtotal Price Typography','visual-builder'),
   		"type"				=> "popover",
  		"preview"			=> true,
  		"side_full_width"		=> true,
		"group"					=>  __('Subtotal','visual-builder'),
  		"options"			=> 'typography_mini',
 
  	];		
	
