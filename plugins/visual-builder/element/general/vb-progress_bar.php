<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Progress Bar Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_progress_bar_options' ) ) {
add_filter('vb_element_options', 'vb_progress_bar_options');
function vb_progress_bar_options($global) {
 	 
	$global['progress_bar'] = 
	[
		'name'					=> 	esc_html__('Progress Bar','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/progress_bar.png',
 		'type'					=>  'element',
		'group'					=>__( 'General', 'visual-builder' ), 
   	]; 
	
 	$option=[];
  	$option['title']=
	[
		"name"					=> __('Progress Bar Title','visual-builder'),
   		"type"					=> "text",
		"default"				=> __('Title','visual-builder'),	
  		"preview"				=>true,
  		"html_preview"			 => "{{VALUE}}",
  		"input_width"				=>'100%',
  	];
 	$option['percentage']=
	[
		"name"					=> __('Percentage','visual-builder'),
   		"type"					=> "number",
   		"default"				=> '50',
   		"unit"					=> '%',
   		"range"					=> true,
   		"max"					=> '100',
		"preview"				=>true,
  	];
	
	$option['bar_duration']=
	[
		"name"					=> __('Duration','visual-builder'),
   		"type"					=> "number",
   		"default"				=> '2000',
   		"preview"				=>true,
   		"range"					=> true,
   		"max"					=> '5000',
   		"unit"					=> 'ms',
  	];
	
	
	$option['style_layout']=
	[
		"name"					=> __('Style','visual-builder'),
   		"type"					=> "select",
   		"default"				=> 'style-1',
   		"preview"				=> true,
 		"options"				=>  array( 
										"style-1"			=> __('Style 1','visual-builder'),
										"style-2"			=> __('Style 2','visual-builder'),
										"style-3"			=> __('Style 3','visual-builder'),
  									), 
		
  	];
	
  
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Progress Bar Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
 
	$option['progress_bar_heading']=
	[
		"name"					=> __('Progress Bar Style','visual-builder'),
   		"type"					=> "heading",
  		"group"					=>  __('Progress Bar','visual-builder'),
 	 
	];
	
 
	
	
	foreach (vb_repsonsive_array() as $id =>$responsive) {
 
  	$option['progress_bar_space'.$id]=
	[
		"name"					=> __('Outer Spacing','visual-builder'),
		"type"					=> "size",
 		"unit"					=> [''=>'px','em'=>'em','%'=>'%' ],
 		"range"					=>  true,
 		"max"					=>  '100',
 		"range_em"				=>  true,
 		"max_em"				=>  '10',
 		"step_em"				=>  '0.1',
 		"range_%"				=>  true,
 		"max_%"					=>  '200',
 		"step_%"				=>  1,
 		"or_fold"				=>  array('style-1'=>'style_layout'),
   		"responsive"			=> $responsive,
		"preview"				=>true,
		"size_picker"			=> "space_size",
 		"group"					=>  __('Progress Bar','visual-builder'),
		
   	];	
  	$option['progress_bar_height'.$id]=
	[
		"name"					=> __('Height','visual-builder'),
		"type"					=> "size",
 		"unit"					=> [''=>'px','em'=>'em','%'=>'%' ],
 		"range"					=>  true,
 		"max"					=>  '200',
 		"range_em"				=>  true,
 		"max_em"				=>  '20',
 		"step_em"				=>  '0.1',
 		"range_%"				=>  true,
 		"max_%"					=>  '400',
 		"step_%"				=>  1,
		"responsive"			=> $responsive,
		"preview"				=>true,
 		"group"					=>  __('Progress Bar','visual-builder'),
		
   	];	
	
	}
	
	$option['progress_bar_background']=[
		"name"					=> __('Background Color','visual-builder'),
   		"type"					=> "gradient_color",
  		"preview"				=> true,
 		"group"					=>  __('Progress Bar','visual-builder'),
		"color_picker"			=>true,
 	 
	];
	
 	$option['progress_bar_radius']= [
		"name"					=> __('Bar Radius','visual-builder'),
  		"type"					=> "multi_options",
		"preview"				=> true,
		"side_full_width"		=> true,
		"name_bottom"		 	=> true,
  		"number_set"				=> true,
		
		"flex"			 		=> true,
  		"group"					=>  __('Progress Bar','visual-builder'),
		"options"				=>  'radius',						
	]; 	
	
 	$option["progress_bar_container_style"]=
	[
		"name"					=>  __('Progress Bar Container Style','visual-builder'),
   		"type"					=> "toggle",
 		"icon"					=> 	'vb_icn_style',
		'prefix'				=> 'progress_bar_container_',
		"options"				=> 	'box_normal_mini_style',
  		"group"					=>  __('Progress Bar','visual-builder'),
		
		
  	];   		
	 
	
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Progress Bar Title
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
	
 
	$option['title_style']=
	[
		"name"					=>  __('Title Style','visual-builder'),
  		"type"					=> "total_control",
		"preview"				=> 	true,
 		"group"				=>  __('Title Style','visual-builder'),
		"prefix"				=> 	'title_',
  		"options"				=> "text_normal_style", 
		"group"					=>  __('Title Style','visual-builder'),
   		"remove_options"		 => array(


										'title_space', 
										'title_align', 
										'title_text_stroke', 
										'title_typography_second', 
 									),
									 
	];	 	 
	
	$option['title_style']['change_options']['title_typography']['change_options']['line_height']='';
	
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Progress Bar Number
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/   
 	
	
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
										'number_text_stroke', 
										'number_typography_second', 

 									),
									 
	];	 	 
	
	$option['number_style']['change_options']['number_typography']['change_options']['line_height']='';
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	 
	  									
    
	$global['progress_bar']['options']=$option;
     return $global;
} 
}
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		progress_bar Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_progress_bar_config' ) ) {
add_filter('vb_element_progress_bar', 'vb_progress_bar_config');
function  vb_progress_bar_config( $args=array() ) {
  
	extract(vb_extract($args));
 	$style = vb_empty($data,'style_layout','style-1');
 	$title = vb_empty($data,'title','');
	$percentage = vb_empty($data,'percentage','');
   
  	$classes = array(
 		'vb-progress',
 		'vb-progress-bar-'.$style,
    	);
 	
	?>
    <div class="<?php echo  esc_attr(join( ' ', $classes ));?>">
  
	<div class="vb-progress-item-main"  >
 
		<?php if($style=='style-1'){?>
			<div class="vb-progress-title-wrap">
				<div class="vb-tl-title"><?php echo esc_html($title);?></div>
				<div class="vb-txt-number"><?php echo esc_html(vb_number_replace_simple(esc_html__('0%','visual-builder')));?></div>
			</div>
		<?php } ?>
                 
			<div class="vb-bar-wrap">
				<div class="vb-progress-bar " data-bar-percent="<?php echo esc_attr($percentage);?>"  data-bar-duration="<?php echo esc_attr(vb_empty($data,'bar_duration','2000'));?>"   >
			</div> 
                        
		<?php if($style=='style-2' || $style=='style-3' ){?>
			<div class="vb-progress-title-wrap">
				<div class="vb-tl-title"><?php echo esc_html($title);?></div>
 				<div class="vb-txt-number"><?php echo esc_html(vb_number_replace_simple(__('0%','visual-builder')));?></div> 
 			</div>
		<?php } ?>
		</div>
	</div>
	</div>
 
 <?php
}
}
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		progress_bar Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_progress_bar_css' ) ) {
add_filter('vb_element_css_progress_bar', 'vb_progress_bar_css');
function  vb_progress_bar_css( $args=array() ) {
	extract(vb_extract($args));
	$wrapper=$wrapper.' .vb-el-'.$key.' *';

	$css='';
	$item_css=''; 
	
	$item_css.=vb_var_size('--vb-bar-ht',$data,'progress_bar_height'.$responsive,'px');
	$item_css.=vb_var_size('--vb-bar-sp',$data,'progress_bar_space'.$responsive,'px');

	if(empty($responsive)){ 
		$item_css.=vb_var_unit('--vb-bar-dr',$data,'bar_duration','ms');
		$item_css.=vb_var_unit('--vb-bar-pr',$data,'percentage','%');
		$item_css.=vb_var_background_color('--vb-bar',$data,'progress_bar_background');
		$item_css.=vb_var_border_radius('--vb-bar',$data,'progress_bar_radius');
  
   	}
	$item_css.=vb_style_css('--vb-bar-wp',$data,'progress_bar_container',$responsive); 
	$item_css.=vb_style_css('--vb-num',$data,'number',$responsive);
	$item_css.=vb_style_css('--vb-tl',$data,'title',$responsive);	
     
 	$css.=vb_item_css($wrapper,$item_css);
    
	return $css;
 
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		progress_bar Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_progress_bar_style' ) ) {
add_filter('vb_element_style_progress_bar', 'vb_progress_bar_style');
function  vb_progress_bar_style( $args=array() ) {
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
 																		progress_bar JS
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_progress_bar' ) ) {
add_action('vb_preview_main_element','vb_preview_progress_bar');
function  vb_preview_progress_bar() {
	?>
	<script type="text/javascript" >
 	jQuery(document).ready(function($) {
		vb_preview_element['progress_bar'] = function($object_args){
			var $args =Object.assign({}, $object_args);
    
   			var $data =$args.data;
  			var $html='';
			$html+='<div class="vb-progress vb-progress-bar-style-1">';
			$html+='<div class="vb-progress-item-main">';
				$html+='<div class="vb-progress-title-wrap">';
					$html+='<div class="vb-tl-title">'+vb_isset($data,'title','')+'</div>';
					$html+='<div class="vb-txt-number">'+$.vb_rtl_number('0%')+'</div>';
         	   $html+='</div>';
				$html+='<div class="vb-bar-wrap">';
					$html+='<div class="vb-progress-bar " data-bar-percent="50"  data-bar-duration="2000"   ></div>';
				$html+='</div>';
			$html+='</div>';
			$html+='</div>';
			return $html;
		}; 
		
	 
		vb_preview_element_css['progress_bar'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
			
			var $css='';
			var $item_css='';
			$item_css+=vb_var_size('--vb-bar-ht',$data,'progress_bar_height'+$responsive,'px');
			$item_css+=vb_var_size('--vb-bar-sp',$data,'progress_bar_space'+$responsive,'px');
			if(vb_isset($responsive)===''){ 
				$item_css+=vb_var_unit('--vb-bar-dr',$data,'bar_duration','ms');
				$item_css+=vb_var_unit('--vb-bar-pr',$data,'percentage','%');
 				$item_css+=vb_var_background_color('--vb-bar',$data,'progress_bar_background');
				$item_css+=vb_var_border_radius('--vb-bar',$data,'progress_bar_radius');
 
			 
 			}
			$item_css+=vb_style_css('--vb-bar-wp',$data,'progress_bar_container',$responsive); 
			$item_css+=vb_style_css('--vb-num',$data,'number',$responsive);
			$item_css+=vb_style_css('--vb-tl',$data,'title',$responsive);		
			$css+=vb_item_css($wrapper,$item_css);
			return vb_isset($css);
 		};
		
		 
		vb_preview_element_style['progress_bar'] = function($object_args){
			var $args =Object.assign({}, $object_args);
 			var $key =$args.key;
 			var $data =$args.data;
 			var $style = {};
 			$style=vb_style_fontfamily($style,$data,'number_typography','font_family');
 			$style=vb_style_fontfamily($style,$data,'title_typography','font_family');
			return vb_isset($style);
		};
 	  
		vb_preview_element_js['progress_bar'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper=$args.wrapper.find('.vb-el-'+$key+' .vb-progress');
  			var $data =$args.data;
   			var $style = vb_isset($data,'style_layout','style-1');
 			var $title =  vb_isset($data,'title');
			var $percentage = vb_isset($data,'percentage','0');
			var $html='';
			if($style ==='style-1'){
                $html+='<div class="vb-progress-title-wrap">';
					$html+='<div class="vb-tl-title">'+$title+'</div>';
					$html+='<div class="vb-txt-number">'+$.vb_rtl_number($percentage)+'%</div>';
              $html+='</div>';
			}
                  
           $html+='<div class="vb-bar-wrap">';
			$html+='<div class="vb-progress-bar " data-bar-percent="'+$percentage+'"  data-bar-duration="'+vb_isset($data,'bar_duration','2000')+'"   ></div>';
			if($style ==='style-2' || $style ==='style-3' ){
                $html+='<div class="vb-progress-title-wrap">';
					$html+='<div class="vb-tl-title">'+$title+'</div>';
 					$html+='<div class="vb-txt-number">'+$.vb_rtl_number($percentage)+'%</div>';
               $html+='</div>';
			}
                    
			
			$progress_bar=$wrapper.find('.vb-progress-item-main').html();
			if($progress_bar!==$html){
			$wrapper.find('.vb-progress-item-main').html('').append( $html);
			}
           	$wrapper.vb_add_class(
				 
				vb_isset($data),
				'style_layout',
				'vb-progress-bar-{{VALUE}}',
				'vb-progress-bar-style-1 vb-progress-bar-style-2 vb-progress-bar-style-3 vb-progress-bar-style-4',
				'vb-progress-bar-style-1'
			);
		   
 	  };
	 }); 

	</script>
	<?php
}
}