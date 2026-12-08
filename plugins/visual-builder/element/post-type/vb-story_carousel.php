<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																 Story Carousel Options
																		
*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
 
if( ! function_exists( 'vb_story_carousel_options' ) ) {
add_filter('vb_element_options', 'vb_story_carousel_options');
function vb_story_carousel_options($global) {
 	
	
	$global['story_carousel'] = 
	[
		'name'			=> 	esc_html__('Stories Carousel','visual-builder'),
 		'img'			=>  VISUALBUILDER_DIR.'framework/assets/image/element/post-type/story_carousel.png',
 		'type'			=>  'element',
		'group'			=>__( 'Post Types', 'visual-builder' ), 
   	]; 
 	$option=[];
  
   	include VISUALBUILDER_PATH . 'element/post-type/story/story-query.php';
  	include VISUALBUILDER_PATH . 'element/post-type/story/story-general.php';
	include VISUALBUILDER_PATH . 'element/post-type/story/story-layout.php';
   	include VISUALBUILDER_PATH . 'element/post-type/story/story-slider.php';
   	include VISUALBUILDER_PATH . 'element/post-type/story/story-post-style.php';
   	include VISUALBUILDER_PATH . 'element/post-type/story/story-style.php';
     
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	  
 												
    
	$global['story_carousel']['options']=$option;
     return $global;
} 
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																 story Carousel Config
																		
*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if( ! function_exists( 'vb_story_carousel_config' ) ) {
add_filter('vb_element_story_carousel', 'vb_story_carousel_config');
function  vb_story_carousel_config( $args=array() ) {
  $data=array();
	extract(vb_extract($args));
	$data=is_array($data)?$data:array();
	$data['post_type']='vb_story';
 
 	$classes = array(
  		'vb-carousel',
 		'vb-item-wrapper',
     	vb_module_class($data,'story'),
     	vb_box_class($data,'story'),
  		vb_slider_class($data,'carousel'),
   	);
 	 ?>
	<div class="<?php echo  esc_attr(join( ' ', $classes ));?>">
    

        <div class="vb-item-content">
		<div class="vb-slider-content">
            <div class="vb-item-list <?php echo esc_attr(vb_column_width_class($data,'','dragscroll'));?>">
                
				<?php
				$count=0;
				$query = vb_query($data);
				if( $query->have_posts() ) : 
				while ( $query->have_posts() ) : $query->the_post();
				global $post;
				
				$notread=empty($_COOKIE['story_'.$post->ID])?'vb-notread':'';
  				?>
                	<div class="vb-item vb-aw <?php echo esc_attr(vb_item_box_class($data));?>">
                        <div class="vb-post-story <?php echo esc_attr($notread);?>" post-id="<?php echo esc_attr($post->ID);?>">
                            <?php vb_post_story_image($data);?>
                            
                            <div class="vb-details vb-aw">
                                <?php vb_post_story_title($data);?>
							</div>
                            <story>
                             <?php vb_story_inner($data);?>
                             </story>
                        </div>	
                    </div>	  
 					
				<?php		
				endwhile; 
				endif; 
				?>
                
                
            </div>	
			<?php vb_post_carousel($data);?>
          
		</div>	
		</div>	
 	</div>	
<?php
}
}
  

/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																 story Css
																		
*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if( ! function_exists( 'vb_story_carousel_css' ) ) {
add_filter('vb_element_css_story_carousel', 'vb_story_carousel_css');
function  vb_story_carousel_css( $args=array() ) {
	extract(vb_extract($args));
 
  	$item_css =vb_module_style_css($data,$responsive); 
	$item_css.=vb_slider_style_css($data,$responsive ); 
 	
	
	$item_css.=vb_var_size('--vb-img-sp',$data,'image_space'.$responsive,'px');
   	$item_css.=vb_var_size('--vb-img-wt',$data,'image_width'.$responsive,'%');
   	$item_css.=vb_var_size('--vb-img-mx-wt',$data,'image_max_width'.$responsive,'%'); 
   	$item_css.=vb_var_size('--vb-img-pd',$data,'image_padding'.$responsive,'px'); 
	if(empty($responsive)){
		$item_css.=vb_var_background_color('--vb-img',$data,'image_background');
		$item_css.=vb_var_background_color('--vb-img-hv',$data,'image_hover_background');
		$item_css.=vb_var_color('--vb-img-ol',$data,'image_overlay');
		$item_css.=vb_var_color('--vb-img-hv-ol',$data,'image_hover_overlay');
		
		$item_css.=vb_var_border_mini('--vb-img',$data,'image_border');
		$item_css.=vb_var_border_mini('--vb-img-hv',$data,'image_hover_border');
		$item_css.=vb_var_border_mini('--vb-img-atv',$data,'image_active_border');
		$item_css.=vb_var_box_shadow('--vb-img',$data,'image_shadow');
		$item_css.=vb_var_box_shadow('--vb-img-hv',$data,'image_hover_shadow'); 
		$item_css.=vb_var_border_radius('--vb-img',$data,'image_radius'); 
	}
   	$css =vb_item_css($wrapper.' .vb-el-'.$key.' *',$item_css); 

   	$story_css=vb_var_size('--vb-story-box-ht',$data,'story_box_height'.$responsive,'%');
   	$story_css.=vb_var_size('--vb-story-box-mx-ht',$data,'story_box_max_height'.$responsive,'%');
   	$story_css.=vb_var('--vb-story-box-ratio',$data,'story_box_ratio');
	if(empty($responsive)){
		 
		$story_css.=vb_var('--vb-story-bd',$data,'story_backdrop');
		$story_css.=vb_var('--vb-story-box-bg',$data,'story_box_background');
 		$story_css.=vb_var_border('--vb-story-box',$data,'story_box_border');
		$story_css.=vb_var_box_shadow('--vb-story-box',$data,'story_box_shadow');
		$story_css.=vb_var_border_radius('--vb-story-box',$data,'story_box_radius'); 
	


		$story_css.=vb_var('--vb-story-primary-cr',$data,'story_primary_color');
		$story_css.=vb_var('--vb-story-tl-cr',$data,'story_title_color');
		$story_css.=vb_var('--vb-story-ex-cr',$data,'story_excerpt_color');
		$story_css.=vb_var('--vb-story-icn-cr',$data,'story_icon_color');
		$story_css.=vb_var('--vb-story-time-cr',$data,'story_time_color');
		$story_css.=vb_var('--vb-story-liked-cr',$data,'story_liked_color');
 	
	} 
	$story_css.=vb_var_typography('--vb-story-tl',$data,'story_title_typography',$responsive);
	$story_css.=vb_var_typography('--vb-story-ex',$data,'story_excerpt_typography',$responsive);
	$story_css.=vb_var_size('--vb-story-play-sz',$data,'story_play_size'.$responsive,'px'); 
	$story_css.=vb_var_size('--vb-story-sound-sz',$data,'story_sound_size'.$responsive,'px'); 
	$story_css.=vb_var_size('--vb-story-arrow-sz',$data,'story_arrow_size'.$responsive,'px'); 
	$story_css.=vb_var_size('--vb-story-close-sz',$data,'story_close_size'.$responsive,'px'); 
	$story_css.=vb_var_size('--vb-story-like-sz',$data,'story_like_size'.$responsive,'px'); 
 	$story_css.=vb_style_css('--vb-story-btn',$data,'story_button',$responsive);
 	
   	$css.=vb_item_css('body .vb-story-'.$key,$story_css); 

   	return $css;
 
} 
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																 story Style
																		
*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if( ! function_exists( 'vb_story_style_carousel' ) ) {
 add_filter('vb_element_style_story_carousel', 'vb_story_style_carousel');
function  vb_story_style_carousel( $args=array() ) {
	extract(vb_extract($args));
  	$style=array();
	$style= vb_fontfamily_style($style,$data);
   	return $style;
 
} 
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																 story Preview Js
																		
*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if( ! function_exists( 'vb_preview_story_carousel' ) ) {
add_action('vb_preview_main_element','vb_preview_story_carousel');
function  vb_preview_story_carousel() {
	?>
	<script type="text/javascript" >
	
		function vb_preview_element_css_story_carousel($object_args) {
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
			var $responsive =$args.responsive;
 			var $item_css =vb_module_style_css($data,$responsive); 
			$item_css+=vb_slider_style_css($data,$responsive ); 
			$item_css+=vb_box_style_css($data,$responsive); 
			var $css='';
			
			$item_css+=vb_var_size('--vb-img-sp',$data,'image_space'+$responsive,'px');
			$item_css+=vb_var_size('--vb-img-wt',$data,'image_width'+$responsive,'%');
			$item_css+=vb_var_size('--vb-img-mx-wt',$data,'image_max_width'+$responsive,'%'); 
			$item_css+=vb_var_size('--vb-img-pd',$data,'image_padding'+$responsive,'px'); 
			if(vb_isset($responsive) ===''){ 
				$item_css+=vb_var_background_color('--vb-img',$data,'image_background');
				$item_css+=vb_var_background_color('--vb-img-hv',$data,'image_hover_background');
				$item_css+=vb_var_color('--vb-img-ol',$data,'image_overlay');
				$item_css+=vb_var_color('--vb-img-hv-ol',$data,'image_hover_overlay');
				
				$item_css+=vb_var_border_mini('--vb-img',$data,'image_border');
				$item_css+=vb_var_border_mini('--vb-img-hv',$data,'image_hover_border');
				$item_css+=vb_var_border_mini('--vb-img-notread',$data,'image_notread_border');
				$item_css+=vb_var_box_shadow('--vb-img',$data,'image_shadow');
				$item_css+=vb_var_box_shadow('--vb-img-hv',$data,'image_hover_shadow'); 
				$item_css+=vb_var_border_radius('--vb-img',$data,'image_radius'); 
			}
  			$item_css+=vb_style_css('--vb-tl',$data,'title',$responsive);
			
  			$css+=vb_item_css($args.wrapper+' .vb-el-'+$key+' *',$item_css); 
					
					
			$story_css=vb_var_size('--vb-story-box-ht',$data,'story_box_height'+$responsive,'%');
			$story_css+=vb_var_size('--vb-story-box-mx-ht',$data,'story_box_max_height'+$responsive,'%');
			$story_css+=vb_var('--vb-story-box-ratio',$data,'story_box_ratio');
			if(vb_isset($responsive) ===''){ 
				$story_css+=vb_var('--vb-story-bd',$data,'story_backdrop');
				$story_css+=vb_var('--vb-story-box-bg',$data,'story_box_background');
 				$story_css+=vb_var_border('--vb-story-box',$data,'story_box_border');
				$story_css+=vb_var_box_shadow('--vb-story-box',$data,'story_box_shadow');
				$story_css+=vb_var_border_radius('--vb-story-box',$data,'story_box_radius'); 
				
				$story_css+=vb_var('--vb-story-primary-cr',$data,'story_primary_color');
				$story_css+=vb_var('--vb-story-tl-cr',$data,'story_title_color');
				$story_css+=vb_var('--vb-story-ex-cr',$data,'story_excerpt_color');
				$story_css+=vb_var('--vb-story-icn-cr',$data,'story_icon_color');
				$story_css+=vb_var('--vb-story-time-cr',$data,'story_time_color');
				$story_css+=vb_var('--vb-story-liked-cr',$data,'story_liked_color');
 				
			}
			$story_css+=vb_var_typography('--vb-story-tl',$data,'story_title_typography',$responsive);
			$story_css+=vb_var_typography('--vb-story-ex',$data,'story_excerpt_typography',$responsive);
			$story_css+=vb_var_size('--vb-story-play-sz',$data,'story_play_size'+$responsive,'px'); 
			$story_css+=vb_var_size('--vb-story-sound-sz',$data,'story_sound_size'+$responsive,'px'); 
			$story_css+=vb_var_size('--vb-story-arrow-sz',$data,'story_arrow_size'+$responsive,'px'); 
			$story_css+=vb_var_size('--vb-story-close-sz',$data,'story_close_size'+$responsive,'px'); 
			$story_css+=vb_var_size('--vb-story-like-sz',$data,'story_like_size'+$responsive,'px'); 
  		 	$story_css+=vb_style_css('--vb-story-btn',$data,'story_button',$responsive);	
 		
			$css+=vb_item_css('.vb-story-'+$key,$story_css); 
			
			
			
 			return vb_isset($css);
		};
		function vb_preview_element_style_story_carousel($object_args) {
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
  			var $style = {};
	 		$style=vb_fontfamily_style($style,$data);
 			return vb_isset($style);
		};
		function vb_preview_element_js_story_carousel($object_args) {
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper=$args.wrapper.find('.vb-el-'+$key+' > .vb-story');
  			var $data =$args.data;
 			var $count=0;
 			$wrapper.vb_image_class_js($data,'story');
		};
		
 		vb_preview_element_css['story_carousel']=vb_preview_element_css_story_carousel;  
  		 
 		vb_preview_element_style['story_carousel']=vb_preview_element_style_story_carousel;  
 		 
 		vb_preview_element_js['story_carousel']=vb_preview_element_js_story_carousel;  
 		
	</script>
	<?php
 
}

}
   