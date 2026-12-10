<?php

class LSD_Template_Elements_Address extends LSD_Template
{
    public function __construct($settings = [])
    {
        $this->key            = 'address';
        $this->label          = $this->label();
        $this->category       = 'location';
        $this->template_types = ['single_listing', 'listing_card', 'info_window'];
        $this->icon           = self::icons($this->key);

        parent::__construct($settings);
    }

    protected function label()
    {
        return esc_html__('Listing Address', 'listdom');
    }

    /**
     * Register the canonical Address controls in Template Builder.
     *
     * @return void
     */
    public function controls(): void
    {
        $this->register_widget('address');
    }

    public function render(array $args = []): string
    {
        $listing_id = isset($args['listing_id']) ? (int) $args['listing_id'] : 0;
        if (!$listing_id) return '';

        $settings = isset($args['settings']) && is_array($args['settings']) ? $args['settings'] : [];
        $content_settings = isset($settings['content']) && is_array($settings['content']) ? $settings['content'] : [];

        $listing = new LSD_Entity_Listing($listing_id);
        $output = $listing->get_address($this->show_icon($content_settings));
        if ($this->show_icon($content_settings))
            $output = LSD_Controls::replace_icon($output, $content_settings['lsd_uwcs_address_icon'] ?? '');

        if (trim((string) $output) === '') return '';

        $html = '<div class="lsd-template-element-address lsdtb-card-address">' . $output . '</div>';

        return apply_filters('lsd_template_element_address_output', $html, $this, $args);
    }

    private function show_icon(array $content_settings): bool
    {
        if (!array_key_exists('show_icon', $content_settings)) return true;

        return !empty($content_settings['show_icon']);
    }
}
