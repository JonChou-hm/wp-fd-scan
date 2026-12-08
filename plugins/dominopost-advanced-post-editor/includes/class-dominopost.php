<?php

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}


class DominoPost
{

    protected $loader;
    protected $plugin_name;
    protected $version;

    public function __construct()
    {
        if (defined('DOMINOPOST_VERSION')) {
            $this->version = DOMINOPOST_VERSION;
        } else {
            $this->version = '2.6.0';
        }
        $this->plugin_name = 'dominopost-advanced-post-editor';

        $this->load_dependencies();
        $this->define_admin_hooks();
        $this->define_public_hooks();
        $this->define_shortcodes();
    }

    private function load_dependencies()
    {
        require_once DOMINOPOST_PLUGIN_DIR . 'includes/class-dominopost-loader.php';
        require_once DOMINOPOST_PLUGIN_DIR . 'includes/class-dominopost-meta-boxes.php';
        require_once DOMINOPOST_PLUGIN_DIR . 'includes/class-dominopost-content-analyzer.php';

        // Phase 3: Content Management Tools
        require_once DOMINOPOST_PLUGIN_DIR . 'includes/class-dominopost-settings.php';
        require_once DOMINOPOST_PLUGIN_DIR . 'includes/class-dominopost-find-replace.php';

        // Phase 4: Advanced Content Management
        require_once DOMINOPOST_PLUGIN_DIR . 'includes/class-dominopost-related-posts.php';
        require_once DOMINOPOST_PLUGIN_DIR . 'includes/class-dominopost-update-reminder.php';
        require_once DOMINOPOST_PLUGIN_DIR . 'includes/class-dominopost-insights.php';
        require_once DOMINOPOST_PLUGIN_DIR . 'includes/class-dominopost-notice.php';

        $this->loader = new DominoPost_Loader();

        // Initialize Phase 3 classes
        new DominoPost_Settings();
        new DominoPost_Find_Replace();

        // Initialize Phase 4 classes
        new DominoPost_Related_Posts();
        new DominoPost_Update_Reminder();

        // Broken Link Checker
        require_once DOMINOPOST_PLUGIN_DIR . 'includes/broken-link-checker/class-dominopost-broken-link-checker.php';
        new DominoPost_Broken_Link_Checker();

        // Advanced Interlinking Suite
        require_once DOMINOPOST_PLUGIN_DIR . 'includes/class-dominopost-interlinker.php';
        new DominoPost_Interlinker();

        // Unsplash helper (shared by AI Writer + image picker)
        require_once DOMINOPOST_PLUGIN_DIR . 'includes/class-dominopost-unsplash.php';

        // AI Writer
        require_once DOMINOPOST_PLUGIN_DIR . 'includes/class-dominopost-ai-writer.php';
        new DominoPost_AI_Writer();

        // AI Product Generator
        require_once DOMINOPOST_PLUGIN_DIR . 'includes/class-dominopost-product-generator.php';
        new DominoPost_Product_Generator();

        // AI Editor (AJAX Tasks)
        require_once DOMINOPOST_PLUGIN_DIR . 'includes/class-dominopost-ai-editor.php';
        new DominoPost_AI_Editor();

        // AI Media Button
        require_once DOMINOPOST_PLUGIN_DIR . 'includes/class-dominopost-ai-media-button.php';
        new DominoPost_AI_Media_Button();

        // AI Image Generator
        require_once DOMINOPOST_PLUGIN_DIR . 'includes/class-dominopost-image-generator.php';
        new DominoPost_Image_Generator();

        // Google Search Console (via Proxy)
        require_once DOMINOPOST_PLUGIN_DIR . 'includes/class-dominopost-gsc.php';
        $dp_gsc = new DominoPost_GSC();

        // Google Analytics (via Proxy)
        require_once DOMINOPOST_PLUGIN_DIR . 'includes/class-dominopost-ga.php';
        $dp_ga = new DominoPost_GA();

        // XML Sitemap Engine
        require_once DOMINOPOST_PLUGIN_DIR . 'includes/class-dominopost-sitemap.php';
        new DominoPost_Sitemap();

        // SEO Suite (titles, meta, schema, redirects, analysis, importers)
        require_once DOMINOPOST_PLUGIN_DIR . 'includes/seo/class-dominopost-seo.php';
        DominoPost_SEO::instance();

        // Keyword Research (autocomplete expansion, intent, content gaps)
        require_once DOMINOPOST_PLUGIN_DIR . 'includes/class-dominopost-keyword-research.php';
        new DominoPost_Keyword_Research();

        // Growth Insights (combines Search Console + Analytics + your posts)
        if (file_exists(DOMINOPOST_PLUGIN_DIR . 'includes/class-dominopost-growth.php')) {
            require_once DOMINOPOST_PLUGIN_DIR . 'includes/class-dominopost-growth.php';
            new DominoPost_Growth($dp_gsc, $dp_ga);
        }

        // MCP (Model Context Protocol) Server
        require_once DOMINOPOST_PLUGIN_DIR . 'includes/mcp/class-dominopost-mcp-auth.php';
        require_once DOMINOPOST_PLUGIN_DIR . 'includes/mcp/class-dominopost-mcp-tools.php';
        require_once DOMINOPOST_PLUGIN_DIR . 'includes/mcp/class-dominopost-mcp-server.php';
        DominoPost_MCP_Auth::instance();
        DominoPost_MCP_Tools::instance();
        DominoPost_MCP_Server::instance();

        // Insights and Notices
        new DominoPost_Insights();
        DominoPost_Notice::instance();

        // Review Notice
        require_once DOMINOPOST_PLUGIN_DIR . 'includes/class-dominopost-review-notice.php';
        DominoPost_Review_Notice::instance();

        // React Admin UI
        require_once DOMINOPOST_PLUGIN_DIR . 'includes/class-dominopost-admin-react.php';
        new DominoPost_Admin_React();
    }

    private function define_admin_hooks()
    {
        $meta_boxes = new DominoPost_Meta_Boxes();

        // Disable Gutenberg
        add_filter('use_block_editor_for_post_type', array($this, 'disable_gutenberg'), 10, 2);

        // Add TinyMCE custom buttons
        add_action('admin_init', array($this, 'setup_tinymce_buttons'));

        // Enqueue admin scripts
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));

        // Register AJAX handlers
        add_action('wp_ajax_dominopost_refresh_content_stats', array($this, 'ajax_refresh_content_stats'));

        // Redundancy Check
        add_action('admin_notices', array($this, 'classic_editor_redundancy_notice'));
    }

    /**
     * Notify user if they have Classic Editor plugin installed unnecessarily
     */
    public function classic_editor_redundancy_notice()
    {
        if (!current_user_can('activate_plugins')) {
            return;
        }

        if (class_exists('Classic_Editor')) {
            ?>
            <div class="notice notice-warning is-dismissible dp-redundancy-notice">
                <p>
                    <strong><?php esc_html_e('DominoPost Notice:', 'dominopost-advanced-post-editor'); ?></strong>
                    <?php esc_html_e('You have the Classic Editor plugin active. Since DominoPost has built-in Classic Editor support and disables Gutenberg automatically, you can safely deactivate the standalone Classic Editor plugin.', 'dominopost-advanced-post-editor'); ?>
                </p>
            </div>
            <?php
        }
    }

    public function enqueue_admin_scripts()
    {
        $screen = get_current_screen();
        if (!$screen) {
            return;
        }

        $is_edit_screen = in_array($screen->base, array('post', 'page'));
        $is_settings_page = ($screen->id === 'toplevel_page_dominopost-settings');

        if (!$is_edit_screen && !$is_settings_page) {
            return;
        }

        // Add root for Title Case Fixer in editor
        if ($is_edit_screen) {
            add_action('edit_form_top', function() {
                echo '<div id="dominopost-title-case-root" style="position:relative;"></div>';
            });
        }

        // Load modern admin CSS
        wp_enqueue_style($this->plugin_name . '-admin', DOMINOPOST_PLUGIN_URL . 'assets/css/dominopost-admin.css', array(), time(), 'all');
        
        // Localized strings for components that might still need them (TinyMCE)
        $i18n_strings = array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('dominopost-admin-nonce'),
            'ai_nonce' => wp_create_nonce('dominopost_ai_nonce'),
            'post_id' => get_the_ID()
        );
        
        // We still load a minimal version of dominopost-admin.js if it contains TinyMCE button logic
        // But the case fixer is now React
        wp_localize_script('dominopost-admin-react', 'dominopost_i18n', $i18n_strings);
        wp_localize_script('dominopost-editor-native', 'dominopost_i18n', $i18n_strings);
    }

    private function define_public_hooks()
    {
        add_action('wp_enqueue_scripts', array($this, 'enqueue_scripts_styles'));
        add_filter('the_content', array($this, 'process_toc_content'), 20);
    }

    public function enqueue_scripts_styles()
    {
        // Force reload of PUBLIC CSS and JS
        wp_enqueue_style($this->plugin_name, DOMINOPOST_PLUGIN_URL . 'assets/css/dominopost-public.css', array(), time(), 'all');

        wp_enqueue_script($this->plugin_name, DOMINOPOST_PLUGIN_URL . 'assets/js/dominopost-public.js', array('jquery'), time(), true);

        $options = get_option('dominopost_general_options', array());
        wp_localize_script($this->plugin_name, 'dominoPostPublicData', array(
            'copyBtnText' => isset($options['copy_btn_text']) && !empty($options['copy_btn_text']) ? $options['copy_btn_text'] : 'Copy Block'
        ));
    }

    private function define_shortcodes()
    {
        add_shortcode('dominopost_toc', array($this, 'dominopost_toc_shortcode'));
    }

    public function dominopost_toc_shortcode($atts, $content = null)
    {
        global $post;

        $options = get_option('dominopost_general_options', array());
        $toc_enabled = isset($options['toc_enabled']) ? $options['toc_enabled'] : '1';
        if ($toc_enabled === '0') {
            return '';
        }

        // Get style from post meta or default from global settings
        $style = get_post_meta($post->ID, '_dominopost_toc_style', true);
        if (!$style) {
            $options = get_option('dominopost_general_options', array());
            $style = isset($options['toc_style']) ? $options['toc_style'] : 'bullets';
        }
        $style_class = 'toc-style-' . strtolower(str_replace(' ', '-', $style));

        // Get default collapsed setting
        $options = get_option('dominopost_general_options', array());
        $default_collapsed = isset($options['toc_default_collapsed']) && $options['toc_default_collapsed'] === '1';
        $collapsed_attr = $default_collapsed ? ' data-default-collapsed="true"' : '';

        // Get Custom Title
        $toc_title = isset($options['toc_title']) && !empty($options['toc_title']) ? $options['toc_title'] : __('Table of Contents', 'dominopost-advanced-post-editor');

        $output = '<!--DOMINOPOST_TOC_START-->';
        $output .= '<div class="dominopost-toc ' . esc_attr($style_class) . '"' . $collapsed_attr . '>';
        $output .= '<h3>' . esc_html($toc_title) . '</h3>';
        // We ignore the passed content (stale static list) and use a placeholder for dynamic generation
        $output .= '<!--DOMINOPOST_TOC_PLACEHOLDER-->';
        $output .= '</div>';
        $output .= '<!--DOMINOPOST_TOC_END-->';
        return $output;
    }

    /**
     * Process content to generate Dynamic TOC
     */
    public function process_toc_content($content)
    {
        // Only run if our placeholder exists (meaning shortcode was used)
        if (strpos($content, '<!--DOMINOPOST_TOC_PLACEHOLDER-->') === false) {
            return $content;
        }

        // Temporarily strip the TOC block to avoid matching its own h3 header
        $content_for_matching = preg_replace('/<!--DOMINOPOST_TOC_START-->.*?<!--DOMINOPOST_TOC_END-->/is', '<!--DOMINOPOST_TOC_TEMP_PLACEHOLDER-->', $content);

        // 1. Find all Headers (h2-h6)
        // We exclude h1 as it's usually the title
        if (!preg_match_all('/<h([2-6])([^>]*)>(.*?)<\/h\1>/i', $content_for_matching, $matches, PREG_SET_ORDER)) {
            // No headers found, remove placeholder and comments from the original content
            $clean_content = preg_replace('/<!--DOMINOPOST_TOC_START-->.*?<!--DOMINOPOST_TOC_END-->/is', '', $content);
            return $clean_content;
        }

        // Filter out FAQ questions from the TOC to prevent cluttering
        $filtered_matches = array();
        foreach ($matches as $match) {
            if (strpos($match[2], 'dp-faq-question') === false) {
                $filtered_matches[] = $match;
            }
        }
        $matches = $filtered_matches;

        if (empty($matches)) {
            return str_replace('<!--DOMINOPOST_TOC_PLACEHOLDER-->', '', $content);
        }

        // --- INTELLIGENT FILTERING FOR LONG CONTENT ---
        // Rule: If total > 25, simplify the TOC structure
        if (count($matches) > 25) {
            // 1. Determine available levels
            $levels = array();
            foreach ($matches as $m) {
                $levels[] = intval($m[1]); // Extract level (2, 3, etc.)
            }
            $unique_levels = array_unique($levels);
            sort($unique_levels);

            // 2. Identify "Prime" (min level) and "Secondary" (next level)
            if (!empty($unique_levels)) {
                $prime = $unique_levels[0]; // e.g. 2
                $secondary = isset($unique_levels[1]) ? $unique_levels[1] : null; // e.g. 3

                // 3. Count frequencies
                $prime_count = 0;
                $secondary_count = 0;
                foreach ($levels as $l) {
                    if ($l === $prime)
                        $prime_count++;
                    if ($secondary && $l === $secondary)
                        $secondary_count++;
                }

                // 4. Decision Matrix
                $allowed_levels = array();

                // If Prime + Secondary > 25, keep ONLY Prime
                if (($prime_count + $secondary_count) > 25) {
                    $allowed_levels[] = $prime;
                }
                // Otherwise keeps Prime + Secondary
                else {
                    $allowed_levels[] = $prime;
                    if ($secondary)
                        $allowed_levels[] = $secondary;
                }

                // 5. Filter the matches array to only include allowed levels
                $filtered_matches = array();
                foreach ($matches as $match) {
                    if (in_array(intval($match[1]), $allowed_levels)) {
                        $filtered_matches[] = $match;
                    }
                }
                $matches = $filtered_matches;
            }
        }

        $toc_list = '<ul>';
        $current_depth = 2; // Start matching at h2 likely, but we track logic below
        $counters = array();

        // Used to track duplicate IDs
        $anchors = array();

        foreach ($matches as $match) {
            $level = intval($match[1]);
            $attrs = $match[2];
            $title = strip_tags($match[3]); // Clean title for anchor text
            $full_match = $match[0];

            // Generate ID
            // Check if ID exists in attributes
            if (preg_match('/id=["\']([^"\']+)["\']/', $attrs, $id_match)) {
                $id = $id_match[1];
            } else {
                // Generate slug from title
                $id = sanitize_title($title);
                if (empty($id)) {
                    $id = 'section';
                }
                // Ensure unique
                if (isset($anchors[$id])) {
                    $anchors[$id]++;
                    $id .= '-' . $anchors[$id];
                } else {
                    $anchors[$id] = 1;
                }

                // Inject ID into content
                // We use a robust replacement: replace the WHOLE header tag with one containing the ID
                $new_attrs = $attrs . ' id="' . $id . '"';
                $new_header = '<h' . $level . $new_attrs . '>' . $match[3] . '</h' . $level . '>';
                // Be careful to replace only this instance. using str_replace might replace duplicates.
                // Using preg_replace with limit 1 is safer if we loop
                $content = $this->str_replace_first($full_match, $new_header, $content);
            }

            // Build List Structure
            // Simple approach: Nested Lists
            // Note: A robust nested list logic is complex.
            // For now, we'll use a flat list or simple indentation class based on level
            // Or basic nesting logic:

            $toc_list .= '<li class="toc-level-' . $level . '"><a href="#' . $id . '">' . $title . '</a></li>';
        }

        $toc_list .= '</ul>';

        // Replace Placeholder
        $content = str_replace('<!--DOMINOPOST_TOC_PLACEHOLDER-->', $toc_list, $content);

        // Clean up start/end comments
        $content = str_replace(array('<!--DOMINOPOST_TOC_START-->', '<!--DOMINOPOST_TOC_END-->'), '', $content);

        return $content;
    }

    /**
     * Helper to replace first occurrence
     */
    private function str_replace_first($search, $replace, $subject)
    {
        $pos = strpos($subject, $search);
        if ($pos !== false) {
            return substr_replace($subject, $replace, $pos, strlen($search));
        }
        return $subject;
    }

    /**
     * Disable the Gutenberg editor for all post types.
     */
    public function disable_gutenberg($current_status, $post_type)
    {
        return false;
    }

    /**
     * Check user permissions and add filters for TinyMCE buttons.
     */
    public function setup_tinymce_buttons()
    {
        if (current_user_can('edit_posts')) {
            add_filter('mce_external_plugins', array($this, 'add_tinymce_plugins'));
            add_filter('mce_buttons_3', array($this, 'add_dominopost_toolbar_row'));
            add_filter('mce_css', array($this, 'add_tinymce_editor_styles'));

            // Force Toolbar Toggle open
            add_filter('tiny_mce_before_init', array($this, 'force_open_toolbar_toggle'));

            // Print early global variable in admin head for TinyMCE scripts
            add_action('admin_head', array($this, 'print_tinymce_pro_var'));
        }
    }

    /**
     * Output global isPro variable early for TinyMCE plugins.
     */
    public function print_tinymce_pro_var()
    {
        ?>
        <script type="text/javascript">
            window.dominopost_is_pro = <?php echo defined('DOMINOPOST_PRO_VERSION') ? 'true' : 'false'; ?>;
        </script>
        <?php
    }

    /**
     * Force the toolbar toggle to be open by default so DominoPost buttons are visible.
     */
    public function force_open_toolbar_toggle($init)
    {
        $init['wordpress_adv_hidden'] = false;
        return $init;
    }

    /**
     * Add the custom TinyMCE plugins JS file.
     */
    public function add_tinymce_plugins($plugin_array)
    {
        // Use time() to guarantee cache clearing
        $js_file = DOMINOPOST_PLUGIN_URL . 'assets/js/dominopost-tinymce.js?ver=' . time();

        // Register the new label
        $plugin_array['dominopost_label'] = $js_file;

        // Register the feature buttons
        // Register the feature buttons
        $plugin_array['dominopost_toc'] = $js_file;
        $plugin_array['dominopost_case_fixer'] = $js_file;
        $plugin_array['dominopost_copy_code'] = $js_file;
        $plugin_array['dominopost_emoji_picker'] = $js_file;
        $plugin_array['dominopost_table'] = $js_file;
        $plugin_array['dominopost_download_button'] = $js_file;
        $plugin_array['dominopost_find_replace'] = $js_file;
        $plugin_array['dominopost_internal_link'] = $js_file;
        $plugin_array['dominopost_external_link'] = $js_file;
        $plugin_array['dominopost_ai_rewrite'] = $js_file;
        $plugin_array['dominopost_ai_faq'] = $js_file;
        $plugin_array['dominopost_grammar_fixer'] = $js_file;
        $plugin_array['dominopost_seo_keyword'] = $js_file;
        $plugin_array['dominopost_seo_score'] = $js_file;

        // Hook for PRO version to add plugins
        return apply_filters('dominopost_editor_plugins', $plugin_array, $js_file);
    }

    /**
     * Add all DominoPost buttons to the third row.
     */
    public function add_dominopost_toolbar_row($buttons)
    {
        array_push($buttons, 'dominopost_label');
        array_push($buttons, 'dominopost_toc');
        array_push($buttons, 'dominopost_case_fixer');
        array_push($buttons, 'dominopost_copy_code');
        array_push($buttons, 'dominopost_emoji_picker');
        array_push($buttons, 'dominopost_find_replace');
        array_push($buttons, 'dominopost_table');
        array_push($buttons, 'dominopost_download_button');
        
        // Show PRO features as locked options in FREE version
        array_push($buttons, 'dominopost_internal_link');
        array_push($buttons, 'dominopost_external_link');
        array_push($buttons, 'dominopost_ai_rewrite');
        array_push($buttons, 'dominopost_ai_faq');
        array_push($buttons, 'dominopost_grammar_fixer');
        array_push($buttons, 'dominopost_seo_keyword');

        // Live SEO score badge (only where the SEO box exists)
        if (class_exists('DominoPost_SEO') && !DominoPost_SEO::other_plugin_in_control()) {
            $screen = function_exists('get_current_screen') ? get_current_screen() : null;
            if ($screen && !empty($screen->post_type) && array_key_exists($screen->post_type, DominoPost_SEO::get_post_types())) {
                array_push($buttons, 'dominopost_seo_score');
            }
        }

        // Hook for PRO version to add buttons
        return apply_filters('dominopost_editor_buttons', $buttons);
    }

    /**
     * Add custom CSS to TinyMCE editor
     */
    public function add_tinymce_editor_styles($mce_css)
    {
        if (!empty($mce_css)) {
            $mce_css .= ',';
        }
        $mce_css .= DOMINOPOST_PLUGIN_URL . 'assets/css/dominopost-editor.css?ver=' . time();
        return $mce_css;
    }

    /**
     * AJAX handler for refreshing content stats
     */
    public function ajax_refresh_content_stats()
    {
        // Get the content from POST
        $content = isset($_POST['content']) ? wp_kses_post(wp_unslash($_POST['content'])) : '';

        // Create analyzer instance
        $analyzer = new DominoPost_Content_Analyzer();

        // Get stats
        $stats = $analyzer->get_content_stats($content);

        // Return JSON response
        wp_send_json_success($stats);
    }


    public function run()
    {
        $this->loader->run();
    }

    public function get_plugin_name()
    {
        return $this->plugin_name;
    }

    public function get_loader()
    {
        return $this->loader;
    }

    public function get_version()
    {
        return $this->version;
    }
}
