<?php
/**
 * Post info: a list of meta items (date, modified date, time, author, comments, terms, custom) of the current post.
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
$items = is_array($settings['items'] ?? null) ? array_values(array_filter($settings['items'], 'is_array')) : [];
$layout = ($settings['layout'] ?? 'inline') === 'list' ? 'list' : 'inline';
$separator = $layout === 'inline' ? trim((string) ($settings['separator'] ?? '')) : '';
$attrs = ThemeData::add_classes($attrs, ['zx-post-info--' . $layout]);

$html = '';
foreach ($items as $i => $item) {
    $zx_type = ThemeData::tag($item['type'] ?? 'date', ['date', 'modified', 'time', 'author', 'comments', 'terms', 'custom'], 'date');
    $zx_link = !array_key_exists('link', $item) || !empty($item['link']);
    $format = trim((string) ($item['format'] ?? ''));
    $value = '';
    if ($zx_type === 'custom') {
        $value = esc_html((string) ($item['text'] ?? ''));
    } elseif ($zx_post) {
        switch ($zx_type) {
            case 'date':
            case 'modified':
                $stamp = $zx_type === 'date' ? (string) get_the_date('c', $zx_post) : (string) get_the_modified_date('c', $zx_post);
                $label = $zx_type === 'date' ? (string) get_the_date($format, $zx_post) : (string) get_the_modified_date($format, $zx_post);
                $value = '<time datetime="' . esc_attr($stamp) . '">' . esc_html($label) . '</time>';
                if ($zx_link && $zx_type === 'date' && function_exists('get_day_link')) {
                    $time = strtotime((string) ($zx_post->post_date ?? '')) ?: 0;
                    $value = '<a href="' . esc_url((string) get_day_link((int) gmdate('Y', $time), (int) gmdate('m', $time), (int) gmdate('d', $time))) . '">' . $value . '</a>';
                }
                break;
            case 'time':
                $value = '<time datetime="' . esc_attr((string) get_the_time('c', $zx_post)) . '">' . esc_html((string) get_the_time($format, $zx_post)) . '</time>';
                break;
            case 'author':
                $author_id = (int) ($zx_post->post_author ?? 0);
                $value = esc_html((string) get_the_author_meta('display_name', $author_id));
                if ($zx_link && $author_id > 0) {
                    $value = '<a href="' . esc_url((string) get_author_posts_url($author_id)) . '" rel="author">' . $value . '</a>';
                }
                break;
            case 'comments':
                $count = (int) get_comments_number($zx_post);
                /* translators: %s: number of comments */
                $value = esc_html($count === 0 ? __('No comments', 'zadex') : sprintf(_n('%s comment', '%s comments', $count, 'zadex'), number_format_i18n($count)));
                if ($zx_link) {
                    $value = '<a href="' . esc_url((string) get_comments_link($zx_post)) . '">' . $value . '</a>';
                }
                break;
            case 'terms':
                $zx_taxonomy = sanitize_key((string) ($item['taxonomy'] ?? 'category')) ?: 'category';
                $terms = get_the_terms($zx_post, $zx_taxonomy);
                $parts = [];
                if (is_array($terms)) {
                    foreach ($terms as $zx_term) {
                        $zx_name = esc_html((string) $zx_term->name);
                        $url = $zx_link ? get_term_link($zx_term) : '';
                        $parts[] = $zx_link && is_string($url) && $url !== '' ? '<a href="' . esc_url($url) . '" rel="tag">' . $zx_name . '</a>' : $zx_name;
                    }
                }
                $value = implode(', ', $parts);
                break;
        }
    } elseif (ThemeData::is_preview()) {
        $value = esc_html(ucfirst($zx_type));
    }
    if ($value === '') {
        continue;
    }
    $before = trim((string) ($item['before'] ?? ''));
    $html .= '<li class="zx-post-info__item zx-post-info__item--' . esc_attr($zx_type) . '">'
        . ThemeData::icon($item['icon'] ?? null, 'zx-post-info__icon')
        . ($before !== '' ? '<span class="zx-post-info__before">' . esc_html($before) . '</span>' : '')
        . '<span class="zx-post-info__text">' . $value . '</span>'
        . '</li>';
    if ($separator !== '') {
        $html .= '<li class="zx-post-info__sep" aria-hidden="true">' . esc_html($separator) . '</li>';
    }
}
if ($separator !== '' && $html !== '') {
    $html = (string) preg_replace('/<li class="zx-post-info__sep" aria-hidden="true">[^<]*<\/li>$/', '', $html);
}
if ($html === '') {
    if (ThemeData::is_preview()) {
        echo wp_kses('<ul ' . $attrs . '><li class="zx-post-info__item">' . ThemeData::notice(__('Add items to show the post meta.', 'zadex')) . '</li></ul>', \Zadex\Frontend\Kses::allowed_html());
    }
    return;
}
$zx_html = '<ul ' . $attrs . '>' . $html . '</ul>' . "\n";
echo wp_kses($zx_html, \Zadex\Frontend\Kses::allowed_html());
