<?php

class LSD_Template_Elements_Booking extends LSD_Template
{
    public function __construct($settings = [])
    {
        $this->key            = 'booking';
        $this->label          = $this->label();
        $this->category       = 'commerce';
        $this->template_types = ['single_listing', 'listing_card', 'info_window'];
        $this->icon           = self::icons($this->key);

        parent::__construct($settings);
    }

    protected function label()
    {
        return esc_html__('Booking Addon', 'listdom');
    }

    public function controls(): void
    {
        $this->register_widget('booking');
    }

    public function render(array $args = []): string
    {
        $listing_id = isset($args['listing_id']) ? (int) $args['listing_id'] : 0;
        if (!$listing_id) return '';

        if (!class_exists(\LSDPACBOK\Base::class) || !class_exists(\LSDPACBOK\Element::class) || !method_exists(\LSDPACBOK\Element::class, 'get')) return $this->missing_addon_notice(esc_html__('Booking addon should be installed and activated!', 'listdom'));

        $element = new \LSDPACBOK\Element();
        $output = $element->get($listing_id);
        if (trim((string) $output) === '') return '';

        $html = '<div class="lsd-template-element-booking lsdtb-card-booking">' . $output . '</div>';

        return apply_filters('lsd_template_element_booking_output', $html, $this, $args);
    }
}
