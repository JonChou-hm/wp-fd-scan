<?php
 
add_filter( 'vb_metabox', 'vb_story_metabox' );
function vb_story_metabox($metabox) {
 	
 	$metabox['vb_story'] = array(
		'name'			=> 	esc_html__('Story','visual-builder'),
  		'post_type'			=> 	'vb_story',
	);  
	
	
	
	$option['type']=[
		"name"					=> __('Type','visual-builder'),
   		"type"					=> "radio",
   		"default"				=> "image",
   		"options"				=> array(
									'image' =>__('Image','visual-builder'),
									'video' =>__('Video','visual-builder'),
		),
  	];
	$option['image']=[
		"name"					=> __('Image','visual-builder'),
  		"type"					=> "image",
  		"or_fold"				=> ["image"=>"type"],
  	];
	
	
	$option['video']=[
		"name"					=> __('Video','visual-builder'),
  		"type"					=> "video",
  		"or_fold"				=> ["video"=>"type"],
		
  	];
 
	 
   	$option['title']=[
		"name"					=> __('Title','visual-builder'),
  		"default"				=> __('Lorem ipsum dolor sit amet','visual-builder'),
  		"type"					=> "text",
  		"input_width"				=> '100%',
  		"preview"				=> true,
  		"side_full_width"			=> true,
 	];

 	 
   	$option['excerpt']=[
		"name"					=> __('Excerpt','visual-builder'),
  		"default"				=> __('Lorem ipsum dolor sit amet, consectetur adipiscing elit, sed do eiusmod tempor incididunt ut labore et dolore','visual-builder'),
  		"type"					=> "textarea",
  		"preview"				=> true,
  		"side_full_width"			=> true,
		
 	];
 
 
  
	
 	$option['button']=[
		"name"					=> __('Button Text','visual-builder'),
  		"default"				=> __('Button','visual-builder'),
  		"type"					=> "text",
  		"placeholder"			=> __('Shop Now','visual-builder'),
  		"preview"				=> true,
  	];
	

   	$option['link']=[
		"name"					=> __('Link','visual-builder'),
   		"type"					=> "url",
   		"placeholder"			=> __('Paste URL or type','visual-builder'),
   		"side_full_width"			=> true,
  		"preview"				=> true,
   		"options"				=> array(
		'is_external' => array( 
				"name"			=> __('Open in new window','visual-builder'),			
 				"type"			=> "checkbox",
  			),
			'nofollow' => array( 
				"name"			=> __('Add nofollow','visual-builder'),			
 				"type"			=> "checkbox",
  			),
			),
 	];
		 
		 
	 
 	 
  
   
  
 
	$metabox['vb_story']['options'] =$option;	
 	return $metabox;
} 
