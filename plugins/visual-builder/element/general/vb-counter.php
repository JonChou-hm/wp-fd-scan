<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Image Box Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_counter_options' ) ) {
add_filter('vb_element_options', 'vb_counter_options');
function vb_counter_options($global) {
 	
	
	
	$global['counter'] = 
	[
		'name'			=> 	esc_html__('Counter','visual-builder'),
 		'img'			=>  VISUALBUILDER_DIR.'framework/assets/image/element/counter.png',
 		'type'			=>  'element',
		'group'				=>__( 'General', 'visual-builder' ), 
   	]; 
 	$option=[];
	
 	$option['starting_number']=
	[
		"name"					=> __('Starting Number','visual-builder'),
   		"type"					=> "number",
  		"preview"					=>true,
  	];
 	$option['ending_number']=
	[
		"name"					=> __('Ending Number','visual-builder'),
   		"type"					=> "number",
   		"default"					=> '100',
  		"html_preview"			 => "{{VALUE}}",
   		"preview"					=>true,
  	];
	
	$option['prefix']=
	[
		"name"					=> __('Number Prefix','visual-builder'),
   		"type"					=> "text",
   		"default"					=> '',
   		"preview"					=>true,
  	];
	
	
	$option['suffix']=
	[
		"name"					=> __('Number Suffix','visual-builder'),
   		"type"					=> "text",
   		"default"					=> '',
   		"preview"					=>true,
  	];
	$option['duration']=
	[
		"name"					=> __('Duration Number','visual-builder'),
   		"type"					=> "number",
   		"placeholder"					=> '2000',
		"unit"					=> 'ms',
   		"preview"					=>true,
		"range"					=> true,
   		"max"					=> '5000',
   	];
 
 	
	 
   	$option['title']=
	[
		"name"					=> __('Title','visual-builder'),
  		"default"				=> __('Counter','visual-builder'),
  		"type"					=> "text",
  		"preview"				=> true,
  		"input_width"			=> '100%',
 	];

	$option['html_tag']=
	[
		"name"			=> __('HTML Tag','visual-builder'),
   		"type"			=> "select",
  		"preview"				=> true,
		
 		"options"		=>  'html_tag',
 		  
	];
	
	
	 
	foreach (vb_repsonsive_array() as $id =>$responsive) {
  	$option['align'.$id]=
	[
		"name"			=> __('Alignment','visual-builder'),
   		"type"			=> "choose",
  		"preview"				=> true,
  		"responsive"				=> $responsive,
  		"options"		=>   'text_align',
  	];
 	} 
 
	
	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Box Style
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/ 
 
	$option['box_style']=
	[
		"name"					=>  __('Box Style','visual-builder'),
   		"type"					=> "total_control",
		"preview"				=> 	true,
		"prefix"				=> 	'',
 		"group"					=>  __('Box Style','visual-builder'),
  		"options"				=> "box_normal_style", 
 		
	];	     	
 
	
 		
	$option['number_style']=
	[
		"name"					=>  __('Number Style','visual-builder'),
  		"type"					=> "total_control",
		"preview"				=> 	true,
 		"group"				=>  __('Number','visual-builder'),
		"prefix"				=> 	'number_',
  		"options"				=> "text_normal_style", 
		"group"					=>  __('Number Style','visual-builder'),
   		"remove_options"		 => array(
										'number_space', 
										'number_align',
										'number_typography_second',
 									), 
  	];	 
	$option['number_style']['change_options']['number_color']['type']= 'gradient_color';
	$option['number_style']['change_options']['number_typography']['change_options']['line_height']='';
  				
		
 	$option['tab_group'][__('Title Style','visual-builder')]=
	 [
		 'or_fold'			=>	'title',
		 
	 ]; 		
	$option['title_style']=
	[
		"name"					=>  __('Title Style','visual-builder'),
  		"type"					=> "total_control",
		"preview"				=> 	true,
		"prefix"				=> 	'title_',
		"group"					=>  __('Title Style','visual-builder'),
  		"options"				=> "text_normal_style", 
 		"remove_options"		 => array( 
										'title_align', 
										'title_typography_second',
 									), 
   	];	  		 
	 $option['title_style']['change_options']['title_color']['type']= 'gradient_color';
	 
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	 
	 
 		 
 	  													 
									 
 												
    
	$global['counter']['options']=$option;
     return $global;
} 
}
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		counter Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_counter_config' ) ) {
add_filter('vb_element_counter', 'vb_counter_config');
function vb_counter_config( $args=array() ) {
  
	extract(vb_extract($args));
 	 $counter=array();
	$counter['starting_number']= vb_isset($data,'starting_number','0');
	$counter['ending_number']= vb_isset($data,'ending_number');
	$counter['prefix']= vb_empty($data,'prefix');
	$counter['suffix']= vb_empty($data,'suffix');
	$counter['duration']= vb_isset($data,'duration');
    
  	$classes = array(
 		'vb-counter',
  		'vb-module-top',
		vb_box_class($data),
		vb_item_box_class($data),
		
    );
 	?>
    <div class="<?php echo  esc_attr(join( ' ', $classes ));?>">
    
    <div class="vb-post-counter">
		<div class="vb-counter-number">
        <span class="vb-txt-number"><?php echo wp_kses(vb_empty($data,'prefix','').vb_number_replace_simple(vb_isset($data,'starting_number','0')).vb_empty($data,'suffix',''),vb_kses());?></span>
		<div class="vb-counter-data"><?php echo wp_kses(vb_encode($counter,'dt'),vb_kses());?></div>
        </div>

  		 <div class="vb-details">
         	<?php 
			if(!empty($data['title'])) vb_element_title($data); 
			?>
		</div>
        
 
	</div>	
	</div>	
 
 <?php
}
}
 
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		counter Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_counter_css' ) ) {
add_filter('vb_element_css_counter', 'vb_counter_css');
function vb_counter_css( $args=array() ) {
	extract(vb_extract($args));
  	$css='';
  	$wrapper=$wrapper.' .vb-el-'.$key.' *';
	$item_css=''; 
	$item_css.=vb_var('--vb-ag',$data,'align'.$responsive);
  	$item_css.=vb_box_style_css($data,$responsive); 
 	$item_css.=vb_style_css('--vb-num',$data,'number',$responsive);
	$item_css.=vb_style_css('--vb-tl',$data,'title',$responsive);
  	$css.=vb_item_css($wrapper,$item_css);
    
	return $css;
 
}
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		counter Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_counter_style' ) ) {
add_filter('vb_element_style_counter', 'vb_counter_style');
function vb_counter_style( $args=array() ) {
	extract(vb_extract($args));
	$css='';
	$item_css='';
	$style=array();
 	$style=vb_style_fontfamily($style,$data,'number_typography','font_family');
 	$style=vb_style_fontfamily($style,$data,'title_typography','font_family');
  	 
  	return $style;
} 
}
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Counter JS
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_counter' ) ) {
add_action('vb_preview_main_element','vb_preview_counter');
function vb_preview_counter() {
	?>
	<script type="text/javascript" >
 	jQuery(document).ready(function($) {
		vb_preview_element_css['counter'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
			var $css='';
			var $item_css='';
			$item_css+=vb_var('--vb-ag',$data,'align'+$responsive);
			$item_css+=vb_box_style_css($data,$responsive); 
			$item_css+=vb_style_css('--vb-num',$data,'number',$responsive);
			$item_css+=vb_style_css('--vb-tl',$data,'title',$responsive);
			$css+=vb_item_css($wrapper,$item_css);
   			return vb_isset($css);  
		}; 
		vb_preview_element['counter'] = function($object_args){
			var $args =Object.assign({}, $object_args);
   			var $data =$args.data;
			var $counter={};
 			$counter['starting_number']= vb_isset($data,'starting_number','0');
			$counter['ending_number']= vb_isset($data,'ending_number','100');
  			$counter['prefix']= vb_empty($data,'prefix');
			$counter['suffix']= vb_empty($data,'suffix');
			$counter['duration']= vb_isset($data,'duration');
  
			var $html ='';
			$html+='<div class="vb-counter vb-module-top" >';
			$html+='<div class="vb-post-counter" >';
			$html+='<div class="vb-counter-number" >';
			$html+='<span class="vb-txt-number" >'+vb_isset($data,'prefix')+$.vb_rtl_number(vb_isset($data,'starting_number','0'))+vb_isset($data,'suffix')+'</span>';
			$html+='<div class="vb-counter-data">'+$().vb_encode($counter,'dt')+'</div>';
 			$html+='</div>';
  			$html+='<div class="vb-details">';
			$html+=$().vb_element_title($data); 
			$html+='</div>';
			$html+='</div>';
			$html+='</div>';
 			 
			return $html;
		}; 
		vb_preview_element_js['counter'] = function($object_args){
			var $args =Object.assign({}, $object_args);

			var $key =$args.key;
			var $wrapper=$args.wrapper.find('.vb-el-'+$key+' > .vb-counter');
  			var $data =$args.data;
		 	var $counter={};
 			$counter['starting_number']= vb_isset($data,'starting_number','0');
			$counter['ending_number']= vb_isset($data,'ending_number','100');
  			$counter['prefix']= vb_empty($data,'prefix');
			$counter['suffix']= vb_empty($data,'suffix');
			$counter['duration']= vb_isset($data,'duration');
  
			var $html ='';
			$html+='<div class="vb-counter vb-module-top" >';
			$html+='<div class="vb-post-counter" >';
			$html+='<div class="vb-counter-number" >';
			$html+='<span class="vb-txt-number" >'+vb_isset($data,'prefix')+$.vb_rtl_number(vb_isset($data,'starting_number','0'))+vb_isset($data,'suffix')+'</span>';
			$html+='<div class="vb-counter-data">'+$().vb_encode($counter,'dt')+'</div>';
 			$html+='</div>';
  			$html+='<div class="vb-details">';
			$html+=$().vb_element_title($data); 
			$html+='</div>';
			$html+='</div>';
			$html+='</div>';
			$old_html=$wrapper.html();
			if($old_html!==$html){
				$wrapper.html('').append( $html);
			}		
 			$wrapper.vb_box_class_js($data);
   		 
				 
 	  }; 
 	 }); 

	</script>
	<?php
 
}
}
 