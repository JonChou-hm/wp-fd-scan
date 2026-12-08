<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	 Data Tabs Preview
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
***************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_woocommerce_output_product_data_tabs_preview' ) ) {
function vb_woocommerce_output_product_data_tabs_preview($data=array()) {
if ( function_exists( "is_woocommerce" ) ) {

  
	$product_tabs = array(
		'description' => array( 'title' => __('Description','visual-builder')),
		'additional_information' => array( 'title' => __('Additional information','visual-builder')),
		'reviews' => array( 'title' => __('Reviews (5)','visual-builder')),
	);

		
	$count = 0;
	$count_2 = 0;
	if ( ! empty( $product_tabs ) ) :
	 ?>

		<div class="vb-tabs-wrap <?php echo esc_attr(vb_box_class($data,'single_product_content'));?>">
            <div class="vb-tabs-title-wrap" >
            
                <?php 
                foreach ( $product_tabs as $keys => $product_tab ) : 
                    $count++;
                    $tab_active = $count==1 ? ' vb-tab-active' : '';
               		if(!empty($product_tab['title'])) {
                       ?><a data-key="<?php echo esc_attr($keys);?>" class="vb-tl-tab-title <?php echo esc_attr($tab_active)?>" ><?php echo esc_html($product_tab['title']);?></a><?php 
                    }
                endforeach;
                ?>
                
            </div>
			<div class="vb-tabs-content-wrap vb-item-content" >
				<?php
				$data['box']='none';

				foreach ( $product_tabs as $keys => $product_tab ) : 
				$callback = vb_empty($product_tab,'callback');
				$count_2++;
				$tab_content_active = $count_2==1 ? 'vb-tab-content-active' : ' ';
 				?>
            
            	 <div class="vb-tab-content <?php echo esc_attr($tab_content_active);?> " data-key="<?php echo esc_attr($keys);?>">
					<?php
				  	//************************** Description ************************************/
				 	if($keys==='description'){
					   	 if(vb_empty($data,'description_template')==='default'){
							$product =vb_get_first_product();
							 if(function_exists( 'woocommerce_product_description_tab' )  && !empty($product)) {
								 woocommerce_product_description_tab();
							 }
						 }else{
							 $data['text']=__('Lorem ipsum dolor sit amet, consectetur adipiscing elit. Nullam odio sapien, sollicitudin vel volutpat eget, faucibus at neque. Vestibulum ante ipsum primis in faucibus orci luctus et ultrices posuere cubilia Curae; Morbi vel eros odio. Phasellus metus ligula, tempus non tempor at, pellentesque ac dolor. Sed auctor diam sit amet nibh laoreet gravida. Etiam sit amet fringilla justo. Lorem ipsum dolor sit amet, consectetur adipiscing elit. Pellentesque pretium, elit vulputate euismod semper, lectus dui commodo eros, vitae sollicitudin diam ligula vitae magna. Sed aliquam rhoncus leo vitae lacinia. Phasellus facilisis odio ac mauris fringilla non aliquam est suscipit. Suspendisse eget eros id tortor sagittis suscipit vitae non dolor. Pellentesque habitant morbi tristique senectus et netus et malesuada fames ac turpis egestas. Lorem ipsum dolor sit amet, consectetur adipiscing elit. Morbi pellentesque ornare enim, et feugiat magna accumsan quis.','visual-builder');
							

							 vb_woocommerce_product_description_tab_preview($data);
						 }
				  	//************************** Additional Information ************************************/
					} elseif ($keys==='additional_information'){
						
						 if(vb_empty($data,'additional_information_template')==='default'){
							$product =vb_get_first_product();
							 if(function_exists( 'woocommerce_product_additional_information_tab' )  && !empty($product)) {
								woocommerce_product_additional_information_tab();
							 }
						 }else{
							 vb_woocommerce_product_additional_information_tab_preview($data);
						 }
						 
					//************************** Reviews *************************************************/
 					} elseif ($keys==='reviews'){
						
						if(vb_empty($data,'reviews_template')==='default'){
							$product =vb_get_first_product();
							 if(function_exists( 'comments_template' ) && !empty($product)) {
								  comments_template();
							 }
						 }else{
							 
							 $data['reviews_title']=true;
							 vb_woocommerce_product_reviews_tab_preview($data);
						 }
				  	//************************** CallBack *******************************************9****/
 					} 
                    ?>
                </div>
            <?php endforeach; ?>
    
         	</div>
		</div>

	<?php
	endif; 
	?>
<?php
}
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	 Data Tabs
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
***************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_woocommerce_output_product_data_tabs' ) ) {
function vb_woocommerce_output_product_data_tabs($data=array()) {
if ( function_exists( "is_woocommerce" ) ) {
	
	global $product;
 
	$product_tabs = apply_filters( 'woocommerce_product_tabs', array() );
 	$count = 0;
	$count_2 = 0;
	if ( ! empty( $product_tabs ) ) : ?>

		<div class="vb-tabs-wrap  <?php echo esc_attr(vb_box_class($data,'single_product_content'));?> ">
            <div class="vb-tabs-title-wrap" >
            
                <?php 
                foreach ( $product_tabs as $keys => $product_tab ) : 
                    $count++;
                    $tab_active = $count==1 ? ' vb-tab-active' : '';
                ?> 
                        <a data-key="<?php echo esc_attr($keys);?>"  class="vb-tl-tab-title <?php echo esc_attr($tab_active)?>">
                            <?php echo wp_kses( apply_filters( 'woocommerce_product_' . $keys . '_tab_title', vb_number_replace($product_tab['title']), $keys ),vb_kses() ); ?>
                        </a>
             
                <?php 
                endforeach;
                ?>
                
            </div>
			<div class="vb-tabs-content-wrap  vb-item-content" >
         	   <?php 
				$data['box']='none';
				foreach ( $product_tabs as $keys => $product_tab ) : 
					$callback = vb_empty($product_tab,'callback');
					$count_2++;
					$tab_content_active = $count_2==1 ? 'vb-tab-content-active' : ' ';
 
				?>
            
            	 <div class="vb-tab-content <?php echo esc_attr($tab_content_active);?>" data-key="<?php echo esc_attr($keys);?>">
					<?php
				  	//************************** Description ************************************/
				 	if($keys==='description'){
						
 						 if(vb_empty($data,'description_template')==='default'){
							 if(function_exists( 'woocommerce_product_description_tab' ) ) {
								 woocommerce_product_description_tab();
							 }
						 }else{
							 vb_woocommerce_product_description_tab($data);
						 }
						 
				  	//************************** Additional Information ************************************/
					} elseif ($keys==='additional_information'){
						
						 if(vb_empty($data,'additional_information_template')==='default'){
							 if(function_exists( 'woocommerce_product_additional_information_tab' ) ) {
								woocommerce_product_additional_information_tab();
							 }
						 }else{
							 vb_woocommerce_product_additional_information_tab($data);
						 }
				  	//************************** Reviews *************************************************/
 					} elseif ($keys==='reviews'){
						
						 if(vb_empty($data,'reviews_template')==='default'){
							 if(function_exists( 'comments_template' ) ) {
								  comments_template();
							 }
						 }else{
							 $data['reviews_title']=true;
							 vb_woocommerce_product_reviews_tab($data);
						 }
				  	//************************** CallBack *******************************************9****/
 					}elseif( isset($callback ) ) {
                        call_user_func( $callback, $keys, $product_tab );
                    }
                    ?>
                </div>
            <?php endforeach; ?>
    
         	</div>
		</div>

	<?php
	endif; 
	?>
<?php
}
}
}
