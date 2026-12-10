<?php

class LSD_Template_Elements_Rate extends LSD_Template
{
    public function __construct($settings = [])
    {
        $this->key            = 'rate';
        $this->label          = $this->label();
        $this->category       = 'advanced';
        $this->template_types = ['single_listing', 'listing_card', 'info_window'];
        $this->icon           = self::icons($this->key);

        parent::__construct($settings);
    }

    protected function label()
    {
        return esc_html__('Listing Rate', 'listdom');
    }

    public function controls(): void
    {
        $this->register_widget('rate');
    }

    public function render(array $args = []): string
    {
        $listing_id = isset($args['listing_id']) ? (int) $args['listing_id'] : 0;
        if (!$listing_id) return '';
        if (!class_exists(\LSDPACREV\Base::class))
            return $this->missing_addon_notice(esc_html__('Review addon should be installed and activated!', 'listdom'));

        // Get Content Values
        $settings = isset($args['settings']) && is_array($args['settings']) ? $args['settings'] : [];
        $content = isset($settings['content']) && is_array($settings['content']) ? $settings['content'] : [];
        $content = array_replace($content, (new LSD_Controls_Adapter_Template(LSD_Controls::registry()))->contents('rate', $settings));
        $type = ($content['type'] ?? 'stars') === 'summary' ? 'summary' : 'stars';
        $show_count = !isset($content['show_count']) || !in_array($content['show_count'], [0, '0', false, 'no', 'off'], true);

        $listing = new LSD_Entity_Listing($listing_id);
        $output = $listing->get_rate_stars($type, $show_count);
        if (trim((string) $output) === '') return '';

        return '<div class="lsd-template-element-rate lsdtb-card-rate">' . $output . '</div>';
    }
}
