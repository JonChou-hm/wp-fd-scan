<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
namespace AIST\Core;

use AIST\Admin\Admin;
use AIST\Services\Detector;
use AIST\Services\Generator;
use AIST\Services\Router;
use AIST\Services\Robots;
use AIST\Services\ClassicSitemap;
use AIST\Services\OptimizationMethodology;

if (!defined('ABSPATH')) {
    exit;
}

final class Plugin
{
    private static ?Plugin $instance = null;

    public static function instance(): Plugin
    {
        return self::$instance ??= new self();
    }

    public function boot(): void
    {
        Generator::instance();
        Router::instance();
        Detector::instance();
        BootProviderRegistry::boot(BootProviderRegistry::PHASE_AFTER_DETECTOR);
        Robots::instance();
        BootProviderRegistry::boot(BootProviderRegistry::PHASE_AFTER_ROBOTS);
        // Classic sitemap is a stateless Free-ready module; loading the class registers no public side effects.
        if (FeatureRegistry::enabled('classic_sitemap')) {
            ClassicSitemap::register_hooks();
        }
        Admin::instance();
        add_filter('all_plugins', [$this, 'localizePluginDescription']);

        add_action('init', [Activator::class, 'maybe_run_deferred_setup'], 2);

        $installedVersion = (string) get_option('aist_plugin_version', '');
        $installedBuild = (string) get_option('aist_plugin_build', '');
        if ($installedVersion !== AIST_VERSION || $installedBuild !== AIST_BUILD) {
            Activator::upgrade($installedVersion, $installedBuild);
        } else {
            Activator::ensure_defaults();
        }
    }

    /**
     * @param array<mixed> $plugins
     * @return array<mixed>
     */
    public function localizePluginDescription(array $plugins): array
    {
        $basename = function_exists('plugin_basename') ? plugin_basename(AIST_PLUGIN_FILE) : 'pirat-ai-discovery-toolkit/pirat-ai-discovery-toolkit.php';
        if (isset($plugins[$basename]) && is_array($plugins[$basename])) {
            $plugins[$basename]['Description'] = OptimizationMethodology::pluginDescription();
        }
        return $plugins;
    }
}
