<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																Blog General Start
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
	$option['general_start']= 
	[
		"name"					=>  __('General','visual-builder'),
		"type"					=> "according_start",
   	];	
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Image
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
	$option['image']=
	[
		'name'					=> __('Image','visual-builder'),
		'type'					=> 'radio',
		'default'				=> 'show',
		'none'					=> 'hide',
		'name_bold'				=> true,
		'options'				=> array(
									'show'=> __('Show','visual-builder'),
									'hide'=> __('Hide','visual-builder'),
								),
				
	];
	$option['image_size']=
	[
		"name"					=> __('Image Size','visual-builder'),
		"type"					=> "select",
		"options"				=> "image_size",
		'or_fold'				=>['show'=>'image'],
		
	];
	if(!empty($second)){
		$option['image_second_start']=
		[
			"type"					=> "start",
			'or_unfold'				=> [
 											'start'		=>"layout",
											'top'		=>"layout",
											'end'		=>"layout",
											'center'	=>"layout",
										],
		];
		$option['image_second']=
		[
			'name'					=> __('Image','visual-builder').' '.__('in Second Layout','visual-builder'),
			'type'					=> 'radio',
			'default'				=> 'show',
			'none'					=> 'hide',
			'name_bold'				=> true,
			'options'				=> array(
										'show'=> __('Show','visual-builder'),
										'hide'=> __('Hide','visual-builder'),
									),
					
		];
		$option['image_size_second']=
		[
			"name"					=> __('Image Size','visual-builder').' '.__('in Second Layout','visual-builder'),
			"type"					=> "select",
			"options"				=> "image_size",
			
			'or_fold'				=>['show'=>'image_second'],
			
 		];
		$option['image_second_end']=
		[
			"type"					=> "end",
 		];
 
	}

	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Post Title
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
	$option['post_title']=
	[
		'name'					=> __('Post Title','visual-builder'),
		'type'					=> 'radio',
		'default'				=> 'show',
		'none'					=> 'hide',
		'separator'				=> 'before',
		'name_bold'				=> true,
		'options'				=> array(
										'show'=> __('Show','visual-builder'),
										'hide'=> __('Hide','visual-builder'),
									),
				
	 ];
		 
 	$option['post_title_tag']= 
	[ 	
		"name"					=> __('Post Title HTML Tag','visual-builder'),
		"type"					=> "select",
		"options"				=> 'html_tag',	
		'or_fold'				=>['show'=>'post_title'],
	];
		
	$option['post_title_length']= 
	[ 	
		"name"					=> __('Post Title Length','visual-builder'),
		"type"					=> "number",
		'or_fold'				=>['show'=>'post_title'],
	];
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	Excerpt
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////	
	$option['excerpt']=
	[
		'name'					=> __('Excerpt','visual-builder'),
		'type'					=> 'radio',
		'default'				=> 'show',
		'none'					=> 'hide',
		'separator'				=> 'before',
		'name_bold'				=> true,
		'options'				=> array(
										'show'=> __('Show','visual-builder'),
										'hide'=> __('Hide','visual-builder'),
									),
				
	];	
	if(!empty($second)){
	$option['excerpt_second']=
	[
		'name'					=> __('Excerpt','visual-builder').' '.__('in Second Layout','visual-builder'),
		'type'					=> 'radio',
		'default'				=> 'show',
		'none'					=> 'hide',
		'or_unfold'				=> [
										'start'		=>"layout",
										'top'		=>"layout",
										'end'		=>"layout",
										'center'	=>"layout",
									],
		'name_bold'				=> true,
		'options'				=> array(
										'show'=> __('Show','visual-builder'),
										'hide'=> __('Hide','visual-builder'),
									),
				
	];	
	}
	$option['excerpt_length']= 
	[ 	
		"name"					=> __('Excerpt Length','visual-builder'),
		"type"					=> "number",
		'or_fold'				=> ['show'=>'excerpt','show'=>'excerpt_second'],
	];
 	
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	  Post Meta
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////	
 	$option['post_meta']=
	[
		'name'					=> __('Meta','visual-builder'),
		'type'					=> 'radio',
		'default'				=> 'show',
		'none'					=> 'hide',
		'separator'				=> 'before',
		'name_bold'				=> true,
		'options'				=> array(
									'show'=> __('Show','visual-builder'),
									'hide'=> __('Hide','visual-builder'),
								),
				
	];	
	if(!empty($second)){
		$option['post_meta_second']=
		[
			'name'					=> __('Meta','visual-builder').' '.__('in Second Layout','visual-builder'),
			'type'					=> 'radio',
			'default'				=> 'show',
			'none'					=> 'hide',
			'or_unfold'				=> [
											'start'		=>"layout",
											'top'		=>"layout",
											'end'		=>"layout",
											'center'	=>"layout",
										],
			'name_bold'				=> true,
			'options'				=> array(
										'show'=> __('Show','visual-builder'),
										'hide'=> __('Hide','visual-builder'),
									),
					
		];	

	}
	$meta_default=
	[
		'author'	=> ['type' =>  'author'],
		'category'	=> ['type' =>  'category'],
		'data'		=> ['type' =>  'date']  	
	];	 
			
	$option['meta']=
	[
		"name"					=> __('Meta Data','visual-builder'),
		"type"					=> "list",
		"full_width"			=> true,
		"preview_title"			=> 'type',
		"options"				=> 'blog_meta',
		'or_fold'				=>[['show'=>'post_meta'],['show'=>'post_meta_second']],
		"default" 				=> $meta_default,
	];
		
 	$option['meta_separator']= 
	[
		"name"					=> __('Meta Separator Between','visual-builder'),
		"type"					=> "radio",
		"default"				=> "",
		'or_fold'				=> ['show'=>'post_meta'],
		"options"				=> 'separator',
	]; 
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	  Read More
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////	
	$option['read_more']=
	[
		'name'					=> __('Read More','visual-builder'),
		'type'					=> 'radio',
		'default'				=> 'show',
		'none'					=> 'hide',
		'separator'				=> 'before',
		'name_bold'				=> true,
		'options'				=> array(
									'show'=> __('Show','visual-builder'),
									'hide'=> __('Hide','visual-builder'),
								),
				
	];	
	if(!empty($second)){
		$option['read_more_second']=
		[
			'name'					=> __('Read More','visual-builder').' '.__('in Second Layout','visual-builder'),
			'type'					=> 'radio',
			'default'				=> 'show',
			'none'					=> 'hide',
			'or_unfold'				=> [
											'start'		=>"layout",
											'top'		=>"layout",
											'end'		=>"layout",
											'center'	=>"layout",
										],
 			'name_bold'				=> true,
			'options'				=> array(
										'show'=> __('Show','visual-builder'),
										'hide'=> __('Hide','visual-builder'),
									),
					
		];	

	}
	$option['read_more_text']=
	[
		"name"					=> __('Custom "Read More" Text','visual-builder'),
		"type"					=> "text",
		"or_fold"				=> [['show'=>'read_more'],['show'=>'read_more_second']],
		'input_width'			=> '100%',
		"placeholder"			=> vb_translate_default('read_more'),
	];
	/*****************************************************************************************************************************************************
	******************************************************************************************************************************************************
	
																	  Badge
																			
	*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////	 
	$option['category_badge']=
	[
		'name'					=> __('Category','visual-builder'),
		'type'					=> 'radio',
		'default'				=> 'show',
		'none'					=> 'hide',
		'separator'				=> 'before',
		'name_bold'				=> true,
		'options'				=> array(
									'show'=> __('Show','visual-builder'),
									'hide'=> __('Hide','visual-builder'),
								),
				
	 ];	
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
	
																	  Blog General End
																			
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////	  
	
	$option['general_end']= 
	[
		"name"					=>  __('Query','visual-builder'),
		"type"					=> "according_end",
   	];	