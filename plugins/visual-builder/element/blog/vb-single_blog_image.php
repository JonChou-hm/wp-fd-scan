<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Image Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_single_blog_image_options' ) ) {
add_filter('vb_element_options_vb_single_blog', 'vb_single_blog_image_options');
function vb_single_blog_image_options($global) {
 	 
	$global['single_blog_image'] = 
	[	
		'name'					=> __('Single Blog Image','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/blog/single_blog_image.png',
		'type'					=>  'container',
		'container'				=>  true,
 		'group'					=>__( 'Blog','visual-builder' ), 
   	]; 
	
 	$option=[];
   	$option['image']=
	[
		"name"					=> __('Example Featured Image','visual-builder'),
   		"type"					=> "image",
		"default"				=>  array(
										'id'=>VISUALBUILDER_DIR.'assets/image/image.jpg',
										'url'=>VISUALBUILDER_DIR.'assets/image/image.jpg'
									),
  	];
	
   	$option['fallback_image']=
	[
		"name"					=> __('Fallback Featured Image','visual-builder'),
   		"type"					=> "image",
   	];	
	
 	$option['image_size']=
	[
		"name"					=> __('Image Size','visual-builder'),
   		"type"					=> "select",
   		"options"				=> "image_size",
  	];
	 
	$option['link_to']=
	[
		"name"					=> __('Link','visual-builder'),
   		"type"					=> "radio",
   		"default"				=> "",
   		"preview"				=> true,
     	"options"				=> array(
										""			=> __('None','visual-builder'),
										"media"		=> __('Media File','visual-builder'),
										'permalink'=>__('Post Url','visual-builder'),
									),
 	];
	
	$option['lightbox']=
	[
		"name"					=> __('Lightbox','visual-builder'),
    	"type"					=> "switcher",
   		"or_fold"				=> array("media"=>'link_to'),
 	];
	
 	$option['link']=
	[
    	"type"					=> "url",
   		"placeholder"			=> __('Paste URL or type','visual-builder'),
   		"side_full_width"		=> true,
  		"preview"				=> true,
    	"options"				=> 'url',
		"or_fold"					=> array("custom"=>'link_to'),
 	];
	
 
	
	
	foreach (vb_repsonsive_array() as $id =>$responsive) {
   	$width=$responsive=='tablet'?'1024':'1920';
   	$width=$responsive=='mobile'?'750':$width;
 	$option['content_width'. $id]=
	[
 		"name"					=> __('Content Width','visual-builder'),
		"type"					=> "number",
		"range"					=> true,
		"max"					=> 	$width,
		"unit"					=> 'px',
		"responsive"			=> $responsive,
		"group"					=>  __('Container','visual-builder'),
		"preview"				=> true,
 
    ];  
	}
	$option['items']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "items", 
  		"group"					=> __('Container','visual-builder'),
 	];	 
 	   
 
	 
	$option['image_style']=
	[
		"name"					=>  __('Image Style','visual-builder'),
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"group"					=>  __('Image Style','visual-builder'),
  		"options"				=> 'image_style', 
  		"remove_options"		=> array(
						 
									'image_space',  
									 'image_width_second',
									 'image_max_width_second',
									 'image_height_second',
									 'image_ratio_second',
								),
		
		 
   	];	
	 

	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	 
	 
	$global['single_blog_image']['options']=$option;
     return $global;
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Image Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_blog_image_preview' ) ) {
add_filter('vb_element_preview_single_blog_image', 'vb_single_blog_image_preview');
function  vb_single_blog_image_preview( $args=array() ) {
  
	extract(vb_extract($args));
	$data=is_array($data)?$data:array();
	$img = 'img';
	
	
	$image_id = vb_empty($data,'image');
	if(is_array($image_id)){
		$image_id = vb_empty($image_id,'id');
	}
	$image_id = vb_empty($data,'fallback_image',$image_id );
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
	
 	$link_to=vb_empty($data,'link_to');
  	$link_attr='';
	
	if($link_to=='media'){		
		$lightbox=!empty($data['lightbox'])?'vb-image-lightbox':'';
  		$link_attr = ' class="'.$lightbox.'" href="'.$image_full_src.'" ';
		
	}elseif($link_to=='permalink'){
		$data['link']['url']='#';
		$link_attr =vb_element_url(vb_empty($data,'link'));
		
 	}
 	 
	$class.='vb-img-'.vb_empty($data,'image_stretch','auto');

  	?> 
	<div class="vb-image-wrap"> 
	<figure class="vb-img-image <?php echo esc_attr($class);?>  "> 
 		 
     	<div class="vb-image-stretch">
			<?php 
			if(!empty($link_attr)) echo wp_kses('<a '.$link_attr .' >',vb_kses());
 				 echo wp_kses("<{$img} src='{$image_src}' width='{$width}' height='{$height}' alt='{$alt}'  >",vb_kses());
			if(!empty($link_attr))echo '</a>'; 
			?>
         </div>  		  
		
		<div class="vb-image-container <?php echo esc_attr(vb_element_items_class($data));?>">
            <div class="vb-container <?php echo esc_attr($container_class);?>">
          	  <?php vb_config_list($args);?>
            </div>
		</div>
        
  	</figure>
    </div>
	<?php
 
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Image Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_blog_image_config' ) ) {
add_filter('vb_element_single_blog_image', 'vb_single_blog_image_config');
function  vb_single_blog_image_config( $args=array() ) {
  
	extract(vb_extract($args));
	$data=is_array($data)?$data:array();
 	wp_reset_postdata();	

	$img='img';
	if(has_post_thumbnail()){
		$image_id =get_post_thumbnail_id();
	}else{
		$image_id = vb_empty($data,'fallback_image' );
		if(is_array($image_id)){
			$image_id = vb_empty($image_id,'id');
		}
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
	
 	$link_to=vb_empty($data,'link_to');
  	$link_attr='';
	
	if($link_to=='media'){		
		$lightbox=!empty($data['lightbox'])?'vb-image-lightbox':'';
  		$link_attr = ' class="'.$lightbox.'" href="'.$image_full_src.'" ';
		
	}elseif($link_to=='permalink'){
		$data['link']['url']=get_permalink();
		$link_attr =vb_element_url(vb_empty($data,'link'));
 	}
 	 
	$class.='vb-img-'.vb_empty($data,'image_stretch','auto');

  	?> 
	<div class="vb-image-wrap"> 
	<figure class="vb-img-image <?php echo esc_attr($class);?>  "> 
 		 
     	<div class="vb-image-stretch">
 			<?php 
			if(!empty($link_attr)) echo wp_kses('<a '.$link_attr .' >',vb_kses());
			
				if(has_post_thumbnail()){ 
				
			 		the_post_thumbnail($image_size,array('alt'=>esc_attr(get_the_title()))); 
					
				 }elseif(!empty($image_src)){
					 
					echo wp_kses("<{$img} src='{$image_src}' width='{$width}' height='{$height}' alt='".get_the_title()."'  >",vb_kses());
					
 				 } 
				 
 			 if(!empty($link_attr))echo '</a>';
			 ?>
            
        </div>  		  
		
		<?php  if(!empty($element)){ ?>
            <div class="vb-image-container <?php echo esc_attr(vb_element_items_class($data));?>">
            <div class="vb-container <?php echo esc_attr($container_class);?>">
          	  <?php vb_config_list($args);?>
            </div>
            </div>
        <?php }?> 
        
        
  	</figure>
    </div>
	<?php
 
} 
}

 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Image Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_blog_image_css' ) ) {
add_filter('vb_element_css_single_blog_image', 'vb_single_blog_image_css');
function vb_single_blog_image_css( $args=array() ) {
	extract(vb_extract($args));
 
	$wrapper=$wrapper.' .vb-el-'.$key.' *';
 	$css='';
	$item_css='';  		 
 	$item_css.=vb_image_style_css($data,$responsive);
 	$item_css.=vb_var_unit('--vb-content-wt',$data,'content_width'.$responsive,'px');
   	$item_css.=vb_var_items($data,$responsive);
	$css.=vb_item_css($wrapper,$item_css);
 	return $css;
 
} 
} 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Image Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_blog_image_style' ) ) {
 add_filter('vb_element_style_image', 'vb_single_blog_image_style');
 function  vb_single_blog_image_style( $args=array() ) {
	extract(vb_extract($args));
	$style=array();
	if(!empty($data['caption'])){ 
	$style=vb_style_fontfamily($style,$data,'caption_typography','font_family');
	}
   	return $style;
 
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Preview Image
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_single_blog_image' ) ) {
add_action('vb_preview_main_element','vb_preview_single_blog_image');
function vb_preview_single_blog_image() {
	?>
	<script type="text/javascript" >
 
 	jQuery(document).ready(function($) {
 
		vb_preview_element_css['single_blog_image'] =function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
			var $css='';
 			var $item_css='';  
			$item_css+=vb_image_style_css($data,$responsive);
 			$item_css+=vb_var_unit('--vb-content-wt',$data,'content_width'+$responsive,'px');
  			$item_css+=vb_var_items($data,$responsive);
 			$css+=vb_item_css($wrapper,$item_css);
   		    return vb_isset($css);
		}; 
		 
		vb_preview_element_js['single_blog_image'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper=$args.wrapper.find('.vb-el-'+$key+'');
  			var $data =$args.data;
			var $image = $wrapper.find('img');					
			var $link_to=vb_isset($data.link_to);
			var $link_attr='';
			
			if($link_to=='media'){
				if(vb_isset($data.image_url)){
 					$link_attr = '   href="'+$data.image_url+'"';
				}
				if(vb_isset($data.fallback_image_url)){
 					$link_attr = '   href="'+$data.fallback_image_url+'"';
				}
			}else if($link_to=='permalink'){
 				 
				$link_attr ='href="#"';
				
				
 			}
			if(vb_isset($link_attr)){
  				if ($image.parent('a').length) {
                    $image.unwrap();
                }
                 $image.wrap('<a ' + $link_attr + ' ></a>'); 
 			}
		  	
			$wrapper.vb_image_class_js($data);
			$wrapper.find('.vb-image-container').vb_var_items_js($data);

 	  };

	 }); 
	</script>
	<?php
}
}
 