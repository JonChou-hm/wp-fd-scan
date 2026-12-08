<?php
/**
 * Status / Diagnostics Admin Page
 *
 * Displays diagnostic information for troubleshooting.
 *
 * @package Neuroon_Search
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once NEUROON_PLUGIN_DIR . 'includes/class-neuroon-status-labels.php';
require_once NEUROON_PLUGIN_DIR . 'includes/conversion/class-neuroon-conversion-log-messages.php';

// =========================================================
// Subtab routing
// =========================================================
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation
$neuroon_status_subtab = isset($_GET['status_tab']) ? sanitize_key(wp_unslash($_GET['status_tab'])) : 'diagnostics';
if (!in_array($neuroon_status_subtab, array('diagnostics', 'analytics', 'activity'), true)) {
    $neuroon_status_subtab = 'diagnostics';
}

// --- Analytics subtab ---
if ($neuroon_status_subtab === 'analytics') {
    include NEUROON_PLUGIN_DIR . 'includes/analytics-page.php';
    return;
}

// --- Activity Log subtab ---
if ($neuroon_status_subtab === 'activity') {
    include NEUROON_PLUGIN_DIR . 'includes/activity-log-page.php';
    return;
}

// =========================================================
// Diagnostics subtab (default) - Gather all diagnostic data
// =========================================================

// --- Connection ---
$neuroon_shop_id        = get_option('neuroon_shop_id', '');
$neuroon_api_key        = neuroon_get_api_key();
$neuroon_verified       = get_option('neuroon_verified', false);
$neuroon_api_url        = neuroon_get_api_url();
$neuroon_api_connected  = false;

if ($neuroon_verified && !empty($neuroon_api_key)) {
    if (!class_exists('Neuroon_Product_Sync_Manager')) {
        require_once NEUROON_PLUGIN_DIR . 'includes/product-sync-manager.php';
    }
    $neuroon_shop_info = Neuroon_Product_Sync_Manager::get_shop_info();
    $neuroon_api_connected = !is_wp_error($neuroon_shop_info);
}

// --- Sync ---
$neuroon_last_sync_time      = get_option('neuroon_last_sync_time', null);
$neuroon_autosync_enabled    = get_option('neuroon_autosync_enabled', true);
$neuroon_autosync_interval   = (int) get_option('neuroon_autosync_interval', 5);
$neuroon_batch_size          = Neuroon_Constants::sync_batch_size();
$neuroon_sync_stats          = null;
$neuroon_consecutive_failures = (int) get_option('neuroon_autosync_consecutive_failures', 0);

if (class_exists('Neuroon_Product_Sync_DB')) {
    $neuroon_sync_stats = Neuroon_Product_Sync_DB::get_sync_stats();
}

// --- Conversion Tracking ---
$neuroon_conversion_log      = get_option('neuroon_conversion_log', array());
$neuroon_failed_conversions_raw = get_option('neuroon_failed_conversions', array());
$neuroon_failed_conversions     = is_array($neuroon_failed_conversions_raw) ? count($neuroon_failed_conversions_raw) : 0;
$neuroon_has_wc_logger       = function_exists('wc_get_logger');
$neuroon_wp_cron_disabled    = defined('DISABLE_WP_CRON') && DISABLE_WP_CRON;
$neuroon_cron_status         = class_exists('Neuroon_Cron_Manager') ? Neuroon_Cron_Manager::get_cron_status() : array();
$neuroon_auto_sync           = isset($neuroon_cron_status['auto_sync']) ? $neuroon_cron_status['auto_sync'] : array('scheduled' => false, 'next_run' => null, 'scheduler' => '', 'interval' => '');
$neuroon_auto_sync_minutes   = (int) $neuroon_auto_sync['interval'];
/* translators: %d: number of minutes */
$neuroon_auto_sync_every     = sprintf(_n('%d minute', '%d minutes', max(1, $neuroon_auto_sync_minutes), 'neuroon-search'), max(1, $neuroon_auto_sync_minutes));
$neuroon_auto_sync_next      = !empty($neuroon_auto_sync['next_run']) ? wp_date(neuroon_full_date_format(),strtotime($neuroon_auto_sync['next_run'] . ' UTC')) : '';

// Check pending retry cron events
$neuroon_pending_retries = 0;
$neuroon_cron_array = _get_cron_array();
if (is_array($neuroon_cron_array)) {
    foreach ($neuroon_cron_array as $neuroon_timestamp => $neuroon_cron_events) {
        if (isset($neuroon_cron_events['neuroon_retry_conversion'])) {
            $neuroon_pending_retries += count($neuroon_cron_events['neuroon_retry_conversion']);
        }
    }
}

$neuroon_attribution_metrics = class_exists('Neuroon_Conversion_Metrics') ? Neuroon_Conversion_Metrics::summary(14) : array();
$neuroon_attribution_rate    = isset($neuroon_attribution_metrics['attribution_rate']) ? $neuroon_attribution_metrics['attribution_rate'] : null;
$neuroon_attribution_target  = (float) apply_filters('neuroon_attribution_rate_target', 0.5);
$neuroon_signal_sources      = array();
foreach ($neuroon_attribution_metrics as $neuroon_metric_key => $neuroon_metric_value) {
    if (strpos($neuroon_metric_key, 'signal_source_') === 0) {
        $neuroon_signal_sources[substr($neuroon_metric_key, strlen('signal_source_'))] = (int) $neuroon_metric_value;
    }
}

// --- Environment ---
$neuroon_wp_version     = get_bloginfo('version');
$neuroon_php_version    = phpversion();
$neuroon_wc_version     = defined('WC_VERSION') ? WC_VERSION : (class_exists('WooCommerce') ? WC()->version : 'N/A');
$neuroon_plugin_version = defined('NEUROON_VERSION') ? NEUROON_VERSION : 'N/A';
$neuroon_widget_source  = Neuroon_Widget_Source::current();
$neuroon_widget_version = '' !== $neuroon_widget_source['version'] ? $neuroon_widget_source['version'] : 'N/A';
$neuroon_widget_channel = Neuroon_Widget_Source::CHANNEL_DEV === $neuroon_widget_source['channel']
    ? __('Development', 'neuroon-search')
    : __('Release', 'neuroon-search');
$neuroon_wp_debug       = defined('WP_DEBUG') && WP_DEBUG;
$neuroon_memory_limit   = defined('WP_MEMORY_LIMIT') ? WP_MEMORY_LIMIT : ini_get('memory_limit');
$neuroon_max_exec_time  = ini_get('max_execution_time');
$neuroon_object_cache   = wp_using_ext_object_cache();

// HPOS check
$neuroon_hpos_enabled = false;
if (class_exists('\Automattic\WooCommerce\Utilities\OrderUtil')) {
    try {
        $neuroon_hpos_enabled = \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
    } catch (\Exception $e) {
        $neuroon_hpos_enabled = false;
    }
}

// =========================================================
// Build plain-text report for copy/download
// =========================================================
$neuroon_report_lines = array();
$neuroon_report_lines[] = '# Neuroon Search - Diagnostic Report';
$neuroon_report_lines[] = 'Generated: ' . wp_date('Y-m-d H:i:s T');
$neuroon_report_lines[] = '';
$neuroon_report_lines[] = '## Connection';
$neuroon_report_lines[] = 'API URL: ' . $neuroon_api_url;
$neuroon_report_lines[] = 'Shop ID: ' . ($neuroon_shop_id ? $neuroon_shop_id : 'Not set');
$neuroon_report_lines[] = 'API Key: ' . (!empty($neuroon_api_key) ? 'Yes' : 'No');
$neuroon_report_lines[] = 'Verified: ' . ($neuroon_verified ? 'Yes' : 'No');
$neuroon_report_lines[] = 'API Connected: ' . ($neuroon_api_connected ? 'Yes' : 'No');
$neuroon_report_lines[] = '';
$neuroon_report_lines[] = '## Sync';
$neuroon_report_lines[] = 'Last Sync: ' . ($neuroon_last_sync_time ? $neuroon_last_sync_time : 'Never');
$neuroon_report_lines[] = 'Auto-sync: ' . ($neuroon_autosync_enabled ? 'Enabled' : 'Disabled');
$neuroon_report_lines[] = 'Auto-sync Interval: ' . $neuroon_autosync_interval . ' min';
$neuroon_report_lines[] = 'Batch Size: ' . $neuroon_batch_size;
$neuroon_report_lines[] = 'Consecutive Failures: ' . $neuroon_consecutive_failures;
if ($neuroon_sync_stats) {
    $neuroon_report_lines[] = 'Synced: ' . (isset($neuroon_sync_stats['synced']) ? $neuroon_sync_stats['synced'] : 0);
    $neuroon_report_lines[] = 'Errors: ' . (isset($neuroon_sync_stats['error']) ? $neuroon_sync_stats['error'] : 0);
    $neuroon_report_lines[] = 'Pending: ' . (isset($neuroon_sync_stats['pending']) ? $neuroon_sync_stats['pending'] : 0);
    $neuroon_report_lines[] = 'Has Changes: ' . (isset($neuroon_sync_stats['has_changes']) ? $neuroon_sync_stats['has_changes'] : 0);
    $neuroon_report_lines[] = 'Total in DB: ' . (isset($neuroon_sync_stats['total']) ? $neuroon_sync_stats['total'] : 0);
}
$neuroon_report_lines[] = '';
$neuroon_report_lines[] = '## Sales tracking';
$neuroon_report_lines[] = 'Debug Mode: ' . (get_option('neuroon_debug_mode', false) ? 'Enabled' : 'Disabled');
$neuroon_report_lines[] = 'Failed Conversions: ' . $neuroon_failed_conversions;
$neuroon_report_lines[] = 'Pending Retries: ' . $neuroon_pending_retries;
$neuroon_report_lines[] = 'WC_Logger: ' . ($neuroon_has_wc_logger ? 'Available' : 'Not available');
$neuroon_report_lines[] = 'WP Cron: ' . ($neuroon_wp_cron_disabled ? 'Disabled' : 'Enabled');
$neuroon_report_lines[] = 'Automatic sending: ' . ($neuroon_auto_sync['scheduled'] ? $neuroon_auto_sync['scheduler'] . ', next run ' . $neuroon_auto_sync['next_run'] . ' UTC, every ' . $neuroon_auto_sync['interval'] : 'not scheduled');
$neuroon_report_lines[] = 'Recent Conversions: ' . count($neuroon_conversion_log);
$neuroon_report_lines[] = 'Attribution Rate (14d): ' . (null !== $neuroon_attribution_rate ? $neuroon_attribution_rate : 'N/A');
$neuroon_report_lines[] = 'Orders Seen (14d): ' . (isset($neuroon_attribution_metrics['orders_countable_seen']) ? $neuroon_attribution_metrics['orders_countable_seen'] : 0);
$neuroon_report_lines[] = 'Orders Attributed (14d): ' . (isset($neuroon_attribution_metrics['orders_attributed']) ? $neuroon_attribution_metrics['orders_attributed'] : 0);
$neuroon_report_lines[] = 'Orders No Signal (14d): ' . (isset($neuroon_attribution_metrics['orders_no_signal']) ? $neuroon_attribution_metrics['orders_no_signal'] : 0);
$neuroon_report_lines[] = 'Orders No Match (14d): ' . (isset($neuroon_attribution_metrics['orders_no_match']) ? $neuroon_attribution_metrics['orders_no_match'] : 0);
$neuroon_report_lines[] = 'Orders Rejected (14d): ' . (isset($neuroon_attribution_metrics['orders_rejected']) ? $neuroon_attribution_metrics['orders_rejected'] : 0);
$neuroon_report_lines[] = 'Orders Partially Attributed (14d): ' . (isset($neuroon_attribution_metrics['orders_partially_attributed']) ? $neuroon_attribution_metrics['orders_partially_attributed'] : 0);
$neuroon_report_lines[] = 'Lines Conflict (14d): ' . (isset($neuroon_attribution_metrics['lines_conflict']) ? $neuroon_attribution_metrics['lines_conflict'] : 0);
$neuroon_rejection_reasons = array('productNotFound', 'searchlogNotFound', 'searchlogidInvalid', 'search_log_productNotFound', 'unreported', 'other');
foreach ($neuroon_rejection_reasons as $neuroon_reason) {
    $neuroon_report_lines[] = 'Rejected Lines ' . $neuroon_reason . ' (14d): ' . (isset($neuroon_attribution_metrics['lines_rejected_' . $neuroon_reason]) ? $neuroon_attribution_metrics['lines_rejected_' . $neuroon_reason] : 0);
}
foreach ($neuroon_signal_sources as $neuroon_source_name => $neuroon_source_count) {
    $neuroon_report_lines[] = 'Signal Source ' . $neuroon_source_name . ' (14d): ' . $neuroon_source_count;
}
$neuroon_report_lines[] = '';
$neuroon_report_lines[] = '## Environment';
$neuroon_report_lines[] = 'WordPress: ' . $neuroon_wp_version;
$neuroon_report_lines[] = 'PHP: ' . $neuroon_php_version;
$neuroon_report_lines[] = 'WooCommerce: ' . $neuroon_wc_version;
$neuroon_report_lines[] = 'Plugin Version: ' . $neuroon_plugin_version;
$neuroon_report_lines[] = 'Widget Version: ' . $neuroon_widget_version;
$neuroon_report_lines[] = 'Widget Channel: ' . $neuroon_widget_source['channel'];
$neuroon_report_lines[] = 'HPOS: ' . ($neuroon_hpos_enabled ? 'Enabled' : 'Disabled');
$neuroon_report_lines[] = 'Object Cache: ' . ($neuroon_object_cache ? 'External' : 'Default');
$neuroon_report_lines[] = 'WP_DEBUG: ' . ($neuroon_wp_debug ? 'On' : 'Off');
$neuroon_report_lines[] = 'Memory Limit: ' . $neuroon_memory_limit;
$neuroon_report_lines[] = 'Max Execution Time: ' . $neuroon_max_exec_time . 's';

$neuroon_report_text = implode("\n", $neuroon_report_lines);
?>

<?php Neuroon_Verification::render_onboarding_tip('status', __('Monitor your connection health, sync status, and search analytics from this dashboard.', 'neuroon-search'), 'activity'); ?>

<!-- Header with Copy Report button -->
<div class="neuroon-status-header">
    <h2><?php esc_html_e('Diagnostics', 'neuroon-search'); ?></h2>
    <div class="neuroon-status-actions">
        <button type="button" class="neuroon-btn-v2 neuroon-btn-v2--secondary" id="neuroon-copy-report">
            <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('clipboard') ); ?>
            <?php esc_html_e('Copy Report', 'neuroon-search'); ?>
        </button>
        <button type="button" class="neuroon-btn-v2 neuroon-btn-v2--secondary" id="neuroon-download-report">
            <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('download') ); ?>
            <?php esc_html_e('Download Report', 'neuroon-search'); ?>
        </button>
    </div>
</div>

<!-- ================================
     A. CONNECTION STATUS
     ================================ -->
<div class="neuroon-card-v2">
    <div class="neuroon-card-v2-header">
        <h3 class="neuroon-card-v2-title">
            <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('wifi') ); ?>
            <?php esc_html_e('Connection Status', 'neuroon-search'); ?>
        </h3>
    </div>
    <div class="neuroon-card-v2-body">
        <table class="form-table">
            <tr>
                <th scope="row"><?php esc_html_e('API URL', 'neuroon-search'); ?></th>
                <td><code><?php echo esc_html($neuroon_api_url); ?></code></td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e('Shop ID', 'neuroon-search'); ?></th>
                <td>
                    <?php if (!empty($neuroon_shop_id)) : ?>
                        <code class="neuroon-shop-id"><?php echo esc_html($neuroon_shop_id); ?></code>
                    <?php else : ?>
                        <span class="neuroon-text-muted"><?php esc_html_e('Not set', 'neuroon-search'); ?></span>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e('API Key', 'neuroon-search'); ?></th>
                <td>
                    <?php if (!empty($neuroon_api_key)) : ?>
                        <span class="neuroon-badge-v2 neuroon-badge-v2--success"><?php esc_html_e('Yes', 'neuroon-search'); ?></span>
                    <?php else : ?>
                        <span class="neuroon-badge-v2 neuroon-badge-v2--error"><?php esc_html_e('No', 'neuroon-search'); ?></span>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e('Verified', 'neuroon-search'); ?></th>
                <td>
                    <?php if ($neuroon_verified) : ?>
                        <span class="neuroon-badge-v2 neuroon-badge-v2--success"><?php esc_html_e('Yes', 'neuroon-search'); ?></span>
                    <?php else : ?>
                        <span class="neuroon-badge-v2 neuroon-badge-v2--error"><?php esc_html_e('No', 'neuroon-search'); ?></span>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e('API Connection', 'neuroon-search'); ?></th>
                <td>
                    <?php if ($neuroon_api_connected) : ?>
                        <span class="neuroon-badge-v2 neuroon-badge-v2--success"><?php esc_html_e('Connected', 'neuroon-search'); ?></span>
                    <?php elseif ($neuroon_verified) : ?>
                        <span class="neuroon-badge-v2 neuroon-badge-v2--error"><?php esc_html_e('Error', 'neuroon-search'); ?></span>
                    <?php else : ?>
                        <span class="neuroon-badge-v2 neuroon-badge-v2--warning"><?php esc_html_e('Not configured', 'neuroon-search'); ?></span>
                    <?php endif; ?>
                </td>
            </tr>
        </table>
    </div>
</div>

<!-- ================================
     A.2 PLAN & QUOTA
     ================================ -->
<?php if (Neuroon_Landing_Card::lacks_gem()) : ?>
<div class="neuroon-card-v2 neuroon-mt-lg">
    <div class="neuroon-card-v2-header">
        <h3 class="neuroon-card-v2-title">
            <?php esc_html_e('Search', 'neuroon-search'); ?>
        </h3>
    </div>
    <div class="neuroon-card-v2-body">
        <?php echo wp_kses_post( Neuroon_Landing_Card::not_active_notice() ); ?>
    </div>
</div>
<?php elseif (!empty($neuroon_shop_info) && !is_wp_error($neuroon_shop_info)) :
    $neuroon_max_products = isset($neuroon_shop_info['maxProducts']) ? (int)$neuroon_shop_info['maxProducts'] : 0;
    $neuroon_current_products = isset($neuroon_shop_info['productsCount']) ? (int)$neuroon_shop_info['productsCount'] : 0;
    $neuroon_product_percent = $neuroon_max_products > 0 ? round(($neuroon_current_products / $neuroon_max_products) * 100) : 0;
    $neuroon_max_searches = isset($neuroon_shop_info['maxSearchesPerMonth']) ? (int)$neuroon_shop_info['maxSearchesPerMonth'] : 0;
    $neuroon_current_searches = isset($neuroon_shop_info['searchesUsedThisMonth']) ? (int)$neuroon_shop_info['searchesUsedThisMonth'] : (isset($neuroon_shop_info['searchesThisMonth']) ? (int)$neuroon_shop_info['searchesThisMonth'] : 0);
    $neuroon_search_percent = $neuroon_max_searches > 0 ? round(($neuroon_current_searches / $neuroon_max_searches) * 100) : 0;
?>
<div class="neuroon-card-v2 neuroon-mt-lg">
    <div class="neuroon-card-v2-header">
        <h3 class="neuroon-card-v2-title">
            <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('bar-chart-2') ); ?>
            <?php esc_html_e('Plan & Quota', 'neuroon-search'); ?>
        </h3>
    </div>
    <div class="neuroon-card-v2-body">
        <table class="form-table">
            <tr>
                <th scope="row"><?php esc_html_e('Plan', 'neuroon-search'); ?></th>
                <td><span class="neuroon-badge-v2 neuroon-badge-v2--info"><?php echo esc_html(ucfirst($neuroon_shop_info['subscriptionPlanDisplayName'] ?? $neuroon_shop_info['subscriptionPlan'] ?? __('Unknown', 'neuroon-search'))); ?></span></td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e('Products', 'neuroon-search'); ?></th>
                <td>
                    <?php echo esc_html(number_format_i18n($neuroon_current_products) . ' / ' . number_format_i18n($neuroon_max_products)); ?>
                    <?php
                    $neuroon_product_tier = $neuroon_product_percent >= 90 ? 'is-danger' : ($neuroon_product_percent >= 75 ? 'is-warning' : '');
                    ?>
                    <div class="neuroon-progress-v2 neuroon-progress-v2--sm" role="progressbar"
                         aria-valuenow="<?php echo esc_attr($neuroon_product_percent); ?>"
                         aria-valuemin="0" aria-valuemax="100"
                         aria-label="<?php esc_attr_e('Products quota usage', 'neuroon-search'); ?>">
                        <div class="neuroon-progress-v2-bar neuroon-quota-bar <?php echo esc_attr($neuroon_product_tier); ?>" style="width:<?php echo esc_attr($neuroon_product_percent); ?>%"></div>
                    </div>
                </td>
            </tr>
        </table>
    </div>
</div>
<?php endif; ?>

<!-- ================================
     B. SYNC STATUS
     ================================ -->
<div class="neuroon-card-v2">
    <div class="neuroon-card-v2-header">
        <h3 class="neuroon-card-v2-title">
            <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('refresh-cw') ); ?>
            <?php esc_html_e('Sync Status', 'neuroon-search'); ?>
        </h3>
    </div>
    <div class="neuroon-card-v2-body">
        <table class="form-table">
            <tr>
                <th scope="row"><?php esc_html_e('Last Sync', 'neuroon-search'); ?></th>
                <td>
                    <?php if ($neuroon_last_sync_time) : ?>
                        <?php
                        $neuroon_last_sync_ts = strtotime($neuroon_last_sync_time);
                        if ($neuroon_last_sync_ts) :
                            $neuroon_time_ago  = human_time_diff($neuroon_last_sync_ts, time());
                            $neuroon_formatted = wp_date(neuroon_full_date_format(),$neuroon_last_sync_ts);
                        ?>
                        <strong><?php echo esc_html($neuroon_formatted); ?></strong>
                        <span class="neuroon-text-muted">(<?php /* translators: %s: human-readable time span, e.g. "5 minutes" */ printf(esc_html__('%s ago', 'neuroon-search'), esc_html($neuroon_time_ago)); ?>)</span>
                        <?php else : ?>
                        <code><?php echo esc_html($neuroon_last_sync_time); ?></code>
                        <?php endif; ?>
                    <?php else : ?>
                        <span class="neuroon-text-muted"><?php esc_html_e('Never', 'neuroon-search'); ?></span>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e('Auto-sync', 'neuroon-search'); ?></th>
                <td>
                    <?php if ($neuroon_autosync_enabled) : ?>
                        <span class="neuroon-badge-v2 neuroon-badge-v2--success"><?php esc_html_e('Enabled', 'neuroon-search'); ?></span>
                        <span class="neuroon-text-muted">
                            &mdash;
                            <?php printf(
                                /* translators: %d: interval in minutes */
                                esc_html__('every %d minutes', 'neuroon-search'),
                                intval($neuroon_autosync_interval)
                            ); ?>
                        </span>
                    <?php else : ?>
                        <span class="neuroon-badge-v2 neuroon-badge-v2--warning"><?php esc_html_e('Disabled', 'neuroon-search'); ?></span>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e('Batch Size', 'neuroon-search'); ?></th>
                <td><?php echo esc_html($neuroon_batch_size); ?></td>
            </tr>
            <?php if ($neuroon_consecutive_failures > 0) : ?>
            <tr>
                <th scope="row"><?php esc_html_e('Consecutive Failures', 'neuroon-search'); ?></th>
                <td>
                    <span class="neuroon-badge-v2 neuroon-badge-v2--error"><?php echo esc_html($neuroon_consecutive_failures); ?></span>
                </td>
            </tr>
            <?php endif; ?>
            <?php if ($neuroon_sync_stats) : ?>
            <tr>
                <th scope="row"><?php esc_html_e('Products in DB', 'neuroon-search'); ?></th>
                <td>
                    <table class="neuroon-status-inner">
                        <caption class="screen-reader-text"><?php esc_html_e('Product sync status counts', 'neuroon-search'); ?></caption>
                        <tr>
                            <td><span class="neuroon-badge-v2 neuroon-badge-v2--success"><?php esc_html_e('Synced', 'neuroon-search'); ?></span></td>
                            <td><strong><?php echo esc_html(isset($neuroon_sync_stats['synced']) ? $neuroon_sync_stats['synced'] : 0); ?></strong></td>
                        </tr>
                        <tr>
                            <td><span class="neuroon-badge-v2 neuroon-badge-v2--error"><?php esc_html_e('Errors', 'neuroon-search'); ?></span></td>
                            <td><strong><?php echo esc_html(isset($neuroon_sync_stats['error']) ? $neuroon_sync_stats['error'] : 0); ?></strong></td>
                        </tr>
                        <tr>
                            <td><span class="neuroon-badge-v2 neuroon-badge-v2--warning"><?php esc_html_e('Has Changes', 'neuroon-search'); ?></span></td>
                            <td><strong><?php echo esc_html(isset($neuroon_sync_stats['has_changes']) ? $neuroon_sync_stats['has_changes'] : 0); ?></strong></td>
                        </tr>
                        <tr>
                            <td><span class="neuroon-badge-v2 neuroon-badge-v2--info"><?php esc_html_e('Pending', 'neuroon-search'); ?></span></td>
                            <td><strong><?php echo esc_html(isset($neuroon_sync_stats['pending']) ? $neuroon_sync_stats['pending'] : 0); ?></strong></td>
                        </tr>
                        <tr>
                            <td><span class="neuroon-badge-v2 neuroon-badge-v2--info"><?php esc_html_e('Sending', 'neuroon-search'); ?></span></td>
                            <td><strong><?php echo esc_html((isset($neuroon_sync_stats['syncing']) ? (int) $neuroon_sync_stats['syncing'] : 0) + (isset($neuroon_sync_stats['processing']) ? (int) $neuroon_sync_stats['processing'] : 0)); ?></strong></td>
                        </tr>
                        <tr>
                            <td><span class="neuroon-badge-v2 neuroon-badge-v2--error"><?php esc_html_e('Pending delete', 'neuroon-search'); ?></span></td>
                            <td><strong><?php echo esc_html((isset($neuroon_sync_stats['pending_delete']) ? (int) $neuroon_sync_stats['pending_delete'] : 0) + (isset($neuroon_sync_stats['error_delete']) ? (int) $neuroon_sync_stats['error_delete'] : 0)); ?></strong></td>
                        </tr>
                        <tr>
                            <td><span class="neuroon-badge-v2"><?php esc_html_e('Retired from the index (unpublished)', 'neuroon-search'); ?></span></td>
                            <td><strong><?php echo esc_html(number_format_i18n((int) ($neuroon_sync_stats['not_synced'] ?? 0))); ?></strong></td>
                        </tr>
                        <tr>
                            <td><span class="neuroon-badge-v2"><?php esc_html_e('Other', 'neuroon-search'); ?></span></td>
                            <td><strong><?php
                                $neuroon_counted = 0;
                                foreach (array('synced', 'error', 'pending', 'syncing', 'processing', 'pending_delete', 'error_delete', 'failed', 'not_synced') as $neuroon_state_key) {
                                    $neuroon_counted += isset($neuroon_sync_stats[$neuroon_state_key]) ? (int) $neuroon_sync_stats[$neuroon_state_key] : 0;
                                }
                                echo esc_html(max(0, (int) $neuroon_sync_stats['total'] - $neuroon_counted));
                            ?></strong></td>
                        </tr>
                        <tr>
                            <td><?php esc_html_e('Total', 'neuroon-search'); ?></td>
                            <td><strong><?php echo esc_html(isset($neuroon_sync_stats['total']) ? $neuroon_sync_stats['total'] : 0); ?></strong></td>
                        </tr>
                        <tr>
                            <td><?php esc_html_e('Published, not queued yet', 'neuroon-search'); ?></td>
                            <td><strong><?php echo esc_html(Neuroon_Product_Sync_DB::count_untracked_syncable()); ?></strong></td>
                        </tr>
                    </table>
                </td>
            </tr>
            <?php endif; ?>
        </table>
    </div>
</div>

<?php $neuroon_remote_audit = get_option('neuroon_remote_audit_last', array()); ?>
<div class="neuroon-card-v2">
    <div class="neuroon-card-v2-header">
        <h3 class="neuroon-card-v2-title">
            <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('scan-search') ); ?>
            <?php esc_html_e('Remote Index', 'neuroon-search'); ?>
        </h3>
        <button type="button" class="neuroon-btn-v2 neuroon-btn-v2--secondary neuroon-btn-v2--xs" id="neuroon-remote-audit-now">
            <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('play') ); ?>
            <?php esc_html_e('Audit now', 'neuroon-search'); ?>
        </button>
    </div>
    <div class="neuroon-card-v2-body">
        <p class="neuroon-text-muted" id="neuroon-remote-audit-feedback">
            <?php esc_html_e('Compares every item the Neuroon index holds against your store, and queues for removal anything that no longer exists or is no longer visible. Runs daily on its own.', 'neuroon-search'); ?>
        </p>
        <?php if (!empty($neuroon_remote_audit['audited_at'])) : ?>
        <table class="form-table">
            <tr>
                <th scope="row"><?php esc_html_e('Last audit', 'neuroon-search'); ?></th>
                <td>
                    <?php
                    $neuroon_audit_ts = strtotime($neuroon_remote_audit['audited_at'] . ' UTC');
                    if ($neuroon_audit_ts) {
                        /* translators: %s: human-readable time span, e.g. "5 minutes" */
                        printf(esc_html__('%s ago', 'neuroon-search'), esc_html(human_time_diff($neuroon_audit_ts, time())));
                    }
                    ?>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e('Items in Neuroon', 'neuroon-search'); ?></th>
                <td><strong><?php echo esc_html(number_format_i18n((int) ($neuroon_remote_audit['remote_total'] ?? 0))); ?></strong>
                    <span class="neuroon-text-muted">
                        (<?php
                        $neuroon_extra_combinations = (int) ($neuroon_remote_audit['combinations_extra'] ?? 0);
                        if ($neuroon_extra_combinations > 0) :
                            /* translators: 1: items matching a visible store product, 2: additional combinations of product variations, 3: items created natively in Neuroon */
                            printf(esc_html__('%1$s matching your store, %2$s, %3$s native', 'neuroon-search'),
                                esc_html(number_format_i18n((int) ($neuroon_remote_audit['tracked_ok'] ?? 0))),
                                /* translators: %d: number of combinations of product variations beyond the variations themselves */
                                esc_html(sprintf(_n('%d additional combination', '%d additional combinations', $neuroon_extra_combinations, 'neuroon-search'), $neuroon_extra_combinations)),
                                esc_html(number_format_i18n((int) ($neuroon_remote_audit['native_count'] ?? 0))));
                        else :
                            /* translators: 1: items matching a visible store product, 2: items created natively in Neuroon */
                            printf(esc_html__('%1$s matching your store, %2$s native', 'neuroon-search'),
                                esc_html(number_format_i18n((int) ($neuroon_remote_audit['tracked_ok'] ?? 0))),
                                esc_html(number_format_i18n((int) ($neuroon_remote_audit['native_count'] ?? 0))));
                        endif;
                        ?>)
                    </span>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e('Stale items found', 'neuroon-search'); ?></th>
                <td>
                    <?php $neuroon_stale_total = (int) ($neuroon_remote_audit['stale_deleted'] ?? 0) + (int) ($neuroon_remote_audit['stale_hidden'] ?? 0); ?>
                    <?php if ((int) ($neuroon_remote_audit['held'] ?? 0) > 0) : ?>
                        <span class="neuroon-badge-v2 neuroon-badge-v2--warning"><?php echo esc_html(number_format_i18n((int) $neuroon_remote_audit['held'])); ?></span>
                        <span class="neuroon-text-muted"><?php esc_html_e('held: over the safety threshold, nothing was removed', 'neuroon-search'); ?></span>
                    <?php elseif ($neuroon_stale_total > 0) : ?>
                        <span class="neuroon-badge-v2 neuroon-badge-v2--warning"><?php echo esc_html(number_format_i18n($neuroon_stale_total)); ?></span>
                        <span class="neuroon-text-muted">
                            <?php
                            /* translators: 1: items whose product was deleted, 2: items whose product is no longer visible, 3: items queued for removal */
                            printf(esc_html__('%1$s deleted, %2$s hidden — %3$s queued for removal', 'neuroon-search'),
                                esc_html(number_format_i18n((int) ($neuroon_remote_audit['stale_deleted'] ?? 0))),
                                esc_html(number_format_i18n((int) ($neuroon_remote_audit['stale_hidden'] ?? 0))),
                                esc_html(number_format_i18n((int) ($neuroon_remote_audit['queued'] ?? 0))));
                            ?>
                        </span>
                    <?php else : ?>
                        <span class="neuroon-badge-v2 neuroon-badge-v2--success"><?php esc_html_e('None', 'neuroon-search'); ?></span>
                    <?php endif; ?>
                </td>
            </tr>
        </table>
        <?php else : ?>
        <p class="neuroon-text-muted"><?php esc_html_e('Never audited yet.', 'neuroon-search'); ?></p>
        <?php endif; ?>
    </div>
</div>

<!-- ================================
     C. CONVERSION TRACKING
     ================================ -->
<div class="neuroon-card-v2">
    <div class="neuroon-card-v2-header">
        <h3 class="neuroon-card-v2-title">
            <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('shopping-cart') ); ?>
            <?php esc_html_e('Sales tracking', 'neuroon-search'); ?>
        </h3>
    </div>
    <div class="neuroon-card-v2-body">
        <?php $neuroon_tracking_enabled = (bool) get_option('neuroon_tracking_consent', false); ?>
        <?php if (!$neuroon_tracking_enabled) : ?>
            <div class="notice notice-warning inline">
                <p><?php esc_html_e('Sales tracking is off, so no sale is attributed to search. Turn it on in Settings → Privacy & Tracking.', 'neuroon-search'); ?></p>
                <p>
                    <a class="neuroon-link-alone" href="<?php echo esc_url(neuroon_tracking_settings_url()); ?>">
                        <?php esc_html_e('Open Privacy & Tracking settings', 'neuroon-search'); ?>
                    </a>
                </p>
            </div>
        <?php endif; ?>
        <table class="form-table">
            <tr>
                <th scope="row"><?php esc_html_e('WC_Logger', 'neuroon-search'); ?></th>
                <td>
                    <?php if ($neuroon_has_wc_logger) : ?>
                        <span class="neuroon-badge-v2 neuroon-badge-v2--success"><?php esc_html_e('Available', 'neuroon-search'); ?></span>
                    <?php else : ?>
                        <span class="neuroon-badge-v2 neuroon-badge-v2--warning"><?php esc_html_e('Not available', 'neuroon-search'); ?></span>
                    <?php endif; ?>
                </td>
            </tr>
            <tr id="neuroon-status-auto-sending">
                <th scope="row"><?php esc_html_e('Automatic sending', 'neuroon-search'); ?></th>
                <td>
                    <?php if ($neuroon_auto_sync['scheduled']) : ?>
                        <span class="neuroon-badge-v2 neuroon-badge-v2--success"><?php echo esc_html($neuroon_auto_sync['scheduler']); ?></span>
                        <p class="description">
                            <?php
                            /* translators: %1$s: date and time of the next automatic run, %2$s: interval between runs */
                            printf(esc_html__('Next run: %1$s (every %2$s).', 'neuroon-search'), esc_html($neuroon_auto_sync_next), esc_html($neuroon_auto_sync_every));
                            ?>
                        </p>
                    <?php else : ?>
                        <span class="neuroon-badge-v2 neuroon-badge-v2--error"><?php esc_html_e('Not scheduled', 'neuroon-search'); ?></span>
                        <p class="description"><?php esc_html_e('No automatic run is scheduled. Saving the settings or reconnecting the store schedules it again.', 'neuroon-search'); ?></p>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e('WP Cron', 'neuroon-search'); ?></th>
                <td>
                    <?php if ($neuroon_wp_cron_disabled) : ?>
                        <span class="neuroon-badge-v2 neuroon-badge-v2--error"><?php esc_html_e('Disabled', 'neuroon-search'); ?></span>
                        <p class="description"><?php esc_html_e('DISABLE_WP_CRON is set to true. Scheduled tasks like retries will not run automatically.', 'neuroon-search'); ?></p>
                    <?php else : ?>
                        <span class="neuroon-badge-v2 neuroon-badge-v2--success"><?php esc_html_e('Enabled', 'neuroon-search'); ?></span>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e('Failed Conversions', 'neuroon-search'); ?></th>
                <td>
                    <?php if ($neuroon_failed_conversions > 0) : ?>
                        <span class="neuroon-badge-v2 neuroon-badge-v2--error"><?php echo esc_html($neuroon_failed_conversions); ?></span>
                        <a href="#neuroon-conversion-recent" class="neuroon-inline-action" data-jump-to="failed">
                            <?php esc_html_e('View failed entries below', 'neuroon-search'); ?>
                        </a>
                    <?php else : ?>
                        <strong>0</strong>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e('Pending Retries', 'neuroon-search'); ?></th>
                <td>
                    <?php if ($neuroon_pending_retries > 0) : ?>
                        <span class="neuroon-badge-v2 neuroon-badge-v2--warning"><?php echo esc_html($neuroon_pending_retries); ?></span>
                        <a href="#neuroon-conversion-recent" class="neuroon-inline-action" data-jump-to="pending">
                            <?php esc_html_e('View pending entries below', 'neuroon-search'); ?>
                        </a>
                    <?php else : ?>
                        <strong>0</strong>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e('Attribution Rate (14d)', 'neuroon-search'); ?></th>
                <td>
                    <?php if (null === $neuroon_attribution_rate) : ?>
                        <strong>&mdash;</strong>
                        <?php if ($neuroon_tracking_enabled) : ?>
                            <p class="description"><?php esc_html_e('No countable orders seen yet in the last 14 days.', 'neuroon-search'); ?></p>
                        <?php else : ?>
                            <p class="description"><?php esc_html_e('Sales tracking is off, so no sale is attributed to search.', 'neuroon-search'); ?></p>
                        <?php endif; ?>
                    <?php elseif ($neuroon_attribution_rate >= $neuroon_attribution_target) : ?>
                        <span class="neuroon-badge-v2 neuroon-badge-v2--success"><?php echo esc_html(Neuroon_Status_Labels::percent($neuroon_attribution_rate)); ?></span>
                    <?php else : ?>
                        <span class="neuroon-badge-v2 neuroon-badge-v2--warning"><?php echo esc_html(Neuroon_Status_Labels::percent($neuroon_attribution_rate)); ?></span>
                    <?php endif; ?>
                </td>
            </tr>
        </table>

        <?php if (!empty($neuroon_attribution_metrics)) : ?>
            <h3 class="neuroon-mt-lg"><?php esc_html_e('Attribution Funnel (last 14 days)', 'neuroon-search'); ?></h3>
            <div class="neuroon-table-wrapper-v2">
                <table class="neuroon-table-v2 wp-list-table widefat fixed striped">
                    <caption class="screen-reader-text"><?php esc_html_e('Attribution funnel counters for the last 14 days', 'neuroon-search'); ?></caption>
                    <thead>
                        <tr>
                            <th scope="col"><?php esc_html_e('Counter', 'neuroon-search'); ?></th>
                            <th scope="col"><?php esc_html_e('Count', 'neuroon-search'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $neuroon_funnel_rows = array(
                            'orders_countable_seen'    => __('Countable orders seen', 'neuroon-search'),
                            'orders_attributed'        => __('Orders attributed', 'neuroon-search'),
                            'orders_no_signal'         => __('Orders without click signal', 'neuroon-search'),
                            'orders_no_match'          => __('Orders without matching items', 'neuroon-search'),
                            'orders_rejected'          => __('Orders rejected by Neuroon', 'neuroon-search'),
                            'orders_partially_attributed' => __('Orders partially attributed', 'neuroon-search'),
                            'lines_conflict'           => __('Lines already attributed (resent)', 'neuroon-search'),
                            'clicks_persisted'         => __('Click snapshots persisted at checkout', 'neuroon-search'),
                            'meta_fallback_used'       => __('Order-meta fallback reads', 'neuroon-search'),
                            'orders_replayed'          => __('Orders recovered via replay', 'neuroon-search'),
                            'variation_sibling_match'  => __('Orders recovered via variation match', 'neuroon-search'),
                        );
                        foreach ($neuroon_rejection_reasons as $neuroon_reason) {
                            $neuroon_funnel_rows['lines_rejected_' . $neuroon_reason] = Neuroon_Status_Labels::rejected_line($neuroon_reason);
                        }
                        foreach ($neuroon_funnel_rows as $neuroon_funnel_key => $neuroon_funnel_label) :
                            ?>
                            <tr>
                                <td><?php echo esc_html($neuroon_funnel_label); ?></td>
                                <td><?php echo esc_html(isset($neuroon_attribution_metrics[$neuroon_funnel_key]) ? (int) $neuroon_attribution_metrics[$neuroon_funnel_key] : 0); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php foreach ($neuroon_signal_sources as $neuroon_source_name => $neuroon_source_count) : ?>
                            <tr>
                                <td><?php echo esc_html(sprintf(/* translators: %s: label of the attribution channel that won, already translated (e.g. Attribution cookie) */ __('Winning signal source: %s', 'neuroon-search'), Neuroon_Status_Labels::signal_channel($neuroon_source_name))); ?></td>
                                <td><?php echo esc_html($neuroon_source_count); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <?php
        // Last 5 conversion log entries
        $neuroon_recent_conversions = is_array($neuroon_conversion_log) ? array_slice($neuroon_conversion_log, -5) : array();
        if (!empty($neuroon_recent_conversions)) :
            $neuroon_recent_conversions = array_reverse($neuroon_recent_conversions);
            ?>
            <h3 class="neuroon-mt-lg" id="neuroon-conversion-recent"><?php esc_html_e('Recent Log Entries', 'neuroon-search'); ?></h3>
            <div class="neuroon-table-wrapper-v2">
                <table class="neuroon-table-v2 wp-list-table widefat fixed striped">
                    <caption class="screen-reader-text"><?php esc_html_e('Recent conversion log entries', 'neuroon-search'); ?></caption>
                    <thead>
                        <tr>
                            <th scope="col" class="neuroon-col-time"><?php esc_html_e('Time', 'neuroon-search'); ?></th>
                            <th scope="col"><?php esc_html_e('Message', 'neuroon-search'); ?></th>
                            <th scope="col" class="neuroon-col-order"><?php esc_html_e('Order', 'neuroon-search'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($neuroon_recent_conversions as $neuroon_entry) : ?>
                            <tr>
                                <td>
                                    <?php
                                    // Log format: {time: mysql_datetime, msg: string, ctx: array}
                                    if (isset($neuroon_entry['time'])) {
                                        $neuroon_ts = strtotime($neuroon_entry['time']);
                                        echo $neuroon_ts ? esc_html(wp_date(neuroon_full_date_format(),$neuroon_ts)) : esc_html($neuroon_entry['time']);
                                    } else {
                                        echo '&mdash;';
                                    }
                                    ?>
                                </td>
                                <td>
                                    <?php
                                    if (isset($neuroon_entry['msg'])) {
                                        echo esc_html(Neuroon_Conversion_Log_Messages::translate($neuroon_entry['msg']));
                                    } else {
                                        echo '&mdash;';
                                    }
                                    ?>
                                </td>
                                <td>
                                    <?php
                                    $neuroon_order_id = isset($neuroon_entry['ctx']['order_id']) ? $neuroon_entry['ctx']['order_id'] : '';
                                    echo $neuroon_order_id ? esc_html('#' . $neuroon_order_id) : '&mdash;';
                                    ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else : ?>
            <p class="neuroon-text-muted neuroon-mt-lg">
                <?php esc_html_e('No conversion log entries yet.', 'neuroon-search'); ?>
            </p>
        <?php endif; ?>
    </div>
</div>

<!-- ================================
     D. ENVIRONMENT
     ================================ -->
<div class="neuroon-card-v2">
    <div class="neuroon-card-v2-header">
        <h3 class="neuroon-card-v2-title">
            <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('server') ); ?>
            <?php esc_html_e('Environment', 'neuroon-search'); ?>
        </h3>
    </div>
    <div class="neuroon-card-v2-body">
        <table class="form-table">
            <tr>
                <th scope="row"><?php esc_html_e('WordPress', 'neuroon-search'); ?></th>
                <td><code><?php echo esc_html($neuroon_wp_version); ?></code></td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e('PHP', 'neuroon-search'); ?></th>
                <td><code><?php echo esc_html($neuroon_php_version); ?></code></td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e('WooCommerce', 'neuroon-search'); ?></th>
                <td><code><?php echo esc_html($neuroon_wc_version); ?></code></td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e('Plugin Version', 'neuroon-search'); ?></th>
                <td><code><?php echo esc_html($neuroon_plugin_version); ?></code></td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e('Widget Version', 'neuroon-search'); ?></th>
                <td><code><?php echo esc_html($neuroon_widget_version); ?></code></td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e('Widget Channel', 'neuroon-search'); ?></th>
                <td><code><?php echo esc_html($neuroon_widget_channel); ?></code></td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e('HPOS', 'neuroon-search'); ?></th>
                <td>
                    <?php if ($neuroon_hpos_enabled) : ?>
                        <span class="neuroon-badge-v2 neuroon-badge-v2--success"><?php esc_html_e('Enabled', 'neuroon-search'); ?></span>
                    <?php else : ?>
                        <span class="neuroon-badge-v2 neuroon-badge-v2--info"><?php esc_html_e('Disabled', 'neuroon-search'); ?></span>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e('Object Cache', 'neuroon-search'); ?></th>
                <td>
                    <?php if ($neuroon_object_cache) : ?>
                        <span class="neuroon-badge-v2 neuroon-badge-v2--success"><?php esc_html_e('External', 'neuroon-search'); ?></span>
                    <?php else : ?>
                        <span class="neuroon-badge-v2 neuroon-badge-v2--info"><?php esc_html_e('Default', 'neuroon-search'); ?></span>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e('WP_DEBUG', 'neuroon-search'); ?></th>
                <td>
                    <?php if ($neuroon_wp_debug) : ?>
                        <span class="neuroon-badge-v2 neuroon-badge-v2--warning"><?php esc_html_e('On', 'neuroon-search'); ?></span>
                    <?php else : ?>
                        <span class="neuroon-badge-v2 neuroon-badge-v2--info"><?php esc_html_e('Off', 'neuroon-search'); ?></span>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e('Memory Limit', 'neuroon-search'); ?></th>
                <td><code><?php echo esc_html($neuroon_memory_limit); ?></code></td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e('Max Execution Time', 'neuroon-search'); ?></th>
                <td><code><?php echo esc_html($neuroon_max_exec_time); ?>s</code></td>
            </tr>
        </table>
    </div>
</div>

<!-- ================================
     E. DEBUG MODE
     ================================ -->
<div class="neuroon-card-v2">
    <div class="neuroon-card-v2-header">
        <h3 class="neuroon-card-v2-title">
            <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('bug') ); ?>
            <?php esc_html_e('Debug Mode', 'neuroon-search'); ?>
        </h3>
    </div>
    <div class="neuroon-card-v2-body">
        <table class="form-table">
            <tr>
                <th scope="row"><?php esc_html_e('Verbose Logging', 'neuroon-search'); ?></th>
                <td>
                    <label class="neuroon-toggle-v2">
                        <input type="checkbox" id="neuroon-debug-toggle" class="neuroon-toggle-v2-input"
                               role="switch" aria-checked="<?php echo get_option('neuroon_debug_mode', false) ? 'true' : 'false'; ?>"
                               <?php checked(get_option('neuroon_debug_mode', false)); ?>>
                        <span class="neuroon-toggle-v2-slider"></span>
                        <span class="neuroon-toggle-v2-label" id="neuroon-debug-label">
                            <?php echo get_option('neuroon_debug_mode', false)
                                ? esc_html__('Enabled', 'neuroon-search')
                                : esc_html__('Disabled', 'neuroon-search'); ?>
                        </span>
                    </label>
                    <p class="description">
                        <?php esc_html_e('When enabled, extra diagnostic information is logged for sales tracking. Disable after troubleshooting to reduce log volume.', 'neuroon-search'); ?>
                    </p>
                </td>
            </tr>
        </table>
    </div>
</div>

<!-- Hidden textarea for report data -->
<textarea id="neuroon-report-data" class="neuroon-hidden" aria-hidden="true"><?php echo esc_textarea($neuroon_report_text); ?></textarea>

<?php
$neuroon_status_js = '
(function() {
    "use strict";

    var reportText = document.getElementById("neuroon-report-data").value;

    // Copy Report
    var copyBtn = document.getElementById("neuroon-copy-report");
    if (copyBtn) {
        copyBtn.addEventListener("click", function() {
            var originalHtml = copyBtn.innerHTML;
            function showCopied() {
                copyBtn.innerHTML = originalHtml.replace(/(<\/svg>\s*)[^<]*$/, "$1' . esc_js(__('Copied!', 'neuroon-search')) . '");
                copyBtn.classList.add("neuroon-btn-v2--success");
                setTimeout(function() {
                    copyBtn.innerHTML = originalHtml;
                    copyBtn.classList.remove("neuroon-btn-v2--success");
                }, 2000);
            }
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(reportText).then(showCopied).catch(function() {
                    var textarea = document.createElement("textarea");
                    textarea.value = reportText;
                    textarea.style.cssText = "position:fixed;opacity:0";
                    document.body.appendChild(textarea);
                    textarea.select();
                    document.execCommand("copy");
                    document.body.removeChild(textarea);
                    showCopied();
                });
            } else {
                var textarea = document.createElement("textarea");
                textarea.value = reportText;
                textarea.style.cssText = "position:fixed;opacity:0";
                document.body.appendChild(textarea);
                textarea.select();
                document.execCommand("copy");
                document.body.removeChild(textarea);
                showCopied();
            }
        });
    }

    // Download Report
    var dlBtn = document.getElementById("neuroon-download-report");
    if (dlBtn) {
        dlBtn.addEventListener("click", function() {
            var blob = new Blob([reportText], { type: "text/plain" });
            var url = URL.createObjectURL(blob);
            var a = document.createElement("a");
            a.href = url;
            a.download = "neuroon-diagnostic-report-" + new Date().toISOString().slice(0, 10) + ".txt";
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            URL.revokeObjectURL(url);
        });
    }

    var auditBtn = document.getElementById("neuroon-remote-audit-now");
    if (auditBtn) {
        auditBtn.addEventListener("click", function() {
            auditBtn.disabled = true;
            var feedback = document.getElementById("neuroon-remote-audit-feedback");
            var xhr = new XMLHttpRequest();
            xhr.open("POST", ajaxurl);
            xhr.setRequestHeader("Content-Type", "application/x-www-form-urlencoded");
            xhr.onload = function() {
                var ok = xhr.status >= 200 && xhr.status < 300;
                var data = null;
                try { data = JSON.parse(xhr.responseText); } catch (e) { ok = false; }
                if (ok && data && data.success) {
                    if (feedback) { feedback.textContent = data.data.message; }
                } else {
                    auditBtn.disabled = false;
                    if (window.NeuroonToast) { NeuroonToast.error("' . esc_js(__('Could not schedule the remote index audit', 'neuroon-search')) . '"); }
                }
            };
            xhr.onerror = function() {
                auditBtn.disabled = false;
                if (window.NeuroonToast) { NeuroonToast.error("' . esc_js(__('Could not schedule the remote index audit', 'neuroon-search')) . '"); }
            };
            xhr.send("action=neuroon_remote_audit_now&_wpnonce=' . esc_js(wp_create_nonce('neuroon_remote_audit_now')) . '");
        });
    }

    // Debug Mode Toggle
    var debugToggle = document.getElementById("neuroon-debug-toggle");
    if (debugToggle) {
        debugToggle.addEventListener("change", function() {
            var toggle = this;
            var enabled = toggle.checked;
            var label = document.getElementById("neuroon-debug-label");
            try {
                var xhr = new XMLHttpRequest();
                xhr.open("POST", ajaxurl);
                xhr.setRequestHeader("Content-Type", "application/x-www-form-urlencoded");
                xhr.onload = function() {
                    if (xhr.status < 200 || xhr.status >= 300) {
                        toggle.checked = !enabled;
                        label.textContent = !enabled ? "' . esc_js(__('Enabled', 'neuroon-search')) . '" : "' . esc_js(__('Disabled', 'neuroon-search')) . '";
                        if (window.NeuroonToast) { NeuroonToast.error("' . esc_js(__('Failed to toggle debug mode', 'neuroon-search')) . '"); }
                    }
                };
                xhr.onerror = function() {
                    toggle.checked = !enabled;
                    label.textContent = !enabled ? "' . esc_js(__('Enabled', 'neuroon-search')) . '" : "' . esc_js(__('Disabled', 'neuroon-search')) . '";
                    if (window.NeuroonToast) { NeuroonToast.error("' . esc_js(__('Failed to toggle debug mode', 'neuroon-search')) . '"); }
                };
                xhr.send("action=neuroon_toggle_debug&enabled=" + (enabled ? "1" : "0") + "&_wpnonce=' . esc_js(wp_create_nonce('neuroon_toggle_debug')) . '");
                label.textContent = enabled ? "' . esc_js(__('Enabled', 'neuroon-search')) . '" : "' . esc_js(__('Disabled', 'neuroon-search')) . '";
            } catch (e) {
                toggle.checked = !enabled;
                label.textContent = !enabled ? "' . esc_js(__('Enabled', 'neuroon-search')) . '" : "' . esc_js(__('Disabled', 'neuroon-search')) . '";
                if (window.NeuroonToast) { NeuroonToast.error("' . esc_js(__('Failed to toggle debug mode', 'neuroon-search')) . '"); }
            }
        });
    }
})();
';
wp_add_inline_script('neuroon-common', $neuroon_status_js);
?>
