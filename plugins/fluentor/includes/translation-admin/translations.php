<?php

/**
 * Translation status, links, triggers, and counterpart matching
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Whether a translation target can be opened through its public URL.
 *
 * Drafts, pending and scheduled translations have no working public permalink:
 * their localized URL cannot resolve, and the plain ?p=NNN form only renders
 * when it carries a preview flag. Those targets are reached through the preview
 * link instead.
 *
 * @param WP_Post $post Translation target.
 * @return bool
 */
function fluentor_translation_target_is_publicly_viewable($post)
{
    if (!$post instanceof WP_Post) {
        return false;
    }

    // Attachments keep the raw 'inherit' status while being live objects.
    if ($post->post_type === 'attachment') {
        return true;
    }

    return in_array((string) $post->post_status, ['publish', 'private'], true);
}

/**
 * Build translation status data for one post.
 *
 * @param int $post_id Post ID.
 * @return array
 */
function fluentor_get_post_translation_status_map($post_id)
{
    $post = get_post($post_id);
    if (!$post instanceof WP_Post) {
        return [];
    }

    $source_language = fluentor_get_post_language($post_id);
    // Admin status map must include scheduled/pending/private translations —
    // they are valid links even before they go live, so the sidebar should not
    // report them as "Missing".
    $translations = fluentor_get_post_translations($post_id, true);
    $status_map = [];

    foreach (fluentor_get_languages() as $language) {
        $language_code = $language['code'];
        if ($language_code === $source_language) {
            continue;
        }

        $translated_post_id = isset($translations[$language_code]) ? (int) $translations[$language_code] : 0;
        $translated_post = $translated_post_id ? get_post($translated_post_id) : null;
        $preview_link = $translated_post instanceof WP_Post ? get_preview_post_link($translated_post->ID) : '';
        $elementor_edit_link = ($translated_post instanceof WP_Post && $translated_post->post_type === 'elementor_library')
            ? fluentor_get_elementor_editor_post_link($translated_post->ID)
            : '';
        // Attachments live in the raw 'inherit' status but are always "live" —
        // report them as Translated so chips, badges, and the modal read
        // naturally instead of showing the internal 'inherit' status.
        $translated_status = $translated_post instanceof WP_Post ? $translated_post->post_status : 'missing';
        if ($translated_post instanceof WP_Post && $translated_post->post_type === 'attachment' && $translated_status === 'inherit') {
            $translated_status = 'publish';
        }
        $status_map[$language_code] = [
            'language' => $language,
            'flag_emoji' => !empty($language['flag']) ? fluentor_get_flag_emoji($language['flag']) : '',
            'post_id' => $translated_post_id,
            'post_title' => $translated_post instanceof WP_Post ? html_entity_decode(wp_strip_all_tags(get_the_title($translated_post)), ENT_QUOTES, get_bloginfo('charset')) : '',
            'status' => $translated_status,
            'status_label' => $translated_post instanceof WP_Post
                ? ($translated_post->post_type === 'attachment' ? __('Translated', 'fluentor') : fluentor_get_post_status_label($translated_post->post_status))
                : __('Missing', 'fluentor'),
            'edit_link' => $translated_post instanceof WP_Post ? get_edit_post_link($translated_post->ID, 'raw') : '',
            // Unpublished targets have no public URL yet, so the view link stays
            // empty and every consumer falls back to the preview link (the AI
            // Translation page rows, the sidebar list and the modal chips).
            'view_link' => ($translated_post instanceof WP_Post && fluentor_translation_target_is_publicly_viewable($translated_post)) ? fluentor_get_public_post_url($translated_post->ID, $language_code) : '',
            'preview_link' => $preview_link ? $preview_link : '',
            'elementor_edit_link' => $elementor_edit_link,
            'outdated' => $translated_post instanceof WP_Post ? fluentor_is_translation_outdated($translated_post->ID) : false,
        ];
    }

    return $status_map;
}


/**
 * Render one translation status link list item.
 *
 * @param array $status Translation status payload.
 * @return void
 */
function fluentor_render_post_translation_status_links(array $status)
{
    $links = [];

    if (!empty($status['edit_link'])) {
        $links[] = '<a href="' . esc_url($status['edit_link']) . '">' . esc_html__('Edit translation', 'fluentor') . '</a>';
    }

    if (!empty($status['elementor_edit_link'])) {
        $links[] = '<a href="' . esc_url($status['elementor_edit_link']) . '">' . esc_html__('Edit with Elementor', 'fluentor') . '</a>';
    }

    if (!empty($status['preview_link'])) {
        $links[] = '<a href="' . esc_url($status['preview_link']) . '" target="_blank" rel="noopener noreferrer">' . esc_html__('Preview', 'fluentor') . '</a>';
    }

    if (!empty($status['view_link'])) {
        $links[] = '<a href="' . esc_url($status['view_link']) . '" target="_blank" rel="noopener noreferrer">' . esc_html__('View', 'fluentor') . '</a>';
    }

    if (empty($links)) {
        return;
    }

    echo '<p class="fluentor-post-translation-links">' . wp_kses_post(implode(' <span> · </span> ', $links)) . '</p>';
}


/**
 * Return an inline SVG icon for compact admin actions.
 *
 * Keeps the sidebar and AI Translation table icon buttons lightweight and
 * consistent (Polylang-style). Icons are stroke-based, 16×16, and inherit the
 * current color so they match any button/link styling.
 *
 * @param string $name Icon key.
 * @return string
 */
function fluentor_get_svg_icon($name)
{
    $icons = [
        'plus' => '<path d="M8 3.5v9M3.5 8h9"/>',
        'duplicate' => '<rect x="5.5" y="5.5" width="8" height="8" rx="1.8"/><path d="M10.5 4.5V4a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v4.5a2 2 0 0 0 2 2h.5"/>',
        'edit' => '<path d="M11.3 2.7l2 2L6 12l-2.6.6L4 10l7.3-7.3z"/><path d="M9.8 4.2l2 2"/>',
        'view' => '<path d="M1.8 8S4.2 4.2 8 4.2 14.2 8 14.2 8 11.8 11.8 8 11.8 1.8 8 1.8 8z"/><circle cx="8" cy="8" r="1.7"/>',
        'unlink' => '<path d="M3 3.6h10M6.4 3.6V2.8A1.3 1.3 0 0 1 7.7 1.5h.6a1.3 1.3 0 0 1 1.3 1.3v.8M4.6 3.6l.6 8.7a1.6 1.6 0 0 0 1.6 1.4h2.4a1.6 1.6 0 0 0 1.6-1.4l.6-8.7M6.6 6.6v4.2M9.4 6.6v4.2"/>',
        'link' => '<path d="M6.8 9.2a2.6 2.6 0 0 1-3.7 0L2.1 8.2a2.6 2.6 0 0 1 3.7-3.7l.8.8"/><path d="M9.2 6.8a2.6 2.6 0 0 1 3.7 0l1 1a2.6 2.6 0 0 1-3.7 3.7l-.8-.8"/>',
    ];

    if (!isset($icons[$name])) {
        return '';
    }

    return '<svg class="fluentor-icon" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $icons[$name] . '</svg>';
}


/**
 * Allowed HTML for the internal SVG icon set.
 *
 * The icons are a fixed internal whitelist (no user input), so a targeted
 * allowlist lets the icon markup pass through wp_kses() at the call sites.
 *
 * @return array
 */
function fluentor_get_svg_icon_allowed_html()
{
    return [
        'svg' => [
            'class' => true,
            'viewBox' => true,
            'fill' => true,
            'stroke' => true,
            'stroke-width' => true,
            'stroke-linecap' => true,
            'stroke-linejoin' => true,
            'aria-hidden' => true,
            'focusable' => true,
        ],
        'path' => ['d' => true],
        'rect' => ['x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true],
        'circle' => ['cx' => true, 'cy' => true, 'r' => true],
        'g' => [],
    ];
}


/**
 * Render a translation status cell for one post + target language.
 *
 * Used by the AI Translation page results table (and its AJAX column refresh)
 * to show a single target language per cell instead of a list of every
 * existing translation.
 *
 * @param int    $post_id Source post ID.
 * @param string $target_language Target language code.
 * @return string
 */
function fluentor_render_translation_target_cell($post_id, $target_language)
{
    $post_id = (int) $post_id;
    $target_language = sanitize_key((string) $target_language);

    if (!$post_id || $target_language === '' || !fluentor_language_exists($target_language)) {
        return '<span class="fluentor-translation-cell-empty">' . esc_html__('—', 'fluentor') . '</span>';
    }

    $status_map = fluentor_get_post_translation_status_map($post_id);
    $status = isset($status_map[$target_language]) ? $status_map[$target_language] : null;

    if (!$status || $status['status'] === 'missing') {
        return '<span class="fluentor-translation-cell-empty">' . esc_html__('—', 'fluentor') . '</span>';
    }

    $output = '<span class="fluentor-post-status fluentor-post-status-' . esc_attr(sanitize_html_class($status['status'])) . '">' . esc_html($status['status_label']) . '</span>';

    $actions = [];
    if (!empty($status['edit_link'])) {
        $actions[] = '<a class="fluentor-translation-icon-link" href="' . esc_url($status['edit_link']) . '" title="' . esc_attr__('Edit translation', 'fluentor') . '" aria-label="' . esc_attr__('Edit translation', 'fluentor') . '">' . fluentor_get_svg_icon('edit') . '</a>';
    }
    $view_url = '';
    if ($status['status'] === 'publish' && !empty($status['view_link'])) {
        $view_url = $status['view_link'];
    } elseif (!empty($status['preview_link'])) {
        $view_url = $status['preview_link'];
    }
    if ($view_url !== '') {
        $actions[] = '<a class="fluentor-translation-icon-link" href="' . esc_url($view_url) . '" target="_blank" rel="noopener noreferrer" title="' . esc_attr__('View translation', 'fluentor') . '" aria-label="' . esc_attr__('View translation', 'fluentor') . '">' . fluentor_get_svg_icon('view') . '</a>';
    }

    if (!empty($actions)) {
        $output .= ' <span class="fluentor-translation-cell-actions">' . implode(' ', $actions) . '</span>';
    }

    return $output;
}


/**
 * Render a compact overview cell listing every existing translation as flags.
 *
 * Used by the AI Translation results table when the "All translations" view is
 * active, keeping the table readable even with many target languages.
 *
 * @param int $post_id Source post ID.
 * @return string
 */
function fluentor_render_translation_summary_cell($post_id)
{
    $post_id = (int) $post_id;
    if ($post_id <= 0) {
        return '<span class="fluentor-translation-cell-empty">' . esc_html__('—', 'fluentor') . '</span>';
    }

    $status_map = fluentor_get_post_translation_status_map($post_id);
    $flags = [];
    foreach ($status_map as $status) {
        if ($status['status'] === 'missing') {
            continue;
        }
        $flag = !empty($status['flag_emoji']) ? $status['flag_emoji'] : strtoupper($status['language']['code']);
        $flags[] = '<span class="fluentor-translation-summary-flag" title="' . esc_attr($status['language']['name']) . '">' . esc_html($flag) . '</span>';
    }

    if (empty($flags)) {
        return '<span class="fluentor-translation-cell-empty">' . esc_html__('—', 'fluentor') . '</span>';
    }

    return '<span class="fluentor-translation-summary-flags">' . implode('', $flags) . '</span>';
}


/**
 * Return a translated post status label.
 *
 * @param string $post_status Post status.
 * @return string
 */
function fluentor_get_post_status_label($post_status)
{
    $post_status = sanitize_key((string) $post_status);
    $object = $post_status ? get_post_status_object($post_status) : null;

    if ($object && !empty($object->label)) {
        return (string) $object->label;
    }

    return ucfirst(str_replace(['-', '_'], ' ', $post_status));
}


/**
 * Build the client-side translation trigger payload for one post.
 *
 * @param WP_Post $post Post object.
 * @return array
 */
function fluentor_get_single_translation_trigger_data(WP_Post $post)
{
    $source_language = fluentor_get_post_language($post->ID);
    $source_language_meta = fluentor_get_explicit_post_language_code($post->ID);
    $language = fluentor_get_language($source_language);
    $translations = fluentor_get_post_translation_status_map($post->ID);

    return [
        'postId' => (int) $post->ID,
        'postType' => (string) $post->post_type,
        'postTitle' => html_entity_decode(wp_strip_all_tags(get_the_title($post)), ENT_QUOTES, get_bloginfo('charset')),
        'sourceLanguage' => $source_language,
        'sourceLanguageLabel' => $language ? $language['name'] . ' (' . $language['code'] . ')' : strtoupper($source_language),
        'sourceLanguageFlag' => ($language && !empty($language['flag'])) ? fluentor_get_flag_emoji($language['flag']) : '',
        'hasExplicitLanguage' => $source_language_meta !== '',
        'translations' => $translations,
    ];
}


/**
 * Search for existing posts that can be linked as a translation counterpart.
 *
 * @param int    $source_post_id Source post ID.
 * @param string $target_language Target language code.
 * @param string $search Search term.
 * @param int    $limit Result limit.
 * @return array
 */
function fluentor_get_translation_counterpart_candidates($source_post_id, $target_language, $search = '', $limit = 20)
{
    $source_post_id = (int) $source_post_id;
    $target_language = sanitize_key((string) $target_language);
    $search = sanitize_text_field((string) $search);
    $limit = max(1, min(50, (int) $limit));
    $source_post = get_post($source_post_id);

    if (!$source_post instanceof WP_Post || !fluentor_language_exists($target_language)) {
        return [];
    }

    $source_language = fluentor_get_explicit_post_language_code($source_post_id);
    if ($source_language === '' || $source_language === $target_language) {
        return [];
    }

    $target_language_data = fluentor_get_language($target_language);
    $target_flag_emoji = (!empty($target_language_data['flag']) && function_exists('fluentor_get_flag_emoji')) ? fluentor_get_flag_emoji($target_language_data['flag']) : '';

    $current_translations = fluentor_get_post_translations($source_post_id, true);
    $current_target_id = isset($current_translations[$target_language]) ? (int) $current_translations[$target_language] : 0;

    $query = new WP_Query([
        'post_type' => $source_post->post_type,
        'post_status' => ['publish', 'draft', 'private', 'pending', 'future'],
        'posts_per_page' => $limit,
        'post__not_in' => array_values(array_filter([$source_post_id, $current_target_id])), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- Bounded exclusion limited to the source post and current target only.
        'orderby' => 'modified',
        'order' => 'DESC',
        'fields' => 'ids',
        's' => $search,
        'no_found_rows' => true,
        'suppress_filters' => true, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- Required to bypass language filters when searching candidate posts across languages.
    ]);

    $items = [];
    foreach ((array) $query->posts as $candidate_id) {
        $candidate_id = (int) $candidate_id;
        $candidate = get_post($candidate_id);
        if (!$candidate instanceof WP_Post) {
            continue;
        }

        if (fluentor_get_explicit_post_language_code($candidate_id) !== $target_language) {
            continue;
        }

        $candidate_translations = fluentor_get_post_translations($candidate_id, true);
        $conflicting_source_id = isset($candidate_translations[$source_language]) ? (int) $candidate_translations[$source_language] : 0;
        $has_conflict = $conflicting_source_id > 0 && $conflicting_source_id !== $source_post_id;
        $title = html_entity_decode(wp_strip_all_tags(get_the_title($candidate)), ENT_QUOTES, get_bloginfo('charset'));
        if ($title === '') {
            $title = __('(no title)', 'fluentor');
        }

        $items[] = [
            'post_id' => $candidate_id,
            'title' => $title,
            'status' => (string) $candidate->post_status,
            'status_label' => fluentor_get_post_status_label($candidate->post_status),
            'edit_link' => get_edit_post_link($candidate_id, 'raw'),
            'language' => $target_language,
            'flag_emoji' => $target_flag_emoji,
            'has_conflicting_source_link' => $has_conflict,
            'conflict_message' => $has_conflict ? __('Already linked to another source post in this language set.', 'fluentor') : '',
        ];
    }

    return $items;
}


/**
 * Link an existing post as a translation counterpart.
 *
 * @param int    $source_post_id Source post ID.
 * @param int    $target_post_id Target post ID.
 * @param string $target_language Target language code.
 * @return array|WP_Error
 */
function fluentor_link_existing_translation_counterpart($source_post_id, $target_post_id, $target_language)
{
    $source_post_id = (int) $source_post_id;
    $target_post_id = (int) $target_post_id;
    $target_language = sanitize_key((string) $target_language);

    $source_post = get_post($source_post_id);
    $target_post = get_post($target_post_id);
    if (!$source_post instanceof WP_Post || !$target_post instanceof WP_Post) {
        return new WP_Error('fluentor_invalid_counterpart_posts', __('One of the selected posts no longer exists.', 'fluentor'));
    }

    if ($source_post->post_type !== $target_post->post_type) {
        return new WP_Error('fluentor_counterpart_type_mismatch', __('Only posts of the same content type can be linked together.', 'fluentor'));
    }

    $source_language = fluentor_get_explicit_post_language_code($source_post_id);
    if ($source_language === '') {
        return new WP_Error('fluentor_counterpart_missing_source_language', __('Assign a source language to the current post before linking a counterpart.', 'fluentor'));
    }

    // Resolve the stored source code to its canonical form so merged keys and
    // stored language values stay consistent (legacy meta may hold lowercase).
    $source_language = fluentor_resolve_language_code($source_language);

    if (!fluentor_language_exists($target_language) || $target_language === $source_language) {
        return new WP_Error('fluentor_counterpart_invalid_target_language', __('Select a valid target language before linking a counterpart.', 'fluentor'));
    }

    $target_explicit_language = fluentor_get_explicit_post_language_code($target_post_id);
    if ($target_explicit_language !== '' && $target_explicit_language !== $target_language) {
        return new WP_Error('fluentor_counterpart_language_mismatch', __('The selected post already belongs to a different language.', 'fluentor'));
    }

    $source_translations = fluentor_get_post_translations($source_post_id, true);
    $target_translations = fluentor_get_post_translations($target_post_id, true);
    $existing_target_id = isset($source_translations[$target_language]) ? (int) $source_translations[$target_language] : 0;
    if ($existing_target_id > 0 && $existing_target_id !== $target_post_id) {
        // Re-point the relationship: unlink the current counterpart first so the
        // merged group does not retain the outgoing post (it would otherwise keep
        // matching the old group UUID and resurface as a duplicate sibling).
        $unlinked = fluentor_unlink_translation_counterpart($source_post_id, $target_language);
        if (is_wp_error($unlinked)) {
            return $unlinked;
        }

        $source_translations = fluentor_get_post_translations($source_post_id, true);
    }

    $existing_source_id = isset($target_translations[$source_language]) ? (int) $target_translations[$source_language] : 0;
    if ($existing_source_id > 0 && $existing_source_id !== $source_post_id) {
        return new WP_Error('fluentor_counterpart_source_exists', __('The selected post is already linked to another source post.', 'fluentor'));
    }

    $merged = [];
    foreach ([$source_translations, $target_translations] as $translation_set) {
        foreach ($translation_set as $language_code => $post_id) {
            $post_id = (int) $post_id;
            if ($post_id <= 0) {
                continue;
            }

            // Resolve to the canonical stored code so case variants (en-ca vs
            // en-CA) collapse into a single entry instead of duplicate keys.
            $language_code = fluentor_resolve_language_code((string) $language_code);
            if ($language_code === '') {
                continue;
            }

            if (isset($merged[$language_code]) && $merged[$language_code] !== $post_id) {
                if (
                    !($language_code === $source_language && in_array($merged[$language_code], [$source_post_id, $target_post_id], true) && in_array($post_id, [$source_post_id, $target_post_id], true))
                    && !($language_code === $target_language && in_array($merged[$language_code], [$source_post_id, $target_post_id], true) && in_array($post_id, [$source_post_id, $target_post_id], true))
                ) {
                    return new WP_Error('fluentor_counterpart_conflict', __('The selected post belongs to a conflicting translation set. Unlink it first before reassigning it here.', 'fluentor'));
                }
            }

            $merged[$language_code] = $post_id;
        }
    }

    $merged[$source_language] = $source_post_id;
    $merged[$target_language] = $target_post_id;

    if (fluentor_get_explicit_post_language_code($source_post_id) !== $source_language && !fluentor_set_post_language($source_post_id, $source_language)) {
        return new WP_Error('fluentor_counterpart_source_language_write_failed', __('Fluentor could not persist the source language assignment.', 'fluentor'));
    }

    if ($target_explicit_language !== $target_language && !fluentor_set_post_language($target_post_id, $target_language)) {
        return new WP_Error('fluentor_counterpart_target_language_write_failed', __('Fluentor could not assign the requested language to the selected counterpart.', 'fluentor'));
    }

    $group = fluentor_link_post_translations($merged);
    if ($group === false) {
        return new WP_Error(
            'fluentor_counterpart_link_failed',
            sprintf(
                /* translators: 1: source post ID, 2: target post ID, 3: language code */
                __('Fluentor could not save the translation relationship (source post #%1$d → target post #%2$d, %3$s). Check the debug log for details.', 'fluentor'),
                $source_post_id,
                $target_post_id,
                $target_language
            )
        );
    }

    if (function_exists('fluentor_add_debug_log')) {
        fluentor_add_debug_log('Linked existing translation counterpart.', 'DEBUG', [
            'source_post_id' => $source_post_id,
            'target_post_id' => $target_post_id,
            'source_language' => $source_language,
            'target_language' => $target_language,
            'group' => (string) $group,
        ]);
    }

    // A manual link asserts that the two posts are translations of each other,
    // so re-anchor the linked post to the source and clear stale staleness
    // state. An inverted source reference (the source pointing at its own
    // translation) is dropped too, otherwise the source would be flagged as
    // outdated the next time the translation is saved.
    if ((int) get_post_meta($source_post_id, FLUENTOR_TRANSLATION_SOURCE_POST_META, true) === $target_post_id) {
        delete_post_meta($source_post_id, FLUENTOR_TRANSLATION_SOURCE_POST_META);
        delete_post_meta($source_post_id, FLUENTOR_TRANSLATION_SOURCE_LANG_META);
        delete_post_meta($source_post_id, FLUENTOR_TRANSLATION_OUTDATED_META);
    }

    if (function_exists('fluentor_reanchor_translation_source')) {
        fluentor_reanchor_translation_source($source_post_id, array_values($merged));
        fluentor_anchor_translation_to_source($target_post_id, $source_post_id);
    }

    return [
        'group' => (string) $group,
        'translations' => $merged,
    ];
}


/**
 * Remove a translation counterpart relationship for one language.
 *
 * Drops the requested language from the source post's translation group. The
 * remaining posts are moved to a fresh group (or their group meta is cleared
 * when fewer than two posts remain) so the unlinked post no longer matches the
 * group lookup and surfaces as a duplicate sibling. The translated post itself
 * is left untouched — only the relationship is removed.
 *
 * @param int    $source_post_id Source post ID.
 * @param string $target_language Target language code to unlink.
 * @return true|WP_Error
 */
function fluentor_unlink_translation_counterpart($source_post_id, $target_language)
{
    $source_post_id = (int) $source_post_id;
    $target_language = sanitize_key((string) $target_language);
    $source_post = get_post($source_post_id);

    if (!$source_post instanceof WP_Post || !fluentor_language_exists($target_language)) {
        return new WP_Error('fluentor_unlink_invalid_post', __('The post or language could not be resolved for unlinking.', 'fluentor'));
    }

    $translations = fluentor_get_post_translations($source_post_id, true);
    $target_post_id = isset($translations[$target_language]) ? (int) $translations[$target_language] : 0;
    if ($target_post_id <= 0 || $target_post_id === $source_post_id) {
        return new WP_Error('fluentor_unlink_missing_translation', __('There is no linked translation in the requested language to unlink.', 'fluentor'));
    }

    if (function_exists('fluentor_is_polylang_bridge_mode') && fluentor_is_polylang_bridge_mode()) {
        unset($translations[$target_language]);
        if (function_exists('pll_save_post_translations')) {
            pll_save_post_translations(count($translations) > 1 ? $translations : []);
        }
        if (function_exists('fluentor_invalidate_translation_group_cache')) {
            fluentor_invalidate_translation_group_cache($source_post_id);
        }
        return true;
    }

    unset($translations[$target_language]);
    delete_post_meta($target_post_id, FLUENTOR_POST_TRANSLATION_GROUP_META);

    if (count($translations) < 2) {
        // A group of one (or zero) is meaningless — clear the remaining meta.
        foreach ($translations as $remaining_post_id) {
            delete_post_meta((int) $remaining_post_id, FLUENTOR_POST_TRANSLATION_GROUP_META);
        }
    } else {
        // Move the survivors to a fresh group so the unlinked post no longer
        // matches the group meta query.
        $new_group = wp_generate_uuid4();
        foreach ($translations as $remaining_post_id) {
            update_post_meta((int) $remaining_post_id, FLUENTOR_POST_TRANSLATION_GROUP_META, $new_group);
        }
    }

    if (function_exists('fluentor_invalidate_translation_group_cache')) {
        fluentor_invalidate_translation_group_cache($source_post_id);
    }

    // The relationship is gone, so its staleness state is meaningless: clear
    // the flag on the unlinked post and drop any recorded source that now
    // points outside the group (typically the unlinked post).
    delete_post_meta($target_post_id, FLUENTOR_TRANSLATION_OUTDATED_META);
    if (function_exists('fluentor_reanchor_translation_source')) {
        $survivors = array_values(array_map('intval', array_values($translations)));
        fluentor_reanchor_translation_source($target_post_id);
        foreach ($survivors as $survivor_post_id) {
            fluentor_reanchor_translation_source($survivor_post_id, $survivors);
        }
    }

    if (function_exists('fluentor_add_debug_log')) {
        fluentor_add_debug_log('Unlinked translation counterpart.', 'DEBUG', [
            'source_post_id' => $source_post_id,
            'target_post_id' => $target_post_id,
            'target_language' => $target_language,
            'remaining_languages' => array_keys($translations),
        ]);
    }

    return true;
}


/**
 * Return a compact translation summary label for list tables.
 *
 * @param int $post_id Post ID.
 * @return string
 */
function fluentor_get_translation_summary_label($post_id)
{
    $translations = fluentor_get_post_translation_status_map($post_id);
    if (empty($translations)) {
        return __('No target languages configured', 'fluentor');
    }

    $summary = [];
    foreach ($translations as $status) {
        if ($status['status'] === 'missing') {
            continue;
        }

        $code = strtoupper($status['language']['code']);
        $label = $code . ' ' . strtolower($status['status_label']);
        if (!empty($status['outdated'])) {
            $label .= ', ' . __('outdated', 'fluentor');
        }
        $summary[] = $label;
    }

    return !empty($summary) ? implode(' · ', $summary) : __('No translations yet', 'fluentor');
}


/**
 * Build clickable translation summary chips for one post.
 *
 * Each existing translation becomes a small flag + status chip linking to that
 * translation's edit screen; missing languages render as muted, non-clickable
 * chips. Chips wrap naturally, so this scales cleanly to many language pairs
 * (3, 5, 12+ languages) instead of one long unreadable text line.
 *
 * @param int $post_id Post ID.
 * @return array[] List of chip payloads: { label, href, status, outdated }.
 */
function fluentor_get_translation_summary_chips($post_id)
{
    $translations = fluentor_get_post_translation_status_map($post_id);
    if (empty($translations)) {
        return [];
    }

    $chips = [];
    foreach ($translations as $status) {
        $flag = !empty($status['flag_emoji']) ? $status['flag_emoji'] . ' ' : '';
        $code = strtoupper($status['language']['code']);
        $label = trim($flag . $code);
        if ($status['status'] !== 'missing') {
            $label .= ' · ' . strtolower($status['status_label']);
        }
        if (!empty($status['outdated'])) {
            $label .= ' · ' . __('outdated', 'fluentor');
        }

        $href = '';
        $view_href = '';
        if ($status['status'] !== 'missing') {
            $href = !empty($status['edit_link']) ? $status['edit_link'] : (!empty($status['view_link']) ? $status['view_link'] : '');
            $view_href = !empty($status['view_link']) ? $status['view_link'] : (!empty($status['preview_link']) ? $status['preview_link'] : '');
        }

        $chips[] = [
            'label' => $label,
            'href' => $href,
            'view_href' => $view_href,
            'status' => $status['status'],
            'outdated' => !empty($status['outdated']),
        ];
    }

    return $chips;
}


/**
 * Render translation summary chips for the language list-table column.
 *
 * @param int $post_id Post ID.
 * @return void
 */
function fluentor_render_translation_summary_chips($post_id)
{
    $chips = fluentor_get_translation_summary_chips($post_id);
    if (empty($chips)) {
        echo '<span class="fluentor-translation-summary">' . esc_html__('No translations yet', 'fluentor') . '</span>';
        return;
    }

    echo '<span class="fluentor-translation-summary">';
    foreach ($chips as $chip) {
        $class = 'fluentor-translation-chip fluentor-translation-chip-' . sanitize_html_class($chip['status']);
        if (!empty($chip['outdated'])) {
            $class .= ' is-outdated';
        }

        if ($chip['href'] !== '') {
            echo '<a class="' . esc_attr($class) . '" href="' . esc_url($chip['href']) . '" title="' . esc_attr__('Edit translation', 'fluentor') . '">' . esc_html($chip['label']) . '</a>';

            // Separate frontend "view" action for existing translations, so a
            // reader can jump straight to the translated post.
            if (!empty($chip['view_href'])) {
                echo '<span class="fluentor-translation-chip-sep" aria-hidden="true">·</span>';
                echo '<a class="fluentor-translation-chip-view" href="' . esc_url($chip['view_href']) . '" target="_blank" rel="noopener noreferrer" title="' . esc_attr__('View translation', 'fluentor') . '">' . esc_html__('View', 'fluentor') . '</a>';
            }
        } else {
            echo '<span class="' . esc_attr($class . ' is-muted') . '">' . esc_html($chip['label']) . '</span>';
        }
    }
    echo '</span>';
}


/**
 * Return an admin redirect URL for translation actions.
 *
 * @param int $post_id Post ID.
 * @return string
 */
function fluentor_get_single_translation_redirect_url($post_id)
{
    $fallback = get_edit_post_link($post_id, 'raw');
    $fallback_list = admin_url('edit.php');
    if ($post_id) {
        $post_type = get_post_type($post_id);
        if ($post_type && $post_type !== 'post') {
            $fallback_list = admin_url('edit.php?post_type=' . $post_type);
        }
    }
    $referer = wp_get_referer();

    if (!$referer) {
        return $fallback ? $fallback : $fallback_list;
    }

    $host = wp_parse_url($referer, PHP_URL_HOST);
    $admin_host = wp_parse_url(admin_url(), PHP_URL_HOST);
    if ($host && $admin_host && strtolower($host) !== strtolower($admin_host)) {
        return $fallback ? $fallback : $fallback_list;
    }

    return $referer;
}
