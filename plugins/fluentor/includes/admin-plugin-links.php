<?php

/**
 * Plugins screen links for the plugin row.
 *
 * Adds the Settings and Get Pro action links next to Deactivate, and the
 * Support, Reviews and TheBrandPlace links to the row meta line under the
 * plugin name. This file only uses the fluentor_freemius_* bridge wrappers, so the
 * same code works in the WordPress.org free build (no SDK present) and in the
 * premium build (SDK present).
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Return the vendor URL shown in the plugin row meta.
 *
 * The plugin's own site is already linked by WordPress itself as "Visit plugin
 * site" (it renders the Plugin URI header), so the row meta carries only the
 * company credit instead of repeating that link.
 *
 * @return string
 */
function fluentor_get_plugin_vendor_url()
{
    return (string) apply_filters('fluentor_plugin_vendor_url', 'https://thebrandplace.com/');
}

/**
 * Return the WordPress.org support forum URL for the plugin.
 *
 * @return string
 */
function fluentor_get_plugin_support_url()
{
    return (string) apply_filters('fluentor_plugin_support_url', 'https://wordpress.org/support/plugin/fluentor/');
}

/**
 * Return the WordPress.org review URL for the plugin.
 *
 * @return string
 */
function fluentor_get_plugin_review_url()
{
    return (string) apply_filters('fluentor_plugin_review_url', 'https://wordpress.org/support/plugin/fluentor/reviews/');
}

/**
 * Build one external row link.
 *
 * @param string $url   Link URL.
 * @param string $label Link label.
 * @return string
 */
function fluentor_get_plugin_external_link_html($url, $label)
{
    $url = (string) $url;
    if ($url === '') {
        return '';
    }

    return '<a href="' . esc_url($url) . '" target="_blank" rel="noopener noreferrer">' . esc_html($label) . '</a>';
}

/**
 * Add the Settings and Get Pro action links to the plugin's row.
 *
 * The premium build's SDK already appends its own upgrade link, so the manual
 * Get Pro link is only added when no SDK is present (one upgrade link per
 * build).
 *
 * @param string[] $links Existing action links.
 * @return string[]
 */
function fluentor_filter_plugin_action_links($links)
{
    if (!is_array($links)) {
        return $links;
    }

    $settings_page_slug = function_exists('fluentor_get_multilingual_settings_page_slug')
        ? fluentor_get_multilingual_settings_page_slug()
        : 'fluentor-multilingual-settings';

    array_unshift($links, '<a href="' . esc_url(admin_url('admin.php?page=' . $settings_page_slug)) . '">' . esc_html__('Settings', 'fluentor') . '</a>');

    if (function_exists('fluentor_freemius_active') && !fluentor_freemius_active()) {
        $upgrade_url = function_exists('fluentor_freemius_upgrade_url') ? fluentor_freemius_upgrade_url() : '';
        $upgrade_link = fluentor_get_plugin_external_link_html($upgrade_url, __('Get Pro', 'fluentor'));
        if ($upgrade_link !== '') {
            $links[] = $upgrade_link;
        }
    }

    return $links;
}

/**
 * Add the Support, Reviews and vendor links to the plugin's row meta line.
 *
 * The plugin site is deliberately not added here: WordPress already renders
 * "Visit plugin site" from the Plugin URI header, so adding our own Website
 * link showed the same URL twice in the row.
 *
 * @param string[] $links Existing row meta links.
 * @param string   $file  Plugin file the row belongs to.
 * @return string[]
 */
function fluentor_filter_plugin_row_meta($links, $file)
{
    if (!is_array($links) || !defined('FLUENTOR_PLUGIN_FILE') || $file !== plugin_basename(FLUENTOR_PLUGIN_FILE)) {
        return $links;
    }

    $row_links = [
        fluentor_get_plugin_external_link_html(fluentor_get_plugin_support_url(), __('Support', 'fluentor')),
        fluentor_get_plugin_external_link_html(fluentor_get_plugin_review_url(), __('Reviews', 'fluentor')),
        // Brand names are not translatable, so this label is intentionally not wrapped in a gettext call.
        fluentor_get_plugin_external_link_html(fluentor_get_plugin_vendor_url(), 'TheBrandPlace'),
    ];

    foreach ($row_links as $row_link) {
        if ($row_link !== '') {
            $links[] = $row_link;
        }
    }

    return $links;
}

add_filter('plugin_action_links_' . plugin_basename(FLUENTOR_PLUGIN_FILE), 'fluentor_filter_plugin_action_links');
add_filter('network_admin_plugin_action_links_' . plugin_basename(FLUENTOR_PLUGIN_FILE), 'fluentor_filter_plugin_action_links');
add_filter('plugin_row_meta', 'fluentor_filter_plugin_row_meta', 10, 2);
