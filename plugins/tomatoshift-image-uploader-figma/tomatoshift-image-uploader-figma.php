<?php
/**
 * Plugin Name: tomatoSHIFT Image Uploader for Figma
 * Plugin URI: https://tomatoshift.com/tomatoshift-image-uploader-figma/
 * Description: Upload images from Figma to WordPress in one click. No more manual exporting and uploading. Not affiliated with or endorsed by Figma, Inc.
 * Version: 1.2.1
 * Author: tomatoSHIFT
 * Author URI: https://tomatoshift.com
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: tomatoshift-image-uploader-figma
 */

if (!defined('ABSPATH')) {
    exit;
}

// The class name changes with every folder rename on purpose: a new folder means
// WordPress installs this alongside the previous version rather than over it, and a
// shared class name would fatal on activation. Predecessors: Figma_WordPress_Image_Uploader
// (1.0.x), Image_Uploader_For_Figma (1.1.x).
class Tomatoshift_Image_Uploader_Figma {
    const API_NAMESPACE = 'tomatoshift/v1';
    const API_ROUTE = '/upload-images';
    const PLUGIN_VERSION = '1.2.1';
    const DEVELOPER_NAME = 'tomatoSHIFT';
    const COPYRIGHT_YEAR = '2026';
    const OPTION_API_KEY = 'figma2wp_api_key';
    const OPTION_ACTIVATION_REDIRECT = 'fig2wp_activation_redirect';
    const SETTINGS_SLUG = 'tomatoshift-image-uploader-figma';
    const ACTION_GENERATE_KEY = 'fig2wp_generate_api_key';
    const ACTION_DELETE_KEY = 'fig2wp_delete_api_key';
    const MAX_IMAGE_BYTES = 20971520;
    const UPLOAD_QUERY_VAR = 'tomatoshift_upload';

    public function __construct() {
        add_action('rest_api_init', array($this, 'register_routes'));
        add_action('admin_init', array($this, 'maybe_redirect_after_activation'));
        add_action('admin_menu', array($this, 'register_settings_page'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_assets'));
        add_action('admin_notices', array($this, 'maybe_show_missing_key_notice'));
        add_filter('plugin_action_links_' . plugin_basename(__FILE__), array($this, 'add_settings_link'));
        add_filter('rest_pre_serve_request', array($this, 'register_cors_headers'), 10, 4);
        add_filter('query_vars', array($this, 'register_upload_query_var'));
        add_action('template_redirect', array($this, 'maybe_handle_upload_request'));
        add_action('admin_post_' . self::ACTION_GENERATE_KEY, array($this, 'handle_generate_api_key_action'));
        add_action('admin_post_' . self::ACTION_DELETE_KEY, array($this, 'handle_delete_api_key_action'));
    }

    public function register_settings_page() {
        add_options_page(
            __('tomatoSHIFT Image Uploader for Figma', 'tomatoshift-image-uploader-figma'),
            __('tomatoSHIFT Image Uploader for Figma', 'tomatoshift-image-uploader-figma'),
            'manage_options',
            self::SETTINGS_SLUG,
            array($this, 'render_settings_page')
        );
    }

    public function enqueue_admin_assets($hook_suffix) {
        if ('settings_page_' . self::SETTINGS_SLUG !== $hook_suffix) {
            return;
        }

        wp_enqueue_style(
            'fig2wp-admin',
            plugins_url('assets/admin.css', __FILE__),
            array(),
            self::PLUGIN_VERSION
        );

        wp_enqueue_script(
            'fig2wp-admin',
            plugins_url('assets/admin.js', __FILE__),
            array(),
            self::PLUGIN_VERSION,
            true
        );

        wp_localize_script(
            'fig2wp-admin',
            'fig2wpAdmin',
            array(
                'show' => __('Show', 'tomatoshift-image-uploader-figma'),
                'hide' => __('Hide', 'tomatoshift-image-uploader-figma'),
                'showLabel' => __('Show API key', 'tomatoshift-image-uploader-figma'),
                'hideLabel' => __('Hide API key', 'tomatoshift-image-uploader-figma'),
                'confirmDelete' => __('Delete current API key?', 'tomatoshift-image-uploader-figma'),
            )
        );
    }

    public static function on_activate() {
        add_option(self::OPTION_ACTIVATION_REDIRECT, '1', '', false);
    }

    public function maybe_redirect_after_activation() {
        if (!current_user_can('manage_options')) {
            return;
        }

        if ('1' !== get_option(self::OPTION_ACTIVATION_REDIRECT, '')) {
            return;
        }

        delete_option(self::OPTION_ACTIVATION_REDIRECT);

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading core's own activation flag, no state change.
        if (is_network_admin() || isset($_GET['activate-multi'])) {
            return;
        }

        wp_safe_redirect(admin_url('options-general.php?page=' . self::SETTINGS_SLUG));
        exit;
    }

    public function render_settings_page() {
        if (!current_user_can('manage_options')) {
            return;
        }

        $icon_url = plugins_url('assets/fig2wp-logo.jpg', __FILE__);

        echo '<div class="wrap fig2wp-admin-wrap">';
        echo '<div class="fig2wp-surface">';
        echo '<h1 class="fig2wp-title">';
        echo '<img src="' . esc_url($icon_url) . '" alt="" width="32" height="32" class="fig2wp-title-logo" />';
        echo '<span>' . esc_html__('tomatoSHIFT Image Uploader for Figma', 'tomatoshift-image-uploader-figma') . '</span>';
        echo '</h1>';
        $this->render_action_feedback();

        echo '<ol class="fig2wp-steps">';
        echo '<li>' . wp_kses_post(__('Click <strong>Generate API Key</strong>.', 'tomatoshift-image-uploader-figma')) . '</li>';
        echo '<li>' . wp_kses_post(__('Copy the key and paste it into the Figma field <strong>WordPress API Key</strong>.', 'tomatoshift-image-uploader-figma')) . '</li>';
        echo '<li>' . wp_kses_post(__('If the key is exposed, click <strong>Delete API Key</strong> and generate a new one.', 'tomatoshift-image-uploader-figma')) . '</li>';
        echo '</ol>';

        echo '<div class="fig2wp-actions">';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="' . esc_attr(self::ACTION_GENERATE_KEY) . '" />';
        wp_nonce_field(self::ACTION_GENERATE_KEY, 'fig2wp_nonce');
        submit_button(__('Generate API Key', 'tomatoshift-image-uploader-figma'), 'primary', 'submit', false);
        echo '</form>';

        if ('' !== $this->get_configured_api_key()) {
            echo '<form method="post" class="fig2wp-delete-form" action="' . esc_url(admin_url('admin-post.php')) . '">';
            echo '<input type="hidden" name="action" value="' . esc_attr(self::ACTION_DELETE_KEY) . '" />';
            wp_nonce_field(self::ACTION_DELETE_KEY, 'fig2wp_nonce');
            submit_button(__('Delete API Key', 'tomatoshift-image-uploader-figma'), 'delete', 'submit', false);
            echo '</form>';
        }
        echo '</div>';

        $this->render_api_key_field();

        echo '<div class="fig2wp-doc">';
        echo '<span>' . wp_kses_post(sprintf(
            /* translators: %s: link to the plugin documentation. */
            __('Need help? Read the %s.', 'tomatoshift-image-uploader-figma'),
            '<a href="' . esc_url('https://tomatoshift.com/tomatoshift-image-uploader-figma/docs') . '" target="_blank" rel="noopener noreferrer">' . esc_html__('documentation', 'tomatoshift-image-uploader-figma') . '</a>'
        )) . '</span>';
        echo '<div class="fig2wp-meta">© ' . esc_html(self::COPYRIGHT_YEAR) . ' <a href="' . esc_url('https://tomatoshift.com') . '" target="_blank" rel="noopener noreferrer">' . esc_html(self::DEVELOPER_NAME) . '</a> · ' . esc_html(sprintf(
            /* translators: %s: plugin version number. */
            __('Version %s', 'tomatoshift-image-uploader-figma'),
            self::PLUGIN_VERSION
        )) . '</div>';
        echo '</div>';

        echo '</div>';
        echo '</div>';
    }

    public function add_settings_link($links) {
        $settings_link = '<a href="' . esc_url(admin_url('options-general.php?page=' . self::SETTINGS_SLUG)) . '">' . esc_html__('Settings', 'tomatoshift-image-uploader-figma') . '</a>';
        array_unshift($links, $settings_link);
        return $links;
    }

    public function render_api_key_field() {
        $value = $this->get_configured_api_key();
        echo '<div class="fig2wp-api-row">';
        echo '<input id="fig2wp_api_key_field" type="password" class="regular-text fig2wp-api-input" value="' . esc_attr($value) . '" readonly autocomplete="off" />';
        echo '<button type="button" class="button fig2wp-toggle-btn" aria-pressed="false" aria-label="' . esc_attr__('Show API key', 'tomatoshift-image-uploader-figma') . '">' . esc_html__('Show', 'tomatoshift-image-uploader-figma') . '</button>';
        echo '<button type="button" class="button fig2wp-copy-btn">' . esc_html__('Copy', 'tomatoshift-image-uploader-figma') . '</button>';
        echo '</div>';
        echo '<div class="fig2wp-help">';
        echo '<span aria-hidden="true" class="fig2wp-help-icon">i</span>';
        echo '<a href="' . esc_url('https://tomatoshift.com/tomatoshift-image-uploader-figma/docs#install-figma') . '" target="_blank" rel="noopener noreferrer">' . esc_html__('How to install Figma Plugin and paste this API Key', 'tomatoshift-image-uploader-figma') . '</a>';
        echo '</div>';
    }

    public function handle_generate_api_key_action() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Forbidden', 'tomatoshift-image-uploader-figma'));
        }

        check_admin_referer(self::ACTION_GENERATE_KEY, 'fig2wp_nonce');

        update_option(self::OPTION_API_KEY, $this->generate_api_key(), false);

        wp_safe_redirect($this->settings_page_url('generated'));
        exit;
    }

    public function handle_delete_api_key_action() {
        if (!current_user_can('manage_options')) {
            wp_die('Forbidden');
        }

        check_admin_referer(self::ACTION_DELETE_KEY, 'fig2wp_nonce');

        delete_option(self::OPTION_API_KEY);

        wp_safe_redirect($this->settings_page_url('deleted'));
        exit;
    }

    private function settings_page_url($notice = '') {
        $url = admin_url('options-general.php?page=' . self::SETTINGS_SLUG);
        if ('' !== $notice) {
            $url = add_query_arg('fig2wp_notice', $notice, $url);
        }
        return $url;
    }

    private function render_action_feedback() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice flag set by our own post-redirect, output is escaped below.
        $notice = isset($_GET['fig2wp_notice']) ? sanitize_text_field((string) wp_unslash($_GET['fig2wp_notice'])) : '';

        if ('generated' === $notice) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('API key generated successfully.', 'tomatoshift-image-uploader-figma') . '</p></div>';
            return;
        }

        if ('deleted' === $notice) {
            echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__('API key deleted. Generate a new key before uploading.', 'tomatoshift-image-uploader-figma') . '</p></div>';
        }
    }

    private function generate_api_key() {
        try {
            return 'fig2wp_' . bin2hex(random_bytes(24));
        } catch (Exception $error) {
            return 'fig2wp_' . wp_generate_password(48, false, false);
        }
    }

    private function get_configured_api_key() {
        $key = get_option(self::OPTION_API_KEY, '');
        return is_string($key) ? trim($key) : '';
    }

    public function register_routes() {
        register_rest_route(
            self::API_NAMESPACE,
            self::API_ROUTE,
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array($this, 'handle_upload_images'),
                'permission_callback' => array($this, 'authorize_request'),
            )
        );
    }

    public function register_cors_headers($served, $result, $request, $server) {
        if (!$request instanceof WP_REST_Request) {
            return $served;
        }

        $route = (string) $request->get_route();
        $target_route = '/' . self::API_NAMESPACE . self::API_ROUTE;
        if ($route !== $target_route) {
            return $served;
        }

        $this->emit_cors_headers();

        if ('OPTIONS' === $request->get_method()) {
            status_header(200);
            return true;
        }

        return $served;
    }

    /**
     * Only the Figma plugin may call this endpoint from a browser. Figma runs plugin
     * UIs in a sandboxed iframe, so the real-world Origin is the literal string "null";
     * the figma.com entries cover a non-sandboxed iframe. Anything else gets no
     * Access-Control-Allow-Origin header and is blocked by the browser. Requests
     * without an Origin (server to server) are unaffected — CORS does not apply there.
     */
    public function is_allowed_origin($origin) {
        $allowed = apply_filters('fig2wp_allowed_origins', array(
            'null',
            'https://www.figma.com',
            'https://figma.com',
        ));

        return in_array(strtolower(trim((string) $origin)), array_map('strtolower', (array) $allowed), true);
    }

    private function emit_cors_headers() {
        header('Vary: Origin');

        if (!isset($_SERVER['HTTP_ORIGIN'])) {
            return;
        }

        $origin = sanitize_text_field(wp_unslash($_SERVER['HTTP_ORIGIN']));

        if (!$this->is_allowed_origin($origin)) {
            return;
        }

        header('Access-Control-Allow-Origin: ' . $origin);
        header('Access-Control-Allow-Methods: POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, X-API-Key');
        header('Access-Control-Max-Age: 600');
    }

    public function register_upload_query_var($vars) {
        $vars[] = self::UPLOAD_QUERY_VAR;
        return $vars;
    }

    /**
     * Front-end upload endpoint reached via ?tomatoshift_upload=1 (any permalink
     * structure, no /wp-json/ path). Some hosts' anti-bot layers (e.g. SiteGround
     * Anti-Bot AI) challenge /wp-json/ requests before they reach PHP; a plain
     * query-var URL on the homepage slips past those path-based rules. Delegates
     * to the same auth + import logic as the REST route.
     */
    public function maybe_handle_upload_request() {
        if ('' === (string) get_query_var(self::UPLOAD_QUERY_VAR)) {
            return;
        }

        $this->emit_cors_headers();

        $method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper(sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD']))) : 'GET';

        if ('OPTIONS' === $method) {
            status_header(200);
            exit;
        }

        if ('POST' !== $method) {
            $this->send_json_and_exit(405, array('error' => __('Method not allowed. Use POST.', 'tomatoshift-image-uploader-figma')));
        }

        $request = new WP_REST_Request('POST', '/' . self::API_NAMESPACE . self::API_ROUTE);
        $request->set_header('Content-Type', 'application/json');
        $request->set_header('X-API-Key', isset($_SERVER['HTTP_X_API_KEY']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_X_API_KEY'])) : '');
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading the raw request body; php://input is a stream, not a file, and this is what WP_REST_Server::get_raw_data() does too.
        $request->set_body(file_get_contents('php://input'));

        $authorized = $this->authorize_request($request);
        if (is_wp_error($authorized)) {
            $this->send_json_and_exit($this->error_status($authorized, 403), array('error' => $authorized->get_error_message()));
        }

        $response = $this->handle_upload_images($request);

        if (is_wp_error($response)) {
            $this->send_json_and_exit($this->error_status($response, 400), array('error' => $response->get_error_message()));
        }

        if ($response instanceof WP_REST_Response) {
            $this->send_json_and_exit($response->get_status(), $response->get_data());
        }

        $this->send_json_and_exit(200, $response);
    }

    private function error_status($error, $default) {
        $data = $error->get_error_data();
        return is_array($data) && isset($data['status']) ? (int) $data['status'] : (int) $default;
    }

    private function send_json_and_exit($status, $data) {
        nocache_headers();
        status_header((int) $status);
        header('Content-Type: application/json; charset=utf-8');
        echo wp_json_encode($data);
        exit;
    }

    public function authorize_request(WP_REST_Request $request) {
        // Allow CORS preflight checks without API key validation.
        if ('OPTIONS' === $request->get_method()) {
            return true;
        }

        $configured_key = $this->get_configured_api_key();

        if ('' === $configured_key) {
            return new WP_Error(
                'figma2wp_missing_api_key_config',
                __('Missing API key configuration. Set it in Settings > tomatoSHIFT Image Uploader for Figma.', 'tomatoshift-image-uploader-figma'),
                array('status' => 500)
            );
        }

        $provided_key = (string) $request->get_header('X-API-Key');

        if (empty($provided_key) || !hash_equals($configured_key, $provided_key)) {
            return new WP_Error(
                'figma2wp_unauthorized',
                __('Unauthorized: invalid or missing X-API-Key.', 'tomatoshift-image-uploader-figma'),
                array('status' => 401)
            );
        }

        return true;
    }

    public function handle_upload_images(WP_REST_Request $request) {
        $payload = $request->get_json_params();

        if (!is_array($payload)) {
            return new WP_Error('figma2wp_invalid_json', __('Invalid JSON body.', 'tomatoshift-image-uploader-figma'), array('status' => 400));
        }

        $images = isset($payload['images']) && is_array($payload['images']) ? $payload['images'] : array();

        if (empty($images)) {
            return new WP_Error('figma2wp_missing_images', __('Missing required field: images', 'tomatoshift-image-uploader-figma'), array('status' => 400));
        }

        $uploaded_images = array();
        $failed_images = array();

        foreach ($images as $index => $image_item) {
            $result = $this->import_image_item($image_item, $index + 1);
            if (is_wp_error($result)) {
                $failed_images[] = array(
                    'index' => $index,
                    'figma_node_id' => isset($image_item['figma_node_id']) ? sanitize_text_field((string) $image_item['figma_node_id']) : '',
                    'title' => isset($image_item['title']) ? sanitize_text_field((string) $image_item['title']) : '',
                    'error' => $result->get_error_message(),
                );
                continue;
            }

            $uploaded_images[] = $result;
        }

        return rest_ensure_response(
            array(
                'success' => true,
                'total_received' => count($images),
                'uploaded_count' => count($uploaded_images),
                'failed_count' => count($failed_images),
                'uploaded_images' => $uploaded_images,
                'failed_images' => $failed_images,
            )
        );
    }

    private function import_image_item($image_item, $sequence) {
        if (!is_array($image_item)) {
            return new WP_Error('figma2wp_invalid_image_item', __('Image item must be an object.', 'tomatoshift-image-uploader-figma'));
        }

        $figma_node_id = isset($image_item['figma_node_id']) ? sanitize_text_field((string) $image_item['figma_node_id']) : '';
        $base64_data = isset($image_item['base64_data']) ? (string) $image_item['base64_data'] : '';

        if ('' === $figma_node_id || '' === $base64_data) {
            return new WP_Error('figma2wp_image_missing_fields', __('Each image must contain figma_node_id and base64_data.', 'tomatoshift-image-uploader-figma'));
        }

        $title_raw = isset($image_item['title']) ? (string) $image_item['title'] : '';
        $title = sanitize_text_field($title_raw);
        if ('' === $title) {
            $title = sprintf('image-%d', (int) $sequence);
        }

        $alt_text_raw = isset($image_item['alt_text']) ? (string) $image_item['alt_text'] : $title;
        $alt_text = sanitize_text_field($alt_text_raw);

        $file_name_raw = isset($image_item['file_name']) ? (string) $image_item['file_name'] : '';

        $decoded = $this->decode_base64_image($base64_data);
        if (is_wp_error($decoded)) {
            return $decoded;
        }

        $default_extension = $this->extension_from_mime($decoded['mime']);
        $file_name = $this->sanitize_file_name_with_default(
            $file_name_raw,
            $title . '.' . $default_extension,
            $default_extension
        );
        $decoded['filename'] = $file_name;

        $attachment_id = $this->upload_binary_image_to_media_library($decoded, $title);
        if (is_wp_error($attachment_id)) {
            return $attachment_id;
        }

        update_post_meta($attachment_id, '_figma_node_id', $figma_node_id);
        update_post_meta($attachment_id, '_wp_attachment_image_alt', $alt_text);

        wp_update_post(array(
            'ID' => $attachment_id,
            'post_title' => $title,
        ));

        return array(
            'figma_node_id' => $figma_node_id,
            'attachment_id' => (int) $attachment_id,
            'title' => $title,
            'alt_text' => $alt_text,
            'url' => wp_get_attachment_url($attachment_id),
        );
    }

    private function sanitize_file_name_with_default($file_name, $fallback, $forced_extension = '') {
        $sanitized = $this->light_sanitize_file_name((string) $file_name);
        if ('' === $sanitized) {
            $sanitized = $this->light_sanitize_file_name((string) $fallback);
        }

        $forced_extension = strtolower(trim((string) $forced_extension));
        if ('' !== $forced_extension) {
            $base = pathinfo($sanitized, PATHINFO_FILENAME);
            if ('' === $base) {
                $base = pathinfo((string) $fallback, PATHINFO_FILENAME);
            }
            if ('' === $base) {
                $base = 'image';
            }
            $sanitized = $this->light_sanitize_file_name($base . '.' . $forced_extension);
        } elseif ('' === pathinfo($sanitized, PATHINFO_EXTENSION)) {
            $sanitized .= '.webp';
        }

        return $sanitized;
    }

    /**
     * Use WordPress core sanitizer to keep filenames safe and predictable.
     */
    private function light_sanitize_file_name($file_name) {
        return sanitize_file_name((string) $file_name);
    }

    private function extension_from_mime($mime) {
        $normalized = strtolower(trim((string) $mime));
        if ('image/png' === $normalized) {
            return 'png';
        }
        if ('image/jpeg' === $normalized || 'image/jpg' === $normalized) {
            return 'jpg';
        }
        return 'webp';
    }

    private function upload_binary_image_to_media_library($decoded, $title, $post_id = 0) {
        $max_bytes = $this->get_max_image_bytes();
        $binary_size = strlen($decoded['binary']);
        if ($binary_size > $max_bytes) {
            return new WP_Error('figma2wp_image_too_large', __('Image exceeds maximum allowed size.', 'tomatoshift-image-uploader-figma'));
        }

        $tmp_file = wp_tempnam($decoded['filename']);
        if (!$tmp_file) {
            return new WP_Error('figma2wp_temp_file_failed', __('Unable to create temporary file.', 'tomatoshift-image-uploader-figma'));
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- wp_handle_sideload() needs a real local temp file; WP_Filesystem's remote transports would not produce one. Core's download_url() writes its temp file the same way.
        $bytes_written = file_put_contents($tmp_file, $decoded['binary']);
        if (false === $bytes_written) {
            wp_delete_file($tmp_file);
            return new WP_Error('figma2wp_write_failed', __('Unable to write image data to temporary file.', 'tomatoshift-image-uploader-figma'));
        }

        $file_array = array(
            'name' => $decoded['filename'],
            'tmp_name' => $tmp_file,
            'error' => 0,
            'size' => $binary_size,
        );

        if (!function_exists('wp_handle_sideload')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        $sideload = wp_handle_sideload(
            $file_array,
            array(
                'test_form' => false,
                'mimes' => $this->get_allowed_mimes(),
            )
        );

        if (!empty($sideload['error'])) {
            wp_delete_file($tmp_file);
            return new WP_Error('figma2wp_sideload_failed', $sideload['error']);
        }

        $attachment = array(
            'post_title'     => sanitize_text_field((string) $title),
            'post_mime_type' => $sideload['type'],
            'post_status'    => 'inherit',
            'post_content'   => '',
        );

        $attachment_id = wp_insert_attachment($attachment, $sideload['file'], (int) $post_id);
        if (is_wp_error($attachment_id)) {
            wp_delete_file($sideload['file']);
            return $attachment_id;
        }

        if (!function_exists('wp_generate_attachment_metadata')) {
            require_once ABSPATH . 'wp-admin/includes/image.php';
        }

        $metadata = wp_generate_attachment_metadata($attachment_id, $sideload['file']);
        wp_update_attachment_metadata($attachment_id, $metadata);

        return (int) $attachment_id;
    }

    private function decode_base64_image($raw_data) {
        $mime = 'image/webp';
        $base64 = (string) $raw_data;

        if (preg_match('/^data:(image\/[a-zA-Z0-9.+-]+);base64,(.*)$/', $base64, $matches)) {
            $mime = strtolower($matches[1]);
            $base64 = $matches[2];
        }

        $binary = base64_decode($base64, true);
        if (false === $binary || '' === $binary) {
            return new WP_Error('figma2wp_invalid_base64', __('Invalid base64_data for image.', 'tomatoshift-image-uploader-figma'));
        }

        return array(
            'binary' => $binary,
            'mime' => $mime,
            'filename' => '',
        );
    }

    private function get_allowed_mimes() {
        $mimes = array(
            'jpg|jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
        );

        return apply_filters('fig2wp_allowed_mimes', $mimes);
    }

    private function get_max_image_bytes() {
        return (int) apply_filters('fig2wp_max_image_bytes', self::MAX_IMAGE_BYTES);
    }

    public function maybe_show_missing_key_notice() {
        if (!current_user_can('manage_options')) {
            return;
        }

        if ('' !== $this->get_configured_api_key()) {
            return;
        }

        $settings_url = admin_url('options-general.php?page=' . self::SETTINGS_SLUG);

        echo '<div class="notice notice-warning"><p>';
        echo wp_kses_post(
            sprintf(
                /* translators: %s: URL of the plugin settings page. */
                __('tomatoSHIFT Image Uploader for Figma: please set API key in <a href="%s">Settings &gt; tomatoSHIFT Image Uploader for Figma</a>.', 'tomatoshift-image-uploader-figma'),
                esc_url($settings_url)
            )
        );
        echo '</p></div>';
    }
}

register_activation_hook(__FILE__, array('Tomatoshift_Image_Uploader_Figma', 'on_activate'));
new Tomatoshift_Image_Uploader_Figma();
