<?php
/**
 * Dashboard Widget - Product Status
 *
 * Simple widget showing synchronization statistics and quick actions
 *
 * @package Neuroon_Search
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

// Check verification status first
$neuroon_verified = get_option('neuroon_verified', false);
if (!$neuroon_verified) {
    echo '<p>' . esc_html__('Setup required.', 'neuroon-search') . ' ';
    echo '<a href="' . esc_url(admin_url('admin.php?page=neuroon-search')) . '">' . esc_html__('Complete setup', 'neuroon-search') . '</a></p>';
    return;
}

// Get sync stats
$neuroon_sync_stats = Neuroon_Product_Sync_DB::get_sync_stats();
$neuroon_changes_count = isset($neuroon_sync_stats['has_changes']) ? intval($neuroon_sync_stats['has_changes']) : 0;
$neuroon_sent_count = isset($neuroon_sync_stats['sent']) ? intval($neuroon_sync_stats['sent']) : 0;
$neuroon_failed_count = (isset($neuroon_sync_stats['error']) ? intval($neuroon_sync_stats['error']) : 0) + (isset($neuroon_sync_stats['error_delete']) ? intval($neuroon_sync_stats['error_delete']) : 0);
$neuroon_total_count = isset($neuroon_sync_stats['total']) ? intval($neuroon_sync_stats['total']) : 0;
$neuroon_pending_count = Neuroon_Product_Sync_DB::queue_size();
$neuroon_todo_al_dia = 0 === $neuroon_pending_count && 0 === $neuroon_failed_count && 0 === $neuroon_changes_count && $neuroon_total_count > 0;

?>

<div class="neuroon-dashboard-widget-v2">
    <!-- Stats Row -->
    <?php if ($neuroon_todo_al_dia) : ?>
    <p class="neuroon-dashboard-al-dia">
        <?php
        printf(
            /* translators: %s: number of products */
            esc_html(_n('%s product synced and up to date.', '%s products synced and up to date.', $neuroon_total_count, 'neuroon-search')),
            esc_html(number_format_i18n($neuroon_total_count))
        );
        ?>
    </p>
    <?php else : ?>
    <div class="neuroon-dashboard-stats-v2">
        <div class="neuroon-dashboard-stat-v2">
            <span class="neuroon-dashboard-stat-v2-value"><?php echo esc_html($neuroon_total_count); ?></span>
            <span class="neuroon-dashboard-stat-v2-label"><?php esc_html_e('Total', 'neuroon-search'); ?></span>
        </div>
        <div class="neuroon-dashboard-stat-v2 is-success">
            <span class="neuroon-dashboard-stat-v2-value"><?php echo esc_html($neuroon_sent_count); ?></span>
            <span class="neuroon-dashboard-stat-v2-label"><?php esc_html_e('Sent', 'neuroon-search'); ?></span>
        </div>
        <?php if ($neuroon_pending_count > 0) : ?>
        <div class="neuroon-dashboard-stat-v2">
            <span class="neuroon-dashboard-stat-v2-value"><?php echo esc_html($neuroon_pending_count); ?></span>
            <span class="neuroon-dashboard-stat-v2-label"><?php esc_html_e('Pending', 'neuroon-search'); ?></span>
        </div>
        <?php endif; ?>
        <?php if ($neuroon_changes_count > 0) : ?>
        <div class="neuroon-dashboard-stat-v2 is-warning">
            <span class="neuroon-dashboard-stat-v2-value"><?php echo esc_html($neuroon_changes_count); ?></span>
            <span class="neuroon-dashboard-stat-v2-label"><?php esc_html_e('With changes', 'neuroon-search'); ?></span>
        </div>
        <?php endif; ?>
        <?php if ($neuroon_failed_count > 0) : ?>
        <div class="neuroon-dashboard-stat-v2 is-error">
            <span class="neuroon-dashboard-stat-v2-value"><?php echo esc_html($neuroon_failed_count); ?></span>
            <span class="neuroon-dashboard-stat-v2-label"><?php esc_html_e('Errors', 'neuroon-search'); ?></span>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- Actions -->
    <div class="neuroon-dashboard-actions-v2">
        <?php if ($neuroon_changes_count > 0) : ?>
        <a href="<?php echo esc_url(admin_url('admin.php?page=neuroon-search&tab=sync&status=HAS_CHANGES')); ?>" class="neuroon-btn-v2 neuroon-btn-v2--primary neuroon-btn-v2--sm">
            <?php /* translators: placeholder */ printf(esc_html(_n('Resolve %d change', 'Resolve %d changes', intval($neuroon_changes_count), 'neuroon-search')), intval($neuroon_changes_count)); ?>
        </a>
        <?php endif; ?>
        <a href="<?php echo esc_url(admin_url('admin.php?page=neuroon-search&tab=sync')); ?>" class="neuroon-btn-v2 neuroon-btn-v2--secondary neuroon-btn-v2--sm">
            <?php esc_html_e('View products', 'neuroon-search'); ?>
        </a>
        <button type="button" class="neuroon-btn-v2 neuroon-btn-v2--secondary neuroon-btn-v2--sm" id="neuroon-widget-detect">
            <?php esc_html_e('Detect changes', 'neuroon-search'); ?>
        </button>
    </div>
</div>
