<?php
namespace SentientAi;

defined('ABSPATH') || exit;

class Sentient_Insights {

    /**
     * Get all actionable insights
     *
     * @param int $days
     * @return array
     */
    public static function get_insights($days = 30) {
        $insights = [];

        // Analyze different areas
        $insights = array_merge($insights, self::analyze_unanswered_queries($days));
        $insights = array_merge($insights, self::analyze_frustrated_users($days));
        $insights = array_merge($insights, self::analyze_low_confidence($days));
        $insights = array_merge($insights, self::analyze_popular_topics($days));
        $insights = array_merge($insights, self::analyze_peak_hours($days));
        $insights = array_merge($insights, self::analyze_ai_vs_faq($days));

        // Sort by priority (high first)
        usort($insights, function($a, $b) {
            $priority_order = ['high' => 0, 'medium' => 1, 'low' => 2];
            return ($priority_order[$a['priority']] ?? 2) - ($priority_order[$b['priority']] ?? 2);
        });

        return $insights;
    }

    /**
     * Analyze queries that got no good answer
     */
    private static function analyze_unanswered_queries($days) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'sentient_ai_logs';
        $date = gmdate('Y-m-d H:i:s', strtotime("-{$days} days"));

        // Find queries with low confidence or AI fallback
        $queries = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT query, response, confidence_score, created_at
                 FROM {$table_name}
                 WHERE created_at >= %s AND response_type = 'ai'
                 ORDER BY created_at DESC
                 LIMIT 50",
                $date
            )
        );

        $insights = [];
        $unanswered = [];

        foreach ($queries as $q) {
            if ($q->confidence_score && $q->confidence_score < 50) {
                $unanswered[] = $q->query;
            }
        }

        if (count($unanswered) >= 3) {
            $insights[] = [
                'type'       => 'unanswered_queries',
                'priority'   => 'high',
                'title'      => sprintf('%d users asked questions the AI couldn\'t answer well', count($unanswered)),
                'description' => 'Consider creating FAQs for these topics or improving your documentation.',
                'action'     => 'Create FAQs for: ' . implode(', ', array_slice($unanswered, 0, 3)),
                'data'       => $unanswered,
            ];
        }

        return $insights;
    }

    /**
     * Analyze frustrated user patterns
     */
    private static function analyze_frustrated_users($days) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'sentient_ai_logs';
        $date = gmdate('Y-m-d H:i:s', strtotime("-{$days} days"));

        $frustrated = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$table_name}
                 WHERE created_at >= %s AND user_sentiment = 'frustrated'",
                $date
            )
        );

        $total = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$table_name} WHERE created_at >= %s",
                $date
            )
        );

        $insights = [];

        if ($total > 0 && $frustrated > 0) {
            $percentage = round(($frustrated / $total) * 100, 1);

            if ($percentage > 20) {
                $insights[] = [
                    'type'       => 'high_frustration',
                    'priority'   => 'high',
                    'title'      => sprintf('High frustration rate: %d%% of users are frustrated', $percentage),
                    'description' => 'Many users are expressing frustration. Review their queries and improve responses.',
                    'action'     => 'Review frustrated queries and create better FAQs',
                    'data'       => ['frustrated' => $frustrated, 'total' => $total, 'percentage' => $percentage],
                ];
            } elseif ($percentage > 10) {
                $insights[] = [
                    'type'       => 'moderate_frustration',
                    'priority'   => 'medium',
                    'title'      => sprintf('Moderate frustration: %d%% of users', $percentage),
                    'description' => 'Some users are frustrated. Consider reviewing the most common frustration triggers.',
                    'action'     => 'Check the Sentiment Analytics page for details',
                    'data'       => ['frustrated' => $frustrated, 'total' => $total, 'percentage' => $percentage],
                ];
            }
        }

        return $insights;
    }

    /**
     * Analyze low confidence responses
     */
    private static function analyze_low_confidence($days) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'sentient_ai_logs';
        $date = gmdate('Y-m-d H:i:s', strtotime("-{$days} days"));

        $low_conf = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$table_name}
                 WHERE created_at >= %s AND confidence_score < 50 AND confidence_score IS NOT NULL",
                $date
            )
        );

        $total = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$table_name} WHERE created_at >= %s AND confidence_score IS NOT NULL",
                $date
            )
        );

        $insights = [];

        if ($total > 0 && $low_conf > 0) {
            $percentage = round(($low_conf / $total) * 100, 1);

            if ($percentage > 30) {
                $insights[] = [
                    'type'       => 'low_confidence',
                    'priority'   => 'high',
                    'title'      => sprintf('%d%% of responses have low confidence', $percentage),
                    'description' => 'Many responses aren\'t confident. Your FAQ database may need more content.',
                    'action'     => 'Add more FAQs or train the AI on your content',
                    'data'       => ['low' => $low_conf, 'total' => $total, 'percentage' => $percentage],
                ];
            }
        }

        return $insights;
    }

    /**
     * Analyze popular topics that need FAQs
     */
    private static function analyze_popular_topics($days) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'sentient_ai_interactions';
        $date = gmdate('Y-m-d H:i:s', strtotime("-{$days} days"));

        $topics = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT topic, COUNT(*) as count
                 FROM {$table_name}
                 WHERE created_at >= %s AND topic IS NOT NULL
                 GROUP BY topic
                 HAVING count >= 5
                 ORDER BY count DESC
                 LIMIT 5",
                $date
            )
        );

        $insights = [];

        if (!empty($topics)) {
            $topic_list = [];
            foreach ($topics as $t) {
                $topic_list[] = sprintf('"%s" (%d times)', $t->topic, $t->count);
            }

            $insights[] = [
                'type'       => 'popular_topics',
                'priority'   => 'medium',
                'title'      => sprintf('Trending topics need FAQs: %s', implode(', ', $topic_list)),
                'description' => 'These topics are asked frequently. Create FAQs to improve response time and reduce API costs.',
                'action'     => 'Go to Learning Dashboard to auto-generate FAQs',
                'data'       => $topics,
            ];
        }

        return $insights;
    }

    /**
     * Analyze peak hours
     */
    private static function analyze_peak_hours($days) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'sentient_ai_logs';
        $date = gmdate('Y-m-d H:i:s', strtotime("-{$days} days"));

        $hours = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT HOUR(created_at) as hour, COUNT(*) as count
                 FROM {$table_name}
                 WHERE created_at >= %s
                 GROUP BY HOUR(created_at)
                 ORDER BY count DESC
                 LIMIT 3",
                $date
            )
        );

        $insights = [];

        if (!empty($hours)) {
            $peak_hours = array_map(function($h) {
                return sprintf('%d:00 (%d queries)', $h->hour, $h->count);
            }, $hours);

            $insights[] = [
                'type'       => 'peak_hours',
                'priority'   => 'low',
                'title'      => 'Peak chatbot usage: ' . implode(', ', $peak_hours),
                'description' => 'Consider scheduling maintenance outside these hours.',
                'action'     => 'No action needed — informational',
                'data'       => $hours,
            ];
        }

        return $insights;
    }

    /**
     * Analyze AI vs FAQ response ratio
     */
    private static function analyze_ai_vs_faq($days) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'sentient_ai_logs';
        $date = gmdate('Y-m-d H:i:s', strtotime("-{$days} days"));

        $stats = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT
                    SUM(CASE WHEN response_type = 'faq' THEN 1 ELSE 0 END) as faq_count,
                    SUM(CASE WHEN response_type = 'ai' THEN 1 ELSE 0 END) as ai_count
                 FROM {$table_name}
                 WHERE created_at >= %s",
                $date
            )
        );

        $insights = [];

        if ($stats && $stats->faq_count && $stats->ai_count) {
            $faq_percentage = round(($stats->faq_count / ($stats->faq_count + $stats->ai_count)) * 100, 1);

            if ($faq_percentage < 30) {
                $insights[] = [
                    'type'       => 'low_faq_usage',
                    'priority'   => 'medium',
                    'title'      => sprintf('Only %d%% of queries matched FAQs', $faq_percentage),
                    'description' => 'Most queries go to AI. Add more FAQs to reduce API costs and improve response time.',
                    'action'     => 'Review top queries and create matching FAQs',
                    'data'       => ['faq' => $stats->faq_count, 'ai' => $stats->ai_count],
                ];
            } elseif ($faq_percentage > 70) {
                $insights[] = [
                    'type'       => 'high_faq_usage',
                    'priority'   => 'low',
                    'title'      => sprintf('Great! %d%% of queries match FAQs', $faq_percentage),
                    'description' => 'Your FAQ database is well-maintained. Keep it up to date!',
                    'action'     => 'No action needed — great job!',
                    'data'       => ['faq' => $stats->faq_count, 'ai' => $stats->ai_count],
                ];
            }
        }

        return $insights;
    }

    /**
     * Get insights summary for chatbot
     */
    public static function get_quick_summary() {
        $insights = self::get_insights(7);

        $high = array_filter($insights, fn($i) => $i['priority'] === 'high');
        $medium = array_filter($insights, fn($i) => $i['priority'] === 'medium');

        if (empty($high) && empty($medium)) {
            return "📊 No pressing issues. Your chatbot is running smoothly!";
        }

        $summary = "📊 Insights for this week:\n\n";

        foreach (array_slice($high, 0, 2) as $insight) {
            $summary .= "🔴 " . $insight['title'] . "\n";
        }

        foreach (array_slice($medium, 0, 2) as $insight) {
            $summary .= "🟡 " . $insight['title'] . "\n";
        }

        return $summary;
    }

    /**
     * Get insight statistics
     */
    public static function get_stats($days = 30) {
        $insights = self::get_insights($days);

        return [
            'total'   => count($insights),
            'high'    => count(array_filter($insights, fn($i) => $i['priority'] === 'high')),
            'medium'  => count(array_filter($insights, fn($i) => $i['priority'] === 'medium')),
            'low'     => count(array_filter($insights, fn($i) => $i['priority'] === 'low')),
        ];
    }
}
