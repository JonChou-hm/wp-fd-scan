<?php
/**
 * Portfolio (server rendered, T181): the posts of the shared query group (any post type) as image tiles with the
 * title on an overlay, and a filter bar of the items' terms of one taxonomy. frontend.ts filters the tiles in the
 * browser (no reload): buttons carry aria-pressed, arrow keys / Home / End move focus, hidden tiles get `hidden`.
 *
 *   <div class="zx-portfolio …" data-zx-filter-anim="fade">
 *     <div class="zx-portfolio__filter" role="toolbar"><button class="zx-portfolio__filter-item has-text-color has-background" data-filter="" aria-pressed="true">All</button>…</div>
 *     <div class="zx-portfolio__items"><article class="zx-portfolio__item" data-zx-post="12" data-terms="web branding">…</article></div>
 *     <div class="zx-portfolio__empty" hidden>…</div>
 *   </div>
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
use Zadex\Loop\Query;

$on = static fn(string $key, bool $default = true): bool => array_key_exists($key, $settings) ? !empty($settings[$key]) : $default;
$zx_taxonomy = Query::taxonomy((string) ($settings['filter_taxonomy'] ?? 'category')) ?: 'category';
$size = in_array($settings['image_size'] ?? 'medium_large', ['thumbnail', 'medium', 'medium_large', 'large', 'full'], true) ? (string) $settings['image_size'] : 'medium_large';
$title_tag = in_array($settings['title_tag'] ?? 'h3', ['h2', 'h3', 'h4', 'h5', 'h6', 'p', 'span'], true) ? (string) $settings['title_tag'] : 'h3';
$animation = in_array($settings['animation'] ?? 'fade', ['none', 'fade', 'scale'], true) ? (string) ($settings['animation'] ?? 'fade') : 'fade';
$overlay = ($settings['overlay'] ?? 'hover') === 'always' ? 'always' : 'hover';
$hover = in_array($settings['item_hover'] ?? 'zoom', ['none', 'zoom', 'grayscale'], true) ? (string) ($settings['item_hover'] ?? 'zoom') : 'zoom';
$zx_link = $on('link');
$show_filter = $on('show_filter');
$show_all = $on('show_all');

$exclude = !empty($settings['query_avoid_duplicates']) ? LoopRenderer::shown() : [];
$result = Query::run(Query::build_args($settings, ['post_id' => $renderer->context()->post_id, 'page' => 1, 'exclude' => $exclude]), $settings); // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- not a get_posts() argument: Zadex Query::build_args() option (post ids already shown by earlier loops, turned into a bounded post__not_in).
LoopRenderer::mark_shown($result['ids']);

$terms = []; // slug => name, in first-seen order
$items = '';
foreach ($result['ids'] as $zx_post_id) {
    $zx_post = function_exists('get_post') ? get_post($zx_post_id) : null;
    if (!is_object($zx_post)) {
        continue;
    }
    $post_terms = function_exists('get_the_terms') ? get_the_terms($zx_post_id, $zx_taxonomy) : [];
    $slugs = [];
    $zx_names = [];
    foreach (is_array($post_terms) ? $post_terms : [] as $zx_term) {
        if (is_object($zx_term) && isset($zx_term->slug)) {
            $slug = (string) $zx_term->slug;
            $slugs[] = $slug;
            $zx_names[] = (string) ($zx_term->name ?? $slug);
            $terms[$slug] = (string) ($zx_term->name ?? $slug);
        }
    }
    $zx_title = wp_strip_all_tags((string) (function_exists('get_the_title') ? get_the_title($zx_post_id) : ($zx_post->post_title ?? '')));
    $img = function_exists('get_the_post_thumbnail') ? (string) get_the_post_thumbnail($zx_post, $size, ['class' => 'zx-portfolio__img', 'loading' => 'lazy', 'decoding' => 'async', 'alt' => '']) : '';
    $media = '<div class="zx-portfolio__media">' . ($img !== '' ? $img : '<span class="zx-portfolio__placeholder" aria-hidden="true"></span>') . '</div>';
    $caption = '';
    if ($on('show_title') && $zx_title !== '') {
        $caption .= '<' . $title_tag . ' class="zx-portfolio__title">' . esc_html($zx_title) . '</' . $title_tag . '>';
    }
    if ($on('show_terms', false) && $zx_names) {
        $caption .= '<span class="zx-portfolio__terms">' . esc_html(implode(', ', $zx_names)) . '</span>';
    }
    $inner = $media . ($caption !== '' ? '<div class="zx-portfolio__overlay">' . $caption . '</div>' : '');
    if ($zx_link) {
        $url = function_exists('get_permalink') ? (string) get_permalink($zx_post) : '';
        $label = $on('show_title') ? '' : ' aria-label="' . esc_attr($zx_title) . '"';
        $inner = '<a class="zx-portfolio__link" href="' . esc_url($url) . '"' . $label . '>' . $inner . '</a>';
    } else {
        $inner = '<div class="zx-portfolio__link">' . $inner . '</div>';
    }
    $items .= '<article class="zx-portfolio__item" data-zx-post="' . (int) $zx_post_id . '" data-terms="' . esc_attr(implode(' ', $slugs)) . '">' . $inner . '</article>';
}

$filter = '';
if ($show_filter && $items !== '') {
    $only = LoopRenderer::terms_param((string) ($settings['filter_terms'] ?? ''));
    if ($only) {
        $ordered = [];
        foreach ($only as $slug) {
            if (isset($terms[$slug])) {
                $ordered[$slug] = $terms[$slug];
            }
        }
        $terms = $ordered;
    } else {
        asort($terms, SORT_NATURAL | SORT_FLAG_CASE);
    }
    $buttons = '';
    $first = true;
    if ($show_all) {
        $all = trim((string) ($settings['all_text'] ?? ''));
        $buttons .= '<button type="button" class="zx-portfolio__filter-item zx-portfolio__filter-item--all has-text-color has-background" data-filter="" aria-pressed="true">' . esc_html($all !== '' ? $all : __('All', 'zadex')) . '</button>';
        $first = false;
    }
    foreach ($terms as $slug => $zx_name) {
        $buttons .= '<button type="button" class="zx-portfolio__filter-item has-text-color has-background" data-filter="' . esc_attr((string) $slug) . '" aria-pressed="' . ($first ? 'true' : 'false') . '">' . esc_html($zx_name) . '</button>';
        $first = false;
    }
    if ($buttons !== '') {
        $filter = '<div class="zx-portfolio__filter" role="toolbar" aria-label="' . esc_attr__('Filter items', 'zadex') . '">' . $buttons . '</div>';
    }
    // Without "All" the first term starts active: the server hides the other tiles already (no flash).
    if (!$show_all && $terms) {
        $active = (string) array_key_first($terms);
        $items = (string) preg_replace_callback('/<article class="zx-portfolio__item" data-zx-post="\d+" data-terms="([^"]*)"/', static function (array $zx_m) use ($active): string {
            $list = preg_split('/\s+/', html_entity_decode($zx_m[1], ENT_QUOTES), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            return in_array($active, $list, true) ? $zx_m[0] : $zx_m[0] . ' hidden';
        }, $items);
    }
}

$attrs = preg_replace('/class="/', 'class="zx-portfolio--overlay-' . esc_attr($overlay) . ' zx-portfolio--hover-' . esc_attr($hover) . ' ', $attrs, 1);
$attrs .= ' data-zx-filter-anim="' . esc_attr($animation) . '"';
$nothing = trim((string) ($settings['nothing_found'] ?? ''));
$zx_html = '<div ' . $attrs . '>'
    . $filter
    . '<div class="zx-portfolio__items">' . $items . '</div>'
    . '<div class="zx-portfolio__empty"' . ($items !== '' ? ' hidden' : '') . '>' . esc_html($nothing !== '' ? $nothing : __('Nothing found.', 'zadex')) . '</div>'
    . '</div>' . "\n";
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html());
