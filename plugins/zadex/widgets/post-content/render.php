<?php
/**
 * Post content of the current post through `the_content` (so blocks, shortcodes, embeds and a Zadex document of
 * that post all render). Never recurses: inside `the_content` (the widget sits in the post's own document) or
 * while editing the post itself, only an editor hint is printed. `PostContent` keeps a per-post stack as well.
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
$html = '';
if (!$zx_post) {
    $html = ThemeData::notice(__('The post content appears here.', 'zadex'));
} else {
    $zx_post_id = (int) $zx_post->ID;
    $own_document = ThemeData::is_preview() && !ThemeData::in_template_preview($renderer) && \Zadex\Documents\Document::is_builder($zx_post_id);
    $inside_content = function_exists('doing_filter') && doing_filter('the_content');
    if ($own_document || $inside_content) {
        $html = ThemeData::notice(__('The post content appears here (this widget belongs in a single template).', 'zadex'));
    } elseif (function_exists('post_password_required') && post_password_required($zx_post)) {
        $html = (string) get_the_password_form($zx_post);
    } else {
        $html = (string) (new \Zadex\Dynamic\Tags\PostContent())->render([], \Zadex\Dynamic\Context::for_post($zx_post_id));
        if ($html === '' && ThemeData::is_preview()) {
            $html = ThemeData::notice(__('This post has no content.', 'zadex'));
        }
    }
}
// The_content output is third-party HTML: stored by protect() and restored at the output boundary.
$zx_html = '<div ' . $attrs . '>' . \Zadex\Frontend\Kses::protect($html) . '</div>' . "\n";
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html());
