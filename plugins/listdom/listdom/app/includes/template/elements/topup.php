<?php

class LSD_Template_Elements_Topup extends LSD_Template
{
    public function __construct($settings = [])
    {
        $this->key            = 'topup';
        $this->label          = $this->label();
        $this->category       = 'commerce';
        $this->template_types = ['single_listing'];
        $this->icon           = self::icons($this->key);

        parent::__construct($settings);
    }

    protected function label()
    {
        return esc_html__('Listing Top-up', 'listdom');
    }

    public function controls(): void
    {
        if (!isset(LSD_Controls::registry()->widgets()['topup'])) return;

        $this->register_widget('topup');
    }

    public function render(array $args = []): string
    {
        $listing_id = isset($args['listing_id']) ? (int) $args['listing_id'] : 0;
        if (!$listing_id || !class_exists(\LSDPACTUP\Endpoint::class)
            || !method_exists(\LSDPACTUP\Endpoint::class, 'generate')
            || !class_exists(\LSD_Integrations_Blockeditor_Listing::class)
            || !method_exists(\LSD_Integrations_Blockeditor_Listing::class, 'with_post')) return '';

        // Render with the listing post used by the existing Top-up endpoint.
        $listing = new LSD_Entity_Listing($listing_id);
        $output = \LSD_Integrations_Blockeditor_Listing::with_post($listing, function ()
        {
            return (new \LSDPACTUP\Endpoint())->generate('', 'topup', wp_unique_id('lsd_tb_'), false);
        });
        if (trim((string) $output) === '') return '';

        $html = '<div class="lsd-template-element-topup lsdtb-card-topup">' . $output . '</div>';

        return apply_filters('lsd_template_element_topup_output', $html, $this, $args);
    }
}
