<?php

class LSD_Admin extends LSD_Base
{
    private $settings;

    public function __construct()
    {
        $this->settings = LSD_Options::settings();
    }

    public function init()
    {
        // Listdom Reports
        $report = new LSD_Plugin_Report();
        $report->init();

        $payments = new LSD_Payments();

        // Activation Redirect
        add_action('admin_init', [$this, 'post_activate']);

        // Notices
        add_action('admin_notices', ['LSD_Flash', 'show']);
        add_action('admin_notices', [$this, 'general_settings_roles_notice']);
        add_action('admin_notices', [$this, 'loco_addon_translation_notice']);
        add_action('user_new_form', [$this, 'user_profile_roles_notice']);
        add_action('edit_user_profile', [$this, 'user_profile_roles_notice']);
        add_action('show_user_profile', [$this, 'user_profile_roles_notice']);

        // Database Tables
        add_action('admin_init', function ()
        {
            // Create Table
            if ((new LSD_Main())->is_db_update_required())
            {
                LSD_Plugin_Hooks::db_update();
            }
        });

        // Block Admin Access
        add_action('admin_init', [$this, 'block_admin']);
        add_filter('show_admin_bar', [$this, 'show_admin_bar']);

        // Admin Body Class
        add_filter('admin_body_class', [$this, 'admin_body_class']);

        // WordPress Dashboard Widget
        add_action('wp_dashboard_setup', [$this, 'dashboard_widget']);

        // Backend Header for post types
        add_action('all_admin_notices', [$this, 'backend_post_type_header']);

        // Backend Header for taxonomies
        add_action('all_admin_notices', [$this, 'backend_taxonomy_header']);

        // Show post states for Listdom system pages
        add_filter('display_post_states', [$this, 'post_states'], 10, 2);

        // WooCommerce product duration field used by Listdom addons.
        add_action('woocommerce_product_options_general_product_data', [$payments, 'product_duration_field']);
        add_action('woocommerce_process_product_meta', [$payments, 'save_product_duration'], 10, 1);
    }

    public function post_activate()
    {
        // No need to run
        if (!get_option('lsd_activation_redirect', false) || wp_doing_ajax()) return;

        // Delete the option to don't do it again
        delete_option('lsd_activation_redirect');

        // Uncategorized Category
        LSD_Base::add_uncategorized();

        // Redirect to Listdom Dashboard
        wp_redirect(admin_url('/admin.php?page=' . LSD_Base::WELCOME_SLUG));
        exit;
    }

    public function block_admin(): void
    {
        if (wp_doing_ajax() || !is_user_logged_in()) return;

        // Redirect User to Home Page
        if ($this->is_admin_blocked())
        {
            wp_redirect(get_home_url());
            exit;
        }
    }

    public function show_admin_bar(): bool
    {
        return is_user_logged_in() && $this->is_admin_allowed();
    }

    public function admin_body_class($classes): string
    {
        if (!is_admin()) return $classes;
        if (!function_exists('get_current_screen')) return $classes;

        $screen = get_current_screen();
        if (!$screen || $screen->post_type !== LSD_Base::PTYPE_LISTING || $screen->base !== 'post') return $classes;

        $action = isset($_GET['action']) ? sanitize_text_field(wp_unslash($_GET['action'])) : '';
        $post_id = isset($_GET['post']) ? intval($_GET['post']) : 0;

        if ($action !== 'edit' || $post_id <= 0) return $classes;
        if (get_post_type($post_id) !== LSD_Base::PTYPE_LISTING) return $classes;

        if (strpos($classes, 'lsd-edit-listing-page') === false) $classes .= ' lsd-edit-listing-page';
        return $classes;
    }

    private function is_admin_allowed(): bool
    {
        return !$this->is_admin_blocked();
    }

    private function is_admin_blocked(): bool
    {
        if (!is_user_logged_in() || is_super_admin()) return false;

        $roles = wp_get_current_user()->roles;
        foreach ($roles as $role)
        {
            if (!isset($this->settings['block_admin_' . $role]) || !$this->settings['block_admin_' . $role]) return false;
        }

        return true;
    }

    public function general_settings_roles_notice(): void
    {
        if (!current_user_can('manage_options')) return;
        if (!function_exists('get_current_screen')) return;

        $screen = get_current_screen();
        if (!$screen || $screen->id !== 'options-general') return;

        ?>
        <div class="notice notice-info">
            <p>
                <strong><?php esc_html_e('Listdom roles:', 'listdom'); ?></strong>
                <?php echo esc_html($this->roles_notice_description()); ?>
            </p>
        </div>
        <?php
    }

    public function loco_addon_translation_notice(): void
    {
        if (!is_admin()) return;

        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        if (strpos($page, 'loco') !== 0) return;

        $domain = isset($_GET['domain']) ? sanitize_key(wp_unslash($_GET['domain'])) : '';
        $bundle_domain = '';
        if (isset($_GET['bundle']))
        {
            $bundle = sanitize_text_field(wp_unslash($_GET['bundle']));
            $parts = explode('/', trim($bundle, '/'));

            foreach ($parts as $part)
            {
                $part = sanitize_key($part);
                if (strpos($part, 'listdom-') === 0)
                {
                    $bundle_domain = $part;
                    break;
                }
            }
        }

        if ($bundle_domain) $domain = $bundle_domain;

        if (!$domain || strpos($domain, 'listdom-') !== 0) return;

        $listdom_url = add_query_arg([
            'page' => 'loco-plugin',
            'bundle' => 'listdom/listdom.php',
            'action' => 'view',
        ], admin_url('admin.php'));

        ?>
        <div class="lsd-ask-review-wrapper notice notice-info is-dismissible wui lsd-flex lsd-flex-row lsd-flex-content-start lsd-flex-items-start">
            <div class="lsd-flex lsd-flex-col lsd-gap-3 lsd-flex-items-start">
                <h3 class="lsd-m-0 lsd-admin-title">
                    <?php esc_html_e('Listdom translation reminder', 'listdom'); ?>
                </h3>
                <p class="lsd-m-0">
                    <?php
                    echo wp_kses_post(sprintf(
                        /* translators: %s: The Listdom product name. */
                        __('Some strings used by this addon are provided by Listdom core. To fully translate the addon, please translate the %s strings as well.', 'listdom'),
                        '<strong>' . esc_html__('Listdom', 'listdom') . '</strong>'
                    ));
                    ?>
                </p>
                <div class="lsd-ask-review-buttons lsd-flex lsd-flex-row lsd-gap-3 lsd-mt-3 lsd-flex-items-center">
                    <a class="lsd-primary-button" href="<?php echo esc_url($listdom_url); ?>">
                        <span><?php esc_html_e('Translate Listdom core', 'listdom'); ?></span>
                        <i class="dashicons dashicons-arrow-right-alt"></i>
                    </a>
                </div>
            </div>
        </div>
        <?php
    }

    public function user_profile_roles_notice($user): void
    {
        if (!current_user_can('promote_users')) return;

        ?>
        <tr class="form-field">
            <th></th>
            <td>
                <div class="notice notice-info">
                    <p class="description">
                        <strong><?php esc_html_e('Listdom roles:', 'listdom'); ?></strong>
                        <?php echo esc_html($this->roles_notice_description()); ?>
                    </p>
                </div>
            </td>
        </tr>
        <?php
    }

    private function roles_notice_description(): string
    {
        return __('Listdom adds two new user roles. Listdom Authors can create listings and manage their own submissions, while Listdom Publishers can publish listings directly and manage published ones.', 'listdom');
    }

    public function dashboard_widget(): void
    {
        wp_add_dashboard_widget(
            'lsd_news_updates',
            esc_html__('Listdom', 'listdom'),
            [$this, 'dashboard_widget_content']
        );
    }

    public function dashboard_widget_content(): void
    {
        if (!function_exists('fetch_feed')) include_once ABSPATH . WPINC . '/feed.php';

        $rss = fetch_feed('https://listdom.net/blog/feed/');
        $items = [];
        $error = null;

        if (is_wp_error($rss)) $error = esc_html__('Unable to retrieve news.', 'listdom');
        else
        {
            $max = $rss->get_item_quantity(5);
            $items = $rss->get_items(0, $max);

            if (!$items) $error = esc_html__('No news items found.', 'listdom');
        }

        $this->include_html_file('plugin/dashboard-widget.php', [
            'parameters' => [
                'items' => $items,
                'error' => $error,
            ],
        ]);
    }

    public function backend_post_types(): array
    {
        $post_types = [
            LSD_Base::PTYPE_LISTING,
            LSD_Base::PTYPE_NOTIFICATION,
        ];

        return apply_filters('lsd_backend_header_post_types', array_merge($post_types, array_keys(LSD_Menus::directory_tools())));
    }

    public function backend_post_type_header()
    {
        if (!is_admin()) return;

        $screen = get_current_screen();
        if (!$screen || !in_array($screen->post_type, $this->backend_post_types())) return;

        if (!in_array($screen->base, ['edit', 'post'])) return;

        $obj = get_post_type_object($screen->post_type);
        if (!$obj) return;

        $add_button = '';
        if (current_user_can($obj->cap->create_posts ?? 'edit_posts'))
        {
            $button_label = esc_html($obj->labels->add_new);

            if ($screen->post_type === LSD_Base::PTYPE_TEMPLATE && $screen->base === 'edit')
            {
                $add_button = ' <a href="#" class="lsd-primary-button lsd-open-template-modal" data-modal-target="lsd-template-modal">' . $button_label . '</a>';
            }
            else if ($screen->post_type !== LSD_Base::PTYPE_TEMPLATE)
            {
                $add_button = ' <a href="' . esc_url(admin_url('post-new.php?post_type=' . $screen->post_type)) . '" class="lsd-primary-button">' . $button_label . '</a>';
            }
        }

        if ($screen->base === 'edit')
        {
            $title = $obj->labels->name;
            $title .= $add_button;

            $url = admin_url('edit.php?post_type=' . $screen->post_type);
        }
        else
        {
            if (isset($_GET['action']) && $_GET['action'] === 'edit')
            {
                $title = $obj->labels->edit_item;
                $title .= $add_button;

                $url = admin_url('post.php?post=' . (isset($_GET['post']) ? intval($_GET['post']) : 0) . '&action=edit');
            }
            else
            {
                $title = $obj->labels->add_new_item;
                $url = admin_url('post-new.php?post_type=' . $screen->post_type);
            }
        }

        $menus = apply_filters('lsd_post_type_header_menus', [], $screen);
        $title = apply_filters('lsd_post_type_header_title', $title, $screen);

        $this->include_html_file('plugin/post-type-header.php', [
            'parameters' => [
                'title' => $title,
                'url' => $url,
                'menus' => $menus,
                'directory_builder' => LSD_Menus::is_directory_screen($screen),
                'notice' => LSD_Admin::get_header_notice(),
            ],
        ]);
    }

    public function backend_taxonomies(): array
    {
        $taxonomies = LSD_Base::taxonomies();
        $taxonomies[] = LSD_Base::TAX_ATTRIBUTE;

        return apply_filters('lsd_backend_header_taxonomies', $taxonomies);
    }

    public function backend_taxonomy_header()
    {
        if (!is_admin()) return;

        $screen = get_current_screen();
        if (!$screen || !isset($screen->taxonomy) || !in_array($screen->taxonomy, $this->backend_taxonomies())) return;

        if (!in_array($screen->base, ['edit-tags', 'term'])) return;

        $obj = get_taxonomy($screen->taxonomy);
        if (!$obj) return;

        if ($screen->base === 'edit-tags')
        {
            $title = $obj->labels->name;
            $url = admin_url('edit-tags.php?taxonomy=' . $screen->taxonomy . '&post_type=' . $screen->post_type);
        }
        else
        {
            if (isset($_GET['tag_ID']))
            {
                $title = $obj->labels->edit_item;
                $url = admin_url('term.php?taxonomy=' . $screen->taxonomy . '&tag_ID=' . intval($_GET['tag_ID']) . '&post_type=' . $screen->post_type);
            }
            else
            {
                $title = $obj->labels->add_new_item;
                $url = admin_url('term-new.php?taxonomy=' . $screen->taxonomy . '&post_type=' . $screen->post_type);
            }
        }

        $menus = apply_filters('lsd_taxonomy_header_menus', [], $screen);

        $this->include_html_file('plugin/taxonomy-header.php', [
            'parameters' => [
                'title' => $title,
                'url' => $url,
                'show_links' => $screen->base === 'edit-tags',
                'menus' => $menus,
            ],
        ]);
    }

    private static function get_header_notice(): string
    {
        $screen = get_current_screen();

        $notice = '';
        if (
            $screen->post_type === LSD_Base::PTYPE_RECURRING &&
            $screen->base === 'edit' &&
            LSD_Base::isLite()
        )
        {
            $notice = LSD_Base::alert(
                LSD_Base::missFeatureMessage(esc_html__('Recurring Payments', 'listdom')),
                'warning'
            );
        }

        return apply_filters('lsd_backend_header_notice', $notice);
    }

    public function post_states($states, $post)
    {
        if ($post->post_type !== 'page') return $states;

        $pages = $this->post_state_pages();
        foreach ($pages as $id => $label)
        {
            $id = (int) $id;
            if ($id && $post->ID === $id) $states['listdom_' . $id] = $label;
        }

        return $states;
    }

    public function post_state_pages(): array
    {
        $cached = get_transient('lsd_post_state_pages');
        if (is_array($cached)) return $cached;

        $settings = LSD_Options::settings();
        $auth = LSD_Options::auth();
        $payments = LSD_Options::payments();

        $pages = [
            $settings['submission_page'] ?? 0 => esc_html__('Listdom Dashboard Page', 'listdom'),
            $settings['add_listing_page'] ?? 0 => esc_html__('Listdom Add Listing Page', 'listdom'),
            $auth['auth']['login_page'] ?? 0 => esc_html__('Listdom Login Page', 'listdom'),
            $auth['auth']['register_page'] ?? 0 => esc_html__('Listdom Register Page', 'listdom'),
            $auth['auth']['forgot_password_page'] ?? 0 => esc_html__('Listdom Forgot Password Page', 'listdom'),
            $auth['profile']['page'] ?? 0 => esc_html__('Listdom Profile Page', 'listdom'),
            $auth['login']['redirect'] ?? 0 => esc_html__('Listdom Login Redirect Page', 'listdom'),
            $auth['register']['redirect'] ?? 0 => esc_html__('Listdom Register Redirect Page', 'listdom'),
            $auth['forgot_password']['redirect'] ?? 0 => esc_html__('Listdom Forgot Password Redirect Page', 'listdom'),
            $auth['logout']['redirect'] ?? 0 => esc_html__('Listdom Logout Redirect Page', 'listdom'),
            $auth['account']['redirect'] ?? 0 => esc_html__('Listdom Account Redirect Page', 'listdom'),
            $payments['checkout_page'] ?? 0 => esc_html__('Listdom Checkout Page', 'listdom'),
            $payments['appreciation_page'] ?? 0 => esc_html__('Listdom Payment Appreciation Page', 'listdom'),
        ];

        // Include search form results pages
        $search_forms = get_posts([
            'post_type' => LSD_Base::PTYPE_SEARCH,
            'posts_per_page' => 100,
            'post_status' => 'publish',
        ]);

        foreach ($search_forms as $search)
        {
            $form = get_post_meta($search->ID, 'lsd_form', true);
            if (is_array($form) && isset($form['page']) && $form['page'])
            {
                $pages[(int) $form['page']] = sprintf(
                    /* translators: %s: Search form title. */
                    esc_html__('Search Results (%s)', 'listdom'),
                    $search->post_title
                );
            }
        }

        $pages = apply_filters('lsd_post_state_pages', $pages);
        set_transient('lsd_post_state_pages', $pages, HOUR_IN_SECONDS);

        return $pages;
    }
}
