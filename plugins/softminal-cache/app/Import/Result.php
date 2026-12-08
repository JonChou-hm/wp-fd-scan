<?php

namespace SoftminalCache\App\Import;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * What one source would bring over: a settings fragment in our own format, a plain-language list of
 * what was found and can be imported, and a list of what was found but has no equivalent here.
 *
 * A switch is only ever carried over when it was ON in the source; an off switch changes nothing, so
 * an import can add protection and speed but never silently removes a setting that is already on.
 */
final class Result
{
    /** @var array<string, mixed> */
    private array $settings = [];

    /** @var list<string> */
    private array $imported = [];

    /** @var list<string> */
    private array $skipped = [];

    /**
     * Carry over a switch that was on. Dotted path: `mobile_cache` or `modules.js.minify`.
     */
    public function flag(string $path, bool $on, string $label): self
    {
        if ($on) {
            $this->put($path, true);
            $this->imported[] = $label;
        }

        return $this;
    }

    /**
     * Carry over a value (a lifetime, a list of exclusions).
     *
     * @param mixed $value
     */
    public function value(string $path, $value, string $label): self
    {
        $this->put($path, $value);
        $this->imported[] = $label;

        return $this;
    }

    /** Something the source has switched on that this plugin does not do. */
    public function skip(string $label, bool $on = true): self
    {
        if ($on) {
            $this->skipped[] = $label;
        }

        return $this;
    }

    /**
     * @return array{settings: array<string, mixed>, imported: list<string>, skipped: list<string>}
     */
    public function toArray(): array
    {
        return ['settings' => $this->settings, 'imported' => array_values(array_unique($this->imported)), 'skipped' => array_values(array_unique($this->skipped))];
    }

    /** @param mixed $value */
    private function put(string $path, $value): void
    {
        $ref = &$this->settings;
        foreach (explode('.', $path) as $key) {
            if (!isset($ref[$key]) || !is_array($ref[$key])) {
                $ref[$key] = [];
            }
            $ref = &$ref[$key];
        }
        $ref = $value;
    }
}
