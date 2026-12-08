<?php
namespace SentientAi;

defined('ABSPATH') || exit;

class Source_Tracker {

    /**
     * Track FAQ sources used in a response
     *
     * @param int $faq_id The FAQ post ID
     * @return array Source data
     */
    public static function track_faq_source($faq_id) {
        $faq = get_post(intval($faq_id));
        if (!$faq || $faq->post_type !== 'sentient_ai_faq') {
            return [];
        }

        return [
            'type'  => 'faq',
            'id'    => $faq->ID,
            'title' => $faq->post_title,
            'url'   => get_edit_post_link($faq->ID, 'raw'),
        ];
    }

    /**
     * Track page/post sources from AI training
     *
     * @param array $faq_context The FAQ context sent to AI
     * @return array Source data
     */
    public static function track_ai_sources($faq_context) {
        $sources = [];

        // Extract FAQ titles from the context string
        preg_match_all('/^Q:\s*(.+)$/m', $faq_context, $matches);

        foreach ($matches[1] as $title) {
            $title = trim($title);
            $posts = get_posts([
                'post_type'   => ['post', 'page', 'sentient_ai_faq'],
                'title'       => $title,
                'numberposts' => 1,
                'post_status' => 'publish',
            ]);

            if (!empty($posts)) {
                $post = $posts[0];
                $sources[] = [
                    'type'  => $post->post_type === 'sentient_ai_faq' ? 'faq' : 'post',
                    'id'    => $post->ID,
                    'title' => $post->post_title,
                    'url'   => get_permalink($post->ID),
                ];
            }
        }

        return $sources;
    }

    /**
     * Track OpenRouter FAQ sources
     *
     * @param array $faqs The FAQ posts used
     * @return array Source data
     */
    public static function track_openrouter_sources($faqs) {
        $sources = [];

        foreach ($faqs as $faq) {
            $sources[] = [
                'type'  => 'faq',
                'id'    => $faq->ID,
                'title' => $faq->post_title,
                'url'   => get_permalink($faq->ID),
            ];
        }

        return $sources;
    }

    /**
     * Track OpenAI assistant sources
     *
     * @param string $assistant_id The assistant ID
     * @return array Source data
     */
    public static function track_assistant_source($assistant_id) {
        if (empty($assistant_id)) {
            return [];
        }

        return [
            'type'  => 'assistant',
            'title' => 'OpenAI Assistant',
            'url'   => 'https://platform.openai.com/assistants',
        ];
    }

    /**
     * Format sources for display in chat
     *
     * @param array $sources Source data
     * @return array Formatted sources
     */
    public static function format_for_display($sources) {
        $formatted = [];

        foreach ($sources as $source) {
            $formatted[] = [
                'label' => self::get_type_label($source['type']),
                'title' => $source['title'] ?? 'Unknown',
                'url'   => $source['url'] ?? '#',
                'icon'  => self::get_type_icon($source['type']),
            ];
        }

        return $formatted;
    }

    /**
     * Get human-readable type label
     *
     * @param string $type Source type
     * @return string
     */
    private static function get_type_label($type) {
        $labels = [
            'faq'        => 'FAQ',
            'post'       => 'Page',
            'page'       => 'Page',
            'kb'         => 'Knowledge Base',
            'assistant'  => 'AI Assistant',
        ];

        return $labels[$type] ?? 'Source';
    }

    /**
     * Get SVG icon for source type
     *
     * @param string $type Source type
     * @return string SVG icon
     */
    private static function get_type_icon($type) {
        $icons = [
            'faq' => '<svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor"><path d="M14 2H6C4.9 2 4 2.9 4 4V20C4 21.1 4.9 22 6 22H18C19.1 22 20 21.1 20 20V8L14 2M18 20H6V4H13V9H18V20Z"/></svg>',
            'post' => '<svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor"><path d="M14 2H6C4.9 2 4 2.9 4 4V20C4 21.1 4.9 22 6 22H18C19.1 22 20 21.1 20 20V8L14 2M18 20H6V4H13V9H18V20Z"/></svg>',
            'kb' => '<svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor"><path d="M19 3H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm-5 14H7v-2h7v2zm3-4H7v-2h10v2zm0-4H7V7h10v2z"/></svg>',
            'assistant' => '<svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C13.1 2 14 2.9 14 4C14 5.1 13.1 6 12 6C10.9 6 10 5.1 10 4C10 2.9 10.9 2 12 2ZM21 9V7L15 1H5C3.89 1 3 1.89 3 3V21C3 22.11 3.89 23 5 23H11V21H5V3H13V9H21Z"/></svg>',
        ];

        return $icons[$type] ?? $icons['post'];
    }

    /**
     * Save source data to log entry
     *
     * @param int $log_id Log entry ID
     * @param array $sources Source data
     */
    public static function save_sources($log_id, $sources) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'sentient_ai_logs';

        $wpdb->update(
            $table_name,
            ['sources' => wp_json_encode($sources)],
            ['id' => intval($log_id)],
            ['%s'],
            ['%d']
        );
    }

    /**
     * Get sources for a log entry
     *
     * @param int $log_id Log entry ID
     * @return array
     */
    public static function get_sources($log_id) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'sentient_ai_logs';

        $sources_json = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT sources FROM {$table_name} WHERE id = %d",
                intval($log_id)
            )
        );

        if (empty($sources_json)) {
            return [];
        }

        $sources = json_decode($sources_json, true);
        return is_array($sources) ? $sources : [];
    }
}
