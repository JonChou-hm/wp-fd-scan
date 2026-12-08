<?php
/**
 * Book Carousel Block Render Template.
 * Pure Semantic HTML and BEM Architecture with awt- prefix
 *
 * @var array $attributes Block attributes.
 * @var array $content Block content.
 * @var array $block Block instance.
 */

// Attributes
$post_count        = isset($attributes['postCount']) ? (int) $attributes['postCount'] : 10;
$columns           = isset($attributes['columns']) ? (int) $attributes['columns'] : 3;
$gap               = isset($attributes['gap']) ? (int) $attributes['gap'] : 32;
$enable_autoplay   = isset($attributes['enableAutoplay']) ? (bool) $attributes['enableAutoplay'] : false;
$autoplay_speed    = isset($attributes['autoplaySpeed']) ? (int) $attributes['autoplaySpeed'] : 3000;
$enable_title_trim = isset($attributes['enableTitleTrim']) ? (bool) $attributes['enableTitleTrim'] : false;
$title_trim_length = isset($attributes['titleTrimLength']) ? (int) $attributes['titleTrimLength'] : 10;

// Content Attributes
$section_title      = isset($attributes['sectionTitle']) ? $attributes['sectionTitle'] : __('More Books by Author', 'author-website-templates');
$section_subtitle   = isset($attributes['sectionSubtitle']) ? $attributes['sectionSubtitle'] : __('Library', 'author-website-templates');
$show_section_title = isset($attributes['showSectionTitle']) ? (bool) $attributes['showSectionTitle'] : true;
$view_all_text      = isset($attributes['viewAllText']) ? $attributes['viewAllText'] : __('View All Books', 'author-website-templates');
$view_all_link      = isset($attributes['viewAllLink']) ? $attributes['viewAllLink'] : '/books';
$show_view_all      = isset($attributes['showViewAll']) ? (bool) $attributes['showViewAll'] : true;

// Color Attributes
$section_bg_color = isset($attributes['sectionBgColor']) ? $attributes['sectionBgColor'] : '';
$card_bg_color    = isset($attributes['cardBgColor']) ? $attributes['cardBgColor'] : '';
$title_color      = isset($attributes['titleColor']) ? $attributes['titleColor'] : '';
$author_color     = isset($attributes['authorColor']) ? $attributes['authorColor'] : '';
$price_color      = isset($attributes['priceColor']) ? $attributes['priceColor'] : '';
$accent_color     = isset($attributes['accentColor']) ? $attributes['accentColor'] : '';
$arrow_bg_color   = isset($attributes['arrowBgColor']) ? $attributes['arrowBgColor'] : '';
$arrow_icon_color = isset($attributes['arrowIconColor']) ? $attributes['arrowIconColor'] : '';

// Scoped CSS Custom Properties
$inline_styles = [];
if (!empty($section_bg_color)) {
    $inline_styles[] = "--awt-book-carousel-section-bg: {$section_bg_color};";
}
if (!empty($card_bg_color)) {
    $inline_styles[] = "--awt-book-carousel-card-bg: {$card_bg_color};";
}
if (!empty($title_color)) {
    $inline_styles[] = "--awt-book-carousel-title-color: {$title_color};";
}
if (!empty($author_color)) {
    $inline_styles[] = "--awt-book-carousel-author-color: {$author_color};";
}
if (!empty($price_color)) {
    $inline_styles[] = "--awt-book-carousel-price-color: {$price_color};";
}
if (!empty($accent_color)) {
    $inline_styles[] = "--awt-book-carousel-accent: {$accent_color};";
}
if (!empty($arrow_bg_color)) {
    $inline_styles[] = "--awt-book-carousel-arrow-bg: {$arrow_bg_color};";
}
if (!empty($arrow_icon_color)) {
    $inline_styles[] = "--awt-book-carousel-arrow-icon: {$arrow_icon_color};";
}
if (!empty($gap)) {
    $inline_styles[] = "--awt-book-carousel-gap: {$gap}px;";
}

$autoplay_bool = $enable_autoplay ? 'true' : 'false';

$wrapper_attributes = get_block_wrapper_attributes([
    'class'               => 'awt-book-carousel',
    'style'               => implode(' ', $inline_styles),
    'id'                  => 'other-books',
    'data-autoplay'       => $autoplay_bool,
    'data-autoplay-speed' => $autoplay_speed,
    'data-columns'        => $columns,
    'data-gap'            => $gap,
]);

// Query
$args = array(
    'post_type'      => 'book',
    'posts_per_page' => $post_count,
    'post_status'    => 'publish',
);
$book_query = new WP_Query($args);

if ($book_query->have_posts()) :
?>
<section <?php echo $wrapper_attributes; ?>>
    <div class="awt-book-carousel__container">

        <?php if ($show_section_title) : ?>
        <header class="awt-book-carousel__header">
            <?php if (!empty($section_subtitle)) : ?>
            <span class="awt-book-carousel__subtitle"><?php echo esc_html($section_subtitle); ?></span>
            <?php endif; ?>
            <h2 class="awt-book-carousel__title"><?php echo esc_html($section_title); ?></h2>
        </header>
        <?php endif; ?>

        <div class="glide awt-book-carousel__slider">
            <div class="glide__track awt-book-carousel__track" data-glide-el="track">
                <ul class="glide__slides awt-book-carousel__slides">
                    <?php 
                    while ($book_query->have_posts()) : $book_query->the_post();
                        $book_id = get_the_ID();
                        
                        // Price calculation
                        $raw_price      = get_post_meta($book_id, '_rsbs_book_price', true);
                        $raw_sale_price = get_post_meta($book_id, '_rsbs_book_sale_price', true);

                        $regular_price = (float) preg_replace('/[^0-9.]/', '', (string) $raw_price);
                        $sale_price    = (float) preg_replace('/[^0-9.]/', '', (string) $raw_sale_price);

                        if (function_exists('rswpbs_get_linked_product')) {
                            $linked_product = rswpbs_get_linked_product();
                            if ($linked_product) {
                                $regular_price = $linked_product->get_regular_price();
                                $sale_price    = $linked_product->get_sale_price();
                            }
                        }

                        $has_sale      = !empty($sale_price) && $sale_price < $regular_price && $sale_price > 0;
                        $display_price = $has_sale ? $sale_price : $regular_price;
                        $savings_pct   = 0;
                        if ($has_sale && $regular_price > 0) {
                            $savings_pct = round((($regular_price - $sale_price) / $regular_price) * 100);
                        }

                        $currency_symbol = function_exists('get_woocommerce_currency_symbol') ? get_woocommerce_currency_symbol() : '$';

                        // Meta
                        $rating = get_post_meta($book_id, '_rsbs_average_book_rating', true);
                        if (!is_numeric($rating)) {
                            $rating = 0;
                        }
                        
                        $author_terms = get_the_terms($book_id, 'book-author');
                        $author_name  = $author_terms ? $author_terms[0]->name : __('Unknown Author', 'author-website-templates');
                        $cat_terms    = get_the_terms($book_id, 'book-category');
                        $cat_name     = $cat_terms ? $cat_terms[0]->name : '';
                        
                        $img_url      = get_the_post_thumbnail_url($book_id, 'large');
                        $short_desc   = get_post_meta($book_id, '_rswpbs_short_description', true);
                        if (empty($short_desc)) {
                            $short_desc = get_the_excerpt();
                        }
                        $permalink    = get_permalink();
                        $buy_links    = get_post_meta($book_id, 'rswpbs_also_available_website_list', true);
                        $buy_btn_text = get_post_meta($book_id, '_rsbs_buy_btn_text', true);
                        $buy_btn_link = get_post_meta($book_id, '_rsbs_buy_btn_link', true);
                        $format_val   = get_post_meta($book_id, '_rsbs_book_format', true);
                    ?>
                    <li class="glide__slide awt-book-carousel__slide">
                        <article class="awt-book-carousel__card">
                            <div class="awt-book-carousel__cover-wrap">
                                <?php if ($format_val) : ?>
                                <span class="awt-book-carousel__badge"><?php echo esc_html($format_val); ?></span>
                                <?php endif; ?>
                                
                                <?php if ($img_url) : ?>
                                <img src="<?php echo esc_url($img_url); ?>" alt="<?php the_title_attribute(); ?>" class="awt-book-carousel__cover-img" loading="lazy">
                                <?php else : ?>
                                <div class="awt-book-carousel__cover-placeholder"><?php esc_html_e('No Image', 'author-website-templates'); ?></div>
                                <?php endif; ?>
                            </div>

                            <div class="awt-book-carousel__content">
                                <div class="awt-book-carousel__meta-top">
                                    <?php if ($cat_name) : ?>
                                    <span class="awt-book-carousel__category"><?php echo esc_html($cat_name); ?></span>
                                    <?php endif; ?>

                                    <div class="awt-book-carousel__pricing">
                                        <?php if ($has_sale) : ?>
                                            <span class="awt-book-carousel__badge-save"><?php printf(esc_html__('Save %d%%', 'author-website-templates'), $savings_pct); ?></span>
                                            <div class="awt-book-carousel__price-wrap">
                                                <span class="awt-book-carousel__price-regular"><?php echo esc_html($currency_symbol . number_format($regular_price, 2)); ?></span>
                                                <span class="awt-book-carousel__price-sale"><?php echo esc_html($currency_symbol . number_format($sale_price, 2)); ?></span>
                                            </div>
                                        <?php else : ?>
                                            <span class="awt-book-carousel__price">
                                                <?php echo $display_price > 0 ? esc_html($currency_symbol . number_format($display_price, 2)) : esc_html__('Free', 'author-website-templates'); ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <h3 class="awt-book-carousel__book-title">
                                    <a class="awt-book-carousel__book-title-link" href="<?php echo esc_url($permalink); ?>">
                                        <?php 
                                        if ($enable_title_trim) {
                                            echo esc_html(wp_trim_words(get_the_title(), $title_trim_length));
                                        } else {
                                            the_title();
                                        }
                                        ?>
                                    </a>
                                </h3>

                                <div class="awt-book-carousel__rating">
                                    <div class="awt-book-carousel__stars" aria-label="<?php printf(esc_attr__('Rated %s out of 5', 'author-website-templates'), $rating); ?>">
                                        <?php for ($i = 1; $i <= 5; $i++) : ?>
                                            <svg class="awt-book-carousel__star <?php echo $i <= $rating ? 'is-awt-filled' : ''; ?>" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                                <path d="M10 15l-5.878 3.09 1.123-6.545L.489 6.91l6.572-.955L10 0l2.939 5.955 6.572.955-4.756 4.635 1.123 6.545z"/>
                                            </svg>
                                        <?php endfor; ?>
                                    </div>
                                    <span class="awt-book-carousel__rating-count">(<?php echo esc_html($rating); ?>)</span>
                                </div>

                                <div class="awt-book-carousel__author">
                                    <svg class="awt-book-carousel__author-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/>
                                    </svg>
                                    <span class="awt-book-carousel__author-name"><?php echo esc_html($author_name); ?></span>
                                </div>

                                <?php if (!empty($short_desc)) : ?>
                                <p class="awt-book-carousel__excerpt"><?php echo esc_html(wp_trim_words($short_desc, 20)); ?></p>
                                <?php endif; ?>

                                <div class="awt-book-carousel__actions">
                                    <?php if (!empty($buy_btn_link) || !empty($buy_links)) : ?>
                                    <div class="awt-book-carousel__store-links">
                                        <?php
                                        if (!empty($buy_btn_link)) {
                                            echo '<a target="_blank" rel="noopener noreferrer" href="' . esc_url($buy_btn_link) . '" class="awt-book-carousel__store-btn">'
                                                . esc_html($buy_btn_text ? $buy_btn_text : __('Buy Now', 'author-website-templates')) .
                                            '</a>';
                                        }

                                        if (!empty($buy_links) && is_array($buy_links)) {
                                            foreach (array_slice($buy_links, 0, 4) as $link) {
                                                $url  = isset($link['book_url']) ? esc_url($link['book_url']) : '#';
                                                $name = isset($link['website_name']) ? esc_html($link['website_name']) : __('Store', 'author-website-templates');
                                                echo '<a target="_blank" rel="noopener noreferrer" href="' . $url . '" class="awt-book-carousel__store-btn">'
                                                    . $name .
                                                '</a>';
                                            }
                                        }
                                        ?>
                                    </div>
                                    <?php endif; ?>

                                    <div class="awt-book-carousel__btn-group">
                                        <?php 
                                        if (shortcode_exists('rswpbs_book_loop_btn')) {
                                            echo do_shortcode('[rswpbs_book_loop_btn]');
                                        } 
                                        ?>
                                        <a href="<?php echo esc_url($permalink); ?>" class="awt-book-carousel__details-btn">
                                            <?php esc_html_e('View Details', 'author-website-templates'); ?>
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </article>
                    </li>
                    <?php endwhile; wp_reset_postdata(); ?>
                </ul>
            </div>

            <!-- Carousel Nav Controls -->
            <div class="glide__arrows awt-book-carousel__controls" data-glide-el="controls">
                <button class="glide__arrow glide__arrow--left awt-book-carousel__arrow awt-book-carousel__arrow--prev" data-glide-dir="&lt;" aria-label="<?php esc_attr_e('Previous Slide', 'author-website-templates'); ?>">
                    <svg viewBox="0 0 640 640" fill="currentColor" aria-hidden="true">
                        <path d="M169.4 297.4C156.9 309.9 156.9 330.2 169.4 342.7L361.4 534.7C373.9 547.2 394.2 547.2 406.7 534.7C419.2 522.2 419.2 501.9 406.7 489.4L237.3 320L406.6 150.6C419.1 138.1 419.1 117.8 406.6 105.3C394.1 92.8 373.8 92.8 361.3 105.3L169.3 297.3z" />
                    </svg>
                </button>
                <button class="glide__arrow glide__arrow--right awt-book-carousel__arrow awt-book-carousel__arrow--next" data-glide-dir="&gt;" aria-label="<?php esc_attr_e('Next Slide', 'author-website-templates'); ?>">
                    <svg viewBox="0 0 640 640" fill="currentColor" aria-hidden="true">
                        <path d="M471.1 297.4C483.6 309.9 483.6 330.2 471.1 342.7L279.1 534.7C266.6 547.2 246.3 547.2 233.8 534.7C221.3 522.2 221.3 501.9 233.8 489.4L403.2 320L233.9 150.6C221.4 138.1 221.4 117.8 233.9 105.3C246.4 92.8 266.7 92.8 279.2 105.3L471.2 297.3z" />
                    </svg>
                </button>
            </div>
        </div>

        <?php if ($show_view_all) : ?>
        <div class="awt-book-carousel__footer">
            <a href="<?php echo esc_url($view_all_link); ?>" class="awt-book-carousel__view-all">
                <span><?php echo esc_html($view_all_text); ?></span>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <line x1="5" y1="12" x2="19" y2="12"></line>
                    <polyline points="12 5 19 12 12 19"></polyline>
                </svg>
            </a>
        </div>
        <?php endif; ?>

    </div>
</section>
<?php
else :
?>
<div class="awt-book-carousel awt-book-carousel--empty">
    <div class="awt-book-carousel__container">
        <p><?php esc_html_e('No books found.', 'author-website-templates'); ?></p>
    </div>
</div>
<?php
endif;