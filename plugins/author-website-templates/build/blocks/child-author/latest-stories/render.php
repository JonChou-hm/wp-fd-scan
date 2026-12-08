<?php
/**
 * Render callback for the Latest Stories block.
 *
 * @package AuthorWebsiteTemplates
 */

if (!defined('ABSPATH')) {
    exit;
}

$posts_to_show   = isset($attributes['postsToShow']) ? intval($attributes['postsToShow']) : 3;
$order           = isset($attributes['order']) ? sanitize_text_field($attributes['order']) : 'desc';
$order_by        = isset($attributes['orderBy']) ? sanitize_text_field($attributes['orderBy']) : 'date';
$section_title   = isset($attributes['sectionTitle']) ? $attributes['sectionTitle'] : __('Latest Adventures', 'author-website-templates');
$read_more_text  = isset($attributes['readMoreText']) ? $attributes['readMoreText'] : __('Read Adventure', 'author-website-templates');
$show_date       = isset($attributes['showDate']) ? (bool) $attributes['showDate'] : true;
$show_category   = isset($attributes['showCategory']) ? (bool) $attributes['showCategory'] : true;
$show_excerpt    = isset($attributes['showExcerpt']) ? (bool) $attributes['showExcerpt'] : true;
$show_read_more  = isset($attributes['showReadMore']) ? (bool) $attributes['showReadMore'] : true;
$show_view_all   = isset($attributes['showViewAll']) ? (bool) $attributes['showViewAll'] : true;
$view_all_text   = isset($attributes['viewAllText']) ? $attributes['viewAllText'] : __('View All Posts →', 'author-website-templates');
$view_all_url    = isset($attributes['viewAllUrl']) ? $attributes['viewAllUrl'] : '#';

$stories_style   = isset($attributes['storiesStyle']) ? sanitize_text_field($attributes['storiesStyle']) : 'fun';
$is_elegant      = $stories_style === 'elegant';

$section_bg_color = isset($attributes['sectionBgColor']) ? sanitize_hex_color($attributes['sectionBgColor']) : ($is_elegant ? '#ffffff' : '#FFFDF5');
$card_bg_color    = isset($attributes['cardBgColor']) ? sanitize_hex_color($attributes['cardBgColor']) : '#ffffff';
$title_color      = isset($attributes['titleColor']) ? sanitize_hex_color($attributes['titleColor']) : '';
$meta_color       = isset($attributes['metaColor']) ? sanitize_hex_color($attributes['metaColor']) : '';
$read_more_color  = isset($attributes['readMoreColor']) && !empty($attributes['readMoreColor']) ? sanitize_hex_color($attributes['readMoreColor']) : $meta_color;
$view_all_color   = isset($attributes['viewAllColor']) && !empty($attributes['viewAllColor']) ? sanitize_hex_color($attributes['viewAllColor']) : '';

// CSS variables for root container
$styles = [];
if (!empty($section_bg_color)) {
    $styles[] = '--awt-stories-bg: ' . $section_bg_color;
}
if (!empty($card_bg_color)) {
    $styles[] = '--awt-stories-card-bg: ' . $card_bg_color;
}
if (!empty($title_color)) {
    $styles[] = '--awt-stories-title-color: ' . $title_color;
}
if (!empty($meta_color)) {
    $styles[] = '--awt-stories-meta-color: ' . $meta_color;
}
if (!empty($read_more_color)) {
    $styles[] = '--awt-stories-read-more-color: ' . $read_more_color;
}
if (!empty($view_all_color)) {
    $styles[] = '--awt-stories-view-all-color: ' . $view_all_color;
}
$inline_style = !empty($styles) ? ' style="' . esc_attr(implode('; ', $styles)) . '"' : '';

$args = array(
    'post_type'      => 'post',
    'posts_per_page' => $posts_to_show,
    'post_status'    => 'publish',
    'orderby'        => $order_by,
    'order'          => $order,
);

$latest_posts = new WP_Query($args);
$root_classes = 'awt-child-stories awt-child-stories--' . sanitize_html_class($stories_style);
?>

<section class="<?php echo esc_attr($root_classes); ?>"<?php echo $inline_style; ?>>
    <div class="awt-child-stories__container">
        <div class="awt-child-stories__header">
            <h2 class="awt-child-stories__title">
                <?php echo esc_html($section_title); ?>
            </h2>
            <?php if ($show_view_all): ?>
                <a href="<?php echo esc_url($view_all_url); ?>" class="awt-child-stories__view-all">
                    <?php echo esc_html($view_all_text); ?>
                </a>
            <?php endif; ?>
        </div>

        <?php if ($latest_posts->have_posts()): ?>
            <div class="awt-child-stories__grid">
                <?php while ($latest_posts->have_posts()):
                    $latest_posts->the_post(); 
                    $post_id   = get_the_ID();
                    $permalink = get_permalink();
                    $title     = get_the_title();
                ?>
                    <article class="awt-child-stories__card">
                        <div class="awt-child-stories__inner-card">
                            <div class="awt-child-stories__thumb-wrap">
                                <a href="<?php echo esc_url($permalink); ?>" class="awt-child-stories__thumb-link">
                                    <?php if (has_post_thumbnail()): ?>
                                        <img src="<?php echo esc_url(get_the_post_thumbnail_url($post_id, 'medium_large')); ?>"
                                            alt="<?php echo esc_attr($title); ?>" class="awt-child-stories__image">
                                    <?php else: ?>
                                        <div class="awt-child-stories__no-image">
                                            <span><?php esc_html_e('No Image', 'author-website-templates'); ?></span>
                                        </div>
                                    <?php endif; ?>
                                </a>
                            </div>
                        </div>

                        <div class="awt-child-stories__content">
                            <?php if ($show_date || $show_category): ?>
                                <span class="awt-child-stories__meta">
                                    <?php
                                    if ($show_date) {
                                        echo esc_html(get_the_date());
                                    }

                                    if ($show_date && $show_category && has_category()) {
                                        echo ' &bull; ';
                                    }

                                    if ($show_category) {
                                        $categories = get_the_category();
                                        if (!empty($categories)) {
                                            echo esc_html($categories[0]->name);
                                        }
                                    }
                                    ?>
                                </span>
                            <?php endif; ?>

                            <h3 class="awt-child-stories__headline">
                                <a href="<?php echo esc_url($permalink); ?>">
                                    <?php echo esc_html($title); ?>
                                </a>
                            </h3>

                            <?php if ($show_excerpt): ?>
                                <div class="awt-child-stories__excerpt">
                                    <?php echo esc_html(wp_trim_words(get_the_excerpt(), 20)); ?>
                                </div>
                            <?php endif; ?>

                            <?php if ($show_read_more): ?>
                                <a href="<?php echo esc_url($permalink); ?>" class="awt-child-stories__btn">
                                    <?php echo esc_html($read_more_text); ?> &rarr;
                                </a>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endwhile; ?>
            </div>
            <?php wp_reset_postdata(); ?>
        <?php else: ?>
            <div class="awt-child-stories__empty">
                <p><?php esc_html_e('No stories found yet!', 'author-website-templates'); ?></p>
            </div>
        <?php endif; ?>
    </div>
</section>