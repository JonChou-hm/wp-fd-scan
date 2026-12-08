<?php

namespace SoftminalCache\App;

if (!defined('ABSPATH')) {
    exit;
}

use SoftminalCache\App\Ai\Hooks as AiHooks;
use SoftminalCache\App\Edge\Edge;
use SoftminalCache\Framework\Foundation\Application;
use SoftminalCache\Framework\Http\Routing\Router;
use SoftminalCache\App\Admin\AdminBar;
use SoftminalCache\App\Admin\DeactivationSurvey;
use SoftminalCache\App\Admin\AdminPage;
use SoftminalCache\App\Cache\ConfigFile;
use SoftminalCache\App\Cache\PageCache;
use SoftminalCache\App\Cache\PostOptOut;
use SoftminalCache\App\Cli\Commands;
use SoftminalCache\App\Debug\Log;
use SoftminalCache\App\Core\Compat;
use SoftminalCache\App\Database\Schedule;
use SoftminalCache\App\Images\Bulk;
use SoftminalCache\App\Images\Compress;
use SoftminalCache\App\Images\Gravatar;
use SoftminalCache\App\Core\Modules;
use SoftminalCache\App\Fragments\FragmentCache;
use SoftminalCache\App\Multilingual\Multilingual;

/**
 * Plugin bootstrap. Resolves each component through the Application container
 * and initializes them on run(). Add your own components to COMPONENTS.
 */
class Plugin
{
    private static ?self $instance = null;

    private Application $app;

    /**
     * Component instances, in initialization order.
     *
     * @var array<class-string, object>
     */
    private array $components = [];

    /** Classes exposing an init() method; booted in this order. */
    private const COMPONENTS = [
        Router::class,
        Compat::class,
        PageCache::class,
        PostOptOut::class,
        Multilingual::class,
        Modules::class,
        AdminPage::class,
        AdminBar::class,
        DeactivationSurvey::class,
        Schedule::class,
        Bulk::class,
        Compress::class,
        Gravatar::class,
        ConfigFile::class,
        Log::class,
        Commands::class,
        Edge::class,
        FragmentCache::class,
        AiHooks::class,
    ];

    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct()
    {
        $this->app = Application::getInstance();

        // Apply pending schema upgrades once per deployed version.
        $this->app->booting(function () {
            Install::maybeUpgrade();
        });

        foreach (self::COMPONENTS as $class) {
            $this->components[$class] = $this->app->make($class);
        }
    }

    public function app(): Application
    {
        return $this->app;
    }

    public function run(): void
    {
        foreach ($this->components as $component) {
            if (method_exists($component, 'init')) {
                $component->init();
            }
        }

        $this->app->boot();
    }
}
