<?php
/**
 * Post excerpt: the manual excerpt, or the first `length` words of the content (never get_the_excerpt(), which
 * would run the_content and render the post's Zadex document again, see Dynamic\Tags\PostExcerpt).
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
$text = '';
if ($zx_post) {
    $length = isset($settings['length']) && is_numeric($settings['length']) ? max(0, (int) $settings['length']) : 30;
    $text = (string) (new \Zadex\Dynamic\Tags\PostExcerpt())->render(['length' => $length], \Zadex\Dynamic\Context::for_post((int) $zx_post->ID));
}
if ($text === '') {
    if (ThemeData::is_preview()) {
        echo wp_kses('<p ' . $attrs . '>' . ThemeData::notice($zx_post ? __('This post has no excerpt.', 'zadex') : __('The post excerpt appears here.', 'zadex')) . '</p>', \Zadex\Frontend\Kses::allowed_html());
    }
    return;
}
$zx_more = trim((string) ($settings['more'] ?? ''));
$more_html = $zx_more !== '' ? ' <a class="zx-post-excerpt__more" href="' . esc_url((string) get_permalink($zx_post)) . '">' . esc_html($zx_more) . '</a>' : '';
$zx_html = '<p ' . $attrs . '>' . esc_html($text) . $more_html . '</p>' . "\n";
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html());
