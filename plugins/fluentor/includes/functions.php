<?php

/**
 * General Helper Functions
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

if (!defined('FLUENTOR_DEFAULT_MAX_BACKUPS')) {
    define('FLUENTOR_DEFAULT_MAX_BACKUPS', 5);
}

if (!defined('FLUENTOR_DEFAULT_DEBUG_LOG_RETENTION')) {
    define('FLUENTOR_DEFAULT_DEBUG_LOG_RETENTION', 5000);
}

if (!defined('FLUENTOR_DEFAULT_HISTORY_LOG_RETENTION')) {
    define('FLUENTOR_DEFAULT_HISTORY_LOG_RETENTION', 5000);
}

// Sub-modules loaded in dependency order:
require_once __DIR__ . '/functions/settings.php';
require_once __DIR__ . '/functions/backup.php';
require_once __DIR__ . '/functions/logging.php';

/**
 * Render a persistent Fluentor Pro upsell card for non-paying installs.
 *
 * Modeled on the "Get Pro" cards other wp.org plugins ship (e.g. Admin and Site
 * Enhancements): a small, always-visible informational card with a single link
 * to the paid product. It never gates or disables free functionality (wp.org
 * guideline compliance) and is only shown when an upgrade URL is configured.
 *
 * The card links to the Fluentor Pro pricing page by default
 * (https://fluentor.thebrandplace.com/pricing/). Sites can point it elsewhere with the
 * FLUENTOR_PRO_UPGRADE_URL constant or the 'fluentor_pro_upgrade_url' filter
 * (returning '' hides the card). Paid installs never see it. The dashboard
 * card is dismissible per admin (the compact sidebar card is not).
 *
 * @param string $context 'dashboard' | 'sidebar' — controls the copy density.
 * @return void
 */
function fluentor_render_pro_upsell_card($context = 'dashboard')
{
    if (!function_exists('fluentor_freemius_is_not_paying') || !fluentor_freemius_is_not_paying()) {
        return;
    }

    $fluentor_upgrade_url = fluentor_freemius_upgrade_url();
    $fluentor_compact = $context === 'sidebar';

    // The big dashboard card is dismissible per admin; once dismissed it stops
    // rendering (the compact sidebar card is unaffected). Dismissal is handled
    // by fluentor_handle_pro_upsell_dismiss().
    if (!$fluentor_compact && current_user_can('manage_options') && get_user_meta(get_current_user_id(), 'fluentor_pro_upsell_dismissed', true)) {
        return;
    }

    // No URL configured yet — admin-only note so the card's absence is not a
    // mystery (also surfaced while the site admin sets the product up).
    if ($fluentor_upgrade_url === '') {
        if (current_user_can('manage_options')) {
            echo '<div class="fluentor-pro-upsell-note"><p>' . esc_html__('The Fluentor Pro upsell is hidden because no upgrade URL is configured. Return a URL from the fluentor_pro_upgrade_url filter, or define FLUENTOR_PRO_UPGRADE_URL.', 'fluentor') . '</p></div>';
        }
        return;
    }

    $fluentor_card_class = $fluentor_compact ? 'fluentor-pro-upsell-card is-compact' : 'fluentor-pro-upsell-card';
    echo '<div class="' . esc_attr($fluentor_card_class) . '">';
    if (!$fluentor_compact) {
        $fluentor_dismiss_url = wp_nonce_url(add_query_arg('fluentor_dismiss_pro_upsell', '1', admin_url('admin.php')), 'fluentor_dismiss_pro_upsell');
        echo '<a class="fluentor-pro-upsell-dismiss" href="' . esc_url($fluentor_dismiss_url) . '" title="' . esc_attr__('Dismiss', 'fluentor') . '" aria-label="' . esc_attr__('Dismiss the Fluentor Pro card', 'fluentor') . '">&times;</a>';
    }
    echo '<h3>' . esc_html__('Fluentor Pro', 'fluentor') . '</h3>';
    if ($fluentor_compact) {
        echo '<p>' . esc_html__('Every AI provider, batch translation with diff previews, custom domains, PO auto-translate and more.', 'fluentor') . '</p>';
    } else {
        echo '<p>' . esc_html__('Fluentor Pro adds:', 'fluentor') . '</p>';
        echo '<ul>';
        echo '<li>' . esc_html__('Every AI provider — OpenAI, Claude, Gemini and 11 more', 'fluentor') . '</li>';
        echo '<li>' . esc_html__('Batch translation with before/after diff previews', 'fluentor') . '</li>';
        echo '<li>' . esc_html__('Custom domains per language', 'fluentor') . '</li>';
        echo '<li>' . esc_html__('PO auto-translate and ACF options-page translation', 'fluentor') . '</li>';
        echo '</ul>';
    }
    echo '<p><a class="button button-primary" href="' . esc_url($fluentor_upgrade_url) . '" target="_blank" rel="noopener">' . esc_html__('View Fluentor Pro', 'fluentor') . '</a></p>';
    echo '</div>';
}

/**
 * Persist dismissal of the dashboard Fluentor Pro card for the current admin.
 *
 * The card is rendered by fluentor_render_pro_upsell_card('dashboard'); its
 * dismiss link points back here with a nonce. Only the big dashboard card is
 * dismissible — the compact Translation Files sidebar card is not.
 *
 * @return void
 */
function fluentor_handle_pro_upsell_dismiss()
{
    if (!current_user_can('manage_options') || !isset($_GET['fluentor_dismiss_pro_upsell'])) {
        return;
    }

    check_admin_referer('fluentor_dismiss_pro_upsell');

    update_user_meta(get_current_user_id(), 'fluentor_pro_upsell_dismissed', 1);

    $fluentor_redirect = wp_get_referer() ? wp_get_referer() : admin_url('admin.php?page=fluentor');
    wp_safe_redirect(remove_query_arg(['fluentor_dismiss_pro_upsell', '_wpnonce'], $fluentor_redirect));
    exit;
}
add_action('admin_init', 'fluentor_handle_pro_upsell_dismiss');
