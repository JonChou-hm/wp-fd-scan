<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
namespace AIST\Core;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Central feature catalogue prepared for a future Free / Full split.
 * Version 6.14.5 does not lock any feature in the current Full edition.
 */
final class FeatureRegistry
{
    public const EDITION_FREE = 'free';
    public const EDITION_FULL = 'full';

    public static function package_edition(): string
    {
        return self::EDITION_FREE;
    }

    /**
     * Runtime composition, not package identity. A complete compatible provider set
     * restores the historical Full edition while the Core package itself stays Free.
     */
    public static function edition(): string
    {
        foreach (self::all() as $id => $feature) {
            if (($feature['tier'] ?? '') === self::EDITION_FULL && !FeatureAvailabilityRegistry::available($id)) {
                return self::EDITION_FREE;
            }
        }
        return self::EDITION_FULL;
    }

    /**
     * @return array<mixed>
     */
    public static function all(): array
    {
        return [
            'ai_files' => ['tier' => 'free', 'label' => 'AI files, LLMS and feeds'],
            'classic_sitemap' => ['tier' => 'free', 'label' => 'Classic XML sitemap'],
            'robots' => ['tier' => 'free', 'label' => 'Robots.txt management'],
            'crawler_access' => ['tier' => 'free', 'label' => 'AI crawler access'],
            'ai_security_monitor' => ['tier' => 'full', 'label' => 'AI Security Monitor and historical malware URL detection'],
            'submission' => ['tier' => 'free', 'label' => 'Submission tools'],
            'basic_diagnostics' => ['tier' => 'free', 'label' => 'Basic diagnostics'],
            'schema' => ['tier' => 'full', 'label' => 'Schema.org generator and audit'],
            'geo_audit' => ['tier' => 'full', 'label' => 'GEO Audit'],
            'taxonomy_audit' => ['tier' => 'full', 'label' => 'Category and taxonomy audit'],
            'ai_visibility' => ['tier' => 'full', 'label' => 'AI Visibility Audit'],
            'advanced_geo_audits' => ['tier' => 'full', 'label' => 'Advanced GEO audits'],
            'site_intelligence' => ['tier' => 'full', 'label' => 'Deep local website data audits'],
            'client_reports' => ['tier' => 'full', 'label' => 'Client HTML, CSV and JSON reports'],
            'batch_engine' => ['tier' => 'full', 'label' => 'Audit Batch Engine'],
            'quality_gate' => ['tier' => 'full', 'label' => 'Internal Quality Gate'],
        ];
    }

    public static function enabled(string $feature): bool
    {
        $features = self::all();
        if (!isset($features[$feature])) {
            return false;
        }
        if ($features[$feature]['tier'] === self::EDITION_FREE) {
            return true;
        }
        return FeatureAvailabilityRegistry::available($feature);
    }

    /**
     * @return array<mixed>
     */
    public static function health(): array
    {
        $errors = [];
        foreach (self::all() as $id => $feature) {
            if (!preg_match('/^[a-z0-9_]+$/', (string) $id)) {
                $errors[] = 'Invalid feature ID: ' . $id;
            }
            if (!in_array((string) ($feature['tier'] ?? ''), [self::EDITION_FREE, self::EDITION_FULL], true)) {
                $errors[] = 'Invalid feature tier: ' . $id;
            }
            if (trim((string) ($feature['label'] ?? '')) === '') {
                $errors[] = 'Missing feature label: ' . $id;
            }
        }
        return [
            'ok' => $errors === [],
            'errors' => $errors,
            'count' => count(self::all()),
            'edition' => self::edition(),
            'package_edition' => self::package_edition(),
        ];
    }
}
