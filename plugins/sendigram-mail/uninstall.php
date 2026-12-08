<?php
/**
 * Uninstall entry point for the Sendigram Mail plugin (invoked by WordPress on deletion).
 *
 * @package SendigramMail
 */

declare(strict_types=1);

// This can only run while WordPress is uninstalling the plugin.
// The user capability (delete_plugins) is verified by WordPress core before this
// procedure runs, so re-checking here is unnecessary and would break
// non-interactive uninstalls (WP-CLI/cron), leaving orphaned data.
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

require_once __DIR__ . '/src/Autoloader.php';
(new SendigramMail\Autoloader(__DIR__ . '/src'))->register();

SendigramMail\Lifecycle\Uninstaller::uninstall();
