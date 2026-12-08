<?php

/**
 * Multilingual — Block theme entities per language
 *
 * The block-theme counterpart of Elementor Theme Builder swapping (swap.php).
 * Each language can have its own:
 *
 *  - Navigation menu (wp_navigation) and synced pattern (wp_block): a sibling
 *    post in the source's translation group. The Navigation block's / Pattern
 *    block's `ref` attribute is swapped to the current language's sibling.
 *  - Template part (wp_template_part) and template (wp_template): a variant
 *    post of the same type, for the active theme, whose slug carries the
 *    language suffix "{slug}__{lang}" (for example header__bg). Variants are
 *    ordinary Site Editor entities, so translations stay visually editable.
 *    Template Part blocks are pointed at the variant; for templates the
 *    variant slug is inserted ahead of each candidate in the template
 *    hierarchy, so the most specific match still wins at every level.
 *
 * The default language always renders the originals untouched.
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

define('FLUENTOR_BLOCK_VARIANT_SOURCE_META', '_fluentor_block_variant_source');

/**
 * Return the language-variant slug for a template or template part.
 *
 * @param string $slug          Source slug, e.g. header.
 * @param string $language_code Language code, e.g. bg.
 * @return string
 */
function fluentor_get_block_template_variant_slug($slug, $language_code)
{
    return (string) $slug . '__' . sanitize_key((string) $language_code);
}

/**
 * If a slug is a language variant, return [source slug, language code].
 *
 * @param string $slug Slug.
 * @return array{0:string,1:string}|null
 */
function fluentor_parse_block_template_variant_slug($slug)
{
    if (!preg_match('/^(.+)__([a-z0-9-]+)$/', (string) $slug, $matches)) {
        return null;
    }
    if (!fluentor_language_exists($matches[2])) {
        return null;
    }
    return [$matches[1], $matches[2]];
}

/**
 * Return published variant slugs of the active theme, per post type.
 *
 * One query per request; the lookups below only check membership.
 *
 * @param string $post_type wp_template|wp_template_part.
 * @return array<string,true>
 */
function fluentor_get_block_template_variant_slugs($post_type)
{
    static $cache = [];
    $theme = get_stylesheet();
    $key = $post_type . '|' . $theme;
    if (isset($cache[$key])) {
        return $cache[$key];
    }

    $query = new WP_Query([
        'post_type' => $post_type,
        'post_status' => 'publish',
        'posts_per_page' => -1,
        'fields' => 'ids',
        'no_found_rows' => true,
        'update_post_term_cache' => false,
        // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Variants are identified by Fluentor's source meta within the active theme's terms; a bounded lookup run once per request.
        'meta_key' => FLUENTOR_BLOCK_VARIANT_SOURCE_META,
        'tax_query' => [[
            'taxonomy' => 'wp_theme',
            'field' => 'name',
            'terms' => $theme,
        ]],
        // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_tax_query
    ]);

    $slugs = [];
    foreach ((array) $query->posts as $post_id) {
        $slugs[(string) get_post_field('post_name', $post_id)] = true;
    }

    $cache[$key] = $slugs;
    return $slugs;
}

/**
 * Whether front-end entity swapping applies to this request, returning the
 * language to swap to ('' when it does not).
 *
 * @return string
 */
function fluentor_get_block_entity_swap_language()
{
    if (!function_exists('fluentor_should_localize_rendered_blocks') || !fluentor_should_localize_rendered_blocks()) {
        return '';
    }
    $language_code = fluentor_get_current_language();
    return $language_code !== fluentor_get_default_language() ? $language_code : '';
}

/**
 * render_block_data: point Navigation, Pattern and Template Part blocks at
 * the current language's entity.
 *
 * @param array $parsed_block Parsed block.
 * @return array
 */
function fluentor_swap_block_entities_to_current_language($parsed_block)
{
    if (!is_array($parsed_block) || empty($parsed_block['blockName'])) {
        return $parsed_block;
    }
    $name = $parsed_block['blockName'];
    if (!in_array($name, ['core/navigation', 'core/block', 'core/template-part'], true)) {
        return $parsed_block;
    }
    if (!function_exists('fluentor_should_localize_rendered_blocks') || !fluentor_should_localize_rendered_blocks()) {
        return $parsed_block;
    }
    $attrs = isset($parsed_block['attrs']) && is_array($parsed_block['attrs']) ? $parsed_block['attrs'] : [];

    // A ref-less menu is pinned in every language (the default language too,
    // so a newer translated copy never becomes the default menu).
    if ($name === 'core/navigation' && empty($attrs['ref'])) {
        $attrs = fluentor_pin_fallback_navigation_ref($attrs);
        $parsed_block['attrs'] = $attrs;
    }

    $language_code = fluentor_get_block_entity_swap_language();
    if ($language_code === '') {
        return $parsed_block;
    }

    if ($name === 'core/template-part') {
        $slug = isset($attrs['slug']) ? (string) $attrs['slug'] : '';
        $theme = isset($attrs['theme']) ? (string) $attrs['theme'] : get_stylesheet();
        if ($slug === '' || $theme !== get_stylesheet() || fluentor_parse_block_template_variant_slug($slug)) {
            return $parsed_block;
        }
        $variant = fluentor_get_block_template_variant_slug($slug, $language_code);
        $variants = fluentor_get_block_template_variant_slugs('wp_template_part');
        if (isset($variants[$variant])) {
            $parsed_block['attrs']['slug'] = $variant;
            fluentor_add_debug_log('Serving translated template part.', 'DEBUG', ['slug' => $slug, 'variant' => $variant, 'language' => $language_code]);
        }
        return $parsed_block;
    }

    // core/navigation and core/block reference a post by ID.
    $ref = isset($attrs['ref']) ? (int) $attrs['ref'] : 0;
    if ($ref <= 0) {
        return $parsed_block;
    }
    $sibling = (int) fluentor_get_translated_post_id($ref, $language_code);
    if ($sibling > 0 && $sibling !== $ref && get_post_status($sibling) === 'publish') {
        $parsed_block['attrs']['ref'] = $sibling;
        fluentor_add_debug_log('Serving translated block entity.', 'DEBUG', ['block' => $name, 'ref' => $ref, 'translated_ref' => $sibling, 'language' => $language_code]);
    }

    return $parsed_block;
}
add_filter('render_block_data', 'fluentor_swap_block_entities_to_current_language', 5, 1);

/**
 * Resolve a ref-less Navigation block (the Twenty Twenty-Five default) to the
 * right menu for the current language.
 *
 * Without a ref WordPress renders its fallback: the most recently published
 * wp_navigation post. A translated copy is usually the newest, so the fallback
 * would leak it into every language. The fallback is resolved the same way
 * WordPress does it, mapped back to its source-language menu, and pinned as
 * the block's ref — the ref swap then picks the current language's copy.
 *
 * @param array $attrs Navigation block attributes.
 * @return array
 */
function fluentor_pin_fallback_navigation_ref(array $attrs)
{
    if (!empty($attrs['ref']) || !class_exists('WP_Navigation_Fallback') || !method_exists('WP_Navigation_Fallback', 'get_fallback')) {
        return $attrs;
    }
    $fallback = WP_Navigation_Fallback::get_fallback();
    if (!$fallback instanceof WP_Post) {
        return $attrs;
    }

    $default_language = fluentor_get_default_language();
    $source_id = (int) $fallback->ID;
    $fallback_language = (string) get_post_meta($source_id, FLUENTOR_POST_LANGUAGE_META, true);
    if ($fallback_language !== '' && $fallback_language !== $default_language) {
        $source_id = (int) fluentor_get_translated_post_id($source_id, $default_language);
    }
    if ($source_id > 0 && get_post_status($source_id) === 'publish') {
        $attrs['ref'] = $source_id;
    }

    return $attrs;
}

/**
 * Insert language-variant templates ahead of each candidate in the template
 * hierarchy, so /bg/ requests resolve "single__bg" before "single" while the
 * most specific source template still beats a generic variant.
 *
 * @param string[] $templates Candidate template files (e.g. single-post.php).
 * @return string[]
 */
function fluentor_add_language_variants_to_template_hierarchy($templates)
{
    if (!is_array($templates) || empty($templates) || !function_exists('wp_is_block_theme') || !wp_is_block_theme()) {
        return $templates;
    }
    $language_code = fluentor_get_block_entity_swap_language();
    if ($language_code === '') {
        return $templates;
    }
    $variants = fluentor_get_block_template_variant_slugs('wp_template');
    if (empty($variants)) {
        return $templates;
    }

    $result = [];
    foreach ($templates as $template) {
        $template = (string) $template;
        $slug = preg_replace('/\.(php|html)$/', '', $template);
        $variant = fluentor_get_block_template_variant_slug($slug, $language_code);
        if ($slug !== '' && isset($variants[$variant]) && !fluentor_parse_block_template_variant_slug($slug)) {
            $result[] = $variant . (substr($template, -4) === '.php' ? '.php' : '');
        }
        $result[] = $template;
    }

    return $result;
}

/**
 * Template types whose hierarchy filters receive language variants.
 *
 * @return string[]
 */
function fluentor_get_block_template_hierarchy_types()
{
    return ['index', '404', 'archive', 'author', 'category', 'tag', 'taxonomy', 'date', 'embed', 'home', 'frontpage', 'privacypolicy', 'page', 'paged', 'search', 'single', 'singular', 'attachment'];
}
foreach (fluentor_get_block_template_hierarchy_types() as $fluentor_template_type) {
    // Late priority: WooCommerce and themes add their own candidates first.
    add_filter($fluentor_template_type . '_template_hierarchy', 'fluentor_add_language_variants_to_template_hierarchy', 999);
}
unset($fluentor_template_type);

/**
 * Keep language variants out of the post editor's template picker: they are
 * selected automatically per language, never assigned to a post by hand.
 * The Site Editor's own lists (no post_type in the query) still show them.
 *
 * @param WP_Block_Template[] $templates Templates.
 * @param array               $query     Query.
 * @param string              $type      wp_template|wp_template_part.
 * @return WP_Block_Template[]
 */
function fluentor_hide_language_variants_from_template_picker($templates, $query, $type)
{
    if ($type !== 'wp_template' || empty($query['post_type']) || !is_array($templates)) {
        return $templates;
    }
    return array_values(array_filter($templates, static function ($template) {
        return !($template instanceof WP_Block_Template) || !fluentor_parse_block_template_variant_slug($template->slug);
    }));
}
add_filter('get_block_templates', 'fluentor_hide_language_variants_from_template_picker', 10, 3);

/**
 * Mark translations outdated when their source block entity is saved.
 *
 * Translations are never updated automatically (the same rule as posts): the
 * Site Templates screen flags them so they can be re-translated on demand.
 *
 * @param int     $post_id Post ID.
 * @param WP_Post $post    Post.
 * @return void
 */
function fluentor_mark_block_entity_translations_outdated($post_id, $post)
{
    if (!$post instanceof WP_Post || wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) {
        return;
    }
    if (!in_array($post->post_type, fluentor_get_translatable_block_entity_types(), true)) {
        return;
    }
    // Saving a translation itself never marks anything.
    if (get_post_meta($post_id, FLUENTOR_BLOCK_VARIANT_SOURCE_META, true) !== '') {
        return;
    }
    $language = (string) get_post_meta($post_id, FLUENTOR_POST_LANGUAGE_META, true);
    if ($language !== '' && $language !== fluentor_get_default_language()) {
        return;
    }

    foreach (fluentor_get_block_entity_translation_ids($post) as $translation_id) {
        update_post_meta($translation_id, FLUENTOR_TRANSLATION_OUTDATED_META, 1);
    }
}
add_action('save_post', 'fluentor_mark_block_entity_translations_outdated', 20, 2);

/**
 * Post types handled as translatable block entities.
 *
 * @return string[]
 */
function fluentor_get_translatable_block_entity_types()
{
    return ['wp_template', 'wp_template_part', 'wp_navigation', 'wp_block'];
}

/**
 * Return the translation post IDs (per language) of a source block entity.
 *
 * Templates and parts: variant posts "{slug}__{lang}" of the same theme.
 * Navigation menus and synced patterns: the translation group siblings.
 *
 * @param WP_Post $post Source post.
 * @return array<string,int> Language code => post ID.
 */
function fluentor_get_block_entity_translation_ids($post)
{
    $ids = [];
    if (in_array($post->post_type, ['wp_template', 'wp_template_part'], true)) {
        $terms = wp_get_post_terms($post->ID, 'wp_theme', ['fields' => 'names']);
        $theme = !is_wp_error($terms) && !empty($terms) ? (string) $terms[0] : get_stylesheet();
        foreach (fluentor_get_languages() as $language) {
            if ($language['code'] === fluentor_get_default_language()) {
                continue;
            }
            $variant = fluentor_find_block_template_variant_post($post->post_type, $theme, $post->post_name, $language['code']);
            if ($variant) {
                $ids[$language['code']] = (int) $variant->ID;
            }
        }
        return $ids;
    }

    foreach (fluentor_get_post_translations($post->ID, true) as $language_code => $translation_id) {
        if ((int) $translation_id !== (int) $post->ID) {
            $ids[$language_code] = (int) $translation_id;
        }
    }
    return $ids;
}

/**
 * Find the variant post of a template / template part for a language.
 *
 * @param string $post_type     wp_template|wp_template_part.
 * @param string $theme         Theme stylesheet.
 * @param string $slug          Source slug.
 * @param string $language_code Language.
 * @return WP_Post|null
 */
function fluentor_find_block_template_variant_post($post_type, $theme, $slug, $language_code)
{
    $posts = get_posts([
        'post_type' => $post_type,
        'post_status' => ['publish', 'draft', 'auto-draft'],
        'name' => fluentor_get_block_template_variant_slug($slug, $language_code),
        'posts_per_page' => 1,
        'no_found_rows' => true,
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Template posts are scoped to a theme by the wp_theme taxonomy; that is how WordPress itself looks them up.
        'tax_query' => [[
            'taxonomy' => 'wp_theme',
            'field' => 'name',
            'terms' => $theme,
        ]],
    ]);
    return !empty($posts) ? $posts[0] : null;
}
