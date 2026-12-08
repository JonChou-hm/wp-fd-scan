<?php

namespace SoftminalCache\App\Js;

use SoftminalCache\App\Cache\Config;
use SoftminalCache\App\Check\SelfCheck;
use SoftminalCache\App\Combine\CombinePass;
use SoftminalCache\App\Core\Compat;
use SoftminalCache\App\Core\Module;
use SoftminalCache\App\CriticalCss\CriticalCss;
use SoftminalCache\App\Rewriter\ExclusionList;
use SoftminalCache\App\Rewriter\HtmlRewriter;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * JavaScript optimisation: smaller script files, scripts that load after the page is visible, and
 * the old jQuery Migrate layer removed, neighbouring files combined, and scripts that wait for the
 * visitor (delay). Everything is off
 * until turned on.
 */
final class Js implements Module
{
    public function id(): string
    {
        return 'js';
    }

    public function label(): string
    {
        return __('JavaScript', 'softminal-cache');
    }

    public function defaults(): array
    {
        return ['minify' => false, 'defer' => false, 'jquery_migrate' => false, 'delay' => false, 'combine' => false, 'exclusions' => []];
    }

    public function sanitize(array $input): array
    {
        $clean = $this->defaults();
        foreach (['minify', 'defer', 'jquery_migrate', 'delay', 'combine'] as $flag) {
            if (array_key_exists($flag, $input)) {
                $clean[$flag] = (bool) filter_var($input[$flag], FILTER_VALIDATE_BOOLEAN);
            }
        }

        $clean['exclusions'] = ExclusionList::clean($input['exclusions'] ?? []);

        return $clean;
    }

    public function needsCheck(array $before, array $after): bool
    {
        $was = $this->options($before);
        $now = $this->options($after);
        foreach (['minify', 'defer', 'jquery_migrate', 'delay', 'combine'] as $risky) {
            if ($now[$risky] && !$was[$risky]) {
                return true;
            }
        }

        // Changing what is left alone matters while the options are on.
        return ($now['minify'] || $now['defer'] || $now['delay'] || $now['combine']) && $now['exclusions'] !== $was['exclusions'];
    }

    public function isSupported(): bool
    {
        return Compat::overlaps('js') === null;
    }

    public function isEnabled(array $settings): bool
    {
        return $this->options($settings) !== $this->defaults();
    }

    public function affectsOutput(): bool
    {
        return true;
    }

    public function boot(HtmlRewriter $rewriter): void
    {
        $options = $this->options(Config::get());

        if ($options['jquery_migrate']) {
            add_action('wp_default_scripts', [$this, 'dropMigrate'], 11);
            // The scripts list may already exist by the time this runs.
            global $wp_scripts;
            if ($wp_scripts instanceof \WP_Scripts) {
                $this->dropMigrate($wp_scripts);
            }
        }

        if ($options['defer'] && self::deferSupported()) {
            // Just before each batch of scripts is printed, so scripts added late are included.
            add_action('wp_head', [$this, 'markDeferred'], 8);
            add_action('wp_footer', [$this, 'markDeferred'], 19);
        }

        if ($options['minify']) {
            $rewriter->register(new JsPass($options, Config::hosts()));
        }
        // Same phase, in this order: minify, then combine the smaller copies, then delay the result.
        if ($options['combine']) {
            $rewriter->register(new CombinePass('js', $options, Config::hosts()));
        }
        if ($options['delay']) {
            // The self-check and the CSS generator run delayed scripts at once (the generator must see what they add).
            $rewriter->register(new DelayPass($options, SelfCheck::probeToken() !== null || CriticalCss::generating()));
        }
    }

    /** Core can defer scripts from WordPress 6.3. Before that the option does nothing. */
    public static function deferSupported(): bool
    {
        global $wp_version;

        return version_compare((string) $wp_version, '6.3', '>=');
    }

    /**
     * Ask core to defer the scripts that are registered, except the ones that must stay first. Core
     * then decides, script by script, whether deferring is safe: it keeps a script blocking when another
     * script depends on it, or when an inline script is attached to run right after it.
     */
    public function markDeferred(): void
    {
        global $wp_scripts;
        if (!$wp_scripts instanceof \WP_Scripts) {
            return;
        }

        $exclusions = (array) ($this->options(Config::get())['exclusions'] ?? []);
        foreach ($wp_scripts->registered as $handle => $script) {
            $handle = (string) $handle;
            $src = is_string($script->src) ? $script->src : '';
            if ($src === '' || $wp_scripts->get_data($handle, 'strategy')) {
                continue;
            }
            if (in_array($handle, ['jquery', 'jquery-core', 'jquery-migrate'], true) || JsPass::isJquery($src, $handle . '-js') || JsPass::excluded($exclusions, $handle, $src)) {
                continue;
            }
            $wp_scripts->add_data($handle, 'strategy', 'defer');
        }
    }

    /**
     * Take the compatibility layer out of what jQuery loads with. Only on the public site: the
     * admin and old plugins that call deprecated jQuery functions keep it.
     */
    public function dropMigrate(\WP_Scripts $scripts): void
    {
        if (is_admin() || !isset($scripts->registered['jquery'])) {
            return;
        }
        $jquery = $scripts->registered['jquery'];
        $jquery->deps = array_values(array_diff((array) $jquery->deps, ['jquery-migrate']));
    }

    /**
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    private function options(array $settings): array
    {
        $modules = isset($settings['modules']) && is_array($settings['modules']) ? $settings['modules'] : [];
        $section = isset($modules[$this->id()]) && is_array($modules[$this->id()]) ? $modules[$this->id()] : [];

        return $this->sanitize($section);
    }
}
