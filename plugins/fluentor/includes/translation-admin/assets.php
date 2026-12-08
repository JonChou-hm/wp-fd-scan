<?php

/**
 * Admin asset enqueueing, JS vars, and provider-readiness
 *
 * @package Fluentor
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- All superglobal reads in this file are read-only request-parameter access (display/routing) with no state change; nonce verification does not apply.
/**
 * Return whether machine translation is configured well enough to run.
 *
 * @return bool
 */
function fluentor_is_translation_provider_ready() {
    $config = fluentor_get_translation_provider_config();
    return !empty( $config['provider'] ) && !empty( $config['api_key'] );
}

/**
 * Return the Elementor editor URL for one post when supported.
 *
 * @param int $post_id Post ID.
 * @return string
 */
function fluentor_get_elementor_editor_post_link(  $post_id  ) {
    $post_id = (int) $post_id;
    if ( $post_id <= 0 ) {
        return '';
    }
    $post = get_post( $post_id );
    if ( !$post instanceof WP_Post ) {
        return '';
    }
    return add_query_arg( [
        'post'   => $post_id,
        'action' => 'elementor',
    ], admin_url( 'post.php' ) );
}

/**
 * Build localized translation admin strings for Fluentor scripts.
 *
 * @return array
 */
function fluentor_get_translation_admin_js_vars() {
    return [
        'translation_languages'                       => ( function_exists( 'fluentor_get_languages' ) ? array_values( array_map( static function ( $language ) {
            return [
                'code' => $language['code'],
                'name' => $language['name'],
                'flag' => ( function_exists( 'fluentor_get_flag_emoji' ) ? fluentor_get_flag_emoji( $language['flag'] ) : '' ),
            ];
        }, fluentor_get_languages() ) ) : [] ),
        'translation_provider_ready'                  => ( function_exists( 'fluentor_is_translation_provider_ready' ) ? fluentor_is_translation_provider_ready() : false ),
        'translation_provider_missing_message'        => __( 'Add an API key in Multilingual Settings before translating posts.', 'fluentor' ),
        'media_translations_enabled'                  => ( function_exists( 'fluentor_media_translation_ui_active' ) && fluentor_media_translation_ui_active() ? '1' : '0' ),
        'media_filter_by_language'                    => __( 'Filter by language', 'fluentor' ),
        'media_filter_all_languages'                  => __( 'All languages', 'fluentor' ),
        'translation_missing_source_language_message' => __( 'Assign an explicit source language to this post before creating translations.', 'fluentor' ),
        'translation_provider_error_message'          => ( function_exists( 'fluentor_get_last_translation_provider_error' ) && fluentor_get_last_translation_provider_error() ? fluentor_get_last_translation_provider_error()['message'] : '' ),
        'translation_modal_intro'                     => __( 'Translate or link to an existing translation.', 'fluentor' ),
        'translation_target_missing'                  => __( 'No %1$s translation is linked yet — create a new draft below, or link an existing post above.', 'fluentor' ),
        'translation_target_existing'                 => __( 'A %1$s translation already exists. You can update it, link a different existing post, or unlink it.', 'fluentor' ),
        'translation_target_outdated'                 => __( 'This translation is outdated and will be refreshed from the current source content.', 'fluentor' ),
        'translation_target_links_edit'               => __( 'Edit translation', 'fluentor' ),
        'translation_target_links_view'               => __( 'View', 'fluentor' ),
        'translation_target_links_preview'            => __( 'Preview', 'fluentor' ),
        'translation_target_links_elementor'          => __( 'Edit with Elementor', 'fluentor' ),
        'translation_manage_nonce'                    => wp_create_nonce( 'fluentor_translation_manage' ),
        'inline_language_nonce'                       => wp_create_nonce( 'fluentor_inline_language' ),
        'settings_provider_test_nonce'                => wp_create_nonce( 'fluentor_settings_provider_test' ),
        'settings_provider_test_loading'              => __( 'Testing connection…', 'fluentor' ),
        'settings_provider_test_missing_key'          => __( 'Enter an API key to test the connection.', 'fluentor' ),
        'term_translate_nonce'                        => wp_create_nonce( 'fluentor_term_translate' ),
        'term_translate_loading'                      => __( 'Translating term…', 'fluentor' ),
        'term_translate_error'                        => __( 'Term translation failed.', 'fluentor' ),
        'term_link_search_placeholder'                => __( 'Search existing terms…', 'fluentor' ),
        'term_link_search_button'                     => __( 'Search', 'fluentor' ),
        'term_link_searching'                         => __( 'Searching terms…', 'fluentor' ),
        'term_link_no_results'                        => __( 'No terms matched your search in this language.', 'fluentor' ),
        'term_link_select_language'                   => __( 'Select a language first.', 'fluentor' ),
        'term_link_linking'                           => __( 'Linking term…', 'fluentor' ),
        'term_link_success'                           => __( 'The terms are now linked as translations.', 'fluentor' ),
        'term_link_error'                             => __( 'Could not link the term.', 'fluentor' ),
        'term_link_failed'                            => __( 'Linking failed.', 'fluentor' ),
        'term_unlink_confirm'                         => __( 'Unlink this term from its translations? The translated terms themselves will not be deleted.', 'fluentor' ),
        'term_unlink_loading'                         => __( 'Unlinking term…', 'fluentor' ),
        'term_unlink_error'                           => __( 'Could not unlink the term.', 'fluentor' ),
        'term_unlink_label'                           => __( 'Unlink', 'fluentor' ),
        'acf_options_nonce'                           => wp_create_nonce( 'fluentor_acf_options' ),
        'acf_options_loading'                         => __( 'Translating options…', 'fluentor' ),
        'acf_options_clearing'                        => __( 'Clearing options translation…', 'fluentor' ),
        'translation_stage_count'                     => ( function_exists( 'fluentor_get_single_translation_stage_count' ) ? fluentor_get_single_translation_stage_count() : 3 ),
        'translation_stage_analyzing'                 => __( 'Analyzing content…', 'fluentor' ),
        'translation_stage_translating'               => __( 'Translating content…', 'fluentor' ),
        'translation_stage_saving'                    => __( 'Saving draft…', 'fluentor' ),
        'translation_counterpart_intro'               => __( 'If the %1$s version already exists, link it here so Fluentor treats it as this post’s %1$s translation — instead of creating a duplicate.', 'fluentor' ),
        'translation_counterpart_replace_intro'       => __( 'A %1$s translation is currently linked. You can link a different existing post, or unlink and create a new one.', 'fluentor' ),
        'translation_counterpart_search_placeholder'  => __( 'Search existing posts in %1$s…', 'fluentor' ),
        'translation_counterpart_search_button'       => __( 'Search Existing Posts', 'fluentor' ),
        'translation_counterpart_search_loading'      => __( 'Searching existing posts in %1$s…', 'fluentor' ),
        'translation_counterpart_select_existing'     => __( 'Select a post from the search results to link it.', 'fluentor' ),
        'translation_counterpart_no_results'          => __( 'No posts matched “%1$s” in %2$s. You can create a new translation below instead.', 'fluentor' ),
        'translation_counterpart_link_button'         => __( 'Link selected post as the %1$s translation', 'fluentor' ),
        'translation_counterpart_link_loading'        => __( 'Linking selected post…', 'fluentor' ),
        'translation_counterpart_link_success'        => __( '“%1$s” is now linked as the %2$s translation.', 'fluentor' ),
        'translation_counterpart_current'             => __( 'Currently linked: %1$s', 'fluentor' ),
        'translation_counterpart_results_label'       => __( 'Search results (%1$d found)', 'fluentor' ),
        'translation_counterpart_create_intro'        => __( 'Fluentor will translate the content into %1$s and save it as a draft for your review.', 'fluentor' ),
        'translation_confirm_create'                  => __( 'Create draft', 'fluentor' ),
        'translation_confirm_update'                  => __( 'Update draft', 'fluentor' ),
        'translation_confirm_done'                    => __( 'Done', 'fluentor' ),
        'translation_duplicate_label'                 => __( 'Duplicate for manual translation', 'fluentor' ),
        'translation_counterpart_unlink_loading'      => __( 'Unlinking translation…', 'fluentor' ),
        'translation_confirm_unlink'                  => __( 'Remove the link to the existing translation? The translated post itself will not be deleted.', 'fluentor' ),
        'translation_confirm_duplicate'               => __( 'Duplicate this post into %1$s without AI translation? Translate it by hand later and publish when ready.', 'fluentor' ),
        'translation_icon_translate'                  => __( 'Translate', 'fluentor' ),
        'translation_icon_duplicate'                  => __( 'Duplicate (translate later)', 'fluentor' ),
        'translation_icon_edit'                       => __( 'Edit translation', 'fluentor' ),
        'translation_icon_view'                       => __( 'View translation', 'fluentor' ),
        'translation_icon_unlink'                     => __( 'Unlink translation', 'fluentor' ),
        'translation_column_all_label'                => __( 'Translations', 'fluentor' ),
        'translation_batch_confirm_heading'           => __( 'Translation completed', 'fluentor' ),
        'translation_batch_confirm_intro'             => __( 'The following translations were created or updated as drafts:', 'fluentor' ),
        'translation_batch_select_posts'              => __( 'Select at least one source post.', 'fluentor' ),
        'translation_batch_select_targets'            => __( 'Select at least one target language.', 'fluentor' ),
        'translation_batch_loading_preview'           => __( 'Generating translation previews. Please keep this page open until the queue finishes.', 'fluentor' ),
        'translation_batch_loading_apply'             => __( 'Creating or updating translated drafts. Please keep this page open until the queue finishes.', 'fluentor' ),
        'translation_batch_progress'                  => __( 'Processing item %1$d of %2$d', 'fluentor' ),
        'translation_batch_preview_complete'          => __( 'Preview complete: %1$d item(s) succeeded, %2$d failed.', 'fluentor' ),
        'translation_batch_apply_complete'            => __( 'Translation complete: %1$d item(s) succeeded, %2$d failed.', 'fluentor' ),
        'translation_batch_preview_heading'           => __( 'Preview Diffs', 'fluentor' ),
        'translation_jobs_none_incomplete'            => __( 'No incomplete jobs to resume.', 'fluentor' ),
        'translation_jobs_resume_complete'            => __( 'Resume complete: %1$d succeeded, %2$d failed.', 'fluentor' ),
        'translation_jobs_resume_progress'            => __( 'Resuming job %1$d of %2$d…', 'fluentor' ),
        'translation_jobs_retrying'                   => __( 'Retrying…', 'fluentor' ),
        'wizard_nonce'                                => wp_create_nonce( 'fluentor_setup_wizard' ),
        'wizard_test_key_loading'                     => __( 'Testing connection…', 'fluentor' ),
        'wizard_test_key_success'                     => __( 'Connection successful.', 'fluentor' ),
        'wizard_test_key_error'                       => __( 'Connection failed.', 'fluentor' ),
        'wizard_provider_descriptions'                => ( function_exists( 'fluentor_get_registered_translation_providers' ) ? array_map( static function ( $provider ) {
            return ( isset( $provider['description'] ) ? (string) $provider['description'] : '' );
        }, fluentor_get_registered_translation_providers() ) : [] ),
    ];
}

/**
 * Enqueue the lightweight translation UI assets on classic post screens.
 *
 * @param string $hook_suffix Current admin hook suffix.
 * @return void
 */
function fluentor_enqueue_translation_admin_assets(  $hook_suffix  ) {
    if ( !is_admin() || !function_exists( 'fluentor_post_type_supports_on_the_go_translation' ) ) {
        return;
    }
    $screen = get_current_screen();
    if ( !$screen || !in_array( $screen->base, ['post', 'edit'], true ) ) {
        return;
    }
    if ( function_exists( 'fluentor_is_elementor_runtime_request' ) && fluentor_is_elementor_runtime_request( $screen ) ) {
        fluentor_log_elementor_template_runtime_event( 'skip_translation_admin_assets', null, [
            'hook_suffix' => (string) $hook_suffix,
        ] );
        return;
    }
    $screen_post_type = '';
    if ( !empty( $screen->post_type ) ) {
        $screen_post_type = $screen->post_type;
    } elseif ( !empty( $_GET['post_type'] ) ) {
        $screen_post_type = sanitize_key( wp_unslash( $_GET['post_type'] ) );
    } elseif ( !empty( $_GET['post'] ) ) {
        $screen_post_type = get_post_type( absint( wp_unslash( $_GET['post'] ) ) );
    }
    if ( $screen_post_type === '' ) {
        return;
    }
    // Attachments are not enabled post types, but their own edit screen and
    // media UI load the same controls when multilingual media is active.
    $is_media_attachment = $screen_post_type === 'attachment' && function_exists( 'fluentor_media_translation_ui_active' ) && fluentor_media_translation_ui_active();
    if ( !$is_media_attachment && !fluentor_post_type_supports_on_the_go_translation( $screen_post_type ) ) {
        return;
    }
    $admin_css_path = FLUENTOR_PLUGIN_DIR . 'assets/css/admin.css';
    $translation_js_path = FLUENTOR_PLUGIN_DIR . 'assets/js/translation-admin.js';
    wp_enqueue_style(
        'fluentor-translation-admin-style',
        FLUENTOR_PLUGIN_URL . 'assets/css/admin.css',
        [],
        ( file_exists( $admin_css_path ) ? (string) filemtime( $admin_css_path ) : FLUENTOR_VERSION )
    );
    wp_enqueue_script(
        'fluentor-translation-admin-script',
        FLUENTOR_PLUGIN_URL . 'assets/js/translation-admin.js',
        ['jquery'],
        ( file_exists( $translation_js_path ) ? (string) filemtime( $translation_js_path ) : FLUENTOR_VERSION ),
        true
    );
    wp_localize_script( 'fluentor-translation-admin-script', 'fluentor_admin_vars', fluentor_get_translation_admin_js_vars() );
    if ( function_exists( 'fluentor_add_debug_log' ) ) {
        fluentor_add_debug_log( 'Enqueued translation admin assets on classic post screen.', 'DEBUG', [
            'hook_suffix'      => (string) $hook_suffix,
            'screen_id'        => (string) $screen->id,
            'screen_base'      => (string) $screen->base,
            'screen_post_type' => (string) $screen_post_type,
        ] );
    }
}

add_action( 'admin_enqueue_scripts', 'fluentor_enqueue_translation_admin_assets' );
/**
 * Enqueue translation UI assets on taxonomy term list screens.
 *
 * Powers the inline language selector and the per-term Translate action.
 *
 * @return void
 */
function fluentor_enqueue_term_screen_assets() {
    if ( !is_admin() ) {
        return;
    }
    $screen = get_current_screen();
    if ( !$screen || $screen->base !== 'edit-tags' || empty( $screen->taxonomy ) ) {
        return;
    }
    if ( !function_exists( 'fluentor_get_multilingual_taxonomies' ) || !in_array( $screen->taxonomy, fluentor_get_multilingual_taxonomies(), true ) ) {
        return;
    }
    $translation_js_path = FLUENTOR_PLUGIN_DIR . 'assets/js/translation-admin.js';
    $admin_css_path = FLUENTOR_PLUGIN_DIR . 'assets/css/admin.css';
    wp_enqueue_style(
        'fluentor-translation-admin-style',
        FLUENTOR_PLUGIN_URL . 'assets/css/admin.css',
        [],
        ( file_exists( $admin_css_path ) ? (string) filemtime( $admin_css_path ) : FLUENTOR_VERSION )
    );
    wp_enqueue_script(
        'fluentor-translation-admin-script',
        FLUENTOR_PLUGIN_URL . 'assets/js/translation-admin.js',
        ['jquery'],
        ( file_exists( $translation_js_path ) ? (string) filemtime( $translation_js_path ) : FLUENTOR_VERSION ),
        true
    );
    wp_localize_script( 'fluentor-translation-admin-script', 'fluentor_admin_vars', fluentor_get_translation_admin_js_vars() );
}

add_action( 'admin_enqueue_scripts', 'fluentor_enqueue_term_screen_assets' );
/**
 * Enqueue translation UI assets on the Media Library list screen.
 *
 * Powers the Language column, inline language selector, and translation chips
 * for attachments when multilingual media is enabled.
 *
 * @return void
 */
function fluentor_enqueue_media_screen_assets() {
    if ( !is_admin() ) {
        return;
    }
    $screen = get_current_screen();
    if ( !$screen || $screen->base !== 'upload' ) {
        return;
    }
    $settings = fluentor_get_multilingual_settings();
    if ( empty( $settings['enable_media_translations'] ) ) {
        return;
    }
    $translation_js_path = FLUENTOR_PLUGIN_DIR . 'assets/js/translation-admin.js';
    $admin_css_path = FLUENTOR_PLUGIN_DIR . 'assets/css/admin.css';
    wp_enqueue_style(
        'fluentor-translation-admin-style',
        FLUENTOR_PLUGIN_URL . 'assets/css/admin.css',
        [],
        ( file_exists( $admin_css_path ) ? (string) filemtime( $admin_css_path ) : FLUENTOR_VERSION )
    );
    wp_enqueue_script(
        'fluentor-translation-admin-script',
        FLUENTOR_PLUGIN_URL . 'assets/js/translation-admin.js',
        ['jquery'],
        ( file_exists( $translation_js_path ) ? (string) filemtime( $translation_js_path ) : FLUENTOR_VERSION ),
        true
    );
    wp_localize_script( 'fluentor-translation-admin-script', 'fluentor_admin_vars', fluentor_get_translation_admin_js_vars() );
}

add_action( 'admin_enqueue_scripts', 'fluentor_enqueue_media_screen_assets' );
/**
 * Enqueue Fluentor admin page assets for wizard, settings, and batch translation UI.
 *
 * @param string $hook_suffix Current admin hook suffix.
 * @return void
 */
function fluentor_enqueue_plugin_admin_assets(  $hook_suffix  ) {
    $bridge_page_slug = ( function_exists( 'fluentor_get_polylang_bridge_page_slug' ) ? fluentor_get_polylang_bridge_page_slug() : 'fluentor-polylang-bridge' );
    $plugin_pages = [
        'toplevel_page_fluentor',
        'admin_page_fluentor-setup-wizard',
        'fluentor_page_fluentor-setup-wizard',
        'fluentor_page_fluentor-ai-translation',
        'fluentor_page_fluentor-multilingual-settings',
        'fluentor_page_' . $bridge_page_slug,
        'admin_page_' . $bridge_page_slug,
        // Include the Translation Files admin page so plugin styles and scripts load there.
        'fluentor_page_fluentor-translation-files',
        'admin_page_fluentor-translation-files',
    ];
    // Fall back on the requested page slug so styles/scripts always load for the
    // plugin's admin pages regardless of how the screen ID resolves.
    $plugin_page_slugs = [
        'fluentor',
        'fluentor-ai-translation',
        'fluentor-setup-wizard',
        'fluentor-multilingual-settings',
        'fluentor-translation-files',
        $bridge_page_slug
    ];
    $screen = get_current_screen();
    $screen_id = ( $screen ? (string) $screen->id : '' );
    $requested_page = ( isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '' );
    if ( !in_array( $screen_id, $plugin_pages, true ) && !in_array( $requested_page, $plugin_page_slugs, true ) ) {
        return;
    }
    $admin_css_path = FLUENTOR_PLUGIN_DIR . 'assets/css/admin.css';
    $admin_js_path = FLUENTOR_PLUGIN_DIR . 'assets/js/admin.js';
    if ( in_array( $screen_id, [
        'fluentor_page_fluentor-multilingual-settings',
        'admin_page_fluentor-multilingual-settings',
        'fluentor_page_fluentor-setup-wizard',
        'admin_page_fluentor-setup-wizard'
    ], true ) ) {
        wp_enqueue_media();
    }
    wp_enqueue_style(
        'fluentor-admin-style',
        FLUENTOR_PLUGIN_URL . 'assets/css/admin.css',
        [],
        ( file_exists( $admin_css_path ) ? (string) filemtime( $admin_css_path ) : FLUENTOR_VERSION )
    );
    wp_enqueue_script(
        'fluentor-admin-script',
        FLUENTOR_PLUGIN_URL . 'assets/js/admin.js',
        ['jquery'],
        ( file_exists( $admin_js_path ) ? (string) filemtime( $admin_js_path ) : FLUENTOR_VERSION ),
        true
    );
    wp_localize_script( 'fluentor-admin-script', 'fluentor_admin_vars', fluentor_get_translation_admin_js_vars() );
    if ( in_array( $screen_id, ['fluentor_page_' . $bridge_page_slug, 'admin_page_' . $bridge_page_slug], true ) && function_exists( 'fluentor_get_polylang_bridge_js_vars' ) ) {
        wp_localize_script( 'fluentor-admin-script', 'fluentor_polylang_bridge_vars', fluentor_get_polylang_bridge_js_vars() );
    }
    if ( in_array( $screen_id, ['fluentor_page_fluentor-translation-files', 'admin_page_fluentor-translation-files'], true ) ) {
        $translation_files_js_path = FLUENTOR_PLUGIN_DIR . 'assets/js/translation-files.js';
        wp_enqueue_script(
            'fluentor-translation-files-script',
            FLUENTOR_PLUGIN_URL . 'assets/js/translation-files.js',
            ['jquery'],
            ( file_exists( $translation_files_js_path ) ? (string) filemtime( $translation_files_js_path ) : FLUENTOR_VERSION ),
            true
        );
        $fluentor_translation_files_vars = [
            'saving'                => __( 'Saving…', 'fluentor' ),
            'save_translations'     => __( 'Save translations', 'fluentor' ),
            'syncing'               => __( 'Syncing…', 'fluentor' ),
            'sync'                  => __( 'Sync', 'fluentor' ),
            'reload_to_see_changes' => __( 'Reload to see changes.', 'fluentor' ),
            'suggestions'           => __( 'Suggestions:', 'fluentor' ),
            'none'                  => __( 'none', 'fluentor' ),
            'placeholder_mismatch'  => __( 'Placeholder mismatch between source and translation', 'fluentor' ),
            'po_source'             => __( 'PO Source', 'fluentor' ),
            'editor'                => __( 'Editor', 'fluentor' ),
            'raw'                   => __( 'Raw', 'fluentor' ),
            'highlighted'           => __( 'Highlighted', 'fluentor' ),
            'copied'                => __( 'Copied!', 'fluentor' ),
            'copy'                  => __( 'Copy', 'fluentor' ),
            'loading'               => __( 'Loading…', 'fluentor' ),
            'diff'                  => __( 'Diff', 'fluentor' ),
            'restoring'             => __( 'Restoring…', 'fluentor' ),
            'restore'               => __( 'Restore', 'fluentor' ),
            'network_error'         => __( 'Network error', 'fluentor' ),
            'generate_from_source'  => __( 'Generate from source', 'fluentor' ),
            'scanning'              => __( 'Scanning…', 'fluentor' ),
            'relocate_btn'          => __( 'Confirm relocation', 'fluentor' ),
            'relocating'            => __( 'Relocating…', 'fluentor' ),
            'delete_file'           => __( 'Delete translation files', 'fluentor' ),
            'deleting'              => __( 'Deleting…', 'fluentor' ),
            'confirm_delete_file'   => __( 'Delete these translation files? This cannot be undone.', 'fluentor' ),
            'install_js'            => __( 'Install official JS translations', 'fluentor' ),
            'installing_js'         => __( 'Installing…', 'fluentor' ),
            'compile_js'            => __( 'Compile JS translations from this file', 'fluentor' ),
            'compiling_js'          => __( 'Compiling…', 'fluentor' ),
            'nonce'                 => wp_create_nonce( 'fluentor_translation_files' ),
            'nplurals'              => fluentor_get_editor_request_nplurals(),
        ];
        wp_localize_script( 'fluentor-translation-files-script', 'fluentor_translation_files_vars', $fluentor_translation_files_vars );
        $translation_editor_js_path = FLUENTOR_PLUGIN_DIR . 'assets/js/translation-files-editor.js';
        wp_enqueue_script(
            'fluentor-translation-files-editor-script',
            FLUENTOR_PLUGIN_URL . 'assets/js/translation-files-editor.js',
            ['jquery', 'fluentor-translation-files-script'],
            ( file_exists( $translation_editor_js_path ) ? (string) filemtime( $translation_editor_js_path ) : FLUENTOR_VERSION ),
            true
        );
    }
    if ( function_exists( 'fluentor_add_debug_log' ) ) {
        fluentor_add_debug_log( 'Enqueued Fluentor plugin admin assets.', 'DEBUG', [
            'hook_suffix' => (string) $hook_suffix,
            'screen_id'   => $screen_id,
            'screen_base' => ( $screen ? (string) $screen->base : '' ),
        ] );
    }
}

add_action( 'admin_enqueue_scripts', 'fluentor_enqueue_plugin_admin_assets' );
/**
 * Enqueue a tiny stylesheet that sizes the Fluentor logo in the admin sidebar.
 *
 * Loaded on EVERY admin screen (the menu is global), unlike the screen-scoped
 * asset enqueues above. Required because WP core does not scale URL-based
 * <img> menu icons — see assets/css/admin-menu-icon.css.
 *
 * @return void
 */
function fluentor_enqueue_admin_menu_icon_style() {
    if ( !is_admin() ) {
        return;
    }
    $menu_icon_css_path = FLUENTOR_PLUGIN_DIR . 'assets/css/admin-menu-icon.css';
    wp_enqueue_style(
        'fluentor-admin-menu-icon',
        FLUENTOR_PLUGIN_URL . 'assets/css/admin-menu-icon.css',
        [],
        ( file_exists( $menu_icon_css_path ) ? (string) filemtime( $menu_icon_css_path ) : FLUENTOR_VERSION )
    );
}

add_action( 'admin_enqueue_scripts', 'fluentor_enqueue_admin_menu_icon_style' );
/**
 * Warn on the Plugins screen before Fluentor is deactivated.
 *
 * Translations saved to the Custom (Fluentor) location are served through
 * Fluentor's own textdomain override, so they stop applying while the plugin is
 * inactive. After deactivation no Fluentor code runs, so the warning has to fire
 * on the deactivate click itself.
 *
 * @return void
 */
function fluentor_enqueue_deactivation_warning() {
    if ( !is_admin() || !current_user_can( 'activate_plugins' ) || !function_exists( 'get_current_screen' ) ) {
        return;
    }
    $screen = get_current_screen();
    if ( !$screen instanceof WP_Screen || $screen->id !== 'plugins' ) {
        return;
    }
    // Nothing to warn about when no override files exist in Fluentor's store.
    if ( !function_exists( 'fluentor_translation_storage_has_any_override_mo' ) || !fluentor_translation_storage_has_any_override_mo() ) {
        return;
    }
    $script_path = FLUENTOR_PLUGIN_DIR . 'assets/js/deactivation-warning.js';
    wp_enqueue_script(
        'fluentor-deactivation-warning',
        FLUENTOR_PLUGIN_URL . 'assets/js/deactivation-warning.js',
        [],
        ( file_exists( $script_path ) ? (string) filemtime( $script_path ) : FLUENTOR_VERSION ),
        true
    );
    wp_localize_script( 'fluentor-deactivation-warning', 'fluentorDeactivationWarning', [
        'plugin' => plugin_basename( FLUENTOR_PLUGIN_FILE ),
        'text'   => __( 'Fluentor is loading translations from its own folder. Those translations stop applying while Fluentor is inactive. Download them from Translation Files > File info first, or move them into WordPress using the Pro file locations.', 'fluentor' ),
    ] );
}

add_action( 'admin_enqueue_scripts', 'fluentor_enqueue_deactivation_warning' );
// phpcs:enable WordPress.Security.NonceVerification.Recommended