<?php

/**
 * Shared plugin runtime context helpers.
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('FLUENTOR_PLUGIN_MODE')) {
    define('FLUENTOR_PLUGIN_MODE', 'fluentor');
}

/**
 * Durable "setup completed" marker option name.
 *
 * Set when the setup wizard is finished/skipped or the Multilingual settings
 * are saved, and deliberately NEVER deleted on uninstall. It lets a later
 * Free → Pro upgrade (which re-seeds a wiped configuration) know the site was
 * already set up, so the wizard is never forced on the user twice.
 */
if (!defined('FLUENTOR_SETUP_WIZARD_COMPLETED_OPTION')) {
    define('FLUENTOR_SETUP_WIZARD_COMPLETED_OPTION', 'fluentor_setup_wizard_completed');
}

/**
 * Default Fluentor Pro landing/upgrade URL for the free build's upsell
 * surfaces (dashboard card + "Upgrade to Pro" menu item). Per-site override:
 * define FLUENTOR_PRO_UPGRADE_URL or hook the 'fluentor_pro_upgrade_url'
 * filter (returning '' hides the upsell).
 */
if (!defined('FLUENTOR_PRO_UPGRADE_URL_DEFAULT')) {
    define('FLUENTOR_PRO_UPGRADE_URL_DEFAULT', 'https://fluentor.thebrandplace.com/pricing/');
}

/**
 * Return the current plugin mode.
 *
 * @return string
 */
function fluentor_get_plugin_mode()
{
    return sanitize_key((string) FLUENTOR_PLUGIN_MODE);
}

/**
 * Return whether the current bootstrap is Amendor.
 *
 * NOTE: the Amendor/Fluentor runtime-mode switching concept is vestigial. This
 * helper is hard-coded to false and kept only so legacy callers keep resolving;
 * it is not an active integration point and should not be treated as one.
 *
 * @return bool
 */
function fluentor_is_amendor_plugin()
{
    return false;
}

/**
 * Return whether the current bootstrap is Fluentor.
 *
 * @return bool
 */
function fluentor_is_fluentor_plugin()
{
    return fluentor_get_plugin_mode() === 'fluentor';
}

/**
 * Return the current plugin display name.
 *
 * @return string
 */
function fluentor_get_plugin_display_name()
{
    return __('Fluentor', 'fluentor');
}

/**
 * Return the parent admin slug for the active plugin.
 *
 * @return string
 */
function fluentor_get_admin_parent_slug()
{
    return 'fluentor';
}

/**
 * Return the translation page slug for the active plugin.
 *
 * @return string
 */
function fluentor_get_translation_page_slug()
{
    return 'fluentor-ai-translation';
}

/**
 * Return the Fluentor dashboard page slug.
 *
 * @return string
 */
function fluentor_get_dashboard_page_slug()
{
    return 'fluentor';
}

/**
 * Return the multilingual settings page slug.
 *
 * @return string
 */
function fluentor_get_multilingual_settings_page_slug()
{
    return 'fluentor-multilingual-settings';
}

/**
 * Return the Polylang bridge page slug.
 *
 * @return string
 */
function fluentor_get_polylang_bridge_page_slug()
{
    return 'fluentor-polylang-bridge';
}

/**
 * Return the Fluentor backup meta key.
 *
 * @return string
 */
function fluentor_get_backup_meta_key()
{
    return '_fluentor_backups';
}

/**
 * Return the Fluentor history table name.
 *
 * @return string
 */
function fluentor_get_history_table_name()
{
    global $wpdb;

    return $wpdb->prefix . 'fluentor_history';
}

/**
 * Return the Fluentor debug log table name.
 *
 * @return string
 */
function fluentor_get_debug_log_table_name()
{
    global $wpdb;

    return $wpdb->prefix . 'fluentor_debug_log';
}

/**
 * Return the Fluentor translation jobs table name.
 *
 * @return string
 */
function fluentor_get_translation_jobs_table_name()
{
    global $wpdb;

    return $wpdb->prefix . 'fluentor_translation_jobs';
}

/**
 * Return the Fluentor translation backups table name.
 *
 * @return string
 */
function fluentor_get_translation_backups_table_name()
{
    global $wpdb;

    return $wpdb->prefix . 'fluentor_translation_backups';
}
