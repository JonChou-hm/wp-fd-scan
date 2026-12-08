<?php
defined('ABSPATH') || exit;

class FajaedeAI_Geo_LLM_Payload {
    /**
     * Structured content of one post for AI tools: text, rendered HTML, entities, schema and the GEO audit.
     */
    public static function generate_for_post(int $post_id): ?array {
        $post = get_post($post_id);
        if (!$post) {
            return null;
        }
        return [
            'title' => get_the_title($post),
            'url' => get_permalink($post),
            'modified' => get_post_modified_time('c', true, $post),
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter
            'html' => apply_filters('the_content', $post->post_content),
            'plain_text' => trim(wp_strip_all_tags(strip_shortcodes($post->post_content))),
            'entities' => FajaedeAI_Geo_Entity_Storage::get_entities_for_post($post_id),
            'schema_json_ld' => FajaedeAI_Geo_Schema_Generator::generate_for_post($post_id),
            'audit_report' => FajaedeAI_Geo_Audit::run_for_post($post_id),
            'generator' => 'fajaedeai-geo/' . FAJAEDEAI_GEO_VERSION,
        ];
    }
}
