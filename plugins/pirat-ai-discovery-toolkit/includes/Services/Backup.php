<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
namespace AIST\Services;

use AIST\Core\AdminLanguage;

use AIST\Support\Helpers;
use AIST\Support\Logger;

if (!defined('ABSPATH')) {
    exit;
}

final class Backup
{
    private const MAX_PLUGIN_LOG_BYTES = 2097152;

    /**
     * @return array<mixed>
     */
    public static function payload(): array
    {
        Helpers::ensure_storage_dir();

        $crawlerFiles = [];
        $totals = [
            'files' => 0,
            'days' => 0,
            'hits' => 0,
        ];

        $files = \AIST\Support\Filesystem::glob(trailingslashit(Helpers::logs_dir()) . 'crawler-*.json');

        foreach ($files as $path) {
            if (!is_file($path) || !is_readable($path)) {
                continue;
            }

            $filename = basename($path);
            $raw = (string) \AIST\Support\Filesystem::readFile($path);
            $decoded = json_decode($raw, true);

            if (is_array($decoded)) {
                $crawlerFiles[$filename] = $decoded;
                $totals['files']++;
                $totals['days'] += count($decoded);

                foreach ($decoded as $day) {
                    if (is_array($day)) {
                        $totals['hits'] += (int) ($day['hits'] ?? 0);
                    }
                }
            } else {
                $crawlerFiles[$filename] = [
                    '_invalid_json' => true,
                    '_raw_base64' => base64_encode($raw),
                ];
                $totals['files']++;
            }
        }

        $pluginLog = '';
        $pluginLogTruncated = false;
        $pluginLogPath = Helpers::log_path('plugin.log');

        if (is_file($pluginLogPath) && is_readable($pluginLogPath)) {
            $size = (int) \AIST\Support\Filesystem::fileSize($pluginLogPath);
            if ($size > self::MAX_PLUGIN_LOG_BYTES) {
                $handle = \AIST\Support\Filesystem::open($pluginLogPath, 'rb');
                if (is_resource($handle)) {
                    fseek($handle, -self::MAX_PLUGIN_LOG_BYTES, SEEK_END);
                    $pluginLog = (string) stream_get_contents($handle);
                    \AIST\Support\Filesystem::close($handle);
                    $pluginLogTruncated = true;
                }
            } else {
                $pluginLog = (string) \AIST\Support\Filesystem::readFile($pluginLogPath);
            }
        }

        $settings = Settings::export();
        if (isset($settings['settings']['aist_delete_data_on_uninstall'])) {
            unset($settings['settings']['aist_delete_data_on_uninstall']);
        }

        return [
            'format' => 'ai-seo-toolkit-backup',
            'format_version' => 1,
            'plugin' => 'P-I-R-@-T™ Tools – AI Discovery Toolkit',
            'plugin_version' => AIST_VERSION,
            'created_at' => current_time('mysql'),
            'site_url' => home_url('/'),
            'totals' => $totals,
            'crawler_history' => $crawlerFiles,
            'plugin_log' => [
                'content' => $pluginLog,
                'truncated_to_last_bytes' => $pluginLogTruncated ? self::MAX_PLUGIN_LOG_BYTES : 0,
            ],
            'portable_settings' => $settings['settings'] ?? [],
        ];
    }

    /**
     * @param array<mixed> $payload
     */
    public static function encode(array $payload): string
    {
        $json = wp_json_encode(
            $payload,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );

        return is_string($json) ? $json : '';
    }

    /**
     * @return array<mixed>
     */
    public static function create_server_backup(): array
    {
        $payload = self::payload();
        $json = self::encode($payload);

        if ($json === '') {
            return [
                'ok' => false,
                'message' => AdminLanguage::text('backup_json_failed'),
            ];
        }

        $filename = self::new_filename();
        $ok = Helpers::write_backup_atomic($filename, $json);

        if ($ok) {
            Logger::info('Crawler history backup created.', [
                'file' => $filename,
                'hits' => (int) ($payload['totals']['hits'] ?? 0),
            ]);
        }

        return [
            'ok' => $ok,
            'filename' => $filename,
            'message' => $ok
                ? AdminLanguage::text('crawler_backup_created')
                : AdminLanguage::text('backup_save_failed'),
        ];
    }

    /**
     * @return array<mixed>
     */
    public static function list_backups(): array
    {
        Helpers::ensure_storage_dir();
        $files = \AIST\Support\Filesystem::glob(trailingslashit(Helpers::backups_dir()) . 'ai-seo-toolkit-backup-*.json');
        $rows = [];

        foreach ($files as $path) {
            if (!is_file($path)) {
                continue;
            }

            $rows[] = [
                'filename' => basename($path),
                'size' => (int) \AIST\Support\Filesystem::fileSize($path),
                'size_human' => size_format((int) \AIST\Support\Filesystem::fileSize($path), 2),
                'modified' => date_i18n('Y-m-d H:i:s', (int) \AIST\Support\Filesystem::modifiedTime($path)),
            ];
        }

        usort(
            $rows,
            static fn(array $a, array $b): int => strcmp($b['filename'], $a['filename'])
        );

        return $rows;
    }

    public static function safe_backup_path(string $filename): ?string
    {
        $filename = sanitize_file_name($filename);

        if (!preg_match('/^ai-seo-toolkit-backup-\d{8}-\d{6}-[a-f0-9]{8}\.json$/', $filename)) {
            return null;
        }

        $path = Helpers::backup_path($filename);
        $base = realpath(Helpers::backups_dir());
        $real = realpath($path);

        if ($base === false || $real === false || !is_file($real)) {
            return null;
        }

        if (!self::path_is_within($real, $base)) {
            return null;
        }

        return $real;
    }


    private static function path_is_within(string $path, string $base): bool
    {
        $path = wp_normalize_path($path);
        $base = trailingslashit(wp_normalize_path($base));

        return str_starts_with($path, $base);
    }

    public static function current_export_filename(): string
    {
        return 'ai-seo-toolkit-crawler-history-' . gmdate('Ymd-His') . '.json';
    }

    private static function new_filename(): string
    {
        $stamp = wp_date('Ymd-His');
        $random = substr(hash('sha256', wp_generate_uuid4() . wp_salt('nonce')), 0, 8);

        return 'ai-seo-toolkit-backup-' . $stamp . '-' . $random . '.json';
    }
}
