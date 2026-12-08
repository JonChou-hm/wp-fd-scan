<?php
/**
 * Render Reviews [Author Pro] Block
 * Pure Semantic HTML and BEM Architecture with awt- prefix
 *
 * @var array $attributes Block attributes.
 * @var array $content Block content.
 * @var array $block Block instance.
 */

$block_id = isset($attributes['blockId']) ? $attributes['blockId'] : '';
if (empty($block_id)) {
    $block_id = 'awt-reviews-' . uniqid();
}

$anchor     = isset($attributes['anchor']) ? $attributes['anchor'] : '';
$element_id = !empty($anchor) ? $anchor : $block_id;

$section_title = isset($attributes['sectionTitle']) ? $attributes['sectionTitle'] : __('What Readers Say', 'author-website-templates');
$posts_to_show = isset($attributes['postsToShow']) ? (int) $attributes['postsToShow'] : 3;
$order         = isset($attributes['order']) ? $attributes['order'] : 'DESC';

$bg_color       = isset($attributes['bgColor']) ? $attributes['bgColor'] : '#0f172a';
$card_bg_color  = isset($attributes['cardBgColor']) ? $attributes['cardBgColor'] : 'rgba(255, 255, 255, 0.1)';
$accent_color   = isset($attributes['accentColor']) ? $attributes['accentColor'] : '#ea580c';
$text_color     = isset($attributes['textColor']) ? $attributes['textColor'] : '#d1d5db';
$author_color   = isset($attributes['authorColor']) ? $attributes['authorColor'] : '#ffffff';
$padding_top    = isset($attributes['paddingTop']) ? (int) $attributes['paddingTop'] : 96;
$padding_bottom = isset($attributes['paddingBottom']) ? (int) $attributes['paddingBottom'] : 96;

// Scoped CSS Custom Properties
$inline_styles = [
    "--awt-reviews-bg: {$bg_color};",
    "--awt-reviews-card-bg: {$card_bg_color};",
    "--awt-reviews-accent: {$accent_color};",
    "--awt-reviews-text: {$text_color};",
    "--awt-reviews-author: {$author_color};",
    "--awt-reviews-pt: {$padding_top}px;",
    "--awt-reviews-pb: {$padding_bottom}px;",
];

$wrapper_attributes = get_block_wrapper_attributes([
    'class' => 'awt-reviews',
    'style' => implode(' ', $inline_styles),
    'id'    => $element_id,
]);

// Query Arguments
$args = array(
    'post_type'      => 'book_reviews',
    'posts_per_page' => $posts_to_show,
    'post_status'    => 'publish',
    'order'          => $order,
    'orderby'        => 'date',
);

$selected_book_id = isset($attributes['selectedBookId']) ? $attributes['selectedBookId'] : '0';

if ($selected_book_id && $selected_book_id !== '0') {
    $args['meta_query'] = array(
        array(
            'key'     => '_rswpbs_reviewed_book',
            'value'   => $selected_book_id,
            'compare' => '='
        )
    );
}

$reviews_query = new WP_Query($args);
?>

<section <?php echo $wrapper_attributes; ?>>
    <div class="awt-reviews__container">
        <?php if (!empty($section_title)) : ?>
            <header class="awt-reviews__header">
                <h2 class="awt-reviews__title"><?php echo esc_html($section_title); ?></h2>
            </header>
        <?php endif; ?>

        <?php if ($reviews_query->have_posts()) : ?>
            <div class="awt-reviews__grid">
                <?php 
                while ($reviews_query->have_posts()) : 
                    $reviews_query->the_post(); 
                    $rating        = get_post_meta(get_the_ID(), '_rswpbs_rating', true);
                    $rating        = $rating ? intval($rating) : 5;
                    $reviewer_name = get_post_meta(get_the_ID(), '_rswpbs_reviewer_name', true) ?: get_the_title();
                    $content       = get_the_content();
                    if (empty($content)) {
                        $content = get_the_excerpt();
                    }
                ?>
                    <article class="awt-reviews__card">
                        <div class="awt-reviews__rating">
                            <div class="awt-reviews__stars" aria-label="<?php printf(esc_attr__('Rated %d out of 5 stars', 'author-website-templates'), $rating); ?>">
                                <?php for ($i = 1; $i <= 5; $i++) : ?>
                                    <svg class="awt-reviews__star <?php echo $i <= $rating ? 'is-awt-filled' : ''; ?>" viewBox="0 0 640 640" fill="currentColor" aria-hidden="true">
                                        <path d="M341.5 45.1C337.4 37.1 329.1 32 320.1 32C311.1 32 302.8 37.1 298.7 45.1L225.1 189.3L65.2 214.7C56.3 216.1 48.9 222.4 46.1 231C43.3 239.6 45.6 249 51.9 255.4L166.3 369.9L141.1 529.8C139.7 538.7 143.4 547.7 150.7 553C158 558.3 167.6 559.1 175.7 555L320.1 481.6L464.4 555C472.4 559.1 482.1 558.3 489.4 553C496.7 547.7 500.4 538.8 499 529.8L473.7 369.9L588.1 255.4C594.5 249 596.7 239.6 593.9 231C591.1 222.4 583.8 216.1 574.8 214.7L415 189.3L341.5 45.1z"/>
                                    </svg>
                                <?php endfor; ?>
                            </div>
                        </div>

                        <p class="awt-reviews__text">"<?php echo esc_html(wp_trim_words(strip_tags($content), 30, '...')); ?>"</p>
                        
                        <footer class="awt-reviews__author">
                            <span class="awt-reviews__author-name">- <?php echo esc_html($reviewer_name); ?></span>
                        </footer>
                    </article>
                <?php endwhile; wp_reset_postdata(); ?>
            </div>
        <?php else : ?>
            <p class="awt-reviews__empty"><?php esc_html_e('No reviews found.', 'author-website-templates'); ?></p>
        <?php endif; ?>
    </div>
</section>
