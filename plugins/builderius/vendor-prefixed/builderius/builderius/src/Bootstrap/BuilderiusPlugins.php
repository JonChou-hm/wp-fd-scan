<?php

namespace Builderius\Bootstrap;

/**
 * What a Builderius plugin says about itself in its main file's header, for code running
 * after boot (guard.php reads the same headers before any class exists). Nothing here names
 * a plugin: each declares its own tier.
 *
 *   Edition:      its tier, e.g. `pro`
 *   Edition Rank: where that tier stands; a higher tier includes everything a lower one has
 *   Replaces:     the plugins from before the split into tiers that it supersedes
 */
final class BuilderiusPlugins
{
    /**
     * Every Builderius plugin that has run or been activated on this site, by main file:
     * {name, edition, rank}. Kept by guard.php.
     */
    public const REGISTRY_OPTION = 'builderius_plugins';

    /**
     * Written when a site moves from one tier's plugin to another's through its update, read
     * by the new plugin's guard and leftover-plugins notice: {from, to, time, state: switched|done}.
     */
    public const SWITCH_OPTION = 'builderius_tier_switch';

    /**
     * @return array{name: string, edition: string, rank: int, replaces: string[]}|null null when the file is missing
     */
    public static function header(string $pluginFile): ?array
    {
        $path = WP_PLUGIN_DIR . '/' . $pluginFile;
        if (!is_file($path)) {
            return null;
        }
        $data = get_file_data($path, [
            'name' => 'Plugin Name',
            'edition' => 'Edition',
            'rank' => 'Edition Rank',
            'replaces' => 'Replaces',
        ]);

        return [
            'name' => (string) $data['name'],
            'edition' => (string) $data['edition'],
            'rank' => (int) $data['rank'],
            'replaces' => array_values(array_filter(array_map('trim', explode(',', (string) $data['replaces'])))),
        ];
    }
}
