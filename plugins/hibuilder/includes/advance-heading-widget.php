<?php
// Advance Heading shares Heading's controls and rendering while keeping its own identity.
if (!defined('ABSPATH')) exit;

/** Prefer the viewed content; use the latest published item for page/template previews. */
function hibuilder_dynamic_heading_id($query, $context_id = 0) {
    if($query === 'post' && !empty($GLOBALS['hibuilder_loop_post_id'])) return (int) $GLOBALS['hibuilder_loop_post_id'];
    if (!in_array($query, ['post', 'product'], true)) return 0;
    if ($context_id && get_post_type($context_id) === $query) {
        return $context_id;
    }
    $latest = get_posts([
        'post_type' => $query,
        'post_status' => 'publish',
        'posts_per_page' => 1,
        'orderby' => ['date' => 'DESC', 'ID' => 'DESC'],
        'ignore_sticky_posts' => true,
        'has_password' => false,
        'fields' => 'ids',
        'no_found_rows' => true,
    ]);
    return $latest ? $latest[0] : 0;
}

function hibuilder_dynamic_heading_fields($query, $context_id = 0) {
    if ($query === 'category') {
        $term = hibuilder_current_category();
        return ['title' => $term ? $term->name : __('Category Title', 'hibuilder')];
    }
    $id = hibuilder_dynamic_heading_id($query, $context_id);
    $fields = ['title' => $id ? get_the_title($id) : ''];
    if ($query === 'product') {
        $fields += array_fill_keys(['price', 'regular_price', 'sale_price', 'sku', 'stock_status', 'categories', 'tags', 'attributes', 'average_rating', 'review_count'], '');
        $product = $id && function_exists('wc_get_product') ? wc_get_product($id) : false;
        if (!$product) return $fields;
        foreach (['price', 'regular_price', 'sale_price'] as $key) {
            $values = [];
            if ($product->is_type('variable')) {
                $prices = $product->get_variation_prices(true);
                foreach ($prices[$key] ?? [] as $variation_id => $price) {
                    if ($key === 'sale_price' && (string) $price === (string) ($prices['regular_price'][$variation_id] ?? '')) continue;
                    if ($price !== '') $values[] = (float) $price;
                }
            } else {
                $getter = 'get_' . $key;
                $price = $product->$getter();
                if ($price !== '') $values[] = wc_get_price_to_display($product, ['price' => $price]);
            }
            if ($values) {
                $min = min($values);
                $max = max($values);
                $formatted = $min === $max ? wc_price($min) : wc_format_price_range($min, $max);
                $fields[$key] = html_entity_decode(wp_strip_all_tags($formatted), ENT_QUOTES, 'UTF-8');
            }
        }
        $fields['sku'] = $product->get_sku();
        $statuses = ['instock' => __('In Stock', 'hibuilder'), 'outofstock' => __('Out of Stock', 'hibuilder'), 'onbackorder' => __('On Backorder', 'hibuilder')];
        $fields['stock_status'] = $statuses[$product->get_stock_status()] ?? '';
        $fields['average_rating'] = (string) $product->get_average_rating();
        $fields['review_count'] = (string) $product->get_review_count();
        foreach (['categories' => 'product_cat', 'tags' => 'product_tag'] as $key => $taxonomy) {
            $terms = get_the_terms($id, $taxonomy);
            $fields[$key] = $terms && !is_wp_error($terms) ? implode(', ', wp_list_pluck($terms, 'name')) : '';
        }
        $attributes = [];
        foreach ($product->get_attributes() as $attribute) {
            if (!$attribute->get_visible()) continue;
            $values = $attribute->is_taxonomy() ? wc_get_product_terms($id, $attribute->get_name(), ['fields' => 'names']) : $attribute->get_options();
            if (!is_wp_error($values) && $values) $attributes[] = wc_attribute_label($attribute->get_name(), $product) . ': ' . implode(', ', $values);
        }
        $fields['attributes'] = implode('; ', $attributes);
        return $fields;
    }
    if ($query !== 'post') return $fields;
    $fields['author'] = $id ? get_the_author_meta('display_name', (int) get_post_field('post_author', $id)) : '';
    $fields['date'] = $id ? get_the_date(get_option('date_format'), $id) : '';
    foreach (['categories' => 'category', 'tags' => 'post_tag'] as $key => $taxonomy) {
        $terms = $id ? get_the_terms($id, $taxonomy) : false;
        $fields[$key] = $terms && !is_wp_error($terms) ? implode(', ', wp_list_pluck($terms, 'name')) : '';
    }
    return $fields;
}

function hibuilder_dynamic_heading_title($query, $context_id = 0) {
    $fields = hibuilder_dynamic_heading_fields($query, $context_id);
    return $fields['title'];
}

/** Resolve titles at render time, including headings inside header/footer templates. */
function hibuilder_render_dynamic_headings($layout) {
    if (strpos($layout, 'data-hb-heading-source') === false) return $layout;
    $context_id = is_singular() ? get_queried_object_id() : 0;
    $titles = [];
    return preg_replace_callback('/<(h[1-7]|p)\b([^>]*)>(.*?)<\/\1>/is', function ($match) use ($context_id, &$titles) {
        if (!preg_match('/\sdata-hb-heading-source=(["\'])(title|author|date|categories|tags|price|regular_price|sale_price|sku|stock_status|attributes|average_rating|review_count)\1/i', $match[2], $source)) return $match[0];
        if (!preg_match('/\sdata-hb-heading-query=(["\'])(post|product|category)\1/i', $match[2], $query)) return $match[0];
        if (!array_key_exists($query[2], $titles)) {
            $titles[$query[2]] = hibuilder_dynamic_heading_fields($query[2], $context_id);
        }
        $content = esc_html($titles[$query[2]][$source[2]] ?? '');
        // Update the dynamic text without discarding the user's optional link.
        if (preg_match('/^\s*(<a\b[^>]*>).*?(<\/a>)\s*$/is', $match[3], $link)) {
            $content = $link[1] . $content . $link[2];
        }
        return '<' . $match[1] . $match[2] . '>' . $content . '</' . $match[1] . '>';
    }, $layout);
}

add_filter('hibuilder_widget_variants', function ($variants) {
    $variants['advance-heading'] = [
        'base' => 'header',
        'label' => __('Advance Heading', 'hibuilder'),
    ];
    return $variants;
});

add_action('hibuilder_after_heading_widget', function () {
    if (get_post_type(hibuilder_get_current_post_id()) !== 'hibuilder_global') return;
    echo '<div class="hb-widget" data-type="advance-heading">';
    echo '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 4v16M19 4v16M5 12h14"/></svg>';
    echo '<span>' . esc_html__('Advance Heading', 'hibuilder') . '</span></div>';
});
