<?php

class LSD_Template_Elements_Application extends LSD_Template
{
    public function __construct($settings = [])
    {
        $this->key            = 'application';
        $this->label          = $this->label();
        $this->category       = 'advanced';
        $this->template_types = ['single_listing', 'listing_card', 'info_window'];
        $this->icon           = self::icons($this->key);

        parent::__construct($settings);
    }

    protected function label()
    {
        return esc_html__('Jobs Addon', 'listdom');
    }

    public function controls(): void
    {
        $this->register_widget('application');
    }

    public function render(array $args = []): string
    {
        $listing_id = isset($args['listing_id']) ? (int) $args['listing_id'] : 0;
        if (!$listing_id) return '';

        if (!class_exists(\LSDPACJOB\Base::class) || !class_exists(\LSDPACJOB\Element::class) || !method_exists(\LSDPACJOB\Element::class, 'get')) return LSD_Main::alert(esc_html__('Jobs addon should be installed and activated!', 'listdom'), 'warning');

        $element = new \LSDPACJOB\Element();
        $output = $element->get($listing_id);
        if (trim((string) $output) === '') return '';

        $html = '<div class="lsd-template-element-application lsdtb-card-application">' . $output . '</div>';

        return apply_filters('lsd_template_element_application_output', $html, $this, $args);
    }
}
