<?php
if (!defined('ABSPATH')) {
    exit;

}

/**
 * Sanitize panel data recursively.
 *
 * @param mixed $data The panel data to sanitize.
 * @return mixed Sanitized panel data.
 */
function kodeala_olm_sanitize_panels_data($data)
{
    if (is_array($data)) {
        foreach ($data as $key => $value) {
            $data[$key] = kodeala_olm_sanitize_panels_data($value);
        }
        return $data;
    }

    if (is_string($data)) {
        return wp_kses_post($data);
    }

    return $data;
}

/**
 * Handle the AJAX request to save or update layouts.
 */
function kodeala_savelayout_submitted()
{
    check_ajax_referer('kodeala_olm_nonce', 'security');

    if (!current_user_can('edit_posts')) {
        wp_send_json_error(array('message' => 'Permission denied'), 403);
        wp_die();
    }

    $panel_action = sanitize_text_field(wp_unslash($_POST['panel_action'] ?? ''));
    $post_id = absint($_POST['post_id'] ?? 0);
    $post_title = sanitize_text_field(wp_unslash($_POST['post_title'] ?? ''));
    $template_title = sanitize_text_field(wp_unslash($_POST['template_title'] ?? ''));
    $action_mode = sanitize_text_field(wp_unslash($_POST['action_mode'] ?? 'create'));
    $template_kind = sanitize_key(wp_unslash($_POST['template_kind'] ?? 'page'));
    $template_id = absint($_POST['template_id'] ?? 0);

    if ('kodeala_savelayout_fired' !== $panel_action) {
        wp_send_json_error(array('message' => 'Invalid panel action'), 400);
        wp_die();
    }

    if ($post_id > 0 && !get_post($post_id)) {
        wp_send_json_error(array('message' => 'Invalid post ID'), 400);
        wp_die();
    }

    // The JSON string must remain intact until it is decoded. Every decoded
    // value is sanitized recursively below before it is stored.
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
    $panel_json_raw = wp_unslash($_POST['panel_json'] ?? '');

    $raw_panels_json = $panel_json_raw;
    if ($raw_panels_json === '') {

        wp_send_json_error(array('message' => 'Missing panels_data'), 400);
        wp_die();
    }

    $panel_json = json_decode($raw_panels_json, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($panel_json)) {
        wp_send_json_error(array('message' => 'Invalid panel JSON data'), 400);
        wp_die();
    }

    $panel_json = kodeala_olm_sanitize_panels_data($panel_json);

    $panel_content = wp_kses_post(wp_unslash($_POST['panel_content'] ?? ''));

    $olmtemplate_posttype = 'kodealaolm-templates';

    if ('update' === $action_mode) {
        if ($template_id <= 0) {
            wp_send_json_error(array('message' => 'Missing template selection'), 400);
            wp_die();
        }

        $tpl = get_post($template_id);
        if (!$tpl || $tpl->post_type !== $olmtemplate_posttype) {
            wp_send_json_error(array('message' => 'Invalid template selection'), 400);
            wp_die();
        }

        if (!current_user_can('edit_post', $template_id)) {
            wp_send_json_error(array('message' => 'Permission denied'), 403);
            wp_die();
        }

        $updated = wp_update_post(
            array(
                'ID' => $template_id,
                'post_content' => $panel_content,
            ),
            true
        );

        if (is_wp_error($updated)) {
            wp_send_json_error(array('message' => 'Failed to update template'), 500);
            wp_die();
        }

        update_post_meta($template_id, 'panels_data', $panel_json);
        update_post_meta($template_id, 'kodeala_olm_kind', $template_kind);

        wp_send_json_success(
            array(
                'message' => 'Template updated successfully',
                'template_id' => $template_id,
                'template_title' => get_the_title($template_id),
                'mode' => 'update',
            )
        );
        wp_die();
    }

    $current_date = current_time('F j, Y, g:ia');
    $new_title = $template_title ?: ($post_title ?: $current_date);

    if ('row' === $template_kind) {

        if (empty($template_title)) {
            $new_title = 'Row - ' . ($post_title ?: 'Untitled');
        } else {
            $new_title = $template_title;
        }
    }

    $existing = null;
    $existing_q = new WP_Query(
        array(
            'post_type' => $olmtemplate_posttype,
            'post_status' => array('publish', 'draft', 'pending', 'private'),
            'posts_per_page' => 1,
            'title' => $new_title,
            'no_found_rows' => true,
            'fields' => 'all',
        )
    );
    if ($existing_q->have_posts()) {
        $existing = $existing_q->posts[0];
    }
    wp_reset_postdata();
    if ($existing) {
        $new_title .= ' - ' . $current_date;
    }

    $olmtemplate_post = array(
        'post_title' => $new_title,
        'post_content' => $panel_content,
        'post_status' => 'publish',
        'post_author' => get_current_user_id(),
        'post_type' => $olmtemplate_posttype,
    );

    $insert_template_id = wp_insert_post($olmtemplate_post, true);
    if (is_wp_error($insert_template_id)) {
        wp_send_json_error(array('message' => 'Failed to create template'), 500);
        wp_die();
    }

    update_post_meta($insert_template_id, 'panels_data', $panel_json);
    update_post_meta($insert_template_id, 'kodeala_olm_kind', $template_kind);

    wp_send_json_success(array('message' => 'Template saved successfully', 'template_id' => $insert_template_id, 'template_title' => get_the_title($insert_template_id), 'mode' => 'create'));
    wp_die();
}

add_action('wp_ajax_kodeala_savelayout_submitted', 'kodeala_savelayout_submitted');
