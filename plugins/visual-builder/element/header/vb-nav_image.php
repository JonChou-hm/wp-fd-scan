<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Nav image Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_nav_image_options' ) ) {
add_filter('vb_element_options_vb_header', 'vb_nav_image_options');
function vb_nav_image_options($global) {
 	 
	$global['nav_image'] = 
	[
		'name'					=> 	esc_html__('Nav Image','visual-builder'),
		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/header/nav_image.png',
 		'type'					=>  'element',
 		'group'				=>__( 'Header', 'visual-builder' ), 
   	]; 
 
 
	 /*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																			General
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/
 	$option['image']=
	[
		"name"					=> __('Image','visual-builder'),
   		"type"					=> "image",
		"default"				=>  array(
										'id'=>VISUALBUILDER_DIR.'assets/image/image.jpg',
										'url'=>VISUALBUILDER_DIR.'assets/image/image.jpg'
									),
  	];
	
 	$option['image_size']=
	[
		"name"					=> __('Image Size','visual-builder'),
   		"type"					=> "select",
   		"options"				=> "image_size",
  	];
	 
 	$option['link']=
	[
    	"type"					=> "url",
   		"placeholder"			=> __('Paste URL or type','visual-builder'),
   		"side_full_width"		=> true,
  		"preview"				=> true,
    	"options"				=> 'url',
  	];
 

	 /*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																			Layout
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/
 
$option['nav_margin']=
		[
			"name"					=> __('Margin','visual-builder'),
			"type"					=> "multi_options" ,
			"side_full_width"		=> true,
			"name_bottom"		 	=> true,
			"flex"		 			=> true,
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
	
 	$option['image_width']=
	[
		"name"					=> __('Image Max Width','visual-builder'),
   		"type"					=> "number",
		"unit"					=> '%',
		"range"					=> true,
		"max"					=> '100',
    	"group"					=>  __('Layout','visual-builder'),
		"preview"				=> true,
  	];
	
  
 	$option['image_height']=
	[
  			"name"					=>  __('Image Max Height','visual-builder'),
   		"type"					=> "number",
		"unit"					=> 'px',
		"range"					=> true,
		"max"					=> '1000',
    		"preview"				=> true,
  		"group"					=>  __('Layout','visual-builder'),
  	];
 	$option['sticky_image_height']=
	[
  			"name"					=>  __('Sticky Image Max Height','visual-builder'),
   		"type"					=> "number",
		"unit"					=> 'px',
		"range"					=> true,
		"max"					=> '1000',
 
   		"preview"				=> true,
  			"group"					=>  __('Layout','visual-builder'),
  	];
 

 
      
 	$option['image_style_heading']=[
		"name"					=>  __('Image Style','visual-builder'),
		"type"					=> "heading" ,
 		"group"					=>  __('Image Style','visual-builder'),
											 
  
	]; 	
	
 
 	$option['object_fit']=[
		"name"					=> __('Object Fit','visual-builder'),
		"type"					=> "select" ,
		"preview"				=> 	true,
		"group"					=>  __('Image Style','visual-builder'),
 
 		"options"				=>  array(
										''			=>	__('Default','visual-builder'),
										'fill'			=>	__('Fill','visual-builder'),
										'cover'			=>	__('Cover','visual-builder'),
										'contain'			=>	__('Contain','visual-builder'),
 									),
						
											 
  
	]; 	
	
 
 	$option['object_position']=[ 
		"name"					=> __('Object Fit Position','visual-builder'),
		"type"					=> "select" ,
		"preview"				=> 	true,
 		"or_fold"				=> array('cover'=>'object_fit'),
		"options"				=> 'object_position',
  			"group"					=>  __('Image Style','visual-builder'),
		
 	]; 	
	

	
 
	 /*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																			Nav Style
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/

 	$option['image_style']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
   		"group"					=> __('Image Style','visual-builder'),
  		"prefix"				=> 'image_', 
  		"options"				=> 'prefix_style', 
  		"remove_options"		=> array(
									'image_color',
									'image_hover_color',
									'image_icon_color',
									'image_icon_hover_color',
									'image_text_shadow',
									'image_hover_text_shadow',
									'image_text_stroke',
									'image_hover_text_stroke',
									'image_background',
									'image_hover_background',
									'image_transition',
									), 
	];	
	
	
  	  					
 	$global['nav_image']['options']=$option;
     return $global;
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Nav image Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_nav_image_config' ) ) {
add_filter('vb_element_nav_image', 'vb_nav_image_config');
function  vb_nav_image_config( $args=array() ) {
	extract(vb_extract($args));
  	$classes = array();
	$classes[]='vb-nav-image vb-nav-list ';
 
  	$link_class="";
 	$link='';
 	$img='img';
 	
 	$image_id = vb_empty($data,'image',VISUALBUILDER_DIR.'assets/image/image_mini.jpg');
	if(is_array($image_id)){
		$image_id = vb_empty($image_id,'id');
	}
	
	$image_size = vb_empty($data,'image_size','full');
	$image =  wp_get_attachment_image_src($image_id, $image_size);
	
	
    $alt = get_post_meta( $image_id, '_wp_attachment_image_alt', true );
	$image_src = vb_isset($image,0);
  	$width =vb_empty($image,1);
	$height =vb_empty($image,2);
   	$image_full =  wp_get_attachment_image_src($image_id, 'full');
	$image_full_src = vb_isset($image_full,0);
 
  	if(strpos($image_id,'http')!==false){
		$image_src =$image_id;
		$image_full_src =$image_id;
	} 
	
	$link_attr =vb_element_url(vb_empty($data,'link'));
		$class.='vb-img-'.vb_empty($data,'image_stretch','auto');

 	?>
    
    <div class="<?php echo  esc_attr(join( ' ', $classes ));?>">

       
		<?php 
		if(!empty($link_attr)){ 
			echo wp_kses('<a '.$link_attr.' >',vb_kses());
		}
		echo wp_kses("<{$img} src='{$image_src}' width='{$width}' height='{$height}' alt='{$alt}'  >",vb_kses());
 
		if(!empty($link_attr)){ 
			echo '</a>';
		}
		?>
 		 
 	</div>    
 
<?php 
	
	
}
}
 
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Nav image Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_nav_image_css' ) ) {
add_filter('vb_element_css_nav_image', 'vb_nav_image_css');
function  vb_nav_image_css( $args=array() ) {
	extract(vb_extract($args));
	$css='';
	$wrapper=$wrapper.' aside.vb-el-'.$key.'.vb-element-nav_image';
	if(empty($responsive)){	
	 
		$item_css=vb_menu_style_css('--vb-nav',$data,'nav');
		$item_css.=vb_style_css('--vb-img',$data,'image','','','','');
		$item_css.=vb_var_unit('--vb-sticky-img-ht',$data,'sticky_image_height','px');
		if(!empty($data['object_fit'])){
			$item_css.=vb_var('--vb-img-ob-fit',$data,'object_fit');
 			$item_css.=vb_var('--vb-img-ob-pos',$data,'object_position');
		} 
 		$css.=vb_item_css($wrapper,$item_css);
 	}
 	return $css;
}
}
 
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Preview Nav image
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_nav_image' ) ) {
add_action('vb_preview_main_element','vb_preview_nav_image');
function vb_preview_nav_image() {
	?>
	<script type="text/javascript" >
	 
 	jQuery(document).ready(function($) {
		vb_preview_element_css['nav_image'] =  function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper =$args.wrapper;
			var $data =$args.data;
			var $responsive =$args.responsive;
  			$wrapper=$wrapper+' aside.vb-el-'+$key+'.vb-element-nav_image';
 			var $css='';
 			if($responsive==''){
	 
				$item_css=vb_menu_style_css('--vb-nav',$data,'nav');
				$item_css+=vb_style_css('--vb-img',$data,'image','','','','');
				$item_css+=vb_var_unit('--vb-sticky-img-ht',$data,'sticky_image_height','px');
				if(vb_empty($data,'object_fit')){
 					$item_css+=vb_var('--vb-img-ob-fit',$data,'object_fit');
					$item_css+=vb_var('--vb-img-ob-pos',$data,'object_position');
				} 
				
				$css+=vb_item_css($wrapper,$item_css);
				
			 
  			}
			return vb_isset($css);  
		};
  
	});

	</script>
	<?php
}
}
 
 
 