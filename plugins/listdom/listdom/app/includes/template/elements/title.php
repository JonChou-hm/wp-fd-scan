<?php

class LSD_Template_Elements_Title extends LSD_Template
{
    public function __construct($settings = [])
    {
        $this->key            = 'title';
        $this->label          = $this->label();
        $this->category       = 'basic';
        $this->template_types = ['single_listing', 'listing_card', 'info_window',];
        $this->icon           = self::icons($this->key);

        parent::__construct($settings);
    }
    protected function label()
    {
        return esc_html__('Listing Title', 'listdom');
    }
    /**
     * Register Title controls in the Template Builder lifecycle.
     *
     * @return void
     */
    public function controls(): void
    {
        $this->register_widget('title');
    }

    /**
     * Render title exactly like old LSD_Element_Title::get()
     *
     * @param array $args
     * @return string
     */
    public function render(array $args = []): string
    {
        // Prefer listing_id from builder
        $listing_id = isset($args['listing_id']) ? (int) $args['listing_id'] : 0;

        if (!$listing_id)
        {
            global $post;
            if ($post instanceof WP_Post) {
                $listing_id = (int) $post->ID;
            }
        }

        if (!$listing_id) return '';

        $settings = isset($args['settings']) && is_array($args['settings']) ? $args['settings'] : [];
        $content_settings = isset($settings['content']) && is_array($settings['content']) ? $settings['content'] : [];

        $tag = isset($content_settings['title_tag']) ? (string) $content_settings['title_tag'] : 'h2';
        if (!in_array($tag, ['h1', 'h2', 'h3', 'h4', 'p', 'strong'], true)) $tag = 'h2';

        $method = isset($content_settings['link_method']) ? (string) $content_settings['link_method'] : 'normal';
        if (!isset(LSD_Base::get_listing_link_methods()[$method])) $method = 'normal';

        $listing = new LSD_Entity_Listing($listing_id);
        $title_html = $listing->get_title_tag($method);
        if (trim($title_html) === '') return '';

        $html  = '<div class="lsd-template-element-title lsdtb-card-title">';
        $html .= '<' . $tag . '>' . $title_html . '</' . $tag . '>';
        $html .= '</div>';

        return $this->content(
            $html,
            $this,
            [
                'post_id'       => $listing_id,
                'context'       => $args['context'] ?? '',
                'template_type' => $args['template_type'] ?? '',
            ]
        );

    }
}
