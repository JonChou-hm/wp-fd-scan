<?php
if (!defined('ABSPATH')) exit; // Exit if accessed directly

/**
 * "Add a podcast" view.
 *
 * Collects the essentials (name, feed URL, author, categories). The rest of a
 * podcast's settings are configured on the edit screen it redirects to.
 *
 * @var \Pinecast\Admin\Settings $this Settings instance (provides helpers).
 */

$users = get_users(array(
    'role__in' => array('author', 'editor', 'administrator'),
    'orderby'  => 'display_name',
    'order'    => 'ASC',
));
$categories = get_categories(array(
    'hide_empty' => false,
    'orderby'    => 'name',
    'order'      => 'ASC',
));
?>
<div class="wrap pinecast-wrap">
    <?php $this->logo(); ?>

    <p><a href="<?php echo esc_url($this->page_url()); ?>" class="pinecast-back">&larr; <?php _e('Back to podcasts', 'pinecast'); ?></a></p>
    <h1 class="wp-heading-inline"><?php _e('Add a podcast', 'pinecast'); ?></h1>

    <?php $this->message_notice(); ?>

    <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post" class="pinecast-form">
        <input type="hidden" name="action" value="pinecast_save_podcast">
        <?php wp_nonce_field('pinecast_save_podcast', 'pinecast_nonce'); ?>

        <div class="pinecast-fields">

            <div class="row">
                <div class="label">
                    <label for="pinecast-name"><?php _e('Podcast name', 'pinecast'); ?></label>
                    <p class="description"><?php _e('The name of your podcast, for your reference', 'pinecast'); ?></p>
                </div>
                <div class="field">
                    <input id="pinecast-name" name="name" type="text" class="regular-text" required>
                </div>
            </div>

            <div class="row">
                <div class="label">
                    <label for="pinecast-feed-url"><?php _e('Feed URL', 'pinecast'); ?></label>
                    <p class="description"><?php _e('Your Pinecast feed URL. This cannot be changed after the podcast is created.', 'pinecast'); ?></p>
                </div>
                <div class="field">
                    <input id="pinecast-feed-url" name="feed_url" type="url" class="regular-text" pattern="https://.+" placeholder="https://pinecast.com/feed/&hellip;" required>
                </div>
            </div>

            <div class="row">
                <div class="label">
                    <label for="pinecast-author"><?php _e('Author', 'pinecast'); ?></label>
                    <p class="description"><?php _e('WordPress author assigned to posts created from this feed', 'pinecast'); ?></p>
                </div>
                <div class="field">
                    <select id="pinecast-author" name="author_id">
                        <option value=""><?php _e('No predefined author', 'pinecast'); ?></option>
                        <?php foreach ($users as $user) : ?>
                            <option value="<?php echo esc_attr($user->ID); ?>"><?php echo esc_html($user->display_name); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="row">
                <div class="label">
                    <?php _e('Categories', 'pinecast'); ?>
                    <p class="description"><?php _e('WordPress categories assigned to posts created from this feed', 'pinecast'); ?></p>
                </div>
                <div class="field">
                    <div class="pinecast-term-list pinecast-categories-container">
                        <label class="pinecast-term-none">
                            <input type="checkbox" name="categories[]" value="" checked class="pinecast-no-categories">
                            <?php _e('No categories', 'pinecast'); ?>
                        </label>
                        <hr>
                        <?php foreach ($categories as $category) : ?>
                            <label>
                                <input type="checkbox" name="categories[]" value="<?php echo esc_attr($category->term_id); ?>" class="pinecast-category-checkbox">
                                <?php echo esc_html($category->name); ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <p class="description"><?php _e('You can add tags and other options after the podcast is created.', 'pinecast'); ?></p>
                </div>
            </div>

        </div>

        <?php submit_button(__('Add podcast', 'pinecast')); ?>
    </form>
</div>
