<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
														Single Blog Comments Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_single_blog_comments_options' ) ) {
add_filter('vb_element_options_vb_single_blog', 'vb_single_blog_comments_options');
function vb_single_blog_comments_options($global) {
 	 
	$global['single_blog_comments'] = 
	[
		'name'					=> 	__('Single Blog Comments','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/blog/single_blog_comments.png',
 		'type'					=>  'element',
		'group'					=>__( 'Blog', 'visual-builder' ), 
   	]; 
	 
	
 	$option=[]; 
	 
/*************************************************************************************************************************************************************************
 																	Blog Commets General
**************************************************************************************************************************************************************************/ 
	$option['template']=
	[
 		"name"					=>  __('Template','visual-builder'),
  		"type"					=> "radio",
		"options"				=> array(
										""   	=>  __('Visual Builder','visual-builder'),
										"default"   	=>  __('Default','visual-builder'),
 									)
	];	 
	$option['comments_start']=
	[
		"type"					=> "start",
   		"or_unfold"				=> 'template',

	  
  	];
	
	
	$option['tbox_tag']= 
	[ 	
		"name"					=> __('Title Box HTML Tag','visual-builder'),
   		"type"					=> "select",
   		"options"				=> 'html_tag',		
		
   		"or_unfold"				=> 'template',
			
 	];
	
	
 	$option['tbox_icon_type']=
	[
		"name"					=> __('Title Box Icon Type','visual-builder'),
  		"default"				=> vb_element_default('comments_icon_type'),
  		"none"					=> 'none',
  		"type"					=> "radio",
     	"options"				=> array(
 										"none" 			=> __('None','visual-builder'),
 										"icon"			=> __('Icon','visual-builder'),
  									),
   	];
  
  
 	$option['tbox_icon']= 
 	[
		'name'			=> __( 'Title Box Icon', 'visual-builder' ),
		'type'			=> 'icon',
		'or_fold'		=> array('icon'=>'tbox_icon_type'),
	];  	
	 
	
	$option['comments_format']=
	[
		"name"					=> __('Comments Format','visual-builder'),
   		"type"					=> "switcher",
 	  
  	];
	
	 
  	$option['no_comments']=
	[
		"name"					=> __('No Comments','visual-builder'),
   		"type"					=> "text",
    	"placeholder"			=> __('No Comments','visual-builder'),
   		"or_fold"			=> 'comments_format',
   	];
	
  	$option['one_comment']=
	[
		"name"					=> __('1 Comment','visual-builder'),
   		"type"					=> "text",
    	"placeholder"			=> __('1 Comment','visual-builder'),
   		"or_fold"			=> 'comments_format',
   	];
  	$option['comments']=
	[
		"name"					=> __('Comments','visual-builder'),
   		"type"					=> "text",
    	"placeholder"			=> __('% Comments','visual-builder'),
   		"or_fold"			=> 'comments_format',
   	];
	$option['comments_off']=
	[
		"name"					=> __('Comments Off','visual-builder'),
   		"type"					=> "text",
    	"placeholder"			=> __('Comments Off','visual-builder'),
   		"or_fold"			=> 'comments_format',
   	];

	$option['time_position']=
	[
		"name"					=> __('Time Position','visual-builder'),
   		"type"					=> "radio",
  		"options"				=>  array(	
										""			=>__('Default','visual-builder'),
  										"none"	=>__( 'None','visual-builder'),
  										"under"	=>__( 'Under the  Author','visual-builder'),
										"after"	=>__('After Author','visual-builder'),
										"space-between"	=>__('Space Between Author','visual-builder'),
   		) 
  	];
	
	$option['time_format']=
	[
		"name"					=> __('Time Format','visual-builder'),
   		"type"					=> "radio",
  		"options"				=>  array(	
										""			=>__('Default','visual-builder'),
  										"time_format"	=>__( 'General Settings WordPress','visual-builder'),
										"time_ago"	=>__('Time ago','visual-builder'),
  		) 
  	];

	
	
	$option['comments_end']=
	[
		"type"					=> "end",
   		"or_unfold"				=> 'template',
 	  
  	];
	 

/*************************************************************************************************************************************************************************
  																	  	Single Blog  Comments Box
 	**************************************************************************************************************************************************************************/ 
 	$option['tab_group'][__('Box Style','visual-builder')]=
	[
		"or_unfold"		=> 'template',
 	];
 	 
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
	if(vb_element_default('comments_box')!=='none' ){
		$option['box_style']["change_options"]['box_style']['or_fold']=[''=>'box'];
 	}

   /*************************************************************************************************************************************************************************
  																	  Blog Comments Title General
 **************************************************************************************************************************************************************************/ 
 	$option['tab_group'][__('Title Box Style','visual-builder')]=
		[
			"or_unfold"		=> 'template',
		];
		 
		$option['tbox_style']=
		[
			"type"					=> "total_control",
			"preview"				=> 	true,
			"options"				=> "tbox_style", 
			"group"					=> __('Title Box Style','visual-builder'),
			"remove_options"					=> array('tab_style','view_all_style')
			
	  
		];	 
		
		$option['tbox_style']['remove_options']['tbox_style']=['or_fold']; 
 	 
	/*************************************************************************************************************************************************************************
															Single Blog Comments Style
	 **************************************************************************************************************************************************************************/ 
 	$option['tab_group'][__('Comments Style','visual-builder')]=
	[
		"or_unfold"		=> 'template',
 	];
 	 
 
 	$option['comments_style']=
	[
 		"name"					=> __('Comment Style','visual-builder'),
		"type"					=> 'total_control',
   		'options'				=> 'comment_style',	
		"group"					=> __('Comments Style','visual-builder') ,
		 
   	];
	/*************************************************************************************************************************************************************************
															Single Blog Form Style
	 **************************************************************************************************************************************************************************/ 
  	$option['tab_group'][__('Form Style','visual-builder')]=
	[
		"or_unfold"		=> 'template',
 	];
 	 
	$option['form_style']=
	[
		"name"					=> __('Form Style','visual-builder') ,
   		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "form_style", 
		"group"					=> __('Form Style','visual-builder') ,
  	];		
 
	
	 
                                          	
	
	 
	   
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	  			
    
	$global['single_blog_comments']['options']=$option;
     return $global;
} 
}
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
														Single Blog Comments Preview
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_blog_comments_preview' ) ) {
add_filter('vb_element_preview_single_blog_comments', 'vb_single_blog_comments_preview');
 function vb_single_blog_comments_preview( $args=array() ) {
	extract(vb_extract($args)); 
	
	
	$classes = array(
 		'vb-comments',
	);
	if(vb_empty($data,'skin')==='theme'){
		$classes[]='vb-comments-box';
		$classes[]=vb_box_class($data,'comments');

 	}
	
	
	?>
	<div class="<?php echo  esc_attr(join( ' ', $classes ));?>">
		<?php 
         if(vb_empty($data,'skin')==='theme'){
            comments_template();
        }else{
               vb_preview_comments($data);
  		}
	?>
	</div>
	<?php
}
}
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
														Single Blog Comments Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_blog_comments_config' ) ) {
add_filter('vb_element_single_blog_comments', 'vb_single_blog_comments_config');
 function vb_single_blog_comments_config( $args=array() ) {
	extract(vb_extract($args)); 
	wp_reset_postdata();
	 if(vb_empty($data,'template')==='default'){
 		 if(function_exists( 'comments_template' ) ) {
 			  comments_template();
		 }
	 }else{
		 vb_comments_template('blog',$data);


		 
 	 }
	wp_reset_postdata();	
	
 
}
}
 
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
														Single Blog Comments Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_blog_comments_css' ) ) {
add_filter('vb_element_css_single_blog_comments', 'vb_single_blog_comments_css');
function  vb_single_blog_comments_css( $args=array() ) {
	extract(vb_extract($args));
	$css='';
 	 
	$wrapper=$wrapper.' .vb-el-'.$key.' *';

	$css='';
	$item_css=''; 
	$item_css.=vb_box_style_css($data,$responsive); 
	$item_css.=vb_tbox_style_css($data,$responsive);
  	$item_css.=vb_style_css('--vb-avatar',$data,'avatar',$responsive);
   	$item_css.=vb_style_css('--vb-comment',$data,'comment',$responsive);
 	$item_css.=vb_var_size('--vb-date-sp',$data,'date_space'.$responsive);
	$item_css.=vb_var_size('--vb-reply-sp',$data,'reply_space'.$responsive);
 	if(empty($responsive)){ 
		$item_css.=vb_var('--vb-comment-reply-bg',$data,'comment_reply_background');
		$item_css.=vb_var('--vb-author-cr',$data,'author_color');
		$item_css.=vb_var('--vb-date-cr',$data,'date_color');
		$item_css.=vb_var('--vb-reply-cr',$data,'reply_color');
 	}
	$item_css.=vb_var_typography('--vb-author',$data,'author_typography',$responsive);	
	$item_css.=vb_var_typography('--vb-date',$data,'date_typography',$responsive);	
 	$item_css.=vb_var_typography('--vb-reply',$data,'reply_typography',$responsive);	
	
	$item_css.=vb_style_css('--vb-pagination',$data,'pagination',$responsive); 
	$item_css.=vb_form_style_css($data,$responsive); 
   	$css.=vb_item_css($wrapper,$item_css);
    
	return $css;
 
 
} 
}
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
														Single Blog Comments Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_blog_comments_style' ) ) {
add_filter('vb_element_style_single_blog_comments', 'vb_single_blog_comments_style');
function  vb_single_blog_comments_style( $args=array() ) {
	extract(vb_extract($args));
  	$style=array();
	$style=vb_icon_fontfamily($style,$data,'tbox_icon');
	$style=vb_style_fontfamily($style,$data,'tbox_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'author_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'date_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'commnent_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'reply_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'pagination_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'form_label_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'form_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'form_button_typography','font_family');
	 
  	return $style;
} 
}
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
														Preview Single Blog Comments js
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_single_blog_comments' ) ) {
add_action('vb_preview_main_element','vb_preview_single_blog_comments');
function  vb_preview_single_blog_comments() {
	?>
	<script type="text/javascript" >
	
 	jQuery(document).ready(function($) {
		vb_preview_element_css['single_blog_comments'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive; 
			
			var $item_css=''; 
			var $css=''; 
 			$item_css+=vb_box_style_css($data,$responsive); 
  			$item_css+=vb_tbox_style_css($data,$responsive); 		
   			$item_css+=vb_style_css('--vb-avatar',$data,'avatar',$responsive);
  			$item_css+=vb_style_css('--vb-comment',$data,'comment',$responsive);
  			$item_css+=vb_var_size('--vb-date-sp',$data,'date_space'+$responsive);
			$item_css+=vb_var_size('--vb-reply-sp',$data,'reply_space'+$responsive);
			if(vb_isset($responsive)===''){ 
				$item_css+=vb_var('--vb-comment-reply-bg',$data,'comment_reply_background');
				$item_css+=vb_var('--vb-author-cr',$data,'author_color');
				$item_css+=vb_var('--vb-date-cr',$data,'date_color');
 				$item_css+=vb_var('--vb-reply-cr',$data,'reply_color');
				
				 
			}
			$item_css+=vb_var_typography('--vb-author',$data,'author_typography',$responsive);	
			$item_css+=vb_var_typography('--vb-date',$data,'date_typography',$responsive);	
 			$item_css+=vb_var_typography('--vb-reply',$data,'reply_typography',$responsive); 
 			$item_css+=vb_style_css('--vb-pagination',$data,'pagination',$responsive); 
 			  
			$item_css+=vb_form_style_css($data,$responsive); 
 			$css+=vb_item_css($wrapper,$item_css);
   		    return vb_isset($css);
  		};
		 
 
		vb_preview_element_style['single_blog_comments'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
 			var $style = {};
				$style=vb_icon_fontfamily($style,$data,'tbox_icon');
    			$style=vb_style_fontfamily($style,$data,'tbox_typography','font_family');
 				$style=vb_style_fontfamily($style,$data,'author_typography','font_family');
				$style=vb_style_fontfamily($style,$data,'date_typography','font_family');
				$style=vb_style_fontfamily($style,$data,'commnent_typography','font_family');
				$style=vb_style_fontfamily($style,$data,'reply_typography','font_family');
 				$style=vb_style_fontfamily($style,$data,'pagination_typography','font_family');
				$style=vb_style_fontfamily($style,$data,'form_label_typography','font_family');
 				$style=vb_style_fontfamily($style,$data,'form_typography','font_family');
				$style=vb_style_fontfamily($style,$data,'form_button_typography','font_family');
				 
   		    return vb_isset($style);
 		};
 	  
		vb_preview_element_js['single_blog_comments'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $wrapper=$args.wrapper.find('.vb-el-'+$key+'   .vb-comments-box');
  			var $data =$args.data;
    		$wrapper.vb_box_class_js($data,'comments');
		};
	    
	});
	</script>
	<?php
}
}
 