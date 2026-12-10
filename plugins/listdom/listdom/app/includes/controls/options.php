<?php

/** Runtime option sources shared by canonical controls. */
class LSD_Controls_Options
{
    /**
     * Resolve a legacy default that depends on the active WordPress site.
     *
     * @param string $provider
     */
    public static function runtime_default(string $provider)
    {
        if ($provider === 'listdom.display_multiple_categories')
            return function_exists('apply_filters') ? (bool) apply_filters('lsd_listing_display_multiple_categories', false) : false;

        throw new InvalidArgumentException('Unknown runtime default provider: ' . $provider . '.');
    }

    /**
     * Register shared control providers.
     *
     * @param LSD_Controls_Registry $registry Control registry.
     * @return void
     */
    public static function register(LSD_Controls_Registry $registry): void
    {
        foreach ([
            'wordpress.pages' => 'pages',
            'listdom.taxonomy_terms' => 'terms',
            'listdom.taxonomy_styles' => 'taxonomy_styles',
            'listdom.comparison_fields' => 'comparison_fields',
            'listdom.contact_fields' => 'contact_fields',
            'listdom.attribute_terms' => 'attribute_terms',
            'listdom.attribute_term_ids' => 'attribute_term_ids',
            'listdom.acf_fields' => 'acf_fields',
            'listdom.cta_actions' => 'cta_actions',
            'listdom.dashboard_menu' => 'dashboard_menu',
            'listdom.shortcodes' => 'shortcodes',
            'listdom.shortcodes.default' => 'shortcodes',
            'listdom.shortcodes.archive' => 'shortcodes',
            'listdom.link_methods' => 'link_methods',
            'listdom.image_modules' => 'image_modules',
            'wordpress.image_sizes' => 'image_sizes',
            'listdom.map_control_positions' => 'map_positions',
            'listdom.map_providers' => 'map_providers',
            'listdom.map_styles' => 'map_styles',
            'listdom.search_forms' => 'search_forms',
            'listdom.supported_roles' => 'supported_roles',
        ] as $id => $method) $registry->register_options($id, [self::class, $method]);
    }

    /**
     * List published page choices.
     *
     * @return array
     */
    public static function pages(): array
    {
        if (!function_exists('get_pages')) throw new LogicException('WordPress pages are unavailable.');
        $options = [];
        foreach (get_pages() as $page) $options[$page->ID] = $page->post_title;
        return $options;
    }

    public static function supported_roles(): array
    {
        return ['' => LSD_Controls_Labels::text(['text' => 'Default'])] + LSD_Roles::supported();
    }

    /**
     * Read ACF choices only when the optional addon APIs are available.
     *
     * @return array
     */
    public static function acf_fields(): array
    {
        if (!function_exists('acf_get_field_groups') || !function_exists('acf_get_fields') || !class_exists('LSD_Base')) return [];
        $options = [];
        foreach ((array) acf_get_field_groups(['post_type' => LSD_Base::PTYPE_LISTING, 'post_status' => 'publish']) as $group)
        {
            if (empty($group['key'])) continue;
            foreach ((array) acf_get_fields($group['key']) as $field)
            {
                if (!isset($field['name'], $field['label']) || in_array($field['type'] ?? '', ['tab', 'accordion', 'message'], true)) continue;
                $options[$field['name']] = $field['label'] . ' (' . $field['name'] . ')';
            }
        }
        return $options;
    }

    /**
     * List taxonomy terms.
     *
     * @param string $widget Widget ID.
     * @return array
     */
    public static function terms(string $widget): array
    {
        if (!function_exists('get_terms') || !function_exists('is_wp_error')) throw new LogicException('WordPress terms are unavailable.');
        if (!in_array($widget, ['category', 'feature', 'label', 'location', 'tag'], true)) throw new InvalidArgumentException('Unknown manual-term taxonomy: ' . $widget);
        $terms = get_terms(['taxonomy' => 'listdom-' . $widget, 'hide_empty' => false]);
        if (is_wp_error($terms)) throw new UnexpectedValueException('Unable to load manual terms for ' . $widget . '.');
        $options = [];
        foreach ($terms as $term) $options[$term->term_id] = $term->name;
        return $options;
    }

    /**
     * List taxonomy display styles.
     *
     * @param string $widget Widget ID.
     * @param string $control Canonical control.
     * @param array $args Builder arguments.
     * @return array
     */
    public static function taxonomy_styles(string $widget, string $control, array $args = []): array
    {
        $builder = $args['builder'] ?? '';
        if (!in_array($widget, ['category', 'feature', 'label', 'location', 'tag'], true)) return [];
        $styles = ['clean' => 'Clean', 'simple' => 'Simple'];
        if (in_array($widget, ['category', 'location'], true)) $styles['image'] = 'Image';
        if ($builder === 'elementor' && in_array($widget, ['category', 'location'], true)) $styles['image-center'] = 'Image Center';
        if ($widget === 'category') $styles['carousel'] = 'Carousel';
        $domain = $builder === 'elementor' ? 'listdom-elementor' : ($builder === 'bricks' ? 'listdom-bricks' : 'listdom');
        return LSD_Controls_Labels::options($styles, $domain);
    }

    /**
     * List supported link methods.
     *
     * @return array
     */
    public static function link_methods(): array
    {
        if (!class_exists('LSD_Base') || !method_exists('LSD_Base', 'get_listing_link_methods')) throw new LogicException('Listdom link methods are unavailable.');
        return LSD_Base::get_listing_link_methods();
    }

    /**
     * List map provider choices.
     *
     * @return array
     */
    public static function map_providers(): array
    {
        if (!class_exists('LSD_Map_Provider') || !method_exists('LSD_Map_Provider', 'get_providers')) throw new LogicException('Listdom map providers are unavailable.');
        return LSD_Map_Provider::get_providers();
    }

    /**
     * List map style choices.
     *
     * @return array
     */
    public static function map_styles(): array
    {
        if (!class_exists('LSD_Base') || !method_exists('LSD_Base', 'get_map_styles')) throw new LogicException('Listdom map styles are unavailable.');
        return LSD_Base::get_map_styles();
    }

    /**
     * List map marker positions.
     *
     * @return array
     */
    public static function map_positions(): array
    {
        if (!class_exists('LSD_Base') || !method_exists('LSD_Base', 'get_map_control_positions')) throw new LogicException('Listdom map control positions are unavailable.');
        return ['0' => LSD_Controls_Labels::text(['text' => 'Disabled'])] + (new LSD_Base())->get_map_control_positions();
    }

    /**
     * List registered image sizes.
     *
     * @return array
     */
    public static function image_sizes(): array
    {
        if (!function_exists('get_intermediate_image_sizes')) throw new LogicException('WordPress image sizes are unavailable.');
        $options = ['full' => LSD_Controls_Labels::text(['text' => 'Full Size'])];
        foreach (get_intermediate_image_sizes() as $size) $options[$size] = $size;
        return $options;
    }

    /**
     * List saved search forms.
     *
     * @param string $widget Widget ID.
     * @param string $control Canonical control.
     * @param array $args Builder arguments.
     * @return array
     */
    public static function search_forms(string $widget, string $control, array $args = []): array
    {
        if (!function_exists('get_posts') || !class_exists('LSD_Base')) throw new LogicException('Listdom search forms are unavailable.');
        $query = ['post_type' => LSD_Base::PTYPE_SEARCH, 'posts_per_page' => -1];
        if (($args['builder'] ?? '') === 'block')
        {
            $query += ['post_status' => 'publish', 'orderby' => 'title', 'order' => 'ASC', 'no_found_rows' => true];
        }
        $options = [];
        foreach (get_posts($query) as $post) $options[$post->ID] = $post->post_title;
        return $options;
    }

    /**
     * List registered shortcodes.
     *
     * @param string $widget Widget ID.
     * @param string $control Canonical control.
     * @param array $args Builder arguments.
     * @return array
     */
    public static function shortcodes(string $widget, string $control, array $args = []): array
    {
        if (!function_exists('get_posts') || !class_exists('LSD_Base')) throw new LogicException('Listdom shortcodes are unavailable.');
        $query = ['post_type' => LSD_Base::PTYPE_SHORTCODE, 'posts_per_page' => -1];
        if ($widget === 'related')
        {
            if (!class_exists('LSD_Skins') || !method_exists('LSD_Skins', 'get_listable_skins')) throw new LogicException('Archive skins are unavailable.');
            $query['meta_query'] = [[
                'key' => 'lsd_skin', 'value' => LSD_Skins::get_listable_skins(), 'compare' => 'IN',
            ]];
        }
        $options = [];
        if ($widget === 'franchise') $options[''] = LSD_Controls_Labels::text(['text' => 'Default', 'domain' => ($args['builder'] ?? '') === 'bricks' ? 'listdom-bricks' : 'listdom-elementor']);
        if ($widget === 'related') $options[''] = '-----';
        foreach (get_posts($query) as $post) $options[$post->ID] = $post->post_title;
        return $options;
    }

    /**
     * List dashboard menu choices.
     *
     * @param string $widget Widget ID.
     * @param string $control Canonical control.
     * @return array
     */
    public static function dashboard_menu(string $widget, string $control): array
    {
        $options = LSD_Controls_Labels::options([
            'manage' => 'Dashboard', 'form' => 'Add Listing', 'profile' => 'Profile', 'logout' => 'Logout',
        ], 'listdom-elementor', true);
        if (class_exists('LSD_Shortcodes_Dashboard') && method_exists('LSD_Shortcodes_Dashboard', 'menu_ids'))
        {
            $dashboard = new LSD_Shortcodes_Dashboard();
            foreach ($dashboard->menu_ids(true) as $key => $menu)
            {
                if (!isset($options[$key]) && is_array($menu)) $options[$key] = $menu['label'] ?? $key;
            }
        }
        if ($control === 'default_active_section') unset($options['logout']);
        return $options;
    }

    /**
     * Fill runtime-only native repeater choices without changing its saved row schema.
     *
     * @param string $provider
     * @param array $field
     * @param array $policy
     * @param array $settings
     * @return array
     */
    public static function native_fields(string $provider, array $field, array $policy, array $settings = []): array
    {
        // Add dashboard policy fields to the native repeater schema.
        if ($provider !== 'listdom.dashboard_menu_policy') throw new InvalidArgumentException('Unknown native field provider: ' . $provider . '.');
        if (empty($policy['roles']) || empty($policy['entitlement']) || !isset($field['fields']) || !is_array($field['fields']))
            throw new LogicException('Dashboard policy fields are missing from canonical registration metadata.');
        $fields = ['_id' => ['type' => 'hidden', 'tab' => 'content', 'name' => '_id', 'default' => '']];
        foreach ($field['fields'] as $part)
        {
            if ($part['name'] === 'content') $fields += $policy;
            $part['tab'] = 'content';
            $fields[$part['name']] = $part;
        }
        $field['fields'] = $fields;
        if (!class_exists('LSD_Base') || !LSD_Base::isPro())
        {
            unset($field['fields']['roles']['pro'], $field['fields']['entitlement']['pro']);
            return $field;
        }

        // Populate Pro roles and entitlement choices.
        $roles = &$field['fields']['roles'];
        $roles = array_replace($roles, $roles['pro']);
        unset($roles['pro']);
        $roles['type'] = 'lsd_role_checkboxes';
        $roles['options'] = array_map('translate_user_role', LSD_Dashboard_Access::role_options());
        $roles['default'] = [];
        $roles['label'] = esc_html__($roles['label'], 'listdom-elementor');
        $roles['description'] = esc_html__($roles['description'], 'listdom-elementor');
        unset($roles);

        $entitlement = &$field['fields']['entitlement'];
        $entitlement = array_replace($entitlement, $entitlement['pro']);
        unset($entitlement['pro']);
        $entitlement['type'] = 'lsd_membership_entitlement';
        $entitlement['classes'] = 'elementor-control-type-select';
        $entitlement['options'] = LSD_Dashboard_Access::entitlement_options(array_column($settings['custom_menu_items'] ?? [], 'entitlement'));
        $entitlement['label'] = esc_html__($entitlement['label'], 'listdom-elementor');
        $entitlement['description'] = esc_html__($entitlement['description'], 'listdom-elementor');
        if (count(LSD_Dashboard_Access::entitlement_options()) === 1)
        {
            $entitlement['description'] .= '<br><br>' . esc_html__('No package entitlements are available yet. Add values under Portal Entitlements in a Membership package. Save your work and reload the editor after adding them.', 'listdom-elementor');
            $entitlement['description'] .= ' <a href="' . esc_url(admin_url('edit.php?post_type=listdom-package')) . '" target="_blank" rel="noopener noreferrer">' . esc_html__('Membership packages', 'listdom-elementor') . '</a>';
        }
        unset($entitlement);

        return $field;
    }

    /**
     * List comparison field choices.
     *
     * @return array
     */
    public static function comparison_fields(): array
    {
        if (!class_exists('LSD_Main') || !method_exists('LSD_Main', 'get_attributes') || !function_exists('get_term_meta') || !function_exists('sanitize_key'))
            throw new LogicException('Comparison attributes are unavailable.');
        $options = [];
        foreach (LSD_Main::get_attributes() as $attribute)
        {
            if (!get_term_meta($attribute->term_id, 'lsd_compare', true)) continue;
            $slug = sanitize_key($attribute->slug ?? '');
            if ($slug !== '') $options[$slug] = function_exists('esc_html') ? esc_html($attribute->name) : $attribute->name;
        }
        return $options;
    }

    /**
     * List call-to-action choices.
     *
     * @return array
     */
    public static function cta_actions(): array
    {
        if (!class_exists('LSD_Base') || !method_exists('LSD_Base', 'isPro')) throw new LogicException('Listdom CTA capabilities are unavailable.');
        $options = LSD_Controls_Labels::options([
            'details' => 'Open listing details page', 'lightbox' => 'Open listing details in lightbox',
            'custom' => 'Open a custom link',
        ], 'listdom');
        if (LSD_Base::isPro()) $options['popup'] = LSD_Controls_Labels::text(['text' => 'Popup with custom content']);
        return $options;
    }

    /**
     * List contact field choices.
     *
     * @return array
     */
    public static function contact_fields(): array
    {
        $options = LSD_Controls_Labels::options([
            'email' => 'Email', 'phone' => 'Phone', 'website' => 'Website', 'contact_address' => 'Contact address',
        ], 'listdom-divi');
        if (class_exists('LSD_Components') && method_exists('LSD_Components', 'socials') && LSD_Components::socials()
            && class_exists('LSD_Options') && method_exists('LSD_Options', 'socials'))
        {
            foreach ((array) LSD_Options::socials() as $key => $value) $options[(string) $key] = ucfirst(str_replace('_', ' ', (string) $key));
        }
        return $options;
    }

    /**
     * Build repeater choices from the current listing attribute terms.
     *
     * @return array
     */
    public static function attribute_terms(): array
    {
        if (!class_exists('LSD_Main') || !method_exists('LSD_Main', 'get_attributes'))
            throw new LogicException('Listdom attributes are unavailable.');
        $options = [];
        foreach ((array) LSD_Main::get_attributes() as $term) if (isset($term->slug, $term->name)) $options[$term->slug] = $term->name;
        return $options;
    }

    /** Return the slugs whose attribute values are URLs. */
    public static function attribute_url_terms(): array
    {
        $options = [];
        foreach ((array) LSD_Main::get_attributes() as $term)
        {
            if (!isset($term->slug, $term->term_id)) continue;
            if ((new LSD_Entity_Attribute($term->term_id))->type === 'url') $options[] = $term->slug;
        }
        return $options;
    }

    /**
     * Preserve Divi 4's term ID keys for its multiple checkbox field.
     *
     * @return array
     */
    public static function attribute_term_ids(): array
    {
        if (!class_exists('LSD_Main') || !method_exists('LSD_Main', 'get_attributes'))
            throw new LogicException('Listdom attributes are unavailable.');
        $options = [];
        foreach ((array) LSD_Main::get_attributes() as $term) if (isset($term->term_id, $term->name)) $options[$term->term_id] = $term->name;
        return $options;
    }

    /**
     * List available image module choices.
     *
     * @param string $widget Widget ID.
     * @param string $control Canonical control.
     * @param array $args Builder arguments.
     * @return array
     */
    public static function image_modules(string $widget, string $control, array $args = []): array
    {
        // Build choices for the active builder.
        $builder = $args['builder'] ?? '';
        if (!in_array($builder, ['elementor', 'bricks', 'divi4', 'divi5', 'lsdtb', 'block'], true) || !function_exists('apply_filters'))
            throw new LogicException('Image module options require a supported builder context.');
        if ($builder !== 'lsdtb' && !function_exists('lsd_t_label')) throw new LogicException('Listdom taxonomy labels are unavailable.');

        $domain = 'listdom';
        switch ($builder)
        {
            case 'elementor': $domain = 'listdom-elementor'; break;
            case 'bricks': $domain = 'listdom-bricks'; break;
            case 'divi4':
            case 'divi5': $domain = 'listdom-divi'; break;
        }
        $names = [
            'availability' => 'Working Hours', 'labels' => 'Labels', 'owner' => 'Owner',
            'categories' => 'Categories', 'price' => 'Price', 'locations' => 'Locations',
            'share' => 'Share',
        ];
        if ($builder !== 'divi4') $names['tags'] = 'Tags';
        if (in_array($builder, ['elementor', 'block'], true)) $names['features'] = 'Features';
        $options = LSD_Controls_Labels::options($names, $domain);
        if ($builder !== 'lsdtb')
        {
            foreach (['labels' => 'listdom-label', 'categories' => 'listdom-category', 'locations' => 'listdom-location', 'tags' => 'listdom-tag', 'features' => 'listdom-feature'] as $id => $taxonomy)
            {
                if (isset($options[$id])) $options[$id] = lsd_t_label($taxonomy, 'plural');
            }
        }

        // Apply addon choices and Divi 5 capability filters.
        $hook = $builder === 'bricks' ? 'lsdaddbrx_image_modules' : ($builder === 'lsdtb' ? 'lsdtb_image_modules' : 'lsdaddelm_image_modules');
        $options = apply_filters($hook, $options);
        if (!is_array($options)) throw new UnexpectedValueException('Image module filter returned invalid options.');
        if ($builder === 'divi5')
        {
            if (!class_exists('LSD_Components') || !method_exists('LSD_Components', 'pricing') || !method_exists('LSD_Components', 'work_hours') || !method_exists('LSD_Components', 'socials'))
                throw new LogicException('Divi 5 image module capabilities are unavailable.');
            if (!LSD_Components::pricing()) unset($options['price']);
            if (!LSD_Components::work_hours()) unset($options['availability']);
            if (!LSD_Components::socials()) unset($options['share']);
        }

        return $options;
    }
}
