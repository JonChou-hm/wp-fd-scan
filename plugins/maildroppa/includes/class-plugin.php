<?php

declare(strict_types=1);

namespace Maildroppa\Plugin;

if (! defined('ABSPATH')) {
    exit;
}

final class Plugin
{
    private static ?self $instance = null;

    private bool $initialized = false;

    private Settings $settings;

    private Api_Client $apiClient;

    private Hosted_Signup_Forms $hostedSignupForms;

    private WordPress_Signup_Forms $wordpressSignupForms;

    private WordPress_User_Event_Settings $wordpressUserEventSettings;

    private WordPress_Event_Deliveries $wordpressEventDeliveries;

    private WordPress_User_Events $wordpressUserEvents;

    private Account_Webhook_Subscriptions $accountWebhookSubscriptions;

    private Account_Webhook_Events $accountWebhookEvents;

    private Account_Webhook_Receiver $accountWebhookReceiver;

    private Integration_Rest $integrationRest;

    private Rest_Controller $restController;

    private Shortcode $shortcode;

    private Block $block;

    private Admin $admin;

    private function __construct()
    {
    }

    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    public static function activate(bool $networkWide = false): void
    {
        if (! Settings::encryption_available()) {
            wp_die(
                esc_html__('Maildroppa requires the PHP OpenSSL extension to protect API keys and webhook secrets.', 'maildroppa'),
                esc_html__('Maildroppa cannot be activated', 'maildroppa'),
                ['back_link' => true]
            );
        }

        if ($networkWide && is_multisite()) {
            foreach (get_sites(['network_id' => get_current_network_id(), 'fields' => 'ids', 'number' => 0]) as $siteId) {
                switch_to_blog((int) $siteId);
                try {
                    self::install_site();
                } finally {
                    restore_current_blog();
                }
            }
            return;
        }

        self::install_site();
    }

    public static function initialize_site(\WP_Site $site): void
    {
        if (! wp_is_site_initialized($site)) {
            return;
        }

        $networkPlugins = get_network_option((int) $site->site_id, 'active_sitewide_plugins', []);
        if (! isset($networkPlugins[plugin_basename(MAILDROPPA_PLUGIN_FILE)])) {
            return;
        }

        switch_to_blog((int) $site->blog_id);
        try {
            self::install_site();
        } finally {
            restore_current_blog();
        }
    }

    private static function install_site(): void
    {
        Settings::ensure_defaults();
        WordPress_Event_Deliveries::install();
        Account_Webhook_Events::install();
        WooCommerce_Checkouts::resume_pending();
        WooCommerce_Connection::schedule_revocation_expiries();
        if (! wp_next_scheduled(WordPress_Event_Deliveries::CRON_HOOK)) {
            wp_schedule_single_event(time() + 1, WordPress_Event_Deliveries::CRON_HOOK);
        }
    }

    public static function deactivate(bool $networkWide = false): void
    {
        if ($networkWide && is_multisite()) {
            foreach (get_sites(['network_id' => get_current_network_id(), 'fields' => 'ids', 'number' => 0]) as $siteId) {
                switch_to_blog((int) $siteId);
                try {
                    self::deactivate(false);
                } finally {
                    restore_current_blog();
                }
            }
            return;
        }
        wp_clear_scheduled_hook(WordPress_Event_Deliveries::CRON_HOOK);
        wp_clear_scheduled_hook(WordPress_Event_Deliveries::RETENTION_CRON_HOOK);
        wp_clear_scheduled_hook(Account_Webhook_Events::RETENTION_CRON_HOOK);
        wp_clear_scheduled_hook(Hosted_Signup_Forms::REFRESH_CRON_HOOK);
        wp_clear_scheduled_hook(WooCommerce_Connection::CRON_HOOK);
        wp_unschedule_hook(WooCommerce_Checkouts::CRON_HOOK);
        wp_unschedule_hook(WooCommerce_Connection::REVOCATION_EXPIRY_HOOK);
    }

    public function init(): void
    {
        if ($this->initialized) {
            return;
        }

        Settings::ensure_defaults();
        $this->settings            = new Settings();
        $this->apiClient           = new Api_Client($this->settings);
        $this->hostedSignupForms   = new Hosted_Signup_Forms($this->apiClient);
        $this->wordpressSignupForms = new WordPress_Signup_Forms();
        $this->wordpressUserEventSettings = new WordPress_User_Event_Settings();
        $this->wordpressEventDeliveries = new WordPress_Event_Deliveries($this->apiClient, $this->settings);
        $this->wordpressUserEvents = new WordPress_User_Events(
            $this->wordpressUserEventSettings,
            $this->wordpressEventDeliveries
        );
        $this->accountWebhookSubscriptions = new Account_Webhook_Subscriptions($this->apiClient);
        $this->accountWebhookEvents = new Account_Webhook_Events();
        $this->accountWebhookReceiver = new Account_Webhook_Receiver(
            $this->accountWebhookSubscriptions,
            $this->accountWebhookEvents
        );
        $this->integrationRest = new Integration_Rest(
            $this->settings,
            $this->accountWebhookSubscriptions,
            $this->accountWebhookReceiver,
            $this->wordpressEventDeliveries
        );
        $this->restController      = new Rest_Controller(
            $this->apiClient,
            $this->settings,
            new Subscriber_Report($this->apiClient, $this->settings),
            $this->hostedSignupForms,
            $this->wordpressSignupForms
        );
        (new Form_Preview($this->settings))->register();
        $this->shortcode           = new Shortcode($this->settings, $this->hostedSignupForms, $this->wordpressSignupForms);
        $this->block               = new Block($this->shortcode, $this->hostedSignupForms, $this->wordpressSignupForms);
        Signup_Form_Widget::configure($this->hostedSignupForms, $this->shortcode);
        $this->admin               = new Admin(
            $this->settings,
            $this->hostedSignupForms,
            $this->wordpressUserEventSettings,
            $this->wordpressEventDeliveries,
            $this->accountWebhookSubscriptions
        );

        add_action('init', static function (): void {
            // Bundled ZIP translations remain available before WordPress.org language packs are approved.
            // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- Registers bundled catalogs on init for direct ZIP installs without a language pack.
            load_plugin_textdomain('maildroppa', false, dirname(plugin_basename(MAILDROPPA_PLUGIN_FILE)) . '/languages');
        }, 0);
        add_action('admin_init', [$this, 'register_privacy_policy_content']);
        WordPress_Event_Deliveries::ensure_installed();
        if (is_admin() || wp_doing_cron()) {
            // Re-arms delivery after lost cron events without querying the queue on every public request.
            $this->wordpressEventDeliveries->schedule_pending();
        }
        Account_Webhook_Events::ensure_installed();
        $this->hostedSignupForms->register();
        $this->restController->register();
        (new Form_Display_Rules($this->hostedSignupForms))->register([$this->restController, 'can_manage']);
        (new Website_Signups($this->settings, $this->apiClient, $this->hostedSignupForms))->register([$this->restController, 'can_manage']);
        foreach ([WordPress_Event_Deliveries::CRON_HOOK, WordPress_Event_Deliveries::RETENTION_CRON_HOOK, Hosted_Signup_Forms::REFRESH_CRON_HOOK, Account_Webhook_Events::RETENTION_CRON_HOOK] as $cronHook) {
            add_action($cronHook, [System_Details::class, 'record_cron_run']);
        }
        $this->integrationRest->register();
        $this->wordpressUserEvents->register();
        (new Contact_Form_Signups($this->apiClient, $this->settings, $this->wordpressEventDeliveries))->register();
        (new WPForms_Signups($this->apiClient, $this->settings, $this->wordpressEventDeliveries))->register();
        $shopConnection = new WooCommerce_Connection($this->settings);
        $checkouts = new WooCommerce_Checkouts($shopConnection);
        $shopPrivacy = new WooCommerce_Privacy($shopConnection, $checkouts, $this->wordpressEventDeliveries);
        add_action(WooCommerce_Connection::REVOCATION_EXPIRY_HOOK, [WooCommerce_Connection::class, 'expire_revocation'], 10, 2);
        if (WooCommerce_Connection::available() || get_option(WooCommerce_Connection::OPTION_KEY, []) !== []) {
            $shopConnection->register();
            $checkouts->register();
            $shopPrivacy->register();
            (new WooCommerce_Stock_Notices($shopConnection))->register();
            (new WooCommerce_Signups($shopConnection, $this->wordpressEventDeliveries, $this->apiClient, $this->settings))->register();
        }
        if (WooCommerce_Checkouts::storage_installed()) {
            $checkouts->register_stored_data();
            $shopPrivacy->register_stored_data();
        }
        add_action(Account_Webhook_Events::RETENTION_CRON_HOOK, [$this->accountWebhookEvents, 'prune']);
        add_action(WordPress_Event_Deliveries::RETENTION_CRON_HOOK, [$this->wordpressEventDeliveries, 'prune_failed']);
        add_filter('wp_privacy_personal_data_exporters', [$this, 'register_personal_data_exporters']);
        add_filter('wp_privacy_personal_data_erasers', [$this, 'register_personal_data_erasers']);
        $this->shortcode->register();
        $this->block->register();
        add_action('widgets_init', static function (): void {
            register_widget(Signup_Form_Widget::class);
        });
        $this->admin->register();

        $this->initialized = true;
    }

    /**
     * @param array<string,array<string,mixed>> $exporters
     * @return array<string,array<string,mixed>>
     */
    public function register_personal_data_exporters(array $exporters): array
    {
        $exporters['maildroppa-wordpress-events'] = [
            'exporter_friendly_name' => __('Maildroppa WordPress event deliveries', 'maildroppa'),
            'callback'               => [$this->wordpressEventDeliveries, 'export_personal_data'],
        ];

        return $exporters;
    }

    /**
     * @param array<string,array<string,mixed>> $erasers
     * @return array<string,array<string,mixed>>
     */
    public function register_personal_data_erasers(array $erasers): array
    {
        $erasers['maildroppa-wordpress-events'] = [
            'eraser_friendly_name' => __('Maildroppa WordPress event deliveries', 'maildroppa'),
            'callback'             => [$this->wordpressEventDeliveries, 'erase_personal_data'],
        ];

        return $erasers;
    }

    public function register_privacy_policy_content(): void
    {
        if (! function_exists('wp_add_privacy_policy_content')) {
            return;
        }

        $apiBaseUrl        = esc_url($this->settings->get_api_base_url());
        $supportUrl        = esc_url($this->settings->get_api_base_url() . '/contact');
        $formLoaderUrl     = esc_url($this->settings->get_public_form_loader_url());
        $content           = implode("\n", [
            '<p>' . esc_html__('Maildroppa connects this WordPress site to the Maildroppa email marketing service. It can process personal data when administrators manage lists, forms, subscribers, and support requests in WordPress, and when visitors use Maildroppa signup forms on the public site.', 'maildroppa') . '</p>',
            '<h3>' . esc_html__('What the plugin stores in WordPress', 'maildroppa') . '</h3>',
            '<ul>',
            '<li>' . esc_html__('The plugin stores its Maildroppa settings in WordPress, including the encrypted API key, selected global hosted form IDs, hosted form metadata cache, enabled WordPress user events, and explicitly selected user properties.', 'maildroppa') . '</li>',
            '<li>' . esc_html__('Enabled WordPress user events are stored in a local delivery queue until Maildroppa accepts them or the bounded delivery attempts fail. Pending deliveries expire 30 days after creation. Failed records contain the affected email address and selected properties and become eligible for deletion 30 days after failure. Daily cleanup requires WP-Cron while the plugin is active; missed runs delay deletion. Event-specific Maildroppa webhook signing secrets are encrypted in WordPress, and accepted webhook event IDs are retained locally for replay protection.', 'maildroppa') . '</li>',
            '<li>' . esc_html__('The plugin does not create its own subscriber database in WordPress. Newsletter signup data is forwarded to Maildroppa for processing.', 'maildroppa') . '</li>',
            '<li>' . esc_html__('Contact Form 7 forwards only agreed, mapped signup fields, topics and consent after successful contact delivery. Signup payloads expire after 24 hours or eight attempts; successful deliveries are removed. Failed delivery records retain email addresses for 30 days. Cleanup requires WP-Cron.', 'maildroppa') . '</li>',
            '<li>' . esc_html__('WPForms uses the same newsletter signup queue and retention periods as Contact Form 7.', 'maildroppa') . '</li>',
            '<li>' . esc_html__('WooCommerce uses the same newsletter signup queue and retention periods as Contact Form 7.', 'maildroppa') . '</li>',
            '</ul>',
            '<h3>' . esc_html__('When data is sent to external services', 'maildroppa') . '</h3>',
            '<ul>',
            '<li>' . sprintf(
                /* translators: %s: Maildroppa API endpoint URL. */
                esc_html__('Administrator actions and connection checks send the configured Maildroppa API key to the Maildroppa API endpoint configured for this site: %s. Depending on the selected action, the request can also contain resource IDs, subscriber email addresses, names, statuses, custom field values, tag assignments, field, tag, or segment definitions, segment expressions, search or filter criteria, and pagination parameters.', 'maildroppa'),
                '<code>' . $apiBaseUrl . '</code>'
            ) . '</li>',
            '<li>' . sprintf(
                /* translators: %s: Maildroppa support endpoint URL. */
                esc_html__('Support requests sent from the plugin forward the administrator name, email address, and support message to Maildroppa at %s so Maildroppa can answer the request.', 'maildroppa'),
                '<code>' . $supportUrl . '</code>'
            ) . '</li>',
            '<li>' . sprintf(
                /* translators: %s: Maildroppa hosted form loader URL. */
                esc_html__('Hosted Maildroppa forms load executable JavaScript from %s and styles from the same service. The visitor browser then requests the selected form definition from the Maildroppa API using the form ID and a SHA-256 fingerprint derived from screen size, browser name and major version, and operating-system name and version.', 'maildroppa'),
                '<code>' . $formLoaderUrl . '</code>'
            ) . '</li>',
            '<li>' . esc_html__('Native WordPress forms use HTML and styles delivered by this plugin, then request the current form definition, visitor-specific agreement, subscription topics, and legal links from the Maildroppa API using the same browser fingerprint. Hosted forms load their rendering script and styles from Maildroppa. Both form types submit the form ID, email address and other configured field values, displayed topic IDs and labels, selected topic IDs, the agreement ID when consent is required, and the fingerprint directly from the visitor browser to Maildroppa. Normal HTTPS request data, including the visitor IP address, user agent, and any referrer information the browser permits, also reaches Maildroppa.', 'maildroppa') . ' ' . esc_html__('If Web Crypto is unavailable or fails, a shorter non-cryptographic hash is used instead.', 'maildroppa') . '</li>',
            '<li>' . esc_html__('When an administrator opens or manages RSS newsletters, the WordPress server requests newsletter data, subscription topics, and sender-profile delivery status from the Maildroppa API. Feed previews send the entered public feed URL. Creating or editing a newsletter sends its name, source, site, and feed URLs, feed title, delivery schedule or threshold, selected segment, sender-profile and topic IDs, subject, email content, item limit, and approval policy. Status, feed-check, test-email, and archive actions send the selected newsletter ID.', 'maildroppa') . ' ' . esc_html__('Issue history, release and cancellation requests also send the newsletter ID and, where applicable, the issue ID.', 'maildroppa') . '</li>',
            '<li>' . esc_html__('If WordPress user events are explicitly enabled, the plugin sends the event name, user email address, occurrence time, stable idempotency key, and only the profile properties selected by an administrator to Maildroppa. These events do not include contact-creation consent and do not create new Maildroppa contacts.', 'maildroppa') . '</li>',
            '<li>' . esc_html__('If Maildroppa events in WordPress are explicitly enabled, the plugin registers the public WordPress receiver URL and selected event name with Maildroppa. Maildroppa then sends signed subscriber or tag event data to that receiver when the selected account event occurs.', 'maildroppa') . '</li>',
            '</ul>',
            '<p>' . esc_html__('Connected admin pages request account details and reports. Requests include the home URL and software versions. Form metadata refreshes in the background.', 'maildroppa') . '</p>',
            '<p>' . esc_html__('Optional support diagnostics contain software versions, cron and key-validation status, but no API key. Manual double opt-in sends consent text, administrator ID and time and may send a confirmation email.', 'maildroppa') . '</p>',
            '<p>' . esc_html__('Form views store IP address, form ID and fingerprint until the following day to count unique views. Hosted forms require Web Crypto, use localStorage and load media from static.maildroppa.com, YouTube, Vimeo or configured providers.', 'maildroppa') . '</p>',
            '<p>' . esc_html__('Hosted previews load md-form-preview.js and index.css. RSS previews load external media; Maildroppa servers fetch feeds. Configuration can replace service URLs. Failed queue markers retain user IDs for 30 days.', 'maildroppa') . '</p>',
            '<h3>' . esc_html__('Retention and rights', 'maildroppa') . '</h3>',
            '<p>' . esc_html__('Settings remain in WordPress until an administrator changes or removes them. Pending WordPress event deliveries expire after 30 days. Failed deliveries become eligible for deletion after a further 30 days and participate in the WordPress personal-data export and erasure tools. Completed webhook event IDs become eligible for deletion after 90 days. Daily cleanup requires WP-Cron while the plugin is active; missed runs delay deletion. Subscriber data, automation events, support requests, and other records sent to Maildroppa are stored and managed by the site operator in Maildroppa and are subject to Maildroppa\'s retention, export, correction, and deletion processes.', 'maildroppa') . '</p>',
            '<p>' . esc_html__('Administrators can register the site URL, form names and identifiers with Maildroppa to attribute future signups. Registered forms send a placement identifier with signups. Reports show signup email addresses, times and confirmation status. Creating a standard form sends its name and a request identifier.', 'maildroppa') . '</p>',
            '<p>' . esc_html__('If you use Maildroppa on your site, describe in your own privacy policy how long you keep newsletter and support data, who can access it, and how people can request access, correction, export, or deletion.', 'maildroppa') . '</p>',
            sprintf(
                '<p>%s <a href="%s" target="_blank" rel="noopener noreferrer">%s</a><br />%s <a href="%s" target="_blank" rel="noopener noreferrer">%s</a></p>',
                esc_html__('Maildroppa privacy policy:', 'maildroppa'),
                esc_url('https://maildroppa.com/data-protection'),
                'https://maildroppa.com/data-protection',
                esc_html__('Maildroppa terms:', 'maildroppa'),
                esc_url('https://maildroppa.com/terms'),
                'https://maildroppa.com/terms'
            ),
        ]);

        wp_add_privacy_policy_content(__('Maildroppa', 'maildroppa'), wp_kses_post($content));
    }
}
