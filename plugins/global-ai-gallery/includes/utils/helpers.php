<?php
namespace GrowthAIWPGallery\Utils;

defined('ABSPATH') || exit;

/**
 * Safe array_get with default.
 */
function arr_get(array $arr, string $key, $default = null) {
    return array_key_exists($key, $arr) ? $arr[$key] : $default;
}

/**
 * Get plugin settings merged with defaults.
 */
function settings(): array {
    $defaults = [
        'lightbox_enabled'   => true,
        'cookieless_video'   => false,
        'schema_org_enabled' => true,
    ];
    return array_merge($defaults, (array) get_option('gawpg_settings', []));
}

/**
 * Allowlist for wp_kses() when echoing HTML returned by the Pro add-on
 * through apply_filters(). Extends wp_kses_allowed_html('post') with the
 * exact media-embed tags the gallery needs (iframe / video / source /
 * picture / figure / figcaption / button / svg / path) so the Plugin Check
 * static analyser sees a `wp_kses($html, kses_gallery_allowed_html())`
 * call site at every Pro-extension boundary.
 */
function kses_gallery_allowed_html(): array {
    static $allowed = null;
    if ($allowed === null) {
        $allowed = wp_kses_allowed_html('post');
        $shared_attrs = [
            'class' => true, 'id' => true, 'style' => true, 'title' => true,
            'data-*' => true, 'aria-*' => true, 'role' => true,
            'tabindex' => true, 'hidden' => true,
        ];
        // Schema.org microdata — the renderers emit itemscope/itemtype on the
        // wrapper <div> and itemprop on <a>/<figcaption>; the 'post' allowlist
        // only carries these on nothing, so without this the Elementor render
        // path silently ships broken structured data.
        $microdata = ['itemprop' => true, 'itemscope' => true, 'itemtype' => true];
        foreach (['div', 'a', 'figcaption', 'span'] as $gawpg_tag) {
            $allowed[$gawpg_tag] = array_merge((array) ($allowed[$gawpg_tag] ?? []), $microdata);
        }
        // Responsive images — core's 'post' img allowlist predates srcset.
        $allowed['img'] = array_merge((array) ($allowed['img'] ?? []), [
            'srcset' => true, 'sizes' => true, 'decoding' => true,
            'fetchpriority' => true, 'loading' => true,
        ]);
        // The album's hidden pre-rendered galleries use inert so their dozens
        // of anchors are unfocusable while PhotoSwipe can still parse them.
        $allowed['div'] = array_merge((array) $allowed['div'], ['inert' => true]);
        $allowed['iframe'] = array_merge($shared_attrs, [
            'src' => true, 'width' => true, 'height' => true,
            'frameborder' => true, 'allow' => true, 'allowfullscreen' => true,
            'loading' => true, 'referrerpolicy' => true, 'sandbox' => true,
            'name' => true,
        ]);
        $allowed['video'] = array_merge($shared_attrs, [
            'src' => true, 'controls' => true, 'preload' => true,
            'poster' => true, 'width' => true, 'height' => true,
            'autoplay' => true, 'loop' => true, 'muted' => true,
            'playsinline' => true, 'crossorigin' => true,
        ]);
        $allowed['source'] = array_merge($shared_attrs, [
            'src' => true, 'srcset' => true, 'type' => true, 'media' => true,
            'sizes' => true,
        ]);
        $allowed['picture']  = $shared_attrs;
        $allowed['figure']   = array_merge($shared_attrs, [
            'itemprop' => true, 'itemscope' => true, 'itemtype' => true,
        ]);
        $allowed['figcaption'] = $shared_attrs;
        $allowed['button'] = array_merge($shared_attrs, [
            'type' => true, 'disabled' => true, 'aria-label' => true,
        ]);
        $allowed['svg'] = [
            'xmlns' => true, 'fill' => true, 'viewbox' => true, 'role' => true,
            'aria-hidden' => true, 'focusable' => true, 'class' => true,
            'width' => true, 'height' => true,
        ];
        $allowed['path'] = [
            'd' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true,
            'stroke-linecap' => true, 'stroke-linejoin' => true,
        ];
    }
    return $allowed;
}
