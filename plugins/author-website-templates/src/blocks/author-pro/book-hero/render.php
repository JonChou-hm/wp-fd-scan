<?php
/**
 * Render Book Hero [Author Pro] Block
 * Pure Semantic HTML and BEM Architecture with awt- prefix
 */

$block_id = isset($attributes['blockId']) ? $attributes['blockId'] : '';
if (empty($block_id)) {
    $block_id = 'awt-book-hero-' . uniqid();
}

$anchor = isset($attributes['anchor']) ? $attributes['anchor'] : '';
$element_id = !empty($anchor) ? $anchor : $block_id;

// Data Handling to support Editor vs Frontend
$book_id = get_the_ID();
$is_editor = defined('REST_REQUEST') && REST_REQUEST === true;

// If in editor and not on a book post, try to find the latest book for preview
if ($is_editor && get_post_type($book_id) !== 'book') {
    $min_query = new WP_Query([
        'post_type'      => 'book',
        'posts_per_page' => 1,
        'post_status'    => 'publish'
    ]);
    if ($min_query->have_posts()) {
        $min_query->the_post();
        $book_id = get_the_ID();
        wp_reset_postdata();
    }
}

// 1. Fetch Data
$title = get_the_title($book_id);
$permalink = get_permalink($book_id);
$cover_url = get_the_post_thumbnail_url($book_id, 'full');
$description = get_post_meta($book_id, '_rsbs_short_description', true);

if (empty($description)) {
    $post_obj = get_post($book_id);
    if ($post_obj) {
        $description = $post_obj->post_excerpt ? $post_obj->post_excerpt : wp_trim_words($post_obj->post_content, 30);
    }
}

// Stats
$pages = get_post_meta($book_id, '_rsbs_book_pages', true);
$year = get_post_meta($book_id, '_rsbs_book_publish_year', true);
$language = get_post_meta($book_id, '_rsbs_book_language', true);

// Pricing
$regular_price = get_post_meta($book_id, '_rsbs_book_price', true);
$sale_price = get_post_meta($book_id, '_rsbs_book_sale_price', true);

$regular_price_clean = floatval(preg_replace('/[^0-9.]/', '', (string) $regular_price));
$sale_price_clean = floatval(preg_replace('/[^0-9.]/', '', (string) $sale_price));
$has_sale = $sale_price_clean > 0 && $sale_price_clean < $regular_price_clean;

$savings_pct = 0;
if ($has_sale && $regular_price_clean > 0) {
    $savings_pct = round((($regular_price_clean - $sale_price_clean) / $regular_price_clean) * 100);
}

// Buttons
$buy_btn_text = get_post_meta($book_id, '_rsbs_buy_btn_text', true);
$buy_btn_link = get_post_meta($book_id, '_rsbs_buy_btn_link', true);
if (empty($buy_btn_text)) {
    $buy_btn_text = 'Buy on Amazon';
}

// Secondary Stores
$stores_list = get_post_meta($book_id, 'rswpbs_also_available_website_list', true);

// Formats
$formats_data = get_post_meta($book_id, 'rswpbs_book_formats', true);
$formats_string = '';
if (!empty($formats_data) && is_array($formats_data)) {
    $format_names = [];
    foreach ($formats_data as $cat) {
        if (!empty($cat['name'])) {
            $format_names[] = $cat['name'];
        }
    }
    if (!empty($format_names)) {
        $formats_string = implode(', ', $format_names);
    }
}

// Reviews Calculation
$review_args = [
    'post_type'      => 'book_reviews',
    'posts_per_page' => -1,
    'meta_query'     => [
        [
            'key'     => '_rswpbs_reviewed_book',
            'value'   => $book_id,
            'compare' => '='
        ]
    ]
];
$reviews_query = new WP_Query($review_args);
$total_reviews = $reviews_query->found_posts;
$sum_rating = 0;

if ($reviews_query->have_posts()) {
    while ($reviews_query->have_posts()) {
        $reviews_query->the_post();
        $r_val = get_post_meta(get_the_ID(), '_rswpbs_rating', true);
        $sum_rating += floatval($r_val);
    }
    wp_reset_postdata();
}

$avg_rating = ($total_reviews > 0) ? round($sum_rating / $total_reviews, 1) : 0; 

// 2. Attributes
$show_breadcrumbs = isset($attributes['showBreadcrumbs']) ? $attributes['showBreadcrumbs'] : true;
$show_stats = isset($attributes['showStats']) ? $attributes['showStats'] : true;
$show_badge = isset($attributes['showBadge']) ? $attributes['showBadge'] : true;
$show_review_count = isset($attributes['showReviewCount']) ? $attributes['showReviewCount'] : true;

$badge_text = !empty($attributes['badgeText']) ? $attributes['badgeText'] : '#1 New York Times Bestseller';
$reading_age_label = !empty($attributes['readingAgeLabel']) ? $attributes['readingAgeLabel'] : 'Reading Age';
$sub_title = !empty($attributes['subTitle']) ? $attributes['subTitle'] : ''; 
if (empty($sub_title)) {
    $reading_age_val = get_post_meta($book_id, '_rsbs_book_reading_age', true);
    if ($reading_age_val) {
        $sub_title = esc_html($reading_age_label) . ': ' . $reading_age_val;
    }
}

$formats_title = !empty($attributes['formatsTitle']) ? $attributes['formatsTitle'] : 'Available Formats';
$pages_label = !empty($attributes['pagesLabel']) ? $attributes['pagesLabel'] : 'Pages';
$year_label = !empty($attributes['yearLabel']) ? $attributes['yearLabel'] : 'Year';
$language_label = !empty($attributes['languageLabel']) ? $attributes['languageLabel'] : 'Language';
$review_link_text = !empty($attributes['reviewLinkText']) ? $attributes['reviewLinkText'] : 'Read %s Reviews';

// Colors
$section_bg = isset($attributes['sectionBg']) ? $attributes['sectionBg'] : '';
$primary_color = isset($attributes['primaryColor']) ? $attributes['primaryColor'] : (isset($attributes['titleColor']) ? $attributes['titleColor'] : '');
$secondary_color = isset($attributes['secondaryColor']) ? $attributes['secondaryColor'] : (isset($attributes['textColor']) ? $attributes['textColor'] : '');
$accent_color = isset($attributes['accentColor']) ? $attributes['accentColor'] : '';

$btn_bg = isset($attributes['btnBg']) ? $attributes['btnBg'] : ($accent_color ? $accent_color : '');
$btn_text = isset($attributes['btnText']) ? $attributes['btnText'] : '';
$btn_hover_bg = isset($attributes['btnHoverBg']) ? $attributes['btnHoverBg'] : '';
$btn_hover_text = isset($attributes['btnHoverText']) ? $attributes['btnHoverText'] : '';

// 3. Scoped CSS Custom Properties
$inline_styles = [];
if (!empty($section_bg)) {
    $inline_styles[] = "--awt-book-hero-bg: {$section_bg};";
}
if (!empty($primary_color)) {
    $inline_styles[] = "--awt-book-hero-primary: {$primary_color};";
}
if (!empty($secondary_color)) {
    $inline_styles[] = "--awt-book-hero-secondary: {$secondary_color};";
}
if (!empty($accent_color)) {
    $inline_styles[] = "--awt-book-hero-accent: {$accent_color};";
}
if (!empty($btn_bg)) {
    $inline_styles[] = "--awt-book-hero-btn-bg: {$btn_bg};";
}
if (!empty($btn_text)) {
    $inline_styles[] = "--awt-book-hero-btn-text: {$btn_text};";
}
if (!empty($btn_hover_bg)) {
    $inline_styles[] = "--awt-book-hero-btn-hover-bg: {$btn_hover_bg};";
}
if (!empty($btn_hover_text)) {
    $inline_styles[] = "--awt-book-hero-btn-hover-text: {$btn_hover_text};";
}

$wrapper_attributes = get_block_wrapper_attributes([
    'class' => 'awt-book-hero block-' . esc_attr($block_id),
    'style' => implode(' ', $inline_styles),
    'id'    => $element_id,
]);
?>

<div <?php echo $wrapper_attributes; ?>>
    <?php if ($show_breadcrumbs) : ?>
    <div class="awt-book-hero__breadcrumbs">
        <div class="awt-book-hero__container">
            <nav class="awt-book-hero__breadcrumbs-nav" aria-label="<?php esc_attr_e('Breadcrumb', 'author-website-templates'); ?>">
                <ol class="awt-book-hero__breadcrumbs-list">
                    <li class="awt-book-hero__breadcrumbs-item">
                        <a href="<?php echo esc_url(home_url('/')); ?>" class="awt-book-hero__breadcrumbs-link"><?php esc_html_e('Home', 'author-website-templates'); ?></a>
                    </li>
                    <li class="awt-book-hero__breadcrumbs-sep" aria-hidden="true">
                        <svg viewBox="0 0 640 640" fill="currentColor"><path d="M471.1 297.4C483.6 309.9 483.6 330.2 471.1 342.7L279.1 534.7C266.6 547.2 246.3 547.2 233.8 534.7C221.3 522.2 221.3 501.9 233.8 489.4L403.2 320L233.9 150.6C221.4 138.1 221.4 117.8 233.9 105.3C246.4 92.8 266.7 92.8 279.2 105.3L471.2 297.3z"/></svg>
                    </li>
                    <li class="awt-book-hero__breadcrumbs-item">
                        <a href="<?php echo esc_url(get_post_type_archive_link('book')); ?>" class="awt-book-hero__breadcrumbs-link"><?php esc_html_e('Books', 'author-website-templates'); ?></a>
                    </li>
                    <li class="awt-book-hero__breadcrumbs-sep" aria-hidden="true">
                        <svg viewBox="0 0 640 640" fill="currentColor"><path d="M471.1 297.4C483.6 309.9 483.6 330.2 471.1 342.7L279.1 534.7C266.6 547.2 246.3 547.2 233.8 534.7C221.3 522.2 221.3 501.9 233.8 489.4L403.2 320L233.9 150.6C221.4 138.1 221.4 117.8 233.9 105.3C246.4 92.8 266.7 92.8 279.2 105.3L471.2 297.3z"/></svg>
                    </li>
                    <li class="awt-book-hero__breadcrumbs-item awt-book-hero__breadcrumbs-current" aria-current="page"><?php echo esc_html($title); ?></li>
                </ol>
            </nav>
        </div>
    </div>
    <?php endif; ?>

    <section class="awt-book-hero__section">
        <div class="awt-book-hero__container">
            <div class="awt-book-hero__grid">

                <!-- Cover Column -->
                <div class="awt-book-hero__cover-col">
                    <div class="awt-book-hero__cover-wrap">
                        <div class="awt-book-hero__cover-glow" <?php if ($cover_url) echo 'style="background-image: url(' . esc_url($cover_url) . ');"'; ?>></div>

                        <div class="awt-book-hero__cover-frame">
                            <?php if ($cover_url) : ?>
                                <img src="<?php echo esc_url($cover_url); ?>" alt="<?php echo esc_attr($title); ?>" class="awt-book-hero__cover-img">
                            <?php else : ?>
                                <div class="awt-book-hero__cover-placeholder"><?php esc_html_e('No Image', 'author-website-templates'); ?></div>
                            <?php endif; ?>

                            <?php if ($cover_url) : ?>
                                <a href="<?php echo esc_url($cover_url); ?>" target="_blank" rel="noopener noreferrer" class="awt-book-hero__cover-preview-btn" aria-label="<?php esc_attr_e('View book cover', 'author-website-templates'); ?>">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="currentColor">
                                        <path d="M16 8s-3-5.5-8-5.5S0 8 0 8s3 5.5 8 5.5S16 8 16 8zM1.173 8a13.133 13.133 0 0 1 1.66-2.043C4.12 4.668 5.88 3.5 8 3.5c2.12 0 3.879 1.168 5.168 2.457A13.133 13.133 0 0 1 14.828 8c-.058.087-.122.183-.195.288-.335.48-.83 1.12-1.465 1.755C11.879 11.332 10.119 12.5 8 12.5c-2.12 0-3.879-1.168-5.168-2.457A13.134 13.134 0 0 1 1.172 8z"/>
                                        <path d="M8 5.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5z"/>
                                    </svg>
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if ($show_stats) : ?>
                    <div class="awt-book-hero__stats">
                        <div class="awt-book-hero__stat-item">
                            <span class="awt-book-hero__stat-value"><?php echo esc_html($pages ? $pages : '—'); ?></span>
                            <span class="awt-book-hero__stat-label"><?php echo esc_html($pages_label); ?></span>
                        </div>
                        <div class="awt-book-hero__stat-item">
                            <span class="awt-book-hero__stat-value"><?php echo esc_html($year ? $year : '—'); ?></span>
                            <span class="awt-book-hero__stat-label"><?php echo esc_html($year_label); ?></span>
                        </div>
                        <div class="awt-book-hero__stat-item">
                            <span class="awt-book-hero__stat-value"><?php echo esc_html($language ? $language : '—'); ?></span>
                            <span class="awt-book-hero__stat-label"><?php echo esc_html($language_label); ?></span>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>

                <!-- Content Column -->
                <div class="awt-book-hero__content">
                    <div class="awt-book-hero__header">
                        <?php if ($show_badge && !empty($badge_text)) : ?>
                        <div class="awt-book-hero__badge">
                            <svg class="awt-book-hero__badge-icon" fill="currentColor" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 640"><path d="M208.3 64L432.3 64C458.8 64 480.4 85.8 479.4 112.2C479.2 117.5 479 122.8 478.7 128L528.3 128C554.4 128 577.4 149.6 575.4 177.8C567.9 281.5 514.9 338.5 457.4 368.3C441.6 376.5 425.5 382.6 410.2 387.1C390 415.7 369 430.8 352.3 438.9L352.3 512L416.3 512C434 512 448.3 526.3 448.3 544C448.3 561.7 434 576 416.3 576L224.3 576C206.6 576 192.3 561.7 192.3 544C192.3 526.3 206.6 512 224.3 512L288.3 512L288.3 438.9C272.3 431.2 252.4 416.9 233 390.6C214.6 385.8 194.6 378.5 175.1 367.5C121 337.2 72.2 280.1 65.2 177.6C63.3 149.5 86.2 127.9 112.3 127.9L161.9 127.9C161.6 122.7 161.4 117.5 161.2 112.1C160.2 85.6 181.8 63.9 208.3 63.9zM165.5 176L113.1 176C119.3 260.7 158.2 303.1 198.3 325.6C183.9 288.3 172 239.6 165.5 176zM444 320.8C484.5 297 521.1 254.7 527.3 176L475 176C468.8 236.9 457.6 284.2 444 320.8z"/></svg>
                            <span><?php echo esc_html($badge_text); ?></span>
                        </div>
                        <?php endif; ?>

                        <h1 class="awt-book-hero__title"><?php echo esc_html($title); ?></h1>
                        <?php if ($sub_title) : ?>
                        <p class="awt-book-hero__tagline"><?php echo esc_html($sub_title); ?></p>
                        <?php endif; ?>
                    </div>

                    <?php if ($show_review_count) : ?>
                    <div class="awt-book-hero__rating">
                        <div class="awt-book-hero__stars">
                            <?php 
                                $stars = ($avg_rating > 0) ? round($avg_rating) : 0;
                                for ($i = 0; $i < 5; $i++) {
                                    if ($i < $stars) {
                                        echo '<svg class="awt-book-hero__star awt-book-hero__star--active" fill="currentColor" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 640"><path d="M341.5 45.1C337.4 37.1 329.1 32 320.1 32C311.1 32 302.8 37.1 298.7 45.1L225.1 189.3L65.2 214.7C56.3 216.1 48.9 222.4 46.1 231C43.3 239.6 45.6 249 51.9 255.4L166.3 369.9L141.1 529.8C139.7 538.7 143.4 547.7 150.7 553C158 558.3 167.6 559.1 175.7 555L320.1 481.6L464.4 555C472.4 559.1 482.1 558.3 489.4 553C496.7 547.7 500.4 538.8 499 529.8L473.7 369.9L588.1 255.4C594.5 249 596.7 239.6 593.9 231C591.1 222.4 583.8 216.1 574.8 214.7L415 189.3L341.5 45.1z"/></svg>';
                                    } else {
                                        echo '<svg class="awt-book-hero__star awt-book-hero__star--inactive" fill="currentColor" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 640"><path d="M341.5 45.1C337.4 37.1 329.1 32 320.1 32C311.1 32 302.8 37.1 298.7 45.1L225.1 189.3L65.2 214.7C56.3 216.1 48.9 222.4 46.1 231C43.3 239.6 45.6 249 51.9 255.4L166.3 369.9L141.1 529.8C139.7 538.7 143.4 547.7 150.7 553C158 558.3 167.6 559.1 175.7 555L320.1 481.6L464.4 555C472.4 559.1 482.1 558.3 489.4 553C496.7 547.7 500.4 538.8 499 529.8L473.7 369.9L588.1 255.4C594.5 249 596.7 239.6 593.9 231C591.1 222.4 583.8 216.1 574.8 214.7L415 189.3L341.5 45.1z"/></svg>';
                                    }
                                }
                            ?>
                        </div>
                        <a href="#reviews" class="awt-book-hero__reviews-link">
                            <?php printf(esc_html($review_link_text), number_format($total_reviews)); ?>    
                        </a>
                    </div>
                    <?php endif; ?>

                    <div class="awt-book-hero__description">
                        <?php echo wp_kses_post($description); ?>
                    </div>

                    <!-- Pricing & Actions Box -->
                    <div class="awt-book-hero__actions">
                        <div class="awt-book-hero__pricing-box">
                            <?php 
                            $regular_price_clean = '';
                            $sale_price_clean = '';
                            $has_sale = false;
                            $savings_pct = 0;

                            if (function_exists('rswpbs_get_linked_product')) {
                                $linked_product = rswpbs_get_linked_product();
                                if ($linked_product) {
                                    $regular_price = $linked_product->get_regular_price();
                                    $sale_price = $linked_product->get_sale_price();

                                    if ('' !== $regular_price && null !== $regular_price) {
                                        $has_sale = $sale_price && $sale_price < $regular_price;
                                        $regular_price_clean = number_format((float) $regular_price, 2);
                                        $sale_price_clean = $sale_price ? number_format((float) $sale_price, 2) : '';

                                        if ($has_sale) {
                                            $savings_pct = round((($regular_price - $sale_price) / $regular_price) * 100);
                                        }
                                    }
                                }
                            }

                            if (!empty($regular_price_clean)) : ?>
                                <div class="awt-book-hero__pricing">
                                    <?php if ($has_sale) : ?>
                                        <span class="awt-book-hero__price-sale"><?php echo esc_html($sale_price_clean); ?></span>
                                        <span class="awt-book-hero__price-regular"><?php echo esc_html($regular_price_clean); ?></span>
                                        <span class="awt-book-hero__price-badge"><?php esc_html_e('Save', 'author-website-templates'); ?> <?php echo esc_html($savings_pct); ?>%</span>
                                    <?php else: ?>
                                        <span class="awt-book-hero__price-sale"><?php echo esc_html($regular_price_clean); ?></span>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>

                            <div class="awt-book-hero__buttons">
                                <?php 
                                echo shortcode_exists('rswpbs_book_cart') ? do_shortcode('[rswpbs_book_cart/]') : '';

                                if ($buy_btn_link) : ?>
                                <a target="_blank" rel="noopener noreferrer" href="<?php echo esc_url($buy_btn_link); ?>" class="awt-book-hero__buy-btn">
                                    <?php echo esc_html($buy_btn_text); ?>
                                </a>
                                <?php endif; ?>
                                
                                <?php 
                                if (!empty($stores_list) && is_array($stores_list)) {
                                    foreach ($stores_list as $store) {
                                        $store_name = isset($store['website_name']) ? $store['website_name'] : 'Store';
                                        $store_url = isset($store['book_url']) ? $store['book_url'] : '#';
                                        echo '<a target="_blank" rel="noopener noreferrer" href="' . esc_url($store_url) . '" class="awt-book-hero__store-btn">';
                                        echo esc_html($store_name);
                                        echo '</a>';
                                    }
                                }
                                ?>
                            </div>
                        </div>
                    </div>

                    <!-- Retailers / Available Formats -->
                    <?php if (!empty($formats_data) && is_array($formats_data)) : ?>
                    <div class="awt-book-hero__retailers">
                        <h3 class="awt-book-hero__formats-title"><?php echo esc_html($formats_title); ?></h3>
                        <ul class="awt-book-hero__formats-list">
                            <?php foreach ($formats_data as $format) : 
                                $f_name = !empty($format['name']) ? $format['name'] : '';
                                $f_price = !empty($format['price']) ? $format['price'] : '';
                                $f_link = !empty($format['link']) ? $format['link'] : '';
                                $has_format_link = !empty($f_link) && $f_link !== '#';
                            ?>
                            <li class="awt-book-hero__format-item">
                                <a target="_blank" rel="noopener noreferrer" href="<?php echo esc_url($f_link ? $f_link : '#'); ?>" class="awt-book-hero__format-link <?php echo !$has_format_link ? 'awt-book-hero__format-link--disabled' : ''; ?>">
                                    <div class="awt-book-hero__format-info">
                                        <svg class="awt-book-hero__format-icon" fill="currentColor" viewBox="0 0 512 512">
                                            <path d="M256 512A256 256 0 1 0 256 0a256 256 0 1 0 0 512zM369 209L241 337c-9.4 9.4-24.6 9.4-33.9 0l-64-64c-9.4-9.4-9.4-24.6 0-33.9s24.6-9.4 33.9 0l47 47L335 175c9.4-9.4 24.6-9.4 33.9 0s9.4 24.6 0 33.9z"/>
                                        </svg>
                                        <span class="awt-book-hero__format-name"><?php echo esc_html($f_name); ?></span>
                                    </div>
                                    <div class="awt-book-hero__format-meta">
                                        <?php if ($f_price) : ?>
                                            <span class="awt-book-hero__format-price"><?php echo esc_html($f_price); ?></span>
                                        <?php endif; ?>
                                        <?php if ($has_format_link) : ?>
                                        <svg class="awt-book-hero__format-arrow" fill="currentColor" viewBox="0 0 320 512">
                                            <path d="M310.6 233.4c12.5 12.5 12.5 32.8 0 45.3l-192 192c-12.5 12.5-32.8 12.5-45.3 0s-12.5-32.8 0-45.3L242.7 256 73.4 86.6c-12.5-12.5-12.5-32.8 0-45.3s32.8-12.5 45.3 0l192 192z"/>
                                        </svg>
                                        <?php endif; ?>
                                    </div>
                                </a>
                            </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    <?php endif; ?>

                </div>
            </div>
        </div>
    </section>
</div>
