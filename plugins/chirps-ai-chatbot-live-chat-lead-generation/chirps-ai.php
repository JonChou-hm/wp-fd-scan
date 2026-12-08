<?php
/**
 * Plugin Name: Chirps AI Chatbot - Live Chat & Lead Generation
 * Plugin URI: https://chirps.cc/en/integrations/wordpress
 * Description: AI chatbot for WordPress trained on your business. Answer questions, capture leads, book appointments, and let your team join the chat.
 * Version: 0.3.1
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: Chirps
 * Author URI: https://chirps.cc
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: chirps-ai-chatbot-live-chat-lead-generation
 */

if (!defined('ABSPATH')) {
    exit;
}

final class Chirps_AI_Plugin {
    const OPTION = 'chirps_ai_options';
    const CHECK = 'chirps_ai_connection_check';
    const VERSION = '0.3.1';
    const EMBED_URL = 'https://chirps.cc/embed.js';
    private static $connected_display_write = null;

    public static function init() {
        add_action('admin_menu', array(__CLASS__, 'menu'));
        add_action('admin_init', array(__CLASS__, 'settings'));
        add_action('admin_init', array(__CLASS__, 'redirect_legacy_settings'));
        add_action('admin_post_chirps_ai_check', array(__CLASS__, 'check_connection'));
        add_action('admin_post_chirps_ai_connect', array(__CLASS__, 'start_connection'));
        add_action('admin_post_chirps_ai_connect_callback', array(__CLASS__, 'finish_connection'));
        add_action('admin_post_nopriv_chirps_ai_connect_callback', 'auth_redirect');
        add_action('admin_enqueue_scripts', array(__CLASS__, 'admin_assets'));
        add_action('update_option_' . self::OPTION, array(__CLASS__, 'refresh_page_cache'), 10, 2);
        add_action('add_option_' . self::OPTION, static function ($name, $value) { self::refresh_page_cache(array(), $value); }, 10, 2);
        add_action('wp_enqueue_scripts', array(__CLASS__, 'enqueue_widget'), 20);
        add_filter('script_loader_tag', array(__CLASS__, 'async_embed'), 10, 2);
        add_filter('plugin_action_links_' . plugin_basename(__FILE__), array(__CLASS__, 'action_links'));
    }

    private static function options() {
        $saved = get_option(self::OPTION, array());
        return wp_parse_args(is_array($saved) ? $saved : array(), array(
            'assistant_id' => '',
            'enabled' => '0',
            'scope' => 'all',
            'exclude_paths' => '',
            'hide_on_commerce_private' => '1',
        ));
    }

    public static function settings() {
        register_setting('chirps_ai_settings', self::OPTION, array(
            'type' => 'array',
            'sanitize_callback' => array(__CLASS__, 'sanitize_options'),
            'default' => array(),
        ));
    }

    public static function refresh_page_cache($previous, $current) {
        $previous = is_array($previous) ? $previous : array();
        $current = is_array($current) ? $current : array();
        foreach (array('assistant_id', 'enabled', 'scope', 'exclude_paths', 'hide_on_commerce_private') as $field) {
            if (($previous[$field] ?? null) !== ($current[$field] ?? null)) {
                // Refresh full-page caches so activation, replacement and pause are visible.
                if (function_exists('rocket_clean_domain')) rocket_clean_domain();
                if (function_exists('wp_cache_clear_cache')) wp_cache_clear_cache();
                if (function_exists('w3tc_flush_all')) w3tc_flush_all();
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Calls LiteSpeed Cache's documented public integration hook.
                do_action('litespeed_purge_all');
                do_action('chirps_ai_widget_changed');
                break;
            }
        }
    }

    // Server-only writes must survive the same sanitizer used by options.php.
    // A posted field can never opt into this temporary override.
    public static function set_connected_display($assistant_id, $enabled) {
        $connection = Chirps_AI_Onboarding::connection();
        if (empty($connection['secret']) || ($connection['assistant_id'] ?? '') !== $assistant_id
            || !is_string($assistant_id) || !preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[1-8][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i', $assistant_id)) return false;
        $options = self::options();
        $options['assistant_id'] = $assistant_id;
        $options['enabled'] = $enabled ? '1' : '0';
        $previous_override = self::$connected_display_write;
        self::$connected_display_write = array('assistant_id' => $assistant_id, 'enabled' => $options['enabled']);
        try {
            update_option(self::OPTION, $options);
        } finally {
            self::$connected_display_write = $previous_override;
        }
        $saved = self::options();
        return $saved['assistant_id'] === strtolower($assistant_id) && $saved['enabled'] === $options['enabled'];
    }

    public static function sanitize_options($input) {
        $input = is_array($input) ? $input : array();
        $previous = self::options();
        $connection = Chirps_AI_Onboarding::connection();
        $connected = !empty($connection['secret']);
        $display_write = $connected ? self::$connected_display_write : null;
        $id = $connected ? ($display_write['assistant_id'] ?? $previous['assistant_id']) : (isset($input['assistant_id']) && is_string($input['assistant_id']) ? trim(sanitize_text_field(wp_unslash($input['assistant_id']))) : '');
        if ($id !== '' && !preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[1-8][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i', $id)) {
            add_settings_error(self::OPTION, 'invalid_id', __('Enter a valid Chirps assistant ID.', 'chirps-ai-chatbot-live-chat-lead-generation'));
            $id = $previous['assistant_id'];
        }

        $scope = isset($input['scope']) && is_string($input['scope']) ? sanitize_key($input['scope']) : 'all';
        if (!in_array($scope, array('all', 'pages', 'posts', 'products'), true)) {
            $scope = 'all';
        }

        $raw_paths = isset($input['exclude_paths']) && is_string($input['exclude_paths']) ? wp_unslash($input['exclude_paths']) : '';
        $lines = preg_split('/\r\n|\r|\n/', is_string($raw_paths) ? $raw_paths : '');
        $paths = array();
        foreach (array_slice($lines, 0, 50) as $line) {
            $path = trim($line);
            if ($path === '') {
                continue;
            }
            // Only local paths are accepted. No regex, wildcards, or remote URLs.
            $path = '/' . ltrim(sanitize_text_field($path), '/');
            if (strpos($path, '://') === false) {
                $paths[] = $path;
            }
        }

        $options = array(
            'assistant_id' => strtolower($id),
            // Placement saves never overwrite a publication completed in the background.
            'enabled' => $connected ? ($display_write['enabled'] ?? $previous['enabled']) : ($id === '' ? '0' : (isset($input['enabled']) ? (!empty($input['enabled']) ? '1' : '0') : ($id !== $previous['assistant_id'] ? '1' : $previous['enabled']))),
            'scope' => $scope,
            'exclude_paths' => implode("\n", array_unique($paths)),
            'hide_on_commerce_private' => isset($input['hide_on_commerce_private'])
                ? (!empty($input['hide_on_commerce_private']) ? '1' : '0')
                : $previous['hide_on_commerce_private'],
        );
        if ($previous['assistant_id'] !== $options['assistant_id']) {
            delete_option(self::CHECK);
        }
        return $options;
    }

    public static function menu() {
        add_menu_page(__('Chirps for your website', 'chirps-ai-chatbot-live-chat-lead-generation'), __('Chirps', 'chirps-ai-chatbot-live-chat-lead-generation'), 'manage_options', 'chirps-ai', array(__CLASS__, 'settings_page'), self::menu_icon(), 58);
    }

    public static function menu_icon() {
        // A transparent cutout preserves the Chirps mark under WordPress menu recoloring.
        return 'data:image/svg+xml;base64,' . base64_encode(file_get_contents(__DIR__ . '/assets/menu-icon.svg'));
    }

    public static function redirect_legacy_settings() {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only routing for existing admin bookmarks; no settings are changed.
        global $pagenow;
        if ($pagenow !== 'options-general.php' || !isset($_GET['page']) || $_GET['page'] !== 'chirps-ai' || !current_user_can('manage_options')) {
            return;
        }
        $args = array('page' => 'chirps-ai');
        foreach (array('settings-updated', 'chirps_connected', 'chirps_error') as $name) {
            if (isset($_GET[$name]) && is_string($_GET[$name])) {
                $args[$name] = sanitize_key(wp_unslash($_GET[$name]));
            }
        }
        wp_safe_redirect(add_query_arg($args, admin_url('admin.php')));
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        exit;
    }

    public static function action_links($links) {
        array_unshift($links, '<a href="' . esc_url(admin_url('admin.php?page=chirps-ai')) . '">' . esc_html__('Open Chirps', 'chirps-ai-chatbot-live-chat-lead-generation') . '</a>');
        return $links;
    }

    public static function admin_assets($hook) {
        if ($hook !== 'toplevel_page_chirps-ai') {
            return;
        }
        wp_enqueue_style('chirps-ai-admin', plugin_dir_url(__FILE__) . 'assets/admin.css', array('dashicons', 'buttons'), self::VERSION);
        wp_enqueue_script('chirps-ai-onboarding', plugin_dir_url(__FILE__) . 'assets/onboarding.js', array(), self::VERSION, true);
        wp_localize_script('chirps-ai-onboarding', 'chirpsOnboarding', array(
            'ajaxUrl' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce('chirps_ai_onboarding'),
            'strings' => array('connected' => __('Your assistant is live on your website.', 'chirps-ai-chatbot-live-chat-lead-generation'),
                'paused' => __('Your assistant is ready. It is paused on your website; use Show on my website to resume.', 'chirps-ai-chatbot-live-chat-lead-generation'),
                'loading' => __('Checking your saved setup…', 'chirps-ai-chatbot-live-chat-lead-generation'), 'creating' => __('Creating your assistant…', 'chirps-ai-chatbot-live-chat-lead-generation'),
                'scraping' => __('Reading your public website…', 'chirps-ai-chatbot-live-chat-lead-generation'), 'generating_prompt' => __('Preparing answers for your visitors…', 'chirps-ai-chatbot-live-chat-lead-generation'),
                'retry' => __('Your progress is saved. Please retry, or open the assistant in Chirps.', 'chirps-ai-chatbot-live-chat-lead-generation'),
                'error' => __('Something went wrong. Please try again.', 'chirps-ai-chatbot-live-chat-lead-generation'), 'network' => __('Connection interrupted. Your progress is saved. Try again.', 'chirps-ai-chatbot-live-chat-lead-generation'),
                'session' => __('Your WordPress session expired. Reload this page and try again.', 'chirps-ai-chatbot-live-chat-lead-generation'),
                'failed' => __('Setup needs your attention', 'chirps-ai-chatbot-live-chat-lead-generation'), 'preparing' => __('Preparing your assistant', 'chirps-ai-chatbot-live-chat-lead-generation'),
                'disconnect' => __('Disconnect this site and pause its widget? Your assistant and conversations stay in Chirps.', 'chirps-ai-chatbot-live-chat-lead-generation'),
                'upgrade' => __('Upgrade in Chirps', 'chirps-ai-chatbot-live-chat-lead-generation'),
                'unlimited' => __('Unlimited', 'chirps-ai-chatbot-live-chat-lead-generation'),
                'notIncluded' => __('Not included', 'chirps-ai-chatbot-live-chat-lead-generation'),
                'limitReached' => __('Limit reached', 'chirps-ai-chatbot-live-chat-lead-generation'),
                'nearLimit' => __('Nearly used', 'chirps-ai-chatbot-live-chat-lead-generation'),
                'usageUnavailable' => __('Usage is temporarily unavailable. Check your current limits in Chirps billing.', 'chirps-ai-chatbot-live-chat-lead-generation'),
                'usageShared' => __('Current usage shared by your Chirps account.', 'chirps-ai-chatbot-live-chat-lead-generation'),
                'usageTitle' => __('Usage & limits', 'chirps-ai-chatbot-live-chat-lead-generation'),
                'activitySync' => __('Counts for this assistant refresh every 15 seconds.', 'chirps-ai-chatbot-live-chat-lead-generation'),
                'activityUnavailable' => __('Activity counts are temporarily unavailable. Open Chirps to check.', 'chirps-ai-chatbot-live-chat-lead-generation'),
                /* translators: %s: Number of unread visitor messages. */
                'unreadMessage' => __('%s unread visitor message', 'chirps-ai-chatbot-live-chat-lead-generation'),
                /* translators: %s: Number of unread visitor messages. */
                'unreadMessages' => __('%s unread visitor messages', 'chirps-ai-chatbot-live-chat-lead-generation'),
                /* translators: %s: Number of new leads. */
                'newLead' => __('%s new lead', 'chirps-ai-chatbot-live-chat-lead-generation'),
                /* translators: %s: Number of new leads. */
                'newLeads' => __('%s new leads', 'chirps-ai-chatbot-live-chat-lead-generation'),
                /* translators: %s: Number of upcoming bookings. */
                'upcomingBooking' => __('%s upcoming booking', 'chirps-ai-chatbot-live-chat-lead-generation'),
                /* translators: %s: Number of upcoming bookings. */
                'upcomingBookings' => __('%s upcoming bookings', 'chirps-ai-chatbot-live-chat-lead-generation'),
                'slotsReached' => __('Your assistant slots are full. Upgrade to add another assistant, or connect one you already have.', 'chirps-ai-chatbot-live-chat-lead-generation'),
                'creditsReached' => __('Your AI credits are used up. Your assistant cannot generate more AI replies until your allowance renews or you upgrade.', 'chirps-ai-chatbot-live-chat-lead-generation'),
                'creditsPaused' => __('Your widget is installed, but AI replies are paused because your credits are used up. Upgrade in Chirps billing or wait for your allowance to renew.', 'chirps-ai-chatbot-live-chat-lead-generation'),
                'creditsPausedTitle' => __('AI reply limit reached', 'chirps-ai-chatbot-live-chat-lead-generation'),
                'pause' => __('Pause on my website', 'chirps-ai-chatbot-live-chat-lead-generation'),
                'resume' => __('Show on my website', 'chirps-ai-chatbot-live-chat-lead-generation'),
                'liveBadge' => __('Live on your website', 'chirps-ai-chatbot-live-chat-lead-generation'),
                'pausedBadge' => __('Paused on your website', 'chirps-ai-chatbot-live-chat-lead-generation'),
                'creditsBadge' => __('AI replies paused', 'chirps-ai-chatbot-live-chat-lead-generation'),
                'installedTitle' => __('Your website assistant is installed.', 'chirps-ai-chatbot-live-chat-lead-generation'),
                'readyTitle' => __('Your assistant is ready.', 'chirps-ai-chatbot-live-chat-lead-generation'),
                'readyDescription' => __('Manage the assistant connected to this site. View it, pause it, or choose another from your Chirps workspace.', 'chirps-ai-chatbot-live-chat-lead-generation'),
                'creditsLow' => __('Your AI credits are nearly used up. Upgrade before your assistant runs out of replies.', 'chirps-ai-chatbot-live-chat-lead-generation'),
                'creationReached' => __('Your assistant creation allowance is used up. Upgrade to create more, or connect an assistant you already have.', 'chirps-ai-chatbot-live-chat-lead-generation'),
                'otherReached' => __('One or more plan limits have been reached. Review your usage below or upgrade in Chirps.', 'chirps-ai-chatbot-live-chat-lead-generation'),
                /* translators: %s: Date the monthly usage allowances renew, in UTC. */
                'reset' => __('Monthly allowances renew on %s (UTC). Assistant slots do not reset.', 'chirps-ai-chatbot-live-chat-lead-generation'),
                /* translators: %s: Maximum number of website pages per crawl. */
                'crawlPages' => __('Website pages per crawl: %s', 'chirps-ai-chatbot-live-chat-lead-generation'),
                'wait' => __('Setup is taking longer than expected. Open Chirps to review its progress.', 'chirps-ai-chatbot-live-chat-lead-generation')),
        ));
    }

    public static function settings_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        $options = self::options();
        $check = get_option(self::CHECK, array());
        $private_connection = Chirps_AI_Onboarding::connection();
        $management_id = $options['assistant_id'] ?: ($private_connection['assistant_id'] ?? '');
        $woocommerce = class_exists('WooCommerce');
        $preview_url = add_query_arg(array(
            'chirps_preview' => '1',
            '_wpnonce' => wp_create_nonce('chirps_ai_preview'),
        ), home_url('/'));
        ?>
        <div class="wrap chirps-admin">
            <div class="chirps-admin__heading">
                <img class="chirps-admin__mark" src="<?php echo esc_url(plugin_dir_url(__FILE__) . 'assets/logo.png'); ?>" width="44" height="44" alt="" />
                <div><h1><?php esc_html_e('Chirps for your website', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></h1>
                <p><?php esc_html_e('Create, install, and manage your website assistant from WordPress.', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></p></div>
            </div>
            <?php settings_errors(self::OPTION); ?>
            <?php /* phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status notice; no settings are changed. */ ?>
            <?php if (isset($_GET['chirps_connected']) && $_GET['chirps_connected'] === '1') : ?><div class="notice notice-success"><p><?php esc_html_e('Account connected. Continue your assistant setup below.', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></p></div><?php endif; ?>
            <?php /* phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status notice; no settings are changed. */ ?>
            <?php if (isset($_GET['chirps_error']) && $_GET['chirps_error'] === 'connection') : ?><div class="notice notice-error"><p><?php esc_html_e('The connection could not be completed. Start again or use the assistant ID below.', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></p></div><?php endif; ?>
            <div class="chirps-admin__layout">
                <main class="chirps-admin__main">
                    <?php Chirps_AI_Onboarding::render(); ?>
                    <form id="chirps-display-settings" method="post" action="options.php" <?php echo !empty($private_connection) && !$options['assistant_id'] ? 'hidden' : ''; ?>>
                        <?php settings_fields('chirps_ai_settings'); ?>
                        <section class="chirps-admin__card">
                            <?php if (empty($private_connection['secret'])) : ?>
                            <details class="chirps-admin__manual"><summary><?php esc_html_e('Advanced: use an assistant ID', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></summary>
                                <label class="chirps-admin__label" for="chirps-assistant-id"><?php esc_html_e('Assistant ID', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></label>
                                <input class="regular-text code" id="chirps-assistant-id" type="text" name="<?php echo esc_attr(self::OPTION); ?>[assistant_id]" value="<?php echo esc_attr($options['assistant_id']); ?>" placeholder="xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx" autocomplete="off" spellcheck="false" <?php echo !empty($private_connection['secret']) ? 'readonly' : ''; ?> />
                                <p class="description"><?php esc_html_e('Copy the public ID from your assistant’s installation tab. No API key is needed.', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></p>
                            </details>
                            <div class="chirps-admin__divider"></div>
                            <?php else : ?><input type="hidden" id="chirps-assistant-id" name="<?php echo esc_attr(self::OPTION); ?>[assistant_id]" value="<?php echo esc_attr($options['assistant_id']); ?>" /><?php endif; ?>
                            <span class="chirps-admin__eyebrow"><?php esc_html_e('02 / DISPLAY', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></span>
                            <h2><?php esc_html_e('Decide where visitors see it', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></h2>
                            <p class="description"><?php esc_html_e('Your connected assistant appears automatically when it is ready. These settings only change where it appears.', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></p>
                            <?php if (empty($private_connection['secret']) && $options['assistant_id']) : ?><label class="chirps-admin__toggle"><input type="hidden" name="<?php echo esc_attr(self::OPTION); ?>[enabled]" value="0" /><input type="checkbox" name="<?php echo esc_attr(self::OPTION); ?>[enabled]" value="1" <?php checked($options['enabled'], '1'); ?> /><span><strong><?php esc_html_e('Display this manually installed assistant', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></strong></span></label><?php endif; ?>
                            <label class="chirps-admin__label" for="chirps-scope"><?php esc_html_e('Show on', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></label>
                            <select id="chirps-scope" name="<?php echo esc_attr(self::OPTION); ?>[scope]">
                                <option value="all" <?php selected($options['scope'], 'all'); ?>><?php esc_html_e('All public pages', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></option>
                                <option value="pages" <?php selected($options['scope'], 'pages'); ?>><?php esc_html_e('WordPress pages only', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></option>
                                <option value="posts" <?php selected($options['scope'], 'posts'); ?>><?php esc_html_e('Blog posts only', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></option>
                                <?php if ($woocommerce) : ?><option value="products" <?php selected($options['scope'], 'products'); ?>><?php esc_html_e('WooCommerce products only', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></option><?php endif; ?>
                            </select>
                            <?php if ($woocommerce) : ?>
                                <label class="chirps-admin__toggle"><input type="hidden" name="<?php echo esc_attr(self::OPTION); ?>[hide_on_commerce_private]" value="0" /><input type="checkbox" name="<?php echo esc_attr(self::OPTION); ?>[hide_on_commerce_private]" value="1" <?php checked($options['hide_on_commerce_private'], '1'); ?> /> <span><strong><?php esc_html_e('Hide on cart, checkout, and account pages', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></strong><small><?php esc_html_e('Product and shop pages can still show the assistant. This does not sync your catalog.', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></small></span></label>
                            <?php endif; ?>
                            <label class="chirps-admin__label" for="chirps-paths"><?php esc_html_e('Exclude more paths', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></label>
                            <textarea id="chirps-paths" name="<?php echo esc_attr(self::OPTION); ?>[exclude_paths]" rows="3" placeholder="/private-page/&#10;/members/"><?php echo esc_textarea($options['exclude_paths']); ?></textarea>
                            <p class="description"><?php esc_html_e('One path per line. Each path also hides the widget on its child pages.', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></p>
                            <?php submit_button(__('Save page rules', 'chirps-ai-chatbot-live-chat-lead-generation'), 'primary', 'submit', false); ?>
                        </section>
                    </form>
                </main>
                <aside class="chirps-admin__aside">
                    <?php if ($management_id) : ?>
                    <section class="chirps-admin__card" id="chirps-management-card" <?php echo !$options['assistant_id'] ? 'hidden' : ''; ?>>
                        <span class="chirps-admin__eyebrow"><?php esc_html_e('MANAGE IN CHIRPS', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></span>
                        <h2><?php esc_html_e('Manage your assistant and customers', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></h2>
                        <p><?php esc_html_e('Update your assistant, follow up with leads, view bookings, or give your assistant a phone number in Chirps.', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></p>
                        <div class="chirps-admin__actions chirps-management__links">
                            <a data-chirps-manage="knowledge" class="button button-secondary" href="<?php echo esc_url('https://chirps.cc/dashboard/assistants/' . $management_id . '?tab=knowledge'); ?>" target="_blank" rel="noopener noreferrer"><?php echo wp_kses_post(Chirps_AI_Onboarding::icon('welcome-learn-more')); ?><?php esc_html_e('Business knowledge', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></a>
                            <a data-chirps-manage="appearance" class="button button-secondary" href="<?php echo esc_url('https://chirps.cc/dashboard/assistants/' . $management_id . '?tab=appearance'); ?>" target="_blank" rel="noopener noreferrer"><?php echo wp_kses_post(Chirps_AI_Onboarding::icon('art')); ?><?php esc_html_e('Widget appearance', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></a>
                            <a data-chirps-manage="conversations" class="button button-secondary" href="<?php echo esc_url('https://chirps.cc/dashboard/assistants/' . $management_id . '?tab=conversations'); ?>" target="_blank" rel="noopener noreferrer"><?php echo wp_kses_post(Chirps_AI_Onboarding::icon('format-chat')); ?><span><?php esc_html_e('Conversations', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></span><span class="chirps-management__count is-unread" data-activity-count="unreadMessages" hidden></span></a>
                            <a class="button button-secondary" href="https://chirps.cc/dashboard/leads" target="_blank" rel="noopener noreferrer"><?php echo wp_kses_post(Chirps_AI_Onboarding::icon('groups')); ?><span><?php esc_html_e('Leads', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></span><span class="chirps-management__count" data-activity-count="newLeads" hidden></span></a>
                            <a class="button button-secondary" href="https://chirps.cc/dashboard/bookings" target="_blank" rel="noopener noreferrer"><?php echo wp_kses_post(Chirps_AI_Onboarding::icon('calendar-alt')); ?><span><?php esc_html_e('Bookings', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></span><span class="chirps-management__count" data-activity-count="upcomingBookings" hidden></span></a>
                            <a data-chirps-manage="settings" class="button button-secondary" href="<?php echo esc_url('https://chirps.cc/dashboard/assistants/' . $management_id . '?tab=settings'); ?>" target="_blank" rel="noopener noreferrer"><?php echo wp_kses_post(Chirps_AI_Onboarding::icon('admin-generic')); ?><?php esc_html_e('Assistant settings', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></a>
                            <a data-chirps-manage="phone" class="button button-secondary" href="<?php echo esc_url('https://chirps.cc/dashboard/assistants/' . $management_id . '?tab=phone'); ?>" target="_blank" rel="noopener noreferrer"><?php echo wp_kses_post(Chirps_AI_Onboarding::icon('phone')); ?><?php esc_html_e('Get a phone number for my assistant', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></a>
                        </div>
                        <?php if (!empty($private_connection['secret'])) : ?><p class="description chirps-management__sync" id="chirps-activity-status" role="status"></p><?php endif; ?>
                    </section>
                    <?php endif; ?>
                    <section class="chirps-admin__card chirps-plan" id="chirps-plan">
                        <div class="chirps-plan__heading"><span class="chirps-plan__icon"><?php echo wp_kses_post(Chirps_AI_Onboarding::icon('chart-bar')); ?></span><div><span class="chirps-admin__eyebrow"><?php esc_html_e('YOUR CHIRPS PLAN', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></span><h2 id="chirps-plan-name"><?php esc_html_e('Usage & limits', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></h2></div></div>
                        <p id="chirps-plan-detail" role="status"><?php echo !empty($private_connection['secret']) ? esc_html__('Loading your current usage…', 'chirps-ai-chatbot-live-chat-lead-generation') : esc_html__('Connect your Chirps account to see your plan and usage here. You can manage or upgrade your plan in Chirps billing.', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></p>
                        <p class="chirps-plan__warning" id="chirps-plan-warning" role="status" hidden></p>
                        <div id="chirps-plan-quotas" hidden>
                            <?php foreach (array('credits' => __('AI credits', 'chirps-ai-chatbot-live-chat-lead-generation'), 'assistants' => __('Assistant slots', 'chirps-ai-chatbot-live-chat-lead-generation'), 'creations' => __('Assistants created this month', 'chirps-ai-chatbot-live-chat-lead-generation'), 'recrawls' => __('Website recrawls this month', 'chirps-ai-chatbot-live-chat-lead-generation'), 'training' => __('Retraining this month', 'chirps-ai-chatbot-live-chat-lead-generation')) as $key => $label) : ?>
                            <div class="chirps-plan__quota" data-quota="<?php echo esc_attr($key); ?>"><div class="chirps-plan__quota-heading"><span><?php echo esc_html($label); ?></span><strong data-value></strong></div><progress max="100" value="0" aria-label="<?php echo esc_attr($label); ?>"></progress><span class="chirps-plan__quota-status" data-status></span></div>
                            <?php endforeach; ?>
                            <p class="description"><?php esc_html_e('AI replies and other AI actions use credits. These allowances are shared across your Chirps account, including your other assistants.', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></p>
                            <p class="description" id="chirps-plan-crawl"></p><p class="description" id="chirps-plan-reset"></p>
                        </div>
                        <div class="chirps-admin__actions"><a class="button button-primary" href="https://chirps.cc/dashboard/billing" target="_blank" rel="noopener noreferrer"><?php echo wp_kses_post(Chirps_AI_Onboarding::icon('external')); ?><?php esc_html_e('Upgrade in Chirps', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></a><?php if (!empty($private_connection['secret'])) : ?><button type="button" class="button button-secondary" data-refresh-usage aria-label="<?php esc_attr_e('Refresh usage', 'chirps-ai-chatbot-live-chat-lead-generation'); ?>"><?php echo wp_kses_post(Chirps_AI_Onboarding::icon('update')); ?><?php esc_html_e('Refresh', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></button><?php endif; ?></div>
                    </section>
                    <section class="chirps-admin__card chirps-admin__status">
                        <span class="chirps-admin__eyebrow"><?php esc_html_e('SITE STATUS', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></span>
                        <?php if (!$options['assistant_id']) : ?>
                            <h2 id="chirps-site-title"><?php echo !empty($private_connection) ? esc_html__('Account connected', 'chirps-ai-chatbot-live-chat-lead-generation') : esc_html__('Add an assistant to begin', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></h2>
                            <p id="chirps-site-detail"><?php echo !empty($private_connection) ? esc_html__('Your assistant setup continues here in WordPress.', 'chirps-ai-chatbot-live-chat-lead-generation') : esc_html__('Connect your account above to create an assistant or choose one you already have.', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></p>
                        <?php else : ?>
                            <h2 id="chirps-site-title"><?php echo $options['enabled'] === '1' ? esc_html__('Display enabled', 'chirps-ai-chatbot-live-chat-lead-generation') : esc_html__('Display paused', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></h2>
                            <p id="chirps-site-detail"><?php esc_html_e('Open your site to see the real widget. You can change visitor display in the settings.', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></p>
                            <?php if (is_array($check) && !empty($check['message']) && isset($check['assistant_id']) && $check['assistant_id'] === $options['assistant_id']) : ?>
                                <div class="chirps-admin__result <?php echo !empty($check['ok']) ? 'is-ok' : 'is-error'; ?>" role="status"><?php echo esc_html($check['message']); ?></div>
                            <?php endif; ?>
                            <div class="chirps-admin__actions">
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                    <input type="hidden" name="action" value="chirps_ai_check" />
                                    <?php wp_nonce_field('chirps_ai_check'); ?>
                                    <button type="submit" class="button button-secondary"><?php esc_html_e('Check connection', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></button>
                                </form>
                                <a class="button button-secondary" href="<?php echo esc_url($preview_url); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Preview on my site', 'chirps-ai-chatbot-live-chat-lead-generation'); ?> <span aria-hidden="true">↗</span></a>
                            </div>
                        <?php endif; ?>
                    </section>
                    <?php if ($woocommerce) : ?><section class="chirps-admin__card chirps-admin__commerce"><span class="chirps-admin__eyebrow"><?php esc_html_e('WOOCOMMERCE', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></span><h2><?php esc_html_e('Ready for your storefront', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></h2><p><?php esc_html_e('Chirps can appear on shop and product pages. To answer from product data, add your catalog as assistant knowledge in Chirps. Live price, stock, and private orders are not connected by this plugin.', 'chirps-ai-chatbot-live-chat-lead-generation'); ?></p></section><?php endif; ?>
                </aside>
            </div>
        </div>
        <?php
    }

    public static function check_connection() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You cannot manage Chirps settings.', 'chirps-ai-chatbot-live-chat-lead-generation'), '', array('response' => 403));
        }
        check_admin_referer('chirps_ai_check');
        $options = self::options();
        $id = $options['assistant_id'];
        $message = __('Add an assistant ID first.', 'chirps-ai-chatbot-live-chat-lead-generation');
        $ok = false;
        if ($id !== '') {
            $url = add_query_arg(array('assistantId' => $id, 'site' => home_url('/')), 'https://chirps.cc/api/wordpress/check');
            $response = wp_remote_get($url, array(
                'timeout' => 10,
                'redirection' => 0,
            ));
            if (is_wp_error($response)) {
                $message = __('Could not reach Chirps. Check that this server allows outbound HTTPS requests.', 'chirps-ai-chatbot-live-chat-lead-generation');
            } else {
                $status = wp_remote_retrieve_response_code($response);
                if ($status === 200) {
                    $ok = true;
                    $message = __('The assistant is ready for this site. Open the preview to check the widget in your browser.', 'chirps-ai-chatbot-live-chat-lead-generation');
                } elseif ($status === 403) {
                    $message = __('The assistant blocks this domain. Set its website address to this site in Chirps, then check again.', 'chirps-ai-chatbot-live-chat-lead-generation');
                } elseif ($status === 404) {
                    $message = __('No assistant was found for this ID. Check the ID in Chirps.', 'chirps-ai-chatbot-live-chat-lead-generation');
                } elseif ($status === 409) {
                    $message = __('Finish setting up this assistant in Chirps, then check again.', 'chirps-ai-chatbot-live-chat-lead-generation');
                } else {
                    /* translators: %d: HTTP status code returned by Chirps. */
                    $message = sprintf(__('Chirps returned HTTP %d. Try again shortly.', 'chirps-ai-chatbot-live-chat-lead-generation'), (int) $status);
                }
            }
        }
        update_option(self::CHECK, array('assistant_id' => $id, 'ok' => $ok, 'message' => $message, 'checked_at' => time()), false);
        wp_safe_redirect(admin_url('admin.php?page=chirps-ai'));
        exit;
    }

    public static function start_connection() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You cannot manage Chirps settings.', 'chirps-ai-chatbot-live-chat-lead-generation'), '', array('response' => 403));
        }
        check_admin_referer('chirps_ai_connect');
        if (!function_exists('openssl_encrypt')) wp_die(esc_html__('Your server needs the PHP OpenSSL extension to store a private connection securely.', 'chirps-ai-chatbot-live-chat-lead-generation'));
        $state = rtrim(strtr(base64_encode(random_bytes(30)), '+/', '-_'), '=');
        $verifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $callback = add_query_arg('action', 'chirps_ai_connect_callback', admin_url('admin-post.php'));
        set_transient('chirps_ai_pair_' . $state, array('user' => get_current_user_id(), 'verifier' => $verifier, 'site' => home_url('/'), 'callback' => $callback), 15 * MINUTE_IN_SECONDS);
        $target = add_query_arg(array(
            'site' => home_url('/'),
            'callback' => $callback,
            'state' => $state,
            'challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
        ), 'https://chirps.cc/en/wordpress/connect');
        $allow_chirps = static function ($hosts) {
            $hosts[] = 'chirps.cc';
            return $hosts;
        };
        add_filter('allowed_redirect_hosts', $allow_chirps);
        wp_safe_redirect($target, 302, 'Chirps AI');
        remove_filter('allowed_redirect_hosts', $allow_chirps);
        exit;
    }

    public static function finish_connection() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You cannot manage Chirps settings.', 'chirps-ai-chatbot-live-chat-lead-generation'), '', array('response' => 403));
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Callback uses single-use state bound to this administrator, plus PKCE verification below.
        $state = isset($_GET['state']) && is_string($_GET['state']) ? sanitize_text_field(wp_unslash($_GET['state'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Callback uses single-use state bound to this administrator, plus PKCE verification below.
        $code = isset($_GET['code']) && is_string($_GET['code']) ? sanitize_text_field(wp_unslash($_GET['code'])) : '';
        $owner = $state !== '' ? get_transient('chirps_ai_pair_' . $state) : false;
        if (!is_array($owner) || (int) $owner['user'] !== get_current_user_id() || !preg_match('/^[A-Za-z0-9_-]{43}$/', $code) || $owner['site'] !== home_url('/')) {
            wp_safe_redirect(admin_url('admin.php?page=chirps-ai&chirps_error=connection'));
            exit;
        }
        delete_transient('chirps_ai_pair_' . $state);
        $connection = Chirps_AI_Onboarding::exchange($code, $owner['verifier'], $owner['site'], $owner['callback']);
        if (!$connection) {
            wp_safe_redirect(admin_url('admin.php?page=chirps-ai&chirps_error=connection'));
            exit;
        }
        $options = self::options();
        $options['assistant_id'] = $connection['needsSetup'] ? '' : strtolower($connection['assistantId']);
        $options['enabled'] = '0';
        update_option(self::OPTION, $options);
        delete_option(self::CHECK);
        wp_safe_redirect(admin_url('admin.php?page=chirps-ai&chirps_connected=1'));
        exit;
    }

    private static function is_preview() {
        return isset($_GET['chirps_preview'], $_GET['_wpnonce'])
            && is_string($_GET['chirps_preview'])
            && is_string($_GET['_wpnonce'])
            && $_GET['chirps_preview'] === '1'
            && current_user_can('manage_options')
            && wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'chirps_ai_preview');
    }

    private static function should_display($options) {
        if (is_admin() || wp_doing_ajax() || is_feed() || is_robots() || is_trackback()) {
            return false;
        }
        if ($options['assistant_id'] === '' || ($options['enabled'] !== '1' && !self::is_preview())) {
            return false;
        }
        if ($options['hide_on_commerce_private'] === '1') {
            foreach (array('is_cart', 'is_checkout', 'is_account_page') as $check) {
                if (function_exists($check) && $check()) {
                    return false;
                }
            }
        }
        if (self::is_preview()) {
            return true;
        }
        $scope = $options['scope'];
        if ($scope === 'pages' && !is_page()) return false;
        if ($scope === 'posts' && !is_singular('post')) return false;
        if ($scope === 'products' && !is_singular('product')) return false;

        $request_uri = isset($_SERVER['REQUEST_URI']) && is_string($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '/';
        $current_path = wp_parse_url($request_uri, PHP_URL_PATH);
        $current_path = '/' . trim(is_string($current_path) ? $current_path : '/', '/');
        $site_path = '/' . trim((string) wp_parse_url(home_url('/'), PHP_URL_PATH), '/');
        if ($site_path !== '/' && ($current_path === $site_path || strpos($current_path . '/', $site_path . '/') === 0)) {
            $current_path = '/' . ltrim(substr($current_path, strlen($site_path)), '/');
        }
        foreach (explode("\n", $options['exclude_paths']) as $path) {
            if (trim($path) === '') continue;
            $path = '/' . trim($path, '/');
            if ($path === '/' || $current_path === $path || strpos($current_path . '/', $path . '/') === 0) {
                return false;
            }
        }
        return true;
    }

    public static function enqueue_widget() {
        $options = self::options();
        if (!self::should_display($options)) {
            return;
        }
        // The official Chirps embed fetches the assistant's public config and renders the real widget.
        wp_register_script('chirps-ai-embed', self::EMBED_URL, array(), self::VERSION, true);
        wp_add_inline_script('chirps-ai-embed', 'window.chirpsConfig = ' . wp_json_encode(array('assistantId' => $options['assistant_id'], 'preview' => self::is_preview())) . ';', 'before');
        wp_enqueue_script('chirps-ai-embed');
    }

    public static function async_embed($tag, $handle) {
        if ($handle === 'chirps-ai-embed') {
            return str_replace('<script ', '<script async ', $tag);
        }
        return $tag;
    }
}

require_once __DIR__ . '/includes/class-chirps-onboarding.php';
Chirps_AI_Plugin::init();
