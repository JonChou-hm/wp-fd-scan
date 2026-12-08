<?php

namespace SoftminalCache\App\Cache;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Browser-cache headers and compression for static files, as rules for the web server.
 *
 * Apache and LiteSpeed read them from a marked block in .htaccess, which this class writes and
 * removes. Nginx cannot be configured from a plugin, so the same rules are produced as a snippet
 * to paste into the server config.
 */
final class ServerRules
{
    const MARKER = 'Softminal Cache';

    /**
     * Its own block: it has to stand above WordPress's rules, and core's insert_with_markers() only appends.
     * It must not contain MARKER: core finds markers by substring, and would take this block for the other one.
     */
    const STATIC_MARKER = 'Softminal Static Pages';

    /** Longest-lived first: images, fonts and media rarely change at the same URL. */
    const LONG_TYPES = [
        'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif', 'image/svg+xml',
        'image/x-icon', 'image/vnd.microsoft.icon', 'video/mp4', 'video/webm',
        'font/woff', 'font/woff2', 'font/ttf', 'font/otf', 'application/font-woff', 'application/font-woff2',
        'application/vnd.ms-fontobject',
    ];

    /** Stylesheets and scripts change with the theme, so they are kept for a month. */
    const SHORT_TYPES = ['text/css', 'text/javascript', 'application/javascript'];

    const COMPRESSED_TYPES = [
        'text/html', 'text/plain', 'text/css', 'text/javascript', 'application/javascript', 'application/json',
        'application/xml', 'application/rss+xml', 'application/atom+xml', 'image/svg+xml',
        'font/ttf', 'font/otf', 'application/vnd.ms-fontobject',
    ];

    /** Static-file extensions the browser-cache headers apply to. */
    const EXTENSIONS = 'avif|css|eot|gif|ico|jpe?g|js|mp4|otf|png|svg|ttf|webm|webp|woff2?';

    /**
     * Which server software runs the site: "apache" (also LiteSpeed), "nginx" or "other".
     *
     * @return 'apache'|'nginx'|'other'
     */
    public static function software(): string
    {
        global $is_apache, $is_nginx;

        /**
         * Override the detected web server, for hosts that sit behind a proxy.
         *
         * @param string $software "apache", "nginx" or "other".
         */
        $software = apply_filters('softminal_cache_server_software', $is_nginx ? 'nginx' : ($is_apache ? 'apache' : 'other'));

        return in_array($software, ['apache', 'nginx'], true) ? $software : 'other';
    }

    /**
     * The .htaccess lines for these settings; empty when neither option is on.
     *
     * @param array<string, mixed> $settings
     * @return list<string>
     */
    public static function apacheLines(array $settings): array
    {
        $lines = [];

        // The developer config file sits in wp-content, which web servers serve; keep it to PHP.
        if (is_file(WP_CONTENT_DIR . '/softminal-cache.json')) {
            $lines[] = '<Files "softminal-cache.json">';
            $lines[] = '<IfModule mod_authz_core.c>';
            $lines[] = 'Require all denied';
            $lines[] = '</IfModule>';
            $lines[] = '<IfModule !mod_authz_core.c>';
            $lines[] = 'Order deny,allow';
            $lines[] = 'Deny from all';
            $lines[] = '</IfModule>';
            $lines[] = '</Files>';
        }

        if (!empty($settings['browser_cache'])) {
            $lines[] = '<IfModule mod_expires.c>';
            $lines[] = 'ExpiresActive On';
            foreach (self::LONG_TYPES as $type) {
                $lines[] = 'ExpiresByType ' . $type . ' "access plus 1 year"';
            }
            foreach (self::SHORT_TYPES as $type) {
                $lines[] = 'ExpiresByType ' . $type . ' "access plus 1 month"';
            }
            $lines[] = '</IfModule>';
            $lines[] = '<IfModule mod_headers.c>';
            $lines[] = '<FilesMatch "\.(' . self::EXTENSIONS . ')$">';
            $lines[] = 'Header append Cache-Control "public"';
            $lines[] = '</FilesMatch>';
            $lines[] = '</IfModule>';
        }

        if (!empty($settings['compression'])) {
            $types = implode(' ', self::COMPRESSED_TYPES);
            $lines[] = '<IfModule mod_deflate.c>';
            $lines[] = 'AddOutputFilterByType DEFLATE ' . $types;
            $lines[] = '</IfModule>';
            $lines[] = '<IfModule mod_brotli.c>';
            $lines[] = 'AddOutputFilterByType BROTLI_COMPRESS ' . $types;
            $lines[] = '</IfModule>';
        }

        return $lines;
    }

    /**
     * The same rules for Nginx, plus a rule that keeps the cache folder from being fetched directly.
     *
     * @param array<string, mixed> $settings
     */
    public static function nginxRules(array $settings, string $cachePath): string
    {
        $out = "# Softminal Cache: put this inside your server { } block, then reload Nginx.\n";

        if (!empty($settings['browser_cache'])) {
            $out .= "location ~* \\.(avif|eot|gif|ico|jpe?g|mp4|otf|png|svg|ttf|webm|webp|woff2?)\$ {\n"
                . "    expires 1y;\n    add_header Cache-Control \"public\";\n    access_log off;\n}\n"
                . "location ~* \\.(css|js)\$ {\n    expires 1M;\n    add_header Cache-Control \"public\";\n}\n";
        }
        if (!empty($settings['compression'])) {
            $out .= "gzip on;\ngzip_vary on;\ngzip_comp_level 5;\ngzip_types text/plain text/css text/javascript application/javascript application/json "
                . "application/xml application/rss+xml application/atom+xml image/svg+xml font/ttf font/otf;\n";
        }
        if ($cachePath !== '') {
            $out .= "# Stored pages are served by PHP; nothing in this folder should be fetched directly.\n"
                . 'location ^~ ' . $cachePath . " {\n    deny all;\n}\n"
                . "# The developer config file, if you use one.\n"
                . 'location = ' . dirname(dirname($cachePath)) . "/softminal-cache.json {\n    deny all;\n}\n";
        }
        if (!empty($settings['static_serving'])) {
            $out .= StaticCopies::nginxRules($settings);
        }

        return $out;
    }

    /** URL path of the cache folder, or '' when it lives outside the web root. */
    public static function cacheUrlPath(): string
    {
        $content = untrailingslashit((string) WP_CONTENT_DIR);
        $root = untrailingslashit(Config::root());
        if (strpos($root, $content . '/') !== 0) {
            return '';
        }

        return trailingslashit((string) wp_parse_url(content_url(), PHP_URL_PATH)) . ltrim(substr($root, strlen($content)), '/') . '/';
    }

    /** The .htaccess this site uses, or '' when it cannot be found. */
    public static function htaccessFile(): string
    {
        if (!function_exists('get_home_path')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        /**
         * Path of the .htaccess file the rules are written to.
         *
         * @param string $file
         */
        return (string) apply_filters('softminal_cache_htaccess_file', get_home_path() . '.htaccess');
    }

    /**
     * Whether the rules can be written to .htaccess right now. Never on multisite: a network has
     * one shared .htaccess, and a single site's administrator must not be able to change it for
     * every site (the same reason the drop-in and wp-config.php are left alone there).
     */
    public static function canWrite(): bool
    {
        if (is_multisite() || self::software() !== 'apache') {
            return false;
        }
        $file = self::htaccessFile();

        return $file !== '' && (file_exists($file) ? wp_is_writable($file) : wp_is_writable(dirname($file)));
    }

    /**
     * Make .htaccess match the settings: write the block, or remove it when nothing is on.
     *
     * @param array<string, mixed> $settings
     * @return bool False when the file could not be written.
     */
    public static function sync(array $settings): bool
    {
        if (is_multisite() || self::software() !== 'apache') {
            return true;
        }

        $lines = self::apacheLines($settings);
        $file  = self::htaccessFile();
        if ($file === '' || ($lines === [] && !self::hasBlock($file))) {
            return true;
        }
        if (!self::canWrite()) {
            return false;
        }

        if (!function_exists('insert_with_markers')) {
            require_once ABSPATH . 'wp-admin/includes/misc.php';
        }

        if ($lines === []) {
            return self::removeBlock($file);
        }

        return (bool) insert_with_markers($file, self::MARKER, $lines);
    }

    /** Take our marked block out of .htaccess completely (core's insert_with_markers() would leave empty markers). */
    private static function removeBlock(string $file, string $marker = self::MARKER): bool
    {
        $text = (string) file_get_contents($file); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local .htaccess file
        $clean = self::withoutBlock($text, $marker);
        if ($clean === null) {
            return false;
        }

        return $clean === $text || file_put_contents($file, $clean, LOCK_EX) !== false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Same direct write core's insert_with_markers() does, on a file canWrite() checked
    }

    /** The text with one marked block taken out; null when the pattern cannot run. */
    public static function withoutBlock(string $text, string $marker): ?string
    {
        $quoted = preg_quote($marker, '/');
        $clean  = preg_replace('/\n*^# BEGIN ' . $quoted . '\r?$.*?^# END ' . $quoted . '\r?$\n?/ms', "\n", $text);

        return is_string($clean) ? ltrim($clean, "\n") : null;
    }

    /**
     * The text with the static block right above WordPress's own rules, which send every address without
     * a file to index.php. Not at the very top: a site's own redirects and blocks above them still apply.
     *
     * @param list<string> $lines
     */
    public static function withStaticBlock(string $text, array $lines): ?string
    {
        $clean = self::withoutBlock($text, self::STATIC_MARKER);
        if ($clean === null) {
            return null;
        }

        $block = '# BEGIN ' . self::STATIC_MARKER . "\n" . implode("\n", $lines) . "\n# END " . self::STATIC_MARKER . "\n\n";
        if (preg_match('/^# BEGIN WordPress\r?$/m', $clean, $found, PREG_OFFSET_CAPTURE) === 1) {
            return substr($clean, 0, $found[0][1]) . $block . substr($clean, $found[0][1]);
        }

        return $block . $clean;
    }

    /**
     * Put the static block in .htaccess. Never on multisite, like every rule here.
     *
     * @param list<string> $lines
     * @return bool False when it could not be written; the file is then as it was.
     */
    public static function writeStaticBlock(array $lines): bool
    {
        if (!self::canWrite()) {
            return false;
        }
        $file = self::htaccessFile();
        $text = file_exists($file) ? (string) file_get_contents($file) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local .htaccess file
        $new  = self::withStaticBlock($text, $lines);
        if ($new === null) {
            return false;
        }
        if ($new === $text) {
            return true;
        }
        // phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Same direct write core's insert_with_markers() does, on a file canWrite() checked
        if (file_put_contents($file, $new, LOCK_EX) !== strlen($new)) {
            // A full disk gives a short write; a cut .htaccess would stop the whole site.
            file_put_contents($file, $text, LOCK_EX);

            return false;
        }
        // phpcs:enable

        return true;
    }

    /**
     * Take the static block out, whatever the server looks like right now: WP-CLI, for one, cannot tell.
     * Never on multisite, where it is never written and the file is shared.
     */
    public static function removeStaticBlock(): void
    {
        if (is_multisite()) {
            return;
        }
        $file = self::htaccessFile();
        if ($file !== '' && self::hasBlock($file, self::STATIC_MARKER) && wp_is_writable($file)) {
            self::removeBlock($file, self::STATIC_MARKER);
        }
    }

    /** Remove our blocks (deactivate, uninstall). */
    public static function remove(): void
    {
        self::sync(['browser_cache' => false, 'compression' => false]);
        self::removeStaticBlock();
    }

    /** Whether a block of ours is in .htaccess. */
    public static function hasBlock(?string $file = null, string $marker = self::MARKER): bool
    {
        $file = $file ?? self::htaccessFile();

        return $file !== '' && is_readable($file) && preg_match('/^# BEGIN ' . preg_quote($marker, '/') . '\r?$/m', (string) file_get_contents($file)) === 1; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads the site's own .htaccess
    }
}
