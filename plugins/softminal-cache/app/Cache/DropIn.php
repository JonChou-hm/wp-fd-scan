<?php

namespace SoftminalCache\App\Cache;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Installs and removes wp-content/advanced-cache.php. Never touches a drop-in
 * that belongs to another plugin or the host.
 */
final class DropIn
{
    const MARKER = 'Softminal Cache page-cache drop-in';

    public static function path(): string
    {
        return WP_CONTENT_DIR . '/advanced-cache.php';
    }

    /** @return string "missing", "ours" or "foreign" */
    public static function status(): string
    {
        $path = self::path();
        if (!file_exists($path)) {
            return 'missing';
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file, header check only
        $head = (string) file_get_contents($path, false, null, 0, 2048);

        return strpos($head, self::MARKER) !== false ? 'ours' : 'foreign';
    }

    public static function install(): bool
    {
        if (self::status() === 'foreign') {
            return false;
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Bundled template
        $template = (string) file_get_contents(SOFTMINAL_CACHE_DIR . 'drop-in/advanced-cache.php');
        // phpcs:disable WordPress.PHP.DevelopmentFunctions.error_log_var_export -- Writes quoted path literals into the drop-in
        $code = strtr($template, [
            "'{{PLUGIN_DIR}}'" => var_export(SOFTMINAL_CACHE_DIR, true),
            "'{{CONFIG_FILE}}'" => var_export(Config::runtimeFile(), true),
        ]);
        // phpcs:enable

        $installed = self::writeFile(self::path(), $code);
        if ($installed) {
            Config::writeRuntime();
        }

        return $installed;
    }

    public static function remove(): void
    {
        if (self::status() === 'ours') {
            wp_delete_file(self::path());
        }
    }

    /** Write a drop-in atomically (a temp file, then rename). Also used for the object-cache drop-in. */
    public static function writeFile(string $path, string $code): bool
    {
        // Drop-ins live outside the cache root, so Files::write's root check doesn't apply here.
        $tmp = $path . '.' . wp_generate_password(8, false) . '.tmp';
        // phpcs:disable WordPress.WP.AlternativeFunctions -- Atomic write of our own drop-in; see Files
        if (file_put_contents($tmp, $code, LOCK_EX) !== strlen($code)) {
            @unlink($tmp); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A short write (full disk) must never replace the drop-in
            return false;
        }
        if (!rename($tmp, $path)) {
            @unlink($tmp); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Clean-up of our own temp file
            return false;
        }
        // phpcs:enable

        return true;
    }
}
