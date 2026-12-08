<?php
namespace OwnerTrail\Integrity;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Http\HttpClientInterface;

/**
 * wordpress.org's official file fingerprints, for WordPress core and for
 * directory plugins: the same lists `wp core verify-checksums` and
 * `wp plugin verify-checksums` use. Only a slug, a version and the locale
 * are sent. A list that is unavailable, malformed, or names any path that
 * is not a plain relative path gives null, and the caller falls back to
 * a baseline: never a false "changed".
 */
final class ChecksumSource
{
    /** @var HttpClientInterface */
    private $http;

    public function __construct(HttpClientInterface $http)
    {
        $this->http = $http;
    }

    /** @return array<string, array{md5: string, sha256?: string}>|null */
    public function plugin(string $slug, string $version): ?array
    {
        $url = 'https://downloads.wordpress.org/plugin-checksums/' . rawurlencode($slug) . '/' . rawurlencode($version) . '.json';

        return $this->cached('plugin|' . $slug . '|' . $version, $url, static function (array $data): ?array {
            $out = array();
            foreach (isset($data['files']) && is_array($data['files']) ? $data['files'] : array() as $path => $sums) {
                $sums = is_array($sums) ? $sums : array();
                $md5 = isset($sums['md5']) ? (is_array($sums['md5']) ? (string) reset($sums['md5']) : (string) $sums['md5']) : '';
                $sha = isset($sums['sha256']) ? (is_array($sums['sha256']) ? (string) reset($sums['sha256']) : (string) $sums['sha256']) : '';
                if (!PathGuard::relative((string) $path) || !preg_match('/^[a-f0-9]{32}$/', $md5)) {
                    return null;
                }
                $out[(string) $path] = preg_match('/^[a-f0-9]{64}$/', $sha) ? array('md5' => $md5, 'sha256' => $sha) : array('md5' => $md5);
            }

            return $out !== array() ? $out : null;
        });
    }

    /** @return array<string, array{md5: string}>|null */
    public function core(string $version, string $locale): ?array
    {
        $url = 'https://api.wordpress.org/core/checksums/1.0/?version=' . rawurlencode($version) . '&locale=' . rawurlencode($locale);

        return $this->cached('core|' . $version . '|' . $locale, $url, static function (array $data): ?array {
            $out = array();
            foreach (isset($data['checksums']) && is_array($data['checksums']) ? $data['checksums'] : array() as $path => $md5) {
                if (!PathGuard::relative((string) $path) || !is_string($md5) || !preg_match('/^[a-f0-9]{32}$/', $md5)) {
                    return null;
                }
                $out[(string) $path] = array('md5' => $md5);
            }

            return $out !== array() ? $out : null;
        });
    }

    /** @var array<string, array|null> */
    private $memo = array();

    /**
     * Kept for this request only. A large plugin's list (thousands of files)
     * stored as a transient overflowed MySQL's max_allowed_packet on a
     * default install; the daily check needs each list once anyway.
     */
    private function cached(string $key, string $url, callable $parse): ?array
    {
        if (array_key_exists($key, $this->memo)) {
            return $this->memo[$key];
        }
        $response = $this->http->get($url);
        $data = $response->status === 200 ? json_decode($response->body, true) : null;
        $list = is_array($data) ? $parse($data) : null;
        $this->memo[$key] = $list;

        return $list;
    }
}
