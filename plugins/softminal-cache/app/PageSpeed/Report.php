<?php

namespace SoftminalCache\App\PageSpeed;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Turns Google's PageSpeed Insights answer (a full Lighthouse report, often a megabyte) into the
 * few numbers the Dashboard keeps: the score, the five lab metrics, the real-visitor data when Google
 * has it, and the findings that cost the most. Pure: no WordPress calls, so it is tested on its own.
 *
 * Everything Google sends is treated as untrusted text: capped, stripped of markup and Markdown links.
 *
 * @phpstan-type Metric array{value: float, score: int}
 * @phpstan-type Field array{category: string, origin: bool, lcp: int, inp: int, cls: float}
 * @phpstan-type Finding array{id: string, title: string, display: string, savings: int, score: int}
 * @phpstan-type Run array{at: int, url: string, strategy: string, score: int, metrics: array<string, Metric>, field: Field|null, findings: list<Finding>, version: string}
 */
final class Report
{
    /** Lighthouse metric audits => our short key. */
    const METRICS = [
        'largest-contentful-paint' => 'lcp',
        'cumulative-layout-shift'  => 'cls',
        'total-blocking-time'      => 'tbt',
        'first-contentful-paint'   => 'fcp',
        'speed-index'              => 'si',
    ];

    /**
     * Lighthouse findings this plugin can fix => the Dashboard checks (Audit\Findings) whose Fix applies.
     * Both the classic audit ids and the "insight" ids of Lighthouse 12+ are listed.
     */
    const FIXES = [
        'render-blocking-resources' => ['js-defer'],
        'render-blocking-insight'   => ['js-defer'],
        'unminified-javascript'     => ['js-minify'],
        'unminified-css'            => ['css-minify'],
        'offscreen-images'          => ['lazy'],
        'modern-image-formats'      => ['webp'],
        'uses-webp-images'          => ['webp'],
        'image-delivery-insight'    => ['webp'],
        'unsized-images'            => ['dimensions'],
        'cls-culprits-insight'      => ['dimensions'],
        'uses-long-cache-ttl'       => ['browser-cache'],
        'cache-insight'             => ['browser-cache'],
        'uses-text-compression'     => ['compression'],
        'server-response-time'      => ['page-cache'],
        'document-latency-insight'  => ['page-cache', 'compression'],
    ];

    /** How many findings a run keeps. */
    const KEEP_FINDINGS = 10;

    /** Real-visitor categories as Google names them. */
    const CATEGORIES = ['FAST', 'AVERAGE', 'SLOW'];

    /**
     * @param mixed  $data     The decoded JSON answer.
     * @param string $url      The address that was tested.
     * @param string $strategy "mobile" or "desktop".
     * @return Run|null Null when the answer holds no performance score.
     */
    public static function parse($data, string $url, string $strategy, int $now): ?array
    {
        if (!is_array($data) || !isset($data['lighthouseResult']) || !is_array($data['lighthouseResult'])) {
            return null;
        }
        $lighthouse = $data['lighthouseResult'];
        $score      = $lighthouse['categories']['performance']['score'] ?? null;
        if (!is_numeric($score)) {
            return null;
        }
        $audits = isset($lighthouse['audits']) && is_array($lighthouse['audits']) ? $lighthouse['audits'] : [];

        $metrics = [];
        foreach (self::METRICS as $id => $key) {
            $audit = isset($audits[$id]) && is_array($audits[$id]) ? $audits[$id] : [];
            if (isset($audit['numericValue']) && is_numeric($audit['numericValue'])) {
                $metrics[$key] = ['value' => round(max(0.0, (float) $audit['numericValue']), 3), 'score' => self::percent($audit['score'] ?? null)];
            }
        }

        return [
            'at'       => $now,
            'url'      => $url,
            'strategy' => $strategy === 'desktop' ? 'desktop' : 'mobile',
            'score'    => self::percent($score),
            'metrics'  => $metrics,
            'field'    => self::field($data),
            'findings' => self::findings($audits),
            'version'  => self::text($lighthouse['lighthouseVersion'] ?? '', 20),
        ];
    }

    /**
     * Google's reason for an error answer, cleaned for showing.
     *
     * @param mixed $data
     * @return array{status: string, message: string, quota: bool}
     */
    public static function error($data): array
    {
        $error   = is_array($data) && isset($data['error']) && is_array($data['error']) ? $data['error'] : [];
        $status  = self::text($error['status'] ?? '', 40);
        $message = self::text($error['message'] ?? '', 300);

        return ['status' => $status, 'message' => $message, 'quota' => $status === 'RESOURCE_EXHAUSTED' || stripos($message, 'quota') !== false];
    }

    /**
     * Real visitors over the last 28 days (Chrome UX Report): this page if Google has enough data,
     * otherwise the whole site.
     *
     * @param array<mixed> $data
     * @return Field|null
     */
    private static function field(array $data): ?array
    {
        $origin = false;
        $set    = isset($data['loadingExperience']['metrics']) && is_array($data['loadingExperience']['metrics']) ? $data['loadingExperience'] : null;
        if ($set === null || !empty($set['origin_fallback'])) {
            $set    = isset($data['originLoadingExperience']['metrics']) && is_array($data['originLoadingExperience']['metrics']) ? $data['originLoadingExperience'] : null;
            $origin = true;
        }
        if ($set === null) {
            return null;
        }
        $category = (string) ($set['overall_category'] ?? '');
        $metrics  = $set['metrics'];
        $value    = static function (string $key) use ($metrics): float {
            $percentile = $metrics[$key]['percentile'] ?? null;

            return is_numeric($percentile) ? max(0.0, (float) $percentile) : 0.0;
        };

        return [
            'category' => in_array($category, self::CATEGORIES, true) ? $category : '',
            'origin'   => $origin,
            'lcp'      => (int) $value('LARGEST_CONTENTFUL_PAINT_MS'),
            'inp'      => (int) $value('INTERACTION_TO_NEXT_PAINT'),
            // Google sends the layout shift multiplied by 100.
            'cls'      => round($value('CUMULATIVE_LAYOUT_SHIFT_SCORE') / 100, 2),
        ];
    }

    /**
     * The findings that did not pass, the ones that would save the most time first.
     *
     * @param array<mixed> $audits
     * @return list<Finding>
     */
    private static function findings(array $audits): array
    {
        $found = [];
        foreach ($audits as $id => $audit) {
            if (!is_string($id) || isset(self::METRICS[$id]) || !is_array($audit) || !is_numeric($audit['score'] ?? null) || (float) $audit['score'] >= 0.9) {
                continue;
            }
            if (!in_array($audit['scoreDisplayMode'] ?? '', ['metricSavings', 'numeric', 'binary'], true)) {
                continue;
            }
            $title = self::text($audit['title'] ?? '', 160);
            if ($title === '' || preg_match('/^[a-z0-9-]{1,60}$/', $id) !== 1) {
                continue;
            }
            $found[] = [
                'id'      => $id,
                'title'   => $title,
                'display' => self::text($audit['displayValue'] ?? '', 80),
                'savings' => self::savings($audit),
                'score'   => self::percent($audit['score']),
            ];
        }
        usort($found, static fn(array $a, array $b): int => [$b['savings'], $a['score']] <=> [$a['savings'], $b['score']]);

        return array_slice($found, 0, self::KEEP_FINDINGS);
    }

    /**
     * Milliseconds Google expects a finding to save (the bigger of its LCP or FCP savings).
     *
     * @param array<mixed> $audit
     */
    private static function savings(array $audit): int
    {
        $values = [];
        if (isset($audit['details']['overallSavingsMs']) && is_numeric($audit['details']['overallSavingsMs'])) {
            $values[] = (float) $audit['details']['overallSavingsMs'];
        }
        foreach (['LCP', 'FCP'] as $metric) {
            if (isset($audit['metricSavings'][$metric]) && is_numeric($audit['metricSavings'][$metric])) {
                $values[] = (float) $audit['metricSavings'][$metric];
            }
        }

        return $values === [] ? 0 : (int) min(600000, round(max(0.0, ...$values)));
    }

    /** @param mixed $score Lighthouse's 0–1 score. */
    private static function percent($score): int
    {
        return is_numeric($score) ? (int) max(0, min(100, round(100 * (float) $score))) : 0;
    }

    /**
     * Plain text: Markdown links become their words, backticks and tags go, length is capped.
     *
     * @param mixed $value
     */
    private static function text($value, int $max): string
    {
        if (!is_string($value)) {
            return '';
        }
        $value = (string) preg_replace('/\[([^\]]*)\]\([^)]*\)/', '$1', $value);
        $value = trim((string) preg_replace('/\s+/', ' ', str_replace('`', '', strip_tags($value)))); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- This class stays free of WordPress functions; whitespace is collapsed on the next step

        return mb_substr($value, 0, $max);
    }
}
