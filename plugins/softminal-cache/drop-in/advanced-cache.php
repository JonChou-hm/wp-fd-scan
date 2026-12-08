<?php
/**
 * Softminal Cache page-cache drop-in.
 *
 * Serves stored pages before WordPress loads. Written by the Softminal Cache
 * plugin and removed when it is deactivated; edits here are overwritten.
 */

if (!defined('ABSPATH')) {
    exit;
}

define('SOFTMINAL_CACHE_DROPIN', true);

/**
 * Load the plugin's request rules and serve a cached copy if there is one.
 * Does nothing when the plugin files or its runtime settings are missing.
 */
function softminal_cache_dropin_serve(): void
{
    $plugin_dir = '{{PLUGIN_DIR}}';
    $config_file = '{{CONFIG_FILE}}';

    if (!is_readable($config_file) || !is_readable($plugin_dir . 'app/Cache/Rules.php') || !is_readable($plugin_dir . 'app/Cache/Server.php')) {
        return;
    }

    require_once $plugin_dir . 'app/Cache/Rules.php';
    require_once $plugin_dir . 'app/Cache/Server.php';

    try {
        $config = include $config_file;
    } catch (\Throwable $error) {
        return; // A damaged settings file means "no cache", never a broken site.
    }
    if (is_array($config)) {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Rules validates every part it uses
        $GLOBALS['softminal_cache_dropin_result'] = \SoftminalCache\App\Cache\Server::serve($config, $_SERVER, $_COOKIE);
        if ($GLOBALS['softminal_cache_dropin_result'] === 'MISS') {
            \SoftminalCache\App\Cache\Rules::forgetIgnoredQuery($config);
        }
    }
}

softminal_cache_dropin_serve();
