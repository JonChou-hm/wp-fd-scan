<?php
/**
 * Archive posts: cards of the posts of the current query (archives, blog, search) with pagination. Outside an
 * archive (a page, the editor preview of a template) it queries the latest posts. The main query is never
 * iterated with the_post(): every part is read with the post passed explicitly, so global state stays intact.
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

$main = ThemeData::main_query();
$use_main = !ThemeData::is_preview() && !ThemeData::in_template_preview($renderer) && is_object($main)
    && method_exists($main, 'is_archive') && ($main->is_archive() || $main->is_home() || $main->is_search());
$zx_paged = max(1, (int) get_query_var('paged'), (int) get_query_var('page'));
if ($use_main) {
    $query = $main;
} else {
    $count = isset($settings['count']) && is_numeric($settings['count']) ? max(1, min(50, (int) $settings['count'])) : 6;
    $query = ThemeData::query(['post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => $count, 'paged' => $zx_paged, 'ignore_sticky_posts' => true, 'no_found_rows' => false]);
}
$zx_posts = is_array($query->posts ?? null) ? $query->posts : [];

$on = static fn(string $key): bool => !array_key_exists($key, $settings) || !empty($settings[$key]);
$size = ThemeData::tag($settings['image_size'] ?? 'medium_large', ['thumbnail', 'medium', 'medium_large', 'large', 'full'], 'medium_large');
$title_tag = ThemeData::tag($settings['title_tag'] ?? 'h3', ['h2', 'h3', 'h4', 'h5', 'h6', 'p'], 'h3');
$meta = is_array($settings['meta'] ?? null) ? array_values(array_filter($settings['meta'], 'is_string')) : ['date'];
$length = isset($settings['excerpt_length']) && is_numeric($settings['excerpt_length']) ? max(1, (int) $settings['excerpt_length']) : 20;
$read_more = trim((string) ($settings['read_more'] ?? ''));
$excerpt_tag = new \Zadex\Dynamic\Tags\PostExcerpt();

$cards = '';
foreach ($zx_posts as $zx_post) {
    if (!is_object($zx_post) || !isset($zx_post->ID)) {
        continue;
    }
    $zx_id = (int) $zx_post->ID;
    $url = (string) get_permalink($zx_post);
    $zx_title = wp_strip_all_tags((string) get_the_title($zx_post));
    $card = '';
    $has_thumb = false;
    if ($on('show_image') && function_exists('get_the_post_thumbnail')) {
        $img = (string) get_the_post_thumbnail($zx_post, $size, ['class' => 'zx-archive-posts__img', 'loading' => 'lazy', 'alt' => '']);
        if ($img !== '') {
            $has_thumb = true;
            $card .= '<a class="zx-archive-posts__thumb" href="' . esc_url($url) . '" tabindex="-1" aria-hidden="true">' . $img . '</a>';
        }
    }
    $body = '';
    if ($on('show_title')) {
        $body .= '<' . tag_escape($title_tag) . ' class="zx-archive-posts__title"><a href="' . esc_url($url) . '">' . esc_html($zx_title !== '' ? $zx_title : __('(no title)', 'zadex')) . '</a></' . tag_escape($title_tag) . '>';
    }
    $parts = [];
    foreach ($meta as $zx_m) {
        if ($zx_m === 'date') {
            $parts[] = '<time datetime="' . esc_attr((string) get_the_date('c', $zx_post)) . '">' . esc_html((string) get_the_date('', $zx_post)) . '</time>';
        } elseif ($zx_m === 'author') {
            $parts[] = '<span class="zx-archive-posts__author">' . esc_html((string) get_the_author_meta('display_name', (int) ($zx_post->post_author ?? 0))) . '</span>';
        } elseif ($zx_m === 'comments') {
            $n = (int) get_comments_number($zx_post);
            /* translators: %s: number of comments */
            $parts[] = '<span class="zx-archive-posts__comments">' . esc_html(sprintf(_n('%s comment', '%s comments', $n, 'zadex'), number_format_i18n($n))) . '</span>';
        } elseif ($zx_m === 'category' && function_exists('get_the_category')) {
            $cats = get_the_category($zx_id);
            if (is_array($cats) && $cats) {
                $parts[] = '<span class="zx-archive-posts__category">' . esc_html((string) $cats[0]->name) . '</span>';
            }
        }
    }
    if ($parts) {
        $body .= '<div class="zx-archive-posts__meta">' . implode('<span class="zx-archive-posts__dot" aria-hidden="true">·</span>', $parts) . '</div>';
    }
    if ($on('show_excerpt')) {
        $excerpt = (string) $excerpt_tag->render(['length' => $length], \Zadex\Dynamic\Context::for_post($zx_id));
        if ($excerpt !== '') {
            $body .= '<p class="zx-archive-posts__excerpt">' . esc_html($excerpt) . '</p>';
        }
    }
    if ($read_more !== '') {
        $body .= '<a class="zx-archive-posts__more" href="' . esc_url($url) . '">' . esc_html($read_more) . '<span class="screen-reader-text"> ' . esc_html($zx_title) . '</span></a>';
    }
    $card .= '<div class="zx-archive-posts__body">' . $body . '</div>';
    $cards .= '<article class="zx-archive-posts__post post-' . esc_attr((string) $zx_id) . ($has_thumb ? ' has-thumb' : '') . '">' . $card . '</article>';
}

$pagination = '';
$zx_mode = ThemeData::tag($settings['pagination'] ?? 'numbers', ['none', 'numbers', 'prev_next', 'both'], 'numbers');
$total = (int) ($query->max_num_pages ?? 1);
if ($zx_mode !== 'none' && $total > 1 && $cards !== '') {
    $prev_text = trim((string) ($settings['prev_text'] ?? '')) ?: __('Previous', 'zadex');
    $next_text = trim((string) ($settings['next_text'] ?? '')) ?: __('Next', 'zadex');
    $links = [];
    if ($zx_mode === 'numbers' || $zx_mode === 'both') {
        $links = (array) paginate_links(['total' => $total, 'current' => $zx_paged, 'type' => 'array', 'mid_size' => 2, 'prev_next' => $zx_mode === 'both', 'prev_text' => esc_html($prev_text), 'next_text' => esc_html($next_text)]);
    } else {
        if ($zx_paged > 1) {
            $links[] = '<a class="prev page-numbers" href="' . esc_url((string) get_pagenum_link($zx_paged - 1)) . '">' . esc_html($prev_text) . '</a>';
        }
        if ($zx_paged < $total) {
            $links[] = '<a class="next page-numbers" href="' . esc_url((string) get_pagenum_link($zx_paged + 1)) . '">' . esc_html($next_text) . '</a>';
        }
    }
    if ($links) {
        $pagination = '<nav class="zx-archive-posts__pagination" aria-label="' . esc_attr__('Posts pagination', 'zadex') . '">' . implode('', $links) . '</nav>';
    }
}
$inner = $cards !== ''
    ? '<div class="zx-archive-posts__grid">' . $cards . '</div>' . $pagination
    : '<p class="zx-archive-posts__empty">' . esc_html(trim((string) ($settings['empty_text'] ?? '')) ?: __('Nothing found.', 'zadex')) . '</p>';

echo wp_kses('<div ' . $attrs . '>' . $inner . "</div>\n", \Zadex\Frontend\Kses::allowed_html());
