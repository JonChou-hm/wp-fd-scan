<?php

class LSD_Template_Elements_Image extends LSD_Template
{
    public function __construct($settings = [])
    {
        $this->key            = 'image';
        $this->label          = $this->label();
        $this->category       = 'media';
        $this->template_types = ['single_listing', 'listing_card', 'info_window'];
        $this->icon           = self::icons($this->key);

        parent::__construct($settings);
    }

    protected function label()
    {
        return esc_html__('Listing Image', 'listdom');
    }

    public function controls(): void
    {
        $this->register_widget('image');
    }

    public function render(array $args = []): string
    {
        $listing_id = isset($args['listing_id']) ? (int) $args['listing_id'] : 0;
        if (!$listing_id) return '';

        // Get Image Settings
        $settings = isset($args['settings']) && is_array($args['settings']) ? $args['settings'] : [];
        $content_settings = isset($settings['content']) && is_array($settings['content']) ? $settings['content'] : [];
        $style_settings = isset($settings['style']) && is_array($settings['style']) ? $settings['style'] : [];

        $link_method = $content_settings['link_method'] ?? 'normal';
        $resolution_size = $style_settings['image_resolution'] ?? 'medium';
        $image_class = !empty($style_settings['image_width']) ? ' lsdtb-card-image-custom-width' : '';

        // Get Overlay Content
        $top_left = $this->selected_position_modules($content_settings, 'top_left');
        $top_right = $this->selected_position_modules($content_settings, 'top_right');
        $bottom_left = $this->selected_position_modules($content_settings, 'bottom_left');
        $bottom_right = $this->selected_position_modules($content_settings, 'bottom_right');

        $listing = new LSD_Entity_Listing($listing_id);

        $top_left_html = $this->get_modules_output($listing, 'top-left', $top_left);
        $top_right_html = $this->get_modules_output($listing, 'top-right', $top_right);
        $bottom_left_html = $this->get_modules_output($listing, 'bottom-left', $bottom_left);
        $bottom_right_html = $this->get_modules_output($listing, 'bottom-right', $bottom_right);

        // Render Image
        $output = '<div class="lsd-template-element-image lsdtb-card-image' . $image_class . '">'
            . $listing->get_cover_image($resolution_size, $link_method)
            . '<div class="lsdtb-card-image-overlay">
                <div class="lsdtb-card-image-overlay-top-left">' . LSD_Kses::full($top_left_html) . '</div>
                <div class="lsdtb-card-image-overlay-top-right">' . LSD_Kses::full($top_right_html) . '</div>
                <div class="lsdtb-card-image-overlay-bottom-left">' . LSD_Kses::full($bottom_left_html) . '</div>
                <div class="lsdtb-card-image-overlay-bottom-right">' . LSD_Kses::full($bottom_right_html) . '</div>
            </div>
        </div>';

        return apply_filters('lsd_template_element_image_output', $output, $this, $args);
    }

    private function modules(): array
    {
        return apply_filters('lsdtb_image_modules', [
            'availability' => esc_html__('Working Hours', 'listdom'),
            'labels'       => esc_html__('Labels', 'listdom'),
            'owner'        => esc_html__('Owner', 'listdom'),
            'categories'   => esc_html__('Categories', 'listdom'),
            'price'        => esc_html__('Price', 'listdom'),
            'locations'    => esc_html__('Locations', 'listdom'),
            'share'        => esc_html__('Share', 'listdom'),
            'tags'         => esc_html__('Tags', 'listdom'),
        ]);
    }

    private function module_condition(string $module): array
    {
        return [
            'relation'     => 'OR',
            'top_left'     => [$module],
            'top_right'    => [$module],
            'bottom_left'  => [$module],
            'bottom_right' => [$module],
        ];
    }

    private function any_module_condition(): array
    {
        return [
            'relation'     => 'OR',
            'top_left'     => array_keys($this->modules()),
            'top_right'    => array_keys($this->modules()),
            'bottom_left'  => array_keys($this->modules()),
            'bottom_right' => array_keys($this->modules()),
        ];
    }

    private function selected_position_modules(array $content_settings, string $position): array
    {
        return isset($content_settings[$position]) && is_array($content_settings[$position])
            ? array_values(array_filter(array_map('sanitize_key', $content_settings[$position])))
            : [];
    }

    private function selected_modules(array $content_settings): array
    {
        $positions = ['top_left', 'top_right', 'bottom_left', 'bottom_right'];
        $modules = [];

        foreach ($positions as $position)
        {
            foreach ($this->selected_position_modules($content_settings, $position) as $module)
            {
                $modules[$module] = $module;
            }
        }

        return array_values($modules);
    }

    private function has_module(array $content_settings, string $module): bool
    {
        return in_array($module, $this->selected_modules($content_settings), true);
    }

    private function get_modules_output(LSD_Entity_Listing $listing, string $position, array $modules = []): string
    {
        // Get Content Values
        $settings = $this->settings;

        $content_settings = isset($settings['content']) && is_array($settings['content']) ? $settings['content'] : [];
        $style_settings = isset($settings['style']) && is_array($settings['style']) ? $settings['style'] : [];
        $output = '';

        // Render each selected overlay module.
        foreach ($modules as $module)
        {
            $module = sanitize_key((string) $module);
            if ($module === '') continue;

            $module_output = '';

            if ($module === 'availability')
            {
                $module_output .= $listing->get_availability(true);
            }
            else if ($module === 'labels')
            {
                $default_colors = $content_settings['labels_default_colors'] ?? $content_settings['default_colors'] ?? 1;
                $labels = $listing->get_labels('tags', true, (int) $default_colors === 1);

                if (trim($labels))
                {
                    $module_output .= '<div class="lsdtb-labels-module">' . $labels . '</div>';
                }
            }
            else if ($module === 'tags')
            {
                $tags = $listing->get_tags();
                $module_output .= trim($tags) ? '<div class="lsdtb-tags-module">' . $tags . '</div>' : '';
            }
            else if ($module === 'owner')
            {
                $module_output .= $listing->get_owner('image-name');
            }
            else if ($module === 'share')
            {
                $module_output .= $listing->get_share_buttons();
            }
            else if ($module === 'categories')
            {
                $module_output .= $this->get_categories_module_output($listing, $content_settings, $style_settings);
            }
            else if ($module === 'price')
            {
                $price = $listing->get_price(true);
                $module_output .= trim($price) ? '<div class="lsdtb-price-module lsd-color-m-bg ' . LSD_Color::text_class() . '">' . $price . '</div>' : '';
            }
            else if ($module === 'locations')
            {
                $module_output .= $listing->get_locations();
            }
            else
            {
                $module_output .= apply_filters('lsdtb_image_module_output', '', $module, $listing, $position, $modules);
            }

            if (trim($module_output) !== '')
            {
                $output .= '<div class="lsdtb-card-image-module lsdtb-card-image-module-' . sanitize_html_class($module) . '">' . $module_output . '</div>';
            }
        }

        return (string) apply_filters('lsdtb_image_modules_output', $output, $listing, $position, $modules);
    }

    private function get_categories_module_output(LSD_Entity_Listing $listing, array $content_settings, array $style_settings): string
    {
        $multiple = apply_filters('lsd_listing_display_multiple_categories', false);

        $display_name = !isset($style_settings['categories_display_name'])
            || $style_settings['categories_display_name'] === '1'
            || $style_settings['categories_display_name'] === 1;

        $display_icon = !empty($style_settings['categories_display_icon']);

        $default_colors = $content_settings['categories_default_colors'] ?? $content_settings['default_colors'] ?? 1;
        $show_color = (int) $default_colors === 1;

        $categories = $listing->get_categories([
            'show_color'          => $show_color,
            'multiple_categories' => $multiple,
            'display_name'        => $display_name,
            'display_icon'        => $display_icon,
        ]);

        return trim($categories) ? '<div class="lsdtb-categories-module">' . $categories . '</div>' : '';
    }

    private function get_image_sizes(): array
    {
        $sizes = get_intermediate_image_sizes();
        $options = [];

        foreach ($sizes as $size)
        {
            $label = ucwords(str_replace(['-', '_'], ' ', $size));
            $options[$size] = $label;
        }

        $options['full'] = esc_html__('Full', 'listdom');

        return $options;
    }
}
