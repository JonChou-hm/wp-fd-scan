<?php

/**
 * Navigation menu localization
 *
 * Swaps every menu item's object to its translated sibling for the current
 * language so menu links point at the translated page/term/archive instead of
 * dropping the visitor back into the source language. Runs on
 * wp_get_nav_menu_items (before the current-item class computation), so both
 * the rendered URL and the active-menu highlighting follow the language.
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Swap nav menu items to their translated siblings for the current language.
 *
 * @param array $items Menu items.
 * @return array
 */
function fluentor_localize_nav_menu_items($items)
{
    if (!is_array($items) || empty($items)) {
        return $items;
    }

    if (function_exists('fluentor_is_native_multilingual_runtime_enabled') && !fluentor_is_native_multilingual_runtime_enabled()) {
        return $items;
    }

    if (is_admin()) {
        return $items;
    }

    $current_language = function_exists('fluentor_get_current_language') ? fluentor_get_current_language() : '';
    $default_language = function_exists('fluentor_get_default_language') ? fluentor_get_default_language() : '';
    if ($current_language === '' || $current_language === $default_language || $current_language === null) {
        return $items;
    }

    $swapped = 0;
    foreach ($items as $item) {
        if (!is_object($item) || empty($item->type) || empty($item->object)) {
            continue;
        }

        if ($item->type === 'post_type') {
            $source_id = (int) $item->object_id;
            if ($source_id <= 0 || !function_exists('fluentor_get_translated_post_id')) {
                continue;
            }

            $sibling = fluentor_get_translated_post_id($source_id, $current_language);
            // Menu links must point at published content.
            if ($sibling && get_post_status($sibling) === 'publish' && function_exists('fluentor_get_public_post_url')) {
                $item->object_id = $sibling;
                $item->url = fluentor_get_public_post_url($sibling, $current_language);
                $swapped++;
            }
        } elseif ($item->type === 'taxonomy') {
            $source_id = (int) $item->object_id;
            if ($source_id <= 0 || !function_exists('fluentor_get_translated_term_id')) {
                continue;
            }

            $sibling = fluentor_get_translated_term_id($source_id, $current_language, $item->object);
            if ($sibling) {
                $term_link = get_term_link($sibling, $item->object);
                if (!is_wp_error($term_link)) {
                    $item->object_id = $sibling;
                    $item->url = (string) $term_link;
                    $swapped++;
                }
            }
        } elseif ($item->type === 'post_type_archive') {
            $archive_link = get_post_type_archive_link($item->object);
            if ($archive_link && function_exists('fluentor_localize_url')) {
                $item->url = fluentor_localize_url($archive_link, $current_language, false);
                $swapped++;
            }
        }
    }

    if ($swapped > 0 && function_exists('fluentor_add_debug_log')) {
        fluentor_add_debug_log('Localized navigation menu items for the current language.', 'DEBUG', [
            'current_language' => $current_language,
            'swapped_count' => $swapped,
            'total_items' => count($items),
        ]);
    }

    return $items;
}
add_filter('wp_get_nav_menu_items', 'fluentor_localize_nav_menu_items', 20, 1);
