<!-- Product Categories Display (optional) -->
<?php if($pic_smartwoo_cat_display == 1): ?>
    <?php
    $terms = get_the_terms( $post->ID, 'product_cat' );
    if ( $terms && ! is_wp_error( $terms ) ) : ?>
        <ul class="product-categories-list">
            <?php foreach ($terms as $term) : ?>
                <li>
                    <a href="<?php echo get_term_link($term); ?>">
                        <?php echo esc_html( $term->name ); ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
<?php endif; ?>