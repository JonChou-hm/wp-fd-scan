<?php
namespace SentientAi;

defined('ABSPATH') || exit;

class Auto_FAQ {

    /**
     * Minimum times a question must be asked to suggest FAQ creation
     */
    const MIN_ASK_COUNT = 5;

    /**
     * Get topics that are candidates for auto-FAQ generation
     *
     * @return array
     */
    public static function get_candidates() {
        global $wpdb;

        $interactions_table = $wpdb->prefix . 'sentient_ai_interactions';
        $topics_table = $wpdb->prefix . 'sentient_ai_topics';

        // Find topics asked frequently but not yet auto-generated as FAQ
        $candidates = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT t.topic_name, t.query_count, t.avg_satisfaction,
                        (SELECT query_text FROM {$interactions_table} WHERE topic = t.topic_name ORDER BY id DESC LIMIT 1) as sample_query,
                        (SELECT response_text FROM {$interactions_table} WHERE topic = t.topic_name AND satisfaction = 1.0 ORDER BY id DESC LIMIT 1) as best_response
                 FROM {$topics_table} t
                 WHERE t.query_count >= %d AND t.auto_generated_faq = 0
                 ORDER BY t.query_count DESC",
                self::MIN_ASK_COUNT
            )
        );

        return $candidates ?: [];
    }

    /**
     * Auto-generate FAQ content for a topic
     *
     * @param string $topic
     * @return array ['title' => string, 'content' => string]
     */
    public static function generate_faq_content($topic) {
        global $wpdb;

        $interactions_table = $wpdb->prefix . 'sentient_ai_interactions';

        // Get the best-rated response for this topic
        $best_response = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT query_text, response_text
                 FROM {$interactions_table}
                 WHERE topic = %s AND satisfaction = 1.0
                 ORDER BY id DESC LIMIT 1",
                sanitize_text_field($topic)
            )
        );

        if (!$best_response) {
            // Fall back to most recent response
            $best_response = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT query_text, response_text
                     FROM {$interactions_table}
                     WHERE topic = %s
                     ORDER BY id DESC LIMIT 1",
                    sanitize_text_field($topic)
                )
            );
        }

        if (!$best_response) {
            return false;
        }

        // Generate title from topic
        $title = ucfirst($topic);

        // Generate content from best response
        $content = $best_response->response_text;

        return [
            'title'   => $title,
            'content' => $content,
            'query'   => $best_response->query_text,
        ];
    }

    /**
     * Create a FAQ post from auto-generated content
     *
     * @param string $topic
     * @param bool $publish Whether to publish immediately or save as draft
     * @return int|false Post ID or false on failure
     */
    public static function create_faq_post($topic, $publish = false) {
        $faq_data = self::generate_faq_content($topic);

        if (!$faq_data) {
            return false;
        }

        $post_data = [
            'post_title'   => $faq_data['title'],
            'post_content' => $faq_data['content'],
            'post_type'    => 'sentient_ai_faq',
            'post_status'  => $publish ? 'publish' : 'draft',
            'meta_input'   => [
                '_sentient_ai_faq_keywords' => $topic,
                '_sentient_ai_auto_generated' => 1,
                '_sentient_ai_source_query' => $faq_data['query'],
            ],
        ];

        $post_id = wp_insert_post($post_data);

        if ($post_id && !is_wp_error($post_id)) {
            // Mark topic as auto-generated
            global $wpdb;
            $topics_table = $wpdb->prefix . 'sentient_ai_topics';

            $wpdb->update(
                $topics_table,
                ['auto_generated_faq' => 1],
                ['topic_name' => sanitize_text_field($topic)],
                ['%d'],
                ['%s']
            );

            return $post_id;
        }

        return false;
    }

    /**
     * Batch generate FAQs for all eligible topics
     *
     * @param bool $publish
     * @return array Results summary
     */
    public static function batch_generate($publish = false) {
        $candidates = self::get_candidates();
        $results = [
            'total'    => count($candidates),
            'created'  => 0,
            'failed'   => 0,
            'topics'   => [],
        ];

        foreach ($candidates as $candidate) {
            $post_id = self::create_faq_post($candidate->topic_name, $publish);

            if ($post_id) {
                $results['created']++;
                $results['topics'][] = [
                    'topic'   => $candidate->topic_name,
                    'post_id' => $post_id,
                    'status'  => $publish ? 'published' : 'draft',
                ];
            } else {
                $results['failed']++;
            }
        }

        return $results;
    }

    /**
     * Get auto-generated FAQ statistics
     *
     * @return array
     */
    public static function get_stats() {
        global $wpdb;

        $topics_table = $wpdb->prefix . 'sentient_ai_topics';

        $total_topics = $wpdb->get_var("SELECT COUNT(*) FROM {$topics_table}");
        $auto_generated = $wpdb->get_var("SELECT COUNT(*) FROM {$topics_table} WHERE auto_generated_faq = 1");
        $pending = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$topics_table} WHERE query_count >= %d AND auto_generated_faq = 0",
                self::MIN_ASK_COUNT
            )
        );

        return [
            'total_topics'    => intval($total_topics),
            'auto_generated'  => intval($auto_generated),
            'pending'         => intval($pending),
            'min_ask_count'   => self::MIN_ASK_COUNT,
        ];
    }
}
