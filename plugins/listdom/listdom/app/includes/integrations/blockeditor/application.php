<?php

/** Dynamic application blocks backed by Listdom's existing shortcode renderers. */
class LSD_Integrations_Blockeditor_Application
{
    private LSD_Controls_Registry $registry;
    private LSD_Controls_Settings $settings;

    private function __construct()
    {
        $this->registry = LSD_Controls::registry();
        $this->settings = new LSD_Controls_Settings($this->registry, [LSD_Controls_Mapping::class, 'for_control']);
    }

    public static function definitions(): array
    {
        $application = new self();
        $generator = new LSD_Controls_Generator_Gutenberg($application->registry);
        $defaults = [
            'category' => 'listdom', 'attributes' => [],
            'supports' => ['html' => false, 'customClassName' => true],
            'editor_style' => 'lsd-blockeditor', 'editor_dependencies' => ['lsd-blockeditor-app'],
        ];
        $editor = [
            'type' => 'application', 'panel' => esc_html__('Listdom Settings', 'listdom'), 'controls' => [],
            'searchLabel' => esc_html__('Saved Search Form', 'listdom'),
            'searchPrompt' => esc_html__('Select a search form', 'listdom'),
            'searchLoading' => esc_html__('Loading saved search forms…', 'listdom'),
            'searchUnavailable' => esc_html__('Saved search forms could not be loaded.', 'listdom'),
        ];
        $definitions = [];
        foreach (self::blocks() as $kind => $block)
        {
            if (!empty($block['optional']) && !$application->available($block, true)) continue;
            $definition = $defaults + [
                'name' => 'listdom/' . $kind, 'title' => $block['title'], 'icon' => $block['icon'],
                // Capture the kind because WordPress before 5.5 supplies no WP_Block argument.
                'render_callback' => static function ($attributes) use ($application, $kind, $block): string
                {
                    return $application->render($kind, $block, is_array($attributes) ? $attributes : []);
                },
                'editor' => $editor + ['kind' => $kind, 'preview' => $block['preview'], 'message' => esc_html($block['message']),
                    'missing' => esc_html($block['missing'] ?? '')],
            ];
            if (!empty($block['styles']))
            {
                $definition['canonicalStyleAttachment'] = 'existing';
                $definition['canonicalBreakpoints'] = ['tablet' => 1024, 'phone' => 768];
            }
            $definition = $generator->attach($block['canonical'], $definition);
            // Distinguish an explicit Show All choice from older blocks that only saved terms.
            if ($block['renderer'] === 'terms')
                $definition['attributes']['lsd_uwcs_' . $block['canonical'] . '_source']['default'] = 'manual';
            $definitions[] = $definition;
        }
        return $definitions;
    }

    private static function blocks(): array
    {
        $blocks = [
            'search' => [
                'renderer' => 'search', 'preview' => 'live',
                'title' => esc_html__('Listdom Search', 'listdom'),
                'icon' => 'search',
                'styles' => true,
                'message' => __('Select a saved Listdom search form.', 'listdom'),
                'missing' => __('This search form is no longer available. Select another form.', 'listdom'),
            ],
            'add-listing' => [
                'optional' => true,
                'title' => esc_html__('Listdom Add Listing', 'listdom'),
                'icon' => 'plus-alt2',
                'message' => __('The add listing form appears on the published page.', 'listdom'),
            ],
            'dashboard' => [
                'renderer' => 'dashboard',
                'title' => esc_html__('Listdom Dashboard', 'listdom'),
                'icon' => 'dashboard',
                'styles' => true,
                'message' => __('The dashboard appears on the published page for permitted users.', 'listdom'),
            ],
            'auth' => [
                'renderer' => 'auth',
                'title' => esc_html__('Listdom Authentication', 'listdom'),
                'icon' => 'admin-users',
                'canonical' => 'authentication',
                'styles' => true,
                'message' => __('The login and registration forms appear on the published page.', 'listdom'),
            ],
            'profile' => [
                'title' => esc_html__('Listdom Profile', 'listdom'),
                'icon' => 'id',
                'styles' => true,
                'message' => __('The relevant user profile appears on the published page.', 'listdom'),
            ],
            'checkout' => [
                'title' => esc_html__('Listdom Checkout', 'listdom'),
                'icon' => 'cart',
                'message' => __('Checkout appears on the published page when a cart is available.', 'listdom'),
            ],
            'order-summary' => [
                'renderer' => 'invoice',
                'title' => esc_html__('Listdom Order Summary', 'listdom'),
                'icon' => 'media-document',
                'message' => __('The order summary appears on the published page after checkout.', 'listdom'),
            ],
            'simple-map' => [
                'renderer' => 'map', 'preview' => 'live', 'class' => LSD_Shortcodes_Simplemap::class,
                'title' => esc_html__('Listdom Simple Map', 'listdom'),
                'icon' => 'location-alt',
                'message' => __('The configured map appears on the published page.', 'listdom'),
            ],
        ];

        // Later blocks use live REST previews and their original empty-output fallback.
        $live = [
            'shortcode' => [
                'renderer' => 'listing', 'tag' => 'listdom', 'checkShortcode' => false,
                'title' => esc_html__('Listdom Shortcode', 'listdom'),
                'icon' => 'shortcode',
                'message' => __('Select a saved Listdom shortcode.', 'listdom'),
            ],
            'category' => [
                'renderer' => 'terms', 'tag' => 'listdom_category',
                'title' => esc_html__('Listdom Category', 'listdom'),
                'icon' => 'category',
                'message' => __('Categories appear on the published page.', 'listdom'),
            ],
            'feature' => [
                'renderer' => 'terms', 'tag' => 'listdom_feature',
                'title' => esc_html__('Listdom Feature', 'listdom'),
                'icon' => 'yes-alt',
                'message' => __('Features appear on the published page.', 'listdom'),
            ],
            'label' => [
                'renderer' => 'terms', 'tag' => 'listdom_label',
                'title' => esc_html__('Listdom Label', 'listdom'),
                'icon' => 'tag',
                'message' => __('Labels appear on the published page.', 'listdom'),
            ],
            'location' => [
                'renderer' => 'terms', 'tag' => 'listdom_location',
                'title' => esc_html__('Listdom Location', 'listdom'),
                'icon' => 'location',
                'message' => __('Locations appear on the published page.', 'listdom'),
            ],
            'tag' => [
                'renderer' => 'terms', 'tag' => 'listdom_tag',
                'title' => esc_html__('Listdom Tag', 'listdom'),
                'icon' => 'tag',
                'message' => __('Tags appear on the published page.', 'listdom'),
            ],
            'users' => [
                'renderer' => 'users',
                'title' => esc_html__('Users Profile Grid/List', 'listdom'),
                'icon' => 'groups',
                'message' => __('Users appear on the published page.', 'listdom'),
            ],
            'pricing-cards' => [
                'renderer' => 'pricing', 'class' => \LSDPACSUB\Shortcode::class, 'optional' => true,
                'title' => esc_html__('Membership Pricing Cards', 'listdom'),
                'icon' => 'grid-view',
                'canonical' => 'pricingcards',
                'message' => __('Membership pricing appears on the published page.', 'listdom'),
            ],
            'pricing-comparison' => [
                'renderer' => 'pricing', 'class' => \LSDPACSUB\Shortcode::class, 'optional' => true,
                'defaults' => ['show_comparison' => true, 'show_available' => false],
                'title' => esc_html__('Membership Pricing Comparison', 'listdom'),
                'icon' => 'table-col-after',
                'canonical' => 'pricingcomparison',
                'message' => __('Membership pricing appears on the published page.', 'listdom'),
            ],
        ];

        foreach ($live as $kind => $block)
            $blocks[$kind] = $block + ['preview' => 'rest', 'empty' => __('No content is available for this block.', 'listdom'), 'fallbackClass' => false];
        foreach ($blocks as $kind => &$block)
            $block += ['canonical' => $kind, 'tag' => 'listdom-' . $kind, 'renderer' => null,
                'preview' => 'message', 'empty' => '', 'fallbackClass' => true];
        unset($block);
        return $blocks;
    }

    public static function searches(): array
    {
        $posts = get_posts([
            'post_type' => LSD_Base::PTYPE_SEARCH,
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'orderby' => 'title',
            'order' => 'ASC',
            'no_found_rows' => true,
        ]);

        $searches = [];
        foreach ($posts as $post) $searches[] = ['id' => (int) $post->ID, 'title' => get_the_title($post)];
        return $searches;
    }

    private function render(string $kind, array $block, array $attributes): string
    {
        $preview = $this->preview($block);
        if (!$this->available($block)) return $preview ? $this->placeholder($block['empty'] ?: __('This Listdom feature is not available.', 'listdom')) : '';
        if ($preview && $block['preview'] === 'message') return $this->placeholder($block['message']);

        $values = $this->values($block, $attributes);
        $styles = wp_styles()->queue;
        $level = ob_get_level();
        ob_start();
        try
        {
            $html = $block['renderer'] ? $this->{$block['renderer']}($block, $values, $preview) : $this->shortcode($block);
            $html = (string) ob_get_contents() . (string) $html;
        }
        finally
        {
            // Shortcodes and add-ons may throw after starting their own buffers.
            while (ob_get_level() > $level) ob_end_clean();
        }

        if (trim($html) === '') return $preview && $block['empty'] !== '' ? $this->placeholder($block['empty']) : '';

        if ($preview) return $html;
        return LSD_Integrations_Blockeditor_Assets::frontend($styles) . '<div ' . $this->wrapper($kind, $block, $attributes, $values) . '>' . $html . '</div>';
    }

    private function available(array $block, bool $registration = false): bool
    {
        // Older add-ons may expose their shortcode class without canonical definitions.
        if (!empty($block['optional']) && !isset($this->registry->widgets()[$block['canonical']])) return false;
        if (isset($block['class'])) return class_exists($block['class']) && ($registration || method_exists($block['class'], 'output'));

        // The saved-shortcode block has always delegated availability to do_shortcode().
        if (isset($block['checkShortcode']) && !$block['checkShortcode']) return true;
        return shortcode_exists($block['tag']);
    }

    private function preview(array $block): bool
    {
        if (defined('REST_REQUEST') && REST_REQUEST && !empty($_REQUEST['lsd_editor_preview'])) return true;
        if ($block['preview'] === 'rest' || !is_admin() || !function_exists('get_current_screen')) return false;
        $screen = get_current_screen();
        return $screen && method_exists($screen, 'is_block_editor') && $screen->is_block_editor();
    }

    private function values(array $block, array $attributes): array
    {
        if (!$block['renderer']) return [];
        if ($block['renderer'] === 'dashboard')
            return LSD_Controls_Block_Dashboard::saved_options($this->registry, $attributes, $this->settings);

        // Keep absence distinct from defaults, including Style controls that govern markup.
        $values = [];
        $styles = in_array($block['renderer'], ['auth', 'pricing'], true);
        $read = $this->settings->read($block['canonical'], 'block', $attributes);
        foreach ($this->registry->get($block['canonical'])['controls'] as $control)
        {
            $id = $control['id'];
            $entry = $read[$id];
            if (!in_array($entry['presence'], ['explicit', 'empty'], true)) continue;
            if ($control['scope'] !== 'content' && !$styles) continue;
            if ($control['scope'] === 'content' && $block['renderer'] !== 'pricing'
                && !$this->registry->control_available($block['canonical'], $id, 'block')) continue;
            $values[$id] = $entry['value'];
        }
        return $values;
    }

    private function shortcode(array $block, array $options = []): string
    {
        $parts = [];
        foreach ($options as $key => $value) $parts[] = $key . '="' . esc_attr((string) $value) . '"';
        return do_shortcode('[' . $block['tag'] . ($parts ? ' ' . implode(' ', $parts) : '') . ']');
    }

    private function search(array $block, array $values, bool $preview): string
    {
        $id = absint($values['search'] ?? 0);
        $search = $id ? get_post($id) : null;
        if ($search && $search->post_type === LSD_Base::PTYPE_SEARCH && $search->post_status === 'publish')
            return $this->shortcode($block, ['id' => $id]);
        return $preview ? $this->placeholder($id ? $block['missing'] : $block['message']) : '';
    }

    private function invoice(array $block, array $values): string
    {
        return $this->shortcode($block, ['invoice' => !isset($values['show_invoice']) || $values['show_invoice'] ? '1' : '0']);
    }

    private function listing(array $block, array $values): string
    {
        $id = absint($values['shortcode'] ?? 0);
        return $id ? $this->shortcode($block, ['id' => $id]) : '';
    }

    private function terms(array $block, array $values): string
    {
        $options = array_filter(array_intersect_key($values, array_flip([
            'style', 'limit', 'max_grid', 'grid', 'show_count', 'show_icon', 'orderby', 'order', 'hide_empty',
        ])), 'is_scalar');
        switch ($values['source'] ?? 'manual')
        {
            case 'manual':
                if (!empty($values['manual_terms'])) $options['ids'] = implode(',', array_map('absint', (array) $values['manual_terms']));
                break;
            case 'parent': $options['parent'] = absint($values['parent_id'] ?? 0); break;
            case 'search': $options['search'] = sanitize_text_field($values['search_keyword'] ?? ''); break;
        }
        return $this->shortcode($block, $options);
    }

    private function users(array $block, array $values): string
    {
        return $this->shortcode($block, [
            'style' => sanitize_key((string) ($values['style'] ?? 'list')),
            'limit' => max(1, (int) ($values['limit'] ?? 12)), 'columns' => max(1, (int) ($values['columns'] ?? 4)),
        ]);
    }

    private function pricing(array $block, array $values): string
    {
        return (string) (new \LSDPACSUB\Shortcode())->output($values + ($block['defaults'] ?? []));
    }

    private function auth(array $block, array $values): string
    {
        $options = array_filter(array_intersect_key($values, array_flip([
            'role', 'redirect', 'explicit_redirect', 'label', 'align', 'hover', 'role_tabs', 'role_tabs_labels', 'tabs_roles',
        ])), 'is_scalar');
        $options = ['layout' => ($values['layout'] ?? 'inline') === 'dropdown' ? 'dropdown' : 'inline',
            'show_security_link' => !empty($values['show_security_link'])] + $options;
        return (string) (new LSD_Shortcodes_Auth())->auth($options);
    }

    private function dashboard(array $block, array $values): string
    {
        if ($values) LSD_Payload::set('block_dashboard_options', $values);
        try { return $this->shortcode($block); }
        finally { if ($values) LSD_Payload::remove('block_dashboard_options'); }
    }

    private function map(array $block, array $values, bool $preview): string
    {
        $address = sanitize_text_field($values['map_address'] ?? '');
        $coordinates = isset($values['map_lat'], $values['map_lng'])
            && is_numeric($values['map_lat']) && is_numeric($values['map_lng']);
        if ($address === '' && !$coordinates) return '';
        $options = ['address' => $address, 'zoomlevel' => max(1, min(20, (int) ($values['map_zoom'] ?? 14)))];
        if ($coordinates) $options += ['lat' => (float) $values['map_lat'], 'lng' => (float) $values['map_lng']];
        return $preview ? $this->map_preview($options) : (string) (new LSD_Shortcodes_Simplemap())->output($options);
    }

    private function wrapper(string $kind, array $block, array $attributes, array $values): string
    {
        $class = 'wp-block-listdom-' . $kind . ' wui';
        if ($block['renderer'] === 'auth')
        {
            if (!empty($values['form_show_icons'])) $class .= ' lsd-auth-field-icons';
            if (!empty($values['form_row_gap']) || !empty($values['form_column_gap']) || !empty($values['form_columns']))
                $class .= ' lsd-auth-form-layout';
        }
        if (!empty($attributes['lsdCanonicalClass'])) $class .= ' ' . sanitize_html_class($attributes['lsdCanonicalClass']);
        $wrapper = ['class' => $class];
        if ($block['renderer'] === 'dashboard')
        {
            $widths = [];
            foreach (['sidebar_width' => ['--lsd-fe-dashboard-sidebar-width', 200, 350],
                'sidebar_collapsed_width' => ['--lsd-fe-dashboard-sidebar-collapsed-width', 50, 80]] as $control => $rule)
            {
                $value = $values[$control] ?? null;
                if (!is_scalar($value) || !preg_match('/^(\d{2,3})(?:px)?$/', (string) $value, $match)) continue;
                $widths[] = $rule[0] . ':' . max($rule[1], min($rule[2], (int) $match[1])) . 'px';
            }
            if ($widths) $wrapper['style'] = implode(';', $widths);
        }
        if (function_exists('get_block_wrapper_attributes')) return get_block_wrapper_attributes($wrapper);
        if ($block['fallbackClass'] && !empty($attributes['className'])) $wrapper['class'] .= ' ' . $attributes['className'];
        $parts = [];
        foreach ($wrapper as $key => $value) $parts[] = $key . '="' . esc_attr($value) . '"';
        return implode(' ', $parts);
    }

    private function placeholder(string $message): string
    {
        return '<div class="lsd-listing-block-placeholder">' . esc_html($message) . '</div>';
    }

    private function map_preview(array $atts): string
    {
        // Use the shortcode's location rules for the editor marker.
        if (isset($atts['lat'], $atts['lng']))
        {
            $lat = $atts['lat'];
            $lng = $atts['lng'];
        }
        else
        {
            $geopoint = (new LSD_Main())->geopoint($atts['address']);
            if (!isset($geopoint[0], $geopoint[1]) || !is_numeric($geopoint[0]) || !is_numeric($geopoint[1]))
                return $this->placeholder(__("The marker location couldn't find. Please specify address or lat/lng parameters.", 'listdom'));

            $lat = (float) $geopoint[0];
            $lng = (float) $geopoint[1];
        }

        $provider = LSD_Map_Provider::def();
        $class = $provider === LSD_MP_GOOGLE ? 'lsd-listing-googlemap' : 'lsd-listing-leaflet';

        return '<div class="' . esc_attr($class) . '" data-lsd-simple-map-preview="1"'
            . ' data-provider="' . esc_attr($provider) . '"'
            . ' data-lat="' . esc_attr($lat) . '" data-lng="' . esc_attr($lng) . '"'
            . ' data-zoom="' . esc_attr($atts['zoomlevel']) . '">'
            . '<div class="lsd-map-canvas"></div></div>';
    }
}
