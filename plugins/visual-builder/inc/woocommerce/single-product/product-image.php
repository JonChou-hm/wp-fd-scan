<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																Woocommerce Show Product Images
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 if( ! function_exists( 'vb_woocommerce_show_product_images' ) ) {
function vb_woocommerce_show_product_images($data=array(),$preview='') {
if ( function_exists( "is_woocommerce" ) ) {
 
	$layout=vb_empty($data,'layout',vb_element_default('single_product_image_layout'));
  	$classes='';
	
 	$data['arrows_visibility']=vb_empty($data,'arrows_visibility',vb_element_default('single_product_image_arrows_visibility'));
 	$data['thumbnail_arrows_visibility']=vb_empty($data,'thumbnail_arrows_visibility',vb_element_default('single_product_thumbnail_arrows_visibility'));
 	 
	$classes = array(
		'vb-image-slider',
		'vb-item-wrapper',
		'vb-slider-one',
		'vb-slider-'.vb_empty($data,'image_stretch',vb_element_default('single_product_image_stretch')),
 		vb_slider_class($data),
   	 
 	); 
 	if($layout==='vertical-start' || $layout==='vertical-end' ){
		$classes[]='vb-slider-'.$layout;
	}
	$gallery_image='';
 	if(!empty($preview)){
		if(vb_empty($data,'image')){
			$images = vb_empty($data,'image');  
			$thumbnail_image  = reset($images);
			$gallery_image = count($images) >1 ? $images:'';
		}else{
			$thumbnail_image=vb_empty($data,'fallback_image',vb_element_default('single_product_image_fallback_image') );
			$gallery_image=array();
			
		}
 
	}else{
		global $product;
 		$thumbnail_image =has_post_thumbnail()?get_post_thumbnail_id():vb_empty($data,'fallback_image',vb_element_default('single_product_image_fallback_image'));
  		$gallery_image = !empty($product)?$product->get_gallery_image_ids():array();
		$gallery_image = array_merge( array( $thumbnail_image ), $gallery_image );

  	}
	if(!empty($gallery_image) && count($gallery_image) >1){
	?>
  	<div class="<?php echo  esc_attr(join( ' ', $classes ));?>">	
		<?php  vb_single_product_image_button('outside-top',$data,$preview);?>
		<?php  vb_single_product_image_button('outside-center',$data,$preview);?>
		<div class="vb-slider-content">
        <div class="vb-item-list">
			<?php
            if(!empty($gallery_image)){
            foreach($gallery_image as $value){
                
            ?>
                <div class="vb-item vb-aw">
                <div class="vb-post-gallery">
                
                    <?php 
                     $image['image']=$value;
                     $image['image_size']=vb_empty($data,'image_size',vb_element_default('single_product_image_size'));
                      $image['link_to']=vb_empty($data,'link_to');
                     $image['lightbox']=vb_empty($data,'lightbox');
                     $image['caption']=vb_empty($data,'caption');
 					$image['image_stretch'] = vb_empty($data,'image_stretch',vb_element_default('single_product_image_stretch'));
					$image['lightbox_button'] = vb_empty($data,'lightbox_button','show');
  					$image['zoomove']=vb_empty($data,'zoomove','show');
                     if(!empty($image['image'])) vb_element_image($image,true);?>
                     
                </div>	
                </div>	
          
            <?php  
            }
            }?>
            
    	</div>	
        			
                    
        <?php 	global $post_data;
				$post_data = $data; 
		?>
       	<div class="vb-slider-container"> 
        <?php vb_product_badge('image','single_',$preview);?>
        <?php vb_single_product_image_button('inside-top',$data,$preview);?>
        <?php vb_single_product_image_button('inside-center',$data,$preview);?>
		<?php vb_single_product_image_button('inside-bottom',$data,$preview);?>
		<?php vb_single_product_image_button('inside-bottom-center',$data,$preview);?>
         </div>
        <?php vb_arrows($data);?>
         <?php 
		if($layout!=='normal'){
		vb_thumbnail_arrows($data);
		}?>
 
         
        <?php
   		$layout=vb_empty($data,'layout',vb_element_default('single_product_image_layout'));
        $thumbItem = vb_empty($data,'thumbnail_item', vb_element_default('single_product_thumbnail_item'));
        $thumbItem_tablet = vb_empty($data,'thumbnail_item_tablet',  vb_grid_responsive($thumbItem,'tablet','gallery') );
        $thumbItem_mobile = vb_empty($data,'thumbnail_item_mobile',  vb_grid_responsive($thumbItem,'mobile','gallery') );
		
 
		
		
 		$slider_options = array();
         if($layout == 'horizontal') {
            $slider_options['gallery']= true;
            $slider_options['gallery_thumb']= true;
			$slider_options['pager']=   true ;
			$slider_options['thumbItem']= $thumbItem;
          }elseif($layout == 'vertical-start' || $layout == 'vertical-end') {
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
  		$slider_options['image_stretch']=vb_empty($data,'image_stretch',vb_element_default('single_product_image_stretch'));
 		$data['effect']=vb_isset($data,'effect',vb_element_default('single_product_image_effect'));
	    vb_lightslider($data,$slider_options);
 		?>
    	</div>
		<?php  vb_single_product_image_button('outside-bottom-center',$data,$preview);?>
	</div>	
	<?php
	}else{?>
 
        <div class="vb-image-wrap">
        <?php
 		$image['image']=$thumbnail_image;
		$image['image_size']=vb_empty($data,'image_size',vb_element_default('single_product_image_size'));
		$image['zoomove']=vb_empty($data,'zoomove',vb_element_default('single_product_zoomove'));
		$image['image_stretch'] = vb_empty($data,'image_stretch',vb_element_default('single_product_image_stretch'));
		$image['lightbox_button'] = vb_empty($data,'lightbox_button',vb_element_default('single_product_lightbox_button'));
 		vb_element_image($image,true);
 

		?>		

        <?php  vb_product_badge('image','single_',$preview);?>
        <?php  vb_single_product_image_button('inside-bottom',$data,$preview);?>
        
		</div>
		
	<?php
 
	}
   
}
}
}
 if( ! function_exists( 'vb_single_product_image_button' ) ) {
function vb_single_product_image_button($position='inside-botton',$data=array(),$preview='') {
 	if(vb_empty($data,'button_position',vb_element_default('single_product_image_button_position'))==$position){
	 global $post;
	echo '<div class="vb-product-button-'.esc_attr($position).'">';
	
     	$lightbox_default= vb_element_default('single_product_lightbox_button');
		$lightbox_icon=vb_empty($data,'lightbox_button_icon',vb_element_default('single_product_lightbox_button_icon'));
 		if(vb_empty($data,'lightbox_button',$lightbox_default)=='show'){ 
   			echo '<div class="vb-btn-lightbox vb-btn-icon '.esc_attr(vb_icon_return($lightbox_icon)).'"></div>';
		} 
		
     	$addwish_default=vb_element_default('single_product_addwish');
		$addwish_icon=vb_icon_return(vb_empty($data,'addwish_icon',vb_element_default('product_addwish_icon')));
		$addedwish_icon=vb_icon_return(vb_empty($data,'addedwish_icon',vb_element_default('product_addedwish_icon')));
     	if(vb_empty($data,'addwish',$addwish_default)=='show'){ 
  
			$add_class=$addwish_icon;
			if(vb_is_product_in_wishlist()){
					$add_class = $addedwish_icon;	
			}
			
			echo '<div  class="vb-btn-addwish vb-btn-icon '.esc_attr($add_class).'" data-add-icon="'.esc_attr($addwish_icon).'"  data-added-icon="'.esc_attr($addedwish_icon).'">';
			echo do_shortcode( "[yith_wcwl_add_to_wishlist]" );
			echo '</div>';
		}


     	$addcompare_default=vb_element_default('single_product_addcompare');
		$addcompare_icon=vb_icon_return(vb_empty($data,'addcompare_icon',vb_element_default('product_addcompare_icon')));
     	if(vb_empty($data,'addcompare',$addcompare_default)=='show'){ 
			$home = get_home_url();
    			echo '<a class="vb-btn-addcompare vb-btn-icon '.esc_attr($addcompare_icon).' compare button"   href="'.esc_url($home.'?action=yith-woocompare-add-product&id='.$post->ID).'"  data-product_id="'.esc_attr($post->ID).'" rel="nofollow">';
			echo '<span>'.vb_translate_default('compare').'</span>';
			echo '</a>';
		}

     	$share_default=vb_element_default('single_product_share');
		$share_icon=vb_icon_return(vb_empty($data,'share_icon',vb_element_default('single_product_share_icon','share_icon')));
     	if(vb_empty($data,'share',$share_default)=='show'){ 
 			echo '<div class="vb-btn-share vb-btn-icon  vb-sub-popup '.esc_attr($share_icon).'" vb-sub-class="vb-popup-share">';
			
			$share_data=[
				'label_text'		=>vb_empty($data,'share_label_text'),
				'icon_type'			=>vb_empty($data,'share_icon_type'),
				'icon'				=>vb_empty($data,'share_icon'),
 				'share_list'		=>vb_empty($data,'share_list'),
 				'share_buttons'		=>vb_empty($data,'share_buttons'),
 				'view'				=>vb_empty($data,'share_view'),
 				'target_url'		=>vb_empty($data,'share_target_url'),
 				'custom_url'		=>vb_empty($data,'share_custom_url'),
 				'custom_title'		=>vb_empty($data,'share_custom_title'),
				'share_style'		=>vb_empty($data,'share_style'),
 				    
			];
			
			
			vb_share_buttons_popup($share_data);
			echo '</div>';
		}
	
    echo '</div>';
	
 	}
	
}

 }