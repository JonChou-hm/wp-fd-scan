<?php
namespace SentientAi;

defined('ABSPATH') || exit;

class Sentiment_Analyzer {

    /**
     * Emotion categories with keyword patterns
     */
    private static $emotion_patterns = [
        'frustrated' => [
            'keywords' => [
                'stupid', 'broken', 'useless', 'waste', 'terrible', 'awful', 'hate',
                'angry', 'frustrated', 'annoying', 'doesn\'t work', 'not working',
                'fix this', 'garbage', 'trash', 'horrible', 'worst', 'pathetic',
                'rip off', 'scam', 'fraud', 'unacceptable', 'ridiculous', 'absurd',
                'done with', 'sick of', 'tired of', 'fed up', 'bs', 'damn',
            ],
            'weight' => 1.0,
        ],
        'confused' => [
            'keywords' => [
                'don\'t understand', 'confused', 'unclear', 'explain',
                'what do you mean', 'can you clarify', 'i\'m lost', 'doesn\'t make sense',
                'help me understand', 'what is this', 'how do i', 'where can i',
                'i don\'t get it', 'no idea', 'no clue', 'mind explaining',
                'i\'m confused', 'this is confusing', 'i don\'t know how',
            ],
            'weight' => 0.8,
        ],
        'urgent' => [
            'keywords' => [
                'urgent', 'asap', 'immediately', 'emergency', 'critical',
                'outage', 'urgent help', 'need now', 'right now',
                'time sensitive', 'deadline', 'critical issue', 'production down',
                'site down', 'not responding', 'crashed', 'fatal', 'severe',
            ],
            'weight' => 0.9,
        ],
        'happy' => [
            'keywords' => [
                'thanks', 'thank you', 'great', 'awesome', 'perfect', 'love',
                'excellent', 'amazing', 'fantastic', 'wonderful', 'brilliant',
                'helpful', 'appreciate', 'cheers', 'kudos', 'well done',
                'you\'re the best', 'saved me', 'exactly what i needed',
            ],
            'weight' => 0.7,
        ],
        'neutral' => [
            'keywords' => [],
            'weight' => 0.0,
        ],
    ];

    /**
     * Analyze sentiment of a message
     *
     * @param string $message The user message
     * @return array ['emotion' => string, 'confidence' => float, 'scores' => array]
     */
    public static function analyze($message) {
        $message_lower = strtolower(trim($message));
        $scores = [];

        foreach (self::$emotion_patterns as $emotion => $config) {
            if ($emotion === 'neutral') continue;

            $score = 0;
            $matched = [];

            foreach ($config['keywords'] as $keyword) {
                if (strpos($message_lower, $keyword) !== false) {
                    $score += $config['weight'];
                    $matched[] = $keyword;
                }
            }

            // Normalize by keyword count to prevent long messages from always being "frustrated"
            if (count($config['keywords']) > 0) {
                $score = min(1.0, $score / max(1, count($config['keywords']) * 0.3));
            }

            $scores[$emotion] = [
                'score'   => round($score, 3),
                'matched' => $matched,
            ];
        }

        // Find dominant emotion
        $dominant = 'neutral';
        $dominant_score = 0;

        foreach ($scores as $emotion => $data) {
            if ($data['score'] > $dominant_score) {
                $dominant_score = $data['score'];
                $dominant = $emotion;
            }
        }

        // Only classify if confidence is above threshold
        $threshold = 0.10;
        if ($dominant_score < $threshold) {
            $dominant = 'neutral';
            $dominant_score = 0;
        }

        return [
            'emotion'    => $dominant,
            'confidence' => round($dominant_score, 3),
            'scores'     => $scores,
        ];
    }

    /**
     * Get emoji for emotion
     *
     * @param string $emotion
     * @return string
     */
    public static function get_emoji($emotion) {
        $emojis = [
            'frustrated' => '😤',
            'confused'   => '😕',
            'urgent'     => '🚨',
            'happy'      => '😊',
            'neutral'    => '💬',
        ];

        return $emojis[$emotion] ?? '💬';
    }

    /**
     * Get CSS class for emotion
     *
     * @param string $emotion
     * @return string
     */
    public static function get_css_class($emotion) {
        return 'sentientai-emotion-' . $emotion;
    }

    /**
     * Get human-readable label for emotion
     *
     * @param string $emotion
     * @return string
     */
    public static function get_label($emotion) {
        $labels = [
            'frustrated' => 'Frustrated',
            'confused'   => 'Confused',
            'urgent'     => 'Urgent',
            'happy'      => 'Happy',
            'neutral'    => 'Neutral',
        ];

        return $labels[$emotion] ?? 'Neutral';
    }

    /**
     * Check if user has been frustrated multiple times in a session
     *
     * @param string $session_id
     * @param int $threshold Number of frustrated messages to trigger escalation
     * @return bool
     */
    public static function is_persistently_frustrated($session_id, $threshold = 3) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'sentient_ai_conversations';

        $recent_messages = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT message FROM {$table_name}
                 WHERE session_id = %s AND role = 'user'
                 ORDER BY id DESC LIMIT %d",
                sanitize_text_field($session_id),
                $threshold
            )
        );

        if (count($recent_messages) < $threshold) {
            return false;
        }

        $frustrated_count = 0;
        foreach ($recent_messages as $msg) {
            $result = self::analyze($msg->message);
            if ($result['emotion'] === 'frustrated' && $result['confidence'] > 0.2) {
                $frustrated_count++;
            }
        }

        return $frustrated_count >= $threshold;
    }

    /**
     * Save sentiment data to log
     *
     * @param int $log_id
     * @param array $sentiment_data
     */
    public static function save_sentiment($log_id, $sentiment_data) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'sentient_ai_logs';

        // Add sentiment column if it doesn't exist
        self::ensure_columns();

        $wpdb->update(
            $table_name,
            [
                'user_sentiment' => $sentiment_data['emotion'],
                'sentiment_score' => $sentiment_data['confidence'],
            ],
            ['id' => intval($log_id)],
            ['%s', '%f'],
            ['%d']
        );
    }

    /**
     * Ensure sentiment columns exist in logs table
     */
    private static function ensure_columns() {
        global $wpdb;

        $table_name = $wpdb->prefix . 'sentient_ai_logs';

        $column_exists = $wpdb->get_var(
            "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = '{$wpdb->dbname}'
             AND TABLE_NAME = '{$table_name}'
             AND COLUMN_NAME = 'user_sentiment'"
        );

        if (!$column_exists) {
            $wpdb->query(
                "ALTER TABLE {$table_name} ADD COLUMN user_sentiment VARCHAR(20) DEFAULT NULL AFTER sources"
            );
            $wpdb->query(
                "ALTER TABLE {$table_name} ADD COLUMN sentiment_score FLOAT DEFAULT NULL AFTER user_sentiment"
            );
        }
    }

    /**
     * Get sentiment statistics
     *
     * @param int $days Number of days to analyze
     * @return array
     */
    public static function get_stats($days = 30) {
        global $wpdb;

        self::ensure_columns();

        $table_name = $wpdb->prefix . 'sentient_ai_logs';
        $date = gmdate('Y-m-d H:i:s', strtotime("-{$days} days"));

        $results = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT user_sentiment, COUNT(*) as count, AVG(sentiment_score) as avg_score
                 FROM {$table_name}
                 WHERE created_at >= %s AND user_sentiment IS NOT NULL
                 GROUP BY user_sentiment",
                $date
            )
        );

        $stats = [
            'frustrated' => ['count' => 0, 'avg_score' => 0],
            'confused'   => ['count' => 0, 'avg_score' => 0],
            'urgent'     => ['count' => 0, 'avg_score' => 0],
            'happy'      => ['count' => 0, 'avg_score' => 0],
            'neutral'    => ['count' => 0, 'avg_score' => 0],
        ];

        foreach ($results as $row) {
            if (isset($stats[$row->user_sentiment])) {
                $stats[$row->user_sentiment] = [
                    'count'     => intval($row->count),
                    'avg_score' => round(floatval($row->avg_score), 3),
                ];
            }
        }

        // Calculate totals
        $total = array_sum(array_column($stats, 'count'));
        $stats['total'] = $total;
        $stats['days'] = $days;

        return $stats;
    }

    /**
     * Get frustrated queries for admin review
     *
     * @param int $limit
     * @return array
     */
    public static function get_frustrated_queries($limit = 20) {
        global $wpdb;

        self::ensure_columns();

        $table_name = $wpdb->prefix . 'sentient_ai_logs';

        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, query, response, user_sentiment, sentiment_score, created_at
                 FROM {$table_name}
                 WHERE user_sentiment = 'frustrated' AND sentiment_score > 0.3
                 ORDER BY created_at DESC
                 LIMIT %d",
                $limit
            )
        ) ?: [];
    }
}
