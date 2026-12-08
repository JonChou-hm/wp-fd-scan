<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
 
if( ! function_exists( 'vb_menu_style_options' ) ) {
function vb_menu_style_options($prefix_id='{{ID}}',$prefix_name='{{NAME}}',$prefix_group='{{GROUP}}',$picker=false) {
 
	$control["{$prefix_id}style_heading"]= 
	[
		"name"					=> $prefix_name,
		"type"					=> "heading",
		"group"					=> $prefix_group,											
	];	 
	$control["{$prefix_id}between"]=
	[
		"name"					=> __('Space Between','visual-builder'),
		"type"					=> "number",
		"unit"					=> 'px',
		"preview"					=> true,
		"range"					=> true,
		"max"					=> '100',
		"group"					=> $prefix_group,								
 	];		
	if(!empty($picker)){
		$control["{$prefix_id}between"]["size_picker"] = 'space_size';							
 	}
	
	$control["{$prefix_id}between_border"]=
	[
 		"name"					=>  __('Between Border','visual-builder'),
		"name_bottom"		 	=> true,
		"type"					=> "popover" ,
 		"options"				=> 'border_mini',
		"preview"				=> true,
		"group"					=> $prefix_group,								
		
  	];		 
	$control["{$prefix_id}item_padding"]=
	[
		"name"					=> __('Padding','visual-builder'),
		"type"					=> "multi_options" ,
		"name_bottom"		 	=>true,
		"flex"		 			=>true,
		"number_set"			=>true,
		"preview"				=> true,
		"options"				=> 'padding' ,
		"side_full_width"		=> true,
		"flex"			 		=> true,	
		"group"					=> $prefix_group,		
 	]; 	 
	
   	$control["{$prefix_id}style_hover"]=
	[
 		"type"					=> "hover",
		"preview"					=> true,
		"group"					=> $prefix_group,											
   		"options"				=> array( 
										'normal'			=> __('Normal','visual-builder'),		
										'hover'				=> __('Hover','visual-builder'),		
  									),	
	];	
	
	
	foreach (vb_hover_array() as $id =>$hover) {
		/*--------------------------- Menu Item Background -------------------------*/

	 	$control["{$prefix_id}item_{$id}background_start"]= 
		[
 			'type'        			=> 'start', 
			"preview"					=> true,
			"group"					=> $prefix_group,		

												
 		];
		
	 	$control["{$prefix_id}item_{$id}background"]= 
		[
			"name"					=> __('Background Color','visual-builder'),
			"type"					=> "gradient_color" ,
			"color_picker"			=> true ,
 			"number_set"			=> true,
			"preview"				=> true,
			"group"					=> $prefix_group,											
  			"or_fold"				=> array( $hover=> "{$prefix_id}style_hover") ,
 	 
		];	
		
		if(!empty($picker)){
			$control["{$prefix_id}item_{$id}background"]["color_picker"] = true;							
		}
		if(empty($id)){		
		$control["{$prefix_id}item_background_shape"] =
		[
			'name'					=> __('Background Shape', 'visual-builder'),
			"type"					=> "popover",
 			'options'     			=> 'background_shape',
 			"preview"				=> true,
			"group"					=> $prefix_group,	
			"side_full_width"		=> true,
			"remove_options"		=> ['height_offset','width_offset'],
 			"and_fold"				=> array( $hover=> "{$prefix_id}style_hover"),
			
		];	
		}
				
	 	$control["{$prefix_id}item_{$id}background_end"]=
		[ 
 			'type'        			=> 'end', 
			"group"					=> $prefix_group,											
 		];
		
		
		/*--------------------------- Menu Icon Background -------------------------*/
	 	$control["{$prefix_id}icon_{$id}background_start"]= 
		[
 			'type'        			=> 'start', 
			"group"					=> $prefix_group,											
 		];
		
	 	$control["{$prefix_id}icon_{$id}background"]= 
		[
			"name"					=> __('Icon Background Color','visual-builder'),
			"type"					=> "gradient_color" ,
 			"number_set"			=> true,
			"preview"					=> true,
			"color_picker"			=> true ,
			"group"					=> $prefix_group,											
  			"and_fold"				=> array( $hover=> "{$prefix_id}style_hover") ,
  		];	
		if(!empty($picker)){
			$control["{$prefix_id}icon_{$id}background"]["color_picker"] = true;							
		}
		
		
 		$control["{$prefix_id}icon_{$id}background_end"]=
		[
 			'type'        			=> 'end', 
			"group"					=> $prefix_group,											
 		];
		
			
		/*--------------------------- Menu Icon Color ----------------------------*/
	 	$control["{$prefix_id}icon_{$id}color_start"]= 
		[
 			'type'        			=> 'start', 
			"group"					=> $prefix_group,											
 		];
	 	$control["{$prefix_id}icon_{$id}color"]= 
		[
			"name"					=> __('Icon Color','visual-builder'),
			"type"					=> "color" ,
			"preview"					=> true,
 			"number_set"			=> true,
			"color_picker"			=> true ,
			"group"					=> $prefix_group,											
  			"and_fold"				=> array( $hover=> "{$prefix_id}style_hover") ,
 		];	
		if(!empty($picker)){
			$control["{$prefix_id}icon_{$id}color"]["color_picker"] = true;							
		}
		
			
		$control["{$prefix_id}icon_{$id}color_end"]= 
		[
 			'type'        			=> 'end', 
			"group"					=> $prefix_group,											
 		];
		
		/*--------------------------- Menu Label Color ----------------------------*/
	 	$control["{$prefix_id}label_{$id}color_start"]= 
		[
 			'type'        			=> 'start', 
			"group"					=> $prefix_group,											
 		];
		
		$control["{$prefix_id}label_{$id}color"]=
		[
			"name"					=> __('Label Color','visual-builder'),
			"type"					=> "color",
			"preview"				=> true,
			"group"					=> $prefix_group,	
			"color_picker"			=> true ,
  			"and_fold"				=> array( $hover=> "{$prefix_id}style_hover") ,
 		 
		]; 
		
		if(!empty($picker)){
			$control["{$prefix_id}label_{$id}color"]["color_picker"] = true;							
		}		
		
		$control["{$prefix_id}label_{$id}color_end"]= 
		[
 			'type'        			=> 'end', 
			"group"					=> $prefix_group,											
 		];
		  
		/*--------------------------- Menu description Color ----------------------------*/
		$control["{$prefix_id}description_{$id}color_start"]=
		[
 			'type'        			=> 'start', 
			"group"					=> $prefix_group,											
 		];
		$control["{$prefix_id}description_{$id}color"]=
		[
			"name"					=> __('Description Color','visual-builder'),
			"type"					=> "color",
			"group"					=> $prefix_group,
			"preview"					=> true,
			"color_picker"			=> true ,
 			"and_fold"				=> array( $hover=> "{$prefix_id}style_hover") ,
 		]; 
		if(!empty($picker)){
			$control["{$prefix_id}description_{$id}color"]["color_picker"] = true;							
		}
		
		
		$control["{$prefix_id}description_{$id}color_end"]=
		[
 			'type'        			=> 'end', 
			"group"					=> $prefix_group,											
 		];
		/*--------------------------- Menu Pointer Color ----------------------------*/
		$control["{$prefix_id}pointer_{$id}color_start"]=
		[
 			'type'        			=> 'start', 
			"group"					=> $prefix_group,											
		];
		$control["{$prefix_id}pointer_{$id}color"]=
		[
			"name"					=> __('Pointer Color','visual-builder'),
			"type"					=> "color",
			"preview"					=> true,
			"group"					=> $prefix_group,	
			"color_picker"			=> true ,

			"and_fold"				=> array( $hover=> "{$prefix_id}style_hover"),
 		]; 
		if(!empty($picker)){
			$control["{$prefix_id}pointer_{$id}color"]["color_picker"] = true;							
		}
		
		
		$control["{$prefix_id}pointer_{$id}color_end"]=
		[
 			'type'        			=> 'end', 
			"group"					=> $prefix_group,											
		];
		
		
				/*--------------------------- Menu primary Background ----------------------------*/
		$control["{$prefix_id}primary_{$id}start"]=
		[
 			'type'        			=> 'start', 
			"group"					=> $prefix_group,											
		];
 
		$control["{$prefix_id}primary_{$id}background"]=
		[
			"name"					=> __('Tag Background Color','visual-builder'),
			"type"					=> "gradient_color" ,
			"preview"				=> true,
			"group"					=> $prefix_group,	
			"color_picker"			=> true ,
			"and_fold"				=> array( $hover=> "{$prefix_id}style_hover"),
 
		]; 
		if(!empty($picker)){
			$control["{$prefix_id}primary_{$id}background"]["color_picker"] = true;							
		}
		
		$control["{$prefix_id}primary_{$id}color"]=
		[
			"name"					=> __('Tag Text Color','visual-builder'),
			"type"					=> "color",
			"preview"				=> true,
			"group"					=> $prefix_group,
			"color_picker"			=> true ,

			"and_fold"				=> array( $hover=> "{$prefix_id}style_hover"),
 		]; 
		
		if(!empty($picker)){
			$control["{$prefix_id}primary_{$id}color"]["color_picker"] = true;							
		}
		
		$control["{$prefix_id}primary_{$id}end"]=
		[
 			'type'        			=> 'end', 
			"group"					=> $prefix_group,											
		];
		
		 
		/*--------------------------- Menu Shadow  ----------------------------*/
		$control["{$prefix_id}item_{$id}shadow_start"] = 
		[
 			'type'        			=> 'start', 
			"group"					=> $prefix_group,											
		];
		$control["{$prefix_id}item_{$id}shadow"] =
		[
			'name'					=> __('Box Shadow', 'visual-builder'),
			"type"					=> "popover",
			'name_bottom' 			=> true,
			'options'     			=> 'shadow',
			'number_set' 			=> true,
			"preview"				=> true,
			"group"					=> $prefix_group,	
			"side_full_width"		=> true,
			"color_picker"			=> true ,
			"flex"			 		=> true,										
			"and_fold"				=> array( $hover=> "{$prefix_id}style_hover"),
			
		];
		$control["{$prefix_id}item_{$id}shadow_end"] =
		[
 			'type'        			=> 'end', 
			"group"					=> $prefix_group,											
		];
		
	 
		 
 	}
	
	/*--------------------------- Menu Between Border  ----------------------------*/



	  	
	$control["{$prefix_id}item_radius"]= 
	[
		"name"					=> __('Border Radius','visual-builder'),
		"type"					=> "multi_options",
		"name_bottom"			=> true,
 		"options"				=>  'radius',
		"preview"					=> true,
		"side_full_width"		=> true,
		"flex"			 		=> true,
		
			"number_set"			=> true,
		"group"					=> $prefix_group,								
						
	]; 	 

 
    
    

	$control["{$prefix_id}typography_heading"]= 
	[
		"name"					=> $prefix_name.' - '.__('Typography','visual-builder'),
		"type"					=> "heading",
		
		"group"					=> $prefix_group,								
		
		
  	];
	
	$control["{$prefix_id}icon_size"]=
	[
		"name"					=>  __('Icon Size','visual-builder'),
		"type"					=> "size",
		"unit"					=> [''=>'em','px'=>'px' ],
		"range"					=>  true,
		"step"					=>  '0.1',
		"max"					=> '10',
		"range_px"				=> true,
		"max_px"				=> '100',
		"step_px"				=> '1',
		"preview"					=> true,
		"group"					=> $prefix_group,	
 		
 	];	 
	if(!empty($picker)){
		$control["{$prefix_id}icon_size"]["size_picker"] = 'font_size';							
	}
		
	$control["{$prefix_id}label_typography"]=
	 [
		"name"					=> __('Label Typography','visual-builder'),
   		"type"					=> "popover",
		"options"				=> 'typography_mini',
		"group"					=> $prefix_group,	
		"preview"					=> true,
		
 
  	];	 
 
	$control["{$prefix_id}description_typography"]=
	[
		"name"					=> __('Description Typography','visual-builder'),
   		"type"					=> "popover",
 		"options"				=>  'typography_mini',
		"group"					=> $prefix_group,	
		"preview"					=> true,
		
   	];	
	
	$control["{$prefix_id}pointer_size"]=
	[
		"name"					=> __('Pointer Size','visual-builder'),
		"type"					=> "size",
		"unit"					=> [''=>'px'  ],
		"range"					=>  true,
 		"max"					=> '100', 
		"preview"				=> true,
		"group"					=> $prefix_group,								
 
 	];	
 
 	 return $control; 
}
}