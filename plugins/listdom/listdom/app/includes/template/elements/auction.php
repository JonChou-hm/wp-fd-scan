<?php

class LSD_Template_Elements_Auction extends LSD_Template
{
    public function __construct($settings = [])
    {
        $this->key            = 'auction';
        $this->label          = $this->label();
        $this->category       = 'commerce';
        $this->template_types = ['single_listing', 'listing_card', 'info_window'];
        $this->icon           = self::icons($this->key);

        parent::__construct($settings);
    }

    protected function label()
    {
        return esc_html__('Auction Addon', 'listdom');
    }

    public function controls(): void
    {
        $this->register_widget('auction');
    }

    public function render(array $args = []): string
    {
        $listing_id = isset($args['listing_id']) ? (int) $args['listing_id'] : 0;
        if (!$listing_id) return '';

        $output = $this->get_auction_output($listing_id);

        if (trim((string) $output) === '') return '';

        $html = '<div class="lsd-template-element-auction lsdtb-card-auction">' . $output . '</div>';

        return apply_filters('lsd_template_element_auction_output', $html, $this, $args);
    }

    private function get_auction_output(int $listing_id): string
    {
        if (!class_exists(\LSDPACAUC\Base::class) || !class_exists(\LSDPACAUC\Element::class) || !method_exists(\LSDPACAUC\Element::class, 'get')) return LSD_Main::alert(esc_html__('Auction addon should be installed and activated!', 'listdom'), 'warning');

        $element = new \LSDPACAUC\Element();

        return (string) $element->get($listing_id);
    }
}
