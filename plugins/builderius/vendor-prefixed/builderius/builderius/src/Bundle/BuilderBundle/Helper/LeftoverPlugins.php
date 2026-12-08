<?php

namespace Builderius\Bundle\BuilderBundle\Helper;

/**
 * Which Builderius plugin folders a site no longer needs, once the plugin it runs now has
 * booted:
 *
 *  - the plugins from before the split into tiers that the running plugin's header says it
 *    `Replaces` — they carry no `Edition` header;
 *  - after a tier switch (BuilderiusPlugins::SWITCH_OPTION), the plugin the site switched
 *    away from.
 *
 * Never the running plugin, never an active one, never a symbolic link (a development
 * checkout links its plugins in).
 */
final class LeftoverPlugins
{
    /**
     * @param string     $running   the running plugin's main file
     * @param string[]   $replaces  the running plugin's `Replaces` header
     * @param string[]   $active    active plugin files (site and network)
     * @param array|null $switch    the BuilderiusPlugins::SWITCH_OPTION record
     * @param callable   $editionOf main file => its `Edition` header, or null when the file is missing
     * @param callable   $isLink    folder => whether it is a symbolic link
     *
     * @return string[] main files whose folders can go
     */
    public static function find(string $running, array $replaces, array $active, ?array $switch, callable $editionOf, callable $isLink): array
    {
        $switchedFrom = (is_array($switch) && ($switch['state'] ?? null) === 'switched' && ($switch['to'] ?? null) === $running)
            ? ($switch['from'] ?? null)
            : null;

        $found = [];
        foreach (array_unique(array_filter([...$replaces, $switchedFrom])) as $file) {
            if ($file === $running || dirname($file) === dirname($running) || in_array($file, $active, true) || $isLink(dirname($file))) {
                continue;
            }
            $edition = $editionOf($file);
            if ($edition === null) {
                continue;
            }
            // A replaced plugin only while it is still the one from before the split.
            if ($file === $switchedFrom || $edition === '') {
                $found[] = $file;
            }
        }

        return $found;
    }
}
