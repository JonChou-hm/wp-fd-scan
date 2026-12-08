<?php
/**
 * PageSpeed API Class
 *
 * @package RuxoSEO\API
 * @since 16.1.0
 */

namespace RuxoSEO\API;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * PageSpeed class
 *
 * Interacts with Google PageSpeed Insights API
 */
class PageSpeed
{
    /**
     * API Endpoint
     */
    const API_ENDPOINT = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed';

    /**
     * Get PageSpeed Score
     *
     * @param string $url URL to analyze
     * @param string $strategy 'mobile' or 'desktop'
     * @return int|bool Score (0-100) or false on error
     */
    public function get_score($url, $strategy = 'mobile')
    {
        // Check transient first (cache for 24h)
        $transient_key = 'ruxoseo_psi_' . md5($url . $strategy);
        $cached_score = get_transient($transient_key);

        if ($cached_score !== false) {
            return $cached_score;
        }

        $api_url = add_query_arg([
            'url' => $url,
            'strategy' => $strategy,
            'category' => 'performance'
        ], self::API_ENDPOINT);

        // Fetch
        $response = wp_remote_get($api_url, ['timeout' => 60]);

        if (is_wp_error($response)) {
            $this->log_psi('ERROR', "WP_Error pentru URL-ul {$url}: " . $response->get_error_message());
            return false;
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);

        if (isset($body['error']['message'])) {
            $this->log_psi('ERROR', "Eroare PageSpeed API pentru URL-ul {$url}: " . $body['error']['message']);
            return false;
        }

        if (isset($body['lighthouseResult']['categories']['performance']['score'])) {
            // Score is 0-1 (e.g. 0.95), convert to 0-100
            $score = round($body['lighthouseResult']['categories']['performance']['score'] * 100);

            // Cache it
            set_transient($transient_key, $score, DAY_IN_SECONDS);

            return $score;
        }

        $error_msg = isset($body['lighthouseResult']['runtimeError']['message']) 
            ? $body['lighthouseResult']['runtimeError']['message'] 
            : 'Răspuns invalid sau lipsă scor de performanță.';
        $this->log_psi('ERROR', "Eroare audit Lighthouse pentru URL-ul {$url}: " . $error_msg);

        return false;
    }

    /**
     * Get real-user Core Web Vitals (CrUX field data) for a URL.
     *
     * Returns real user metrics from the Chrome UX Report, embedded in the
     * PageSpeed response under loadingExperience. This is real-world data,
     * more valuable than the lab (Lighthouse) score.
     *
     * @param string $url
     * @param string $strategy 'mobile' or 'desktop'
     * @return array|false Field data with LCP, INP, CLS, FCP, or false.
     */
    public function get_field_data($url, $strategy = 'mobile')
    {
        $transient_key = 'ruxoseo_crux_' . md5($url . $strategy);
        $cached = get_transient($transient_key);
        if ($cached !== false) {
            return $cached;
        }

        $api_url = add_query_arg([
            'url' => $url,
            'strategy' => $strategy,
            'category' => 'performance'
        ], self::API_ENDPOINT);

        $response = wp_remote_get($api_url, ['timeout' => 60]);
        if (is_wp_error($response)) {
            return false;
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);

        // loadingExperience = URL-level CrUX; originLoadingExperience = origin-level fallback
        $exp = null;
        if (isset($body['loadingExperience']['metrics'])) {
            $exp = $body['loadingExperience'];
        } elseif (isset($body['originLoadingExperience']['metrics'])) {
            $exp = $body['originLoadingExperience'];
        }

        if (!$exp) {
            // No real-user data available (low traffic pages often lack CrUX data)
            $result = ['has_data' => false];
            set_transient($transient_key, $result, DAY_IN_SECONDS);
            return $result;
        }

        $metrics = $exp['metrics'];
        $map = [
            'LARGEST_CONTENTFUL_PAINT_MS' => 'lcp',
            'INTERACTION_TO_NEXT_PAINT'   => 'inp',
            'CUMULATIVE_LAYOUT_SHIFT_SCORE' => 'cls',
            'FIRST_CONTENTFUL_PAINT_MS'   => 'fcp',
        ];

        $result = ['has_data' => true, 'overall' => $exp['overall_category'] ?? 'NONE'];
        foreach ($map as $key => $short) {
            if (isset($metrics[$key])) {
                $result[$short] = [
                    'percentile' => $metrics[$key]['percentile'] ?? null,
                    'category'   => $metrics[$key]['category'] ?? 'NONE', // FAST / AVERAGE / SLOW
                ];
            }
        }

        set_transient($transient_key, $result, DAY_IN_SECONDS);
        return $result;
    }

    /**
     * Log PageSpeed errors
     */
    private function log_psi($level, $message, $context = [])
    {
        if (class_exists('RuxoSEO\\Includes\\Logger')) {
            \RuxoSEO\Includes\Logger::instance()->log($level, '[PageSpeed] ' . $message, $context);
        } else {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions
            error_log('[Ruxo SEO PageSpeed ' . $level . '] ' . $message);
        }
    }
}
