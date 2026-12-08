<?php if($pic_smartwoo_ratingicons_hide == 1): ?>
    <?php if($pic_smartwoo_rating_display == 1 || $product->get_average_rating() > 0): ?>
        <div class="rating"><?php woocommerce_template_loop_rating(); ?></div>
    <?php endif; ?>
<?php endif; ?>