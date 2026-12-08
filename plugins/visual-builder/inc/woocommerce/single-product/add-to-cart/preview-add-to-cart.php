<?php

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																 Preview Woocommerce Quantity Add To Cart
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
***************************************************************************************************************************************************************************/

if( ! function_exists( 'vb_preview_woocommerce_quantity_input' ) ) {
function vb_preview_woocommerce_quantity_input( ) {
 
	?>
	<div class="quantity">
		<?php do_action( 'woocommerce_before_quantity_input_field' );?>
		 
        <label class="screen-reader-text" for="quantity_preview">
            Product quantity
        </label>
    
        <input
            type="number"
            id="quantity_preview"
            class="input-text qty text"
            name="quantity"
            value="1"
            aria-label="Product quantity"
            min="1"
            max="10"
            step="1"
            placeholder=""
            inputmode="numeric"
            autocomplete="on"
        />
          
		<?php do_action( 'woocommerce_after_quantity_input_field' ); ?>
	</div>
	
	<?php

 
    
}
} 
 

 