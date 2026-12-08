<?php
/**
 * DominoPost SEO Suite - Rank Tracker Engine.
 *
 * Tracks specific target keywords with historical position snapshots, position deltas,
 * Google Search Console API synchronization, and summary analytics.
 *
 * @package DominoPost
 */

if (!defined('ABSPATH')) {
    exit;
}

class DominoPost_SEO_Rank_Tracker
{
    const TABLE_NAME = 'dominopost_rank_keywords';
    const CRON_HOOK  = 'dominopost_rank_tracker_daily_sync';

    /**
     * Initialize hooks and scheduled tasks.
     */
    public static function init()
    {
        add_action('init', array(__CLASS__, 'maybe_create_table'));
        add_action(self::CRON_HOOK, array(__CLASS__, 'cron_daily_sync'));

        if (!wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_event(time() + 3600, 'daily', self::CRON_HOOK);
        }
    }

    /**
     * Get the database table name with WordPress prefix.
     *
     * @return string
     */
    public static function get_table_name()
    {
        global $wpdb;
        return isset($wpdb) ? $wpdb->prefix . self::TABLE_NAME : self::TABLE_NAME;
    }

    /**
     * Ensure the custom table exists in the database.
     */
    public static function maybe_create_table()
    {
        global $wpdb;
        if (!isset($wpdb)) {
            return;
        }

        $table = self::get_table_name();
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE IF NOT EXISTS {$table} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            keyword VARCHAR(255) NOT NULL,
            target_url VARCHAR(500) DEFAULT '',
            post_id BIGINT(20) UNSIGNED DEFAULT 0,
            current_position FLOAT DEFAULT 0,
            previous_position FLOAT DEFAULT 0,
            `change` FLOAT DEFAULT 0,
            impressions INT(11) UNSIGNED DEFAULT 0,
            clicks INT(11) UNSIGNED DEFAULT 0,
            ctr FLOAT DEFAULT 0,
            history LONGTEXT DEFAULT '',
            status VARCHAR(20) DEFAULT 'active',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY keyword (keyword)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }

    /**
     * Parse raw string of keywords (multiline or comma-separated) into normalized unique array.
     *
     * @param string $raw
     * @return array
     */
    public static function parse_bulk_keywords($raw)
    {
        if (empty($raw)) {
            return array();
        }

        // Split by newlines and commas
        $tokens = preg_split('/[\r\n,]+/', (string) $raw);
        $result = array();

        foreach ($tokens as $token) {
            $clean = strtolower(trim(strip_tags($token)));
            if ($clean !== '' && !in_array($clean, $result, true)) {
                $result[] = $clean;
            }
        }

        return $result;
    }

    /**
     * Calculate position change between previous and current rank.
     * In SEO rankings: moving from Position 10 to 7 is an improvement of +3 positions.
     * Moving from Position 4 to 9 is a drop of -5 positions.
     *
     * @param float $previous
     * @param float $current
     * @return float
     */
    public static function calculate_position_change($previous, $current)
    {
        $prev = (float) $previous;
        $curr = (float) $current;

        if ($prev <= 0.0 || $curr <= 0.0) {
            return 0.0;
        }

        // Previous minus current: 10 - 7 = +3 (improved)
        return round($prev - $curr, 2);
    }

    /**
     * Append a snapshot entry to the keyword's history timeline, capped to max entries.
     *
     * @param array $history
     * @param array $snapshot { date, position, impressions, clicks, ctr }
     * @param int   $max Max snapshots to retain. Default 60.
     * @return array
     */
    public static function append_history_snapshot($history, $snapshot, $max = 60)
    {
        if (!is_array($history)) {
            $history = array();
        }

        $history[] = array(
            'date'        => isset($snapshot['date']) ? $snapshot['date'] : gmdate('Y-m-d'),
            'position'    => isset($snapshot['position']) ? (float) $snapshot['position'] : 0.0,
            'impressions' => isset($snapshot['impressions']) ? (int) $snapshot['impressions'] : 0,
            'clicks'      => isset($snapshot['clicks']) ? (int) $snapshot['clicks'] : 0,
            'ctr'         => isset($snapshot['ctr']) ? round((float) $snapshot['ctr'], 4) : 0.0,
        );

        if (count($history) > $max) {
            $history = array_slice($history, -$max);
        }

        return $history;
    }

    /**
     * Compute summary KPIs across a list of keyword records.
     *
     * @param array $keywords Array of keyword rows.
     * @return array
     */
    public static function compute_summary_metrics($keywords)
    {
        if (empty($keywords) || !is_array($keywords)) {
            return array(
                'total_keywords'    => 0,
                'average_position'  => 0.0,
                'top_3'             => 0,
                'top_10'            => 0,
                'top_100'           => 0,
                'winners'           => 0,
                'losers'            => 0,
                'total_clicks'      => 0,
                'total_impressions' => 0,
            );
        }

        $total_kw      = count($keywords);
        $sum_positions = 0.0;
        $valid_pos_cnt = 0;
        $top_3         = 0;
        $top_10        = 0;
        $top_100       = 0;
        $winners       = 0;
        $losers        = 0;
        $total_clicks  = 0;
        $total_impr    = 0;

        foreach ($keywords as $kw) {
            $pos = isset($kw['current_position']) ? (float) $kw['current_position'] : 0.0;
            $chg = isset($kw['change']) ? (float) $kw['change'] : 0.0;
            $clk = isset($kw['clicks']) ? (int) $kw['clicks'] : 0;
            $imp = isset($kw['impressions']) ? (int) $kw['impressions'] : 0;

            if ($pos > 0.0) {
                $sum_positions += $pos;
                $valid_pos_cnt++;

                if ($pos <= 3.0) {
                    $top_3++;
                }
                if ($pos <= 10.0) {
                    $top_10++;
                }
                if ($pos <= 100.0) {
                    $top_100++;
                }
            }

            if ($chg > 0.0) {
                $winners++;
            } elseif ($chg < 0.0) {
                $losers++;
            }

            $total_clicks += $clk;
            $total_impr   += $imp;
        }

        $avg_pos = $valid_pos_cnt > 0 ? round($sum_positions / $valid_pos_cnt, 2) : 0.0;

        return array(
            'total_keywords'    => $total_kw,
            'average_position'  => $avg_pos,
            'top_3'             => $top_3,
            'top_10'            => $top_10,
            'top_100'           => $top_100,
            'winners'           => $winners,
            'losers'            => $losers,
            'total_clicks'      => $total_clicks,
            'total_impressions' => $total_impr,
        );
    }

    /**
     * Build Google Search Console API payload for an exact-match query.
     *
     * @param string $keyword Target keyword.
     * @param string $start_date
     * @param string $end_date
     * @return array
     */
    public static function build_gsc_query_payload($keyword, $start_date, $end_date)
    {
        return array(
            'startDate'  => $start_date,
            'endDate'    => $end_date,
            'dimensions' => array('query'),
            'rowLimit'   => 1,
            'dimensionFilterGroups' => array(
                array(
                    'filters' => array(
                        array(
                            'dimension'  => 'query',
                            'operator'   => 'equals',
                            'expression' => strtolower(trim($keyword)),
                        ),
                    ),
                ),
            ),
        );
    }

    /**
     * Extract metrics for a specific keyword from a GSC API response.
     *
     * @param array  $gsc_response Decoded GSC query response.
     * @param string $keyword
     * @return array|null
     */
    public static function extract_metric_from_gsc($gsc_response, $keyword)
    {
        if (empty($gsc_response['rows']) || !is_array($gsc_response['rows'])) {
            return null;
        }

        $kw_target = strtolower(trim($keyword));

        foreach ($gsc_response['rows'] as $row) {
            $key = isset($row['keys'][0]) ? strtolower(trim($row['keys'][0])) : '';
            if ($key === $kw_target) {
                return array(
                    'position'    => isset($row['position']) ? round((float) $row['position'], 1) : 0.0,
                    'impressions' => isset($row['impressions']) ? (int) $row['impressions'] : 0,
                    'clicks'      => isset($row['clicks']) ? (int) $row['clicks'] : 0,
                    'ctr'         => isset($row['ctr']) ? round((float) $row['ctr'], 4) : 0.0,
                );
            }
        }

        return null;
    }

    /**
     * Add a keyword to the tracking table.
     *
     * @param string $keyword
     * @param string $target_url
     * @param int    $post_id
     * @return int|false
     */
    public static function add_keyword($keyword, $target_url = '', $post_id = 0)
    {
        global $wpdb;
        $clean_kw = strtolower(trim(strip_tags($keyword)));
        if ($clean_kw === '') {
            return false;
        }

        if (!isset($wpdb)) {
            return 1; // CLI fallback
        }

        $table = self::get_table_name();
        $existing = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE keyword = %s", $clean_kw));
        if ($existing) {
            return (int) $existing;
        }

        $res = $wpdb->insert(
            $table,
            array(
                'keyword'           => $clean_kw,
                'target_url'        => esc_url_raw($target_url),
                'post_id'           => (int) $post_id,
                'current_position'  => 0,
                'previous_position' => 0,
                'change'            => 0,
                'impressions'       => 0,
                'clicks'            => 0,
                'ctr'               => 0,
                'history'           => '[]',
                'status'            => 'active',
                'created_at'        => current_time('mysql'),
            ),
            array('%s', '%s', '%d', '%f', '%f', '%f', '%d', '%d', '%f', '%s', '%s', '%s')
        );

        return $res ? $wpdb->insert_id : false;
    }

    /**
     * Count tracked keywords associated with a specific post ID.
     *
     * @param int $post_id
     * @return int
     */
    public static function count_keywords_for_post($post_id)
    {
        global $wpdb;
        if (!isset($wpdb)) {
            return 0;
        }
        $table = self::get_table_name();
        return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE post_id = %d", (int) $post_id));
    }

    /**
     * Delete a keyword by ID or keyword string.
     *
     * @param int|string $id_or_keyword
     * @return bool
     */
    public static function delete_keyword($id_or_keyword)
    {
        global $wpdb;
        if (!isset($wpdb)) {
            return true;
        }

        $table = self::get_table_name();
        if (is_numeric($id_or_keyword)) {
            return (bool) $wpdb->delete($table, array('id' => (int) $id_or_keyword), array('%d'));
        }

        return (bool) $wpdb->delete($table, array('keyword' => strtolower(trim($id_or_keyword))), array('%s'));
    }

    /**
     * Get tracked keywords with optional search, sorting, and pagination.
     *
     * @param array $args
     * @return array
     */
    public static function get_keywords($args = array())
    {
        global $wpdb;
        if (!isset($wpdb)) {
            return array();
        }

        $table   = self::get_table_name();
        $search  = isset($args['search']) ? sanitize_text_field(trim($args['search'])) : '';
        $orderby = isset($args['orderby']) && in_array($args['orderby'], array('keyword', 'current_position', 'change', 'clicks', 'impressions', 'created_at'), true) ? $args['orderby'] : 'current_position';
        $order   = isset($args['order']) && strtoupper($args['order']) === 'DESC' ? 'DESC' : 'ASC';
        $limit   = isset($args['limit']) ? max(1, (int) $args['limit']) : 100;
        $offset  = isset($args['offset']) ? max(0, (int) $args['offset']) : 0;

        $where = "WHERE 1=1";
        $params = array();

        if ($search !== '') {
            $where .= " AND keyword LIKE %s";
            $params[] = '%' . $wpdb->esc_like($search) . '%';
        }

        $sql = "SELECT * FROM {$table} {$where} ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d";
        $params[] = $limit;
        $params[] = $offset;

        $results = $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A);
        if (!$results) {
            return array();
        }

        foreach ($results as &$r) {
            $r['id']                = (int) $r['id'];
            $r['current_position']  = (float) $r['current_position'];
            $r['previous_position'] = (float) $r['previous_position'];
            $r['change']            = (float) $r['change'];
            $r['impressions']       = (int) $r['impressions'];
            $r['clicks']            = (int) $r['clicks'];
            $r['ctr']               = (float) $r['ctr'];
            $r['history']           = !empty($r['history']) ? json_decode($r['history'], true) : array();
        }

        return $results;
    }

    /**
     * Sync keyword rankings from Google Search Console if connected.
     *
     * @param int|array $keyword_row
     * @return array|false
     */
    public static function sync_keyword($keyword_row)
    {
        global $wpdb;
        if (!isset($wpdb)) {
            return false;
        }

        $table = self::get_table_name();
        if (is_numeric($keyword_row)) {
            $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", (int) $keyword_row), ARRAY_A);
        } else {
            $row = $keyword_row;
        }

        if (!$row) {
            return false;
        }

        // Query GSC via DominoPost_GSC if available
        $tokens = get_option('dominopost_gsc_tokens', array());
        if (empty($tokens['access_token'])) {
            return false;
        }

        $site_url = isset($tokens['site_url']) ? $tokens['site_url'] : get_site_url();
        $end_date = gmdate('Y-m-d', strtotime('-3 days')); // GSC typically 3 days delayed
        $start_date = gmdate('Y-m-d', strtotime('-30 days'));

        $body = self::build_gsc_query_payload($row['keyword'], $start_date, $end_date);
        $api_url = "https://www.googleapis.com/webmasters/v3/sites/" . urlencode($site_url) . "/searchAnalytics/query";

        $response = wp_remote_post($api_url, array(
            'headers' => array(
                'Authorization' => 'Bearer ' . $tokens['access_token'],
                'Content-Type'  => 'application/json',
            ),
            'body'    => json_encode($body),
            'timeout' => 15,
        ));

        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            return false;
        }

        $data = json_decode(wp_remote_retrieve_body($response), true);
        $metric = self::extract_metric_from_gsc($data, $row['keyword']);

        if (!$metric) {
            return false;
        }

        $curr_pos = $metric['position'];
        $prev_pos = (float) $row['current_position'];
        $change   = self::calculate_position_change($prev_pos, $curr_pos);

        $history  = !empty($row['history']) ? (is_array($row['history']) ? $row['history'] : json_decode($row['history'], true)) : array();
        $history  = self::append_history_snapshot($history, array(
            'date'        => gmdate('Y-m-d'),
            'position'    => $curr_pos,
            'impressions' => $metric['impressions'],
            'clicks'      => $metric['clicks'],
            'ctr'         => $metric['ctr'],
        ));

        $wpdb->update(
            $table,
            array(
                'current_position'  => $curr_pos,
                'previous_position' => $prev_pos > 0 ? $prev_pos : $curr_pos,
                'change'            => $change,
                'impressions'       => $metric['impressions'],
                'clicks'            => $metric['clicks'],
                'ctr'               => $metric['ctr'],
                'history'           => json_encode($history),
                'updated_at'        => current_time('mysql'),
            ),
            array('id' => $row['id']),
            array('%f', '%f', '%f', '%d', '%d', '%f', '%s', '%s'),
            array('%d')
        );

        return array(
            'id'               => $row['id'],
            'keyword'          => $row['keyword'],
            'current_position' => $curr_pos,
            'change'           => $change,
            'impressions'      => $metric['impressions'],
            'clicks'           => $metric['clicks'],
        );
    }

    /**
     * WP-Cron daily synchronization task.
     */
    public static function cron_daily_sync()
    {
        $keywords = self::get_keywords(array('limit' => 200));
        foreach ($keywords as $kw) {
            self::sync_keyword($kw);
        }
    }
}
