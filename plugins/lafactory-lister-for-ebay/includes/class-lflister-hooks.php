<?php
/**
 * Handlers for the WooCommerce hooks that fire when a product is saved, when
 * its stock changes and when it is deleted.
 */

defined('ABSPATH') || exit;

class LFLISTER_Hooks
{
    /** Per-request recursion guard keyed by product ID. */
    private static $syncing_products = [];

    /**
     * Automatic pushes held while an order import transaction is open, keyed
     * so each product is pushed once, in the order the hooks fired. null when
     * nothing is held. eBay cannot be rolled back with the database: a push
     * made before COMMIT survives a failed import, and for the last unit it
     * ends the listing for good.
     *
     * @var array<string,array{0:string,1:int}>|null
     */
    private static $held_pushes = null;

    /** Hold the automatic pushes until release_held_pushes() or drop_held_pushes(). */
    public static function hold_pushes(): void
    {
        self::$held_pushes = [];
    }

    /** Run the held pushes against the committed state, then stop holding. */
    public static function release_held_pushes(): void
    {
        $held = self::$held_pushes ?? [];
        self::$held_pushes = null;
        foreach ($held as [$handler, $product_id]) {
            if ($handler === 'save') {
                self::on_product_save($product_id);
                continue;
            }
            $product = wc_get_product($product_id);
            if ($product) {
                self::on_stock_change($product);
            }
        }
    }

    /** Forget the held pushes: the transaction that caused them rolled back. */
    public static function drop_held_pushes(): void
    {
        self::$held_pushes = null;
    }

    /** Automatic Woo hooks must not push while eBay is the source of truth. */
    private static function allows_woo_push(): bool
    {
        return sanitize_key((string)get_option('lflister_sync_direction', 'bidirectional')) !== 'ebay_to_woo';
    }

    /**
     * "Sync inventory to eBay" (Settings > Sync). Off, no automatic path
     * pushes a quantity or ends a listing for its stock: the real-time hook,
     * its retry and the product save obey it as the cron does.
     */
    private static function allows_stock_push(): bool
    {
        return LFLISTER_Settings::get('sync_inventory', 'Y') === 'Y';
    }

    /**
     * Hook: product stock changed - sync to eBay.
     * Fires on woocommerce_product_set_stock / woocommerce_variation_set_stock.
     */
    public static function on_stock_change($product): void
    {
        if (!self::allows_woo_push() || !self::allows_stock_push()) return;
        if (!$product instanceof \WC_Product) return;

        $product_id = $product->get_id();

        // For variations, sync the parent
        if ($product->is_type('variation')) {
            $product_id = $product->get_parent_id();
        }

        // The parent computes the same quantity as any of its variations.
        if (self::$held_pushes !== null) {
            self::$held_pushes['stock:' . $product_id] = ['stock', $product_id];
            return;
        }

        // The quantity pushed is the one of the product actually listed (the
        // parent for a variation), not the one of the variation that moved.
        // Quantity 0 ends the listing, so pushing the stock of a single sold-out
        // variation would close a listing whose other sizes are still in stock.
        $listed = $product->is_type('variation') ? wc_get_product($product_id) : $product;
        if (!$listed) return;
        $new_qty = LFLISTER_Export::effective_stock($listed);
        $variation_listings_only = false;
        if ($new_qty === null) {
            // Stock is unmanaged on the listed product: the quantity means
            // nothing, only availability does. A variable parent still in
            // stock has variations that move one by one: its multi-variation
            // listings are pushed per SKU, nothing else.
            if ($listed->is_in_stock()) {
                if (!$listed->is_type('variable')) return;
                $variation_listings_only = true;
                $new_qty = 1;
            } else {
                $new_qty = 0;
            }
        }

        // Don't sync if no active listing
        global $wpdb;
        $has_listing = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}lflister_listings WHERE product_id = %d AND status = 'Active'",
            $product_id
        ));

        if ($has_listing) {
            // This hook fires inside WooCommerce's own stock reduction, in the
            // buyer's checkout request. An exception escaping here would abort
            // the order status transition (emails skipped, _reduced_stock never
            // written, the product decremented twice on the next attempt).
            $operation_report = null;
            try {
                LFLISTER_Sync::sync_product_stock($product_id, $new_qty, 'auto', 0, [], $operation_report, $variation_listings_only);
            } catch (\Throwable $e) {
                lflister_log('[LaFactory Lister WC] stock hook: product #' . $product_id . ': ' . $e->getMessage());
                // Record the failure in the sync log, like the report below.
                LFLISTER_Sync::log_event('stock_hook', LFLISTER_Sync::STATUS_ERROR,
                    sprintf('Product #%d: stock push crashed: %s', $product_id, $e->getMessage()));
                return;
            }
            // A busy account, a missing account, an eBay refusal or "eBay
            // accepted, local mirror failed" goes to the sync log, where the
            // merchant can see it.
            $failed = (int)($operation_report['failed'] ?? 0);
            $busy   = (int)($operation_report['busy'] ?? 0);
            // A push refused because another mutation holds the account lock
            // is retried. Otherwise eBay keeps the old quantity until the stock
            // moves again, and after a sale that is the quantity that oversells.
            // The lock is held for the length of a request, so a few minutes
            // is enough, and the retry is bounded.
            if ($busy > 0) {
                self::schedule_stock_retry($product_id, 1);
            }
            if ($failed > 0 || $busy > 0) {
                LFLISTER_Sync::log_event(
                    'stock_hook',
                    $failed > 0 ? LFLISTER_Sync::STATUS_ERROR : LFLISTER_Sync::STATUS_WARNING,
                    '',
                    [
                        'products_synced' => (int)($operation_report['changed'] ?? 0),
                        'errors'          => implode("\n", (array)($operation_report['errors'] ?? [])),
                        'details'         => sprintf(
                            'Product #%d, quantity %d: %d attempted, %d changed, %d failed, %d busy, %d unchanged, %d held by template switches, %d accepted by eBay but not mirrored locally',
                            $product_id,
                            $new_qty,
                            (int)($operation_report['attempted'] ?? 0),
                            (int)($operation_report['changed'] ?? 0),
                            $failed,
                            $busy,
                            (int)($operation_report['noop'] ?? 0),
                            (int)($operation_report['skipped'] ?? 0),
                            count((array)($operation_report['remote_changed_local_failed_listing_ids'] ?? []))
                        ),
                    ]
                );
            }
        }
    }

    /**
     * Hook: stock status changed (woocommerce_product_set_stock_status /
     * woocommerce_variation_set_stock_status).
     *
     * A product that does not manage stock fires no quantity hook: marking it
     * "Out of stock" only fires this one. A managed product is left to
     * on_stock_change(), which its quantity hook already calls, so a sale
     * that empties the stock is pushed once, not twice.
     *
     * @param int|string       $product_id
     * @param string           $stock_status
     * @param \WC_Product|null $product
     */
    public static function on_stock_status_change($product_id, $stock_status = '', $product = null): void
    {
        if (!$product instanceof \WC_Product) {
            $product = function_exists('wc_get_product') ? wc_get_product((int)$product_id) : null;
        }
        if (!$product instanceof \WC_Product || $product->managing_stock()) {
            return;
        }
        self::on_stock_change($product);
    }

    /** Attempts of the deferred retry, and the delay before each one. */
    const STOCK_RETRY_DELAYS = [1 => 180, 2 => 600, 3 => 1800];

    /**
     * Re-arm a stock push that lost the account lock.
     */
    public static function schedule_stock_retry(int $product_id, int $attempt): void
    {
        if ($product_id <= 0 || !isset(self::STOCK_RETRY_DELAYS[$attempt])) {
            return;
        }
        $args = [$product_id, $attempt];
        if (wp_next_scheduled('lflister_retry_stock_push', $args)) {
            return;
        }
        wp_schedule_single_event(time() + self::STOCK_RETRY_DELAYS[$attempt], 'lflister_retry_stock_push', $args);
    }

    /**
     * The deferred push itself. It reads the stock as it stands now, never
     * the value that was current when the lock was refused.
     */
    public static function retry_stock_push(int $product_id, int $attempt = 1): void
    {
        if (!self::allows_woo_push() || !self::allows_stock_push()) return;
        $product = function_exists('wc_get_product') ? wc_get_product($product_id) : null;
        if (!$product) return;

        $qty = LFLISTER_Export::effective_stock($product);
        $variation_listings_only = false;
        if ($qty === null) {
            // Same rule as on_stock_change().
            if ($product->is_in_stock()) {
                if (!$product->is_type('variable')) return;
                $variation_listings_only = true;
                $qty = 1;
            } else {
                $qty = 0;
            }
        }

        $report = null;
        try {
            LFLISTER_Sync::sync_product_stock($product_id, (int)$qty, 'auto', 0, [], $report, $variation_listings_only);
        } catch (\Throwable $e) {
            LFLISTER_Sync::log_event('stock_hook', LFLISTER_Sync::STATUS_ERROR,
                sprintf('Product #%d: deferred stock push crashed: %s', $product_id, $e->getMessage()));
            return;
        }
        if ((int)($report['busy'] ?? 0) > 0) {
            self::schedule_stock_retry($product_id, $attempt + 1);
            if (!isset(self::STOCK_RETRY_DELAYS[$attempt + 1])) {
                LFLISTER_Sync::log_event('stock_hook', LFLISTER_Sync::STATUS_ERROR, '', [
                    'details' => sprintf(
                        'Product #%d: quantity %d never reached eBay, the account stayed busy for %d attempts.',
                        $product_id, (int)$qty, $attempt
                    ),
                ]);
            }
        }
    }

    /**
     * Hook: product saved - sync changes to eBay if listed.
     * Fires on woocommerce_update_product.
     */
    public static function on_product_save(int $product_id, string $trigger = 'auto'): array
    {
        $report = [
            'ok' => true,
            'code' => '',
            'product_id' => $product_id,
            'attempted' => 0,
            'confirmed' => 0,
            'failed' => 0,
            'skipped' => 0,   // listings held back by a template switch
            'errors' => [],
            'warnings' => [], // pictures hotlinked after a failed EPS upload
            'results' => [],
        ];
        if (!self::allows_woo_push()) {
            $report['code'] = 'woo_push_disabled';
            return $report;
        }
        if ($product_id <= 0) {
            $report['ok'] = false;
            $report['code'] = 'invalid_product_id';
            $report['errors'][] = __('Invalid product ID.', 'lafactory-lister-for-ebay');
            return $report;
        }
        if ($trigger === 'auto' && self::$held_pushes !== null) {
            self::$held_pushes['save:' . $product_id] = ['save', $product_id];
            $report['code'] = 'held_until_commit';
            return $report;
        }
        if (isset(self::$syncing_products[$product_id])) {
            $report['ok'] = false;
            $report['code'] = 'reentrant_product_sync';
            $report['errors'][] = __('This product is already being synchronized in the current request.', 'lafactory-lister-for-ebay');
            return $report;
        }

        self::$syncing_products[$product_id] = true;
        try {
            global $wpdb;
            // `t.*, l.*` in this order: both tables carry site_id, currency,
            // listing_type, status and ebay_quantity_override,
            // and the listing's own values must win. A listing live on one
            // marketplace whose template later moved to another is revised
            // with its own site header and currency, as in sync_product_stock()
            // and the status pull. A listing whose own site is still NULL
            // (imported before the sync filled it) falls back to the
            // template's, never to NULL.
            $listings = $wpdb->get_results($wpdb->prepare(
                "SELECT t.*, l.*, COALESCE(l.site_id, t.site_id) AS site_id FROM {$wpdb->prefix}lflister_listings l
                 JOIN {$wpdb->prefix}lflister_templates t ON l.template_id = t.template_id
                 WHERE l.product_id = %d AND l.status = 'Active'",
                $product_id
            ), ARRAY_A) ?: [];
            if (empty($listings)) return $report;

            $product = wc_get_product($product_id);
            if (!$product) {
                $report['ok'] = false;
                $report['code'] = 'product_not_found';
                $report['errors'][] = __('Product not found.', 'lafactory-lister-for-ebay');
                return $report;
            }

            // The template switches (sync_enabled, sync_price, sync_stock,
            // sync_title) apply here as they do to the cron and the stock hook,
            // so a frozen price or title does not leave on a product save.
            // Best offer thresholds derive from the price, so they follow it.
            $section_by_channel = [
                'price' => ['price', 'best_offer'],
                'title' => ['title'],
                'stock' => ['quantity'],
            ];
            $all_sections = ['title', 'price', 'quantity', 'description', 'shipping', 'images', 'specifics', 'best_offer'];
            foreach ($listings as $listing) {
                $listing_id = (int)($listing['id'] ?? 0);
                $template_id = (int)($listing['template_id'] ?? 0);
                // Same convention as sync_product_stock().
                // A 'manual' trigger is an operator asking for this push now;
                // the template switches govern the automatic hook only.
                if ($trigger === 'auto' && LFLISTER_Sync::sync_skip_reason($template_id, 'stock') === 'sync_disabled') {
                    // Automatic sync is off for this template: nothing leaves.
                    $report['skipped']++;
                    $report['results'][] = ['ok' => true, 'listing_id' => $listing_id, 'code' => 'sync_disabled'];
                    continue;
                }
                $allowed_sections = $all_sections;
                $frozen_channels = [];
                if ($trigger === 'auto') {
                    foreach ($section_by_channel as $channel => $channel_sections) {
                        // "Sync inventory to eBay" off freezes the stock
                        // channel of every template.
                        if (LFLISTER_Sync::sync_skip_reason($template_id, $channel) !== ''
                            || ($channel === 'stock' && !self::allows_stock_push())) {
                            $frozen_channels[] = $channel;
                            $allowed_sections = array_values(array_diff($allowed_sections, $channel_sections));
                        }
                    }
                }
                $report['attempted']++;
                try {
                    // The exact listing owns its seller account and environment.
                    $hook_account = \LFLISTER_OAuth::resolve_account_id(
                        (int)($listing['account_id'] ?? 0),
                        'ReviseItem product hook ' . $listing['ebay_item_id']
                    );
                    // 0 means "the single connected account".
                    if ($hook_account === 0) {
                        $hook_account = \LFLISTER_OAuth::listing_account_id(0);
                    }
                    if ($hook_account <= 0) {
                        throw new \RuntimeException(esc_html__('No exact eBay account is linked to this listing.', 'lafactory-lister-for-ebay'));
                    }
                    if (LFLISTER_Sync::claim_mutation_lock('account:' . $hook_account) === null) {
                        $message = __('Another eBay mutation is already running for this account.', 'lafactory-lister-for-ebay');
                        $report['failed']++;
                        $report['results'][] = ['ok' => false, 'listing_id' => $listing_id, 'code' => 'mutation_busy', 'error' => $message];
                        $report['errors'][] = $message;
                        continue;
                    }

                    $product_data = LFLISTER_Export::build_product_data($product, $listing);
                    $product_data['ebay_item_id'] = $listing['ebay_item_id'];
                    $client = \LFLister\Api\ApiClient::fromAccount(
                        $hook_account,
                        null,
                        (int)$listing['site_id']
                    );
                    $currency = LFLISTER_Pricing::get_currency($listing);
                    $credentials = $client->credentialsXml();
                    $image_failures = [];
                    $images_map = LFLISTER_Export::upload_images([$product_id => $product_data], $client, $listing, $image_failures);
                    // A picture eBay refused to host is hotlinked instead. The
                    // merchant reads it in the report and the log.
                    foreach ($image_failures as $image_failure) {
                        $image_message = sprintf(
                            'Picture %s could not be hosted on eBay and was hotlinked instead: %s',
                            (string)$image_failure['url'], (string)$image_failure['message']
                        );
                        $report['warnings'][] = $image_message;
                        LFLISTER_Sync::log_event('eps_upload', LFLISTER_Sync::STATUS_WARNING,
                            sprintf('product #%d, item %s: %s', $product_id, (string)$listing['ebay_item_id'], $image_message));
                    }
                    // A multi-variation listing carries its price and quantity
                    // per SKU, and ReviseItem sends neither. Without this, editing
                    // a variation would change nothing on eBay, and the drift
                    // detector, which reads the parent price, would not catch it.
                    // The template switches reach the per-SKU push too.
                    $variation_push = LFLISTER_Sync::sync_variation_listing($listing, $hook_account, $frozen_channels);
                    if (!$variation_push['ok']) {
                        throw new \RuntimeException(esc_html($variation_push['error']));
                    }
                    $revise_sections = $allowed_sections;
                    if (!empty($variation_push['variation_listing'])) {
                        // Price and quantity have just left per SKU; eBay
                        // refuses them at item level on a multi-variation
                        // listing. The other sections (title, description,
                        // pictures, shipping, specifics) still go through
                        // ReviseItem, or a variable product's edits never
                        // reach eBay.
                        $revise_sections = array_values(array_diff($revise_sections, ['price', 'quantity', 'best_offer']));
                    }

                    $confirmed = $revise_sections === [] ? true : LFLISTER_Export::revise_item_smart(
                        $product_data,
                        $listing,
                        $images_map,
                        $credentials,
                        $currency,
                        $client,
                        $revise_sections // frozen sections never leave
                    );
                    if (!$confirmed && $trigger === 'auto' && !empty($product_data['_lflister_sold_out'])) {
                        // WooCommerce saves the product before it fires
                        // *_set_stock: the last unit sold, and on_stock_change()
                        // is about to end the listing. Not a failed revision.
                        // A manual revise still reports the refusal.
                        $report['skipped']++;
                        $report['results'][] = ['ok' => true, 'listing_id' => $listing_id, 'code' => 'sold_out'];
                        continue;
                    }
                    if (!$confirmed) {
                        // eBay's own sentence when revise_item_smart() recorded one.
                        $refusal = (string)($product_data['_lflister_last_error'] ?? '');
                        throw new \RuntimeException(esc_html($refusal !== '' ? $refusal : __('eBay did not confirm the listing revision.', 'lafactory-lister-for-ebay')));
                    }
                    $report['confirmed']++;
                    $report['results'][] = !empty($variation_push['variation_listing'])
                        ? ['ok' => true, 'listing_id' => $listing_id, 'code' => 'revised_variations',
                           'variations' => (int)$variation_push['pushed'], 'frozen' => $frozen_channels]
                        : ['ok' => true, 'listing_id' => $listing_id, 'code' => 'revised', 'frozen' => $frozen_channels];
                    // Also when nothing had to leave: a merchant who puts back
                    // the price eBay still holds after a refusal ends with the
                    // two sides in agreement, and the refusal is over.
                    if ($listing_id > 0 && (string)($listing['last_error'] ?? '') !== '') {
                        $wpdb->update(LFLISTER_DB::table('listings'), ['last_error' => ''], ['id' => $listing_id]);
                    }
                } catch (\Throwable $e) {
                    $report['failed']++;
                    $report['errors'][] = $e->getMessage();
                    $report['results'][] = [
                        'ok' => false,
                        'listing_id' => $listing_id,
                        'code' => 'remote_error',
                        'error' => $e->getMessage(),
                    ];
                    lflister_log("[LaFactory Lister WC] Auto-revise failed for product #{$product_id}: " . $e->getMessage());
                    // The automatic trigger has no caller to read this report:
                    // a product saved at a price eBay refuses kept its old
                    // price on eBay and left no trace on the listing. The
                    // refusal is written on the listing, its status untouched
                    // (the listing is still live), and in the sync log.
                    if ($listing_id > 0) {
                        $wpdb->update(
                            LFLISTER_DB::table('listings'),
                            ['last_error' => mb_substr($e->getMessage(), 0, 2000, 'UTF-8'), 'last_sync' => time()],
                            ['id' => $listing_id]
                        );
                    }
                    LFLISTER_Sync::log_event('product_save', LFLISTER_Sync::STATUS_ERROR, sprintf(
                        'product #%d, item %s: %s',
                        $product_id, (string)($listing['ebay_item_id'] ?? ''), $e->getMessage()
                    ));
                }
            }

            $report['errors'] = array_values(array_unique(array_filter(array_map('strval', $report['errors']))));
            $report['ok'] = $report['failed'] === 0;
            if (!$report['ok']) {
                $failure_codes = array_values(array_filter(array_map(
                    static function (array $result): string { return empty($result['ok']) ? (string)($result['code'] ?? 'remote_error') : ''; },
                    $report['results']
                )));
                $report['code'] = !empty($failure_codes) && empty(array_diff($failure_codes, ['mutation_busy']))
                    ? 'mutation_busy'
                    : 'remote_error';
            }
            return $report;
        } finally {
            unset(self::$syncing_products[$product_id]);
        }
    }
    /**
     * Hook: product moved to the trash - end its eBay listings.
     * Fires on wp_trash_post. A trashed product is off sale in the shop: left
     * online, the listing keeps selling it. The rows stay (Ended), so a
     * restored product keeps its history and its UUID lineage. An end eBay
     * refuses is asked again by every sync run while the product stays in
     * the trash (LFLISTER_Sync::end_listings_of_removed_products).
     */
    public static function on_product_trash(int $post_id): void
    {
        if (get_post_type($post_id) !== 'product' || !self::allows_woo_push()) return;

        global $wpdb;
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}lflister_listings WHERE product_id = %d AND status = 'Active'",
            $post_id
        ));
        foreach ((array)$ids as $id) {
            $result = LFLISTER_Export::end_listing_by_id((int)$id);
            if (empty($result['ok'])) {
                LFLISTER_Sync::log_event('product_trash', LFLISTER_Sync::STATUS_ERROR, sprintf(
                    'Product #%d moved to the trash: listing #%d is still live, eBay did not confirm EndItem: %s',
                    $post_id, (int)$id, implode('; ', (array)($result['errors'] ?? []))));
            }
        }
    }

    /**
     * Hook: product deleted - end eBay listings.
     * Fires on before_delete_post.
     */
    public static function on_product_delete(int $post_id): void
    {
        if (get_post_type($post_id) !== 'product') return;

        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, status FROM {$wpdb->prefix}lflister_listings WHERE product_id = %d",
            $post_id
        ), ARRAY_A) ?: [];

        if (self::allows_woo_push()) {
            foreach ($rows as $row) {
                if ((string)$row['status'] !== 'Active') {
                    continue;
                }
                $result = LFLISTER_Export::end_listing_by_id((int)$row['id']);
                if (empty($result['ok'])) {
                    lflister_log(sprintf(
                        '[LaFactory Lister WC] Product delete retained listing #%d because eBay did not confirm EndItem: %s',
                        (int)$row['id'],
                        implode('; ', (array)($result['errors'] ?? []))
                    ));
                }
            }
        }

        $wpdb->delete(LFLISTER_DB::table('template_products'), ['product_id' => $post_id]);
        // Ended/history rows can go with the product. An Active row whose
        // EndItem failed is retained instead of making a live eBay listing
        // disappear from the local register; every sync run asks eBay again
        // (LFLISTER_Sync::end_listings_of_removed_products).
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->prefix}lflister_listings WHERE product_id = %d AND status <> 'Active'",
            $post_id
        ));
    }
}
