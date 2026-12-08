<?php
/* ======================================================
 # Web357 Mail Connect for Microsoft Outlook 365 for WordPress - v1.0.4 (free version)
 # -------------------------------------------------------
 # Author: Web357
 # Copyright © 2014-2026 Web357. All rights reserved.
 # License: GNU/GPLv3, http://www.gnu.org/licenses/gpl-3.0.html
 # Website: https://www.web357.com/microsoft-outlook-365-mail-connect-wordpress-plugin
 # Demo: 
 # Support: https://www.web357.com/support
 # Last modified: Monday 07 December 2026, 09:29:01 PM
 ========================================================= */

if (!defined('ABSPATH')) {
    exit;
}

// Variables provided by AdminPageHook::renderMailLogTab():
// $items, $total, $currentPage, $totalPages, $perPage, $pageSlug, $stagingMode,
// $web357Mail365ProLocked

// This template is included within AdminPageHook::renderMailLogTab(), so the
// variables below are function-local at runtime; Plugin Check analyses the file
// standalone and reads them as un-prefixed globals. They are web357-mail365-prefixed
// and scoped to this view.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
$web357Mail365StatusLabels = [
        'sent' => '<span class="web357-mail365-status web357-mail365-status--sent">&#10003; ' . esc_html__('Sent', 'web357-mail-connect-for-microsoft-outlook-365') . '</span>',
        'failed' => '<span class="web357-mail365-status web357-mail365-status--failed">&#10007; ' . esc_html__('Failed', 'web357-mail-connect-for-microsoft-outlook-365') . '</span>',
        'staged' => '<span class="web357-mail365-status web357-mail365-status--staged">&#128336; ' . esc_html__('Debug', 'web357-mail-connect-for-microsoft-outlook-365') . '</span>',
];
?>

<div class="web357-mail365-plugin-header">
    <h2><?php esc_html_e('Mail Log', 'web357-mail-connect-for-microsoft-outlook-365'); ?></h2>
    <p><?php esc_html_e('A history of all emails sent (or attempted) through Microsoft 365 Mail Connect.', 'web357-mail-connect-for-microsoft-outlook-365'); ?></p>
</div>

<?php if (!empty($web357Mail365ProLocked)) : ?>
    <div class="web357-mail365-pro-lock">
        <table class="wp-list-table widefat fixed striped web357-mail365-mail-log-table web357-mail365-pro-lock__table">
            <thead>
            <tr>
                <th class="column-num">#</th>
                <th class="column-time"><?php esc_html_e('Time', 'web357-mail-connect-for-microsoft-outlook-365'); ?></th>
                <th class="column-recipient"><?php esc_html_e('Recipient', 'web357-mail-connect-for-microsoft-outlook-365'); ?></th>
                <th class="column-subject"><?php esc_html_e('Subject', 'web357-mail-connect-for-microsoft-outlook-365'); ?></th>
                <th class="column-status"><?php esc_html_e('Status', 'web357-mail-connect-for-microsoft-outlook-365'); ?></th>
                <th class="column-actions"><?php esc_html_e('Actions', 'web357-mail-connect-for-microsoft-outlook-365'); ?></th>
                <th class="column-id"><?php esc_html_e('ID', 'web357-mail-connect-for-microsoft-outlook-365'); ?></th>
            </tr>
            </thead>
            <tbody>
            <?php for ($web357Mail365Placeholder = 1; $web357Mail365Placeholder <= 3; $web357Mail365Placeholder++) : ?>
                <tr>
                    <td class="column-num"><?php echo (int) $web357Mail365Placeholder; ?></td>
                    <td class="column-time">&mdash;</td>
                    <td class="column-recipient">&mdash;</td>
                    <td class="column-subject">&mdash;</td>
                    <td class="column-status">&mdash;</td>
                    <td class="column-actions">&mdash;</td>
                    <td class="column-id">&mdash;</td>
                </tr>
            <?php endfor; ?>
            </tbody>
        </table>
        <div class="web357-mail365-pro-lock__overlay">
            <p>
                <?php esc_html_e('Mail Log is available only in the PRO version.', 'web357-mail-connect-for-microsoft-outlook-365'); ?>
                <?php $this->renderProBadge('mail_log_overlay'); ?>
            </p>
        </div>
    </div>
<?php elseif (!empty($stagingMode)) : ?>
    <div class="notice notice-warning inline">
        <p><strong><?php esc_html_e('Mail Staging Mode is active.', 'web357-mail-connect-for-microsoft-outlook-365'); ?></strong>
            <?php esc_html_e('Emails are being intercepted and logged with status "Debug" instead of being sent.', 'web357-mail-connect-for-microsoft-outlook-365'); ?></p>
    </div>
<?php endif; ?>

<?php if (empty($web357Mail365ProLocked) && empty($items)) : ?>
    <p><?php esc_html_e('No mail log entries found.', 'web357-mail-connect-for-microsoft-outlook-365'); ?></p>
<?php elseif (empty($web357Mail365ProLocked)) : ?>

    <table class="wp-list-table widefat fixed striped web357-mail365-mail-log-table">
        <thead>
        <tr>
            <th class="column-num">#</th>
            <th class="column-time"><?php esc_html_e('Time', 'web357-mail-connect-for-microsoft-outlook-365'); ?></th>
            <th class="column-recipient"><?php esc_html_e('Recipient', 'web357-mail-connect-for-microsoft-outlook-365'); ?></th>
            <th class="column-subject"><?php esc_html_e('Subject', 'web357-mail-connect-for-microsoft-outlook-365'); ?></th>
            <th class="column-status"><?php esc_html_e('Status', 'web357-mail-connect-for-microsoft-outlook-365'); ?></th>
            <th class="column-actions"><?php esc_html_e('Actions', 'web357-mail-connect-for-microsoft-outlook-365'); ?></th>
            <th class="column-id"><?php esc_html_e('ID', 'web357-mail-connect-for-microsoft-outlook-365'); ?></th>
        </tr>
        </thead>
        <tbody>
        <?php
        $web357Mail365RowNum = ($currentPage - 1) * $perPage + 1;
        $web357Mail365WpTz = new \DateTimeZone(wp_timezone_string());
        ?>
        <?php foreach ($items as $web357Mail365Item) : ?>
            <tr data-id="<?php echo (int)$web357Mail365Item['id']; ?>">
                <td class="column-num"><?php echo (int)$web357Mail365RowNum++; ?></td>
                <td class="column-time"><?php
                    $web357Mail365Dt = \DateTime::createFromFormat('Y-m-d H:i:s', $web357Mail365Item['sent_at'], $web357Mail365WpTz);
                    echo esc_html($web357Mail365Dt
                            ? wp_date(get_option('date_format') . ', ' . get_option('time_format'), $web357Mail365Dt->getTimestamp())
                            : $web357Mail365Item['sent_at']
                    );
                    ?></td>
                <td class="column-recipient" title="<?php echo esc_attr($web357Mail365Item['recipient']); ?>">
                    <?php echo esc_html(mb_strimwidth($web357Mail365Item['recipient'], 0, 40, '...')); ?>
                </td>
                <td class="column-subject" title="<?php echo esc_attr($web357Mail365Item['subject']); ?>">
                    <?php echo esc_html(mb_strimwidth($web357Mail365Item['subject'], 0, 50, '...')); ?>
                </td>
                <td class="column-status">
                    <?php
                    echo isset($web357Mail365StatusLabels[$web357Mail365Item['status']])
                            ? wp_kses_post($web357Mail365StatusLabels[$web357Mail365Item['status']])
                            : esc_html($web357Mail365Item['status']);
                    ?>
                    <?php if (!empty($web357Mail365Item['error_message'])) : ?>
                        <span class="web357-mail365-error-hint dashicons dashicons-info" title="<?php echo esc_attr($web357Mail365Item['error_message']); ?>"></span>
                    <?php endif; ?>
                </td>
                <td class="column-actions">
                    <button type="button"
                            class="web357-mail365-log-view button-link"
                            data-id="<?php echo (int)$web357Mail365Item['id']; ?>"
                            title="<?php esc_attr_e('View Mail Details', 'web357-mail-connect-for-microsoft-outlook-365'); ?>">
                        <span class="dashicons dashicons-visibility"></span>
                    </button>
                    <button type="button"
                            class="web357-mail365-log-resend button-link"
                            data-id="<?php echo (int)$web357Mail365Item['id']; ?>"
                            title="<?php esc_attr_e('Resend Email', 'web357-mail-connect-for-microsoft-outlook-365'); ?>">
                        <span class="dashicons dashicons-email-alt"></span>
                    </button>
                    <button type="button"
                            class="web357-mail365-log-delete button-link"
                            data-id="<?php echo (int)$web357Mail365Item['id']; ?>"
                            title="<?php esc_attr_e('Delete', 'web357-mail-connect-for-microsoft-outlook-365'); ?>">
                        <span class="dashicons dashicons-trash"></span>
                    </button>
                </td>
                <td class="column-id"><?php echo (int)$web357Mail365Item['id']; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <?php if ($totalPages > 1) : ?>
        <div class="tablenav">
            <div class="tablenav-pages">
        <span class="displaying-num">
            <?php printf(
            /* translators: %d: number of items */
                    esc_html(_n('%d item', '%d items', $total, 'web357-mail-connect-for-microsoft-outlook-365')),
                    (int)$total
            ); ?>
        </span>
                <span class="pagination-links">
            <?php if ($currentPage > 1) : ?>
                <a class="prev-page button" href="<?php echo esc_url(admin_url('options-general.php?page=' . $pageSlug . '&tab=mail-log&paged=' . ($currentPage - 1))); ?>">
                    &laquo;
                </a>
            <?php endif; ?>
            <span class="paging-input">
                <?php printf(
                /* translators: 1: current page, 2: total pages */
                        esc_html__('%1$d of %2$d', 'web357-mail-connect-for-microsoft-outlook-365'),
                        (int)$currentPage,
                        (int)$totalPages
                ); ?>
            </span>
            <?php if ($currentPage < $totalPages) : ?>
                <a class="next-page button" href="<?php echo esc_url(admin_url('options-general.php?page=' . $pageSlug . '&tab=mail-log&paged=' . ($currentPage + 1))); ?>">
                    &raquo;
                </a>
            <?php endif; ?>
        </span>
            </div>
        </div>
    <?php endif; ?>

<?php endif; ?>

<?php if (empty($web357Mail365ProLocked)) : ?>
<!-- Mail Details Modal -->
<div id="web357-mail365-mail-modal" class="web357-mail365-modal" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="web357-mail365-modal-title">
    <div class="web357-mail365-modal__overlay" id="web357-mail365-modal-overlay"></div>
    <div class="web357-mail365-modal__dialog">
        <div class="web357-mail365-modal__header">
            <h2 id="web357-mail365-modal-title"><?php esc_html_e('Mail Details', 'web357-mail-connect-for-microsoft-outlook-365'); ?></h2>
            <button type="button" id="web357-mail365-modal-close" class="web357-mail365-modal__close" aria-label="<?php esc_attr_e('Close', 'web357-mail-connect-for-microsoft-outlook-365'); ?>">&times;</button>
        </div>
        <div id="web357-mail365-modal-body" class="web357-mail365-modal__body">
            <span class="spinner is-active" style="float:none;"></span>
        </div>
        <div class="web357-mail365-modal__footer">
            <button type="button" id="web357-mail365-modal-resend" class="button button-primary web357-mail365-btn-icon" style="display:none;">
                <span class="dashicons dashicons-email-alt"></span>
                <span><?php esc_html_e('Resend Email', 'web357-mail-connect-for-microsoft-outlook-365'); ?></span>
            </button>
            <button type="button" id="web357-mail365-modal-close-btn" class="button">
                <?php esc_html_e('Close', 'web357-mail-connect-for-microsoft-outlook-365'); ?>
            </button>
        </div>
    </div>
</div>
<?php endif; ?>
<?php // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound ?>
