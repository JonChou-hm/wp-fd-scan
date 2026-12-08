<?php

namespace SoftminalCache\App\Tools;

use SoftminalCache\App\Cache\Config;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Settings as a file. The document carries a marker and the plugin version, and nothing else from
 * this site: no keys, no paths, no history. Reading it back accepts only a document with the marker,
 * and every value goes through the same cleaning as a save from the screen.
 */
final class Transfer
{
    const MARKER = 'softminal-cache-settings';

    /** Large enough for generous exclusion lists, small enough to refuse nonsense. */
    const MAX_BYTES = 300000;

    /**
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    public static function export(array $settings): array
    {
        return [
            'format'   => self::MARKER,
            'version'  => defined('SOFTMINAL_CACHE_VERSION') ? SOFTMINAL_CACHE_VERSION : '',
            'exported' => gmdate('c'),
            'settings' => $settings,
        ];
    }

    public static function filename(): string
    {
        return 'softminal-cache-settings-' . gmdate('Y-m-d') . '.json';
    }

    /**
     * The settings in a document, cleaned, or null when it is not one of ours.
     *
     * @return array<string, mixed>|null
     */
    public static function parse(string $json): ?array
    {
        if ($json === '' || strlen($json) > self::MAX_BYTES) {
            return null;
        }
        $doc = json_decode($json, true);
        if (!is_array($doc) || ($doc['format'] ?? '') !== self::MARKER || !isset($doc['settings']) || !is_array($doc['settings'])) {
            return null;
        }

        // Unknown keys are dropped and every value is cleaned; anything missing gets its default.
        // Safe Mode is about the site you are on, not something to carry between sites.
        $known = array_diff_key(array_intersect_key($doc['settings'], Config::defaults()), ['safe_mode' => 1, 'version' => 1]);
        $clean = Config::sanitize(array_merge(Config::defaults(), $known));
        $clean['safe_mode'] = Config::get()['safe_mode'];

        return $clean;
    }
}
