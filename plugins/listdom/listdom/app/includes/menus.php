<?php

class LSD_Menus extends LSD_Base
{
    protected LSD_Menus_Dashboard $dashboard;
    protected LSD_Menus_Analytics $analytics;
    protected LSD_Menus_Settings $settings;
    protected LSD_Menus_IX $ix;
    protected LSD_Menus_Addons $addons;
    protected LSD_Menus_Welcome $welcome;
    protected LSD_Menus_Launch_Checklist $launch_checklist;
    protected LSD_Activation $licenses;
    public string $tab;
    const SUBMISSIONS_SLUG = 'listdom-submissions';
    private static array $submission_legacy = [];

    public function init()
    {
        // Initialize menus
        $this->dashboard = new LSD_Menus_Dashboard();
        $this->analytics = new LSD_Menus_Analytics();
        $this->settings = new LSD_Menus_Settings();
        $this->ix = new LSD_Menus_IX();
        $this->addons = new LSD_Menus_Addons();
        $this->welcome = new LSD_Menus_Welcome();
        $this->launch_checklist = new LSD_Menus_Launch_Checklist();
        $this->licenses = new LSD_Activation();

        // Register Listdom Menus
        add_action('admin_menu', [$this, 'register_menus'], 1);
        add_action('admin_menu', [$this, 'remove_legacy_directory_menus'], 99);
        add_action('admin_post_lsd_analytics_export', [$this->analytics, 'export']);
        add_action('wp_ajax_lsd_analytics_listings', [$this->analytics, 'moreListings']);
        add_action('wp_ajax_lsd_analytics_terms', [$this->analytics, 'moreTerms']);
        add_action('wp_ajax_lsd_analytics_activate_stats', [$this->analytics, 'activateStats']);
        add_action('admin_menu', [$this, 'update_main_menu_badge'], 100);
        add_action('parent_file', [$this, 'mainmenu_selection']);
        add_action('submenu_file', [$this, 'submenu_selection']);
        add_filter('lsd_post_type_header_menus', [$this, 'listing_header_menus'], 10, 2);
        add_filter('lsd_post_type_header_menus', [$this, 'directory_header_menus'], 10, 2);
        add_filter('lsd_taxonomy_header_menus', [$this, 'listing_header_menus'], 10, 2);

        // Submission navigation is registered after active add-ons have added their menus.
        add_action('admin_menu', [$this, 'register_submissions'], 99);
        add_filter('lsd_backend_header_post_types', [$this, 'submission_types']);
        add_filter('lsd_post_type_header_menus', [$this, 'submission_header'], 99, 2);
        add_filter('lsd_post_type_header_title', [$this, 'submission_title'], 10, 2);
        add_filter('lsd_should_include_backend', [$this, 'submission_assets']);

        // Add Separators
        add_action('admin_init', [$this, 'add_separators']);
    }

    public function register_menus()
    {
        $compact = self::compact_menu();
        $listing_capability = get_post_type_object(LSD_Base::PTYPE_LISTING)->cap->edit_posts;
        $menu_capability = $compact && !current_user_can('manage_options') ? $listing_capability : 'manage_options';

        // Let WordPress apply the admin menu color scheme to the SVG.
        $icon = 'data:image/svg+xml;base64,' . base64_encode(file_get_contents($this->lsd_asset_path('img/listdom-icon.svg')));

        $listdom_name = LSD_Branding::name();
        $listdom = esc_html($listdom_name);
        $webilia = esc_html__('Webilia Connect', 'listdom');
        $help = esc_html__('Help', 'listdom');

        $needs_attention = current_user_can('manage_options') ? LSD_Checklist::instance()->needs_attention_count() : 0;
        if ($needs_attention > 0)
        {
            $help .= ' <span class="update-plugins count-' . esc_attr($needs_attention) . '"><span class="update-count">' . esc_html($needs_attention) . '</span></span>';
        }

        $pending = LSD_Payments_Engine::instance()->listdom() ? LSD_Payments::pending_count() : 0;
        $backend_badge = self::displayActivationTab() ? self::webiliaBadgeCount() : 0;
        if ($backend_badge > 0)
        {
            $webilia .= ' <span class="update-plugins count-' . esc_attr($backend_badge) . '"><span class="update-count">' . esc_html($backend_badge) . '</span></span>';
        }

        add_menu_page(esc_html($listdom_name), $listdom, $menu_capability, 'listdom', null, $icon, 26);
        add_submenu_page('listdom', esc_html__('Home', 'listdom'), esc_html__('Home', 'listdom'), 'manage_options', 'listdom', [$this->dashboard, 'output'], 1);
        add_submenu_page('listdom', esc_html__('Directory Builder', 'listdom'), esc_html__('Directory Builder', 'listdom'), 'manage_options', self::directory_builder_slug(), null, 2);

        if (LSD_Payments_Engine::instance()->listdom())
        {
            $payments = esc_html__('Payments', 'listdom');
            if ($pending) $payments .= ' <span class="update-plugins count-' . esc_attr($pending) . '"><span class="update-count">' . esc_html($pending) . '</span></span>';

            add_submenu_page('listdom', esc_html__('Payments', 'listdom'), $payments, 'manage_options', $this->payments_submenu_url(), null, 6);
        }

        add_submenu_page('listdom', esc_html__('Notifications', 'listdom'), esc_html__('Notifications', 'listdom'), 'manage_options', 'edit.php?post_type=' . LSD_Base::PTYPE_NOTIFICATION, null, 7);
        add_submenu_page('listdom', esc_html__('Import / Export', 'listdom'), esc_html__('Import / Export', 'listdom'), 'manage_options', 'listdom-ix', [$this->ix, 'output'], 8);
        $analytics = '<span class="lsd-admin-menu-new">' . esc_html__('Analytics', 'listdom') . ' <span class="lsd-admin-menu-new-badge">' . esc_html__('New', 'listdom') . '</span></span>';
        add_submenu_page('listdom', esc_html__('Analytics', 'listdom'), $analytics, 'manage_options', 'listdom-analytics', [$this->analytics, 'output'], 9);
        add_submenu_page('listdom', esc_html__('Settings', 'listdom'), esc_html__('Settings', 'listdom'), 'manage_options', 'listdom-settings', [$this->settings, 'output'], 10);
        add_submenu_page('listdom', esc_html__('Webilia Connect', 'listdom'), $webilia, 'manage_options', 'listdom-connect', [$this, 'connect'], 11);
        add_submenu_page('listdom', esc_html__('Help', 'listdom'), $help, 'manage_options', LSD_Checklist::MENU_SLUG, [$this->launch_checklist, 'output'], 12);
        add_submenu_page(LSD_Checklist::MENU_SLUG, esc_html__('Welcome to Listdom Setup Wizard', 'listdom'), esc_html__('Wizard', 'listdom'), 'manage_options', LSD_Base::WELCOME_SLUG, [$this->welcome, 'output'], 1);

        if ($compact)
        {
            add_submenu_page('listdom', esc_html__('Listings', 'listdom'), esc_html__('Listings', 'listdom'), $listing_capability, 'edit.php?post_type=' . LSD_Base::PTYPE_LISTING, null, 1);

            // WordPress inserts a parent link when Listings is the user's first submenu.
            if (!current_user_can('manage_options')) remove_submenu_page('listdom', 'listdom');
        }
    }

    public static function directory_builder_slug(): string
    {
        return 'edit.php?post_type=' . LSD_Base::PTYPE_SHORTCODE;
    }

    public static function directory_tools(): array
    {
        return [
            LSD_Base::PTYPE_SHORTCODE => __('Skin shortcodes', 'listdom'),
            LSD_Base::PTYPE_SEARCH => __('Search and Filter Builder', 'listdom'),
            LSD_Base::PTYPE_TEMPLATE => __('Template Builder', 'listdom'),
            'listdom-elm-details' => __('Elementor Styles', 'listdom'),
            'listdom-div-details' => __('Divi Templates', 'listdom'),
            'listdom-brx-details' => __('Bricks Templates', 'listdom'),
        ];
    }

    public static function is_directory_screen($screen): bool
    {
        return in_array($screen->base ?? '', ['edit', 'post'], true)
            && isset(self::directory_tools()[$screen->post_type ?? '']);
    }

    public function remove_legacy_directory_menus(): void
    {
        // Older integration packages may still register their individual sidebar links.
        foreach (array_keys(self::directory_tools()) as $post_type)
        {
            $slug = 'edit.php?post_type=' . $post_type;
            if ($slug !== self::directory_builder_slug()) remove_submenu_page('listdom', $slug);
        }
    }

    public function directory_header_menus(array $menus, $screen): array
    {
        if (!self::is_directory_screen($screen)) return $menus;

        $tabs = [];
        foreach (self::directory_tools() as $post_type => $title)
        {
            $object = get_post_type_object($post_type);
            if (!$object || !$object->show_ui || !current_user_can($object->cap->edit_posts)) continue;
            if (!self::directory_tool_available($post_type)) continue;

            $tabs[] = [
                'title' => $title,
                'url' => admin_url('edit.php?post_type=' . $post_type),
                'selected' => $screen->post_type === $post_type,
            ];
        }

        return array_merge($tabs, $menus);
    }

    private static function directory_tool_available(string $post_type): bool
    {
        if ($post_type === 'listdom-elm-details') return did_action('elementor/loaded') > 0;
        if ($post_type === 'listdom-div-details') return defined('ET_BUILDER_VERSION') || function_exists('et_builder_init');
        if ($post_type === 'listdom-brx-details')
        {
            return class_exists(\LSDPACBRX\Requirements::class)
                ? \LSDPACBRX\Requirements::check()
                : defined('BRICKS_VERSION');
        }

        return true;
    }

    public static function compact_menu(): bool
    {
        $settings = LSD_Options::settings();
        return !empty($settings['compact_menu']);
    }

    private static function is_listing_screen($screen): bool
    {
        $taxonomy = $screen->taxonomy ?? '';
        if ($taxonomy !== '') return in_array($taxonomy, LSD_Base::taxonomies(true), true);

        return ($screen->post_type ?? '') === LSD_Base::PTYPE_LISTING;
    }

    public function listing_header_menus(array $menus, $screen): array
    {
        if (!self::compact_menu() || !self::is_listing_screen($screen)) return $menus;

        $taxonomy = $screen->taxonomy ?? '';
        $listing = get_post_type_object(LSD_Base::PTYPE_LISTING);
        $tabs = [];

        if (current_user_can($listing->cap->edit_posts))
        {
            $tabs[] = [
                'title' => esc_html__('All Listings', 'listdom'),
                'url' => admin_url('edit.php?post_type=' . LSD_Base::PTYPE_LISTING),
                'selected' => $taxonomy === '',
            ];
        }

        foreach ([
            LSD_Base::TAX_ATTRIBUTE,
            LSD_Base::TAX_CATEGORY,
            LSD_Base::TAX_LOCATION,
            LSD_Base::TAX_TAG,
            LSD_Base::TAX_FEATURE,
            LSD_Base::TAX_LABEL,
        ] as $name)
        {
            $object = get_taxonomy($name);
            if (!$object || !$object->show_ui || !current_user_can($object->cap->manage_terms)) continue;

            $tabs[] = [
                'title' => $object->labels->name,
                'url' => admin_url('edit-tags.php?taxonomy=' . $name . '&post_type=' . LSD_Base::PTYPE_LISTING),
                'selected' => $taxonomy === $name,
            ];
        }

        return array_merge($tabs, $menus);
    }

    public function connect(): void
    {
        $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'connect';
        $tabs = self::webiliaTabs($tab);
        $available_tabs = array_column($tabs, 'key');
        if (!in_array($tab, $available_tabs, true)) $tab = 'connect';

        if ($tab === 'licenses')
        {
            $this->licenses->content();
            return;
        }

        if ($tab === 'addons')
        {
            $this->addons->output();
            return;
        }

        $this->include_html_file('menus/connect/tpl.php', ['parameters' => ['active_tab' => $tab]]);
    }

    public static function webiliaTabs(string $selected = 'connect'): array
    {
        $url = admin_url('admin.php?page=listdom-connect');
        $tabs = [];

        $tabs[] = [
            'key' => 'connect',
            'title' => esc_html__('Connect', 'listdom'),
            'url' => add_query_arg('tab', 'connect', $url),
        ];

        if (self::displayActivationTab())
        {
            $tabs[] = [
                'key' => 'licenses',
                'title' => esc_html__('Licenses', 'listdom'),
                'url' => add_query_arg('tab', 'licenses', $url),
                'badge' => self::webiliaBadgeCount(),
            ];
        }

        $tabs[] = [
            'key' => 'addons',
            'title' => esc_html__('Addons', 'listdom'),
            'url' => add_query_arg('tab', 'addons', $url),
        ];

        foreach ($tabs as &$tab)
        {
            $tab['selected'] = $tab['key'] === $selected;
        }
        unset($tab);

        return $tabs;
    }

    public static function webiliaBadgeCount(): int
    {
        return (int) apply_filters('lsd_backend_main_badge', 0);
    }

    private static function displayActivationTab(): bool
    {
        return (bool) apply_filters('lsd_display_activation_tab', true);
    }

    public function update_main_menu_badge(): void
    {
        global $menu, $submenu;

        if (!isset($submenu['listdom']) || !is_array($submenu['listdom'])) return;

        $submenu_count = 0;
        foreach ($submenu['listdom'] as $submenu_item)
        {
            if (!isset($submenu_item[0])) continue;

            preg_match_all('/<span class="update-count">(\d+)<\/span>/', (string) $submenu_item[0], $matches);
            foreach ($matches[1] ?? [] as $count) $submenu_count += (int) $count;
        }

        if ($submenu_count < 1) return;

        foreach ($menu as &$menu_item)
        {
            if (!isset($menu_item[2]) || $menu_item[2] !== 'listdom') continue;

            $menu_item[0] = esc_html(LSD_Branding::name()) . ' <span class="update-plugins count-' . esc_attr($submenu_count) . '"><span class="update-count">' . esc_html($submenu_count) . '</span></span>';
            break;
        }
        unset($menu_item);
    }

    /**
     * @param mixed $parent_file
     * @return mixed
     */
    public function mainmenu_selection($parent_file)
    {
        global $current_screen;

        if ($this->source($current_screen->post_type ?? '')) return 'listdom';
        if (self::compact_menu() && self::is_listing_screen($current_screen)) return 'listdom';
        if (self::is_directory_screen($current_screen)) return 'listdom';

        // Don't do anything if the post type is not Listdom Post Type
        $post_types = [
            LSD_Base::PTYPE_NOTIFICATION,
            LSD_Base::PTYPE_PLAN,
            LSD_Base::PTYPE_ORDER,
            LSD_Base::PTYPE_COUPON,
            LSD_Base::PTYPE_RECURRING,
        ];

        if (!in_array($current_screen->post_type, $post_types, true)) return $parent_file;

        return 'listdom';
    }

    /**
     * @param mixed $submenu_file
     * @return mixed
     */
    public function submenu_selection($submenu_file)
    {
        global $current_screen;

        if ($this->source($current_screen->post_type ?? '')) return self::SUBMISSIONS_SLUG;
        if (self::compact_menu() && self::is_listing_screen($current_screen))
            return 'edit.php?post_type=' . LSD_Base::PTYPE_LISTING;

        if (self::is_directory_screen($current_screen)) return self::directory_builder_slug();

        $post_type = $current_screen->post_type ?? '';
        $taxonomy = $current_screen->taxonomy ?? '';

        if ($taxonomy === LSD_Base::TAX_TAX)
            return 'edit-tags.php?taxonomy=' . LSD_Base::TAX_TAX . '&post_type=' . LSD_Base::PTYPE_ORDER;

        // Don't do anything if the post type is not Listdom Post Type
        $post_types = [
            LSD_Base::PTYPE_NOTIFICATION,
            LSD_Base::PTYPE_PLAN,
            LSD_Base::PTYPE_ORDER,
            LSD_Base::PTYPE_COUPON,
            LSD_Base::PTYPE_RECURRING,
        ];

        if (!in_array($post_type, $post_types, true)) return $submenu_file;

        return 'edit.php?post_type=' . $post_type;
    }

    protected function payments_submenu_url(): string
    {
        $taxonomy = isset($_GET['taxonomy']) ? sanitize_key(wp_unslash($_GET['taxonomy'])) : '';
        if ($taxonomy === LSD_Base::TAX_TAX) return 'edit-tags.php?taxonomy=' . LSD_Base::TAX_TAX . '&post_type=' . LSD_Base::PTYPE_ORDER;

        $post_type = $this->payment_post_type_from_request();
        if ($post_type !== '') return 'edit.php?post_type=' . $post_type;

        return 'edit.php?post_type=' . LSD_Base::PTYPE_ORDER;
    }

    protected function payment_post_type_from_request(): string
    {
        $post_type = isset($_GET['post_type']) ? sanitize_key(wp_unslash($_GET['post_type'])) : '';
        if ($post_type === '' && isset($_GET['post']))
        {
            $post_id = absint(wp_unslash($_GET['post']));
            if ($post_id)
            {
                $detected = get_post_type($post_id);
                if (is_string($detected)) $post_type = $detected;
            }
        }

        if (in_array($post_type, [
            LSD_Base::PTYPE_PLAN,
            LSD_Base::PTYPE_ORDER,
            LSD_Base::PTYPE_COUPON,
            LSD_Base::PTYPE_RECURRING,
        ], true)) return $post_type;

        return '';
    }

    public function add_separators(): bool
    {
        if (!is_admin()) return false;

        global $menu;
        if (!is_array($menu)) return false;

        $sep = null;
        $start = null;
        $listing = null;
        $plan = null;

        $items = array_values($menu);
        foreach ($items as $i => $m)
        {
            if (!$sep && isset($m['4']) && strpos($m['4'], 'menu-separator') !== false) $sep = $m;
            if (is_null($start) && isset($m['5']) && strpos($m['5'], 'page_listdom') !== false) $start = $i;
            if (is_null($listing) && isset($m['5']) && strpos($m['5'], LSD_Base::PTYPE_LISTING) !== false) $listing = $i;
            if (is_null($plan) && isset($m['5']) && strpos($m['5'], LSD_Base::PTYPE_PLAN) !== false) $plan = $i;
        }

        if (is_null($start)) return false;

        $end_menu = !is_null($plan) ? $plan : $listing;
        if (self::compact_menu() && is_null($end_menu)) $end_menu = $start;
        if (is_null($end_menu)) return false;

        if (!$sep) return false;

        $do_start = true;
        if ($start > 0 && isset($items[$start - 1]['4']) && strpos($items[$start - 1]['4'], 'menu-separator') !== false) $do_start = false;

        $do_end = true;
        if (isset($items[$end_menu + 1]['4']) && strpos($items[$end_menu + 1]['4'], 'menu-separator') !== false) $do_end = false;

        if ($do_start)
        {
            $menu = array_merge(
                array_slice($menu, 0, $start),
                [$sep],
                array_slice($menu, $start)
            );

            if ($end_menu >= $start) $end_menu++;
        }

        $end = $end_menu + 1;

        if ($do_end)
        {
            $menu = array_merge(
                array_slice($menu, 0, $end),
                [$sep],
                array_slice($menu, $end)
            );
        }

        if ($do_start)
        {
            if (isset($menu[$start - 1])) $menu[$start - 1]['4'] .= ' menu-top-last';
            if (isset($menu[$start + 1])) $menu[$start + 1]['4'] .= ' menu-top-first';
        }

        if ($do_end)
        {
            if (isset($menu[$end - 1])) $menu[$end - 1]['4'] .= ' menu-top-last';
            if (isset($menu[$end + 1])) $menu[$end + 1]['4'] .= ' menu-top-first';
        }

        return true;
    }

    public static function header($title = null, $url = null, $menus = [])
    {
        $base = new LSD_Base();

        // Current menu slug without extra parameters
        $page = isset($_GET['page']) ? sanitize_text_field($_GET['page']) : '';

        // Set default title
        if (LSD_Base::isPro()) $default = esc_html(sprintf(__('%s Pro', 'listdom'), LSD_Branding::name()));
        else $default = esc_html(LSD_Branding::name());

        // Show Listdom version on the home page
        if ($page === 'listdom' && defined('LSD_VERSION')) $default .= ' <span class="lsd-dashboard-version">(' . esc_html(LSD_VERSION) . ')</span>';

        $base->include_html_file('plugin/header.php', [
            'parameters' => [
                'title' => $title ?? $default,
                'page' => $page,
                'url' => $url,
                'menus' => $menus,
            ],
        ]);
    }

    public function sources(): array
    {
        // Each loaded add-on registers its own source through its menu lifecycle.
        $sources = apply_filters('lsd_submission_sources', array_merge([
            'reports' => [
                'label' => __('Reports Abuse', 'listdom'),
                'post_type' => LSD_Base::PTYPE_REPORT,
                'attention' => ['meta_query' => [['key' => '_lsd_report_resolved', 'compare' => 'NOT EXISTS']]],
            ],
        ], self::$submission_legacy));
        if (isset($sources['contact'])) $sources = ['contact' => $sources['contact']] + $sources;
        $available = [];
        $types = [];
        foreach ($sources as $key => $source)
        {
            $type = get_post_type_object($source['post_type'] ?? '');
            if (!$type || !$type->show_ui || isset($types[$type->name])) continue;
            if (!current_user_can($source['capability'] ?? 'manage_options') || !current_user_can($type->cap->edit_posts)) continue;
            if (!current_user_can($type->cap->read_private_posts)) continue;

            $source['capability'] = $source['capability'] ?? 'manage_options';
            $source['url'] = $source['url'] ?? admin_url('edit.php?post_type=' . $type->name);
            $available[$key] = $source;
            $types[$type->name] = true;
        }

        return $available;
    }

    public function register_submissions(): void
    {
        global $submenu;

        // Released add-ons may not register sources yet. Adopt only their actual menus,
        // which are added after their own availability and entitlement checks succeed.
        $legacy = [
            'edit.php?post_type=listdom-connect' => 'contact',
            'edit.php?post_type=listdom-booking' => 'bookings',
            'edit.php?post_type=listdom-claim' => 'claims',
            'edit.php?post_type=listdom-application' => 'applications',
            'edit.php?post_type=listdom-offer' => 'offers',
        ];
        $registered = array_column($this->sources(), 'post_type');
        $menus = array_column($submenu['listdom'] ?? [], null, 2);
        foreach ($legacy as $url => $key)
        {
            if (!isset($menus[$url])) continue;
            $type = substr($url, strlen('edit.php?post_type='));
            if (in_array($type, $registered, true) || !post_type_exists($type)) continue;
            $item = $menus[$url];
            preg_match('/<span class="update-count">(\d+)<\/span>/', $item[0], $badge);
            self::$submission_legacy[$key] = [
                'label' => get_post_type_object($type)->labels->name,
                'post_type' => $type,
                'capability' => $item[1],
                'badge' => (int) ($badge[1] ?? 0),
            ];
        }

        $sources = $this->sources();
        if (!$sources) return;

        // Older add-ons can still register their menus; keep their direct routes working.
        $pending = 0;
        foreach ($sources as $source)
        {
            $pending += $this->counts($source)['attention'];
            remove_submenu_page('listdom', 'edit.php?post_type=' . $source['post_type']);
        }

        // Sources already exclude tabs the current user cannot access.
        $title = esc_html__('Submissions', 'listdom');
        if ($pending > 0) $title .= ' <span class="update-plugins count-' . esc_attr($pending) . '"><span class="update-count">' . esc_html($pending) . '</span></span>';

        $first = reset($sources);
        $position = 2 + (int) LSD_Menus::compact_menu();
        $hook = add_submenu_page('listdom', esc_html__('Submissions', 'listdom'), $title, $first['capability'], self::SUBMISSIONS_SLUG, [$this, 'submissions'], $position);
        add_action('load-' . $hook, [$this, 'submissions']);
    }

    public function destination(): string
    {
        $sources = $this->sources();
        $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : '';
        if (isset($sources[$tab])) return $sources[$tab]['url'];
        $first = reset($sources);
        return $first ? $first['url'] : '';
    }

    public function submissions(): void
    {
        $url = $this->destination();
        if (!$url) wp_die(esc_html__('You cannot manage submissions.', 'listdom'));
        wp_safe_redirect($url);
        exit;
    }

    public function source(string $post_type): array
    {
        foreach ($this->sources() as $source)
        {
            if ($source['post_type'] === $post_type) return $source;
        }

        return [];
    }

    public function counts(array $source): array
    {
        $counts = (array) wp_count_posts($source['post_type'], 'readable');
        unset($counts['trash'], $counts['auto-draft'], $counts['inherit']);
        $total = array_sum($counts);
        $attention = (int) ($source['badge'] ?? 0);
        if (isset($source['attention']))
        {
            $query = new WP_Query(array_merge($source['attention'], [
                'post_type' => $source['post_type'],
                'post_status' => $source['attention']['post_status'] ?? array_keys(array_filter($counts)),
                'posts_per_page' => 1,
                'fields' => 'ids',
                'update_post_meta_cache' => false,
                'update_post_term_cache' => false,
            ]));
            $attention = (int) $query->found_posts;
        }

        return ['total' => $total, 'attention' => $attention];
    }

    public function tabs(string $selected): array
    {
        $tabs = [];
        foreach ($this->sources() as $source)
        {
            $counts = $this->counts($source);
            $tabs[] = [
                'title' => $source['label'],
                'url' => $source['url'],
                'selected' => $selected === $source['post_type'],
                'badge' => $counts['attention'],
            ];
        }

        return $tabs;
    }

    public function submission_header(array $menus, $screen): array
    {
        $type = $screen->post_type ?? '';
        return $this->source($type) ? array_merge($this->tabs($type), $menus) : $menus;
    }

    public function submission_title(string $title, $screen): string
    {
        if ($screen->base !== 'edit') return $title;
        $source = $this->source($screen->post_type ?? '');
        return $source ? esc_html($source['label']) : $title;
    }

    public function submission_types(array $types): array
    {
        return array_values(array_unique(array_merge($types, array_column($this->sources(), 'post_type'))));
    }

    public function submission_assets($include): bool
    {
        $screen = get_current_screen();
        return $include || ($screen && $this->source($screen->post_type ?? ''));
    }
}
