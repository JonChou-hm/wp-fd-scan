<?php
namespace Zadex\SiteAssets;

defined('ABSPATH') || exit;

use WP_Error;

/**
 * Reads an icon-font export zip (T167): Fontello (`config.json`), IcoMoon (`selection.json`) or Fontastic
 * (`styles.css` + `icons-reference.html`) into a normalised set:
 *
 *   { format, name, family, icons: [{name, code}], fonts: {woff2|woff|ttf: <bytes>} }
 *
 * Safety: the archive is never extracted. Every entry name is validated first (no absolute paths, drive letters,
 * backslashes, `..` segments, NUL bytes or control characters; any bad name rejects the whole zip), entry count
 * and unpacked size are capped, and only the config file and the font files (woff2 / woff / ttf, checked by
 * their magic bytes) are read, into memory, with getFromName(). No CSS, SVG, HTML or script from the zip is kept:
 * IconSets writes its own stylesheet from the parsed codes.
 */
final class IconSetParser
{
    public const MAX_ENTRIES = 400;
    public const MAX_UNCOMPRESSED = 25 * 1024 * 1024;
    public const MAX_CONFIG = 5 * 1024 * 1024;
    public const MAX_FONT = 8 * 1024 * 1024;
    public const MAX_ICONS = 6000;
    public const FONT_EXT = ['woff2', 'woff', 'ttf'];

    /** A zip entry name we are willing to look at. */
    public static function safe_entry(string $name): bool
    {
        if ($name === '' || strlen($name) > 255 || preg_match('/[\x00-\x1f\x7f\\\\:]/', $name) || $name[0] === '/') {
            return false;
        }
        $parts = explode('/', rtrim($name, '/'));
        foreach ($parts as $part) {
            if ($part === '' || $part === '.' || $part === '..') {
                return false;
            }
        }
        return true;
    }

    /** @return array<string, mixed>|WP_Error */
    public static function parse_zip(string $file)
    {
        if (!class_exists(\ZipArchive::class)) {
            return new WP_Error('zadex_no_zip', __('The PHP zip extension is not available on this server.', 'zadex'));
        }
        $zip = new \ZipArchive();
        if (!is_file($file) || $zip->open($file) !== true) {
            return new WP_Error('zadex_icons_zip', __('The file is not a valid zip archive.', 'zadex'));
        }
        try {
            if ($zip->numFiles < 1 || $zip->numFiles > self::MAX_ENTRIES) {
                return new WP_Error('zadex_icons_zip', __('The zip is empty or contains too many files.', 'zadex'));
            }
            $names = [];
            $sizes = [];
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $name = is_array($stat) ? (string) $stat['name'] : '';
                if (!self::safe_entry($name)) {
                    return new WP_Error('zadex_icons_unsafe', __('The zip contains a file with an unsafe path.', 'zadex'));
                }
                $total += (int) $stat['size'];
                if (substr($name, -1) !== '/') {
                    $names[] = $name;
                    $sizes[$name] = (int) $stat['size'];
                }
            }
            if ($total > self::MAX_UNCOMPRESSED) {
                return new WP_Error('zadex_icons_zip', __('The zip is too large once unpacked.', 'zadex'));
            }
            $read = static function (string $name, int $max) use ($zip, $sizes) {
                if (!isset($sizes[$name]) || $sizes[$name] > $max) {
                    return null;
                }
                $data = $zip->getFromName($name);
                return is_string($data) ? $data : null;
            };

            $config = self::find($names, 'config.json');
            $selection = self::find($names, 'selection.json');
            $styles = self::find($names, 'styles.css');
            if ($config !== null) {
                $parsed = self::parse_fontello((string) $read($config, self::MAX_CONFIG));
            } elseif ($selection !== null) {
                $parsed = self::parse_icomoon((string) $read($selection, self::MAX_CONFIG));
            } elseif ($styles !== null) {
                $parsed = self::parse_fontastic((string) $read($styles, self::MAX_CONFIG));
            } else {
                return new WP_Error('zadex_icons_format', __('No Fontello config.json, IcoMoon selection.json or Fontastic styles.css was found in the zip.', 'zadex'));
            }
            if (is_wp_error($parsed)) {
                return $parsed;
            }
            $parsed['fonts'] = [];
            foreach (self::FONT_EXT as $ext) {
                $entry = self::pick_font($names, $ext, (string) $parsed['family']);
                $bytes = $entry !== null ? $read($entry, self::MAX_FONT) : null;
                if (is_string($bytes) && Fonts::magic_matches(substr($bytes, 0, 4), $ext)) {
                    $parsed['fonts'][$ext] = $bytes;
                }
            }
            if (!$parsed['fonts']) {
                return new WP_Error('zadex_icons_fonts', __('The zip has no usable font file (.woff2, .woff or .ttf).', 'zadex'));
            }
            return $parsed;
        } finally {
            $zip->close();
        }
    }

    /** First entry whose basename is $basename (shallowest first). */
    private static function find(array $names, string $basename): ?string
    {
        $hits = array_values(array_filter($names, static fn(string $n): bool => strtolower(basename($n)) === $basename));
        usort($hits, static fn(string $a, string $b): int => substr_count($a, '/') <=> substr_count($b, '/'));
        return $hits[0] ?? null;
    }

    /** Font entry of an extension, preferring `<family>.<ext>`. */
    private static function pick_font(array $names, string $ext, string $family): ?string
    {
        $hits = array_values(array_filter($names, static fn(string $n): bool => strtolower(pathinfo($n, PATHINFO_EXTENSION)) === $ext));
        foreach ($hits as $hit) {
            if (strcasecmp(pathinfo($hit, PATHINFO_FILENAME), $family) === 0) {
                return $hit;
            }
        }
        return $hits[0] ?? null;
    }

    public static function clean_name($name): string
    {
        $name = strtolower(trim(is_string($name) ? $name : ''));
        $name = preg_replace('/[^a-z0-9_\-]+/', '-', $name) ?? '';
        return substr(trim($name, '-'), 0, 80);
    }

    /** @param array<int, array{name: string, code: int}> $icons */
    private static function finish(string $format, string $name, string $family, array $icons)
    {
        $seen = [];
        $out = [];
        foreach ($icons as $icon) {
            $n = self::clean_name($icon['name']);
            $code = (int) $icon['code'];
            if ($n === '' || isset($seen[$n]) || $code <= 0 || $code > 0x10FFFF) {
                continue;
            }
            $seen[$n] = true;
            $out[] = ['name' => $n, 'code' => $code];
            if (count($out) >= self::MAX_ICONS) {
                break;
            }
        }
        if (!$out) {
            return new WP_Error('zadex_icons_empty', __('No icons were found in the icon set configuration.', 'zadex'));
        }
        $family = preg_replace('/[^A-Za-z0-9 _\-]/', '', $family) ?? '';
        return ['format' => $format, 'name' => $name, 'family' => $family !== '' ? $family : $format, 'icons' => $out];
    }

    /** Fontello config.json: {name, css_prefix_text, glyphs: [{css, code}]} */
    public static function parse_fontello(string $json)
    {
        $data = json_decode($json, true);
        if (!is_array($data) || !is_array($data['glyphs'] ?? null)) {
            return new WP_Error('zadex_icons_config', __('config.json is not a valid Fontello configuration.', 'zadex'));
        }
        $icons = [];
        foreach ($data['glyphs'] as $g) {
            if (is_array($g) && isset($g['css'], $g['code'])) {
                $icons[] = ['name' => (string) $g['css'], 'code' => (int) $g['code']];
            }
        }
        $name = is_string($data['name'] ?? null) && $data['name'] !== '' ? $data['name'] : 'fontello';
        return self::finish('fontello', $name, $name, $icons);
    }

    /** IcoMoon selection.json: {icons: [{properties: {name, code}}], preferences: {fontPref: {metadata: {fontFamily}}}} */
    public static function parse_icomoon(string $json)
    {
        $data = json_decode($json, true);
        if (!is_array($data) || !is_array($data['icons'] ?? null)) {
            return new WP_Error('zadex_icons_config', __('selection.json is not a valid IcoMoon selection.', 'zadex'));
        }
        $icons = [];
        foreach ($data['icons'] as $i) {
            $p = is_array($i) && is_array($i['properties'] ?? null) ? $i['properties'] : null;
            if ($p && isset($p['name'], $p['code'])) {
                // IcoMoon names may list aliases: "home, house".
                $icons[] = ['name' => trim(explode(',', (string) $p['name'])[0]), 'code' => (int) $p['code']];
            }
        }
        $family = (string) ($data['preferences']['fontPref']['metadata']['fontFamily'] ?? 'icomoon');
        $name = (string) ($data['metadata']['name'] ?? $family);
        return self::finish('icomoon', $name !== '' ? $name : $family, $family, $icons);
    }

    /** Fontastic styles.css: `.<prefix>name:before { content: "\61"; }` + `@font-face { font-family: "x" }`. */
    public static function parse_fontastic(string $css)
    {
        if ($css === '') {
            return new WP_Error('zadex_icons_config', __('styles.css is not a valid Fontastic stylesheet.', 'zadex'));
        }
        $family = preg_match('/@font-face\s*\{[^}]*font-family\s*:\s*["\']?([^"\';]+)["\']?/i', $css, $m) ? trim($m[1]) : 'fontastic';
        $prefix = preg_match('/\[class\^=["\']?([a-z0-9_\-]+)["\']?\]/i', $css, $m) ? $m[1] : 'icon-';
        $icons = [];
        if (preg_match_all('/\.([a-z0-9_\-]+)(?::{1,2}before)\s*\{\s*content\s*:\s*["\']\\\\([0-9a-f]{1,6})["\']/i', $css, $all, PREG_SET_ORDER)) {
            foreach ($all as $rule) {
                $name = $rule[1];
                if ($prefix !== '' && stripos($name, $prefix) === 0) {
                    $name = substr($name, strlen($prefix));
                }
                $icons[] = ['name' => $name, 'code' => (int) hexdec($rule[2])];
            }
        }
        return self::finish('fontastic', $family, $family, $icons);
    }
}
