<?php

namespace SoftminalCache\App\Import\Sources;

use SoftminalCache\App\Import\Mapping;
use SoftminalCache\App\Import\Result;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * W3 Total Cache keeps its settings in a file, `wp-content/w3tc-config/master.php`: a JSON object
 * after a one-line PHP guard. Only that one fixed file is read, and never run.
 */
final class W3tc extends Base
{
    const MAX_BYTES = 2097152;

    public function id(): string
    {
        return 'w3tc';
    }

    public function name(): string
    {
        return 'W3 Total Cache';
    }

    public function folder(): string
    {
        return 'w3-total-cache';
    }

    public function read(callable $option): ?array
    {
        if (!defined('WP_CONTENT_DIR')) {
            return null;
        }
        $file = WP_CONTENT_DIR . '/w3tc-config/master.php';
        if (!is_file($file) || !is_readable($file) || (int) filesize($file) > self::MAX_BYTES) {
            return null;
        }
        $text = file_get_contents($file); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- One fixed settings file inside wp-content; it is parsed as JSON, never executed

        return is_string($text) ? self::parse($text) : null;
    }

    /**
     * The settings object inside the file's text, or null.
     *
     * @return array<string, mixed>|null
     */
    public static function parse(string $text): ?array
    {
        $start = strpos($text, '{');
        if ($start === false) {
            return null;
        }
        $decoded = json_decode(substr($text, $start), true);

        return is_array($decoded) ? $decoded : null;
    }

    public function map(array $raw): array
    {
        $r  = new Result();
        $on = static fn(string $key): bool => Mapping::on($raw[$key] ?? null);

        self::lifetime($r, (int) ($raw['pgcache.lifetime'] ?? 0));
        self::exclusions($r, Mapping::exclusionsWith($raw['pgcache.reject.uri'] ?? [], [Mapping::class, 'regexExclusion']));
        self::cookies($r, Mapping::cookies($raw['pgcache.reject.cookie'] ?? []));
        self::browserCache($r, $on('browsercache.enabled'));
        self::minifyCss($r, $on('minify.enabled') && $on('minify.css.enable'));
        self::minifyJs($r, $on('minify.enabled') && $on('minify.js.enable'));
        self::minifyHtml($r, $on('minify.enabled') && $on('minify.html.enable'));
        self::lazyImages($r, $on('lazyload.enabled'));

        $r->skip(__('Database and object cache (not imported)', 'softminal-cache'), $on('dbcache.enabled') || $on('objectcache.enabled'));
        // Only W3TC's generic mirror (pull zone) is carried over; its other engines keep settings elsewhere or upload files.
        $mirror = (string) ($raw['cdn.engine'] ?? '') === 'mirror';
        self::cdn($r, $on('cdn.enabled') && $mirror, Mapping::list($raw['cdn.mirror.domain'] ?? []), Mapping::assets($raw['cdn.reject.files'] ?? []));
        $r->skip(__('CDN other than a generic mirror (not imported)', 'softminal-cache'), $on('cdn.enabled') && !$mirror);
        // W3TC's manual minify mode groups files by hand-made lists; that cannot be carried over.
        $r->skip(__('Combine files in W3TC’s manual mode (set up again under Optimize)', 'softminal-cache'), $on('minify.enabled') && ($raw['minify.auto'] ?? null) === false);

        return $r->toArray();
    }
}
