<?php

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

class DominoPost_Admin_React
{
    public function __construct()
    {
        add_action('admin_menu', array($this, 'add_menu_page'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_scripts'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_frontend_scripts'));
    }

    public function add_menu_page()
    {
        // Submenu for React UI is already handled by existing classes
    }

    public function enqueue_scripts($hook)
    {
        $screen      = get_current_screen();
        $is_editor   = $screen && in_array($screen->base, array('post', 'page'));
        $editor_hooks = array('post.php', 'post-new.php');
        $admin_hooks  = array(
            'dominopost_page_dominopost-ai-writer',
            'toplevel_page_dominopost-settings',
            'dominopost_page_dominopost-tools',
            'dominopost_page_dominopost-product-generator',
            'dominopost_page_dominopost-keyword-research',
            'dominopost_page_dominopost-gsc-analytics',
            'dominopost_page_dominopost-google-analytics',
            'dominopost_page_dominopost-interlinking',
            'dominopost_page_dominopost-webmaster-tools',
            'dominopost_page_dominopost-mcp',
            'dominopost_page_dominopost-more-features',
            'dominopost_page_dominopost-seo',
            'dominopost_page_dominopost-image-seo',
            'dominopost-settings_page_dominopost-image-seo',
            'dominopost-settings_page_dominopost-seo',
            'dominopost_page_dominopost-growth',
        );

        // ── Post / Page edit screens ──────────────────────────────────────────
        // Load the native, high-performance editor interactions script (No React/Chakra).
        if (in_array($hook, $editor_hooks) || $is_editor) {
            $path = DOMINOPOST_PLUGIN_DIR . 'assets/js/dominopost-editor.js';
            $url  = DOMINOPOST_PLUGIN_URL . 'assets/js/dominopost-editor.js';

            // Register and enqueue native JS
            wp_enqueue_script(
                'dominopost-editor-native',
                $url,
                array('jquery'),
                time(), // cache-busting during dev/production parity
                true
            );

            // Localize stats/AI variables
            wp_localize_script('dominopost-editor-native', 'dominoPostEditor', array(
                'ajaxUrl'    => admin_url('admin-ajax.php'),
                'adminNonce' => wp_create_nonce('dominopost-admin-nonce'),
                'aiNonce'    => wp_create_nonce('dp_media_ai_nonce'),
                'postId'     => get_the_ID(),
                'isPro'      => $this->is_pro(),
                'i18n'       => array(
                    'generating'      => __('Generating article, please wait...', 'dominopost-advanced-post-editor'),
                    'generateError'   => __('AI generation failed. Please try again.', 'dominopost-advanced-post-editor'),
                    'fieldRequired'   => __('Focus Keyword is required.', 'dominopost-advanced-post-editor'),
                    'sentenceCase'    => __('Sentence case', 'dominopost-advanced-post-editor'),
                    'uppercase'       => __('UPPERCASE', 'dominopost-advanced-post-editor'),
                    'lowercase'       => __('lowercase', 'dominopost-advanced-post-editor'),
                    'capitalizedCase' => __('Capitalized Case', 'dominopost-advanced-post-editor'),
                )
            ));

            // Localize global dominopost_i18n for Free & Pro TinyMCE plugins
            wp_localize_script('dominopost-editor-native', 'dominopost_i18n', array(
                'ajax_url'        => admin_url('admin-ajax.php'),
                'nonce'           => wp_create_nonce('dominopost-admin-nonce'),
                'ai_nonce'        => wp_create_nonce('dominopost_ai_nonce'),
                'post_id'         => get_the_ID(),
                'userCaseFixer'   => __('User Case Fixer', 'dominopost-advanced-post-editor'),
                'sentenceCase'    => __('Sentence case', 'dominopost-advanced-post-editor'),
                'uppercase'       => __('UPPERCASE', 'dominopost-advanced-post-editor'),
                'lowercase'       => __('lowercase', 'dominopost-advanced-post-editor'),
                'capitalizedCase' => __('Capitalized Case', 'dominopost-advanced-post-editor'),
                'toc'             => __('Table of Contents', 'dominopost-advanced-post-editor'),
                'noHeadings'      => __('No headings found to generate a Table of Contents.', 'dominopost-advanced-post-editor'),
                'copyCode'        => __('Insert Code Block', 'dominopost-advanced-post-editor'),
            ));
            
            $needs_insights = (current_user_can('manage_options') && get_option('dominopost_insights_consent') === false && !get_transient('dominopost_insights_notice_dismissed'));
            if (!$needs_insights) {
                return;
            }
        }

        // ── Plugin admin pages ────────────────────────────────────────────────
        // Load the full admin bundle (Chakra UI).
        // Security check: DominoPost admin pages, credentials, and settings are strictly restricted to administrators.
        if (!current_user_can('manage_options')) {
            return;
        }

        $valid_dp_pages = array(
            'dominopost-settings',
            'dominopost-ai-writer',
            'dominopost-tools',
            'dominopost-product-generator',
            'dominopost-keyword-research',
            'dominopost-gsc-analytics',
            'dominopost-google-analytics',
            'dominopost-interlinking',
            'dominopost-webmaster-tools',
            'dominopost-mcp',
            'dominopost-more-features',
            'dominopost-seo',
            'dominopost-image-seo',
            'dominopost-growth',
        );

        $page_param     = isset($_GET['page']) ? sanitize_text_field(wp_unslash($_GET['page'])) : '';
        $is_dp_admin    = in_array($hook, $admin_hooks, true) || in_array($page_param, $valid_dp_pages, true);
        $needs_insights = (get_option('dominopost_insights_consent') === false && !get_transient('dominopost_insights_notice_dismissed'));

        if (!$is_dp_admin && !$needs_insights) {
            return;
        }

        if ($is_dp_admin) {
            // Disable WordPress emojis on our React pages to prevent virtual DOM crashes
            // WP's twemoji replaces text nodes with <img> tags, breaking React reconciliation
            remove_action('admin_print_scripts', 'print_emoji_detection_script');
            remove_action('admin_print_styles', 'print_emoji_styles');
        }

        $path = DOMINOPOST_PLUGIN_DIR . 'assets/js/dominopost-admin-react.js';
        $url  = DOMINOPOST_PLUGIN_URL . 'assets/js/dominopost-admin-react.js';

        if (file_exists($path)) {
            wp_enqueue_script(
                'dominopost-admin-react',
                $url,
                array('wp-element', 'jquery'),
                filemtime($path),
                true
            );

            $current_page = 'settings';
            if ($hook === 'dominopost_page_dominopost-ai-writer')  $current_page = 'ai-writer';
            if ($hook === 'dominopost_page_dominopost-tools')       $current_page = 'tools';
            if ($hook === 'dominopost_page_dominopost-product-generator') $current_page = 'product-generator';
            if ($hook === 'dominopost_page_dominopost-keyword-research') $current_page = 'keyword-research';
            if ($hook === 'dominopost_page_dominopost-gsc-analytics') $current_page = 'gsc-analytics';
            if ($hook === 'dominopost_page_dominopost-google-analytics') $current_page = 'google-analytics';
            if ($hook === 'dominopost_page_dominopost-interlinking') $current_page = 'interlinking';
            if ($hook === 'dominopost_page_dominopost-webmaster-tools') $current_page = 'webmaster-tools';
            if ($hook === 'dominopost_page_dominopost-mcp') $current_page = 'mcp';
            if ($hook === 'dominopost_page_dominopost-more-features') $current_page = 'more-features';
            if ($hook === 'dominopost_page_dominopost-seo' || $page_param === 'dominopost-seo') $current_page = 'seo';
            if ($hook === 'dominopost_page_dominopost-image-seo' || $hook === 'dominopost-settings_page_dominopost-image-seo' || $page_param === 'dominopost-image-seo') $current_page = 'image-seo';
            if ($hook === 'dominopost_page_dominopost-growth' || $page_param === 'dominopost-growth') $current_page = 'growth';


            $ai_options = get_option('dominopost_ai_options', array());
            $general_options = get_option('dominopost_general_options', array());
            $api_key = isset($ai_options['api_key']) ? $ai_options['api_key'] : '';
            $usage = DominoPost_Settings::get_daily_usage();

            wp_localize_script('dominopost-admin-react', 'dominoPostData', array(
                'apiUrl'      => rest_url('dominopost/v1/'),
                'nonce'       => wp_create_nonce('wp_rest'),
                'adminNonce'  => wp_create_nonce('dominopost-admin-nonce'),
                'aiNonce'     => wp_create_nonce('dominopost_ai_nonce'),
                'insightsNonce'=> wp_create_nonce('dominopost_insights_nonce'),
                'ajaxUrl'     => admin_url('admin-ajax.php'),
                'siteUrl'     => get_site_url(),
                'version'     => DOMINOPOST_VERSION,
                'currentPage' => $current_page,
                'isWooCommerceActive' => class_exists('WooCommerce'),
                'hasApiKey'   => current_user_can('manage_options') && !empty($api_key),
                'isPro'       => $this->is_pro(),
                'upgradeUrl'  => 'https://dominopress.com/plugin/dominopost?ref=' . urlencode(wp_parse_url(home_url(), PHP_URL_HOST)),
                'dailyArticlesUsage' => isset($usage['articles']) ? intval($usage['articles']) : 0,
                'dailyProductsUsage' => isset($usage['products']) ? intval($usage['products']) : 0,
                'defaultCategory' => (int) get_option('default_category', 1),
                'categories'  => array_map(function($c) {
                    return array('id' => (int) $c->term_id, 'name' => $c->name);
                }, (array) get_categories(array('hide_empty' => false))),
                'authors'     => array_map(function($u) {
                    return array('id' => (int) $u->ID, 'name' => $u->display_name);
                }, (array) get_users(array('capability' => 'edit_posts', 'fields' => array('ID', 'display_name')))),
                'aiOptions'   => array(
                    'provider' => isset($ai_options['provider']) ? $ai_options['provider'] : 'gemini',
                    'api_url'  => isset($ai_options['api_url']) ? $ai_options['api_url'] : 'https://openrouter.ai/api/v1/chat/completions',
                    'api_key'  => current_user_can('manage_options') && isset($ai_options['api_key']) ? $ai_options['api_key'] : '',
                    'model'    => isset($ai_options['model']) ? $ai_options['model'] : 'gemini-2.5-flash',
                    'unsplash_access_key' => current_user_can('manage_options') && isset($ai_options['unsplash_access_key']) ? $ai_options['unsplash_access_key'] : '',
                ),
                'generalOptions' => array(
                    'toc_enabled'           => isset($general_options['toc_enabled']) ? $general_options['toc_enabled'] : '1',
                    'toc_style'             => isset($general_options['toc_style']) ? $general_options['toc_style'] : 'Modern Light',
                    'toc_default_collapsed' => isset($general_options['toc_default_collapsed']) ? $general_options['toc_default_collapsed'] : '0',
                    'toc_title'             => isset($general_options['toc_title']) ? $general_options['toc_title'] : 'Table of Contents',
                    'faq_style'             => isset($general_options['faq_style']) ? $general_options['faq_style'] : '0',
                    'faq_header'            => isset($general_options['faq_header']) ? $general_options['faq_header'] : 'Frequently Asked Questions',
                    'copy_btn_text'               => isset($general_options['copy_btn_text']) ? $general_options['copy_btn_text'] : 'Copy Block',
                    'gsc_verification_code'       => isset($general_options['gsc_verification_code']) ? $general_options['gsc_verification_code'] : '',
                    'bing_verification_code'      => isset($general_options['bing_verification_code']) ? $general_options['bing_verification_code'] : '',
                    'pinterest_verification_code' => isset($general_options['pinterest_verification_code']) ? $general_options['pinterest_verification_code'] : '',
                    'yandex_verification_code'    => isset($general_options['yandex_verification_code']) ? $general_options['yandex_verification_code'] : '',
                    'baidu_verification_code'     => isset($general_options['baidu_verification_code']) ? $general_options['baidu_verification_code'] : '',
                ),
                'gsc' => array(
                    'isConnected' => (function() {
                        $tokens = get_option('dominopost_gsc_tokens');
                        return is_array($tokens) && !empty($tokens['connected']);
                    })(),
                    'connectUrl'  => (new DominoPost_GSC())->get_connect_url(),
                    'siteUrl'     => (function() {
                        $tokens = get_option('dominopost_gsc_tokens');
                        return (is_array($tokens) && !empty($tokens['siteUrl'])) ? $tokens['siteUrl'] : trailingslashit(get_site_url());
                    })(),
                    'connectedAt' => (function() {
                        $tokens = get_option('dominopost_gsc_tokens');
                        return (is_array($tokens) && !empty($tokens['connected_at'])) ? intval($tokens['connected_at']) : 0;
                    })(),
                    'isNewProperty' => (function() {
                        $tokens = get_option('dominopost_gsc_tokens');
                        if (!is_array($tokens) || empty($tokens['connected'])) return false;
                        if (!empty($tokens['is_new_property'])) return true;
                        if (!empty($tokens['connected_at']) && (time() - intval($tokens['connected_at']) < 48 * 3600)) return true;
                        return false;
                    })(),
                    'verificationCode' => isset($general_options['gsc_verification_code']) ? $general_options['gsc_verification_code'] : '',
                ),
                'ga' => array(
                    'isConnected' => (function() {
                        $tokens = get_option('dominopost_ga_tokens');
                        return is_array($tokens) && !empty($tokens['connected']);
                    })(),
                    'connectUrl'  => (new DominoPost_GA())->get_connect_url(),
                ),
                'sitemap' => array(
                    'isEnabled'       => DominoPost_Sitemap::is_enabled(),
                    'sitemapUrl'      => DominoPost_Sitemap::get_sitemap_url(),
                    'xslUrl'          => DominoPost_Sitemap::get_xsl_url(),
                    'options'         => DominoPost_Sitemap::get_options(),
                    'stats'           => DominoPost_Sitemap::get_stats(),
                    'postTypes'       => DominoPost_Sitemap::get_supported_post_types(),
                    'taxonomies'      => DominoPost_Sitemap::get_supported_taxonomies(),
                    'existingSitemap' => DominoPost_Sitemap::detect_existing_sitemap(),
                ),
                'seo' => ('dominopost_page_dominopost-seo' === $hook && class_exists('DominoPost_SEO_REST')) ? DominoPost_SEO_REST::settings_payload() : null,
                'mcp' => array(
                    'isEnabled'   => DominoPost_MCP_Auth::is_enabled(),
                    'endpointUrl' => DominoPost_MCP_Server::get_endpoint_url(),
                    'tokens'      => DominoPost_MCP_Auth::get_tokens_for_admin(),
                    'tools'       => DominoPost_MCP_Tools::instance()->get_tools_definitions(),
                ),
            ));


            // Hide WP chrome on full-page plugin views
            if ($is_dp_admin) {
                echo '<style>
                    #wpfooter { display: none !important; }
                    #wpbody-content { padding-bottom: 0 !important; }
                    .update-nag, .notice, .error, .is-dismissible { display: none !important; }
                    #dominopost-admin-root { min-height: 100vh; margin-top: -20px; margin-left: -20px; }
                </style>';
            }
        }
    }

    public function enqueue_frontend_scripts()
    {
        $script_path = DOMINOPOST_PLUGIN_DIR . 'assets/js/dominopost-admin-react.js';
        $script_url = DOMINOPOST_PLUGIN_URL . 'assets/js/dominopost-admin-react.js';

        if (file_exists($script_path)) {
            wp_enqueue_script(
                'dominopost-admin-react',
                $script_url,
                array('wp-element', 'jquery'),
                filemtime($script_path),
                true
            );

            wp_localize_script('dominopost-admin-react', 'dominoPostData', array(
                'siteUrl' => get_site_url(),
                'version' => DOMINOPOST_VERSION
            ));
        }
    }

    public function render_root()
    {
        echo '<div id="dominopost-admin-root"></div>';
    }

    private function is_pro() {
        if (!defined('DOMINOPOST_PRO_VERSION')) {
            return false;
        }

        // If Freemius helper exists, check if user has a premium license
        if (function_exists('dp_fs')) {
            return dp_fs()->can_use_premium_code();
        }

        return true;
    }
}
