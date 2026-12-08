<?php

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}


class DominoPost_Settings
{

    /**
     * Initialize the settings page
     */
    public function __construct()
    {
        add_action('admin_menu', array($this, 'add_settings_page'));
        add_action('admin_menu', array($this, 'add_keyword_research_menu'), 12);
        add_action('admin_menu', array($this, 'add_settings_submenu_last'), 99);
        add_action('admin_init', array($this, 'register_settings'));
        add_action('wp_ajax_dominopost_save_settings', array($this, 'ajax_save_settings'));
        add_action('admin_head', array($this, 'menu_icon_css'));
    }

    /**
     * Add settings page as top-level menu
     */
    public function add_settings_page()
    {
        add_menu_page(
            __('DominoPost Settings', 'dominopost-advanced-post-editor'),  // Page title
            __('DominoPost', 'dominopost-advanced-post-editor'),            // Menu title
            'manage_options',                                                // Capability
            'dominopost-settings',                                           // Menu slug
            array($this, 'render_settings_page'),                           // Callback
            DOMINOPOST_PLUGIN_URL . 'assets/images/menu-icon.svg',           // Custom SVG file icon
            30                                                               // Position (after Comments)
        );
    }

    /**
     * Inject CSS to prevent WordPress from greying out our custom colored menu icon
     */
    public function menu_icon_css()
    {
        ?>
        <style>
            #adminmenu #toplevel_page_dominopost-settings .wp-menu-image {
                display: flex !important;
                align-items: center !important;
                justify-content: center !important;
            }
            #adminmenu #toplevel_page_dominopost-settings .wp-menu-image img {
                filter: none !important;
                opacity: 1 !important;
                border-radius: 50%;
                width: 22px !important;
                height: 22px !important;
                max-width: 22px !important;
                padding: 0 !important;
                margin: 0 !important;
                display: block !important;
            }
            #adminmenu #toplevel_page_dominopost-settings:hover .wp-menu-image img,
            #adminmenu #toplevel_page_dominopost-settings.current .wp-menu-image img {
                filter: none !important;
                opacity: 1 !important;
            }
        </style>
        <?php
    }

    public function add_settings_submenu_last()
    {
        // Remove the auto-generated duplicate "DominoPost" first submenu item
        remove_submenu_page('dominopost-settings', 'dominopost-settings');

         // Add Advanced Interlinking Suite
        add_submenu_page(
            'dominopost-settings',
            __('Link Building Suite', 'dominopost-advanced-post-editor'),
            __('Link Building', 'dominopost-advanced-post-editor'),
            'manage_options',
            'dominopost-interlinking',
            array($this, 'render_settings_page')
        );

        // Add AI Connector
        add_submenu_page(
            'dominopost-settings',
            __('AI Connector (MCP Server)', 'dominopost-advanced-post-editor'),
            __('AI Connector (MCP)', 'dominopost-advanced-post-editor'),
            'manage_options',
            'dominopost-mcp',
            array($this, 'render_settings_page')
        );

        // Add Tools
        add_submenu_page(
            'dominopost-settings',
            __('DominoPost Tools', 'dominopost-advanced-post-editor'),
            __('Other Tools', 'dominopost-advanced-post-editor'),
            'manage_options',
            'dominopost-tools',
            array($this, 'render_settings_page')
        );

        // Re-add Settings
        add_submenu_page(
            'dominopost-settings',
            __('DominoPost Settings', 'dominopost-advanced-post-editor'),
            __('Settings', 'dominopost-advanced-post-editor'),
            'manage_options',
            'dominopost-settings',
            array($this, 'render_settings_page')
        );

        // Add More Features last
        add_submenu_page(
            'dominopost-settings',
            __('More Features Coming Soon', 'dominopost-advanced-post-editor'),
            __('More Features', 'dominopost-advanced-post-editor'),
            'manage_options',
            'dominopost-more-features',
            array($this, 'render_settings_page')
        );
    }

    /**
     * Register Keyword Research menu at 3rd position
     */
    public function add_keyword_research_menu()
    {
        add_submenu_page(
            'dominopost-settings',
            __('Keyword Research', 'dominopost-advanced-post-editor'),
            __('Keyword Research', 'dominopost-advanced-post-editor'),
            'manage_options',
            'dominopost-keyword-research',
            array($this, 'render_settings_page')
        );
    }

    /**
     * Register all settings
     */
    public function register_settings()
    {
        // General Settings
        register_setting('dominopost_general', 'dominopost_general_options', array($this, 'sanitize_general_settings'));

        // TOC Section
        add_settings_section(
            'dominopost_toc_section',
            __('Table of Contents Configuration', 'dominopost-advanced-post-editor'),
            array($this, 'render_toc_section_info'),
            'dominopost-general'
        );

        // FAQ Section
        add_settings_section(
            'dominopost_faq_section',
            __('AI FAQ Schema Configuration', 'dominopost-advanced-post-editor'),
            array($this, 'render_faq_section_info'),
            'dominopost-faq'
        );

        // Add settings fields
        $this->add_general_fields();
    }

    /**
     * Add general settings fields
     */
    private function add_general_fields()
    {
        add_settings_field(
            'toc_style',
            __('TOC Default Style', 'dominopost-advanced-post-editor'),
            array($this, 'render_toc_style_field'),
            'dominopost-general',
            'dominopost_toc_section'
        );

        add_settings_field(
            'toc_default_collapsed',
            __('TOC Default Visibility', 'dominopost-advanced-post-editor'),
            array($this, 'render_toc_visibility_field'),
            'dominopost-general',
            'dominopost_toc_section'
        );

        add_settings_field(
            'toc_title',
            __('TOC Title', 'dominopost-advanced-post-editor'),
            array($this, 'render_toc_title_field'),
            'dominopost-general',
            'dominopost_toc_section'
        );

        add_settings_field(
            'max_links_per_post',
            __('Max Auto Links Per Post', 'dominopost-advanced-post-editor'),
            array($this, 'render_max_links_field'),
            'dominopost-general',
            'dominopost_toc_section'
        );

        add_settings_field(
            'faq_style',
            __('AI FAQ Design Style', 'dominopost-advanced-post-editor'),
            array($this, 'render_faq_style_field'),
            'dominopost-faq',
            'dominopost_faq_section'
        );
    }

    /**
     * Add auto link settings fields
     */
    private function add_auto_link_fields()
    {
        add_settings_field(
            'enable_auto_link',
            __('Enable Auto Internal Linking', 'dominopost-advanced-post-editor'),
            array($this, 'render_enable_auto_link_field'),
            'dominopost-auto-link',
            'dominopost_auto_link_section'
        );

        add_settings_field(
            'exclude_keywords',
            __('Exclude Keywords', 'dominopost-advanced-post-editor'),
            array($this, 'render_exclude_keywords_field'),
            'dominopost-auto-link',
            'dominopost_auto_link_section'
        );

        add_settings_field(
            'max_links_per_post',
            __('Max Links Per Post', 'dominopost-advanced-post-editor'),
            array($this, 'render_max_links_field'),
            'dominopost-auto-link',
            'dominopost_auto_link_section'
        );
    }

    /**
     * Render settings page
     */
    public function render_settings_page() {
        $react_admin = new DominoPost_Admin_React();
        $react_admin->render_root();
    }

    /**
     * Placeholder methods for settings sections to avoid WordPress warnings
     */
    public function render_toc_section_info() {}
    public function render_faq_section_info() {}
    public function render_auto_link_section() {}
    public function render_toc_style_field() {}
    public function render_faq_style_field() {}
    public function render_toc_visibility_field() {}
    public function render_enable_auto_link_field() {}
    public function render_exclude_keywords_field() {}
    public function render_max_links_field() {}
    public function render_toc_title_field() {}

    /**
     * Sanitize auto link settings
     */
    public function sanitize_auto_link_settings($input)
    {
        $sanitized = array();

        if (isset($input['enable_auto_link'])) {
            $sanitized['enable_auto_link'] = 1;
        } else {
            $sanitized['enable_auto_link'] = 0;
        }

        if (isset($input['exclude_keywords'])) {
            $sanitized['exclude_keywords'] = sanitize_textarea_field($input['exclude_keywords']);
        }

        if (isset($input['max_links_per_post'])) {
            $sanitized['max_links_per_post'] = absint($input['max_links_per_post']);
        }

        return $sanitized;
    }

    /**
     * Sanitize general settings
     */
    public function sanitize_general_settings($input)
    {
        $sanitized = array();
        if (isset($input['toc_style'])) $sanitized['toc_style'] = sanitize_text_field($input['toc_style']);
        if (isset($input['toc_default_collapsed'])) $sanitized['toc_default_collapsed'] = sanitize_text_field($input['toc_default_collapsed']);
        if (isset($input['toc_title'])) $sanitized['toc_title'] = sanitize_text_field($input['toc_title']);
        if (isset($input['faq_style'])) $sanitized['faq_style'] = sanitize_text_field($input['faq_style']);
        if (isset($input['copy_btn_text'])) $sanitized['copy_btn_text'] = sanitize_text_field($input['copy_btn_text']);
        if (isset($input['max_links_per_post'])) $sanitized['max_links_per_post'] = absint($input['max_links_per_post']);
        if (isset($input['max_links_per_keyword'])) $sanitized['max_links_per_keyword'] = absint($input['max_links_per_keyword']);
        if (isset($input['max_inbound_per_post'])) $sanitized['max_inbound_per_post'] = absint($input['max_inbound_per_post']);
        if (isset($input['enable_link_balancer'])) $sanitized['enable_link_balancer'] = intval($input['enable_link_balancer']);
        if (isset($input['gsc_verification_code'])) $sanitized['gsc_verification_code'] = sanitize_text_field($input['gsc_verification_code']);
        if (isset($input['bing_verification_code'])) $sanitized['bing_verification_code'] = sanitize_text_field($input['bing_verification_code']);
        if (isset($input['pinterest_verification_code'])) $sanitized['pinterest_verification_code'] = sanitize_text_field($input['pinterest_verification_code']);
        if (isset($input['yandex_verification_code'])) $sanitized['yandex_verification_code'] = sanitize_text_field($input['yandex_verification_code']);
        if (isset($input['baidu_verification_code'])) $sanitized['baidu_verification_code'] = sanitize_text_field($input['baidu_verification_code']);
        return $sanitized;
    }

    /**
     * AJAX Handler to save settings
     */
    public function ajax_save_settings()
    {
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'dominopost-admin-nonce')) {
            wp_send_json_error(array('message' => 'Invalid security token (nonce).'));
        }

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Unauthorized access. You do not have permission to manage settings.'));
        }

        $data = isset($_POST['data']) ? json_decode(wp_unslash($_POST['data']), true) : array();

        if (empty($data)) {
            wp_send_json_error(array('message' => 'No data received.'));
        }

        if (isset($data['general'])) {
            $general = get_option('dominopost_general_options', array());
            $new_general = $data['general'];
            
            // Sanitize and update general options
            $general['toc_enabled'] = sanitize_text_field($new_general['toc_enabled']);
            $general['toc_style'] = sanitize_text_field($new_general['toc_style']);
            $general['toc_default_collapsed'] = sanitize_text_field($new_general['toc_default_collapsed']);
            $general['toc_title'] = sanitize_text_field($new_general['toc_title']);
            $general['faq_style'] = sanitize_text_field($new_general['faq_style']);
            $general['faq_header'] = sanitize_text_field($new_general['faq_header']);
            if (isset($new_general['copy_btn_text'])) {
                $general['copy_btn_text'] = sanitize_text_field($new_general['copy_btn_text']);
            }
            if (isset($new_general['toc_threshold'])) {
                $general['toc_threshold'] = sanitize_text_field($new_general['toc_threshold']);
            }
            
            if (isset($new_general['max_links_per_post'])) {
                $general['max_links_per_post'] = absint($new_general['max_links_per_post']);
            }
            if (isset($new_general['max_links_per_keyword'])) {
                $general['max_links_per_keyword'] = absint($new_general['max_links_per_keyword']);
            }
            if (isset($new_general['max_inbound_per_post'])) {
                $general['max_inbound_per_post'] = absint($new_general['max_inbound_per_post']);
            }
            if (isset($new_general['enable_link_balancer'])) {
                $general['enable_link_balancer'] = intval($new_general['enable_link_balancer']);
            }
            
            // Webmaster verification codes
            $verification_keys = array(
                'gsc_verification_code',
                'bing_verification_code',
                'pinterest_verification_code',
                'yandex_verification_code',
                'baidu_verification_code',
            );
            foreach ($verification_keys as $v_key) {
                if (isset($new_general[$v_key])) {
                    $code = trim($new_general[$v_key]);
                    if (preg_match('/content=["\']([^"\']+)["\']/i', $code, $m)) {
                        $code = $m[1];
                    }
                    $general[$v_key] = sanitize_text_field(strip_tags($code));
                }
            }
            
            update_option('dominopost_general_options', $general);
        }

        if (isset($data['ai'])) {
            $ai = get_option('dominopost_ai_options', array());
            if (!is_array($ai)) {
                $ai = array();
            }
            $new_ai = $data['ai'];

            // Sanitize and update AI options (preserve existing keys on partial saves)
            if (isset($new_ai['provider'])) {
                $ai['provider'] = sanitize_text_field($new_ai['provider']);
            }
            if (isset($new_ai['api_url'])) {
                $ai['api_url'] = esc_url_raw($new_ai['api_url']);
            }
            if (isset($new_ai['api_key'])) {
                $ai['api_key'] = sanitize_text_field($new_ai['api_key']);
            }
            if (isset($new_ai['model'])) {
                $ai['model'] = sanitize_text_field($new_ai['model']);
            }
            if (isset($new_ai['unsplash_access_key'])) {
                $ai['unsplash_access_key'] = preg_replace('/[^A-Za-z0-9_\-]/', '', (string) $new_ai['unsplash_access_key']);
            }

            update_option('dominopost_ai_options', $ai);
        }

        if (isset($data['sitemap'])) {
            $sitemap = get_option('dominopost_sitemap_options', array());
            $new_sitemap = $data['sitemap'];

            $sitemap['enabled'] = (!empty($new_sitemap['enabled']) && $new_sitemap['enabled'] !== '0') ? '1' : '0';
            if (isset($new_sitemap['post_types']) && is_array($new_sitemap['post_types'])) {
                $sitemap['post_types'] = array_map('sanitize_key', $new_sitemap['post_types']);
            }
            if (isset($new_sitemap['taxonomies']) && is_array($new_sitemap['taxonomies'])) {
                $sitemap['taxonomies'] = array_map('sanitize_key', $new_sitemap['taxonomies']);
            }
            if (isset($new_sitemap['include_images'])) {
                $sitemap['include_images'] = (!empty($new_sitemap['include_images']) && $new_sitemap['include_images'] !== '0') ? '1' : '0';
            }
            if (isset($new_sitemap['max_entries'])) {
                $sitemap['max_entries'] = max(10, min(5000, absint($new_sitemap['max_entries'])));
            }
            if (isset($new_sitemap['exclude_ids'])) {
                $sitemap['exclude_ids'] = sanitize_text_field($new_sitemap['exclude_ids']);
            }
            if (isset($new_sitemap['ping_search_engines'])) {
                $sitemap['ping_search_engines'] = (!empty($new_sitemap['ping_search_engines']) && $new_sitemap['ping_search_engines'] !== '0') ? '1' : '0';
            }
            if (isset($new_sitemap['override_external'])) {
                $sitemap['override_external'] = (!empty($new_sitemap['override_external']) && $new_sitemap['override_external'] !== '0') ? '1' : '0';
            }

            update_option('dominopost_sitemap_options', $sitemap);
            update_option('dominopost_flush_sitemap_rewrite', '1');
        }

        wp_send_json_success(array('message' => 'Settings saved successfully!'));
    }

    public static function check_daily_limit($type)
    {
        if (defined('DOMINOPOST_PRO_VERSION')) {
            return true; // Pro users have no limit
        }

        $today = wp_date('Y-m-d');
        $usage = get_option('dominopost_daily_usage', array());
        if (!isset($usage['date']) || $usage['date'] !== $today) {
            return true; // No limit reached since it will be reset
        }

        $limit = 3;
        $current = isset($usage[$type]) ? $usage[$type] : 0;

        return $current < $limit;
    }

    public static function increment_daily_usage($type)
    {
        $today = wp_date('Y-m-d');
        $usage = get_option('dominopost_daily_usage', array());
        if (!isset($usage['date']) || $usage['date'] !== $today) {
            $usage = array(
                'date' => $today,
                'articles' => 0,
                'products' => 0
            );
        }

        $usage[$type] = isset($usage[$type]) ? $usage[$type] + 1 : 1;
        update_option('dominopost_daily_usage', $usage);
        return $usage[$type];
    }

    public static function get_daily_usage()
    {
        $today = wp_date('Y-m-d');
        $usage = get_option('dominopost_daily_usage', array());
        if (!isset($usage['date']) || $usage['date'] !== $today) {
            $usage = array(
                'date' => $today,
                'articles' => 0,
                'products' => 0
            );
            update_option('dominopost_daily_usage', $usage);
        }
        return $usage;
    }
}
