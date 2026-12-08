<?php

/**
 * Translation file editor — Editor
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

// This module reads/writes/streams local translation files in the plugin-owned
// override directory. WP_Filesystem's credential-dependent API is not suitable for
// these server-side file operations, so direct PHP functions are used deliberately.
// phpcs:disable WordPress.WP.AlternativeFunctions

function fluentor_render_translation_files_page()
{
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'fluentor'));
    }

    // Page-parameter reads below are display-only (capability-checked above); the
    // form submissions that change data are nonce-verified in fluentor_handle_translation_files_requests().
    $tab = isset($_POST['fluentor_translation_tab']) ? sanitize_key(wp_unslash($_POST['fluentor_translation_tab'])) : (isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'languages'); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
    $project_type = isset($_POST['fluentor_translation_project_type']) ? sanitize_key(wp_unslash($_POST['fluentor_translation_project_type'])) : (isset($_GET['project_type']) ? sanitize_key(wp_unslash($_GET['project_type'])) : ''); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
    $project_slug = isset($_POST['fluentor_translation_project']) ? sanitize_text_field(wp_unslash($_POST['fluentor_translation_project'])) : (isset($_GET['project']) ? sanitize_text_field(wp_unslash($_GET['project'])) : ''); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
    $locale = isset($_POST['fluentor_translation_locale']) ? fluentor_normalize_translation_locale(sanitize_text_field(wp_unslash($_POST['fluentor_translation_locale']))) : (isset($_GET['locale']) ? fluentor_normalize_translation_locale(sanitize_text_field(wp_unslash($_GET['locale']))) : ''); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
    $language_code = isset($_POST['fluentor_translation_language']) ? sanitize_key(wp_unslash($_POST['fluentor_translation_language'])) : (isset($_GET['language']) ? sanitize_key(wp_unslash($_GET['language'])) : ''); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
    // Auto-align project_type with tab when not explicitly set
    if ($project_type === '') {
        if ($tab === 'plugins') {
            $project_type = 'plugin';
        } elseif ($tab === 'themes') {
            $project_type = 'theme';
        } else {
            $project_type = 'theme';
        }
    }

    $projects = fluentor_get_translation_file_projects();
    $languages = fluentor_get_translation_browser_languages();
    $available_tabs = ['languages', 'wordpress', 'themes', 'plugins'];
    if ($locale === '' && $language_code !== '') {
        $locale = $language_code;
    }
    // Only auto-default locale from wizard languages if explicitly requesting a language tab;
    // for themes/plugins tabs, leave it empty so the user picks from discovered locales.
    if ($locale === '' && $tab === 'languages' && !empty($languages)) {
        $first_language = reset($languages);
        $locale = isset($first_language['locale']) && $first_language['locale'] !== '' ? $first_language['locale'] : (isset($first_language['code']) ? $first_language['code'] : '');
    }
    // Strip en_US from themes/plugins tabs — en_US is the source language and never has translation files.
    // This prevents the stale en_US value from being carried forward via plugin card link URLs.
    if (in_array($tab, ['themes', 'plugins'], true) && $locale === 'en_US') {
        $locale = '';
    }
    // NOW compute $project with the (possibly auto-set) $project_slug
    $project = fluentor_get_translation_file_project($project_type, $project_slug);

    if (function_exists('fluentor_add_debug_log')) {
        fluentor_add_debug_log('Translation Files page render start', 'DEBUG', [
            'tab' => $tab,
            'project_type' => $project_type,
            'project_slug' => $project_slug,
            'locale' => $locale,
            'project_found' => !empty($project),
            'theme_count' => count($projects['theme']),
            'plugin_count' => count($projects['plugin']),
        ]);
    }
    // Handle GET/POST actions (delete, download, save, upload PO, create locale,
    // copy from locale, import from translate.wordpress.org).
    list($notice, $notice_type, $locale) = fluentor_handle_translation_files_requests($project_type, $project_slug, $locale, $project);

    $search = isset($_POST['fluentor_translation_search']) ? sanitize_text_field(wp_unslash($_POST['fluentor_translation_search'])) : (isset($_GET['search']) ? sanitize_text_field(wp_unslash($_GET['search'])) : ''); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
    $filter = isset($_POST['fluentor_translation_filter']) ? sanitize_key(wp_unslash($_POST['fluentor_translation_filter'])) : (isset($_GET['filter']) ? sanitize_key(wp_unslash($_GET['filter'])) : 'all'); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended

    // Only parse full PO catalogs when we actually need to edit or filter them
    $catalog = [];
    if ($project_slug !== '' && $locale !== '') {
        if ($project_type === 'wordpress' && $project_slug === 'core') {
            // WordPress core: load from wp-content/languages/{locale}.po
            $wp_lang_dir = defined('WP_LANG_DIR') && WP_LANG_DIR !== '' ? WP_LANG_DIR : WP_CONTENT_DIR . '/languages';
            $core_po = trailingslashit($wp_lang_dir) . $locale . '.po';
            if (file_exists($core_po)) {
                $catalog = fluentor_parse_po_content(file_get_contents($core_po));
            }
        } else {
            $catalog = fluentor_load_translation_catalog($project_type, $project_slug, $locale, $project);
        }
    }
    $filtered_catalog = fluentor_filter_translation_catalog_entries($catalog, $search, $filter);

    echo '<div class="wrap fluentor-wrap">';
    echo '<h1>' . esc_html__('Translation Files', 'fluentor') . '</h1>';
    if ($notice !== '') {
        echo '<div class="notice notice-' . esc_attr($notice_type) . ' is-dismissible"><p>' . esc_html($notice) . '</p></div>';
    }
    echo '<p>' . esc_html__('Browse translation coverage across WordPress core, installed themes, and plugins, then create, import, and edit translation files for any of them. Your overrides are stored separately, so plugin and theme updates never overwrite your work.', 'fluentor') . '</p>';

    // Tabs
    echo '<nav class="fluentor-translation-tabs" role="tablist"><ul>';
    foreach ($available_tabs as $at) {
        $ac = $at === $tab ? ' active' : '';
        $tab_url = add_query_arg(['page' => 'fluentor-translation-files', 'tab' => $at], admin_url('admin.php'));
        echo '<li><a class="fluentor-translation-tab' . esc_attr($ac) . '" href="' . esc_url($tab_url) . '">' . esc_html(fluentor_get_translation_browser_tab_label($at)) . '</a></li>';
    }
    echo '</ul></nav>';

    // Breadcrumbs for Themes/Plugins detail views — rendered outside the flex layout
    // so they span full width above both main content and sidebar columns.
    if ($project_slug !== '' && in_array($project_type, ['theme', 'plugin'], true) && !empty($project)) {
        $breadcrumb_tab = $project_type === 'plugin' ? 'plugins' : 'themes';
        $list_url = add_query_arg(['page' => 'fluentor-translation-files', 'tab' => $breadcrumb_tab], admin_url('admin.php'));
        echo '<p class="fluentor-breadcrumb" style="margin:0 0 16px;">';
        echo '<a href="' . esc_url(admin_url('admin.php?page=fluentor-translation-files')) . '">' . esc_html__('Translation Files', 'fluentor') . '</a> &raquo; ';
        echo '<a href="' . esc_url($list_url) . '">' . esc_html(fluentor_get_translation_browser_tab_label($breadcrumb_tab)) . '</a> &raquo; ';
        // Project name links back to the project's translation list (drop the
        // locale) so you can always navigate back to the plugin/theme itself.
        $project_back_url = add_query_arg(['page' => 'fluentor-translation-files', 'tab' => $breadcrumb_tab, 'project_type' => $project_type, 'project' => $project_slug], admin_url('admin.php'));
        echo '<a href="' . esc_url($project_back_url) . '">' . esc_html($project['name']) . '</a>';
        if ($locale !== '') echo ' &raquo; <strong>' . esc_html($locale) . '</strong>';
        echo '</p>';
    }

    // The translation editor (project + locale selected) gets the full page
    // width. With multi-thousand-row catalogs, the sidebar's ~320px is better
    // spent on editing space — especially on smaller screens.
    $fluentor_editor_detail = ($project_slug !== '' && $locale !== '');

    echo '<div class="fluentor-layout"><div class="fluentor-main-content">';
    // Languages tab
    fluentor_render_translation_files_languages_tab($tab, $locale, $languages, $projects);

    // WordPress tab
    fluentor_render_translation_files_wordpress_tab($tab, $project_type, $project_slug, $locale, $filtered_catalog, $filter, $search);

    // Themes & Plugins tabs
    fluentor_render_translation_files_projects_tab($tab, $project_type, $project_slug, $locale, $projects, $project, $filtered_catalog, $catalog, $filter, $search);

    // Close the main content column.
    echo '</div>';

    if ($fluentor_editor_detail) {
        // Editor detail is full width: close the layout and page wrappers that
        // the sidebar renderer normally closes on the other tabs.
        echo '</div>'; // .fluentor-layout
        echo '</div>'; // .fluentor-wrap
    } else {
        echo '<div class="fluentor-sidebar">';
        fluentor_render_translation_files_sidebar();
        // The sidebar renderer closes .fluentor-sidebar, .fluentor-layout and .fluentor-wrap.
    }
}
// phpcs:enable WordPress.WP.AlternativeFunctions
