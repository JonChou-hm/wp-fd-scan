<?php
namespace Zadex\Theme\Compat;

defined('ABSPATH') || exit;

/**
 * Theme-specific header/footer integration for classic themes that render their header and footer through
 * their own action hooks (Astra's `astra_header`, GeneratePress' `generate_header` ...). Replacing the callbacks
 * of those hooks keeps the theme's document wrappers (`#page`, containers, skip links) intact, which the
 * generic fallback (swapping the whole header.php / footer.php) cannot.
 *
 * A part without a hook (null) uses the generic fallback (see ThemeSupport).
 */
abstract class ThemeCompat
{
    /** Parent theme directory names (get_template()) this compat applies to. */
    abstract public static function themes(): array;

    /** Action that renders the theme's header markup, or null for the generic fallback. */
    abstract public function header_hook(): ?string;

    /** Action that renders the theme's footer markup, or null for the generic fallback. */
    abstract public function footer_hook(): ?string;

    public function hook(string $part): ?string
    {
        return $part === 'header' ? $this->header_hook() : ($part === 'footer' ? $this->footer_hook() : null);
    }

    /**
     * Replaces the theme's callbacks on the part's hook with `$render`. Returns false when this theme has no
     * hook for the part (the caller then uses the generic fallback).
     */
    public function replace(string $part, callable $render): bool
    {
        $hook = $this->hook($part);
        if ($hook === null) {
            return false;
        }
        remove_all_actions($hook);
        add_action($hook, $render);
        return true;
    }

    /** @return array<string, class-string<ThemeCompat>> slug => class */
    public static function registry(): array
    {
        return [
            'astra'           => Astra::class,
            'generatepress'   => GeneratePress::class,
            'oceanwp'         => OceanWP::class,
            'kadence'         => Kadence::class,
            'hello-elementor' => HelloElementor::class,
            'blocksy'         => Blocksy::class,
            'neve'            => Neve::class,
        ];
    }

    /** Compat slug for a parent theme directory ('' when none). */
    public static function detect(string $template): string
    {
        foreach (self::registry() as $slug => $class) {
            if (in_array($template, $class::themes(), true)) {
                return $slug;
            }
        }
        return '';
    }

    public static function make(string $slug): ?ThemeCompat
    {
        $class = self::registry()[$slug] ?? null;
        return $class ? new $class() : null;
    }
}
