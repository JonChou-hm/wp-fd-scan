<?php
namespace SentientAi;

defined('ABSPATH') || exit;

class Confidence_Scorer {

    /**
     * Calculate confidence for an FAQ match
     *
     * @param string $query The user query
     * @param string $matched_keyword The keyword that matched
     * @param string $faq_content The FAQ content
     * @return int Confidence score 0-100
     */
    public static function faq_confidence($query, $matched_keyword, $faq_content) {
        $query_lower = strtolower($query);
        $keyword_lower = strtolower($matched_keyword);

        // Exact keyword match = high confidence
        if ($query_lower === $keyword_lower) {
            return 95;
        }

        // Keyword is a significant portion of the query
        $query_words = explode(' ', $query_lower);
        $keyword_words = explode(' ', $keyword_lower);
        $overlap = count(array_intersect($query_words, $keyword_words));

        if ($overlap > 0) {
            $ratio = $overlap / count($query_words);
            return min(90, 60 + ($ratio * 30));
        }

        // Substring match = medium confidence
        if (strpos($query_lower, $keyword_lower) !== false) {
            return 70;
        }

        // Fuzzy match (similar length, some character overlap)
        $similarity = self::string_similarity($query_lower, $keyword_lower);
        if ($similarity > 0.6) {
            return intval(50 + ($similarity * 30));
        }

        return 50;
    }

    /**
     * Calculate confidence for an AI response
     *
     * @param string $query The user query
     * @param string $response The AI response
     * @param array $sources The source documents used
     * @return int Confidence score 0-100
     */
    public static function ai_confidence($query, $response, $sources = []) {
        if (empty($sources)) {
            // No sources = lower confidence (pure AI generation)
            return 40;
        }

        $confidence = 50; // Base confidence for AI responses

        // More sources = higher confidence (up to a point)
        $source_count = count($sources);
        $confidence += min(20, $source_count * 5);

        // Query-response relevance
        $relevance = self::query_response_relevance($query, $response);
        $confidence += intval($relevance * 20);

        // Response quality indicators
        if (strlen($response) > 50) {
            $confidence += 5; // Substantive response
        }
        if (strpos($response, '?') === false) {
            $confidence += 3; // Not asking back (definitive answer)
        }
        if (preg_match('/\b(I don\'t know|I\'m not sure|I cannot|I can\'t)\b/i', $response)) {
            $confidence -= 15; // Uncertain language
        }

        return max(10, min(95, $confidence));
    }

    /**
     * Calculate confidence for an FAQ-based response
     *
     * @param string $query The user query
     * @param string $faq_title The FAQ title
     * @param string $faq_content The FAQ content
     * @return int Confidence score 0-100
     */
    public static function faq_response_confidence($query, $faq_title, $faq_content) {
        $confidence = 60; // Base for FAQ responses

        // Title-query similarity
        $title_sim = self::string_similarity(strtolower($query), strtolower($faq_title));
        $confidence += intval($title_sim * 25);

        // Content has detailed answer
        if (strlen($faq_content) > 100) {
            $confidence += 10;
        }

        return max(30, min(95, $confidence));
    }

    /**
     * Get confidence level label
     *
     * @param int $score Confidence score 0-100
     * @return string high|medium|low
     */
    public static function get_level($score) {
        if ($score >= 80) return 'high';
        if ($score >= 50) return 'medium';
        return 'low';
    }

    /**
     * Get confidence level color class
     *
     * @param int $score Confidence score 0-100
     * @return string CSS class
     */
    public static function get_level_class($score) {
        $level = self::get_level($score);
        return 'sentientai-confidence-' . $level;
    }

    /**
     * Check if confidence is below escalation threshold
     *
     * @param int $score Confidence score 0-100
     * @return bool
     */
    public static function should_escalate($score) {
        $threshold = intval(get_option('sentient_ai_escalation_threshold', 50));
        return $score < $threshold;
    }

    /**
     * Simple string similarity (Sørensen–Dice coefficient)
     *
     * @param string $s1
     * @param string $s2
     * @return float 0-1
     */
    private static function string_similarity($s1, $s2) {
        if ($s1 === $s2) return 1.0;
        if (strlen($s1) < 2 || strlen($s2) < 2) return 0.0;

        $s1_bigrams = self::get_bigrams($s1);
        $s2_bigrams = self::get_bigrams($s2);

        $intersection = count(array_intersect_key($s1_bigrams, $s2_bigrams));

        return (2.0 * $intersection) / (count($s1_bigrams) + count($s2_bigrams));
    }

    /**
     * Get character bigrams from string
     */
    private static function get_bigrams($str) {
        $bigrams = [];
        $len = strlen($str);
        for ($i = 0; $i < $len - 1; $i++) {
            $bigram = substr($str, $i, 2);
            $bigrams[$bigram] = ($bigrams[$bigram] ?? 0) + 1;
        }
        return $bigrams;
    }

    /**
     * Calculate query-response relevance
     *
     * @param string $query
     * @param string $response
     * @return float 0-1
     */
    private static function query_response_relevance($query, $response) {
        $query_words = array_unique(explode(' ', strtolower($query)));
        $response_lower = strtolower($response);

        $found = 0;
        foreach ($query_words as $word) {
            if (strlen($word) > 2 && strpos($response_lower, $word) !== false) {
                $found++;
            }
        }

        return $found / max(1, count($query_words));
    }

    /**
     * Save confidence data to log
     *
     * @param int $log_id The log entry ID
     * @param int $confidence The confidence score
     * @param array $sources The sources used
     */
    public static function save_confidence_data($log_id, $confidence, $sources = []) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'sentient_ai_logs';

        // Check if confidence columns exist, add them if not
        self::ensure_columns();

        $wpdb->update(
            $table_name,
            [
                'confidence_score' => $confidence,
                'sources' => wp_json_encode($sources),
            ],
            ['id' => intval($log_id)],
            ['%d', '%s'],
            ['%d']
        );
    }

    /**
     * Ensure confidence columns exist in logs table
     */
    private static function ensure_columns() {
        global $wpdb;

        $table_name = $wpdb->prefix . 'sentient_ai_logs';

        // Check for confidence_score column
        $column_exists = $wpdb->get_var(
            "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = '{$wpdb->dbname}'
             AND TABLE_NAME = '{$table_name}'
             AND COLUMN_NAME = 'confidence_score'"
        );

        if (!$column_exists) {
            $wpdb->query(
                "ALTER TABLE {$table_name} ADD COLUMN confidence_score INT DEFAULT NULL AFTER faq_id"
            );
            $wpdb->query(
                "ALTER TABLE {$table_name} ADD COLUMN sources TEXT DEFAULT NULL AFTER confidence_score"
            );
        }
    }

    /**
     * Get low confidence queries for admin dashboard
     *
     * @param int $limit Number of results
     * @return array
     */
    public static function get_low_confidence_queries($limit = 20) {
        global $wpdb;

        self::ensure_columns();

        $table_name = $wpdb->prefix . 'sentient_ai_logs';
        $threshold = intval(get_option('sentient_ai_escalation_threshold', 50));

        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, query, response, response_type, confidence_score, created_at
                 FROM {$table_name}
                 WHERE confidence_score IS NOT NULL AND confidence_score < %d
                 ORDER BY created_at DESC
                 LIMIT %d",
                $threshold,
                $limit
            )
        ) ?: [];
    }

    /**
     * Get confidence statistics
     *
     * @return array
     */
    public static function get_stats() {
        global $wpdb;

        self::ensure_columns();

        $table_name = $wpdb->prefix . 'sentient_ai_logs';

        $total = $wpdb->get_var(
            "SELECT COUNT(*) FROM {$table_name} WHERE confidence_score IS NOT NULL"
        );

        $avg = $wpdb->get_var(
            "SELECT AVG(confidence_score) FROM {$table_name} WHERE confidence_score IS NOT NULL"
        );

        $high = $wpdb->get_var(
            "SELECT COUNT(*) FROM {$table_name} WHERE confidence_score >= 80"
        );

        $medium = $wpdb->get_var(
            "SELECT COUNT(*) FROM {$table_name} WHERE confidence_score >= 50 AND confidence_score < 80"
        );

        $low = $wpdb->get_var(
            "SELECT COUNT(*) FROM {$table_name} WHERE confidence_score < 50"
        );

        return [
            'total' => intval($total),
            'average' => $avg ? round(floatval($avg), 1) : 0,
            'high' => intval($high),
            'medium' => intval($medium),
            'low' => intval($low),
        ];
    }
}
