<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Video Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_video_options' ) ) {
add_filter('vb_element_options', 'vb_video_options');
function vb_video_options($global) {
 	 
	$global['video'] = 
	[
		'name'					=> 	__('Video','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/video.png',
 		'type'					=>  'element',
		'group'					=>__( 'Basic', 'visual-builder' ), 
   	]; 
 	$option=[];
	
   	$option['video_type']=
	[
		"name"					=> __('Video Type','visual-builder'),
 		"id"					=> "video_type",
   		"type"					=> "radio",
		"options"				=> array(
										'youtube'	=>__('Youtube','visual-builder'),
  										'mp4'	=>__('Mp4','visual-builder'),
										'embed'	=>__('Embed','visual-builder'),
 									),  				
		 
	]; 
	
	$option['video_url']=
	[
		"name"					=> __('Video Url','visual-builder'),
 		"id"					=> "video_url",
 		"side_full_width"		=> true,
 		"input_width"			=> "100%",
 		"type"					=> "text",
		"default"				=>"https://www.youtube.com/watch?v=FcTLMTyD2DU",
  		"or_unfold"				=> array("embed"=>"video_type"),
  	];
	
	$option['video_embed']=
	[
		"name"					=> __('Video Embed','visual-builder'),
  		"type"					=> "textarea",
 		"input_width"			=> "100%",
  		"side_full_width"		=> true,
 		"or_fold"				=> array("embed"=>"video_type"),
  	];			
	$option['video_style_heading']=
	[
		"name"					=> __('Video Style','visual-builder'),
 		"type"					=> "heading",
		"preview"				=> 	true,
  		"group"					=>  __('Video Style','visual-builder'),
 		  	
	];	
 
	foreach (vb_repsonsive_array() as $id =>$responsive) {
	$option['video_align'.$id]= [
		"name"					=> __('Alignment','visual-builder'),
		"type"					=> "choose",
		"preview"				=> true,
		"responsive"			=> $responsive,
  		"group"					=>  __('Video Style','visual-builder'),
		"options"				=>   'align',
	];
	
 	
	$option['video_width'.$id]=[
		"name"					=> __('Width','visual-builder'),
   		"type"					=> "size",
		"unit"					=> array(''=>'%','px'=>'px'),
		"range"					=> true,
		"max"					=> '100',
		"range_px"				=> true,
		"max_px"				=> '1500',
		"responsive"			=> $responsive,
  		"preview"				=> true,
  		"group"					=>  __('Video Style','visual-builder'),
  	];
	
 	$option['video_max_width'.$id]=
	[
		"name"					=> __('Max Width','visual-builder'),
   		"type"					=> "size",
		"unit"					=> array(''=>'%','px'=>'px'),
		"range"					=> true,
		"max"					=> '100',
		"range_px"				=> true,
		"max_px"				=> '1500',
   		"preview"				=> true,
		"responsive"			=> $responsive,
  		"group"					=>  __('Video Style','visual-builder'),
  	];
  	}
  
  
	$option['video_ratio']=
	[
 
		"name"					=> __('Video Ratio','visual-builder'),
   		"type"					=> "number",
    		"unfold"				=> array("aparat"=>"video_type"),
  		"range"					=> true, 
  		"max"					=> '2', 
		"step"					=> '0.01',
  		"group"					=>  __('Video Style','visual-builder'),
							
   	]; 	    

 	$option['video_style']=
	[
		"name"					=>  __('Box Style','visual-builder'),
   		"type"					=> "toggle",
   		"preview"					=> true,
		"prefix"				=> 	'video_',
		"icon"					=> 	'vb_icn_style',
  		"group"					=>  __('Video Style','visual-builder'),
		"options"				=> 	'box_normal_mini_style',
		"remove_options"				=> array('video_padding')
 	];   		 
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	 
	 
	$global['video']['options']=$option;
     return $global;
} 
}

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Video Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_video_config' ) ) {
add_filter('vb_element_video', 'vb_video_config');
function  vb_video_config( $args=array() ) {
	extract(vb_extract($args));
	$data=is_array($data)?$data:array();
	
 	$video_type = vb_empty($data,'video_type','youtube');
	$video_url = vb_empty($data,'video_url');
	$embed = vb_empty($data,'video_embed');
 
 	if( $video_type == 'aparat' && !empty($video_url)){
  	 	$id = vb_get_aparat_id($video_url);
  		$video_src= 'https://www.aparat.com/video/video/embed/videohash/'.$id.'/vt/frame';
		
	} 
 	elseif($video_type == 'youtube' && !empty($video_url)){	
		$id = vb_get_youtube_id($video_url);
 		$video_src= 'https://www.youtube.com/embed/'.$id.'?rel=0';
		
 	}elseif($video_type == 'embed' && !empty($embed)){	
 		$video_src= $embed;
		
 	} elseif(!empty($video_url)) {
		$video_src= $video_url;
 	} 
	
	 else {
		$video_src= '';
		
	} 
	
 	?>
 
 	<div class="vb-video ">
		<div class="vb-video-stretch vb-<?php echo esc_attr($video_type);?>">

		<?php if( $video_type == 'aparat'){ ?>
  				<iframe src="<?php echo esc_url($video_src);?>" allowFullScreen="true" webkitallowfullscreen="true" mozallowfullscreen="true" ></iframe>
 		<?php }elseif( $video_type == 'youtube'){ ?>
 				<iframe width="600" height="400" src="<?php echo esc_url($video_src);?>"  frameborder="0" allowfullscreen></iframe>
 		<?php }elseif( $video_type == 'embed'){ ?>
 				<?php echo wp_kses($video_src,vb_kses());?>
 		<?php } else {?>
 				<video width="640" height="360" id="rd-video" controls>
					<source src="<?php echo esc_url($video_src);?>" type="video/mp4" title="mp4"> 
				</video>
 		<?php } ?>
			</div>
	</div>
    
	<?php
 
} 
}
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Video Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_video_css' ) ) {
add_filter('vb_element_css_video', 'vb_video_css');
function  vb_video_css( $args=array() ) {
	extract(vb_extract($args));
 	$wrapper=$wrapper.' .vb-el-'.$key.' *';
 	$css='';
	$item_css=''; 
   	$item_css.=vb_style_css('--vb-vid',$data,'video',$responsive);
	if(empty($responsive)){ 
		$item_css.=vb_var('--vb-vid-ratio',$data,'video_ratio');
 	}
  	$css.=vb_item_css($wrapper,$item_css);
 	return $css;
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Preview Video
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_video' ) ) {
add_action('vb_preview_main_element','vb_preview_video');
function  vb_preview_video() {
	?>
	<script type="text/javascript" >
 	jQuery(document).ready(function($) {
		vb_preview_element['video'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $data=$args.data;
			var html =' <div class="vb-video">';
				html+='<div class="vb-video-stretch vb-youtube">';
				html+='<iframe width="600" height="400" src="https://www.youtube.com/embed/FcTLMTyD2DU?rel=0"  frameborder="0" allowfullscreen></iframe>';
 			  html+=' </div>';
			  html+=' </div>';
 			return html;
		}; 
		
		vb_preview_element_css['video'] =function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
  			var $css='';
 			var $item_css='';
			$item_css+=vb_style_css('--vb-vid',$data,'video',$responsive);

			if(vb_isset($responsive) ===''){ 
					$item_css+=vb_var('--vb-vid-ratio',$data,'video_ratio');
 			}
			$css+=vb_item_css($wrapper,$item_css);
   		    return vb_isset($css);
		
		}; 
	 }); 
	</script>
	<?php
}
}
 