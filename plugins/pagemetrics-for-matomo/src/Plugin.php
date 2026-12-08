<?php

declare(strict_types=1);

namespace Pagemachine\WordPress\MatomoTracking;

use Pagemachine\WordPress\MatomoTracking\Admin\SettingsPage;
use Pagemachine\WordPress\MatomoTracking\Config\SettingsRepository;
use Pagemachine\WordPress\MatomoTracking\Logger\WpLogger;
use Pagemachine\WordPress\MatomoTracking\Matomo\MatomoClientFactory;
use Pagemachine\WordPress\MatomoTracking\Tracking\AiBotDetector;
use Pagemachine\WordPress\MatomoTracking\Tracking\AiAssistantTracker;
use Pagemachine\WordPress\MatomoTracking\Tracking\DownloadTracker;
use Pagemachine\WordPress\MatomoTracking\Tracking\PageViewTracker;
use Psr\Log\LoggerInterface;

use function add_action;
use function add_filter;
use function admin_url;
use function current_user_can;
use function esc_html__;
use function esc_url;
use function sprintf;

final class Plugin
{
    private bool $bootstrapped = false;

    private ServiceContainer $container;

    public function __construct(?ServiceContainer $container = null)
    {
        $this->container = $container ?? new ServiceContainer();
    }

    public function bootstrap(): void
    {
        if ($this->bootstrapped) {
            return;
        }

        $this->registerServices();
        $this->registerHooks();

        $this->bootstrapped = true;
    }

    /**
     * Register lazily-instantiated services in the local container.
     * Each closure is invoked the first time the corresponding service is requested.
     */
    private function registerServices(): void
    {
        // PSR-3 logger that respects WP_DEBUG.
        $this->container->set(LoggerInterface::class, static fn (): LoggerInterface => new WpLogger());

        // Repository responsible for reading/writing plugin settings (site + network).
        $this->container->set(SettingsRepository::class, static fn (): SettingsRepository => new SettingsRepository());

        // Factory that builds Matomo client instances along with HTTP dependencies.
        $this->container->set(MatomoClientFactory::class, fn (ServiceContainer $container): MatomoClientFactory => new MatomoClientFactory(
            $container->get(LoggerInterface::class)
        ));

        // Settings page handler used in both site and network admin contexts.
        $this->container->set(SettingsPage::class, fn (ServiceContainer $container): SettingsPage => new SettingsPage(
            $container->get(SettingsRepository::class)
        ));

        // Tracks front-end page views on template_redirect.
        $this->container->set(PageViewTracker::class, fn (ServiceContainer $container): PageViewTracker => new PageViewTracker(
            $container->get(SettingsRepository::class),
            $container->get(MatomoClientFactory::class),
            $container->get(LoggerInterface::class)
        ));

        $this->container->set(AiBotDetector::class, static fn (): AiBotDetector => new AiBotDetector());

        $this->container->set(AiAssistantTracker::class, fn (ServiceContainer $container): AiAssistantTracker => new AiAssistantTracker(
            $container->get(SettingsRepository::class),
            $container->get(MatomoClientFactory::class),
            $container->get(AiBotDetector::class),
            $container->get(LoggerInterface::class)
        ));

        // Handles download link rewriting and redirect-based tracking.
        $this->container->set(DownloadTracker::class, fn (ServiceContainer $container): DownloadTracker => new DownloadTracker(
            $container->get(SettingsRepository::class),
            $container->get(MatomoClientFactory::class),
            $container->get(LoggerInterface::class)
        ));
    }

    /**
     * Attach WordPress actions/filters that wire the plugin into the runtime.
     */
    private function registerHooks(): void
    {
        // Site admin: register settings/fields during the admin bootstrap.
        add_action('admin_init', function (): void {
            $this->container->get(SettingsPage::class)->registerSettings();
        });

        // Site admin menu: adds the “Pagemetrics for Matomo” entry under Settings.
        add_action('admin_menu', function (): void {
            $this->container->get(SettingsPage::class)->registerMenu();
        });

        // Admin assets: enqueue scripts used on the settings screens.
        add_action('admin_enqueue_scripts', function (string $hookSuffix): void {
            $this->container->get(SettingsPage::class)->enqueueAssets($hookSuffix);
        });

        // Network admin menu: exposes the network-wide defaults page when multisite is enabled.
        add_action('network_admin_menu', function (): void {
            $this->container->get(SettingsPage::class)->registerNetworkMenu();
        });

        // Network settings form submission handler (`edit.php?action=pm_matomo_tracking_network_save`).
        add_action('network_admin_edit_pm_matomo_tracking_network_save', function (): void {
            $this->container->get(SettingsPage::class)->handleNetworkSave();
        });

        // AI bot tracking: runs before PageViewTracker (priority 20) to allow suppression.
        add_action('template_redirect', function (): void {
            $this->container->get(AiAssistantTracker::class)->trackCurrentRequest();
        }, 1);

        // Early init: registers query vars, content filters, and redirect handler for downloads.
        add_action('init', function (): void {
            $this->container->get(DownloadTracker::class)->init();
        });

        // Front-end lifecycle: after the main query resolves, track the current request if eligible.
        add_action('template_redirect', function (): void {
            $this->container->get(PageViewTracker::class)->trackCurrentRequest();
        }, 20);

        // Plugin list: add a shortcut to the settings page on the plugins screen.
        add_filter('plugin_action_links_' . PAGEMETRICS_FOR_MATOMO_PLUGIN_BASENAME, function (array $links): array {
            if (current_user_can('manage_options')) {
                $settingsUrl = admin_url('options-general.php?page=' . SettingsPage::SITE_PAGE_SLUG);
                $links[] = sprintf(
                    '<a href="%s">%s</a>',
                    esc_url($settingsUrl),
                    esc_html__('Settings', 'pagemetrics-for-matomo')
                );
            }

            return $links;
        });
    }
}
