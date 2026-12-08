<?php
namespace OwnerTrail\Integrity;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Http\HttpClientInterface;

/**
 * The official file list of a theme published on wordpress.org.
 *
 * wordpress.org publishes checksums for plugins but not for themes, so a
 * theme was compared with the first copy OwnerTrail saw: in October 2026 an
 * unused default theme's functions.php was infected and that copy said
 * Genuine. This asks the theme directory whether the theme is published
 * there, fetches the official zip of the installed version, and hashes it.
 *
 * Two requests, both to wordpress.org: the theme's slug to
 * api.wordpress.org, then the slug and version to downloads.wordpress.org.
 * The zip is read, never extracted, and deleted straight after.
 *
 * The installed version is fetched even when it is not the newest:
 * wordpress.org keeps every released version at the same address, and a
 * site behind on updates still deserves a real reference. A version that
 * was never released there simply fails to download.
 *
 * A premium theme can share a folder name with a wordpress.org theme. The
 * caller decides whether to trust the result, by checking how much of it
 * matches the files on disk (ZipManifest::overlap()).
 */
final class ThemeSource
{
    const SLUG_PATTERN = '/^[a-z0-9](?:[a-z0-9-]{0,98}[a-z0-9])?$/';
    const VERSION_PATTERN = '/^[0-9A-Za-z](?:[0-9A-Za-z.+-]{0,48})$/';

    /** @var HttpClientInterface */
    private $http;
    /** @var callable(string): ?string */
    private $download;

    /** @param callable(string $url): ?string $download a temporary file path, or null (WordPress: download_url()) */
    public function __construct(HttpClientInterface $http, callable $download)
    {
        $this->http = $http;
        $this->download = $download;
    }

    /** @var bool whether the last manifest() answer is final (false: a network failure, ask again) */
    public $definite = false;

    /** @return array{root: string, files: array}|null the official manifest for exactly this version, or null */
    public function manifest(string $stylesheet, string $version): ?array
    {
        $this->definite = true;
        // Nothing is asked of anyone until both halves of the address are plain.
        if (!preg_match(self::SLUG_PATTERN, $stylesheet) || !preg_match(self::VERSION_PATTERN, $version) || strpos($version, '..') !== false) {
            return null;
        }

        $response = $this->http->get('https://api.wordpress.org/themes/info/1.2/?action=theme_information&request%5Bslug%5D=' . rawurlencode($stylesheet) . '&request%5Bfields%5D%5Bversions%5D=0');
        if (!$response->isOk()) {
            $this->definite = false;

            return null;
        }
        $info = json_decode($response->body, true);
        if (!is_array($info) || isset($info['error']) || !isset($info['slug']) || $info['slug'] !== $stylesheet) {
            return null;
        }

        $zip = ($this->download)('https://downloads.wordpress.org/theme/' . $stylesheet . '.' . $version . '.zip');
        if (!is_string($zip) || $zip === '') {
            $this->definite = false;

            return null;
        }
        try {
            $manifest = is_file($zip) ? ZipManifest::fromZip($zip) : null;
        } finally {
            self::remove($zip);
        }

        // wordpress.org packs a theme in a folder named after its slug; anything else is not that theme.
        return is_array($manifest) && $manifest['root'] === $stylesheet ? $manifest : null;
    }

    private static function remove(string $path): void
    {
        if (!is_file($path)) {
            return;
        }
        if (function_exists('wp_delete_file')) {
            wp_delete_file($path);
        } else {
            unlink($path); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- only outside WordPress (unit tests), where wp_delete_file() does not exist.
        }
    }

    public static function fromWordPress(): self
    {
        return new self(
            new \OwnerTrail\Http\WpHttpClient(\OwnerTrail\Plugin::instance()->hooks()),
            static function (string $url): ?string {
                if (!function_exists('download_url')) {
                    require_once ABSPATH . 'wp-admin/includes/file.php';
                }
                $file = download_url($url, 60);

                return is_wp_error($file) ? null : (string) $file;
            }
        );
    }
}
