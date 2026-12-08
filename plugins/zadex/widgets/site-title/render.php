<?php
/**
 * Site title (blog name), optionally linked home and followed by the tagline.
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

$zx_tag = \Zadex\Theme\Widgets\ThemeData::tag($settings['tag'] ?? 'p', ['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'div', 'span'], 'p');
$zx_name = esc_html((string) get_bloginfo('name'));
if (!array_key_exists('link_home', $settings) || !empty($settings['link_home'])) {
    $zx_name = '<a href="' . esc_url(home_url('/')) . '" rel="home">' . $zx_name . '</a>';
}
$tagline = '';
if (!empty($settings['show_tagline'])) {
    $desc = (string) get_bloginfo('description');
    if ($desc !== '') {
        $tagline = '<p class="zx-site-title__tagline">' . esc_html($desc) . '</p>';
    }
}
// $tag is whitelisted above; the whole markup is escaped at the echo.
echo wp_kses(
    '<div ' . $attrs . '><' . $zx_tag . ' class="zx-site-title__name">' . $zx_name . '</' . $zx_tag . '>' . $tagline . '</div>',
    \Zadex\Frontend\Kses::allowed_html()
);
