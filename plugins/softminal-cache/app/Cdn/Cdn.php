<?php

namespace SoftminalCache\App\Cdn;

use SoftminalCache\App\Cache\Config;
use SoftminalCache\App\Core\Compat;
use SoftminalCache\App\Core\Module;
use SoftminalCache\App\CriticalCss\CriticalCss;
use SoftminalCache\App\Edge\Edge;
use SoftminalCache\App\Rewriter\ExclusionList;
use SoftminalCache\App\Rewriter\HtmlRewriter;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * CDN: the addresses of this site's files (images, styles, scripts, fonts, media) point at one or more
 * CDN hosts instead. The CDN fetches each file from the site the first time (a "pull zone"), so
 * nothing is uploaded. Off until a CDN address is saved and the switch is on.
 */
final class Cdn implements Module
{
    /** File types that can go through the CDN, and their extensions. */
    const TYPES = [
        'images' => ['jpg', 'jpeg', 'jpe', 'png', 'gif', 'webp', 'avif', 'svg', 'ico', 'bmp'],
        'css'    => ['css'],
        'js'     => ['js', 'mjs'],
        'fonts'  => ['woff', 'woff2', 'ttf', 'otf', 'eot'],
        'media'  => ['mp4', 'm4v', 'webm', 'ogv', 'mov', 'mp3', 'm4a', 'ogg', 'wav', 'pdf'],
    ];

    /** At most this many CDN addresses; files are spread over them by path. */
    const MAX_URLS = 5;

    public function id(): string
    {
        return 'cdn';
    }

    public function label(): string
    {
        return __('CDN', 'softminal-cache');
    }

    public function defaults(): array
    {
        return ['enabled' => false, 'urls' => [], 'types' => array_keys(self::TYPES), 'exclusions' => []];
    }

    public function sanitize(array $input): array
    {
        $clean = $this->defaults();
        if (array_key_exists('enabled', $input)) {
            $clean['enabled'] = (bool) filter_var($input['enabled'], FILTER_VALIDATE_BOOLEAN);
        }
        if (array_key_exists('urls', $input)) {
            $urls = [];
            foreach (ExclusionList::clean($input['urls']) as $url) {
                $url = self::cleanUrl($url);
                if ($url !== null && !in_array($url, $urls, true)) {
                    $urls[] = $url;
                }
            }
            $clean['urls'] = array_slice($urls, 0, self::MAX_URLS);
        }
        if (array_key_exists('types', $input) && is_array($input['types'])) {
            $types = array_map('strval', $input['types']);
            // Kept in the order of TYPES, so the same choice always saves the same way.
            $clean['types'] = array_values(array_filter(array_keys(self::TYPES), static fn(string $type) => in_array($type, $types, true)));
        }
        $clean['exclusions'] = ExclusionList::clean($input['exclusions'] ?? []);

        return $clean;
    }

    /**
     * A CDN address as `https://host[:port][/path]` with no trailing slash, or null when it is not one.
     * A missing scheme means https.
     */
    public static function cleanUrl(string $url): ?string
    {
        $url = trim($url);
        if ($url === '' || strlen($url) > 200) {
            return null;
        }
        if (strpos($url, '//') === 0) {
            $url = 'https:' . $url;
        } elseif (preg_match('~^[a-z][a-z0-9+.-]*://~i', $url) !== 1) {
            $url = 'https://' . $url;
        }

        $parts = parse_url($url); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Plain PHP so settings can be cleaned and tested without WordPress
        if (!is_array($parts) || !isset($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            return null;
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host   = strtolower($parts['host']);
        if (!in_array($scheme, ['http', 'https'], true) || preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*$/', $host) !== 1) {
            return null;
        }
        $path = rtrim((string) ($parts['path'] ?? ''), '/');
        if ($path !== '' && preg_match('#^(/[A-Za-z0-9._~-]+)+$#', $path) !== 1) {
            return null;
        }

        return $scheme . '://' . $host . (isset($parts['port']) ? ':' . $parts['port'] : '') . $path;
    }

    public function needsCheck(array $before, array $after): bool
    {
        $was = $this->options($before);
        $now = $this->options($after);
        if (!$this->active($now)) {
            return false;
        }

        return !$this->active($was) || $now['urls'] !== $was['urls'] || $now['types'] !== $was['types'] || $now['exclusions'] !== $was['exclusions'];
    }

    public function isSupported(): bool
    {
        return Compat::overlaps('cdn') === null;
    }

    public function isEnabled(array $settings): bool
    {
        return $this->active($this->options($settings));
    }

    public function affectsOutput(): bool
    {
        return true;
    }

    public function boot(HtmlRewriter $rewriter): void
    {
        $options = $this->options(Config::get());
        $hosts   = Config::hosts();
        // A CDN address on the site's own host would point every file back at itself.
        $options['urls'] = array_values(array_filter((array) $options['urls'], static fn(string $url) => !in_array(self::host($url), $hosts, true)));
        // The CSS generator must read this site's stylesheets: from a CDN host the browser would not let it.
        if ($this->active($options) && !CriticalCss::generating()) {
            $rewriter->register(new CdnPass($options, $hosts, self::folders()));
        }
    }

    /**
     * Paths (from the root of the host) whose files may go through the CDN: wp-content (wherever it
     * lives) and wp-includes.
     *
     * @return list<string>
     */
    public static function folders(): array
    {
        $content  = trailingslashit((string) wp_parse_url(content_url(), PHP_URL_PATH));
        $includes = trailingslashit((string) wp_parse_url(site_url(), PHP_URL_PATH)) . 'wp-includes/';

        return array_values(array_unique([$content, $includes]));
    }

    /**
     * Whether the current user may change the CDN addresses. Every script and style of the site loads
     * from them, so on a network that takes the same trust as adding scripts (`unfiltered_html`, which
     * site admins there do not have). WP-CLI and cron have server access anyway; an anonymous web
     * request does not count as either.
     */
    public static function mayChangeUrls(): bool
    {
        if (!is_multisite() || Edge::serverContext()) {
            return true;
        }

        return current_user_can('unfiltered_html');
    }

    /** `host` or `host:port` of an address, the way Config::hosts() writes the site's own. */
    public static function host(string $url): string
    {
        $port = wp_parse_url($url, PHP_URL_PORT);

        return strtolower((string) wp_parse_url($url, PHP_URL_HOST)) . ($port ? ':' . $port : '');
    }

    /** @param array<string, mixed> $options */
    private function active(array $options): bool
    {
        return $options['enabled'] && $options['urls'] !== [] && $options['types'] !== [];
    }

    /**
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    private function options(array $settings): array
    {
        $modules = isset($settings['modules']) && is_array($settings['modules']) ? $settings['modules'] : [];
        $section = isset($modules[$this->id()]) && is_array($modules[$this->id()]) ? $modules[$this->id()] : [];

        return $this->sanitize($section);
    }
}
