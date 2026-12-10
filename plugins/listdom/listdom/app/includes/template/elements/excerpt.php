<?php

class LSD_Template_Elements_Excerpt extends LSD_Template
{
    public function __construct($settings = [])
    {
        $this->key            = 'excerpt';
        $this->label          = $this->label();
        $this->category       = 'basic';
        $this->template_types = ['single_listing', 'listing_card', 'info_window'];
        $this->icon           = self::icons($this->key);

        parent::__construct($settings);
    }

    protected function label()
    {
        return esc_html__('Listing Excerpt', 'listdom');
    }

    /**
     * Register the complete Excerpt definition with Template Builder.
     *
     * @return void
     */
    public function controls(): void
    {
        $this->register_widget('excerpt');
    }

    public function render(array $args = []): string
    {
        $listing_id = isset($args['listing_id']) ? (int) $args['listing_id'] : 0;
        if (!$listing_id) return '';

        $settings = isset($args['settings']) && is_array($args['settings']) ? $args['settings'] : [];
        $content_settings = isset($settings['content']) && is_array($settings['content']) ? $settings['content'] : [];

        $listing = new LSD_Entity_Listing($listing_id);
        if (!$listing->post instanceof WP_Post) return '';

        $limit = isset($content_settings['content_length']) ? (int) $content_settings['content_length'] : 0;
        $read_more = !empty($content_settings['read_more']);
        $full = !empty($content_settings['full']);
        $auto_p = !empty($content_settings['auto_p']);

        $excerpt = get_the_excerpt($listing_id);

        if ((trim($excerpt) === '' && $limit > 0) || $full)
        {
            $excerpt = strip_shortcodes(get_post_field('post_content', $listing_id));
        }

        $has_more = false;
        if ($limit > 0)
        {
            $words = explode(' ', wp_strip_all_tags($excerpt));
            $excerpt = implode(' ', array_slice($words, 0, $limit));
            $has_more = count($words) > $limit;
        }

        $html = $excerpt . ($has_more ? ' ...' : '');

        if ($has_more && $read_more)
        {
            $html .= ' <a href="' . esc_url(get_the_permalink($listing_id)) . '" class="lsd-excerpt-read-more lsd-color-m-txt">[' . esc_html__('More', 'listdom') . ']</a>';
        }

        if ($auto_p)
        {
            $html = wpautop($html);
            if (strpos($html, '<p>') !== false) $html = str_replace('<p>', '<p class="lsd-fe-description">', $html);
        }

        if (trim(wp_strip_all_tags($html)) === '') return '';

        $output = '<div class="lsd-template-element-excerpt lsdtb-card-excerpt">' . $html . '</div>';

        return apply_filters('lsd_template_element_excerpt_output', $output, $this, $args);
    }
}
