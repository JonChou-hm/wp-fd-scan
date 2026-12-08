<?php
/**
 * Hero Book Slider Block Render Template.
 * Pure Semantic HTML and BEM Architecture with awt- prefix
 *
 * @var array $attributes Block attributes.
 * @var array $content Block content.
 * @var array $block Block instance.
 */

$post_count = isset($attributes['postCount']) ? $attributes['postCount'] : 5;
$accent_color = isset($attributes['accentColor']) ? $attributes['accentColor'] : '#ea580c';
$autoplay_speed = isset($attributes['autoplaySpeed']) ? $attributes['autoplaySpeed'] : 5000;
$enable_autoplay = isset($attributes['enableAutoplay']) ? $attributes['enableAutoplay'] : false;
$enable_title_trim = isset($attributes['enableTitleTrim']) ? $attributes['enableTitleTrim'] : false;
$title_trim_length = isset($attributes['titleTrimLength']) ? $attributes['titleTrimLength'] : 10;

// Dynamic Color Attributes
$title_color = isset($attributes['titleColor']) ? $attributes['titleColor'] : '';
$price_color = isset($attributes['priceColor']) ? $attributes['priceColor'] : '';
$excerpt_color = isset($attributes['excerptColor']) ? $attributes['excerptColor'] : '';
$blob_color_1 = isset($attributes['blobColor1']) ? $attributes['blobColor1'] : '';
$blob_color_2 = isset($attributes['blobColor2']) ? $attributes['blobColor2'] : '';
$featured_tag_bg = isset($attributes['featuredTagBg']) ? $attributes['featuredTagBg'] : '';
$featured_tag_text = isset($attributes['featuredTagText']) ? $attributes['featuredTagText'] : '';

// Scoped CSS Custom Properties
$inline_styles = [];
if (!empty($accent_color)) {
    $inline_styles[] = "--awt-hero-slider-accent: {$accent_color};";
}
if (!empty($title_color)) {
    $inline_styles[] = "--awt-hero-slider-title-color: {$title_color};";
}
if (!empty($price_color)) {
    $inline_styles[] = "--awt-hero-slider-price-color: {$price_color};";
}
if (!empty($excerpt_color)) {
    $inline_styles[] = "--awt-hero-slider-excerpt-color: {$excerpt_color};";
}
if (!empty($blob_color_1)) {
    $inline_styles[] = "--awt-hero-slider-blob1: {$blob_color_1};";
}
if (!empty($blob_color_2)) {
    $inline_styles[] = "--awt-hero-slider-blob2: {$blob_color_2};";
}
if (!empty($featured_tag_bg)) {
    $inline_styles[] = "--awt-hero-slider-featured-bg: {$featured_tag_bg};";
}
if (!empty($featured_tag_text)) {
    $inline_styles[] = "--awt-hero-slider-featured-text: {$featured_tag_text};";
}

// Logic to determine Autoplay value
$autoplay_val = $enable_autoplay ? $autoplay_speed : 'false';

$wrapper_attributes = get_block_wrapper_attributes([
    'class' => 'awt-hero-slider',
    'style' => implode(' ', $inline_styles),
    'data-autoplay' => $autoplay_val,
]);

$args = array(
    'post_type' => 'book',
    'posts_per_page' => $post_count,
    'post_status' => 'publish',
);

$book_query = new WP_Query($args);

if ($book_query->have_posts()):
    ?>
    <section <?php echo $wrapper_attributes; ?>>
        <div class="awt-hero-slider__blob awt-hero-slider__blob--top" aria-hidden="true"></div>
        <div class="awt-hero-slider__blob awt-hero-slider__blob--bottom" aria-hidden="true"></div>

        <div class="glide hero-slider awt-hero-slider__slider">
            <div class="glide__track awt-hero-slider__track" data-glide-el="track">
                <ul class="glide__slides awt-hero-slider__slides">
                    <?php
                    while ($book_query->have_posts()):
                        $book_query->the_post();
                        $book_id = get_the_ID();

                        // Price Calculation Logic
                        $raw_price = get_post_meta($book_id, '_rsbs_book_price', true);
                        $raw_sale_price = get_post_meta($book_id, '_rsbs_book_sale_price', true);

                        $regular_price = (float) preg_replace('/[^0-9.]/', '', (string) $raw_price);
                        $sale_price = (float) preg_replace('/[^0-9.]/', '', (string) $raw_sale_price);

                        if (function_exists('rswpbs_get_linked_product')) {
                            $linked_product = rswpbs_get_linked_product();
                            if ($linked_product) {
                                $regular_price = $linked_product->get_regular_price();
                                $sale_price = $linked_product->get_sale_price();
                            }
                        }

                        $has_sale = !empty($sale_price) && $sale_price < $regular_price && $sale_price > 0;
                        $display_price = $has_sale ? $sale_price : $regular_price;
                        $currency_symbol = function_exists('get_woocommerce_currency_symbol') ? get_woocommerce_currency_symbol() : '$';

                        $buy_btn_text = get_post_meta($book_id, '_rsbs_buy_btn_text', true);
                        $buy_btn_link = get_post_meta($book_id, '_rsbs_buy_btn_link', true);
                        $format_val = get_post_meta($book_id, '_rsbs_book_format', true);
                        $shortDescription = get_post_meta($book_id, '_rsbs_short_description', true);
                        if (empty($shortDescription)) {
                            $shortDescription = get_the_excerpt();
                        }
                        ?>
                        <li class="glide__slide awt-hero-slider__slide">
                            <div class="awt-hero-slider__container">
                                <div class="awt-hero-slider__grid">

                                    <!-- Slide Content -->
                                    <div class="awt-hero-slider__content">
                                        <div class="awt-hero-slider__badge">
                                            <svg class="awt-hero-slider__badge-icon" fill="currentColor"
                                                xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 640" aria-hidden="true">
                                                <path
                                                    d="M341.5 45.1C337.4 37.1 329.1 32 320.1 32C311.1 32 302.8 37.1 298.7 45.1L225.1 189.3L65.2 214.7C56.3 216.1 48.9 222.4 46.1 231C43.3 239.6 45.6 249 51.9 255.4L166.3 369.9L141.1 529.8C139.7 538.7 143.4 547.7 150.7 553C158 558.3 167.6 559.1 175.7 555L320.1 481.6L464.4 555C472.4 559.1 482.1 558.3 489.4 553C496.7 547.7 500.4 538.8 499 529.8L473.7 369.9L588.1 255.4C594.5 249 596.7 239.6 593.9 231C591.1 222.4 583.8 216.1 574.8 214.7L415 189.3L341.5 45.1z" />
                                            </svg>
                                            <span><?php esc_html_e('Featured', 'author-website-templates'); ?></span>
                                        </div>

                                        <h2 class="awt-hero-slider__title">
                                            <a class="awt-hero-slider__title-link" href="<?php the_permalink(); ?>">
                                                <?php
                                                if ($enable_title_trim) {
                                                    echo esc_html(wp_trim_words(get_the_title(), $title_trim_length, '...'));
                                                } else {
                                                    the_title();
                                                }
                                                ?>
                                            </a>
                                        </h2>

                                        <?php if ($display_price): ?>
                                            <div class="awt-hero-slider__pricing">
                                                <span><?php echo esc_html($currency_symbol . $display_price); ?></span>
                                                <?php if ($has_sale): ?>
                                                    <span class="awt-hero-slider__price-regular">
                                                        <?php echo esc_html($currency_symbol . $regular_price); ?>
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>

                                        <?php if ($shortDescription): ?>
                                            <div class="awt-hero-slider__excerpt">
                                                <p><?php echo wp_kses_post($shortDescription); ?></p>
                                            </div>
                                        <?php endif; ?>

                                        <div class="awt-hero-slider__actions">
                                            <?php
                                            if (shortcode_exists('rswpbs_book_loop_btn')) {
                                                echo do_shortcode('[rswpbs_book_loop_btn]');
                                            }

                                            if (!empty($buy_btn_link)) {
                                                echo '<a target="_blank" rel="noopener noreferrer" href="' . esc_url($buy_btn_link) . '" class="awt-hero-slider__buy-btn">'
                                                    . esc_html($buy_btn_text ? $buy_btn_text : __('Buy on Amazon', 'author-website-templates')) .
                                                    '</a>';
                                            }

                                            $buy_links = get_post_meta($book_id, 'rswpbs_also_available_website_list', true);
                                            if (!empty($buy_links) && is_array($buy_links)) {
                                                foreach (array_slice($buy_links, 0, 2) as $link) {
                                                    $url = isset($link['book_url']) ? esc_url($link['book_url']) : '#';
                                                    $name = isset($link['website_name']) ? esc_html($link['website_name']) : __('Buy Now', 'author-website-templates');
                                                    echo '<a target="_blank" rel="noopener noreferrer" href="' . $url . '" class="awt-hero-slider__store-btn">'
                                                        . $name .
                                                        '</a>';
                                                }
                                            }
                                            ?>
                                        </div>
                                    </div>

                                    <!-- Slide Cover -->
                                    <div class="awt-hero-slider__cover-wrap">
                                        <?php if (has_post_thumbnail()): ?>
                                            <img src="<?php echo esc_url(get_the_post_thumbnail_url(get_the_ID(), 'large')); ?>"
                                                alt="<?php the_title_attribute(); ?>" class="awt-hero-slider__cover-img">
                                        <?php endif; ?>
                                    </div>

                                </div>
                            </div>
                        </li>
                        <?php
                    endwhile;
                    wp_reset_postdata();
                    ?>
                </ul>
            </div>

            <div class="awt-hero-slider__controls" data-glide-el="controls">
                <button class="awt-hero-slider__arrow awt-hero-slider__arrow--prev" data-glide-dir="&lt;"
                    aria-label="<?php esc_attr_e('Previous Slide', 'author-website-templates'); ?>">
                    <svg viewBox="0 0 640 640" fill="currentColor" aria-hidden="true">
                        <path
                            d="M169.4 297.4C156.9 309.9 156.9 330.2 169.4 342.7L361.4 534.7C373.9 547.2 394.2 547.2 406.7 534.7C419.2 522.2 419.2 501.9 406.7 489.4L237.3 320L406.6 150.6C419.1 138.1 419.1 117.8 406.6 105.3C394.1 92.8 373.8 92.8 361.3 105.3L169.3 297.3z" />
                    </svg>
                </button>

                <button class="awt-hero-slider__arrow awt-hero-slider__arrow--next" data-glide-dir="&gt;"
                    aria-label="<?php esc_attr_e('Next Slide', 'author-website-templates'); ?>">
                    <svg viewBox="0 0 640 640" fill="currentColor" aria-hidden="true">
                        <path
                            d="M471.1 297.4C483.6 309.9 483.6 330.2 471.1 342.7L279.1 534.7C266.6 547.2 246.3 547.2 233.8 534.7C221.3 522.2 221.3 501.9 233.8 489.4L403.2 320L233.9 150.6C221.4 138.1 221.4 117.8 233.9 105.3C246.4 92.8 266.7 92.8 279.2 105.3L471.2 297.3z" />
                    </svg>
                </button>
            </div>
        </div>
    </section>
    <?php
else:
    ?>
    <div class="awt-hero-slider awt-hero-slider--empty">
        <div class="awt-hero-slider__container">
            <p><?php esc_html_e('No books found.', 'author-website-templates'); ?></p>
        </div>
    </div>
    <?php
endif;
?>