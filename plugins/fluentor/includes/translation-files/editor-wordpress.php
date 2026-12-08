<?php

/**
 * Translation file editor — WordPress tab
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

// Reads the core PO file path via file_exists(), mirroring editor.php.
// phpcs:disable WordPress.WP.AlternativeFunctions

/**
 * Render the WordPress tab: read-only locale overview OR the core editor when a
 * locale is selected.
 *
 * @param string $tab             Active tab.
 * @param string $project_type    Active project type.
 * @param string $project_slug    Active project slug.
 * @param string $locale          Active locale.
 * @param array  $filtered_catalog Filtered catalog entries.
 * @param string $filter          Active filter.
 * @param string $search          Active search term.
 * @return void
 */
function fluentor_render_translation_files_wordpress_tab($tab, $project_type, $project_slug, $locale, $filtered_catalog, $filter, $search)
{
    // WordPress tab — read-only locale overview OR core editor when locale is selected
    $wa = $tab === 'wordpress' ? ' active' : '';
    echo '<div id="fluentor-tab-wordpress" class="fluentor-tab-content' . esc_attr($wa) . '">';

    // If editing WordPress core for a specific locale
    if ($tab === 'wordpress' && $project_type === 'wordpress' && $project_slug === 'core' && $locale !== '') {
        $wp_lang_dir = defined('WP_LANG_DIR') && WP_LANG_DIR !== '' ? WP_LANG_DIR : WP_CONTENT_DIR . '/languages';
        $core_po = trailingslashit($wp_lang_dir) . $locale . '.po';
        $has_core_po = file_exists($core_po);
        $back_url = add_query_arg(['page' => 'fluentor-translation-files', 'tab' => 'wordpress'], admin_url('admin.php'));

        echo '<p><a href="' . esc_url($back_url) . '" class="button button-secondary">&larr; ' . esc_html__('Back to WordPress locales', 'fluentor') . '</a></p>';
        /* translators: %s: locale */
        echo '<div class="postbox fluentor-section"><h2 class="hndle"><span>' . esc_html(sprintf(__('WordPress Core — %s', 'fluentor'), $locale)) . '</span></h2><div class="inside">';
        if ($has_core_po) {
            $core_meta = fluentor_count_po_metadata($core_po);
            echo '<p><strong>' . esc_html__('File', 'fluentor') . ':</strong> <code>' . esc_html($core_po) . '</code></p>';
            echo '<p><strong>' . esc_html__('Strings', 'fluentor') . ':</strong> ' . esc_html(number_format_i18n($core_meta['total_strings'])) . ' | ';
            echo '<strong>' . esc_html__('Missing', 'fluentor') . ':</strong> ' . esc_html(number_format_i18n($core_meta['missing_strings'])) . '</p>';
        } else {
            echo '<p><em>' . esc_html__('No core PO file found for this locale.', 'fluentor') . '</em></p>';
        }
        echo '</div></div>';

        // Core editor
        if ($has_core_po && !empty($filtered_catalog)) {
            echo '<div class="postbox fluentor-section fluentor-translation-editor-wrap"><h2 class="hndle"><span>' . esc_html__('Edit core translations', 'fluentor') . '</span></h2><div class="inside" style="padding:0;">';
            echo '<form id="fluentor-editor-form" method="post" action="' . esc_url(admin_url('admin.php?page=fluentor-translation-files')) . '">';
            wp_nonce_field('fluentor_translation_files', 'fluentor_translation_files_nonce');
            echo '<input type="hidden" name="fluentor_translation_tab" value="wordpress" />';
            echo '<input type="hidden" name="fluentor_translation_project_type" value="wordpress" />';
            echo '<input type="hidden" name="fluentor_translation_project" value="core" />';
            echo '<input type="hidden" name="fluentor_translation_locale" value="' . esc_attr($locale) . '" />';
            // Toolbar
            echo '<div class="fluentor-editor-toolbar">';
            echo '<input type="text" id="fluentor-live-search" class="regular-text" placeholder="' . esc_attr__('Filter strings…', 'fluentor') . '" value="' . esc_attr($search) . '" style="width:100%;max-width:320px;" />';
            echo '<select id="fluentor-live-filter"><option value="all"' . selected($filter, 'all', false) . '>' . esc_html__('All strings', 'fluentor') . '</option><option value="untranslated"' . selected($filter, 'untranslated', false) . '>' . esc_html__('Untranslated', 'fluentor') . '</option><option value="translated"' . selected($filter, 'translated', false) . '>' . esc_html__('Translated', 'fluentor') . '</option><option value="fuzzy"' . selected($filter, 'fuzzy', false) . '>' . esc_html__('Fuzzy', 'fluentor') . '</option></select>';
            echo '<span id="fluentor-editor-count" style="color:#5b6572;font-size:13px;"></span>';
            echo '<button type="button" id="fluentor-save-ajax" class="button button-primary button-large">' . esc_html__('Save', 'fluentor') . '</button>';
            echo '<span id="fluentor-save-status" style="margin-left:8px;font-size:13px;display:none;"></span>';
            echo '</div>';
            echo '<div class="fluentor-translation-editor"><div class="fluentor-editor-header"><div class="fluentor-editor-header-source">' . esc_html__('Source text', 'fluentor') . '</div><div class="fluentor-editor-header-target">' . esc_html__('Translation', 'fluentor') . '</div></div><div class="fluentor-editor-body">';
            $fluentor_ed_rows = array();
            foreach ($filtered_catalog as $index => $entry) {
                // Capture each row's markup into the virtual-editor payload
                // instead of printing it.
                ob_start();
                $msgid = isset($entry['msgid']) ? (string) $entry['msgid'] : '';
                $msgid_plural = isset($entry['msgid_plural']) ? (string) $entry['msgid_plural'] : '';
                $msgstr = isset($entry['msgstr']) ? (string) $entry['msgstr'] : '';
                $msgstr_plural = isset($entry['msgstr_plural']) && is_array($entry['msgstr_plural']) ? $entry['msgstr_plural'] : [];
                $msgctxt = isset($entry['msgctxt']) ? (string) $entry['msgctxt'] : '';
                $is_fuzzy = !empty($entry['is_fuzzy']);
                $comments = isset($entry['comments']) && is_array($entry['comments']) ? $entry['comments'] : [];
                $has_plural = ($msgid_plural !== '');

                $rc = 'fluentor-editor-row';
                if ($msgstr === '') $rc .= ' untranslated';
                if ($is_fuzzy) $rc .= ' fuzzy';
                echo '<div class="' . esc_attr($rc) . '" data-msgid="' . esc_attr(strtolower($msgid)) . '" data-msgstr="' . esc_attr(strtolower($msgstr)) . '">';
                echo '<div class="fluentor-editor-source">';
                echo esc_html($msgid);
                if ($has_plural) echo '<div class="fluentor-editor-source-plural"><span class="fluentor-plural-label">' . esc_html__('Plural:', 'fluentor') . '</span> ' . esc_html($msgid_plural) . '</div>';
                /* translators: %s: translation context */
                if ($msgctxt !== '') echo '<p class="description" style="margin-top:4px;font-style:italic;color:#5b6572;">' . esc_html(sprintf(__('Context: %s', 'fluentor'), $msgctxt)) . '</p>';
                echo '</div><div class="fluentor-editor-target">';
                if ($is_fuzzy) {
                    echo '<span class="fluentor-fuzzy-badge">' . esc_html__('FUZZY', 'fluentor') . '</span> ';
                    echo '<label style="display:inline-block;margin-left:6px;font-size:11px;"><input type="checkbox" name="fluentor_translation_entries[' . esc_attr($index) . '][clear_fuzzy]" value="1" /> ' . esc_html__('Clear fuzzy', 'fluentor') . '</label><br>';
                }
                if ($has_plural) {
                    echo '<div style="margin-bottom:4px;"><span class="fluentor-plural-idx">msgstr[0]</span><br>';
                    echo '<textarea name="fluentor_translation_entries[' . esc_attr($index) . '][msgstr]" rows="2" class="fluentor-editor-textarea">' . esc_textarea($msgstr) . '</textarea></div>';
                    for ($n = 1; $n <= 2; $n++) {
                        $pval = isset($msgstr_plural[$n]) ? (string) $msgstr_plural[$n] : '';
                        echo '<div style="margin-bottom:4px;"><span class="fluentor-plural-idx">msgstr[' . (int) $n . ']</span><br>';
                        echo '<textarea name="fluentor_translation_entries[' . esc_attr($index) . '][msgstr_plural][' . (int) $n . ']" rows="2" class="fluentor-editor-textarea">' . esc_textarea($pval) . '</textarea></div>';
                    }
                    echo '<input type="hidden" name="fluentor_translation_entries[' . esc_attr($index) . '][msgid_plural]" value="' . esc_attr($msgid_plural) . '" />';
                } else {
                    echo '<textarea name="fluentor_translation_entries[' . esc_attr($index) . '][msgstr]" rows="2" class="fluentor-editor-textarea">' . esc_textarea($msgstr) . '</textarea>';
                }
                echo '<input type="hidden" name="fluentor_translation_entries[' . esc_attr($index) . '][msgid]" value="' . esc_attr($msgid) . '" />';
                echo '<input type="hidden" name="fluentor_translation_entries[' . esc_attr($index) . '][msgctxt]" value="' . esc_attr($msgctxt) . '" />';
                if (!empty($comments)) echo '<input type="hidden" name="fluentor_translation_entries[' . esc_attr($index) . '][comments]" value="' . esc_attr(implode("\n", $comments)) . '" />';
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
                        'comments'      => implode("\n", $comments),
                    ),
                    'msgid'        => $msgid,
                    'msgstr'       => $msgstr,
                    'is_fuzzy'     => $is_fuzzy,
                    'untranslated' => ($msgstr === ''),
                );
            }
            if (function_exists('fluentor_render_translation_editor_data')) {
                fluentor_render_translation_editor_data($fluentor_ed_rows);
            }
            echo '</div></div></form></div></div>';
        } elseif ($has_core_po && empty($filtered_catalog)) {
            echo '<p><em>' . esc_html__('No entries matched the current filter.', 'fluentor') . '</em></p>';
        }
    } else {
        // Show locale overview table
        echo '<div class="postbox fluentor-section"><h2 class="hndle"><span>' . esc_html__('WordPress core files', 'fluentor') . '</span></h2><div class="inside">';
        $core_locales = fluentor_get_all_core_locales();
        if (empty($core_locales)) {
            echo '<p><em>' . esc_html__('No core translation files found in wp-content/languages/. Try installing language packs from Dashboard → Updates, or use the Languages tab to get started.', 'fluentor') . '</em></p>';
        } else {
            echo '<table class="widefat striped"><thead><tr><th>' . esc_html__('Language', 'fluentor') . '</th><th>' . esc_html__('Progress', 'fluentor') . '</th><th>' . esc_html__('Strings', 'fluentor') . '</th><th>' . esc_html__('Missing', 'fluentor') . '</th><th>' . esc_html__('Last modified', 'fluentor') . '</th></tr></thead><tbody>';
            foreach ($core_locales as $cl) {
                $cl_link = add_query_arg(['page' => 'fluentor-translation-files', 'tab' => 'wordpress', 'project_type' => 'wordpress', 'project' => 'core', 'locale' => $cl['locale'], 'language' => $cl['locale']], admin_url('admin.php'));
                echo '<tr>';
                echo '<td><strong><a href="' . esc_url($cl_link) . '">' . esc_html($cl['locale']) . '</a></strong></td>';
                echo '<td>' . esc_html(sprintf('%d%%', $cl['progress'])) . '</td>';
                echo '<td>' . esc_html(number_format_i18n($cl['total'])) . '</td>';
                echo '<td>' . esc_html(number_format_i18n($cl['missing'])) . '</td>';
                echo '<td>' . esc_html($cl['last_modified']) . '</td>';
                echo '</tr>';
            }
            echo '</tbody></table>';
        }
        echo '</div></div>';
    }
    echo '</div>'; // end WordPress tab
}
// phpcs:enable WordPress.WP.AlternativeFunctions
