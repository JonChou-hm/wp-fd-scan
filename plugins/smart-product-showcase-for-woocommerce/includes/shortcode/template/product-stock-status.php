<!-- Stock Status Display (optional) -->
<?php if($pic_smartwoo_salestock_hide == 1 && !$product->is_in_stock()) : ?>
    <div class="out-of-stock">
        <?php echo esc_html__( $pic_smartwoo_salestock_text, 'smart-product-showcase' ); ?>
    </div>
<?php endif; ?>