<?php
if (!defined('ABSPATH')) exit; // Exit if accessed directly

/**
 * Root settings view: a list of configured podcasts.
 *
 * @var \Pinecast\Podcast[]        $podcasts All podcasts.
 * @var \Pinecast\Admin\Settings   $this     Settings instance (provides helpers).
 */

$add_url = $this->page_url(array('action' => 'new'));
?>
<div class="wrap pinecast-wrap">
    <?php $this->logo(); ?>

    <div class="pinecast-page-header">
        <h1 class="wp-heading-inline"><?php _e('Podcasts', 'pinecast'); ?></h1>
        <a href="<?php echo esc_url($add_url); ?>" class="page-title-action"><?php _e('Add podcast', 'pinecast'); ?></a>
    </div>

    <?php $this->message_notice(); ?>

    <?php if (empty($podcasts)) : ?>

        <div class="pinecast-empty">
            <p><?php _e('You haven\'t added any podcasts yet.', 'pinecast'); ?></p>
            <a href="<?php echo esc_url($add_url); ?>" class="button button-primary"><?php _e('Add your first podcast', 'pinecast'); ?></a>
        </div>

    <?php else : ?>

        <table class="wp-list-table widefat fixed striped pinecast-list">
            <thead>
                <tr>
                    <th scope="col" class="column-primary"><?php _e('Podcast', 'pinecast'); ?></th>
                    <th scope="col"><?php _e('Feed URL', 'pinecast'); ?></th>
                    <th scope="col"><?php _e('Last synced', 'pinecast'); ?></th>
                    <th scope="col"><?php _e('Actions', 'pinecast'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($podcasts as $podcast) :
                    $id = absint($podcast->get_id());
                    $edit_url = $this->page_url(array('action' => 'edit', 'podcast' => $id));
                    $delete_url = wp_nonce_url(
                        admin_url('admin-post.php?action=pinecast_delete_podcast&podcast=' . $id),
                        'pinecast_delete_podcast_' . $id
                    );
                    $name = $podcast->get_name();
                    $last = $podcast->get_last_updated();
                    ?>
                    <tr>
                        <td class="column-primary" data-colname="<?php esc_attr_e('Podcast', 'pinecast'); ?>">
                            <strong><a href="<?php echo esc_url($edit_url); ?>"><?php echo $name !== '' ? esc_html($name) : esc_html__('(untitled podcast)', 'pinecast'); ?></a></strong>
                        </td>
                        <td data-colname="<?php esc_attr_e('Feed URL', 'pinecast'); ?>"><?php echo esc_html($podcast->get_feed_url()); ?></td>
                        <td class="pinecast-synced" data-colname="<?php esc_attr_e('Last synced', 'pinecast'); ?>">
                            <span class="last-updated" data-podcast-id="<?php echo $id; ?>"<?php if ($last) echo ' title="' . esc_attr($last) . '"'; ?>><?php echo esc_html(\Pinecast\format_last_updated($last)); ?></span>
                            <?php if ($podcast->can_sync()) : ?>
                                <a href="javascript:void(0);" class="pinecast-sync-now button button-small" data-podcast-id="<?php echo $id; ?>" aria-label="<?php esc_attr_e('Refresh feed', 'pinecast'); ?>" title="<?php esc_attr_e('Refresh feed', 'pinecast'); ?>">
                                    <span class="dashicons dashicons-update"></span> <?php _e('Refresh', 'pinecast'); ?>
                                </a>
                                <span class="spinner sync-spinner"></span>
                            <?php endif; ?>
                            <p class="description pinecast-sync-error" data-podcast-id="<?php echo $id; ?>" style="color: #b32d2e;<?php echo $podcast->get_last_error() === null ? ' display: none;' : ''; ?>"><?php echo esc_html($podcast->get_last_error() ?? ''); ?></p>
                        </td>
                        <td class="pinecast-row-actions" data-colname="<?php esc_attr_e('Actions', 'pinecast'); ?>">
                            <a href="<?php echo esc_url($edit_url); ?>"><?php _e('Edit', 'pinecast'); ?></a>
                            <span class="sep">|</span>
                            <a href="<?php echo esc_url($delete_url); ?>" class="pinecast-delete submitdelete"><?php _e('Delete', 'pinecast'); ?></a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

    <?php endif; ?>
</div>
