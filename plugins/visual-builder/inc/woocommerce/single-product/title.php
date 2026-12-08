<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
														Woocommerce Template Single Title Preview
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////S
if( ! function_exists( 'vb_woocommerce_template_single_title_preview' ) ) {
function vb_woocommerce_template_single_title_preview($data=array()) {
if ( function_exists( "is_woocommerce" ) ) {
	$title_link = vb_empty($data,'title_link');
 	if($title_link=='permalink'){
		$data['link']['url']='#';
	}
 	 
	$html_tag=vb_empty($data,'html_tag','h1');		
 	?>
      
	<div class="vb-title-wrap  <?php echo esc_attr(vb_title_class($data));?>">
		<?php 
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
        echo '<span class="vb-txt-fake">'.vb_translate_default('fake').'</span>';
 
        echo '</'.wp_kses($html_tag,vb_kses()).'>';
        ?>
    </div>
    <?php
}
}
}
 
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																 Woocommerce Template Single Title 
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 if( ! function_exists( 'vb_woocommerce_template_single_title' ) ) {
function vb_woocommerce_template_single_title($data=array()) {
if ( function_exists( "is_woocommerce" ) ) {
	$title_link = vb_empty($data,'title_link');
 
	$data['title']=get_the_title();
	if($title_link=='permalink'){
		$data['link']['url']=get_permalink();
	}
	$data['html_tag']=vb_empty($data,'html_tag','h1');		
	$html_tag = vb_empty($data,'html_tag','h1');

	if(!empty($data['title'])){
	?>
	<div class="vb-title-wrap   <?php echo esc_attr(vb_title_class($data));?>">
  
		<?php 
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
       	if(vb_meta('is_fake')){    
     	  echo '<span class="vb-txt-fake">'.vb_translate_default('fake').'</span>';
		}
        echo '</'.wp_kses($html_tag,vb_kses()).'>';
        ?>
        
    </div>
    <?php
	}
}
}
}

