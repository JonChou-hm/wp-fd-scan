<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
namespace AIST\Services;

use AIST\Core\DetectorProviderRegistry;
use AIST\Support\Helpers;

if (!defined('ABSPATH')) {
    exit;
}

final class Detector
{
    private static ?Detector $instance = null;
    private const MAX_URI_BUCKETS_PER_DAY = 500;

    public static function instance(): Detector
    {
        return self::$instance ??= new self();
    }

    private function __construct()
    {
        // Track at shutdown so the final HTTP status is available. This remains
        // fully local and does not add a database write for each request.
        add_action('shutdown', [self::class, 'maybe_track'], PHP_INT_MAX);
    }

    /**
     * @return array<mixed>
     */
    public static function known_bots(): array
    {
        return AgentCatalog::knownBots();
    }

    /**
     * @return array<mixed>|null
     */
    public static function detect_details(string $user_agent): ?array
    {
        return AgentCatalog::detect($user_agent);
    }

    public static function detect_bot(string $user_agent): ?string
    {
        $details = self::detect_details($user_agent);
        return is_array($details) ? (string) ($details['label'] ?? '') : null;
    }

    public static function maybe_track(): void
    {
        if (is_admin() || wp_doing_ajax() || wp_doing_cron()) {
            return;
        }

        if ((int) get_option('aist_detector_enabled', 0) !== 1) {
            return;
        }

        $ua = isset($_SERVER['HTTP_USER_AGENT'])
            ? sanitize_textarea_field((string) wp_unslash($_SERVER['HTTP_USER_AGENT']))
            : '';
        $detected = self::detect_details($ua);
        $bot = is_array($detected) ? trim((string) ($detected['label'] ?? '')) : '';

        if ($bot === '' || !Helpers::ensure_storage_dir()) {
            return;
        }

        $slug = sanitize_title($bot);
        $filename = 'crawler-' . $slug . '.json';
        $path = Helpers::log_path($filename);
        $lockPath = $path . '.lock';
        $lock = \AIST\Support\Filesystem::open($lockPath, 'c');

        if (!is_resource($lock) || !\AIST\Support\Filesystem::lock($lock, LOCK_EX)) {
            if (is_resource($lock)) {
                \AIST\Support\Filesystem::close($lock);
            }
            return;
        }

        try {
            $data = [];
            if (is_file($path) && is_readable($path)) {
                $decoded = json_decode((string) \AIST\Support\Filesystem::readFile($path), true);
                if (is_array($decoded)) {
                    $data = $decoded;
                }
            }

            $today = current_time('Y-m-d');
            $now = current_time('mysql');
            $requestUri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field((string) wp_unslash($_SERVER['REQUEST_URI'])) : '/';
            $uri = self::normalize_request_uri($requestUri);
            $status = (int) http_response_code();
            if ($status < 100 || $status > 599) {
                $status = 200;
            }

            $day = isset($data[$today]) && is_array($data[$today]) ? $data[$today] : [];
            $day['hits'] = max(0, (int) ($day['hits'] ?? 0)) + 1;
            $day['last_uri'] = $uri;
            $day['updated_at'] = $now;
            $day['first_seen'] = trim((string) ($day['first_seen'] ?? '')) !== '' ? (string) $day['first_seen'] : $now;
            $day['last_seen'] = $now;
            $matchedPattern = trim((string) ($detected['matched_pattern'] ?? ''));
            if ($matchedPattern !== '') {
                $dayPatterns = isset($day['matched_patterns']) && is_array($day['matched_patterns']) ? $day['matched_patterns'] : [];
                $dayPatterns[$matchedPattern] = max(0, (int) ($dayPatterns[$matchedPattern] ?? 0)) + 1;
                ksort($dayPatterns, SORT_NATURAL | SORT_FLAG_CASE);
                $day['matched_patterns'] = $dayPatterns;
            }
            $day['identification_basis'] = 'user_agent_only';

            $statusCodes = isset($day['status_codes']) && is_array($day['status_codes']) ? $day['status_codes'] : [];
            $statusKey = (string) $status;
            $statusCodes[$statusKey] = max(0, (int) ($statusCodes[$statusKey] ?? 0)) + 1;
            ksort($statusCodes, SORT_NATURAL);
            $day['status_codes'] = $statusCodes;

            $uriStats = isset($day['uri_stats']) && is_array($day['uri_stats']) ? $day['uri_stats'] : [];
            $bucket = $uri;
            if (!isset($uriStats[$bucket]) && count($uriStats) >= self::MAX_URI_BUCKETS_PER_DAY) {
                $bucket = '__other__';
            }
            $entry = isset($uriStats[$bucket]) && is_array($uriStats[$bucket]) ? $uriStats[$bucket] : [];
            $entry['hits'] = max(0, (int) ($entry['hits'] ?? 0)) + 1;
            $entry['first_seen'] = trim((string) ($entry['first_seen'] ?? '')) !== '' ? (string) $entry['first_seen'] : $now;
            $entry['last_seen'] = $now;
            if ($matchedPattern !== '') {
                $entryPatterns = isset($entry['matched_patterns']) && is_array($entry['matched_patterns']) ? $entry['matched_patterns'] : [];
                $entryPatterns[$matchedPattern] = max(0, (int) ($entryPatterns[$matchedPattern] ?? 0)) + 1;
                ksort($entryPatterns, SORT_NATURAL | SORT_FLAG_CASE);
                $entry['matched_patterns'] = $entryPatterns;
            }
            $entry['identification_basis'] = 'user_agent_only';
            $entryStatus = isset($entry['status_codes']) && is_array($entry['status_codes']) ? $entry['status_codes'] : [];
            $entryStatus[$statusKey] = max(0, (int) ($entryStatus[$statusKey] ?? 0)) + 1;
            ksort($entryStatus, SORT_NATURAL);
            $entry['status_codes'] = $entryStatus;
            $uriStats[$bucket] = $entry;
            $day['uri_stats'] = $uriStats;

            $data[$today] = $day;
            $json = wp_json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (is_string($json)) {
                Helpers::write_atomic($filename, $json, true);
            }

            DetectorProviderRegistry::observe($detected, $uri);
        } finally {
            \AIST\Support\Filesystem::lock($lock, LOCK_UN);
            \AIST\Support\Filesystem::close($lock);
        }
    }

    /**
     * Backward-compatible flattened history. New files return one row for each
     * visited URL/day/bot; old files remain readable as one daily row.
      * @return array<mixed>
*/
    public static function history_rows(): array
    {
        Helpers::ensure_storage_dir();
        $rows = [];
        $files = \AIST\Support\Filesystem::glob(trailingslashit(Helpers::logs_dir()) . 'crawler-*.json');

        foreach ($files as $file) {
            if (!is_file($file) || !is_readable($file)) {
                continue;
            }
            $decoded = json_decode((string) \AIST\Support\Filesystem::readFile($file), true);
            if (!is_array($decoded)) {
                continue;
            }

            $bot = self::bot_label_from_file($file);
            foreach ($decoded as $date => $item) {
                if (!is_array($item) || preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $date) !== 1) {
                    continue;
                }

                $uriStats = isset($item['uri_stats']) && is_array($item['uri_stats']) ? $item['uri_stats'] : [];
                if ($uriStats !== []) {
                    foreach ($uriStats as $uri => $stats) {
                        if (!is_array($stats)) {
                            continue;
                        }
                        $rows[] = self::row($bot, (string) $date, $uri === '__other__' ? '' : (string) $uri, $stats, $item);
                    }
                    continue;
                }

                // Legacy format used before URI-level aggregation was added.
                $rows[] = self::row(
                    $bot,
                    (string) $date,
                    (string) ($item['last_uri'] ?? ''),
                    [
                        'hits' => (int) ($item['hits'] ?? 0),
                        'first_seen' => (string) ($item['updated_at'] ?? ''),
                        'last_seen' => (string) ($item['updated_at'] ?? ''),
                        'status_codes' => isset($item['status_codes']) && is_array($item['status_codes']) ? $item['status_codes'] : [],
                    ],
                    $item,
                    true
                );
            }
        }

        usort($rows, static function (array $a, array $b): int {
            $left = (string) ($a['sort_key'] ?? '');
            $right = (string) ($b['sort_key'] ?? '');
            return strcmp($right, $left);
        });

        return $rows;
    }

    /**
     * @return array<mixed>
     */
    public static function get_summary(): array
    {
        return self::history_rows();
    }

    public static function clear_stats(): void
    {
        $files = \AIST\Support\Filesystem::glob(trailingslashit(Helpers::logs_dir()) . 'crawler-*.json');
        foreach ($files as $file) {
            if (is_file($file)) {
                \AIST\Support\Filesystem::delete($file);
                \AIST\Support\Filesystem::delete($file . '.lock');
            }
        }
    }

    /**
     * @param array<mixed> $stats
     * @param array<mixed> $day
     * @return array<mixed>
     */
    private static function row(string $bot, string $date, string $uri, array $stats, array $day, bool $legacyDailyAggregate = false): array
    {
        $updated = trim((string) ($stats['last_seen'] ?? $day['last_seen'] ?? $day['updated_at'] ?? ''));
        $first = trim((string) ($stats['first_seen'] ?? $day['first_seen'] ?? $updated));
        $statusCodes = isset($stats['status_codes']) && is_array($stats['status_codes'])
            ? $stats['status_codes']
            : (isset($day['status_codes']) && is_array($day['status_codes']) ? $day['status_codes'] : []);
        $cleanCodes = [];
        foreach ($statusCodes as $code => $hits) {
            $number = (int) $code;
            $count = max(0, (int) $hits);
            if ($number >= 100 && $number <= 599 && $count > 0) {
                $cleanCodes[(string) $number] = $count;
            }
        }
        ksort($cleanCodes, SORT_NATURAL);

        $meta = AgentCatalog::metadata($bot);
        $matchedPatterns = isset($stats['matched_patterns']) && is_array($stats['matched_patterns'])
            ? $stats['matched_patterns']
            : (isset($day['matched_patterns']) && is_array($day['matched_patterns']) ? $day['matched_patterns'] : []);

        return [
            'bot' => $bot,
            'date' => $date,
            'hits' => max(0, (int) ($stats['hits'] ?? 0)),
            'last_uri' => $uri,
            'updated_at' => $updated,
            'first_seen' => $first,
            'status_codes' => $cleanCodes,
            'agent_type' => (string) ($meta['type'] ?? AgentCatalog::TYPE_PROBABLE),
            'owner' => (string) ($meta['owner'] ?? ''),
            'service' => (string) ($meta['service'] ?? ''),
            'assignment' => (string) ($meta['assignment'] ?? 'unknown'),
            'identification_basis' => (string) ($stats['identification_basis'] ?? $day['identification_basis'] ?? 'user_agent_only'),
            'matched_patterns' => $matchedPatterns,
            'legacy_daily_aggregate' => $legacyDailyAggregate,
            'sort_key' => $date . ' ' . ($updated !== '' ? $updated : '00:00:00') . ' ' . $bot,
        ];
    }

    private static function bot_label_from_file(string $file): string
    {
        $slug = (string) preg_replace('/^crawler-/', '', basename($file, '.json'));
        return AgentCatalog::labelFromSlug($slug);
    }

    private static function normalize_request_uri(string $uri): string
    {
        $uri = wp_check_invalid_utf8($uri, true);
        $uri = preg_replace('/[\x00-\x1F\x7F]/u', '', $uri) ?? '';
        $uri = trim($uri);
        if ($uri === '') {
            return '/';
        }
        if (strlen($uri) > 2048) {
            $uri = substr($uri, 0, 2048);
        }
        return str_starts_with($uri, '/') ? $uri : '/' . ltrim($uri, '/');
    }
}
