<?php
if (!defined('ABSPATH')) exit;

add_filter('hibuilder_widget_variants', function ($variants) {
    $variants['advance-text'] = ['base' => 'text', 'label' => __('Advannce Text Editor', 'hibuilder')];
    return $variants;
});
add_action('hibuilder_after_heading_widget', function () {
    if (get_post_type(hibuilder_get_current_post_id()) !== 'hibuilder_global') return;
    echo '<div class="hb-widget" data-type="advance-text"><svg class="hb-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="m3 13 4-9 4 9M5 9h4M15 5h6M15 13h6M3 21h18" stroke-width="2.5"/></svg><span>' . esc_html__('Advannce Text Editor', 'hibuilder') . '</span></div>';
});

function hibuilder_dynamic_text_content($query, $source, $context_id = 0) {
    if ($query === 'category') {
        $term = hibuilder_current_category();
        return $term ? wp_kses_post(wpautop($term->description)) : '';
    }
    if (!in_array($query, ['post', 'product'], true)) return '';
    if (!in_array($source, $query === 'post' ? ['content', 'excerpt'] : ['short_description', 'content'], true)) return '';
    $id = hibuilder_dynamic_heading_id($query, $context_id);
    if (!$id || post_password_required($id)) return '';
    $field = $source === 'content' ? 'post_content' : 'post_excerpt';
    $content = (string) get_post_field($field, $id);
    if ($source === 'excerpt' && trim($content) === '') {
        $content = wp_trim_words(wp_strip_all_tags(strip_shortcodes(get_post_field('post_content', $id))), 55);
    }
    // Render stored rich text without recursively invoking the builder's the_content filter.
    return wp_kses_post(wpautop($content));
}

function hibuilder_render_dynamic_text($layout) {
    if (strpos($layout, 'data-hb-text-source') === false) return $layout;
    $context_id = is_singular() ? get_queried_object_id() : 0;
    // Match the content wrapper including nested divs without consuming its parent widget.
    $pattern = '~(<div\b(?=[^>]*\sdata-hb-text-source=)[^>]*>)((?:[^<]++|<(?!/?div\b)[^>]*>|(?&nested))*)</div>(?(DEFINE)(?<nested><div\b[^>]*>(?:[^<]++|<(?!/?div\b)[^>]*>|(?&nested))*</div>))~is';
    return preg_replace_callback($pattern, function ($match) use ($context_id) {
        if (!preg_match('/\sdata-hb-text-query=(["\'])(post|product|category)\1/', $match[1], $query)) return $match[0];
        if (!preg_match('/\sdata-hb-text-source=(["\'])(content|excerpt|short_description)\1/', $match[1], $source)) return $match[0];
        return $match[1] . hibuilder_dynamic_text_content($query[2], $source[2], $context_id) . '</div>';
    }, $layout);
}

function hibuilder_dynamic_text_preview($context_id) {
    return [
        'category' => ['content' => hibuilder_dynamic_text_content('category', 'content', $context_id)],
        'post' => ['content' => hibuilder_dynamic_text_content('post', 'content', $context_id), 'excerpt' => hibuilder_dynamic_text_content('post', 'excerpt', $context_id)],
        'product' => ['content' => hibuilder_dynamic_text_content('product', 'content', $context_id), 'short_description' => hibuilder_dynamic_text_content('product', 'short_description', $context_id)],
    ];
}
