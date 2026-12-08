<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Shared OAuth 2.0 logic for Google Drive, OneDrive and Dropbox.
 *
 * Each site owner uses their own app credentials ("bring your own app"), so no
 * third-party relay server is involved: tokens go directly between this site and
 * the provider, and are stored encrypted in the database.
 */
abstract class SWPB_Storage_OAuth extends SWPB_Storage
{
    abstract protected function authorize_endpoint(): string;

    abstract protected function token_endpoint(): string;

    abstract protected function scope(): string;

    abstract protected function client_id(): string;

    /**
     * Empty for PKCE-only public clients (Dropbox).
     */
    abstract protected function client_secret(): string;

    protected function extra_authorize_params(): array
    {
        return [];
    }

    protected function include_scope_in_token_request(): bool
    {
        return false;
    }

    public static function uses_oauth(): bool
    {
        return true;
    }

    /**
     * Where the provider sends the user back after approving. The plain wp-admin URL has no
     * query string, which every provider accepts as a registered redirect URI.
     */
    public static function redirect_uri(): string
    {
        return admin_url();
    }

    public function is_ready(): bool
    {
        return parent::is_ready() && $this->is_connected();
    }

    public function is_connected(): bool
    {
        $token = $this->store->token($this->dest);
        return !empty($token['refresh_token']) || (!empty($token['access_token']) && (int)($token['expires_at'] ?? 0) > time());
    }

    public function has_credentials(): bool
    {
        return parent::is_ready();
    }

    public function authorize_url(string $state, string $verifier): string
    {
        $params = array_merge([
            'client_id' => $this->client_id(),
            'redirect_uri' => self::redirect_uri(),
            'response_type' => 'code',
            'scope' => $this->scope(),
            'state' => $state,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ], $this->extra_authorize_params());

        if ($params['scope'] === '') {
            unset($params['scope']);
        }
        return $this->authorize_endpoint() . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    public function exchange_code(string $code, string $verifier): void
    {
        $body = [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'client_id' => $this->client_id(),
            'redirect_uri' => self::redirect_uri(),
            'code_verifier' => $verifier,
        ];
        if ($this->client_secret() !== '') {
            $body['client_secret'] = $this->client_secret();
        }
        if ($this->include_scope_in_token_request()) {
            $body['scope'] = $this->scope();
        }

        $token = $this->token_request($body);
        if (empty($token['refresh_token'])) {
            throw new SWPB_Exception(esc_html(__('The provider did not return a long-lived (refresh) token, so automatic backups would stop working after an hour. Remove the app\'s access in your account settings and connect again.', 'seljebackup')));
        }
        $this->store->set_token((string)$this->dest['id'], $token);
        $this->dest = (array)$this->store->get((string)$this->dest['id']);
    }

    public function disconnect(): void
    {
        $this->store->set_token((string)$this->dest['id'], []);
    }

    protected function access_token(bool $force_refresh = false): string
    {
        $token = $this->store->token($this->dest);
        if (!$force_refresh && !empty($token['access_token']) && (int)($token['expires_at'] ?? 0) > time() + 120) {
            return (string)$token['access_token'];
        }
        if (empty($token['refresh_token'])) {
            throw new SWPB_Exception(esc_html(sprintf(
                /* translators: %s: storage name */
                __('%s is not connected. Open the Storage tab and click "Connect".', 'seljebackup'),
                static::label()
            )));
        }

        $body = [
            'grant_type' => 'refresh_token',
            'refresh_token' => (string)$token['refresh_token'],
            'client_id' => $this->client_id(),
        ];
        if ($this->client_secret() !== '') {
            $body['client_secret'] = $this->client_secret();
        }
        if ($this->include_scope_in_token_request()) {
            $body['scope'] = $this->scope();
        }

        $new = $this->token_request($body);
        if (empty($new['refresh_token'])) {
            $new['refresh_token'] = $token['refresh_token'];
        }
        $this->store->set_token((string)$this->dest['id'], $new);
        $this->dest = (array)$this->store->get((string)$this->dest['id']);
        return (string)$new['access_token'];
    }

    private function token_request(array $body): array
    {
        [$code, , $raw] = $this->request('POST', $this->token_endpoint(), [
            'timeout' => 30,
            'headers' => ['Content-Type' => 'application/x-www-form-urlencoded'],
            'body' => $body,
        ]);
        $data = self::json($raw);
        if ($code !== 200 || empty($data['access_token'])) {
            $error = (string)($data['error'] ?? '');
            $detail = (string)($data['error_description'] ?? $error);
            if ($body['grant_type'] === 'refresh_token' && $error === 'invalid_grant') {
                throw new SWPB_Exception(esc_html(sprintf(
                    /* translators: %s: storage name */
                    __('Access to %s has expired or was revoked (for Google: apps left in "Testing" expire after 7 days). Open the Storage tab and click "Connect" again.', 'seljebackup'),
                    static::label()
                )));
            }
            if ($code >= 400 && $code < 500) {
                throw new SWPB_Exception(esc_html(sprintf(
                    /* translators: 1: storage name, 2: error from the provider */
                    __('%1$s did not accept the app credentials (%2$s). Check the Client ID / App key and secret, and that the redirect URI is registered exactly as shown in the setup guide.', 'seljebackup'),
                    static::label(),
                    $detail !== '' ? $detail : 'HTTP ' . $code
                )));
            }
            self::throw_api_error(static::label(), $code, $raw);
        }
        return [
            'access_token' => (string)$data['access_token'],
            'refresh_token' => (string)($data['refresh_token'] ?? ''),
            'expires_at' => time() + (int)($data['expires_in'] ?? 3600),
        ];
    }

    /**
     * Authorized API request; refreshes the token once and retries on 401.
     */
    protected function api(string $method, string $url, array $args = []): array
    {
        $args['headers'] = array_merge($args['headers'] ?? [], ['Authorization' => 'Bearer ' . $this->access_token()]);
        $response = $this->request($method, $url, $args);
        if ($response[0] === 401) {
            $args['headers']['Authorization'] = 'Bearer ' . $this->access_token(true);
            $response = $this->request($method, $url, $args);
        }
        return $response;
    }
}
