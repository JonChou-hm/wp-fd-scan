<?php
/**
 * Admin Page Wrapper with Tab Navigation
 *
 * WordPress-native design using standard WP admin classes.
 *
 * @package Neuroon_Search
 * @version 3.0.0
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Format seconds into human-readable duration (e.g., "2 days, 3 hours")
 *
 * @param int $seconds Number of seconds to format.
 * @return string Formatted duration string.
 */
function neuroon_format_duration($seconds)
{
    $seconds = absint($seconds);

    if ($seconds < 60) {
        /* translators: %d: number of seconds */
        return sprintf(_n('%d second', '%d seconds', $seconds, 'neuroon-search'), $seconds);
    }

    $minutes = floor($seconds / 60);
    if ($minutes < 60) {
        /* translators: %d: number of minutes */
        return sprintf(_n('%d minute', '%d minutes', $minutes, 'neuroon-search'), $minutes);
    }

    $hours = floor($minutes / 60);
    if ($hours < 24) {
        $remaining_minutes = $minutes % 60;
        if ($remaining_minutes > 0) {
            return sprintf(
                /* translators: %1$d: hours, %2$d: minutes */
                __('%1$d h, %2$d min', 'neuroon-search'),
                $hours,
                $remaining_minutes
            );
        }
        /* translators: %d: number of hours */
        return sprintf(_n('%d hour', '%d hours', $hours, 'neuroon-search'), $hours);
    }

    $days = floor($hours / 24);
    $remaining_hours = $hours % 24;

    if ($remaining_hours > 0) {
        return sprintf(
            /* translators: %1$d: days, %2$d: hours */
            __('%1$d days, %2$d h', 'neuroon-search'),
            $days,
            $remaining_hours
        );
    }

    /* translators: %d: number of days */
    return sprintf(_n('%d day', '%d days', $days, 'neuroon-search'), $days);
}

/**
 * Render admin notices with V2 Neuroon styles
 * Replaces WordPress settings_errors() with custom V2 styled output
 *
 * @param string $setting Optional. Settings group name.
 */
function neuroon_render_notices_v2($setting = 'neuroon_messages')
{
    global $wp_settings_errors;

    // Get settings errors
    if (empty($wp_settings_errors)) {
        // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- intentional: prime WP's settings_errors global from get_settings_errors() so the standard WP admin flow works with our custom renderer.
        $wp_settings_errors = get_settings_errors($setting);
    }

    if (empty($wp_settings_errors)) {
        return;
    }

    // Map WordPress notice types to V2 types
    $type_map = array(
        'error' => 'error',
        'success' => 'success',
        'warning' => 'warning',
        'info' => 'info',
        'updated' => 'success', // WordPress legacy type
    );

    // Icon map for each type (Lucide icon names)
    $icon_map = array(
        'error' => 'alert-triangle',
        'success' => 'check-circle',
        'warning' => 'alert-circle',
        'info' => 'info',
    );

    foreach ($wp_settings_errors as $error) {
        $type = isset($type_map[$error['type']]) ? $type_map[$error['type']] : 'info';
        $icon = isset($icon_map[$type]) ? $icon_map[$type] : 'info';
        $role = ($type === 'error') ? 'alert' : 'status';
        ?>
        <div class="notice notice-<?php echo esc_attr($type === 'info' ? 'info' : $type); ?> is-dismissible neuroon-notice-v2 neuroon-notice-v2--<?php echo esc_attr($type); ?>" role="<?php echo esc_attr($role); ?>">
            <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon($icon) ); ?>
            <div class="neuroon-notice-v2-content">
                <p><?php echo wp_kses_post($error['message']); ?></p>
            </div>
        </div>
        <?php
    }

    // Clear the errors so they don't show again
    // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- intentional: WP's settings_errors() also clears this global after rendering; our renderer must do the same to avoid duplicate notices.
    $wp_settings_errors = array();
}

$neuroon_verified = get_option('neuroon_verified', false);

// Default tab: 'sync' if verified, 'config' if not
$neuroon_default_tab = $neuroon_verified ? 'sync' : 'config';
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation
$neuroon_current_tab = isset($_GET['tab']) ? sanitize_text_field(wp_unslash($_GET['tab'])) : $neuroon_default_tab;

// Map legacy tab names to new ones for backward compatibility
$neuroon_tab_map = array(
    'products' => 'sync',
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation
    'product-sync' => 'sync',
    'settings' => 'config'
);

if (isset($neuroon_tab_map[$neuroon_current_tab])) {
    $neuroon_current_tab = $neuroon_tab_map[$neuroon_current_tab];
}

if (!in_array($neuroon_current_tab, array('sync', 'config', 'widget', 'status'), true)) {
    $neuroon_current_tab = $neuroon_default_tab;
}

if (!$neuroon_verified && 'config' !== $neuroon_current_tab) {
    $neuroon_current_tab = 'config';
}
?>

<div class="wrap neuroon-screen">
    <!-- Skip Link for Keyboard Navigation (WCAG 2.4.1) -->
    <a href="#neuroon-main-content"
        class="screen-reader-shortcut"><?php esc_html_e('Skip to main content', 'neuroon-search'); ?></a>

    <div class="neuroon-header-v2">
        <svg width="32" height="32" viewBox="0 0 32 32" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">
            <circle cx="16" cy="16" r="14" fill="#35e7ec" />
            <path d="M10 16L14 20L22 12" stroke="#142843" stroke-width="2.5" stroke-linecap="round"
                stroke-linejoin="round" />
        </svg>
        <div class="neuroon-header-text">
            <h1 class="neuroon-title"><?php esc_html_e('Neuroon Search', 'neuroon-search'); ?></h1>
            <p class="neuroon-subtitle">
                <?php esc_html_e('AI search for your store', 'neuroon-search'); ?>
            </p>
        </div>
    </div>
    <hr class="wp-header-end">

    <!-- Tabs V2 - Clean with bottom border -->
    <?php if ($neuroon_verified): ?>
        <nav class="neuroon-tabs-v2" aria-label="<?php esc_attr_e('Plugin sections', 'neuroon-search'); ?>">
            <a href="<?php echo esc_url(add_query_arg(array('page' => 'neuroon-search', 'tab' => 'sync'), admin_url('admin.php'))); ?>"
                class="nav-tab neuroon-tab-v2 <?php echo $neuroon_current_tab === 'sync' ? 'is-active nav-tab-active' : ''; ?>"
                <?php echo $neuroon_current_tab === 'sync' ? 'aria-current="page"' : ''; ?>>
                <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('box') ); ?>
                <?php esc_html_e('Products', 'neuroon-search'); ?>
            </a>
            <a href="<?php echo esc_url(add_query_arg(array('page' => 'neuroon-search', 'tab' => 'config'), admin_url('admin.php'))); ?>"
                class="nav-tab neuroon-tab-v2 <?php echo $neuroon_current_tab === 'config' ? 'is-active nav-tab-active' : ''; ?>"
                <?php echo $neuroon_current_tab === 'config' ? 'aria-current="page"' : ''; ?>>
                <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('settings') ); ?>
                <?php esc_html_e('Settings', 'neuroon-search'); ?>
            </a>
            <a href="<?php echo esc_url(add_query_arg(array('page' => 'neuroon-search', 'tab' => 'widget'), admin_url('admin.php'))); ?>"
                class="nav-tab neuroon-tab-v2 <?php echo $neuroon_current_tab === 'widget' ? 'is-active nav-tab-active' : ''; ?>"
                <?php echo $neuroon_current_tab === 'widget' ? 'aria-current="page"' : ''; ?>>
                <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('search') ); ?>
                <?php esc_html_e('Widget', 'neuroon-search'); ?>
            </a>
            <a href="<?php echo esc_url(add_query_arg(array('page' => 'neuroon-search', 'tab' => 'status'), admin_url('admin.php'))); ?>"
                class="nav-tab neuroon-tab-v2 <?php echo $neuroon_current_tab === 'status' ? 'is-active nav-tab-active' : ''; ?>"
                <?php echo $neuroon_current_tab === 'status' ? 'aria-current="page"' : ''; ?>>
                <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('activity') ); ?>
                <?php esc_html_e('Status', 'neuroon-search'); ?>
            </a>
        </nav>
    <?php endif; ?>


<?php if ( neuroon_connector_present() ) { \Neuroon\Connector\Connector::admin()->render_gem_header( \Neuroon\Connector\Admin\Menu::SEARCH ); } ?>

<?php echo wp_kses(Neuroon_Landing_Card::top_block(), Neuroon_Landing_Card::allowed_html()); ?>

    <!-- Admin Notices V2 -->
    <?php neuroon_render_notices_v2('neuroon_messages'); ?>

    <?php
    $neuroon_reconciliation_notice = get_transient('neuroon_reconciliation_notice');
    if ($neuroon_reconciliation_notice && !empty($neuroon_reconciliation_notice['count'])) {
        $neuroon_recon_count = intval($neuroon_reconciliation_notice['count']);
        ?>
        <div class="neuroon-notice-v2 neuroon-notice-v2--info">
            <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('refresh-cw') ); ?>
            <div class="neuroon-notice-v2-content">
                <p>
                    <strong><?php esc_html_e('Neuroon Search:', 'neuroon-search'); ?></strong>
                    <?php
                    printf(
                        /* translators: placeholder */
                        esc_html(_n(
                            '%d product was modified while the plugin was inactive and has been queued for re-sync.',
                            '%d products were modified while the plugin was inactive and have been queued for re-sync.',
                            intval($neuroon_recon_count),
                            'neuroon-search'
                        )),
                        intval($neuroon_recon_count)
                    );
                    ?>
                </p>
            </div>
        </div>
        <?php
        delete_transient('neuroon_reconciliation_notice');
    }
    ?>

    <?php
    // Show orphan detection status if pending (v3.8.0)
    if ($neuroon_verified && class_exists('Neuroon_Auto_Sync_Manager')) {
        $neuroon_detection_status = Neuroon_Auto_Sync_Manager::get_detection_status();

        if ($neuroon_detection_status['pending']) {
            // Check timeout FIRST - if exceeded, cleanup and show warning instead of spinner
            if ($neuroon_detection_status['timeout_exceeded']) {
                // Auto-cleanup stale pending state
                delete_option('neuroon_orphan_detection_pending');
                ?>
                <div class="notice notice-warning is-dismissible neuroon-notice-v2 neuroon-notice-v2--warning neuroon-notice-v2--dismissible" id="neuroon-detection-timeout-notice">
                    <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('alert-triangle') ); ?>
                    <div class="neuroon-notice-v2-content">
                        <p>
                            <?php esc_html_e('Product detection has timed out. The background task may have failed. You can continue using the plugin normally.', 'neuroon-search'); ?>
                        </p>
                    </div>
                    <button type="button" class="neuroon-notice-dismiss neuroon-js-dismiss-parent"
                        aria-label="<?php esc_attr_e('Dismiss notification', 'neuroon-search'); ?>">
                        <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('x', 'neuroon-icon-sm') ); ?>
                    </button>
                </div>
                <?php
            } else {
                $neuroon_elapsed = time() - $neuroon_detection_status['started_at'];
                ?>
                <div class="neuroon-detection-banner-v2" id="neuroon-detection-notice" role="status" aria-live="polite">
                    <div class="neuroon-detection-spinner" aria-hidden="true"></div>
                    <span class="neuroon-detection-text">
                        <?php esc_html_e('Detecting products in background...', 'neuroon-search'); ?>
                    </span>
                    <span class="neuroon-detection-time">
                        <?php echo esc_html(neuroon_format_duration($neuroon_elapsed)); ?>
                    </span>
                    <button type="button" class="neuroon-btn-v2 neuroon-btn-v2--secondary neuroon-js-reload">
                        <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('refresh-cw') ); ?>
                        <?php esc_html_e('Refresh', 'neuroon-search'); ?>
                    </button>
                </div>
                <?php
            }
        } elseif ($neuroon_detection_status['result'] && $neuroon_detection_status['result']['status'] === 'completed') {
            $neuroon_result = $neuroon_detection_status['result'];
            if (isset($neuroon_result['total']) && $neuroon_result['total'] > 0) {
                ?>
                <div class="neuroon-notice-v2 neuroon-notice-v2--success" id="neuroon-detection-result-notice">
                    <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('check-circle') ); ?>
                    <div class="neuroon-notice-v2-content">
                        <p>
                            <strong><?php /* translators: %d: number of products found */ printf(esc_html__('Detection completed: %d products found', 'neuroon-search'), absint($neuroon_result['total'])); ?></strong>
                            <span class="neuroon-text-muted neuroon-ml-md">
                                <?php
                                /* translators: text containing placeholders */
                                $neuroon_parts = array();
                                if (isset($neuroon_result['in_both']) && $neuroon_result['in_both'] > 0) {
                                    /* translators: placeholder */
                                    $neuroon_parts[] = sprintf(esc_html__('%d to reconnect', 'neuroon-search'), intval($neuroon_result['in_both']));
                                }
                                if (isset($neuroon_result['only_neuroon']) && $neuroon_result['only_neuroon'] > 0) {
                                    /* translators: placeholder */
                                    $neuroon_parts[] = sprintf(esc_html__('%d only in Neuroon', 'neuroon-search'), intval($neuroon_result['only_neuroon']));
                                }
                                if (isset($neuroon_result['only_wc']) && $neuroon_result['only_wc'] > 0) {
                                    /* translators: placeholder */
                                    $neuroon_parts[] = sprintf(esc_html__('%d only in WooCommerce', 'neuroon-search'), intval($neuroon_result['only_wc']));
                                }
                                echo esc_html(implode(' · ', $neuroon_parts));
                                ?>
                            </span>
                        </p>
                    </div>
                </div>
                <?php
                wp_add_inline_script('neuroon-common', '
                    (function ($) {
                        $(document).ready(function () {
                            $("#neuroon-detection-result-notice").on("click", ".notice-dismiss", function () {
                                $.ajax({
                                    url: ajaxurl,
                                    type: "POST",
                                    data: {
                                        action: "neuroon_dismiss_detection_notice",
                                        nonce: "' . esc_js(wp_create_nonce('neuroon_sync_nonce')) . '"
                                    }
                                });
                            });
                        });
                    })(jQuery);
                ');
                ?>
                <?php
            }
        }
    }
    ?>

    <?php
    // --- Status subtab navigation ---
    if ($neuroon_verified && $neuroon_current_tab === 'status') :
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation
        $neuroon_status_subtab = isset($_GET['status_tab']) ? sanitize_key(wp_unslash($_GET['status_tab'])) : 'diagnostics';
        if (!in_array($neuroon_status_subtab, array('diagnostics', 'analytics', 'activity'), true)) {
            $neuroon_status_subtab = 'diagnostics';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation
        }
        $neuroon_subtab_base = add_query_arg(array('page' => 'neuroon-search', 'tab' => 'status'), admin_url('admin.php'));
    ?>
        <div class="neuroon-subtab-container neuroon-mb-lg">
        <nav class="neuroon-subtabs-v2" aria-label="<?php esc_attr_e('Status sections', 'neuroon-search'); ?>">
            <a href="<?php echo esc_url(add_query_arg('status_tab', 'diagnostics', $neuroon_subtab_base)); ?>"
                class="neuroon-subtab-v2 <?php echo $neuroon_status_subtab === 'diagnostics' ? 'is-active' : ''; ?>"
                <?php if ($neuroon_status_subtab === 'diagnostics') echo 'aria-current="page"'; ?>>
                <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('activity') ); ?>
                <?php esc_html_e('Diagnostics', 'neuroon-search'); ?>
            </a>
            <a href="<?php echo esc_url(add_query_arg('status_tab', 'analytics', $neuroon_subtab_base)); ?>"
                class="neuroon-subtab-v2 <?php echo $neuroon_status_subtab === 'analytics' ? 'is-active' : ''; ?>"
                <?php if ($neuroon_status_subtab === 'analytics') echo 'aria-current="page"'; ?>>
                <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('bar-chart-2') ); ?>
                <?php esc_html_e('Analytics', 'neuroon-search'); ?>
            </a>
            <a href="<?php echo esc_url(add_query_arg('status_tab', 'activity', $neuroon_subtab_base)); ?>"
                class="neuroon-subtab-v2 <?php echo $neuroon_status_subtab === 'activity' ? 'is-active' : ''; ?>"
                <?php if ($neuroon_status_subtab === 'activity') echo 'aria-current="page"'; ?>>
                <?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('file-text') ); ?>
                <?php esc_html_e('Activity Log', 'neuroon-search'); ?>
            </a>
        </nav>
        </div>
    <?php endif; ?>

    <!-- Main Content -->
    <main id="neuroon-main-content" class="neuroon-content neuroon-mt-lg" tabindex="-1">
        <?php
        if ($neuroon_current_tab === 'sync') {
            // Synchronization - Product sync page
            include NEUROON_PLUGIN_DIR . 'includes/product-sync-page.php';
        } elseif ($neuroon_current_tab === 'config') {
            // Configuration - Domain verification and API key setup
            $neuroon_api_key = neuroon_get_api_key();
            $neuroon_verification_code = get_option('neuroon_verification_code', '');
            $neuroon_shop_id = get_option('neuroon_shop_id', '');
            $neuroon_verified = get_option('neuroon_verified', false);
            include NEUROON_PLUGIN_DIR . 'includes/admin-page.php';
        } elseif ($neuroon_current_tab === 'widget') {
            // Widget - Search widget configuration
            include NEUROON_PLUGIN_DIR . 'includes/widget-page.php';
        } elseif ($neuroon_current_tab === 'status') {
            // Status - Diagnostics and troubleshooting
            include NEUROON_PLUGIN_DIR . 'includes/status-page.php';
            if ( neuroon_connector_present() ) {
                \Neuroon\Connector\Connector::admin()->render_gem_sections( \Neuroon\Connector\Admin\Menu::SEARCH );
            }
        }
        ?>
    </main>

    <?php if (Neuroon_Verification::should_show_wizard()) : ?>
        <?php include NEUROON_PLUGIN_DIR . 'includes/wizard-page.php'; ?>
    <?php endif; ?>
</div>