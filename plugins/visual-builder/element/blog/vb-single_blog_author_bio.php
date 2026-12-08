<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 															Single Blog Author Box Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_single_blog_author_bio_options' ) ) {
add_filter('vb_element_options_vb_single_blog', 'vb_single_blog_author_bio_options');
function vb_single_blog_author_bio_options($global) {
 	
	
	$global['single_blog_author_bio'] = 
	[
		'name'					=> 	esc_html__('Single Blog Author Box','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/blog/single_blog_author_bio.png',
 		'type'					=>  'element',
		'group'					=>__( 'Blog', 'visual-builder' ), 
   	]; 
 	$option=[];
	
 	$option['image']=[
		"name"					=> __('Author Image','visual-builder'),
		"type"					=> "radio",
		"none"					=> "hide",
   		"default"				=> 'show',
		"options"				=> array(
									"show" => __( 'Show', 'visual-builder' ),
									"hide" => __( 'Hide', 'visual-builder' ),
		),
  	];
  	$option['image_size']=
	[
		"name"					=> __('Author Image Size','visual-builder'),
   		"type"					=> "number",
		"unit"					=> 'px',
		"default"				=> '75',
		"range"				=> true,
		"max"				=> 100,
		"placeholder"			=> '100',
		"or_fold"				=> ['show'=>'image'],
   	];
	 

    $option['name']=
	[
		"name"					=> __('Author Name','visual-builder'),
		"type"					=> "radio",
   		"default"				=> 'show',
		"none"					=> "hide",
		"options"				=> array(
									"show" => __( 'Show', 'visual-builder' ),
									"hide" => __( 'Hide', 'visual-builder' ),
		),
   	];
	
	
	$option['html_tag']= 
	[ 	
		"name"					=> __('HTML Tag','visual-builder'),
   		"type"					=> "select",
  		"options"				=>   'html_tag',
		"or_fold"				=> ['show'=>'name'],
	];
	 
	 
 	 
   	$option['biography']=
	[
		"name"					=> __('Biography','visual-builder'),
		"type"					=> "radio",
		"none"					=> "hide",
   		"default"				=> 'show',
		"options"				=> array(
									"show" => __( 'Show', 'visual-builder' ),
									"hide" => __( 'Hide', 'visual-builder' ),
		),
		
 	];
  
 
    $option['link_to']=
	[
		"name"					=> __('Link','visual-builder'),
  		"default"				=> 'website',
		"type"					=> "radio",
		"options"				 => array(
										'' =>  __('None','visual-builder'),
										'website' =>  __('Website','visual-builder'),
										'posts_archive' =>  __('Posts Archive','visual-builder'),
									),
   	];
	
	 
	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Layout
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/ 
	 $option['module']=
	[
		"name"					=>  __('Author Image Alignment','visual-builder'),
   		"type"					=> "total_control",
		"preview"				=> 	true,
  		"group"					=>  __('Layout','visual-builder'),
  		"options"				=> "module", 
  		"default"				=>  array(
										'layout' =>vb_element_default('author_bio_layout'),
 									),
   		"remove_options"		 => array(	
										'grid',
										'between'
									), 
 		
	];
 	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Image Style
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/ 
  	$option['box_style']=
	[
		"name"					=>  __('Box Style','visual-builder'),
   		"type"					=> "total_control",
		"preview"				=> 	true,
  		"group"					=>  __('Box Style','visual-builder'),
  		"prefix"				=> "", 
  		"default"				=> '', 
	
  		"options"				=> "box_normal_style", 
   		"remove_options"		 => array(
										'box_style_start',
										'box_style_end' 
										), 
    ];	 
																	
	if(vb_element_default('author_bio_box')!=='none' ){
		$option['box_style']["remove_options"]['box_start']=['or_fold'];
		$option['box_style']["change_options"]['box_start']=['or_unfold'=> ['none'=>'box']];
 	}
 	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Image Style
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/ 
	 $option['tab_group'][__('Author Image','visual-builder')]=[
		 'or_fold'=>'picture',
		 
	 ];
	$option['avatar_style']=
	[
		"name"					=> __('Author Image Style','visual-builder') ,
   		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "avatar_style", 
   		"group"					=> __('Author Image','visual-builder') 
  	];	
	
	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Author Name Style
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/ 
 	$option['title_style']=
	[
  		"name"					=>  __('Author Name Style','visual-builder'),
   		"prefix"				=> "title_", 
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"group"					=>  __('Content Style','visual-builder'),
   		"options"				=> "text_style", 
   		"remove_options"		 => array( 
										'title_space',
										'title_align',
										'title_typography_second'
									), 
  	];	  
	
	$option['title_style']['change_options']['title_color']['type']= 'gradient_color';	
	$option['title_style']['change_options']['title_hover_color']['type']= 'gradient_color';	
	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Excerpt Style
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/ 
  
 	$option['excerpt_style']=
	[
  		"name"					=>  __('Biography Style','visual-builder'),
   		"prefix"				=> "excerpt_", 
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"group"					=>  __('Content Style','visual-builder'),
   		"options"				=> "text_normal_style", 
   		"remove_options"		 => array( 
										'excerpt_align',
										'excerpt_text_stroke',
										'excerpt_typography_second'

									), 
  	];	   
 
	/********************************************* Element ***********************************************/
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	 							
    
	$global['single_blog_author_bio']['options']=$option;
     return $global;
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 															Single Blog Author Box Preview
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_blog_author_bio_preview' ) ) {
add_filter('vb_element_preview_single_blog_author_bio', 'vb_single_blog_author_bio_preview');
function vb_single_blog_author_bio_preview( $args=array() ) {
  
	extract(vb_extract($args));
  	$classes = array(
 		'vb-author-bio',
		vb_box_class($data,'author_bio'),
  		vb_module_class($data,'author_bio'),
   	);
	 
	$data=is_array($data)?$data:array();

	 
	global $user_ID;
 	$data['title'] = get_the_author_meta('display_name',$user_ID);
 	$data['html_tag']=vb_empty($data,'html_tag','h5');		

  	$link_to = vb_empty($data,'link_to');
 	if($link_to ==='website' && get_the_author_meta( 'website' ,$user_ID)){
		$data['link']['url'] = get_the_author_meta( 'website',$user_ID );
	}elseif($link_to ==='posts_archive' && get_author_posts_url($user_ID)){
		$data['link']['url'] =  get_author_posts_url($user_ID );
	}
 	 
	$data['excerpt']= __('Lorem ipsum dolor sit amet, consectetur adipiscing elit, sed do eiusmod tempor incididunt ut labore et dolore magna aliqua. Ut enim ad minim veniam, quis nostrud exercitation ullamco laboris nisi ut aliquip ex ea commodo consequat.','visual-builder');

 
	echo '<div class="'.esc_attr(join( ' ', $classes )).'">';
	echo '<div class="vb-post-author">';
	
    	 if(vb_empty($data,'image')==='show'){ 
			echo '<div class="vb-avatar">';
  				echo  get_avatar($user_ID, vb_empty($data,'image_size',100));
 			echo '</div>';
        
        }  
        
  		echo '<div class="vb-details vb-aw">';
			if (vb_empty($data,'name') ==='show') {
				vb_element_title($data);
			}		
			if (vb_empty($data,'biography') ==='show') {
				vb_element_excerpt($data);
			}		
		echo '</div>';
		
	echo '</div>';	
	echo '</div>';
 

}
}
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 															Single Blog Author Box Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_blog_author_bio_config' ) ) {
add_filter('vb_element_single_blog_author_bio', 'vb_single_blog_author_bio_config');
function vb_single_blog_author_bio_config( $args=array() ) {
  
	extract(vb_extract($args));
	$data=is_array($data)?$data:array();
   	$classes = array(
 		'vb-author-bio',
		vb_box_class($data,'author_bio'),
  		vb_module_class($data,'author_bio'),
   	);
	 
  
	 
	$user_ID= get_the_author_meta('ID');
	
	$data['title'] = get_the_author_meta('display_name',$user_ID);
 	$data['html_tag']=vb_empty($data,'html_tag','h5');		

  	$link_to = vb_empty($data,'link_to');
 	if($link_to ==='website' && get_the_author_meta( 'website',$user_ID )){
		$data['link']['url'] = get_the_author_meta( 'website',$user_ID );
	}elseif($link_to ==='posts_archive' && get_author_posts_url($user_ID)){
		$data['link']['url'] =  get_author_posts_url($user_ID );
	}
 	 
	$data['excerpt']= get_the_author_meta( 'description', $user_ID ); 
	 
	echo '<div class="'.esc_attr(join( ' ', $classes )).'">';
	echo '<div class="vb-post-author">';
	
    	 if(vb_empty($data,'image')==='show'){ 
			echo '<div class="vb-avatar">';
  				echo  get_avatar($user_ID, vb_empty($data,'author_image_size',75));
 			echo '</div>';
        
        }  
        
  		echo '<div class="vb-details vb-aw">';
    	 if(vb_empty($data,'name')==='show'){ 
				vb_element_title($data);
			}		
    	 	if(vb_empty($data,'biography')==='show'){ 
  				vb_element_excerpt($data);
			}		
		echo '</div>';
		
	echo '</div>';	
	echo '</div>';
 

}
}
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 															Single Blog Author Box Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_blog_author_bio_css' ) ) {
add_filter('vb_element_css_single_blog_author_bio', 'vb_single_blog_author_bio_css');
function vb_single_blog_author_bio_css( $args=array() ) {
	
	extract(vb_extract($args));
	$css='';
 	 
	$wrapper=$wrapper.' .vb-el-'.$key.' *';

	$css='';
	$item_css=''; 
 
  	$item_css.=vb_module_style_css($data,$responsive); 
 	$item_css.=vb_box_style_css($data,$responsive); 
   	$item_css.=vb_style_css('--vb-avatar',$data,'avatar',$responsive);
  	$item_css.=vb_style_css('--vb-tl',$data,'title',$responsive);
 	$item_css.=vb_style_css('--vb-ex',$data,'excerpt',$responsive);
   	$css.=vb_item_css($wrapper,$item_css);
    
	return $css;
 
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 															Single Blog Author Box Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_blog_author_bio_style' ) ) {
add_filter('vb_element_style_single_blog_author_bio', 'vb_single_blog_author_bio_style');
function  vb_single_blog_author_bio_style( $args=array() ) {
	extract(vb_extract($args));
	$css='';
	$item_css='';
	$style=array();
  	$style=vb_style_fontfamily($style,$data,'title_typography','font_family');
   	$style=vb_style_fontfamily($style,$data,'excerpt_typography','font_family');
    
  	return $style;
 
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 															Preview Single Blog Author Box Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_single_blog_author_bio' ) ) {
add_action('vb_preview_main_element','vb_preview_single_blog_author_bio');
function  vb_preview_single_blog_author_bio() {
	?>
	<script type="text/javascript" >
	jQuery(document).ready(function($) {
 
		vb_preview_element_css['single_blog_author_bio'] = function($object_args){
			var $args =Object.assign({}, $object_args);

			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
			
 			var $css='';
			var $item_css='';
			$item_css+=vb_module_style_css($data,$responsive); 
			$item_css+=vb_box_style_css($data,$responsive); 
   			$item_css+=vb_style_css('--vb-avatar',$data,'avatar',$responsive);
			$item_css+=vb_style_css('--vb-tl',$data,'title',$responsive);
			$item_css+=vb_style_css('--vb-ex',$data,'excerpt',$responsive);  			
			$css+=vb_item_css($wrapper,$item_css);
			return vb_isset($css);
		
		};
		
 		vb_preview_element_style['single_blog_author_bio'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
  			 var $style = {};
		 
 			$style=vb_style_fontfamily($style,$data,'title_typography','font_family');
  			$style=vb_style_fontfamily($style,$data,'excerpt_typography','font_family');
  
			return vb_isset($style);
 		
		};
 		vb_preview_element_js['single_blog_author_bio'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper=$args.wrapper.find('.vb-el-'+$key+' .vb-author-bio');
  			var $data =$args.data;
 
	 		$wrapper.vb_module_class_js($data,'author_bio');
			$wrapper.vb_box_class_js($data,'author_bio');
 			  
 		 
 	  };
	     
	});
	  
	  
	</script>
	<?php
 
}
}
 
 