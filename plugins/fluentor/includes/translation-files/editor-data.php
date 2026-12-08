<?php

/**
 * Translation file editor — virtualized editor data builders
 *
 * The editor no longer renders every PO entry as server-side HTML (a 17k-string
 * file like WooCommerce froze the browser with that approach). Instead each row
 * is pre-rendered ONCE into a payload (row HTML + the fields needed to rebuild
 * the save POST) and shipped to the browser as JSON. A client-side windowing
 * engine (assets/js/translation-files-editor.js) keeps only the visible rows in
 * the DOM, so even very large catalogs stay responsive.
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Render one editor row to HTML.
 *
 * @param int   $index  Row index (catalog position).
 * @param array $entry  PO entry (msgid, msgctxt, msgstr, msgstr_plural, comments…).
 * @param string $locale Active locale (for RTL detection / markup parity).
 * @param array $opts   ['type' => 'plugin'|'theme'|'core', 'project_slug', 'project'].
 * @return string Row HTML.
 */
function fluentor_translation_editor_row_html($index, array $entry, $locale, array $opts = [])
{
    $mode         = isset($opts['type']) ? $opts['type'] : 'plugin';
    $project_slug = isset($opts['project_slug']) ? $opts['project_slug'] : '';
    $project      = isset($opts['project']) && is_array($opts['project']) ? $opts['project'] : [];

    $msgid        = isset($entry['msgid']) ? (string) $entry['msgid'] : '';
    $msgid_plural = isset($entry['msgid_plural']) ? (string) $entry['msgid_plural'] : '';
    $msgstr       = isset($entry['msgstr']) ? (string) $entry['msgstr'] : '';
    $msgstr_plural = isset($entry['msgstr_plural']) && is_array($entry['msgstr_plural']) ? $entry['msgstr_plural'] : [];
    $msgctxt      = isset($entry['msgctxt']) ? (string) $entry['msgctxt'] : '';
    $is_fuzzy     = !empty($entry['is_fuzzy']);
    $comments     = isset($entry['comments']) && is_array($entry['comments']) ? $entry['comments'] : [];
    $has_plural   = ($msgid_plural !== '');

    $rc = 'fluentor-editor-row';
    if ($msgstr === '') {
        $rc .= ' untranslated';
    }
    if ($is_fuzzy) {
        $rc .= ' fuzzy';
    }
    $rtl_locales = ['ar', 'fa', 'he', 'ps', 'ur', 'yi', 'dv', 'syr', 'ku'];
    $locale_base = strtolower(substr((string) $locale, 0, 2));
    $is_rtl      = in_array($locale_base, $rtl_locales, true);

    $html = '<div class="' . esc_attr($rc) . '" data-msgid="' . esc_attr(strtolower($msgid)) . '" data-msgstr="' . esc_attr(strtolower($msgstr)) . '" data-original="' . esc_attr($msgstr) . '" data-ri="' . (int) $index . '">';
    $html .= '<div class="fluentor-editor-source">';

    if ($mode === 'core') {
        // WordPress core editor keeps its lightweight markup (no references).
        $html .= esc_html($msgid);
        if ($has_plural) {
            $html .= '<div class="fluentor-editor-source-plural"><span class="fluentor-plural-label">' . esc_html__('Plural:', 'fluentor') . '</span> ' . esc_html($msgid_plural) . '</div>';
        }
        if ($msgctxt !== '') {
            /* translators: %s: translation context */
            $html .= '<p class="description" style="margin-top:4px;font-style:italic;color:#5b6572;">' . esc_html(sprintf(__('Context: %s', 'fluentor'), $msgctxt)) . '</p>';
        }
    } else {
        $html .= '<div class="fluentor-editor-source-text">' . esc_html($msgid) . '</div>';
        if ($has_plural) {
            $html .= '<div class="fluentor-editor-source-plural"><span class="fluentor-plural-label">' . esc_html__('Plural:', 'fluentor') . '</span> ' . esc_html($msgid_plural) . '</div>';
        }
        if ($msgctxt !== '') {
            /* translators: %s: translation context */
            $html .= '<p class="description" style="margin-top:4px;font-style:italic;color:#5b6572;">' . esc_html(sprintf(__('Context: %s', 'fluentor'), $msgctxt)) . '</p>';
        }
        // Extract references and notes from comments.
        $refs  = [];
        $notes = [];
        foreach ($comments as $cmt) {
            if (strpos($cmt, '#:') === 0) {
                $refs[] = trim(substr($cmt, 2));
            } elseif (strpos($cmt, '#.') === 0) {
                $notes[] = trim(substr($cmt, 2));
            }
        }
        if (!empty($refs)) {
            $html .= '<p class="description fluentor-file-refs" style="margin-top:2px;font-size:11px;color:#8c8f94;">';
            $ref_count = 0;
            foreach (array_slice($refs, 0, 5) as $ref) {
                if ($ref_count > 0) {
                    $html .= ' ';
                }
                $ref_count++;
                $ref_parts = explode(':', trim($ref), 2);
                $ref_file  = $ref_parts[0];
                $ref_line  = isset($ref_parts[1]) ? $ref_parts[1] : '';
                $project_path = isset($project['path']) ? $project['path'] : '';
                $is_core = (strpos($ref_file, 'wp-includes/') === 0 || strpos($ref_file, 'wp-admin/') === 0);
                if (!$is_core && $project_path !== '') {
                    if ($mode === 'plugin') {
                        $full_ref_path = dirname($project_path) . '/' . $ref_file;
                    } else {
                        $full_ref_path = trailingslashit($project_path) . $ref_file;
                    }
                    $is_core = !file_exists($full_ref_path);
                }
                if ($is_core) {
                    $html .= '<span class="fluentor-file-ref fluentor-file-ref-core" title="' . esc_attr__('Core file — not editable', 'fluentor') . '">📄 ' . esc_html(trim($ref)) . '</span>';
                } else {
                    if ($mode === 'plugin') {
                        $editor_url = admin_url('plugin-editor.php?file=' . urlencode($ref_file) . '&plugin=' . urlencode($project_slug));
                    } else {
                        $editor_url = admin_url('theme-editor.php?file=' . urlencode($ref_file) . '&theme=' . urlencode($project_slug));
                    }
                    if ($ref_line !== '') {
                        $editor_url .= '#line-' . (int) $ref_line;
                    }
                    $html .= '<a href="' . esc_url($editor_url) . '" class="fluentor-file-ref" target="_blank" title="' . esc_attr__('Open in file editor', 'fluentor') . '">📄 ' . esc_html(trim($ref)) . '</a>';
                }
            }
            if (count($refs) > 5) {
                $html .= ' <span class="description">+' . (count($refs) - 5) . ' ' . esc_html__('more', 'fluentor') . '</span>';
            }
            $html .= '</p>';
        }
        if (!empty($notes)) {
            $html .= '<p class="description" style="margin-top:2px;font-size:11px;color:#8c8f94;">💬 ' . esc_html(implode('; ', $notes)) . '</p>';
        }
    }
    $html .= '</div>';

    $html .= '<div class="fluentor-editor-target">';
    if ($is_fuzzy) {
        $html .= '<span class="fluentor-fuzzy-badge" title="' . esc_attr__('This translation is marked as fuzzy and needs review. Fuzzy translations are excluded from compiled MO files.', 'fluentor') . '">' . esc_html__('FUZZY', 'fluentor') . '</span> ';
        $html .= '<label style="display:inline-block;margin-left:6px;font-size:11px;"><input type="checkbox" name="fluentor_translation_entries[' . (int) $index . '][clear_fuzzy]" value="1" /> ' . esc_html__('Clear fuzzy', 'fluentor') . '</label><br>';
    }
    if ($has_plural) {
        $html .= '<div style="margin-bottom:4px;"><span class="fluentor-plural-idx">msgstr[0]</span><br>';
        $html .= '<textarea name="fluentor_translation_entries[' . (int) $index . '][msgstr]" rows="2" class="fluentor-editor-textarea"' . ($is_rtl ? ' dir="rtl"' : '') . '>' . esc_textarea($msgstr) . '</textarea></div>';
        for ($n = 1; $n <= 2; $n++) {
            $pval = isset($msgstr_plural[$n]) ? (string) $msgstr_plural[$n] : '';
            $html .= '<div style="margin-bottom:4px;"><span class="fluentor-plural-idx">msgstr[' . (int) $n . ']</span><br>';
            $html .= '<textarea name="fluentor_translation_entries[' . (int) $index . '][msgstr_plural][' . (int) $n . ']" rows="2" class="fluentor-editor-textarea"' . ($is_rtl ? ' dir="rtl"' : '') . '>' . esc_textarea($pval) . '</textarea></div>';
        }
        $html .= '<input type="hidden" name="fluentor_translation_entries[' . (int) $index . '][msgid_plural]" value="' . esc_attr($msgid_plural) . '" />';
    } else {
        $html .= '<textarea name="fluentor_translation_entries[' . (int) $index . '][msgstr]" rows="2" class="fluentor-editor-textarea"' . ($is_rtl ? ' dir="rtl"' : '') . '>' . esc_textarea($msgstr) . '</textarea>';
    }
    $html .= '<input type="hidden" name="fluentor_translation_entries[' . (int) $index . '][msgid]" value="' . esc_attr($msgid) . '" />';
    $html .= '<input type="hidden" name="fluentor_translation_entries[' . (int) $index . '][msgctxt]" value="' . esc_attr($msgctxt) . '" />';
    if (!empty($comments)) {
        $html .= '<input type="hidden" name="fluentor_translation_entries[' . (int) $index . '][comments]" value="' . esc_attr(implode("\n", $comments)) . '" />';
    }
    $html .= '</div></div>';

    return $html;
}

/**
 * Build the JSON-safe payload for one editor row.
 *
 * @param int    $index Row index.
 * @param array  $entry PO entry.
 * @param string $locale Locale.
 * @param array  $opts  Row options (see fluentor_translation_editor_row_html()).
 * @return array
 */
function fluentor_translation_editor_payload($index, array $entry, $locale, array $opts = [])
{
    $msgid  = isset($entry['msgid']) ? (string) $entry['msgid'] : '';
    $msgctxt = isset($entry['msgctxt']) ? (string) $entry['msgctxt'] : '';
    $msgid_plural = isset($entry['msgid_plural']) ? (string) $entry['msgid_plural'] : '';
    $msgstr = isset($entry['msgstr']) ? (string) $entry['msgstr'] : '';
    $msgstr_plural = isset($entry['msgstr_plural']) && is_array($entry['msgstr_plural']) ? $entry['msgstr_plural'] : [];
    $comments = isset($entry['comments']) && is_array($entry['comments']) ? $entry['comments'] : [];

    $post = [
        'msgid'        => $msgid,
        'msgctxt'      => $msgctxt,
        'msgid_plural' => $msgid_plural,
        'msgstr'       => $msgstr,
        'msgstr_plural' => $msgstr_plural,
        'comments'     => implode("\n", $comments),
    ];

    return [
        'index'       => (int) $index,
        'html'        => fluentor_translation_editor_row_html($index, $entry, $locale, $opts),
        'post'        => $post,
        'msgid'       => $msgid,
        'msgstr'      => $msgstr,
        'is_fuzzy'    => !empty($entry['is_fuzzy']),
        'untranslated' => ($msgstr === ''),
    ];
}

/**
 * Emit the editor catalog as an inline script payload (no raw <style>/<script>).
 *
 * Loaded before assets/js/translation-files.js runs (wp_add_inline_script with
 * the 'before' position on the same handle that is enqueued in the footer), so
 * window.fluentor_editor_data is available when the virtualized editor starts.
 *
 * @param array $rows Row payloads from fluentor_translation_editor_payload().
 * @return void
 */
function fluentor_render_translation_editor_data(array $rows)
{
    $data = ['rows' => $rows];

    // Guard: only emit when the editor script handle is actually enqueued.
    if (!wp_script_is('fluentor-translation-files-script', 'enqueued')) {
        return;
    }

    // JSON_HEX_TAG turns < > into \u003C \u003E so a PO string containing
    // "</script>" can never break out of this inline script (wp_add_inline_script
    // does not escape its output).
    wp_add_inline_script(
        'fluentor-translation-files-script',
        'window.fluentor_editor_data = ' . wp_json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';',
        'before'
    );
}
