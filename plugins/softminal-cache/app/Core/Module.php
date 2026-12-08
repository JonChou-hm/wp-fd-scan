<?php

namespace SoftminalCache\App\Core;

use SoftminalCache\App\Cache\Config;
use SoftminalCache\App\Rewriter\HtmlRewriter;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * A feature that can be switched on and off on its own. Modules never call
 * each other; they share data through the rewriter and WordPress hooks.
 *
 * @phpstan-import-type Settings from Config
 */
interface Module
{
    /** Stable name, e.g. "bloat". Also the key of the module's settings. */
    public function id(): string;

    /** Plain-language name for the history ("Bloat settings changed"). */
    public function label(): string;

    /**
     * The module's own settings with their default values.
     *
     * @return array<string, mixed>
     */
    public function defaults(): array;

    /**
     * Clean saved or submitted settings: known keys only, right types, allowed values; anything
     * missing takes its default.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function sanitize(array $input): array;

    /**
     * Whether this settings change should be followed by the self-check: it turned on something that
     * can break pages (scripts, markup), as opposed to a harmless tweak.
     *
     * @param array<string, mixed> $before Settings before the change.
     * @param array<string, mixed> $after  Settings after the change.
     */
    public function needsCheck(array $before, array $after): bool;

    /** Whether this server can run the module (PHP extensions, versions, no conflicting plugin). */
    public function isSupported(): bool;

    /**
     * @param Settings $settings
     */
    public function isEnabled(array $settings): bool;

    /** True for modules that change the page's HTML or assets; Safe Mode skips them. */
    public function affectsOutput(): bool;

    /** Add hooks and register passes with the rewriter. Runs once per request, on `init`. */
    public function boot(HtmlRewriter $rewriter): void;
}
