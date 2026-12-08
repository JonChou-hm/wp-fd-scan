<?php

/**
 * Media Library translation — list row action, grid panel, and the engine
 *
 * Multilingual media (enable_media_translations) gives every language its own
 * attachment record that shares the underlying file, so each language can own
 * a translated title/caption/description/alt. The list view already exposes a
 * Language column (multilingual/posts.php); this module adds the missing
 * Translate affordance there and inside the Grid view's attachment details
 * modal (the "grid preview"), where no table columns exist.
 *
 * Translating an attachment mirrors the on-the-go post flow: an attachment is
 * "translated" by (re)creating its per-language record with the same file and
 * AI-translating its text fields into the target language; "duplicate"
 * creates/updates that record without any AI call so the site owner can
 * translate by hand. Records are linked in the same translation group, so the
 * existing front-end sibling remapping picks them up.
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

// This module creates/updates attachment records and writes post meta directly,
// mirroring the existing media-duplication path (multilingual/seo.php). No
// WP_Filesystem credential flow is involved because attachments re-use the
// source file rather than copying bytes.
// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.DateTime.RestrictedFunctions

/**
 * Whether the multilingual media UI is available (feature setting enabled).
 *
 * @return bool
 */
function fluentor_media_translation_ui_active()
{
    if (!function_exists('fluentor_get_multilingual_settings')) {
        return false;
    }
    $settings = fluentor_get_multilingual_settings();
    return !empty($settings['enable_media_translations']);
}

/**
 * Whether a given attachment may be translated by the current user.
 *
 * @param int $attachment_id Attachment ID.
 * @return bool
 */
function fluentor_attachment_can_translate($attachment_id)
{
    $attachment_id = (int) $attachment_id;
    if ($attachment_id <= 0 || !fluentor_media_translation_ui_active()) {
        return false;
    }
    $post = get_post($attachment_id);
    return $post instanceof WP_Post && $post->post_type === 'attachment' && current_user_can('edit_post', $attachment_id);
}

/**
 * Add a Translate row action to Media Library list-view rows.
 *
 * @param array   $actions Existing actions.
 * @param WP_Post $post    Post object.
 * @return array
 */
function fluentor_add_media_translate_row_action($actions, $post)
{
    if (!$post instanceof WP_Post || !fluentor_attachment_can_translate($post->ID) || !function_exists('fluentor_get_single_translation_trigger_data')) {
        return $actions;
    }

    $trigger_data = fluentor_get_single_translation_trigger_data($post);
    $actions['fluentor_translate'] = sprintf(
        '<a href="%1$s" class="fluentor-open-translation-modal" data-post-id="%2$d" data-translation="%3$s">%4$s</a>',
        esc_url('#'),
        (int) $post->ID,
        esc_attr(wp_json_encode($trigger_data)),
        esc_html__('Translate', 'fluentor')
    );

    return $actions;
}
add_filter('media_row_actions', 'fluentor_add_media_translate_row_action', 20, 2);


/**
 * Render the "Language & translations" controls for one attachment.
 *
 * Consumed by the WordPress media modal's compat section (Grid view and the
 * Add Media modal — WP renders attachment_fields_to_edit itself, so the block
 * is laid out by core instead of injected into the DOM) and by the Translations
 * meta box on the attachment edit screen.
 *
 * @param int  $attachment_id  Attachment ID.
 * @param bool $show_edit_link Include the "Edit more details" link. Useful in
 *                             the media modal; redundant on the edit screen.
 * @return string Escaped panel HTML, or '' when unavailable.
 */
function fluentor_render_media_translation_panel($attachment_id, $show_edit_link = true)
{
    $attachment_id = (int) $attachment_id;
    if (!fluentor_attachment_can_translate($attachment_id)) {
        return '';
    }

    $attachment = get_post($attachment_id);
    if (!$attachment instanceof WP_Post) {
        return '';
    }

    $language_code = fluentor_get_post_language($attachment_id);
    $language = fluentor_get_language($language_code);
    $explicit = function_exists('fluentor_get_explicit_post_language_code') ? fluentor_get_explicit_post_language_code($attachment_id) : '';
    $is_explicit = $explicit !== '' && fluentor_language_exists($explicit);
    $label = $language ? trim(fluentor_get_flag_emoji($language['flag']) . ' ' . (function_exists('fluentor_get_language_display_name') ? fluentor_get_language_display_name($language) : $language['name']) . ' (' . $language_code . ')') : strtoupper($language_code);
    if (!$is_explicit) {
        $label .= ' (' . __('default', 'fluentor') . ')';
    }

    $trigger_data = function_exists('fluentor_get_single_translation_trigger_data') ? fluentor_get_single_translation_trigger_data($attachment) : null;
    $edit_link = $show_edit_link ? get_edit_post_link($attachment_id, 'raw') : '';

    ob_start();
?>
    <div class="fluentor-media-translation-panel">
        <h4 class="fluentor-mt-title"><?php esc_html_e('Language & translations', 'fluentor'); ?></h4>
        <?php if (!$is_explicit): ?>
            <div class="notice notice-warning inline fluentor-notice-explicit-language" style="margin:0 0 8px;">
                <p><?php esc_html_e('Assign an explicit language to this media item before creating translations.', 'fluentor'); ?></p>
            </div>
        <?php endif; ?>
        <p class="fluentor-mt-source">
            <?php
            if (function_exists('fluentor_render_inline_language_control')) {
                // The inline control renders and escapes its own output; changing
                // it saves the attachment's language immediately via AJAX.
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                echo fluentor_render_inline_language_control('post', $attachment_id, $language_code, $label, $is_explicit);
            } else {
                echo esc_html($label);
            }
            ?>
        </p>
        <?php
        if (function_exists('fluentor_render_translation_summary_chips')) {
            // Chips render and escape their own output.
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            fluentor_render_translation_summary_chips($attachment_id);
        }
        ?>
        <p class="fluentor-mt-actions">
            <?php if ($trigger_data): ?>
                <button type="button" class="button button-primary button-small fluentor-open-translation-modal" data-post-id="<?php echo esc_attr((string) $attachment_id); ?>" data-translation="<?php echo esc_attr(wp_json_encode($trigger_data)); ?>"><?php esc_html_e('Translate', 'fluentor'); ?></button>
            <?php endif; ?>
            <?php if ($edit_link !== ''): ?>
                <a class="button button-small" href="<?php echo esc_url($edit_link); ?>"><?php esc_html_e('Edit more details', 'fluentor'); ?></a>
            <?php endif; ?>
        </p>
        <p class="description"><?php esc_html_e('Translating creates a translated media record for the chosen language — its title, caption, description, and alt text are translated with your AI provider, or you can duplicate it to translate by hand.', 'fluentor'); ?></p>
    </div>
<?php
    return (string) ob_get_clean();
}


/**
 * Surface the media translation panel in the WordPress media modal.
 *
 * attachment_fields_to_edit fields render inside the modal's own compat
 * section ("Attachment details"), which WordPress creates and re-renders — so
 * the Grid view preview and the Add Media modal get the controls without any
 * fragile JS DOM injection.
 *
 * The same fields are also printed by the standalone attachment edit screen,
 * where the Translations side meta box already renders the identical panel —
 * so the compat field is limited to AJAX (modal) requests to avoid showing
 * the controls twice on the Edit Media screen.
 *
 * @param array $form_fields Existing fields.
 * @param WP_Post $post Attachment.
 * @return array
 */
function fluentor_add_attachment_translation_compat_field($form_fields, $post)
{
    if (!($post instanceof WP_Post) || $post->post_type !== 'attachment' || !fluentor_media_translation_ui_active()) {
        return $form_fields;
    }
    if (!wp_doing_ajax()) {
        return $form_fields;
    }

    $html = fluentor_render_media_translation_panel($post->ID, true);
    if ($html === '') {
        return $form_fields;
    }

    $form_fields['fluentor_media_translation'] = [
        'label' => '',
        'input' => 'html',
        'html'  => $html,
        'helps' => '',
    ];

    return $form_fields;
}
add_filter('attachment_fields_to_edit', 'fluentor_add_attachment_translation_compat_field', 10, 2);


/**
 * Register the Translations meta box on the attachment edit screen.
 *
 * Renders on both the classic editor and the block editor (which surfaces
 * classic meta boxes in its Meta Boxes panel).
 *
 * @return void
 */
function fluentor_register_attachment_translation_meta_box()
{
    if (!fluentor_media_translation_ui_active()) {
        return;
    }
    add_meta_box(
        'fluentor-attachment-translations',
        __('Translations', 'fluentor'),
        'fluentor_render_attachment_translation_meta_box',
        'attachment',
        'side',
        'high'
    );
}
add_action('add_meta_boxes', 'fluentor_register_attachment_translation_meta_box');


/**
 * Render the Translations meta box for one attachment.
 *
 * @param WP_Post $post Attachment.
 * @return void
 */
function fluentor_render_attachment_translation_meta_box($post)
{
    if (!$post instanceof WP_Post || $post->post_type !== 'attachment') {
        return;
    }
    $html = fluentor_render_media_translation_panel($post->ID, false);
    if ($html === '') {
        echo '<p class="description">' . esc_html__('Multilingual media is not enabled for this item.', 'fluentor') . '</p>';
        return;
    }
    // The panel renders and escapes its own output.
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    echo $html;
}


/**
 * Apply the Grid-mode language filter to the Media Library AJAX query.
 *
 * The list table filters via GET parameters; the grid re-queries attachments
 * through ajax_query_attachments, whose query args carry the extra
 * `fluentor_language` prop set by the toolbar dropdown. Posts without an
 * explicit language resolve to the site default, so the default language also
 * matches records that have no language meta yet (same rule as the list view).
 *
 * @param array $query_args WP_Query args for query-attachments.
 * @return array
 */
function fluentor_filter_ajax_media_by_language(array $query_args)
{
    if (!fluentor_media_translation_ui_active()) {
        return $query_args;
    }
    if (empty($_REQUEST['query']) || !is_array($_REQUEST['query']) || !isset($_REQUEST['query']['fluentor_language'])) {
        return $query_args;
    }

    $language = sanitize_key(wp_unslash($_REQUEST['query']['fluentor_language']));
    if ($language === '' || !fluentor_language_exists($language)) {
        return $query_args;
    }

    // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
    $meta_query = isset($query_args['meta_query']) && is_array($query_args['meta_query']) ? $query_args['meta_query'] : [];
    if ($language === fluentor_get_default_language()) {
        $meta_query[] = [
            'relation' => 'OR',
            ['key' => FLUENTOR_POST_LANGUAGE_META, 'value' => $language, 'compare' => '='],
            ['key' => FLUENTOR_POST_LANGUAGE_META, 'compare' => 'NOT EXISTS'],
        ];
    } else {
        $meta_query[] = ['key' => FLUENTOR_POST_LANGUAGE_META, 'value' => $language, 'compare' => '='];
    }
    // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
    $query_args['meta_query'] = $meta_query;

    return $query_args;
}
add_filter('ajax_query_attachments_args', 'fluentor_filter_ajax_media_by_language', 20);


/**
 * Return the existing per-language sibling attachment, if one is linked.
 *
 * @param int    $attachment_id Source attachment ID.
 * @param string $target_language Target language code.
 * @return int 0 when no sibling exists yet.
 */
function fluentor_get_media_translation_sibling_id($attachment_id, $target_language)
{
    if (!function_exists('fluentor_get_translated_post_id')) {
        return 0;
    }
    return (int) fluentor_get_translated_post_id((int) $attachment_id, $target_language);
}


/**
 * Create the per-language attachment record that shares the source file.
 *
 * Mirrors the auto-duplicate-on-upload path (multilingual/seo.php) but targets
 * a single language on demand and never cascades: the add_attachment
 * duplication hook is temporarily suspended while the new record is inserted.
 *
 * @param int    $attachment_id Source attachment ID.
 * @param string $target_language Target language code.
 * @return int New sibling attachment ID, or 0 on failure.
 */
function fluentor_create_media_translation_sibling($attachment_id, $target_language)
{
    $attachment_id = (int) $attachment_id;
    $source = get_post($attachment_id);
    if (!$source instanceof WP_Post || $source->post_type !== 'attachment') {
        return 0;
    }

    $file = get_attached_file($attachment_id);
    if (!is_string($file) || $file === '') {
        // Attachment without a file cannot be mirrored; bail.
        return 0;
    }

    $suspended = false;
    if (has_action('add_attachment', 'fluentor_maybe_duplicate_media')) {
        remove_action('add_attachment', 'fluentor_maybe_duplicate_media');
        $suspended = true;
    }

    $new_id = wp_insert_attachment([
        'post_title'     => $source->post_title,
        'post_excerpt'   => $source->post_excerpt,
        'post_content'   => $source->post_content,
        'post_status'    => 'inherit',
        'post_mime_type' => $source->post_mime_type,
        'guid'           => $source->guid,
    ], $file, $source->post_parent);

    if ($suspended) {
        add_action('add_attachment', 'fluentor_maybe_duplicate_media');
    }

    if (is_wp_error($new_id) || !$new_id) {
        return 0;
    }

    $metadata = wp_get_attachment_metadata($attachment_id);
    if (is_array($metadata)) {
        wp_update_attachment_metadata((int) $new_id, $metadata);
    }

    if (function_exists('fluentor_ensure_translation_group')) {
        $group = fluentor_ensure_translation_group($attachment_id, 'post');
        if ($group !== '') {
            update_post_meta((int) $new_id, FLUENTOR_POST_TRANSLATION_GROUP_META, $group);
        }
    }
    if (function_exists('fluentor_set_post_language')) {
        fluentor_set_post_language((int) $new_id, $target_language);
    }

    if (function_exists('fluentor_add_debug_log')) {
        fluentor_add_debug_log('Created media translation sibling.', 'INFO', [
            'source_attachment_id' => $attachment_id,
            'target_attachment_id' => (int) $new_id,
            'target_language' => $target_language,
            'file' => basename($file),
        ]);
    }

    return (int) $new_id;
}


/**
 * Build the translatable text payload for one attachment.
 *
 * @param WP_Post $attachment Attachment object.
 * @return array Map of field key => text value (title/caption/description/alt).
 */
function fluentor_collect_attachment_translation_fields(WP_Post $attachment)
{
    $alt = get_post_meta($attachment->ID, '_wp_attachment_image_alt', true);
    $alt = is_string($alt) ? $alt : '';

    return [
        'post_title'   => (string) $attachment->post_title,
        'post_excerpt' => (string) $attachment->post_excerpt,
        'post_content' => (string) $attachment->post_content,
        'alt'          => $alt,
    ];
}


/**
 * Prepare the media translation payload for one attachment.
 *
 * @param int    $attachment_id Source attachment ID.
 * @param string $target_language Target language code.
 * @param string $mode 'translate' (AI) or 'duplicate' (copy as-is).
 * @return array
 * @throws Exception When translation fails.
 */
function fluentor_prepare_media_translation_payload($attachment_id, $target_language, $mode = 'translate')
{
    $attachment = get_post($attachment_id);
    if (!$attachment instanceof WP_Post || $attachment->post_type !== 'attachment') {
        throw new Exception(esc_html__('Source media item not found.', 'fluentor'));
    }

    $source_language = fluentor_get_post_language($attachment_id);
    $fields = fluentor_collect_attachment_translation_fields($attachment);
    $translated = $fields;

    if ($mode === 'translate' && function_exists('fluentor_translate_text_items')) {
        $items = [];
        foreach ($fields as $key => $value) {
            if (trim((string) $value) !== '') {
                $items[] = [
                    'id'    => $key,
                    'value' => (string) $value,
                ];
            }
        }

        if (!empty($items)) {
            $translated_items = fluentor_translate_text_items($items, $source_language, $target_language, [
                'scope'  => 'media_attachment',
                'fields' => array_values(array_map(static function ($item) {
                    return $item['id'];
                }, $items)),
            ]);
            foreach ($fields as $key => $value) {
                if (isset($translated_items[$key]) && is_string($translated_items[$key])) {
                    $translated[$key] = $translated_items[$key];
                }
            }
        }
    }

    return [
        'source_attachment_id' => (int) $attachment_id,
        'source_language'      => $source_language,
        'target_language'      => $target_language,
        'fields'               => $translated,
    ];
}


/**
 * Persist a translated attachment record (create or update) and link it.
 *
 * @param array $payload Payload from fluentor_prepare_media_translation_payload().
 * @return int Target attachment ID.
 * @throws Exception When saving fails.
 */
function fluentor_apply_media_translation_payload(array $payload)
{
    $source_id = (int) $payload['source_attachment_id'];
    $target_language = (string) $payload['target_language'];
    $source = get_post($source_id);
    if (!$source instanceof WP_Post) {
        throw new Exception(esc_html__('Source media item not found while applying translation.', 'fluentor'));
    }

    $target_id = fluentor_get_media_translation_sibling_id($source_id, $target_language);
    if (!$target_id) {
        $target_id = fluentor_create_media_translation_sibling($source_id, $target_language);
        if (!$target_id) {
            throw new Exception(esc_html__('The translated media record could not be created.', 'fluentor'));
        }
    }

    $fields = isset($payload['fields']) && is_array($payload['fields']) ? $payload['fields'] : [];
    $update = [
        'ID'           => $target_id,
        'post_title'   => isset($fields['post_title']) ? (string) $fields['post_title'] : $source->post_title,
        'post_excerpt' => isset($fields['post_excerpt']) ? (string) $fields['post_excerpt'] : $source->post_excerpt,
        'post_content' => isset($fields['post_content']) ? (string) $fields['post_content'] : $source->post_content,
    ];

    $updated = wp_update_post(wp_slash($update), true, false);
    if (is_wp_error($updated) || !$updated) {
        throw new Exception(is_wp_error($updated) ? $updated->get_error_message() : esc_html__('Could not save the translated media record.', 'fluentor')); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Rendered safely via the redirect notice.
    }

    $alt = isset($fields['alt']) ? (string) $fields['alt'] : '';
    if ($alt !== '') {
        update_post_meta($target_id, '_wp_attachment_image_alt', wp_slash($alt));
    } else {
        delete_post_meta($target_id, '_wp_attachment_image_alt');
    }

    if (function_exists('fluentor_set_post_language')) {
        fluentor_set_post_language($target_id, $target_language);
    }
    if (function_exists('fluentor_link_post_translations')) {
        fluentor_link_post_translations([
            (string) $payload['source_language'] => $source_id,
            $target_language                     => $target_id,
        ]);
    }

    if (function_exists('fluentor_anchor_translation_to_source')) {
        fluentor_anchor_translation_to_source((int) $target_id, (int) $source_id);
    } elseif (function_exists('fluentor_build_source_signature')) {
        update_post_meta($target_id, FLUENTOR_SOURCE_SIGNATURE_META, fluentor_build_source_signature($source_id));
    }

    if (function_exists('fluentor_add_debug_log')) {
        fluentor_add_debug_log('Applied media translation payload.', 'INFO', [
            'source_attachment_id' => $source_id,
            'target_attachment_id' => $target_id,
            'source_language'      => (string) $payload['source_language'],
            'target_language'      => $target_language,
        ]);
    }

    return $target_id;
}


/**
 * Handle the on-the-go translation POST for attachments (before the post
 * handler runs, since attachments are not enabled post types there).
 *
 * @return void
 */
function fluentor_handle_media_translation_submission()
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

    $attachment_id = isset($_POST['fluentor_source_post_id']) ? absint(wp_unslash($_POST['fluentor_source_post_id'])) : 0;
    $post = $attachment_id ? get_post($attachment_id) : null;
    if (!$post instanceof WP_Post || $post->post_type !== 'attachment') {
        // Posts route through the existing handler.
        return;
    }

    $target_language = isset($_POST['fluentor_target_language']) ? fluentor_resolve_language_code(sanitize_text_field(wp_unslash($_POST['fluentor_target_language']))) : '';
    $redirect_url = isset($_POST['fluentor_redirect_url']) ? esc_url_raw(wp_unslash($_POST['fluentor_redirect_url'])) : '';
    $redirect_url = $redirect_url !== '' ? $redirect_url : admin_url('upload.php');

    if (!current_user_can('edit_post', $attachment_id)) {
        wp_die(esc_html__('Sorry, you are not allowed to translate this media item.', 'fluentor'));
    }
    if (!fluentor_attachment_can_translate($attachment_id)) {
        wp_safe_redirect(add_query_arg('fluentor_notice', 'media_translation_disabled', $redirect_url));
        exit;
    }
    if (!function_exists('fluentor_post_has_explicit_language') || !fluentor_post_has_explicit_language($attachment_id)) {
        wp_safe_redirect(add_query_arg('fluentor_notice', 'media_translation_missing_source_language', $redirect_url));
        exit;
    }

    if ($action === 'translate_post') {
        $provider_ready = function_exists('fluentor_is_translation_provider_ready') && fluentor_is_translation_provider_ready();
        if (!$provider_ready) {
            wp_safe_redirect(add_query_arg('fluentor_notice', 'single_translation_provider_missing', $redirect_url));
            exit;
        }
    }

    $source_language = fluentor_get_post_language($attachment_id);
    if ($target_language === '' || !fluentor_language_exists($target_language) || $target_language === $source_language) {
        wp_safe_redirect(add_query_arg('fluentor_notice', 'single_translation_invalid_target', $redirect_url));
        exit;
    }

    try {
        $mode = $action === 'duplicate_post' ? 'duplicate' : 'translate';
        $payload = fluentor_prepare_media_translation_payload($attachment_id, $target_language, $mode);
        $target_id = fluentor_apply_media_translation_payload($payload);

        $success_args = [
            'fluentor_notice'       => $action === 'duplicate_post' ? 'media_translation_duplicate_success' : 'media_translation_success',
            'source_post_id'        => $attachment_id,
            'target_post_id'        => $target_id,
            'target_language'       => $target_language,
        ];
        $target_edit_link = get_edit_post_link($target_id, 'raw');
        $success_redirect = $target_edit_link ? add_query_arg($success_args, $target_edit_link) : add_query_arg($success_args, $redirect_url);
        wp_safe_redirect($success_redirect);
        exit;
    } catch (Throwable $exception) {
        // Throwable also covers PHP 8 Error/TypeError, so a bad payload surfaces
        // as a notice instead of a white screen.
        wp_safe_redirect(add_query_arg([
            'fluentor_notice' => 'single_translation_failed',
            'source_post_id'  => $attachment_id,
            'target_language' => $target_language,
            'message'         => rawurlencode($exception->getMessage()),
        ], $redirect_url));
        exit;
    }
}
add_action('admin_init', 'fluentor_handle_media_translation_submission', 10);
// phpcs:enable WordPress.WP.AlternativeFunctions, WordPress.DateTime.RestrictedFunctions
