<?php

class LSD_Template_Elements_Team extends LSD_Template
{
    public function __construct($settings = [])
    {
        $this->key            = 'team';
        $this->label          = $this->label();
        $this->category       = 'contact_owner';
        $this->template_types = ['single_listing', 'listing_card', 'info_window'];
        $this->icon           = self::icons($this->key);

        parent::__construct($settings);
    }

    protected function label()
    {
        return esc_html__('Team Addon', 'listdom');
    }

    public function controls(): void
    {
        $this->register_widget('team');
    }

    public function render(array $args = []): string
    {
        $listing_id = isset($args['listing_id']) ? (int) $args['listing_id'] : 0;
        if (!$listing_id) return '';

        $output = $this->get_team_output($listing_id, $args);

        if (trim((string) $output) === '') return '';

        $html = '<div class="lsd-template-element-team lsdtb-card-team">' . $output . '</div>';

        return apply_filters('lsd_template_element_team_output', $html, $this, $args);
    }

    private function get_team_output(int $listing_id, array $args): string
    {
        if (!class_exists(\LSDPACTIM\Base::class) || !class_exists(\LSDPACTIM\Element::class) || !method_exists(\LSDPACTIM\Element::class, 'get')) return LSD_Main::alert(esc_html__('Team addon should be installed and activated!', 'listdom'), 'warning');

        $settings = isset($args['settings']) && is_array($args['settings']) ? $args['settings'] : [];
        $content_settings = isset($settings['content']) && is_array($settings['content']) ? $settings['content'] : [];

        $element = new \LSDPACTIM\Element();

        return (string) $element->get($listing_id, $this->get_team_options($content_settings));
    }

    private function get_team_options(array $content_settings): array
    {
        return [
            'display_tel'       => $this->enabled($content_settings, 'display_tel', true),
            'display_email'     => $this->enabled($content_settings, 'display_email', true),
            'display_mobile'    => $this->enabled($content_settings, 'display_mobile', true),
            'display_website'   => $this->enabled($content_settings, 'display_website', false),
            'display_fax'       => $this->enabled($content_settings, 'display_fax', true),
            'display_avatar'    => $this->enabled($content_settings, 'display_avatar', true),
            'display_job_title' => $this->enabled($content_settings, 'display_job_title', true),
            'display_socials'   => $this->enabled($content_settings, 'display_socials', true),
            'display_bio'       => $this->enabled($content_settings, 'display_bio', true),
        ];
    }
}
