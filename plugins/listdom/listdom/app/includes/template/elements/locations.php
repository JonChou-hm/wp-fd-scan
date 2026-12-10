<?php

class LSD_Template_Elements_Locations extends LSD_Template
{
    public function __construct($settings = [])
    {
        $this->key            = 'locations';
        $this->label          = $this->label();
        $this->category       = 'taxonomies';
        $this->template_types = ['single_listing', 'listing_card', 'info_window'];
        $this->icon           = self::icons($this->key);

        parent::__construct($settings);
    }

    protected function label()
    {
        return esc_html__('Listing Locations', 'listdom');
    }

    public function controls(): void
    {
        $this->register_widget('locations');
    }

    public function render(array $args = []): string
    {
        $listing_id = isset($args['listing_id']) ? (int) $args['listing_id'] : 0;
        if (!$listing_id) return '';

        $settings = isset($args['settings']) && is_array($args['settings']) ? $args['settings'] : [];
        $content_settings = isset($settings['content']) && is_array($settings['content']) ? $settings['content'] : [];

        $locations = wp_get_post_terms($listing_id, LSD_Base::TAX_LOCATION);
        if (!is_array($locations) || !count($locations)) return '';

        $icon_class = $content_settings['icon'] ?? '';
        if (is_array($icon_class) && isset($icon_class['value'])) $icon_class = $icon_class['value'];
        $enable_link = !empty($content_settings['enable_location_link']);

        $items = [];
        foreach ($locations as $location)
        {
            if (!$location instanceof WP_Term) continue;

            $icon = '';
            if (trim($icon_class) !== '')
            {
                $icon = '<i class="lsd-fe-icon ' . esc_attr($icon_class) . '"></i>';
            }

            if ($enable_link)
            {
                $link = '<a href="' . esc_url(get_term_link($location->term_id, LSD_Base::TAX_LOCATION)) . '" ' . lsd_schema()->name() . '>' . $icon . esc_html($location->name) . '</a>';
            }
            else
            {
                $link = $icon . esc_html($location->name);
            }

            $items[] = '<li class="lsd-locations-list-item" ' . lsd_schema()->scope()->type('https://schema.org/Place')->prop('areaServed') . '>' . $link . '</li>';
        }

        if (!$items) return '';

        $output = '<div class="lsd-template-element-locations lsdtb-card-locations">';
        $output .= '<ul class="lsd-locations-list">' . implode('', $items) . '</ul>';
        $output .= '</div>';

        return $output;
    }
}
