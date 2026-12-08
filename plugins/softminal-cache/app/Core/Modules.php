<?php

namespace SoftminalCache\App\Core;

use SoftminalCache\App\Cache\Config;
use SoftminalCache\App\Check\Probe;
use SoftminalCache\App\Check\SelfCheck;
use SoftminalCache\App\Bloat\Bloat;
use SoftminalCache\App\Cdn\Cdn;
use SoftminalCache\App\Css\Css;
use SoftminalCache\App\Fonts\Fonts;
use SoftminalCache\App\Fragments\Fragments;
use SoftminalCache\App\Hints\Hints;
use SoftminalCache\App\Html\Html;
use SoftminalCache\App\Images\Images;
use SoftminalCache\App\Js\Js;
use SoftminalCache\App\ScriptManager\ScriptManager;
use SoftminalCache\App\Rewriter\HtmlRewriter;
use SoftminalCache\App\Rewriter\Output;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Registry of the plugin's modules. Each one boots inside a guard: if it
 * throws, that module is left off and the reason is recorded, and the site
 * keeps loading.
 */
final class Modules
{
    /**
     * Every module, in boot order. Add new ones here.
     *
     * @var list<class-string<Module>>
     */
    const LIST = [Bloat::class, Js::class, Css::class, Html::class, Fonts::class, Images::class, ScriptManager::class, Cdn::class, Hints::class, Fragments::class];

    const STATE_KEY = 'module_errors';

    /**
     * What a brand-new install turns on (the plan's Safe profile). Upgrades from 0.1 start with every
     * module off, because turning them on changes pages that were not changed before.
     */
    const SAFE_PROFILE = ['bloat' => ['emoji' => true], 'images' => ['lazy' => true, 'iframes' => true, 'dimensions' => true]];

    private HtmlRewriter $rewriter;
    private Output $output;

    /** @var list<class-string<Module>> */
    private array $classes;

    /**
     * @param list<class-string<Module>> $classes Defaults to LIST; tests pass their own.
     */
    public function __construct(array $classes = self::LIST)
    {
        $this->classes  = $classes;
        $this->rewriter = new HtmlRewriter();
        $this->output   = new Output($this->rewriter);
    }

    public function init(): void
    {
        $this->output->init();
        add_action('init', [$this, 'boot'], 5);
    }

    /**
     * Every module's default settings, by module id.
     *
     * @param list<class-string<Module>>|null $classes
     * @return array<string, array<string, mixed>>
     */
    public static function defaults(?array $classes = null): array
    {
        $all = [];
        foreach ($classes ?? self::LIST as $class) {
            $module = new $class();
            $all[$module->id()] = $module->defaults();
        }

        return $all;
    }

    /**
     * Default settings for a brand-new install: the defaults with the Safe profile applied.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function fresh(): array
    {
        $all = self::defaults();
        foreach (self::SAFE_PROFILE as $id => $overrides) {
            $all[$id] = array_merge($all[$id] ?? [], $overrides);
        }

        return $all;
    }

    /**
     * Clean submitted module settings. Each module's section is laid over what is stored for it, so
     * sending one field never resets the others, and unknown modules are dropped.
     *
     * @param array<array-key, mixed>                  $input
     * @param array<string, array<string, mixed>>      $stored
     * @param list<class-string<Module>>|null          $classes
     * @return array<string, array<string, mixed>>
     */
    public static function sanitize(array $input, array $stored = [], ?array $classes = null): array
    {
        $clean = [];
        foreach ($classes ?? self::LIST as $class) {
            $module  = new $class();
            $id      = $module->id();
            $given   = isset($input[$id]) && is_array($input[$id]) ? $input[$id] : [];
            $clean[$id] = $module->sanitize(array_merge($stored[$id] ?? [], $given));
        }

        return $clean;
    }

    /**
     * Whether any module wants the site checked after this change.
     *
     * @param array<string, mixed>             $before
     * @param array<string, mixed>             $after
     * @param list<class-string<Module>>|null  $classes
     */
    public static function needsCheck(array $before, array $after, ?array $classes = null): bool
    {
        foreach ($classes ?? self::LIST as $class) {
            if ((new $class())->needsCheck($before, $after)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The history label for a settings change that only touched modules, or null.
     *
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     * @param list<class-string<Module>>|null $classes
     */
    public static function describe(array $before, array $after, ?array $classes = null): ?string
    {
        foreach ($classes ?? self::LIST as $class) {
            $module = new $class();
            $id     = $module->id();
            if (($before['modules'][$id] ?? null) !== ($after['modules'][$id] ?? null)) {
                /* translators: %s: name of a feature, e.g. "Bloat" */
                return sprintf(__('%s settings changed', 'softminal-cache'), $module->label());
            }
        }

        return null;
    }

    public function rewriter(): HtmlRewriter
    {
        return $this->rewriter;
    }

    public function boot(): void
    {
        $settings = Config::get();
        $safeMode = SafeMode::active();
        $errors   = [];

        foreach ($this->classes as $class) {
            $id = $class;
            try {
                $module = new $class();
                $id     = $module->id();

                if (!$module->isSupported() || !$module->isEnabled($settings)) {
                    continue;
                }
                if ($safeMode && $module->affectsOutput()) {
                    continue;
                }

                $module->boot($this->rewriter);
            } catch (\Throwable $error) {
                $errors[$id] = $error->getMessage();
            }
        }

        // The self-check's own page loads carry an error collector (only with a valid one-time token).
        $probe = SelfCheck::probeToken();
        if ($probe !== null) {
            $this->rewriter->register(new Probe($probe));
        }

        /**
         * Register your own optimisation pass. Passes run in phase order on every
         * front-end HTML page, never in Safe Mode, and are skipped if they throw.
         *
         * @param HtmlRewriter $rewriter Call register() with a SoftminalCache\App\Rewriter\Pass.
         */
        do_action('softminal_cache_register_passes', $this->rewriter);

        $this->recordErrors($errors);
    }

    /**
     * Modules that failed to boot on the latest request, for the dashboard.
     *
     * @return array<string, string>
     */
    public static function errors(): array
    {
        $errors = Config::state()[self::STATE_KEY] ?? [];

        return is_array($errors) ? $errors : [];
    }

    /**
     * Written only when something changed, so a healthy site never touches the database here.
     *
     * @param array<string, string> $errors
     */
    private function recordErrors(array $errors): void
    {
        if ($errors !== self::errors()) {
            Config::updateState([self::STATE_KEY => $errors]);
        }
    }
}
