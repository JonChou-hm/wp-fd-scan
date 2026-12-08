<?php

/**
 * Translation file editor — frontend override loader
 *
 * Makes Fluentor override translation files actually apply to the site.
 *
 * WordPress only loads plugin/theme translations from its own locations
 * (wp-content/languages/… or each plugin's bundled languages folder), so a
 * Fluentor override saved under the plugin's uploads-based storage directory
 * never reached the textdomain system — the "I imported a translation and
 * nothing changed" bug seen on every install. This loader intercepts the
 * textdomain load: when a textdomain is being loaded for the current locale
 * and a Fluentor override .mo exists for that domain, the override is loaded
 * instead of WordPress's default file.
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

// This module probes the plugin-owned override directory with direct filesystem
// functions, mirroring the rest of the Translation Files module.
// phpcs:disable WordPress.WP.AlternativeFunctions

// Hooked at file scope (plugin include time), i.e. before plugins_loaded/init,
// so the filter is registered before any plugin loads its own textdomain.
add_filter('override_load_textdomain', 'fluentor_maybe_load_translation_override', 10, 4);

// JS/block strings are loaded by WordPress as script translations from
// wp-content/languages; when Fluentor has a copy in its own uploads-based "js"
// store (installed from the official pack or compiled from a translation), point
// WordPress at it unless the site's own file at the expected path is newer.
add_filter('load_script_translation_file', 'fluentor_maybe_serve_script_translation_file', 10, 3);

/**
 * Serve a Fluentor script-translation copy for plugin/theme JS strings.
 *
 * WordPress resolves the expected JSON path for a registered script's
 * translation (e.g. wp-content/languages/plugins/woocommerce-bg_BG-<md5>.json)
 * and calls this filter before checking readability, so returning our copy is
 * enough — the site's own file, when present, always wins.
 *
 * @param string|false $file   Resolved script-translation file path.
 * @param string       $handle Registered script handle.
 * @param string       $domain Text domain.
 * @return string|false
 */
function fluentor_maybe_serve_script_translation_file($file, $handle, $domain)
{
    if (!is_string($file) || $file === '' || !is_string($domain) || $domain === '') {
        return $file;
    }
    // Fast bail: nothing in the store at all.
    if (!defined('FLUENTOR_TRANSLATION_FILES_BASE_DIR')) {
        return $file;
    }
    $fluentor_store = fluentor_get_script_translation_store_dir();
    if (!is_dir($fluentor_store)) {
        return $file;
    }
    // Only take over files that belong to this text domain ({domain}-{locale}-*).
    $fluentor_base = basename($file);
    if ($fluentor_base === '' || strpos($fluentor_base, $domain . '-') !== 0) {
        return $file;
    }
    $fluentor_candidate = trailingslashit($fluentor_store) . $fluentor_base;
    if (!is_readable($fluentor_candidate)) {
        return $file;
    }
    // Fluentor's copy is compiled from the site's own catalog (usually the
    // language pack plus the site's additions), so it wins unless the site's
    // file is newer — e.g. a language pack update after the last compile.
    if (is_readable($file) && filemtime($file) > filemtime($fluentor_candidate)) {
        return $file;
    }
    return $fluentor_candidate;
}

/**
 * Whether the Fluentor override storage contains any compiled .mo files.
 *
 * Memoized per request. Lets the common "no overrides at all" case bail out
 * with a couple of glob() calls on the first textdomain load instead of running
 * project discovery on every domain.
 *
 * @return bool
 */
function fluentor_translation_storage_has_any_override_mo()
{
    static $found = null;
    if (null !== $found) {
        return $found;
    }

    $found = false;
    if (!defined('FLUENTOR_TRANSLATION_FILES_BASE_DIR')) {
        return $found;
    }

    foreach (['plugins', 'themes', 'wordpress'] as $fluentor_sub) {
        $fluentor_dir = trailingslashit(FLUENTOR_TRANSLATION_FILES_BASE_DIR) . $fluentor_sub;
        if (!is_dir($fluentor_dir)) {
            continue;
        }
        $fluentor_files = glob($fluentor_dir . '/*.mo');
        if (!empty($fluentor_files)) {
            $found = true;
            break;
        }
    }

    return $found;
}

/**
 * Resolve the locale a Fluentor override should be looked up for.
 *
 * Prefers the locale WordPress is actually loading (extracted from the $mofile it
 * passed, then the $locale filter argument) over get_locale(), so the override
 * matches the textdomain load in progress. get_locale() is only the last resort,
 * because it ignores the per-user admin locale that determine_locale() honors.
 *
 * @param string $locale Locale argument from the filter, when available.
 * @param string $mofile Default .mo path WordPress would load.
 * @return string
 */
function fluentor_resolve_translation_override_locale($locale = '', $mofile = '')
{
    $fluentor_candidates = [];

    if ($mofile !== '') {
        $fluentor_base = basename((string) $mofile);
        if (preg_match('/-([a-z]{2,3}(?:_[A-Za-z0-9]+)?)\.mo$/i', $fluentor_base, $fluentor_matches)) {
            $fluentor_candidates[] = $fluentor_matches[1];
        }
    }

    if ($locale !== '') {
        $fluentor_candidates[] = $locale;
    }

    if (function_exists('determine_locale')) {
        $fluentor_candidates[] = determine_locale();
    }

    if (function_exists('get_locale')) {
        $fluentor_candidates[] = get_locale();
    }

    foreach ($fluentor_candidates as $fluentor_candidate) {
        $fluentor_candidate = sanitize_text_field((string) $fluentor_candidate);
        if ($fluentor_candidate !== '') {
            return $fluentor_candidate;
        }
    }

    return '';
}


/**
 * Short-circuit WordPress textdomain loading with a Fluentor override when one
 * exists for the domain + current locale.
 *
 * @param bool|mixed  $override Current override flag from other filters.
 * @param string      $domain   Text domain being loaded.
 * @param string      $mofile   Default .mo path WordPress would load.
 * @param string|null $locale   Locale WordPress is loading, when provided (WP 6.2+).
 * @return bool|mixed
 */
function fluentor_maybe_load_translation_override($override, $domain, $mofile, $locale = null)
{
    // Recursion guard: the load_textdomain() call below re-fires this filter.
    static $loading = false;
    // Domains already satisfied by a Fluentor override this request.
    static $handled = [];

    if ($override || $loading || !is_string($domain) || $domain === '' || !is_string($mofile)) {
        return $override;
    }

    // Memoized per domain AND locale: after switch_to_locale() WordPress
    // reloads every domain in the new locale, and a domain-only memo would
    // short-circuit that reload, leaving the domain with no translations.
    $fluentor_memo_locale = fluentor_resolve_translation_override_locale((string) $locale, $mofile);
    $fluentor_memo_key = $domain . '|' . $fluentor_memo_locale;
    if (isset($handled[$fluentor_memo_key])) {
        // Already loaded our override for this domain + locale: keep
        // short-circuiting so the default file never overrides it later.
        return true;
    }

    if (!fluentor_translation_storage_has_any_override_mo()) {
        return $override;
    }

    $fluentor_locale = fluentor_resolve_translation_override_locale((string) $locale, $mofile);
    $fluentor_override_mo = fluentor_find_translation_override_mo($domain, $fluentor_locale, $mofile);
    if ($fluentor_override_mo === '') {
        return $override;
    }

    // WordPress 6.5+ prefers a sibling ".l10n.php" file over the ".mo" and does NOT
    // compare modification times: the PHP file wins whenever it exists and loads.
    // A PHP file compiled once from an older catalog would therefore silently
    // override the .mo Fluentor just saved. Fluentor's override store is authored
    // as .po/.mo (PHP and JSON are optional extra compiles), so force the MO format
    // for this nested load.
    $fluentor_force_mo_format = static function () {
        return 'mo';
    };
    add_filter('translation_file_format', $fluentor_force_mo_format, 999);

    $loading = true;
    $loaded = load_textdomain($domain, $fluentor_override_mo, $fluentor_locale !== '' ? $fluentor_locale : null);
    $loading = false;

    remove_filter('translation_file_format', $fluentor_force_mo_format, 999);

    if ($loaded) {
        $handled[$fluentor_memo_key] = true;
        return true;
    }

    return $override;
}

/**
 * Resolve the Fluentor override .mo for a text domain, or '' when none exists
 * for the requested locale.
 *
 * @param string $domain Text domain.
 * @param string $locale Locale WordPress is loading (see
 *                       fluentor_resolve_translation_override_locale()).
 * @param string $mofile Default .mo path WordPress would load.
 * @return string
 */
function fluentor_find_translation_override_mo($domain, $locale = '', $mofile = '')
{
    if (!defined('FLUENTOR_TRANSLATION_FILES_BASE_DIR')) {
        return '';
    }

    $locale = fluentor_resolve_translation_override_locale($locale, $mofile);
    if ($locale === '') {
        return '';
    }

    // WordPress core overrides live under storage/wordpress/core-{locale}.mo.
    if ($domain === 'default') {
        $fluentor_core_mo = trailingslashit(FLUENTOR_TRANSLATION_FILES_BASE_DIR) . 'wordpress/core-' . $locale . '.mo';
        return file_exists($fluentor_core_mo) ? $fluentor_core_mo : '';
    }

    // Locale variants to try: the exact WP locale (bg_BG) plus the hyphenated
    // (bg-BG) and bare (bg) forms the editor may have used when naming files.
    $fluentor_locale_variants = [$locale];
    $fluentor_hyphen = str_replace('_', '-', $locale);
    if ($fluentor_hyphen !== $locale) {
        $fluentor_locale_variants[] = $fluentor_hyphen;
    }
    $fluentor_underscore_pos = strpos($locale, '_');
    if (false !== $fluentor_underscore_pos) {
        $fluentor_bare = substr($locale, 0, $fluentor_underscore_pos);
        if (!in_array($fluentor_bare, $fluentor_locale_variants, true)) {
            $fluentor_locale_variants[] = $fluentor_bare;
        }
    }

    // 1) Fast path: the text domain equals the project slug (the common case —
    //    override files are named {slug}-{locale}.mo).
    $fluentor_dirs = [
        'plugin' => fluentor_get_translation_files_storage_dir('plugin'),
        'theme' => fluentor_get_translation_files_storage_dir('theme'),
    ];
    foreach ($fluentor_dirs as $fluentor_type => $fluentor_dir) {
        foreach ($fluentor_locale_variants as $fluentor_lv) {
            $fluentor_candidate = $fluentor_dir . sanitize_title($domain) . '-' . $fluentor_lv . '.mo';
            if (file_exists($fluentor_candidate)) {
                return $fluentor_candidate;
            }
        }
    }

    // 2) Slow path: the text domain differs from the project slug. Map the
    //    domain to its project through the transient-cached discovery index.
    if (function_exists('fluentor_get_translation_file_projects')) {
        $fluentor_projects = fluentor_get_translation_file_projects();
        foreach (['plugin', 'theme'] as $fluentor_type) {
            if (empty($fluentor_projects[$fluentor_type]) || !is_array($fluentor_projects[$fluentor_type])) {
                continue;
            }
            foreach ($fluentor_projects[$fluentor_type] as $fluentor_project) {
                $fluentor_project_domain = isset($fluentor_project['textdomain']) ? (string) $fluentor_project['textdomain'] : '';
                if ($fluentor_project_domain === '' || strcasecmp($fluentor_project_domain, $domain) !== 0) {
                    continue;
                }
                $fluentor_slug = isset($fluentor_project['slug']) ? (string) $fluentor_project['slug'] : '';
                if ($fluentor_slug === '') {
                    continue;
                }
                $fluentor_base_dir = isset($fluentor_dirs[$fluentor_type]) ? $fluentor_dirs[$fluentor_type] : fluentor_get_translation_files_storage_dir($fluentor_type);
                foreach ($fluentor_locale_variants as $fluentor_lv) {
                    $fluentor_candidate = $fluentor_base_dir . sanitize_title($fluentor_slug) . '-' . $fluentor_lv . '.mo';
                    if (file_exists($fluentor_candidate)) {
                        return $fluentor_candidate;
                    }
                }
            }
        }
    }

    return '';
}


/**
 * Report how a project's translation override resolves at runtime.
 *
 * Powers the "Runtime status" panel in the editor's File info tab: which compiled
 * formats exist next to the .po, which file the textdomain would actually load,
 * and whether a string from the catalog really comes back translated.
 *
 * @param string $project_type 'plugin'|'theme'|'wordpress'.
 * @param string $project_slug Project slug.
 * @param string $locale       Locale (e.g. bg_BG).
 * @param array  $project      Project definition.
 * @return array
 */
function fluentor_get_translation_runtime_status($project_type, $project_slug, $locale, array $project = [])
{
    $fluentor_status = [
        'domain' => '',
        'locale' => (string) $locale,
        'location' => '',
        'override_path' => '',
        'po_path' => '',
        'routing_mode' => function_exists('fluentor_get_translation_tools_only_mode') ? fluentor_get_translation_tools_only_mode() : 'auto',
        'routing_enabled' => function_exists('fluentor_should_route_languages') ? fluentor_should_route_languages() : true,
        'formats' => [],
        'wp_file' => '',
        'probe' => null,
    ];

    $fluentor_domain = function_exists('fluentor_get_project_textdomain') ? (string) fluentor_get_project_textdomain($project_type, $project) : '';
    if ($fluentor_domain === '' && isset($project['textdomain'])) {
        $fluentor_domain = (string) $project['textdomain'];
    }
    $fluentor_status['domain'] = $fluentor_domain;

    // The file the editor treats as active for this project and locale.
    $fluentor_po_path = function_exists('fluentor_get_active_translation_po_path') ? (string) fluentor_get_active_translation_po_path($project_type, $project_slug, $locale, $project) : '';
    if ($fluentor_po_path === '' && function_exists('fluentor_get_translation_override_path')) {
        $fluentor_po_path = (string) fluentor_get_translation_override_path($project_type, $project_slug, $locale);
    }
    $fluentor_status['po_path'] = $fluentor_po_path;

    if ($fluentor_po_path !== '' && function_exists('fluentor_classify_po_path')) {
        $fluentor_status['location'] = (string) fluentor_classify_po_path($fluentor_po_path, $project_type, $project_slug, $project);
    }

    // Compiled formats that can sit next to the .po. The .l10n.php format matters
    // most: WordPress 6.5+ prefers it over the .mo without comparing timestamps.
    foreach (['po' => '.po', 'mo' => '.mo', 'json' => '.json', 'php' => '.l10n.php'] as $fluentor_key => $fluentor_suffix) {
        $fluentor_format_path = ($fluentor_po_path !== '' && substr($fluentor_po_path, -3) === '.po') ? substr($fluentor_po_path, 0, -3) . $fluentor_suffix : '';
        $fluentor_exists = ($fluentor_format_path !== '' && file_exists($fluentor_format_path));
        $fluentor_status['formats'][$fluentor_key] = [
            'label' => $fluentor_suffix,
            'path' => $fluentor_format_path,
            'exists' => $fluentor_exists,
            'size' => $fluentor_exists ? (int) filesize($fluentor_format_path) : 0,
            'modified' => $fluentor_exists ? (int) filemtime($fluentor_format_path) : 0,
        ];
    }

    if ($fluentor_domain !== '') {
        $fluentor_status['override_path'] = fluentor_find_translation_override_mo($fluentor_domain, $locale);
    }

    $fluentor_status['wp_file'] = fluentor_resolve_wordpress_translation_file($fluentor_domain, (string) $locale);
    $fluentor_status['probe'] = fluentor_probe_translation_override($fluentor_domain, $fluentor_po_path, (string) $locale);

    return $fluentor_status;
}


/**
 * Run a callback as if the request were in $locale.
 *
 * The admin screen runs in the user's profile language (often English), while
 * the front end runs in the site or page language. Filtering determine_locale
 * makes WordPress's just-in-time loader resolve the file for $locale.
 *
 * @param string   $locale   Locale to emulate.
 * @param callable $callback Callback to run.
 * @return mixed Callback result.
 */
function fluentor_with_translation_locale($locale, $callback)
{
    $fluentor_force = static function () use ($locale) {
        return $locale;
    };
    if ($locale !== '') {
        add_filter('determine_locale', $fluentor_force, PHP_INT_MAX);
    }
    try {
        return call_user_func($callback);
    } finally {
        if ($locale !== '') {
            remove_filter('determine_locale', $fluentor_force, PHP_INT_MAX);
        }
    }
}

/**
 * The translation file WordPress itself picks for a domain and locale.
 *
 * Mirrors WP_Textdomain_Registry + load_textdomain(): wp-content/languages first,
 * then the folder the plugin or theme registered, and a sibling .l10n.php wins
 * over the .mo. A Fluentor override, when present, is loaded before this file.
 *
 * @param string $domain Text domain.
 * @param string $locale Locale.
 * @return string Absolute path, or '' when WordPress finds no file.
 */
function fluentor_resolve_wordpress_translation_file($domain, $locale)
{
    global $wp_textdomain_registry;
    if ($domain === '' || $locale === '' || !is_object($wp_textdomain_registry) || !method_exists($wp_textdomain_registry, 'get')) {
        return '';
    }
    $fluentor_dir = $wp_textdomain_registry->get($domain, $locale);
    if (!is_string($fluentor_dir) || $fluentor_dir === '') {
        return '';
    }
    $fluentor_dir = trailingslashit($fluentor_dir);
    // Themes keep "{locale}.mo" inside their own folder.
    $fluentor_names = [$domain . '-' . $locale, $locale];
    foreach ($fluentor_names as $fluentor_name) {
        foreach (['.l10n.php', '.mo'] as $fluentor_suffix) {
            if (is_readable($fluentor_dir . $fluentor_name . $fluentor_suffix)) {
                return $fluentor_dir . $fluentor_name . $fluentor_suffix;
            }
        }
    }
    return '';
}

/**
 * Check whether a catalog string really comes back translated at runtime.
 *
 * Unloads any copy loaded earlier in the request and re-resolves the string in
 * the file's own locale, so the panel reports what a front-end request in that
 * language gets, not what the admin user's profile language gets.
 *
 * @param string $domain  Text domain.
 * @param string $po_path Absolute path to the project's .po file.
 * @param string $locale  Locale the file is for.
 * @return array|null Null when the catalog has no translated entry to probe with.
 */
function fluentor_probe_translation_override($domain, $po_path, $locale = '')
{
    if (
        $domain === ''
        || $po_path === ''
        || !file_exists($po_path)
        || !function_exists('get_translations_for_domain')
        || !function_exists('fluentor_parse_po_content')
    ) {
        return null;
    }

    $fluentor_catalog = fluentor_parse_po_content((string) file_get_contents($po_path));
    $fluentor_probe_string = '';
    $fluentor_probe_context = '';
    $fluentor_expected = '';
    foreach ($fluentor_catalog as $fluentor_entry) {
        $fluentor_msgid = isset($fluentor_entry['msgid']) ? (string) $fluentor_entry['msgid'] : '';
        $fluentor_msgstr = isset($fluentor_entry['msgstr']) ? (string) $fluentor_entry['msgstr'] : '';
        // Plural entries are looked up differently; a singular one is enough.
        if (!empty($fluentor_entry['msgid_plural'])) {
            continue;
        }
        if (!empty($fluentor_entry['is_fuzzy']) && function_exists('fluentor_compile_include_fuzzy') && !fluentor_compile_include_fuzzy()) {
            continue;
        }
        if ($fluentor_msgid !== '' && $fluentor_msgstr !== '' && $fluentor_msgstr !== $fluentor_msgid) {
            $fluentor_probe_string = $fluentor_msgid;
            $fluentor_probe_context = isset($fluentor_entry['msgctxt']) ? (string) $fluentor_entry['msgctxt'] : '';
            $fluentor_expected = $fluentor_msgstr;
            break;
        }
    }

    if ($fluentor_probe_string === '') {
        return null;
    }

    $fluentor_actual = fluentor_with_translation_locale($locale, static function () use ($domain, $fluentor_probe_string, $fluentor_probe_context) {
        if (function_exists('unload_textdomain')) {
            unload_textdomain($domain, true);
        }
        // Resolved through the low-level Translations object on purpose: the probe
        // must report the catalog WordPress loaded, without the gettext filters
        // that translate() would apply on top of it.
        $fluentor_translations = get_translations_for_domain($domain);
        $fluentor_result = (is_object($fluentor_translations) && method_exists($fluentor_translations, 'translate'))
            ? (string) $fluentor_translations->translate($fluentor_probe_string, $fluentor_probe_context !== '' ? $fluentor_probe_context : null)
            : $fluentor_probe_string;
        // Leave the admin screen's own copy to be reloaded in its own locale.
        if (function_exists('unload_textdomain')) {
            unload_textdomain($domain, true);
        }
        return $fluentor_result;
    });

    return [
        'string' => $fluentor_probe_string,
        'context' => $fluentor_probe_context,
        'expected' => $fluentor_expected,
        'actual' => $fluentor_actual,
        'active' => ($fluentor_actual === $fluentor_expected),
    ];
}
// phpcs:enable WordPress.WP.AlternativeFunctions
