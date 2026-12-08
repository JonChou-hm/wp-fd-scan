<!-- Wishlist Button (if YITH Wishlist plugin is active) -->
<?php if( class_exists( 'YITH_WCWL' ) && $pic_smartwoo_wishlist_hide == '1' && $product->is_in_stock() ): ?>
    <li>
        <div class="add-to-wishlist">
            <?php echo do_shortcode( '[yith_wcwl_add_to_wishlist product_id='. get_the_ID() .']' );?>
        </div>
    </li>
<?php endif; ?>