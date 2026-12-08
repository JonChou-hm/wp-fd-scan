<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
namespace AIST\Services;

use AIST\Core\AdminLanguage;

use AIST\Support\Helpers;
use AIST\Support\PublicExports;
use AIST\Support\Logger;
use AIST\Support\Validator;

if (!defined('ABSPATH')) { exit; }

final class ClassicSitemap
{
    public const INDEX_FILE = 'pirat-sitemap.xml';
    private const PART_PREFIX = 'pirat-sitemap-';
    private const MAX_URLS = 50000;
    private const MAX_BYTES = 45 * 1024 * 1024;
    private const DETECTION_OPTION = 'aist_classic_sitemap_detection';
    private const DETECTION_TTL = 1800;
    private const PROBE_HEADER = 'HTTP_X_AIST_SITEMAP_PROBE';
    private const PROBE_BODY_LIMIT = 2097152;
    private const PROBE_TIMEOUT = 5;
    private const MAX_PROBE_SECONDS = 18.0;

    /** @var array<mixed>|null */
    private static ?array $requestDetection = null;
    private static bool $detectionRunning = false;

    public static function register_hooks(): void
    {
        add_action('update_option_aist_classic_sitemap_enabled', [self::class, 'settings_changed'], 10, 2);
        add_action('update_option_aist_classic_sitemap_mode', [self::class, 'settings_changed'], 10, 2);
    }

    /**
     * @param mixed $new
     * @param mixed $old
     */
    public static function settings_changed($old, $new): void
    {
        if ($old === $new) return;
        self::clear_detection_cache();
        self::cleanup();
        Router::schedule_rewrite_flush();
    }

    /**
     * @param mixed $value
     */
    public static function sanitize_mode($value): string
    {
        $value = sanitize_key((string) $value);
        return in_array($value, ['automatic', 'existing', 'custom'], true) ? $value : 'automatic';
    }

    /**
     * @param mixed $value
     */
    public static function sanitize_checkbox($value): int { return (int) ((string) $value === '1'); }
    /**
     * @param mixed $value
     */
    public static function sanitize_urls_per_file($value): int { return max(500, min(self::MAX_URLS, absint($value))); }

    public static function enabled(): bool { return (int) get_option('aist_classic_sitemap_enabled', 0) === 1; }
    public static function mode(): string { return self::sanitize_mode(get_option('aist_classic_sitemap_mode', 'automatic')); }

    public static function clear_detection_cache(): void
    {
        self::$requestDetection = null;
        delete_option(self::DETECTION_OPTION);
    }

    /**
     * Return known sitemap candidates without claiming that any of them works.
     * Plugin presence only changes candidate priority; every URL is validated later.
      * @return array<mixed>
*/
    public static function existing_candidates(): array
    {
        $items = [];

        if (self::rank_math_active()) $items['rank_math'] = home_url('/sitemap_index.xml');
        if (self::yoast_active()) $items['yoast'] = home_url('/sitemap_index.xml');
        if (self::seopress_active()) $items['seopress'] = home_url('/sitemaps.xml');
        if (self::aioseo_active()) $items['aioseo'] = home_url('/sitemap.xml');

        // Generic locations are always checked because a sitemap may be provided by
        // a custom plugin, theme or server rule that is unknown to this plugin.
        $items['generic_index'] = home_url('/sitemap_index.xml');
        $items['generic_sitemap'] = home_url('/sitemap.xml');
        $items['generic_sitemaps'] = home_url('/sitemaps.xml');

        if (self::wordpress_sitemaps_enabled()) {
            $items['wordpress'] = home_url('/wp-sitemap.xml');
        }

        $normalized = [];
        foreach ($items as $source => $url) {
            $url = self::normalize_candidate_url((string) $url);
            if ($url !== '') $normalized[$source] = $url;
        }
        return $normalized;
    }

    /**
     * Detect a genuinely available same-site XML sitemap.
     *
     * A loaded SEO plugin is only a hint. A candidate is accepted only when it
     * returns HTTP 200 and its first XML element is sitemapindex or urlset.
      * @return array<mixed>
*/
    public static function detect_existing(bool $force = false): array
    {
        if (!$force && is_array(self::$requestDetection)) {
            return self::$requestDetection;
        }

        $cached = self::cached_detection(false);
        if (!$force && is_array($cached)) {
            self::$requestDetection = $cached;
            return $cached;
        }

        // HTTP probes boot WordPress again. The marker prevents recursive probes
        // while the tested sitemap or robots.txt request is being served.
        if (self::is_probe_request()) {
            $probeCache = self::cached_detection(true);
            return is_array($probeCache) ? $probeCache : self::empty_detection(AdminLanguage::text('csmap_probe_suppressed'));
        }

        // Frontend routing and robots output must never block visitors with a scan.
        // A scan is run in administration, cron/generation, or when explicitly forced.
        if (!$force && function_exists('is_admin') && !is_admin() && !wp_doing_cron() && !(defined('WP_CLI') && WP_CLI)) {
            $stale = self::cached_detection(true);
            return is_array($stale) ? $stale : self::empty_detection(AdminLanguage::text('csmap_not_run_admin'));
        }

        if (self::$detectionRunning) {
            return self::empty_detection(AdminLanguage::text('csmap_detection_running'));
        }

        self::$detectionRunning = true;
        $started = microtime(true);
        $checked = 0;
        $lastMessage = AdminLanguage::text('csmap_none_found');
        $attempts = [];

        try {
            foreach (self::candidate_records() as $candidate) {
                if ((microtime(true) - $started) > self::MAX_PROBE_SECONDS) {
                    $lastMessage = AdminLanguage::text('csmap_time_limit');
                    break;
                }

                $checked++;
                $validation = self::validate_sitemap_url((string) $candidate['url']);
                $attempts[] = self::diagnostic_attempt((string) $candidate['source'], (string) $candidate['url'], $validation);
                if (!empty($validation['ok'])) {
                    $result = [
                        'source' => self::source_for_url((string) ($validation['url'] ?? $candidate['url']), (string) $candidate['source']),
                        'url' => (string) ($validation['url'] ?? $candidate['url']),
                        'ok' => true,
                        'http_code' => (int) ($validation['http_code'] ?? 200),
                        'content_type' => (string) ($validation['content_type'] ?? ''),
                        'root' => (string) ($validation['root'] ?? ''),
                        'parser' => (string) ($validation['parser'] ?? ''),
                        'message' => (string) ($validation['message'] ?? AdminLanguage::text('csmap_verified')),
                        'checked_at' => self::now_mysql(),
                        'checked_at_unix' => time(),
                        'candidates_checked' => $checked,
                        'attempts' => $attempts,
                    ];
                    update_option(self::DETECTION_OPTION, $result, false);
                    self::$requestDetection = $result;
                    return $result;
                }
                $lastMessage = (string) ($validation['message'] ?? $lastMessage);
            }
        } finally {
            self::$detectionRunning = false;
        }

        $result = self::empty_detection($lastMessage);
        $result['checked_at'] = self::now_mysql();
        $result['checked_at_unix'] = time();
        $result['candidates_checked'] = $checked;
        $result['attempts'] = $attempts;
        update_option(self::DETECTION_OPTION, $result, false);
        self::$requestDetection = $result;
        return $result;
    }

    /**
     * @return array<mixed>
     */
    public static function effective(bool $forceDetection = false): array
    {
        if (!self::enabled()) {
            return ['enabled'=>false,'mode'=>self::mode(),'source'=>'disabled','url'=>'','generate'=>false,'detection'=>self::detect_existing($forceDetection)];
        }

        $mode = self::mode();
        if ($mode === 'custom') {
            $detection = self::cached_detection(true);
            $detection = $detection ? $detection : self::empty_detection(AdminLanguage::text('csmap_custom_no_detection'));
            return [
                'enabled'=>true,
                'mode'=>$mode,
                'source'=>'pirat',
                'url'=>Helpers::current_site_url('/'.self::INDEX_FILE),
                'generate'=>true,
                'detection'=>$detection,
            ];
        }

        $existing = self::detect_existing($forceDetection);
        if ($mode === 'existing') {
            return [
                'enabled'=>true,
                'mode'=>$mode,
                'source'=>(string) ($existing['source'] ?? 'none'),
                'url'=>(string) ($existing['url'] ?? ''),
                'generate'=>false,
                'detection'=>$existing,
            ];
        }

        if (!empty($existing['ok']) && !empty($existing['url'])) {
            return [
                'enabled'=>true,
                'mode'=>$mode,
                'source'=>(string) $existing['source'],
                'url'=>(string) $existing['url'],
                'generate'=>false,
                'detection'=>$existing,
            ];
        }

        return [
            'enabled'=>true,
            'mode'=>$mode,
            'source'=>'pirat',
            'url'=>Helpers::current_site_url('/'.self::INDEX_FILE),
            'generate'=>true,
            'detection'=>$existing,
        ];
    }

    /**
     * Validate one sitemap candidate without following redirects to another host.
      * @return array<mixed>
*/
    public static function validate_sitemap_url(string $url): array
    {
        $url = self::normalize_candidate_url($url);
        if ($url === '' || !self::same_site_url($url)) {
            return self::validation_result(false, $url, 0, '', '', '', 0, AdminLanguage::text('csmap_invalid_same_site'));
        }

        $current = $url;
        for ($redirects = 0; $redirects <= 3; $redirects++) {
            $response = wp_safe_remote_get($current, [
                'timeout' => self::PROBE_TIMEOUT,
                'redirection' => 0,
                'reject_unsafe_urls' => true,
                'limit_response_size' => self::PROBE_BODY_LIMIT,
                'user-agent' => 'P-I-R-@-T AI Discovery Toolkit/' . (defined('AIST_VERSION') ? AIST_VERSION : 'unknown'),
                'headers' => ['X-AIST-Sitemap-Probe' => '1', 'Accept' => 'application/xml,text/xml,text/plain;q=0.9,*/*;q=0.1'],
            ]);

            if (is_wp_error($response)) {
                return self::validation_result(false, $current, 0, '', '', '', $redirects, AdminLanguage::text('csmap_load_failed_prefix') . $response->get_error_message());
            }

            $code = (int) wp_remote_retrieve_response_code($response);
            $contentType = self::normalize_content_type(wp_remote_retrieve_header($response, 'content-type'));
            if (in_array($code, [301,302,303,307,308], true)) {
                $locationHeader = wp_remote_retrieve_header($response, 'location');
                $location = trim(is_array($locationHeader) ? (string) ($locationHeader[0] ?? '') : $locationHeader);
                $next = self::resolve_redirect_url($current, $location);
                if ($next === '' || !self::same_site_url($next)) {
                    return self::validation_result(false, $current, $code, $contentType, '', '', $redirects, AdminLanguage::text('csmap_redirect_invalid'));
                }
                $current = $next;
                continue;
            }

            if ($code !== 200) {
                return self::validation_result(false, $current, $code, $contentType, '', '', $redirects, AdminLanguage::text('csmap_http_prefix') . $code . AdminLanguage::text('csmap_http_suffix'));
            }

            $body = (string) wp_remote_retrieve_body($response);
            $inspection = self::inspect_xml_root($body);
            $root = (string) ($inspection['root'] ?? '');
            $parser = (string) ($inspection['parser'] ?? '');
            if ($root === '') {
                $reason = trim((string) ($inspection['message'] ?? ''));
                if ($reason === '') $reason = AdminLanguage::text('csmap_not_xml_root');
                return self::validation_result(false, $current, $code, $contentType, '', $parser, $redirects, $reason);
            }

            return self::validation_result(
                true,
                self::normalize_candidate_url($current),
                $code,
                $contentType,
                $root,
                $parser,
                $redirects,
                AdminLanguage::text('csmap_verified_detail_prefix') . $root . AdminLanguage::text('csmap_parser_infix') . $parser . ').'
            );
        }

        return self::validation_result(false, $current, 0, '', '', '', 4, AdminLanguage::text('csmap_redirect_limit'));
    }

    /**
     * @return array<mixed>
     */
    private static function validation_result(bool $ok, string $url, int $httpCode, string $contentType, string $root, string $parser, int $redirects, string $message): array
    {
        return [
            'ok' => $ok,
            'url' => $url,
            'http_code' => $httpCode,
            'content_type' => $contentType,
            'root' => $root,
            'parser' => $parser,
            'redirects' => max(0, $redirects),
            'message' => $message,
        ];
    }

    /**
     * @param array<mixed> $validation
     * @return array<mixed>
     */
    private static function diagnostic_attempt(string $source, string $requestedUrl, array $validation): array
    {
        return [
            'source' => sanitize_key($source),
            'requested_url' => self::normalize_candidate_url($requestedUrl),
            'url' => self::normalize_candidate_url((string) ($validation['url'] ?? $requestedUrl)),
            'ok' => !empty($validation['ok']),
            'http_code' => (int) ($validation['http_code'] ?? 0),
            'content_type' => (string) ($validation['content_type'] ?? ''),
            'root' => (string) ($validation['root'] ?? ''),
            'parser' => (string) ($validation['parser'] ?? ''),
            'redirects' => (int) ($validation['redirects'] ?? 0),
            'message' => (string) ($validation['message'] ?? ''),
        ];
    }

    /**
     * Normalize a response Content-Type header. WordPress normally returns a
     * string, but some transports can expose repeated headers as an array.
     *
     * @param mixed $value
     */
    private static function normalize_content_type($value): string
    {
        if (is_array($value)) $value = implode(', ', array_map('strval', $value));
        if (!is_scalar($value)) $value = '';
        $value = (string) $value;
        $value = trim(preg_replace('/[\x00-\x1F\x7F]+/', '', $value) ?? $value);
        return function_exists('mb_substr') ? (string) mb_substr($value, 0, 160) : substr($value, 0, 160);
    }

    /**
     * @return array<mixed>
     */
    private static function candidate_records(): array
    {
        $records = [];
        $seen = [];

        $add = static function (string $source, string $url) use (&$records, &$seen): void {
            $url = self::normalize_candidate_url($url);
            if ($url === '' || !self::same_site_url($url) || self::excluded_discovery_sitemap($url)) return;
            $key = strtolower($url);
            if (isset($seen[$key])) return;
            $seen[$key] = true;
            $records[] = ['source'=>$source,'url'=>$url];
        };

        foreach (self::robots_sitemap_candidates() as $url) $add('robots', $url);
        foreach (self::existing_candidates() as $source => $url) $add((string) $source, (string) $url);

        $filtered = apply_filters('aist_classic_sitemap_candidates', $records);
        if (!is_array($filtered)) return $records;

        // Re-validate values returned by third-party filters. A malformed record
        // must not trigger warnings, off-site probes or duplicate requests.
        $safe = [];
        $safeSeen = [];
        foreach ($filtered as $record) {
            if (!is_array($record)) continue;
            $rawSource = $record['source'] ?? 'custom';
            $rawUrl = $record['url'] ?? '';
            if (!is_scalar($rawSource) || !is_scalar($rawUrl)) continue;
            $source = sanitize_key((string) $rawSource);
            if ($source === '') $source = 'custom';
            $url = self::normalize_candidate_url((string) $rawUrl);
            if ($url === '' || !self::same_site_url($url) || self::excluded_discovery_sitemap($url)) continue;
            $key = strtolower($url);
            if (isset($safeSeen[$key])) continue;
            $safeSeen[$key] = true;
            $safe[] = ['source'=>$source, 'url'=>$url];
        }
        return $safe;
    }

    /**
     * @return array<mixed>
     */
    private static function robots_sitemap_candidates(): array
    {
        if (self::is_probe_request()) return [];

        $content = '';
        $physical = Robots::root_path();
        if ( '' !== $physical && is_file($physical) && is_readable($physical) ) {
            $handle = \AIST\Support\Filesystem::open($physical, 'rb');
            if (is_resource($handle)) {
                $content = (string) \AIST\Support\Filesystem::read($handle, 262144);
                \AIST\Support\Filesystem::close($handle);
            }
        } else {
            $url = self::normalize_candidate_url(home_url('/robots.txt'));
            if ($url !== '') {
                $response = wp_safe_remote_get($url, [
                    'timeout'=>self::PROBE_TIMEOUT,
                    'redirection'=>0,
                    'reject_unsafe_urls'=>true,
                    'limit_response_size'=>262144,
                    'headers'=>['X-AIST-Sitemap-Probe'=>'1','Accept'=>'text/plain,*/*;q=0.1'],
                ]);
                if (!is_wp_error($response) && (int) wp_remote_retrieve_response_code($response) === 200) {
                    $content = (string) wp_remote_retrieve_body($response);
                }
            }
        }

        if ($content === '') return [];
        preg_match_all('/^\s*Sitemap\s*:\s*(\S+)\s*$/mi', $content, $matches);
        $urls = [];
        foreach ($matches[1] as $url) {
            $url = self::normalize_candidate_url(html_entity_decode((string) $url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($url !== '' && self::same_site_url($url) && !self::excluded_discovery_sitemap($url)) $urls[] = $url;
            if (count($urls) >= 20) break;
        }
        return array_values(array_unique($urls));
    }

    /**
     * Inspect only the XML prolog and the first element. External entities are never
     * loaded. XMLReader is preferred when available; a bounded tokenizer keeps the
     * detector functional on hosts where the XML extension is not installed.
      * @return array<mixed>
*/
    private static function inspect_xml_root(string $body): array
    {
        $tokenizerBody = self::xml_prefix_as_utf8($body);
        $tokenizerBody = ltrim($tokenizerBody);
        if ($tokenizerBody === '') return ['root'=>'','parser'=>'none','message'=>AdminLanguage::text('csmap_empty_response')];
        if (preg_match('/^(?:<!doctype\s+html|<html\b)/i', $tokenizerBody)) {
            return ['root'=>'','parser'=>'html-guard','message'=>AdminLanguage::text('csmap_html_response')];
        }

        if (class_exists('XMLReader')) {
            $previous = function_exists('libxml_use_internal_errors') ? libxml_use_internal_errors(true) : null;
            if (function_exists('libxml_clear_errors')) libxml_clear_errors();
            $reader = new \XMLReader();
            $options = 0;
            foreach (['LIBXML_NONET','LIBXML_COMPACT','LIBXML_NOERROR','LIBXML_NOWARNING'] as $constant) {
                if (defined($constant)) $options |= constant($constant);
            }
            try {
                if ((bool) \AIST\Support\SafeCall::invoke(static fn() => $reader->XML($body, null, $options), false)) {
                    while ((bool) \AIST\Support\SafeCall::invoke(static fn() => $reader->read(), false)) {
                        if ($reader->nodeType === \XMLReader::DOC_TYPE) {
                            return ['root'=>'','parser'=>'xmlreader','message'=>AdminLanguage::text('csmap_doctype_forbidden')];
                        }
                        if ($reader->nodeType !== \XMLReader::ELEMENT) continue;
                        $root = strtolower((string) $reader->localName);
                        if (in_array($root, ['sitemapindex','urlset'], true)) {
                            return ['root'=>$root,'parser'=>'xmlreader','message'=>''];
                        }
                        return ['root'=>'','parser'=>'xmlreader','message'=>AdminLanguage::text('csmap_root_prefix') . $root . AdminLanguage::text('csmap_root_suffix')];
                    }
                }
            } catch (\Throwable $e) {
                // Continue with the bounded tokenizer. It only needs the first tag
                // and also works with a response truncated by limit_response_size.
            } finally {
                \AIST\Support\SafeCall::invoke(static fn() => $reader->close(), false);
                if (function_exists('libxml_clear_errors')) libxml_clear_errors();
                if ($previous !== null && function_exists('libxml_use_internal_errors')) libxml_use_internal_errors($previous);
            }
        }

        return self::inspect_xml_root_with_tokenizer($tokenizerBody);
    }

    /**
     * @return array<mixed>
     */
    private static function inspect_xml_root_with_tokenizer(string $body): array
    {
        $scan = substr($body, 0, 131072);
        $length = strlen($scan);
        $offset = 0;

        while ($offset < $length) {
            $offset += strspn($scan, " \t\r\n", $offset);
            if ($offset >= $length) break;

            if (substr($scan, $offset, 2) === '<?') {
                $end = strpos($scan, '?>', $offset + 2);
                if ($end === false) return ['root'=>'','parser'=>'tokenizer','message'=>AdminLanguage::text('csmap_unclosed_pi')];
                $offset = $end + 2;
                continue;
            }

            if (substr($scan, $offset, 4) === '<!--') {
                $end = strpos($scan, '-->', $offset + 4);
                if ($end === false) return ['root'=>'','parser'=>'tokenizer','message'=>AdminLanguage::text('csmap_unclosed_comment')];
                $offset = $end + 3;
                continue;
            }

            if (strncasecmp(substr($scan, $offset, 9), '<!DOCTYPE', 9) === 0) {
                return ['root'=>'','parser'=>'tokenizer','message'=>AdminLanguage::text('csmap_doctype_forbidden')];
            }

            $fragment = substr($scan, $offset);
            if (!preg_match('/\A<([A-Za-z_][A-Za-z0-9_.-]*(?::[A-Za-z_][A-Za-z0-9_.-]*)?)(?=[\s\/>])/A', $fragment, $match)) {
                return ['root'=>'','parser'=>'tokenizer','message'=>AdminLanguage::text('csmap_unexpected_before_root')];
            }

            $qualified = strtolower((string) $match[1]);
            $parts = explode(':', $qualified);
            $root = (string) end($parts);
            if (in_array($root, ['sitemapindex','urlset'], true)) {
                return ['root'=>$root,'parser'=>'tokenizer','message'=>''];
            }
            return ['root'=>'','parser'=>'tokenizer','message'=>AdminLanguage::text('csmap_root_prefix') . $root . AdminLanguage::text('csmap_root_suffix')];
        }

        return ['root'=>'','parser'=>'tokenizer','message'=>AdminLanguage::text('csmap_root_not_found_128kb')];
    }

    /**
     * Return a UTF-8 view of the beginning of an XML response for the bounded
     * tokenizer. XMLReader still receives the original bytes (including BOM),
     * so it can perform its own standards-compliant encoding detection.
     */
    private static function xml_prefix_as_utf8(string $body): string
    {
        if (str_starts_with($body, "\xEF\xBB\xBF")) return substr($body, 3);

        $encodings = [
            "\x00\x00\xFE\xFF" => 'UTF-32BE',
            "\xFF\xFE\x00\x00" => 'UTF-32LE',
            "\xFE\xFF" => 'UTF-16BE',
            "\xFF\xFE" => 'UTF-16LE',
        ];
        foreach ($encodings as $bom => $encoding) {
            if (!str_starts_with($body, $bom)) continue;
            $bytes = substr($body, strlen($bom));
            if (function_exists('iconv')) {
                $converted = \AIST\Support\SafeCall::invoke(static fn() => iconv($encoding, 'UTF-8//IGNORE', $bytes), false);
                if (is_string($converted) && $converted !== '') return $converted;
            }
            if (function_exists('mb_convert_encoding')) {
                $converted = \AIST\Support\SafeCall::invoke(static fn() => mb_convert_encoding($bytes, 'UTF-8', $encoding), false);
                if (is_string($converted) && $converted !== '') return $converted;
            }
            return '';
        }
        return $body;
    }

    private static function resolve_redirect_url(string $base, string $location): string
    {
        $location = trim($location);
        if ($location === '') return '';
        if (preg_match('#^https?://#i', $location)) return self::normalize_candidate_url($location);

        $parts = wp_parse_url($base);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) return '';
        $origin = strtolower((string) $parts['scheme']).'://'.(string) $parts['host'];
        if (!empty($parts['port'])) $origin .= ':'.(int) $parts['port'];

        if (str_starts_with($location, '//')) return self::normalize_candidate_url(strtolower((string) $parts['scheme']).':'.$location);
        if (str_starts_with($location, '/')) return self::normalize_candidate_url($origin.$location);

        $path = (string) ($parts['path'] ?? '/');
        $directory = preg_replace('#/[^/]*$#', '/', $path);
        $directory = $directory ? $directory : '/';
        return self::normalize_candidate_url($origin.$directory.$location);
    }

    private static function normalize_candidate_url(string $url): string
    {
        $url = trim(esc_url_raw($url));
        return $url === '' ? '' : rtrim($url, "/ \t\n\r\0\x0B");
    }

    private static function same_site_url(string $url): bool
    {
        $home = wp_parse_url(home_url('/'));
        $candidate = wp_parse_url($url);
        if (!is_array($home) || !is_array($candidate)) return false;
        $scheme = strtolower((string) ($candidate['scheme'] ?? ''));
        if (!in_array($scheme, ['http','https'], true)) return false;
        if (!empty($candidate['user']) || !empty($candidate['pass'])) return false;
        $homeHost = strtolower((string) ($home['host'] ?? ''));
        $candidateHost = strtolower((string) ($candidate['host'] ?? ''));
        if ($homeHost === '' || $homeHost !== $candidateHost) return false;

        $homeScheme = strtolower((string) ($home['scheme'] ?? 'https'));
        $homePort = isset($home['port']) ? (int) $home['port'] : ($homeScheme === 'http' ? 80 : 443);
        $candidatePort = isset($candidate['port']) ? (int) $candidate['port'] : ($scheme === 'http' ? 80 : 443);
        return $homePort === $candidatePort;
    }

    private static function excluded_discovery_sitemap(string $url): bool
    {
        $path = strtolower((string) wp_parse_url($url, PHP_URL_PATH));
        $file = basename($path);
        if ($file === strtolower(self::INDEX_FILE)) return true;
        if (str_starts_with($file, 'pirat-sitemap-')) return true;
        return in_array($file, ['ai-sitemap.xml','ai-index.xml','ai-products.xml','ai-categories.xml','ai-pages.xml','ai-posts.xml','ai-faq.xml'], true);
    }

    private static function source_for_url(string $url, string $fallback): string
    {
        $path = strtolower((string) wp_parse_url($url, PHP_URL_PATH));
        $file = basename($path);
        if ($file === 'wp-sitemap.xml') return 'wordpress';
        if ($file === 'sitemaps.xml' && self::seopress_active()) return 'seopress';
        if ($file === 'sitemap.xml' && self::aioseo_active()) return 'aioseo';
        if ($file === 'sitemap_index.xml') {
            if (self::rank_math_active()) return 'rank_math';
            if (self::yoast_active()) return 'yoast';
        }
        if ($fallback === 'robots') return 'robots';
        return 'detected';
    }

    /**
     * @return array<mixed>|null
     */
    private static function cached_detection(bool $allowExpired): ?array
    {
        $cache = get_option(self::DETECTION_OPTION, []);
        if (!is_array($cache) || !isset($cache['checked_at_unix'])) return null;
        if (!empty($cache['url']) && !self::same_site_url((string) $cache['url'])) return null;
        if (!$allowExpired && (time() - (int) $cache['checked_at_unix']) > self::DETECTION_TTL) return null;
        return array_merge(self::empty_detection(''), $cache);
    }

    /**
     * @return array<mixed>
     */
    private static function empty_detection(string $message): array
    {
        return [
            'source'=>'none',
            'url'=>'',
            'ok'=>false,
            'http_code'=>0,
            'content_type'=>'',
            'root'=>'',
            'parser'=>'',
            'message'=>$message,
            'checked_at'=>'',
            'checked_at_unix'=>0,
            'candidates_checked'=>0,
            'attempts'=>[],
        ];
    }

    private static function is_probe_request(): bool
    {
        $value = isset($_SERVER[self::PROBE_HEADER])
            ? sanitize_text_field((string) wp_unslash($_SERVER[self::PROBE_HEADER]))
            : '';
        return hash_equals('1', trim($value));
    }

    private static function now_mysql(): string
    {
        return function_exists('current_time') ? (string) current_time('mysql') : gmdate('Y-m-d H:i:s');
    }

    private static function rank_math_active(): bool { return defined('RANK_MATH_VERSION') || class_exists('RankMath'); }
    private static function yoast_active(): bool { return defined('WPSEO_VERSION') || class_exists('WPSEO_Options'); }
    private static function seopress_active(): bool { return defined('SEOPRESS_VERSION') || defined('SEOPRESS_PRO_VERSION'); }
    private static function aioseo_active(): bool { return defined('AIOSEO_VERSION') || class_exists('AIOSEO\\Plugin\\AIOSEO'); }

    private static function wordpress_sitemaps_enabled(): bool
    {
        if (!function_exists('wp_sitemaps_get_server')) return true;
        return wp_sitemaps_get_server()->sitemaps_enabled();
    }

    /**
     * @return array<mixed>
     */
    public static function generate(): array
    {
        $effective=self::effective(true);
        if (!$effective['enabled']) { self::cleanup(); return $effective + ['generated'=>false,'parts'=>0,'urls'=>0]; }
        if (!$effective['generate']) { self::cleanup(); return $effective + ['generated'=>false,'parts'=>0,'urls'=>0]; }

        self::cleanup();
        $parts=[]; $total=0;
        foreach (self::post_types() as $postType) {
            $result=self::write_group($postType, self::post_entries($postType));
            $parts=array_merge($parts,$result['files']); $total += $result['urls'];
        }
        foreach (self::taxonomies() as $taxonomy) {
            $result=self::write_group('taxonomy-'.$taxonomy, self::term_entries($taxonomy));
            $parts=array_merge($parts,$result['files']); $total += $result['urls'];
        }
        self::write_index($parts);
        update_option('aist_classic_sitemap_status', ['generated_at'=>current_time('mysql'),'parts'=>count($parts),'urls'=>$total,'source'=>'pirat','url'=>$effective['url']], false);
        Logger::info('Classic XML sitemap generated.', ['parts'=>count($parts),'urls'=>$total]);
        return $effective + ['generated'=>true,'parts'=>count($parts),'urls'=>$total];
    }

    /**
     * @return array<mixed>
     */
    private static function post_types(): array
    {
        $types=get_post_types(['public'=>true], 'names');
        unset($types['attachment']);
        return array_values(array_filter($types, static fn($t)=>post_type_exists($t)));
    }

    /**
     * @return array<mixed>
     */
    private static function taxonomies(): array
    {
        $taxes=get_taxonomies(['public'=>true], 'names');
        return array_values(array_filter($taxes, static fn($t)=>taxonomy_exists($t)));
    }

    private static function post_entries(string $postType): \Generator
    {
        $page=1; $batch=max(25,min(500,(int)get_option('aist_batch_size',100)));
        do {
            $q=new \WP_Query([
                'post_type'=>$postType,
                'post_status'=>'publish',
                'posts_per_page'=>$batch,
                'paged'=>$page,
                'orderby'=>'ID',
                'order'=>'ASC',
                'no_found_rows'=>true,
                'ignore_sticky_posts'=>true,
                'suppress_filters'=>false,
                'update_post_meta_cache'=>true,
                'update_post_term_cache'=>false,
            ]);
            $posts=is_array($q->posts)?$q->posts:[];
            $fetched=count($posts);
            foreach ($posts as $post) {
                if (!$post instanceof \WP_Post) continue;
                $id=(int)$post->ID; if ($id<1 || !self::post_indexable($id)) continue;
                $url=(string) get_permalink($post); if ($url==='') continue;
                $canonical=self::post_canonical($id,$url); if (!self::canonical_allowed($canonical)) continue;
                yield ['loc'=>$canonical,'lastmod'=>get_post_modified_time('c',true,$post)];
            }
            $page++;
        } while ($fetched===$batch);
        wp_reset_postdata();
    }

    private static function term_entries(string $taxonomy): \Generator
    {
        $offset=0; $batch=max(25,min(500,(int)get_option('aist_batch_size',100)));
        do {
            $terms=get_terms(['taxonomy'=>$taxonomy,'hide_empty'=>true,'number'=>$batch,'offset'=>$offset,'orderby'=>'term_id','order'=>'ASC']);
            if (is_wp_error($terms)) break;
            $fetched=count($terms);
            foreach ($terms as $term) {
                if (!self::term_indexable((int)$term->term_id,$taxonomy)) continue;
                $url=get_term_link($term); if (is_wp_error($url) || !self::canonical_allowed($url)) continue;
                yield ['loc'=>$url,'lastmod'=>''];
            }
            $offset += $batch;
        } while ($fetched===$batch);
    }

    private static function post_indexable(int $id): bool
    {
        if (get_post_status($id)!=='publish' || post_password_required($id)) return false;
        $yoast=strtolower((string)get_post_meta($id,'_yoast_wpseo_meta-robots-noindex',true));
        if (in_array($yoast,['1','noindex'],true)) return false;
        $rank=strtolower((string)get_post_meta($id,'rank_math_robots',true));
        if (str_contains($rank,'noindex')) return false;
        $aio=strtolower((string)get_post_meta($id,'_aioseo_robots_noindex',true));
        if (in_array($aio,['1','on','yes'],true)) return false;
        return (bool) apply_filters('aist_classic_sitemap_post_indexable', true, $id);
    }

    private static function term_indexable(int $id,string $taxonomy): bool
    {
        $yoast=strtolower((string)get_term_meta($id,'wpseo_noindex',true));
        if (in_array($yoast,['1','noindex'],true)) return false;
        $rank=strtolower((string)get_term_meta($id,'rank_math_robots',true));
        if (str_contains($rank,'noindex')) return false;
        return (bool) apply_filters('aist_classic_sitemap_term_indexable', true, $id, $taxonomy);
    }


    private static function post_canonical(int $id, string $fallback): string
    {
        foreach (['_yoast_wpseo_canonical', 'rank_math_canonical_url', '_aioseo_canonical_url'] as $key) {
            $value=trim((string)get_post_meta($id,$key,true));
            if ($value!=='') return esc_url_raw($value);
        }
        return esc_url_raw($fallback);
    }

    private static function canonical_allowed(string $url): bool
    {
        $homeHost=strtolower((string)wp_parse_url(home_url('/'),PHP_URL_HOST));
        $host=strtolower((string)wp_parse_url($url,PHP_URL_HOST));
        return $url!=='' && $homeHost!=='' && $host===$homeHost && (bool)apply_filters('aist_classic_sitemap_url_allowed',true,$url);
    }

    /**
     * @param iterable<mixed> $entries
     * @return array<mixed>
     */
    private static function write_group(string $group, iterable $entries): array
    {
        $slug=sanitize_key(str_replace('_','-',$group));
        $limit=self::sanitize_urls_per_file(get_option('aist_classic_sitemap_urls_per_file',5000));
        $files=[]; $part=1; $count=0; $total=0;
        $header='<?xml version="1.0" encoding="UTF-8"?>'.PHP_EOL.'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.PHP_EOL;
        $footer='</urlset>'.PHP_EOL; $buffer=$header;
        foreach ($entries as $entry) {
            $xml="  <url>\n    <loc>".esc_url((string)$entry['loc'])."</loc>\n";
            if (!empty($entry['lastmod'])) $xml.='    <lastmod>'.esc_html((string)$entry['lastmod'])."</lastmod>\n";
            $xml.="  </url>\n";
            if ($count>0 && ($count >= $limit || strlen($buffer)+strlen($xml)+strlen($footer)>self::MAX_BYTES)) {
                $filename=self::PART_PREFIX.$slug.'-'.$part.'.xml'; self::write_xml($filename,$buffer.$footer); $files[]=$filename; $part++; $count=0; $buffer=$header;
            }
            $buffer.=$xml; $count++; $total++;
        }
        if ($count>0) { $filename=self::PART_PREFIX.$slug.'-'.$part.'.xml'; self::write_xml($filename,$buffer.$footer); $files[]=$filename; }
        return ['files'=>$files,'urls'=>$total];
    }

    /**
     * @param array<mixed> $parts
     */
    private static function write_index(array $parts): void
    {
        $xml='<?xml version="1.0" encoding="UTF-8"?>'.PHP_EOL.'<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.PHP_EOL;
        $lastmod=gmdate('c');
        foreach ($parts as $file) $xml.="  <sitemap>\n    <loc>".esc_url(Helpers::current_site_url('/'.$file))."</loc>\n    <lastmod>".esc_html($lastmod)."</lastmod>\n  </sitemap>\n";
        $xml.='</sitemapindex>'.PHP_EOL; self::write_xml(self::INDEX_FILE,$xml);
        if (Helpers::root_files_allowed(self::INDEX_FILE)) Helpers::write_root_file(self::INDEX_FILE,$xml);
    }

    private static function write_xml(string $filename,string $xml): void
    {
        $xml=Helpers::sanitize_xml_content($xml);
        $validation=Validator::validate_xml_string_detailed($xml);
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is not HTML output; presentation boundaries escape it.
        if (!$validation['ok']) throw new \RuntimeException('Invalid classic sitemap XML: '.$filename.' – '.$validation['message']);
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is not HTML output; presentation boundaries escape it.
        if (!PublicExports::write($filename,$xml)) throw new \RuntimeException('Cannot write classic sitemap file: '.$filename);
    }

    public static function cleanup(): void
    {
        foreach ((array)\AIST\Support\Filesystem::glob(trailingslashit(Helpers::storage_dir()).self::PART_PREFIX.'*.xml') as $path) if (is_file($path)) \AIST\Support\Filesystem::delete($path);
        $index=trailingslashit(Helpers::storage_dir()).self::INDEX_FILE; if (is_file($index)) \AIST\Support\Filesystem::delete($index);
		// Never delete a physical public sitemap without proof this plugin owns it.
		// Virtual routes are the default; third-party files remain untouched.
    }

    /**
     * @return array<mixed>
     */
    public static function dynamic_files(): array
    {
        $files=[]; foreach ((array)\AIST\Support\Filesystem::glob(trailingslashit(Helpers::storage_dir()).self::PART_PREFIX.'*.xml') as $path) if (is_file($path)) $files[]=basename($path);
        natsort($files); return array_values($files);
    }
    public static function is_dynamic_filename(string $filename): bool { return (bool)preg_match('/^pirat-sitemap-[a-z0-9-]+-[1-9][0-9]*\\.xml$/',$filename); }
    public static function edition(): string { return 'free'; }
}
