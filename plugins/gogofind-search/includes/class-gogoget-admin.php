<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * WP Admin: Home, Appearance, Site Pages, Search Metrics.
 */
class GogoGet_Admin
{
    public static function init(): void
    {
        add_action('admin_menu', [self::class, 'register_menus']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueue_assets']);
        add_action('admin_init', [self::class, 'handle_posts']);
        add_action('admin_init', [self::class, 'register_settings']);
        add_action('admin_init', [self::class, 'reconcile_install_mode']);

        foreach (self::ajax_actions() as $action => $method) {
            add_action('wp_ajax_' . $action, [self::class, $method]);
        }
    }

    /**
     * @return array<string,string> Map of wp_ajax_* action name to handler method name.
     */
    private static function ajax_actions(): array
    {
        return [
            'gogoget_list_sites' => 'ajax_list_sites',
            'gogoget_create_site' => 'ajax_create_site',
            'gogoget_update_site' => 'ajax_update_site',
            'gogoget_delete_site' => 'ajax_delete_site',
            'gogoget_recrawl_check' => 'ajax_recrawl_check',
            'gogoget_recrawl' => 'ajax_recrawl',
            'gogoget_activate_pages' => 'ajax_activate_pages',
            'gogoget_deactivate_pages' => 'ajax_deactivate_pages',
            'gogoget_update_page' => 'ajax_update_page',
            'gogoget_update_page_keywords' => 'ajax_update_page_keywords',
            'gogoget_update_page_category' => 'ajax_update_page_category',
            'gogoget_upload_page_snapshot' => 'ajax_upload_page_snapshot',
            'gogoget_add_external_page' => 'ajax_add_external_page',
            'gogoget_list_categories' => 'ajax_list_categories',
            'gogoget_create_category' => 'ajax_create_category',
            'gogoget_update_category' => 'ajax_update_category',
            'gogoget_delete_category' => 'ajax_delete_category',
            'gogoget_onboarding_status' => 'ajax_onboarding_status',
            'gogoget_onboarding_start' => 'ajax_onboarding_start',
            'gogoget_save_search_config' => 'ajax_save_search_config',
            'gogoget_update_setup_preferences' => 'ajax_update_setup_preferences',
        ];
    }

    /**
     * Auth guard for every gogoget_* AJAX action: requires manage_options + a valid nonce.
     * Ends the request with wp_send_json_error() on failure.
     */
    private static function guard_ajax(): void
    {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'You do not have permission to do this.'], 403);
        }
        check_ajax_referer('gogoget_admin', 'nonce');

        if (!GogoGet_Options::is_connected()) {
            wp_send_json_error(['message' => 'Not connected to ' . GogoGet_Env::brand_name() . '.'], 400);
        }
    }

    /**
     * Send a GogoGet_Api::request() result back as a wp_send_json_success/error response.
     *
     * @param mixed $result
     */
    private static function send_ajax_result($result): void
    {
        if (is_array($result) && isset($result['error'])) {
            wp_send_json_error(['message' => (string) $result['error']]);
        }
        wp_send_json_success($result);
    }

    private static function post_int(string $key, int $default = 0): int
    {
        return isset($_POST[$key]) ? absint(wp_unslash($_POST[$key])) : $default;
    }

    private static function post_string(string $key, string $default = ''): string
    {
        return isset($_POST[$key]) ? sanitize_text_field(wp_unslash($_POST[$key])) : $default;
    }

    private static function post_bool(string $key): bool
    {
        if (!isset($_POST[$key])) {
            return false;
        }
        $value = sanitize_text_field(wp_unslash($_POST[$key]));
        return in_array($value, ['1', 'true', 'on', 'yes'], true);
    }

    /**
     * @return int[]
     */
    private static function post_int_list(string $key): array
    {
        if (!isset($_POST[$key])) {
            return [];
        }
        $raw = wp_unslash($_POST[$key]);
        if (is_string($raw)) {
            // json_decode does not sanitize; restrict to digits/commas/brackets then absint each id.
            $clean = preg_replace('/[^0-9,\[\]\s\-]/', '', $raw);
            $decoded = json_decode($clean, true);
            $raw = is_array($decoded) ? $decoded : explode(',', sanitize_text_field($clean));
        }
        if (!is_array($raw)) {
            return [];
        }
        return array_values(array_filter(array_map('absint', $raw)));
    }

    public static function ajax_list_sites(): void
    {
        self::guard_ajax();
        $sites = GogoGet_Api::list_sites_pages();
        if (isset($sites['error'])) {
            wp_send_json_error(['message' => (string) $sites['error']]);
        }
        // Platform may return a bare list or a { sites: [...] } wrapper.
        if (is_array($sites) && isset($sites['sites']) && is_array($sites['sites'])) {
            $sites = $sites['sites'];
        }
        if (!is_array($sites)) {
            $sites = [];
        }
        $categories = GogoGet_Api::list_categories();
        $compliance = GogoGet_Api::get_compliance_summary();
        $onboarding = GogoGet_Api::get_onboarding_status();
        wp_send_json_success([
            'sites' => array_values($sites),
            'categories' => isset($categories['error']) ? [] : $categories,
            'compliance' => isset($compliance['error']) ? null : $compliance,
            'onboardingStatus' => isset($onboarding['error']) ? null : $onboarding,
        ]);
    }

    public static function ajax_create_site(): void
    {
        self::guard_ajax();
        $name = self::post_string('name');
        $link = self::post_string('link');
        if ($name === '' || $link === '') {
            wp_send_json_error(['message' => 'Site name and URL are required.']);
        }
        self::send_ajax_result(GogoGet_Api::create_site([
            'name' => $name,
            'link' => $link,
            'active' => true,
            'consentGiven' => true,
        ]));
    }

    public static function ajax_update_site(): void
    {
        self::guard_ajax();
        $site_id = self::post_int('siteId');
        if ($site_id <= 0) {
            wp_send_json_error(['message' => 'Missing site id.']);
        }
        $request = ['name' => self::post_string('name')];
        if (isset($_POST['active'])) {
            $request['active'] = self::post_bool('active');
        }
        if (isset($_POST['consentGiven'])) {
            $request['consentGiven'] = self::post_bool('consentGiven');
        }
        self::send_ajax_result(GogoGet_Api::update_site($site_id, $request));
    }

    public static function ajax_delete_site(): void
    {
        self::guard_ajax();
        $site_id = self::post_int('siteId');
        if ($site_id <= 0) {
            wp_send_json_error(['message' => 'Missing site id.']);
        }
        self::send_ajax_result(GogoGet_Api::delete_site($site_id));
    }

    public static function ajax_recrawl_check(): void
    {
        self::guard_ajax();
        $site_id = self::post_int('siteId');
        if ($site_id <= 0) {
            wp_send_json_error(['message' => 'Missing site id.']);
        }
        self::send_ajax_result(GogoGet_Api::recrawl_check($site_id));
    }

    public static function ajax_recrawl(): void
    {
        self::guard_ajax();
        $site_id = self::post_int('siteId');
        if ($site_id <= 0) {
            wp_send_json_error(['message' => 'Missing site id.']);
        }
        self::send_ajax_result(GogoGet_Content::push(false));
    }

    public static function ajax_activate_pages(): void
    {
        self::guard_ajax();
        $site_id = self::post_int('siteId');
        $page_ids = self::post_int_list('pageIds');
        if ($site_id <= 0 || $page_ids === []) {
            wp_send_json_error(['message' => 'Missing site id or page ids.']);
        }
        self::send_ajax_result(GogoGet_Api::activate_pages($site_id, $page_ids));
    }

    public static function ajax_deactivate_pages(): void
    {
        self::guard_ajax();
        $site_id = self::post_int('siteId');
        $page_ids = self::post_int_list('pageIds');
        if ($site_id <= 0 || $page_ids === []) {
            wp_send_json_error(['message' => 'Missing site id or page ids.']);
        }
        self::send_ajax_result(GogoGet_Api::deactivate_pages($site_id, $page_ids));
    }

    public static function ajax_update_page(): void
    {
        self::guard_ajax();
        $page_id = self::post_int('pageId');
        if ($page_id <= 0) {
            wp_send_json_error(['message' => 'Missing page id.']);
        }
        $request = [
            'pageTitle' => self::post_string('pageTitle'),
            'aiAbstraction' => self::post_string('aiAbstraction'),
            'boost' => self::post_int('boost'),
            'active' => self::post_bool('active'),
        ];
        self::send_ajax_result(GogoGet_Api::update_page($page_id, $request));
    }

    public static function ajax_update_page_keywords(): void
    {
        self::guard_ajax();
        $page_id = self::post_int('pageId');
        if ($page_id <= 0) {
            wp_send_json_error(['message' => 'Missing page id.']);
        }
        $raw = self::post_string('keywords');
        $keywords = $raw === ''
            ? []
            : array_values(array_filter(array_map('trim', explode(',', $raw)), 'strlen'));
        self::send_ajax_result(GogoGet_Api::update_page_keywords($page_id, $keywords));
    }

    public static function ajax_update_page_category(): void
    {
        self::guard_ajax();
        $page_id = self::post_int('pageId');
        if ($page_id <= 0) {
            wp_send_json_error(['message' => 'Missing page id.']);
        }
        $category_id = self::post_string('categoryId');
        self::send_ajax_result(GogoGet_Api::update_page_category(
            $page_id,
            $category_id === '' ? null : absint($category_id)
        ));
    }

    public static function ajax_upload_page_snapshot(): void
    {
        self::guard_ajax();
        $page_id = self::post_int('pageId');
        if ($page_id <= 0 || empty($_FILES['file']) || !is_array($_FILES['file'])) {
            wp_send_json_error(['message' => 'Missing page id or file.']);
        }
        $file = $_FILES['file'];
        if (!empty($file['error'])) {
            wp_send_json_error(['message' => 'Upload failed.']);
        }
        $tmp = isset($file['tmp_name']) ? (string) $file['tmp_name'] : '';
        $name = isset($file['name']) ? sanitize_file_name((string) $file['name']) : 'upload.bin';
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            wp_send_json_error(['message' => 'Invalid upload.']);
        }
        $checked = wp_check_filetype_and_ext($tmp, $name);
        $mime = isset($checked['type']) ? (string) $checked['type'] : '';
        $allowed = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        if ($mime === '' || !in_array($mime, $allowed, true)) {
            wp_send_json_error(['message' => 'Only JPEG, PNG, GIF, or WebP images are allowed.']);
        }
        self::send_ajax_result(GogoGet_Api::upload_page_snapshot($page_id, [
            'name' => $name !== '' ? $name : 'upload',
            'type' => sanitize_text_field($mime),
            'tmp_name' => $tmp,
        ]));
    }

    public static function ajax_add_external_page(): void
    {
        self::guard_ajax();
        $site_id = self::post_int('siteId');
        $url = self::post_string('url');
        if ($site_id <= 0 || $url === '') {
            wp_send_json_error(['message' => 'Site id and URL are required.']);
        }
        self::send_ajax_result(GogoGet_Api::add_external_page($site_id, $url));
    }

    public static function ajax_list_categories(): void
    {
        self::guard_ajax();
        self::send_ajax_result(GogoGet_Api::list_categories());
    }

    public static function ajax_create_category(): void
    {
        self::guard_ajax();
        $name = self::post_string('name');
        if ($name === '') {
            wp_send_json_error(['message' => 'Category name is required.']);
        }
        $parent_id = self::post_string('parentId');
        self::send_ajax_result(GogoGet_Api::create_category(
            $name,
            $parent_id === '' ? null : absint($parent_id)
        ));
    }

    public static function ajax_update_category(): void
    {
        self::guard_ajax();
        $category_id = self::post_int('categoryId');
        $name = self::post_string('name');
        if ($category_id <= 0 || $name === '') {
            wp_send_json_error(['message' => 'Category id and name are required.']);
        }
        $parent_id = self::post_string('parentId');
        self::send_ajax_result(GogoGet_Api::update_category(
            $category_id,
            $name,
            $parent_id === '' ? null : absint($parent_id)
        ));
    }

    public static function ajax_delete_category(): void
    {
        self::guard_ajax();
        $category_id = self::post_int('categoryId');
        if ($category_id <= 0) {
            wp_send_json_error(['message' => 'Missing category id.']);
        }
        self::send_ajax_result(GogoGet_Api::delete_category($category_id));
    }

    public static function ajax_onboarding_status(): void
    {
        self::guard_ajax();
        $onboarding = self::prepare_onboarding_status(GogoGet_Api::get_onboarding_status());
        self::send_ajax_result($onboarding);
    }

    public static function ajax_onboarding_start(): void
    {
        self::guard_ajax();
        $rescan = self::post_bool('rescan');
        $onboarding = self::prepare_onboarding_status(GogoGet_Api::get_onboarding_status());
        $existing_site_id = isset($onboarding['crawlSiteId']) ? (int) $onboarding['crawlSiteId'] : 0;

        if ($existing_site_id > 0 || !empty($onboarding['existingSiteResolved'])) {
            if ($rescan && $existing_site_id > 0) {
                $pushed = GogoGet_Content::push(false);
                if (isset($pushed['error'])) {
                    self::send_ajax_result($pushed);
                    return;
                }
                self::send_ajax_result(self::prepare_onboarding_status(GogoGet_Api::get_onboarding_status()));
                return;
            }
            self::send_ajax_result($onboarding);
            return;
        }

        $request = [
            'siteUrl' => home_url('/'),
            'siteName' => get_bloginfo('name') ?: 'WordPress Site',
            'createApiKeyIfMissing' => self::post_bool('createApiKeyIfMissing'),
        ];
        $api_key_name = self::post_string('apiKeyName');
        if ($api_key_name !== '') {
            $request['apiKeyName'] = $api_key_name;
        }

        $result = GogoGet_Api::start_onboarding($request);
        if (is_array($result) && isset($result['error']) && self::is_site_limit_error((string) $result['error'])) {
            $resolved = self::prepare_onboarding_status(GogoGet_Api::get_onboarding_status());
            if (!empty($resolved['existingSiteResolved'])) {
                if ($rescan && !empty($resolved['crawlSiteId'])) {
                    $pushed = GogoGet_Content::push(false);
                    if (!isset($pushed['error'])) {
                        $resolved = self::prepare_onboarding_status(GogoGet_Api::get_onboarding_status());
                    }
                }
                self::send_ajax_result($resolved);
                return;
            }
        }

        if (is_array($result) && !isset($result['error'])) {
            $pushed = GogoGet_Content::push(true);
            if (isset($pushed['error'])) {
                self::send_ajax_result($pushed);
                return;
            }
            $result = self::prepare_onboarding_status(GogoGet_Api::get_onboarding_status());
        }
        self::send_ajax_result($result);
    }

    public static function ajax_save_search_config(): void
    {
        self::guard_ajax();
        $mode = self::post_string('installMode', GogoGet_Options::MODE_FLOATING);
        $defer = self::post_bool('deferInContent') && $mode === GogoGet_Options::MODE_IN_CONTENT;
        $delivery_mode = $defer ? GogoGet_Options::MODE_FLOATING : $mode;
        $floating_active = $defer
            ? GogoGet_Options::is_raw_floating_enabled()
            : $mode === GogoGet_Options::MODE_FLOATING;
        $request = [
            'siteUrl' => home_url('/'),
            'siteName' => get_bloginfo('name') ?: 'WordPress Site',
            'apiKeyName' => self::post_string('apiKeyName', get_bloginfo('name') ?: 'Site Search'),
            'themeColor' => GogoGet_Options::normalize_theme_color(self::post_string('themeColor', GogoGet_Options::get_theme_color())),
            'searchLabel' => self::post_string('searchLabel', GogoGet_Options::get_search_label()),
            'aiSearchMode' => GogoGet_Options::normalize_ai_search_mode(
                self::post_string('aiSearchMode', GogoGet_Options::get_ai_search_mode())
            ),
            'installMode' => $delivery_mode,
            'floatingEmbedActive' => $floating_active,
        ];
        $request = array_merge($request, self::platform_setup_preferences($delivery_mode));
        $request['installMode'] = $delivery_mode;
        $request['floatingEmbedActive'] = $floating_active;
        $placement = [
            'displayMode' => self::post_string('displayMode', 'TAB'),
            'horizontalAlign' => self::post_string('horizontalAlign', 'RIGHT'),
            'verticalAlign' => self::post_string('verticalAlign', 'TOP'),
        ];
        $request['placement'] = $placement;
        $result = GogoGet_Api::save_search_config($request);
        if (!isset($result['error'])) {
            if ($defer) {
                GogoGet_Options::apply_install_mode(GogoGet_Options::MODE_IN_CONTENT, true);
            } elseif (in_array($mode, [GogoGet_Options::MODE_FLOATING, GogoGet_Options::MODE_IN_CONTENT], true)) {
                GogoGet_Options::apply_install_mode($mode);
            }
            GogoGet_Options::set_theme_color($request['themeColor']);
            GogoGet_Options::set_search_label($request['searchLabel']);
            GogoGet_Options::set_ai_search_mode($request['aiSearchMode']);
            if (!empty($result['apiKey']) && preg_match('/^[a-zA-Z0-9]{32}$/', (string) $result['apiKey'])) {
                GogoGet_Options::set_api_key((string) $result['apiKey']);
            }
        }
        self::send_ajax_result($result);
    }

    public static function ajax_update_setup_preferences(): void
    {
        self::guard_ajax();
        $mode = self::post_string('installMode', GogoGet_Options::MODE_FLOATING);
        $request = array_merge(
            [
                'siteUrl' => home_url('/'),
                'installMode' => $mode,
            ],
            self::platform_setup_preferences($mode)
        );
        if (isset($_POST['floatingEmbedActive'])) {
            $request['floatingEmbedActive'] = self::post_bool('floatingEmbedActive');
            if (!$request['floatingEmbedActive']) {
                $request['installMode'] = GogoGet_Options::MODE_IN_CONTENT;
                $mode = GogoGet_Options::MODE_IN_CONTENT;
            } else {
                $request['installMode'] = GogoGet_Options::MODE_FLOATING;
                $mode = GogoGet_Options::MODE_FLOATING;
            }
        }
        $result = GogoGet_Api::update_setup_preferences($request);
        if (!isset($result['error'])) {
            if (in_array($mode, [GogoGet_Options::MODE_FLOATING, GogoGet_Options::MODE_IN_CONTENT], true)) {
                GogoGet_Options::apply_install_mode($mode);
            }
            if (!empty($result['apiKey']) && preg_match('/^[a-zA-Z0-9]{32}$/', (string) $result['apiKey'])) {
                GogoGet_Options::set_api_key((string) $result['apiKey']);
            }
        }
        self::send_ajax_result($result);
    }

    public static function register_menus(): void
    {
        add_menu_page(
            GogoGet_Env::listing_name(),
            GogoGet_Env::listing_name(),
            'manage_options',
            'gogoget-hub',
            [self::class, 'render_hub'],
            'dashicons-search',
            58
        );

        add_submenu_page('gogoget-hub', 'Home', 'Home', 'manage_options', 'gogoget-hub', [self::class, 'render_hub']);
        add_submenu_page('gogoget-hub', 'Appearance', 'Appearance', 'manage_options', 'gogoget-setup', [self::class, 'render_setup']);
        add_submenu_page('gogoget-hub', 'Site Pages', 'Site Pages', 'manage_options', 'gogoget-sites', [self::class, 'render_sites']);
        add_submenu_page('gogoget-hub', 'Search Metrics', 'Search Metrics', 'manage_options', 'gogoget-metrics', [self::class, 'render_metrics']);
        // Kept so old links open Site Pages with the category section. Hidden from the menu.
        add_submenu_page('gogoget-hub', 'Categories', 'Categories', 'manage_options', 'gogoget-categories', [self::class, 'render_categories']);
        remove_submenu_page('gogoget-hub', 'gogoget-categories');
    }

    public static function enqueue_assets(string $hook): void
    {
        if (strpos($hook, 'gogoget') === false) {
            return;
        }

        $css_path = GOGOGET_PLUGIN_DIR . 'assets/admin.css';
        $js_path = GOGOGET_PLUGIN_DIR . 'assets/admin.js';
        $css_ver = is_readable($css_path) ? (string) filemtime($css_path) : GOGOGET_PLUGIN_VERSION;
        $js_ver = is_readable($js_path) ? (string) filemtime($js_path) : GOGOGET_PLUGIN_VERSION;
        wp_enqueue_style(
            'gogoget-admin',
            GOGOGET_PLUGIN_URL . 'assets/admin.css',
            [],
            $css_ver
        );
        wp_enqueue_script(
            'gogoget-admin',
            GOGOGET_PLUGIN_URL . 'assets/admin.js',
            ['jquery'],
            $js_ver,
            true
        );

        $pitch_path = GOGOGET_PLUGIN_DIR . 'assets/pitch.js';
        if (is_readable($pitch_path)) {
            wp_enqueue_script(
                'gogoget-pitch',
                GOGOGET_PLUGIN_URL . 'assets/pitch.js',
                [],
                (string) filemtime($pitch_path),
                true
            );
        }

        wp_localize_script('gogoget-admin', 'gogogetAdmin', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('gogoget_admin'),
            'siteUrl' => home_url('/'),
            'siteName' => get_bloginfo('name') ?: 'WordPress Site',
            'brandName' => GogoGet_Env::brand_name(),
            'portalSitesUrl' => GogoGet_Env::portal_origin() . '/search-setup/site-pages',
            'portalSupportUrl' => GogoGet_Env::portal_origin() . '/support',
            'hubUrl' => admin_url('admin.php?page=gogoget-hub'),
        ]);
    }

    public static function reconcile_install_mode(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }
        GogoGet_Options::reconcile_install_mode();
    }

    /**
     * @return array<string,mixed>
     */
    private static function platform_setup_preferences(string $mode): array
    {
        return [
            'siteUrl' => home_url('/'),
            'installMode' => $mode,
            'floatingEmbedActive' => $mode === GogoGet_Options::MODE_FLOATING,
        ];
    }

    public static function register_settings(): void
    {
        register_setting('gogoget_settings', GogoGet_Options::OPT_API_KEY, [
            'type' => 'string',
            'sanitize_callback' => [self::class, 'sanitize_api_key'],
            'default' => '',
        ]);
    }

    public static function sanitize_api_key($input): string
    {
        $sanitized = sanitize_text_field((string) $input);
        if ($sanitized === '') {
            return '';
        }
        if (!preg_match('/^[a-zA-Z0-9]{32}$/', $sanitized)) {
            add_settings_error(
                GogoGet_Options::OPT_API_KEY,
                'invalid_api_key',
                'The API Key must be exactly 32 characters (letters and digits only).',
                'error'
            );
            return GogoGet_Options::get_api_key();
        }
        return $sanitized;
    }

    public static function handle_posts(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        if (isset($_POST['gogoget_disconnect']) && check_admin_referer('gogoget_disconnect_action', 'gogoget_disconnect_nonce')) {
            GogoGet_Api::disconnect_remote();
            GogoGet_Options::disconnect();
            wp_safe_redirect(admin_url('admin.php?page=gogoget-hub&disconnected=1'));
            exit;
        }
    }

    /**
     * Header (wordmark, TEST badge, Help), section tabs and the notice stack.
     *
     * @param string      $screen     Screen name for the visually hidden page title.
     * @param string|null $active_tab home|appearance|content|insights. Null hides the tab bar.
     */
    private static function render_shell_start(string $screen, ?string $active_tab = null): void
    {
        $badge = GogoGet_Env::env_badge();
        $portal = GogoGet_Env::portal_origin();
        $page_title = GogoGet_Env::listing_name() . ($screen !== '' ? ': ' . $screen : '');
        $tabs = [
            'home' => ['Home', admin_url('admin.php?page=gogoget-hub'), 'dashicons-admin-home'],
            'appearance' => ['Appearance', admin_url('admin.php?page=gogoget-setup'), 'dashicons-art'],
            'content' => ['Site Pages', admin_url('admin.php?page=gogoget-sites'), 'dashicons-admin-page'],
            'insights' => ['Search Metrics', admin_url('admin.php?page=gogoget-metrics'), 'dashicons-chart-bar'],
        ];
        ?>
        <div class="wrap gogoget-admin">
            <h1 class="screen-reader-text"><?php echo esc_html($page_title); ?></h1>
            <div class="gogoget-header">
                <img src="<?php echo esc_url(GogoGet_Env::logo_url()); ?>" class="gogoget-wordmark" width="151" height="40" alt="<?php echo esc_attr(GogoGet_Env::brand_name()); ?>" />
                <div class="gogoget-header-actions">
                    <?php if ($badge !== '') : ?>
                        <span class="gogoget-env-badge" title="This site is connected to the test environment"><?php echo esc_html($badge); ?></span>
                    <?php endif; ?>
                    <?php if (GogoGet_Options::is_connected()) : ?>
                        <a class="gogoget-header-link" href="<?php echo esc_url($portal . '/account/billing'); ?>" target="_blank" rel="noopener noreferrer">Plan &amp; billing</a>
                    <?php endif; ?>
                    <a class="gogoget-header-link" href="<?php echo esc_url($portal . '/support'); ?>" target="_blank" rel="noopener noreferrer">
                        <span class="dashicons dashicons-editor-help" aria-hidden="true"></span> Help
                    </a>
                </div>
            </div>
            <?php if ($active_tab !== null) : ?>
                <nav class="gogoget-tabs" aria-label="<?php echo esc_attr(GogoGet_Env::brand_name()); ?> sections">
                    <?php foreach ($tabs as $id => $tab) : ?>
                        <a class="gogoget-tab<?php echo $id === $active_tab ? ' is-active' : ''; ?>" href="<?php echo esc_url($tab[1]); ?>"<?php echo $id === $active_tab ? ' aria-current="page"' : ''; ?>>
                            <span class="dashicons <?php echo esc_attr($tab[2]); ?>" aria-hidden="true"></span>
                            <?php echo esc_html($tab[0]); ?>
                        </a>
                    <?php endforeach; ?>
                </nav>
            <?php endif; ?>
            <hr class="wp-header-end" />
            <div class="gogoget-notices" id="gogoget-notices" aria-live="polite"></div>
            <?php if (isset($_GET['gogo_connect_error']) && sanitize_key(wp_unslash((string) $_GET['gogo_connect_error'])) === 'state') : ?>
                <div class="notice notice-error"><p><?php echo esc_html('Connect could not be verified. Open Connect from this admin again and finish sign-in without bookmarking the return link.'); ?></p></div>
            <?php endif; ?>
            <div class="gogoget-body">
        <?php
    }

    /**
     * Opens the admin shell. Returns false when connect, pitch, or first-run setup
     * already filled the page.
     */
    private static function begin_screen(string $view): bool
    {
        if (!GogoGet_Options::is_connected()) {
            self::render_shell_start('Connect');
            if (isset($_GET['disconnected'])) {
                self::render_helper('attention', 'This site is disconnected', 'Search is off on this site. Connect again to turn it back on.');
            }
            if (GogoGet_Env::is_test()) {
                GogoGet_Pitch::render(false);
            } else {
                self::render_connect_card();
            }
            self::render_shell_end();
            return false;
        }

        $status = GogoGet_Api::get_connection_status();
        $has_plan = empty($status['error']) && !empty($status['subscriptionTier']);
        if (GogoGet_Env::is_test() && !$has_plan && empty($status['error'])) {
            self::render_shell_start('Choose a plan');
            GogoGet_Pitch::render(true);
            self::render_shell_end();
            return false;
        }

        $onboarding = self::prepare_onboarding_status(GogoGet_Api::get_onboarding_status());
        if (!self::is_setup_complete($onboarding)) {
            self::render_shell_start('Set up search');
            self::render_setup_screen(is_array($status) ? $status : [], $onboarding);
            self::render_shell_end();
            return false;
        }

        $tab = $view === 'categories' ? 'content' : $view;
        $screens = [
            'home' => 'Home',
            'appearance' => 'Appearance',
            'content' => 'Site Pages',
            'insights' => 'Search Metrics',
        ];
        self::render_shell_start($screens[$tab] ?? '', $tab);
        return true;
    }

    /**
     * Closes the shell. The confirmation modal lives here so every screen can use it.
     */
    private static function render_shell_end(): void
    {
        ?>
            </div>
            <div class="gogoget-modal-backdrop" id="gogoget-modal-confirm" style="display:none;">
                <div class="gogoget-modal gogoget-modal-small" role="dialog" aria-modal="true" aria-labelledby="gogoget-confirm-title">
                    <div class="gogoget-modal-header">
                        <h3 id="gogoget-confirm-title">Are you sure?</h3>
                        <button type="button" class="gogoget-modal-close" data-close-modal="gogoget-modal-confirm" aria-label="Close">&times;</button>
                    </div>
                    <div class="gogoget-modal-body">
                        <p id="gogoget-confirm-body"></p>
                    </div>
                    <div class="gogoget-modal-footer">
                        <button type="button" class="button" data-close-modal="gogoget-modal-confirm">Cancel</button>
                        <button type="button" class="button button-primary" id="gogoget-confirm-ok">Confirm</button>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Tinted message box: one bold line and an optional sentence.
     *
     * @param string $tone working|ready|attention|error
     */
    private static function render_helper(string $tone, string $title, string $text = ''): void
    {
        echo '<div class="gogoget-helper is-' . esc_attr($tone) . '">';
        echo '<strong>' . esc_html($title) . '</strong>';
        if ($text !== '') {
            echo '<p>' . esc_html($text) . '</p>';
        }
        echo '</div>';
    }

    private static function render_connect_card(): void
    {
        $login = GogoGet_Connect::build_connect_url('login');
        $signup = GogoGet_Connect::build_connect_url('signup');
        $google = GogoGet_Connect::build_connect_url('login', 'google-oauth2');
        $brand = GogoGet_Env::brand_name();
        ?>
        <div class="gogoget-card gogoget-connect">
            <h2>Connect your <?php echo esc_html($brand); ?> account</h2>
            <p>Sign in with your <?php echo esc_html($brand); ?> account. After you connect, you will return here with your organization linked.</p>
            <p class="gogoget-connect-site"><span class="dashicons dashicons-admin-site-alt3" aria-hidden="true"></span> <code><?php echo esc_html(home_url('/')); ?></code></p>
            <div class="gogoget-actions">
                <a class="button button-primary button-hero" href="<?php echo esc_url($login); ?>">Sign in</a>
                <a class="button button-hero" href="<?php echo esc_url($signup); ?>">Create account</a>
                <a class="button button-hero" href="<?php echo esc_url($google); ?>">Continue with Google</a>
            </div>
            <p class="gogoget-muted">Plans and billing are managed in the <?php echo esc_html($brand); ?> portal (Stripe), not wordpress.org.</p>
        </div>
        <?php
    }

    public static function render_hub(): void
    {
        if (!self::begin_screen('home')) {
            return;
        }
        self::render_home_dashboard();
        self::render_shell_end();
    }

    /**
     * First-run setup: scan status, style, color, and preview on one screen.
     *
     * @param array<string,mixed> $status
     * @param array<string,mixed> $onboarding
     */
    private static function render_setup_screen(array $status, array $onboarding): void
    {
        $has_plan = empty($status['error']) && !empty($status['subscriptionTier']);
        $pending = GogoGet_Options::is_incontent_pending();
        $phase = isset($onboarding['setupPhase']) ? (string) $onboarding['setupPhase'] : '';
        $crawl_status = isset($onboarding['crawlStatus']) ? (string) $onboarding['crawlStatus'] : '';
        $shown = $pending ? GogoGet_Options::MODE_IN_CONTENT : GogoGet_Options::MODE_FLOATING;
        $ai = GogoGet_Options::get_ai_search_mode();
        if (GogoGet_Options::get_api_key() === '' && $ai === 'keyword') {
            $ai = 'auto';
        }
        $theme = GogoGet_Options::get_theme_color();
        $label = GogoGet_Options::get_search_label();
        delete_option(GogoGet_Options::OPT_FRESH_CONNECT);
        ?>
        <div class="gogoget-card gogoget-setup-app" id="gogoget-setup-root"
             data-phase="<?php echo esc_attr($phase); ?>"
             data-crawl-status="<?php echo esc_attr($crawl_status); ?>"
             data-has-plan="<?php echo $has_plan ? '1' : '0'; ?>"
             data-pending="<?php echo $pending ? '1' : '0'; ?>">
            <div class="gogoget-card-head">
                <h2>Set up search</h2>
                <p class="gogoget-muted">Pick how search looks. You can turn it on as soon as your site is ready.</p>
            </div>

            <?php if (!empty($status['error'])) : ?>
                <?php self::render_helper('attention', (string) $status['error']); ?>
            <?php elseif (!$has_plan) : ?>
                <div class="gogoget-helper is-attention gogoget-plan-notice">
                    <strong>Choose a plan to scan this site</strong>
                    <p>Billing stays in the <?php echo esc_html(GogoGet_Env::brand_name()); ?> portal.</p>
                    <div class="gogoget-actions">
                        <a class="button button-primary" href="<?php echo esc_url(GogoGet_Env::portal_origin() . '/registration/subscription'); ?>" target="_blank" rel="noopener noreferrer">Choose a plan</a>
                        <a class="button" href="<?php echo esc_url(GogoGet_Env::portal_origin() . '/account/billing'); ?>" target="_blank" rel="noopener noreferrer">Open billing</a>
                    </div>
                </div>
            <?php endif; ?>

            <div id="gogoget-setup-loading" class="gogoget-loading" style="display:none;">
                <span class="spinner is-active"></span> <span id="gogoget-setup-loading-text">Working…</span>
            </div>

            <div id="gogoget-crawl-status">
                <?php self::render_scan_strip($onboarding); ?>
            </div>

            <div class="gogoget-settings-layout" id="gogoget-setup-settings" style="--preview-accent:#<?php echo esc_attr($theme); ?>;<?php echo $pending ? 'display:none;' : ''; ?>">
                <div class="gogoget-settings-fields">
                    <?php self::render_search_fields('setup', $shown, $theme, $label, $ai); ?>
                    <div class="gogoget-savebar">
                        <p class="gogoget-savebar-status" id="gogoget-turn-on-note">You can turn search on when the scan is ready.</p>
                        <div class="gogoget-savebar-actions">
                            <button type="button" class="button button-primary" id="gogoget-turn-on" disabled>Turn on search</button>
                        </div>
                    </div>
                </div>
                <?php self::render_search_preview('setup', $shown, $label, $ai); ?>
            </div>

            <div id="gogoget-incontent-panel" class="gogoget-helper is-attention" <?php echo $pending ? '' : 'style="display:none;"'; ?>>
                <strong>Add search to a page</strong>
                <p>Add the <?php echo esc_html(GogoGet_Env::brand_name()); ?> Search block or shortcode on a page, then confirm. The floating button is not turned on yet.</p>
                <?php self::render_incontent_steps(); ?>
                <div class="gogoget-actions">
                    <button type="button" class="button button-primary" id="gogoget-confirm-placed">I've placed search</button>
                    <a class="button" href="<?php echo esc_url(admin_url('edit.php?post_type=page')); ?>">Edit a page</a>
                </div>
            </div>

            <div id="gogoget-setup-done" class="gogoget-done" style="display:none;">
                <span class="gogoget-done-icon dashicons dashicons-yes-alt" aria-hidden="true"></span>
                <h2>Search is live</h2>
                <p>Try a search on your site, then come back here to see what visitors look for.</p>
                <div class="gogoget-actions">
                    <a class="button button-primary" href="<?php echo esc_url(home_url('/')); ?>" target="_blank" rel="noopener noreferrer">View your site</a>
                    <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=gogoget-hub')); ?>">Go to Home</a>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Search settings as grey panels: where it appears, color, search box text, answer mode.
     *
     * @param string $prefix setup|appearance
     */
    private static function render_search_fields(string $prefix, string $mode, string $theme, string $label, string $ai): void
    {
        $radio = 'gogoget_' . $prefix . '_install_mode';
        $styles = [
            GogoGet_Options::MODE_FLOATING => [
                'floating',
                'Floating search button',
                'A search button on the edge of every page. We add it for you.',
            ],
            GogoGet_Options::MODE_IN_CONTENT => [
                'inline',
                'In-content search',
                'A search bar or icon you place with a block or a shortcode. Takes a few extra steps.',
            ],
        ];
        $choices = [
            'auto' => ['Smart', 'Recommended', 'Short lookups like “shoes” show matching pages. Questions get a short AI answer from your pages.'],
            'ai' => ['Always AI', '', 'Every search gets a short AI answer first, with matching pages below.'],
            'keyword' => ['Keyword', '', 'Matching pages only, with no AI answer.'],
        ];
        $id = 'gogoget-' . $prefix;
        ?>
        <div class="gogoget-section" role="radiogroup" aria-labelledby="<?php echo esc_attr($id); ?>-style-title">
            <h3 class="gogoget-section-title" id="<?php echo esc_attr($id); ?>-style-title">Where search appears</h3>
            <div class="gogoget-style-row">
                <?php foreach ($styles as $value => $style) : ?>
                    <label class="gogoget-style-card">
                        <input type="radio" name="<?php echo esc_attr($radio); ?>" value="<?php echo esc_attr($value); ?>" <?php checked($mode, $value); ?> />
                        <span class="gogoget-style-face">
                            <span class="gogoget-style-sample gogoget-style-sample-<?php echo esc_attr($style[0]); ?>" aria-hidden="true">
                                <?php if ($style[0] === 'floating') : ?>
                                    <span class="gogoget-style-sample-tab"><span class="dashicons dashicons-search"></span></span>
                                <?php else : ?>
                                    <span class="gogoget-style-sample-bar">Search</span>
                                <?php endif; ?>
                            </span>
                            <span class="gogoget-style-head">
                                <span class="gogoget-style-title"><?php echo esc_html($style[1]); ?></span>
                                <span class="gogoget-style-check dashicons dashicons-yes-alt" aria-hidden="true"></span>
                            </span>
                            <span class="gogoget-style-desc"><?php echo esc_html($style[2]); ?></span>
                        </span>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="gogoget-section">
            <h3 class="gogoget-section-title"><label for="<?php echo esc_attr($id); ?>-theme">Color</label></h3>
            <p class="gogoget-section-hint">Used for the search button and highlights in results.</p>
            <div class="gogoget-color-field">
                <input type="color" id="<?php echo esc_attr($id); ?>-theme-picker" value="#<?php echo esc_attr($theme); ?>" aria-label="Pick a color" />
                <span class="gogoget-color-hash" aria-hidden="true">#</span>
                <input type="text" id="<?php echo esc_attr($id); ?>-theme" maxlength="6" spellcheck="false" autocomplete="off" value="<?php echo esc_attr($theme); ?>" />
            </div>
        </div>

        <div class="gogoget-section">
            <h3 class="gogoget-section-title"><label for="<?php echo esc_attr($id); ?>-label">Search box text</label></h3>
            <input type="text" id="<?php echo esc_attr($id); ?>-label" class="regular-text" value="<?php echo esc_attr($label); ?>" />
            <p class="gogoget-section-hint">Shown in grey before visitors type, for example “Search products and pages”.</p>
        </div>

        <div class="gogoget-section" role="radiogroup" aria-labelledby="<?php echo esc_attr($id); ?>-ai-title">
            <h3 class="gogoget-section-title" id="<?php echo esc_attr($id); ?>-ai-title">How search answers</h3>
            <div class="gogoget-choice-list">
                <?php foreach ($choices as $choice_id => $choice) : ?>
                    <label class="gogoget-choice">
                        <input type="radio" name="gogoget_<?php echo esc_attr($prefix); ?>_ai" value="<?php echo esc_attr($choice_id); ?>" <?php checked($ai, $choice_id); ?> />
                        <span class="gogoget-choice-face">
                            <span class="gogoget-choice-dot" aria-hidden="true"></span>
                            <span class="gogoget-choice-copy">
                                <span class="gogoget-choice-title">
                                    <?php echo esc_html($choice[0]); ?>
                                    <?php if ($choice[1] !== '') : ?>
                                        <span class="gogoget-badge"><?php echo esc_html($choice[1]); ?></span>
                                    <?php endif; ?>
                                </span>
                                <span class="gogoget-choice-desc"><?php echo esc_html($choice[2]); ?></span>
                            </span>
                        </span>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
    }

    /**
     * Sketch of the merchant's page with the floating button or the in-content bar.
     * The accent comes from --preview-accent on the surrounding settings layout.
     *
     * @param string $prefix setup|appearance
     */
    private static function render_search_preview(string $prefix, string $mode, string $label, string $ai): void
    {
        $host = wp_parse_url(home_url('/'), PHP_URL_HOST);
        $site_name = get_bloginfo('name') ?: 'Your site';
        $floating = $mode !== GogoGet_Options::MODE_IN_CONTENT;
        $text = $label !== '' ? $label : 'Search';
        ?>
        <div class="gogoget-preview-sticky" id="gogoget-<?php echo esc_attr($prefix); ?>-preview" aria-hidden="true">
            <p class="gogoget-preview-kicker">Preview</p>
            <div class="gogoget-preview-browser">
                <div class="gogoget-preview-chrome">
                    <span class="gogoget-preview-lights"><i></i><i></i><i></i></span>
                    <span class="gogoget-preview-url"><?php echo esc_html(is_string($host) && $host !== '' ? $host : 'yoursite.com'); ?></span>
                </div>
                <div class="gogoget-preview-page">
                    <div class="gogoget-preview-nav">
                        <strong><?php echo esc_html($site_name); ?></strong>
                        <span>Home</span><span>Shop</span><span>About</span>
                    </div>
                    <div class="gogoget-preview-inline" <?php echo $floating ? 'style="display:none;"' : ''; ?>>
                        <span class="gogoget-preview-input gogoget-preview-label"><?php echo esc_html($text); ?></span>
                        <span class="gogoget-preview-ask" <?php echo $ai === 'ai' ? '' : 'style="display:none;"'; ?>>Ask</span>
                    </div>
                    <div class="gogoget-preview-skeleton">
                        <div class="gogoget-preview-lines"><i></i><i></i><i></i><i></i><i></i></div>
                        <div class="gogoget-preview-image"></div>
                    </div>
                    <div class="gogoget-preview-floating" <?php echo $floating ? '' : 'style="display:none;"'; ?>>
                        <div class="gogoget-preview-window">
                            <span class="gogoget-preview-input gogoget-preview-label"><?php echo esc_html($text); ?></span>
                            <div class="gogoget-preview-result"><i></i><span><i></i><i></i></span></div>
                            <div class="gogoget-preview-result"><i></i><span><i></i><i></i></span></div>
                        </div>
                        <span class="gogoget-preview-tab"><span class="dashicons dashicons-search"></span></span>
                    </div>
                </div>
            </div>
            <p class="gogoget-preview-note">A sketch of where search sits. Your site keeps its own design.</p>
        </div>
        <?php
    }

    private static function render_incontent_steps(): void
    {
        $shortcode = '[gogo_search type="bar"]';
        ?>
        <ol class="gogoget-steps">
            <li><strong>Open a page</strong> in WordPress and click <strong>+</strong>.</li>
            <li>
                Search for <strong><?php echo esc_html(GogoGet_Env::brand_name()); ?> Search</strong> and insert the bar or icon. Or paste this shortcode:
                <span class="gogoget-shortcode">
                    <code><?php echo esc_html($shortcode); ?></code>
                    <button type="button" class="button button-small gogoget-copy-shortcode" data-copy="<?php echo esc_attr($shortcode); ?>">Copy</button>
                </span>
            </li>
            <li><strong>Update</strong> the page. For a header, add the same block to your header template or widget area, then save.</li>
        </ol>
        <p class="gogoget-muted">The floating search button stays on until you confirm, when it was already live.</p>
        <?php
    }

    public static function render_sites(): void
    {
        self::render_content_screen(false);
    }

    public static function render_categories(): void
    {
        self::render_content_screen(true);
    }

    private static function render_content_screen(bool $open_categories): void
    {
        if (!self::begin_screen($open_categories ? 'categories' : 'content')) {
            return;
        }
        $onboarding = GogoGet_Api::get_onboarding_status();
        $setup_incomplete = !self::is_setup_complete($onboarding);
        ?>
        <div class="gogoget-card gogoget-sites-app" id="gogoget-sites-root"
             data-site-url="<?php echo esc_attr(home_url('/')); ?>"
             data-setup-incomplete="<?php echo $setup_incomplete ? '1' : '0'; ?>">
            <div class="gogoget-toolbar">
                <div class="gogoget-card-head">
                    <h2>Site Pages</h2>
                    <p class="gogoget-muted">Choose which pages are in search, set which come first, and scan again after you change your site.</p>
                </div>
                <div class="gogoget-toolbar-actions">
                    <span class="gogoget-quota" id="gogoget-quota"></span>
                    <button type="button" class="button" id="gogoget-sites-refresh">
                        <span class="dashicons dashicons-update" aria-hidden="true"></span> Refresh
                    </button>
                    <a class="button" href="#gogoget-categories-section" id="gogoget-open-categories">
                        <span class="dashicons dashicons-category" aria-hidden="true"></span> Categories
                    </a>
                </div>
            </div>

            <div id="gogoget-sites-loading" class="gogoget-loading">
                <span class="spinner is-active"></span> Loading pages…
            </div>
            <div id="gogoget-sites-error" class="gogoget-helper is-error" role="alert" style="display:none;"><p></p></div>

            <div id="gogoget-current-site"></div>
            <div id="gogoget-other-sites"></div>
        </div>

        <details class="gogoget-card gogoget-categories-section" id="gogoget-categories-section" <?php echo $open_categories ? 'open' : ''; ?>>
            <summary>
                <span class="gogoget-summary-title">Organize with categories</span>
                <span class="gogoget-summary-hint">Let visitors filter results by topic</span>
            </summary>
            <div class="gogoget-categories-app" id="gogoget-categories-root">
                <div class="gogoget-toolbar">
                    <p class="gogoget-muted">Categories let visitors filter results. You can nest them three levels deep.</p>
                    <div class="gogoget-toolbar-actions">
                        <input type="search" id="gogoget-category-filter" placeholder="Search categories" aria-label="Search categories" />
                        <button type="button" class="button button-primary" id="gogoget-add-category-btn">
                            <span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span> Add category
                        </button>
                    </div>
                </div>
                <div id="gogoget-categories-loading" class="gogoget-loading">
                    <span class="spinner is-active"></span> Loading categories…
                </div>
                <div id="gogoget-categories-error" class="gogoget-helper is-error" role="alert" style="display:none;"><p></p></div>
                <div id="gogoget-category-tree"></div>
            </div>
        </details>

        <div class="gogoget-modal-backdrop" id="gogoget-modal-page-edit" style="display:none;">
            <div class="gogoget-modal" role="dialog" aria-modal="true" aria-labelledby="gogoget-page-edit-heading">
                <div class="gogoget-modal-header">
                    <h3 id="gogoget-page-edit-heading">Edit page</h3>
                    <button type="button" class="gogoget-modal-close" data-close-modal="gogoget-modal-page-edit" aria-label="Close">&times;</button>
                </div>
                <div class="gogoget-modal-body">
                    <div class="gogoget-modal-error gogoget-helper is-error" role="alert" style="display:none;"><p></p></div>
                    <p class="gogoget-muted gogoget-page-edit-url" id="gogoget-page-edit-url"></p>
                    <div class="gogoget-form-row">
                        <label>Preview</label>
                        <div class="gogoget-preview-row">
                            <img id="gogoget-page-edit-preview" class="gogoget-preview-img" src="" alt="Page preview" style="display:none;" />
                            <div class="gogoget-preview-empty" id="gogoget-page-edit-preview-empty">None</div>
                            <div>
                                <input type="file" id="gogoget-page-edit-snapshot" accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp" style="display:none;" />
                                <button type="button" class="button button-small" id="gogoget-page-edit-upload-btn">Upload preview</button>
                            </div>
                        </div>
                    </div>
                    <div class="gogoget-form-row">
                        <label for="gogoget-page-edit-title">Title</label>
                        <input type="text" id="gogoget-page-edit-title" class="regular-text" />
                    </div>
                    <div class="gogoget-form-row">
                        <label for="gogoget-page-edit-description">Description shown in results</label>
                        <textarea id="gogoget-page-edit-description" rows="4" class="large-text"></textarea>
                    </div>
                    <div class="gogoget-form-row">
                        <label for="gogoget-page-edit-keywords">Also find this page when people search for…</label>
                        <input type="text" id="gogoget-page-edit-keywords" class="large-text" />
                        <p class="description">Separate words with commas.</p>
                    </div>
                    <div class="gogoget-form-row">
                        <label for="gogoget-page-edit-category">Category</label>
                        <select id="gogoget-page-edit-category"></select>
                    </div>
                    <div class="gogoget-form-row">
                        <label for="gogoget-page-edit-boost">Priority</label>
                        <select id="gogoget-page-edit-boost">
                            <option value="0">No boost</option>
                            <option value="1">1 · Low</option>
                            <option value="2">2 · Medium</option>
                            <option value="3">3 · High</option>
                            <option value="4">4 · Higher</option>
                            <option value="5">5 · Highest</option>
                        </select>
                        <p class="description">Priority decides which page comes first when several pages match. It will not make a page show up for a word it does not contain — add that word above.</p>
                    </div>
                    <div class="gogoget-form-row gogoget-form-row-inline">
                        <label><input type="checkbox" id="gogoget-page-edit-active" /> Show in search</label>
                    </div>
                </div>
                <div class="gogoget-modal-footer">
                    <button type="button" class="button" data-close-modal="gogoget-modal-page-edit">Cancel</button>
                    <button type="button" class="button button-primary" id="gogoget-page-edit-save">Save</button>
                </div>
            </div>
        </div>

        <div class="gogoget-modal-backdrop" id="gogoget-modal-edit-site" style="display:none;">
            <div class="gogoget-modal gogoget-modal-small" role="dialog" aria-modal="true" aria-labelledby="gogoget-edit-site-heading">
                <div class="gogoget-modal-header">
                    <h3 id="gogoget-edit-site-heading">Edit site</h3>
                    <button type="button" class="gogoget-modal-close" data-close-modal="gogoget-modal-edit-site" aria-label="Close">&times;</button>
                </div>
                <div class="gogoget-modal-body">
                    <div class="gogoget-modal-error gogoget-helper is-error" role="alert" style="display:none;"><p></p></div>
                    <div class="gogoget-form-row">
                        <label for="gogoget-edit-site-name">Site name</label>
                        <input type="text" id="gogoget-edit-site-name" class="regular-text" />
                    </div>
                </div>
                <div class="gogoget-modal-footer">
                    <button type="button" class="button" data-close-modal="gogoget-modal-edit-site">Cancel</button>
                    <button type="button" class="button button-primary" id="gogoget-edit-site-save">Save</button>
                </div>
            </div>
        </div>

        <div class="gogoget-modal-backdrop" id="gogoget-modal-external-page" style="display:none;">
            <div class="gogoget-modal gogoget-modal-small" role="dialog" aria-modal="true" aria-labelledby="gogoget-external-page-heading">
                <div class="gogoget-modal-header">
                    <h3 id="gogoget-external-page-heading">Add external page</h3>
                    <button type="button" class="gogoget-modal-close" data-close-modal="gogoget-modal-external-page" aria-label="Close">&times;</button>
                </div>
                <div class="gogoget-modal-body">
                    <div class="gogoget-modal-error gogoget-helper is-error" role="alert" style="display:none;"><p></p></div>
                    <div class="gogoget-form-row">
                        <label for="gogoget-external-page-url">Page URL</label>
                        <input type="url" id="gogoget-external-page-url" class="large-text" placeholder="https://www.example.com/page" />
                        <p class="description">A page on another site that should show up in your search results.</p>
                    </div>
                </div>
                <div class="gogoget-modal-footer">
                    <button type="button" class="button" data-close-modal="gogoget-modal-external-page">Cancel</button>
                    <button type="button" class="button button-primary" id="gogoget-external-page-save">Add page</button>
                </div>
            </div>
        </div>

        <div class="gogoget-modal-backdrop" id="gogoget-modal-category" style="display:none;">
            <div class="gogoget-modal gogoget-modal-small" role="dialog" aria-modal="true" aria-labelledby="gogoget-category-modal-title">
                <div class="gogoget-modal-header">
                    <h3 id="gogoget-category-modal-title">Add category</h3>
                    <button type="button" class="gogoget-modal-close" data-close-modal="gogoget-modal-category" aria-label="Close">&times;</button>
                </div>
                <div class="gogoget-modal-body">
                    <div class="gogoget-modal-error gogoget-helper is-error" role="alert" style="display:none;"><p></p></div>
                    <div class="gogoget-form-row" id="gogoget-category-name-row">
                        <label for="gogoget-category-name">Category name</label>
                        <input type="text" id="gogoget-category-name" class="regular-text" placeholder="Category name" />
                    </div>
                    <p class="gogoget-muted" id="gogoget-category-parent-info" style="display:none;"></p>
                    <p id="gogoget-category-delete-warning" style="display:none;">Are you sure you want to delete <strong><span id="gogoget-category-delete-name"></span></strong>? Pages assigned to this category will lose the assignment.</p>
                </div>
                <div class="gogoget-modal-footer">
                    <button type="button" class="button" data-close-modal="gogoget-modal-category">Cancel</button>
                    <button type="button" class="button button-primary" id="gogoget-category-save">Save</button>
                </div>
            </div>
        </div>
        <?php
        self::render_shell_end();
    }

    public static function render_metrics(): void
    {
        if (!self::begin_screen('insights')) {
            return;
        }

        $days = isset($_GET['days']) ? absint(wp_unslash($_GET['days'])) : 30;
        if (!in_array($days, [7, 30, 90], true)) {
            $days = 30;
        }
        $analytics = GogoGet_Api::get_analytics($days);
        $sites = self::normalize_sites_list(GogoGet_Api::list_sites_pages());
        $onboarding = self::prepare_onboarding_status(GogoGet_Api::get_onboarding_status());
        $primary = self::resolve_current_crawl_site($sites, $onboarding);
        $fix_pages = self::fix_page_options($primary);
        $metric_help = self::metric_help_texts();
        $has_data = is_array($analytics) && empty($analytics['error']) && !empty($analytics['hasData']);
        $zero = (is_array($analytics) && !empty($analytics['zeroResultSearches']) && is_array($analytics['zeroResultSearches']))
            ? $analytics['zeroResultSearches']
            : [];
        $no_results = 0;
        foreach ($zero as $item) {
            if (is_array($item)) {
                $no_results += (int) ($item['count'] ?? 0);
            }
        }
        ?>
        <div class="gogoget-card">
            <div class="gogoget-toolbar">
                <div class="gogoget-card-head">
                    <h2>Search Metrics</h2>
                    <p class="gogoget-muted">What visitors search for, what they open, and which searches come up empty.</p>
                </div>
                <div class="gogoget-segmented" role="group" aria-label="Time period">
                    <?php foreach ([7, 30, 90] as $period) : ?>
                        <a class="gogoget-segment<?php echo $days === $period ? ' is-active' : ''; ?>"
                           href="<?php echo esc_url(admin_url('admin.php?page=gogoget-metrics&days=' . $period)); ?>"<?php echo $days === $period ? ' aria-current="true"' : ''; ?>>
                            <?php echo esc_html((string) $period); ?> days
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>

            <?php if (!empty($analytics['error'])) : ?>
                <?php self::render_helper('attention', 'Could not load metrics right now', 'Please try again in a moment.'); ?>
            <?php else : ?>
                <div class="gogoget-metrics-grid">
                    <?php
                    self::metric_card('Searches', number_format_i18n((int) ($analytics['totalSearches'] ?? 0)), $metric_help['totalSearches']);
                    self::metric_card('Clicked a result', self::fmt_pct($analytics['clickThroughRate'] ?? null), $metric_help['clickThroughRate']);
                    self::metric_card('No results', $has_data ? number_format_i18n($no_results) : '0', $metric_help['zeroResultSearches']);
                    self::metric_card(
                        'Time to click',
                        isset($analytics['timeToClickSeconds']) ? round((float) $analytics['timeToClickSeconds'], 1) . 's' : '—',
                        $metric_help['timeToClick']
                    );
                    ?>
                </div>

                <h3 class="gogoget-block-title">Searches per <?php echo esc_html(self::trend_bucket($days)); ?></h3>
                <?php self::render_search_chart(is_array($analytics) ? $analytics : [], $days); ?>

                <div class="gogoget-metrics-detail-grid">
                    <?php
                    self::render_metrics_count_list(
                        'Popular searches',
                        'No searches in this period.',
                        $analytics['popularSearches'] ?? [],
                        'searches'
                    );
                    ?>
                    <div class="gogoget-metrics-detail-card">
                        <h3 class="gogoget-metrics-detail-title"><span class="gogoget-metrics-detail-title-text">Searches to fix</span></h3>
                        <?php if ($zero === []) : ?>
                            <p class="gogoget-muted">Every search in this period found a page.</p>
                        <?php else : ?>
                            <?php self::render_fix_list($zero, 8); ?>
                        <?php endif; ?>
                    </div>
                    <?php
                    self::render_metrics_count_list(
                        'Pages opened',
                        'No pages opened from search in this period.',
                        $analytics['popularPages'] ?? [],
                        'clicks'
                    );
                    if (!empty($analytics['popularProducts'])) {
                        self::render_metrics_count_list(
                            'Products opened',
                            'No products opened from search in this period.',
                            $analytics['popularProducts'] ?? [],
                            'clicks'
                        );
                    }
                    ?>
                </div>

                <details class="gogoget-more">
                    <summary>More details</summary>
                    <div class="gogoget-metrics-grid">
                        <?php
                        self::metric_card('AI searches', $analytics['aiSearches'] ?? '—', $metric_help['aiSearches']);
                        self::metric_card('Keyword searches', $analytics['keywordSearches'] ?? '—', $metric_help['keywordSearches']);
                        self::metric_card('Left without clicking', self::fmt_pct($analytics['bounceRate'] ?? null), $metric_help['searchAbandonment']);
                        self::metric_card('Product click share', self::fmt_pct($analytics['productClickShare'] ?? null), $metric_help['productClickShare']);
                        ?>
                    </div>
                </details>
            <?php endif; ?>
        </div>
        <?php
        self::render_fix_modal($fix_pages);
        self::render_shell_end();
    }

    /**
     * @param mixed $value
     */
    private static function fmt_pct($value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }
        $n = (float) $value;
        if ($n <= 1 && $n >= 0) {
            $n *= 100;
        }
        return round($n, 1) . '%';
    }

    /**
     * Change against the previous period, e.g. "↑ 12% vs the 30 days before".
     * Empty when the API sent no trend.
     *
     * @param mixed $value
     */
    private static function trend_text($value, string $unit = '%', int $days = 30): string
    {
        if ($value === null || $value === '' || !is_numeric($value)) {
            return '';
        }
        $n = round((float) $value, 1);
        if ($n == 0.0) {
            return 'Same as the ' . $days . ' days before';
        }
        return ($n > 0 ? '↑ ' : '↓ ') . abs($n) . $unit . ' vs the ' . $days . ' days before';
    }

    /**
     * Searches that found nothing, each with a Fix button that opens the fix modal.
     *
     * @param array<int,mixed> $zero
     */
    private static function render_fix_list(array $zero, int $limit): void
    {
        echo '<ul class="gogoget-fix-list">';
        foreach (array_slice($zero, 0, $limit) as $item) {
            if (!is_array($item) || empty($item['label'])) {
                continue;
            }
            $term = (string) $item['label'];
            $count = (int) ($item['count'] ?? 0);
            echo '<li>';
            echo '<span class="gogoget-fix-term">' . esc_html($term) . '</span>';
            echo '<span class="gogoget-fix-count">' . esc_html(number_format_i18n($count)) . ($count === 1 ? ' search' : ' searches') . '</span>';
            echo '<button type="button" class="button button-small gogoget-fix-btn" data-term="' . esc_attr($term) . '">Fix</button>';
            echo '</li>';
        }
        echo '</ul>';
    }

    /**
     * Prefer server setupComplete; fall back when delivery is live but crawl flags lag.
     *
     * @param array<string,mixed> $onboarding
     */
    private static function is_setup_complete(array $onboarding): bool
    {
        if (isset($onboarding['error'])) {
            return false;
        }
        // First-run in-content stays on the setup screen until the block is placed.
        // A switch from an already-live floating button keeps setup complete.
        if (GogoGet_Options::is_incontent_pending() && !GogoGet_Options::is_raw_floating_enabled()) {
            return false;
        }
        if (!empty($onboarding['setupComplete'])) {
            return true;
        }

        $api_key_configured = !empty($onboarding['apiKeyConfigured']);
        if (!$api_key_configured && GogoGet_Options::get_api_key() !== '') {
            $api_key_configured = true;
        }

        $crawl_status = isset($onboarding['crawlStatus']) ? (string) $onboarding['crawlStatus'] : '';
        $crawl_error = $crawl_status === 'ERROR';
        $site_configured = !empty($onboarding['siteConfigured']);
        $scan_ready = $crawl_status === 'READY';
        $indexed = isset($onboarding['indexedPageCount']) ? (int) $onboarding['indexedPageCount'] : 0;
        $discovered = isset($onboarding['pageCount']) ? (int) $onboarding['pageCount'] : 0;
        $scan_ok = $scan_ready
            || ($site_configured && !$crawl_error)
            || ($api_key_configured && !$crawl_error && ($indexed > 0 || $discovered > 0));

        if (!$scan_ok && $api_key_configured && self::is_delivery_active($onboarding)) {
            $sites = self::normalize_sites_list(GogoGet_Api::list_sites_pages());
            $primary = self::resolve_current_crawl_site($sites, $onboarding);
            if ($primary !== null) {
                $counts = self::count_site_pages($primary);
                $scan_ok = $counts['active'] > 0 || $counts['total'] > 0;
            }
        }

        return $scan_ok && $api_key_configured && self::is_delivery_active($onboarding);
    }

    /**
     * Merge onboarding status with a matching crawl site from Pages.
     *
     * @param array<string,mixed> $onboarding
     * @return array<string,mixed>
     */
    private static function prepare_onboarding_status(array $onboarding): array
    {
        if (isset($onboarding['error'])) {
            return $onboarding;
        }

        $onboarding = self::enrich_onboarding_status($onboarding);
        $status = GogoGet_Api::get_connection_status();
        $onboarding['hasPlan'] = empty($status['error']) && !empty($status['subscriptionTier']);
        if (!empty($status['subscriptionTier'])) {
            $onboarding['subscriptionTier'] = (string) $status['subscriptionTier'];
        }
        $onboarding['effectiveSetupComplete'] = self::is_setup_complete($onboarding);
        return $onboarding;
    }

    /**
     * @param array<string,mixed> $onboarding
     * @return array<string,mixed>
     */
    private static function enrich_onboarding_status(array $onboarding): array
    {
        if (isset($onboarding['error'])) {
            return $onboarding;
        }

        $sites = self::normalize_sites_list(GogoGet_Api::list_sites_pages());
        $primary = self::resolve_current_crawl_site($sites, $onboarding);
        if ($primary === null) {
            return $onboarding;
        }

        $onboarding['siteConfigured'] = true;
        $onboarding['existingSiteResolved'] = true;

        if (empty($onboarding['crawlSiteId']) && isset($primary['id'])) {
            $onboarding['crawlSiteId'] = (int) $primary['id'];
        }
        if (empty($onboarding['crawlSiteLink']) && !empty($primary['link'])) {
            $onboarding['crawlSiteLink'] = (string) $primary['link'];
        }
        if (empty($onboarding['crawlStatus']) && !empty($primary['crawlStatus'])) {
            $onboarding['crawlStatus'] = (string) $primary['crawlStatus'];
        }
        if (empty($onboarding['crawlSubStatus']) && !empty($primary['crawlSubStatus'])) {
            $onboarding['crawlSubStatus'] = (string) $primary['crawlSubStatus'];
        }
        if (empty($onboarding['crawlErrorMessage']) && !empty($primary['crawlErrorMessage'])) {
            $onboarding['crawlErrorMessage'] = (string) $primary['crawlErrorMessage'];
        }

        $counts = self::count_site_pages($primary);
        if (!isset($onboarding['indexedPageCount']) || (int) $onboarding['indexedPageCount'] <= 0) {
            if ($counts['active'] > 0) {
                $onboarding['indexedPageCount'] = $counts['active'];
            }
        }
        if (!isset($onboarding['pageCount']) || (int) $onboarding['pageCount'] <= 0) {
            if ($counts['total'] > 0) {
                $onboarding['pageCount'] = $counts['total'];
            }
        }

        return $onboarding;
    }

    /**
     * @param array<string,mixed> $sites_response
     * @return array<int,array<string,mixed>>
     */
    private static function normalize_sites_list(array $sites_response): array
    {
        if (isset($sites_response['error'])) {
            return [];
        }
        if (isset($sites_response['sites']) && is_array($sites_response['sites'])) {
            return $sites_response['sites'];
        }
        if (!empty($sites_response) && array_keys($sites_response) === range(0, count($sites_response) - 1)) {
            return $sites_response;
        }
        return [];
    }

    private static function is_site_limit_error(string $message): bool
    {
        return (bool) preg_match('/site limit|exceed.*site/i', $message);
    }

    /**
     * @param array<string,mixed> $onboarding
     */
    private static function is_delivery_active(array $onboarding): bool
    {
        $mode = !empty($onboarding['installMode'])
            ? (string) $onboarding['installMode']
            : GogoGet_Options::get_install_mode();

        if ($mode === GogoGet_Options::MODE_IN_CONTENT) {
            return GogoGet_Options::get_api_key() !== '';
        }

        if (!empty($onboarding['floatingEmbedActive'])) {
            return true;
        }

        return GogoGet_Options::is_floating_enabled();
    }

    /**
     * Scan status in plain words. admin.js mirrors this in scanState().
     *
     * @param array<string,mixed> $onboarding
     * @return array{tone:string,title:string,detail:string}
     */
    private static function scan_state(array $onboarding): array
    {
        $crawl_status = isset($onboarding['crawlStatus']) ? (string) $onboarding['crawlStatus'] : '';
        $crawl_error = isset($onboarding['crawlErrorMessage']) ? (string) $onboarding['crawlErrorMessage'] : '';
        $indexed = isset($onboarding['indexedPageCount']) ? (int) $onboarding['indexedPageCount'] : 0;
        $discovered = isset($onboarding['pageCount']) ? (int) $onboarding['pageCount'] : 0;

        if (!empty($onboarding['error'])) {
            return [
                'tone' => 'error',
                'title' => 'We could not check your site scan',
                'detail' => (string) $onboarding['error'],
            ];
        }

        if ($crawl_error !== '' || $crawl_status === 'ERROR') {
            return [
                'tone' => 'error',
                'title' => 'We could not scan your site',
                'detail' => $crawl_error !== '' ? $crawl_error : 'Something went wrong while reading your pages. Try again.',
            ];
        }

        // A scan that is still running can already serve search, so it reads as "still scanning", not "ready".
        if (self::is_scan_effectively_complete($onboarding) && !in_array($crawl_status, ['', 'READY'], true)) {
            $detail = $discovered > 0
                ? number_format_i18n($discovered) . ($discovered === 1 ? ' page' : ' pages') . ' found so far. Pages join search as the scan finishes.'
                : 'Pages join search as the scan finishes.';
            return ['tone' => 'working', 'title' => 'Still scanning your site', 'detail' => $detail];
        }

        if ($crawl_status === 'READY' || self::is_scan_effectively_complete($onboarding)) {
            if ($indexed > 0 && $discovered > $indexed) {
                $detail = number_format_i18n($indexed) . ' of ' . number_format_i18n($discovered) . ' pages are in search.';
            } elseif ($indexed > 0) {
                $detail = number_format_i18n($indexed) . ($indexed === 1 ? ' page is in search.' : ' pages are in search.');
            } else {
                $detail = 'Your pages are in search.';
            }
            return ['tone' => 'ready', 'title' => 'Your site is ready for search', 'detail' => $detail];
        }

        if ($crawl_status !== '' || !empty($onboarding['siteConfigured'])) {
            $detail = $discovered > 0
                ? number_format_i18n($discovered) . ($discovered === 1 ? ' page' : ' pages') . ' found so far. You can keep choosing how search looks.'
                : 'This usually takes a few minutes. You can keep choosing how search looks.';
            return ['tone' => 'working', 'title' => 'Scanning your site', 'detail' => $detail];
        }

        return [
            'tone' => 'working',
            'title' => 'Getting ready to scan your site',
            'detail' => 'We read your pages so visitors can search them.',
        ];
    }

    /**
     * Tinted status strip: icon, bold title, one line of detail.
     *
     * @param array<string,mixed> $onboarding
     */
    private static function render_scan_strip(array $onboarding): void
    {
        $state = self::scan_state($onboarding);
        $icons = [
            'working' => 'dashicons-update',
            'ready' => 'dashicons-yes',
            'attention' => 'dashicons-warning',
            'error' => 'dashicons-warning',
        ];
        echo '<div class="gogoget-scan is-' . esc_attr($state['tone']) . '" role="status">';
        echo '<span class="gogoget-scan-icon"><span class="dashicons ' . esc_attr($icons[$state['tone']]) . '" aria-hidden="true"></span></span>';
        echo '<div class="gogoget-scan-copy">';
        echo '<strong class="gogoget-scan-title">' . esc_html($state['title']) . '</strong>';
        echo '<span class="gogoget-scan-detail">' . esc_html($state['detail']) . '</span>';
        echo '</div>';
        echo '</div>';
    }

    /**
     * @param array<string,mixed> $onboarding
     */
    private static function is_scan_effectively_complete(array $onboarding): bool
    {
        if (isset($onboarding['crawlStatus']) && (string) $onboarding['crawlStatus'] === 'ERROR') {
            return false;
        }
        if (!empty($onboarding['siteConfigured']) && !empty($onboarding['crawlStatus']) && (string) $onboarding['crawlStatus'] !== 'ERROR') {
            return true;
        }
        $indexed = isset($onboarding['indexedPageCount']) ? (int) $onboarding['indexedPageCount'] : 0;
        $discovered = isset($onboarding['pageCount']) ? (int) $onboarding['pageCount'] : 0;
        return !empty($onboarding['apiKeyConfigured']) && ($indexed > 0 || $discovered > 0);
    }

    private static function render_home_dashboard(): void
    {
        $onboarding = self::prepare_onboarding_status(GogoGet_Api::get_onboarding_status());
        $api_key = GogoGet_Options::get_api_key();
        if ($api_key === '' && !empty($onboarding['apiKey'])) {
            $api_key = (string) $onboarding['apiKey'];
        }
        $config = $api_key !== '' ? GogoGet_Api::get_public_api_key_config($api_key) : [];
        $analytics = GogoGet_Api::get_analytics(30);
        $sites = self::normalize_sites_list(GogoGet_Api::list_sites_pages());
        $compliance = GogoGet_Api::get_compliance_summary();
        $primary = self::resolve_current_crawl_site($sites, $onboarding);
        $page_counts = self::count_site_pages($primary);
        $home_page = self::pick_home_page($primary);
        $home_preview = self::page_preview_url($home_page);
        $live = GogoGet_Options::is_floating_enabled() || GogoGet_Options::is_in_content_active();
        $pending = GogoGet_Options::is_incontent_pending();
        if ($pending && GogoGet_Options::is_raw_floating_enabled()) {
            $placement = 'Switching to in-content search';
        } elseif (GogoGet_Options::get_install_mode() === GogoGet_Options::MODE_IN_CONTENT) {
            $placement = 'In-content search';
        } else {
            $placement = 'Floating search button';
        }
        $scan = self::scan_state($onboarding);
        $scan_ready = $scan['tone'] === 'ready';
        $theme = GogoGet_Options::normalize_theme_color(
            !empty($config['themeColor']) ? (string) $config['themeColor'] : GogoGet_Options::get_theme_color()
        );
        $site_name = $primary !== null && !empty($primary['name']) ? (string) $primary['name'] : (get_bloginfo('name') ?: 'Your site');
        $site_url = home_url('/');
        $host = wp_parse_url($site_url, PHP_URL_HOST);
        $indexed = isset($onboarding['indexedPageCount']) ? (int) $onboarding['indexedPageCount'] : 0;
        $discovered = isset($onboarding['pageCount']) ? (int) $onboarding['pageCount'] : 0;
        $page_limit = is_array($compliance) && isset($compliance['pageLimit']) ? (int) $compliance['pageLimit'] : 0;
        $has_data = is_array($analytics) && !empty($analytics['hasData']);
        $zero = (is_array($analytics) && !empty($analytics['zeroResultSearches']) && is_array($analytics['zeroResultSearches']))
            ? array_slice($analytics['zeroResultSearches'], 0, 3)
            : [];
        $fix_pages = self::fix_page_options($primary);
        ?>
        <div class="gogoget-home">
            <div class="gogoget-card gogoget-status-card">
                <div class="gogoget-status-top">
                    <div class="gogoget-status-main">
                        <div class="gogoget-status-thumb">
                            <?php if ($home_preview !== '') : ?>
                                <img src="<?php echo esc_url($home_preview); ?>" alt="<?php echo esc_attr($home_page && !empty($home_page['pageTitle']) ? 'Preview of ' . $home_page['pageTitle'] : 'Home page preview'); ?>" />
                            <?php else : ?>
                                <span class="dashicons dashicons-admin-site-alt3" aria-hidden="true"></span>
                            <?php endif; ?>
                        </div>
                        <div>
                            <h2><?php echo esc_html($site_name); ?></h2>
                            <p class="gogoget-live-line<?php echo $live ? ' is-live' : ''; ?>">
                                <span class="gogoget-live-dot" aria-hidden="true"></span>
                                <?php echo $live ? 'Search is live' : 'Search is off'; ?>
                                <?php if (is_string($host) && $host !== '') : ?>
                                    on <?php echo esc_html($host); ?>
                                <?php endif; ?>
                            </p>
                        </div>
                    </div>
                    <div class="gogoget-actions">
                        <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=gogoget-setup')); ?>">Change how it looks</a>
                        <a class="button button-primary" href="<?php echo esc_url($site_url); ?>" target="_blank" rel="noopener noreferrer">View site</a>
                    </div>
                </div>

                <?php if (!$scan_ready) : ?>
                    <?php self::render_scan_strip($onboarding); ?>
                <?php endif; ?>
                <?php if ($pending) : ?>
                    <div class="gogoget-helper is-attention">
                        <strong>Finish adding search to a page</strong>
                        <p>In-content search is not placed yet. <a href="<?php echo esc_url(admin_url('admin.php?page=gogoget-setup')); ?>">Open Appearance</a> to see the steps and confirm.</p>
                    </div>
                <?php endif; ?>

                <div class="gogoget-tiles">
                    <div class="gogoget-tile">
                        <span class="gogoget-tile-label">Site scan</span>
                        <span class="gogoget-tile-value"><?php echo $scan_ready ? 'Ready' : ($scan['tone'] === 'error' ? 'Needs attention' : 'In progress'); ?></span>
                        <?php if ($discovered > 0) : ?>
                            <span class="gogoget-tile-detail"><?php echo esc_html(number_format_i18n($indexed)); ?> of <?php echo esc_html(number_format_i18n($discovered)); ?> pages scanned</span>
                        <?php endif; ?>
                    </div>
                    <div class="gogoget-tile">
                        <span class="gogoget-tile-label">Where search appears</span>
                        <span class="gogoget-tile-value"><?php echo esc_html($placement); ?></span>
                        <a class="gogoget-tile-detail" href="<?php echo esc_url(admin_url('admin.php?page=gogoget-setup')); ?>">Change</a>
                    </div>
                    <div class="gogoget-tile">
                        <span class="gogoget-tile-label">Color</span>
                        <span class="gogoget-tile-value"><span class="gogoget-swatch" style="background:#<?php echo esc_attr($theme); ?>"></span>#<?php echo esc_html(strtoupper($theme)); ?></span>
                    </div>
                    <div class="gogoget-tile">
                        <span class="gogoget-tile-label">Pages in search</span>
                        <span class="gogoget-tile-value">
                            <?php echo esc_html(number_format_i18n($page_counts['active'])); ?>
                            <?php if ($page_limit > 0) : ?>
                                <span class="gogoget-tile-of">of <?php echo esc_html(number_format_i18n($page_limit)); ?> in your plan</span>
                            <?php endif; ?>
                        </span>
                        <span class="gogoget-tile-detail">
                            <?php if ($page_counts['inactive'] > 0) : ?>
                                <?php echo esc_html(number_format_i18n($page_counts['inactive'])); ?> hidden ·
                            <?php endif; ?>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=gogoget-sites')); ?>">Manage pages</a>
                        </span>
                    </div>
                </div>
            </div>

            <div class="gogoget-card">
                <div class="gogoget-toolbar">
                    <div class="gogoget-card-head">
                        <h2>Last 30 days</h2>
                    </div>
                    <a class="gogoget-more-link" href="<?php echo esc_url(admin_url('admin.php?page=gogoget-metrics')); ?>">See all search metrics</a>
                </div>
                <?php if (!empty($analytics['error'])) : ?>
                    <?php self::render_helper('attention', 'Metrics are unavailable right now', 'Open Search Metrics to try again.'); ?>
                <?php elseif (!$has_data) : ?>
                    <div class="gogoget-empty">
                        <span class="gogoget-empty-icon dashicons dashicons-search" aria-hidden="true"></span>
                        <strong>No searches yet</strong>
                        <p>Try a search on your site. Numbers show up here soon after visitors start searching.</p>
                        <a class="button" href="<?php echo esc_url($site_url); ?>" target="_blank" rel="noopener noreferrer">Try a search</a>
                    </div>
                <?php else : ?>
                    <div class="gogoget-metrics-grid gogoget-home-stats">
                        <?php
                        self::metric_card(
                            'Searches',
                            number_format_i18n((int) ($analytics['totalSearches'] ?? 0)),
                            null,
                            self::trend_text($analytics['totalSearchesChangePercent'] ?? null)
                        );
                        self::metric_card(
                            'Clicked a result',
                            self::fmt_pct($analytics['clickThroughRate'] ?? null),
                            null,
                            self::trend_text($analytics['clickThroughRateChange'] ?? null, ' pts')
                        );
                        $no_results = 0;
                        if (!empty($analytics['zeroResultSearches']) && is_array($analytics['zeroResultSearches'])) {
                            foreach ($analytics['zeroResultSearches'] as $item) {
                                if (is_array($item)) {
                                    $no_results += (int) ($item['count'] ?? 0);
                                }
                            }
                        }
                        self::metric_card(
                            'No results',
                            number_format_i18n($no_results),
                            null,
                            $no_results > 0 ? 'Fix these below' : 'Every search found a page'
                        );
                        ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="gogoget-card">
                <div class="gogoget-card-head">
                    <h2>Searches to fix</h2>
                    <p class="gogoget-muted">Searches that found nothing. Point each one at the page visitors meant.</p>
                </div>
                <?php if ($has_data && $zero === []) : ?>
                    <?php self::render_helper('ready', 'Nothing to fix', 'Every search in the last 30 days found a page.'); ?>
                <?php elseif (!$has_data) : ?>
                    <div class="gogoget-how">
                        <div class="gogoget-how-step">
                            <span class="gogoget-how-num">1</span>
                            <p>When a visitor searches and nothing matches, it shows up here.</p>
                        </div>
                        <div class="gogoget-how-step">
                            <span class="gogoget-how-num">2</span>
                            <p>Click <strong>Fix</strong> and pick the page they meant.</p>
                        </div>
                        <div class="gogoget-how-step">
                            <span class="gogoget-how-num">3</span>
                            <p>Next time that search finds the page.</p>
                        </div>
                    </div>
                <?php else : ?>
                    <?php self::render_fix_list($zero, 3); ?>
                <?php endif; ?>
            </div>

            <div class="gogoget-disconnect">
                <p>
                    Disconnecting removes search from this site. Your subscription continues until you cancel it in the portal.
                    <a href="<?php echo esc_url(GogoGet_Env::portal_origin() . '/registration/subscription'); ?>" target="_blank" rel="noopener noreferrer">Manage billing</a>
                </p>
                <form method="post" id="gogoget-disconnect-form">
                    <?php wp_nonce_field('gogoget_disconnect_action', 'gogoget_disconnect_nonce'); ?>
                    <input type="hidden" name="gogoget_disconnect" value="1" />
                    <button type="submit" class="button button-link-delete">Disconnect this site</button>
                </form>
            </div>
        </div>
        <?php
        self::render_fix_modal($fix_pages);
    }

    /**
     * @param array<string,mixed>|null $site
     * @return array<int,array{id:int,title:string,keywords:string[]}>
     */
    private static function fix_page_options(?array $site): array
    {
        if ($site === null || empty($site['crawlSitePages']) || !is_array($site['crawlSitePages'])) {
            return [];
        }
        $options = [];
        foreach ($site['crawlSitePages'] as $page) {
            if (!is_array($page) || empty($page['id'])) {
                continue;
            }
            $keywords = [];
            if (!empty($page['suggestedKeywords']) && is_array($page['suggestedKeywords'])) {
                foreach ($page['suggestedKeywords'] as $keyword) {
                    if (is_array($keyword) && !empty($keyword['keyword'])) {
                        $keywords[] = (string) $keyword['keyword'];
                    }
                }
            }
            $options[] = [
                'id' => (int) $page['id'],
                'title' => (string) ($page['pageTitle'] ?? $page['url'] ?? 'Page'),
                'keywords' => $keywords,
            ];
        }
        return $options;
    }

    /**
     * @param array<int,array{id:int,title:string,keywords:string[]}> $pages
     */
    private static function render_fix_modal(array $pages): void
    {
        ?>
        <div class="gogoget-modal-backdrop" id="gogoget-fix-modal" style="display:none;"
             data-pages="<?php echo esc_attr(wp_json_encode($pages)); ?>">
            <div class="gogoget-modal gogoget-modal-small" role="dialog" aria-modal="true" aria-labelledby="gogoget-fix-heading">
                <div class="gogoget-modal-header">
                    <h3 id="gogoget-fix-heading">Fix a search</h3>
                    <button type="button" class="gogoget-modal-close" data-close-modal="gogoget-fix-modal" aria-label="Close">&times;</button>
                </div>
                <div class="gogoget-modal-body">
                    <div class="gogoget-modal-error gogoget-helper is-error" role="alert" style="display:none;"><p></p></div>
                    <p>When people search <strong id="gogoget-fix-term"></strong>, show:</p>
                    <label for="gogoget-fix-page" class="screen-reader-text">Page</label>
                    <select id="gogoget-fix-page" class="large-text">
                        <option value="">Pick a page</option>
                        <?php foreach ($pages as $page) : ?>
                            <option value="<?php echo esc_attr((string) $page['id']); ?>"><?php echo esc_html($page['title']); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="description">We’ll add that search to the page so the next visitor finds it.</p>
                </div>
                <div class="gogoget-modal-footer">
                    <button type="button" class="button" data-close-modal="gogoget-fix-modal">Cancel</button>
                    <button type="button" class="button button-primary" id="gogoget-fix-save">Save</button>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Pad searchTrends to the selected period so 1–3 buckets don't stretch full-width.
     * Granularity matches platform WixAnalyticsService.mapTrends (day / week / month).
     *
     * @param array<int,array<string,mixed>> $points
     * @return array<int,array{date:string,count:int}>
     */
    private static function pad_search_trends(array $points, int $days): array
    {
        $by_date = [];
        foreach ($points as $point) {
            if (!is_array($point) || empty($point['date'])) {
                continue;
            }
            $key = substr((string) $point['date'], 0, 10);
            $by_date[$key] = (int) ($point['count'] ?? 0);
        }

        $out = [];
        $end = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $end = $end->setTime(0, 0, 0);

        if ($days <= 14) {
            for ($i = $days - 1; $i >= 0; $i--) {
                $d = $end->modify('-' . $i . ' days');
                $key = $d->format('Y-m-d');
                $out[] = ['date' => $key, 'count' => $by_date[$key] ?? 0];
            }
        } elseif ($days <= 60) {
            $week_start = static function (DateTimeImmutable $d): DateTimeImmutable {
                $n = (int) $d->format('N'); // 1=Mon … 7=Sun
                return $d->modify('-' . ($n - 1) . ' days')->setTime(0, 0, 0);
            };
            $cursor = $week_start($end->modify('-' . ($days - 1) . ' days'));
            $last = $week_start($end);
            while ($cursor <= $last) {
                $key = $cursor->format('Y-m-d');
                $out[] = ['date' => $key, 'count' => $by_date[$key] ?? 0];
                $cursor = $cursor->modify('+7 days');
            }
        } else {
            $months = max(1, (int) ceil($days / 30));
            $cursor = $end->modify('first day of this month')->modify('-' . ($months - 1) . ' months');
            $last = $end->modify('first day of this month');
            while ($cursor <= $last) {
                $key = $cursor->format('Y-m-d');
                $out[] = ['date' => $key, 'count' => $by_date[$key] ?? 0];
                $cursor = $cursor->modify('+1 month');
            }
        }

        return $out !== [] ? $out : $points;
    }

    /**
     * @param array<string,mixed> $analytics
     */
    private static function render_search_chart(array $analytics, int $days = 30): void
    {
        $raw = (!empty($analytics['searchTrends']) && is_array($analytics['searchTrends'])) ? $analytics['searchTrends'] : [];
        $points = self::pad_search_trends($raw, $days);
        $max = 1;
        foreach ($points as $point) {
            if (is_array($point)) {
                $max = max($max, (int) ($point['count'] ?? 0));
            }
        }
        // Few bars: label each one. Many bars: label the two ends.
        $sparse = count($points) <= 8;
        $chart_class = $sparse ? 'gogoget-chart gogoget-chart--sparse' : 'gogoget-chart';
        if ($points === []) {
            echo '<p class="gogoget-muted">No numbers for this period.</p>';
            return;
        }
        $bucket = self::trend_bucket($days);
        $labels = [];
        echo '<div class="gogoget-chart-wrap">';
        echo '<div class="' . esc_attr($chart_class) . '" role="img" aria-label="Searches per ' . esc_attr($bucket) . ' over the last ' . esc_attr((string) $days) . ' days">';
        foreach ($points as $point) {
            if (!is_array($point)) {
                continue;
            }
            $count = (int) ($point['count'] ?? 0);
            $height = $count === 0 ? 2 : max(4, (int) round(($count / $max) * 100));
            $date = isset($point['date']) ? (string) $point['date'] : '';
            $label = $date !== '' ? wp_date($bucket === 'month' ? 'M Y' : 'M j', strtotime($date) ?: null) : '';
            $labels[] = $label;
            $bar_class = $count === 0 ? 'gogoget-chart-bar gogoget-chart-bar--zero' : 'gogoget-chart-bar';
            $title = ($bucket === 'week' ? 'Week of ' : '') . $label . ' · ' . number_format_i18n($count);
            echo '<div class="gogoget-chart-col" title="' . esc_attr($title) . '">';
            echo '<span class="gogoget-chart-track"><span class="' . esc_attr($bar_class) . '" style="height:' . esc_attr((string) $height) . '%"></span></span>';
            if ($sparse) {
                echo '<span class="gogoget-chart-label">' . esc_html($label) . '</span>';
            }
            echo '</div>';
        }
        echo '</div>';
        if (!$sparse && count($labels) > 1) {
            echo '<div class="gogoget-chart-axis" aria-hidden="true">';
            echo '<span>' . esc_html((string) reset($labels)) . '</span>';
            echo '<span>' . esc_html((string) end($labels)) . '</span>';
            echo '</div>';
        }
        echo '</div>';
    }

    /**
     * Size of one chart bar for a period. Matches pad_search_trends().
     */
    private static function trend_bucket(int $days): string
    {
        if ($days <= 14) {
            return 'day';
        }
        return $days <= 60 ? 'week' : 'month';
    }

    /**
     * @param array<int,array<string,mixed>> $sites
     * @param array<string,mixed>            $onboarding
     * @return array<string,mixed>|null
     */
    private static function resolve_current_crawl_site(array $sites, array $onboarding): ?array
    {
        $site_url = home_url('/');
        $crawl_site_id = isset($onboarding['crawlSiteId']) ? (int) $onboarding['crawlSiteId'] : 0;
        if ($crawl_site_id > 0) {
            foreach ($sites as $site) {
                if (is_array($site) && isset($site['id']) && (int) $site['id'] === $crawl_site_id) {
                    return $site;
                }
            }
        }

        $candidates = array_values(array_filter([
            isset($onboarding['crawlSiteLink']) ? (string) $onboarding['crawlSiteLink'] : '',
            $site_url,
        ], 'strlen'));

        foreach ($candidates as $candidate) {
            foreach ($sites as $site) {
                if (is_array($site) && self::urls_match((string) ($site['link'] ?? ''), $candidate)) {
                    return $site;
                }
            }
        }

        if (count($sites) === 1 && is_array($sites[0])) {
            return $sites[0];
        }

        return null;
    }

    private static function urls_match(string $a, string $b): bool
    {
        return self::normalize_url_path($a) === self::normalize_url_path($b);
    }

    private static function normalize_url_path(string $url): string
    {
        $url = trim(strtolower($url));
        if ($url === '') {
            return '';
        }
        $parts = wp_parse_url($url);
        if (!is_array($parts)) {
            return rtrim($url, '/');
        }
        $host = isset($parts['host']) ? strtolower((string) $parts['host']) : '';
        if (strpos($host, 'www.') === 0) {
            $host = substr($host, 4);
        }
        $path = isset($parts['path']) ? rtrim((string) $parts['path'], '/') : '';
        $scheme = isset($parts['scheme']) ? strtolower((string) $parts['scheme']) : 'https';
        return $scheme . '://' . $host . $path;
    }

    /**
     * @param array<string,mixed>|null $site
     * @return array{active:int,inactive:int,total:int}
     */
    private static function count_site_pages(?array $site): array
    {
        $counts = ['active' => 0, 'inactive' => 0, 'total' => 0];
        if ($site === null || empty($site['crawlSitePages']) || !is_array($site['crawlSitePages'])) {
            return $counts;
        }
        foreach ($site['crawlSitePages'] as $page) {
            if (!is_array($page)) {
                continue;
            }
            $counts['total']++;
            if (!empty($page['active'])) {
                $counts['active']++;
            } else {
                $counts['inactive']++;
            }
        }
        return $counts;
    }

    /**
     * @param array<string,mixed>|null $site
     * @return array<string,mixed>|null
     */
    private static function pick_home_page(?array $site): ?array
    {
        if ($site === null || empty($site['crawlSitePages']) || !is_array($site['crawlSitePages'])) {
            return null;
        }
        $pages = $site['crawlSitePages'];
        $site_root = self::normalize_url_path((string) ($site['link'] ?? ''));
        $with_preview = [];
        foreach ($pages as $page) {
            if (!is_array($page)) {
                continue;
            }
            if (self::page_preview_url($page) !== '') {
                $with_preview[] = $page;
            }
        }
        $candidates = $with_preview !== [] ? $with_preview : $pages;
        foreach ($candidates as $page) {
            if (!is_array($page)) {
                continue;
            }
            if (self::normalize_url_path((string) ($page['url'] ?? '')) === $site_root) {
                return $page;
            }
        }
        usort($candidates, static function ($a, $b) {
            $a_path = wp_parse_url((string) ($a['url'] ?? ''), PHP_URL_PATH) ?: '';
            $b_path = wp_parse_url((string) ($b['url'] ?? ''), PHP_URL_PATH) ?: '';
            return strlen($a_path) <=> strlen($b_path);
        });
        return is_array($candidates[0] ?? null) ? $candidates[0] : null;
    }

    /**
     * @param array<string,mixed>|null $page
     */
    private static function page_preview_url(?array $page): string
    {
        if ($page === null) {
            return '';
        }
        foreach (['effectiveSnapshotBlobStorageUrl', 'snapshotCustomBlobStorageUrl', 'snapshotBlobStorageUrl'] as $key) {
            if (!empty($page[$key])) {
                return (string) $page[$key];
            }
        }
        return '';
    }

    /**
     * @return array<string,string>
     */
    private static function metric_help_texts(): array
    {
        return [
            'totalSearches' => 'Total number of searches on your site in the selected period.',
            'aiSearches' => 'Searches that used the AI answer path. Counted separately from keyword search.',
            'keywordSearches' => 'Searches that used keyword search, including legacy events without an AI flag.',
            'clickThroughRate' => 'Share of searches where a visitor clicked a result.',
            'timeToClick' => 'Average time from search to the first click. Shorter usually means the results were easy to scan.',
            'searchAbandonment' => 'Share of searches where the visitor left without clicking.',
            'zeroResultSearches' => 'Searches that matched none of your pages. Fix them so the next visitor finds something.',
            'productClickShare' => 'Share of result clicks that landed on product pages (vs other site pages).',
        ];
    }

    private static function render_help_tooltip(string $text): void
    {
        if ($text === '') {
            return;
        }
        echo '<span class="gogoget-help-tip" tabindex="0" role="button" aria-label="' . esc_attr($text) . '" title="' . esc_attr($text) . '">';
        echo '<span class="dashicons dashicons-info-outline" aria-hidden="true"></span>';
        echo '<span class="gogoget-help-tip-bubble" role="tooltip">' . esc_html($text) . '</span>';
        echo '</span>';
    }

    /**
     * Grey stat tile: label, large value, optional line of detail (trend or hint).
     *
     * @param mixed $value
     */
    private static function metric_card(string $label, $value, ?string $tooltip = null, string $detail = ''): void
    {
        echo '<div class="gogoget-metric">';
        echo '<div class="gogoget-metric-label">';
        echo '<span class="gogoget-metric-label-text">' . esc_html($label) . '</span>';
        if ($tooltip !== null && $tooltip !== '') {
            self::render_help_tooltip($tooltip);
        }
        echo '</div>';
        echo '<div class="gogoget-metric-value">' . esc_html((string) $value) . '</div>';
        if ($detail !== '') {
            echo '<div class="gogoget-metric-detail">' . esc_html($detail) . '</div>';
        }
        echo '</div>';
    }

    /**
     * @param array<int,array<string,mixed>> $items
     */
    private static function render_metrics_count_list(
        string $title,
        string $empty_label,
        array $items,
        string $value_label = 'count',
        ?string $title_tooltip = null
    ): void {
        $rows = [];
        foreach (array_slice($items, 0, 8) as $item) {
            if (!is_array($item)) {
                continue;
            }
            if (isset($item['pageTitle']) || isset($item['clickCount']) || isset($item['url'])) {
                $url = isset($item['url']) ? (string) $item['url'] : '';
                $rows[] = [
                    'label' => (string) ($item['pageTitle'] ?? $item['url'] ?? ''),
                    'count' => (int) ($item['clickCount'] ?? 0),
                    'detail' => self::metrics_url_slug($url),
                    'href' => $url,
                ];
                continue;
            }
            $rows[] = [
                'label' => (string) ($item['label'] ?? ''),
                'count' => (int) ($item['count'] ?? 0),
            ];
        }

        echo '<div class="gogoget-metrics-detail-card">';
        echo '<h3 class="gogoget-metrics-detail-title">';
        echo '<span class="gogoget-metrics-detail-title-text">' . esc_html($title) . '</span>';
        if ($title_tooltip !== null && $title_tooltip !== '') {
            self::render_help_tooltip($title_tooltip);
        }
        echo '</h3>';

        if ($rows === []) {
            echo '<div class="gogoget-metrics-detail-empty"><p class="gogoget-muted">' . esc_html($empty_label) . '</p></div>';
            echo '</div>';
            return;
        }

        $max_count = max(array_column($rows, 'count'));
        if ($max_count <= 0) {
            $max_count = 1;
        }

        $value_suffix = strtolower($value_label);
        echo '<div class="gogoget-metrics-count-list">';
        foreach ($rows as $row) {
            $bar_pct = max(8, (int) round(($row['count'] / $max_count) * 100));
            echo '<div class="gogoget-metrics-count-row">';
            echo '<div class="gogoget-metrics-count-row-head">';
            echo '<div class="gogoget-metrics-count-main">';
            echo '<div class="gogoget-metrics-count-label-row">';
            echo '<span class="gogoget-metrics-count-label">' . esc_html($row['label']) . '</span>';
            if (!empty($row['href'])) {
                echo '<a class="gogoget-metrics-count-link" href="' . esc_url($row['href']) . '" target="_blank" rel="noopener noreferrer" aria-label="Open ' . esc_attr($row['label']) . '">';
                echo '<span class="dashicons dashicons-external" aria-hidden="true"></span>';
                echo '</a>';
            }
            echo '</div>';
            if (!empty($row['detail'])) {
                echo '<span class="gogoget-metrics-count-detail">' . esc_html((string) $row['detail']) . '</span>';
            }
            echo '</div>';
            echo '<span class="gogoget-metrics-count-value">' . esc_html(number_format_i18n($row['count'])) . ' ' . esc_html($value_suffix) . '</span>';
            echo '</div>';
            echo '<div class="gogoget-metrics-count-bar" aria-hidden="true">';
            echo '<div class="gogoget-metrics-count-bar-fill" style="width:' . esc_attr((string) $bar_pct) . '%;"></div>';
            echo '</div>';
            echo '</div>';
        }
        echo '</div></div>';
    }

    private static function metrics_url_slug(string $url): string
    {
        if ($url === '') {
            return '';
        }
        $path = wp_parse_url($url, PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            return $url;
        }
        $path = rtrim($path, '/');
        $parts = array_values(array_filter(explode('/', $path)));
        if ($parts === []) {
            return $path;
        }
        return (string) end($parts);
    }

    public static function render_setup(): void
    {
        if (!self::begin_screen('appearance')) {
            return;
        }

        $mode = GogoGet_Options::shown_install_mode();
        $api_key = GogoGet_Options::get_api_key();
        $theme = GogoGet_Options::get_theme_color();
        $label = GogoGet_Options::get_search_label();
        $ai = GogoGet_Options::get_ai_search_mode();
        $pending = GogoGet_Options::is_incontent_pending();
        ?>
        <div class="gogoget-card" id="gogoget-appearance-root"
             data-saved-mode="<?php echo esc_attr(GogoGet_Options::get_install_mode()); ?>"
             data-shown-mode="<?php echo esc_attr($mode); ?>"
             data-pending="<?php echo $pending ? '1' : '0'; ?>"
             data-floating="<?php echo GogoGet_Options::is_raw_floating_enabled() ? '1' : '0'; ?>">
            <div class="gogoget-card-head">
                <h2>Appearance</h2>
                <p class="gogoget-muted">Choose where search appears, its color, and how it answers. Changes go live when you save.</p>
            </div>

            <?php if ($api_key === '') : ?>
                <?php self::render_helper('attention', 'Search is not ready on this site yet', 'Finish setup on Home first.'); ?>
            <?php endif; ?>

            <div id="gogoget-appearance-pending" class="gogoget-helper is-attention" <?php echo $pending ? '' : 'style="display:none;"'; ?>>
                <strong>Finish switching to in-content search</strong>
                <p>Your floating search button stays on until you’ve added the block or shortcode, so visitors can still search.</p>
                <?php self::render_incontent_steps(); ?>
                <div class="gogoget-actions">
                    <button type="button" class="button button-primary" id="gogoget-appearance-confirm">I've placed search</button>
                    <button type="button" class="button" id="gogoget-appearance-keep-floating">Keep the floating button</button>
                    <a class="button" href="<?php echo esc_url(admin_url('edit.php?post_type=page')); ?>">Edit a page</a>
                </div>
            </div>

            <div class="gogoget-settings-layout" id="gogoget-appearance-settings" style="--preview-accent:#<?php echo esc_attr($theme); ?>;">
                <div class="gogoget-settings-fields">
                    <?php self::render_search_fields('appearance', $mode, $theme, $label, $ai); ?>
                    <div class="gogoget-savebar" id="gogoget-appearance-savebar">
                        <p class="gogoget-savebar-status" id="gogoget-appearance-status" role="status">All changes saved</p>
                        <div class="gogoget-savebar-actions">
                            <button type="button" class="button" id="gogoget-appearance-discard" disabled>Discard</button>
                            <button type="button" class="button button-primary" id="gogoget-appearance-save" disabled>Save changes</button>
                        </div>
                    </div>
                </div>
                <?php self::render_search_preview('appearance', $mode, $label, $ai); ?>
            </div>
        </div>

        <div class="gogoget-modal-backdrop" id="gogoget-switch-modal" style="display:none;">
            <div class="gogoget-modal gogoget-modal-small" role="dialog" aria-modal="true" aria-labelledby="gogoget-switch-title">
                <div class="gogoget-modal-header">
                    <h3 id="gogoget-switch-title">Switch where search appears?</h3>
                    <button type="button" class="gogoget-modal-close" data-close-modal="gogoget-switch-modal" aria-label="Close">&times;</button>
                </div>
                <div class="gogoget-modal-body">
                    <p id="gogoget-switch-body"></p>
                </div>
                <div class="gogoget-modal-footer">
                    <button type="button" class="button" data-close-modal="gogoget-switch-modal">Cancel</button>
                    <button type="button" class="button button-primary" id="gogoget-switch-confirm">Switch and save</button>
                </div>
            </div>
        </div>
        <?php
        self::render_shell_end();
    }
}
