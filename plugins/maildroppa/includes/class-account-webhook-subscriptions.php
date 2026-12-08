<?php

declare(strict_types=1);

namespace Maildroppa\Plugin;

if (! defined('ABSPATH')) {
    exit;
}

final class Account_Webhook_Subscriptions
{
    public const OPTION_KEY = 'maildroppa_account_webhook_subscriptions';

    public const RECONCILIATION_OPTION_KEY = 'maildroppa_account_webhook_reconciliation';

    private const ENCRYPTION_CIPHER = 'aes-256-gcm';

    private const ENCRYPTION_PREFIX = 'maildroppa-webhook:v2:';

    private const ENCRYPTION_TAG_BYTES = 16;

    private const REMOTE_SUBSCRIPTION_CLEANUP_NEEDED = 'remote_subscription_cleanup_needed';

    private const LOCAL_SUBSCRIPTION_CLEANUP_NEEDED = 'local_subscription_cleanup_needed';

    /**
     * @var array<string,string>
     */
    private const EVENTS = [
        'subscriber.created'      => 'Subscriber created',
        'subscriber.updated'      => 'Subscriber updated',
        'subscriber.deleted'      => 'Subscriber deleted',
        'subscriber.unsubscribed' => 'Subscriber unsubscribed',
        'subscriber.confirmed'    => 'Subscriber confirmed',
        'subscriber.tag_added'    => 'Subscriber tag added',
        'subscriber.tag_removed'  => 'Subscriber tag removed',
    ];

    private Api_Client $apiClient;

    public function __construct(Api_Client $apiClient)
    {
        $this->apiClient = $apiClient;
    }

    /**
     * @return array<string,string>
     */
    public function event_options(): array
    {
        return self::EVENTS;
    }

    /**
     * @return string[]
     */
    public function outdated_events(): array
    {
        $currentUrl = rest_url('maildroppa/v1/webhooks/account');
        return array_keys(array_filter($this->stored_subscriptions(), static fn (array $subscription): bool => $subscription['targetUrl'] !== $currentUrl));
    }

    public function enabled_events(): array
    {
        return array_keys($this->stored_subscriptions());
    }

    /**
     * @return array{id:string,targetUrl:string,event:string,signingSecret:string}|null
     */
    public function for_event(string $eventKey): ?array
    {
        $this->ensure_event($eventKey);
        $subscriptions = $this->stored_subscriptions();

        if (! isset($subscriptions[$eventKey])) {
            return null;
        }

        $subscription = $subscriptions[$eventKey];
        if ($subscription['targetUrl'] !== rest_url('maildroppa/v1/webhooks/account')) {
            return null;
        }
        $signingSecret = $this->decrypt_secret($subscription['signingSecret']);

        if (! preg_match('/^whsec_[A-Za-z0-9_-]{43}$/', $signingSecret)) {
            throw new \RuntimeException('Stored Maildroppa webhook signing secret is invalid.');
        }

        return [
            'id'            => $subscription['id'],
            'targetUrl'     => $subscription['targetUrl'],
            'event'         => $eventKey,
            'signingSecret' => $signingSecret,
        ];
    }

    /**
     * @return array{id:string,targetUrl:string,event:string}
     */
    public function enable(string $eventKey): array
    {
        $this->ensure_event($eventKey);
        $this->ensure_encryption_available();
        Settings::site_encryption_key();

        if (isset($this->stored_subscriptions()[$eventKey])) {
            throw new \UnexpectedValueException('Maildroppa account webhook event is already enabled.');
        }

        $targetUrl = rest_url('maildroppa/v1/webhooks/account');
        $result = $this->apiClient->create_account_webhook_subscription([
            'targetUrl' => $targetUrl,
            'event'     => $eventKey,
        ]);

        if (empty($result['ok']) || ! is_array($result['data'] ?? null)) {
            $message = $result['error']['message'] ?? '';
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Serialized and escaped by the REST error response.
            throw new \RuntimeException(is_string($message) && $message !== '' ? $message : 'Maildroppa account webhook subscription could not be enabled.');
        }

        $remoteSubscriptionId = $this->remote_subscription_id($result['data']);

        try {
            $subscription = $this->validated_remote_subscription($result['data'], $eventKey, $targetUrl);
            $encryptedSigningSecret = $this->encrypt_secret($subscription['signingSecret']);
            $stored = $this->stored_subscriptions();
            $stored[$eventKey] = [
                'id'            => $subscription['id'],
                'targetUrl'     => $subscription['targetUrl'],
                'signingSecret' => $encryptedSigningSecret,
            ];
            $this->persist_subscriptions($stored);
        } catch (\Throwable $exception) {
            if ($remoteSubscriptionId !== '') {
                $this->compensate_remote_create($remoteSubscriptionId, $eventKey, $targetUrl);
            }

            throw $exception;
        }

        return [
            'id'        => $subscription['id'],
            'targetUrl' => $subscription['targetUrl'],
            'event'     => $subscription['event'],
        ];
    }

    public function disable(string $eventKey): void
    {
        $this->ensure_event($eventKey);
        $subscription = $this->stored_subscriptions()[$eventKey] ?? null;

        if ($subscription === null) {
            throw new \UnexpectedValueException('Maildroppa account webhook event is not enabled.');
        }

        $result = $this->apiClient->delete_account_webhook_subscription($subscription['id']);

        if (empty($result['ok']) && (int) ($result['status'] ?? 0) !== 404) {
            throw new \RuntimeException('Maildroppa account webhook subscription could not be disabled.');
        }

        $stored = $this->stored_subscriptions();
        unset($stored[$eventKey]);

        try {
            $this->persist_subscriptions($stored);
        } catch (\Throwable $exception) {
            $this->record_reconciliation(
                $subscription['id'],
                $eventKey,
                $subscription['targetUrl'],
                self::LOCAL_SUBSCRIPTION_CLEANUP_NEEDED
            );
            throw $exception;
        }
    }

    /**
     * @return array<int,array{id:string,event:string,targetUrl:string,reason:string,createdAtUtc:string}>
     */
    public function reconciliation_items(): array
    {
        $stored = get_option(self::RECONCILIATION_OPTION_KEY, []);

        if (! is_array($stored) || ! $this->is_list($stored)) {
            throw new \RuntimeException('Stored Maildroppa webhook reconciliation items must be a list.');
        }

        foreach ($stored as $item) {
            if (! is_array($item) || array_keys($item) !== ['id', 'event', 'targetUrl', 'reason', 'createdAtUtc']) {
                throw new \RuntimeException('Stored Maildroppa webhook reconciliation item is invalid.');
            }

            $this->ensure_event($item['event']);

            if (
                ! is_string($item['id'])
                || $this->remote_subscription_id(['id' => $item['id']]) === ''
                || ! is_string($item['targetUrl'])
                || ! wp_http_validate_url($item['targetUrl'])
                || ! is_string($item['createdAtUtc'])
                || $item['createdAtUtc'] === ''
                || ! in_array(
                    $item['reason'],
                    [self::REMOTE_SUBSCRIPTION_CLEANUP_NEEDED, self::LOCAL_SUBSCRIPTION_CLEANUP_NEEDED],
                    true
                )
            ) {
                throw new \RuntimeException('Stored Maildroppa webhook reconciliation item is incomplete.');
            }
        }

        return $stored;
    }

    public function reconcile(): void
    {
        $remaining = [];

        foreach ($this->reconciliation_items() as $item) {
            if ($item['reason'] === self::LOCAL_SUBSCRIPTION_CLEANUP_NEEDED) {
                $stored = $this->stored_subscriptions();
                unset($stored[(string) $item['event']]);
                $this->persist_subscriptions($stored);
                continue;
            }

            $result = $this->apiClient->delete_account_webhook_subscription((string) $item['id']);
            if (empty($result['ok']) && (int) ($result['status'] ?? 0) !== 404) {
                $remaining[] = $item;
            }
        }

        $this->persist_reconciliation_items($remaining);
    }

    public function action_for_event(string $eventKey): string
    {
        $this->ensure_event($eventKey);

        return 'maildroppa_' . str_replace('.', '_', $eventKey);
    }

    /**
     * @return array<string,array{id:string,targetUrl:string,signingSecret:string}>
     */
    private function stored_subscriptions(): array
    {
        $stored = get_option(self::OPTION_KEY, []);

        if (! is_array($stored)) {
            throw new \RuntimeException('Stored Maildroppa account webhook subscriptions must be an array.');
        }

        $subscriptions = [];

        foreach ($stored as $eventKey => $subscription) {
            if (! is_string($eventKey) || ! isset(self::EVENTS[$eventKey]) || ! is_array($subscription)) {
                throw new \RuntimeException('Stored Maildroppa account webhook subscription is invalid.');
            }

            foreach (['id', 'targetUrl', 'signingSecret'] as $field) {
                if (! isset($subscription[$field]) || ! is_string($subscription[$field]) || $subscription[$field] === '') {
                    throw new \RuntimeException('Stored Maildroppa account webhook subscription is incomplete.');
                }
            }

            $subscriptions[$eventKey] = [
                'id'            => $subscription['id'],
                'targetUrl'     => $subscription['targetUrl'],
                'signingSecret' => $subscription['signingSecret'],
            ];
        }

        return $subscriptions;
    }

    /**
     * @param array<string,mixed> $remote
     * @return array{id:string,targetUrl:string,event:string,signingSecret:string}
     */
    private function validated_remote_subscription(array $remote, string $expectedEvent, string $expectedTargetUrl): array
    {
        $fields = array_keys($remote);
        sort($fields);

        if ($fields !== ['event', 'id', 'signingSecret', 'targetUrl']) {
            throw new \UnexpectedValueException('Maildroppa webhook subscription response has an unsupported contract.');
        }

        foreach ($fields as $field) {
            if (! is_string($remote[$field]) || trim($remote[$field]) === '') {
                throw new \UnexpectedValueException('Maildroppa webhook subscription response is incomplete.');
            }
        }

        if ($remote['event'] !== $expectedEvent) {
            throw new \UnexpectedValueException('Maildroppa webhook subscription event does not match the request.');
        }

        if (! preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $remote['id'])) {
            throw new \UnexpectedValueException('Maildroppa webhook subscription id must be a UUID.');
        }

        if (! preg_match('/^whsec_[A-Za-z0-9_-]{43}$/', $remote['signingSecret'])) {
            throw new \UnexpectedValueException('Maildroppa webhook signing secret has an unsupported format.');
        }

        if (! wp_http_validate_url($remote['targetUrl']) || $remote['targetUrl'] !== $expectedTargetUrl) {
            throw new \UnexpectedValueException('Maildroppa webhook target URL does not match this WordPress site.');
        }

        return [
            'id'            => $remote['id'],
            'targetUrl'     => $remote['targetUrl'],
            'event'         => $remote['event'],
            'signingSecret' => $remote['signingSecret'],
        ];
    }

    private function ensure_event(string $eventKey): void
    {
        if (! isset(self::EVENTS[$eventKey])) {
            throw new \UnexpectedValueException('Maildroppa account webhook event is unsupported.');
        }
    }

    /**
     * @param array<string,mixed> $remote
     */
    private function remote_subscription_id(array $remote): string
    {
        $subscriptionId = isset($remote['id']) && is_string($remote['id']) ? $remote['id'] : '';

        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $subscriptionId)
            ? $subscriptionId
            : '';
    }

    private function compensate_remote_create(
        string $subscriptionId,
        string $eventKey,
        string $targetUrl
    ): void {
        $result = $this->apiClient->delete_account_webhook_subscription($subscriptionId);

        if (empty($result['ok']) && (int) ($result['status'] ?? 0) !== 404) {
            $this->record_reconciliation(
                $subscriptionId,
                $eventKey,
                $targetUrl,
                self::REMOTE_SUBSCRIPTION_CLEANUP_NEEDED
            );
        }
    }

    /**
     * @param array<string,array{id:string,targetUrl:string,signingSecret:string}> $subscriptions
     */
    private function persist_subscriptions(array $subscriptions): void
    {
        update_option(self::OPTION_KEY, $subscriptions, false);

        if (get_option(self::OPTION_KEY, null) !== $subscriptions) {
            throw new \RuntimeException('Maildroppa account webhook subscription state could not be stored.');
        }
    }

    private function record_reconciliation(string $subscriptionId, string $eventKey, string $targetUrl, string $reason): void
    {
        $items = $this->reconciliation_items();
        $items[] = [
            'id'           => $subscriptionId,
            'event'        => $eventKey,
            'targetUrl'    => $targetUrl,
            'reason'       => $reason,
            'createdAtUtc' => gmdate('c'),
        ];
        $this->persist_reconciliation_items($items);
    }

    /**
     * @param array<int,array{id:string,event:string,targetUrl:string,reason:string,createdAtUtc:string}> $items
     */
    private function persist_reconciliation_items(array $items): void
    {
        update_option(self::RECONCILIATION_OPTION_KEY, array_values($items), false);

        if (get_option(self::RECONCILIATION_OPTION_KEY, null) !== array_values($items)) {
            throw new \RuntimeException('Maildroppa webhook reconciliation state could not be stored.');
        }
    }

    /**
     * @param array<mixed> $values
     */
    private function is_list(array $values): bool
    {
        return $values === [] || array_keys($values) === range(0, count($values) - 1);
    }

    private function encrypt_secret(string $signingSecret): string
    {
        $this->ensure_encryption_available();
        $initializationVectorLength = openssl_cipher_iv_length(self::ENCRYPTION_CIPHER);

        if (! is_int($initializationVectorLength) || $initializationVectorLength < 1) {
            throw new \RuntimeException('Maildroppa webhook secret encryption is unavailable.');
        }

        $initializationVector = random_bytes($initializationVectorLength);
        $authenticationTag = '';
        $encrypted = openssl_encrypt(
            $signingSecret,
            self::ENCRYPTION_CIPHER,
            $this->encryption_key(),
            OPENSSL_RAW_DATA,
            $initializationVector,
            $authenticationTag,
            '',
            self::ENCRYPTION_TAG_BYTES
        );

        if (! is_string($encrypted) || strlen($authenticationTag) !== self::ENCRYPTION_TAG_BYTES) {
            throw new \RuntimeException('Maildroppa webhook secret encryption failed.');
        }

        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- Base64 transports authenticated ciphertext in a WordPress option.
        return self::ENCRYPTION_PREFIX . base64_encode($initializationVector . $authenticationTag . $encrypted);
    }

    private function decrypt_secret(string $storedSecret): string
    {
        $this->ensure_encryption_available();

        if (! str_starts_with($storedSecret, self::ENCRYPTION_PREFIX)) {
            throw new \RuntimeException('Maildroppa webhook signing secrets must be encrypted.');
        }

        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- Base64 decodes authenticated ciphertext from a WordPress option.
        $payload = base64_decode(substr($storedSecret, strlen(self::ENCRYPTION_PREFIX)), true);
        $initializationVectorLength = openssl_cipher_iv_length(self::ENCRYPTION_CIPHER);

        if (! is_string($payload) || ! is_int($initializationVectorLength) || $initializationVectorLength < 1) {
            throw new \RuntimeException('Stored Maildroppa webhook signing secret is invalid.');
        }

        if (strlen($payload) <= $initializationVectorLength + self::ENCRYPTION_TAG_BYTES) {
            throw new \RuntimeException('Stored Maildroppa webhook signing secret is incomplete.');
        }

        $initializationVector = substr($payload, 0, $initializationVectorLength);
        $authenticationTag = substr($payload, $initializationVectorLength, self::ENCRYPTION_TAG_BYTES);
        $encrypted = substr($payload, $initializationVectorLength + self::ENCRYPTION_TAG_BYTES);
        $decrypted = openssl_decrypt(
            $encrypted,
            self::ENCRYPTION_CIPHER,
            $this->encryption_key(),
            OPENSSL_RAW_DATA,
            $initializationVector,
            $authenticationTag
        );

        if (! is_string($decrypted) || $decrypted === '') {
            throw new \RuntimeException('Stored Maildroppa webhook signing secret could not be decrypted.');
        }

        return $decrypted;
    }

    private function encryption_key(): string
    {
        return Settings::site_encryption_key();
    }

    private function ensure_encryption_available(): void
    {
        if (! Settings::encryption_available()) {
            throw new \RuntimeException('Maildroppa webhook secret encryption requires the PHP OpenSSL extension.');
        }
    }
}
