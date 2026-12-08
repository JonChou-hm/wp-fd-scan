<?php

namespace SoftminalCache\App\Import;

use SoftminalCache\App\Cache\Config;
use SoftminalCache\App\Core\Compat;
use SoftminalCache\App\Import\Sources\Autoptimize;
use SoftminalCache\App\Import\Sources\LiteSpeed;
use SoftminalCache\App\Import\Sources\Perfmatters;
use SoftminalCache\App\Import\Sources\W3tc;
use SoftminalCache\App\Import\Sources\WpFastestCache;
use SoftminalCache\App\Import\Sources\WpOptimize;
use SoftminalCache\App\Import\Sources\WpRocket;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Finds other plugins' stored settings, says what would come over, and brings it over through the
 * same path as the settings screen (`Config::save`), so it is recorded in the history and can be
 * undone from the navbar like any other change.
 *
 * @phpstan-type Found array{id: string, name: string, beta: bool, active: bool, imported: list<string>, skipped: list<string>, done: array{at: int, imported: list<string>, skipped: list<string>}|null, dismissed: bool}
 */
final class Importer
{
    const STATE_KEY = 'imports';

    /** Importers checked against real settings of that plugin; the others are labelled beta. */
    const VERIFIED = ['wp-rocket'];

    /** @return list<Source> */
    public static function sources(): array
    {
        return [new WpRocket(), new LiteSpeed(), new W3tc(), new WpFastestCache(), new WpOptimize(), new Autoptimize(), new Perfmatters()];
    }

    /** @return list<string> */
    public static function ids(): array
    {
        return array_map(static fn(Source $source): string => $source->id(), self::sources());
    }

    /**
     * Every plugin whose settings are on this site, with what would be imported.
     *
     * @return list<Found>
     */
    public static function detect(): array
    {
        $state  = Config::state();
        $stored = isset($state[self::STATE_KEY]) && is_array($state[self::STATE_KEY]) ? $state[self::STATE_KEY] : [];
        $active = Compat::activeFolders();
        $found  = [];

        foreach (self::sources() as $source) {
            $mapped = self::preview($source);
            if ($mapped === null) {
                continue;
            }
            $entry = isset($stored[$source->id()]) && is_array($stored[$source->id()]) ? $stored[$source->id()] : [];
            $done  = isset($entry['at']) ? [
                'at'       => (int) $entry['at'],
                'imported' => self::strings($entry['imported'] ?? []),
                'skipped'  => self::strings($entry['skipped'] ?? []),
            ] : null;

            $found[] = [
                'id'        => $source->id(),
                'name'      => $source->name(),
                'beta'      => !in_array($source->id(), self::VERIFIED, true),
                'active'    => in_array($source->folder(), $active, true),
                'imported'  => $mapped['imported'],
                'skipped'   => $mapped['skipped'],
                'done'      => $done,
                'dismissed' => !empty($entry['dismissed']),
            ];
        }

        return $found;
    }

    /**
     * Bring one plugin's settings over.
     *
     * @return array{imported: list<string>, skipped: list<string>, changed: bool}|null Null when that plugin has nothing stored here.
     */
    public static function run(string $id): ?array
    {
        $source = self::source($id);
        $mapped = $source === null ? null : self::preview($source);
        if ($source === null || $mapped === null) {
            return null;
        }

        $before = Config::get();
        $after  = Config::save(self::merge($before, $mapped['settings']), sprintf(
            /* translators: %s: name of another plugin, e.g. WP Rocket */
            __('Imported from %s', 'softminal-cache'),
            $source->name()
        ));

        $state = Config::state();
        $all   = isset($state[self::STATE_KEY]) && is_array($state[self::STATE_KEY]) ? $state[self::STATE_KEY] : [];
        $all[$source->id()] = ['at' => time(), 'imported' => $mapped['imported'], 'skipped' => $mapped['skipped']];
        Config::updateState([self::STATE_KEY => $all]);

        return ['imported' => $mapped['imported'], 'skipped' => $mapped['skipped'], 'changed' => $before !== $after];
    }

    /** Hide the banner for one source. */
    public static function dismiss(string $id): bool
    {
        if (self::source($id) === null) {
            return false;
        }
        $state = Config::state();
        $all   = isset($state[self::STATE_KEY]) && is_array($state[self::STATE_KEY]) ? $state[self::STATE_KEY] : [];
        $entry = isset($all[$id]) && is_array($all[$id]) ? $all[$id] : [];
        $all[$id] = ['dismissed' => true] + $entry;
        Config::updateState([self::STATE_KEY => $all]);

        return true;
    }

    /**
     * What to hand to `Config::save` so the imported values are added to what is there: lists are
     * joined (ours first), switches are only ever turned on, everything else replaces.
     *
     * @param array<string, mixed> $current  Our settings now.
     * @param array<string, mixed> $fragment The source's settings, in our format.
     * @return array<string, mixed>
     */
    public static function merge(array $current, array $fragment): array
    {
        $input = [];
        foreach ($fragment as $key => $value) {
            if ($key === 'modules' || !array_key_exists($key, $current)) {
                continue;
            }
            if (in_array($key, ['exclusions', 'cookies'], true)) {
                $input[$key] = array_values(array_unique(array_merge(self::strings($current[$key]), self::strings($value))));
            } else {
                $input[$key] = $value;
            }
        }

        $modules = isset($fragment['modules']) && is_array($fragment['modules']) ? $fragment['modules'] : [];
        $have    = isset($current['modules']) && is_array($current['modules']) ? $current['modules'] : [];
        foreach ($modules as $id => $fields) {
            if (!is_array($fields)) {
                continue;
            }
            foreach ($fields as $field => $value) {
                if ($field === 'exclusions') {
                    $existing = isset($have[$id][$field]) ? self::strings($have[$id][$field]) : [];
                    $value    = array_values(array_unique(array_merge($existing, self::strings($value))));
                }
                $input['modules'][$id][$field] = $value;
            }
        }

        return $input;
    }

    private static function source(string $id): ?Source
    {
        foreach (self::sources() as $source) {
            if ($source->id() === $id) {
                return $source;
            }
        }

        return null;
    }

    /**
     * @return array{settings: array<string, mixed>, imported: list<string>, skipped: list<string>}|null
     */
    private static function preview(Source $source): ?array
    {
        try {
            $raw = $source->read(static fn(string $name) => get_option($name, false));

            return $raw === null ? null : $source->map($raw);
        } catch (\Throwable $error) {
            return null;
        }
    }

    /**
     * @param mixed $value
     * @return list<string>
     */
    private static function strings($value): array
    {
        $out = [];
        foreach (is_array($value) ? $value : [] as $item) {
            if (is_string($item) && $item !== '') {
                $out[] = $item;
            }
        }

        return $out;
    }
}
