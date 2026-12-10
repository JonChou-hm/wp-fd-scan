<?php

class LSD_Template_Elements_Google_places extends LSD_Template
{
    public function __construct($settings = [])
    {
        $this->key            = 'google_places';
        $this->label          = $this->label();
        $this->category       = 'location';
        $this->template_types = ['single_listing', 'listing_card', 'info_window'];
        $this->icon           = self::icons($this->key);

        parent::__construct($settings);
    }

    protected function label()
    {
        return esc_html__('Google Places', 'listdom-google-places');
    }

    public function controls(): void
    {
        $this->register_widget('googleplaces');
    }

    public function render(array $args = []): string
    {
        $listing_id = isset($args['listing_id']) ? (int) $args['listing_id'] : 0;
        if (!$listing_id) return '';

        $output = $this->get_google_places_output($listing_id, $args);

        if (trim((string) $output) === '') return '';

        $html = '<div class="lsd-template-element-google-places lsdtb-card-google-places">' . $output . '</div>';

        return apply_filters('lsd_template_element_google_places_output', $html, $this, $args);
    }

    private function get_google_places_output(int $listing_id, array $args = []): string
    {
        if (!class_exists(\LSDPACGPL\Base::class) || !class_exists(\LSDPACGPL\GooglePlaces::class) || !method_exists(\LSDPACGPL\GooglePlaces::class, 'get')) return $this->missing_addon_notice(esc_html__('Google Places addon should be installed and activated!', 'listdom-google-places'));

        $settings = isset($args['settings']) && is_array($args['settings']) ? $args['settings'] : [];
        $content_settings = isset($settings['content']) && is_array($settings['content']) ? $settings['content'] : [];

        $element = new \LSDPACGPL\GooglePlaces();

        return (string) $element->get($listing_id, $this->get_google_places_options($content_settings));
    }

    private function get_google_places_options(array $content_settings): array
    {
        return [
            'display_google_maps'  => $this->enabled($content_settings, 'display_google_maps', true),
            'display_rate_reviews' => $this->enabled($content_settings, 'display_rate_reviews', true),
        ];
    }
}
