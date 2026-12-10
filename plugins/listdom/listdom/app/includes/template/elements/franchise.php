<?php

class LSD_Template_Elements_Franchise extends LSD_Template
{
    public function __construct($settings = [])
    {
        $this->key            = 'franchise';
        $this->label          = $this->label();
        $this->category       = 'advanced';
        $this->template_types = ['single_listing', 'listing_card', 'info_window'];
        $this->icon           = self::icons($this->key);

        parent::__construct($settings);
    }

    protected function label()
    {
        return esc_html__('Franchise Addon', 'listdom');
    }

    public function controls(): void
    {
        $this->register_widget('franchise');
    }

    public function render(array $args = []): string
    {
        // Resolve the listing and check the addon.
        $listing_id = isset($args['listing_id']) ? (int) $args['listing_id'] : 0;

        if (!$listing_id)
        {
            global $post;

            if ($post instanceof WP_Post)
            {
                $listing_id = (int) $post->ID;
            }
        }

        if (!$listing_id) return '';

        if (!class_exists(\LSDPACFS\Base::class) || !class_exists(\LSDPACFS\Element::class) || !method_exists(\LSDPACFS\Element::class, 'get')) return $this->missing_addon_notice(esc_html__('Franchise addon should be installed and activated!', 'listdom'));

        // Get Content Values
        $settings = isset($args['settings']) && is_array($args['settings']) ? $args['settings'] : [];
        $content_settings = isset($settings['content']) && is_array($settings['content']) ? $settings['content'] : [];

        $show_section_headings = $content_settings['show_section_headings'] ?? 1;

        $show_section_headings = in_array($show_section_headings, [1, '1', true, 'true', 'yes', 'on',], true);

        $parent_heading = isset($content_settings['parent_heading']) && trim((string) $content_settings['parent_heading']) !== ''
            ? (string) $content_settings['parent_heading']
            : esc_html__('Parent', 'listdom-franchise');

        $sub_heading = isset($content_settings['sub_heading']) && trim((string) $content_settings['sub_heading']) !== ''
            ? (string) $content_settings['sub_heading']
            : esc_html__('Sub Listings', 'listdom-franchise');

        $shortcode = isset($content_settings['shortcode']) ? (string) $content_settings['shortcode'] : '';

        // Render the addon element.
        $element = new \LSDPACFS\Element();
        $output = $element->get($listing_id, [
            'show_headings'         => $show_section_headings,
            'show_section_headings' => $show_section_headings,
            'parent_heading'        => $parent_heading,
            'sub_heading'           => $sub_heading,
            'shortcode'             => $shortcode,
        ]);

        if (trim((string) $output) === '') return '';

        $html = '<div class="lsd-template-element-franchise lsdtb-card-franchise">' . $output . '</div>';

        return apply_filters('lsd_template_element_franchise_output', $html, $this, $args);
    }
}
