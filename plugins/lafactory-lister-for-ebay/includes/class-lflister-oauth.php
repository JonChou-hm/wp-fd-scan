<?php
/**
 * OAuth2 management, with multi-account support.
 */

/*
Steps of create_manual_account():
1. Sanitise the fields of the manual account (seller_id, label, tokens, mode).
2. Compute the mode (S/P) and the default expiry when none is supplied.
3. Add a row through the WordPress `wpdb` insert API (the plugin's own DAO, never raw SQL against an external business table).
4. Promote to is_default='Y' if requested or if this is the first account.
5. Return the created account_id, or 0 on failure.
*/

defined('ABSPATH') || exit;

class LFLISTER_OAuth
{
    /**
     * The single source of the scopes requested from eBay at consent time.
     *
     * `sell.analytics.readonly` opens getTrafficReport, eBay's only source for
     * impressions, click-through rate and conversion rate. A token granted
     * without it returns HTTP 403 on the Analytics API, and the traffic figures
     * then ask for a reconnection rather than showing an invented number.
     */
    const OAUTH_SCOPES = 'https://api.ebay.com/oauth/api_scope'
        . ' https://api.ebay.com/oauth/api_scope/sell.marketing.readonly'
        . ' https://api.ebay.com/oauth/api_scope/sell.marketing'
        . ' https://api.ebay.com/oauth/api_scope/sell.inventory.readonly'
        . ' https://api.ebay.com/oauth/api_scope/sell.inventory'
        . ' https://api.ebay.com/oauth/api_scope/sell.account.readonly'
        . ' https://api.ebay.com/oauth/api_scope/sell.account'
        . ' https://api.ebay.com/oauth/api_scope/sell.fulfillment.readonly'
        . ' https://api.ebay.com/oauth/api_scope/sell.fulfillment'
        . ' https://api.ebay.com/oauth/api_scope/sell.analytics.readonly';

    /**
     * Keep one eBay account per environment.
     *
     * A shop runs its seller account and, beside it, a sandbox account to try
     * a listing before it touches the live ones. Once the seller of a new
     * connection is known, the other account of the same environment is
     * disconnected, so connecting a different seller replaces the previous one
     * instead of being refused. Reconnecting the same seller never reaches
     * this point with a second row: dedupe_account() has already merged it.
     */
    private static function keep_one_account_per_environment(int $account_id): void
    {
        $row = self::get_account($account_id);
        if (!$row) {
            return;
        }
        global $wpdb;
        $others = $wpdb->get_col($wpdb->prepare(
            "SELECT account_id FROM {$wpdb->prefix}lflister_accounts WHERE listing_mode = %s AND account_id <> %d",
            (string)$row['listing_mode'], $account_id
        ));
        foreach ((array)$others as $other_id) {
            self::disconnect((int)$other_id);
        }
        $has_default = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}lflister_accounts WHERE is_default = 'Y'");
        if ($has_default === 0) {
            self::set_default($account_id);
        }
    }

    /**
     * Create a manual account row (typically to seed a sandbox account when
     * the OAuth round trip is impractical, for example on an eBay sandbox whose
     * sign-in screen is unreliable). Re-uses the standard accounts DAO so the
     * row is indistinguishable from one created via OAuth.
     *
     * @param array $payload {
     *   @type string  seller_id     eBay seller user ID (max 128 chars)
     *   @type string  label         Friendly label (defaults to seller_id)
     *   @type string  email         Optional contact email
     *   @type string  access_token  Bearer token (may be a placeholder)
     *   @type string  refresh_token Refresh token (optional)
     *   @type int     expires_in    Seconds until expiry (default 7200)
     *   @type string  listing_mode  'S' (sandbox) or 'P' (production), default 'S'
     *   @type bool    is_default    Force-set as default account
     * }
     * @return int New account_id, 0 on failure.
     */
    public static function create_manual_account(array $payload): int
    {
        // sanitize input
        $seller_id    = sanitize_text_field((string)($payload['seller_id'] ?? ''));
        $label        = sanitize_text_field((string)($payload['label'] ?? $seller_id));
        $email        = sanitize_email((string)($payload['email'] ?? ''));
        $access_token = (string)($payload['access_token'] ?? '');
        $refresh_token= (string)($payload['refresh_token'] ?? '');
        $listing_mode = strtoupper((string)($payload['listing_mode'] ?? 'S'));
        $force_default= !empty($payload['is_default']);

        if ($seller_id === '' || mb_strlen($seller_id) > 128) {
            return 0;
        }
        // compute mode + expiry
        if ($listing_mode !== 'S' && $listing_mode !== 'P') {
            $listing_mode = 'S';
        }
        $expires_in = (int)($payload['expires_in'] ?? 7200);
        if ($expires_in <= 0) {
            $expires_in = 7200;
        }

        // insert through wpdb (plugin-owned table, not core)
        global $wpdb;
        $table = LFLISTER_DB::table('accounts');
        $row = [
            'listing_mode'     => $listing_mode,
            'seller_id'        => mb_substr($seller_id, 0, 128),
            'email'            => mb_substr($email, 0, 255),
            'label'            => mb_substr($label !== '' ? $label : $seller_id, 0, 128),
            'is_default'       => 'N',
            'access_token'     => $access_token,
            'refresh_token'    => $refresh_token,
            'token_expires_at' => time() + $expires_in,
            'connected_at'     => time(),
        ];
        $ok = $wpdb->insert($table, $row, ['%s','%s','%s','%s','%s','%s','%s','%d','%d']);
        if ($ok === false) {
            lflister_log('[LaFactory Lister WC] create_manual_account insert failed: ' . $wpdb->last_error);
            return 0;
        }
        $account_id = self::dedupe_account((int)$wpdb->insert_id);
        self::keep_one_account_per_environment($account_id);
        self::adopt_retired_accounts($account_id);

        // promote default if first account or explicitly requested
        $existing = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}lflister_accounts");
        if ($force_default || $existing <= 1) {
            self::set_default($account_id);
        }

        // return new id
        return $account_id;
    }

    /**
     * Get all connected accounts.
     */
    public static function get_accounts(): array
    {
        global $wpdb;
        return $wpdb->get_results(
            "SELECT * FROM {$wpdb->prefix}lflister_accounts ORDER BY is_default DESC, account_id ASC",
            ARRAY_A
        ) ?: [];
    }

    /**
     * Get a single account.
     */
    public static function get_account(int $account_id): ?array
    {
        global $wpdb;
        return $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}lflister_accounts WHERE account_id = %d",
                $account_id
            ),
            ARRAY_A
        ) ?: null;
    }

    /**
     * Get the default account.
     */
    public static function get_default_account(): ?array
    {
        global $wpdb;
        $row = $wpdb->get_row(
            "SELECT * FROM {$wpdb->prefix}lflister_accounts WHERE is_default = 'Y' LIMIT 1",
            ARRAY_A
        );
        if (!$row) {
            $row = $wpdb->get_row(
                "SELECT * FROM {$wpdb->prefix}lflister_accounts ORDER BY account_id ASC LIMIT 1",
                ARRAY_A
            );
        }
        return $row ?: null;
    }

    /**
     * The label of the "default account" option in the template form.
     *
     * It names the seller the default account resolves to, because the
     * is_default account can perfectly well be the SANDBOX one.
     *
     * @return string Label ready to display for the value="0" option
     */
    public static function default_account_label(): string
    {
        $account = self::get_default_account();
        if (empty($account)) {
            return __('Default account (none connected yet)', 'lafactory-lister-for-ebay');
        }

        $who = trim((string)($account['seller_id'] ?? ''));
        if ($who === '') {
            $who = trim((string)($account['label'] ?? ''));
        }
        if ($who === '') {
            $who = '#' . (int)$account['account_id'];
        }
        if (($account['listing_mode'] ?? 'P') === 'S') {
            $who .= ' - ' . __('Sandbox', 'lafactory-lister-for-ebay');
        }

        /* translators: %s: eBay seller id the default account resolves to */
        return sprintf(__('Default account (currently: %s)', 'lafactory-lister-for-ebay'), esc_html($who));
    }

    // ------------------------------------------------------------------------
    // ACCOUNT RESOLUTION
    //
    // A request must be signed by the account of the seller it is about.
    // Signing with the is_default account when that account is the sandbox
    // one makes eBay answer ErrorCode 17 "you are not the seller" on the
    // production listings, and leaves every other connected account
    // unreachable.
    //
    // The account is read from the data: the template carries account_id, the
    // listing carries template_id and seller_id.
    // ------------------------------------------------------------------------

    /**
     * Number of connected eBay accounts.
     */
    public static function account_count(): int
    {
        global $wpdb;
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}lflister_accounts");
    }

    /**
     * Account owning a template.
     *
     * @return int account_id, or 0 if the template does not exist / is unattached
     */
    public static function account_id_for_template(int $template_id): int
    {
        if ($template_id <= 0) {
            return 0;
        }
        global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT account_id FROM {$wpdb->prefix}lflister_templates WHERE template_id = %d",
            $template_id
        ));
    }

    /**
     * Account owning an eBay listing.
     *
     * wp_lflister_listings has no account_id column but carries seller_id AND
     * template_id. seller_id is tried first, which is direct, then the
     * template.
     *
     * @return int account_id, or 0 if the listing is unknown locally
     */
    public static function account_id_for_item(string $ebay_item_id): int
    {
        if ($ebay_item_id === '') {
            return 0;
        }
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT seller_id, template_id FROM {$wpdb->prefix}lflister_listings WHERE ebay_item_id = %s LIMIT 1",
            $ebay_item_id
        ), ARRAY_A);
        if (!$row) {
            return 0;
        }
        if (!empty($row['seller_id'])) {
            $by_seller = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT account_id FROM {$wpdb->prefix}lflister_accounts WHERE seller_id = %s LIMIT 1",
                $row['seller_id']
            ));
            if ($by_seller > 0) {
                return $by_seller;
            }
        }
        return self::account_id_for_template((int) ($row['template_id'] ?? 0));
    }

    /**
     * Wrong-seller lock.
     *
     * $account_id > 0                  : the request is explicit, we keep it.
     * 0 or 1 connected account         : no ambiguity, legacy path preserved.
     * 2 accounts or more, none given   : we REFUSE, with the reason logged.
     *   A silent fallback onto the wrong seller would go unnoticed.
     *
     * @return int usable account_id, or -1 if ambiguous (refusal)
     */
    public static function resolve_account_id(int $account_id, string $context): int
    {
        if ($account_id > 0) {
            return $account_id;
        }
        if (self::account_count() < 2) {
            return 0;
        }

        $listed = [];
        foreach (self::get_accounts() as $a) {
            $listed[] = '#' . $a['account_id'] . ' ' . $a['label'] . ' (' . $a['listing_mode'] . ')';
        }

        // THE REMEDY MUST BE WITHIN REACH OF WHOEVER READS IT. The refusal can
        // come from WP-CLI, where the operator has a flag, or from wp-cron or a
        // page, where there is no command line. The message differs.
        $remedy = (defined('WP_CLI') && WP_CLI)
            ? 'Pass --account_id explicitly.'
            : 'This caller has no command line: it must loop over the connected accounts'
              . ' (LFLISTER_OAuth::connected_account_ids()) and issue one call per account.';

        $msg = 'Ambiguous eBay account for ' . $context . ': ' . count($listed)
             . ' accounts connected and none was specified. ' . $remedy . ' '
             . 'Known: ' . implode(', ', $listed);

        $GLOBALS['_lflister_last_ebay_error']      = $msg;
        $GLOBALS['_lflister_last_ebay_error_code'] = 'LFLISTER_ACCOUNT_AMBIGUOUS';
        lflister_log('[LaFactory Lister WC] ' . $msg);
        return -1;
    }

    /**
     * The exact account a listing belongs to. A template left on "Default
     * account" stores account_id 0, which resolves to the single connected
     * account, for publishing as for the WooCommerce stock and product save
     * hooks. With two or more accounts, 0 stays unresolved.
     */
    public static function listing_account_id(int $account_id): int
    {
        if ($account_id > 0) {
            return $account_id;
        }
        $connected = self::connected_account_ids();
        return count($connected) === 1 ? (int) $connected[0] : 0;
    }

    /**
     * The accounts an automatic process must loop over.
     *
     * The counterpart of resolve_account_id(): one refuses a choice the context
     * cannot make, the other returns the list to walk. A cron has no business
     * choosing a seller, its business is to visit all of them.
     *
     * @return int[]
     */
    public static function connected_account_ids(): array
    {
        $ids = [];
        foreach (self::get_accounts() as $a) {
            $ids[] = (int) $a['account_id'];
        }
        sort($ids);
        return $ids;
    }

    /**
     * Variant for CATALOGUE data and admin screens, which have no template to
     * hand. It does not block, which would make the interface unusable for
     * nothing, and it does not follow is_default either: it takes the account
     * carrying the most live templates, that is the environment the shop really
     * works in.
     *
     * @return int account_id (never negative; 0 = single-account / legacy)
     */
    public static function resolve_account_id_for_catalog(int $account_id, string $context): int
    {
        if ($account_id > 0) {
            return $account_id;
        }
        if (self::account_count() < 2) {
            return 0;
        }

        static $busiest = null;
        if ($busiest === null) {
            global $wpdb;
            $busiest = (int) $wpdb->get_var(
                "SELECT account_id FROM {$wpdb->prefix}lflister_templates WHERE account_id > 0 AND (deleted_at IS NULL OR deleted_at = 0) GROUP BY account_id ORDER BY COUNT(*) DESC, account_id ASC LIMIT 1"
            );
        }
        if ($busiest > 0) {
            lflister_log('[LaFactory Lister WC] ' . $context . ': no account given, using #' . $busiest
                . ' (most templates) instead of the default account');
        }
        return $busiest;
    }

    /**
     * Account for a SELLER call.
     *
     * Catalogue data such as GetCategories belongs to no seller. GetSellerList,
     * GetOrders and GetMemberMessages do: they
     * return the data of the token owner.
     *
     * The arbitration is the same, since there is no better choice when nobody
     * names an account, but the function is separate: the log states the
     * nature of the call, and changing one does not touch the other.
     *
     * @return int account_id (never negative; 0 = single-account / legacy)
     */
    public static function resolve_account_id_for_seller_api(int $account_id, string $context): int
    {
        return self::resolve_account_id_for_catalog($account_id, 'seller API: ' . $context);
    }

    /**
     * Set an account as default.
     */
    public static function set_default(int $account_id): void
    {
        global $wpdb;
        $table = LFLISTER_DB::table('accounts');
        $wpdb->update($table, ['is_default' => 'N'], ['is_default' => 'Y']);
        $wpdb->update($table, ['is_default' => 'Y'], ['account_id' => $account_id]);
    }

    /**
     * Disconnect (delete) an account.
     */
    public static function disconnect(int $account_id): void
    {
        global $wpdb;
        // The row goes, the identity stays: a reconnection of the same seller
        // gets a new account_id, and adopt_retired_accounts() hands it back
        // everything the old one owned (products, templates, orders, queue).
        $was_default = (self::get_account($account_id)['is_default'] ?? 'N') === 'Y';
        self::remember_identity($account_id);
        $wpdb->delete(LFLISTER_DB::table('accounts'), ['account_id' => $account_id]);
        // The shop keeps a default account: the oldest one left takes over.
        if ($was_default) {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table names are written in the query.
            $next = (int)$wpdb->get_var("SELECT MIN(account_id) FROM {$wpdb->prefix}lflister_accounts");
            if ($next > 0) {
                self::set_default($next);
            }
        }
    }

    const IDENTITIES_OPTION = 'lflister_account_identities';

    /**
     * Record which eBay seller, in which environment, an account_id stands for.
     */
    private static function remember_identity(int $account_id): void
    {
        $row = self::get_account($account_id);
        $seller = $row ? trim((string)($row['seller_id'] ?? '')) : '';
        if ($seller === '') {
            return;
        }
        $known = get_option(self::IDENTITIES_OPTION, []);
        $known = is_array($known) ? $known : [];
        $known[$account_id] = ['seller_id' => $seller, 'listing_mode' => (string)$row['listing_mode']];
        update_option(self::IDENTITIES_OPTION, $known, false);
    }

    /**
     * Merge duplicate rows of one seller into the row that is kept.
     *
     * Same hand-over as a reconnection: the identity of every duplicate is
     * recorded, its row deleted, then $keeper adopts what the duplicates own
     * (products, templates, listings, orders). The adoption reads WooCommerce
     * orders, so it waits for `init` when called earlier (migrations run on
     * plugins_loaded).
     *
     * @param int[] $duplicate_ids account ids to delete
     */
    public static function retire_duplicates(array $duplicate_ids, int $keeper): void
    {
        global $wpdb;
        foreach ($duplicate_ids as $duplicate_id) {
            $duplicate_id = (int)$duplicate_id;
            if ($duplicate_id <= 0 || $duplicate_id === $keeper) {
                continue;
            }
            self::remember_identity($duplicate_id);
            $wpdb->delete(LFLISTER_DB::table('accounts'), ['account_id' => $duplicate_id]);
        }
        if (did_action('init')) {
            self::adopt_retired_accounts($keeper);
            return;
        }
        add_action('init', static function () use ($keeper): void {
            self::adopt_retired_accounts($keeper);
        });
    }

    /**
     * Give a (re)connected seller back everything its retired account ids own.
     *
     * A disconnected account is deleted, so reconnecting the same seller in the
     * same environment creates a new account_id, while products, templates,
     * orders and the import queue carry the retired one. Matching on the new
     * id alone would re-import those products as duplicates and leave order
     * lines without a product. Every retired id of the same seller and
     * environment is re-pointed to $account_id, in every plugin table that
     * carries an account_id column (read from the schema, not from a list) and
     * in the product and order meta.
     *
     * @return int number of retired account ids adopted
     */
    public static function adopt_retired_accounts(int $account_id): int
    {
        self::remember_identity($account_id);
        $known = get_option(self::IDENTITIES_OPTION, []);
        $me = is_array($known) ? ($known[$account_id] ?? null) : null;
        if (!$me) {
            return 0;
        }
        $adopted = 0;
        foreach ($known as $retired_id => $identity) {
            $retired_id = (int)$retired_id;
            if ($retired_id === $account_id || !is_array($identity)
                || ($identity['seller_id'] ?? '') !== $me['seller_id']
                || ($identity['listing_mode'] ?? '') !== $me['listing_mode']
                || self::get_account($retired_id)) {
                continue;
            }
            self::repoint_account($retired_id, $account_id);
            unset($known[$retired_id]);
            $adopted++;
        }
        if ($adopted > 0) {
            update_option(self::IDENTITIES_OPTION, $known, false);
            lflister_log(sprintf('[LaFactory Lister WC] account %d adopted %d retired account id(s) of seller %s',
                $account_id, $adopted, $me['seller_id']));
        }
        return $adopted;
    }

    private static function repoint_account(int $from, int $to): void
    {
        global $wpdb;
        $like = $wpdb->esc_like($wpdb->prefix . 'lflister_') . '%';
        foreach ((array)$wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s', $like)) as $table) {
            if ($table === LFLISTER_DB::table('accounts')) {
                continue;
            }
            if ($wpdb->get_var($wpdb->prepare('SHOW COLUMNS FROM %i LIKE %s', $table, 'account_id'))) {
                $wpdb->update($table, ['account_id' => $to], ['account_id' => $from]);
            }
        }
        $product_ids = get_posts([
            'post_type'      => ['product', 'product_variation'],
            'post_status'    => 'any',
            'fields'         => 'ids',
            'posts_per_page' => -1,
            'meta_key'       => '_lflister_ebay_account_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one-off, on reconnection only.
            'meta_value'     => (string)$from, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- one-off, on reconnection only.
        ]);
        foreach ($product_ids as $product_id) {
            update_post_meta((int)$product_id, '_lflister_ebay_account_id', $to);
        }
        if (function_exists('wc_get_order')) {
            // The orders of the retired account only, read from the order
            // store in use. wc_get_orders() ignores meta_query on the post
            // store and returned EVERY order of the shop, web orders included,
            // each one re-saved with this account.
            $hpos = class_exists('Automattic\WooCommerce\Utilities\OrderUtil')
                && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
            if ($hpos) {
                $order_ids = (array)$wpdb->get_col($wpdb->prepare(
                    "SELECT DISTINCT order_id FROM {$wpdb->prefix}wc_orders_meta WHERE meta_key = %s AND meta_value = %s",
                    '_lflister_account_id',
                    (string)$from
                ));
            } else {
                $order_ids = (array)$wpdb->get_col($wpdb->prepare(
                    "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s",
                    '_lflister_account_id',
                    (string)$from
                ));
            }
            foreach ($order_ids as $order_id) {
                $order = wc_get_order((int)$order_id);
                if (!$order) {
                    continue;
                }
                $order->update_meta_data('_lflister_account_id', (string)$to);
                $order->save();
            }
        }
    }

    /**
     * Return the configured RuName, falling back when an empty option shadows
     * the application default.
     */
    private static function resolve_ru_name(bool $sandbox): string
    {
        $option_key = $sandbox ? 'sandbox_ru_name' : 'ru_name';
        $fallback   = $sandbox ? LFLISTER_SANDBOX_RU_NAME : LFLISTER_APP_RU_NAME;
        $configured = trim((string)LFLISTER_Settings::get($option_key, ''));

        return $configured !== '' ? $configured : trim((string)$fallback);
    }

    /**
     * True when this site must mint its eBay tokens through the token broker.
     *
     * A site that holds the application secret keeps talking to eBay directly:
     * one of ours, whose wp-config.php or environment carries the Cert ID, or a
     * merchant who registered their own eBay application and saved their keys.
     * Every other site goes through the broker on lafactory.com, which holds
     * the secret.
     *
     * Minting is the ONLY thing that needs the secret: with a user token, the
     * Trading API answers without any application header. Everything else
     * this plugin does keeps working with no credential of ours on the
     * merchant's disk.
     */
    private static function via_broker(bool $sandbox): bool
    {
        $creds = LFLISTER_Plugin::get_credentials($sandbox);

        return trim((string)($creds['cert_id'] ?? '')) === '';
    }

    /**
     * Same answer, for callers outside this class.
     *
     * The setup notice asks it before telling a merchant that four application
     * credentials are missing: on a site the broker serves, those four are OUR
     * business and the merchant has nothing to fill in.
     */
    public static function mints_through_broker(bool $sandbox): bool
    {
        return self::via_broker($sandbox)
            && defined('LFLISTER_OAUTH_BROKER_URL')
            && trim((string)LFLISTER_OAUTH_BROKER_URL) !== '';
    }


    /**
     * One call to the token broker.
     *
     * The site URL is what the broker judges; the answer carries eBay's own
     * token response, never a secret.
     *
     * @param array<string,string> $params
     * @return array{ok: bool, error: string, message: string, url?: string, ebay?: array}
     */
    private static function broker(string $action, array $params, bool $sandbox): array
    {
        $response = wp_remote_post(LFLISTER_OAUTH_BROKER_URL, [
            'timeout' => 25,
            'headers' => ['accept' => 'application/json'],
            'body'    => $params + [
                'action'      => $action,
                'product'     => 'lafactory-lister-for-ebay',
                'platform'    => 'wordpress',
                'sandbox'     => $sandbox ? '1' : '0',
                'site_url'    => home_url('/'),
            ]
            ,
        ]);

        if (is_wp_error($response)) {
            return ['ok' => false, 'error' => 'broker_unreachable', 'message' => $response->get_error_message()];
        }

        $data = json_decode((string)wp_remote_retrieve_body($response), true);
        if (!is_array($data)) {
            return ['ok' => false, 'error' => 'broker_unreachable', 'message' => ''];
        }

        return $data + ['ok' => false, 'error' => '', 'message' => ''];
    }

    /**
     * Turn a broker refusal into one admin notice code, and log the reason.
     *
     * The code is also parked for a minute, because the OAuth callback learns
     * of the refusal in a request that ends in a redirect and cannot carry the
     * reason back on its own.
     */
    private static function broker_notice(array $broker): string
    {
        $codes = [
            'broker_unavailable'    => 'broker_unreachable',
            'broker_unreachable'    => 'broker_unreachable',
            'quota_exceeded'        => 'broker_quota',
        ];
        $error = (string)($broker['error'] ?? '');
        $code  = $codes[$error] ?? 'broker_refused';

        lflister_log('[LaFactory Lister WC] OAuth broker refused: ' . $error
            . ' ' . mb_substr((string)($broker['message'] ?? ''), 0, 200, 'UTF-8'));
        set_transient('lflister_oauth_broker_notice', $code, MINUTE_IN_SECONDS);

        return $code;
    }

    /**
     * Exchange authorization code for tokens.
     */
    public static function exchange_code(string $code, int $account_id = 0, ?bool $frozen_sandbox = null): int
    {
        $sandbox = $frozen_sandbox !== null ? $frozen_sandbox : LFLISTER_Plugin::is_sandbox();

        if (self::via_broker($sandbox)) {
            // This site holds no application secret: the broker on
            // lafactory.com exchanges the code. The
            // redirect_uri is our own RuName, which only the broker knows.
            $broker = self::broker('exchange', [
                'code'  => $code,
                'scope' => self::OAUTH_SCOPES,
            ], $sandbox);
            $data = (!empty($broker['ok']) && is_array($broker['ebay'] ?? null)) ? $broker['ebay'] : null;
            if (empty($data['access_token'])) {
                self::broker_notice($broker);
                return 0;
            }
        } else {
            $creds = LFLISTER_Plugin::get_credentials($sandbox);
            if (trim((string)$creds['app_id']) === '' || trim((string)$creds['cert_id']) === '') {
                lflister_log('[LaFactory Lister WC] OAuth exchange blocked: application credentials are incomplete.');
                return 0;
            }

            $endpoint = $sandbox
                ? 'https://api.sandbox.ebay.com/identity/v1/oauth2/token'
                : 'https://api.ebay.com/identity/v1/oauth2/token';

            $ru_name = self::resolve_ru_name($sandbox);

            $body = [
                'grant_type'   => 'authorization_code',
                'code'         => $code,
                'redirect_uri' => $ru_name,
            ];

            $auth_header = base64_encode($creds['app_id'] . ':' . $creds['cert_id']);

            $response = wp_remote_post($endpoint, [
                'headers' => [
                    'Authorization' => 'Basic ' . $auth_header,
                    'Content-Type'  => 'application/x-www-form-urlencoded',
                ],
                'body'    => http_build_query($body),
                'timeout' => 30,
            ]);

            if (is_wp_error($response)) {
                lflister_log('[LaFactory Lister WC] OAuth exchange error: ' . $response->get_error_message());
                return 0;
            }

            $data = json_decode(wp_remote_retrieve_body($response), true);

            if (empty($data['access_token'])) {
                lflister_log('[LaFactory Lister WC] OAuth exchange failed: ' . wp_remote_retrieve_body($response));
                return 0;
            }
        }

        global $wpdb;
        $table = LFLISTER_DB::table('accounts');

        $row = [
            'listing_mode'     => $sandbox ? 'S' : 'P',
            'access_token'     => $data['access_token'],
            'refresh_token'    => $data['refresh_token'] ?? '',
            'token_expires_at' => time() + (int)($data['expires_in'] ?? 7200),
            'connected_at'     => time(),
        ];
        // eBay sends the refresh token's lifetime (about 18 months) with the
        // authorization code grant ONLY, so it is stored here. Without it the
        // "reconnect required" notice cannot fire before the account expires.
        if (!empty($data['refresh_token_expires_in'])) {
            $row['refresh_token_expires_at'] = time() + (int)$data['refresh_token_expires_in'];
        }

        if ($account_id > 0) {
            $wpdb->update($table, $row, ['account_id' => $account_id]);
        } else {
            // Add the row as 'N', then call set_default(), which CLEARS the
            // other defaults, so there is never more than one default account.
            $row['is_default'] = 'N';
            $wpdb->insert($table, $row);
            $account_id = (int)$wpdb->insert_id;
            self::set_default($account_id);
        }

        // Fetch seller ID
        self::fetch_seller_id($account_id, $data['access_token'], $sandbox);

        // Unknown seller (eBay did not answer GetUser): nothing says whether
        // this is the account already connected or another one. Replacing
        // the other account of the environment on that guess would delete
        // the very seller being reconnected; the row stays as it is and the
        // next connection, with a known seller, merges it.
        if ((string)(self::get_account($account_id)['seller_id'] ?? '') === '') {
            lflister_log(sprintf('[LaFactory Lister WC][oauth] account #%d connected without a seller ID: other accounts left untouched', $account_id));
            return $account_id;
        }

        // Dedup: reconnecting the same seller (same listing_mode) merges into
        // the oldest row and drops the new one, rather than adding one account
        // per OAuth round.
        $account_id = self::dedupe_account($account_id);
        self::keep_one_account_per_environment($account_id);
        self::adopt_retired_accounts($account_id);

        return $account_id;
    }

    /**
     * Merges account $account_id into an older duplicate if there is
     * one (same seller_id + listing_mode). Returns the surviving account_id.
     */
    public static function dedupe_account(int $account_id): int
    {
        global $wpdb;
        $table = LFLISTER_DB::table('accounts');
        $row = self::get_account($account_id);
        if (!$row || (string)($row['seller_id'] ?? '') === '') {
            return $account_id;
        }
        $older = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}lflister_accounts WHERE seller_id = %s AND listing_mode = %s AND account_id < %d ORDER BY account_id ASC LIMIT 1",
            $row['seller_id'], $row['listing_mode'], $account_id
        ), ARRAY_A);
        if (!$older) {
            return $account_id;
        }
        $was_default = (($row['is_default'] ?? 'N') === 'Y') || (($older['is_default'] ?? 'N') === 'Y');
        $merged = [
            'access_token'     => $row['access_token'],
            'refresh_token'    => $row['refresh_token'],
            'token_expires_at' => (int)$row['token_expires_at'],
            'connected_at'     => (int)$row['connected_at'],
            'email'            => (string)($row['email'] ?? ''),
            'label'            => (string)($row['label'] ?? ''),
        ];
        if (!empty($row['refresh_token_expires_at'])) {
            $merged['refresh_token_expires_at'] = (int)$row['refresh_token_expires_at'];
        }
        $wpdb->update($table, $merged, ['account_id' => (int)$older['account_id']]);
        $wpdb->delete($table, ['account_id' => $account_id]);
        if ($was_default) {
            self::set_default((int)$older['account_id']);
        }
        return (int)$older['account_id'];
    }

    /**
     * Fresh access token for the REST calls (refreshed if expired or
     * expiring within 120s, mirroring the grace band of ApiClient::fromAccount).
     */
    public static function get_fresh_token(int $account_id): string
    {
        $account = self::get_account($account_id);
        if (!$account) {
            return '';
        }
        $exp = (int)($account['token_expires_at'] ?? 0);
        $now = time();
        if ($exp > 0 && ($exp - $now) < 120) {
            if (self::refresh_token($account_id)) {
                $account = self::get_account($account_id);
            } elseif ($exp <= $now) {
                return '';
            }
        }
        return (string)($account['access_token'] ?? '');
    }

    /**
     * Refresh an account's access token.
     */
    public static function refresh_token(int $account_id): bool
    {
        $account = self::get_account($account_id);
        if (!$account || empty($account['refresh_token'])) {
            return false;
        }

        $sandbox = $account['listing_mode'] !== 'P';

        if (self::via_broker($sandbox)) {
            // Minted by the broker on lafactory.com.
            //
            // A `scope` IS sent, unlike the direct call below: the broker
            // refuses a refresh without one. It is the very set this plugin
            // asked for when the account was connected (get_auth_url passes
            // OAUTH_SCOPES to the broker too), so it is never wider than what
            // the merchant granted and eBay cannot answer invalid_scope.
            $broker = self::broker('refresh', [
                'refresh_token' => $account['refresh_token'],
                'scope'         => self::OAUTH_SCOPES,
            ], $sandbox);
            $data = (!empty($broker['ok']) && is_array($broker['ebay'] ?? null)) ? $broker['ebay'] : null;
            if (empty($data['access_token'])) {
                lflister_log('[LaFactory Lister WC] refresh_token via broker FAIL account=' . $account_id
                    . ' error=' . (string)($broker['error'] ?? '?')
                    . ' body=' . mb_substr((string)($broker['message'] ?? ''), 0, 300, 'UTF-8'));
                return false;
            }
        } else {
            $creds = LFLISTER_Plugin::get_credentials($sandbox);
            if (trim((string)$creds['app_id']) === '' || trim((string)$creds['cert_id']) === '') {
                lflister_log('[LaFactory Lister WC] OAuth refresh blocked: application credentials are incomplete for account=' . $account_id);
                return false;
            }

            $endpoint = $sandbox
                ? 'https://api.sandbox.ebay.com/identity/v1/oauth2/token'
                : 'https://api.ebay.com/identity/v1/oauth2/token';

            $auth_header = base64_encode($creds['app_id'] . ':' . $creds['cert_id']);

            $response = wp_remote_post($endpoint, [
                'headers' => [
                    'Authorization' => 'Basic ' . $auth_header,
                    'Content-Type'  => 'application/x-www-form-urlencoded',
                ],
                // NO `scope` on a refresh.
                //
                // The token was granted only the scopes the merchant approved at
                // connection time. Asking for every scope of OAUTH_SCOPES again at
                // refresh time asks for more than was granted, and eBay answers
                // invalid_scope. RFC 6749 section 6: an omitted scope carries the
                // original scope over.
                'body' => http_build_query([
                    'grant_type'    => 'refresh_token',
                    'refresh_token' => $account['refresh_token'],
                ]),
                'timeout' => 30,
            ]);

            if (is_wp_error($response)) {
                return false;
            }

            $data = json_decode(wp_remote_retrieve_body($response), true);
            if (empty($data['access_token'])) {
                // Log the failure to track down why an account disconnects. An
                // account that comes back disconnected on its own is not normal:
                // the connection is meant to be permanent.
                $err = is_array($data) ? wp_json_encode($data) : (string)wp_remote_retrieve_body($response);
                lflister_log('[LaFactory Lister WC] refresh_token FAIL account=' . $account_id
                    . ' status=' . wp_remote_retrieve_response_code($response)
                    . ' body=' . mb_substr($err, 0, 300, 'UTF-8'));
                return false;
            }
        }

        global $wpdb;
        // Critical: eBay can return a NEW refresh_token (rolling refresh) with
        // its own expiry. Without saving it, the old refresh_token stays in use
        // until it hard-expires after ~18 months and the account is permanently
        // disconnected.
        $update = [
            'access_token'     => $data['access_token'],
            'token_expires_at' => time() + (int)($data['expires_in'] ?? 7200),
        ];
        if (!empty($data['refresh_token'])) {
            $update['refresh_token'] = $data['refresh_token'];
        }
        if (!empty($data['refresh_token_expires_in'])) {
            // Schema: refresh_token_expires_at may not exist on an older schema
            // (see class-lflister-db.php). The column is checked first so the
            // refresh does not break there.
            $has_col = $wpdb->get_var(
                "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='{$wpdb->prefix}lflister_accounts' AND COLUMN_NAME='refresh_token_expires_at'"
            );
            if ((int)$has_col > 0) {
                $update['refresh_token_expires_at'] = time() + (int)$data['refresh_token_expires_in'];
            }
        }
        $wpdb->update(LFLISTER_DB::table('accounts'), $update, ['account_id' => $account_id]);
        lflister_log('[LaFactory Lister WC] refresh_token OK account=' . $account_id
            . ' rotated=' . (!empty($data['refresh_token']) ? 'yes' : 'no'));

        return true;
    }

    /**
     * Get OAuth2 authorization URL.
     */
    public static function get_auth_url(): string
    {
        $sandbox = LFLISTER_Plugin::is_sandbox();

        if (self::via_broker($sandbox)) {
            // This site holds no application secret, so it cannot name a
            // client id nor a RuName: the broker builds the whole consent URL
            // and signs the state itself. The csrf it is handed is the flow id
            // below, and the relay echoes it back as `state`, so
            // handle_callback() resolves the same transient as the direct path.
            //
            // Hex, not wp_generate_uuid4(): the broker's csrf grammar is
            // [A-Za-z0-9]{16,128}, and a UUID's dashes are refused.
            $flow_id  = bin2hex(random_bytes(16));
            $flow_key = 'lflister_oauth_flow_' . hash('sha256', $flow_id);
            if (!set_transient($flow_key, [
                'sandbox'    => $sandbox,
                'user_id'    => get_current_user_id(),
                'nonce'      => wp_create_nonce('lflister_oauth'),
                'created_at' => time(),
            ], 15 * MINUTE_IN_SECONDS)) {
                return admin_url('admin.php?page=lflister-settings&tab=accounts&lflister_notice=oauth_state_store_failed');
            }

            $broker = self::broker('authorize', [
                'csrf'          => $flow_id,
                // The relay returns to the admin of this install wherever
                // WordPress lives, root or subdirectory. Its grammar accepts
                // no sibling endpoint and no traversal.
                'callback_path' => (string)(wp_parse_url(admin_url('admin.php'), PHP_URL_PATH) ?: '/wp-admin/admin.php'),
                'admin_prefix'  => 'lflister',
                'scope'         => self::OAUTH_SCOPES,
            ], $sandbox);

            if (empty($broker['ok']) || empty($broker['url'])) {
                delete_transient($flow_key);
                return admin_url('admin.php?page=lflister-settings&tab=accounts&lflister_notice=' . self::broker_notice($broker));
            }

            return (string)$broker['url'];
        }

        $creds = LFLISTER_Plugin::get_credentials($sandbox);

        $base = $sandbox
            ? 'https://auth.sandbox.ebay.com/oauth2/authorize'
            : 'https://auth.ebay.com/oauth2/authorize';

        $ru_name      = self::resolve_ru_name($sandbox);

        if (empty($creds['app_id']) || empty($creds['cert_id']) || $ru_name === '') {
            return admin_url('admin.php?page=lflister-settings&tab=accounts&lflister_notice=oauth_config_missing');
        }

        // WordPress nonces are deterministic for a user/time window, so they
        // cannot distinguish two concurrent OAuth tabs opened in different
        // environments. The state carries a unique opaque flow ID; the
        // environment and the WP nonce remain server-side and are consumed once.
        $flow_id = wp_generate_uuid4();
        $flow_key = 'lflister_oauth_flow_' . hash('sha256', $flow_id);
        $flow = [
            'sandbox' => $sandbox,
            'user_id' => get_current_user_id(),
            'nonce' => wp_create_nonce('lflister_oauth'),
            'created_at' => time(),
        ];
        if (!set_transient($flow_key, $flow, 15 * MINUTE_IN_SECONDS)) {
            return admin_url('admin.php?page=lflister-settings&tab=accounts&lflister_notice=oauth_state_store_failed');
        }
        // The RuName's accepted URL points at this site
        // (admin.php?page=lflister-settings&lflister_action=oauth_callback), so eBay hands
        // the flow ID straight back and handle_callback() resolves it.
        $state = $flow_id;

        $scope = self::OAUTH_SCOPES;

        return $base . '?' . http_build_query([
            'client_id'     => $creds['app_id'],
            'redirect_uri'  => $ru_name,
            'response_type' => 'code',
            'scope'         => $scope,
            'state'         => $state,
        ]);
    }

    /**
     * Fetches and deletes the flow record named by a flow ID. Returns null
     * when there is none or when it lacks a field the callback needs.
     */
    private static function consume_oauth_flow(string $flow_id): ?array
    {
        if ($flow_id === '') {
            return null;
        }
        $flow_key = 'lflister_oauth_flow_' . hash('sha256', $flow_id);
        $flow     = get_transient($flow_key);
        delete_transient($flow_key);
        if (!is_array($flow) || empty($flow['nonce']) || !isset($flow['user_id']) || !array_key_exists('sandbox', $flow)) {
            return null;
        }
        return $flow;
    }

    /**
     * Handle the return from eBay's consent screen.
     *
     * eBay hands back only `state` and `code`. `state` is the opaque flow ID
     * issued by get_auth_url() to this user; the flow record it names is kept
     * server-side for 15 minutes, holds the nonce created when the flow
     * started, and is consumed here on first use. Each check below stops the
     * request on its own; `code` is read only once all of them have passed.
     * A request without `state` is not a callback and is left to the screen.
     */
    public static function handle_callback(): void
    {
        if (!isset($_GET['state'])) {
            return;
        }
        $flow_id = sanitize_text_field(wp_unslash((string) $_GET['state']));
        $flow    = self::consume_oauth_flow($flow_id);
        $invalid = __('Invalid or expired OAuth state. Click Connect eBay Account again.', 'lafactory-lister-for-ebay');

        if ($flow === null) {
            wp_die(esc_html($invalid));
        }
        if (!wp_verify_nonce((string) $flow['nonce'], 'lflister_oauth')) {
            wp_die(esc_html($invalid));
        }
        if ((int) $flow['user_id'] !== get_current_user_id()) {
            wp_die(esc_html($invalid));
        }
        if (!current_user_can('manage_woocommerce')) {
            wp_die(esc_html($invalid));
        }
        if (!isset($_GET['code']) || $_GET['code'] === '') {
            wp_die(esc_html__('OAuth callback missing authorization code.', 'lafactory-lister-for-ebay'));
        }
        $code = sanitize_text_field(wp_unslash((string) $_GET['code']));
        $account_id = self::exchange_code($code, 0, (bool)$flow['sandbox']);

        if ($account_id) {
            wp_safe_redirect(admin_url('admin.php?page=lflister-settings&tab=accounts&lflister_notice=connected'));
        } else {
            // A broker refusal names a reason the merchant can act on. It is
            // parked by broker_notice() because this request ends in a redirect.
            $parked = (string)get_transient('lflister_oauth_broker_notice');
            if ($parked !== '') {
                delete_transient('lflister_oauth_broker_notice');
                wp_safe_redirect(admin_url('admin.php?page=lflister-settings&tab=accounts&lflister_notice=' . rawurlencode($parked)));
                exit;
            }
            wp_safe_redirect(admin_url('admin.php?page=lflister-settings&tab=accounts&lflister_notice=error'));
        }
        exit;
    }

    /**
     * Refresh every account whose access_token is within `$buffer` seconds
     * of expiry (or already expired) but still has a refresh_token. Called
     * hourly by the WP-cron `lflister_token_refresh_cron` event.
     */
    public static function refresh_all_due_tokens(int $buffer = 600): int
    {
        global $wpdb;
        $rows  = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT account_id FROM {$wpdb->prefix}lflister_accounts
                 WHERE refresh_token IS NOT NULL AND refresh_token <> ''
                   AND token_expires_at < %d",
                time() + $buffer
            ),
            ARRAY_A
        );
        $refreshed = 0;
        foreach ((array)$rows as $row) {
            if (self::refresh_token((int)$row['account_id'])) {
                $refreshed++;
            }
        }
        lflister_log('[LaFactory Lister WC] refresh_all_due_tokens: ' . $refreshed . '/' . count((array)$rows) . ' refreshed');
        return $refreshed;
    }

    /**
     * Fetch the seller ID for an account using GetUser API.
     */
    private static function fetch_seller_id(int $account_id, string $access_token, bool $sandbox): void
    {
        try {
            $creds = LFLISTER_Plugin::get_credentials($sandbox);
            $client = new \LFLister\Api\ApiClient([
                'app_id'  => $creds['app_id'],
                'cert_id' => $creds['cert_id'],
                'dev_id'  => $creds['dev_id'],
                'token'   => $access_token,
                'site_id' => (int)LFLISTER_Settings::get('site_id', 0),
                'sandbox' => $sandbox,
            ]);

            $result = $client->request('GetUser', []);
            $seller_id = $result['User']['UserID'] ?? '';
            $email     = $result['User']['Email'] ?? '';

            if ($seller_id) {
                global $wpdb;
                $wpdb->update(LFLISTER_DB::table('accounts'), [
                    'seller_id' => $seller_id,
                    'email'     => $email,
                    'label'     => $seller_id,
                ], ['account_id' => $account_id]);
            }
        } catch (\Exception $e) {
            lflister_log('[LaFactory Lister WC] Failed to fetch seller ID: ' . $e->getMessage());
        }
    }

    /**
     * Check if we're connected to eBay.
     */
    public static function is_connected(): bool
    {
        $account = self::get_default_account();
        if ($account && !empty($account['access_token'])) {
            return true;
        }
        // Fallback: check legacy token
        $sandbox = \LFLISTER_Plugin::is_sandbox();
        $token = get_option($sandbox ? 'lflister_sandbox_token' : 'lflister_token', '');
        return !empty($token);
    }
}
