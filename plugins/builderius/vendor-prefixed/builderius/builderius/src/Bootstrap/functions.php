<?php

/**
 * The global functions the separate free plugin declared in its main file, kept for code
 * outside Builderius that calls them or tests for them. Each package that once was a
 * plugin of its own declares its own (its `src/functions.php`, loaded by Composer).
 *
 * Loaded by Application::boot(), which only the one Builderius plugin allowed to run on a
 * request reaches (see guard.php), so each is declared once.
 */

use Builderius\Bootstrap\Application;

if (!function_exists('builderius_get_version')) {
    function builderius_get_version(): string
    {
        return Application::getVersion();
    }

    function builderius_check_requirements(): bool
    {
        return Application::meetsRequirements(Application::getPluginFile());
    }

    function builderius_clear_cache(): void
    {
        Application::clearCache();
    }

    function builderius_redirect_after_cache_clear(): void
    {
        Application::redirectAfterCacheClear();
    }

    function builderius_handle_cache_error(): void
    {
        Application::handleCacheError();
    }

    /**
     * The kernel is booted by the plugin's main file. Booting it a second time would
     * build a second container, so this only boots one that has not started yet.
     */
    function builderius_boot_kernel(bool $developmentMode): void
    {
        if (!Application::isBooted()) {
            Application::boot(Application::getPluginFile());
        }
    }

    function builderius_fail_php_version(): void
    {
        echo builderius_fail_notice_wrapper(sprintf(
            'Builderius requires PHP version 8.2+, but your server is running PHP %s. Please update your PHP version.',
            PHP_VERSION
        ));
    }

    function builderius_fail_wp_version(): void
    {
        echo builderius_fail_notice_wrapper(sprintf(
            'Builderius requires WordPress version 6.0+, but your site is running WordPress %s. Please update WordPress.',
            get_bloginfo('version')
        ));
    }

    function builderius_fail_notice_wrapper(string $message): string
    {
        return sprintf('<div class="notice notice-error">%s</div>', wpautop(esc_html($message)));
    }
}
