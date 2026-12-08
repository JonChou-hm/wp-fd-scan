<?php

/**
 * Translation file editor — Save
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

// This module writes local translation files (.po/.mo/.json/.l10n.php) in the
// plugin-owned override directory. WP_Filesystem's credential-dependent API is not
// suitable for these server-side file operations, so direct PHP functions are used.
// phpcs:disable WordPress.WP.AlternativeFunctions

// === fluentor_delete_translation_files ===
function fluentor_delete_translation_files($project_type, $project_slug, $locale, $po_path = '')
{
    if ($po_path === '') {
        if ($project_type === 'wordpress' && $project_slug === 'core') {
            $po_path = trailingslashit(FLUENTOR_TRANSLATION_FILES_BASE_DIR) . 'wordpress/core-' . $locale . '.po';
        } else {
            $po_path = fluentor_get_translation_override_path($project_type, $project_slug, $locale);
        }
    }
    $mo_path = preg_replace('/\.po$/i', '.mo', $po_path);
    $backup_path = $po_path . '~';

    $deleted = [];
    foreach ([$po_path, $mo_path, $backup_path] as $fp) {
        if (file_exists($fp) && wp_delete_file($fp)) {
            $deleted[] = basename($fp);
        }
    }

    if (empty($deleted)) {
        return ['success' => false, 'message' => __('No files found to delete.', 'fluentor')];
    }

    return [
        'success' => true,
        /* translators: %s: deleted file name(s) */
        'message' => sprintf(__('Deleted: %s', 'fluentor'), implode(', ', $deleted)),
    ];
}


// === fluentor_try_import_public_translation+fluentor_get_public_translation_url+fluentor_check_public_translation_availability ===
function fluentor_try_import_public_translation($project_type, $project_slug, $locale)
{
    if ($project_slug === '' || $locale === '') {
        return ['catalog' => [], 'error' => __('A project and locale are required before importing.', 'fluentor')];
    }
    $url = fluentor_get_public_translation_url($project_type, $project_slug, $locale);
    if ($url === '') {
        return ['catalog' => [], 'error' => __('Public translations are not available for this project type.', 'fluentor')];
    }
    // translate.wordpress.org export endpoints can be slow for large catalogs
    // (a WooCommerce-sized PO is several MB), so allow a generous timeout and
    // surface a specific reason instead of failing silently.
    $r = wp_remote_get($url, ['timeout' => 30]);
    if (is_wp_error($r)) {
        /* translators: %s: underlying request error */
        return ['catalog' => [], 'error' => sprintf(__('The translation service could not be reached: %s', 'fluentor'), $r->get_error_message())];
    }
    $status = (int) wp_remote_retrieve_response_code($r);
    if ($status !== 200) {
        /* translators: %d: HTTP status code */
        return ['catalog' => [], 'error' => sprintf(__('The translation service returned an unexpected response (HTTP %d).', 'fluentor'), $status)];
    }
    $body = wp_remote_retrieve_body($r);
    if (!is_string($body) || $body === '') {
        return ['catalog' => [], 'error' => __('The translation service returned an empty response.', 'fluentor')];
    }
    if (strpos($body, 'msgid') === false) {
        return ['catalog' => [], 'error' => __('No public translation package exists for this project and locale.', 'fluentor')];
    }
    return ['catalog' => fluentor_parse_po_content($body), 'error' => ''];
}

/**
 * Map a WordPress locale (e.g. bg_BG, pt_BR) to the GlotPress project slug used
 * by translate.wordpress.org export URLs (e.g. bg, pt-br).
 *
 * WP locales use underscore + region (bg_BG) while translate.wordpress.org
 * routes on lowercase ISO language slugs (bg); using the raw WP locale in the
 * URL returns HTTP 404 even when an official translation exists. English is the
 * source language of the wp.org ecosystem, so en_* maps to '' (never imported).
 *
 * Filterable for edge-case regional locales: fluentor_public_translation_locale.
 *
 * @param string $locale WP-style locale.
 * @return string GlotPress slug, or '' when none applies.
 */
function fluentor_get_public_translation_locale($locale)
{
    $locale = (string) $locale;
    if ($locale === '') {
        return '';
    }

    // Regional locales whose GlotPress slug is NOT just the lowercased base
    // language (wp.org splits these into their own sub-projects).
    $regional = [
        'pt_BR' => 'pt-br',
        'pt_PT' => 'pt',
        'zh_CN' => 'zh-cn',
        'zh_TW' => 'zh-tw',
        'en_US' => '',
        'en_GB' => 'en-gb',
        'en_AU' => 'en-au',
        'en_CA' => 'en-ca',
        'en_NZ' => 'en-nz',
        'en_ZA' => 'en-za',
    ];
    if (isset($regional[$locale])) {
        return $regional[$locale];
    }

    // Default: the lowercased base language (bg_BG → bg, de_DE → de, ru_RU → ru).
    $underscore = strpos($locale, '_');
    $base = strtolower(false === $underscore ? $locale : substr($locale, 0, $underscore));
    if ($base === 'en') {
        return '';
    }

    return (string) apply_filters('fluentor_public_translation_locale', $base, $locale);
}

function fluentor_get_public_translation_url($project_type, $project_slug, $locale)
{
    if ($project_slug === '' || $locale === '') {
        return '';
    }
    // translate.wordpress.org routes on the GlotPress slug, not the WP locale.
    $gp_locale = fluentor_get_public_translation_locale($locale);
    if ($gp_locale === '') {
        return '';
    }
    if ($project_type === 'plugin') {
        return sprintf('https://translate.wordpress.org/projects/wp-plugins/%s/stable/%s/default/export-translations?format=po', rawurlencode($project_slug), rawurlencode($gp_locale));
    }
    if ($project_type === 'theme') {
        return sprintf('https://translate.wordpress.org/projects/wp-themes/%s/stable/%s/default/export-translations?format=po', rawurlencode($project_slug), rawurlencode($gp_locale));
    }
    return '';
}

function fluentor_check_public_translation_availability($project_type, $project_slug, $locale)
{
    $url = fluentor_get_public_translation_url($project_type, $project_slug, $locale);
    if ($url === '') {
        return ['available' => false, 'url' => ''];
    }
    // translate.wordpress.org answers HEAD on these export URLs with a 301 that
    // wp_remote_head() does not follow; fall back to a ranged GET so availability
    // checks still resolve to the real status.
    $r = wp_remote_request($url, ['method' => 'GET', 'timeout' => 15, 'redirection' => 5, 'headers' => ['Range' => 'bytes=0-0']]);
    if (is_wp_error($r)) {
        return ['available' => false, 'url' => $url];
    }
    $code = (int) wp_remote_retrieve_response_code($r);
    return ['available' => $code === 200 || $code === 206, 'url' => $url];
}


// === fluentor_save_translation_catalog ===
function fluentor_save_translation_catalog($project_type, $project_slug, $locale, array $catalog, array $project = [], array $headers = [], $target_po_path = '', $allow_protected = false)
{
    if ($project_slug === '' || $locale === '') {
        return ['success' => false, 'message' => __('A project and locale are required before saving.', 'fluentor')];
    }

    // Determine save path. A caller may pass an explicit target (the premium
    // file-location feature saves system/author files in place); otherwise the
    // default is Fluentor's uploads-based override directory.
    $dir = '';
    if ($target_po_path !== '') {
        $po_path = $target_po_path;
        $dir = dirname($po_path);
    } elseif ($project_type === 'wordpress' && $project_slug === 'core') {
        $dir = trailingslashit(FLUENTOR_TRANSLATION_FILES_BASE_DIR) . 'wordpress';
        $po_path = trailingslashit($dir) . 'core-' . $locale . '.po';
    } else {
        $dir = fluentor_get_translation_files_storage_dir($project_type);
        $po_path = fluentor_get_translation_override_path($project_type, $project_slug, $locale);
    }

    if (!is_dir($dir) && !wp_mkdir_p($dir)) {
        return ['success' => false, 'message' => __('The storage directory could not be created.', 'fluentor')];
    }
    if (!is_writable($dir)) {
        return ['success' => false, 'message' => __('The storage directory is not writable.', 'fluentor')];
    }

    // File system protection: redirect system file writes to the Fluentor
    // override directory — unless the caller explicitly allowed the target
    // (the premium System/Author locations are user-chosen, so they bypass it).
    if (!$allow_protected && file_exists($po_path) && fluentor_is_protected_path($po_path)) {
        $override_path = fluentor_get_translation_override_path($project_type, $project_slug, $locale);
        if (FLUENTOR_FS_PROTECT >= 2) {
            return ['success' => false, 'message' => __('This system translation file is protected. Set FLUENTOR_FS_PROTECT to 1 or 0 to allow overrides.', 'fluentor')];
        }
        // Redirect to override path
        $po_path = $override_path;
        $dir = dirname($po_path);
        if (!is_dir($dir) && !wp_mkdir_p($dir)) {
            return ['success' => false, 'message' => __('The storage directory could not be created.', 'fluentor')];
        }
    }

    // Timestamped backup before overwriting — only inside Fluentor's own
    // override directory, so system/author folders aren't littered with .bak
    // files. System/author files are still recoverable via the Restore tab only
    // while they live in the custom location.
    $fluentor_is_custom_target = (strpos($po_path, FLUENTOR_TRANSLATION_FILES_BASE_DIR) === 0);
    if ($fluentor_is_custom_target && file_exists($po_path)) {
        fluentor_create_translation_backup($po_path);
    }
    if (file_put_contents($po_path, fluentor_build_po_content($catalog, $project, $locale)) === false) {
        return ['success' => false, 'message' => __('The PO file could not be written.', 'fluentor')];
    }

    $mo_path = preg_replace('/\.po$/i', '.mo', $po_path);
    if (!fluentor_compile_mo_file($po_path, $mo_path)) {
        return ['success' => false, 'message' => __('The MO file could not be compiled.', 'fluentor')];
    }

    // The MO file is what WordPress loads for this textdomain, so verify it really
    // landed. A silent failure here is exactly the "saved but nothing changed"
    // symptom, so it must surface instead of being reported as a success.
    if (!file_exists($mo_path) || filesize($mo_path) <= 0) {
        return ['success' => false, 'message' => __('The PO file was saved but the compiled MO file is empty. Check the directory permissions and try again.', 'fluentor')];
    }

    fluentor_refresh_translation_override_siblings($po_path, $project_type, $project);

    // Keep JavaScript strings in step with the catalog: rebuild the per-script
    // JSON files whenever the project's strings reference built .js files.
    if (in_array($project_type, ['plugin', 'theme'], true) && !empty($project)) {
        fluentor_write_reference_script_translations($project_type, $project, $locale, $catalog);
    }
    fluentor_flush_translation_override_caches($project_type, $project, $mo_path);

    return ['success' => true, 'message' => __('The translation files were saved successfully.', 'fluentor')];
}


/**
 * Whether fuzzy entries are compiled into the generated formats.
 *
 * Fuzzy entries are AI drafts awaiting review. They are included by default so the
 * front end shows the translation instead of the source string; a site that wants
 * strict gettext behavior can return false from the filter. Both the compiled MO
 * and the JSON copy honor this, so a string can no longer appear in one and not
 * the other.
 *
 * @return bool
 */
function fluentor_compile_include_fuzzy()
{
    // Filter name kept for backward compatibility (it predates the JSON parity fix).
    return (bool) apply_filters('fluentor_compile_mo_include_fuzzy', true);
}


/**
 * Rebuild the optional sibling formats (.l10n.php, .json) that already exist.
 *
 * WordPress 6.5+ prefers a sibling ".l10n.php" file over the ".mo" and does NOT
 * compare modification times, so a PHP file compiled from an older catalog keeps
 * winning after the .mo is saved. Siblings are regenerated when present and never
 * created here, because compiling them is an explicit editor action.
 *
 * @param string $po_path      Absolute path to the saved .po file.
 * @param string $project_type 'plugin'|'theme'|'wordpress'.
 * @param array  $project      Project definition.
 * @return void
 */
function fluentor_refresh_translation_override_siblings($po_path, $project_type = '', array $project = [])
{
    $po_path = (string) $po_path;
    if ($po_path === '' || !file_exists($po_path)) {
        return;
    }

    $domain = function_exists('fluentor_get_project_textdomain') ? (string) fluentor_get_project_textdomain($project_type, $project) : '';
    if ($domain === '' && isset($project['textdomain'])) {
        $domain = (string) $project['textdomain'];
    }

    $php_path = preg_replace('/\.po$/i', '.l10n.php', $po_path);
    if ($php_path !== $po_path && file_exists($php_path) && function_exists('fluentor_compile_php_file')) {
        // fluentor_compile_php_file() also drops the stale OPcache entry.
        fluentor_compile_php_file($po_path, $php_path, $domain);
    }

    $json_path = preg_replace('/\.po$/i', '.json', $po_path);
    if ($json_path !== $po_path && file_exists($json_path) && function_exists('fluentor_compile_json_file')) {
        fluentor_compile_json_file($po_path, $json_path, $domain);
    }
}


/**
 * Drop the caches that can hide a freshly saved override.
 *
 * @param string $project_type 'plugin'|'theme'|'wordpress'.
 * @param array  $project      Project definition.
 * @param string $mo_path      Absolute path to the compiled .mo file.
 * @return void
 */
function fluentor_flush_translation_override_caches($project_type = '', array $project = [], $mo_path = '')
{
    // Project discovery index used by the override loader's slow path.
    if (function_exists('fluentor_bust_translation_file_project_cache')) {
        fluentor_bust_translation_file_project_cache();
    }

    // A textdomain already loaded in this request keeps the previous MO in memory,
    // so the admin screen would still render the old strings until a page reload.
    $domain = function_exists('fluentor_get_project_textdomain') ? (string) fluentor_get_project_textdomain($project_type, $project) : '';
    if ($domain === '' && isset($project['textdomain'])) {
        $domain = (string) $project['textdomain'];
    }

    if ($domain !== '' && function_exists('unload_textdomain')) {
        unload_textdomain($domain, true);
    }
}


// === fluentor_compile_mo_file+fluentor_compile_json_file+fluentor_compile_php_file ===
function fluentor_compile_mo_file($po_path, $mo_path)
{
    if (!file_exists($po_path)) {
        return false;
    }
    $content = file_get_contents($po_path);
    $catalog = fluentor_parse_po_content($content);
    $headers = function_exists('fluentor_parse_po_headers') ? fluentor_parse_po_headers($content) : [];

    $originals = [];
    $translations = [];

    // The header entry (empty original) carries Plural-Forms and Language;
    // WordPress reads plural rules from it.
    if (!empty($headers)) {
        $header_lines = '';
        foreach ($headers as $name => $value) {
            $header_lines .= $name . ': ' . $value . "\n";
        }
        $originals[] = '';
        $translations[] = $header_lines;
    }

    foreach ($catalog as $e) {
        $c = isset($e['msgctxt']) ? (string) $e['msgctxt'] : '';
        $i = isset($e['msgid']) ? (string) $e['msgid'] : '';
        $ip = isset($e['msgid_plural']) ? (string) $e['msgid_plural'] : '';
        $s = isset($e['msgstr']) ? (string) $e['msgstr'] : '';
        $sp = isset($e['msgstr_plural']) && is_array($e['msgstr_plural']) ? $e['msgstr_plural'] : [];
        if ($i === '') {
            continue;
        }

        // AI-auto-translated strings are flagged fuzzy for review but must still
        // ship in the compiled .mo, otherwise the front end keeps showing the
        // source language. See fluentor_compile_include_fuzzy().
        if (!empty($e['is_fuzzy']) && !fluentor_compile_include_fuzzy()) {
            continue;
        }

        $key = $c !== '' ? $c . "\x04" . $i : $i; // context separator

        if ($ip !== '') {
            // Plural entry: key = [context\x04]msgid\0msgid_plural, value = forms joined by \0.
            $forms = fluentor_get_po_entry_plural_forms($e, fluentor_get_po_nplurals($headers['Plural-Forms'] ?? ''));
            if (empty($forms)) {
                continue; // Untranslated: leave it out so the source text is used.
            }
            $originals[] = $key . "\0" . $ip;
            $translations[] = implode("\0", $forms);
        } else {
            if (trim($s) === '') {
                continue; // Untranslated: an empty translation would print as blank text.
            }
            $originals[] = $key;
            $translations[] = $s;
        }
    }

    // GNU gettext expects the entries sorted by original. WordPress tolerates
    // any order, but other tools reading the file do not.
    if (count($originals) > 1) {
        array_multisort($originals, SORT_ASC, SORT_STRING, $translations);
    }

    // Layout: 28-byte header, originals table (N x 8 bytes: length, offset),
    // translations table (N x 8 bytes), then the NUL-terminated strings.
    // Earlier versions wrote N into the two table-offset fields, so WordPress
    // read no strings at all from Fluentor-compiled .mo files.
    $n = count($originals);
    $originals_table_offset = 28;
    $translations_table_offset = $originals_table_offset + $n * 8;
    $offset = $translations_table_offset + $n * 8;

    $o_table = '';
    $o_blob = '';
    foreach ($originals as $str) {
        $o_table .= pack('V', strlen($str)) . pack('V', $offset);
        $o_blob .= $str . "\0";
        $offset += strlen($str) + 1;
    }
    $t_table = '';
    $t_blob = '';
    foreach ($translations as $str) {
        $t_table .= pack('V', strlen($str)) . pack('V', $offset);
        $t_blob .= $str . "\0";
        $offset += strlen($str) + 1;
    }

    $buf = pack('V', 0x950412de)                 // magic
        . pack('V', 0)                           // revision
        . pack('V', $n)                          // number of strings
        . pack('V', $originals_table_offset)     // offset of originals table
        . pack('V', $translations_table_offset)  // offset of translations table
        . pack('V', 0)                           // hash table size (no hash table)
        . pack('V', $translations_table_offset + $n * 8) // hash table offset: where the strings start, as GNU msgfmt writes it when there is no hash table (the legacy POMO reader needs it)
        . $o_table . $t_table . $o_blob . $t_blob;

    if (file_put_contents($mo_path, $buf) === false) {
        return false;
    }
    fluentor_forget_translation_file_list($mo_path);
    return true;
}

/**
 * Make WordPress notice a translation file Fluentor just wrote.
 *
 * WordPress keeps the list of .mo/.l10n.php files in each languages folder in
 * the "translation_files" object-cache group for an hour, and only clears it
 * after a language pack update. With a persistent object cache (Redis,
 * Memcached) a file created in wp-content/languages/plugins is therefore
 * invisible until the hour runs out, and the plugin's bundled file, or no
 * translation at all, is used instead. A compiled .l10n.php is also included
 * through OPcache, so its cached opcodes must be dropped too.
 *
 * @param string $path Absolute path of the written file.
 * @return void
 */
function fluentor_forget_translation_file_list($path)
{
    $path = (string) $path;
    if ($path === '') {
        return;
    }

    if (function_exists('wp_cache_delete')) {
        $dirs = [dirname($path)];
        if (defined('WP_LANG_DIR')) {
            $dirs[] = WP_LANG_DIR . '/plugins';
            $dirs[] = WP_LANG_DIR . '/themes';
            $dirs[] = WP_LANG_DIR;
        }
        foreach (array_unique($dirs) as $dir) {
            // Same key as WP_Textdomain_Registry::get_language_files_from_path().
            wp_cache_delete(md5(rtrim($dir, '/') . '/'), 'translation_files');
        }
    }

    if (substr($path, -4) === '.php' && function_exists('opcache_invalidate')) {
        opcache_invalidate($path, true);
    }
}

/**
 * Compile PO file to JSON translation format (wp_set_script_translations / Jed format).
 */
function fluentor_compile_json_file($po_path, $json_path, $domain = '')
{
    if (!file_exists($po_path)) return false;
    $catalog = fluentor_parse_po_content(file_get_contents($po_path));
    $content = file_get_contents($po_path);
    $headers = fluentor_parse_po_headers($content);
    if ($domain === '') $domain = basename($po_path, '.po');

    $locale_data = ['' => []];
    $locale_data['']['domain'] = $domain;
    $locale_data['']['lang'] = isset($headers['Language']) ? $headers['Language'] : '';
    $locale_data['']['plural-forms'] = isset($headers['Plural-Forms']) ? $headers['Plural-Forms'] : 'nplurals=2; plural=(n != 1);';

    foreach ($catalog as $entry) {
        $key = isset($entry['msgid']) ? (string) $entry['msgid'] : '';
        if ($key === '') continue;
        // Keep the JSON copy consistent with the compiled MO.
        if (!empty($entry['is_fuzzy']) && !fluentor_compile_include_fuzzy()) continue;
        // Jed keys context strings as "context\u0004msgid", like the .mo.
        $context = isset($entry['msgctxt']) ? (string) $entry['msgctxt'] : '';
        if ($context !== '') {
            $key = $context . "\4" . $key;
        }
        $ip = isset($entry['msgid_plural']) ? (string) $entry['msgid_plural'] : '';
        $s = isset($entry['msgstr']) ? (string) $entry['msgstr'] : '';
        $sp = isset($entry['msgstr_plural']) && is_array($entry['msgstr_plural']) ? $entry['msgstr_plural'] : [];
        if ($ip !== '') {
            $val = fluentor_get_po_entry_plural_forms($entry, fluentor_get_po_nplurals($headers['Plural-Forms'] ?? ''));
            // Untranslated: leave it out so the script shows the source text
            // (an empty translation would render as blank text).
            if (empty($val)) continue;
            $locale_data[$key] = $val;
        } else {
            if (trim($s) === '') continue;
            $locale_data[$key] = [$s];
        }
    }

    $output = ['translation-revision-date' => date_i18n('Y-m-d H:iO'), 'generator' => 'Fluentor', 'domain' => $domain, 'locale_data' => [$domain => $locale_data]];
    return file_put_contents($json_path, json_encode($output, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)) !== false;
}

/**
 * Compile PO to .l10n.php (performant translation file, WP 6.5+).
 *
 * Writes WordPress's own format (what WP_Translation_File_PHP reads and what
 * language packs ship): lowercase header keys plus a "messages" map whose keys
 * are "context\4msgid" (context optional; plurals are keyed by the singular
 * msgid) and whose plural values are the forms joined by "\0". Untranslated
 * entries are left out so they fall back to the source text.
 *
 * Earlier versions wrote the Jed/JSON "locale_data" structure here. WordPress
 * loads a .l10n.php in preference to the .mo and found no "messages" in it, so
 * the whole text domain lost its translations (WooCommerce stayed in English
 * after saving its catalog in the editor).
 */
function fluentor_compile_php_file($po_path, $php_path, $domain = '')
{
    if (!file_exists($po_path)) return false;
    $content = file_get_contents($po_path);
    $catalog = fluentor_parse_po_content($content);
    $headers = function_exists('fluentor_parse_po_headers') ? fluentor_parse_po_headers($content) : [];

    $messages = [];
    foreach ($catalog as $entry) {
        $msgid = isset($entry['msgid']) ? (string) $entry['msgid'] : '';
        if ($msgid === '') continue;
        // WordPress 6.5+ prefers this file over the .mo, so it must carry the same
        // entries as the compiled MO (see fluentor_compile_include_fuzzy()).
        if (!empty($entry['is_fuzzy']) && !fluentor_compile_include_fuzzy()) continue;

        $context = isset($entry['msgctxt']) ? (string) $entry['msgctxt'] : '';
        $prefix = $context !== '' ? $context . "\4" : '';
        $msgid_plural = isset($entry['msgid_plural']) ? (string) $entry['msgid_plural'] : '';

        if ($msgid_plural !== '') {
            $values = fluentor_get_po_entry_plural_forms($entry, fluentor_get_po_nplurals($headers['Plural-Forms'] ?? ''));
            if (empty($values)) continue;
            // Plural entries are keyed by the singular alone (as in WordPress's
            // own .l10n.php files); the forms are joined by "\0".
            $messages[$prefix . $msgid] = implode("\0", $values);
        } else {
            $msgstr = isset($entry['msgstr']) ? (string) $entry['msgstr'] : '';
            if (trim($msgstr) === '') continue;
            // A plural entry with the same singular wins (it also answers the
            // singular lookup); WordPress's own exporter keeps the plural.
            if (isset($messages[$prefix . $msgid]) && strpos($messages[$prefix . $msgid], "\0") !== false) continue;
            $messages[$prefix . $msgid] = $msgstr;
        }
    }

    $data = [];
    foreach ($headers as $header => $value) {
        $data[strtolower((string) $header)] = (string) $value;
    }
    if (!isset($data['plural-forms'])) {
        $data['plural-forms'] = 'nplurals=2; plural=(n != 1);';
    }
    if ($domain !== '') {
        $data['x-domain'] = $domain;
    }
    $data['messages'] = $messages;

    $php = "<?php\n// Generated by Fluentor\nreturn " . var_export($data, true) . ";\n"; // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- var_export() generates a .l10n.php data file, not debug output.
    if (file_put_contents($php_path, $php) === false) {
        return false;
    }
    fluentor_forget_translation_file_list($php_path);
    return true;
}

/**
 * AJAX handler: batch compile MO and/or JSON for a project locale.
 */

// === fluentor_import_public_translation_catalog ===
function fluentor_import_public_translation_catalog($project_type, $project_slug, $locale, array $project = [], $target_po_path = '')
{
    if ($project_slug === '' || $locale === '') {
        return ['success' => false, 'catalog' => [], 'message' => __('A project and locale are required before importing a public translation.', 'fluentor')];
    }
    $fluentor_import_result = fluentor_try_import_public_translation($project_type, $project_slug, $locale);
    if ($fluentor_import_result['error'] !== '') {
        return ['success' => false, 'catalog' => [], 'message' => $fluentor_import_result['error']];
    }
    $catalog = $fluentor_import_result['catalog'];
    if (empty($catalog)) {
        return ['success' => false, 'catalog' => [], 'message' => __('No public translation package could be imported for this locale.', 'fluentor')];
    }
    $po_path = $target_po_path !== '' ? $target_po_path : fluentor_get_translation_override_path($project_type, $project_slug, $locale);
    $po_dir = dirname($po_path);
    if (!is_dir($po_dir) && !wp_mkdir_p($po_dir)) {
        return ['success' => false, 'catalog' => [], 'message' => __('The target directory for the translation file could not be created.', 'fluentor')];
    }
    if (file_put_contents($po_path, fluentor_build_po_content($catalog, $project, $locale)) === false) {
        return ['success' => false, 'catalog' => [], 'message' => __('The public translation file could not be written to disk.', 'fluentor')];
    }
    if (!fluentor_compile_mo_file($po_path, preg_replace('/\.po$/i', '.mo', $po_path))) {
        return ['success' => false, 'catalog' => [], 'message' => __('The public translation file was saved, but the .mo file could not be compiled.', 'fluentor')];
    }
    return ['success' => true, 'catalog' => $catalog, 'message' => __('Public translation imported successfully.', 'fluentor')];
}

/**
 * The installed version of a plugin/theme project.
 *
 * @param string $project_type 'plugin'|'theme'.
 * @param array  $project      Project definition (needs 'path'/'slug').
 * @return string
 */
function fluentor_get_project_version($project_type, array $project = [])
{
    $version = '';
    if ($project_type === 'plugin' && !empty($project['path'])) {
        $fluentor_pd = get_plugin_data($project['path'], false, false);
        $version = !empty($fluentor_pd['Version']) ? (string) $fluentor_pd['Version'] : '';
    } elseif ($project_type === 'theme') {
        $fluentor_slug = isset($project['slug']) ? $project['slug'] : '';
        if ($fluentor_slug !== '') {
            $fluentor_theme = wp_get_theme($fluentor_slug);
            if ($fluentor_theme->exists()) {
                $version = (string) $fluentor_theme->get('Version');
            }
        }
    }
    return $version;
}

/**
 * Locate the official WordPress.org translation-pack ZIP for a project + locale.
 *
 * These packs contain the .mo AND the script-translation JSON files (the files
 * that translate JS/block strings). Only projects hosted on WordPress.org have
 * one — premium plugins/themes (e.g. Woodmart) return '' and must use
 * fluentor_compile_script_translations() instead.
 *
 * @param string $project_type 'plugin'|'theme'.
 * @param array  $project      Project definition.
 * @param string $locale       Locale (e.g. bg_BG).
 * @return string Pack ZIP URL, or '' when unavailable.
 */
function fluentor_get_official_translation_pack_url($project_type, array $project = [], $locale = '')
{
    if (!in_array($project_type, ['plugin', 'theme'], true) || $locale === '' || empty($project)) {
        return '';
    }
    $fluentor_slug = isset($project['slug']) ? $project['slug'] : '';
    $fluentor_version = fluentor_get_project_version($project_type, $project);
    if ($fluentor_slug === '' || $fluentor_version === '') {
        return '';
    }
    $fluentor_api = add_query_arg(
        ['slug' => $fluentor_slug, 'version' => $fluentor_version],
        'https://api.wordpress.org/translations/' . ($project_type === 'plugin' ? 'plugins' : 'themes') . '/1.0/'
    );
    $fluentor_r = wp_remote_get($fluentor_api, ['timeout' => 20]);
    if (is_wp_error($fluentor_r)) {
        return '';
    }
    $fluentor_body = json_decode(wp_remote_retrieve_body($fluentor_r), true);
    if (empty($fluentor_body['translations']) || !is_array($fluentor_body['translations'])) {
        return '';
    }
    $fluentor_wanted = strtolower($locale);
    $fluentor_base = substr($fluentor_wanted, 0, 2);
    $fluentor_fallback = '';
    foreach ($fluentor_body['translations'] as $fluentor_t) {
        $fluentor_lang = isset($fluentor_t['language']) ? strtolower($fluentor_t['language']) : '';
        $fluentor_pkg = isset($fluentor_t['package']) ? (string) $fluentor_t['package'] : '';
        if ($fluentor_pkg === '') {
            continue;
        }
        if ($fluentor_lang === $fluentor_wanted) {
            return $fluentor_pkg;
        }
        if ($fluentor_fallback === '' && $fluentor_base !== '' && strpos($fluentor_lang, $fluentor_base) === 0) {
            $fluentor_fallback = $fluentor_pkg;
        }
    }
    return $fluentor_fallback;
}

/**
 * Extract a ZIP into a directory with a traversal guard (ZipArchive).
 *
 * @param string $zip_path    Absolute path to the ZIP file.
 * @param string $target_dir  Absolute directory to extract into.
 * @return array ['success'=>bool, 'files'=>string[], 'message'=>string]
 */
function fluentor_extract_translation_pack_zip($zip_path, $target_dir)
{
    if (!class_exists('ZipArchive')) {
        return ['success' => false, 'files' => [], 'message' => __('The PHP ZipArchive extension is required to install translation packs.', 'fluentor')];
    }
    if (!is_dir($target_dir) && !wp_mkdir_p($target_dir)) {
        return ['success' => false, 'files' => [], 'message' => __('The temporary directory could not be created.', 'fluentor')];
    }
    $fluentor_zip = new ZipArchive();
    if ($fluentor_zip->open($zip_path) !== true) {
        return ['success' => false, 'files' => [], 'message' => __('The translation pack could not be opened.', 'fluentor')];
    }
    $fluentor_files = [];
    for ($fluentor_i = 0; $fluentor_i < $fluentor_zip->numFiles; $fluentor_i++) {
        $fluentor_name = $fluentor_zip->getNameIndex($fluentor_i);
        if ($fluentor_name === false || $fluentor_name === '') {
            continue;
        }
        // Path-traversal guard: reject absolute paths or any '..'.
        if (strpos($fluentor_name, '..') !== false || strpos($fluentor_name, '/') === 0 || preg_match('#^[A-Za-z]:/#', $fluentor_name)) {
            continue;
        }
        if (substr($fluentor_name, -1) === '/') {
            continue; // directory entry
        }
        $fluentor_zip->extractTo($target_dir, $fluentor_name);
        $fluentor_files[] = $target_dir . '/' . $fluentor_name;
    }
    $fluentor_zip->close();
    return ['success' => true, 'files' => $fluentor_files, 'message' => ''];
}

/**
 * Copy the script-translation files of a downloaded official pack into the
 * Fluentor JS store, and — when the premium locations capability is available —
 * into the WordPress language directory so they load natively.
 *
 * Only the "{domain}-{locale}-*.json" (and "-*.l10n.php") files are taken; the
 * pack's .po/.mo are ignored so Fluentor-managed translations are never
 * clobbered.
 *
 * @param string $project_type 'plugin'|'theme'.
 * @param array  $project      Project definition.
 * @param string $locale       Locale.
 * @param array  $pack_files   Absolute paths of extracted pack files.
 * @return array ['installed'=>int, 'files'=>string[], 'message'=>string]
 */
function fluentor_store_script_translation_files($project_type, array $project = [], $locale = '', array $pack_files = [])
{
    $fluentor_domain = fluentor_get_project_textdomain($project_type, $project);
    $fluentor_prefix = $fluentor_domain . '-' . $locale . '-';
    $fluentor_written = [];

    $fluentor_store = fluentor_get_script_translation_store_dir();
    if (!is_dir($fluentor_store) && !wp_mkdir_p($fluentor_store)) {
        return ['installed' => 0, 'files' => [], 'message' => __('The script translation store could not be created.', 'fluentor')];
    }

    $fluentor_system_dir = '';
    if (fluentor_translation_locations_active() && in_array($project_type, ['plugin', 'theme'], true)) {
        $fluentor_wp_lang = defined('WP_LANG_DIR') && WP_LANG_DIR !== '' ? WP_LANG_DIR : WP_CONTENT_DIR . '/languages';
        $fluentor_system_dir = trailingslashit($fluentor_wp_lang) . ($project_type === 'plugin' ? 'plugins' : 'themes');
        if (!is_dir($fluentor_system_dir) && !wp_mkdir_p($fluentor_system_dir)) {
            $fluentor_system_dir = '';
        }
    }

    foreach ($pack_files as $fluentor_pf) {
        $fluentor_base = basename($fluentor_pf);
        if (strpos($fluentor_base, $fluentor_prefix) !== 0) {
            continue;
        }
        if (!preg_match('/\.(json|l10n\.php)$/i', $fluentor_base)) {
            continue;
        }
        $fluentor_content = file_get_contents($fluentor_pf);
        if ($fluentor_content === false) {
            continue;
        }
        $fluentor_targets = [trailingslashit($fluentor_store) . $fluentor_base];
        if ($fluentor_system_dir !== '') {
            $fluentor_targets[] = trailingslashit($fluentor_system_dir) . $fluentor_base;
        }
        foreach ($fluentor_targets as $fluentor_tgt) {
            if (file_put_contents($fluentor_tgt, $fluentor_content) !== false) {
                $fluentor_written[$fluentor_tgt] = true;
            }
        }
    }

    return [
        'installed' => count($fluentor_written),
        'files' => array_keys($fluentor_written),
        'message' => '',
    ];
}

/**
 * Install official script translations for a project + locale.
 *
 * Downloads the WordPress.org translation pack and keeps only its script
 * translation files (the ones that translate JS/block strings).
 *
 * @param string $project_type 'plugin'|'theme'.
 * @param array  $project      Project definition.
 * @param string $locale       Locale.
 * @return array ['installed'=>int, 'files'=>string[], 'message'=>string]
 */
function fluentor_install_official_script_translations($project_type, array $project = [], $locale = '')
{
    if ($locale === '' || empty($project)) {
        return ['installed' => 0, 'files' => [], 'message' => __('A project and locale are required.', 'fluentor')];
    }
    $fluentor_url = fluentor_get_official_translation_pack_url($project_type, $project, $locale);
    if ($fluentor_url === '') {
        return [
            'installed' => 0,
            'files' => [],
            /* translators: %s: project name */
            'message' => sprintf(__('No official translation pack exists on WordPress.org for %s (premium plugins and themes are not listed there). Use “Compile JS translations” instead.', 'fluentor'), isset($project['name']) ? $project['name'] : ''),
        ];
    }

    $fluentor_r = wp_remote_get($fluentor_url, ['timeout' => 60]);
    if (is_wp_error($fluentor_r) || (int) wp_remote_retrieve_response_code($fluentor_r) !== 200) {
        return ['installed' => 0, 'files' => [], 'message' => __('The official translation pack could not be downloaded.', 'fluentor')];
    }

    $fluentor_upload = wp_upload_dir();
    $fluentor_work = trailingslashit($fluentor_upload['path']) . 'fluentor-pack-' . uniqid();
    if (!is_dir($fluentor_work) && !wp_mkdir_p($fluentor_work)) {
        return ['installed' => 0, 'files' => [], 'message' => __('A temporary directory could not be created for the pack.', 'fluentor')];
    }

    $fluentor_zip = trailingslashit($fluentor_work) . 'pack.zip';
    file_put_contents($fluentor_zip, wp_remote_retrieve_body($fluentor_r));
    $fluentor_extract = trailingslashit($fluentor_work) . 'x';
    $fluentor_res = fluentor_extract_translation_pack_zip($fluentor_zip, $fluentor_extract);

    $fluentor_result = ['installed' => 0, 'files' => [], 'message' => ''];
    if ($fluentor_res['success']) {
        $fluentor_result = fluentor_store_script_translation_files($project_type, $project, $locale, $fluentor_res['files']);
    } else {
        $fluentor_result['message'] = $fluentor_res['message'];
    }

    // Cleanup the working directory.
    if (is_dir($fluentor_work)) {
        $fluentor_it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fluentor_work, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($fluentor_it as $fluentor_fi) {
            if ($fluentor_fi->isDir()) {
                @rmdir($fluentor_fi->getPathname());
            } else {
                @unlink($fluentor_fi->getPathname());
            }
        }
        @rmdir($fluentor_work);
    }

    if ($fluentor_result['installed'] === 0 && $fluentor_result['message'] === '') {
        $fluentor_result['message'] = __('The pack was downloaded but contained no script translation files for this locale.', 'fluentor');
    }
    return $fluentor_result;
}

/**
 * Normalise a registered script src into the project-relative path WordPress
 * hashes when looking up script translations ({domain}-{locale}-{md5}.json).
 *
 * @param string $src          Registered script source URL/path.
 * @param string $project_type 'plugin'|'theme'.
 * @param array  $project      Project definition.
 * @return string
 */
function fluentor_script_src_relative($src, $project_type, array $project = [])
{
    $fluentor_src = wp_normalize_path((string) $src);
    if ($fluentor_src === '') {
        return '';
    }
    // Drop scheme + host.
    $fluentor_src = preg_replace('#^https?://[^/]+/#', '/', $fluentor_src);
    // Drop a leading wp-content prefix if present.
    $fluentor_content = wp_normalize_path(WP_CONTENT_DIR);
    if ($fluentor_content !== '' && strpos($fluentor_src, $fluentor_content) === 0) {
        $fluentor_src = substr($fluentor_src, strlen($fluentor_content));
    }

    $fluentor_root = '';
    if ($project_type === 'plugin' && !empty($project['path'])) {
        $fluentor_root = wp_normalize_path(dirname($project['path']));
    } elseif ($project_type === 'theme' && !empty($project['path'])) {
        $fluentor_root = wp_normalize_path(rtrim($project['path'], '/'));
    }

    if ($fluentor_root !== '' && strpos($fluentor_src, $fluentor_root) === 0) {
        $fluentor_rel = trim(substr($fluentor_src, strlen($fluentor_root)), '/');
        if ($fluentor_rel !== '') {
            return $fluentor_rel;
        }
    }
    // Fallback: strip the project slug segment (plugins/foo/... or /foo/...).
    $fluentor_slug = isset($project['slug']) ? $project['slug'] : '';
    if ($fluentor_slug !== '') {
        $fluentor_pos = strpos($fluentor_src, '/' . $fluentor_slug . '/');
        if (false !== $fluentor_pos) {
            $fluentor_rel = trim(substr($fluentor_src, $fluentor_pos + strlen($fluentor_slug) + 2), '/');
            if ($fluentor_rel !== '') {
                return $fluentor_rel;
            }
        }
    }
    // Bare relative path (no leading slash).
    $fluentor_src = ltrim($fluentor_src, '/');
    if ($fluentor_src !== '' && strpos($fluentor_src, '/') !== false) {
        return $fluentor_src;
    }
    return '';
}

/**
 * Scan a plugin/theme for script translations it registers, so Fluentor can
 * compile the matching {domain}-{locale}-{md5}.json files from a catalog.
 *
 * Returns one item per wp_set_script_translations() call whose script handle
 * could be resolved to a project-relative src.
 *
 * @param string $project_type 'plugin'|'theme'.
 * @param array  $project      Project definition.
 * @return array List of ['handle','domain','relative'].
 */
function fluentor_scan_project_script_translations($project_type, array $project = [])
{
    $fluentor_root = '';
    if ($project_type === 'plugin' && !empty($project['path'])) {
        $fluentor_root = dirname($project['path']);
    } elseif ($project_type === 'theme' && !empty($project['path'])) {
        $fluentor_root = rtrim($project['path'], '/');
    }
    if ($fluentor_root === '' || !is_dir($fluentor_root)) {
        return [];
    }

    // Collect PHP files (bounded scan).
    $fluentor_php_files = [];
    try {
        $fluentor_rii = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fluentor_root, FilesystemIterator::SKIP_DOTS));
        $fluentor_count = 0;
        foreach ($fluentor_rii as $fluentor_fi) {
            if ($fluentor_fi->isDir() || strtolower($fluentor_fi->getExtension()) !== 'php') {
                continue;
            }
            $fluentor_php_files[] = $fluentor_fi->getPathname();
            if (++$fluentor_count >= 300) {
                break;
            }
        }
    } catch (Exception $fluentor_e) {
        return [];
    }
    if (empty($fluentor_php_files)) {
        return [];
    }

    // handle -> domain from wp_set_script_translations().
    $fluentor_handles = [];
    foreach ($fluentor_php_files as $fluentor_f) {
        $fluentor_content = @file_get_contents($fluentor_f);
        if ($fluentor_content === false) {
            continue;
        }
        if (preg_match_all('/wp_set_script_translations\s*\(\s*[\'"]([^\'"]+)[\'"]\s*,\s*[\'"]([^\'"]+)[\'"]/', $fluentor_content, $fluentor_m, PREG_SET_ORDER)) {
            foreach ($fluentor_m as $fluentor_mm) {
                if (!isset($fluentor_handles[$fluentor_mm[1]])) {
                    $fluentor_handles[$fluentor_mm[1]] = $fluentor_mm[2];
                }
            }
        }
    }
    if (empty($fluentor_handles)) {
        return [];
    }

    // Resolve each handle's src (wp_register_script / wp_enqueue_script). The
    // src is often an expression (e.g. plugins_url( 'assets/js/ui.js', __FILE__ )),
    // so we read the whole balanced call and pick the first quoted *.js token.
    $fluentor_items = [];
    $fluentor_seen = [];
    foreach ($fluentor_php_files as $fluentor_f) {
        $fluentor_content = @file_get_contents($fluentor_f);
        if ($fluentor_content === false) {
            continue;
        }
        foreach (['wp_register_script(', 'wp_enqueue_script('] as $fluentor_needle) {
            $fluentor_start = 0;
            while (($fluentor_p = strpos($fluentor_content, $fluentor_needle, $fluentor_start)) !== false) {
                $fluentor_start = $fluentor_p + 1;
                $fluentor_inner = fluentor_php_call_inner_args($fluentor_content, $fluentor_p + strlen($fluentor_needle) - 1);
                if ($fluentor_inner === null) {
                    continue;
                }
                if (!preg_match('/^\s*[\'"]([^\'"]+)[\'"]/', $fluentor_inner, $fluentor_m1)) {
                    continue;
                }
                $fluentor_handle = $fluentor_m1[1];
                if (!isset($fluentor_handles[$fluentor_handle]) || isset($fluentor_seen[$fluentor_handle])) {
                    continue;
                }
                $fluentor_rest = substr($fluentor_inner, strlen($fluentor_m1[0]));
                if (!preg_match('/[\'"]([^\'"]*\.js[^\'"]*)[\'"]/', $fluentor_rest, $fluentor_msrc)) {
                    continue;
                }
                $fluentor_rel = fluentor_script_src_relative($fluentor_msrc[1], $project_type, $project);
                if ($fluentor_rel === '') {
                    continue;
                }
                $fluentor_items[] = [
                    'handle' => $fluentor_handle,
                    'domain' => $fluentor_handles[$fluentor_handle],
                    'relative' => $fluentor_rel,
                ];
                $fluentor_seen[$fluentor_handle] = true;
            }
        }
    }
    return $fluentor_items;
}

/**
 * Read the inner text of a PHP function call given the position of its opening
 * parenthesis, respecting nested parentheses.
 *
 * @param string $content PHP source.
 * @param int    $open    Offset of the '(' character.
 * @return string|null Inner argument text (between the parens), or null.
 */
function fluentor_php_call_inner_args($content, $open)
{
    $fluentor_depth = 0;
    $fluentor_len = strlen($content);
    $fluentor_out = '';
    for ($fluentor_i = $open; $fluentor_i < $fluentor_len; $fluentor_i++) {
        $fluentor_ch = $content[$fluentor_i];
        if ($fluentor_ch === '(') {
            $fluentor_depth++;
            if ($fluentor_depth === 1) {
                continue;
            }
        } elseif ($fluentor_ch === ')') {
            $fluentor_depth--;
            if ($fluentor_depth === 0) {
                return $fluentor_out;
            }
        }
        if ($fluentor_depth >= 1) {
            $fluentor_out .= $fluentor_ch;
        }
    }
    return null;
}

/**
 * Build the JSON body WordPress expects for a script translation file.
 *
 * @param array  $catalog PO catalog entries.
 * @param string $domain  Text domain.
 * @param string $locale  Locale.
 * @return string JSON.
 */
function fluentor_build_script_translation_json(array $catalog, $domain, $locale)
{
    $fluentor_plural = 'nplurals=2; plural=(n != 1);';
    $fluentor_messages = [];
    foreach ($catalog as $fluentor_e) {
        $fluentor_mid = isset($fluentor_e['msgid']) ? (string) $fluentor_e['msgid'] : '';
        if ($fluentor_mid === '') {
            // Header entry — look for Plural-Forms.
            if (!empty($fluentor_e['comments']) && is_array($fluentor_e['comments'])) {
                foreach ($fluentor_e['comments'] as $fluentor_c) {
                    if (strpos($fluentor_c, 'Plural-Forms:') === 0) {
                        $fluentor_plural = trim(substr($fluentor_c, 13));
                    }
                }
            }
            continue;
        }
        if (!empty($fluentor_e['is_fuzzy']) && !fluentor_compile_include_fuzzy()) {
            continue;
        }
        // Jed keys context strings as "context\u0004msgid" (JS _x()/_nx()).
        $fluentor_ctx = isset($fluentor_e['msgctxt']) ? (string) $fluentor_e['msgctxt'] : '';
        $fluentor_key = $fluentor_ctx !== '' ? $fluentor_ctx . "\4" . $fluentor_mid : $fluentor_mid;
        $fluentor_plural_id = isset($fluentor_e['msgid_plural']) ? (string) $fluentor_e['msgid_plural'] : '';
        if ($fluentor_plural_id !== '') {
            // All plural forms, in order (JS _n()/_nx()).
            $fluentor_forms = fluentor_get_po_entry_plural_forms($fluentor_e, fluentor_get_po_nplurals($fluentor_plural));
            if (empty($fluentor_forms)) {
                continue;
            }
            $fluentor_messages[$fluentor_key] = $fluentor_forms;
            continue;
        }
        $fluentor_mstr = isset($fluentor_e['msgstr']) ? (string) $fluentor_e['msgstr'] : '';
        if (trim($fluentor_mstr) === '') {
            continue;
        }
        $fluentor_messages[$fluentor_key] = [$fluentor_mstr];
    }

    $fluentor_payload = [
        'domain' => $domain,
        'locale_data' => [
            // The header lives under the "" key (Jed). "+" keeps every msgid as
            // its own key; array_merge() turned the header into keys 0/1 and
            // renumbered numeric msgids.
            'messages' => ['' => ['domain' => $domain, 'lang' => strtolower(substr($locale, 0, 2)), 'plural-forms' => $fluentor_plural]] + $fluentor_messages,
        ],
    ];
    return (string) wp_json_encode($fluentor_payload);
}

/**
 * Write the same script-translation JSON content under every output name a
 * project + locale may need, into the Fluentor JS store and (when the premium
 * locations capability is active) the WordPress language directory.
 *
 * @param string $domain    Text domain.
 * @param string $locale    Locale.
 * @param string $json_body JSON content.
 * @param array  $basenames File basenames to write (hash- and handle-based).
 * @return array ['installed'=>int, 'files'=>string[]]
 */
function fluentor_write_script_translation_files($project_type, $domain, $locale, $json_body, array $basenames)
{
    $fluentor_written = [];
    if ($domain === '' || $locale === '' || empty($basenames)) {
        return ['installed' => 0, 'files' => []];
    }
    $fluentor_store = fluentor_get_script_translation_store_dir();
    if (!is_dir($fluentor_store) && !wp_mkdir_p($fluentor_store)) {
        return ['installed' => 0, 'files' => []];
    }

    $fluentor_system_dir = '';
    if (fluentor_translation_locations_active() && in_array($project_type, ['plugin', 'theme'], true)) {
        $fluentor_wp_lang = defined('WP_LANG_DIR') && WP_LANG_DIR !== '' ? WP_LANG_DIR : WP_CONTENT_DIR . '/languages';
        $fluentor_system_dir = trailingslashit($fluentor_wp_lang) . ($project_type === 'plugin' ? 'plugins' : 'themes');
        if (!is_dir($fluentor_system_dir) && !wp_mkdir_p($fluentor_system_dir)) {
            $fluentor_system_dir = '';
        }
    }

    foreach ($basenames as $fluentor_base) {
        $fluentor_targets = [trailingslashit($fluentor_store) . $fluentor_base];
        if ($fluentor_system_dir !== '') {
            $fluentor_targets[] = trailingslashit($fluentor_system_dir) . $fluentor_base;
        }
        foreach ($fluentor_targets as $fluentor_tgt) {
            if (file_put_contents($fluentor_tgt, $json_body) !== false) {
                $fluentor_written[$fluentor_tgt] = true;
            }
        }
    }
    return ['installed' => count($fluentor_written), 'files' => array_keys($fluentor_written)];
}

/**
 * Compile script-translation JSON files from a project's own translated
 * catalog, for every script translation the project registers. Works for any
 * plugin/theme — including premium themes not on WordPress.org.
 *
 * @param string $project_type 'plugin'|'theme'.
 * @param array  $project      Project definition.
 * @param string $locale       Locale.
 * @param array  $catalog      Translated catalog for the locale.
 * @return array ['installed'=>int, 'targets'=>int, 'files'=>string[], 'message'=>string]
 */
/**
 * Return the built JavaScript files each catalog entry is used in, keyed by
 * "context\4msgid", from "#:" reference comments.
 *
 * The catalog's own references are used first; entries without any (the
 * pre-fix parser dropped reference comments on save) fall back to the
 * project's POT template, which plugins such as WooCommerce ship with
 * references to their built files (assets/client/blocks/checkout-frontend.js).
 *
 * @param array  $catalog      Parsed catalog entries.
 * @param string $project_type plugin|theme.
 * @param array  $project      Project definition.
 * @return array<string,string[]> Entry key => relative .js paths.
 */
function fluentor_get_catalog_script_references(array $catalog, $project_type, array $project)
{
    $extract = static function (array $entry) {
        $files = [];
        foreach ((array) ($entry['comments'] ?? []) as $comment) {
            if (strpos((string) $comment, '#:') !== 0) {
                continue;
            }
            foreach (preg_split('/\s+/', trim(substr((string) $comment, 2))) as $ref) {
                $path = preg_replace('/:\d+$/', '', (string) $ref);
                if ($path !== '' && preg_match('/\.js$/i', $path)) {
                    // WordPress hashes the non-minified path.
                    $files[] = ltrim(preg_replace('/\.min\.js$/i', '.js', $path), './');
                }
            }
        }
        return array_values(array_unique($files));
    };
    $entry_key = static function (array $entry) {
        $context = isset($entry['msgctxt']) ? (string) $entry['msgctxt'] : '';
        return ($context !== '' ? $context . "\4" : '') . (string) ($entry['msgid'] ?? '');
    };

    $references = [];
    foreach ($catalog as $entry) {
        $files = $extract($entry);
        if (!empty($files)) {
            $references[$entry_key($entry)] = $files;
        }
    }

    $template = function_exists('fluentor_get_translation_template_path') ? fluentor_get_translation_template_path($project_type, (string) ($project['slug'] ?? ''), $project) : '';
    if ($template !== '' && is_readable($template)) {
        foreach (fluentor_parse_po_content((string) file_get_contents($template)) as $entry) {
            $key = $entry_key($entry);
            if (isset($references[$key])) {
                continue;
            }
            $files = $extract($entry);
            if (!empty($files)) {
                $references[$key] = $files;
            }
        }
    }

    return $references;
}

/**
 * Build one script-translation JSON per built JavaScript file, containing
 * only the strings that file uses (what `wp i18n make-json` produces).
 *
 * WordPress looks a script's translations up as
 * {domain}-{locale}-{md5(relative path)}.json, so no script handles are
 * needed — unlike the handle scan, this works for plugins that register their
 * scripts dynamically (WooCommerce blocks).
 *
 * @param array  $catalog      Parsed catalog entries.
 * @param string $project_type plugin|theme.
 * @param array  $project      Project definition.
 * @param string $locale       Locale.
 * @return array<string,string> File basename => JSON body.
 */
function fluentor_build_reference_script_translations(array $catalog, $project_type, array $project, $locale)
{
    $references = fluentor_get_catalog_script_references($catalog, $project_type, $project);
    if (empty($references)) {
        return [];
    }
    $domain = fluentor_get_project_textdomain($project_type, $project);

    $by_file = [];
    foreach ($catalog as $entry) {
        $context = isset($entry['msgctxt']) ? (string) $entry['msgctxt'] : '';
        $key = ($context !== '' ? $context . "\4" : '') . (string) ($entry['msgid'] ?? '');
        if (!isset($references[$key])) {
            continue;
        }
        foreach ($references[$key] as $file) {
            $by_file[$file][] = $entry;
        }
    }

    $files = [];
    foreach ($by_file as $relative => $entries) {
        $json = fluentor_build_script_translation_json($entries, $domain, $locale);
        $decoded = json_decode($json, true);
        // Only the header: nothing translated for this script.
        if (!is_array($decoded) || count((array) ($decoded['locale_data']['messages'] ?? [])) <= 1) {
            continue;
        }
        $files[$domain . '-' . $locale . '-' . md5($relative) . '.json'] = $json;
    }

    return $files;
}

/**
 * Write reference-based script translations for a project + locale.
 *
 * @param string $project_type plugin|theme.
 * @param array  $project      Project definition.
 * @param string $locale       Locale.
 * @param array  $catalog      Parsed catalog entries.
 * @return array{installed:int,scripts:int,files:string[]}
 */
function fluentor_write_reference_script_translations($project_type, array $project, $locale, array $catalog)
{
    $files = fluentor_build_reference_script_translations($catalog, $project_type, $project, $locale);
    $domain = fluentor_get_project_textdomain($project_type, $project);
    $wp_lang = defined('WP_LANG_DIR') && WP_LANG_DIR !== '' ? WP_LANG_DIR : WP_CONTENT_DIR . '/languages';
    $site_dir = trailingslashit($wp_lang) . ($project_type === 'plugin' ? 'plugins' : 'themes');
    $written = [];
    foreach ($files as $basename => $json) {
        // Merge over the site's own file for this script (the language pack's,
        // or the previous compile): the pack and the bundled template map some
        // strings to files differently, so replacing it would drop translations.
        // The catalog's strings win; everything else in the site file is kept.
        $site_file = trailingslashit($site_dir) . $basename;
        if (is_readable($site_file)) {
            $site = json_decode((string) file_get_contents($site_file), true);
            $ours = json_decode($json, true);
            $site_messages = is_array($site['locale_data']['messages'] ?? null) ? $site['locale_data']['messages'] : [];
            $our_messages = is_array($ours['locale_data']['messages'] ?? null) ? $ours['locale_data']['messages'] : [];
            if (!empty($site_messages) && !empty($our_messages)) {
                $header = $our_messages[''] ?? ($site_messages[''] ?? []);
                unset($site_messages[''], $our_messages['']);
                $ours['locale_data']['messages'] = ['' => $header] + array_merge($site_messages, $our_messages);
                $json = (string) wp_json_encode($ours);
            }
        }
        $result = fluentor_write_script_translation_files($project_type, $domain, $locale, $json, [$basename]);
        foreach ($result['files'] as $file) {
            $written[$file] = true;
        }
    }
    return ['installed' => count($written), 'scripts' => count($files), 'files' => array_keys($written)];
}

function fluentor_compile_script_translations($project_type, array $project = [], $locale = '', array $catalog = [])
{
    if ($locale === '' || empty($project)) {
        return ['installed' => 0, 'targets' => 0, 'files' => [], 'message' => __('A project and locale are required.', 'fluentor')];
    }

    // Preferred: one file per built script, mapped through the catalog's (or
    // template's) references. Works without knowing any script handle.
    $fluentor_by_reference = fluentor_write_reference_script_translations($project_type, $project, $locale, $catalog);
    if ($fluentor_by_reference['installed'] > 0) {
        return [
            'installed' => $fluentor_by_reference['installed'],
            'targets' => $fluentor_by_reference['scripts'],
            'files' => $fluentor_by_reference['files'],
            /* translators: 1: number of files written, 2: number of JavaScript files */
            'message' => sprintf(__('Compiled %1$d script translation file(s) for %2$d JavaScript file(s).', 'fluentor'), $fluentor_by_reference['installed'], $fluentor_by_reference['scripts']),
        ];
    }

    $fluentor_targets = fluentor_scan_project_script_translations($project_type, $project);
    if (empty($fluentor_targets)) {
        return [
            'installed' => 0,
            'targets' => 0,
            'files' => [],
            'message' => __('No script translations (wp_set_script_translations) were found in this project. Its JavaScript strings are likely served from its bundled language files — make sure WordPress loads the theme/plugin MO in every context.', 'fluentor'),
        ];
    }

    $fluentor_domain = fluentor_get_project_textdomain($project_type, $project);
    $fluentor_json = fluentor_build_script_translation_json($catalog, $fluentor_domain, $locale);
    $fluentor_written = [];
    $fluentor_total = 0;

    foreach ($fluentor_targets as $fluentor_t) {
        $fluentor_dom = !empty($fluentor_t['domain']) ? $fluentor_t['domain'] : $fluentor_domain;
        $fluentor_prefix = $fluentor_dom . '-' . $locale . '-';
        $fluentor_basenames = [
            $fluentor_prefix . md5($fluentor_t['relative']) . '.json',
            $fluentor_prefix . $fluentor_t['handle'] . '.json',
        ];
        $fluentor_res = fluentor_write_script_translation_files($project_type, $fluentor_dom, $locale, $fluentor_json, $fluentor_basenames);
        $fluentor_total += count($fluentor_basenames);
        foreach ($fluentor_res['files'] as $fluentor_wf) {
            $fluentor_written[$fluentor_wf] = true;
        }
    }

    return [
        'installed' => count($fluentor_written),
        'targets' => count($fluentor_targets),
        'files' => array_keys($fluentor_written),
        /* translators: 1: number of files written, 2: number of registered JS handles */
        'message' => sprintf(__('Compiled %1$d script translation file(s) for %2$d JavaScript handle(s).', 'fluentor'), count($fluentor_written), count($fluentor_targets)),
    ];
}

/**
 * Installed script-translation files for a project + locale (store + system).
 *
 * @param string $project_type 'plugin'|'theme'.
 * @param array  $project      Project definition.
 * @param string $locale       Locale.
 * @return string[] basename => absolute path
 */
function fluentor_get_installed_script_translation_files($project_type, array $project = [], $locale = '')
{
    $fluentor_domain = fluentor_get_project_textdomain($project_type, $project);
    if ($fluentor_domain === '' || $locale === '') {
        return [];
    }
    $fluentor_prefix = $fluentor_domain . '-' . $locale . '-';
    $fluentor_found = [];

    $fluentor_store = fluentor_get_script_translation_store_dir();
    if (is_dir($fluentor_store)) {
        foreach (glob($fluentor_store . '/' . $fluentor_prefix . '*.json') ?: [] as $fluentor_f) {
            $fluentor_found[basename($fluentor_f)] = $fluentor_f;
        }
    }
    if (fluentor_translation_locations_active()) {
        $fluentor_wp_lang = defined('WP_LANG_DIR') && WP_LANG_DIR !== '' ? WP_LANG_DIR : WP_CONTENT_DIR . '/languages';
        $fluentor_sys = trailingslashit($fluentor_wp_lang) . ($project_type === 'plugin' ? 'plugins' : 'themes');
        if (is_dir($fluentor_sys)) {
            foreach (glob($fluentor_sys . '/' . $fluentor_prefix . '*.json') ?: [] as $fluentor_f) {
                if (!isset($fluentor_found[basename($fluentor_f)])) {
                    $fluentor_found[basename($fluentor_f)] = $fluentor_f;
                }
            }
        }
    }
    return $fluentor_found;
}
// phpcs:enable WordPress.WP.AlternativeFunctions
