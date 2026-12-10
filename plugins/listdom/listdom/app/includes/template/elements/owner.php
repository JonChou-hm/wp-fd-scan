<?php

class LSD_Template_Elements_Owner extends LSD_Template
{
    public function __construct($settings = [])
    {
        $this->key            = 'owner';
        $this->label          = $this->label();
        $this->category       = 'contact_owner';
        $this->template_types = ['single_listing', 'listing_card', 'info_window'];
        $this->icon           = self::icons($this->key);

        parent::__construct($settings);
    }

    protected function label()
    {
        return esc_html__('Listing Owner', 'listdom');
    }

    public function controls(): void
    {
        $this->register_widget('owner');
    }

    public function render(array $args = []): string
    {
        $listing_id = isset($args['listing_id']) ? (int) $args['listing_id'] : 0;
        if (!$listing_id) return '';

        $settings = isset($args['settings']) && is_array($args['settings']) ? $args['settings'] : [];
        $content_settings = isset($settings['content']) && is_array($settings['content']) ? $settings['content'] : [];

        $listing = new LSD_Entity_Listing($listing_id);
        $output = $listing->get_owner('details', $this->get_owner_options($content_settings));

        if (trim((string) $output) === '') return '';

        $html = '<div class="lsd-template-element-owner lsdtb-card-owner">' . $output . '</div>';

        return apply_filters('lsd_template_element_owner_output', $html, $this, $args);
    }

    private function get_owner_options(array $content_settings): array
    {
        // Build owner display options from saved controls.
        $default_privacy_consent = LSD_Privacy::is_consent_enabled('contact');

        $options = [
            'display_avatar'    => $this->enabled($content_settings, 'show_avatar', true),
            'display_name'      => $this->enabled($content_settings, 'show_name', true),
            'author_link'       => $this->enabled($content_settings, 'author_link', false),
            'link_avatar'       => $this->enabled($content_settings, 'link_avatar', false),
            'display_job_title' => $this->enabled($content_settings, 'show_job_title', true),
            'display_bio'       => $this->enabled($content_settings, 'show_bio', true),
            'display_socials'   => (LSD_Components::socials() && $this->enabled($content_settings, 'show_socials', true)) ? 1 : 0,
            'display_tel'       => $this->enabled($content_settings, 'show_tel', true),
            'display_mobile'    => $this->enabled($content_settings, 'show_mobile', true),
            'display_email'     => $this->enabled($content_settings, 'show_email', true),
            'display_website'   => $this->enabled($content_settings, 'show_website', true),
            'display_fax'       => $this->enabled($content_settings, 'show_fax', true),
            'display_form'      => $this->enabled($content_settings, 'show_form', true),
            'name_field'        => $this->enabled($content_settings, 'name_field', true),
            'phone_field'       => $this->enabled($content_settings, 'phone_field', true),
            'pc_enabled'        => $this->enabled($content_settings, 'pc_enabled', $default_privacy_consent),
            'pc_label'          => isset($content_settings['pc_label']) ? (string) $content_settings['pc_label'] : '',
        ];
        foreach (['form_layout', 'form_label'] as $control)
            if (isset($content_settings['lsd_uwcs_owner_' . $control]))
                $options[$control] = $content_settings['lsd_uwcs_owner_' . $control];
        if (isset($content_settings['lsd_uwcs_owner_phone_and_mobile']))
        {
            $phone = $this->enabled($content_settings, 'lsd_uwcs_owner_phone_and_mobile', true);
            $options['display_tel'] = $phone;
            $options['display_mobile'] = $phone;
        }

        return $options;
    }
}
