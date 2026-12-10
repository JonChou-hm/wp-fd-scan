<?php

class LSD_Template_Elements_Stats extends LSD_Template
{
    public function __construct($settings = [])
    {
        $this->key            = 'stats';
        $this->label          = $this->label();
        $this->category       = 'advanced';
        $this->template_types = ['single_listing', 'listing_card', 'info_window'];
        $this->icon           = self::icons($this->key);

        parent::__construct($settings);
    }

    protected function label()
    {
        return esc_html__('Stats Addon', 'listdom');
    }

    public function controls(): void
    {
        $this->register_widget('stats');
    }

    public function render(array $args = []): string
    {
        // Check the listing and Stats addon.
        $listing_id = isset($args['listing_id']) ? (int) $args['listing_id'] : 0;
        if (!$listing_id) return '';

        if (!class_exists(\LSDPACSTS\Base::class) || !class_exists(\LSDPACSTS\Element::class) || !method_exists(\LSDPACSTS\Element::class, 'get')) return $this->missing_addon_notice(esc_html__('Stats Addon should be installed and activated!', 'listdom'));

        // Prepare display options.
        $settings = isset($args['settings']) && is_array($args['settings']) ? $args['settings'] : [];
        $content_settings = isset($settings['content']) && is_array($settings['content']) ? $settings['content'] : [];

        $element_args = [
            'display_zero' => $content_settings['display_zero'] ?? 1,
            'display_visits' => $content_settings['display_visits'] ?? 1,
            'display_contacts' => $content_settings['display_contacts'] ?? 1,
            'display_offers' => $content_settings['display_offers'] ?? 1,
            'display_bookings' => $content_settings['display_bookings'] ?? 1,
            'display_reviews' => $content_settings['display_reviews'] ?? 1,
            'display_comments' => $content_settings['display_comments'] ?? 1,
        ];

        // Render and filter nonempty output.
        $element = new \LSDPACSTS\Element();
        $output = $element->get($listing_id, $element_args);
        if (trim((string) $output) === '') return '';

        $html = '<div class="lsd-template-element-stats lsdtb-card-stats">' . $output . '</div>';

        return apply_filters('lsd_template_element_stats_output', $html, $this, $args);
    }
}
