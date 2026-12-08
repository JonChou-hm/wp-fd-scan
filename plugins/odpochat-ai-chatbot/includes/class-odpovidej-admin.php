<?php

if (!defined('ABSPATH')) {
    exit;
}

class Odpovidej_Admin
{
    // Last-resort fallbacks, used only if the live account overview can't
    // be fetched (never as an assumption about the account's plan): the
    // Free plan's source-URL (webpage) limit and its text-source limit.
    private const FALLBACK_URL_LIMIT = 500;
    private const FALLBACK_TEXT_LIMIT = 10;
    private const FREE_PLAN_ID = 10;
    private const STANDARD_PLAN_ID = 20;
    private const PRO_PLAN_ID = 30;

    private Odpovidej_Api_Client $api_client;
    private Odpovidej_Sitemap_Discovery $sitemap_discovery;

    public function __construct(Odpovidej_Api_Client $api_client, Odpovidej_Sitemap_Discovery $sitemap_discovery)
    {
        $this->api_client = $api_client;
        $this->sitemap_discovery = $sitemap_discovery;
    }

    public function init(): void
    {
        add_action('admin_menu', [$this, 'register_menu']);
        add_action('wp_dashboard_setup', [$this, 'register_dashboard_widget']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_dashboard_widget_style']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_plan_usage_banner_style']);
        add_action('in_admin_header', [$this, 'render_plan_usage_banner']);
        add_action('admin_post_odpovidej_register', [$this, 'handle_register']);
        add_action('admin_post_odpovidej_login', [$this, 'handle_login']);
        add_action('admin_post_odpovidej_setup_continue', [$this, 'handle_setup_continue']);
        add_action('admin_post_odpovidej_onboarding_appearance', [$this, 'handle_onboarding_appearance']);
        add_action('admin_post_odpovidej_onboarding_skip_behavior', [$this, 'handle_onboarding_skip_behavior']);
        add_action('admin_post_odpovidej_save_display', [$this, 'handle_save_display']);
        add_action('admin_post_odpovidej_save_analytics', [$this, 'handle_save_analytics']);
        add_action('admin_post_odpovidej_disconnect', [$this, 'handle_disconnect']);
        add_action('admin_post_odpovidej_select_plan', [$this, 'handle_select_plan']);
        add_action('admin_post_odpovidej_change_plan', [$this, 'handle_change_plan']);
        add_action('admin_post_odpovidej_billing_portal', [$this, 'handle_billing_portal']);
        add_filter('allowed_redirect_hosts', [$this, 'allow_stripe_redirect_hosts']);
        add_action('admin_post_odpovidej_settings_basic', [$this, 'handle_settings_basic']);
        add_action('admin_post_odpovidej_settings_appearance', [$this, 'handle_settings_appearance']);
        add_action('admin_post_odpovidej_settings_behavior', [$this, 'handle_settings_behavior']);
        add_action('admin_post_odpovidej_resource_add', [$this, 'handle_resource_add']);
        add_action('wp_ajax_odpovidej_resource_delete', [$this, 'handle_resource_delete']);
        add_action('wp_ajax_odpovidej_prompt_wizard_data', [$this, 'handle_prompt_wizard_data']);
        add_action('wp_ajax_odpovidej_upload_icon', [$this, 'handle_upload_icon']);
        add_action('wp_ajax_odpovidej_discover_site', [$this, 'handle_discover_site']);
        add_action('admin_post_odpovidej_resource_bulk_add', [$this, 'handle_resource_bulk_add']);
        add_action('wp_ajax_odpovidej_report_timeline', [$this, 'handle_report_timeline']);
        add_filter('all_plugins', [$this, 'filter_plugin_list_i18n']);
    }

    /**
     * WordPress reads the plugin's Name/Description/Author straight out of
     * the file header comment, so the Plugins list would otherwise always
     * show the Czech text regardless of the site's language. Rewrite those
     * fields here to follow Odpovidej_I18n the same way as the rest of the
     * plugin's UI.
     */
    public function filter_plugin_list_i18n(array $plugins): array
    {
        $file = plugin_basename(ODPOVIDEJ_PLUGIN_FILE);
        if (!isset($plugins[$file])) {
            return $plugins;
        }

        $brand_name = Odpovidej_I18n::is_cs() ? 'Odpovidej' : 'Odpochat';

        $plugins[$file]['Name'] = $brand_name . ' AI Chatbot';
        $plugins[$file]['Title'] = $plugins[$file]['Name'];
        $plugins[$file]['Description'] = Odpovidej_I18n::t('AI chatbot pro váš web na pár kliknutí – odpovídá zákazníkům 24/7, učí se z obsahu vašich stránek a pomáhá zvyšovat konverze. Instalace bez psaní kódu, správa přímo ve WordPressu.');
        $plugins[$file]['Author'] = Odpovidej_I18n::app_name();
        $plugins[$file]['AuthorName'] = Odpovidej_I18n::app_name();
        // Plugin URI intentionally left unset - WordPress.org requires the
        // Plugin URI and Author URI headers to differ (or only one of them
        // to be present), and Author URI is the more meaningful one here.
        $plugins[$file]['AuthorURI'] = Odpovidej_I18n::web_domain();

        return $plugins;
    }

    public function register_menu(): void
    {
        $options = Odpovidej_Options::get_all();
        $is_connected = $options['auth_token'] !== '' && $options['api_key'] !== '';
        $unread_count = $is_connected ? (int) $options['unread_conversations_count'] : 0;

        $brand_name = Odpovidej_I18n::app_name();

        add_menu_page(
            $this->append_count_badge($brand_name, $unread_count),
            $this->append_count_badge($brand_name, $unread_count),
            'manage_options',
            'odpovidej',
            [$this, 'render_page'],
            'dashicons-format-chat'
        );

        if ($is_connected && $options['setup_completed']) {
            // Same slug as the parent menu - this replaces WP's
            // auto-added duplicate top item (which would otherwise be
            // labelled with the brand name again) and, being the parent's
            // own slug, always renders first regardless of call order below.
            add_submenu_page(
                'odpovidej',
                Odpovidej_I18n::t('Report'),
                Odpovidej_I18n::t('Report'),
                'manage_options',
                'odpovidej',
                [$this, 'render_page']
            );
            add_submenu_page(
                'odpovidej',
                Odpovidej_I18n::t('Inbox'),
                $this->append_count_badge(Odpovidej_I18n::t('Inbox'), $unread_count),
                'manage_options',
                'odpovidej-inbox',
                [$this, 'render_inbox_page']
            );
            add_submenu_page(
                'odpovidej',
                Odpovidej_I18n::t('Nastavení'),
                $this->get_settings_menu_title(),
                'manage_options',
                'odpovidej-settings',
                [$this, 'render_settings_page']
            );
        }
        if ($is_connected) {
            add_submenu_page(
                'odpovidej',
                Odpovidej_I18n::t('Fakturace'),
                Odpovidej_I18n::t('Tarif'),
                'manage_options',
                'odpovidej-billing',
                [$this, 'render_billing_page']
            );
        }
    }

    /**
     * WP-core-style red count bubble (same markup WP itself uses on e.g.
     * "Plugins" for pending updates or "Comments" for unread ones),
     * appended to a menu label when $count is positive.
     */
    private function append_count_badge(string $label, int $count): string
    {
        if ($count <= 0) {
            return $label;
        }

        return $label . ' <span class="update-plugins count-' . $count . '"><span class="update-count">' . $count . '</span></span>';
    }

    /**
     * "Nastavení" sidebar label with the same count-bubble treatment
     * when the account has sections left over from onboarding - based on
     * the locally cached completion flags so it costs nothing extra on
     * every wp-admin page load. The flags refresh whenever settings are
     * saved (persist_remote_state) or the settings page itself is opened.
     */
    private function get_settings_menu_title(): string
    {
        $count = count($this->get_incomplete_settings_sections_from_options());

        return $this->append_count_badge(Odpovidej_I18n::t('Nastavení'), $count);
    }

    private function get_incomplete_settings_sections_from_options(): array
    {
        $options = Odpovidej_Options::get_all();
        $missing = [];
        if (!$options['settings_basic_completed']) {
            $missing[] = Odpovidej_I18n::t('Základy');
        }
        if (!$options['settings_appearance_completed']) {
            $missing[] = Odpovidej_I18n::t('Vzhled');
        }
        if (!$options['settings_instructions_completed']) {
            $missing[] = Odpovidej_I18n::t('Chování chatbota');
        }
        if ($options['resources_count'] === 0) {
            $missing[] = Odpovidej_I18n::t('Zdrojové informace');
        }

        return $missing;
    }

    /**
     * Recomputes the unread-conversations badge from a freshly fetched
     * conversation list - counts anything created after the last time
     * the admin actually opened the Inbox list. Called opportunistically
     * whenever the plugin's own pages fetch the inbox anyway (Report),
     * so it costs nothing extra and stays reasonably fresh without any
     * background polling.
     */
    private function update_unread_count_from_conversations(array $conversations): void
    {
        $last_view = Odpovidej_Options::get('last_inbox_view', '');

        // First time this is ever computed (fresh install, or an update
        // from a plugin version that didn't track this yet) - baseline to
        // now rather than flagging the whole existing history as unread.
        if ($last_view === '') {
            $this->mark_inbox_as_read();
            return;
        }

        $last_view_time = strtotime($last_view);
        $count = 0;
        foreach ($conversations as $conversation) {
            $created_time = strtotime((string) ($conversation['createdDate'] ?? ''));
            if ($created_time && $created_time > $last_view_time) {
                $count++;
            }
        }

        Odpovidej_Options::update(['unread_conversations_count' => $count]);
    }

    private function mark_inbox_as_read(): void
    {
        Odpovidej_Options::update([
            // Explicit UTC with a 'Z' suffix (rather than current_time()'s
            // naive "Y-m-d H:i:s") so strtotime() on both sides of the
            // comparison in update_unread_count_from_conversations() means
            // the same instant regardless of the server's default timezone.
            'last_inbox_view' => gmdate('Y-m-d\TH:i:s\Z'),
            'unread_conversations_count' => 0,
        ]);
    }

    public function render_settings_page(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html(Odpovidej_I18n::t('Nemáte oprávnění pro přístup na tuto stránku.')));
        }

        $options = Odpovidej_Options::get_all();
        $is_connected = $options['auth_token'] !== '' && $options['api_key'] !== '';

        // Fetched here (before render_admin_inline_assets(), rather than
        // its previous spot right before render_settings_section_resources())
        // so the real per-type resource limit (never a hardcoded plan
        // assumption) is already known for the JS-side "Analyze site
        // content" resource-limit hint too - see fetch_account_resource_limits().
        $overview_response = ['ok' => false, 'data' => null];
        $plan_limits = $this->fallback_plan_limits();
        if ($is_connected) {
            $overview_response = $this->api_client->get_overview($options['auth_token']);
            if ($overview_response['ok'] && is_array($overview_response['data'])) {
                $this->cache_plan_snapshot($overview_response['data']);
                $plan_limits = $this->extract_plan_limits($overview_response['data']);
            }
        }
        $resource_limit = $plan_limits['url'];

        echo '<div class="wrap odpovidej-wrap">';
        $this->render_admin_inline_assets($resource_limit);
        echo '<div class="odpovidej-header">';
        echo '<span class="dashicons dashicons-admin-generic"></span>';
        echo '<div><h1>' . esc_html(Odpovidej_I18n::t('Nastavení')) . '</h1>';
        echo '<p>' . esc_html(Odpovidej_I18n::t('Stejná nastavení jako v sekci Nastavení v aplikaci Odpovidej.cz.')) . '</p>';
        echo '</div></div>';

        $notice = Odpovidej_Options::pull_notice();
        if ($notice) {
            $class = $notice['type'] === 'error' ? 'notice notice-error' : 'notice notice-success';
            echo '<div class="' . esc_attr($class) . '"><p>' . esc_html($notice['message']) . '</p></div>';
        }

        if (!$is_connected) {
            echo '<div class="odpovidej-card"><p>' . esc_html(Odpovidej_I18n::t('Plugin zatím není připojený k účtu Odpovidej.cz.')) . '</p></div>';
            echo '</div>';
            return;
        }

        $response = $this->api_client->get_settings($options['auth_token']);
        if (!$response['ok'] || !is_array($response['data'])) {
            echo '<div class="odpovidej-card"><p>' . esc_html($response['error'] ?: Odpovidej_I18n::t('Nastavení se nepodařilo načíst.')) . '</p></div>';
            echo '</div>';
            return;
        }

        $data = $response['data'];
        $api_key_data = $data['apiKey'] ?? [];
        $resources = $data['resources'] ?? [];
        $color_options = $data['colorOptions'] ?? [1, 2, 3, 4];
        $icon_options = $data['iconOptions'] ?? range(1, 9);

        // Keep the cached count fresh on every view (not just after a
        // save) so the "Nastavení" menu badge can't drift from reality -
        // e.g. an install that already had resources before this
        // completion-tracking feature existed.
        if ($options['resources_count'] !== count($resources)) {
            Odpovidej_Options::update(['resources_count' => count($resources)]);
        }

        // Locally tracked (set true the first time each section is saved
        // through this plugin) rather than apiKey.settingsBasicCompleted/
        // etc. - the backend forces all three of those true during the
        // very first onboarding step, so they can't tell us whether
        // Vzhled/Chování chatbota were ever actually visited.
        // Základy also counts as done if a company name is already set
        // (true for every install that finished onboarding before this
        // per-section tracking existed, or that just never re-saved this
        // exact tab) - Vzhled/Chování have no equally unambiguous signal
        // to infer from, so those rely on the tracked flag alone.
        $is_basic_done = (bool) $options['settings_basic_completed'] || (string) ($api_key_data['companyName'] ?? '') !== '';
        if ($is_basic_done && !$options['settings_basic_completed']) {
            Odpovidej_Options::update(['settings_basic_completed' => true]);
        }
        $is_appearance_done = (bool) $options['settings_appearance_completed'];
        $is_behavior_done = (bool) $options['settings_instructions_completed'];
        $is_resources_done = $resources !== [];

        $incomplete = [];
        if (!$is_basic_done) {
            $incomplete[] = Odpovidej_I18n::t('Základy');
        }
        if (!$is_appearance_done) {
            $incomplete[] = Odpovidej_I18n::t('Vzhled');
        }
        if (!$is_behavior_done) {
            $incomplete[] = Odpovidej_I18n::t('Chování chatbota');
        }
        if (!$is_resources_done) {
            $incomplete[] = Odpovidej_I18n::t('Zdrojové informace');
        }
        if ($incomplete !== []) {
            echo '<div class="notice notice-warning odpovidej-incomplete-notice"><p>' . esc_html(Odpovidej_I18n::t('Ještě jste neprošli všechna nastavení:')) . ' <strong>' . esc_html(implode(', ', $incomplete)) . '</strong>. ' . esc_html(Odpovidej_I18n::t('Nedokončené sekce jsou označené níže.')) . '</p></div>';
        }

        // $overview_response was already fetched (and cache_plan_snapshot()
        // already called) up above, alongside $resource_limit.
        $resource_limits = ($overview_response['ok'] && is_array($overview_response['data']))
            ? ($overview_response['data']['resources'] ?? [])
            : [];

        $this->render_settings_section_basic($api_key_data, $is_basic_done);
        $this->render_settings_section_appearance($api_key_data, $color_options, $icon_options, $is_appearance_done);
        $this->render_settings_section_behavior($api_key_data, $is_behavior_done);
        $this->render_settings_section_resources($resources, $resource_limits, $plan_limits, $is_resources_done);
        $this->render_settings_section_integrations();
        $this->render_settings_section_display($options);
        $this->render_settings_section_analytics($options);

        $detected_urls = $this->sitemap_discovery->discover(home_url('/'));
        $this->render_settings_section_connection($detected_urls);

        $this->render_live_widget_preview();

        echo '</div>';
    }

    private function render_settings_section_display(array $options): void
    {
        echo '<div class="odpovidej-settings-section"><h2 class="odpovidej-settings-title">' . esc_html(Odpovidej_I18n::t('Zobrazení widgetu')) . '</h2>';
        echo '<div class="odpovidej-card">';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('odpovidej_save_display');
        echo '<input type="hidden" name="action" value="odpovidej_save_display" />';
        echo '<p><label><input type="radio" name="display_mode" value="global" ' . checked($options['display_mode'], 'global', false) . ' /> ' . esc_html(Odpovidej_I18n::t('Na celém webu mimo administrace (výchozí volba)')) . '</label></p>';
        echo '<p><label><input type="radio" name="display_mode" value="global_admin" ' . checked($options['display_mode'], 'global_admin', false) . ' /> ' . esc_html(Odpovidej_I18n::t('Na celém webu včetně administrace')) . '</label></p>';
        echo '<p><label><input type="radio" name="display_mode" value="admin_only" ' . checked($options['display_mode'], 'admin_only', false) . ' /> ' . esc_html(Odpovidej_I18n::t('Jen v administraci')) . '</label></p>';
        echo '<p><label><input type="radio" name="display_mode" value="custom" ' . checked($options['display_mode'], 'custom', false) . ' /> ' . esc_html(Odpovidej_I18n::t('Na vybraných stránkách')) . '</label></p>';
        echo '<div id="odpovidej-display-rules" class="odpovidej-display-rules">';
        echo '<p><label for="include_rules"><strong>' . esc_html(Odpovidej_I18n::t('Zobrazit na')) . '</strong></label><br />';
        echo '<textarea id="include_rules" name="include_rules" rows="5" style="width:100%;" placeholder="/kontakt&#10;/blog/*&#10;https://example.cz/landing/*">' . esc_textarea(implode("\n", $options['include_rules'])) . '</textarea></p>';
        echo '<p class="description">' . esc_html(Odpovidej_I18n::t('Nechte prázdné, pokud má být vidět všude (kromě toho, co uvedete níže).')) . '</p>';
        echo '<p><label for="exclude_rules"><strong>' . esc_html(Odpovidej_I18n::t('Skrýt na')) . '</strong></label><br />';
        echo '<textarea id="exclude_rules" name="exclude_rules" rows="5" style="width:100%;" placeholder="/dekujeme&#10;/checkout/*">' . esc_textarea(implode("\n", $options['exclude_rules'])) . '</textarea></p>';
        echo '<p class="description">' . esc_html(Odpovidej_I18n::t('Obě pole jde kombinovat - třeba zobrazit v celém blogu, ale skrýt na jedné konkrétní stránce. Jedno pravidlo na řádek, hvězdička funguje jako wildcard.')) . '</p>';
        echo '</div>';
        submit_button(Odpovidej_I18n::t('Uložit pravidla zobrazení'));
        echo '</form>';
        echo '</div></div>';
    }

    /**
     * Opt-in for Microsoft Clarity (session recording) on this plugin's own
     * wp-admin screens - off by default. See render_clarity_snippet() for
     * where the actual script only loads once this is enabled.
     */
    private function render_settings_section_analytics(array $options): void
    {
        echo '<div class="odpovidej-settings-section"><h2 class="odpovidej-settings-title">' . esc_html(Odpovidej_I18n::t('Analytika')) . '</h2>';
        echo '<div class="odpovidej-card">';
        echo '<p class="description">' . esc_html(Odpovidej_I18n::t('Pomozte nám vylepšovat plugin nahráváním anonymních relací z jeho vlastních stránek ve vašem adminu. Nic se nesbírá, dokud to zde nezapnete.')) . '</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('odpovidej_save_analytics');
        echo '<input type="hidden" name="action" value="odpovidej_save_analytics" />';
        echo '<p><label><input type="checkbox" name="analytics_opt_in" value="1" ' . checked($options['analytics_opt_in'], true, false) . ' /> ' . esc_html(Odpovidej_I18n::t('Povolit anonymní nahrávání relací')) . '</label></p>';
        submit_button(Odpovidej_I18n::t('Uložit'));
        echo '</form>';
        echo '</div></div>';
    }

    private function render_settings_section_connection(array $detected_urls): void
    {
        echo '<div class="odpovidej-settings-section"><h2 class="odpovidej-settings-title">' . esc_html(Odpovidej_I18n::t('Správa napojení')) . '</h2>';
        echo '<div class="odpovidej-card">';
        echo '<p class="description">' . esc_html(Odpovidej_I18n::t('Detailní úpravy promptu a vzhledu zůstávají v aplikaci Odpovidej.cz.')) . '</p>';
        echo '<p><a class="button button-secondary" href="' . esc_url(Odpovidej_I18n::app_domain()) . '" target="_blank" rel="noreferrer">' . esc_html(Odpovidej_I18n::t('Kompletní nastavení na Odpovidej.cz')) . ' <span class="dashicons dashicons-external"></span></a></p>';
        echo '<p><strong>' . esc_html(Odpovidej_I18n::t('Poslední průchod sitemapou:')) . '</strong> ' . esc_html((string) count($detected_urls)) . ' URL</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" onsubmit="return confirm(\'' . esc_js(Odpovidej_I18n::t('Opravdu chcete plugin odpojit?')) . '\');">';
        wp_nonce_field('odpovidej_disconnect');
        echo '<input type="hidden" name="action" value="odpovidej_disconnect" />';
        submit_button(Odpovidej_I18n::t('Odpojit plugin'), 'delete');
        echo '</form>';
        echo '</div></div>';
    }

    private function render_settings_section_badge(bool $is_done): string
    {
        if ($is_done) {
            return '';
        }

        return ' <span class="odpovidej-settings-incomplete-badge">' . esc_html(Odpovidej_I18n::t('Nedokončeno')) . '</span>';
    }

    private function render_settings_section_basic(array $api_key_data, bool $is_done = true): void
    {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render_settings_section_badge() already escapes its own output.
        echo '<div class="odpovidej-settings-section"><h2 class="odpovidej-settings-title">' . esc_html(Odpovidej_I18n::t('Základy')) . $this->render_settings_section_badge($is_done) . '</h2>';
        echo '<div class="odpovidej-card">';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('odpovidej_settings_basic');
        echo '<input type="hidden" name="action" value="odpovidej_settings_basic" />';
        echo '<table class="form-table"><tbody>';
        echo '<tr><th scope="row"><label for="company_name">' . esc_html(Odpovidej_I18n::t('Firma nebo jméno')) . '</label></th><td><input type="text" id="company_name" name="company_name" class="regular-text" maxlength="255" value="' . esc_attr((string) ($api_key_data['companyName'] ?? '')) . '" required /></td></tr>';
        echo '<tr><th scope="row">' . esc_html(Odpovidej_I18n::t('Doména')) . '</th><td><code>' . esc_html((string) ($api_key_data['domain'] ?? '')) . '</code></td></tr>';
        echo '</tbody></table>';
        submit_button(Odpovidej_I18n::t('Uložit údaje'));
        echo '</form>';
        echo '</div></div>';
    }

    private function render_settings_section_appearance(array $api_key_data, array $color_options, array $icon_options, bool $is_done = true): void
    {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render_settings_section_badge() already escapes its own output.
        echo '<div class="odpovidej-settings-section"><h2 class="odpovidej-settings-title">' . esc_html(Odpovidej_I18n::t('Vzhled')) . $this->render_settings_section_badge($is_done) . '</h2>';
        echo '<div class="odpovidej-card">';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('odpovidej_settings_appearance');
        echo '<input type="hidden" name="action" value="odpovidej_settings_appearance" />';
        $this->render_appearance_fields($api_key_data, $color_options, $icon_options);
        submit_button(Odpovidej_I18n::t('Uložit vzhled'));
        echo '</form>';
        echo '</div></div>';
    }

    /**
     * Just the appearance <table> rows (name/greeting/bubble/color/icon) -
     * shared between the Nastavení > Vzhled section and onboarding's own
     * "Vzhled" step, each of which wraps it in its own form/section markup.
     */
    private function render_appearance_fields(array $api_key_data, array $color_options, array $icon_options): void
    {
        $color_hexes = [1 => '#724ae8', 2 => '#4a80e8', 3 => '#529127', 4 => '#ff8210'];
        $current_color = (string) ($api_key_data['colorId'] ?? '1');

        echo '<table class="form-table"><tbody>';

        echo '<tr><th scope="row"><label for="custom_name">' . esc_html(Odpovidej_I18n::t('Název chatbota')) . '</label></th><td><input type="text" id="custom_name" name="custom_name" class="regular-text" maxlength="255" value="' . esc_attr((string) ($api_key_data['customName'] ?? '')) . '" /></td></tr>';
        echo '<tr><th scope="row"><label for="custom_greeting">' . esc_html(Odpovidej_I18n::t('Uvítací text')) . '</label></th><td><textarea id="custom_greeting" name="custom_greeting" rows="3" class="large-text" maxlength="100">' . esc_textarea((string) ($api_key_data['customGreeting'] ?? '')) . '</textarea><p class="description">' . esc_html(Odpovidej_I18n::t('Maximálně 100 znaků.')) . '</p></td></tr>';
        echo '<tr><th scope="row"><label for="bubble_text">' . esc_html(Odpovidej_I18n::t('Text bubliny')) . '</label></th><td><input type="text" id="bubble_text" name="bubble_text" class="regular-text" maxlength="30" value="' . esc_attr((string) ($api_key_data['bubbleText'] ?? '')) . '" /><p class="description">' . esc_html(Odpovidej_I18n::t('Maximálně 30 znaků.')) . '</p></td></tr>';
        echo '<tr><th scope="row"><label for="show_bubble">' . esc_html(Odpovidej_I18n::t('Zobrazit bublinu')) . '</label></th><td><label><input type="checkbox" id="show_bubble" name="show_bubble" value="1" ' . checked(!empty($api_key_data['showBubble']), true, false) . ' /> ' . esc_html(Odpovidej_I18n::t('Zobrazovat uvítací bublinu u widgetu')) . '</label></td></tr>';

        echo '<tr><th scope="row">' . esc_html(Odpovidej_I18n::t('Barva')) . '</th><td class="odpovidej-color-options">';
        foreach ($color_options as $color_id) {
            $color_id = (string) $color_id;
            $hex = $color_hexes[(int) $color_id] ?? '#724ae8';
            echo '<label class="odpovidej-color-option"><input type="radio" name="color" value="' . esc_attr($color_id) . '" ' . checked($current_color, $color_id, false) . ' /><span class="odpovidej-color-swatch" style="background:' . esc_attr($hex) . ';"></span></label>';
        }
        echo '</td></tr>';

        $icon_base_url = trailingslashit(apply_filters('odpovidej_widget_base_url', Odpovidej_I18n::app_domain())) . 'images/chatIcons/';
        $is_custom_icon = !empty($api_key_data['isCustomChatIcon']);
        $current_icon = (string) ($api_key_data['chatIcon'] ?? '1');
        $is_free_plan = (int) ($api_key_data['planId'] ?? self::FREE_PLAN_ID) === self::FREE_PLAN_ID;

        echo '<tr><th scope="row">' . esc_html(Odpovidej_I18n::t('Ikonka')) . '</th><td>';
        echo '<div class="odpovidej-icon-options">';
        foreach ($icon_options as $icon_id) {
            $icon_id = (string) $icon_id;
            echo '<label class="odpovidej-icon-option"><input type="radio" name="chat_icon" value="' . esc_attr($icon_id) . '" ' . checked(!$is_custom_icon && $current_icon === $icon_id, true, false) . ' /><img src="' . esc_url($icon_base_url . $icon_id . '.png') . '" alt="' . esc_attr(Odpovidej_I18n::t('Ikonka')) . ' ' . esc_attr($icon_id) . '" /></label>';
        }
        echo '<label class="odpovidej-icon-option odpovidej-icon-option--custom' . ($is_free_plan ? ' is-locked' : '') . '" id="odpovidej-icon-custom-label" title="' . ($is_free_plan ? esc_attr(Odpovidej_I18n::t('Vlastní ikona je dostupná od tarifu Standard')) : esc_attr(Odpovidej_I18n::t('Nahrát vlastní ikonu'))) . '">';
        echo '<input type="radio" name="chat_icon" id="odpovidej-icon-custom-radio" value="custom" ' . checked($is_custom_icon, true, false) . ' ' . disabled($is_free_plan, true, false) . ' />';
        if ($is_custom_icon) {
            echo '<img id="odpovidej-icon-custom-preview" src="' . esc_url($icon_base_url . esc_attr($current_icon) . '.png') . '" alt="' . esc_attr(Odpovidej_I18n::t('Vlastní ikona')) . '" />';
        } else {
            echo '<span class="odpovidej-icon-plus" id="odpovidej-icon-custom-preview-placeholder">' . ($is_free_plan ? '🔒' : '+') . '</span>';
        }
        echo '</label>';
        echo '</div>';
        if (!$is_free_plan) {
            echo '<input type="file" id="odpovidej-icon-upload-input" accept="image/png,image/jpeg,image/webp" hidden />';
            echo '<p class="description" id="odpovidej-icon-upload-status"></p>';
        } else {
            echo '<p class="description">' . esc_html(Odpovidej_I18n::t('Vlastní ikona je dostupná od tarifu Standard.')) . ' <a href="' . esc_url($this->get_admin_page_url([], 'odpovidej-billing')) . '">' . esc_html(Odpovidej_I18n::t('Aktivovat placený tarif')) . '</a></p>';
        }
        echo '</td></tr>';

        echo '</tbody></table>';
    }

    private function render_settings_section_behavior(array $api_key_data, bool $is_done = true): void
    {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render_settings_section_badge() already escapes its own output.
        echo '<div class="odpovidej-settings-section"><h2 class="odpovidej-settings-title">' . esc_html(Odpovidej_I18n::t('Chování chatbota')) . $this->render_settings_section_badge($is_done) . '</h2>';
        echo '<div class="odpovidej-card">';
        echo '<p class="description">' . esc_html(Odpovidej_I18n::t('Popis osobnosti chatbota a způsobu, jak má odpovídat.')) . '</p>';
        echo '<p>';
        echo '<button type="button" id="odpovidej-prompt-wizard-open" class="button button-primary" data-company-name="' . esc_attr((string) ($api_key_data['companyName'] ?? '')) . '" data-custom-name="' . esc_attr((string) ($api_key_data['customName'] ?? '')) . '"><span class="dashicons dashicons-admin-customizer"></span> ' . esc_html(Odpovidej_I18n::t('Spustit průvodce')) . '</button> ';
        echo '<button type="button" id="odpovidej-instructions-edit-open" class="button">' . esc_html(Odpovidej_I18n::t('Upravit prompt (pokročilé)')) . '</button>';
        echo '</p>';
        echo '</div></div>';

        $this->render_instructions_edit_modal($api_key_data);
        $this->render_prompt_wizard_modal();
    }

    /**
     * The raw prompt textarea is tucked behind "Upravit prompt
     * (pokročilé)" by default, same as app.odpovidej.cz - most people
     * should only ever need Spustit průvodce, this is for people who
     * want to hand-edit the generated result.
     */
    private function render_instructions_edit_modal(array $api_key_data): void
    {
        echo '<div id="odpovidej-instructions-modal" class="odpovidej-modal" hidden>';
        echo '<div class="odpovidej-modal-backdrop"></div>';
        echo '<div class="odpovidej-modal-dialog">';
        echo '<div class="odpovidej-modal-header"><h2>' . esc_html(Odpovidej_I18n::t('Upravit prompt (pokročilé)')) . '</h2><button type="button" class="odpovidej-modal-close" aria-label="' . esc_attr(Odpovidej_I18n::t('Zavřít')) . '">&times;</button></div>';
        echo '<div class="odpovidej-modal-body">';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('odpovidej_settings_behavior');
        echo '<input type="hidden" name="action" value="odpovidej_settings_behavior" />';
        echo '<p><label for="instructions"><strong>' . esc_html(Odpovidej_I18n::t('Instrukce pro chatbota')) . '</strong></label><br />';
        echo '<textarea id="instructions" name="instructions" rows="15" class="large-text" style="font-family:Consolas,Monaco,monospace;font-size:0.85rem;">' . esc_textarea((string) ($api_key_data['instructions'] ?? '')) . '</textarea></p>';
        submit_button(Odpovidej_I18n::t('Uložit chování'));
        echo '</form>';
        echo '</div></div></div>';
    }

    /**
     * Empty shell only - populated client-side once "Spustit průvodce" is
     * clicked (admin.js fetches the industry templates and behavior rules
     * via AJAX and fills this in), so the heavy translator-sourced payload
     * only loads when actually needed.
     */
    private function render_prompt_wizard_modal(): void
    {
        echo '<div id="odpovidej-prompt-wizard-modal" class="odpovidej-modal" hidden>';
        echo '<div class="odpovidej-modal-backdrop"></div>';
        echo '<div class="odpovidej-modal-dialog">';
        echo '<div class="odpovidej-modal-header"><h2>' . esc_html(Odpovidej_I18n::t('Průvodce nastavením chování')) . '</h2><button type="button" class="odpovidej-modal-close" aria-label="' . esc_attr(Odpovidej_I18n::t('Zavřít')) . '">&times;</button></div>';
        echo '<div class="odpovidej-modal-body" id="odpovidej-prompt-wizard-body"><p>' . esc_html(Odpovidej_I18n::t('Načítání…')) . '</p></div>';
        echo '</div>';
        echo '</div>';
    }

    private function render_settings_section_resources(array $resources, array $resource_limits, array $plan_limits, bool $is_done = true): void
    {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render_settings_section_badge() already escapes its own output.
        echo '<div class="odpovidej-settings-section"><h2 class="odpovidej-settings-title">' . esc_html(Odpovidej_I18n::t('Zdrojové informace')) . $this->render_settings_section_badge($is_done) . '</h2>';
        echo '<div class="odpovidej-card">';

        if (!empty($resource_limits)) {
            $used = (int) ($resource_limits['used'] ?? count($resources));
            $max = (int) ($resource_limits['max'] ?? 0);
            $percent = $max > 0 ? min(100, (int) round($used / $max * 100)) : 0;
            // $max is the webpage limit + the text limit combined (see
            // ApiKey::getApiKeyResourcesByType() on the backend), and the
            // two differ (e.g. 500 webpages + 10 texts on Free) - spell the
            // split out so the combined number isn't read as one flat cap.
            $breakdown = $this->format_limits_breakdown($plan_limits);
            echo '<p id="odpovidej-resource-usage-text" data-max="' . esc_attr((string) $max) . '" data-url-limit="' . esc_attr((string) $this->limit_for_js($plan_limits['url'])) . '" data-text-limit="' . esc_attr((string) $this->limit_for_js($plan_limits['text'])) . '">' . esc_html((string) $used) . ' ' . esc_html(Odpovidej_I18n::t('z')) . ' ' . esc_html((string) $max) . ' ' . esc_html(Odpovidej_I18n::t('podkladů použito.')) . esc_html($breakdown) . '</p>';
            echo '<div class="odpovidej-pw-bar-track" style="display:block;max-width:100%;margin-bottom:20px;"><div class="odpovidej-pw-bar" id="odpovidej-resource-usage-bar" style="width:' . esc_attr((string) $percent) . '%;background-color:#724ae8;"></div></div>';
        }

        echo '<p>';
        echo '<button type="button" id="odpovidej-discover-site-open" class="button button-primary button-hero"><span class="dashicons dashicons-admin-site-alt3"></span> ' . esc_html(Odpovidej_I18n::t('Analyzovat obsah webu')) . '</button> ';
        echo '<button type="button" id="odpovidej-custom-text-open" class="button button-hero"><span class="dashicons dashicons-edit-page"></span> ' . esc_html(Odpovidej_I18n::t('Vložit vlastní text')) . '</button>';
        echo '</p>';
        echo '<div id="odpovidej-discover-site-panel" hidden></div>';

        if ($resources !== []) {
            echo '<table class="widefat striped odpovidej-resource-table" style="margin-top:16px;"><thead><tr><th>' . esc_html(Odpovidej_I18n::t('Typ')) . '</th><th>' . esc_html(Odpovidej_I18n::t('Zdroj')) . '</th><th>' . esc_html(Odpovidej_I18n::t('Aktualizace')) . '</th><th></th></tr></thead><tbody id="odpovidej-resource-table-body">';
            foreach ($resources as $resource) {
                $type_label = ((int) ($resource['type'] ?? 1)) === 2 ? Odpovidej_I18n::t('Text') : Odpovidej_I18n::t('Webová stránka');
                $label = (string) ($resource['name'] ?: $resource['value'] ?? '');
                $updated = $this->format_conversation_date((string) ($resource['updatedDate'] ?? ''));
                echo '<tr data-resource-id="' . esc_attr((string) ($resource['id'] ?? 0)) . '">';
                echo '<td>' . esc_html($type_label) . '</td>';
                echo '<td>' . esc_html($label) . '</td>';
                echo '<td>' . esc_html($updated) . '</td>';
                echo '<td><button type="button" class="button odpovidej-resource-delete-btn" data-resource-id="' . esc_attr((string) ($resource['id'] ?? 0)) . '">' . esc_html(Odpovidej_I18n::t('Smazat')) . '</button></td>';
                echo '</tr>';
            }
            echo '</tbody></table>';
        } else {
            echo '<p class="description" id="odpovidej-resource-empty-message">' . esc_html(Odpovidej_I18n::t('Zatím žádné podkladové zdroje.')) . '</p>';
        }

        $text_resource_count = 0;
        foreach ($resources as $resource) {
            if ((int) ($resource['type'] ?? 1) === 2) {
                $text_resource_count++;
            }
        }
        $next_text_name = Odpovidej_I18n::t('Textový podklad') . ' ' . ($text_resource_count + 1);

        echo '<div id="odpovidej-custom-text-modal" class="odpovidej-modal" hidden>';
        echo '<div class="odpovidej-modal-backdrop"></div>';
        echo '<div class="odpovidej-modal-dialog">';
        echo '<div class="odpovidej-modal-header"><h2>' . esc_html(Odpovidej_I18n::t('Vložit vlastní text')) . '</h2><button type="button" class="odpovidej-modal-close" aria-label="' . esc_attr(Odpovidej_I18n::t('Zavřít')) . '">&times;</button></div>';
        echo '<div class="odpovidej-modal-body">';
        echo '<p class="description">' . esc_html(Odpovidej_I18n::t('Pro informace, které na webu nejsou, ale chcete, aby z nich chatbot čerpal v odpovědích (např. neveřejný ceník, interní pokyny, speciální nabídky apod.).')) . '</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('odpovidej_resource_add');
        echo '<input type="hidden" name="action" value="odpovidej_resource_add" />';
        echo '<input type="hidden" name="resource_type" value="2" />';
        echo '<p><label for="resource_value"><strong>' . esc_html(Odpovidej_I18n::t('Text')) . '</strong></label><br />';
        echo '<textarea id="resource_value" name="resource_value" rows="6" class="large-text" placeholder="' . esc_attr(Odpovidej_I18n::t('Vložte text, ceník, časté dotazy…')) . '"></textarea></p>';
        echo '<p><label for="resource_name"><strong>' . esc_html(Odpovidej_I18n::t('Název')) . '</strong></label><br />';
        echo '<input type="text" id="resource_name" name="resource_name" class="regular-text" value="' . esc_attr($next_text_name) . '" /></p>';
        submit_button(Odpovidej_I18n::t('Přidat text'));
        echo '</form>';
        echo '</div></div></div>';

        echo '</div></div>';
    }

    private function render_settings_section_integrations(): void
    {
        echo '<div class="odpovidej-settings-section"><h2 class="odpovidej-settings-title">' . esc_html(Odpovidej_I18n::t('Integrace')) . '</h2>';
        echo '<div class="odpovidej-card">';
        echo '<p class="description">' . esc_html(Odpovidej_I18n::t('Napojení na Google Analytics a Raynet CRM se nastavuje přímo v aplikaci Odpovidej.cz (vyžaduje zadání API klíčů).')) . '</p>';
        echo '<p><a class="button button-primary" href="' . esc_url(Odpovidej_I18n::app_domain()) . '" target="_blank" rel="noreferrer">' . esc_html(Odpovidej_I18n::t('Otevřít nastavení integrací')) . ' <span class="dashicons dashicons-external"></span></a></p>';
        echo '</div></div>';
    }

    public function render_inbox_page(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html(Odpovidej_I18n::t('Nemáte oprávnění pro přístup na tuto stránku.')));
        }

        $options = Odpovidej_Options::get_all();
        $is_connected = $options['auth_token'] !== '' && $options['api_key'] !== '';

        echo '<div class="wrap odpovidej-wrap">';
        $this->render_admin_inline_assets();
        echo '<div class="odpovidej-header">';
        echo '<span class="dashicons dashicons-email-alt"></span>';
        echo '<div><h1>' . esc_html(Odpovidej_I18n::t('Inbox')) . '</h1>';
        echo '<p>' . esc_html(Odpovidej_I18n::t('Konverzace návštěvníků s chatbotem na vašem webu.')) . '</p>';
        echo '</div></div>';

        if (!$is_connected) {
            echo '<div class="odpovidej-card"><p>' . esc_html(Odpovidej_I18n::t('Plugin zatím není připojený k účtu Odpovidej.cz.')) . '</p></div>';
            echo '</div>';
            return;
        }

        $conversation_id = isset($_GET['conversation']) ? (int) $_GET['conversation'] : 0;
        if ($conversation_id > 0) {
            $this->render_conversation_detail($options['auth_token'], $conversation_id);
        } else {
            $this->render_conversation_list($options['auth_token']);
        }

        $this->render_live_widget_preview();

        echo '</div>';
    }

    private function render_conversation_list(string $auth_token): void
    {
        $response = $this->api_client->get_inbox($auth_token, 50);
        if (!$response['ok'] || !is_array($response['data'])) {
            echo '<div class="odpovidej-card"><p>' . esc_html($response['error'] ?: Odpovidej_I18n::t('Konverzace se nepodařilo načíst.')) . '</p></div>';
            return;
        }

        // Actually looking at the list is what "read" means here - clear
        // the unread badge now that the admin is looking straight at it.
        $this->mark_inbox_as_read();

        $conversations = $response['data']['conversations'] ?? [];
        if ($conversations === []) {
            echo '<div class="odpovidej-card"><p>' . esc_html(Odpovidej_I18n::t('Zatím žádné konverzace. Jakmile s vámi někdo napíše přes chatbota, objeví se tady.')) . '</p></div>';
            return;
        }

        echo '<div class="odpovidej-card">';
        echo '<table class="widefat striped odpovidej-inbox-table"><thead><tr>';
        echo '<th>' . esc_html(Odpovidej_I18n::t('Datum')) . '</th><th>' . esc_html(Odpovidej_I18n::t('Kontakt')) . '</th><th>' . esc_html(Odpovidej_I18n::t('Náhled zprávy')) . '</th><th>' . esc_html(Odpovidej_I18n::t('Zpráv')) . '</th><th></th>';
        echo '</tr></thead><tbody>';
        foreach ($conversations as $conversation) {
            $id = (int) ($conversation['id'] ?? 0);
            $date = $this->format_conversation_date((string) ($conversation['createdDate'] ?? ''));
            $contact = trim((string) ($conversation['contactEmail'] ?? '') . ' ' . (string) ($conversation['contactPhone'] ?? ''));
            $detail_url = $this->get_admin_page_url(['conversation' => $id], 'odpovidej-inbox');
            echo '<tr>';
            echo '<td>' . esc_html($date) . '</td>';
            echo '<td>' . ($contact !== '' ? esc_html($contact) : '<span class="description">—</span>');
            if (!empty($conversation['isConversion'])) {
                echo ' <span class="odpovidej-badge">' . esc_html(Odpovidej_I18n::t('kontakt')) . '</span>';
            }
            echo '</td>';
            echo '<td><a href="' . esc_url($detail_url) . '">' . esc_html((string) ($conversation['preview'] ?? '')) . '</a></td>';
            echo '<td>' . esc_html((string) ($conversation['messageCount'] ?? 0)) . '</td>';
            echo '<td><a class="button button-small" href="' . esc_url($detail_url) . '">' . esc_html(Odpovidej_I18n::t('Otevřít')) . '</a></td>';
            echo '</tr>';
        }
        echo '</tbody></table>';
        echo '</div>';
    }

    private function render_conversation_detail(string $auth_token, int $conversation_id): void
    {
        echo '<p><a href="' . esc_url($this->get_admin_page_url([], 'odpovidej-inbox')) . '">&larr; ' . esc_html(Odpovidej_I18n::t('Zpět na seznam konverzací')) . '</a></p>';

        $response = $this->api_client->get_conversation($auth_token, $conversation_id);
        if (!$response['ok'] || !is_array($response['data'])) {
            echo '<div class="odpovidej-card"><p>' . esc_html($response['error'] ?: Odpovidej_I18n::t('Konverzaci se nepodařilo načíst.')) . '</p></div>';
            return;
        }

        $conversation = $response['data']['conversation'] ?? [];
        $messages = $response['data']['messages'] ?? [];

        echo '<div class="odpovidej-card odpovidej-conversation">';
        $contact = trim((string) ($conversation['contactEmail'] ?? '') . ' ' . (string) ($conversation['contactPhone'] ?? ''));
        if ($contact !== '') {
            echo '<p><strong>Kontakt:</strong> ' . esc_html($contact) . '</p>';
        }
        foreach ($messages as $message) {
            $is_ai = ($message['type'] ?? '') === 'ai';
            echo '<div class="odpovidej-message ' . ($is_ai ? 'is-ai' : 'is-user') . '">';
            echo '<span class="odpovidej-message-author">' . esc_html($is_ai ? Odpovidej_I18n::t('Chatbot') : Odpovidej_I18n::t('Návštěvník')) . '</span>';
            echo '<div class="odpovidej-message-bubble">' . wp_kses_post((string) ($message['message'] ?? '')) . '</div>';
            echo '</div>';
        }
        echo '</div>';
    }

    private function format_conversation_date(string $iso_date): string
    {
        if ($iso_date === '') {
            return '';
        }

        $timestamp = strtotime($iso_date);
        if (!$timestamp) {
            return $iso_date;
        }

        return wp_date('j. n. Y H:i', $timestamp);
    }

    public function render_overview_page(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html(Odpovidej_I18n::t('Nemáte oprávnění pro přístup na tuto stránku.')));
        }

        $options = Odpovidej_Options::get_all();
        $is_connected = $options['auth_token'] !== '' && $options['api_key'] !== '';

        echo '<div class="wrap odpovidej-wrap">';
        $this->render_admin_inline_assets();
        echo '<div class="odpovidej-header">';
        echo '<span class="dashicons dashicons-chart-area"></span>';
        echo '<div><h1>' . esc_html(Odpovidej_I18n::t('Report')) . '</h1>';
        echo '<p>' . esc_html(Odpovidej_I18n::t('Kolik lidí si s chatbotem povídá a kolik ještě máte prostoru ve svém tarifu.')) . '</p>';
        echo '</div></div>';

        $notice = Odpovidej_Options::pull_notice();
        if ($notice) {
            $class = $notice['type'] === 'error' ? 'notice notice-error' : 'notice notice-success';
            echo '<div class="' . esc_attr($class) . '"><p>' . esc_html($notice['message']) . '</p></div>';
        }

        if (!$is_connected) {
            echo '<div class="odpovidej-card"><p>' . esc_html(Odpovidej_I18n::t('Plugin zatím není připojený k účtu Odpovidej.cz.')) . '</p></div>';
            echo '</div>';
            return;
        }

        $response = $this->api_client->get_overview($options['auth_token']);
        if (!$response['ok'] || !is_array($response['data'])) {
            echo '<div class="odpovidej-card"><p>' . esc_html($response['error'] ?: Odpovidej_I18n::t('Přehled se nepodařilo načíst.')) . '</p></div>';
            echo '</div>';
            return;
        }

        $data = $response['data'];
        $plan = $data['plan'] ?? [];
        $resources = $data['resources'] ?? [];
        $this->cache_plan_snapshot($data);

        echo '<div class="odpovidej-report-stat-grid">';
        $this->render_report_stat_card('dashicons-email-alt', Odpovidej_I18n::t('Zprávy'), (string) ($data['messagesTotal'] ?? 0), Odpovidej_I18n::t('Celkový počet zpráv'));
        $this->render_report_stat_card('dashicons-format-chat', Odpovidej_I18n::t('Konverzace'), (string) ($data['conversationsTotal'] ?? 0), Odpovidej_I18n::t('Celkový počet konverzací'));
        echo '</div>';

        $timeline_response = $this->api_client->get_messages_timeline($options['auth_token'], 'month');
        $timeline = ($timeline_response['ok'] && is_array($timeline_response['data'])) ? $timeline_response['data'] : null;
        $this->render_report_timeline_card($timeline);

        // Fetched a bit deeper than what's actually displayed (5 rows) so
        // the unread count below has enough conversations to check
        // against - a single request covers both.
        $inbox_response = $this->api_client->get_inbox($options['auth_token'], 20);
        $recent_conversations = ($inbox_response['ok'] && is_array($inbox_response['data'])) ? ($inbox_response['data']['conversations'] ?? []) : [];
        if ($recent_conversations !== []) {
            $this->update_unread_count_from_conversations($recent_conversations);
        }
        $this->render_report_recent_conversations(array_slice($recent_conversations, 0, 5));

        echo '<div class="odpovidej-card" style="margin-top:24px;">';
        echo '<h3>' . esc_html(Odpovidej_I18n::t('Podkladové zdroje')) . '</h3>';
        $used = (int) ($resources['used'] ?? 0);
        $max = (int) ($resources['max'] ?? 0);
        $percent = $max > 0 ? min(100, (int) round($used / $max * 100)) : 0;
        echo '<p>' . esc_html((string) $used) . ' ' . esc_html(Odpovidej_I18n::t('z')) . ' ' . esc_html((string) $max) . ' ' . esc_html(Odpovidej_I18n::t('použito')) . ' (' . esc_html((string) ($resources['webpage'] ?? 0)) . ' ' . esc_html(Odpovidej_I18n::t('webových stránek')) . ', ' . esc_html((string) ($resources['text'] ?? 0)) . ' ' . esc_html(Odpovidej_I18n::t('textových podkladů')) . ').</p>';
        echo '<div class="odpovidej-pw-bar-track" style="display:block;max-width:100%;"><div class="odpovidej-pw-bar" style="width:' . esc_attr((string) $percent) . '%;background-color:#724ae8;"></div></div>';
        if ($used >= $max && $max > 0) {
            echo '<p class="description">' . esc_html(Odpovidej_I18n::t('Dosáhli jste limitu tarifu')) . ' ' . esc_html((string) ($plan['name'] ?? '')) . '. <a href="' . esc_url($this->get_admin_page_url([], 'odpovidej-billing')) . '">' . esc_html(Odpovidej_I18n::t('Aktivovat placený tarif')) . '</a> ' . esc_html(Odpovidej_I18n::t('pro víc prostoru.')) . '</p>';
        }
        echo '</div>';

        $this->render_live_widget_preview();

        echo '</div>';
    }

    private function render_report_stat_card(string $icon, string $title, string $value, string $caption): void
    {
        echo '<div class="odpovidej-report-card">';
        echo '<div class="odpovidej-report-card-header"><span class="dashicons ' . esc_attr($icon) . '"></span> ' . esc_html($title) . '</div>';
        echo '<div class="odpovidej-report-card-body">';
        echo '<div class="odpovidej-report-stat-value">' . esc_html($value) . '</div>';
        echo '<div class="odpovidej-report-stat-caption">' . esc_html($caption) . '</div>';
        echo '</div></div>';
    }

    /**
     * Message-volume chart with a period picker (month/quarter/year/od
     * začátku) - the initial "month" data is rendered straight from
     * get_overview's sibling call above, switching periods afterwards
     * re-fetches via the odpovidej_report_timeline AJAX action so the
     * page load itself only ever needs one extra request.
     */
    private function render_report_timeline_card(?array $timeline): void
    {
        $points = $timeline['points'] ?? [];
        $total = $timeline['totalInPeriod'] ?? 0;
        $today_count = $timeline['todayCount'] ?? 0;

        $periods = [
            'month' => Odpovidej_I18n::t('Za poslední měsíc'),
            'quarter' => Odpovidej_I18n::t('Za poslední 3 měsíce'),
            'year' => Odpovidej_I18n::t('Za poslední rok'),
            'all' => Odpovidej_I18n::t('Od začátku'),
        ];
        // Full pre-composed chart titles per period, passed as a data
        // attribute rather than built client-side (admin.js) - "Zprávy
        // za X" only composes grammatically in Czech, English needs its
        // own full sentence per period.
        $period_titles = [
            'month' => Odpovidej_I18n::t('Zprávy za poslední měsíc'),
            'quarter' => Odpovidej_I18n::t('Zprávy za poslední 3 měsíce'),
            'year' => Odpovidej_I18n::t('Zprávy za poslední rok'),
            'all' => Odpovidej_I18n::t('Zprávy od začátku'),
        ];

        echo '<div class="odpovidej-report-card" style="margin-top:24px;">';
        echo '<div class="odpovidej-report-card-body">';

        echo '<div class="odpovidej-report-chart-toolbar">';
        echo '<h2 class="odpovidej-report-chart-title" id="odpovidej-report-chart-title">' . esc_html(Odpovidej_I18n::t('Zprávy za poslední měsíc')) . '</h2>';
        echo '<div class="odpovidej-report-chart-pills">';
        echo '<span class="odpovidej-report-pill" id="odpovidej-report-total-pill">' . esc_html((string) $total) . ' ' . esc_html(Odpovidej_I18n::t('zpráv celkem')) . '</span>';
        echo '<span class="odpovidej-report-pill odpovidej-report-pill--muted" id="odpovidej-report-today-pill">' . esc_html((string) $today_count) . ' ' . esc_html(Odpovidej_I18n::t('dnes')) . '</span>';
        echo '</div>';
        echo '</div>';

        echo '<div class="odpovidej-report-chart-tabs">';
        foreach ($periods as $key => $label) {
            $active = $key === 'month' ? ' is-active' : '';
            echo '<button type="button" class="odpovidej-report-chart-tab' . esc_attr($active) . '" data-period="' . esc_attr($key) . '" data-label="' . esc_attr($label) . '" data-title="' . esc_attr($period_titles[$key] ?? $label) . '">' . esc_html($label) . '</button>';
        }
        echo '</div>';

        echo '<div id="odpovidej-report-chart" class="odpovidej-report-chart" data-points="' . esc_attr(wp_json_encode($points)) . '"></div>';

        echo '</div></div>';
    }

    private function render_report_recent_conversations(array $conversations): void
    {
        echo '<div class="odpovidej-report-card" style="margin-top:24px;">';
        echo '<div class="odpovidej-report-card-header"><span class="dashicons dashicons-format-chat"></span> ' . esc_html(Odpovidej_I18n::t('Nejnovější konverzace')) . '</div>';
        echo '<div class="odpovidej-report-card-body" style="padding:0;">';

        if ($conversations === []) {
            echo '<p class="description" style="padding:20px;">' . esc_html(Odpovidej_I18n::t('Zatím žádné konverzace.')) . '</p>';
        } else {
            echo '<div class="odpovidej-report-conversation-list">';
            foreach ($conversations as $conversation) {
                $id = (int) ($conversation['id'] ?? 0);
                $date = $this->format_conversation_date((string) ($conversation['createdDate'] ?? ''));
                $preview = (string) ($conversation['preview'] ?? '');
                $is_completed = !empty($conversation['isCompleted']);
                $detail_url = $this->get_admin_page_url(['conversation' => $id], 'odpovidej-inbox');
                echo '<div class="odpovidej-report-conversation-row">';
                echo '<a href="' . esc_url($detail_url) . '" class="odpovidej-report-conversation-title">' . esc_html($preview !== '' ? $preview : (Odpovidej_I18n::t('Konverzace') . ' #' . $id)) . '</a>';
                echo '<span class="odpovidej-report-conversation-date">' . esc_html($date) . '</span>';
                echo $is_completed
                    ? '<span class="odpovidej-report-badge odpovidej-report-badge--completed">&#10003; ' . esc_html(Odpovidej_I18n::t('Vyřešeno')) . '</span>'
                    : '<span class="odpovidej-report-badge odpovidej-report-badge--open">&#9679; ' . esc_html(Odpovidej_I18n::t('Otevřené')) . '</span>';
                echo '</div>';
            }
            echo '</div>';
            echo '<p style="text-align:center;padding:16px;margin:0;"><a href="' . esc_url($this->get_admin_page_url([], 'odpovidej-inbox')) . '">' . esc_html(Odpovidej_I18n::t('Zobrazit všechny konverzace')) . '</a></p>';
        }

        echo '</div></div>';
    }

    public function render_billing_page(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html(Odpovidej_I18n::t('Nemáte oprávnění pro přístup na tuto stránku.')));
        }

        $options = Odpovidej_Options::get_all();
        $is_connected = $options['auth_token'] !== '' && $options['api_key'] !== '';
        $checkout_plan_id = isset($_GET['plan']) ? (int) $_GET['plan'] : 0;

        echo '<div class="wrap odpovidej-wrap">';
        $this->render_admin_inline_assets();
        echo '<div class="odpovidej-header">';
        echo '<span class="dashicons dashicons-money-alt"></span>';
        echo '<div><h1>' . esc_html(Odpovidej_I18n::t('Fakturace')) . '</h1>';
        echo '</div></div>';

        $notice = Odpovidej_Options::pull_notice();
        if ($notice) {
            $class = $notice['type'] === 'error' ? 'notice notice-error' : 'notice notice-success';
            echo '<div class="' . esc_attr($class) . '"><p>' . esc_html($notice['message']) . '</p></div>';
        }
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only status flags from Stripe's redirect back; the session is verified by the backend against this account.
        $billing_status = sanitize_text_field(wp_unslash((string) ($_GET['odpovidej_billing'] ?? '')));
        $session_id = sanitize_text_field(wp_unslash((string) ($_GET['session_id'] ?? '')));
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        if ($billing_status === 'success' && $is_connected) {
            // Back from Stripe Checkout: activate right away (the backend's
            // webhook does the same in the background, so a miss here is fine).
            $sync = $session_id !== '' ? $this->api_client->billing_sync($options['auth_token'], $session_id) : ['ok' => false];
            if ($sync['ok'] && !empty($sync['data']['activated'])) {
                $settings_response = $this->api_client->get_settings($options['auth_token']);
                if ($settings_response['ok'] && is_array($settings_response['data'])) {
                    $this->persist_remote_state($settings_response['data']);
                }
                echo '<div class="notice notice-success"><p>' . esc_html(Odpovidej_I18n::t('Platba proběhla, tarif byl aktivován.')) . '</p></div>';
            } else {
                echo '<div class="notice notice-info"><p>' . esc_html(Odpovidej_I18n::t('Platba se zpracovává, tarif se aktivuje během chvíle. Obnovte prosím stránku.')) . '</p></div>';
            }
        } elseif ($billing_status === 'cancelled') {
            echo '<div class="notice notice-warning"><p>' . esc_html(Odpovidej_I18n::t('Platba nebyla dokončena. Můžete to kdykoliv zkusit znovu.')) . '</p></div>';
        } elseif ($billing_status === 'error') {
            echo '<div class="notice notice-error"><p>' . esc_html(Odpovidej_I18n::t('Platbu se nepodařilo dokončit.')) . '</p></div>';
        }

        if (!$is_connected) {
            echo '<div class="odpovidej-card"><p>' . esc_html(Odpovidej_I18n::t('Plugin zatím není připojený k účtu Odpovidej.cz.')) . '</p></div>';
            echo '</div>';
            return;
        }

        // Fetched live from the backend every time (name, price, limits) so
        // this page can never drift out of sync with what's actually
        // configured in the app/Stripe - no plan data is duplicated here.
        $plans_response = $this->api_client->get_plans($options['auth_token']);
        if (!$plans_response['ok'] || !is_array($plans_response['data'])) {
            echo '<div class="odpovidej-card"><p>' . esc_html($plans_response['error'] ?: Odpovidej_I18n::t('Tarify se nepodařilo načíst.')) . '</p></div>';
            echo '</div>';
            return;
        }
        $plans_by_id = [];
        foreach ($plans_response['data']['plans'] ?? [] as $plan) {
            $plans_by_id[(int) $plan['id']] = $plan;
        }

        if ($checkout_plan_id > 0 && isset($plans_by_id[$checkout_plan_id]) && $checkout_plan_id !== self::FREE_PLAN_ID) {
            $this->render_change_plan_box($options['auth_token'], $checkout_plan_id);
            echo '</div>';
            return;
        }

        $overview_response = $this->api_client->get_overview($options['auth_token']);
        $current_plan_id = self::FREE_PLAN_ID;
        $manageable = false;
        $usage = null;
        if ($overview_response['ok'] && is_array($overview_response['data'])) {
            $current_plan_id = (int) ($overview_response['data']['plan']['id'] ?? self::FREE_PLAN_ID);
            $manageable = !empty($overview_response['data']['billing']['manageable']);
            $usage = is_array($overview_response['data']['billing']['usage'] ?? null) ? $overview_response['data']['billing']['usage'] : null;
            $this->cache_plan_snapshot($overview_response['data']);
        }

        $labels = $plans_response['data']['labels'] ?? [];

        echo '<div class="odpovidej-plan-grid">';
        foreach ($plans_by_id as $plan_id => $plan) {
            $this->render_plan_card($plan_id, $plan, $current_plan_id, $labels, $manageable, $usage);
        }
        echo '</div>';
        echo '<p class="description"><span class="dashicons dashicons-lock"></span> ' . esc_html(Odpovidej_I18n::t('Budete přesměrováni na zabezpečenou platební bránu. Poskytovatelem služby je Apps24 s.r.o.')) . '</p>';

        $this->render_live_widget_preview();

        echo '</div>';
    }

    private function render_plan_card(int $plan_id, array $plan, int $current_plan_id, array $labels, bool $manageable, ?array $usage = null): void
    {
        $is_active = $plan_id === $current_plan_id;
        $icon_map = [
            'check' => 'yes-alt',
            'cross' => 'no-alt',
            'info' => 'info-outline',
        ];

        echo '<div class="odpovidej-plan-card' . ($is_active ? ' is-active' : '') . '">';
        echo '<h3>' . esc_html((string) $plan['name']) . '</h3>';
        echo '<div class="odpovidej-plan-price">' . esc_html((string) ($plan['priceAmount'] ?? ''));
        if (!empty($plan['priceUnit'])) {
            echo ' <span class="odpovidej-plan-price-unit">' . esc_html((string) $plan['priceUnit']) . '</span>';
        }
        echo '</div>';
        if (!empty($plan['tagline'])) {
            echo '<p class="description odpovidej-plan-tagline">' . esc_html((string) $plan['tagline']) . '</p>';
        }

        echo '<ul class="odpovidej-plan-features">';
        foreach ($plan['features'] as $feature) {
            $icon_type = (string) ($feature['icon'] ?? 'check');
            $icon = $icon_map[$icon_type] ?? 'yes-alt';
            echo '<li class="odpovidej-plan-feature odpovidej-plan-feature--' . esc_attr($icon_type) . '">';
            echo '<span class="dashicons dashicons-' . esc_attr($icon) . '"></span>';
            if (!empty($feature['title'])) {
                echo '<span class="odpovidej-plan-feature-label" title="' . esc_attr((string) $feature['title']) . '">' . esc_html((string) $feature['label']) . '</span>';
            } else {
                echo '<span class="odpovidej-plan-feature-label">' . esc_html((string) $feature['label']) . '</span>';
            }
            if (!empty($feature['value'])) {
                echo '<strong>' . esc_html((string) $feature['value']) . '</strong>';
            }
            echo '</li>';
        }
        echo '</ul>';

        echo '<div class="odpovidej-plan-cta">';
        if ($is_active) {
            echo '<span class="button odpovidej-plan-active-button"><span class="dashicons dashicons-yes"></span> ' . esc_html((string) ($labels['active'] ?? Odpovidej_I18n::t('Aktivní'))) . '</span>';
            if ($plan_id !== self::FREE_PLAN_ID && $usage) {
                echo '<p class="description">' . esc_html(Odpovidej_I18n::t('V aktuálním období: :used: / :limit: konverzací', [
                    ':used:' => (string) (int) ($usage['used'] ?? 0),
                    ':limit:' => (string) (int) ($usage['limit'] ?? 0),
                ])) . '</p>';
            }
            if ($plan_id !== self::FREE_PLAN_ID && $manageable) {
                echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
                wp_nonce_field('odpovidej_billing_portal');
                echo '<input type="hidden" name="action" value="odpovidej_billing_portal" />';
                submit_button(Odpovidej_I18n::t('Spravovat předplatné'), 'secondary small', 'submit', false);
                echo '</form>';
            }
        } elseif ($plan_id === self::FREE_PLAN_ID) {
            echo '<button class="button odpovidej-plan-select-button" type="button" disabled>' . esc_html((string) ($labels['includedInOthers'] ?? Odpovidej_I18n::t('Zahrnuto v ostatních'))) . '</button>';
        } else {
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
            wp_nonce_field('odpovidej_select_plan');
            echo '<input type="hidden" name="action" value="odpovidej_select_plan" />';
            echo '<input type="hidden" name="plan_id" value="' . esc_attr((string) $plan_id) . '" />';
            echo '<button type="submit" class="button button-primary odpovidej-plan-select-button">' . esc_html((string) ($labels['choose'] ?? Odpovidej_I18n::t('Vybrat plán'))) . '</button>';
            echo '</form>';
        }
        echo '</div>';

        echo '</div>';
    }

    /**
     * A small "Odpovidej.cz" box on WordPress's own main Dashboard
     * screen - only registered once the account is connected and past
     * onboarding, so it never shows an empty/broken widget mid-setup.
     */
    public function register_dashboard_widget(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $options = Odpovidej_Options::get_all();
        $is_connected = $options['auth_token'] !== '' && $options['api_key'] !== '';
        if (!$is_connected || !$options['setup_completed']) {
            return;
        }

        wp_add_dashboard_widget(
            'odpovidej_dashboard_widget',
            Odpovidej_I18n::t('AI chatbot (:brand:)', [':brand:' => Odpovidej_I18n::app_name()]),
            [$this, 'render_dashboard_widget']
        );
    }

    /**
     * The chart reuses the exact same renderReportChart()/initReportChart()
     * JS as the Report page, so the Dashboard screen needs the full
     * admin.js bundle (and its localized config) too, not just the CSS.
     * Every other init*() function in there checks for its own elements
     * first and no-ops when they're absent, so loading the whole bundle
     * here doesn't do anything on a screen that has none of them.
     */
    /**
     * The plan-usage banner (render_plan_usage_banner()) shows on every
     * wp-admin screen via in_admin_header, most of which never enqueue the
     * plugin's own admin.css - registered as its own dedicated style
     * handle (no external file, just an anchor for wp_add_inline_style())
     * rather than echoing a raw <style> tag in the page body.
     */
    public function enqueue_plan_usage_banner_style(): void
    {
        wp_register_style('odpovidej-plan-usage-banner', false, [], ODPOVIDEJ_PLUGIN_VERSION);
        wp_enqueue_style('odpovidej-plan-usage-banner');
        wp_add_inline_style('odpovidej-plan-usage-banner', '
            .odpovidej-plan-usage-banner { display:flex; align-items:center; justify-content:space-between; gap:16px; flex-wrap:wrap; background:#e5f4fb; border:1px solid #c3e2f0; border-radius:8px; padding:12px 18px; margin:16px 20px 0 2px; color:#1d2327; }
            .odpovidej-plan-usage-banner-brand { display:flex; align-items:center; gap:14px; }
            .odpovidej-plan-usage-banner-icon { display:flex; align-items:center; justify-content:center; width:36px; height:36px; flex:0 0 auto; border-radius:8px; background:#fff; box-shadow:0 0 0 1px #c3e2f0; }
            .odpovidej-plan-usage-banner-icon img { width:26px; height:26px; display:block; }
            .odpovidej-plan-usage-banner-label { font-weight:700; color:#4c2d99; display:block; font-size:0.75rem; text-transform:uppercase; letter-spacing:.04em; }
            .odpovidej-plan-usage-banner-text { line-height:1.5; }
        ');
    }

    public function enqueue_dashboard_widget_style(string $hook_suffix): void
    {
        if ($hook_suffix !== 'index.php') {
            return;
        }

        $this->render_admin_inline_assets();
    }

    /**
     * Caches the plan/usage numbers locally whenever a page happens to
     * fetch get_overview() anyway (Report, Nastavení, Fakturace, the
     * Dashboard widget) - not fetched fresh from render_plan_usage_banner()
     * itself, since that runs on literally every wp-admin page and a live
     * API call there would mean one extra outbound request per admin page
     * view, site-wide, for every logged-in admin.
     */
    private function cache_plan_snapshot(array $overview_data): void
    {
        $plan = $overview_data['plan'] ?? [];
        Odpovidej_Options::update([
            'cached_plan_id' => (int) ($plan['id'] ?? self::FREE_PLAN_ID),
            'cached_plan_name' => (string) ($plan['name'] ?? ''),
            'cached_chat_limit' => isset($plan['chatLimitPerMonth']) && $plan['chatLimitPerMonth'] !== null ? (int) $plan['chatLimitPerMonth'] : -1,
            'cached_chat_used' => (int) ($overview_data['conversationsThisMonth'] ?? 0),
        ]);
    }

    /**
     * The connected account's real, current resource limits - source URLs
     * (webpages) and text sources separately, e.g. 500 + 10 on Free,
     * 500 + 50 on Standard, 1000 + 200 on Pro, unlimited on Custom - always
     * fetched live from the account's own plan rather than assumed in
     * plugin code, per the WordPress.org guideline against a plugin
     * restricting its own functionality independently of the account's
     * actual entitlement. The FALLBACK_* constants are used only if this
     * API call itself fails (e.g. network error).
     *
     * @return array{url: int, text: int} PHP_INT_MAX means unlimited.
     */
    private function fetch_account_resource_limits(string $auth_token): array
    {
        $response = $this->api_client->get_overview($auth_token);
        if (!$response['ok'] || !is_array($response['data'])) {
            return $this->fallback_plan_limits();
        }

        return $this->extract_plan_limits($response['data']);
    }

    /**
     * @return array{url: int, text: int}
     */
    private function fallback_plan_limits(): array
    {
        return ['url' => self::FALLBACK_URL_LIMIT, 'text' => self::FALLBACK_TEXT_LIMIT];
    }

    /**
     * Reads the per-type limits from an /overview (or checkout) payload.
     * Older backends only send 'sourceLimit' (one limit for both types).
     *
     * @return array{url: int, text: int}
     */
    private function extract_plan_limits(array $data): array
    {
        $plan = is_array($data['plan'] ?? null) ? $data['plan'] : [];
        $limits = $this->fallback_plan_limits();
        foreach (['url' => 'urlLimit', 'text' => 'textLimit'] as $type => $key) {
            if (array_key_exists($key, $plan)) {
                $value = $plan[$key];
            } elseif (array_key_exists('sourceLimit', $plan)) {
                $value = $plan['sourceLimit'];
            } else {
                continue;
            }
            $limits[$type] = $value === null ? PHP_INT_MAX : (int) $value;
        }

        return $limits;
    }

    /** -1 = unlimited, so PHP_INT_MAX never leaks into HTML/JS. */
    private function limit_for_js(int $limit): int
    {
        return $limit === PHP_INT_MAX ? -1 : $limit;
    }

    private function format_limits_breakdown(array $plan_limits): string
    {
        $unlimited = Odpovidej_I18n::t('neomezeně');
        return ' ' . Odpovidej_I18n::t('(:urls: webových stránek + :texts: textových podkladů)', [
            ':urls:' => $plan_limits['url'] === PHP_INT_MAX ? $unlimited : (string) $plan_limits['url'],
            ':texts:' => $plan_limits['text'] === PHP_INT_MAX ? $unlimited : (string) $plan_limits['text'],
        ]);
    }

    /**
     * A persistent "tarif FREE, využito X/Y" banner at the top of every
     * wp-admin screen (in_admin_header fires there regardless of which
     * page it is) - mirrors the same usage notice shown in the app itself.
     * Silently no-ops until the cache has been populated at least once
     * (see cache_plan_snapshot()) and hides the upgrade button once
     * already on the top plan.
     */
    public function render_plan_usage_banner(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $options = Odpovidej_Options::get_all();
        $is_connected = $options['auth_token'] !== '' && $options['api_key'] !== '';
        if (!$is_connected || !$options['setup_completed'] || $options['cached_plan_name'] === '') {
            return;
        }

        $limit = (int) $options['cached_chat_limit'];
        $used = (int) $options['cached_chat_used'];
        $usage_text = $limit >= 0
            ? esc_html((string) $used) . ' / ' . esc_html((string) $limit)
            : esc_html((string) $used) . ' ' . esc_html(Odpovidej_I18n::t('(bez limitu)'));

        // CSS is enqueued separately via enqueue_plan_usage_banner_style()
        // (admin_enqueue_scripts), not echoed here.
        echo '<div class="odpovidej-plan-usage-banner">';
        echo '<div class="odpovidej-plan-usage-banner-brand">';
        echo '<span class="odpovidej-plan-usage-banner-icon"><img src="' . esc_url(ODPOVIDEJ_PLUGIN_URL . 'assets/images/logo-icon.webp') . '" alt="" /></span>';
        echo '<div><span class="odpovidej-plan-usage-banner-label">' . esc_html(Odpovidej_I18n::app_name()) . '</span>';
        $plan_markup = '<strong>' . esc_html(strtoupper($options['cached_plan_name'])) . '</strong>';
        $usage_markup = '<strong>' . $usage_text . '</strong>';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $plan_markup/$usage_markup are pre-escaped above; the template itself only adds safe static <strong>/<br /> markup.
        echo '<div class="odpovidej-plan-usage-banner-text">' . Odpovidej_I18n::t('V současné době využíváte tarif :plan:.<br />Využito chatů :usage:', [':plan:' => $plan_markup, ':usage:' => $usage_markup]) . '</div>';
        echo '</div></div>';
        if ((int) $options['cached_plan_id'] !== self::PRO_PLAN_ID) {
            echo '<a class="button button-primary" href="' . esc_url($this->get_admin_page_url([], 'odpovidej-billing')) . '">' . esc_html(Odpovidej_I18n::t('Chci lepší tarif')) . '</a>';
        }
        echo '</div>';
    }

    public function render_dashboard_widget(): void
    {
        $options = Odpovidej_Options::get_all();
        $response = $this->api_client->get_overview($options['auth_token']);
        if (!$response['ok'] || !is_array($response['data'])) {
            echo '<p>' . esc_html($response['error'] ?: Odpovidej_I18n::t('Report se nepodařilo načíst.')) . '</p>';
            return;
        }

        $data = $response['data'];
        $unread = (int) $options['unread_conversations_count'];
        $this->cache_plan_snapshot($data);

        echo '<div class="odpovidej-dashboard-widget">';

        if ($unread > 0) {
            $unread_label = Odpovidej_I18n::is_cs()
                ? _n('nová konverzace', 'nových konverzací', $unread, 'odpovidej')
                : ($unread === 1 ? 'new conversation' : 'new conversations');
            echo '<p class="odpovidej-dashboard-widget-unread">' . esc_html((string) $unread) . ' ' . esc_html($unread_label) . ' ' . esc_html(Odpovidej_I18n::t('k přečtení v Inboxu.')) . '</p>';
        }

        echo '<ul class="odpovidej-dashboard-widget-stats">';
        echo '<li><strong>' . esc_html((string) ($data['messagesTotal'] ?? 0)) . '</strong> ' . esc_html(Odpovidej_I18n::t('zpráv celkem')) . '</li>';
        echo '<li><strong>' . esc_html((string) ($data['conversationsTotal'] ?? 0)) . '</strong> ' . esc_html(Odpovidej_I18n::t('konverzací celkem')) . '</li>';
        echo '<li><strong>' . esc_html((string) ($data['conversationsThisMonth'] ?? 0)) . '</strong> ' . esc_html(Odpovidej_I18n::t('konverzací tento měsíc')) . '</li>';
        echo '</ul>';

        $timeline_response = $this->api_client->get_messages_timeline($options['auth_token'], 'month');
        if ($timeline_response['ok'] && is_array($timeline_response['data'])) {
            $timeline = $timeline_response['data'];
            echo '<div class="odpovidej-dashboard-widget-chart">';
            echo '<p class="odpovidej-dashboard-widget-chart-title">' . esc_html(Odpovidej_I18n::t('Zprávy za poslední měsíc')) . ' <span class="odpovidej-report-pill">' . esc_html((string) ($timeline['totalInPeriod'] ?? 0)) . ' ' . esc_html(Odpovidej_I18n::t('celkem')) . '</span></p>';
            echo '<div id="odpovidej-report-chart" class="odpovidej-report-chart" data-points="' . esc_attr(wp_json_encode($timeline['points'] ?? [])) . '"></div>';
            echo '</div>';
        }

        $inbox_response = $this->api_client->get_inbox($options['auth_token'], 5);
        $recent_conversations = ($inbox_response['ok'] && is_array($inbox_response['data'])) ? ($inbox_response['data']['conversations'] ?? []) : [];
        if ($recent_conversations !== []) {
            echo '<ul class="odpovidej-dashboard-widget-conversations">';
            foreach ($recent_conversations as $conversation) {
                $id = (int) ($conversation['id'] ?? 0);
                $preview = (string) ($conversation['preview'] ?? '');
                $is_completed = !empty($conversation['isCompleted']);
                $detail_url = $this->get_admin_page_url(['conversation' => $id], 'odpovidej-inbox');
                echo '<li>';
                echo '<a href="' . esc_url($detail_url) . '">' . esc_html($preview !== '' ? $preview : (Odpovidej_I18n::t('Konverzace') . ' #' . $id)) . '</a> ';
                echo $is_completed
                    ? '<span class="odpovidej-report-badge odpovidej-report-badge--completed">' . esc_html(Odpovidej_I18n::t('Vyřešeno')) . '</span>'
                    : '<span class="odpovidej-report-badge odpovidej-report-badge--open">' . esc_html(Odpovidej_I18n::t('Otevřené')) . '</span>';
                echo '</li>';
            }
            echo '</ul>';
        }

        echo '<p class="odpovidej-dashboard-widget-links">';
        echo '<a href="' . esc_url($this->get_admin_page_url([])) . '" class="button button-primary">' . esc_html(Odpovidej_I18n::t('Zobrazit report')) . '</a> ';
        echo '<a href="' . esc_url($this->get_admin_page_url([], 'odpovidej-inbox')) . '" class="button">' . esc_html(Odpovidej_I18n::t('Otevřít Inbox')) . '</a>';
        echo '</p>';

        echo '</div>';
    }

    public function render_page(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html(Odpovidej_I18n::t('Nemáte oprávnění pro přístup na tuto stránku.')));
        }

        $options = Odpovidej_Options::get_all();
        $is_connected = $options['auth_token'] !== '' && $options['api_key'] !== '';

        // Once connected and onboarded, "Odpovidej.cz" (the top-level menu
        // entry) becomes an alias for the overview/stats page rather than
        // its own screen - the account-management bits that used to live
        // here moved into Nastavení.
        if ($is_connected && $options['setup_completed']) {
            $this->render_overview_page();
            return;
        }

        $site_url = home_url('/');
        $detected_urls = $this->sitemap_discovery->discover($site_url);
        $notice = Odpovidej_Options::pull_notice();

        // The real, current per-type resource limit for the connected
        // account (Free/Standard/Pro's sourceLimit) - fetched live rather
        // than assumed, so the "N of these will be used" hint on step 3
        // never claims a plan-specific cap that doesn't match the actual
        // account (see also handle_setup_continue()).
        $resource_limit = self::FALLBACK_URL_LIMIT;
        if ($is_connected) {
            $resource_limit = $this->fetch_account_resource_limits($options['auth_token'])['url'];
        }

        echo '<div class="wrap odpovidej-wrap">';
        $this->render_admin_inline_assets($resource_limit);
        echo '<div class="odpovidej-header">';
        echo '<span class="dashicons dashicons-format-chat"></span>';
        echo '<div><h1>' . esc_html(Odpovidej_I18n::t('Odpovidej.cz Chatbot')) . '</h1>';
        echo '</div></div>';

        if ($notice) {
            $class = $notice['type'] === 'error' ? 'notice notice-error' : 'notice notice-success';
            echo '<div class="' . esc_attr($class) . '"><p>' . esc_html($notice['message']) . '</p></div>';
        }

        if (!$is_connected) {
            $this->render_connection_screen($site_url);
        } else {
            $this->render_setup_screen($options, $detected_urls, $resource_limit);
        }

        echo '</div>';
    }

    public function handle_register(): void
    {
        $this->guard_post('odpovidej_register');

        $password = (string) ($_POST['password'] ?? '');
        $password_confirm = (string) ($_POST['password_confirm'] ?? '');
        if ($password === '' || $password !== $password_confirm) {
            Odpovidej_Options::set_notice('error', Odpovidej_I18n::t('Hesla se neshodují.'));
            $this->redirect_back();
        }

        // Name isn't asked in the form - the person filling this in is
        // already a logged-in WP admin, so pull it from their WP profile
        // instead of making them retype it.
        [$first_name, $last_name] = $this->get_current_wp_user_name();

        $payload = [
            'firstName' => $first_name,
            'lastName' => $last_name,
            'email' => sanitize_email((string) ($_POST['email'] ?? '')),
            'password' => $password,
            'gdprAgree' => !empty($_POST['gdpr_agree']),
            'domain' => wp_parse_url(home_url('/'), PHP_URL_HOST),
            'siteUrl' => home_url('/'),
            // Which brand/locale to file the new account under - the
            // WordPress site's own language decides (Odpovidej_I18n).
            'lang' => Odpovidej_I18n::lang_code(),
        ];

        $response = $this->api_client->register($payload);
        $this->handle_auth_response($response, Odpovidej_I18n::t('Registrace byla dokončena.'));
    }

    public function handle_login(): void
    {
        $this->guard_post('odpovidej_login');

        $payload = [
            'email' => sanitize_email((string) ($_POST['email'] ?? '')),
            'password' => (string) ($_POST['password'] ?? ''),
        ];

        $response = $this->api_client->login($payload);
        if (!$response['ok'] || !is_array($response['data'])) {
            Odpovidej_Options::set_notice('error', $response['error'] ?: Odpovidej_I18n::t('Napojení na Odpovidej.cz selhalo.'));
            $this->redirect_back();
        }

        $this->persist_remote_state($response['data']);

        // Logging into an existing account is different from registering a
        // brand-new one - whatever Vzhled/Chování it already has (even if
        // that's just the account's defaults) is theirs already, so those
        // two onboarding steps are skipped entirely. Only "Podkladové
        // zdroje" can still be genuinely missing for this specific site, so
        // that's the only thing onboarding may still ask for. The widget
        // itself shows on the public site right away either way, per the
        // plugin's own default display_mode ("Na celém webu mimo
        // administrace") - nothing extra to flip on here.
        Odpovidej_Options::update([
            'settings_basic_completed' => true,
            'settings_appearance_completed' => true,
            'settings_instructions_completed' => true,
        ]);

        $this->api_client->track_event(Odpovidej_Options::get('auth_token', ''), 'account_logged_in', ['domain' => wp_parse_url(home_url('/'), PHP_URL_HOST)]);
        Odpovidej_Options::set_notice('success', Odpovidej_I18n::t('Přihlášení proběhlo úspěšně.'));
        $this->redirect_back();
    }

    /**
     * Onboarding step 1 "Vzhled" - saves the company name (setup-basic,
     * same call the old single-step onboarding used) together with the
     * appearance fields (same payload handle_settings_appearance sends),
     * so by the time this redirects back, render_setup_screen() naturally
     * shows step 2 (settings_appearance_completed is now true, behavior
     * still isn't).
     */
    public function handle_onboarding_appearance(): void
    {
        $this->guard_post('odpovidej_onboarding_appearance');

        $auth_token = Odpovidej_Options::get('auth_token', '');

        $basic_payload = [
            'companyName' => sanitize_text_field((string) ($_POST['company_name'] ?? '')),
            // Not user-editable - the domain is always this WordPress site,
            // same as at registration time, so the field isn't shown in the UI.
            'domain' => wp_parse_url(home_url('/'), PHP_URL_HOST),
            'siteUrl' => home_url('/'),
        ];
        $basic_response = $this->api_client->setup_basic($auth_token, $basic_payload);
        if (!$basic_response['ok']) {
            Odpovidej_Options::set_notice('error', $basic_response['error'] ?: Odpovidej_I18n::t('Základní nastavení se nepodařilo uložit.'));
            $this->redirect_back();
        }

        $appearance_payload = [
            'customName' => sanitize_text_field((string) ($_POST['custom_name'] ?? '')),
            'customGreeting' => sanitize_textarea_field((string) ($_POST['custom_greeting'] ?? '')),
            'bubbleText' => sanitize_text_field((string) ($_POST['bubble_text'] ?? '')),
            'showBubble' => !empty($_POST['show_bubble']),
            'color' => sanitize_text_field((string) ($_POST['color'] ?? '')),
        ];
        $chat_icon = (string) ($_POST['chat_icon'] ?? '');
        if (ctype_digit($chat_icon)) {
            $appearance_payload['chatIcon'] = $chat_icon;
        }
        $appearance_response = $this->api_client->update_settings($auth_token, $appearance_payload);
        if (!$appearance_response['ok']) {
            Odpovidej_Options::set_notice('error', $appearance_response['error'] ?: Odpovidej_I18n::t('Vzhled se nepodařilo uložit.'));
            $this->redirect_back();
        }

        Odpovidej_Options::update([
            'settings_basic_completed' => true,
            'settings_appearance_completed' => true,
        ]);
        $this->api_client->track_event($auth_token, 'onboarding_appearance_saved');
        $this->sync_settings(Odpovidej_I18n::t('Vzhled uložen. Teď nastavte, jak má chatbot komunikovat.'));
    }

    /**
     * Onboarding step 2 "Chování chatbota" - same "Spustit průvodce" /
     * "Upravit prompt (pokročilé)" as Nastavení (see
     * render_onboarding_step_behavior()); this only handles the
     * "Přeskočit prozatím" link, which just marks the step visited
     * without touching the (already-sensible default) instructions text.
     */
    public function handle_onboarding_skip_behavior(): void
    {
        $this->guard_post('odpovidej_onboarding_skip_behavior');

        Odpovidej_Options::update(['settings_instructions_completed' => true]);
        $this->api_client->track_event(Odpovidej_Options::get('auth_token', ''), 'onboarding_behavior_skipped');
        $this->redirect_back();
    }

    /**
     * Onboarding step 3 "Podkladové zdroje" - the final step. Once
     * resources exist, isPluginSetupCompleted() on the backend flips true
     * (settingsBasicCompleted && resources.count > 0, both already
     * satisfied by step 1 and this one) and sync_settings() below picks
     * that up locally, so the very next page load shows Report instead of
     * onboarding - the celebratory message doubles as the "you're done"
     * indicator since Report displays notices too.
     */
    public function handle_setup_continue(): void
    {
        $this->guard_post('odpovidej_setup_continue');

        $auth_token = Odpovidej_Options::get('auth_token', '');

        $selected_urls = isset($_POST['resource_urls']) && is_array($_POST['resource_urls']) ? array_map('esc_url_raw', wp_unslash($_POST['resource_urls'])) : [];
        $text_resources = $this->explode_lines((string) ($_POST['text_resources'] ?? ''));
        $selected_urls = array_values(array_unique(array_filter($selected_urls)));
        $text_resources = array_values(array_unique(array_filter($text_resources)));

        // Cap to the account's real, current per-type resource limit
        // (fetched live, never a hardcoded plan assumption - see
        // fetch_account_resource_limits()) rather than blocking setup. The
        // UI already flagged anything past this limit as "won't be used"
        // and offered a way to remove it or upgrade instead.
        $plan_limits = $this->fetch_account_resource_limits($auth_token);
        $resource_limit = $plan_limits['url'];
        $over_limit = count($selected_urls) > $plan_limits['url'] || count($text_resources) > $plan_limits['text'];
        $selected_urls = array_slice($selected_urls, 0, $plan_limits['url']);
        $text_resources = array_slice($text_resources, 0, $plan_limits['text']);

        $resources_response = $this->api_client->setup_resources($auth_token, [
            'resourceUrls' => $selected_urls,
            'textResources' => $text_resources,
        ]);
        if (!$resources_response['ok']) {
            Odpovidej_Options::set_notice('error', $resources_response['error'] ?: Odpovidej_I18n::t('Podkladové zdroje se nepodařilo uložit.'));
            $this->redirect_back();
        }

        $message = $over_limit
            ? '🎉 ' . Odpovidej_I18n::t('Hotovo, chatbot je aktivní! Použito bylo prvních :limit: zdrojů, zbytek přesahuje limit aktuálního tarifu - aktivujte placený tarif, chcete-li použít i ostatní.', [':limit:' => (string) $resource_limit])
            : '🎉 ' . Odpovidej_I18n::t('Hotovo, chatbot je aktivní na vašem webu!');
        $this->api_client->track_event($auth_token, 'onboarding_completed', [
            'resourceCount' => count($selected_urls) + count($text_resources),
            'overLimit' => $over_limit,
        ]);
        $this->sync_settings($message);
    }

    public function handle_save_display(): void
    {
        $this->guard_post('odpovidej_save_display');

        $display_mode = sanitize_text_field((string) ($_POST['display_mode'] ?? 'global'));
        $include_rules = $this->explode_lines((string) ($_POST['include_rules'] ?? ''));
        $exclude_rules = $this->explode_lines((string) ($_POST['exclude_rules'] ?? ''));

        Odpovidej_Options::update([
            'display_mode' => $display_mode,
            'include_rules' => $include_rules,
            'exclude_rules' => $exclude_rules,
        ]);

        Odpovidej_Options::set_notice('success', Odpovidej_I18n::t('Pravidla zobrazení byla uložena.'));
        $this->redirect_back('odpovidej-settings');
    }

    public function handle_save_analytics(): void
    {
        $this->guard_post('odpovidej_save_analytics');

        Odpovidej_Options::update([
            'analytics_opt_in' => !empty($_POST['analytics_opt_in']),
        ]);

        Odpovidej_Options::set_notice('success', Odpovidej_I18n::t('Nastavení analytiky bylo uloženo.'));
        $this->redirect_back('odpovidej-settings');
    }

    public function handle_disconnect(): void
    {
        $this->guard_post('odpovidej_disconnect');

        $auth_token = Odpovidej_Options::get('auth_token', '');
        if ($auth_token !== '') {
            $this->api_client->disconnect($auth_token);
        }

        Odpovidej_Options::reset();
        Odpovidej_Options::set_notice('success', Odpovidej_I18n::t('Plugin byl odpojen.'));
        $this->redirect_back();
    }

    /**
     * "Choose plan": a paying customer gets a confirmation page with the
     * prorated price (the existing subscription is changed in place), anyone
     * else goes straight to Stripe-hosted Checkout - a plain redirect, so it
     * works with ad blockers and without JavaScript.
     */
    public function handle_select_plan(): void
    {
        $this->guard_post('odpovidej_select_plan');

        $plan_id = absint(wp_unslash($_POST['plan_id'] ?? 0)); // nonce checked by guard_post()
        if (!in_array($plan_id, [self::STANDARD_PLAN_ID, self::PRO_PLAN_ID], true)) {
            $this->redirect_back('odpovidej-billing');
        }

        $auth_token = Odpovidej_Options::get('auth_token', '');
        $preview = $this->api_client->change_plan_preview($auth_token, $plan_id);
        if ($preview['ok'] && !empty($preview['data']['changeable'])) {
            $this->redirect_back('odpovidej-billing', ['plan' => $plan_id]);
        }

        $response = $this->api_client->create_checkout_session($auth_token, $plan_id, $this->get_admin_page_url([], 'odpovidej-billing'));
        $url = (string) ($response['data']['url'] ?? '');
        if (!$response['ok'] || !$this->is_stripe_url($url)) {
            Odpovidej_Options::set_notice('error', $response['error'] ?: Odpovidej_I18n::t('Platbu se nepodařilo zahájit, zkuste to prosím znovu.'));
            $this->redirect_back('odpovidej-billing');
        }

        wp_safe_redirect($url);
        exit;
    }

    public function handle_change_plan(): void
    {
        $this->guard_post('odpovidej_change_plan');

        $plan_id = absint(wp_unslash($_POST['plan_id'] ?? 0)); // nonce checked by guard_post()
        $auth_token = Odpovidej_Options::get('auth_token', '');
        $response = $this->api_client->change_plan($auth_token, $plan_id);
        if (!$response['ok'] || !is_array($response['data'])) {
            Odpovidej_Options::set_notice('error', $response['error'] ?: Odpovidej_I18n::t('Tarif se nepodařilo změnit.'));
            $this->redirect_back('odpovidej-billing');
        }

        $url = (string) ($response['data']['url'] ?? '');
        if (($response['data']['status'] ?? '') === 'payment_required' && $this->is_stripe_url($url)) {
            // 3-D Secure / declined card: the customer finishes the payment
            // on Stripe's invoice page, the plan switches once it's paid.
            wp_safe_redirect($url);
            exit;
        }

        $this->sync_settings((string) ($response['data']['message'] ?? Odpovidej_I18n::t('Tarif byl změněn.')), 'odpovidej-billing');
    }

    /**
     * "Manage subscription" - Stripe customer portal (invoices, card,
     * billing details). Cancelling is done by e-mailing support.
     */
    public function handle_billing_portal(): void
    {
        $this->guard_post('odpovidej_billing_portal');

        $auth_token = Odpovidej_Options::get('auth_token', '');
        $response = $this->api_client->billing_portal($auth_token, $this->get_admin_page_url([], 'odpovidej-billing'));
        $url = (string) ($response['data']['url'] ?? '');
        if (!$response['ok'] || !$this->is_stripe_url($url)) {
            Odpovidej_Options::set_notice('error', $response['error'] ?: Odpovidej_I18n::t('Správu předplatného se nepodařilo otevřít.'));
            $this->redirect_back('odpovidej-billing');
        }

        wp_safe_redirect($url);
        exit;
    }

    /**
     * Lets wp_safe_redirect() send the admin to Stripe's own pages
     * (Checkout, customer portal, invoice) - and nowhere else.
     */
    public function allow_stripe_redirect_hosts(array $hosts): array
    {
        return array_merge($hosts, ['checkout.stripe.com', 'billing.stripe.com', 'invoice.stripe.com']);
    }

    private function is_stripe_url(string $url): bool
    {
        $host = (string) wp_parse_url($url, PHP_URL_HOST);
        return wp_parse_url($url, PHP_URL_SCHEME) === 'https' && in_array($host, $this->allow_stripe_redirect_hosts([]), true);
    }

    public function handle_settings_basic(): void
    {
        $this->guard_post('odpovidej_settings_basic');

        $auth_token = Odpovidej_Options::get('auth_token', '');
        $response = $this->api_client->update_settings($auth_token, [
            'companyName' => sanitize_text_field((string) ($_POST['company_name'] ?? '')),
        ]);
        if (!$response['ok']) {
            Odpovidej_Options::set_notice('error', $response['error'] ?: Odpovidej_I18n::t('Základní údaje se nepodařilo uložit.'));
            $this->redirect_back('odpovidej-settings');
        }

        Odpovidej_Options::update(['settings_basic_completed' => true]);
        $this->sync_settings(Odpovidej_I18n::t('Základní údaje byly uloženy.'), 'odpovidej-settings');
    }

    public function handle_settings_appearance(): void
    {
        $this->guard_post('odpovidej_settings_appearance');

        $auth_token = Odpovidej_Options::get('auth_token', '');
        $payload = [
            'customName' => sanitize_text_field((string) ($_POST['custom_name'] ?? '')),
            'customGreeting' => sanitize_textarea_field((string) ($_POST['custom_greeting'] ?? '')),
            'bubbleText' => sanitize_text_field((string) ($_POST['bubble_text'] ?? '')),
            'showBubble' => !empty($_POST['show_bubble']),
            'color' => sanitize_text_field((string) ($_POST['color'] ?? '')),
        ];
        // "custom" means a custom icon is already selected/uploaded via the
        // dedicated upload endpoint, which already persisted it - only send
        // chatIcon here when it's one of the numbered presets, otherwise
        // the backend rejects "custom" as an invalid preset id.
        $chat_icon = (string) ($_POST['chat_icon'] ?? '');
        if (ctype_digit($chat_icon)) {
            $payload['chatIcon'] = $chat_icon;
        }
        $response = $this->api_client->update_settings($auth_token, $payload);
        if (!$response['ok']) {
            Odpovidej_Options::set_notice('error', $response['error'] ?: Odpovidej_I18n::t('Vzhled se nepodařilo uložit.'));
            $this->redirect_back('odpovidej-settings');
        }

        Odpovidej_Options::update(['settings_appearance_completed' => true]);
        $this->sync_settings(Odpovidej_I18n::t('Vzhled byl uložen.'), 'odpovidej-settings');
    }

    public function handle_settings_behavior(): void
    {
        $this->guard_post('odpovidej_settings_behavior');

        // The same form (Spustit průvodce / Upravit prompt pokročilé) is
        // reused for onboarding's own step 2 - mid-onboarding this should
        // land back on step 3 (Podkladové zdroje) instead of Nastavení.
        $redirect_page = Odpovidej_Options::get('setup_completed', false) ? 'odpovidej-settings' : 'odpovidej';

        $auth_token = Odpovidej_Options::get('auth_token', '');
        $response = $this->api_client->update_settings($auth_token, [
            'instructions' => sanitize_textarea_field((string) ($_POST['instructions'] ?? '')),
        ]);
        if (!$response['ok']) {
            Odpovidej_Options::set_notice('error', $response['error'] ?: Odpovidej_I18n::t('Chování chatbota se nepodařilo uložit.'));
            $this->redirect_back($redirect_page);
        }

        Odpovidej_Options::update(['settings_instructions_completed' => true]);
        if ($redirect_page === 'odpovidej') {
            $this->api_client->track_event($auth_token, 'onboarding_behavior_completed');
        }
        $this->sync_settings(Odpovidej_I18n::t('Chování chatbota bylo uloženo.'), $redirect_page);
    }

    public function handle_resource_add(): void
    {
        $this->guard_post('odpovidej_resource_add');

        $type = (int) ($_POST['resource_type'] ?? 1);
        $value = trim((string) ($_POST['resource_value'] ?? ''));
        $name = sanitize_text_field((string) ($_POST['resource_name'] ?? ''));
        if ($value === '') {
            Odpovidej_Options::set_notice('error', Odpovidej_I18n::t('Zadejte prosím hodnotu podkladu.'));
            $this->redirect_back('odpovidej-settings');
        }

        $payload = [
            'type' => $type,
            'value' => $type === 1 ? esc_url_raw($value) : sanitize_textarea_field($value),
        ];
        if ($name !== '') {
            $payload['name'] = $name;
        }

        $auth_token = Odpovidej_Options::get('auth_token', '');
        $response = $this->api_client->add_resource($auth_token, $payload);
        if (!$response['ok']) {
            Odpovidej_Options::set_notice('error', $response['error'] ?: Odpovidej_I18n::t('Podklad se nepodařilo přidat.'));
            $this->redirect_back('odpovidej-settings');
        }

        $this->sync_settings(Odpovidej_I18n::t('Podklad byl přidán.'), 'odpovidej-settings');
    }

    /**
     * AJAX so the row can disappear immediately in the UI - the previous
     * admin-post version needed a full page reload to show anything
     * happened at all, which read as "nothing happened" when clicked.
     */
    public function handle_resource_delete(): void
    {
        if (!current_user_can('manage_options')) {
            wp_send_json(['ok' => false, 'error' => Odpovidej_I18n::t('Nemáte oprávnění.')], 403);
        }

        check_ajax_referer('odpovidej_resource_delete', 'nonce');

        $resource_id = (int) ($_POST['resource_id'] ?? 0);
        $auth_token = Odpovidej_Options::get('auth_token', '');
        $response = $this->api_client->delete_resource($auth_token, $resource_id);
        if (!$response['ok'] || !is_array($response['data'])) {
            wp_send_json(['ok' => false, 'error' => $response['error'] ?: Odpovidej_I18n::t('Podklad se nepodařilo smazat.')], 400);
        }

        $this->persist_remote_state($response['data']);

        $resources = $response['data']['resources'] ?? [];
        wp_send_json([
            'ok' => true,
            'data' => [
                'resourceCount' => count($resources),
            ],
        ]);
    }

    public function handle_prompt_wizard_data(): void
    {
        if (!current_user_can('manage_options')) {
            wp_send_json(['ok' => false, 'error' => Odpovidej_I18n::t('Nemáte oprávnění.')], 403);
        }

        check_ajax_referer('odpovidej_prompt_wizard', 'nonce');

        $auth_token = Odpovidej_Options::get('auth_token', '');
        if ($auth_token === '') {
            wp_send_json(['ok' => false, 'error' => Odpovidej_I18n::t('Plugin není připojen.')], 401);
        }

        $response = $this->api_client->get_prompt_wizard_data($auth_token);
        if (!$response['ok'] || !is_array($response['data'])) {
            wp_send_json(['ok' => false, 'error' => $response['error'] ?: Odpovidej_I18n::t('Data průvodce se nepodařilo načíst.')], 400);
        }

        wp_send_json(['ok' => true, 'data' => $response['data']]);
    }

    public function handle_upload_icon(): void
    {
        if (!current_user_can('manage_options')) {
            wp_send_json(['ok' => false, 'error' => Odpovidej_I18n::t('Nemáte oprávnění.')], 403);
        }

        check_ajax_referer('odpovidej_upload_icon', 'nonce');

        $auth_token = Odpovidej_Options::get('auth_token', '');
        if ($auth_token === '') {
            wp_send_json(['ok' => false, 'error' => Odpovidej_I18n::t('Plugin není připojen.')], 401);
        }

        $image_base64 = (string) ($_POST['image_base64'] ?? '');
        if ($image_base64 === '') {
            wp_send_json(['ok' => false, 'error' => Odpovidej_I18n::t('Chybí obrázek.')], 422);
        }

        // The icon picker only offers PNG/JPEG/WebP (see the file input's
        // accept attribute) and reads it with the browser's
        // FileReader.readAsDataURL(), so a legitimate upload is always a
        // "data:image/<type>;base64,<payload>" URI - reject anything else
        // outright, then confirm the payload actually decodes to a real
        // image (rather than forwarding arbitrary client-supplied data to
        // the API unchecked) and isn't absurdly large.
        if (!preg_match('/^data:image\/(png|jpe?g|webp);base64,([a-zA-Z0-9+\/]+=*)$/', $image_base64, $matches)) {
            wp_send_json(['ok' => false, 'error' => Odpovidej_I18n::t('Neplatný formát obrázku.')], 422);
        }

        $decoded = base64_decode($matches[2], true);
        if ($decoded === false || $decoded === '' || strlen($decoded) > 5 * MB_IN_BYTES || @getimagesizefromstring($decoded) === false) {
            wp_send_json(['ok' => false, 'error' => Odpovidej_I18n::t('Neplatný formát obrázku.')], 422);
        }

        $response = $this->api_client->upload_icon($auth_token, $image_base64);
        if (!$response['ok'] || !is_array($response['data'])) {
            wp_send_json(['ok' => false, 'error' => $response['error'] ?: Odpovidej_I18n::t('Ikonu se nepodařilo nahrát.')], 400);
        }

        $this->persist_remote_state($response['data']);
        wp_send_json(['ok' => true]);
    }

    /**
     * Same built-in discovery (WP sitemap → sitemap.xml → published
     * pages/posts fallback) the fresh-install wizard already uses to
     * pre-fill Krok 2 - reachable again later from Nastavení so people
     * don't have to reconnect the plugin just to pick up new pages.
     */
    public function handle_discover_site(): void
    {
        if (!current_user_can('manage_options')) {
            wp_send_json(['ok' => false, 'error' => Odpovidej_I18n::t('Nemáte oprávnění.')], 403);
        }

        check_ajax_referer('odpovidej_discover_site', 'nonce');

        $auth_token = Odpovidej_Options::get('auth_token', '');
        if ($auth_token === '') {
            wp_send_json(['ok' => false, 'error' => Odpovidej_I18n::t('Plugin není připojen.')], 401);
        }

        $urls = $this->sitemap_discovery->discover(home_url('/'));

        $settings_response = $this->api_client->get_settings($auth_token);
        $existing = [];
        if ($settings_response['ok'] && is_array($settings_response['data'])) {
            foreach ($settings_response['data']['resources'] ?? [] as $resource) {
                $existing[untrailingslashit((string) ($resource['value'] ?? ''))] = true;
            }
        }
        // Compare with the trailing slash stripped on both sides - a
        // deleted resource stored as e.g. "https://example.com" must still
        // be recognised as available again even if the freshly discovered
        // URL comes back as "https://example.com/" (or vice versa).
        $urls = array_values(array_filter($urls, function ($url) use ($existing) {
            return !isset($existing[untrailingslashit($url)]);
        }));

        wp_send_json(['ok' => true, 'data' => ['urls' => $urls]]);
    }

    public function handle_report_timeline(): void
    {
        if (!current_user_can('manage_options')) {
            wp_send_json(['ok' => false, 'error' => Odpovidej_I18n::t('Nemáte oprávnění.')], 403);
        }

        check_ajax_referer('odpovidej_report_timeline', 'nonce');

        $auth_token = Odpovidej_Options::get('auth_token', '');
        if ($auth_token === '') {
            wp_send_json(['ok' => false, 'error' => Odpovidej_I18n::t('Plugin není připojen.')], 401);
        }

        $period = sanitize_text_field((string) ($_POST['period'] ?? 'month'));
        $response = $this->api_client->get_messages_timeline($auth_token, $period);
        if (!$response['ok'] || !is_array($response['data'])) {
            wp_send_json(['ok' => false, 'error' => $response['error'] ?: Odpovidej_I18n::t('Report se nepodařilo načíst.')], 400);
        }

        wp_send_json(['ok' => true, 'data' => $response['data']]);
    }

    public function handle_resource_bulk_add(): void
    {
        $this->guard_post('odpovidej_resource_bulk_add');

        $selected_urls = isset($_POST['resource_urls']) && is_array($_POST['resource_urls']) ? array_map('esc_url_raw', wp_unslash($_POST['resource_urls'])) : [];
        $selected_urls = array_values(array_unique(array_filter($selected_urls)));
        if ($selected_urls === []) {
            Odpovidej_Options::set_notice('error', Odpovidej_I18n::t('Nebyla vybrána žádná stránka.'));
            $this->redirect_back('odpovidej-settings');
        }

        $auth_token = Odpovidej_Options::get('auth_token', '');

        // Cap to whatever room is actually left in the plan, using the
        // real live used/max (not just a flat free-tier guess), so an
        // account that's already partway to its limit doesn't get pushed
        // over it silently.
        // Webpages have their own limit (separate from text sources), so
        // count only the room left for webpages.
        $remaining = self::FALLBACK_URL_LIMIT;
        $overview_response = $this->api_client->get_overview($auth_token);
        if ($overview_response['ok'] && is_array($overview_response['data'])) {
            $resource_limits = $overview_response['data']['resources'] ?? [];
            $url_limit = $this->extract_plan_limits($overview_response['data'])['url'];
            if (isset($resource_limits['webpage'])) {
                $remaining = $url_limit === PHP_INT_MAX ? PHP_INT_MAX : max(0, $url_limit - (int) $resource_limits['webpage']);
            } elseif (isset($resource_limits['used'], $resource_limits['max'])) {
                $remaining = max(0, (int) $resource_limits['max'] - (int) $resource_limits['used']);
            }
        }

        $over_limit = count($selected_urls) > $remaining;
        $selected_urls = array_slice($selected_urls, 0, $remaining);

        if ($selected_urls === []) {
            Odpovidej_Options::set_notice('error', Odpovidej_I18n::t('Nemáte už žádné volné místo pro další podklady - aktivujte placený tarif pro víc prostoru.'));
            $this->redirect_back('odpovidej-settings');
        }

        $response = $this->api_client->setup_resources($auth_token, [
            'resourceUrls' => $selected_urls,
            'textResources' => [],
        ]);
        if (!$response['ok']) {
            Odpovidej_Options::set_notice('error', $response['error'] ?: Odpovidej_I18n::t('Stránky se nepodařilo přidat.'));
            $this->redirect_back('odpovidej-settings');
        }

        $message = $over_limit
            ? Odpovidej_I18n::t('Přidáno bylo prvních :count: stránek, zbytek přesahuje volné místo ve vašem tarifu - aktivujte placený tarif, chcete-li přidat i ostatní.', [':count:' => (string) count($selected_urls)])
            : Odpovidej_I18n::t('Vybrané stránky byly přidány jako podklady.');
        $this->sync_settings($message, 'odpovidej-settings');
    }

    private function render_connection_screen(string $site_url): void
    {
        echo '<div class="odpovidej-grid">';

        $current_user_email = wp_get_current_user()->user_email;

        echo '<div class="odpovidej-card odpovidej-auth-card">';
        echo '<div class="odpovidej-auth-brand">';
        echo '<img src="' . esc_url(ODPOVIDEJ_PLUGIN_URL . 'assets/images/logo-icon.webp') . '" alt="' . esc_attr(Odpovidej_I18n::app_name()) . '" width="48" />';
        echo '<h2>' . esc_html(Odpovidej_I18n::app_name()) . '</h2>';
        echo '</div>';

        echo '<div class="odpovidej-auth-tabs" role="tablist">';
        echo '<button type="button" class="odpovidej-auth-tab" data-target="odpovidej-login-panel">' . esc_html(Odpovidej_I18n::t('Přihlásit se')) . '</button>';
        echo '<button type="button" class="odpovidej-auth-tab is-active" data-target="odpovidej-register-panel">' . esc_html(Odpovidej_I18n::t('Zaregistrovat se')) . '</button>';
        echo '</div>';

        echo '<div id="odpovidej-register-panel" class="odpovidej-auth-panel is-active">';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('odpovidej_register');
        echo '<input type="hidden" name="action" value="odpovidej_register" />';
        echo '<p class="odpovidej-field"><label for="reg_email">' . esc_html(Odpovidej_I18n::t('E-mail')) . '</label>';
        echo '<input type="email" id="reg_email" name="email" class="regular-text" value="' . esc_attr($current_user_email) . '" required /></p>';
        echo '<p class="odpovidej-field">';
        $this->render_password_field('reg_password', 'password', Odpovidej_I18n::t('Heslo'), [
            'oninput' => 'odpovidejCheckPasswordStrength(this)',
        ], true);
        echo '<div id="odpovidej-password-strength-text" class="odpovidej-pw-meta"></div>';
        echo '<div id="odpovidej-password-strength-bar-container" class="odpovidej-pw-bar-track">';
        echo '<div id="odpovidej-password-strength-bar" class="odpovidej-pw-bar"></div>';
        echo '</div>';
        echo '</p>';
        echo '<p class="odpovidej-field">';
        $this->render_password_field('reg_password_confirm', 'password_confirm', Odpovidej_I18n::t('Potvrzení hesla'), [
            'oninput' => 'odpovidejValidatePasswordMatch()',
        ], true);
        echo '<div id="odpovidej-password-match-text" class="odpovidej-pw-meta"></div>';
        echo '</p>';
        echo '<p class="odpovidej-field"><label><input type="checkbox" name="gdpr_agree" value="1" required /> ' . esc_html(Odpovidej_I18n::t('Souhlasím se')) . ' <a href="https://docs.google.com/document/d/17TPMk0Rpkrj0_KB6vXUPJ9-XQf9tzkcKSEva6nua9xI/edit?usp=sharing" target="_blank" rel="noreferrer noopener">' . esc_html(Odpovidej_I18n::t('zpracováním osobních údajů')) . '</a>.</label></p>';
        submit_button(Odpovidej_I18n::t('Registrovat'), 'odpovidej-primary', 'submit', false, [
            'id' => 'odpovidej-register-submit',
        ]);
        echo '</form>';
        echo '</div>';

        echo '<div id="odpovidej-login-panel" class="odpovidej-auth-panel">';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('odpovidej_login');
        echo '<input type="hidden" name="action" value="odpovidej_login" />';
        echo '<p class="odpovidej-field"><label for="login_email">' . esc_html(Odpovidej_I18n::t('E-mail')) . '</label>';
        echo '<input type="email" id="login_email" name="email" class="regular-text" value="' . esc_attr($current_user_email) . '" required /></p>';
        echo '<p class="odpovidej-field">';
        $this->render_password_field('login_password', 'password', Odpovidej_I18n::t('Heslo'));
        echo '</p>';
        submit_button(Odpovidej_I18n::t('Přihlásit se'), 'odpovidej-primary', 'submit', false);
        echo '</form>';
        echo '</div>';

        echo '<p class="odpovidej-auth-foot"><a href="' . esc_url(Odpovidej_I18n::app_domain() . '/sign/reset-password') . '" target="_blank" rel="noreferrer">' . esc_html(Odpovidej_I18n::t('Obnovení hesla k účtu')) . '</a></p>';
        echo '</div>';

        echo '<div class="odpovidej-highlight">';
        echo '<h2>' . esc_html(Odpovidej_I18n::t('Co chatbot umí')) . '</h2>';
        echo '<ul>';
        echo '<li><span class="dashicons dashicons-yes-alt"></span><span><strong>' . esc_html(Odpovidej_I18n::t('AI natrénovaná na obsahu vašeho webu')) . '</strong><br />' . esc_html(Odpovidej_I18n::t('stačí zadat pár stránek nebo textů a chatbot z nich sám čerpá odpovědi.')) . '</span></li>';
        echo '<li><span class="dashicons dashicons-yes-alt"></span><span><strong>' . esc_html(Odpovidej_I18n::t('Vlastní vzhled a chování')) . '</strong><br />' . esc_html(Odpovidej_I18n::t('jméno, barvy, uvítací zprávu a způsob komunikace si snadno nastavíte.')) . '</span></li>';
        echo '<li><span class="dashicons dashicons-yes-alt"></span><span><strong>' . esc_html(Odpovidej_I18n::t('Funguje na jakémkoliv webu')) . '</strong><br />' . esc_html(Odpovidej_I18n::t('můžete ho používat na veřejné části webu i jako nápovědu pro správce stránek, prostě jakkoliv potřebujete.')) . '</span></li>';
        echo '<li><span class="dashicons dashicons-yes-alt"></span><span><strong>' . esc_html(Odpovidej_I18n::t('Nastavení za pár minut')) . '</strong><br />' . esc_html(Odpovidej_I18n::t('zaregistrujte se, přidejte pár podkladových stránek a chatbot je na webu aktivní.')) . '</span></li>';
        echo '</ul>';
        echo '</div>';

        echo '</div>';
    }

    /**
     * Real 3-step onboarding (Vzhled → Chování chatbota → Podkladové
     * zdroje) - each step is its own page/form/admin-post round trip
     * rather than a single combined submission, so progress is tracked
     * by the exact same local completion flags Nastavení already uses
     * and the flow is naturally resumable if someone leaves partway.
     */
    private function render_setup_screen(array $options, array $detected_urls, int $resource_limit): void
    {
        $appearance_done = (bool) $options['settings_appearance_completed'];
        $behavior_done = (bool) $options['settings_instructions_completed'];
        $step = !$appearance_done ? 1 : (!$behavior_done ? 2 : 3);
        $this->api_client->track_event($options['auth_token'], 'onboarding_step_viewed', ['step' => $step]);

        echo '<div class="odpovidej-steps">';
        echo '<div class="odpovidej-step ' . ($step === 1 ? 'is-active' : ($appearance_done ? 'is-done' : '')) . '">' . esc_html(Odpovidej_I18n::t('1. Vzhled')) . '</div>';
        echo '<div class="odpovidej-step ' . ($step === 2 ? 'is-active' : ($behavior_done ? 'is-done' : '')) . '">' . esc_html(Odpovidej_I18n::t('2. Chování chatbota')) . '</div>';
        echo '<div class="odpovidej-step ' . ($step === 3 ? 'is-active' : '') . '">' . esc_html(Odpovidej_I18n::t('3. Podkladové zdroje')) . '</div>';
        echo '</div>';

        echo '<p class="description">' . esc_html(Odpovidej_I18n::t('Účet je připojený. Projděte si tři krátké kroky - vpravo dole rovnou uvidíte, jak chatbot na webu vypadá.')) . '</p>';

        $settings_response = $this->api_client->get_settings($options['auth_token']);
        $settings_data = ($settings_response['ok'] && is_array($settings_response['data'])) ? $settings_response['data'] : [];
        $api_key_data = $settings_data['apiKey'] ?? [];
        $color_options = $settings_data['colorOptions'] ?? [1, 2, 3, 4];
        $icon_options = $settings_data['iconOptions'] ?? range(1, 9);

        echo '<div class="odpovidej-card">';
        if ($step === 1) {
            $this->render_onboarding_step_appearance($options, $api_key_data, $color_options, $icon_options);
        } elseif ($step === 2) {
            $this->render_onboarding_step_behavior($api_key_data);
        } else {
            $this->render_onboarding_step_resources($detected_urls, $resource_limit);
        }
        echo '</div>';

        // Nothing to preview yet on step 1 - Vzhled hasn't been saved, so
        // the widget would just show whatever defaults/leftovers the
        // account already had. Starts showing from step 2 onward, right
        // after "Pokračovat" resolves the appearance.
        if ($step > 1) {
            $this->render_live_widget_preview();
        }
    }

    private function render_onboarding_step_appearance(array $options, array $api_key_data, array $color_options, array $icon_options): void
    {
        echo '<h3>' . esc_html(Odpovidej_I18n::t('1. Vzhled')) . '</h3>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('odpovidej_onboarding_appearance');
        echo '<input type="hidden" name="action" value="odpovidej_onboarding_appearance" />';
        echo '<table class="form-table"><tbody>';
        echo '<tr><th scope="row"><label for="company_name">' . esc_html(Odpovidej_I18n::t('Název firmy (projektu)')) . '</label></th><td><input type="text" id="company_name" name="company_name" class="regular-text" value="' . esc_attr($options['company_name'] !== '' ? $options['company_name'] : get_bloginfo('name')) . '" required />';
        echo '<p class="description">' . esc_html(Odpovidej_I18n::t('Předvyplněno podle názvu webu, klidně upravte.')) . '</p></td></tr>';
        echo '</tbody></table>';
        $this->render_appearance_fields($api_key_data, $color_options, $icon_options);
        submit_button(Odpovidej_I18n::t('Pokračovat'));
        echo '</form>';
    }

    private function render_onboarding_step_behavior(array $api_key_data): void
    {
        echo '<h3>' . esc_html(Odpovidej_I18n::t('2. Chování chatbota')) . '</h3>';
        echo '<p class="description">' . esc_html(Odpovidej_I18n::t('Popis osobnosti chatbota a způsobu, jak má odpovídat.')) . '</p>';
        echo '<p>';
        echo '<button type="button" id="odpovidej-prompt-wizard-open" class="button button-primary" data-company-name="' . esc_attr((string) ($api_key_data['companyName'] ?? '')) . '" data-custom-name="' . esc_attr((string) ($api_key_data['customName'] ?? '')) . '"><span class="dashicons dashicons-admin-customizer"></span> ' . esc_html(Odpovidej_I18n::t('Spustit průvodce')) . '</button> ';
        echo '<button type="button" id="odpovidej-instructions-edit-open" class="button">' . esc_html(Odpovidej_I18n::t('Upravit prompt (pokročilé)')) . '</button>';
        echo '</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('odpovidej_onboarding_skip_behavior');
        echo '<input type="hidden" name="action" value="odpovidej_onboarding_skip_behavior" />';
        echo '<button type="submit" class="button-link">' . esc_html(Odpovidej_I18n::t('Přeskočit prozatím, chování doladím později →')) . '</button>';
        echo '</form>';

        $this->render_instructions_edit_modal($api_key_data);
        $this->render_prompt_wizard_modal();
    }

    private function render_onboarding_step_resources(array $detected_urls, int $resource_limit): void
    {
        echo '<h3>' . esc_html(Odpovidej_I18n::t('3. Podkladové zdroje')) . '</h3>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('odpovidej_setup_continue');
        echo '<input type="hidden" name="action" value="odpovidej_setup_continue" />';
        echo '<p class="description">' . esc_html(Odpovidej_I18n::t('Zaškrtnutím vyberte, ze kterých stránek webu má AI chatbot čerpat informace.')) . '</p>';
        if ($detected_urls !== []) {
            echo '<div id="odpovidej-resource-limit-banner" class="odpovidej-resource-limit-banner">' . esc_html(Odpovidej_I18n::t('Aktuální tarif podporuje maximálně :limit: zdrojů - stránky navíc jsou v seznamu označené a nebudou použité. Odeberte je, nebo', [':limit:' => (string) $resource_limit])) . ' <a href="' . esc_url($this->get_admin_page_url([], 'odpovidej-billing')) . '">' . esc_html(Odpovidej_I18n::t('aktivujte placený tarif')) . '</a>.</div>';
            echo '<div class="odpovidej-resource-list">';
            foreach ($detected_urls as $url) {
                echo '<label><input type="checkbox" name="resource_urls[]" value="' . esc_attr($url) . '" checked /><span class="odpovidej-resource-url">' . esc_html($url) . '</span></label>';
            }
            echo '</div>';
        } else {
            echo '<p>' . esc_html(Odpovidej_I18n::t('Na webu se zatím nepodařilo najít žádné publikované stránky ani příspěvky. Přidejte na web nějaký obsah a vraťte se sem.')) . '</p>';
        }
        submit_button(Odpovidej_I18n::t('Dokončit nastavení'));
        echo '</form>';
    }

    private function handle_auth_response(array $response, string $success_message): void
    {
        if (!$response['ok'] || !is_array($response['data'])) {
            Odpovidej_Options::set_notice('error', $response['error'] ?: Odpovidej_I18n::t('Napojení na Odpovidej.cz selhalo.'));
            $this->redirect_back();
        }

        $this->persist_remote_state($response['data']);
        // Only handle_register goes through here (handle_login builds its
        // own auth token state inline) - so this is always a brand-new
        // account, the very first funnel event.
        $this->api_client->track_event(Odpovidej_Options::get('auth_token', ''), 'account_registered', ['domain' => wp_parse_url(home_url('/'), PHP_URL_HOST)]);
        Odpovidej_Options::set_notice('success', $success_message);
        $this->redirect_back();
    }

    private function sync_settings(string $success_message, string $redirect_page = 'odpovidej', array $extra_query_args = []): void
    {
        $auth_token = Odpovidej_Options::get('auth_token', '');
        $response = $this->api_client->get_settings($auth_token);
        if (!$response['ok'] || !is_array($response['data'])) {
            Odpovidej_Options::set_notice('error', $response['error'] ?: Odpovidej_I18n::t('Nepodařilo se synchronizovat stav pluginu.'));
            $this->redirect_back($redirect_page);
        }

        $this->persist_remote_state($response['data']);
        Odpovidej_Options::set_notice('success', $success_message);
        $this->redirect_back($redirect_page, $extra_query_args);
    }

    private function persist_remote_state(array $data): void
    {
        $user = isset($data['user']) && is_array($data['user']) ? $data['user'] : [];
        $api_key = isset($data['apiKey']) && is_array($data['apiKey']) ? $data['apiKey'] : [];

        Odpovidej_Options::update([
            'auth_token' => isset($data['authToken']) ? (string) $data['authToken'] : Odpovidej_Options::get('auth_token', ''),
            'api_key' => isset($api_key['apiKey']) ? (string) $api_key['apiKey'] : Odpovidej_Options::get('api_key', ''),
            'setup_completed' => !empty($data['setupCompleted']),
            // Deliberately NOT sourced from apiKey.settingsBasicCompleted/
            // AppearanceCompleted/InstructionsCompleted - the backend sets
            // all three to true during the very first onboarding step
            // (actionSetupBasic), regardless of whether appearance or
            // behavior were ever actually touched. So "has this section
            // been visited/saved through this plugin" is tracked locally
            // instead (set explicitly by each handle_settings_* handler)
            // and left untouched here.
            'resources_count' => isset($data['resources']) && is_array($data['resources']) ? count($data['resources']) : 0,
            'last_synced_at' => current_time('mysql'),
            'user_email' => isset($user['email']) ? (string) $user['email'] : '',
            'user_name' => isset($user['fullName']) ? (string) $user['fullName'] : '',
            'company_name' => isset($api_key['companyName']) ? (string) $api_key['companyName'] : '',
            'domain' => isset($api_key['domain']) ? (string) $api_key['domain'] : '',
        ]);
    }

    /**
     * @return array{0: string, 1: string} [firstName, lastName]
     */
    private function get_current_wp_user_name(): array
    {
        $user = wp_get_current_user();
        if ($user->user_firstname !== '' || $user->user_lastname !== '') {
            return [$user->user_firstname, $user->user_lastname];
        }

        $display_name = trim((string) $user->display_name);
        if ($display_name === '') {
            return ['', ''];
        }

        $parts = preg_split('/\s+/', $display_name, 2);
        return [$parts[0], $parts[1] ?? ''];
    }

    private function guard_post(string $action): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html(Odpovidej_I18n::t('Nemáte oprávnění.')));
        }

        check_admin_referer($action);
    }

    /**
     * Splits a textarea's raw $_POST value into one sanitized line per
     * array item - used both for free-text lines that get sent on to the
     * external API (e.g. onboarding's bulk text_resources field, each
     * line becoming its own resource) and for local include/exclude
     * display rules. sanitize_text_field() (tags/scripts stripped, extra
     * whitespace collapsed) runs on every line regardless of destination.
     */
    private function explode_lines(string $value): array
    {
        $lines = preg_split('/\r\n|\r|\n/', wp_unslash($value));
        if (!is_array($lines)) {
            return [];
        }

        return array_values(array_filter(array_map('sanitize_text_field', array_map('trim', $lines))));
    }

    private function redirect_back(string $page = 'odpovidej', array $extra_query_args = []): void
    {
        wp_safe_redirect(add_query_arg($extra_query_args, admin_url('admin.php?page=' . $page)));
        exit;
    }

    /**
     * Renders a labelled password input (with an optional show/hide
     * toggle) for the compact paragraph-based auth card layout.
     */
    private function render_password_field(string $id, string $name, string $label, array $attributes = [], bool $with_toggle = false): void
    {
        $attributes_string = '';
        foreach ($attributes as $attribute_name => $attribute_value) {
            $attributes_string .= ' ' . esc_attr($attribute_name) . '="' . esc_attr($attribute_value) . '"';
        }

        echo '<label for="' . esc_attr($id) . '">' . esc_html($label) . '</label>';
        echo '<span class="odpovidej-pw-input">';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $attributes_string is built from esc_attr()-escaped name/value pairs above.
        echo '<input type="password" id="' . esc_attr($id) . '" name="' . esc_attr($name) . '" class="regular-text"' . $attributes_string . ' required />';
        if ($with_toggle) {
            echo '<button type="button" class="odpovidej-pw-toggle" onclick="odpovidejTogglePassword(\'' . esc_js($id) . '\', this)">Zobrazit</button>';
        }
        echo '</span>';
    }

    /**
     * Plan change confirmation for a paying customer: the prorated amount
     * comes from the backend (Stripe invoice preview).
     */
    private function render_change_plan_box(string $auth_token, int $plan_id): void
    {
        $preview = $this->api_client->change_plan_preview($auth_token, $plan_id);
        echo '<div class="odpovidej-card" style="max-width:560px;">';
        echo '<h2>' . esc_html(Odpovidej_I18n::t('Změna tarifu')) . '</h2>';
        if (!$preview['ok'] || empty($preview['data']['changeable'])) {
            // Not a Stripe subscriber (any more) - normal checkout instead.
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
            wp_nonce_field('odpovidej_select_plan');
            echo '<input type="hidden" name="action" value="odpovidej_select_plan" />';
            echo '<input type="hidden" name="plan_id" value="' . esc_attr((string) $plan_id) . '" />';
            submit_button(Odpovidej_I18n::t('Pokračovat k platbě'), 'primary', 'submit', false);
            echo '</form>';
        } else {
            echo '<p><strong>' . esc_html((string) $preview['data']['title']) . '</strong></p>';
            echo '<p>' . esc_html((string) $preview['data']['priceText']) . '</p>';
            echo '<p class="description">' . esc_html((string) $preview['data']['note']) . '</p>';
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
            wp_nonce_field('odpovidej_change_plan');
            echo '<input type="hidden" name="action" value="odpovidej_change_plan" />';
            echo '<input type="hidden" name="plan_id" value="' . esc_attr((string) $plan_id) . '" />';
            submit_button(Odpovidej_I18n::t('Potvrdit změnu tarifu'), 'primary', 'submit', false);
            echo '</form>';
        }
        echo '<p><a href="' . esc_url($this->get_admin_page_url([], 'odpovidej-billing')) . '">&larr; ' . esc_html(Odpovidej_I18n::t('Zpět na přehled tarifů')) . '</a></p>';
        echo '</div>';
    }

    /**
     * Microsoft Clarity (session recording) - scoped to only the plugin's
     * own admin screens (this is called from render_admin_inline_assets(),
     * which every one of this plugin's page renderers calls, and nothing
     * else does) rather than site-wide, so it never touches unrelated
     * wp-admin activity (Posts, other plugins, etc.) on the customer's
     * site. Project id overridable via the `odpovidej_clarity_project_id`
     * filter, e.g. add_filter('odpovidej_clarity_project_id', fn() => '...');
     * Make sure "Strict Mode" (mask all text/inputs) is enabled in the
     * Clarity project's own settings - several of this plugin's own
     * fields (company name, e-mail) would otherwise be readable in
     * recordings by default.
     *
     * Off by default - the WordPress.org directory guidelines require
     * explicit, informed consent before a plugin contacts any external
     * server for tracking purposes, so this only ever loads once the site
     * admin has opted in via Nastavení > Analytika
     * (render_settings_section_analytics()).
     */
    private function render_clarity_snippet(): void
    {
        if (!Odpovidej_Options::get('analytics_opt_in', false)) {
            return;
        }

        $project_id = (string) apply_filters('odpovidej_clarity_project_id', 'y1v6yswgt9');
        if ($project_id === '') {
            return;
        }

        wp_add_inline_script('odpovidej-admin', '(function(c,l,a,r,i,t,y){'
            . 'c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};'
            . 't=l.createElement(r);t.async=1;t.src="https://www.clarity.ms/tag/"+i;'
            . 'y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y);'
            . '})(window, document, "clarity", "script", ' . wp_json_encode($project_id) . ');', 'before');
    }

    private function render_admin_inline_assets(int $resource_limit = self::FALLBACK_URL_LIMIT): void
    {
        wp_enqueue_style('odpovidej-admin', ODPOVIDEJ_PLUGIN_URL . 'assets/admin.css', [], ODPOVIDEJ_PLUGIN_VERSION);

        wp_enqueue_script(
            'odpovidej-admin',
            ODPOVIDEJ_PLUGIN_URL . 'assets/admin.js',
            [],
            ODPOVIDEJ_PLUGIN_VERSION,
            true
        );

        // Registered after 'odpovidej-admin' exists, so its snippet can
        // attach to that handle via wp_add_inline_script() instead of
        // echoing a raw <script> tag in the page body.
        $this->render_clarity_snippet();

        wp_localize_script('odpovidej-admin', 'odpovidejAdminConfig', [
            'freePlanResourceLimit' => $this->limit_for_js($resource_limit),
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'promptWizardNonce' => wp_create_nonce('odpovidej_prompt_wizard'),
            'uploadIconNonce' => wp_create_nonce('odpovidej_upload_icon'),
            'discoverSiteNonce' => wp_create_nonce('odpovidej_discover_site'),
            'resourceDeleteNonce' => wp_create_nonce('odpovidej_resource_delete'),
            'resourceBulkAddNonce' => wp_create_nonce('odpovidej_resource_bulk_add'),
            'reportTimelineNonce' => wp_create_nonce('odpovidej_report_timeline'),
            'adminPostUrl' => admin_url('admin-post.php'),
            'billingUrl' => $this->get_admin_page_url([], 'odpovidej-billing'),
            // JS-rendered dynamic content (AJAX responses, live-typed
            // validation) can't call Odpovidej_I18n::t() itself, so the
            // strings it needs are localized here instead.
            'strings' => [
                'show' => Odpovidej_I18n::t('Zobrazit'),
                'hide' => Odpovidej_I18n::t('Skrýt'),
                'passwordOk' => Odpovidej_I18n::t('Heslo je v pořádku.'),
                'passwordTooWeak' => Odpovidej_I18n::t('Příliš slabé heslo.'),
                'passwordMinLength' => Odpovidej_I18n::t('Heslo musí mít alespoň 8 znaků.'),
                'passwordNeedsUpper' => Odpovidej_I18n::t('Heslo musí obsahovat velké písmeno.'),
                'passwordNeedsLower' => Odpovidej_I18n::t('Heslo musí obsahovat malé písmeno.'),
                'passwordNeedsDigit' => Odpovidej_I18n::t('Heslo musí obsahovat číslici.'),
                'passwordsMatch' => Odpovidej_I18n::t('Hesla se shodují.'),
                'passwordsMismatch' => Odpovidej_I18n::t('Hesla se neshodují.'),
                'wontBeUsed' => Odpovidej_I18n::t('nebude použito'),
                'remove' => Odpovidej_I18n::t('Odebrat'),
                'loadingSitePages' => Odpovidej_I18n::t('Načítání stránek webu…'),
                'pagesLoadFailed' => Odpovidej_I18n::t('Stránky se nepodařilo načíst.'),
                'noNewPagesFound' => Odpovidej_I18n::t('Nenašli jsme žádné nové stránky - buď je web prázdný, nebo už máte všechny nalezené stránky přidané.'),
                'newPagesIntro' => Odpovidej_I18n::t('Tyto stránky jsou na vašem webu a chatbot z nich zatím nečerpá:'),
                'resourceLimitBanner' => Odpovidej_I18n::t('Aktuální tarif podporuje maximálně :limit: zdrojů - stránky navíc jsou v seznamu označené a nebudou použité. Odeberte je, nebo', [':limit:' => (string) $resource_limit]),
                'activatePaidPlan' => Odpovidej_I18n::t('aktivujte placený tarif'),
                'addSelectedPages' => Odpovidej_I18n::t('Přidat vybrané stránky'),
                'deleting' => Odpovidej_I18n::t('Mažu…'),
                'delete' => Odpovidej_I18n::t('Smazat'),
                'confirmDeleteResource' => Odpovidej_I18n::t('Opravdu smazat tento podklad?'),
                'deleteFailed' => Odpovidej_I18n::t('Podklad se nepodařilo smazat.'),
                'noSourcesYet' => Odpovidej_I18n::t('Zatím žádné podkladové zdroje.'),
                'sourcesUsedOf' => Odpovidej_I18n::t('z'),
                'sourcesUsedSuffix' => Odpovidej_I18n::t('podkladů použito.'),
                'sourcesBreakdown' => Odpovidej_I18n::t('(:urls: webových stránek + :texts: textových podkladů)'),
                'unlimited' => Odpovidej_I18n::t('neomezeně'),
                'uploading' => Odpovidej_I18n::t('Nahrávání…'),
                'iconUploadFailed' => Odpovidej_I18n::t('Ikonu se nepodařilo nahrát.'),
                'saving' => Odpovidej_I18n::t('Ukládání…'),
                'loading' => Odpovidej_I18n::t('Načítání…'),
                'wizardDataFailed' => Odpovidej_I18n::t('Data se nepodařilo načíst.'),
                'noChartData' => Odpovidej_I18n::t('Zatím žádná data k zobrazení.'),
                'messagesOver' => Odpovidej_I18n::t('Zprávy'),
                'messagesTotalSuffix' => Odpovidej_I18n::t('zpráv celkem'),
                'today' => Odpovidej_I18n::t('dnes'),
                'reportLoadFailed' => Odpovidej_I18n::t('Report se nepodařilo načíst.'),
            ],
        ]);
    }

    /**
     * Renders the exact same widget a visitor sees on the live site,
     * floating in the corner of this admin page too - by loading the
     * real loader.js (same one Odpovidej_Loader enqueues on the
     * frontend) rather than a separate mockup, so the preview can never
     * drift out of sync with what actually ships. Only meaningful once
     * an API key exists (i.e. registration/login already happened).
     */
    private function render_live_widget_preview(): void
    {
        $api_key = Odpovidej_Options::get('api_key', '');
        if ($api_key === '') {
            return;
        }

        $base_url = apply_filters('odpovidej_widget_base_url', Odpovidej_I18n::app_domain());

        $js = 'var _odpovidej = _odpovidej || {};'
            . '_odpovidej.key = ' . wp_json_encode($api_key) . ';'
            . '(function(d, base) {'
            . 'var a, b, c = window.odpovidej = window.odpovidej || function () { c._.push(arguments); };'
            . 'c._ = c._ || [];'
            . 'a = d.getElementsByTagName("script")[0];'
            . 'b = d.createElement("script");'
            . 'b.type = "text/javascript"; b.charset = "utf-8"; b.async = true;'
            . 'b.src = base + "/loader.js";'
            . 'a.parentNode.insertBefore(b, a);'
            . '})(document, ' . wp_json_encode($base_url) . ');';

        // Every render_*_page() method that reaches this already called
        // render_admin_inline_assets() first, which registers the
        // 'odpovidej-admin' script handle this attaches to.
        wp_add_inline_script('odpovidej-admin', $js, 'after');
    }

    private function get_admin_page_url(array $params = [], string $page = 'odpovidej'): string
    {
        $query = array_merge([
            'page' => $page,
        ], $params);

        return add_query_arg($query, admin_url('admin.php'));
    }
}
