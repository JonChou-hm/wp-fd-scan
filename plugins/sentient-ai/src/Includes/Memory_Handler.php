<?php
namespace SentientAi;

defined('ABSPATH') || exit;

class Memory_Handler {

    public static function init() {
        add_action('init', [__CLASS__, 'ensure_tables_exist']);
        add_action('wp_ajax_sentient_ai_learning_stats', [__CLASS__, 'ajax_learning_stats']);
    }

    public static function ensure_tables_exist() {
        $cache_key = 'sentient_ai_learning_tables_v1';
        if (get_transient($cache_key)) {
            return;
        }
        self::create_tables();
        set_transient($cache_key, true, HOUR_IN_SECONDS);
    }

    public static function create_tables() {
        global $wpdb;

        $charset_collate = $wpdb->get_charset_collate();

        // Learning interactions table
        $interactions_table = $wpdb->prefix . 'sentient_ai_interactions';
        $sql1 = "CREATE TABLE $interactions_table (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            session_id VARCHAR(64) NOT NULL,
            query_text TEXT NOT NULL,
            response_text TEXT NOT NULL,
            response_type VARCHAR(20) NOT NULL DEFAULT 'ai',
            topic VARCHAR(100) DEFAULT NULL,
            satisfaction FLOAT DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_session (session_id),
            KEY idx_topic (topic),
            KEY idx_satisfaction (satisfaction),
            KEY idx_created (created_at)
        ) $charset_collate;";

        // Topics table
        $topics_table = $wpdb->prefix . 'sentient_ai_topics';
        $sql2 = "CREATE TABLE $topics_table (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            topic_name VARCHAR(100) NOT NULL,
            query_count INT DEFAULT 0,
            avg_satisfaction FLOAT DEFAULT 0,
            auto_generated_faq INT DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uk_topic (topic_name),
            KEY idx_query_count (query_count)
        ) $charset_collate;";

        // Answer quality table
        $quality_table = $wpdb->prefix . 'sentient_ai_answer_quality';
        $sql3 = "CREATE TABLE $quality_table (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            interaction_id BIGINT(20) UNSIGNED NOT NULL,
            thumbs_up INT DEFAULT 0,
            thumbs_down INT DEFAULT 0,
            follow_up_count INT DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_interaction (interaction_id)
        ) $charset_collate;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql1);
        dbDelta($sql2);
        dbDelta($sql3);
    }

    /**
     * Track an interaction for learning
     *
     * @param string $session_id
     * @param string $query
     * @param string $response
     * @param string $response_type faq|ai
     * @param string|null $topic
     * @return int|false Insert ID or false
     */
    public static function track_interaction($session_id, $query, $response, $response_type = 'ai', $topic = null) {
        global $wpdb;

        if (!\get_option('sentient_ai_learning_enabled', true)) {
            return false;
        }

        $table_name = $wpdb->prefix . 'sentient_ai_interactions';

        $wpdb->insert(
            $table_name,
            [
                'session_id'     => sanitize_text_field($session_id),
                'query_text'     => wp_strip_all_tags($query),
                'response_text'  => wp_strip_all_tags($response),
                'response_type'  => $response_type,
                'topic'          => $topic ? sanitize_text_field($topic) : null,
                'created_at'     => current_time('mysql'),
            ],
            ['%s', '%s', '%s', '%s', '%s', '%s']
        );

        return $wpdb->insert_id;
    }

    /**
     * Record user satisfaction (thumbs up/down)
     *
     * @param int $interaction_id
     * @param int $rating 1 for up, -1 for down
     */
    public static function record_satisfaction($interaction_id, $rating) {
        global $wpdb;

        $quality_table = $wpdb->prefix . 'sentient_ai_answer_quality';
        $interaction_table = $wpdb->prefix . 'sentient_ai_interactions';

        // Check if quality record exists
        $existing = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id FROM {$quality_table} WHERE interaction_id = %d",
                intval($interaction_id)
            )
        );

        if ($existing) {
            if ($rating > 0) {
                $wpdb->query(
                    $wpdb->prepare(
                        "UPDATE {$quality_table} SET thumbs_up = thumbs_up + 1 WHERE interaction_id = %d",
                        intval($interaction_id)
                    )
                );
            } else {
                $wpdb->query(
                    $wpdb->prepare(
                        "UPDATE {$quality_table} SET thumbs_down = thumbs_down + 1 WHERE interaction_id = %d",
                        intval($interaction_id)
                    )
                );
            }
        } else {
            $wpdb->insert(
                $quality_table,
                [
                    'interaction_id' => intval($interaction_id),
                    'thumbs_up'      => $rating > 0 ? 1 : 0,
                    'thumbs_down'    => $rating < 0 ? 1 : 0,
                ],
                ['%d', '%d', '%d']
            );
        }

        // Update interaction satisfaction
        $satisfaction = $rating > 0 ? 1.0 : 0.0;
        $wpdb->update(
            $interaction_table,
            ['satisfaction' => $satisfaction],
            ['id' => intval($interaction_id)],
            ['%f'],
            ['%d']
        );

        // Update topic stats
        $topic = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT topic FROM {$interaction_table} WHERE id = %d",
                intval($interaction_id)
            )
        );

        if ($topic) {
            self::update_topic_stats($topic);
        }
    }

    /**
     * Record a follow-up question (indicates previous answer wasn't sufficient)
     *
     * @param int $interaction_id
     */
    public static function record_follow_up($interaction_id) {
        global $wpdb;

        $quality_table = $wpdb->prefix . 'sentient_ai_answer_quality';

        $existing = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id FROM {$quality_table} WHERE interaction_id = %d",
                intval($interaction_id)
            )
        );

        if ($existing) {
            $wpdb->query(
                $wpdb->prepare(
                    "UPDATE {$quality_table} SET follow_up_count = follow_up_count + 1 WHERE interaction_id = %d",
                    intval($interaction_id)
                )
            );
        } else {
            $wpdb->insert(
                $quality_table,
                [
                    'interaction_id'  => intval($interaction_id),
                    'follow_up_count' => 1,
                ],
                ['%d', '%d']
            );
        }
    }

    /**
     * Update topic statistics
     *
     * @param string $topic
     */
    public static function update_topic_stats($topic) {
        global $wpdb;

        $topics_table = $wpdb->prefix . 'sentient_ai_topics';
        $interactions_table = $wpdb->prefix . 'sentient_ai_interactions';

        $stats = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT COUNT(*) as count, AVG(satisfaction) as avg_sat
                 FROM {$interactions_table}
                 WHERE topic = %s AND satisfaction IS NOT NULL",
                sanitize_text_field($topic)
            )
        );

        if ($stats) {
            $wpdb->query(
                $wpdb->prepare(
                    "INSERT INTO {$topics_table} (topic_name, query_count, avg_satisfaction, updated_at)
                     VALUES (%s, %d, %s, %s)
                     ON DUPLICATE KEY UPDATE
                     query_count = VALUES(query_count),
                     avg_satisfaction = VALUES(avg_satisfaction),
                     updated_at = VALUES(updated_at)",
                    sanitize_text_field($topic),
                    intval($stats->count),
                    round(floatval($stats->avg_sat), 3),
                    current_time('mysql')
                )
            );
        }
    }

    /**
     * Get learning statistics
     *
     * @param int $days
     * @return array
     */
    public static function get_stats($days = 30) {
        global $wpdb;

        $interactions_table = $wpdb->prefix . 'sentient_ai_interactions';
        $topics_table = $wpdb->prefix . 'sentient_ai_topics';
        $quality_table = $wpdb->prefix . 'sentient_ai_answer_quality';

        $date = gmdate('Y-m-d H:i:s', strtotime("-{$days} days"));

        // Total interactions
        $total = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$interactions_table} WHERE created_at >= %s",
                $date
            )
        );

        // Unique queries
        $unique_queries = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(DISTINCT query_text) FROM {$interactions_table} WHERE created_at >= %s",
                $date
            )
        );

        // Average satisfaction
        $avg_satisfaction = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT AVG(satisfaction) FROM {$interactions_table} WHERE created_at >= %s AND satisfaction IS NOT NULL",
                $date
            )
        );

        // Thumbs up/down
        $thumbs = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT SUM(thumbs_up) as up, SUM(thumbs_down) as down
                 FROM {$quality_table}
                 WHERE created_at >= %s",
                $date
            )
        );

        // Top topics
        $top_topics = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT topic, COUNT(*) as count, AVG(satisfaction) as avg_sat
                 FROM {$interactions_table}
                 WHERE created_at >= %s AND topic IS NOT NULL
                 GROUP BY topic
                 ORDER BY count DESC
                 LIMIT 10",
                $date
            )
        );

        // Low quality answers (thumbs down or multiple follow-ups)
        $low_quality = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$quality_table}
                 WHERE created_at >= %s AND (thumbs_down > 0 OR follow_up_count >= 3)",
                $date
            )
        );

        // Auto-generated FAQs pending review
        $pending_faqs = $wpdb->get_var(
            "SELECT COUNT(*) FROM {$topics_table} WHERE auto_generated_faq = 0 AND query_count >= 5"
        );

        return [
            'total_interactions' => intval($total),
            'unique_queries'     => intval($unique_queries),
            'avg_satisfaction'   => $avg_satisfaction ? round(floatval($avg_satisfaction), 3) : 0,
            'thumbs_up'          => intval($thumbs->up ?? 0),
            'thumbs_down'        => intval($thumbs->down ?? 0),
            'top_topics'         => $top_topics ?: [],
            'low_quality_count'  => intval($low_quality),
            'pending_faqs'       => intval($pending_faqs),
            'days'               => $days,
        ];
    }

    /**
     * Get top queries for a topic
     *
     * @param string $topic
     * @param int $limit
     * @return array
     */
    public static function get_topic_queries($topic, $limit = 10) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'sentient_ai_interactions';

        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT query_text, response_text, satisfaction, COUNT(*) as ask_count
                 FROM {$table_name}
                 WHERE topic = %s
                 GROUP BY query_text
                 ORDER BY ask_count DESC
                 LIMIT %d",
                sanitize_text_field($topic),
                $limit
            )
        ) ?: [];
    }

    /**
     * Get all topics with stats
     *
     * @param int $limit
     * @return array
     */
    public static function get_topics($limit = 50) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'sentient_ai_topics';

        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table_name} ORDER BY query_count DESC LIMIT %d",
                $limit
            )
        ) ?: [];
    }

    /**
     * Get low quality interactions for review
     *
     * @param int $limit
     * @return array
     */
    public static function get_low_quality($limit = 20) {
        global $wpdb;

        $interactions_table = $wpdb->prefix . 'sentient_ai_interactions';
        $quality_table = $wpdb->prefix . 'sentient_ai_answer_quality';

        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT i.id, i.query_text, i.response_text, i.topic, i.created_at,
                        q.thumbs_up, q.thumbs_down, q.follow_up_count
                 FROM {$interactions_table} i
                 LEFT JOIN {$quality_table} q ON i.id = q.interaction_id
                 WHERE q.thumbs_down > 0 OR q.follow_up_count >= 3
                 ORDER BY i.created_at DESC
                 LIMIT %d",
                $limit
            )
        ) ?: [];
    }

    /**
     * AJAX handler for learning stats
     */
    public static function ajax_learning_stats() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized', 403);
        }
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(\wp_unslash($_POST['nonce'])), 'sentient_ai_query_nonce')) {
            wp_send_json_error('Security check failed.');
        }

        $stats = self::get_stats(30);
        wp_send_json_success($stats);
    }
}
