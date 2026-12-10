<?php

class LSD_Template_Elements_Faq extends LSD_Template
{
    public function __construct($settings = [])
    {
        $this->key            = 'faq';
        $this->label          = $this->label();
        $this->category       = 'advanced';
        $this->template_types = ['single_listing', 'listing_card', 'info_window'];
        $this->icon           = self::icons($this->key);

        parent::__construct($settings);
    }

    protected function label()
    {
        return esc_html__('Listing FAQs', 'listdom');
    }

    public function controls(): void
    {
        $this->register_widget('faq');
    }

    public function render(array $args = []): string
    {
        $listing_id = isset($args['listing_id']) ? (int) $args['listing_id'] : 0;
        if (!$listing_id) return '';

        $settings = isset($args['settings']) && is_array($args['settings']) ? $args['settings'] : [];
        $content_settings = isset($settings['content']) && is_array($settings['content']) ? $settings['content'] : [];
        $limit = isset($content_settings['count']) ? (int) $content_settings['count'] : 0;

        $listing = new LSD_Entity_Listing($listing_id);
        $output = $listing->get_faqs($limit);
        if (trim($output) === '') return '';

        return '<div class="lsd-template-element-faq lsdtb-card-faq">' . $output . '</div>';
    }
}
