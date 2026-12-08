<?php

/**
 * Translation file editor — Ajax
 *
 * @package Fluentor
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
// This module reads/writes local translation files in the plugin-owned override
// directory. WP_Filesystem's credential-dependent API is not suitable for these
// server-side file operations, so direct PHP functions are used deliberately.
// phpcs:disable WordPress.WP.AlternativeFunctions
/**
 * Return the number of staged progress steps shown in the single-post
 * translation modal (see assets/js/translation-admin.js).
 *
 * @return int
 */
function fluentor_get_single_translation_stage_count() {
    return (int) apply_filters( 'fluentor_single_translation_stage_count', 3 );
}

// === fluentor_ajax_save_translations+fluentor_ajax_sync_translations ===
function fluentor_ajax_save_translations() {
    if ( !current_user_can( 'manage_options' ) ) {
        wp_send_json_error( [
            'message' => __( 'Permission denied.', 'fluentor' ),
        ], 403 );
    }
    check_ajax_referer( 'fluentor_translation_files', 'fluentor_translation_files_nonce' );
    $project_type = ( isset( $_POST['fluentor_translation_project_type'] ) ? sanitize_key( wp_unslash( $_POST['fluentor_translation_project_type'] ) ) : '' );
    $project_slug = ( isset( $_POST['fluentor_translation_project'] ) ? sanitize_text_field( wp_unslash( $_POST['fluentor_translation_project'] ) ) : '' );
    $locale = ( isset( $_POST['fluentor_translation_locale'] ) ? fluentor_normalize_translation_locale( sanitize_text_field( wp_unslash( $_POST['fluentor_translation_locale'] ) ) ) : '' );
    if ( $project_slug === '' || $locale === '' ) {
        wp_send_json_error( [
            'message' => __( 'Project and locale are required.', 'fluentor' ),
        ], 400 );
    }
    $catalog = fluentor_get_translation_catalog_from_request();
    $project = fluentor_get_translation_file_project( $project_type, $project_slug );
    // Collect header values if provided
    $save_headers = [];
    $posted_headers = ( isset( $_POST['fluentor_translation_headers'] ) && is_array( $_POST['fluentor_translation_headers'] ) ? map_deep( wp_unslash( $_POST['fluentor_translation_headers'] ), 'sanitize_text_field' ) : [] );
    foreach ( $posted_headers as $hk => $hv ) {
        $save_headers[sanitize_text_field( $hk )] = sanitize_text_field( $hv );
    }
    list( $fluentor_target, $fluentor_allow ) = fluentor_editor_target_po_path(
        $project_type,
        $project_slug,
        $locale,
        $project
    );
    $result = fluentor_save_translation_catalog(
        $project_type,
        $project_slug,
        $locale,
        $catalog,
        $project,
        $save_headers,
        $fluentor_target,
        $fluentor_allow
    );
    if ( $result['success'] ) {
        wp_send_json_success( [
            'message' => __( 'Translations saved.', 'fluentor' ),
        ] );
    } else {
        wp_send_json_error( [
            'message' => $result['message'],
        ], 500 );
    }
}

add_action( 'wp_ajax_fluentor_save_translations', 'fluentor_ajax_save_translations' );
/**
 * Build a normalized fuzzy-match candidate index from the existing PO entries.
 *
 * For each entry we keep the exact index key, the full entry (so the fuzzy
 * matcher can copy msgstr/plural data), the original msgid (for length-based
 * filtering — similar_text() runs on the raw strings), a normalized lowercase
 * string with whitespace collapsed/trimmed, and cheap lookups for its length,
 * first character and 4-char prefix. Pre-computing these lets the fuzzy loop
 * prune candidates without touching similar_text().
 *
 * @param array $po_index Existing PO entries keyed by context + msgid.
 * @return array List of candidate records (key, entry, msgid, norm, len, first, prefix).
 */
function fluentor_prepare_po_fuzzy_index(  array $po_index  ) {
    $candidates = [];
    foreach ( $po_index as $key => $entry ) {
        $msgid = ( isset( $entry['msgid'] ) ? $entry['msgid'] : '' );
        if ( $msgid === '' ) {
            continue;
        }
        $norm = strtolower( (string) $msgid );
        $norm = preg_replace( '/\\s+/u', ' ', $norm );
        $norm = trim( ( is_string( $norm ) ? $norm : '' ) );
        $candidates[] = [
            'key'    => $key,
            'entry'  => $entry,
            'msgid'  => $msgid,
            'norm'   => $norm,
            'len'    => strlen( $msgid ),
            'first'  => ( $norm !== '' ? $norm[0] : '' ),
            'prefix' => ( $norm !== '' ? substr( $norm, 0, 4 ) : '' ),
        ];
    }
    return $candidates;
}

/**
 * Filter PO fuzzy-match candidates using cheap pre-checks before similar_text().
 *
 * Pre-filter strategy: skip any candidate whose first non-whitespace character
 * differs (case-insensitive — this alone removes most candidates) and any whose
 * length differs from the target by more than 50% (abs(len diff) / max(len, 1)
 * > 0.5). Candidates are pulled from a shared-prefix bucket first, falling back
 * to the full list only when that bucket is empty. The list is capped at
 * $max_candidates; when the cap truncates it, the entries with the closest
 * length overlap (the most likely similar_text() matches) are kept, so
 * exact-length candidates always survive.
 *
 * @param string $mid            Target POT msgid (raw, for length filtering).
 * @param string $norm           Target normalized msgid (for first-char/prefix checks).
 * @param array  $candidates     Full candidate list from fluentor_prepare_po_fuzzy_index().
 * @param array  $prefix_index   Candidates bucketed by 4-char normalized prefix.
 * @param int    $max_candidates Maximum similar_text() calls allowed for this target.
 * @return array Candidate records that passed the cheap pre-filters.
 */
function fluentor_filter_po_fuzzy_candidates(
    $mid,
    $norm,
    array $candidates,
    array $prefix_index,
    $max_candidates
) {
    $target_len = strlen( $mid );
    $target_first = ( $norm !== '' ? $norm[0] : '' );
    $target_prefix = ( $norm !== '' ? substr( $norm, 0, 4 ) : '' );
    // Prefer the shared-prefix bucket; fall back to the full list only when the
    // bucket is missing/empty (e.g. an empty normalized target string).
    $pool = ( $target_prefix !== '' && !empty( $prefix_index[$target_prefix] ) ? $prefix_index[$target_prefix] : $candidates );
    $checked = [];
    foreach ( $pool as $candidate ) {
        // First non-whitespace character must match (case-insensitive).
        if ( $target_first !== '' && $candidate['first'] !== $target_first ) {
            continue;
        }
        // Length overlap must be within 50% — anything further apart cannot
        // realistically reach the >= 80% similar_text() threshold.
        $len_ratio = abs( $candidate['len'] - $target_len ) / max( $candidate['len'], $target_len, 1 );
        if ( $len_ratio > 0.5 ) {
            continue;
        }
        $checked[] = [
            'diff'      => abs( $candidate['len'] - $target_len ),
            'candidate' => $candidate,
        ];
    }
    // Cap the number of similar_text() calls; on truncation keep the candidates
    // with the closest length overlap (exact-length matches rank first).
    if ( count( $checked ) > $max_candidates ) {
        usort( $checked, function ( $a, $b ) {
            return $a['diff'] - $b['diff'];
        } );
        $checked = array_slice( $checked, 0, $max_candidates );
    }
    $result = [];
    foreach ( $checked as $row ) {
        $result[] = $row['candidate'];
    }
    return $result;
}

/**
 * AJAX handler: sync PO with POT — find new/changed strings and merge them.
 */
function fluentor_ajax_sync_translations() {
    if ( !current_user_can( 'manage_options' ) ) {
        wp_send_json_error( [
            'message' => __( 'Permission denied.', 'fluentor' ),
        ], 403 );
    }
    check_ajax_referer( 'fluentor_translation_files', 'fluentor_translation_files_nonce' );
    $project_type = ( isset( $_POST['fluentor_translation_project_type'] ) ? sanitize_key( wp_unslash( $_POST['fluentor_translation_project_type'] ) ) : '' );
    $project_slug = ( isset( $_POST['fluentor_translation_project'] ) ? sanitize_text_field( wp_unslash( $_POST['fluentor_translation_project'] ) ) : '' );
    $locale = ( isset( $_POST['fluentor_translation_locale'] ) ? fluentor_normalize_translation_locale( sanitize_text_field( wp_unslash( $_POST['fluentor_translation_locale'] ) ) ) : '' );
    if ( $project_slug === '' || $locale === '' ) {
        wp_send_json_error( [
            'message' => __( 'Project and locale are required.', 'fluentor' ),
        ], 400 );
    }
    $project = fluentor_get_translation_file_project( $project_type, $project_slug );
    $template_path = fluentor_get_translation_template_path( $project_type, $project_slug, $project );
    if ( $template_path === '' || !file_exists( $template_path ) ) {
        wp_send_json_error( [
            'message' => __( 'No POT template found.', 'fluentor' ),
        ], 400 );
    }
    $pot_entries = fluentor_parse_po_content( file_get_contents( $template_path ) );
    $po_path = fluentor_editor_target_po_path(
        $project_type,
        $project_slug,
        $locale,
        $project
    )[0];
    $po_entries = ( file_exists( $po_path ) ? fluentor_parse_po_content( file_get_contents( $po_path ) ) : [] );
    $po_index = [];
    foreach ( $po_entries as $e ) {
        // Same key as the POT side below: the context separator only when there
        // IS a context. isset() is always true (the parser sets msgctxt to ''),
        // which prefixed every key with "\0" — no entry ever matched exactly,
        // so Sync re-matched each one to itself and flagged it fuzzy.
        $key = (( isset( $e['msgctxt'] ) && $e['msgctxt'] !== '' ? $e['msgctxt'] . "\x00" : '' )) . (( isset( $e['msgid'] ) ? $e['msgid'] : '' ));
        $po_index[$key] = $e;
    }
    // Warn when the catalog is large enough that fuzzy matching could be slow.
    if ( count( $po_entries ) > 5000 && function_exists( 'fluentor_add_debug_log' ) ) {
        fluentor_add_debug_log( 'PO sync fuzzy matching ran with a large catalog.', 'WARN', [
            'po_count'  => count( $po_entries ),
            'pot_count' => count( $pot_entries ),
        ] );
    }
    // Pre-filter strategy: build a normalized candidate index (with prefix
    // buckets) once, then for each unmatched POT entry only run the expensive
    // similar_text() against a small, cheaply-filtered subset of candidates.
    $fuzzy_candidates = fluentor_prepare_po_fuzzy_index( $po_index );
    $fuzzy_prefix_index = [];
    foreach ( $fuzzy_candidates as $candidate ) {
        if ( $candidate['prefix'] !== '' ) {
            $fuzzy_prefix_index[$candidate['prefix']][] = $candidate;
        }
    }
    // Hard cap on similar_text() calls per POT entry (site-filterable).
    $max_fuzzy_candidates = (int) apply_filters( 'fluentor_translation_sync_max_fuzzy_candidates', 20 );
    if ( $max_fuzzy_candidates < 1 ) {
        $max_fuzzy_candidates = 1;
    }
    $new_count = $fuzzy_count = 0;
    $merged = [];
    foreach ( $pot_entries as $pe ) {
        $mid = ( isset( $pe['msgid'] ) ? $pe['msgid'] : '' );
        $mct = ( isset( $pe['msgctxt'] ) ? $pe['msgctxt'] : '' );
        if ( $mid === '' ) {
            continue;
        }
        $key = (( $mct !== '' ? $mct . "\x00" : '' )) . $mid;
        if ( isset( $po_index[$key] ) ) {
            $merged[] = $po_index[$key];
            continue;
        }
        $best = null;
        $best_pct = 0;
        $norm = strtolower( (string) $mid );
        $norm = preg_replace( '/\\s+/u', ' ', $norm );
        $norm = trim( ( is_string( $norm ) ? $norm : '' ) );
        $candidates = fluentor_filter_po_fuzzy_candidates(
            $mid,
            $norm,
            $fuzzy_candidates,
            $fuzzy_prefix_index,
            $max_fuzzy_candidates
        );
        foreach ( $candidates as $candidate ) {
            similar_text( $mid, $candidate['msgid'], $pct );
            if ( $pct > 70 && $pct > $best_pct ) {
                $best_pct = $pct;
                $best = $candidate['entry'];
            }
        }
        if ( $best && $best_pct >= 80 ) {
            $pe['msgstr'] = $best['msgstr'] ?? '';
            $pe['msgstr_plural'] = $best['msgstr_plural'] ?? [];
            $pe['comments'] = array_merge( ( isset( $pe['comments'] ) ? $pe['comments'] : [] ), ['#, fuzzy'] );
            $pe['is_fuzzy'] = true;
            $fuzzy_count++;
        } else {
            // A new, untranslated string. Not fuzzy: gettext reserves that flag
            // for translations that need review, and the editor's counters
            // treat an empty entry as untranslated already.
            $pe['msgstr'] = '';
            $pe['msgstr_plural'] = [];
            $pe['is_fuzzy'] = false;
            $new_count++;
        }
        $merged[] = $pe;
    }
    list( $fluentor_sync_target, $fluentor_sync_allow ) = fluentor_editor_target_po_path(
        $project_type,
        $project_slug,
        $locale,
        $project
    );
    fluentor_save_translation_catalog(
        $project_type,
        $project_slug,
        $locale,
        $merged,
        $project,
        [],
        $fluentor_sync_target,
        $fluentor_sync_allow
    );
    // Report the same totals the status bar shows after the reload, so the
    // numbers can be compared directly.
    $fluentor_sync_nplurals = fluentor_get_po_nplurals( fluentor_parse_po_headers( ( file_exists( $po_path ) ? (string) file_get_contents( $po_path ) : '' ) )['Plural-Forms'] ?? '' );
    $fluentor_sync_done = 0;
    foreach ( $merged as $fluentor_sync_entry ) {
        if ( fluentor_po_entry_is_translated( $fluentor_sync_entry, $fluentor_sync_nplurals ) ) {
            $fluentor_sync_done++;
        }
    }
    $fluentor_sync_message = sprintf(
        /* translators: 1: strings added untranslated, 2: strings pre-filled from a similar string, 3: translated strings, 4: total strings */
        __( 'Sync: %1$s new strings added untranslated; %2$s changed strings pre-filled from similar ones and marked fuzzy for review (they count as translated). Now %3$s of %4$s translated.', 'fluentor' ),
        number_format_i18n( $new_count ),
        number_format_i18n( $fuzzy_count ),
        number_format_i18n( $fluentor_sync_done ),
        number_format_i18n( count( $merged ) )
    );
    wp_send_json_success( [
        'message'     => $fluentor_sync_message,
        'new_count'   => $new_count,
        'fuzzy_count' => $fuzzy_count,
        'total'       => count( $merged ),
    ] );
}

add_action( 'wp_ajax_fluentor_sync_translations', 'fluentor_ajax_sync_translations' );
// === fluentor_ajax_delete_translation ===
function fluentor_ajax_delete_translation() {
    if ( !current_user_can( 'manage_options' ) ) {
        wp_send_json_error( [
            'message' => __( 'Permission denied.', 'fluentor' ),
        ], 403 );
    }
    check_ajax_referer( 'fluentor_translation_files', 'fluentor_translation_files_nonce' );
    $project_type = ( isset( $_POST['fluentor_translation_project_type'] ) ? sanitize_key( wp_unslash( $_POST['fluentor_translation_project_type'] ) ) : '' );
    $project_slug = ( isset( $_POST['fluentor_translation_project'] ) ? sanitize_text_field( wp_unslash( $_POST['fluentor_translation_project'] ) ) : '' );
    $locale = ( isset( $_POST['fluentor_translation_locale'] ) ? fluentor_normalize_translation_locale( sanitize_text_field( wp_unslash( $_POST['fluentor_translation_locale'] ) ) ) : '' );
    if ( $project_slug === '' || $locale === '' ) {
        wp_send_json_error( [
            'message' => __( 'Project and locale are required.', 'fluentor' ),
        ], 400 );
    }
    // System/author files are only manageable in Pro; the free build must never
    // delete a WordPress language-pack or a plugin/theme bundled file.
    $fluentor_del_project = fluentor_get_translation_file_project( $project_type, $project_slug );
    $fluentor_del_po = '';
    if ( in_array( $project_type, ['plugin', 'theme'], true ) ) {
        $fluentor_del_loc = fluentor_get_translation_file_location(
            $project_type,
            $project_slug,
            $locale,
            $fluentor_del_project
        );
        if ( $fluentor_del_loc !== '' && $fluentor_del_loc !== 'custom' && !fluentor_translation_locations_active() ) {
            wp_send_json_error( [
                'message' => __( 'System and author translation files are protected in the free version; upgrade to Pro to manage them.', 'fluentor' ),
            ], 403 );
        }
        if ( $fluentor_del_loc !== '' ) {
            $fluentor_del_po = fluentor_get_active_translation_po_path(
                $project_type,
                $project_slug,
                $locale,
                $fluentor_del_project
            );
        }
    }
    $result = fluentor_delete_translation_files(
        $project_type,
        $project_slug,
        $locale,
        $fluentor_del_po
    );
    if ( $result['success'] ) {
        wp_send_json_success( $result );
    } else {
        wp_send_json_error( $result );
    }
}

add_action( 'wp_ajax_fluentor_delete_translation', 'fluentor_ajax_delete_translation' );
/**
 * Delete PO/MO files for a project locale.
 */
// === fluentor_ajax_generate_pot ===
function fluentor_ajax_generate_pot() {
    if ( !current_user_can( 'manage_options' ) ) {
        wp_send_json_error( [
            'message' => __( 'Permission denied.', 'fluentor' ),
        ], 403 );
    }
    check_ajax_referer( 'fluentor_translation_files', 'fluentor_translation_files_nonce' );
    $project_type = ( isset( $_POST['fluentor_translation_project_type'] ) ? sanitize_key( wp_unslash( $_POST['fluentor_translation_project_type'] ) ) : '' );
    $project_slug = ( isset( $_POST['fluentor_translation_project'] ) ? sanitize_text_field( wp_unslash( $_POST['fluentor_translation_project'] ) ) : '' );
    if ( $project_slug === '' ) {
        wp_send_json_error( [
            'message' => __( 'Project is required.', 'fluentor' ),
        ], 400 );
    }
    $project = fluentor_get_translation_file_project( $project_type, $project_slug );
    $result = fluentor_generate_pot_from_source( $project_type, $project_slug, $project );
    if ( $result['success'] ) {
        wp_send_json_success( $result );
    } else {
        wp_send_json_error( $result );
    }
}

add_action( 'wp_ajax_fluentor_generate_pot', 'fluentor_ajax_generate_pot' );
/**
 * Return all available translation file projects.
 *
 * @return array
 */
// === fluentor_ajax_restore_backup+fluentor_ajax_diff_backup ===
function fluentor_ajax_restore_backup() {
    if ( !current_user_can( 'manage_options' ) ) {
        wp_send_json_error( [
            'message' => __( 'Permission denied.', 'fluentor' ),
        ], 403 );
    }
    check_ajax_referer( 'fluentor_translation_files', 'fluentor_translation_files_nonce' );
    $project_type = ( isset( $_POST['fluentor_translation_project_type'] ) ? sanitize_key( wp_unslash( $_POST['fluentor_translation_project_type'] ) ) : '' );
    $project_slug = ( isset( $_POST['fluentor_translation_project'] ) ? sanitize_text_field( wp_unslash( $_POST['fluentor_translation_project'] ) ) : '' );
    $locale = ( isset( $_POST['fluentor_translation_locale'] ) ? fluentor_normalize_translation_locale( sanitize_text_field( wp_unslash( $_POST['fluentor_translation_locale'] ) ) ) : '' );
    $backup_path = ( isset( $_POST['backup_path'] ) ? sanitize_text_field( wp_unslash( $_POST['backup_path'] ) ) : '' );
    if ( $project_slug === '' || $locale === '' || !fluentor_is_safe_translation_backup_path( $backup_path ) ) {
        wp_send_json_error( [
            'message' => __( 'Invalid backup file.', 'fluentor' ),
        ], 400 );
    }
    $po_path = fluentor_editor_target_po_path(
        $project_type,
        $project_slug,
        $locale,
        fluentor_get_translation_file_project( $project_type, $project_slug )
    )[0];
    if ( !copy( $backup_path, $po_path ) ) {
        wp_send_json_error( [
            'message' => __( 'Could not restore backup.', 'fluentor' ),
        ], 500 );
    }
    fluentor_compile_mo_file( $po_path, preg_replace( '/\\.po$/i', '.mo', $po_path ) );
    wp_send_json_success( [
        'message' => __( 'Backup restored. Reloading page…', 'fluentor' ),
    ] );
}

add_action( 'wp_ajax_fluentor_restore_backup', 'fluentor_ajax_restore_backup' );
/**
 * AJAX handler: diff current PO against a backup.
 */
function fluentor_ajax_diff_backup() {
    if ( !current_user_can( 'manage_options' ) ) {
        wp_send_json_error( [
            'message' => __( 'Permission denied.', 'fluentor' ),
        ], 403 );
    }
    check_ajax_referer( 'fluentor_translation_files', 'fluentor_translation_files_nonce' );
    $project_type = ( isset( $_POST['fluentor_translation_project_type'] ) ? sanitize_key( wp_unslash( $_POST['fluentor_translation_project_type'] ) ) : '' );
    $project_slug = ( isset( $_POST['fluentor_translation_project'] ) ? sanitize_text_field( wp_unslash( $_POST['fluentor_translation_project'] ) ) : '' );
    $locale = ( isset( $_POST['fluentor_translation_locale'] ) ? fluentor_normalize_translation_locale( sanitize_text_field( wp_unslash( $_POST['fluentor_translation_locale'] ) ) ) : '' );
    $backup_path = ( isset( $_POST['backup_path'] ) ? sanitize_text_field( wp_unslash( $_POST['backup_path'] ) ) : '' );
    if ( $project_slug === '' || $locale === '' || !fluentor_is_safe_translation_backup_path( $backup_path ) ) {
        wp_send_json_error( [
            'message' => __( 'Invalid backup file.', 'fluentor' ),
        ], 400 );
    }
    $po_path = fluentor_editor_target_po_path(
        $project_type,
        $project_slug,
        $locale,
        fluentor_get_translation_file_project( $project_type, $project_slug )
    )[0];
    $diff = fluentor_diff_po_files( $po_path, $backup_path );
    wp_send_json_success( [
        'diff' => $diff,
    ] );
}

add_action( 'wp_ajax_fluentor_diff_backup', 'fluentor_ajax_diff_backup' );
// === fluentor_ajax_translation_memory ===
function fluentor_ajax_translation_memory() {
    if ( !current_user_can( 'manage_options' ) ) {
        wp_send_json_error( [
            'message' => __( 'Permission denied.', 'fluentor' ),
        ], 403 );
    }
    check_ajax_referer( 'fluentor_translation_files', 'fluentor_translation_files_nonce' );
    $project_type = ( isset( $_POST['fluentor_translation_project_type'] ) ? sanitize_key( wp_unslash( $_POST['fluentor_translation_project_type'] ) ) : '' );
    $project_slug = ( isset( $_POST['fluentor_translation_project'] ) ? sanitize_text_field( wp_unslash( $_POST['fluentor_translation_project'] ) ) : '' );
    $locale = ( isset( $_POST['fluentor_translation_locale'] ) ? fluentor_normalize_translation_locale( sanitize_text_field( wp_unslash( $_POST['fluentor_translation_locale'] ) ) ) : '' );
    $query = ( isset( $_POST['query'] ) ? sanitize_text_field( wp_unslash( $_POST['query'] ) ) : '' );
    if ( $project_slug === '' || $locale === '' || $query === '' ) {
        wp_send_json_success( [
            'suggestions' => [],
        ] );
    }
    $project = fluentor_get_translation_file_project( $project_type, $project_slug );
    $catalog = fluentor_load_translation_catalog(
        $project_type,
        $project_slug,
        $locale,
        $project
    );
    $suggestions = [];
    $query_lower = strtolower( $query );
    foreach ( $catalog as $entry ) {
        $mid = ( isset( $entry['msgid'] ) ? (string) $entry['msgid'] : '' );
        $mstr = ( isset( $entry['msgstr'] ) ? (string) $entry['msgstr'] : '' );
        if ( $mstr === '' || $mid === $query ) {
            continue;
        }
        $src_words = array_filter( explode( ' ', $query_lower ) );
        $tgt_words = array_filter( explode( ' ', strtolower( $mid ) ) );
        $common = array_intersect( $src_words, $tgt_words );
        if ( count( $common ) >= 2 || count( $common ) >= 1 && strlen( $query ) > 15 ) {
            $suggestions[] = [
                'source' => mb_substr( $mid, 0, 150 ),
                'target' => mb_substr( $mstr, 0, 150 ),
                'score'  => count( $common ),
            ];
        }
        if ( count( $suggestions ) >= 5 ) {
            break;
        }
    }
    usort( $suggestions, function ( $a, $b ) {
        return $b['score'] - $a['score'];
    } );
    wp_send_json_success( [
        'suggestions' => $suggestions,
    ] );
}

add_action( 'wp_ajax_fluentor_translation_memory', 'fluentor_ajax_translation_memory' );
// === fluentor_ajax_batch_compile ===
function fluentor_ajax_batch_compile() {
    if ( !current_user_can( 'manage_options' ) ) {
        wp_send_json_error( [
            'message' => __( 'Permission denied.', 'fluentor' ),
        ], 403 );
    }
    check_ajax_referer( 'fluentor_translation_files', 'fluentor_translation_files_nonce' );
    $project_type = ( isset( $_POST['fluentor_translation_project_type'] ) ? sanitize_key( wp_unslash( $_POST['fluentor_translation_project_type'] ) ) : '' );
    $project_slug = ( isset( $_POST['fluentor_translation_project'] ) ? sanitize_text_field( wp_unslash( $_POST['fluentor_translation_project'] ) ) : '' );
    $locale = ( isset( $_POST['fluentor_translation_locale'] ) ? fluentor_normalize_translation_locale( sanitize_text_field( wp_unslash( $_POST['fluentor_translation_locale'] ) ) ) : '' );
    $format = ( isset( $_POST['format'] ) ? sanitize_key( wp_unslash( $_POST['format'] ) ) : 'all' );
    if ( $project_slug === '' || $locale === '' ) {
        wp_send_json_error( [
            'message' => __( 'Project and locale are required.', 'fluentor' ),
        ], 400 );
    }
    $project = fluentor_get_translation_file_project( $project_type, $project_slug );
    $po_path = fluentor_editor_target_po_path(
        $project_type,
        $project_slug,
        $locale,
        $project
    )[0];
    if ( !file_exists( $po_path ) ) {
        wp_send_json_error( [
            'message' => __( 'No PO file found.', 'fluentor' ),
        ], 400 );
    }
    $results = [];
    if ( $format === 'mo' || $format === 'all' ) {
        $mo_path = preg_replace( '/\\.po$/i', '.mo', $po_path );
        $results[] = ( fluentor_compile_mo_file( $po_path, $mo_path ) ? __( 'MO compiled', 'fluentor' ) : __( 'MO failed', 'fluentor' ) );
    }
    if ( $format === 'json' || $format === 'all' ) {
        $domain = fluentor_get_project_textdomain( $project_type, $project );
        $json_path = preg_replace( '/\\.po$/i', '.json', $po_path );
        $results[] = ( fluentor_compile_json_file( $po_path, $json_path, $domain ) ? __( 'JSON compiled', 'fluentor' ) : __( 'JSON failed', 'fluentor' ) );
    }
    if ( $format === 'php' || $format === 'all' ) {
        $domain = fluentor_get_project_textdomain( $project_type, $project );
        $php_path = preg_replace( '/\\.po$/i', '.l10n.php', $po_path );
        $results[] = ( fluentor_compile_php_file( $po_path, $php_path, $domain ) ? __( 'PHP compiled', 'fluentor' ) : __( 'PHP failed', 'fluentor' ) );
    }
    wp_send_json_success( [
        'message' => implode( ', ', $results ),
        'results' => $results,
    ] );
}

add_action( 'wp_ajax_fluentor_batch_compile', 'fluentor_ajax_batch_compile' );
// === fluentor_ajax_install_script_translations+fluentor_ajax_compile_script_translations ===
/**
 * AJAX handler: install the official WordPress.org script-translation files for
 * a project + locale (covers JS/block strings). Writes into Fluentor's own
 * uploads store, plus the system languages dir when the Pro locations feature
 * is active.
 *
 * @return void
 */
function fluentor_ajax_install_script_translations() {
    if ( !current_user_can( 'manage_options' ) ) {
        wp_send_json_error( [
            'message' => __( 'Permission denied.', 'fluentor' ),
        ], 403 );
    }
    check_ajax_referer( 'fluentor_translation_files', 'fluentor_translation_files_nonce' );
    $project_type = ( isset( $_POST['fluentor_translation_project_type'] ) ? sanitize_key( wp_unslash( $_POST['fluentor_translation_project_type'] ) ) : '' );
    $project_slug = ( isset( $_POST['fluentor_translation_project'] ) ? sanitize_text_field( wp_unslash( $_POST['fluentor_translation_project'] ) ) : '' );
    $locale = ( isset( $_POST['fluentor_translation_locale'] ) ? fluentor_normalize_translation_locale( sanitize_text_field( wp_unslash( $_POST['fluentor_translation_locale'] ) ) ) : '' );
    if ( $project_slug === '' || $locale === '' ) {
        wp_send_json_error( [
            'message' => __( 'Project and locale are required.', 'fluentor' ),
        ], 400 );
    }
    $project = fluentor_get_translation_file_project( $project_type, $project_slug );
    if ( empty( $project ) ) {
        wp_send_json_error( [
            'message' => __( 'The project could not be found.', 'fluentor' ),
        ], 400 );
    }
    $res = fluentor_install_official_script_translations( $project_type, $project, $locale );
    if ( $res['installed'] > 0 ) {
        /* translators: %d: number of installed files */
        wp_send_json_success( [
            'message'   => sprintf( __( 'Installed %d script translation file(s). Clear caches and reload — JavaScript strings should now translate.', 'fluentor' ), $res['installed'] ),
            'installed' => $res['installed'],
        ] );
    }
    wp_send_json_error( [
        'message' => ( $res['message'] !== '' ? $res['message'] : __( 'No script translation files were installed.', 'fluentor' ) ),
    ] );
}

add_action( 'wp_ajax_fluentor_install_script_translations', 'fluentor_ajax_install_script_translations' );
/**
 * AJAX handler: compile script-translation JSON files from the project's own
 * translated catalog, for every script translation the project registers.
 * Works for any plugin/theme (including premium themes not on WordPress.org).
 *
 * @return void
 */
function fluentor_ajax_compile_script_translations() {
    if ( !current_user_can( 'manage_options' ) ) {
        wp_send_json_error( [
            'message' => __( 'Permission denied.', 'fluentor' ),
        ], 403 );
    }
    check_ajax_referer( 'fluentor_translation_files', 'fluentor_translation_files_nonce' );
    $project_type = ( isset( $_POST['fluentor_translation_project_type'] ) ? sanitize_key( wp_unslash( $_POST['fluentor_translation_project_type'] ) ) : '' );
    $project_slug = ( isset( $_POST['fluentor_translation_project'] ) ? sanitize_text_field( wp_unslash( $_POST['fluentor_translation_project'] ) ) : '' );
    $locale = ( isset( $_POST['fluentor_translation_locale'] ) ? fluentor_normalize_translation_locale( sanitize_text_field( wp_unslash( $_POST['fluentor_translation_locale'] ) ) ) : '' );
    if ( $project_slug === '' || $locale === '' ) {
        wp_send_json_error( [
            'message' => __( 'Project and locale are required.', 'fluentor' ),
        ], 400 );
    }
    $project = fluentor_get_translation_file_project( $project_type, $project_slug );
    if ( empty( $project ) ) {
        wp_send_json_error( [
            'message' => __( 'The project could not be found.', 'fluentor' ),
        ], 400 );
    }
    $catalog = fluentor_load_translation_catalog(
        $project_type,
        $project_slug,
        $locale,
        $project
    );
    $res = fluentor_compile_script_translations(
        $project_type,
        $project,
        $locale,
        $catalog
    );
    if ( $res['installed'] > 0 ) {
        wp_send_json_success( [
            'message'   => $res['message'],
            'installed' => $res['installed'],
            'targets'   => $res['targets'],
        ] );
    }
    wp_send_json_error( [
        'message' => ( $res['message'] !== '' ? $res['message'] : __( 'No script translation files were compiled.', 'fluentor' ) ),
    ] );
}

add_action( 'wp_ajax_fluentor_compile_script_translations', 'fluentor_ajax_compile_script_translations' );
// phpcs:enable WordPress.WP.AlternativeFunctions