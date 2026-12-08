<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
namespace AIST\Services;

use AIST\Core\AdminLanguage;

use AIST\Support\Helpers;
use AIST\Support\Validator;

if (!defined('ABSPATH')) {
    exit;
}

final class ExportHealth
{
    /**
     * @return array<mixed>
     */
    public static function report(): array
    {
        $rows = [];
        foreach (Helpers::all_file_list() as $filename) {
            $path = Helpers::file_path($filename);
            $exists = is_file($path);
            $validation = $exists
                ? Validator::validate_export_file($path, $filename)
                : ['ok' => false, 'type' => self::type_from_filename($filename), 'message' => AdminLanguage::text('file_not_generated'), 'items' => 0, 'bytes' => 0];

            $rows[] = [
                'file' => $filename,
                'url' => Helpers::current_site_url('/' . $filename),
                'exists' => $exists,
                'ok' => $exists && !empty($validation['ok']),
                'type' => (string) ($validation['type'] ?? self::type_from_filename($filename)),
                'message' => (string) ($validation['message'] ?? ''),
                'root' => (string) ($validation['root'] ?? ''),
                'items' => (int) ($validation['items'] ?? 0),
                'bytes' => $exists ? (int) \AIST\Support\Filesystem::fileSize($path) : 0,
                'size_human' => $exists ? size_format((int) \AIST\Support\Filesystem::fileSize($path), 2) : '-',
                'modified' => $exists ? date_i18n('Y-m-d H:i:s', (int) \AIST\Support\Filesystem::modifiedTime($path)) : '-',
                'sha256' => $exists ? (string) \AIST\Support\Filesystem::hashFile('sha256', $path) : '',
            ];
        }

        $summary = [
            'checked' => count($rows),
            'ok' => count(array_filter($rows, static fn(array $row): bool => $row['ok'])),
            'failed' => count(array_filter($rows, static fn(array $row): bool => !$row['ok'])),
            'checked_at' => current_time('mysql'),
        ];

        $report = ['summary' => $summary, 'rows' => $rows];
        update_option('aist_last_export_health', $report, false);
        return $report;
    }

    /**
     * @return array<mixed>
     */
    public static function last_report(): array
    {
        $report = get_option('aist_last_export_health', []);
        return is_array($report) ? $report : [];
    }

    private static function type_from_filename(string $filename): string
    {
        if (str_ends_with($filename, '.json')) return 'json';
        if (str_ends_with($filename, '.xml')) return 'xml';
        return 'text';
    }
}
