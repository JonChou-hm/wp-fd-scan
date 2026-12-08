<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Blog Tags Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_blog_tag_options' ) ) {
add_filter('vb_element_options', 'vb_blog_tag_options');
function vb_blog_tag_options($global) {
 	 
	$global['blog_tag'] = 
	[
		'name'					=> 	__('Blog Tags','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/blog/blog_tag.png',
 		'type'					=>  'element',
		'group'					=>__( 'Blog', 'visual-builder' ), 
   	]; 
	
 	$option=[]; 
 	$option['tbox']=
	[
			"name"					=> __('Title Box','visual-builder'),
			"type"					=> "total_control",
 			"options"				=> 'tbox',
 			"default"				=>  array('tbox_text'=>vb_translate_default('blog_tag')),
			"remove_options"		=> array(
											'tbox_start',
											'tbox_end',
 										),
  	]; 
	$option['general']=
	[
			"name"					=> __('General','visual-builder'),
			"type"					=> "heading",
 
  	]; 
	$option['count']=
	[
			"name"					=> __('Count','visual-builder'),
			"type"					=> "number",
			"placeholder"			=> "10",
 
  	];  
	
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Layout
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
 
	
	$option['box_style']=
	[
		"name"					=>  __('Box Style','visual-builder'),
   		"type"					=> "total_control",
		"preview"				=> 	true,
		"prefix"				=> 	'',
 		"group"					=>  __('Box Style','visual-builder'),
  		"options"				=> "box_normal_style", 
		"default"				=>  '',

 		
	];	
	
	
   	$option['box_style']["change_options"]['box']['options']=['boxed-content'=>__('Boxed Content','visual-builder')];
																		
	if(vb_element_default('blog_box')!=='none' ){

		$option['box_style']["change_options"]['box_style']['or_fold']= [''=>'box'];
 	}
		
	    
	$option['tab_group'][__('Title Box Style','visual-builder')]=
	[
		"or_fold"			=> array(
 									array('isset'=>'tbox_text'),
									array('isset'=>'tab'),
									array('isset'=>'view_all')
									),
	];
	$option['tbox_style']=
	[
		"name"					=>  __('Title Box Style','visual-builder'),
		"type"					=> "total_control",
		"preview"				=> 	true,
		"group"					=>  __('Title Box Style','visual-builder'),
		"options"				=> "tbox_style", 
		"remove_options"		=> array('tab_style','view_all_style'),
		
		 
	];	 
	 
	 
 
		 
	$option['taxonomy_style']=
	[
			"name"					=> __('Tags Style','visual-builder'),
			"type"					=> "total_control",
			"group"					=> __('Tags Style','visual-builder'),
			"prefix"				=> 'taxonomy_',
			"options"				=> 'button_style',
			"remove_options"		=> array(
											'taxonomy_style_start',
											'taxonomy_style_end',
											'taxonomy_space',
  											'taxonomy_icon_color', 
 											'taxonomy_icon_hover_color', 
 											'taxonomy_icon_position', 
 											'taxonomy_icon_size', 
 											'taxonomy_icon_space',
											'taxonomy_typography_second' 
										),
  	]; 
	   
 
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	
	 
	$global['blog_tag']['options']=$option;
     return $global;
} 
}
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Blog Tags Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_blog_tag_config' ) ) {
add_filter('vb_element_blog_tag', 'vb_blog_tag_config');
 function vb_blog_tag_config( $args=array() ) {
	extract(vb_extract($args)); 
	
	$data=is_array($data)?$data:array();
 	
	$classes = array(
 		'vb-blog_tag',
  		'vb-item-wrapper',
     	vb_box_class($data,'blog'),
	);
	$count = vb_empty($data,'count','25') ;
 	
	?>
	<div class="<?php echo  esc_attr(join( ' ', $classes ));?>">
  		<?php vb_box_class($data,'box','boxed');?>  
 		<?php vb_tbox($data);?>
        <div class="vb-item-content">
  			<?php vb_box_class($data,'box','boxed-content');?>  
            <div class="vb-taxonomy"> 
            <?php
            ob_start(); 
            wp_tag_cloud($tags = array( 'largest' => 8,'number' => intval($count), 'orderby'=> 'count', 'order' => 'DESC' ));
            
            $wp_tag_cloud = ob_get_clean();
            if(!empty($wp_tag_cloud)){
                echo wp_kses(str_replace('tag-cloud-link', 'vb-btn-taxonomy', $wp_tag_cloud),vb_kses());
                    
            }?>
            </div>
  		</div>
    </div>        
	<?php
	 
 
}
}
  
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Blog Tags Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_blog_tag_css' ) ) {
add_filter('vb_element_css_blog_tag', 'vb_blog_tag_css');
 function  vb_blog_tag_css( $args=array() ) {
	extract(vb_extract($args));
	$css='';  	 
	$wrapper=$wrapper.' .vb-el-'.$key.' *';
 	$css='';
	$item_css=''; 
	$item_css.=vb_tbox_style_css($data,$responsive); 
	$item_css.=vb_box_style_css($data,$responsive);
 	$item_css.=vb_style_css('--vb-taxonomy',$data,'taxonomy',$responsive); 
  	$css.=vb_item_css($wrapper,$item_css);
 	return $css;
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Blog Tags Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_blog_tag_style' ) ) {
add_filter('vb_element_style_blog_tag', 'vb_blog_tag_style');
function  vb_blog_tag_style( $args=array() ) {
	extract(vb_extract($args));
  	$style=array();
 	$style=vb_icon_fontfamily($style,$data,'icon');
	$style=vb_style_fontfamily($style,$data,'taxonomy_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'label_typography','font_family');
  	return $style;
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Blog Tags 
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
 if( ! function_exists( 'vb_preview_blog_tag' ) ) {
add_action('vb_preview_main_element','vb_preview_blog_tag');
function  vb_preview_blog_tag() {
	?>
	<script type="text/javascript" >
	jQuery(document).ready(function($) {
  		vb_preview_element_css['blog_tag'] = function($object_args){
			var $args =Object.assign({}, $object_args);
 			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
  			var $css='';
			var $item_css='';
			$item_css+=vb_tbox_style_css($data,$responsive); 
			$item_css+=vb_box_style_css($data,$responsive);
 			$item_css+=vb_style_css('--vb-taxonomy',$data,'taxonomy',$responsive); 
  			$css+=vb_item_css($wrapper,$item_css);
   		    return vb_isset($css);
  		};
		 
		vb_preview_element_style['blog_tag'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
 			var $style = {};
 			$style=vb_icon_fontfamily($style,$data,'tbox_icon');
			$style=vb_style_fontfamily($style,$data,'tbox_text','font_family');
			$style=vb_style_fontfamily($style,$data,'taxonomy_typography','font_family');
			return vb_isset($style);
 		};
 	   
		vb_preview_element_js['blog_tag'] = function($object_args){
			var $args =Object.assign({}, $object_args);
 			var $key =$args.key;
			var $wrapper=$args.wrapper.find('.vb-el-'+$key+' > .vb-blog_tag');
  			var $data =$args.data;
 			var $count=0;
 			$wrapper.vb_box_class_js($data,'blog');
 
 	  };

	}); 
	</script>
	<?php
}
}