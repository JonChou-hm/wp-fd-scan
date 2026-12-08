<?php

declare(strict_types=1);

namespace Maildroppa\Plugin;

if (! defined('ABSPATH')) {
    exit;
}

final class Admin
{
    private const ROOT_PAGE_SLUG = 'maildroppa';

    private const SETTINGS_PAGE_SLUG = 'maildroppa-settings';

    private const HELP_PAGE_SLUG = 'maildroppa-help';

    private const FORMS_PAGE_SLUG = 'maildroppa-forms';

    private const SUBSCRIBERS_PER_PAGE_OPTION = 'maildroppa_subscribers_per_page';

    /**
     * Pages that belong to the Subscribers menu entry and share its tab navigation.
     *
     * @var string[]
     */
    private const SUBSCRIBER_GROUP_PAGE_SLUGS = [
        'maildroppa-subscriber',
        'maildroppa-fields',
        'maildroppa-tags',
        'maildroppa-segments',
    ];

    /**
     * @var string[]
     */
    private const LOCKED_ALLOWED_PAGE_SLUGS = [
        self::ROOT_PAGE_SLUG,
        self::SETTINGS_PAGE_SLUG,
        self::HELP_PAGE_SLUG,
    ];

    /**
     * @var string[]
     */
    private const PLUGIN_PAGE_SLUGS = [
        self::ROOT_PAGE_SLUG,
        'maildroppa-subscriber',
        'maildroppa-fields',
        'maildroppa-tags',
        'maildroppa-segments',
        self::FORMS_PAGE_SLUG,
        'maildroppa-wordpress-form',
        'maildroppa-rss-newsletters',
        self::SETTINGS_PAGE_SLUG,
        self::HELP_PAGE_SLUG,
    ];

    /**
     * @var string[]
     */
    private const CONNECTED_SETTINGS_TABS = ['connection', 'wordpress-users', 'developers', 'data'];

    /**
     * The connection itself is set up on the "Get started" page while the plugin is locked.
     *
     * @var string[]
     */
    private const LOCKED_SETTINGS_TABS = ['developers', 'data'];

    /**
     * @var string[]
     */
    private const FORMS_TABS = ['maildroppa', 'theme'];

    private Settings $settings;

    private Hosted_Signup_Forms $hostedSignupForms;

    private WordPress_User_Event_Settings $wordpressUserEventSettings;

    private WordPress_Event_Deliveries $wordpressEventDeliveries;

    private Account_Webhook_Subscriptions $accountWebhookSubscriptions;

    public function __construct(
        Settings $settings,
        Hosted_Signup_Forms $hostedSignupForms,
        WordPress_User_Event_Settings $wordpressUserEventSettings,
        WordPress_Event_Deliveries $wordpressEventDeliveries,
        Account_Webhook_Subscriptions $accountWebhookSubscriptions
    ) {
        $this->settings = $settings;
        $this->hostedSignupForms = $hostedSignupForms;
        $this->wordpressUserEventSettings = $wordpressUserEventSettings;
        $this->wordpressEventDeliveries = $wordpressEventDeliveries;
        $this->accountWebhookSubscriptions = $accountWebhookSubscriptions;
    }

    public function register(): void
    {
        add_action('admin_init', [$this, 'register_settings']);
        add_action('admin_notices', [$this, 'connection_notice']);
        add_action('admin_post_maildroppa_dismiss_connection_notice', [$this, 'dismiss_connection_notice']);
        add_action('admin_post_maildroppa_setup_complete', [$this, 'complete_setup']);
        add_action('admin_post_maildroppa_disconnect', [$this, 'disconnect']);
        add_action('admin_init', [$this, 'maybe_redirect_locked_plugin_pages']);
        add_action('admin_menu', [$this, 'register_menu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('in_admin_header', [$this, 'render_header']);
        add_filter('admin_body_class', [$this, 'admin_body_class']);
        add_filter('set_screen_option_' . self::SUBSCRIBERS_PER_PAGE_OPTION, [$this, 'save_subscribers_per_page'], 10, 3);
        add_filter('plugin_action_links_' . plugin_basename(MAILDROPPA_PLUGIN_FILE), [$this, 'plugin_action_links']);
        add_filter('parent_file', [$this, 'highlight_menu_parent']);
        add_filter('submenu_file', [$this, 'highlight_submenu_item']);
    }

    public function register_settings(): void
    {
        $this->settings->register();
        $this->wordpressUserEventSettings->register();
    }

    public function register_menu(): void
    {
        if (! $this->settings->has_valid_api_key()) {
            $this->register_locked_menu();

            return;
        }

        add_menu_page(
            __('Maildroppa', 'maildroppa'),
            __('Maildroppa', 'maildroppa'),
            'manage_options',
            self::ROOT_PAGE_SLUG,
            [$this, 'render_subscribers_page'],
            self::menu_icon(),
            58
        );

        $subscribersHook = add_submenu_page(
            self::ROOT_PAGE_SLUG,
            __('Subscribers', 'maildroppa'),
            __('Subscribers', 'maildroppa'),
            'manage_options',
            self::ROOT_PAGE_SLUG,
            [$this, 'render_subscribers_page']
        );

        if (is_string($subscribersHook)) {
            add_action('load-' . $subscribersHook, [$this, 'add_subscribers_screen_options']);
        }

        add_submenu_page(
            self::ROOT_PAGE_SLUG,
            __('Signup Forms', 'maildroppa'),
            __('Signup Forms', 'maildroppa'),
            'manage_options',
            self::FORMS_PAGE_SLUG,
            [$this, 'render_forms_page']
        );

        add_submenu_page(
            self::ROOT_PAGE_SLUG,
            __('RSS Newsletters', 'maildroppa'),
            __('RSS Newsletters', 'maildroppa'),
            'manage_options',
            'maildroppa-rss-newsletters',
            [$this, 'render_rss_newsletters_page']
        );

        add_submenu_page(
            self::ROOT_PAGE_SLUG,
            __('Settings', 'maildroppa'),
            __('Settings', 'maildroppa'),
            'manage_options',
            self::SETTINGS_PAGE_SLUG,
            [$this, 'render_settings_page']
        );

        add_submenu_page(
            self::ROOT_PAGE_SLUG,
            __('Help', 'maildroppa'),
            __('Help', 'maildroppa'),
            'manage_options',
            self::HELP_PAGE_SLUG,
            [$this, 'render_help_page']
        );

        $hiddenPages = [
            'maildroppa-subscriber'     => [__('Subscriber', 'maildroppa'), [$this, 'render_subscriber_page']],
            'maildroppa-fields'         => [__('Fields', 'maildroppa'), [$this, 'render_fields_page']],
            'maildroppa-tags'           => [__('Tags', 'maildroppa'), [$this, 'render_tags_page']],
            'maildroppa-segments'       => [__('Segments', 'maildroppa'), [$this, 'render_segments_page']],
            'maildroppa-wordpress-form' => [__('Theme-styled form', 'maildroppa'), [$this, 'render_wordpress_form_page']],
        ];

        foreach ($hiddenPages as $pageSlug => [$title, $callback]) {
            add_submenu_page(self::ROOT_PAGE_SLUG, $title, $title, 'manage_options', $pageSlug, $callback);
        }

        $this->hide_submenu_entries(array_keys($hiddenPages));
    }

    /**
     * Hidden pages stay registered under the Maildroppa menu so WordPress opens and highlights it on those pages;
     * the core "hidden" class keeps them out of the sidebar list.
     *
     * @param string[] $pageSlugs
     */
    private function hide_submenu_entries(array $pageSlugs): void
    {
        global $submenu;

        foreach ($submenu[self::ROOT_PAGE_SLUG] ?? [] as $index => $entry) {
            if (in_array($entry[2], $pageSlugs, true)) {
                // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Adds the core CSS class to an entry this plugin registered.
                $submenu[self::ROOT_PAGE_SLUG][$index][4] = 'hidden';
            }
        }
    }

    private function register_locked_menu(): void
    {
        add_menu_page(
            __('Maildroppa', 'maildroppa'),
            __('Maildroppa', 'maildroppa'),
            'manage_options',
            self::ROOT_PAGE_SLUG,
            [$this, 'render_setup_page'],
            self::menu_icon(),
            58
        );

        add_submenu_page(
            self::ROOT_PAGE_SLUG,
            __('Get started', 'maildroppa'),
            __('Get started', 'maildroppa'),
            'manage_options',
            self::ROOT_PAGE_SLUG,
            [$this, 'render_setup_page']
        );

        add_submenu_page(
            self::ROOT_PAGE_SLUG,
            __('Settings', 'maildroppa'),
            __('Settings', 'maildroppa'),
            'manage_options',
            self::SETTINGS_PAGE_SLUG,
            [$this, 'render_settings_page']
        );

        add_submenu_page(
            self::ROOT_PAGE_SLUG,
            __('Help', 'maildroppa'),
            __('Help', 'maildroppa'),
            'manage_options',
            self::HELP_PAGE_SLUG,
            [$this, 'render_help_page']
        );

        foreach (array_diff(self::PLUGIN_PAGE_SLUGS, self::LOCKED_ALLOWED_PAGE_SLUGS) as $pageSlug) {
            add_submenu_page(
                '',
                __('Maildroppa', 'maildroppa'),
                __('Maildroppa', 'maildroppa'),
                'manage_options',
                $pageSlug,
                [$this, 'render_setup_page']
            );
        }
    }

    public function add_subscribers_screen_options(): void
    {
        add_screen_option('per_page', [
            'label'   => __('Subscribers per page', 'maildroppa'),
            'default' => 20,
            'option'  => self::SUBSCRIBERS_PER_PAGE_OPTION,
        ]);
    }

    /**
     * @param mixed $screenOption
     * @param mixed $value
     * @return mixed
     */
    public function save_subscribers_per_page($screenOption, string $option, $value)
    {
        return max(1, min(100, absint($value)));
    }

    public function enqueue_assets(string $hook): void
    {
        wp_enqueue_style(
            'maildroppa-admin-menu',
            MAILDROPPA_PLUGIN_URL . 'assets/css/admin-menu.css',
            [],
            MAILDROPPA_VERSION . '.' . filemtime(MAILDROPPA_PLUGIN_DIR . 'assets/css/admin-menu.css')
        );

        if (strpos($hook, 'maildroppa') === false) {
            return;
        }

        $isConnected = $this->settings->has_valid_api_key();

        wp_enqueue_style(
            'maildroppa-admin',
            MAILDROPPA_PLUGIN_URL . 'assets/css/admin.css',
            [],
            MAILDROPPA_VERSION . '.' . filemtime(MAILDROPPA_PLUGIN_DIR . 'assets/css/admin.css')
        );

        foreach (['subscribers', 'audience', 'forms', 'rss', 'settings'] as $area) {
            $stylesheet = 'assets/css/admin-' . $area . '.css';
            wp_enqueue_style(
                'maildroppa-admin-' . $area,
                MAILDROPPA_PLUGIN_URL . $stylesheet,
                ['maildroppa-admin'],
                MAILDROPPA_VERSION . '.' . filemtime(MAILDROPPA_PLUGIN_DIR . $stylesheet)
            );
        }

        wp_enqueue_script(
            'maildroppa-admin',
            MAILDROPPA_PLUGIN_URL . 'assets/js/admin.js',
            ['wp-api-fetch', 'wp-i18n'],
            MAILDROPPA_VERSION . '.' . filemtime(MAILDROPPA_PLUGIN_DIR . 'assets/js/admin.js'),
            true
        );
        Translations::register_script('maildroppa-admin', 'assets/js/admin.js');

        if (strpos($hook, 'maildroppa-rss-newsletters') !== false) {
            wp_enqueue_script(
                'maildroppa-rss-newsletters',
                MAILDROPPA_PLUGIN_URL . 'assets/js/admin-rss-newsletters.js',
                ['wp-api-fetch', 'wp-i18n'],
                MAILDROPPA_VERSION . '.' . filemtime(MAILDROPPA_PLUGIN_DIR . 'assets/js/admin-rss-newsletters.js'),
                true
            );
            Translations::register_script('maildroppa-rss-newsletters', 'assets/js/admin-rss-newsletters.js');
        }

        if ($this->current_page_slug() === self::ROOT_PAGE_SLUG && $isConnected) {
            wp_enqueue_style('maildroppa-report', MAILDROPPA_PLUGIN_URL . 'assets/css/admin-report.css',
                ['maildroppa-admin'], MAILDROPPA_VERSION . '.' . filemtime(MAILDROPPA_PLUGIN_DIR . 'assets/css/admin-report.css'));
            wp_enqueue_script('maildroppa-report', MAILDROPPA_PLUGIN_URL . 'assets/js/admin-report.js',
                ['maildroppa-admin', 'wp-api-fetch'], MAILDROPPA_VERSION . '.' . filemtime(MAILDROPPA_PLUGIN_DIR . 'assets/js/admin-report.js'), true);
        }

        $subscribersPerPage = (int) get_user_option(self::SUBSCRIBERS_PER_PAGE_OPTION);

        wp_localize_script('maildroppa-admin', 'maildroppaAdminConfig', [
            'restBase'           => esc_url_raw(rest_url('maildroppa/v1')),
            'formPreviewUrl' => current_user_can('manage_options') ? Form_Preview::base_url() : '',
            'nonce'              => wp_create_nonce('wp_rest'),
            'apiConfigured'      => $isConnected ? '1' : '0',
            'userLocale'         => str_replace('_', '-', get_user_locale()),
            'siteTimeZone'       => wp_timezone_string(),
            'siteUrl'            => esc_url_raw(home_url('/')),
            'siteFeedUrl'        => esc_url_raw(get_feed_link()),
            'apiBaseUrl'         => $this->settings->get_api_base_url(),
            'publicFormBaseUrl'  => $this->settings->get_public_form_base_url(),
            'appBaseUrl'         => $this->settings->get_app_base_url(),
            'globalFormIds'      => $this->settings->get_global_form_ids(),
            'subscribersPerPage' => $subscribersPerPage > 0 ? min(100, $subscribersPerPage) : 20,
            'pageUrls'           => [
                'subscribers'        => admin_url('admin.php?page=maildroppa'),
                'subscriber'         => admin_url('admin.php?page=maildroppa-subscriber'),
                'fields'             => admin_url('admin.php?page=maildroppa-fields'),
                'tags'               => admin_url('admin.php?page=maildroppa-tags'),
                'segments'           => admin_url('admin.php?page=maildroppa-segments'),
                'forms'              => admin_url('admin.php?page=' . self::FORMS_PAGE_SLUG),
                'themeForms'         => admin_url('admin.php?page=' . self::FORMS_PAGE_SLUG . '&tab=theme'),
                'wordpressFormEdit'  => admin_url('admin.php?page=maildroppa-wordpress-form'),
                'rssNewsletters'     => admin_url('admin.php?page=maildroppa-rss-newsletters'),
                'connection'         => $isConnected ? self::settings_tab_url('connection') : admin_url('admin.php?page=' . self::ROOT_PAGE_SLUG),
                'settingsUsers'      => self::settings_tab_url('wordpress-users'),
                'settingsDevelopers' => self::settings_tab_url('developers'),
                'settingsData'       => self::settings_tab_url('data'),
                'help'               => admin_url('admin.php?page=' . self::HELP_PAGE_SLUG),
            ],
        ]);
    }

    public function admin_body_class(string $classes): string
    {
        if (! $this->is_plugin_page()) {
            return $classes;
        }

        return $classes . ' maildroppa-admin-page';
    }

    /**
     * Renders the Maildroppa bar above WordPress notices and screen options on every plugin page.
     */
    public function render_header(): void
    {
        if (! $this->is_plugin_page() || ! current_user_can('manage_options')) {
            return;
        }

        $isConnected = $this->settings->has_valid_api_key();
        $homeUrl = admin_url('admin.php?page=' . self::ROOT_PAGE_SLUG);
        $appUrl = $this->settings->get_app_base_url();
        $helpUrl = admin_url('admin.php?page=' . self::HELP_PAGE_SLUG);
        include MAILDROPPA_PLUGIN_DIR . 'templates/partials/admin-header.php';
    }

    public function highlight_menu_parent(string $parentFile): string
    {
        return $this->is_plugin_page() ? self::ROOT_PAGE_SLUG : $parentFile;
    }

    public function highlight_submenu_item(?string $submenuFile): ?string
    {
        $page = $this->current_page_slug();

        if (in_array($page, self::SUBSCRIBER_GROUP_PAGE_SLUGS, true)) {
            return self::ROOT_PAGE_SLUG;
        }

        if ($page === 'maildroppa-wordpress-form') {
            return self::FORMS_PAGE_SLUG;
        }

        return $submenuFile;
    }

    /**
     * @param string[] $links
     * @return string[]
     */
    public function plugin_action_links(array $links): array
    {
        $isConnected = $this->settings->has_valid_api_key();
        $url = $isConnected ? self::settings_tab_url('connection') : admin_url('admin.php?page=' . self::ROOT_PAGE_SLUG);
        $label = $isConnected ? __('Settings', 'maildroppa') : __('Connect Maildroppa', 'maildroppa');

        array_unshift($links, '<a href="' . esc_url($url) . '">' . esc_html($label) . '</a>');

        return $links;
    }

    public function connection_notice(): void
    {
        $screen = get_current_screen();
        if ($screen === null || $screen->id !== 'plugins' || ! current_user_can('manage_options')
            || $this->settings->has_valid_api_key() || get_user_meta(get_current_user_id(), 'maildroppa_connection_notice_dismissed', true)) {
            return;
        }
        echo '<div class="notice notice-info"><p><a href="' . esc_url(admin_url('admin.php?page=maildroppa')) . '">'
            . esc_html__('Connect Maildroppa to start collecting subscribers', 'maildroppa') . '</a></p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('maildroppa_dismiss_connection_notice');
        echo '<input type="hidden" name="action" value="maildroppa_dismiss_connection_notice" />';
        echo '<p><button class="button-link" type="submit">' . esc_html__('Dismiss', 'maildroppa') . '</button></p></form></div>';
    }

    public function dismiss_connection_notice(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission for this action.', 'maildroppa'), '', ['response' => 403]);
        }
        check_admin_referer('maildroppa_dismiss_connection_notice');
        update_user_meta(get_current_user_id(), 'maildroppa_connection_notice_dismissed', true);
        wp_safe_redirect(admin_url('plugins.php'));
        exit;
    }

    public function setup_pending(): bool
    {
        $state = get_option('maildroppa_setup_state', []);
        return ($state['accountIdentity'] ?? '') === $this->settings->account_identity()
            && in_array($state['step'] ?? '', ['form', 'placement', 'test', 'extras'], true)
            && ! ($state['paused'] ?? false);
    }

    public function complete_setup(): void
    {
        if (! current_user_can('manage_options') || ! $this->settings->has_valid_api_key()) {
            wp_die(esc_html__('You do not have permission for this action.', 'maildroppa'), '', ['response' => 403]);
        }
        check_admin_referer('maildroppa_setup_complete');
        $command = isset($_POST['setupCommand']) ? sanitize_key(wp_unslash($_POST['setupCommand'])) : '';
        $state = get_option('maildroppa_setup_state', []);
        $steps = ['form', 'placement', 'test', 'extras'];
        if (($state['accountIdentity'] ?? '') !== $this->settings->account_identity() || ($state['step'] ?? '') === 'done') {
            $state = ['accountIdentity' => $this->settings->account_identity(), 'step' => 'form', 'completedAt' => ''];
        }
        $stepIndex = array_search($state['step'], $steps, true);
        if ($stepIndex === false) {
            wp_die(esc_html__('Invalid setup step.', 'maildroppa'), '', ['response' => 400]);
        }
        if ($command === 'start') {
            $state['paused'] = false;
        } elseif ($command === 'later') {
            $state['paused'] = true;
        } elseif ($command === 'back' && $stepIndex > 0) {
            $state['step'] = $steps[$stepIndex - 1];
        } elseif ($command === 'next') {
            if ($state['step'] === 'form') {
                $formId = isset($_POST['setupFormId']) ? sanitize_text_field(wp_unslash($_POST['setupFormId'])) : '';
                $forms = $this->hostedSignupForms->all();
                $selected = array_values(array_filter($forms, static fn (array $form): bool => $form['id'] === $formId && $form['status'] === 'ACTIVE'));
                if ($selected === []) {
                    wp_die(esc_html__('Choose an active signup form first.', 'maildroppa'), '', ['response' => 400]);
                }
                $state['formId'] = $formId;
            } elseif (in_array($state['step'], ['placement', 'test'], true) && ! isset($_POST['setupConfirmed'])) {
                wp_die(esc_html__('Confirm this step before continuing.', 'maildroppa'), '', ['response' => 400]);
            }
            $state['step'] = $steps[$stepIndex + 1] ?? 'done';
            if ($state['step'] === 'done') {
                $state['completedAt'] = gmdate('c');
            }
        } else {
            wp_die(esc_html__('Invalid setup step.', 'maildroppa'), '', ['response' => 400]);
        }
        update_option('maildroppa_setup_state', $state, false);
        wp_safe_redirect(admin_url('admin.php?page=' . ($state['step'] === 'done' ? 'maildroppa&setup=done' : 'maildroppa-forms')));
        exit;
    }

    public function render_setup_page(): void
    {
        $settings = $this->settings;
        include MAILDROPPA_PLUGIN_DIR . 'templates/admin-setup.php';
    }

    public function render_subscribers_page(): void
    {
        $subscriberGroupTab = 'subscribers';
        include MAILDROPPA_PLUGIN_DIR . 'templates/admin-subscribers.php';
    }

    public function render_subscriber_page(): void
    {
        include MAILDROPPA_PLUGIN_DIR . 'templates/admin-subscriber.php';
    }

    public function render_fields_page(): void
    {
        $subscriberGroupTab = 'fields';
        include MAILDROPPA_PLUGIN_DIR . 'templates/admin-fields.php';
    }

    public function render_tags_page(): void
    {
        $subscriberGroupTab = 'tags';
        include MAILDROPPA_PLUGIN_DIR . 'templates/admin-tags.php';
    }

    public function render_segments_page(): void
    {
        $subscriberGroupTab = 'segments';
        include MAILDROPPA_PLUGIN_DIR . 'templates/admin-segments.php';
    }

    public function render_forms_page(): void
    {
        $settings = $this->settings;
        $formsTab = $this->current_tab(self::FORMS_TABS);
        $formsTabs = [
            'maildroppa' => [__('Maildroppa forms', 'maildroppa'), admin_url('admin.php?page=' . self::FORMS_PAGE_SLUG)],
            'theme'      => [__('Theme-styled forms', 'maildroppa'), admin_url('admin.php?page=' . self::FORMS_PAGE_SLUG . '&tab=theme')],
        ];
        include MAILDROPPA_PLUGIN_DIR . 'templates/admin-forms.php';
    }

    public function render_wordpress_form_page(): void
    {
        include MAILDROPPA_PLUGIN_DIR . 'templates/admin-wordpress-form-edit.php';
    }

    public function render_rss_newsletters_page(): void
    {
        include MAILDROPPA_PLUGIN_DIR . 'templates/admin-rss-newsletters.php';
    }

    public function render_settings_page(): void
    {
        $isConnected = $this->settings->has_valid_api_key();
        $availableTabs = $isConnected ? self::CONNECTED_SETTINGS_TABS : self::LOCKED_SETTINGS_TABS;
        if (WooCommerce_Connection::available() || get_option(WooCommerce_Connection::OPTION_KEY, []) !== []) {
            $availableTabs[] = 'woocommerce';
        }
        $settingsTab = $this->current_tab($availableTabs);
        $tabLabels = [
            'connection'      => __('Connection', 'maildroppa'),
            'wordpress-users' => __('WordPress users', 'maildroppa'),
            'developers'      => __('Developers', 'maildroppa'),
            'data'            => __('Data & uninstall', 'maildroppa'),
            'woocommerce'     => __('WooCommerce', 'maildroppa'),
        ];
        $settingsTabs = [];
        foreach ($availableTabs as $tab) {
            $settingsTabs[$tab] = [$tabLabels[$tab], self::settings_tab_url($tab)];
        }

        $settings = $this->settings;
        $wordpressUserEventSettings = $this->wordpressUserEventSettings;
        $wordpressEventDeliveryCounts = $this->wordpressEventDeliveries->counts();
        $undeliveredWordPressUserEvent = get_option(WordPress_User_Events::UNDELIVERED_EVENT_OPTION_KEY, null);
        if (! is_array($undeliveredWordPressUserEvent)) {
            $undeliveredWordPressUserEvent = null;
        }
        $accountWebhookSubscriptions = $this->accountWebhookSubscriptions;
        $accountWebhookReconciliationCount = count($this->accountWebhookSubscriptions->reconciliation_items());
        include MAILDROPPA_PLUGIN_DIR . 'templates/admin-settings.php';
    }

    public function render_help_page(): void
    {
        $affiliateUrl = untrailingslashit($this->settings->get_app_base_url()) . '/settings/affiliate';
        include MAILDROPPA_PLUGIN_DIR . 'templates/admin-help.php';
    }

    public function disconnect(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('Missing capability.', 'maildroppa'), 403);
        }

        if (! isset($_POST['maildroppa_disconnect_nonce'])) {
            wp_die(esc_html__('Invalid request.', 'maildroppa'), 403);
        }
        check_admin_referer('maildroppa_reset_api_key', 'maildroppa_disconnect_nonce');

        $this->settings->clear_api_key();

        wp_safe_redirect(add_query_arg('maildroppa_api_key_reset', '1', admin_url('admin.php?page=' . self::ROOT_PAGE_SLUG)));
        exit;
    }

    public function maybe_redirect_locked_plugin_pages(): void
    {
        if ($this->settings->has_valid_api_key()) {
            return;
        }

        $page = $this->current_page_slug();

        if ($page === '' || ! in_array($page, self::PLUGIN_PAGE_SLUGS, true)) {
            return;
        }

        if (in_array($page, self::LOCKED_ALLOWED_PAGE_SLUGS, true)) {
            return;
        }

        wp_safe_redirect(admin_url('admin.php?page=' . self::ROOT_PAGE_SLUG));
        exit;
    }

    public static function settings_tab_url(string $tab): string
    {
        return admin_url('admin.php?page=' . self::SETTINGS_PAGE_SLUG . '&tab=' . $tab);
    }

    /**
     * Paper plane from the Maildroppa logo; WordPress recolors it to match the admin color scheme.
     */
    private static function menu_icon(): string
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">'
            . '<path fill="black" d="M19.6 0.4 0.4 8.3l5.8 2.3 10-7.3-8.1 8.3v6.2l3.2-3.9 4.6 3z"/>'
            . '</svg>';

        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- WordPress expects menu icons as base64 data URIs.
        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    private function is_plugin_page(): bool
    {
        return in_array($this->current_page_slug(), self::PLUGIN_PAGE_SLUGS, true);
    }

    /**
     * @param string[] $availableTabs
     */
    private function current_tab(array $availableTabs): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin tab routing.
        $tab = isset($_GET['tab']) && is_string($_GET['tab']) ? sanitize_key(wp_unslash((string) $_GET['tab'])) : '';

        return in_array($tab, $availableTabs, true) ? $tab : $availableTabs[0];
    }

    private function current_page_slug(): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page routing.
        if ((! isset($_GET['page']) || ! is_string($_GET['page']))) {
            return '';
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page routing.
        return sanitize_key(wp_unslash((string) $_GET['page']));
    }
}
