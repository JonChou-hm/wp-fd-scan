<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
namespace AIST\Services;

use AIST\Support\Helpers;
use AIST\Support\PublicExports;
use AIST\Support\Logger;
use AIST\Support\Validator;

if (!defined('ABSPATH')) {
    exit;
}

final class LargeSitemaps
{
    private const PREFIXES = ['products', 'categories', 'pages', 'posts', 'faq'];

    public static function urls_per_file(): int
    {
        $value = (int) get_option('aist_sitemap_urls_per_file', 5000);
        return max(500, min(Validator::MAX_SITEMAP_URLS, $value));
    }

    public static function max_bytes(): int
    {
        return 45 * 1024 * 1024;
    }

    /**
     * @param iterable<mixed> $entries
     * @return array<mixed>
     */
    public static function write(string $baseFilename, iterable $entries, bool $aiNamespace = true, string $emptyComment = ''): array
    {
        self::cleanup_parts($baseFilename);

        $threshold = self::urls_per_file();
        $footer = Helpers::xml_footer();
        $header = Helpers::xml_header($aiNamespace);
        $buffer = $header;
        $countInPart = 0;
        $total = 0;
        $partNumber = 1;
        $partFiles = [];

        foreach ($entries as $entry) {
            $entry = (string) $entry;
            $cleanEntry = Helpers::sanitize_xml_content($entry);

            if ($cleanEntry !== $entry) {
                Logger::warning('Invalid XML 1.0 characters removed from sitemap entry.', [
                    'file' => $baseFilename,
                    'removed_bytes' => max(0, strlen($entry) - strlen($cleanEntry)),
                    'item' => $total + 1,
                ]);
            }

            $entry = $cleanEntry;
            $wouldExceedCount = $countInPart >= $threshold;
            $wouldExceedBytes = strlen($buffer) + strlen($entry) + strlen($footer) > self::max_bytes();

            if ($countInPart > 0 && ($wouldExceedCount || $wouldExceedBytes)) {
                $partFile = self::part_filename($baseFilename, $partNumber);
                self::write_xml($partFile, $buffer . $footer);
                $partFiles[] = $partFile;
                $partNumber++;
                $buffer = $header;
                $countInPart = 0;
            }

            $buffer .= $entry;
            $countInPart++;
            $total++;
        }

        if ($total === 0 && $emptyComment !== '') {
            $buffer .= '  <!-- ' . esc_html($emptyComment) . ' -->' . PHP_EOL;
        }

        if (empty($partFiles)) {
            self::write_xml($baseFilename, $buffer . $footer);
            $result = [
                'base' => $baseFilename,
                'mode' => 'single',
                'parts' => [$baseFilename],
                'urls' => $total,
                'threshold' => $threshold,
            ];
        } else {
            $partFile = self::part_filename($baseFilename, $partNumber);
            self::write_xml($partFile, $buffer . $footer);
            $partFiles[] = $partFile;

            self::write_xml($baseFilename, self::index_xml($partFiles));
            $result = [
                'base' => $baseFilename,
                'mode' => 'split',
                'parts' => $partFiles,
                'urls' => $total,
                'threshold' => $threshold,
            ];
        }

        $reports = get_option('aist_large_sitemap_reports', []);
        if (!is_array($reports)) {
            $reports = [];
        }
        $reports[$baseFilename] = $result + ['generated_at' => current_time('mysql')];
        update_option('aist_large_sitemap_reports', $reports, false);

        Logger::info('Sitemap generated.', $result);
        return $result;
    }

    public static function cleanup_parts(string $baseFilename): void
    {
        $stem = preg_replace('/\.xml$/', '', sanitize_file_name($baseFilename));
        $pattern = trailingslashit(Helpers::storage_dir()) . $stem . '-*.xml';
        foreach ((array) \AIST\Support\Filesystem::glob($pattern) as $path) {
            if (is_file($path) && preg_match('/-' . '\\d+' . '\.xml$/', basename($path))) {
                \AIST\Support\Filesystem::delete($path);
            }
        }
    }

    public static function cleanup_all_parts(): void
    {
        foreach (self::PREFIXES as $prefix) {
            self::cleanup_parts('ai-' . $prefix . '.xml');
        }
    }

    /**
     * @return array<mixed>
     */
    public static function dynamic_files(): array
    {
        $files = [];
        foreach ((array) \AIST\Support\Filesystem::glob(trailingslashit(Helpers::storage_dir()) . 'ai-*-*.xml') as $path) {
            $name = basename($path);
            if (self::is_dynamic_filename($name)) {
                $files[] = $name;
            }
        }
        natsort($files);
        return array_values(array_unique($files));
    }

    public static function is_dynamic_filename(string $filename): bool
    {
        return (bool) preg_match('/^ai-(products|categories|pages|posts|faq)-[1-9][0-9]*\.xml$/', $filename);
    }

    private static function part_filename(string $baseFilename, int $part): string
    {
        $stem = preg_replace('/\.xml$/', '', sanitize_file_name($baseFilename));
        return $stem . '-' . $part . '.xml';
    }

    /**
     * @param array<mixed> $partFiles
     */
    private static function index_xml(array $partFiles): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . PHP_EOL;
        $xml .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . PHP_EOL;
        $lastmod = gmdate('c');

        foreach ($partFiles as $file) {
            $xml .= "  <sitemap>\n";
            $xml .= '    <loc>' . esc_url(Helpers::current_site_url('/' . $file)) . "</loc>\n";
            $xml .= '    <lastmod>' . esc_html($lastmod) . "</lastmod>\n";
            $xml .= "  </sitemap>\n";
        }

        $xml .= '</sitemapindex>' . PHP_EOL;
        return $xml;
    }

    private static function write_xml(string $filename, string $xml): void
    {
        $cleanXml = Helpers::sanitize_xml_content($xml);

        if ($cleanXml !== $xml) {
            Logger::warning('Invalid XML 1.0 characters removed before file validation.', [
                'file' => $filename,
                'removed_bytes' => max(0, strlen($xml) - strlen($cleanXml)),
            ]);
        }

        $validation = Validator::validate_xml_string_detailed($cleanXml);
        if (!$validation['ok']) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is not HTML output; presentation boundaries escape it.
            throw new \RuntimeException('Invalid XML generated: ' . $filename . ' – ' . $validation['message']);
        }

        if (!PublicExports::write($filename, $cleanXml)) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is not HTML output; presentation boundaries escape it.
            throw new \RuntimeException('Cannot write file: ' . $filename);
        }
    }
}
