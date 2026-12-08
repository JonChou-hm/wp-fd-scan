<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Blog Navigation Previous
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_blog_navigation_previous' ) ) {
function vb_blog_navigation_previous($data=array(),$preview='' ) {
	
	$label_type=vb_empty($data,'label_type');
	$previous_label=vb_empty($data,'previous_label',vb_translate_default('previous'));
 	$previous_icon=vb_empty($data,'previous_icon',vb_element_default('navigation_previous_icon'));
 	$arrows_type=vb_empty($data,'arrows_type');
	$post_title=vb_empty($data,'post_title');	
	$html_tag = vb_empty($data,'post_title_tag','h4');
	
	if(!empty($preview)){
		$previous_link='#';	
	}else{
		ob_start();
		previous_post_link();
		$previous_link = ob_get_clean();	
	}
	if(!empty($previous_link)){
	
  	?>

	<div class="vb-item vb-aw  vb-module-start <?php echo esc_attr(vb_item_box_class($data,'blog'));?>>">
		<div class="vb-post-icon ">
			<?php 
            if($arrows_type==='icon'){ 
                vb_element_icon(array('icon'=>$previous_icon,'link'=>array('url'=>$previous_link)));
            }
            ?> 
            <div class="vb-details">
                <?php 
                if( $label_type==='show'){
                    echo '<div class="vb-txt-excerpt">'.esc_html($previous_label).'</div>';
                }
                if( $post_title==='show'){
                    echo '<'.wp_kses($html_tag,vb_kses()).' class="vb-tl-title">'; 
					
 					if(!empty($preview)){
						echo '<a href="#">';
						esc_html_e( 'Lorem ipsum dolor sit amet, consectetur adipiscing elit', 'visual-builder' );
						echo '</a>';
					}else{
						previous_post_link('%link');
					}
					
					echo '</'.wp_kses($html_tag,vb_kses()).'>';
                } 
                ?>
            </div>
		</div>	
	</div>
   <?php
	}
}
}

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Blog Navigation next
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_blog_navigation_next' ) ) {
function vb_blog_navigation_next($data=array(),$preview='' ) {
	
	$label_type=vb_empty($data,'label_type');
	$next_label=vb_empty($data,'next_label',vb_translate_default('next'));
 	$next_icon=vb_empty($data,'next_icon',vb_element_default('navigation_next_icon'));
 	$arrows_type=vb_empty($data,'arrows_type');
	$post_title=vb_empty($data,'post_title');	
	$html_tag = vb_empty($data,'post_title_tag','h4');
	
	if(!empty($preview)){
		$next_link='#';	
	}else{
		ob_start();
		next_post_link();
		$next_link = ob_get_clean();	
	}
	
	if(!empty($next_link)){
  	?>

	<div class="vb-item vb-aw  vb-module-end <?php echo esc_attr(vb_item_box_class($data,'blog'));?>">
		<div class="vb-post-icon ">
			<?php 
            if($arrows_type==='icon'){ 
                vb_element_icon(array('icon'=>$next_icon,'link'=>array('url'=>$next_link)));
            }
            ?> 
            <div class="vb-details">
                <?php 
                if( $label_type==='show'){
                    echo '<div class="vb-txt-excerpt">'.esc_html($next_label).'</div>';
                }
                if( $post_title==='show'){
                    echo '<'.wp_kses($html_tag,vb_kses()).' class="vb-tl-title">'; 
					
 					if(!empty($preview)){
						echo '<a href="#">';
						esc_html_e( 'Lorem ipsum dolor sit amet, consectetur adipiscing elit', 'visual-builder' );
						echo '</a>';
					}else{
						next_post_link('%link');
					}
					
					echo '</'.wp_kses($html_tag,vb_kses()).'>';
                } 
                ?>
            </div>
		</div>	
	</div>
   <?php
	}
}
}