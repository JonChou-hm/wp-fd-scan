<?php
namespace PluginBros\Support_SDK;

defined('ABSPATH') || exit;

final class Store {
    /** @var string */
    private $option_name;

    /** @var Crypto */
    private $crypto;

    public function __construct(string $option_name) {
        $this->option_name = $option_name;
        $this->crypto = new Crypto($option_name);
    }

    public function installation_id(): string {
        $state = $this->state();
        $installation_id = isset($state['installation_id']) ? (string)$state['installation_id'] : '';
        if (!$this->is_uuid($installation_id)) {
            $installation_id = wp_generate_uuid4();
            $state['installation_id'] = $installation_id;
            $this->write_state($state);
        }
        return $installation_id;
    }

    /**
     * @return array|\WP_Error
     */
    public function credentials() {
        $state = $this->state();
        if (empty($state['credentials']) || !is_string($state['credentials'])) {
            return [];
        }

        $json = $this->crypto->decrypt($state['credentials']);
        if (is_wp_error($json)) {
            return $json;
        }
        $credentials = json_decode($json, true);
        return is_array($credentials)
            ? $credentials
            : new \WP_Error('pluginbros_support_credentials_invalid', __('Stored support credentials are invalid. Disconnect and verify your email again.', 'ggl-suite'));
    }

    /**
     * @return true|\WP_Error
     */
    public function save_token_pair(array $response, string $fallback_email = '', string $fallback_name = '') {
        foreach (['access_token', 'refresh_token', 'expires_in', 'refresh_expires_in'] as $required) {
            if (!isset($response[$required]) || $response[$required] === '') {
                return new \WP_Error('pluginbros_support_token_response_invalid', __('The support service returned an incomplete authentication response.', 'ggl-suite'));
            }
        }

        $current = $this->credentials();
        if (is_wp_error($current)) {
            $current = [];
        }
        $identity = !empty($response['identity']) && is_array($response['identity']) ? $response['identity'] : [];
        $email = sanitize_email(isset($identity['email']) ? $identity['email'] : ($current['email'] ?? $fallback_email));
        $name = sanitize_text_field(isset($identity['name']) ? $identity['name'] : ($current['name'] ?? $fallback_name));
        $now = time();
        $credentials = [
            'access_token' => (string)$response['access_token'],
            'access_expires_at' => $now + max(1, absint($response['expires_in'])),
            'refresh_token' => (string)$response['refresh_token'],
            'refresh_expires_at' => $now + max(1, absint($response['refresh_expires_in'])),
            'email' => $email,
            'name' => $name,
        ];

        $encrypted = $this->crypto->encrypt((string)wp_json_encode($credentials));
        if (is_wp_error($encrypted)) {
            return $encrypted;
        }
        $state = $this->state();
        $state['installation_id'] = $this->installation_id();
        $state['credentials'] = $encrypted;
        unset($state['pending_identity']);
        $this->write_state($state);
        return true;
    }

    /**
     * @return true|\WP_Error
     */
    public function save_pending_identity(string $email, string $name, int $expires_in) {
        $payload = [
            'email' => sanitize_email($email),
            'name' => sanitize_text_field($name),
            'expires_at' => time() + max(60, $expires_in),
        ];
        $encrypted = $this->crypto->encrypt((string)wp_json_encode($payload));
        if (is_wp_error($encrypted)) {
            return $encrypted;
        }
        $state = $this->state();
        $state['installation_id'] = $this->installation_id();
        $state['pending_identity'] = $encrypted;
        $this->write_state($state);
        return true;
    }

    /**
     * @return array|\WP_Error
     */
    public function pending_identity() {
        $state = $this->state();
        if (empty($state['pending_identity']) || !is_string($state['pending_identity'])) {
            return [];
        }
        $json = $this->crypto->decrypt($state['pending_identity']);
        if (is_wp_error($json)) {
            return $json;
        }
        $pending = json_decode($json, true);
        if (!is_array($pending) || empty($pending['email']) || (int)($pending['expires_at'] ?? 0) < time()) {
            $this->clear_pending_identity();
            return [];
        }
        return $pending;
    }

    public function clear_pending_identity(): void {
        $state = $this->state();
        unset($state['pending_identity']);
        $this->write_state($state);
    }

    public function clear_credentials(): void {
        $state = $this->state();
        unset($state['credentials'], $state['pending_identity']);
        $this->write_state($state);
    }

    public function erase(): void {
        delete_option($this->option_name);
        delete_option($this->lock_option_name());
    }

    public function acquire_refresh_lock(): bool {
        $key = $this->lock_option_name();
        if (add_option($key, time(), '', 'no')) {
            return true;
        }
        $locked_at = (int)get_option($key, 0);
        if ($locked_at > 0 && $locked_at < time() - 30) {
            delete_option($key);
            return (bool)add_option($key, time(), '', 'no');
        }
        return false;
    }

    public function release_refresh_lock(): void {
        delete_option($this->lock_option_name());
    }

    private function state(): array {
        $state = get_option($this->option_name, []);
        return is_array($state) ? $state : [];
    }

    private function write_state(array $state): void {
        $state['version'] = 1;
        if (get_option($this->option_name, null) === null) {
            add_option($this->option_name, $state, '', 'no');
            return;
        }
        update_option($this->option_name, $state, false);
    }

    private function lock_option_name(): string {
        return $this->option_name . '_refresh_lock';
    }

    private function is_uuid(string $value): bool {
        return (bool)preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i', $value);
    }
}
