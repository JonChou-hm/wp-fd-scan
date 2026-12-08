<?php
/**
 * Book List Block - Server-Side Render
 * 
 * @package Author_Website_Templates
 * @since 1.0.9
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Extract attributes
$posts_to_show   = isset($attributes['postsToShow']) ? absint($attributes['postsToShow']) : 5;
$categories      = isset($attributes['categories']) ? sanitize_text_field($attributes['categories']) : '';
$show_load_more  = isset($attributes['showLoadMore']) ? (bool) $attributes['showLoadMore'] : true;
$load_more_text  = isset($attributes['loadMoreText']) ? sanitize_text_field($attributes['loadMoreText']) : __('Load More Books', 'author-website-templates');
$block_id        = isset($attributes['blockId']) ? sanitize_text_field($attributes['blockId']) : 'awt-book-list-' . wp_rand();
$book_list_style = isset($attributes['bookListStyle']) ? sanitize_text_field($attributes['bookListStyle']) : 'fun';

// Display Toggles
$show_category    = isset($attributes['showCategory']) ? (bool) $attributes['showCategory'] : true;
$show_description = isset($attributes['showDescription']) ? (bool) $attributes['showDescription'] : true;
$show_buy_btn     = isset($attributes['showBuyBtn']) ? (bool) $attributes['showBuyBtn'] : true;
$show_details_btn = isset($attributes['showDetailsBtn']) ? (bool) $attributes['showDetailsBtn'] : true;
$desc_source      = isset($attributes['descSource']) ? sanitize_text_field($attributes['descSource']) : 'excerpt';

// Colors
$title_color = isset($attributes['titleColor']) ? sanitize_hex_color($attributes['titleColor']) : '';
$desc_color  = isset($attributes['descColor']) ? sanitize_hex_color($attributes['descColor']) : '';
$cat_color   = isset($attributes['catColor']) ? sanitize_hex_color($attributes['catColor']) : '';

// Buy Button Colors
$btn_bg           = isset($attributes['btnBg']) ? sanitize_hex_color($attributes['btnBg']) : '';
$btn_text         = isset($attributes['btnText']) ? sanitize_hex_color($attributes['btnText']) : '';
$btn_border       = isset($attributes['btnBorder']) ? sanitize_hex_color($attributes['btnBorder']) : '';
$btn_hover_bg     = isset($attributes['btnHoverBg']) ? sanitize_hex_color($attributes['btnHoverBg']) : '';
$btn_hover_text   = isset($attributes['btnHoverText']) ? sanitize_hex_color($attributes['btnHoverText']) : '';
$btn_hover_border = isset($attributes['btnHoverBorder']) ? sanitize_hex_color($attributes['btnHoverBorder']) : '';

// View Button Colors
$view_btn_bg           = isset($attributes['viewBtnBg']) ? sanitize_hex_color($attributes['viewBtnBg']) : '';
$view_btn_text         = isset($attributes['viewBtnText']) ? sanitize_hex_color($attributes['viewBtnText']) : '';
$view_btn_border       = isset($attributes['viewBtnBorder']) ? sanitize_hex_color($attributes['viewBtnBorder']) : '';
$view_btn_hover_bg     = isset($attributes['viewBtnHoverBg']) ? sanitize_hex_color($attributes['viewBtnHoverBg']) : '';
$view_btn_hover_text   = isset($attributes['viewBtnHoverText']) ? sanitize_hex_color($attributes['viewBtnHoverText']) : '';
$view_btn_hover_border = isset($attributes['viewBtnHoverBorder']) ? sanitize_hex_color($attributes['viewBtnHoverBorder']) : '';

// Load More Button Colors
$loadmore_bg         = isset($attributes['loadMoreBtnBg']) ? sanitize_hex_color($attributes['loadMoreBtnBg']) : '';
$loadmore_text       = isset($attributes['loadMoreBtnText']) ? sanitize_hex_color($attributes['loadMoreBtnText']) : '';
$loadmore_hover_bg   = isset($attributes['loadMoreBtnHoverBg']) ? sanitize_hex_color($attributes['loadMoreBtnHoverBg']) : '';
$loadmore_hover_text = isset($attributes['loadMoreBtnHoverText']) ? sanitize_hex_color($attributes['loadMoreBtnHoverText']) : '';

// Build query arguments
$args = array(
    'post_type'      => 'book',
    'posts_per_page' => $posts_to_show,
    'post_status'    => 'publish',
    'paged'          => 1,
);

if (!empty($categories)) {
    $cat_ids = array_map('absint', explode(',', $categories));
    $args['tax_query'] = array(
        array(
            'taxonomy' => 'book-category',
            'field'    => 'term_id',
            'terms'    => $cat_ids,
        ),
    );
}

$book_query = new WP_Query($args);

// Prepare data attributes for AJAX
$query_data = array(
    'post_type'      => 'book',
    'posts_per_page' => $posts_to_show,
    'categories'     => $categories,
);

// CSS Variables for Container
$css_variables = [
    '--awt-book-list-title-color'          => $title_color,
    '--awt-book-list-desc-color'           => $desc_color,
    '--awt-book-list-cat-color'            => $cat_color,
    '--awt-book-list-btn-bg'               => $btn_bg,
    '--awt-book-list-btn-text'             => $btn_text,
    '--awt-book-list-btn-border'           => $btn_border,
    '--awt-book-list-btn-hover-bg'         => $btn_hover_bg,
    '--awt-book-list-btn-hover-text'       => $btn_hover_text,
    '--awt-book-list-btn-hover-border'     => $btn_hover_border,
    '--awt-book-list-view-btn-bg'          => $view_btn_bg,
    '--awt-book-list-view-btn-text'        => $view_btn_text,
    '--awt-book-list-view-btn-border'      => $view_btn_border,
    '--awt-book-list-view-btn-hover-bg'    => $view_btn_hover_bg,
    '--awt-book-list-view-btn-hover-text'  => $view_btn_hover_text,
    '--awt-book-list-view-btn-hover-border'=> $view_btn_hover_border,
    '--awt-book-list-loadmore-bg'          => $loadmore_bg,
    '--awt-book-list-loadmore-text'        => $loadmore_text,
    '--awt-book-list-loadmore-hover-bg'    => $loadmore_hover_bg,
    '--awt-book-list-loadmore-hover-text'  => $loadmore_hover_text,
];

$styles = [];
foreach ($css_variables as $var => $value) {
    if (!empty($value)) {
        $styles[] = "{$var}: {$value}";
    }
}
$inline_style = !empty($styles) ? ' style="' . esc_attr(implode('; ', $styles)) . '"' : '';

$root_classes = 'awt-child-book-list awt-child-book-list--' . sanitize_html_class($book_list_style);
?>

<div class="<?php echo esc_attr($root_classes); ?>" id="<?php echo esc_attr($block_id); ?>"
    <?php echo $inline_style; ?>
    data-query="<?php echo esc_attr(wp_json_encode($query_data)); ?>" 
    data-current-page="1"
    data-max-pages="<?php echo esc_attr($book_query->max_num_pages); ?>">
    
    <div class="awt-child-book-list__container">
        <div class="awt-child-book-list__grid">
            <?php
            if ($book_query->have_posts()) :
                while ($book_query->have_posts()) :
                    $book_query->the_post();

                    $single_book_id = get_the_ID();
                    $permalink       = get_permalink();
                    $title           = get_the_title();
                    
                    // Description Logic
                    if ($desc_source === 'full') {
                        $description = wp_trim_words(strip_tags(get_the_content()), 50, '...');
                    } else {
                        $description = get_post_meta($single_book_id, '_rsbs_short_description', true);
                        if (!$description) {
                            $description = get_the_excerpt();
                        }
                    }

                    $thumbnail = get_the_post_thumbnail_url($single_book_id, 'large');

                    // Category
                    $terms    = get_the_terms($single_book_id, 'book-category');
                    $category = (!empty($terms) && !is_wp_error($terms)) ? $terms[0]->name : __('Children\'s Book', 'author-website-templates');

                    // Buy Link
                    $buy_url = get_post_meta($single_book_id, 'awt_book_buy_url', true);
                    if (!$buy_url) {
                        $buy_url = get_post_meta($single_book_id, '_rsbs_buy_btn_link', true);
                    }
                    if (!$buy_url) {
                        $buy_url = '#';
                    }
                    ?>
                    <article class="awt-child-book-list__card">
                        <div class="awt-child-book-list__cover-wrap">
                            <a href="<?php echo esc_url($permalink); ?>" class="awt-child-book-list__cover-link">
                                <?php if ($thumbnail): ?>
                                    <img src="<?php echo esc_url($thumbnail); ?>" alt="<?php echo esc_attr($title); ?>"
                                        class="awt-child-book-list__cover">
                                <?php else: ?>
                                    <div class="awt-child-book-list__no-cover">
                                        <?php esc_html_e('No Cover', 'author-website-templates'); ?>
                                    </div>
                                <?php endif; ?>
                            </a>
                        </div>

                        <div class="awt-child-book-list__info">
                            <?php if ($show_category): ?>
                                <span class="awt-child-book-list__category">
                                    <?php echo esc_html($category); ?>
                                </span>
                            <?php endif; ?>

                            <h3 class="awt-child-book-list__book-title">
                                <a href="<?php echo esc_url($permalink); ?>">
                                    <?php echo esc_html($title); ?>
                                </a>
                            </h3>

                            <?php if ($show_description && !empty($description)): ?>
                                <p class="awt-child-book-list__description">
                                    <?php echo wp_kses_post($description); ?>
                                </p>
                            <?php endif; ?>

                            <div class="awt-child-book-list__actions">
                                <?php if ($show_buy_btn): ?>
                                    <a href="<?php echo esc_url($buy_url); ?>" class="awt-child-book-list__btn awt-child-book-list__btn--buy">
                                        <?php esc_html_e('Buy Now', 'author-website-templates'); ?>
                                    </a>
                                <?php endif; ?>
                                
                                <?php if ($show_details_btn): ?>
                                    <a href="<?php echo esc_url($permalink); ?>" class="awt-child-book-list__btn awt-child-book-list__btn--details">
                                        <?php esc_html_e('View Details', 'author-website-templates'); ?>
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>

                    <?php if ($book_query->current_post + 1 < $book_query->post_count): ?>
                        <hr class="awt-child-book-list__divider">
                    <?php endif; ?>

                <?php
                endwhile;
                wp_reset_postdata();
            else :
            ?>
                <p class="awt-child-book-list__empty">
                    <?php esc_html_e('No books found.', 'author-website-templates'); ?>
                </p>
            <?php
            endif;
            ?>
        </div>

        <?php if ($show_load_more && $book_query->max_num_pages > 1): ?>
            <div class="awt-child-book-list__load-more-wrap">
                <button id="awt-load-more-btn-<?php echo esc_attr($block_id); ?>" 
                    class="awt-child-book-list__load-more-btn"
                    data-container="#<?php echo esc_attr($block_id); ?>">
                    <?php echo esc_html($load_more_text); ?>
                </button>
            </div>
        <?php endif; ?>
    </div>
</div>