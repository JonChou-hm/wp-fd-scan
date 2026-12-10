<?php

class LSD_Template_Elements_Content extends LSD_Template
{
    public function __construct($settings = [])
    {
        $this->key            = 'content';
        $this->label          = $this->label();
        $this->category       = 'basic';
        $this->template_types = ['single_listing', 'listing_card', 'info_window'];
        $this->icon           = self::icons($this->key);

        parent::__construct($settings);
    }

    protected function label()
    {
        return esc_html__('Listing Content', 'listdom');
    }

    /**
     * Register the complete Content definition with Template Builder.
     *
     * @return void
     */
    public function controls(): void
    {
        $this->register_widget('content');
    }

    public function render(array $args = []): string
    {
        $listing_id = isset($args['listing_id']) ? (int) $args['listing_id'] : 0;
        if (!$listing_id) return '';

        $settings = isset($args['settings']) && is_array($args['settings']) ? $args['settings'] : [];
        $content_settings = isset($settings['content']) && is_array($settings['content']) ? $settings['content'] : [];
        $content_settings = array_replace($content_settings, (new LSD_Controls_Adapter_Template(LSD_Controls::registry()))->contents('content', $settings));

        $listing = new LSD_Entity_Listing($listing_id);
        if (!$listing->post instanceof WP_Post) return '';

        $content = (string) $listing->post->post_content;

        // Content Length
        $length = isset($content_settings['content_length']) ? (int) $content_settings['content_length'] : 0;
        if ($length)
        {
            $content = wp_strip_all_tags($content);
            $words = explode(' ', $content);
            $content = implode(' ', array_slice($words, 0, $length));
        }
        if (!empty($content_settings['auto_p'])) $content = wpautop($content);

        if (trim($content) === '') return '';

        $output = '<div class="lsd-template-element-content lsdtb-card-content">' . $listing->get_content($content) . '</div>';

        return apply_filters('lsd_template_element_content_output', $output, $this, $args);
    }
}
