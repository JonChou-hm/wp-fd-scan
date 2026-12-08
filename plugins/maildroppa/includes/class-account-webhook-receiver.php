<?php

declare(strict_types=1);

namespace Maildroppa\Plugin;

if (! defined('ABSPATH')) {
    exit;
}

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

final class Account_Webhook_Receiver
{
    private const MAX_TIMESTAMP_DIFFERENCE_SECONDS = 300;

    private const MAX_BODY_BYTES = 1048576;

    private Account_Webhook_Subscriptions $subscriptions;

    private Account_Webhook_Events $events;

    public function __construct(
        Account_Webhook_Subscriptions $subscriptions,
        Account_Webhook_Events $events
    ) {
        $this->subscriptions = $subscriptions;
        $this->events = $events;
    }

    /** Enforce the public body limit before WordPress itself decodes JSON. */
    public function limit_body($result, $server, WP_REST_Request $request)
    {
        unset($server);
        if (rtrim($request->get_route(), '/') === '/maildroppa/v1/webhooks/account'
            && $request->get_method() === 'POST' && strlen($request->get_body()) > self::MAX_BODY_BYTES) {
            return $this->error('maildroppa_webhook_body_too_large', 'Maildroppa webhook body exceeds the size limit.', 413);
        }
        return $result;
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function receive(WP_REST_Request $request)
    {
        $contentType = $request->get_header('content-type');

        $mediaType = is_string($contentType) ? strtolower(trim(explode(';', $contentType, 2)[0])) : '';

        if ($mediaType !== 'application/json') {
            return $this->error('maildroppa_webhook_content_type_invalid', 'Maildroppa webhook content type must be application/json.', 415);
        }

        $rawBody = $request->get_body();
        if (strlen($rawBody) > self::MAX_BODY_BYTES) {
            return $this->error('maildroppa_webhook_body_too_large', 'Maildroppa webhook body exceeds the size limit.', 413);
        }
        $payload = json_decode($rawBody, true);

        if (! is_array($payload) || json_last_error() !== JSON_ERROR_NONE) {
            return $this->error('maildroppa_webhook_json_invalid', 'Maildroppa webhook body must be a JSON object.', 400);
        }

        $contractError = $this->validate_payload($payload);
        if ($contractError instanceof WP_Error) {
            return $contractError;
        }

        $eventId = $payload['id'];
        $eventType = $payload['type'];
        $timestamp = $request->get_header('x-maildroppa-timestamp');
        $signature = $request->get_header('x-maildroppa-signature');
        $headerEventId = $request->get_header('x-maildroppa-event-id');
        $deliveryId = $request->get_header('x-maildroppa-delivery-id');

        if (! is_string($headerEventId) || $headerEventId !== $eventId) {
            return $this->error('maildroppa_webhook_event_id_invalid', 'Maildroppa webhook event id header does not match the body.', 400);
        }

        if (! is_string($deliveryId) || ! $this->is_uuid($deliveryId)) {
            return $this->error('maildroppa_webhook_delivery_id_invalid', 'Maildroppa webhook delivery id must be a UUID.', 400);
        }

        if (! is_string($timestamp) || ! ctype_digit($timestamp)) {
            return $this->error('maildroppa_webhook_timestamp_invalid', 'Maildroppa webhook timestamp must contain epoch seconds.', 400);
        }

        if (abs(time() - (int) $timestamp) > self::MAX_TIMESTAMP_DIFFERENCE_SECONDS) {
            return $this->error('maildroppa_webhook_timestamp_expired', 'Maildroppa webhook timestamp is outside the accepted time window.', 401);
        }

        if (! is_string($signature) || ! preg_match('/^v1=[0-9a-f]{64}$/', $signature)) {
            return $this->error('maildroppa_webhook_signature_invalid', 'Maildroppa webhook signature format is invalid.', 401);
        }

        try {
            $subscription = $this->subscriptions->for_event($eventType);
        } catch (\Throwable $exception) {
            return $this->error('maildroppa_webhook_subscription_invalid', 'Maildroppa webhook subscription is unavailable.', 503);
        }

        if ($subscription === null) {
            return $this->error('maildroppa_webhook_signature_mismatch', 'Maildroppa webhook signature does not match.', 401);
        }

        $expectedSignature = 'v1=' . hash_hmac(
            'sha256',
            $timestamp . '.' . $rawBody,
            $subscription['signingSecret']
        );

        if (! hash_equals($expectedSignature, $signature)) {
            return $this->error('maildroppa_webhook_signature_mismatch', 'Maildroppa webhook signature does not match.', 401);
        }

        try {
            $reservation = $this->events->reserve($eventId, $deliveryId, $eventType, hash('sha256', $rawBody));
        } catch (\Throwable $exception) {
            return $this->error('maildroppa_webhook_reservation_failed', 'Maildroppa webhook idempotency storage is unavailable.', 503);
        }

        if ($reservation === 'duplicate') {
            return new WP_REST_Response(['status' => 'duplicate'], 200);
        }

        if ($reservation === 'in_progress') {
            // Maildroppa retries 5xx responses, so an interrupted delivery is processed by a later attempt.
            $response = new WP_REST_Response([
                'code'    => 'maildroppa_webhook_delivery_in_progress',
                'message' => 'Maildroppa webhook event is already being delivered.',
            ], 503);
            $response->header('Retry-After', '60');

            return $response;
        }

        if ($reservation === 'conflict') {
            return $this->error('maildroppa_webhook_id_conflict', 'Maildroppa webhook event or delivery id conflicts with an existing event.', 409);
        }

        try {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- The event contract returns only fixed maildroppa_* action names.
            do_action($this->subscriptions->action_for_event($eventType), $payload['data'], $payload);
            $this->events->complete($eventId);
        } catch (\Throwable $exception) {
            $this->events->release($eventId);

            return $this->error('maildroppa_webhook_action_failed', 'A WordPress integration rejected the Maildroppa webhook event.', 500);
        }

        return new WP_REST_Response(['status' => 'accepted'], 200);
    }

    /**
     * @param array<string,mixed> $payload
     */
    private function validate_payload(array $payload): ?WP_Error
    {
        $fields = array_keys($payload);
        sort($fields);

        if ($fields !== ['created_at', 'data', 'id', 'livemode', 'schema_version', 'type']) {
            return $this->error('maildroppa_webhook_contract_invalid', 'Maildroppa webhook body has unsupported or missing fields.', 400);
        }

        if (! is_string($payload['id']) || ! preg_match('/^evt_[0-9a-f]{32}$/', $payload['id'])) {
            return $this->error('maildroppa_webhook_event_id_invalid', 'Maildroppa webhook event id is invalid.', 400);
        }

        if (! is_string($payload['type']) || ! isset($this->subscriptions->event_options()[$payload['type']])) {
            return $this->error('maildroppa_webhook_event_type_invalid', 'Maildroppa webhook event type is unsupported.', 400);
        }

        if ($payload['schema_version'] !== '1') {
            return $this->error('maildroppa_webhook_schema_version_invalid', 'Maildroppa webhook schema version is unsupported.', 400);
        }

        if ($payload['livemode'] !== true) {
            return $this->error('maildroppa_webhook_livemode_invalid', 'Maildroppa webhook receiver accepts live events only.', 400);
        }

        if (! is_string($payload['created_at']) || ! $this->is_instant($payload['created_at'])) {
            return $this->error('maildroppa_webhook_created_at_invalid', 'Maildroppa webhook created_at value is invalid.', 400);
        }

        if (! is_array($payload['data'])) {
            return $this->error('maildroppa_webhook_data_invalid', 'Maildroppa webhook data must be an object.', 400);
        }

        return $this->validate_data($payload['type'], $payload['data']);
    }

    /**
     * @param array<string,mixed> $data
     */
    private function validate_data(string $eventType, array $data): ?WP_Error
    {
        $expectedFields = match ($eventType) {
            'subscriber.tag_added', 'subscriber.tag_removed' => ['subscriber', 'tag'],
            'subscriber.confirmed' => ['confirmation', 'form', 'subscriber'],
            default => ['subscriber'],
        };

        if (! $this->has_exact_fields($data, $expectedFields) || ! is_array($data['subscriber'])) {
            return $this->error('maildroppa_webhook_data_invalid', 'Maildroppa webhook data has an unsupported contract.', 400);
        }

        $subscriberError = $this->validate_subscriber($data['subscriber']);
        if ($subscriberError instanceof WP_Error) {
            return $subscriberError;
        }

        if (in_array($eventType, ['subscriber.tag_added', 'subscriber.tag_removed'], true)) {
            if (! is_array($data['tag'])) {
                return $this->error('maildroppa_webhook_tag_invalid', 'Maildroppa tag webhook data must contain a tag object.', 400);
            }

            return $this->validate_tag($data['tag']);
        }

        if ($eventType === 'subscriber.confirmed') {
            if (! is_array($data['form']) || ! is_array($data['confirmation'])) {
                return $this->error('maildroppa_webhook_confirmation_invalid', 'Maildroppa confirmation webhook data is incomplete.', 400);
            }

            return $this->validate_confirmation($data['form'], $data['confirmation']);
        }

        return null;
    }

    /**
     * @param array<string,mixed> $subscriber
     */
    private function validate_subscriber(array $subscriber): ?WP_Error
    {
        if (! $this->has_exact_fields($subscriber, ['email', 'fields', 'first_name', 'id', 'registered_at', 'status', 'tags'])) {
            return $this->error('maildroppa_webhook_subscriber_invalid', 'Maildroppa webhook subscriber has an unsupported contract.', 400);
        }

        if (! is_string($subscriber['id']) || ! $this->is_uuid($subscriber['id'])) {
            return $this->error('maildroppa_webhook_subscriber_invalid', 'Maildroppa webhook subscriber id must be a UUID.', 400);
        }

        // Maildroppa may store internationalized addresses that is_email() rejects; they are data here, not input.
        if (! is_string($subscriber['email']) || trim($subscriber['email']) === '' || strpos($subscriber['email'], '@') === false) {
            return $this->error('maildroppa_webhook_subscriber_invalid', 'Maildroppa webhook subscriber email is invalid.', 400);
        }

        if ($subscriber['first_name'] !== null && ! is_string($subscriber['first_name'])) {
            return $this->error('maildroppa_webhook_subscriber_invalid', 'Maildroppa webhook subscriber first name is invalid.', 400);
        }

        $statuses = ['pending', 'confirmed', 'unsubscribed', 'cold', 'bounced', 'soft_bounced', 'blocked', 'deleted'];
        if (! is_string($subscriber['status']) || ! in_array($subscriber['status'], $statuses, true)) {
            return $this->error('maildroppa_webhook_subscriber_invalid', 'Maildroppa webhook subscriber status is unsupported.', 400);
        }

        if (! is_string($subscriber['registered_at']) || ! $this->is_instant($subscriber['registered_at'])) {
            return $this->error('maildroppa_webhook_subscriber_invalid', 'Maildroppa webhook subscriber registration time is invalid.', 400);
        }

        if (! is_array($subscriber['fields']) || ! $this->is_list($subscriber['fields'])) {
            return $this->error('maildroppa_webhook_subscriber_invalid', 'Maildroppa webhook subscriber fields must be a list.', 400);
        }

        foreach ($subscriber['fields'] as $field) {
            if (! is_array($field) || ! $this->valid_field($field)) {
                return $this->error('maildroppa_webhook_subscriber_field_invalid', 'Maildroppa webhook subscriber field is invalid.', 400);
            }
        }

        if (! is_array($subscriber['tags']) || ! $this->is_list($subscriber['tags'])) {
            return $this->error('maildroppa_webhook_subscriber_invalid', 'Maildroppa webhook subscriber tags must be a list.', 400);
        }

        foreach ($subscriber['tags'] as $tag) {
            if (! is_array($tag) || $this->validate_tag($tag) instanceof WP_Error) {
                return $this->error('maildroppa_webhook_subscriber_tag_invalid', 'Maildroppa webhook subscriber tag is invalid.', 400);
            }
        }

        return null;
    }

    /**
     * @param array<string,mixed> $field
     */
    private function valid_field(array $field): bool
    {
        return $this->has_exact_fields($field, ['id', 'personalization_tag_name', 'value'])
            && is_string($field['id'])
            && $this->is_uuid($field['id'])
            && is_string($field['personalization_tag_name'])
            && $field['personalization_tag_name'] !== ''
            && ($field['value'] === null || is_string($field['value']));
    }

    /**
     * @param array<string,mixed> $tag
     */
    private function validate_tag(array $tag): ?WP_Error
    {
        if (
            ! $this->has_exact_fields($tag, ['id', 'name'])
            || ! is_string($tag['id'])
            || ! $this->is_uuid($tag['id'])
            || ! is_string($tag['name'])
            || $tag['name'] === ''
        ) {
            return $this->error('maildroppa_webhook_tag_invalid', 'Maildroppa webhook tag has an unsupported contract.', 400);
        }

        return null;
    }

    /**
     * @param array<string,mixed> $form
     * @param array<string,mixed> $confirmation
     */
    private function validate_confirmation(array $form, array $confirmation): ?WP_Error
    {
        if (! $this->has_exact_fields($form, ['id', 'name'])) {
            return $this->error('maildroppa_webhook_confirmation_invalid', 'Maildroppa webhook form has an unsupported contract.', 400);
        }

        if (! $this->is_nullable_uuid($form['id']) || ($form['name'] !== null && ! is_string($form['name']))) {
            return $this->error('maildroppa_webhook_confirmation_invalid', 'Maildroppa webhook form is invalid.', 400);
        }

        $confirmationFields = [
            'confirmed_at',
            'form_id',
            'id',
            'landing_page_id',
            'landing_page_publication_id',
            'landing_page_route_id',
            'signup_flow_id',
            'subscriber_confirmation_event_id',
        ];
        if (! $this->has_exact_fields($confirmation, $confirmationFields)) {
            return $this->error('maildroppa_webhook_confirmation_invalid', 'Maildroppa webhook confirmation has an unsupported contract.', 400);
        }

        if (
            ! is_string($confirmation['id'])
            || ! $this->is_uuid($confirmation['id'])
            || $confirmation['subscriber_confirmation_event_id'] !== $confirmation['id']
            || ! is_string($confirmation['confirmed_at'])
            || ! $this->is_instant($confirmation['confirmed_at'])
            || ! $this->is_nullable_uuid($confirmation['form_id'])
            || $confirmation['form_id'] !== $form['id']
            || ! is_string($confirmation['signup_flow_id'])
            || ! $this->is_uuid($confirmation['signup_flow_id'])
            || ! $this->is_nullable_uuid($confirmation['landing_page_id'])
            || ! $this->is_nullable_uuid($confirmation['landing_page_publication_id'])
            || ! $this->is_nullable_uuid($confirmation['landing_page_route_id'])
        ) {
            return $this->error('maildroppa_webhook_confirmation_invalid', 'Maildroppa webhook confirmation is invalid.', 400);
        }

        return null;
    }

    /**
     * @param array<string,mixed> $value
     * @param string[] $expectedFields
     */
    private function has_exact_fields(array $value, array $expectedFields): bool
    {
        $fields = array_keys($value);
        sort($fields);
        sort($expectedFields);

        return $fields === $expectedFields;
    }

    private function is_nullable_uuid(mixed $value): bool
    {
        return $value === null || (is_string($value) && $this->is_uuid($value));
    }

    private function is_instant(string $value): bool
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,9})?Z$/', $value) === 1
            && strtotime($value) !== false;
    }

    private function is_list(array $values): bool
    {
        return $values === [] || array_keys($values) === range(0, count($values) - 1);
    }

    private function is_uuid(string $value): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value) === 1;
    }

    private function error(string $code, string $message, int $status): WP_Error
    {
        return new WP_Error($code, $message, ['status' => $status]);
    }
}
