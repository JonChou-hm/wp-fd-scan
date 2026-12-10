<?php

class LSD_Template_Elements_Abuse extends LSD_Template
{
    public function __construct($settings = [])
    {
        $this->key            = 'abuse';
        $this->label          = $this->label();
        $this->category       = 'contact_owner';
        $this->template_types = ['single_listing', 'listing_card', 'info_window'];
        $this->icon           = self::icons($this->key);

        parent::__construct($settings);
    }

    protected function label()
    {
        return esc_html__('Report Abuse', 'listdom');
    }

    public function controls(): void
    {
        $this->register_widget('abuse');
    }

    public function render(array $args = []): string
    {
        $listing_id = isset($args['listing_id']) ? (int) $args['listing_id'] : 0;
        if (!$listing_id) return '';

        $settings = isset($args['settings']) && is_array($args['settings']) ? $args['settings'] : [];
        $content_settings = isset($settings['content']) && is_array($settings['content']) ? $settings['content'] : [];

        $adapter = new LSD_Controls_Adapter_Template(LSD_Controls::registry());
        $values = $adapter->contents('abuse', $settings);
        $element = new LSD_Element_Abuse(array_replace($this->get_abuse_options($content_settings), $values));
        $output = $element->get($listing_id);

        if (trim((string) $output) === '') return '';
        if (($values['form_layout'] ?? '') === 'dropdown')
        {
            $label = $values['form_label'] ?? '';
            if ($label === '') $label = __('Report this listing', 'listdom');
            $output = '<details class="lsd-form-dropdown"><summary class="lsd-general-button">' . esc_html($label) . '</summary><div class="lsd-form-panel">' . $output . '</div></details>';
        }

        $html = '<div class="lsd-template-element-abuse lsdtb-card-abuse">' . $output . '</div>';

        return apply_filters('lsd_template_element_abuse_output', $html, $this, $args);
    }

    private function get_abuse_options(array $content_settings): array
    {
        return [
            'name_field'  => $this->enabled($content_settings, 'name_field', true),
            'phone_field' => $this->enabled($content_settings, 'phone_field', true),
            'pc_enabled'  => $this->enabled($content_settings, 'pc_enabled', true),
            'pc_label'    => isset($content_settings['pc_label']) ? (string) $content_settings['pc_label'] : '',
        ];
    }
}
