<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
namespace AIST\Support;

use AIST\Core\AdminLanguage;

if (!defined('ABSPATH')) {
    exit;
}

final class Validator
{
    public const MAX_SITEMAP_URLS = 50000;
    public const MAX_SITEMAP_BYTES = 52428800;

    public static function validate_xml_string(string $xml): bool
    {
        return self::validate_xml_string_detailed($xml)['ok'];
    }

    /**
     * @return array<mixed>
     */
    public static function validate_xml_string_detailed(string $xml): array
    {
        $bytes = strlen($xml);
        $result = [
            'ok' => false,
            'type' => 'xml',
            'message' => '',
            'root' => '',
            'items' => 0,
            'bytes' => $bytes,
            'warnings' => [],
        ];

        if (trim($xml) === '') {
            $result['message'] = AdminLanguage::text('val_file_empty');
            return $result;
        }

        if ($bytes > self::MAX_SITEMAP_BYTES) {
            $result['warnings'][] = AdminLanguage::text('val_over_50mb');
        }

        if (!class_exists('\\DOMDocument')) {
            $trimmed = preg_replace('/^\xEF\xBB\xBF/', '', ltrim($xml));
            $withoutDeclaration = preg_replace('/^<\?xml[^>]*>\s*/i', '', (string) $trimmed);
            $withoutComments = preg_replace('/^(?:<!--.*?-->\s*)+/s', '', (string) $withoutDeclaration);
            $root = '';
            if (preg_match('/^<([A-Za-z_][A-Za-z0-9_.:-]*)\b/', (string) $withoutComments, $match)) {
                $root = strtolower((string) preg_replace('/^.*:/', '', $match[1]));
            }

            $result['root'] = $root;
            if ($root === 'urlset') {
                $result['items'] = preg_match_all('/<(?:[A-Za-z0-9_-]+:)?url(?:\s|>)/i', $xml);
            } elseif ($root === 'sitemapindex') {
                $result['items'] = preg_match_all('/<(?:[A-Za-z0-9_-]+:)?sitemap(?:\s|>)/i', $xml);
            }

            $wellShaped = $root !== '' && preg_match('/<\/' . preg_quote((string) $match[1], '/') . '>\s*$/i', trim($xml));
            $withinLimits = $bytes <= self::MAX_SITEMAP_BYTES && $result['items'] <= self::MAX_SITEMAP_URLS;
            $result['ok'] = (bool) ($wellShaped && $withinLimits);
            if ($bytes > self::MAX_SITEMAP_BYTES) {
                $result['warnings'][] = AdminLanguage::text('val_over_50mb');
            }
            if ($result['items'] > self::MAX_SITEMAP_URLS) {
                $result['warnings'][] = AdminLanguage::text('val_over_50000_items');
            }
            $result['message'] = $result['ok']
                ? AdminLanguage::text('val_basic_xml_dom_missing')
                : ($result['warnings'] ? implode(' ', $result['warnings']) : AdminLanguage::text('val_xml_unreliable'));
            return $result;
        }

        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();

        $doc = new \DOMDocument('1.0', 'UTF-8');
        $ok = $doc->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS);
        $errors = libxml_get_errors();
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (!$ok || !$doc->documentElement) {
            $messages = [];
            foreach (array_slice($errors, 0, 5) as $error) {
                $messages[] = trim((string) $error->message) . AdminLanguage::text('val_line_prefix') . (int) $error->line . ')';
            }
            $result['message'] = $messages ? implode('; ', $messages) : AdminLanguage::text('val_xml_load_failed');
            return $result;
        }

        $root = $doc->documentElement->localName;
        $result['root'] = $root;

        if ($root === 'urlset') {
            $result['items'] = self::count_by_local_name($doc, 'url');
            if ($result['items'] > self::MAX_SITEMAP_URLS) {
                $result['warnings'][] = AdminLanguage::text('val_sitemap_over_50000_urls');
            }
        } elseif ($root === 'sitemapindex') {
            $result['items'] = self::count_by_local_name($doc, 'sitemap');
            if ($result['items'] > self::MAX_SITEMAP_URLS) {
                $result['warnings'][] = AdminLanguage::text('val_sitemap_index_over_50000');
            }
        } else {
            $result['warnings'][] = AdminLanguage::text('val_root_unexpected');
        }

        $result['ok'] = empty($result['warnings']) || ($bytes <= self::MAX_SITEMAP_BYTES && $result['items'] <= self::MAX_SITEMAP_URLS);
        $result['message'] = $result['ok']
            ? AdminLanguage::text('val_xml_valid')
            : implode(' ', $result['warnings']);

        return $result;
    }

    public static function validate_xml_file(string $path): bool
    {
        return self::validate_xml_file_detailed($path)['ok'];
    }

    /**
     * @return array<mixed>
     */
    public static function validate_xml_file_detailed(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) {
            return [
                'ok' => false,
                'type' => 'xml',
                'message' => AdminLanguage::text('val_file_missing_unreadable'),
                'root' => '',
                'items' => 0,
                'bytes' => 0,
                'warnings' => [],
            ];
        }

        $content = \AIST\Support\Filesystem::readFile($path);
        if (!is_string($content)) {
            return [
                'ok' => false,
                'type' => 'xml',
                'message' => AdminLanguage::text('val_file_read_failed'),
                'root' => '',
                'items' => 0,
                'bytes' => 0,
                'warnings' => [],
            ];
        }

        return self::validate_xml_string_detailed($content);
    }

    /**
     * @return array<mixed>
     */
    public static function validate_json_file_detailed(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) {
            return ['ok' => false, 'type' => 'json', 'message' => AdminLanguage::text('val_file_missing_unreadable'), 'items' => 0, 'bytes' => 0];
        }

        $raw = \AIST\Support\Filesystem::readFile($path);
        if (!is_string($raw) || trim($raw) === '') {
            return ['ok' => false, 'type' => 'json', 'message' => AdminLanguage::text('val_json_empty'), 'items' => 0, 'bytes' => is_string($raw) ? strlen($raw) : 0];
        }

        $data = json_decode($raw, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return ['ok' => false, 'type' => 'json', 'message' => AdminLanguage::text('val_invalid_json_prefix') . json_last_error_msg(), 'items' => 0, 'bytes' => strlen($raw)];
        }

        return [
            'ok' => is_array($data),
            'type' => 'json',
            'message' => is_array($data) ? AdminLanguage::text('val_json_valid') : AdminLanguage::text('val_json_shape_unexpected'),
            'items' => is_array($data) ? count($data) : 0,
            'bytes' => strlen($raw),
        ];
    }

    /**
     * @return array<mixed>
     */
    public static function validate_text_file_detailed(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) {
            return ['ok' => false, 'type' => 'text', 'message' => AdminLanguage::text('val_file_missing_unreadable'), 'items' => 0, 'bytes' => 0];
        }

        $raw = \AIST\Support\Filesystem::readFile($path);
        if (!is_string($raw) || trim($raw) === '') {
            return ['ok' => false, 'type' => 'text', 'message' => AdminLanguage::text('val_text_empty'), 'items' => 0, 'bytes' => is_string($raw) ? strlen($raw) : 0];
        }

        if (function_exists('mb_check_encoding') && !mb_check_encoding($raw, 'UTF-8')) {
            return ['ok' => false, 'type' => 'text', 'message' => AdminLanguage::text('val_text_invalid_utf8'), 'items' => 0, 'bytes' => strlen($raw)];
        }

        return [
            'ok' => true,
            'type' => 'text',
            'message' => AdminLanguage::text('val_text_ok'),
            'items' => substr_count($raw, "\n") + 1,
            'bytes' => strlen($raw),
        ];
    }

    /**
     * @return array<mixed>
     */
    public static function validate_export_file(string $path, string $filename): array
    {
        if (str_ends_with($filename, '.xml')) {
            return self::validate_xml_file_detailed($path);
        }

        if (str_ends_with($filename, '.json')) {
            return self::validate_json_file_detailed($path);
        }

        return self::validate_text_file_detailed($path);
    }

    private static function count_by_local_name(\DOMDocument $doc, string $name): int
    {
        $xpath = new \DOMXPath($doc);
        $nodes = $xpath->query('//*[local-name()="' . $name . '"]');
        return $nodes ? $nodes->length : 0;
    }
}
