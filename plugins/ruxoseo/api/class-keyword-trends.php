<?php
/**
 * Keyword Trends API
 *
 * Fetches relative interest data for a keyword from Google Trends'
 * public daily-trends / related endpoint. Google Trends has no official
 * API, so this uses the same public JSON endpoints the trends.google.com
 * site uses. Results are cached to avoid rate limiting.
 *
 * @package RuxoSEO\API
 */

namespace RuxoSEO\API;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Keyword_Trends class.
 */
class Keyword_Trends
{
    /**
     * Get interest/trend info for a keyword.
     *
     * @param string $keyword
     * @param string $geo Two-letter country code (e.g. RO, US).
     * @return array { has_data, interest (0-100), trend ('rising'|'stable'|'falling'), related[] }
     */
    public function get_interest($keyword, $geo = 'RO')
    {
        $keyword = trim($keyword);
        if ($keyword === '') {
            return ['has_data' => false];
        }

        $cache_key = 'ruxoseo_trend_' . md5($keyword . $geo);
        $cached = get_transient($cache_key);
        if ($cached !== false) {
            return $cached;
        }

        // Step 1: get a token for the timeseries widget
        $explore_url = add_query_arg([
            'hl'  => 'en-US',
            'tz'  => '-120',
            'req' => wp_json_encode([
                'comparisonItem' => [[
                    'keyword' => $keyword,
                    'geo'     => $geo,
                    'time'    => 'today 12-m',
                ]],
                'category' => 0,
                'property' => '',
            ]),
        ], 'https://trends.google.com/trends/api/explore');

        $response = wp_remote_get($explore_url, [
            'timeout' => 20,
            'headers' => ['User-Agent' => 'Mozilla/5.0 (compatible; RuxoSEO/1.0)'],
        ]);

        if (is_wp_error($response)) {
            return $this->cache_and_return($cache_key, ['has_data' => false, 'error' => 'connection']);
        }

        $body = wp_remote_retrieve_body($response);
        // Google prefixes the JSON with ")]}',\n" — strip it
        $body = preg_replace('/^\)\]\}\',?\s*/', '', $body);
        $data = json_decode($body, true);

        if (empty($data['widgets'])) {
            return $this->cache_and_return($cache_key, ['has_data' => false]);
        }

        $token = '';
        $req = null;
        foreach ($data['widgets'] as $widget) {
            if (isset($widget['id']) && $widget['id'] === 'TIMESERIES') {
                $token = $widget['token'] ?? '';
                $req = $widget['request'] ?? null;
                break;
            }
        }

        if (!$token || !$req) {
            return $this->cache_and_return($cache_key, ['has_data' => false]);
        }

        // Step 2: fetch the multiline timeseries with the token
        $ts_url = add_query_arg([
            'hl'    => 'en-US',
            'tz'    => '-120',
            'req'   => wp_json_encode($req),
            'token' => $token,
        ], 'https://trends.google.com/trends/api/widgetdata/multiline');

        $ts_response = wp_remote_get($ts_url, [
            'timeout' => 20,
            'headers' => ['User-Agent' => 'Mozilla/5.0 (compatible; RuxoSEO/1.0)'],
        ]);

        if (is_wp_error($ts_response)) {
            return $this->cache_and_return($cache_key, ['has_data' => false, 'error' => 'connection']);
        }

        $ts_body = wp_remote_retrieve_body($ts_response);
        $ts_body = preg_replace('/^\)\]\}\',?\s*/', '', $ts_body);
        $ts_data = json_decode($ts_body, true);

        if (empty($ts_data['default']['timelineData'])) {
            return $this->cache_and_return($cache_key, ['has_data' => false]);
        }

        // Extract values
        $values = [];
        foreach ($ts_data['default']['timelineData'] as $point) {
            if (isset($point['value'][0])) {
                $values[] = (int) $point['value'][0];
            }
        }

        if (empty($values)) {
            return $this->cache_and_return($cache_key, ['has_data' => false]);
        }

        $current = end($values);
        $count = count($values);
        // Compare last quarter average vs previous quarter average for trend
        $recent = array_slice($values, -max(1, (int) ($count / 4)));
        $earlier = array_slice($values, 0, max(1, (int) ($count / 4)));
        $recent_avg = array_sum($recent) / count($recent);
        $earlier_avg = array_sum($earlier) / max(1, count($earlier));

        $trend = 'stable';
        if ($recent_avg > $earlier_avg * 1.2) {
            $trend = 'rising';
        } elseif ($recent_avg < $earlier_avg * 0.8) {
            $trend = 'falling';
        }

        $result = [
            'has_data' => true,
            'interest' => $current,      // 0-100 relative interest (latest)
            'peak'     => max($values),
            'trend'    => $trend,
            'geo'      => $geo,
        ];

        return $this->cache_and_return($cache_key, $result);
    }

    /**
     * Cache result for 12h and return it.
     *
     * @param string $key
     * @param array  $value
     * @return array
     */
    private function cache_and_return($key, $value)
    {
        set_transient($key, $value, 12 * HOUR_IN_SECONDS);
        return $value;
    }
}
