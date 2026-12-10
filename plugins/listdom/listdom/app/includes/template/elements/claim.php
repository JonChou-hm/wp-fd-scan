<?php

class LSD_Template_Elements_Claim extends LSD_Template
{
    public function __construct($settings = [])
    {
        $this->key            = 'claim';
        $this->label          = $this->label();
        $this->category       = 'contact_owner';
        $this->template_types = ['single_listing', 'listing_card', 'info_window'];
        $this->icon           = self::icons($this->key);

        parent::__construct($settings);
    }

    protected function label()
    {
        return esc_html__('Claim Button', 'listdom');
    }

    public function controls(): void
    {
        $this->register_widget('claim');
    }

    public function render(array $args = []): string
    {
        $listing_id = isset($args['listing_id']) ? (int) $args['listing_id'] : 0;
        if (!$listing_id) return '';
        if (!class_exists(\LSDPACCLM\Base::class))
            return $this->missing_addon_notice(esc_html__('Claim addon should be installed and activated!', 'listdom'));

        // Get Content Values
        $settings = isset($args['settings']) && is_array($args['settings']) ? $args['settings'] : [];
        $content = isset($settings['content']) && is_array($settings['content']) ? $settings['content'] : [];
        $listing = new LSD_Entity_Listing($listing_id);
        $preview = in_array($args['context'] ?? '', ['preview', 'editor-preview'], true);

        // Render Claim State
        if ($listing->is_claimed() || ($preview && !empty($content['preview_claimed'])))
        {
            $label = trim((string) ($content['claimed_text'] ?? ''));
            if ($label === '') $label = esc_html__('Claimed!', 'listdom');
            $output = '<span class="lsd-claim-verified">' . esc_html($label) . '</span>';
        }
        else $output = $listing->get_claim_button();

        if (trim((string) $output) === '') return '';

        return '<div class="lsd-template-element-claim lsdtb-card-claim">' . $output . '</div>';
    }
}
