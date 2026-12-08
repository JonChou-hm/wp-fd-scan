<?php
/**
 * Render Book Page Reviews [Author Pro] Block
 * Pure Semantic HTML and BEM Architecture with awt- prefix
 *
 * @var array $attributes Block attributes.
 * @var array $content Block content.
 * @var array $block Block instance.
 */

$block_id = isset($attributes['blockId']) ? $attributes['blockId'] : '';
if (empty($block_id)) {
    $block_id = 'awt-book-reviews-' . uniqid();
}

$anchor     = isset($attributes['anchor']) ? $attributes['anchor'] : '';
$element_id = !empty($anchor) ? $anchor : $block_id;

$section_title   = !empty($attributes['sectionTitle']) ? $attributes['sectionTitle'] : __('Customer Reviews', 'author-website-templates');
$form_title      = !empty($attributes['formTitle']) ? $attributes['formTitle'] : __('Write a Review', 'author-website-templates');
$submit_btn_text = !empty($attributes['submitBtnText']) ? $attributes['submitBtnText'] : __('Submit Review', 'author-website-templates');

// Labels & Text
$sort_label_most_recent = !empty($attributes['sortLabelMostRecent']) ? $attributes['sortLabelMostRecent'] : __('Most Recent', 'author-website-templates');
$sort_label_highest     = !empty($attributes['sortLabelHighest']) ? $attributes['sortLabelHighest'] : __('Highest Rated', 'author-website-templates');
$sort_label_lowest      = !empty($attributes['sortLabelLowest']) ? $attributes['sortLabelLowest'] : __('Lowest Rated', 'author-website-templates');

$text_based_on       = !empty($attributes['textBasedOn']) ? $attributes['textBasedOn'] : __('Based on', 'author-website-templates');
$text_reviews_suffix = !empty($attributes['textReviewsSuffix']) ? $attributes['textReviewsSuffix'] : __('reviews', 'author-website-templates');
$text_star           = !empty($attributes['textStar']) ? $attributes['textStar'] : __('Star', 'author-website-templates');

$cta_heading     = !empty($attributes['ctaHeading']) ? $attributes['ctaHeading'] : __('Share your thoughts', 'author-website-templates');
$cta_description = !empty($attributes['ctaDescription']) ? $attributes['ctaDescription'] : __("If you've read this book, we'd love to hear what you think!", 'author-website-templates');
$cta_button_text = !empty($attributes['ctaButtonText']) ? $attributes['ctaButtonText'] : __('Write a Review', 'author-website-templates');

$label_name           = !empty($attributes['labelName']) ? $attributes['labelName'] : __('Name *', 'author-website-templates');
$label_email          = !empty($attributes['labelEmail']) ? $attributes['labelEmail'] : __('Email *', 'author-website-templates');
$label_rating         = !empty($attributes['labelRating']) ? $attributes['labelRating'] : __('Rating *', 'author-website-templates');
$label_review_title   = !empty($attributes['labelReviewTitle']) ? $attributes['labelReviewTitle'] : __('Review Title *', 'author-website-templates');
$label_review_content = !empty($attributes['labelReviewContent']) ? $attributes['labelReviewContent'] : __('Your Review *', 'author-website-templates');

$msg_no_reviews = !empty($attributes['msgNoReviews']) ? $attributes['msgNoReviews'] : __('No reviews yet. Be the first to review!', 'author-website-templates');

$book_id   = get_the_ID();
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

// 1. Fetch Reviews
$paged = (get_query_var('paged')) ? get_query_var('paged') : 1;
$args = array(
    'post_type'      => 'book_reviews',
    'posts_per_page' => 5,
    'paged'          => $paged,
    'meta_query'     => array(
        array(
            'key'     => '_rswpbs_reviewed_book',
            'value'   => $book_id,
            'compare' => '='
        )
    )
);
$reviews_query = new WP_Query($args);
$total_reviews = (int) $reviews_query->found_posts;

// 2. Calculate Stats
$stats_args = $args;
$stats_args['posts_per_page'] = -1;
$stats_args['paged']          = 1;
$all_reviews                  = get_posts($stats_args);

$total_rating_sum = 0;
$star_counts      = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];

foreach ($all_reviews as $review) {
    $rating = intval(get_post_meta($review->ID, '_rswpbs_rating', true));
    if ($rating >= 1 && $rating <= 5) {
        $total_rating_sum += $rating;
        $star_counts[$rating]++;
    }
}

$reviews_count = count($all_reviews);
$avg_rating    = ($reviews_count > 0) ? round($total_rating_sum / $reviews_count, 1) : 0;

// Star rendering helper
if (!function_exists('awt_book_reviews_render_stars')) {
    function awt_book_reviews_render_stars($rating) {
        $html = '<div class="awt-book-reviews__stars" aria-label="' . sprintf(esc_attr__('Rated %s out of 5', 'author-website-templates'), $rating) . '">';
        for ($i = 1; $i <= 5; $i++) {
            $is_filled = ($i <= $rating) ? 'is-awt-filled' : '';
            $html .= '<svg class="awt-book-reviews__star ' . $is_filled . '" viewBox="0 0 640 640" fill="currentColor" aria-hidden="true">';
            $html .= '<path d="M341.5 45.1C337.4 37.1 329.1 32 320.1 32C311.1 32 302.8 37.1 298.7 45.1L225.1 189.3L65.2 214.7C56.3 216.1 48.9 222.4 46.1 231C43.3 239.6 45.6 249 51.9 255.4L166.3 369.9L141.1 529.8C139.7 538.7 143.4 547.7 150.7 553C158 558.3 167.6 559.1 175.7 555L320.1 481.6L464.4 555C472.4 559.1 482.1 558.3 489.4 553C496.7 547.7 500.4 538.8 499 529.8L473.7 369.9L588.1 255.4C594.5 249 596.7 239.6 593.9 231C591.1 222.4 583.8 216.1 574.8 214.7L415 189.3L341.5 45.1z"/>';
            $html .= '</svg>';
        }
        $html .= '</div>';
        return $html;
    }
}

$wrapper_attributes = get_block_wrapper_attributes([
    'class' => 'awt-book-reviews',
    'id'    => $element_id,
]);
?>

<section <?php echo $wrapper_attributes; ?>>
    <div class="awt-book-reviews__container">
        <div class="awt-book-reviews__layout">
            
            <!-- Left Column: Stats & CTA -->
            <aside class="awt-book-reviews__stats-col">
                <!-- Summary Card -->
                <div class="awt-book-reviews__summary">
                    <div class="awt-book-reviews__average"><?php echo esc_html(number_format((float) $avg_rating, 1)); ?></div>
                    <div class="awt-book-reviews__summary-stars">
                        <?php echo awt_book_reviews_render_stars(round($avg_rating)); ?>
                    </div>
                    <p class="awt-book-reviews__summary-count">
                        <?php echo esc_html($text_based_on); ?> <?php echo esc_html($total_reviews); ?> <?php echo esc_html($text_reviews_suffix); ?>
                    </p>
                </div>

                <!-- Progress Bars -->
                <div class="awt-book-reviews__progress-list">
                    <?php for ($star = 5; $star >= 1; $star--) : 
                        $count   = $star_counts[$star];
                        $percent = ($total_reviews > 0) ? ($count / $total_reviews) * 100 : 0;
                    ?>
                    <div class="awt-book-reviews__progress-item">
                        <span class="awt-book-reviews__progress-label"><?php echo $star; ?> <?php echo esc_html($text_star); ?></span>
                        <div class="awt-book-reviews__progress-bar">
                            <div class="awt-book-reviews__progress-fill" style="width: <?php echo esc_attr($percent); ?>%;"></div>
                        </div>
                        <span class="awt-book-reviews__progress-percent"><?php echo round($percent); ?>%</span>
                    </div>
                    <?php endfor; ?>
                </div>

                <!-- CTA Box -->
                <div class="awt-book-reviews__cta-box">
                    <h3 class="awt-book-reviews__cta-title"><?php echo esc_html($cta_heading); ?></h3>
                    <p class="awt-book-reviews__cta-desc"><?php echo esc_html($cta_description); ?></p>
                    <a href="#write-review" class="awt-book-reviews__cta-btn"><?php echo esc_html($cta_button_text); ?></a>
                </div>
            </aside>

            <!-- Right Column: Review List & Form -->
            <main class="awt-book-reviews__main-col">
                <header class="awt-book-reviews__header">
                    <h2 class="awt-book-reviews__title"><?php echo esc_html($section_title); ?></h2>
                    
                    <div class="awt-book-reviews__sorting">
                        <select class="awt-book-reviews__sort-select" aria-label="<?php esc_attr_e('Sort reviews', 'author-website-templates'); ?>">
                            <option><?php echo esc_html($sort_label_most_recent); ?></option>
                            <option><?php echo esc_html($sort_label_highest); ?></option>
                            <option><?php echo esc_html($sort_label_lowest); ?></option>
                        </select>
                        <div class="awt-book-reviews__sort-icon" aria-hidden="true">
                            <svg viewBox="0 0 20 20" fill="currentColor">
                                <path d="M9.293 12.95l.707.707L15.657 8l-1.414-1.414L10 10.828 5.757 6.586 4.343 8z"/>
                            </svg>
                        </div>
                    </div>
                </header>
                
                <?php if ($reviews_query->have_posts()) : ?>
                    <div class="awt-book-reviews__list">
                    <?php 
                    while ($reviews_query->have_posts()) : 
                        $reviews_query->the_post(); 
                        $reviewer_email = get_post_meta(get_the_ID(), '_rswpbs_reviewer_email', true);
                        $reviewer_name  = get_post_meta(get_the_ID(), '_rswpbs_reviewer_name', true) ?: get_the_title();
                        $rating         = get_post_meta(get_the_ID(), '_rswpbs_rating', true);
                        $avatar_url     = get_avatar_url($reviewer_email, ['default' => 'mp']);
                    ?>
                        <article class="awt-book-reviews__item">
                            <div class="awt-book-reviews__avatar-wrap">
                                <img src="<?php echo esc_url($avatar_url); ?>" alt="<?php echo esc_attr($reviewer_name); ?>" class="awt-book-reviews__avatar">
                            </div>
                            <div class="awt-book-reviews__item-content">
                                <div class="awt-book-reviews__item-header">
                                    <div class="awt-book-reviews__author-box">
                                        <h4 class="awt-book-reviews__reviewer-name"><?php echo esc_html($reviewer_name); ?></h4>
                                        <time class="awt-book-reviews__review-date" datetime="<?php echo get_the_date('c'); ?>"><?php echo get_the_date(); ?></time>
                                    </div>
                                    <div class="awt-book-reviews__item-stars">
                                        <?php echo awt_book_reviews_render_stars(intval($rating)); ?>
                                    </div>
                                </div>
                                <?php if (get_the_title()) : ?>
                                <h5 class="awt-book-reviews__review-title"><?php the_title(); ?></h5>
                                <?php endif; ?>
                                <div class="awt-book-reviews__review-content awt-prose">
                                    <?php the_content(); ?>
                                </div>
                            </div>
                        </article>
                    <?php endwhile; wp_reset_postdata(); ?>
                    </div>
                    
                    <!-- Pagination -->
                    <?php 
                    $total_pages = (int) $reviews_query->max_num_pages;
                    if ($total_pages > 1) :
                        $prev_icon = '<svg viewBox="0 0 640 640" fill="currentColor" aria-hidden="true"><path d="M169.4 297.4C156.9 309.9 156.9 330.2 169.4 342.7L361.4 534.7C373.9 547.2 394.2 547.2 406.7 534.7C419.2 522.2 419.2 501.9 406.7 489.4L237.3 320L406.6 150.6C419.1 138.1 419.1 117.8 406.6 105.3C394.1 92.8 373.8 92.8 361.3 105.3L169.3 297.3z"/></svg>';
                        $next_icon = '<svg viewBox="0 0 640 640" fill="currentColor" aria-hidden="true"><path d="M471.1 297.4C483.6 309.9 483.6 330.2 471.1 342.7L279.1 534.7C266.6 547.2 246.3 547.2 233.8 534.7C221.3 522.2 221.3 501.9 233.8 489.4L403.2 320L233.9 150.6C221.4 138.1 221.4 117.8 233.9 105.3C246.4 92.8 266.7 92.8 279.2 105.3L471.2 297.3z"/></svg>';

                        $pagination = paginate_links(array(
                            'base'      => str_replace(999999999, '%#%', esc_url(get_pagenum_link(999999999))),
                            'format'    => '?paged=%#%',
                            'current'   => max(1, get_query_var('paged')),
                            'total'     => $total_pages,
                            'prev_text' => $prev_icon,
                            'next_text' => $next_icon,
                            'type'      => 'array',
                        ));

                        if (is_array($pagination)) :
                        ?>
                        <nav class="awt-book-reviews__pagination" aria-label="<?php esc_attr_e('Reviews pagination', 'author-website-templates'); ?>">
                            <?php foreach ($pagination as $page) : ?>
                                <span class="awt-book-reviews__page-link"><?php echo $page; ?></span>
                            <?php endforeach; ?>
                        </nav>
                        <?php 
                        endif;
                    endif; 
                    ?>

                <?php else : ?>
                    <p class="awt-book-reviews__empty"><?php echo esc_html($msg_no_reviews); ?></p>
                <?php endif; ?>

                <!-- Submission Form -->
                <div id="write-review" class="awt-book-reviews__form-wrap">
                    <h3 class="awt-book-reviews__form-title"><?php echo esc_html($form_title); ?></h3>
                    
                    <form id="rswpbs-review-form" action="" method="post" class="awt-book-reviews__form">
                        <?php wp_nonce_field('rswpbs_submit_review', '_rswpbs_submit_review_nonce'); ?>
                        <input type="hidden" name="action" value="rswpbs_submit_review_form">
                        <input type="hidden" name="current_post_id" value="<?php echo esc_attr($book_id); ?>">
                        <input type="hidden" name="rating" value="5">

                        <div class="awt-book-reviews__form-row">
                            <div class="awt-book-reviews__form-group">
                                <label class="awt-book-reviews__form-label"><?php echo esc_html($label_name); ?></label>
                                <input type="text" name="reviewer_name" required class="awt-book-reviews__form-input">
                            </div>
                            <div class="awt-book-reviews__form-group">
                                <label class="awt-book-reviews__form-label"><?php echo esc_html($label_email); ?></label>
                                <input type="email" name="reviewer_email" required class="awt-book-reviews__form-input">
                            </div>
                        </div>

                        <div class="awt-book-reviews__form-group">
                            <label class="awt-book-reviews__form-label"><?php echo esc_html($label_rating); ?></label>
                            <div class="awt-book-reviews__star-rating-select">
                                <?php for ($i = 1; $i <= 5; $i++) : ?>
                                    <svg 
                                        class="awt-book-reviews__star-icon is-awt-active" 
                                        data-rating="<?php echo $i; ?>"
                                        fill="currentColor" 
                                        xmlns="http://www.w3.org/2000/svg" 
                                        viewBox="0 0 640 640"
                                        role="button"
                                        aria-label="<?php printf(esc_attr__('%d Star', 'author-website-templates'), $i); ?>">
                                        <path d="M341.5 45.1C337.4 37.1 329.1 32 320.1 32C311.1 32 302.8 37.1 298.7 45.1L225.1 189.3L65.2 214.7C56.3 216.1 48.9 222.4 46.1 231C43.3 239.6 45.6 249 51.9 255.4L166.3 369.9L141.1 529.8C139.7 538.7 143.4 547.7 150.7 553C158 558.3 167.6 559.1 175.7 555L320.1 481.6L464.4 555C472.4 559.1 482.1 558.3 489.4 553C496.7 547.7 500.4 538.8 499 529.8L473.7 369.9L588.1 255.4C594.5 249 596.7 239.6 593.9 231C591.1 222.4 583.8 216.1 574.8 214.7L415 189.3L341.5 45.1z"/>
                                    </svg>
                                <?php endfor; ?>
                            </div>
                        </div>

                        <div class="awt-book-reviews__form-group">
                            <label class="awt-book-reviews__form-label"><?php echo esc_html($label_review_title); ?></label>
                            <input type="text" name="review_title" required class="awt-book-reviews__form-input">
                        </div>

                        <div class="awt-book-reviews__form-group">
                            <label class="awt-book-reviews__form-label"><?php echo esc_html($label_review_content); ?></label>
                            <textarea name="reviewer_comment" rows="5" required class="awt-book-reviews__form-textarea"></textarea>
                        </div>

                        <button type="submit" class="awt-book-reviews__submit-btn">
                            <?php echo esc_html($submit_btn_text); ?>
                        </button>
                    </form>
                </div>
            </main>
        </div>
    </div>
</section>
