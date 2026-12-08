<?php
/**
 * The one kses list for every print of our own markup: the product box and
 * its look view (includes/metabox.php), the 360 viewer and the sample viewer
 * (viewer.php, onboarding.php), the thumbnails, chips and rows of the plugin's
 * page (home.php, guide.php, products.php, list.php), WordPress's own image
 * markup, and our SVG icons (the flags, the box icons, the list icons, the
 * placement drawings). wp_kses_post() alone strips srcset, sizes and decoding
 * from every <img> WordPress makes and knows no <svg>, <select> or <canvas>
 * (wp-includes/kses.php), so the post list is widened here with exactly what
 * our markup uses, nothing more. Every attribute our markup prints is named
 * on its element, also where a newer WordPress has it among the global
 * attributes (tabindex since 7.1, hidden), so nothing is lost on the oldest
 * WordPress the header supports (devstack/kses-versions-360-spin.php).
 */

defined('ABSPATH') || exit;

/** The allowed elements and attributes for wp_kses() of our own markup. */
function optimi_360_spin_kses_allowed(): array
{
    static $allowed = null;
    if ($allowed !== null) {
        return $allowed;
    }
    $allowed = wp_kses_allowed_html('post');
    $global  = ['class' => true, 'id' => true, 'role' => true, 'hidden' => true, 'aria-hidden' => true, 'aria-label' => true, 'data-*' => true];
    $own     = static fn (string $tag, array $attrs): array => (is_array($allowed[$tag] ?? null) ? $allowed[$tag] : []) + $global + $attrs;

    // The blocks, lines and lists of the box, the look view and the plugin's page.
    $allowed['div']        = $own('div', ['aria-modal' => true, 'aria-labelledby' => true, 'aria-live' => true]);
    $allowed['span']       = $own('span', ['aria-live' => true]);
    $allowed['p']          = $own('p', ['aria-live' => true]);
    $allowed['h2']         = $own('h2', []);
    $allowed['ol']         = $own('ol', []);
    $allowed['ul']         = $own('ul', []);
    $allowed['li']         = $own('li', ['aria-current' => true]);
    $allowed['a']          = $own('a', ['href' => true, 'target' => true, 'rel' => true, 'aria-current' => true]);
    $allowed['figure']     = $own('figure', []);
    $allowed['figcaption'] = $own('figcaption', []);
    $allowed['details']    = $own('details', ['open' => true]);
    $allowed['summary']    = $own('summary', []);
    $allowed['code']       = $own('code', []);

    // The box's buttons and side menus, the viewer's controls.
    $allowed['button'] = $own('button', ['type' => true, 'disabled' => true, 'tabindex' => true, 'title' => true, 'aria-haspopup' => true,
        'aria-expanded' => true, 'aria-pressed' => true, 'aria-controls' => true]);
    $allowed['select'] = $own('select', ['name' => true]);
    $allowed['option'] = ['value' => true, 'selected' => true];

    // WordPress's own image markup and the viewer's poster; the viewer's stage.
    $allowed['img']    = $own('img', ['src' => true, 'srcset' => true, 'sizes' => true, 'width' => true, 'height' => true, 'alt' => true,
        'loading' => true, 'decoding' => true, 'fetchpriority' => true]);
    $allowed['canvas'] = $own('canvas', ['width' => true, 'height' => true]);

    // Our own drawings. Keys are lowercase: kses compares attribute names lowercased. WordPress 6.4 keeps the markup's own
    // case in the output (viewBox), 7.1 writes it lowercased (viewbox); either way the browser's HTML parser gives an
    // inline SVG its own case back (viewBox, preserveAspectRatio), also through innerHTML.
    $stroke = ['fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true];
    $allowed['svg']    = $stroke + ['class' => true, 'viewbox' => true, 'preserveaspectratio' => true, 'width' => true, 'height' => true, 'aria-hidden' => true, 'focusable' => true];
    $allowed['path']   = $stroke + ['class' => true, 'd' => true];
    $allowed['rect']   = ['class' => true, 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'ry' => true, 'fill' => true];
    $allowed['circle'] = ['class' => true, 'cx' => true, 'cy' => true, 'r' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-dasharray' => true];
    // The first page's drawings (0.5.1): the EU flag's star group and stars, the globe's meridian.
    $allowed['g']       = ['fill' => true];
    $allowed['polygon'] = ['points' => true];
    $allowed['ellipse'] = ['cx' => true, 'cy' => true, 'rx' => true, 'ry' => true];

    return $allowed;
}
