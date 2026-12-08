<?php

/**
 * Translation insert context and slug verification
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Set the current translated-post insert context.
 *
 * @param array $context Context.
 * @return void
 */
function fluentor_set_translation_insert_context(array $context)
{
    $context['source_post_id'] = isset($context['source_post_id']) ? (int) $context['source_post_id'] : 0;
    $context['target_post_id'] = isset($context['target_post_id']) ? (int) $context['target_post_id'] : 0;
    $context['target_language'] = isset($context['target_language']) ? sanitize_key((string) $context['target_language']) : '';
    $context['intended_slug'] = isset($context['intended_slug']) ? sanitize_title((string) $context['intended_slug']) : '';

    $GLOBALS['fluentor_translation_insert_context'] = $context;
    if (function_exists('fluentor_add_debug_log')) {
        fluentor_add_debug_log('Translation insert context set.', 'DEBUG', $context);
    }
}


/**
 * Return the current translated-post insert context.
 *
 * @return array
 */
function fluentor_get_translation_insert_context()
{
    $context = isset($GLOBALS['fluentor_translation_insert_context']) && is_array($GLOBALS['fluentor_translation_insert_context'])
        ? $GLOBALS['fluentor_translation_insert_context']
        : [];

    return $context;
}


/**
 * Return the current slug-sharing context.
 *
 * @return array
 */
function fluentor_get_slug_sharing_context()
{
    return fluentor_get_translation_insert_context();
}


/**
 * Clear the current translated-post insert context.
 *
 * @return void
 */
function fluentor_clear_translation_insert_context()
{
    if (function_exists('fluentor_add_debug_log')) {
        fluentor_add_debug_log('Translation insert context cleared.', 'DEBUG', fluentor_get_translation_insert_context());
    }
    $GLOBALS['fluentor_translation_insert_context'] = [];
}


/**
 * Clear the current slug-sharing context.
 *
 * @return void
 */
function fluentor_clear_slug_sharing_context()
{
    fluentor_clear_translation_insert_context();
}


/**
 * Verify and normalize a translated sibling slug after save.
 *
 * @param int    $target_post_id Target post ID.
 * @param string $desired_slug Desired slug.
 * @param string $target_language Target language.
 * @param int    $source_post_id Source post ID.
 * @return void
 */
function fluentor_verify_translated_post_slug($target_post_id, $desired_slug, $target_language, $source_post_id)
{
    global $wpdb;

    $target_post_id = (int) $target_post_id;
    $source_post_id = (int) $source_post_id;
    $desired_slug = sanitize_title((string) $desired_slug);
    $target_language = sanitize_key((string) $target_language);

    $target_post = get_post($target_post_id);
    if (!$target_post instanceof WP_Post || $desired_slug === '') {
        return;
    }

    $saved_slug = (string) $target_post->post_name;
    $final_permalink = function_exists('fluentor_get_public_post_url') ? fluentor_get_public_post_url($target_post_id, $target_language) : '';

    if (function_exists('fluentor_add_debug_log')) {
        fluentor_add_debug_log(
            'Translated post slug verification.',
            'DEBUG',
            [
                'source_post_id' => $source_post_id,
                'target_post_id' => $target_post_id,
                'target_language' => $target_language,
                'desired_slug' => $desired_slug,
                'saved_slug' => $saved_slug,
                'final_permalink' => $final_permalink,
            ]
        );
    }

    if ($saved_slug === $desired_slug) {
        return;
    }

    if (!function_exists('fluentor_can_use_shared_post_slug') || !fluentor_can_use_shared_post_slug($desired_slug, $target_post_id, $target_post->post_type, (int) $target_post->post_parent, $target_language)) {
        if (function_exists('fluentor_add_debug_log')) {
            fluentor_add_debug_log(
                'Translated post slug could not be normalized to the requested shared slug.',
                'WARN',
                [
                    'source_post_id' => $source_post_id,
                    'target_post_id' => $target_post_id,
                    'target_language' => $target_language,
                    'desired_slug' => $desired_slug,
                    'saved_slug' => $saved_slug,
                    'reason' => 'shared_slug_not_allowed',
                ]
            );
        }
        return;
    }

    // Deliberately bypasses wp_update_post() to avoid firing save_post hooks during
    // slug sync (which would recurse into translation logic); cache is cleaned manually.
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
    $updated = $wpdb->update(
        $wpdb->posts,
        ['post_name' => $desired_slug],
        ['ID' => $target_post_id],
        ['%s'],
        ['%d']
    );
    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery

    if ($updated !== false) {
        clean_post_cache($target_post_id);
        if (function_exists('fluentor_add_debug_log')) {
            fluentor_add_debug_log(
                'Translated post slug normalized after save.',
                'INFO',
                [
                    'source_post_id' => $source_post_id,
                    'target_post_id' => $target_post_id,
                    'target_language' => $target_language,
                    'desired_slug' => $desired_slug,
                    'saved_slug' => $saved_slug,
                    'final_slug' => get_post_field('post_name', $target_post_id),
                    'final_permalink' => function_exists('fluentor_get_public_post_url') ? fluentor_get_public_post_url($target_post_id, $target_language) : '',
                ]
            );
        }
    }
}


/**
 * Resolve the stored slug a translated sibling should use.
 *
 * @param string  $desired_slug Desired stored slug.
 * @param int     $target_post_id Target post ID when updating.
 * @param WP_Post $source_post Source post object.
 * @param int     $post_parent Translated parent ID.
 * @param string  $target_language Target language.
 * @return string
 */
function fluentor_resolve_translated_post_slug($desired_slug, $target_post_id, WP_Post $source_post, $post_parent, $target_language)
{
    $desired_slug = sanitize_title((string) $desired_slug);
    $target_post_id = (int) $target_post_id;
    $post_parent = (int) $post_parent;
    $target_language = sanitize_key((string) $target_language);

    if ($desired_slug === '') {
        return $desired_slug;
    }

    $can_share_slug = (
        function_exists('fluentor_can_use_shared_post_slug')
        && fluentor_can_use_shared_post_slug($desired_slug, $target_post_id, $source_post->post_type, $post_parent, $target_language)
    );
    if ($can_share_slug) {
        if (function_exists('fluentor_add_debug_log')) {
            fluentor_add_debug_log('Resolved translated slug using shared slug.', 'DEBUG', [
                'target_post_id' => $target_post_id,
                'source_post_id' => $source_post->ID,
                'post_type' => $source_post->post_type,
                'post_parent' => $post_parent,
                'target_language' => $target_language,
                'desired_slug' => $desired_slug,
                'resolved_slug' => $desired_slug,
                'share_slug_allowed' => true,
            ]);
        }
        return $desired_slug;
    }

    $resolved_slug = wp_unique_post_slug($desired_slug, $target_post_id, 'draft', $source_post->post_type, $post_parent);
    if (function_exists('fluentor_add_debug_log')) {
        fluentor_add_debug_log('Resolved translated slug using WordPress unique slug fallback.', 'WARN', [
            'target_post_id' => $target_post_id,
            'source_post_id' => $source_post->ID,
            'post_type' => $source_post->post_type,
            'post_parent' => $post_parent,
            'target_language' => $target_language,
            'desired_slug' => $desired_slug,
            'resolved_slug' => $resolved_slug,
            'share_slug_allowed' => false,
        ]);
    }

    return $resolved_slug;
}


/**
 * Force the stored slug for a translated sibling within the current transaction.
 *
 * @param int     $target_post_id Target post ID.
 * @param string  $desired_slug Desired stored slug.
 * @param WP_Post $source_post Source post object.
 * @param int     $post_parent Translated parent ID.
 * @param string  $target_language Target language.
 * @return string Final stored slug.
 */
function fluentor_force_translated_post_slug($target_post_id, $desired_slug, WP_Post $source_post, $post_parent, $target_language)
{
    global $wpdb;

    $target_post_id = (int) $target_post_id;
    if (!$target_post_id) {
        return '';
    }

    // When slug-sharing is allowed, bypass wp_unique_post_slug() entirely and use the
    // desired slug directly. Language meta is set on the target post before this function
    // is called, so fluentor_can_use_shared_post_slug() has the full context it needs.
    $final_slug = '';
    if (
        function_exists('fluentor_can_share_slugs_across_languages')
        && fluentor_can_share_slugs_across_languages()
        && function_exists('fluentor_can_use_shared_post_slug')
        && fluentor_can_use_shared_post_slug($desired_slug, $target_post_id, $source_post->post_type, $post_parent, $target_language)
    ) {
        $final_slug = sanitize_title((string) $desired_slug);
    }

    if ($final_slug === '') {
        $final_slug = fluentor_resolve_translated_post_slug($desired_slug, $target_post_id, $source_post, $post_parent, $target_language);
    }

    if ($final_slug === '') {
        return '';
    }

    if (function_exists('fluentor_add_debug_log')) {
        fluentor_add_debug_log('Force-applying translated stored slug.', 'INFO', [
            'target_post_id' => $target_post_id,
            'source_post_id' => $source_post->ID,
            'post_type' => $source_post->post_type,
            'post_parent' => $post_parent,
            'target_language' => $target_language,
            'desired_slug' => $desired_slug,
            'final_slug' => $final_slug,
        ]);
    }

    // Deliberately bypasses wp_update_post() to avoid firing save_post hooks during
    // slug sync; cache is cleaned manually.
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
    $wpdb->update(
        $wpdb->posts,
        ['post_name' => $final_slug],
        ['ID' => $target_post_id],
        ['%s'],
        ['%d']
    );
    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery
    clean_post_cache($target_post_id);

    return (string) get_post_field('post_name', $target_post_id);
}
