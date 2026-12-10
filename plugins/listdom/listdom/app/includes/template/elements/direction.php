<?php

class LSD_Template_Elements_Direction extends LSD_Template
{
    public function __construct($settings = [])
    {
        $this->key            = 'direction';
        $this->label          = $this->label();
        $this->category       = 'location';
        $this->template_types = ['single_listing', 'listing_card', 'info_window'];
        $this->icon           = self::icons($this->key);

        parent::__construct($settings);
    }

    protected function label()
    {
        return esc_html__('External Direction', 'listdom');
    }

    public function controls(): void
    {
        $this->register_widget('direction');
    }

    public function render(array $args = []): string
    {
        $listing_id = isset($args['listing_id']) ? (int) $args['listing_id'] : 0;
        if (!$listing_id || !LSD_Components::map()) return '';
        if (!class_exists(\LSDPACAM\Direction::class) || !method_exists(\LSDPACAM\Direction::class, 'link'))
            return $this->missing_addon_notice(esc_html__('Advanced Map addon should be installed and activated!', 'listdom'));

        // Get Content Values
        $settings = isset($args['settings']) && is_array($args['settings']) ? $args['settings'] : [];
        $content = isset($settings['content']) && is_array($settings['content']) ? $settings['content'] : [];
        $content = array_replace($content, (new LSD_Controls_Adapter_Template(LSD_Controls::registry()))->contents('direction', $settings));
        $listing = new LSD_Entity_Listing($listing_id);
        $label = trim((string) ($content['label'] ?? ''));
        if ($label === '') $label = esc_html__('Directions', 'listdom');
        $show_icon = !isset($content['show_icon']) || !in_array($content['show_icon'], [0, '0', false, 'no', 'off'], true);
        $icon = '<i class="lsd-fe-icon fas fa-directions" aria-hidden="true"></i>';
        if (isset($content['icon'])) $icon = LSD_Controls::replace_icon($icon, $content['icon']);

        // Render Link
        $output = (new \LSDPACAM\Direction())->link($listing, esc_html($label), $show_icon, $icon);
        if (trim((string) $output) === '') return '';

        return '<div class="lsd-template-element-direction lsdtb-card-direction">' . $output . '</div>';
    }
}
