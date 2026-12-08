<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
namespace AIST\Core;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Edition-neutral ownership catalogue for data that must remain recognizable
 * after its optional producer has been physically removed.
 *
 * This class is deliberately declarative: loading/enumerating it performs no
 * WordPress, filesystem, network or producer-class operation.
 */
final class RetainedDataCatalog
{
    public const OWNER_SHARED = 'shared';
    public const OWNER_PRO = 'pro';

    /** @return array<string,array<string,mixed>> */
    public static function all(): array
    {
        $descriptors = [
            self::descriptor(
                'shared.plugin_log', self::OWNER_SHARED, '', 'normal', ['logs'],
                ['#^logs/plugin\.log$#D'], [], 'raw'
            ),
            self::descriptor(
                'shared.crawler_history', self::OWNER_SHARED, 'crawler_access', 'normal', ['logs'],
                ['#^logs/crawler-[a-z0-9_-]+\.json(?:\.lock)?$#D'], [], 'raw'
            ),
            self::descriptor(
                'shared.backups', self::OWNER_SHARED, '', 'normal', ['backups'],
                ['#^backups/ai-seo-toolkit-backup-[A-Za-z0-9._-]+\.json$#D'], [], 'raw'
            ),
            self::descriptor(
                'pro.security_monitor', self::OWNER_PRO, 'ai_security_monitor', 'sensitive', ['logs'],
                [
                    '#^logs/security-monitor\.json(?:\.lock)?$#D',
                    '#^logs/security-events-[0-9]{4}-[0-9]{2}-[0-9]{2}\.log$#D',
                ],
                [
                    'aist_security_monitor_enabled', 'aist_security_log_enabled',
                    'aist_security_monitor_retention_days', 'aist_security_monitor_max_events',
                ],
                'masked'
            ),
            self::descriptor(
                'pro.schema_settings', self::OWNER_PRO, 'schema', 'normal', [], [],
                [
                    'aist_schema_mode', 'aist_schema_types', 'aist_schema_prevent_duplicates',
                    'aist_schema_logo_url', 'aist_schema_same_as', 'aist_schema_street_address',
                    'aist_schema_address_locality', 'aist_schema_address_region',
                    'aist_schema_postal_code', 'aist_schema_address_country',
                    'aist_schema_price_range', 'aist_schema_book_post_types',
                ],
                'raw'
            ),
            self::descriptor(
                'pro.geo_audit', self::OWNER_PRO, 'geo_audit', 'normal', ['geo-audit'],
                [
                    '#^geo-audit/latest\.json$#D',
                    '#^geo-audit/history/geo-audit-[A-Za-z0-9._-]+\.json$#D',
                    '#^geo-audit/exports/[A-Za-z0-9._-]+\.(?:json|csv|html)$#D',
                    '#^geo-audit/logs/geo-audit\.log$#D',
                ],
                [
                    'aist_geo_audit_enabled', 'aist_geo_audit_default_mode', 'aist_geo_audit_limit',
                    'aist_geo_audit_batch_size', 'aist_geo_audit_html_full_limit',
                    'aist_geo_audit_html_top_items_limit', 'aist_geo_audit_page_limit',
                    'aist_geo_audit_post_limit', 'aist_geo_audit_product_limit',
                    'aist_geo_audit_post_categories', 'aist_geo_audit_product_categories',
                    'aist_geo_audit_cpt_limit', 'aist_geo_audit_include_pages',
                    'aist_geo_audit_include_posts', 'aist_geo_audit_include_products',
                    'aist_geo_audit_include_cpt', 'aist_geo_audit_exclude_internal_post_types',
                    'aist_geo_audit_exclude_system_pages', 'aist_geo_audit_history_limit',
                    'aist_geo_audit_last_run',
                ],
                'raw'
            ),
            self::descriptor(
                'pro.taxonomy_audit', self::OWNER_PRO, 'taxonomy_audit', 'normal', ['taxonomy-audit'],
                [
                    '#^taxonomy-audit/latest(?:-(?:quick|extended))?\.json$#D',
                    '#^taxonomy-audit/history/taxonomy-audit-(?:quick-|extended-)?[A-Za-z0-9._-]+\.json$#D',
                    '#^taxonomy-audit/exports/[A-Za-z0-9._-]+\.(?:json|csv|html)$#D',
                ],
                [
                    'aist_taxonomy_audit_enabled', 'aist_taxonomy_audit_default_mode',
                    'aist_taxonomy_audit_limit', 'aist_taxonomy_audit_include_post_categories',
                    'aist_taxonomy_audit_include_product_categories', 'aist_taxonomy_audit_include_custom',
                    'aist_taxonomy_audit_include_tags', 'aist_taxonomy_audit_include_empty',
                    'aist_taxonomy_audit_history_limit', 'aist_taxonomy_audit_batch_size_quick',
                    'aist_taxonomy_audit_batch_size_extended', 'aist_taxonomy_audit_last_run',
                    'aist_taxonomy_audit_last_run_quick', 'aist_taxonomy_audit_last_run_extended',
                ],
                'raw'
            ),
            self::descriptor(
                'pro.ai_visibility', self::OWNER_PRO, 'ai_visibility', 'normal', ['ai-visibility-audit'],
                [
                    '#^ai-visibility-audit/latest\.json$#D',
                    '#^ai-visibility-audit/history/ai-visibility-[A-Za-z0-9._-]+\.json$#D',
                    '#^ai-visibility-audit/exports/[A-Za-z0-9._-]+\.(?:json|csv|html)$#D',
                ],
                [
                    'aist_ai_visibility_enabled', 'aist_ai_visibility_max_items',
                    'aist_ai_visibility_source_max_age_days', 'aist_ai_visibility_history_limit',
                    'aist_ai_visibility_last_run', 'aist_ai_visibility_last_error',
                ],
                'raw'
            ),
            self::descriptor(
                'pro.geo_modules', self::OWNER_PRO, 'advanced_geo_audits', 'normal', ['geo-modules'],
                [
                    '#^geo-modules/(?:coverage|evidence|identity|graph|local|freshness)/latest\.json$#D',
                    '#^geo-modules/(?:coverage|evidence|identity|graph|local|freshness)/history/[A-Za-z0-9._-]+\.json$#D',
                    '#^geo-modules/(?:coverage|evidence|identity|graph|local|freshness)/exports/[A-Za-z0-9._-]+\.(?:json|csv|html)$#D',
                ],
                [], 'raw'
            ),
            self::descriptor(
                'pro.site_intelligence', self::OWNER_PRO, 'site_intelligence', 'normal', ['site-intelligence'],
                [
                    '#^site-intelligence/site-intelligence-settings\.json$#D',
                    '#^site-intelligence/(?:links|template|rendered|changes|commerce|crawler_identity)/latest\.json$#D',
                    '#^site-intelligence/(?:links|template|rendered|changes|commerce|crawler_identity)/history/[A-Za-z0-9._-]+\.json$#D',
                    '#^site-intelligence/(?:links|template|rendered|changes|commerce|crawler_identity)/exports/[A-Za-z0-9._-]+\.(?:json|csv|html)$#D',
                    '#^site-intelligence/changes/snapshots/latest\.json$#D',
                    '#^site-intelligence/changes/snapshots/history/[A-Za-z0-9._-]+\.json$#D',
                ],
                [], 'raw'
            ),
            self::descriptor(
                'pro.crawler_verification', self::OWNER_PRO, 'site_intelligence', 'sensitive', ['crawler-verification'],
                [
                    '#^crawler-verification/pending\.json(?:\.lock)?$#D',
                    '#^crawler-verification/latest\.json$#D',
                    '#^crawler-verification/range-[a-f0-9]{20}\.json$#D',
                ],
                [], 'masked'
            ),
            self::descriptor(
                'pro.audit_jobs', self::OWNER_PRO, 'batch_engine', 'internal', ['audit-jobs'],
                [
                    '#^audit-jobs/(?:geo|taxonomy)-[0-9]{14}-[A-Za-z0-9]{8,32}/(?:state\.json(?:\.bak)?|items\.jsonl|process\.lock)$#D',
                ],
                [
                    'aist_audit_batch_profile', 'aist_audit_batch_memory_threshold',
                    'aist_audit_batch_cron_enabled', 'aist_active_batch_job_geo',
                    'aist_active_batch_job_taxonomy',
                ],
                'raw'
            ),
            self::descriptor(
                'pro.cz_nace', self::OWNER_PRO, 'advanced_geo_audits', 'normal', [''],
                [
                    '#^cz-nace-2025-source\.csv$#D',
                    '#^cz-nace-2025-catalog\.json$#D',
                ],
                ['aist_cz_nace_catalog_meta', 'aist_cz_nace_ares_verification', 'aist_cz_nace_last_error'],
                'raw'
            ),
            self::descriptor(
                'pro.quality_gate', self::OWNER_PRO, 'quality_gate', 'internal', ['quality-gate'],
                [
                    '#^quality-gate/quality-gate-latest\.(?:json|html)$#D',
                    '#^quality-gate/quality-gate-[A-Za-z0-9._-]+\.json$#D',
                ],
                [], 'raw'
            ),
        ];

        return self::validate($descriptors);
    }

    /** @return array<string,mixed> */
    public static function get(string $id): array
    {
        $all = self::all();
        if (!isset($all[$id])) {
            throw new \InvalidArgumentException('Unknown retained-data dataset.');
        }
        return $all[$id];
    }

    /** @return list<string> */
    public static function ids(): array
    {
        return array_keys(self::all());
    }

    public static function matches_file(string $id, string $relativePath): bool
    {
        $relativePath = self::normalize_relative_path($relativePath);
        if ($relativePath === '') {
            return false;
        }
        foreach ((array) (self::get($id)['patterns'] ?? []) as $pattern) {
            if (preg_match($pattern, $relativePath) === 1) {
                return true;
            }
        }
        return false;
    }

    public static function owns_option(string $id, string $option): bool
    {
        return in_array($option, (array) (self::get($id)['options'] ?? []), true);
    }

    /**
     * Public for deterministic contract tests and future migrations. The input is
     * plain metadata only; validation has no side effects.
     *
     * @param list<array<string,mixed>> $descriptors
     * @return array<string,array<string,mixed>>
     */
    public static function validate(array $descriptors): array
    {
        $result = [];
        foreach ($descriptors as $descriptor) {
            $id = (string) ($descriptor['id'] ?? '');
            if (!preg_match('/^(?:shared|pro)\.[a-z0-9_]+$/', $id) || isset($result[$id])) {
                throw new \InvalidArgumentException('Retained-data dataset ID is invalid or duplicated.');
            }
            $owner = (string) ($descriptor['owner'] ?? '');
            if (!in_array($owner, [self::OWNER_SHARED, self::OWNER_PRO], true)) {
                throw new \InvalidArgumentException('Retained-data owner is invalid.');
            }
            $sensitivity = (string) ($descriptor['sensitivity'] ?? '');
            if (!in_array($sensitivity, ['normal', 'sensitive', 'internal'], true)) {
                throw new \InvalidArgumentException('Retained-data sensitivity is invalid.');
            }
            $mode = (string) ($descriptor['export_mode'] ?? '');
            if (!in_array($mode, ['raw', 'masked'], true)) {
                throw new \InvalidArgumentException('Retained-data export mode is invalid.');
            }
            foreach ((array) ($descriptor['roots'] ?? []) as $root) {
                if (!is_string($root) || ($root !== '' && !preg_match('/^[a-z0-9_-]+$/', $root))) {
                    throw new \InvalidArgumentException('Retained-data root is invalid.');
                }
            }
            foreach ((array) ($descriptor['patterns'] ?? []) as $pattern) {
                if (!is_string($pattern)) {
                    throw new \InvalidArgumentException('Retained-data file pattern is invalid.');
                }
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Required only while probing an untrusted regex; the previous handler is restored immediately in finally.
                set_error_handler(static fn(): bool => true);
                try {
                    $validPattern = preg_match($pattern, '') !== false;
                } finally {
                    restore_error_handler();
                }
                if (!$validPattern) {
                    throw new \InvalidArgumentException('Retained-data file pattern is invalid.');
                }
            }
            foreach ((array) ($descriptor['options'] ?? []) as $option) {
                if (!is_string($option) || !preg_match('/^aist_[a-z0-9_]+$/', $option)) {
                    throw new \InvalidArgumentException('Retained-data option name is invalid.');
                }
            }
            if (($descriptor['preserve_without_producer'] ?? null) !== true) {
                throw new \InvalidArgumentException('Retained-data descriptor must preserve data without its producer.');
            }
            if (($descriptor['allow_delete'] ?? null) !== true) {
                throw new \InvalidArgumentException('Retained-data descriptor must declare explicit deletion availability.');
            }
            $result[$id] = $descriptor;
        }
        return $result;
    }

    /**
     * @param list<string> $roots
     * @param list<string> $patterns
     * @param list<string> $options
     * @return array<string,mixed>
     */
    private static function descriptor(
        string $id,
        string $owner,
        string $producerFeature,
        string $sensitivity,
        array $roots,
        array $patterns,
        array $options,
        string $exportMode
    ): array {
        return [
            'id' => $id,
            'owner' => $owner,
            'producer_feature' => $producerFeature,
            'roots' => $roots,
            'patterns' => $patterns,
            'options' => $options,
            'sensitivity' => $sensitivity,
            'preserve_without_producer' => true,
            'allow_inventory' => true,
            'allow_export' => true,
            'allow_delete' => true,
            'export_mode' => $exportMode,
        ];
    }

    private static function normalize_relative_path(string $path): string
    {
        $path = str_replace('\\', '/', trim($path));
        if ($path === '' || str_starts_with($path, '/') || str_contains($path, "\0")) {
            return '';
        }
        $parts = explode('/', $path);
        foreach ($parts as $part) {
            if ($part === '' || $part === '.' || $part === '..') {
                return '';
            }
        }
        return implode('/', $parts);
    }
}
