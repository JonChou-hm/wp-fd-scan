<?php

namespace PopupControl\Admin;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Renders the "All Popups" overview table. Popups can be created either
 * via the Telegram bot's `/popup` command (see
 * /docs/telegram-connection-architecture.md) or right here in wp-admin,
 * using the "New Popup" button (a simple title + description form,
 * mirroring the Telegram Mini App's own minimal editor). This page also
 * lets the admin enable/disable or permanently delete an existing popup.
 */
class PopupListPage
{
    /**
     * @param array<int, array<string, mixed>> $popups
     */
    public static function render(array $popups): void
    {
        $new_popup_url = admin_url('admin.php?page=popup-control-new');
        ?>
        <div class="wrap popup-control-wrap">
            <h1 class="wp-heading-inline"><?php esc_html_e('Popups', 'serge-popup-control-telegram'); ?></h1>
            <a href="<?php echo esc_url($new_popup_url); ?>" class="page-title-action"><?php esc_html_e('New Popup', 'serge-popup-control-telegram'); ?></a>
            <hr class="wp-header-end" />
            <p class="description">
                <?php esc_html_e('Create popups here or by sending /popup to the Telegram bot. Use the Enable/Disable action below to control which one is currently shown on the site.', 'serge-popup-control-telegram'); ?>
            </p>

            <?php if (empty($popups)) : ?>
                <p>
                    <?php
                    printf(
                        /* translators: %s: link to the New Popup page */
                        esc_html__('No popups yet. %s to create your first one.', 'serge-popup-control-telegram'),
                        '<a href="' . esc_url($new_popup_url) . '">' . esc_html__('Click here', 'serge-popup-control-telegram') . '</a>'
                    );
                    ?>
                </p>
            <?php else : ?>
                <table class="widefat striped">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('Name', 'serge-popup-control-telegram'); ?></th>
                            <th><?php esc_html_e('Title', 'serge-popup-control-telegram'); ?></th>
                            <th><?php esc_html_e('Status', 'serge-popup-control-telegram'); ?></th>
                            <th><?php esc_html_e('Updated', 'serge-popup-control-telegram'); ?></th>
                            <th><?php esc_html_e('Action', 'serge-popup-control-telegram'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($popups as $popup) :
                            $id = (int) ($popup['id'] ?? 0);
                            $status = $popup['status'] ?? '';
                            $is_active = $status === 'active';
                            $toggle_url = wp_nonce_url(
                                admin_url('admin-post.php?action=popup_control_toggle_popup&id=' . $id),
                                'popup_control_toggle_popup_' . $id
                            );
                            $delete_url = wp_nonce_url(
                                admin_url('admin-post.php?action=popup_control_delete_popup&id=' . $id),
                                'popup_control_delete_popup_' . $id
                            );
                            ?>
                            <tr>
                                <td><?php echo esc_html($popup['name'] ?? ''); ?></td>
                                <td><?php echo esc_html($popup['title'] ?? ''); ?></td>
                                <td><?php echo esc_html($status); ?></td>
                                <td><?php echo esc_html($popup['updated_at'] ?? ''); ?></td>
                                <td>
                                    <a href="<?php echo esc_url($toggle_url); ?>" class="button button-small">
                                        <?php echo $is_active
                                            ? esc_html__('Disable', 'serge-popup-control-telegram')
                                            : esc_html__('Enable', 'serge-popup-control-telegram'); ?>
                                    </a>
                                    <a
                                        href="<?php echo esc_url($delete_url); ?>"
                                        class="button button-small"
                                        onclick="return confirm('<?php echo esc_js(__('Delete this popup permanently? This cannot be undone.', 'serge-popup-control-telegram')); ?>');"
                                    >
                                        <?php esc_html_e('Delete', 'serge-popup-control-telegram'); ?>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
        <?php
    }
}

