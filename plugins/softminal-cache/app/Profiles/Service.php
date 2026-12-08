<?php

namespace SoftminalCache\App\Profiles;

use SoftminalCache\App\Cache\Config;
use SoftminalCache\App\Core\SafeMode;
use SoftminalCache\App\Images\Formats;
use SoftminalCache\App\Js\Js;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The WordPress side of profiles: what this server supports, the profiles as the screen shows them,
 * and the file a profile is exported to and imported from.
 *
 * @phpstan-import-type Flat from Profiles
 * @phpstan-import-type Supports from Profiles
 */
final class Service
{
    const MARKER    = 'softminal-cache-profile';
    const MAX_BYTES = 50000;

    /** @return Supports */
    public static function supports(): array
    {
        $formats = Formats::supported();

        return ['defer' => Js::deferSupported(), 'webp' => $formats['webp'], 'avif' => $formats['avif']];
    }

    /** @return array<string, Flat> */
    public static function fragments(): array
    {
        return Profiles::fragments(Config::fresh(), self::supports());
    }

    /** The profile the current settings match: safe, balanced, aggressive or custom. */
    public static function active(): string
    {
        return Profiles::detect(Config::get(), self::fragments());
    }

    /**
     * Everything the Dashboard and the compare view need.
     *
     * @return array<string, mixed>
     */
    public static function payload(): array
    {
        $fragments = self::fragments();
        $settings  = Config::get();
        $active    = Profiles::detect($settings, $fragments);

        $cards = [];
        foreach (self::cards() as $id => $card) {
            $fragment = $fragments[$id] ?? [];
            $cards[] = [
                'id'          => $id,
                'label'       => $card['label'],
                'description' => $card['description'],
                'expert'      => $card['expert'],
                'active'      => $id === $active,
                'changes'     => count(Profiles::changes($settings, $fragment)),
                'input'       => Profiles::toInput($fragment),
                'switchLabel' => self::switchLabel($id),
            ];
        }
        $cards[] = [
            'id'          => Profiles::CUSTOM,
            'label'       => __('Custom', 'softminal-cache'),
            'description' => __('Your own mix. Becomes active when you change any option.', 'softminal-cache'),
            'expert'      => false,
            'active'      => $active === Profiles::CUSTOM,
            'changes'     => 0,
            'input'       => [],
            'switchLabel' => '',
        ];

        return [
            'active'   => $active,
            'profiles' => $cards,
            'table'    => self::table($fragments),
            'safeMode' => SafeMode::active(),
        ];
    }

    /**
     * Switch to a profile: save its settings under a history entry. Returns null for an unknown id.
     *
     * @return array<string, mixed>|null The saved settings.
     */
    public static function switchTo(string $id): ?array
    {
        $fragments = self::fragments();
        if (!isset($fragments[$id])) {
            return null;
        }

        return Config::save(Profiles::toInput($fragments[$id]), self::switchLabel($id));
    }

    /** "Profile: Safe → Balanced". */
    public static function switchLabel(string $to): string
    {
        $names = self::names();
        $from  = self::active();

        /* translators: 1: name of the profile that was active, 2: name of the profile switched to */
        return sprintf(__('Profile: %1$s → %2$s', 'softminal-cache'), $names[$from] ?? $names[Profiles::CUSTOM], $names[$to] ?? $to);
    }

    /**
     * The current setup, over the paths profiles control, as a file to keep or move to another site.
     *
     * @return array<string, mixed>
     */
    public static function export(): array
    {
        $settings = Config::get();
        $values   = [];
        foreach (Profiles::paths(self::supports()) as $path) {
            $value = Profiles::read($settings, $path);
            if ($value !== null) {
                $values[$path] = $value;
            }
        }

        return [
            'format'   => self::MARKER,
            'version'  => defined('SOFTMINAL_CACHE_VERSION') ? SOFTMINAL_CACHE_VERSION : '',
            'exported' => gmdate('c'),
            'profile'  => $values,
        ];
    }

    public static function filename(): string
    {
        return 'softminal-cache-profile-' . gmdate('Y-m-d') . '.json';
    }

    /**
     * What a profile file would change, or null when it is not one of ours. Nothing is applied here.
     *
     * @return array{input: array<string, mixed>, changes: int}|null
     */
    public static function preview(string $json): ?array
    {
        $values = Profiles::parseImport($json, self::MARKER, self::MAX_BYTES, Profiles::paths(self::supports()));
        if ($values === null) {
            return null;
        }

        return ['input' => Profiles::toInput($values), 'changes' => count(Profiles::changes(Config::get(), $values))];
    }

    /**
     * @return array<string, array{label: string, description: string, expert: bool}>
     */
    private static function cards(): array
    {
        return [
            Profiles::SAFE       => [
                'label'       => __('Safe', 'softminal-cache'),
                'description' => __('Won’t break your site. Recommended for everyone.', 'softminal-cache'),
                'expert'      => false,
            ],
            Profiles::BALANCED   => [
                'label'       => __('Balanced', 'softminal-cache'),
                'description' => __('Faster. Adds defer JS, smaller files and bloat removal.', 'softminal-cache'),
                'expert'      => false,
            ],
            Profiles::AGGRESSIVE => [
                'label'       => __('Aggressive', 'softminal-cache'),
                'description' => __('Fastest. Removes more of what WordPress loads and preloads fonts.', 'softminal-cache'),
                'expert'      => true,
            ],
        ];
    }

    /** @return array<string, string> */
    private static function names(): array
    {
        return [
            Profiles::SAFE       => __('Safe', 'softminal-cache'),
            Profiles::BALANCED   => __('Balanced', 'softminal-cache'),
            Profiles::AGGRESSIVE => __('Aggressive', 'softminal-cache'),
            Profiles::CUSTOM     => __('Custom', 'softminal-cache'),
        ];
    }

    /**
     * The comparison table with its rows' words in the person's language.
     *
     * @param array<string, Flat> $fragments
     * @return list<array<string, mixed>>
     */
    private static function table(array $fragments): array
    {
        $labels = [
            'page-cache'   => __('Page cache + preload', 'softminal-cache'),
            'browser'      => __('Browser cache, GZIP/Brotli', 'softminal-cache'),
            'minify'       => __('Minify CSS and JS', 'softminal-cache'),
            'combine'      => __('Combine CSS and JS', 'softminal-cache'),
            'defer'        => __('Load scripts after the page is visible (defer JS)', 'softminal-cache'),
            'delay'        => __('Delay scripts until someone interacts', 'softminal-cache'),
            'unused-css'   => __('Remove unused CSS', 'softminal-cache'),
            'critical'     => __('Critical CSS', 'softminal-cache'),
            'lazy'         => __('Lazy-load images and iframes', 'softminal-cache'),
            'lazy-bg'      => __('Lazy-load background images', 'softminal-cache'),
            'youtube'      => __('YouTube preview instead of the player', 'softminal-cache'),
            'lcp'          => __('Preload the main image', 'softminal-cache'),
            'lazy-render'  => __('Lazy-render content below the fold', 'softminal-cache'),
            'webp'         => __('WebP/AVIF on upload', 'softminal-cache'),
            'fonts'        => __('Host Google Fonts locally', 'softminal-cache'),
            'database'     => __('Weekly database cleanup', 'softminal-cache'),
            'bloat'        => __('Heartbeat and bloat removal', 'softminal-cache'),
            'object-cache' => __('Object cache (Redis)', 'softminal-cache'),
        ];

        $rows = [];
        foreach (Profiles::table($fragments) as $row) {
            $row['label'] = $labels[$row['id']] ?? $row['label'];
            $rows[]       = $row;
        }

        return $rows;
    }
}
