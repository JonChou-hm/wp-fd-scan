<?php

namespace SoftminalCache\App\ScriptManager;

use SoftminalCache\App\Cache\Config;
use SoftminalCache\App\Core\Compat;
use SoftminalCache\App\Core\Module;
use SoftminalCache\App\Rewriter\HtmlRewriter;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Script Manager: choose which script and style files load on which pages. Off until a file is
 * given a rule. Files are taken off by WordPress's own queue, never by editing the page.
 */
final class ScriptManager implements Module
{
    public function id(): string
    {
        return 'script-manager';
    }

    public function label(): string
    {
        return __('Script Manager', 'softminal-cache');
    }

    public function defaults(): array
    {
        return ['rules' => []];
    }

    public function sanitize(array $input): array
    {
        return ['rules' => Rules::sanitize($input['rules'] ?? [])];
    }

    public function needsCheck(array $before, array $after): bool
    {
        $was = $this->rules($before);
        foreach ($this->rules($after) as $rule) {
            if (!in_array($rule, $was, true)) {
                return true;
            }
        }

        return false;
    }

    public function isSupported(): bool
    {
        return Compat::overlaps('script-manager') === null;
    }

    public function isEnabled(array $settings): bool
    {
        // Always started: with no rules it only notes which files an administrator's page views load,
        // so the screen can list them and a first rule can be made.
        return true;
    }

    public function affectsOutput(): bool
    {
        return true;
    }

    public function boot(HtmlRewriter $rewriter): void
    {
        if (!$this->isSupported()) {
            return;
        }

        (new Runtime($this->rules(Config::get()), Config::hosts()))->init();
    }

    /**
     * @param array<string, mixed> $settings
     * @return list<array{handle: string, type: string, load: string, pages: list<string>}>
     */
    private function rules(array $settings): array
    {
        $modules = isset($settings['modules']) && is_array($settings['modules']) ? $settings['modules'] : [];
        $section = isset($modules[$this->id()]) && is_array($modules[$this->id()]) ? $modules[$this->id()] : [];

        return $this->sanitize($section)['rules'];
    }
}
