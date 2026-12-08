<?php
/**
 * Freemius SDK bridge — WordPress.org build.
 *
 * The WordPress.org build of Fluentor intentionally ships with NO Freemius
 * SDK: there is no opt-in, no license check and no data collection. This file
 * keeps the shared fluentor_freemius_*() interface that Pro builds satisfy
 * with the live SDK, so the rest of the plugin never needs to know which
 * build it runs in. Every wrapper below returns the "no SDK present" default.
 *
 * This stub is generated on every release by tools/de-freemius.php — do not
 * edit by hand.
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The SDK is never present in this build.
 *
 * @return bool
 */
function fluentor_freemius_active()
{
    return false;
}

/**
 * Always treated as "not paying" so the Pro upsell is shown.
 *
 * @return bool
 */
function fluentor_freemius_is_not_paying()
{
    return true;
}

/**
 * Resolve the "View Fluentor Pro" / "Upgrade to Pro" URL from the
 * FLUENTOR_PRO_UPGRADE_URL constant, then the 'fluentor_pro_upgrade_url'
 * filter, which defaults to the Fluentor Pro site
 * (FLUENTOR_PRO_UPGRADE_URL_DEFAULT). Filtering to '' hides the upsell.
 * Define FLUENTOR_PRO_UPGRADE_URL (e.g. in wp-config.php) or hook the filter
 * to point free users at a different destination.
 *
 * @return string
 */
function fluentor_freemius_upgrade_url()
{
    if (defined('FLUENTOR_PRO_UPGRADE_URL') && FLUENTOR_PRO_UPGRADE_URL) {
        return (string) FLUENTOR_PRO_UPGRADE_URL;
    }

    $fluentor_default_url = defined('FLUENTOR_PRO_UPGRADE_URL_DEFAULT') ? FLUENTOR_PRO_UPGRADE_URL_DEFAULT : 'https://fluentor.thebrandplace.com/pricing/';

    return (string) apply_filters('fluentor_pro_upgrade_url', $fluentor_default_url);
}

/**
 * No SDK, so there is never an opt-in / consent flow to yield to.
 *
 * @return bool
 */
function fluentor_freemius_is_activation_mode()
{
    return false;
}

/**
 * No SDK, so there is never a pending activation.
 *
 * @return bool
 */
function fluentor_freemius_is_pending_activation()
{
    return false;
}

/**
 * No SDK, so there is no activation screen to link to.
 *
 * @return string
 */
function fluentor_freemius_activation_url()
{
    return '';
}

/**
 * No SDK, so there is no license to read. The feedback panel is a
 * Pro-build-only surface; this default keeps the shared interface intact.
 *
 * @return string
 */
function fluentor_freemius_license_key()
{
    return '';
}

/**
 * No SDK, so there is no license status to report.
 *
 * @return array{status:string,expiration:string,is_paying:bool}
 */
function fluentor_freemius_license_status()
{
    return [
        'status'     => 'none',
        'expiration' => '',
        'is_paying'  => false,
    ];
}

/**
 * Register the plugin-uninstall cleanup with WordPress core, so deleting the
 * plugin from wp-admin still wipes Fluentor data. FLUENTOR_PLUGIN_FILE is
 * defined by the main plugin file before includes/ are required.
 *
 * @return void
 */
function fluentor_freemius_register_uninstall()
{
    register_uninstall_hook(FLUENTOR_PLUGIN_FILE, 'fluentor_uninstall_cleanup');
}
