<?php
/**
 * Flip box widget (T186): a front and a back side.
 *
 * Flips on hover (hover-capable pointers), on tap (widgets/flip-box/frontend.ts toggles `is-flipped`) and while
 * keyboard focus is inside (`:focus-within`; the root is focusable). CSS in style.css handles every effect.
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

$effect = in_array($settings['effect'] ?? 'flip', ['flip', 'slide', 'push', 'zoom', 'fade'], true) ? $settings['effect'] : 'flip';
$direction = in_array($settings['direction'] ?? 'right', ['left', 'right', 'up', 'down'], true) ? $settings['direction'] : 'right';
$depth = $effect === 'flip' && !empty($settings['depth']);
$skin = ($settings['button_skin'] ?? 'outline') === 'filled' ? 'filled' : 'outline';

$zx_link = is_array($settings['link'] ?? null) ? $settings['link'] : [];
$href = isset($zx_link['url']) && is_string($zx_link['url']) ? trim($zx_link['url']) : '';
$link_attrs = '';
if ($href !== '' && esc_url($href) !== '') {
    $rel = [];
    if (!empty($zx_link['nofollow'])) {
        $rel[] = 'nofollow';
    }
    if (($zx_link['target'] ?? '') === '_blank') {
        $rel[] = 'noopener';
    }
    $link_attrs = ' href="' . esc_url($href) . '"'
        . (($zx_link['target'] ?? '') === '_blank' ? ' target="_blank"' : '')
        . ($rel ? ' rel="' . esc_attr(implode(' ', $rel)) . '"' : '');
}
$whole = $link_attrs !== '' && ($settings['link_click'] ?? 'button') === 'box';

$graphic = static function (string $side) use ($settings): string {
    $kind = (string) ($settings[$side . '_graphic'] ?? 'none');
    if ($kind === 'icon') {
        $icon = is_array($settings[$side . '_icon'] ?? null) ? $settings[$side . '_icon'] : [];
        if (!empty($icon['svg'])) {
            return '<div class="zx-flip-box__icon" aria-hidden="true">' . \Zadex\Documents\Sanitizer::clean_svg((string) $icon['svg']) . '</div>';
        }
        if (!empty($icon['value'])) {
            return '<div class="zx-flip-box__icon" aria-hidden="true"><i class="' . esc_attr(trim(($icon['library'] ?? '') . ' ' . $icon['value'])) . '"></i></div>';
        }
        return '';
    }
    if ($kind === 'image') {
        $image = is_array($settings[$side . '_image'] ?? null) ? $settings[$side . '_image'] : [];
        $zx_id = (int) ($image['id'] ?? 0);
        $alt = isset($image['alt']) && is_string($image['alt']) ? $image['alt'] : '';
        if ($zx_id > 0 && function_exists('wp_get_attachment_image')) {
            $img = (string) wp_get_attachment_image($zx_id, 'medium', false, ['class' => 'zx-flip-box__image', 'loading' => 'lazy', 'decoding' => 'async']);
            if ($img !== '') {
                return '<div class="zx-flip-box__graphic">' . $img . '</div>';
            }
        }
        $url = isset($image['url']) && is_string($image['url']) ? esc_url($image['url']) : '';
        return $url !== '' ? '<div class="zx-flip-box__graphic"><img class="zx-flip-box__image" src="' . esc_url($url) . '" alt="' . esc_attr($alt) . '" loading="lazy" decoding="async"></div>' : '';
    }
    return '';
};

$side_html = static function (string $side) use ($settings, $graphic, $link_attrs, $whole): string {
    $zx_title = (string) ($settings[$side . '_title'] ?? '');
    $description = (string) ($settings[$side . '_description'] ?? '');
    $html = $graphic($side);
    if ($zx_title !== '') {
        $html .= '<h3 class="zx-flip-box__title">' . esc_html($zx_title) . '</h3>';
    }
    if ($description !== '') {
        $html .= '<div class="zx-flip-box__description">' . wp_kses_post($description) . '</div>';
    }
    if ($side === 'back') {
        $text = (string) ($settings['button_text'] ?? '');
        if ($text !== '') {
            $html .= $link_attrs !== '' && !$whole
                ? '<a class="zx-flip-box__button"' . $link_attrs . '>' . esc_html($text) . '</a>'
                : '<span class="zx-flip-box__button">' . esc_html($text) . '</span>';
        }
    }
    $zx_tag = $side === 'back' && $whole ? 'a' : 'div';
    return '<' . tag_escape($zx_tag) . ' class="zx-flip-box__side zx-flip-box__' . esc_attr($side) . '"' . ($zx_tag === 'a' ? $link_attrs : '') . '>'
        . '<div class="zx-flip-box__overlay"></div><div class="zx-flip-box__content">' . $html . '</div></' . tag_escape($zx_tag) . '>';
};

$classes = 'zx-flip-box--' . $effect . ' zx-flip-box--dir-' . $direction . ($depth ? ' zx-flip-box--3d' : '') . ' zx-flip-box--btn-' . $skin;
$attrs = preg_replace('/class="/', 'class="' . esc_attr($classes) . ' ', $attrs, 1);
// Focusable so keyboard users can reveal the back (a back-side link is reachable either way).
$front_title = trim((string) ($settings['front_title'] ?? ''));
$attrs .= ' tabindex="0" role="group"' . ($front_title !== '' ? ' aria-label="' . esc_attr($front_title) . '"' : '');

$zx_html = '<div ' . $attrs . '><div class="zx-flip-box__inner">' . $side_html('front') . $side_html('back') . "</div></div>\n";
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html());
