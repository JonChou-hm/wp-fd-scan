<?php

/**
 * Translation file editor — Extraction
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

// This module reads source files and writes local .pot files in the plugin-owned
// override directory. WP_Filesystem's credential-dependent API is not suitable for
// these server-side file operations, so direct PHP functions are used deliberately.
// phpcs:disable WordPress.WP.AlternativeFunctions

// === fluentor_extract_strings_from_source+fluentor_generate_pot_from_source ===
function fluentor_extract_strings_from_source($project_type, $project_slug, $project = [])
{
    $project_path = isset($project['path']) ? $project['path'] : '';
    $textdomain = fluentor_get_project_textdomain($project_type, $project);

    // Determine the root directory to scan
    if ($project_type === 'plugin' && $project_path !== '') {
        $root = dirname($project_path);
    } elseif ($project_type === 'theme' && $project_path !== '') {
        $root = $project_path;
    } else {
        return [];
    }

    $strings = []; // key => entry

    // Collect all source files (PHP, JS, JSX, JSON) — limit to 150 total
    $all_files = [];
    $extensions = ['php', 'js', 'jsx', 'json'];
    $rii = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS));
    foreach ($rii as $file) {
        if ($file->isFile() && in_array($file->getExtension(), $extensions)) {
            $all_files[] = $file->getPathname();
        }
        if (count($all_files) >= 150) {
            break;
        }
    }

    $base_rel = function ($path) use ($root) {
        return ltrim(str_replace($root, '', $path), '/');
    };

    // Helper: add a string entry
    $add_entry = function ($msgid, $rel, $context = '', $plural = '') use (&$strings, $textdomain) {
        $key = ($context !== '' ? $context . "\x04" : '') . $msgid;
        if (!isset($strings[$key])) {
            $entry = [
                'msgid'        => $msgid,
                'msgctxt'      => $context,
                'msgid_plural' => $plural,
                'msgstr'       => '',
                'msgstr_plural' => [],
                'comments'     => [],
                'is_fuzzy'     => false,
            ];
            $strings[$key] = $entry;
        }
        $ref = '#: ' . $rel;
        if (!in_array($ref, $strings[$key]['comments'])) {
            $strings[$key]['comments'][] = $ref;
        }
    };

    foreach ($all_files as $file) {
        $content = file_get_contents($file);
        if ($content === false) {
            continue;
        }
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $rel = $base_rel($file);

        if ($ext === 'php') {
            // ---- PHP extraction (existing patterns) ----
            $patterns = [
                '/\b(?:__|_e|esc_html__|esc_attr__)\s*\(\s*(["\'])((?:(?!\1).)*)\1(?:\s*,\s*(["\'])((?:(?!\3).)*)\3)?/s',
                '/\b(?:_x|_ex|esc_html_x|esc_attr_x)\s*\(\s*(["\'])((?:(?!\1).)*)\1\s*,\s*(["\'])((?:(?!\3).)*)\3(?:\s*,\s*(["\'])((?:(?!\5).)*)\5)?/s',
                '/\b(?:_n|_nx)\s*\(\s*(["\'])((?:(?!\1).)*)\1\s*,\s*(["\'])((?:(?!\3).)*)\3(?:\s*,\s*(?:\d+|(?:\$[a-zA-Z_\x7f-\xff][a-zA-Z0-9_\x7f-\xff]*))\s*)?(?:,\s*(["\'])((?:(?!\5).)*)\5)?/s',
            ];
            foreach ($patterns as $pattern) {
                if (preg_match_all($pattern, $content, $matches, PREG_SET_ORDER)) {
                    foreach ($matches as $m) {
                        $msgid = stripcslashes($m[2]);
                        if ($msgid === '') continue;
                        $ctx = isset($m[4]) && !is_numeric($m[4]) ? stripcslashes($m[4]) : '';
                        $domain = isset($m[6]) ? stripcslashes($m[6]) : '';
                        if ($domain !== '' && $domain !== $textdomain) continue;
                        $add_entry($msgid, $rel, $ctx);
                    }
                }
            }
        } elseif ($ext === 'js' || $ext === 'jsx') {
            // ---- JS/JSX extraction (wp.i18n patterns) ----
            // __( 'text', 'domain' ), _x( 'text', 'context', 'domain' ), _n( 'single', 'plural', n, 'domain' )
            $js_patterns = [
                // __( 'text' ), __( 'text', 'domain' )
                '/\b__\s*\(\s*(["\'])((?:(?!\1).)*)\1(?:\s*,\s*(["\'])((?:(?!\3).)*)\3)?/s',
                // _x( 'text', 'context' ), _x( 'text', 'context', 'domain' )
                '/\b_x\s*\(\s*(["\'])((?:(?!\1).)*)\1\s*,\s*(["\'])((?:(?!\3).)*)\3(?:\s*,\s*(["\'])((?:(?!\5).)*)\5)?/s',
                // _n( 'single', 'plural', n ), _n( 'single', 'plural', n, 'domain' )
                '/\b_n\s*\(\s*(["\'])((?:(?!\1).)*)\1\s*,\s*(["\'])((?:(?!\3).)*)\3\s*,\s*(?:[^,]+?)(?:\s*,\s*(["\'])((?:(?!\5).)*)\5)?/s',
                // sprintf( __( 'text %s', 'domain' ), var ) — extract the __() inside sprintf
                '/\bsprintf\s*\(\s*__\s*\(\s*(["\'])((?:(?!\1).)*)\1(?:\s*,\s*(["\'])((?:(?!\3).)*)\3)?/s',
            ];
            foreach ($js_patterns as $pattern) {
                if (preg_match_all($pattern, $content, $matches, PREG_SET_ORDER)) {
                    foreach ($matches as $m) {
                        $msgid = stripcslashes($m[2]);
                        if ($msgid === '') continue;
                        $ctx = isset($m[4]) && !is_numeric($m[4]) ? stripcslashes($m[4]) : '';
                        $domain = isset($m[6]) ? stripcslashes($m[6]) : '';
                        if ($domain !== '' && $domain !== $textdomain) continue;
                        $add_entry($msgid, $rel, $ctx);
                    }
                }
            }
        } elseif ($ext === 'json' && (basename($file) === 'block.json' || basename($file) === 'theme.json')) {
            // ---- JSON extraction (block.json & theme.json) ----
            $json_data = json_decode($content, true);
            if (!is_array($json_data)) continue;

            if (basename($file) === 'block.json') {
                // block.json: title, description, keywords
                if (!empty($json_data['title']) && is_string($json_data['title'])) {
                    $add_entry($json_data['title'], $rel, 'block title');
                }
                if (!empty($json_data['description']) && is_string($json_data['description'])) {
                    $add_entry($json_data['description'], $rel, 'block description');
                }
                if (!empty($json_data['keywords']) && is_array($json_data['keywords'])) {
                    foreach ($json_data['keywords'] as $kw) {
                        if (is_string($kw) && $kw !== '') {
                            $add_entry($kw, $rel, 'block keyword');
                        }
                    }
                }
            } elseif (basename($file) === 'theme.json') {
                // theme.json: title/description in templateParts, styles, settings.custom, etc.
                if (!empty($json_data['templateParts']) && is_array($json_data['templateParts'])) {
                    foreach ($json_data['templateParts'] as $part) {
                        if (!empty($part['title']) && is_string($part['title'])) {
                            $add_entry($part['title'], $rel, 'template part title');
                        }
                    }
                }
                $json_recurse = function ($node, $context = '') use (&$json_recurse, &$add_entry, $rel) {
                    if (!is_array($node)) return;
                    foreach ($node as $k => $v) {
                        $ctx = $context ? $context . '/' . $k : $k;
                        if (($k === 'title' || $k === 'description') && is_string($v) && $v !== '') {
                            $add_entry($v, $rel, $ctx);
                        } elseif (is_array($v)) {
                            $json_recurse($v, $ctx);
                        }
                    }
                };
                $json_recurse($json_data);
            }
        }
    }

    return array_values($strings);
}

/**
 * Generate and save a POT file from source code.
 *
 * @param string $project_type 'theme' or 'plugin'
 * @param string $project_slug Project slug
 * @param array  $project      Project definition
 * @return array [success, message, path]
 */
function fluentor_generate_pot_from_source($project_type, $project_slug, $project = [])
{
    $entries = fluentor_extract_strings_from_source($project_type, $project_slug, $project);
    if (empty($entries)) {
        return ['success' => false, 'message' => __('No translatable strings found in source code.', 'fluentor')];
    }

    $dir = fluentor_get_translation_files_storage_dir($project_type);
    if (!is_dir($dir) && !wp_mkdir_p($dir)) {
        return ['success' => false, 'message' => __('Cannot create storage directory.', 'fluentor')];
    }

    $pot_path = $dir . $project_slug . '.pot';
    $content = fluentor_build_po_content($entries, $project, '');
    if (file_put_contents($pot_path, $content) === false) {
        return ['success' => false, 'message' => __('Could not write POT file.', 'fluentor')];
    }

    return [
        'success' => true,
        /* translators: 1: number of strings, 2: path of the generated POT file */
        'message'  => sprintf(__('POT generated with %1$d strings at %2$s', 'fluentor'), count($entries), $pot_path),
        'path'     => $pot_path,
        'count'    => count($entries),
    ];
}

/**
 * AJAX handler: generate POT from source code.
 */
// phpcs:enable WordPress.WP.AlternativeFunctions
