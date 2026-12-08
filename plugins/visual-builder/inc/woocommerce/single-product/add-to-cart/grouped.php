<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
																		
															 Woocommerce Variable Add To Cart Preview
																 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_woocommerce_grouped_add_to_cart_preview' ) ) {
function vb_woocommerce_grouped_add_to_cart_preview( $data=array() ) {
if ( function_exists ( "is_woocommerce" )){


	$icon= vb_get_icon($data,'single_product_addcart_add_to_cart','icon_type','icon','single_product_addcart_icon');
	$width = vb_empty($data,'addcart_width',vb_element_default('single_product_addcart_width'));
	$class=$width=='full'?'vb-add-to-cart-full-width ':'';
	$width = vb_empty($data,'variable_width',vb_element_default('single_product_variable_width'));
	$variable_class=$width=='full'?'vb-variable-full-width ':'';
	
  	$grouped_products = array(
		array(
 			'name' => __( 'Product 1', 'visual-builder' ),
 		),
		array(
 			'name' => __( 'Product 2', 'visual-builder' ),
 		),
		array(
 			'name' => __( 'Product 3', 'visual-builder' ),
 		 ),
	);
	?>
    <form class="cart grouped_form vb-form <?php echo esc_attr($variable_class)?>" method="post" enctype='multipart/form-data'>
        <table cellspacing="0" class="woocommerce-grouped-product-list group_table">
            <tbody>
                <?php foreach ( $grouped_products as $grouped_product ) : ?>
                    <tr id="product-1" class="woocommerce-grouped-product-list-item">
                         <td class="woocommerce-grouped-product-list-item__quantity">
                            <?php
                             vb_preview_woocommerce_quantity_input();
                            ?>
                        </td>
    
                         <td class="woocommerce-grouped-product-list-item__label">
                            <label for="product-1">
                                <?php echo esc_html( $grouped_product['name'] ); ?>
                            </label>
                        </td>
    
                         <td class="woocommerce-grouped-product-list-item__price">
                        
                            <?php
                           
     						echo '<div class="woocommerce-grouped-price-wrap">';
     						echo wp_kses(vb_get_price('<div class="vb-price"><del>'.wc_price(29000).'</del><ins>'.wc_price(19000).'</ins></div>'),vb_kses());
     						echo '</div>';
							?>
                         </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
		<?php
 
?>
		<button type="submit" class="single_add_to_cart_button vb-btn-add-to-cart <?php echo esc_attr($icon).' '.esc_attr($class);?> button alt"><?php echo wp_kses(vb_translate_default('addtocart'),vb_kses()); ?></button>
	</form>
<?php
}
}
}


 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
																		
																Woocommerce Grouped Add To Cart
																 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_woocommerce_grouped_add_to_cart' ) ) {
function vb_woocommerce_grouped_add_to_cart($data=array()) {
if ( function_exists ( "is_woocommerce" )){
	 if ( isset($_POST['vb_nonce_field']) ) {
 	if ( wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['vb_nonce_field'])), 'vb_custom_action') ) {
		return;  
	}
	}  
	global $product,$post;

	if ( ! ( $product instanceof WC_Product ) ) {
		return;
	}

	$products = array_filter( array_map( 'wc_get_product', $product->get_children() ), 'wc_products_array_filter_visible_grouped' );
 
	$grouped_product     =  $product;
	$grouped_products  	 =  $products;
	$quantites_required  = false;
	do_action( 'woocommerce_before_add_to_cart_form' );

	$icon= vb_get_icon($data,'single_product_addcart','icon_type','icon','single_product_addcart_icon');
	$width = vb_empty($data,'addcart_width',vb_element_default('single_product_addcart_width'));
	$class=$width=='full'?'vb-add-to-cart-full-width ':'';
	$width = vb_empty($data,'variable_width',vb_element_default('single_product_variable_width'));
	$variable_class=$width=='full'?'vb-variable-full-width ':'';
	 ?>
	
	<form class="cart grouped_form vb-form <?php echo esc_attr($variable_class)?>" action="<?php echo esc_url( apply_filters( 'woocommerce_add_to_cart_form_action', $product->get_permalink() ) ); ?>" method="post" enctype='multipart/form-data'>
		<table cellspacing="0" class="woocommerce-grouped-product-list group_table">
			<tbody>
				<?php
				$quantites_required      = false;
				$previous_post           = $post;
				$grouped_product_columns = apply_filters(
					'woocommerce_grouped_product_columns',
					array(
						'quantity',
						'label',
						'price',
					),
					$product
				);
				$show_add_to_cart_button = false;
	
				do_action( 'woocommerce_grouped_product_list_before', $grouped_product_columns, $quantites_required, $product );
	
				foreach ( $grouped_products as $grouped_product_child ) {
					$post_object        = get_post( $grouped_product_child->get_id() );
					$quantites_required = $quantites_required || ( $grouped_product_child->is_purchasable() && ! $grouped_product_child->has_options() );
					$post               = $post_object; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
					setup_postdata( $post );
	
					if ( $grouped_product_child->is_in_stock() ) {
						$show_add_to_cart_button = true;
					}
	
					echo '<tr id="product-' . esc_attr( $grouped_product_child->get_id() ) . '" class="woocommerce-grouped-product-list-item ' . esc_attr( implode( ' ', wc_get_product_class( '', $grouped_product_child ) ) ) . '">';
	
					// Output columns for each product.
					foreach ( $grouped_product_columns as $column_id ) {
						do_action( 'woocommerce_grouped_product_list_before_' . $column_id, $grouped_product_child );
	
						switch ( $column_id ) {
							case 'quantity':
								ob_start();
	
								if ( ! $grouped_product_child->is_purchasable() || $grouped_product_child->has_options() || ! $grouped_product_child->is_in_stock() ) {
									woocommerce_template_loop_add_to_cart();
								} elseif ( $grouped_product_child->is_sold_individually() ) {
									echo '<input type="checkbox" name="' . esc_attr( 'quantity[' . $grouped_product_child->get_id() . ']' ) . '" value="1" class="wc-grouped-product-add-to-cart-checkbox" id="' . esc_attr( 'quantity-' . $grouped_product_child->get_id() ) . '" />';
									echo '<label for="' . esc_attr( 'quantity-' . $grouped_product_child->get_id() ) . '" class="screen-reader-text">' . wp_kses(vb_translate_default('buyoneofthisitem'),vb_kses()). '</label>';
									
 								} else {
									do_action( 'woocommerce_before_add_to_cart_quantity' );
	
									woocommerce_quantity_input(
										array(
											'input_name'  => 'quantity[' . $grouped_product_child->get_id() . ']',
											'input_value' => isset( $_POST['quantity'][ $grouped_product_child->get_id() ] ) ? wc_stock_amount( wc_clean(absint( wp_unslash( $_POST['quantity'][ $grouped_product_child->get_id() ] )) ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Missing
											'min_value'   => apply_filters( 'woocommerce_quantity_input_min', 0, $grouped_product_child ),
											'max_value'   => apply_filters( 'woocommerce_quantity_input_max', $grouped_product_child->get_max_purchase_quantity(), $grouped_product_child ),
											'placeholder' => '0',
										)
									);
	
									do_action( 'woocommerce_after_add_to_cart_quantity' );
								}
	
								$value = ob_get_clean();
								break;
							case 'label':
								$value  = '<label for="product-' . esc_attr( $grouped_product_child->get_id() ) . '">';
								$value .= $grouped_product_child->is_visible() ? '<a href="' . esc_url( apply_filters( 'woocommerce_grouped_product_list_link', $grouped_product_child->get_permalink(), $grouped_product_child->get_id() ) ) . '">' . $grouped_product_child->get_name() . '</a>' : $grouped_product_child->get_name();
								$value .= '</label>';
								break;
							case 'price':
								$value ='<div class="woocommerce-grouped-price-wrap">';
							
					 
								if(has_filter('vb_get_price_html')){
   									$value.= $grouped_product_child->get_price_html() . vb_wc_get_stock_html( $grouped_product_child );
							 	 }else{
 								 	$value.= '<div class="vb-price">'.$grouped_product_child->get_price_html().'</div>' . vb_wc_get_stock_html( $grouped_product_child );
 								 }
								$value.='</div>';
  								break;
							default:
								$value = '';
								break;
						}
	
						echo '<td class="woocommerce-grouped-product-list-item__' . esc_attr( $column_id ) . '">' . apply_filters( 'woocommerce_grouped_product_list_column_' . $column_id, $value, $grouped_product_child ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	
						do_action( 'woocommerce_grouped_product_list_after_' . $column_id, $grouped_product_child );
					}
	
					echo '</tr>';
				}
				$post = $previous_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
				setup_postdata( $post );
	
				do_action( 'woocommerce_grouped_product_list_after', $grouped_product_columns, $quantites_required, $product );
				?>
			</tbody>
		</table>
	
		<input type="hidden" name="add-to-cart" value="<?php echo esc_attr( $product->get_id() ); ?>" />
	
		<?php if ( $quantites_required && $show_add_to_cart_button ) : ?>
	
			<?php do_action( 'woocommerce_before_add_to_cart_button' ); ?>
			
			<button type="submit" class="single_add_to_cart_button vb-btn-add-to-cart <?php echo esc_attr($icon).' '.esc_attr($class);?> button alt<?php echo esc_attr( wc_wp_theme_get_element_class_name( 'button' ) ? ' ' . wc_wp_theme_get_element_class_name( 'button' ) : '' ); ?>"><?php echo esc_html( $product->single_add_to_cart_text() ); ?></button>
	
			<?php do_action( 'woocommerce_after_add_to_cart_button' ); ?>
	
		<?php endif; ?>
	</form>
	
	<?php do_action( 'woocommerce_after_add_to_cart_form' ); ?>

<?php
 
}
}
}
