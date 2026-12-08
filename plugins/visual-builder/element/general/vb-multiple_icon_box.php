<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Multiple Icon Box Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_multiple_icon_box_options' ) ) {
add_filter('vb_element_options', 'vb_multiple_icon_box_options');
function vb_multiple_icon_box_options($global) {
 	
 	$global['multiple_icon_box'] = 
	[
		'name'					=> 	esc_html__('Multiple Icon Box','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/multiple_icon_box.png',
 		'type'					=>  'element',
		'group'					=>__( 'General', 'visual-builder' ), 
   	]; 
 	$option=[];
	
 	$list['icon']=
	[
		"name"					=> __('Icon','visual-builder'),
  		"default"				=>  'vbicon-star',
  		"type"					=> "icon",
  		"preview"				=>true,
  	];
 

	 
   	$list['title']=
	[
		"name"					=> __('Title','visual-builder'),
  		"type"			=> "text",
  		"default"				=> __('Lorem ipsum dolor sit amet','visual-builder'),
   		"input_width"			=> "100%",
  		"preview"				=> true,
  		"side_full_width"			=> true,
 	];

 	 
   	$list['excerpt']=
	[
		"name"					=> __('Excerpt','visual-builder'),
  		"default"				=> __('Lorem ipsum dolor sit amet, consectetur adipiscing elit, sed do eiusmod tempor incididunt ut labore et dolore','visual-builder'),
  		"type"					=> "textarea",
  		"preview"				=> true,
  		"side_full_width"			=> true,
		
 	];
 
  
 
 	$list['button']=[
		"name"					=> __('Button Text','visual-builder'),
  		"default"				=> __('Button','visual-builder'),
  		"type"					=> "text",
  		"preview"				=> true,
  	];
 

  	$list['button_icon']=[
		"name"					=> __('Button Icon','visual-builder'),
   		"type"					=> "icon",
		 'child_or_fold'				=>'button',
   		"preview"				=> true,
  	];	
	

   	$list['link']=[
		"name"					=> __('Link','visual-builder'),
   		"type"					=> "url",
   		"placeholder"			=> __('Paste URL or type','visual-builder'),
   		"side_full_width"			=> true,
  		"preview"				=> true,
   		"options"				=> array(
									'is_external' => array( 
											"name"			=> __('Open in new window','visual-builder'),			
											"type"			=> "checkbox",
										),
										'nofollow' => array( 
											"name"			=> __('Add nofollow','visual-builder'),			
											"type"			=> "checkbox",
										),
									),
 	];
		 
		 
	$default=array(
		'l'.wp_rand(100000000, 999999999)	=>  array( 
			"icon"		=> "vbicon-star",
			'title' =>  __('Lorem ipsum dolor sit amet','visual-builder'),
			'excerpt' =>  __('Lorem ipsum dolor sit amet, consectetuer adipiscing elit. Aenean commodo ligula eget dolor. Aenean massa','visual-builder'),
		 
			),
		'l'.wp_rand(100000000, 999999999)	=> array( 
			"icon"		=> "vbicon-star",
			'title' =>  __('Lorem ipsum dolor sit amet','visual-builder'),
			'excerpt' =>  __('Lorem ipsum dolor sit amet, consectetuer adipiscing elit. Aenean commodo ligula eget dolor. Aenean massa','visual-builder'),
 			),
		'l'.wp_rand(100000000, 999999999)	=> array( 
			"icon"		=> "vbicon-star",
			'title' =>  __('Lorem ipsum dolor sit amet','visual-builder'),
			'excerpt' =>  __('Lorem ipsum dolor sit amet, consectetuer adipiscing elit. Aenean commodo ligula eget dolor. Aenean massa','visual-builder'),
 			), 		 
		 
		 
		);	 
 	$option['icon_box_list']=[
		"name"					=> __('Icon Box','visual-builder'),
   		"preview_title"			=> "title",
   		"type"					=> "list",
   		"full_width"			=> true,
   		"preview"			=> true,
   		"options"				=> $list,
		"default"				=>$default,
	];
	
	$option['html_tag']= 
	[
		"name"					=> __('HTML Tag','visual-builder'),
   		"type"					=> "select",
  		"preview"				=> true,
  		"options"				=>  'html_tag',						

 		  
	];
	 
		 
	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Layout
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/  
	
	$option['module']=
	[
		"name"					=>  __('Icon Alignment','visual-builder'),
   		"type"					=> "total_control",
		"preview"				=> 	true,
  		"group"					=>  __('Layout','visual-builder'),
  		"default"				=>  array(
										'layout'	=> 'top',
										'grid'		=>'3'
									),
  		"options"				=> "module", 

	];
  
	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Box Style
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
 		
	];	    
  
	$option['item_style']=
	[
		"name"					=>  __('Item Style','visual-builder'),
   		"type"					=> "total_control",
		"preview"				=> 	true,
		"prefix"				=> 	'',
 		"group"					=>  __('Box Style','visual-builder'),
  		"options"				=> "item_style", 
		
  		"remove_options"		=>  array( 'between','item_box_second','item_style_second')
 
		
	];	    
	$option['item_style']['change_options']['item_style']['remove_options']=['item_details_offset','item_offset'];
	$option['item_style']['change_options']['item_box']['remove_options']=['boxed-2','boxed-3','details-boxed','details-boxed-2'];
	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Icon Style
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/ 
	$option['icon_style']=
	[
  		"name"					=>  __('Icon Style','visual-builder'),
  		"type"					=> "total_control",
  		"prefix"				=> "icon_",
		"preview"				=> 	true,
  		"options"				=> "icon_style", 
 		"group"					=>  __('Icon Style','visual-builder'),
 		"remove_options"		=>  array(
									'icon_style_start',
									'icon_style_end',
									'icon_align'
								),
		
  	];	
	$option['icon_style']['change_options']['icon_color']['type']= 'gradient_color';	
	$option['icon_style']['change_options']['icon_hover_color']['type']= 'gradient_color';
	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Title Style
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/ 
 	$option['title_style']=
	[
  		"name"					=>  __('Title Style','visual-builder'),
   		"prefix"				=> "title_", 
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"group"					=>  __('Content Style','visual-builder'),
   		"options"				=> "text_style", 
   		"remove_options"		 => array(
										'title_style_start',
										'title_style_end',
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
  		"name"					=>  __('Excerpt Style','visual-builder'),
   		"prefix"				=> "excerpt_", 
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"group"					=>  __('Content Style','visual-builder'),
   		"options"				=> "text_normal_style", 
   		"remove_options"		 => array(
										'excerpt_style_start',
										'excerpt_style_end',
										'excerpt_align',
										'excerpt_text_stroke',
										'excerpt_typography_second'
									), 
  	];	   
 
	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Button Style
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/ 
 	$option['button_style']=
	[
 		"name"					=> __('Button Style','visual-builder'),		
  		"type"					=> "total_control",
		"preview"				=> 	true,
 		"prefix"				=> 	'button_',
  		"group"					=>  __('Button Style','visual-builder'),
  		"options"				=> "button_style", 
	 	"remove_options"		=>  array(	
										'button_style_start',
										'button_style_end',
  										'button_align', 
				  						'button_between',
										'button_typography_second'						
									),
  	];	 
	
	 
 	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	  								
    
	$global['multiple_icon_box']['options']=$option;
     return $global;
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		multiple_icon_box Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_multiple_icon_box_config' ) ) {
add_filter('vb_element_multiple_icon_box', 'vb_multiple_icon_box_config');
function  vb_multiple_icon_box_config( $args=array() ) {
  
	extract(vb_extract($args));
 
	$classes = array(
 		'vb-multiple-icon-box',
		'vb-item-wrapper',
		vb_box_class($data),
  		vb_icon_class($data),
  		vb_button_class($data),
     );
	?>
	<div class="<?php echo  esc_attr(join( ' ', $classes ));?>">
  	<?php vb_box_class($data,'box','boxed');?>  
 	<div class="vb-item-wrap">
        <div class="vb-item-list <?php echo esc_attr(vb_item_list_class($data,'','dragscroll'));?>">
			<?php
            if(!empty($data['icon_box_list'])){
            foreach($data['icon_box_list'] as $value){
 			$value['html_tag']=vb_empty($data,'html_tag');
            ?>
                <div class="vb-item vb-aw <?php echo esc_attr(vb_item_box_class($data)).' '.vb_module_class($data);?> ">
                <div class="vb-post-icon">
                    <?php if(!empty($value['icon'])) vb_element_icon($value);?>
                     <div class="vb-details vb-aw">
                        <?php 
                        if(!empty($value['title'])) vb_element_title($value);
                        if(!empty($value['excerpt'])) vb_element_excerpt($value);
                        if(!empty($value['button'])) vb_element_button($value);
                        ?>
                    </div>
                </div>	
                </div>	
             <?php  
            }
            }?>
		</div>	
 	</div>	
	</div>	
<?php
}
}
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		multiple_icon_box Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_multiple_icon_box_css' ) ) {
add_filter('vb_element_css_multiple_icon_box', 'vb_multiple_icon_box_css');
function  vb_multiple_icon_box_css( $args=array() ) {
	extract(vb_extract($args));
 
	$wrapper=$wrapper.' .vb-el-'.$key.' *';
 	$css='';
	$item_css=''; 
  	$item_css.=vb_module_style_css($data,$responsive); 
 	$item_css.=vb_box_style_css($data,$responsive); 
  	$item_css.=vb_style_css('--vb-icn',$data,'icon',$responsive); 
 	$item_css.=vb_style_css('--vb-tl',$data,'title',$responsive);
 	$item_css.=vb_style_css('--vb-ex',$data,'excerpt',$responsive);
 	$item_css.=vb_style_css('--vb-btn',$data,'button',$responsive,'','px','%','em'); 
 	$css.=vb_item_css($wrapper,$item_css);
    
	return $css;
 
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		multiple_icon_box Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_multiple_icon_box_style' ) ) {
add_filter('vb_element_style_multiple_icon_box', 'vb_multiple_icon_box_style');
function  vb_multiple_icon_box_style( $args=array() ) {
	extract(vb_extract($args));
	$css='';
	$item_css='';
	$style=array();
	
	if(!empty($data['icon_box_list'])){
 	foreach($data['icon_box_list'] as $value){
  		$style=vb_icon_fontfamily($style,$value,'icon');
  		if(isset($value['button'])){ 
  		$style=vb_icon_fontfamily($style,$data,'button_icon','','px','%','em');
		}
	}
	}
 	$style=vb_fontfamily_style($style,$data); 
 	 
  	return $style;
 
} 
}
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		multiple_icon_box JS
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_multiple_icon_box' ) ) {
add_action('vb_preview_main_element','vb_preview_multiple_icon_box');
function  vb_preview_multiple_icon_box() {
	?>
	<script type="text/javascript" >
 	jQuery(document).ready(function($) {
		vb_preview_element_css['multiple_icon_box'] = function($object_args){
			var $args =Object.assign({}, $object_args);

			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
			
 
			var $css='';
			var $item_css='';
  		 	$item_css+=vb_module_style_css($data,$responsive); 
   			$item_css+=vb_box_style_css($data,$responsive); 
			$item_css+=vb_style_css('--vb-icn',$data,'icon',$responsive); 
			$item_css+=vb_style_css('--vb-tl',$data,'title',$responsive);
			$item_css+=vb_style_css('--vb-ex',$data,'excerpt',$responsive);
			$item_css+=vb_style_css('--vb-btn',$data,'button',$responsive,'','px','%','em'); 
			$css+=vb_item_css($wrapper,$item_css);
  		 
			return vb_isset($css);
		
		};
		 

		vb_preview_element_style['multiple_icon_box'] = function($object_args){
			var $args =Object.assign({}, $object_args);

			var $key =$args.key;
 			var $data =$args.data;
 			
 			 var $style = {};
			if(vb_empty($data,'icon_box_list')){
			jQuery.each($data.icon_box_list, function ($id, $data) {
 				$style=vb_icon_fontfamily($style,$data,'icon');
 				$style=vb_icon_fontfamily($style,$data,'button_icon');
 			});
			}
 			$style=vb_fontfamily_style($style,$data); 
 			return vb_isset($style);
 
 		
		};
		
	  
		vb_preview_element_js['multiple_icon_box'] = function($object_args){
			var $args =Object.assign({}, $object_args);

			var $key =$args.key;
			var $wrapper=$args.wrapper.find('.vb-el-'+$key+'  .vb-multiple-icon-box');
  			var $data =$args.data;
 			var $count=0;
			var $old_html =$wrapper.find('.vb-item-list').first().html();
			var $html='';
			if(vb_empty($data,'icon_box_list')){
			jQuery.each($data.icon_box_list, function ($id, $value) {
  			
				$value.html_tag=vb_isset($data.html_tag);
				
				$html+='<div class="vb-item vb-aw">';
				$html+='<div class="vb-post-icon">';
  			 	$html+=$().vb_element_icon($value);
			 	$html+='<div class="vb-details vb-aw">';
					$html+=$().vb_element_title($value);
				 	$html+=$().vb_element_excerpt($value);
				  	$html+=$().vb_element_button($value);
				 	$html+='</div>';
				$html+='</div>';
				$html+='</div>'; 
  			 
          	});
			}
		 
  			if($html!==$old_html){
				$wrapper.find('.vb-item-list').html('').append($html);
			}
			$wrapper.vb_module_class_js($data);
			$wrapper.vb_box_class_js($data);		
			$wrapper.vb_icon_class_js($data);
			$wrapper.vb_button_class_js($data);
         
 	 	 };
	 }); 
    
	</script>
	<?php
 
}
}
 
 