<?php
/**
 * Breadcrumbs: Yoast SEO / Rank Math output when active (source "auto", live site only), else the built-in trail
 * (Theme\Widgets\Breadcrumbs) as an ordered list with schema.org BreadcrumbList microdata.
 *
 * @var array  $settings
 * @var string $attrs
 * @var array  $element
 * @var \Zadex\Frontend\Renderer $renderer
 */
if (!defined('ABSPATH')) {
    exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template variables are local to Zadex\Frontend\Renderer::include_template().

use Zadex\Theme\Widgets\Breadcrumbs;
use Zadex\Theme\Widgets\ThemeData;

$attrs .= ' aria-label="' . esc_attr__('Breadcrumb', 'zadex') . '"';
$zx_preview = ThemeData::is_preview();

// SEO plugins render against the main query, which only matches the page on the live site.
if (($settings['source'] ?? 'auto') === 'auto' && !$zx_preview) {
    $plugin_html = '';
    if (function_exists('yoast_breadcrumb')) {
        $plugin_html = (string) yoast_breadcrumb('<span class="zx-breadcrumbs__plugin zx-breadcrumbs__plugin--yoast">', '</span>', false);
    } elseif (function_exists('rank_math_get_breadcrumbs')) {
        $plugin_html = (string) rank_math_get_breadcrumbs();
    }
    if ($plugin_html !== '') {
        // SEO plugin output is third-party HTML: kept as the plugin prints it (Kses::protect() token, restored at the output boundary).
        echo wp_kses('<nav ' . $attrs . '>' . \Zadex\Frontend\Kses::protect($plugin_html) . '</nav>', \Zadex\Frontend\Kses::allowed_html());
        return;
    }
}

$home = trim((string) ($settings['home_label'] ?? ''));
$home = $home !== '' ? $home : __('Home', 'zadex');
$zx_post = null;
if ($zx_preview || (function_exists('is_singular') && is_singular())) {
    $zx_post = ThemeData::post($renderer);
}
$trail = $zx_post ? Breadcrumbs::for_post($zx_post, $home) : ($zx_preview ? [['label' => $home, 'url' => home_url('/')], ['label' => __('Current page', 'zadex'), 'url' => '']] : Breadcrumbs::for_request($home));
$hide_current = array_key_exists('show_current', $settings) && empty($settings['show_current']) && count($trail) > 1;
if ($hide_current) {
    array_pop($trail);
}
$sep = trim((string) ($settings['separator'] ?? '›'));
$items = [];
$position = 0;
foreach ($trail as $i => $crumb) {
    $position++;
    $label = (string) $crumb['label'];
    $is_last = $i === count($trail) - 1;
    $url = (string) ($crumb['url'] ?? '');
    $inner = $url !== '' && (!$is_last || $hide_current)
        ? '<a class="zx-breadcrumbs__link" href="' . esc_url($url) . '" itemprop="item"><span itemprop="name">' . esc_html($label) . '</span></a>'
        : '<span class="zx-breadcrumbs__current" itemprop="name"' . ($is_last && !$hide_current ? ' aria-current="page"' : '') . '>' . esc_html($label) . '</span>';
    $item = '<li class="zx-breadcrumbs__item" itemprop="itemListElement" itemscope itemtype="https://schema.org/ListItem">' . $inner . '<meta itemprop="position" content="' . esc_attr((string) $position) . '"></li>';
    if (!$is_last && $sep !== '') {
        $item .= '<li class="zx-breadcrumbs__sep" aria-hidden="true">' . esc_html($sep) . '</li>';
    }
    $items[] = $item;
}

$zx_html = '<nav ' . $attrs . '><ol class="zx-breadcrumbs__list" itemscope itemtype="https://schema.org/BreadcrumbList">' . implode('', $items) . "</ol></nav>\n";
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html());
