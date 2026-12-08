<?php
/*
Plugin Name: Keyword Filter
Plugin URI: https://www.williamlong.info/archives/1156.html
Description: This plugin replaces keywords you choose with filter words.
Version: 1.1.0
Author: William Long
Author URI: https://www.williamlong.info
License: GPL2
Text Domain: keyword-filter
Requires at least: 4.6
Requires PHP: 7.4
*/

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Map of words to their replacements.
 * Can be overridden with the 'keyword_filter_map' filter.
 */
function keyword_filter_get_map()
{
    $default_map = array(
        '和谐'   => '水产',
        '天安门' => '××门',
        '学潮'   => '學潮',
        '屠杀'   => '屠殺',
    );

    /**
     * Filters the keyword replacement map.
     *
     * @param array $map Search => replacement pairs.
     */
    return apply_filters('keyword_filter_map', $default_map);
}

/**
 * Replace configured keywords in post content.
 *
 * Uses str_ireplace() on the key/value arrays so multibyte (Chinese)
 * strings are handled byte-safely, unlike strtr() which can corrupt UTF-8.
 */
function KeyWordsFilter($content)
{
    $map = keyword_filter_get_map();
    if (empty($map)) {
        return $content;
    }

    return str_ireplace(array_keys($map), array_values($map), $content);
}
add_filter('the_content', 'KeyWordsFilter', 10, 1);
