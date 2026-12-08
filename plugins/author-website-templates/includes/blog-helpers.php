<?php
/**
 * Blog Helper Functions
 * 
 * Helper functions for componentizing the Blog Details block rendering.
 *
 * @package Author_Website_Templates
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Get Related Posts based on common categories or tags
 *
 * @param int $post_id Current Post ID.
 * @return WP_Query Query result for related posts.
 */
function rswpthemes_awt_get_related_posts($post_id)
{
    $taxs = array();

    // Get categories
    $categories = get_the_category($post_id);
    if ($categories) {
        foreach ($categories as $category) {
            $taxs[] = array(
                'taxonomy' => 'category',
                'field' => 'slug',
                'terms' => $category->slug,
            );
        }
    }

    // Get tags
    $tags = get_the_tags($post_id);
    if ($tags) {
        foreach ($tags as $tag) {
            $taxs[] = array(
                'taxonomy' => 'post_tag',
                'field' => 'slug',
                'terms' => $tag->slug,
            );
        }
    }

    $args = array(
        'post_type' => 'post',
        'posts_per_page' => 3,
        'post__not_in' => array($post_id),
        'orderby' => 'rand',
    );

    if (!empty($taxs)) {
        $args['tax_query'] = array_merge(array('relation' => 'OR'), $taxs);
    }

    return new WP_Query($args);
}

/**
 * Custom Comment List Callback
 *
 * @param object $comment The comment object.
 * @param array  $args    Arguments.
 * @param int    $depth   Depth.
 */
function rswpthemes_awt_custom_comment_list($comment, $args, $depth)
{
    $GLOBALS['comment'] = $comment;

    $tag = ('div' === $args['style']) ? 'div' : 'li';
    $classes = 'awt-comment-item comment-body';
    ?>
    <<?php echo $tag; ?> id="comment-<?php comment_ID(); ?>" <?php comment_class($classes, $comment); ?>>

        <div class="awt-comment-avatar-wrap">
            <?php
            if (0 != $args['avatar_size']) {
                $avatar_url = get_avatar_url($comment, array('size' => $args['avatar_size']));
                printf(
                    '<img src="%s" alt="%s" class="awt-comment-avatar" />',
                    esc_url($avatar_url),
                    esc_attr(get_comment_author($comment))
                );
            }
            ?>
        </div>

        <div class="awt-comment-content-box">
            <div class="awt-comment-header">
                <span class="awt-comment-author">
                    <?php echo get_comment_author_link($comment); ?>
                </span>
                <span class="awt-comment-date">
                    <?php
                    printf(
                        /* translators: 1: date, 2: time */
                        esc_html__('%1$s', 'author-website-templates'),
                        get_comment_date('M j, Y')
                    );
                    ?>
                </span>
            </div>

            <?php if ('0' == $comment->comment_approved): ?>
                <p class="awt-comment-moderation">
                    <?php esc_html_e('Your comment is awaiting moderation.', 'author-website-templates'); ?>
                </p>
            <?php endif; ?>

            <div class="awt-comment-text">
                <?php comment_text(); ?>
            </div>

            <?php
            comment_reply_link(array_merge($args, array(
                'depth' => $depth,
                'max_depth' => $args['max_depth'],
                'before' => '<div class="awt-comment-reply-wrap">',
                'after' => '</div>',
                'add_below' => 'comment',
                'reply_text' => __('Reply', 'author-website-templates'),
            )));
            ?>
        </div>
        <!-- Closing tag handled by Walker -->
        <?php
}

/**
 * Get Comment Form Arguments
 *
 * @return array Arguments for comment_form().
 */
function rswpthemes_awt_get_comment_form_args()
{
    $commenter = wp_get_current_commenter();
    $req = get_option('require_name_email');
    $aria_req = ($req ? " aria-required='true'" : '');

    $fields = array(
        'author' => '<div class="awt-comment-form__group"><label for="author" class="awt-comment-form__label">' . esc_html__('Name', 'author-website-templates') . ($req ? ' <span class="required">*</span>' : '') . '</label>' .
            '<input id="author" name="author" type="text" value="' . esc_attr($commenter['comment_author']) . '" size="30"' . $aria_req . ' class="awt-comment-form__input" /></div>',

        'email' => '<div class="awt-comment-form__group"><label for="email" class="awt-comment-form__label">' . esc_html__('Email', 'author-website-templates') . ($req ? ' <span class="required">*</span>' : '') . '</label>' .
            '<input id="email" name="email" type="text" value="' . esc_attr($commenter['comment_author_email']) . '" size="30"' . $aria_req . ' class="awt-comment-form__input" /></div>',

        'url' => '<div class="awt-comment-form__group"><label for="url" class="awt-comment-form__label">' . esc_html__('Website', 'author-website-templates') . '</label>' .
            '<input id="url" name="url" type="text" value="' . esc_attr($commenter['comment_author_url']) . '" size="30" class="awt-comment-form__input" /></div>',
    );

    return array(
        'fields' => $fields,
        'comment_field' => '<div class="awt-comment-form__group"><label for="comment" class="awt-comment-form__label">' . esc_html__('Your Comment', 'author-website-templates') . '</label><textarea id="comment" name="comment" rows="5" class="awt-comment-form__input" aria-required="true"></textarea></div>',
        'submit_button' => '<button name="%1$s" type="submit" id="%2$s" class="%3$s">%4$s</button>',
        'class_submit' => 'awt-btn awt-btn--accent awt-comment-form__submit',
        'label_submit' => __('Post Your Comment', 'author-website-templates'),
        'title_reply' => '',
        'title_reply_to' => '',
        'comment_notes_before' => '',
        'class_container' => 'awt-comment-form-container comment-respond',
    );
}
