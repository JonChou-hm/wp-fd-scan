<?php

/**
 * Translation file editor — Core utilities, helpers, and admin registration.
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

// This module reads/writes local translation files (.po/.mo/.json/.l10n.php) in the
// plugin-owned override directory. WP_Filesystem's credential-dependent API is not
// suitable for these server-side file operations, so direct PHP functions are used.
// phpcs:disable WordPress.WP.AlternativeFunctions

if (!defined('FLUENTOR_TRANSLATION_FILES_BASE_DIR')) {
    define('FLUENTOR_TRANSLATION_FILES_BASE_DIR', function_exists('fluentor_get_default_translation_files_base_dir') ? fluentor_get_default_translation_files_base_dir() : WP_CONTENT_DIR . '/languages/fluentor');
}

/**

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('FLUENTOR_TRANSLATION_FILES_BASE_DIR')) {
    define('FLUENTOR_TRANSLATION_FILES_BASE_DIR', WP_CONTENT_DIR . '/languages/fluentor');
}

/**
 * Register the translation files admin page.
 */

// === fluentor_register_translation_files_admin_page+fluentor_bust_translation_file_project_cache ===
function fluentor_register_translation_files_admin_page()
{
    $parent_slug = function_exists('fluentor_get_admin_parent_slug') ? fluentor_get_admin_parent_slug() : 'fluentor';
    add_submenu_page(
        $parent_slug,
        __('Translation Files', 'fluentor'),
        __('Translation Files', 'fluentor'),
        'manage_options',
        'fluentor-translation-files',
        'fluentor_render_translation_files_page'
    );
}
add_action('admin_menu', 'fluentor_register_translation_files_admin_page');

/**
 * Invalidate project cache when plugins/themes change.
 */
function fluentor_bust_translation_file_project_cache()
{
    delete_transient('fluentor_projects_v2');
    delete_transient('fluentor_projects_v3');
    // Legacy cache keys (pre-1.0.0) — cleared for installs that cached under the old name.
    delete_transient('fl_projects_v2');
    delete_transient('fl_projects_v3');
}
add_action('activated_plugin', 'fluentor_bust_translation_file_project_cache');
add_action('deactivated_plugin', 'fluentor_bust_translation_file_project_cache');
add_action('upgrader_process_complete', 'fluentor_bust_translation_file_project_cache');
add_action('switch_theme', 'fluentor_bust_translation_file_project_cache');

/**
 * AJAX handler: save translation entries without page reload.
 */

// === fluentor_normalize_translation_locale+fluentor_is_source_locale+fluentor_get_translation_browser_languages+fluentor_get_locale_display_name+fluentor_classify_po_path+fluentor_get_po_file_info ===
function fluentor_normalize_translation_locale($locale)
{
    $locale = sanitize_text_field(wp_unslash($locale));
    // Keep only safe filename characters and explicitly reject path traversal
    // sequences before the value is embedded into file paths.
    $locale = preg_replace('/[^A-Za-z0-9_.-]/', '', $locale);
    if (strpos($locale, '..') !== false) {
        return '';
    }
    return $locale;
}

/**
 * Determine whether a locale is a "source" language (i.e. the language
 * in which POT template strings are written). For WordPress projects,
 * this is always English (en_*): English is the source locale, so it has
 * no translation files to import or edit.
 *
 * @param string $locale Locale code (e.g. 'en_US', 'bg_BG')
 * @return bool
 */
function fluentor_is_source_locale($locale)
{
    if ($locale === '') {
        return false;
    }
    // English variants: en_US, en_GB, en_AU, en_CA, en_NZ, en_ZA, etc.
    if (stripos($locale, 'en') === 0) {
        return true;
    }
    return false;
}

function fluentor_get_translation_browser_languages()
{
    if (function_exists('fluentor_get_languages')) {
        $languages = fluentor_get_languages();
        if (!empty($languages) && is_array($languages)) {
            return array_values($languages);
        }
    }
    $default_locale = get_locale();
    if ($default_locale === '') {
        $default_locale = 'en_US';
    }
    return [['code' => $default_locale, 'locale' => $default_locale, 'name' => __('Default language', 'fluentor')]];
}

/**
 * Map a locale code to a human-readable language name.
 * Uses the Fluentor language catalog if available, falls back to WP locale names.
 */
function fluentor_get_locale_display_name($locale)
{
    if (function_exists('fluentor_get_languages')) {
        $languages = fluentor_get_languages();
        if (is_array($languages)) {
            foreach ($languages as $lang) {
                $ll = isset($lang['locale']) ? $lang['locale'] : (isset($lang['code']) ? $lang['code'] : '');
                if ($ll === $locale && !empty($lang['name'])) {
                    return $lang['name'];
                }
            }
        }
    }
    // Check the comprehensive locale catalog
    $catalog = fluentor_get_available_translation_locales();
    foreach ($catalog as $entry) {
        if ($entry['code'] === $locale) {
            return $entry['name'];
        }
    }
    return $locale;
}

/**
 * Classify a translation file path as System, Author, or Custom.
 */
function fluentor_classify_po_path($po_path, $project_type, $project_slug = '', $project = [])
{
    $wp_lang_dir = defined('WP_LANG_DIR') && WP_LANG_DIR !== '' ? WP_LANG_DIR : WP_CONTENT_DIR . '/languages';
    $fluentor_dir = FLUENTOR_TRANSLATION_FILES_BASE_DIR;
    $project_path = isset($project['path']) ? $project['path'] : '';

    if (strpos($po_path, $fluentor_dir) === 0) {
        return __('Custom', 'fluentor');
    }
    if (strpos($po_path, trailingslashit($wp_lang_dir) . ($project_type === 'plugin' ? 'plugins' : 'themes')) === 0) {
        return __('System', 'fluentor');
    }
    if ($project_path !== '' && strpos($po_path, $project_path) === 0) {
        return __('Author', 'fluentor');
    }
    if ($project_type === 'plugin' && $project_path !== '' && strpos($po_path, dirname($project_path)) === 0) {
        return __('Author', 'fluentor');
    }
    return basename(dirname($po_path));
}

/**
 * Get file info for a PO file: word count, character count, file size.
 */
function fluentor_get_po_file_info($po_path)
{
    $info = ['words' => 0, 'chars' => 0, 'size' => 0];
    if (!file_exists($po_path)) {
        return $info;
    }
    $info['size'] = filesize($po_path);
    $catalog = fluentor_parse_po_content(file_get_contents($po_path));
    foreach ($catalog as $entry) {
        $s = isset($entry['msgstr']) ? (string) $entry['msgstr'] : '';
        $i = isset($entry['msgid']) ? (string) $entry['msgid'] : '';
        $info['words'] += str_word_count($s) + str_word_count($i);
        $info['chars'] += mb_strlen($s) + mb_strlen($i);
    }
    return $info;
}

/**
 * AJAX handler: delete translation files for a locale.
 */

// === fluentor_get_translation_browser_tab_label+fluentor_get_project_textdomain+fluentor_get_all_project_textdomains+fluentor_count_mo_strings+fluentor_count_po_metadata ===
function fluentor_get_translation_browser_tab_label($tab)
{
    switch ($tab) {
        case 'wordpress':
            return __('WordPress', 'fluentor');
        case 'themes':
            return __('Themes', 'fluentor');
        case 'plugins':
            return __('Plugins', 'fluentor');
        default:
            return __('Languages', 'fluentor');
    }
}

/**
 * Extract the text domain from a plugin or theme.
 */
function fluentor_get_project_textdomain($project_type, $project = [])
{
    if (!empty($project['textdomain'])) {
        return $project['textdomain'];
    }
    $project_path = isset($project['path']) ? $project['path'] : '';
    $slug = isset($project['slug']) ? $project['slug'] : '';
    if ($project_type === 'plugin' && $project_path !== '') {
        $plugin_data = get_plugin_data($project_path, false, false);
        if (!empty($plugin_data['TextDomain'])) {
            return $plugin_data['TextDomain'];
        }
    }
    if ($project_type === 'theme' && $project_path !== '') {
        $theme = wp_get_theme(basename($project_path));
        if ($theme->exists()) {
            $domain = $theme->get('TextDomain');
            if (!empty($domain)) {
                return $domain;
            }
        }
    }
    if ($project_type === 'plugin' && $slug !== '') {
        return explode('/', $slug, 2)[0];
    }
    return $slug;
}

/**
 * Discover all text domains used by a plugin by scanning its PHP files.
 * Returns unique domain names found in __(), _e(), load_plugin_textdomain() etc.
 *
 * @param array $project Project definition
 * @return string[] Unique text domains
 */
function fluentor_get_all_project_textdomains($project_type, $project = [])
{
    $primary = fluentor_get_project_textdomain($project_type, $project);
    $domains = [$primary];

    $project_path = isset($project['path']) ? $project['path'] : '';
    if ($project_type === 'plugin' && $project_path !== '' && is_dir(dirname($project_path))) {
        $plugin_dir = dirname($project_path);
        // Scan PHP files for text domain declarations (limit to 20 files for performance)
        $php_files = glob(trailingslashit($plugin_dir) . '*.php');
        if (!is_array($php_files)) {
            $php_files = [];
        }
        $php_files = array_merge($php_files, glob(trailingslashit($plugin_dir) . 'includes/*.php') ?: []);
        $php_files = array_slice($php_files, 0, 20);

        foreach ($php_files as $file) {
            $content = file_get_contents($file);
            if ($content === false) {
                continue;
            }
            // Match: load_plugin_textdomain( 'domain', ... )
            if (preg_match_all("/load_(?:plugin|theme)_textdomain\s*\(\s*['\"]([^'\"]+)['\"]/i", $content, $m)) {
                foreach ($m[1] as $d) {
                    $domains[] = $d;
                }
            }
            // Match: load_textdomain( 'domain', ... )
            if (preg_match_all("/load_textdomain\s*\(\s*['\"]([^'\"]+)['\"]/i", $content, $m)) {
                foreach ($m[1] as $d) {
                    $domains[] = $d;
                }
            }
        }
    }

    if ($project_type === 'theme' && $project_path !== '') {
        $functions_file = trailingslashit($project_path) . 'functions.php';
        if (file_exists($functions_file)) {
            $content = file_get_contents($functions_file);
            if ($content !== false) {
                if (preg_match_all("/load_(?:plugin|theme)_textdomain\s*\(\s*['\"]([^'\"]+)['\"]/i", $content, $m)) {
                    foreach ($m[1] as $d) {
                        $domains[] = $d;
                    }
                }
            }
        }
    }

    return array_values(array_unique($domains));
}

/**
 * Count strings in a compiled MO binary file by reading the header.
 * Handles both little-endian (0x950412de) and big-endian (0xde120495) formats.
 *
 * MO v1 header layout (20 bytes):
 *   Offset 0:  magic   (4 bytes) — 0x950412de LE or 0xde120495 BE
 *   Offset 4:  revision (4 bytes) — 0 for v1
 *   Offset 8:  N       (4 bytes) — number of strings
 *   Offset 12: O table offset
 *   Offset 16: T table offset
 *
 * @param string $mo_path Path to .mo file
 * @return int Number of strings in the MO file, 0 on failure
 */
function fluentor_count_mo_strings($mo_path)
{
    if (!file_exists($mo_path)) {
        return 0;
    }
    // Read entire 20-byte header in one shot.
    $raw = @file_get_contents($mo_path, false, null, 0, 20);
    if ($raw === false || strlen($raw) < 20) {
        return 0;
    }

    // Detect endianness from magic number
    $magic = substr($raw, 0, 4);
    if ($magic === "\x95\x04\x12\xde") {
        // Big-endian MO file — use network byte order (N)
        $data = unpack('Nrevision/Nnum/Norig/Ntrans', substr($raw, 4));
    } elseif ($magic === "\xde\x12\x04\x95") {
        // Little-endian MO file — use V format
        $data = unpack('Vrevision/Vnum/Vorig/Vtrans', substr($raw, 4));
    } else {
        // Unknown magic, try little-endian (most common on x86 servers)
        $data = unpack('Vrevision/Vnum/Vorig/Vtrans', substr($raw, 4));
    }

    return isset($data['num']) ? (int) $data['num'] : 0;
}

/**
 * Improved PO metadata counter — reads PO header for string count when available,
 * otherwise falls back to counting msgid lines. Handles plural forms correctly.
 *
 * @param string $po_path Path to PO file
 * @return array [total_strings, missing_strings, last_modified]
 */
function fluentor_count_po_metadata($po_path)
{
    if (!file_exists($po_path)) {
        return ['total_strings' => 0, 'missing_strings' => 0, 'last_modified' => ''];
    }
    $content = file_get_contents($po_path);
    if ($content === false) {
        return ['total_strings' => 0, 'missing_strings' => 0, 'last_modified' => ''];
    }

    // Use the full parser for accurate counts (handles plurals, headers, comments)
    $catalog = fluentor_parse_po_content($content);
    $total = count($catalog);
    $headers = function_exists('fluentor_parse_po_headers') ? fluentor_parse_po_headers($content) : [];
    $nplurals = fluentor_get_po_nplurals($headers['Plural-Forms'] ?? '');
    $untranslated = 0;
    foreach ($catalog as $entry) {
        // Same rule as Auto-translate and the compilers (blank or incomplete
        // plural = untranslated), so the counters and actions agree.
        if (!fluentor_po_entry_is_translated($entry, $nplurals)) {
            $untranslated++;
        }
    }

    $mtime = filemtime($po_path);
    return [
        'total_strings' => $total,
        'missing_strings' => $untranslated,
        'last_modified' => $mtime ? date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $mtime) : '',
    ];
}


// === fluentor_get_translation_template_path+fluentor_get_translation_override_path+fluentor_get_translation_files_storage_dir ===
function fluentor_get_translation_template_path($project_type, $project_slug, array $project = [])
{
    $search_dirs = [];

    if ($project_type === 'theme' && !empty($project['path'])) {
        $search_dirs[] = trailingslashit($project['path']) . 'languages';
    }
    if ($project_type === 'plugin' && !empty($project['path'])) {
        $plugin_dir = dirname($project['path']);
        $search_dirs[] = $plugin_dir . '/languages';
        // Some plugins (e.g. WooCommerce) store POT files under i18n/languages/
        $search_dirs[] = $plugin_dir . '/i18n/languages';
    }
    // Also search the Fluentor storage directory for generated POTs
    $search_dirs[] = fluentor_get_translation_files_storage_dir($project_type);

    foreach ($search_dirs as $d) {
        $pots = glob(trailingslashit($d) . '*.pot');
        if (!empty($pots)) {
            return $pots[0];
        }
    }

    return '';
}

function fluentor_get_translation_override_path($project_type, $project_slug, $locale)
{
    return trailingslashit(fluentor_get_translation_files_storage_dir($project_type)) . sanitize_title($project_slug) . '-' . $locale . '.po';
}

function fluentor_get_translation_files_storage_dir($project_type)
{
    return trailingslashit(FLUENTOR_TRANSLATION_FILES_BASE_DIR . '/' . ($project_type === 'plugin' ? 'plugins' : 'themes'));
}

/**
 * Directory where Fluentor keeps copies of script-translation files (the JSON
 * files WordPress loads for strings rendered by JavaScript — blocks, quick
 * view, filters — via wp_set_script_translations).
 *
 * Lives under Fluentor's uploads-based base dir, so no wp-content/languages
 * writes are required to serve them (a load_script_translation_file filter in
 * loader.php points WordPress at this store when the site has no file itself).
 *
 * @return string Absolute directory path (with trailing slash).
 */
function fluentor_get_script_translation_store_dir()
{
    return trailingslashit(FLUENTOR_TRANSLATION_FILES_BASE_DIR) . 'js';
}

/**
 * Whether the premium file-location capability (System/Author destinations,
 * Relocate) is available. The marker function is defined only in the
 * premium-only locations file, which the free build never loads, so this is
 * true in Pro and false in the free artifact with no SDK access here.
 *
 * @return bool
 */
function fluentor_translation_locations_active()
{
    return function_exists('fluentor_premium_file_locations_enabled');
}

/**
 * Resolve the author-bundled languages directory of a plugin or theme (where
 * the component itself loads translations from via load_plugin_textdomain() /
 * load_theme_textdomain()). Falls back to the conventional languages/ folder.
 *
 * @param string $project_type 'plugin'|'theme'.
 * @param array  $project      Project definition (needs 'path').
 * @return string Absolute directory path with no trailing slash, or ''.
 */
function fluentor_get_translation_author_dir($project_type, array $project = [])
{
    $project_path = isset($project['path']) ? (string) $project['path'] : '';
    if ($project_path === '') {
        return '';
    }
    if ($project_type === 'plugin') {
        $plugin_dir = dirname($project_path);
        // Some plugins (e.g. WooCommerce) load from i18n/languages.
        foreach (['/languages', '/i18n/languages'] as $sub) {
            if (is_dir($plugin_dir . $sub)) {
                return $plugin_dir . $sub;
            }
        }
        return $plugin_dir . '/languages';
    }
    if ($project_type === 'theme') {
        return rtrim($project_path, '/') . '/languages';
    }
    return '';
}

/**
 * Candidate on-disk locations for a project's translation file, mirroring the
 * Loco Translate model: 'system' (WordPress language directory), 'author'
 * (the plugin/theme's own languages folder) and 'custom' (Fluentor's
 * uploads-based override directory — the default the free build writes to).
 *
 * System/author files use the project's TEXTDOMAIN for the filename because
 * WordPress natively loads "{domain}-{locale}.mo" from those directories.
 *
 * @param string $project_type  'plugin'|'theme'|'wordpress'.
 * @param string $project_slug  Sanitized project slug.
 * @param string $locale        Locale (e.g. bg_BG).
 * @param array  $project       Project definition.
 * @return array Map location key → ['key','label','desc','po','mo','exists'].
 */
function fluentor_get_translation_location_paths($project_type, $project_slug, $locale, array $project = [])
{
    $domain = fluentor_get_project_textdomain($project_type, $project);
    $locations = [];

    // Custom — Fluentor's own uploads-based override directory (always valid).
    $custom_po = fluentor_get_translation_override_path($project_type, $project_slug, $locale);
    $locations['custom'] = [
        'key'    => 'custom',
        'label'  => __('Custom (Fluentor)', 'fluentor'),
        'desc'   => __('Stored in uploads and loaded through Fluentor’s own textdomain override, so plugin and theme updates can never overwrite it.', 'fluentor'),
        'po'     => $custom_po,
        'mo'     => preg_replace('/\.po$/i', '.mo', $custom_po),
        'exists' => file_exists($custom_po) || file_exists(preg_replace('/\.po$/i', '.mo', $custom_po)),
    ];

    if ($project_type !== 'plugin' && $project_type !== 'theme') {
        return $locations;
    }

    $wp_lang_dir = defined('WP_LANG_DIR') && WP_LANG_DIR !== '' ? WP_LANG_DIR : WP_CONTENT_DIR . '/languages';
    $wp_sub = $project_type === 'plugin' ? 'plugins' : 'themes';
    $native_stem = sanitize_title($domain !== '' ? $domain : $project_slug) . '-' . $locale;

    $system_po = trailingslashit($wp_lang_dir) . $wp_sub . '/' . $native_stem . '.po';
    $locations['system'] = [
        'key'    => 'system',
        'label'  => __('System', 'fluentor'),
        'desc'   => __('WordPress language directory — loaded natively like an installed language pack (e.g. wp-content/languages/plugins/woocommerce-bg_BG.mo).', 'fluentor'),
        'po'     => $system_po,
        'mo'     => preg_replace('/\.po$/i', '.mo', $system_po),
        'exists' => file_exists($system_po) || file_exists(preg_replace('/\.po$/i', '.mo', $system_po)),
    ];

    $author_dir = fluentor_get_translation_author_dir($project_type, $project);
    if ($author_dir !== '') {
        $author_po = trailingslashit($author_dir) . $native_stem . '.po';
        $locations['author'] = [
            'key'    => 'author',
            'label'  => __('Author', 'fluentor'),
            'desc'   => __("The plugin or theme's own languages folder — loaded natively when it calls load_plugin_textdomain() / load_theme_textdomain() with that path.", 'fluentor'),
            'po'     => $author_po,
            'mo'     => preg_replace('/\.po$/i', '.mo', $author_po),
            'exists' => file_exists($author_po) || file_exists(preg_replace('/\.po$/i', '.mo', $author_po)),
        ];
    }

    return $locations;
}

/**
 * Where the editable .po for a project + locale currently lives.
 *
 * Priority matches what the editor actually reads: Fluentor's custom override
 * first (it wins via the loader), then the system language directory, then the
 * author languages folder. '' means no file exists anywhere yet.
 *
 * @param string $project_type 'plugin'|'theme'|'wordpress'.
 * @param string $project_slug Sanitized project slug.
 * @param string $locale       Locale.
 * @param array  $project      Project definition.
 * @return string 'custom'|'system'|'author'|''
 */
function fluentor_get_translation_file_location($project_type, $project_slug, $locale, array $project = [])
{
    $locations = fluentor_get_translation_location_paths($project_type, $project_slug, $locale, $project);
    foreach (['custom', 'system', 'author'] as $loc_key) {
        if (!empty($locations[$loc_key]) && !empty($locations[$loc_key]['exists'])) {
            return $loc_key;
        }
    }
    return '';
}

/**
 * The .po path the editor should read from and write to for a project + locale:
 * the current location's file when one exists, otherwise the custom override
 * path (where brand-new translations are created).
 *
 * @param string $project_type 'plugin'|'theme'|'wordpress'.
 * @param string $project_slug Sanitized project slug.
 * @param string $locale       Locale.
 * @param array  $project      Project definition.
 * @return string Absolute .po path.
 */
function fluentor_get_active_translation_po_path($project_type, $project_slug, $locale, array $project = [])
{
    $locations = fluentor_get_translation_location_paths($project_type, $project_slug, $locale, $project);
    foreach (['custom', 'system', 'author'] as $loc_key) {
        if (!empty($locations[$loc_key]) && file_exists($locations[$loc_key]['po'])) {
            return $locations[$loc_key]['po'];
        }
    }
    return fluentor_get_translation_override_path($project_type, $project_slug, $locale);
}

/**
 * The compiled .mo path that pairs with fluentor_get_active_translation_po_path().
 *
 * @param string $project_type 'plugin'|'theme'|'wordpress'.
 * @param string $project_slug Sanitized project slug.
 * @param string $locale       Locale.
 * @param array  $project      Project definition.
 * @return string Absolute .mo path.
 */
function fluentor_get_active_translation_mo_path($project_type, $project_slug, $locale, array $project = [])
{
    return preg_replace('/\.po$/i', '.mo', fluentor_get_active_translation_po_path($project_type, $project_slug, $locale, $project));
}

/**
 * Resolve the .po path the editor should read/write for a project + locale,
 * honouring the premium file-location feature (System/Author destinations).
 *
 * Returns [po_path, allow_protected]. When the premium locations capability is
 * unavailable (free build), this always resolves to Fluentor's uploads-based
 * override directory and never allows writes to protected system paths.
 *
 * @param string $project_type 'plugin'|'theme'|'wordpress'.
 * @param string $project_slug Project slug.
 * @param string $locale       Locale.
 * @param array  $project      Project definition.
 * @return array [string, bool]
 */
function fluentor_editor_target_po_path($project_type, $project_slug, $locale, array $project = [])
{
    $po_path = fluentor_get_translation_override_path($project_type, $project_slug, $locale);
    $allow_protected = false;
    if (in_array($project_type, ['plugin', 'theme'], true) && fluentor_translation_locations_active()) {
        $po_path = fluentor_get_active_translation_po_path($project_type, $project_slug, $locale, $project);
        $allow_protected = true;
    }
    return [$po_path, $allow_protected];
}
// phpcs:enable WordPress.WP.AlternativeFunctions
