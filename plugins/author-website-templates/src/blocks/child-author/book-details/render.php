<?php
/**
 * Book Details Block - Server-Side Render
 * 
 * Displays comprehensive book information with a 2-column layout.
 * 
 * @package Author_Website_Templates
 * @since 1.0.9
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Extract block attributes
$show_gallery     = isset($attributes['showGallery']) ? (bool) $attributes['showGallery'] : true;
$show_meta        = isset($attributes['showMeta']) ? (bool) $attributes['showMeta'] : true;
$show_buy_buttons = isset($attributes['showBuyButtons']) ? (bool) $attributes['showBuyButtons'] : true;
$show_description = isset($attributes['showDescription']) ? (bool) $attributes['showDescription'] : true;
$show_price       = isset($attributes['showPrice']) ? (bool) $attributes['showPrice'] : true;
$show_formats     = isset($attributes['showFormats']) ? (bool) $attributes['showFormats'] : true;
$details_style    = isset($attributes['detailsStyle']) ? sanitize_text_field($attributes['detailsStyle']) : 'fun';

// Design attributes
$section_bg_color = isset($attributes['sectionBgColor']) ? sanitize_hex_color($attributes['sectionBgColor']) : '#FFFDF5';
$title_color      = isset($attributes['titleColor']) ? sanitize_hex_color($attributes['titleColor']) : '#264653';
$accent_color     = isset($attributes['accentColor']) ? sanitize_hex_color($attributes['accentColor']) : '#EF476F';
$btn_bg_color     = isset($attributes['btnBgColor']) ? sanitize_hex_color($attributes['btnBgColor']) : '#FFD166';

// Label attributes
$label_back        = isset($attributes['labelBack']) ? $attributes['labelBack'] : __('Back to All Books', 'author-website-templates');
$label_latest      = isset($attributes['labelLatest']) ? $attributes['labelLatest'] : __('Latest Release!', 'author-website-templates');
$label_illustrated = isset($attributes['labelIllustrated']) ? $attributes['labelIllustrated'] : __('Illustrated by', 'author-website-templates');
$label_order       = isset($attributes['labelOrder']) ? $attributes['labelOrder'] : __('Order Your Copy!', 'author-website-templates');
$label_peek        = isset($attributes['labelPeek']) ? $attributes['labelPeek'] : __('A Peek Inside!', 'author-website-templates');
$label_about       = isset($attributes['labelAbout']) ? $attributes['labelAbout'] : __('About the Book', 'author-website-templates');
$label_details     = isset($attributes['labelDetails']) ? $attributes['labelDetails'] : __('Book Details', 'author-website-templates');

// Get current post ID and check context
$book_id = null;
if (!empty($attributes['bookId'])) {
    $book_id = intval($attributes['bookId']);
} elseif (is_singular('book')) {
    $book_id = get_the_ID();
}

$book_data = [];

// Show placeholder if no Book ID is found
if (!$book_id && !(defined('REST_REQUEST') && REST_REQUEST) && !is_admin()) {
    if (current_user_can('edit_posts')) {
        echo '<div class="awt-placeholder" style="padding: 1rem; background-color: #fefce8; border: 1px solid #fef08a; color: #854d0e; border-radius: 0.5rem; text-align: center;">';
        echo '<strong>' . esc_html__('Note:', 'author-website-templates') . '</strong> ' . esc_html__('Please provide a Book ID in the block settings or utilize this block on a Book single page.', 'author-website-templates');
        echo '</div>';
    }
    return;
}

$target_post = get_post($book_id);
$is_book     = $target_post && $target_post->post_type === 'book';
$is_allowed  = false;

if ($is_book) {
    if ($target_post->post_status === 'publish') {
        $is_allowed = true;
    } elseif (is_user_logged_in() && current_user_can('read_post', $book_id)) {
        $is_allowed = true;
    }
}

$use_placeholder = !$is_allowed || is_admin() || (defined('REST_REQUEST') && REST_REQUEST);

if (!$use_placeholder) {
    // Title & Cover
    $book_data['title']     = get_the_title($book_id);
    $book_data['cover_url'] = get_the_post_thumbnail_url($book_id, 'large');

    // Author/Illustrator Logic
    $author_terms = get_the_terms($book_id, 'book-author');
    $author_name = '';
    if ($author_terms && !is_wp_error($author_terms)) {
        $author_name = $author_terms[0]->name;
    } else {
        $author_name = get_post_meta($book_id, '_rsbs_book_translator', true);
    }
    $book_data['author_name'] = empty($author_name) ? __('Unknown Author', 'author-website-templates') : $author_name;

    // Description
    $description = get_post_meta($book_id, '_rsbs_short_description', true);
    if (empty($description)) {
        $description = get_the_content(null, false, $book_id);
    }
    if (empty($description)) {
        $description = get_the_excerpt($book_id);
    }
    $book_data['description'] = $description;

    // Buy Buttons
    $book_data['primary_btn_text']   = get_post_meta($book_id, '_rsbs_buy_btn_text', true);
    $book_data['primary_btn_link']   = get_post_meta($book_id, '_rsbs_buy_btn_link', true);
    $book_data['additional_stores']  = get_post_meta($book_id, 'rswpbs_also_available_website_list', true);

    // Price
    $book_data['regular_price'] = get_post_meta($book_id, '_rsbs_book_price', true);
    $book_data['sale_price']    = get_post_meta($book_id, '_rsbs_book_sale_price', true);
    
    $currenySign = get_option('rswpbs_price_currency', '$');
    if (null === $currenySign) {
        $currenySign = '$';
    }

    // Formats
    $book_data['formats'] = get_post_meta($book_id, 'rswpbs_book_formats', true);

    // Gallery
    $book_data['gallery_images'] = get_post_meta($book_id, 'rswpbs_book_sample_content', true);

    // Book Details Fields
    $book_info_fields = [];
    if (function_exists('rswpbs_get_book_availability_status')) {
        $book_info_fields['availability'] = [
            'value' => rswpbs_get_book_availability_status($book_id),
            'label' => function_exists('rswpbs_static_text_availability') ? rswpbs_static_text_availability() : __('Availability:', 'author-website-templates'),
        ];
    }
    if (function_exists('rswpbs_get_book_categories')) {
        $book_info_fields['categories'] = [
            'value'  => rswpbs_get_book_categories($book_id),
            'label'  => function_exists('rswpbs_static_text_categories') ? rswpbs_static_text_categories() : __('Categories:', 'author-website-templates'),
            'escape' => 'wp_kses_post',
        ];
    }
    if (function_exists('rswpbs_get_book_publish_date')) {
        $book_info_fields['publish_date'] = [
            'value' => rswpbs_get_book_publish_date($book_id),
            'label' => function_exists('rswpbs_static_text_publish_date') ? rswpbs_static_text_publish_date() : __('Publish Date:', 'author-website-templates'),
        ];
    }
    if (function_exists('rswpbs_get_book_pages')) {
        $book_info_fields['pages'] = [
            'value' => rswpbs_get_book_pages($book_id),
            'label' => function_exists('rswpbs_static_text_total_pages') ? rswpbs_static_text_total_pages() : __('Total Pages:', 'author-website-templates'),
        ];
    }
    if (function_exists('rswpbs_get_book_isbn')) {
        $book_info_fields['isbn'] = [
            'value' => rswpbs_get_book_isbn($book_id),
            'label' => function_exists('rswpbs_static_text_isbn') ? rswpbs_static_text_isbn() : __('ISBN:', 'author-website-templates'),
        ];
    }
    if (function_exists('rswpbs_get_book_format')) {
        $book_info_fields['format'] = [
            'value' => rswpbs_get_book_format($book_id),
            'label' => function_exists('rswpbs_static_text_format') ? rswpbs_static_text_format() : __('Format:', 'author-website-templates'),
        ];
    }
    if (function_exists('rswpbs_get_book_language')) {
        $book_info_fields['language'] = [
            'value' => rswpbs_get_book_language($book_id),
            'label' => function_exists('rswpbs_static_text_language') ? rswpbs_static_text_language() : __('Language:', 'author-website-templates'),
        ];
    }

    $book_data['details'] = $book_info_fields;

} else {
    // Editor Placeholder Data
    $currenySign = '$';
    $book_data = [
        'title'             => __('The Magical Adventure', 'author-website-templates'),
        'cover_url'         => RSWPTHEMES_AWT_PLUGIN_URL . 'includes/assets/images/book-placeholder.png',
        'author_name'       => 'Jane Doe',
        'description'       => __('Join our hero on an incredible journey through magical lands. Perfect for young readers!', 'author-website-templates'),
        'primary_btn_text'  => __('Buy Now', 'author-website-templates'),
        'primary_btn_link'  => '#',
        'additional_stores' => [
            ['website_name' => 'Amazon', 'book_url' => '#'],
            ['website_name' => 'Barnes & Noble', 'book_url' => '#']
        ],
        'regular_price'     => '$19.99',
        'sale_price'        => '$14.99',
        'formats'           => [
            ['name' => 'Hardcover', 'price' => '$19.99', 'link' => '#'],
            ['name' => 'Kindle', 'price' => '$9.99', 'link' => '#']
        ],
        'gallery_images'    => [
            ['upload_image' => RSWPTHEMES_AWT_PLUGIN_URL . 'includes/assets/images/book-placeholder.png'],
            ['upload_image' => RSWPTHEMES_AWT_PLUGIN_URL . 'includes/assets/images/book-placeholder.png']
        ],
        'details'           => [
            'availability' => ['value' => 'In Stock', 'label' => __('Availability:', 'author-website-templates')],
            'categories'   => ['value' => 'Fantasy, Adventure', 'label' => __('Categories:', 'author-website-templates'), 'escape' => 'wp_kses_post'],
            'publish_date' => ['value' => '2024-01-12', 'label' => __('Publish Date:', 'author-website-templates')],
            'pages'        => ['value' => '32', 'label' => __('Total Pages:', 'author-website-templates')],
            'isbn'         => ['value' => '978-1234567890', 'label' => __('ISBN:', 'author-website-templates')],
            'format'       => ['value' => 'Hardcover', 'label' => __('Format:', 'author-website-templates')],
            'language'     => ['value' => 'English', 'label' => __('Language:', 'author-website-templates')],
        ]
    ];
}

if (empty($book_data['cover_url'])) {
    $book_data['cover_url'] = RSWPTHEMES_AWT_PLUGIN_URL . 'includes/assets/images/book-placeholder.png';
}

$books_archive_url = get_post_type_archive_link('book');

// CSS Variables for Container
$styles = [];
if (!empty($section_bg_color)) {
    $styles[] = '--awt-book-details-bg: ' . $section_bg_color;
}
if (!empty($title_color)) {
    $styles[] = '--awt-book-details-title-color: ' . $title_color;
}
if (!empty($accent_color)) {
    $styles[] = '--awt-book-details-accent-color: ' . $accent_color;
}
if (!empty($btn_bg_color)) {
    $styles[] = '--awt-book-details-btn-bg: ' . $btn_bg_color;
}

$inline_style = !empty($styles) ? ' style="' . esc_attr(implode('; ', $styles)) . '"' : '';
$root_classes = 'awt-child-book-details awt-child-book-details--' . sanitize_html_class($details_style);
?>

<div class="<?php echo esc_attr($root_classes); ?>"<?php echo $inline_style; ?>>
    <div class="awt-child-book-details__container">
        
        <?php if (!$use_placeholder && $books_archive_url): ?>
            <a href="<?php echo esc_url($books_archive_url); ?>" class="awt-child-book-details__back-link">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path></svg>
                <?php echo esc_html($label_back); ?>
            </a>
        <?php endif; ?>

        <div class="awt-child-book-details__grid">
            
            <!-- Media & Left Column -->
            <div class="awt-child-book-details__media">
                <div class="awt-child-book-details__cover-wrap">
                    <img src="<?php echo esc_url($book_data['cover_url']); ?>" 
                         alt="<?php echo esc_attr(sprintf(__('Book cover for %s', 'author-website-templates'), $book_data['title'])); ?>" 
                         class="awt-child-book-details__cover">
                </div>

                <?php if ($show_gallery && !empty($book_data['gallery_images'])): 
                    $valid_images = [];
                    if (is_array($book_data['gallery_images'])) {
                        foreach ($book_data['gallery_images'] as $img) {
                            if (is_array($img) && !empty($img['upload_image'])) {
                                $valid_images[] = $img['upload_image'];
                            } elseif (is_string($img) && !empty($img)) {
                                $valid_images[] = $img;
                            }
                        }
                    }
                ?>
                    <?php if (!empty($valid_images)): ?>
                        <div class="awt-child-book-details__gallery">
                            <h4 class="awt-child-book-details__gallery-title">
                                <?php echo esc_html($label_peek); ?>
                            </h4>
                            <div class="awt-child-book-details__gallery-grid">
                                <?php foreach ($valid_images as $img_url): ?>
                                    <img src="<?php echo esc_url($img_url); ?>" alt="<?php esc_attr_e('Interior art preview', 'author-website-templates'); ?>" class="awt-child-book-details__gallery-thumb">
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>

                <?php if ($show_formats && !empty($book_data['formats']) && is_array($book_data['formats'])): ?>
                    <div class="awt-child-book-details__formats">
                        <div class="awt-child-book-details__formats-grid">
                            <?php foreach ($book_data['formats'] as $format):
                                $format_name  = isset($format['name']) ? $format['name'] : (isset($format['format_name']) ? $format['format_name'] : '');
                                $format_price = isset($format['price']) ? $format['price'] : (isset($format['format_price']) ? $format['format_price'] : '');
                                $format_link  = isset($format['link']) ? $format['link'] : '#';
                                if (empty($format_name)) continue;
                            ?>
                                <a href="<?php echo esc_url($format_link); ?>" class="awt-child-book-details__format-card" target="_blank" rel="noopener">
                                    <div class="awt-child-book-details__format-name"><?php echo esc_html($format_name); ?></div>
                                    <?php if (!empty($format_price)): ?>
                                        <div class="awt-child-book-details__format-price"><?php echo esc_html($format_price); ?></div>
                                    <?php endif; ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Content & Right Column -->
            <div class="awt-child-book-details__content">
                <div>
                    <span class="awt-child-book-details__badge">
                        <?php echo esc_html($label_latest); ?>
                    </span>
                    <h1 class="awt-child-book-details__title">
                        <?php echo esc_html($book_data['title']); ?>
                    </h1>
                    <p class="awt-child-book-details__author">
                        <?php echo esc_html(sprintf('%s %s', $label_illustrated, $book_data['author_name'])); ?>
                    </p>

                    <?php if ($show_price && (!empty($book_data['regular_price']) || !empty($book_data['sale_price']))): ?>
                        <div class="awt-child-book-details__price-wrap">
                            <?php if (!empty($book_data['sale_price'])): ?>
                                <span class="awt-child-book-details__price-regular">
                                    <?php echo esc_html($currenySign . str_replace('$', '', $book_data['regular_price'])); ?>
                                </span>
                                <span class="awt-child-book-details__price-sale">
                                    <?php echo esc_html($currenySign . str_replace('$', '', $book_data['sale_price'])); ?>
                                </span>
                            <?php else: ?>
                                <span class="awt-child-book-details__price-sale">
                                    <?php echo esc_html($currenySign . str_replace('$', '', $book_data['regular_price'])); ?>
                                </span>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <?php if ($show_buy_buttons && (!empty($book_data['primary_btn_link']) || !empty($book_data['additional_stores']))): ?>
                    <div class="awt-child-book-details__buy-box">
                        <h3 class="awt-child-book-details__buy-title">
                            <?php echo esc_html($label_order); ?>
                        </h3>
                        <div class="awt-child-book-details__buy-grid">
                            <?php if (!empty($book_data['primary_btn_link'])): ?>
                                <a href="<?php echo esc_url($book_data['primary_btn_link']); ?>" 
                                   class="awt-child-book-details__buy-btn awt-child-book-details__buy-btn--primary" 
                                   target="_blank" rel="noopener">
                                    <?php echo esc_html(!empty($book_data['primary_btn_text']) ? $book_data['primary_btn_text'] : __('Buy Now', 'author-website-templates')); ?>
                                </a>
                            <?php endif; ?>

                            <?php if (!empty($book_data['additional_stores']) && is_array($book_data['additional_stores'])): ?>
                                <?php foreach ($book_data['additional_stores'] as $store):
                                    $store_name = isset($store['website_name']) ? $store['website_name'] : '';
                                    $store_url  = isset($store['book_url']) ? $store['book_url'] : '';
                                    if (empty($store_name) || empty($store_url)) continue;
                                ?>
                                    <a href="<?php echo esc_url($store_url); ?>" 
                                       class="awt-child-book-details__buy-btn awt-child-book-details__buy-btn--store" 
                                       target="_blank" rel="noopener">
                                        <?php echo esc_html($store_name); ?>
                                    </a>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($show_description && !empty($book_data['description'])): ?>
                    <div class="awt-child-book-details__section">
                        <h3 class="awt-child-book-details__section-title">
                            <?php echo esc_html($label_about); ?>
                        </h3>
                        <div class="awt-child-book-details__description">
                            <?php echo wpautop(wp_kses_post($book_data['description'])); ?>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($show_meta && !empty($book_data['details'])): ?>
                    <div class="awt-child-book-details__section">
                        <h3 class="awt-child-book-details__section-title">
                            <?php echo esc_html($label_details); ?>
                        </h3>
                        <ul class="awt-child-book-details__specs-table">
                            <?php foreach ($book_data['details'] as $key => $field): 
                                $value = $field['value'] ?? '';
                                if (empty($value)) continue;

                                if (isset($field['escape']) && $field['escape'] === 'wp_kses_post') {
                                    $value = wp_kses_post($value);
                                } elseif (!isset($field['escape']) || $field['escape'] === 'esc_html') {
                                    $value = esc_html($value);
                                }
                            ?>
                                <li class="awt-child-book-details__spec-row">
                                    <span class="awt-child-book-details__spec-label"><?php echo esc_html($field['label']); ?></span>
                                    <span class="awt-child-book-details__spec-value"><?php echo $value; ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

            </div>

        </div>
    </div>
</div>