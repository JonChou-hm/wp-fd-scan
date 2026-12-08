<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Html Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_html_options' ) ) {
add_filter('vb_element_options', 'vb_html_options');
function vb_html_options($global) {
 	
 	$global['html'] = 
	[
		'name'			=> 	esc_html__('HTML','visual-builder'),
 		'img'			=>  VISUALBUILDER_DIR.'framework/assets/image/element/html.png',
 		'type'			=>  'element',
		'group'				=>__( 'General', 'visual-builder' ), 
   	]; 
 	$option=[];
    $option['html']=
	[
		"name"					=> __('HTML Code','visual-builder'),
   		"type"					=> "code",
  		"preview"				=> true,
   		"full_width"		=> true,
 	];
     
	 
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	 
	  							
    
	$global['html']['options']=$option;
     return $global;
}  
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Html Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_html_config' ) ) {
add_filter('vb_element_html', 'vb_html_config');
function  vb_html_config( $args=array() ) {
 	extract(vb_extract($args));
   	echo '<div class="vb-txt-text>'; 
 		echo wp_kses(vb_isset($data,'html',' '),vb_kses()) ;
 	echo '</div>';
}
}

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Preview Html
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_html' ) ) {
add_action('vb_preview_main_element','vb_preview_html');
function  vb_preview_html() {
	?>
	<script type="text/javascript" >
	
		vb_preview_element['html'] = function($object_args){
			var $args =Object.assign({}, $object_args);

			var $data=$args.data;
			var html ='<div class="vb-txt-text-block">'+vb_isset($data,'html',' ')+'</div>';
			return html;
		};  
		vb_preview_element_js['html'] = function($object_args){
			var $args =Object.assign({}, $object_args);

			var $key =$args.key;
			var $wrapper=$args.wrapper.find('.vb-el-'+$key+' .vb-txt-text');
   			var $data =$args.data;
			var $old_html=$wrapper.html();
			var $html =vb_isset($data,'html',' ');
			if($old_html!==$html){
				$wrapper.html('').append($html);
			}
  	  }; 
	  
	</script>
	<?php
 
}
}