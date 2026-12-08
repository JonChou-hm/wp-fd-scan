<?php

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}


class DominoPost_Related_Posts
{
    public function __construct()
    {
        add_filter('the_content', array($this, 'append_related_posts'));
        add_shortcode('dominopost_related', array($this, 'related_posts_shortcode'));
    }

    /**
     * Get related posts based on matching algorithm
     */
    public function get_related_posts($post_id, $count = 6)
    {
        $options = get_option('dominopost_general_options', array());
        $algorithm = isset($options['related_posts_algorithm']) ? $options['related_posts_algorithm'] : 'tags';

        // Check for manual override
        $manual_posts = get_post_meta($post_id, '_dominopost_related_posts', true);
        if (!empty($manual_posts) && is_array($manual_posts)) {
            return $this->get_posts_by_ids($manual_posts, $count);
        }

        switch ($algorithm) {
            case 'categories':
                return $this->get_related_by_categories($post_id, $count);
            case 'keywords':
                return $this->get_related_by_keywords($post_id, $count);
            case 'tags':
            default:
                return $this->get_related_by_tags($post_id, $count);
        }
    }

    /**
     * Get related posts by matching tags
     */
    private function get_related_by_tags($post_id, $count)
    {
        $tags = wp_get_post_tags($post_id, array('fields' => 'ids'));
        if (empty($tags)) {
            return $this->get_related_by_categories($post_id, $count);
        }

        $args = array(
            'post__not_in' => array($post_id),
            'posts_per_page' => $count,
            'tag__in' => $tags,
            'post_status' => 'publish',
            'orderby' => 'rand'
        );

        return get_posts($args);
    }

    /**
     * Get related posts by matching categories
     */
    private function get_related_by_categories($post_id, $count)
    {
        $categories = wp_get_post_categories($post_id);
        if (empty($categories)) {
            return array();
        }

        $args = array(
            'post__not_in' => array($post_id),
            'posts_per_page' => $count,
            'category__in' => $categories,
            'post_status' => 'publish',
            'orderby' => 'rand'
        );

        return get_posts($args);
    }

    /**
     * Get related posts by keyword similarity
     */
    private function get_related_by_keywords($post_id, $count)
    {
        // Simple keyword matching - get tags first as fallback
        return $this->get_related_by_tags($post_id, $count);
    }

    /**
     * Get specific posts by IDs
     */
    private function get_posts_by_ids($ids, $count)
    {
        $args = array(
            'post__in' => array_slice($ids, 0, $count),
            'posts_per_page' => $count,
            'post_status' => 'publish',
            'orderby' => 'post__in'
        );

        return get_posts($args);
    }

    /**
     * Render related posts HTML - Simple numbered list
     */
    public function render_related_posts($post_id, $layout = 'list')
    {
        $options = get_option('dominopost_general_options', array());
        $count = isset($options['related_posts_count']) ? intval($options['related_posts_count']) : 6;

        $related = $this->get_related_posts($post_id, $count);

        if (empty($related)) {
            return '';
        }

        $formatted_posts = array();
        foreach ($related as $post) {
            $formatted_posts[] = array(
                'title' => $post->post_title,
                'url' => get_permalink($post->ID)
            );
        }

        $title = __('More Articles on this topic', 'dominopost-advanced-post-editor');
        
        $output = '<script>
            window.dominoPostData = window.dominoPostData || {};
            window.dominoPostData.relatedPosts = ' . wp_json_encode($formatted_posts) . ';
            window.dominoPostData.relatedPostsTitle = "' . esc_js($title) . '";
        </script>';
        $output .= '<div id="dominopost-frontend-related-posts-root"></div>';

        return $output;
    }

    /**
     * Automatically append related posts to content
     */
    public function append_related_posts($content)
    {
        if (!is_single() || !in_the_loop() || !is_main_query()) {
            return $content;
        }

        $options = get_option('dominopost_general_options', array());
        $auto_append = isset($options['related_posts_auto']) ? $options['related_posts_auto'] : '1';

        if ($auto_append !== '1') {
            return $content;
        }

        global $post;
        $related = $this->render_related_posts($post->ID);

        return $content . $related;
    }

    /**
     * Shortcode handler
     */
    public function related_posts_shortcode($atts)
    {
        $atts = shortcode_atts(array(
            'count' => 6,
            'layout' => 'grid'
        ), $atts);

        global $post;
        if (!$post) {
            return '';
        }

        return $this->render_related_posts($post->ID, $atts['layout']);
    }
}
