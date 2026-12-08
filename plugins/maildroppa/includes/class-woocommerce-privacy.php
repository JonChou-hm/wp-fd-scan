<?php

declare(strict_types=1);

namespace Maildroppa\Plugin;

if (! defined('ABSPATH')) { exit; }

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- A verified erasure atomically stores its minimal receipt and deletes only plugin-owned copies.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Runtime codes are returned as REST errors, never rendered as HTML.

/** Explicit personal erasure uses the same checkout store and the existing WordPress delivery queue. */
final class WooCommerce_Privacy
{
    public const EVENT_KEY = 'maildroppa.woocommerce.person-erased';
    private WooCommerce_Connection $connection;
    private WooCommerce_Checkouts $checkouts;
    private WordPress_Event_Deliveries $deliveries;

    public function __construct(WooCommerce_Connection $connection, WooCommerce_Checkouts $checkouts, WordPress_Event_Deliveries $deliveries)
    {
        $this->connection = $connection;
        $this->checkouts = $checkouts;
        $this->deliveries = $deliveries;
    }

    public function register(): void
    {
        add_action('rest_api_init', function (): void {
            register_rest_route('maildroppa/v1', '/woocommerce/privacy/erase', ['methods' => 'POST',
                'permission_callback' => '__return_true', 'callback' => [$this, 'erase']]);
        });
    }

    public function register_stored_data(): void
    {
        add_filter('wp_privacy_personal_data_erasers', function (array $erasers): array {
            $erasers['maildroppa-woocommerce-checkouts'] = ['eraser_friendly_name' => __('Maildroppa checkouts', 'maildroppa'), 'callback' => [$this, 'erase_person']];
            return $erasers;
        });
    }

    public function erase(\WP_REST_Request $request)
    {
        try {
            $connection = $this->connection->authorize_checkout_request($request);
            $body = json_decode($request->get_body(), true);
            $fields = ['protocolVersion', 'credentialId', 'siteUrl', 'requestId', 'emails'];
            if (! is_array($body) || array_diff(array_keys($body), $fields) !== [] || array_diff($fields, array_keys($body)) !== []
                || $body['protocolVersion'] !== 1 || $body['credentialId'] !== $connection['credentialId'] || $body['siteUrl'] !== $connection['siteUrl']
                || ! is_string($body['requestId']) || ! wp_is_uuid($body['requestId']) || ! is_array($body['emails']) || $body['emails'] === []) {
                return new \WP_Error('PLUGIN_PRIVACY_REQUEST_INVALID', 'Invalid erasure request.', ['status' => 400]);
            }
            foreach ($body['emails'] as $email) {
                if (! is_string($email) || ! is_email($email) || strtolower(trim($email)) !== $email) {
                    return new \WP_Error('PLUGIN_PRIVACY_REQUEST_INVALID', 'Invalid erasure address.', ['status' => 400]);
                }
            }
            return $this->erasure($body, false);
        } catch (\RuntimeException $exception) {
            return new \WP_Error($exception->getMessage(), 'The signed erasure could not be completed.', ['status' => 403]);
        }
    }

    /** WordPress verifies the request capability and nonce before invoking this privacy callback. */
    public function erase_person(string $email, int $page = 1): array
    {
        unset($page);
        // phpcs:ignore WordPress.Security.NonceVerification -- WordPress's authenticated privacy AJAX entry point already verified this request.
        $requestId = isset($_POST['id']) ? absint($_POST['id']) : 0;
        $privacyRequest = $requestId > 0 ? wp_get_user_request($requestId) : false;
        if (! $privacyRequest || $privacyRequest->action_name !== 'remove_personal_data' || strtolower($privacyRequest->email) !== strtolower(trim($email))) {
            return ['items_removed' => false, 'items_retained' => true,
                'messages' => [__('Use Tools → Erase Personal Data to complete the Maildroppa erasure.', 'maildroppa')], 'done' => true];
        }
        if (! $this->connection->newsletter_delivery_allowed()) {
            $local = $this->checkouts->erase_person($email);
            if (! $local['items_removed'] && get_post_meta($requestId, '_maildroppa_erasure_credential_id', true) === ''
                && get_option(WooCommerce_Connection::OPTION_KEY, []) === []) {
                return $local;
            }
            $local['items_retained'] = true;
            $local['messages'][] = __('Local checkout copies were erased. Complete the source-specific erasure in Maildroppa; the shop connection is unavailable.', 'maildroppa');
            return $local;
        }
        $id = get_post_meta($requestId, '_maildroppa_erasure_id', true);
        if ($id === '') {
            $id = wp_generate_uuid4();
            update_post_meta($requestId, '_maildroppa_erasure_id', $id);
            update_post_meta($requestId, '_maildroppa_erasure_credential_id', $this->connection->credential_id());
        }
        if (get_post_meta($requestId, '_maildroppa_erasure_credential_id', true) !== $this->connection->credential_id()) {
            return ['items_removed' => false, 'items_retained' => true,
                'messages' => [__('This erasure belongs to the previous shop connection. Complete its source-specific erasure in Maildroppa.', 'maildroppa')], 'done' => true];
        }
        $body = ['protocolVersion' => 1, 'credentialId' => $this->connection->credential_id(),
            'siteUrl' => WooCommerce_Connection::site_url(), 'requestId' => $id, 'emails' => [strtolower(trim($email))]];
        $result = $this->erasure($body, true);
        global $wpdb;
        $pending = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE event_key = %s AND idempotency_key = %s',
            $wpdb->prefix . 'maildroppa_event_deliveries', self::EVENT_KEY, 'woocommerce-erasure:' . $id)) > 0;
        return ['items_removed' => $result['removedCheckoutCount'] > 0 || $result['removedPendingDeliveryCount'] > 0,
            'items_retained' => $pending, 'messages' => $pending
                ? [__('Local checkout copies were erased. The encrypted Maildroppa erasure confirmation is pending in the delivery queue.', 'maildroppa')] : [], 'done' => true];
    }

    private function erasure(array $body, bool $wordpress): array
    {
        global $wpdb;
        $key = 'maildroppa_erasure_' . hash('sha256', $body['credentialId'] . ':' . $body['requestId']);
        $bodyHash = hash('sha256', wp_json_encode($body));
        $lock = 'md-erase-' . substr(hash('sha256', $key), 0, 40);
        if ((string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock)) !== '1') {
            throw new \RuntimeException('PLUGIN_PRIVACY_BUSY');
        }
        try {
            wp_cache_delete($key, 'options');
            $receipt = get_option($key, null);
            if ($receipt !== null) {
                if ($receipt['bodyHash'] !== $bodyHash) { throw new \RuntimeException('PLUGIN_PRIVACY_REQUEST_CONFLICT'); }
                return $receipt['result'];
            }
            $wpdb->query('START TRANSACTION');
            try {
                $result = $this->checkouts->erase_emails($body['emails'], $wordpress ? null : $body['credentialId']);
                foreach ($body['emails'] as $email) {
                    $removed = $wpdb->query($wpdb->prepare("DELETE FROM %i WHERE event_key = %s AND email = %s AND JSON_UNQUOTE(JSON_EXTRACT(properties_json, '$.credentialId')) = %s",
                        $wpdb->prefix . 'maildroppa_event_deliveries', WooCommerce_Signups::EVENT_KEY, $email, $body['credentialId']));
                    if ($removed === false) { throw new \RuntimeException('PLUGIN_PRIVACY_DELIVERY_ERASURE_FAILED'); }
                    $result['removedPendingDeliveryCount'] += $removed;
                }
                $result = array_merge(['requestId' => $body['requestId'], 'credentialId' => $body['credentialId'], 'status' => 'ERASED'], $result);
                if ($wordpress) {
                    $confirmation = array_merge($body, $result, ['origin' => 'WORDPRESS']);
                    $encrypted = $this->connection->protected_data($body['credentialId'])->protect($body['requestId'], 'privacy-erasure', wp_json_encode($confirmation));
                    $this->deliveries->queue(self::EVENT_KEY, 'woocommerce-erasure:' . $body['requestId'], gmdate('c'), '',
                        ['requestId' => $body['requestId'], 'credentialId' => $body['credentialId'], 'envelope' => $encrypted]);
                }
                if (! add_option($key, ['bodyHash' => $bodyHash, 'result' => $result], '', false)) {
                    throw new \RuntimeException('PLUGIN_PRIVACY_RECEIPT_FAILED');
                }
                $wpdb->query('COMMIT');
                return $result;
            } catch (\Throwable $exception) {
                $wpdb->query('ROLLBACK');
                wp_cache_delete($key, 'options');
                throw $exception;
            }
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }
}
