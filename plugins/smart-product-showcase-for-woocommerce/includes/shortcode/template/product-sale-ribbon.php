<!-- Sale Ribbon Display (optional) -->
<?php if($pic_smartwoo_saleribbon_hide == 1 && $product->is_on_sale()) : ?>
    <span class="onsale-text">
        <?php echo esc_html__( $pic_smartwoo_saleribbon_text, 'smart-product-showcase' ); ?>
    </span>
<?php endif; ?>