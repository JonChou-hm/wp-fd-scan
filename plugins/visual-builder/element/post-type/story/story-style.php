<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
 
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Story Style
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
	 
 
 	$story_box['story_backdrop']=
	[
		"name"					=> __('BackDrop Color','visual-builder'),
   		"type"					=> "color",
		"color_picker"			=>true,
   		"group"					=> __('Story Style','visual-builder'),
		
  	];				 
 
	  
	foreach (vb_repsonsive_array() as $id =>$responsive) {
 	$story_box['story_box_height'.$id]=
	[
		"name"					=> __('Height','visual-builder'),
   		"type"					=> "size",
		"unit"					=> array(''=>'%','px'=>'px'),
		"range"					=> true,
		"max"					=> '100',
		"range_px"				=> true,
		"max_px"				=> '1500',
   		"preview"				=> true,
  		"responsive"			=> $responsive,
   		"group"					=> __('Story Style','visual-builder'),
  	];				 
 
 	$story_box['story_box_max_height'.$id]=
	[
		"name"					=> __('Max Height','visual-builder'),
   		"type"					=> "size",
		"unit"					=> array(''=>'%','px'=>'px'),
		"range"					=> true,
		"max"					=> '100',
		"range_px"				=> true,
		"max_px"				=> '1500',
   		"preview"				=> true,
  		"responsive"			=> $responsive,
   		"group"					=> __('Story Style','visual-builder'),
  	];
	
	$story_box['story_box_ratio'.$id]=
	[
		"name"					=> __('Ratio','visual-builder'),
   		"type"					=> "number",
   		"preview"				=> 	true,
  		"range"					=> true, 
  		"max"					=> '2', 
		"step"					=> '0.01',
  		"responsive"			=> $responsive,
		"group"					=> __('Story Style','visual-builder'),
  	];		
	}
	
	$story_box['story_box_covor_style']=
	[
		"name"					=> __('Cover','visual-builder'),
		"prefix"				=> "story_box_", 
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"group"					=>  __('Story Style','visual-builder'),
   		"options"				=> "prefix_normal_style", 
   		"remove_options"		 => array(
 										'story_box_color',
										'story_box_icon_color',
										'story_box_text_stroke',
										'story_box_text_shadow',
									), 
  	];	  
	$story_box['story_box_covor_style']['change_options']['story_box_background']['type']='color';


	$option['story_box_style']= 
	[
		"name"					=> __('Story Box Style','visual-builder'),
 		"type"					=> "according",
  		"group"					=>  __('Story Style','visual-builder'),
  		"options"				=>  $story_box,
  	];	
	
	
	
 
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Story Content Style
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
	 
	
	 

 			
	$content['story_primary_color']=
	[
		"name"					=> __('Primary Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
		"color_picker"			=>true,
   		"group"					=> __('Story Style','visual-builder'),
	]; 	
	$content['story_title_color']=
	[
		"name"					=> __('Title Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
		"color_picker"			=>true,
		"separator"				=>'before',
   		"group"					=> __('Story Style','visual-builder'),
	]; 	
	$content['story_title_typography']=
	[
		"name"					=> __('Title Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"			=> true,
 		"options"				=>  'typography',		
   		"group"					=> __('Story Style','visual-builder'),
   	];	 
	
	$content['story_excerpt_color']=
	[
		"name"					=> __('Excerpt Color','visual-builder'),
		"type"					=> "color",
		"color_picker"			=>true,
		"preview"				=> true,
		"separator"				=>'before',
   		"group"					=> __('Story Style','visual-builder'),
	]; 	
 
	$content['story_excerpt_typography']=
	[
		"name"					=> __('Excerpt Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"side_full_width"			=> true,
 		"options"				=>  'typography',		
   		"group"					=> __('Story Style','visual-builder'),
   	];	
	$content['story_time_color']=
	[
		"name"					=> __('Time Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
		"color_picker"			=>true,
		"separator"				=>'before',
   		"group"					=> __('Story Style','visual-builder'),
	]; 	 
  
  
		
	$content['story_icon_color']=
	[
		"name"					=> __('Icon Color','visual-builder'),
		"type"					=> "color",
		"color_picker"			=>true,
		"preview"				=> true,
		"separator"				=>'before',
   		"group"					=> __('Story Style','visual-builder'),
	]; 	 
	 
	$content['story_liked_color']=
	[
		"name"					=> __('Liked Icon Color','visual-builder'),
		"type"					=> "color",
		"color_picker"			=>true,
		"preview"				=> true,
		"group"					=> __('Story Style','visual-builder'),
	]; 	 
	 
	
	foreach (vb_repsonsive_array() as $id =>$responsive) {
	$content['story_play_size'.$id]=
	[
		"name"					=>  __('Play Icon Size','visual-builder'),
		"type"					=> "size",
		"unit"					=> [''=>'px','em'=>'em' ],
		"range"					=> true,
		"max"					=> '200',
		"range_em"				=> true,
		"max_em"				=>  '10',
		"step_em"				=>  '0.1',
		"responsive"			=> $responsive,
		"preview"				=> true,
		"size_picker"			=> 'font_size',	
   		"group"					=> __('Story Style','visual-builder'),
	];
 	$content['story_sound_size'.$id]=
	[
		"name"					=>  __('Sound Icon Size','visual-builder'),
		"type"					=> "size",
		"unit"					=> [''=>'px','em'=>'em' ],
		"range"					=> true,
		"max"					=> '200',
		"range_em"				=> true,
		"max_em"				=>  '10',
		"step_em"				=>  '0.1',
		"responsive"			=> $responsive,
		"preview"				=> true,
		"size_picker"			=> 'font_size',	
   		"group"					=> __('Story Style','visual-builder'),
	];
 	$content['story_arrow_size'.$id]=
	[
		"name"					=>  __('Arrows Icon Size','visual-builder'),
		"type"					=> "size",
		"unit"					=> [''=>'px','em'=>'em' ],
		"range"					=> true,
		"max"					=> '200',
		"range_em"				=> true,
		"max_em"				=>  '10',
		"step_em"				=>  '0.1',
		"responsive"			=> $responsive,
		"preview"				=> true,
		"size_picker"			=> 'font_size',	
   		"group"					=> __('Story Style','visual-builder'),
	];
 	$content['story_close_size'.$id]=
	[
		"name"					=>  __('Close Icon Size','visual-builder'),
		"type"					=> "size",
		"unit"					=> [''=>'px','em'=>'em' ],
		"range"					=> true,
		"max"					=> '200',
		"range_em"				=> true,
		"max_em"				=>  '10',
		"step_em"				=>  '0.1',
		"responsive"			=> $responsive,
		"preview"				=> true,
		"size_picker"			=> 'font_size',	
   		"group"					=> __('Story Style','visual-builder'),
	];
 	$content['story_like_size'.$id]=
	[
		"name"					=>  __('Like Icon Size','visual-builder'),
		"type"					=> "size",
		"unit"					=> [''=>'px','em'=>'em' ],
		"range"					=> true,
		"max"					=> '200',
		"range_em"				=> true,
		"max_em"				=>  '10',
		"step_em"				=>  '0.1',
		"responsive"			=> $responsive,
		"preview"				=> true,
		"size_picker"			=> 'font_size',	
   		"group"					=> __('Story Style','visual-builder'),
	];
	
	}
	$option['story_content_style']= 
	[
		"name"					=> __('Story Content Style','visual-builder'),
		"type"					=> "according",
   		"group"					=> __('Story Style','visual-builder'),
   		"options"				=> $content,
 		
  	];	
	
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																Story Button Style
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////  
	 
 	$option['story_button_style']=
	[
		"name"					=>  __('Story Button Style','visual-builder'),
		"type"					=> "according",
		"preview"				=> 	true,
		"prefix"				=> 	'story_button_',
  		"group"					=>  __('Story Style','visual-builder'),
		"options"				=> "button_height_style", 
		"remove_options"		=> array(
										"story_button_style_heading",
										"story_button_space",
										"story_button_padding",
										"story_button_align",
										"story_button_between",
										"story_button_border",
										"story_button_hover_border",
										"story_button_shadow",
										"story_button_hover_shadow",	
										"story_button_radius",	
										"story_button_icon_color",
										"story_button_icon_hover_color",
										"story_button_icon_position",
										"story_button_icon_space",
										"story_button_icon_size",
										"story_button_transition",
									), 
	];	 
	if(empty($second)){
		$option['story_button_style']['remove_options'][]='story_button_typography_second'; 
  	} 
  
	
 
