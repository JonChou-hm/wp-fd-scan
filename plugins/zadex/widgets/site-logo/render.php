<?php
/**
 * Site logo: the Customizer logo (`custom_logo` theme mod) or a chosen image, linking home. Without any logo the
 * site title is printed as text so the header is never empty.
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

$size = \Zadex\Theme\Widgets\ThemeData::tag($settings['size'] ?? 'full', ['thumbnail', 'medium', 'large', 'full'], 'full');
$site_name = (string) get_bloginfo('name');
$img_attrs = ['class' => 'zx-site-logo__img', 'alt' => $site_name, 'loading' => 'eager', 'decoding' => 'async'];
$img = '';
if (($settings['source'] ?? 'site') === 'custom') {
    $image = is_array($settings['image'] ?? null) ? $settings['image'] : [];
    $zx_id = (int) ($image['id'] ?? 0);
    if (!empty($image['alt']) && is_string($image['alt'])) {
        $img_attrs['alt'] = $image['alt'];
    }
    if ($zx_id > 0) {
        $img = (string) wp_get_attachment_image($zx_id, $size, false, $img_attrs);
    }
    $src = \Zadex\Frontend\Media::fallback_url($image, $size);
    if ($img === '' && $src !== '') {
        $img = '<img class="zx-site-logo__img" src="' . esc_url($src) . '" alt="' . esc_attr($img_attrs['alt']) . '">';
    }
} else {
    $logo_id = (int) get_theme_mod('custom_logo');
    if ($logo_id > 0) {
        $img = (string) wp_get_attachment_image($logo_id, $size, false, $img_attrs);
    }
}
$inner = $img !== '' ? $img : '<span class="zx-site-logo__text">' . esc_html($site_name) . '</span>';

$zx_link = (string) ($settings['link'] ?? 'home');
$href_attrs = '';
if ($zx_link === 'home') {
    $href_attrs = ' href="' . esc_url(home_url('/')) . '" rel="home"';
} elseif ($zx_link === 'custom') {
    $href_attrs = \Zadex\Theme\Widgets\ThemeData::link_attrs($settings['custom_link'] ?? null);
}
if ($href_attrs !== '') {
    $inner = '<a class="zx-site-logo__link"' . $href_attrs . '>' . $inner . '</a>';
}
echo wp_kses('<div ' . $attrs . '>' . $inner . '</div>', \Zadex\Frontend\Kses::allowed_html());
