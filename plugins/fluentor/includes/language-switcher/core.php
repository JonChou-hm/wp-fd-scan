<?php

/**
 * Language switcher shortcode and Elementor widget integration.
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}
/**
 * Language Switcher — Core: post resolution, switcher data, rendering, shortcode
 *
 * @package Fluentor
 */


/**
 * Return whether browser diagnostics are enabled for the language switcher.
 *
 * @return bool
 */
function fluentor_is_language_switcher_browser_debug_enabled()
{
    $settings = fluentor_get_multilingual_settings();
    return !empty($settings['language_switcher_browser_debug']);
}

/**
 * Resolve one localized request path to a content post for the switcher.
 *
 * @param string $request_path Request path.
 * @param string $request_language Request language.
 * @return array{post_id:int,post_type:string,resolved_by:string}
 */
function fluentor_resolve_language_switcher_post_from_request_path($request_path, $request_language)
{
    $request_path = (string) $request_path;
    $request_language = sanitize_key((string) $request_language);
    $stripped_path = function_exists('fluentor_strip_language_prefix_from_path')
        ? fluentor_strip_language_prefix_from_path($request_path)
        : trim($request_path, '/');

    if ($stripped_path === '') {
        return [
            'post_id' => 0,
            'post_type' => '',
            'resolved_by' => '',
        ];
    }

    $page = get_page_by_path($stripped_path, OBJECT, 'page');
    if ($page instanceof WP_Post) {
        $resolved_post_id = (int) $page->ID;
        if ($request_language !== '' && fluentor_get_post_language($page->ID) !== $request_language) {
            $translated_post_id = fluentor_get_translated_post_id($page->ID, $request_language);
            if ($translated_post_id > 0) {
                $resolved_post_id = (int) $translated_post_id;
            }
        }

        return [
            'post_id' => $resolved_post_id,
            'post_type' => 'page',
            'resolved_by' => 'request_path_page',
        ];
    }

    $leaf_slug = basename($stripped_path);
    foreach (fluentor_get_multilingual_query_var_post_types() as $query_var_post_type) {
        $post_type = $query_var_post_type['post_type'];
        $post_type_object = $query_var_post_type['object'];
        $matched_post = null;

        if (!empty($post_type_object->hierarchical)) {
            $matched_post = get_page_by_path($stripped_path, OBJECT, $post_type);
        } elseif ($leaf_slug !== '' && $leaf_slug !== '.') {
            $matched_posts = get_posts([
                'post_type' => $post_type,
                'name' => sanitize_title($leaf_slug),
                'post_status' => ['publish', 'draft', 'private', 'pending', 'future'],
                'posts_per_page' => 1,
                'orderby' => 'ID',
                'order' => 'ASC',
                'suppress_filters' => true, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- Required to bypass language filters for cross-language slug resolution.
                'no_found_rows' => true,
            ]);
            $matched_post = !empty($matched_posts[0]) ? $matched_posts[0] : null;
        }

        if (!$matched_post instanceof WP_Post) {
            continue;
        }

        $resolved_post_id = (int) $matched_post->ID;
        if ($request_language !== '' && fluentor_get_post_language($matched_post->ID) !== $request_language) {
            $translated_post_id = fluentor_get_translated_post_id($matched_post->ID, $request_language);
            if ($translated_post_id > 0) {
                $resolved_post_id = (int) $translated_post_id;
            }
        }

        return [
            'post_id' => $resolved_post_id,
            'post_type' => (string) $post_type,
            'resolved_by' => 'request_path_post_type',
        ];
    }

    return [
        'post_id' => 0,
        'post_type' => '',
        'resolved_by' => '',
    ];
}

/**
 * Resolve the reference post used when building switcher URLs.
 *
 * @return array{post_id:int,post_type:string,resolved_by:string}
 */
function fluentor_get_language_switcher_reference_post()
{
    $preview_post_id = function_exists('fluentor_get_preview_target_post_id') ? (int) fluentor_get_preview_target_post_id() : 0;
    if ($preview_post_id > 0) {
        $preview_post = get_post($preview_post_id);
        if ($preview_post instanceof WP_Post) {
            return [
                'post_id' => (int) $preview_post->ID,
                'post_type' => (string) $preview_post->post_type,
                'resolved_by' => 'preview_target',
            ];
        }
    }

    $request_path = function_exists('fluentor_get_request_path') ? fluentor_get_request_path() : '';
    $request_language = function_exists('fluentor_get_current_language') ? fluentor_get_current_language() : '';
    $request_path_post = fluentor_resolve_language_switcher_post_from_request_path($request_path, $request_language);
    if ($request_path_post['post_id'] > 0) {
        return $request_path_post;
    }

    $queried_object = get_queried_object();
    if ($queried_object instanceof WP_Post && $queried_object->post_type !== 'elementor_library') {
        return [
            'post_id' => (int) $queried_object->ID,
            'post_type' => (string) $queried_object->post_type,
            'resolved_by' => 'queried_object',
        ];
    }

    return [
        'post_id' => 0,
        'post_type' => '',
        'resolved_by' => '',
    ];
}

/**
 * Build language switcher items and optional debug data.
 *
 * @return array{items:array,debug:array}
 */
function fluentor_get_language_switcher_data()
{
    $items = [];
    $current_language = fluentor_get_current_language();
    $languages = fluentor_get_languages();
    $current_url = fluentor_get_current_request_url();
    $reference_post = fluentor_get_language_switcher_reference_post();
    $source_post_id = $reference_post['post_id'];

    $debug = [
        'request_url' => $current_url,
        'current_language' => $current_language,
        'current_path' => function_exists('fluentor_get_request_path') ? fluentor_get_request_path() : '',
        'is_singular' => is_singular(),
        'source_post_id' => (int) $reference_post['post_id'],
        'source_post_type' => (string) $reference_post['post_type'],
        'source_resolved_by' => (string) $reference_post['resolved_by'],
        'items' => [],
    ];

    foreach ($languages as $language) {
        $url = '';
        $translated_post_id = $source_post_id ? fluentor_get_translated_post_id($source_post_id, $language['code']) : 0;
        $resolved_post_id = 0;
        $url_source = 'fallback_localized_current_url';

        if ($translated_post_id) {
            $url = fluentor_get_public_post_url($translated_post_id, $language['code']);
            $resolved_post_id = (int) $translated_post_id;
            $url_source = 'translated_sibling';
        } elseif ($source_post_id && fluentor_get_post_language($source_post_id) === $language['code']) {
            $url = fluentor_get_public_post_url($source_post_id, $language['code']);
            $resolved_post_id = (int) $source_post_id;
            $url_source = 'current_source_post';
        }

        if ($url === '') {
            $url = fluentor_localize_url($current_url, $language['code'], is_front_page());
        }

        $item = [
            'code' => $language['code'],
            'name' => $language['name'],
            'locale' => $language['locale'],
            'flag' => $language['flag'],
            'flag_image' => isset($language['flag_image']) ? (string) $language['flag_image'] : '',
            'flag_emoji' => fluentor_get_flag_emoji($language['flag']),
            'url' => $url,
            'is_current' => $language['code'] === $current_language,
            'translated_post_id' => (int) $translated_post_id,
            'resolved_post_id' => (int) $resolved_post_id,
            'url_source' => $url_source,
        ];

        $items[] = $item;
        $debug['items'][] = [
            'code' => $item['code'],
            'is_current' => $item['is_current'],
            'url' => $item['url'],
            'translated_post_id' => $item['translated_post_id'],
            'resolved_post_id' => $item['resolved_post_id'],
            'url_source' => $item['url_source'],
        ];
    }

    return [
        'items' => $items,
        'debug' => $debug,
    ];
}

/**
 * Build language switcher items.
 *
 * @return array
 */
function fluentor_get_language_switcher_items()
{
    $switcher_data = fluentor_get_language_switcher_data();
    return $switcher_data['items'];
}

/**
 * Normalize the requested flag source.
 *
 * @param array $atts Switcher attributes.
 * @return string
 */
function fluentor_get_language_switcher_flag_source(array $atts)
{
    $flag_source = isset($atts['flag_source']) ? (string) $atts['flag_source'] : 'custom';

    if (!in_array($flag_source, ['custom', 'default'], true)) {
        $flag_source = 'custom';
    }

    return $flag_source;
}

/**
 * Build the flag markup for a single language item.
 *
 * @param array  $item        Switcher item.
 * @param bool   $show_flags  Whether flags should be shown.
 * @param string $flag_source Requested flag source.
 * @return string
 */
function fluentor_get_language_switcher_flag_markup(array $item, $show_flags, $flag_source)
{
    if (!$show_flags) {
        return '';
    }

    $flag_image = isset($item['flag_image']) ? (string) $item['flag_image'] : '';
    $flag_emoji = isset($item['flag_emoji']) ? (string) $item['flag_emoji'] : '';

    if ($flag_source === 'custom' && $flag_image !== '') {
        return '<span class="fluentor-language-switcher-flag" aria-hidden="true"><img src="' . esc_url($flag_image) . '" alt="" loading="lazy"></span>';
    }

    if ($flag_emoji !== '') {
        return '<span class="fluentor-language-switcher-flag" aria-hidden="true">' . esc_html($flag_emoji) . '</span>';
    }

    return '';
}

/**
 * Build the text markup for a single language item.
 *
 * @param array $item       Switcher item.
 * @param bool  $show_names Whether full names should be shown.
 * @return string
 */
function fluentor_get_language_switcher_text_markup(array $item, $show_names)
{
    if ($show_names) {
        return '<span class="fluentor-language-switcher-name">' . esc_html($item['name']) . '</span>';
    }

    return '<span class="screen-reader-text">' . esc_html($item['name']) . '</span><span class="fluentor-language-switcher-code">' . esc_html(strtoupper($item['code'])) . '</span>';
}

/**
 * Build the inner markup for a single language item.
 *
 * @param array  $item        Switcher item.
 * @param bool   $show_flags  Whether flags should be shown.
 * @param bool   $show_names  Whether full names should be shown.
 * @param string $flag_source Requested flag source.
 * @return string
 */
function fluentor_get_language_switcher_item_inner_markup(array $item, $show_flags, $show_names, $flag_source)
{
    return fluentor_get_language_switcher_flag_markup($item, $show_flags, $flag_source)
        . fluentor_get_language_switcher_text_markup($item, $show_names);
}

/**
 * Return the current language item, or the first item as a fallback.
 *
 * @param array $items Switcher items.
 * @return array
 */
function fluentor_get_language_switcher_current_item(array $items)
{
    foreach ($items as $item) {
        if (!empty($item['is_current'])) {
            return $item;
        }
    }

    return isset($items[0]) && is_array($items[0]) ? $items[0] : [];
}

/**
 * Render the language switcher HTML.
 *
 * @param array $atts Shortcode/widget attributes.
 * @return string
 */
function fluentor_render_language_switcher($atts = [])
{
    $atts = shortcode_atts([
        'show_flags' => '1',
        'show_names' => '1',
        'hide_current' => '0',
        'layout_mode' => 'inline',
        'layout_direction' => '',
        'flag_source' => 'custom',
        'class' => '',
    ], $atts, 'fluentor_language_switcher');

    // Mark that a switcher rendered this request so frontend assets get
    // lazily enqueued from the wp_footer callback in widget.php.
    static $marked = false;
    if (!$marked) {
        $GLOBALS['fluentor_language_switcher_rendered'] = true;
        $marked = true;
    }

    $switcher_data = fluentor_get_language_switcher_data();
    $items = $switcher_data['items'];
    if (empty($items)) {
        return '';
    }

    $show_flags = !empty($atts['show_flags']);
    $show_names = !empty($atts['show_names']);
    $hide_current = !empty($atts['hide_current']);
    $flag_source = fluentor_get_language_switcher_flag_source($atts);
    $layout_mode = !empty($atts['layout_direction']) ? (string) $atts['layout_direction'] : (isset($atts['layout_mode']) ? (string) $atts['layout_mode'] : '');
    if ($layout_mode === 'row') {
        $layout_mode = 'inline';
    } elseif ($layout_mode === 'column') {
        $layout_mode = 'stacked';
    } elseif ($layout_mode === 'hide') {
        $layout_mode = 'dropdown';
    }
    if (!in_array($layout_mode, ['inline', 'stacked', 'dropdown'], true)) {
        $layout_mode = 'inline';
    }

    $extra_classes = [];
    if (!empty($atts['class'])) {
        foreach (preg_split('/\s+/', (string) $atts['class']) as $extra_class) {
            $extra_class = sanitize_html_class($extra_class);
            if ($extra_class !== '') {
                $extra_classes[] = $extra_class;
            }
        }
    }

    $classes = trim('fluentor-language-switcher is-layout-' . $layout_mode . ' ' . implode(' ', $extra_classes));
    $current_item = fluentor_get_language_switcher_current_item($items);
    $debug_attributes = '';
    if (fluentor_is_language_switcher_browser_debug_enabled()) {
        static $instance_id = 0;
        $instance_id++;

        $debug_payload = [
            'instance_id' => $instance_id,
            'layout_mode' => $layout_mode,
            'show_flags' => $show_flags,
            'show_names' => $show_names,
            'hide_current' => $hide_current,
            'request_url' => $switcher_data['debug']['request_url'],
            'current_language' => $switcher_data['debug']['current_language'],
            'current_path' => $switcher_data['debug']['current_path'],
            'is_singular' => $switcher_data['debug']['is_singular'],
            'source_post_id' => $switcher_data['debug']['source_post_id'],
            'source_post_type' => $switcher_data['debug']['source_post_type'],
            'source_resolved_by' => $switcher_data['debug']['source_resolved_by'],
            'items' => $switcher_data['debug']['items'],
        ];

        if (function_exists('fluentor_add_debug_log')) {
            fluentor_add_debug_log('Language switcher render diagnostics.', 'DEBUG', $debug_payload);
        }

        $debug_attributes = ' data-fluentor-language-switcher-instance="' . esc_attr((string) $instance_id) . '"'
            . ' data-fluentor-language-switcher-debug="' . esc_attr(wp_json_encode($debug_payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . '"';
    }

    $output = '<nav class="' . esc_attr($classes) . '" aria-label="' . esc_attr__('Language switcher', 'fluentor') . '"' . $debug_attributes . '>';

    if ($layout_mode === 'dropdown') {
        $output .= '<div class="fluentor-language-switcher-dropdown-wrap">';
        $output .= '<details class="fluentor-language-switcher-menu">';
        $output .= '<summary class="fluentor-language-switcher-dropdown-toggle">';
        $output .= '<span class="fluentor-language-switcher-dropdown-current">';
        $output .= wp_kses_post(fluentor_get_language_switcher_item_inner_markup($current_item, $show_flags, $show_names, $flag_source));
        $output .= '</span>';
        $output .= '<span class="fluentor-language-switcher-dropdown-caret" aria-hidden="true"></span>';
        $output .= '</summary>';
        $output .= '<ul class="fluentor-language-switcher-dropdown-list">';

        foreach ($items as $item) {
            if ($hide_current && $item['is_current']) {
                continue;
            }

            $output .= '<li class="fluentor-language-switcher-dropdown-item' . ($item['is_current'] ? ' is-current' : '') . '">';
            $output .= '<a href="' . esc_url($item['url']) . '"' . ($item['is_current'] ? ' aria-current="true"' : '') . ' hreflang="' . esc_attr($item['code']) . '" lang="' . esc_attr($item['locale']) . '">';
            $output .= wp_kses_post(fluentor_get_language_switcher_item_inner_markup($item, $show_flags, $show_names, $flag_source));
            $output .= '</a>';
            $output .= '</li>';
        }

        $output .= '</ul>';
        $output .= '</details>';
        $output .= '</div>';
    } else {
        $output .= '<ul class="fluentor-language-switcher-list">';

        foreach ($items as $item) {
            if ($hide_current && $item['is_current']) {
                continue;
            }

            $output .= '<li class="fluentor-language-switcher-item' . ($item['is_current'] ? ' is-current' : '') . '">';
            $output .= '<a href="' . esc_url($item['url']) . '"' . ($item['is_current'] ? ' aria-current="true"' : '') . ' hreflang="' . esc_attr($item['code']) . '" lang="' . esc_attr($item['locale']) . '">';
            $output .= wp_kses_post(fluentor_get_language_switcher_item_inner_markup($item, $show_flags, $show_names, $flag_source));
            $output .= '</a>';
            $output .= '</li>';
        }

        $output .= '</ul>';
    }

    $output .= '</nav>';

    return $output;
}

/**
 * Shortcode handler.
 *
 * @param array $atts Attributes.
 * @return string
 */
function fluentor_language_switcher_shortcode($atts)
{
    return fluentor_render_language_switcher($atts);
}
add_shortcode('fluentor_language_switcher', 'fluentor_language_switcher_shortcode');
