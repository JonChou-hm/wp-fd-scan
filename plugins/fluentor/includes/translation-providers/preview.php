<?php

/**
 * Post translation preview prepare and apply
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Create a preview payload for one translated post.
 *
 * @param int    $source_post_id Source post ID.
 * @param string $target_language Target language.
 * @return array
 * @throws Exception When translation fails.
 */
function fluentor_prepare_post_translation_preview($source_post_id, $target_language)
{
    $post = get_post($source_post_id);
    if (!$post instanceof WP_Post) {
        throw new Exception(esc_html__('Source post not found.', 'fluentor'));
    }

    $source_language = fluentor_get_post_language($source_post_id);
    $basic = fluentor_translate_basic_post_fields($post, $source_language, $target_language);
    $elementor_data = fluentor_decode_elementor_data(get_post_meta($source_post_id, '_elementor_data', true));
    $elementor_result = ['data' => null, 'diffs' => [], 'translated_count' => 0];
    $custom_fields = fluentor_translate_custom_fields($source_post_id, $source_language, $target_language, [
        'post_id' => $source_post_id,
        'post_type' => $post->post_type,
    ]);

    if (is_array($elementor_data)) {
        $elementor_result = fluentor_translate_elementor_data($elementor_data, $source_language, $target_language, [
            'post_id' => $source_post_id,
            'post_type' => $post->post_type,
        ]);

        // Point Loop Grid / Loop Carousel widgets at the translated loop item
        // template so the translated page renders translated cards.
        if (is_array($elementor_result['data']) && function_exists('fluentor_remap_elementor_loop_template_references')) {
            $elementor_result['data'] = fluentor_remap_elementor_loop_template_references($elementor_result['data'], $target_language);
        }
    }

    $translated_title = isset($basic['fields']['post_title']) ? $basic['fields']['post_title'] : $post->post_title;

    $total_diff_count = count($basic['diffs']) + count($custom_fields['diffs']) + count($elementor_result['diffs']);
    if ($total_diff_count === 0 && function_exists('fluentor_add_debug_log')) {
        // A zero-change preview usually means the source content lives somewhere
        // the extractor does not read (e.g. custom post types stored in a
        // non-meta Pods table), or the content is genuinely untranslatable.
        fluentor_add_debug_log('Translation preview produced no content changes.', 'WARN', [
            'post_id' => (int) $source_post_id,
            'post_type' => (string) $post->post_type,
            'title_chars' => strlen((string) $post->post_title),
            'content_chars' => strlen((string) $post->post_content),
            'excerpt_chars' => strlen((string) $post->post_excerpt),
            'has_elementor_data' => is_array($elementor_data),
            'translated_custom_meta_keys' => array_keys($custom_fields['translated_meta']),
            'elementor_translated_count' => (int) $elementor_result['translated_count'],
        ]);
    }

    return [
        'source_post_id' => (int) $source_post_id,
        'target_post_id' => fluentor_get_translated_post_id($source_post_id, $target_language),
        'source_language' => $source_language,
        'target_language' => $target_language,
        'source_signature' => fluentor_build_source_signature($source_post_id),
        'fields' => $basic['fields'],
        'field_diffs' => $basic['diffs'],
        'acf_fields' => $custom_fields['acf_fields'],
        'translated_meta' => $custom_fields['translated_meta'],
        'custom_field_diffs' => $custom_fields['diffs'],
        'elementor_data' => $elementor_result['data'],
        'elementor_diffs' => $elementor_result['diffs'],
        'translated_slug' => fluentor_build_translated_slug($post, $translated_title),
        'preflight' => fluentor_get_post_translation_preflight_metrics($source_post_id),
        'total_diff_count' => $total_diff_count,
    ];
}


/**
 * Build a duplicate (translate-later) payload for one post.
 *
 * Copies the source post's layout and content into the preview shape used by
 * fluentor_apply_post_translation_preview() without calling any translation
 * provider, so the site owner can translate the sibling by hand at their own
 * pace. No provider key or daily budget is required.
 *
 * @param int    $source_post_id Source post ID.
 * @param string $target_language Target language code.
 * @return array
 * @throws Exception When the source post cannot be found.
 */
function fluentor_prepare_post_duplicate_payload($source_post_id, $target_language)
{
    $post = get_post($source_post_id);
    if (!$post instanceof WP_Post) {
        throw new Exception(esc_html__('Source post not found.', 'fluentor'));
    }

    return [
        'source_post_id' => (int) $source_post_id,
        'target_post_id' => fluentor_get_translated_post_id($source_post_id, $target_language),
        'source_language' => fluentor_get_post_language($source_post_id),
        'target_language' => $target_language,
        'source_signature' => fluentor_build_source_signature($source_post_id),
        'fields' => [
            'post_title' => $post->post_title,
            'post_excerpt' => $post->post_excerpt,
            'post_content' => $post->post_content,
        ],
        'translated_slug' => fluentor_build_translated_slug($post, $post->post_title),
        'elementor_data' => fluentor_decode_elementor_data(get_post_meta($source_post_id, '_elementor_data', true)),
        // Shape parity with fluentor_prepare_post_translation_preview(): the
        // apply step reads these keys for the job diff summary. A duplicate
        // copies the source as-is, so there are no diffs to report.
        'mode' => 'duplicate',
        'field_diffs' => [],
        'custom_field_diffs' => [],
        'elementor_diffs' => [],
        'total_diff_count' => 0,
        'translated_meta' => [],
        'acf_fields' => [],
    ];
}


/**
 * Persist a translated sibling post as draft.
 *
 * @param array $preview Preview payload.
 * @return array
 * @throws Exception When save fails.
 */
function fluentor_apply_post_translation_preview(array $preview)
{
    $source_post = get_post($preview['source_post_id']);
    if (!$source_post instanceof WP_Post) {
        throw new Exception(esc_html__('Source post not found while applying translation.', 'fluentor'));
    }

    $target_post_id = !empty($preview['target_post_id']) ? (int) $preview['target_post_id'] : 0;
    $existing_target = $target_post_id ? get_post($target_post_id) : null;
    $requested_translated_slug = sanitize_title((string) $preview['translated_slug']);
    if (function_exists('fluentor_add_debug_log')) {
        fluentor_add_debug_log('Starting translated post apply transaction.', 'INFO', [
            'source_post_id' => (int) $preview['source_post_id'],
            'target_post_id' => $target_post_id,
            'source_language' => (string) $preview['source_language'],
            'target_language' => (string) $preview['target_language'],
            'requested_slug' => $requested_translated_slug,
            'existing_target' => $existing_target instanceof WP_Post,
        ]);
    }

    $job_id = 0;
    if (!empty($preview['job_id']) && function_exists('fluentor_get_translation_job')) {
        $existing_job = fluentor_get_translation_job((int) $preview['job_id']);
        if (is_array($existing_job)) {
            $job_id = (int) $existing_job['id'];
            if (function_exists('fluentor_update_translation_job')) {
                fluentor_update_translation_job($job_id, [
                    'status' => 'running',
                    'target_post_id' => $target_post_id ?: null,
                    'error_message' => null,
                ]);
            }
        }
    }

    if (!$job_id) {
        $job_id = fluentor_insert_translation_job([
            'source_post_id' => (int) $preview['source_post_id'],
            'target_post_id' => $target_post_id ?: null,
            'source_language' => (string) $preview['source_language'],
            'target_language' => (string) $preview['target_language'],
            'status' => 'running',
            'translation_mode' => 'draft',
            'source_signature' => (string) $preview['source_signature'],
        ]);
    }

    // New translations default to draft. When the source is scheduled for a
    // future publish (post_status "future"), carry that schedule over so the
    // translated post publishes at the same moment. Existing targets keep
    // their own status (a manual publish decision must not be overwritten).
    $is_new_target = !$existing_target instanceof WP_Post;
    $target_status = $is_new_target && $source_post->post_status === 'future' ? 'future' : 'draft';

    $postarr = [
        'post_type' => $source_post->post_type,
        'post_status' => $target_status,
        'post_title' => isset($preview['fields']['post_title']) ? $preview['fields']['post_title'] : $source_post->post_title,
        'post_excerpt' => isset($preview['fields']['post_excerpt']) ? $preview['fields']['post_excerpt'] : $source_post->post_excerpt,
        'post_content' => isset($preview['fields']['post_content']) ? fluentor_remap_metform_shortcode_references($preview['fields']['post_content'], (string) $preview['target_language']) : $source_post->post_content,
        'post_parent' => 0,
        'menu_order' => $source_post->menu_order,
        'comment_status' => $source_post->comment_status,
        'ping_status' => $source_post->ping_status,
        'post_author' => $source_post->post_author,
        'post_password' => $source_post->post_password,
        'post_name' => $requested_translated_slug,
    ];

    if ($target_status === 'future') {
        $postarr['post_date'] = $source_post->post_date;
        $postarr['post_date_gmt'] = $source_post->post_date_gmt;
        $postarr['edit_date'] = true;
    }

    if ($source_post->post_parent) {
        $translated_parent = fluentor_get_translated_post_id($source_post->post_parent, $preview['target_language']);
        $postarr['post_parent'] = $translated_parent ?: 0;
    }

    $insert_slug = fluentor_resolve_translated_post_slug(
        $requested_translated_slug,
        $target_post_id,
        $source_post,
        (int) $postarr['post_parent'],
        (string) $preview['target_language']
    );
    if ($insert_slug !== '') {
        $postarr['post_name'] = $insert_slug;
    }
    if (function_exists('fluentor_add_debug_log')) {
        fluentor_add_debug_log('Prepared translated post payload before save.', 'DEBUG', [
            'source_post_id' => (int) $preview['source_post_id'],
            'target_post_id' => $target_post_id,
            'target_language' => (string) $preview['target_language'],
            'post_type' => $postarr['post_type'],
            'post_status' => $postarr['post_status'],
            'post_parent' => (int) $postarr['post_parent'],
            'requested_slug' => $requested_translated_slug,
            'insert_slug' => (string) $postarr['post_name'],
        ]);
    }

    if ($existing_target instanceof WP_Post) {
        $postarr['ID'] = $existing_target->ID;
        fluentor_store_translation_backup($preview['source_post_id'], $existing_target->ID, $preview['target_language'], [
            'post_title' => $existing_target->post_title,
            'post_excerpt' => $existing_target->post_excerpt,
            'post_content' => $existing_target->post_content,
            'post_name' => $existing_target->post_name,
            'elementor_data' => fluentor_decode_elementor_data(get_post_meta($existing_target->ID, '_elementor_data', true)),
            'meta' => get_post_meta($existing_target->ID, '', false),
        ]);
        fluentor_set_translation_insert_context([
            'source_post_id' => (int) $preview['source_post_id'],
            'target_post_id' => (int) $existing_target->ID,
            'target_language' => (string) $preview['target_language'],
            'intended_slug' => $requested_translated_slug,
        ]);
        try {
            $target_post_id = wp_update_post(wp_slash($postarr), true, false);
        } finally {
            fluentor_clear_translation_insert_context();
        }
    } else {
        fluentor_set_translation_insert_context([
            'source_post_id' => (int) $preview['source_post_id'],
            'target_language' => (string) $preview['target_language'],
            'intended_slug' => $requested_translated_slug,
        ]);
        try {
            $target_post_id = wp_insert_post(wp_slash($postarr), true, false);
        } finally {
            fluentor_clear_translation_insert_context();
        }
    }

    if (is_wp_error($target_post_id) || !$target_post_id) {
        fluentor_update_translation_job($job_id, [
            'status' => 'failed',
            'error_message' => is_wp_error($target_post_id) ? $target_post_id->get_error_message() : __('Unknown insert error.', 'fluentor'),
        ]);
        throw new Exception(is_wp_error($target_post_id) ? $target_post_id->get_error_message() : __('Could not save translated post.', 'fluentor')); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Message is rendered safely via jQuery .text() in the JSON response.
    }

    if (function_exists('fluentor_add_debug_log')) {
        fluentor_add_debug_log('Translated post saved by WordPress.', 'INFO', [
            'source_post_id' => (int) $preview['source_post_id'],
            'target_post_id' => (int) $target_post_id,
            'target_language' => (string) $preview['target_language'],
            'requested_slug' => $requested_translated_slug,
            'insert_slug' => $insert_slug,
            'saved_slug' => get_post_field('post_name', $target_post_id),
            'saved_permalink' => get_permalink($target_post_id),
        ]);
    }

    fluentor_copy_post_meta_to_translation($preview['source_post_id'], $target_post_id);

    if (is_array($preview['elementor_data'])) {
        $encoded = fluentor_encode_elementor_data($preview['elementor_data'], [
            'post_id' => $target_post_id,
            'operation' => 'apply_translation',
        ]);
        if ($encoded !== false) {
            update_post_meta($target_post_id, '_elementor_data', wp_slash($encoded));
        } elseif (function_exists('fluentor_add_debug_log')) {
            fluentor_add_debug_log('Skipping translated Elementor meta update because JSON encoding failed.', 'ERROR', [
                'post_id' => (int) $target_post_id,
                'source_post_id' => (int) $preview['source_post_id'],
                'target_language' => (string) $preview['target_language'],
            ]);
        }

        // Copy Elementor document flags so the translated draft opens directly as an Elementor document.
        $elementor_meta_keys = [
            '_elementor_edit_mode',
            '_elementor_template_type',
            '_elementor_version',
            '_elementor_page_settings',
            '_elementor_controls_usage',
            '_elementor_css',
        ];

        $source_location_meta = get_post_meta($preview['source_post_id'], '_elementor_location', true);
        if ($source_location_meta !== '' && $source_location_meta !== null) {
            $elementor_meta_keys[] = '_elementor_location';
        }

        foreach ($elementor_meta_keys as $meta_key) {
            $meta_value = get_post_meta($preview['source_post_id'], $meta_key, true);
            if ($meta_value === '' || $meta_value === null) {
                delete_post_meta($target_post_id, $meta_key);
                continue;
            }

            update_post_meta($target_post_id, $meta_key, $meta_value);
        }

        if ($source_post->post_type === 'elementor_library') {
            $source_terms = wp_get_object_terms(
                (int) $preview['source_post_id'],
                'elementor_library_type',
                ['fields' => 'slugs']
            );
            if (!is_wp_error($source_terms) && !empty($source_terms)) {
                wp_set_object_terms(
                    $target_post_id,
                    array_values($source_terms),
                    'elementor_library_type'
                );
                if (function_exists('fluentor_add_debug_log')) {
                    fluentor_add_debug_log('Copied elementor_library_type taxonomy to translated template.', 'DEBUG', [
                        'source_post_id' => (int) $preview['source_post_id'],
                        'target_post_id' => (int) $target_post_id,
                        'terms' => $source_terms,
                    ]);
                }
            }
        }

        if ($source_post->post_type === 'elementor_library' && function_exists('fluentor_add_debug_log')) {
            $required_template_markers = [
                '_elementor_data',
                '_elementor_edit_mode',
                '_elementor_template_type',
            ];
            if ($source_location_meta !== '' && $source_location_meta !== null) {
                $required_template_markers[] = '_elementor_location';
            }
            $missing_template_markers = [];

            foreach ($required_template_markers as $meta_key) {
                $meta_value = get_post_meta($target_post_id, $meta_key, true);
                if ($meta_value === '' || $meta_value === null) {
                    $missing_template_markers[] = $meta_key;
                }
            }

            if (!empty($missing_template_markers)) {
                fluentor_add_debug_log('Translated Elementor template is missing required editor markers.', 'ERROR', [
                    'source_post_id' => (int) $preview['source_post_id'],
                    'target_post_id' => (int) $target_post_id,
                    'target_language' => (string) $preview['target_language'],
                    'missing_meta_keys' => $missing_template_markers,
                ]);
            } else {
                fluentor_add_debug_log('Validated translated Elementor template editor markers.', 'DEBUG', [
                    'source_post_id' => (int) $preview['source_post_id'],
                    'target_post_id' => (int) $target_post_id,
                    'target_language' => (string) $preview['target_language'],
                    'validated_meta_keys' => $required_template_markers,
                ]);
            }
        }
    }
    if (!empty($preview['translated_meta']) && is_array($preview['translated_meta'])) {
        fluentor_apply_translated_generic_meta($target_post_id, $preview['translated_meta']);
    }
    if (!empty($preview['acf_fields']) && is_array($preview['acf_fields'])) {
        fluentor_apply_translated_acf_fields($target_post_id, $preview['acf_fields']);
    }

    $thumbnail_id = get_post_thumbnail_id($preview['source_post_id']);
    if ($thumbnail_id) {
        set_post_thumbnail($target_post_id, $thumbnail_id);
    }

    fluentor_set_post_language($target_post_id, $preview['target_language']);
    fluentor_link_post_translations([
        $preview['source_language'] => (int) $preview['source_post_id'],
        $preview['target_language'] => (int) $target_post_id,
    ]);

    // Map the source post's categories/tags to their translated siblings so
    // the translated post carries the equivalent taxonomy terms.
    if (function_exists('fluentor_assign_translated_terms_to_post')) {
        fluentor_assign_translated_terms_to_post((int) $preview['source_post_id'], $target_post_id, (string) $preview['target_language']);
    }

    // WooCommerce: translate product attributes, attribute terms, and remap the
    // product gallery (overwrites the raw underscore-meta copied above).
    if (function_exists('fluentor_translate_woocommerce_product_meta')) {
        fluentor_translate_woocommerce_product_meta((int) $preview['source_post_id'], $target_post_id, (string) $preview['target_language']);
    }

    // Forms: build per-language label snapshots for WPForms/CF7 forms referenced
    // by the translated post so their labels render in the target language.
    if (function_exists('fluentor_translate_forms_in_post')) {
        fluentor_translate_forms_in_post((int) $preview['source_post_id'], (string) $preview['source_language'], (string) $preview['target_language']);
    }

    // Carry the post format (a taxonomy, so it is applied after save) and the
    // sticky flag (a site option) over to the translated sibling.
    $source_format = get_post_format((int) $preview['source_post_id']);
    if ($source_format !== false && $source_format !== '') {
        set_post_format($target_post_id, $source_format);
    } elseif (post_type_supports($source_post->post_type, 'post-formats')) {
        // Source has no format (standard) — clear any inherited format on the target.
        set_post_format($target_post_id, 'standard');
    }

    if (is_sticky((int) $preview['source_post_id'])) {
        stick_post($target_post_id);
    } else {
        unstick_post($target_post_id);
    }

    if ($source_post->post_type === 'elementor_library' && function_exists('fluentor_add_debug_log')) {
        fluentor_add_debug_log('Validated translated Elementor template metadata and translation linkage.', 'DEBUG', [
            'source_post_id' => (int) $preview['source_post_id'],
            'target_post_id' => (int) $target_post_id,
            'source_post_status' => (string) get_post_status((int) $preview['source_post_id']),
            'target_post_status' => (string) get_post_status($target_post_id),
            'source_language' => fluentor_get_post_language((int) $preview['source_post_id']),
            'target_language' => fluentor_get_post_language($target_post_id),
            'translation_group' => (string) get_post_meta($target_post_id, FLUENTOR_POST_TRANSLATION_GROUP_META, true),
            'has_elementor_conditions_meta_after_save' => metadata_exists('post', $target_post_id, '_elementor_conditions'),
        ]);
    }

    if ($source_post->post_type === 'elementor_library' && function_exists('fluentor_validate_translated_elementor_theme_document')) {
        fluentor_validate_translated_elementor_theme_document(
            (int) $preview['source_post_id'],
            (int) $target_post_id,
            'translated_template_saved'
        );
    }

    if ($source_post->post_type === 'elementor_library' && function_exists('fluentor_clear_elementor_theme_builder_conditions_cache')) {
        fluentor_clear_elementor_theme_builder_conditions_cache('translated_template_saved', (int) $target_post_id);
    }

    $final_stored_slug = fluentor_force_translated_post_slug(
        $target_post_id,
        $requested_translated_slug,
        $source_post,
        (int) $postarr['post_parent'],
        (string) $preview['target_language']
    );
    fluentor_verify_translated_post_slug(
        $target_post_id,
        $requested_translated_slug,
        (string) $preview['target_language'],
        (int) $preview['source_post_id']
    );
    if (function_exists('fluentor_add_debug_log')) {
        fluentor_add_debug_log('Translated post slug finalized inside transaction.', 'INFO', [
            'source_post_id' => (int) $preview['source_post_id'],
            'target_post_id' => (int) $target_post_id,
            'target_language' => (string) $preview['target_language'],
            'requested_slug' => $requested_translated_slug,
            'insert_slug' => $insert_slug,
            'final_stored_slug' => $final_stored_slug !== '' ? $final_stored_slug : (string) get_post_field('post_name', $target_post_id),
            'final_public_permalink' => function_exists('fluentor_get_public_post_url') ? fluentor_get_public_post_url($target_post_id, (string) $preview['target_language']) : '',
        ]);
        fluentor_add_debug_log('Translated post apply transaction completed.', 'INFO', [
            'source_post_id' => (int) $preview['source_post_id'],
            'target_post_id' => (int) $target_post_id,
            'target_language' => (string) $preview['target_language'],
            'requested_slug' => $requested_translated_slug,
            'insert_slug' => $insert_slug,
            'stored_slug' => get_post_field('post_name', $target_post_id),
            'language_meta' => get_post_meta($target_post_id, FLUENTOR_POST_LANGUAGE_META, true),
            'public_permalink' => function_exists('fluentor_get_public_post_url') ? fluentor_get_public_post_url($target_post_id, (string) $preview['target_language']) : '',
            'wp_permalink' => get_permalink($target_post_id),
        ]);
    }

    update_post_meta($target_post_id, FLUENTOR_SOURCE_SIGNATURE_META, $preview['source_signature']);
    update_post_meta($target_post_id, FLUENTOR_TRANSLATION_SOURCE_POST_META, (int) $preview['source_post_id']);
    update_post_meta($target_post_id, FLUENTOR_TRANSLATION_SOURCE_LANG_META, $preview['source_language']);
    update_post_meta($target_post_id, FLUENTOR_TRANSLATION_OUTDATED_META, 0);
    fluentor_clear_elementor_cache_for_post($target_post_id);

    // Read the payload defensively: the duplicate (translate-later) payload
    // reports no diffs, and count(null) is a fatal TypeError on PHP 8.
    $field_diffs = isset($preview['field_diffs']) && is_array($preview['field_diffs']) ? $preview['field_diffs'] : [];
    $custom_field_diffs = isset($preview['custom_field_diffs']) && is_array($preview['custom_field_diffs']) ? $preview['custom_field_diffs'] : [];
    $elementor_diffs = isset($preview['elementor_diffs']) && is_array($preview['elementor_diffs']) ? $preview['elementor_diffs'] : [];
    $total_diff_count = isset($preview['total_diff_count'])
        ? (int) $preview['total_diff_count']
        : count($field_diffs) + count($custom_field_diffs) + count($elementor_diffs);

    fluentor_update_translation_job($job_id, [
        'target_post_id' => (int) $target_post_id,
        'status' => 'completed',
        'diff_summary' => wp_json_encode([
            'mode' => isset($preview['mode']) ? (string) $preview['mode'] : 'translate',
            'field_diffs' => $field_diffs,
            'custom_field_diff_count' => count($custom_field_diffs),
            'elementor_diff_count' => count($elementor_diffs),
            'total_diff_count' => $total_diff_count,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ]);

    return [
        'job_id' => $job_id,
        'target_post_id' => (int) $target_post_id,
    ];
}
