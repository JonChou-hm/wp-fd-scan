<?php
/**
 * Call to action widget (T187): classic (image above / beside the content) or cover (image behind it),
 * ribbon, icon / image graphic, title, description, button, hover effects; optionally the whole box is a link.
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

$skin = ($settings['skin'] ?? 'classic') === 'cover' ? 'cover' : 'classic';
$image_fx = in_array($settings['image_animation'] ?? 'zoom-in', ['none', 'zoom-in', 'zoom-out', 'move-left', 'move-right', 'move-up', 'move-down', 'blur'], true) ? $settings['image_animation'] : 'zoom-in';
$content_fx = in_array($settings['content_animation'] ?? 'none', ['none', 'grow', 'shrink', 'move-up', 'move-down', 'fade-in'], true) ? $settings['content_animation'] : 'none';
$button_skin = ($settings['button_skin'] ?? 'filled') === 'outline' ? 'outline' : 'filled';
$tags = ['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'div', 'p'];
$title_tag = in_array($settings['title_tag'] ?? 'h2', $tags, true) ? $settings['title_tag'] : 'h2';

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

/* ---- image (background layer) ---- */
$image = is_array($settings['image'] ?? null) ? $settings['image'] : [];
$image_url = '';
if ((int) ($image['id'] ?? 0) > 0 && function_exists('wp_get_attachment_image_url')) {
    $image_url = (string) (wp_get_attachment_image_url((int) $image['id'], 'large') ?: '');
}
if ($image_url === '' && isset($image['url']) && is_string($image['url'])) {
    $image_url = \Zadex\Frontend\Media::fallback_url($image, 'large');
}
$image_css = $image_url !== '' ? \Zadex\Frontend\InlineBackground::css(['type' => 'classic', 'image' => ['url' => $image_url]]) : '';

/* ---- graphic ---- */
$graphic_html = '';
$graphic = (string) ($settings['graphic'] ?? 'none');
if ($graphic === 'icon') {
    $icon = is_array($settings['icon'] ?? null) ? $settings['icon'] : [];
    if (!empty($icon['svg'])) {
        $graphic_html = '<div class="zx-call-to-action__graphic zx-call-to-action__item" aria-hidden="true">' . \Zadex\Documents\Sanitizer::clean_svg((string) $icon['svg']) . '</div>';
    } elseif (!empty($icon['value'])) {
        $graphic_html = '<div class="zx-call-to-action__graphic zx-call-to-action__item" aria-hidden="true"><i class="' . esc_attr(trim(($icon['library'] ?? '') . ' ' . $icon['value'])) . '"></i></div>';
    }
} elseif ($graphic === 'image') {
    $g = is_array($settings['graphic_image'] ?? null) ? $settings['graphic_image'] : [];
    $img = '';
    if ((int) ($g['id'] ?? 0) > 0 && function_exists('wp_get_attachment_image')) {
        $img = (string) wp_get_attachment_image((int) $g['id'], 'medium', false, ['class' => 'zx-call-to-action__graphic-image', 'loading' => 'lazy', 'decoding' => 'async']);
    }
    $gurl = isset($g['url']) && is_string($g['url']) ? esc_url($g['url']) : '';
    if ($img === '' && $gurl !== '') {
        $img = '<img class="zx-call-to-action__graphic-image" src="' . esc_url($gurl) . '" alt="' . esc_attr(is_string($g['alt'] ?? null) ? $g['alt'] : '') . '" loading="lazy" decoding="async">';
    }
    if ($img !== '') {
        $graphic_html = '<div class="zx-call-to-action__graphic zx-call-to-action__item">' . $img . '</div>';
    }
}

$zx_title = (string) ($settings['title'] ?? '');
$description = (string) ($settings['description'] ?? '');
$button_text = (string) ($settings['button_text'] ?? '');
$ribbon = trim((string) ($settings['ribbon_title'] ?? ''));
$ribbon_pos = ($settings['ribbon_position'] ?? 'right') === 'left' ? 'left' : 'right';

$content = $graphic_html;
if ($zx_title !== '') {
    $content .= '<' . tag_escape($title_tag) . ' class="zx-call-to-action__title zx-call-to-action__item">' . esc_html($zx_title) . '</' . tag_escape($title_tag) . '>';
}
if ($description !== '') {
    $content .= '<div class="zx-call-to-action__description zx-call-to-action__item">' . wp_kses_post($description) . '</div>';
}
if ($button_text !== '') {
    $content .= '<div class="zx-call-to-action__button-wrapper zx-call-to-action__item">'
        . ($link_attrs !== '' && !$whole ? '<a class="zx-call-to-action__button"' . $link_attrs . '>' . esc_html($button_text) . '</a>' : '<span class="zx-call-to-action__button">' . esc_html($button_text) . '</span>')
        . '</div>';
}

$classes = 'zx-call-to-action--' . $skin . ' zx-call-to-action--img-' . $image_fx . ' zx-call-to-action--content-' . $content_fx . ' zx-call-to-action--btn-' . $button_skin . ($image_css !== '' ? ' zx-call-to-action--has-image' : '');
$attrs = preg_replace('/class="/', 'class="' . esc_attr($classes) . ' ', $attrs, 1);
$zx_tag = $whole ? 'a' : 'div';
if ($whole) {
    $attrs .= $link_attrs;
}

$zx_html = '<' . tag_escape($zx_tag) . ' ' . $attrs . '>';
if ($image_css !== '' || $skin === 'cover') {
    $zx_html .= '<div class="zx-call-to-action__bg-wrapper"><div class="zx-call-to-action__bg"' . ($image_css !== '' ? ' style="' . esc_attr($image_css) . '"' : '') . ' aria-hidden="true"></div><div class="zx-call-to-action__overlay"></div></div>';
}
$zx_html .= '<div class="zx-call-to-action__content">' . $content . '</div>';
if ($ribbon !== '') {
    $zx_html .= '<div class="zx-call-to-action__ribbon zx-call-to-action__ribbon--' . esc_attr($ribbon_pos) . '"><div class="zx-call-to-action__ribbon-inner">' . esc_html($ribbon) . '</div></div>';
}
$zx_html .= '</' . tag_escape($zx_tag) . ">\n";
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html());
