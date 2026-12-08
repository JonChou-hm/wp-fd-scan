<?php
namespace SentientAi;

defined('ABSPATH') || exit;

class Topic_Clusterer {

    /**
     * Common stop words to ignore in topic detection
     */
    private static $stop_words = [
        'a', 'an', 'the', 'is', 'are', 'was', 'were', 'be', 'been', 'being',
        'have', 'has', 'had', 'do', 'does', 'did', 'will', 'would', 'could',
        'should', 'may', 'might', 'can', 'shall', 'to', 'of', 'in', 'for',
        'on', 'with', 'at', 'by', 'from', 'as', 'into', 'through', 'during',
        'before', 'after', 'above', 'below', 'between', 'out', 'off', 'over',
        'under', 'again', 'further', 'then', 'once', 'here', 'there', 'when',
        'where', 'why', 'how', 'all', 'each', 'every', 'both', 'few', 'more',
        'most', 'other', 'some', 'such', 'no', 'nor', 'not', 'only', 'own',
        'same', 'so', 'than', 'too', 'very', 'just', 'because', 'but', 'and',
        'or', 'if', 'while', 'about', 'against', 'it', 'its', 'i', 'me', 'my',
        'we', 'our', 'you', 'your', 'he', 'him', 'his', 'she', 'her', 'they',
        'them', 'their', 'what', 'which', 'who', 'whom', 'this', 'that', 'these',
        'those', 'am', 'don', 'doesn', 'didn', 'won', 'wouldn', 'couldn', 'shouldn',
        'isn', 'aren', 'wasn', 'weren', 'hasn', 'haven', 'hadn', 'let', 'us',
        'like', 'get', 'got', 'know', 'want', 'need', 'tell', 'show', 'make',
        'go', 'see', 'come', 'take', 'use', 'find', 'give', 'help', 'try',
        'please', 'thanks', 'thank', 'hello', 'hi', 'hey', 'yes', 'yeah',
    ];

    /**
     * Extract topic from a query
     *
     * @param string $query
     * @return string|null Topic name or null
     */
    public static function extract_topic($query) {
        if (!\get_option('sentient_ai_learning_enabled', true)) {
            return null;
        }

        $words = self::tokenize($query);

        if (count($words) < 2) {
            return null;
        }

        // Get meaningful words (not stop words)
        $meaningful = array_filter($words, function($word) {
            return !in_array($word, self::$stop_words) && strlen($word) > 2;
        });

        if (empty($meaningful)) {
            return null;
        }

        // Take top 2-3 meaningful words as topic
        $topic_words = array_slice($meaningful, 0, 3);
        $topic = implode(' ', $topic_words);

        return $topic;
    }

    /**
     * Tokenize a string into words
     *
     * @param string $text
     * @return array
     */
    private static function tokenize($text) {
        $text = strtolower($text);
        $text = preg_replace('/[^\w\s]/', ' ', $text);
        $words = preg_split('/\s+/', $text, -1, PREG_SPLIT_NO_EMPTY);
        return $words;
    }

    /**
     * Calculate similarity between two topics
     *
     * @param string $topic1
     * @param string $topic2
     * @return float 0-1
     */
    public static function topic_similarity($topic1, $topic2) {
        $words1 = array_unique(self::tokenize($topic1));
        $words2 = array_unique(self::tokenize($topic2));

        $intersection = count(array_intersect($words1, $words2));
        $union = count(array_unique(array_merge($words1, $words2)));

        if ($union === 0) {
            return 0;
        }

        return $intersection / $union;
    }

    /**
     * Find similar topics that could be merged
     *
     * @param float $threshold Similarity threshold (0-1)
     * @return array Pairs of similar topics
     */
    public static function find_similar_topics($threshold = 0.7) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'sentient_ai_topics';

        $topics = $wpdb->get_results(
            "SELECT id, topic_name FROM {$table_name} ORDER BY query_count DESC LIMIT 50"
        );

        $similar = [];

        for ($i = 0; $i < count($topics); $i++) {
            for ($j = $i + 1; $j < count($topics); $j++) {
                $similarity = self::topic_similarity(
                    $topics[$i]->topic_name,
                    $topics[$j]->topic_name
                );

                if ($similarity >= $threshold) {
                    $similar[] = [
                        'topic1'     => $topics[$i]->topic_name,
                        'topic2'     => $topics[$j]->topic_name,
                        'similarity' => round($similarity, 3),
                    ];
                }
            }
        }

        return $similar;
    }

    /**
     * Get topic distribution for analytics
     *
     * @param int $days
     * @return array
     */
    public static function get_topic_distribution($days = 30) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'sentient_ai_interactions';
        $date = gmdate('Y-m-d H:i:s', strtotime("-{$days} days"));

        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT topic, COUNT(*) as count, AVG(satisfaction) as avg_sat
                 FROM {$table_name}
                 WHERE created_at >= %s AND topic IS NOT NULL AND topic != ''
                 GROUP BY topic
                 ORDER BY count DESC
                 LIMIT 20",
                $date
            )
        ) ?: [];
    }

    /**
     * Get trending topics (increasing frequency)
     *
     * @param int $days
     * @return array
     */
    public static function get_trending_topics($days = 7) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'sentient_ai_interactions';

        $recent_date = gmdate('Y-m-d H:i:s', strtotime("-{$days} days"));
        $older_date = gmdate('Y-m-d H:i:s', strtotime("-{$days} days -{$days} days"));

        $recent = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT topic, COUNT(*) as count
                 FROM {$table_name}
                 WHERE created_at >= %s AND topic IS NOT NULL
                 GROUP BY topic",
                $recent_date
            )
        );

        $older = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT topic, COUNT(*) as count
                 FROM {$table_name}
                 WHERE created_at >= %s AND created_at < %s AND topic IS NOT NULL
                 GROUP BY topic",
                $older_date,
                $recent_date
            )
        );

        $older_map = [];
        foreach ($older as $row) {
            $older_map[$row->topic] = intval($row->count);
        }

        $trending = [];
        foreach ($recent as $row) {
            $current = intval($row->count);
            $previous = $older_map[$row->topic] ?? 0;
            $growth = $previous > 0 ? (($current - $previous) / $previous) * 100 : ($current > 0 ? 100 : 0);

            if ($growth > 0 && $current >= 3) {
                $trending[] = [
                    'topic'   => $row->topic,
                    'current' => $current,
                    'previous' => $previous,
                    'growth'  => round($growth, 1),
                ];
            }
        }

        usort($trending, fn($a, $b) => $b['growth'] <=> $a['growth']);

        return array_slice($trending, 0, 10);
    }
}
