<?php
/**
 * Render Review Block with Dynamic Load More & Multi-Book Support
 */

if (!defined('ABSPATH')) {
    exit;
}

$posts_to_show         = isset($attributes['postsToShow']) ? intval($attributes['postsToShow']) : 3;
$selected_book_ids_str = isset($attributes['selectedBookId']) ? sanitize_text_field($attributes['selectedBookId']) : '';
$heading               = isset($attributes['heading']) ? $attributes['heading'] : __('Happy Readers!', 'author-website-templates');
$show_curve            = isset($attributes['showCurve']) ? (bool) $attributes['showCurve'] : true;
$curve_color           = isset($attributes['curveColor']) ? sanitize_hex_color($attributes['curveColor']) : '#FFFDF5';
$review_style          = isset($attributes['reviewStyle']) ? sanitize_text_field($attributes['reviewStyle']) : 'fun';
$is_fun                = $review_style === 'fun';

// Styles
$section_bg_color = isset($attributes['sectionBgColor']) ? sanitize_hex_color($attributes['sectionBgColor']) : '';
$text_color       = isset($attributes['textColor']) ? sanitize_hex_color($attributes['textColor']) : '';
$card_bg_color    = isset($attributes['cardBgColor']) ? sanitize_hex_color($attributes['cardBgColor']) : '';
$star_color       = isset($attributes['starColor']) ? sanitize_hex_color($attributes['starColor']) : '';

// CSS Variables for scoped styling
$styles = [];
if (!empty($section_bg_color)) {
    $styles[] = '--awt-reviews-bg: ' . $section_bg_color;
}
if (!empty($text_color)) {
    $styles[] = '--awt-reviews-text-color: ' . $text_color;
}
if (!empty($card_bg_color)) {
    $styles[] = '--awt-reviews-card-bg: ' . $card_bg_color;
}
if (!empty($star_color)) {
    $styles[] = '--awt-reviews-star-color: ' . $star_color;
}
if (!empty($curve_color)) {
    $styles[] = '--awt-reviews-curve-color: ' . $curve_color;
}

$inline_style = !empty($styles) ? ' style="' . esc_attr(implode('; ', $styles)) . '"' : '';

// Query Arguments
$args = [
    'post_type'      => 'book_reviews',
    'posts_per_page' => $posts_to_show,
    'post_status'    => 'publish',
    'orderby'        => 'date',
    'order'          => 'DESC',
];

if (!empty($selected_book_ids_str)) {
    $book_ids_array = array_map('intval', array_map('trim', explode(',', $selected_book_ids_str)));
    $args['meta_query'] = [
        [
            'key'     => '_rswpbs_reviewed_book',
            'value'   => $book_ids_array,
            'compare' => 'IN',
        ],
    ];
} elseif (is_singular('book')) {
    $args['meta_query'] = [
        [
            'key'     => '_rswpbs_reviewed_book',
            'value'   => get_the_ID(),
            'compare' => '=',
        ],
    ];
}

$reviews_query = new WP_Query($args);
$block_id      = 'awt-reviews-' . wp_rand();
$root_classes  = 'awt-child-reviews awt-child-reviews--' . sanitize_html_class($review_style);
?>

<section id="<?php echo esc_attr($block_id); ?>" class="<?php echo esc_attr($root_classes); ?>"<?php echo $inline_style; ?>>

    <?php if ($show_curve && $is_fun): ?>
        <div class="awt-child-reviews__curve">
            <svg viewBox="0 0 1440 100" fill="none" xmlns="http://www.w3.org/2000/svg" preserveAspectRatio="none">
                <path d="M0 0H1440V100C1192.5 50.503 919.5 25.503 720 25.503C520.5 25.503 247.5 50.503 0 100V0Z"
                    fill="<?php echo esc_attr($curve_color); ?>" />
            </svg>
        </div>
    <?php endif; ?>

    <div class="awt-child-reviews__container <?php echo ($show_curve && $is_fun) ? 'awt-child-reviews__container--with-curve' : ''; ?>">
        <?php if ($heading): ?>
            <header class="awt-child-reviews__header">
                <h2 class="awt-child-reviews__title">
                    <?php echo esc_html($heading); ?>
                </h2>
            </header>
        <?php endif; ?>

        <?php if ($reviews_query->have_posts()): ?>
            <div class="awt-child-reviews__grid">
                <?php
                $index = 0;
                while ($reviews_query->have_posts()):
                    $reviews_query->the_post();
                    $rating        = intval(get_post_meta(get_the_ID(), '_rswpbs_rating', true));
                    $reviewer_name = get_post_meta(get_the_ID(), '_rswpbs_reviewer_name', true);
                    $reviewer_role = get_post_meta(get_the_ID(), '_rswpbs_reviewer_role', true);
                    if (empty($reviewer_role)) {
                        $reviewer_role = __('Verified Reader', 'author-website-templates');
                    }

                    // Rotation modifier class for fun variant
                    $rot_classes = ['awt-child-reviews__card--rot-1', 'awt-child-reviews__card--rot-2', 'awt-child-reviews__card--rot-3'];
                    $rot_class   = $is_fun ? ' ' . $rot_classes[$index % 3] : '';

                    $initial        = !empty($reviewer_name) ? strtoupper(substr($reviewer_name, 0, 1)) : 'R';
                    $avatar_classes = ['awt-child-reviews__avatar--coral', 'awt-child-reviews__avatar--blue', 'awt-child-reviews__avatar--yellow'];
                    $avatar_class   = $avatar_classes[$index % 3];

                    $content           = get_the_content();
                    $unique_content_id = 'awt-review-content-' . get_the_ID();
                    $word_count        = str_word_count(strip_tags($content));
                ?>
                    <article class="awt-child-reviews__card<?php echo esc_attr($rot_class); ?>">
                        <div class="awt-child-reviews__rating">
                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                <span class="awt-child-reviews__star"><?php echo $i <= $rating ? '★' : '☆'; ?></span>
                            <?php endfor; ?>
                        </div>

                        <div class="awt-child-reviews__quote">
                            &ldquo;<?php echo esc_html(wp_trim_words($content, 25, '...')); ?>&rdquo;
                            <?php if ($word_count > 25): ?>
                                <button type="button"
                                    class="awt-child-reviews__read-more-btn"
                                    data-content-id="<?php echo esc_attr($unique_content_id); ?>">
                                    <?php esc_html_e('Read More', 'author-website-templates'); ?>
                                </button>
                                <template id="<?php echo esc_attr($unique_content_id); ?>">
                                    <?php echo wp_kses_post($content); ?>
                                </template>
                            <?php endif; ?>
                        </div>

                        <div class="awt-child-reviews__author-wrap">
                            <?php if ($is_fun): ?>
                                <div class="awt-child-reviews__avatar <?php echo esc_attr($avatar_class); ?>">
                                    <?php echo esc_html($initial); ?>
                                </div>
                            <?php endif; ?>
                            <div class="awt-child-reviews__author-info">
                                <h5 class="awt-child-reviews__author-name">
                                    <?php echo esc_html($reviewer_name); ?>
                                </h5>
                                <span class="awt-child-reviews__author-role">
                                    <?php echo esc_html($reviewer_role); ?>
                                </span>
                            </div>
                        </div>
                    </article>
                <?php
                    $index++;
                endwhile;
                wp_reset_postdata();
                ?>
            </div>
        <?php else: ?>
            <div class="awt-child-reviews__empty">
                <p><?php esc_html_e('No reviews found yet.', 'author-website-templates'); ?></p>
            </div>
        <?php endif; ?>

    </div>

    <!-- Review Modal Dialog -->
    <div class="awt-child-reviews__modal" role="dialog" aria-modal="true">
        <div class="awt-child-reviews__modal-backdrop"></div>
        <div class="awt-child-reviews__modal-dialog">
            <button type="button" class="awt-child-reviews__modal-close" aria-label="<?php esc_attr_e('Close review', 'author-website-templates'); ?>">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
            <div class="awt-child-reviews__modal-stars">★★★★★</div>
            <div class="awt-child-reviews__modal-body"></div>
        </div>
    </div>
</section>