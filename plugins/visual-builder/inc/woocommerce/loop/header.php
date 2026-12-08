<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
	
																	Theme Woocommerce Product Taxonomy
																			
*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if (!function_exists('vb_woocommerce_product_taxonomy_archive_header')) {
function vb_woocommerce_product_taxonomy_archive_header() {
if ( function_exists ( "is_woocommerce" )) {
	$tbox_wrap_align=vb_element_default('tbox_wrap_align');
	$tbox_wrap_align_class=in_array($tbox_wrap_align,['start','center'])?'vb-tbox-wrap-'.$tbox_wrap_align:'';
	?>
    
	<header class="vb-woocommerce-products-header">
 	<?php if ( apply_filters( 'woocommerce_show_page_title', true ) ) :?>
    
		<div class="vb-tbox-wrap <?php echo esc_attr($tbox_wrap_align_class);?>">
            <div class="vb-tbox-main">
          	<h1 class="vb-tl-tbox"><?php woocommerce_page_title();?></h1>
            </div>
		</div>
        
    <?php endif; ?>
    <?php do_action( 'woocommerce_archive_description' );?>
	</header>
	
	<?php
}  
}
}
