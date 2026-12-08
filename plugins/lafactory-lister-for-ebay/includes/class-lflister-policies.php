<?php
/**
 * Client for the eBay Business Policies (fulfillment, return and payment) of
 * the Account REST API v1.
 */

/*
How each of the 3 policy getters works:
1. Resolve marketplace_id from site_id (or the lflister_site_id option) through LFLISTER_Categories::get_marketplace_id. The transient cache key includes the marketplace_id, the environment (sandbox or production), the account and the type, so environments never cross.
2. Transient warm path. get_transient(polcache_key) returns the positive entry (POLCACHE_TTL, 120s), the negative entry cached for 60s (POLCACHE_TTL_ERR) after an error or an expired token, or false, which leads to the cold path.
3. No-account guard. If no account resolves, return ['state' => 'no_account'] without any network call. The state is distinct from 'error' on purpose.
4. token_stale() short-circuit. Reads token_expires_at from the account; if it is <= now+60s, returns ['state' => 'token_expired'] and sets the negative cache. This avoids a 3-4s 401 round trip when the token is known to be expired.
5. Live rest_get and cache. set_transient with POLCACHE_TTL_ERR on error, POLCACHE_TTL otherwise. Mutations (create_*, update_policy, delete_policy) invalidate the 3 transients so the UI sees the change immediately.
*/

defined('ABSPATH') || exit;

class LFLISTER_Policies
{
    const BASE = 'https://api.ebay.com/sell/account/v1';
    const SANDBOX_BASE = 'https://api.sandbox.ebay.com/sell/account/v1';

    // ── Transient cache helpers ──────────────────────────────────────────

    /** TTL of the list cache (seconds). Short: 2 min = one page-reload budget. */
    const POLCACHE_TTL = 120;

    /** TTL for negative cache (API error / token expired). Short so a renewed token is picked up fast. */
    const POLCACHE_TTL_ERR = 60;

    /**
     * Detect a stale token BEFORE rest_get, to avoid a 3-4s round trip when the
     * token is known to be expired. Reads token_expires_at from the accounts
     * row. The 60s buffer covers the request duration, so no call is fired
     * that would expire mid-flight.
     */
    private static function token_stale(?array $account): bool
    {
        if (!$account) return true;
        $exp = (int)($account['token_expires_at'] ?? 0);
        if ($exp <= 0) return false; // unknown -> let rest_get try, server is the truth
        return time() >= ($exp - 60);
    }

    /**
     * REST context of an account: which token signs, and on which environment.
     *
     * The policies served belong to the account of the template on screen, not
     * to the is_default account: otherwise a production template could be
     * offered sandbox policies.
     *
     * Resolving the token alone is not enough: a production token sent to
     * api.sandbox.ebay.com fails just as surely. The two go together.
     *
     * @param  int $account_id  0 = default account (single-account / legacy)
     * @return array{token:string,sandbox:bool,account:?array}
     */
    private static function account_ctx(int $account_id = 0): array
    {
        if ($account_id > 0) {
            $row = LFLISTER_OAuth::get_account($account_id);
            if ($row) {
                $row = self::with_fresh_token($row);
                return [
                    'token'   => (string)($row['access_token'] ?? ''),
                    'sandbox' => (($row['listing_mode'] ?? 'P') === 'S'),
                    'account' => $row,
                ];
            }
            return [
                'token'   => '',
                'sandbox' => \LFLISTER_Plugin::is_sandbox(),
                'account' => null,
            ];
        }
        $row = self::with_fresh_token(LFLISTER_OAuth::get_default_account());
        return [
            'token'   => (string)($row['access_token'] ?? ''),
            'sandbox' => $row
                ? (($row['listing_mode'] ?? 'P') === 'S')
                : \LFLISTER_Plugin::is_sandbox(),
            'account' => $row,
        ];
    }

    /** Accounts for which a refresh has already been attempted in THIS request. */
    private static $refresh_tried = [];

    /**
     * Refresh the token BEFORE using it.
     *
     * An eBay access token lives two hours. Reading the raw `access_token`
     * without LFLISTER_OAuth::get_fresh_token() would show the Business Policies
     * page as "not connected" at the end of every token, even though the
     * refresh_token stored next to it can renew it.
     *
     * One attempt per account and per request: on a dead refresh_token, the
     * page does not replay three HTTP calls to render.
     */
    private static function with_fresh_token(?array $row): ?array
    {
        if (!$row) return null;
        $id = (int)($row['account_id'] ?? 0);
        if ($id <= 0) return $row;
        $exp = (int)($row['token_expires_at'] ?? 0);
        if ($exp <= 0 || ($exp - time()) >= 120) return $row;   // still valid
        if (isset(self::$refresh_tried[$id])) return $row;
        self::$refresh_tried[$id] = true;
        LFLISTER_OAuth::get_fresh_token($id);                        // renews and stores
        return LFLISTER_OAuth::get_account($id) ?: $row;
    }

    /** Build the transient key for a given policy type. */
    private static function polcache_key(string $type, string $mkid, int $account_id = 0): string
    {
        // The account goes into the key, otherwise the list of the first
        // account consulted is served to all the others.
        $env = \LFLISTER_Plugin::is_sandbox() ? 's' : 'p';
        return 'lflister_polcache_' . $type . '_' . md5($mkid . '|' . $env . '|a' . $account_id);
    }

    /**
     * The eBay page where the seller manages business policies, on the site of
     * the configured marketplace, or the sandbox.
     */
    public static function manage_url(int $site_id = 0): string
    {
        if (\LFLISTER_Plugin::is_sandbox()) {
            return 'https://www.sandbox.ebay.com/bp/manage';
        }
        $site_id = $site_id ?: (int)get_option('lflister_site_id', 0);
        $domains = [
            0 => 'www.ebay.com', 2 => 'www.ebay.ca', 3 => 'www.ebay.co.uk', 15 => 'www.ebay.com.au',
            16 => 'www.ebay.at', 71 => 'www.ebay.fr', 77 => 'www.ebay.de', 101 => 'www.ebay.it',
            146 => 'www.ebay.nl', 186 => 'www.ebay.es', 193 => 'www.ebay.ch', 205 => 'www.ebay.ie',
            212 => 'www.ebay.pl',
        ];
        return 'https://' . ($domains[$site_id] ?? 'www.ebay.com') . '/bp/manage';
    }

    /**
     * Invalidate all 3 list caches for the current marketplace/env. Called on
     * every mutation, and by the Refresh button, so the UI never shows stale
     * data after create/update/delete.
     */
    public static function polcache_invalidate(int $site_id = 0, int $account_id = 0): void
    {
        $mkid = LFLISTER_Categories::get_marketplace_id($site_id ?: (int)get_option('lflister_site_id', 0));
        // The key carries the account. Purge the entry of the targeted account
        // AND the one of the default account (0), otherwise a mutation leaves a
        // stale list visible on the other path.
        foreach (['fulfillment', 'return', 'payment'] as $t) {
            delete_transient(self::polcache_key($t, $mkid, $account_id));
            if ($account_id !== 0) {
                delete_transient(self::polcache_key($t, $mkid, 0));
            }
        }
    }

    /**
     * How many policies of a type, WITHOUT calling eBay.
     *
     * The chips of the Policies page show a count for every tab, while the page
     * only loads the open one. This method reads ONLY the transient cache set
     * by the getters: never an API round trip to decorate a chip. A count that
     * is not cached is unknown, not zero.
     *
     * @return int|null  null = unknown (no cache, or a negative error/token cache)
     */
    public static function cached_count(string $type, int $site_id = 0, int $account_id = 0): ?int
    {
        if (!in_array($type, ['fulfillment', 'return', 'payment'], true)) return null;
        $mkid   = LFLISTER_Categories::get_marketplace_id($site_id ?: (int)get_option('lflister_site_id', 0));
        $cached = get_transient(self::polcache_key($type, $mkid, $account_id));
        if (!is_array($cached)) return null;
        // Negative cache (state=token_expired) or API error: the count is unknown.
        if (isset($cached['error']) || isset($cached['state'])) return null;
        $key = $type . 'Policies';
        return isset($cached[$key]) && is_array($cached[$key]) ? count($cached[$key]) : 0;
    }

    // ── Fulfillment ─────────────────────────────────────────────────────

    public static function get_fulfillment_policies(int $site_id = 0, int $account_id = 0): array
    {
        // resolve marketplace id
        $mkid = LFLISTER_Categories::get_marketplace_id($site_id ?: (int)get_option('lflister_site_id', 0));
        // Transient hit: the warm path, which includes the negative cache.
        $key = self::polcache_key('fulfillment', $mkid, $account_id);
        $cached = get_transient($key);
        if (is_array($cached)) return $cached;
        // no-account guard, cold path must not hang on live eBay call
        $ctx = self::account_ctx($account_id);
        $account = $ctx['account'];
        if (!$account) {
            return ['state' => 'no_account'];
        }
        // Token-stale short-circuit. Avoids a 3-4s 401 round trip when the
        // access_token is known to be expired. Negative-cached 60s.
        if (self::token_stale($account)) {
            $res = ['state' => 'token_expired'];
            set_transient($key, $res, self::POLCACHE_TTL_ERR);
            return $res;
        }
        // Live fetch and cache, with a negative cache on error (60s TTL) so a
        // failing call does not repeat the round trip on every render.
        $res = self::rest_get("fulfillment_policy?marketplace_id={$mkid}", $account_id);
        set_transient($key, $res, isset($res['error']) ? self::POLCACHE_TTL_ERR : self::POLCACHE_TTL);
        return $res;
    }

    public static function create_fulfillment_policy(array $data, int $site_id = 0, int $account_id = 0): array
    {
        $mkid = LFLISTER_Categories::get_marketplace_id($site_id ?: (int)get_option('lflister_site_id', 0));
        $payload = array_replace_recursive([
            'marketplaceId' => $mkid,
            'name' => 'Fulfillment Policy',
            'handlingTime' => ['value' => 1, 'unit' => 'DAY'],
            'shippingOptions' => [],
        ], $data);
        $res = self::rest_post('fulfillment_policy', $payload, 'fulfillmentPolicyId', $account_id);
        if (!isset($res['error'])) self::polcache_invalidate($site_id, $account_id);
        return $res;
    }

    public static function update_fulfillment_policy(string $id, array $data, int $site_id = 0, int $account_id = 0): array
    {
        return self::update_policy('fulfillment_policy', $id, $data, $site_id, $account_id);
    }

    // ── Return ───────────────────────────────────────────────────────────

    public static function get_return_policies(int $site_id = 0, int $account_id = 0): array
    {
        // resolve marketplace id
        $mkid = LFLISTER_Categories::get_marketplace_id($site_id ?: (int)get_option('lflister_site_id', 0));
        // Transient hit: the warm path, which includes the negative cache.
        $key = self::polcache_key('return', $mkid, $account_id);
        $cached = get_transient($key);
        if (is_array($cached)) return $cached;
        // no-account guard
        $ctx = self::account_ctx($account_id);
        $account = $ctx['account'];
        if (!$account) {
            return ['state' => 'no_account'];
        }
        // Token-stale short-circuit
        if (self::token_stale($account)) {
            $res = ['state' => 'token_expired'];
            set_transient($key, $res, self::POLCACHE_TTL_ERR);
            return $res;
        }
        // live fetch + cache (positive + negative)
        $res = self::rest_get("return_policy?marketplace_id={$mkid}", $account_id);
        set_transient($key, $res, isset($res['error']) ? self::POLCACHE_TTL_ERR : self::POLCACHE_TTL);
        return $res;
    }

    public static function create_return_policy(array $data, int $site_id = 0, int $account_id = 0): array
    {
        $mkid = LFLISTER_Categories::get_marketplace_id($site_id ?: (int)get_option('lflister_site_id', 0));
        $payload = array_replace_recursive([
            'marketplaceId' => $mkid,
            'name' => 'Return Policy',
            'returnsAccepted' => true,
        ], $data);
        $res = self::rest_post('return_policy', $payload, 'returnPolicyId', $account_id);
        if (!isset($res['error'])) self::polcache_invalidate($site_id, $account_id);
        return $res;
    }

    public static function update_return_policy(string $id, array $data, int $site_id = 0, int $account_id = 0): array
    {
        return self::update_policy('return_policy', $id, $data, $site_id, $account_id);
    }

    // ── Payment ──────────────────────────────────────────────────────────

    public static function get_payment_policies(int $site_id = 0, int $account_id = 0): array
    {
        // resolve marketplace id
        $mkid = LFLISTER_Categories::get_marketplace_id($site_id ?: (int)get_option('lflister_site_id', 0));
        // Transient hit: the warm path, which includes the negative cache.
        $key = self::polcache_key('payment', $mkid, $account_id);
        $cached = get_transient($key);
        if (is_array($cached)) return $cached;
        // no-account guard
        $ctx = self::account_ctx($account_id);
        $account = $ctx['account'];
        if (!$account) {
            return ['state' => 'no_account'];
        }
        // Token-stale short-circuit
        if (self::token_stale($account)) {
            $res = ['state' => 'token_expired'];
            set_transient($key, $res, self::POLCACHE_TTL_ERR);
            return $res;
        }
        // live fetch + cache (positive + negative)
        $res = self::rest_get("payment_policy?marketplace_id={$mkid}", $account_id);
        set_transient($key, $res, isset($res['error']) ? self::POLCACHE_TTL_ERR : self::POLCACHE_TTL);
        return $res;
    }

    public static function create_payment_policy(array $data, int $site_id = 0, int $account_id = 0): array
    {
        $mkid = LFLISTER_Categories::get_marketplace_id($site_id ?: (int)get_option('lflister_site_id', 0));
        // Managed Payments marketplaces (EBAY_US, EBAY_GB, etc.) reject
        // any `paymentMethods` field. Omit it entirely by default.
        $payload = array_replace_recursive([
            'marketplaceId' => $mkid,
            'name' => 'Payment Policy',
        ], $data);
        $res = self::rest_post('payment_policy', $payload, 'paymentPolicyId', $account_id);
        if (!isset($res['error'])) self::polcache_invalidate($site_id, $account_id);
        return $res;
    }

    public static function update_payment_policy(string $id, array $data, int $site_id = 0, int $account_id = 0): array
    {
        return self::update_policy('payment_policy', $id, $data, $site_id, $account_id);
    }

    // - Options of a template ------------------------------------------

    /**
     * Builds the 3 option lists of the template, for the editor.
     *
     * Two independent guarantees:
     *
     *   1. The policies are loaded for the account OF THE TEMPLATE
     *      (wp_lflister_templates.account_id), not the is_default account.
     *   2. If the saved identifier is NOT in the list returned by eBay - wrong
     *      account, API error, policy deleted at eBay - it is injected as the
     *      selected option instead of disappearing. A form never turns an
     *      existing value into 0 because it failed to display it.
     *
     * Guarantee 2 holds EVEN IF guarantee 1 fails: it is the one that prevents
     * the loss.
     *
     * @param  array $tpl  wp_lflister_templates row
     * @return array{shipping:array,return:array,payment:array,state:string}
     *         Each list = [ ['id' => string, 'label' => string, 'orphan' => bool], ... ]
     */
    public static function options_for_template(array $tpl): array
    {
        $account_id = (int)($tpl['account_id'] ?? 0);
        $site_id    = (int)($tpl['site_id'] ?? 0);

        $raw = [
            'shipping' => self::get_fulfillment_policies($site_id, $account_id),
            'return'   => self::get_return_policies($site_id, $account_id),
            'payment'  => self::get_payment_policies($site_id, $account_id),
        ];

        $node = [
            'shipping' => ['fulfillmentPolicies', 'fulfillmentPolicyId', 'shipping_profile_id'],
            'return'   => ['returnPolicies',      'returnPolicyId',      'return_profile_id'],
            'payment'  => ['paymentPolicies',     'paymentPolicyId',     'payment_profile_id'],
        ];

        $out   = [];
        $state = 'ok';
        foreach ($node as $kind => [$list_key, $id_key, $field]) {
            $res = $raw[$kind];
            if (isset($res['state'])) {
                $state = $res['state'];
            } elseif (isset($res['error'])) {
                $state = 'error';
            }

            $items = [];
            foreach (($res[$list_key] ?? []) as $p) {
                $pid = (string)($p[$id_key] ?? '');
                if ($pid === '') continue;
                $items[] = ['id' => $pid, 'label' => (string)($p['name'] ?? $pid), 'orphan' => false];
            }

            // Safety net 2: the saved identifier stays selectable.
            $stored = trim((string)($tpl[$field] ?? ''));
            if ($stored !== '' && $stored !== '0') {
                $found = false;
                foreach ($items as $it) {
                    if ($it['id'] === $stored) { $found = true; break; }
                }
                if (!$found) {
                    array_unshift($items, [
                        'id'     => $stored,
                        'label'  => sprintf(
                            /* translators: %s = eBay business policy identifier */
                            __('%s - profile not found on this account', 'lafactory-lister-for-ebay'), esc_html($stored)),
                        'orphan' => true,
                    ]);
                }
            }
            $out[$kind] = $items;
        }

        $out['state'] = $state;
        return $out;
    }

    // ── Generic ──────────────────────────────────────────────────────────

    public static function get_policy_by_id(string $type, string $id, int $site_id = 0, int $account_id = 0): array
    {
        return self::rest_get("{$type}/{$id}", $account_id);
    }

    public static function delete_policy(string $type, string $id, int $account_id = 0, int $site_id = 0): array
    {
        $res = self::rest_delete("{$type}/{$id}", $account_id);
        // keep the get_*_policies() output contract intact (rest_get
        // shape) by invalidating the transients so the next read refetches.
        if (!isset($res['error'])) self::polcache_invalidate($site_id, $account_id);
        return $res;
    }

    public static function update_policy(string $type, string $id, array $data, int $site_id = 0, int $account_id = 0): array
    {
        $current = self::rest_get("{$type}/{$id}", $account_id);
        if (isset($current['error'])) return $current;

        $readonly = ['fulfillmentPolicyId', 'returnPolicyId', 'paymentPolicyId', 'warnings'];
        foreach ($readonly as $k) unset($current[$k]);

        $merged = array_replace_recursive($current, $data);
        $res = self::rest_put("{$type}/{$id}", $merged, $account_id);
        if (!isset($res['error'])) self::polcache_invalidate($site_id, $account_id);
        return $res;
    }

    // - Filter / XML / Business Policies -------------------------------

    /**
     * Filter policy data to keep only fields relevant to $policy_type.
     *
     * Prevents cross-type field contamination when a form carries stale
     * fields from a previous policy type selection.
     *
     * @param  array  $data         Raw policy data
     * @param  string $policy_type  'fulfillment' | 'return' | 'payment'
     * @return array                Filtered copy
     */
    public static function filter_policy_data_by_type(array $data, string $policy_type): array
    {
        $common = ['name', 'description', 'marketplaceId', 'categoryTypes'];
        $fields_by_type = [
            'fulfillment' => array_merge($common, [
                'handlingTime', 'shippingOptions', 'globalShipping', 'freightShipping',
                'pickupDropOff', 'localPickup', 'shipToLocations',
            ]),
            'return' => array_merge($common, [
                'returnsAccepted', 'returnPeriod', 'returnShippingCostPayer',
                'refundMethod', 'returnMethod', 'returnInstructions',
                'restockingFeePercentage', 'extendedHolidayReturnsOffered',
                'internationalOverride',
            ]),
            'payment' => array_merge($common, [
                'immediatePay', 'paymentMethods', 'paymentInstructions',
            ]),
        ];
        $allowed = $fields_by_type[$policy_type] ?? $common;
        return array_intersect_key($data, array_flip($allowed));
    }

    /**
     * Build <SellerProfiles> XML for Business Policies mode.
     *
     * Resolves shipping_profile_tiers by product weight: JSON array of
     * [{"max_kg":0.1,"id":"391307652023"}, ...] - first tier whose
     * max_kg >= product weight wins; falls back to shipping_profile_id.
     *
     * @param  array $template  Template row (shipping_profile_id, shipping_profile_tiers, etc.)
     * @param  array $product   Product data with optional 'weight' key (kg)
     * @return string           XML fragment
     */
    public static function build_business_policy_xml(array $template, array $product = []): string
    {
        $shipping_id = (int)($template['shipping_profile_id'] ?? 0);

        if (!empty($template['shipping_profile_tiers']) && !empty($product['weight'])) {
            $tiers = is_string($template['shipping_profile_tiers'])
                ? json_decode($template['shipping_profile_tiers'], true)
                : $template['shipping_profile_tiers'];
            if (is_array($tiers)) {
                $weight_kg = (float)$product['weight'];
                usort($tiers, fn($a, $b) => (float)$a['max_kg'] <=> (float)$b['max_kg']);
                foreach ($tiers as $tier) {
                    if ($weight_kg <= (float)$tier['max_kg']) {
                        $shipping_id = (int)$tier['id'];
                        break;
                    }
                }
            }
        }

        $xml = '<SellerProfiles>';
        if ($shipping_id) {
            $xml .= '<SellerShippingProfile><ShippingProfileID>' . $shipping_id . '</ShippingProfileID></SellerShippingProfile>';
        }
        if (!empty($template['return_profile_id'])) {
            $xml .= '<SellerReturnProfile><ReturnProfileID>' . (int)$template['return_profile_id'] . '</ReturnProfileID></SellerReturnProfile>';
        }
        if (!empty($template['payment_profile_id'])) {
            $xml .= '<SellerPaymentProfile><PaymentProfileID>' . (int)$template['payment_profile_id'] . '</PaymentProfileID></SellerPaymentProfile>';
        }
        $xml .= '</SellerProfiles>';
        return $xml;
    }

    /**
     * Fetch seller's Business Policy profiles via Trading API GetUserPreferences.
     *
     * Returns whether the seller opted in to Business Policies and lists
     * shipping, return, and payment profiles.
     *
     * @param  int|null $site_id  eBay site ID (null = default from settings)
     * @return array ['enabled'=>bool, 'shipping_profiles'=>[], 'return_profiles'=>[], 'payment_profiles'=>[]]
     */
    public static function get_business_policies($site_id = null): array
    {
        $empty = ['enabled' => false, 'shipping_profiles' => [], 'return_profiles' => [], 'payment_profiles' => []];

        try {
            $client = \LFLister\Api\ApiClient::fromSettings($site_id, null, \LFLISTER_OAuth::resolve_account_id_for_seller_api(0, 'policies'));
        } catch (\Throwable $e) {
            return array_merge($empty, ['error' => $e->getMessage()]);
        }

        $xml = '<?xml version="1.0" encoding="utf-8"?>'
             . '<GetUserPreferencesRequest xmlns="urn:ebay:apis:eBLBaseComponents">'
             . $client->credentialsXml()
             . '<ShowSellerProfilePreferences>true</ShowSellerProfilePreferences>'
             . '</GetUserPreferencesRequest>';

        [$ok, $result, $err] = $client->rawRequest('GetUserPreferences', $xml, $site_id);

        if (!$ok) {
            return array_merge($empty, ['error' => $err]);
        }

        if (empty($result->SellerProfilePreferences)) {
            return $empty;
        }

        $out = [
            'enabled'           => ((string)($result->SellerProfilePreferences->SellerProfileOptedIn ?? '') === 'true'),
            'shipping_profiles' => [],
            'return_profiles'   => [],
            'payment_profiles'  => [],
        ];

        $type_map = [
            'shipping'      => 'shipping_profiles',
            'return_policy' => 'return_profiles',
            'payment'       => 'payment_profiles',
        ];

        foreach ($result->SellerProfilePreferences->SupportedSellerProfiles->SupportedSellerProfile ?? [] as $p) {
            $raw_type = strtolower((string)($p->ProfileType ?? ''));
            $key = $type_map[$raw_type] ?? null;
            if ($key === null) {
                continue;
            }
            $out[$key][] = [
                'profile_id'   => (string)$p->ProfileID,
                'profile_name' => (string)$p->ProfileName,
            ];
        }

        return $out;
    }

    // ── Custom policies, through the eBay Account REST API ──────────────

    /**
     * Get custom policies from the eBay Account REST API.
     *
     * @param  string $policy_type  'TAKE_BACK' | 'PRODUCT_COMPLIANCE' | 'PRODUCT_SAFETY'
     * @param  int    $site_id
     * @return array
     */
    public static function get_custom_policies(string $policy_type = 'TAKE_BACK', int $site_id = 0, int $account_id = 0): array
    {
        $mkid = LFLISTER_Categories::get_marketplace_id($site_id ?: (int)get_option('lflister_site_id', 0));
        $path = 'custom_policy?policy_types=' . urlencode($policy_type) . '&marketplace_id=' . urlencode($mkid);
        $res = self::rest_get($path, $account_id);
        if (isset($res['error'])) {
            return $res;
        }
        return $res['customPolicies'] ?? [];
    }

    /**
     * Create a custom policy through the eBay Account REST API.
     *
     * @param  array $args  Fields of the policy, for example ['name'=>'', 'policyType'=>'TAKE_BACK', 'label'=>'', 'description'=>'']
     * @param  int   $site_id
     * @return array ['ok'=>bool, 'custom_policy_id'=>string, 'error'=>string]
     */
    public static function create_custom_policy(array $args, int $site_id = 0, int $account_id = 0): array
    {
        $mkid = LFLISTER_Categories::get_marketplace_id($site_id ?: (int)get_option('lflister_site_id', 0));
        $payload = array_merge(['marketplaceId' => $mkid], $args);
        return self::rest_post('custom_policy', $payload, 'customPolicyId', $account_id);
    }

    /**
     * Update a custom policy through the eBay Account REST API.
     *
     * @param  string $policy_id  Custom policy ID
     * @param  array  $args       Fields to update
     * @param  int    $site_id
     * @return array ['ok'=>bool, 'error'=>string]
     */
    public static function update_custom_policy(string $policy_id, array $args, int $site_id = 0, int $account_id = 0): array
    {
        return self::rest_put('custom_policy/' . urlencode($policy_id), $args, $account_id);
    }

    // ── REST helpers ─────────────────────────────────────────────────────

    public static function get_token_static(): string { return self::get_token(); }

    private static function get_token(int $account_id = 0): string
    {
        $ctx = self::account_ctx($account_id);
        if (!empty($ctx['token'])) {
            return $ctx['token'];
        }
        return get_option($ctx['sandbox'] ? 'lflister_sandbox_token' : 'lflister_token', '');
    }

    /** REST base matching the ENVIRONMENT of the account, not the global setting. */
    private static function base_for(int $account_id = 0): string
    {
        return self::account_ctx($account_id)['sandbox'] ? self::SANDBOX_BASE : self::BASE;
    }

    private static function rest_get(string $path, int $account_id = 0): array
    {
        $url = self::base_for($account_id) . '/' . $path;
        $token = self::get_token($account_id);
        $resp = wp_remote_get($url, [
            'headers' => [
                'Authorization' => "Bearer {$token}",
                'Content-Type' => 'application/json',
            ],
            'timeout' => 30,
        ]);
        return self::parse_response($resp);
    }

    /** Exact account, token, environment and shared lock for REST writes. */
    private static function mutation_context(int $account_id = 0): array
    {
        $ctx = self::account_ctx($account_id);
        $account = $ctx['account'] ?? null;
        $resolved_id = (int)($account['account_id'] ?? $account_id);
        $token = (string)($ctx['token'] ?? '');
        if ($token === '' && $resolved_id <= 0) {
            $token = get_option($ctx['sandbox'] ? 'lflister_sandbox_token' : 'lflister_token', '');
        }
        if ($token === '') {
            return [
                'ok' => false,
                'code' => 'missing_token',
                'error' => __('No eBay token for this account.', 'lafactory-lister-for-ebay'),
            ];
        }
        if (LFLISTER_Sync::claim_account_mutation($resolved_id, (bool)$ctx['sandbox']) === null) {
            return LFLISTER_Sync::mutation_busy_result();
        }
        return [
            'ok' => true,
            'token' => $token,
            'base' => $ctx['sandbox'] ? self::SANDBOX_BASE : self::BASE,
            'account_id' => $resolved_id,
        ];
    }

    private static function rest_post(string $path, array $payload, string $id_key = '', int $account_id = 0): array
    {
        $ctx = self::mutation_context($account_id);
        if (empty($ctx['ok'])) return $ctx;
        $url = $ctx['base'] . '/' . $path;
        $token = $ctx['token'];
        $resp = wp_remote_post($url, [
            'headers' => [
                'Authorization' => "Bearer {$token}",
                'Content-Type' => 'application/json',
            ],
            'body' => wp_json_encode($payload),
            'timeout' => 30,
        ]);
        $data = self::parse_response($resp);
        if (isset($data['error'])) return ['ok' => false, 'error' => $data['error']];
        return ['ok' => true, 'policy_id' => $data[$id_key] ?? '', 'data' => $data];
    }

    private static function rest_put(string $path, array $payload, int $account_id = 0): array
    {
        $ctx = self::mutation_context($account_id);
        if (empty($ctx['ok'])) return $ctx;
        $url = $ctx['base'] . '/' . $path;
        $token = $ctx['token'];
        $resp = wp_remote_request($url, [
            'method' => 'PUT',
            'headers' => [
                'Authorization' => "Bearer {$token}",
                'Content-Type' => 'application/json',
            ],
            'body' => wp_json_encode($payload),
            'timeout' => 30,
        ]);
        $code = wp_remote_retrieve_response_code($resp);
        if (in_array($code, [200, 204], true)) return ['ok' => true];
        $data = self::parse_response($resp);
        return ['ok' => false, 'error' => $data['error'] ?? "HTTP {$code}"];
    }

    private static function rest_delete(string $path, int $account_id = 0): array
    {
        $ctx = self::mutation_context($account_id);
        if (empty($ctx['ok'])) return $ctx;
        $url = $ctx['base'] . '/' . $path;
        $token = $ctx['token'];
        $resp = wp_remote_request($url, [
            'method' => 'DELETE',
            'headers' => ['Authorization' => "Bearer {$token}"],
            'timeout' => 30,
        ]);
        $code = wp_remote_retrieve_response_code($resp);
        if (in_array($code, [200, 204], true)) return ['ok' => true];
        $data = self::parse_response($resp);
        return ['ok' => false, 'error' => $data['error'] ?? "HTTP {$code}"];
    }

    private static function parse_response($resp): array
    {
        if (is_wp_error($resp)) return ['error' => $resp->get_error_message()];
        $code = wp_remote_retrieve_response_code($resp);
        $body = json_decode(wp_remote_retrieve_body($resp), true) ?: [];
        if ($code >= 400) {
            $err = LFLISTER_DB::api_errors_to_text($body, (int) $code);
            return ['error' => $err];
        }
        return $body;
    }
}
