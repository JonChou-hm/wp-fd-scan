<?php
/**
 * Rank Tracker Class
 *
 * @package RuxoSEO\Features
 * @since 16.1.0
 */

namespace RuxoSEO\Features;

use RuxoSEO\API\Google_Search_Console;

if (!defined('ABSPATH')) {
    exit;
}

class Rank_Tracker
{
    /** @var Google_Search_Console */
    private $gsc;

    public function __construct()
    {
        $this->gsc = new Google_Search_Console();

        // Cron registration
        add_action('ruxoseo_daily_rank_track', [$this, 'run_daily_check']);
        if (!wp_next_scheduled('ruxoseo_daily_rank_track')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'ruxoseo_daily_rank_track');
        }
    }

    /**
     * Get tracked keywords list
     */
    public function get_keywords(): array
    {
        $kws = get_option('ruxoseo_tracked_keywords', []);
        return is_array($kws) ? array_filter(array_map('trim', $kws)) : [];
    }

    /**
     * Add tracked keyword
     */
    public function add_keyword(string $keyword): bool
    {
        $keyword = sanitize_text_field(trim($keyword));
        if (empty($keyword)) {
            return false;
        }

        $kws = $this->get_keywords();
        if (in_array($keyword, $kws, true)) {
            return false;
        }

        $kws[] = $keyword;
        $success = update_option('ruxoseo_tracked_keywords', $kws);

        if ($success) {
            // Fetch initial rank position immediately
            $this->fetch_keyword_rank($keyword, gmdate('Y-m-d', strtotime('-3 days')));
        }

        return $success;
    }

    /**
     * Delete tracked keyword
     */
    public function delete_keyword(string $keyword): bool
    {
        $keyword = sanitize_text_field(trim($keyword));
        $kws = $this->get_keywords();
        
        $idx = array_search($keyword, $kws, true);
        if ($idx === false) {
            return false;
        }

        unset($kws[$idx]);
        $success = update_option('ruxoseo_tracked_keywords', array_values($kws));

        if ($success) {
            global $wpdb;
            $table = $wpdb->prefix . 'ruxoseo_ranks';
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
            $wpdb->delete($table, ['keyword' => $keyword], ['%s']);
        }

        return $success;
    }

    /**
     * Run daily check for all keywords
     */
    public function run_daily_check(): void
    {
        $kws = $this->get_keywords();
        $date = gmdate('Y-m-d', strtotime('-3 days')); // 3 days GSC latency

        foreach ($kws as $kw) {
            $this->fetch_keyword_rank($kw, $date);
        }
    }

    /**
     * Fetch rank and statistics for a specific keyword and date
     */
    public function fetch_keyword_rank(string $keyword, string $date): bool
    {
        if (!$this->gsc->is_connected()) {
            return false;
        }

        $params = [
            'startDate' => $date,
            'endDate'   => $date,
            'dimensions' => ['query'],
            'dimensionFilterGroups' => [
                [
                    'filters' => [
                        [
                            'dimension' => 'query',
                            'operator'  => 'EQUALS',
                            'expression' => $keyword
                        ]
                    ]
                ]
            ],
            'rowLimit' => 1
        ];

        $result = $this->gsc->get_search_analytics($params);

        $position    = 100.0; // Default: Not in top 100
        $clicks      = 0;
        $impressions = 0;

        if ($result['success'] && !empty($result['data'])) {
            $row = $result['data'][0];
            $position    = isset($row['position']) ? (float) $row['position'] : 100.0;
            $clicks      = isset($row['clicks']) ? (int) $row['clicks'] : 0;
            $impressions = isset($row['impressions']) ? (int) $row['impressions'] : 0;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'ruxoseo_ranks';

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
        $exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM %i WHERE keyword = %s AND date = %s", $table, $keyword, $date));

        if ($exists) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
            $wpdb->update(
                $table,
                [
                    'position'    => $position,
                    'clicks'      => $clicks,
                    'impressions' => $impressions
                ],
                ['id' => $exists],
                ['%f', '%d', '%d'],
                ['%d']
            );
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
            $wpdb->insert(
                $table,
                [
                    'keyword'     => $keyword,
                    'position'    => $position,
                    'clicks'      => $clicks,
                    'impressions' => $impressions,
                    'date'        => $date
                ],
                ['%s', '%f', '%d', '%d', '%s']
            );
        }

        return true;
    }

    /**
     * Get position history for a keyword (last N days)
     */
    public function get_keyword_history(string $keyword, int $days = 30): array
    {
        global $wpdb;
        $table = $wpdb->prefix . 'ruxoseo_ranks';

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT date, position, clicks, impressions 
                 FROM %i 
                 WHERE keyword = %s 
                 ORDER BY date ASC 
                 LIMIT %d",
                $table,
                $keyword,
                $days
            )
        );
    }
}
