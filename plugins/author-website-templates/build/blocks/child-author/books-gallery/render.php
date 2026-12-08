<?php
/**
 * Render Callback for Books Gallery Block
 * 
 * @param array $attributes Block attributes
 * @return string HTML output
 */

// Extract attributes with defaults
$heading          = isset($attributes['heading']) ? $attributes['heading'] : 'My Book Shelf';
$books_per_page   = isset($attributes['booksPerPage']) ? intval($attributes['booksPerPage']) : 8;
$books_per_row    = isset($attributes['booksPerRow']) ? intval($attributes['booksPerRow']) : 4;
$order            = isset($attributes['order']) ? sanitize_text_field($attributes['order']) : 'DESC';
$orderby          = isset($attributes['orderby']) ? sanitize_text_field($attributes['orderby']) : 'date';
$exclude_books    = isset($attributes['excludeBooks']) ? sanitize_text_field($attributes['excludeBooks']) : '';
$section_bg_color = isset($attributes['sectionBgColor']) ? sanitize_hex_color($attributes['sectionBgColor']) : '';
$section_padding  = isset($attributes['sectionPadding']) ? intval($attributes['sectionPadding']) : null;
$heading_color    = isset($attributes['headingColor']) ? sanitize_hex_color($attributes['headingColor']) : '';
$book_title_color = isset($attributes['bookTitleColor']) ? sanitize_hex_color($attributes['bookTitleColor']) : '';
$card_bg_color    = isset($attributes['cardBgColor']) ? sanitize_hex_color($attributes['cardBgColor']) : '';
$block_id         = isset($attributes['blockId']) ? sanitize_text_field($attributes['blockId']) : 'books-gallery-' . wp_rand();
$gallery_style    = isset($attributes['galleryStyle']) ? sanitize_text_field($attributes['galleryStyle']) : 'fun';

// CSS variables for root container
$styles = [];
if (!empty($section_bg_color)) {
    $styles[] = '--awt-books-gallery-bg: ' . $section_bg_color;
}
if ($section_padding !== null) {
    $styles[] = '--awt-books-gallery-padding: ' . $section_padding . 'px';
}
if (!empty($heading_color)) {
    $styles[] = '--awt-books-gallery-heading-color: ' . $heading_color;
}
if (!empty($book_title_color)) {
    $styles[] = '--awt-books-gallery-title-color: ' . $book_title_color;
}
if (!empty($card_bg_color)) {
    $styles[] = '--awt-books-gallery-card-bg: ' . $card_bg_color;
}
$inline_style = !empty($styles) ? ' style="' . esc_attr(implode('; ', $styles)) . '"' : '';

// Parse exclude IDs
$exclude_ids = array();
if (!empty($exclude_books)) {
    $exclude_ids = array_map('trim', explode(',', $exclude_books));
    $exclude_ids = array_filter($exclude_ids, 'is_numeric');
}

// Build WP_Query arguments
$query_args = array(
    'post_type'      => 'book',
    'posts_per_page' => $books_per_page,
    'order'          => $order,
    'orderby'        => $orderby,
    'post_status'    => 'publish',
);

if (!empty($exclude_ids)) {
    $query_args['post__not_in'] = $exclude_ids;
}

$books_query = new WP_Query($query_args);

$grid_cols_class = 'awt-child-books-gallery__grid--cols-' . in_array($books_per_row, [2, 3, 4, 5]) ? $books_per_row : 4;
$root_classes = 'awt-child-books-gallery awt-child-books-gallery--' . sanitize_html_class($gallery_style);
?>

<section id="<?php echo esc_attr($block_id); ?>" class="<?php echo esc_attr($root_classes); ?>"<?php echo $inline_style; ?>>
    <div class="awt-child-books-gallery__container">
        <?php if (!empty($heading)): ?>
            <header class="awt-child-books-gallery__header">
                <h2 class="awt-child-books-gallery__title">
                    <?php echo esc_html($heading); ?>
                </h2>
            </header>
        <?php endif; ?>

        <?php if ($books_query->have_posts()): ?>
            <div class="awt-child-books-gallery__grid awt-child-books-gallery__grid--cols-<?php echo esc_attr($books_per_row); ?>">
                <?php while ($books_query->have_posts()):
                    $books_query->the_post(); 
                    $book_id = get_the_ID();
                    $title = get_the_title();
                    $permalink = get_permalink();
                ?>
                    <article class="awt-child-books-gallery__item">
                        <a href="<?php echo esc_url($permalink); ?>" class="awt-child-books-gallery__item-link">
                            <div class="awt-child-books-gallery__cover-wrap">
                                <?php if (has_post_thumbnail()): ?>
                                    <img src="<?php echo esc_url(get_the_post_thumbnail_url($book_id, 'large')); ?>"
                                        alt="<?php echo esc_attr($title); ?>" class="awt-child-books-gallery__cover" />
                                <?php else: ?>
                                    <div class="awt-child-books-gallery__no-cover">
                                        <span><?php esc_html_e('No Image', 'author-website-templates'); ?></span>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="awt-child-books-gallery__content">
                                <h3 class="awt-child-books-gallery__item-title">
                                    <?php echo esc_html($title); ?>
                                </h3>
                            </div>
                        </a>
                    </article>
                <?php endwhile; ?>
            </div>
        <?php else: ?>
            <div class="awt-child-books-gallery__empty">
                <p><?php echo esc_html__('No books found.', 'author-website-templates'); ?></p>
            </div>
        <?php endif; ?>

        <?php wp_reset_postdata(); ?>
    </div>
</section>
