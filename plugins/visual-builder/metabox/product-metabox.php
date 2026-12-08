<?php
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Product Metabox
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_product_metabox' ) ) {
add_filter( 'vb_metabox', 'vb_product_metabox' );
function vb_product_metabox($metabox) {
 	
 	$metabox['vb_product'] = array(
		'name'			=> 	esc_html__('Product Info','visual-builder'),
  		'post_type'			=> 	'product',
	);  
	
	include VISUALBUILDER_PATH . 'metabox/product-metabox/product-general-metabox.php';	
	//include VISUALBUILDER_PATH . 'metabox/product-metabox/product-pricechart-metabox.php';	
	//include VISUALBUILDER_PATH . 'metabox/product-metabox/product-warranty-metabox.php';	
//	include VISUALBUILDER_PATH . 'metabox/product-metabox/product-review-metabox.php';	
  
	$metabox['vb_product']['options'] =$option;	
 	return $metabox;
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Product Quantity Metabox
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_quantity_product_fields' ) ) {
add_action('woocommerce_product_options_inventory_product_data', 'vb_quantity_product_fields');
function vb_quantity_product_fields() {

	echo '<div class="options_group">';

	woocommerce_wp_text_input(array(
		'id'                => '_vb_claimed_quantity',
		'label'             => __('Claimed Quantity', 'visual-builder'),
		'description'       => __('Leave empty to use the actual stock quantity.', 'visual-builder'),
		'desc_tip'          => true,
		'type'              => 'number',
		'custom_attributes' => array(
			'min'  => '0',
			'step' => '1',
		),
	));

	woocommerce_wp_text_input(array(
		'id'                => '_vb_max_quantity',
		'label'             => __('Maximum Quantity', 'visual-builder'),
		'description'       => __('Maximum quantity used for sales progress bar.', 'visual-builder'),
		'desc_tip'          => true,
		'type'              => 'number',
		'custom_attributes' => array(
			'min'  => '0',
			'step' => '1',
		),
	));

	echo '</div>';
}
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Save Product Quantity Fields
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_save_quantity_product_fields' ) ) {
add_action('woocommerce_admin_process_product_object', 'vb_save_quantity_product_fields');
function vb_save_quantity_product_fields($product) {

	if (isset($_POST['_vb_claimed_quantity'])) {

		$value = wc_clean(wp_unslash($_POST['_vb_claimed_quantity']));

		if ($value === '') {
			$product->delete_meta_data('_vb_claimed_quantity');
		} else {
			$product->update_meta_data('_vb_claimed_quantity',absint($value));
		}
	}

	if (isset($_POST['_vb_max_quantity'])) {

		$value = wc_clean(wp_unslash($_POST['_vb_max_quantity']));

		if ($value === '') {
			$product->delete_meta_data('_vb_max_quantity');
		} else {
			$product->update_meta_data('_vb_max_quantity',absint($value));
		}
	}
}
}

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Save Product Quantity Variation Fields
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_quantity_variation_fields' ) ) {
add_action('woocommerce_variation_options_pricing','vb_quantity_variation_fields',10,3);
function vb_quantity_variation_fields($loop, $variation_data, $variation) {

	$variation_id = $variation->ID;

	$claimed_quantity = get_post_meta($variation_id,'_vb_claimed_quantity',true);

	$max_quantity = get_post_meta($variation_id,'_vb_max_quantity',true	);

	woocommerce_wp_text_input(
		array(
			'id'                => 'vb_claimed_quantity[' . $loop . ']',
			'label'             => __('Claimed Quantity', 'visual-builder'),
			'description'       => __('Leave empty to use the actual stock quantity.', 'visual-builder'),
			'desc_tip'          => true,
			'type'              => 'number',
			'value'             => $claimed_quantity,
			'custom_attributes' => array(
				'min'  => '0',
				'step' => '1',
			),
			'wrapper_class'     => 'form-row form-row-full',
		)
	);

	woocommerce_wp_text_input(
		array(
			'id'                => 'vb_max_quantity[' . $loop . ']',
			'label'             => __('Maximum Quantity', 'visual-builder'),
			'description'       => __('Maximum quantity used for sales progress bar.', 'visual-builder'),
			'desc_tip'          => true,
			'type'              => 'number',
			'value'             => $max_quantity,
			'custom_attributes' => array(
				'min'  => '0',
				'step' => '1',
			),
			'wrapper_class'     => 'form-row form-row-full',
		)
	);
}
}


/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Save Product Quantity Variation Fields
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_save_quantity_variation_fields' ) ) {
add_action('woocommerce_save_product_variation','vb_save_quantity_variation_fields',10,2);
function vb_save_quantity_variation_fields($variation_id, $loop) {

	if (isset($_POST['vb_claimed_quantity'][$loop])) {

		$value = wc_clean(wp_unslash($_POST['vb_claimed_quantity'][$loop]));

		if ($value === '') {
			delete_post_meta($variation_id,'_vb_claimed_quantity');
		} else {
			update_post_meta($variation_id,'_vb_claimed_quantity',absint($value));
		}
	}

	if (isset($_POST['vb_max_quantity'][$loop])) {

		$value = wc_clean(wp_unslash($_POST['vb_max_quantity'][$loop]));

		if ($value === '') {
			delete_post_meta($variation_id,'_vb_max_quantity');
		} else {
			update_post_meta($variation_id,'_vb_max_quantity',absint($value));
		}
	}
}
}