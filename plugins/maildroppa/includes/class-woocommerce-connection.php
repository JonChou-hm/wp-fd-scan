<?php

declare(strict_types=1);

namespace Maildroppa\Plugin;

if (! defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Compare-and-delete releases only the owned connection lock.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exceptions are displayed only by the escaped administrator notice.
// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions -- Base64 encodes protocol HMACs, nonces and authenticated ciphertext; no executable code is encoded.

/** The optional shop permission is independent of the general Maildroppa API key. */
final class WooCommerce_Connection
{
    public const OPTION_KEY = 'maildroppa_woocommerce_connection';
    public const CRON_HOOK = 'maildroppa_woocommerce_connection_check';
    public const REVOCATION_EXPIRY_HOOK = 'maildroppa_woocommerce_revocation_expiry';
    private const LOCK_OPTION = 'maildroppa_woocommerce_connection_lock';
    private const PROTOCOL_VERSION = 1;
    private const EVENTS_PATH = '/integrations/woocommerce/plugin/events';
    private const PAIRING_PATH = '/integrations/woocommerce/plugin/pairing';
    private const MAX_ATTEMPTS = 8;
    private const STATUS_INTERVAL_SECONDS = 6 * HOUR_IN_SECONDS;
    private const DELIVERY_LIFETIME_SECONDS = DAY_IN_SECONDS;
    private const LOCK_LIFETIME_SECONDS = 120;
    private const SECRET_BYTES = 32;
    private const NONCE_BYTES = 16;
    private const STORAGE_NONCE_BYTES = 12;
    private const STORAGE_TAG_BYTES = 16;
    private const REQUEST_TIMEOUT_SECONDS = 15;
    private const MAX_RESPONSE_BYTES = 16384;
    private const SIGNATURE_VALIDITY_SECONDS = 5 * MINUTE_IN_SECONDS;

    private Settings $settings;

    public function __construct(Settings $settings)
    {
        $this->settings = $settings;
    }

    public function register(): void
    {
        add_action(self::CRON_HOOK, [$this, 'check']);
        if (is_admin() && get_option(self::OPTION_KEY, []) !== [] && ! wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_single_event(time() + 1, self::CRON_HOOK);
        }
    }

    public static function available(): bool
    {
        return class_exists('WooCommerce');
    }

    public function ready(): bool
    {
        $connection = get_option(self::OPTION_KEY, []);
        return is_array($connection) && ($connection['state'] ?? '') === 'CONNECTED' && $this->newsletter_delivery_allowed();
    }

    /** A temporary status outage does not discard previously accepted newsletter consent. */
    public function newsletter_delivery_allowed(): bool
    {
        $connection = get_option(self::OPTION_KEY, []);
        return self::available() && is_array($connection)
            && in_array($connection['state'] ?? '', ['CONNECTED', 'UNREACHABLE'], true)
            && $this->bound($connection) && $this->settings->has_valid_api_key()
            && Settings::encryption_key_is_valid()
            && hash_equals($connection['secret']['keyId'], hash('sha256', Settings::site_encryption_key()))
            && strtotime($connection['lastAcceptedAtUtc']) > time() - self::DELIVERY_LIFETIME_SECONDS;
    }

    /** No credential ID, secret or pending request is exposed to the browser. */
    public function status(): array
    {
        $connection = get_option(self::OPTION_KEY, []);
        if (! self::available()) {
            return ['state' => 'WOOCOMMERCE_INACTIVE', 'lastAcceptedAtUtc' => '', 'errorCode' => ''];
        }
        if ($connection === []) {
            return ['state' => 'NOT_CONNECTED', 'lastAcceptedAtUtc' => '', 'errorCode' => ''];
        }
        $state = $this->bound($connection) ? $connection['state'] : 'PLUGIN_SITE_CHANGED';
        if ($state === 'CONNECTED' && ! $this->ready()) {
            $state = 'UNREACHABLE';
        }
        return [
            'state' => $state,
            'lastAcceptedAtUtc' => $connection['lastAcceptedAtUtc'],
            'errorCode' => $connection['errorCode'],
        ];
    }

    public function pair(string $code): void
    {
        if (! self::available() || ! $this->settings->has_valid_api_key() || trim($code) === '') {
            throw new \UnexpectedValueException(__('Activate WooCommerce and connect Maildroppa before pairing the shop.', 'maildroppa'));
        }
        if (wp_get_environment_type() !== 'production') {
            throw new \RuntimeException(__('The shop address or environment has changed. Confirm the move by disconnecting the plugin and pairing it again; leave clones deactivated.', 'maildroppa'));
        }
        $this->locked(function () use ($code): void {
            $site = self::site_url();
            $origin = $this->settings->get_api_base_url();
            $account = $this->settings->account_identity();
            $response = $this->request(self::PAIRING_PATH, wp_json_encode([
                'pairingCode' => trim($code), 'siteUrl' => $site,
                'pluginVersion' => MAILDROPPA_VERSION, 'protocolVersion' => self::PROTOCOL_VERSION,
            ]), ['X-API-Key' => $this->settings->get_api_key()]);
            $data = $response['data'];
            if ($response['status'] === 403 && is_array($data) && ($data['code'] ?? '') === 'PLUGIN_ACCOUNT_MISMATCH') {
                throw new \RuntimeException(__('The pairing code and API key must belong to the same Maildroppa account.', 'maildroppa'));
            }
            if ($response['status'] !== 200 || ! is_array($data)
                || ! isset($data['credentialId'], $data['secret'], $data['siteUrl'], $data['pluginVersion'], $data['protocolVersion'])
                || ! is_string($data['credentialId']) || ! wp_is_uuid($data['credentialId'])
                || ! is_string($data['secret']) || $data['siteUrl'] !== $site
                || $data['protocolVersion'] !== self::PROTOCOL_VERSION || $data['pluginVersion'] !== MAILDROPPA_VERSION) {
                throw new \RuntimeException(__('The shop could not be paired. Create a new pairing code in Maildroppa and check the shop address.', 'maildroppa'));
            }
            $secret = self::decode_secret($data['secret']);
            if ($origin !== $this->settings->get_api_base_url() || $account !== $this->settings->account_identity() || $site !== self::site_url()) {
                throw new \RuntimeException(__('The shop address or environment has changed. Confirm the move by disconnecting the plugin and pairing it again; leave clones deactivated.', 'maildroppa'));
            }
            $connection = [
                'credentialId' => $data['credentialId'], 'siteUrl' => $site, 'apiOrigin' => $origin,
                'accountIdentity' => $account, 'state' => 'PAIRING_PENDING', 'revision' => 0,
                'lastAcceptedAtUtc' => '', 'errorCode' => '', 'pending' => null,
            ];
            $connection['secret'] = $this->protect_secret($secret, $connection);
            // A deliberate new pairing ends all work belonging to the previous shop permission.
            WooCommerce_Signups::clear();
            WooCommerce_Checkouts::revoke_access();
            $this->save($connection);
            $this->deliver_status($connection, 'READY');
        });
    }

    public function check(): void
    {
        try {
            $this->locked(function (): void {
                $connection = get_option(self::OPTION_KEY, []);
                if ($connection === [] || ! $this->bound($connection) || ! self::available()) {
                    return;
                }
                $pending = $connection['pending'];
                if ($pending !== null && $pending['nextAttemptAtUtc'] > time()) {
                    $this->schedule($pending['nextAttemptAtUtc']);
                    return;
                }
                $this->deliver_status($connection, $connection['state'] === 'DISCONNECTING' ? 'REVOKED' : 'READY');
            });
        } catch (\RuntimeException $exception) {
            // Keep credentials and immutable work intact on a damaged key or an overlapping job.
            $this->schedule(time() + self::STATUS_INTERVAL_SECONDS);
        }
    }

    public function disconnect(): void
    {
        $this->locked(function (): void {
            $connection = get_option(self::OPTION_KEY, []);
            WooCommerce_Signups::clear();
            WooCommerce_Checkouts::revoke_access();
            if ($connection === []) {
                return;
            }
            if (! $this->bound($connection)) {
                // A clone may forget its local permission, but must never revoke the source shop.
                self::clear();
                return;
            }
            $connection['state'] = 'DISCONNECTING';
            $connection['pending'] = null;
            $this->save($connection);
            $this->deliver_status($connection, 'REVOKED');
        });
    }

    public static function clear(): void
    {
        WooCommerce_Checkouts::revoke_access();
        WooCommerce_Signups::clear();
        if (! delete_option(self::OPTION_KEY) && get_option(self::OPTION_KEY, []) !== []) {
            throw new \RuntimeException('PLUGIN_REVOCATION_STORAGE_FAILED');
        }
        wp_clear_scheduled_hook(self::CRON_HOOK);
    }

    public function credential_id(): string
    {
        $connection = get_option(self::OPTION_KEY, []);
        return $connection['credentialId'];
    }

    /** Only an explicit revocation of the still-current permission may clear local shop data. */
    public function accept_revocation(array $response, string $credentialId): bool
    {
        if ($response['status'] !== 410 || ! is_array($response['data'])
            || ($response['data']['code'] ?? '') !== 'PLUGIN_CONNECTION_REVOKED'
            || ($response['data']['credentialId'] ?? '') !== $credentialId) {
            return false;
        }
        $cleared = false;
        $this->locked(function () use ($credentialId, &$cleared): void {
            // Pairing may have changed the stored permission while the delivery awaited HTTP.
            wp_cache_delete(self::OPTION_KEY, 'options');
            $connection = get_option(self::OPTION_KEY, []);
            if (($connection['credentialId'] ?? '') !== $credentialId || ! $this->bound($connection)) {
                return;
            }
            self::clear();
            $cleared = true;
        });
        return $cleared;
    }

    public static function site_url(): string
    {
        return untrailingslashit(home_url('/'));
    }

    public function protected_data(string $credentialId): WooCommerce_Protected_Data
    {
        $connection = get_option(self::OPTION_KEY, []);
        if ($connection === [] || $connection['credentialId'] !== $credentialId || ! $this->bound($connection)) {
            throw new \RuntimeException('PLUGIN_CHECKOUT_CONNECTION_CHANGED');
        }
        return new WooCommerce_Protected_Data($this->unprotect_secret($connection), $connection['siteUrl'], $credentialId);
    }

    public function send_checkout(string $body, string $credentialId): array
    {
        $connection = get_option(self::OPTION_KEY, []);
        if (! $this->newsletter_delivery_allowed() || $connection['credentialId'] !== $credentialId) {
            throw new \RuntimeException('PLUGIN_CHECKOUT_CONNECTION_UNAVAILABLE');
        }
        return $this->signed_request($connection, '/integrations/woocommerce/plugin/checkouts', $body);
    }

    public function send_erasure(string $body, string $credentialId): array
    {
        $connection = get_option(self::OPTION_KEY, []);
        if ($connection === [] || $connection['credentialId'] !== $credentialId || ! $this->bound($connection)) {
            throw new \RuntimeException('PLUGIN_PRIVACY_CONNECTION_CHANGED');
        }
        return $this->signed_request($connection, '/integrations/woocommerce/plugin/privacy/erasure', $body);
    }

    public function stock_notice(string $language, ?array $request = null): array
    {
        if (! $this->newsletter_delivery_allowed()) {
            throw new \RuntimeException('PLUGIN_STOCK_NOTICE_CONNECTION_UNAVAILABLE');
        }
        $connection = get_option(self::OPTION_KEY, []);
        $body = ['protocolVersion' => self::PROTOCOL_VERSION, 'credentialId' => $connection['credentialId'],
            'siteUrl' => $connection['siteUrl'], 'language' => $language];
        $path = '/integrations/woocommerce/plugin/stock-notice';
        if ($request !== null) {
            $path .= '/requests';
            $body = array_merge($body, $request);
        }
        $response = $this->signed_request($connection, $path, wp_json_encode($body));
        $this->accept_revocation($response, $connection['credentialId']);
        return $response;
    }

    /** Authentication covers the actual URL path, including a WordPress subdirectory. */
    public function authorize_checkout_request(\WP_REST_Request $request): array
    {
        $connection = get_option(self::OPTION_KEY, []);
        if ($connection === [] || ! $this->bound($connection)) {
            throw new \RuntimeException('PLUGIN_CHECKOUT_CONNECTION_CHANGED');
        }
        return $this->authorize_request($request, $connection);
    }

    private function authorize_request(\WP_REST_Request $request, array $connection): array
    {
        $credentialId = $request->get_header('X-Maildroppa-Credential-Id');
        $timestamp = $request->get_header('X-Maildroppa-Timestamp');
        $nonce = $request->get_header('X-Maildroppa-Nonce');
        if (! is_string($credentialId) || ! is_string($timestamp) || ! is_string($nonce)
            || ! is_string($request->get_header('X-Maildroppa-Signature'))) {
            throw new \RuntimeException('PLUGIN_CHECKOUT_SIGNATURE_INVALID');
        }
        $decodedNonce = base64_decode(strtr($nonce, '-_', '+/'), true);
        if ($request->get_header('X-Maildroppa-Protocol') !== (string) self::PROTOCOL_VERSION
            || $credentialId !== $connection['credentialId'] || ! ctype_digit($timestamp)
            || abs(time() - (int) $timestamp) > self::SIGNATURE_VALIDITY_SECONDS
            || $decodedNonce === false || strlen($decodedNonce) !== self::NONCE_BYTES
            || self::base64url($decodedNonce) !== $nonce || $request->get_method() !== 'POST') {
            throw new \RuntimeException('PLUGIN_CHECKOUT_SIGNATURE_INVALID');
        }
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- The exact inbound path is HMAC material, not displayed or persisted.
        $path = wp_parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
        $material = implode("\n", ['MD1', 'M2P', 'POST', $path, $credentialId, $timestamp, $nonce, hash('sha256', $request->get_body())]);
        $expected = 'v1=' . base64_encode(hash_hmac('sha256', $material, $this->unprotect_secret($connection), true));
        if (! hash_equals($expected, $request->get_header('X-Maildroppa-Signature'))) {
            throw new \RuntimeException('PLUGIN_CHECKOUT_SIGNATURE_INVALID');
        }
        if (! add_option('maildroppa_shop_nonce_' . hash('sha256', $credentialId . ':' . $nonce), (int) $timestamp + self::SIGNATURE_VALIDITY_SECONDS, '', false)) {
            throw new \RuntimeException('PLUGIN_TRANSPORT_REPLAY');
        }
        return $connection;
    }

    /** Only the identical revocation may use this encrypted, expiring cleanup permission. */
    public function revoke_request(\WP_REST_Request $request, array $body): array
    {
        $result = null;
        $this->locked(function () use ($request, $body, &$result): void {
            $key = self::revocation_key($body['credentialId'], $body['requestId']);
            wp_cache_delete($key, 'options');
            $receipt = get_option($key, null);
            if ($receipt !== null) {
                if ($receipt['expiresAt'] <= time()) {
                    delete_option($key);
                    throw new \RuntimeException('PLUGIN_REVOCATION_RECEIPT_EXPIRED');
                }
                if ($receipt['bodyHash'] !== hash('sha256', $request->get_body()) || ! $this->bound($receipt['binding'])) {
                    throw new \RuntimeException('PLUGIN_REVOCATION_REQUEST_CONFLICT');
                }
                $retired = $receipt['binding'];
                $retired['secret'] = $receipt['encryptedSecret'];
                $this->authorize_request($request, $retired);
                // A failed local cleanup can leave the receipt and its credential together.
                $active = get_option(self::OPTION_KEY, []);
                if (($active['credentialId'] ?? null) === $retired['credentialId']) {
                    self::clear();
                }
                $result = $receipt['result'];
                return;
            }
            wp_cache_delete(self::OPTION_KEY, 'options');
            $connection = $this->authorize_checkout_request($request);
            if ($connection['credentialId'] !== $body['credentialId'] || $connection['siteUrl'] !== $body['siteUrl']) {
                throw new \RuntimeException('PLUGIN_REVOCATION_CREDENTIAL_MISMATCH');
            }
            $result = ['requestId' => $body['requestId'], 'credentialId' => $body['credentialId'], 'revoked' => true];
            // Existing protect_secret() produced this AES-256-GCM envelope; no plaintext secret is stored.
            $receipt = ['bodyHash' => hash('sha256', $request->get_body()), 'expiresAt' => time() + DAY_IN_SECONDS,
                'binding' => array_intersect_key($connection, array_flip(['credentialId', 'siteUrl', 'apiOrigin', 'accountIdentity'])),
                'encryptedSecret' => $connection['secret'], 'result' => $result];
            if (! add_option($key, $receipt, '', false)) { throw new \RuntimeException('PLUGIN_REVOCATION_RECEIPT_FAILED'); }
            wp_schedule_single_event($receipt['expiresAt'], self::REVOCATION_EXPIRY_HOOK, [$body['credentialId'], $body['requestId']]);
            self::clear();
        });
        return $result;
    }

    private static function revocation_key(string $credentialId, string $requestId): string
    {
        return 'maildroppa_revocation_' . hash('sha256', $credentialId . ':' . $requestId);
    }

    public static function schedule_revocation_expiries(): void
    {
        global $wpdb;
        $keys = $wpdb->get_col($wpdb->prepare('SELECT option_name FROM %i WHERE option_name LIKE %s',
            $wpdb->options, $wpdb->esc_like('maildroppa_revocation_') . '%'));
        foreach ($keys as $key) {
            $receipt = get_option($key);
            if ($receipt === false) {
                continue;
            }
            $arguments = [$receipt['result']['credentialId'], $receipt['result']['requestId']];
            if ($receipt['expiresAt'] <= time()) {
                delete_option($key);
            } elseif (! wp_next_scheduled(self::REVOCATION_EXPIRY_HOOK, $arguments)) {
                wp_schedule_single_event($receipt['expiresAt'], self::REVOCATION_EXPIRY_HOOK, $arguments);
            }
        }
    }

    public static function expire_revocation(string $credentialId, string $requestId): void
    {
        delete_option(self::revocation_key($credentialId, $requestId));
    }

    private function signed_request(array $connection, string $path, string $body): array
    {
        $timestamp = (string) time();
        $nonce = self::base64url(random_bytes(self::NONCE_BYTES));
        $material = implode("\n", ['MD1', 'P2M', 'POST', $path,
            $connection['credentialId'], $timestamp, $nonce, hash('sha256', $body)]);
        return $this->request($path, $body, [
            'X-Maildroppa-Protocol' => (string) self::PROTOCOL_VERSION,
            'X-Maildroppa-Credential-Id' => $connection['credentialId'],
            'X-Maildroppa-Timestamp' => $timestamp, 'X-Maildroppa-Nonce' => $nonce,
            'X-Maildroppa-Signature' => 'v1=' . base64_encode(hash_hmac('sha256', $material, $this->unprotect_secret($connection), true)),
        ]);
    }

    private function bound(array $connection): bool
    {
        return $connection['siteUrl'] === self::site_url()
            && $connection['apiOrigin'] === $this->settings->get_api_base_url()
            && $connection['accountIdentity'] === $this->settings->account_identity()
            && wp_get_environment_type() === 'production';
    }

    private function deliver_status(array $connection, string $status): void
    {
        if ($connection['pending'] === null) {
            $connection['revision']++;
            $connection['pending'] = [
                'body' => wp_json_encode([
                    'protocolVersion' => self::PROTOCOL_VERSION, 'credentialId' => $connection['credentialId'],
                    'siteUrl' => $connection['siteUrl'], 'eventId' => wp_generate_uuid4(),
                    'topic' => $status === 'REVOKED' ? 'PLUGIN_REVOKED' : 'PLUGIN_STATUS',
                    'revision' => $connection['revision'], 'occurredAtUtc' => gmdate('c'), 'status' => $status,
                    'pluginVersion' => MAILDROPPA_VERSION,
                ]),
                'attempts' => 0, 'createdAtUtc' => time(), 'nextAttemptAtUtc' => time(),
            ];
            $this->save($connection);
        }
        $pending = $connection['pending'];
        if ($pending['attempts'] >= self::MAX_ATTEMPTS || time() - $pending['createdAtUtc'] >= self::DELIVERY_LIFETIME_SECONDS) {
            $connection['errorCode'] = 'PLUGIN_DELIVERY_EXPIRED';
            $connection['pending'] = null;
            if ($connection['state'] !== 'DISCONNECTING') {
                $connection['state'] = 'UNREACHABLE';
            }
            $this->save($connection);
            $this->schedule(time() + self::STATUS_INTERVAL_SECONDS);
            return;
        }
        $body = $pending['body'];
        $response = $this->signed_request($connection, self::EVENTS_PATH, $body);
        $current = get_option(self::OPTION_KEY, []);
        if (($current['credentialId'] ?? null) !== $connection['credentialId'] || ! $this->bound($connection)) {
            return;
        }
        $data = $response['data'];
        $event = json_decode($body, true);
        $accepted = in_array($response['status'], [200, 202], true) && is_array($data)
            && ($data['eventId'] ?? null) === $event['eventId'] && ($data['revision'] ?? null) === $event['revision']
            && is_bool($data['duplicate'] ?? null) && is_bool($data['obsolete'] ?? null);
        $revoked = $response['status'] === 410 && is_array($data)
            && ($data['code'] ?? null) === 'PLUGIN_CONNECTION_REVOKED'
            && ($data['credentialId'] ?? null) === $connection['credentialId'];
        if ($accepted && $data['obsolete']) {
            // The backend ignored this revision; it proves neither readiness nor revocation.
            $connection['pending'] = null;
            $connection['lastAcceptedAtUtc'] = '';
            $connection['errorCode'] = 'PLUGIN_EVENT_OBSOLETE';
            if ($connection['state'] !== 'DISCONNECTING') {
                $connection['state'] = 'UNREACHABLE';
            }
            $this->save($connection);
            $this->schedule(time() + self::STATUS_INTERVAL_SECONDS);
            return;
        }
        if ($revoked || ($accepted && $event['topic'] === 'PLUGIN_REVOKED')) {
            self::clear();
            return;
        }
        if ($accepted) {
            $connection['state'] = 'CONNECTED';
            $connection['errorCode'] = '';
            $connection['lastAcceptedAtUtc'] = gmdate('c');
            $connection['pending'] = null;
            $this->save($connection);
            $this->schedule(time() + self::STATUS_INTERVAL_SECONDS);
            return;
        }
        $connection['pending']['attempts']++;
        $retrySeconds = max(MINUTE_IN_SECONDS, min(self::STATUS_INTERVAL_SECONDS, $response['retryAfterSeconds']));
        $connection['pending']['nextAttemptAtUtc'] = time() + $retrySeconds;
        $connection['errorCode'] = $response['status'] === 426 ? 'PLUGIN_UPDATE_REQUIRED' : 'PLUGIN_UNREACHABLE';
        if ($connection['state'] !== 'DISCONNECTING') {
            $connection['state'] = $response['status'] === 426 ? 'UPDATE_REQUIRED' : 'UNREACHABLE';
        }
        $this->save($connection);
        $this->schedule($connection['pending']['nextAttemptAtUtc']);
    }

    private function request(string $path, string $body, array $headers = []): array
    {
        $origin = $this->settings->get_api_base_url();
        $parts = wp_parse_url($origin);
        $local = is_array($parts) && in_array($parts['host'] ?? '', ['127.0.0.1', 'localhost', 'host.docker.internal'], true);
        if (! is_array($parts) || (($parts['scheme'] ?? '') !== 'https' && ! $local)
            || isset($parts['user']) || isset($parts['pass']) || ! empty($parts['query']) || ! empty($parts['fragment'])
            || ! empty($parts['path'])) {
            throw new \RuntimeException('The Maildroppa connection requires a secure API origin without a path.');
        }
        if (wp_parse_url(self::site_url(), PHP_URL_SCHEME) !== 'https' && ! $local) {
            throw new \RuntimeException('The shop needs HTTPS before it can be paired.');
        }
        $response = wp_remote_post($origin . $path, [
            'headers' => array_merge(['Content-Type' => 'application/json', 'Accept' => 'application/json'], $headers),
            'body' => $body, 'timeout' => self::REQUEST_TIMEOUT_SECONDS, 'redirection' => 0,
            'limit_response_size' => self::MAX_RESPONSE_BYTES,
        ]);
        if (is_wp_error($response)) {
            return ['status' => 0, 'data' => null, 'retryAfterSeconds' => MINUTE_IN_SECONDS];
        }
        $retryAfter = wp_remote_retrieve_header($response, 'retry-after');
        $retrySeconds = is_numeric($retryAfter) ? (int) $retryAfter : (is_string($retryAfter) && $retryAfter !== '' ? max(0, (int) strtotime($retryAfter) - time()) : MINUTE_IN_SECONDS);
        return ['status' => wp_remote_retrieve_response_code($response),
            'data' => json_decode(wp_remote_retrieve_body($response), true), 'retryAfterSeconds' => $retrySeconds];
    }

    private function protect_secret(string $secret, array $connection): array
    {
        $key = Settings::site_encryption_key();
        $nonce = random_bytes(self::STORAGE_NONCE_BYTES);
        $tag = '';
        $ciphertext = openssl_encrypt($secret, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $this->secret_identity($connection), self::STORAGE_TAG_BYTES);
        if ($ciphertext === false) {
            throw new \RuntimeException('The shop permission could not be encrypted.');
        }
        return ['keyId' => hash('sha256', $key), 'nonce' => base64_encode($nonce), 'tag' => base64_encode($tag), 'ciphertext' => base64_encode($ciphertext)];
    }

    private function unprotect_secret(array $connection): string
    {
        $stored = $connection['secret'];
        $key = Settings::site_encryption_key();
        if (! hash_equals($stored['keyId'], hash('sha256', $key))) {
            throw new \RuntimeException('Restore the original Maildroppa encryption key to use this shop connection.');
        }
        $nonce = base64_decode($stored['nonce'], true);
        $tag = base64_decode($stored['tag'], true);
        $ciphertext = base64_decode($stored['ciphertext'], true);
        if ($nonce === false || strlen($nonce) !== self::STORAGE_NONCE_BYTES || $tag === false || strlen($tag) !== self::STORAGE_TAG_BYTES || $ciphertext === false) {
            throw new \RuntimeException('The encrypted shop permission is damaged. Revoke it in Maildroppa and pair again.');
        }
        $secret = openssl_decrypt($ciphertext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $this->secret_identity($connection));
        if ($secret === false || strlen($secret) !== self::SECRET_BYTES) {
            throw new \RuntimeException('The encrypted shop permission is damaged. Revoke it in Maildroppa and pair again.');
        }
        return $secret;
    }

    private function secret_identity(array $connection): string
    {
        return implode("\n", ['MD-SHOP-SECRET-1', $connection['siteUrl'], $connection['apiOrigin'], $connection['accountIdentity'], $connection['credentialId']]);
    }

    private static function decode_secret(string $value): string
    {
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- The protocol secret is base64url encoded.
        $secret = base64_decode(strtr($value, '-_', '+/'), true);
        if ($secret === false || strlen($secret) !== self::SECRET_BYTES || self::base64url($secret) !== $value) {
            throw new \UnexpectedValueException('Maildroppa returned an invalid shop permission.');
        }
        return $secret;
    }

    private static function base64url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function save(array $connection): void
    {
        update_option(self::OPTION_KEY, $connection, false);
        if (get_option(self::OPTION_KEY) !== $connection) {
            throw new \RuntimeException('WordPress could not save the shop connection.');
        }
    }

    private function schedule(int $timestamp): void
    {
        wp_clear_scheduled_hook(self::CRON_HOOK);
        wp_schedule_single_event($timestamp, self::CRON_HOOK);
    }

    private function locked(callable $work): void
    {
        global $wpdb;
        $previous = get_option(self::LOCK_OPTION, false);
        if (is_array($previous) && $previous['expiresAtUtc'] < time()) {
            $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE option_name = %s AND option_value = %s', $wpdb->options, self::LOCK_OPTION, maybe_serialize($previous)));
            wp_cache_delete(self::LOCK_OPTION, 'options');
        }
        $lock = ['expiresAtUtc' => time() + self::LOCK_LIFETIME_SECONDS, 'owner' => wp_generate_uuid4()];
        if (! add_option(self::LOCK_OPTION, $lock, '', false)) {
            throw new \RuntimeException('Another shop connection request is still running.');
        }
        try {
            $work();
        } finally {
            $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE option_name = %s AND option_value = %s', $wpdb->options, self::LOCK_OPTION, maybe_serialize($lock)));
            wp_cache_delete(self::LOCK_OPTION, 'options');
        }
    }
}
