<?php
/**
 * Posts (server rendered, T180): the posts of the shared query group as classic / card / full content items
 * (Zadex\Loop\PostCard). Pagination, load more, infinite scroll and the Taxonomy filter reuse the loop runtime
 * (src/frontend/lib/loop.ts) and GET zadex/v1/loop/{postId}/{elementId}: `posts` is a registered paginated loop type.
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

use Zadex\Loop\LoopRenderer;
use Zadex\Loop\PostCard;

$loop = LoopRenderer::for_widget($renderer, $element, $settings, '', LoopRenderer::item_renderer('posts') ?? [PostCard::class, 'item']);
$classes = PostCard::root_classes($settings);
$hover = in_array($settings['image_hover'] ?? 'zoom', ['none', 'zoom', 'fade'], true) ? (string) ($settings['image_hover'] ?? 'zoom') : 'zoom';
$classes[] = 'zx-posts--hover-' . $hover;
$attrs = preg_replace('/class="/', 'class="' . esc_attr(implode(' ', $classes)) . ' ', $attrs, 1);
if ($loop['config']) {
    $attrs .= ' data-zx-loop="' . esc_attr((string) wp_json_encode($loop['config'])) . '"';
}
$zx_html = '<div ' . $attrs . '>'
    . '<div class="zx-loop__items zx-posts__items">' . $loop['items'] . '</div>'
    . $loop['empty']
    . $loop['pagination']
    . '</div>' . "\n";
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html());
