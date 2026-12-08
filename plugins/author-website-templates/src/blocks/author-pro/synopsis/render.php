<?php
/**
 * Render Book Synopsis [Author Pro] Block
 * Pure Semantic HTML and BEM Architecture with awt- prefix
 */

$block_id = isset($attributes['blockId']) ? $attributes['blockId'] : '';
if (empty($block_id)) {
    $block_id = 'awt-book-synopsis-' . uniqid();
}

$anchor = isset($attributes['anchor']) ? $attributes['anchor'] : '';
$element_id = !empty($anchor) ? $anchor : $block_id;

$book_id = get_the_ID();
$is_editor = defined('REST_REQUEST') && REST_REQUEST === true;

// If in editor, preview with a real book if possible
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

// 1. Fetch Synopsis Content
$post_obj = get_post($book_id);
$synopsis_content = $post_obj ? apply_filters('the_content', $post_obj->post_content) : '';

// 2. Fetch Author Data
$author_terms = get_the_terms($book_id, 'book-author');
$author_name = 'Unknown Author';
$author_bio = 'No biography available.';
$author_link = '#';
if (!empty($author_terms) && !is_wp_error($author_terms)) {
    $author_term = $author_terms[0];
    $author_name = $author_term->name;
    $author_bio = $author_term->description;
    $author_link = get_term_link($author_term);
}

if (!function_exists('awt_book_details_get_label')) {
    function awt_book_details_get_label($fn, $fallback) {
        return function_exists($fn) ? call_user_func($fn) : $fallback;
    }
}

// 3. Define Details Config with Icons
$details_config = [
    awt_book_details_get_label('rswpbs_static_text_publish_date', 'Published')
        => ['_rsbs_book_publish_date', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 448 512" fill="currentColor"><path d="M148 288h-40c-6.6 0-12-5.4-12-12v-40c0-6.6 5.4-12 12-12h40c6.6 0 12 5.4 12 12v40c0 6.6-5.4 12-12 12zm108-12v-40c0-6.6-5.4-12-12-12h-40c-6.6 0-12 5.4-12 12v40c0 6.6 5.4 12 12 12h40c6.6 0 12-5.4 12-12zm96 0v-40c0-6.6-5.4-12-12-12h-40c-6.6 0-12 5.4-12 12v40c0 6.6 5.4 12 12 12h40c6.6 0 12-5.4 12-12zm-96 96v-40c0-6.6-5.4-12-12-12h-40c-6.6 0-12 5.4-12 12v40c0 6.6 5.4 12 12 12h40c6.6 0 12-5.4 12-12zm-96 0v-40c0-6.6-5.4-12-12-12h-40c-6.6 0-12 5.4-12 12v40c0 6.6 5.4 12 12 12h40c6.6 0 12-5.4 12-12zm192 0v-40c0-6.6-5.4-12-12-12h-40c-6.6 0-12 5.4-12 12v40c0 6.6 5.4 12 12 12h40c6.6 0 12-5.4 12-12zm96-260v352c0 26.5-21.5 48-48 48H48c-26.5 0-48-21.5-48-48V112c0-26.5 21.5-48 48-48h48V12c0-6.6 5.4-12 12-12h40c6.6 0 12 5.4 12 12v52h128V12c0-6.6 5.4-12 12-12h40c6.6 0 12 5.4 12 12v52h48c26.5 0 48 21.5 48 48zm-48 346V160H48v298c0 3.3 2.7 6 6 6h340c3.3 0 6-2.7 6-6z"/></svg>'],

    awt_book_details_get_label('rswpbs_static_text_publisher_name', 'Publisher')
        => ['_rsbs_book_publisher_name', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 384 512" fill="currentColor"><path d="M336 0H48C21.5 0 0 21.5 0 48v416c0 26.5 21.5 48 48 48h288c26.5 0 48-21.5 48-48V48c0-26.5-21.5-48-48-48zM176 432c0 13.3-10.7 24-24 24h-16c-13.3 0-24-10.7-24-24v-16c0-13.3 10.7-24 24-24h16c13.3 0 24 10.7 24 24v16zm0-128c0 13.3-10.7 24-24 24h-16c-13.3 0-24-10.7-24-24v-16c0-13.3 10.7-24 24-24h16c13.3 0 24 10.7 24 24v16zm0-128c0 13.3-10.7 24-24 24h-16c-13.3 0-24-10.7-24-24v-16c0-13.3 10.7-24 24-24h16c13.3 0 24 10.7 24 24v16zm128 256c0 13.3-10.7 24-24 24h-16c-13.3 0-24-10.7-24-24v-16c0-13.3 10.7-24 24-24h16c13.3 0 24 10.7 24 24v16zm0-128c0 13.3-10.7 24-24 24h-16c-13.3 0-24-10.7-24-24v-16c0-13.3 10.7-24 24-24h16c13.3 0 24 10.7 24 24v16zm0-128c0 13.3-10.7 24-24 24h-16c-13.3 0-24-10.7-24-24v-16c0-13.3 10.7-24 24-24h16c13.3 0 24 10.7 24 24v16z"/></svg>'],

    awt_book_details_get_label('rswpbs_static_text_isbn', 'ISBN')
        => ['_rsbs_book_isbn', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512" fill="currentColor"><path d="M24 32C10.7 32 0 42.7 0 56V456c0 13.3 10.7 24 24 24H40c13.3 0 24-10.7 24-24V56c0-13.3-10.7-24-24-24H24zm88 0c-8.8 0-16 7.2-16 16V464c0 8.8 7.2 16 16 16s16-7.2 16-16V48c0-8.8-7.2-16-16-16zm72 0c-13.3 0-24 10.7-24 24V456c0 13.3 10.7 24 24 24h16c13.3 0 24-10.7 24-24V56c0-13.3-10.7-24-24-24H184zm96 0c-13.3 0-24 10.7-24 24V456c0 13.3 10.7 24 24 24h16c13.3 0 24-10.7 24-24V56c0-13.3-10.7-24-24-24H280zM448 56V456c0 13.3 10.7 24 24 24h16c13.3 0 24-10.7 24-24V56c0-13.3-10.7-24-24-24H472c-13.3 0-24 10.7-24 24zm-64-8V464c0 8.8 7.2 16 16 16s16-7.2 16-16V48c0-8.8-7.2-16-16-16s-16 7.2-16 16z"/></svg>'],

    awt_book_details_get_label('rswpbs_static_text_language', 'Language')
        => ['_rsbs_book_language', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 512" fill="currentColor"><path d="M0 128C0 92.7 28.7 64 64 64H256h48 16c35.3 0 64 28.7 64 64V384c0 35.3-28.7 64-64 64H64c-35.3 0-64-28.7-64-64V128zm320 0V384c0 17.7-14.3 32-32 32H256V128h64zM178.3 175.9c-3.2-7.2-10.4-11.9-18.3-11.9s-15.1 4.7-18.3 11.9l-64 144c-4.5 10.1 .1 21.9 10.2 26.4s21.9-.1 26.4-10.2l8.9-20.1h73.6l8.9 20.1c4.5 10.1 16.3 14.6 26.4 10.2s14.6-16.3 10.2-26.4l-64-144zM160 233.2L179 276H141l19-42.8zM448 164c0-13.3-10.7-24-24-24s-24 10.7-24 24v24c0 13.3 10.7 24 24 24s24-10.7 24-24V164zM520 288h32c13.3 0 24-10.7 24-24s-10.7-24-24-24H384c-13.3 0-24 10.7-24 24s10.7 24 24 24h32v4.7c0 19 6.2 37.6 17.6 52.8l-15 15c-9.4 9.4-9.4 24.6 0 33.9s24.6 9.4 33.9 0l31.3-31.3c7.5 4.1 15.9 6.2 24.5 6.2s17-2.1 24.5-6.2l31.3 31.3c9.4 9.4 24.6 9.4 33.9 0s9.4-24.6 0-33.9l-15-15c11.4-15.2 17.6-33.8 17.6-52.8V288z"/></svg>'],

    awt_book_details_get_label('rswpbs_static_text_total_pages', 'Pages')
        => ['_rsbs_book_pages', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512" fill="currentColor"><path d="M128 0C92.7 0 64 28.7 64 64v96h64V64H226.7L384 221.3V272h64V192c0-17-6.7-33.3-18.7-45.3L272 11.3C260 5.3 243.7 0 226.7 0H128zM32 288c-17.7 0-32 14.3-32 32s14.3 32 32 32V448c0 35.3 28.7 64 64 64H368c35.3 0 64-28.7 64-64V352c17.7 0 32-14.3 32-32s-14.3-32-32-32H32zM128 256c-17.7 0-32 14.3-32 32s14.3 32 32 32H368c17.7 0 32-14.3 32-32s-14.3-32-32-32H128z"/></svg>'],

    awt_book_details_get_label('rswpbs_static_text_availability', 'Availability')
        => ['_rsbs_book_availability_status', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512" fill="currentColor"><path d="M256 512A256 256 0 1 0 256 0a256 256 0 1 0 0 512zM216 336h24V272H216c-13.3 0-24-10.7-24-24s10.7-24 24-24h48c13.3 0 24 10.7 24 24v88h8c13.3 0 24 10.7 24 24s-10.7 24-24 24H216c-13.3 0-24-10.7-24-24s10.7-24 24-24zm40-208a32 32 0 1 1 0 64 32 32 0 1 1 0-64z"/></svg>'],

    awt_book_details_get_label('rswpbs_static_text_original_title', 'Original Title')
        => ['_rsbs_original_book_name', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 448 512" fill="currentColor"><path d="M96 0C43 0 0 43 0 96V416c0 53 43 96 96 96H384h32c17.7 0 32-14.3 32-32s-14.3-32-32-32V384c17.7 0 32-14.3 32-32V32c0-17.7-14.3-32-32-32H384 96zm0 384H352v64H96c-17.7 0-32-14.3-32-32s14.3-32 32-32zm32-240c0-8.8 7.2-16 16-16H336c8.8 0 16 7.2 16 16s-7.2 16-16 16H144c-8.8 0-16-7.2-16-16zm0 64c0-8.8 7.2-16 16-16H336c8.8 0 16 7.2 16 16s-7.2 16-16 16H144c-8.8 0-16-7.2-16-16zm0 64c0-8.8 7.2-16 16-16H336c8.8 0 16 7.2 16 16s-7.2 16-16 16H144c-8.8 0-16-7.2-16-16z"/></svg>'],

    awt_book_details_get_label('rswpbs_static_text_isbn_10', 'ISBN 10')
        => ['_rsbs_book_isbn_10', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512" fill="currentColor"><path d="M24 32C10.7 32 0 42.7 0 56V456c0 13.3 10.7 24 24 24H40c13.3 0 24-10.7 24-24V56c0-13.3-10.7-24-24-24H24zm88 0c-8.8 0-16 7.2-16 16V464c0 8.8 7.2 16 16 16s16-7.2 16-16V48c0-8.8-7.2-16-16-16zm72 0c-13.3 0-24 10.7-24 24V456c0 13.3 10.7 24 24 24h16c13.3 0 24-10.7 24-24V56c0-13.3-10.7-24-24-24H184zm96 0c-13.3 0-24 10.7-24 24V456c0 13.3 10.7 24 24 24h16c13.3 0 24-10.7 24-24V56c0-13.3-10.7-24-24-24H280zM448 56V456c0 13.3 10.7 24 24 24h16c13.3 0 24-10.7 24-24V56c0-13.3-10.7-24-24-24H472c-13.3 0-24 10.7-24 24zm-64-8V464c0 8.8 7.2 16 16 16s16-7.2 16-16V48c0-8.8-7.2-16-16-16s-16 7.2-16 16z"/></svg>'],

    awt_book_details_get_label('rswpbs_static_text_isbn_13', 'ISBN 13')
        => ['_rsbs_book_isbn_13', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512" fill="currentColor"><path d="M24 32C10.7 32 0 42.7 0 56V456c0 13.3 10.7 24 24 24H40c13.3 0 24-10.7 24-24V56c0-13.3-10.7-24-24-24H24zm88 0c-8.8 0-16 7.2-16 16V464c0 8.8 7.2 16 16 16s16-7.2 16-16V48c0-8.8-7.2-16-16-16zm72 0c-13.3 0-24 10.7-24 24V456c0 13.3 10.7 24 24 24h16c13.3 0 24-10.7 24-24V56c0-13.3-10.7-24-24-24H184zm96 0c-13.3 0-24 10.7-24 24V456c0 13.3 10.7 24 24 24h16c13.3 0 24-10.7 24-24V56c0-13.3-10.7-24-24-24H280zM448 56V456c0 13.3 10.7 24 24 24h16c13.3 0 24-10.7 24-24V56c0-13.3-10.7-24-24-24H472c-13.3 0-24 10.7-24 24zm-64-8V464c0 8.8 7.2 16 16 16s16-7.2 16-16V48c0-8.8-7.2-16-16-16s-16 7.2-16 16z"/></svg>'],

    awt_book_details_get_label('rswpbs_static_text_asin', 'ASIN')
        => ['_rsbs_book_asin', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512" fill="currentColor"><path d="M24 32C10.7 32 0 42.7 0 56V456c0 13.3 10.7 24 24 24H40c13.3 0 24-10.7 24-24V56c0-13.3-10.7-24-24-24H24zm88 0c-8.8 0-16 7.2-16 16V464c0 8.8 7.2 16 16 16s16-7.2 16-16V48c0-8.8-7.2-16-16-16zm72 0c-13.3 0-24 10.7-24 24V456c0 13.3 10.7 24 24 24h16c13.3 0 24-10.7 24-24V56c0-13.3-10.7-24-24-24H184zm96 0c-13.3 0-24 10.7-24 24V456c0 13.3 10.7 24 24 24h16c13.3 0 24-10.7 24-24V56c0-13.3-10.7-24-24-24H280zM448 56V456c0 13.3 10.7 24 24 24h16c13.3 0 24-10.7 24-24V56c0-13.3-10.7-24-24-24H472c-13.3 0-24 10.7-24 24zm-64-8V464c0 8.8 7.2 16 16 16s16-7.2 16-16V48c0-8.8-7.2-16-16-16s-16 7.2-16 16z"/></svg>'],

    awt_book_details_get_label('rswpbs_static_text_format', 'Format')
        => ['_rsbs_book_format', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 576 512" fill="currentColor"><path d="M249.6 471.5c10.8 3.8 22.4-4.1 22.4-15.5V78.6c0-4.2-1.6-8.4-5-11C247.4 52 202.4 32 144 32C93.5 32 46.3 45.3 18.1 56.1C6.8 60.5 0 71.7 0 83.8V454.1c0 11.9 12.8 20.2 24.1 16.5C55.6 460.1 105.5 448 144 448c33.9 0 69 5.8 105.6 23.5zm76.8 0C363 453.8 398.1 448 432 448c38.5 0 88.4 12.1 119.9 22.6c11.3 3.8 24.1-4.6 24.1-16.5V83.8c0-12.1-6.8-23.3-18.1-27.6C529.7 45.3 482.5 32 432 32c-58.4 0-103.4 20-123 35.6c-3.3 2.6-5 6.8-5 11V456c0 11.4 11.7 19.3 22.4 15.5z"/></svg>'],

    awt_book_details_get_label('rswpbs_static_text_country', 'Country')
        => ['_rsbs_book_country', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512" fill="currentColor"><path d="M352 256c0 22.2-1.2 43.6-3.3 64H163.3c-2.2-20.4-3.3-41.8-3.3-64s1.2-43.6 3.3-64H348.7c2.2 20.4 3.3 41.8 3.3 64zm28.8-64H503.9c5.3 20.5 8.1 41.9 8.1 64s-2.8 43.5-8.1 64H380.8c2.1-20.6 3.2-42 3.2-64s-1.1-43.4-3.2-64zm112.6-32H376.7c-10-63.9-29.8-117.4-55.3-151.6c78.3 20.7 142 77.5 171.9 151.6zm-149.1 0H167.7c6.1-36.4 15.5-68.6 27-94.7c10.5-23.6 22.2-40.7 33.5-51.5C239.4 3.2 248.7 0 256 0s16.6 3.2 27.8 13.8c11.3 10.8 23 27.9 33.5 51.5c11.6 26 21 58.2 27 94.7zm-209 0H18.6C48.6 85.9 112.2 29.1 190.6 8.4C165.1 42.6 145.3 96.1 135.3 160zM8.1 192H131.2c-2.1 20.6-3.2 42-3.2 64s1.1 43.4 3.2 64H8.1C2.8 299.5 0 278.1 0 256s2.8-43.5 8.1-64zM194.7 446.6c-11.6-26-20.9-58.2-27-94.6H344.3c-6.1 36.4-15.5 68.6-27 94.6c-10.5 23.6-22.2 40.7-33.5 51.5C272.6 508.8 263.3 512 256 512s-16.6-3.2-27.8-13.8c-11.3-10.8-23-27.9-33.5-51.5zM135.3 352c10 63.9 29.8 117.4 55.3 151.6C112.2 482.9 48.6 426.1 18.6 352H135.3zm358.1 0c-30 74.1-93.6 130.9-171.9 151.6c25.5-34.2 45.2-87.7 55.3-151.6H493.4z"/></svg>'],

    awt_book_details_get_label('rswpbs_static_text_translator', 'Translator')
        => ['_rsbs_book_translator', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 512" fill="currentColor"><path d="M0 128C0 92.7 28.7 64 64 64H256h48 16c35.3 0 64 28.7 64 64V384c0 35.3-28.7 64-64 64H64c-35.3 0-64-28.7-64-64V128zm320 0V384c0 17.7-14.3 32-32 32H256V128h64zM178.3 175.9c-3.2-7.2-10.4-11.9-18.3-11.9s-15.1 4.7-18.3 11.9l-64 144c-4.5 10.1 .1 21.9 10.2 26.4s21.9-.1 26.4-10.2l8.9-20.1h73.6l8.9 20.1c4.5 10.1 16.3 14.6 26.4 10.2s14.6-16.3 10.2-26.4l-64-144zM160 233.2L179 276H141l19-42.8zM448 164c0-13.3-10.7-24-24-24s-24 10.7-24 24v24c0 13.3 10.7 24 24 24s24-10.7 24-24V164zM520 288h32c13.3 0 24-10.7 24-24s-10.7-24-24-24H384c-13.3 0-24 10.7-24 24s10.7 24 24 24h32v4.7c0 19 6.2 37.6 17.6 52.8l-15 15c-9.4 9.4-9.4 24.6 0 33.9s24.6 9.4 33.9 0l31.3-31.3c7.5 4.1 15.9 6.2 24.5 6.2s17-2.1 24.5-6.2l31.3 31.3c9.4 9.4 24.6 9.4 33.9 0s9.4-24.6 0-33.9l-15-15c11.4-15.2 17.6-33.8 17.6-52.8V288z"/></svg>'],

    awt_book_details_get_label('rswpbs_static_text_file_size', 'File Size')
        => ['_rsbs_book_file_size', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 384 512" fill="currentColor"><path d="M0 64C0 28.7 28.7 0 64 0H224V128c0 17.7 14.3 32 32 32H384V448c0 35.3-28.7 64-64 64H64c-35.3 0-64-28.7-64-64V64zm384 64H256V0L384 128z"/></svg>'],

    awt_book_details_get_label('rswpbs_static_text_dimension', 'Dimension')
        => ['_rsbs_book_dimension', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512" fill="currentColor"><path d="M160 8c0-4.4 3.6-8 8-8h16c4.4 0 8 3.6 8 8V88c0 4.4-3.6 8-8 8H168c-4.4 0-8-3.6-8-8V8zm0 112c0-4.4 3.6-8 8-8h16c4.4 0 8 3.6 8 8v80c0 4.4-3.6 8-8 8H168c-4.4 0-8-3.6-8-8V120zm0 112c0-4.4 3.6-8 8-8h16c4.4 0 8 3.6 8 8v80c0 4.4-3.6 8-8 8H168c-4.4 0-8-3.6-8-8V232zM336 24c0-13.3-10.7-24-24-24H256c-13.3 0-24 10.7-24 24V408H104c-13.3 0-24 10.7-24 24s10.7 24 24 24H352c13.3 0 24-10.7 24-24s-10.7-24-24-24H336V24zM8 432c-4.4 0-8 3.6-8 8v16c0 4.4 3.6 8 8 8H88c4.4 0 8-3.6 8-8V440c0-4.4-3.6-8-8-8H8zm0-112c-4.4 0-8 3.6-8 8v16c0 4.4 3.6 8 8 8H88c4.4 0 8-3.6 8-8V328c0-4.4-3.6-8-8-8H8zm0-112c-4.4 0-8 3.6-8 8v16c0 4.4 3.6 8 8 8H88c4.4 0 8-3.6 8-8V216c0-4.4-3.6-8-8-8H8zM88 96H8c-4.4 0-8 3.6-8 8v16c0 4.4 3.6 8 8 8H88c4.4 0 8-3.6 8-8V104c0-4.4-3.6-8-8-8zM424 504c4.4 0 8-3.6 8-8V392c0-4.4-3.6-8-8-8H392c-4.4 0-8 3.6-8 8v96c0 13.3 10.7 24 24 24h16zM424 296c4.4 0 8-3.6 8-8V192c0-4.4-3.6-8-8-8H392c-4.4 0-8 3.6-8 8v88c0 4.4 3.6 8 8 8h32zm0-200c4.4 0 8-3.6 8-8V56c0-13.3-10.7-24-24-24H392c-4.4 0-8 3.6-8 8v48c0 4.4 3.6 8 8 8h32z"/></svg>'],

    awt_book_details_get_label('rswpbs_static_text_weight', 'Weight')
        => ['_rsbs_book_weight', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512" fill="currentColor"><path d="M128 176a128 128 0 1 1 256 0 128 128 0 1 1 -256 0zM391.8 64C359.5 24.9 310.7 0 256 0S152.5 24.9 120.2 64H64C28.7 64 0 92.7 0 128V448c0 35.3 28.7 64 64 64H448c35.3 0 64-28.7 64-64V128c0-35.3-28.7-64-64-64H391.8zM296 224c0-22.1-17.9-40-40-40s-40 17.9-40 40s17.9 40 40 40s40-17.9 40-40z"/></svg>'],

    awt_book_details_get_label('rswpbs_static_text_file_format', 'File Format')
        => ['_rsbs_book_file_format', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 384 512" fill="currentColor"><path d="M64 0C28.7 0 0 28.7 0 64V448c0 35.3 28.7 64 64 64H320c35.3 0 64-28.7 64-64V160H256c-17.7 0-32-14.3-32-32V0H64zM256 0V128H384L256 0zM80 64h64c8.8 0 16 7.2 16 16s-7.2 16-16 16H80c-8.8 0-16-7.2-16-16s7.2-16 16-16zm0 64h64c8.8 0 16 7.2 16 16s-7.2 16-16 16H80c-8.8 0-16-7.2-16-16s7.2-16 16-16zm16 96H288c17.7 0 32 14.3 32 32v64c0 17.7-14.3 32-32 32H96c-17.7 0-32-14.3-32-32V256c0-17.7 14.3-32 32-32zm0 32v64H288V256H96z"/></svg>'],

    awt_book_details_get_label('rswpbs_static_text_simultaneous_device_usage', 'Device Usage')
        => ['_rsbs_simultaneous_device_usage', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 384 512" fill="currentColor"><path d="M80 0C44.7 0 16 28.7 16 64V448c0 35.3 28.7 64 64 64H304c35.3 0 64-28.7 64-64V64c0-35.3-28.7-64-64-64H80zM192 400a48 48 0 1 0 0 96 48 48 0 1 0 0-96z"/></svg>'],

    awt_book_details_get_label('rswpbs_static_text_text_to_speech', 'Text to Speech')
        => ['_rsbs_book_text_to_speech', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 384 512" fill="currentColor"><path d="M192 0C139 0 96 43 96 96V256c0 53 43 96 96 96s96-43 96-96V96c0-53-43-96-96-96zM64 216c0-13.3-10.7-24-24-24s-24 10.7-24 24v40c0 89.1 66.2 162.7 152 174.4V464H120c-13.3 0-24 10.7-24 24s10.7 24 24 24h72 72c13.3 0 24-10.7 24-24s-10.7-24-24-24H216V430.4c85.8-11.7 152-85.3 152-174.4V216c0-13.3-10.7-24-24-24s-24 10.7-24 24v40c0 70.7-57.3 128-128 128s-128-57.3-128-128V216z"/></svg>'],

    awt_book_details_get_label('rswpbs_static_text_screen_reader', 'Screen Reader')
        => ['_rsbs_screen_reader', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 448 512" fill="currentColor"><path d="M256 64A64 64 0 1 0 128 64a64 64 0 1 0 128 0zm96.7 167.3c-7.3-25.1-33.8-39.6-59-32.3L209.8 223.4c-35 10.2-57.8 42.4-57.8 78.8v25.3c0 10.4 6.7 19.6 16.6 22.8l77.7 24.9c13.2 4.2 24.4 12.8 31.7 24.6l57.7 93.5c8 13 22.3 20.8 37.6 20.8s30.3-8.8 36.8-23.2c8.2-18.1 .2-39.5-17.9-47.6l-52.6-23.6L378 288.7c16.3-29.2 5.5-66.2-25.3-75.1zM64 256c17.7 0 32-14.3 32-32V132.5c0-13 8.3-24.5 20.7-28.8l82.6-28.3c15.6-5.3 24.1-22.3 18.8-37.8s-22.3-24.1-37.8-18.8l-82.6 28.3C59.9 59.8 32 98.4 32 141.6V224c0 17.7 14.3 32 32 32zM43.7 325.3c-15.6 5.3-24.1 22.3-18.8 37.8L64.3 478c5.3 15.6 22.3 24.1 37.8 18.8s24.1-22.3 18.8-37.8L81.5 319.6c-5.3-15.6-22.3-24.1-37.8-18.8z"/></svg>'],

    awt_book_details_get_label('rswpbs_static_text_enhanced_typesetting', 'Enhanced Typesetting')
        => ['_rsbs_enhanced_typesetting', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 448 512" fill="currentColor"><path d="M254.2 56.7c3.9-9.1 12.9-15.1 22.8-15.1H400c13.3 0 24 10.7 24 24s-10.7 24-24 24H334.6l81.5 190.1c4.5 10.4-.3 22.5-10.7 27s-22.5 .3-27-10.7l-15.8-36.8H269.4l-15.8 36.8c-4.5 10.4-16.6 15.2-27 10.7s-15.2-16.6-10.7-27L254.2 56.7zM289.9 192h68.2l-34.1-79.5L289.9 192zM122.8 168.7c3.9-9.1 12.9-15.1 22.8-15.1H272c13.3 0 24 10.7 24 24s-10.7 24-24 24H203.2l81.5 190.1c4.5 10.4-.3 22.5-10.7 27s-22.5 .3-27-10.7l-15.8-36.8H138l-15.8 36.8c-4.5 10.4-16.6 15.2-27 10.7s-15.2-16.6-10.7-27L122.8 168.7zM158.5 304h68.2l-34.1-79.5L158.5 304z"/></svg>'],

    awt_book_details_get_label('rswpbs_static_text_x_ray', 'X-Ray')
        => ['_rsbs_x_ray', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512" fill="currentColor"><path d="M416 208c0 45.9-14.9 88.3-40 122.7L502.6 457.4c12.5 12.5 12.5 32.8 0 45.3s-32.8 12.5-45.3 0L330.7 376c-34.4 25.2-76.8 40-122.7 40C93.1 416 0 322.9 0 208S93.1 0 208 0S416 93.1 416 208zM208 352a144 144 0 1 0 0-288 144 144 0 1 0 0 288z"/></svg>'],

    awt_book_details_get_label('rswpbs_static_text_word_wise', 'Word Wise')
        => ['_rsbs_word_wise', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 384 512" fill="currentColor"><path d="M272 384c9.6-31.9 29.5-59.1 49.2-86.2l0 0c5.2-7.1 10.4-14.2 15.4-21.4c19.8-28.5 31.4-63 31.4-100.3C368 78.8 289.2 0 192 0S16 78.8 16 176.1c0 37.3 11.6 71.9 31.4 100.3c5 7.2 10.2 14.3 15.4 21.4l0 0c19.8 27.1 39.7 54.4 49.2 86.2H272zM192 512c44.2 0 80-35.8 80-80V416H112v16c0 44.2 35.8 80 80 80zM112 176c0 8.8-7.2 16-16 16H64c-8.8 0-16-7.2-16-16s7.2-16 16-16H96c8.8 0 16 7.2 16 16zM240 160c8.8 0 16 7.2 16 16s-7.2 16-16 16H208c-8.8 0-16-7.2-16-16s7.2-16 16-16h32zM320 176c0 8.8-7.2 16-16 16H272c-8.8 0-16-7.2-16-16s7.2-16 16-16h32c8.8 0 16 7.2 16 16z"/></svg>'],

    awt_book_details_get_label('rswpbs_static_text_sticky_notes', 'Sticky Notes')
        => ['_rsbs_sticky_notes', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 448 512" fill="currentColor"><path d="M64 32C28.7 32 0 60.7 0 96V416c0 35.3 28.7 64 64 64H288V368c0-26.5 21.5-48 48-48H448V96c0-35.3-28.7-64-64-64H64zM448 352H352c-8.8 0-16 7.2-16 16v96L448 352z"/></svg>'],

    awt_book_details_get_label('rswpbs_static_text_print_length', 'Print Length')
        => ['_rsbs_print_length', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512" fill="currentColor"><path d="M128 0C92.7 0 64 28.7 64 64v96h64V64H354.7L384 93.3V160h64V93.3c0-17-6.7-33.3-18.7-45.3L400 18.7C388 6.7 371.7 0 354.7 0H128zM384 352v32 64c0 17.7-14.3 32-32 32H160c-17.7 0-32-14.3-32-32V448 384c-17.7 0-32-14.3-32-32V256c0-35.3 28.7-64 64-64H352c35.3 0 64 28.7 64 64v96c0 17.7-14.3 32-32 32zM128 352v64H384V352H128zM320 320c0-8.8 7.2-16 16-16h32c8.8 0 16 7.2 16 16s-7.2 16-16 16H336c-8.8 0-16-7.2-16-16z"/></svg>'],

    awt_book_details_get_label('rswpbs_static_text_avarage_ratings', 'Avg Rating')
        => ['_rsbs_average_book_rating', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 576 512" fill="currentColor"><path d="M316.9 18C311.6 7 300.4 0 288.1 0s-23.4 7-28.8 18L195 150.3 51.4 171.5c-12 1.8-22 10.2-25.7 21.7s-.7 24.2 7.9 32.7L137.8 329 113.2 474.7c-2 12 3 24.2 12.9 31.3s23 8 33.8 2.3l128.3-68.5 128.3 68.5c10.8 5.7 23.9 4.9 33.8-2.3s14.9-19.3 12.9-31.3L438.5 329 542.7 225.9c8.6-8.5 11.7-21.2 7.9-32.7s-13.7-19.9-25.7-21.7L381.2 150.3 316.9 18z"/></svg>'],

    awt_book_details_get_label('rswpbs_static_text_reading_date', 'Reading Date')
        => ['_rsbs_book_reading_date', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 448 512" fill="currentColor"><path d="M128 0c17.7 0 32 14.3 32 32V64H288V32c0-17.7 14.3-32 32-32s32 14.3 32 32V64h48c26.5 0 48 21.5 48 48v48H0V112C0 85.5 21.5 64 48 64H96V32c0-17.7 14.3-32 32-32zM0 192H448V464c0 26.5-21.5 48-48 48H48c-26.5 0-48-21.5-48-48V192zm333.3 49L224 350.3l-85.3-85.3c-9.4-9.4-24.6-9.4-33.9 0s-9.4 24.6 0 33.9l102.3 102.3c9.4 9.4 24.6 9.4 33.9 0L367.2 275c9.4-9.4 9.4-24.6 0-33.9s-24.6-9.4-33.9 0z"/></svg>'],
];

// 4. Attributes
$headline = !empty($attributes['headline']) ? $attributes['headline'] : 'A System for Transformation';
$show_quote = isset($attributes['showQuote']) ? $attributes['showQuote'] : true;
$quote_text = !empty($attributes['quoteText']) ? $attributes['quoteText'] : '';
$quote_author = !empty($attributes['quoteAuthor']) ? $attributes['quoteAuthor'] : '';
$author_subtitle = !empty($attributes['authorSubtitle']) ? $attributes['authorSubtitle'] : 'Author';
$view_profile_label = !empty($attributes['viewProfileLabel']) ? $attributes['viewProfileLabel'] : 'View Profile';
$synopsis_label = !empty($attributes['synopsisLabel']) ? $attributes['synopsisLabel'] : 'Synopsis';
$details_label = !empty($attributes['detailsLabel']) ? $attributes['detailsLabel'] : 'Book Details';
$categories_label = !empty($attributes['categoriesLabel']) ? $attributes['categoriesLabel'] : 'Categories';
$series_label = !empty($attributes['seriesLabel']) ? $attributes['seriesLabel'] : 'Series';
$author_image_url = !empty($attributes['authorImage']['url']) ? $attributes['authorImage']['url'] : '';

$wrapper_attributes = get_block_wrapper_attributes([
    'class' => 'awt-synopsis block-' . esc_attr($block_id),
    'id'    => $element_id,
]);
?>

<section <?php echo $wrapper_attributes; ?>>
    <div class="awt-synopsis__glow"></div>

    <div class="awt-synopsis__container">
        <div class="awt-synopsis__grid">

            <!-- Left Column: Synopsis Content & Quote -->
            <div class="awt-synopsis__content-col">
                <div class="awt-synopsis__header">
                    <span class="awt-synopsis__subtitle"><?php echo esc_html($synopsis_label); ?></span>
                    <h2 class="awt-synopsis__title"><?php echo esc_html($headline); ?></h2>
                </div>

                <div class="awt-synopsis__content awt-prose">
                    <div class="awt-synopsis__text">
                        <?php echo $synopsis_content; ?>
                    </div>
                </div>

                <?php if ($show_quote && !empty($quote_text)) : ?>
                <div class="awt-synopsis__quote-wrap">
                    <svg class="awt-synopsis__quote-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 640" fill="currentColor">
                        <path d="M352 160C369.7 160 384 174.3 384 192C384 209.7 369.7 224 352 224L344 224C313.1 224 288 249.1 288 280L288 288L352 288C387.3 288 416 316.7 416 352L416 416C416 451.3 387.3 480 352 480L288 480C252.7 480 224 451.3 224 416L224 280C224 213.7 277.7 160 344 160L352 160z"/>
                    </svg>
                    <blockquote class="awt-synopsis__quote">
                        &ldquo;<?php echo esc_html($quote_text); ?>&rdquo;
                    </blockquote>
                    <?php if (!empty($quote_author)) : ?>
                        <cite class="awt-synopsis__quote-author">&mdash; <?php echo esc_html($quote_author); ?></cite>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>

            <!-- Right Column: Sidebar Widgets -->
            <div class="awt-synopsis__sidebar">
                
                <!-- Book Details Widget -->
                <div class="awt-synopsis__widget">
                    <h3 class="awt-synopsis__widget-title"><?php echo esc_html($details_label); ?></h3>
                    <div class="awt-synopsis__meta-list">
                        <?php 
                        // Categories
                        $categories = get_the_term_list($book_id, 'book-category', '', ', ', '');
                        if ($categories && !is_wp_error($categories) && !empty(strip_tags($categories))) : ?>
                        <div class="awt-synopsis__meta-item">
                            <span class="awt-synopsis__meta-label"><?php echo esc_html($categories_label); ?></span>
                            <span class="awt-synopsis__meta-value"><?php echo $categories; ?></span>
                        </div>
                        <?php endif; ?>

                        <?php 
                        // Series
                        $series = get_the_term_list($book_id, 'book-series', '', ', ', '');
                        if ($series && !is_wp_error($series) && !empty(strip_tags($series))) : ?>
                        <div class="awt-synopsis__meta-item">
                            <span class="awt-synopsis__meta-label"><?php echo esc_html($series_label); ?></span>
                            <span class="awt-synopsis__meta-value"><?php echo $series; ?></span>
                        </div>
                        <?php endif; ?>

                        <?php 
                        // Dynamic Meta Loop
                        foreach ($details_config as $label => $config) {
                            $meta_key = $config[0];
                            $icon_svg = $config[1];
                            $value = get_post_meta($book_id, $meta_key, true);
                            $clean_value = trim((string) $value);

                            if ($clean_value !== '' && !in_array(strtolower($clean_value), ['blank', 'nan'], true)) {
                                ?>
                                <div class="awt-synopsis__meta-item">
                                    <div class="awt-synopsis__meta-info">
                                        <span class="awt-synopsis__meta-icon"><?php echo $icon_svg; ?></span>
                                        <span class="awt-synopsis__meta-label"><?php echo esc_html($label); ?></span>
                                    </div>
                                    <span class="awt-synopsis__meta-value"><?php echo esc_html($value); ?></span>
                                </div>
                                <?php
                            }
                        }
                        ?>
                    </div>
                </div>

                <!-- Author Card Widget -->
                <div class="awt-synopsis__author-card">
                    <div class="awt-synopsis__author-avatar-wrap">
                        <?php if ($author_image_url) : ?>
                            <img src="<?php echo esc_url($author_image_url); ?>" alt="<?php echo esc_attr($author_name); ?>" class="awt-synopsis__author-avatar">
                        <?php else : ?>
                            <img src="https://images.unsplash.com/photo-1556157382-97eda2d62296?auto=format&fit=crop&q=80&w=200" alt="<?php echo esc_attr($author_name); ?>" class="awt-synopsis__author-avatar">
                        <?php endif; ?>
                    </div>
                    
                    <h4 class="awt-synopsis__author-name"><?php echo esc_html($author_name); ?></h4>
                    <p class="awt-synopsis__author-role"><?php echo esc_html($author_subtitle); ?></p>
                    <p class="awt-synopsis__author-bio"><?php echo wp_kses_post($author_bio); ?></p>
                    <a href="<?php echo esc_url($author_link); ?>" class="awt-synopsis__author-btn">
                        <?php echo esc_html($view_profile_label); ?>
                    </a>
                </div>

            </div>
        </div>
    </div>
</section>
