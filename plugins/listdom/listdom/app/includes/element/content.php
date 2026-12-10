<?php

class LSD_Element_Content extends LSD_Element
{
    public $key = 'content';
    public $label;

    public function __construct()
    {
        parent::__construct();

        $this->label = esc_html__('Listing Content', 'listdom');
    }

    public function get($content)
    {
        return apply_filters('lsd_content_element_get_content', $content);
    }

    /**
     * Build excerpt text while honoring an explicitly chosen paragraph mode.
     *
     * @param mixed $post_id
     * @param mixed $limit
     * @param mixed $read_more
     * @param mixed $full
     * @param mixed $auto_p
     */
    public function excerpt($post_id, $limit = 15, $read_more = false, $full = false, $auto_p = true)
    {
        // Post Excerpt
        $excerpt = get_the_excerpt($post_id);

        // Post Content
        if ((trim($excerpt) === '' && $limit > 0) || $full) $excerpt = strip_shortcodes(get_post_field('post_content', $post_id));

        $has_more = false;
        if ($limit > 0)
        {
            $words = explode(' ', wp_strip_all_tags($excerpt));
            $excerpt = array_slice($words, 0, $limit);
            $excerpt = implode(' ', $excerpt);

            $has_more = count($words) > $limit;
        }

        $HTML = $excerpt . ($has_more ? ' ...' : '') . ($has_more && $read_more ? ' <a href="' . get_the_permalink($post_id) . '" class="lsd-excerpt-read-more lsd-color-m-txt">[' . esc_html__('More', 'listdom') . ']</a>' : '');

        if ($auto_p)
        {
            $HTML = wpautop($HTML);
            if (strpos($HTML, '<p>') !== false) $HTML = str_replace('<p>', '<p class="lsd-fe-description">', $HTML);
        }

        return $this->content(
            $HTML,
            $this,
            [
                'post_id' => $post_id,
                'limit' => $limit,
                'read_more' => $read_more,
                'method' => 'excerpt',
            ]
        );
    }
}
