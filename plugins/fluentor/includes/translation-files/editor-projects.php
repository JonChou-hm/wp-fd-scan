<?php

/**
 * Translation file editor — Themes & Plugins tabs
 *
 * @package Fluentor
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
// Reads/writes local translation files directly, mirroring editor.php.
// phpcs:disable WordPress.WP.AlternativeFunctions
/**
 * Render the Themes and Plugins tabs: project list, detail view with
 * the translation editor, and backups.
 *
 * @param string $tab             Active tab.
 * @param string $project_type    Active project type.
 * @param string $project_slug    Active project slug.
 * @param string $locale          Active locale.
 * @param array  $projects        Discovered theme/plugin projects.
 * @param array  $project         Active project definition.
 * @param array  $filtered_catalog Filtered catalog entries.
 * @param array  $catalog         Full (unfiltered) catalog, for the PO source fallback.
 * @param string $filter          Active filter.
 * @param string $search          Active search term.
 * @return void
 */
function fluentor_render_translation_files_projects_tab(
    $tab,
    $project_type,
    $project_slug,
    $locale,
    $projects,
    $project,
    $filtered_catalog,
    $catalog,
    $filter,
    $search
) {
    // Themes & Plugins tabs: table list → click → separate detail view
    foreach ( [
        'themes'  => 'theme',
        'plugins' => 'plugin',
    ] as $ts => $tpt ) {
        $ta = ( $tab === $ts ? ' active' : '' );
        echo '<div id="fluentor-tab-' . esc_attr( $ts ) . '" class="fluentor-tab-content' . esc_attr( $ta ) . '">';
        $pft = ( isset( $projects[$tpt] ) ? $projects[$tpt] : [] );
        // If a project is selected and matches this tab type, show ONLY the detail view
        if ( $project_slug !== '' && $project_type === $tpt && !empty( $project ) ) {
            // Project header
            echo '<div class="postbox fluentor-section"><h2 class="hndle"><span>' . esc_html( $project['name'] ) . '</span></h2><div class="inside">';
            $template_path = fluentor_get_translation_template_path( $tpt, $project_slug, $project );
            $has_pot = $template_path !== '' && file_exists( $template_path );
            $pot_meta = ( $has_pot ? fluentor_count_po_metadata( $template_path ) : null );
            echo '<p><strong>' . esc_html__( 'Text domain', 'fluentor' ) . ':</strong> <code>' . esc_html( fluentor_get_project_textdomain( $tpt, $project ) ) . '</code></p>';
            if ( $has_pot ) {
                $pot_info = fluentor_get_po_file_info( $template_path );
                echo '<p><strong>' . esc_html__( 'Template', 'fluentor' ) . ':</strong> ' . esc_html( sprintf(
                    /* translators: 1: number of strings, 2: number of words, 3: file size */
                    __( '%1$d strings • %2$d words • %3$s', 'fluentor' ),
                    $pot_meta['total_strings'],
                    $pot_info['words'],
                    size_format( $pot_info['size'] )
                ) ) . ' — <code>' . esc_html( basename( $template_path ) ) . '</code></p>';
            } else {
                echo '<p class="description">' . esc_html__( 'No POT template found.', 'fluentor' ) . ' ';
                echo '<button type="button" id="fluentor-generate-pot" class="button button-small" data-project-type="' . esc_attr( $tpt ) . '" data-project-slug="' . esc_attr( $project_slug ) . '">' . esc_html__( 'Generate from source', 'fluentor' ) . '</button>';
                echo '<span id="fluentor-generate-pot-status" style="margin-left:8px;font-size:12px;display:none;"></span>';
                echo '</p>';
            }
            echo '</div></div>';
            // Discovered locales
            $discovered = fluentor_discover_translation_files( $tpt, $project_slug, $project );
            $all_domains = fluentor_get_all_project_textdomains( $tpt, $project );
            if ( function_exists( 'fluentor_add_debug_log' ) ) {
                fluentor_add_debug_log( 'Translation discovery results', 'DEBUG', [
                    'tab'          => $ts,
                    'project'      => $project_slug,
                    'locale_count' => count( $discovered ),
                    'locales'      => array_keys( $discovered ),
                    'domains'      => $all_domains,
                ] );
            }
            // While a locale is open in the editor below, the full "Existing
            // translations" list + "New translation" panel is replaced by the
            // compact current-file strip rendered in the else branch — the
            // editor view stays focused on the pair, progress and the rows.
            if ( $locale === '' ) {
                echo '<div class="postbox fluentor-section"><h2 class="hndle"><span>' . esc_html__( 'Existing translations', 'fluentor' ) . '</span></h2><div class="inside">';
                if ( count( $all_domains ) > 1 ) {
                    /* translators: 1: number of text domains, 2: comma-separated list of text domain names */
                    echo '<p class="description">' . esc_html( sprintf( __( 'Uses %1$d text domains: %2$s', 'fluentor' ), count( $all_domains ), implode( ', ', $all_domains ) ) ) . '</p>';
                }
                if ( !empty( $discovered ) ) {
                    echo '<table class="widefat striped" style="margin-bottom:16px;"><thead><tr>';
                    echo '<th>' . esc_html__( 'Language', 'fluentor' ) . '</th>';
                    echo '<th>' . esc_html__( 'Progress', 'fluentor' ) . '</th>';
                    echo '<th>' . esc_html__( 'Strings', 'fluentor' ) . '</th>';
                    echo '<th>' . esc_html__( 'Missing', 'fluentor' ) . '</th>';
                    echo '<th>' . esc_html__( 'Modified', 'fluentor' ) . '</th>';
                    echo '<th>' . esc_html__( 'Source', 'fluentor' ) . '</th>';
                    echo '<th>' . esc_html__( 'File info', 'fluentor' ) . '</th>';
                    echo '<th>' . esc_html__( 'Actions', 'fluentor' ) . '</th>';
                    echo '</tr></thead><tbody>';
                    foreach ( $discovered as $dl ) {
                        $dl_link = add_query_arg( [
                            'page'         => 'fluentor-translation-files',
                            'tab'          => $ts,
                            'project_type' => $tpt,
                            'project'      => $project_slug,
                            'locale'       => $dl['locale'],
                            'language'     => $dl['locale'],
                        ], admin_url( 'admin.php' ) );
                        $locale_info = fluentor_get_locale_info( $dl['locale'] );
                        $locale_name = $locale_info['name'];
                        $locale_flag = $locale_info['flag'];
                        $is_mo_only = !empty( $dl['mo_only'] );
                        $po_path_for_info = ( !empty( $dl['po_path'] ) ? $dl['po_path'] : $dl['mo_path'] );
                        $po_file_info = ( !empty( $dl['po_path'] ) ? fluentor_get_po_file_info( $dl['po_path'] ) : [
                            'words' => 0,
                            'chars' => 0,
                            'size'  => filesize( $dl['mo_path'] ),
                        ] );
                        $source_label = ( $po_path_for_info ? fluentor_classify_po_path(
                            $po_path_for_info,
                            $tpt,
                            $project_slug,
                            $project
                        ) : '—' );
                        $file_info_display = ( $dl['mo_path'] && !empty( $dl['mo_path'] ) ? basename( $dl['mo_path'] ) : basename( $dl['po_path'] ) );
                        $delete_url = add_query_arg( [
                            'page'                             => 'fluentor-translation-files',
                            'tab'                              => $ts,
                            'project_type'                     => $tpt,
                            'project'                          => $project_slug,
                            'fluentor_delete_locale'           => $dl['locale'],
                            'fluentor_translation_files_nonce' => wp_create_nonce( 'fluentor_translation_files' ),
                        ], admin_url( 'admin.php' ) );
                        echo '<tr>';
                        echo '<td><strong><a href="' . esc_url( $dl_link ) . '">' . (( $locale_flag !== '' ? esc_html( $locale_flag ) . ' ' : '' )) . esc_html( $locale_name ) . '</a></strong><br><small class="description">' . esc_html( $dl['locale'] ) . '</small></td>';
                        echo '<td><div class="fluentor-progress" style="height:8px;margin:0;"><div class="fluentor-progress-bar" role="progressbar" style="width:' . esc_attr( $dl['progress'] ) . '%"></div></div> ' . esc_html( sprintf( '%d%%', $dl['progress'] ) ) . '</td>';
                        echo '<td>' . esc_html( number_format_i18n( $dl['total_strings'] ) ) . '</td>';
                        echo '<td>' . esc_html( number_format_i18n( $dl['missing_strings'] ) ) . '</td>';
                        echo '<td>' . esc_html( $dl['last_modified'] ) . '</td>';
                        echo '<td class="description" style="font-size:11px;">' . esc_html( $source_label ) . (( $is_mo_only ? ' <span style="color:#f0ad4e;font-weight:600;" title="' . esc_attr__( 'Only compiled .mo file found, no editable .po source', 'fluentor' ) . '">' . esc_html__( 'MO only', 'fluentor' ) . '</span>' : '' )) . '</td>';
                        echo '<td class="description" style="font-size:11px;"><code>' . esc_html( $file_info_display ) . '</code></td>';
                        /* translators: 1: locale, 2: project name */
                        echo '<td><a href="' . esc_url( $delete_url ) . '" class="button button-small button-link-delete" onclick="return confirm(\'' . esc_js( sprintf( __( 'Delete %1$s translation for %2$s? This cannot be undone.', 'fluentor' ), $dl['locale'], $project['name'] ) ) . '\')">' . esc_html__( 'Delete', 'fluentor' ) . '</a></td>';
                        echo '</tr>';
                    }
                    echo '</tbody></table>';
                } else {
                    echo '<p><em>' . esc_html__( 'No translation files yet.', 'fluentor' ) . '</em></p>';
                }
                // Visual separator and New translation sub-heading
                echo '<hr style="border:0;border-top:1px solid #d8dde6;margin:20px 0 16px;">';
                echo '<p class="fluentor-nt-heading">' . esc_html__( 'New translation', 'fluentor' ) . '</p>';
                // "New translation" — segmented panel. Each action is its own
                // labelled section so it reads intentionally at every width instead
                // of collapsing into a row of loose controls on small screens.
                echo '<form method="post" action="' . esc_url( admin_url( 'admin.php?page=fluentor-translation-files' ) ) . '" enctype="multipart/form-data" class="fluentor-nt-form">';
                wp_nonce_field( 'fluentor_translation_files', 'fluentor_translation_files_nonce' );
                echo '<input type="hidden" name="fluentor_translation_tab" value="' . esc_attr( $ts ) . '" /><input type="hidden" name="fluentor_translation_project_type" value="' . esc_attr( $tpt ) . '" /><input type="hidden" name="fluentor_translation_project" value="' . esc_attr( $project_slug ) . '" />';
                echo '<div class="fluentor-nt-grid">';
                // Section: New locale (create). All actions in this form target the
                // locale chosen here, so the picker lives in this section.
                echo '<div class="fluentor-nt-section">';
                echo '<h4 class="fluentor-nt-section-title">' . esc_html__( 'New locale', 'fluentor' ) . '</h4>';
                echo '<p class="fluentor-nt-section-desc">' . esc_html__( 'Create an empty translation file for a locale.', 'fluentor' ) . '</p>';
                echo '<div class="fluentor-nt-controls">';
                $available_locales = fluentor_get_available_translation_locales();
                echo '<span class="fluentor-nt-control fluentor-nt-locale">';
                echo '<label for="fluentor_translation_locale_' . esc_attr( $ts ) . '">' . esc_html__( 'Locale', 'fluentor' ) . '</label>';
                echo '<select id="fluentor_translation_locale_' . esc_attr( $ts ) . '" name="fluentor_translation_locale">';
                echo '<option value="">— ' . esc_html__( 'Select locale', 'fluentor' ) . ' —</option>';
                foreach ( $available_locales as $al ) {
                    $al_code = $al['code'];
                    $al_name = $al['name'];
                    $al_native = ( !empty( $al['native'] ) ? $al['native'] : '' );
                    $al_flag = ( !empty( $al['country'] ) ? fluentor_country_to_flag( $al['country'] ) : '' );
                    $display = $al_flag . ' ' . $al_name . (( $al_native !== '' && $al_native !== $al_name ? ' — ' . $al_native : '' )) . ' (' . $al_code . ')';
                    echo '<option value="' . esc_attr( $al_code ) . '"' . (( $al_code === $locale ? ' selected' : '' )) . '>' . esc_html( $display ) . '</option>';
                }
                echo '</select>';
                echo '</span>';
                echo '<span class="fluentor-nt-control fluentor-nt-create">';
                echo '<button type="submit" class="button button-primary" name="fluentor_translation_create_locale" value="1">' . esc_html__( 'Create locale', 'fluentor' ) . '</button>';
                echo '</span>';
                echo '</div>';
                echo '</div>';
                // Section: Copy or import
                echo '<div class="fluentor-nt-section">';
                echo '<h4 class="fluentor-nt-section-title">' . esc_html__( 'Copy or import', 'fluentor' ) . '</h4>';
                echo '<p class="fluentor-nt-section-desc">' . esc_html__( 'Start from an existing locale or fetch the official translation for the selected locale.', 'fluentor' ) . '</p>';
                echo '<div class="fluentor-nt-controls">';
                if ( !empty( $discovered ) ) {
                    echo '<span class="fluentor-nt-control fluentor-nt-copy">';
                    echo '<label>' . esc_html__( 'Copy from:', 'fluentor' ) . '</label>';
                    echo '<select name="fluentor_translation_copy_from"><option value="">— ' . esc_html__( 'None', 'fluentor' ) . ' —</option>';
                    foreach ( $discovered as $dl ) {
                        echo '<option value="' . esc_attr( $dl['locale'] ) . '">' . esc_html( $dl['locale'] ) . '</option>';
                    }
                    echo '</select>';
                    echo '</span>';
                }
                echo '<span class="fluentor-nt-control fluentor-nt-import">';
                echo '<button type="submit" class="button button-secondary" name="fluentor_translation_import_public" value="1">' . esc_html__( 'Import from WP.org', 'fluentor' ) . '</button>';
                echo '</span>';
                echo '</div>';
                echo '</div>';
                // Section: Upload your own file
                echo '<div class="fluentor-nt-section">';
                echo '<h4 class="fluentor-nt-section-title">' . esc_html__( 'Upload your own', 'fluentor' ) . '</h4>';
                echo '<p class="fluentor-nt-section-desc">' . esc_html__( 'Replace the selected locale with a .po file you already have.', 'fluentor' ) . '</p>';
                echo '<div class="fluentor-nt-controls">';
                echo '<span class="fluentor-nt-control fluentor-nt-upload">';
                echo '<label for="fluentor_translation_po_upload_' . esc_attr( $ts ) . '">' . esc_html__( 'PO file', 'fluentor' ) . '</label>';
                echo '<input type="file" id="fluentor_translation_po_upload_' . esc_attr( $ts ) . '" name="fluentor_translation_po_upload" accept=".po" />';
                echo '<button type="submit" class="button button-secondary" name="fluentor_translation_upload_po" value="1">' . esc_html__( 'Upload', 'fluentor' ) . '</button>';
                echo '</span>';
                echo '</div>';
                echo '</div>';
                echo '</div>';
                // .fluentor-nt-grid
                echo '</form>';
                echo '</div></div>';
            } else {
                // === Editor view: compact current-file strip ===
                // While a locale is open in the editor, the full list and the
                // "New translation" panel are hidden in favour of the pair,
                // progress and download actions at a glance.
                if ( !empty( $discovered ) && isset( $discovered[$locale] ) ) {
                    $fluentor_cur = $discovered[$locale];
                    $fluentor_cur_info = fluentor_get_locale_info( $locale );
                    $fluentor_cur_total = (int) $fluentor_cur['total_strings'];
                    $fluentor_cur_missing = (int) $fluentor_cur['missing_strings'];
                    $fluentor_cur_done = max( 0, $fluentor_cur_total - $fluentor_cur_missing );
                    $fluentor_cur_pct = ( $fluentor_cur_total > 0 ? (int) round( $fluentor_cur_done / $fluentor_cur_total * 100 ) : 0 );
                    echo '<div class="postbox fluentor-section"><div class="inside fluentor-current-file">';
                    echo '<span class="fluentor-current-file-locale">' . (( $fluentor_cur_info['flag'] !== '' ? esc_html( $fluentor_cur_info['flag'] ) . ' ' : '' )) . '<strong>' . esc_html( $fluentor_cur_info['name'] ) . '</strong> <code>' . esc_html( $locale ) . '</code></span>';
                    echo '<span class="fluentor-current-file-progress"><span class="fluentor-progress" style="height:8px;"><span class="fluentor-progress-bar" role="progressbar" style="width:' . esc_attr( $fluentor_cur_pct ) . '%"></span></span>';
                    /* translators: 1: percent, 2: translated count, 3: total count */
                    echo '<span class="fluentor-current-file-meta">' . esc_html( sprintf(
                        __( '%1$d%% · %2$s of %3$s translated', 'fluentor' ),
                        $fluentor_cur_pct,
                        number_format_i18n( $fluentor_cur_done ),
                        number_format_i18n( $fluentor_cur_total )
                    ) ) . '</span></span>';
                    $fluentor_cur_active_po = fluentor_get_active_translation_po_path(
                        $tpt,
                        $project_slug,
                        $locale,
                        $project
                    );
                    if ( file_exists( $fluentor_cur_active_po ) ) {
                        echo '<span class="fluentor-current-file-actions">';
                        $fluentor_dl_po = add_query_arg( [
                            'page'                             => 'fluentor-translation-files',
                            'fluentor_download'                => 'po',
                            'project_type'                     => $tpt,
                            'project'                          => $project_slug,
                            'locale'                           => $locale,
                            'fluentor_translation_files_nonce' => wp_create_nonce( 'fluentor_translation_files' ),
                        ], admin_url( 'admin.php' ) );
                        echo '<a href="' . esc_url( $fluentor_dl_po ) . '" class="button">' . esc_html__( 'Download PO', 'fluentor' ) . '</a>';
                        $fluentor_dl_mo = add_query_arg( [
                            'page'                             => 'fluentor-translation-files',
                            'fluentor_download'                => 'mo',
                            'project_type'                     => $tpt,
                            'project'                          => $project_slug,
                            'locale'                           => $locale,
                            'fluentor_translation_files_nonce' => wp_create_nonce( 'fluentor_translation_files' ),
                        ], admin_url( 'admin.php' ) );
                        echo '<a href="' . esc_url( $fluentor_dl_mo ) . '" class="button">' . esc_html__( 'Download MO', 'fluentor' ) . '</a>';
                        $fluentor_dl_zip = add_query_arg( [
                            'page'                             => 'fluentor-translation-files',
                            'fluentor_download'                => 'zip',
                            'project_type'                     => $tpt,
                            'project'                          => $project_slug,
                            'locale'                           => $locale,
                            'fluentor_translation_files_nonce' => wp_create_nonce( 'fluentor_translation_files' ),
                        ], admin_url( 'admin.php' ) );
                        echo '<a href="' . esc_url( $fluentor_dl_zip ) . '" class="button" title="' . esc_attr__( 'Zip of every compiled format, ready to install in wp-content/languages', 'fluentor' ) . '">' . esc_html__( 'Download all formats', 'fluentor' ) . '</a>';
                        echo '</span>';
                    }
                    echo '</div></div>';
                }
            }
            // Editor section (only when locale is selected)
            if ( $locale !== '' ) {
                if ( function_exists( 'fluentor_add_debug_log' ) ) {
                    fluentor_add_debug_log( 'Editor section rendering', 'DEBUG', [
                        'tab'             => $ts,
                        'project'         => $project_slug,
                        'locale'          => $locale,
                        'catalog_entries' => count( $filtered_catalog ),
                    ] );
                }
                /* translators: 1: project name, 2: locale */
                // Loco-style file tabs for this translation file. Each tab is a
                // panel below; the client switches between them (Editor default).
                $fluentor_active_po = fluentor_get_active_translation_po_path(
                    $tpt,
                    $project_slug,
                    $locale,
                    $project
                );
                $fluentor_active_loc = fluentor_get_translation_file_location(
                    $tpt,
                    $project_slug,
                    $locale,
                    $project
                );
                echo '<div class="fluentor-file-tabs" role="tablist">';
                echo '<button type="button" class="fluentor-file-tab active" data-fluentor-panel="editor" role="tab" aria-selected="true">' . esc_html__( 'Editor', 'fluentor' ) . '</button>';
                echo '<button type="button" class="fluentor-file-tab" data-fluentor-panel="fileinfo" role="tab" aria-selected="false">' . esc_html__( 'File info', 'fluentor' ) . '</button>';
                echo '<button type="button" class="fluentor-file-tab" data-fluentor-panel="restore" role="tab" aria-selected="false">' . esc_html__( 'Restore', 'fluentor' ) . '</button>';
                echo '<button type="button" class="fluentor-file-tab" data-fluentor-panel="delete" role="tab" aria-selected="false">' . esc_html__( 'Delete', 'fluentor' ) . '</button>';
                echo '</div>';
                // Tab panel: Editor (the row-by-row translation table).
                echo '<div class="fluentor-file-panel" id="fluentor-file-panel-editor">';
                /* translators: 1: project name, 2: locale code */
                echo '<div class="postbox fluentor-section fluentor-translation-editor-wrap"><h2 class="hndle"><span>' . esc_html( sprintf( __( 'Editing %1$s — %2$s', 'fluentor' ), $project['name'], $locale ) ) . '</span></h2><div class="inside" style="padding:0;">';
                echo '<form id="fluentor-editor-form" method="post" action="' . esc_url( admin_url( 'admin.php?page=fluentor-translation-files' ) ) . '">';
                wp_nonce_field( 'fluentor_translation_files', 'fluentor_translation_files_nonce' );
                echo '<input type="hidden" name="fluentor_translation_tab" value="' . esc_attr( $ts ) . '" /><input type="hidden" name="fluentor_translation_project_type" value="' . esc_attr( $project_type ) . '" /><input type="hidden" name="fluentor_translation_project" value="' . esc_attr( $project_slug ) . '" /><input type="hidden" name="fluentor_translation_locale" value="' . esc_attr( $locale ) . '" />';
                // PO Header editor fields (inline with editor form for AJAX save)
                $po_path = fluentor_get_active_translation_po_path(
                    $tpt,
                    $project_slug,
                    $locale,
                    $project
                );
                $existing_headers = [];
                if ( file_exists( $po_path ) ) {
                    $existing_headers = fluentor_parse_po_headers( file_get_contents( $po_path ) );
                }
                $header_fields = [
                    'Last-Translator' => __( 'Last Translator', 'fluentor' ),
                    'Language-Team'   => __( 'Language Team', 'fluentor' ),
                    'Plural-Forms'    => __( 'Plural Forms', 'fluentor' ),
                ];
                echo '<details class="fluentor-header-editor" style="margin:0;border-bottom:1px solid #d8dde6;"><summary style="cursor:pointer;padding:8px 20px;background:#f8fafc;font-size:13px;color:#50575e;">' . esc_html__( 'PO Headers', 'fluentor' ) . '</summary>';
                echo '<div style="padding:12px 20px;display:flex;flex-wrap:wrap;gap:10px 24px;">';
                foreach ( $header_fields as $hk => $hl ) {
                    $hv = ( isset( $existing_headers[$hk] ) ? $existing_headers[$hk] : '' );
                    echo '<label style="font-size:12px;"><strong>' . esc_html( $hl ) . ':</strong><br>';
                    echo '<input type="text" name="fluentor_translation_headers[' . esc_attr( $hk ) . ']" value="' . esc_attr( $hv ) . '" class="regular-text" style="width:260px;min-height:28px;" /></label>';
                }
                echo '</div></details>';
                // Toolbar
                echo '<div class="fluentor-editor-toolbar">';
                echo '<input type="text" id="fluentor-live-search" class="regular-text" placeholder="' . esc_attr__( 'Filter strings…', 'fluentor' ) . '" value="' . esc_attr( $search ) . '" style="width:100%;max-width:320px;" />';
                echo '<select id="fluentor-live-filter"><option value="all"' . selected( $filter, 'all', false ) . '>' . esc_html__( 'All strings', 'fluentor' ) . '</option><option value="untranslated"' . selected( $filter, 'untranslated', false ) . '>' . esc_html__( 'Untranslated', 'fluentor' ) . '</option><option value="translated"' . selected( $filter, 'translated', false ) . '>' . esc_html__( 'Translated', 'fluentor' ) . '</option><option value="fuzzy"' . selected( $filter, 'fuzzy', false ) . '>' . esc_html__( 'Fuzzy', 'fluentor' ) . '</option></select>';
                echo '<span id="fluentor-editor-count" style="color:#5b6572;font-size:13px;"></span>';
                echo '<button type="button" id="fluentor-sync" class="button button-secondary" title="' . esc_attr__( 'Scan POT for new strings', 'fluentor' ) . '">' . esc_html__( 'Sync', 'fluentor' ) . '</button>';
                echo '<button type="button" id="fluentor-compile-mo" class="button button-secondary" title="' . esc_attr__( 'Compile MO binary', 'fluentor' ) . '">' . esc_html__( 'Compile MO', 'fluentor' ) . '</button>';
                echo '<button type="button" id="fluentor-compile-json" class="button button-secondary" title="' . esc_attr__( 'Compile JSON for JS/blocks', 'fluentor' ) . '">' . esc_html__( 'Compile JSON', 'fluentor' ) . '</button>';
                echo '<button type="button" id="fluentor-compile-php" class="button button-secondary" title="' . esc_attr__( 'Compile .l10n.php (WP 6.5+)', 'fluentor' ) . '">' . esc_html__( 'Compile PHP', 'fluentor' ) . '</button>';
                echo '<button type="button" id="fluentor-toggle-source" class="button button-secondary" title="' . esc_attr__( 'Toggle PO source view with syntax highlighting', 'fluentor' ) . '">' . esc_html__( 'PO Source', 'fluentor' ) . '</button>';
                echo '<button type="button" id="fluentor-save-ajax" class="button button-primary button-large">' . esc_html__( 'Save', 'fluentor' ) . '</button>';
                echo '<span id="fluentor-unsaved-indicator" style="display:none;color:#f0ad4e;font-weight:700;margin-left:6px;" title="' . esc_attr__( 'You have unsaved changes', 'fluentor' ) . '">★</span>';
                echo '<span id="fluentor-save-status" style="margin-left:8px;font-size:13px;display:none;"></span>';
                echo '</div>';
                // PO source view with syntax highlighting (hidden by default)
                $po_override_path = fluentor_get_active_translation_po_path(
                    $tpt,
                    $project_slug,
                    $locale,
                    $project
                );
                $raw_po = ( file_exists( $po_override_path ) ? file_get_contents( $po_override_path ) : fluentor_build_po_content( $catalog, $project, $locale ) );
                echo '<div id="fluentor-po-source-view" style="display:none;margin:0;border-bottom:1px solid #d8dde6;">';
                // Toolbar for the source view
                echo '<div style="display:flex;align-items:center;gap:8px;padding:8px 16px;background:#f0f0f1;border-bottom:1px solid #d8dde6;">';
                echo '<button type="button" id="fluentor-source-view-toggle" class="button button-small">' . esc_html__( 'Raw', 'fluentor' ) . '</button>';
                echo '<button type="button" id="fluentor-source-view-copy" class="button button-small">' . esc_html__( 'Copy', 'fluentor' ) . '</button>';
                echo '<input type="text" id="fluentor-source-view-find" class="regular-text" placeholder="' . esc_attr__( 'Find in source…', 'fluentor' ) . '" style="width:200px;min-height:28px;margin-left:auto;" />';
                echo '<span id="fluentor-source-view-status" style="font-size:12px;color:#5b6572;"></span>';
                echo '</div>';
                // Highlighted view (default)
                echo '<pre id="fluentor-po-source-highlight" class="fluentor-po-source-code" style="margin:0;padding:12px 16px;max-height:70vh;overflow-y:auto;font-family:monospace;font-size:12px;line-height:1.7;background:#f8fafc;border:0;white-space:pre-wrap;word-break:break-word;" dir="ltr"></pre>';
                // Raw textarea (hidden by default)
                echo '<textarea id="fluentor-po-source-text" readonly style="display:none;width:100%;min-height:400px;font-family:monospace;font-size:12px;padding:16px;border:0;resize:vertical;background:#f8fafc;" dir="ltr">' . esc_textarea( $raw_po ) . '</textarea>';
                echo '</div>';
                echo '<div class="fluentor-translation-editor" role="table" aria-label="' . esc_attr__( 'Translation editor', 'fluentor' ) . '"><div class="fluentor-editor-header" role="row"><div class="fluentor-editor-header-source fluentor-sortable" role="columnheader" data-sort="source" tabindex="0" aria-sort="none">' . esc_html__( 'Source text', 'fluentor' ) . ' <span class="fluentor-sort-icon"></span></div><div class="fluentor-editor-header-target fluentor-sortable" role="columnheader" data-sort="target" tabindex="0" aria-sort="none">' . esc_html__( 'Translation', 'fluentor' ) . ' <span class="fluentor-sort-icon"></span></div></div><div class="fluentor-editor-body" role="rowgroup">';
                $fluentor_ed_rows = array();
                if ( empty( $filtered_catalog ) ) {
                    echo '<div class="fluentor-editor-row"><div class="inside" style="padding:20px;font-style:italic;color:#5b6572;">' . esc_html__( 'No entries matched the current filter.', 'fluentor' ) . '</div></div>';
                } else {
                    foreach ( $filtered_catalog as $index => $entry ) {
                        // Capture each row's markup into the virtual-editor payload
                        // instead of printing it — the client renders a bounded
                        // window of rows (see assets/js/translation-files-editor.js).
                        ob_start();
                        $msgid = ( isset( $entry['msgid'] ) ? (string) $entry['msgid'] : '' );
                        $msgid_plural = ( isset( $entry['msgid_plural'] ) ? (string) $entry['msgid_plural'] : '' );
                        $msgstr = ( isset( $entry['msgstr'] ) ? (string) $entry['msgstr'] : '' );
                        $msgstr_plural = ( isset( $entry['msgstr_plural'] ) && is_array( $entry['msgstr_plural'] ) ? $entry['msgstr_plural'] : [] );
                        $msgctxt = ( isset( $entry['msgctxt'] ) ? (string) $entry['msgctxt'] : '' );
                        $is_fuzzy = !empty( $entry['is_fuzzy'] );
                        $comments = ( isset( $entry['comments'] ) && is_array( $entry['comments'] ) ? $entry['comments'] : [] );
                        $has_plural = $msgid_plural !== '';
                        // Extract references from comments
                        $refs = [];
                        $notes = [];
                        foreach ( $comments as $cmt ) {
                            if ( strpos( $cmt, '#:' ) === 0 ) {
                                $refs[] = trim( substr( $cmt, 2 ) );
                            } elseif ( strpos( $cmt, '#.' ) === 0 ) {
                                $notes[] = trim( substr( $cmt, 2 ) );
                            }
                        }
                        $rc = 'fluentor-editor-row';
                        if ( $msgstr === '' ) {
                            $rc .= ' untranslated';
                        }
                        if ( $is_fuzzy ) {
                            $rc .= ' fuzzy';
                        }
                        // Detect RTL: if locale first part is ar, fa, he, etc.
                        $rtl_locales = [
                            'ar',
                            'fa',
                            'he',
                            'ps',
                            'ur',
                            'yi',
                            'dv',
                            'syr',
                            'ku'
                        ];
                        $locale_base = strtolower( substr( $locale, 0, 2 ) );
                        $is_rtl = in_array( $locale_base, $rtl_locales );
                        echo '<div class="' . esc_attr( $rc ) . '" data-msgid="' . esc_attr( strtolower( $msgid ) ) . '" data-msgstr="' . esc_attr( strtolower( $msgstr ) ) . '" data-original="' . esc_attr( $msgstr ) . '">';
                        echo '<div class="fluentor-editor-source">';
                        echo '<div class="fluentor-editor-source-text">' . esc_html( $msgid ) . '</div>';
                        if ( $has_plural ) {
                            echo '<div class="fluentor-editor-source-plural"><span class="fluentor-plural-label">' . esc_html__( 'Plural:', 'fluentor' ) . '</span> ' . esc_html( $msgid_plural ) . '</div>';
                        }
                        if ( $msgctxt !== '' ) {
                            /* translators: %s: translation context */
                            echo '<p class="description" style="margin-top:4px;font-style:italic;color:#5b6572;">' . esc_html( sprintf( __( 'Context: %s', 'fluentor' ), $msgctxt ) ) . '</p>';
                        }
                        if ( !empty( $refs ) ) {
                            echo '<p class="description fluentor-file-refs" style="margin-top:2px;font-size:11px;color:#8c8f94;">';
                            $ref_count = 0;
                            foreach ( array_slice( $refs, 0, 5 ) as $ref ) {
                                if ( $ref_count > 0 ) {
                                    echo ' ';
                                }
                                $ref_count++;
                                // Parse "file.php:123" format
                                $ref_parts = explode( ':', trim( $ref ), 2 );
                                $ref_file = $ref_parts[0];
                                $ref_line = ( isset( $ref_parts[1] ) ? $ref_parts[1] : '' );
                                // Determine if this is a project file or core file
                                $project_path = ( isset( $project['path'] ) ? $project['path'] : '' );
                                $is_core = strpos( $ref_file, 'wp-includes/' ) === 0 || strpos( $ref_file, 'wp-admin/' ) === 0;
                                if ( !$is_core && $project_path !== '' ) {
                                    if ( $tpt === 'plugin' ) {
                                        $full_ref_path = dirname( $project_path ) . '/' . $ref_file;
                                    } else {
                                        $full_ref_path = trailingslashit( $project_path ) . $ref_file;
                                    }
                                    $is_core = !file_exists( $full_ref_path );
                                }
                                if ( $is_core ) {
                                    echo '<span class="fluentor-file-ref fluentor-file-ref-core" title="' . esc_attr__( 'Core file — not editable', 'fluentor' ) . '">📄 ' . esc_html( trim( $ref ) ) . '</span>';
                                } else {
                                    // Build plugin/theme editor URL
                                    if ( $tpt === 'plugin' ) {
                                        $editor_url = admin_url( 'plugin-editor.php?file=' . urlencode( $ref_file ) . '&plugin=' . urlencode( $project_slug ) );
                                    } else {
                                        $editor_url = admin_url( 'theme-editor.php?file=' . urlencode( $ref_file ) . '&theme=' . urlencode( $project_slug ) );
                                    }
                                    if ( $ref_line !== '' ) {
                                        $editor_url .= '#line-' . (int) $ref_line;
                                    }
                                    echo '<a href="' . esc_url( $editor_url ) . '" class="fluentor-file-ref" target="_blank" title="' . esc_attr__( 'Open in file editor', 'fluentor' ) . '">📄 ' . esc_html( trim( $ref ) ) . '</a>';
                                }
                            }
                            if ( count( $refs ) > 5 ) {
                                echo ' <span class="description">+' . (count( $refs ) - 5) . ' ' . esc_html__( 'more', 'fluentor' ) . '</span>';
                            }
                            echo '</p>';
                        }
                        if ( !empty( $notes ) ) {
                            echo '<p class="description" style="margin-top:2px;font-size:11px;color:#8c8f94;">💬 ' . esc_html( implode( '; ', $notes ) ) . '</p>';
                        }
                        echo '</div>';
                        echo '<div class="fluentor-editor-target">';
                        if ( $is_fuzzy ) {
                            echo '<span class="fluentor-fuzzy-badge" title="' . esc_attr__( 'This translation is flagged for review. AI-generated translations are marked fuzzy so you can spot them — they still ship in compiled files. Clear the flag once reviewed.', 'fluentor' ) . '">' . esc_html__( 'FUZZY', 'fluentor' ) . '</span> ';
                            echo '<label style="display:inline-block;margin-left:6px;font-size:11px;"><input type="checkbox" name="fluentor_translation_entries[' . esc_attr( $index ) . '][clear_fuzzy]" value="1" /> ' . esc_html__( 'Clear fuzzy', 'fluentor' ) . '</label><br>';
                        }
                        if ( $has_plural ) {
                            // Plural: msgstr[0] textarea
                            echo '<div style="margin-bottom:4px;"><span class="fluentor-plural-idx">msgstr[0]</span><br>';
                            echo '<textarea name="fluentor_translation_entries[' . esc_attr( $index ) . '][msgstr]" rows="2" class="fluentor-editor-textarea">' . esc_textarea( $msgstr ) . '</textarea></div>';
                            // Additional plural forms
                            for ($n = 1; $n <= 2; $n++) {
                                $pval = ( isset( $msgstr_plural[$n] ) ? (string) $msgstr_plural[$n] : '' );
                                echo '<div style="margin-bottom:4px;"><span class="fluentor-plural-idx">msgstr[' . (int) $n . ']</span><br>';
                                echo '<textarea name="fluentor_translation_entries[' . esc_attr( $index ) . '][msgstr_plural][' . (int) $n . ']" rows="2" class="fluentor-editor-textarea">' . esc_textarea( $pval ) . '</textarea></div>';
                            }
                            echo '<input type="hidden" name="fluentor_translation_entries[' . esc_attr( $index ) . '][msgid_plural]" value="' . esc_attr( $msgid_plural ) . '" />';
                        } else {
                            // Singular: single textarea
                            echo '<textarea name="fluentor_translation_entries[' . esc_attr( $index ) . '][msgstr]" rows="2" class="fluentor-editor-textarea">' . esc_textarea( $msgstr ) . '</textarea>';
                        }
                        echo '<input type="hidden" name="fluentor_translation_entries[' . esc_attr( $index ) . '][msgid]" value="' . esc_attr( $msgid ) . '" />';
                        echo '<input type="hidden" name="fluentor_translation_entries[' . esc_attr( $index ) . '][msgctxt]" value="' . esc_attr( $msgctxt ) . '" />';
                        if ( !empty( $comments ) ) {
                            echo '<input type="hidden" name="fluentor_translation_entries[' . esc_attr( $index ) . '][comments]" value="' . esc_attr( implode( "\n", $comments ) ) . '" />';
                        }
                        echo '</div></div>';
                        $fluentor_ed_rows[] = array(
                            'index'        => (int) $index,
                            'html'         => (string) ob_get_clean(),
                            'post'         => array(
                                'msgid'         => $msgid,
                                'msgctxt'       => $msgctxt,
                                'msgid_plural'  => $msgid_plural,
                                'msgstr'        => $msgstr,
                                'msgstr_plural' => $msgstr_plural,
                                'comments'      => implode( "\n", $comments ),
                            ),
                            'msgid'        => $msgid,
                            'msgstr'       => $msgstr,
                            'is_fuzzy'     => $is_fuzzy,
                            'untranslated' => $msgstr === '',
                        );
                    }
                    if ( function_exists( 'fluentor_render_translation_editor_data' ) ) {
                        fluentor_render_translation_editor_data( $fluentor_ed_rows );
                    }
                }
                echo '</div></div></form></div></div>';
                echo '</div>';
                // end #fluentor-file-panel-editor (Editor tab)
                // ---- Tab: File info ----
                echo '<div class="fluentor-file-panel" id="fluentor-file-panel-fileinfo" style="display:none;">';
                echo '<div class="postbox fluentor-section"><h2 class="hndle"><span>' . esc_html__( 'File info', 'fluentor' ) . '</span></h2><div class="inside">';
                $fluentor_fi_locale = fluentor_get_locale_info( $locale );
                $fluentor_fi_meta = fluentor_get_translation_location_paths(
                    $tpt,
                    $project_slug,
                    $locale,
                    $project
                );
                $fluentor_fi_loc_label = ( $fluentor_active_loc !== '' && isset( $fluentor_fi_meta[$fluentor_active_loc] ) ? $fluentor_fi_meta[$fluentor_active_loc]['label'] : __( 'Custom (Fluentor)', 'fluentor' ) );
                $fluentor_fi_progress = '';
                if ( file_exists( $fluentor_active_po ) ) {
                    $fluentor_fi_count = fluentor_count_po_metadata( $fluentor_active_po );
                    $fluentor_fi_total = (int) $fluentor_fi_count['total_strings'];
                    $fluentor_fi_missing = (int) $fluentor_fi_count['missing_strings'];
                    $fluentor_fi_pct = ( $fluentor_fi_total > 0 ? (int) round( ($fluentor_fi_total - $fluentor_fi_missing) / $fluentor_fi_total * 100 ) : 0 );
                    /* translators: 1: percent, 2: translated count, 3: total count */
                    $fluentor_fi_progress = sprintf(
                        __( '%1$d%% · %2$s of %3$s translated', 'fluentor' ),
                        $fluentor_fi_pct,
                        number_format_i18n( $fluentor_fi_total - $fluentor_fi_missing ),
                        number_format_i18n( $fluentor_fi_total )
                    );
                }
                echo '<table class="widefat striped" style="margin-bottom:0;"><tbody>';
                echo '<tr><th style="width:220px;">' . esc_html__( 'Language', 'fluentor' ) . '</th><td>' . esc_html( $fluentor_fi_locale['name'] ) . ' (' . esc_html( $locale ) . ')</td></tr>';
                echo '<tr><th>' . esc_html__( 'Location', 'fluentor' ) . '</th><td>' . esc_html( $fluentor_fi_loc_label ) . '</td></tr>';
                echo '<tr><th>' . esc_html__( 'File', 'fluentor' ) . '</th><td><code style="word-break:break-all;">' . esc_html( $fluentor_active_po ) . '</code></td></tr>';
                echo '<tr><th>' . esc_html__( 'PO size', 'fluentor' ) . '</th><td>' . (( file_exists( $fluentor_active_po ) ? esc_html( size_format( filesize( $fluentor_active_po ) ) ) : '—' )) . '</td></tr>';
                echo '<tr><th>' . esc_html__( 'MO size', 'fluentor' ) . '</th><td>' . (( file_exists( fluentor_get_active_translation_mo_path(
                    $tpt,
                    $project_slug,
                    $locale,
                    $project
                ) ) ? esc_html( size_format( filesize( fluentor_get_active_translation_mo_path(
                    $tpt,
                    $project_slug,
                    $locale,
                    $project
                ) ) ) ) : '—' )) . '</td></tr>';
                echo '<tr><th>' . esc_html__( 'Last translation', 'fluentor' ) . '</th><td>' . (( file_exists( $fluentor_active_po ) ? esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), filemtime( $fluentor_active_po ) ) ) : '—' )) . '</td></tr>';
                echo '<tr><th>' . esc_html__( 'Progress', 'fluentor' ) . '</th><td>' . (( $fluentor_fi_progress !== '' ? esc_html( $fluentor_fi_progress ) : '—' )) . '</td></tr>';
                $fluentor_fi_perms = '—';
                if ( file_exists( $fluentor_active_po ) ) {
                    $fluentor_fi_perms = substr( sprintf( '%o', fileperms( $fluentor_active_po ) ), -4 ) . (( is_writable( $fluentor_active_po ) ? ' (' . __( 'writable', 'fluentor' ) . ')' : ' (' . __( 'read-only', 'fluentor' ) . ')' ));
                }
                echo '<tr><th>' . esc_html__( 'Permissions', 'fluentor' ) . '</th><td>' . esc_html( $fluentor_fi_perms ) . '</td></tr>';
                echo '</tbody></table>';
                if ( !file_exists( $fluentor_active_po ) ) {
                    echo '<p class="description" style="margin:10px 0 0;">' . esc_html__( 'No translation file exists for this locale yet — the editor shows the source template.', 'fluentor' ) . '</p>';
                }
                // ---- Runtime status (is the saved override actually loaded?) ----
                if ( function_exists( 'fluentor_get_translation_runtime_status' ) ) {
                    $fluentor_rt = fluentor_get_translation_runtime_status(
                        $tpt,
                        $project_slug,
                        $locale,
                        $project
                    );
                    echo '<div class="fluentor-runtime-status" style="margin-top:14px;border-top:1px solid #d8dde6;padding-top:12px;">';
                    echo '<h4 style="margin:0 0 4px;">' . esc_html__( 'Runtime status', 'fluentor' ) . '</h4>';
                    echo '<p class="description" style="margin:0 0 8px;">' . esc_html__( 'What WordPress actually loads for this text domain, and whether a saved string really comes back translated on the front end.', 'fluentor' ) . '</p>';
                    echo '<table class="widefat striped" style="margin-bottom:0;"><tbody>';
                    echo '<tr><th style="width:220px;">' . esc_html__( 'Text domain', 'fluentor' ) . '</th><td><code>' . esc_html( ( $fluentor_rt['domain'] !== '' ? $fluentor_rt['domain'] : '—' ) ) . '</code></td></tr>';
                    echo '<tr><th>' . esc_html__( 'Loaded at runtime', 'fluentor' ) . '</th><td>' . (( $fluentor_rt['override_path'] !== '' ? '<code style="word-break:break-all;">' . esc_html( $fluentor_rt['override_path'] ) . '</code>' : '<em>' . esc_html__( 'None. WordPress loads its own translation file.', 'fluentor' ) . '</em>' )) . '</td></tr>';
                    echo '<tr><th>' . esc_html__( 'WordPress file', 'fluentor' ) . '</th><td>' . (( !empty( $fluentor_rt['wp_file'] ) ? '<code style="word-break:break-all;">' . esc_html( $fluentor_rt['wp_file'] ) . '</code>' . (( $fluentor_rt['override_path'] === '' && $fluentor_rt['po_path'] !== '' && wp_normalize_path( preg_replace( '/\\.(mo|l10n\\.php)$/', '', $fluentor_rt['wp_file'] ) ) !== wp_normalize_path( substr( $fluentor_rt['po_path'], 0, -3 ) ) ? '<br><span class="fluentor-runtime-no">' . esc_html__( 'This is not the file you are editing, so your changes do not reach the site.', 'fluentor' ) . '</span>' : '' )) : '<em>' . esc_html__( 'WordPress finds no translation file for this locale.', 'fluentor' ) . '</em>' )) . '</td></tr>';
                    echo '<tr><th>' . esc_html__( 'URL routing', 'fluentor' ) . '</th><td>' . esc_html( ( $fluentor_rt['routing_enabled'] ? __( 'On', 'fluentor' ) : __( 'Off (translation tools only)', 'fluentor' ) ) ) . '</td></tr>';
                    echo '</tbody></table>';
                    echo '<p style="margin:10px 0 4px;"><strong>' . esc_html__( 'Compiled formats', 'fluentor' ) . '</strong></p>';
                    echo '<table class="widefat striped" style="margin-bottom:0;"><thead><tr><th>' . esc_html__( 'Format', 'fluentor' ) . '</th><th>' . esc_html__( 'Present', 'fluentor' ) . '</th><th>' . esc_html__( 'Size', 'fluentor' ) . '</th><th>' . esc_html__( 'Modified', 'fluentor' ) . '</th></tr></thead><tbody>';
                    foreach ( $fluentor_rt['formats'] as $fluentor_fmt ) {
                        echo '<tr><td><code>' . esc_html( $fluentor_fmt['label'] ) . '</code></td>';
                        echo '<td>' . (( $fluentor_fmt['exists'] ? '<span class="fluentor-runtime-yes">' . esc_html__( 'Yes', 'fluentor' ) . '</span>' : '<span class="fluentor-runtime-no">' . esc_html__( 'No', 'fluentor' ) . '</span>' )) . '</td>';
                        echo '<td>' . (( $fluentor_fmt['exists'] ? esc_html( size_format( $fluentor_fmt['size'] ) ) : '—' )) . '</td>';
                        echo '<td>' . (( $fluentor_fmt['exists'] && $fluentor_fmt['modified'] > 0 ? esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $fluentor_fmt['modified'] ) ) : '—' )) . '</td></tr>';
                    }
                    echo '</tbody></table>';
                    if ( !empty( $fluentor_rt['probe'] ) ) {
                        $fluentor_probe = $fluentor_rt['probe'];
                        echo '<p style="margin:12px 0 0;">';
                        if ( !empty( $fluentor_probe['active'] ) ) {
                            echo '<span class="fluentor-runtime-yes">' . esc_html__( 'Runtime override active', 'fluentor' ) . '</span> ';
                            /* translators: 1: source string, 2: translated string returned by the site */
                            echo '<span class="description">' . esc_html( sprintf( __( '“%1$s” comes back as “%2$s”.', 'fluentor' ), $fluentor_probe['string'], $fluentor_probe['actual'] ) ) . '</span>';
                        } else {
                            echo '<span class="fluentor-runtime-no">' . esc_html__( 'Runtime override not active', 'fluentor' ) . '</span> ';
                            /* translators: 1: source string, 2: expected translation, 3: value the site returned */
                            echo '<span class="description">' . esc_html( sprintf(
                                __( '“%1$s” should be “%2$s” but the site returns “%3$s”.', 'fluentor' ),
                                $fluentor_probe['string'],
                                $fluentor_probe['expected'],
                                $fluentor_probe['actual']
                            ) ) . '</span>';
                        }
                        echo '</p>';
                    } else {
                        echo '<p class="description" style="margin:12px 0 0;">' . esc_html__( 'Translate at least one string and save, then reopen this tab to run the runtime check.', 'fluentor' ) . '</p>';
                    }
                    if ( !empty( $fluentor_rt['formats']['php']['exists'] ) ) {
                        echo '<p class="description" style="margin:8px 0 0;">' . esc_html__( 'A .l10n.php file exists. WordPress 6.5+ prefers it over the .mo file, so Fluentor rewrites it on every save and loads the .mo explicitly to keep the two in sync.', 'fluentor' ) . '</p>';
                    }
                    echo '</div>';
                }
                // ---- JS / script translations (strings rendered by JavaScript) ----
                $fluentor_js_files = fluentor_get_installed_script_translation_files( $tpt, $project, $locale );
                echo '<div style="margin-top:14px;border-top:1px solid #d8dde6;padding-top:12px;">';
                echo '<h4 style="margin:0 0 4px;">' . esc_html__( 'JS translations', 'fluentor' ) . '</h4>';
                echo '<p class="description" style="margin:0 0 8px;">' . esc_html__( 'Strings WordPress renders from JavaScript (blocks, quick view, filters, buttons) are loaded from separate JSON script-translation files — not from the .mo file. Install the official files for WordPress.org projects, or compile them from this translation for any project.', 'fluentor' ) . '</p>';
                echo '<p style="margin:4px 0;"><strong>' . esc_html__( 'Installed:', 'fluentor' ) . '</strong> ' . esc_html( number_format_i18n( count( $fluentor_js_files ) ) ) . ' ' . esc_html__( 'script translation file(s)', 'fluentor' ) . '</p>';
                echo '<p style="margin:8px 0 0;">';
                echo '<button type="button" class="button button-secondary" id="fluentor-install-js-official" style="margin-right:6px;">' . esc_html__( 'Install official JS translations', 'fluentor' ) . '</button>';
                echo '<button type="button" class="button button-secondary" id="fluentor-compile-js">' . esc_html__( 'Compile JS translations from this file', 'fluentor' ) . '</button>';
                echo ' <span id="fluentor-js-status" style="margin-left:6px;font-size:12px;"></span></p>';
                echo '</div>';
                echo '</div></div>';
                echo '</div>';
                // end #fluentor-file-panel-fileinfo
                // ---- Tab: Restore (restore points) ----
                echo '<div class="fluentor-file-panel" id="fluentor-file-panel-restore" style="display:none;">';
                echo '<div class="postbox fluentor-section"><h2 class="hndle"><span>' . esc_html__( 'Restore', 'fluentor' ) . '</span></h2><div class="inside">';
                $fluentor_restore_backups = fluentor_get_translation_backups( $fluentor_active_po );
                if ( !empty( $fluentor_restore_backups ) ) {
                    echo '<p class="description">' . esc_html__( 'Fluentor saves a timestamped backup before every overwrite of a custom file. Restore any of them here.', 'fluentor' ) . '</p>';
                    echo '<table class="widefat striped" style="margin:10px 0 0;"><thead><tr>';
                    echo '<th>' . esc_html__( 'Date', 'fluentor' ) . '</th>';
                    echo '<th>' . esc_html__( 'Size', 'fluentor' ) . '</th>';
                    echo '<th>' . esc_html__( 'Actions', 'fluentor' ) . '</th>';
                    echo '</tr></thead><tbody>';
                    foreach ( $fluentor_restore_backups as $fluentor_bk ) {
                        echo '<tr>';
                        echo '<td>' . esc_html( $fluentor_bk['date_display'] ) . '</td>';
                        echo '<td>' . esc_html( size_format( $fluentor_bk['size'] ) ) . '</td>';
                        echo '<td>';
                        echo '<button type="button" class="button button-small fluentor-diff-backup" data-backup="' . esc_attr( $fluentor_bk['path'] ) . '" style="margin-right:4px;">' . esc_html__( 'Diff', 'fluentor' ) . '</button>';
                        echo '<button type="button" class="button button-small button-link-delete fluentor-restore-backup" data-backup="' . esc_attr( $fluentor_bk['path'] ) . '" onclick="return confirm(\'' . esc_js( __( 'Restore this backup? Current changes will be lost.', 'fluentor' ) ) . '\')">' . esc_html__( 'Restore', 'fluentor' ) . '</button>';
                        echo '</td>';
                        echo '</tr>';
                    }
                    echo '</tbody></table>';
                    echo '<div id="fluentor-diff-output" style="display:none;margin-top:12px;max-height:500px;overflow-y:auto;"></div>';
                } else {
                    echo '<p><em>' . esc_html__( 'No restore points yet. They appear automatically before each save of a custom-located file.', 'fluentor' ) . '</em></p>';
                }
                echo '</div></div>';
                echo '</div>';
                // ---- Tab: Delete ----
                echo '<div class="fluentor-file-panel" id="fluentor-file-panel-delete" style="display:none;">';
                echo '<div class="postbox fluentor-section" style="border-color:#d63638;"><h2 class="hndle"><span>' . esc_html__( 'Delete', 'fluentor' ) . '</span></h2><div class="inside">';
                $fluentor_del_candidates = [];
                $fluentor_fmt_map2 = [
                    'po'   => '.po',
                    'mo'   => '.mo',
                    'json' => '.json',
                    'php'  => '.l10n.php',
                ];
                foreach ( $fluentor_fmt_map2 as $fluentor_fmt2k => $fluentor_fmt2e ) {
                    $fluentor_del_candidate = ( $fluentor_fmt2e === '.po' ? $fluentor_active_po : preg_replace( '/\\.po$/i', $fluentor_fmt2e, $fluentor_active_po ) );
                    if ( file_exists( $fluentor_del_candidate ) ) {
                        $fluentor_del_candidates[] = $fluentor_del_candidate;
                    }
                }
                if ( empty( $fluentor_del_candidates ) ) {
                    echo '<p><em>' . esc_html__( 'No translation file exists to delete.', 'fluentor' ) . '</em></p>';
                } elseif ( $fluentor_active_loc !== '' && $fluentor_active_loc !== 'custom' && !fluentor_translation_locations_active() ) {
                    // Free build: never offer to delete a WordPress language-pack
                    // or a plugin/theme bundled file (the server also refuses it).
                    echo '<p class="description" style="color:#b32d2e;">' . esc_html__( 'This translation file lives in the WordPress system or the plugin/theme folder. Deleting bundled or language-pack files is a Pro feature — upgrade to Pro to manage it.', 'fluentor' ) . '</p>';
                } else {
                    echo '<p class="description">' . esc_html__( 'The following files will be permanently deleted. This cannot be undone.', 'fluentor' ) . '</p>';
                    echo '<ul class="fluentor-delete-filelist" style="margin:4px 0 12px 22px;list-style:disc;">';
                    foreach ( $fluentor_del_candidates as $fluentor_delf ) {
                        echo '<li><code>' . esc_html( basename( $fluentor_delf ) ) . '</code> <span class="description">' . esc_html( dirname( $fluentor_delf ) ) . '</span></li>';
                    }
                    echo '</ul>';
                    if ( $fluentor_active_loc !== '' && $fluentor_active_loc !== 'custom' ) {
                        echo '<p class="description" style="color:#b32d2e;">' . esc_html__( 'This file lives in the WordPress system or the plugin/theme folder (a Pro location). Deleting it there makes WordPress fall back to its bundled or language-pack files.', 'fluentor' ) . '</p>';
                    }
                    echo '<p><button type="button" class="button button-link-delete" id="fluentor-delete-file-btn">' . esc_html__( 'Delete translation files', 'fluentor' ) . '</button> <span id="fluentor-delete-status" style="margin-left:8px;font-size:13px;"></span></p>';
                }
                echo '</div></div>';
                echo '</div>';
                // end #fluentor-file-panel-delete
            }
        } else {
            // No project selected — show the table list
            echo '<div class="postbox fluentor-section"><h2 class="hndle"><span>' . esc_html( ( $ts === 'themes' ? __( 'Themes', 'fluentor' ) : __( 'Plugins', 'fluentor' ) ) ) . '</span></h2><div class="inside">';
            if ( empty( $pft ) ) {
                echo '<p><em>' . esc_html__( 'None found.', 'fluentor' ) . '</em></p>';
            } else {
                echo '<table class="widefat striped"><thead><tr>';
                echo '<th>' . esc_html__( 'Name', 'fluentor' ) . '</th>';
                echo '<th>' . esc_html__( 'Text domain', 'fluentor' ) . '</th>';
                echo '<th>' . esc_html__( 'Template', 'fluentor' ) . '</th>';
                echo '</tr></thead><tbody>';
                foreach ( $pft as $item ) {
                    $item_link = add_query_arg( [
                        'page'         => 'fluentor-translation-files',
                        'tab'          => $ts,
                        'project_type' => $tpt,
                        'project'      => $item['slug'],
                    ], admin_url( 'admin.php' ) );
                    $td = fluentor_get_project_textdomain( $tpt, $item );
                    $tp = fluentor_get_translation_template_path( $tpt, $item['slug'], $item );
                    $has_pot = $tp !== '' && file_exists( $tp );
                    echo '<tr>';
                    echo '<td><strong><a href="' . esc_url( $item_link ) . '">' . esc_html( $item['name'] ) . '</a></strong></td>';
                    echo '<td><code>' . esc_html( $td ) . '</code></td>';
                    echo '<td>' . (( $has_pot ? '<span style="color:#0a7a3d;">' . esc_html__( 'Yes', 'fluentor' ) . ' — ' . esc_html( basename( $tp ) ) . '</span>' : '<span style="color:#d63638;">' . esc_html__( 'No template', 'fluentor' ) . '</span>' )) . '</td>';
                    echo '</tr>';
                }
                echo '</tbody></table>';
            }
            echo '</div></div>';
        }
        echo '</div>';
        // end tab
    }
}

// phpcs:enable WordPress.WP.AlternativeFunctions