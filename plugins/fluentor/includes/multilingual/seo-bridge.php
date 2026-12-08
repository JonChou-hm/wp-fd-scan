<?php

/**
 * SEO plugin bridge — translated titles, meta descriptions, and focus keywords
 *
 * Translates per-post SEO fields (Yoast SEO, Rank Math, All in One SEO) into the
 * target language while protecting the plugin's template variables (%title%,
 * %%sep%%, #site_title#, ...) so they stay byte-identical. Without this bridge
 * the generic meta translator either skips these fields entirely (Yoast and
 * AIOSEO store them under underscore-prefixed keys) or mangles Rank Math's
 * template variables.
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Return the SEO meta key map: meta key => human-readable field label.
 *
 * @return array
 */
function fluentor_get_seo_meta_field_map()
{
    return [
        '_yoast_wpseo_title' => 'Yoast SEO Title',
        '_yoast_wpseo_metadesc' => 'Yoast SEO Meta Description',
        '_yoast_wpseo_focuskw' => 'Yoast Focus Keyphrase',
        '_yoast_wpseo_opengraph-title' => 'Yoast Open Graph Title',
        '_yoast_wpseo_opengraph-description' => 'Yoast Open Graph Description',
        '_yoast_wpseo_twitter-title' => 'Yoast Twitter Title',
        '_yoast_wpseo_twitter-description' => 'Yoast Twitter Description',
        'rank_math_title' => 'Rank Math SEO Title',
        'rank_math_description' => 'Rank Math Meta Description',
        'rank_math_focus_keyword' => 'Rank Math Focus Keyword',
        'rank_math_facebook_title' => 'Rank Math Facebook Title',
        'rank_math_facebook_description' => 'Rank Math Facebook Description',
        'rank_math_twitter_title' => 'Rank Math Twitter Title',
        'rank_math_twitter_description' => 'Rank Math Twitter Description',
        '_aioseo_title' => 'AIOSEO SEO Title',
        '_aioseo_description' => 'AIOSEO Meta Description',
        '_aioseo_og_title' => 'AIOSEO Open Graph Title',
        '_aioseo_og_description' => 'AIOSEO Open Graph Description',
        '_aioseo_twitter_title' => 'AIOSEO Twitter Title',
        '_aioseo_twitter_description' => 'AIOSEO Twitter Description',
    ];
}


/**
 * Protect SEO template variables so the translator leaves them byte-identical.
 *
 * Yoast/Rank Math use %title%/%sep%/%sitename%/%%...%%, AIOSEO uses #title#/
 * #site_title#. Each variable becomes a {{FLUENTOR_SEO_VAR_N}} token, which the
 * generic text tokenizer already protects via its {...} placeholder rule.
 *
 * @param string $text Text.
 * @param array  $variables Map of token => original variable (by reference).
 * @return string
 */
function fluentor_protect_seo_template_variables($text, array &$variables)
{
    return preg_replace_callback('/(%%[^%]+%%|%[^%]+%|#[^#\s]+#)/', static function ($matches) use (&$variables) {
        $token = '{{FLUENTOR_SEO_VAR_' . count($variables) . '}}';
        $variables[$token] = $matches[0];
        return $token;
    }, (string) $text);
}


/**
 * Translate one short text value, preserving SEO template variables.
 *
 * Shared by the SEO, WooCommerce, and form bridges.
 *
 * @param string $value Value.
 * @param string $source_language Source language.
 * @param string $target_language Target language.
 * @param array  $context Context.
 * @return string
 */
function fluentor_translate_single_value($value, $source_language, $target_language, array $context = [])
{
    $value = (string) $value;
    if (trim($value) === '' || !function_exists('fluentor_translate_text_items')) {
        return $value;
    }

    $variables = [];
    $prepared = fluentor_protect_seo_template_variables($value, $variables);
    if (trim($prepared) === '') {
        return $value;
    }

    $translated = fluentor_translate_text_items([['id' => 'item', 'value' => $prepared]], $source_language, $target_language, $context);
    $result = isset($translated['item']) && is_string($translated['item']) ? $translated['item'] : $prepared;
    if (!empty($variables)) {
        $result = strtr($result, $variables);
    }

    return $result;
}


/**
 * Translate the SEO meta fields of one post into a target language.
 *
 * @param int    $post_id Post ID.
 * @param string $source_language Source language.
 * @param string $target_language Target language (empty for signature-only).
 * @return array
 */
function fluentor_translate_seo_meta_fields($post_id, $source_language, $target_language)
{
    $post_id = (int) $post_id;
    if ($post_id <= 0) {
        return [
            'translated_meta' => [],
            'diffs' => [],
            'signature_payload' => [],
        ];
    }

    $translated_meta = [];
    $diffs = [];
    $signature_payload = [];

    foreach (fluentor_get_seo_meta_field_map() as $meta_key => $label) {
        $raw = get_post_meta($post_id, $meta_key, true);
        if (!is_string($raw) || trim($raw) === '') {
            continue;
        }

        $signature_payload[$meta_key] = $raw;

        if ($source_language === '' || $target_language === '') {
            continue;
        }

        $translated = fluentor_translate_single_value($raw, $source_language, $target_language, [
            'scope' => 'seo_meta',
            'field' => $meta_key,
        ]);
        if ($translated === $raw) {
            continue;
        }

        $translated_meta[$meta_key] = [$translated];
        $diffs[] = [
            'path' => 'seo > ' . $label,
            'before' => $raw,
            'after' => $translated,
        ];
    }

    return [
        'translated_meta' => $translated_meta,
        'diffs' => $diffs,
        'signature_payload' => $signature_payload,
    ];
}
