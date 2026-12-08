<?php
declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Core;

use JetpackSocialPostCustomizer\Contracts\HookableInterface;
use JetpackSocialPostCustomizer\Providers\ApplicationServiceProvider;
use JetpackSocialPostCustomizer\Admin\Menu;
use JetpackSocialPostCustomizer\Admin\Dashboard;
use JetpackSocialPostCustomizer\Admin\SettingsPage;
use JetpackSocialPostCustomizer\Admin\Preview\PreviewPage;
use JetpackSocialPostCustomizer\Admin\Assets;
use JetpackSocialPostCustomizer\Admin\Ajax;
use JetpackSocialPostCustomizer\REST\Routes;
use JetpackSocialPostCustomizer\Integrations\JetpackHooks;
use JetpackSocialPostCustomizer\Admin\Tools\LanguageBuilderAction;

defined('ABSPATH') || exit;

final class Application
{

    /**
     * Register core services.
     */
    protected function registerCoreServices(): void
    {
        // Placeholder for Ver.3.0 LTS integration.
    }

    private static ?self $instance = null;
    private ServiceContainer $container;
    private HookLoader $loader;
    private bool $booted = false;

    private function __construct()
    {
        $this->container = new ServiceContainer();
        $this->loader = new HookLoader();
    }

    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function boot(): void
    {
        if ($this->booted) {
            return;
        }

        $this->registerCoreServices();
        $this->registerProviders();
        $this->registerHooks();
        $this->loader->boot();
        $this->booted = true;

        do_action('jspc_application_booted', $this);
    }

    private function registerProviders(): void
    {
        $provider = new ApplicationServiceProvider();
        
        $provider->register($this->container);
        $provider->boot($this->container);
    }

    private function registerHooks(): void
    {
        foreach ($this->hookables() as $class) {
            if (!$this->container->has($class)) {
                continue;
            }
            $instance = $this->container->get($class);
            if ($instance instanceof HookableInterface) {
                $this->loader->register($instance);
            }
        }
    }

    /** @return array<class-string> */
    private function hookables(): array
    {
        return [
            Menu::class,
            Dashboard::class,
            SettingsPage::class,
            PreviewPage::class,
            Assets::class,
            Ajax::class,
            Routes::class,
            JetpackHooks::class,
            LanguageBuilderAction::class,
        ];
    }

    public function container(): ServiceContainer
    {
        return $this->container;
    }

    public function loader(): HookLoader
    {
        return $this->loader;
    }

    public function booted(): bool
    {
        return $this->booted;
    }
}
