<?php if($pic_smartwoo_cartbutton_hide == 1): ?>
    <div class="picsmartwoo-add-to-cart">
        <?php echo do_shortcode( '[add_to_cart id="' . get_the_ID() . '" show_price="false"]' ); ?>
    </div>
<?php endif; ?>