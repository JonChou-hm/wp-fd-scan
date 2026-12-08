<!-- Product Links (Wishlist & Quick View) -->
<div class="product-links">
    <ul>
        <!-- Wishlist Button (if YITH Wishlist plugin is active) -->
        <?php if( class_exists( 'YITH_WCWL' ) && $pic_smartwoo_wishlist_hide == '1' && $product->is_in_stock() ): ?>
            <li>
                <div class="add-to-wishlist">
                    <?php echo do_shortcode( '[yith_wcwl_add_to_wishlist product_id='. get_the_ID() .' icon="fa-heart"]' );?>
                </div>
            </li>
        <?php endif; ?>

        <!-- Quick View Button (if YITH Quick View plugin is active) -->
        <?php if( class_exists( 'YITH_WCQV' ) && $pic_smartwoo_quickview_hide == '1' && $product->is_in_stock() ): ?>
            <li>
                <a href="#" class="quick_view button yith-wcqv-button" data-product_id="<?php echo get_the_ID(); ?>">
                    <i class="fa fa-eye"></i>
                </a>
            </li>
        <?php endif; ?>
    </ul>
</div>