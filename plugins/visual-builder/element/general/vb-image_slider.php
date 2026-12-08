<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Image Slider Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_image_slider_options' ) ) {
add_filter('vb_element_options', 'vb_image_slider_options');
function vb_image_slider_options($global) {
 	
	
	
	$global['image_slider'] = 
	[
		'name'					=> 	esc_html__('Images Slider','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/image_slider.png',
 		'type'					=>  'element',
		'group'					=>__( 'General', 'visual-builder' ), 
   	]; 
 	$option=[];
	
   	$option['image']=
	[
		"name"					=> __('Image','visual-builder'),
   		"type"					=> "gallery",
   		"side_full_width"		=> "100%",
   		"default"				 => array(
										'g'.wp_rand(100000000, 999999999)	=>   VISUALBUILDER_DIR.'assets/image/image.jpg',
										'g'.wp_rand(100000000, 999999999)	=>   VISUALBUILDER_DIR.'assets/image/image.jpg',
										'g'.wp_rand(100000000, 999999999)	=>   VISUALBUILDER_DIR.'assets/image/image.jpg',
										'g'.wp_rand(100000000, 999999999)	=>   VISUALBUILDER_DIR.'assets/image/image.jpg',
										'g'.wp_rand(100000000, 999999999)	=>   VISUALBUILDER_DIR.'assets/image/image.jpg'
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
 		),
 	];
	
	$option['lightbox']=
	[
		"name"					=> __('Lightbox','visual-builder'),
    	"type"					=> "switcher",
   		"or_fold"					=> array("media"=>'link_to'),
 	];
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Layout
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
 	$end=is_rtl()?'start':'end';
	$start=is_rtl()?'end':'start';
	$option['layout']=
	[ 
		"name"					=> __('Layout','visual-builder'),
 		"id"					=> "layout",
 		"default"				=>  'horizontal', 
		"type"					=> "radio_image",
		"column_500"					=> "3",
		"column_width_700"				=> "70px",
		"column_width"					=> "100px",
 		"group"					=>__('Layout','visual-builder'),
   		"options"				=>  array( 
										"normal"				=>  VISUALBUILDER_DIR.'framework/assets/image/slider_normal.png',
										"horizontal"			=>  VISUALBUILDER_DIR.'framework/assets/image/slider_horizontal.png',
										"vertical-end"			=>   VISUALBUILDER_DIR.'framework/assets/image/slider_vertical_'.$end.'.png',
										"vertical-start"		=> VISUALBUILDER_DIR.'framework/assets/image/slider_vertical_'.$start.'.png',
 		),	 						
 		
  	]; 
 
 	foreach (vb_repsonsive_array() as $id =>$responsive) {
 	
	 
  	$option['thumbnail_item'.$id ]=
	[ 
		"name"					=> __('Thumbnail Item','visual-builder'),
 		"id"					=> "thumbnail_item",
 		"group"					=>__('Layout','visual-builder'),
 		"default"				=>  '5', 
  		"or_fold"				=> array( 
										"horizontal" => "layout" ,
										"vertical-start" => "layout",
										"vertical-end" => "layout"
		),
 		"responsive"			=>  $responsive,
  		"type"					=> "select",
		"options"				=> array(
										'' 				 => __('Default','visual-builder'),
										'1' 				 => '1',
										'2' 				 => '2',
										'3' 				 => '3',
										'4' 				 => '4',
										'5' 				 => '5',
										'6' 				 => '6',
										'7' 				 => '7',
										'8' 				 => '8',
										'9' 				 => '9',
										'10' 				 => '10',
										'11' 				 => '11',
										'12' 				 => '12',
				),						
		
  		
  	]; 	 
	 
	if(empty($id)){
		unset($option['thumb_item']['options']['']);	
	}
  
	$option['between'.$id]=
	[
		"name"					=> __('Space Between','visual-builder'),
		"type"					=> "number",
 		"unit"					=> 'px',
		"responsive"			=> $responsive,
		"range"					=> true,
		"max"					=> '100',
 		"group"					=>__('Layout','visual-builder'),
		"size_picker"			=> "space_size",

 	];	
		 
	}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Slider
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
 	$option['slider']=
	[
   		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "slider", 
  		"default"				=> ['effect'=>'slide'], 
  		"group"					=>  __('Slider','visual-builder'),
   	];	 
	
 
 	$option['arrows']=
	[
   		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "arrows", 
		"default" 				=> array(
									"arrows"			 => "1",
  								),
 		"group"					=>  __('Slider','visual-builder'),
   		"remove_options"		=> array('arrows_position','arrows_between'),
 		
  	];	
 
 	
 	$option['pager']=
	[
   		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "pager",
		
 		"default" 				=> array(
									"pager"			 => "1",
									"pager_visibility"	 => "hover",
									"pager_position" 	=> "top"
								),	
 		"group"				=>  __('Slider','visual-builder'),
		
   		
  	];
	
 	$option['pager']['change_options']['pager_start']['or_fold']=array('normal'=>"layout");
 	$option['pager']['change_options']['pager_end']['or_fold']=array('normal'=>"layout");
 
 
	$option['image_style']=
	[
   		"name"					=> __('Image Style','visual-builder'),
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "image_style", 
   		"group"					=> __('Image Style','visual-builder'),
   		"remove_options"		=>array(
							
										'image_align', 
 										'image_space',
 										'image_width', 				
 										'image_max_width', 				
 										'image_stretch'=>array('preview'),
										'image_width_second',
										'image_max_width_second',
										'image_height_second',
										'image_ratio_second', 				
 										 
					),			
    	];	

 
  
 
 	$option['image_style']['change_options']['image_height']['preview']=''; 
	$option['image_style']['change_options']['image_height_tablet']['preview']=''; 
	$option['image_style']['change_options']['image_height_mobile']['preview']=''; 
	$option['image_style']['change_options']['image_ratio']['preview']=''; 
	$option['image_style']['change_options']['image_ratio_tablet']['preview']=''; 
	$option['image_style']['change_options']['image_ratio_mobile']['preview']=''; 
  	 
	 	 
	/********************************************* Thumb ***********************************************/
	$option['tab_group'][__('Thumbnail Style','visual-builder')]=
	 [
		 'or_fold'			=>	array('horizontal' => 'layout' ,'vertical-end' => 'layout','vertical-start' => 'layout'),
		 
	 ]; 
	 $option['thumbnail_style']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "thumbnail_style", 
   		"group"					=> __('Thumbnail Style','visual-builder'),
   		"remove_options"		=>array(
										'thumbnail_style_start', 
										'thumbnail_style_end', 
	 				
 										 
					),			
    ];	

	/********************************************* Element ***********************************************/
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];
	$global['image_slider']['options']=$option;
     return $global;
} 
}

 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Image Slider Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_image_slider_config' ) ) {
add_filter('vb_element_image_slider', 'vb_image_slider_config');
function  vb_image_slider_config( $args=array() ) {
	extract(vb_extract($args));
 	$layout=vb_empty($data,'layout','normal');
	 
 	$classes='';
	
	$classes = array(
		'vb-image-slider',
		'vb-item-wrapper',
		'vb-slider-one',
 		'vb-slider-'.vb_empty($data,'image_stretch','auto'),
 		vb_slider_class($data),
		
   	 
 	); 
	if($layout==='vertical-start'  || $layout==='vertical-end' ){
		$classes[]='vb-slider-'.$layout;
	}
	?>
  	<div class="<?php echo  esc_attr(join( ' ', $classes ));?>">	
  
		<div class="vb-slider-content">
        <div class="vb-item-list">
			<?php
            if(!empty($data['image'])){
            foreach($data['image'] as $value){
                
            ?>
                <div class="vb-item vb-aw">
                <div class="vb-post-gallery  ">
                
                    <?php 
                     $image['image']=$value;
                     $image['image_size']=vb_empty($data,'image_size');
                     $image['link_to']=vb_empty($data,'link_to');
                     $image['lightbox']=vb_empty($data,'lightbox');
                     $image['caption']=vb_empty($data,'caption');
 					$image['image_stretch'] = vb_empty($data,'image_stretch','auto');
					 
                    if(!empty($image['image'])) vb_element_image($image,true);?>
                     
                </div>	
                </div>	
          
            <?php  
            }
            }?>
            
    	</div>	
        
        <?php vb_arrows($data);?>
 
        
        <?php
   		$layout=vb_empty($data,'layout','normal');
        $thumbItem = vb_empty($data,'thumbnail_item', 5);
        $thumbItem_tablet = vb_empty($data,'thumbnail_item_tablet',  vb_grid_responsive($thumbItem,'tablet','gallery') );
        $thumbItem_mobile = vb_empty($data,'thumbnail_item_mobile',  vb_grid_responsive($thumbItem,'mobile','gallery') );
		
 
		
		
 		$slider_options = array();
         if($layout == 'horizontal') {
            $slider_options['gallery']= true;
            $slider_options['gallery_thumb']= true;
			$slider_options['pager']=   true ;
			$slider_options['thumbItem']= $thumbItem;
          }elseif($layout == 'vertical-end' || $layout == 'vertical-start') {
 			$slider_options['gallery']= true;
            $slider_options['gallery_thumb']= true;
            $slider_options['vertical']= true;
			$slider_options['thumbItem']= $thumbItem;
 			$slider_options['pager']=  true ;
        } 
		
		 
 		 $slider_options['responsive'] =   array(   
                array( 
                    "breakpoint"		=> 1024,
                    "settings"			=> 
                        array( 
                            "thumbItem"			=> (int)$thumbItem_tablet ,
                           ),
                ),
                array( 
                    "breakpoint"		=> 750,
                    "settings"			=> 
                        array( 
                             "thumbItem"			=>(int)$thumbItem_mobile,
                           ),
                )
                 
                
        ); 	
  		$slider_options['image_stretch']=vb_empty($data,'image_stretch','auto');
 		
	    vb_lightslider($data,$slider_options);
		?>
    	</div>	
	</div>	
<?php
}
}

 

 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Image Slider Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_image_slider_css' ) ) {
add_filter('vb_element_css_image_slider', 'vb_image_slider_css');
function  vb_image_slider_css( $args=array() ) {
	extract(vb_extract($args));
 
	$wrapper=$wrapper.' .vb-el-'.$key.' *';
 
	$css='';
	$item_css='';  
	$layout=vb_empty($data,'layout','normal');
  	$item_css.=vb_slider_style_css($data,$responsive); 
	$item_css.=vb_image_style_css($data,$responsive); 
	$item_css.=vb_module_style_css($data,$responsive); 
   	if($layout == 'horizontal' || $layout == 'vertical-start' || $layout == 'vertical-end'  ){
  		$item_css.=vb_thumbnail_style_css($data,$responsive); 

  	}  
 	
 	$css.=vb_item_css($wrapper,$item_css);
	return $css;
 
} 
}
 
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Preview Image Slider
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_image_slider' ) ) {

add_action('vb_preview_main_element','vb_preview_image_slider');
function  vb_preview_image_slider() {
	?>
	<script type="text/javascript" > 
 	jQuery(document).ready(function($) {
		vb_preview_element_css['image_slider'] = function($object_args){
			var $args =Object.assign({}, $object_args);

			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
			
 			var $css='';
			var $item_css='';
			var $layout=vb_isset($data,'layout');

			$item_css+= vb_slider_style_css($data,$responsive); 
   			$item_css+=vb_module_style_css($data,$responsive); 
			$item_css+=vb_image_style_css($data,$responsive); 
 			 
 			if($layout == 'horizontal' || $layout == 'vertical' ){
				$item_css+=vb_thumbnail_style_css($data,$responsive); 

			} 
 			$css+=vb_item_css($wrapper,$item_css);
 		 
			return vb_isset($css);
   
		
		};
		 
	 }); 
 
	</script>
	<?php
 
}
 
}