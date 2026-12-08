<?php

namespace SoftminalCache\App\Fonts;

use SoftminalCache\App\Cache\Config;
use SoftminalCache\App\Core\Compat;
use SoftminalCache\App\Core\Module;
use SoftminalCache\App\Rewriter\HtmlRewriter;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Fonts: host Google Fonts on this site, show text while fonts load, preload the main fonts.
 * Everything is off until turned on.
 */
final class Fonts implements Module
{
    public function id(): string
    {
        return 'fonts';
    }

    public function label(): string
    {
        return __('Fonts', 'softminal-cache');
    }

    public function defaults(): array
    {
        return ['local_google' => false, 'swap' => false, 'preload' => false];
    }

    public function sanitize(array $input): array
    {
        $clean = $this->defaults();
        foreach (array_keys($clean) as $flag) {
            if (array_key_exists($flag, $input)) {
                $clean[$flag] = (bool) filter_var($input[$flag], FILTER_VALIDATE_BOOLEAN);
            }
        }

        return $clean;
    }

    public function needsCheck(array $before, array $after): bool
    {
        $was = $this->options($before);
        $now = $this->options($after);

        // Moving fonts or loading them early can break a page; showing text sooner cannot.
        return ($now['local_google'] && !$was['local_google']) || ($now['preload'] && !$was['preload']);
    }

    public function isSupported(): bool
    {
        return Compat::overlaps('fonts') === null;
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
        // A copy that was asked for finishes even if the switch is turned off meanwhile.
        add_action(GoogleFonts::FETCH_HOOK, [GoogleFonts::class, 'run']);

        $options = self::settings();
        if ($options !== $this->defaults()) {
            $rewriter->register(new FontsPass($options));
        }
    }

    /**
     * The cleaned settings of this module as saved now.
     *
     * @return array<string, mixed>
     */
    public static function settings(): array
    {
        return (new self())->options(Config::get());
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
