<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 													Woocommerce Product Additional Information Tab Preview
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_woocommerce_template_single_attributes_preview' ) ) {
 function vb_woocommerce_template_single_attributes_preview( $data=array() ) {
if ( function_exists( "is_woocommerce" ) ) {
	$label=vb_get_label($data,'single_product_attributes','label_type','label_text','attributes');
	$number=vb_empty($data,'number',6);
	$layout=vb_empty($data,'attributes_layout',vb_element_default('single_product_attributes_layout'));
	
  	$column = intval(vb_empty($data, 'column', 3));
	$column_tablet = intval(vb_empty($data, 'column_tablet', $column));
	$column_mobile= intval(vb_empty($data, 'column_mobile', $column_tablet));
 	$classes = array(
 		'vb-product-attributes',
 		'vb-layout_'.$layout,
	);?>
	<div class="<?php echo  esc_attr(join( ' ', $classes ));?>">
		<?php
		if(!empty($label)){
			echo '<span class="vb-txt-label">'.esc_html($label).'</span>';
        }		
		?> 
		<ul class="vb-attributes-list vb-flex">
        	<?php
			$count=0;	
			$number_count=0;
 			$list_count=0;
			for ($i = 0; $i < $number; $i++) {
								$count++;
				$list_count++;
				$number_count++;
 				if ($count >  $number) {
					break;  
				}
				?>
        	<li class="vb-attributes-item ">
        		<div class="vb-txt-attributes-name"><?php esc_html_e('Name','visual-builder');?></div>
        		<div class="vb-txt-attributes-value"><?php esc_html_e('Value','visual-builder');?></div>
			</li>
          		<?php if($layout==='none_line' && $number_count !== $number && $list_count % $column ===0 ) {  ;?>
                    <div class="vb-attributes-divider "></div>
                <?php } ?>
 	    	  	<?php if($layout==='none_line' && $number_count !== $number && $list_count % $column_tablet ===0) {  ?>
       	             <div class="vb-attributes-divider vb-attributes-divider-tablet"></div>
                <?php } ?>
 	    	  	<?php if($layout==='none_line' && $number_count !== $number && $list_count % $column_mobile===0 ) { ?>
       	             <div class="vb-attributes-divider vb-attributes-divider-mobile"></div>
                <?php } ?>
             
            <?php }?>
        	 
            
		</ul>	
	</div>
        
    <?php
}
}
}
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 													Woocommerce Product Additional Information Tab 
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_woocommerce_template_single_attributes' ) ) {
function vb_woocommerce_template_single_attributes( $data=array() ) {
if ( function_exists( "is_woocommerce" ) ) {

 	global $product;
 	$product_attributes = array();

	// Display weight and dimensions before attribute list.
	$display_dimensions = apply_filters( 'wc_product_enable_dimensions_display', $product->has_weight() || $product->has_dimensions() );

	if ( $display_dimensions && $product->has_weight() ) {
		$product_attributes['weight'] = array(
			'label' => __( 'Weight', 'woocommerce' ),
			'value' => wc_format_weight( $product->get_weight() ),
		);
	}

	if ( $display_dimensions && $product->has_dimensions() ) {
		$product_attributes['dimensions'] = array(
			'label' => __( 'Dimensions', 'woocommerce' ),
			'value' => wc_format_dimensions( $product->get_dimensions( false ) ),
		);
	}

	// Add product attributes to list.
	$attributes = array_filter( $product->get_attributes(), 'wc_attributes_array_filter_visible' );

	foreach ( $attributes as $attribute ) {
		$values = array();

		if ( $attribute->is_taxonomy() ) {
			$attribute_taxonomy = $attribute->get_taxonomy_object();
			$attribute_values   = wc_get_product_terms( $product->get_id(), $attribute->get_name(), array( 'fields' => 'all' ) );

			foreach ( $attribute_values as $attribute_value ) {
				$value_name = esc_html( $attribute_value->name );

				if ( $attribute_taxonomy->attribute_public ) {
					$values[] = '<a href="' . esc_url( get_term_link( $attribute_value->term_id, $attribute->get_name() ) ) . '" rel="tag">' . $value_name . '</a>';
				} else {
					$values[] = $value_name;
				}
			}
		} else {
			$values = $attribute->get_options();

			foreach ( $values as &$value ) {
				$value = make_clickable( esc_html( $value ) );
			}
		}

		$product_attributes[ 'attribute_' . sanitize_title_with_dashes( $attribute->get_name() ) ] = array(
			'label' => wc_attribute_label( $attribute->get_name() ),
			'value' => apply_filters( 'woocommerce_attribute', wpautop( wptexturize( implode( ', ', $values ) ) ), $attribute, $values ),
		);
	}
  
	$product_attributes = apply_filters( 'woocommerce_display_product_attributes', $product_attributes, $product ); 
    
    
    
 	$label=vb_get_label($data,'single_product_attributes','label_type','label_text','attributes');
	$layout=vb_empty($data,'attributes_layout',vb_element_default('single_product_attributes_layout'));
  	$number=(int)vb_empty($data,'number',6);

	$classes = array(
 		'vb-product-attributes',
		'vb-layout_'.$layout,

	);
 	$column = intval(vb_empty($data, 'column', vb_element_default('single_product_attributes_column')));
	$column_tablet = intval(vb_empty($data, 'column_tablet', $column));
	$column_mobile= intval(vb_empty($data, 'column_mobile', $column_tablet));
	$product_count=count($product_attributes);
	if(!empty($product_count)){
	?>
	<div class="<?php echo  esc_attr(join( ' ', $classes ));?>">
 	    
		<?php
        if(!empty($label)){
                echo '<span class="vb-txt-label  ">'.esc_html($label).'</span>';
        }?>
        
		<ul class="vb-attributes-list">
        
        	<?php
			$count=0;
			$number_count=0;
 			$list_count=0;
 			
			foreach ( $product_attributes as $product_attribute_key => $product_attribute )  {
				$count++;
				$list_count++;
				$number_count++;
 				if ($count >  $number) {
					break;  
				}
				?>
                <li class="vb-attributes-item  ">
                    <div class="vb-txt-attributes-name"><?php echo wp_kses(vb_isset($product_attribute,'label'),vb_kses()); ?></div>
                    <div class="vb-txt-attributes-value"><?php echo wp_kses(vb_isset($product_attribute,'value'),vb_kses());?></div>
                </li>
         	   <?php if($layout==='none_line' && $number_count !== $product_count && $list_count === $column ) { $list_count=0;?>
                    <div class="vb-attributes-divider"></div>
                <?php } ?>
 	    	  	<?php if($layout==='none_line' && $number_count !== $number && $list_count === $column_tablet ) { $list_count=0;?>
       	             <div class="vb-attributes-divider vb-attributes-divider-tablet"></div>
                <?php } ?>
 	    	  	<?php if($layout==='none_line' && $number_count !== $number && $list_count === $column_mobile ) { $list_count=0;?>
       	             <div class="vb-attributes-divider vb-attributes-divider-mobile"></div>
                <?php } ?>
             
                 
            <?php }?> 
        	 
            
		</ul>	
    	 
     </div>
    
    <?php
 
	}
}
}
}