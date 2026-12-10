<?php

class LSD_Template_Elements_Contact extends LSD_Template
{
    public function __construct($settings = [])
    {
        $this->key            = 'contact';
        $this->label          = $this->label();
        $this->category       = 'contact_owner';
        $this->template_types = ['single_listing', 'listing_card', 'info_window'];
        $this->icon           = self::icons($this->key);

        parent::__construct($settings);
    }

    protected function label()
    {
        return esc_html__('Contact Info', 'listdom');
    }

    public function controls(): void
    {
        $this->register_widget('contact');
    }

    public function render(array $args = []): string
    {
        $listing_id = isset($args['listing_id']) ? (int) $args['listing_id'] : 0;
        if (!$listing_id) return '';

        $settings = isset($args['settings']) && is_array($args['settings']) ? $args['settings'] : [];
        $content_settings = isset($settings['content']) && is_array($settings['content']) ? $settings['content'] : [];

        $style_type = $content_settings['style_type'] ?? 'default';

        $listing = new LSD_Entity_Listing($listing_id);

        if ($style_type === 'custom')
        {
            return $this->render_custom_contact($listing_id, $content_settings);
        }

        return $this->render_default_contact($listing, $content_settings);
    }

    private function render_default_contact(LSD_Entity_Listing $listing, array $content_settings): string
    {
        $output = $listing->get_contact_info([
            'show_email'    => isset($content_settings['show_email']) ? (int) $content_settings['show_email'] : 1,
            'show_phone'    => isset($content_settings['show_phone']) ? (int) $content_settings['show_phone'] : 1,
            'show_website'  => isset($content_settings['show_website']) ? (int) $content_settings['show_website'] : 1,
            'show_address'  => isset($content_settings['show_address']) ? (int) $content_settings['show_address'] : 1,
            'show_socials'  => LSD_Components::socials() ? (int) ($content_settings['show_socials'] ?? 1) : 0,
            'display_icon'  => isset($content_settings['display_icon']) ? (int) $content_settings['display_icon'] : 1,
            'display_label' => isset($content_settings['display_label']) ? (int) $content_settings['display_label'] : 0,
        ]);

        if (trim((string) $output) === '') return '';

        $html = '<div class="lsd-template-element-contact lsdtb-card-contact lsd-no-bullets">' . $output . '</div>';

        return apply_filters('lsd_template_element_contact_output', $html, $this, [
            'style_type' => 'default',
        ]);
    }

    private function render_custom_contact(int $listing_id, array $content_settings): string
    {
        $fields = isset($content_settings['fields']) && is_array($content_settings['fields']) ? $content_settings['fields'] : [];
        if (empty($fields)) return '';

        $items = '';

        foreach ($fields as $field)
        {
            $items .= $this->render_custom_contact_item($listing_id, $field);
        }

        if (trim($items) === '') return '';

        $html = '<div class="lsd-template-element-contact lsdtb-card-contact lsd-no-bullets">'
            . '<div class="lsd-contact-info"><ul>'
            . $items
            . '</ul></div></div>';

        return apply_filters('lsd_template_element_contact_output', $html, $this, [
            'style_type' => 'custom',
        ]);
    }

    private function render_custom_contact_item(int $listing_id, array $field): string
    {
        $field_id = isset($field['field_id']) ? sanitize_key((string) $field['field_id']) : '';
        if ($field_id === '') return '';

        $value = get_post_meta($listing_id, 'lsd_' . $field_id, true);
        if (trim((string) $value) === '') return '';

        $icon = $this->get_repeater_icon($field);
        $name = $this->get_repeater_field_name($field_id, $field);
        $display_name = !empty($field['field_display_name']);

        $html = '<li>';

        if ($icon !== '')
        {
            $html .= '<i class="' . esc_attr($icon) . '"></i> ';
        }

        if ($display_name)
        {
            $html .= '<span class="lsd-contact-name">' . esc_html($name) . ': </span>';
        }

        $html .= '<span class="lsd-contact-value">' . $this->format_contact_value($field_id, $value, $listing_id) . '</span>';
        $html .= '</li>';

        return $html;
    }

    private function get_repeater_icon(array $field): string
    {
        $icon = $field['field_icon'] ?? '';

        if (is_array($icon) && isset($icon['value']))
        {
            $icon = $icon['value'];
        }

        return trim((string) $icon);
    }

    private function get_repeater_field_name(string $field_id, array $field): string
    {
        $custom_display_name = isset($field['custom_display_name']) ? trim((string) $field['custom_display_name']) : '';

        if ($custom_display_name !== '')
        {
            return $custom_display_name;
        }

        return ucfirst(str_replace('_', ' ', $field_id));
    }

    private function format_contact_value(string $field_id, $value, int $listing_id): string
    {
        $value = trim((string) $value);
        $listing = esc_attr($listing_id);

        if (LSD_Base::is_url($value))
        {
            $action = $field_id === 'website' ? 'website_click' : ($field_id === 'whatsapp' ? 'whatsapp_click' : '');
            $tracking = $action !== '' ? ' data-lsd-stats-action="' . $action . '" data-lsd-stats-listing="' . $listing . '"' : '';
            return '<a class="lsd-contact-value-link"' . $tracking . ' href="' . esc_url($value) . '" target="_blank" rel="noopener noreferrer">' . esc_html(LSD_Base::remove_protocols($value)) . '</a>';
        }

        if (is_email($value))
        {
            return '<a class="lsd-contact-value-link" data-lsd-stats-action="email_click" data-lsd-stats-listing="' . $listing . '" href="mailto:' . esc_attr($value) . '">' . esc_html($value) . '</a>';
        }

        if ($field_id === 'phone')
        {
            return '<a class="lsd-contact-value-link" data-lsd-stats-action="phone_click" data-lsd-stats-listing="' . $listing . '" href="tel:' . esc_attr($this->normalize_phone($value)) . '">' . esc_html($value) . '</a>';
        }

        if ($field_id === 'whatsapp')
        {
            $tel = $this->normalize_phone($value);

            return '<a class="lsd-contact-value-link" data-lsd-stats-action="whatsapp_click" data-lsd-stats-listing="' . $listing . '" href="https://wa.me/' . esc_attr($tel) . '" target="_blank" rel="noopener noreferrer">' . esc_html($value) . '</a>';
        }

        return esc_html($value);
    }

    private function normalize_phone(string $value): string
    {
        return str_replace([' ', '-', '(', ')', '+'], '', $value);
    }

    private function get_contact_fields(): array
    {
        return [
            'email' => [
                'value' => '',
                'icon'  => 'fas fa-envelope',
            ],
            'phone' => [
                'value' => '',
                'icon'  => 'fas fa-phone',
            ],
            'website' => [
                'value' => '',
                'icon'  => 'fas fa-globe',
            ],
            'contact_address' => [
                'value' => '',
                'icon'  => 'fas fa-map-marker-alt',
            ],
        ];
    }

    private function get_contact_field_options(): array
    {
        $options = [];

        foreach ($this->get_all_contact_fields() as $key => $data)
        {
            $options[$key] = ucfirst(str_replace('_', ' ', $key));
        }

        return $options;
    }

    private function get_default_repeater_items(): array
    {
        $items = [];

        foreach ($this->get_all_contact_fields() as $key => $data)
        {
            $items[] = [
                'field_id'            => $key,
                'field_icon'          => $data['icon'] ?? '',
                'field_display_name'  => '0',
                'custom_display_name' => '',
            ];
        }

        return $items;
    }

    private function get_all_contact_fields(): array
    {
        $fields = $this->get_contact_fields();

        if (LSD_Components::socials())
        {
            foreach (LSD_Options::socials() as $key => $value)
            {
                $fields[$key] = [
                    'value' => $value,
                    'icon'  => $this->get_share_icon($key),
                ];
            }
        }

        return $fields;
    }

    private function get_share_icon($key): string
    {
        $icons = [
            'facebook'  => 'fab fa-facebook',
            'twitter'   => 'fa fa-times',
            'instagram' => 'fab fa-instagram',
            'linkedin'  => 'fab fa-linkedin',
            'pinterest' => 'fab fa-pinterest',
            'whatsapp'  => 'fab fa-whatsapp',
            'youtube'   => 'fab fa-youtube',
            'tiktok'    => 'fab fa-tiktok',
            'telegram'  => 'fab fa-telegram',
        ];

        return $icons[$key] ?? 'fas fa-share-alt';
    }
}
