<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Countdown Style Elementor
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_countdown_style_elementor' ) ) {
function vb_countdown_style_elementor() {
	$elementor['countdown_style_start']= 
	[
		"label"					=>  __('Countdown Style','visual-builder'),
		"type"					=> "section_start",
		"tab"					=> \Elementor\Controls_Manager::TAB_STYLE,
  	];

  
 	$elementor["countdown_position"]=
	[
		"label"					=> __('Countdown Position','visual-builder'),
		"type"					=> "radio",
 		"options"				=> array(
										''			=>__('Default','visual-builder'),
										'details'	=>__('Details','visual-builder'),
										'image'		=>__('Image','visual-builder'),
 									), 
	];
 	 
	$elementor["countdown_layout"]=
	[
		"label"					=> __('Layout','visual-builder'),
		"type"					=> "select",
		"options"				=> [
									 '' => __('Default', 'visual-builder'),
 									'layout_1'  => __('Boxed (Numbers)', 'visual-builder'),
									'layout_2'  => __('Boxed (Numbers + Text)', 'visual-builder'),
									'layout_3'  => __('Boxed (Numbers + Text) + H Divider', 'visual-builder'),
									'layout_4'  => __('Boxed (Numbers) + No Text', 'visual-builder'),
									'layout_5'  => __('Boxed (Numbers) + No Text + Colon', 'visual-builder'),
								
									'layout_6'  => __('Fully Boxed', 'visual-builder'),
									'layout_7'  => __('Fully Boxed + V Divider', 'visual-builder'),
									'layout_8'  => __('Fully Boxed + H Divider', 'visual-builder'),
									'layout_9'  => __('Fully Boxed + No Text', 'visual-builder'),
									'layout_10' => __('Fully Boxed + No Text + Colon', 'visual-builder'),
									'layout_11' => __('Fully Boxed + No Text + Colon + Icon', 'visual-builder'),
								
									'layout_12' => __('Unboxed', 'visual-builder'),
									'layout_13' => __('Unboxed + V Divider', 'visual-builder'),
									'layout_14' => __('Unboxed + H Divider', 'visual-builder'),
									'layout_15' => __('Unboxed + No Text', 'visual-builder'),
									'layout_16' => __('Unboxed + No Text + Colon', 'visual-builder'),
									'layout_17' => __('Unboxed + No Text + Colon + Icon', 'visual-builder'),
  									]
 
   	];	
		 
		 
	$elementor['countdown_space']=
	[
		"label"					=> __('Outer Spacing','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
		"responsive"			=>	true,
		"css"					=> '--vb-cd-sp',
	];
	
	$elementor['countdown_align']=
	[
		"label"					=> __('Alignment','visual-builder'),
		"type"					=> "choose",
 		"responsive"			=>	true,
		"elementor"				=>  vb_align_options([],'elementor'), 
		"css"					=> '--vb-cd-ag',
		
	];
 	 
	$elementor['countdown_between']=
	[
		"label"					=> __('Space Between','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
		"responsive"			=>	true,
		"css"					=> '--vb-cd-gap',
	];
	
	
	$elementor['countdown_box_style']=
	[
		"label"					=> __('Countdown Box Style','visual-builder'),
		"type"					=> "toggle",
		"icon"					=> "vb_icn_style",
		"condition"				=> [ 'countdown_layout!'=>['layout_12','layout_13','layout_14','layout_15','layout_16','layout_17']],
 		"options"				=> vb_box_normal_mini_style_elementor('countdown_','--vb-cd'),
	];
	  ; 
  	 
	 
	$countdown_text_style['countdown_number_color']= 
	[
		"label"					=> __('Number Color','visual-builder'),
		"type"					=> "color",
 		"css"					=> "--vb-cd-num-cr",
		
 	]; 	
 
	 
	$countdown_number_typography= vb_typography_elementor("countdown_number_","--vb-cd-num");
	unset($countdown_number_typography['countdown_number_typography_line_height']);
	$countdown_text_style["countdown_number_typography"]=
	[
		"label"					=> __('Typography','visual-builder'),
		"type"					=> "popover" ,
		"preview"				=> true,
  		"options"				=> $countdown_number_typography,
 	];
  
  	$countdown_number_typography_second= vb_typography_second_elementor("countdown_number_","--vb-cd-num");
	unset($countdown_number_typography_second['countdown_number_second_line_height']);
	$countdown_text_style["countdown_number_typography_second"]=
	[
		"label"					=> __('Typography','visual-builder').' '.__('in Second Layout','visual-builder'),
		"type"					=> "popover" ,
 		"preview"				=> true,
  		"options"				=>	$countdown_number_typography_second,
 		'condition'				=> ['layout!' =>["start","top","end","center"]],		

	];
  
		  
	$countdown_text_style['countdown_text_start']= 
	[

		"type"					=> "start",
		"separator"				=> 'before',
		"preview"				=> true,
 		"condition"				=> [ 'countdown_layout!'=>['layout_4','layout_5','layout_9','layout_10','layout_11','layout_15','layout_16','layout_17']],			
 	];  
	$countdown_text_style['countdown_text_space']=
	[
		"label"					=> __('Text Space','visual-builder'),
		"type"					=> "slider" ,
		'size_units' 			=> ['px', 'em'],
 		"separator"				=> 'before',
		"css"					=> '--vb-cd-txt-sp',
	];
 
 
 
	$countdown_text_style['countdown_text_color']= 
	[
		"label"					=> __('Text Color','visual-builder'),
		"type"					=> "color",
		"css"					=> '--vb-cd-txt-cr',
 	]; 
	 
	$countdown_text_typography= vb_typography_elementor("countdown_text","--vb-cd-txt");
	unset($countdown_text_typography['countdown_text_typography_line_height']);

	$countdown_text_style["countdown_text_typography"]=
	[
		"label"					=> __('Typography','visual-builder'),
		"type"					=> "popover" ,
 		"options"				=>$countdown_text_typography,
 	];
 
 	 
	$countdown_text_typography_second= vb_typography_second_elementor("countdown_text","--vb-cd-txt");
	unset($countdown_text_typography_second['countdown_text_second_line_height']);
	
 
	
	
	$countdown_text_style["countdown_text_typography_second"]=
	[
		"label"					=> __('Text Typography','visual-builder').' '.__('in Second Layout','visual-builder'),
		"type"					=> "popover" ,
 		"preview"				=> true,
  		"options"				=>	$countdown_text_typography_second,
 		'condition'				=> ['layout!' =>["start","top","end","center"]],		
	];
	$countdown_text_style["countdown_text_end"]= 
	[
		"type"					=> "end",
 		
  	];  
 	$countdown_text_style["countdown_divider_color"]= 
	[
		"label"					=> __('Divider Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
		'separator'				=> 'before',		
		"color_picker"			=> true,
  		"condition"				=> [ 'countdown_layout'=> ['layout_3','layout_7','layout_8','layout_13','layout_14']],		
 	
 	]; 
 
 
  
	$countdown_text_style["countdown_icon_start"]= 
	[
		"type"					=> "start",
		"preview"				=> true,
		'separator'				=> 'before',	
  		"condition"				=> [ 'countdown_layout'=> ['layout_11','layout_17']],		
  	]; 
	  
	$countdown_text_style["countdown_icon_color"]= 
	[
		"label"					=> __('Icon Color','visual-builder'),
		"type"					=> "color",
		"preview"				=> true,
		"color_picker"			=> true,
		"css"					=> '--vb-cd-icn-cr',
 	
 	]; 
	$countdown_text_style['countdown_icon_size']=
	[
		"label"					=>  __('Icon Size','visual-builder'),
	   'type' => 'slider',
	   'size_units' => [ 'em' ],
        'range' => [
            'em' => [
                'min'  => 0,
                'max'  => 10,
                'step' => 0.1,
            ],
        ],
     
		"css"					=> "--vb-cd-icn-sz",
		'default'    => ['unit' => 'em'],
		
	];	
	$countdown_text_style['countdown_icon_size_second']=
	[
		"label"					=>  __('Icon Size','visual-builder').' '.__('in Second Layout','visual-builder'),
		"type"					=> "slider" ,
 	   'size_units'				=> [ 'em' ],
        'range'	=> [
            'em' => [
                'min'  => 0,
                'max'  => 10,
                'step' => 0.1,
            ],
        ],
     
 		'default'  				=> ['unit' => 'em'],
		"css"					=> "--vb-cd-icn-sz",
 		'condition'				=> ['layout!' =>["start","top","end","center"]],		

   	 	'selectors' 			=> [
			'{{WRAPPER}} [class*="vb-el-"] .vb-second *' => "--vb-cd-icn-sz:{{SIZE}}{{UNIT}};",
		]
	];	
		
 
	$countdown_text_style["countdown_icon_end"]= 
	[
		"type"					=> "end",
  		"condition"				=> [ 'countdown_layout'=> ['layout_11','layout_17']],		
		
  	];  
  
	
	
	$elementor['countdown_text_style']=
	[
		"label"					=> __('Countdown Text Style','visual-builder'),
		"type"					=> "toggle",
		"icon"					=> "vb_icn_style",
 		"options"				=> $countdown_text_style,
	];
	  ; 
	  
	$elementor['countdown_style_end']= 
	[
 		"type"					=> "section_end",
  		
  	];
	
	return $elementor;

}
}
 