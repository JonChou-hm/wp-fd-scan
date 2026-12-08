<?php

namespace PopupControl;

use PopupControl\Admin\AdminMenu;
use PopupControl\Database\Schema;
use PopupControl\Popup\PopupRenderer;
use PopupControl\Popup\PopupService;
use PopupControl\REST\PopupController;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Central bootstrap for the plugin. Wires up admin UI and REST API.
 */
class Plugin
{
    private const CRON_HOOK = 'popup_control_disable_expired_popups';
    private const CRON_INTERVAL = 'popup_control_five_minutes';

    private static ?Plugin $instance = null;

    public static function instance(): Plugin
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    private function __construct()
    {
    }

    public function init(): void
    {
        // No load_plugin_textdomain() call here on purpose: for plugins
        // hosted on WordPress.org, translations are auto-loaded by core
        // since WP 4.6 - calling it manually is discouraged and unnecessary.

        // Adds new columns (disable_at, telegram_popup_id) for sites that
        // activated the plugin before those existed. Cheap no-op once the
        // stored version matches - see Schema::maybe_upgrade().
        Schema::maybe_upgrade();

        $admin_menu = new AdminMenu();
        add_action('admin_menu', [$admin_menu, 'register']);
        add_action('admin_init', [$admin_menu, 'maybe_redirect_after_activation']);
        add_action('admin_notices', [$admin_menu, 'maybe_render_connection_notice']);
        add_action('admin_notices', [$this, 'maybe_render_permalink_notice']);
        add_action('admin_post_popup_control_confirm_connection', [$admin_menu, 'handle_confirm_connection']);
        add_action('admin_post_popup_control_toggle_popup', [$admin_menu, 'handle_toggle_popup']);
        add_action('admin_post_popup_control_create_popup', [$admin_menu, 'handle_create_popup']);
        add_action('admin_post_popup_control_delete_popup', [$admin_menu, 'handle_delete_popup']);

        add_action('rest_api_init', [$this, 'register_rest_routes']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_assets']);
        add_action('wp_footer', [$this, 'render_active_popups']);

        // Lets the site owner pull our data-processing explanation
        // straight into their own Privacy Policy page draft via
        // Settings -> Privacy -> "Add" (WordPress's built-in Privacy
        // Policy Guide). See AdminMenu::render_privacy_policy_content()
        // for the actual content, also shown on our own "Privacy & Data"
        // admin page.
        add_action('admin_init', [$this, 'register_privacy_policy_content']);

        add_filter('cron_schedules', [$this, 'register_cron_schedules']);
        add_action(self::CRON_HOOK, [$this, 'disable_expired_popups']);

        if (!wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_event(time(), self::CRON_INTERVAL, self::CRON_HOOK);
        }
    }

    /**
     * Warns the admin when the REST API routes this plugin depends on
     * (`/wp-json/popup-control/v1/...`, used by both the Telegram bot and
     * the admin UI's own popup editor) cannot work because permalinks are
     * still set to "Plain". Flushing rewrite rules (done on activation)
     * cannot fix this by itself - the site owner has to actively pick a
     * non-"Plain" permalink structure once.
     */
    public function maybe_render_permalink_notice(): void
    {
        if (!current_user_can('manage_popup_control') || get_option('permalink_structure')) {
            return;
        }

        $url = admin_url('options-permalink.php');
        ?>
        <div class="notice notice-error">
            <p>
                <?php
                printf(
                    /* translators: %s: link to the Permalinks settings page */
                    esc_html__('Popup Control needs "pretty" permalinks to work (currently set to "Plain"). %s and choose any option other than "Plain", otherwise the popup REST API and the Telegram bot will not be able to reach this site.', 'serge-popup-control-telegram'),
                    '<a href="' . esc_url($url) . '">' . esc_html__('Open Settings -> Permalinks', 'serge-popup-control-telegram') . '</a>'
                );
                ?>
            </p>
        </div>
        <?php
    }

    public function register_rest_routes(): void
    {
        (new PopupController())->register_routes();
    }

    /**
     * Registers our data-processing explanation with WordPress's Privacy
     * Policy Guide (Settings -> Privacy -> "Add" next to a plugin's
     * entry), so the site owner can insert it into their own privacy
     * policy with one click instead of writing it from scratch. Only
     * hooked into admin_init (never runs on the frontend); the guard
     * matches core's own usage of this API.
     */
    public function register_privacy_policy_content(): void
    {
        if (!function_exists('wp_add_privacy_policy_content')) {
            return;
        }

        ob_start();
        AdminMenu::render_privacy_policy_content(true);
        $content = ob_get_clean();

        wp_add_privacy_policy_content(
            __('Popup Control', 'serge-popup-control-telegram'),
            wp_kses_post($content)
        );
    }

    /**
     * Outputs markup for every currently active popup on the public-facing
     * frontend. Skipped entirely in wp-admin - see PopupRenderer::render().
     */
    public function render_active_popups(): void
    {
        (new PopupRenderer())->render();
    }

    /**
     * @param array<string, array{interval: int, display: string}> $schedules
     * @return array<string, array{interval: int, display: string}>
     */
    public function register_cron_schedules(array $schedules): array
    {
        $schedules[self::CRON_INTERVAL] = [
            'interval' => 5 * MINUTE_IN_SECONDS,
            'display' => __('Every 5 minutes (Popup Control)', 'serge-popup-control-telegram'),
        ];

        return $schedules;
    }

    /**
     * WP-Cron callback: flips any popup whose scheduled `disable_at` has
     * passed from `active` to `inactive`. Popups are disabled, never
     * deleted - see PopupService::disable_due_popups().
     */
    public function disable_expired_popups(): void
    {
        (new PopupService())->disable_due_popups();
    }

    /**
     * @param string $hook Current admin page hook suffix.
     */
    public function enqueue_admin_assets(string $hook): void
    {
        if (strpos($hook, 'popup-control') === false) {
            return;
        }

        wp_enqueue_style(
            'popup-control-admin',
            POPUP_CONTROL_URL . 'admin/css/admin.css',
            [],
            POPUP_CONTROL_VERSION
        );
    }
}

