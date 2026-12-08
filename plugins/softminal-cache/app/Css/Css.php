<?php

namespace SoftminalCache\App\Css;

use SoftminalCache\App\Cache\Config;
use SoftminalCache\App\Combine\CombinePass;
use SoftminalCache\App\Core\Compat;
use SoftminalCache\App\Core\Module;
use SoftminalCache\App\CriticalCss\CriticalCss;
use SoftminalCache\App\CriticalCss\CriticalCssPass;
use SoftminalCache\App\Rewriter\ExclusionList;
use SoftminalCache\App\Rewriter\HtmlRewriter;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * CSS optimisation: smaller stylesheet files and inline styles, and neighbouring files combined.
 * Off until turned on.
 */
final class Css implements Module
{
    public function id(): string
    {
        return 'css';
    }

    public function label(): string
    {
        return __('CSS', 'softminal-cache');
    }

    public function defaults(): array
    {
        return ['minify' => false, 'combine' => false, 'critical' => false, 'unused' => false, 'exclusions' => [], 'safelist' => []];
    }

    public function sanitize(array $input): array
    {
        $clean = $this->defaults();
        foreach (['minify', 'combine', 'critical', 'unused'] as $flag) {
            if (array_key_exists($flag, $input)) {
                $clean[$flag] = (bool) filter_var($input[$flag], FILTER_VALIDATE_BOOLEAN);
            }
        }
        $clean['exclusions'] = ExclusionList::clean($input['exclusions'] ?? []);
        $clean['safelist']   = ExclusionList::clean($input['safelist'] ?? []);

        return $clean;
    }

    public function needsCheck(array $before, array $after): bool
    {
        $was = $this->options($before);
        $now = $this->options($after);

        foreach (['minify', 'combine', 'critical', 'unused'] as $risky) {
            if ($now[$risky] && !$was[$risky]) {
                return true;
            }
        }

        return ($now['minify'] || $now['combine'] || $now['critical'] || $now['unused']) && $now['exclusions'] !== $was['exclusions'];
    }

    public function isSupported(): bool
    {
        return Compat::overlaps('css') === null;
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
        if ($options['minify']) {
            $rewriter->register(new CssPass($options, Config::hosts()));
        }
        // After minify (same phase, registered later), so the smaller copies are what gets combined.
        if ($options['combine']) {
            $rewriter->register(new CombinePass('css', $options, Config::hosts()));
        }
        // Last in the phase, on the final addresses. Never on the generator's own page loads: it reads the full CSS.
        if (($options['critical'] || $options['unused']) && !CriticalCss::generating()) {
            $rewriter->register(new CriticalCssPass($options, Config::hosts()));
        }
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
