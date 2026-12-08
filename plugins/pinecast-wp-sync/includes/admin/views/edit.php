<?php
if (!defined('ABSPATH')) exit; // Exit if accessed directly

/**
 * Single-podcast settings view.
 *
 * @var \Pinecast\Podcast        $podcast The podcast being edited.
 * @var \Pinecast\Admin\Settings $this    Settings instance (provides helpers).
 */

$id            = absint($podcast->get_id());
$name          = $podcast->get_name();
$category_ids  = $podcast->get_category_ids();
$tag_ids       = $podcast->get_tag_ids();
$author_id     = $podcast->get_author_id();
$last          = $podcast->get_last_updated();

$categories = get_categories(array('hide_empty' => false, 'orderby' => 'name', 'order' => 'ASC'));
$tags       = get_tags(array('hide_empty' => false, 'orderby' => 'name', 'order' => 'ASC'));
$users      = get_users(array(
    'role__in' => array('author', 'editor', 'administrator'),
    'orderby'  => 'display_name',
    'order'    => 'ASC',
));

$transcript_options = array(
    'off'          => __('Do not show transcripts', 'pinecast'),
    'link'         => __('Show a link to the transcript', 'pinecast'),
    'collapsed'    => __('Show the transcript collapsed below the player', 'pinecast'),
    'inline_above' => __('Show the transcript above the show notes', 'pinecast'),
    'inline_below' => __('Show the transcript below the show notes', 'pinecast'),
);

$chapters_options = array(
    'off'          => __('Do not show chapters', 'pinecast'),
    'collapsed'    => __('Show the chapters collapsed below the player', 'pinecast'),
    'inline_above' => __('Show the chapters above the show notes', 'pinecast'),
    'inline_below' => __('Show the chapters below the show notes', 'pinecast'),
);

$player_types = array(
    'minimal'      => __('Minimal', 'pinecast'),
    'flat'         => __('Flat', 'pinecast'),
    'thick'        => __('Thick', 'pinecast'),
    'slim'         => __('Slim', 'pinecast'),
    'whitePlastic' => __('White plastic', 'pinecast'),
);
?>
<div class="wrap pinecast-wrap">
    <?php $this->logo(); ?>

    <p><a href="<?php echo esc_url($this->page_url()); ?>" class="pinecast-back">&larr; <?php _e('Back to podcasts', 'pinecast'); ?></a></p>
    <h1 class="wp-heading-inline"><?php echo $name !== '' ? esc_html($name) : esc_html__('Podcast settings', 'pinecast'); ?></h1>

    <?php $this->message_notice(); ?>

    <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post" class="pinecast-form pinecast-edit-form" data-podcast-id="<?php echo $id; ?>">
        <input type="hidden" name="action" value="pinecast_save_podcast">
        <input type="hidden" name="podcast" value="<?php echo $id; ?>">
        <?php wp_nonce_field('pinecast_save_podcast', 'pinecast_nonce'); ?>

        <h2 class="title"><?php _e('Basics', 'pinecast'); ?></h2>
        <div class="pinecast-fields">
            <div class="row">
                <div class="label">
                    <label for="pinecast-name"><?php _e('Podcast name', 'pinecast'); ?></label>
                    <p class="description"><?php _e('The name of your podcast as it appears here, for your reference', 'pinecast'); ?></p>
                </div>
                <div class="field">
                    <input id="pinecast-name" name="name" type="text" class="regular-text" value="<?php echo esc_attr($name); ?>" required>
                </div>
            </div>

            <div class="row">
                <div class="label">
                    <label for="pinecast-feed-url"><?php _e('Feed URL', 'pinecast'); ?></label>
                    <p class="description"><?php _e('Your Pinecast feed URL cannot be changed after a podcast is created.', 'pinecast'); ?></p>
                </div>
                <div class="field">
                    <input id="pinecast-feed-url" name="feed_url" type="url" class="regular-text" value="<?php echo esc_url($podcast->get_feed_url()); ?>" readonly>
                </div>
            </div>
        </div>

        <h2 class="title"><?php _e('Content &amp; taxonomy', 'pinecast'); ?></h2>
        <div class="pinecast-fields">
            <div class="row">
                <div class="label">
                    <?php _e('Categories', 'pinecast'); ?>
                    <p class="description"><?php _e('WordPress categories assigned to posts created from this feed', 'pinecast'); ?></p>
                </div>
                <div class="field">
                    <div class="pinecast-term-list pinecast-categories-container">
                        <label class="pinecast-term-none">
                            <input type="checkbox" name="categories[]" value="" <?php checked(empty($category_ids)); ?> class="pinecast-no-categories">
                            <?php _e('No categories', 'pinecast'); ?>
                        </label>
                        <hr>
                        <?php foreach ($categories as $category) : ?>
                            <label>
                                <input type="checkbox" name="categories[]" value="<?php echo esc_attr($category->term_id); ?>" <?php checked(in_array($category->term_id, $category_ids)); ?> class="pinecast-category-checkbox">
                                <?php echo esc_html($category->name); ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <p class="description"><?php _e('Select "No categories" to assign none, or choose specific categories.', 'pinecast'); ?></p>
                </div>
            </div>

            <div class="row">
                <div class="label">
                    <?php _e('Tags', 'pinecast'); ?>
                    <p class="description"><?php _e('WordPress tags assigned to posts created from this feed', 'pinecast'); ?></p>
                </div>
                <div class="field">
                    <div class="pinecast-term-list pinecast-tags-container">
                        <label class="pinecast-term-none">
                            <input type="checkbox" name="tags[]" value="" <?php checked(empty($tag_ids)); ?> class="pinecast-no-tags">
                            <?php _e('No tags', 'pinecast'); ?>
                        </label>
                        <hr>
                        <?php foreach ($tags as $tag) : ?>
                            <label>
                                <input type="checkbox" name="tags[]" value="<?php echo esc_attr($tag->term_id); ?>" <?php checked(in_array($tag->term_id, $tag_ids)); ?> class="pinecast-tag-checkbox">
                                <?php echo esc_html($tag->name); ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <p class="description"><?php _e('Select "No tags" to assign none, or choose specific tags.', 'pinecast'); ?></p>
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
                            <option value="<?php echo esc_attr($user->ID); ?>" <?php selected($author_id, $user->ID); ?>><?php echo esc_html($user->display_name); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>

        <h2 class="title"><?php _e('Player &amp; display', 'pinecast'); ?></h2>
        <div class="pinecast-fields">
            <div class="row">
                <div class="label">
                    <label for="pinecast-player-type"><?php _e('Player type', 'pinecast'); ?></label>
                    <p class="description"><?php _e('Choose which player to use for episodes', 'pinecast'); ?></p>
                </div>
                <div class="field">
                    <select id="pinecast-player-type" name="player_type">
                        <option value="wordpress" <?php selected($podcast->get_player_type(), 'wordpress'); ?>><?php _e('WordPress built-in player', 'pinecast'); ?></option>
                        <optgroup label="<?php esc_attr_e('Pinecast players', 'pinecast'); ?>">
                            <?php foreach ($player_types as $value => $label) : ?>
                                <option value="<?php echo esc_attr($value); ?>" <?php selected($podcast->get_player_type(), $value); ?>><?php echo esc_html($label); ?></option>
                            <?php endforeach; ?>
                        </optgroup>
                    </select>
                    <p class="description">
                        <a href="https://help.pinecast.com/article/132-what-does-the-embed-widget-look-like" target="_blank" rel="noopener noreferrer"><?php _e('View player themes', 'pinecast'); ?></a>
                    </p>
                </div>
            </div>

            <div class="row">
                <div class="label">
                    <?php _e('Transcripts', 'pinecast'); ?>
                    <p class="description"><?php _e('Include episode transcripts in posts, when available', 'pinecast'); ?></p>
                </div>
                <div class="field">
                    <?php foreach ($transcript_options as $value => $label) : ?>
                        <label class="pinecast-radio">
                            <input name="transcripts" type="radio" value="<?php echo esc_attr($value); ?>" <?php checked($podcast->get_transcripts(), $value); ?>>
                            <?php echo esc_html($label); ?>
                        </label>
                    <?php endforeach; ?>
                    <p class="description"><?php _e('Transcripts must be enabled for your podcast on Pinecast. Showing a link to the transcript requires short links to be enabled on Pinecast as well.', 'pinecast'); ?></p>
                </div>
            </div>

            <div class="row">
                <div class="label">
                    <?php _e('Chapters', 'pinecast'); ?>
                    <p class="description"><?php _e('Include episode chapters in posts, when available', 'pinecast'); ?></p>
                </div>
                <div class="field">
                    <fieldset>
                        <legend class="screen-reader-text"><?php _e('Chapters', 'pinecast'); ?></legend>
                        <?php foreach ($chapters_options as $value => $label) : ?>
                            <label class="pinecast-radio">
                                <input name="chapters" type="radio" value="<?php echo esc_attr($value); ?>" <?php checked($podcast->get_chapters(), $value); ?>>
                                <?php echo esc_html($label); ?>
                            </label>
                        <?php endforeach; ?>
                    </fieldset>
                    <p class="description"><?php _e('Chapters must be added to your episodes on Pinecast. Each chapter is listed with its start time and title, and the title links to the chapter\'s link if it has one.', 'pinecast'); ?></p>
                </div>
            </div>

            <div class="row">
                <div class="label">
                    <?php _e('Featured image', 'pinecast'); ?>
                    <p class="description"><?php _e('Copy unique episode artwork to WordPress', 'pinecast'); ?></p>
                </div>
                <div class="field">
                    <label>
                        <input name="featured_image" type="checkbox" value="1" <?php checked($podcast->use_featured_image()); ?>>
                        <?php _e('Use the episode artwork as featured image', 'pinecast'); ?>
                    </label>
                    <p class="description"><?php _e('Since artwork needs to be copied to your server, this option may increase sync times. For shows with many episodes and large artwork files, it may take multiple sync attempts to finish importing artwork.', 'pinecast'); ?></p>
                </div>
            </div>
        </div>

        <h2 class="title"><?php _e('Advanced', 'pinecast'); ?></h2>
        <div class="pinecast-fields">
            <div class="row">
                <div class="label">
                    <label for="pinecast-sync-option"><?php _e('Update old episodes', 'pinecast'); ?></label>
                    <p class="description"><?php _e('Choose how older episodes should be synced.', 'pinecast'); ?></p>
                </div>
                <div class="field">
                    <select id="pinecast-sync-option" name="sync_option">
                        <option value="sync_all" <?php selected($podcast->get_sync_option(), 'sync_all'); ?>><?php _e('Sync all', 'pinecast'); ?></option>
                        <option value="sync_recent" <?php selected($podcast->get_sync_option(), 'sync_recent'); ?>><?php _e('Sync only new and recent episodes', 'pinecast'); ?></option>
                        <option value="sync_new" <?php selected($podcast->get_sync_option(), 'sync_new'); ?>><?php _e('Sync only new episodes', 'pinecast'); ?></option>
                    </select>
                </div>
            </div>

            <div class="row">
                <div class="label">
                    <?php _e('Import as drafts', 'pinecast'); ?>
                    <p class="description"><?php _e('Import episodes as draft posts instead of published posts', 'pinecast'); ?></p>
                </div>
                <div class="field">
                    <label>
                        <input name="import_as_draft" type="checkbox" value="1" <?php checked($podcast->get_import_as_draft()); ?>>
                        <?php _e('Import episodes as draft posts', 'pinecast'); ?>
                    </label>
                    <p class="description"><?php _e('Draft posts are not publicly visible and manual action will need to be taken for them to be published.', 'pinecast'); ?></p>
                </div>
            </div>
        </div>

        <div class="pinecast-refresh-notice" style="display: none;">
            <div class="notice notice-info inline">
                <p>
                    <strong><?php _e('Note:', 'pinecast'); ?></strong>
                    <?php _e('Changes to Player type, Category, Tag, Author, Transcript, or Chapters settings will only apply to new episodes. To update existing episodes, save your changes and then click "Refresh feed".', 'pinecast'); ?>
                </p>
            </div>
        </div>

        <?php submit_button(__('Save settings', 'pinecast')); ?>
    </form>

    <?php if ($podcast->can_sync()) : ?>
        <h2 class="title"><?php _e('Actions', 'pinecast'); ?></h2>
        <div class="pinecast-fields">
            <div class="row">
                <div class="label">
                    <?php _e('Refresh feed', 'pinecast'); ?>
                    <p class="description"><?php _e('Re-sync this podcast\'s episodes from Pinecast now.', 'pinecast'); ?></p>
                </div>
                <div class="field">
                    <a href="javascript:void(0);" class="pinecast-sync-now button button-secondary" data-podcast-id="<?php echo $id; ?>">
                        <i class="dashicons dashicons-update"></i> <?php _e('Refresh feed', 'pinecast'); ?>
                    </a>
                    <span class="spinner sync-spinner"></span>
                    <br>
                    <span class="description">
                        <?php _e('Last updated:', 'pinecast'); ?>
                        <span class="last-updated" data-podcast-id="<?php echo $id; ?>"<?php if ($last) echo ' title="' . esc_attr($last) . '"'; ?>><?php echo esc_html(\Pinecast\format_last_updated($last)); ?></span>
                    </span>
                    <p class="description pinecast-sync-error" data-podcast-id="<?php echo $id; ?>" style="color: #b32d2e;<?php echo $podcast->get_last_error() === null ? ' display: none;' : ''; ?>"><?php echo esc_html($podcast->get_last_error() ?? ''); ?></p>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <hr class="pinecast-sep">

    <h2 class="title"><?php _e('Delete podcast', 'pinecast'); ?></h2>
    <p class="description"><?php _e('Removing this podcast also deletes the WordPress posts that were imported for it.', 'pinecast'); ?></p>
    <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post" class="pinecast-delete-form">
        <input type="hidden" name="action" value="pinecast_delete_podcast">
        <input type="hidden" name="podcast" value="<?php echo $id; ?>">
        <?php wp_nonce_field('pinecast_delete_podcast_' . $id); ?>
        <button type="submit" class="button pinecast-delete"><?php _e('Delete podcast', 'pinecast'); ?></button>
    </form>

    <?php do_action('pinecast/settings/feed/after'); ?>
</div>
