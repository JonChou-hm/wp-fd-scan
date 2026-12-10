<?php

class LSD_Template_Elements_Ads extends LSD_Template
{
    public function __construct($settings = [])
    {
        $this->key            = 'ads';
        $this->label          = $this->label();
        $this->category       = 'commerce';
        $this->template_types = ['single_listing', 'listing_card', 'info_window'];
        $this->icon           = self::icons($this->key);

        parent::__construct($settings);
    }

    protected function label()
    {
        return esc_html__('Ads', 'listdom');
    }

    public function controls(): void
    {
        $this->register_widget('ads');
    }

    public function render(array $args = []): string
    {
        $listing_id = isset($args['listing_id']) ? (int) $args['listing_id'] : 0;
        if (!$listing_id) return '';

        $output = $this->get_ads_output($listing_id);

        if (trim((string) $output) === '') return '';

        $html = '<div class="lsd-template-element-ads lsdtb-card-ads">' . $output . '</div>';

        return apply_filters('lsd_template_element_ads_output', $html, $this, $args);
    }

    private function get_ads_output(int $listing_id): string
    {
        if (!class_exists(\LSDPACADS\Base::class) || !class_exists(\LSDPACADS\Element::class) || !method_exists(\LSDPACADS\Element::class, 'get'))
            return $this->missing_addon_notice(esc_html__('Ads addon should be installed and activated!', 'listdom'));

        $element = new \LSDPACADS\Element();

        return (string) $element->get($listing_id);
    }
}
