<?php

/**
 * Multilingual — Block theme rendering (Navigation links, Page List)
 *
 * The block-theme counterpart of nav-menu.php. Block themes such as Twenty
 * Twenty-Five render menus with the Navigation block, whose links are block
 * attributes (core/navigation-link: kind, id, url) rather than nav menu items,
 * and fall back to the Page List block, which lists every published page. Both
 * are localized at render time through render_block_data / pre_render_block:
 *
 *  - Navigation links to posts/pages/terms are swapped to the current
 *    language's sibling; site-internal custom links get the language prefix.
 *  - Page List shows each page once, in the current language, falling back to
 *    the default-language page when no translation exists (the same fallback
 *    the classic menu localizer uses).
 *
 * Swapping whole block-based entities per language (navigation menus,
 * synced patterns, template parts) is part of Fluentor Pro.
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Whether front-end block localization should run for this request.
 *
 * @return bool
 */
function fluentor_should_localize_rendered_blocks()
{
    if (is_admin() || wp_doing_ajax()) {
        return false;
    }
    // Block editor previews and REST renders (e.g. the Site Editor's server
    // side render of a Navigation block) show the content as authored.
    if (defined('REST_REQUEST') && REST_REQUEST) {
        return false;
    }
    if (function_exists('fluentor_is_native_multilingual_runtime_enabled') && !fluentor_is_native_multilingual_runtime_enabled()) {
        return false;
    }

    return function_exists('fluentor_get_current_language') && fluentor_language_exists(fluentor_get_current_language());
}

/**
 * Localize a site-internal URL for a language. Relative URLs ("/shop/") are
 * resolved against home_url() first; external URLs, anchors and mailto/tel
 * links are returned unchanged.
 *
 * @param string $url           URL.
 * @param string $language_code Target language.
 * @return string
 */
function fluentor_localize_block_link_url($url, $language_code)
{
    $url = (string) $url;
    if ($url === '' || $url[0] === '#' || preg_match('#^(mailto|tel|sms|javascript):#i', $url)) {
        return $url;
    }

    $absolute = $url;
    if (strpos($url, '//') !== 0 && $url[0] === '/') {
        $absolute = home_url($url);
    }

    $home_host = fluentor_normalize_host((string) wp_parse_url(home_url('/'), PHP_URL_HOST));
    $url_host = fluentor_normalize_host((string) wp_parse_url($absolute, PHP_URL_HOST));
    if ($url_host === '' || $home_host === '' || $url_host !== $home_host) {
        return $url;
    }
    // Already carries a language: leave the author's choice alone.
    if (fluentor_get_language_from_url($absolute) !== '') {
        return $url;
    }

    $path = (string) wp_parse_url($absolute, PHP_URL_PATH);
    $is_home = $path === '' || $path === '/' || untrailingslashit($absolute) === untrailingslashit(home_url('/'));

    return fluentor_localize_url($absolute, $language_code, $is_home);
}

/**
 * Swap a Navigation link/submenu block to the current language's sibling.
 *
 * @param array  $attrs         Block attributes.
 * @param string $language_code Current language.
 * @return array
 */
function fluentor_localize_navigation_link_attributes(array $attrs, $language_code)
{
    $kind = isset($attrs['kind']) ? (string) $attrs['kind'] : '';
    $type = isset($attrs['type']) ? (string) $attrs['type'] : '';
    $id = isset($attrs['id']) ? (int) $attrs['id'] : 0;

    if ($kind === 'post-type' && $id > 0) {
        $sibling = fluentor_get_translated_post_id($id, $language_code);
        // Links must point at published content. Without a published sibling
        // keep the source link as-is (a language-prefixed URL to untranslated
        // content would only redirect back) — the classic menu fallback.
        if ($sibling && (int) $sibling !== $id && get_post_status($sibling) === 'publish') {
            $attrs['id'] = (int) $sibling;
            $attrs['url'] = fluentor_get_public_post_url($sibling, $language_code);
        }
        return $attrs;
    }

    if ($kind === 'taxonomy' && $id > 0) {
        $taxonomy = $type === 'tag' ? 'post_tag' : $type;
        $sibling = $taxonomy !== '' && taxonomy_exists($taxonomy) ? fluentor_get_translated_term_id($id, $language_code, $taxonomy) : 0;
        if ($sibling && (int) $sibling !== $id) {
            $term_link = get_term_link((int) $sibling, $taxonomy);
            if (!is_wp_error($term_link)) {
                $attrs['id'] = (int) $sibling;
                $attrs['url'] = (string) $term_link;
                return $attrs;
            }
        }
    }

    if (!empty($attrs['url'])) {
        $attrs['url'] = fluentor_localize_block_link_url($attrs['url'], $language_code);
    }

    return $attrs;
}

/**
 * render_block_data: localize Navigation link blocks before they render.
 *
 * @param array $parsed_block Parsed block.
 * @return array
 */
function fluentor_localize_navigation_blocks($parsed_block)
{
    if (!is_array($parsed_block) || empty($parsed_block['blockName'])) {
        return $parsed_block;
    }
    if (!in_array($parsed_block['blockName'], ['core/navigation-link', 'core/navigation-submenu', 'core/home-link'], true)) {
        return $parsed_block;
    }
    if (!fluentor_should_localize_rendered_blocks()) {
        return $parsed_block;
    }

    $language_code = fluentor_get_current_language();
    // The default language's links are already correct.
    if ($language_code === fluentor_get_default_language()) {
        return $parsed_block;
    }

    // core/home-link derives its URL from home_url(), which Fluentor already
    // localizes; nothing to swap.
    if ($parsed_block['blockName'] === 'core/home-link') {
        return $parsed_block;
    }

    $attrs = isset($parsed_block['attrs']) && is_array($parsed_block['attrs']) ? $parsed_block['attrs'] : [];
    $parsed_block['attrs'] = fluentor_localize_navigation_link_attributes($attrs, $language_code);

    return $parsed_block;
}
add_filter('render_block_data', 'fluentor_localize_navigation_blocks', 10, 1);

/**
 * Localize every link in a Navigation block's menu tree.
 *
 * The Navigation block builds its top-level items straight from the
 * wp_navigation post (or its fallback) and Submenu blocks render their own
 * children, so neither passes through render_block_data. WordPress exposes the
 * built list through block_core_navigation_render_inner_blocks instead; this
 * walks it recursively and updates each link block in place.
 *
 * @param WP_Block_List|mixed $inner_blocks Navigation inner blocks.
 * @return WP_Block_List|mixed
 */
function fluentor_localize_navigation_inner_blocks($inner_blocks)
{
    if (!$inner_blocks instanceof WP_Block_List || !fluentor_should_localize_rendered_blocks()) {
        return $inner_blocks;
    }
    $language_code = fluentor_get_current_language();
    if ($language_code === fluentor_get_default_language()) {
        return $inner_blocks;
    }

    fluentor_localize_navigation_block_list($inner_blocks, $language_code);

    return $inner_blocks;
}
add_filter('block_core_navigation_render_inner_blocks', 'fluentor_localize_navigation_inner_blocks', 10, 1);

/**
 * Recursively localize navigation link blocks in a block list.
 *
 * @param iterable $blocks        WP_Block_List or array of WP_Block.
 * @param string   $language_code Current language.
 * @return void
 */
function fluentor_localize_navigation_block_list($blocks, $language_code)
{
    foreach ($blocks as $block) {
        if (!$block instanceof WP_Block) {
            continue;
        }
        if (in_array($block->name, ['core/navigation-link', 'core/navigation-submenu'], true)) {
            $attrs = isset($block->parsed_block['attrs']) && is_array($block->parsed_block['attrs']) ? $block->parsed_block['attrs'] : [];
            $localized = fluentor_localize_navigation_link_attributes($attrs, $language_code);
            if ($localized !== $attrs) {
                $block->parsed_block['attrs'] = $localized;
                // WP_Block computes ->attributes once (lazily, with defaults) and
                // refresh_parsed_block_dependents() does not recompute them, so
                // the rendered attributes are updated directly.
                $block->attributes = array_merge(is_array($block->attributes) ? $block->attributes : [], $localized);
            }
        }
        if (!empty($block->inner_blocks)) {
            fluentor_localize_navigation_block_list($block->inner_blocks, $language_code);
        }
    }
}

/**
 * Blocks whose rendering lists pages through get_pages(): the Page List block,
 * and the Navigation block, whose built-in fallback (no menu created yet — the
 * Twenty Twenty-Five default) calls the Page List renderer directly without
 * running any block filters for it.
 *
 * @return string[]
 */
function fluentor_get_page_list_scope_blocks()
{
    return ['core/page-list', 'core/navigation'];
}

/**
 * Track whether a page-listing block is rendering, so get_pages() can be
 * scoped to the current language only inside it.
 *
 * Hooked on render_block_data rather than pre_render_block: the Navigation
 * block renders its inner blocks through WP_Block::render(), which applies
 * render_block_data and render_block but never pre_render_block.
 *
 * @param array $parsed_block Parsed block.
 * @return array
 */
function fluentor_begin_page_list_render($parsed_block)
{
    if (is_array($parsed_block) && isset($parsed_block['blockName']) && in_array($parsed_block['blockName'], fluentor_get_page_list_scope_blocks(), true)) {
        $GLOBALS['fluentor_page_list_render_depth'] = (int) ($GLOBALS['fluentor_page_list_render_depth'] ?? 0) + 1;
    }
    return $parsed_block;
}
add_filter('render_block_data', 'fluentor_begin_page_list_render', 10, 1);

/**
 * Close the render scope opened by fluentor_begin_page_list_render().
 *
 * @param string $content Rendered block.
 * @param array  $block   Parsed block.
 * @return string
 */
function fluentor_end_page_list_render($content, $block)
{
    if (is_array($block) && isset($block['blockName']) && in_array($block['blockName'], fluentor_get_page_list_scope_blocks(), true) && !empty($GLOBALS['fluentor_page_list_render_depth'])) {
        $GLOBALS['fluentor_page_list_render_depth']--;
    }
    return $content;
}
add_filter('render_block', 'fluentor_end_page_list_render', 10, 2);

/**
 * Reduce a list of pages to one entry per translation group, in the given
 * language: a page in that language wins; otherwise the default-language page
 * is kept as the fallback; pages of any other language are dropped.
 *
 * @param WP_Post[] $pages         Pages.
 * @param string    $language_code Language to show.
 * @return WP_Post[]
 */
function fluentor_filter_pages_for_language(array $pages, $language_code)
{
    $default_language = fluentor_get_default_language();
    $filtered = [];

    foreach ($pages as $page) {
        if (!$page instanceof WP_Post) {
            continue;
        }
        $page_language = fluentor_get_post_language($page->ID);
        $page_language = $page_language !== '' ? $page_language : $default_language;

        if ($page_language === $language_code) {
            $filtered[] = $page;
            continue;
        }
        if ($page_language !== $default_language) {
            continue;
        }
        // Default-language page: keep it only when the current language has no
        // published sibling of its own (that sibling is listed instead).
        $sibling = $language_code !== $default_language ? fluentor_get_translated_post_id($page->ID, $language_code) : 0;
        if (!$sibling || (int) $sibling === (int) $page->ID || get_post_status($sibling) !== 'publish') {
            $filtered[] = $page;
        }
    }

    return $filtered;
}

/**
 * get_pages filter: scope the Page List block to the current language.
 *
 * @param WP_Post[] $pages Pages.
 * @return WP_Post[]
 */
function fluentor_scope_page_list_pages($pages)
{
    if (empty($GLOBALS['fluentor_page_list_render_depth']) || !is_array($pages) || !fluentor_should_localize_rendered_blocks()) {
        return $pages;
    }
    if (!in_array('page', fluentor_get_multilingual_post_types(), true)) {
        return $pages;
    }

    return fluentor_filter_pages_for_language($pages, fluentor_get_current_language());
}
add_filter('get_pages', 'fluentor_scope_page_list_pages', 10, 1);

/**
 * Point the Site Title / Site Logo home link at the current language's home.
 *
 * Both blocks link to home_url(), which stays unprefixed so the rest of
 * WordPress keeps working; only the rendered link is localized.
 *
 * @param string $content Rendered block HTML.
 * @param array  $block   Parsed block.
 * @return string
 */
function fluentor_localize_site_home_link_blocks($content, $block)
{
    if (!is_string($content) || $content === '' || strpos($content, '<a') === false || !fluentor_should_localize_rendered_blocks()) {
        return $content;
    }
    $language_code = fluentor_get_current_language();
    if ($language_code === fluentor_get_default_language() || !class_exists('WP_HTML_Tag_Processor')) {
        return $content;
    }

    $home = untrailingslashit(home_url('/'));
    $localized_home = fluentor_localize_url(home_url('/'), $language_code, true);
    if (untrailingslashit($localized_home) === $home) {
        return $content;
    }

    $processor = new WP_HTML_Tag_Processor($content);
    $changed = false;
    while ($processor->next_tag('a')) {
        $href = $processor->get_attribute('href');
        if (is_string($href) && untrailingslashit($href) === $home) {
            $processor->set_attribute('href', $localized_home);
            $changed = true;
        }
    }

    return $changed ? $processor->get_updated_html() : $content;
}
add_filter('render_block_core/site-title', 'fluentor_localize_site_home_link_blocks', 10, 2);
add_filter('render_block_core/site-logo', 'fluentor_localize_site_home_link_blocks', 10, 2);
