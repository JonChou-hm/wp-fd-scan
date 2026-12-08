<?php
/**
 * Render Book Gallery [Author Pro] Block
 * Pure Semantic HTML and BEM Architecture with awt- prefix
 *
 * @var array $attributes Block attributes.
 * @var array $content Block content.
 * @var array $block Block instance.
 */

$items_per_page = isset($attributes['itemsPerPage']) ? (int) $attributes['itemsPerPage'] : 12;
$book_page_url  = isset($attributes['bookPageUrl']) ? $attributes['bookPageUrl'] : '';
$show_sidebar   = isset($attributes['showSidebar']) ? (bool) $attributes['showSidebar'] : true;

$is_editor = (defined('REST_REQUEST') && REST_REQUEST) || (isset($_REQUEST['context']) && $_REQUEST['context'] === 'edit');

// Back Link Logic
$back_link = !empty($book_page_url) ? esc_url($book_page_url) : get_post_type_archive_link('book');

// Filter Visibility
$show_search     = isset($attributes['showSearch']) ? (bool) $attributes['showSearch'] : true;
$show_genre      = isset($attributes['showFilterGenre']) ? (bool) $attributes['showFilterGenre'] : true;
$show_author     = isset($attributes['showFilterAuthor']) ? (bool) $attributes['showFilterAuthor'] : true;
$show_series     = isset($attributes['showFilterSeries']) ? (bool) $attributes['showFilterSeries'] : true;
$show_format     = isset($attributes['showFilterFormat']) ? (bool) $attributes['showFilterFormat'] : true;
$show_language   = isset($attributes['showFilterLanguage']) ? (bool) $attributes['showFilterLanguage'] : true;
$show_publisher  = isset($attributes['showFilterPublisher']) ? (bool) $attributes['showFilterPublisher'] : true;
$show_isbn       = isset($attributes['showFilterISBN']) ? (bool) $attributes['showFilterISBN'] : true;
$show_price      = isset($attributes['showFilterPrice']) ? (bool) $attributes['showFilterPrice'] : true;
$show_year       = isset($attributes['showFilterYear']) ? (bool) $attributes['showFilterYear'] : true;
$show_age        = isset($attributes['showFilterAge']) ? (bool) $attributes['showFilterAge'] : true;
$show_rating     = isset($attributes['showFilterRating']) ? (bool) $attributes['showFilterRating'] : true;
$show_sorting    = isset($attributes['showSorting']) ? (bool) $attributes['showSorting'] : true;
$pagination_type = isset($attributes['paginationType']) ? $attributes['paginationType'] : 'numbers';
$columns         = isset($attributes['columns']) ? (int) $attributes['columns'] : 3;

$block_id   = isset($attributes['blockId']) ? $attributes['blockId'] : '';
$anchor     = isset($attributes['anchor']) ? $attributes['anchor'] : '';
$element_id = !empty($anchor) ? $anchor : $block_id;
if (empty($element_id)) {
    $element_id = 'awt-book-gallery-' . uniqid();
}

// SVGs
$icon_star        = '<svg class="awt-book-gallery__star-icon" fill="currentColor" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 640" aria-hidden="true"><path d="M341.5 45.1C337.4 37.1 329.1 32 320.1 32C311.1 32 302.8 37.1 298.7 45.1L225.1 189.3L65.2 214.7C56.3 216.1 48.9 222.4 46.1 231C43.3 239.6 45.6 249 51.9 255.4L166.3 369.9L141.1 529.8C139.7 538.7 143.4 547.7 150.7 553C158 558.3 167.6 559.1 175.7 555L320.1 481.6L464.4 555C472.4 559.1 482.1 558.3 489.4 553C496.7 547.7 500.4 538.8 499 529.8L473.7 369.9L588.1 255.4C594.5 249 596.7 239.6 593.9 231C591.1 222.4 583.8 216.1 574.8 214.7L415 189.3L341.5 45.1z"/></svg>';
$icon_search      = '<span class="awt-book-gallery__search-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg></span>';
$icon_chevron_up  = '<svg class="awt-book-gallery__dropdown-arrow" fill="currentColor" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 640" aria-hidden="true"><path d="M297.4 169.4C309.9 156.9 330.2 156.9 342.7 169.4L534.7 361.4C547.2 373.9 547.2 394.2 534.7 406.7C522.2 419.2 501.9 419.2 489.4 406.7L320 237.3L150.6 406.6C138.1 419.1 117.8 419.1 105.3 406.6C92.8 394.1 92.8 373.8 105.3 361.3L297.3 169.3z"/></svg>';
$icon_arrow_left  = '<svg class="awt-book-gallery__pagination-arrow" fill="currentColor" viewBox="0 0 448 512" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><path d="M9.4 233.4c-12.5 12.5-12.5 32.8 0 45.3l160 160c12.5 12.5 32.8 12.5 45.3 0s12.5-32.8 0-45.3L109.2 288 416 288c17.7 0 32-14.3 32-32s-14.3-32-32-32l-306.7 0L214.6 118.6c12.5-12.5 12.5-32.8 0-45.3s-32.8-12.5-45.3 0l-160 160z"/></svg>';
$icon_arrow_right = '<svg class="awt-book-gallery__pagination-arrow" fill="currentColor" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 640" aria-hidden="true"><path d="M471.1 297.4C483.6 309.9 483.6 330.2 471.1 342.7L279.1 534.7C266.6 547.2 246.3 547.2 233.8 534.7C221.3 522.2 221.3 501.9 233.8 489.4L403.2 320L233.9 150.6C221.4 138.1 221.4 117.8 233.9 105.3C246.4 92.8 266.7 92.8 279.2 105.3L471.2 297.3z"/></svg>';
$icon_pen         = '<svg class="awt-book-gallery__author-icon" fill="currentColor" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 640" aria-hidden="true"><path d="M432.5 82.3L382.4 132.4L507.7 257.7L557.8 207.6C579.7 185.7 579.7 150.3 557.8 128.4L511.7 82.3C489.8 60.4 454.4 60.4 432.5 82.3zM343.3 161.2L342.8 161.3L198.7 204.5C178.8 210.5 163 225.7 156.4 245.5L67.8 509.8C64.9 518.5 65.9 528 70.3 535.8L225.7 380.4C224.6 376.4 224.1 372.3 224.1 368C224.1 341.5 245.6 320 272.1 320C298.6 320 320.1 341.5 320.1 368C320.1 394.5 298.6 416 272.1 416C267.8 416 263.6 415.4 259.7 414.4L104.3 569.7C112.1 574.1 121.5 575.1 130.3 572.2L394.6 483.6C414.3 477 429.6 461.2 435.6 441.3L478.8 297.2L478.9 296.7L343.4 161.2z"/></svg>';
$icon_sliders     = '<svg class="awt-book-gallery__filter-toggle-icon" fill="currentColor" viewBox="0 0 512 512" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><path d="M0 416c0 17.7 14.3 32 32 32l54.7 0c12.3 28.3 40.5 48 73.3 48s61-19.7 73.3-48L480 448c17.7 0 32-14.3 32-32s-14.3-32-32-32l-246.7 0c-12.3-28.3-40.5-48-73.3-48s-61 19.7-73.3 48L32 384c-17.7 0-32 14.3-32 32zm192 0a32 32 0 1 0 -64 0 32 32 0 1 0 64 0zM384 256a32 32 0 1 0 -64 0 32 32 0 1 0 64 0zM512 128c0-17.7-14.3-32-32-32l-54.7 0c-12.3-28.3-40.5-48-73.3-48s-61 19.7-73.3 48L32 96C14.3 96 0 110.3 0 128s14.3 32 32 32l246.7 0c12.3 28.3 40.5 48 73.3 48s61-19.7 73.3-48L480 160c17.7 0 32-14.3 32-32zM160 256a32 32 0 1 0 0-64 32 32 0 1 0 0 64z"/></svg>';
$icon_x_mark      = '<svg class="awt-book-gallery__close-icon" fill="currentColor" viewBox="0 0 384 512" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><path d="M342.6 150.6c12.5-12.5 12.5-32.8 0-45.3s-32.8-12.5-45.3 0L192 210.7 86.6 105.4c-12.5-12.5-32.8-12.5-45.3 0s-12.5 32.8 0 45.3L146.7 256 41.4 361.4c-12.5 12.5-12.5 32.8 0 45.3s32.8 12.5 45.3 0L192 301.3 297.4 406.6c12.5 12.5 32.8 12.5 45.3 0s12.5-32.8 0-45.3L237.3 256 342.6 150.6z"/></svg>';

// Context Detection
$current_tax     = '';
$current_term_id = '';

$queried_object = get_queried_object();
if ($queried_object instanceof WP_Term) {
    if ($queried_object->taxonomy === 'book-category') {
        $current_tax     = 'book-category';
        $current_term_id = $queried_object->term_id;
    } elseif ($queried_object->taxonomy === 'book-author') {
        $current_tax     = 'book-author';
        $current_term_id = $queried_object->term_id;
    } elseif ($queried_object->taxonomy === 'book-series') {
        $current_tax     = 'book-series';
        $current_term_id = $queried_object->term_id;
    }
}

// Initial Query for SSR / SEO
$paged = (get_query_var('paged')) ? get_query_var('paged') : 1;
$args = array(
    'post_type'      => 'book',
    'posts_per_page' => $items_per_page,
    'post_status'    => 'publish',
    'paged'          => $paged,
);

if (!empty($current_tax) && !empty($current_term_id)) {
    $args['tax_query'] = array(
        array(
            'taxonomy' => $current_tax,
            'field'    => 'term_id',
            'terms'    => $current_term_id,
        )
    );
}
$book_query   = new WP_Query($args);
$total_books  = (int) $book_query->found_posts;
$start_result = $total_books > 0 ? ($paged - 1) * $items_per_page + 1 : 0;
$end_result   = min($paged * $items_per_page, $total_books);

$wrapper_attributes = get_block_wrapper_attributes([
    'class' => 'awt-book-gallery',
    'id'    => $element_id,
    'style' => "--awt-book-gallery-columns: {$columns};",
]);

// Helper to get Unique Meta Values (for filters)
if (!function_exists('awt_get_meta_options')) {
    function awt_get_meta_options($key) {
        global $wpdb;
        $results = $wpdb->get_col($wpdb->prepare("
            SELECT DISTINCT meta_value FROM $wpdb->postmeta 
            WHERE meta_key = %s AND meta_value != ''
        ", $key));
        return $results ? $results : [];
    }
}

// Helper to Render Multi-Select Dropdown with BEM
if (!function_exists('awt_render_dropdown_filter')) {
    function awt_render_dropdown_filter($label, $name, $options, $placeholder = 'Search...', $icon_chevron = '') {
        $key = uniqid();
        $normalized_options = [];
        
        if (!empty($options)) {
             $first = reset($options);
             if (is_array($first) && isset($first['value']) && isset($first['label'])) {
                 $normalized_options = $options;
             } elseif (is_object($first) && isset($first->term_id)) {
                 foreach ($options as $term) {
                      $normalized_options[] = [
                          'value' => $term->term_id,
                          'label' => $term->name,
                          'count' => $term->count
                      ];
                 }
             } elseif (!is_array($first) && !is_object($first)) {
                 $is_assoc = array_keys($options) !== range(0, count($options) - 1);
                 foreach ($options as $k => $v) {
                     if ($is_assoc) {
                         $normalized_options[] = ['value' => $k, 'label' => $v];
                     } else {
                         $normalized_options[] = ['value' => $v, 'label' => $v];
                     }
                 }
             }
        }
        ?>
        <div class="awt-book-gallery__dropdown" id="dropdown-<?php echo esc_attr($key); ?>">
            <label class="awt-book-gallery__dropdown-label awt-book-gallery__filter-label"><?php echo esc_html($label); ?></label>

            <button type="button" class="awt-book-gallery__dropdown-btn awt-book-gallery__dropdown-trigger" aria-haspopup="listbox" aria-expanded="false">
                <span class="awt-book-gallery__dropdown-text select-label"><?php printf(esc_html__('Select %s', 'author-website-templates'), esc_html($label)); ?></span>
                <span class="awt-book-gallery__dropdown-icon dropdown-icon">
                    <?php echo $icon_chevron; ?>
                </span>
            </button>

            <div class="awt-book-gallery__dropdown-menu">
                <input type="text" class="awt-book-gallery__dropdown-search" placeholder="<?php echo esc_attr($placeholder); ?>">

                <div class="awt-book-gallery__dropdown-list">
                    <?php if (empty($normalized_options)): ?>
                        <div class="awt-book-gallery__dropdown-empty"><?php esc_html_e('No options available', 'author-website-templates'); ?></div>
                    <?php else: ?>
                        <?php foreach ($normalized_options as $opt) : ?>
                        <label class="awt-book-gallery__dropdown-item">
                            <input type="checkbox" name="<?php echo esc_attr($name); ?>[]" value="<?php echo esc_attr($opt['value']); ?>" data-label="<?php echo esc_attr($opt['label']); ?>" class="awt-book-gallery__dropdown-checkbox">
                            <span class="awt-book-gallery__dropdown-item-label">
                                <?php echo esc_html($opt['label']); ?>
                                <?php if (isset($opt['count']) && $opt['count'] !== ''): ?>
                                    <span class="awt-book-gallery__dropdown-count">(<?php echo esc_html($opt['count']); ?>)</span>
                                <?php endif; ?>
                            </span>
                        </label>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php
    }
}

$formats    = awt_get_meta_options('_rsbs_book_format'); 
$languages  = awt_get_meta_options('_rsbs_book_language'); 
$years      = awt_get_meta_options('_rsbs_book_publish_year'); 
$ages       = awt_get_meta_options('_rsbs_book_reading_age');
$publishers = awt_get_meta_options('_rsbs_book_publisher_name');
?>

<section <?php echo $wrapper_attributes; ?>>
    <!-- Hidden inputs for JS -->
    <input type="hidden" class="awt-ajax-url" value="<?php echo esc_url(admin_url('admin-ajax.php')); ?>">
    <input type="hidden" class="awt-items-per-page" value="<?php echo esc_attr($items_per_page); ?>">
    <input type="hidden" class="awt-current-tax" value="<?php echo esc_attr($current_tax); ?>">
    <input type="hidden" class="awt-current-term" value="<?php echo esc_attr($current_term_id); ?>">
    <input type="hidden" class="awt-pagination-type" value="<?php echo esc_attr($pagination_type); ?>">

    <div class="awt-book-gallery__container">
        
        <?php if ($show_sidebar && !$is_editor) : ?>
        <!-- Mobile Filter Button & Backdrop -->
        <div class="awt-book-gallery__mobile-toggle-wrap">
            <button type="button" class="awt-book-gallery__mobile-toggle-btn">
                <?php echo $icon_sliders; ?>
                <span><?php esc_html_e('Filters', 'author-website-templates'); ?></span>
            </button>
            <div class="awt-book-gallery__backdrop" aria-hidden="true"></div>
        </div>
        <?php endif; ?>

        <div class="awt-book-gallery__layout <?php echo !$show_sidebar ? 'awt-book-gallery__layout--no-sidebar' : ''; ?>">

            <?php if ($show_sidebar) : ?>
            <aside class="awt-book-gallery__sidebar">
                
                <!-- Mobile Header with Close -->
                <?php if (!$is_editor) : ?>
                <div class="awt-book-gallery__mobile-header">
                    <h2 class="awt-book-gallery__mobile-title"><?php esc_html_e('Filters', 'author-website-templates'); ?></h2>
                    <button type="button" class="awt-book-gallery__mobile-close" aria-label="<?php esc_attr_e('Close Filters', 'author-website-templates'); ?>">
                        <?php echo $icon_x_mark; ?>
                    </button>
                </div>
                <?php endif; ?>

                <!-- Search -->
                <?php if ($show_search) : ?>
                <div class="awt-book-gallery__search-box">
                    <h3 class="awt-book-gallery__search-title awt-book-gallery__filter-label"><?php esc_html_e('Search', 'author-website-templates'); ?></h3>
                    <div class="awt-book-gallery__search-wrapper awt-book-gallery__search-wrap">
                        <?php echo $icon_search; ?>
                        <input type="text" class="awt-book-gallery__input awt-book-gallery__search-input awt-filter-search" placeholder="<?php esc_attr_e('Title, keyword...', 'author-website-templates'); ?>">
                    </div>
                </div>
                <?php endif; ?>

                <div class="awt-book-gallery__filters-box">

                    <!-- Genre Filter -->
                    <?php if ($show_genre) : ?>
                    <div class="awt-book-gallery__filter-group">
                        <?php 
                        if ($current_tax === 'book-category' && !empty($current_term_id)) {
                            $current_term = get_term($current_term_id);
                            if ($current_term) {
                                ?>
                                <h3 class="awt-book-gallery__group-title awt-book-gallery__filter-label"><?php esc_html_e('Genres', 'author-website-templates'); ?></h3>
                                <label class="awt-book-gallery__locked-term">
                                    <input type="checkbox" checked disabled class="awt-book-gallery__checkbox">
                                    <span class="awt-book-gallery__term-name"><?php echo esc_html($current_term->name); ?></span>
                                </label>
                                <a href="<?php echo $back_link; ?>" class="awt-book-gallery__back-link">
                                    <?php echo $icon_arrow_left; ?> <span><?php esc_html_e('Back to All Books', 'author-website-templates'); ?></span>
                                </a>
                                <?php
                            }
                        } else {
                            $genres = get_terms(['taxonomy' => 'book-category', 'hide_empty' => true]);
                            awt_render_dropdown_filter(__('Genres', 'author-website-templates'), 'genre', $genres, __('Search genres...', 'author-website-templates'), $icon_chevron_up);
                        }
                        ?>
                    </div>
                    <?php endif; ?>

                    <!-- Authors Filter -->
                    <?php if ($show_author) : ?>
                    <div class="awt-book-gallery__filter-group">
                        <?php 
                        if ($current_tax === 'book-author' && !empty($current_term_id)) {
                            $current_term = get_term($current_term_id);
                            if ($current_term) {
                                ?>
                                <h3 class="awt-book-gallery__group-title awt-book-gallery__filter-label"><?php esc_html_e('Authors', 'author-website-templates'); ?></h3>
                                <label class="awt-book-gallery__locked-term">
                                    <input type="checkbox" checked disabled class="awt-book-gallery__checkbox">
                                    <span class="awt-book-gallery__term-name"><?php echo esc_html($current_term->name); ?></span>
                                </label>
                                <a href="<?php echo $back_link; ?>" class="awt-book-gallery__back-link">
                                    <?php echo $icon_arrow_left; ?> <span><?php esc_html_e('Back to All Books', 'author-website-templates'); ?></span>
                                </a>
                                <?php
                            }
                        } else {
                            $authors = get_terms(['taxonomy' => 'book-author', 'hide_empty' => true]);
                            awt_render_dropdown_filter(__('Authors', 'author-website-templates'), 'author', $authors, __('Search authors...', 'author-website-templates'), $icon_chevron_up);
                        }
                        ?>
                    </div>
                    <?php endif; ?>

                    <!-- Series Filter -->
                    <?php if ($show_series) : ?>
                    <div class="awt-book-gallery__filter-group">
                        <?php 
                        if ($current_tax === 'book-series' && !empty($current_term_id)) {
                            $current_term = get_term($current_term_id);
                            if ($current_term) {
                                ?>
                                <h3 class="awt-book-gallery__group-title awt-book-gallery__filter-label"><?php esc_html_e('Series', 'author-website-templates'); ?></h3>
                                <label class="awt-book-gallery__locked-term">
                                    <input type="checkbox" checked disabled class="awt-book-gallery__checkbox">
                                    <span class="awt-book-gallery__term-name"><?php echo esc_html($current_term->name); ?></span>
                                </label>
                                <a href="<?php echo $back_link; ?>" class="awt-book-gallery__back-link">
                                    <?php echo $icon_arrow_left; ?> <span><?php esc_html_e('Back to All Books', 'author-website-templates'); ?></span>
                                </a>
                                <?php
                            }
                        } else {
                            $series = get_terms(['taxonomy' => 'book-series', 'hide_empty' => true]);
                            awt_render_dropdown_filter(__('Series', 'author-website-templates'), 'series', $series, __('Search series...', 'author-website-templates'), $icon_chevron_up);
                        } 
                        ?>
                    </div>
                    <?php endif; ?>

                    <!-- Format Filter -->
                    <?php if ($show_format && !empty($formats)) : ?>
                    <div class="awt-book-gallery__filter-group">
                        <?php awt_render_dropdown_filter(__('Format', 'author-website-templates'), 'format', $formats, __('Search format...', 'author-website-templates'), $icon_chevron_up); ?>
                    </div>
                    <?php endif; ?>

                    <!-- Language Filter -->
                    <?php if ($show_language && !empty($languages)) : ?>
                    <div class="awt-book-gallery__filter-group">
                        <?php awt_render_dropdown_filter(__('Language', 'author-website-templates'), 'language', $languages, __('Search language...', 'author-website-templates'), $icon_chevron_up); ?>
                    </div>
                    <?php endif; ?>

                    <!-- Publisher Filter -->
                    <?php if ($show_publisher && !empty($publishers)) : ?>
                    <div class="awt-book-gallery__filter-group">
                        <?php awt_render_dropdown_filter(__('Publisher', 'author-website-templates'), 'publisher', $publishers, __('Search publishers...', 'author-website-templates'), $icon_chevron_up); ?>
                    </div>
                    <?php endif; ?>

                    <!-- ISBN Filter -->
                    <?php if ($show_isbn) : ?>
                    <div class="awt-book-gallery__filter-group">
                        <label class="awt-book-gallery__dropdown-label awt-book-gallery__filter-label"><?php esc_html_e('ISBN', 'author-website-templates'); ?></label>
                        <div class="awt-book-gallery__search-wrapper awt-book-gallery__search-wrap">
                            <?php echo $icon_search; ?>
                            <input type="text" class="awt-book-gallery__input awt-book-gallery__search-input awt-filter-isbn" placeholder="<?php esc_attr_e('ISBN-10 or ISBN-13', 'author-website-templates'); ?>">
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Price Filter -->
                    <?php if ($show_price) : ?>
                    <div class="awt-book-gallery__filter-group">
                        <?php 
                        $price_ranges = [
                            '0-10'  => __('Under $10', 'author-website-templates'),
                            '10-20' => __('$10 - $20', 'author-website-templates'),
                            '20-30' => __('$20 - $30', 'author-website-templates'),
                            '30-50' => __('$30 - $50', 'author-website-templates'),
                            '50+'   => __('$50+', 'author-website-templates')
                        ];
                        awt_render_dropdown_filter(__('Price', 'author-website-templates'), 'price', $price_ranges, __('Search prices...', 'author-website-templates'), $icon_chevron_up);
                        ?>
                    </div>
                    <?php endif; ?>

                    <!-- Year Filter -->
                    <?php if ($show_year && !empty($years)) : ?>
                    <div class="awt-book-gallery__filter-group">
                        <?php 
                        rsort($years);
                        awt_render_dropdown_filter(__('Publish Year', 'author-website-templates'), 'year', $years, __('Search years...', 'author-website-templates'), $icon_chevron_up);
                        ?>
                    </div>
                    <?php endif; ?>

                    <!-- Age Filter -->
                    <?php if ($show_age && !empty($ages)) : ?>
                    <div class="awt-book-gallery__filter-group">
                        <?php awt_render_dropdown_filter(__('Reading Age', 'author-website-templates'), 'age', $ages, __('Search reading age...', 'author-website-templates'), $icon_chevron_up); ?>
                    </div>
                    <?php endif; ?>
                    
                    <!-- Rating Filter -->
                    <?php if ($show_rating) : ?>
                    <div class="awt-book-gallery__filter-group">
                        <?php 
                        $rating_options = [
                            '5' => __('5 Stars', 'author-website-templates'),
                            '4' => __('4 Stars & Up', 'author-website-templates'),
                            '3' => __('3 Stars & Up', 'author-website-templates')
                        ];
                        awt_render_dropdown_filter(__('Rating', 'author-website-templates'), 'rating', $rating_options, __('Search ratings...', 'author-website-templates'), $icon_chevron_up);
                        ?>
                    </div>
                    <?php endif; ?>

                    <button type="button" class="awt-book-gallery__apply-btn awt-apply-filters">
                        <?php esc_html_e('Apply Filters', 'author-website-templates'); ?>
                    </button>
                    <button type="button" class="awt-book-gallery__reset-btn awt-reset-filters">
                        <?php esc_html_e('Reset All', 'author-website-templates'); ?>
                    </button>

                </div>
            </aside>
            <?php endif; ?>

            <main class="awt-book-gallery__main">

                <!-- Top Bar -->
                <div class="awt-book-gallery__topbar">
                    <p class="awt-book-gallery__result-count awt-files-result-count">
                        <?php printf(
                            /* translators: 1: start result count, 2: end result count, 3: total results */
                            esc_html__('Showing %1$s - %2$s of %3$s Results', 'author-website-templates'),
                            '<strong>' . esc_html($start_result) . '</strong>',
                            '<strong>' . esc_html($end_result) . '</strong>',
                            '<strong>' . esc_html($total_books) . '</strong>'
                        ); ?>
                    </p>
                    <?php if ($show_sorting) : ?>
                    <div class="awt-book-gallery__sorting">
                        <label for="awt-sort-select" class="awt-book-gallery__sort-label"><?php esc_html_e('Sort By:', 'author-website-templates'); ?></label>
                        <select id="awt-sort-select" class="awt-book-gallery__sort-select awt-sort-books">
                            <option value="date_desc"><?php esc_html_e('Newest Arrivals', 'author-website-templates'); ?></option>
                            <option value="price_asc"><?php esc_html_e('Price: Low to High', 'author-website-templates'); ?></option>
                            <option value="price_desc"><?php esc_html_e('Price: High to Low', 'author-website-templates'); ?></option>
                            <option value="rating_desc"><?php esc_html_e('Top Rated', 'author-website-templates'); ?></option>
                        </select>
                    </div>
                    <?php endif; ?>
                </div>

                <!-- Book Grid -->
                <div class="awt-book-gallery__grid awt-book-grid-container">
                    <?php 
                    if ($book_query->have_posts()) :
                        while ($book_query->have_posts()) : $book_query->the_post();
                            $book_id = get_the_ID();
                            
                            // Prices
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
                    <article class="awt-book-gallery__card">
                        <div class="awt-book-gallery__cover-wrap">
                            <?php if ($format_val) : ?>
                            <span class="awt-book-gallery__badge"><?php echo esc_html($format_val); ?></span>
                            <?php endif; ?>
                            
                            <?php if ($img_url) : ?>
                            <img src="<?php echo esc_url($img_url); ?>" alt="<?php the_title_attribute(); ?>" class="awt-book-gallery__cover-img" loading="lazy">
                            <?php else : ?>
                            <div class="awt-book-gallery__cover-placeholder"><?php esc_html_e('No Image', 'author-website-templates'); ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="awt-book-gallery__content">
                            <div class="awt-book-gallery__meta-top">
                                <?php if ($cat_name) : ?>
                                <span class="awt-book-gallery__category"><?php echo esc_html($cat_name); ?></span>
                                <?php endif; ?>

                                <div class="awt-book-gallery__pricing">
                                    <?php if ($has_sale) : ?>
                                        <span class="awt-book-gallery__badge-save"><?php printf(esc_html__('Save %d%%', 'author-website-templates'), $savings_pct); ?></span>
                                        <div class="awt-book-gallery__price-wrap">
                                            <span class="awt-book-gallery__price-regular"><?php echo esc_html($currency_symbol . number_format($regular_price, 2)); ?></span>
                                            <span class="awt-book-gallery__price-sale"><?php echo esc_html($currency_symbol . number_format($sale_price, 2)); ?></span>
                                        </div>
                                    <?php else : ?>
                                        <span class="awt-book-gallery__price">
                                            <?php echo $display_price > 0 ? esc_html($currency_symbol . number_format($display_price, 2)) : esc_html__('Free', 'author-website-templates'); ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <h3 class="awt-book-gallery__book-title">
                                <a class="awt-book-gallery__book-title-link" href="<?php echo esc_url($permalink); ?>"><?php the_title(); ?></a>
                            </h3>

                            <div class="awt-book-gallery__rating">
                                <div class="awt-book-gallery__stars" aria-label="<?php printf(esc_attr__('Rated %s out of 5', 'author-website-templates'), $rating); ?>">
                                    <?php for ($i = 1; $i <= 5; $i++) : ?>
                                        <svg class="awt-book-gallery__star <?php echo $i <= $rating ? 'is-awt-filled' : ''; ?>" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                            <path d="M10 15l-5.878 3.09 1.123-6.545L.489 6.91l6.572-.955L10 0l2.939 5.955 6.572.955-4.756 4.635 1.123 6.545z"/>
                                        </svg>
                                    <?php endfor; ?>
                                </div>
                                <span class="awt-book-gallery__rating-count">(<?php echo esc_html($rating); ?>)</span>
                            </div>

                            <div class="awt-book-gallery__author">
                                <?php echo $icon_pen; ?>
                                <span class="awt-book-gallery__author-name"><?php echo esc_html($author_name); ?></span>
                            </div>

                            <?php if (!empty($short_desc)) : ?>
                            <p class="awt-book-gallery__excerpt"><?php echo esc_html(wp_trim_words($short_desc, 20)); ?></p>
                            <?php endif; ?>

                            <div class="awt-book-gallery__actions">
                                <?php if (!empty($buy_btn_link) || !empty($buy_links)) : ?>
                                <div class="awt-book-gallery__store-links">
                                    <?php
                                    if (!empty($buy_btn_link)) {
                                        echo '<a target="_blank" rel="noopener noreferrer" href="' . esc_url($buy_btn_link) . '" class="awt-book-gallery__store-btn">'
                                            . esc_html($buy_btn_text ? $buy_btn_text : __('Buy Now', 'author-website-templates')) .
                                        '</a>';
                                    }

                                    if (!empty($buy_links) && is_array($buy_links)) {
                                        foreach (array_slice($buy_links, 0, 4) as $link) {
                                            $url  = isset($link['book_url']) ? esc_url($link['book_url']) : '#';
                                            $name = isset($link['website_name']) ? esc_html($link['website_name']) : __('Store', 'author-website-templates');
                                            echo '<a target="_blank" rel="noopener noreferrer" href="' . $url . '" class="awt-book-gallery__store-btn">'
                                                . $name .
                                            '</a>';
                                        }
                                    }
                                    ?>
                                </div>
                                <?php endif; ?>

                                <div class="awt-book-gallery__btn-group">
                                    <?php 
                                    if (shortcode_exists('rswpbs_book_loop_btn')) {
                                        echo do_shortcode('[rswpbs_book_loop_btn]');
                                    } 
                                    ?>
                                    <a href="<?php echo esc_url($permalink); ?>" class="awt-book-gallery__details-btn">
                                        <?php esc_html_e('View Details', 'author-website-templates'); ?>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </article>
                    <?php endwhile; wp_reset_postdata(); ?>
                    <?php else : ?>
                        <p class="awt-book-gallery__no-results"><?php esc_html_e('No books found matching your criteria.', 'author-website-templates'); ?></p>
                    <?php endif; ?>
                </div>

                <!-- Pagination -->
                <div class="awt-book-gallery__pagination awt-pagination">
                    <?php 
                    $total_pages = (int) $book_query->max_num_pages;

                    if ($pagination_type === 'load_more') {
                        if ($total_pages > 1) {
                            echo '<div class="awt-book-gallery__load-more-wrap">';
                            echo '<button type="button" class="awt-book-gallery__load-more-btn" id="awt-load-more-btn" data-page="1">' . esc_html__('Load More Books', 'author-website-templates') . '</button>';
                            echo '</div>';
                        }
                    } else {
                        if ($total_pages > 1) {
                            $current = max(1, $paged);
                            
                            if ($current > 1) {
                                echo '<button type="button" data-page="' . ($current - 1) . '" class="awt-book-gallery__page-btn awt-book-gallery__page-btn--prev awt-page-link" aria-label="' . esc_attr__('Previous page', 'author-website-templates') . '">' . $icon_arrow_left . '</button>';
                            }

                            for ($i = 1; $i <= $total_pages; $i++) {
                                if ($i === $current) {
                                    echo '<button type="button" class="awt-book-gallery__page-btn is-awt-active" aria-current="page">' . $i . '</button>';
                                } else {
                                    echo '<button type="button" data-page="' . $i . '" class="awt-book-gallery__page-btn awt-page-link">' . $i . '</button>';
                                }
                            }

                            if ($current < $total_pages) {
                                echo '<button type="button" data-page="' . ($current + 1) . '" class="awt-book-gallery__page-btn awt-book-gallery__page-btn--next awt-page-link" aria-label="' . esc_attr__('Next page', 'author-website-templates') . '">' . $icon_arrow_right . '</button>';
                            }
                        }
                    }
                    ?>
                </div>

            </main>
        </div>
    </div>
</section>
