<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Image Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_image_options' ) ) {
add_filter('vb_element_options', 'vb_image_options');
function vb_image_options($global) {
 	 
	$global['image'] = 
	[	
		'name'					=> __('Image','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/image.png',
 		'type'					=>  'element',
		'group'					=>__( 'Basic','visual-builder' ), 
   	]; 
	
 	$option=[];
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
	 
	$option['link_to']=
	[
		"name"					=> __('Link','visual-builder'),
   		"type"					=> "radio",
   		"default"				=> "",
   		"preview"				=> true,
     	"options"				=> array(
										""			=> __('None','visual-builder'),
										"media"		=> __('Media File','visual-builder'),
										"custom"	=> __('Custom Url','visual-builder'),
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
	
	
 	$option['caption']=
	[
		"name"					=> __('Caption','visual-builder'),
   		"type"					=> "select",
    	"options"				=> array(
			""		=> __('None','visual-builder'),
			"attachment"		=> __('Attachment Caption','visual-builder'),
			"custom"		=> __('Custom Caption','visual-builder'),
 		),
 	];
 	$option['custom_caption']=
	[
		"name"					=> __('Custom Caption','visual-builder'),
   		"type"					=> "textarea",
		"or_fold"				=> array("custom"=>'caption'),
  		"preview"				=> true,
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
					 				'image_ratio_second',
					 				'image_height_second',
 								),
		
		 
   	];	
	
	
 
 	$option['tab_group'][__('Caption Style','visual-builder')]=
	[
		"or_fold"			=> array(
										"custom"=>'caption',
										"attachment"=>'caption'
									),
 	];
  
 	$option['caption_style']=
	[
 		"name"				=>  __('Caption Style','visual-builder'),
 		"prefix"				=>  'caption_',
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"group"				=>  __('Caption Style','visual-builder'),
  		"options"				=> "text_normal_style", 
  		"remove_options"		=> array(
								'caption_style_start',
								'caption_style_end',
								'caption_text_stroke',
								'caption__typography_second'
								
								), 
  	];	 	 
	

	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	 
	 
	$global['image']['options']=$option;
     return $global;
} 
}

 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Image Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_image_config' ) ) {
add_filter('vb_element_image', 'vb_image_config');
function  vb_image_config( $args=array() ) {
  
	extract(vb_extract($args));
	$data=is_array($data)?$data:array();
	$img = 'img';
	$image_id = vb_empty($data,'image');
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
	}elseif($link_to=='custom'){
		if(!empty($data['link']['url'])){
 		$link_attr =vb_element_url(vb_empty($data,'link'));
		}
	}
 	$caption=vb_empty($data,'caption');
	$caption_text='';
	if($caption=='attachment'){
 		$caption_text = !empty($image_id)? wp_get_attachment_caption($image_id):'';
	}elseif($caption=='custom'){
  		$caption_text = vb_isset($data,'custom_caption');
	 
	}
	$class='';
	if(!empty($caption_text)){
		$class.='wp-caption ';
	}
	
	$class.='vb-img-'.vb_empty($data,'image_stretch','auto');

  	?> 
     <div class="vb-image-wrap"> 
     <figure class="vb-img-image <?php echo esc_attr($class);?>  "> 
 	 
     	<div class="vb-image-stretch">
			<?php 
			if(!empty($link_attr)) echo wp_kses('<a '.$link_attr .' >',vb_kses());
 			 echo wp_kses("<{$img} src='{$image_src}' width='{$width}' height='{$height}' alt='{$alt}'  >",vb_kses());
			 if(!empty($link_attr))echo '</a>'; ?>
        </div>
  		 
		<?php if(!empty($caption_text)){?>
			 <figcaption class="wp-caption-text vb-txt-caption"><?php echo esc_html($caption_text);?></figcaption>
  		<?php } ?>
   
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
if( ! function_exists( 'vb_image_css' ) ) {
add_filter('vb_element_css_image', 'vb_image_css');
function vb_image_css( $args=array() ) {
	extract(vb_extract($args));
 
	$wrapper=$wrapper.' .vb-el-'.$key.' *';
 	$css='';
	$item_css='';  		 
 	$item_css.=vb_image_style_css($data,$responsive);
  	$css.=vb_item_css($wrapper,$item_css);
 	return $css;
 
} 
} 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Image Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_image_class' ) ) {
 add_filter('vb_element_style_image', 'vb_image_style');
 function  vb_image_style( $args=array() ) {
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
if( ! function_exists( 'vb_preview_image' ) ) {
 add_action('vb_preview_main_element','vb_preview_image');
function vb_preview_image() {
	?>
	<script type="text/javascript" >
 	jQuery(document).ready(function($) {
		vb_preview_element['image'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $data=$args.data;
			var $img='img';
			var html ='<div class="vb-image-wrap"><figure class="vb-img-image vb-img-auto"><div class="vb-image-stretch"><'+$img+' src="'+visualbuilder_dir.dir+'assets/image/image.jpg"></div></figure></div>';
			return html;
		}; 
		
		vb_preview_element_css['image'] =function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
			var $css='';
 			var $item_css='';  
			$item_css+=vb_image_style_css($data,$responsive);
  			
 			$css+=vb_item_css($wrapper,$item_css);
   		    return vb_isset($css);
		}; 
		
		vb_preview_element_style['image'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
 			 var $style = {};
			 if(vb_isset($data.caption)){
				$style=vb_style_fontfamily($style,$data,'caption_typography','font_family');
			 }
			return vb_isset($style);
		};
		
		vb_preview_element_js['image'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper=$args.wrapper.find('.vb-el-'+$key+'');
  			var $data =$args.data;
			var $image = $wrapper.find('img');					
			var $link_to=vb_isset($data.link_to);
			var $link_attr='';
			
			if($link_to=='media'){
				if(vb_isset($data.image) && b_isset($data.image.url)){
 				$link_attr = '   href="'+$data.image.url+'"';
				}
			}else if($link_to=='custom'){
				var $link = vb_isset($data.link);
				if(vb_isset($link.url)){
					$link_attr ='href="' + $link.url + '"';
				}
 			}
			if(vb_isset($link_attr)){
  				if ($image.parent('a').length) {
                    $image.unwrap();
                }
                 $image.wrap('<a ' + $link_attr + ' ></a>'); 
 			}
		 
 			var $caption=vb_isset($data.caption);
 
  			 if($caption=='custom'){
 				if(vb_isset($data.custom_caption)){
					$wrapper.find('.vb-img-image').addClass('wp-caption');
 					var $old_caption= $wrapper.find('.vb-img-image > .wp-caption-text').prop('outerHTML');
 					var $caption_text = '<figcaption class="wp-caption-text vb-txt-caption">'+$data.custom_caption+'</figcaption>';
					if($caption_text!==$old_caption){
						$wrapper.find('.vb-img-image > .wp-caption-text').remove();
  			 			$wrapper.find('.vb-img-image').append($caption_text);
					}
  				}else{
  			 		$wrapper.find('.vb-img-image').removeClass('wp-caption');
 				}
			}else{
				$wrapper.find('.vb-img-image').removeClass('wp-caption');
			}
			
			$wrapper.vb_image_class_js($data);
        
 	 	 };
	 }); 
 
	</script>
	<?php
}
}
 