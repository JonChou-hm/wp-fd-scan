<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Share Buttons Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_share_buttons_options' ) ) {
add_filter('vb_element_options', 'vb_share_buttons_options');
function vb_share_buttons_options($global) {
 	 
	
	$global['share_buttons'] = 
	[
		'name'					=> 	esc_html__('Share Buttons','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/share_buttons.png',
 		'type'					=>  'element',
		'group'					=>__( 'General', 'visual-builder' ), 
   	]; 
	
 	$option=[];
	
	$option['label_type']=
	[
		"name"					=> __('Label','visual-builder'),
   		"type"					=> "radio",
  		"preview"				=> true,
      	"options"				=> array(
 										"" 			=> __('Default','visual-builder'),
 										"hide" 			=> __('Hide','visual-builder'),
 										"text" 				=> __('Show','visual-builder'),
  									),
  	];
 
 	$option['label_text']=
	[
		"name"					=> __('Label Text','visual-builder'),
   		"or_fold"				=>  array("text"  => "label_type"),
    	"type"					=> "text",
  		"preview"				=> true,
   		"input_width"			=> "100%",
  		"placeholder"				=>  vb_translate_default('share'),
   	];

	
  	$option['icon_type']=
	[
		"name"					=> __('Icon Type','visual-builder'),
  		"or_fold"				 => array("text"=>"label_type"),
  		"type"					=> "radio",
  		"preview"				=> true,
     	"options"				=> array(
 										"" 			=> __('Default','visual-builder'),
 										"none" 			=> __('None','visual-builder'),
 										"icon"			=> __('Icon','visual-builder'),
  									),
   	];
	if(vb_element_default('share_label_type')==='text'){
		$option['label_text']["or_fold"]['']='label_type';
		$option['icon_type']["or_fold"]['']='label_type';
		
	}  
 
 	$option['icon']=
	[
		"name"					=> __('Icon','visual-builder'),
   		"type"					=> "icon",
  		"recommended"			=> "social",
  		"preview"				=> true,
		"or_fold"				=>  array("icon"  => "icon_type"),
	];	
  	if(vb_element_default('share_icon_type')==='icon'){
		$option['icon']["or_fold"]['']='icon_type';
		
	}
	
   	$option['share_list']=[
		"name"					=> __('Share Buttons List','visual-builder'),
   		"type"					=> "radio",
    	"default"				=>  vb_element_default( 'share_list'),
  		"options"				=> array(
 										"" 			=> __('Default','visual-builder'),
 										"custom"			=> __('Custom','visual-builder'),
										),
   	];
   	$list['network']=[
		"name"					=> __('Network','visual-builder'),
   		"type"					=> "select",
   		"options"				=> vb_recommended_share(''),
   	];
    
   	 
	$list['custom_label']=[
		"name"					=> __('Custom Label','visual-builder'),
   		"type"					=> "text",
   		"input_width"			 => '100%',
   	];
    
	$default=array(
		'l'.wp_rand(100000000, 999999999)	=>  array( 
			"network"		=> "facebook",
 			),
		'l'.wp_rand(100000000, 999999999)	=> array( 
			"network"		=> "twitter",
   			),
		'l'.wp_rand(100000000, 999999999)	=> array( 
			"network"		=> "linkedin",

 			), 		 
		 
		 
	);	 
	
 	
	
 	$option['share_buttons']=
	[
		"name"					=> __('Share Buttons','visual-builder'),
   		"type"					=> "list",
   		"full_width"			=> true,
   		"preview"				=> true,
   		"preview_title"				=> 'network',
   		"options"				=> $list,
 	 	"default" 				=>$default,
 	 	"or_fold" 				=>['custom'=>'share_list'],
	];
 	$option['share_view']=
	[
		"name"					=> __('View','visual-builder'),
   		"type"					=> "radio",
		"preview"				=> true,
 		"options"				=>array(
									''=>__('Default','visual-builder'),
									'icon-text'=>__('Icon & Text','visual-builder'),
									'icon'=>__('Icon','visual-builder'),
									'text'=>__('Text','visual-builder'),
									
									),
 	];

	$option['target_url' ]=
	[
		"name"			=> __('Target Url','visual-builder'),			
		"type"			=> "radio",
 		"preview"		=> true,
		"options"		=>array(
									''=>__('Default','visual-builder'),
									'current_page'=>__('Current Page','visual-builder'),
 									'custom'=>__('Custom','visual-builder'),
 									),
	];
	$option['custom_url' ]=
	[
		"name"			=> __('Custom Url','visual-builder'),			
		"type"			=> "text",
		"preview"		=> true,
		"or_fold"		=>array("custom"=>"target_url"),
		"input_width"		=>'100%',
 	];
 	
	$option['custom_title' ]=
	[
		"name"			=> __('Custom Title','visual-builder'),			
		"type"			=> "text",
		"preview"		=> true,
		"or_fold"		=>array("custom"=>"target_url"),
		"input_width"		=>'100%',
	];
	if(vb_element_default('share_target_url')=='custom'){
		$option['custom_url' ]['or_fold']['']='custom_url';
		$option['custom_title' ]['or_fold']['']='custom_url';
		
	}

 
			
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Layout
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/

  
foreach (vb_repsonsive_array() as $id =>$responsive) {
	  	$option['share_align'.$id]=
	[
		"name"					=> __('Alignment','visual-builder'),
   		"type"					=> "choose",
  		"preview"				=> true,
			"responsive"			=> $responsive,
 		"group"					=>  __('Layout','visual-builder'),
 		"options"				=>   'align_between',
  	];
   
	$option['share_between'.$id]=
	[
			"name"					=> __('Space Between','visual-builder'),
			"type"					=> "number",
			"preview"				=> true,
			"unit"					=> 'px',
			"responsive"			=> $responsive,
			"group"					=>  __('Layout','visual-builder'),
			"range"					=> true,
			"max"					=> '100',
			"size_picker"			=> "space_size",
 	];	
		
	}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Label Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
 	$option['tab_group'][__('Label Style','visual-builder')]=
	[
		"or_fold"			=> array(
										"text"=>'label_type',
 									),
 	];
	if(vb_element_default('share_label_type')==='text'){
		$option['tab_group'][__('Label Style','visual-builder')]["or_fold"]['']='label_type';
		
	}
	$or_fold_icon= array('or_fold'=>array('icon'=>'icon_type'));
	if(vb_element_default('share_icon_type')==='icon'){
		$or_fold_icon["or_fold"]['']='icon_type';
		
	}
		
	$option['label_style']=
	[
			"name"					=> __('Label Style','visual-builder'),
			"type"					=> "total_control",
			"group"					=> __('Label Style','visual-builder'),
			"prefix"				=> 'label_',
			"options"				=> 'button_normal_style',
			"remove_options"		=> array(
											'label_style_start',
											'label_style_end',
											'label_space',
											'label_align',
											'label_between',
 											'label_icon_position', 
											'label_typography_second', 
										),
			"change_options"		=> array(
											'label_icon_color'			=>$or_fold_icon,
											'label_icon_space'			=>$or_fold_icon,
											'label_icon_space_tablet'	=>$or_fold_icon,
											'label_icon_space_mobile'	=>$or_fold_icon,
 											'label_icon_size'			=>$or_fold_icon,
											
										),
										
 	];
  
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Share Buttons Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/

	$option['share_buttons_style']=
	[
		"name"					=>  __('Share Buttons Style','visual-builder'),	
		"type"					=> "total_control",
		"preview"				=> 	true,
		"group"					=> __('Share Buttons Style','visual-builder'),
		"options"				=> "share_buttons_style", 
		"remove_options"		=> ['share_style_start','share_style_end'], 

	];	

 
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	 
	  								
    
	$global['share_buttons']['options']=$option;
     return $global;
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Share Buttons Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_share_buttons_config' ) ) {
add_filter('vb_element_share_buttons', 'vb_share_buttons_config');
function  vb_share_buttons_config( $args=array() ) {
  
	extract(vb_extract($args));
	
   
	$data=is_array($data)?$data:array();
 	$label=vb_get_label($data,'share','label_type','label_text','share');
	$icon=vb_get_icon($data,'share_icon','icon_type','icon','share_icon');
 
 	$share_buttons= vb_empty($data,'share_buttons');
  	$share_list= vb_empty($data,'share_list',vb_element_default('share_list'));
	if($share_list!=='custom' && vb_element_default('share_buttons')){
		$share_buttons=vb_element_default('share_buttons');
	}
 
 	$view= vb_empty($data,'share_view',vb_element_default('share_view'));	
 	$share_style= vb_empty($data,'share_style', vb_element_default('share_style'));
  	$target_url= vb_empty($data,'target_url', vb_element_default('share_target_url'));
	if($target_url==='current_page' ){
		$post_url = urlencode(get_permalink());
		$post_title = str_replace(' ', '%20', get_the_title());
	}else{
		$post_url= vb_empty($data,'custom_url');
		$post_title = vb_empty($data,'custom_title');
	}
	$post_image = wp_get_attachment_url(get_post_thumbnail_id());
	$classes = array(
 		'vb-share',
   		'vb-share-style-'.$share_style,
   		'vb-share-'.$view,
   	);
	 ?>
     
	<div class="<?php echo  esc_attr(join( ' ', $classes ));?>">

 		<?php

		
		if(!empty($share_buttons)){
			
		if(!empty($label)){
			
			echo '<span class="vb-txt-label '.esc_attr($icon).'">'.esc_html($label).'</span>';
		}		
		
		echo  '<div class="vb-share-content">';
			
		foreach($share_buttons as $value){
			$network = vb_empty($value,'network');
			$share= vb_recommended_share('');
			
			$icon='';
			$text='';
			
			$icon= 'vbicon-'.$network;
 			if(!empty($value['custom_label'])){
 
			$text=  '<span>'. $value['custom_label'].'</span>';
			}elseif(!empty($share[$network])){
 
			$text=  '<span>'. $share[$network].'</span>';
			}
 			 
			$url='#'; 
			
			if($network ==='facebook'){
				$url = 'https://www.facebook.com/sharer/sharer.php?u=' . $post_url;
			
			}else if($network ==='twitter'){
				$url = 'https://twitter.com/intent/tweet?text=' . $post_title . '&amp;url=' . $post_url;
				
			}else if($network ==='linkedin'){
 				$url = 'https://www.linkedin.com/shareArticle?mini=true&url=' . $post_url . '&title=' . $post_title;
			
			}else if($network ==='pinterest'){
				$url = 'https://pinterest.com/pin/create/button/?url=' . $post_url . '&media=' . $post_image . '&description=' . $post_title;
			
			}else if($network ==='reddit'){
 				$url = 'https://www.reddit.com/submit?url=' . $post_url . '&title=' . $post_title;
				
			}else if($network ==='vkontakte'){
				$url = 'https://vk.com/share.php?url=' . $post_url;
				
			}else if($network ==='tumblr'){
 				$url = 'https://www.tumblr.com/widgets/share/tool?canonicalUrl=' . $post_url . '&title=' . $post_title;
				
			}else if($network ==='digg'){
 				$url = 'http://digg.com/submit?url=' . $post_url;
				
			}else if($network ==='skype'){
				$url = 'https://web.skype.com/share?url=' . $post_url . '&text=' . $post_title;
				
			}else if($network ==='telegram'){
 				$url = 'https://t.me/share/url?url=' . $post_url . '&text=' . $post_title;
				
			}else if($network ==='whatsapp'){
 				$url = 'https://api.whatsapp.com/send?text=' . $post_title . ' ' . $post_url;
				
			}else if($network ==='email'){
				$url = 'mailto:?subject=' . $post_title . '&body=Check out this post: ' . $post_url;
			
			}else if($network ==='link'){
 				$url = $post_url;
				
			}else if($network ==='print'){
 				$url = 'javascript:window.print()';

			}
			
		 
   			echo '<a href="'.esc_url($url).'" class="vb-btn-share  '.esc_attr(vb_icon_return($icon)).'"  >';
			echo  wp_kses($text,vb_kses()) ;
  			echo '</a>';	
		}
		echo  '</div>';
		
		}?>
	</div>	
 <?php
}
}

if( ! function_exists( 'vb_share_buttons_popup' ) ) {
function  vb_share_buttons_popup( $data=array() ) {
   
    
  	$label=vb_get_label($data,'share','label_type','label_text','share');
	$icon=vb_get_icon($data,'share_icon','icon_type','icon','share_icon');

    
  $share_buttons= vb_empty($data,'share_buttons');
  	$share_list= vb_empty($data,'share_list',vb_element_default('share_list'));
	if($share_list!=='custom' && vb_element_default('share_buttons')){
		$share_buttons=vb_element_default('share_buttons');
	} 
	
 	$view= vb_empty($data,'share_view',vb_element_default('share_view'));	
 	$share_style= vb_empty($data,'share_style', vb_element_default('share_style'));
  	$target_url= vb_empty($data,'target_url', vb_element_default('share_target_url'));
	
	if($target_url==='current_page' ){
		$post_url = urlencode(get_permalink());
		$post_title = str_replace(' ', '%20', get_the_title());
	}else{
		$post_url= vb_empty($data,'custom_url');
		$post_title = vb_empty($data,'custom_title');
	}
	$post_image = wp_get_attachment_url(get_post_thumbnail_id());
	$classes = array(
 		'vb-share',
   		'vb-share-style-'.$share_style,
   		'vb-share-'.$view,
   	);
	 ?>
	<div class="vb-popup-heading">
    <?php if(!empty($icon)){ echo '<i class="vb-popup-heading-icon '.esc_attr(vb_icon_return($icon)).'"></i>';} ?>
    <span class="vb-popup-heading-text"><?php echo esc_html($label);?></span>
    </div>
 
	<div class="vb-popup-content">
    
	<div class="vb-share-copy-link">
        <input type="text" value="<?php echo esc_attr(get_permalink()); ?>" readonly>
        <button type="button" class="vb-copy-share-link">
            Copy
        </button>
    </div>
 	<div class="<?php echo  esc_attr(join( ' ', $classes ));?>">
		
		<?php
 		
		if(!empty($share_buttons)){
		echo  '<div class="vb-share-content">';

  		foreach($share_buttons as $value){
			$network = vb_empty($value,'network');
			$share= vb_recommended_share('');
			
			$icon='';
			$text='';
			
			$icon= 'vbicon-'.$network;
 			if(!empty($value['custom_label'])){
 
			$text=  '<span>'. $value['custom_label'].'</span>';
			}elseif(!empty($share[$network])){
 
			$text=  '<span>'. $share[$network].'</span>';
			}
 			 
			$url='#'; 
			
			if($network ==='facebook'){
				$url = 'https://www.facebook.com/sharer/sharer.php?u=' . $post_url;
			
			}else if($network ==='twitter'){
				$url = 'https://twitter.com/intent/tweet?text=' . $post_title . '&amp;url=' . $post_url;
				
			}else if($network ==='linkedin'){
 				$url = 'https://www.linkedin.com/shareArticle?mini=true&url=' . $post_url . '&title=' . $post_title;
			
			}else if($network ==='pinterest'){
				$url = 'https://pinterest.com/pin/create/button/?url=' . $post_url . '&media=' . $post_image . '&description=' . $post_title;
			
			}else if($network ==='reddit'){
 				$url = 'https://www.reddit.com/submit?url=' . $post_url . '&title=' . $post_title;
				
			}else if($network ==='vkontakte'){
				$url = 'https://vk.com/share.php?url=' . $post_url;
				
			}else if($network ==='tumblr'){
 				$url = 'https://www.tumblr.com/widgets/share/tool?canonicalUrl=' . $post_url . '&title=' . $post_title;
				
			}else if($network ==='digg'){
 				$url = 'http://digg.com/submit?url=' . $post_url;
				
			}else if($network ==='skype'){
				$url = 'https://web.skype.com/share?url=' . $post_url . '&text=' . $post_title;
				
			}else if($network ==='telegram'){
 				$url = 'https://t.me/share/url?url=' . $post_url . '&text=' . $post_title;
				
			}else if($network ==='whatsapp'){
 				$url = 'https://api.whatsapp.com/send?text=' . $post_title . ' ' . $post_url;
				
			}else if($network ==='email'){
				$url = 'mailto:?subject=' . $post_title . '&body=Check out this post: ' . $post_url;
			
			}else if($network ==='link'){
 				$url = $post_url;
				
			}else if($network ==='print'){
 				$url = 'javascript:window.print()';

			}
			
		 
   			echo '<a href="'.esc_url($url).'" class="vb-btn-share  '.esc_attr(vb_icon_return($icon)).'"  >';
			echo  wp_kses($text,vb_kses()) ;
  			echo '</a>';	
		}
		echo  '</div>';
		}?>
	</div>	
	</div>	
  <?php
}
}

 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Share Buttons Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
 if( ! function_exists( 'vb_share_buttons_css' ) ) {
 add_filter('vb_element_css_share_buttons', 'vb_share_buttons_css');
 function  vb_share_buttons_css( $args=array() ) {
	extract(vb_extract($args));
 	$wrapper=$wrapper.' .vb-el-'.$key.' *';
 	$css='';
	$item_css='';
 	$item_css.=vb_style_css('--vb-share',$data,'share',$responsive,'','px','%','em'); 
 	$item_css.=vb_var_align_display('--vb-share',$data,'share_align'.$responsive); 
	$item_css.=vb_style_css('--vb-label',$data,'label',$responsive); 
  	$css.=vb_item_css($wrapper,$item_css);
		
	return $css;
 
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Share Buttons Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_share_buttons_style' ) ) {
add_filter('vb_element_style_share_buttons', 'vb_share_buttons_style');
function  vb_share_buttons_style( $args=array() ) {
	extract(vb_extract($args));
	$css='';
	$item_css='';
	$style=array();
 	$style=vb_icon_fontfamily($style,$data,'icon');
	$style=vb_style_fontfamily($style,$data,'share_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'label_typography','font_family');
   	return $style;
} 
}
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Preview Share Buttons
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_share_buttons' ) ) {
add_action('vb_preview_main_element','vb_preview_share_buttons');
function  vb_preview_share_buttons() {
	?>
	<script type="text/javascript" >
 	jQuery(document).ready(function($) {
 
 		vb_preview_element_css['share_buttons'] = function($object_args){
			var $args =Object.assign({}, $object_args);
 			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
			
 			var $css='';
			var $item_css='';
			$item_css+=vb_style_css('--vb-share',$data,'share',$responsive,'','px','%','em'); 
			$item_css+=vb_var_align_display('--vb-share',$data,'share_align'+$responsive); 
			$item_css+=vb_style_css('--vb-label',$data,'label',$responsive); 
     		$css+=vb_item_css($wrapper,$item_css);
			return vb_isset($css);
		};
				 
		vb_preview_element_style['share_buttons'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
 			var $style = {};
		 	$style=vb_icon_fontfamily($style,$data,'icon');
			$style=vb_style_fontfamily($style,$data,'share_typography','font_family');
			$style=vb_style_fontfamily($style,$data,'label_typography','font_family');
   		    return vb_isset($style);
 		};
 	  
		 
		vb_preview_element_js['share_buttons'] = function($object_args){
			var $args =Object.assign({}, $object_args);

			var $key =$args.key;
			var $wrapper=$args.wrapper.find('.vb-el-'+$key+' > .vb-share' );
  			var $data =$args.data;
 			var $count=0;
 			
			var  $label_type=vb_empty($data,'label_type',vb_isset(vb_element_default,'share_label_type'));
			var  $label_text=$label_type==='text'?vb_empty($data,'label_text',vb_isset(vb_translate_default,'share')):'';
		  
			var $icon_type=vb_empty($data,'icon_type',vb_isset(vb_element_default,'share_icon_type'));
			var  $icon=$icon_type=='icon'?vb_empty($data,'icon',vb_isset(vb_element_default,'share_icon')):'';  
						
						
 			var $html='';
  			var $view= vb_empty($data,'share_view',vb_isset(vb_element_default,'share_view'));
 			if($label_type==='text'){
				$html+='<span class="vb-txt-label '+$().vb_icon_return($icon)+'">'+$label_text+'</span>';
			}		 
			var $share_buttons= vb_empty($data,'share_buttons');
			var $share_list= vb_empty($data,'share_list',vb_isset(vb_element_default,'share_list'));
			if($share_list!=='custom' && vb_isset(vb_element_default,'share_buttons') ){
				$share_buttons=vb_isset(vb_element_default,'share_buttons') ;
			} 
			$html+= '<div class="vb-share-content">';

			jQuery.each($share_buttons, function ($id, $value) {
		 	
				var $network = vb_empty($value,'network');
				var $share= vb_recommended_share;
				var $text= '';
				var $icon= '';
				$icon= 'vbicon-'+$network;
				if(vb_empty($value,'custom_label')){
					$text=  '<span>'+ $value['custom_label']+'</span>';
				}else if(vb_empty($share,$network)){
					$text=  '<span>'+$share[$network]+'</span>';
				}
 		 
   				$html+='<a class="vb-btn-share '+$().vb_icon_return($icon)+'"  >'+$text+'</a>';	
			});
			$html+= '</div>';
			var $share = $wrapper;
			var $share_html=$share.html();
			if($share_html!==$html){
				$share.html('').append($html);
			} 
			$wrapper.vb_add_class(
 					$data,
					'share_view',
					'vb-share-{{VALUE}}',
					'vb-share-icon vb-share-icon-text vb-share-text',
					vb_isset(vb_element_default,'share_view')
 			);
		  
		 
			$wrapper.vb_add_class(
				$data,
				'share_style',
				'vb-share-style-{{VALUE}}',
				'vb-share-style-main vb-share-style-custom',
				'vb-share-style-'+vb_isset(vb_element_default,'share_style')
				
			);
		};
	 }); 
	      
	</script>
	<?php
}
}
 