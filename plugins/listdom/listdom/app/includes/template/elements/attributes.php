<?php

class LSD_Template_Elements_Attributes extends LSD_Template
{
    public function __construct($settings = [])
    {
        $this->key            = 'attributes';
        $this->label          = $this->label();
        $this->category       = 'advanced';
        $this->template_types = ['single_listing', 'listing_card', 'info_window'];
        $this->icon           = self::icons($this->key);

        parent::__construct($settings);
    }

    protected function label()
    {
        return esc_html__('Listing Custom Fields', 'listdom');
    }

    public function controls(): void
    {
        $this->register_widget('attributes');
    }

    public function render(array $args = []): string
    {
        $listing_id = isset($args['listing_id']) ? (int) $args['listing_id'] : 0;
        if (!$listing_id) return '';

        $settings = isset($args['settings']) && is_array($args['settings']) ? $args['settings'] : [];
        $content_settings = isset($settings['content']) && is_array($settings['content']) ? $settings['content'] : [];
        $values = (new LSD_Controls_Adapter_Template(LSD_Controls::registry()))
            ->contents('attributes', $settings);
        $hide_empty = $values['hide_empty'] ?? true;
        $show_separators = $values['show_separators'] ?? true;
        $layout = $values['attribute_layout'] ?? 'column';
        if (!in_array($layout, ['column', 'row', 'table'], true)) $layout = 'column';
        $fields = isset($content_settings['fields']) && is_array($content_settings['fields']) ? $content_settings['fields'] : [];

        $listing_attributes = get_post_meta($listing_id, 'lsd_attributes', true);
        if (!is_array($listing_attributes)) $listing_attributes = [];
        if (!count($fields) || (!count($listing_attributes) && $hide_empty)) return '';

        $show_icons = !empty($content_settings['show_icons']);
        $show_attribute_title = !isset($content_settings['show_attribute_title']) || !empty($content_settings['show_attribute_title']);

        $output = '';
        foreach ($fields as $field)
        {
            $field_id = $field['field_id'] ?? '';
            if ($field_id === '') continue;

            if (!is_numeric($field_id)) $term = get_term_by('slug', $field_id, LSD_Base::TAX_ATTRIBUTE);
            else $term = get_term($field_id);

            if (!isset($term->term_id) || $term->taxonomy !== LSD_Base::TAX_ATTRIBUTE) continue;

            $att = new LSD_Entity_Attribute($term->term_id);

            $raw_value = $listing_attributes[$term->slug] ?? '';
            $value = $att->render($raw_value, ['listing_id' => $listing_id]);

            $has_value = trim((string) $value) !== '';
            if ($att->type === 'url') $has_value = trim((string) $raw_value) !== '';
            if (!$has_value && $hide_empty) continue;

            $icon = '';
            if ($show_icons)
            {
                $global_icon = !empty($field['field_global_icon']);
                if ($global_icon) $icon = LSD_Kses::element($att->icon());
                else
                {
                    $icon_class = $field['field_icon'] ?? '';
                    if (is_array($icon_class) && isset($icon_class['value'])) $icon_class = $icon_class['value'];
                    if (trim((string) $icon_class) !== '') $icon = '<i class="lsd-icon ' . esc_attr($icon_class) . '"></i>';
                }
            }

            $display_name = !empty($field['field_display_name']) && $show_attribute_title;
            $name = $display_name ? esc_html($term->name) . ($show_separators ? ': ' : '') : '';

            $display_value = $value;
            if ($att->type === 'url')
            {
                $link_url = trim((string) $raw_value);
                $label = get_term_meta($term->term_id, 'lsd_link_label', true);
                $link_text = trim($label) === '' ? $link_url : $label;

                $display_value_enabled = !isset($field['field_display_value']) || !empty($field['field_display_value']);
                $display_value = $display_value_enabled ? '<a href="' . esc_attr($link_url) . '">' . esc_html($link_text) . '</a>' : '';

                $link_icon = !empty($field['field_link_icon']);
                if ($link_icon && trim($icon) !== '' && $link_url !== '')
                {
                    $icon = '<a href="' . esc_attr($link_url) . '">' . $icon . '</a>';
                }

                $link_name = !empty($field['field_link_name']);
                if ($link_name && $name !== '' && $link_url !== '')
                {
                    $name_text = esc_html($term->name);
                    $name = '<a href="' . esc_attr($link_url) . '">' . $name_text . '</a>' . ($show_separators ? ': ' : '');
                }
            }
            else if (in_array($att->type, ['checkbox', 'dropdown'], true))
            {
                $items = $this->get_attribute_items($att->type, $raw_value);
                if (!count($items) && $hide_empty) continue;
                $display_value = $this->render_attribute_items($items);
            }

            $has_key = trim($icon . $name) !== '';
            $has_value_output = trim((string) $display_value) !== '';

            if (!$has_key && !$has_value_output) continue;

            $value_output = $has_value_output ? '<span class="lsdtb-attr-value">' . LSD_Kses::element($display_value) . '</span>' : '';

            // URL fields can also link through the icon or field name.
            $tracking = $att->type === 'url' ? ' data-lsd-stats-action="website_click" data-lsd-stats-listing="' . esc_attr($listing_id) . '"' : '';

            $output .= '<div class="lsdtb-attr lsdtb-attr-' . sanitize_html_class($att->type) . '"' . $tracking . ' ' . LSD_Entity_Attribute::schema($term->term_id) . '>
                <span class="lsdtb-attr-key">' . $icon . $name . '</span>
                ' . $value_output . '
            </div>';
        }

        if (trim($output) === '') return '';

        return '<div class="lsd-template-element-attributes lsdtb-card-attributes lsd-layout-' . esc_attr($layout) . '">' . $output . '</div>';
    }

    private function get_attribute_items(string $type, $raw_value): array
    {
        if ($type === 'checkbox')
        {
            if (is_array($raw_value)) $items = $raw_value;
            else $items = array_map('trim', explode(',', (string) $raw_value));
        }
        else
        {
            $items = is_array($raw_value) ? $raw_value : [(string) $raw_value];
        }

        $items = array_filter($items, function ($item)
        {
            return trim((string) $item) !== '';
        });

        return array_values($items);
    }

    private function render_attribute_items(array $items): string
    {
        $output = [];
        foreach ($items as $item)
        {
            $output[] = '<span class="lsdtb-attr-value-item">' . esc_html((string) $item) . '</span>';
        }

        return implode(' ', $output);
    }
}
