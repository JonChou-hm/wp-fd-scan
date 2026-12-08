<?php

namespace SoftminalCache\App\Import\Sources;

use SoftminalCache\App\Import\Mapping;
use SoftminalCache\App\Import\Result;

if (!defined('ABSPATH')) {
    exit;
}

/** Autoptimize: separate `autoptimize_*` options. It has no page cache, so only file and image options carry over. */
final class Autoptimize extends Base
{
    const OPTIONS = [
        'autoptimize_css', 'autoptimize_js', 'autoptimize_js_exclude', 'autoptimize_css_exclude',
        'autoptimize_js_defer_not_aggregate', 'autoptimize_extra_settings', 'autoptimize_imgopt_settings',
    ];

    public function id(): string
    {
        return 'autoptimize';
    }

    public function name(): string
    {
        return 'Autoptimize';
    }

    public function folder(): string
    {
        return 'autoptimize';
    }

    public function read(callable $option): ?array
    {
        $found = [];
        foreach (self::OPTIONS as $name) {
            $value = $option($name);
            if ($value !== false && $value !== null && $value !== '') {
                $found[$name] = $value;
            }
        }

        return $found === [] ? null : $found;
    }

    public function map(array $raw): array
    {
        $r     = new Result();
        $on    = static fn(string $key): bool => Mapping::on($raw[$key] ?? null);
        $extra = isset($raw['autoptimize_extra_settings']) && is_array($raw['autoptimize_extra_settings']) ? $raw['autoptimize_extra_settings'] : [];
        $img   = isset($raw['autoptimize_imgopt_settings']) && is_array($raw['autoptimize_imgopt_settings']) ? $raw['autoptimize_imgopt_settings'] : [];

        self::minifyCss($r, $on('autoptimize_css'));
        self::minifyJs($r, $on('autoptimize_js'));
        self::minifyHtml($r, $on('autoptimize_html'));
        self::deferJs($r, $on('autoptimize_js_defer_not_aggregate'));
        self::files($r, 'css', Mapping::assets($raw['autoptimize_css_exclude'] ?? []), __('Styles left alone', 'softminal-cache'));
        self::files($r, 'js', Mapping::assets($raw['autoptimize_js_exclude'] ?? []), __('Scripts left alone', 'softminal-cache'));

        self::queryStrings($r, Mapping::on($extra['autoptimize_extra_checkbox_field_0'] ?? null));
        self::emoji($r, Mapping::on($extra['autoptimize_extra_checkbox_field_1'] ?? null));
        self::lazyImages($r, Mapping::on($img['autoptimize_imgopt_checkbox_field_3'] ?? null));

        // Autoptimize aggregates by default; combining is not something this plugin does.
        // Autoptimize joins files unless its "aggregate" switch is turned off (it is on by default).
        self::combine($r, $on('autoptimize_css') && Mapping::on($raw['autoptimize_css_aggregate'] ?? 'on'), $on('autoptimize_js') && Mapping::on($raw['autoptimize_js_aggregate'] ?? 'on'));

        return $r->toArray();
    }
}
