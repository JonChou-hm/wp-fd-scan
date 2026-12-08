<?php
/**
 * Render template for Child Author Blog Details block
 */

// If direct access, exit
if (!defined('ABSPATH')) {
    exit;
}

$is_editor = defined('REST_REQUEST') && REST_REQUEST;

// Attributes
$show_breadcrumb    = isset($attributes['showBreadcrumb']) ? (bool) $attributes['showBreadcrumb'] : true;
$show_image         = isset($attributes['showImage']) ? (bool) $attributes['showImage'] : true;
$show_author_bottom = isset($attributes['showAuthorBottom']) ? (bool) $attributes['showAuthorBottom'] : true;
$show_nav           = isset($attributes['showNav']) ? (bool) $attributes['showNav'] : true;
$show_comments      = isset($attributes['showComments']) ? (bool) $attributes['showComments'] : true;
$show_related       = isset($attributes['showRelated']) ? (bool) $attributes['showRelated'] : true;

$label_back         = isset($attributes['labelBack']) ? $attributes['labelBack'] : __('Back to all posts', 'author-website-templates');
$label_by           = isset($attributes['labelBy']) ? $attributes['labelBy'] : __('By', 'author-website-templates');
$label_comments     = isset($attributes['labelComments']) ? $attributes['labelComments'] : __('Join the Conversation!', 'author-website-templates');
$label_leave_reply  = isset($attributes['labelLeaveReply']) ? $attributes['labelLeaveReply'] : __('Leave a Comment!', 'author-website-templates');
$label_related      = isset($attributes['labelRelated']) ? $attributes['labelRelated'] : __('You Might Also Like...', 'author-website-templates');

$title_color        = isset($attributes['titleColor']) ? sanitize_hex_color($attributes['titleColor']) : '#264653';
$accent_color       = isset($attributes['accentColor']) ? sanitize_hex_color($attributes['accentColor']) : '#EF476F';
$bg_color           = isset($attributes['bgColor']) ? sanitize_hex_color($attributes['bgColor']) : '#FFFDF5';

// CSS Variables for scoped styling
$styles = array();
if (!empty($bg_color)) {
    $styles[] = '--awt-blog-details-bg: ' . $bg_color;
}
if (!empty($title_color)) {
    $styles[] = '--awt-blog-details-title-color: ' . $title_color;
}
if (!empty($accent_color)) {
    $styles[] = '--awt-blog-details-accent-color: ' . $accent_color;
}
$inline_style = !empty($styles) ? ' style="' . esc_attr(implode('; ', $styles)) . '"' : '';

// Data Preparation
if ($is_editor) {
    // Placeholder Data
    $data = [
        'title'          => 'How to Make Your Own [Character] Puppet!',
        'date'           => 'November 15, 2025',
        'author'         => 'Danielle Steel',
        'avatar'         => RSWPTHEMES_AWT_PLUGIN_URL . 'includes/assets/images/placeholder-avatar.jpg',
        'category'       => 'Activities & Crafts',
        'content'        => '<p>Hello, story explorers! Today we\'re going to make a super easy puppet.</p>',
        'featured_image' => RSWPTHEMES_AWT_PLUGIN_URL . 'includes/assets/images/placeholder-landscape.jpg',
        'author_bio'     => 'Danielle Steel is the award-winning creator of the [Book Series] series.',
        'comments_count' => 3,
        'post_id'        => 0,
    ];
} else {
    // Real Data
    $post_id   = get_the_ID();
    $author_id = get_the_author_meta('ID');
    $cats      = get_the_category();
    $cat_name  = !empty($cats) ? $cats[0]->name : 'Uncategorized';

    $data = [
        'title'          => get_the_title(),
        'date'           => get_the_date(),
        'author'         => get_the_author(),
        'avatar'         => get_avatar_url($author_id),
        'category'       => $cat_name,
        'content'        => apply_filters('the_content', get_the_content()),
        'featured_image' => get_the_post_thumbnail_url($post_id, 'full'),
        'author_bio'     => get_the_author_meta('description'),
        'comments_count' => get_comments_number(),
        'post_id'        => $post_id,
    ];
}
?>

<div class="awt-child-blog-details"<?php echo $inline_style; ?>>

    <section class="awt-child-blog-details__hero">
        <div class="awt-child-blog-details__container">
            <?php if ($show_breadcrumb): ?>
                <a href="<?php echo $is_editor ? '#' : esc_url(get_post_type_archive_link('post')); ?>"
                    class="awt-child-blog-details__back-link">
                    &larr; <?php echo esc_html($label_back); ?>
                </a>
            <?php endif; ?>

            <span class="awt-child-blog-details__category">
                <?php echo esc_html($data['category']); ?>
            </span>

            <h1 class="awt-child-blog-details__title">
                <?php echo esc_html($data['title']); ?>
            </h1>

            <div class="awt-child-blog-details__meta">
                <img src="<?php echo esc_url($data['avatar']); ?>" alt="<?php echo esc_attr($data['author']); ?>"
                    class="awt-child-blog-details__avatar">
                <div class="awt-child-blog-details__meta-text">
                    <span class="awt-child-blog-details__author-name"><?php echo esc_html($label_by . ' ' . $data['author']); ?></span>
                    <span class="awt-child-blog-details__date"><?php echo esc_html($data['date']); ?></span>
                </div>
            </div>
        </div>
    </section>

    <?php if ($show_image && $data['featured_image']): ?>
        <div class="awt-child-blog-details__container awt-child-blog-details__container--wide awt-child-blog-details__featured-media">
            <img src="<?php echo esc_url($data['featured_image']); ?>" alt="<?php echo esc_attr($data['title']); ?>"
                class="awt-child-blog-details__image">
        </div>
    <?php endif; ?>

    <section class="awt-child-blog-details__main">
        <div class="awt-child-blog-details__container awt-child-blog-details__container--narrow">

            <article class="awt-child-blog-details__body awt-prose">
                <?php echo $data['content']; ?>
            </article>

            <?php if ($show_author_bottom): ?>
                <div class="awt-child-blog-details__author-box">
                    <div class="awt-child-blog-details__author-card">
                        <img src="<?php echo esc_url($data['avatar']); ?>" alt="<?php echo esc_attr($data['author']); ?>"
                            class="awt-child-blog-details__author-avatar">
                        <div class="awt-child-blog-details__author-info">
                            <h4 class="awt-child-blog-details__author-title">
                                <?php esc_html_e('About the Author', 'author-website-templates'); ?>
                            </h4>
                            <p class="awt-child-blog-details__author-bio">
                                <?php echo esc_html($data['author_bio']); ?>
                            </p>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($show_nav): ?>
                <div class="awt-child-blog-details__nav">
                    <?php if (!$is_editor): ?>
                        <?php
                        $prev_post = get_previous_post();
                        if ($prev_post):
                            ?>
                            <a href="<?php echo esc_url(get_permalink($prev_post->ID)); ?>" class="awt-child-blog-details__nav-link awt-child-blog-details__nav-link--prev">
                                &larr; <?php echo esc_html(get_the_title($prev_post->ID)); ?>
                            </a>
                        <?php endif; ?>

                        <?php
                        $next_post = get_next_post();
                        if ($next_post):
                            ?>
                            <a href="<?php echo esc_url(get_permalink($next_post->ID)); ?>" class="awt-child-blog-details__nav-link awt-child-blog-details__nav-link--next">
                                <?php echo esc_html(get_the_title($next_post->ID)); ?> &rarr;
                            </a>
                        <?php endif; ?>
                    <?php else: ?>
                        <a href="#" class="awt-child-blog-details__nav-link awt-child-blog-details__nav-link--prev">&larr; <?php esc_html_e('Previous Post', 'author-website-templates'); ?></a>
                        <a href="#" class="awt-child-blog-details__nav-link awt-child-blog-details__nav-link--next"><?php esc_html_e('Next Post', 'author-website-templates'); ?> &rarr;</a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <?php if ($show_comments): ?>
                <div class="awt-child-blog-details__comments awt-dynamic-content">
                    <h3 class="awt-child-blog-details__comments-title">
                        <?php echo esc_html($label_comments . ' (' . $data['comments_count'] . ' Comments)'); ?>
                    </h3>

                    <?php
                    if (!$is_editor) {
                        // Pass label to Theme via Global
                        $GLOBALS['awt_label_leave_reply'] = $label_leave_reply;

                        // Delegate to Theme
                        if (comments_open() || get_comments_number()) {
                            comments_template();
                        } else {
                            echo '<p class="awt-child-blog-details__comments-closed">' . esc_html__('Comments are closed.', 'author-website-templates') . '</p>';
                        }
                    } else {
                        // Editor Placeholder
                        ?>
                        <div class="awt-child-blog-details__comment-list">
                            <div class="awt-child-blog-details__comment-item">
                                <div class="awt-child-blog-details__comment-avatar"></div>
                                <div class="awt-child-blog-details__comment-body">
                                    <div class="awt-child-blog-details__comment-header">
                                        <span class="awt-child-blog-details__comment-author">Sarah (Parent)</span>
                                        <span class="awt-child-blog-details__comment-date">Nov 16, 2025</span>
                                    </div>
                                    <p class="awt-child-blog-details__comment-text">We just did this! Thanks!</p>
                                </div>
                            </div>
                        </div>
                        <div class="awt-child-blog-details__comment-form-wrap">
                            <h3 class="awt-child-blog-details__comments-title"><?php echo esc_html($label_leave_reply); ?></h3>
                            <form class="awt-child-blog-details__comment-form">
                                <textarea rows="5" class="awt-child-blog-details__comment-textarea" placeholder="<?php esc_attr_e('Write your comment...', 'author-website-templates'); ?>"></textarea>
                                <button type="button" class="awt-child-blog-details__comment-submit">
                                    <?php esc_html_e('Post Comment', 'author-website-templates'); ?>
                                </button>
                            </form>
                        </div>
                        <?php
                    }
                    ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <?php if ($show_related): ?>
        <section id="related-posts" class="awt-child-blog-details__related">
            <div class="awt-child-blog-details__related-curve">
                <svg viewBox="0 0 1440 100" fill="none" xmlns="http://www.w3.org/2000/svg" preserveAspectRatio="none">
                    <path d="M0 0H1440V100C1192.5 50.503 919.5 25.503 720 25.503C520.5 25.503 247.5 50.503 0 100V0Z"
                        fill="<?php echo esc_attr($bg_color); ?>" />
                </svg>
            </div>
            <div class="awt-child-blog-details__related-container">
                <h2 class="awt-child-blog-details__related-title">
                    <?php echo esc_html($label_related); ?>
                </h2>
                <div class="awt-child-blog-details__related-grid">
                    <?php
                    if ($is_editor) {
                        for ($i = 0; $i < 3; $i++) {
                            echo '<div class="awt-child-blog-details__related-card" style="min-height: 14rem;"></div>';
                        }
                    } else {
                        if (function_exists('rswpthemes_awt_get_related_posts')) {
                            $related = rswpthemes_awt_get_related_posts($post_id);
                            if ($related && $related->have_posts()) {
                                while ($related->have_posts()) {
                                    $related->the_post();
                                    echo '<a href="' . esc_url(get_permalink()) . '" class="awt-child-blog-details__related-card">';
                                    if (has_post_thumbnail()) {
                                        the_post_thumbnail('medium_large', ['class' => 'awt-child-blog-details__related-thumb']);
                                    }
                                    echo '<h3 class="awt-child-blog-details__related-card-title">' . esc_html(get_the_title()) . '</h3></a>';
                                }
                                wp_reset_postdata();
                            }
                        }
                    }
                    ?>
                </div>
            </div>
        </section>
    <?php endif; ?>
</div>