<?php
/**
 * Author box of the current post's author: avatar, name (linked to their posts), biography, posts link.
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

use Zadex\Theme\Widgets\ThemeData;

$zx_post = ThemeData::post($renderer);
$author_id = $zx_post ? (int) ($zx_post->post_author ?? 0) : 0;
if ($author_id <= 0) {
    if (ThemeData::is_preview()) {
        echo wp_kses('<div ' . $attrs . '>' . ThemeData::notice(__('The post author appears here.', 'zadex')) . '</div>', \Zadex\Frontend\Kses::allowed_html());
    }
    return;
}
$on = static fn(string $key): bool => !array_key_exists($key, $settings) || !empty($settings[$key]);
$zx_name = (string) get_the_author_meta('display_name', $author_id);
$url = (string) get_author_posts_url($author_id);
$zx_tag = ThemeData::tag($settings['name_tag'] ?? 'h4', ['h2', 'h3', 'h4', 'h5', 'h6', 'p', 'div'], 'h4');

$avatar = '';
if ($on('show_avatar') && function_exists('get_avatar')) {
    $img = (string) get_avatar($author_id, 96, '', $zx_name, ['class' => 'zx-author-box__img']);
    if ($img !== '') {
        $avatar = '<a class="zx-author-box__avatar" href="' . esc_url($url) . '" tabindex="-1" aria-hidden="true">' . $img . '</a>';
    }
}
$body = '';
if ($on('show_name')) {
    $body .= '<' . tag_escape($zx_tag) . ' class="zx-author-box__name"><a href="' . esc_url($url) . '" rel="author">' . esc_html($zx_name) . '</a></' . tag_escape($zx_tag) . '>';
}
if ($on('show_bio')) {
    $bio = (string) get_the_author_meta('description', $author_id);
    if ($bio !== '') {
        $body .= '<p class="zx-author-box__bio">' . wp_kses_post($bio) . '</p>';
    }
}
$link_text = trim((string) ($settings['link_text'] ?? ''));
if ($link_text !== '') {
    $body .= '<a class="zx-author-box__link" href="' . esc_url($url) . '">' . esc_html($link_text) . '</a>';
}

echo wp_kses('<div ' . $attrs . '>' . $avatar . '<div class="zx-author-box__body">' . $body . "</div></div>\n", \Zadex\Frontend\Kses::allowed_html());
