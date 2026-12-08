<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																Woocommerce Temeplate Single Rating
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_woocommerce_template_single_rating_preview' ) ) {
function vb_woocommerce_template_single_rating_preview($data=[]) {
if ( function_exists( "is_woocommerce" ) ) {
	$label=vb_get_label($data,'single_product_rating','label_type','label_text','rating');
	$rating_layout = vb_empty($data,'rating_layout',vb_element_default('single_product_rating_layout'));
 	$single_review = vb_empty($data,'customer_review',vb_translate_default('customer_review'));
	$multiple_reviews = vb_empty($data,'customer_reviews',vb_translate_default('customer_reviews'));
	?>
    <div class="vb-rating-wrap">
    	<?php
			if(!empty($label)){
			echo '<span class="vb-txt-label  ">'.esc_html($label).'</span>';
			
		}?>
	<div class="vb-product-rating">
		<?php
		if($rating_layout=='layout_1' || $rating_layout=='layout_3'){
			echo '<div class="vb-rating">'; 
			echo wp_kses(wc_get_rating_html( 3, 1 ),vb_kses()); 
			echo '</div>'; 
		}elseif($rating_layout=='layout_2' || $rating_layout=='layout_4'){
			echo '<div class="vb-rating vb-rating-single">';
					echo '<div class="star-rating"></div>';
  			echo '</div>'; 
			echo '<span class="vb-txt-rating">'.vb_number_replace(3.1).'</span>';
		}
		if($rating_layout=='layout_1' || $rating_layout=='layout_2'){
			if (strpos($multiple_reviews, '%s') !== false) {
				$customer=sprintf($multiple_reviews,3 );
			}else{
				$customer= $multiple_reviews ;
			}
		 
			echo '<a href="#reviews" class="vb-tl-rating" rel="nofollow">' . wp_kses(vb_number_replace($customer),vb_kses()) . '</a>';
		}
		?>
	</div>
	</div>
	
<?php
}
}
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
													  Woocommerce Temeplate Single Rating
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_woocommerce_template_single_rating' ) ) {
function vb_woocommerce_template_single_rating($data=array()) {
if ( function_exists( "is_woocommerce" ) ) {
 
	if ( ! wc_review_ratings_enabled() ) {
		return;
	}
	global $product;
	
	$rating_count = $product->get_rating_count();
	$review_count = $product->get_review_count();
 	$average = $product->get_average_rating();
	$label=vb_get_label($data,'single_product_rating','label_type','label_text','rating');
	$rating_layout = vb_empty($data,'rating_layout',vb_element_default('single_product_rating_layout'));
	$single_review = vb_empty($data,'customer_review',vb_translate_default('customer_review'));
	$multiple_reviews = vb_empty($data,'customer_reviews',vb_translate_default('customer_reviews'));
	$rating_layout = vb_empty($data,'rating_layout','layout_1');
	
	?>
    <div class="vb-rating-wrap">
    	<?php
			if(!empty($label)){
			echo '<span class="vb-txt-label  ">'.esc_html($label).'</span>';
		}?>
    
		<div class="vb-product-rating">
			<?php 
			if($rating_layout=='layout_1' || $rating_layout=='layout_3'){
				echo '<div class="vb-rating">';
	
				if(!empty($average)){
					echo wp_kses(wc_get_rating_html( $average, $rating_count ),vb_kses());
				}else{
					echo  '<div class="star-rating"><span> <strong class="rating"></strong> </span></div>';
				}
				echo '</div>'; 
			}elseif($rating_layout=='layout_2' || $rating_layout=='layout_4'){
				echo '<div class="vb-rating vb-rating-single">';
					echo '<div class="star-rating"></div>';
  				echo '</div>'; 
				if(isset($average)){
					$average = floor($average * 10) / 10;
					echo '<span class="vb-txt-rating">'.number_format($average, 1).'</span>';
				}
			}
			if($rating_layout=='layout_1' || $rating_layout=='layout_2'){
			if ( comments_open() ) : 
					 
				if($review_count > 1){
					if (strpos($multiple_reviews, '%s') !== false) {
						$customer=sprintf($multiple_reviews,$review_count );
					}else{
						$customer= $multiple_reviews ;
					}
				}else{
					if (strpos($single_review, '%s') !== false) {
						$customer=sprintf($single_review,$review_count );
					}else{
						$customer= $single_review ;
					}
				}
				
				echo '<a href="#reviews" class="vb-tl-rating" rel="nofollow">' . wp_kses(vb_number_replace($customer),vb_kses()). '</a>';
			endif;
			}
			
			?>
		</div>
		</div>
	
	<?php  

}
}
}

