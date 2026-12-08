<?php

if (!defined('ABSPATH')) {
    exit;
}

add_action('rest_api_init', 'vdl_ai_seo_register_rest_routes');
add_action('enqueue_block_editor_assets', 'vdl_ai_seo_enqueue_block_editor_assets');
add_action('admin_enqueue_scripts', 'vdl_ai_seo_enqueue_classic_editor_assets');
add_action('add_meta_boxes', 'vdl_ai_seo_register_classic_metabox');

function vdl_ai_seo_register_rest_routes()
{
    register_rest_route(
        'vdl-ai-seo/v1',
        '/outline',
        array(
            'methods' => 'POST',
            'callback' => 'vdl_ai_seo_handle_outline',
            'permission_callback' => 'vdl_ai_seo_rest_permissions',
        )
    );

    register_rest_route(
        'vdl-ai-seo/v1',
        '/optimize',
        array(
            'methods' => 'POST',
            'callback' => 'vdl_ai_seo_handle_optimize',
            'permission_callback' => 'vdl_ai_seo_rest_permissions',
        )
    );

    register_rest_route(
        'vdl-ai-seo/v1',
        '/analyze',
        array(
            'methods' => 'POST',
            'callback' => 'vdl_ai_seo_handle_analyze',
            'permission_callback' => 'vdl_ai_seo_rest_permissions',
        )
    );
}

function vdl_ai_seo_rest_permissions(WP_REST_Request $request)
{
    if (!current_user_can('edit_posts')) {
        return new WP_Error('vdl_ai_seo_forbidden', __('You do not have permission to do that.', 'vdl-ai-seo'), array('status' => 403));
    }

    $nonce = $request->get_header('X-WP-Nonce');
    if (!$nonce || !wp_verify_nonce($nonce, 'wp_rest')) {
        return new WP_Error('vdl_ai_seo_bad_nonce', __('Invalid request nonce.', 'vdl-ai-seo'), array('status' => 403));
    }

    return true;
}

function vdl_ai_seo_sanitize_request_fields($params)
{
    $payload = array(
        'topic' => isset($params['topic']) ? sanitize_text_field($params['topic']) : '',
        'audience' => isset($params['audience']) ? sanitize_text_field($params['audience']) : '',
        'tone' => isset($params['tone']) ? sanitize_text_field($params['tone']) : '',
        'length' => isset($params['length']) ? sanitize_text_field($params['length']) : '',
    );

    if (array_key_exists('keywords', $params)) {
        $keywords = vdl_ai_seo_normalize_keywords($params['keywords']);
        if (!empty($keywords)) {
            $payload['keywords'] = $keywords;
        }
    }

    return $payload;
}

function vdl_ai_seo_normalize_keywords($value)
{
    $items = array();

    if (is_array($value)) {
        $items = $value;
    } elseif (is_string($value)) {
        $items = preg_split('/[,\n]+/', $value);
    } else {
        return array();
    }

    $normalized = array();
    $seen = array();

    foreach ($items as $item) {
        if (!is_string($item)) {
            continue;
        }
        $clean = trim(wp_strip_all_tags($item));
        if ($clean === '') {
            continue;
        }
        $key = strtolower($clean);
        if (isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;
        $normalized[] = $clean;
        if (count($normalized) >= 20) {
            break;
        }
    }

    return $normalized;
}

function vdl_ai_seo_sanitize_meta($value)
{
    if (!is_array($value)) {
        return array();
    }

    $sanitized = array();

    foreach ($value as $key => $item) {
        $sanitized_key = sanitize_key($key);
        if ($sanitized_key === '') {
            continue;
        }

        if (is_array($item)) {
            $clean_list = array();
            foreach ($item as $entry) {
                if (!is_scalar($entry)) {
                    continue;
                }
                $clean_list[] = sanitize_text_field(wp_unslash((string) $entry));
            }
            if (!empty($clean_list)) {
                $sanitized[$sanitized_key] = $clean_list;
            }
            continue;
        }

        if (!is_scalar($item)) {
            continue;
        }

        $clean_value = sanitize_text_field(wp_unslash((string) $item));
        if ($clean_value !== '') {
            $sanitized[$sanitized_key] = $clean_value;
        }
    }

    return $sanitized;
}

function vdl_ai_seo_handle_outline(WP_REST_Request $request)
{
    $rate_check = vdl_ai_seo_check_rate_limit('outline', 20, 120);
    if (is_wp_error($rate_check)) {
        return $rate_check;
    }

    $params = $request->get_json_params();
    $params = is_array($params) ? $params : array();
    $payload = vdl_ai_seo_sanitize_request_fields($params);

    $response = vdl_ai_seo_post('/v1/outline', $payload);

    if (is_wp_error($response)) {
        return $response;
    }

    return rest_ensure_response($response);
}

function vdl_ai_seo_handle_analyze(WP_REST_Request $request)
{
    $rate_check = vdl_ai_seo_check_rate_limit('analyze', 20, 120);
    if (is_wp_error($rate_check)) {
        return $rate_check;
    }

    $settings = vdl_ai_seo_get_settings();
    $license_key = isset($settings['license_key']) ? trim($settings['license_key']) : '';
    $site_id = vdl_ai_seo_get_site_id();

    $params = $request->get_json_params();
    $params = is_array($params) ? $params : array();
    $payload = vdl_ai_seo_sanitize_request_fields($params);
    $payload['content'] = isset($params['content']) ? wp_kses_post($params['content']) : '';

    if (!empty($params['slug']) && is_string($params['slug'])) {
        $payload['slug'] = sanitize_title($params['slug']);
    }

    if (array_key_exists('meta', $params)) {
        $meta = vdl_ai_seo_sanitize_meta($params['meta']);
        if (!empty($meta)) {
            $payload['meta'] = $meta;
        }
    }

    if (isset($params['meta_title']) && is_scalar($params['meta_title'])) {
        $meta_title = sanitize_text_field(wp_unslash((string) $params['meta_title']));
        if ($meta_title !== '') {
            $payload['meta_title'] = $meta_title;
        }
    }

    if (isset($params['meta_description']) && is_scalar($params['meta_description'])) {
        $meta_description = sanitize_text_field(wp_unslash((string) $params['meta_description']));
        if ($meta_description !== '') {
            $payload['meta_description'] = $meta_description;
        }
    }

    $response = vdl_ai_seo_request(
        'POST',
        '/v1/seo/analyze',
        $payload,
        array(
            'base_url' => $settings['base_url'],
            'license_key' => $license_key,
            'site_id' => $site_id,
        )
    );

    if (is_wp_error($response)) {
        return $response;
    }

    return rest_ensure_response($response);
}

function vdl_ai_seo_extract_optimize_usage_value($response, $keys)
{
    if (!is_array($response)) {
        return null;
    }

    $usage = isset($response['usage']) && is_array($response['usage']) ? $response['usage'] : array();

    $value = vdl_ai_seo_get_status_int($usage, $keys);
    if ($value === null) {
        $value = vdl_ai_seo_get_status_int($response, $keys);
    }

    return $value;
}

function vdl_ai_seo_handle_optimize(WP_REST_Request $request)
{
    $rate_check = vdl_ai_seo_check_rate_limit('optimize', 10, 120);
    if (is_wp_error($rate_check)) {
        return $rate_check;
    }

    $settings = vdl_ai_seo_get_settings();
    $license_key = isset($settings['license_key']) ? trim($settings['license_key']) : '';
    $site_id = vdl_ai_seo_get_site_id();

    $params = $request->get_json_params();
    $params = is_array($params) ? $params : array();
    $payload = vdl_ai_seo_sanitize_request_fields($params);
    $payload['title'] = isset($params['title']) ? sanitize_text_field($params['title']) : '';
    $payload['content'] = isset($params['content']) ? wp_kses_post($params['content']) : '';
    $post_id = isset($params['post_id']) ? absint($params['post_id']) : 0;
    $timestamp = function_exists('microtime') ? microtime(true) : time();
    $idempotency_key = function_exists('wp_generate_uuid4')
        ? wp_generate_uuid4()
        : hash('sha256', $site_id . '|' . $post_id . '|' . $timestamp);
    $payload['idempotency_key'] = $idempotency_key;

    if (empty($payload['title'])) {
        if ($post_id) {
            $payload['title'] = get_the_title($post_id);
        }

        if (empty($payload['title'])) {
            $payload['title'] = !empty($payload['topic']) ? $payload['topic'] : __('Untitled', 'vdl-ai-seo');
        }
    }
    $response = vdl_ai_seo_request(
        'POST',
        '/v1/seo/optimize',
        $payload,
        array(
            'base_url' => $settings['base_url'],
            'license_key' => $license_key,
            'site_id' => $site_id, // ensures x-site-id is sent for FREE + PAID
            'idempotency_key' => $idempotency_key,
        )
    );

    if (is_wp_error($response)) {
        return $response;
    }

    $charged_units = vdl_ai_seo_extract_optimize_usage_value($response, array('charged_units'));
    if ($charged_units === null) {
        $charged_units = 0;
    }

    $ok = true;
    $snapshot_ok = false;
    $snapshot = vdl_ai_seo_sanitize_status_payload(array());
    $usage_payload = null;

    if ($license_key !== '') {
        $snapshot_response = vdl_ai_seo_refresh_status_snapshot();
        $snapshot_ok = isset($snapshot_response['ok']) ? (bool) $snapshot_response['ok'] : false;
        $snapshot = isset($snapshot_response['snapshot']) && is_array($snapshot_response['snapshot'])
            ? $snapshot_response['snapshot']
            : vdl_ai_seo_sanitize_status_payload(array());
        $ok = $snapshot_ok;

        $usage_payload = array(
            'used' => array_key_exists('used_units', $snapshot) ? $snapshot['used_units'] : null,
            'remaining' => array_key_exists('remaining_units', $snapshot) ? $snapshot['remaining_units'] : null,
            'monthly_limit' => array_key_exists('monthly_limit', $snapshot) ? $snapshot['monthly_limit'] : null,
        );
        if ($usage_payload['used'] === null && $usage_payload['remaining'] === null && $usage_payload['monthly_limit'] === null) {
            $usage_payload = null;
        }
    } else {
        $snapshot_response = vdl_ai_seo_refresh_status_snapshot();
        $snapshot_ok = isset($snapshot_response['ok']) ? (bool) $snapshot_response['ok'] : false;
        $snapshot = isset($snapshot_response['snapshot']) && is_array($snapshot_response['snapshot'])
            ? $snapshot_response['snapshot']
            : vdl_ai_seo_sanitize_status_payload(array());
        $ok = $snapshot_ok;
    }

    vdl_ai_seo_update_last_status($snapshot, true);
    if ($ok && $snapshot_ok) {
        vdl_ai_seo_update_status_snapshot($snapshot, true);
    }

    $response_payload = is_array($response) ? $response : array('result' => $response);
    $response_payload['ok'] = $ok;
    $response_payload['charged_units'] = $charged_units;
    if ($license_key !== '') {
        $response_payload['usage'] = $usage_payload;
    }
    $response_payload['status_snapshot'] = $snapshot;

    return rest_ensure_response($response_payload);
}

function vdl_ai_seo_enqueue_block_editor_assets()
{
    wp_enqueue_style(
        'vdl-ai-seo-editor-ui',
        VDL_AI_SEO_URL . 'assets/editor-ui.css',
        array(),
        VDL_AI_SEO_VERSION
    );

    $editor_js_path = VDL_AI_SEO_DIR . 'assets/editor.js';
    $editor_js_version = file_exists($editor_js_path) ? filemtime($editor_js_path) : VDL_AI_SEO_VERSION;

    wp_enqueue_script(
        'vdl-ai-seo-editor',
        VDL_AI_SEO_URL . 'assets/editor.js',
        array('wp-i18n', 'wp-element', 'wp-components', 'wp-data', 'wp-edit-post', 'wp-plugins', 'wp-api-fetch'),
        $editor_js_version,
        true
    );

    $settings = vdl_ai_seo_get_settings();

    wp_localize_script(
        'vdl-ai-seo-editor',
        'VDLAiSeoEditor',
        array(
            'restUrlRoot' => esc_url_raw(rest_url()),
            'nonce' => wp_create_nonce('wp_rest'),
            'adminAjaxUrl' => admin_url('admin-ajax.php'),
            'adminNonce' => wp_create_nonce('vdl_ai_seo_nonce'),
            'settingsUrl' => admin_url('options-general.php?page=vdl-ai-seo'),
            'checkout' => array(
                'baseUrl' => esc_url_raw($settings['base_url']),
                'upgradeUrl' => esc_url_raw($settings['upgrade_url']),
                'siteId' => vdl_ai_seo_get_site_id(),
                'returnUrl' => admin_url('options-general.php?page=vdl-ai-seo'),
            ),
            'statusChannel' => 'vdl_ai_seo_status',
            'statusStorageKey' => 'vdl_ai_seo_last_status_client',
        )
    );
}

function vdl_ai_seo_enqueue_classic_editor_assets($hook)
{
    if (!in_array($hook, array('post.php', 'post-new.php'), true)) {
        return;
    }

    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if ($screen && method_exists($screen, 'is_block_editor') && $screen->is_block_editor()) {
        return;
    }

    $post_id = 0;
    $post_meta = array();

    if (!empty($GLOBALS['post']) && $GLOBALS['post'] instanceof WP_Post) {
        $post_id = $GLOBALS['post']->ID;
        $post_meta = get_post_meta($post_id);
    }

    wp_enqueue_style(
        'vdl-ai-seo-editor-ui',
        VDL_AI_SEO_URL . 'assets/editor-ui.css',
        array(),
        VDL_AI_SEO_VERSION
    );

    $classic_editor_js_path = VDL_AI_SEO_DIR . 'assets/classic-editor.js';
    $classic_editor_js_version = file_exists($classic_editor_js_path) ? filemtime($classic_editor_js_path) : VDL_AI_SEO_VERSION;

    wp_enqueue_script(
        'vdl-ai-seo-classic-editor',
        VDL_AI_SEO_URL . 'assets/classic-editor.js',
        array('jquery', 'wp-i18n'),
        $classic_editor_js_version,
        true
    );

    $settings = vdl_ai_seo_get_settings();

    wp_localize_script(
        'vdl-ai-seo-classic-editor',
        'VDLAiSeoClassic',
        array(
            'restUrlRoot' => esc_url_raw(rest_url()),
            'nonce' => wp_create_nonce('wp_rest'),
            'adminAjaxUrl' => admin_url('admin-ajax.php'),
            'adminNonce' => wp_create_nonce('vdl_ai_seo_nonce'),
            'settingsUrl' => admin_url('options-general.php?page=vdl-ai-seo'),
            'checkout' => array(
                'baseUrl' => esc_url_raw($settings['base_url']),
                'upgradeUrl' => esc_url_raw($settings['upgrade_url']),
                'siteId' => vdl_ai_seo_get_site_id(),
                'returnUrl' => admin_url('options-general.php?page=vdl-ai-seo'),
            ),
            'meta' => $post_meta,
            'statusChannel' => 'vdl_ai_seo_status',
            'statusStorageKey' => 'vdl_ai_seo_last_status_client',
            'strings' => array(
                'confirmReplace' => __('Replace the existing content?', 'vdl-ai-seo'),
            ),
        )
    );
}

function vdl_ai_seo_register_classic_metabox($post_type = '', $post = null)
{
    if (!is_string($post_type) || $post_type === '') {
        return;
    }
    if (!post_type_supports($post_type, 'editor')) {
        return;
    }
    if (function_exists('use_block_editor_for_post') && $post instanceof WP_Post && use_block_editor_for_post($post)) {
        return;
    }
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if ($screen && method_exists($screen, 'is_block_editor') && $screen->is_block_editor()) {
        return;
    }

    add_meta_box(
        'vdl-ai-seo-metabox',
        __('VDL AI SEO', 'vdl-ai-seo'),
        'vdl_ai_seo_render_classic_metabox',
        $post_type,
        'side',
        'default'
    );
}

function vdl_ai_seo_render_classic_metabox()
{
    echo '<div class="vdl-ai-seo-metabox">';
    echo '<p><label for="vdl-ai-seo-topic"><strong>' . esc_html__('Topic', 'vdl-ai-seo') . '</strong></label>';    
    echo '<input type="text" class="widefat" id="vdl-ai-seo-topic" /></p>';

    echo '<p><label for="vdl-ai-seo-audience"><strong>' . esc_html__('Audience', 'vdl-ai-seo') . '</strong></label>';    
    echo '<input type="text" class="widefat" id="vdl-ai-seo-audience" /></p>';

    echo '<p><label for="vdl-ai-seo-tone"><strong>' . esc_html__('Tone', 'vdl-ai-seo') . '</strong></label>';    
    echo '<input type="text" class="widefat" id="vdl-ai-seo-tone" /></p>';

    echo '<p><label for="vdl-ai-seo-length"><strong>' . esc_html__('Length', 'vdl-ai-seo') . '</strong></label>';    
    echo '<input type="text" class="widefat" id="vdl-ai-seo-length" /></p>';

    echo '<p><label for="vdl-ai-seo-keywords"><strong>' . esc_html__('Keywords', 'vdl-ai-seo') . '</strong></label>';    
    echo '<input type="text" class="widefat" id="vdl-ai-seo-keywords" /></p>';

    echo '<p>';
    echo '<button type="button" class="button button-secondary" id="vdl-ai-seo-generate">' . esc_html__('Generate Outline', 'vdl-ai-seo') . '</button> ';
    echo '<button type="button" class="button" id="vdl-ai-seo-analyze">' . esc_html__('Analyze Draft', 'vdl-ai-seo') . '</button> ';
    echo '<button type="button" class="button button-primary" id="vdl-ai-seo-optimize">' . esc_html__('Optimize Content', 'vdl-ai-seo') . '</button>';
    echo '</p>';

    echo '<div id="vdl-ai-seo-plan-usage" class="vdl-ai-seo-plan-usage">';
    echo '<p><strong>' . esc_html__('Plan & Usage', 'vdl-ai-seo') . '</strong></p>';
    echo '<p class="description"><span class="vdl-ai-seo-label">' . esc_html__('Plan', 'vdl-ai-seo') . ':</span> <span data-vdl-ai-seo-plan>—</span></p>';
    echo '<p class="description" data-vdl-ai-seo-usage-line>—</p>';
    echo '<p class="description"><span class="vdl-ai-seo-label">' . esc_html__('Site ID', 'vdl-ai-seo') . ':</span> <span data-vdl-ai-seo-site-id>—</span></p>';
    echo '</div>';

    echo '<div id="vdl-ai-seo-upgrade-wall" class="notice notice-warning" hidden>';
    echo '<p class="vdl-ai-seo-upgrade-message"></p>';
    echo '<p class="vdl-ai-seo-upgrade-actions">';
    echo '<a class="button button-primary" href="#" target="_blank" rel="noopener" data-vdl-ai-seo-upgrade>' . esc_html__('Upgrade to Pro', 'vdl-ai-seo') . '</a>';
    echo '</p>';
    echo '</div>';
    echo '<div id="vdl-ai-seo-analysis" class="vdl-ai-seo-analysis" hidden>';
    echo '<p><strong id="vdl-ai-seo-analysis-score-label">' . esc_html__('Draft Score', 'vdl-ai-seo') . '</strong> <span id="vdl-ai-seo-analysis-score"></span></p>';
    echo '<p><strong>' . esc_html__('Issues', 'vdl-ai-seo') . '</strong></p>';
    echo '<ul id="vdl-ai-seo-analysis-issues"></ul>';
    echo '</div>';

    echo '<p><label for="vdl-ai-seo-preview"><strong>' . esc_html__('Preview', 'vdl-ai-seo') . '</strong></label>';
    echo '<textarea id="vdl-ai-seo-preview" class="widefat" rows="12" readonly></textarea></p>';

    echo '<p>';
    echo '<button type="button" class="button" id="vdl-ai-seo-insert">' . esc_html__('Insert/Replace', 'vdl-ai-seo') . '</button>';
    echo '</p>';
    echo '</div>';
}
