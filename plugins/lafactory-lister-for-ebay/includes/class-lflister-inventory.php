<?php
/**
 * eBay inventory locations and stock management for the listings of the store.
 * Locations go through the Inventory API of eBay.
 */

defined('ABSPATH') || exit;

class LFLISTER_Inventory
{
    const BASE = 'https://api.ebay.com/sell/inventory/v1';
    const SANDBOX_BASE = 'https://api.sandbox.ebay.com/sell/inventory/v1';

    /** Resolve the token and environment of one concrete inventory owner. */
    private static function account_ctx(int $account_id = 0, bool $require_exact = false): array
    {
        $resolved = $account_id;
        if ($resolved <= 0) {
            $resolved = $require_exact
                ? LFLISTER_OAuth::resolve_account_id(0, 'Inventory mutation')
                : LFLISTER_OAuth::resolve_account_id_for_seller_api(0, 'Inventory locations');
        }
        if ($resolved < 0) {
            return [
                'token'      => '',
                'sandbox'    => false,
                'account_id' => 0,
                'code'       => 'account_ambiguous',
                'error'      => (string) ($GLOBALS['_lflister_last_ebay_error'] ?? __('Select an eBay account.', 'lafactory-lister-for-ebay')),
            ];
        }
        if ($resolved > 0) {
            $row = LFLISTER_OAuth::get_account($resolved);
            if (!$row) {
                return [
                    'token'      => '',
                    'sandbox'    => false,
                    'account_id' => 0,
                    'code'       => 'account_not_found',
                    'error'      => __('The selected eBay account does not exist.', 'lafactory-lister-for-ebay'),
                ];
            }
            return [
                'token'      => LFLISTER_OAuth::get_fresh_token($resolved),
                'sandbox'    => ((string)($row['listing_mode'] ?? 'P') === 'S'),
                'account_id' => $resolved,
            ];
        }
        $row = LFLISTER_OAuth::get_default_account();
        $default_id = (int)($row['account_id'] ?? 0);
        return [
            'token'      => $default_id > 0 ? LFLISTER_OAuth::get_fresh_token($default_id) : '',
            'sandbox'    => $row
                ? ((string)($row['listing_mode'] ?? 'P') === 'S')
                : \LFLISTER_Plugin::is_sandbox(),
            'account_id' => $default_id,
        ];
    }

    // ── Locations ────────────────────────────────────────────────────────

    /**
     * List inventory locations.
     */
    public static function get_locations(int $limit = 100, int $account_id = 0): array
    {
        return self::rest('GET', "location?limit={$limit}", [], $account_id);
    }

    /**
     * Create an inventory location.
     */
    public static function create_location(string $merchant_location_key, array $data, int $account_id = 0): array
    {
        return self::rest('POST', "location/{$merchant_location_key}", $data, $account_id);
    }

    /**
     * Update an inventory location.
     */
    public static function update_location(string $merchant_location_key, array $data, int $account_id = 0): array
    {
        return self::rest('POST', "location/{$merchant_location_key}/update_location_details", $data, $account_id);
    }

    /**
     * Delete an inventory location.
     */
    public static function delete_location(string $merchant_location_key, int $account_id = 0): array
    {
        return self::rest('DELETE', "location/{$merchant_location_key}", [], $account_id);
    }

    /**
     * Enable an inventory location.
     */
    public static function enable_location(string $merchant_location_key, int $account_id = 0): array
    {
        return self::rest('POST', "location/{$merchant_location_key}/enable", [], $account_id);
    }

    /**
     * Disable an inventory location.
     */
    public static function disable_location(string $merchant_location_key, int $account_id = 0): array
    {
        return self::rest('POST', "location/{$merchant_location_key}/disable", [], $account_id);
    }

    // ── Stock management ─────────────────────────────────────────────────

    /**
     * Get stock levels for a product.
     */
    public static function get_stock(int $product_id): array
    {
        global $wpdb;
        $product = wc_get_product($product_id);
        if (!$product) return ['error' => 'Product not found'];

        $listing = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}lflister_listings WHERE product_id = %d AND status = 'Active' LIMIT 1",
            $product_id
        ), ARRAY_A);

        // A product that does not manage stock has no quantity to compare:
        // null is the only honest value, the same rule as everywhere
        // effective_stock() is read, and "synced" needs both a listing and a
        // managed quantity.
        $wc_stock = LFLISTER_Export::effective_stock($product);
        return [
            'product_id' => $product_id,
            'wc_stock' => $wc_stock,
            'stock_managed' => $wc_stock !== null,
            'ebay_quantity' => $listing ? (int)$listing['ebay_quantity'] : null,
            'ebay_item_id' => $listing['ebay_item_id'] ?? null,
            'synced' => $listing !== null && $wc_stock !== null,
        ];
    }

    /**
     * Reserve stock (prevent overselling).
     */
    public static function reserve_stock(int $product_id, int $quantity, string $reason = 'ebay_order'): array
    {
        if ($product_id <= 0 || $quantity <= 0) {
            return [
                'ok' => false, 'code' => 'invalid_reservation', 'http_status' => 422,
                'error' => __('Product and positive quantity are required.', 'lafactory-lister-for-ebay'),
            ];
        }
        global $wpdb;
        $inserted = $wpdb->insert(LFLISTER_DB::table('stock_reservations'), [
            'product_id' => $product_id,
            'qty' => $quantity,
            'reason' => $reason,
            'created_at' => time(),
        ], ['%d', '%d', '%s', '%d']);
        $reservation_id = (int) $wpdb->insert_id;
        if ($inserted === false || $reservation_id <= 0) {
            return [
                'ok' => false, 'code' => 'local_insert_failed', 'http_status' => 500,
                'error' => __('The stock reservation could not be saved.', 'lafactory-lister-for-ebay'),
            ];
        }

        return ['ok' => true, 'reservation_id' => $reservation_id];
    }

    /**
     * Get total reserved stock for a product.
     */
    public static function get_reserved(int $product_id): int
    {
        global $wpdb;
        return (int)$wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(qty), 0) FROM {$wpdb->prefix}lflister_stock_reservations WHERE product_id = %d",
            $product_id
        ));
    }

    // ── REST helper ──────────────────────────────────────────────────────

    private static function rest(string $method, string $path, array $payload = [], int $account_id = 0): array
    {
        $mutating = $method !== 'GET';
        $ctx = self::account_ctx($account_id, $mutating);
        if (!empty($ctx['error'])) {
            return [
                'ok' => false,
                'code' => (string) ($ctx['code'] ?? 'account_error'),
                'http_status' => 422,
                'error' => (string) $ctx['error'],
            ];
        }
        $token = (string)($ctx['token'] ?? '');
        if ($token === '' && (int)($ctx['account_id'] ?? 0) <= 0) {
            $token = get_option($ctx['sandbox'] ? 'lflister_sandbox_token' : 'lflister_token', '');
        }
        if ($token === '') {
            return [
                'ok' => false,
                'code' => 'missing_token',
                'error' => __('No eBay token for this account.', 'lafactory-lister-for-ebay'),
            ];
        }
        if ($method !== 'GET'
            && LFLISTER_Sync::claim_account_mutation((int)$ctx['account_id'], (bool)$ctx['sandbox']) === null
        ) {
            return LFLISTER_Sync::mutation_busy_result();
        }
        $url = ($ctx['sandbox'] ? self::SANDBOX_BASE : self::BASE) . '/' . $path;

        $args = [
            'method' => $method,
            'headers' => [
                'Authorization' => "Bearer {$token}",
                'Content-Type' => 'application/json',
            ],
            'timeout' => 30,
        ];
        if ($payload && in_array($method, ['POST', 'PUT'])) {
            $args['body'] = wp_json_encode($payload);
        }

        $resp = wp_remote_request($url, $args);
        if (is_wp_error($resp)) return [
            'ok' => false, 'code' => 'network_error', 'http_status' => LFLISTER_HTTP_UPSTREAM_FAILED,
            'error' => $resp->get_error_message(),
        ];

        $code = wp_remote_retrieve_response_code($resp);
        $body = json_decode(wp_remote_retrieve_body($resp), true) ?: [];

        if ($code >= 400) {
            return [
                'ok' => false, 'code' => 'remote_error', 'http_status' => LFLISTER_HTTP_UPSTREAM_FAILED,
                'remote_status' => (int) $code,
                'error' => LFLISTER_DB::api_errors_to_text($body, (int) $code),
            ];
        }
        $body['ok'] = true;
        return $body;
    }
}
