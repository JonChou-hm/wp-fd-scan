<?php

class LSD_Template_Elements_Discussion extends LSD_Template
{
    public function __construct($settings = [])
    {
        $this->key            = 'discussion';
        $this->label          = $this->label();
        $this->category       = 'advanced';
        $this->template_types = ['single_listing', 'listing_card', 'info_window'];
        $this->icon           = self::icons($this->key);

        parent::__construct($settings);
    }

    protected function label()
    {
        return esc_html__('Listing Review Form', 'listdom');
    }

    public function controls(): void
    {
        $this->register_widget('discussion');
    }

    public function render(array $args = []): string
    {
        $listing_id = isset($args['listing_id']) ? (int) $args['listing_id'] : 0;
        if (!$listing_id) return '';

        if (!class_exists(\LSDPACREV\Base::class) || !class_exists(\LSDPACREV\Element::class) || !method_exists(\LSDPACREV\Element::class, 'get') || !method_exists(\LSDPACREV\Element::class, 'disable')) return $this->missing_addon_notice(esc_html__('Review addon should be installed and activated!', 'listdom'));

        $element = new \LSDPACREV\Element();
        $output = $element->get($listing_id);
        $element->disable();

        if (trim((string) $output) === '') return '';

        $html = '<div class="lsd-template-element-discussion lsdtb-card-discussion">' . $output . '</div>';

        return apply_filters('lsd_template_element_discussion_output', $html, $this, $args);
    }
}
