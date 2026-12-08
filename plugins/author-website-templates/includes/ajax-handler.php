<?php
/**
 * AJAX Handler for Book List Load More and Filtering
 * 
 * Handles AJAX requests for loading more books in the Book List block
 * and filtering books in the Book Gallery block.
 * 
 * @package Author_Website_Templates
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Enqueue Load More Script
 */
function rswpthemes_awt_enqueue_load_more_script() {
    wp_enqueue_script(
        'awt-load-more',
        RSWPTHEMES_AWT_PLUGIN_URL . 'assets/js/load-more.js',
        array( 'jquery' ),
        RSWPTHEMES_AWT_VERSION,
        true
    );
    
    // Localize script with AJAX URL and nonce
    wp_localize_script( 'awt-load-more', 'awtLoadMore', array(
        'ajaxurl' => admin_url( 'admin-ajax.php' ),
        'nonce'   => wp_create_nonce( 'awt_load_more_nonce' ),
    ) );
}
add_action( 'wp_enqueue_scripts', 'rswpthemes_awt_enqueue_load_more_script' );

/**
 * AJAX Handler - Load More Books
 */
function rswpthemes_awt_load_more_books() {
    // Verify nonce
    check_ajax_referer( 'awt_load_more_nonce', 'nonce' );
    
    // Get query data from request
    $query_data = isset( $_POST['query_data'] ) ? json_decode( stripslashes( $_POST['query_data'] ), true ) : array();
    $current_page = isset( $_POST['current_page'] ) ? absint( $_POST['current_page'] ) : 1;
    
    // Sanitize query data
    // Restrict post_type strictly to 'book'
    $post_type = 'book';

    // Clamp posts_per_page between 1 and 50
    $posts_per_page = isset( $query_data['posts_per_page'] ) ? absint( $query_data['posts_per_page'] ) : 5;
    if ( $posts_per_page < 1 || $posts_per_page > 50 ) {
        $posts_per_page = 5;
    }
    $categories = isset( $query_data['categories'] ) ? sanitize_text_field( $query_data['categories'] ) : '';
    
    // Build query arguments
    $args = array(
        'post_type'      => $post_type,
        'posts_per_page' => $posts_per_page,
        'post_status'    => 'publish',
        'paged'          => $current_page + 1, // Next page
    );
    
    // Add category filter if specified
    if ( ! empty( $categories ) ) {
        $cat_ids = array_map( 'absint', explode( ',', $categories ) );
        $args['tax_query'] = array(
            array(
                'taxonomy' => 'book-category',
                'field'    => 'term_id',
                'terms'    => $cat_ids,
            ),
        );
    }
    
    // Run query
    $book_query = new WP_Query( $args );
    
    // Get rendered HTML
    $html = '';
    if ( function_exists( 'rswpthemes_awt_render_book_list' ) ) {
        $html = rswpthemes_awt_render_book_list( $book_query );
    }
    
    // Prepare response
    $response = array(
        'success'   => true,
        'html'      => $html,
        'max_pages' => $book_query->max_num_pages,
    );
    
    wp_send_json( $response );
}
add_action( 'wp_ajax_awt_load_more_books', 'rswpthemes_awt_load_more_books' );
add_action( 'wp_ajax_nopriv_awt_load_more_books', 'rswpthemes_awt_load_more_books' );

/**
 * AJAX Handler - Filter Books (Gallery Block)
 */
function rswpthemes_awt_filter_books() {
    
    $paged          = isset($_POST['page']) ? max(1, absint($_POST['page'])) : 1;
    $items_per_page = isset($_POST['items_per_page']) ? intval($_POST['items_per_page']) : 12;

    // Enforce strict upper and lower limits (prevent -1 and huge numbers)
    if ($items_per_page < 1 || $items_per_page > 50) {
        $items_per_page = 12;
    }

    $args = array(
        'post_type'      => 'book',
        'posts_per_page' => $items_per_page,
        'paged'          => $paged,
        'post_status'    => 'publish',
        'tax_query'      => array('relation' => 'AND'),
        'meta_query'     => array('relation' => 'AND'),
    );

    // -- Search --
    if (!empty($_POST['search'])) {
        $args['s'] = sanitize_text_field($_POST['search']);
    }

    // -- Context Filter (Archive Page) --
    if (!empty($_POST['current_tax']) && !empty($_POST['current_term'])) {
        $args['tax_query'][] = array(
            'taxonomy' => sanitize_text_field($_POST['current_tax']),
            'field'    => 'term_id',
            'terms'    => intval($_POST['current_term']),
            'operator' => 'IN'
        );
    }

    // -- Taxonomy Filters --
    
    // Genres
    if (!empty($_POST['genres'])) {
        $genres = is_array($_POST['genres']) ? $_POST['genres'] : explode(',', $_POST['genres']);
        $args['tax_query'][] = array(
            'taxonomy' => 'book-category',
            'field'    => 'term_id',
            'terms'    => array_map('absint', $genres),
            'operator' => 'IN'
        );
    }

    // Authors
    if (!empty($_POST['authors'])) {
        $authors = is_array($_POST['authors']) ? $_POST['authors'] : explode(',', $_POST['authors']);
        $args['tax_query'][] = array(
            'taxonomy' => 'book-author',
            'field'    => 'term_id',
            'terms'    => array_map('absint', $authors),
            'operator' => 'IN'
        );
    }

    // Series
    if (!empty($_POST['series'])) {
        $series = is_array($_POST['series']) ? $_POST['series'] : explode(',', $_POST['series']);
        $args['tax_query'][] = array(
            'taxonomy' => 'book-series',
            'field'    => 'term_id',
            'terms'    => array_map('absint', $series),
            'operator' => 'IN'
        );
    }

    // -- Meta Filters --
    
    // Format
    if (!empty($_POST['formats'])) {
        $formats = is_array($_POST['formats']) ? $_POST['formats'] : explode(',', $_POST['formats']);
        $args['meta_query'][] = array(
            'key'     => '_rsbs_book_format',
            'value'   => array_map('sanitize_text_field', $formats),
            'compare' => 'IN'
        );
    }

    // Language
    if (!empty($_POST['languages'])) {
        $languages = is_array($_POST['languages']) ? $_POST['languages'] : explode(',', $_POST['languages']);
        $args['meta_query'][] = array(
            'key'     => '_rsbs_book_language',
            'value'   => array_map('sanitize_text_field', $languages),
            'compare' => 'IN'
        );
    }
    
    // Publisher
    if (!empty($_POST['publishers'])) {
        $publishers = is_array($_POST['publishers']) ? $_POST['publishers'] : explode(',', $_POST['publishers']);
        $args['meta_query'][] = array(
            'key'     => '_rsbs_book_publisher_name',
            'value'   => array_map('sanitize_text_field', $publishers),
            'compare' => 'IN'
        );
    }

    // ISBN
    if (!empty($_POST['isbn'])) {
        $isbn = sanitize_text_field($_POST['isbn']);
        $args['meta_query'][] = array(
            'key'     => '_rsbs_book_isbn',
            'value'   => $isbn,
            'compare' => 'LIKE'
        );
    }

    // Publish Year
    if (!empty($_POST['years'])) {
        $years = is_array($_POST['years']) ? $_POST['years'] : explode(',', $_POST['years']);
        $args['meta_query'][] = array(
            'key'     => '_rsbs_book_publish_year',
            'value'   => array_map('sanitize_text_field', $years),
            'compare' => 'IN'
        );
    }

    // Reading Age
    if (!empty($_POST['ages'])) {
        $ages = is_array($_POST['ages']) ? $_POST['ages'] : explode(',', $_POST['ages']);
        $args['meta_query'][] = array(
            'key'     => '_rsbs_book_reading_age',
            'value'   => array_map('sanitize_text_field', $ages),
            'compare' => 'IN'
        );
    }

    // Rating (>=)
    if (!empty($_POST['ratings'])) {
        $ratings = is_array($_POST['ratings']) ? $_POST['ratings'] : explode(',', $_POST['ratings']);
        $minRating = min($ratings); // e.g. if user checks 4 and 5, query for >= 4
        $args['meta_query'][] = array(
            'key'     => '_rsbs_average_book_rating',
            'value'   => $minRating,
            'compare' => '>=',
            'type'    => 'NUMERIC'
        );
    }
    
    // Price Range
    if (!empty($_POST['price'])) {
        $price_range = sanitize_text_field($_POST['price']);
        if (strpos($price_range, '+') !== false) {
             // Handle "20+"
             $val = intval(rtrim($price_range, '+'));
             $args['meta_query'][] = array(
                'key'     => '_rsbs_book_price',
                'value'   => $val,
                'compare' => '>=',
                'type'    => 'NUMERIC'
            );
        } else {
            // Handle "10-20"
            $range = explode('-', $price_range);
            if (count($range) === 2) {
                $args['meta_query'][] = array(
                    'key'     => '_rsbs_book_price',
                    'value'   => array(intval($range[0]), intval($range[1])),
                    'compare' => 'BETWEEN',
                    'type'    => 'NUMERIC'
                );
            }
        }
    }

    // Sorting
    if (!empty($_POST['sort'])) {
        $sort = sanitize_text_field($_POST['sort']);
        switch ($sort) {
            case 'price_asc':
                $args['meta_key'] = '_rsbs_book_price';
                $args['orderby'] = 'meta_value_num';
                $args['order'] = 'ASC';
                break;
            case 'price_desc':
                $args['meta_key'] = '_rsbs_book_price';
                $args['orderby'] = 'meta_value_num';
                $args['order'] = 'DESC';
                break;
            case 'rating_desc':
                $args['meta_key'] = '_rsbs_average_book_rating';
                $args['orderby'] = 'meta_value_num';
                $args['order'] = 'DESC';
                break;
            case 'date_desc':
            case 'newest':
            default:
                $args['orderby'] = 'date';
                $args['order'] = 'DESC';
                break;
        }
    }

    // Execute Query
    $query = new WP_Query($args);

    // Define SVGs
    $icon_star        = '<svg class="awt-book-gallery__star-icon" fill="currentColor" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 640" aria-hidden="true"><path d="M341.5 45.1C337.4 37.1 329.1 32 320.1 32C311.1 32 302.8 37.1 298.7 45.1L225.1 189.3L65.2 214.7C56.3 216.1 48.9 222.4 46.1 231C43.3 239.6 45.6 249 51.9 255.4L166.3 369.9L141.1 529.8C139.7 538.7 143.4 547.7 150.7 553C158 558.3 167.6 559.1 175.7 555L320.1 481.6L464.4 555C472.4 559.1 482.1 558.3 489.4 553C496.7 547.7 500.4 538.8 499 529.8L473.7 369.9L588.1 255.4C594.5 249 596.7 239.6 593.9 231C591.1 222.4 583.8 216.1 574.8 214.7L415 189.3L341.5 45.1z"/></svg>';
    $icon_pen         = '<svg class="awt-book-gallery__author-icon" fill="currentColor" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 640" aria-hidden="true"><path d="M432.5 82.3L382.4 132.4L507.7 257.7L557.8 207.6C579.7 185.7 579.7 150.3 557.8 128.4L511.7 82.3C489.8 60.4 454.4 60.4 432.5 82.3zM343.3 161.2L342.8 161.3L198.7 204.5C178.8 210.5 163 225.7 156.4 245.5L67.8 509.8C64.9 518.5 65.9 528 70.3 535.8L225.7 380.4C224.6 376.4 224.1 372.3 224.1 368C224.1 341.5 245.6 320 272.1 320C298.6 320 320.1 341.5 320.1 368C320.1 394.5 298.6 416 272.1 416C267.8 416 263.6 415.4 259.7 414.4L104.3 569.7C112.1 574.1 121.5 575.1 130.3 572.2L394.6 483.6C414.3 477 429.6 461.2 435.6 441.3L478.8 297.2L478.9 296.7L343.4 161.2z"/></svg>';
    $icon_arrow_left  = '<svg class="awt-book-gallery__pagination-arrow" fill="currentColor" viewBox="0 0 448 512" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><path d="M9.4 233.4c-12.5 12.5-12.5 32.8 0 45.3l160 160c12.5 12.5 32.8 12.5 45.3 0s12.5-32.8 0-45.3L109.2 288 416 288c17.7 0 32-14.3 32-32s-14.3-32-32-32l-306.7 0L214.6 118.6c12.5-12.5 12.5-32.8 0-45.3s-32.8-12.5-45.3 0l-160 160z"/></svg>';
    $icon_arrow_right = '<svg class="awt-book-gallery__pagination-arrow" fill="currentColor" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 640" aria-hidden="true"><path d="M471.1 297.4C483.6 309.9 483.6 330.2 471.1 342.7L279.1 534.7C266.6 547.2 246.3 547.2 233.8 534.7C221.3 522.2 221.3 501.9 233.8 489.4L403.2 320L233.9 150.6C221.4 138.1 221.4 117.8 233.9 105.3C246.4 92.8 266.7 92.8 279.2 105.3L471.2 297.3z"/></svg>';

    // Buffer HTML
    ob_start();
    if ($query->have_posts()) {
        while ($query->have_posts()) {
            $query->the_post();
            
            $book_id        = get_the_ID();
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
            <?php
        }
        wp_reset_postdata();
    } else {
        echo '<p class="awt-book-gallery__no-results">' . esc_html__('No books found matching your criteria.', 'author-website-templates') . '</p>';
    }
    $html = ob_get_clean();

    // Pagination Logic
    $pagination_type = isset($_POST['pagination_type']) ? sanitize_text_field($_POST['pagination_type']) : 'numbers';
    $total_pages     = (int) $query->max_num_pages;
    $pagination      = '';

    if ($total_pages > 1) {
        if ($pagination_type === 'load_more') {
            $pagination .= '<div class="awt-book-gallery__load-more-wrap">';
            $pagination .= '<button type="button" class="awt-book-gallery__load-more-btn" id="awt-load-more-btn" data-page="1">' . esc_html__('Load More Books', 'author-website-templates') . '</button>';
            $pagination .= '</div>';
        } else {
            $current = max(1, $paged);
            
            if ($current > 1) {
                $pagination .= '<button type="button" data-page="' . ($current - 1) . '" class="awt-book-gallery__page-btn awt-book-gallery__page-btn--prev awt-page-link" aria-label="' . esc_attr__('Previous page', 'author-website-templates') . '">' . $icon_arrow_left . '</button>';
            }

            for ($i = 1; $i <= $total_pages; $i++) {
                if ($i === $current) {
                    $pagination .= '<button type="button" class="awt-book-gallery__page-btn is-awt-active" aria-current="page">' . $i . '</button>';
                } else {
                    $pagination .= '<button type="button" data-page="' . $i . '" class="awt-book-gallery__page-btn awt-page-link">' . $i . '</button>';
                }
            }

            if ($current < $total_pages) {
                $pagination .= '<button type="button" data-page="' . ($current + 1) . '" class="awt-book-gallery__page-btn awt-book-gallery__page-btn--next awt-page-link" aria-label="' . esc_attr__('Next page', 'author-website-templates') . '">' . $icon_arrow_right . '</button>';
            }
        }
    }

    wp_send_json_success([
        'html'         => $html,
        'pagination'   => $pagination, 
        'count'        => $query->found_posts,
        'max_pages'    => $query->max_num_pages,
        'current_page' => $paged
    ]);
}
add_action( 'wp_ajax_awt_filter_books', 'rswpthemes_awt_filter_books' );
add_action( 'wp_ajax_nopriv_awt_filter_books', 'rswpthemes_awt_filter_books' );
