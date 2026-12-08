<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Comment Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_comment_style_options' ) ) {
add_filter('vb_control_options', 'vb_comment_style_options');
function vb_comment_style_options($control) {
 	$option['comment_style_heading']= 
	[
		"name"					=> __('Comments Style','visual-builder'),
		"type"					=> "heading",
	];	
	foreach (vb_repsonsive_array() as $id =>$responsive) {
	$option["comment_between{$id}"]=
	[
		"name"					=> __('Space Between','visual-builder'),
		"type"					=> "number",
		"preview"				=> true,
		"unit"					=> 'px',
		"responsive"			=> $responsive,
		"range"					=> true,
		"max"					=> '100',
		"group"					=> __('Comments Style','visual-builder') ,
		"size_picker"			=> 'space_size' ,
			
 	];	
	 
	}	
	$option['comment_box_style']=
	[
 		"name"					=> __('Comment Box Style','visual-builder'),
		"type"					=> 'toggle',
		"icon"					=> 'vb_icn_style',
		"prefix"				=> 'comment_',
 		'options'				=> 'box_normal_mini_style',	
		"group"					=> __('Comments Style','visual-builder') ,
		 
   	];
	
	$option['comment_box_style']['add_options'][4]['comment_reply_background']=
	[
		"name"					=> __('Reply Background Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
		"group"					=> __('Comments Style','visual-builder') ,
		"color_picker"					=> true ,
 	]; 
	   
 	
 	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Avatar Style
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/	

 
	$option['avatar_style']=
	[
		"name"					=> __('Author Image Style','visual-builder') ,
   		"type"					=> "toggle",
		"preview"				=> 	true,
  		"options"				=> "avatar_style", 
		"icon"					=> 'vb_icn_style',
		"group"					=> __('Comments Style','visual-builder') ,
		"remove_options"		=> ['avatar_style_start','avatar_style_heading','avatar_style_end'],
  	];		
 
 
 	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Author  
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/	
	$content['author_color']= array( 
		"name"					=> __('Author Name Color','visual-builder'),
   		"type"					=> "color",
  		"preview"				=> true,
		"group"					=> __('Comments Style','visual-builder') ,
		"color_picker"					=> true ,
	); 
	 
 
	$content['author_typography']=
	[
		"name"					=> __('Author Name Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"			=> true,
		"options"				=> 'typography',
 		"group"					=> __('Comments Style','visual-builder') ,
   	];		
 	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Date  
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/	
	foreach (vb_repsonsive_array() as $id =>$responsive) {
 	$content["date_space{$id}"]=
	[
		"name"					=> __('Date Space','visual-builder'),
		"type"					=> "size",
 		"unit"					=> [''=>'px','em'=>'em','%'=>'%' ],
 		"range"					=>  true,
 		"max"					=>  '100',
 		"range_em"				=>  true,
 		"max_em"				=> '10',
 		"step_em"				=> '0.1',
 		"range_%"				=>  true,
 		"max_%"					=>  '200',
 		"step_%"				=>  '1',
 		"separator"				=>  'before',
   		"responsive"			=> $responsive,
		"preview"				=> true,
  		"group"					=> __('Comments Style','visual-builder') ,
		"size_picker"					=> 'space_size' ,
		
  	];	
  	}	
 	
	$content['date_color']= array( 
		"name"					=> __('Date Color','visual-builder'),
   		"type"					=> "color",
  		"preview"				=> true,
  		"group"					=> __('Comments Style','visual-builder') ,
		"color_picker"					=> true ,
	); 
	
	
	$content['date_typography']=
	[
		"name"					=> __('Date Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"			=> true,
		"options"				=> 'typography',
 		"group"					=> __('Comments Style','visual-builder') ,
   	];	  
 	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Rating  
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/	
 	foreach (vb_repsonsive_array() as $id =>$responsive) {
	$content["rating_star_size{$id}"]=
	[
		"name"					=> __('Rating Size','visual-builder'),
		"type"					=> "size",
 		"unit"					=> [''=>'px','em'=>'em'  ],
 		"range"					=>  true,
 		"max"					=>  '100',
 		"range_em"				=>  true,
 		"max_em"				=> '10',
 		"step_em"				=> '0.1',
 		"range_%"				=>  true,
 		"max_%"					=>  '200',
 		"step_%"				=>  '1',
 		"separator"				=>  'before',
   		"responsive"			=> $responsive,
		"preview"				=> true,
  		"group"					=> __('Comments Style','visual-builder') ,
		"size_picker"					=> 'font_size' ,
		
   	];	
 	
	$content['rating_star_color']= 
	[
		"name"					=> __('Rating Star Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
  		"group"					=> __('Comments Style','visual-builder') ,
		"color_picker"					=> true ,
 	]; 
	$content['rating_star_empty_color']=
	[
		"name"					=> __('Rating Empty Star Color','visual-builder'),
   		"type"					=> "color",
  		"preview"				=> true,
  		"group"					=> __('Comments Style','visual-builder') ,
		"color_picker"					=> true ,
	];	 
	}
 	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Comment Content  
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/	
	foreach (vb_repsonsive_array() as $id =>$responsive) {
 	$content["comment_space{$id}"]=
	[
		"name"					=> __('Comment Content Space','visual-builder'),
		"type"					=> "size",
 		"unit"					=> [''=>'px','em'=>'em','%'=>'%' ],
 		"range"					=>  true,
 		"max"					=>  '100',
 		"range_em"				=>  true,
 		"max_em"				=> '10',
 		"step_em"				=> '0.1',
 		"range_%"				=>  true,
 		"max_%"					=>  '200',
 		"step_%"				=>  '1',
   		"responsive"			=> $responsive,
		"preview"				=> true,
 		"separator"				=>  'before',
		"size_picker"					=> 'space_size' ,
  		"group"					=> __('Comments Style','visual-builder') ,
  	];	
  	}	
 	
 

	$content['comment_color']= array( 
		"name"					=> __('Comment Content Color','visual-builder'),
   		"type"					=> "color",
  		"preview"				=> true,
   		"group"					=> __('Comments Style','visual-builder') ,
		"color_picker"					=> true ,

	); 
	
	
	$content['comment_typography']=
	[
		"name"					=> __('Comment Content Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"			=> true,
   		"options"				=> 'typography',
 		"group"					=> __('Comments Style','visual-builder') ,
   	];	
		 
 	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Reply Content  
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/	
	foreach (vb_repsonsive_array() as $id =>$responsive) {
 	$content["reply_space{$id}"]=
	[
		"name"					=> __('Reply Space','visual-builder'),
		"type"					=> "size",
 		"unit"					=> [''=>'px','em'=>'em','%'=>'%' ],
 		"range"					=>  true,
 		"max"					=>  '100',
 		"range_em"				=>  true,
 		"max_em"				=> '10',
 		"step_em"				=> '0.1',
 		"range_%"				=>  true,
 		"max_%"					=>  '200',
 		"step_%"				=>  '1',
   		"responsive"			=> $responsive,
		"preview"				=> true,
 		"separator"				=>  'before',
		"size_picker"					=> 'space_size' ,
  		"group"					=> __('Comments Style','visual-builder') ,
  	];	
  	}	
 
	$content['reply_color']= array( 
		"name"					=> __('Reply Color','visual-builder'),
   		"type"					=> "color",
  		"preview"				=> true,
  		"group"					=> __('Comments Style','visual-builder') ,
		"size_picker"					=> 'space_size' ,
	); 
	
	
	$content['reply_typography']=
	[
		"name"					=> __('Reply Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"		=> true,
   		"options"				=> 'typography',
 		"group"					=> __('Comments Style','visual-builder') ,
   	];	
		 
 
	$option['comment_content_style']=
	[
		"name"					=> __('Content Style','visual-builder'),
		"type"					=> "toggle",
		"group"					=> __('Comments Style','visual-builder') ,
		"options"				=> $content,
		"icon"					=> 'vb_icn_style',
   	];
	
  	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Pagenation Style
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/	


 	$option['pagination_style']=
	[
		"name"					=>  __('Pagination Style','visual-builder'),
		"type"					=> "toggle",
		"preview"				=> 	true,
		"prefix"				=> 	'pagination_',
		"icon"					=> 'vb_icn_style',
		"group"					=> __('Comments Style','visual-builder') ,
		"options"				=> "button_height_style", 
		"remove_options"		=> array(
									'pagination_style_start',
									'pagination_style_end',
									'pagination_style_heading',
									'pagination_icon_hover_color',
									'pagination_icon_size',
 									'pagination_icon_space',
									'pagination_icon_position',
									'pagination_typography_second'
									), 
		 
	];	 
 
	$control['comment_style']=$option;
  	 return $control; 

}
}
 