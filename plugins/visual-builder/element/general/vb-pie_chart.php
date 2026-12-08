<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Pie Chart Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_pie_chart_options' ) ) {
add_filter('vb_element_options', 'vb_pie_chart_options');
function vb_pie_chart_options($global) { 
	
	$global['pie_chart'] = 
	[
		'name'					=> 	esc_html__('Pie Chart','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/pie_chart.png',
 		'type'					=>  'element',
		'group'					=>__( 'General', 'visual-builder' ), 
   	]; 
	
 	$option=[];
   	$option['percentage']=
	[
		"name"					=> __('Percentage','visual-builder'),
   		"type"					=> "number",
   		"unit"					=> "%",
   		"max"					=> '100',
   		"range"					=>true,
   		"preview"				=>true,
   		"default"				=> '75',
  		"html_preview"			 => "{{VALUE}}",
   	];
	
	$option['prefix']=
	[
		"name"					=> __('Number Prefix','visual-builder'),
   		"type"					=> "text",
   		"default"				=> '',
   		"preview"				=>true,
   	];
	
	
	$option['suffix']=
	[
		"name"					=> __('Number Suffix','visual-builder'),
   		"type"					=> "text",
   		"default"					=> '%',
   		"preview"				=>true,
   	];
	$option['duration']=
	[
		"name"					=> __('Duration Number','visual-builder'),
   		"type"					=> "number",
   		"placeholder"				=> '2000',
   		"unit"					=> 'ms',
   		"range"					=> true,
   		"max"					=> '5000',
   		"unit"					=> 'ms',
   		"preview"				=>true,
   	];
	$option['chart_style_heading']=
	[
  		"name"					=> __('Chart Style','visual-builder'),
  		"type"					=> "heading",
  		"group"					=> __('Chart Style','visual-builder'),
   	];
	foreach (vb_repsonsive_array() as $id =>$responsive) {
 	 
  	$option['chart_align'.$id]= [
		"name"					=> __('Alignment','visual-builder'),
   		"type"					=> "choose",
  		"preview"				=> true,
  		"responsive"			=> $responsive,
  		"group"					=> __('Chart Style','visual-builder'),
 		"options"				=>   'align',
  	];
 	 
	  
	
 	$option['chart_size'.$id]= array( 
		"name"			=> __('Chart Size','visual-builder'),
		"type"			=> "size",
 		"unit"			=> [''=>'px','em'=>'em','%'=>'%' ],
 		"range"			=>  true,
 		"max"			=>  '500',
 		"range_em"		=>  true,
 		"max_em"		=>  '20',
 		"step_em"		=>  '0.1',
 		"range_%"		=>  true,
 		"max_%"			=>  '300',
 		"step_%"		=>  '1',
  		"group"					=> __('Chart Style','visual-builder'),
   		"responsive"	=> $responsive,
		"preview"		=>true,
   	);	
	
	 
	}


	$option['chart_background']=
	[
  		"name"					=> __('Chart Background Color','visual-builder'),
  		"type"					=> "gradient_color",
		"preview"				=>true,
		"color_picker"			=>true,
  		"group"					=> __('Chart Style','visual-builder'),
   	];	 
	
	$option['chart_border']=[
		"name"					=> __('Chart Border','visual-builder'),
  		"type"					=> "popover",
		"preview"				=>true,
		"number_set"				=>true,
		"side_full_width" 	 		=>true,
 		"options"				=>  'border_mini',	
  		"group"					=> __('Chart Style','visual-builder'),
   		"preview"				=>true,
	]; 	
  
 
 	 $option['chart_shadow_outset']= [
		"name"					=> __('Chart Shadow Outset','visual-builder'),
  		"type"					=> "popover",
		"preview"				=>true,
		"number_set"				=>true,
 		"side_full_width" 			=>true,
  		"group"					=> __('Chart Style','visual-builder'),
 		"options"				=>  'shadow',
 		"remove_options"		=>  array('position'),
  	]; 	
	
 	 $option['chart_shadow_inset']= [
		"name"					=> __('Chart Shadow Inset','visual-builder'),
  		"type"					=> "popover",
		"preview"				=>true,
		"number_set"				=>true,
		"side_full_width" 			=>true,
  		"group"					=> __('Chart Style','visual-builder'),
 		"options"				=>  'shadow',	
 		"remove_options"		=>  array('position'),
 	]; 	
 	
	$option['chart_baz_heading']=
	[
  		"name"					=> __('Chart Bar','visual-builder'),
  		"type"					=> "heading",
  		"group"					=> __('Chart Style','visual-builder'),
		
	];	 
	
	$option['chart_bar_size']=
	[
  		"name"					=> __('Chart Bar Size','visual-builder'),
  		"type"					=> "number",
  		"unit"					=> "px",
  		"default"				=> "10",
  		"range"					=> true,
   		"preview"				=>true,
  		"max"					=> '100',
  		"group"					=> __('Chart Style','visual-builder'),
    ];	 	
	  	
		 
	$option['chart_bar_color']=
	[
  		"name"					=> __('Chart Bar Color','visual-builder'),
  		"type"					=> "gradient_color",
  		"group"					=> __('Chart Style','visual-builder'),
   		"preview"				=>true,
   		"remove_orientation" 	=>true,

   	];	 
	
	
 
	$option['chart_track_color']=
	[
  		"name"					=> __('Track Color','visual-builder'),
  		"type"					=> "color",
  		"group"					=> __('Chart Style','visual-builder'),
   		"preview"				=>true,
		"color_picker"			=>true,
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
	
 	 
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	  						 
 												
    
	$global['pie_chart']['options']=$option;
     return $global;
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Pie Chart Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_pie_chart_config' ) ) {
add_filter('vb_element_pie_chart', 'vb_pie_chart_config');
function  vb_pie_chart_config( $args=array() ) {
  
	extract(vb_extract($args));
	$boxed=!empty($data['boxed'])?'vb-boxed':'';
	 
	 $json=array();
	 
	$chart['percent']= vb_isset($data,'percentage','0');
	  
	$chart['prefix']= vb_empty($data,'prefix');
	$chart['suffix']= vb_empty($data,'suffix');
	$chart['duration']= vb_isset($data,'duration');
 	$chart['bar_size']= vb_empty($data,'chart_bar_size');
	$chart['bar_color']= vb_empty($data,'chart_bar_color');
 	 
 
	?>
 	 <div class="vb-chart-wrap">
 	 <div class="vb-chart">
      	<div class="vb-chart-cover"></div>
     	<div class="vb-canvas"></div>
         <span class="vb-txt-number"><?php echo wp_kses(vb_empty($data,'prefix','').vb_number_replace_simple('0').vb_empty($data,'suffix',''),vb_kses());?></span>
        <div class="vb-chart-data"><?php echo wp_kses(vb_encode($chart,'dt'),vb_kses());?></div></div>
     </div>
  
 <?php
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Pie Chart Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_pie_chart_css' ) ) {
add_filter('vb_element_css_pie_chart', 'vb_pie_chart_css');
function  vb_pie_chart_css( $args=array() ) {
	extract(vb_extract($args));
	$css='';
	 $item_css='';
	 
	$wrapper=$wrapper.' .vb-el-'.$key.' *';

	$css='';
	$item_css=''; 
	$item_css.=vb_var('--vb-cht-ag',$data,'align'.$responsive);
	$item_css.=vb_var_size('--vb-cht-sz',$data,'chart_size'.$responsive);
	if(empty($responsive)){
		$item_css.=vb_var_background_color('--vb-cht',$data,'chart_background');
		$item_css.=vb_var_border_mini('--vb-cht',$data,'chart_border');
		$item_css.=vb_var_box_shadow('--vb-cht-out',$data,'chart_shadow_outset');
		$item_css.=vb_var_box_shadow('--vb-cht-in',$data,'chart_shadow_inset');
		$item_css.=vb_var_unit('--vb-cht-bar-sz',$data,'chart_bar_size','px');
		$item_css.=vb_var('--vb-cht-tr-cr',$data,'chart_track_color');
	}
	$item_css.=vb_style_css('--vb-num',$data,'number',$responsive);
   	$css.=vb_item_css($wrapper,$item_css);
 	return $css;
 
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Pie Chart Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_pie_chart_style' ) ) {
add_filter('vb_element_style_pie_chart', 'vb_pie_chart_style');
function  vb_pie_chart_style( $args=array() ) {
	extract(vb_extract($args));
	$css='';
	$item_css='';
	$style=array();
	$style=vb_style_fontfamily($style,$data,'number_typography','font_family');
   return $style;
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Preview Pie Chart
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_pie_chart' ) ) {
add_action('vb_preview_main_element','vb_preview_pie_chart');
function vb_preview_pie_chart() {
	?>
	<script type="text/javascript" >
	
 	jQuery(document).ready(function($) {
		
		vb_preview_element ['pie_chart'] = function($object_args){
			var $args =Object.assign({}, $object_args);

    		 var $data =$args.data;
 			var $chart={};
			$chart['percent']= vb_isset($data,'percentage','0');
 			$chart['prefix']= vb_empty($data,'prefix');
			$chart['suffix']= vb_empty($data,'suffix');
			$chart['duration']= vb_isset($data,'duration');
 			$chart['bar_size']= vb_empty($data,'chart_bar_size');
			$chart['bar_color']= vb_empty($data,'chart_bar_color');
  
 
			var $html='';
			 $html+='<div class="vb-chart-wrap">';
			 $html+='<div class="vb-chart">';
			 $html+='<div class="vb-chart-cover"></div>';
			 $html+='<div class="vb-canvas"></div>';
			 $html+='<span class="vb-txt-number">'+vb_isset($data,'prefix')+$.vb_rtl_number('0')+vb_isset($data,'suffix')+'</span>';
			 $html+='<div class="vb-chart-data">'+$().vb_encode($chart,'dt')+'</div>';
			 $html+='</div>';
			 $html+='</div>';
			 
			return  $html;
           
 	  };
 	 	 
 		vb_preview_element_css['pie_chart'] = function($object_args){
			var $args =Object.assign({}, $object_args);

			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
			
			var $css='';
			var $item_css='';
			$item_css+=vb_var('--vb-cht-ag',$data,'chart_align'+$responsive);
			$item_css+=vb_var_size('--vb-cht-sz',$data,'chart_size'+$responsive);
			if(vb_isset($responsive)===''){
				$item_css+=vb_var_background_color('--vb-cht',$data,'chart_background');
				$item_css+=vb_var_border_mini('--vb-cht',$data,'chart_border');
				$item_css+=vb_var_box_shadow('--vb-cht-out',$data,'chart_shadow_outset');
				$item_css+=vb_var_box_shadow('--vb-cht-in',$data,'chart_shadow_inset');
				$item_css+=vb_var_unit('--vb-cht-bar-sz',$data,'chart_bar_size');
				$item_css+=vb_var('--vb-cht-tr-cr',$data,'chart_track_color');
			}
			$item_css+=vb_style_css('--vb-num',$data,'number',$responsive);
			$css+=vb_item_css($wrapper,$item_css);
			return vb_isset($css);
 		};
 
		vb_preview_element_style['pie_chart'] = function($object_args){
			var $args =Object.assign({}, $object_args);
 			var $key =$args.key;
 			var $data =$args.data;
 			var $style = {};
			$style=vb_style_fontfamily($style,$data,'number_typography','font_family');
			return vb_isset($style);
		};		

 
		vb_preview_element_js['pie_chart'] = function($object_args){
			var $args =Object.assign({}, $object_args);

			var $key =$args.key;
			var $wrapper=$args.wrapper.find('.vb-el-'+$key+' .vb-chart-wrap');
  			var $data =$args.data;
 			var $chart={};
			$chart['percent']= vb_isset($data,'percentage','0');
 			$chart['prefix']= vb_empty($data,'prefix');
			$chart['suffix']= vb_empty($data,'suffix');
			$chart['duration']= vb_isset($data,'duration');
 			$chart['bar_size']= vb_empty($data,'chart_bar_size');
			$chart['bar_color']= vb_empty($data,'chart_bar_color');
  
 
			var $html='';
			 $html+='<div class="vb-chart">';
			 $html+='<div class="vb-chart-cover"></div>';
			 $html+='<div class="vb-canvas"></div>';
			 $html+='<span class="vb-txt-number">'+vb_isset($data,'prefix')+$.vb_rtl_number('0')+vb_isset($data,'suffix')+'</span>';
			 $html+='<div class="vb-chart-data">'+$().vb_encode($chart,'dt')+'</div>';
			 $html+='</div>';
			  
			$old_html=$wrapper.html();
			if($old_html!==$html){
				$wrapper.html('').append( $html);
			}
  			
			
           
 	  };
	 }); 
	</script>
	<?php
 
}
}
 