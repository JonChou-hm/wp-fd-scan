<?php
if (!defined('ABSPATH')) exit;

/**
 * Allowed-HTML list used to escape markup the plugin builds itself (SVG icons,
 * badges, flags, tabs) with wp_kses() at the point of output.
 */
class WPMM_Kses {

    protected static $allowed = null;

    public static function allowed() {
        if (self::$allowed !== null) return self::$allowed;

        $svg_common = [
            'class' => true, 'style' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true,
            'stroke-linecap' => true, 'stroke-linejoin' => true, 'stroke-dasharray' => true,
            'stroke-dashoffset' => true, 'opacity' => true, 'transform' => true, 'aria-hidden' => true,
            'role' => true, 'focusable' => true, 'id' => true,
        ];
        $svg = [
            'svg'      => $svg_common + ['width' => true, 'height' => true, 'viewbox' => true, 'xmlns' => true, 'preserveaspectratio' => true, 'aria-label' => true],
            'g'        => $svg_common,
            'path'     => $svg_common + ['d' => true],
            'circle'   => $svg_common + ['cx' => true, 'cy' => true, 'r' => true],
            'ellipse'  => $svg_common + ['cx' => true, 'cy' => true, 'rx' => true, 'ry' => true],
            'rect'     => $svg_common + ['x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'ry' => true],
            'line'     => $svg_common + ['x1' => true, 'y1' => true, 'x2' => true, 'y2' => true],
            'polyline' => $svg_common + ['points' => true],
            'polygon'  => $svg_common + ['points' => true],
            'text'     => $svg_common + ['x' => true, 'y' => true, 'text-anchor' => true, 'font-size' => true, 'font-weight' => true, 'dominant-baseline' => true],
            'tspan'    => $svg_common + ['x' => true, 'y' => true, 'dx' => true, 'dy' => true],
            'title'    => [],
        ];

        $post = wp_kses_allowed_html('post');
        foreach (['span', 'div', 'a', 'img', 'details', 'summary', 'button', 'small', 'strong', 'code', 'td', 'tr', 'p'] as $tag) {
            $post[$tag] = (isset($post[$tag]) ? $post[$tag] : []) + [
                'class' => true, 'style' => true, 'title' => true, 'id' => true, 'role' => true,
                'aria-label' => true, 'aria-hidden' => true, 'data-*' => true,
            ];
        }
        $post['a'] += ['href' => true, 'target' => true, 'rel' => true];
        $post['img'] += ['src' => true, 'alt' => true, 'width' => true, 'height' => true, 'loading' => true];
        $post['details'] += ['open' => true];
        $post['button'] += ['type' => true];

        self::$allowed = array_merge($post, $svg);
        return self::$allowed;
    }

    // Escapes plugin-built markup at output time.
    public static function clean($html) {
        return wp_kses((string) $html, self::allowed());
    }
}
