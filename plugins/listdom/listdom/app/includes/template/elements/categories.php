<?php

class LSD_Template_Elements_Categories extends LSD_Template
{
    public function __construct($settings = [])
    {
        $this->key            = 'categories';
        $this->label          = $this->label();
        $this->category       = 'taxonomies';
        $this->template_types = ['single_listing', 'listing_card', 'info_window',];
        $this->icon           = self::icons($this->key);

        parent::__construct($settings);
    }

    protected function label()
    {
        return esc_html__('Listing Categories', 'listdom');
    }

    public function controls(): void
    {
        $this->register_widget('categories');
    }

    /**
     * Render the element on frontend.
     *
     * @param array $args
     * @return string
     */
    public function render(array $args = []): string
    {
        $listing_id = isset($args['listing_id']) ? (int) $args['listing_id'] : 0;

        $settings         = isset($args['settings']) && is_array($args['settings']) ? $args['settings'] : [];

        if (!$listing_id) return '';

        $content_settings = isset($settings['content']) && is_array($settings['content']) ? $settings['content'] : [];
        $enable_link  = isset($content_settings['enable_link']) ? (int) $content_settings['enable_link'] : 1;
        $multiple     = isset($content_settings['multiple_categories']) ? (int) $content_settings['multiple_categories']
            : (isset($content_settings['multiple']) ? (int) $content_settings['multiple'] : 1);
        $has_color_method = array_key_exists('color_method', $content_settings);
        $color_method = $has_color_method ? sanitize_key((string) $content_settings['color_method']) : 'bg';
        $display_icon = isset($content_settings['display_icon']) ? (int) $content_settings['display_icon'] : 0;
        $display_name = isset($content_settings['display_name']) ? (int) $content_settings['display_name'] : 1;
        $default_colors = $content_settings['default_colors'] ?? null;
        $show_color = $default_colors !== null ? (int) $default_colors : (int) ($content_settings['show_color'] ?? 1);

        // Get categories
        $terms = [];

        if ($multiple)
        {
            // All categories
            $terms = wp_get_post_terms($listing_id, LSD_Base::TAX_CATEGORY);
        } else
        {
            // Primary category via entity (if available)
            $entity  = new LSD_Entity_Listing($listing_id);
            $primary = $entity->get_data_category();

            if ($primary instanceof WP_Term)
            {
                $terms = [$primary];
            }
            elseif (!empty($primary))
            {
                $term_obj = get_term($primary, LSD_Base::TAX_CATEGORY);
                if ($term_obj && !is_wp_error($term_obj)) $terms = [$term_obj];
            }
        }

        if (empty($terms)) return '';

        $items = [];

        foreach ($terms as $term)
        {
            if (!$term instanceof WP_Term) continue;

            $icon_html = '';
            if ($display_icon) $icon_html = LSD_Taxonomies::icon($term->term_id);

            $name_html = $display_name ? esc_html($term->name) : '';

            $style_string = $show_color && in_array($color_method, ['bg', 'text'], true)
                ? LSD_Element_Categories::styles($term->term_id, $color_method)
                : '';
            $style_attribute = $style_string !== '' ? ' ' . $style_string : '';

            if ($enable_link)
            {
                $url   = get_term_link($term->term_id);
                $inner = '<a href="' . esc_url($url) . '"' . $style_attribute . ' ' . lsd_schema()->category() . '>' . $icon_html . $name_html . '</a>';
            }
            else
            {
                $inner = '<span class="lsd-single-term"' . $style_attribute . ' ' . lsd_schema()->category() . '>' . $icon_html . $name_html . '</span>';
            }

            $items[] = '<span class="lsd-template-element-category-item"' . $style_attribute . '>' . $inner . '</span>';
        }

        if (empty($items)) return '';

        $output  = '<div class="lsd-template-element-categories lsdtb-card-categories">';
        $output .= implode(' ', $items);
        $output .= '</div>';

        return apply_filters('lsd_template_element_categories_output', $output, $this, $args);
    }

}
