<?php

declare(strict_types=1);

namespace Pagemachine\WordPress\MatomoTracking\Admin;

use Pagemachine\WordPress\MatomoTracking\Config\Settings;
use Pagemachine\WordPress\MatomoTracking\Config\SettingsRepository;

use function add_options_page;
use function add_submenu_page;
use function add_settings_field;
use function add_settings_section;
use function add_query_arg;
use function checked;
use function check_admin_referer;
use function current_user_can;
use function esc_attr;
use function esc_html;
use function esc_html__;
use function __;
use function file_exists;
use function filemtime;
use function get_admin_page_title;
use function in_array;
use function is_multisite;
use function network_admin_url;
use function plugins_url;
use function register_setting;
use function settings_errors;
use function settings_fields;
use function submit_button;
use function map_deep;
use function wp_die;
use function wp_nonce_field;
use function wp_redirect;
use function wp_enqueue_script;
use function do_settings_sections;
use function wp_unslash;

final class SettingsPage
{
    private const SITE_CAPABILITY = 'manage_options';

    private const NETWORK_CAPABILITY = 'manage_network_options';

    public const SITE_PAGE_SLUG = 'pagemetrics-for-matomo-settings';

    public const NETWORK_PAGE_SLUG = 'pagemetrics-for-matomo-network-settings';

    public function __construct(
        private readonly SettingsRepository $repository
    ) {
    }

    public function registerSettings(): void
    {
        register_setting(
            'pm_matomo_tracking',
            SettingsRepository::OPTION_KEY,
            [
                'type' => 'array',
                'sanitize_callback' => [$this, 'sanitizeSettings'],
            ]
        );

        add_settings_section(
            'pm_matomo_tracking_general',
            esc_html__('General', 'pagemetrics-for-matomo'),
            static function (): void {
                echo '<p>' . esc_html__('Configure the Matomo instance used for server-side tracking.', 'pagemetrics-for-matomo') . '</p>';
            },
            self::SITE_PAGE_SLUG
        );

        $this->addFields(self::SITE_PAGE_SLUG, false);

        if (!is_multisite()) {
            return;
        }

        register_setting(
            'pm_matomo_tracking_network',
            SettingsRepository::NETWORK_OPTION_KEY,
            [
                'type' => 'array',
                'sanitize_callback' => [$this, 'sanitizeSettings'],
            ]
        );

        add_settings_section(
            'pm_matomo_tracking_network_general',
            esc_html__('Network Defaults', 'pagemetrics-for-matomo'),
            static function (): void {
                echo '<p>' . esc_html__('Define network-wide defaults that subsites can override.', 'pagemetrics-for-matomo') . '</p>';
            },
            self::NETWORK_PAGE_SLUG
        );

        $this->addFields(self::NETWORK_PAGE_SLUG, true);
    }

    public function registerMenu(): void
    {
        add_options_page(
            esc_html__('Pagemetrics for Matomo', 'pagemetrics-for-matomo'),
            esc_html__('Pagemetrics for Matomo', 'pagemetrics-for-matomo'),
            self::SITE_CAPABILITY,
            self::SITE_PAGE_SLUG,
            function (): void {
                $this->renderSitePage();
            }
        );
    }

    public function registerNetworkMenu(): void
    {
        if (!is_multisite()) {
            return;
        }

        add_submenu_page(
            'settings.php',
            esc_html__('Pagemetrics for Matomo Defaults', 'pagemetrics-for-matomo'),
            esc_html__('Pagemetrics for Matomo', 'pagemetrics-for-matomo'),
            self::NETWORK_CAPABILITY,
            self::NETWORK_PAGE_SLUG,
            function (): void {
                $this->renderNetworkPage();
            }
        );
    }

    /**
     * @param array<string,mixed> $input
     *
     * @return array<string,mixed>
     */
    public function sanitizeSettings(array $input): array
    {
        $settings = Settings::fromArray($input);

        return $settings->toArray();
    }

    public function handleNetworkSave(): void
    {
        if (!is_multisite()) {
            wp_die(esc_html__('Network mode is not enabled.', 'pagemetrics-for-matomo'));
        }

        if (!current_user_can(self::NETWORK_CAPABILITY)) {
            wp_die(esc_html__('You do not have permission to edit these settings.', 'pagemetrics-for-matomo'));
        }

        check_admin_referer('pm_matomo_tracking_network_save');

        $raw = filter_input(INPUT_POST, SettingsRepository::NETWORK_OPTION_KEY, FILTER_DEFAULT, FILTER_REQUIRE_ARRAY);
        $raw = is_array($raw) ? map_deep(wp_unslash($raw), 'sanitize_text_field') : [];

        $sanitized = $this->sanitizeSettings($raw);
        $this->repository->saveNetwork($sanitized);

        $redirect = add_query_arg(
            [
                'page' => self::NETWORK_PAGE_SLUG,
                'updated' => 'true',
            ],
            network_admin_url('settings.php')
        );

        wp_redirect($redirect);
        exit;
    }

    private function addFields(string $pageSlug, bool $isNetwork): void
    {
        $section = $isNetwork ? 'pm_matomo_tracking_network_general' : 'pm_matomo_tracking_general';

        add_settings_field(
            'pm_matomo_tracking_matomo_url' . ($isNetwork ? '_network' : ''),
            esc_html__('Matomo URL', 'pagemetrics-for-matomo'),
            function (array $args): void {
                $this->renderMatomoUrlField($args);
            },
            $pageSlug,
            $section,
            ['is_network' => $isNetwork]
        );

        add_settings_field(
            'pm_matomo_tracking_site_id' . ($isNetwork ? '_network' : ''),
            esc_html__('Default Site ID', 'pagemetrics-for-matomo'),
            function (array $args): void {
                $this->renderSiteIdField($args);
            },
            $pageSlug,
            $section,
            ['is_network' => $isNetwork]
        );

        add_settings_field(
            'pm_matomo_tracking_auth_token' . ($isNetwork ? '_network' : ''),
            esc_html__('Auth Token', 'pagemetrics-for-matomo'),
            function (array $args): void {
                $this->renderAuthTokenField($args);
            },
            $pageSlug,
            $section,
            ['is_network' => $isNetwork]
        );

        add_settings_field(
            'pm_matomo_tracking_downloads' . ($isNetwork ? '_network' : ''),
            esc_html__('Track downloads', 'pagemetrics-for-matomo'),
            function (array $args): void {
                $this->renderDownloadToggleField($args);
            },
            $pageSlug,
            $section,
            ['is_network' => $isNetwork]
        );

        add_settings_field(
            'pm_matomo_tracking_ai_assistant' . ($isNetwork ? '_network' : ''),
            esc_html__('Track AI assistant bots', 'pagemetrics-for-matomo'),
            function (array $args): void {
                $this->renderAiAssistantToggleField($args);
            },
            $pageSlug,
            $section,
            ['is_network' => $isNetwork]
        );

        add_settings_field(
            'pm_matomo_tracking_timeout' . ($isNetwork ? '_network' : ''),
            esc_html__('HTTP timeout (seconds)', 'pagemetrics-for-matomo'),
            function (array $args): void {
                $this->renderTimeoutField($args);
            },
            $pageSlug,
            $section,
            ['is_network' => $isNetwork]
        );
    }

    private function renderSitePage(): void
    {
        if (!current_user_can(self::SITE_CAPABILITY)) {
            return;
        }

        ?>
        <div class="wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
            <?php settings_errors('pm_matomo_tracking'); ?>
            <form method="post" action="options.php">
                <?php
                settings_fields('pm_matomo_tracking');
                do_settings_sections(self::SITE_PAGE_SLUG);
                submit_button();
                ?>
            </form>
        </div>
        <?php
    }

    private function renderNetworkPage(): void
    {
        if (!current_user_can(self::NETWORK_CAPABILITY)) {
            return;
        }

        ?>
        <div class="wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
            <?php settings_errors('pm_matomo_tracking_network'); ?>
            <form method="post" action="edit.php?action=pm_matomo_tracking_network_save">
                <?php wp_nonce_field('pm_matomo_tracking_network_save'); ?>
                <?php do_settings_sections(self::NETWORK_PAGE_SLUG); ?>
                <?php submit_button(); ?>
            </form>
        </div>
        <?php
    }

    private function renderMatomoUrlField(array $args): void
    {
        $isNetwork = (bool) ($args['is_network'] ?? false);
        $settings = $this->getSettingsForContext($isNetwork);
        $placeholder = $this->getNetworkDefaults()->matomoUrl();

        $name = $this->optionFieldName('matomo_url', $isNetwork);
        $value = $settings->matomoUrl();
        ?>
        <input type="url"
               class="regular-text"
               name="<?php echo esc_attr($name); ?>"
               value="<?php echo esc_attr($value); ?>"
               placeholder="<?php echo esc_attr($placeholder ?: 'https://matomo.example.com/'); ?>">
        <?php
    }

    private function renderSiteIdField(array $args): void
    {
        $isNetwork = (bool) ($args['is_network'] ?? false);
        $settings = $this->getSettingsForContext($isNetwork);
        $placeholder = $this->getNetworkDefaults()->defaultSiteId();

        $name = $this->optionFieldName('default_site_id', $isNetwork);
        $value = $settings->defaultSiteId();
        ?>
        <input type="number"
               class="small-text"
               min="1"
               name="<?php echo esc_attr($name); ?>"
               value="<?php echo esc_attr($value !== null ? (string) $value : ''); ?>"
               placeholder="<?php echo esc_attr($placeholder !== null ? (string) $placeholder : ''); ?>">
        <?php
    }

    private function renderAuthTokenField(array $args): void
    {
        $isNetwork = (bool) ($args['is_network'] ?? false);
        $settings = $this->getSettingsForContext($isNetwork);

        $name = $this->optionFieldName('auth_token', $isNetwork);
        $showLabel = __('Show token', 'pagemetrics-for-matomo');
        $hideLabel = __('Hide token', 'pagemetrics-for-matomo');
        $copyLabel = __('Copy', 'pagemetrics-for-matomo');
        $copiedLabel = __('Copied!', 'pagemetrics-for-matomo');
        ?>
        <div class="pagemetrics-for-matomo-auth-token-field">
            <div class="pagemetrics-for-matomo-auth-token-controls">
                <input type="password"
                       class="regular-text code pagemetrics-for-matomo-auth-token-input"
                       name="<?php echo esc_attr($name); ?>"
                       value="<?php echo esc_attr($settings->authToken() ?? ''); ?>"
                       autocomplete="off">
                <button type="button"
                        class="button button-secondary pagemetrics-for-matomo-auth-token-toggle"
                        data-label-show="<?php echo esc_attr($showLabel); ?>"
                        data-label-hide="<?php echo esc_attr($hideLabel); ?>"
                        aria-label="<?php echo esc_attr($showLabel); ?>"
                        aria-pressed="false"><?php echo esc_html($showLabel); ?></button>
                <button type="button"
                        class="button button-secondary pagemetrics-for-matomo-auth-token-copy"
                        data-label-copy="<?php echo esc_attr($copyLabel); ?>"
                        data-label-copied="<?php echo esc_attr($copiedLabel); ?>"><?php echo esc_html($copyLabel); ?></button>
            </div>
            <p class="description">
                <?php echo esc_html__('Optional: required for visitor IP or other authenticated tracking attributes.', 'pagemetrics-for-matomo'); ?>
            </p>
        </div>
        <?php
    }

    public function enqueueAssets(string $hook): void
    {
        $allowedHooks = [
            'settings_page_' . self::SITE_PAGE_SLUG,
            'settings_page_' . self::NETWORK_PAGE_SLUG,
        ];

        if (!in_array($hook, $allowedHooks, true)) {
            return;
        }

        $handle = 'pagemetrics-for-matomo-auth-token';
        $relativePath = 'assets/js/auth-token-field.js';
        $scriptPath = PAGEMETRICS_FOR_MATOMO_PLUGIN_DIR . '/' . $relativePath;
        $scriptUrl = plugins_url($relativePath, PAGEMETRICS_FOR_MATOMO_PLUGIN_FILE);
        $version = file_exists($scriptPath) ? (string) filemtime($scriptPath) : false;

        wp_enqueue_script($handle, $scriptUrl, [], $version ?: false, true);
    }

    private function renderDownloadToggleField(array $args): void
    {
        $isNetwork = (bool) ($args['is_network'] ?? false);
        $settings = $this->getSettingsForContext($isNetwork);

        $name = $this->optionFieldName('download_tracking_enabled', $isNetwork);
        ?>
        <label>
            <input type="checkbox"
                   name="<?php echo esc_attr($name); ?>"
                   value="1"
                <?php checked($settings->downloadTrackingEnabled()); ?>>
            <?php echo esc_html__('Rewrite download links to track Matomo download events before redirecting visitors.', 'pagemetrics-for-matomo'); ?>
        </label>
        <?php
    }

    private function renderAiAssistantToggleField(array $args): void
    {
        $isNetwork = (bool) ($args['is_network'] ?? false);
        $settings = $this->getSettingsForContext($isNetwork);

        $name = $this->optionFieldName('ai_assistant_tracking_enabled', $isNetwork);
        ?>
        <label>
            <input type="checkbox"
                   name="<?php echo esc_attr($name); ?>"
                   value="1"
                <?php checked($settings->aiAssistantTrackingEnabled()); ?>>
            <?php echo esc_html__('Send server-side telemetry to Matomo when AI bots (ChatGPT, Claude, Perplexity, etc.) crawl the site.', 'pagemetrics-for-matomo'); ?>
        </label>
        <?php
    }

    private function renderTimeoutField(array $args): void
    {
        $isNetwork = (bool) ($args['is_network'] ?? false);
        $settings = $this->getSettingsForContext($isNetwork);

        $name = $this->optionFieldName('http_timeout', $isNetwork);
        ?>
        <input type="number"
               class="small-text"
               min="1"
               max="15"
               name="<?php echo esc_attr($name); ?>"
               value="<?php echo esc_attr((string) $settings->httpTimeout()); ?>">
        <p class="description">
            <?php echo esc_html__('Skip Matomo calls if the HTTP client exceeds this timeout.', 'pagemetrics-for-matomo'); ?>
        </p>
        <?php
    }

    private function getSettingsForContext(bool $isNetwork): Settings
    {
        if ($isNetwork) {
            return Settings::fromArray($this->repository->getNetworkSettingsArray());
        }

        $site = Settings::fromArray($this->repository->getSiteSettingsArray());

        if ($site->matomoUrl() === '' && $site->defaultSiteId() === null) {
            // Provide a preview of effective values if no site-specific settings exist.
            return Settings::fromArray(array_merge(
                $this->repository->getNetworkSettingsArray(),
                $this->repository->getSiteSettingsArray()
            ));
        }

        return $site;
    }

    private function getNetworkDefaults(): Settings
    {
        return Settings::fromArray($this->repository->getNetworkSettingsArray());
    }

    private function optionFieldName(string $field, bool $isNetwork): string
    {
        $optionKey = $isNetwork ? SettingsRepository::NETWORK_OPTION_KEY : SettingsRepository::OPTION_KEY;

        return $optionKey . '[' . $field . ']';
    }
}
