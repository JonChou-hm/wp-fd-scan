<?php
/**
 * Render Other Books [Author Pro] Block
 * Pure Semantic HTML and BEM Architecture with awt- prefix
 */

$anchor = isset($attributes['anchor']) ? $attributes['anchor'] : '';
$fallback_id = isset($attributes['blockId']) ? $attributes['blockId'] : 'author-pro-books-' . uniqid();
$element_id = !empty($anchor) ? $anchor : $fallback_id;

$section_title = isset($attributes['sectionTitle']) ? $attributes['sectionTitle'] : 'Explore More Stories';
$section_badge = isset($attributes['sectionBadge']) ? $attributes['sectionBadge'] : 'Other Books';
$post_type = isset($attributes['postType']) ? $attributes['postType'] : 'book';
$posts_to_show = isset($attributes['postsToShow']) ? $attributes['postsToShow'] : 3;
$order = isset($attributes['order']) ? $attributes['order'] : 'desc';
$order_by = isset($attributes['orderBy']) ? $attributes['orderBy'] : 'date';
$selected_category = isset($attributes['selectedCategory']) ? $attributes['selectedCategory'] : '';
$include_post_ids = isset($attributes['includePostIds']) ? $attributes['includePostIds'] : '';

$padding_top = isset($attributes['paddingTop']) ? $attributes['paddingTop'] : 128;
$padding_bottom = isset($attributes['paddingBottom']) ? $attributes['paddingBottom'] : 128;

// Button Attributes
$button_text = isset($attributes['buttonText']) ? $attributes['buttonText'] : 'Buy on Amazon';
$button_icon_url = isset($attributes['buttonIconUrl']) ? $attributes['buttonIconUrl'] : '';

// View All Button
$show_view_all = isset($attributes['showViewAllBtn']) ? $attributes['showViewAllBtn'] : true;
$view_all_text = isset($attributes['viewAllBtnText']) ? $attributes['viewAllBtnText'] : 'View All Books';
$view_all_link = isset($attributes['viewAllBtnLink']) ? $attributes['viewAllBtnLink'] : '';

// Colors
$accent_color = isset($attributes['accentColor']) ? $attributes['accentColor'] : '';
$btn_color = isset($attributes['btnColor']) ? $attributes['btnColor'] : '';
$btn_hover_color = isset($attributes['btnHoverColor']) ? $attributes['btnHoverColor'] : '';
$btn_text_color = isset($attributes['btnTextColor']) ? $attributes['btnTextColor'] : '';
$btn_hover_text_color = isset($attributes['btnHoverTextColor']) ? $attributes['btnHoverTextColor'] : '';

// Build Query Args
$args = [
    'post_type'      => $post_type,
    'posts_per_page' => $posts_to_show,
    'order'          => strtoupper($order),
    'orderby'        => $order_by,
    'post_status'    => 'publish',
];

// Specific IDs override other filters
if (!empty($include_post_ids)) {
    $ids_array = array_map('trim', explode(',', $include_post_ids));
    $args['post__in'] = $ids_array;
    $args['orderby'] = 'post__in';
} elseif (!empty($selected_category)) {
    $taxonomy = ($post_type === 'book') ? 'book_category' : 'category';
    $args['tax_query'] = [
        [
            'taxonomy' => $taxonomy,
            'field'    => 'term_id',
            'terms'    => $selected_category,
        ]
    ];
}

$query = new WP_Query($args);

// Scoped CSS Custom Properties
$inline_styles = [];
$inline_styles[] = "--awt-books-grid-pt: {$padding_top}px;";
$inline_styles[] = "--awt-books-grid-pb: {$padding_bottom}px;";

if (!empty($accent_color)) {
    $inline_styles[] = "--awt-books-grid-accent: {$accent_color};";
}
if (!empty($btn_color)) {
    $inline_styles[] = "--awt-books-grid-btn-bg: {$btn_color};";
}
if (!empty($btn_text_color)) {
    $inline_styles[] = "--awt-books-grid-btn-text: {$btn_text_color};";
}
if (!empty($btn_hover_color)) {
    $inline_styles[] = "--awt-books-grid-btn-hover-bg: {$btn_hover_color};";
} elseif (!empty($accent_color)) {
    $inline_styles[] = "--awt-books-grid-btn-hover-bg: {$accent_color};";
}
if (!empty($btn_hover_text_color)) {
    $inline_styles[] = "--awt-books-grid-btn-hover-text: {$btn_hover_text_color};";
}

$wrapper_attributes = get_block_wrapper_attributes([
    'class' => 'awt-books-grid block-' . esc_attr($fallback_id),
    'style' => implode(' ', $inline_styles),
    'id'    => $element_id,
]);
?>

<section <?php echo $wrapper_attributes; ?>>
    <div class="awt-books-grid__container">
        
        <!-- Header (Centered) -->
        <?php if (!empty($section_title) || !empty($section_badge)) : ?>
        <div class="awt-books-grid__header">
            <div data-aos="fade-up">
                <?php if (!empty($section_badge)) : ?>
                    <span class="awt-books-grid__badge"><?php echo esc_html($section_badge); ?></span>
                <?php endif; ?>
                <?php if (!empty($section_title)) : ?>
                    <h2 class="awt-books-grid__title"><?php echo esc_html($section_title); ?></h2>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($query->have_posts()) : ?>
            <div class="awt-books-grid__items">
                <?php while ($query->have_posts()) : $query->the_post(); 
                    $post_id = get_the_ID();
                    $permalink = get_permalink();
                    $buy_btn_text = get_post_meta($post_id, '_rsbs_buy_btn_text', true);
                    if (empty($buy_btn_text)) {
                        $buy_btn_text = $button_text;
                    }
                    $buy_btn_link = get_post_meta($post_id, '_rsbs_buy_btn_link', true);
                    if (empty($buy_btn_link)) {
                        $buy_btn_link = $permalink;
                    }
                    $title = get_the_title();
                    $thumbnail_url = get_the_post_thumbnail_url($post_id, 'large');
                    
                    // Fetch Price & Sale Price
                    $regular_price = get_post_meta($post_id, '_rsbs_book_price', true);
                    $sale_price = get_post_meta($post_id, '_rsbs_book_sale_price', true);
                    $regular_price = str_replace('$', '', (string) $regular_price);
                    $sale_price = str_replace('$', '', (string) $sale_price);
                    
                    // Rating
                    $rating = get_post_meta($post_id, '_rsbs_average_book_rating', true);
                ?>
                    <div class="awt-books-grid__card" data-aos="fade-up">
                        <div class="awt-books-grid__cover-wrap">
                            <?php if ($thumbnail_url) : ?>
                                <a href="<?php echo esc_url($permalink); ?>" class="awt-books-grid__cover-link">
                                    <img src="<?php echo esc_url($thumbnail_url); ?>" class="awt-books-grid__cover-img" alt="<?php echo esc_attr($title); ?>" loading="lazy">
                                </a>
                            <?php else : ?>
                                <div class="awt-books-grid__cover-placeholder">
                                    <?php esc_html_e('No Image', 'author-website-templates'); ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="awt-books-grid__card-body">
                            <!-- Rating -->
                            <div class="awt-books-grid__rating">
                                <div class="awt-books-grid__stars">
                                    <?php 
                                        if ($rating) {
                                            $rating_val = floatval($rating);
                                            for ($i = 0; $i < 5; $i++) {
                                                if ($i < $rating_val) {
                                                    echo '<span class="awt-books-grid__star awt-books-grid__star--active">&#9733;</span>';
                                                } else {
                                                    echo '<span class="awt-books-grid__star awt-books-grid__star--inactive">&#9733;</span>';
                                                }
                                            }
                                        } else {
                                            for ($i = 0; $i < 5; $i++) {
                                                echo '<span class="awt-books-grid__star awt-books-grid__star--active">&#9733;</span>';
                                            }
                                        }
                                    ?>
                                </div>
                            </div>
                            
                            <h3 class="awt-books-grid__card-title">
                                <a href="<?php echo esc_url($permalink); ?>" class="awt-books-grid__card-title-link">
                                    <?php echo esc_html($title); ?>
                                </a>
                            </h3>
                            
                            <p class="awt-books-grid__card-desc">
                                <?php echo get_the_excerpt(); ?>
                            </p>

                            <div class="awt-books-grid__card-footer">
                                <div class="awt-books-grid__pricing">
                                    <?php if ($sale_price && floatval($sale_price) < floatval($regular_price)) : ?>
                                        <span class="awt-books-grid__price-regular"><?php echo '$' . esc_html($regular_price); ?></span>
                                        <span class="awt-books-grid__price-sale"><?php echo '$' . esc_html($sale_price); ?></span>
                                    <?php elseif ($regular_price) : ?>
                                        <span class="awt-books-grid__price-sale"><?php echo '$' . esc_html($regular_price); ?></span>
                                    <?php endif; ?>
                                </div>
                                
                                <a href="<?php echo esc_url($buy_btn_link); ?>" class="awt-books-grid__card-btn">
                                    <?php if ($button_icon_url) : ?>
                                        <img src="<?php echo esc_url($button_icon_url); ?>" class="awt-books-grid__card-btn-icon" alt="" aria-hidden="true">
                                    <?php else: ?>
                                        <svg xmlns="http://www.w3.org/2000/svg" class="awt-books-grid__card-btn-icon" fill="currentColor" viewBox="0 0 640 640" aria-hidden="true"><path d="M353.7 226.7C305 228.5 184.2 242.2 184.2 344.2C184.2 453.7 322.5 458.2 367.7 387.4C374.2 397.6 403.1 424.9 413 434.2L469.8 378.2C469.8 378.2 437.5 352.9 437.5 325.4L437.5 178.3C437.5 153 413 96 325.2 96C237.2 96 190.5 151 190.5 200.3L264 207.1C280.3 157.6 318.2 157.6 318.2 157.6C358.9 157.5 353.7 187.4 353.7 226.7zM353.7 313.5C353.7 393.5 269.5 381.5 269.5 330.7C269.5 283.5 320 274 353.7 272.9L353.7 313.5zM489.7 477C482 487 419.7 544 315.2 544C210.7 544 130.7 472.5 106.2 443C99.4 435.3 107.2 431.7 111.7 434.7C185 479.2 299.5 552.5 484.2 465C491.7 461.3 497.5 467 489.7 477zM529.5 479.2C523 495 513.5 506 508.3 510.2C502.8 514.7 498.8 512.9 501.8 506.4C504.8 499.9 521.1 459.9 514.5 451.4C508 443.1 477.5 447.1 466.5 448.2C455.7 449.2 453.5 450.2 452.5 447.9C450.2 442.2 474.2 432.4 490 430.4C505.7 428.6 531 429.6 536 436.1C539.7 441.2 536 463.2 529.5 479.2z"/></svg> 
                                    <?php endif; ?>
                                    <span><?php echo esc_html($buy_btn_text); ?></span>
                                </a>
                            </div>
                        </div>
                    </div>
                <?php endwhile; wp_reset_postdata(); ?>
            </div>
            
            <?php 
                if ($show_view_all) : 
                    $target_link = $view_all_link ? $view_all_link : get_post_type_archive_link('book');
            ?>
            <div class="awt-books-grid__footer">
                <a href="<?php echo esc_url($target_link); ?>" class="awt-books-grid__view-all-btn">
                    <span><?php echo esc_html($view_all_text); ?></span>
                    <svg class="awt-books-grid__view-all-icon" fill="currentColor" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 640" aria-hidden="true"><path d="M566.6 342.6C579.1 330.1 579.1 309.8 566.6 297.3L406.6 137.3C394.1 124.8 373.8 124.8 361.3 137.3C348.8 149.8 348.8 170.1 361.3 182.6L466.7 288L96 288C78.3 288 64 302.3 64 320C64 337.7 78.3 352 96 352L466.7 352L361.3 457.4C348.8 469.9 348.8 490.2 361.3 502.7C373.8 515.2 394.1 515.2 406.6 502.7L566.6 342.7z"/></svg>
                </a>
            </div>
            <?php endif; ?>

        <?php else : ?>
            <?php if (current_user_can('edit_posts')) : ?>
                <div class="awt-books-grid__empty">
                    <p><?php esc_html_e('No posts found directly matching your criteria.', 'author-website-templates'); ?></p>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</section>
