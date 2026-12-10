<?php

class LSD_Template_Elements_Labels extends LSD_Template
{
    public function __construct($settings = [])
    {
        $this->key            = 'labels';
        $this->label          = $this->label();
        $this->category       = 'taxonomies';
        $this->template_types = ['single_listing', 'listing_card', 'info_window'];
        $this->icon           = self::icons($this->key);

        parent::__construct($settings);
    }

    protected function label()
    {
        return esc_html__('Listing Labels', 'listdom');
    }

    public function controls(): void
    {
        $this->register_widget('labels');
    }

    public function render(array $args = []): string
    {
        $listing_id = isset($args['listing_id']) ? (int) $args['listing_id'] : 0;
        if (!$listing_id) return '';

        $settings = isset($args['settings']) && is_array($args['settings']) ? $args['settings'] : [];
        $content_settings = isset($settings['content']) && is_array($settings['content']) ? $settings['content'] : [];
        $enable_link = !empty($content_settings['enable_link']);
        $values = (new LSD_Controls_Adapter_Template(LSD_Controls::registry()))->contents('labels', $settings);
        $type = $values['display_type'] ?? 'tags';

        $listing = new LSD_Entity_Listing($listing_id);
        $output = $listing->get_labels($type === 'links' ? 'links' : 'tags', $enable_link);
        if (trim($output) === '') return '';

        return '<div class="lsd-template-element-labels lsdtb-card-labels">' . $output . '</div>';
    }
}
