<?php

class LSD_Shortcodes_Dashboard extends LSD_Shortcodes
{
    public $atts = [];
    public $page;
    public $url;
    public $mode;
    public $alert;
    public $settings;
    public $guest_status;
    public $guest_registration;
    public $listings;
    public $post;
    public $limit;
    public $form_type;
    public $search;
    public $category;
    public $form_columns;
    public $sidebar_status;
    public $sidebar_horizontal_mode;
    public $form_id_suffix = '';
    public $widget_options = [];
    /**
     * @var WP_Query
     */
    public $q;

    private $is_pro;

    public function __construct()
    {
        // Settings
        $this->settings = LSD_Options::settings();

        // Form Columns
        $form_columns = isset($this->settings['dashboard_form_columns']) ? (int) $this->settings['dashboard_form_columns'] : 2;
        $this->form_columns = $form_columns === 1 ? 1 : 2;

        $this->reset_layout();

        // Listdom Pro?
        $this->is_pro = $this->isPro();

        // Guest Status
        $this->guest_status = $this->is_pro && isset($this->settings['submission_guest']) && $this->settings['submission_guest'];

        // Registration Method
        $this->guest_registration = $this->is_pro && isset($this->settings['submission_guest_registration'])
            ? $this->settings['submission_guest_registration']
            : 'approval';
    }

    public function allows_guest_submission(): bool
    {
        return $this->guest_status && !is_user_logged_in();
    }

    public function get_dashboard_wrapper(array $options = []): array
    {
        $options = wp_parse_args($options, [
            'classes' => ['lsd-dashboard'],
            'attributes' => [],
            'sidebar_status' => $this->sidebar_status ?? 'default',
            'sidebar_horizontal_mode' => $this->sidebar_horizontal_mode ?? 'default',
        ]);

        $sidebar_status = in_array($options['sidebar_status'], ['default', 'compact', 'horizontal'], true)
            ? $options['sidebar_status']
            : 'default';
        $sidebar_horizontal_mode = in_array($options['sidebar_horizontal_mode'], ['default', 'dropdown', 'carousel'], true)
            ? $options['sidebar_horizontal_mode']
            : 'default';

        $classes = is_array($options['classes']) ? array_values(array_filter(array_map('trim', $options['classes']))) : [];
        $classes[] = 'wui';
        if (!in_array('lsd-dashboard', $classes, true)) array_unshift($classes, 'lsd-dashboard');

        if ($sidebar_status === 'horizontal')
        {
            $classes[] = 'lsd-dashboard-sidebar-horizontal';

            $horizontal_class_map = [
                'dropdown' => 'lsd-dashboard-sidebar-horizontal-dropdown',
                'carousel' => 'lsd-dashboard-sidebar-horizontal-carousel',
            ];

            if (isset($horizontal_class_map[$sidebar_horizontal_mode])) $classes[] = $horizontal_class_map[$sidebar_horizontal_mode];
        }
        else
        {
            $classes[] = 'lsd-dashboard-sidebar-vertical';
            $classes[] = $sidebar_status === 'compact' ? 'lsd-dashboard-sidebar-compact' : 'lsd-dashboard-sidebar-default';
        }

        $attributes = is_array($options['attributes']) ? $options['attributes'] : [];
        $attributes['data-sidebar-status'] = $sidebar_status;
        $attributes['data-horizontal-mode'] = $sidebar_horizontal_mode;
        $attributes['data-dashboard-nonce'] = wp_create_nonce('lsd_dashboard');
        if (!empty($this->widget_options['mobile_behavior'])) $attributes['data-mobile-behavior'] = sanitize_key($this->widget_options['mobile_behavior']);
        if (!empty($this->widget_options['content_loading'])) $attributes['data-content-loading'] = sanitize_key($this->widget_options['content_loading']);
        if (!empty($this->widget_options['elementor_widget_id'])) $attributes['data-elementor-widget-id'] = sanitize_key($this->widget_options['elementor_widget_id']);

        if (($this->widget_options['sidebar_position'] ?? 'left') === 'right') $classes[] = 'lsd-dashboard-sidebar-right';

        return [
            'class' => implode(' ', array_unique($classes)),
            'attributes' => $this->format_html_attributes($attributes),
        ];
    }

    private function reset_layout(): void
    {
        $sidebar_status = $this->settings['dashboard_menu_sidebar_status'] ?? 'default';
        $allowed_sidebar_status = ['default', 'compact', 'horizontal'];
        $this->sidebar_status = in_array($sidebar_status, $allowed_sidebar_status, true) ? $sidebar_status : 'default';

        $horizontal_mode = $this->settings['dashboard_menu_sidebar_horizontal_mode'] ?? 'default';
        $allowed_horizontal_modes = ['default', 'dropdown', 'carousel'];
        $this->sidebar_horizontal_mode = in_array($horizontal_mode, $allowed_horizontal_modes, true) ? $horizontal_mode : 'default';
    }

    private function format_html_attributes(array $attributes): string
    {
        $result = '';

        foreach ($attributes as $attribute => $value)
        {
            if ($value === null) continue;

            $attribute = esc_attr($attribute);
            $value = is_scalar($value) ? (string) $value : '';

            $result .= $value === ''
                ? sprintf(' %s', $attribute)
                : sprintf(' %s="%s"', $attribute, esc_attr($value));
        }

        return $result;
    }

    protected function setup(array $atts = [], bool $add_listing_payload = false): void
    {
        // Include WordPress Media
        LSD_Assets::media();

        // Shortcode attributes
        $this->atts = is_array($atts) ? $atts : [];
        $this->form_id_suffix = sanitize_key($this->atts['instance'] ?? '');

        $block_options = LSD_Payload::get('block_dashboard_options');
        $widget_options = is_array($block_options) ? $block_options : LSD_Payload::get('elementor_dashboard_options');
        if (is_array($widget_options))
        {
            $this->widget_options = $widget_options;

            $layout = $widget_options['dashboard_layout'] ?? 'vertical';
            if (is_array($block_options) && !array_key_exists('dashboard_layout', $block_options))
                $this->reset_layout();
            else if ($layout === 'horizontal')
            {
                $this->sidebar_status = 'horizontal';
                $this->sidebar_horizontal_mode = 'default';
            }
            else if ($layout === 'minimized')
            {
                $this->sidebar_status = 'compact';
                $this->sidebar_horizontal_mode = 'default';
            }
            else
            {
                $this->sidebar_status = 'default';
                $this->sidebar_horizontal_mode = 'default';
            }
        }
        else
        {
            $this->widget_options = [];
            $this->reset_layout();
        }

        // Keep Elementor's content settings in the shortcode request on published pages.
        if (!empty($this->atts['default_active_section'])) $this->widget_options['default_active_section'] = sanitize_key($this->atts['default_active_section']);
        if (isset($this->atts['content_loading']) && in_array($this->atts['content_loading'], ['reload', 'ajax'], true))
            $this->widget_options['content_loading'] = $this->atts['content_loading'];

        if (($this->widget_options['content_loading'] ?? '') === 'ajax' && !LSD_Portal::hide_listings())
        {
            if (function_exists('wp_enqueue_editor')) wp_enqueue_editor();
            LSD_Assets::map(true);
        }

        // Dashboard Page
        global $post;
        $this->page = $post instanceof WP_Post ? $post : null;

        // Dashboard URL
        $this->url = $this->page ? get_permalink($this->page) : '';

        // Payload
        LSD_Payload::set('dashboard', $this);

        if ($add_listing_payload)
        {
            LSD_Payload::set('add_listing', $this);
        }
    }

    public function init()
    {
        // WP Libraries
        if (!function_exists('wp_terms_checklist')) include ABSPATH . 'wp-admin/includes/template.php';

        // Shortcode
        add_shortcode('listdom-dashboard', [$this, 'output']);

        // Attributes Form
        add_action('lsd_dashboard_attributes_metabox', [$this, 'attributes']);

        // Redirect Guest Users
        add_action('wp', [$this, 'redirect']);

        // Block templates are resolved after wp; check again before any template output.
        add_filter('template_include', function ($template)
        {
            $this->redirect();
            return $template;
        }, 99);

        // Save Listing
        add_action('wp_ajax_lsd_dashboard_listing_save', [$this, 'save']);
        add_action('wp_ajax_nopriv_lsd_dashboard_listing_save', [$this, 'save']);

        // Upload Featured Image
        add_action('wp_ajax_lsd_dashboard_listing_upload_featured_image', [$this, 'upload']);
        add_action('wp_ajax_nopriv_lsd_dashboard_listing_upload_featured_image', [$this, 'upload']);

        // Delete Listing
        add_action('wp_ajax_lsd_dashboard_listing_delete', [$this, 'delete']);

        // Change Listing Status
        add_action('wp_ajax_lsd_dashboard_listing_status', [$this, 'status_action']);

        // Change Listing Schedule
        add_action('wp_ajax_lsd_dashboard_listing_schedule', [$this, 'schedule_action']);

        // Upload Gallery
        add_action('wp_ajax_lsd_dashboard_listing_upload_gallery', [$this, 'gallery']);
        add_action('wp_ajax_nopriv_lsd_dashboard_listing_upload_gallery', [$this, 'gallery']);

        // Upload Profile Image
        add_action('wp_ajax_lsd_dashboard_upload_profile_image', [$this, 'upload']);
        add_action('wp_ajax_nopriv_lsd_dashboard_upload_profile_image', [$this, 'upload']);

        // Save Profile
        add_action('wp_ajax_lsd_dashboard_profile_save', [$this, 'save_profile']);
        add_action('wp_ajax_nopriv_lsd_dashboard_profile_save', [$this, 'save_profile']);

        // refresh additional categories
        add_action('wp_ajax_lsd_refresh_additional_categories', [$this, 'ajax_refresh_additional_categories']);
        add_action('wp_ajax_nopriv_lsd_refresh_additional_categories', [$this, 'ajax_refresh_additional_categories']);

        add_filter('body_class', [$this, 'listdom_dashboard_class']);
    }

    public function listdom_dashboard_class($classes)
    {
        if (!is_array($classes)) $classes = [];

        if (LSD_Dashboard::is_dashboard()) $classes[] = 'lsd-dashboard-page';

        return $classes;
    }

    public function output($atts = [])
    {
        // Listdom Pre Shortcode
        $pre = apply_filters('lsd_pre_shortcode', '', $atts, 'listdom-dashboard');
        if (trim($pre)) return $pre;

        $this->setup($atts);

        // Menus
        $menus = $this->menu_ids();

        // Mode
        $requested_mode = isset($_GET['mode']) ? sanitize_key($_GET['mode']) : '';
        $has_requested_mode = $requested_mode !== 'logout' && isset($menus[$requested_mode]);
        if (!$has_requested_mode && !is_user_logged_in())
        {
            $this->mode = '';
            return $this->auth();
        }

        $default_mode = sanitize_key($this->widget_options['default_active_section'] ?? '');
        $fallback_mode = $default_mode !== 'logout' && isset($menus[$default_mode])
            ? $default_mode
            : $this->get_default_mode($menus);
        $this->mode = $has_requested_mode ? $requested_mode : $fallback_mode;

        // Explain a denied Add Listing request before unavailable modes fall back to the dashboard.
        if ($requested_mode === 'form' && !isset($menus['form']) && get_current_user_id() && !LSD_Capability::can('edit_listings', 'edit_posts')) return $this->form();

        // Widget custom menu content takes precedence over built-in mode names.
        $custom_menu = $this->get_widget_custom_menu($this->mode);

        // Listdom Bar
        $bar = LSD_Bar::instance();

        if ($this->mode === 'form' && $custom_menu === null)
        {
            $id = isset($_GET['id']) ? (int) sanitize_text_field($_GET['id']) : 0;

            if ($id > 0) $bar->add($id);
            else $bar->menu(
                admin_url('post-new.php?post_type=' . LSD_Base::PTYPE_LISTING),
                esc_html__('Add Listing', 'listdom')
            );
        }

        // Dashboard Settings in Listdom Bar
        $bar->menu(
            admin_url('admin.php?page=listdom-settings&tab=frontend-dashboard'),
            esc_html__('Dashboard Settings', 'listdom')
        );

        // Dashboard
        if ($custom_menu !== null)
        {
            if (!LSD_Dashboard_Access::allows($custom_menu)) return $this->alert(esc_html__('This section is unavailable.', 'listdom'), 'info');

            return $this->custom_menu_output($custom_menu);
        }

        if ($this->mode === 'account-overview') return $this->overview();
        if ($this->mode === 'manage') return $this->manage();
        // Form
        else if ($this->mode === 'form') return $this->form();
        // Profile
        else if ($this->mode === 'profile') return $this->profile();
        // Other Modes
        else
        {
            $output = apply_filters('lsd_dashboard_modes', $this->alert(esc_html__('Not found!', 'listdom'), 'warning'), $this);

            // External-only Menus
            if ($this->mode === '' && count($menus)) return $this->custom_menu_output([]);

            return $output;
        }
    }

    private function overview(): string
    {
        if (!is_user_logged_in()) return $this->auth();

        ob_start();
        include lsd_template('dashboard/account-overview.php');
        return ob_get_clean();
    }

    private function get_widget_custom_menu(string $mode): ?array
    {
        $items = isset($this->widget_options['custom_menu_items']) && is_array($this->widget_options['custom_menu_items'])
            ? $this->widget_options['custom_menu_items']
            : [];
        $reserved = array_keys($this->menu_ids(false, false));
        $seen = [];

        foreach ($items as $index => $item)
        {
            if (!is_array($item) || (int) ($item['enabled'] ?? 1) !== 1) continue;
            if (trim((string) ($item['content'] ?? '')) === '') continue;

            $slug = sanitize_key($item['slug'] ?? '');
            if ($slug === '') $slug = 'custom-' . (int) $index;
            if (in_array($slug, $reserved, true) || isset($seen[$slug])) continue;
            $seen[$slug] = true;
            if ($slug !== sanitize_key($mode)) continue;

            return $item;
        }

        return null;
    }

    private function custom_menu_output(array $menu): string
    {
        $dashboard_wrapper = $this->get_dashboard_wrapper();
        $content = LSD_Dashboard_Access::locked($menu) ?? do_shortcode((string) ($menu['content'] ?? ''));

        return '<div class="' . esc_attr($dashboard_wrapper['class']) . '" id="' . esc_attr($this->form_id('lsd_dashboard')) . '"' . $dashboard_wrapper['attributes'] . '>'
            . '<div class="lsd-row lsd-dashboard-wrapper">'
            . '<div class="lsd-dashboard-menus-wrapper">' . LSD_Kses::full($this->menus()) . '</div>'
            . '<div class="lsd-dashboard-content-wrapper">' . LSD_Kses::full($content) . '</div>'
            . '</div></div>';
    }

    public function manage()
    {
        if (!get_current_user_id() && !$this->allows_guest_submission())
        {
            return $this->auth();
        }

        // Listing Per Page
        $this->limit = 20;

        // Current Page
        $paged = max(1, get_query_var('paged'));

        // Status
        $requested_status = isset($_GET['status']) ? sanitize_key(wp_unslash($_GET['status'])) : '';
        $listing_statuses = $this->get_listing_statuses_data();
        $status = isset($listing_statuses[$requested_status]) ? $requested_status : '';
        $status_query = $status === LSD_Base::STATUS_HOLD ? [LSD_Base::STATUS_HOLD, 'on-hold'] : $status;

        // Search
        $this->search = isset($_GET['lsd_s']) ? sanitize_text_field($_GET['lsd_s']) : '';
        $this->category = isset($_GET['lsd_category']) ? (int) sanitize_text_field($_GET['lsd_category']) : 0;

        // Get Listings
        $this->listings = [];
        $query = [
            'post_type' => LSD_Base::PTYPE_LISTING,
            'posts_per_page' => $this->limit,
            // Keep the All view in sync with the status menu, including custom
            // Listdom statuses that are not registered as WordPress statuses.
            'post_status' => $status_query ?: array_values(array_unique(array_merge(array_keys($listing_statuses), ['on-hold']))),
            'perm' => 'readable',
            'paged' => $paged,
        ];

        if ($this->search) $query['s'] = $this->search;
        if ($this->category)
        {
            $query['tax_query'] = [
                [
                    'taxonomy' => LSD_Base::TAX_CATEGORY,
                    'field' => 'term_id',
                    'terms' => $this->category,
                ],
            ];
        }

        // Filter by Author
        if (!current_user_can('edit_others_posts')) $query['author'] = get_current_user_id();

        // Apply Filters
        $query = apply_filters('lsd_dashboard_manage_query', $query);

        // Query
        $this->q = new WP_Query($query);

        // Search Listings
        if (get_current_user_id() && $this->q->have_posts())
        {
            while ($this->q->have_posts())
            {
                $this->q->the_post();
                $this->listings[] = get_post();
            }
        }
        else $this->listings = [];

        // Restore original Post Data
        LSD_LifeCycle::reset();

        // Dashboard
        ob_start();
        include lsd_template('dashboard/manage.php');
        return ob_get_clean();
    }

    public function item($listing)
    {
        include lsd_template('dashboard/item.php');
    }

    public function form()
    {
        if (!get_current_user_id() && !$this->allows_guest_submission()) return $this->auth();

        if (!LSD_Capability::can('edit_listings', 'edit_posts') && !$this->allows_guest_submission())
        {
            return $this->alert(esc_html__("Unfortunately you don't have permission to create or edit listings. Please contact the site administrator to request access.", 'listdom'), 'error');
        }

        $menu_ids = $this->menu_ids();
        if (!isset($menu_ids[$this->mode]))
        {
            return apply_filters('lsd_dashboard_modes', $this->alert(esc_html__('Not found!', 'listdom'), 'warning'), $this);
        }

        $id = isset($_GET['id']) ? (int) sanitize_text_field($_GET['id']) : 0;

        // Selected post is not a listing
        if ($id > 0 && get_post_type($id) != LSD_Base::PTYPE_LISTING)
        {
            return $this->alert(esc_html__("Sorry! Selected post is not a listing.", 'listdom'), 'error');
        }

        // Show a warning to current user if modification of post is not possible for him/her
        if ($id > 0 && !LSD_Capability::can('edit_listing', 'edit_post', $id))
        {
            return $this->alert(esc_html__("Sorry! You don't have access to modify this listing.", 'listdom'), 'error');
        }

        // Get Post Data
        $this->post = get_post($id);

        if ($id <= 0)
        {
            $this->post = new stdClass();
            $this->post->ID = 0;
        }

        // Dashboard
        ob_start();
        include lsd_template('dashboard/form.php');
        return ob_get_clean();
    }

    public function get_dashboard_form_selected_category_id(): ?int
    {
        $category = (new LSD_Entity_Listing($this->post->ID))->get_data_category();
        if ($category && isset($category->term_id)) return (int) $category->term_id;

        $all_categories = LSD_Taxonomies_Category::get_terms();
        if (is_array($all_categories) && count($all_categories) === 1 && isset($all_categories[0]->term_id))
        {
            return (int) $all_categories[0]->term_id;
        }

        $uncategorized_id = LSD_Main::get_uncategorized_category_id();
        return $uncategorized_id ? (int) $uncategorized_id : null;
    }

    public function dashboard_form_submit(bool $mirror = false): void
    {
        include lsd_template('dashboard/form/submit.php');
    }

    public function form_id(string $id): string
    {
        return $this->form_id_suffix === '' ? $id : $id . '_' . $this->form_id_suffix;
    }

    public function profile()
    {
        if (!get_current_user_id()) return $this->auth();

        $menu_ids = $this->menu_ids();
        if (!isset($menu_ids[$this->mode]))
        {
            return apply_filters('lsd_dashboard_modes', $this->alert(esc_html__('Not found!', 'listdom'), 'warning'), $this);
        }

        // Dashboard
        ob_start();
        include lsd_template('dashboard/profile.php');
        return ob_get_clean();
    }

    public function attributes(LSD_Shortcodes_Dashboard $dashboard)
    {
        (new LSD_PTypes_Listing())
            ->metabox_attributes($dashboard->post);
    }

    public function redirect()
    {
        if (
            !get_current_user_id() &&
            !$this->allows_guest_submission() &&
            isset($this->settings['submission_guest_redirect']) &&
            $this->settings['submission_guest_redirect'] &&
            is_page() &&
            LSD_Dashboard::is_dashboard()
        )
        {
            $url = wp_login_url();

            // The configured login page can be the dashboard itself.
            $page_id = get_queried_object_id();
            if ($page_id && url_to_postid($url) === $page_id) return;

            wp_redirect($url);
            exit;
        }
    }

    public function is_enabled($module, $listing_id = 0)
    {
        if ($module === 'remark' && !LSD_Components::remark()) return false;
        if ($module === 'embed' && !LSD_Components::embed()) return false;
        if ($module === 'faq' && !LSD_Components::faq()) return false;

        $enabled = true;

        // Module is disabled
        if (isset($this->settings['submission_module'][$module]) && !$this->settings['submission_module'][$module]) $enabled = false;

        // Module is enabled only for admin and editor
        if (isset($this->settings['submission_module'][$module]) && $this->settings['submission_module'][$module] == 2 && !current_user_can('edit_others_pages')) $enabled = false;

        // Apply Filters
        return apply_filters('lsd_dashboard_modules_status', $enabled, $module, $listing_id);
    }

    public function featured_image_from_gallery(): bool
    {
        return !empty($this->settings['submission_featured_image_from_gallery']) && $this->is_enabled('gallery');
    }

    public function is_required($field)
    {
        $required = false;

        // Field is required
        if (isset($this->settings['submission_fields'][$field]['required']) && $this->settings['submission_fields'][$field]['required']) $required = true;

        if ($required && isset($this->settings['submission_contact_fields']) && is_array($this->settings['submission_contact_fields']))
        {
            $contact_fields = $this->settings['submission_contact_fields'];
            $contact_field_keys = ['email', 'phone', 'website', 'contact_address'];

            if (in_array($field, $contact_field_keys, true) && isset($contact_fields[$field]) && !$contact_fields[$field]) $required = false;
        }

        // Apply Filters
        $required = apply_filters('lsd_dashboard_field_required', $required, $field);

        if (!$required && $field === '_gallery' && $this->featured_image_from_gallery() && $this->is_enabled('image'))
            return $this->is_required('featured_image');

        return $required;
    }

    public function required_html($field)
    {
        echo $this->is_required($field) ? ' ' . LSD_Base::REQ_HTML : '';
    }

    public function menus(): string
    {
        // Apply Filters
        $menus = $this->menu_ids();

        // Current Page
        $current = isset($_GET['mode']) ? sanitize_text_field($_GET['mode']) : sanitize_key($this->widget_options['default_active_section'] ?? $this->get_default_mode($menus));
        if (!isset($menus[$current])) $current = $this->get_default_mode($menus);

        $sidebar_status = $this->sidebar_status ?? 'default';
        $horizontal_mode = $this->sidebar_horizontal_mode ?? 'default';
        $initial_mode = $sidebar_status === 'compact' ? 'compact' : 'default';

        $mobile_behavior = sanitize_key($this->widget_options['mobile_behavior'] ?? '');
        $menu_id = uniqid('lsd-dashboard-menu-');
        $output = '<div class="lsd-dashboard-menu-container" data-sidebar-status="' . esc_attr($sidebar_status) . '" data-horizontal-mode="' . esc_attr($horizontal_mode) . '">';
        if (in_array($mobile_behavior, ['hamburger', 'overlay'], true))
        {
            $output .= '<button type="button" class="lsd-dashboard-mobile-toggle" aria-expanded="false" aria-controls="' . esc_attr($menu_id) . '">'
                . '<i class="lsd-fe-icon fa-solid fa-bars" aria-hidden="true"></i>'
                . '<span class="screen-reader-text">' . esc_html__('Toggle dashboard menu', 'listdom') . '</span>'
                . '</button>';
        }

        $menu_classes = ['lsd-dashboard-menus'];
        $active_indicator = sanitize_key($this->widget_options['active_item_indicator'] ?? 'background');
        if (in_array($active_indicator, ['background', 'border', 'underline', 'none'], true)) $menu_classes[] = 'lsd-dashboard-menu-indicator-' . $active_indicator;
        if (($this->widget_options['show_menu_icons'] ?? true) === false) $menu_classes[] = 'lsd-dashboard-menu-icons-hidden';
        if (($this->widget_options['show_menu_labels'] ?? true) === false) $menu_classes[] = 'lsd-dashboard-menu-labels-hidden';

        if ($sidebar_status === 'horizontal' && $horizontal_mode === 'carousel')
        {
            $menu_classes[] = 'lsd-dashboard-menus-carousel';
            $menu_classes[] = 'lsd-owl-carousel';
        }

        $output .= '<ul id="' . esc_attr($menu_id) . '" class="' . esc_attr(implode(' ', $menu_classes)) . '">';

        $visible_menus = $menus;
        $dropdown_menus = [];
        $dropdown_limit = 5;

        if ($sidebar_status === 'horizontal' && $horizontal_mode === 'dropdown' && count($menus) > $dropdown_limit)
        {
            $visible_menus = array_slice($menus, 0, $dropdown_limit, true);
            $dropdown_menus = array_slice($menus, $dropdown_limit, null, true);
        }

        $show_icons = ($this->widget_options['show_menu_icons'] ?? true) !== false;
        $show_labels = ($this->widget_options['show_menu_labels'] ?? true) !== false;
        $render_menu_item = function ($key, $menu, $current, $extra_classes = '') use ($show_icons, $show_labels)
        {
            $target = $menu['target'] ?? '_self';
            $icon = $menu['icon'] ?? 'fas fa-tachometer-alt';
            $id = $menu['id'] ?? 'lsd_dashboard_menus_' . $key;
            $id = $this->form_id($id);
            $url = $menu['url'] ?? '#';
            $rel = trim((string) ($menu['rel'] ?? ''));
            $label = $menu['label'] ?? '';

            $classes = [];
            if (trim($extra_classes) !== '') $classes[] = trim($extra_classes);
            if ($current == $key) $classes[] = 'lsd-active';

            $class_attribute = count($classes) ? ' class="' . esc_attr(implode(' ', $classes)) . '"' : '';

            $item  = '<li id="' . esc_attr($id) . '"' . $class_attribute . '>';
            $accessible_label = trim((string) $label);
            if ($accessible_label === '') $accessible_label = trim((string) ($menu['default_label'] ?? $key));
            $aria_label = !$show_labels ? ' aria-label="' . esc_attr($accessible_label) . '"' : '';
            $rel_attribute = $rel !== '' ? ' rel="' . esc_attr($rel) . '"' : '';
            $item .= '<a href="' . esc_url($url) . '" target="' . esc_attr($target) . '"' . $rel_attribute . $aria_label . '>';
            if ($show_icons)
            {
                if (!empty($menu['icon_html']))
                {
                    $icon_html = str_replace(['webilia-icon', 'wbli-'], ['wui-icon', 'wui-icon--'], $menu['icon_html']);
                    $icon_html = preg_replace('/(?<![\w-])wbli(?![\w-])/', 'wui-icon', $icon_html);
                    $item .= LSD_Kses::full($icon_html);
                }
                else
                {
                    $icon = str_replace(['webilia-icon', 'wbli-'], ['wui-icon', 'wui-icon--'], $icon);
                    $icon = preg_replace('/(?<![\w-])wbli(?![\w-])/', 'wui-icon', $icon);
                    if (strpos($icon, 'wui-icon--') !== false
                        && !preg_match('/(?:^|\s)wui-icon(?:\s|$)/', $icon)) $icon = 'wui-icon ' . $icon;
                    $item .= '<i class="lsd-fe-icon ' . esc_attr($icon) . '" aria-hidden="true"></i>';
                }
            }
            if ($show_labels) $item .= '<span class="lsd-dashboard-menu-label">' . esc_html($label) . '</span>';
            $item .= '</a>';
            $item .= '</li>';

            return $item;
        };

        foreach ($visible_menus as $key => $menu)
        {
            $output .= $render_menu_item($key, $menu, $current);
        }

        if (!empty($dropdown_menus))
        {
            $more_classes = 'lsd-dashboard-menu-more';
            if (isset($dropdown_menus[$current])) $more_classes .= ' lsd-active';

            $output .= '<li class="' . esc_attr($more_classes) . '">';
            $output .= '<button type="button" class="lsd-dashboard-menu-more-trigger" aria-haspopup="true" aria-expanded="false">';
            $output .= '<i class="lsd-fe-icon fa-solid fa-ellipsis" aria-hidden="true"></i>';
            $output .= '<span class="screen-reader-text">' . esc_html__('Open additional dashboard links', 'listdom') . '</span>';
            $output .= '</button>';
            $output .= '<ul class="lsd-dashboard-menu-more-list">';
            foreach ($dropdown_menus as $key => $menu)
            {
                $output .= $render_menu_item($key, $menu, $current, 'lsd-dashboard-menu-more-item');
            }
            $output .= '</ul>';
            $output .= '</li>';
        }

        if ($sidebar_status === 'compact')
        {
            $is_expanded = $initial_mode !== 'compact';
            $aria_expanded = $is_expanded ? 'true' : 'false';
            $icon_class = $is_expanded ? 'fa-long-arrow-left' : 'fa-long-arrow-right';
            $output .= '<li class="lsd-dashboard-menu-toggle">';
            $output .= '<button type="button" class="lsd-dashboard-menu-toggle-trigger" aria-label="' . esc_attr__('Toggle dashboard menu', 'listdom') . '" aria-expanded="' . esc_attr($aria_expanded) . '" data-initial-mode="' . esc_attr($initial_mode) . '">';
            $output .= '<i class="lsd-fe-icon fa-solid ' . esc_attr($icon_class) . '" aria-hidden="true"></i>';
            $output .= '<span class="screen-reader-text">' . esc_html__('Toggle dashboard menu', 'listdom') . '</span>';
            $output .= '</button>';
            $output .= '</li>';
        }
        $output .= '</ul>';

        $output .= '</div>';
        return $output;
    }

    public function menu_ids(bool $include_disabled = false, bool $include_widget_menus = true): array
    {
        // Refresh settings for the currently active site.
        $settings = LSD_Options::settings();

        // Keep the instance settings synchronized for the remaining methods.
        $this->settings = $settings;

        // Menus Data
        $order_menus = isset($settings['dashboard_menus']) && is_array($settings['dashboard_menus']) ? $settings['dashboard_menus'] : [];
        $statuses = isset($settings['dashboard_menu_builtin_status']) && is_array($settings['dashboard_menu_builtin_status']) ? $settings['dashboard_menu_builtin_status'] : [];
        $data = isset($settings['dashboard_menu_builtin']) && is_array($settings['dashboard_menu_builtin']) ? $settings['dashboard_menu_builtin'] : [];

        // Default Menus
        $menus = [];
        if ($include_disabled || (
            (int) ($statuses['manage'] ?? 1) === 1 &&
            is_user_logged_in() &&
            (LSD_Capability::can('edit_listings', 'edit_posts') || $this->listing_counts())
        ))
        {
            $manage_label = $data['manage']['label'] ?? '';
            $manage_icon = $data['manage']['icon'] ?? '';
            $menus['manage'] = [
                'label' => $manage_label !== '' ? $manage_label : esc_html__('Dashboard', 'listdom'),
                'default_label' => esc_html__('Dashboard', 'listdom'),
                'id' => 'lsd_dashboard_menus_manage',
                'url' => $this->add_qs_var('mode', 'manage', $this->url),
                'icon' => $manage_icon !== '' ? $manage_icon : 'fas fa-tachometer-alt',
            ];
        }

        // Add Listing Menu
        if ((LSD_Capability::can('edit_listings', 'edit_posts') || $this->allows_guest_submission()) && ($include_disabled || !isset($statuses['form']) || (int) $statuses['form'] === 1))
        {
            $form_label = $data['form']['label'] ?? '';
            $form_icon = $data['form']['icon'] ?? '';
            $menus['form'] = [
                'label' => $form_label !== '' ? $form_label : esc_html__('Add Listing', 'listdom'),
                'default_label' => esc_html__('Add Listing', 'listdom'),
                'id' => 'lsd_dashboard_menus_form',
                'url' => $this->add_qs_var('mode', 'form', $this->url),
                'icon' => $form_icon !== '' ? $form_icon : 'far fa-plus-square',
            ];
        }

        // Profile Menu
        if (get_current_user_id() && ($include_disabled || !isset($statuses['profile']) || (int) $statuses['profile'] === 1))
        {
            $profile_label = $data['profile']['label'] ?? '';
            $profile_icon = $data['profile']['icon'] ?? '';
            $menus['profile'] = [
                'label' => $profile_label !== '' ? $profile_label : esc_html__('Profile Setting', 'listdom'),
                'default_label' => esc_html__('Profile Setting', 'listdom'),
                'id' => 'lsd_dashboard_menus_profile',
                'url' => $this->add_qs_var('mode', 'profile', $this->url),
                'icon' => $profile_icon !== '' ? $profile_icon : 'fas fa-user',
            ];
        }

        // Account Overview Menu
        if ($include_disabled || (is_user_logged_in() && (int) ($statuses['account-overview'] ?? 1) === 1))
        {
            $menus['account-overview'] = [
                'label' => esc_html__('Account Overview', 'listdom'),
                'default_label' => esc_html__('Account Overview', 'listdom'),
                'id' => 'lsd_dashboard_menus_account_overview',
                'url' => $this->add_qs_var('mode', 'account-overview', $this->url),
                'icon' => 'fas fa-user-circle',
            ];
        }

        // Logout Menu
        if (get_current_user_id() && ($include_disabled || !isset($statuses['logout']) || (int) $statuses['logout'] === 1))
        {
            $logout_label = $data['logout']['label'] ?? '';
            $logout_icon = $data['logout']['icon'] ?? '';
            $menus['logout'] = [
                'label' => $logout_label !== '' ? $logout_label : esc_html__('Logout', 'listdom'),
                'default_label' => esc_html__('Logout', 'listdom'),
                'id' => 'lsd_dashboard_menus_logout',
                'url' => wp_logout_url(LSD_Portal::is_account_page() ? LSD_Portal::url('login') : ''),
                'icon' => $logout_icon !== '' ? $logout_icon : 'fas fa-sign-out-alt',
            ];
        }

        // Keep runtime eligibility separate from the complete settings catalog.
        $menus = apply_filters('lsd_dashboard_menus', $menus, $this, $include_disabled);

        $widget_options = $include_widget_menus && is_array($this->widget_options) ? $this->widget_options : [];
        $custom_menu_items = isset($widget_options['custom_menu_items']) && is_array($widget_options['custom_menu_items']) ? $widget_options['custom_menu_items'] : [];
        $custom_menus = [];
        foreach ($custom_menu_items as $index => $custom_menu)
        {
            if (!is_array($custom_menu) || trim((string) ($custom_menu['label'] ?? '')) === '') continue;

            $key = sanitize_key($custom_menu['slug'] ?? '');
            if ($key === '') $key = 'custom-' . (int) $index;
            if ((int) ($custom_menu['enabled'] ?? 1) !== 1) continue;
            if (!LSD_Dashboard_Access::allows($custom_menu)) continue;
            if (isset($custom_menus[$key])) continue;
            if (isset($menus[$key]))
            {
                if ($include_disabled || !isset($statuses[$key]) || (int) $statuses[$key] !== 0) continue;
                unset($menus[$key]);
            }

            $icon = (string) ($custom_menu['icon'] ?? 'fas fa-link');
            $icon_html = strpos($icon, '<') !== false ? $icon : '';
            $icon_class = $icon_html ? '' : implode(' ', array_filter(array_map('sanitize_html_class', preg_split('/\s+/', $icon))));
            $custom_url = esc_url_raw($custom_menu['url'] ?? '');
            $has_content = trim((string) ($custom_menu['content'] ?? '')) !== '';
            if ($has_content) $custom_url = $this->add_qs_var('mode', $key, $this->url);

            $custom_menus[$key] = [
                'label' => sanitize_text_field($custom_menu['label']),
                'default_label' => sanitize_text_field($custom_menu['label']),
                'id' => 'lsd_dashboard_menus_' . $key,
                'url' => $custom_url,
                'target' => $has_content || ($custom_menu['target'] ?? '_self') !== '_blank' ? '_self' : '_blank',
                'rel' => $has_content ? '' : sanitize_text_field($custom_menu['rel'] ?? ''),
                'icon' => $icon_class ?: 'fas fa-link',
                'icon_html' => $icon_html,
                'login_status' => ($custom_menu['login_status'] ?? 'required') === 'optional' ? 'optional' : 'required',
            ];
        }

        $visible_menu_items = isset($widget_options['visible_menu_items']) && is_array($widget_options['visible_menu_items'])
            ? array_values(array_filter(array_map('sanitize_key', $widget_options['visible_menu_items'])))
            : [];
        if (array_key_exists('visible_menu_items', $widget_options))
            $menus = array_intersect_key($menus, array_flip($visible_menu_items));

        foreach ($custom_menus as $key => $custom_menu)
        {
            if (!isset($menus[$key])) $menus[$key] = $custom_menu;
        }
        foreach ($menus as $key => $menu)
        {
            if (!$include_disabled && !isset($custom_menus[$key]) && isset($statuses[$key]) && (int) $statuses[$key] === 0)
            {
                unset($menus[$key]);
                continue;
            }

            if (!isset($custom_menus[$key]) && isset($data[$key]) && is_array($data[$key]))
            {
                $override_label = $data[$key]['label'] ?? '';
                $override_icon = $data[$key]['icon'] ?? '';

                if ($override_label !== '') $menus[$key]['label'] = $override_label;
                if ($override_icon !== '') $menus[$key]['icon'] = $override_icon;
            }
        }

        // Order Menus
        if (!empty($order_menus) && $this->is_pro)
        {
            $ordered_menus = [];
            foreach ($order_menus as $menu_id)
            {
                foreach ($menus as $key => $menu)
                {
                    if (($menu['id'] ?? '') === $menu_id)
                    {
                        $ordered_menus[$key] = $menu;
                        unset($menus[$key]);
                        break;
                    }
                }
            }

            $menus = array_merge($ordered_menus, $menus);
        }

        return $menus;
    }

    public function get_default_mode(?array $menus = null): string
    {
        if ($menus === null) $menus = $this->menu_ids();
        foreach ($menus as $key => $menu)
        {
            if ($key === 'logout') continue;

            $url = $menu['url'] ?? '';
            if ($url !== '' && strpos($url, 'mode=') !== false) return $key;
        }

        return '';
    }

    public function get_form_link($listing_id = null): string
    {
        $url = $this->add_qs_var('mode', 'form', $this->url);

        // Edit Mode
        if ($listing_id) $url = $this->add_qs_var('id', $listing_id, $url);

        return $url;
    }

    public function empty(array $args = []): void
    {
        $action = $args['action'] ?? null;
        $quick_actions = $args['quick_actions'] ?? null;
        $classes = $args['classes'] ?? [];

        if (($args['use_widget_empty_state'] ?? true) && $this->mode === 'manage' && !empty($this->widget_options))
        {
            if (isset($this->widget_options['empty_state_title']) && trim((string) $this->widget_options['empty_state_title']) !== '') $args['title'] = $this->widget_options['empty_state_title'];
            if (isset($this->widget_options['empty_state_description'])) $args['description'] = $this->widget_options['empty_state_description'];

            if (($this->widget_options['empty_show_cta'] ?? true) === false) $action = [];
            else if (isset($this->widget_options['empty_cta_label']) && trim((string) $this->widget_options['empty_cta_label']) !== '')
            {
                $has_cta_url = !empty($this->widget_options['empty_cta_url']);
                if (!$has_cta_url && !isset($this->menu_ids()['form'])) $action = [];
                else
                {
                    $action = [
                        'label' => $this->widget_options['empty_cta_label'],
                        'url' => $has_cta_url ? $this->widget_options['empty_cta_url'] : $this->get_form_link(),
                        'target' => $has_cta_url ? ($this->widget_options['empty_cta_target'] ?? '_self') : '_self',
                        'rel' => $has_cta_url ? ($this->widget_options['empty_cta_rel'] ?? '') : '',
                        'class' => 'lsd-general-button',
                        'icon' => $this->widget_options['empty_cta_icon'] ?? '',
                    ];
                }
            }
        }

        $empty_state = [
            'title' => isset($args['title']) ? (string) $args['title'] : esc_html__('Nothing here yet', 'listdom'),
            'description' => isset($args['description']) ? (string) $args['description'] : esc_html__('There is no data to show right now.', 'listdom'),
            'image' => isset($args['image']) && trim((string) $args['image']) !== '' ? (string) $args['image'] : 'img/dashboard/no-listings.svg',
            'icon' => $this->mode === 'manage' ? ($this->widget_options['empty_state_icon'] ?? '') : '',
            'action' => is_array($action) ? $action : [],
            'quick_actions' => is_array($quick_actions) ? $quick_actions : [],
            'classes' => is_array($classes) ? $classes : [],
        ];

        include lsd_template('dashboard/empty.php');
    }

    public function save()
    {
        // Nonce is not set!
        if (!isset($_POST['_wpnonce'])) $this->response(['success' => 0, 'message' => esc_html__('Security nonce is missing!', 'listdom')]);

        // Nonce is not valid!
        if (!wp_verify_nonce(sanitize_text_field($_POST['_wpnonce']), 'lsd_dashboard')) $this->response(['success' => 0, 'message' => esc_html__('Security nonce is not valid!', 'listdom')]);

        // Guest submissions are disabled!
        if (!get_current_user_id() && !$this->allows_guest_submission()) $this->response(['success' => 0, 'message' => esc_html__('Guest submission is not allowed!', 'listdom')]);

        // Authenticated users must have permission to create listings.
        if (get_current_user_id() && !LSD_Capability::can('edit_listings', 'edit_posts')) $this->response(['success' => 0, 'message' => esc_html__('You are not allowed to create listings!', 'listdom')]);

        $g_recaptcha_response = isset($_POST['g-recaptcha-response']) ? sanitize_text_field($_POST['g-recaptcha-response']) : null;
        if (!LSD_Main::grecaptcha_check($g_recaptcha_response)) $this->response(['success' => 0, 'message' => esc_html__("Google recaptcha is invalid.", 'listdom')]);

        // Registration Method
        $guest_registration = $this->settings['submission_guest_registration'] ?? 'approval';

        // Additional Validations
        $valid = apply_filters('lsd_dashboard_validate_request', true);
        if ($valid !== true) $this->response(['success' => 0, 'message' => $valid]);

        $id = isset($_POST['id']) ? (int) sanitize_text_field($_POST['id']) : 0;

        if ($id > 0)
        {
            $listing = get_post($id);

            if (!isset($listing->ID) || $listing->post_type !== LSD_Base::PTYPE_LISTING) $this->response(['success' => 0, 'message' => esc_html__('The listing is not available!', 'listdom')]);
            if (!current_user_can('edit_post', $id) || (get_current_user_id() !== (int) $listing->post_author && !current_user_can('edit_others_posts'))) $this->response(['success' => 0, 'message' => esc_html__('You are not allowed to edit this listing!', 'listdom')]);
            if ($listing->post_status === LSD_Base::STATUS_TRASH) $this->response(['success' => 0, 'message' => esc_html__('Please restore this listing before editing it.', 'listdom')]);
        }

        $lsd = $_POST['lsd'] ?? [];
        $raw_lsd = $lsd;
        if (LSD_Components::remark() || array_key_exists('remark', $lsd))
            $lsd['remark'] = isset($lsd['remark']) && is_scalar($lsd['remark']) ? wp_kses_post(wp_unslash((string) $lsd['remark'])) : '';
        $social = $lsd['sc'] ?? []; // Social
        $tax = isset($_POST['tax_input']) && is_array($_POST['tax_input']) ? $_POST['tax_input'] : [];
        $listing_categories = isset($lsd['listing_categories']) && is_array($lsd['listing_categories'])
            ? array_values(array_filter(array_map('intval', $lsd['listing_categories'])))
            : [];
        $additional_categories = isset($lsd['additional_categories']) && is_array($lsd['additional_categories'])
            ? array_values(array_filter(array_map('intval', $lsd['additional_categories'])))
            : [];
        $lsd['listing_categories'] = array_values(array_unique(array_merge($listing_categories, $additional_categories)));

        $consent = isset($lsd['privacy_consent']) ? sanitize_text_field($lsd['privacy_consent']) : '';
        $consent_enabled = LSD_Privacy::is_consent_enabled('dashboard');
        if ($consent_enabled && $consent !== '1') $this->response(['success' => 0, 'message' => LSD_Privacy::consent_required_text()]);
        if (!$consent_enabled && isset($lsd['privacy_consent'])) unset($lsd['privacy_consent']);

        $post_title = isset($lsd['title']) ? sanitize_text_field($lsd['title']) : '';
        $post_content = $lsd['content'] ?? '';
        $post_excerpt = $lsd['excerpt'] ?? '';

        if (!trim($post_title)) $this->response(['success' => 0, 'message' => esc_html__('Please fill listing title field!', 'listdom')]);

        $guest_email = $lsd['guest_email'] ?? '';
        if (!get_current_user_id() && !trim($guest_email)) $this->response(['success' => 0, 'message' => esc_html__('Please insert your email!', 'listdom')]);

        // Password Validation
        $guest_password = $lsd['guest_password'] ?? '';
        if (!get_current_user_id() && $guest_registration === 'submission')
        {
            $valid = LSD_Security::password($guest_password);
            if (is_wp_error($valid)) $this->response(['success' => 0, 'message' => $valid->get_error_message()]);
        }

        // Gallery
        if (isset($lsd['_gallery']) && is_array($lsd['_gallery'])) $lsd['gallery'] = $lsd['_gallery'];
        if (isset($lsd['_gallery_alt']) && is_array($lsd['_gallery_alt']))
        {
            $lsd['gallery_alt'] = $lsd['_gallery_alt'];
            unset($lsd['_gallery_alt']);
        }

        $gallery_mode = '';
        if ($this->featured_image_from_gallery())
        {
            $gallery_mode = 'featured_image';
            $gallery = [];
            foreach ((array) ($lsd['gallery'] ?? []) as $image_id)
            {
                $image_id = filter_var($image_id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($image_id && wp_attachment_is_image($image_id) && wp_get_attachment_image_src($image_id, 'thumbnail'))
                    $gallery[] = $image_id;
            }
            $lsd['_gallery'] = $lsd['gallery'] = $gallery;
            unset($lsd['featured_image'], $lsd['featured_image_alt']);
        }
        else if (!empty($this->settings['submission_featured_image_from_gallery']))
        {
            $gallery_mode = 'preserve';
            unset($lsd['_gallery'], $lsd['_gallery_alt'], $lsd['gallery'], $lsd['gallery_alt']);
        }

        $manual_image_allowed = $this->is_enabled('image') && (
            $gallery_mode === '' ||
            ($gallery_mode === 'preserve' && ($this->allows_guest_submission() || LSD_Capability::can('upload_files')))
        );
        if ($gallery_mode === 'preserve' && !$manual_image_allowed) unset($lsd['featured_image'], $lsd['featured_image_alt']);

        // Embeds
        if (isset($lsd['_embeds']) && is_array($lsd['_embeds']))
        {
            $lsd['embeds'] = $lsd['_embeds'];
            unset($lsd['_embeds']);
        }

        // FAQs
        if (isset($lsd['_faqs']) && is_array($lsd['_faqs']))
        {
            $lsd['faqs'] = $lsd['_faqs'];
            unset($lsd['_faqs']);
        }

        // Required Fields
        $fields = (new LSD_Dashboard())->fields();

        // Validate
        $errors = [
            'list' => [],
            'fields' => [],
        ];
        foreach ($fields as $f => $field)
        {
            if ($f === 'featured_image' && $gallery_mode === 'featured_image') continue;

            // Not Required
            if (!$this->is_required($f)) continue;

            // Field module
            $module = $field['module'] ?? null;

            // Related module is not enabled
            if ($module && !$this->is_enabled($module)) continue;

            // Needed Capability
            $capability = $field['capability'] ?? null;

            // Current user is not permitted
            if ($capability && !$this->allows_guest_submission() && !LSD_Capability::can($capability)) continue;

            $value = null;
            if (isset($lsd[$f])) $value = $lsd[$f];
            else if (isset($tax[$f])) $value = $tax[$f];
            else if (isset($social[$f])) $value = $social[$f];
            else if (isset($_POST[$f])) $value = $_POST[$f];
            if ($f === 'ava')
            {
                $valid = true;
                if (!is_array($value)) $valid = false;
                else
                {
                    foreach (LSD_Main::get_weekdays() as $weekday)
                    {
                        $daycode = $weekday['code'];
                        $day = $value[$daycode] ?? [];
                        $hours = isset($day['hours']) ? trim((string) $day['hours']) : '';
                        $off = isset($day['off']) && $day['off'];
                        if ($hours === '' && !$off)
                        {
                            $valid = false;
                            break;
                        }
                    }
                }

                if (!$valid) $errors['list'][] = esc_html__('Please set work hours or mark off for all days!', 'listdom');
                continue;
            }

            if (is_array($value) && !count($value)) $errors['list'][] = sprintf(
                /* translators: %s: Field label. */
                esc_html__('At-least one value for %s field is required!', 'listdom'),
                strtolower($field['label'])
            );
            else if (!is_array($value) && trim((string) $value) === '') $errors['list'][] = sprintf(
                /* translators: %s: Field label. */
                esc_html__('%s field is required!', 'listdom'),
                $field['label']
            );
        }

        // Restrictions
        $restrictions = $this->get_restriction_rules();

        $max_upload_size_kb = !empty($restrictions['max_upload_size'])
            ? (int) $restrictions['max_upload_size']
            : 0;

        // Maximum Gallery Images
        if (trim($restrictions['max_gallery_images']) != '' && isset($lsd['gallery']) && is_array($lsd['gallery']) && count($lsd['gallery']) > $restrictions['max_gallery_images'])
        {
            $errors['list'][] = sprintf(
                /* translators: 1: Allowed number of gallery images, 2: Number of uploaded images. */
                esc_html__("You can only upload a maximum of %1\$s gallery images. You've uploaded %2\$s.", 'listdom'),
                $restrictions['max_gallery_images'],
                count($lsd['gallery'])
            );
        }

        // Maximum Image Size
        if ($max_upload_size_kb && isset($lsd['gallery']) && is_array($lsd['gallery']))
        {
            // Convert the maximum image size from KB to bytes
            $max_image_size_bytes = $max_upload_size_kb * 1024;

            foreach ($lsd['gallery'] as $image_id)
            {
                $image_path = get_attached_file($image_id);
                if (file_exists($image_path))
                {
                    $file_size = filesize($image_path);

                    // Get the image name
                    $image_name = get_post_meta($image_id, '_wp_attached_file', true);
                    $image_name = basename($image_name); // Get the file name from the path

                    // Check if the file size exceeds the maximum allowed size
                    if ($file_size > $max_image_size_bytes)
                    {
                        $errors['list'][] = sprintf(
                            /* translators: 1: Image file name, 2: Maximum allowed size in KB, 3: Current size in KB. */
                            esc_html__("The image '%1\$s' exceeds the maximum allowed size of %2\$s KB. The image size is %3\$s KB.", 'listdom'),
                            esc_html($image_name),
                            $max_upload_size_kb,
                            round($file_size / 1024) // Convert bytes to KB
                        );
                    }
                }
            }
        }

        // Featured image restriction
        if ($max_upload_size_kb && $manual_image_allowed)
        {
            $featured_image_id = isset($lsd['featured_image']) ? (int) $lsd['featured_image'] : 0;
            if ($featured_image_id)
            {
                $image_path = get_attached_file($featured_image_id);
                if ($image_path && file_exists($image_path))
                {
                    $file_size = filesize($image_path);

                    if ($file_size > $max_upload_size_kb * 1024)
                    {
                        $image_name = basename($image_path);
                        $message = sprintf(
                            /* translators: 1: Image file name, 2: Maximum allowed size in KB, 3: Current size in KB. */
                            esc_html__("The featured image '%1\$s' exceeds the maximum allowed size of %2\$s KB. The image size is %3\$s KB.", 'listdom'),
                            esc_html($image_name),
                            $max_upload_size_kb,
                            round($file_size / 1024)
                        );

                        $errors['list'][] = $message;
                        $errors['fields']['featured_image'] = $message;
                    }
                }
            }
        }

        // Custom attribute image restrictions
        if ($max_upload_size_kb && isset($lsd['attributes']) && is_array($lsd['attributes']))
        {
            $attribute_details = [];
            foreach (LSD_Main::get_attributes_details() as $attribute_detail)
            {
                if (($attribute_detail['field_type'] ?? '') !== 'image') continue;

                $slug = $attribute_detail['slug'] ?? '';
                if (!$slug) continue;

                $attribute_details[$slug] = $attribute_detail;
            }

            if (!empty($attribute_details))
            {
                foreach ($lsd['attributes'] as $attribute_slug => $attribute_value)
                {
                    if (!isset($attribute_details[$attribute_slug])) continue;

                    $image_id = (int) $attribute_value;
                    if (!$image_id) continue;

                    $image_path = get_attached_file($image_id);
                    if (!$image_path || !file_exists($image_path)) continue;

                    $file_size = filesize($image_path);
                    if ($file_size <= $max_upload_size_kb * 1024) continue;

                    $attribute_name = $attribute_details[$attribute_slug]['name'] ?? '';
                    $attribute_label = trim((string) $attribute_name) !== ''
                        ? sanitize_text_field($attribute_name)
                        : $attribute_slug;

                    $image_name = basename($image_path);
                    $message = sprintf(
                        /* translators: 1: Custom field label, 2: Image file name, 3: Maximum allowed size in KB, 4: Current size in KB. */
                        esc_html__('The image selected for "%1$s" (%2$s) exceeds the maximum allowed size of %3$s KB. The image size is %4$s KB.', 'listdom'),
                        esc_html($attribute_label),
                        esc_html($image_name),
                        $max_upload_size_kb,
                        round($file_size / 1024)
                    );

                    $errors['list'][] = $message;
                    if (!isset($errors['fields']['attribute_images'])) $errors['fields']['attribute_images'] = [];
                    $errors['fields']['attribute_images'][$attribute_slug] = $message;
                }
            }
        }

        // Custom attribute file restrictions
        if (isset($lsd['attributes']) && is_array($lsd['attributes']))
        {
            $attribute_details = [];
            foreach (LSD_Main::get_attributes_details() as $attribute_detail)
            {
                if (($attribute_detail['field_type'] ?? '') !== 'file') continue;

                $slug = $attribute_detail['slug'] ?? '';
                if (!$slug) continue;

                $attribute_details[$slug] = $attribute_detail;
            }

            if (!empty($attribute_details))
            {
                foreach ($lsd['attributes'] as $attribute_slug => $attribute_value)
                {
                    if (!isset($attribute_details[$attribute_slug])) continue;

                    $attribute_name = $attribute_details[$attribute_slug]['name'] ?? '';
                    $attribute_label = trim((string) $attribute_name) !== ''
                        ? sanitize_text_field($attribute_name)
                        : $attribute_slug;

                    $term_id = isset($attribute_details[$attribute_slug]['id']) ? (int) $attribute_details[$attribute_slug]['id'] : 0;
                    $validation = LSD_Entity_Listing::validate_file_attribute_value($attribute_value, $term_id, $attribute_label, true);

                    if ($validation['valid'])
                    {
                        $lsd['attributes'][$attribute_slug] = $validation['value'] ?? '';
                        continue;
                    }

                    $message = $validation['message'] ?? '';
                    if (!$message) continue;

                    $errors['list'][] = $message;
                    if (!isset($errors['fields']['attribute_files'])) $errors['fields']['attribute_files'] = [];
                    $errors['fields']['attribute_files'][$attribute_slug] = $message;
                }
            }
        }

        // Description Length
        if (trim($restrictions['description_length']) != '' && strlen(trim(wp_strip_all_tags($post_content))) > $restrictions['description_length'])
        {
            $errors['list'][] = sprintf(
                /* translators: 1: Allowed character count, 2: Current character count. */
                esc_html__("The maximum length for listing content is %1\$s characters. You've written %2\$s characters.", 'listdom'),
                $restrictions['description_length'],
                strlen(trim(wp_strip_all_tags($post_content)))
            );
        }

        $tags = isset($_POST['tags']) ?
            (is_array($_POST['tags']) ? $_POST['tags'] : explode(',', $_POST['tags']))
            : [];

        // Maximum Tags
        if (trim($restrictions['max_tags']) != '' && $this->is_enabled('tags') && count($tags) > $restrictions['max_tags'])
        {
            $errors['list'][] = sprintf(
                /* translators: 1: Maximum allowed tags, 2: Current tag count. */
                esc_html__("The maximum allowed tags is %1\$s tags. You've added %2\$s tags.", 'listdom'),
                $restrictions['max_tags'],
                count(explode(',', $_POST['tags']))
            );
        }

        // There are some Errors
        if (count($errors['list']))
        {
            $response = [
                'success' => 0,
                'message' => '<ul><li>' . implode('</li><li>', $errors['list']) . '</li></ul>',
            ];

            if (!empty($errors['fields'])) $response['data'] = $errors['fields'];

            $this->response($response);
        }

        // Trigger Event
        do_action('lsd_dashboard_validation', $lsd, $id);

        // Post Status
        $status = 'pending';
        if (current_user_can('publish_posts')) $status = 'publish';

        // Forced Status by Settings
        $forced_listing_status = $this->settings['dashboard_listing_status'] ?? '';
        $apply_forced_status_to_guest = !empty($this->settings['dashboard_listing_status_guest']);
        $is_guest_submission = !get_current_user_id();
        if (
            $id <= 0
            && in_array($forced_listing_status, ['publish', 'pending'], true)
            && (!$is_guest_submission || $apply_forced_status_to_guest)
        ) $status = $forced_listing_status;

        // Filter Listing Status
        $status = apply_filters('lsd_default_listing_status', $status, $lsd);
        $status = apply_filters('lsd_dashboard_listing_status', $status, $lsd);

        // Status by Request
        if (
            (!$forced_listing_status || $id > 0)
            && current_user_can('publish_posts')
            && isset($lsd['listing_status'])
            && trim($lsd['listing_status'])
        )
            $status = $lsd['listing_status'];

        // Create New Listing
        if ($id <= 0)
        {
            $id = wp_insert_post([
                'post_title' => $post_title,
                'post_content' => $post_content,
                'post_excerpt' => $post_excerpt,
                'post_type' => LSD_Base::PTYPE_LISTING,
                'post_status' => $status,
            ]);
        }

        // Update Listing
        wp_update_post([
            'ID' => $id,
            'post_title' => $post_title,
            'post_name' => sanitize_title($post_title),
            'post_content' => $post_content,
            'post_excerpt' => $post_excerpt,
            'post_status' => $status,
        ]);

        // Tags
        if ($this->is_enabled('tags'))
        {
            $tags = isset($_POST['tags']) && is_array($_POST['tags'])
                ? LSD_Taxonomies::name($_POST['tags'], LSD_Base::TAX_TAG)
                : (isset($_POST['tags']) ? sanitize_text_field($_POST['tags']) : '');

            wp_set_post_terms($id, $tags, LSD_Base::TAX_TAG);
        }

        // Locations
        if ($this->is_enabled('locations'))
        {
            $locations = isset($tax[LSD_Base::TAX_LOCATION]) && is_array($tax[LSD_Base::TAX_LOCATION]) ? $tax[LSD_Base::TAX_LOCATION] : [];
            wp_set_post_terms($id, $locations, LSD_Base::TAX_LOCATION);
        }

        // Features
        if ($this->is_enabled('features'))
        {
            $features = isset($tax[LSD_Base::TAX_FEATURE]) && is_array($tax[LSD_Base::TAX_FEATURE]) ? $tax[LSD_Base::TAX_FEATURE] : [];
            wp_set_post_terms($id, LSD_Taxonomies::name($features, LSD_Base::TAX_FEATURE), LSD_Base::TAX_FEATURE);
        }

        // Labels
        if ($this->is_enabled('labels'))
        {
            $labels = isset($tax[LSD_Base::TAX_LABEL]) && is_array($tax[LSD_Base::TAX_LABEL]) ? $tax[LSD_Base::TAX_LABEL] : [];

            // Never persist a configured premium label without active access.
            if (class_exists('\LSDPACLBL\Access'))
            {
                $access = new \LSDPACLBL\Access();
                $package_labels = class_exists('\LSDPACLBL\Addon') && is_callable([\LSDPACLBL\Addon::class, 'package_label_ids']) ? \LSDPACLBL\Addon::package_label_ids((int) $id) : [];
                $labels = array_values(array_unique(array_merge($labels, $package_labels)));
                $labels = array_values(array_filter(array_map('absint', $labels), static function (int $label_id) use ($id, $access, $package_labels): bool
                {
                    return (int) get_term_meta($label_id, 'lsd_product', true) < 1 || $access->is_active((int) $id, $label_id) || in_array($label_id, $package_labels, true);
                }));
            }

            wp_set_post_terms($id, LSD_Taxonomies::name($labels, LSD_Base::TAX_LABEL), LSD_Base::TAX_LABEL);
        }

        // Normalize Category Selections
        $primary_category_id = isset($lsd['listing_category']) ? (int) $lsd['listing_category'] : 0;
        $lsd['listing_categories'] = $primary_category_id
            ? array_values(array_unique(array_merge([$primary_category_id], $lsd['listing_categories'])))
            : array_values(array_unique($lsd['listing_categories']));

        // Featured Image
        if ($manual_image_allowed)
        {
            $featured_image = isset($lsd['featured_image']) ? sanitize_text_field($lsd['featured_image']) : '';

            // Save Featured Image
            if ($featured_image) set_post_thumbnail($id, $featured_image);
            // Delete Featured Image
            else if (has_post_thumbnail($id)) delete_post_thumbnail($id);
        }

        // Publish Listing
        if ($status === 'publish' && get_post_status($id) != 'published') wp_publish_post($id);

        // Sanitization
        array_walk_recursive($lsd, 'sanitize_text_field');
        $lsd = LSD_Entity_Listing::restore_rich_attribute_values($lsd, $raw_lsd);
        $lsd['_lsd_submission'] = 1;

        // Save the Data
        $entity = new LSD_Entity_Listing($id);
        $entity->save($lsd, true, false, $gallery_mode);

        // Assign Author for approved guest listings
        $guest_registration = $this->settings['submission_guest_registration'] ?? 'approval';
        if ($status === 'publish' && $is_guest_submission && $guest_registration === 'approval')
        {
            $guest_email = get_post_meta($id, 'lsd_guest_email', true);
            if (is_email($guest_email))
            {
                $owner_id = (int) get_post_field('post_author', $id);
                if (!$owner_id)
                {
                    $fullname = (string) get_post_meta($id, 'lsd_guest_fullname', true);
                    LSD_User::listing($id, $guest_email, '', $fullname, 'approval');
                }
            }
        }

        if ($status == 'publish') $message = sprintf(
            /* translators: %s: Link to view the published listing. */
            esc_html__('The listing has been published. %s', 'listdom'),
            '<a href="' . get_permalink($id) . '" target="_blank">' . esc_html__('View Listing', 'listdom') . '</a>'
        );
        else $message = esc_html__('The listing has been submitted. It will be reviewed as soon as possible.', 'listdom');

        // Trigger Event
        do_action('lsd_dashboard_save', $id, $lsd);

        // Response
        $this->response(['success' => 1, 'message' => $message, 'data' => ['id' => $id]]);
    }

    public function save_profile()
    {
        // Nonce is not set!
        if (!isset($_POST['_wpnonce'])) $this->response(['success' => 0, 'message' => esc_html__('Security nonce is missing!', 'listdom')]);

        // Nonce is not valid!
        if (!wp_verify_nonce(sanitize_text_field($_POST['_wpnonce']), 'lsd_dashboard_profile')) $this->response(['success' => 0, 'message' => esc_html__('Security nonce is not valid!', 'listdom')]);

        $user_id = get_current_user_id();
        if (!$user_id) $this->response(['success' => 0, 'message' => esc_html__('User not found!', 'listdom')]);

        if (!current_user_can('edit_user', $user_id)) $this->response(['success' => 0, 'message' => esc_html__('You are not allowed to update this profile.', 'listdom')]);

        $lsd = isset($_POST['lsd']) && is_array($_POST['lsd']) ? wp_unslash($_POST['lsd']) : [];

        $profile_fields = LSD_User::profile_edit_fields();
        $current_user = get_userdata($user_id);
        if (!($current_user instanceof WP_User)) $this->response(['success' => 0, 'message' => esc_html__('User not found!', 'listdom')]);

        if (array_key_exists('Tiktok', $lsd) && !array_key_exists('tiktok', $lsd)) $lsd['tiktok'] = $lsd['Tiktok'];
        $allowed = LSD_Portal_Fieldlayout::check_profile_write($lsd, $profile_fields);
        if (is_wp_error($allowed)) $this->response(['success' => 0, 'message' => $allowed->get_error_message()]);

        $custom_fields = LSD_Portal_Fields::validate(wp_unslash($_POST['lsd_user_fields'] ?? []), $current_user->roles, 'edit');
        if (is_wp_error($custom_fields)) $this->response(['success' => 0, 'message' => $custom_fields->get_error_message()]);

        $password = isset($lsd['password']) && is_string($lsd['password']) ? $lsd['password'] : '';
        $confirmation = isset($lsd['confirm_password']) && is_string($lsd['confirm_password']) ? $lsd['confirm_password'] : '';
        $email = !empty($profile_fields['email']) && isset($lsd['email']) && is_string($lsd['email']) ? sanitize_email($lsd['email']) : $current_user->user_email;
        $email_changed = strcasecmp($email, $current_user->user_email) !== 0;
        if ($email_changed && ($password !== '' || $confirmation !== '')) $this->response(['success' => 0, 'message' => __('Please change your email address and password separately using Account Security.', 'listdom')]);
        if ($password !== '' || $confirmation !== '')
        {
            $valid = LSD_Security::password($password, $confirmation);
            if (is_wp_error($valid)) $this->response(['success' => 0, 'message' => $valid->get_error_message()]);
        }
        if ($email_changed)
        {
            $valid = LSD_Security_Account::validate_email($user_id, $email);
            if (is_wp_error($valid)) $this->response(['success' => 0, 'message' => $valid->get_error_message()]);
        }
        if ($email_changed || $password !== '')
        {
            $valid = LSD_Security::reauthenticate($user_id, isset($lsd['current_password']) && is_string($lsd['current_password']) ? $lsd['current_password'] : '', isset($lsd['code']) && is_string($lsd['code']) ? $lsd['code'] : '');
            if (is_wp_error($valid)) $this->response(['success' => 0, 'message' => $valid->get_error_message()]);
        }
        if (LSD_Privacy::is_consent_enabled('profile') && ($lsd['privacy_consent'] ?? ($_POST['lsd_privacy_consent'] ?? '')) !== '1') $this->response(['success' => 0, 'message' => LSD_Privacy::consent_required_text()]);
        if ($email_changed)
        {
            $requested = LSD_Security_Account::request_email($user_id, $email);
            if (is_wp_error($requested)) $this->response(['success' => 0, 'message' => $requested->get_error_message()]);
        }
        $user_data = ['ID' => $user_id];
        foreach (['first_name' => 'first_name', 'last_name' => 'last_name', 'bio' => 'description'] as $key => $property)
        {
            if (empty($profile_fields[$key]) || !isset($lsd[$key]) || !is_string($lsd[$key])) continue;
            $user_data[$property] = wp_slash($key === 'bio' ? sanitize_textarea_field($lsd[$key]) : sanitize_text_field($lsd[$key]));
        }

        // Update core user fields
        $updated = wp_update_user($user_data);
        if (is_wp_error($updated)) $this->response(['success' => 0, 'message' => $updated->get_error_message()]);

        $meta_keys = [];

        if (!empty($profile_fields['profile_image'])) $meta_keys['lsd_profile_image'] = 'profile_image';
        if (!empty($profile_fields['hero_image'])) $meta_keys['lsd_hero_image'] = 'hero_image';
        if (!empty($profile_fields['job_title'])) $meta_keys['lsd_job_title'] = 'job_title';
        if (!empty($profile_fields['phone'])) $meta_keys['lsd_phone'] = 'phone';
        if (!empty($profile_fields['mobile'])) $meta_keys['lsd_mobile'] = 'mobile';
        if (!empty($profile_fields['website'])) $meta_keys['lsd_website'] = 'website';
        if (!empty($profile_fields['fax'])) $meta_keys['lsd_fax'] = 'fax';

        $social_fields = isset($profile_fields['social']) && is_array($profile_fields['social']) ? $profile_fields['social'] : [];

        foreach ($social_fields as $network => $enabled)
        {
            if ((int) $enabled !== 1) continue;

            $network = sanitize_key($network);
            if ($network === '') continue;

            $meta_keys['lsd_' . $network] = $network;
        }

        LSD_Portal_Fields::persist($user_id, $custom_fields);

        // Update user meta
        foreach ($meta_keys as $meta_key => $field_name)
        {
            if (isset($lsd[$field_name]) && is_string($lsd[$field_name]))
            {
                update_user_meta($user_id, $meta_key, wp_slash(sanitize_text_field($lsd[$field_name])));
            }
        }

        if ($password !== '')
        {
            wp_set_password($password, $user_id);
            LSD_Security::revoke_credentials($user_id);
            wp_clear_auth_cookie();
            wp_set_current_user(0);
            $this->response(['success' => 1, 'message' => __('Password updated successfully. Please sign in again.', 'listdom')]);
        }

        // Success response
        $this->response(['success' => 1, 'message' => $email_changed ? __('Profile saved. Check your new email address to confirm the email change.', 'listdom') : __('The Profile has been updated.', 'listdom')]);
    }

    public function get_restriction_rules(): array
    {
        return apply_filters('lsd_dashboard_restriction_rules', self::restriction_rules($this->settings));
    }

    /**
     * First-party effective limits without request-specific subscription overrides.
     *
     * @param array $settings
     * @return array
     */
    public static function restriction_rules(array $settings): array
    {
        return [
            'max_gallery_images' => $settings['submission_max_gallery_images'] ?? '',
            'max_upload_size' => $settings['submission_max_image_upload_size'] ?? '',
            'description_length' => $settings['submission_max_description_length'] ?? '',
            'max_tags' => $settings['submission_max_tags_count'] ?? '',
        ];
    }

    public function upload()
    {
        // User is not allowed to upload files
        if (!$this->allows_guest_submission() && !LSD_Capability::can('upload_files')
            && !((isset($_POST['action']) ? sanitize_key((string) $_POST['action']) : '') === 'lsd_dashboard_upload_profile_image' && $this->can_upload_profile_image())
        ) $this->response(['success' => 0, 'message' => esc_html__('You are not allowed to upload files!', 'listdom')]);

        // Nonce is not set!
        if (!isset($_POST['_wpnonce'])) $this->response(['success' => 0, 'message' => esc_html__('Security nonce is missing!', 'listdom')]);

        // Nonce is not valid!
        if (
            !wp_verify_nonce(sanitize_text_field($_POST['_wpnonce']), 'lsd_dashboard') &&
            !wp_verify_nonce(sanitize_text_field($_POST['_wpnonce']), 'lsd_dashboard_profile')
        ) $this->response(['success' => 0, 'message' => esc_html__('Security nonce is not valid!', 'listdom')]);

        // Include the function
        if (!function_exists('wp_handle_upload')) require_once ABSPATH . 'wp-admin/includes/file.php';

        $image = $_FILES['file'] ?? null;

        // No file
        if (!$image) $this->response(['success' => 0, 'message' => esc_html__('Please upload an image!', 'listdom')]);

        $allowed = ['jpeg', 'jpg', 'png', 'webp'];

        $ex = explode('.', $image['name']);
        $extension = end($ex);

        // Invalid Extension
        if (!in_array(strtolower($extension), $allowed)) $this->response(['success' => 0, 'message' => esc_html__('Only JPG, PNG, and WebP images are allowed!', 'listdom')]);

        // Get restrictions
        $restrictions = $this->get_restriction_rules();
        $max_size = !empty($restrictions['max_upload_size']) ? $restrictions['max_upload_size'] * 1024 : 0; // Max size in bytes

        // Check file size against restriction
        if ($max_size > 0 && $image['size'] > $max_size)
        {
            $this->response([
                'success' => 0,
                'message' => sprintf(
                    /* translators: %s: Maximum allowed image size in kilobytes. */
                    esc_html__('The uploaded image exceeds the maximum allowed size of %s KB.', 'listdom'),
                    $restrictions['max_upload_size']
                ),
            ]);
        }

        $uploaded = wp_handle_upload($image, ['test_form' => false]);

        $success = 0;
        $data = [];

        if ($uploaded && !isset($uploaded['error']))
        {
            $success = 1;
            $message = esc_html__('The image is uploaded!', 'listdom');

            $attachment = [
                'post_mime_type' => $uploaded['type'],
                'post_title' => '',
                'post_content' => '',
                'post_status' => 'inherit',
            ];

            // Add as Attachment
            $attachment_id = wp_insert_attachment($attachment, $uploaded['file']);

            // Update Metadata
            require_once ABSPATH . 'wp-admin/includes/image.php';
            wp_update_attachment_metadata($attachment_id, wp_generate_attachment_metadata($attachment_id, $uploaded['file']));

            $data['attachment_id'] = $attachment_id;
            $data['url'] = $uploaded['url'];
            $data['alt'] = get_post_meta($attachment_id, '_wp_attachment_image_alt', true);
        }
        else
        {
            $message = $uploaded['error'];
        }

        $this->response(['success' => $success, 'message' => $message, 'data' => $data]);
    }

    protected function can_upload_profile_image(): bool
    {
        $user_id = get_current_user_id();
        return $user_id > 0 && current_user_can('edit_user', $user_id);
    }

    public function delete()
    {
        // Nonce is not set!
        if (!isset($_POST['_lsdnonce'])) $this->response(['success' => 0, 'message' => esc_html__('Security nonce is missing!', 'listdom')]);

        // Nonce is not valid!
        if (!wp_verify_nonce(sanitize_text_field($_POST['_lsdnonce']), 'lsd_dashboard')) $this->response(['success' => 0, 'message' => esc_html__('Security nonce is not valid!', 'listdom')]);

        $id = isset($_POST['id']) ? (int) sanitize_text_field($_POST['id']) : 0;
        $listing = get_post($id);

        // Listing not Found!
        if (!isset($listing->ID) || $listing->post_type !== LSD_Base::PTYPE_LISTING) $this->response(['success' => 0]);

        // Current User Cannot Remove Listing of Others
        if ($listing->post_author != get_current_user_id() && !current_user_can('delete_others_posts')) $this->response(['success' => 0]);
        if (!current_user_can('delete_post', $id)) $this->response(['success' => 0]);

        // Delete The Post
        $deleted = $listing->post_status === LSD_Base::STATUS_TRASH ? wp_delete_post($id, true) : wp_trash_post($id);

        if (!$deleted) $this->response(['success' => 0]);

        // Response
        $this->response(['success' => 1]);
    }

    public function status_action()
    {
        if (!isset($_POST['_lsdnonce'])) $this->response(['success' => 0, 'message' => esc_html__('Security nonce is missing!', 'listdom')]);
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_lsdnonce'])), 'lsd_dashboard')) $this->response(['success' => 0, 'message' => esc_html__('Security nonce is not valid!', 'listdom')]);

        $id = isset($_POST['id']) ? absint(wp_unslash($_POST['id'])) : 0;
        $action = isset($_POST['status_action']) ? sanitize_key(wp_unslash($_POST['status_action'])) : '';
        $listing = $id ? get_post($id) : null;

        if (!$listing instanceof WP_Post || $listing->post_type !== LSD_Base::PTYPE_LISTING) $this->response(['success' => 0]);
        if (!current_user_can('edit_post', $id) || ((int) $listing->post_author !== get_current_user_id() && !current_user_can('edit_others_posts'))) $this->response(['success' => 0]);

        if ($action === 'restore')
        {
            if (!current_user_can('delete_post', $id)) $this->response(['success' => 0]);

            $trash_status = get_post_meta($id, '_wp_trash_meta_status', true);
            $restore_status = $trash_status;
            $restoring_public_status = in_array($trash_status, [LSD_Base::STATUS_PUBLISHED, LSD_Base::STATUS_SCHEDULED], true);
            if ($restoring_public_status)
            {
                $valid = apply_filters('lsd_dashboard_validate_request', true);
                if ($valid !== true) $restore_status = LSD_Base::STATUS_PENDING;
                else if (!current_user_can('publish_posts'))
                {
                    $restore_status = apply_filters('lsd_dashboard_listing_status', LSD_Base::STATUS_PENDING, [
                        'id' => $id,
                        'listing' => $listing,
                        'subscription_id' => get_post_meta($id, 'lsd_subscription', true),
                    ]);
                }
            }

            $updated = wp_untrash_post($id);
            if ($updated && $restore_status !== get_post_status($id)) $updated = wp_update_post(['ID' => $id, 'post_status' => $restore_status], true);
        }
        else
        {
            $valid = apply_filters('lsd_dashboard_validate_request', true);
            if ($valid !== true) $this->response(['success' => 0, 'message' => $valid]);

            $allowed_transitions = [
                LSD_Base::STATUS_DRAFT => ['publish', 'pending'],
                LSD_Base::STATUS_SCHEDULED => ['publish', 'pending'],
                LSD_Base::STATUS_OFFLINE => ['publish', 'pending'],
                LSD_Base::STATUS_DENIED => ['pending'],
                LSD_Base::STATUS_INACTIVE => ['publish', 'pending'],
            ];
            if (!isset($allowed_transitions[$listing->post_status]) || !in_array($action, $allowed_transitions[$listing->post_status], true)) $this->response(['success' => 0]);
            if ($action === 'publish' && !current_user_can('publish_posts')) $action = 'pending';

            $action = apply_filters('lsd_dashboard_listing_status', $action, [
                'id' => $id,
                'listing' => $listing,
                'subscription_id' => get_post_meta($id, 'lsd_subscription', true),
            ]);

            if ($listing->post_status === LSD_Base::STATUS_DENIED) $action = LSD_Base::STATUS_PENDING;
            if (!in_array($action, ['publish', 'pending'], true)) $this->response(['success' => 0]);
            $publish_now = in_array($listing->post_status, [LSD_Base::STATUS_DRAFT, LSD_Base::STATUS_SCHEDULED], true) && $action === 'publish';

            $post_data = [
                'ID' => $id,
                'post_status' => $action,
            ];

            if ($publish_now)
            {
                $now = current_time('mysql');
                $post_data['post_date'] = $now;
                $post_data['post_date_gmt'] = get_gmt_from_date($now);
            }

            $updated = wp_update_post($post_data, true);
        }

        if (is_wp_error($updated) || !$updated) $this->response(['success' => 0]);
        $updated_listing = get_post($id);
        if ($updated_listing instanceof WP_Post)
        {
            $put_online = $listing->post_status === LSD_Base::STATUS_OFFLINE && $action === 'publish';
            if ($put_online) do_action('lsd_dashboard_listing_put_online', $listing, $action);
            if ($action === 'publish' || ($action === 'restore' && $updated_listing->post_status === LSD_Base::STATUS_PUBLISHED)) do_action('lsd_dashboard_listing_published', $updated_listing);
            do_action('lsd_listing_saved', $updated_listing, [], false);
        }
        $this->response(['success' => 1]);
    }

    public function schedule_action()
    {
        if (!isset($_POST['_lsdnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_lsdnonce'])), 'lsd_dashboard')) $this->response(['success' => 0, 'message' => esc_html__('Security nonce is not valid!', 'listdom')]);

        $id = isset($_POST['id']) ? absint(wp_unslash($_POST['id'])) : 0;
        $listing = $id ? get_post($id) : null;
        $datetime = isset($_POST['datetime']) ? sanitize_text_field(wp_unslash($_POST['datetime'])) : '';

        if (!$listing instanceof WP_Post || $listing->post_type !== LSD_Base::PTYPE_LISTING || $listing->post_status !== LSD_Base::STATUS_SCHEDULED) $this->response(['success' => 0]);
        if (!current_user_can('edit_post', $id) || ((int) $listing->post_author !== get_current_user_id() && !current_user_can('edit_others_posts'))) $this->response(['success' => 0]);
        if (!current_user_can('publish_posts')) $this->response(['success' => 0]);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $datetime)) $this->response(['success' => 0, 'message' => esc_html__('Please enter a valid date and time.', 'listdom')]);

        $date_time = \DateTimeImmutable::createFromFormat('!Y-m-d\\TH:i', $datetime, wp_timezone());
        if (!$date_time || $date_time->getTimestamp() <= current_time('timestamp', true) + MINUTE_IN_SECONDS) $this->response(['success' => 0, 'message' => esc_html__('Please choose a future date and time.', 'listdom')]);

        $local_date = $date_time->format('Y-m-d H:i:s');
        $updated = wp_update_post([
            'ID' => $id,
            'post_date' => $local_date,
            'post_date_gmt' => get_gmt_from_date($local_date),
        ], true);

        if (is_wp_error($updated) || !$updated) $this->response(['success' => 0]);
        $updated_listing = get_post($id);
        if ($updated_listing instanceof WP_Post) do_action('lsd_listing_quick_updated', $updated_listing);
        $this->response(['success' => 1]);
    }

    public function gallery()
    {
        // User is not allowed to upload files
        if (!$this->allows_guest_submission() && !LSD_Capability::can('upload_files')) $this->response(['success' => 0, 'message' => esc_html__('You are not allowed to upload files!', 'listdom')]);

        // Nonce is not set!
        if (!isset($_POST['_wpnonce'])) $this->response(['success' => 0, 'message' => esc_html__('Security nonce is missing!', 'listdom')]);

        // Nonce is not valid!
        if (!wp_verify_nonce(sanitize_text_field($_POST['_wpnonce']), 'lsd_dashboard')) $this->response(['success' => 0, 'message' => esc_html__('Security nonce is not valid!', 'listdom')]);

        // Include the function
        if (!function_exists('wp_handle_upload')) require_once ABSPATH . 'wp-admin/includes/file.php';

        $images = isset($_FILES['files']) && is_array($_FILES['files']) ? $_FILES['files'] : [];
        $count = isset($images['name']) && is_array($images['name']) ? count($images['name']) : 0;

        // No images
        if (!$count) $this->response(['success' => 0, 'message' => esc_html__('Please upload an image!', 'listdom')]);

        // Get restrictions
        $restrictions = $this->get_restriction_rules();
        $max_gallery_images = isset($restrictions['max_gallery_images']) ? (int) $restrictions['max_gallery_images'] : 0;

        $existing_ids = isset($_POST['existing_ids']) ? array_map('intval', (array) wp_unslash($_POST['existing_ids'])) : [];
        $existing_ids = array_filter($existing_ids);
        $existing_count = count($existing_ids);

        // Allowed Extensions
        $allowed = ['jpeg', 'jpg', 'png', 'webp'];

        // Check for maximum upload size if set in restrictions (size in KB converted to bytes)
        $max_size = !empty($restrictions['max_upload_size']) ? $restrictions['max_upload_size'] * 1024 : 0;

        $data = [];
        $errors = [];

        if ($max_gallery_images > 0)
        {
            $available_slots = $max_gallery_images - $existing_count;
            if ($available_slots <= 0)
            {
                $this->response([
                    'success' => 0,
                    'message' => sprintf(
                        /* translators: %s: Maximum number of gallery images allowed. */
                        esc_html__('You can upload up to %s gallery images.', 'listdom'),
                        $max_gallery_images
                    ),
                    'data' => [],
                ]);
            }

            if ($count > $available_slots)
            {
                $errors[] = sprintf(
                    /* translators: %s: Number of images that can still be uploaded. */
                    esc_html__('You can only upload %s more image(s).', 'listdom'),
                    max(0, $available_slots)
                );

                $count = $available_slots;
            }
        }

        for ($i = 0; $i < $count; $i++)
        {
            $image = [
                'name' => $images['name'][$i],
                'type' => $images['type'][$i],
                'tmp_name' => $images['tmp_name'][$i],
                'error' => $images['error'][$i],
                'size' => $images['size'][$i],
            ];

            $image_name = esc_html($image['name']);

            // Check file size against the restriction
            if ($max_size > 0 && $image['size'] > $max_size)
            {
                $errors[] = sprintf(
                    /* translators: 1: Image file name, 2: Maximum allowed size in KB, 3: Current size in KB. */
                    esc_html__("The image '%1\$s' exceeds the maximum allowed size of %2\$s KB. The image size is %3\$s KB.", 'listdom'),
                    $image_name,
                    $restrictions['max_upload_size'],
                    round($image['size'] / 1024)
                );
                continue;
            }

            $ex = explode('.', $image['name']);
            $extension = end($ex);

            // Invalid Extension
            if (!in_array(strtolower($extension), $allowed))
            {
                $errors[] = sprintf(
                    /* translators: %s: Image file name. */
                    esc_html__("The image '%s' has an invalid extension. Only JPG, PNG, and WebP files are allowed.", 'listdom'),
                    $image_name
                );
                continue;
            }

            $uploaded = wp_handle_upload($image, ['test_form' => false]);
            if ($uploaded && !isset($uploaded['error']))
            {
                $attachment = [
                    'post_mime_type' => $uploaded['type'],
                    'post_title' => '',
                    'post_content' => '',
                    'post_status' => 'inherit',
                ];

                // Add as Attachment
                $attachment_id = wp_insert_attachment($attachment, $uploaded['file']);

                // Update Metadata
                require_once ABSPATH . 'wp-admin/includes/image.php';
                wp_update_attachment_metadata($attachment_id, wp_generate_attachment_metadata($attachment_id, $uploaded['file']));

                $data[] = [
                    'id' => $attachment_id,
                    'url' => $uploaded['url'],
                    'alt' => get_post_meta($attachment_id, '_wp_attachment_image_alt', true),
                ];
            }
        }

        // If there are any errors, append them to the message and set success to 0
        $message = count($errors) ? implode('<br>', $errors) : esc_html__('The images are uploaded!', 'listdom');
        $success = count($errors) ? 0 : 1;

        $this->response(['success' => $success, 'message' => $message, 'data' => $data]);
    }

    public function auth_redirect(): string
    {
        $current_url = (new LSD_Main())->current_url();
        return !empty($this->widget_options['redirect_after_login']) ? wp_validate_redirect($this->widget_options['redirect_after_login'], $current_url) : $current_url;
    }

    public function auth(): string
    {
        if (LSD_Auth::requested()) return LSD_Auth::frontend();
        $redirect = $this->auth_redirect();
        $signin_url = !empty($this->widget_options['signin_button_url']) ? $this->widget_options['signin_button_url'] : wp_login_url($redirect);
        $register_url = !empty($this->widget_options['register_link_url'])
            ? $this->widget_options['register_link_url']
            : (get_option('users_can_register') ? wp_registration_url() : '');
        $restricted_state = [];

        if (!empty($this->widget_options))
        {
            $social_login = '';
            if (!empty($this->widget_options['show_social_login']))
            {
                ob_start();
                do_action('lsd_dashboard_social_login', $this);
                $social_login = ob_get_clean();
                $social_login = apply_filters('lsd_dashboard_social_login_output', $social_login, $this);
            }

            $restricted_state = [
                'icon' => $this->widget_options['restricted_state_icon'] ?? '',
                'title' => $this->widget_options['restricted_title'] ?? esc_html__('Sign in to continue', 'listdom'),
                'description' => $this->widget_options['restricted_description'] ?? esc_html__('You need to be signed in to access your dashboard...', 'listdom'),
                'show_signin_button' => ($this->widget_options['show_signin_button'] ?? true) === true,
                'signin_button_label' => $this->widget_options['signin_button_label'] ?? esc_html__('Sign In', 'listdom'),
                'signin_url' => $signin_url,
                'signin_target' => !empty($this->widget_options['signin_button_url']) ? ($this->widget_options['signin_button_target'] ?? '_self') : '_self',
                'signin_rel' => !empty($this->widget_options['signin_button_url']) ? ($this->widget_options['signin_button_rel'] ?? '') : '',
                'show_register_link' => ($this->widget_options['show_register_link'] ?? true) === true,
                'register_link_text' => $this->widget_options['register_link_text'] ?? esc_html__("Don't have an account? Register", 'listdom'),
                'register_url' => $register_url,
                'register_target' => !empty($this->widget_options['register_link_url']) ? ($this->widget_options['register_link_target'] ?? '_self') : '_self',
                'register_rel' => !empty($this->widget_options['register_link_url']) ? ($this->widget_options['register_link_rel'] ?? '') : '',
                'social_login' => $social_login,
            ];
        }

        ob_start();
        include lsd_template('dashboard/auth.php');
        return ob_get_clean();
    }

    public function listing_counts(): array
    {
        $db = new LSD_db();

        // Count directly from the posts table so custom statuses such as hold
        // are included even when an addon has not registered them yet.
        $where = 'post_type = %s';
        $args = [LSD_Base::PTYPE_LISTING];
        if (!current_user_can('edit_others_posts'))
        {
            $where .= ' AND post_author = %d';
            $args[] = get_current_user_id();
        }
        if (!current_user_can('read_private_posts'))
        {
            $where .= ' AND (post_status != %s OR post_author = %d)';
            $args[] = LSD_Base::STATUS_PRIVATE;
            $args[] = get_current_user_id();
        }

        $query = $db->prepare(
            "SELECT post_status, COUNT(*) AS count FROM #__posts WHERE {$where} GROUP BY post_status",
            $args
        );
        $rows = $db->select($query, 'loadObjectList');
        $counts = [];
        foreach ($rows as $row) $counts[(string) $row->post_status] = (int) $row->count;
        $valid = [];

        foreach ($this->get_listing_statuses_data() as $status => $data)
        {
            $count = $counts[$status] ?? 0;
            if ($status === LSD_Base::STATUS_HOLD) $count += $counts['on-hold'] ?? 0;
            if ($count) $valid[$status] = $count;
        }

        return $valid;
    }

    public function ajax_refresh_additional_categories()
    {
        $nonce = isset($_POST['nonce']) ? sanitize_text_field($_POST['nonce']) : '';
        if (!$nonce || !wp_verify_nonce($nonce, 'lsd_dashboard')) $this->response(['success' => 0 ,'message' => esc_html__('Security nonce is not valid!', 'listdom')]);

        $post_id = isset($_POST['post_id']) ? (int) $_POST['post_id'] : 0;
        $primary_id = isset($_POST['primary_id']) ? (int) $_POST['primary_id'] : 0;
        $id_suffix = isset($_POST['id_suffix']) ? sanitize_key(wp_unslash($_POST['id_suffix'])) : '';

        $selected = isset($_POST['selected']) && is_array($_POST['selected']) ? array_map('intval', $_POST['selected']) : [];
        $selected = array_values(array_filter(array_unique($selected)));

        $settings = LSD_Options::settings();
        $children_only = !empty($settings['submission_category_children_only']);

        if (empty($selected) && $post_id)
        {
            $selected = wp_get_post_terms($post_id, LSD_Base::TAX_CATEGORY, ['fields' => 'ids']);
            if (is_wp_error($selected)) $selected = [];
        }

        if ($children_only && !$primary_id) $this->response(['success' => 0, 'html' => '<p class="lsd-admin-description-tiny lsd-mb-0 lsd-mt-2">' . esc_html__('Please select a primary category first.', 'listdom') . '</p>']);
        if ($children_only && $primary_id)
        {
            $selected = array_values(array_filter($selected, function ($cat_id) use ($primary_id) {
                $cat_id = (int) $cat_id;
                if (!$cat_id || $cat_id === $primary_id) return false;

                $ancestors = get_ancestors($cat_id, LSD_Base::TAX_CATEGORY);
                return in_array($primary_id, $ancestors, true);
            }));
        }

        $parent = $children_only ? $primary_id : 0;
        $html = LSD_Dashboard_Terms::category([
            'taxonomy' => LSD_Base::TAX_CATEGORY,
            'key' => 'additional_' . LSD_Base::TAX_CATEGORY,
            'parent' => $parent,
            'level' => 0,
            'hide_empty' => 0,
            'orderby' => 'name',
            'order' => 'ASC',
            'name' => 'lsd[additional_categories]',
            'id' => 'lsd_additional_categories' . $id_suffix,
            'id_prefix' => 'in-listdom-additional-category' . $id_suffix,
            'pre' => '',
            'post_id' => $post_id,
            'selected' => $selected,
        ]);

        $this->response(['success' => 1,'html' => $html]);
    }

    public function get_listing_statuses_data(): array
    {
        $statuses = [
            LSD_Base::STATUS_TRASH => [
                'label' => esc_html__('Trash', 'listdom'),
                'icon' => 'fa-solid fa-trash-alt',
                'class' => 'lsd-dashboard-status-trash',
            ],
            LSD_Base::STATUS_INACTIVE => [
                'label' => esc_html__('Inactive', 'listdom'),
                'icon' => 'fa-regular fa-circle-stop',
                'class' => 'lsd-dashboard-status-inactive',
            ],
            LSD_Base::STATUS_DENIED => [
                'label' => esc_html__('Denied', 'listdom'),
                'icon' => 'fa-regular fa-times-circle',
                'class' => 'lsd-dashboard-status-denied',
            ],
            LSD_Base::STATUS_OFFLINE => [
                'label' => esc_html__('Offline', 'listdom'),
                'icon' => 'fa-solid fa-eye-slash',
                'class' => 'lsd-dashboard-status-offline',
            ],
            LSD_Base::STATUS_HOLD => [
                'label' => esc_html__('On Hold', 'listdom'),
                'icon' => 'fa-regular fa-circle-pause',
                'class' => 'lsd-dashboard-status-hold',
            ],
            LSD_Base::STATUS_EXPIRED => [
                'label' => esc_html__('Expired', 'listdom'),
                'icon' => 'fa-solid fa-cancel',
                'class' => 'lsd-dashboard-status-expired',
            ],
            LSD_Base::STATUS_SCHEDULED => [
                'label' => esc_html__('Scheduled', 'listdom'),
                'icon' => 'fa-solid fa-clock-rotate-left',
                'class' => 'lsd-dashboard-status-scheduled',
            ],
            LSD_Base::STATUS_DRAFT => [
                'label' => esc_html__('Draft', 'listdom'),
                'icon' => 'fa-regular fa-file-alt',
                'class' => 'lsd-dashboard-status-draft',
            ],
            LSD_Base::STATUS_PENDING => [
                'label' => esc_html__('Pending Review', 'listdom'),
                'icon' => 'fa-solid fa-search',
                'class' => 'lsd-dashboard-status-pending',
            ],
            LSD_Base::STATUS_PUBLISHED => [
                'label' => esc_html__('Published', 'listdom'),
                'icon' => 'fa-regular fa-circle-check',
                'class' => 'lsd-dashboard-status-published',
            ],
            LSD_Base::STATUS_PRIVATE => [
                'label' => esc_html__('Private', 'listdom'),
                'icon' => 'fa-solid fa-lock',
                'class' => 'lsd-dashboard-status-private',
            ],
        ];

        foreach ((new LSD_Statuses())->statuses() as $key => $params)
        {
            if (isset($statuses[$key])) continue;

            $label = $params['applied'] ?? ($params['args']['label'] ?? $key);
            $statuses[$key] = [
                'label' => (string) $label,
                'icon' => 'fa-regular fa-circle',
                'class' => 'lsd-dashboard-status-' . sanitize_html_class($key),
            ];
        }

        return $statuses;
    }

    public function get_listing_status_data(string $status): array
    {
        $statuses = $this->get_listing_statuses_data();

        return $statuses[$status] ?? [
            'label' => esc_html__('Unknown', 'listdom'),
            'icon' => 'far fa-file-alt',
            'class' => 'lsd-dashboard-status-unknown',
        ];
    }

    public function get_listing_status_key(WP_Post $listing): string
    {
        return $listing->post_status === 'on-hold' ? LSD_Base::STATUS_HOLD : $listing->post_status;
    }

    public function get_listing_status_tooltip(WP_Post $listing, array $status): string
    {
        if ($listing->post_status !== LSD_Base::STATUS_SCHEDULED) return $status['label'];

        $schedule_datetime = get_date_from_gmt($listing->post_date_gmt, LSD_Base::datetime_format());
        if (!$schedule_datetime) return $status['label'];

        return sprintf(
            /* translators: 1: listing status, 2: scheduled date and time. */
            esc_html__('%1$s: %2$s', 'listdom'),
            $status['label'],
            $schedule_datetime
        );
    }

    public function get_listing_renewal(WP_Post $listing): array
    {
        // Renewal Defaults
        $renewal = [
            'link' => '',
            'unavailable_message' => '',
        ];

        if ($listing->post_status !== LSD_Base::STATUS_EXPIRED) return $renewal;
        if ((int) $listing->post_author !== get_current_user_id()) return $renewal;
        if (!class_exists('LSDPACSUB\\Base')) return $renewal;

        // Subscription and Package
        $subscription_id = (int) get_post_meta($listing->ID, 'lsd_subscription', true);
        $subscription = $subscription_id ? get_post($subscription_id) : null;
        $package_id = $subscription instanceof WP_Post ? (int) get_post_meta($subscription->ID, 'lsd_package', true) : 0;
        $package_post = $package_id ? get_post($package_id) : null;

        if ($package_post instanceof WP_Post && $package_post->post_type === LSDPACSUB\Base::PTYPE_PACKAGE && $package_post->post_status === 'publish')
        {
            $package = new LSDPACSUB\Package($package_post);
            // Purchase State
            $purchase_state = $package->get_purchase_state(get_current_user_id(), 'renew');

            if (!empty($purchase_state['can_purchase'])) $renewal['link'] = $package->url();
            else $renewal['unavailable_message'] = $purchase_state['message'] ?: esc_html__('This package is unavailable right now.', 'listdom');
        }
        else $renewal['unavailable_message'] = esc_html__('The original package is no longer available.', 'listdom');

        return $renewal;
    }

    public function get_listing_payment_link(WP_Post $listing): string
    {
        if ((int) $listing->post_author !== get_current_user_id()) return '';
        if (!class_exists('LSD_Dashboard_Payments') || !(new LSD_Dashboard_Payments())->is_available()) return '';

        return $this->add_qs_vars([
            'mode' => LSD_Dashboard_Payments::MODE,
            LSD_Dashboard_Payments::SECTION_QUERY_VAR => 'overview',
        ], $this->url);
    }

    public function get_listing_primary_category_name(WP_Post $listing): string
    {
        $category = LSD_Entity_Listing::get_primary_category($listing->ID);
        if ($category instanceof WP_Term && isset($category->name) && trim((string) $category->name) !== '')
        {
            return (string) $category->name;
        }

        $terms = get_the_terms($listing->ID, LSD_Base::TAX_CATEGORY);
        if (is_array($terms))
        {
            foreach ($terms as $term)
            {
                if ($term instanceof WP_Term && trim((string) $term->name) !== '')
                {
                    return (string) $term->name;
                }
            }
        }

        return '';
    }

    public function get_listing_package_name(WP_Post $listing): string
    {
        $package_id = (int) get_post_meta($listing->ID, 'lsd_package', true);

        if ($package_id < 1)
        {
            $subscription_id = (int) get_post_meta($listing->ID, 'lsd_subscription', true);
            if ($subscription_id > 0)
            {
                $package_id = (int) get_post_meta($subscription_id, 'lsd_package', true);
            }
        }

        if ($package_id < 1) return '';

        if (class_exists('\LSDPACSUB\Package'))
        {
            $package = new \LSDPACSUB\Package($package_id);
            $title = trim($package->title());

            if ($title !== '') return $title;
        }

        $package = get_post($package_id);
        return $package instanceof WP_Post ? (string) $package->post_title : '';
    }

    public function get_listing_updated_label(WP_Post $listing): string
    {
        $modified_timestamp = (int) get_post_modified_time('U', true, $listing);
        if ($modified_timestamp < 1) return '';

        $now = (int) current_time('timestamp', true);
        if ($now < $modified_timestamp) $now = $modified_timestamp;

        return sprintf(
            esc_html__('Updated %s ago', 'listdom'),
            human_time_diff($modified_timestamp, $now)
        );
    }

    public function get_listing_detail_parts(WP_Post $listing): array
    {
        return array_values(array_filter([
            $this->get_listing_primary_category_name($listing),
            $this->get_listing_package_name($listing),
            $this->get_listing_updated_label($listing),
        ]));
    }

    public function get_listing_badges(WP_Post $listing): array
    {
        $badges = [];

        if ((int) apply_filters('lsd_is_claimed', 0, $listing->ID) > 0 && class_exists('\LSDPACCLM\Base'))
        {
            $badges[] = [
                'label' => esc_html__('Claimed', 'listdom'),
                'class' => 'lsd-grace',
            ];
        }

        if (taxonomy_exists(LSD_Base::TAX_LABEL) && class_exists('\LSDPACLBL\Access'))
        {
            $access = new \LSDPACLBL\Access();
            $labels = wp_get_post_terms((int) $listing->ID, LSD_Base::TAX_LABEL, ['fields' => 'all']);

            if (!is_wp_error($labels) && is_array($labels))
            {
                $has_labelized_badge = false;

                foreach ($labels as $label)
                {
                    if (!$label instanceof WP_Term) continue;

                    if (!$access->is_active((int) $listing->ID, (int) $label->term_id)) continue;

                    $has_labelized_badge = true;
                    break;
                }

                if ($has_labelized_badge) $badges[] = ['label' => esc_html__('Labelized', 'listdom'), 'class' => 'lsd-labelize',];
            }
        }

        if (class_exists('\LSDPACTUP\Access'))
        {
            $topup_access = new \LSDPACTUP\Access();
            $is_topped_up = $topup_access->is_active((int) $listing->ID);

            if ($is_topped_up) $badges[] = ['label' => esc_html__('Top-Uped', 'listdom'), 'class' => 'lsd-success'];
        }

        return $badges;
    }
}
