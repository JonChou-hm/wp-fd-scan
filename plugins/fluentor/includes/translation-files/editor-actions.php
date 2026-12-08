<?php

/**
 * Translation file editor — GET/POST action handlers
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

// Some branches read/write/stream local translation files directly, mirroring
// editor.php. WP_Filesystem's credential-dependent API is not suitable for these
// server-side file operations, so direct PHP functions are used deliberately.
// phpcs:disable WordPress.WP.AlternativeFunctions

/**
 * Resolve where a "create / copy / upload / import" action should write the
 * new translation file: the location the user picked in the (premium) creation
 * form — System/Author — or the default custom override when no picker was
 * shown (free) or nothing was chosen.
 *
 * Returns [po_path, allow_protected].
 *
 * @param string $project_type 'plugin'|'theme'|'wordpress'.
 * @param string $project_slug Project slug.
 * @param string $locale       Locale.
 * @param array  $project      Project definition.
 * @return array [string, bool]
 */
function fluentor_requested_creation_target($project_type, $project_slug, $locale, array $project = [])
{
    list($fluentor_target, $fluentor_allow) = fluentor_editor_target_po_path($project_type, $project_slug, $locale, $project);
    if (fluentor_translation_locations_active() && in_array($project_type, ['plugin', 'theme'], true) && isset($_POST['fluentor_translation_location'])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified by the caller (fluentor_handle_translation_file_actions) before this helper runs.
        $fluentor_requested = sanitize_key(wp_unslash($_POST['fluentor_translation_location'])); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Same caller-verified nonce.
        if ($fluentor_requested === 'system' || $fluentor_requested === 'author') {
            $fluentor_paths = fluentor_get_translation_location_paths($project_type, $project_slug, $locale, $project);
            if (!empty($fluentor_paths[$fluentor_requested])) {
                return [$fluentor_paths[$fluentor_requested]['po'], true];
            }
        }
    }
    return [$fluentor_target, $fluentor_allow];
}

/**
 * Handle GET (delete/download) and POST (save/upload/create/import) actions for
 * the Translation Files editor page.
 *
 * @param string $project_type Active project type.
 * @param string $project_slug Active project slug.
 * @param string $locale       Active locale.
 * @param array  $project      Project definition.
 * @return array [notice, notice_type, locale]
 */
function fluentor_handle_translation_files_requests($project_type, $project_slug, $locale, $project)
{
    $notice = '';
    $notice_type = 'info';

    // Handle delete via GET (from locale table links)
    if (isset($_GET['fluentor_delete_locale']) && isset($_GET['fluentor_translation_files_nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['fluentor_translation_files_nonce'])), 'fluentor_translation_files')) {
        $delete_locale = fluentor_normalize_translation_locale(sanitize_text_field(wp_unslash($_GET['fluentor_delete_locale'])));
        $del_po = '';
        $del_res = [];
        if (in_array($project_type, ['plugin', 'theme'], true)) {
            $del_project_obj = fluentor_get_translation_file_project($project_type, $project_slug);
            $del_loc = fluentor_get_translation_file_location($project_type, $project_slug, $delete_locale, $del_project_obj);
            if ($del_loc !== '' && $del_loc !== 'custom' && !fluentor_translation_locations_active()) {
                $del_res = ['success' => false, 'message' => __('System and author translation files are protected in the free version; upgrade to Pro to manage them.', 'fluentor')];
            } else {
                $del_po = fluentor_get_active_translation_po_path($project_type, $project_slug, $delete_locale, $del_project_obj);
            }
        }
        if (empty($del_res)) {
            $del_res = fluentor_delete_translation_files($project_type, $project_slug, $delete_locale, $del_po);
        }
        if ($del_res['success']) {
            $notice = $del_res['message'];
            $notice_type = 'success';
            // Clear locale so we go back to list view
            $locale = '';
        } else {
            $notice = $del_res['message'];
            $notice_type = 'error';
        }
    }

    // Handle file download via GET
    if (isset($_GET['fluentor_download']) && isset($_GET['fluentor_translation_files_nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['fluentor_translation_files_nonce'])), 'fluentor_translation_files')) {
        $dl_type = sanitize_key(wp_unslash($_GET['fluentor_download']));
        $dl_project_type = isset($_GET['project_type']) ? sanitize_key(wp_unslash($_GET['project_type'])) : $project_type;
        $dl_project_slug = isset($_GET['project']) ? sanitize_text_field(wp_unslash($_GET['project'])) : $project_slug;
        $dl_locale = isset($_GET['locale']) ? fluentor_normalize_translation_locale(sanitize_text_field(wp_unslash($_GET['locale']))) : $locale;
        $dl_project_obj = in_array($dl_project_type, ['plugin', 'theme'], true) ? fluentor_get_translation_file_project($dl_project_type, $dl_project_slug) : [];
        $po_path = fluentor_editor_target_po_path($dl_project_type, $dl_project_slug, $dl_locale, $dl_project_obj)[0];

        // A zip of every compiled format gives the user a manual install set that
        // keeps working without Fluentor (drop it into wp-content/languages).
        if ($dl_type === 'zip') {
            fluentor_stream_translation_bundle($po_path, sanitize_title($dl_project_slug), $dl_locale);
        }

        $file_path = $dl_type === 'mo' ? preg_replace('/\.po$/i', '.mo', $po_path) : $po_path;
        if (file_exists($file_path)) {
            $filename = sanitize_title($dl_project_slug) . '-' . $dl_locale . '.' . $dl_type;
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Content-Length: ' . filesize($file_path));
            readfile($file_path);
            exit;
        }
    }

    if (isset($_POST['fluentor_translation_files_nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['fluentor_translation_files_nonce'])), 'fluentor_translation_files')) {
        if (!empty($_POST['fluentor_translation_save'])) {
            $cat = fluentor_get_translation_catalog_from_request();
            list($fluentor_form_target, $fluentor_form_allow) = fluentor_requested_creation_target($project_type, $project_slug, $locale, $project);
            $res = fluentor_save_translation_catalog($project_type, $project_slug, $locale, $cat, $project, [], $fluentor_form_target, $fluentor_form_allow);
            if ($res['success']) {
                $notice = __('Translation file saved successfully.', 'fluentor');
                $notice_type = 'success';
            } else {
                $notice = $res['message'];
                $notice_type = 'error';
            }
        } elseif (!empty($_POST['fluentor_translation_upload_po'])) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- tmp_name is a server-generated path validated by is_uploaded_file().
            if (!empty($_FILES['fluentor_translation_po_upload']['tmp_name']) && is_uploaded_file($_FILES['fluentor_translation_po_upload']['tmp_name'])) {
                list($fluentor_upload_target, $fluentor_upload_allow) = fluentor_requested_creation_target($project_type, $project_slug, $locale, $project);
                $po_path = $fluentor_upload_target;
                $directory = dirname($po_path);
                if (!is_dir($directory) && !wp_mkdir_p($directory)) {
                    $notice = __('The translation directory could not be created.', 'fluentor');
                    $notice_type = 'error';
                } else {
                    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- tmp_name already validated above; read-only use of the uploaded temp file.
                    $contents = file_get_contents($_FILES['fluentor_translation_po_upload']['tmp_name']);
                    if ($contents === false) {
                        $notice = __('The uploaded PO file could not be read.', 'fluentor');
                        $notice_type = 'error';
                    } elseif (file_put_contents($po_path, $contents) === false) {
                        $notice = __('The PO file could not be written to disk.', 'fluentor');
                        $notice_type = 'error';
                    } else {
                        fluentor_compile_mo_file($po_path, preg_replace('/\.po$/i', '.mo', $po_path));
                        $notice = __('The PO file was uploaded successfully.', 'fluentor');
                        $notice_type = 'success';
                    }
                }
            } else {
                $notice = __('Please select a PO file to upload.', 'fluentor');
                $notice_type = 'error';
            }
        } elseif (!empty($_POST['fluentor_translation_create_locale'])) {
            $proj = fluentor_get_translation_file_project($project_type, $project_slug);
            $catalog = fluentor_load_translation_catalog($project_type, $project_slug, $locale, $proj);
            // Copy from another locale if requested
            $copy_from = isset($_POST['fluentor_translation_copy_from']) ? fluentor_normalize_translation_locale(sanitize_text_field(wp_unslash($_POST['fluentor_translation_copy_from']))) : '';
            if ($copy_from !== '' && $copy_from !== $locale) {
                $source_catalog = fluentor_load_translation_catalog($project_type, $project_slug, $copy_from, $proj);
                if (!empty($source_catalog)) {
                    $src_index = [];
                    foreach ($source_catalog as $se) {
                        $key = (isset($se['msgctxt']) ? $se['msgctxt'] . "\x04" : '') . (isset($se['msgid']) ? $se['msgid'] : '');
                        $src_index[$key] = $se;
                    }
                    $copied = 0;
                    foreach ($catalog as $ci => $ce) {
                        $key = (isset($ce['msgctxt']) ? $ce['msgctxt'] . "\x04" : '') . (isset($ce['msgid']) ? $ce['msgid'] : '');
                        if (isset($src_index[$key]) && $src_index[$key]['msgstr'] !== '') {
                            $catalog[$ci]['msgstr'] = $src_index[$key]['msgstr'];
                            $catalog[$ci]['msgstr_plural'] = isset($src_index[$key]['msgstr_plural']) ? $src_index[$key]['msgstr_plural'] : [];
                            $catalog[$ci]['is_fuzzy'] = true;
                            if (!isset($catalog[$ci]['comments']) || !is_array($catalog[$ci]['comments'])) $catalog[$ci]['comments'] = [];
                            if (!preg_grep('/^#,.*fuzzy/', $catalog[$ci]['comments'])) $catalog[$ci]['comments'][] = '#, fuzzy';
                            $copied++;
                        }
                    }
                }
            }
            // Save headers if provided
            $save_headers = [];
            $posted_headers = isset($_POST['fluentor_translation_headers']) && is_array($_POST['fluentor_translation_headers']) ? map_deep(wp_unslash($_POST['fluentor_translation_headers']), 'sanitize_text_field') : [];
            foreach ($posted_headers as $hk => $hv) {
                $save_headers[sanitize_text_field($hk)] = sanitize_text_field($hv);
            }
            list($fluentor_create_target, $fluentor_create_allow) = fluentor_requested_creation_target($project_type, $project_slug, $locale, $proj);
            $res = fluentor_save_translation_catalog($project_type, $project_slug, $locale, $catalog, $proj, $save_headers, $fluentor_create_target, $fluentor_create_allow);
            if ($res['success']) {
                $msg = __('A new translation file was created for the selected locale.', 'fluentor');
                /* translators: %s: source locale */
                if ($copy_from !== '') $msg .= ' ' . sprintf(__('Copied from %s.', 'fluentor'), $copy_from);
                $notice = $msg;
                $notice_type = 'success';
            } else {
                $notice = $res['message'];
                $notice_type = 'error';
            }
        } elseif (!empty($_POST['fluentor_translation_import_public'])) {
            list($fluentor_import_target, $fluentor_import_allow) = fluentor_requested_creation_target($project_type, $project_slug, $locale, $project);
            $res = fluentor_import_public_translation_catalog($project_type, $project_slug, $locale, $project, $fluentor_import_allow ? $fluentor_import_target : '');
            if ($res['success']) {
                $notice = $res['message'];
                $notice_type = 'success';
            } else {
                $notice = $res['message'];
                $notice_type = 'error';
            }
        }
    }
    return [$notice, $notice_type, $locale];
}


/**
 * Stream a zip bundle of every compiled format that exists for a translation.
 *
 * Gives the user a manual install set (PO/MO/JSON/l10n.php) they can drop into
 * wp-content/languages, so a translation is not tied to Fluentor staying active.
 *
 * @param string $po_path Absolute path to the .po file.
 * @param string $slug    Project slug, used for the download filename.
 * @param string $locale  Locale, used for the download filename.
 * @return void
 */
function fluentor_stream_translation_bundle($po_path, $slug = '', $locale = '')
{
    $po_path = (string) $po_path;
    if ($po_path === '' || !file_exists($po_path) || !class_exists('ZipArchive')) {
        return;
    }

    $fluentor_stem = preg_replace('/\.po$/i', '', $po_path);
    $fluentor_tmp = trailingslashit(get_temp_dir()) . 'fluentor-' . wp_generate_password(12, false, false) . '.zip';

    $fluentor_zip = new ZipArchive();
    if (true !== $fluentor_zip->open($fluentor_tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE)) {
        return;
    }

    $fluentor_added = 0;
    foreach (['.po', '.mo', '.json', '.l10n.php'] as $fluentor_suffix) {
        $fluentor_candidate = $fluentor_stem . $fluentor_suffix;
        if (file_exists($fluentor_candidate)) {
            $fluentor_zip->addFile($fluentor_candidate, basename($fluentor_candidate));
            $fluentor_added++;
        }
    }

    $fluentor_zip->close();

    if ($fluentor_added === 0) {
        if (file_exists($fluentor_tmp)) {
            unlink($fluentor_tmp);
        }
        return;
    }

    $fluentor_filename = ($slug !== '' ? $slug : 'translations') . '-' . $locale . '.zip';
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $fluentor_filename . '"');
    header('Content-Length: ' . filesize($fluentor_tmp));
    readfile($fluentor_tmp);
    unlink($fluentor_tmp);
    exit;
}
// phpcs:enable WordPress.WP.AlternativeFunctions
