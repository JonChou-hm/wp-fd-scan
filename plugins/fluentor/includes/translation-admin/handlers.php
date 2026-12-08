<?php

/**
 * Admin settings, wizard, single-post, and AJAX submission handlers
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Register multilingual settings.
 *
 * @return void
 */
function fluentor_register_multilingual_settings()
{
    register_setting(
        'fluentor_multilingual_settings_group',
        FLUENTOR_MULTILINGUAL_OPTION,
        [
            'type' => 'array',
            'sanitize_callback' => 'fluentor_sanitize_multilingual_settings',
            'default' => fluentor_get_multilingual_settings(),
        ]
    );
}
add_action('admin_init', 'fluentor_register_multilingual_settings');



/**
 * Handle multilingual settings and language manager submissions.
 *
 * @return void
 */
function fluentor_handle_multilingual_admin_submissions()
{
    if (!is_admin() || !current_user_can('manage_options')) {
        return;
    }

    $page = isset($_REQUEST['page']) ? sanitize_key(wp_unslash($_REQUEST['page'])) : '';
    $settings_page_slug = function_exists('fluentor_get_multilingual_settings_page_slug') ? fluentor_get_multilingual_settings_page_slug() : 'fluentor-multilingual-settings';
    if ($page !== $settings_page_slug) {
        return;
    }

    $base_url = admin_url('admin.php?page=' . $settings_page_slug);
    $settings = fluentor_get_multilingual_settings();

    if (isset($_GET['fluentor_language_action'], $_GET['language_code'], $_GET['_wpnonce'])) {
        $action = sanitize_key(wp_unslash($_GET['fluentor_language_action']));
        $language_code = fluentor_sanitize_language_code(sanitize_text_field(wp_unslash($_GET['language_code'])));
        if (wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'fluentor_language_action_' . $action . '_' . $language_code)) {
            if ($action === 'delete' && count($settings['languages']) > 1) {
                fluentor_delete_language_from_settings($settings, $language_code);
                wp_safe_redirect(add_query_arg('fluentor_notice', 'language_deleted', $base_url));
                exit;
            }

            if ($action === 'set_default' && fluentor_language_exists($language_code)) {
                $settings['default_language'] = $language_code;
                fluentor_save_multilingual_settings($settings);
                wp_safe_redirect(add_query_arg('fluentor_notice', 'language_default_updated', $base_url));
                exit;
            }
        }
    }

    if (isset($_POST['fluentor_language_manager_action'], $_POST['fluentor_language_manager_nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['fluentor_language_manager_nonce'])), 'fluentor_language_manager')) {
        $action = sanitize_key(wp_unslash($_POST['fluentor_language_manager_action']));
        $language = [
            'original_code' => isset($_POST['fluentor_language_original_code']) ? fluentor_sanitize_language_code(sanitize_text_field(wp_unslash($_POST['fluentor_language_original_code']))) : '',
            'name' => isset($_POST['fluentor_language_name']) ? sanitize_text_field(wp_unslash($_POST['fluentor_language_name'])) : '',
            'locale' => isset($_POST['fluentor_language_locale']) ? sanitize_text_field(wp_unslash($_POST['fluentor_language_locale'])) : '',
            'code' => isset($_POST['fluentor_language_code']) ? fluentor_sanitize_language_code(sanitize_text_field(wp_unslash($_POST['fluentor_language_code']))) : '',
            'domain' => isset($_POST['fluentor_language_domain']) ? sanitize_text_field(wp_unslash($_POST['fluentor_language_domain'])) : '',
            'flag' => isset($_POST['fluentor_language_flag']) ? sanitize_key(wp_unslash($_POST['fluentor_language_flag'])) : '',
            'flag_image' => isset($_POST['fluentor_language_flag_image']) ? esc_url_raw(wp_unslash($_POST['fluentor_language_flag_image'])) : '',
            'order' => isset($_POST['fluentor_language_order']) ? absint(wp_unslash($_POST['fluentor_language_order'])) : 0,
        ];

        if ($action === 'save_language') {
            if ($language['name'] === '' || $language['locale'] === '' || $language['code'] === '') {
                wp_safe_redirect(add_query_arg([
                    'fluentor_notice' => 'language_invalid',
                    'fluentor_edit_language' => $language['original_code'] !== '' ? $language['original_code'] : $language['code'],
                ], $base_url));
                exit;
            }

            fluentor_upsert_language_in_settings($settings, $language);
            wp_safe_redirect(add_query_arg('fluentor_notice', 'language_saved', $base_url));
            exit;
        }
    }

    if (isset($_POST['fluentor_multilingual_settings_action'], $_POST['fluentor_multilingual_settings_nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['fluentor_multilingual_settings_nonce'])), 'fluentor_multilingual_settings_save')) {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Settings array is sanitized field-by-field in fluentor_save_multilingual_settings().
        $posted_settings = isset($_POST[FLUENTOR_MULTILINGUAL_OPTION]) && is_array($_POST[FLUENTOR_MULTILINGUAL_OPTION]) ? wp_unslash($_POST[FLUENTOR_MULTILINGUAL_OPTION]) : [];
        $old_default_language = $settings['default_language'];
        $new_default_language = isset($posted_settings['default_language']) ? sanitize_key($posted_settings['default_language']) : $old_default_language;
        $confirmed_default_change = !empty($_POST['fluentor_confirm_default_language_change']);

        if ($new_default_language !== $old_default_language && !$confirmed_default_change) {
            $posted_settings['default_language'] = $old_default_language;
            fluentor_save_multilingual_settings($posted_settings);
            wp_safe_redirect(add_query_arg('fluentor_notice', 'default_language_change_requires_confirmation', $base_url));
            exit;
        }

        $saved_settings = fluentor_save_multilingual_settings($posted_settings);

        // Saving the settings is a completed-setup signal: remember it so a later
        // Free → Pro upgrade (which may re-seed a wiped configuration) never forces
        // the wizard again. The marker is never removed on uninstall.
        update_option(FLUENTOR_SETUP_WIZARD_COMPLETED_OPTION, 1, false);

        // When a new content type is enabled, register its existing content for
        // translation by assigning the default language to posts that have no
        // language yet, so they immediately appear as candidates on the AI
        // Translation page (e.g. custom post types created by Pods). Posts that
        // already have a language are left untouched.
        $old_post_types = !empty($settings['enabled_post_types']) && is_array($settings['enabled_post_types']) ? array_map('sanitize_key', $settings['enabled_post_types']) : [];
        $new_post_types = !empty($saved_settings['enabled_post_types']) && is_array($saved_settings['enabled_post_types']) ? array_map('sanitize_key', $saved_settings['enabled_post_types']) : [];
        $newly_enabled_post_types = array_values(array_diff($new_post_types, $old_post_types));
        if (!empty($newly_enabled_post_types) && function_exists('fluentor_assign_existing_post_languages')) {
            fluentor_assign_existing_post_languages($saved_settings['default_language'], $newly_enabled_post_types, 'missing', $old_default_language);
        }

        if ($new_default_language !== $old_default_language && $confirmed_default_change) {
            $updated = fluentor_assign_existing_post_languages($saved_settings['default_language'], $saved_settings['enabled_post_types'], 'default', $old_default_language);
            wp_safe_redirect(add_query_arg([
                'fluentor_notice' => 'default_language_changed',
                'updated_count' => $updated,
            ], $base_url));
            exit;
        }

        wp_safe_redirect(add_query_arg('fluentor_notice', 'settings_saved', $base_url));
        exit;
    }

    if (isset($_POST['fluentor_existing_content_action'], $_POST['fluentor_existing_content_nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['fluentor_existing_content_nonce'])), 'fluentor_existing_content_assignment')) {
        $target_language = isset($_POST['fluentor_existing_content_language']) ? sanitize_key(wp_unslash($_POST['fluentor_existing_content_language'])) : $settings['default_language'];
        $assignment_mode = isset($_POST['fluentor_existing_content_mode']) ? sanitize_key(wp_unslash($_POST['fluentor_existing_content_mode'])) : 'missing';
        $updated = fluentor_assign_existing_post_languages($target_language, $settings['enabled_post_types'], $assignment_mode, $settings['default_language']);
        wp_safe_redirect(add_query_arg([
            'fluentor_notice' => 'existing_content_assigned',
            'updated_count' => $updated,
            'assigned_language' => $target_language,
        ], $base_url));
        exit;
    }
}
add_action('admin_init', 'fluentor_handle_multilingual_admin_submissions', 20);



/**
 * Handle setup wizard finish and skip actions before any admin output is sent.
 *
 * @return void
 */
function fluentor_handle_setup_wizard_submissions()
{
    if (!is_admin() || !current_user_can('manage_options')) {
        return;
    }

    $page = isset($_REQUEST['page']) ? sanitize_key(wp_unslash($_REQUEST['page'])) : '';
    if ($page !== 'fluentor-setup-wizard' || empty($_POST['fluentor_wizard_action'])) {
        return;
    }

    $requested_action = sanitize_key(wp_unslash($_POST['fluentor_wizard_action']));
    if (!in_array($requested_action, ['finish', 'skip'], true)) {
        return;
    }

    if (!isset($_POST['fluentor_setup_wizard_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['fluentor_setup_wizard_nonce'])), 'fluentor_setup_wizard')) {
        return;
    }

    if ($requested_action === 'finish') {
        $settings = fluentor_get_setup_wizard_state();
        update_option(FLUENTOR_MULTILINGUAL_OPTION, $settings, false);
        if (function_exists('fluentor_reset_multilingual_settings_cache')) {
            fluentor_reset_multilingual_settings_cache();
        }
        if (fluentor_should_assign_existing_posts_from_wizard()) {
            fluentor_assign_missing_post_languages($settings['default_language'], $settings['enabled_post_types']);
        }
        delete_option('fluentor_show_setup_wizard');
        // Durable marker: survives uninstall so a later Free → Pro upgrade never
        // forces the wizard again (see FLUENTOR_SETUP_WIZARD_COMPLETED_OPTION).
        update_option(FLUENTOR_SETUP_WIZARD_COMPLETED_OPTION, 1, false);
        flush_rewrite_rules();
        $dashboard_page_slug = function_exists('fluentor_get_dashboard_page_slug') ? fluentor_get_dashboard_page_slug() : 'fluentor';
        wp_safe_redirect(admin_url('admin.php?page=' . $dashboard_page_slug . '&fluentor_notice=wizard_complete'));
        exit;
    }

    delete_option('fluentor_show_setup_wizard');
    // Durable marker: survives uninstall so a later Free → Pro upgrade never
    // forces the wizard again (see FLUENTOR_SETUP_WIZARD_COMPLETED_OPTION).
    update_option(FLUENTOR_SETUP_WIZARD_COMPLETED_OPTION, 1, false);
    $settings_page_slug = function_exists('fluentor_get_multilingual_settings_page_slug') ? fluentor_get_multilingual_settings_page_slug() : 'fluentor-multilingual-settings';
    wp_safe_redirect(admin_url('admin.php?page=' . $settings_page_slug));
    exit;
}
add_action('admin_init', 'fluentor_handle_setup_wizard_submissions', 25);



/**
 * Handle on-the-go post translation requests.
 *
 * @return void
 */
function fluentor_handle_single_post_translation_submission()
{
    if (!is_admin() || empty($_POST['fluentor_single_translation_action'])) {
        return;
    }

    if (!isset($_POST['fluentor_single_translation_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['fluentor_single_translation_nonce'])), 'fluentor_single_translation')) {
        return;
    }

    $action = isset($_POST['fluentor_single_translation_action']) ? sanitize_key(wp_unslash($_POST['fluentor_single_translation_action'])) : '';
    if (!in_array($action, ['translate_post', 'duplicate_post'], true)) {
        return;
    }

    $post_id = isset($_POST['fluentor_source_post_id']) ? absint(wp_unslash($_POST['fluentor_source_post_id'])) : 0;
    $target_language = isset($_POST['fluentor_target_language']) ? fluentor_resolve_language_code(sanitize_text_field(wp_unslash($_POST['fluentor_target_language']))) : '';
    $redirect_url = isset($_POST['fluentor_redirect_url']) ? esc_url_raw(wp_unslash($_POST['fluentor_redirect_url'])) : '';
    $redirect_url = $redirect_url !== '' ? $redirect_url : fluentor_get_single_translation_redirect_url($post_id);

    $post = $post_id ? get_post($post_id) : null;
    if (!$post instanceof WP_Post) {
        wp_safe_redirect(add_query_arg('fluentor_notice', 'single_translation_invalid_post', admin_url()));
        exit;
    }

    if (!current_user_can('edit_post', $post_id)) {
        wp_die(esc_html__('Sorry, you are not allowed to translate this post.', 'fluentor'));
    }

    if (!fluentor_post_type_supports_on_the_go_translation($post->post_type)) {
        wp_safe_redirect(add_query_arg('fluentor_notice', 'single_translation_unsupported', $redirect_url));
        exit;
    }

    if (!fluentor_post_has_explicit_language($post_id)) {
        wp_safe_redirect(add_query_arg([
            'fluentor_notice' => 'single_translation_missing_source_language',
            'post' => $post_id,
        ], $redirect_url));
        exit;
    }

    // AI translation needs a configured provider; the manual duplicate
    // (translate-later) path needs neither.
    if ($action === 'translate_post' && !fluentor_is_translation_provider_ready()) {
        wp_safe_redirect(add_query_arg('fluentor_notice', 'single_translation_provider_missing', $redirect_url));
        exit;
    }

    $source_language = fluentor_get_post_language($post_id);
    if ($target_language === '' || !fluentor_language_exists($target_language) || $target_language === $source_language) {
        wp_safe_redirect(add_query_arg('fluentor_notice', 'single_translation_invalid_target', $redirect_url));
        exit;
    }

    try {
        if ($action === 'duplicate_post') {
            $preview = fluentor_prepare_post_duplicate_payload($post_id, $target_language);
        } else {
            $preview = fluentor_prepare_post_translation_preview($post_id, $target_language);
        }
        $result = fluentor_apply_post_translation_preview($preview);
        $success_args = [
            'fluentor_notice' => $action === 'duplicate_post' ? 'single_translation_duplicate_success' : 'single_translation_success',
            'source_post_id' => $post_id,
            'target_post_id' => $result['target_post_id'],
            'target_language' => $target_language,
        ];
        $target_edit_link = !empty($result['target_post_id']) ? get_edit_post_link((int) $result['target_post_id'], 'raw') : '';
        $success_redirect = $target_edit_link ? add_query_arg($success_args, $target_edit_link) : add_query_arg($success_args, $redirect_url);
        wp_safe_redirect($success_redirect);
        exit;
    } catch (Throwable $exception) {
        // Throwable also covers PHP 8 Error/TypeError, so a bad payload surfaces
        // as a notice instead of a white screen.
        wp_safe_redirect(add_query_arg([
            'fluentor_notice' => 'single_translation_failed',
            'source_post_id' => $post_id,
            'target_language' => $target_language,
            'message' => rawurlencode($exception->getMessage()),
        ], $redirect_url));
        exit;
    }
}
add_action('admin_init', 'fluentor_handle_single_post_translation_submission', 30);



/**
 * Search existing posts that can be linked as translation counterparts.
 *
 * @return void
 */
function fluentor_handle_translation_counterpart_search_ajax()
{
    $source_post_id = isset($_POST['source_post_id']) ? absint(wp_unslash($_POST['source_post_id'])) : 0;
    $target_language = isset($_POST['target_language']) ? fluentor_resolve_language_code(sanitize_text_field(wp_unslash($_POST['target_language']))) : '';
    $search = isset($_POST['search']) ? sanitize_text_field(wp_unslash($_POST['search'])) : '';

    if ($source_post_id <= 0 || !current_user_can('edit_post', $source_post_id)) {
        wp_send_json_error(['message' => __('Sorry, you are not allowed to inspect translation counterparts for this post.', 'fluentor')], 403);
    }

    check_ajax_referer('fluentor_translation_manage', 'nonce');

    if (!fluentor_language_exists($target_language)) {
        wp_send_json_error(['message' => __('Select a valid target language before searching for an existing counterpart.', 'fluentor')], 400);
    }

    if (function_exists('fluentor_get_explicit_post_language_code') && fluentor_get_explicit_post_language_code($source_post_id) === '') {
        wp_send_json_error(['message' => __('Assign a source language to this post before searching for existing translations.', 'fluentor')], 400);
    }

    $items = fluentor_get_translation_counterpart_candidates($source_post_id, $target_language, $search);
    wp_send_json_success(['items' => $items]);
}
add_action('wp_ajax_etp_search_translation_counterparts', 'fluentor_handle_translation_counterpart_search_ajax');



/**
 * Link an existing post as a translation counterpart over AJAX.
 *
 * @return void
 */
function fluentor_handle_translation_counterpart_link_ajax()
{
    $source_post_id = isset($_POST['source_post_id']) ? absint(wp_unslash($_POST['source_post_id'])) : 0;
    $target_post_id = isset($_POST['target_post_id']) ? absint(wp_unslash($_POST['target_post_id'])) : 0;
    $target_language = isset($_POST['target_language']) ? fluentor_resolve_language_code(sanitize_text_field(wp_unslash($_POST['target_language']))) : '';

    if ($source_post_id <= 0 || $target_post_id <= 0 || !current_user_can('edit_post', $source_post_id) || !current_user_can('edit_post', $target_post_id)) {
        wp_send_json_error(['message' => __('Sorry, you are not allowed to link these posts.', 'fluentor')], 403);
    }

    check_ajax_referer('fluentor_translation_manage', 'nonce');

    $result = fluentor_link_existing_translation_counterpart($source_post_id, $target_post_id, $target_language);
    if (is_wp_error($result)) {
        wp_send_json_error(['message' => $result->get_error_message()], 400);
    }

    $source_post = get_post($source_post_id);
    if (!$source_post instanceof WP_Post) {
        wp_send_json_error(['message' => __('The source post could not be reloaded after linking.', 'fluentor')], 500);
    }

    wp_send_json_success([
        'message' => __('The existing post was linked as this translation.', 'fluentor'),
        'translation' => fluentor_get_single_translation_trigger_data($source_post),
    ]);
}
add_action('wp_ajax_etp_link_translation_counterpart', 'fluentor_handle_translation_counterpart_link_ajax');



/**
 * Unlink an existing translation counterpart over AJAX.
 *
 * @return void
 */
function fluentor_handle_translation_counterpart_unlink_ajax()
{
    $source_post_id = isset($_POST['source_post_id']) ? absint(wp_unslash($_POST['source_post_id'])) : 0;
    $target_language = isset($_POST['target_language']) ? fluentor_resolve_language_code(sanitize_text_field(wp_unslash($_POST['target_language']))) : '';

    if ($source_post_id <= 0 || !current_user_can('edit_post', $source_post_id)) {
        wp_send_json_error(['message' => __('Sorry, you are not allowed to unlink translations for this post.', 'fluentor')], 403);
    }

    check_ajax_referer('fluentor_translation_manage', 'nonce');

    if (!fluentor_language_exists($target_language)) {
        wp_send_json_error(['message' => __('Select a valid target language before unlinking a counterpart.', 'fluentor')], 400);
    }

    $result = fluentor_unlink_translation_counterpart($source_post_id, $target_language);
    if (is_wp_error($result)) {
        wp_send_json_error(['message' => $result->get_error_message()], 400);
    }

    $source_post = get_post($source_post_id);
    if (!$source_post instanceof WP_Post) {
        wp_send_json_error(['message' => __('The source post could not be reloaded after unlinking.', 'fluentor')], 500);
    }

    wp_send_json_success([
        'message' => __('The translation relationship was removed. The translated post was kept.', 'fluentor'),
        'translation' => fluentor_get_single_translation_trigger_data($source_post),
    ]);
}
add_action('wp_ajax_fluentor_unlink_translation_counterpart', 'fluentor_handle_translation_counterpart_unlink_ajax');



/**
 * Refresh the translation cells of the AI Translation results table over AJAX.
 *
 * Re-renders only the "Translation" column for the requested target language so
 * the user can switch targets (or see results right after a batch) without a
 * full page reload that would clear the selected source posts.
 *
 * @return void
 */
function fluentor_handle_translation_column_ajax()
{
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => __('Sorry, you are not allowed to view translation candidates.', 'fluentor')], 403);
    }

    check_ajax_referer('fluentor_translation_action', 'nonce');

    $post_ids = isset($_POST['post_ids']) && is_array($_POST['post_ids']) ? array_values(array_filter(array_map('intval', (array) wp_unslash($_POST['post_ids'])))) : [];
    $target_language = isset($_POST['target_language']) ? fluentor_resolve_language_code(sanitize_text_field(wp_unslash($_POST['target_language']))) : '';

    if (empty($post_ids)) {
        wp_send_json_error(['message' => __('Invalid translation column request.', 'fluentor')], 400);
    }

    if ($target_language !== '' && !fluentor_language_exists($target_language)) {
        wp_send_json_error(['message' => __('Select a valid target language for the translation column.', 'fluentor')], 400);
    }

    $cells = [];
    foreach ($post_ids as $post_id) {
        $cells[(string) $post_id] = $target_language !== ''
            ? fluentor_render_translation_target_cell($post_id, $target_language)
            : fluentor_render_translation_summary_cell($post_id);
    }

    wp_send_json_success([
        'target_language' => $target_language,
        'cells' => $cells,
    ]);
}
add_action('wp_ajax_fluentor_get_translation_column', 'fluentor_handle_translation_column_ajax');



/**
 * Test a translation provider API key from the setup wizard over AJAX.
 *
 * Validates the request, calls the provider with one short text, and returns
 * the result without persisting anything.
 *
 * @return void
 */
function fluentor_handle_wizard_provider_key_test_ajax()
{
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => __('Sorry, you are not allowed to test the connection.', 'fluentor')], 403);
    }

    check_ajax_referer('fluentor_setup_wizard', 'nonce');

    $provider = isset($_POST['provider']) ? sanitize_key(wp_unslash($_POST['provider'])) : '';
    $api_key = isset($_POST['api_key']) ? sanitize_text_field(wp_unslash($_POST['api_key'])) : '';

    $result = fluentor_test_translation_provider_key($provider, $api_key);

    if (empty($result['success'])) {
        wp_send_json_error(['message' => isset($result['message']) ? $result['message'] : __('Connection failed.', 'fluentor')]);
    }

    wp_send_json_success(['message' => isset($result['message']) ? $result['message'] : __('Connection successful.', 'fluentor')]);
}
add_action('wp_ajax_fluentor_wizard_test_provider_key', 'fluentor_handle_wizard_provider_key_test_ajax');


/**
 * Test a translation provider API key from the Multilingual Settings page over AJAX.
 *
 * Uses the same registry-driven tester as the setup wizard, so any registered
 * provider (including third-party ones added through the
 * 'fluentor_translation_providers' filter) can be validated without persisting.
 *
 * @return void
 */
function fluentor_handle_settings_provider_key_test_ajax()
{
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => __('Sorry, you are not allowed to test the connection.', 'fluentor')], 403);
    }

    check_ajax_referer('fluentor_settings_provider_test', 'nonce');

    $provider = isset($_POST['provider']) ? sanitize_key(wp_unslash($_POST['provider'])) : '';
    $api_key = isset($_POST['api_key']) ? sanitize_text_field(wp_unslash($_POST['api_key'])) : '';

    $result = fluentor_test_translation_provider_key($provider, $api_key);

    if (empty($result['success'])) {
        wp_send_json_error(['message' => isset($result['message']) ? $result['message'] : __('Connection failed.', 'fluentor')]);
    }

    wp_send_json_success(['message' => isset($result['message']) ? $result['message'] : __('Connection successful.', 'fluentor')]);
}
add_action('wp_ajax_fluentor_settings_test_provider_key', 'fluentor_handle_settings_provider_key_test_ajax');
