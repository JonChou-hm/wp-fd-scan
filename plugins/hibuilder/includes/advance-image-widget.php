<?php
if (!defined('ABSPATH')) exit;
add_filter('hibuilder_widget_variants', function ($variants) {
    $variants['advance-image'] = ['base' => 'image', 'label' => __('Advance Image', 'hibuilder')];
    return $variants;
});
add_action('hibuilder_after_heading_widget', function () {
    if (get_post_type(hibuilder_get_current_post_id()) !== 'hibuilder_global') return;
    echo '<div class="hb-widget" data-type="advance-image"><svg class="hb-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7M17 3v6M14 6h6M6 21l9-9 6 6" stroke-width="2.5"/><circle cx="8" cy="9" r="2" stroke-width="2.5"/></svg><span>' . esc_html__('Advance Image', 'hibuilder') . '</span></div>';
});
function hibuilder_dynamic_image_data($query, $context_id = 0) {
    $id = hibuilder_dynamic_heading_id($query, $context_id);
    $attachment = $id && !post_password_required($id) ? get_post_thumbnail_id($id) : 0;
    $sizes = [];
    if ($attachment) foreach (array_unique(array_merge(['full'], get_intermediate_image_sizes())) as $size) {
        $url = wp_get_attachment_image_url($attachment, $size);
        if ($url) $sizes[$size] = $url;
    }
    return ['sizes' => $sizes, 'alt' => $attachment ? (string) get_post_meta($attachment, '_wp_attachment_image_alt', true) : ''];
}
function hibuilder_render_dynamic_images($layout) {
    if (strpos($layout, 'data-hb-image-query') === false) return $layout;
    $processor = new WP_HTML_Tag_Processor($layout);
    $context_id = is_singular() ? get_queried_object_id() : 0;
    $images = [];
    while ($processor->next_tag('IMG')) {
        $query = $processor->get_attribute('data-hb-image-query');
        if (!in_array($query, ['post', 'product'], true)) continue;
        if (!isset($images[$query])) $images[$query] = hibuilder_dynamic_image_data($query, $context_id);
        $data = $images[$query];
        $size = $processor->get_attribute('data-hb-image-size') ?: 'full';
        $url = $data['sizes'][$size] ?? ($data['sizes']['full'] ?? '');
        foreach (['srcset', 'sizes', 'width', 'height', 'src'] as $attribute) $processor->remove_attribute($attribute);
        $processor->set_attribute('alt', $data['alt']);
        if ($url) {
            $processor->set_attribute('src', $url);
            $processor->remove_attribute('hidden');
        } else {
            $processor->set_attribute('hidden', true);
            $processor->set_attribute('style', rtrim((string) $processor->get_attribute('style'), '; ') . ';display:none!important');
        }
    }
    return $processor->get_updated_html();
}
