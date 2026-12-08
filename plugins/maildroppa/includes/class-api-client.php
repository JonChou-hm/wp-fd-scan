<?php

declare(strict_types=1);

namespace Maildroppa\Plugin;

if (! defined('ABSPATH')) {
    exit;
}

use WP_Error;

final class Api_Client
{
    private const MAX_ATTEMPTS = 3;
    private const LAST_DATABASE_TIMESTAMP_UTC = 253402300799; // End of year 9999 in a delivery's DATETIME column.

    private const DEFAULT_TIMEOUT_SECONDS = 15;

    private const BACKGROUND_TIMEOUT_SECONDS = 5;

    private Settings $settings;

    public function __construct(Settings $settings)
    {
        $this->settings = $settings;
    }

    /** @param array<string,string> $query
     * @return array<string,mixed>
     */
    public function get_subscriber_report(array $query): array
    {
        return $this->request('GET', '/report/subscriber-status-total', ['query' => $query], true);
    }

    /**
     * @param array<string,mixed> $query
     * @return array<string,mixed>
     */
    public function get_subscribers(array $query = []): array
    {
        return $this->request('GET', '/subscribers', [
            'query' => $query,
        ], true);
    }

    /**
     * @param array<string,mixed> $payload
     * @param array<string,mixed> $query
     * @return array<string,mixed>
     */
    public function get_filtered_subscribers(array $payload, array $query = []): array
    {
        return $this->request('POST', '/subscribers/filtered', [
            'body'        => $payload,
            'query'       => $query,
            'maxAttempts' => self::MAX_ATTEMPTS,
        ], true);
    }

    /**
     * @param array<string,mixed> $query
     * @return array<string,mixed>
     */
    public function get_subscribers_count(array $query = []): array
    {
        return $this->request('GET', '/subscribers/count', [
            'query' => $query,
        ], true);
    }

    /**
     * @param array<string,mixed> $payload
     * @param array<string,mixed> $query
     * @return array<string,mixed>
     */
    public function get_filtered_subscribers_count(array $payload, array $query = []): array
    {
        return $this->request('POST', '/subscribers/filtered-count', [
            'body'        => $payload,
            'query'       => $query,
            'maxAttempts' => self::MAX_ATTEMPTS,
        ], true);
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    public function create_subscriber(array $payload): array
    {
        return $this->request('POST', '/subscribers', [
            'body' => $payload,
        ], true);
    }

    /**
     * @return array<string,mixed>
     */
    public function get_subscriber(string $subscriberId): array
    {
        return $this->request('GET', '/subscribers/' . rawurlencode($subscriberId), [], true);
    }

    /**
     * @return array<string,mixed>
     */
    public function get_subscriber_data(string $subscriberId): array
    {
        return $this->request('GET', '/subscribers/' . rawurlencode($subscriberId) . '/data', [
            'headers' => [
                'Accept' => 'application/vnd.maildroppa.subscriber-data+json',
            ],
        ], true);
    }

    /**
     * @return array<string,mixed>
     */
    public function get_subscriber_activity(string $subscriberId): array
    {
        return $this->request('GET', '/internal/subscribers/' . rawurlencode($subscriberId) . '/activity', [
            'query' => [
                'limit' => 1,
            ],
        ], true);
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    public function replace_subscriber_data(string $subscriberId, string $etag, array $payload): array
    {
        return $this->request('PUT', '/subscribers/' . rawurlencode($subscriberId) . '/data', [
            'body' => $payload,
            'headers' => [
                'If-Match' => $etag,
            ],
        ], true);
    }

    /**
     * @return array<string,mixed>
     */
    public function delete_subscriber(string $subscriberId): array
    {
        return $this->request('DELETE', '/subscribers/' . rawurlencode($subscriberId), [], true);
    }

    /** @param string[] $subscriberIds @param string[] $tagIds @return array<string,mixed> */
    public function subscribers_batch(string $action, array $subscriberIds, array $tagIds): array
    {
        if ($action === 'delete') {
            return $this->request('DELETE', '/subscribers', ['body' => $subscriberIds, 'maxAttempts' => 1], true);
        }
        return $this->request('POST', '/internal/subscriber-bulk-tagging/selected/' . $action, [
            'body' => ['subscriberIds' => $subscriberIds, 'tagIds' => $tagIds],
            'maxAttempts' => 1,
        ], true);
    }

    /**
     * @return array<string,mixed>
     */
    public function get_forms(): array
    {
        return $this->request('GET', '/form-builder', [
            'maxAttempts' => 1,
            'timeout'     => self::BACKGROUND_TIMEOUT_SECONDS,
        ], true);
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    public function send_wordpress_event(array $payload): array
    {
        return $this->request('POST', '/events', [
            'body'        => $payload,
            'maxAttempts' => 1,
        ], true);
    }

    /**
     * @param array{targetUrl:string,event:string} $payload
     * @return array<string,mixed>
     */
    public function create_account_webhook_subscription(array $payload): array
    {
        return $this->request('POST', '/webhook-subscriptions', [
            'body' => $payload,
        ], true);
    }

    /**
     * @return array<string,mixed>
     */
    public function delete_account_webhook_subscription(string $subscriptionId): array
    {
        return $this->request('DELETE', '/webhook-subscriptions/' . rawurlencode($subscriptionId), [], true);
    }

    /**
     * @return array<string,mixed>
     */
    public function get_form_embedding(string $formId): array
    {
        return $this->request('GET', '/form-builder/' . rawurlencode($formId) . '/embedding', [], true);
    }

    /**
     * @return array<string,mixed>
     */
    public function account_with_api_key(string $apiKey): array
    {
        return $this->request('GET', '/account', [], true, $apiKey);
    }

    public function connection_test(): array
    {
        return $this->subscriber_count_connection_result(
            $this->request('GET', '/subscribers/count', [
                'confirmAuthenticationFailure' => true,
            ], true)
        );
    }

    /**
     * @return array<string,mixed>
     */
    public function connection_test_with_api_key(string $apiKey): array
    {
        return $this->subscriber_count_connection_result(
            $this->request('GET', '/subscribers/count', [], true, $apiKey)
        );
    }

    /**
     * @param array<string,mixed> $result
     * @return array<string,mixed>
     */
    private function subscriber_count_connection_result(array $result): array
    {
        if (empty($result['ok'])) {
            return $result;
        }

        $data = $result['data'] ?? null;
        $fields = is_array($data) ? array_keys($data) : [];
        sort($fields);

        if (
            (int) ($result['status'] ?? 0) !== 200
            || $fields !== ['formattedValue', 'value']
            || ! is_int($data['value'])
            || $data['value'] < 0
            || ! is_string($data['formattedValue'])
            || $data['formattedValue'] === ''
        ) {
            return [
                'ok'     => false,
                'status' => 502,
                'data'   => $data,
                'error'  => [
                    'message'          => 'Maildroppa subscriber count response has an unsupported contract.',
                    'validationErrors' => [],
                    'errorId'          => '',
                ],
            ];
        }

        return $result;
    }

    /**
     * @param array{name:string,email:string,message:string} $payload
     * @return array<string,mixed>
     */
    public function send_support_message(array $payload): array
    {
        return $this->request('POST', '/contact', [
            'body' => $payload,
        ], false);
    }

    /**
     * @return array<string,mixed>
     */
    public function get_fields(): array
    {
        return $this->request('GET', '/fields/archive', [], true);
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    public function create_field(array $payload): array
    {
        return $this->request('POST', '/fields', [
            'body' => $payload,
        ], true);
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    public function update_field(string $fieldId, array $payload): array
    {
        return $this->request('PUT', '/fields/' . rawurlencode($fieldId), [
            'body' => $payload,
        ], true);
    }

    /**
     * @return array<string,mixed>
     */
    public function archive_field(string $fieldId): array
    {
        return $this->request('DELETE', '/fields/' . rawurlencode($fieldId), [], true);
    }

    /** @return array<string,mixed> */
    public function restore_field(string $fieldId): array
    {
        return $this->request('POST', '/fields/' . rawurlencode($fieldId) . '/restore', [], true);
    }

    /**
     * @return array<string,mixed>
     */
    public function get_tags(): array
    {
        return $this->request('GET', '/tags', [
            'query' => ['includeArchived' => 'true'],
        ], true);
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    public function create_tag(array $payload): array
    {
        return $this->request('POST', '/tags', [
            'body' => $payload,
        ], true);
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    public function update_tag(string $tagId, array $payload): array
    {
        return $this->request('PUT', '/tags/' . rawurlencode($tagId), [
            'body' => $payload,
        ], true);
    }

    /**
     * @return array<string,mixed>
     */
    public function archive_tag(string $tagId): array
    {
        return $this->request('POST', '/tags/' . rawurlencode($tagId) . '/archive', [], true);
    }

    /**
     * @return array<string,mixed>
     */
    public function restore_tag(string $tagId): array
    {
        return $this->request('POST', '/tags/' . rawurlencode($tagId) . '/restore', [], true);
    }

    /**
     * @return array<string,mixed>
     */
    public function get_segments(): array
    {
        return $this->request('GET', '/segments', [], true);
    }

    /**
     * @return array<string,mixed>
     */
    public function get_segment(string $segmentId): array
    {
        return $this->request('GET', '/segments/' . rawurlencode($segmentId), [], true);
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    public function create_segment(array $payload): array
    {
        return $this->request('POST', '/segments', [
            'body' => $payload,
        ], true);
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    public function update_segment(string $segmentId, array $payload): array
    {
        return $this->request('PUT', '/segments/' . rawurlencode($segmentId), [
            'body' => $payload,
        ], true);
    }

    /**
     * @return array<string,mixed>
     */
    public function delete_segment(string $segmentId): array
    {
        return $this->request('DELETE', '/segments/' . rawurlencode($segmentId), [], true);
    }

    /**
     * @return array<string,mixed>
     */
    public function get_rss_newsletter_sender_profiles(): array
    {
        return $this->request('GET', '/rss-newsletters/sender-profiles', [], true);
    }

    /**
     * @return array<string,mixed>
     */
    public function get_topics(): array
    {
        return $this->request('GET', '/topics', [], true);
    }

    /** @return array<string,mixed> */
    public function get_form_preview(string $formId): array
    {
        return $this->request('GET', '/form-builder/' . rawurlencode($formId) . '/preview', [], true);
    }

    /** @return array<string,mixed> */
    public function get_account_profile(): array
    {
        return $this->request('GET', '/account', [], true);
    }

    /** @return array<string,mixed> */
    public function get_tag_counts(): array
    {
        return $this->request('GET', '/tags/subscriber-counts', [], true);
    }

    /** @return array<string,mixed> */
    public function get_segment_counts(): array
    {
        return $this->request('GET', '/segments/subscriber-counts', [], true);
    }

    /** @param array<string,string> $query @return array<string,mixed> */
    public function get_form_report(array $query): array
    {
        return $this->request('GET', '/report/form', ['query' => $query], true);
    }

    /** @return array<string,mixed> */
    public function get_rss_attention(): array
    {
        return $this->request('GET', '/rss-newsletters/attention', [], true);
    }

    /** @return array<string,mixed> */
    public function get_rss_issue_preview(string $newsletterId, string $issueId): array
    {
        return $this->request('GET', '/rss-newsletters/' . rawurlencode($newsletterId) . '/issues/' . rawurlencode($issueId) . '/preview', [], true);
    }

    /** @param array<string,mixed> $payload @return array<string,mixed> */
    public function subscriber_opt_in(array $payload): array
    {
        return $this->request('POST', '/subscribers/opt-in', ['body' => $payload], true);
    }

    public function register_website(string $id, string $url): array
    {
        return $this->request('PUT', '/wordpress-sites/' . rawurlencode($id), ['body' => ['url' => $url]], true);
    }

    public function register_website_placement(string $siteId, string $id, array $body): array
    {
        return $this->request('PUT', '/wordpress-sites/' . rawurlencode($siteId) . '/placements/' . rawurlencode($id), ['body' => $body], true);
    }

    public function website_signups(string $siteId, int $days, int $page): array
    {
        return $this->request('GET', '/wordpress-sites/' . rawurlencode($siteId) . '/signups', ['query' => ['days' => $days, 'page' => $page]], true);
    }

    public function create_standard_form(string $requestId, string $name): array
    {
        return $this->request('PUT', '/form-builder/wordpress-standard/' . rawurlencode($requestId), ['body' => ['name' => $name]], true);
    }

    public function wordpress_signup(string $requestId, array $payload, string $placementId = '', string $shopCredentialId = ''): array
    {
        return $this->request('PUT', '/subscribers/wordpress-signup-requests/' . rawurlencode($requestId) . ($placementId === '' ? '' : '?placementId=' . rawurlencode($placementId)), [
            'body' => $payload, 'maxAttempts' => 1, 'timeout' => self::BACKGROUND_TIMEOUT_SECONDS,
            'headers' => $shopCredentialId === '' ? [] : ['X-Maildroppa-Credential-Id' => $shopCredentialId],
        ], true);
    }

    public function wordpress_signup_available(): bool
    {
        $result = $this->request('GET', '/subscribers/wordpress-signup-requests', ['maxAttempts' => 1], true);
        return $result['ok'] && ($result['data']['available'] ?? false) === true;
    }

    /**
     * @return array<string,mixed>
     */
    public function get_rss_newsletters(bool $archived = false): array
    {
        return $this->request('GET', '/rss-newsletters', $archived ? ['query' => ['archived' => 'true']] : [], true);
    }

    /**
     * @return array<string,mixed>
     */
    public function get_rss_newsletter(string $newsletterId): array
    {
        return $this->request('GET', '/rss-newsletters/' . rawurlencode($newsletterId), [], true);
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    public function create_rss_newsletter(array $payload): array
    {
        return $this->request('POST', '/rss-newsletters', ['body' => $payload], true);
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    public function update_rss_newsletter(string $newsletterId, array $payload, string $etag): array
    {
        return $this->request('PUT', '/rss-newsletters/' . rawurlencode($newsletterId), [
            'body' => $payload,
            'headers' => ['If-Match' => $etag],
        ], true);
    }

    /**
     * @return array<string,mixed>
     */
    public function archive_rss_newsletter(string $newsletterId): array
    {
        return $this->request('DELETE', '/rss-newsletters/' . rawurlencode($newsletterId), [], true);
    }

    /**
     * @return array<string,mixed>
     */
    public function restore_rss_newsletter(string $newsletterId): array
    {
        return $this->request('POST', '/rss-newsletters/' . rawurlencode($newsletterId) . '/restore', [], true);
    }

    /**
     * @param array{url:string} $payload
     * @return array<string,mixed>
     */
    public function preview_rss_newsletter(array $payload): array
    {
        return $this->request('POST', '/rss-newsletters/preview', ['body' => $payload], true);
    }

    /**
     * @return array<string,mixed>
     */
    public function activate_rss_newsletter(string $newsletterId): array
    {
        return $this->rss_newsletter_action($newsletterId, 'activate');
    }

    /**
     * @return array<string,mixed>
     */
    public function pause_rss_newsletter(string $newsletterId): array
    {
        return $this->rss_newsletter_action($newsletterId, 'pause');
    }

    /**
     * @return array<string,mixed>
     */
    public function resume_rss_newsletter(string $newsletterId, bool $rebaseline): array
    {
        return $this->request(
            'POST',
            '/rss-newsletters/' . rawurlencode($newsletterId) . '/resume',
            ['body' => ['rebaseline' => $rebaseline]],
            true
        );
    }

    /**
     * @return array<string,mixed>
     */
    public function check_rss_newsletter_now(string $newsletterId): array
    {
        return $this->rss_newsletter_action($newsletterId, 'check-now');
    }

    /**
     * @return array<string,mixed>
     */
    public function send_rss_newsletter_test_email(string $newsletterId): array
    {
        return $this->rss_newsletter_action($newsletterId, 'test-email');
    }

    /**
     * @return array<string,mixed>
     */
    public function get_rss_newsletter_checks(string $newsletterId, int $pageNumber, int $pageSize): array
    {
        return $this->request('GET', '/rss-newsletters/' . rawurlencode($newsletterId) . '/checks', [
            'query' => [
                'pageNumber' => $pageNumber,
                'pageSize'   => $pageSize,
            ],
        ], true);
    }

    /**
     * @return array<string,mixed>
     */
    public function get_rss_newsletter_issues(string $newsletterId, int $pageNumber, int $pageSize): array
    {
        return $this->request('GET', '/rss-newsletters/' . rawurlencode($newsletterId) . '/issues', [
            'query' => [
                'pageNumber' => $pageNumber,
                'pageSize'   => $pageSize,
            ],
        ], true);
    }

    /**
     * @return array<string,mixed>
     */
    public function release_rss_newsletter_issue(string $newsletterId, string $issueId): array
    {
        return $this->rss_newsletter_issue_action($newsletterId, $issueId, 'release');
    }

    /**
     * @return array<string,mixed>
     */
    public function cancel_rss_newsletter_issue(string $newsletterId, string $issueId): array
    {
        return $this->rss_newsletter_issue_action($newsletterId, $issueId, 'cancel');
    }

    /**
     * @return array<string,mixed>
     */
    private function rss_newsletter_action(string $newsletterId, string $action): array
    {
        return $this->request(
            'POST',
            '/rss-newsletters/' . rawurlencode($newsletterId) . '/' . $action,
            [],
            true
        );
    }

    /**
     * @return array<string,mixed>
     */
    private function rss_newsletter_issue_action(string $newsletterId, string $issueId, string $action): array
    {
        return $this->request(
            'POST',
            '/rss-newsletters/' . rawurlencode($newsletterId) . '/issues/' . rawurlencode($issueId) . '/' . $action,
            [],
            true
        );
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    public function replace_subscriber_field_value(string $subscriberId, string $fieldId, array $value): array
    {
        return $this->request('PUT', '/subscribers/' . rawurlencode($subscriberId) . '/field-values/' . rawurlencode($fieldId), [
            'body' => ['value' => $value],
        ], true);
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    public function replace_subscriber_field_value_by_email(string $email, string $fieldId, array $value): array
    {
        return $this->request('PUT', '/subscribers/by-email/' . rawurlencode($email) . '/field-values/' . rawurlencode($fieldId), [
            'body' => ['value' => $value],
        ], true);
    }

    /**
     * @return array<string,mixed>
     */
    public function clear_subscriber_field_value(string $subscriberId, string $fieldId): array
    {
        return $this->request(
            'DELETE',
            '/subscribers/' . rawurlencode($subscriberId) . '/field-values/' . rawurlencode($fieldId),
            [],
            true
        );
    }

    /**
     * @return array<string,mixed>
     */
    public function clear_subscriber_field_value_by_email(string $email, string $fieldId): array
    {
        return $this->request(
            'DELETE',
            '/subscribers/by-email/' . rawurlencode($email) . '/field-values/' . rawurlencode($fieldId),
            [],
            true
        );
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    public function assign_subscriber_tag(string $subscriberId, string $tagId): array
    {
        return $this->request('PUT', '/subscribers/' . rawurlencode($subscriberId) . '/tags/' . rawurlencode($tagId), [], true);
    }

    /**
     * @return array<string,mixed>
     */
    public function remove_subscriber_tag(string $subscriberId, string $tagId): array
    {
        return $this->request(
            'DELETE',
            '/subscribers/' . rawurlencode($subscriberId) . '/tags/' . rawurlencode($tagId),
            [],
            true
        );
    }

    /**
     * @param array<string,mixed> $params
     * @return array<string,mixed>
     */
    private function request(string $method, string $path, array $params, bool $useApiKey, ?string $apiKeyOverride = null): array
    {
        $baseUrl = $this->settings->get_api_base_url();

        $url = $baseUrl . '/' . ltrim($path, '/');
        $apiKey = $apiKeyOverride ?? $this->settings->get_api_key();

        if ($useApiKey && $apiKey === '') {
            return [
                'ok'     => false,
                'status' => 401,
                'data'   => null,
                'error'  => [
                    'message'          => Translations::text('apiKeyMissing'),
                    'validationErrors' => [],
                ],
            ];
        }

        if ($useApiKey && $apiKeyOverride === null && ! $this->settings->has_valid_api_key()) {
            return [
                'ok'     => false,
                'status' => 401,
                'data'   => null,
                'error'  => [
                    'message'          => Translations::text('apiKeyNotValidated'),
                    'validationErrors' => [],
                ],
            ];
        }

        $query = [];
        if (isset($params['query']) && is_array($params['query'])) {
            $query = array_filter(
                $params['query'],
                static fn ($value): bool => $value !== null && $value !== ''
            );
        }

        if ($query !== []) {
            $url = add_query_arg(array_map(static fn ($value): string => rawurlencode((string) $value), $query), $url);
        }

        $headers = [
            'Accept'     => 'application/json',
            'User-Agent' => 'Maildroppa-WordPress/' . MAILDROPPA_VERSION
                . ' (WordPress/' . get_bloginfo('version') . '; ' . home_url('/') . ')',
        ];

        // WordPress transports can assign form encoding even to a bodyless write.
        if (in_array($method, ['POST', 'PUT', 'DELETE'], true)) {
            $headers['Content-Type'] = 'application/json';
        }

        if (isset($params['headers']) && is_array($params['headers'])) {
            foreach ($params['headers'] as $headerName => $headerValue) {
                if (is_string($headerName) && is_string($headerValue)) {
                    $headers[$headerName] = $headerValue;
                }
            }
        }

        if ($useApiKey) {
            $headers['X-API-Key'] = $apiKey;
        }

        $timeout = self::DEFAULT_TIMEOUT_SECONDS;

        if (isset($params['timeout'])) {
            if (! is_int($params['timeout']) || $params['timeout'] < 1 || $params['timeout'] > self::DEFAULT_TIMEOUT_SECONDS) {
                throw new \UnexpectedValueException('API request timeout is outside the supported range.');
            }

            $timeout = $params['timeout'];
        }

        $requestArgs = [
            'method'      => strtoupper($method),
            'timeout'     => $timeout,
            // The API never redirects; following one would forward the X-API-Key header to another location.
            'redirection' => 0,
            'headers'     => $headers,
        ];

        $segmentExpression = $path === '/segments' || str_starts_with($path, '/segments/')
            || $path === '/subscribers/filtered' || $path === '/subscribers/filtered-count';
        if (isset($params['body']) && is_array($params['body'])) {
            try {
                $requestArgs['body'] = Subscriber_Field_Numbers::to_api_json($params['body'], $segmentExpression);
            } catch (\RuntimeException $exception) {
                return $this->json_error();
            }
        }

        $attempt = 0;
        $last    = null;
        $maxAttempts = strtoupper($method) === 'GET' ? self::MAX_ATTEMPTS : 1;

        if (isset($params['maxAttempts']) && is_int($params['maxAttempts'])) {
            if ($params['maxAttempts'] < 1 || $params['maxAttempts'] > self::MAX_ATTEMPTS) {
                throw new \UnexpectedValueException('API request maxAttempts is outside the supported range.');
            }

            $maxAttempts = $params['maxAttempts'];
        }

        while ($attempt < $maxAttempts) {
            $attempt++;
            $last = wp_remote_request($url, $requestArgs);

            if ($this->should_retry($last) && $attempt < $maxAttempts) {
                usleep($this->backoff_microseconds($attempt));
                continue;
            }

            break;
        }

        try {
            $normalized = $this->normalize_response($last, $segmentExpression);
        } catch (\RuntimeException $exception) {
            return $this->json_error();
        }
        if (! is_wp_error($last)) {
            $retryAfter = trim((string) wp_remote_retrieve_header($last, 'retry-after'));
            if ($retryAfter !== '') {
                $now = time();
                $latest = min(PHP_INT_MAX, self::LAST_DATABASE_TIMESTAMP_UTC);
                $retryAt = ctype_digit($retryAfter) ? $now + min((int) $retryAfter, $latest - $now) : strtotime($retryAfter);
                if ($retryAt !== false && $retryAt > 0) {
                    $normalized['retryAfterUtc'] = min($latest, $retryAt);
                }
            }
        }

        if (
            $useApiKey
            && $apiKeyOverride === null
            && ! empty($params['confirmAuthenticationFailure'])
            && $normalized['status'] === 401
        ) {
            $this->settings->invalidate_api_key();
        }

        if (! $normalized['ok']) {
            // Diagnostics stay free of personal data: no email path segments and no API error texts.
            $this->debug_log('api_error', [
                'method'  => $method,
                'path'    => (string) preg_replace('#/by-email/[^/]+#', '/by-email/[redacted]', (string) preg_replace('#/subscribers/[^/]*(?:@|%40)[^/]*#i', '/subscribers/[redacted]', $path)),
                'status'  => $normalized['status'],
                'errorId' => (string) ($normalized['error']['errorId'] ?? ''),
            ]);
        }

        return $normalized;
    }

    /**
     * @param mixed $response
     */
    private function should_retry($response): bool
    {
        if (is_wp_error($response)) {
            return true;
        }

        $status = (int) wp_remote_retrieve_response_code($response);

        return $status >= 500 && wp_remote_retrieve_header($response, 'retry-after') === '';
    }

    private function backoff_microseconds(int $attempt): int
    {
        return match ($attempt) {
            1 => 250000,
            2 => 500000,
            default => 1000000,
        };
    }

    /**
     * @param mixed $response
     * @return array<string,mixed>
     */
    private function normalize_response($response, bool $segmentExpression): array
    {
        if (is_wp_error($response)) {
            return [
                'ok'     => false,
                'status' => 503,
                'data'   => null,
                'error'  => [
                    'message'          => Translations::text('requestFailed'),
                    'validationErrors' => [],
                    'errorId'          => '',
                    'errorType'        => 'transport',
                ],
            ];
        }

        $status = (int) wp_remote_retrieve_response_code($response);
        $body   = wp_remote_retrieve_body($response);
        $data   = $this->decode_body($body, $segmentExpression);

        if ($status >= 200 && $status < 300) {
            return [
                'ok'     => true,
                'status' => $status,
                'data'   => $data,
                'error'  => null,
                'headers' => [
                    'etag'          => (string) wp_remote_retrieve_header($response, 'etag'),
                    'cache-control' => (string) wp_remote_retrieve_header($response, 'cache-control'),
                ],
            ];
        }

        $message          = Translations::text('requestFailed');
        $validationErrors = [];
        $errorId          = '';

        if (is_array($data)) {
            if ($status === 409 && ($data['reasonCode'] ?? '') === 'SIGNUP_PROCEDURE_NOT_VERIFIED') {
                $message = __('Maildroppa has not approved this signup source. Contact Maildroppa support to have it reviewed.', 'maildroppa');
            } elseif ($status === 428 && ($data['code'] ?? $data['reasonCode'] ?? '') === 'CUSTOMER_CONTRACT_ACCEPTANCE_REQUIRED') {
                $message = __('Accept the agreements to use marketing features. Billing, cancellation and export remain available.', 'maildroppa');
            } elseif (isset($data['message']) && is_string($data['message']) && $data['message'] !== '') {
                $message = $data['message'];
            }

            if (isset($data['code']) && $data['code'] === 'SUBSCRIBER_FIELD_USED_IN_FORMS') {
                $message = Translations::text('internalFieldFormConflict');
            }

            if (isset($data['validationErrors']) && is_array($data['validationErrors'])) {
                $validationErrors = $data['validationErrors'];
            }

            if (isset($data['errorId']) && is_string($data['errorId'])) {
                $errorId = $data['errorId'];
            }
        }

        return [
            'ok'     => false,
            'status' => $status > 0 ? $status : 500,
            'data'   => is_array($data) ? $data : null,
            'error'  => [
                'message'          => $message,
                'validationErrors' => $validationErrors,
                'errorId'          => $errorId,
                'errorType'        => $this->error_type($status),
            ],
        ];
    }

    /** @return array<string,mixed> */
    private function json_error(): array
    {
        return ['ok' => false, 'status' => 502, 'data' => null,
            'error' => ['message' => Translations::text('requestFailed'), 'validationErrors' => [], 'errorId' => '', 'errorType' => 'server']];
    }

    private function error_type(int $status): string
    {
        return match (true) {
            $status === 401 => 'authentication',
            $status === 403 => 'permission',
            $status === 429 => 'rate_limit',
            $status >= 500  => 'server',
            default         => 'request',
        };
    }

    /**
     * @return array<string,mixed>|string|null
     */
    private function decode_body(string $body, bool $segmentExpression)
    {
        if ($body === '') {
            return null;
        }

        $decoded = json_decode(Subscriber_Field_Numbers::from_api_json($body, $segmentExpression), true);

        if (json_last_error() === JSON_ERROR_NONE) {
            return $decoded;
        }

        return $body;
    }

    /**
     * @param array<string,mixed> $context
     */
    private function debug_log(string $event, array $context): void
    {
        if (! $this->settings->debug_enabled()) {
            return;
        }

        if (! defined('WP_DEBUG_LOG') || ! WP_DEBUG_LOG) {
            return;
        }

        if (! function_exists('wp_trigger_error')) {
            return;
        }

        wp_trigger_error(
            'maildroppa_api_client',
            '[Maildroppa][' . $event . '] ' . wp_json_encode($context),
            E_USER_NOTICE
        );
    }
}
