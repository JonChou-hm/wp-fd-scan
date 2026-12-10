<?php

class LSD_Template_Elements_Cta extends LSD_Template
{
    public function __construct($settings = [])
    {
        $this->key            = 'cta';
        $this->label          = $this->label();
        $this->category       = 'commerce';
        $this->template_types = ['single_listing', 'listing_card', 'info_window'];
        $this->icon           = self::icons($this->key);

        parent::__construct($settings);
    }

    protected function label()
    {
        return esc_html__('Call to Action', 'listdom');
    }

    public function controls(): void
    {
        $this->register_widget('cta');
    }

    public function render(array $args = []): string
    {
        $listing_id = isset($args['listing_id']) ? (int) $args['listing_id'] : 0;
        if (!$listing_id) return '';

        // Get Content Values
        $settings = isset($args['settings']) && is_array($args['settings']) ? $args['settings'] : [];
        $content_settings = isset($settings['content']) && is_array($settings['content']) ? $settings['content'] : [];

        $alignment = $this->get_alignment($content_settings);
        $override = $this->get_cta_override($content_settings);
        $popup_width = $this->get_popup_width($content_settings);

        $listing = new LSD_Entity_Listing($listing_id);
        $output = $listing->get_cta('single', [
            'cta_override' => $override,
            'alignment'    => $alignment,
            'popup_width'  => $popup_width,
        ]);

        if (trim((string) $output) === '') return '';

        // Apply the saved alignment and output filter.
        if ($alignment === 'stretch')
        {
            $output = $this->stretch_cta_output($output);
        }

        $html = '<div class="lsd-template-element-cta lsdtb-card-cta lsd-template-element-cta-' . esc_attr($alignment) . '" style="' . esc_attr($this->get_alignment_style($alignment)) . '">' . $output . '</div>';

        return apply_filters('lsd_template_element_cta_output', $html, $this, $args);
    }

    private function get_alignment(array $content_settings): string
    {
        $alignment = isset($content_settings['alignment']) ? (string) $content_settings['alignment'] : 'left';

        return in_array($alignment, ['left', 'center', 'right', 'stretch'], true) ? $alignment : 'left';
    }

    private function get_alignment_style(string $alignment): string
    {
        if ($alignment === 'center') return 'text-align:center;';
        if ($alignment === 'right') return 'text-align:right;';

        return 'text-align:left;';
    }

    private function get_cta_override(array $content_settings): array
    {
        return [
            'text'    => isset($content_settings['text']) ? (string) $content_settings['text'] : '',
            'target'  => isset($content_settings['target']) ? (string) $content_settings['target'] : 'details',
            'url'     => isset($content_settings['url']) ? (string) $content_settings['url'] : '',
            'content' => isset($content_settings['content']) ? (string) $content_settings['content'] : '',
        ];
    }

    private function get_popup_width(array $content_settings)
    {
        $popup_width = isset($content_settings['popup_width']) ? trim((string) $content_settings['popup_width']) : '';

        return $popup_width !== '' ? $popup_width : null;
    }

    private function stretch_cta_output(string $output): string
    {
        return preg_replace('/<a\b(?![^>]*\bstyle=)/i', '<a style="display:inline-block;width:100%;"', $output, 1) ?: $output;
    }
}
