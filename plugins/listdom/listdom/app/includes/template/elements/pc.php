<?php

class LSD_Template_Elements_Pc extends LSD_Template
{
    public function __construct($settings = [])
    {
        $this->key            = 'pc';
        $this->label          = $this->label();
        $this->category       = 'commerce';
        $this->template_types = ['single_listing', 'listing_card', 'info_window'];
        $this->icon           = self::icons($this->key);

        parent::__construct($settings);
    }

    protected function label()
    {
        return esc_html__('Listing Price Class', 'listdom');
    }

    public function controls(): void
    {
        $this->register_widget('pc');
    }

    public function render(array $args = []): string
    {
        $listing_id = isset($args['listing_id']) ? (int) $args['listing_id'] : 0;
        if (!$listing_id) return '';

        $listing = new LSD_Entity_Listing($listing_id);
        $output = $listing->get_price_class();
        if (trim((string) $output) === '') return '';

        return '<span class="lsd-template-element-pc lsdtb-card-pc">' . $output . '</span>';
    }
}
