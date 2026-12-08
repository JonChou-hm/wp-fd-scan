<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	 Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_mobile' ) ) {
function vb_mobile() {
	return  wp_is_mobile();
}
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																  Caption Effect
 
*///////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if( ! function_exists( 'vb_element_responsive' ) ) {
function vb_element_responsive($data,$class=false) {
	$display='show';
	if(vb_mobile() && !empty($data['element_hide_tablet']) && !empty($data['element_hide_mobile'])){
		$display ='hide';
	}else{
		$display ='show';
	}
 
	if(!empty($class)){
		$class_hide='';
		if(!empty($data['element_hide_desktop'])){
			$class_hide.= 'vb-desktop-hide ';
		}
		if(!empty($data['element_hide_tablet'])){
			$class_hide.= 'vb-tablet-hide ';
		}
		if(!empty($data['element_hide_mobile'])){
			$class_hide.= 'vb-mobile-hide ';
		}
		return $class_hide;
	}else{
		return  $display;
	}
}
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																Element Animation
 
*///////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if( ! function_exists( 'vb_element_animation' ) ) {
function vb_element_animation($data =false) {
	$attr='';
 	if(!empty( $data['element_animation'] ) ||!empty($data['element_animation_tablet']) || !empty($data['element_animation_mobile'])){
  		$attr.=' vb-aos="" ' ;
	}	
	return $attr;
} 
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																Element Items Class
 
*///////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if( ! function_exists( 'vb_element_items_class' ) ) {
function vb_element_items_class($data =false) {
	$attr='';
	$sticky= vb_empty($data,'sticky');
 	$sticky_container_class =vb_empty($sticky,'desktop')?' vb-sticky-container-desktop ':'';	
	$sticky_container_class.=vb_empty($sticky,'tablet')?' vb-sticky-container-tablet ':'';	
	$sticky_container_class.=vb_empty($sticky,'mobile')?' vb-sticky-container-mobile ':'';	
 
 	return $sticky_container_class;
} 
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																Module Start List cLASS
 
*///////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if( ! function_exists( 'vb_module_start_list_class' ) ) {
function vb_module_start_list_class($data=false){

  	$class=' ';
 	$column= vb_empty($data,'column',1);
 	if($column=='1'){
 		 $tablet='1_1';
		$mobile='1_1';
	}else{
 		 $tablet='1_2';
 		 $mobile='1_1';
	} 
	$tablet= vb_empty($data,'column_tablet',$tablet);
	$mobile= vb_empty($data,'column_mobile',$mobile);	
	
 	return ' vb_col_'.$column.' vb_tab_'.$tablet.' vb_mob_'.$mobile.' ';
	
}
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																 Element Icon
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_element_icon' ) ) {
function vb_element_icon( $data=false) { 
 	if(!empty($data['link']['url'])){ 
		echo '<a class="vb-icn-icon" '.wp_kses(vb_element_url(vb_empty($data,'link')),vb_kses()).' >';
		echo '<i class="'.esc_attr(vb_icon_return(vb_empty($data,'icon'))).'"></i>';
		echo '</a>';
	} else{
		echo '<div class="vb-icn-icon" >';
		echo '<i class="'.esc_attr(vb_icon_return(vb_empty($data,'icon'))).'" ></i>';
		echo '</div>';
	}

  }
}

 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																 Element Image
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_element_image' ) ) {
function vb_element_image( $data=false,$ratio='') {
	$img="img";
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
	$zoomove=vb_empty($data,'zoomove');
 	$lightbox_button=vb_empty($data,'lightbox_button');
	$link_to=vb_empty($data,'link_to');
	if($link_to=='media' || $zoomove=='show' || $lightbox_button==='show'){
		
		$lightbox=!empty($data['lightbox']) || $lightbox_button=='show'?'vb-image-lightbox':'';
  		$link_attr = ' class="'.esc_attr($lightbox).' " href="'.$image_full_src.'" ';
		
		
	}else{
		if(!empty($data['link']['url'])){
 		$link_attr =' href="'.$data['link']['url'].'" ';
		}
	} 


	$caption=vb_empty($data,'caption');
	$caption_text='';
	if($caption=='attachment'){
 		$caption_text = !empty($image_id)? wp_get_attachment_caption($image_id):'';
	} 
	$class='';
	if(!empty($caption_text)){
		$class='wp-caption ';
	}
	$class.='vb-img-'.vb_empty($data,'image_stretch','auto');
	$class.=$zoomove=='show'? ' vb-zoomove ':'';

	?>
    
     
     <figure class="vb-img-image <?php echo esc_attr($class);?>"> 
 
 
		<div class="vb-image-stretch">
			<?php
			if(!empty($link_attr)) echo '<a '.wp_kses($link_attr,vb_kses()).' >';
				 echo wp_kses("<{$img} src='{$image_src}' width='{$width}' height='{$height}' alt='{$alt}'  >",vb_kses());
            if(!empty($link_attr))echo '</a>'; 
			?>
		</div> 
         
 		  
		 <?php
 		 if(!empty($caption_text)){?>
			<figcaption class="wp-caption-text vb-txt-caption"><?php echo esc_html($caption_text);?></figcaption>
		<?php
   		}
		?>		 
 		  
  	</figure>
 	<?php
}
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																 Element Title
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_element_title' ) ) {
function vb_element_title( $data=false) {
	
	$html_tag = vb_empty($data,'html_tag','h3');

	echo '<'.wp_kses($html_tag,vb_kses()).' class="vb-tl-title">'; 
		
	if(!empty($data['link']['url'])){ 
		echo wp_kses('<a  '.vb_element_url(vb_empty($data,'link')).' >',vb_kses());
	} 
	if(isset($data['title'])){
		echo wp_kses($data['title'],vb_kses()); 
	}
			
	if(!empty($data['link']['url'])){ 
		echo '</a>';
	}  
		 
	echo '</'.wp_kses($html_tag,vb_kses()).'>';
 	
}
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																 Element Excerpt
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_element_excerpt' ) ) {
function vb_element_excerpt( $data=false) {
	$excerpt = vb_empty($data,'excerpt');
 	?>
 	<div class="vb-txt-excerpt"> <?php echo wp_kses($excerpt,vb_kses());?></div>
	<?php
 	
}
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																 Element Button
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_element_button' ) ) {
function vb_element_button( $data=false) {
	$button = vb_empty($data,'button');
	$button_icon = vb_empty($data,'button_icon');
  	?><a class="vb-btn-button <?php echo esc_attr(vb_icon_return($button_icon));?>" <?php echo wp_kses(vb_element_url($data),vb_kses());?>><?php echo esc_html($button);?></a><?php
 
 	
}
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																 Element Url
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_element_url' ) ) {
function vb_element_url( $data=array()) {
   	 	
	if(!empty($data['url'])){ 
		$target = !empty($data['is_external'])?' target="_blank" ':'';
		$nofollow = !empty($data['nofollow'])?' rel="nofollow" ':'';
		return ' href="'.esc_url($data['url']).'" '.wp_kses($target.$nofollow,vb_kses());
	}  
		return ''; 

}
}

 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																 Element Title
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_module_class' ) ) {
function vb_module_class( $data=false,$id='') {
		$class='';
	$default=!empty($id)?vb_element_default($id.'_layout'):'top';
	
	

 	$layout= vb_empty($data,'layout',$default);
 	$class= 'vb-module-'.$layout.'';
	$class.= !empty($data['layout_tablet'])? ' vb-module-'.$data['layout_tablet'].'-tab':'';
	$class.=!empty($data['layout_mobile'])? ' vb-module-'.$data['layout_mobile'].'-mob':'';

	return $class;
}
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																 Element Title
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_box_class' ) ) {
function vb_box_class( $data=[],$id='',$this_position='') {
	
	$default_box=!empty($id)?vb_element_default($id.'_box'):'';
 	$box= vb_empty($data,'box',$default_box);
 	 
	
	$class= $box =='boxed'? 'vb-boxed ':'';
	$class.= $box ==='boxed-content'? 'vb-boxed-content ':'';
	$class.= $box=='boxed-all' ? ' vb-boxed vb-boxed-all ':'';
  
	if(!empty($this_position)){
		$data['box_position']=$box;
		
		vb_background_shape($data,'box',$this_position);

	
	}else{
	
	return $class;
	}
}
}
if( ! function_exists( 'vb_item_box_class' ) ) {
function vb_item_box_class( $data=[],$id='') {
	
 	$default_item_box=!empty($id)?vb_element_default($id.'_item_box'):'';
 	$default_item_offset=!empty($id)?vb_element_default($id.'_item_offset'):'';
 	$default_item_details_offset=!empty($id)?vb_element_default($id.'_item_details_offset'):'';
 	$item_box= vb_empty($data,'item_box',$default_item_box);
 	$item_offset= vb_empty($data,'item_offset',$default_item_offset);
 	$item_details_offset= vb_empty($data,'item_details_offset',$default_item_details_offset);
 	$class='';
	if(in_array($item_box,['boxed','boxed-2','boxed-3','details-boxed','details-boxed-2'])){
		$class.= 'vb-item-'.$item_box;;
	}
	if(in_array($item_box,['boxed']) && in_array($item_offset,['start','center','end'])){
		$class.= ' vb-item-offset-'.$item_offset;;
	}
	if(in_array($item_box,['details-boxed-2']) && in_array($item_details_offset,['smart','large'])){
		$class.= ' vb-details-offset-'.$item_details_offset;;
	}
	 
	  
	  
	return $class;
}
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																 Element Title
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_details_row_start' ) ) {
function vb_details_row_start() {
	echo '<div class="vb-details-row">';	 

 }
}

if( ! function_exists( 'vb_details_row_end' ) ) {
function vb_details_row_end() {
	echo '</div>';	 

 }
}
 
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																 Element Title
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_icon_class' ) ) {
function vb_icon_class( $data=array(),$id='') {
	return vb_empty($data,'icon_box','none')=='boxed'? 'vb-icon-boxed':'';

 }
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																 Element Title
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_title_class' ) ) {
function vb_title_class( $data=array(),$id='') {
	return vb_empty($data,'title_box','none')=='boxed'? 'vb-title-boxed':'';

 }
}

 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																 Element Title
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_text_class' ) ) {
function vb_text_class( $data=array(),$id='') {
	return vb_empty($data,'text_box','none')=='boxed'? 'vb-text-boxed':'';

 }
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																 Element Title
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_button_class' ) ) {
function vb_button_class( $data=array(),$id='') {
	return vb_empty($data,'button_icon_position','before')=='after'? 'vb-button-icon-after':'';

 }
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
																		
																	Get Youtube id
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_get_youtube_id' ) ) {
function vb_get_youtube_id($url) {
    $pattern = '#^(?:https?://)?';    
    $pattern .= '(?:www\.)?';        
    $pattern .= '(?:';                
    $pattern .=   'youtu\.be/';      
    $pattern .=   '|youtube\.com';    
    $pattern .=   '(?:';              
    $pattern .=     '/embed/';       
    $pattern .=     '|/v/';            
    $pattern .=     '|/watch\?v=';    
    $pattern .=     '|/watch\?.+&v='; 
    $pattern .=   ')';                
    $pattern .= ')';                 
    $pattern .= '([\w-]{11})';        
    $pattern .= '(?:.+)?$#x';      
    preg_match($pattern, $url, $matches);
    return (isset($matches[1])) ? $matches[1] : false;
}
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
																		
																	Get Aparat id
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_get_aparat_id' ) ) {
function vb_get_aparat_id($url) {
    $pattern = '#^(?:https?://)?';   
    $pattern .= '(?:www\.)?';         
    $pattern .= '(?:';           
    $pattern .=   'aparat\.be/';    
    $pattern .=   '|aparat\.com';    
    $pattern .=   '(?:';      
    $pattern .=     '/embed/';     
    $pattern .=     '|/v/';        
    $pattern .=   ')';     
    $pattern .= ')';            
    $pattern .= '([\w-]+)';       
    $pattern .= '(?:.+)?$#x';     

    preg_match($pattern, $url, $matches);
    return (isset($matches[1])) ? $matches[1] : false;
}
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
																		
																	LightSlider
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_lightslider' ) ) {
function vb_lightslider($data=array(),$slider_options=false) {
 
  	$slider_options["slideMargin"] = 0;
	$slider_options['controls']= vb_isset($data,'arrows')?true:'';
	$slider_options['auto']=  vb_isset($data,'auto')?true:'';
	$slider_options['mode']= vb_isset($data,'effect','slide');
 	$slider_options['loop']=vb_isset($data,'loop')?true:'';	

	$slider_options['speed']=  intval(vb_empty($data,'speed',vb_element_default('slider_speed')));
	$slider_options['pause']= intval( vb_empty($data,'pause',vb_element_default('slider_pause')));
	if(is_rtl()){
		$slider_options['rtl']=true;
	}
 	?>
	<div class="vb-slider-options" ><?php echo wp_kses(json_encode($slider_options),vb_kses());?></div>
	
	<?php
  	 
} 
}
 
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
																		
																	Arrows Classes
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_arrows' ) ) {
 function vb_arrows($data=array()) {
	if(vb_empty($data,'arrows')){
	?> 
		<div class="vb-arrows-wrap"><a class="vb-arrow-prev"></a><a class="vb-arrow-next"></a></div> 	
    <?php 
	}
} 
}

 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
																		
																	Thumbnail Arrows Classes
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_thumbnail_arrows' ) ) {
 function vb_thumbnail_arrows($data=array()) {
	if(vb_empty($data,'thumbnail_arrows')){
	?> 
		<div class="vb-thumbnail-arrows-wrap"><a class="vb-thumbnail-arrow-prev"></a><a class="vb-thumbnail-arrow-next"></a></div> 	
    <?php 
	}
} 
}

 
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
																		
																	Pager Classes
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_slider_class' ) ) {
function vb_slider_class($data=array(),$carousel='') {
 	$slider_class = 'vb-slider';
 	$pager_class = '  ';
 	$arrows_class = '';
 	$thumbnail_arrows_class = '';
	
	if(vb_empty($data,'pager')){
		if( $carousel==='carousel'){
			$pager_class =  'vb-pager-carousel';
		}elseif(vb_empty($data,'pager_visibility',vb_element_default('pager_visibility')) || vb_empty($data,'pager_position',vb_element_default('pager_position'))){
			$pager_class =' vb-pager-'.vb_empty($data,'pager_visibility',vb_element_default('pager_visibility'));
			$pager_class.=' vb-pager-'.vb_empty($data,'pager_position',vb_element_default('pager_position'));
		} 
		
 	} 
	
	if(vb_empty($data,'arrows')){
		$arrows_class ='vb-arrows-'.vb_empty($data,'arrows_visibility',vb_element_default('arrows_visibility'));
   	} 
	if(vb_empty($data,'thumbnail_arrows')){
		$thumbnail_arrows_class ='vb-thumbnail-arrows-'.vb_empty($data,'thumbnail_arrows_visibility','hover');
   	} 
	 
 
	return $slider_class.' '.$pager_class.' '.$arrows_class.' '.$thumbnail_arrows_class ;
} 
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
																		
																	Get Label
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_get_label' ) ) {
function vb_get_label($data='',$id='',$label_type='label_type',$label_text='label_text',$default=''){
  	
	$text='';

	$translate_default=!empty($default)?vb_translate_default($default):'';
	
	$type=vb_empty($data,$label_type,vb_element_default($id.'_label_type'));
	$text=$type=='text'?vb_empty($data,$label_text,$translate_default):'';
  	return $text;
} 
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
																		
																	Get Label
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_icon_return' ) ) {
function vb_icon_return($icon='',$return=''){
	global $preview;
	$data_icon='';
	$data_weight='';

	if(is_array($icon)){
		$data_icon=!empty($icon['icon'])?$icon['icon']:'';
 		$data_weight=!empty($icon['weight'])?$icon['weight']:'';
		
 	}else{
		$data_icon=$icon;
		$data_weight='';
	}
   
 	$data_icon=vb_icon_old_fontfamily_replace($data_icon);
	vb_global_icon($data_icon);
	if(!empty($preview)){
	$data_icon = preg_replace('/^([^-]+)-[0-9]+-(.+)$/', '$1-$2', $data_icon);
	}
	if(!empty($return)){
		return $data_icon;
	}elseif(!empty($data_icon)){
		return " {$data_icon} {$data_weight} ";
	}else{
		return "";
	}
		
 	 
} 
}
if( ! function_exists( 'vb_icon_old_fontfamily_replace' ) ) {
function vb_icon_old_fontfamily_replace( $icon = '' ) {

	if( ! is_string( $icon ) || $icon === '' ) {
			return $icon;
	}

	foreach( vb_icon_old_fonts() as $old => $new ) {
	if( strpos( $icon, $old ) === 0 ) {
		$icon = $new . substr( $icon, strlen( $old ) );
		$icon = preg_replace( '/^\d+-/', '', $icon );
		return $icon;
	}
	}
	return $icon;
}
}


 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
																		
																	Get Label
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_get_icon' ) ) {
function vb_get_icon($data='',$id='',$icon_type='icon_type',$id_icon='icon',$default=''){
  	
	$icon='';
	$icon_default=!empty($default)?vb_element_default($default):'';
	
	$type=vb_empty($data,$icon_type,vb_element_default($id.'_'.$icon_type));
    $icon=$type==='icon'?vb_empty($data,$id_icon,$icon_default):'';
 
  	return vb_icon_return($icon);
} 
}

 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
																		
																	Get Label
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_background_shape' ) ) {
function vb_background_shape($data='',$id='',$this_position='',$default=''){
	$element_default=vb_element_default($default.'_background_shape');
	
 	$shape=!empty($data[$id.'_background_shape']['shape'])?$data[$id.'_background_shape']['shape']:$element_default;
  	if(empty($shape)){
		return '';
	}
  	$position =vb_empty($data,$id.'_position');
	$is_shape=true;
	if(!empty($this_position)){
		$is_shape=false;
 		if(is_array($this_position)){
			if(in_array($position,$this_position)){
				$is_shape=true;
			}else{
				$is_shape=false;
			}
		}else{
			if($position===$this_position){
				$is_shape=true;
			}else{
				$is_shape=false;
			}
		}
	}
	if(!empty($is_shape)){
		echo "<div class='vb-background-shape-{$shape}'></div>";
	}
	 
  
} 
}
 
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
																		
																	Remove Array
																		
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if ( ! function_exists( 'vb_remove_array' ) ) {
function vb_remove_array( $object_options = [], $remove_options = [] ) {
		$new_options = $object_options;

		if ( ! empty( $new_options ) && ! empty( $remove_options ) ) {
			foreach ( $remove_options as $main_key => $sub_keys ) {

 				if ( isset( $new_options[ $main_key ] ) && is_array( $new_options[ $main_key ] ) && is_array( $sub_keys ) ) {
					foreach ( $sub_keys as $sub_key ) {
						unset(
							$new_options[ $main_key ][ $sub_key ],
							$new_options[ $main_key ][ $sub_key . '_tablet' ],
							$new_options[ $main_key ][ $sub_key . '_mobile' ]
						);
					}
				}
 				elseif ( is_string( $sub_keys ) && isset( $new_options[ $sub_keys ] ) ) {
					unset(
						$new_options[ $sub_keys ],
						$new_options[ $sub_keys . '_tablet' ],
						$new_options[ $sub_keys . '_mobile' ]
					);
				}
			}
		}

		return $new_options;
}
}

 