<?php

namespace SoftminalCache\App\Html;

use SoftminalCache\App\Cache\Config;
use SoftminalCache\App\Core\Compat;
use SoftminalCache\App\Core\Module;
use SoftminalCache\App\Rewriter\HtmlRewriter;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * HTML optimisation: the page itself made smaller (spaces and comments). Off until turned on.
 */
final class Html implements Module
{
    public function id(): string
    {
        return 'html';
    }

    public function label(): string
    {
        return __('HTML', 'softminal-cache');
    }

    public function defaults(): array
    {
        return ['minify' => false];
    }

    public function sanitize(array $input): array
    {
        $clean = $this->defaults();
        if (array_key_exists('minify', $input)) {
            $clean['minify'] = (bool) filter_var($input['minify'], FILTER_VALIDATE_BOOLEAN);
        }

        return $clean;
    }

    public function needsCheck(array $before, array $after): bool
    {
        return $this->options($after)['minify'] && !$this->options($before)['minify'];
    }

    public function isSupported(): bool
    {
        return Compat::overlaps('html') === null;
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
        if ($this->options(Config::get())['minify']) {
            $rewriter->register(new HtmlPass());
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
