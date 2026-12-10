<?php

class LSD_Template_Elements_Heading extends LSD_Template
{
    public function __construct($settings = [])
    {
        $this->key            = 'heading';
        $this->label          = $this->label();
        $this->category       = 'general';
        $this->template_types = ['single_listing', 'listing_card', 'info_window'];
        $this->icon           = self::icons($this->key);

        parent::__construct($settings);
    }

    protected function label()
    {
        return esc_html__('Heading', 'listdom');
    }

    public function controls(): void
    {
        $this->register_widget('heading');
    }

    public function render(array $args = []): string
    {
        $settings = isset($args['settings']) && is_array($args['settings']) ? $args['settings'] : [];
        $content_settings = isset($settings['content']) && is_array($settings['content']) ? $settings['content'] : [];

        $text = isset($content_settings['text']) ? trim((string) $content_settings['text']) : '';
        if ($text === '') $text = esc_html__('Heading', 'listdom');

        $tag = isset($content_settings['tag']) ? sanitize_key($content_settings['tag']) : 'h3';
        if (!in_array($tag, ['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'div'], true)) $tag = 'h3';

        return '<div class="lsd-template-element-heading lsdtb-card-heading"><' . $tag . '>' . esc_html($text) . '</' . $tag . '></div>';
    }
}
