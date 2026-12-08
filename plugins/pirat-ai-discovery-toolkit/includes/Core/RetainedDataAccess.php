<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
namespace AIST\Core;

use AIST\Support\Filesystem;
use AIST\Support\Helpers;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Core-owned access to already stored plugin data. This is an internal boundary,
 * not an authorization endpoint: admin controllers must perform capability and
 * nonce checks before calling mutation or export methods.
 */
final class RetainedDataAccess
{
    private const MAX_FILES = 500;
    private const MAX_TOTAL_BYTES = 67108864; // 64 MiB inventory budget.
    private const MAX_MASKED_EXPORT_BYTES = 2097152; // 2 MiB bounded privacy transform.
    private const MAX_SCAN_DEPTH = 8;

    /** @return array{dataset:string,files:list<array{path:string,bytes:int,sha256:string}>,options:array<string,mixed>,total_bytes:int} */
    public static function inventory(string $datasetId): array
    {
        $descriptor = RetainedDataCatalog::get($datasetId);
        $files = self::inventory_files($datasetId, $descriptor);
        $total = 0;
        foreach ($files as $file) {
            $total += $file['bytes'];
        }
        return [
            'dataset' => $datasetId,
            'files' => $files,
            'options' => self::export_options($datasetId),
            'total_bytes' => $total,
        ];
    }

    /** @return array<string,mixed> Exact stored values only; optional producer defaults are never evaluated. */
    public static function export_options(string $datasetId): array
    {
        $descriptor = RetainedDataCatalog::get($datasetId);
        $result = [];
        $missing = new \stdClass();
        foreach ((array) ($descriptor['options'] ?? []) as $option) {
            $value = get_option($option, $missing);
            if ($value !== $missing) {
                $result[$option] = $value;
            }
        }
        return $result;
    }

    /**
     * Export one exact retained file. Raw datasets stream in bounded chunks;
     * sensitive datasets return a bounded privacy-masked payload string.
     *
     * @return array{mode:string,bytes?:int,content?:string}|false
     */
    public static function export_file(string $datasetId, string $relativePath)
    {
        $descriptor = RetainedDataCatalog::get($datasetId);
        if (($descriptor['allow_export'] ?? false) !== true) {
            return false;
        }
        $path = self::resolve_existing_file($datasetId, $relativePath);
        if ($path === '') {
            return false;
        }

        if (($descriptor['export_mode'] ?? '') === 'masked') {
            $size = Filesystem::fileSize($path);
            if (!is_int($size) || $size < 0 || $size > self::MAX_MASKED_EXPORT_BYTES) {
                return false;
            }
            $raw = Filesystem::readFile($path);
            if (!is_string($raw)) {
                return false;
            }
            $masked = self::mask_sensitive_payload($raw, $relativePath);
            if (!is_string($masked)) {
                return false;
            }
            return ['mode' => 'masked', 'bytes' => strlen($masked), 'content' => $masked];
        }

        $size = Filesystem::fileSize($path);
        if (!is_int($size) || $size < 0) {
            return false;
        }
        if (!Helpers::stream_file($path)) {
            return false;
        }
        return ['mode' => 'streamed', 'bytes' => $size];
    }

    public static function delete_file(string $datasetId, string $relativePath): bool
    {
        $descriptor = RetainedDataCatalog::get($datasetId);
        if (($descriptor['allow_delete'] ?? false) !== true) {
            return false;
        }
        $path = self::resolve_existing_file($datasetId, $relativePath);
        if ($path === '') {
            return false;
        }
        return Filesystem::delete($path);
    }

    public static function delete_option(string $datasetId, string $option): bool
    {
        $descriptor = RetainedDataCatalog::get($datasetId);
        if (($descriptor['allow_delete'] ?? false) !== true || !RetainedDataCatalog::owns_option($datasetId, $option)) {
            return false;
        }
        return (bool) delete_option($option);
    }

    /**
     * @param array<string,mixed> $descriptor
     * @return list<array{path:string,bytes:int,sha256:string}>
     */
    private static function inventory_files(string $datasetId, array $descriptor): array
    {
        $rootPath = Helpers::storage_dir();
        if (!is_dir($rootPath) || is_link($rootPath)) {
            return [];
        }
        $rootReal = realpath($rootPath);
        if (!is_string($rootReal)) {
            return [];
        }
        $rootReal = self::normalize_path($rootReal);
        $files = [];
        $totalBytes = 0;
        foreach ((array) ($descriptor['roots'] ?? []) as $relativeRoot) {
            $start = $relativeRoot === '' ? $rootReal : $rootReal . '/' . $relativeRoot;
            if (!is_dir($start) || is_link($start)) {
                continue;
            }
            self::scan_directory($datasetId, $rootReal, $start, 0, $files, $totalBytes);
        }
        usort($files, static fn(array $a, array $b): int => strcmp($a['path'], $b['path']));
        return $files;
    }

    /** @param list<array{path:string,bytes:int,sha256:string}> $files */
    private static function scan_directory(string $datasetId, string $storageRoot, string $directory, int $depth, array &$files, int &$totalBytes): void
    {
        if ($depth > self::MAX_SCAN_DEPTH || is_link($directory)) {
            throw new \RuntimeException('Retained-data scan boundary exceeded.');
        }
        $items = Filesystem::scanDirectory($directory);
        if (!is_array($items)) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = self::normalize_path($directory . '/' . $item);
            if (!self::inside_root($path, $storageRoot)) {
                throw new \RuntimeException('Retained-data path escaped storage root.');
            }
            if (is_link($path)) {
                continue;
            }
            if (is_dir($path)) {
                self::scan_directory($datasetId, $storageRoot, $path, $depth + 1, $files, $totalBytes);
                continue;
            }
            if (!is_file($path)) {
                continue;
            }
            $relative = ltrim(substr($path, strlen($storageRoot)), '/');
            if (!RetainedDataCatalog::matches_file($datasetId, $relative)) {
                continue;
            }
            $size = Filesystem::fileSize($path);
            $hash = Filesystem::hashFile('sha256', $path);
            if (!is_int($size) || $size < 0 || !is_string($hash) || !preg_match('/^[a-f0-9]{64}$/', $hash)) {
                throw new \RuntimeException('Retained-data file could not be measured safely.');
            }
            if (count($files) >= self::MAX_FILES || $totalBytes + $size > self::MAX_TOTAL_BYTES) {
                throw new \RuntimeException('Retained-data inventory budget exceeded.');
            }
            $totalBytes += $size;
            $files[] = ['path' => $relative, 'bytes' => $size, 'sha256' => $hash];
        }
    }

    private static function resolve_existing_file(string $datasetId, string $relativePath): string
    {
        $relativePath = str_replace('\\', '/', trim($relativePath));
        if (!RetainedDataCatalog::matches_file($datasetId, $relativePath)) {
            return '';
        }
        $root = realpath(Helpers::storage_dir());
        if (!is_string($root)) {
            return '';
        }
        $root = self::normalize_path($root);
        $candidate = $root . '/' . $relativePath;
        if (!is_file($candidate) || is_link($candidate) || !is_readable($candidate)) {
            return '';
        }
        $real = realpath($candidate);
        if (!is_string($real)) {
            return '';
        }
        $real = self::normalize_path($real);
        return self::inside_root($real, $root) ? $real : '';
    }

    private static function normalize_path(string $path): string
    {
        $path = function_exists('wp_normalize_path') ? wp_normalize_path($path) : str_replace('\\', '/', $path);
        return rtrim($path, '/');
    }

    private static function inside_root(string $path, string $root): bool
    {
        return $path === $root || str_starts_with($path, $root . '/');
    }

    /** @return string|false */
    private static function mask_sensitive_payload(string $raw, string $relativePath)
    {
        if (str_ends_with($relativePath, '.lock')) {
            return false;
        }
        if (str_ends_with($relativePath, '.log')) {
            $out = [];
            foreach (preg_split('/\r\n|\r|\n/', $raw) ?: [] as $line) {
                if ($line === '') {
                    continue;
                }
                $decoded = json_decode($line, true);
                if (!is_array($decoded)) {
                    return false;
                }
                $encoded = wp_json_encode(self::mask_array($decoded), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                if (!is_string($encoded)) {
                    return false;
                }
                $out[] = $encoded;
            }
            return implode("\n", $out) . ($out === [] ? '' : "\n");
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return false;
        }
        $encoded = wp_json_encode(self::mask_array($decoded), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        return is_string($encoded) ? $encoded : false;
    }

    /**
     * @param array<mixed> $value
     * @return array<mixed>
     */
    private static function mask_array(array $value): array
    {
        foreach ($value as $key => $item) {
            $name = strtolower((string) $key);
            if (in_array($name, ['ip', 'source_ip', 'remote_addr', 'remote_ip'], true)) {
                $value[$key] = self::mask_ip((string) $item);
                continue;
            }
            if (is_array($item)) {
                $value[$key] = self::mask_array($item);
            }
        }
        return $value;
    }

    private static function mask_ip(string $ip): string
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $parts = explode('.', $ip);
            return $parts[0] . '.' . $parts[1] . '.x.x';
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $packed = inet_pton($ip);
            if (is_string($packed)) {
                $masked = substr($packed, 0, 6) . str_repeat("\0", 10);
                $text = inet_ntop($masked);
                if (is_string($text)) {
                    return $text;
                }
            }
        }
        return $ip === '' ? '' : '[masked]';
    }
}
