<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Nav Logo Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_nav_logo_options' ) ) {
add_filter('vb_element_options_vb_header', 'vb_nav_logo_options');
function vb_nav_logo_options($global) {
 	 
	$global['nav_logo'] = 
	[	
		'name'					=> 	esc_html__('Nav Logo','visual-builder'),
		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/header/nav_logo.png',
 		'type'					=>  'element',
		'group'					=>__( 'Header', 'visual-builder' ), 
   	]; 
	
 	$option=[];
   	$option['logo']=
	[
		"name"					=> __('Logo','visual-builder'),
   		"type"					=> "image",
 		"default"				=>  array(
										'id'=> vb_header_default('logo'),
										'url'=> vb_header_default('logo')
									),
  	];
	
 	$option['logo_size']=
	[
		"name"					=> __('Logo Size','visual-builder'),
   		"type"					=> "select",
   		"options"				=> "image_size",
  	];
	 
	$option['html_tag']=
	[ 
		"name"					=> __('HTML Tag','visual-builder'),
   		"type"					=> "select",
  		"preview"				=> true,
  		"options"				=> array( 
										''		=>	 esc_html__('Default','visual-builder'),				
										'h1'	=> 'h1',						
										'h2' 	=> 'h2',						
										'h3' 	=> 'h3',						
										'h4' 	=> 'h4',						
										'h5' 	=> 'h5',						
										'h6' 	=> 'h6',						
										'p'		=> 'p',						
										'div'	=> 'div',						
										'span'	=> 'span',						
									),
 		  
	];
	
  	
 
	$option['nav_margin']=
		[
			"name"					=> __('Margin','visual-builder'),
			"type"					=> "multi_options" ,
			"side_full_width"		=> true,
			"name_bottom"		 	=> true,
			"flex"			 		=> true,
			"preview"				=> true,
 			"options"				=> 'padding' ,
 			"number_set"			=> true ,
  			"group"					=>  __('Layout','visual-builder'),
 					  
	];
	$option['nav_layout_width']= 
	[
		"name"					=> __('Width Layout','visual-builder'),
   		"type"					=> "radio",
    		"group"					=>  __('Layout','visual-builder'),
 		"preview"				=> true,
		"options"				=> array(
										"" =>__('Auto','visual-builder'),
 										"full" =>__('Full Width','visual-builder'),
									),
 	];   	
 	$option['logo_width']=
	[
		"name"					=> __('Width','visual-builder'),
   		"type"					=> "number",
		"unit"					=> 'px',
		"range"					=> true,
		"max"					=> '1000',
 
  		"preview"				=> true,
  			"group"					=>  __('Layout','visual-builder'),
  	];
	
 	$option['logo_max_width']=
	[
		"name"					=> __('Max Width','visual-builder'),
   		"type"					=> "number",
		"unit"					=> 'px',
		"range"					=> true,
		"max"					=> '1000',
    		"preview"				=> true,
  			"group"					=>  __('Layout','visual-builder'),
  	];
	
	
 	$option['logo_height']=
	[
  			"name"					=>  __('Height','visual-builder'),
   		"type"					=> "number",
		"unit"					=> 'px',
		"range"					=> true,
		"max"					=> '1000',
 
   		"preview"				=> true,
  			"group"					=>  __('Layout','visual-builder'),
  	];
 	$option['sticky_logo_height']=
	[
  			"name"					=>  __('Sticky Height','visual-builder'),
   		"type"					=> "number",
		"unit"					=> 'px',
		"range"					=> true,
		"max"					=> '1000',
 
   		"preview"				=> true,
  			"group"					=>  __('Layout','visual-builder'),
  	];

 
	$global['nav_logo']['options']=$option;
     return $global;
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Nav Logo Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_nav_logo_config' ) ) {
add_filter('vb_element_nav_logo', 'vb_nav_logo_config');
function  vb_nav_logo_config( $args=array() ) {
  
	extract(vb_extract($args));
 	$logo_id = vb_empty($data,'logo',vb_header_default('logo'));
	if(is_array($logo_id)){
		$logo_id = vb_empty($logo_id,'id');
	}
  	$logo_size = vb_empty($data,'logo_size','full');
	$logo =  wp_get_attachment_image_src($logo_id, $logo_size);
 	$logo_src = vb_isset($logo,0);
  	$width =vb_empty($logo,1);
	$height =vb_empty($logo,2);

 
  	if(strpos($logo_id,'http')!==false){
		$logo_src =$logo_id;
	} 
	
 	$link_to=vb_empty($data,'link_to');
  	$link_attr='';
  
	$class='';
	$html_tag = vb_empty($data,'html_tag','div');

  
    
	echo '<'.wp_kses($html_tag,vb_kses()).' class="vb-nav-logo vb-nav-list">';
	?> 
      
		<a  title="<?php echo esc_attr(bloginfo('name')); ?>" href="<?php echo esc_url(home_url( '/') ); ?>">
			<img class="vb-logo-main" alt="<?php echo esc_attr(bloginfo('name')); ?>" src="<?php echo esc_url($logo_src); ?>"  width="<?php echo esc_attr($width);?>" width="<?php echo esc_attr($height);?>"   />
		</a>
		  
   <?php
	echo '</'.wp_kses($html_tag,vb_kses()).'>';
  
 
} 
}

 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Nav Logo Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_nav_logo_css' ) ) {
add_filter('vb_element_css_nav_logo', 'vb_nav_logo_css');
function vb_nav_logo_css( $args=array() ) {
	extract(vb_extract($args));
	$css='';
	$item_css='';
	 
	$wrapper=$wrapper.' aside.vb-el-'.$key.'.vb-element-nav_logo';

	$css=''; 
 
	if(empty($responsive)){
		$nav_css =vb_var_unit('--vb-logo-wt',$data,'logo_width','px');
		$nav_css.=vb_var_unit('--vb-logo-mx-wt',$data,'logo_max_width','px');
		$nav_css.=vb_var_unit('--vb-logo-ht',$data,'logo_height','px'); 
		$nav_css.=vb_var_unit('--vb-sticky-logo-ht',$data,'sticky_logo_height','px'); 
  		$nav_css.=vb_var_padding_block('--vb-nav-mg',$data,'nav_margin');				
   		$css.=vb_item_css($wrapper.'',$nav_css);
  
	}	 
  	return $css;
 
} 
} 
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Preview Nav Logo
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_nav_logo' ) ) {
 add_action('vb_preview_main_element','vb_preview_nav_logo');
function vb_preview_nav_logo() {
	?>
	<script type="text/javascript" >
	 jQuery(document).ready(function($) {
		vb_preview_element_css['nav_logo'] =  function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper =$args.wrapper+' aside.vb-el-'+$key+'.vb-element-nav_logo';
			var $data =$args.data;
			var $responsive =$args.responsive;
			var $css='';
 			var $item_css=''; 
 			
			if($responsive===''){
				var $nav_css =vb_var_unit('--vb-logo-wt',$data,'logo_width','px');
				$nav_css+=vb_var_unit('--vb-logo-mx-wt',$data,'logo_max_width','px');
				$nav_css+=vb_var_unit('--vb-logo-ht',$data,'logo_height','px'); 
				$nav_css+=vb_var_unit('--vb-sticky-logo-ht',$data,'sticky_logo_height','px'); 
				$nav_css+=vb_var_padding_block('--vb-nav-mg',$data,'nav_margin');				
				$css+=vb_item_css($wrapper+'',$nav_css);
		  
			}	
			return vb_isset($css); 
		}; 
		 
	});

	</script>
	<?php
}
}

 