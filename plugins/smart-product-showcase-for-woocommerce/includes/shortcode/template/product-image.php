<a href="<?php the_permalink(); ?>">
    <!-- Main Product Image -->
    <?php the_post_thumbnail('full', array('class' => 'main-product-images')); ?>

    <!-- Secondary Product Image (if exists) -->
    <?php 
    $attachment_ids = $product->get_gallery_image_ids();
    if (!empty($attachment_ids)) {
        $second_image_id = $attachment_ids[0];
        $second_image = wp_get_attachment_url($second_image_id, 'full');
        ?>
        <img src="<?php echo esc_url($second_image); ?>" class="secondary-product-image">
    <?php } ?>
</a>