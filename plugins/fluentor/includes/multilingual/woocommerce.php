<?php

/**
 * WooCommerce product translation bridge
 *
 * Prices, SKUs, and stock levels are deliberately left untouched (they must
 * stay identical across languages). This bridge translates the user-facing
 * parts that the generic pipeline cannot reach because WooCommerce stores them
 * under underscore-prefixed meta keys:
 *
 *   - _product_attributes   custom (non-taxonomy) attribute names + values
 *   - pa_* taxonomy terms   product attribute terms -> translated siblings
 *   - _product_image_gallery  attachment IDs -> translated media siblings
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Return whether WooCommerce is active.
 *
 * @return bool
 */
function fluentor_is_woocommerce_active()
{
    return class_exists('WooCommerce');
}


/**
 * Return registered product attribute taxonomies (pa_*).
 *
 * @return array
 */
function fluentor_get_product_attribute_taxonomies()
{
    if (!function_exists('wc_get_attribute_taxonomies')) {
        return [];
    }

    $taxonomies = [];
    $attributes = wc_get_attribute_taxonomies();
    if (is_array($attributes)) {
        foreach ($attributes as $attribute) {
            if (!empty($attribute->attribute_name)) {
                $taxonomies[] = 'pa_' . sanitize_title($attribute->attribute_name);
            }
        }
    }

    return array_values(array_unique(array_filter($taxonomies)));
}


/**
 * Translate the WooCommerce-specific parts of a translated product.
 *
 * Runs inside fluentor_apply_post_translation_preview() after the generic meta
 * copy and the translated-term assignment, so the translated attribute meta and
 * pa_* terms overwrite the raw copied values.
 *
 * @param int    $source_post_id Source post ID.
 * @param int    $target_post_id Target post ID.
 * @param string $target_language Target language code.
 * @return array Handled keys/taxonomies.
 */
function fluentor_translate_woocommerce_product_meta($source_post_id, $target_post_id, $target_language)
{
    $source_post_id = (int) $source_post_id;
    $target_post_id = (int) $target_post_id;
    $target_language = sanitize_key((string) $target_language);

    if ($source_post_id <= 0 || $target_post_id <= 0 || !function_exists('fluentor_language_exists') || !fluentor_language_exists($target_language)) {
        return [];
    }

    if (get_post_type($source_post_id) !== 'product') {
        return [];
    }

    $source_language = function_exists('fluentor_get_post_language') ? fluentor_get_post_language($source_post_id) : '';
    if ($source_language === '') {
        return [];
    }

    $handled = [];

    // 1. Translate custom (non-taxonomy) product attributes.
    $raw_attributes = get_post_meta($source_post_id, '_product_attributes', true);
    if (is_array($raw_attributes) && !empty($raw_attributes)) {
        $translated_attributes = $raw_attributes;
        foreach ($raw_attributes as $attribute_key => $attribute) {
            if (!is_array($attribute)) {
                continue;
            }

            // A taxonomy attribute's name is its taxonomy (pa_color): only
            // custom attributes carry a readable name.
            if (empty($attribute['is_taxonomy']) && !empty($attribute['name']) && is_string($attribute['name'])) {
                $translated_attributes[$attribute_key]['name'] = fluentor_translate_single_value($attribute['name'], $source_language, $target_language, [
                    'scope' => 'woocommerce_attribute',
                    'attribute' => (string) $attribute_key,
                ]);
            }

            if (empty($attribute['is_taxonomy']) && !empty($attribute['value']) && is_string($attribute['value'])) {
                $values = array_map('trim', explode('|', $attribute['value']));
                $translated_values = [];
                foreach ($values as $value) {
                    $translated_values[] = $value === '' ? '' : fluentor_translate_single_value($value, $source_language, $target_language, [
                        'scope' => 'woocommerce_attribute_value',
                        'attribute' => (string) $attribute_key,
                    ]);
                }
                $translated_attributes[$attribute_key]['value'] = implode(' | ', $translated_values);
            }
        }

        if ($translated_attributes !== $raw_attributes) {
            update_post_meta($target_post_id, '_product_attributes', $translated_attributes);
            $handled[] = '_product_attributes';
        }
    }

    // 1b. Woo looks custom attributes up by the sanitized name, both in
    //     _product_attributes and in each variation's attribute_* meta, so a
    //     translated name needs a matching key.
    if (isset($translated_attributes) && $translated_attributes !== $raw_attributes) {
        $rekeyed_attributes = [];
        foreach ($translated_attributes as $attribute_key => $attribute) {
            $new_key = is_array($attribute) && empty($attribute['is_taxonomy']) && !empty($attribute['name']) ? sanitize_title($attribute['name']) : $attribute_key;
            $rekeyed_attributes[$new_key !== '' ? $new_key : $attribute_key] = $attribute;
        }
        update_post_meta($target_post_id, '_product_attributes', $rekeyed_attributes);
    }

    // 1c. Product type, visibility and shipping class are fixed WooCommerce
    //     taxonomies, not translatable ones: copy them as they are. Without the
    //     product_type term a variable product turns into a simple one.
    foreach (['product_type', 'product_visibility', 'product_shipping_class'] as $taxonomy) {
        if (!taxonomy_exists($taxonomy) || in_array($taxonomy, fluentor_get_multilingual_taxonomies(), true)) {
            continue;
        }
        $source_terms = wp_get_object_terms($source_post_id, $taxonomy, ['fields' => 'ids']);
        if (!is_wp_error($source_terms)) {
            wp_set_object_terms($target_post_id, array_map('intval', $source_terms), $taxonomy);
            $handled[] = $taxonomy;
        }
    }

    // 2. Map taxonomy attribute terms (pa_*) to their translated siblings.
    foreach (fluentor_get_product_attribute_taxonomies() as $taxonomy) {
        if (!taxonomy_exists($taxonomy)) {
            continue;
        }

        $source_terms = wp_get_object_terms($source_post_id, $taxonomy, ['fields' => 'ids']);
        if (is_wp_error($source_terms) || empty($source_terms)) {
            continue;
        }

        $target_term_ids = [];
        foreach ($source_terms as $source_term_id) {
            $source_term_id = (int) $source_term_id;
            $sibling = function_exists('fluentor_get_translated_term_id') ? fluentor_get_translated_term_id($source_term_id, $target_language, $taxonomy) : 0;
            $target_term_ids[] = $sibling ? $sibling : $source_term_id;
        }

        wp_set_object_terms($target_post_id, array_values(array_unique($target_term_ids)), $taxonomy);
        $handled[] = $taxonomy;
    }

    // 3. Remap the product gallery to translated attachments when media
    //    translations are enabled.
    if (function_exists('fluentor_media_translations_enabled') && fluentor_media_translations_enabled()) {
        $gallery = get_post_meta($source_post_id, '_product_image_gallery', true);
        if (is_string($gallery) && trim($gallery) !== '') {
            $remapped = [];
            foreach (explode(',', $gallery) as $attachment_id) {
                $attachment_id = (int) $attachment_id;
                if ($attachment_id <= 0) {
                    continue;
                }
                $sibling = function_exists('fluentor_get_translated_post_id') ? fluentor_get_translated_post_id($attachment_id, $target_language) : 0;
                $remapped[] = $sibling ? $sibling : $attachment_id;
            }

            $output = implode(',', $remapped);
            if ($output !== $gallery) {
                update_post_meta($target_post_id, '_product_image_gallery', $output);
                $handled[] = '_product_image_gallery';
            }
        }
    }

    // 4. Variable products: give the translation its own variations.
    if (fluentor_sync_translated_product_variations($source_post_id, $target_post_id, $source_language, $target_language)) {
        $handled[] = 'variations';
    }

    if (function_exists('wc_delete_product_transients')) {
        wc_delete_product_transients($target_post_id);
    }

    if (!empty($handled) && function_exists('fluentor_add_debug_log')) {
        fluentor_add_debug_log('Translated WooCommerce product fields on translated product.', 'INFO', [
            'source_post_id' => $source_post_id,
            'target_post_id' => $target_post_id,
            'target_language' => $target_language,
            'handled' => $handled,
        ]);
    }

    return $handled;
}


/**
 * Return the WooCommerce-specific signature payload for one post.
 *
 * Includes attribute meta and gallery so changing them marks the translation
 * outdated, mirroring the generic meta/ACF signature behaviour.
 *
 * @param int $post_id Post ID.
 * @return array
 */
function fluentor_get_woocommerce_signature_payload($post_id)
{
    $post_id = (int) $post_id;
    if ($post_id <= 0 || get_post_type($post_id) !== 'product') {
        return [];
    }

    $payload = [];
    $attributes = get_post_meta($post_id, '_product_attributes', true);
    if ($attributes !== '') {
        $payload['_product_attributes'] = $attributes;
    }

    $gallery = get_post_meta($post_id, '_product_image_gallery', true);
    if ($gallery !== '') {
        $payload['_product_image_gallery'] = $gallery;
    }

    return $payload;
}


/**
 * WooCommerce pages that WooCommerce looks up by a single stored page ID.
 *
 * @return string[]
 */
function fluentor_get_woocommerce_special_pages()
{
    return ['shop', 'cart', 'checkout', 'myaccount', 'terms', 'refund_returns'];
}

/**
 * Point WooCommerce's special pages (Shop, Cart, Checkout, My Account, Terms)
 * at the current language's translation.
 *
 * WooCommerce reads each of these from one option through wc_get_page_id(),
 * so without this a translated Cart page is not treated as the cart, checkout
 * links lead to the default-language checkout, and the shop title stays in the
 * default language. Front end only: wp-admin (Woo's own settings screen) always
 * sees the stored pages.
 *
 * Only active after wp_loaded: WooCommerce derives the product archive slug
 * from the Shop page while registering post types on init, and that slug must
 * stay the default-language one so /bg/shop/ keeps matching the archive.
 *
 * @param int|string $page_id Stored page ID.
 * @return int|string
 */
function fluentor_localize_woocommerce_page_id($page_id)
{
    $page_id = (int) $page_id;
    if ($page_id <= 0 || !did_action('wp_loaded') || is_admin()) {
        return $page_id;
    }
    if (function_exists('fluentor_is_native_multilingual_runtime_enabled') && !fluentor_is_native_multilingual_runtime_enabled()) {
        return $page_id;
    }

    $language_code = fluentor_get_current_language();
    if (!fluentor_language_exists($language_code) || $language_code === fluentor_get_default_language()) {
        return $page_id;
    }

    $sibling = (int) fluentor_get_translated_post_id($page_id, $language_code);
    if ($sibling > 0 && $sibling !== $page_id && get_post_status($sibling) === 'publish') {
        return $sibling;
    }

    return $page_id;
}
foreach (fluentor_get_woocommerce_special_pages() as $fluentor_wc_page) {
    add_filter('woocommerce_get_' . $fluentor_wc_page . '_page_id', 'fluentor_localize_woocommerce_page_id');
}
unset($fluentor_wc_page);

/**
 * The translated Shop page's permalink is the language's product archive, so
 * links, the language switcher and canonical redirects all land on the
 * working shop URL even when the translated page has its own slug.
 *
 * @param string $link    Page permalink.
 * @param int    $post_id Page ID.
 * @return string
 */
function fluentor_localize_translated_shop_page_link($link, $post_id)
{
    if (!fluentor_is_woocommerce_active() || !function_exists('wc_get_page_id')) {
        return $link;
    }
    $post_id = (int) $post_id;
    $stored_shop_id = (int) get_option('woocommerce_shop_page_id');
    if ($stored_shop_id <= 0 || $post_id === $stored_shop_id) {
        return $link;
    }
    $language_code = fluentor_get_post_language($post_id);
    if ($language_code === fluentor_get_default_language() || (int) fluentor_get_translated_post_id($stored_shop_id, $language_code) !== $post_id) {
        return $link;
    }

    $archive = get_post_type_archive_link('product');
    return $archive ? fluentor_localize_url($archive, $language_code, false) : $link;
}
add_filter('page_link', 'fluentor_localize_translated_shop_page_link', 20, 2);


/**
 * Return the payment gateway IDs whose saved settings are translated.
 *
 * Read from WooCommerce's stored gateway order (every gateway the store has
 * seen) plus the core gateways, without instantiating the gateways: their
 * constructors read the settings, and the option filters must be in place
 * before that happens.
 *
 * @return string[]
 */
function fluentor_get_woocommerce_gateway_ids()
{
    $ids = ['bacs', 'cheque', 'cod', 'paypal'];
    $order = get_option('woocommerce_gateway_order');
    if (is_array($order)) {
        $ids = array_merge($ids, array_map('strval', array_keys($order)));
    }
    /**
     * Filters the payment gateway IDs whose title/description are translated.
     *
     * @param string[] $ids Gateway IDs.
     */
    $ids = (array) apply_filters('fluentor_woocommerce_gateway_ids', $ids);
    return array_values(array_unique(array_filter(array_map('sanitize_key', $ids))));
}

/**
 * Translate a text the store saved in WooCommerce's settings through
 * WooCommerce's translations for the active locale.
 *
 * Payment method titles/descriptions and shipping labels are stored once, in
 * the language the admin saved them in, so they never follow the page
 * language. Passing them through translate() turns WooCommerce's own default
 * texts ("Cash on delivery") into the visitor's language; any custom text has
 * no catalog entry and is returned unchanged.
 *
 * @param string $text Saved text.
 * @return string
 */
function fluentor_translate_woocommerce_setting_text($text)
{
    if (!is_string($text) || trim($text) === '') {
        return $text;
    }
    // phpcs:ignore WordPress.WP.I18n.LowLevelTranslationFunction, WordPress.WP.I18n.NonSingularStringLiteralText, WordPress.WP.I18n.TextDomainMismatch -- Deliberately looks up WooCommerce's translation of a stored default text.
    $translated = translate($text, 'woocommerce');

    /**
     * Filters a translated WooCommerce settings text (payment method title,
     * description, instructions, shipping label).
     *
     * @param string $translated Translated text.
     * @param string $text       Stored text.
     */
    return (string) apply_filters('fluentor_woocommerce_setting_text', $translated, $text);
}

/**
 * Translate a payment gateway's saved title, description and instructions
 * on the front end. wp-admin keeps the stored values so they stay editable.
 *
 * @param mixed $settings Gateway settings option value.
 * @return mixed
 */
function fluentor_translate_woocommerce_gateway_settings($settings)
{
    if (!is_array($settings) || is_admin()) {
        return $settings;
    }
    if (function_exists('fluentor_is_native_multilingual_runtime_enabled') && !fluentor_is_native_multilingual_runtime_enabled()) {
        return $settings;
    }
    foreach (['title', 'description', 'instructions'] as $field) {
        if (isset($settings[$field])) {
            $settings[$field] = fluentor_translate_woocommerce_setting_text($settings[$field]);
        }
    }
    return $settings;
}

/**
 * Register the gateway settings filters once WooCommerce is loaded.
 *
 * @return void
 */
function fluentor_register_woocommerce_gateway_text_filters()
{
    if (!fluentor_is_woocommerce_active()) {
        return;
    }
    foreach (fluentor_get_woocommerce_gateway_ids() as $gateway_id) {
        add_filter('option_woocommerce_' . $gateway_id . '_settings', 'fluentor_translate_woocommerce_gateway_settings');
    }
}
add_action('plugins_loaded', 'fluentor_register_woocommerce_gateway_text_filters', 20);

/**
 * Translate shipping method labels ("Flat rate", "Free shipping") the same way.
 *
 * @param string $label Shipping rate label.
 * @return string
 */
function fluentor_translate_woocommerce_shipping_label($label)
{
    if (is_admin()) {
        return $label;
    }
    return fluentor_translate_woocommerce_setting_text($label);
}
add_filter('woocommerce_shipping_rate_label', 'fluentor_translate_woocommerce_shipping_label');


/*
 * -------------------------------------------------------------------------
 * Variable products
 * -------------------------------------------------------------------------
 */

/**
 * Meta on a translated variation pointing at the default-language variation
 * it was created from. Links the variations of one product across languages.
 */
define('FLUENTOR_VARIATION_SOURCE_META', '_fluentor_variation_source');

/**
 * Map a source product's variation attributes onto its translation.
 *
 * Keys are WooCommerce's variation attribute keys (sanitized attribute name,
 * without the attribute_ prefix). Taxonomy attributes keep their key and swap
 * each term slug for the translated term's slug; custom attributes get the
 * translated name's key and the value at the same position in the translated
 * value list.
 *
 * @param int    $source_post_id  Source product ID.
 * @param int    $target_post_id  Translated product ID.
 * @param string $target_language Target language code.
 * @return array<string,array{key:string,values:array<string,string>,taxonomy:string}>
 */
function fluentor_get_woocommerce_variation_attribute_map($source_post_id, $target_post_id, $target_language)
{
    $source_attributes = get_post_meta((int) $source_post_id, '_product_attributes', true);
    $target_attributes = get_post_meta((int) $target_post_id, '_product_attributes', true);
    if (!is_array($source_attributes) || !is_array($target_attributes)) {
        return [];
    }

    $target_list = array_values($target_attributes);
    $map = [];
    $position = 0;
    foreach ($source_attributes as $source_attribute) {
        $target_attribute = isset($target_list[$position]) && is_array($target_list[$position]) ? $target_list[$position] : null;
        $position++;
        if (!is_array($source_attribute) || empty($source_attribute['name'])) {
            continue;
        }

        $source_key = sanitize_title((string) $source_attribute['name']);
        if (!empty($source_attribute['is_taxonomy'])) {
            $map[$source_key] = ['key' => $source_key, 'values' => [], 'taxonomy' => (string) $source_attribute['name']];
            continue;
        }

        $target_name = $target_attribute && !empty($target_attribute['name']) ? (string) $target_attribute['name'] : (string) $source_attribute['name'];
        $source_values = array_map('trim', explode('|', (string) (isset($source_attribute['value']) ? $source_attribute['value'] : '')));
        $target_values = $target_attribute ? array_map('trim', explode('|', (string) (isset($target_attribute['value']) ? $target_attribute['value'] : ''))) : $source_values;
        $values = [];
        foreach ($source_values as $index => $source_value) {
            if ($source_value !== '') {
                $values[$source_value] = isset($target_values[$index]) && $target_values[$index] !== '' ? $target_values[$index] : $source_value;
            }
        }
        $map[$source_key] = ['key' => sanitize_title($target_name), 'values' => $values, 'taxonomy' => ''];
    }

    return $map;
}

/**
 * Translate one variation attribute pair (key => value) with the map above.
 *
 * An empty value means "Any" and stays empty.
 *
 * @param string $key             Source attribute key.
 * @param string $value           Source value (term slug or custom text).
 * @param array  $map             Attribute map.
 * @param string $target_language Target language code.
 * @return array{0:string,1:string}
 */
function fluentor_translate_woocommerce_variation_attribute($key, $value, array $map, $target_language)
{
    $key = (string) $key;
    $value = (string) $value;
    if (!isset($map[$key])) {
        return [$key, $value];
    }
    $entry = $map[$key];
    if ($value === '') {
        return [$entry['key'], ''];
    }

    if ($entry['taxonomy'] !== '') {
        $term = get_term_by('slug', $value, $entry['taxonomy']);
        $sibling = $term instanceof WP_Term && function_exists('fluentor_get_translated_term_id') ? fluentor_get_translated_term_id((int) $term->term_id, $target_language, $entry['taxonomy']) : 0;
        $sibling_term = $sibling ? get_term($sibling, $entry['taxonomy']) : null;
        return [$entry['key'], $sibling_term instanceof WP_Term ? (string) $sibling_term->slug : $value];
    }

    // Variations may store the value with different case or spacing than the
    // parent's list; match the way WooCommerce does.
    foreach ($entry['values'] as $source_value => $target_value) {
        if ($source_value === $value || sanitize_title($source_value) === sanitize_title($value)) {
            return [$entry['key'], $target_value];
        }
    }

    return [$entry['key'], $value];
}

/**
 * Create or update a translated variable product's variations.
 *
 * Each source variation gets one translated variation (found again on the
 * next translation through FLUENTOR_VARIATION_SOURCE_META), with the same
 * price, stock and shipping data, translated attribute values and a
 * translated description. Translated variations whose source variation was
 * deleted are removed; variations added by hand on the translation are left
 * alone.
 *
 * @param int    $source_post_id  Source product ID.
 * @param int    $target_post_id  Translated product ID.
 * @param string $source_language Source language code.
 * @param string $target_language Target language code.
 * @return bool Whether the product had variations to sync.
 */
function fluentor_sync_translated_product_variations($source_post_id, $target_post_id, $source_language, $target_language)
{
    if (!function_exists('wc_get_product') || !class_exists('WC_Product_Variation')) {
        return false;
    }
    $source_post_id = (int) $source_post_id;
    $target_post_id = (int) $target_post_id;

    $source_variation_ids = get_posts([
        'post_type' => 'product_variation',
        'post_parent' => $source_post_id,
        'post_status' => ['publish', 'private'],
        'numberposts' => -1,
        'orderby' => ['menu_order' => 'ASC', 'ID' => 'ASC'],
        'fields' => 'ids',
    ]);
    $source_type_terms = wp_get_object_terms($source_post_id, 'product_type', ['fields' => 'slugs']);
    $is_variable = !is_wp_error($source_type_terms) && in_array('variable', (array) $source_type_terms, true);
    if (!$is_variable && empty($source_variation_ids)) {
        return false;
    }

    // The product type term was only just set; forget any cached "simple".
    if (class_exists('WC_Cache_Helper') && method_exists('WC_Cache_Helper', 'invalidate_cache_group')) {
        WC_Cache_Helper::invalidate_cache_group('product_' . $target_post_id);
    }

    $existing = [];
    $target_children = get_posts([
        'post_type' => 'product_variation',
        'post_parent' => $target_post_id,
        'post_status' => 'any',
        'numberposts' => -1,
        'fields' => 'ids',
    ]);
    foreach ($target_children as $target_variation_id) {
        $linked_source = (int) get_post_meta($target_variation_id, FLUENTOR_VARIATION_SOURCE_META, true);
        if ($linked_source > 0) {
            $existing[$linked_source] = (int) $target_variation_id;
        }
    }

    $map = fluentor_get_woocommerce_variation_attribute_map($source_post_id, $target_post_id, $target_language);
    $media_enabled = function_exists('fluentor_media_translations_enabled') && fluentor_media_translations_enabled();
    $copied_props = [
        'status', 'menu_order', 'regular_price', 'sale_price', 'date_on_sale_from', 'date_on_sale_to',
        'manage_stock', 'stock_quantity', 'stock_status', 'backorders', 'low_stock_amount',
        'weight', 'length', 'width', 'height', 'tax_class', 'shipping_class_id',
        'virtual', 'downloadable', 'downloads', 'download_limit', 'download_expiry', 'image_id',
    ];

    $previous_syncing = !empty($GLOBALS['fluentor_syncing_woocommerce_products']);
    $GLOBALS['fluentor_syncing_woocommerce_products'] = true;
    $kept = [];
    try {
        foreach ($source_variation_ids as $source_variation_id) {
            $source_variation = wc_get_product((int) $source_variation_id);
            if (!$source_variation instanceof WC_Product_Variation) {
                continue;
            }

            $target_variation = isset($existing[(int) $source_variation_id]) ? wc_get_product($existing[(int) $source_variation_id]) : null;
            if (!$target_variation instanceof WC_Product_Variation) {
                $target_variation = new WC_Product_Variation();
            }
            $target_variation->set_parent_id($target_post_id);

            foreach ($copied_props as $prop) {
                $getter = 'get_' . $prop;
                $setter = 'set_' . $prop;
                if (is_callable([$source_variation, $getter]) && is_callable([$target_variation, $setter])) {
                    $target_variation->{$setter}($source_variation->{$getter}('edit'));
                }
            }

            if ($media_enabled && $source_variation->get_image_id('edit')) {
                $image_sibling = fluentor_get_translated_post_id((int) $source_variation->get_image_id('edit'), $target_language);
                if ($image_sibling) {
                    $target_variation->set_image_id($image_sibling);
                }
            }

            $attributes = [];
            foreach ($source_variation->get_attributes('edit') as $key => $value) {
                list($target_key, $target_value) = fluentor_translate_woocommerce_variation_attribute($key, $value, $map, $target_language);
                $attributes[$target_key] = $target_value;
            }
            $target_variation->set_attributes($attributes);

            $description = (string) $source_variation->get_description('edit');
            $target_variation->set_description($description !== '' ? fluentor_translate_single_value($description, $source_language, $target_language, [
                'scope' => 'woocommerce_variation_description',
                'variation_id' => (int) $source_variation_id,
            ]) : '');

            $target_variation->update_meta_data(FLUENTOR_VARIATION_SOURCE_META, (int) $source_variation_id);
            $kept[] = (int) $target_variation->save();
        }

        foreach ($existing as $linked_source => $target_variation_id) {
            if (!in_array((int) $target_variation_id, $kept, true)) {
                $orphan = wc_get_product($target_variation_id);
                if ($orphan instanceof WC_Product_Variation) {
                    $orphan->delete(true);
                }
            }
        }

        $default_attributes = get_post_meta($source_post_id, '_default_attributes', true);
        if (is_array($default_attributes)) {
            $translated_defaults = [];
            foreach ($default_attributes as $key => $value) {
                list($target_key, $target_value) = fluentor_translate_woocommerce_variation_attribute($key, $value, $map, $target_language);
                $translated_defaults[$target_key] = $target_value;
            }
            update_post_meta($target_post_id, '_default_attributes', $translated_defaults);
        }

        if (class_exists('WC_Product_Variable')) {
            WC_Product_Variable::sync($target_post_id);
        }
    } finally {
        $GLOBALS['fluentor_syncing_woocommerce_products'] = $previous_syncing;
    }

    return true;
}


/*
 * -------------------------------------------------------------------------
 * Price and stock shared across languages
 * -------------------------------------------------------------------------
 */

/**
 * Product properties kept identical on every language copy of a product or
 * variation. Stock quantity is handled separately (see below) so sales in
 * two languages at once both count.
 *
 * @return string[]
 */
function fluentor_get_woocommerce_synced_product_props()
{
    $props = [
        'regular_price', 'sale_price', 'date_on_sale_from', 'date_on_sale_to',
        'manage_stock', 'stock_quantity', 'stock_status', 'backorders', 'low_stock_amount',
        'sold_individually', 'weight', 'length', 'width', 'height',
        'tax_status', 'tax_class', 'shipping_class_id', 'virtual',
    ];

    /**
     * Filters the product properties copied to every language version of a
     * product when one of them is saved. Return an empty array to stop
     * syncing.
     *
     * @param string[] $props WC_Product property names (get_/set_ pairs).
     */
    return array_values(array_filter((array) apply_filters('fluentor_woocommerce_synced_product_props', $props), 'is_string'));
}

/**
 * Return the other language versions of a product or variation.
 *
 * @param int $product_id Product or variation ID.
 * @return int[]
 */
function fluentor_get_woocommerce_product_sibling_ids($product_id)
{
    $product_id = (int) $product_id;
    $post_type = get_post_type($product_id);

    if ($post_type === 'product') {
        $ids = array_map('intval', array_values(fluentor_get_post_translations($product_id, true)));
    } elseif ($post_type === 'product_variation') {
        $root = (int) get_post_meta($product_id, FLUENTOR_VARIATION_SOURCE_META, true);
        $root = $root > 0 ? $root : $product_id;
        $ids = array_map('intval', get_posts([
            'post_type' => 'product_variation',
            'post_status' => 'any',
            'numberposts' => -1,
            'fields' => 'ids',
                'meta_key' => FLUENTOR_VARIATION_SOURCE_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Only runs when a product is saved or its stock changes.
            'meta_value' => $root, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- See above.
        ]));
        $ids[] = $root;
    } else {
        return [];
    }

    return array_values(array_diff(array_unique(array_filter($ids)), [$product_id]));
}

/**
 * Copy the synced properties of a saved product to its language versions.
 *
 * @param int             $product_id Saved product or variation ID.
 * @param WC_Product|null $product    Saved product object.
 * @return void
 */
function fluentor_sync_woocommerce_product_to_siblings($product_id, $product = null)
{
    if (!empty($GLOBALS['fluentor_syncing_woocommerce_products']) || !function_exists('wc_get_product')) {
        return;
    }
    $product = $product instanceof WC_Product ? $product : wc_get_product($product_id);
    if (!$product instanceof WC_Product) {
        return;
    }
    $sibling_ids = fluentor_get_woocommerce_product_sibling_ids($product->get_id());
    if (empty($sibling_ids)) {
        return;
    }

    $props = fluentor_get_woocommerce_synced_product_props();
    // During a stock change the quantity travels as a difference instead.
    if (!empty($GLOBALS['fluentor_woocommerce_stock_change'][$product->get_id()])) {
        $props = array_diff($props, ['stock_quantity']);
    }

    $GLOBALS['fluentor_syncing_woocommerce_products'] = true;
    try {
        foreach ($sibling_ids as $sibling_id) {
            $sibling = wc_get_product($sibling_id);
            if (!$sibling instanceof WC_Product) {
                continue;
            }
            foreach ($props as $prop) {
                $getter = 'get_' . $prop;
                $setter = 'set_' . $prop;
                if (!is_callable([$product, $getter]) || !is_callable([$sibling, $setter])) {
                    continue;
                }
                $value = $product->{$getter}('edit');
                $current = $sibling->{$getter}('edit');
                $same = $value instanceof WC_DateTime || $current instanceof WC_DateTime
                    ? (($value ? $value->getTimestamp() : null) === ($current ? $current->getTimestamp() : null))
                    : $value == $current; // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- '10' and 10 are the same price.
                if (!$same) {
                    $sibling->{$setter}($value);
                }
            }
            if (!empty($sibling->get_changes())) {
                $sibling->save();
                if ($sibling instanceof WC_Product_Variation && class_exists('WC_Product_Variable')) {
                    WC_Product_Variable::sync($sibling->get_parent_id());
                }
            }
        }
    } finally {
        $GLOBALS['fluentor_syncing_woocommerce_products'] = false;
    }
}
add_action('woocommerce_update_product', 'fluentor_sync_woocommerce_product_to_siblings', 20, 2);
add_action('woocommerce_update_product_variation', 'fluentor_sync_woocommerce_product_to_siblings', 20, 2);

/**
 * Remember a product's stock before WooCommerce changes it.
 *
 * Read straight from the database: the product object handed to the hook can
 * be older than the stored value (a cart loaded earlier in the request).
 *
 * @param WC_Product $product Product whose stock is about to change.
 * @return void
 */
function fluentor_record_woocommerce_stock_before_change($product)
{
    if (!empty($GLOBALS['fluentor_syncing_woocommerce_products']) || !$product instanceof WC_Product) {
        return;
    }
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Needs the stored value, not a cached one.
    $stock = $wpdb->get_var($wpdb->prepare("SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = '_stock'", $product->get_id()));
    $GLOBALS['fluentor_woocommerce_stock_change'][$product->get_id()] = ['before' => $stock === null ? null : (float) $stock];
}
add_action('woocommerce_product_before_set_stock', 'fluentor_record_woocommerce_stock_before_change');
add_action('woocommerce_variation_before_set_stock', 'fluentor_record_woocommerce_stock_before_change');

/**
 * Apply a stock change to the product's other language versions.
 *
 * Applied as an increase/decrease (an atomic update in WooCommerce) rather
 * than copying the new number, so two orders placed at the same moment in
 * different languages both reduce the shared stock.
 *
 * @param WC_Product $product Product whose stock changed.
 * @return void
 */
function fluentor_sync_woocommerce_stock_change($product)
{
    if (!$product instanceof WC_Product || !function_exists('wc_update_product_stock')) {
        return;
    }
    $product_id = $product->get_id();
    $change = isset($GLOBALS['fluentor_woocommerce_stock_change'][$product_id]) ? $GLOBALS['fluentor_woocommerce_stock_change'][$product_id] : null;
    unset($GLOBALS['fluentor_woocommerce_stock_change'][$product_id]);
    if (!empty($GLOBALS['fluentor_syncing_woocommerce_products']) || !is_array($change) || $change['before'] === null) {
        return;
    }

    $delta = (float) $product->get_stock_quantity() - $change['before'];
    if ($delta == 0) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- Float comparison with zero.
        return;
    }

    $GLOBALS['fluentor_syncing_woocommerce_products'] = true;
    try {
        foreach (fluentor_get_woocommerce_product_sibling_ids($product_id) as $sibling_id) {
            $sibling = wc_get_product($sibling_id);
            if ($sibling instanceof WC_Product && $sibling->managing_stock()) {
                wc_update_product_stock($sibling, abs($delta), $delta < 0 ? 'decrease' : 'increase');
            }
        }
    } finally {
        $GLOBALS['fluentor_syncing_woocommerce_products'] = false;
    }
}
add_action('woocommerce_product_set_stock', 'fluentor_sync_woocommerce_stock_change');
add_action('woocommerce_variation_set_stock', 'fluentor_sync_woocommerce_stock_change');
