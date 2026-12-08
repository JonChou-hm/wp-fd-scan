<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
 
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Product List
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
***************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_product_list' ) ) {
function vb_product_list(){
if ( function_exists( "is_woocommerce" ) ) {
	global $post_data;
	$count=0;
 	$layout=vb_empty($post_data,'layout','top');
	$query = vb_query($post_data);
	$row= vb_empty($post_data,'row');
 
  	if( $query->have_posts() ) : 
	while ( $query->have_posts() ) : $query->the_post(); 
	 $count++;
		if(($row==='2' || $row==='3') && $count==1){
			echo'<div class="vb-item">';
 		}
		vb_product_module();
		if(($row==='2' && $count==2 ) || ($row==='3' && $count==3)){
			echo'</div>';
			$count=0;
  		}
	endwhile; 
	endif; 
	if(($row==='2' && $count==1 ) || ($row==='3' && ($count==1 || $count==2))){
			echo'</div>';
			$count=0;
	}
 }
}
}
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	 Product Class
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
***************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_product_class' ) ) {
function vb_product_class($data=array()){
if ( function_exists( "is_woocommerce" ) ) {
	
	$button_position = vb_empty($data,'button_position',vb_element_default('product_button_position'));
	$stock_position = vb_empty($data,'stock_position',vb_element_default('product_stock_position'));

  
	$classes = array(
 		'vb-product',
  //		'vb-product-button-'.$button_position,
  //		'vb-stock-'.$stock_position,
  	);
	 
	
	return join( ' ', $classes );
}
}
}
 
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

 															 	Product Title
																		
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////

if( ! function_exists( 'vb_product_title' ) ) {
function vb_product_title() {
if ( function_exists( "is_woocommerce" ) ) {
	
	
	global $post_data;
	$post_title=vb_empty($post_data,'post_title','show');
 	if($post_title=='show'){
	
	
		$post_title = vb_empty($post_data,'post_title','show');    
		$limit = vb_empty($post_data,'post_title_length');    
		$html_tag = vb_empty($post_data,'post_title_tag','h3');    
		$the_title = wp_strip_all_tags(get_the_title());
		if ( !empty($limit) && strlen($the_title) > $limit){
			$content= mb_substr($the_title, 0,$limit).'...';
				 
		} else {
			$content= $the_title;
			$dots='';
		}
	echo '<div class="vb-title-wrap">';
		 
		 echo wp_kses('<'.$html_tag.'  class="vb-tl-title"><a href="'.get_permalink().'">'.esc_html($content).'</a></'.$html_tag.'>',vb_kses());
		 	vb_product_rating('title');

	echo '</div>';
	}
	
}
}
}

 
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																Product Price
																		
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_product_price' ) ) {
function vb_product_price() {
if ( function_exists( "is_woocommerce" ) ) {
	global $post_data,$product;
  	ob_start();
	vb_product_button('before-price');		
 	vb_product_rating('before-price');
	vb_product_badge_price('before-price');
 	$price=vb_empty($post_data,'price','show');
 	$layout=vb_empty($post_data,'price_currency_layout',vb_element_default('product_price_currency_layout'));
 	$symbol=vb_empty($post_data,'price_currency_symbol',vb_element_default('product_price_currency_symbol'));
	$sale_position =vb_empty($post_data,'sale_position',vb_element_default('product_sale_position'));

 	if($price==='show'){	
		$price_html=vb_get_price($product->get_price_html(true),$layout,$symbol);
		if($sale_position=='price'){
		$price_html =vb_price_sale($price_html);
		}
   		echo wp_kses($price_html,vb_kses());
  	}
 
  	vb_product_rating('after-price');
	$ob_price = ob_get_clean();
	if(!empty($ob_price)){
  	echo '<div class="vb-price-wrap">';
   		echo wp_kses($ob_price,vb_kses());
	echo '</div>';
	}
}
}
}   

 
  
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																Product Get Price
																		
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_get_price' ) ) {
function vb_get_price($price='',$layout='',$symbol='') {
if ( function_exists( "is_woocommerce" ) ) {
	
	
	$price_html='';
 	if(!empty($price)){
	 	if(has_filter('vb_get_price_html')){
 			$price_html.= apply_filters( 'vb_get_price_html',$price);
		  }else{
		 	$price_html.='<div class="vb-price ">';
		 	$price_html.=vb_number_replace($price);  
			$price_html.='</div>';	
		}
	}
 	$layout=$layout=='layout_2'?'':$layout;
 	$symbol=$symbol=='symbol_1'?'':$symbol;
	
	
	 
	if(strpos($price_html, 'layout_1') !== false){
		$price_html =str_replace('layout_1', "{$layout}", $price_html);

	}elseif(strpos($price_html, 'layout_3') !== false){
		$price_html =str_replace('layout_3', "{$layout}", $price_html);

	}elseif(strpos($price_html, 'layout_4') !== false){
		$price_html =str_replace('layout_4', "{$layout}", $price_html);

	}elseif(strpos($price_html, 'layout_5') !== false){
		$price_html =str_replace('layout_5', "{$layout}", $price_html);

	}elseif(strpos($price_html, 'layout_6') !== false){
		$price_html =str_replace('layout_6', "{$layout}", $price_html);

	}else{
		$price_html =str_replace('vb-price', "vb-price {$layout}", $price_html);
		
	}
 
 	if(strpos($price_html, 'symbol_2') !== false){
		$price_html =str_replace('symbol_2', "{$symbol}", $price_html);
 
	}else{
		$price_html =str_replace('vb-price', "vb-price {$symbol}", $price_html);
 	} 
	
 	
 	return $price_html;


}
}
}
if( ! function_exists( 'vb_price_sale' ) ) {
function vb_price_sale($price_html,$layout='') {
	global $product,$post_data;
	
	$sale_details_layout =vb_empty($post_data,'sale_details_layout',vb_element_default('product_sale_details_layout'));

 	if(!empty($product)){
 		 if ( ( $product->is_type( 'simple' ) || $product->is_type( 'variation' ) ) 
         && $product->is_on_sale() 
         && $product->get_regular_price() 
         && $product->get_sale_price() ) {

        $regular = (float) $product->get_regular_price();
        $sale    = (float) $product->get_sale_price();

        if ( $regular > 0 && $regular > $sale ) {
            $percent = round( 100 - ( $sale / $regular * 100 ) );
            $discount_text = '<div class="vb-product-badge-price"><div class="vb-txt-product-sale '.$sale_details_layout.'"> ' . $percent . '%</div></div>';
              $price_html = preg_replace( '/(<del[^>]*>)(.*?)(<\/del>)/i', '$1' . $discount_text . '$2$3', $price_html, 1 );        }
     }
	 
 
	}
	return  $price_html;
	 
}
}
 
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																Product Excerpt
																		
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////

if( ! function_exists( 'vb_product_excerpt' ) ) {
function vb_product_excerpt() {
if ( function_exists( "is_woocommerce" ) ) {
	
	
	global $post,$post_data;
  	$excerpt=vb_empty($post_data,'excerpt','hide');
 	if($excerpt==='show'){
		
		
		$excerpt = vb_empty($post_data,'excerpt','hide'); 
		$limit = vb_empty($post_data,'excerpt_length');
		$visualbuilder= get_post_meta(get_the_ID(), 'visualbuilder', true);
		$get_the_excerpt = apply_filters( 'woocommerce_short_description', $post->post_excerpt );
		
		if (!empty($visualbuilder[0])){
			$get_the_excerpt= !empty($post->post_excerpt)?$post->post_excerpt:'';
		}  
		
		if(!is_array($get_the_excerpt)&& !empty( $get_the_excerpt)){
		 
				
			$the_excerpt =  wp_strip_all_tags($get_the_excerpt);
			if ( !empty($limit) && strlen($the_excerpt) > $limit){
				 $content= mb_substr( wp_strip_all_tags($get_the_excerpt), 0,$limit).'...';
					 
			}else{
				$content= $get_the_excerpt;
			}
			if(!empty($content)){?>
				<div class="vb-txt-excerpt"><?php echo wp_kses($content,vb_kses());?></div>
				<?php 
				}
				
		}
	
	
	}
	
	
}
}
}
 
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																Product Countdown
																		
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////

if( ! function_exists( 'vb_product_countdown' ) ) {
function vb_product_countdown($layout='top',$position='details') {
if ( function_exists( "is_woocommerce" ) ) {


	global $post,$post_data,$product;
	$countdown= vb_empty($post_data,'countdown','hide');
   	$countdown_position =vb_empty($post_data,'countdown_position',vb_element_default('product_countdown_position'));
	
	$post_data['label_type']='none';
  	if($countdown==='show' && ($layout==='top' && $countdown_position==$position || $layout=='start'|| $layout=='end' )){
		
 		vb_countdown($post_data,'');
      }
	
}
}
}
if( ! function_exists( 'vb_countdown' ) ) {
function vb_countdown($data='',$single='',$preview='') {
if ( function_exists( "is_woocommerce" ) ) {
	global $post,$product;
	
		$label=vb_get_label($data,'single_product_countdown','label_type','label_text','specialsale');
 		$layout=vb_empty($data,'countdown_layout',vb_element_default($single.'product_countdown_layout','product_countdown_layout'));
 		$align=vb_empty($data,'countdown_align');
		 
		
		$coutndown='';
		if(!empty($preview)){
			$coutndown = current_time( 'timestamp' ) + wp_rand(20 * DAY_IN_SECONDS,30 * DAY_IN_SECONDS);
		}else{
		if ( $product->is_type( 'variable' ) ) {
				$variation_dates = array();
	
				$variations = $product->get_available_variations();
	
				 foreach ( $variations as $variation ) {
					$sale_from = get_post_meta( $variation['variation_id'], '_sale_price_dates_from', true );
					$sale_to = get_post_meta( $variation['variation_id'], '_sale_price_dates_to', true );
					  if ( !empty( $sale_from ) && !empty( $sale_to ) ) {
						$variation_dates[] = array(
							'sale_from' => $sale_from,
							'sale_to' => $sale_to
						);
					}
				}
				$latest_end_date = '';
				foreach ( $variation_dates as $date ) {
					if ( $date['sale_to'] > $latest_end_date ) {
						$latest_end_date = $date['sale_to'];
					}
				}
	
				 if ( !empty( $latest_end_date ) ) {
					$coutndown=$latest_end_date;
 					 if( function_exists( 'developer_admin_enqueue' ) ) {
						$coutndown = current_time( 'timestamp' ) + wp_rand(20 * DAY_IN_SECONDS,30 * DAY_IN_SECONDS);
 					}
 					 
					restore_previous_locale();

				}
			} else {
				$sales_price_to = get_post_meta( $product->get_id(), '_sale_price_dates_to', true );
				$sales_price_from = get_post_meta( $product->get_id(), '_sale_price_dates_from', true );
				$diff = 0;
	
				if ( !empty( $sales_price_from ) ) {
					$diff = current_time( 'timestamp' ) - 12600 - $sales_price_from;
				}
	
				if ( !empty( $sales_price_to ) && ( $diff >= 0 ) ) {
					$coutndown=$sales_price_to;		
			 		if( function_exists( 'developer_admin_enqueue' ) ) {
						$coutndown = current_time( 'timestamp' ) + wp_rand(20 * DAY_IN_SECONDS,30 * DAY_IN_SECONDS);
 					}
  
							
					restore_previous_locale();

				}
			
			
			}
		}
		if(!empty($coutndown)){
			$attr=' data-days="' . vb_translate_default( 'days' ) . '" 
				  	data-hours="' . vb_translate_default( 'hours' ) . '"
					data-minutes="' . vb_translate_default( 'mins' ) . '" 
					data-seconds="' . vb_translate_default( 'secs' ) . '"
					data-date="' . esc_attr( date( "Y-m-d", $coutndown ) ) . '"';
					 
 	 
			echo  '<div class="vb-countdown vb-'.esc_attr($layout).'" >';
				$icon='';
				if($layout=='layout_11' || $layout=='layout_17'){
					$icon='vbicon-timer-1';
				}
				if(!empty($label)){
					echo '<span class="vb-txt-label">'.esc_html($label).'</span>';
				}	
			
				echo  '<div class="vb-countdown-list  '.esc_attr($icon).'" '.wp_kses($attr,vb_kses()).'></div>';		
				 
			echo '</div>';
 		}
	
			
	
}
}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Product Rating
 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_product_rating' ) ) {
function vb_product_rating($position='details') {
if ( function_exists( "is_woocommerce" ) ) {
	
	
  	global $product,$post_data;
	$rating=vb_empty($post_data,'rating','hide');
	$rating_position =vb_empty($post_data,'rating_position',vb_element_default('product_rating_position'));
 	if($rating==='show' && $rating_position==$position){
 		
 		$rating_count = $product->get_rating_count();
		$review_count = $product->get_review_count();
		$average = $product->get_average_rating();
		$rating_layout = vb_empty($post_data,'rating_layout',vb_element_default('product_rating_layout'));
		$single_review = vb_translate_default('customer_review');
		$multiple_reviews = vb_translate_default('customer_reviews');		
		?>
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
				
				echo '<a href="#reviews" class="vb-tl-rating " rel="nofollow">' . wp_kses(vb_number_replace($customer),vb_kses()). '</a>';
			endif;
			}
			?>
		</div>
 
		 <?php
	
	
	}
	 
} 
} 
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Product Rating
 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_product_meta' ) ) {
function vb_product_meta(){ 
if ( function_exists( "is_woocommerce" )  ) {
	
	
 	global $post_data;
	$post_meta = vb_empty($post_data,'post_meta','show');
	$rating=vb_empty($post_data,'rating','hide');

	ob_start();
	vb_product_rating('before-meta');
	$before_rating = ob_get_clean();

	ob_start();
	vb_product_rating('after-meta');
	$after_rating = ob_get_clean();	
	
	$meta = vb_empty($post_data,'meta');	 
  	
 		if($post_meta==='show' && !empty($meta) ||!empty( $before_rating) || !empty($after_rating)){
		
			$count=0;
			echo '<ul class="vb-meta-wrap ">';
			echo wp_kses($before_rating,vb_kses());
 			if($post_meta==='show'){
			if(is_array($meta)){
			foreach($meta as $key => $value){
				$count++;
				if($count > 1){
					echo wp_kses(vb_meta_separator($post_data,'meta_separator','product_meta_separator'),vb_kses());
				}
				$type= vb_empty($value,'type');
				
				 if($type==='category'){ 
					vb_meta_terms($value,__('Category','visual-builder'),'product_cat','product_meta_cat');
				}elseif($type==='tag'){ 
					vb_meta_terms($value,__('Tag','visual-builder'),'product_tag','product_meta_tag');
				} elseif($type==='brand'){ 
					vb_meta_terms($value,__('Brand','visual-builder'),'product_brand','product_meta_brand');
				}  
				if($count ==1  &&( !empty( $before_rating) || !empty($after_rating))){
					break;
				}
			}
			}
			}
			echo wp_kses($after_rating,vb_kses());
			echo  '</ul>';

  		
	} 
	
}
} 
}

/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Product Featured
 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_product_badge' ) ) {
function vb_product_badge($position='image',$single='',$preview='') {
if ( function_exists( "is_woocommerce" )  ) {
	$badge='';
	global $post_data;
 
	
	ob_start();
	vb_product_sale($position,$single,$preview);
	$sale = ob_get_clean();
	
	ob_start();
	vb_product_comingsoon($position,$single,$preview);
	$comingsoon = ob_get_clean();	
	
	
	ob_start();
	vb_product_featured($position,$single,$preview);
	$featured = ob_get_clean();		
	
	ob_start();
	vb_product_custom_badge($position,$single,$preview);
	$custom_badge = ob_get_clean();			
	
	if(!empty($sale) || !empty($comingsoon)){
	echo '<div class="vb-product-badge-'.$position.'-start">';
		echo wp_kses($sale,vb_kses());
		echo wp_kses($comingsoon,vb_kses());
	echo '</div>';
	}
	
	 
	if(!empty($featured) || !empty($custom_badge)){
	echo '<div class="vb-product-badge-'.$position.'-end">';
		echo wp_kses($featured,vb_kses());
		echo wp_kses($custom_badge,vb_kses());
	echo '</div>';
	}
}
}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Product Featured
 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_product_details_badge' ) ) {
function vb_product_details_badge($position='details',$single='',$preview='') {
if ( function_exists( "is_woocommerce" )  ) {
	$badge='';
	global $post_data;
 
	
	ob_start();
	vb_product_sale($position,$single,$preview);
	$sale = ob_get_clean();
	
	ob_start();
	vb_product_comingsoon($position,$single,$preview);
	$comingsoon = ob_get_clean();	
	
	
	ob_start();
	vb_product_featured($position,$single,$preview);
	$featured = ob_get_clean();		
	
	ob_start();
	vb_product_custom_badge($position,$single,$preview);
	$custom_badge = ob_get_clean();			
	
	if(!empty($sale) || !empty($comingsoon) || !empty($featured) || !empty($custom_badge)){
	echo '<div class="vb-product-badge-details">';
		echo wp_kses($sale,vb_kses());
		echo wp_kses($comingsoon,vb_kses());
		echo wp_kses($featured,vb_kses());
		echo wp_kses($custom_badge,vb_kses());
	echo '</div>';
	}
	 
}
}
}
if( ! function_exists( 'vb_product_badge_price' ) ) {
function vb_product_badge_price($position='before-price',$single='') {
if ( function_exists( "is_woocommerce" )  ) {
	$badge='';
	global $post_data;
 
	
	ob_start();
	vb_product_sale($position,$single);
	$sale = ob_get_clean();
	
	
	if(!empty($sale) ){
	echo '<div class="vb-product-badge-price">';
		echo wp_kses($sale,vb_kses());
		
	echo '</div>';
	}
	 
}
}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Product Featured
 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_product_badge_class' ) ) {
function vb_product_badge_class($data='',$id='sale',$single='') {
if ( function_exists( "is_woocommerce" )  ) {
	$classes=[];
	$position =vb_empty($data,$id.'_position',vb_element_default($single.'product_'.$id.'_position','product_'.$id.'_position'));
 	if($position ==='image' || $position =='wrap'){
		$image_layout=vb_empty($data,$id.'_image_layout',vb_element_default($single.'product_'.$id.'_image_layout','product_'.$id.'_image_layout'));
		if($image_layout!=='vb-sample'){
			$classes[]=$image_layout;
		}
		$image_position =vb_empty($data,$id.'_image_position',vb_element_default($single.'product_'.$id.'_image_position','product_'.$id.'_image_position'));
		if($image_position!=='inside'){
			$classes[]='vb-'.$image_position;
		}
		
	}elseif($position ==='details' || $position =='after-price'|| $position =='before-price'){
		$details_layout=vb_empty($data,$id.'_details_layout',vb_element_default($single.'product_'.$id.'_details_layout','product_'.$id.'_details_layout'));
		if($details_layout!=='vb-sample'){
			$classes[]=$details_layout;
		}
 
	}
	$ratio =vb_empty($data,$id.'_ratio',vb_element_default($single.'product_'.$id.'_ratio','product_'.$id.'_ratio'));
	if($ratio==='square' && $position !=='price' ){
		$classes[]='vb-ratio-square';
	}
 	 
	return join( ' ', $classes );
}
}
}

/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Product Sale
 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_product_sale' ) ) {
function vb_product_sale($position='image',$single='',$preview=''){
if ( function_exists( "is_woocommerce" )  ) {
	
			
	global $post_data,$product,$post;
 
 	$sale_position =vb_empty($post_data,'sale_position',vb_element_default($single.'product_sale_position','product_sale_position'));
  	$sale_type = vb_empty($post_data,'sale_type',vb_element_default($single.'product_sale_type','product_sale_type'));
 		if($sale_type !=='hide' && (!empty($preview) || $sale_position===$position)){
			if(!empty($preview)){
	
				if($sale_type =='percentage'){
					if(is_rtl()){
						$percentage = '50%-';
					}else{
						$percentage = '-50%';
					}
					$sale =vb_number_replace($percentage);
	
				}else if ($sale_type =='text'){
					$sale = vb_empty($post_data,'sale_text',vb_translate_default('sale'));
					
				}
				
				$sale=!empty($sale)?$sale:'';
				echo '<div class="vb-txt-product-sale  ">' .wp_kses($sale,vb_kses()) . '</div>';
				 
				
			} elseif (!empty($product) && !empty($product->is_on_sale()) ){
			
				if($sale_type =='percentage'){
					if( $product->is_type('variable')){
						$percentages = array();
						$prices = $product->get_variation_prices();
						foreach( $prices['price'] as $key => $price ){
							if( $prices['regular_price'][$key] !== $price ){
								if(is_rtl()){
									$percentages[] = round(100 - ($prices['sale_price'][$key] / $prices['regular_price'][$key] * 100)).'-';
								}else{
									$percentages[] = '-'.round(100 - ($prices['sale_price'][$key] / $prices['regular_price'][$key] * 100));
		
								}
							}
						}
						$percentage = max($percentages) . __('%','visual-builder');
					} else {
						$regular_price = (float) $product->get_regular_price();
						$sale_price    = (float) $product->get_sale_price();
						if(!empty($regular_price) && !empty($sale_price )){
								if(is_rtl()){
									$percentage    =  round(100 - ($sale_price / $regular_price * 100)) . __('%','visual-builder').'-';
								}else{
									$percentage    =  '-'.round(100 - ($sale_price / $regular_price * 100)) . __('%','visual-builder');
								}
						}else{
							$percentage='';
						}
					}
					$sale =vb_number_replace($percentage);
				}else if ($sale_type =='text'){
					$sale = vb_empty($post_data,'sale_text',vb_translate_default('sale'));
					
				}else{
					$sale ='';
				}
			  
				if(!empty($sale)){
		 
					echo wp_kses(apply_filters( 'woocommerce_sale_flash', '<div class="vb-txt-product-sale '.vb_product_badge_class($post_data,'sale',$single).'">' .$sale . '</div>', $post, $product ),vb_kses()); 
				}
			}	
		
		
		
	}
	
	
}
} 
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Product Featured
 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_product_featured' ) ) {
function vb_product_featured($position='image',$single='',$preview='') {
if ( function_exists( "is_woocommerce" )  ) {
	
	
	global $post_data,$product;
	$featured_position =vb_empty($post_data,'featured_position',vb_element_default($single.'product_featured_position','product_featured_position'));
	$featured_type = vb_empty($post_data,'featured_type',vb_element_default($single.'product_featured_type','product_featured_type'));
	
	$featured_text = vb_empty($post_data,'featured_text',vb_translate_default('featured'));	 
   	if($featured_type !=='hide'  &&  (!empty($preview) || (!empty($product) && !empty($product->get_featured()) && $featured_position===$position))){
 
 		echo '<div class="vb-txt-product-featured '.esc_attr(vb_product_badge_class($post_data,'featured',$single)).'">'.esc_html($featured_text).'</div>';
	}
	
	
}
}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Product Featured
 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_product_comingsoon' ) ) {
function vb_product_comingsoon($position='image',$single='',$preview='') {
if ( function_exists( "is_woocommerce" )  ) {
	global $post_data,$product;
	
	$comingsoon_position =vb_empty($post_data,'comingsoon_position',vb_element_default($single.'product_comingsoon_position','product_comingsoon_position'));	
	
	$comingsoon_type = vb_empty($post_data,'comingsoon_type',vb_element_default($single.'product_comingsoon_type','product_comingsoon_type'));
 	$comingsoon = vb_meta('comingsoon');	
	$comingsoon_text = vb_empty($post_data,'comingsoon_text',vb_translate_default('comingsoon'));	 
  
 
 	
	if($comingsoon_type !=='hide'  && (!empty($preview) || (!empty($product) && !empty($comingsoon)  && $comingsoon_position===$position)) ){
 		echo '<div class="vb-txt-product-comingsoon '.esc_attr(vb_product_badge_class($post_data,'comingsoon')).'">'.esc_html($comingsoon_text).'</div>';
	}
	
	
}
}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Product Featured
 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_product_custom_badge' ) ) {
function vb_product_custom_badge($position='image',$single='',$preview='') {
if ( function_exists( "is_woocommerce" )  ) {
	global $post_data,$product;
	$custom_badge_position =vb_empty($post_data,'custom_badge_position',vb_element_default($single.'product_custom_badge_position','product_custom_badge_position'));	
	$custom_badge_data = vb_empty($post_data,'custom_badge',vb_element_default($single.'product_custom_badge','product_custom_badge'));
 	$custom_badge = vb_meta('custom_badge');	  
  	if(!empty($preview)) {
	$custom_badge=__('Custom','visual-builder');	
	}
	
	if($custom_badge_data !=='hide'  && (!empty($preview) || ( !empty($product) && !empty($custom_badge)  && $custom_badge_position===$position))){
 		echo '<div class="vb-txt-product-custom-badge '.esc_attr(vb_product_badge_class($post_data,'custom_badge')).'">'.esc_html($custom_badge).'</div>';
	}
	
	
}
}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Product Wishlist
 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_product_wishlist' ) ) {
function vb_product_wishlist($class='') {
if(  function_exists( 'yith_wishlist_constructor' ) )  {
	
	
	global $post_data,$product;
	$addwish = vb_empty($post_data,'addwish','show');
	if($addwish ==='show'){
		$addwish_icon = vb_empty($post_data,'addwish_icon',vb_element_default('product_addwish_icon'));
		$addedwish_icon = vb_empty($post_data,'addedwish_icon',vb_element_default('product_addedwish_icon'));


		$add_class=vb_icon_return($addwish_icon);
		if (vb_is_product_in_wishlist() ) {
			$add_class = vb_icon_return($addedwish_icon);
 		}

		echo '<div  class="vb-btn-addwish '.esc_attr($class).' '.esc_attr($add_class).'" data-add-icon="'.esc_attr(vb_icon_return($addwish_icon)).'" data-added-icon="'.esc_attr(vb_icon_return($addedwish_icon)).'">';
		echo do_shortcode( "[yith_wcwl_add_to_wishlist]" );
		echo '</div>';
	}
	
	
}				 
}
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Compare Button
 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if ( ! function_exists( 'vb_is_product_in_wishlist' ) ) {
function vb_is_product_in_wishlist( $product = null ) {
	if (! class_exists( 'YITH_WCWL_Wishlist_Factory' )|| ! function_exists( 'yith_wcwl_object_id' )) {
		return false;
	}
	if ( ! is_object( $product ) ) {global $product;}
	if (! is_object( $product )|| ! is_callable( array( $product, 'get_id' ) )) {
		return false;
	}try {
		$product_id = $product->get_id();
		if ( ! is_numeric( $product_id ) || (int) $product_id <= 0 ) {
			return false;
	}

	$wishlist = YITH_WCWL_Wishlist_Factory::get_current_wishlist();
 	if ( ! is_object( $wishlist )
		|| ! is_callable( array( $wishlist, 'has_product' ) )
	) {
		return false;
	}
 	return (bool) $wishlist->has_product( (int) $product_id );

	} catch ( \Throwable $e ) {
		return false;
	}
	}
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Compare Button
 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_product_compare' ) ) {
function vb_product_compare( $class='') {
if(  function_exists( 'yith_woocompare_constructor' )) {
	global $post_data,$post;
	
	$addcompare = vb_empty($post_data,'addcompare','show');
 	if($addcompare==='show'){
		$addcompare_icon = vb_empty($post_data,'addcompare_icon',vb_element_default('product_addcompare_icon'));
 		$home = get_home_url();
 		echo wp_kses('<a  class="vb-btn-addcompare  '.$class.' '.vb_icon_return($addcompare_icon).' compare button"   href="'.esc_url($home.'?action=yith-woocompare-add-product&id='.$post->ID).'"  data-product_id="'.esc_attr($post->ID).'" rel="nofollow"><span>'.vb_translate_default('compare').'</span></a>',vb_kses());
		
wp_enqueue_script( 'yith-woocompare-main' );	
 	}
	
}
} 
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Button Add to Cart
 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_product_add_to_cart' ) ) {
function vb_product_add_to_cart($class='') {
if(  function_exists( 'is_woocommerce' )) {
	
	
	global $post_data,$product;
	$addcart = vb_empty($post_data,'addcart','show');
   	if($addcart ==='show'){
		$addcart_icon = vb_icon_return(vb_empty($post_data,'addcart_icon',vb_element_default('product_addcart_icon')));
		$addedcart_icon = vb_icon_return(vb_empty($post_data,'addedcart_icon',vb_element_default('product_addedcart_icon')));
  
		global $product;
		$args = array();
	
		if ( ! ( $product instanceof WC_Product ) ) {
			return;
		}
		
		$defaults = array(
			'quantity'              => 1,
			'class'                 => implode(
				' ',
				array_filter(
					array(
						'button',
						wc_wp_theme_get_element_class_name( 'button' ), // escaped in the template.
						'product_type_' . $product->get_type(),
						$product->is_purchasable() && $product->is_in_stock() ? 'add_to_cart_button' : '',
						$product->supports( 'ajax_add_to_cart' ) && $product->is_purchasable() && $product->is_in_stock() ? 'ajax_add_to_cart' : '',
						'vb-btn-addcart',
						 $class,
						$addcart_icon,
					)
				)
			),
			'aria-describedby_text' => $product->add_to_cart_aria_describedby(),
			'attributes'            => array(
				'data-product_id'  => $product->get_id(),
				'data-product_sku' => $product->get_sku(),
				'aria-label'       => $product->add_to_cart_description(),
				'rel'              => 'nofollow',
				'data-add-icon'     => $addcart_icon,
				
				'data-added-icon'   => $addedcart_icon,		
 			),
		);
	
		if ( is_a( $product, 'WC_Product_Simple' ) ) {
			$defaults['attributes']['data-success_message'] = $product->add_to_cart_success_message();
		}
	 
		
		$args = apply_filters( 'woocommerce_loop_add_to_cart_args', wp_parse_args( $args, $defaults ), $product );
	
		if ( ! empty( $args['attributes']['aria-describedby'] ) ) {
			$args['attributes']['aria-describedby'] = wp_strip_all_tags( $args['attributes']['aria-describedby'] );
		}
	
		if ( isset( $args['attributes']['aria-label'] ) ) {
			$args['attributes']['aria-label'] = wp_strip_all_tags( $args['attributes']['aria-label'] );
		}
	
		if ( ! ( $product instanceof WC_Product ) ) {
			return;
		}
	
	 
		$button = sprintf(
			'<a href="%s" data-quantity="%s" class="%s" %s><span>%s</span></a>',
			esc_url($product->add_to_cart_url()),
			esc_attr(isset($defaults['quantity']) ? $defaults['quantity'] : 1),
			esc_attr(isset($defaults['class']) ? $defaults['class'] : 'button'),
			isset($defaults['attributes']) ? wc_implode_html_attributes($defaults['attributes']) : '',
			esc_html($product->add_to_cart_text())
		);
		
		echo wp_kses($button,vb_kses());
		
	}
}
}
}

 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Product Button Image Center
 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_product_button' ) ) {
function vb_product_button($position='') {
if(  function_exists( 'is_woocommerce' )) {
	
	global $post_data;
	
	$button_position = vb_empty($post_data,'button_position',vb_element_default('product_button_position'));
	if($button_position==='title-after'){
		$button_position='details';
	}
	$addcart_width = vb_empty($post_data,'addcart_width',vb_element_default('product_addcart_width'));
	$addcart_icon_type = vb_empty($post_data,'addcart_icon_type',vb_element_default('product_addcart_icon_type'));
	
	
	$default_addcart_position  = vb_element_default('product_addcart_position');	
 	if($button_position=='image-side' || $button_position=='image-center' || $button_position=='details' || $button_position=='details-hover' || $button_position=='wrap-hover'){
	if(empty($default_addcart_position)){
		$default_addcart_position=$button_position;
	}
	} 
	$addcart_position = vb_empty($post_data,'addcart_position',$default_addcart_position);	
	
	if($button_position==='title-after'){
		$addcart_position='details';
	}
	ob_start(); 

	
	if($button_position===$position ){
		
		vb_product_wishlist('vb-btn-icon'); 
 		if($button_position=== $addcart_position){
			$addcart_class='';
  			if($button_position=='image-side' || $button_position=='image-center'){
  				$addcart_class.=' vb-btn-icon';
			}else{
				$addcart_class=$addcart_width=='full'?'vb-addcart-full-width':'';
				if($addcart_icon_type!=='icon'){
					$addcart_class.=' vb-btn-txt';
				}
			}
			vb_product_add_to_cart($addcart_class);
			
		}elseif($addcart_position=== 'button'){
			vb_product_add_to_cart('vb-btn-icon ');
		}
		
		vb_product_compare('vb-btn-icon');


 	}elseif($addcart_position===$position){
  
 		$addcart_class=$addcart_position==='before-price'?'vb-btn-icon':'';
		if($addcart_icon_type!=='icon'){
			$addcart_class.=' vb-btn-txt';
		}
		if($addcart_width=='full'){
			$addcart_class.=' vb-addcart-full-width';
		}
 		 vb_product_add_to_cart($addcart_class);
		 
	}
 	
	$product_button = ob_get_clean();
	

 	if(!empty($product_button )){
    echo '<div class="vb-product-button-'.esc_attr($position).'">';
	echo wp_kses($product_button,vb_kses());
	echo '</div>';
	}
	
	
}
}
}
 
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Product Stock
 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_product_stock' ) ) {
function vb_product_stock($position='image',$single='') {
if ( function_exists( "is_woocommerce" ) ) {
	
	global $post_data;
	global $product;
	$stock_position = vb_empty($post_data,'stock_position',vb_element_default('product_stock_position'));
	$stock_icon_type = vb_empty($post_data,'stock_icon_type',vb_element_default($single.'product_stock_icon_type','product_stock_icon_type'));
 	if($stock_position==$position){
	$icon=$stock_icon_type=='icon'?'vb-stock-icon':'';

	$outofstock = vb_empty($post_data,'outofstock','show');
	$instock = vb_empty($post_data,'instock','hide');
  	$instockquantity = vb_isset($post_data,'instockquantity');
	if(!is_numeric($instockquantity)){
  		$instockquantity = vb_element_default('product_instockquantity');
	}

  	$backorder = vb_empty($post_data,'backorder','hide');
	$otherstock = vb_empty($post_data,'otherstock','hide');
 
 
 	$stock = !empty($product->get_stock_status())?$product->get_stock_status():'';
	$availabilitys = $product->get_availability();
	$availability = vb_empty($availabilitys,'availability');
 	if(!empty($availabilitys)){
		
		if( $outofstock ==='show' && $stock =='outofstock' ){ 
		
			echo '<div class="vb-stock '.esc_attr($icon).'"><div class="stock out-of-stock">'.esc_html(vb_translate_default('outofstock')).'</div></div>';
	  
		}else if($instock ==='show' && $stock =='instock' ){ 
			$get_stock_quantity = !empty($product->get_stock_quantity())? intval($product->get_stock_quantity()):'';
 			$instockquantity =  (isset($instockquantity) && is_numeric($instockquantity)) ?intval($instockquantity):99;
 
			if( !empty($get_stock_quantity)){
				 if($instockquantity > $get_stock_quantity){
				
					printf(
						'<div class="vb-stock '.esc_attr($icon).'"><div class="stock in-stock vbicon-check">'.esc_html(vb_translate_default('instockitemavailable')). '</div></div>',
						esc_html($product->get_stock_quantity())
					);
				} else{
					echo '<div class="vb-stock '.esc_attr($icon).'"><div class="stock in-stock">'.esc_html(vb_translate_default('instock')). '</div></div>';
				}
			}
		}elseif($backorder ==='show' && $stock =='onbackorder' ){ 
			echo  '<div class="vb-stock '.esc_attr($icon).'"><div class="stock available-on-backorder">'.esc_html(vb_translate_default('backorder')). '</div></div>';
		}elseif($otherstock ==='show' && !empty($availability)){ 
 			echo '<div class="vb-stock '.esc_attr($icon).'"><div class="stock">'.wp_kses($availability,vb_kses()). '</div></div>';
			
		}
	} 
	}
}
}
}
 
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Product Progress
 
*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
 if( ! function_exists( 'vb_product_progress' ) ) {
function vb_product_progress() {
	global $post_data;
	$progress= vb_empty($post_data,'progress','hide');
	if($progress=='show'){
		vb_product_progress_bar($post_data);
	}
	 	
}
}
if( ! function_exists( 'vb_product_progress_bar' ) ) {
function vb_product_progress_bar($data = [],$single='',$preview='') {
 	
	if ($preview || function_exists( 'developer_admin_enqueue' ) ) {
		$max_quantity = 50;
		$claimed_quantity =  wp_rand(25, 40);
 		$available_quantity = $max_quantity - $claimed_quantity;

	} else {

		global $product;

		if (!$product instanceof WC_Product) {
			return '';
		}

		$max_quantity = !empty($product->get_meta('_vb_max_quantity', true))?$product->get_meta('_vb_max_quantity', true):'';
		$max_quantity = max(0, absint($max_quantity));

		$claimed_quantity = !empty($product->get_meta('_vb_claimed_quantity', true))?$product->get_meta('_vb_claimed_quantity', true):'';
		$claimed_quantity = max(0, absint($claimed_quantity));
		
 		 
		if ($product->is_type('variable')) {
  
			$max_quantity = 0;
			$claimed_quantity = 0;
			if(!empty($product->get_children())){
			foreach ($product->get_children() as $variation_id) {
			
				$variation = wc_get_product($variation_id);
 				if (!$variation instanceof WC_Product_Variation) {continue;}
			
				$variation_max_quantity = !empty($variation->get_meta('_vb_max_quantity',true))?$variation->get_meta('_vb_max_quantity',true):'';
				$variation_max_quantity = max(0, absint($variation_max_quantity));
			
 			
				$variation_claimed_quantity = !empty($variation->get_meta('_vb_claimed_quantity',true))?$variation->get_meta('_vb_claimed_quantity',true):'';
  				$variation_claimed_quantity = max(0,absint($variation_claimed_quantity));
				
				if(empty($variation_claimed_quantity)){
					$stock_quantity = !empty($variation->get_stock_quantity())?$variation->get_stock_quantity():'';
					$stock_quantity = max(0, absint($stock_quantity));
					
  					$variation_claimed_quantity = max(0,$variation_max_quantity - $stock_quantity);
 		
				}
				$max_quantity += $variation_max_quantity;
 				$claimed_quantity += $variation_claimed_quantity;	
			}
			}

		} else {
			if(empty($claimed_quantity)){
				$stock_quantity = !empty($product->get_stock_quantity())?$product->get_stock_quantity():'';
				$stock_quantity = max(0, absint($stock_quantity));
				$claimed_quantity = max(0,$max_quantity - $stock_quantity);
			}
		}
		$available_quantity = max(0,$max_quantity - $claimed_quantity);
	}

	if ($max_quantity > 0) {

		$percentage = ($claimed_quantity / $max_quantity) * 100;
		$percentage = min(100,max(0, $percentage));
		$percentage = round($percentage, 2);
		
		$layout =vb_empty($data,'progress_layout',vb_element_default($single.'product_progress_layout'));
		$class=$layout!=='layout_1' ? 'vb-'.$layout:'';
		echo '<div class="vb-product-progress  '.esc_attr($class).'" >';
	
			echo '<div class="vb-product-progress-info">';
	
			echo '<div class="vb-txt-product-progress-info">'.vb_translate_default('sold').' <span>'.esc_html($claimed_quantity).'</span></div>';
			echo '<div class="vb-txt-product-progress-info">'.vb_translate_default('available').' <span>'.esc_html($available_quantity).'</span></div>'; 
			echo '</div>';
	
			echo '<div class="vb-product-progress-bar" style="--vb-bar-wt:'.esc_attr($percentage).'%;"></div>';
	
		echo '</div>';
	}
}		
}