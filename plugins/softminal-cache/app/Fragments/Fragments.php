<?php

namespace SoftminalCache\App\Fragments;

use SoftminalCache\App\Cache\Config;
use SoftminalCache\App\Core\Module;
use SoftminalCache\App\Rewriter\HtmlRewriter;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Widget cache (G11): the switch on Cache → Widgets and fragments. The fragment cache itself
 * (FragmentCache, `softminal_cache_fragment()`) is always there for theme and plugin code; this module
 * only decides whether classic widgets use it. Off until turned on; Safe Mode skips it.
 */
final class Fragments implements Module
{
    /** Allowed "Keep widgets for" values, in seconds. */
    const LIFETIMES = [3600, 21600, 43200, 86400];

    public function id(): string
    {
        return 'fragments';
    }

    public function label(): string
    {
        return __('Widget cache', 'softminal-cache');
    }

    public function defaults(): array
    {
        return ['widgets' => false, 'logged_in' => false, 'lifetime' => 21600];
    }

    public function sanitize(array $input): array
    {
        $clean = $this->defaults();
        foreach (['widgets', 'logged_in'] as $flag) {
            if (array_key_exists($flag, $input)) {
                $clean[$flag] = (bool) filter_var($input[$flag], FILTER_VALIDATE_BOOLEAN);
            }
        }
        $lifetime = isset($input['lifetime']) ? (int) $input['lifetime'] : 0;
        if (in_array($lifetime, self::LIFETIMES, true)) {
            $clean['lifetime'] = $lifetime;
        }

        return $clean;
    }

    /** A kept widget that should not have been kept shows the wrong thing: worth a check. */
    public function needsCheck(array $before, array $after): bool
    {
        return $this->options($after)['widgets'] && !$this->options($before)['widgets'];
    }

    public function isSupported(): bool
    {
        return true;
    }

    public function isEnabled(array $settings): bool
    {
        return (bool) $this->options($settings)['widgets'];
    }

    public function affectsOutput(): bool
    {
        return true;
    }

    public function boot(HtmlRewriter $rewriter): void
    {
        $options = $this->options(Config::get());
        (new WidgetCache((int) $options['lifetime'], (bool) $options['logged_in']))->register();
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
