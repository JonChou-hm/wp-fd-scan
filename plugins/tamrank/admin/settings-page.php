<?php
/**
 * Tam Rank™ Settings Page
 */

if (!defined('ABSPATH')) {
    exit;
}

class TamRank_Settings_Page
{
    /** Add-ons own the integration settings and render into these slots. */
    const PRO_SETTINGS_SEAM = 1;

    public function __construct()
    {
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_init', array($this, 'admin_init'));
        add_action('wp_ajax_tam_rank_toggle_sitemap_type', array($this, 'ajax_toggle_sitemap_type'));
    }

    public function add_admin_menu()
    {
        add_menu_page(
            'TamRank',
            'TamRank',
            'manage_options',
            'tam-rank-dashboard',
            array($this, 'dashboard_page'),
            'none',
            30
        );

        // Pin the submenu hook suffix to 'tam-rank'. WordPress derives it from
        // sanitize_title() of the menu title, so 'Tam Rank™' gave tam-rank_page_*
        // and 'TamRank' would give tamrank_page_*. Asset loaders in FREE and PRO
        // compare against tam-rank_page_*, which must survive any title change
        // or translation. Must run before the add_submenu_page() calls.
        $GLOBALS['admin_page_hooks']['tam-rank-dashboard'] = 'tam-rank';

        // Add submenus
        $this->add_admin_submenus();

        // Add custom CSS to inject the colored SVG icon (enqueued globally so the
        // top-level menu icon is styled on every admin page).
        add_action('admin_enqueue_scripts', array($this, 'enqueue_menu_icon_css'));
    }

    public function enqueue_menu_icon_css()
    {
        wp_enqueue_style(
            'tamrank-admin-menu-icon',
            TAM_RANK_PLUGIN_URL . 'assets/css/admin-menu-icon.css',
            array(),
            TAM_RANK_VERSION
        );
    }

    /** Label of the "noindex empty terms" switch; categories only after an AIOSEO 5.0.4+ takeover. */
    private function empty_taxonomies_label()
    {
        return 'category' === tam_rank_empty_taxonomies_scope()
            ? tamrank__('noindex_empty_categories', 'Noindex empty categories')
            : tamrank__('noindex_empty_taxonomies', 'Noindex empty categories and tags');
    }

    public function add_admin_submenus()
    {
        // Dashboard als eerste submenu item (always visible - FREE)
        add_submenu_page(
            'tam-rank-dashboard',
            tamrank__('dashboard', 'Dashboard'),
            tamrank__('dashboard', 'Dashboard'),
            'manage_options',
            'tam-rank-dashboard',
            array($this, 'dashboard_page')
        );

        // Instellingen (FREE - basic settings accessible)
        add_submenu_page(
            'tam-rank-dashboard',
            tamrank__('general_settings', 'General Settings'),
            tamrank__('settings', 'Settings'),
            'manage_options',
            'tam-rank-settings',
            array($this, 'settings_page')
        );

        // PageSpeed submenu moved to the tam-rank-pro add-on (cluster-1 Free/PRO
        // strip). PRO re-registers it here via its own admin_menu callback.

        // Topical Authority submenu moved to the tam-rank-pro add-on (cluster-2
        // Free/PRO strip). PRO re-registers it via its own admin_menu callback.

        // SEO Audit (Strict Modularity: Hidden if disabled)
        if (TamRank_Features::is_enabled('seo_audit')) {
            add_submenu_page(
                'tam-rank-dashboard',
                tamrank__('seo_audit', 'SEO Audit'),
                tamrank__('seo_audit', 'SEO Audit'),
                'manage_options',
                'tam-rank-audit',
                array($this, 'audit_page')
            );
        }

        // 404 Monitor (Strict Modularity: Hidden if disabled)
        if (TamRank_Features::is_enabled('404_monitoring')) {
            add_submenu_page(
                'tam-rank-dashboard',
                tamrank__('404_monitor', '404 Monitor'),
                tamrank__('404_monitor', '404 Monitor'),
                'manage_options',
                'tam-rank-404',
                array($this, 'monitor_404_page')
            );
        }

        // Redirects (Strict Modularity: Hidden if disabled)
        if (TamRank_Features::is_enabled('redirects')) {
            add_submenu_page(
                'tam-rank-dashboard',
                tamrank__('redirects', 'Redirects'),
                tamrank__('redirects', 'Redirects'),
                'manage_options',
                'tam-rank-redirects',
                array($this, 'redirects_page')
            );
        }

        // Schema Builder (FREE)
        add_submenu_page(
            'tam-rank-dashboard',
            tamrank__('schema', 'Schema') . ' Builder',
            tamrank__('schema', 'Schema'),
            'manage_options',
            'tam-rank-schema',
            array($this, 'schema_page')
        );
        // GSC Page Insights submenu moved to the tam-rank-pro add-on (cluster-3
        // strip); PRO registers it on admin_menu with its own page controller.

        // License page is added by AdminPage class and always visible
    }

    public function admin_init()
    {
        register_setting('tam_rank_settings', 'tam_rank_robots_txt', array(
            'type'              => 'string',
            'sanitize_callback' => array($this, 'sanitize_robots_txt'),
            'default'           => '',
        ));
        register_setting('tam_rank_settings', 'tam_rank_sitemap_settings', array(
            'type'              => 'array',
            'sanitize_callback' => array($this, 'sanitize_sitemap_settings'),
            'default'           => array(),
        ));
        register_setting('tam_rank_settings', 'tam_rank_general_settings', array(
            'type' => 'array',
            'sanitize_callback' => array($this, 'sanitize_general_settings'),
            'default' => array(),
        ));
        register_setting('tam_rank_settings', 'tam_rank_rss_settings', array(
            'type'              => 'array',
            'sanitize_callback' => array($this, 'sanitize_rss_settings'),
            'default'           => array(),
        ));
        // The sanitizer lives on TamRank_Alt_Templates, not here: the "also fill
        // existing media" switch saves itself over AJAX, and both paths have to
        // write a byte-identical array. One definition, two callers.
        register_setting('tam_rank_settings', 'tam_rank_alt_template_settings', array(
            'type'              => 'array',
            'sanitize_callback' => array('TamRank_Alt_Templates', 'sanitize_settings'),
            'default'           => array(),
        ));

        // Own option rather than a key in general settings: the migration backs
        // it up and rolls it back as one row (TamRank_Option_Backup).
        register_setting('tam_rank_settings', TamRank_Url_Bases::OPTION, array(
            'type'              => 'array',
            'sanitize_callback' => array('TamRank_Url_Bases', 'sanitize'),
            'default'           => array(),
        ));

        // Webmaster verification codes (1.3.14). Sanitizer lives with the
        // output in TamRank_Source_Compat, so the migration and this form
        // store the same shape.
        if (class_exists('TamRank_Source_Compat')) {
            register_setting('tam_rank_settings', TamRank_Source_Compat::VERIFICATION_OPTION, array(
                'type'              => 'array',
                'sanitize_callback' => array('TamRank_Source_Compat', 'sanitize_verification'),
                'default'           => array(),
            ));
        }

        // Add-on settings are registered by their owner. Leaving them out of
        // this group also preserves stored values when the add-on is absent.

        // P8 seam (1.3.14): the packages in includes/onboarding/settings-p8/
        // register their options here. Not on the heartbeat, which saves none.
        if (wp_doing_ajax() && isset($_REQUEST['action']) && 'heartbeat' === $_REQUEST['action']) { // phpcs:ignore WordPress.Security.NonceVerification
            return;
        }
        require_once TAM_RANK_PLUGIN_PATH . 'includes/onboarding/settings-p8/class-tamrank-settings-p8.php';
        TamRank_Settings_P8::load();
        do_action('tamrank_settings_register');
    }

    /**
     * Sanitize general settings (features + content_types)
     * Ensures unchecked checkboxes are saved as false
     */
    public function sanitize_general_settings($input)
    {
        $input    = (array) $input;
        $defaults = TamRank_Features::get_defaults();
        $existing = tam_rank_cached_option('tam_rank_general_settings', array());
        $existing = is_array($existing) ? $existing : array();

        // Only the Settings form submits a full feature-toggle payload (via hidden
        // `value="0"` companions). Partial callers like onboarding language save or
        // audit-exclusion save must not wipe toggles to false.
        $is_full_toggle_submission = isset($input['_tamrank_full_toggles']) && $input['_tamrank_full_toggles'] === '1';
        unset($input['_tamrank_full_toggles']);

        // Boolean fields: every rendered checkbox has a hidden zero companion, so an unchecked visible control still posts an explicit value.
        $bool_keys = array_merge(
            array_keys($defaults),
            array(
                'enable_webp', 'convert_png', 'enable_auto_indexing', 'enable_indexnow', 'show_content_types',
                'noindex_date_archives', 'noindex_author_archives', 'coexist_full_output',
                'noindex_empty_taxonomies', 'noindex_password_protected',
            )
        );
        foreach ($bool_keys as $key) {
            if (isset($input[$key])) {
                $input[$key] = (bool) $input[$key];
            } elseif (array_key_exists($key, $existing)) {
                // The form did not offer this setting; preserve its value.
                $input[$key] = (bool) $existing[$key];
            } elseif (array_key_exists($key, $defaults)) {
                // Never set yet → fall back to default
                $input[$key] = (bool) $defaults[$key];
            }
        }

        // Content_types: only re-sanitize when the form actually submitted it,
        // otherwise preserve existing (prevents partial callers from wiping it).
        if (isset($input['content_types']) || $is_full_toggle_submission) {
            $input['content_types'] = $this->sanitize_content_types_general(
                isset($input['content_types']) ? (array) $input['content_types'] : array(),
                isset($existing['content_types']) && is_array($existing['content_types'])
                    ? $existing['content_types']
                    : array()
            );
        } elseif (isset($existing['content_types'])) {
            $input['content_types'] = $existing['content_types'];
        }

        // WebP quality: clamp to the slider range; preserve existing if not posted.
        if (isset($input['webp_quality'])) {
            $input['webp_quality'] = max(40, min(100, (int) $input['webp_quality']));
        } elseif (isset($existing['webp_quality'])) {
            $input['webp_quality'] = (int) $existing['webp_quality'];
        }

        // Interface language: strict enum. Prefer the submitted value, fall back
        // to the existing one, drop anything invalid.
        $allowed_langs = array('en', 'nl', 'de', 'fr');
        if (isset($input['language']) && in_array($input['language'], $allowed_langs, true)) {
            // valid submitted value — keep as-is
        } elseif (isset($existing['language']) && in_array($existing['language'], $allowed_langs, true)) {
            $input['language'] = $existing['language'];
        } else {
            unset($input['language']);
        }

        // Out-of-band keys written directly by the audit-exclusion AJAX handler.
        // Prefer the submitted value, fall back to existing so a full settings-form
        // save (which never posts these) doesn't drop them.
        if (isset($input['audit_exclude_noindex'])) {
            $input['audit_exclude_noindex'] = (bool) $input['audit_exclude_noindex'];
        } elseif (array_key_exists('audit_exclude_noindex', $existing)) {
            $input['audit_exclude_noindex'] = (bool) $existing['audit_exclude_noindex'];
        }
        if (isset($input['audit_exclude_robots_disallow'])) {
            $input['audit_exclude_robots_disallow'] = (bool) $input['audit_exclude_robots_disallow'];
        } elseif (array_key_exists('audit_exclude_robots_disallow', $existing)) {
            $input['audit_exclude_robots_disallow'] = (bool) $existing['audit_exclude_robots_disallow'];
        }
        if (isset($input['audit_excluded_taxonomies'])) {
            $input['audit_excluded_taxonomies'] = array_map('sanitize_key', (array) $input['audit_excluded_taxonomies']);
        } elseif (isset($existing['audit_excluded_taxonomies'])) {
            $input['audit_excluded_taxonomies'] = array_map('sanitize_key', (array) $existing['audit_excluded_taxonomies']);
        }

        // Strict whitelist: return ONLY known keys so no unexpected POST data is
        // ever persisted. Never return the raw $input.
        $allowed_keys = array_merge(
            array_keys($defaults),
            array(
                'enable_webp', 'convert_png', 'enable_auto_indexing', 'enable_indexnow', 'show_content_types',
                'noindex_date_archives', 'noindex_author_archives', 'coexist_full_output',
                'noindex_empty_taxonomies', 'noindex_password_protected',
                'webp_quality', 'language', 'content_types',
                'audit_exclude_noindex', 'audit_exclude_robots_disallow', 'audit_excluded_taxonomies',
            )
        );
        $out = array();
        foreach ($allowed_keys as $key) {
            if (array_key_exists($key, $input)) {
                $out[$key] = $input[$key];
            }
        }
        return $out;
    }

    /** Sanitize the content_types sub-array for general settings. */
    private function sanitize_content_types_general(array $raw, array $stored = []): array
    {
        $ct_sanitized = [
            'post_types'  => [],
            'taxonomies'  => [],
        ];

        // Allowed post types (page has publicly_queryable=false in WP but IS public)
        $internal_post_types = tam_rank_internal_post_types();
        $all_post_types = get_post_types(['public' => true], 'objects');
        foreach ($all_post_types as $slug => $pt) {
            if ($slug === 'attachment') continue;
            if (in_array($slug, $internal_post_types, true)) continue;
            if ($pt->publicly_queryable === false && $slug !== 'page') continue;
            $ct_sanitized['post_types'][$slug] = [
                'audit'   => $this->ct_flag($raw, $stored, 'post_types', $slug, 'audit'),
                'noindex' => $this->ct_noindex_flag($raw, $stored, 'post_types', $slug),
            ];
        }

        // Allowed taxonomies (skip internal ones)
        $internal_taxonomies = ['post_format', 'nav_menu', 'link_category', 'wp_theme', 'wp_template_part_area'];
        $all_taxonomies = get_taxonomies(['public' => true], 'objects');
        foreach ($all_taxonomies as $slug => $tax) {
            if (in_array($slug, $internal_taxonomies, true)) continue;
            if ($tax->publicly_queryable === false) continue;
            $seo_fields = $this->ct_flag($raw, $stored, 'taxonomies', $slug, 'seo_fields');

            // Single toggle: seo_fields controls both SEO meta fields and audit
            $ct_sanitized['taxonomies'][$slug] = [
                'seo_fields' => $seo_fields,
                'audit'      => $seo_fields,
                'noindex'    => $this->ct_noindex_flag($raw, $stored, 'taxonomies', $slug),
            ];
        }

        // Whatever is stored for a type the enumerations above never reached.
        // The loops can only speak for types this request can see; a stored slug
        // that is not among them was not offered on the form either, so nobody
        // answered for it and it is carried over unchanged. Appended last, so
        // the registered types keep their registration order in the option.
        $groups = [
            'post_types' => ['audit', 'noindex'],
            'taxonomies' => ['seo_fields', 'audit', 'noindex'],
        ];
        foreach ($groups as $group => $fields) {
            if (empty($stored[$group]) || !is_array($stored[$group])) {
                continue;
            }
            foreach ($stored[$group] as $slug => $flags) {
                $slug = sanitize_key($slug);
                if ($slug === '' || isset($ct_sanitized[$group][$slug]) || !is_array($flags)) {
                    continue;
                }
                $kept = [];
                foreach ($fields as $field) {
                    $kept[$field] = !empty($flags[$field]);
                }
                $ct_sanitized[$group][$slug] = $kept;
            }
        }

        return $ct_sanitized;
    }

    /** One content-type flag: the form's answer when it gave one, the stored value when it did not, and the default when neither has ever said a... */
    private function ct_flag(array $raw, array $stored, string $group, string $slug, string $field): bool
    {
        if (isset($raw[$group][$slug]) && is_array($raw[$group][$slug])) {
            return !empty($raw[$group][$slug][$field]);
        }

        if (isset($stored[$group][$slug]) && is_array($stored[$group][$slug])) {
            return !empty($stored[$group][$slug][$field]);
        }

        return true;
    }

    /** The per-type "noindex" flag (1.3.14): the form's answer when this row posted it, else the stored value, else OFF. */
    private function ct_noindex_flag(array $raw, array $stored, string $group, string $slug): bool
    {
        if (isset($raw[$group][$slug]) && is_array($raw[$group][$slug]) && array_key_exists('noindex', $raw[$group][$slug])) {
            return !empty($raw[$group][$slug]['noindex']);
        }

        return isset($stored[$group][$slug]) && is_array($stored[$group][$slug]) && !empty($stored[$group][$slug]['noindex']);
    }

    /** Sanitize the robots.txt body. */
    public function sanitize_robots_txt($input)
    {
        $input = str_replace(array("\r\n", "\r"), "\n", (string) $input);

        return trim(wp_strip_all_tags($input, false));
    }

    /** Sanitize sitemap settings. */
    public function sanitize_sitemap_settings($input)
    {
        $input   = (array) $input;
        $current = get_option('tam_rank_sitemap_settings', array());
        $current = is_array($current) ? $current : array();

        // Master switch. Keep-semantics: a bare ! empty() would switch the sitemap
        // off on the first write that is not a settings-form submit. The form always
        // posts an explicit value through its hidden input, so unchecking still works.
        if (array_key_exists('sitemap_enabled', $input)) {
            $enabled = (bool) $input['sitemap_enabled'];
        } elseif (array_key_exists('sitemap_enabled', $current)) {
            $enabled = (bool) $current['sitemap_enabled'];
        } else {
            $enabled = true; // Absent = on, so running installs are untouched.
        }

        // Build and return a strict whitelist; never return the raw $input.
        return array(
            'sitemap_enabled' => $enabled,
            'include_images'  => ! empty($input['include_images']),
            'content_types'   => $this->sanitize_content_types_sitemap(
                isset($input['content_types']) ? (array) $input['content_types'] : [],
                isset($current['content_types']) ? (array) $current['content_types'] : []
            ),
        );
    }

    /** Sanitize the content_types sub-array for sitemap settings. */
    private function sanitize_content_types_sitemap(array $raw, array $current = []): array
    {
        $ct_sanitized = [
            'post_types'  => [],
            'taxonomies'  => [],
        ];

        foreach (['post_types', 'taxonomies'] as $group) {
            if (empty($current[$group]) || !is_array($current[$group])) {
                continue;
            }
            foreach ($current[$group] as $stored_slug => $stored_value) {
                $stored_slug = sanitize_key($stored_slug);
                if ($stored_slug !== '') {
                    $ct_sanitized[$group][$stored_slug] = (bool) $stored_value;
                }
            }
        }

        // Allowed post types (page has publicly_queryable=false in WP but IS public)
        $internal_post_types = tam_rank_internal_post_types();
        $all_post_types = get_post_types(['public' => true], 'objects');
        foreach ($all_post_types as $slug => $pt) {
            if ($slug === 'attachment') continue;
            if (in_array($slug, $internal_post_types, true)) continue;
            if ($pt->publicly_queryable === false && $slug !== 'page') continue;
            if (isset($raw['post_types'][$slug])) {
                $ct_sanitized['post_types'][$slug] = (bool) $raw['post_types'][$slug];
            } elseif (!array_key_exists($slug, $ct_sanitized['post_types'])) {
                $ct_sanitized['post_types'][$slug] = true;
            }
        }

        // Allowed taxonomies (skip internal ones)
        $internal_taxonomies = ['post_format', 'nav_menu', 'link_category', 'wp_theme', 'wp_template_part_area'];
        $all_taxonomies = get_taxonomies(['public' => true], 'objects');
        foreach ($all_taxonomies as $slug => $tax) {
            if (in_array($slug, $internal_taxonomies, true)) continue;
            if ($tax->publicly_queryable === false) continue;
            if (isset($raw['taxonomies'][$slug])) {
                $ct_sanitized['taxonomies'][$slug] = (bool) $raw['taxonomies'][$slug];
            } elseif (!array_key_exists($slug, $ct_sanitized['taxonomies'])) {
                $ct_sanitized['taxonomies'][$slug] = true;
            }
        }

        return $ct_sanitized;
    }

    /**
     * AJAX handler: toggle a single sitemap content type on/off.
     * Saves immediately without full form submit.
     */
    public function ajax_toggle_sitemap_type()
    {
        check_ajax_referer('tam_rank_sitemap_toggle', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => tamrank__('error_permission_denied', 'You do not have permission for this action.'), 'code' => 'permission_denied'), 403);
        }

        $group   = sanitize_key(wp_unslash($_POST['group'] ?? ''));
        $slug    = sanitize_key(wp_unslash($_POST['slug'] ?? ''));
        $enabled = !empty($_POST['enabled']);

        if (!in_array($group, ['post_types', 'taxonomies'], true) || empty($slug)) {
            wp_send_json_error('Invalid parameters');
        }

        $settings = tam_rank_cached_option('tam_rank_sitemap_settings', []);
        if (!isset($settings['content_types'])) {
            $settings['content_types'] = [];
        }
        if (!isset($settings['content_types'][$group])) {
            $settings['content_types'][$group] = [];
        }
        $settings['content_types'][$group][$slug] = $enabled;
        update_option('tam_rank_sitemap_settings', $settings);

        // Clear all sitemap transients (shared list, also used by the migration write
        // path and the rollback so all three invalidate exactly the same set).
        tam_rank_flush_sitemap_transients();

        // Flush opcache for sitemap so new config is picked up
        if (function_exists('opcache_invalidate')) {
            opcache_invalidate(TAM_RANK_PLUGIN_PATH . 'includes/sitemap.php', true);
        }

        wp_send_json_success(['slug' => $slug, 'group' => $group, 'enabled' => $enabled]);
    }

    /**
     * Sanitize the RSS feed settings.
     *
     * Strict whitelist: never returns raw input. The before/after text is allowed
     * to contain HTML (a link back to the original is the whole point), so it goes
     * through wp_kses_post() rather than sanitize_textarea_field().
     *
     * @param mixed $input Raw input from the settings form.
     * @return array
     */
    public function sanitize_rss_settings($input)
    {
        $input = (array) $input;

        return array(
            'enabled' => ! empty( $input['enabled'] ),
            'before'  => isset( $input['before'] ) ? wp_kses_post( trim( (string) $input['before'] ) ) : '',
            'after'   => isset( $input['after'] ) ? wp_kses_post( trim( (string) $input['after'] ) ) : '',
        );
    }

    // The alt/title template sanitizer used to sit here. It moved to
    // TamRank_Alt_Templates::sanitize_settings() when the "also fill existing
    // media" switch got its own AJAX save: two writing paths, one sanitizer.

    public function dashboard_page()
    {
        // Freemium model: Dashboard is always accessible
        // Show license activation option but allow access to free features
        require_once TAM_RANK_PLUGIN_PATH . 'admin/dashboard.php';
        echo '<div class="tam-dashboard-wrap">';
        TamRank_Dashboard::render_dashboard();
        echo '</div>';
    }

    public function settings_page()
    {
        // Freemium model: Settings page is accessible for basic settings
        // PRO-only tabs will show upgrade messages

        $robots_txt = tam_rank_cached_option('tam_rank_robots_txt', '');
        $sitemap_settings = tam_rank_cached_option('tam_rank_sitemap_settings', array());
        $general_settings = tam_rank_cached_option('tam_rank_general_settings', array());

        $license_manager = new \TamRank\LicenseManager();
        $is_license_active = $license_manager->is_license_active();

        // Get credits info (only if license is active) Dit staat BEWUST vóór get_license_info().
        $credits_info = array('remaining' => 0, 'total' => 0, 'used' => 0);
        if ($is_license_active) {
            $credits_info = $license_manager->get_cached_credits();
        }

        // Get license info
        $license_info = $license_manager->get_license_info();

        // GSC Connector
        $gsc_connector = class_exists('TamRank_GSC_Connector') ? TamRank_GSC_Connector::get_instance() : null;
        $gsc_connected = $gsc_connector && TamRank_GSC_Connector::is_connected();
        $gsc_property = $gsc_connector ? TamRank_GSC_Connector::get_property() : null;
        $gsc_property_display = $gsc_property;
        if ($gsc_property_display && strpos($gsc_property_display, 'sc-domain:') === 0) {
            $gsc_property_display = substr($gsc_property_display, 10);
        }
        $gsc_properties = $gsc_connector ? $gsc_connector->get_cached_properties() : array();
        $gsc_needs_selection = $gsc_connector && $gsc_connector->needs_property_selection();

        if ($gsc_needs_selection && $gsc_connector) {
            $need_fresh_fetch = empty($gsc_properties);
            if (!$need_fresh_fetch && is_array($gsc_properties)) {
                $first = reset($gsc_properties);
                if (!is_array($first) || (!isset($first['siteUrl']) && !isset($first['site_url']))) {
                    $need_fresh_fetch = true;
                }
            }
            if ($need_fresh_fetch) {
                $fetched = $gsc_connector->fetch_properties();
                if (!is_wp_error($fetched) && !empty($fetched)) {
                    $gsc_properties = $fetched;
                    update_option('tam_rank_gsc_properties', $fetched);
                }
            }
        }

        if (get_transient('tam_rank_gsc_connected')) {
            delete_transient('tam_rank_gsc_connected');
            add_settings_error('tam_rank_gsc', 'gsc_connected', tamrank__('gsc_connected_success', 'Google Search Console successfully connected!'), 'success');
        }
        if (get_transient('tam_rank_gsc_select_property')) {
            delete_transient('tam_rank_gsc_select_property');
            add_settings_error('tam_rank_gsc', 'gsc_select_property', tamrank__('gsc_select_property_prompt', 'Connected to Google! Now select a property.'), 'success');
        }
        // Since 1.3.11 the callback refuses to call the site connected when the
        // server does not confirm it. That is a silent redirect back to this
        // screen unless it says what happened.
        $gsc_connect_failed = get_transient('tam_rank_gsc_connect_failed');
        if ($gsc_connect_failed) {
            delete_transient('tam_rank_gsc_connect_failed');
            add_settings_error(
                'tam_rank_gsc',
                'gsc_connect_failed',
                tamrank__('gsc_connect_not_confirmed', 'The connection could not be confirmed with the server, so Search Console has not been switched on. Please try connecting again.')
                    . ' (' . (string) $gsc_connect_failed . ')',
                'error'
            );
        }

        ?>
        <div class="tr-settings-wrap">
            <div class="tr-settings-inner">

                <h1 class="tr-page-title"><?php tamrank_e('settings', 'Settings'); ?></h1>

                <!-- Tab Navigation -->
                <nav class="tr-pill-nav tam-rank-nav">
                    <a href="#general" class="tr-pill is-active"><?php tamrank_e('tab_general', 'General'); ?></a>
                    <a href="#search-appearance" class="tr-pill"><?php tamrank_e('tab_search_appearance', 'Search appearance'); ?></a>
                    <a href="#technical" class="tr-pill"><?php tamrank_e('tab_technical', 'Technical SEO'); ?></a>
                    <a href="#integrations" class="tr-pill"><?php tamrank_e('tab_integrations', 'Integrations'); ?></a>
                    <a href="#ai-assistent" class="tr-pill">
                        <?php tamrank_e('tab_ai_assistant', 'AI Assistant'); ?>
                        <?php if (!tam_rank_can_use_feature('ai_meta_generator')): ?>
                            <span class="tr-badge tr-badge--pro">PRO</span>
                        <?php endif; ?>
                    </a>
                    <a href="#license" class="tr-pill"><?php tamrank_e('tab_license', 'License'); ?></a>
                    <a href="#import-export" class="tr-pill"><?php tamrank_e('import_export', 'Import / Export'); ?></a>
                </nav>

                <form method="post" action="options.php" class="tam-rank-form">
                    <?php settings_fields('tam_rank_settings'); ?>
                    <input type="hidden" name="tam_rank_general_settings[_tamrank_full_toggles]" value="1">

                    <!-- ═══════════════════════════════════════════════════════
                         TAB 1 — Algemeen (#general)
                         ═══════════════════════════════════════════════════════ -->
                    <div id="general" class="tr-tab-panel is-active">

                        <!-- Functionaliteit Card -->
                        <div class="tr-card">
                            <div class="tr-card-header">
                                <div>
                                    <h2 class="tr-card-title"><?php tamrank_e('features', 'Features'); ?></h2>
                                    <p class="tr-card-subtitle">
                                        <?php tamrank_e('features_description', 'Enable or disable TamRank features'); ?></p>
                                </div>
                            </div>
                            <div class="tr-card-body">
                                <!-- SEO Meta Box -->
                                <div class="tr-toggle-row">
                                    <div class="tr-toggle-row__info">
                                        <p class="tr-toggle-row__label"><?php tamrank_e('seo_meta_box', 'SEO Meta Box'); ?></p>
                                        <p class="tr-toggle-row__desc">
                                            <?php tamrank_e('seo_meta_box_description', 'Shows the TamRank SEO meta box when editing posts and pages. Here you can set meta titles, descriptions and focus keywords.'); ?>
                                        </p>
                                    </div>
                                    <label class="tr-toggle-switch">
                                        <input type="hidden" name="tam_rank_general_settings[enable_meta_boxes]" value="0">
                                        <input type="checkbox" id="enable_meta_boxes"
                                            name="tam_rank_general_settings[enable_meta_boxes]" value="1" <?php checked(isset($general_settings['enable_meta_boxes']) ? $general_settings['enable_meta_boxes'] : 1); ?>>
                                        <span class="tr-toggle-track"></span>
                                    </label>
                                </div>

                                <!-- 404 Monitoring -->
                                <div class="tr-toggle-row">
                                    <div class="tr-toggle-row__info">
                                        <p class="tr-toggle-row__label"><?php tamrank_e('404_monitoring', '404 Monitoring'); ?>
                                        </p>
                                        <p class="tr-toggle-row__desc">
                                            <?php tamrank_e('404_monitoring_description', 'Automatically tracks which pages give a 404 error. This way you can detect broken links and set up redirects.'); ?>
                                        </p>
                                    </div>
                                    <label class="tr-toggle-switch">
                                        <input type="hidden" name="tam_rank_general_settings[enable_404_monitoring]" value="0">
                                        <input type="checkbox" id="enable_404_monitoring"
                                            name="tam_rank_general_settings[enable_404_monitoring]" value="1" <?php checked(isset($general_settings['enable_404_monitoring']) ? $general_settings['enable_404_monitoring'] : 1); ?>>
                                        <span class="tr-toggle-track"></span>
                                    </label>
                                </div>

                                <!-- SEO Audit -->
                                <div class="tr-toggle-row">
                                    <div class="tr-toggle-row__info">
                                        <p class="tr-toggle-row__label"><?php tamrank_e('seo_audit', 'SEO Audit'); ?></p>
                                        <p class="tr-toggle-row__desc">
                                            <?php tamrank_e('seo_audit_description', 'Analyze your pages for SEO improvements. Get a score and concrete tips to improve your visibility.'); ?>
                                        </p>
                                    </div>
                                    <label class="tr-toggle-switch">
                                        <input type="hidden" name="tam_rank_general_settings[enable_seo_audit]" value="0">
                                        <input type="checkbox" id="enable_seo_audit"
                                            name="tam_rank_general_settings[enable_seo_audit]" value="1" <?php checked(isset($general_settings['enable_seo_audit']) ? $general_settings['enable_seo_audit'] : 1); ?>>
                                        <span class="tr-toggle-track"></span>
                                    </label>
                                </div>

                                <!-- Redirects -->
                                <div class="tr-toggle-row">
                                    <div class="tr-toggle-row__info">
                                        <p class="tr-toggle-row__label"><?php tamrank_e('redirects', 'Redirects'); ?></p>
                                        <p class="tr-toggle-row__desc">
                                            <?php tamrank_e('redirects_description', 'Manage 301/302/307/410/451 redirects and automatically redirect deleted pages.'); ?>
                                        </p>
                                    </div>
                                    <label class="tr-toggle-switch">
                                        <input type="hidden" name="tam_rank_general_settings[enable_redirects]" value="0">
                                        <input type="checkbox" id="enable_redirects"
                                            name="tam_rank_general_settings[enable_redirects]" value="1" <?php checked(isset($general_settings['enable_redirects']) ? $general_settings['enable_redirects'] : 1); ?>>
                                        <span class="tr-toggle-track"></span>
                                    </label>
                                </div>

                                <!-- Auto-redirect on delete -->
                                <div class="tr-toggle-row">
                                    <div class="tr-toggle-row__info">
                                        <p class="tr-toggle-row__label"><?php tamrank_e('auto_redirect_setting_label', 'Prompt for redirect when deleting a page'); ?></p>
                                        <p class="tr-toggle-row__desc">
                                            <?php tamrank_e('auto_redirect_setting_refresh_note', 'Page refresh required for toggle change to take effect.'); ?>
                                        </p>
                                    </div>
                                    <label class="tr-toggle-switch">
                                        <input type="hidden" name="tam_rank_general_settings[enable_auto_redirect_on_delete]" value="0">
                                        <input type="checkbox" id="enable_auto_redirect_on_delete"
                                            name="tam_rank_general_settings[enable_auto_redirect_on_delete]" value="1" <?php checked(isset($general_settings['enable_auto_redirect_on_delete']) ? $general_settings['enable_auto_redirect_on_delete'] : 1); ?>>
                                        <span class="tr-toggle-track"></span>
                                    </label>
                                </div>

                                <!-- Auto Indexering -->
                                <div class="tr-toggle-row">
                                    <div class="tr-toggle-row__info">
                                        <p class="tr-toggle-row__label"><?php tamrank_e('auto_indexing', 'Auto-indexing'); ?>
                                        </p>
                                        <p class="tr-toggle-row__desc">
                                            <?php tamrank_e('auto_indexing_description', 'Automatically request indexing from Google after publishing or updating a page.'); ?>
                                        </p>
                                    </div>
                                    <label class="tr-toggle-switch">
                                        <input type="hidden" name="tam_rank_general_settings[enable_auto_indexing]" value="0">
                                        <input type="checkbox" id="enable_auto_indexing"
                                            name="tam_rank_general_settings[enable_auto_indexing]" value="1" <?php checked(isset($general_settings['enable_auto_indexing']) ? $general_settings['enable_auto_indexing'] : 0); ?>>
                                        <span class="tr-toggle-track"></span>
                                    </label>
                                </div>

                                <!-- IndexNow -->
                                <div class="tr-toggle-row">
                                    <div class="tr-toggle-row__info">
                                        <p class="tr-toggle-row__label"><?php tamrank_e('indexnow_label', 'IndexNow'); ?></p>
                                        <p class="tr-toggle-row__desc">
                                            <?php tamrank_e('indexnow_description', 'Notify Bing, Yandex, Naver, Seznam, Amazon and Yep the moment you publish or update a page. One submission reaches all of them. Switching this on registers your site with TamRank and publishes a small key file in your site root.'); ?>
                                        </p>
                                        <?php
                                        $indexnow_key_url = class_exists('TamRank_IndexNow') ? TamRank_IndexNow::key_url() : '';
                                        $indexnow_result  = class_exists('TamRank_IndexNow') ? TamRank_IndexNow::get_last_result() : null;
                                        if (!empty($general_settings['enable_indexnow']) && $indexnow_key_url !== ''):
                                            ?>
                                            <p class="tr-toggle-row__desc">
                                                <?php tamrank_e('indexnow_key_file', 'Key file:'); ?>
                                                <a href="<?php echo esc_url($indexnow_key_url); ?>" target="_blank" rel="noopener"><?php echo esc_html($indexnow_key_url); ?></a>
                                            </p>
                                        <?php endif; ?>
                                        <?php
                                        if (!empty($general_settings['enable_indexnow']) && is_array($indexnow_result) && !empty($indexnow_result['message'])):
                                            // The alert variant follows indexnow_status — the verdict of the
                                            // search engines themselves — not the HTTP status of our own API
                                            // call, which answers 200 for a relayed 403 as well.
                                            $indexnow_variants = array(
                                                'ok'            => 'tr-alert--success',
                                                'pending'       => 'tr-alert--info',
                                                'rate_limited'  => 'tr-alert--warning',
                                                'unavailable'   => 'tr-alert--warning',
                                                'no_api_key'    => 'tr-alert--warning',
                                                'key_invalid'   => 'tr-alert--error',
                                                'host_mismatch' => 'tr-alert--error',
                                                'error'         => 'tr-alert--error',
                                            );
                                            $indexnow_state   = isset($indexnow_result['state']) ? (string) $indexnow_result['state'] : 'error';
                                            $indexnow_variant = isset($indexnow_variants[$indexnow_state]) ? $indexnow_variants[$indexnow_state] : 'tr-alert--error';
                                            ?>
                                            <div class="tr-alert <?php echo esc_attr($indexnow_variant); ?>" style="margin-top:var(--tr-space-3);">
                                                <span class="tr-alert-icon" aria-hidden="true">&#8226;</span>
                                                <span data-indexnow-state="<?php echo esc_attr($indexnow_state); ?>"><?php echo esc_html($indexnow_result['message']); ?></span>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    <label class="tr-toggle-switch">
                                        <input type="hidden" name="tam_rank_general_settings[enable_indexnow]" value="0">
                                        <input type="checkbox" id="enable_indexnow"
                                            name="tam_rank_general_settings[enable_indexnow]" value="1" <?php checked(isset($general_settings['enable_indexnow']) ? $general_settings['enable_indexnow'] : 0); ?>>
                                        <span class="tr-toggle-track"></span>
                                    </label>
                                </div>

                                <?php
                                // Only offered while another SEO plugin writes the head: it
                                // is the switch behind tamrank_coexist_output (1.3.12).
                                $coexist_writing = tamrank_coexist_writing_seo_plugins();
                                if (!empty($coexist_writing)):
                                    ?>
                                <!-- Full output next to another SEO plugin -->
                                <div class="tr-toggle-row">
                                    <div class="tr-toggle-row__info">
                                        <p class="tr-toggle-row__label"><?php tamrank_e('coexist_full_output_label', 'Write everything next to another SEO plugin'); ?></p>
                                        <p class="tr-toggle-row__desc">
                                            <?php echo esc_html(sprintf(tamrank__('coexist_full_output_description', 'While %1$s is active, TamRank leaves the title, description, canonical, robots and social tags to it and only adds schema %1$s doesn\'t write. Switch this on to let TamRank write all of it anyway. Search engines then find two answers.'), $coexist_writing[0]['plugin_name'])); ?>
                                        </p>
                                    </div>
                                    <label class="tr-toggle-switch">
                                        <input type="hidden" name="tam_rank_general_settings[coexist_full_output]" value="0">
                                        <input type="checkbox" id="coexist_full_output"
                                            name="tam_rank_general_settings[coexist_full_output]" value="1" <?php checked(!empty($general_settings['coexist_full_output'])); ?>>
                                        <span class="tr-toggle-track"></span>
                                    </label>
                                </div>
                                <?php endif; ?>

                                <!-- Change Tracking toggle — rendered by PRO (cluster 14 strip) -->
                                <?php
                                /** Fires inside the General settings toggle group. */
                                do_action('tamrank_settings_change_tracking_toggle', $general_settings);
                                ?>

                            </div>
                        </div>

                        <?php
                        // --- Content Types: detect custom types ---
                        $ct_config = TamRank_Content_Type_Config::get_config();
                        $ct_general = $ct_config['general'];
                        $builtin_taxonomies = ['category', 'post_tag'];
                        $builtin_post_types = ['post', 'page'];
                        $ct_internal_tax = ['post_format', 'nav_menu', 'link_category', 'wp_theme', 'wp_template_part_area'];

                        $all_taxonomies = get_taxonomies(['public' => true], 'objects');
                        $custom_taxonomies = [];
                        $builtin_tax_list = [];
                        foreach ($all_taxonomies as $tax_slug => $tax) {
                            if (in_array($tax_slug, $ct_internal_tax, true)) continue;
                            if ($tax->publicly_queryable === false) continue;
                            if (!in_array($tax_slug, $builtin_taxonomies, true)) {
                                $custom_taxonomies[$tax_slug] = $tax;
                            } else {
                                $builtin_tax_list[$tax_slug] = $tax;
                            }
                        }

                        $internal_post_types = tam_rank_internal_post_types();
                        $all_post_types = get_post_types(['public' => true], 'objects');
                        $custom_post_types = [];
                        $builtin_pt_list = [];
                        foreach ($all_post_types as $pt_slug => $pt) {
                            if ($pt_slug === 'attachment') continue;
                            if (in_array($pt_slug, $internal_post_types, true)) continue;
                            if ($pt->publicly_queryable === false && $pt_slug !== 'page') continue;
                            if (!in_array($pt_slug, $builtin_post_types, true)) {
                                $custom_post_types[$pt_slug] = $pt;
                            } else {
                                $builtin_pt_list[$pt_slug] = $pt;
                            }
                        }

                        $has_custom_types = !empty($custom_taxonomies) || !empty($custom_post_types);
                        $ct_expanded = !empty($general_settings['show_content_types']);

                        // Per-row "noindex" flag (1.3.14). A taken-over
                        // "noindex tags" must be visible and undoable, so the
                        // card also shows on a site without custom types once
                        // any row carries the flag.
                        $ct_any_noindex = false;
                        foreach (array('post_types', 'taxonomies') as $ct_group) {
                            if (empty($ct_general[$ct_group]) || !is_array($ct_general[$ct_group])) {
                                continue;
                            }
                            foreach ($ct_general[$ct_group] as $ct_row) {
                                if (is_array($ct_row) && !empty($ct_row['noindex'])) {
                                    $ct_any_noindex = true;
                                }
                            }
                        }
                        if ($ct_any_noindex) {
                            $ct_expanded = true;
                        }
                        $tr_ct_noindex_control = function ($group, $slug) use ($ct_general) {
                            $on   = !empty($ct_general[$group][$slug]['noindex']);
                            $name = 'tam_rank_general_settings[content_types][' . $group . '][' . $slug . '][noindex]';
                            ?>
                            <label class="tr-ct-noindex" data-tr-tooltip="<?php echo esc_attr(tamrank__('ct_noindex_tooltip', 'Search engines leave these pages out of their results. Links on them are still followed. A page or term with its own robots setting keeps that.')); ?>">
                                <input type="hidden" name="<?php echo esc_attr($name); ?>" value="0">
                                <input type="checkbox" class="tr-check" name="<?php echo esc_attr($name); ?>" value="1" <?php checked($on); ?>>
                                <span><?php tamrank_e('ct_noindex_label', 'noindex'); ?></span>
                            </label>
                            <?php
                        };
                        ?>

                        <?php if ($has_custom_types || $ct_any_noindex) : ?>
                        <!-- Content Types Card -->
                        <div class="tr-card">
                            <div class="tr-card-header" style="display:flex;align-items:center;justify-content:space-between;">
                                <div>
                                    <h2 class="tr-card-title"><?php tamrank_e('content_types', 'Content Types'); ?></h2>
                                    <p class="tr-card-subtitle">
                                        <?php tamrank_e('content_types_desc_toggle', 'Configure which content types are included in SEO audit and sitemap. By default only posts and pages are active.'); ?>
                                    </p>
                                </div>
                                <label class="tr-toggle-switch">
                                    <input type="hidden" name="tam_rank_general_settings[show_content_types]" value="0">
                                    <input type="checkbox" id="tr-ct-toggle"
                                        name="tam_rank_general_settings[show_content_types]" value="1"
                                        <?php checked($ct_expanded); ?>>
                                    <span class="tr-toggle-track"></span>
                                </label>
                            </div>
                            <div class="tr-card-body" id="tr-ct-body" <?php echo $ct_expanded ? '' : 'hidden'; ?>>

                                <?php foreach ($builtin_tax_list as $tax_slug => $tax) :
                                    $tax_general = isset($ct_general['taxonomies'][$tax_slug]) ? $ct_general['taxonomies'][$tax_slug] : ['seo_fields' => true, 'audit' => true];
                                    $tax_enabled = !empty($tax_general['seo_fields']);
                                ?>
                                <div class="tr-toggle-row">
                                    <div class="tr-toggle-row__info">
                                        <p class="tr-toggle-row__label"><?php echo esc_html($tax->label); ?></p>
                                        <p class="tr-toggle-row__desc"><?php echo esc_html(sprintf(tamrank__('tax_seo_desc', 'SEO fields and audit for %s'), strtolower($tax->label))); ?></p>
                                    </div>
                                    <?php $tr_ct_noindex_control('taxonomies', $tax_slug); ?>
                                    <label class="tr-toggle-switch">
                                        <input type="hidden" name="tam_rank_general_settings[content_types][taxonomies][<?php echo esc_attr($tax_slug); ?>][seo_fields]" value="0">
                                        <input type="checkbox"
                                            name="tam_rank_general_settings[content_types][taxonomies][<?php echo esc_attr($tax_slug); ?>][seo_fields]"
                                            value="1"
                                            <?php checked($tax_enabled); ?>>
                                        <span class="tr-toggle-track"></span>
                                    </label>
                                </div>
                                <?php endforeach; ?>

                                <!-- Post Types (built-in) -->
                                <p class="tr-content-group__label" style="margin-top: var(--tr-space-4)"><?php tamrank_e('post_types', 'Post Types'); ?></p>
                                <?php foreach ($builtin_pt_list as $pt_slug => $pt) :
                                    $pt_general = isset($ct_general['post_types'][$pt_slug]) ? $ct_general['post_types'][$pt_slug] : ['audit' => true];
                                    $pt_audit_on = !empty($pt_general['audit']);
                                ?>
                                <div class="tr-toggle-row">
                                    <div class="tr-toggle-row__info">
                                        <p class="tr-toggle-row__label"><?php echo esc_html($pt->label); ?></p>
                                        <p class="tr-toggle-row__desc"><?php tamrank_e('post_type_audit_desc', 'SEO audit for this post type'); ?></p>
                                    </div>
                                    <?php $tr_ct_noindex_control('post_types', $pt_slug); ?>
                                    <label class="tr-toggle-switch">
                                        <input type="hidden" name="tam_rank_general_settings[content_types][post_types][<?php echo esc_attr($pt_slug); ?>][audit]" value="0">
                                        <input type="checkbox"
                                            name="tam_rank_general_settings[content_types][post_types][<?php echo esc_attr($pt_slug); ?>][audit]"
                                            value="1"
                                            <?php checked($pt_audit_on); ?>>
                                        <span class="tr-toggle-track"></span>
                                    </label>
                                </div>
                                <?php endforeach; ?>

                                <!-- Custom types -->
                                <?php if (!empty($custom_taxonomies)) : ?>
                                <p class="tr-content-group__label" style="margin-top: var(--tr-space-4)"><?php tamrank_e('custom_taxonomies', 'Custom Taxonomies'); ?></p>
                                <?php foreach ($custom_taxonomies as $tax_slug => $tax) :
                                    $tax_general = isset($ct_general['taxonomies'][$tax_slug]) ? $ct_general['taxonomies'][$tax_slug] : ['seo_fields' => true, 'audit' => true];
                                    $tax_seo_on = !empty($tax_general['seo_fields']);
                                ?>
                                <div class="tr-toggle-row">
                                    <div class="tr-toggle-row__info">
                                        <p class="tr-toggle-row__label"><?php echo esc_html($tax->label); ?></p>
                                        <p class="tr-toggle-row__desc"><?php echo esc_html(sprintf(tamrank__('tax_seo_desc', 'SEO fields and audit for %s'), strtolower($tax->label))); ?></p>
                                    </div>
                                    <?php $tr_ct_noindex_control('taxonomies', $tax_slug); ?>
                                    <label class="tr-toggle-switch">
                                        <input type="hidden" name="tam_rank_general_settings[content_types][taxonomies][<?php echo esc_attr($tax_slug); ?>][seo_fields]" value="0">
                                        <input type="checkbox"
                                            name="tam_rank_general_settings[content_types][taxonomies][<?php echo esc_attr($tax_slug); ?>][seo_fields]"
                                            value="1"
                                            <?php checked($tax_seo_on); ?>>
                                        <span class="tr-toggle-track"></span>
                                    </label>
                                </div>
                                <?php endforeach; ?>
                                <?php endif; ?>

                                <?php if (!empty($custom_post_types)) : ?>
                                <p class="tr-content-group__label" style="margin-top: var(--tr-space-4)"><?php tamrank_e('custom_post_types', 'Custom Post Types'); ?></p>
                                <?php foreach ($custom_post_types as $pt_slug => $pt) :
                                    $pt_general = isset($ct_general['post_types'][$pt_slug]) ? $ct_general['post_types'][$pt_slug] : ['audit' => true];
                                    $pt_audit_on = !empty($pt_general['audit']);
                                ?>
                                <div class="tr-toggle-row">
                                    <div class="tr-toggle-row__info">
                                        <p class="tr-toggle-row__label"><?php echo esc_html($pt->label); ?></p>
                                        <p class="tr-toggle-row__desc"><?php tamrank_e('post_type_audit_desc', 'SEO audit for this post type'); ?></p>
                                    </div>
                                    <?php $tr_ct_noindex_control('post_types', $pt_slug); ?>
                                    <label class="tr-toggle-switch">
                                        <input type="hidden" name="tam_rank_general_settings[content_types][post_types][<?php echo esc_attr($pt_slug); ?>][audit]" value="0">
                                        <input type="checkbox"
                                            name="tam_rank_general_settings[content_types][post_types][<?php echo esc_attr($pt_slug); ?>][audit]"
                                            value="1"
                                            <?php checked($pt_audit_on); ?>>
                                        <span class="tr-toggle-track"></span>
                                    </label>
                                </div>
                                <?php endforeach; ?>
                                <?php endif; ?>

                            </div>
                        </div>

                        <?php ob_start(); ?>
                        document.getElementById('tr-ct-toggle').addEventListener('change', function() {
                            document.getElementById('tr-ct-body').hidden = !this.checked;
                        });
                        <?php wp_add_inline_script('tam-rank-admin', ob_get_clean()); ?>
                        <?php endif; ?>

                        <!-- Taal & Regio Card -->
                        <div class="tr-card">
                            <div class="tr-card-header">
                                <div>
                                    <h2 class="tr-card-title"><?php tamrank_e('language_region', 'Language & Region'); ?></h2>
                                    <p class="tr-card-subtitle">
                                        <?php tamrank_e('language_region_desc', 'Default language for analyses, suggestions and reports'); ?>
                                    </p>
                                </div>
                            </div>
                            <div class="tr-card-body">
                                <div class="tr-toggle-row" style="align-items: flex-start;">
                                    <div class="tr-toggle-row__info">
                                        <p class="tr-toggle-row__label"><?php tamrank_e('language', 'Language'); ?></p>
                                        <p class="tr-toggle-row__desc">
                                            <?php tamrank_e('language_description', 'Sets the language of the TamRank interface'); ?>
                                        </p>
                                    </div>
                                    <select id="tam_rank_language" name="tam_rank_general_settings[language]" class="tr-select"
                                        style="width: 220px; flex-shrink: 0;">
                                        <?php
                                        $current_language = isset($general_settings['language']) ? $general_settings['language'] : 'en';
                                        $available_languages = function_exists('tamrank_get_available_languages') ? tamrank_get_available_languages() : array('en' => 'English');
                                        foreach ($available_languages as $code => $name) {
                                            printf(
                                                '<option value="%s" %s>%s</option>',
                                                esc_attr($code),
                                                selected($current_language, $code, false),
                                                esc_html($name)
                                            );
                                        }
                                        ?>
                                    </select>
                                </div>
                            </div>
                        </div>

                    </div><!-- /general -->

                    <!-- ═══════════════════════════════════════════════════════
                         TAB 2 — Integraties (#integrations)
                         ═══════════════════════════════════════════════════════ -->
                    <div id="integrations" class="tr-tab-panel">

                        <!-- Google Search Console Connection Card (Stepped Card v2) -->
                        <?php
                        // Property mismatch detection (reused across states)
                        $property_mismatch = false;
                        $current_host_normalized = '';
                        if ($gsc_connected && $gsc_property) {
                            $current_site_url = site_url();
                            $current_host = wp_parse_url($current_site_url, PHP_URL_HOST);
                            $property_to_check = $gsc_property;
                            if (strpos($property_to_check, 'sc-domain:') === 0) {
                                $property_to_check = substr($property_to_check, 10);
                            }
                            $property_host = (strpos($property_to_check, '://') !== false)
                                ? wp_parse_url($property_to_check, PHP_URL_HOST)
                                : $property_to_check;
                            $current_host_normalized = preg_replace('/^www\./i', '', $current_host);
                            $property_host_normalized = preg_replace('/^www\./i', '', $property_host);
                            $property_mismatch = ($current_host_normalized !== $property_host_normalized);
                        }

                        // Determine badge
                        $gsc_badge_class = 'tr-badge--inactive';
                        $gsc_badge_text  = tamrank__('not_connected', 'Not connected');
                        if ($gsc_connected && $gsc_property && $property_mismatch) {
                            $gsc_badge_class = 'tr-badge--warning';
                            $gsc_badge_text  = tamrank__('gsc_mismatch_badge', 'Mismatch');
                        } elseif ($gsc_connected && $gsc_property) {
                            $gsc_badge_class = 'tr-badge--connected';
                            $gsc_badge_text  = tamrank__('connected', 'Connected');
                        } elseif ($gsc_needs_selection) {
                            $gsc_badge_class = 'tr-badge--warning';
                            $gsc_badge_text  = tamrank__('needs_setup', 'Select property');
                        }

                        // Disconnect URL (reused)
                        $gsc_disconnect_url = wp_nonce_url(add_query_arg(array('action' => 'tam_rank_gsc_disconnect', 'page' => 'tam-rank-settings'), admin_url('admin.php')), 'tam_rank_gsc_disconnect');
                        ?>
                        <div class="tr-connection-card">
                            <!-- Header — constant across all states -->
                            <div class="tr-connection-header">
                                <div class="tr-connection-icon">G</div>
                                <div>
                                    <p class="tr-connection-name">Google Search Console</p>
                                    <p class="tr-connection-desc"><?php tamrank_e('gsc_description', 'View clicks, impressions, CTR and average position directly in your dashboard.'); ?></p>
                                </div>
                                <div class="tr-card-header-right">
                                    <span class="tr-badge <?php echo esc_attr($gsc_badge_class); ?>"><span class="tr-badge-dot"></span> <?php echo esc_html($gsc_badge_text); ?></span>
                                </div>
                            </div>

                            <?php if ($gsc_connected && $gsc_property && !$property_mismatch): ?>
                                <!-- State 4: Connected, correct property -->
                                <div class="tr-card-body">
                                    <div class="tr-connected-row" id="tam_gsc_connected_row">
                                        <div class="tr-connected-property">
                                            <span class="dot"></span>
                                            <span><?php echo esc_html($gsc_property_display); ?></span>
                                        </div>
                                        <div class="tr-connected-actions">
                                            <button type="button" id="tam_gsc_change_property" class="tr-btn tr-btn--ghost"><?php tamrank_e('gsc_change_property', 'Change'); ?></button>
                                            <span class="tr-action-sep">|</span>
                                            <a href="<?php echo esc_url($gsc_disconnect_url); ?>" class="tr-btn tr-btn--ghost tr-btn--danger" data-tr-confirm="<?php echo esc_attr(tamrank__('gsc_disconnect_confirm', 'Are you sure you want to disconnect?')); ?>" data-tr-confirm-title="<?php echo esc_attr(tamrank__('gsc_disconnect_title', 'Disconnect Search Console?')); ?>" data-tr-confirm-label="<?php echo esc_attr(tamrank__('gsc_disconnect_link', 'Disconnect')); ?>" data-tr-confirm-variant="danger"><?php tamrank_e('gsc_disconnect_link', 'Disconnect'); ?></a>
                                        </div>
                                    </div>

                                    <!-- State 4b: Change property form (hidden, toggled via JS) -->
                                    <div id="tam_gsc_property_form" class="tr-advanced-content">
                                        <?php
                                        $change_properties = $gsc_connector ? $gsc_connector->fetch_properties() : array();
                                        if (!is_wp_error($change_properties) && !empty($change_properties)):
                                        ?>
                                        <div class="tr-property-select">
                                            <select class="tr-select tam-gsc-property-select">
                                                <?php foreach ($change_properties as $prop):
                                                    $prop_url = $prop['siteUrl'] ?? $prop['site_url'] ?? '';
                                                    if (empty($prop_url)) continue;
                                                    $selected_attr = ($prop_url === $gsc_property) ? 'selected' : '';
                                                    $prop_display = (strpos($prop_url, 'sc-domain:') === 0) ? substr($prop_url, 10) : $prop_url;
                                                ?>
                                                    <option value="<?php echo esc_attr($prop_url); ?>" <?php echo esc_attr($selected_attr); ?>><?php echo esc_html($prop_display); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <div class="tam-gsc-message tr-alert" hidden></div>
                                            <div class="tr-select-actions">
                                                <a href="<?php echo esc_url($gsc_disconnect_url); ?>" class="tr-btn tr-btn--ghost tr-btn--danger" data-tr-confirm="<?php echo esc_attr(tamrank__('gsc_disconnect_confirm', 'Are you sure you want to disconnect?')); ?>" data-tr-confirm-title="<?php echo esc_attr(tamrank__('gsc_disconnect_title', 'Disconnect Search Console?')); ?>" data-tr-confirm-label="<?php echo esc_attr(tamrank__('gsc_disconnect_link', 'Disconnect')); ?>" data-tr-confirm-variant="danger"><?php tamrank_e('gsc_disconnect_link', 'Disconnect'); ?></a>
                                                <button type="button" id="tam_gsc_cancel_change" class="tr-btn tr-btn--ghost"><?php tamrank_e('cancel', 'Cancel'); ?></button>
                                                <button type="button" class="tr-btn tr-btn--primary tam-gsc-save-property" data-label="<?php echo esc_attr(tamrank__('gsc_save_property', 'Save')); ?>"><?php tamrank_e('gsc_save_property', 'Save'); ?></button>
                                            </div>
                                        </div>
                                        <?php else: ?>
                                            <p class="tr-select-hint"><?php tamrank_e('gsc_no_other_properties', 'No other properties available.'); ?></p>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="tr-connected-footer">
                                    <span class="tr-connected-footer__sync"><?php tamrank_e('gsc_data_syncs', 'Data syncs daily'); ?></span>
                                    <a href="<?php echo esc_url(admin_url('admin.php?page=tam-rank-dashboard')); ?>"><?php tamrank_e('gsc_go_to_dashboard', 'Go to Dashboard'); ?> &rarr;</a>
                                </div>

                            <?php elseif ($gsc_connected && $gsc_property && $property_mismatch): ?>
                                <!-- State 5: Connected, wrong property -->
                                <div class="tr-card-body" style="display:flex;flex-direction:column;gap:var(--tr-space-4);">
                                    <div class="tr-mismatch-row">
                                        <span class="dot"></span>
                                        <span class="tr-mismatch-property"><?php echo esc_html($gsc_property_display); ?></span>
                                        <span class="tr-mismatch-hint"><?php printf(esc_html(tamrank__('gsc_mismatch_expected', 'Expected: %s')), esc_html($current_host_normalized)); ?></span>
                                    </div>
                                    <div class="tr-alert tr-alert--warning">
                                        <span class="tr-alert-icon" aria-hidden="true"><svg width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495z"/><line x1="10" y1="8" x2="10" y2="12"/><line x1="10" y1="15" x2="10" y2="15"/></svg></span>
                                        <div class="tr-alert-content">
                                            <span><?php tamrank_e('gsc_mismatch_desc', "This property doesn't match your site domain. Select the correct property below to receive accurate data."); ?></span>
                                        </div>
                                    </div>
                                    <?php
                                    $mismatch_properties = $gsc_connector ? $gsc_connector->fetch_properties() : array();
                                    // Disconnect is a local-only action and must stay reachable even when
                                    // the property list fails to load — otherwise a failed fetch locks the
                                    // user out of the one action that recovers a broken/mismatched connection.
                                    $mismatch_has_props = !is_wp_error($mismatch_properties) && !empty($mismatch_properties);
                                    ?>
                                    <div class="tr-property-select">
                                        <?php if ($mismatch_has_props): ?>
                                        <select class="tr-select tam-gsc-property-select">
                                            <option value=""><?php tamrank_e('gsc_select_placeholder', 'Select a property...'); ?></option>
                                            <?php foreach ($mismatch_properties as $prop):
                                                $prop_url = $prop['siteUrl'] ?? $prop['site_url'] ?? '';
                                                if (empty($prop_url)) continue;
                                                $selected_attr = ($prop_url === $gsc_property) ? 'selected' : '';
                                                $prop_display = (strpos($prop_url, 'sc-domain:') === 0) ? substr($prop_url, 10) : $prop_url;
                                            ?>
                                                <option value="<?php echo esc_attr($prop_url); ?>" <?php echo esc_attr($selected_attr); ?>><?php echo esc_html($prop_display); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <?php else: ?>
                                        <p class="tr-select-hint"><?php tamrank_e('gsc_properties_load_error', 'Could not load your Search Console properties. Disconnect and reconnect to try again.'); ?></p>
                                        <?php endif; ?>
                                        <div class="tam-gsc-message tr-alert" hidden></div>
                                        <div class="tr-select-actions">
                                            <a href="<?php echo esc_url($gsc_disconnect_url); ?>" class="tr-btn tr-btn--ghost tr-btn--danger" data-tr-confirm="<?php echo esc_attr(tamrank__('gsc_disconnect_confirm', 'Are you sure you want to disconnect?')); ?>" data-tr-confirm-title="<?php echo esc_attr(tamrank__('gsc_disconnect_title', 'Disconnect Search Console?')); ?>" data-tr-confirm-label="<?php echo esc_attr(tamrank__('gsc_disconnect_link', 'Disconnect')); ?>" data-tr-confirm-variant="danger"><?php tamrank_e('gsc_disconnect_link', 'Disconnect'); ?></a>
                                            <?php if ($mismatch_has_props): ?>
                                            <button type="button" class="tr-btn tr-btn--primary tam-gsc-save-property" data-label="<?php echo esc_attr(tamrank__('gsc_save_property', 'Save')); ?>"><?php tamrank_e('gsc_save_property', 'Save'); ?></button>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>

                            <?php elseif ($gsc_needs_selection): ?>
                                <!-- State 3: Property selection (after OAuth) -->
                                <div class="tr-card-body">
                                    <div class="tr-alert tr-alert--success" style="margin-bottom:var(--tr-space-5);">
                                        <span class="tr-alert-icon">&#10003;</span>
                                        <span><?php tamrank_e('gsc_select_property', 'Google account connected. Select the property for this site.'); ?></span>
                                    </div>
                                    <div class="tr-property-select">
                                        <select class="tr-select tam-gsc-property-select">
                                            <option value=""><?php tamrank_e('gsc_select_placeholder', 'Select a property...'); ?></option>
                                            <?php foreach ($gsc_properties as $property):
                                                if (!is_array($property)) continue;
                                                $site_url = $property['siteUrl'] ?? $property['site_url'] ?? null;
                                                if (empty($site_url)) continue;
                                                $site_url_display = (strpos($site_url, 'sc-domain:') === 0) ? substr($site_url, 10) : $site_url;
                                            ?>
                                                <option value="<?php echo esc_attr($site_url); ?>"><?php echo esc_html($site_url_display); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <p class="tr-select-hint"><?php tamrank_e('gsc_select_hint', "Choose the property that matches this website's domain."); ?></p>
                                        <div class="tam-gsc-message tr-alert" hidden></div>
                                        <div class="tr-select-actions">
                                            <button type="button" class="tr-btn tr-btn--primary tam-gsc-save-property" data-label="<?php echo esc_attr(tamrank__('gsc_confirm_selection', 'Confirm')); ?>"><?php tamrank_e('gsc_confirm_selection', 'Confirm'); ?></button>
                                        </div>
                                    </div>
                                </div>

                            <?php elseif ($gsc_connector): ?>
                                <!-- State 2: PRO, not connected -->
                                <?php
                                // No network call on render. Registration + the VPS auth-URL
                                // fetch run only after the user clicks Connect, in the
                                // nonce-verified handle_connect() handler (wp.org guideline 7).
                                $gsc_connect_url = wp_nonce_url(
                                    admin_url('admin.php?page=tam-rank-settings&action=tam_rank_gsc_connect'),
                                    'tam_rank_gsc_connect_init'
                                );
                                $gsc_connect_error = get_transient('tam_rank_gsc_connect_error');
                                if ($gsc_connect_error) {
                                    delete_transient('tam_rank_gsc_connect_error');
                                }
                                ?>
                                <?php
                                // Ownership-proof verification failure gets its own
                                // calm, actionable notice (reuses the warning-alert
                                // component). Any other connect error keeps the
                                // generic error + promo + connect button.
                                $gsc_verify_failed = $gsc_connect_error && (($gsc_connect_error['code'] ?? '') === 'verify_failed');

                                // An address the handshake cannot accept (http, a
                                // subfolder, another port) is known before any click:
                                // explain it instead of offering a button that fails.
                                // Only without a key, because a site that already has
                                // one never runs the handshake again. No request here.
                                $gsc_site_url_problem = null;
                                if (!$gsc_verify_failed && class_exists('\\TamRank\\LicenseManager') && '' === (string) get_option('tam_rank_api_key', '')) {
                                    $gsc_site_url_problem = ( new \TamRank\LicenseManager() )->site_url_problem();
                                }
                                if (!$gsc_site_url_problem && $gsc_connect_error && (($gsc_connect_error['code'] ?? '') === 'site_url_unsupported')) {
                                    $gsc_site_url_problem = new \WP_Error('site_url_unsupported', (string) ($gsc_connect_error['msg'] ?? ''));
                                }
                                ?>
                                <div class="tr-card-body tr-connect-body">
                                    <?php if ($gsc_verify_failed):
                                        $vf_data   = (isset($gsc_connect_error['data']) && is_array($gsc_connect_error['data'])) ? $gsc_connect_error['data'] : array();
                                        $vf_url     = !empty($vf_data['checked_url']) ? $vf_data['checked_url'] : home_url('/.well-known/tamrank-challenge.txt');
                                        $vf_code    = !empty($vf_data['reason']) ? $vf_data['reason'] : 'unreachable';
                                        $vf_reasons = array(
                                            'timeout'        => tamrank__('gsc_verify_reason_timeout', 'The page could not be reached from outside (timeout).'),
                                            'unreachable'    => tamrank__('gsc_verify_reason_unreachable', 'The page could not be reached from outside.'),
                                            'non_200'        => tamrank__('gsc_verify_reason_non200', 'The page did not load correctly from outside.'),
                                            'redirect'       => tamrank__('gsc_verify_reason_redirect', 'The page redirected, which we cannot follow for security.'),
                                            'nonce_mismatch' => tamrank__('gsc_verify_reason_mismatch', 'The verification value did not match. Please try again.'),
                                        );
                                        $vf_reason = isset($vf_reasons[$vf_code]) ? $vf_reasons[$vf_code] : $vf_reasons['unreachable'];
                                    ?>
                                        <div class="tr-alert tr-alert--warning tr-alert--structured">
                                            <span class="tr-alert__icon" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg></span>
                                            <div class="tr-alert__content">
                                                <p class="tr-alert__title"><?php tamrank_e('gsc_verify_failed', "We couldn't verify your site"); ?></p>
                                                <p class="tr-alert__desc"><?php tamrank_e('gsc_verify_failed_desc', "Before connecting, TamRank places a short, one-time verification file on your site and checks it from our servers. This time we couldn't reach it — usually a firewall, security plugin or staging setup blocking outside requests."); ?></p>
                                                <div class="tr-verify-detail">
                                                    <div class="tr-verify-detail__row"><span class="tr-verify-detail__k"><?php tamrank_e('gsc_verify_checked', 'We checked'); ?></span><span class="tr-verify-detail__v"><code><?php echo esc_html($vf_url); ?></code></span></div>
                                                    <div class="tr-verify-detail__row"><span class="tr-verify-detail__k"><?php tamrank_e('gsc_verify_reason', 'Reason'); ?></span><span class="tr-verify-detail__v"><?php echo esc_html($vf_reason); ?></span></div>
                                                </div>
                                                <div class="tr-verify-actions">
                                                    <a href="<?php echo esc_url($gsc_connect_url); ?>" class="tr-btn tr-btn--primary">
                                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/></svg>
                                                        <?php tamrank_e('gsc_verify_try_again', 'Try again'); ?>
                                                    </a>
                                                    <span class="tr-verify-hint"><?php
                                                        printf(
                                                            wp_kses(tamrank__('gsc_verify_support', "Still not working? %s and we'll connect your site manually."), array('a' => array('href' => array(), 'target' => array(), 'rel' => array()))),
                                                            '<a href="https://tamrank.com/contact/" target="_blank" rel="noopener">' . esc_html(tamrank__('gsc_verify_contact', 'Contact support')) . '</a>'
                                                        );
                                                    ?></span>
                                                </div>
                                            </div>
                                        </div>
                                    <?php elseif ($gsc_site_url_problem): ?>
                                        <p><?php tamrank_e('gsc_connect_promo', 'Connect your Search Console to see live performance data for your site: clicks, impressions, CTR and average position.'); ?></p>
                                        <div class="tr-alert tr-alert--warning tr-alert--structured">
                                            <span class="tr-alert__icon" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg></span>
                                            <div class="tr-alert__content">
                                                <p class="tr-alert__title"><?php tamrank_e('site_url_unsupported_title', 'This site cannot be connected yet'); ?></p>
                                                <p class="tr-alert__desc"><?php echo esc_html($gsc_site_url_problem->get_error_message()); ?></p>
                                                <div class="tr-verify-actions">
                                                    <span class="tr-verify-hint"><?php
                                                        printf(
                                                            wp_kses(tamrank__('gsc_verify_support', "Still not working? %s and we'll connect your site manually."), array('a' => array('href' => array(), 'target' => array(), 'rel' => array()))),
                                                            '<a href="https://tamrank.com/contact/" target="_blank" rel="noopener">' . esc_html(tamrank__('gsc_verify_contact', 'Contact support')) . '</a>'
                                                        );
                                                    ?></span>
                                                </div>
                                            </div>
                                        </div>
                                    <?php else: ?>
                                        <p><?php tamrank_e('gsc_connect_promo', 'Connect your Search Console to see live performance data for your site: clicks, impressions, CTR and average position.'); ?></p>
                                        <?php if ($gsc_connect_error): ?>
                                            <div class="tr-alert tr-alert--error">
                                                <span class="tr-alert-icon">!</span>
                                                <span>
                                                    <strong><?php tamrank_e('gsc_auth_error', 'Could not initialize Google connection.'); ?></strong>
                                                    <?php if (!empty($gsc_connect_error['msg']) && $gsc_connect_error['msg'] !== ($gsc_connect_error['code'] ?? '')): ?>
                                                        <br><small><?php echo esc_html($gsc_connect_error['msg']); ?></small>
                                                    <?php elseif (!empty($gsc_connect_error['code'])): ?>
                                                        <br><small><code><?php echo esc_html($gsc_connect_error['code']); ?></code></small>
                                                    <?php endif; ?>
                                                </span>
                                            </div>
                                        <?php endif; ?>
                                        <div>
                                            <a href="<?php echo esc_url($gsc_connect_url); ?>" class="tr-btn tr-btn--primary">
                                                <svg width="16" height="16" viewBox="0 0 48 48" fill="none"><path d="M43.611 20.083H42V20H24v8h11.303c-1.649 4.657-6.08 8-11.303 8-6.627 0-12-5.373-12-12s5.373-12 12-12c3.059 0 5.842 1.154 7.961 3.039l5.657-5.657C34.046 6.053 29.268 4 24 4 12.955 4 4 12.955 4 24s8.955 20 20 20 20-8.955 20-20c0-1.341-.138-2.65-.389-3.917z" fill="white"/></svg>
                                                <?php tamrank_e('gsc_connect_btn', 'Connect with Google'); ?>
                                            </a>
                                            <a href="https://tamrank.com/privacy-policy/" class="tr-gsc-privacy-link" target="_blank" rel="noopener"><?php tamrank_e('privacy_policy', 'Privacy policy'); ?></a>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <?php
                        /** PRO seam — GA4 conversion connection card. */
                        do_action('tamrank_settings_ga4_connect', $gsc_connected);
                        ?>

                        <!-- Unified GSC property selection JS (deduplicated) -->
                        <?php ob_start(); ?>
                        jQuery(document).ready(function($) {
                            // State 4 → 4b: toggle change form
                            $(document).on('click', '#tam_gsc_change_property', function() {
                                $('#tam_gsc_property_form').addClass('is-open');
                                $('#tam_gsc_connected_row .tr-connected-actions').hide();
                            });
                            $(document).on('click', '#tam_gsc_cancel_change', function() {
                                $('#tam_gsc_property_form').removeClass('is-open');
                                $('#tam_gsc_connected_row .tr-connected-actions').show();
                                $('.tam-gsc-message').hide();
                            });

                            // Unified property save (works for State 3, 4b, and 5)
                            $(document).on('click', '.tam-gsc-save-property', function() {
                                var $btn = $(this);
                                var $container = $btn.closest('.tr-property-select');
                                var $select = $container.find('select');
                                var $msg = $container.find('.tam-gsc-message');
                                var property = $select.val();

                                if (!property) {
                                    $msg.removeClass('tr-alert--success').addClass('tr-alert--error')
                                        .html('<span class="tr-alert-icon">!</span><span><?php echo esc_js(tamrank__('gsc_select_property_error', 'Please select a property.')); ?></span>')
                                        .removeAttr('hidden').show();
                                    return;
                                }

                                $btn.prop('disabled', true).text('<?php echo esc_js(tamrank__('saving', 'Saving...')); ?>');
                                $msg.hide();

                                $.ajax({
                                    url: ajaxurl,
                                    type: 'POST',
                                    data: {
                                        action: 'tamrank_gsc_select_property',
                                        property: property,
                                        nonce: '<?php echo esc_js(wp_create_nonce('tamrank_gsc_select_property_ajax')); ?>'
                                    },
                                    success: function(response) {
                                        if (response.success) {
                                            $msg.removeClass('tr-alert--error').addClass('tr-alert--success')
                                                .html('<span class="tr-alert-icon">&#10003;</span><span>' + (response.data.message || '<?php echo esc_js(tamrank__('gsc_property_saved', 'Property saved!')); ?>') + '</span>')
                                                .removeAttr('hidden').show();
                                            setTimeout(function() { location.reload(); }, 1000);
                                        } else {
                                            $msg.removeClass('tr-alert--success').addClass('tr-alert--error')
                                                .html('<span class="tr-alert-icon">!</span><span>' + (response.data.message || '<?php echo esc_js(tamrank__('gsc_property_error', 'An error occurred.')); ?>') + '</span>')
                                                .removeAttr('hidden').show();
                                            $btn.prop('disabled', false).text($btn.data('label'));
                                        }
                                    },
                                    error: function() {
                                        $msg.removeClass('tr-alert--success').addClass('tr-alert--error')
                                            .html('<span class="tr-alert-icon">!</span><span><?php echo esc_js(tamrank__('connection_error', 'Connection error. Please try again.')); ?></span>')
                                            .removeAttr('hidden').show();
                                        $btn.prop('disabled', false).text($btn.data('label'));
                                    }
                                });
                            });
                        });
                        <?php wp_add_inline_script('tam-rank-admin', ob_get_clean()); ?>

                        <?php if (tam_rank_can_use_feature('pagespeed_analysis') && has_action('tamrank_settings_pagespeed')): ?>
                            <?php do_action('tamrank_settings_pagespeed'); ?>
                        <?php else: ?>
                        <div class="tr-connection-card">
                            <div class="tr-connection-header">
                                <div class="tr-connection-icon"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"/></svg></div>
                                <div>
                                    <p class="tr-connection-name"><?php tamrank_e('pagespeed_insights', 'PageSpeed Insights'); ?></p>
                                    <p class="tr-connection-desc"><?php tamrank_e('pagespeed_card_desc', 'Test page speed and get optimization tips.'); ?></p>
                                </div>
                                <div class="tr-card-header-right"><span class="tr-badge tr-badge--pro">PRO</span></div>
                            </div>
                            <div class="tr-upsell">
                                <?php if (tam_rank_can_use_feature('pagespeed_analysis')): ?>
                                    <p class="tr-upsell-text"><?php echo esc_html__('Update TamRank PRO to manage these settings. Your saved settings are preserved.', 'tam-rank'); ?></p>
                                <?php else: ?>
                                    <?php // One PRO link per tab (1.3.14): it sits on the AI-assistant card below. ?>
                                    <p class="tr-upsell-text"><?php tamrank_e('pagespeed_pro_upsell_settings', 'Test your page speed directly from WordPress with Google PageSpeed Insights.'); ?></p>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endif; ?>

                        <?php
                        /** PRO seam — AI Agents (MCP) token management + Connect-Claude setup. */
                        do_action('tamrank_settings_agent_tokens');

                        // FREE-only install (no PRO listener on the seam): render the
                        // upsell card ourselves so the integration stays discoverable.
                        // Same card PRO shows on unlicensed installs — the has_action()
                        // guard means exactly one of the two ever renders.
                        if (!has_action('tamrank_settings_agent_tokens')):
                        ?>
                        <div class="tr-connection-card">
                            <div class="tr-connection-header">
                                <div class="tr-connection-icon" aria-hidden="true">
                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <rect x="4" y="8" width="16" height="12" rx="2"></rect>
                                        <path d="M12 8V4"></path>
                                        <circle cx="12" cy="3" r="1"></circle>
                                        <path d="M9 17h6"></path>
                                    </svg>
                                </div>
                                <div>
                                    <p class="tr-connection-name"><?php tamrank_e('agent_card_title', 'Connect your AI assistant'); ?></p>
                                    <p class="tr-connection-desc"><?php tamrank_e('agent_card_desc', 'Let an AI agent (Claude Code, Claude Desktop or Cursor) read your SEO state and propose fixes against this site.'); ?></p>
                                </div>
                                <div class="tr-card-header-right">
                                    <span class="tr-badge tr-badge--pro"><span class="tr-badge-dot"></span> PRO</span>
                                </div>
                            </div>
                            <div class="tr-upsell">
                                <p class="tr-upsell-text"><?php tamrank_e('agent_upsell_text', 'Connect Claude and other AI agents to fix meta, redirects and 404s. Every change is preview-first, with full rollback.'); ?></p>
                                <a href="<?php echo esc_url(tam_rank_get_upgrade_url('settings', 'agent_tokens')); ?>" class="tr-upsell-link" target="_blank" rel="noopener"><?php tamrank_e('view_pro', 'View PRO'); ?> &rarr;</a>
                            </div>
                        </div>
                        <?php endif; ?>

                        <?php
                        // Webmaster verification (1.3.14). Codes are printed as
                        // <meta> tags by TamRank_Source_Compat; the migration
                        // fills them from Yoast, Rank Math or AIOSEO.
                        if (class_exists('TamRank_Source_Compat')) :
                            $tr_verify_codes   = get_option(TamRank_Source_Compat::VERIFICATION_OPTION, array());
                            $tr_verify_codes   = is_array($tr_verify_codes) ? $tr_verify_codes : array();
                            $tr_verify_filled  = count(array_filter($tr_verify_codes, function ($code) {
                                return is_string($code) && $code !== '';
                            }));
                            // Own tags (1.3.14) count as active too.
                            $tr_verify_custom  = (isset($tr_verify_codes['custom']) && is_array($tr_verify_codes['custom'])) ? array_values($tr_verify_codes['custom']) : array();
                            $tr_verify_filled += count($tr_verify_custom);
                            $tr_verify_refused_key = TamRank_Source_Compat::CUSTOM_VERIFICATION_REFUSED . '_' . get_current_user_id();
                            $tr_verify_refused = get_transient($tr_verify_refused_key);
                            if (false !== $tr_verify_refused) {
                                delete_transient($tr_verify_refused_key);
                            }
                            $tr_verify_labels  = array(
                                'google'    => 'Google Search Console',
                                'bing'      => 'Bing Webmaster Tools',
                                'yandex'    => 'Yandex Webmaster',
                                'baidu'     => 'Baidu Webmaster',
                                'pinterest' => 'Pinterest',
                                'ahrefs'    => 'Ahrefs',
                                'norton'    => 'Norton Safe Web',
                            );
                        ?>
                        <div class="tr-connection-card" id="tr-verification-card">
                            <div class="tr-connection-header">
                                <div class="tr-connection-icon" aria-hidden="true">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><polyline points="9 12 11 14 15 10"/></svg>
                                </div>
                                <div>
                                    <p class="tr-connection-name"><?php tamrank_e('verification_card_title', 'Webmaster verification'); ?></p>
                                    <p class="tr-connection-desc"><?php tamrank_e('verification_card_desc', 'Prove to search engines and other tools that this site is yours. TamRank adds the code to every page.'); ?></p>
                                </div>
                                <div class="tr-card-header-right">
                                    <?php if ($tr_verify_filled > 0) : ?>
                                        <span class="tr-badge tr-badge--connected"><span class="tr-badge-dot"></span> <?php echo esc_html(sprintf(tamrank__('verification_badge_count', '%d active'), $tr_verify_filled)); ?></span>
                                    <?php else : ?>
                                        <span class="tr-badge tr-badge--inactive"><span class="tr-badge-dot"></span> <?php tamrank_e('verification_badge_none', 'Not set'); ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="tr-verify-body">
                                <p class="tr-connection-body-desc"><?php tamrank_e('verification_help', 'Paste the code, or the whole meta tag you were given. TamRank keeps only the code. Leave a field empty if you do not use that service.'); ?></p>
                                <?php
                                // Google and Bing up front, the other five behind
                                // "More services" (open when one of them has a code).
                                // Presentation only: same fields, names and order.
                                $tr_verify_main  = array('google', 'bing');
                                $tr_verify_rows  = array('main' => array(), 'more' => array());
                                foreach (TamRank_Source_Compat::verification_engines() as $tr_engine => $tr_meta_name) {
                                    $tr_verify_rows[in_array($tr_engine, $tr_verify_main, true) ? 'main' : 'more'][$tr_engine] = $tr_meta_name;
                                }
                                $tr_verify_more_open = !empty($tr_verify_custom) || !empty($tr_verify_refused);
                                foreach (array_keys($tr_verify_rows['more']) as $tr_engine) {
                                    if (isset($tr_verify_codes[$tr_engine]) && is_string($tr_verify_codes[$tr_engine]) && '' !== $tr_verify_codes[$tr_engine]) {
                                        $tr_verify_more_open = true;
                                    }
                                }
                                $tr_verify_field = function ($tr_engine, $tr_meta_name) use ($tr_verify_codes, $tr_verify_labels) {
                                    $tr_id = 'tr_verify_' . $tr_engine;
                                    ?>
                                    <div class="tr-field-row">
                                        <label class="tr-label" for="<?php echo esc_attr($tr_id); ?>"><?php echo esc_html($tr_verify_labels[$tr_engine]); ?></label>
                                        <input type="text" class="tr-input" id="<?php echo esc_attr($tr_id); ?>"
                                            name="<?php echo esc_attr(TamRank_Source_Compat::VERIFICATION_OPTION . '[' . $tr_engine . ']'); ?>"
                                            value="<?php echo esc_attr(isset($tr_verify_codes[$tr_engine]) ? (string) $tr_verify_codes[$tr_engine] : ''); ?>"
                                            placeholder="<?php echo esc_attr(tamrank__('verification_placeholder', 'e.g. abc123…')); ?>"
                                            aria-describedby="<?php echo esc_attr($tr_id . '_hint'); ?>"
                                            autocomplete="off" spellcheck="false">
                                        <p class="tr-field-hint tr-verify-hint-meta" id="<?php echo esc_attr($tr_id . '_hint'); ?>"><?php
                                            /* translators: %s: name of the verification meta tag, e.g. google-site-verification */
                                            echo esc_html(sprintf(tamrank__('verification_meta_hint', 'Meta tag: %s'), $tr_meta_name));
                                        ?></p>
                                    </div>
                                    <?php
                                };
                                ?>
                                <div class="tr-verify-grid">
                                    <?php foreach ($tr_verify_rows['main'] as $tr_engine => $tr_meta_name) { $tr_verify_field($tr_engine, $tr_meta_name); } ?>
                                </div>
                                <details class="tr-advanced-details tr-verify-more" <?php echo $tr_verify_more_open ? 'open' : ''; ?>>
                                    <summary class="tr-advanced-toggle">
                                        <?php tamrank_e('verification_more', 'More services'); ?>
                                        <i class="tr-advanced-toggle__icon">&#9662;</i>
                                    </summary>
                                    <div class="tr-verify-grid">
                                        <?php foreach ($tr_verify_rows['more'] as $tr_engine => $tr_meta_name) { $tr_verify_field($tr_engine, $tr_meta_name); } ?>
                                    </div>

                                    <?php
                                    // Own meta tags (1.3.14): name + code per row, for a service that is not in the list.
                                    $tr_vc_opt   = TamRank_Source_Compat::VERIFICATION_OPTION . '[custom]';
                                    $tr_vc_strings = array(
                                        '%PHN%' => esc_attr(tamrank__('verification_custom_name_ph', 'Meta tag name, e.g. facebook-domain-verification')),
                                        '%PHC%' => esc_attr(tamrank__('verification_custom_code_ph', 'Code, or the whole meta tag')),
                                        '%ALN%' => esc_attr(tamrank__('verification_custom_name_label', 'Meta tag name')),
                                        '%ALC%' => esc_attr(tamrank__('verification_custom_code_label', 'Code')),
                                        '%RM%'  => esc_attr(tamrank__('verification_custom_remove', 'Remove this meta tag')),
                                    );
                                    $tr_vc_row = function ($index, $name, $content) use ($tr_vc_opt, $tr_vc_strings) {
                                        $html = '<div class="tr-verify-custom__row">
                                                <input type="text" class="tr-input tr-verify-custom__name" name="%NAME%[name]" value="%VN%" maxlength="64" placeholder="%PHN%" aria-label="%ALN%" autocomplete="off" spellcheck="false">
                                                <input type="text" class="tr-input tr-verify-custom__content" name="%NAME%[content]" value="%VC%" maxlength="2000" placeholder="%PHC%" aria-label="%ALC%" autocomplete="off" spellcheck="false">
                                                <button type="button" class="tr-btn tr-btn--ghost tr-btn--sm tr-verify-custom__remove" aria-label="%RM%" data-tr-tooltip="%RM%">&times;</button>
                                            </div>';
                                        $html = strtr($html, $tr_vc_strings);
                                        return strtr($html, array(
                                            '%NAME%' => esc_attr($tr_vc_opt . '[' . $index . ']'),
                                            '%VN%'   => esc_attr($name),
                                            '%VC%'   => esc_attr($content),
                                        ));
                                    };
                                    ?>
                                    <div class="tr-verify-custom" id="tr-verify-custom" data-max="<?php echo (int) TamRank_Source_Compat::CUSTOM_VERIFICATION_MAX; ?>">
                                        <p class="tr-label"><?php tamrank_e('verification_custom_title', 'Own meta tag'); ?></p>
                                        <p class="tr-field-hint"><?php tamrank_e('verification_custom_hint', 'For a service that is not listed. Paste the whole meta tag in the code field and TamRank fills in the name itself.'); ?></p>
                                        <?php if (!empty($tr_verify_refused) && is_array($tr_verify_refused)) : ?>
                                            <div class="tr-notice tr-notice--warning tr-verify-custom__refused" role="alert">
                                                <?php
                                                /* translators: %s: comma-separated meta tag names that were not saved */
                                                echo esc_html(sprintf(tamrank__('verification_custom_refused', 'Not saved: %s. This name is reserved (for example robots or description, or one of the services above), not valid (letters, digits and : . _ - only, at most 64 characters), has no code, or the limit of 10 is reached.'), implode(', ', array_map('strval', $tr_verify_refused))));
                                                ?>
                                            </div>
                                        <?php endif; ?>
                                        <div class="tr-verify-custom__rows">
                                            <?php foreach ($tr_verify_custom as $tr_vc_i => $tr_vc) {
                                                echo $tr_vc_row((int) $tr_vc_i, isset($tr_vc['name']) ? (string) $tr_vc['name'] : '', isset($tr_vc['content']) ? (string) $tr_vc['content'] : ''); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every value escaped with esc_attr() in $tr_vc_row
                                            } ?>
                                        </div>
                                        <template id="tr-verify-custom-tpl"><?php echo $tr_vc_row('__i__', '', ''); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $tr_vc_row ?></template>
                                        <button type="button" class="tr-btn tr-btn--secondary tr-btn--sm tr-verify-custom__add">+ <?php tamrank_e('verification_custom_add', 'Add own meta tag'); ?></button>
                                    </div>
                                </details>
                                <?php ob_start(); ?>
                                (function () {
                                    var box = document.getElementById('tr-verify-custom');
                                    var tpl = document.getElementById('tr-verify-custom-tpl');
                                    if (!box || !tpl) { return; }
                                    var rows = box.querySelector('.tr-verify-custom__rows');
                                    var add = box.querySelector('.tr-verify-custom__add');
                                    var max = parseInt(box.getAttribute('data-max'), 10) || 10;
                                    var next = rows.children.length;
                                    function sync() { add.disabled = rows.children.length >= max; }
                                    add.addEventListener('click', function () {
                                        if (rows.children.length >= max) { return; }
                                        var html = tpl.innerHTML.split('__i__').join(String(next++));
                                        var wrap = document.createElement('div');
                                        wrap.innerHTML = html.trim();
                                        var row = wrap.firstElementChild;
                                        rows.appendChild(row);
                                        row.querySelector('input').focus();
                                        sync();
                                    });
                                    rows.addEventListener('click', function (e) {
                                        var btn = e.target.closest('.tr-verify-custom__remove');
                                        if (!btn) { return; }
                                        btn.closest('.tr-verify-custom__row').remove();
                                        sync();
                                    });
                                    sync();
                                })();
                                <?php wp_add_inline_script('tam-rank-admin', ob_get_clean()); ?>
                            </div>
                        </div>
                        <?php endif; ?>

                    </div><!-- /integrations -->

                    <!-- ═══════════════════════════════════════════════════════
                         TAB 3 — AI Assistent (#ai-assistent)
                         ═══════════════════════════════════════════════════════ -->
                    <div id="ai-assistent" class="tr-tab-panel">
                        <?php if (!tam_rank_can_use_feature( 'ai_meta_generator' )): ?>
                            <!-- PRO Guide Card -->
                            <div class="tr-guide-card">
                                <div class="tr-guide-card__top">
                                    <div class="tr-guide-card__icon">
                                        <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"
                                            stroke-linecap="round" stroke-linejoin="round">
                                            <path
                                                d="M12 2a4 4 0 0 0-4 4v2H6a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V10a2 2 0 0 0-2-2h-2V6a4 4 0 0 0-4-4z" />
                                            <circle cx="12" cy="15" r="2" />
                                        </svg>
                                    </div>
                                    <div class="tr-guide-card__info">
                                        <h4 class="tr-guide-card__title"><?php tamrank_e('ai_assistant', 'AI Assistant'); ?></h4>
                                        <p class="tr-guide-card__desc">
                                            <?php tamrank_e('ai_pro_description', 'Let AI write SEO titles and meta descriptions that actually sound like your brand. Set your brand profile once, generate in one click.'); ?>
                                        </p>
                                    </div>
                                </div>
                                <div class="tr-guide-card__benefits">
                                    <div class="tr-guide-card__benefit"><span class="tr-guide-card__check">&check;</span>
                                        <?php tamrank_e('ai_benefit_meta', 'AI-written titles & meta descriptions'); ?></div>
                                    <div class="tr-guide-card__benefit"><span class="tr-guide-card__check">&check;</span>
                                        <?php tamrank_e('ai_benefit_brand', 'One-time brand profile setup'); ?></div>
                                    <div class="tr-guide-card__benefit"><span class="tr-guide-card__check">&check;</span>
                                        <?php tamrank_e('ai_benefit_bulk', 'Bulk-generate meta for selected posts in one click'); ?></div>
                                </div>
                                <div class="tr-guide-card__action">
                                    <span
                                        class="tr-guide-card__action-label"><?php tamrank_e('included_in_pro', 'Included in TamRank PRO'); ?></span>
                                    <a href="<?php echo esc_url(tam_rank_get_upgrade_url()); ?>" class="tr-btn tr-btn--secondary"
                                        target="_blank" rel="noopener"><?php tamrank_e('view_pro', 'View PRO'); ?> &rarr;</a>
                                </div>
                            </div>
                            <?php if (tamrank_pro_addon_installed()): ?>
                                <div class="tr-guide-card__license">
                                    <span
                                        class="tr-guide-card__license-text"><?php tamrank_e('have_license_already', 'I already have a license'); ?>?
                                        <a href="<?php echo esc_url(admin_url('admin.php?page=tam-rank-settings#license')); ?>"
                                            class="tr-guide-card__license-link"><?php tamrank_e('activate_here', 'Activate here'); ?></a></span>
                                </div>
                            <?php endif; ?>
                        <?php else: ?>
                            <?php if (has_action('tamrank_settings_ai_assistant')): ?>
                                <?php do_action('tamrank_settings_ai_assistant'); ?>
                            <?php else: ?>
                                <div class="tr-card"><div class="tr-card-body">
                                    <p><?php echo esc_html__('Update TamRank PRO to manage these settings. Your saved settings are preserved.', 'tam-rank'); ?></p>
                                </div></div>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div><!-- /ai-assistent -->

                    <!-- ═══════════════════════════════════════════════════════
                         TAB 4 — Technisch SEO (#technical)
                         ═══════════════════════════════════════════════════════ -->
                    <div id="technical" class="tr-tab-panel">

                        <?php
                        // Jump links to the four groups below (1.3.14). Plain
                        // anchors in the "#tab#anchor" form admin.js already
                        // understands, so a click is a hashchange that scrolls to
                        // the group heading; no panel is hidden and nothing in the
                        // form changes.
                        $tr_tech_groups = array(
                            'tr-tech-crawling' => tamrank__('tech_group_crawling', 'Crawling'),
                            'tr-tech-indexing' => tamrank__('tech_group_indexing', 'Indexing'),
                            'tr-tech-media'    => tamrank__('tech_group_media', 'Media & feeds'),
                            'tr-tech-server'   => tamrank__('tech_group_server', 'Server'),
                        );
                        if (is_multisite() && !is_super_admin()) {
                            unset($tr_tech_groups['tr-tech-server']); // no .htaccess card there
                        }
                        ?>
                        <p class="tr-tab-intro"><?php tamrank_e('tech_intro', 'The defaults work for most sites. Change something here only when you have a reason to.'); ?></p>

                        <nav class="tr-anchor-nav" aria-label="<?php echo esc_attr(tamrank__('tech_nav_label', 'Sections on this tab')); ?>">
                            <span class="tr-anchor-nav__label"><?php tamrank_e('tech_nav_jump', 'Jump to:'); ?></span>
                            <?php $tr_first = true; foreach ($tr_tech_groups as $tr_group_id => $tr_group_label) : ?>
                                <?php if (!$tr_first) : ?><span class="tr-anchor-nav__sep" aria-hidden="true">&middot;</span><?php endif; $tr_first = false; ?>
                                <a class="tr-anchor-nav__link" href="<?php echo esc_attr('#technical#' . $tr_group_id); ?>"><?php echo esc_html($tr_group_label); ?></a>
                            <?php endforeach; ?>
                        </nav>

                        <h2 class="tr-section-heading" id="tr-tech-crawling"><?php echo esc_html($tr_tech_groups['tr-tech-crawling']); ?></h2>
                        <p class="tr-section-intro"><?php tamrank_e('tech_group_crawling_intro', 'What search engines may visit, and the list of pages you hand them.'); ?></p>

                        <!-- Robots.txt Card -->
                        <div class="tr-card">
                            <div class="tr-card-header">
                                <div>
                                    <h2 class="tr-card-title"><?php tamrank_e('robots_txt', 'Robots.txt'); ?><?php echo tamrank_render_info_tooltip(tamrank__('robots_txt_info', 'The robots.txt tells search engines which parts of your website they can visit.') . ' ' . tamrank__('robots_how_optout', 'It works by exception: as long as you block nothing, search engines may read everything. Most sites never have to change a thing here.') . ' ' . tamrank__('robots_how_layers', 'This screen only knows what WordPress hands out. Your hosting, a CDN or a firewall sits in front of it and can keep crawlers out regardless - you cannot see that from here.'), array('size' => 'lg')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- returns escaped, plugin-generated tooltip markup (helper escapes text + attributes internally) ?></h2>
                                    <p class="tr-card-subtitle">
                                        <?php tamrank_e('robots_txt_desc', 'Manage which pages search engines can index'); ?>
                                    </p>
                                </div>
                            </div>
                            <div class="tr-card-body">
                                <?php
                                // Status line (2026-08).
                                $tr_robots_status = tam_rank_robots_status();
                                tamrank_render_robots_status_line($tr_robots_status);
                                ?>

                                <div class="tr-toggle-row">
                                    <div class="tr-toggle-row__info">
                                        <p class="tr-toggle-row__label">
                                            <?php tamrank_e('enable_robots_txt', 'Activate robots.txt management'); ?></p>
                                    </div>
                                    <label class="tr-toggle-switch">
                                        <input type="checkbox" id="tamrank_robots_enabled" value="1" <?php checked(!empty($robots_txt)); ?>>
                                        <span class="tr-toggle-track"></span>
                                    </label>
                                </div>
                                <div id="tr-robots-content" <?php echo empty($robots_txt) ? 'hidden' : ''; ?>>
                                    <div class="tr-field-row">
                                        <pre
                                            class="tr-code-block"><code><?php echo esc_html($robots_txt ?: "User-agent: *\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\n\nSitemap: " . home_url('/sitemap.xml')); ?></code></pre>
                                        <textarea id="robots_txt" name="tam_rank_robots_txt" class="tr-textarea" rows="8"
                                            style="display: none;"
                                            placeholder="User-agent: *&#10;Disallow: /wp-admin/&#10;Allow: /wp-admin/admin-ajax.php&#10;&#10;Sitemap: <?php echo esc_url(home_url('/sitemap.xml')); ?>"><?php echo esc_textarea($robots_txt); ?></textarea>
                                    </div>
                                    <div class="tr-pills" style="justify-content: flex-end;">
                                        <a href="<?php echo esc_url(home_url('/robots.txt')); ?>" target="_blank"
                                            class="tr-btn tr-btn--secondary"><?php tamrank_e('view_robots', 'View current robots.txt'); ?>
                                            &#8599;</a>
                                        <button type="button" id="tr-robots-edit-btn"
                                            class="tr-btn tr-btn--primary"><?php tamrank_e('edit_robots', 'Edit robots.txt'); ?></button>
                                    </div>
                                    <?php ob_start(); ?>
                                        jQuery(document).ready(function ($) {
                                            $('#tr-robots-edit-btn').on('click', function () {
                                                var $pre = $(this).closest('.tr-card-body').find('.tr-code-block');
                                                var $textarea = $(this).closest('.tr-card-body').find('.tr-textarea');
                                                // "Klaar met bewerken" → sync pre + auto-save form
                                                if ($textarea.is(':visible')) {
                                                    $pre.find('code').text($textarea.val());
                                                    $pre.toggle();
                                                    $textarea.toggle();
                                                    $(this).text('<?php tamrank_e('edit_robots', 'Edit robots.txt'); ?>');
                                                    // requestSubmit, not .submit(): the URL guard must see the submit event
                                                    var f = $(this).closest('form')[0]; f.requestSubmit ? f.requestSubmit() : $(f).submit();
                                                    return;
                                                }
                                                $pre.toggle();
                                                $textarea.toggle();
                                                $(this).text('<?php tamrank_e('done_editing', 'Done editing'); ?>');
                                            });

                                            // One-click fix for a Sitemap: line left behind by a
                                            // domain move. The corrected body is computed in PHP
                                            // (attribute), so the button only fills the field and
                                            // submits - the same save path as "Done editing".
                                            $('#tr-robots-sitemap-fix').on('click', function () {
                                                var fixed = $(this).attr('data-robots-fixed');
                                                var $body = $(this).closest('.tr-card-body');
                                                $body.find('.tr-textarea').val(fixed);
                                                $body.find('.tr-code-block code').text(fixed);
                                                var f = $(this).closest('form')[0]; f.requestSubmit ? f.requestSubmit() : $(f).submit();
                                            });
                                        });
                                    <?php wp_add_inline_script('tam-rank-admin', ob_get_clean()); ?>
                                </div>
                            </div>
                        </div>

                        <!-- XML Sitemap Card -->
                        <!-- id: deep-link target for the sitemap tasks on the
                             dashboard (settings#technical#tr-xml-sitemap). -->
                        <div class="tr-card" id="tr-xml-sitemap">
                            <div class="tr-card-header">
                                <div>
                                    <h2 class="tr-card-title"><?php tamrank_e('xml_sitemap', 'XML Sitemap'); ?></h2>
                                    <p class="tr-card-subtitle">
                                        <?php tamrank_e('xml_sitemap_desc', 'Configure which content appears in the sitemap'); ?>
                                    </p>
                                </div>
                            </div>
                            <div class="tr-card-body">
                                <?php
                                // Master switch. Missing key means on, so nothing changes for
                                // installations that never touched this setting.
                                $sitemap_enabled = tam_rank_sitemap_is_enabled();
                                ?>
                                <div class="tr-toggle-row">
                                    <div class="tr-toggle-row__info">
                                        <p class="tr-toggle-row__label">
                                            <?php tamrank_e('enable_xml_sitemap', 'Activate XML sitemap'); ?></p>
                                        <p class="tr-toggle-row__desc">
                                            <?php tamrank_e('enable_xml_sitemap_desc', 'When switched off TamRank stops serving /sitemap.xml and WordPress\' own /wp-sitemap.xml becomes available again. The HTML sitemap shortcode and IndexNow keep working.'); ?>
                                        </p>
                                    </div>
                                    <label class="tr-toggle-switch">
                                        <input type="hidden" name="tam_rank_sitemap_settings[sitemap_enabled]" value="0">
                                        <input type="checkbox" id="tam_rank_sitemap_enabled"
                                            name="tam_rank_sitemap_settings[sitemap_enabled]" value="1"
                                            <?php checked($sitemap_enabled); ?>>
                                        <span class="tr-toggle-track"></span>
                                    </label>
                                </div>

                                <div id="tr-sitemap-dependents" <?php echo $sitemap_enabled ? '' : 'hidden'; ?>>
                                <?php
                                // Dynamic content type toggles for sitemap (auto-save via AJAX)
                                $sitemap_config = TamRank_Content_Type_Config::get_config()['sitemap'];
                                $sitemap_builtin_pt  = ['post', 'page'];
                                $sitemap_builtin_tax = ['category', 'post_tag'];
                                $sitemap_custom_pts  = [];
                                $sitemap_custom_taxs = [];
                                $sitemap_toggle_nonce = wp_create_nonce('tam_rank_sitemap_toggle');

                                // --- Flat list: post types, taxonomies, images ---
                                ?>
                                <?php
                                $sitemap_internal_pts = tam_rank_internal_post_types();
                                $sitemap_post_types = get_post_types(['public' => true], 'objects');
                                foreach ($sitemap_post_types as $pt_slug => $pt) :
                                    if ($pt_slug === 'attachment') continue;
                                    if (in_array($pt_slug, $sitemap_internal_pts, true)) continue;
                                    if ($pt->publicly_queryable === false && $pt_slug !== 'page') continue;
                                    if (!in_array($pt_slug, $sitemap_builtin_pt, true)) { $sitemap_custom_pts[$pt_slug] = $pt; continue; }
                                    $pt_sitemap_on = isset($sitemap_config['post_types'][$pt_slug]) ? (bool) $sitemap_config['post_types'][$pt_slug] : true;
                                ?>
                                <div class="tr-toggle-row">
                                    <div class="tr-toggle-row__info">
                                        <p class="tr-toggle-row__label"><?php echo esc_html($pt->label); ?></p>
                                        <p class="tr-toggle-row__desc"><?php tamrank_e('post_type_sitemap_desc', 'Add published items of this post type to the sitemap'); ?></p>
                                    </div>
                                    <label class="tr-toggle-switch">
                                        <input type="hidden" name="tam_rank_sitemap_settings[content_types][post_types][<?php echo esc_attr($pt_slug); ?>]" value="0">
                                        <input type="checkbox"
                                            class="js-sitemap-toggle"
                                            data-group="post_types"
                                            data-slug="<?php echo esc_attr($pt_slug); ?>"
                                            name="tam_rank_sitemap_settings[content_types][post_types][<?php echo esc_attr($pt_slug); ?>]"
                                            value="1"
                                            <?php checked($pt_sitemap_on); ?>>
                                        <span class="tr-toggle-track"></span>
                                    </label>
                                </div>
                                <?php endforeach; ?>

                                <?php
                                $sitemap_internal_tax = ['post_format', 'nav_menu', 'link_category', 'wp_theme', 'wp_template_part_area'];
                                $sitemap_taxonomies = get_taxonomies(['public' => true], 'objects');
                                foreach ($sitemap_taxonomies as $tax_slug => $tax) :
                                    if (in_array($tax_slug, $sitemap_internal_tax, true)) continue;
                                    if ($tax->publicly_queryable === false) continue;
                                    if (!in_array($tax_slug, $sitemap_builtin_tax, true)) { $sitemap_custom_taxs[$tax_slug] = $tax; continue; }
                                    $tax_sitemap_on = isset($sitemap_config['taxonomies'][$tax_slug]) ? (bool) $sitemap_config['taxonomies'][$tax_slug] : true;
                                ?>
                                <div class="tr-toggle-row">
                                    <div class="tr-toggle-row__info">
                                        <p class="tr-toggle-row__label"><?php echo esc_html($tax->label); ?></p>
                                        <p class="tr-toggle-row__desc"><?php tamrank_e('taxonomy_sitemap_desc', 'Add archive pages of this taxonomy to the sitemap'); ?></p>
                                    </div>
                                    <label class="tr-toggle-switch">
                                        <input type="hidden" name="tam_rank_sitemap_settings[content_types][taxonomies][<?php echo esc_attr($tax_slug); ?>]" value="0">
                                        <input type="checkbox"
                                            class="js-sitemap-toggle"
                                            data-group="taxonomies"
                                            data-slug="<?php echo esc_attr($tax_slug); ?>"
                                            name="tam_rank_sitemap_settings[content_types][taxonomies][<?php echo esc_attr($tax_slug); ?>]"
                                            value="1"
                                            <?php checked($tax_sitemap_on); ?>>
                                        <span class="tr-toggle-track"></span>
                                    </label>
                                </div>
                                <?php endforeach; ?>

                                <div class="tr-toggle-row">
                                    <div class="tr-toggle-row__info">
                                        <p class="tr-toggle-row__label"><?php tamrank_e('images_label', 'Images'); ?></p>
                                        <p class="tr-toggle-row__desc">
                                            <?php tamrank_e('images_sitemap_desc', 'Add image locations to the sitemap'); ?>
                                        </p>
                                    </div>
                                    <label class="tr-toggle-switch">
                                        <input type="checkbox" id="include_images"
                                            name="tam_rank_sitemap_settings[include_images]" value="1" <?php checked(isset($sitemap_settings['include_images']) ? $sitemap_settings['include_images'] : 1); ?>>
                                        <span class="tr-toggle-track"></span>
                                    </label>
                                </div>

                                <?php if (!empty($sitemap_custom_pts) || !empty($sitemap_custom_taxs)) : ?>
                                <div class="tr-more-types-wrap">
                                    <button type="button" class="tr-more-types-toggle"><?php tamrank_e('advanced_settings', 'Advanced settings'); ?> &#9662;</button>
                                    <div class="tr-more-types-content" hidden>
                                        <?php if (!empty($sitemap_custom_pts)) : ?>
                                        <p class="tr-content-group__label"><?php tamrank_e('custom_post_types', 'Custom Post Types'); ?></p>
                                        <?php foreach ($sitemap_custom_pts as $pt_slug => $pt) :
                                            $pt_sitemap_on = isset($sitemap_config['post_types'][$pt_slug]) ? (bool) $sitemap_config['post_types'][$pt_slug] : true;
                                        ?>
                                        <div class="tr-toggle-row">
                                            <div class="tr-toggle-row__info">
                                                <p class="tr-toggle-row__label"><?php echo esc_html($pt->label); ?></p>
                                                <p class="tr-toggle-row__desc"><?php tamrank_e('post_type_sitemap_desc', 'Add published items of this post type to the sitemap'); ?></p>
                                            </div>
                                            <label class="tr-toggle-switch">
                                                <input type="hidden" name="tam_rank_sitemap_settings[content_types][post_types][<?php echo esc_attr($pt_slug); ?>]" value="0">
                                                <input type="checkbox"
                                                    class="js-sitemap-toggle"
                                                    data-group="post_types"
                                                    data-slug="<?php echo esc_attr($pt_slug); ?>"
                                                    name="tam_rank_sitemap_settings[content_types][post_types][<?php echo esc_attr($pt_slug); ?>]"
                                                    value="1"
                                                    <?php checked($pt_sitemap_on); ?>>
                                                <span class="tr-toggle-track"></span>
                                            </label>
                                        </div>
                                        <?php endforeach; ?>
                                        <?php endif; ?>

                                        <?php if (!empty($sitemap_custom_taxs)) : ?>
                                        <p class="tr-content-group__label"><?php tamrank_e('custom_taxonomies', 'Custom Taxonomies'); ?></p>
                                        <?php foreach ($sitemap_custom_taxs as $tax_slug => $tax) :
                                            $tax_sitemap_on = isset($sitemap_config['taxonomies'][$tax_slug]) ? (bool) $sitemap_config['taxonomies'][$tax_slug] : true;
                                        ?>
                                        <div class="tr-toggle-row">
                                            <div class="tr-toggle-row__info">
                                                <p class="tr-toggle-row__label"><?php echo esc_html($tax->label); ?></p>
                                                <p class="tr-toggle-row__desc"><?php tamrank_e('taxonomy_sitemap_desc', 'Add archive pages of this taxonomy to the sitemap'); ?></p>
                                            </div>
                                            <label class="tr-toggle-switch">
                                                <input type="hidden" name="tam_rank_sitemap_settings[content_types][taxonomies][<?php echo esc_attr($tax_slug); ?>]" value="0">
                                                <input type="checkbox"
                                                    class="js-sitemap-toggle"
                                                    data-group="taxonomies"
                                                    data-slug="<?php echo esc_attr($tax_slug); ?>"
                                                    name="tam_rank_sitemap_settings[content_types][taxonomies][<?php echo esc_attr($tax_slug); ?>]"
                                                    value="1"
                                                    <?php checked($tax_sitemap_on); ?>>
                                                <span class="tr-toggle-track"></span>
                                            </label>
                                        </div>
                                        <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php endif; ?>

                                <div class="tr-pills" style="justify-content: flex-end;">
                                    <a href="<?php echo esc_url(home_url('/sitemap.xml')); ?>" target="_blank"
                                        class="tr-btn tr-btn--secondary"><?php tamrank_e('view_sitemap', 'View current sitemap'); ?>
                                        &#8599;</a>
                                    <button type="button" id="regenerate-sitemap"
                                        class="tr-btn tr-btn--primary"><?php tamrank_e('regenerate_sitemap', 'Regenerate sitemap'); ?></button>
                                </div>

                                </div><!-- /#tr-sitemap-dependents -->

                                <?php ob_start(); ?>
                                jQuery(function($){
                                    $('#tam_rank_sitemap_enabled').on('change', function(){
                                        var dependents = document.getElementById('tr-sitemap-dependents');
                                        if (!dependents) return;
                                        if ($(this).is(':checked')) {
                                            dependents.removeAttribute('hidden');
                                        } else {
                                            dependents.setAttribute('hidden', '');
                                        }
                                    });
                                    // Listen on the <label> wrapper — Safari fires click on
                                    // the label, not the checkbox. Use setTimeout(0) so the
                                    // browser has already toggled the checkbox state.
                                    $('.tr-toggle-row').has('.js-sitemap-toggle').find('.tr-toggle-switch').on('click', function(e){
                                        var $label = $(this);
                                        var $cb = $label.find('.js-sitemap-toggle');
                                        if (!$cb.length) return;
                                        // A click on the label is dispatched again on the
                                        // checkbox and bubbles back here: one toggle, one request.
                                        if ($label.data('trToggleBusy')) return;
                                        $label.data('trToggleBusy', true);
                                        setTimeout(function(){ $label.removeData('trToggleBusy'); }, 100);
                                        var $row = $label.closest('.tr-toggle-row');
                                        setTimeout(function(){
                                            var isChecked = $cb.prop('checked');
                                            $row.css('opacity','0.6');
                                            $.ajax({
                                                url: ajaxurl,
                                                type: 'POST',
                                                data: {
                                                    action: 'tam_rank_toggle_sitemap_type',
                                                    nonce:  '<?php echo esc_js($sitemap_toggle_nonce); ?>',
                                                    group:  $cb.data('group'),
                                                    slug:   $cb.data('slug'),
                                                    enabled: isChecked ? 1 : 0
                                                },
                                                success: function(r){
                                                    $row.css('opacity','1');
                                                    if (!r.success) {
                                                        $cb.prop('checked', !isChecked);
                                                    }
                                                },
                                                error: function(xhr){
                                                    $row.css('opacity','1');
                                                    $cb.prop('checked', !isChecked);
                                                    // A failed nonce ("-1") gets the global "session
                                                    // expired" toast (admin.js); any other refusal
                                                    // shows the route's own message here, once.
                                                    var body = xhr && typeof xhr.responseText === 'string' ? xhr.responseText.trim() : '';
                                                    var msg = xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message;
                                                    if (body !== '-1' && msg && window.TamRank && typeof TamRank.notify === 'function') {
                                                        TamRank.notify(msg, 'error');
                                                    }
                                                }
                                            });
                                        }, 50);
                                    });
                                });
                                <?php wp_add_inline_script('tam-rank-admin', ob_get_clean()); ?>
                            </div>
                        </div>

                        <h2 class="tr-section-heading" id="tr-tech-indexing"><?php echo esc_html($tr_tech_groups['tr-tech-indexing']); ?></h2>
                        <p class="tr-section-intro"><?php tamrank_e('tech_group_indexing_intro', 'Which pages may show up in Google, and how their addresses look.'); ?></p>

                        <!-- Archive indexing card (PARITY-27). Three archive
                             types that have no screen of their own to carry a
                             noindex, so they get a site-wide switch here. The
                             defaults live in tam_rank_archive_noindex_defaults(). -->
                        <div class="tr-card">
                            <div class="tr-card-header">
                                <div>
                                    <h2 class="tr-card-title"><?php tamrank_e('archive_indexing', 'Archive indexing'); ?><?php echo tamrank_render_info_tooltip(tamrank__('archive_indexing_desc', 'Keep listing pages that repeat content from elsewhere out of the search results. The posts themselves stay indexed, visitors can still reach every archive, and links on it are still followed.'), array('size' => 'lg')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- returns escaped, plugin-generated tooltip markup (helper escapes text + attributes internally) ?></h2>
                                    <p class="tr-card-subtitle">
                                        <?php tamrank_e('archive_indexing_desc_short', 'Keep listing pages that repeat other content out of Google.'); ?>
                                    </p>
                                </div>
                            </div>
                            <div class="tr-card-body">
                                <div class="tr-toggle-row">
                                    <div class="tr-toggle-row__info">
                                        <p class="tr-toggle-row__label">
                                            <?php tamrank_e('noindex_date_archives', 'Noindex date archives'); ?></p>
                                        <p class="tr-toggle-row__desc">
                                            <?php tamrank_e('noindex_date_archives_desc', 'Year, month and day archives such as /2026/ and /2026/08/. On most themes these repeat entire posts on a URL nobody searches for.'); ?>
                                        </p>
                                    </div>
                                    <label class="tr-toggle-switch">
                                        <input type="hidden" name="tam_rank_general_settings[noindex_date_archives]" value="0">
                                        <input type="checkbox" id="tr_noindex_date_archives"
                                            name="tam_rank_general_settings[noindex_date_archives]" value="1"
                                            <?php checked(tam_rank_archive_noindex_enabled('noindex_date_archives')); ?>>
                                        <span class="tr-toggle-track"></span>
                                    </label>
                                </div>
                                <div class="tr-toggle-row">
                                    <div class="tr-toggle-row__info">
                                        <p class="tr-toggle-row__label">
                                            <?php tamrank_e('noindex_author_archives', 'Noindex author archives'); ?></p>
                                        <p class="tr-toggle-row__desc">
                                            <?php tamrank_e('noindex_author_archives_desc', 'Pages such as /author/name/. Off by default: on a site with one writer this archive is often a real page you want found.'); ?>
                                        </p>
                                    </div>
                                    <label class="tr-toggle-switch">
                                        <input type="hidden" name="tam_rank_general_settings[noindex_author_archives]" value="0">
                                        <input type="checkbox" id="tr_noindex_author_archives"
                                            name="tam_rank_general_settings[noindex_author_archives]" value="1"
                                            <?php checked(tam_rank_archive_noindex_enabled('noindex_author_archives')); ?>>
                                        <span class="tr-toggle-track"></span>
                                    </label>
                                </div>
                                <div class="tr-toggle-row">
                                    <div class="tr-toggle-row__info">
                                        <p class="tr-toggle-row__label">
                                            <?php echo esc_html($this->empty_taxonomies_label()); ?></p>
                                        <p class="tr-toggle-row__desc">
                                            <?php tamrank_e('noindex_empty_taxonomies_desc', 'A category, tag or other term without any posts shows an empty page. Search engines see that as thin content.'); ?>
                                        </p>
                                    </div>
                                    <label class="tr-toggle-switch">
                                        <input type="hidden" name="tam_rank_general_settings[noindex_empty_taxonomies]" value="0">
                                        <input type="checkbox" id="tr_noindex_empty_taxonomies"
                                            name="tam_rank_general_settings[noindex_empty_taxonomies]" value="1"
                                            <?php checked(tam_rank_archive_noindex_enabled('noindex_empty_taxonomies')); ?>>
                                        <span class="tr-toggle-track"></span>
                                    </label>
                                </div>
                                <div class="tr-toggle-row">
                                    <div class="tr-toggle-row__info">
                                        <p class="tr-toggle-row__label">
                                            <?php tamrank_e('noindex_password_protected', 'Noindex password-protected pages'); ?></p>
                                        <p class="tr-toggle-row__desc">
                                            <?php tamrank_e('noindex_password_protected_desc', 'Posts and pages that ask for a password. A search engine only sees the password form, so there is nothing to show in the results.'); ?>
                                        </p>
                                    </div>
                                    <label class="tr-toggle-switch">
                                        <input type="hidden" name="tam_rank_general_settings[noindex_password_protected]" value="0">
                                        <input type="checkbox" id="tr_noindex_password_protected"
                                            name="tam_rank_general_settings[noindex_password_protected]" value="1"
                                            <?php checked(tam_rank_archive_noindex_enabled('noindex_password_protected')); ?>>
                                        <span class="tr-toggle-track"></span>
                                    </label>
                                </div>
                                <?php
                                // No switch for search results. They were already
                                // noindexed before 1.3.8 and WordPress core does it
                                // too, so an off position would not make them
                                // indexable. Say what happens instead of offering a
                                // control that cannot deliver.
                                ?>
                                <div class="tr-notice tr-notice--info">
                                    <?php tamrank_e('noindex_search_results_note', 'Your own search result pages are always set to noindex. WordPress does this itself as well, so there is nothing to switch here.'); ?>
                                    <?php tamrank_e('noindex_empty_author_note', 'The author page of someone with no published posts is always set to noindex as well, and so are your RSS feeds.'); ?>
                                </div>
                            </div>
                        </div>

                        <!-- URL structure card. Takes /category/, /product-category/
                             and /product/ out of URLs; all three off by default.
                             Logic, redirects and collisions: TamRank_Url_Bases. -->
                        <?php
                        $tr_url_bases     = TamRank_Url_Bases::get_settings();
                        $tr_url_base_rows = array(
                            'category'    => array(
                                'label' => tamrank__('url_base_category', 'Remove /category/ from category URLs'),
                                'desc'  => tamrank__('url_base_category_desc', '/category/news/ becomes /news/, sub-categories and page 2 included. Old URLs redirect to the new ones automatically (301).'),
                                'one'   => tamrank__('url_base_category_clash_one', 'One category keeps /category/ because a page or post already uses its address.'),
                                'clash' => tamrank__('url_base_category_clash', '%d categories keep /category/ because a page or post already uses their address.'),
                            ),
                            'product_cat' => array(
                                'label' => tamrank__('url_base_product_cat', 'Remove /product-category/ from product category URLs'),
                                'desc'  => tamrank__('url_base_product_cat_desc', '/product-category/shoes/ becomes /shoes/. Old URLs redirect to the new ones automatically (301).'),
                                'one'   => tamrank__('url_base_product_cat_clash_one', 'One product category keeps its base because a page, post or category already uses its address.'),
                                'clash' => tamrank__('url_base_product_cat_clash', '%d product categories keep their base because a page, post or category already uses their address.'),
                            ),
                            'product_cat_parents' => array(
                                'label' => tamrank__('url_base_product_cat_parents', 'Remove parent categories from product category URLs'),
                                'desc'  => tamrank__('url_base_product_cat_parents_desc', '/product-category/clothing/coats/ becomes /product-category/coats/, or /coats/ with the switch above on. Old URLs redirect to the new ones automatically (301).'),
                                'one'   => '',
                                'clash' => '',
                            ),
                            'product'     => array(
                                'label' => tamrank__('url_base_product', 'Remove /product/ from product URLs'),
                                'desc'  => tamrank__('url_base_product_desc', '/product/red-shoe/ becomes /red-shoe/. Old URLs redirect to the new ones automatically (301).'),
                                'one'   => tamrank__('url_base_product_clash_one', 'One product keeps /product/ because a page, post or category already uses its address.'),
                                'clash' => tamrank__('url_base_product_clash', '%d products keep /product/ because a page, post or category already uses their address.'),
                            ),
                        );
                        // Rank Math strips more than TamRank does: offer to take
                        // it over in one go (sites that ran the wizard earlier).
                        $tr_url_pending = TamRank_Url_Bases::pending_from_rank_math();
                        // Parent categories Rank Math removes but TamRank keeps
                        // (WPML or Polylang active): said next to the take-over.
                        $tr_url_held = TamRank_Url_Bases::held_from_rank_math();
                        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only flag after our own redirect
                        $tr_url_adopted = isset($_GET['tamrank_url_bases_adopted']) && '1' === $_GET['tamrank_url_bases_adopted'];
                        $tr_url_shared  = TamRank_Url_Bases::collision_items();
                        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only flag after our own redirect
                        $tr_url_guarded = isset($_GET['tamrank_url_bases_adopted']) && 'guard' === $_GET['tamrank_url_bases_adopted'];
                        // URL guard: measures every address before the switches
                        // are saved or taken over (TamRank_Url_Guard).
                        wp_enqueue_script('tamrank-url-guard', TAM_RANK_PLUGIN_URL . 'assets/js/tamrank-url-guard.js', array('tam-rank-admin'), TAM_RANK_VERSION, true);
                        wp_localize_script('tamrank-url-guard', 'tamrankUrlGuard', array(
                            'ajaxUrl' => admin_url('admin-ajax.php'),
                            'nonce'   => wp_create_nonce('tamrank_url_guard'),
                            'i18n'    => array(
                                /* translators: %s: number of addresses */
                                'more'            => tamrank__('url_guard_more', 'And %s more.'),
                                'checking'        => tamrank__('url_guard_checking', 'Checking your addresses…'),
                                /* translators: 1: addresses checked, 2: all addresses */
                                'checking_n'      => tamrank__('url_guard_checking_n', 'Checking your addresses… %s of %s'),
                                'settings_title'  => tamrank__('url_guard_settings_title', 'Addresses will change'),
                                /* translators: %s: number of addresses */
                                'settings_lead'   => tamrank__('url_guard_settings_lead', 'If you save this, %s existing addresses change. The old addresses get a 301 redirect to the new ones.'),
                                'save_anyway'     => tamrank__('url_guard_save_anyway', 'Save anyway'),
                                'cancel'          => tamrank__('url_guard_cancel', 'Cancel'),
                                'failed'          => tamrank__('url_guard_failed', 'We could not check your addresses, so nothing was saved. Try again.'),
                                'failed_adopt'    => tamrank__('url_guard_failed_adopt', 'We could not check your addresses, so nothing was taken over. Try again.'),
                                /* translators: %s: number of addresses */
                                'held_lead'       => tamrank__('url_guard_held_lead', 'We did not take over your URL structure. It would change %s existing addresses, and that can cost you your positions in Google. Nothing was changed: your site still works exactly as before.'),
                                'held_source_off' => tamrank__('url_guard_held_source_off', 'Leave Rank Math switched on until this is solved: switching it off changes these addresses after all.'),
                                'held_list'       => tamrank__('url_guard_held_list', 'These are the addresses:'),
                                'held_support'    => tamrank__('url_guard_held_support', 'Send this list to support and we will look into it with you.'),
                            ),
                        ));
                        ob_start();
                        if ($tr_url_shared) : ?>
                            <div class="tr-url-bases__shared">
                                <p class="tr-toggle-row__label"><?php tamrank_e('url_bases_shared_title', 'Shared addresses'); ?></p>
                                <ul>
                                    <?php foreach (array_slice($tr_url_shared, 0, 50) as $tr_item) : ?>
                                        <li><?php echo esc_html($tr_item['text']); ?>
                                            <?php if ('' !== $tr_item['edit']) : ?> <a href="<?php echo esc_url($tr_item['edit']); ?>"><?php tamrank_e('url_bases_edit_slug', 'Edit slug'); ?></a><?php endif; ?>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                                <?php if (count($tr_url_shared) > 50) : ?>
                                    <p><?php echo esc_html(sprintf(tamrank__('url_bases_shared_more', 'And %d more.'), count($tr_url_shared) - 50)); ?></p>
                                <?php endif; ?>
                            </div>
                        <?php endif;
                        $tr_url_shared_html = ob_get_clean();
                        ?>
                        <div class="tr-card" id="tr-url-bases">
                            <div class="tr-card-header">
                                <div>
                                    <h2 class="tr-card-title"><?php tamrank_e('url_bases_title', 'URL structure'); ?><?php echo tamrank_render_info_tooltip(tamrank__('url_bases_desc', 'Shorter addresses without a fixed base. If a page or post already has the same address, the page or post wins and the category or product keeps its base, so nothing ends up as a 404.'), array('size' => 'lg')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- returns escaped, plugin-generated tooltip markup (helper escapes text + attributes internally) ?></h2>
                                    <p class="tr-card-subtitle">
                                        <?php tamrank_e('url_bases_desc_short', 'Shorter addresses without a fixed base.'); ?>
                                    </p>
                                </div>
                            </div>
                            <div class="tr-card-body">
                                <?php if ('' === (string) get_option('permalink_structure')) : ?>
                                    <div class="tr-notice tr-notice--info">
                                        <?php tamrank_e('url_bases_plain_permalinks', 'These settings need pretty permalinks. Your site uses plain links (?p=123), so there is no base to remove.'); ?>
                                    </div>
                                <?php else : ?>
                                    <?php if ($tr_url_guarded) : ?>
                                        <div class="tr-notice tr-notice--warning" role="alert">
                                            <?php tamrank_e('url_guard_adopt_refused', 'We did not take over your URL structure: it would change existing addresses, or we could not check them first. Nothing was changed. Use the button below; it checks your addresses first and shows which ones would change.'); ?>
                                        </div>
                                    <?php endif; ?>
                                    <p class="tr-url-guard__status" id="tr-url-guard-status" role="status" hidden></p>
                                    <?php if ($tr_url_adopted) : ?>
                                        <div class="tr-notice tr-notice--info">
                                            <?php tamrank_e('url_bases_adopted', 'URL structure taken over from Rank Math. Every address stays the same when you switch Rank Math off.'); ?>
                                            <?php if ($tr_url_held) : ?><p><?php echo esc_html(TamRank_Settings_Migrator::held_url_bases_line()); ?></p><?php endif; ?>
                                            <?php echo $tr_url_shared_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped when it was built above
                                            $tr_url_shared_html = ''; ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php if ($tr_url_pending) : ?>
                                        <div class="tr-notice tr-notice--warning" id="tr-url-bases-adopt">
                                            <?php
                                            /* translators: %s: URL parts such as /category/, /product/ */
                                            echo esc_html(sprintf(tamrank__('url_bases_adopt_notice', 'Rank Math removes %s from your URLs and TamRank does not yet. Take this over so every address stays the same when you switch Rank Math off.'), TamRank_Settings_Migrator::url_base_names($tr_url_pending)));
                                            ?>
                                            <?php if ($tr_url_held) : ?><p><?php echo esc_html(TamRank_Settings_Migrator::held_url_bases_line()); ?></p><?php endif; ?>
                                            <div class="tr-notice__action">
                                                <a class="tr-btn tr-btn--primary" data-tr-url-adopt href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=tamrank_adopt_url_bases'), 'tamrank_adopt_url_bases')); ?>"><?php tamrank_e('url_bases_adopt_button', 'Take over from Rank Math'); ?></a>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                    <?php foreach ($tr_url_base_rows as $tr_key => $tr_row) :
                                        if ('category' !== $tr_key && !TamRank_Url_Bases::is_supported($tr_key)) {
                                            continue; // WooCommerce rows only with WooCommerce and a plain base.
                                        }
                                        $tr_clash = !empty($tr_url_bases[$tr_key]) ? TamRank_Url_Bases::collision_count($tr_key) : 0;
                                        ?>
                                        <div class="tr-toggle-row">
                                            <div class="tr-toggle-row__info">
                                                <p class="tr-toggle-row__label"><?php echo esc_html($tr_row['label']); ?></p>
                                                <p class="tr-toggle-row__desc"><?php echo esc_html($tr_row['desc']); ?></p>
                                                <?php if ($tr_clash > 0 && '' !== $tr_row['clash'] && !TamRank_Url_Bases::follows_rank_math()) : ?>
                                                    <p class="tr-toggle-row__desc tr-url-bases__clash"><?php echo esc_html(1 === $tr_clash ? $tr_row['one'] : sprintf($tr_row['clash'], $tr_clash)); ?></p>
                                                <?php endif; ?>
                                            </div>
                                            <label class="tr-toggle-switch">
                                                <input type="hidden" name="<?php echo esc_attr(TamRank_Url_Bases::OPTION . '[' . $tr_key . ']'); ?>" value="0">
                                                <input type="checkbox" id="<?php echo esc_attr('tr_url_base_' . $tr_key); ?>" data-tr-url-switch="<?php echo esc_attr($tr_key); ?>"
                                                    name="<?php echo esc_attr(TamRank_Url_Bases::OPTION . '[' . $tr_key . ']'); ?>" value="1"
                                                    <?php checked(!empty($tr_url_bases[$tr_key])); ?>>
                                                <span class="tr-toggle-track"></span>
                                            </label>
                                        </div>
                                    <?php endforeach; ?>
                                    <?php echo $tr_url_shared_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped when it was built above ?>
                                <?php endif; ?>
                            </div>
                        </div>

                        <h2 class="tr-section-heading" id="tr-tech-media"><?php echo esc_html($tr_tech_groups['tr-tech-media']); ?></h2>
                        <p class="tr-section-intro"><?php tamrank_e('tech_group_media_intro', 'Lighter images, alt text for images and the text in your RSS feed.'); ?></p>

                        <!-- Afbeeldingsoptimalisatie Card -->
                        <div class="tr-card">
                            <div class="tr-card-header">
                                <div>
                                    <h2 class="tr-card-title">
                                        <?php tamrank_e('image_optimization', 'Image optimization'); ?></h2>
                                    <p class="tr-card-subtitle">
                                        <?php tamrank_e('image_optimization_desc', 'Optimize images for better performance.'); ?>
                                    </p>
                                </div>
                            </div>
                            <div class="tr-card-body">
                                <!-- WebP conversie -->
                                <div class="tr-toggle-row" id="tr-webp-row">
                                    <div class="tr-toggle-row__info">
                                        <p class="tr-toggle-row__label"><?php tamrank_e('enable_webp', 'WebP conversion'); ?></p>
                                        <p class="tr-toggle-row__desc">
                                            <?php tamrank_e('enable_webp_desc', 'Automatically convert images to WebP format.'); ?>
                                        </p>
                                    </div>
                                    <label class="tr-toggle-switch">
                                        <input type="checkbox" id="enable_webp" name="tam_rank_general_settings[enable_webp]"
                                            value="1" <?php checked(isset($general_settings['enable_webp']) ? $general_settings['enable_webp'] : 0); ?>>
                                        <span class="tr-toggle-track"></span>
                                    </label>
                                </div>

                                <?php
                                // The WebP controls below only matter with WebP on, so
                                // they sit in a `hidden` block while the saved switch
                                // is off (same pattern as robots, sitemap and RSS). A
                                // hidden block still posts its fields, so a save stores
                                // exactly what it did before.
                                $webp_on = !empty($general_settings['enable_webp']);
                                ?>
                                <div id="tr-webp-content" <?php echo $webp_on ? '' : 'hidden'; ?>>
                                <!-- Kwaliteit slider -->
                                <?php $webp_quality = isset($general_settings['webp_quality']) ? (int) $general_settings['webp_quality'] : 80; ?>
                                <div class="tr-field-row tr-slider-row">
                                    <label class="tr-label"><?php tamrank_e('webp_quality', 'Quality'); ?></label>
                                    <div class="tr-slider-wrap">
                                        <input type="range" class="tr-slider" id="webp_quality"
                                            name="tam_rank_general_settings[webp_quality]" min="40" max="100"
                                            value="<?php echo esc_attr($webp_quality); ?>">
                                        <span class="tr-slider-value"><?php echo esc_html($webp_quality); ?></span>
                                    </div>
                                </div>

                                <!-- Convert existing images (new uploads convert automatically when WebP is on) -->
                                <div class="tr-field-row tr-webp-bulk-row">
                                    <button type="button" class="tr-btn tr-btn--secondary" id="tamrank-webp-bulk">
                                        <?php tamrank_e('webp_bulk_button', 'Convert existing images'); ?>
                                    </button>
                                    <span id="tamrank-webp-bulk-status" class="tr-webp-bulk-status"></span>
                                </div>

                                <!-- Geavanceerde instellingen -->
                                <details class="tr-advanced-details">
                                    <summary class="tr-advanced-toggle">
                                        <?php tamrank_e('advanced_settings', 'Advanced settings'); ?>
                                        <i class="tr-advanced-toggle__icon">&#9662;</i>
                                    </summary>
                                    <!-- PNG conversie -->
                                    <div class="tr-toggle-row">
                                        <div class="tr-toggle-row__info">
                                            <p class="tr-toggle-row__label"><?php tamrank_e('convert_png', 'PNG to WebP'); ?>
                                            </p>
                                            <p class="tr-toggle-row__desc">
                                                <?php tamrank_e('convert_png_desc', 'Convert PNG images to WebP.'); ?>
                                            </p>
                                        </div>
                                        <label class="tr-toggle-switch">
                                            <input type="hidden" name="tam_rank_general_settings[convert_png]" value="0">
                                            <input type="checkbox" id="convert_png"
                                                name="tam_rank_general_settings[convert_png]" value="1" <?php checked(isset($general_settings['convert_png']) ? $general_settings['convert_png'] : 1); ?>>
                                            <span class="tr-toggle-track"></span>
                                        </label>
                                    </div>
                                </details>
                                </div><!-- /#tr-webp-content -->

                                <hr class="tr-separator">

                                <!-- Automatische alt/titel bij upload (FREE). Standaard uit. -->
                                <?php
                                // TamRank_Alt_Templates is loaded unconditionally by the
                                // plugin bootstrap; the guard is only here so a
                                // partially-loaded install degrades to a disabled block
                                // instead of a fatal.
                                $alt_tpl_available = class_exists('TamRank_Alt_Templates');
                                $alt_tpl_settings  = $alt_tpl_available
                                    ? TamRank_Alt_Templates::get_settings()
                                    : array('enabled' => false, 'alt_template' => '', 'title_template' => '', 'bulk_enabled' => false);
                                $alt_tpl_enabled      = ! empty($alt_tpl_settings['enabled']);
                                $alt_tpl_placeholders = $alt_tpl_available ? TamRank_Alt_Templates::get_placeholders() : array();

                                // Second, independent switch: filling media that is already in the library.
                                $alt_bulk_available = class_exists('TamRank_Alt_Bulk');
                                $alt_bulk_enabled   = $alt_bulk_available && TamRank_Alt_Bulk::is_enabled();
                                $alt_bulk_state     = $alt_bulk_available
                                    ? TamRank_Alt_Bulk::get_panel_state()
                                    : array('filled' => 0, 'fillable' => 0, 'resume' => null);
                                $alt_bulk_filled    = (int) $alt_bulk_state['filled'];
                                $alt_bulk_resume    = $alt_bulk_state['resume'];

                                // How many images still have an empty alt field.
                                $alt_bulk_fillable  = (int) $alt_bulk_state['fillable'];

                                // The pattern fields serve both switches, so they show
                                // up as soon as EITHER one is on.
                                $alt_fields_visible = $alt_tpl_enabled || $alt_bulk_enabled;
                                ?>
                                <div class="tr-toggle-row">
                                    <div class="tr-toggle-row__info">
                                        <p class="tr-toggle-row__label"><?php tamrank_e('auto_alt_templates', 'Automatic alt text on upload'); ?></p>
                                        <p class="tr-toggle-row__desc">
                                            <?php tamrank_e('auto_alt_templates_desc', 'Fill the alt text of new images from a pattern. Existing alt text is never overwritten.'); ?>
                                        </p>
                                    </div>
                                    <label class="tr-toggle-switch">
                                        <input type="hidden" name="tam_rank_alt_template_settings[enabled]" value="0">
                                        <input type="checkbox" id="tamrank_alt_templates_enabled"
                                            name="tam_rank_alt_template_settings[enabled]" value="1" <?php checked($alt_tpl_enabled); ?>>
                                        <span class="tr-toggle-track"></span>
                                    </label>
                                </div>

                                <?php
                                // Label boven het veld, veld over de volle kaartbreedte: zelfde rijvorm als de kwaliteits-slider hierboven in deze kaart.
                                ?>
                                <div id="tr-alt-templates-content" <?php echo $alt_fields_visible ? '' : 'hidden'; ?>>
                                    <div class="tr-field-row">
                                        <label class="tr-label"
                                            for="tamrank_alt_template"><?php tamrank_e('alt_template_label', 'Alt text pattern'); ?></label>
                                        <input type="text" id="tamrank_alt_template"
                                            name="tam_rank_alt_template_settings[alt_template]" class="tr-input"
                                            value="<?php echo esc_attr($alt_tpl_settings['alt_template']); ?>"
                                            placeholder="<?php echo esc_attr('{filename}'); ?>">
                                    </div>

                                    <div class="tr-field-row">
                                        <label class="tr-label"
                                            for="tamrank_title_template"><?php tamrank_e('media_title_template_label', 'Media title pattern'); ?></label>
                                        <input type="text" id="tamrank_title_template"
                                            name="tam_rank_alt_template_settings[title_template]" class="tr-input"
                                            value="<?php echo esc_attr($alt_tpl_settings['title_template']); ?>"
                                            placeholder="<?php echo esc_attr(tamrank__('media_title_template_placeholder', 'Leave empty to keep the WordPress title')); ?>">
                                    </div>

                                    <p class="tr-field-hint">
                                        <?php tamrank_e('alt_template_placeholders_hint', 'Available placeholders:'); ?>
                                        <?php foreach ($alt_tpl_placeholders as $alt_ph) : ?>
                                            <code><?php echo esc_html($alt_ph); ?></code>
                                        <?php endforeach; ?>
                                    </p>

                                    <details class="tr-advanced-details">
                                        <summary class="tr-advanced-toggle">
                                            <?php tamrank_e('alt_template_how_it_works', 'How filling works'); ?>
                                            <i class="tr-advanced-toggle__icon">&#9662;</i>
                                        </summary>
                                        <p class="tr-field-hint">
                                            <?php tamrank_e('alt_template_never_overwrite', 'TamRank only fills what is still empty. An alt text you wrote yourself is never replaced, and a media title you changed stays as it is.'); ?>
                                        </p>
                                        <p class="tr-field-hint">
                                            <?php tamrank_e('alt_template_unsaved_post_hint', 'Uploading straight into a post you have not saved yet works too: TamRank fills in {post_title} as soon as you save that post, unless you changed the value yourself in the meantime. {category} is often still the default one at that first save.'); ?>
                                        </p>
                                    </details>
                                </div>

                                <?php
                                // ── Existing media (FREE, 1.3.7). Its own switch, off by
                                // default, independent of the upload switch above. While
                                // it is off there is no panel and no button here at all,
                                // and the AJAX routes refuse as well.
                                ?>
                                <div class="tr-toggle-row">
                                    <div class="tr-toggle-row__info">
                                        <p class="tr-toggle-row__label"><?php tamrank_e('alt_bulk_toggle', 'Also fill existing media'); ?></p>
                                        <p class="tr-toggle-row__desc">
                                            <?php tamrank_e('alt_bulk_toggle_desc', 'Adds a button that fills the alt text of images already in your library, in one action. You see what it would write before anything is written, and you can undo it.'); ?>
                                        </p>
                                    </div>
                                    <label class="tr-toggle-switch">
                                        <input type="hidden" name="tam_rank_alt_template_settings[bulk_enabled]" value="0">
                                        <input type="checkbox" id="tamrank_alt_bulk_enabled"
                                            name="tam_rank_alt_template_settings[bulk_enabled]" value="1" <?php checked($alt_bulk_enabled); ?>>
                                        <span class="tr-toggle-track"></span>
                                    </label>
                                </div>

                                <?php
                                // The panel is rendered whether the switch is on or off, and simply carries `hidden` while the SAVED setting is off.
                                ?>
                                <div id="tr-alt-bulk-panel" class="tr-alt-bulk-panel"
                                    data-fillable="<?php echo esc_attr($alt_bulk_fillable); ?>"
                                    <?php echo $alt_bulk_enabled ? '' : 'hidden'; ?>>
                                    <p class="tr-field-hint">
                                        <?php tamrank_e('alt_bulk_explainer', 'Uses the alt text pattern above. Media titles are left alone, images that already have an alt text are left alone, and nothing is written until you have seen the preview and confirmed it.'); ?>
                                    </p>

                                    <p class="tr-field-hint tr-alt-bulk-resume" id="tr-alt-bulk-resume" <?php echo is_array($alt_bulk_resume) ? '' : 'hidden'; ?>>
                                        <?php
                                        printf(
                                            /* translators: 1: number of images already filled in the interrupted run. */
                                            esc_html(tamrank__('alt_bulk_resume_notice', 'A previous run stopped early after %d images. Starting it again picks up where it left off.')),
                                            (int) (is_array($alt_bulk_resume) ? $alt_bulk_resume['filled'] : 0)
                                        );
                                        ?>
                                    </p>

                                    <?php
                                    // What is standing in the library right now, as opposed to what just happened.
                                    ?>
                                    <p id="tr-alt-bulk-filled" class="tr-alt-bulk-filled" <?php echo $alt_bulk_filled > 0 ? '' : 'hidden'; ?>>
                                        <span class="tr-alt-bulk-filled__icon" aria-hidden="true">&#10003;</span>
                                        <span class="tr-alt-bulk-filled__text">
                                            <?php
                                            printf(
                                                /* translators: 1: number of images TamRank filled in. */
                                                esc_html(tamrank__('alt_bulk_filled_notice', '%d images filled by TamRank — you can undo this.')),
                                                (int) $alt_bulk_filled
                                            );
                                            ?>
                                        </span>
                                    </p>

                                    <div class="tr-alt-bulk-actions">
                                        <button type="button" class="tr-btn tr-btn--secondary" id="tr-alt-bulk-preview" <?php disabled($alt_bulk_fillable < 1); ?>>
                                            <?php tamrank_e('alt_bulk_preview_btn', 'Show what would happen'); ?>
                                        </button>
                                        <button type="button" class="tr-btn tr-btn--primary" id="tr-alt-bulk-run" disabled
                                            data-resume="<?php echo esc_attr(is_array($alt_bulk_resume) ? (int) $alt_bulk_resume['after_id'] : 0); ?>">
                                            <?php tamrank_e('alt_bulk_run_btn', 'Fill in alt text'); ?>
                                        </button>
                                        <button type="button" class="tr-btn tr-btn--secondary" id="tr-alt-bulk-undo" <?php disabled($alt_bulk_filled < 1); ?>>
                                            <?php
                                            printf(
                                                /* translators: 1: number of images TamRank filled in. */
                                                esc_html(tamrank__('alt_bulk_undo_btn', 'Undo (%d)')),
                                                (int) $alt_bulk_filled
                                            );
                                            ?>
                                        </button>
                                    </div>

                                    <?php
                                    // Why those two buttons are off.
                                    ?>
                                    <p id="tr-alt-bulk-nothing" class="tr-field-hint tr-alt-bulk-nothing" <?php echo $alt_bulk_fillable > 0 ? 'hidden' : ''; ?>>
                                        <?php tamrank_e('alt_bulk_nothing_left', 'All images already have an alt text — nothing to fill.'); ?>
                                    </p>

                                    <p id="tr-alt-bulk-status" class="tr-alt-bulk-status" role="status" aria-live="polite"></p>
                                    <div id="tr-alt-bulk-result" class="tr-alt-bulk-result"></div>
                                </div>
                            </div>
                        </div>

                        <!-- RSS Feed Card (FREE). Standaard uit, zelfde principe als WebP. -->
                        <?php
                        // TamRank_RSS is loaded unconditionally by the plugin bootstrap;
                        // the guard is only here so a partially-loaded install degrades
                        // to a disabled card instead of a fatal.
                        $rss_available = class_exists('TamRank_RSS');
                        $rss_settings  = $rss_available
                            ? TamRank_RSS::get_settings()
                            : array('enabled' => false, 'before' => '', 'after' => '');
                        $rss_enabled      = ! empty($rss_settings['enabled']);
                        $rss_placeholders = $rss_available ? TamRank_RSS::get_placeholders() : array();

                        // Other SEO plugins add their own paragraph through the same two
                        // filters. get_feed_text_warnings() already returns nothing while
                        // our own feed text is off — read-only, it never touches another
                        // plugin's settings.
                        $rss_conflicts = $rss_available ? TamRank_RSS::get_feed_text_warnings() : array();
                        ?>
                        <div class="tr-card">
                            <div class="tr-card-header">
                                <div>
                                    <h2 class="tr-card-title"><?php tamrank_e('rss_feed', 'RSS feed'); ?></h2>
                                    <p class="tr-card-subtitle">
                                        <?php tamrank_e('rss_feed_desc', 'Add a line before or after every item in your feed, with a link back to the original.'); ?>
                                    </p>
                                </div>
                            </div>
                            <div class="tr-card-body">
                                <div class="tr-toggle-row">
                                    <div class="tr-toggle-row__info">
                                        <p class="tr-toggle-row__label">
                                            <?php tamrank_e('enable_rss_feed', 'Activate feed text'); ?></p>
                                        <p class="tr-toggle-row__desc">
                                            <?php tamrank_e('rss_feed_info', 'Sites that republish your feed then carry a link back to you.'); ?>
                                        </p>
                                    </div>
                                    <label class="tr-toggle-switch">
                                        <input type="hidden" name="tam_rank_rss_settings[enabled]" value="0">
                                        <input type="checkbox" id="tamrank_rss_enabled"
                                            name="tam_rank_rss_settings[enabled]" value="1" <?php checked($rss_enabled); ?>>
                                        <span class="tr-toggle-track"></span>
                                    </label>
                                </div>

                                <div id="tr-rss-content" <?php echo $rss_enabled ? '' : 'hidden'; ?>>
                                    <?php foreach ($rss_conflicts as $rss_conflict) : ?>
                                        <div class="tr-alert tr-alert--warning tr-alert--structured">
                                            <span class="tr-alert__icon" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg></span>
                                            <div class="tr-alert__content">
                                                <p class="tr-alert__title"><?php
                                                    printf(
                                                        esc_html(tamrank__('rss_conflict_title', '%s also puts text in your feed')),
                                                        esc_html($rss_conflict['name'])
                                                    );
                                                ?></p>
                                                <p class="tr-alert__desc"><?php
                                                    printf(
                                                        esc_html(tamrank__('rss_conflict_desc', 'With both switched on, every item in your feed carries two lines. TamRank leaves that setting alone, so it is up to you whether to clear it in %s.')),
                                                        esc_html($rss_conflict['name'])
                                                    );
                                                ?></p>
                                                <p class="tr-rss-conflict-action">
                                                    <a href="<?php echo esc_url($rss_conflict['settings_url']); ?>"><?php
                                                        printf(
                                                            esc_html(tamrank__('rss_conflict_link', 'Open the feed setting in %s')),
                                                            esc_html($rss_conflict['name'])
                                                        );
                                                    ?></a>
                                                </p>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>

                                    <div class="tr-field-row">
                                        <label class="tr-label"
                                            for="tamrank_rss_before"><?php tamrank_e('rss_before_label', 'Text before each item'); ?></label>
                                        <textarea id="tamrank_rss_before" name="tam_rank_rss_settings[before]"
                                            class="tr-textarea" rows="2"
                                            placeholder="<?php echo esc_attr(tamrank__('rss_before_placeholder', 'This post first appeared on %SITELINK%.')); ?>"><?php echo esc_textarea($rss_settings['before']); ?></textarea>
                                    </div>

                                    <hr class="tr-separator">

                                    <div class="tr-field-row">
                                        <label class="tr-label"
                                            for="tamrank_rss_after"><?php tamrank_e('rss_after_label', 'Text after each item'); ?></label>
                                        <textarea id="tamrank_rss_after" name="tam_rank_rss_settings[after]"
                                            class="tr-textarea" rows="2"
                                            placeholder="<?php echo esc_attr(tamrank__('rss_after_placeholder', 'Read the original: %POSTLINK%.')); ?>"><?php echo esc_textarea($rss_settings['after']); ?></textarea>
                                    </div>

                                    <p class="tr-field-hint">
                                        <?php tamrank_e('rss_placeholders_hint', 'Available placeholders:'); ?>
                                        <?php foreach ($rss_placeholders as $rss_ph) : ?>
                                            <code><?php echo esc_html($rss_ph); ?></code>
                                        <?php endforeach; ?>
                                    </p>
                                </div>
                            </div>
                        </div>

                        <?php
                        // P8 seam (1.3.14): cards for this tab, inside the settings
                        // form, above the .htaccess card (which stays last). The
                        // Search appearance and Breadcrumbs cards moved to their own
                        // tab below and hang on tamrank_settings_search_appearance_cards.
                        do_action('tamrank_settings_technical_cards');
                        ?>

                        <?php
                        // The heading only when the card itself renders: on
                        // multisite a subsite admin gets no .htaccess card at all.
                        if (!is_multisite() || is_super_admin()) : ?>
                            <h2 class="tr-section-heading" id="tr-tech-server"><?php echo esc_html($tr_tech_groups['tr-tech-server']); ?></h2>
                            <p class="tr-section-intro"><?php tamrank_e('tech_group_server_intro', 'Server rules for advanced users. A wrong rule can take your site offline, so TamRank checks and backs up first.'); ?></p>
                        <?php endif; ?>

                        <!-- .htaccess Editor Card (FREE). Deliberately the LAST
                             card in this tab: advanced, can break the site on a
                             wrong rule, so it sits below the everyday settings
                             (Sam, 12 jul 2026). -->
                        <?php TamRank_Htaccess_Editor::render_card(); ?>

                    </div><!-- /technical -->

                    <!-- ═══════════════════════════════════════════════════════
                         TAB 5 — Search appearance (#search-appearance), 1.3.14.
                         Title/description templates and breadcrumbs: how pages
                         show up, as opposed to how they are crawled. Inside the
                         same form, so the save path is unchanged.
                         ═══════════════════════════════════════════════════════ -->
                    <div id="search-appearance" class="tr-tab-panel">
                        <?php do_action('tamrank_settings_search_appearance_cards'); ?>
                    </div><!-- /search-appearance -->

                    <!-- ═══════════════════════════════════════════════════════
                         TAB 5 — Licentie (#license)
                         ═══════════════════════════════════════════════════════ -->
                    <div id="license" class="tr-tab-panel">
                        <?php
                        // The license tab has three states, all rendered by the tam-rank-pro add-on via seams (cluster-15 strip): 1.
                        ?>
                        <?php if ($is_license_active && has_action('tamrank_settings_license_active')): ?>
                            <?php do_action('tamrank_settings_license_active', $license_info, $credits_info); ?>
                        <?php elseif (tamrank_pro_addon_installed() && has_action('tamrank_settings_license_form')): ?>
                            <?php do_action('tamrank_settings_license_form', $license_info); ?>
                        <?php else: ?>
                            <?php $this->render_license_tab_free(); ?>
                        <?php endif; ?>
                    </div><!-- /license -->

                    <!-- ═══════════════════════════════════════════════════════
                         TAB 6 — Import / Export (#import-export)
                         ═══════════════════════════════════════════════════════ -->
                    <div id="import-export" class="tr-tab-panel">
                        <?php $this->render_import_export_tab(); ?>
                    </div><!-- /import-export -->

                    <!-- Save Bar -->
                    <div class="tr-save-bar">
                        <button type="submit"
                            class="tr-btn tr-btn--primary"><?php tamrank_e('save_settings', 'Save Settings'); ?></button>
                        <span class="tr-save-feedback"><?php tamrank_e('settings_saved', 'Settings saved!'); ?></span>
                    </div>

                </form>

                <?php $this->render_footer(); ?>
            </div>
        </div>

        <?php ob_start(); ?>
            jQuery(document).ready(function ($) {
                // Two tabs carry nothing this form saves, so the save bar leaves
                // the screen there instead of standing around greyed out (Sam,
                // 16 aug: a faded button above a tab with nothing to save is
                // noise, and the tooltip explaining it does not earn its place).
                //
                // One list for both tabs, built in PHP, so a tab drops out of it
                // the moment it does have something to save: with PRO the AI
                // Assistant tab holds real settings again and keeps its save bar.
                var tabsWithoutSave = <?php
                    $tr_no_save_tabs = array();

                    // Save only when the add-on renders actual AI settings.
                    if (!tam_rank_can_use_feature('ai_meta_generator') || !has_action('tamrank_settings_ai_assistant')) {
                        $tr_no_save_tabs[] = '#ai-assistent';
                    }

                    // License never stores anything through this form, in any of
                    // its three states — the key field posts to the activation
                    // AJAX, not to options.php.
                    $tr_no_save_tabs[] = '#license';

                    echo wp_json_encode($tr_no_save_tabs);
                ?>;
                function toggleSaveButton() {
                    var hash = window.location.hash || '#general';
                    var $saveBar = $('.tr-save-bar');
                    if (tabsWithoutSave.indexOf(hash) !== -1) {
                        $saveBar.hide();
                    } else {
                        $saveBar.show();
                    }
                }
                toggleSaveButton();
                $(window).on('hashchange', toggleSaveButton);
                $('.tr-pill-nav .tr-pill').on('click', function () {
                    setTimeout(toggleSaveButton, 50);
                });

                // Preserve active tab on form submit
                $('.tam-rank-form').on('submit', function () {
                    if (window.location.hash) {
                        sessionStorage.setItem('tam_rank_active_tab', window.location.hash);
                    }
                });
                if (sessionStorage.getItem('tam_rank_active_tab')) {
                    var savedTab = sessionStorage.getItem('tam_rank_active_tab');
                    window.location.hash = savedTab;
                    sessionStorage.removeItem('tam_rank_active_tab');
                    // admin.js already ran its tab init before this inline block,
                    // so setting the hash alone leaves the General panel showing.
                    // The hashchange listener there normally catches it; call it
                    // outright as well for the case where the hash was already
                    // savedTab and no event fires.
                    if (window.TamRank && typeof window.TamRank.activateTabFromHash === 'function') {
                        window.TamRank.activateTabFromHash();
                    }
                    toggleSaveButton();
                }

                // Compression toggle show/hide quality slider
                $('#enable_compression').on('change', function () {
                    var qualityRow = document.getElementById('tr-compression-quality');
                    if (qualityRow) {
                        if (this.checked) { qualityRow.removeAttribute('hidden'); } else { qualityRow.setAttribute('hidden', ''); }
                    }
                });

                // WebP toggle: quality, bulk conversion and PNG only while on.
                var webpToggle = document.getElementById('enable_webp');
                var webpContent = document.getElementById('tr-webp-content');
                if (webpToggle && webpContent) {
                    webpToggle.addEventListener('change', function () {
                        if (webpToggle.checked) { webpContent.removeAttribute('hidden'); } else { webpContent.setAttribute('hidden', ''); }
                    });
                }

                // RSS feed toggle
                var rssToggle = document.getElementById('tamrank_rss_enabled');
                var rssContent = document.getElementById('tr-rss-content');
                if (rssToggle && rssContent) {
                    rssToggle.addEventListener('change', function () {
                        if (rssToggle.checked) { rssContent.removeAttribute('hidden'); } else { rssContent.setAttribute('hidden', ''); }
                    });
                }

                // Automatic alt/title templates toggle. The pattern fields serve
                // both switches, so they stay visible while EITHER is on — the
                // two stored settings are still written from two separate
                // checkboxes and never touch each other.
                var altTplToggle = document.getElementById('tamrank_alt_templates_enabled');
                var altBulkToggle = document.getElementById('tamrank_alt_bulk_enabled');
                var altTplContent = document.getElementById('tr-alt-templates-content');
                function tamrankAltFieldsSync() {
                    if (!altTplContent) { return; }
                    var wanted = (altTplToggle && altTplToggle.checked) || (altBulkToggle && altBulkToggle.checked);
                    if (wanted) { altTplContent.removeAttribute('hidden'); } else { altTplContent.setAttribute('hidden', ''); }
                }
                if (altTplToggle) { altTplToggle.addEventListener('change', tamrankAltFieldsSync); }
                // The bulk switch saves itself; showing and hiding its panel is
                // tamrank-alt-bulk.js's job, because that is where the nonce and
                // the fresh counts live. All that is left here is the pattern
                // fields, which both switches share.
                if (altBulkToggle) { altBulkToggle.addEventListener('change', tamrankAltFieldsSync); }

                // Robots.txt toggle
                var robotsToggle = document.getElementById('tamrank_robots_enabled');
                var robotsContent = document.getElementById('tr-robots-content');
                if (robotsToggle && robotsContent) {
                    robotsToggle.addEventListener('change', function () {
                        if (robotsToggle.checked) { robotsContent.removeAttribute('hidden'); } else { robotsContent.setAttribute('hidden', ''); }
                    });
                }

                // Regenerate sitemap
                $('#regenerate-sitemap').on('click', function () {
                    var button = $(this);
                    button.prop('disabled', true).text('<?php echo esc_js(tamrank__('generating', 'Generating...')); ?>');
                    $.ajax({
                        url: ajaxurl, type: 'POST',
                        data: { action: 'tam_rank_regenerate_sitemap', nonce: '<?php echo esc_js(wp_create_nonce('tam_rank_nonce')); ?>' },
                        success: function (response) {
                            if (response.success) {
                                window.TamRank.notify('<?php echo esc_js(tamrank__('sitemap_regenerated', 'Sitemap regenerated successfully!')); ?>', 'success');
                            } else {
                                // TamRank.errorText, niet de ajaxErrorText-alias: die
                                // staat in het inline-script van de Redirects-tab en is
                                // hier niet in scope (ReferenceError).
                                window.TamRank.notify('<?php echo esc_js(tamrank__('sitemap_error', 'An error occurred: ')); ?>' + window.TamRank.errorText(response, ''), 'error');
                            }
                        },
                        error: function () {
                            window.TamRank.notify('<?php echo esc_js(tamrank__('sitemap_generate_error', 'An error occurred while generating the sitemap.')); ?>', 'error');
                        },
                        complete: function () {
                            button.prop('disabled', false).text('<?php echo esc_js(tamrank__('regenerate_sitemap', 'Regenerate sitemap')); ?>');
                        }
                    });
                });

                // Deactivate-license JS moved to the tam-rank-pro add-on; it is
                // emitted with the active-state license tab (cluster-15 strip).
            });
        <?php wp_add_inline_script('tam-rank-admin', ob_get_clean()); ?>
        <?php
    }

    // pagespeed_page() render moved to the tam-rank-pro add-on
    // (tam-rank-pro/admin/class-pro-pagespeed-page.php), cluster-1 Free/PRO strip.

    // content_strategy_page() (Topical Authority render) moved to the tam-rank-pro
    // add-on (tam-rank-pro/admin/class-pro-topical-authority-page.php), cluster-2 strip.

    public function audit_page()
    {
        // Freemium: Basis SEO audit is gratis voor iedereen
        // Volledige audit features worden in de audit-page.php zelf gecontroleerd
        TamRank_Audit_Page::render_audit_page();
    }

    public function schema_page()
    {
        // Schema Builder is a FREE feature (auto schema detection included)
        // Call the standalone render function
        tamrank_schema_render_admin_page();
    }

    public function monitor_404_page()
    {
        // The 404 Monitor (logging + list + redirect creation) is FREE. The
        // optional PRO add-on can extend the list through the do_action/filter
        // seams below; with no add-on present every seam is a no-op.
        global $wpdb, $tam_rank_redirect_suggestions;

        $table_name = $wpdb->prefix . 'tam_rank_404_log';
        $per_page = 50;
        $page = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request inspection (admin page / OAuth callback / menu detection); no state-changing action to protect.
        $offset = ($page - 1) * $per_page;

        // Optional list filter value, passed through to the add-on seam below.
        $filter = isset($_GET['filter']) ? sanitize_text_field(wp_unslash($_GET['filter'])) : 'all'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request inspection (admin page / OAuth callback / menu detection); no state-changing action to protect.

        // The dashboard signal card links here with tr_since=<unix seconds of the previous signal scan>, so the URLs it counted can be found withou...
        $tr_since_raw = (isset($_GET['tr_since']) && is_string($_GET['tr_since'])) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request inspection (admin page / OAuth callback / menu detection); no state-changing action to protect.
            ? sanitize_text_field(wp_unslash($_GET['tr_since'])) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request inspection; no state-changing action to protect.
            : '';
        $tr_since = ctype_digit($tr_since_raw) ? absint($tr_since_raw) : 0;
        if ($tr_since > time()) {
            $tr_since = 0;
        }

        // A task row on the dashboard is about one URL, so its link says which: tr_url=<the logged url>.
        $tr_url = isset($_GET['tr_url']) && is_string($_GET['tr_url']) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request inspection (admin page / OAuth callback / menu detection); no state-changing action to protect.
            ? sanitize_text_field(wp_unslash($_GET['tr_url'])) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request inspection; no state-changing action to protect.
            : '';
        // Both sides read the same wall clock: the log rows and the scan option
        // are written with current_time('mysql') and WordPress keeps the default
        // timezone on UTC, so gmdate() turns the timestamp back into exactly the
        // string strtotime() parsed on the card side.
        $tr_since_sql = $tr_since > 0 ? gmdate('Y-m-d H:i:s', $tr_since) : '';
        // Same threshold the card calls heavy, read from the detector so the two
        // can never drift apart.
        $tr_heavy_hits = class_exists('TamRank_Signal_Detector_404') ? TamRank_Signal_Detector_404::HEAVY_HITS : 3;

        // A 404 that already has an active redirect is fixed, so it drops out of
        // the list and out of both counters. Filtered, never deleted: the log
        // keeps its history, and switching the rule off puts the URL right back
        // on this page. The predicate rides inside the existing queries, so it
        // costs no extra query — see TamRank_404_Resolution.
        $unresolved_and = class_exists('TamRank_404_Resolution')
            ? ' AND ' . TamRank_404_Resolution::unresolved_sql_for_column('url')
            : '';

        // Scanner noise (TamRank_404_Noise). Hard probes never became a row;
        // flagged twijfel rows are hidden by default, left out of both stat
        // cards, and shown on their own behind the "Show noise" pill.
        $tr_show_noise = isset($_GET['tr_noise']) && '1' === $_GET['tr_noise']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- read-only list toggle, compared against a literal
        $tr_noise_ready = class_exists('TamRank_404_Noise') && TamRank_404_Noise::schema_ready();
        $real_and  = $tr_noise_ready ? ' AND ' . TamRank_404_Noise::real_sql() : '';
        $noise_and = $tr_noise_ready ? ' AND ' . TamRank_404_Noise::noise_sql() : ' AND 1=0';

        $real_where = ($unresolved_and . $real_and === '') ? '' : 'WHERE 1=1' . $unresolved_and . $real_and;
        $noise_where = 'WHERE 1=1' . $unresolved_and . $noise_and;
        $base_where = $tr_show_noise ? $noise_where : $real_where;

        /**
         * Count the distinct still-broken URLs behind a WHERE clause.
         *
         * The exact rules are already inside $where. Only a site with active
         * regex rules pays for the second step, and then it is one extra query
         * per counter — never one per row.
         */
        $tr_count_open = function ($where) use ($wpdb, $table_name) {
            if (!class_exists('TamRank_404_Resolution') || !TamRank_404_Resolution::has_regex_rules()) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- direct query on a custom plugin table (tam_rank_404_log); only the table identifier and an already-prepared WHERE fragment are interpolated; admin-context read, caching not applicable
                return (int) $wpdb->get_var("SELECT COUNT(DISTINCT url) FROM $table_name $where");
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- direct query on a custom plugin table (tam_rank_404_log); only the table identifier and an already-prepared WHERE fragment are interpolated; admin-context read, caching not applicable
            $urls = (array) $wpdb->get_col("SELECT DISTINCT url FROM $table_name $where");
            return count(TamRank_404_Resolution::drop_regex_resolved($urls));
        };

        // Optional extra WHERE clause supplied by the PRO add-on (returns an
        // already-prepared fragment). It ANDs onto the free clause above.
        $where_clause = (string) apply_filters('tamrank_404_list_where', $base_where, $filter, $table_name);

        // Get 404 logs gegroepeerd per URL
        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB.UnescapedDBParameter -- direct query on a custom plugin table (tam_rank_404_log); only the $table_name table identifier and the already-prepared $where_clause fragment are interpolated, user values use prepare() placeholders; admin-context read, caching not applicable
        // Optional extra SELECT columns supplied by the PRO add-on (a fragment
        // beginning with a comma). The free query selects no extra columns.
        $extra_columns = (string) apply_filters('tamrank_404_list_columns', '');
        if ($tr_show_noise && $tr_noise_ready) {
            $extra_columns .= ', MAX(noise) as tr_noise';
        }
        // With a window the first hit per URL comes along, and the rows inside it sort above the rest.
        $tr_since_column = $tr_since > 0 ? ', MIN(timestamp) as tr_first_hit' : '';
        $tr_since_order  = $tr_since > 0
            ? $wpdb->prepare('(MIN(timestamp) >= %s) DESC, ', $tr_since_sql)
            : '';
        // Sorted in SQL and not in PHP for the same reason the window is: a URL
        // with two hits would otherwise sit on page three, and that is exactly
        // the row the task sent the user to look at.
        $tr_url_order = ('' !== $tr_url)
            ? $wpdb->prepare('(url = %s) DESC, ', $tr_url)
            : '';
        $logs = $wpdb->get_results($wpdb->prepare(
            "SELECT url, COUNT(*) as hits, MAX(timestamp) as timestamp,
                    MIN(id) as id{$extra_columns}{$tr_since_column}
             FROM $table_name $where_clause
             GROUP BY url
             ORDER BY {$tr_url_order}{$tr_since_order}hits DESC
             LIMIT %d OFFSET %d",
            $per_page,
            $offset
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB.UnescapedDBParameter

        // Same regex step as the counters, over the rows about to be rendered.
        if (!empty($logs) && class_exists('TamRank_404_Resolution') && TamRank_404_Resolution::has_regex_rules()) {
            $tr_open_urls = array_flip(TamRank_404_Resolution::drop_regex_resolved(wp_list_pluck($logs, 'url')));
            $logs = array_values(array_filter($logs, function ($log) use ($tr_open_urls) {
                return isset($tr_open_urls[$log->url]);
            }));
        }

        // Totaal aantal unieke URLs (met filter)
        $total_logs = $tr_count_open($where_clause);
        $total_pages = ceil($total_logs / $per_page);

        // Statistieken: always the real 404s, also while the noise list is open.
        $count_all = $tr_count_open($real_where);
        $count_this_week = $tr_count_open('WHERE timestamp >= DATE_SUB(NOW(), INTERVAL 7 DAY)' . $unresolved_and . $real_and);
        $count_noise = $tr_noise_ready ? $tr_count_open($noise_where) : 0;
        // Clear log truncates the whole table, so its confirmation counts every
        // logged URL: noise and already-redirected rows included.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- direct query on a custom plugin table (tam_rank_404_log); only the table identifier is interpolated; admin-context read, caching not applicable
        $tr_clear_total = (int) $wpdb->get_var("SELECT COUNT(DISTINCT url) FROM $table_name");
        $tr_probe_totals = class_exists('TamRank_404_Noise') ? TamRank_404_Noise::hard_totals(7) : array();
        $tr_probe_sum = array_sum($tr_probe_totals);

        // How many still-open URLs fall inside the window. Grouped on url, so it
        // counts URLs and not hits, and it walks the same WHERE the list walks --
        // the line above the table must not promise more rows than are there.
        $tr_new_count = 0;
        if ($tr_since > 0) {
            // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB.UnescapedDBParameter -- direct query on a custom plugin table (tam_rank_404_log); only the table identifier and the already-prepared WHERE fragment are interpolated, the cutoff binds via prepare(); admin-context read, caching not applicable
            $tr_new_urls = (array) $wpdb->get_col($wpdb->prepare(
                "SELECT url FROM $table_name $where_clause GROUP BY url HAVING MIN(timestamp) >= %s",
                $tr_since_sql
            ));
            // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB.UnescapedDBParameter
            if (class_exists('TamRank_404_Resolution') && TamRank_404_Resolution::has_regex_rules()) {
                $tr_new_urls = TamRank_404_Resolution::drop_regex_resolved($tr_new_urls);
            }
            $tr_new_count = count($tr_new_urls);
        }

        // Pending redirect suggestions (count on the Review suggestions button)
        $suggestion_counts = $tam_rank_redirect_suggestions ? $tam_rank_redirect_suggestions->count_suggestions() : array('pending' => 0, 'accepted' => 0, 'dismissed' => 0);
        ?>
        <div class="wrap tr-page-wrap tr-page-wrap--narrow">

            <?php // WP core moves admin notices after .wp-header-end; without it they land under the h1, inside the card. ?>
            <hr class="wp-header-end">

            <!-- Page Header: one card (title + one line + actions), counters on its bottom edge -->
            <section class="tr-404-hero" aria-label="<?php echo esc_attr(tamrank__('404_monitor', '404 Monitor')); ?>">
                <div class="tr-404-hero-top">
                    <div class="tr-404-hero-main">
                        <h1 class="tr-404-page-title"><?php tamrank_e('404_monitor', '404 Monitor'); ?></h1>
                        <p class="tr-404-page-subtitle">
                            <?php
                            echo esc_html(tamrank__('404_monitor_lead', 'Broken links visitors land on, with the fix next to each one.'));
                            // Retention note: pulls the live filter value so the copy
                            // always matches the actual retention window.
                            $tr_404_retention = (int) apply_filters('tamrank_404_retention_days', 90);
                            if ($tr_404_retention > 0) {
                                echo ' ' . esc_html(sprintf(
                                    /* translators: %d = number of days 404 entries are kept */
                                    tamrank__('404_monitor_kept', 'Kept for %d days; bot probes are counted, not listed.'),
                                    $tr_404_retention
                                ));
                            } else {
                                echo ' ' . esc_html(tamrank__('404_monitor_probes_note', 'Bot probes are counted, not listed.'));
                            }
                            ?>
                        </p>
                    </div>
                    <div class="tr-404-header-actions">
                        <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin.php?page=tam-rank-404&export_404_csv=1'), 'tam_rank_export_404_csv')); ?>" id="tr-404-export" class="tr-btn tr-btn--ghost tr-btn--sm">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M5 21h14"/>
                            </svg>
                            <?php tamrank_e('export_csv', 'Export CSV'); ?>
                        </a>
                        <?php ob_start(); ?>
                        (function(){
                            var btn = document.getElementById('tr-404-export');
                            if (!btn) return;
                            btn.addEventListener('click', function() {
                                setTimeout(function() {
                                    if (typeof TamRankToast !== 'undefined') {
                                        TamRankToast.success(
                                            '<?php echo esc_js(tamrank__('export_complete', 'Export complete')); ?>',
                                            '<?php echo esc_js(tamrank__('csv_downloaded', 'CSV file downloaded')); ?>'
                                        );
                                    }
                                }, 1000);
                            });
                        })();
                        <?php wp_add_inline_script('tam-rank-admin', ob_get_clean()); ?>
                        <div class="tr-404-more">
                            <button type="button" id="tr-404-more" class="tr-btn tr-btn--ghost tr-btn--sm tr-404-more-toggle"
                                aria-label="<?php echo esc_attr(tamrank__('404_more_actions', 'More actions')); ?>"
                                aria-expanded="false" aria-controls="tr-404-more-menu" aria-haspopup="true">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="1.8"/><circle cx="12" cy="12" r="1.8"/><circle cx="19" cy="12" r="1.8"/></svg>
                            </button>
                            <div class="tr-404-more-menu" id="tr-404-more-menu" hidden>
                                <div class="tr-404-more-items">
                                    <button type="button" id="tr-404-clear-log" class="tr-404-more-item tr-404-more-item--danger">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/></svg>
                                        <?php echo esc_html(tamrank__('404_clear_log_menu', 'Clear log…')); ?>
                                    </button>
                                </div>
                                <div class="tr-404-more-confirm" id="tr-404-clear-confirm" hidden>
                                    <span><?php
                                        echo wp_kses(
                                            sprintf(
                                                /* translators: %s = number of logged 404 URLs */
                                                esc_html(tamrank__('404_clear_log_confirm', 'Delete all %s logged 404s? Your redirects stay. This can\'t be undone.')),
                                                '<strong>' . esc_html(number_format_i18n($tr_clear_total)) . '</strong>'
                                            ),
                                            array('strong' => array())
                                        );
                                    ?></span>
                                    <div class="tr-404-more-confirm-row">
                                        <button type="button" id="tr-404-clear-yes" class="tr-btn tr-btn--destructive tr-btn--sm"><?php tamrank_e('clear_log', 'Clear log'); ?></button>
                                        <button type="button" id="tr-404-clear-no" class="tr-btn tr-btn--ghost tr-btn--sm"><?php tamrank_e('cancel', 'Cancel'); ?></button>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php if ($suggestion_counts['pending'] > 0): ?>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=tam-rank-redirects#tr-redirect-suggestions')); ?>" class="tr-btn tr-btn--primary tr-404-review-btn">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m13 6 6 6-6 6"/></svg>
                                <?php echo esc_html(tamrank__('404_review_suggestions', 'Review suggestions')); ?>
                                <span class="tr-404-review-count"><?php echo esc_html(number_format_i18n($suggestion_counts['pending'])); ?></span>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="tr-404-hero-bottom">
                    <span class="tr-404-metric"><?php tamrank_e('total_404s', 'Total 404s'); ?> <strong class="tr-404-metric-value"><?php echo esc_html(number_format_i18n($count_all)); ?></strong></span>
                    <span class="tr-404-metric-divider" aria-hidden="true"></span>
                    <span class="tr-404-metric"><?php tamrank_e('new_this_week', 'New this week'); ?> <strong class="tr-404-metric-value"><?php echo esc_html(number_format_i18n($count_this_week)); ?></strong></span>
                    <?php
                    /** Optional extra counters on the header card's bottom edge for the PRO add-on. */
                    do_action('tamrank_404_header_metrics');

                    // No PRO teaser in the header (1.3.14, Sam 1 nov).
                    ?>
                </div>
            </section>

            <?php if ($tr_probe_sum > 0) : ?>
                <details class="tr-404-probes">
                    <summary><?php echo esc_html(sprintf(
                        /* translators: %s = number of blocked scanner probes */
                        tamrank__('404_probes_blocked', '%s scanner probes blocked (7 days)'),
                        number_format_i18n($tr_probe_sum)
                    )); ?></summary>
                    <p class="tr-404-probes-desc"><?php echo esc_html(tamrank__('404_probes_desc', 'Requests that never point at a real page. They are counted per day and not logged, so they cannot push real 404s out of the log.')); ?></p>
                    <ul class="tr-404-probes-list">
                        <?php foreach ($tr_probe_totals as $tr_cls => $tr_n) : ?>
                            <li><span><?php echo esc_html(TamRank_404_Noise::label($tr_cls)); ?></span><strong><?php echo esc_html(number_format_i18n($tr_n)); ?></strong></li>
                        <?php endforeach; ?>
                    </ul>
                </details>
            <?php endif; ?>

            <!-- Filter tabs + search on one line -->
            <div class="tr-404-toolbar">
                <div class="tr-404-filter-pills" role="navigation" aria-label="<?php echo esc_attr(tamrank__('404_filter_label', 'Filter 404s')); ?>">
                    <a href="<?php echo esc_url(remove_query_arg('tr_noise', add_query_arg(array('filter' => 'all', 'paged' => 1)))); ?>"
                        class="tr-404-pill <?php echo ($filter === 'all' && !$tr_show_noise) ? 'active' : ''; ?>">
                        <?php tamrank_e('filter_all', 'All'); ?>
                        <span class="tr-404-pill-count"><?php echo number_format($count_all); ?></span>
                    </a>
                    <?php
                    /**
                     * Optional extra filter pills for the PRO add-on. FREE shows
                     * only the All pill.
                     *
                     * @since 1.2.0
                     * @param string $filter Active filter value.
                     */
                    do_action('tamrank_404_toolbar_extra', $filter);
                    ?>
                    <?php if ($count_noise > 0 || $tr_show_noise) : ?>
                        <a href="<?php echo esc_url($tr_show_noise ? remove_query_arg(array('tr_noise', 'paged')) : add_query_arg(array('tr_noise' => '1', 'filter' => 'all', 'paged' => 1))); ?>"
                            class="tr-404-pill tr-404-pill--noise <?php echo $tr_show_noise ? 'active' : ''; ?>"
                            data-tr-tooltip="<?php echo esc_attr(tamrank__('404_noise_pill_tip', 'Probably scanner noise: guessed app routes, company pages and PWA files. Kept 7 days, counted nowhere.')); ?>">
                            <?php echo esc_html(tamrank__('404_show_noise', 'Show noise')); ?>
                            <span class="tr-404-pill-count"><?php echo number_format($count_noise); ?></span>
                        </a>
                    <?php endif; ?>
                </div>
                <div class="tr-404-search">
                    <svg class="tr-404-search-icon" width="16" height="16" viewBox="0 0 24 24" fill="none"
                        stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <circle cx="11" cy="11" r="8" />
                        <line x1="21" y1="21" x2="16.65" y2="16.65" />
                    </svg>
                    <input type="text" id="tr-404-search" class="tr-input"
                        aria-label="<?php echo esc_attr(tamrank__('search_urls', 'Search URLs...')); ?>"
                        placeholder="<?php tamrank_e('search_urls', 'Search URLs...'); ?>">
                </div>
            </div>

            <?php // ===== LOGS VIEW ===== ?>

                <?php
                /**
                 * Optional active-filter chip bar for the PRO add-on. The add-on
                 * reads the request itself; FREE renders nothing.
                 *
                 * @since 1.2.0
                 * @param string $table_name The 404 log table name.
                 */
                do_action('tamrank_404_list_top_bar', $table_name);

                // One line above the table, naming the window the card handed
                // over and offering the way back out of it. It is echoed from
                // inside this block on purpose: without the parameter nothing is
                // echoed and not one byte of the markup around it moves.
                if ('' !== $tr_url) {
                    // Same shape as the tr_since line right below: name what is
                    // being pointed at, and offer the way back to the full list.
                    printf(
                        '<p class="tr-404-since-note">%1$s &middot; <a href="%2$s">%3$s</a></p>',
                        esc_html(sprintf(
                            /* translators: %s = the 404 URL the dashboard task pointed at */
                            tamrank__('404_url_note', 'Highlighted below: %s'),
                            $tr_url
                        )),
                        esc_url(remove_query_arg('tr_url')),
                        esc_html(tamrank__('404_since_show_all', 'Show all'))
                    );
                }

                if ($tr_since > 0) {
                    // The date reads in the same numeric format as the Date
                    // column right below, so the line and the rows cannot
                    // disagree about which moment is meant.
                    $tr_since_label = gmdate('d-m-Y H:i', $tr_since);
                    $tr_since_text  = ($tr_new_count === 1)
                        ? sprintf(
                            /* translators: %s = date and time of the previous scan */
                            tamrank__('404_since_note_one', 'One new 404 since %s'),
                            $tr_since_label
                        )
                        : sprintf(
                            /* translators: 1: number of new 404 URLs, 2: date and time of the previous scan */
                            tamrank__('404_since_note_many', '%1$s new 404s since %2$s'),
                            number_format_i18n($tr_new_count),
                            $tr_since_label
                        );
                    printf(
                        '<p class="tr-404-since-note">%1$s &middot; <a href="%2$s">%3$s</a></p>',
                        esc_html($tr_since_text),
                        esc_url(remove_query_arg('tr_since')),
                        esc_html(tamrank__('404_since_show_all', 'Show all'))
                    );
                }
                ?>

                <?php if (!empty($logs)): ?>
                    <div class="tr-404-table-wrap">
                        <table class="tr-404-table">
                            <thead>
                                <tr>
                                    <th><input type="checkbox" class="tr-check tr-404-checkbox" id="tr-404-select-all"></th>
                                    <th><?php tamrank_e('404_url', '404 URL'); ?></th>
                                    <?php
                                    /**
                                     * Optional extra column header for the PRO add-on;
                                     * FREE-only renders nothing, keeping the header and
                                     * body column counts aligned.
                                     *
                                     * @since 1.2.0
                                     */
                                    do_action('tamrank_404_extra_column_header');
                                    ?>
                                    <th class="tr-th-center"><?php tamrank_e('hits', 'Hits'); ?></th>
                                    <th><?php tamrank_e('date', 'Date'); ?></th>
                                    <th><?php tamrank_e('actions', 'Actions'); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($logs as $log):
                                    // Inside the window this row is one of the ones
                                    // the card counted; the heavy threshold is the
                                    // detector's own, not a second opinion. Folded
                                    // into the foreach tag so the markup below keeps
                                    // its exact whitespace when there is no window.
                                    $tr_first_hit = ($tr_since > 0 && isset($log->tr_first_hit) && is_scalar($log->tr_first_hit) && '' !== $log->tr_first_hit)
                                        ? strtotime((string) $log->tr_first_hit)
                                        : false;
                                    $tr_is_new   = (false !== $tr_first_hit && $tr_first_hit >= $tr_since);
                                    $tr_row_attr = '';
                                    if ($tr_is_new) {
                                        $tr_row_attr = (int) $log->hits >= $tr_heavy_hits
                                            ? ' class="tr-404-row-new tr-404-row-new--heavy"'
                                            : ' class="tr-404-row-new"';
                                    }
                                    // The one row a dashboard task pointed at. It
                                    // borrows the window's highlight because it
                                    // says the same thing, and it wins from that
                                    // highlight when both would apply.
                                    $tr_is_target = ('' !== $tr_url && $log->url === $tr_url);
                                    if ($tr_is_target) {
                                        $tr_row_attr = ' class="tr-404-row-new tr-404-row-target"';
                                    }
                                    ?>
                                    <tr data-url="<?php echo esc_attr($log->url); ?>"<?php echo $tr_row_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- one of two literal class attributes chosen above; carries no request or database value ?>>
                                        <td><input type="checkbox" class="tr-check tr-404-checkbox tr-404-row-check"
                                                value="<?php echo esc_attr($log->url); ?>"></td>
                                        <td class="tr-404-url-cell"><span class="tr-404-url"><?php echo esc_html($log->url); ?></span><?php if (!empty($log->tr_noise)): ?><span class="tr-404-noise-badge"><?php echo esc_html(tamrank__('404_noise_badge', 'Noise')); ?> · <?php echo esc_html(class_exists('TamRank_404_Noise') ? TamRank_404_Noise::label(TamRank_404_Noise::class_of((string) $log->tr_noise)) : ''); ?></span><?php endif; ?><?php if ($tr_is_new): ?><span class="tr-404-new-badge"><?php echo esc_html(tamrank__('404_new_since_scan', 'New since previous scan')); ?></span><?php endif; ?></td>
                                        <?php
                                        /** Optional extra column cell for the PRO add-on, rendered per row; FREE-only renders nothing. */
                                        do_action('tamrank_404_extra_column_cell', $log);
                                        ?>
                                        <td class="tr-404-hits <?php echo $log->hits >= 10 ? 'tr-404-hits--high' : ''; ?>">
                                            <?php echo number_format((int) $log->hits); ?></td>
                                        <td class="tr-404-date"><?php
                                            // De kolom timestamp is nullable (tam-rank.php: "datetime DEFAULT CURRENT_TIMESTAMP").
                                            $log_ts = (isset($log->timestamp) && is_scalar($log->timestamp) && '' !== $log->timestamp)
                                                ? strtotime((string) $log->timestamp)
                                                : false;
                                            if (false !== $log_ts) {
                                                echo esc_html(gmdate('d-m-Y H:i', $log_ts));
                                            } else {
                                                printf(
                                                    '<span aria-hidden="true">&mdash;</span><span class="screen-reader-text">%s</span>',
                                                    esc_html(tamrank__('unknown', 'Unknown'))
                                                );
                                            }
                                        ?></td>
                                        <td>
                                            <button type="button" class="tr-404-redirect-btn" data-url="<?php echo esc_attr($log->url); ?>">
                                                <?php tamrank_e('redirect', 'Redirect'); ?> &rarr;
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Bulk Action Bar -->
                    <div class="tr-404-bulk-bar" id="tr-404-bulk-bar">
                        <div class="tr-404-bulk-bar-left">
                            <span class="tr-404-bulk-count" id="tr-404-bulk-count">0</span>
                            <span><?php tamrank_e('selected', 'selected'); ?></span>
                        </div>
                        <div class="tr-404-bulk-bar-actions">
                            <button type="button" class="tr-404-bulk-redirect"
                                id="tr-404-bulk-redirect"><?php tamrank_e('create_redirect', 'Create Redirect'); ?></button>
                            <button type="button" class="tr-404-bulk-ignore"
                                id="tr-404-bulk-ignore"><?php tamrank_e('ignore', 'Ignore'); ?></button>
                        </div>
                        <button type="button" class="tr-404-bulk-close" id="tr-404-bulk-close" aria-label="<?php echo esc_attr(tamrank__('close', 'Close')); ?>">&times;</button>
                    </div>

                    <!-- Pagination -->
                    <?php if ($total_pages > 1): ?>
                        <div class="tr-404-pagination">
                            <span><?php echo wp_kses_post(sprintf(tamrank__('page_of', 'Page %1$s of %2$s'), '<strong>' . (int) $page . '</strong>', '<strong>' . (int) $total_pages . '</strong>')); ?></span>
                            <div>
                                <?php
                                $pagination_base = add_query_arg(array('filter' => $filter, 'view' => 'logs'));
                                echo wp_kses_post(paginate_links(array(
                                    'base' => add_query_arg('paged', '%#%', $pagination_base),
                                    'format' => '',
                                    'prev_text' => '&laquo; ' . tamrank__('prev', 'Previous'),
                                    'next_text' => tamrank__('next', 'Next') . ' &raquo;',
                                    'total' => $total_pages,
                                    'current' => $page,
                                    'mid_size' => 2,
                                    'end_size' => 1,
                                )));
                                ?>
                            </div>
                        </div>
                    <?php endif; ?>

                <?php else: ?>
                    <!-- Empty State -->
                    <div class="tr-404-empty">
                        <div class="tr-404-empty-icon">
                            <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                <circle cx="12" cy="12" r="10" />
                                <path d="M8 14s1.5 2 4 2 4-2 4-2" />
                                <circle cx="9" cy="9" r="1" fill="currentColor" />
                                <circle cx="15" cy="9" r="1" fill="currentColor" />
                            </svg>
                        </div>
                        <p class="tr-404-empty-text">
                            <?php if ($filter !== 'all'): ?>
                                <?php tamrank_e('no_404_errors_filter', 'No 404 errors found with this filter.'); ?>
                            <?php else: ?>
                                <?php tamrank_e('no_404_errors', 'No 404 errors found.'); ?>
                            <?php endif; ?>
                        </p>
                    </div>
                <?php endif; ?>

            <!-- Slide-in Redirect Panel -->
            <div class="tr-404-panel-overlay" id="tr-404-panel-overlay"></div>
            <div class="tr-404-panel" id="tr-404-panel">
                <div class="tr-404-panel-header">
                    <h3 class="tr-404-panel-title"><?php tamrank_e('create_redirect', 'Create redirect'); ?></h3>
                    <button type="button" class="tr-404-panel-close" id="tr-404-panel-close" aria-label="<?php echo esc_attr(tamrank__('close', 'Close')); ?>"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><line x1="6" y1="6" x2="18" y2="18"></line><line x1="6" y1="18" x2="18" y2="6"></line></svg></button>
                </div>
                <div class="tr-404-panel-body">
                    <!-- Single source -->
                    <div class="tr-404-panel-field" id="tr-404-panel-source-field">
                        <label class="tr-404-panel-label">404 URL</label>
                        <div class="tr-404-panel-source-box">
                            <span class="tr-404-panel-source-url" id="tr-404-panel-source"></span>
                        </div>
                        <div class="tr-404-panel-source-meta" id="tr-404-panel-source-meta"></div>
                    </div>
                    <!-- Bulk sources -->
                    <div class="tr-404-panel-field tr-404-panel-bulk-info" id="tr-404-panel-bulk-info" style="display:none;">
                        <label class="tr-404-panel-label">404 URLs</label>
                        <div class="tr-404-panel-bulk-list" id="tr-404-panel-bulk-list"></div>
                    </div>
                    <!-- Target URL -->
                    <div class="tr-404-panel-field">
                        <label class="tr-404-panel-label"><?php tamrank_e('redirect_to', 'Redirect to'); ?></label>
                        <?php
                        /*
                         * The placeholder used to be the homepage URL, which reads as a
                         * suggestion. The Redirects form's neutral example path instead.
                         */
                        ?>
                        <input type="text" class="tr-input tr-404-panel-target-input" id="tr-404-panel-target"
                            placeholder="<?php echo esc_attr(tamrank__('to_url_placeholder', 'https://yourwebsite.com/new-page')); ?>"
                            data-home-url="<?php echo esc_url(home_url('/')); ?>">
                        <?php
                        /*
                         * Shown for any status outside 3xx, exactly like the note under
                         * the To field on the Redirects screen. Same string, so the two
                         * places cannot start explaining the same rule differently.
                         */
                        ?>
                        <span class="tr-404-panel-note" id="tr-404-panel-notarget-note" hidden><?php
                            echo esc_html(tamrank__('to_url_not_needed_no_target', 'Not needed for this status: the page is not being forwarded, so there is nothing to point at.'));
                        ?></span>
                        <span class="tr-404-panel-note tr-404-panel-note--warn" id="tr-404-panel-home-note" hidden><?php
                            echo esc_html(tamrank__('redirect_home_warning_short', 'Google usually counts a redirect to the homepage as a soft 404. No real replacement? Choose 410.'));
                        ?></span>
                    </div>
                    <!-- Redirect type -->
                    <div class="tr-404-panel-field">
                        <label class="tr-404-panel-label"><?php tamrank_e('redirect_type', 'Redirect type'); ?></label>
                        <label class="tr-404-panel-radio is-recommended">
                            <input type="radio" name="tr-404-redirect-type" value="301" checked>
                            <span class="tr-404-panel-radio-dot"></span>
                            <span class="tr-404-panel-radio-content">
                                <strong>301 — Permanent (<?php tamrank_e('recommended', 'recommended'); ?>)</strong>
                                <span
                                    class="tr-404-panel-radio-desc"><?php tamrank_e('301_desc', 'Use this when the page has moved permanently.'); ?></span>
                            </span>
                        </label>
                        <div class="tr-404-panel-divider"></div>
                        <details class="tr-404-panel-advanced">
                            <summary><?php tamrank_e('advanced', 'Advanced'); ?></summary>
                            <div class="tr-404-panel-advanced-options">
                                <label class="tr-404-panel-radio">
                                    <input type="radio" name="tr-404-redirect-type" value="302">
                                    <span class="tr-404-panel-radio-dot"></span>
                                    <span class="tr-404-panel-radio-content">
                                        <strong>302 — Temporary</strong>
                                        <span
                                            class="tr-404-panel-radio-desc"><?php tamrank_e('302_desc', 'Temporary redirect.'); ?></span>
                                    </span>
                                </label>
                                <label class="tr-404-panel-radio">
                                    <input type="radio" name="tr-404-redirect-type" value="307">
                                    <span class="tr-404-panel-radio-dot"></span>
                                    <span class="tr-404-panel-radio-content">
                                        <strong>307 — Temporary (strict)</strong>
                                        <span
                                            class="tr-404-panel-radio-desc"><?php tamrank_e('307_desc', 'Preserves the HTTP method.'); ?></span>
                                    </span>
                                </label>
                                <label class="tr-404-panel-radio">
                                    <input type="radio" name="tr-404-redirect-type" value="410">
                                    <span class="tr-404-panel-radio-dot"></span>
                                    <span class="tr-404-panel-radio-content">
                                        <strong>410 — Gone</strong>
                                        <span
                                            class="tr-404-panel-radio-desc"><?php tamrank_e('410_desc', 'Page has been permanently removed.'); ?></span>
                                    </span>
                                </label>
                                <label class="tr-404-panel-radio">
                                    <input type="radio" name="tr-404-redirect-type" value="451">
                                    <span class="tr-404-panel-radio-dot"></span>
                                    <span class="tr-404-panel-radio-content">
                                        <strong><?php echo esc_html(tamrank__('redirect_type_451', '451 - Unavailable for legal reasons')); ?></strong>
                                        <span
                                            class="tr-404-panel-radio-desc"><?php tamrank_e('451_desc', 'Page is withheld on legal grounds.'); ?></span>
                                    </span>
                                </label>
                            </div>
                        </details>
                    </div>
                </div>
                <div class="tr-404-panel-footer">
                    <button type="button" class="tr-btn tr-btn--primary tr-404-panel-save-btn"
                        id="tr-404-panel-save"><?php tamrank_e('save_redirect', 'Save redirect'); ?></button>
                    <button type="button" class="tr-404-panel-cancel-link"
                        id="tr-404-panel-cancel"><?php tamrank_e('cancel', 'Cancel'); ?></button>
                </div>
            </div>

            <?php $this->render_footer(); ?>
        </div>
        <?php
    }

    public function redirects_page()
    {
        // Redirects is a FREE feature (incl. the local self-learning engine)
        // Only advanced features like regex redirects, redirect chains, and smart matching v2 (AI) are PRO
        global $wpdb, $tam_rank_redirect_suggestions;

        $table_name = $wpdb->prefix . 'tam_rank_redirects';

        // Get redirect suggestions data
        $all_suggestions = $tam_rank_redirect_suggestions ? $tam_rank_redirect_suggestions->get_suggestions(40, 'pending') : array();
        $suggestion_counts = $tam_rank_redirect_suggestions ? $tam_rank_redirect_suggestions->count_suggestions() : array('pending' => 0, 'accepted' => 0, 'dismissed' => 0);

        // Get learning stats
        $learning_stats = $tam_rank_redirect_suggestions ? $tam_rank_redirect_suggestions->get_learning_stats() : array('total_decisions' => 0, 'acceptance_rate' => 0, 'last_learning' => 0);

        // Handle form submissions — store notice for rendering inside form card
        $redir_notice = '';
        $redir_notice_type = '';
        if (isset($_POST['action']) && $_POST['action'] === 'add_redirect' && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'] ?? '')), 'tam_rank_nonce')) {
            $source = sanitize_text_field(wp_unslash($_POST['source_url'] ?? ''));
            $match_type = sanitize_key(wp_unslash($_POST['match_type'] ?? 'exact'));
            $match_type = ($match_type === 'regex') ? 'regex' : 'exact';
            // A regex target may carry $1..$9 backreferences, which sanitize_url()
            // keeps; the pattern itself is vetted by TamRank_Redirect_Regex.
            $target = sanitize_url(wp_unslash($_POST['target_url'] ?? ''));
            $type = sanitize_text_field(wp_unslash($_POST['redirect_type'] ?? ''));

            global $tam_rank_redirect_manager;
            if ($tam_rank_redirect_manager) {
                $result = $tam_rank_redirect_manager->create_redirect($source, $target, $type, false, $match_type);
                if (is_wp_error($result)) {
                    $redir_notice_type = 'error';
                    $redir_notice = esc_html($result->get_error_message());
                } else {
                    $redir_notice_type = 'success';
                    // translators: %s is the source URL/path the redirect forwards from.
                    $redir_notice = sprintf( __('Redirect created. Traffic from <strong>%s</strong> is now being forwarded.', 'tam-rank'), esc_html($source) );
                }
            } elseif ($match_type === 'regex') {
                // The manager is what owns the regex guard. Without it there is
                // no safe path to store a pattern, so refuse rather than write
                // an unvetted regex straight into the table.
                $redir_notice_type = 'error';
                $redir_notice = esc_html(tamrank__('regex_error_unavailable', 'Regex redirects are unavailable right now. Reload the page and try again.'));
            } elseif (class_exists('TamRank_Redirect_Regex') && TamRank_Redirect_Regex::looks_like_pattern($source)) {
                // Same refusal as the manager: without it this fallback would
                // be the one path that still stores a pattern as a dead path.
                $redir_notice_type = 'error';
                $redir_notice = esc_html(tamrank__('regex_looks_like_pattern', 'This looks like a regex pattern, but Match is set to Exact. Set Match to Regex to forward every matching path, or enter a plain path such as /old-page.'));
            } else {
                $wpdb->suppress_errors();
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- direct write on a custom plugin table (tam_rank_redirects); values bound via $wpdb->insert() format array; admin-context write, caching not applicable
                $result = $wpdb->insert(
                    $table_name,
                    array(
                        'source_url' => $source,
                        'target_url' => $target,
                        'redirect_type' => $type,
                        'match_type' => 'exact',
                        'active' => 1
                    ),
                    array('%s', '%s', '%s', '%s', '%d')
                );
                $wpdb->suppress_errors(false);

                if ($result) {
                    $redir_notice_type = 'success';
                    // translators: %s is the source URL/path the redirect forwards from.
                    $redir_notice = sprintf( __('Redirect created. Traffic from <strong>%s</strong> is now being forwarded.', 'tam-rank'), esc_html($source) );
                } elseif (strpos($wpdb->last_error, 'Duplicate entry') !== false) {
                    $redir_notice_type = 'warning';
                    // translators: %s is the source URL/path that already has a redirect.
                    $redir_notice = sprintf( __('A redirect for <strong>%s</strong> already exists. Remove the existing redirect first if you want to change it.', 'tam-rank'), esc_html($source) );
                } else {
                    $redir_notice_type = 'error';
                    $redir_notice = __('Could not create the redirect. Check the entered URLs and try again.', 'tam-rank');
                }
            }
        }

        // Get redirects
        $redirects = $wpdb->get_results("SELECT * FROM $table_name ORDER BY created_at DESC"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- direct query on a custom plugin table (tam_rank_redirects); only the table identifier is interpolated, no user input in query; admin-context read, caching not applicable
        $redirect_count = count($redirects);

        // Filter logic
        $filter = isset($_GET['filter']) ? sanitize_text_field(wp_unslash($_GET['filter'])) : 'all'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request inspection (admin page / OAuth callback / menu detection); no state-changing action to protect.
        $auto_count = 0;
        $manual_count = 0;
        $import_count = 0;
        // Three buckets, checked in this order.
        foreach ($redirects as $r) {
            if (!empty($r->auto_generated)) {
                $auto_count++;
            } elseif (isset($r->created_by) && $r->created_by === 'import') {
                $import_count++;
            } else {
                $manual_count++;
            }
        }
        $base_url = admin_url('admin.php?page=tam-rank-redirects');

        // Filter displayed redirects
        $filtered_redirects = $redirects;
        if ($filter === 'auto') {
            $filtered_redirects = array_filter($redirects, function ($r) {
                return !empty($r->auto_generated);
            });
        } elseif ($filter === 'import') {
            $filtered_redirects = array_filter($redirects, function ($r) {
                return empty($r->auto_generated) && isset($r->created_by) && $r->created_by === 'import';
            });
        } elseif ($filter === 'manual') {
            // Mirrors the counting above: Manual is what is left after Auto and
            // Import, so the three pills add up to All.
            $filtered_redirects = array_filter($redirects, function ($r) {
                return empty($r->auto_generated) && !(isset($r->created_by) && $r->created_by === 'import');
            });
        }
        ?>
        <div class="wrap tr-page-wrap">


            <!-- Page Header -->
            <div class="tr-redir-page-header">
                <div>
                    <h1 class="tr-redir-page-title"><?php tamrank_e('redirect_manager', 'Redirect Manager'); ?></h1>
                    <p class="tr-redir-page-subtitle">
                        <?php tamrank_e('redirect_manager_desc', 'Manage all redirects on your website'); ?>
                    </p>
                </div>
                <div class="tr-redir-ie-wrap">
                    <button type="button" id="toggle-import-export" class="tr-btn tr-btn--md tr-btn--secondary">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z" />
                            <polyline points="14 2 14 8 20 8" />
                        </svg>
                        <?php tamrank_e('import_export', 'Import / Export'); ?>
                        <svg id="import-export-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none"
                            stroke="currentColor" stroke-width="2">
                            <polyline points="6 9 12 15 18 9" />
                        </svg>
                    </button>

                    <!-- Import/Export Dropdown -->
                    <div id="import-export-panel" class="tr-redir-ie-dropdown">
                        <div class="tr-redir-csv-label"><?php tamrank_e('csv_format', 'CSV Format'); ?></div>
                        <code class="tr-redir-csv-code">/old-url,https://example.com/new-url,301</code>

                        <div class="tr-redir-ie-actions">
                            <button type="button" id="download-csv-template" class="tr-redir-ie-btn tr-redir-ie-btn--secondary">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                    stroke-width="2">
                                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                                    <polyline points="7 10 12 15 17 10" />
                                    <line x1="12" y1="15" x2="12" y2="3" />
                                </svg>
                                <?php tamrank_e('template', 'Template'); ?>
                            </button>
                            <button type="button" id="export-redirects" class="tr-redir-ie-btn tr-redir-ie-btn--primary">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                    stroke-width="2">
                                    <path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4M17 8l-5-5-5 5M12 3v12" />
                                </svg>
                                <?php tamrank_e('export_csv', 'Export CSV'); ?>
                            </button>
                            <input type="file" id="import-file" accept=".csv" style="display: none;">
                            <button type="button" id="select-import-file" class="tr-redir-ie-btn tr-redir-ie-btn--secondary">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                    stroke-width="2">
                                    <path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4M7 10l5 5 5-5M12 15V3" />
                                </svg>
                                <?php tamrank_e('select_csv', 'Select CSV'); ?>
                            </button>
                            <button type="button" id="import-redirects" class="tr-redir-ie-btn tr-redir-ie-btn--primary"
                                style="display: none;">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                    stroke-width="2">
                                    <polyline points="20 6 9 17 4 12" />
                                </svg>
                                <?php tamrank_e('import_csv', 'Import CSV'); ?>
                            </button>
                        </div>

                        <div id="import-file-name" class="tr-redir-import-filename">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z" />
                                <polyline points="14 2 14 8 20 8" />
                            </svg>
                            <span id="selected-file-name"></span>
                        </div>
                        <div id="import-result" class="tr-redir-import-result"></div>
                    </div>
                </div>
            </div>

            <!-- Add New Redirect Form -->
            <div class="tr-redir-add-card">
                <div class="tr-redir-add-title"><?php tamrank_e('add_redirect', 'Add Redirect'); ?></div>
                <form method="post" class="tr-redir-add-form">
                    <input type="hidden" name="action" value="add_redirect">
                    <input type="hidden" name="nonce" value="<?php echo esc_attr(wp_create_nonce('tam_rank_nonce')); ?>">
                    <div class="tr-redir-add-row">
                    <div class="tr-redir-add-field tr-redir-add-field--match">
                        <label class="tr-redir-add-label">
                            <?php tamrank_e('match_type', 'Match'); ?>
                            <span class="tr-tooltip tr-tooltip--bottom tr-tooltip--lg">
                                <button type="button" class="tr-tooltip-trigger" aria-label="<?php echo esc_attr(tamrank__('tooltip_more_info', 'More information')); ?>" aria-describedby="tt-match-type">
                                    <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                        stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                        <circle cx="12" cy="12" r="10" />
                                        <line x1="12" y1="16" x2="12" y2="12" />
                                        <line x1="12" y1="8" x2="12.01" y2="8" />
                                    </svg>
                                </button>
                                <span class="tr-tooltip__bubble" role="tooltip" id="tt-match-type">
                                    <strong><?php tamrank_e('match_type_exact', 'Exact'); ?></strong>
                                    <?php tamrank_e('match_type_exact_desc', 'Forwards one specific path.'); ?><br><br>
                                    <strong><?php tamrank_e('match_type_regex', 'Regex'); ?></strong>
                                    <?php tamrank_e('match_type_regex_desc', 'Forwards every path matching a pattern, for example ^/blog/(.*)$. Type the pattern without slashes around it; $1 to $9 in the target URL fill in what the pattern captured.'); ?>
                                </span>
                            </span>
                        </label>
                        <select name="match_type" id="tr-redir-match-type" class="tr-redir-type-select">
                            <option value="exact"><?php tamrank_e('match_type_exact', 'Exact'); ?></option>
                            <option value="regex"><?php tamrank_e('match_type_regex', 'Regex'); ?></option>
                        </select>
                    </div>
                    <div class="tr-redir-add-field tr-redir-add-field--from">
                        <label class="tr-redir-add-label" for="tr-redir-source-url">
                            <span id="tr-redir-source-label"
                                data-label-exact="<?php echo esc_attr(tamrank__('from_url', 'From URL (relative path)')); ?>"
                                data-label-regex="<?php echo esc_attr(tamrank__('from_url_regex', 'From URL (regex pattern)')); ?>"><?php tamrank_e('from_url', 'From URL (relative path)'); ?></span>
                        </label>
                        <input type="text" name="source_url"
                            id="tr-redir-source-url"
                            placeholder="<?php echo esc_attr(tamrank__('from_url_placeholder', '/old-page')); ?>"
                            data-placeholder-exact="<?php echo esc_attr(tamrank__('from_url_placeholder', '/old-page')); ?>"
                            data-placeholder-regex="<?php echo esc_attr(tamrank__('from_url_placeholder_regex', '^/blog/(.*)$')); ?>"
                            required class="tr-redir-add-input">
                    </div>
                    <div class="tr-redir-add-field tr-redir-add-field--to">
                        <label class="tr-redir-add-label"><?php tamrank_e('to_url', 'To URL (full path)'); ?></label>
                        <?php
                        /* `required` stays in the markup and is lifted by the script below for any status outside 3xx — a 410 Gone and a 451 Unavailable For Legal... */
                        ?>
                        <input type="url" name="target_url"
                            id="tr-redir-target-url"
                            placeholder="<?php echo esc_attr(tamrank__('to_url_placeholder', 'https://yourwebsite.com/new-page')); ?>"
                            data-placeholder-exact="<?php echo esc_attr(tamrank__('to_url_placeholder', 'https://yourwebsite.com/new-page')); ?>"
                            data-placeholder-regex="<?php echo esc_attr(tamrank__('to_url_placeholder_regex', 'https://yourwebsite.com/news/$1')); ?>"
                            data-home-url="<?php echo esc_url(home_url('/')); ?>"
                            required
                            class="tr-redir-add-input">
                        <span class="tr-redir-add-note" id="tr-redir-notarget-note" hidden><?php
                            echo esc_html(tamrank__('to_url_not_needed_no_target', 'Not needed for this status: the page is not being forwarded, so there is nothing to point at.'));
                        ?></span>
                    </div>
                    <div class="tr-redir-add-field tr-redir-add-field--type">
                        <label class="tr-redir-add-label">
                            <?php tamrank_e('redirect_type', 'Type'); ?>
                            <?php
                            // All standard redirect status codes are available to every user.
                            $label_307 = tamrank__('redirect_type_307', '307 - Temporary');
                            $label_410 = tamrank__('redirect_type_410', '410 - Gone');
                            $label_451 = tamrank__('redirect_type_451', '451 - Unavailable for legal reasons');
                            ?>
                            <span class="tr-tooltip tr-tooltip--bottom tr-tooltip--lg">
                                <button type="button" class="tr-tooltip-trigger" aria-label="<?php echo esc_attr(tamrank__('tooltip_more_info', 'More information')); ?>" aria-describedby="tt-redirect-type">
                                    <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                        stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                        <circle cx="12" cy="12" r="10" />
                                        <line x1="12" y1="16" x2="12" y2="12" />
                                        <line x1="12" y1="8" x2="12.01" y2="8" />
                                    </svg>
                                </button>
                                <span class="tr-tooltip__bubble" role="tooltip" id="tt-redirect-type">
                                    <strong><?php tamrank_e('redirect_type_301', '301 - Permanent'); ?></strong>
                                    <?php tamrank_e('redirect_type_301_desc', 'Page has moved permanently. Search engines update their index.'); ?><br><br>
                                    <strong><?php tamrank_e('redirect_type_302', '302 - Temporary'); ?></strong>
                                    <?php tamrank_e('redirect_type_302_desc', 'Page is temporarily moved. Original URL stays indexed.'); ?><br><br>
                                    <strong><?php echo esc_html($label_307); ?></strong>
                                    <?php tamrank_e('redirect_type_307_desc', 'Like 302, but preserves HTTP method (POST stays POST).'); ?><br><br>
                                    <strong><?php echo esc_html($label_410); ?></strong>
                                    <?php tamrank_e('redirect_type_410_desc', 'Page is permanently deleted. Search engines remove from index.'); ?><br><br>
                                    <strong><?php echo esc_html($label_451); ?></strong>
                                    <?php tamrank_e('redirect_type_451_desc', 'Page is withheld on legal grounds, for example after a takedown request. Search engines remove it from the index, and the status says why.'); ?>
                                </span>
                            </span>
                        </label>
                        <select name="redirect_type" id="tr-redir-status-type" class="tr-redir-type-select">
                            <option value="301">301</option>
                            <option value="302">302</option>
                            <option value="307">307</option>
                            <option value="410">410</option>
                            <option value="451">451</option>
                        </select>
                    </div>
                    <button type="submit" id="btn-add-redirect" class="tr-btn tr-btn--md tr-btn--primary">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <line x1="12" y1="5" x2="12" y2="19" />
                            <line x1="5" y1="12" x2="19" y2="12" />
                        </svg>
                        <?php tamrank_e('add_button', 'Add'); ?>
                    </button>
                    </div>
                    <p class="tr-redir-add-hint" id="tr-redir-add-hint"
                        data-hint-exact="<?php echo esc_attr(tamrank__('redirect_hint_exact', 'From URL: the path visitors request, for example /old-page. Only that one path is forwarded.')); ?>"
                        data-hint-regex="<?php echo esc_attr(tamrank__('redirect_hint_regex', 'From URL: a pattern without slashes around it, for example ^/blog/(.*)$. Put $1 in the To URL for what (.*) captured — https://yourwebsite.com/news/$1 — otherwise every match lands on the same page. A pattern runs against the full URI including the query string: ^/blog/(.*)$ takes ?utm_source=... along, ^/blog/([^?]*) stops at the question mark.')); ?>">
                        <?php echo esc_html(tamrank__('redirect_hint_exact', 'From URL: the path visitors request, for example /old-page. Only that one path is forwarded.')); ?>
                    </p>
                    <?php
                    /*
                     * In the flow under the hint, not absolutely under the To field
                     * like the note there: the hint runs the full row width, so an
                     * absolutely placed line lands on top of it.
                     */
                    ?>
                    <p class="tr-redir-home-warning" id="tr-redir-home-note" hidden><?php
                        echo esc_html(tamrank__('redirect_home_warning_short', 'Google usually counts a redirect to the homepage as a soft 404. No real replacement? Choose 410.'));
                    ?></p>
                </form>
                <?php if ($redir_notice): ?>
                    <div class="tr-alert tr-alert--<?php echo esc_attr($redir_notice_type); ?>" style="margin-top: var(--tr-space-3);">
                        <div class="tr-alert__content"><p class="tr-alert__desc"><?php echo wp_kses_post($redir_notice); ?></p></div>
                        <button type="button" class="tr-alert__close" aria-label="<?php echo esc_attr(tamrank__('dismiss', 'Dismiss')); ?>">&times;</button>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Redirects Table -->
            <div class="tr-redir-table-wrap">
                <!-- Section Header with Filter Pills -->
                <div class="tr-redir-section-header">
                    <span class="tr-redir-section-title"><?php tamrank_e('existing_redirects', 'Existing Redirects'); ?></span>
                    <span class="tr-redir-count-pill"><?php echo esc_html($redirect_count); ?></span>

                    <div class="tr-pill-nav">
                        <a href="<?php echo esc_url($base_url); ?>"
                            class="tr-pill <?php echo $filter === 'all' ? 'is-active' : ''; ?>">
                            <?php tamrank_e('filter_all', 'All'); ?> <span>(<?php echo esc_html($redirect_count); ?>)</span>
                        </a>
                        <a href="<?php echo esc_url($base_url . '&filter=auto'); ?>"
                            class="tr-pill <?php echo $filter === 'auto' ? 'is-active' : ''; ?>">
                            <?php tamrank_e('filter_auto', 'Auto'); ?> <span>(<?php echo esc_html($auto_count); ?>)</span>
                        </a>
                        <a href="<?php echo esc_url($base_url . '&filter=import'); ?>"
                            class="tr-pill <?php echo $filter === 'import' ? 'is-active' : ''; ?>">
                            <?php tamrank_e('filter_import', 'Import'); ?> <span>(<?php echo esc_html($import_count); ?>)</span>
                        </a>
                        <a href="<?php echo esc_url($base_url . '&filter=manual'); ?>"
                            class="tr-pill <?php echo $filter === 'manual' ? 'is-active' : ''; ?>">
                            <?php tamrank_e('filter_manual', 'Manual'); ?> <span>(<?php echo esc_html($manual_count); ?>)</span>
                        </a>
                    </div>

                    <div class="tr-redir-section-actions">
                        <?php
                        /**
                         * Fires in the redirects table toolbar. Add-ons (e.g. the PRO
                         * redirect-chain detector) hook this to inject their own controls.
                         */
                        do_action('tamrank_redirects_toolbar');
                        ?>
                        <div class="tr-redir-search-wrap">
                            <svg class="tr-redir-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none"
                                stroke="currentColor" stroke-width="2">
                                <circle cx="11" cy="11" r="8" />
                                <line x1="21" y1="21" x2="16.65" y2="16.65" />
                            </svg>
                            <input type="text" id="redirect-search" placeholder="<?php echo esc_attr(tamrank__('search_placeholder', 'Search...')); ?>" class="tr-redir-search-input">
                        </div>
                    </div>
                </div>

                <!-- Table -->
                <?php if (!empty($filtered_redirects)): ?>
                    <table class="tr-redir-table">
                        <thead>
                            <tr>
                                <th><?php tamrank_e('from', 'From'); ?></th>
                                <th><?php tamrank_e('to', 'To'); ?></th>
                                <th class="tr-th-center" style="width: 60px;"><?php tamrank_e('redirect_type', 'Type'); ?></th>
                                <th class="tr-th-center" style="width: 65px;"><?php tamrank_e('source', 'Source'); ?></th>
                                <th class="tr-th-center" style="width: 50px;"><?php tamrank_e('hits', 'Hits'); ?></th>
                                <th class="tr-th-center" style="width: 60px;"><?php tamrank_e('status', 'Status'); ?></th>
                                <?php
                                /** Fires in the redirects table header row, for an add-on extra column header. */
                                do_action('tamrank_redirects_chain_column_header');
                                ?>
                                <th class="tr-th-center" style="width: <?php echo esc_attr(apply_filters('tamrank_redirects_actions_col_width', 100)); ?>px;">
                                    <?php tamrank_e('actions', 'Actions'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($filtered_redirects as $redirect): ?>
                                <tr class="redirect-row <?php echo !$redirect->active ? 'is-inactive' : ''; ?>"
                                    data-id="<?php echo (int) $redirect->id; ?>"
                                    data-source="<?php echo esc_attr($redirect->source_url); ?>"
                                    data-target="<?php echo esc_attr($redirect->target_url); ?>"
                                    data-type="<?php echo esc_attr($redirect->redirect_type); ?>"
                                    data-match-type="<?php echo esc_attr(isset($redirect->match_type) && $redirect->match_type === 'regex' ? 'regex' : 'exact'); ?>">
                                    <?php $is_regex_rule = isset($redirect->match_type) && $redirect->match_type === 'regex'; ?>
                                    <?php
                                    /* A pattern stored on Exact can never fire: exact matching is a string comparison, so it would take a visitor literally requesting /^/old/(... */
                                    $pattern_on_exact = !$is_regex_rule
                                        && class_exists('TamRank_Redirect_Regex')
                                        && TamRank_Redirect_Regex::looks_like_pattern($redirect->source_url);
                                    ?>
                                    <td data-search="<?php echo esc_attr($redirect->source_url); ?>">
                                        <?php // The marker trails the pattern: every From cell then starts on the same x. ?>
                                        <span class="tr-redir-from-cell">
                                            <code class="tr-redir-url-code"><?php echo esc_html($redirect->source_url); ?></code>
                                            <?php if ($is_regex_rule): ?>
                                                <span class="tr-redir-match-note"
                                                    data-tr-tooltip="<?php echo esc_attr(tamrank__('match_type_regex_badge_tip', 'Pattern rule: forwards every path that matches this pattern.')); ?>"><?php tamrank_e('match_type_regex_label', 'regex'); ?></span>
                                            <?php elseif ($pattern_on_exact): ?>
                                                <span class="tr-redir-match-note tr-redir-match-note--warn"
                                                    data-tr-tooltip="<?php echo esc_attr(tamrank__('regex_looks_like_pattern', 'This looks like a regex pattern, but Match is set to Exact. Set Match to Regex to forward every matching path, or enter a plain path such as /old-page.')); ?>"><?php tamrank_e('match_type_pattern_on_exact_label', 'never matches'); ?></span>
                                            <?php endif; ?>
                                        </span>
                                    </td>
                                    <td data-search="<?php echo esc_attr($redirect->target_url); ?>">
                                        <?php if (trim((string) $redirect->target_url) === ''): ?>
                                            <?php // A 410 has no destination. An empty <a href> would link to this admin page. ?>
                                            <span class="tr-redir-no-target" aria-hidden="true">&mdash;</span>
                                        <?php elseif ($is_regex_rule): ?>
                                            <?php // A regex target can carry $1..$9, so it is not a clickable URL. ?>
                                            <code class="tr-redir-url-code"><?php echo esc_html($redirect->target_url); ?></code>
                                        <?php else: ?>
                                            <a href="<?php echo esc_url($redirect->target_url); ?>" target="_blank"
                                                rel="noopener noreferrer"
                                                class="tr-redir-to-link"><?php echo esc_html($redirect->target_url); ?></a>
                                        <?php endif; ?>
                                    </td>
                                    <td class="tr-th-center">
                                        <span
                                            class="tr-redir-type-badge tr-redir-type-badge--<?php echo esc_attr($redirect->redirect_type); ?>"><?php echo esc_html($redirect->redirect_type); ?></span>
                                    </td>
                                    <td class="tr-th-center">
                                        <?php if (!empty($redirect->auto_generated) && $redirect->auto_generated): ?>
                                            <span
                                                class="tr-redir-source-badge tr-redir-source-badge--auto"><?php tamrank_e('auto', 'Auto'); ?></span>
                                        <?php elseif (isset($redirect->created_by) && $redirect->created_by === 'import'): ?>
                                            <span
                                                class="tr-redir-source-badge tr-redir-source-badge--import"><?php tamrank_e('import', 'Import'); ?></span>
                                        <?php else: ?>
                                            <span
                                                class="tr-redir-source-badge tr-redir-source-badge--manual"><?php tamrank_e('manual', 'Manual'); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="tr-th-center">
                                        <?php echo number_format((int) $redirect->hits); ?>
                                    </td>
                                    <td class="tr-th-center">
                                        <span class="tr-redir-status">
                                            <span
                                                class="tr-redir-status-dot tr-redir-status-dot--<?php echo $redirect->active ? 'active' : 'inactive'; ?>"></span>
                                            <span
                                                class="tr-redir-status-label"><?php echo esc_html($redirect->active ? tamrank__('active', 'Active') : tamrank__('inactive', 'Inactive')); ?></span>
                                        </span>
                                    </td>
                                    <?php
                                    /** Fires in each redirect row for an add-on extra column cell. @param object $redirect */
                                    do_action('tamrank_redirects_chain_column_cell', $redirect);
                                    ?>
                                    <td class="tr-th-center">
                                        <div class="tr-redir-actions">
                                            <button type="button"
                                                class="toggle-redirect tr-redir-action-btn tr-redir-action-btn--<?php echo $redirect->active ? 'toggle-active' : 'toggle-inactive'; ?>"
                                                data-id="<?php echo esc_attr($redirect->id); ?>" data-active="<?php echo esc_attr($redirect->active); ?>"
                                                data-tr-tooltip="<?php echo $redirect->active ? esc_attr(tamrank__('deactivate', 'Deactivate')) : esc_attr(tamrank__('activate', 'Activate')); ?>">
                                                <?php if ($redirect->active): ?>
                                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="white"
                                                        stroke-width="2">
                                                        <rect x="6" y="4" width="4" height="16" />
                                                        <rect x="14" y="4" width="4" height="16" />
                                                    </svg>
                                                <?php else: ?>
                                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="white"
                                                        stroke-width="2">
                                                        <polygon points="5 3 19 12 5 21 5 3" />
                                                    </svg>
                                                <?php endif; ?>
                                            </button>
                                            <button type="button"
                                                class="edit-redirect tr-redir-action-btn tr-redir-action-btn--edit"
                                                data-id="<?php echo esc_attr($redirect->id); ?>"
                                                data-tr-tooltip="<?php echo esc_attr(tamrank__('edit', 'Edit')); ?>">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="white"
                                                    stroke-width="2">
                                                    <path d="M12 20h9" />
                                                    <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z" />
                                                </svg>
                                            </button>
                                            <button type="button"
                                                class="delete-redirect tr-redir-action-btn tr-redir-action-btn--delete"
                                                data-id="<?php echo esc_attr($redirect->id); ?>"
                                                data-tr-tooltip="<?php echo esc_attr(tamrank__('delete', 'Delete')); ?>">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="white"
                                                    stroke-width="2">
                                                    <polyline points="3 6 5 6 21 6" />
                                                    <path
                                                        d="M19 6v14a2 2 0 01-2 2H7a2 2 0 01-2-2V6m3 0V4a2 2 0 012-2h4a2 2 0 012 2v2" />
                                                </svg>
                                            </button>
                                            <?php
                                            /** Fires in the redirect row action buttons. @param object $redirect */
                                            do_action('tamrank_redirects_row_actions', $redirect);
                                            ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <div class="tr-redir-empty-table">
                        <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                            <polyline points="15 14 20 9 15 4" />
                            <path d="M4 20v-7a4 4 0 0 1 4-4h12" />
                        </svg>
                        <p><?php tamrank_e('no_redirects', 'No redirects created yet.'); ?></p>
                        <p class="tr-redir-empty-table__hint"><?php tamrank_e('no_redirects_hint', 'Create your first redirect with the form above.'); ?></p>
                    </div>
                <?php endif; ?>
            </div>

            <!-- AI Suggestions Card -->
            <?php
            // Redirect-suggesties (genereren/accepteren/wegklikken) en de zelflerende
            // engine draaien volledig lokaal en zijn FREE.
            $has_redirect_access = tam_rank_can_use_feature( 'redirect_suggestions_basic' );
            ?>
            <div class="tr-redir-suggestions-card" id="tr-redirect-suggestions">
                <div class="tr-redir-suggestions-header">
                    <div class="tr-redir-suggestions-icon">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round">
                            <path
                                d="M12 2v4M12 18v4M4.93 4.93l2.83 2.83M16.24 16.24l2.83 2.83M2 12h4M18 12h4M4.93 19.07l2.83-2.83M16.24 7.76l2.83-2.83" />
                        </svg>
                    </div>
                    <div class="tr-redir-suggestions-info">
                        <h3 class="tr-redir-suggestions-title">
                            <?php tamrank_e('auto_redirect_suggestions', 'Automatic Redirect Suggestions'); ?></h3>
                        <p class="tr-redir-suggestions-desc">
                            <?php tamrank_e('auto_redirect_suggestions_desc', 'TamRank analyzes your 404 URLs and suggests matching redirects automatically.'); ?>
                        </p>
                    </div>
                    <?php if ($has_redirect_access): ?>
                        <div class="tr-redir-suggestions-counts">
                            <span class="tr-redir-count-badge tr-redir-count-badge--pending"
                                id="suggestion-count-pending-redirects"><?php echo (int) $suggestion_counts['pending']; ?>
                                <?php tamrank_e('pending', 'pending'); ?></span>
                            <span
                                class="tr-redir-count-badge tr-redir-count-badge--accepted"><?php echo (int) $suggestion_counts['accepted']; ?>
                                <?php tamrank_e('accepted', 'accepted'); ?></span>
                        </div>
                        <button type="button" id="generate-suggestions-redirects" class="tr-btn tr-btn--sm tr-btn--primary">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M21.5 2v6h-6M2.5 22v-6h6M2 11.5a10 10 0 0 1 18.8-4.3M22 12.5a10 10 0 0 1-18.8 4.3" />
                            </svg>
                            <?php tamrank_e('generate', 'Generate'); ?>
                        </button>
                    <?php endif; ?>
                </div>

                <?php if ($has_redirect_access): ?>
                    <?php if (!empty($all_suggestions)): ?>
                        <div class="tr-redir-suggestions-list">
                            <?php foreach ($all_suggestions as $suggestion):
                                // score is 0-100; confidence_score is 0-1 en rondde af tot 0% of 1%.
                                $confidence = (int) $suggestion->score;
                                ?>
                                <div class="tr-redir-suggestion-row suggestion-row-redirects" data-id="<?php echo esc_attr($suggestion->id); ?>">
                                    <div class="tr-redir-suggestion-content">
                                        <div class="tr-redir-suggestion-from">
                                            <code class="tr-redir-url-code"><?php echo esc_html($suggestion->source_url); ?></code>
                                        </div>
                                        <p class="tr-redir-suggestion-to">
                                            &rarr; <span><?php echo esc_html($suggestion->target_url); ?></span>
                                        </p>
                                    </div>
                                    <span
                                        class="tr-redir-suggestion-score tr-redir-type-badge--<?php echo esc_attr($confidence >= 75 ? '301' : ($confidence >= 50 ? '307' : '302')); ?>"><?php echo esc_html($confidence); ?>%</span>
                                    <div class="tr-redir-suggestion-actions">
                                        <button type="button" class="accept-suggestion-redirects tr-redir-btn-accept"
                                            data-id="<?php echo esc_attr($suggestion->id); ?>"
                                            data-tr-tooltip="<?php echo esc_attr(tamrank__('accept', 'Accept')); ?>">
                                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                                stroke-width="2.5">
                                                <polyline points="20 6 9 17 4 12" />
                                            </svg>
                                            <?php echo esc_html(tamrank__('accept', 'Accept')); ?>
                                        </button>
                                        <button type="button" class="dismiss-suggestion-redirects tr-redir-btn-dismiss"
                                            data-id="<?php echo esc_attr($suggestion->id); ?>" data-tr-tooltip="<?php echo esc_attr(tamrank__('dismiss', 'Dismiss')); ?>">
                                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                                stroke-width="2.5">
                                                <line x1="18" y1="6" x2="6" y2="18" />
                                                <line x1="6" y1="6" x2="18" y2="18" />
                                            </svg>
                                            <?php echo esc_html(tamrank__('dismiss', 'Dismiss')); ?>
                                        </button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="tr-redir-suggestions-empty">
                            <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                <path d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <p><?php tamrank_e('no_redirect_suggestions', 'No open suggestions. Click "Generate" to create new ones.'); ?>
                            </p>
                        </div>
                    <?php endif; ?>

                    <!-- TamRank Learning Footer (lokale zelflerende engine, FREE) -->
                    <div class="tr-redir-learning-footer">
                        <div class="tr-redir-learning-icon">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2z" />
                                <path d="M8 12l3 3 5-6" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                        </div>
                        <div class="tr-redir-learning-text">
                            <span
                                class="tr-redir-learning-highlight"><?php tamrank_e('tamrank_learning', 'TamRank Learning'); ?></span>
                            &mdash;
                            <?php tamrank_e('learning_stats_desc', 'TamRank learns from your decisions. After every 5 decisions, the algorithm is optimized.'); ?>
                        </div>
                        <div class="tr-redir-learning-stats">
                            <div class="tr-redir-learning-stat">
                                <div class="tr-redir-learning-stat-value">
                                    <?php
                                    if ($learning_stats['last_learning'] > 0) {
                                        echo esc_html(date_i18n('j M', $learning_stats['last_learning']));
                                    } else {
                                        tamrank_e('not_yet', 'Not yet');
                                    }
                                    ?>
                                </div>
                                <div class="tr-redir-learning-stat-label"><?php tamrank_e('last_updated', 'Last updated'); ?></div>
                            </div>
                            <div class="tr-redir-learning-stat">
                                <div class="tr-redir-learning-stat-value">
                                    <?php echo number_format($learning_stats['total_decisions']); ?></div>
                                <div class="tr-redir-learning-stat-label"><?php tamrank_e('decisions', 'Decisions'); ?></div>
                            </div>
                            <div class="tr-redir-learning-stat">
                                <div class="tr-redir-learning-stat-value"><?php echo esc_html($learning_stats['acceptance_rate']); ?>%</div>
                                <div class="tr-redir-learning-stat-label"><?php tamrank_e('acceptance', 'Acceptance'); ?></div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <?php $this->render_footer(); ?>
        </div>

        <?php ob_start(); ?>
            jQuery(document).ready(function ($) {
                // wp_send_json_error() in this plugin always hands back an object
                // ({message, code}), so dropping response.data straight into a toast
                // prints "[object Object]". Read the message, still accept a plain
                // string payload, and only then fall back to the localised default.
                // One implementation, in assets/js/tam-toast.js. This alias keeps
                // the seven call sites on this page short and is the reason the
                // helper had to leave this file: the 404 monitor, the audit page,
                // the schema builder and the post editor need the same unwrap.
                function ajaxErrorText(response, fallback) {
                    return window.TamRank.errorText(response, fallback);
                }

                // Match-type switch: a regex is not a URL, so relax the browser's
                // url validation on the target and swap in pattern placeholders.
                // Label and hint move along, because "From URL (relative path)"
                // above a field that wants ^/blog/(.*)$ is what makes people
                // type a pattern with Match still on Exact.
                $('#tr-redir-match-type').on('change', function () {
                    var isRegex = $(this).val() === 'regex';
                    var source = document.getElementById('tr-redir-source-url');
                    var target = document.getElementById('tr-redir-target-url');
                    var label = document.getElementById('tr-redir-source-label');
                    var hint = document.getElementById('tr-redir-add-hint');
                    if (source) {
                        source.placeholder = isRegex ? source.dataset.placeholderRegex : source.dataset.placeholderExact;
                    }
                    if (target) {
                        target.type = isRegex ? 'text' : 'url';
                        target.placeholder = isRegex ? target.dataset.placeholderRegex : target.dataset.placeholderExact;
                    }
                    if (label) {
                        label.textContent = isRegex ? label.dataset.labelRegex : label.dataset.labelExact;
                    }
                    if (hint) {
                        hint.textContent = isRegex ? hint.dataset.hintRegex : hint.dataset.hintExact;
                    }
                }).trigger('change');

                // A status outside 3xx has no destination: handle_redirects()
                // sends the status and never reads the target. So the To field
                // stops being mandatory the moment 410 or 451 is picked —
                // otherwise the form demands a URL the server throws away, which
                // is how ruis ends up in the table. This mirrors the server's
                // TamRank_Redirect_Manager::status_needs_target() by asking the
                // code instead of matching a list, so a status added through the
                // tamrank_redirect_types filter behaves the same here.
                $('#tr-redir-status-type').on('change', function () {
                    var code = parseInt($(this).val(), 10);
                    var needsTarget = (code >= 300 && code <= 399);
                    var target = document.getElementById('tr-redir-target-url');
                    var note = document.getElementById('tr-redir-notarget-note');
                    if (target) {
                        target.required = needsTarget;
                    }
                    if (note) {
                        note.hidden = needsTarget;
                    }
                }).trigger('change');

                // Toggle Import/Export Dropdown
                $('#toggle-import-export').on('click', function (e) {
                    e.stopPropagation();
                    $('#import-export-panel').toggleClass('is-open');
                });

                // Close dropdown when clicking outside
                $(document).on('click', function (e) {
                    if (!$(e.target).closest('.tr-redir-ie-wrap').length) {
                        $('#import-export-panel').removeClass('is-open');
                    }
                });

                // Search redirects
                $('#redirect-search').on('keyup', function () {
                    var query = $(this).val().toLowerCase();
                    $('.redirect-row').each(function () {
                        var row = $(this);
                        var sourceUrl = (row.find('td:first').data('search') || '').toString().toLowerCase();
                        var targetUrl = (row.find('td:eq(1)').data('search') || '').toString().toLowerCase();
                        row.toggle(sourceUrl.includes(query) || targetUrl.includes(query));
                    });
                });

                // Toggle redirect
                $('.toggle-redirect').on('click', function () {
                    var button = $(this);
                    var id = button.data('id');
                    var active = button.data('active');

                    button.prop('disabled', true);

                    $.ajax({
                        url: ajaxurl,
                        type: 'POST',
                        data: {
                            action: 'tam_rank_toggle_redirect',
                            nonce: '<?php echo esc_js(wp_create_nonce('tam_rank_nonce')); ?>',
                            id: id,
                            active: active ? 0 : 1
                        },
                        success: function (response) {
                            if (response.success) {
                                location.reload();
                            } else {
                                TamRankToast.show(tamRank.i18n.title_redirect_toggle, ajaxErrorText(response, tamRank.i18n.error_redirect_toggle), 'error');
                            }
                        },
                        error: function () {
                            TamRankToast.show(tamRank.i18n.title_redirect_toggle, tamRank.i18n.error_redirect_toggle, 'error');
                        },
                        complete: function () {
                            button.prop('disabled', false);
                        }
                    });
                });

                // Delete redirect
                $('.delete-redirect').on('click', function () {
                    var button = $(this);
                    var id = button.data('id');
                    window.TamRank.confirm({
                        title: '<?php echo esc_js(tamrank__('redirect_delete_confirm_title', 'Delete redirect?')); ?>',
                        message: '<?php echo esc_js(tamrank__('redirect_delete_confirm_message', 'This redirect will be permanently deleted.')); ?>',
                        confirmLabel: '<?php echo esc_js(tamrank__('redirect_delete_confirm_label', 'Delete')); ?>',
                        variant: 'danger'
                    }).then(function (ok) {
                        if (!ok) return;
                        doDelete(button, id);
                    });
                });
                function doDelete(button, id) {
                    button.prop('disabled', true);

                    $.ajax({
                        url: ajaxurl,
                        type: 'POST',
                        data: {
                            action: 'tam_rank_delete_redirect',
                            nonce: '<?php echo esc_js(wp_create_nonce('tam_rank_nonce')); ?>',
                            id: id
                        },
                        success: function (response) {
                            if (response.success) {
                                button.closest('tr').fadeOut(300, function () { $(this).remove(); });
                            } else {
                                TamRankToast.show(tamRank.i18n.title_redirect_delete, ajaxErrorText(response, tamRank.i18n.error_redirect_delete), 'error');
                            }
                        },
                        error: function () {
                            TamRankToast.show(tamRank.i18n.title_redirect_delete, tamRank.i18n.error_redirect_delete, 'error');
                        },
                        complete: function () {
                            button.prop('disabled', false);
                        }
                    });
                }

                // Edit redirect — opens a TamRank.dialog with prefilled form
                $(document).on('click', '.edit-redirect', function () {
                    var row = $(this).closest('tr.redirect-row');
                    var id = parseInt(row.data('id'), 10);
                    var source = row.data('source') || '';
                    var target = row.data('target') || '';
                    var type = (row.data('type') || '301').toString();

                    var i18n = (window.tamRank && window.tamRank.i18n) || {};
                    var lblFrom = (i18n.from_url || 'From URL (relative path)');
                    var lblTo = (i18n.to_url || 'To URL (full path)');
                    var lblType = (i18n.redirect_type || 'Type');
                    var phFrom = (i18n.from_url_placeholder || '/old-page');
                    var phTo = (i18n.to_url_placeholder || 'https://example.com/new-page');
                    function optEl(val, label) {
                        var sel = (val === type) ? ' selected' : '';
                        return '<option value="' + val + '"' + sel + '>' + label + '</option>';
                    }
                    // All five redirect types are free (matches the Add-Redirect form and backend validation).
                    var typeOptions = optEl('301', '301') + optEl('302', '302') + optEl('307', '307') + optEl('410', '410') + optEl('451', '451');

                    var formHtml = ''
                        + '<div class="tr-dialog-error" data-role="error"></div>'
                        + '<form data-role="edit-redirect-form" novalidate>'
                        +   '<div class="tr-dialog-field" data-field="source">'
                        +     '<label for="tr-edit-source">' + escHtml(lblFrom) + '</label>'
                        +     '<input type="text" id="tr-edit-source" name="source" required '
                        +       'placeholder="' + escHtml(phFrom) + '" '
                        +       'value="' + escHtml(source) + '">'
                        +   '</div>'
                        +   '<div class="tr-dialog-field" data-field="target">'
                        +     '<label for="tr-edit-target">' + escHtml(lblTo) + '</label>'
                        +     '<input type="text" id="tr-edit-target" name="target" required '
                        +       'placeholder="' + escHtml(phTo) + '" '
                        +       'value="' + escHtml(target) + '">'
                        +   '</div>'
                        +   '<div class="tr-dialog-field" data-field="type">'
                        +     '<label for="tr-edit-type">' + escHtml(lblType) + '</label>'
                        +     '<select id="tr-edit-type" name="type">' + typeOptions + '</select>'
                        +   '</div>'
                        + '</form>';

                    window.TamRank.dialog({
                        title: i18n.edit_redirect || 'Edit Redirect',
                        body: formHtml,
                        confirmLabel: i18n.update_redirect || 'Update',
                        cancelLabel: i18n.cancel || 'Cancel',
                        variant: 'primary',
                        size: 'md',
                        onConfirm: function (dialogEl) {
                            var $dlg = $(dialogEl);
                            var $err = $dlg.find('[data-role="error"]');
                            var $src = $dlg.find('#tr-edit-source');
                            var $tgt = $dlg.find('#tr-edit-target');
                            var $typ = $dlg.find('#tr-edit-type');

                            $dlg.find('.tr-dialog-field').removeClass('has-error');
                            $err.removeClass('is-visible').text('');

                            var sVal = $.trim($src.val() || '');
                            var tVal = $.trim($tgt.val() || '');
                            var typeVal = $typ.val() || '301';

                            if (!sVal) { $dlg.find('[data-field="source"]').addClass('has-error'); $src.focus(); return false; }
                            // Same rule as the add form and the server: only a real
                            // redirection needs somewhere to go. A 410 or a 451 may
                            // be saved with the target cleared.
                            var typeCode = parseInt(typeVal, 10);
                            if (!tVal && typeCode >= 300 && typeCode <= 399) { $dlg.find('[data-field="target"]').addClass('has-error'); $tgt.focus(); return false; }

                            return $.ajax({
                                url: ajaxurl,
                                type: 'POST',
                                data: {
                                    action: 'tam_rank_update_redirect',
                                    nonce: '<?php echo esc_js(wp_create_nonce('tam_rank_nonce')); ?>',
                                    id: id,
                                    source: sVal,
                                    target: tVal,
                                    type: typeVal
                                }
                            }).then(function (response) {
                                if (response && response.success) {
                                    var msg = (response.data && response.data.message) || (i18n.redirect_updated || 'Redirect updated');
                                    if (window.TamRankToast) {
                                        TamRankToast.show('TamRank', msg, 'success');
                                    }
                                    setTimeout(function () { location.reload(); }, 400);
                                    return true;
                                }
                                var errMsg = (response && response.data && response.data.message) || 'Update failed';
                                $err.text(errMsg).addClass('is-visible');
                                return false;
                            }, function () {
                                $err.text('Network error').addClass('is-visible');
                                return false;
                            });
                        }
                    });
                });

                function escHtml(s) {
                    return String(s == null ? '' : s)
                        .replace(/&/g, '&amp;')
                        .replace(/</g, '&lt;')
                        .replace(/>/g, '&gt;')
                        .replace(/"/g, '&quot;')
                        .replace(/'/g, '&#39;');
                }


                // Export redirects
                $('#export-redirects').on('click', function () {
                    var button = $(this);
                    var originalHtml = button.html();

                    button.prop('disabled', true).html('<span class="tam-loading"></span> <?php echo esc_js(tamrank__('redirect_exporting', 'Exporting...')); ?>');

                    $.ajax({
                        url: ajaxurl,
                        type: 'POST',
                        data: {
                            action: 'tam_rank_export_redirects',
                            nonce: '<?php echo esc_js(wp_create_nonce('tam_rank_nonce')); ?>'
                        },
                        success: function (response) {
                            if (response.success) {
                                var blob = new Blob([response.data.csv], { type: 'text/csv;charset=utf-8;' });
                                var link = document.createElement('a');
                                link.href = URL.createObjectURL(blob);
                                link.download = response.data.filename;
                                link.style.display = 'none';
                                document.body.appendChild(link);
                                link.click();
                                document.body.removeChild(link);
                                TamRankToast.show(tamRank.i18n.title_export_success, response.data.total + ' <?php echo esc_js(tamrank__('redirect_export_count_suffix', 'redirects exported.')); ?>', 'success');
                            } else {
                                TamRankToast.show(tamRank.i18n.title_export, ajaxErrorText(response, tamRank.i18n.error_redirect_export), 'error');
                            }
                        },
                        error: function () {
                            TamRankToast.show(tamRank.i18n.title_export, tamRank.i18n.error_redirect_export, 'error');
                        },
                        complete: function () {
                            button.prop('disabled', false).html(originalHtml);
                        }
                    });
                });

                // Select import file
                $('#select-import-file').on('click', function () {
                    $('#import-file').trigger('click');
                });

                var selectedFile = null;
                $('#import-file').on('change', function () {
                    selectedFile = this.files[0];
                    if (selectedFile) {
                        $('#selected-file-name').text(selectedFile.name);
                        $('#import-file-name').addClass('is-visible');
                        $('#import-redirects').css('display', 'inline-flex');
                    } else {
                        $('#import-file-name').removeClass('is-visible');
                        $('#import-redirects').hide();
                    }
                });

                // Import redirects
                $('#import-redirects').on('click', function () {
                    if (!selectedFile) {
                        TamRankToast.show(tamRank.i18n.title_csv_select, tamRank.i18n.error_csv_select, 'warning');
                        return;
                    }

                    var button = $(this);
                    var originalHtml = button.html();

                    button.prop('disabled', true).html('<span class="tam-loading"></span> <?php echo esc_js(tamrank__('redirect_importing', 'Importing...')); ?>');

                    var reader = new FileReader();
                    reader.onload = function (e) {
                        $.ajax({
                            url: ajaxurl,
                            type: 'POST',
                            data: {
                                action: 'tam_rank_import_redirects',
                                nonce: '<?php echo esc_js(wp_create_nonce('tam_rank_nonce')); ?>',
                                csv_data: e.target.result
                            },
                            success: function (response) {
                                if (response.success) {
                                    showImportResult('success', response.data.message);
                                    if (response.data.imported > 0) {
                                        setTimeout(function () { location.reload(); }, 2000);
                                    }
                                } else {
                                    showImportResult('error', response.data.message || '<?php echo esc_js(tamrank__('redirect_import_failed', 'Import failed')); ?>');
                                }
                            },
                            error: function () {
                                showImportResult('error', '<?php echo esc_js(tamrank__('redirect_import_error', 'An error occurred during import.')); ?>');
                            },
                            complete: function () {
                                button.prop('disabled', false).html(originalHtml);
                                $('#import-file').val('');
                                selectedFile = null;
                                $('#import-file-name').removeClass('is-visible');
                                $('#import-redirects').hide();
                            }
                        });
                    };
                    reader.readAsText(selectedFile);
                });

                // Helper: show import result
                function showImportResult(type, message) {
                    var $result = $('#import-result');
                    $result.removeClass('tr-redir-import-result--success tr-redir-import-result--error');
                    $result.addClass('is-visible tr-redir-import-result--' + type);
                    $result.html(message);
                    setTimeout(function () { $result.removeClass('is-visible'); }, 10000);
                }

                // Download CSV template
                $('#download-csv-template').on('click', function () {
                    var siteUrl = '<?php echo esc_url(home_url()); ?>';
                    var templateCsv =
                        'Source URL,Target URL,Redirect Type\n' +
                        '/oude-pagina,' + siteUrl + '/nieuwe-pagina,301\n' +
                        '/oud-product,' + siteUrl + '/producten/nieuw-product,301\n' +
                        '/tijdelijke-aanbieding,' + siteUrl + '/aanbiedingen,302\n' +
                        '/verouderd-artikel,' + siteUrl + '/blog/bijgewerkt-artikel,301\n' +
                        '/oude-categorie/subcategorie,' + siteUrl + '/nieuwe-categorie,301';

                    var blob = new Blob([templateCsv], { type: 'text/csv;charset=utf-8;' });
                    var link = document.createElement('a');
                    link.href = URL.createObjectURL(blob);
                    link.download = 'tam-rank-redirect-template.csv';
                    link.style.display = 'none';
                    document.body.appendChild(link);
                    link.click();
                    document.body.removeChild(link);

                    var button = $(this);
                    var originalHtml = button.html();
                    button.html('<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg> <?php echo esc_js(tamrank__('redirect_downloaded', 'Downloaded!')); ?>');
                    setTimeout(function () { button.html(originalHtml); }, 2000);
                });

                // Generate suggestions
                $('#generate-suggestions-redirects').on('click', function () {
                    var button = $(this);
                    var originalHtml = button.html();

                    button.prop('disabled', true).html('<span class="tam-loading"></span> Genereren...');

                    $.ajax({
                        url: ajaxurl,
                        type: 'POST',
                        data: {
                            action: 'tam_rank_generate_suggestions',
                            nonce: '<?php echo esc_js(wp_create_nonce('tam_rank_nonce')); ?>'
                        },
                        success: function (response) {
                            if (response.success) {
                                location.reload();
                            } else {
                                TamRankToast.show(tamRank.i18n.title_suggestions, ajaxErrorText(response, tamRank.i18n.error_suggestions_load), 'error');
                                button.prop('disabled', false).html(originalHtml);
                            }
                        },
                        error: function () {
                            TamRankToast.show(tamRank.i18n.title_suggestions, tamRank.i18n.error_suggestions_load, 'error');
                            button.prop('disabled', false).html(originalHtml);
                        }
                    });
                });

                // Accept suggestion
                $('.accept-suggestion-redirects').on('click', function () {
                    var button = $(this);
                    var row = button.closest('.suggestion-row-redirects');
                    var id = button.data('id');

                    button.prop('disabled', true);

                    $.ajax({
                        url: ajaxurl,
                        type: 'POST',
                        data: {
                            action: 'tam_rank_accept_suggestion',
                            nonce: '<?php echo esc_js(wp_create_nonce('tam_rank_nonce')); ?>',
                            suggestion_id: id
                        },
                        success: function (response) {
                            if (response.success) {
                                row.addClass('is-removing');
                                setTimeout(function () {
                                    row.remove();
                                    var countEl = $('#suggestion-count-pending-redirects');
                                    var currentCount = parseInt(countEl.text()) || 0;
                                    countEl.text((currentCount - 1) + ' <?php echo esc_js(tamrank__('pending', 'pending')); ?>');
                                }, 400);
                                setTimeout(function () { location.reload(); }, 600);
                            } else {
                                TamRankToast.show(tamRank.i18n.title_suggestion_action, ajaxErrorText(response, tamRank.i18n.error_suggestion_accept), 'error');
                                button.prop('disabled', false);
                            }
                        },
                        error: function () {
                            TamRankToast.show(tamRank.i18n.title_suggestion_action, tamRank.i18n.error_suggestion_accept, 'error');
                            button.prop('disabled', false);
                        }
                    });
                });

                // Dismiss suggestion
                $('.dismiss-suggestion-redirects').on('click', function () {
                    var button = $(this);
                    var row = button.closest('.suggestion-row-redirects');
                    var id = button.data('id');

                    button.prop('disabled', true);

                    $.ajax({
                        url: ajaxurl,
                        type: 'POST',
                        data: {
                            action: 'tam_rank_dismiss_suggestion',
                            nonce: '<?php echo esc_js(wp_create_nonce('tam_rank_nonce')); ?>',
                            suggestion_id: id
                        },
                        success: function (response) {
                            if (response.success) {
                                row.addClass('is-removing');
                                setTimeout(function () {
                                    row.remove();
                                    var countEl = $('#suggestion-count-pending-redirects');
                                    var currentCount = parseInt(countEl.text()) || 0;
                                    countEl.text((currentCount - 1) + ' <?php echo esc_js(tamrank__('pending', 'pending')); ?>');
                                    // Same shape as the success toast after Edit. Accept
                                    // reloads the page, so it confirms itself; Dismiss
                                    // only removed a row and dropped a counter, which
                                    // reads like nothing happened. The wording comes
                                    // from the server, so it follows the site language.
                                    var okMsg = (response.data && response.data.message)
                                        || (tamRank.i18n.suggestion_dismissed || 'Suggestion rejected');
                                    if (window.TamRankToast) {
                                        TamRankToast.show('TamRank', okMsg, 'success');
                                    }
                                }, 400);
                            } else {
                                TamRankToast.show(tamRank.i18n.title_suggestion_action, ajaxErrorText(response, tamRank.i18n.error_suggestion_reject), 'error');
                                button.prop('disabled', false);
                            }
                        },
                        error: function () {
                            TamRankToast.show(tamRank.i18n.title_suggestion_action, tamRank.i18n.error_suggestion_reject, 'error');
                            button.prop('disabled', false);
                        }
                    });
                });
            });
        <?php
        wp_add_inline_script('tam-rank-admin', ob_get_clean());
    }

    /**
     * Render Import / Export tab
     */
    private function render_import_export_tab()
    {
        $onboarding_status = get_option('tamrank_onboarding_complete');
        $has_backup = false;

        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only the {$wpdb->postmeta} table identifier is interpolated, no user input in query; admin-context request-scoped read, caching not applicable
        $backup_count = (int) $wpdb->get_var(
            "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key = '_tamrank_migration_backup'"
        );

        // Category and tag SEO carries its backup in term meta, and the rollback
        // restores it in the same run. Counting posts alone told a site that had
        // just moved six category pages over that there were "2 items" to go back
        // on - and on a terms-only migration it hid the card altogether.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only the {$wpdb->termmeta} table identifier is interpolated, no user input in query; admin-context request-scoped read, caching not applicable
        $backup_count += (int) $wpdb->get_var(
            "SELECT COUNT(DISTINCT term_id) FROM {$wpdb->termmeta} WHERE meta_key = '_tamrank_migration_backup'"
        );

        // A migration that only touched robots.txt and/or the sitemap configuration
        // leaves zero post-meta backups. Gating the rollback card on $backup_count
        // alone would hide it while there is very much something to roll back.
        if (!class_exists('TamRank_Option_Backup')) {
            require_once TAM_RANK_PLUGIN_PATH . 'includes/onboarding/class-tamrank-option-backup.php';
        }
        // Only the options the migration really captured count here: a migration
        // without the robots.txt / sitemap categories leaves no option backup at all,
        // and one with a single category leaves exactly one.
        $backed_up_options   = TamRank_Option_Backup::captured_option_names();
        $option_backup_count = count($backed_up_options);
        $has_option_backup   = $option_backup_count > 0;
        $has_robots_backup   = in_array('tam_rank_robots_txt', $backed_up_options, true);
        $has_sitemap_backup  = in_array('tam_rank_sitemap_settings', $backed_up_options, true);
        $has_backup          = $backup_count > 0 || $has_option_backup;

        // Has a migration already run?
        $migration_state = get_option('tamrank_migration_state', array());
        $migration_done  = is_array($migration_state)
            && isset($migration_state['status'])
            && 'completed' === $migration_state['status']
            && !empty($migration_state['updated_at'])
            && false !== strtotime($migration_state['updated_at']);

        if ($migration_done) {
            // mysql2date() reads the string as site-local time (that is what
            // current_time('mysql') wrote), so no timezone shift. The format is
            // numeric on purpose: WP's month names follow the WP locale, while
            // this screen speaks TamRank's own language setting - and d-m-Y is
            // what the SEO Audit's "last scan" line already shows.
            $migration_date = mysql2date('d-m-Y', $migration_state['updated_at']);
            // Brand names, not translatable strings. An older migration can have
            // stored no source at all (the manager's legacy auto-detect path), and
            // the plugin may since have been deleted - so this map has to stand on
            // its own instead of asking the scanner.
            $source_names   = array(
                'yoast'    => 'Yoast SEO',
                'rankmath' => 'Rank Math',
                'aioseo'   => 'All in One SEO',
            );
            $migration_source = isset($migration_state['source'], $source_names[$migration_state['source']])
                ? $source_names[$migration_state['source']]
                : '';
        }

        // Detection
        if (!class_exists('TamRank_SEO_Scanner')) {
            require_once TAM_RANK_PLUGIN_PATH . 'includes/onboarding/class-tamrank-seo-scanner.php';
        }
        $scanner = new TamRank_SEO_Scanner();
        $detection = $scanner->detect_seo_plugin();
        ?>

        <?php
        /**
         * CSV import/export of SEO meta (CSV-01, 1.3.10). First card in the tab:
         * migration is a one-off, the CSV round trip is the tool people come back
         * for. Rendered by its own class so the whole feature lives in one file.
         */
        if (class_exists('TamRank_Meta_CSV_UI')) {
            TamRank_Meta_CSV_UI::render_card();
        }
        ?>

        <!-- SEO Migratie -->
        <div class="tr-card" style="margin-bottom: var(--tr-space-6);">
            <div class="tr-card-header" style="padding: var(--tr-space-6); border-bottom: 1px solid var(--tr-color-surface);">
                <div>
                    <h2
                        style="font-size: var(--tr-text-lg); font-weight: var(--tr-font-semibold); color: var(--tr-color-slate-900); margin: 0 0 var(--tr-space-1) 0;">
                        <?php tamrank_e('seo_data_migration', 'SEO Data Migration'); ?>
                    </h2>
                    <p style="font-size: var(--tr-text-sm); color: var(--tr-color-slate-500); margin: 0;">
                        <?php tamrank_e('seo_data_migration_desc', 'Import SEO data from Yoast SEO, Rank Math or All in One SEO, or roll back a previous migration.'); ?>
                    </p>
                </div>
            </div>
            <div style="padding: var(--tr-space-6);">

                <?php if ($migration_done): ?>
                    <!-- Already migrated: one quiet line, and re-running is a small
                         secondary action instead of the card's headline. -->
                    <p class="tr-migration-status">
                        <span class="tr-migration-status__dot" aria-hidden="true"></span>
                        <span class="tr-migration-status__text">
                            <?php
                            if ($migration_source && $backup_count > 0) {
                                echo esc_html(sprintf(
                                    tamrank__('migration_done_source_count', 'Migrated from %1$s on %2$s - %3$d items transferred.'),
                                    $migration_source,
                                    $migration_date,
                                    (int) $backup_count
                                ));
                            } elseif ($migration_source) {
                                echo esc_html(sprintf(
                                    tamrank__('migration_done_source', 'Migrated from %1$s on %2$s.'),
                                    $migration_source,
                                    $migration_date
                                ));
                            } elseif ($backup_count > 0) {
                                echo esc_html(sprintf(
                                    tamrank__('migration_done_count', 'Migration completed on %1$s - %2$d items transferred.'),
                                    $migration_date,
                                    (int) $backup_count
                                ));
                            } else {
                                echo esc_html(sprintf(
                                    tamrank__('migration_done', 'Migration completed on %s.'),
                                    $migration_date
                                ));
                            }
                            ?>
                        </span>
                    </p>
                    <div style="margin-top: var(--tr-space-4);">
                        <a href="<?php echo esc_url(admin_url('admin.php?page=tamrank-onboarding')); ?>"
                            class="tr-btn tr-btn--secondary tr-btn--sm">
                            <?php tamrank_e('migrate_again', 'Migrate again'); ?>
                        </a>
                    </div>

                <?php elseif ($detection['plugin']): ?>
                    <!-- Plugin detected -->
                    <div
                        style="display: flex; align-items: center; gap: var(--tr-space-3); padding: var(--tr-space-4); background: var(--tr-color-primary-light); border-radius: var(--tr-radius-md); margin-bottom: var(--tr-space-5);">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="var(--tr-color-primary)"
                            stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14" />
                            <polyline points="22 4 12 14.01 9 11.01" />
                        </svg>
                        <span style="font-size: var(--tr-text-sm); color: var(--tr-color-slate-700);">
                            <?php echo wp_kses_post(sprintf(
                                tamrank__('migration_plugin_found', '%s found with %d items containing SEO data.'),
                                '<strong>' . esc_html($detection['plugin_name']) . '</strong>',
                                (int) $detection['data_count']
                            )); ?>
                        </span>
                    </div>

                    <?php if ($detection['data_count'] > 0): ?>
                        <p style="font-size: var(--tr-text-sm); color: var(--tr-color-slate-600); margin: 0 0 var(--tr-space-4) 0;">
                            <?php tamrank_e('migration_wizard_desc', 'Start the migration wizard to safely transfer your SEO data to TamRank. Existing TamRank data will not be overwritten.'); ?>
                        </p>
                        <div style="display: flex; align-items: center; gap: var(--tr-space-3); flex-wrap: wrap;">
                            <a href="<?php echo esc_url(admin_url('admin.php?page=tamrank-onboarding')); ?>"
                                class="tr-btn tr-btn--primary">
                                <?php tamrank_e('start_migration_wizard', 'Start Migration Wizard'); ?>
                            </a>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=tamrank-onboarding&restart=1')); ?>"
                                style="font-size: var(--tr-text-sm); color: var(--tr-color-slate-500); text-decoration: none;">
                                <?php tamrank_e('restart_wizard', 'Restart wizard'); ?>
                            </a>
                        </div>
                    <?php else: ?>
                        <p style="font-size: var(--tr-text-sm); color: var(--tr-color-slate-600); margin: 0 0 var(--tr-space-4) 0;">
                            <?php tamrank_e('no_migration_data', 'No SEO data found to migrate. You can add a meta title and description per page in the TamRank SEO box in the editor. The SEO Audit shows which pages still need one.'); ?>
                        </p>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=tamrank-onboarding&restart=1')); ?>"
                            class="tr-btn tr-btn--secondary">
                            <?php tamrank_e('restart_wizard', 'Restart wizard'); ?>
                        </a>
                    <?php endif; ?>

                <?php else: ?>
                    <!-- No plugin detected -->
                    <div
                        style="display: flex; align-items: center; gap: var(--tr-space-3); padding: var(--tr-space-4); background: var(--tr-color-info-bg); border-radius: var(--tr-radius-md); margin-bottom: var(--tr-space-5);">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="var(--tr-color-info)" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="10" />
                            <line x1="12" y1="16" x2="12" y2="12" />
                            <line x1="12" y1="8" x2="12.01" y2="8" />
                        </svg>
                        <span style="font-size: var(--tr-text-sm); color: var(--tr-color-slate-700);">
                            <?php tamrank_e('no_migration_plugin', 'No Yoast SEO, Rank Math or All in One SEO found. Install or activate one of these plugins to migrate data, or use the wizard for a clean start.'); ?>
                        </span>
                    </div>
                    <div style="display: flex; align-items: center; gap: var(--tr-space-3); flex-wrap: wrap;">
                        <a href="<?php echo esc_url(admin_url('admin.php?page=tamrank-onboarding')); ?>"
                            class="tr-btn tr-btn--primary">
                            <?php tamrank_e('open_setup_wizard', 'Open Setup Wizard'); ?>
                        </a>
                        <?php if ($onboarding_status === 'completed'): ?>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=tamrank-onboarding&restart=1')); ?>"
                                style="font-size: var(--tr-text-sm); color: var(--tr-color-slate-500); text-decoration: none;">
                                <?php tamrank_e('restart_wizard', 'Restart wizard'); ?>
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

            </div>
        </div>

        <?php if ($has_backup): ?>
            <!-- Rollback -->
            <div class="tr-card" style="margin-bottom: var(--tr-space-6);">
                <div class="tr-card-header" style="padding: var(--tr-space-6); border-bottom: 1px solid var(--tr-color-surface);">
                    <div>
                        <h2
                            style="font-size: var(--tr-text-lg); font-weight: var(--tr-font-semibold); color: var(--tr-color-slate-900); margin: 0 0 var(--tr-space-1) 0;">
                            <?php tamrank_e('rollback_migration', 'Rollback Migration'); ?>
                        </h2>
                        <p style="font-size: var(--tr-text-sm); color: var(--tr-color-slate-500); margin: 0;">
                            <?php
                            // Three variants, because a migration can have touched posts
                            // only, settings only, or both - and the settings half names
                            // only what is really in the backup, never both when the
                            // migration captured one of the two.
                            if ($backup_count > 0 && $has_option_backup) {
                                if ($has_robots_backup && $has_sitemap_backup) {
                                    $rollback_copy = tamrank__('rollback_backup_count_both', 'There are %d items and your robots.txt / sitemap settings with backup data. You can fully reverse the migration.');
                                } elseif ($has_robots_backup) {
                                    $rollback_copy = tamrank__('rollback_backup_count_both_robots', 'There are %d items and your robots.txt with backup data. You can fully reverse the migration.');
                                } else {
                                    $rollback_copy = tamrank__('rollback_backup_count_both_sitemap', 'There are %d items and your sitemap settings with backup data. You can fully reverse the migration.');
                                }
                                echo esc_html(sprintf($rollback_copy, (int) $backup_count));
                            } elseif ($backup_count > 0) {
                                echo esc_html(sprintf(
                                    tamrank__('rollback_backup_count', 'There are %d items with backup data. You can fully reverse the migration.'),
                                    (int) $backup_count
                                ));
                            } elseif ($has_robots_backup && $has_sitemap_backup) {
                                echo esc_html(tamrank__('rollback_backup_count_settings', 'Your robots.txt and sitemap settings from before the migration have been saved. You can fully reverse the migration.'));
                            } elseif ($has_robots_backup) {
                                echo esc_html(tamrank__('rollback_backup_count_settings_robots', 'Your robots.txt from before the migration has been saved. You can fully reverse the migration.'));
                            } else {
                                echo esc_html(tamrank__('rollback_backup_count_settings_sitemap', 'Your sitemap settings from before the migration have been saved. You can fully reverse the migration.'));
                            }
                            ?>
                        </p>
                    </div>
                </div>
                <div style="padding: var(--tr-space-6);">
                    <div id="tamrank-settings-rollback-progress" style="display:none; margin-bottom: var(--tr-space-4);">
                        <div
                            style="width: 100%; height: 8px; background: var(--tr-color-surface); border-radius: var(--tr-radius-full); overflow: hidden;">
                            <div id="tamrank-settings-rollback-fill"
                                style="height: 100%; background: var(--tr-color-primary); border-radius: var(--tr-radius-full); transition: width 300ms ease; width: 0%">
                            </div>
                        </div>
                        <p id="tamrank-settings-rollback-status"
                            style="font-size: var(--tr-text-xs); color: var(--tr-color-slate-500); margin: var(--tr-space-2) 0 0;">
                        </p>
                    </div>
                    <div id="tamrank-settings-rollback-done"
                        style="display:none; padding: var(--tr-space-4); background: var(--tr-color-success-bg); border-radius: var(--tr-radius-md); margin-bottom: var(--tr-space-4);">
                        <span
                            style="font-size: var(--tr-text-sm); color: #047857;"><?php tamrank_e('rollback_complete', 'Rollback complete! All migrated data has been restored.'); ?></span>
                    </div>
                    <button type="button" class="tr-btn tr-btn--destructive" id="tamrank-settings-rollback-btn">
                        <?php tamrank_e('rollback_migration', 'Rollback Migration'); ?>
                    </button>
                </div>
            </div>

            <?php ob_start(); ?>
                (function () {
                    var btn = document.getElementById('tamrank-settings-rollback-btn');
                    var progressWrap = document.getElementById('tamrank-settings-rollback-progress');
                    var fill = document.getElementById('tamrank-settings-rollback-fill');
                    var status = document.getElementById('tamrank-settings-rollback-status');
                    var doneBox = document.getElementById('tamrank-settings-rollback-done');
                    // With zero post-meta backups the progress bar would hang on 0/0.
                    // The option restore is then the single unit of work.
                    var total = <?php echo (int) max(1, $backup_count + $option_backup_count); ?>;
                    var settingsUnits = <?php echo (int) $option_backup_count; ?>;

                    if (!btn) return;

                    btn.addEventListener('click', function () {
                        window.TamRank.confirm({
                            title: <?php echo wp_json_encode(tamrank__('rollback_title', 'Roll back migration?'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
                            message: <?php echo wp_json_encode(tamrank__('rollback_confirm', 'All migrated data will be restored to the original state.'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
                            confirmLabel: <?php echo wp_json_encode(tamrank__('rollback', 'Roll back'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
                            variant: 'danger'
                        }).then(function (ok) {
                            if (!ok) return;
                            btn.disabled = true;
                            btn.textContent = <?php echo wp_json_encode(tamrank__('processing', 'Processing...'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
                            progressWrap.style.display = 'block';
                            // The option restore runs inside the first batch; count it
                            // up front so the bar never sits at 0 / 0.
                            runBatch(0, settingsUnits);
                        });
                    });

                    function runBatch(offset, done) {
                        var fd = new FormData();
                        fd.append('action', 'tamrank_onboarding_rollback');
                        fd.append('nonce', <?php echo wp_json_encode(wp_create_nonce('tamrank_onboarding'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>);
                        fd.append('offset', offset);

                        var xhr = new XMLHttpRequest();
                        xhr.open('POST', <?php echo wp_json_encode(admin_url('admin-ajax.php'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>);
                        xhr.onload = function () {
                            try {
                                var r = JSON.parse(xhr.responseText);
                                if (r.success && r.data) {
                                    done += r.data.processed;
                                    var pct = Math.min(Math.round((done / total) * 100), 100);
                                    fill.style.width = pct + '%';
                                    status.textContent = done + ' / ' + total + ' items';

                                    if (r.data.done) {
                                        progressWrap.style.display = 'none';
                                        doneBox.style.display = 'block';
                                        btn.style.display = 'none';
                                    } else {
                                        runBatch(r.data.next_offset, done);
                                    }
                                }
                            } catch (e) {
                                status.textContent = '<?php echo esc_js(tamrank__('rescore_error_occurred', 'An error occurred')); ?>';
                                btn.disabled = false;
                            }
                        };
                        xhr.onerror = function () {
                            status.textContent = '<?php echo esc_js(tamrank__('rescore_network_error', 'Network error')); ?>';
                            btn.disabled = false;
                        };
                        xhr.send(fd);
                    }
                })();
            <?php wp_add_inline_script('tam-rank-admin', ob_get_clean()); ?>
        <?php endif; ?>

        <!-- Change History card — rendered by PRO (cluster 14 strip) -->
        <?php
        /**
         * "Clear change history" card + its AJAX driver. PRO renders it (gated on
         * change_tracking); the tamrank_clear_change_log AJAX handler lives in the
         * PRO change tracker. FREE-only installs render nothing.
         *
         * @since 1.2.0
         */
        do_action('tamrank_settings_change_history_card');
        ?>

        <?php
        // Privacy & Data — data lifecycle controls (uninstall behavior)
        $general_settings_ie = tam_rank_cached_option('tam_rank_general_settings', array());
        ?>
        <div class="tr-card" id="tr-privacy-data">
            <div class="tr-card-header">
                <div>
                    <h2 class="tr-card-title"><?php tamrank_e('privacy_data', 'Privacy & Data'); ?></h2>
                    <p class="tr-card-subtitle">
                        <?php tamrank_e('privacy_data_desc', 'Control what happens to your data when TamRank is deleted.'); ?>
                    </p>
                </div>
            </div>
            <div class="tr-card-body">
                <div class="tr-toggle-row">
                    <div class="tr-toggle-row__info">
                        <p class="tr-toggle-row__label"><?php tamrank_e('delete_all_data_on_uninstall_label', 'Delete all data on uninstall'); ?></p>
                        <p class="tr-toggle-row__desc">
                            <?php tamrank_e('delete_all_data_on_uninstall_desc', 'When you delete TamRank, also remove its settings (the Search Console connection included), the SEO fields and scores of your pages, posts, categories and tags, your redirects and the 404 log. Data of the PRO add-on, such as change logs, topical maps and connected AI assistants, only goes when PRO is deleted as well. When this stays off, your settings and data are kept for a reinstall and only caches are cleared.'); ?>
                        </p>
                    </div>
                    <label class="tr-toggle-switch">
                        <input type="hidden" name="tam_rank_general_settings[delete_all_data_on_uninstall]" value="0">
                        <input type="checkbox" id="delete_all_data_on_uninstall"
                            name="tam_rank_general_settings[delete_all_data_on_uninstall]" value="1" <?php checked( ! empty( $general_settings_ie['delete_all_data_on_uninstall'] ) ); ?>>
                        <span class="tr-toggle-track"></span>
                    </label>
                </div>
            </div>
        </div>
        <?php
    }

    private static function render_footer()
    {
        tam_rank_render_footer();
    }

    /**
     * Render license tab voor FREE gebruikers
     * Tone: positief, rustig, uitnodigend — geen push/lock-iconen
     */
    private function render_license_tab_free()
    {
        $check_svg = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="var(--tr-color-primary)" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>';
        ?>
        <div class="tr-license-free">

            <!-- Status -->
            <div class="tr-card">
                <div class="tr-card-body">
                    <div class="tr-license-free__header">
                        <img src="<?php echo esc_url(TAM_RANK_PLUGIN_URL . 'assets/img/tamrank-icon-dark.svg'); ?>" alt=""
                            width="40" height="40">
                        <div>
                            <h2 class="tr-card-title"><?php tamrank_e('using_tamrank_free', 'You are using TamRank Free'); ?></h2>
                            <p class="tr-card-subtitle">
                                <?php tamrank_e('free_plan_desc', 'SEO analysis, schema markup and more — free.'); ?></p>
                        </div>
                        <span class="tr-badge tr-badge--free">Free</span>
                    </div>
                </div>
            </div>

            <!-- Twee kolommen: Free + PRO -->
            <div class="tr-license-free__columns">

                <!-- Wat je al hebt -->
                <div class="tr-card">
                    <div class="tr-card-header">
                        <h2 class="tr-card-title"><?php tamrank_e('included_in_free', 'Included in Free'); ?></h2>
                    </div>
                    <div class="tr-card-body">
                        <ul class="tr-license-free__features">
                            <li><?php echo wp_kses($check_svg, tam_rank_kses_svg()); ?><span><?php tamrank_e('free_feature_meta_score', 'Meta score analysis'); ?></span>
                            </li>
                            <li><?php echo wp_kses($check_svg, tam_rank_kses_svg()); ?><span><?php tamrank_e('free_feature_schema', 'Schema markup generator'); ?></span>
                            </li>
                            <li><?php echo wp_kses($check_svg, tam_rank_kses_svg()); ?><span><?php tamrank_e('free_feature_seo_audit', 'SEO Audit'); ?></span>
                            </li>
                            <li><?php echo wp_kses($check_svg, tam_rank_kses_svg()); ?><span><?php tamrank_e('free_feature_404', '404 Monitor'); ?></span>
                            </li>
                            <li><?php echo wp_kses($check_svg, tam_rank_kses_svg()); ?><span><?php tamrank_e('free_feature_redirects', 'Redirects'); ?></span>
                            </li>
                            <li><?php echo wp_kses($check_svg, tam_rank_kses_svg()); ?><span><?php tamrank_e('free_feature_robots', 'Robots.txt editor'); ?></span>
                            </li>
                        </ul>
                    </div>
                </div>

                <!-- PRO voordelen -->
                <div class="tr-card">
                    <div class="tr-card-header">
                        <h2 class="tr-card-title"><?php tamrank_e('get_more_from_tamrank', 'Get more from TamRank'); ?></h2>
                    </div>
                    <div class="tr-card-body">
                        <ul class="tr-license-free__features tr-license-free__features--pro">
                            <li>
                                <?php echo wp_kses($check_svg, tam_rank_kses_svg()); ?>
                                <span><strong><?php tamrank_e('pro_ai_meta_title', 'AI Meta Generator'); ?></strong> —
                                    <?php tamrank_e('pro_ai_meta_desc', 'Automatically generate SEO titles and descriptions'); ?></span>
                            </li>
                            <li>
                                <?php echo wp_kses($check_svg, tam_rank_kses_svg()); ?>
                                <span><strong><?php tamrank_e('pro_gsc_title', 'Search Console Insights'); ?></strong> —
                                    <?php tamrank_e('pro_gsc_desc', 'Keywords, positions and clicks per page'); ?></span>
                            </li>
                            <li>
                                <?php echo wp_kses($check_svg, tam_rank_kses_svg()); ?>
                                <span><strong><?php tamrank_e('pro_pagespeed_title', 'PageSpeed Monitor'); ?></strong> —
                                    <?php tamrank_e('pro_pagespeed_desc', 'Track your load times and Core Web Vitals'); ?></span>
                            </li>
                            <li>
                                <?php echo wp_kses($check_svg, tam_rank_kses_svg()); ?>
                                <span><strong><?php tamrank_e('pro_mcp_title', 'AI Agent (MCP)'); ?></strong> —
                                    <?php tamrank_e('pro_mcp_desc', 'Let Claude, Cursor and ChatGPT run SEO actions for you'); ?></span>
                            </li>
                        </ul>

                        <p class="tr-license-free__more">
                            <?php tamrank_e('pro_more_features', '+ 8 more features including Topical Authority and priority support'); ?>
                        </p>

                        <div class="tr-license-free__cta">
                            <a href="<?php echo esc_url(tam_rank_get_upgrade_url('settings', 'license_tab')); ?>"
                                class="tr-btn tr-btn--primary tr-btn--lg" target="_blank" rel="noopener">
                                <?php tamrank_e('upgrade_to_pro', 'Upgrade to PRO'); ?>
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                    stroke-width="2">
                                    <path d="M5 12h14M12 5l7 7-7 7" />
                                </svg>
                            </a>
                            <p class="tr-license-free__benefits">
                                <?php tamrank_e('benefit_instant', 'Immediately active'); ?> ·
                                <?php tamrank_e('auto_connect_short', 'No reconfiguration needed'); ?>
                            </p>
                        </div>

                        <div class="tr-separator"></div>

                        <?php
                        // Activation lives in the PRO add-on.
                        ?>
                        <div class="tr-license-free__howto">
                            <p class="tr-license-free__howto-title">
                                <?php tamrank_e('pro_activate_howto_title', 'How does PRO activation work?'); ?>
                            </p>
                            <ol class="tr-license-free__howto-steps">
                                <li><?php tamrank_e('pro_activate_step1', 'Choose a PRO plan and complete checkout.'); ?></li>
                                <li><?php tamrank_e('pro_activate_step2', 'Install the PRO add-on you receive by email.'); ?></li>
                                <li><?php tamrank_e('pro_activate_step3', 'Enter your license key to unlock all PRO features instantly.'); ?></li>
                            </ol>
                        </div>
                    </div>
                </div>

            </div>

        </div>
        <?php
    }

}
