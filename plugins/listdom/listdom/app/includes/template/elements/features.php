<?php

class LSD_Template_Elements_Features extends LSD_Template
{
    public function __construct($settings = [])
    {
        $this->key            = 'features';
        $this->label          = $this->label();
        $this->category       = 'taxonomies';
        $this->template_types = ['single_listing', 'listing_card', 'info_window'];
        $this->icon           = self::icons($this->key);

        parent::__construct($settings);
    }

    protected function label()
    {
        return esc_html__('Listing Features', 'listdom');
    }

    public function controls(): void
    {
        $this->register_widget('features');
    }

    public function render(array $args = []): string
    {
        $listing_id = isset($args['listing_id']) ? (int) $args['listing_id'] : 0;
        if (!$listing_id) return '';

        $settings = isset($args['settings']) && is_array($args['settings']) ? $args['settings'] : [];
        $content_settings = isset($settings['content']) && is_array($settings['content']) ? $settings['content'] : [];
        $values = (new LSD_Controls_Adapter_Template(LSD_Controls::registry()))
            ->contents('features', $settings);

        $enable_link = !empty($content_settings['enable_features_link']);
        $show_icon = !empty($content_settings['show_icon']);
        $display_type = isset($content_settings['lsd_uwcs_features_display_type'])
            ? (string) $content_settings['lsd_uwcs_features_display_type'] : 'list';
        $list_style = (string) ($values['feature_style'] ?? 'per-row');
        if (!in_array($list_style, ['per-row', 'inline'], true)) $list_style = 'per-row';

        $listing = new LSD_Entity_Listing($listing_id);
        $output = $listing->get_features($display_type === 'text' ? 'text' : 'list', $show_icon, $enable_link, $list_style);
        if (trim($output) === '') return '';

        return '<div class="lsd-template-element-features lsdtb-card-features">' . $output . '</div>';
    }
}
