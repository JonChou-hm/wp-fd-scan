<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Contact Form 7 Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_contact_form_7_options' ) ) {
add_filter('vb_element_options', 'vb_contact_form_7_options');
function vb_contact_form_7_options($global) {
 	
	
	
	$global['contact_form_7'] = 
	[
		'name'					=> 	esc_html__('Contact Form 7','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/contact_form_7.png',
 		'type'					=>  'element',
		'group'					=>__( 'General', 'visual-builder' ), 
   	]; 
	
 	$option=[];
 
 
	$option['contactform']=
	[
		'name'			=>__('Contact Form','visual-builder'),
		'type'			=> 'select' ,
		"options"		=> 'contactform_7',			
	];
	 	 
	$option['form_style']=
	[
		"name"					=> __('Form Style','visual-builder') ,
   		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "form_style", 
  		"remove_options"		=> array("form_space"), 
		"group"					=> __('Form Style','visual-builder') ,
  	];		
 
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	  						 
 												
    
	$global['contact_form_7']['options']=$option;
     return $global;
} 
}

 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Contact Form_7 Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_contact_form_7_config' ) ) {
add_filter('vb_element_contact_form_7', 'vb_contact_form_7_config');
function vb_contact_form_7_config( $args=array() ) {
 	extract(vb_extract($args));
	
	if(!empty($data['contactform'])){
		$contactform = get_page_by_path($data['contactform'],OBJECT, 'wpcf7_contact_form');
	}
	if (empty($contactform)) {
    $forms = get_posts(array(
        'post_type' => 'wpcf7_contact_form',
        'posts_per_page' => 1,
        'orderby' => 'ID',
        'order' => 'ASC',
    ));
	if (!empty($forms)) {
			$contactform = $forms[0];
		}
	}
	$classes = array(
		 'vb-contact-form'
   	);
 	
	?>
    
	<div class="<?php echo  esc_attr(join( ' ', $classes ));?>">
       <?php 
		if(!empty($contactform->ID)){
			echo do_shortcode('[contact-form-7 id="'.esc_attr($contactform->ID).'" title="" html_class="vb-form"]');
		}
		?>
	</div>	
<?php
}
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		contact_form_7 Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_contact_form_7_css' ) ) {
add_filter('vb_element_css_contact_form_7', 'vb_contact_form_7_css');
function  vb_contact_form_7_css( $args=array() ) {
	extract(vb_extract($args));
	$wrapper=$wrapper.' .vb-el-'.$key.' *';
	$css='';
	$item_css=''; 
	$item_css.=vb_form_style_css($data,$responsive); 
   	$css.=vb_item_css($wrapper,$item_css);
 
	return $css;
 
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		contact_form_7 Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_contact_form_7_style' ) ) {
add_filter('vb_element_style_contact_form_7', 'vb_contact_form_7_style');
function  vb_contact_form_7_style( $args=array() ) {
	extract(vb_extract($args));
	$css='';
	$item_css='';
	$style=array();
  
 	$style=vb_style_fontfamily($style,$data,'form_label_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'form_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'form_button_typography','font_family'); 
  	$style=vb_fontfamily_style($style,$data); 
  	return $style;
 
} 
}
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		contact_form_7 JS
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_contact_form_7' ) ) {
add_action('vb_preview_main_element','vb_preview_contact_form_7');
function  vb_preview_contact_form_7() {
	?>
	<script type="text/javascript" >
jQuery(document).ready(function($) {
		vb_preview_element_css['contact_form_7'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive; 
			
			var $item_css=''; 
			var $css=''; 
  
			$item_css+=vb_form_style_css($data,$responsive); 
 			$css+=vb_item_css($wrapper,$item_css);
   		    return vb_isset($css);
  		};
		 
 
		vb_preview_element_style['contact_form_7'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
 			var $style = {};
 
				$style=vb_style_fontfamily($style,$data,'form_label_typography','font_family');
 				$style=vb_style_fontfamily($style,$data,'form_typography','font_family');
				$style=vb_style_fontfamily($style,$data,'form_button_typography','font_family');
				 
   		    return vb_isset($style);
 		};
 	  
		vb_preview_element_js['contact_form_7'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 	 
		};
	    
	});

	</script>
	<?php
 
}
}