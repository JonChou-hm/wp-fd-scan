<?php

/**
 * Translation providers — Block attribute text
 *
 * Block markup keeps some readable text outside the HTML, in the JSON of the
 * block comment: <!-- wp:search {"label":"Search","buttonText":"Search"} /-->.
 * The HTML translator treats block comments as tags (WordPress escapes <, >
 * and -- inside them), so that text survives untouched — but untranslated.
 * This module collects those attribute strings so they can be translated in
 * the same provider batch as the HTML, then writes them back.
 *
 * Only attributes on an explicit allowlist are translated: block attributes
 * mix readable text with identifiers (ref, slug, url, className, metadata…)
 * whose translation would break the block.
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Return the attribute keys whose string values are readable text for a block.
 *
 * @param string $block_name Block name, e.g. core/search.
 * @return string[]
 */
function fluentor_get_block_translatable_attribute_keys($block_name)
{
    $block_name = (string) $block_name;

    // Keys that hold readable text in any block that uses them.
    $keys = ['label', 'buttonText', 'placeholder', 'moreText', 'emptyMessage', 'loadingText'];

    $per_block = [
        'core/navigation-link' => ['label', 'title', 'description'],
        'core/navigation-submenu' => ['label', 'title', 'description'],
        'core/search' => ['label', 'buttonText', 'placeholder'],
        'core/read-more' => ['content'],
        'core/post-excerpt' => ['moreText'],
        'core/post-terms' => ['prefix', 'suffix', 'separator'],
        'core/post-navigation-link' => ['label'],
        'core/query-pagination-next' => ['label'],
        'core/query-pagination-previous' => ['label'],
        'core/comments-pagination-next' => ['label'],
        'core/comments-pagination-previous' => ['label'],
        'core/home-link' => ['label'],
        'core/social-link' => ['label'],
        'core/cover' => ['alt'],
        'core/media-text' => ['mediaAlt'],
        // WooCommerce blocks (from their block.json definitions).
        'woocommerce/checkout-terms-block' => ['text'],
        'woocommerce/featured-category' => ['linkText'],
        'woocommerce/featured-product' => ['linkText'],
        'woocommerce/product-summary' => ['linkText'],
        'woocommerce/filter-wrapper' => ['heading'],
        'woocommerce/mini-cart-cart-button-block' => ['cartButtonLabel'],
        'woocommerce/mini-cart-checkout-button-block' => ['checkoutButtonLabel'],
        'woocommerce/mini-cart-shopping-button-block' => ['startShoppingButtonLabel'],
        'woocommerce/mini-cart-title-label-block' => ['label'],
        'woocommerce/order-confirmation-additional-fields-wrapper' => ['heading'],
        'woocommerce/order-confirmation-billing-wrapper' => ['heading'],
        'woocommerce/order-confirmation-downloads-wrapper' => ['heading'],
        'woocommerce/order-confirmation-shipping-wrapper' => ['heading'],
        'woocommerce/order-confirmation-totals-wrapper' => ['heading'],
        'woocommerce/product-reviews-pagination-next' => ['label'],
        'woocommerce/product-reviews-pagination-previous' => ['label'],
    ];

    if (isset($per_block[$block_name])) {
        $keys = array_merge($keys, $per_block[$block_name]);
    }

    /**
     * Filters which attributes of a block are translated as readable text.
     *
     * Third-party blocks opt in here, for example:
     * add_filter('fluentor_block_translatable_attributes', fn($keys, $name) =>
     *     $name === 'acme/cta' ? array_merge($keys, ['headline']) : $keys, 10, 2);
     *
     * @param string[] $keys       Attribute keys.
     * @param string   $block_name Block name.
     */
    $keys = (array) apply_filters('fluentor_block_translatable_attributes', $keys, $block_name);

    return array_values(array_unique(array_filter(array_map('strval', $keys))));
}

/**
 * Whether an attribute value looks like readable text worth translating.
 *
 * @param mixed $value Attribute value.
 * @return bool
 */
function fluentor_is_translatable_block_attribute_value($value)
{
    if (!is_string($value)) {
        return false;
    }
    $trimmed = trim($value);
    if ($trimmed === '' || preg_match('#^(https?:)?//#i', $trimmed) || preg_match('#^[/\#?]#', $trimmed)) {
        return false;
    }
    // Needs at least one letter in any script.
    return (bool) preg_match('/\p{L}/u', $trimmed);
}

/**
 * Collect translatable attribute strings from block markup, in document order.
 *
 * @param string $content Block markup.
 * @return array<int,array{path:array,block:string,key:string,value:string}>
 */
function fluentor_collect_block_attribute_items($content)
{
    $content = (string) $content;
    if ($content === '' || !function_exists('has_blocks') || !has_blocks($content)) {
        return [];
    }

    $items = [];
    fluentor_walk_block_attribute_items(parse_blocks($content), [], $items);

    return $items;
}

/**
 * Recursive helper for fluentor_collect_block_attribute_items().
 *
 * @param array $blocks Parsed blocks.
 * @param array $path   Path of indexes to this list.
 * @param array $items  Collected items (by reference).
 * @return void
 */
function fluentor_walk_block_attribute_items(array $blocks, array $path, array &$items)
{
    foreach ($blocks as $index => $block) {
        if (!is_array($block) || empty($block['blockName'])) {
            continue;
        }
        $block_path = array_merge($path, [$index]);
        $attrs = isset($block['attrs']) && is_array($block['attrs']) ? $block['attrs'] : [];
        foreach (fluentor_get_block_translatable_attribute_keys($block['blockName']) as $key) {
            if (isset($attrs[$key]) && fluentor_is_translatable_block_attribute_value($attrs[$key])) {
                $items[] = [
                    'path' => $block_path,
                    'block' => (string) $block['blockName'],
                    'key' => $key,
                    'value' => (string) $attrs[$key],
                ];
            }
        }
        if (!empty($block['innerBlocks']) && is_array($block['innerBlocks'])) {
            fluentor_walk_block_attribute_items($block['innerBlocks'], array_merge($block_path, ['innerBlocks']), $items);
        }
    }
}

/**
 * Write translated attribute strings back into block markup.
 *
 * Each item is located by its path and re-checked (same block name, same
 * source value) before it is replaced, so markup whose structure changed is
 * left alone rather than corrupted. Markup is only re-serialized when at least
 * one value actually changed.
 *
 * @param string $content      Block markup (the HTML may already be translated).
 * @param array  $items        Items from fluentor_collect_block_attribute_items().
 * @param array  $translations Translated values keyed by item index.
 * @return string
 */
function fluentor_apply_block_attribute_translations($content, array $items, array $translations)
{
    $content = (string) $content;
    if ($content === '' || empty($items) || empty($translations) || !has_blocks($content)) {
        return $content;
    }

    $blocks = parse_blocks($content);
    $changed = false;

    foreach ($items as $index => $item) {
        if (!isset($translations[$index]) || !is_string($translations[$index]) || $translations[$index] === $item['value']) {
            continue;
        }
        $block = &fluentor_get_parsed_block_by_path($blocks, $item['path']);
        if (
            is_array($block)
            && isset($block['blockName'], $block['attrs'][$item['key']])
            && $block['blockName'] === $item['block']
            && $block['attrs'][$item['key']] === $item['value']
        ) {
            $block['attrs'][$item['key']] = $translations[$index];
            $changed = true;
        }
        unset($block);
    }

    return $changed ? serialize_blocks($blocks) : $content;
}

/**
 * Return a reference to the parsed block at a path, or a reference to null.
 *
 * @param array $blocks Parsed blocks (by reference).
 * @param array $path   Path of indexes / 'innerBlocks' segments.
 * @return mixed
 */
function &fluentor_get_parsed_block_by_path(array &$blocks, array $path)
{
    $null = null;
    $current = &$blocks;
    foreach ($path as $segment) {
        if (!is_array($current) || !array_key_exists($segment, $current)) {
            return $null;
        }
        $current = &$current[$segment];
    }
    return $current;
}

/**
 * Build provider items for a markup field's block attributes.
 *
 * @param string $field_id Field ID the attributes belong to (e.g. post_content).
 * @param array  $attribute_items Items from fluentor_collect_block_attribute_items().
 * @return array<int,array{id:string,value:string}>
 */
function fluentor_build_block_attribute_translation_items($field_id, array $attribute_items)
{
    $provider_items = [];
    foreach ($attribute_items as $index => $item) {
        $provider_items[] = [
            'id' => fluentor_get_block_attribute_item_id($field_id, $index),
            'value' => $item['value'],
        ];
    }
    return $provider_items;
}

/**
 * Provider item ID for one block attribute of a field.
 *
 * @param string $field_id Field ID.
 * @param int    $index    Attribute item index.
 * @return string
 */
function fluentor_get_block_attribute_item_id($field_id, $index)
{
    return $field_id . '#block_attr#' . (int) $index;
}

/**
 * Pick a field's attribute translations out of a provider response map.
 *
 * @param string $field_id         Field ID.
 * @param array  $attribute_items  Items from fluentor_collect_block_attribute_items().
 * @param array  $translated_items Provider results keyed by item ID.
 * @return array<int,string>
 */
function fluentor_extract_block_attribute_translations($field_id, array $attribute_items, array $translated_items)
{
    $translations = [];
    foreach (array_keys($attribute_items) as $index) {
        $item_id = fluentor_get_block_attribute_item_id($field_id, $index);
        if (isset($translated_items[$item_id]) && is_string($translated_items[$item_id])) {
            $translations[$index] = $translated_items[$item_id];
        }
    }
    return $translations;
}

/**
 * Translate a block markup document: its HTML text and its attribute text, in
 * one provider batch. Used for content that is not a regular post field
 * (template parts, templates, navigation menus, synced patterns).
 *
 * @param string $content         Block markup.
 * @param string $source_language Source language.
 * @param string $target_language Target language.
 * @param array  $context         Translation context.
 * @return string
 */
function fluentor_translate_block_markup($content, $source_language, $target_language, array $context = [])
{
    $content = (string) $content;
    if (trim($content) === '') {
        return $content;
    }

    $attribute_items = fluentor_collect_block_attribute_items($content);
    $html_attribute_items = fluentor_collect_html_attribute_items($content);
    $items = array_merge(
        [['id' => 'markup', 'value' => $content]],
        fluentor_build_block_attribute_translation_items('markup', $attribute_items),
        fluentor_build_html_attribute_translation_items('markup', $html_attribute_items)
    );

    $translated_items = fluentor_translate_text_items($items, $source_language, $target_language, array_merge(['scope' => 'block_markup'], $context));
    $translated = isset($translated_items['markup']) ? (string) $translated_items['markup'] : $content;
    $translated = fluentor_apply_html_attribute_translations(
        $translated,
        $html_attribute_items,
        fluentor_extract_html_attribute_translations('markup', $html_attribute_items, $translated_items)
    );

    return fluentor_apply_block_attribute_translations(
        $translated,
        $attribute_items,
        fluentor_extract_block_attribute_translations('markup', $attribute_items, $translated_items)
    );
}


/*
 * -------------------------------------------------------------------------
 * HTML attribute text (alt, title, aria-label, placeholder)
 * -------------------------------------------------------------------------
 *
 * The HTML translator keeps every tag byte-identical, so text inside a tag's
 * attributes (an image's alt text, a link title) stays in the source
 * language. These helpers collect that text for the same provider batch and
 * write it back into the translated markup.
 */

/**
 * Return the HTML attributes whose values are readable text.
 *
 * @return string[]
 */
function fluentor_get_translatable_html_attribute_names()
{
    /**
     * Filters which HTML attributes in translated content are translated.
     *
     * @param string[] $names Lower-case attribute names.
     */
    $names = (array) apply_filters('fluentor_translatable_html_attributes', ['alt', 'title', 'aria-label', 'placeholder']);
    return array_values(array_unique(array_filter(array_map('strtolower', array_map('strval', $names)))));
}

/**
 * Walk every readable-text attribute in the HTML tags of a document.
 *
 * Script and style contents and comments (including block comments) are
 * skipped. The callback receives the running occurrence number, the decoded
 * value and the match, and returns the replacement attribute or null to keep
 * it.
 *
 * @param string   $html     HTML.
 * @param callable $callback function(int $occurrence, string $value, array $match): ?string.
 * @return string HTML with replacements applied.
 */
function fluentor_walk_html_text_attributes($html, callable $callback)
{
    $names = fluentor_get_translatable_html_attribute_names();
    if ($names === [] || stripos((string) $html, '=') === false) {
        return (string) $html;
    }
    $attribute_pattern = '/(\s)(' . implode('|', array_map(static function ($name) {
        return preg_quote($name, '/');
    }, $names)) . ')(\s*=\s*)(?:"([^"]*)"|\'([^\']*)\')/i';

    $occurrence = 0;
    $output = '';
    foreach (fluentor_split_html_segments((string) $html) as $segment) {
        if (!preg_match('/^<[a-z][^>]*>$/is', (string) $segment)) {
            $output .= $segment;
            continue;
        }
        $output .= preg_replace_callback($attribute_pattern, static function ($match) use (&$occurrence, $callback) {
            $raw = isset($match[5]) && $match[5] !== '' ? $match[5] : $match[4];
            $value = html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $replacement = $callback($occurrence++, $value, $match);
            return is_string($replacement) ? $match[1] . $match[2] . $match[3] . '"' . esc_attr($replacement) . '"' : $match[0];
        }, (string) $segment);
    }

    return $output;
}

/**
 * Collect readable attribute text from HTML, keyed by occurrence number.
 *
 * @param string $html HTML or block markup.
 * @return array<int,string>
 */
function fluentor_collect_html_attribute_items($html)
{
    $items = [];
    fluentor_walk_html_text_attributes((string) $html, static function ($occurrence, $value) use (&$items) {
        if (fluentor_is_translatable_block_attribute_value($value)) {
            $items[$occurrence] = $value;
        }
        return null;
    });
    return $items;
}

/**
 * Write translated attribute text back into (translated) HTML.
 *
 * Tags survive translation unchanged, so occurrence N in the translated HTML
 * is occurrence N in the source; each value is checked against the source
 * before it is replaced.
 *
 * @param string $html         Translated HTML.
 * @param array  $items        Items from fluentor_collect_html_attribute_items().
 * @param array  $translations Translated values keyed by occurrence.
 * @return string
 */
function fluentor_apply_html_attribute_translations($html, array $items, array $translations)
{
    if (empty($items) || empty($translations)) {
        return (string) $html;
    }
    return fluentor_walk_html_text_attributes((string) $html, static function ($occurrence, $value) use ($items, $translations) {
        if (isset($items[$occurrence], $translations[$occurrence]) && $items[$occurrence] === $value && is_string($translations[$occurrence]) && trim($translations[$occurrence]) !== '') {
            return $translations[$occurrence];
        }
        return null;
    });
}

/**
 * Build provider items for a field's HTML attribute text.
 *
 * @param string $field_id Field ID (e.g. post_content).
 * @param array  $items    Items from fluentor_collect_html_attribute_items().
 * @return array<int,array{id:string,value:string}>
 */
function fluentor_build_html_attribute_translation_items($field_id, array $items)
{
    $provider_items = [];
    foreach ($items as $occurrence => $value) {
        $provider_items[] = [
            'id' => $field_id . '#html_attr#' . (int) $occurrence,
            'value' => $value,
        ];
    }
    return $provider_items;
}

/**
 * Pick a field's HTML attribute translations out of a provider response map.
 *
 * @param string $field_id         Field ID.
 * @param array  $items            Items from fluentor_collect_html_attribute_items().
 * @param array  $translated_items Provider results keyed by item ID.
 * @return array<int,string>
 */
function fluentor_extract_html_attribute_translations($field_id, array $items, array $translated_items)
{
    $translations = [];
    foreach (array_keys($items) as $occurrence) {
        $item_id = $field_id . '#html_attr#' . (int) $occurrence;
        if (isset($translated_items[$item_id]) && is_string($translated_items[$item_id])) {
            $translations[$occurrence] = $translated_items[$item_id];
        }
    }
    return $translations;
}
