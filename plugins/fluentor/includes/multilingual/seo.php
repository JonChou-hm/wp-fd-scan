<?php

/**
 * Multilingual — Hreflang, canonical, locale meta tags, and redirects
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Return singular translation alternate URLs keyed by hreflang.
 *
 * @param int $post_id Post ID.
 * @return array
 */
function fluentor_get_post_hreflang_urls($post_id)
{
    $post = get_post($post_id);
    if (!$post instanceof WP_Post) {
        return [];
    }

    $translations = fluentor_get_post_translations($post_id);
    if (count($translations) < 2) {
        return [];
    }

    $urls = [];
    foreach ($translations as $language_code => $translation_post_id) {
        $translation_post_id = (int) $translation_post_id;
        if (!$translation_post_id) {
            continue;
        }

        $translation_post = get_post($translation_post_id);
        if (
            !$translation_post instanceof WP_Post ||
            (
                $translation_post->post_status !== 'publish' &&
                $translation_post->ID !== (int) $post_id
            )
        ) {
            continue;
        }

        $url = fluentor_get_public_post_url($translation_post_id, $language_code);
        if (!$url) {
            continue;
        }

        $urls[fluentor_get_language_hreflang_code($language_code)] = $url;
    }

    return fluentor_add_x_default_hreflang_url($urls);
}


/**
 * Return the hreflang value for a language (its locale, en-US style).
 *
 * @param string $language_code Language code.
 * @return string
 */
function fluentor_get_language_hreflang_code($language_code)
{
    $language = fluentor_get_language($language_code);
    return $language && !empty($language['locale']) ? str_replace('_', '-', $language['locale']) : (string) $language_code;
}


/**
 * Add the configured x-default URL to a set of hreflang URLs.
 *
 * @param array $urls URLs keyed by hreflang.
 * @return array
 */
function fluentor_add_x_default_hreflang_url(array $urls)
{
    if (empty($urls)) {
        return $urls;
    }

    $settings = fluentor_get_multilingual_settings();
    $x_default_url = isset($settings['hreflang_x_default_url']) ? trim((string) $settings['hreflang_x_default_url']) : '';
    if ($x_default_url !== '') {
        if (strpos($x_default_url, '/') === 0) {
            $x_default_url = home_url($x_default_url);
        }

        $x_default_url = esc_url_raw($x_default_url);
        if ($x_default_url !== '') {
            $urls['x-default'] = $x_default_url;
        }
    }

    return $urls;
}


/**
 * Return alternate URLs keyed by hreflang for the current list page: the
 * home page when it lists posts, the blog page, post type archives (the
 * WooCommerce shop), category/tag/product category archives, and date and
 * author archives.
 *
 * Translated terms point at their translated siblings. Everything else lists
 * each language's own content at the same path, so every language gets the
 * current path under its own prefix (pagination included).
 *
 * @return array
 */
function fluentor_get_archive_hreflang_urls()
{
    if (is_singular() || is_404() || is_search() || is_feed() || count(fluentor_get_language_codes()) < 2) {
        return [];
    }

    $queried = get_queried_object();
    if ($queried instanceof WP_Post && is_home()) {
        return fluentor_get_post_hreflang_urls($queried->ID);
    }

    $urls = [];
    if ($queried instanceof WP_Term && in_array($queried->taxonomy, fluentor_get_multilingual_taxonomies(), true)) {
        $translations = fluentor_get_term_translations($queried->term_id, $queried->taxonomy);
        if (count($translations) < 2) {
            return [];
        }
        $paged = max(1, (int) get_query_var('paged'));
        foreach ($translations as $language_code => $term_id) {
            $link = get_term_link((int) $term_id, $queried->taxonomy);
            if (is_wp_error($link) || !fluentor_language_exists($language_code)) {
                continue;
            }
            if ($paged > 1) {
                global $wp_rewrite;
                $link = $wp_rewrite instanceof WP_Rewrite && $wp_rewrite->using_permalinks()
                    ? user_trailingslashit(trailingslashit($link) . $wp_rewrite->pagination_base . '/' . $paged, 'paged')
                    : add_query_arg('paged', $paged, $link);
            }
            $urls[fluentor_get_language_hreflang_code($language_code)] = $link;
        }
        return fluentor_add_x_default_hreflang_url($urls);
    }

    $request_path = fluentor_get_request_path();
    $home_path = trailingslashit((string) wp_parse_url(home_url('/'), PHP_URL_PATH));
    if ($home_path !== '/' && strpos(trailingslashit($request_path), $home_path) === 0) {
        $request_path = '/' . substr($request_path, strlen($home_path));
    }
    $path = fluentor_strip_language_prefix_from_path($request_path);
    $base = $path === '' ? home_url('/') : home_url(user_trailingslashit('/' . $path));

    foreach (fluentor_get_language_codes() as $language_code) {
        $urls[fluentor_get_language_hreflang_code($language_code)] = fluentor_localize_url($base, $language_code, $path === '');
    }

    return fluentor_add_x_default_hreflang_url($urls);
}


/**
 * Output hreflang alternate tags for translated content and list pages.
 *
 * @return void
 */
function fluentor_render_hreflang_tags()
{
    if (function_exists('fluentor_is_native_multilingual_runtime_enabled') && !fluentor_is_native_multilingual_runtime_enabled()) {
        return;
    }

    if (is_admin()) {
        return;
    }

    $runtime_context = fluentor_get_elementor_template_runtime_context();
    if (!empty($runtime_context['is_runtime'])) {
        fluentor_log_elementor_template_runtime_event('bypass_hreflang_output', $runtime_context);
        return;
    }

    if (is_singular()) {
        $post_id = get_queried_object_id();
        $urls = $post_id ? fluentor_get_post_hreflang_urls($post_id) : [];
    } else {
        $urls = fluentor_get_archive_hreflang_urls();
    }

    foreach ($urls as $hreflang => $url) {
        echo '<link rel="alternate" hreflang="' . esc_attr($hreflang) . '" href="' . esc_url($url) . '" />' . "\n";
    }
}
add_action('wp_head', 'fluentor_render_hreflang_tags', 5);



/**
 * Filter the canonical URL for translated singular content.
 *
 * @param string|false $canonical_url Canonical URL.
 * @param WP_Post      $post Post object.
 * @return string|false
 */
function fluentor_filter_canonical_url($canonical_url, $post = null)
{
    if (function_exists('fluentor_is_native_multilingual_runtime_enabled') && !fluentor_is_native_multilingual_runtime_enabled()) {
        return $canonical_url;
    }

    if (is_admin()) {
        return $canonical_url;
    }

    $runtime_context = fluentor_get_elementor_template_runtime_context();
    if (!empty($runtime_context['is_runtime'])) {
        fluentor_log_elementor_template_runtime_event('bypass_canonical_url_localization', $runtime_context, [
            'incoming_canonical' => is_string($canonical_url) ? $canonical_url : '',
        ]);
        return $canonical_url;
    }

    if ($post instanceof WP_Post) {
        $localized = fluentor_get_public_post_url($post);
        return $localized ? $localized : $canonical_url;
    }

    if (is_singular()) {
        $post_id = get_queried_object_id();
        if ($post_id) {
            $localized = fluentor_get_public_post_url($post_id);
            return $localized ? $localized : $canonical_url;
        }
    }

    return $canonical_url;
}
add_filter('get_canonical_url', 'fluentor_filter_canonical_url', 10, 2);



/**
 * Filter SEO plugin canonical output to the localized singular URL.
 *
 * @param string $canonical Canonical URL.
 * @return string
 */
function fluentor_filter_plugin_canonical_url($canonical)
{
    $localized = fluentor_filter_canonical_url($canonical, is_singular() ? get_post(get_queried_object_id()) : null);
    return is_string($localized) ? $localized : $canonical;
}
add_filter('wpseo_canonical', 'fluentor_filter_plugin_canonical_url');

add_filter('rank_math/frontend/canonical', 'fluentor_filter_plugin_canonical_url');

add_filter('aioseo_canonical', 'fluentor_filter_plugin_canonical_url');


/**
 * Build xhtml:link hreflang markup for one post, for XML sitemaps.
 *
 * @param int $post_id Post ID.
 * @return string
 */
function fluentor_build_hreflang_sitemap_links($post_id)
{
    $post_id = (int) $post_id;
    if ($post_id <= 0) {
        return '';
    }

    $urls = fluentor_get_post_hreflang_urls($post_id);
    if (empty($urls)) {
        return '';
    }

    $out = '';
    foreach ($urls as $hreflang => $href) {
        $out .= "\t\t\t" . '<xhtml:link rel="alternate" hreflang="' . esc_attr($hreflang) . '" href="' . esc_url($href) . '" />' . "\n";
    }

    return $out;
}


/**
 * Resolve a sitemap <loc> URL to a post ID (best effort).
 *
 * @param string $loc Entry location.
 * @return int
 */
function fluentor_resolve_sitemap_loc_post_id($loc)
{
    $loc = (string) $loc;
    if ($loc === '') {
        return 0;
    }

    $post_id = url_to_postid($loc);
    if ($post_id) {
        return (int) $post_id;
    }

    // Front-page entries resolve to the static page used as the front page.
    $front_page_id = (int) get_option('page_on_front');
    if ($front_page_id && untrailingslashit($loc) === untrailingslashit(home_url('/'))) {
        return $front_page_id;
    }

    return 0;
}


/**
 * Append hreflang xhtml:link entries to one XML sitemap URL entry.
 *
 * @param string $url Entry XML.
 * @param int    $post_id Post ID.
 * @return string
 */
function fluentor_append_hreflang_to_sitemap_entry($url, $post_id)
{
    if (!is_string($url) || $post_id <= 0 || strpos($url, '</url>') === false) {
        return $url;
    }
    if (function_exists('fluentor_is_native_multilingual_runtime_enabled') && !fluentor_is_native_multilingual_runtime_enabled()) {
        return $url;
    }

    $links = fluentor_build_hreflang_sitemap_links($post_id);
    if ($links === '') {
        return $url;
    }

    return str_replace('</url>', "\n" . $links . "\t\t" . '</url>', $url);
}


/**
 * Append hreflang to Yoast SEO sitemap entries.
 *
 * @param string       $url Entry XML.
 * @param string       $type Entry type.
 * @param WP_Post|null $object Object.
 * @return string
 */
function fluentor_add_hreflang_to_yoast_sitemap_entry($url, $type = '', $object = null)
{
    $post_id = $object instanceof WP_Post ? (int) $object->ID : 0;
    if (!$post_id && is_string($url)) {
        $post_id = fluentor_resolve_sitemap_loc_post_id(preg_match('#<loc>\s*(https?://[^<]+)</loc>#i', $url, $matches) ? $matches[1] : '');
    }

    return fluentor_append_hreflang_to_sitemap_entry($url, $post_id);
}
if (defined('WPSEO_VERSION')) {
    add_filter('wpseo_sitemap_url', 'fluentor_add_hreflang_to_yoast_sitemap_entry', 20, 3);
}


/**
 * Append hreflang to Rank Math sitemap entries.
 *
 * @param string       $url Entry XML.
 * @param string       $type Entry type.
 * @param WP_Post|null $object Object.
 * @return string
 */
function fluentor_add_hreflang_to_rankmath_sitemap_entry($url, $type = '', $object = null)
{
    $post_id = $object instanceof WP_Post ? (int) $object->ID : 0;
    if (!$post_id && is_string($url)) {
        $post_id = fluentor_resolve_sitemap_loc_post_id(preg_match('#<loc>\s*(https?://[^<]+)</loc>#i', $url, $matches) ? $matches[1] : '');
    }

    return fluentor_append_hreflang_to_sitemap_entry($url, $post_id);
}
if (function_exists('rank_math')) {
    add_filter('rank_math/sitemap/url', 'fluentor_add_hreflang_to_rankmath_sitemap_entry', 20, 3);
}


/**
 * Append hreflang to All in One SEO sitemap entries.
 *
 * @param array $entries Sitemap entries (arrays).
 * @return array
 */
function fluentor_add_hreflang_to_aioseo_sitemap_entries($entries)
{
    if (!is_array($entries) || empty($entries)) {
        return $entries;
    }
    if (function_exists('fluentor_is_native_multilingual_runtime_enabled') && !fluentor_is_native_multilingual_runtime_enabled()) {
        return $entries;
    }

    foreach ($entries as &$entry) {
        if (!is_array($entry) || empty($entry['loc'])) {
            continue;
        }

        $post_id = fluentor_resolve_sitemap_loc_post_id((string) $entry['loc']);
        if (!$post_id) {
            continue;
        }

        $urls = fluentor_get_post_hreflang_urls($post_id);
        if (empty($urls)) {
            continue;
        }

        $links = [];
        foreach ($urls as $hreflang => $href) {
            $links[] = ['rel' => 'alternate', 'hreflang' => $hreflang, 'href' => $href];
        }
        $entry['xhtml:link'] = $links;
    }
    unset($entry);

    return $entries;
}
if (defined('AIOSEO_VERSION')) {
    add_filter('aioseo_sitemap_entries', 'fluentor_add_hreflang_to_aioseo_sitemap_entries', 20, 1);
}


/**
 * Hreflang ownership note.
 *
 * Yoast SEO, Rank Math, and All in One SEO only output hreflang tags when they
 * detect WPML or Polylang (they read the translation relationships from those
 * plugins); the feature is not gated behind their paid plans. Fluentor is its
 * own multilingual engine, so in a pure Fluentor setup the SEO plugin emits no
 * hreflang regardless of free/paid, and Fluentor's own output below is the
 * single authoritative source. No suppression is therefore needed.
 */



/**
 * Keep preview links free of any language prefix.
 *
 * WordPress builds preview URLs as plain query strings (?p=NNN&preview=true)
 * for unpublished/scheduled posts. Prefixing them with a language directory
 * (e.g. /en/?p=NNN&preview=true) makes those previews resolve to a 404 —
 * the language-prefixed route only matches pretty permalinks. Previewing must
 * therefore always use the raw, unlocalized URL; the previewed post's stored
 * language still drives language-aware rendering on the front end.
 *
 * @param string  $preview_link Preview URL.
 * @param WP_Post $post Previewed post object.
 * @return string
 */
function fluentor_filter_preview_post_link($preview_link, $post)
{
    if (!$post instanceof WP_Post || $preview_link === '') {
        return $preview_link;
    }

    if (function_exists('fluentor_add_debug_log')) {
        fluentor_add_debug_log('Kept preview URL unlocalized.', 'DEBUG', [
            'post_id' => (int) $post->ID,
            'post_status' => (string) $post->post_status,
            'preview_link' => (string) $preview_link,
        ]);
    }

    return $preview_link;
}
add_filter('preview_post_link', 'fluentor_filter_preview_post_link', 10, 2);



/**
 * Keep preview requests on their unlocalized URL.
 *
 * Preview requests are intentionally left unlocalized (see
 * fluentor_filter_preview_post_link): unpublished posts preview through a plain
 * ?p=NNN&preview=true query, and prefixing that with a language directory
 * resolves to a 404. The previewed post's own language drives rendering (see
 * fluentor_get_preview_post_language()), so this hook only stays out of the way.
 *
 * @return void
 */
function fluentor_maybe_redirect_localized_preview_request()
{
    if (function_exists('fluentor_is_native_multilingual_runtime_enabled') && !fluentor_is_native_multilingual_runtime_enabled()) {
        return;
    }

    if (is_admin() || headers_sent() || wp_doing_ajax()) {
        return;
    }

    // Preview requests stay at their raw URL: do not redirect into a
    // language-prefixed path, which breaks unpublished-post previews.
    if (fluentor_get_preview_target_post_id() > 0) {
        return;
    }

    $runtime_context = fluentor_get_elementor_template_runtime_context();
    if (!empty($runtime_context['is_runtime'])) {
        fluentor_log_elementor_template_runtime_event('bypass_localized_preview_redirect', $runtime_context);
        return;
    }

    // Everything past this point used to redirect a preview request into the
    // localized URL structure. That branch was unreachable: a request without a
    // preview target had already returned above, and every request with one
    // returns in the preview guard. Preview URLs must stay unlocalized
    // (?p=NNN&preview=true under a language directory resolves to a 404) and the
    // previewed post's own language already drives rendering, so no redirect
    // belongs here.
}
add_action('template_redirect', 'fluentor_maybe_redirect_localized_preview_request', -1);



/**
 * Filter HTML language attributes to reflect the active multilingual locale.
 *
 * @param string $output Language attributes HTML.
 * @param string $doctype Document type.
 * @return string
 */
function fluentor_filter_language_attributes($output, $doctype)
{
    if (function_exists('fluentor_is_native_multilingual_runtime_enabled') && !fluentor_is_native_multilingual_runtime_enabled()) {
        return $output;
    }

    $runtime_context = fluentor_get_elementor_template_runtime_context();
    if (!empty($runtime_context['is_runtime'])) {
        fluentor_log_elementor_template_runtime_event('bypass_language_attributes_filter', $runtime_context);
        return $output;
    }

    $language_code = fluentor_get_current_language();

    if (is_singular()) {
        $post_id = get_queried_object_id();
        if ($post_id) {
            $language_code = fluentor_get_post_language($post_id);
        }
    } elseif (is_category() || is_tag() || is_tax()) {
        $term = get_queried_object();
        if ($term instanceof WP_Term) {
            $language_code = fluentor_get_term_language($term->term_id);
        }
    }

    $language = fluentor_get_language($language_code);
    if (!$language) {
        return $output;
    }

    $lang_value = !empty($language['locale']) ? str_replace('_', '-', $language['locale']) : $language['code'];
    $dir_value = !empty($language['is_rtl']) ? 'rtl' : 'ltr';

    if (strpos($output, 'lang=') !== false) {
        $output = preg_replace('/lang=("|\')[^"\']*("|\')/', 'lang="' . esc_attr($lang_value) . '"', $output, 1);
    } else {
        $output = trim($output . ' lang="' . esc_attr($lang_value) . '"');
    }

    if (strpos($output, 'dir=') !== false) {
        $output = preg_replace('/dir=("|\')[^"\']*("|\')/', 'dir="' . esc_attr($dir_value) . '"', $output, 1);
    } else {
        $output = trim($output . ' dir="' . esc_attr($dir_value) . '"');
    }

    return $output;
}
add_filter('language_attributes', 'fluentor_filter_language_attributes', 20, 2);



/**
 * Output locale metadata for translated singular content.
 *
 * @return void
 */
function fluentor_render_locale_meta_tags()
{
    if (function_exists('fluentor_is_native_multilingual_runtime_enabled') && !fluentor_is_native_multilingual_runtime_enabled()) {
        return;
    }

    if (is_admin() || !is_singular()) {
        return;
    }

    $runtime_context = fluentor_get_elementor_template_runtime_context();
    if (!empty($runtime_context['is_runtime'])) {
        fluentor_log_elementor_template_runtime_event('bypass_locale_meta_output', $runtime_context);
        return;
    }

    $post_id = get_queried_object_id();
    if (!$post_id) {
        return;
    }

    $current_language = fluentor_get_language(fluentor_get_post_language($post_id));
    if (!$current_language) {
        return;
    }

    $current_locale = !empty($current_language['locale']) ? $current_language['locale'] : $current_language['code'];
    echo '<meta property="og:locale" content="' . esc_attr($current_locale) . '" />' . "\n";

    $translations = fluentor_get_post_translations($post_id);
    foreach ($translations as $language_code => $translation_post_id) {
        $translation_post_id = (int) $translation_post_id;
        if (!$translation_post_id || $translation_post_id === (int) $post_id) {
            continue;
        }

        $translation_post = get_post($translation_post_id);
        if (!$translation_post instanceof WP_Post || $translation_post->post_status !== 'publish') {
            continue;
        }

        $language = fluentor_get_language($language_code);
        if (!$language || empty($language['locale'])) {
            continue;
        }

        echo '<meta property="og:locale:alternate" content="' . esc_attr($language['locale']) . '" />' . "\n";
    }
}
add_action('wp_head', 'fluentor_render_locale_meta_tags', 6);



/**
 * Duplicate uploaded media across languages when enabled.
 *
 * @param int $attachment_id Attachment ID.
 * @return void
 */
function fluentor_maybe_duplicate_media($attachment_id)
{
    static $processing = [];
    static $duplicating = false;

    // Re-entrancy lock: wp_insert_attachment() below fires add_attachment for
    // each newly created duplicate, which would otherwise re-enter this hook
    // with a fresh attachment ID and cascade indefinitely (one new attachment
    // per iteration until PHP exhausts memory or the request times out).
    if ($duplicating) {
        return;
    }

    if (isset($processing[$attachment_id])) {
        return;
    }

    $settings = fluentor_get_multilingual_settings();
    if (empty($settings['enable_media_translations']) || empty($settings['duplicate_media_on_upload'])) {
        return;
    }

    $attachment = get_post($attachment_id);
    if (!$attachment instanceof WP_Post || $attachment->post_type !== 'attachment') {
        return;
    }

    $processing[$attachment_id] = true;
    $duplicating = true;
    $source_language = fluentor_get_post_language($attachment_id);
    $translations = [$source_language => $attachment_id];
    $group = fluentor_ensure_translation_group($attachment_id, 'post');

    foreach (fluentor_get_language_codes() as $language_code) {
        if ($language_code === $source_language) {
            continue;
        }

        $existing_id = fluentor_get_translated_post_id($attachment_id, $language_code);
        if ($existing_id) {
            $translations[$language_code] = $existing_id;
            continue;
        }

        $new_id = wp_insert_attachment([
            'post_title' => $attachment->post_title,
            'post_excerpt' => $attachment->post_excerpt,
            'post_content' => $attachment->post_content,
            'post_status' => 'inherit',
            'post_mime_type' => $attachment->post_mime_type,
            'guid' => $attachment->guid,
        ], get_attached_file($attachment_id), $attachment->post_parent);

        if (!is_wp_error($new_id) && $new_id) {
            $metadata = wp_get_attachment_metadata($attachment_id);
            if ($metadata) {
                wp_update_attachment_metadata($new_id, $metadata);
            }

            update_post_meta($new_id, FLUENTOR_POST_TRANSLATION_GROUP_META, $group);
            fluentor_set_post_language($new_id, $language_code);
            $translations[$language_code] = $new_id;
        }
    }

    if (count($translations) > 1) {
        fluentor_link_post_translations($translations);
    }

    $duplicating = false;
    unset($processing[$attachment_id]);
}
add_action('add_attachment', 'fluentor_maybe_duplicate_media');
