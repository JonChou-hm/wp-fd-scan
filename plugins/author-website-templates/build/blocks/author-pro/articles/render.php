<?php
/**
 * Render Articles [Author Pro] Block
 * Pure Semantic HTML and BEM Architecture with awt- prefix
 */

$block_id = isset($attributes['blockId']) ? $attributes['blockId'] : '';
if (empty($block_id)) {
    $block_id = 'author-pro-articles-' . uniqid();
}

$anchor = isset($attributes['anchor']) ? $attributes['anchor'] : '';
$element_id = !empty($anchor) ? $anchor : $block_id;

$section_badge = isset($attributes['sectionBadge']) ? $attributes['sectionBadge'] : 'The Blog';
$section_title = isset($attributes['sectionTitle']) ? $attributes['sectionTitle'] : 'Latest Articles';
$view_all_text = isset($attributes['viewAllText']) ? $attributes['viewAllText'] : 'View All Posts';
$view_all_url = isset($attributes['viewAllUrl']) ? $attributes['viewAllUrl'] : '#';

$posts_to_show = isset($attributes['postsToShow']) ? $attributes['postsToShow'] : 3;
$selected_category = isset($attributes['selectedCategory']) ? $attributes['selectedCategory'] : '';
$order = isset($attributes['order']) ? $attributes['order'] : 'DESC';

$bg_color = isset($attributes['bgColor']) ? $attributes['bgColor'] : '#f3f4f6';
$accent_color = isset($attributes['accentColor']) ? $attributes['accentColor'] : '#ea580c';
$title_color = isset($attributes['titleColor']) ? $attributes['titleColor'] : '#1e293b';
$text_color = isset($attributes['textColor']) ? $attributes['textColor'] : '#4b5563';

$padding_top = isset($attributes['paddingTop']) ? $attributes['paddingTop'] : 96;
$padding_bottom = isset($attributes['paddingBottom']) ? $attributes['paddingBottom'] : 96;

// Scoped CSS Custom Properties
$inline_styles = [];
$inline_styles[] = "--awt-articles-pt: {$padding_top}px;";
$inline_styles[] = "--awt-articles-pb: {$padding_bottom}px;";

if (!empty($bg_color)) {
    $inline_styles[] = "--awt-articles-bg: {$bg_color};";
}

if (!empty($accent_color)) {
    $inline_styles[] = "--awt-articles-accent: {$accent_color};";
}

if (!empty($title_color)) {
    $inline_styles[] = "--awt-articles-title-color: {$title_color};";
}

if (!empty($text_color)) {
    $inline_styles[] = "--awt-articles-text-color: {$text_color};";
}

$wrapper_attributes = get_block_wrapper_attributes([
    'class' => 'awt-articles block-' . esc_attr($block_id),
    'style' => implode(' ', $inline_styles),
    'id'    => $element_id
]);

// Query Arguments
$args = array(
    'post_type'      => 'post',
    'posts_per_page' => $posts_to_show,
    'post_status'    => 'publish',
    'order'          => $order,
    'orderby'        => 'date',
);

if (!empty($selected_category)) {
    $args['cat'] = $selected_category;
}

$posts_query = new WP_Query($args);
?>

<section <?php echo $wrapper_attributes; ?>>
    <div class="awt-articles__container">
        
        <?php if (!empty($section_badge) || !empty($section_title) || !empty($view_all_text)) : ?>
            <div class="awt-articles__header">
                <div class="awt-articles__header-info">
                    <?php if (!empty($section_badge)): ?>
                        <span class="awt-articles__badge"><?php echo esc_html($section_badge); ?></span>
                    <?php endif; ?>
                    <?php if (!empty($section_title)): ?>
                        <h2 class="awt-articles__title"><?php echo esc_html($section_title); ?></h2>
                    <?php endif; ?>
                </div>
                <?php if (!empty($view_all_text)): ?>
                    <a href="<?php echo esc_url($view_all_url); ?>" class="awt-articles__view-all">
                        <?php echo esc_html($view_all_text); ?>
                    </a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if ($posts_query->have_posts()) : ?>
            <div class="awt-articles__grid">
                <?php while ($posts_query->have_posts()) : $posts_query->the_post(); 
                    $categories = get_the_category();
                    $cat_name = !empty($categories) ? $categories[0]->name : 'Blog';
                    $thumbnail_url = get_the_post_thumbnail_url(get_the_ID(), 'medium_large');
                    if (!$thumbnail_url) {
                        $thumbnail_url = 'https://via.placeholder.com/800x400?text=No+Image';
                    }
                ?>
                    <article class="awt-articles__item">
                        <div class="awt-articles__thumbnail-wrap">
                            <a href="<?php the_permalink(); ?>" class="awt-articles__thumbnail-link">
                                <img src="<?php echo esc_url($thumbnail_url); ?>" class="awt-articles__image" alt="<?php echo esc_attr(get_the_title()); ?>" loading="lazy">
                            </a>
                        </div>
                        <div class="awt-articles__content">
                            <span class="awt-articles__meta"><?php echo esc_html($cat_name); ?></span>
                            <h3 class="awt-articles__item-title">
                                <a href="<?php the_permalink(); ?>" class="awt-articles__item-title-link"><?php the_title(); ?></a>
                            </h3>
                            <p class="awt-articles__excerpt"><?php echo wp_trim_words(get_the_excerpt(), 20, '...'); ?></p>
                            <a href="<?php the_permalink(); ?>" class="awt-articles__read-more"><?php esc_html_e('Read More', 'author-website-templates'); ?></a>
                        </div>
                    </article>
                <?php endwhile; wp_reset_postdata(); ?>
            </div>
        <?php else : ?>
            <p class="awt-articles__empty"><?php esc_html_e('No articles found.', 'author-website-templates'); ?></p>
        <?php endif; ?>
    </div>
</section>
