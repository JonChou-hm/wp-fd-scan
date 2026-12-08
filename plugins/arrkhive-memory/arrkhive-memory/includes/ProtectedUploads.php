<?php
namespace ArrkhiveMemory;

defined('ABSPATH') || exit;

/** Persistent store. Site owners must protect the entire URL prefix before enabling writes. */
final class ProtectedUploads
{
    public const SLUG = 'arrkhive-memory';
    private const RULES = "# Arrkhive Memory private files\nRequire all denied\n";
    private static array $verified = [];

    /** Returns canonical per-site filesystem path and the matching public URL used for denial checks. */
    public static function location(): array
    {
        $uploads = wp_upload_dir(null, false);
        if (! empty($uploads['error']) || empty($uploads['basedir']) || empty($uploads['baseurl'])) return [];
        $base = realpath($uploads['basedir']);
        if (! $base || ! is_dir($base)) return [];
        $folder = '/' . self::SLUG . (is_multisite() ? '/site-' . get_current_blog_id() : '');
        return ['directory' => $base . $folder, 'url' => untrailingslashit($uploads['baseurl']) . $folder];
    }

    /** No path for writes unless the operator opted this exact URL in and denial was verified. */
    public static function forWrite(): string
    {
        $location = self::location();
        $url = $location['url'] ?? '';
        $allowed = defined('ARRKHIVE_PROTECTED_UPLOAD_URLS') ? ARRKHIVE_PROTECTED_UPLOAD_URLS : [];
        if ($url === '' || ! is_array($allowed) || ! in_array($url, $allowed, true)) return '';
        $host = wp_parse_url($url, PHP_URL_HOST);
        $siteHost = wp_parse_url(home_url('/'), PHP_URL_HOST);
        if (! $host || ! $siteHost || strcasecmp($host, $siteHost) !== 0 || wp_parse_url($url, PHP_URL_SCHEME) !== 'https'
            || wp_parse_url($url, PHP_URL_USER) !== null || wp_parse_url($url, PHP_URL_PASS) !== null
            || wp_parse_url($url, PHP_URL_QUERY) !== null || wp_parse_url($url, PHP_URL_FRAGMENT) !== null) return '';

        $directory = $location['directory'];
        if (isset(self::$verified[$directory][$url])) return self::$verified[$directory][$url] ? $directory : '';
        self::$verified[$directory][$url] = false;
        $policyRoot = is_multisite() ? dirname($directory) : $directory;
        $filesystem = Filesystem::get();
        if (! self::makeDirectory($policyRoot) || ! self::makeDirectory($directory)) return '';
        $rules = $policyRoot . '/.htaccess';
        if (is_link($rules)) return '';
        // Do not replace host-written directives. The denial probe, not the existence of this file, is the gate.
        if (! file_exists($rules) && ! $filesystem->put_contents($rules, self::RULES, 0600)) return '';

        $probe = $directory . '/' . bin2hex(random_bytes(16));
        if (! self::makeDirectory($probe)) return '';
        $checks = ['photo.jpg', 'photo.png', 'preview.webp', 'document.pdf', 'archive.zip', 'sample.txt'];
        try {
            foreach ($checks as $file) {
                // Opaque dummy data only. No filename, attachment, account or credentials from the archive.
                if (! $filesystem->put_contents($probe . '/' . $file, 'Arrkhive installation check', 0600)) return '';
                $response = wp_safe_remote_get($url . '/' . basename($probe) . '/' . $file, [
                    'timeout' => 4, 'redirection' => 0, 'sslverify' => true, 'limit_response_size' => 256,
                    'headers' => ['Cache-Control' => 'no-cache, no-store'],
                ]);
                if (is_wp_error($response) || ! in_array(wp_remote_retrieve_response_code($response), [403, 404], true)
                    || str_contains(wp_remote_retrieve_body($response), 'Arrkhive installation check')) return '';
            }
        } finally {
            foreach ($checks as $file) if (is_file($probe . '/' . $file)) wp_delete_file($probe . '/' . $file);
            $filesystem->rmdir($probe);
        }
        self::$verified[$directory][$url] = true;
        return $directory;
    }

    private static function makeDirectory(string $directory): bool
    {
        if (is_link($directory) || realpath(dirname($directory)) !== dirname($directory)) return false;
        if (! is_dir($directory)) {
            $old = umask(0077);
            try { $created = Filesystem::get()->mkdir($directory, 0700); }
            finally { umask($old); }
            if (! $created && ! is_dir($directory)) return false;
        }
        return ! is_link($directory) && realpath($directory) === $directory
            && Filesystem::get()->is_writable($directory) && (fileperms($directory) & 0777) === 0700;
    }
}
