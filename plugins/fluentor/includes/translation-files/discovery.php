<?php

/**
 * Translation file editor — Discovery
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

// This module discovers local translation files in the plugin-owned override
// directory. WP_Filesystem's credential-dependent API is not suitable for these
// server-side file operations, so direct PHP functions are used deliberately.
// phpcs:disable WordPress.WP.AlternativeFunctions

// === fluentor_get_translation_browser_summary+fluentor_get_all_core_locales+fluentor_get_translation_browser_core_summary+fluentor_get_translation_project_locales+fluentor_discover_translation_files ===
function fluentor_get_translation_browser_summary($project_type, $project_slug, $locale, array $project = [])
{
    if ($project_slug === '' || $locale === '') {
        return ['total_strings' => 0, 'missing_strings' => 0, 'progress' => 0, 'status' => __('No translation yet', 'fluentor'), 'last_modified' => '', 'path' => ''];
    }

    $prefix = fluentor_get_project_textdomain($project_type, $project);
    $wp_lang_dir = defined('WP_LANG_DIR') && WP_LANG_DIR !== '' ? WP_LANG_DIR : WP_CONTENT_DIR . '/languages';
    $project_path = isset($project['path']) ? $project['path'] : '';

    // Build candidate PO paths using textdomain prefix
    $po_paths = [
        // Our Fluentor override
        fluentor_get_translation_override_path($project_type, $project_slug, $locale),
        // WP system languages
        trailingslashit($wp_lang_dir) . ($project_type === 'plugin' ? 'plugins' : 'themes') . '/' . $prefix . '-' . $locale . '.po',
    ];
    // Also try with the sanitized slug as fallback
    if (sanitize_title($project_slug) !== $prefix) {
        $po_paths[] = trailingslashit($wp_lang_dir) . ($project_type === 'plugin' ? 'plugins' : 'themes') . '/' . sanitize_title($project_slug) . '-' . $locale . '.po';
    }
    // Project's own languages directory
    if ($project_type === 'plugin' && $project_path !== '') {
        $po_paths[] = dirname($project_path) . '/languages/' . $prefix . '-' . $locale . '.po';
        if (sanitize_title($project_slug) !== $prefix) {
            $po_paths[] = dirname($project_path) . '/languages/' . sanitize_title($project_slug) . '-' . $locale . '.po';
        }
    }
    if ($project_type === 'theme' && $project_path !== '') {
        $po_paths[] = trailingslashit($project_path) . 'languages/' . $prefix . '-' . $locale . '.po';
        if (sanitize_title($project_slug) !== $prefix) {
            $po_paths[] = trailingslashit($project_path) . 'languages/' . sanitize_title($project_slug) . '-' . $locale . '.po';
        }
    }

    $found_po = '';
    foreach ($po_paths as $pp) {
        if (file_exists($pp)) {
            $found_po = $pp;
            break;
        }
    }

    if ($found_po !== '') {
        $meta = fluentor_count_po_metadata($found_po);
        $progress = $meta['total_strings'] > 0 ? (int) round((($meta['total_strings'] - $meta['missing_strings']) / $meta['total_strings']) * 100) : 0;
        return [
            'total_strings' => $meta['total_strings'],
            'missing_strings' => $meta['missing_strings'],
            'progress' => $progress,
            'last_modified' => $meta['last_modified'],
            'status' => __('Translation file found', 'fluentor'),
            'path' => $found_po,
        ];
    }

    // No PO — check for MO-only files (many plugins ship compiled .mo without .po)
    $mo_paths = [];
    foreach ($po_paths as $pp) {
        $mo_paths[] = preg_replace('/\.po$/i', '.mo', $pp);
    }
    $found_mo = '';
    foreach ($mo_paths as $mp) {
        if (file_exists($mp)) {
            $found_mo = $mp;
            break;
        }
    }
    if ($found_mo !== '') {
        // Count strings from MO binary header (handles both endian formats)
        $mo_count = fluentor_count_mo_strings($found_mo);
        $mtime = filemtime($found_mo);
        return [
            'total_strings' => $mo_count,
            'missing_strings' => 0, // MO files are fully compiled
            'progress' => $mo_count > 0 ? 100 : 0,
            'last_modified' => $mtime ? date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $mtime) : '',
            'status' => __('Compiled translation found (MO only)', 'fluentor'),
            'path' => $found_mo,
        ];
    }

    // No PO or MO — count from template POT if available.
    // For English (source language), the POT strings ARE the translations, so mark 100%.
    $template_path = fluentor_get_translation_template_path($project_type, $project_slug, $project);
    if ($template_path !== '') {
        $meta = fluentor_count_po_metadata($template_path);
        $is_source_locale = fluentor_is_source_locale($locale);
        return [
            'total_strings' => $meta['total_strings'],
            'missing_strings' => $is_source_locale ? 0 : $meta['total_strings'],
            'progress' => $is_source_locale ? ($meta['total_strings'] > 0 ? 100 : 0) : 0,
            'last_modified' => $meta['last_modified'],
            'status' => $is_source_locale
                ? __('Source language (template available)', 'fluentor')
                : __('Template available, no translations yet', 'fluentor'),
            'path' => $template_path,
        ];
    }

    return ['total_strings' => 0, 'missing_strings' => 0, 'progress' => 0, 'status' => __('No template or translations found', 'fluentor'), 'last_modified' => '', 'path' => ''];
}

/**
 * Scan wp-content/languages/ for all available core translation locales.
 * Returns locale-keyed summaries.
 */
function fluentor_get_all_core_locales()
{
    $base_dir = defined('WP_LANG_DIR') && WP_LANG_DIR !== '' ? WP_LANG_DIR : WP_CONTENT_DIR . '/languages';
    if (!is_dir($base_dir)) {
        return [];
    }

    $po_files = glob(trailingslashit($base_dir) . '*.po');
    if (!is_array($po_files)) {
        return [];
    }

    $locales = [];
    foreach ($po_files as $path) {
        $basename = basename($path);
        // Match locale patterns like: de_DE.po, admin-de_DE.po, de_DE_formal.po, es_ES.po
        // Extract the locale portion
        if (preg_match('/^(?:admin-|admin-network-|continents-cities-)?([a-z]{2,3}(_[a-z]{2,3})?([._-][a-zA-Z]+)*)\.po$/i', $basename, $m)) {
            $locale = $m[1];
            if (!isset($locales[$locale])) {
                $locales[$locale] = ['locale' => $locale, 'total' => 0, 'missing' => 0, 'mtime_max' => 0, 'found' => true];
            }
            $meta = fluentor_count_po_metadata($path);
            $locales[$locale]['total'] += $meta['total_strings'];
            $locales[$locale]['missing'] += $meta['missing_strings'];
            $mt = filemtime($path);
            if ($mt > $locales[$locale]['mtime_max']) {
                $locales[$locale]['mtime_max'] = $mt;
            }
        }
    }

    foreach ($locales as $l => &$data) {
        $data['progress'] = $data['total'] > 0 ? (int) round((($data['total'] - $data['missing']) / $data['total']) * 100) : 0;
        $data['last_modified'] = $data['mtime_max'] ? date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $data['mtime_max']) : '';
    }

    ksort($locales);
    return $locales;
}

function fluentor_get_translation_browser_core_summary($locale)
{
    $base_dir = defined('WP_LANG_DIR') && WP_LANG_DIR !== '' ? WP_LANG_DIR : WP_CONTENT_DIR . '/languages';
    $files = [$locale . '.po', 'admin-' . $locale . '.po', 'admin-network-' . $locale . '.po', 'continents-cities-' . $locale . '.po'];
    $total = 0;
    $missing = 0;
    $mtime_max = 0;
    $found = false;
    foreach ($files as $file) {
        $path = trailingslashit($base_dir) . $file;
        if (file_exists($path)) {
            $meta = fluentor_count_po_metadata($path);
            $total += $meta['total_strings'];
            $missing += $meta['missing_strings'];
            $mt = filemtime($path);
            if ($mt > $mtime_max) {
                $mtime_max = $mt;
            }
            $found = true;
        }
    }
    // For source locales (English), core translation files don't exist because
    // English IS the source. Treat as 100% complete rather than 0%.
    $is_source_locale = fluentor_is_source_locale($locale);
    $progress = $total > 0 ? (int) round((($total - $missing) / $total) * 100) : ($is_source_locale ? 100 : 0);
    $last_modified = $mtime_max ? date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $mtime_max) : '';
    return [
        'total_strings' => $total,
        'missing_strings' => $missing,
        'progress' => $progress,
        'last_modified' => $last_modified,
        'status' => $found ? __('Core files found', 'fluentor') : ($is_source_locale ? __('Source language (no translation files needed)', 'fluentor') : __('No core files yet', 'fluentor')),
        'path' => $found ? trailingslashit($base_dir) . $files[0] : '',
    ];
}

function fluentor_get_translation_project_locales($project_type, $project_slug)
{
    $dir = fluentor_get_translation_files_storage_dir($project_type);
    if (!is_dir($dir)) {
        return [];
    }
    $base_name = sanitize_title($project_slug);
    // Use glob instead of scandir+loop for speed
    $pattern = trailingslashit($dir) . $base_name . '-*.po';
    $files = glob($pattern);
    if (!is_array($files)) {
        return [];
    }
    $locales = [];
    foreach ($files as $path) {
        $basename = basename($path);
        if (!preg_match('/^' . preg_quote($base_name, '/') . '-([A-Za-z0-9_.-]+)\.po$/', $basename, $matches)) {
            continue;
        }
        $l = $matches[1];
        $locales[] = ['locale' => $l, 'summary' => fluentor_get_translation_browser_summary($project_type, $project_slug, $l), 'path' => $path];
    }
    usort($locales, function ($a, $b) {
        return strcasecmp($a['locale'], $b['locale']);
    });
    return $locales;
}

/**
 * Multi-directory PO/MO file discovery for a project.
 * Scans: the project's own languages dir, wp-content/languages/{plugins|themes}/,
 * and our fluentor override dir. Returns locale-keyed array with paths and metadata.
 *
 * @param string $project_type 'theme' or 'plugin'
 * @param string $project_slug Project slug
 * @param array  $project Project definition from fluentor_get_translation_file_project()
 * @return array [locale => [po_path, mo_path, total, missing, progress, mtime]]
 */
function fluentor_discover_translation_files($project_type, $project_slug, $project = [])
{
    $locales = [];
    $project_path = isset($project['path']) ? $project['path'] : '';

    // Get ALL text domains for prefix matching (primary + any discovered from code)
    $all_domains = fluentor_get_all_project_textdomains($project_type, $project);
    $prefixes = array_unique(array_filter(array_merge(
        $all_domains,
        [sanitize_title($project_slug)]
    )));

    // Directories to scan, in priority order
    $scan_dirs = [];

    // 1. Project's own languages directory (bundled translations)
    if ($project_type === 'plugin' && $project_path !== '') {
        $scan_dirs[] = dirname($project_path) . '/languages';
    }
    if ($project_type === 'theme' && $project_path !== '') {
        $scan_dirs[] = trailingslashit($project_path) . 'languages';
    }

    // 2. WordPress system languages directory (downloaded language packs)
    $wp_lang_dir = defined('WP_LANG_DIR') && WP_LANG_DIR !== '' ? WP_LANG_DIR : WP_CONTENT_DIR . '/languages';
    $scan_dirs[] = trailingslashit($wp_lang_dir) . ($project_type === 'plugin' ? 'plugins' : 'themes');

    // 3. Our Fluentor override directory
    $scan_dirs[] = fluentor_get_translation_files_storage_dir($project_type);

    // Helper: extract prefix and locale from a PO/MO filename
    $parse_filename = function ($basename) {
        // Match patterns like: {prefix}-{locale}.po, {prefix}-{locale}.mo, or {prefix}-{locale}-{variant}.po
        if (preg_match('/^(.+?)-([a-z]{2,3}(_[a-z]{2,3})?([._-][a-zA-Z0-9]+)*)\.(?:po|mo)$/i', $basename, $m)) {
            $prefix = sanitize_title($m[1]);
            $locale = str_replace(['.', '-'], '_', $m[2]);
            if (strpos($locale, '-') !== false) {
                $parts = explode('-', $locale, 2);
                $locale = strtolower($parts[0]) . '_' . strtoupper($parts[1]);
            }
            return [$prefix, $locale];
        }
        return [null, null];
    };

    // Collect unique PO files across all directories (dedupe by locale)
    foreach ($scan_dirs as $dir) {
        if (!is_dir($dir)) {
            continue;
        }
        // Scan all .po files in this directory
        $all_po = glob(trailingslashit($dir) . '*.po');
        if (!is_array($all_po)) {
            continue;
        }

        foreach ($all_po as $po_path) {
            $basename = basename($po_path);
            list($file_prefix, $locale) = $parse_filename($basename);
            if ($locale === null) {
                continue;
            }

            // Match only files whose prefix equals our textdomain or slug
            $matched = false;
            foreach ($prefixes as $pfx) {
                if ($pfx !== '' && strcasecmp($file_prefix, $pfx) === 0) {
                    $matched = true;
                    break;
                }
            }
            if (!$matched) {
                continue;
            }

            if (isset($locales[$locale])) {
                continue;
            }

            $mo_path = preg_replace('/\.po$/i', '.mo', $po_path);
            $meta = fluentor_count_po_metadata($po_path);
            $progress = $meta['total_strings'] > 0 ? (int) round((($meta['total_strings'] - $meta['missing_strings']) / $meta['total_strings']) * 100) : 0;
            $locales[$locale] = [
                'locale' => $locale,
                'po_path' => $po_path,
                'mo_path' => file_exists($mo_path) ? $mo_path : '',
                'total_strings' => $meta['total_strings'],
                'missing_strings' => $meta['missing_strings'],
                'progress' => $progress,
                'last_modified' => $meta['last_modified'],
                'source_dir' => dirname($po_path),
            ];
        }
    }

    // The editor's Sync, Auto-translate and Save write to one file per locale
    // (fluentor_editor_target_po_path()). Report that file's progress, not
    // whichever copy the scan above met first: with an official language pack
    // in wp-content/languages the status bar otherwise showed the pack's
    // numbers, which none of the editor's actions ever change.
    foreach ($locales as $locale => $info) {
        $target_po = fluentor_editor_target_po_path($project_type, $project_slug, $locale, (array) $project)[0];
        if ($target_po === '' || $target_po === $info['po_path'] || !file_exists($target_po)) {
            continue;
        }
        $mo_path = preg_replace('/\.po$/i', '.mo', $target_po);
        $meta = fluentor_count_po_metadata($target_po);
        $locales[$locale] = array_merge($info, [
            'po_path' => $target_po,
            'mo_path' => file_exists($mo_path) ? $mo_path : '',
            'total_strings' => $meta['total_strings'],
            'missing_strings' => $meta['missing_strings'],
            'progress' => $meta['total_strings'] > 0 ? (int) round((($meta['total_strings'] - $meta['missing_strings']) / $meta['total_strings']) * 100) : 0,
            'last_modified' => $meta['last_modified'],
            'source_dir' => dirname($target_po),
        ]);
    }

    // Second pass: also scan for MO-only files (no corresponding PO).
    // Many plugins ship compiled .mo files without .po source.
    foreach ($scan_dirs as $dir) {
        if (!is_dir($dir)) {
            continue;
        }
        $all_mo = glob(trailingslashit($dir) . '*.mo');
        if (!is_array($all_mo)) {
            continue;
        }

        foreach ($all_mo as $mo_path) {
            $basename = basename($mo_path);
            list($file_prefix, $locale) = $parse_filename($basename);
            if ($locale === null) {
                continue;
            }

            // Skip if already discovered from a PO file
            if (isset($locales[$locale])) {
                // Update mo_path if we have PO but no MO yet
                if ($locales[$locale]['mo_path'] === '' && $file_prefix !== $locales[$locale]['locale']) {
                    // Only update if prefix matches
                    foreach ($prefixes as $pfx) {
                        if ($pfx !== '' && strcasecmp($file_prefix, $pfx) === 0) {
                            $locales[$locale]['mo_path'] = $mo_path;
                            break;
                        }
                    }
                }
                continue;
            }

            // Check if this MO's prefix matches our project
            $matched = false;
            foreach ($prefixes as $pfx) {
                if ($pfx !== '' && strcasecmp($file_prefix, $pfx) === 0) {
                    $matched = true;
                    break;
                }
            }
            if (!$matched) {
                continue;
            }

            // MO-only entry: count strings from the MO binary header
            $mo_count = fluentor_count_mo_strings($mo_path);
            $mo_mtime = filemtime($mo_path);
            $locales[$locale] = [
                'locale' => $locale,
                'po_path' => '',  // no PO file
                'mo_path' => $mo_path,
                'total_strings' => $mo_count,
                'missing_strings' => 0, // MO files are always fully compiled
                'progress' => $mo_count > 0 ? 100 : 0,
                'last_modified' => $mo_mtime ? date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $mo_mtime) : '',
                'source_dir' => dirname($mo_path),
                'mo_only' => true,
            ];
        }
    }

    ksort($locales);
    return $locales;
}

/**
 * Render the translation files admin page with client-side tabs and side-by-side editor.
 */

// === fluentor_get_translation_file_projects+fluentor_get_translation_file_project ===
function fluentor_get_translation_file_projects()
{
    $cache_key = 'fluentor_projects_v3';
    $cached = get_transient($cache_key);
    if (is_array($cached)) {
        return $cached;
    }

    $projects = ['theme' => [], 'plugin' => []];

    $themes = wp_get_themes(['allowed' => true]);
    if (is_array($themes)) {
        foreach ($themes as $stylesheet => $theme) {
            $domain = $theme->get('TextDomain');
            $projects['theme'][] = [
                'slug' => $stylesheet,
                'name' => $theme->get('Name'),
                'path' => $theme->get_stylesheet_directory(),
                'textdomain' => !empty($domain) ? $domain : $stylesheet,
            ];
        }
    }

    $plugins = get_plugins();
    if (is_array($plugins)) {
        foreach ($plugins as $plugin_path => $plugin_data) {
            $plugin_slug = dirname($plugin_path);
            if ($plugin_slug === '.') {
                $plugin_slug = basename($plugin_path, '.php');
            }
            $domain = isset($plugin_data['TextDomain']) ? $plugin_data['TextDomain'] : '';
            $projects['plugin'][] = [
                'slug' => $plugin_slug,
                'name' => isset($plugin_data['Name']) ? $plugin_data['Name'] : $plugin_slug,
                'path' => WP_PLUGIN_DIR . '/' . $plugin_path,
                'textdomain' => !empty($domain) ? $domain : $plugin_slug,
            ];
        }
    }

    usort($projects['theme'], function ($a, $b) {
        return strcasecmp($a['name'], $b['name']);
    });
    usort($projects['plugin'], function ($a, $b) {
        return strcasecmp($a['name'], $b['name']);
    });

    set_transient($cache_key, $projects, HOUR_IN_SECONDS);
    return $projects;
}

function fluentor_get_translation_file_project($project_type, $project_slug)
{
    $projects = fluentor_get_translation_file_projects();
    if (empty($projects[$project_type])) {
        return [];
    }
    foreach ($projects[$project_type] as $project) {
        if (isset($project['slug']) && $project['slug'] === $project_slug) {
            return $project;
        }
    }
    return [];
}

/**
 * Return a comprehensive list of common WordPress locales with names and country codes.
 * Used for the locale picker dropdown. Includes flags via Unicode regional indicators.
 *
 * @return array[] Each entry: [code, name, native, country]
 */

// === fluentor_load_translation_catalog+fluentor_get_translation_catalog_status ===
function fluentor_load_translation_catalog($project_type, $project_slug, $locale, array $project = [])
{
    $template_path = fluentor_get_translation_template_path($project_type, $project_slug, $project);
    $catalog = [];
    if ($template_path !== '' && file_exists($template_path)) {
        $tc = file_get_contents($template_path);
        if ($tc !== false) {
            $catalog = fluentor_parse_po_content($tc);
        }
    }
    if ($locale === '') {
        return $catalog;
    }

    $prefix = fluentor_get_project_textdomain($project_type, $project);
    $wp_lang_dir = defined('WP_LANG_DIR') && WP_LANG_DIR !== '' ? WP_LANG_DIR : WP_CONTENT_DIR . '/languages';
    $project_path = isset($project['path']) ? $project['path'] : '';

    // Try multiple PO paths using textdomain prefix. The file the editor's
    // actions write to comes first, so the list shows what Save wrote.
    $po_paths = [
        fluentor_editor_target_po_path($project_type, $project_slug, $locale, $project)[0],
        fluentor_get_translation_override_path($project_type, $project_slug, $locale),
        trailingslashit($wp_lang_dir) . ($project_type === 'plugin' ? 'plugins' : 'themes') . '/' . $prefix . '-' . $locale . '.po',
    ];
    if (sanitize_title($project_slug) !== $prefix) {
        $po_paths[] = trailingslashit($wp_lang_dir) . ($project_type === 'plugin' ? 'plugins' : 'themes') . '/' . sanitize_title($project_slug) . '-' . $locale . '.po';
    }
    if ($project_type === 'plugin' && $project_path !== '') {
        $po_paths[] = dirname($project_path) . '/languages/' . $prefix . '-' . $locale . '.po';
        if (sanitize_title($project_slug) !== $prefix) {
            $po_paths[] = dirname($project_path) . '/languages/' . sanitize_title($project_slug) . '-' . $locale . '.po';
        }
    }
    if ($project_type === 'theme' && $project_path !== '') {
        $po_paths[] = trailingslashit($project_path) . 'languages/' . $prefix . '-' . $locale . '.po';
        if (sanitize_title($project_slug) !== $prefix) {
            $po_paths[] = trailingslashit($project_path) . 'languages/' . sanitize_title($project_slug) . '-' . $locale . '.po';
        }
    }

    foreach ($po_paths as $pp) {
        if (file_exists($pp)) {
            $catalog = fluentor_parse_po_content(file_get_contents($pp));
            break;
        }
    }

    // NOTE: We intentionally do NOT auto-fetch from translate.wordpress.org here.
    // Public translations are imported explicitly via the "Import" action only.
    return $catalog;
}

function fluentor_get_translation_catalog_status($project_type, $project_slug, $locale, array $project = [])
{
    $status = [];
    $tp = fluentor_get_translation_template_path($project_type, $project_slug, $project);
    if ($tp !== '' && file_exists($tp)) {
        /* translators: %s: template file path */
        $status[] = sprintf(__('Template file found at %s.', 'fluentor'), $tp);
    } else {
        $status[] = __('No template file was found for the selected project.', 'fluentor');
    }
    $pp = fluentor_get_translation_override_path($project_type, $project_slug, $locale);
    if (file_exists($pp)) {
        /* translators: %s: override file path */
        $status[] = sprintf(__('Existing override file found at %s.', 'fluentor'), $pp);
    } else {
        $status[] = __('No override file exists for this locale yet.', 'fluentor');
    }
    $ps = fluentor_check_public_translation_availability($project_type, $project_slug, $locale);
    if ($ps['available']) {
        /* translators: %s: public translation source */
        $status[] = sprintf(__('Public translation is available from %s.', 'fluentor'), $ps['url']);
    } else {
        $status[] = __('No public translation package was detected for this locale.', 'fluentor');
    }
    $d = fluentor_get_translation_files_storage_dir($project_type);
    if (is_dir($d) || wp_mkdir_p($d)) {
        /* translators: %s: storage directory path */
        $status[] = sprintf(__('Writable storage directory available at %s.', 'fluentor'), $d);
    } else {
        $status[] = __('The storage directory is not writable.', 'fluentor');
    }
    return $status;
}
// phpcs:enable WordPress.WP.AlternativeFunctions
