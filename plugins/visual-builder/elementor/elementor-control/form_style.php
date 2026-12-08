<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Form Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/	
if( ! function_exists( 'vb_form_style_elementor' ) ) {
function vb_form_style_elementor() {
	
	
 	$elementor['form_style_start']= 
	[
		"label"					=> __('Form Style','visual-builder'),
		"type"					=> "section_start",
		"tab"					=> \Elementor\Controls_Manager::TAB_STYLE,

	];	
 
	
	$elementor["form_space"]= 
	[
		"label"					=> __('Outer Spacing','visual-builder'),
		"type"					=> "slider",
		"size_units"			=> ['px','em' ],
		"css"					=> '--vb-form-sp',
		"responsive"			=>true,
	];	
	
	$elementor['form_between']=
	[
		"label"					=> __('Space Between','visual-builder'),
		"type"					=> "slider",
  		"size_units"			=> ['px','em' ],
 		"responsive"			=>true,
 		"css"					=> '--vb-form-gap',
	];	
 		 
 
 	
	$elementor['form_hover']=
	[
 		"type"					=> "hover",
		"preview"				=> true,
		"group"					=> __('Form Style','visual-builder') ,
		
  		"options"				=> array( 
										'normal'					=> __('Normal','visual-builder'),		
										'hover'					=> __('Hover','visual-builder'),		
  									),	
	];	
	
	$elementor["{form_tabs_start"]=["type"=>"tabs_start"];	
 	foreach (vb_hover_array() as $id =>$hover) {
		$css = !empty($id) ? '-hv' : '';
		$elementor["form_link_{$hover}_start"]=
		[	
			"label"				=> 	empty($id)? __('Normal','visual-builder'):__('Hover','visual-builder'),
			"type"				=> "tab_start",
		];	
	 
 		$elementor["form_link_{$id}color"]=
		[
			"label"					=> __('Link Color','visual-builder'),
			"type"					=> "color",
			"css"					=> "--vb-form-lk-{$css}-cr",
  		]; 
	  
    	$elementor["form_link_{$hover}_end"]=["type"=> "tab_end"];			
	}
   	$elementor["form_tabs_end"]=["type"=> "tabs_end"];			
 
	$elementor['form_color']= 
	[
		"label"					=> __('Text Color','visual-builder'),
		"type"					=> "color",
		"css"					=> "--vb-form-cr",
   	];  
	$elementor['form_label_color']=
	[
		"label"					=> __('Label Color','visual-builder'),
		"type"					=> "color",
		"css"					=> "--vb-form-label-cr",
			
 	];  
	
	$elementor['form_highlight_color']=
	[
		"label"					=> __('Highlight Color','visual-builder'),
		"type"					=> "color",
		"css"					=> "--vb-form-hl-cr",

			
 	];
	$elementor['form_typography']=
	[
		"label"					=> __('Typography','visual-builder'),
   		"type"					=> "popover",
		"options"				=> vb_typography_elementor('form_typography','--vb-form'),
		"preview"				=> true,
 
  	];	 
	$elementor['form_label_typography']=
	[
		"label"					=> __('Label Typography','visual-builder'),
   		"type"					=> "popover",
		"options"				=> vb_typography_elementor('form_label_typography','--vb-form-label'),
		"preview"				=> true,
  	];	 
	$elementor['form_style_end']= 
	[
 		"type"					=> "section_end",
   	];	
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Form Field Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/	
 
 	$elementor['form_field_style_start']= 
	[
		"label"					=> __('Form Field Style','visual-builder'),
		"type"					=> "section_start",
		"tab"					=> \Elementor\Controls_Manager::TAB_STYLE,
	];	
 
	$elementor['form_field_height']=
	[
 		"label"					=> __('Input Height','visual-builder'),
		"type"					=> "slider",
		"size_units"			=> ['px','em' ],
		"css"					=> '--vb-form-fld-ht',
  			
	]; 	 
	$elementor['form_field_textarea_height']=
	[
		"label"					=> __('Textarea Height','visual-builder'),
		"type"					=> "slider",
		"size_units"			=> ['px','em' ],
		"css"					=> '--vb-form-fld-textarea-ht',
		'range'   				=> [
										'px' => [ 'min' => 0, 'max' => 500 ],
										'em' => [ 'min' => 0, 'max' => 20],
										'%'  => [ 'min' => 0, 'max' => 500 ],
									],
  	]; 	 
		
		 
	
	$elementor['form_field_padding']=
	[
		"label"					=> __('Padding','visual-builder'),
		"type"					=> "multi_options" ,
		"responsive"			=>	true,
		"size_units"			=> ['px','em' ,'%'],
 		"css"				=> '--vb-form-fld-pd',
 			
	]; 	 
	
 
	
	$elementor['form_field_color']=
	[
		"label"					=> __('Text Color','visual-builder'),
		"type"					=> "color",
 		"css"				=> '--vb-form-fld-cr',
 			
 	];  	
	
	$elementor['form_field_background']=
	[
		"label"					=> __('Background Color','visual-builder'),
		"type"					=> "color",
 		"css"				=> '--vb-form-fld-bg',
 			
 	];  
	
	$elementor["form_field_border"]=
	[
		"label"					=> __('Border','visual-builder'),
		"type"					=> "popover" ,
		"options"				=>	vb_border_elementor("form_field_border","--vb-form-fld"),
 		"preview"				=> true,
  	];
			
  
	
	$elementor["form_field_shadow"]=
	[
		"label"					=> __('Box Shadow','visual-builder'),
		"type"					=> "popover" ,
		"options"				=>	vb_shadow_elementor("form_field_shadow","--vb-form-fld"),
 		"preview"				=> true,
 	];
 
  	$elementor['form_field_radius']= 
	[
		"label"					=> __('Border Radius','visual-builder'),
		"type"					=> "multi_options" ,
 		"css"					=> '--vb-form-fld-rd',

	]; 	
 	$elementor['form_field_textarea_radius']=
	[
		"label"					=> __('Textarea Border Radius','visual-builder'),
		"type"					=> "multi_options" ,
		"css"					=> '--vb-form-fld-textarea-rd',
		 
  	]; 	 
		
		 
	$elementor['form_field_typography']=
	[
		"label"					=> __('Text Typography','visual-builder'),
   		"type"					=> "popover",
  		"preview"				=> true,
  		"options"				=> vb_typography_elementor('form_field_typography','--vb-form-fld'),

  	];	  
	

 	$elementor['form_field_style_end']= 
	[
 		"type"					=> "section_end",
	];	
	
	
	
	
	
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Form Field Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/	
 
 	$elementor['form_button_style_start']= 
	[
		"label"					=> __('Form Button Style','visual-builder'),
		"type"					=> "section_start",
		"tab"					=> \Elementor\Controls_Manager::TAB_STYLE,
		
	];		
 
 	$elementor['form_button_height']=
	[
 		"label"					=> __('Height','visual-builder'),
		"type"					=> "slider",
		"size_units"			=> ['px','em' ],
		"css"					=> '--vb-form-btn-ht',
  			
	]; 	 
 
		 
	
	$elementor['form_button_padding']=
	[
		"label"					=> __('Padding','visual-builder'),
		"type"					=> "multi_options" ,
		"responsive"			=>	true,
		"size_units"			=> ['px','em' ,'%'],
 		"css"				=> '--vb-form-btn-pd',
 			
	]; 	 
	
 	$form_button=vb_prefix_style_elementor(__('Text Style','visual-builder'),'form_button_','--vb-form-btn');
 	
	unset($form_button['form_button_icon_color']);
	unset($form_button['form_button_icon_hover_color']); 
								
	$elementor=array_replace($elementor,$form_button); 
	
	$elementor['form_button_typography']=
	[
		"label"					=> __('Typography','visual-builder'),
   		"type"					=> "popover",
		"options"				=> vb_typography_elementor('form_button_typography','--vb-form-btn'),
		"preview"				=> true,
  
  	];	  
 	$elementor['form_button_style_end']= 
	[
 		"type"					=> "section_end",
	];		
	return $elementor;

}
} 

