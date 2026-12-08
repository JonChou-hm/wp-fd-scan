<?php

/**
 * Translation file editor — Languages tab
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Render the Languages tab: locale grid plus per-locale coverage detail.
 *
 * @param string $tab       Active tab.
 * @param string $locale    Active locale.
 * @param array  $languages Browser languages list.
 * @param array  $projects  Discovered theme/plugin projects.
 * @return void
 */
function fluentor_render_translation_files_languages_tab($tab, $locale, $languages, $projects)
{
    // Languages tab
    $la = $tab === 'languages' ? ' active' : '';
    echo '<div id="fluentor-tab-languages" class="fluentor-tab-content' . esc_attr($la) . '">';
    echo '<div class="postbox fluentor-section"><h2 class="hndle"><span>' . esc_html__('Languages', 'fluentor') . '</span></h2><div class="inside">';
    echo '<p class="description">' . esc_html__('The languages below come from the multilingual setup wizard. Select one to review the current translation coverage for core, plugins, and themes.', 'fluentor') . '</p>';
    echo '<div class="fluentor-translation-grid">';
    foreach ($languages as $lang) {
        $ll = isset($lang['locale']) && $lang['locale'] !== '' ? $lang['locale'] : (isset($lang['code']) ? $lang['code'] : '');
        $ln = isset($lang['name']) && $lang['name'] !== '' ? $lang['name'] : $ll;
        $sum = fluentor_get_translation_browser_core_summary($ll);
        $lk = add_query_arg(['page' => 'fluentor-translation-files', 'tab' => 'languages', 'language' => $ll, 'locale' => $ll], admin_url('admin.php'));
        echo '<div class="fluentor-translation-card' . ($ll === $locale ? ' selected' : '') . '">';
        echo '<h3><a href="' . esc_url($lk) . '">' . esc_html($ln) . '</a></h3>';
        echo '<p><strong>' . esc_html__('Locale', 'fluentor') . ':</strong> ' . esc_html($ll) . '</p>';
        echo '<p><strong>' . esc_html__('Progress', 'fluentor') . ':</strong> ' . esc_html(sprintf('%d%%', $sum['progress'])) . '</p>';
        echo '<div class="fluentor-progress"><div class="fluentor-progress-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . esc_attr($sum['progress']) . '" style="width:' . esc_attr($sum['progress']) . '%"></div></div>';
        echo '<p style="margin-top:10px;"><strong>' . esc_html__('Strings', 'fluentor') . ':</strong> ' . esc_html(number_format_i18n($sum['total_strings'])) . '</p>';
        echo '<p><strong>' . esc_html__('Missing', 'fluentor') . ':</strong> ' . esc_html(number_format_i18n($sum['missing_strings'])) . '</p>';
        echo '<p><strong>' . esc_html__('Last modified', 'fluentor') . ':</strong> ' . esc_html($sum['last_modified']) . '</p>';
        echo '</div>';
    }
    echo '</div></div></div>';
    if ($locale !== '') {
        /* translators: %s: locale */
        echo '<div class="postbox fluentor-section"><h2 class="hndle"><span>' . esc_html(sprintf(__('Coverage for %s', 'fluentor'), $locale)) . '</span></h2><div class="inside"><div class="fluentor-translation-detail-grid">';
        echo '<div class="fluentor-translation-detail-card"><h3>' . esc_html__('WordPress core', 'fluentor') . '</h3>';
        $cs = fluentor_get_translation_browser_core_summary($locale);
        echo '<p><strong>' . esc_html__('Status', 'fluentor') . ':</strong> ' . esc_html($cs['status']) . '</p>';
        echo '<p><strong>' . esc_html__('Progress', 'fluentor') . ':</strong> ' . esc_html(sprintf('%d%%', $cs['progress'])) . '</p>';
        echo '<div class="fluentor-progress"><div class="fluentor-progress-bar" role="progressbar" style="width:' . esc_attr($cs['progress']) . '%"></div></div>';
        echo '<p style="margin-top:10px;"><strong>' . esc_html__('Strings', 'fluentor') . ':</strong> ' . esc_html(number_format_i18n($cs['total_strings'])) . '</p>';
        echo '<p><strong>' . esc_html__('Missing', 'fluentor') . ':</strong> ' . esc_html(number_format_i18n($cs['missing_strings'])) . '</p>';
        echo '<p><strong>' . esc_html__('Last modified', 'fluentor') . ':</strong> ' . esc_html($cs['last_modified']) . '</p>';
        echo '</div>';
        echo '<div class="fluentor-translation-detail-card"><h3>' . esc_html__('Themes', 'fluentor') . '</h3><div style="max-height:400px;overflow-y:auto;">';
        foreach ($projects['theme'] as $item) {
            $s = fluentor_get_translation_browser_summary('theme', $item['slug'], $locale, $item);
            /* translators: 1: progress percentage, 2: number of strings, 3: number of missing strings */
            echo '<div class="fluentor-translation-item-row"><strong>' . esc_html($item['name']) . '</strong><br>' . esc_html(sprintf(__('Progress %1$d%% • %2$d strings • %3$d missing', 'fluentor'), $s['progress'], $s['total_strings'], $s['missing_strings'])) . '<div class="fluentor-progress" style="height:6px;margin-top:4px;"><div class="fluentor-progress-bar" role="progressbar" style="width:' . esc_attr($s['progress']) . '%"></div></div></div>';
        }
        echo '</div></div>';
        echo '<div class="fluentor-translation-detail-card"><h3>' . esc_html__('Plugins', 'fluentor') . '</h3><div style="max-height:400px;overflow-y:auto;">';
        foreach ($projects['plugin'] as $item) {
            $s = fluentor_get_translation_browser_summary('plugin', $item['slug'], $locale, $item);
            /* translators: 1: progress percentage, 2: number of strings, 3: number of missing strings */
            echo '<div class="fluentor-translation-item-row"><strong>' . esc_html($item['name']) . '</strong><br>' . esc_html(sprintf(__('Progress %1$d%% • %2$d strings • %3$d missing', 'fluentor'), $s['progress'], $s['total_strings'], $s['missing_strings'])) . '<div class="fluentor-progress" style="height:6px;margin-top:4px;"><div class="fluentor-progress-bar" role="progressbar" style="width:' . esc_attr($s['progress']) . '%"></div></div></div>';
        }
        echo '</div></div></div></div></div>';
    }
    echo '</div>'; // end languages
}
