<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Image Box Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_icon_list_options' ) ) {
add_filter('vb_element_options', 'vb_icon_list_options');
function vb_icon_list_options($global) {
 	
	
	
	$global['icon_list'] = 
	[
		'name'					=> 	esc_html__('Icon List','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/icon_list.png',
 		'type'					=>  'element',
		'group'					=>__( 'General', 'visual-builder' ), 
   	]; 
	
 	$option=[];
	$option['icon']=
	[
		"name"					=> __('Icon For All','visual-builder'),
  		"default"				=>  'vbicon-arrow-right',
  		"type"					=> "icon",
  		"preview"					=>true,
 
  	];
 
	
	
 	$list['icon']=
	[
		"name"					=> __('Icon','visual-builder'),
   		"type"					=> "icon",
  		"preview"				=>true,
	 	
  	];
  
   	$list['text']=
	[
		"name"					=> __('Text','visual-builder'),
  		"default"				=> __('Lorem ipsum dolor sit amet, consectetur adipiscing elit, sed do eiusmod tempor incididunt ut labore et dolore','visual-builder'),
  		"type"					=> "textarea",
  		"preview"				=> true,
  		"side_full_width"			=> true,
  	];
 
 
   	$list['link']=
	[
		"name"					=> __('Link','visual-builder'),
   		"type"					=> "url",
   		"placeholder"			=> __('Paste URL or type','visual-builder'),
   		"side_full_width"			=> true,
  		"preview"				=> true,
   		"options"				=> array(
		'is_external'			 => array( 
					"name"			=> __('Open in new window','visual-builder'),			
					"type"			=> "checkbox",
  		),
		'nofollow' 			=> array( 
					"name"			=> __('Add nofollow','visual-builder'),			
					"type"			=> "checkbox",
		),
		),
 	];
		 
		 
	$default=array(
		'l'.wp_rand(100000000, 999999999)	=>  array( 
 			'text' =>  __('Lorem ipsum dolor sit amet, consectetuer adipiscing elit. Aenean commodo ligula eget dolor. Aenean massa','visual-builder'),
		 
			),
		'l'.wp_rand(100000000, 999999999)	=> array( 
  			'text' =>  __('Lorem ipsum dolor sit amet, consectetuer adipiscing elit. Aenean commodo ligula eget dolor. Aenean massa','visual-builder'),
 			),
		'l'.wp_rand(100000000, 999999999)	=> array( 
  			'text' =>  __('Lorem ipsum dolor sit amet, consectetuer adipiscing elit. Aenean commodo ligula eget dolor. Aenean massa','visual-builder'),
 			), 		 
	);	 
 	$option['icon_list']=
	[
		"name"					=> __('Icon Box','visual-builder'),
   		"type"					=> "list",
   		"full_width"			=> true,
   		"preview_title"			=> 'text',
   		"options"				=> $list,
		"default" 				=> $default,
	];
 	$option['layout_inline']=
	[
		"name"					=> __('Layout','visual-builder'),
		"type"					=> "choose",
  		"group"					=>  __('Layout','visual-builder'),
  		"options"				=> array(
										''				=> 'text-justify',		
										'inline'		=> 'contextmenu',		
 								),
	];		
				  
	foreach (vb_repsonsive_array() as $id =>$responsive) {
	$option['layout_align'.$id]=
	[
		"name"					=> __('Icon Alignment','visual-builder'),
		"type"					=> "choose",
		"preview"		 		=> true,
		"responsive"	 		=> $responsive,
		"group"					=>  __('Layout','visual-builder'),
  		"options"				=>  array(
										''				=> 'none',		
										'start'			=> 'align-item-top',		
										 'center'		=> 'align-item-middle',
										 'end'			=> 'align-item-bottom',
							),
	];		
			
		 
	$option['align'.$id]= 
	[
		"name"					=> __('Alignment','visual-builder'),
		"type"					=> "choose",
		"preview"				=> true,
		"responsive"			=> $responsive,
		"group"					=>  __('Layout','visual-builder'),
		"options"				=>   'text_align',
	];
	 
		 
	$option['between'.$id]=
	[
		"name"					=> __('Space Between','visual-builder'),
		"type"					=> "number",
		"preview"				=> true,
		"unit"					=> 'px',
		"responsive"			=> $responsive,
		"range"					=> true,
		"max"					=> '100',
		"group"					=>  __('Layout','visual-builder'),
		"size_picker"					=>  'space_size',
 	];	
	}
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
	$option['box_style']['change_options']['box']['remove_options']=['boxed-content'];
	$option['item_style']=
	[
		"name"					=>  __('Item Style','visual-builder'),
   		"type"					=> "total_control",
		"preview"				=> 	true,
		"prefix"				=> 	'',
 		"group"					=>  __('Box Style','visual-builder'),
  		"options"				=> "item_style", 

 		"remove_options"		=>  array('between','item_box_second','item_style_second'),
 
		
	];	  
	     
 	$option['item_style']['change_options']['item_style']['remove_options']=['item_details_offset'];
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
 		"remove_options"		=>  array('icon_align',),
		
  	];	
	$option['icon_style']['change_options']['icon_color']['type']= 'gradient_color';	
	$option['icon_style']['change_options']['icon_hover_color']['type']= 'gradient_color';
		
 		/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Text Style
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/ 
 
 	$option['text_style']=
	[
  		"name"					=>  __('Text Style','visual-builder'),
   		"prefix"				=> "text_", 
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"group"					=>  __('Text Style','visual-builder'),
   		"options"				=> "text_style", 
   		"remove_options"		 => array(

											'text_space',
											'text_align',
											'text_text_stroke',
											'text_hover_text_stroke',
											'text_typography_second'
										 ), 
  	];	  
	
   
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	  						 
 												
    
	$global['icon_list']['options']=$option;
     return $global;
} 
}

 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		icon_list Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_icon_list_config' ) ) {
add_filter('vb_element_icon_list', 'vb_icon_list_config');
function vb_icon_list_config( $args=array() ) {
 	extract(vb_extract($args));
	$classes = array(
		'vb-icon-list',
		'vb-item-wrapper',
    	vb_box_class($data),
  		vb_icon_class($data),
   	);
 	
	?>
    
	<div class="<?php echo  esc_attr(join( ' ', $classes ));?>">
  		<?php vb_box_class($data,'box','boxed');?>  
        <?php if(!empty($data['layout_inline'])){ ?>
        <div class="vb-layout-inline">
        <?php }?>
         <div class="vb-item-wrap">
        <div class="vb-item-list vb-flex vb-grid_1">
            <?php
            if(!empty($data['icon_list'])){
            foreach($data['icon_list'] as $value){
                
                $value['icon'] = vb_empty($value,'icon',vb_empty($data,'icon'));
				?>
                <div class="vb-item <?php echo esc_attr(vb_item_box_class($data));?>">
					<?php 
                    $html_tag =!empty($value['link']['url']) ?'a' :'div';
                      
                    echo wp_kses('<'.$html_tag.' class="vb-post-icon  " '.vb_element_url(vb_empty($value,'link')) .' >',vb_kses());?>
                   
                    <?php 
                    $value['link']='';
					
                    if(!empty($value['icon'])){  vb_element_icon($value); }?>
                    
					<div class="vb-details">
						<div class="vb-txt-text"><?php if(isset($value['text'])){ echo wp_kses($value['text'],vb_kses()); }?></div>
                    </div>
                    
              	  <?php echo wp_kses('</'.$html_tag.'>',vb_kses());?>
                </div><?php  
            }
            }?>
         </div>	
         </div>	
       	
		<?php if(!empty($data['layout_inline'])){ ?>
        </div>
        <?php }?>
        
	</div>	
<?php
}
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		icon_list Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_icon_list_css' ) ) {
add_filter('vb_element_css_icon_list', 'vb_icon_list_css');
function  vb_icon_list_css( $args=array() ) {
	extract(vb_extract($args));
	$wrapper=$wrapper.' .vb-el-'.$key.' *';
	$css='';
	$item_css=''; 
 	$item_css.=vb_module_style_css($data,$responsive); 
 	$item_css.=vb_box_style_css($data,$responsive); 
  	$item_css.=vb_style_css('--vb-icn',$data,'icon',$responsive); 
 	$item_css.=vb_style_css('--vb-txt',$data,'text',$responsive);
	$css.=vb_item_css($wrapper,$item_css); 

	return $css;
 
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		icon_list Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_icon_list_style' ) ) {
add_filter('vb_element_style_icon_list', 'vb_icon_list_style');
function  vb_icon_list_style( $args=array() ) {
	extract(vb_extract($args));
	$css='';
	$item_css='';
	$style=array();
 	if(!empty($data['icon_list'])){
 	foreach($data['icon_list'] as $value){
  		$style=vb_icon_fontfamily($style,$value,'icon'); 
	}
	}
  	$style=vb_fontfamily_style($style,$data); 
  	return $style;
 
} 
}
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		icon_list JS
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_icon_list' ) ) {
add_action('vb_preview_main_element','vb_preview_icon_list');
function  vb_preview_icon_list() {
	?>
	<script type="text/javascript" >
 	jQuery(document).ready(function($) {
		vb_preview_element_css['icon_list'] = function($object_args){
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
			$item_css+=vb_style_css('--vb-txt',$data,'text',$responsive);
 			$css+=vb_item_css($wrapper,$item_css);
 		  	return vb_isset($css);
		
		};
		
 	 	vb_preview_element_style['icon_list'] = function($object_args){
			var $args =Object.assign({}, $object_args);
 			var $key =$args.key;
 			var $data =$args.data;
 			
 			 var $style = {};
  			jQuery.each($data.icon_list, function ($id, $value) {
 				$style=vb_icon_fontfamily($style,$value,'icon');
				 
			});
    			$style=vb_fontfamily_style($style,$data);
			return vb_isset($style);
 		
		}; 
		
		vb_preview_element_js['icon_list'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper=$args.wrapper.find('.vb-el-'+$key+' > .vb-icon-list');
  			var $data =$args.data;
 			var $count=0;
			var $old_html =$wrapper.find('.vb-item-list').first().html();
			var $html='';
			if(vb_empty($data,'icon_list')){
			jQuery.each($data.icon_list, function ($id, $value) {
  			
 				var $html_tag =vb_empty($value.link,'url') ?'a' :'div';

				if(vb_empty($value,'icon')){ 
					$value['icon'] =vb_empty($value,'icon');
				}else{
					$value['icon'] =vb_empty($data,'icon');
				}
 				$html+='<div class="vb-item">';
				$html+='<'+$html_tag+' class="vb-post-icon">';
			 
  			 	$html+=$().vb_element_icon($value,true);
			 	$html+='<div class="vb-details">';
 				 	$html+=$().vb_element_text($value);
 				 	$html+='</div>';
				$html+='</div>';
				$html+='</'+$html_tag+'>'; 
  			 
          	});
			}
		 
  			if($html!==$old_html){
				$wrapper.find('.vb-item-list').html('').append($html);
			}
			
	 
			$wrapper.vb_box_class_js($data);
			$wrapper.vb_icon_class_js($data);
	
	   
		}; 
	 }); 

	</script>
	<?php
 
}
}