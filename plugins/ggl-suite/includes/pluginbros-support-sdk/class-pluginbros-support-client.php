<?php
namespace PluginBros\Support_SDK;

defined('ABSPATH') || exit;

final class Client {
    /** @var string */
    private $base_url;

    /** @var string */
    private $allowed_host;

    /** @var string */
    private $product;

    /** @var string */
    private $edition;

    /** @var string */
    private $plugin_version;

    /** @var Store */
    private $store;

    /** @var callable|null */
    private $transport;

    public function __construct(
        string $base_url,
        string $allowed_host,
        string $product,
        string $edition,
        string $plugin_version,
        Store $store,
        $transport = null
    ) {
        $this->base_url = rtrim($base_url, '/');
        $this->allowed_host = strtolower($allowed_host);
        $this->product = sanitize_key($product);
        $this->edition = sanitize_key($edition);
        $this->plugin_version = sanitize_text_field($plugin_version);
        $this->store = $store;
        $this->transport = is_callable($transport) ? $transport : null;
    }

    /**
     * @return array|\WP_Error
     */
    public function config() {
        return $this->request('GET', '/config');
    }

    /**
     * @return array|\WP_Error
     */
    public function request_otp(string $email, string $name) {
        return $this->request('POST', '/auth/request-otp', [
            'email' => sanitize_email($email),
            'name' => sanitize_text_field($name),
            'product' => $this->product,
            'installation_id' => $this->store->installation_id(),
        ]);
    }

    /**
     * @return array|\WP_Error
     */
    public function verify_otp(string $email, string $code, string $name = '') {
        $response = $this->request('POST', '/auth/verify-otp', [
            'email' => sanitize_email($email),
            'code' => preg_replace('/\D+/', '', $code),
            'product' => $this->product,
            'installation_id' => $this->store->installation_id(),
        ]);
        if (is_wp_error($response)) {
            return $response;
        }
        $saved = $this->store->save_token_pair($response, $email, $name);
        return is_wp_error($saved) ? $saved : $response;
    }

    /**
     * @return array|\WP_Error
     */
    public function authenticate_license(string $license_key, string $email = '', string $name = '') {
        $response = $this->request('POST', '/auth/license', [
            'license_key' => trim($license_key),
            'email' => sanitize_email($email),
            'name' => sanitize_text_field($name),
            'product' => $this->product,
            'installation_id' => $this->store->installation_id(),
            'site_url' => home_url('/'),
        ]);
        $license_key = '';
        if (is_wp_error($response)) {
            return $response;
        }
        $saved = $this->store->save_token_pair($response, $email, $name);
        return is_wp_error($saved) ? $saved : $response;
    }

    /**
     * @return array|\WP_Error
     */
    public function me() {
        return $this->request('GET', '/me', null, true);
    }

    /**
     * @return array|\WP_Error
     */
    public function revoke() {
        return $this->request('POST', '/auth/revoke', [], true);
    }

    /**
     * @return array|\WP_Error
     */
    public function list_tickets(int $page = 1, int $per_page = 10) {
        $path = '/tickets?' . http_build_query([
            'page' => max(1, $page),
            'per_page' => min(20, max(1, $per_page)),
        ], '', '&', PHP_QUERY_RFC3986);
        return $this->request('GET', $path, null, true);
    }

    /**
     * @return array|\WP_Error
     */
    public function get_ticket(string $ticket_id) {
        if (!$this->is_uuid($ticket_id)) {
            return $this->invalid_ticket_error();
        }
        return $this->request('GET', '/tickets/' . rawurlencode($ticket_id), null, true);
    }

    /**
     * @return array|\WP_Error
     */
    public function get_threads(string $ticket_id, int $page = 1, int $per_page = 50) {
        if (!$this->is_uuid($ticket_id)) {
            return $this->invalid_ticket_error();
        }
        $path = '/tickets/' . rawurlencode($ticket_id) . '/threads?' . http_build_query([
            'page' => max(1, $page),
            'per_page' => min(100, max(1, $per_page)),
        ], '', '&', PHP_QUERY_RFC3986);
        return $this->request('GET', $path, null, true);
    }

    /**
     * @return array|\WP_Error
     */
    public function create_ticket(
        string $client_request_id,
        string $subject,
        string $description,
        array $attachment_ids = [],
        bool $include_diagnostics = false,
        string $diagnostics = ''
    ) {
        return $this->request('POST', '/tickets', [
            'client_request_id' => sanitize_text_field($client_request_id),
            'subject' => sanitize_text_field($subject),
            'description' => $description,
            'edition' => $this->edition,
            'plugin_version' => $this->plugin_version,
            'site_url' => home_url('/'),
            'include_diagnostics' => $include_diagnostics,
            'diagnostics' => $include_diagnostics ? $diagnostics : '',
            'attachment_ids' => array_values(array_slice(array_map('sanitize_text_field', $attachment_ids), 0, 5)),
        ], true);
    }

    /**
     * @return array|\WP_Error
     */
    public function add_reply(string $ticket_id, string $body, array $attachment_ids = []) {
        if (!$this->is_uuid($ticket_id)) {
            return $this->invalid_ticket_error();
        }
        return $this->request('POST', '/tickets/' . rawurlencode($ticket_id) . '/replies', [
            'body' => $body,
            'attachment_ids' => array_values(array_slice(array_map('sanitize_text_field', $attachment_ids), 0, 5)),
        ], true);
    }

    /**
     * @return array|\WP_Error
     */
    public function upload_attachment(array $file) {
        if (
            empty($file['tmp_name']) ||
            empty($file['name']) ||
            !isset($file['error']) ||
            (int)$file['error'] !== UPLOAD_ERR_OK ||
            !is_uploaded_file($file['tmp_name'])
        ) {
            return new \WP_Error('pluginbros_support_invalid_upload', __('The selected support attachment could not be read.', 'ggl-suite'));
        }
        $size = isset($file['size']) ? absint($file['size']) : 0;
        if ($size < 1 || $size > 20 * MB_IN_BYTES) {
            return new \WP_Error('pluginbros_support_upload_size', __('Support attachments must be between 1 byte and 20 MB.', 'ggl-suite'));
        }

        $contents = file_get_contents($file['tmp_name']);
        if (!is_string($contents) || strlen($contents) !== $size) {
            return new \WP_Error('pluginbros_support_upload_read_failed', __('The selected support attachment could not be read completely.', 'ggl-suite'));
        }
        $filename = sanitize_file_name($file['name']);
        $check = wp_check_filetype_and_ext($file['tmp_name'], $filename);
        $mime_type = !empty($check['type']) ? sanitize_mime_type($check['type']) : 'application/octet-stream';
        return $this->request_multipart('/attachments', $filename, $mime_type, $contents);
    }

    /**
     * @return array|\WP_Error
     */
    private function request(
        string $method,
        string $path,
        $body = null,
        bool $authenticated = false,
        bool $retry_auth = true
    ) {
        $url = $this->build_url($path);
        if (is_wp_error($url)) {
            return $url;
        }

        $headers = [
            'Accept' => 'application/json',
            'User-Agent' => 'PluginBros-' . $this->product . '/' . $this->plugin_version,
        ];
        if ($authenticated) {
            $token = $this->access_token();
            if (is_wp_error($token)) {
                return $token;
            }
            $headers['Authorization'] = 'Bearer ' . $token;
        }

        $args = [
            'method' => strtoupper($method),
            'headers' => $headers,
            'timeout' => 15,
            'redirection' => 0,
            'sslverify' => true,
            'reject_unsafe_urls' => true,
            'limit_response_size' => 2 * MB_IN_BYTES,
        ];
        if ($body !== null) {
            $json = wp_json_encode($body);
            if (!is_string($json)) {
                return new \WP_Error('pluginbros_support_encode_failed', __('The support request could not be prepared.', 'ggl-suite'));
            }
            $args['headers']['Content-Type'] = 'application/json';
            $args['body'] = $json;
            $args['data_format'] = 'body';
        }

        $result = $this->dispatch($url, $args);
        if ($authenticated && $retry_auth && is_wp_error($result) && $this->error_status($result) === 401) {
            $refreshed = $this->refresh_access_token(true);
            if (is_wp_error($refreshed)) {
                return $refreshed;
            }
            return $this->request($method, $path, $body, true, false);
        }
        return $result;
    }

    /**
     * @return array|\WP_Error
     */
    private function request_multipart(string $path, string $filename, string $mime_type, string $contents) {
        $url = $this->build_url($path);
        if (is_wp_error($url)) {
            return $url;
        }
        $token = $this->access_token();
        if (is_wp_error($token)) {
            return $token;
        }
        try {
            $boundary = '----PluginBrosSupport' . bin2hex(random_bytes(12));
        } catch (\Throwable $error) {
            return new \WP_Error('pluginbros_support_upload_prepare_failed', __('The support attachment could not be prepared.', 'ggl-suite'));
        }
        $separator = "\r\n";
        $body = '--' . $boundary . $separator;
        $body .= 'Content-Disposition: form-data; name="file"; filename="' . str_replace(['"', "\r", "\n"], '', $filename) . '"' . $separator;
        $body .= 'Content-Type: ' . str_replace(["\r", "\n"], '', $mime_type) . $separator . $separator;
        $body .= $contents . $separator . '--' . $boundary . '--' . $separator;
        unset($contents);

        $args = [
            'method' => 'POST',
            'headers' => [
                'Accept' => 'application/json',
                'Authorization' => 'Bearer ' . $token,
                'Content-Type' => 'multipart/form-data; boundary=' . $boundary,
                'User-Agent' => 'PluginBros-' . $this->product . '/' . $this->plugin_version,
            ],
            'body' => $body,
            'data_format' => 'body',
            'timeout' => 30,
            'redirection' => 0,
            'sslverify' => true,
            'reject_unsafe_urls' => true,
            'limit_response_size' => 2 * MB_IN_BYTES,
        ];
        $result = $this->dispatch($url, $args);
        if (is_wp_error($result) && $this->error_status($result) === 401) {
            $refreshed = $this->refresh_access_token(true);
            if (is_wp_error($refreshed)) {
                return $refreshed;
            }
            return new \WP_Error('pluginbros_support_upload_retry_required', __('Authentication was refreshed. Select the attachment again and retry.', 'ggl-suite'));
        }
        return $result;
    }

    /**
     * @return string|\WP_Error
     */
    private function access_token() {
        $credentials = $this->store->credentials();
        if (is_wp_error($credentials)) {
            return $credentials;
        }
        if (
            !empty($credentials['access_token']) &&
            (int)($credentials['access_expires_at'] ?? 0) > time() + 30
        ) {
            return (string)$credentials['access_token'];
        }
        return $this->refresh_access_token();
    }

    /**
     * @return string|\WP_Error
     */
    private function refresh_access_token(bool $force = false) {
        $credentials = $this->store->credentials();
        if (is_wp_error($credentials)) {
            return $credentials;
        }
        if (
            !$force &&
            !empty($credentials['access_token']) &&
            (int)($credentials['access_expires_at'] ?? 0) > time() + 30
        ) {
            return (string)$credentials['access_token'];
        }
        if (
            empty($credentials['refresh_token']) ||
            (int)($credentials['refresh_expires_at'] ?? 0) <= time()
        ) {
            $this->store->clear_credentials();
            return new \WP_Error('pluginbros_support_auth_required', __('Verify your support email again to continue.', 'ggl-suite'), ['status' => 401]);
        }

        if (!$this->store->acquire_refresh_lock()) {
            usleep(250000);
            $new_credentials = $this->store->credentials();
            if (
                is_array($new_credentials) &&
                !empty($new_credentials['access_token']) &&
                (int)($new_credentials['access_expires_at'] ?? 0) > time() + 30
            ) {
                return (string)$new_credentials['access_token'];
            }
            return new \WP_Error('pluginbros_support_refresh_busy', __('Support authentication is already being refreshed. Try again in a moment.', 'ggl-suite'));
        }

        try {
            $response = $this->request('POST', '/auth/refresh', [
                'refresh_token' => (string)$credentials['refresh_token'],
                'installation_id' => $this->store->installation_id(),
            ]);
            if (is_wp_error($response)) {
                if ($this->error_status($response) === 401) {
                    $this->store->clear_credentials();
                }
                return $response;
            }
            $saved = $this->store->save_token_pair($response);
            if (is_wp_error($saved)) {
                return $saved;
            }
            $updated = $this->store->credentials();
            return is_array($updated) && !empty($updated['access_token'])
                ? (string)$updated['access_token']
                : new \WP_Error('pluginbros_support_refresh_failed', __('Support authentication could not be refreshed.', 'ggl-suite'));
        } finally {
            $this->store->release_refresh_lock();
        }
    }

    /**
     * @return array|\WP_Error
     */
    private function dispatch(string $url, array $args) {
        $response = $this->transport
            ? call_user_func($this->transport, $url, $args)
            : wp_safe_remote_request($url, $args);
        if (is_wp_error($response)) {
            return new \WP_Error('pluginbros_support_unavailable', __('The PluginBros support service could not be reached. Try again later.', 'ggl-suite'));
        }

        $status = (int)wp_remote_retrieve_response_code($response);
        $body = (string)wp_remote_retrieve_body($response);
        if (strlen($body) > 2 * MB_IN_BYTES) {
            return new \WP_Error('pluginbros_support_response_too_large', __('The support service returned an unexpectedly large response.', 'ggl-suite'));
        }
        $data = $body === '' ? [] : json_decode($body, true);
        if ($body !== '' && !is_array($data)) {
            return new \WP_Error('pluginbros_support_response_invalid', __('The support service returned an invalid response.', 'ggl-suite'), ['status' => $status]);
        }
        if ($status < 200 || $status >= 300) {
            $code = !empty($data['code']) ? sanitize_key($data['code']) : 'pluginbros_support_request_failed';
            $message = !empty($data['message'])
                ? sanitize_text_field($data['message'])
                : __('The support service rejected the request.', 'ggl-suite');
            $remote_data = !empty($data['data']) && is_array($data['data']) ? $data['data'] : [];
            return new \WP_Error($code, $message, [
                'status' => $status,
                'retry_after' => absint($remote_data['retry_after'] ?? $remote_data['retry_after_seconds'] ?? 0),
            ]);
        }
        return $data;
    }

    /**
     * @return string|\WP_Error
     */
    private function build_url(string $path) {
        if ($path === '' || $path[0] !== '/' || strpos($path, '..') !== false || strpos($path, '#') !== false) {
            return new \WP_Error('pluginbros_support_path_invalid', __('The support API path is invalid.', 'ggl-suite'));
        }
        $url = $this->base_url . $path;
        $parts = wp_parse_url($url);
        $base_parts = wp_parse_url($this->base_url);
        if (
            !is_array($parts) ||
            !is_array($base_parts) ||
            strtolower((string)($parts['scheme'] ?? '')) !== 'https' ||
            strtolower((string)($parts['host'] ?? '')) !== $this->allowed_host ||
            strtolower((string)($base_parts['host'] ?? '')) !== $this->allowed_host ||
            !empty($parts['user']) ||
            !empty($parts['pass']) ||
            (isset($parts['port']) && (int)$parts['port'] !== 443) ||
            strpos((string)($parts['path'] ?? ''), (string)($base_parts['path'] ?? '')) !== 0
        ) {
            return new \WP_Error('pluginbros_support_endpoint_invalid', __('The configured support endpoint failed its security check.', 'ggl-suite'));
        }
        return $url;
    }

    private function error_status(\WP_Error $error): int {
        $data = $error->get_error_data();
        return is_array($data) ? absint($data['status'] ?? 0) : 0;
    }

    private function is_uuid(string $value): bool {
        return (bool)preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i', $value);
    }

    private function invalid_ticket_error(): \WP_Error {
        return new \WP_Error('pluginbros_support_ticket_invalid', __('The support ticket reference is invalid.', 'ggl-suite'));
    }
}
