<?php

/**
 * Multilingual — Elementor template runtime context, validation, and resolution logging
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- All superglobal reads in this file are read-only request-parameter access (display/routing) with no state change; nonce verification does not apply.

/**
 * Validate and repair the Theme Builder hydration markers on one translated template.
 *
 * @param int    $source_post_id Source template ID.
 * @param int    $target_post_id Target translated template ID.
 * @param string $reason Validation reason.
 * @return array
 */
function fluentor_validate_translated_elementor_theme_document($source_post_id, $target_post_id, $reason = '')
{
    $source_post_id = (int) $source_post_id;
    $target_post_id = (int) $target_post_id;
    $reason = is_scalar($reason) ? (string) $reason : '';
    $result = [
        'source_snapshot' => fluentor_get_elementor_theme_document_snapshot($source_post_id),
        'target_snapshot_before' => fluentor_get_elementor_theme_document_snapshot($target_post_id),
        'target_snapshot_after' => [],
        'applied_repairs' => [],
        'matches_source_theme_document' => false,
    ];

    $source_post = get_post($source_post_id);
    $target_post = get_post($target_post_id);
    if (
        !$source_post instanceof WP_Post
        || !$target_post instanceof WP_Post
        || $source_post->post_type !== 'elementor_library'
        || $target_post->post_type !== 'elementor_library'
    ) {
        $result['target_snapshot_after'] = $result['target_snapshot_before'];
        return $result;
    }

    $repair_meta_keys = [
        '_elementor_template_type',
        '_elementor_edit_mode',
    ];

    foreach ($repair_meta_keys as $meta_key) {
        $source_value = get_post_meta($source_post_id, $meta_key, true);
        $target_value = get_post_meta($target_post_id, $meta_key, true);
        if ($source_value === '' || $source_value === null) {
            continue;
        }

        if ($target_value !== $source_value) {
            update_post_meta($target_post_id, $meta_key, $source_value);
            $result['applied_repairs'][$meta_key] = 'copied_from_source';
        }
    }

    $source_location_meta = get_post_meta($source_post_id, '_elementor_location', true);
    $target_location_meta = get_post_meta($target_post_id, '_elementor_location', true);
    if ($source_location_meta !== '' && $source_location_meta !== null && $target_location_meta !== $source_location_meta) {
        update_post_meta($target_post_id, '_elementor_location', $source_location_meta);
        $result['applied_repairs']['_elementor_location'] = 'copied_from_source';
    }

    $source_terms = wp_get_object_terms($source_post_id, 'elementor_library_type', ['fields' => 'slugs']);
    $target_terms = wp_get_object_terms($target_post_id, 'elementor_library_type', ['fields' => 'slugs']);
    if (!is_wp_error($source_terms) && is_array($source_terms)) {
        $source_terms = array_values(array_map('strval', $source_terms));
        $target_terms = is_wp_error($target_terms) || !is_array($target_terms) ? [] : array_values(array_map('strval', $target_terms));
        sort($source_terms);
        sort($target_terms);
        if ($source_terms !== $target_terms) {
            wp_set_object_terms($target_post_id, $source_terms, 'elementor_library_type');
            $result['applied_repairs']['elementor_library_type'] = $source_terms;
        }
    }

    if (!empty($result['applied_repairs'])) {
        clean_post_cache($target_post_id);
        if (function_exists('fluentor_clear_elementor_cache_for_post')) {
            fluentor_clear_elementor_cache_for_post($target_post_id);
        }
    }

    $result['target_snapshot_after'] = fluentor_get_elementor_theme_document_snapshot($target_post_id);
    $result['matches_source_theme_document'] = !empty($result['source_snapshot']['is_theme_document'])
        && !empty($result['target_snapshot_after']['is_theme_document'])
        && $result['source_snapshot']['resolved_location'] === $result['target_snapshot_after']['resolved_location']
        && $result['source_snapshot']['resolved_document_type'] === $result['target_snapshot_after']['resolved_document_type'];

    if (function_exists('fluentor_add_debug_log')) {
        fluentor_add_debug_log('Validated translated Elementor Theme Builder document.', $result['matches_source_theme_document'] ? 'DEBUG' : 'ERROR', [
            'reason' => $reason,
            'source_post_id' => $source_post_id,
            'target_post_id' => $target_post_id,
            'matches_source_theme_document' => $result['matches_source_theme_document'],
            'applied_repairs' => $result['applied_repairs'],
            'source_snapshot' => $result['source_snapshot'],
            'target_snapshot_before' => $result['target_snapshot_before'],
            'target_snapshot_after' => $result['target_snapshot_after'],
        ]);
    }

    return $result;
}


/**
 * Record one Theme Builder resolution outcome for the current request.
 *
 * @param string $location Theme Builder location slug.
 * @param int    $original_template_id Source template ID.
 * @param string $event Resolution event.
 * @param int    $translated_template_id Translated template ID, when applicable.
 * @return void
 */
function fluentor_record_theme_builder_resolution($location, $original_template_id, $event, $translated_template_id = 0)
{
    $original_template_id = (int) $original_template_id;
    if ($original_template_id <= 0) {
        return;
    }

    $state = fluentor_get_theme_builder_resolution_state();
    $summary = isset($state['template_resolution_summary']) && is_array($state['template_resolution_summary'])
        ? $state['template_resolution_summary']
        : [];
    $location_key = $location !== '' ? (string) $location : '(unknown)';

    if (!isset($summary[$location_key]) || !is_array($summary[$location_key])) {
        $summary[$location_key] = [
            'considered_original_template_ids' => [],
            'translated_template_ids' => [],
            'skipped_untranslated_original_template_ids' => [],
            'skipped_unpublished_translation_original_template_ids' => [],
            'served_template_ids' => [],
            'source_only_fallback_original_template_ids' => [],
            'source_only_fallback_translation_template_ids' => [],
            'render_mode' => 'none',
        ];
    }

    $summary[$location_key]['considered_original_template_ids'][] = $original_template_id;
    $summary[$location_key]['considered_original_template_ids'] = array_values(array_unique(array_map('intval', $summary[$location_key]['considered_original_template_ids'])));

    $translated_template_id = (int) $translated_template_id;
    if ($translated_template_id > 0) {
        $summary[$location_key]['translated_template_ids'][] = $translated_template_id;
        $summary[$location_key]['translated_template_ids'] = array_values(array_unique(array_map('intval', $summary[$location_key]['translated_template_ids'])));
    }

    if ($event === 'skip_untranslated_template_for_language') {
        $summary[$location_key]['skipped_untranslated_original_template_ids'][] = $original_template_id;
        $summary[$location_key]['skipped_untranslated_original_template_ids'] = array_values(array_unique(array_map('intval', $summary[$location_key]['skipped_untranslated_original_template_ids'])));
    } elseif ($event === 'skip_unpublished_translation_for_language') {
        $summary[$location_key]['skipped_unpublished_translation_original_template_ids'][] = $original_template_id;
        $summary[$location_key]['skipped_unpublished_translation_original_template_ids'] = array_values(array_unique(array_map('intval', $summary[$location_key]['skipped_unpublished_translation_original_template_ids'])));
    } elseif ($event === 'serving_translation' && $translated_template_id > 0) {
        $summary[$location_key]['served_template_ids'][] = $translated_template_id;
        $summary[$location_key]['served_template_ids'] = array_values(array_unique(array_map('intval', $summary[$location_key]['served_template_ids'])));
        $summary[$location_key]['render_mode'] = 'translated';
    } elseif ($event === 'serving_source_template_due_to_missing_translation') {
        $summary[$location_key]['skipped_untranslated_original_template_ids'][] = $original_template_id;
        $summary[$location_key]['skipped_untranslated_original_template_ids'] = array_values(array_unique(array_map('intval', $summary[$location_key]['skipped_untranslated_original_template_ids'])));
        $summary[$location_key]['source_only_fallback_original_template_ids'][] = $original_template_id;
        $summary[$location_key]['source_only_fallback_original_template_ids'] = array_values(array_unique(array_map('intval', $summary[$location_key]['source_only_fallback_original_template_ids'])));
        $summary[$location_key]['render_mode'] = 'source_only_fallback';
    } elseif ($event === 'serving_source_template_due_to_unpublished_translation') {
        $summary[$location_key]['skipped_unpublished_translation_original_template_ids'][] = $original_template_id;
        $summary[$location_key]['skipped_unpublished_translation_original_template_ids'] = array_values(array_unique(array_map('intval', $summary[$location_key]['skipped_unpublished_translation_original_template_ids'])));
        $summary[$location_key]['source_only_fallback_original_template_ids'][] = $original_template_id;
        $summary[$location_key]['source_only_fallback_original_template_ids'] = array_values(array_unique(array_map('intval', $summary[$location_key]['source_only_fallback_original_template_ids'])));
        if ($translated_template_id > 0) {
            $summary[$location_key]['source_only_fallback_translation_template_ids'][] = $translated_template_id;
            $summary[$location_key]['source_only_fallback_translation_template_ids'] = array_values(array_unique(array_map('intval', $summary[$location_key]['source_only_fallback_translation_template_ids'])));
        }
        $summary[$location_key]['render_mode'] = 'source_only_fallback';
    } elseif ($event === 'serving_source_template_due_to_invalid_translation') {
        $summary[$location_key]['source_only_fallback_original_template_ids'][] = $original_template_id;
        $summary[$location_key]['source_only_fallback_original_template_ids'] = array_values(array_unique(array_map('intval', $summary[$location_key]['source_only_fallback_original_template_ids'])));
        if ($translated_template_id > 0) {
            $summary[$location_key]['source_only_fallback_translation_template_ids'][] = $translated_template_id;
            $summary[$location_key]['source_only_fallback_translation_template_ids'] = array_values(array_unique(array_map('intval', $summary[$location_key]['source_only_fallback_translation_template_ids'])));
        }
        $summary[$location_key]['render_mode'] = 'source_only_fallback';
    }

    fluentor_mark_theme_builder_resolution_state('template_resolution_summary', $summary);
}


/**
 * Log one Theme Builder template swap decision.
 *
 * @param string $event Event label.
 * @param array  $payload Extra payload fields.
 * @return void
 */
function fluentor_log_theme_builder_template_swap($event, array $payload = [])
{
    if (!function_exists('fluentor_add_debug_log')) {
        return;
    }

    fluentor_add_debug_log('Elementor template swap decision.', 'DEBUG', array_merge([
        'event' => (string) $event,
        'request_url' => function_exists('fluentor_get_current_request_url') ? fluentor_get_current_request_url() : '',
        'request_language' => function_exists('fluentor_get_current_language') ? fluentor_get_current_language() : '',
        'is_admin' => is_admin(),
    ], $payload));
}


/**
 * Return structured context for Elementor template editor/runtime requests.
 *
 * @param WP_Screen|null $screen Optional admin screen object.
 * @return array
 */
function fluentor_get_elementor_template_runtime_context($screen = null)
{
    if (!$screen && is_admin() && function_exists('get_current_screen')) {
        $screen = get_current_screen();
    }

    $request_url = function_exists('fluentor_get_current_request_url') ? fluentor_get_current_request_url() : '';
    $request_language = function_exists('fluentor_get_language_from_path') ? fluentor_get_language_from_path(fluentor_get_request_path()) : '';
    $context = [
        'is_runtime' => false,
        'is_admin' => is_admin(),
        'request_url' => $request_url,
        'request_language' => $request_language,
        'has_localized_request' => $request_language !== '',
        'screen_id' => $screen instanceof WP_Screen ? (string) $screen->id : '',
        'screen_base' => $screen instanceof WP_Screen ? (string) $screen->base : '',
        'matched_by' => '',
        'detected_post_id' => 0,
        'detected_post_type' => '',
        'detected_language' => '',
        'language_assignment' => 'unknown',
        'translation_group' => '',
        'translations' => [],
        'signals' => [],
    ];

    $action = isset($_GET['action']) ? sanitize_key(wp_unslash($_GET['action'])) : '';
    if ($action === 'elementor') {
        $context['is_runtime'] = true;
        $context['signals'][] = 'action=elementor';
    }

    foreach (['elementor-preview', 'preview_id'] as $key) {
        if (!empty($_GET[$key])) {
            $context['is_runtime'] = true;
            $context['signals'][] = $key;
        }
    }

    if (!empty($_GET['elementor_library']) || !empty($_REQUEST['elementor_library'])) {
        $context['signals'][] = 'elementor_library';
        if (!is_admin()) {
            $context['is_runtime'] = true;
        }
    }

    $request_post_type = '';
    if (!empty($_GET['post_type'])) {
        $request_post_type = sanitize_key(wp_unslash($_GET['post_type']));
    } elseif (!empty($_REQUEST['post_type'])) {
        $request_post_type = sanitize_key(wp_unslash($_REQUEST['post_type']));
    }
    if ($request_post_type === 'elementor_library') {
        $context['signals'][] = 'post_type=elementor_library';
        if (!is_admin()) {
            $context['is_runtime'] = true;
        }
    }

    if ($screen instanceof WP_Screen) {
        if ((string) $screen->post_type === 'elementor_library') {
            $context['signals'][] = 'screen_post_type=elementor_library';
        }

        $screen_id = (string) $screen->id;
        if ($screen_id !== '' && strpos($screen_id, 'elementor') !== false && !in_array($screen->base, ['edit', 'post'], true)) {
            $context['is_runtime'] = true;
            $context['signals'][] = 'screen_id_contains_elementor';
        }
    }

    $request_context = function_exists('fluentor_get_elementor_template_request_context')
        ? fluentor_get_elementor_template_request_context([])
        : ['post' => null, 'matched_by' => '', 'raw_value' => ''];
    $detected_post = $request_context['post'] instanceof WP_Post ? $request_context['post'] : null;

    if (!$detected_post && !is_admin() && function_exists('get_queried_object')) {
        $queried_object = get_queried_object();
        if ($queried_object instanceof WP_Post && $queried_object->post_type === 'elementor_library') {
            $detected_post = $queried_object;
            $request_context['matched_by'] = 'queried_object';
            $context['is_runtime'] = true;
            $context['signals'][] = 'queried_object=elementor_library';
        }
    }

    if ($detected_post instanceof WP_Post) {
        $context['detected_post_id'] = (int) $detected_post->ID;
        $context['detected_post_type'] = (string) $detected_post->post_type;
        $context['matched_by'] = (string) $request_context['matched_by'];
        if (!is_admin() && $detected_post->post_type === 'elementor_library') {
            $context['is_runtime'] = true;
        }

        if ($detected_post->post_type === 'elementor_library') {
            $raw_language = get_post_meta($detected_post->ID, FLUENTOR_POST_LANGUAGE_META, true);
            $context['detected_language'] = fluentor_get_post_language($detected_post->ID);
            $context['language_assignment'] = ($raw_language !== '' && fluentor_language_exists($raw_language)) ? 'explicit' : 'default_fallback';
            $context['translation_group'] = (string) get_post_meta($detected_post->ID, FLUENTOR_POST_TRANSLATION_GROUP_META, true);
            $context['translations'] = fluentor_get_post_translations($detected_post->ID);
        }
    }

    return $context;
}


/**
 * Return whether the current request is serving an Elementor editor/runtime context.
 *
 * @param WP_Screen|null $screen Optional admin screen object.
 * @return bool
 */
function fluentor_is_elementor_runtime_request($screen = null)
{
    $context = fluentor_get_elementor_template_runtime_context($screen);
    return !empty($context['is_runtime']);
}


/**
 * Emit a targeted debug log for Elementor template runtime handling.
 *
 * @param string        $event Event label.
 * @param array|null    $context Optional runtime context.
 * @param array         $extra Additional payload fields.
 * @return void
 */
function fluentor_log_elementor_template_runtime_event($event, $context = null, array $extra = [])
{
    if (!function_exists('fluentor_add_debug_log')) {
        return;
    }

    $context = is_array($context) ? $context : fluentor_get_elementor_template_runtime_context();
    $payload = array_merge([
        'event' => (string) $event,
        'is_runtime' => !empty($context['is_runtime']),
        'is_admin' => !empty($context['is_admin']),
        'request_url' => isset($context['request_url']) ? (string) $context['request_url'] : '',
        'request_language' => isset($context['request_language']) ? (string) $context['request_language'] : '',
        'has_localized_request' => !empty($context['has_localized_request']),
        'screen_id' => isset($context['screen_id']) ? (string) $context['screen_id'] : '',
        'screen_base' => isset($context['screen_base']) ? (string) $context['screen_base'] : '',
        'matched_by' => isset($context['matched_by']) ? (string) $context['matched_by'] : '',
        'detected_post_id' => isset($context['detected_post_id']) ? (int) $context['detected_post_id'] : 0,
        'detected_post_type' => isset($context['detected_post_type']) ? (string) $context['detected_post_type'] : '',
        'detected_language' => isset($context['detected_language']) ? (string) $context['detected_language'] : '',
        'language_assignment' => isset($context['language_assignment']) ? (string) $context['language_assignment'] : 'unknown',
        'translation_group' => isset($context['translation_group']) ? (string) $context['translation_group'] : '',
        'translations' => isset($context['translations']) ? $context['translations'] : [],
        'signals' => isset($context['signals']) ? $context['signals'] : [],
    ], $extra);

    fluentor_add_debug_log('Elementor template runtime diagnostics.', 'DEBUG', $payload);
}


/**
 * Return whether multilingual URL decoration should be bypassed for the current template runtime request.
 *
 * @return bool
 */
function fluentor_should_bypass_elementor_template_url_decoration()
{
    $context = fluentor_get_elementor_template_runtime_context();
    return !empty($context['is_runtime'])
        && (isset($context['detected_post_type']) ? $context['detected_post_type'] === 'elementor_library' : false)
        && empty($context['has_localized_request']);
}


/**
 * Return whether one Elementor template preview/editor URL should bypass preview localization.
 *
 * @param WP_Post|null $post Previewed post.
 * @param string       $preview_link Preview URL.
 * @return bool
 */
function fluentor_should_bypass_elementor_template_preview_localization($post = null, $preview_link = '')
{
    if (!$post instanceof WP_Post || $post->post_type !== 'elementor_library') {
        return false;
    }

    return true;
}
// phpcs:enable WordPress.Security.NonceVerification.Recommended
