<?php
/**
 * Export engine - WooCommerce products to eBay listings.
 */

defined('ABSPATH') || exit;

class LFLISTER_Export
{
    /**
     * A product eBay refused or that never reached eBay: counted as a failure
     * with its reason, not only listed in `errors`, or the publish screen
     * reports "0 failed" for a batch eBay turned down entirely.
     */
    private static function note_ebay_failure(array &$result, int $pid, string $message): void
    {
        $result['errors'][] = $message;
        $result['failures'][$pid] = $message;
        $result['failed'] = count($result['failures']);
    }

    /**
     * Effective stock of a WooCommerce product.
     *
     * Returns null when the product does NOT manage stock (manage_stock=no):
     * the quantity does not exist in that case, only is_in_stock() means
     * anything. Confusing the two (`get_stock_quantity() ?? 0`) makes an
     * unlimited product look out of stock.
     *
     * Variable product: the sum of the variation stocks when they manage
     * stock, null otherwise (the parent decides through is_in_stock()).
     * Variations whose stock the parent manages share ONE pool: it counts
     * once, not once per variation.
     */
    public static function effective_stock(\WC_Product $product): ?int
    {
        if ($product->is_type('variable')) {
            $total = null;
            $pool = false;
            foreach ($product->get_children() as $vid) {
                $var = wc_get_product($vid);
                if (!$var || !$var->managing_stock()) continue;
                if ($var->get_manage_stock() === 'parent') {
                    $pool = true;
                    continue;
                }
                $total = (int)$total + (int)($var->get_stock_quantity() ?? 0);
            }
            if ($pool) {
                $total = (int)$total + (int)($product->get_stock_quantity() ?? 0);
            }
            if ($total !== null) return $total;
            return $product->managing_stock() ? (int)($product->get_stock_quantity() ?? 0) : null;
        }
        if (!$product->managing_stock()) return null;
        return (int)($product->get_stock_quantity() ?? 0);
    }

    /**
     * The quantity one variation can sell, the one rule shared by the
     * publication, the stock push and the preview. Its own stock, or the
     * parent's pool when the parent manages it (each variation can sell the
     * whole pool, the next push aligns them all); unmanaged, 1 when in stock,
     * as for a simple product (listing_qty()).
     *
     * The pool is read on the parent: a variation object keeps the parent
     * stock it was loaded with, so the variation a shop sale just loaded
     * still says 10 when the parent says 8.
     */
    public static function variation_stock(\WC_Product $variation): int
    {
        if ($variation->get_manage_stock() === 'parent') {
            $parent = wc_get_product($variation->get_parent_id());
            return $parent ? max(0, (int)($parent->get_stock_quantity() ?? 0)) : 0;
        }
        if ($variation->managing_stock()) {
            return max(0, (int)($variation->get_stock_quantity() ?? 0));
        }
        return $variation->is_in_stock() ? 1 : 0;
    }

    /**
     * Whether a variation belongs on the eBay listing: a disabled one (status
     * private) is not for sale in the shop. Publication and the per-SKU push
     * share this rule, so eBay is never asked to move a SKU it was not given.
     */
    public static function variation_is_listable(\WC_Product $variation): bool
    {
        return $variation->get_status() !== 'private';
    }

    /**
     * The quantity one variation goes out with: its stock, capped by the
     * template as the stock push caps it (LFLISTER_Sync::variation_inventory()).
     */
    public static function variation_listing_qty(array $var, array $template): int
    {
        return LFLISTER_Sync::cap_qty_by_template(
            ['ebay_quantity_override' => 0],
            [
                'qty_mode'               => $template['qty_mode'] ?? 'auto',
                'qty_fixed'              => $template['qty_fixed'] ?? 1,
                'ebay_quantity_override' => $template['ebay_quantity_override'] ?? 0,
            ],
            max(0, (int)($var['stock'] ?? 0))
        );
    }

    /**
     * An eBay listing costs insertion fees. Publishing (or relisting) a
     * product that is out of stock, still a draft or out of the catalogue
     * means paying for a listing that cannot sell - and if it sells anyway,
     * for an order that cannot be honoured. The refusal happens up front,
     * with a readable reason, rather than sending the product to eBay and
     * sorting the errors out afterwards.
     *
     * @return bool true when the product can legitimately go online
     */
    public static function product_is_publishable(\WC_Product $product): bool
    {
        return self::publish_refusal_reason($product) === '';
    }

    /**
     * Machine-readable reason for the publication refusal ('' = publishable).
     * A stable key, meant for the logs and the reports (cron, publication_audit()).
     */
    public static function publish_refusal_reason(\WC_Product $product): string
    {
        $status = $product->get_status();
        if (!in_array($status, ['publish', 'private'], true)) {
            return 'product_status_' . $status;
        }
        if (!$product->is_in_stock()) {
            return 'wc_out_of_stock';
        }
        $stock = self::effective_stock($product);
        if ($stock !== null && $stock <= 0) {
            return 'stock_0';
        }
        return '';
    }

    /**
     * User-facing message for the publication refusal. Always say WHICH
     * product and WHY: a publish silently ignored is worse than an error.
     */
    public static function publish_refusal_message(\WC_Product $product): string
    {
        switch (self::publish_refusal_reason($product)) {
            case 'wc_out_of_stock':
            case 'stock_0':
                return sprintf(
                    /* translators: 1: product name, 2: product id */
                    __('"%1$s" (#%2$d) is out of stock in WooCommerce - not published. eBay listings cost insertion fees, so an unsellable product is never put online. Restock it, then publish.', 'lafactory-lister-for-ebay'), esc_html($product->get_name()), (int)$product->get_id());
            case '':
                return '';
            default:
                return sprintf(
                    /* translators: 1: product name, 2: product id, 3: WooCommerce post status */
                    __('"%1$s" (#%2$d) is not published in WooCommerce (status: %3$s) - not sent to eBay.', 'lafactory-lister-for-ebay'), esc_html($product->get_name()), (int)$product->get_id(), esc_html($product->get_status()));
        }
    }

    /**
     * The status is read FROM THE DATABASE, never from the $template array
     * handed over by the caller: in a long batch that array was loaded
     * minutes ago, and a "stop" decided meanwhile would be ignored.
     *
     * A template that cannot be found, or is soft-deleted, counts as STOPPED:
     * the worst case must be a loud refusal, never a phantom listing that
     * costs fees.
     */
    public static function template_is_stopped(int $template_id): bool
    {
        global $wpdb;
        if ($template_id <= 0) return true;
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT status, deleted_at FROM {$wpdb->prefix}lflister_templates WHERE template_id = %d",
            $template_id
        ), ARRAY_A);
        if (!$row) return true;
        if (!empty($row['deleted_at'])) return true;
        return (string)$row['status'] !== 'A';
    }

    /**
     * Central publication gate: the ONLY place that decides whether a
     * (template, product) pair may go to eBay.
     *
     * Two distinct levels, never to be confused:
     *
     *   - STOPPED TEMPLATE = ABSOLUTE block. No path publishes, including an
     *     explicit request from a human. A stopped
     *     template means no auto-relist and no listing left online.
     *   - ZERO STOCK / UNPUBLISHED PRODUCT = flat refusal on an AUTOMATIC
     *     path (cron, auto-relist, side effect), CONFIRMATION on an EXPLICIT
     *     request. An explicit request is far beyond a typo, so it is allowed
     *     once it is confirmed.
     *
     * @param int   $template_id
     * @param int   $product_id
     * @param array $gate ['origin' => 'manual'|'auto', 'confirmed' => bool]
     *                    origin defaults to 'auto': a caller that does not
     *                    declare itself is treated as automatic, so strict.
     * @return array{allowed:bool,needs_confirmation:bool,code:string,message:string,
     *               stock:?int,product_status:string,origin:string,
     *               template_id:int,product_id:int}
     */
    public static function publication_gate(int $template_id, int $product_id, array $gate = []): array
    {
        $origin    = (($gate['origin'] ?? 'auto') === 'manual') ? 'manual' : 'auto';
        $confirmed = !empty($gate['confirmed']);

        $verdict = [
            'allowed'            => true,
            'needs_confirmation' => false,
            'code'               => '',
            'message'            => '',
            'stock'              => null,
            'product_status'     => '',
            'origin'             => $origin,
            'template_id'        => $template_id,
            'product_id'         => $product_id,
        ];

        global $wpdb;
        $tpl = $template_id > 0 ? $wpdb->get_row($wpdb->prepare(
            "SELECT template_id, name, status, deleted_at FROM {$wpdb->prefix}lflister_templates WHERE template_id = %d",
            $template_id
        ), ARRAY_A) : null;

        if (!$tpl) {
            $verdict['allowed'] = false;
            $verdict['code']    = 'template_missing';
            $verdict['message'] = sprintf(
                /* translators: %d: template ID */
                __('Template #%d does not exist - nothing published.', 'lafactory-lister-for-ebay'), (int)$template_id);
            return $verdict;
        }

        if ((string)$tpl['status'] !== 'A' || !empty($tpl['deleted_at'])) {
            $verdict['allowed'] = false;
            $verdict['code']    = 'template_stopped';
            $verdict['message'] = sprintf(
                /* translators: 1: template name, 2: template ID */
                __('Template "%1$s" (#%2$d) is stopped: nothing is published from it, and its listings stay offline. Resume selling on the template first.', 'lafactory-lister-for-ebay'), esc_html((string)$tpl['name']), (int)$template_id);
            return $verdict;
        }

        $product = $product_id > 0 ? wc_get_product($product_id) : null;
        if (!$product) {
            $verdict['allowed'] = false;
            $verdict['code']    = 'product_missing';
            $verdict['message'] = sprintf(
                /* translators: %d: product ID */
                __('Product #%d does not exist in WooCommerce - nothing published.', 'lafactory-lister-for-ebay'), (int)$product_id);
            return $verdict;
        }

        // One stock rule for the whole plugin: publish_refusal_reason().
        // effective_stock() returns null when the product does not manage
        // stock - null is NOT a shortage, only is_in_stock() decides then.
        $verdict['stock']          = self::effective_stock($product);
        $verdict['product_status'] = $product->get_status();

        $reason = self::publish_refusal_reason($product);
        if ($reason === '') {
            return $verdict;
        }

        $disabled = strpos($reason, 'product_status_') === 0;
        $code     = $disabled ? 'product_disabled' : 'zero_stock';
        $why      = self::publish_refusal_message($product);

        if ($origin === 'auto') {
            // Cron, auto-relist, side effect: never, no discussion.
            $verdict['allowed'] = false;
            $verdict['code']    = $code;
            $verdict['message'] = $why . ' ' . __('Automatic publication paths never put an unsellable product online.', 'lafactory-lister-for-ebay');
            return $verdict;
        }
        if (!$confirmed) {
            $verdict['allowed']            = false;
            $verdict['needs_confirmation'] = true;
            $verdict['code']               = $code;
            $verdict['message']            = $why . ' ' . __('Confirm explicitly if you want it listed anyway.', 'lafactory-lister-for-ebay');
            return $verdict;
        }

        // Explicit request AND confirmed: it goes online, deliberately.
        $verdict['code']    = $code . '_confirmed';
        $verdict['message'] = $why . ' ' . __('Listed anyway on explicit confirmation.', 'lafactory-lister-for-ebay');
        return $verdict;
    }

    /**
     * Trace of a publication refusal. The journal has to answer "why did this
     * listing not go out?" without reading the code, and without depending on
     * a toast nobody saw.
     *
     * The verdict carries its own action name and its own journal line
     * (`log_action` / `log_detail`), so the same decision produces the same
     * trace wherever it comes from.
     */
    public static function log_publication_block(array $verdict): void
    {
        $action = (string)($verdict['log_action'] ?? 'publish_blocked');
        $line   = (string)($verdict['log_detail'] ?? '');
        if ($line === '') {
            $line = sprintf('tpl=%d product=%d origin=%s code=%s : %s',
                (int)($verdict['template_id'] ?? 0), (int)($verdict['product_id'] ?? 0),
                (string)($verdict['origin'] ?? '?'), (string)($verdict['code'] ?? '?'),
                (string)($verdict['message'] ?? ''));
        }

        lflister_log('[LaFactory Lister WC][' . $action . '] ' . $line);

        LFLISTER_Sync::log_event(
            $action,
            !empty($verdict['needs_confirmation']) ? LFLISTER_Sync::STATUS_WARNING : LFLISTER_Sync::STATUS_ERROR,
            $line
        );
    }

    /**
     * Sort a refusal.
     *
     * Three outcomes, never confused: published / SET ASIDE / refused. A
     * stopped template, zero stock or a disabled product are DELIBERATE
     * refusals: they are SET ASIDE and must never make a command exit in
     * error nor raise a cron alert. A missing template or product, on the
     * other hand, is a breakage: it counts as a failure.
     */
    private static function classify_refusal(array &$result, int $product_id, array $verdict): void
    {
        $message  = (string)($verdict['message'] ?? '');
        $severity = (string)($verdict['severity'] ?? '');
        if ($severity === '') {
            $severity = self::refusal_severity((string)($verdict['code'] ?? ''));
        }

        if ($severity === 'held') {
            $result['holds'][$product_id] = $message;
            $result['held']++;
            return;
        }

        $result['failures'][$product_id] = $message;
        $result['failed']++;
    }

    /**
     * SET ASIDE or FAILURE, from the code alone.
     *
     * Split out of classify_refusal() so that the PREVIEW can announce the
     * same severity as the execution without writing anything: a dry run
     * that counts refusals has to say which ones are deliberate (zero
     * stock) and which ones are setup breakages (missing compliance data, empty title).
     */
    public static function refusal_severity(string $code): string
    {
        $deliberate = ['template_stopped', 'zero_stock', 'product_disabled'];
        return in_array($code, $deliberate, true) ? 'held' : 'failed';
    }

    /**
     * What eBay will refuse anyway, checked locally.
     *
     * The description is NOT checked here: build_item_xml() already falls
     * back to the product name, so it cannot leave empty.
     *
     * The title remains: eBay refuses an empty <Title>, and the product will
     * never go online while it is empty. Better said before spending a call.
     *
     * @return string[] The refusal reasons. Empty = nothing blocking locally.
     */
    private static function preflight_errors(array $product_data, array $template): array
    {
        $errors = [];

        $raw_title = trim(wp_strip_all_tags((string)($product_data['product'] ?? '')));
        $prefix    = trim((string)($template['title_prefix'] ?? ''));
        $suffix    = trim((string)($template['title_suffix'] ?? ''));
        if (trim($prefix . $raw_title . $suffix) === '') {
            $errors[] = __('The listing title is empty: the product has no name and the template adds no prefix or suffix.', 'lafactory-lister-for-ebay');
        }

        // A template in "WooCommerce category mapping" mode sets no category
        // of its own: the product needs one mapped for this marketplace, the
        // same lookup as the XML builder, or eBay receives an empty CategoryID.
        if ((int)($template['category'] ?? 0) <= 0) {
            $site_id = (int)($template['site_id'] ?? 0);
            $mapped  = 0;
            foreach ((array)($product_data['category_ids'] ?? []) as $cid) {
                $mapped = LFLISTER_Categories::get_mapped_category((int)$cid, $site_id);
                if ($mapped > 0) {
                    break;
                }
            }
            if ($mapped <= 0) {
                $errors[] = __("No eBay category: the template sets none, and none of the product's WooCommerce categories is mapped for this marketplace. Pick an eBay category in the template, or import the mapping with Tools > Developer > Import category map CSV.", 'lafactory-lister-for-ebay');
            }
        }

        // Shipping: eBay refuses an item that names no way to ship it.
        if (($template['use_business_policies'] ?? 'N') === 'Y') {
            if (preg_replace('/\D+/', '', (string)($template['shipping_profile_id'] ?? '')) === '') {
                $errors[] = __('Business Policies are on but the template names no shipping profile. Pick one in the Shipping card of the template.', 'lafactory-lister-for-ebay');
            }
        } elseif (trim((string)($template['shippings'] ?? '')) === '') {
            $errors[] = __('No shipping service: pick the eBay shipping service in the Shipping card of the template, or turn on Business Policies.', 'lafactory-lister-for-ebay');
        }

        // No price is ever sent in the wrong currency: without a rate there
        // is no eBay price, and the merchant reads why.
        $missing_rate = LFLISTER_Pricing::missing_exchange_rate($template);
        if ($missing_rate) {
            $errors[] = sprintf(
                /* translators: 1: store currency code, 2: eBay marketplace currency code */
                __('The store sells in %1$s and this eBay marketplace in %2$s, and no %1$s to %2$s exchange rate is configured, so no eBay price can be computed. Provide the rate with the lflister_currency_rate filter, or list on a marketplace that sells in %1$s.', 'lafactory-lister-for-ebay'),
                $missing_rate[0], $missing_rate[1]
            );
        }

        $is_variation_listing = ($template['use_variations'] ?? 'N') === 'Y' && !empty($product_data['variations']);
        if (!$is_variation_listing && (float)($product_data['price'] ?? 0) <= 0) {
            $errors[] = __('The product has no WooCommerce price, so it has no eBay price either. Set its price in WooCommerce first.', 'lafactory-lister-for-ebay');
        }

        // A multi-variation listing is kept in sync per SKU: a variation
        // without a SKU of its own (WooCommerce then returns the parent's) can
        // never have its stock or price moved, and eBay refuses the whole
        // listing for a variation priced 0 or set to "Any" on an axis.
        if ($is_variation_listing) {
            $parent_sku = trim((string)($product_data['product_code'] ?? ''));
            $seen = [];
            $no_sku = $no_price = $any_value = [];
            foreach ((array)$product_data['variations'] as $variation) {
                $attributes = (array)($variation['attributes'] ?? []);
                $label = implode(' / ', array_filter(array_map('strval', $attributes), 'strlen'));
                $label = $label !== '' ? $label : '#' . (int)($variation['variation_id'] ?? 0);
                $sku = trim((string)($variation['sku'] ?? ''));
                if ($sku === '' || $sku === $parent_sku || isset($seen[$sku])) {
                    $no_sku[] = $label;
                }
                $seen[$sku] = true;
                if ((float)($variation['price'] ?? 0) <= 0) {
                    $no_price[] = $label;
                }
                if (in_array('', array_map('strval', $attributes), true)) {
                    $any_value[] = $label;
                }
            }
            if ($no_sku) {
                /* translators: %s: comma-separated list of variations */
                $errors[] = sprintf(__('These variations have no SKU of their own: %s. eBay needs a distinct SKU on every variation to keep its stock and price in sync; set one in the Variations tab of the product.', 'lafactory-lister-for-ebay'), implode(', ', $no_sku));
            }
            if ($no_price) {
                /* translators: %s: comma-separated list of variations */
                $errors[] = sprintf(__('These variations have no price: %s. eBay refuses the whole listing for one of them.', 'lafactory-lister-for-ebay'), implode(', ', $no_price));
            }
            if ($any_value) {
                /* translators: %s: comma-separated list of variations */
                $errors[] = sprintf(__('These variations are set to "Any" for an attribute: %s. eBay needs one value per attribute on every variation.', 'lafactory-lister-for-ebay'), implode(', ', $any_value));
            }
        }

        return $errors;
    }

    /**
     * What forbids the WHOLE batch, before the first product.
     *
     * Two refusals: no eBay token configured, and an ambiguous account
     * (several accounts connected, the template names none). A dry run
     * that ignores them announces N publications that NO call can make, so
     * they live here and both paths call them.
     *
     * @return array{ok:bool,code:string,fatal:string,account_id:int}
     */
    public static function batch_gate(array $template): array
    {
        $out = ['ok' => true, 'code' => '', 'fatal' => '', 'account_id' => 0];

        if (!LFLISTER_Settings::has_token()) {
            $out['ok']    = false;
            $out['code']  = 'no_token';
            $out['fatal'] = __('No eBay API token configured.', 'lafactory-lister-for-ebay');
            return $out;
        }

        // Credentials are per account. Without an explicit account_id and
        // with two accounts connected, publishing means publishing under the
        // wrong seller, silently. It is refused.
        $account_id = \LFLISTER_OAuth::resolve_account_id(
            (int)($template['account_id'] ?? 0),
            'AddItem (template #' . (int)($template['template_id'] ?? 0) . ')'
        );
        if ($account_id < 0) {
            $out['ok']    = false;
            $out['code']  = 'account_ambiguous';
            $out['fatal'] = (string)($GLOBALS['_lflister_last_ebay_error']
                ?? __('Ambiguous eBay account: several accounts are connected and the template specifies none.', 'lafactory-lister-for-ebay'));
            return $out;
        }

        $out['account_id'] = $account_id;
        return $out;
    }

    /**
     * THE publication verdict of a (template, product) pair. A single
     * decision point, for the preview as well as for the execution.
     *
     * Every per-product gate has to live here. A gate written straight into
     * export_products() would be invisible to the preview, and the SAME
     * product, at the SAME second, would then get two opposite verdicts:
     * the dry run announcing "WOULD ADDITEM" where the execution refuses. A
     * preview that announces 40 publications when 40 are about to be refused
     * is worse than no preview at all.
     *
     * What is decided here, in the exact order of the execution:
     *   1. `publication_gate()`: stopped / missing template, missing /
     *      disabled / zero-stock product.
     *   3. Local preflight (FIRST publication only).
     *
     * The checks after the gate only apply to an AddItem, deliberately: a
     * listing that is ALREADY online goes out as a ReviseItem, and refusing
     * it a price correction does not make it compliant - it only stops the
     * merchant from working. A compliance gap is then returned in `warnings`
     * and journalled, without blocking.
     *
     * @param array $ctx ['product_data' => array, 'existing' => ?array] - the
     *                   context already computed by the caller, so it is not
     *                   computed twice. Absent = computed here (preview path).
     * @return array the verdict of publication_gate(), enriched with:
     *               ebay_operation, ebay_item_id, listing_status, severity
     *               ('held'|'failed'|''), warnings[], log_action, log_detail.
     */
    public static function listing_verdict(array $template, int $product_id, array $gate = [], array $ctx = []): array
    {
        global $wpdb;
        $tpl_id  = (int)($template['template_id'] ?? 0);
        $site_id = (int)($template['site_id'] ?? 0);

        $verdict = self::publication_gate($tpl_id, $product_id, $gate);
        $verdict['ebay_operation'] = 'AddItem';
        $verdict['ebay_item_id']   = '';
        $verdict['listing_status'] = '';
        $verdict['severity']       = '';
        $verdict['warnings']       = [];
        $verdict['log_action']     = 'publish_blocked';
        $verdict['log_detail']     = '';

        // The mirror row decides AddItem / ReviseItem / RelistItem. Same
        // read as export_products(), and same convention: an `ebay_item_id`
        // of 0 (an error row left by an earlier refusal) is NOT a live
        // listing, so it is an AddItem.
        $existing = array_key_exists('existing', $ctx)
            ? $ctx['existing']
            : $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}lflister_listings WHERE product_id = %d AND template_id = %d",
                $product_id, $tpl_id
            ), ARRAY_A);

        $verdict['ebay_item_id']   = (string)($existing['ebay_item_id'] ?? '');
        $verdict['listing_status'] = (string)($existing['status'] ?? '');
        $is_new = empty($existing['ebay_item_id']);
        $verdict['ebay_operation'] = $is_new
            ? 'AddItem'
            : ($verdict['listing_status'] === 'Ended' ? 'RelistItem' : 'ReviseItem');

        if (!$verdict['allowed']) {
            $verdict['severity'] = self::refusal_severity((string)$verdict['code']);
            return $verdict;
        }


        // ── Local preflight ─────────────────────────────────────────────────
        if ($is_new) {
            $product_data = $ctx['product_data'] ?? null;
            if (!is_array($product_data)) {
                $wc_product   = wc_get_product($product_id);
                $product_data = $wc_product
                    ? self::build_product_data($wc_product, $template)
                    : ['product_id' => $product_id, 'product' => ''];
            }
            $preflight = self::preflight_errors($product_data, $template);
            if (!empty($preflight)) {
                $joined = implode(' ; ', $preflight);
                $verdict['allowed']    = false;
                $verdict['code']       = 'preflight_failed';
                $verdict['message']    = sprintf(
                    /* translators: 1: product ID, 2: reason the listing cannot be built */
                    __('Product #%1$d: %2$s', 'lafactory-lister-for-ebay'), (int)$product_id, esc_html($joined));
                $verdict['severity']   = 'failed';
                $verdict['preflight']  = $preflight;
                $verdict['log_action'] = 'publish_refused';
                $verdict['log_detail'] = sprintf('template #%d product #%d : %s',
                    $tpl_id, $product_id, $joined);
                return $verdict;
            }
        }

        return $verdict;
    }


    /**
     * Dry run for export, relist and revise.
     *
     * No eBay call, no write: the publication verdict product by product,
     * exactly the one the real execution would apply. It calls
     * `listing_verdict()`, the same function as the execution, and replays
     * the same batch preconditions in the same order (stopped template,
     * token, ambiguous account).
     */
    public static function export_dry_run(array $template, array $product_ids, array $gate = []): array
    {
        $tpl_id = (int)($template['template_id'] ?? 0);
        $out = [
            'dry_run'     => true,
            'template_id' => $tpl_id,
            'origin'      => (($gate['origin'] ?? 'auto') === 'manual') ? 'manual' : 'auto',
            'confirmed'   => !empty($gate['confirmed']),
            'would_list'  => 0,
            'refused'     => 0,
            'held'        => 0,
            'failed'      => 0,
            'warnings'    => 0,
            'products'    => [],
        ];

        // Batch preconditions, in the exact order of export_products().
        $blocked = null;
        if (self::template_is_stopped($tpl_id)) {
            $verdict = self::publication_gate($tpl_id, (int)reset($product_ids), $gate);
            $out['blocked'] = $verdict;
            $blocked = ['code' => (string)$verdict['code'], 'message' => (string)$verdict['message']];
        } else {
            $bg = self::batch_gate($template);
            if (!$bg['ok']) {
                $out['fatal']      = $bg['fatal'];
                $out['fatal_code'] = $bg['code'];
                $blocked = ['code' => $bg['code'], 'message' => $bg['fatal']];
            }
        }

        // A batch refusal is a refusal OF EVERY product: the preview has to
        // enumerate them, otherwise `refused: 12` without a single `products`
        // row leaves the merchant guessing which ones.
        if ($blocked !== null) {
            $severity = self::refusal_severity($blocked['code']);
            foreach ($product_ids as $pid) {
                $out['products'][] = [
                    'product_id'         => (int)$pid,
                    'action'             => 'REFUSED',
                    'ebay_operation'     => '',
                    'ebay_item_id'       => '',
                    'listing_status'     => '',
                    'stock'              => null,
                    'product_status'     => '',
                    'code'               => $blocked['code'],
                    'severity'           => $severity,
                    'needs_confirmation' => false,
                    'message'            => $blocked['message'],
                    'warnings'           => [],
                ];
                $out['refused']++;
                $severity === 'held' ? $out['held']++ : $out['failed']++;
            }
            return $out;
        }

        foreach ($product_ids as $pid) {
            $verdict = self::listing_verdict($template, (int)$pid, $gate);
            $warnings = array_column($verdict['warnings'], 'message');
            // A relist sends the whole item, item specifics included, and is refused like a new listing.
            if ($verdict['allowed'] && in_array($verdict['ebay_operation'], ['AddItem', 'RelistItem'], true)) {
                foreach (self::missing_required_aspects($template, (int)$pid) as $aspect) {
                    $warnings[] = sprintf(
                        /* translators: %s: name of an item specific eBay requires in the listing category */
                        __('eBay requires the item specific "%s" in this category. Add a WooCommerce product attribute with that name, or eBay will refuse the listing.', 'lafactory-lister-for-ebay'),
                        $aspect
                    );
                }
            }

            $out['products'][] = [
                'product_id'         => (int)$pid,
                'action'             => $verdict['allowed']
                    ? 'WOULD ' . strtoupper($verdict['ebay_operation'])
                    : 'REFUSED',
                'ebay_operation'     => $verdict['ebay_operation'],
                'ebay_item_id'       => $verdict['ebay_item_id'],
                'listing_status'     => $verdict['listing_status'],
                'stock'              => $verdict['stock'],
                'product_status'     => $verdict['product_status'],
                'code'               => $verdict['code'],
                'severity'           => $verdict['allowed'] ? '' : (string)$verdict['severity'],
                'needs_confirmation' => (bool)$verdict['needs_confirmation'],
                'message'            => $verdict['message'],
                'warnings'           => $warnings,
            ];

            if ($verdict['allowed']) {
                $out['would_list']++;
            } else {
                $out['refused']++;
                $verdict['severity'] === 'held' ? $out['held']++ : $out['failed']++;
            }
            $out['warnings'] += count($warnings);
        }
        return $out;
    }

    /**
     * Required aspects of the template category that the product would not send.
     *
     * Item specifics come from the WooCommerce attributes, the template's
     * item_specifics and the variation axes. The aspect list is the cached one
     * of get_aspects(); when it cannot be fetched, nothing is reported, since a
     * preview must not invent a refusal.
     *
     * @return string[] aspect names as eBay spells them
     */
    public static function missing_required_aspects(array $template, int $product_id): array
    {
        $category_id = (int)($template['category'] ?? 0);
        $product     = $category_id > 0 && class_exists('LFLISTER_Categories') ? wc_get_product($product_id) : null;
        if (!$product) {
            return [];
        }
        $data = self::build_product_data($product, $template);
        $sent = [];
        foreach ((array)($data['product_features'] ?? []) as $feature) {
            if (!empty($feature['name']) && (string)($feature['value'] ?? '') !== '') {
                $sent[strtolower(trim((string)$feature['name']))] = true;
            }
        }
        foreach (preg_split('/[\n,]+/', (string)($template['item_specifics'] ?? '')) ?: [] as $line) {
            $name = trim((string)strtok((string)$line, '='));
            if ($name !== '') {
                $sent[strtolower($name)] = true;
            }
        }
        $json = json_decode((string)($template['item_specifics'] ?? ''), true);
        foreach (is_array($json) ? $json : [] as $spec) {
            if (is_array($spec) && !empty($spec['name'])) {
                $sent[strtolower(trim((string)$spec['name']))] = true;
            }
        }
        foreach ((array)($data['variations'] ?? []) as $variation) {
            foreach (array_keys((array)($variation['attributes'] ?? [])) as $key) {
                $sent[strtolower(str_replace(['attribute_', 'pa_'], '', (string)$key))] = true;
            }
            foreach (array_keys(self::variation_axes($variation)) as $axis_name) {
                $sent[strtolower($axis_name)] = true;
            }
        }

        $missing = [];
        foreach (LFLISTER_Categories::get_aspects($category_id, (int)($template['site_id'] ?? 0)) as $aspect) {
            $name     = (string)($aspect['aspect_name'] ?? $aspect['name'] ?? '');
            $required = $aspect['required'] ?? 'N';
            if ($name !== '' && ($required === 'Y' || $required === true) && !isset($sent[strtolower($name)])) {
                $missing[] = $name;
            }
        }
        return $missing;
    }

    /**
     * Dry run for end and bulk end. Lists the listings that
     * WOULD be closed, without calling EndItem.
     */
    public static function end_dry_run(array $product_ids, int $template_id): array
    {
        global $wpdb;
        $out = ['dry_run' => true, 'template_id' => $template_id,
                'would_end' => 0, 'listings' => []];
        foreach ($product_ids as $pid) {
            $row = $wpdb->get_row($wpdb->prepare(
                "SELECT ebay_item_id, status, ebay_quantity, title FROM {$wpdb->prefix}lflister_listings WHERE product_id = %d AND template_id = %d AND status = 'Active'",
                (int)$pid, $template_id
            ), ARRAY_A);
            if (!$row || empty($row['ebay_item_id'])) continue;
            $out['listings'][] = [
                'product_id'    => (int)$pid,
                'ebay_item_id'  => (string)$row['ebay_item_id'],
                'title'         => (string)$row['title'],
                'ebay_quantity' => (int)$row['ebay_quantity'],
                'action'        => 'WOULD END',
            ];
            $out['would_end']++;
        }
        return $out;
    }

    /**
     * Read-only audit of the gate. No eBay call.
     *
     * Three questions, three counters:
     *   - stopped_template_live : listings that still cost fees under a
     *     stopped template (the forgotten half of a "stop"),
     *   - unsellable_live       : listings online for a product that cannot
     *     be sold (out of stock, draft, deleted product),
     *   - orphan_listings       : listings whose product is NOT assigned to
     *     the template that published them. No template-scoped operation
     *     (bulk publish, relist candidates, sync) covers them.
     */
    public static function publication_audit(int $template_id = 0): array
    {
        global $wpdb;
        $tid = max(0, $template_id);

        $stopped = $wpdb->get_results($wpdb->prepare(
            "SELECT l.id, l.ebay_item_id, l.product_id, l.template_id, t.name AS template_name, t.status
               FROM {$wpdb->prefix}lflister_listings l
               LEFT JOIN {$wpdb->prefix}lflister_templates t ON t.template_id = l.template_id
              WHERE l.status = 'Active' AND l.ebay_item_id > 0
                AND (t.template_id IS NULL OR t.status <> 'A' OR t.deleted_at IS NOT NULL)
                AND (%d = 0 OR l.template_id = %d)
              ORDER BY l.template_id, l.id", $tid, $tid), ARRAY_A);

        $orphans = $wpdb->get_results($wpdb->prepare(
            "SELECT l.id, l.ebay_item_id, l.product_id, l.template_id
               FROM {$wpdb->prefix}lflister_listings l
               LEFT JOIN {$wpdb->prefix}lflister_template_products tp
                      ON tp.template_id = l.template_id AND tp.product_id = l.product_id
              WHERE l.ebay_item_id > 0 AND (tp.product_id IS NULL OR l.template_id = 0)
                AND (%d = 0 OR l.template_id = %d)
              ORDER BY l.id", $tid, $tid), ARRAY_A);

        $active = $wpdb->get_results($wpdb->prepare(
            "SELECT l.id, l.ebay_item_id, l.product_id, l.template_id
               FROM {$wpdb->prefix}lflister_listings l
              WHERE l.status = 'Active' AND l.ebay_item_id > 0 AND (%d = 0 OR l.template_id = %d)
              ORDER BY l.id", $tid, $tid), ARRAY_A);

        $unsellable = [];
        foreach ($active as $row) {
            $p = wc_get_product((int)$row['product_id']);
            if (!$p) {
                $unsellable[] = $row + ['reason' => 'product_missing', 'stock' => null];
                continue;
            }
            $reason = self::publish_refusal_reason($p);
            if ($reason !== '') {
                $unsellable[] = $row + ['reason' => $reason, 'stock' => self::effective_stock($p)];
            }
        }

        return [
            'scope'                 => $template_id > 0 ? ('template #' . $template_id) : 'all templates',
            'active_listings'       => count($active),
            'stopped_template_live' => count($stopped),
            'unsellable_live'       => count($unsellable),
            'orphan_listings'       => count($orphans),
            'details'               => [
                'stopped_template_live' => $stopped,
                'unsellable_live'       => $unsellable,
                'orphan_listings'       => $orphans,
            ],
        ];
    }

    /**
     * Why build_item_xml() returned an empty XML, in plain words. A silent
     * refusal is a bug: the user must be able to read the exact cause.
     */
    public static function xml_refusal_message(array $product, array $template): string
    {
        $price = LFLISTER_Pricing::calculate((float)($product['price'] ?? 0), $template);
        if ($price <= 0) {
            return sprintf(
                /* translators: 1: product name */
                __('"%1$s" was not listed: the computed eBay price is 0. Check the product price and the template price rules.', 'lafactory-lister-for-ebay'), esc_html((string)($product['product'] ?? '')));
        }
        return sprintf(
            /* translators: 1: product name */
            __('"%1$s" was not listed: the computed eBay quantity is 0. An eBay listing costs insertion fees, so an out-of-stock product is never put online - restock it first.', 'lafactory-lister-for-ebay'), esc_html((string)($product['product'] ?? '')));
    }

    /**
     * Quantity to put online for this product + this template.
     *
     * One computation shared by build_item_xml() and revise_item_smart(), so
     * both treat the "unmanaged stock" case the same way: a product that is
     * unlimited in WooCommerce never goes out as Quantity=0 on eBay.
     */
    public static function listing_qty(array $product, array $template): int
    {
        // A multi-variation listing holds the sum of its variations: eBay
        // reports that sum, and the stock push mirrors it (push_qty()).
        if (($template['use_variations'] ?? 'N') === 'Y' && !empty($product['variations'])) {
            $sum = 0;
            foreach ($product['variations'] as $var) {
                $sum += self::variation_listing_qty($var, $template);
            }
            return $sum;
        }
        // Unmanaged stock marked "Out of stock" in WooCommerce sells nothing:
        // 0, never the 1 or the fixed quantity below, which kept it live and
        // buyable on eBay.
        if (!empty($product['stock_unmanaged']) && array_key_exists('in_stock', $product) && !$product['in_stock']) {
            return 0;
        }
        if (($template['qty_mode'] ?? 'auto') === 'fixed') {
            // A fixed quantity is a CAP, as LFLISTER_Sync::cap_qty_by_template()
            // applies it. Returned as is, it would list 5 against a stock of
            // 2: the stock hook would push 2, the ReviseItem of the same admin
            // save would set eBay back to 5, and the shop would oversell.
            $fixed = max(1, (int)($template['qty_fixed'] ?? 1));
            if (!empty($product['stock_unmanaged'])) {
                return $fixed;
            }
            return max(0, min($fixed, (int)($product['amount'] ?? 0)));
        }
        $qty = max(0, (int)($product['amount'] ?? 0));
        // Unmanaged stock = unlimited in WooCommerce. eBay wants a number, so
        // 1 (the smallest sellable quantity) instead of 0 (a certain 515).
        if ($qty < 1 && !empty($product['stock_unmanaged'])) {
            $qty = 1;
        }
        return $qty;
    }

    /**
     * Export products to eBay using a template.
     *
     * Each product goes through listing_verdict() first. The ones that are
     * allowed are revised when they already have a live listing, and added
     * in batches otherwise.
     *
     * @param array $template   Template data
     * @param array $product_ids WC product IDs
     * @param array $gate       ['origin'=>'manual'|'auto','confirmed'=>bool].
     *                          See publication_gate(). Absent = 'auto' = strict.
     * @return array ['success' => int, 'errors' => string[], 'held' => int,
     *                'failed' => int, 'holds' => array, 'failures' => array,
     *                'fatal' => string]
     */
    public static function export_products(array $template, array $product_ids, array $gate = []): array
    {
        // The DELIBERATE refusals (stopped template, zero stock, disabled
        // product) and the REAL failures are kept apart. A caller that raised
        // an alert on every product that did not go out would cry wolf over
        // exactly what it was asked not to publish.
        $result = [
            'success'            => 0,
            'errors'             => [],   // everything that did not go out
            'refused'            => [],   // kept for backward compatibility
            'needs_confirmation' => [],
            'failed'             => 0,    // ABNORMAL failures
            'failures'           => [],   // product_id => reason
            'held'               => 0,    // DELIBERATE refusals
            'holds'              => [],   // product_id => reason
            // Published BUT not perfect (revised with incomplete compliance data).
            // Neither a silent success nor a failure: a named warning.
            'warnings'           => [],
            // product_id => ItemID of a listing found live on eBay and taken
            // over instead of being listed or relisted twice.
            'adopted'            => [],
            'fatal'              => '',   // nothing could even start
        ];

        // ── A STOPPED template is a first-class state ───────────────────────
        // This point is the bottleneck every publication path of the plugin
        // goes through (Publish button, Publish all, bulk relist, WC product
        // list row + bulk, auto-relist cron). Refusing HERE means
        // refusing everywhere, which is the only way to be exhaustive without
        // depending on the discipline of the callers.
        $tpl_id = (int)($template['template_id'] ?? 0);
        if (self::template_is_stopped($tpl_id)) {
            $verdict = self::publication_gate($tpl_id, (int)reset($product_ids), $gate);
            self::log_publication_block($verdict);
            $result['errors'][]  = $verdict['message'];
            $result['refused'][] = [
                'product_id' => 0,
                'reason'     => $verdict['code'],
                'message'    => $verdict['message'],
            ];
            // A stopped template is a DELIBERATE refusal: it is SET ASIDE.
            foreach ($product_ids as $_pid) {
                $result['holds'][(int)$_pid] = (string)$verdict['message'];
                $result['held']++;
            }
            $result['blocked'] = $verdict;
            return $result;
        }

        // cat_id=0 is valid when the template is in "auto" mode: the XML
        // builder already falls back to LFLISTER_Categories::get_mapped_category()
        // for each product. Blocking here would force the merchant to pick a
        // single category per template, which does not hold on a catalogue of
        // 10k+ products spread over 50 distinct WooCommerce categories.

        // A missing token and an ambiguous account live in batch_gate(),
        // shared with the preview, in the same order, with the same message
        // and the same journal line.
        $bg = self::batch_gate($template);
        if (!$bg['ok']) {
            $result['fatal']    = $bg['fatal'];
            $result['errors'][] = $bg['fatal'];
            LFLISTER_Sync::log_event('publish_refused', LFLISTER_Sync::STATUS_ERROR,
                sprintf('template #%d : %s', $tpl_id, $result['fatal']));
            return $result;
        }
        $tpl_account_id = (int)$bg['account_id'];
        if (LFLISTER_Sync::claim_mutation_lock('account:' . $tpl_account_id) === null) {
            $result['code'] = 'mutation_busy';
            $result['fatal'] = __('Another eBay mutation is already running for this account.', 'lafactory-lister-for-ebay');
            $result['errors'][] = $result['fatal'];
            LFLISTER_Sync::log_event('publish_busy', LFLISTER_Sync::STATUS_WARNING, $result['fatal']);
            return $result;
        }
        $client   = \LFLister\Api\ApiClient::fromSettings((int)$template['site_id'], null, $tpl_account_id);
        $currency = LFLISTER_Pricing::get_currency($template);
        $credentials = $client->credentialsXml();

        // Build product data batch
        $batch = [];
        global $wpdb;

        // ── SINGLE DECISION POINT ───────────────────────────────────────────
        // Every per-product refusal comes out of `listing_verdict()`, and
        // from nowhere else. This loop must hold ONE `continue` only, the one
        // in the `!$verdict['allowed']` block: adding a gate here instead of
        // in listing_verdict() hides it from the preview, and the preview
        // starts disagreeing with the execution on the same product.
        foreach ($product_ids as $product_id) {
            $wc_product   = wc_get_product($product_id);
            $product_data = $wc_product
                ? self::build_product_data($wc_product, $template)
                // Product gone: the verdict will say `product_missing`, but
                // save_listing_error() still needs an id.
                : ['product_id' => (int)$product_id, 'product' => ''];

            // Check existing listing
            $existing = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}lflister_listings WHERE product_id = %d AND template_id = %d",
                $product_id, $template['template_id']
            ), ARRAY_A);

            $verdict = self::listing_verdict($template, (int)$product_id, $gate, [
                'product_data' => $product_data,
                'existing'     => $existing,
            ]);

            if (!$verdict['allowed']) {
                $msg = (string)$verdict['message'];
                $result['errors'][]  = $msg;
                $result['refused'][] = [
                    'product_id' => (int)$product_id,
                    'reason'     => $verdict['code'],
                    'message'    => $msg,
                ];
                if (!empty($verdict['needs_confirmation'])) {
                    $result['needs_confirmation'][] = [
                        'product_id' => (int)$product_id,
                        'reason'     => $verdict['code'],
                        'message'    => $msg,
                    ];
                }
                self::log_publication_block($verdict);
                if (!$existing || (int)($existing['ebay_item_id'] ?? 0) === 0) {
                    // No live listing behind this row: it is (re)written as
                    // Error, so the reason shows on the Listings screen and
                    // not only in a toast.
                    self::save_listing_error($product_data, $template, $msg);
                } else {
                    // Real listing (typically 'Ended'): the reason is noted
                    // WITHOUT overwriting the status. Turning an 'Ended' into
                    // an 'Error' would skew the Ended counters of the
                    // dashboard and take the row out of the auto-relist pool.
                    $wpdb->update(LFLISTER_DB::table('listings'),
                        ['last_error' => mb_substr($msg, 0, 2000, 'UTF-8')],
                        ['id' => (int)$existing['id']]);
                }
                self::classify_refusal($result, (int)$product_id, $verdict);
                continue;
            }

            // Published but not perfect: a ReviseItem with a compliance gap
            // goes through, and says so.
            foreach ((array)$verdict['warnings'] as $warning) {
                LFLISTER_Sync::log_event(
                    (string)$warning['log_action'],
                    LFLISTER_Sync::STATUS_WARNING,
                    (string)$warning['log_detail']
                );
                $result['warnings'][] = [
                    'product_id' => (int)$product_id,
                    'reason'     => (string)$warning['code'],
                    'message'    => (string)$warning['message'],
                ];
            }

            $product_data['ebay_item_id'] = $existing['ebay_item_id'] ?? 0;
            $product_data['_listing_row'] = $existing;

            $batch[$product_id] = $product_data;
        }

        if (empty($batch)) return $result;

        // Upload images
        $image_failures = [];
        $images_map = self::upload_images($batch, $client, $template, $image_failures);
        // An EPS upload that fell back to a hotlink is a warning the
        // merchant can read, not a silent substitution.
        foreach ($image_failures as $image_failure) {
            $image_message = sprintf(
                'Picture %s could not be hosted on eBay and was hotlinked instead: %s',
                (string)$image_failure['url'], (string)$image_failure['message']
            );
            $result['warnings'][] = [
                'product_id' => (int)$image_failure['product_id'],
                'reason'     => 'eps_upload_failed',
                'message'    => $image_message,
            ];
            LFLISTER_Sync::log_event('eps_upload', LFLISTER_Sync::STATUS_WARNING,
                sprintf('template #%d, product #%d: %s', $tpl_id, (int)$image_failure['product_id'], $image_message));
        }

        // Split into new vs existing
        $new_items    = [];
        $revise_items = [];

        foreach ($batch as $pid => $pd) {
            if (empty($pd['ebay_item_id'])) {
                $new_items[$pid] = $pd;
            } else {
                $revise_items[$pid] = $pd;
            }
        }

        // Revise existing listings (smart)
        foreach ($revise_items as $pid => $product_data) {
            $listing_status = $product_data['_listing_row']['status'] ?? '';
            try {
                if ($listing_status === 'Ended') {
                    $ok = self::relist_item($product_data, $template, $images_map, $credentials, $currency, $client);
                } else {
                    // A multi-variation listing takes its price and quantity
                    // per SKU (eBay refuses them at item level); the other
                    // sections go through ReviseItem as for any listing.
                    $revise_sections = [];
                    if (($template['use_variations'] ?? 'N') === 'Y' && !empty($product_data['variations'])) {
                        $variation_push = LFLISTER_Sync::sync_variation_listing(
                            (array)($product_data['_listing_row'] ?? []) + [
                                'product_id'   => (int)$pid,
                                'template_id'  => $tpl_id,
                                'ebay_item_id' => (string)$product_data['ebay_item_id'],
                                'site_id'      => (int)$template['site_id'],
                            ],
                            $tpl_account_id
                        );
                        if (!$variation_push['ok']) {
                            throw new \RuntimeException(esc_html((string)$variation_push['error']));
                        }
                        if (!empty($variation_push['variation_listing'])) {
                            $revise_sections = ['title', 'description', 'shipping', 'images', 'specifics'];
                        }
                    }
                    $ok = self::revise_item_smart($product_data, $template, $images_map, $credentials, $currency, $client, $revise_sections);
                    if (!$ok) {
                        $ok = self::relist_item($product_data, $template, $images_map, $credentials, $currency, $client);
                    }
                }
                // A relist eBay refused (error 196 is also its answer past the
                // 90-day window) is decided from eBay's state: a live listing
                // is taken over, an ended chain goes out again as a new one.
                if (!$ok && !empty($product_data['_lflister_relist_refused'])) {
                    $refused_item = (string)$product_data['ebay_item_id'];
                    $after = LFLISTER_Lineage::after_refused_relist($product_data, $tpl_id, $client, (int)$template['site_id']);
                    if ($after === 'adopted') {
                        $ok = self::take_over_relist($product_data, $template, $refused_item);
                    } elseif ($after === 'republish') {
                        $product_data['_lflister_retired_item'] = $refused_item;
                        $product_data['ebay_item_id'] = 0;
                        $new_items[$pid] = $product_data;
                        continue;
                    } else {
                        $product_data['_lflister_last_error'] = trim((string)($product_data['_lflister_last_error'] ?? '')
                            . ' (' . (string)($product_data['_lflister_lineage_error'] ?? '') . ')');
                    }
                }
                if ($ok) {
                    self::save_listing_record($product_data, $template, $currency);
                    $result['success']++;
                    if (!empty($product_data['_lflister_adopted'])) {
                        $result['adopted'][$pid] = (string)$product_data['ebay_item_id'];
                    }
                } else {
                    $err_msg = (string)($product_data['_lflister_last_error'] ?? '');
                    if ($err_msg === '') {
                        $err_msg = "Revise/relist failed for product #{$pid}";
                    }
                    self::note_ebay_failure($result, (int)$pid, $err_msg);
                    self::save_listing_error($product_data, $template, $err_msg);
                }
            } catch (\Exception $e) {
                self::note_ebay_failure($result, (int)$pid, "Product #{$pid}: " . $e->getMessage());
                self::save_listing_error($product_data, $template, $e->getMessage());
            }
        }

        // Add new items in batches of 5
        $chunks = array_chunk($new_items, 5, true);
        foreach ($chunks as $chunk) {
            try {
                $add_result = self::add_items($chunk, $template, $images_map, $credentials, $currency, $client);
                if ($add_result) {
                    foreach ($add_result as $pid => $item_result) {
                        if ($pid === '_errors') continue; // internal error map, not a product
                        if (empty($item_result['ItemID'])) continue;
                        $batch[$pid]['ebay_item_id'] = $item_result['ItemID'];
                        // eBay dates of THIS listing, carried to the mirror.
                        $batch[$pid]['_lflister_listing_start'] = $item_result['StartTime'] ?? '';
                        $batch[$pid]['_lflister_listing_end']   = $item_result['EndTime'] ?? '';
                        if (!empty($item_result['ViewURL'])) {
                            $batch[$pid]['_lflister_listing_url'] = $item_result['ViewURL'];
                        }
                        $retired = (string)($chunk[$pid]['_lflister_retired_item'] ?? '');
                        if ($retired !== '' && $retired !== (string)$item_result['ItemID']) {
                            self::append_item_history((int)$pid, $tpl_id, $retired);
                        }
                        self::save_listing_record($batch[$pid], $template, $currency);
                        $result['success']++;
                        if (!empty($item_result['Adopted'])) {
                            $result['adopted'][$pid] = (string)$item_result['ItemID'];
                        }
                    }
                    // Write error records for products that failed within the batch
                    foreach ($chunk as $pid => $product_data) {
                        if (!isset($add_result[$pid])) {
                            $err_msg = $add_result['_errors'][$pid] ?? "eBay rejected this listing (no ItemID returned)";
                            self::note_ebay_failure($result, (int)$pid, "Product #{$pid}: " . $err_msg);
                            self::save_listing_error($product_data, $template, $err_msg);
                        }
                    }
                } else {
                    // Entire batch call returned null - write errors for all products in chunk
                    foreach ($chunk as $pid => $product_data) {
                        $err_msg = "AddItems returned no results for product #{$pid}";
                        self::note_ebay_failure($result, (int)$pid, $err_msg);
                        self::save_listing_error($product_data, $template, $err_msg);
                    }
                }
            } catch (\Exception $e) {
                foreach ($chunk as $pid => $product_data) {
                    self::note_ebay_failure($result, (int)$pid, "Product #{$pid}: " . $e->getMessage());
                    self::save_listing_error($product_data, $template, $e->getMessage());
                }
            }
        }


        return $result;
    }

    /**
     * Build product data array from WC product for eBay.
     */
    public static function build_product_data(\WC_Product $product, array $template): array
    {
        $data = [
            'product_id'        => $product->get_id(),
            'product'           => $product->get_name(),
            'full_description'  => $product->get_description(),
            'short_description' => $product->get_short_description(),
            'price'             => (float)$product->get_price(),
            'regular_price'     => (float)$product->get_regular_price(),
            // `get_stock_quantity() ?? 0` lies on products that do not
            // manage stock (manage_stock=no): WooCommerce sells them in
            // unlimited quantity, and the plugin would send
            // <Quantity>0</Quantity> to eBay, which always answers "515 The
            // quantity must be a valid number greater than 0".
            'amount'            => self::effective_stock($product) ?? 0,
            'stock_unmanaged'   => self::effective_stock($product) === null,
            // The only stock signal of a product that does not manage stock.
            'in_stock'          => $product->is_in_stock(),
            'product_code'      => $product->get_sku(),
            'weight'            => $product->get_weight(),
            'images'            => [],
            'category_ids'      => $product->get_category_ids(),
            'product_features'  => [],
            'is_variable'       => $product->is_type('variable'),
            'variations'        => [],
        ];

        // Images
        $image_id = $product->get_image_id();
        if ($image_id) {
            $url = wp_get_attachment_url($image_id);
            if ($url) {
                $data['images'][] = $url;
            }
        }
        $gallery_ids = $product->get_gallery_image_ids();
        foreach ($gallery_ids as $gid) {
            $url = wp_get_attachment_url($gid);
            if ($url) {
                $data['images'][] = $url;
            }
        }

        // Product attributes as item specifics
        $attributes = $product->get_attributes();
        foreach ($attributes as $attr) {
            if ($attr instanceof \WC_Product_Attribute) {
                $name = wc_attribute_label($attr->get_name());
                if ($attr->is_taxonomy()) {
                    $terms = wp_get_post_terms($product->get_id(), $attr->get_name(), ['fields' => 'names']);
                    $values = is_array($terms) ? $terms : [];
                } else {
                    $values = $attr->get_options();
                }
                if (!empty($values)) {
                    $data['product_features'][] = [
                        'name'  => $name,
                        'value' => implode(', ', $values),
                    ];
                }
            }
        }

        // Variations for variable products
        if ($product->is_type('variable')) {
            $variation_ids = $product->get_children();
            foreach ($variation_ids as $vid) {
                $var = wc_get_product($vid);
                // A disabled variation (status private) is not for sale in
                // the shop, so it is not offered on eBay either.
                if (!$var || !self::variation_is_listable($var)) continue;
                $data['variations'][] = [
                    'variation_id' => $vid,
                    'price'        => (float)$var->get_price(),
                    'stock'        => self::variation_stock($var),
                    'sku'          => $var->get_sku(),
                    'attributes'   => $var->get_attributes(),
                    // The axes as a buyer reads them, the names and values
                    // eBay receives: "Color" = "Dark Blue", not pa_color =
                    // dark-blue.
                    'axis'         => self::variation_axis_labels($product, $var),
                    'image'        => wp_get_attachment_url($var->get_image_id()),
                ];
            }
        }

        return $data;
    }

    /**
     * Upload images to eBay.
     */
    public static function upload_images(array $batch, \LFLister\Api\ApiClient $client, array $template = [], ?array &$failures = null): array
    {
        $map = [];
        $all_urls = [];
        // A refused UploadSiteHostedPictures falls back to a hotlink, and
        // the caller receives one entry per failure (product_id, url,
        // message) to surface and log.
        $failures = [];
        $owner_by_key = [];

        foreach ($batch as $owner_pid => $product_data) {
            foreach ($product_data['images'] as $url) {
                $key = md5($url);
                if (!isset($all_urls[$key])) {
                    $all_urls[$key] = $url;
                    $owner_by_key[$key] = (int)$owner_pid;
                }
            }
        }

        // The eBay Picture Policy requires >= 500px on the longest side,
        // otherwise AddItem/ReviseItem fails. Any image that is too small is
        // upscaled to a public temporary copy (target = exactly 500px, the
        // eBay minimum - beyond that only interpolation blur is added).
        // Applied BEFORE both paths (direct hotlink AND
        // UploadSiteHostedPictures).
        foreach ($all_urls as $key => $url) {
            $up = self::upscale_small_image($url);
            if ($up !== '') {
                $all_urls[$key] = $up;
            }
        }

        // EPS upload is opt-in per template. When use_eps_upload != 'Y',
        // we return the original public URLs and let eBay hotlink them. Saves
        // API quota on UploadSiteHostedPictures and avoids the "your CDN is
        // protected, fetch failed" class of errors.
        $use_eps = ($template['use_eps_upload'] ?? 'N') === 'Y';
        if (!$use_eps) {
            foreach ($all_urls as $key => $url) {
                $map[$key] = $url;
            }
            return $map;
        }

        foreach ($all_urls as $key => $url) {
            $failure = '';
            try {
                $result = $client->request('UploadSiteHostedPictures', [
                    'ExternalPictureURL' => $url,
                    'PictureName'        => basename($url),
                ]);
                if (!empty($result['SiteHostedPictureDetails']['FullURL'])) {
                    $map[$key] = $result['SiteHostedPictureDetails']['FullURL'];
                } else {
                    $map[$key] = $url; // Fallback to original
                    $failure = 'eBay returned no hosted picture URL';
                }
            } catch (\Exception $e) {
                $map[$key] = $url; // Fallback
                $failure = $e->getMessage();
            }
            if ($failure !== '') {
                // The hotlink fallback is kept, and reported.
                $failures[] = [
                    'product_id' => (int)($owner_by_key[$key] ?? 0),
                    'url'        => $url,
                    'message'    => $failure,
                ];
                lflister_log(sprintf(
                    '[LaFactory Lister WC][eps] product=%d image=%s : upload failed, hotlinked instead (%s)',
                    (int)($owner_by_key[$key] ?? 0), $url, $failure
                ));
            }
        }

        return $map;
    }

    /**
     * When the image is under 500px on its longest side (the eBay Picture
     * Policy minimum), produce a JPEG copy upscaled to 500px in
     * uploads/lflister_tmp/ and return its public URL. Returns '' when the image
     * already complies or when the upscale is impossible (the caller then
     * keeps the original URL). The local file is preferred (no HTTP fetch
     * from the site to itself), and orphan copies older than an hour are
     * swept opportunistically.
     */
    public static function upscale_small_image(string $img_url): string
    {
        static $swept = false;

        $min_side    = 500; // eBay Picture Policy minimum
        $target_side = 500; // exactly the minimum, so the least degradation

        if ($img_url === '' || !function_exists('imagecreatefromstring')) {
            return '';
        }

        $uploads = wp_upload_dir();
        $baseurl = rtrim((string)($uploads['baseurl'] ?? ''), '/');
        $basedir = rtrim((string)($uploads['basedir'] ?? ''), '/');

        $local = '';
        if ($baseurl !== '' && strpos($img_url, $baseurl) === 0) {
            $local = $basedir . substr($img_url, strlen($baseurl));
        }
        $has_local = ($local !== '' && is_file($local));

        // A remote image is fetched through the WordPress HTTP API, never by
        // handing a URL to a PHP file function (hosts block those).
        $bytes = $has_local ? @file_get_contents($local) : false;
        if ($bytes === false || $bytes === '') {
            $resp  = wp_safe_remote_get($img_url, ['timeout' => 15]);
            $bytes = is_wp_error($resp) ? '' : (string)wp_remote_retrieve_body($resp);
        }
        if ($bytes === '') { return ''; }

        $size = @getimagesizefromstring($bytes);
        if ($size === false || $size[0] < 1 || $size[1] < 1) { return ''; }
        [$w, $h] = $size;
        if (max($w, $h) >= $min_side) {
            return ''; // already compliant, the original URL is kept
        }

        $src = @imagecreatefromstring($bytes);
        if (!$src) { return ''; }

        $scale = $target_side / max($w, $h);
        $nw = max(1, (int)round($w * $scale));
        $nh = max(1, (int)round($h * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        // White background: avoids a black one when the source has alpha.
        $white = imagecolorallocate($dst, 255, 255, 255);
        imagefilledrectangle($dst, 0, 0, $nw, $nh, $white);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);

        $dir = $basedir . '/lflister_tmp';
        if (!is_dir($dir)) { wp_mkdir_p($dir); }
        if (!is_dir($dir)) { unset($src, $dst); return ''; }

        if (!$swept) {
            $swept = true;
            foreach ((array)@glob($dir . '/up_*.jpg') as $old) {
                if (@filemtime($old) < time() - 3600) { wp_delete_file($old); }
            }
        }

        $fname = 'up_' . md5($img_url) . '_' . $nw . 'x' . $nh . '.jpg';
        $path  = $dir . '/' . $fname;
        $wrote = @imagejpeg($dst, $path, 90);
        // GD images are objects since PHP 8.0; imagedestroy() is deprecated in 8.5.
        unset($src, $dst);
        if (!$wrote || !is_file($path)) { return ''; }

        return $baseurl . '/lflister_tmp/' . $fname;
    }

    /**
     * Set a strikethrough price (Item.DiscountPriceInfo.OriginalRetailPrice)
     * on a listing through ReviseItem; eBay ignores an OriginalRetailPrice
     * placed directly under Item. The currency comes from the template of
     * the listing, never from a hardcoded USD.
     */
    public static function set_strikethrough_price(string $ebay_item_id, float $original_price, int $site_id = 0, int $account_id = 0, string $currency = 'USD'): array
    {
        // With no account supplied, it is derived from the listing rather
        // than falling back to the default account.
        $account_id = \LFLISTER_OAuth::resolve_account_id(
            $account_id ?: \LFLISTER_OAuth::account_id_for_item($ebay_item_id),
            'ReviseItem (strikethrough) ' . $ebay_item_id
        );
        if ($account_id < 0) {
            return ['ok' => false, 'error' => $GLOBALS['_lflister_last_ebay_error']];
        }
        $client = \LFLister\Api\ApiClient::fromSettings($site_id, null, $account_id);

        $item_id_esc = htmlspecialchars($ebay_item_id, ENT_XML1);
        $cur_esc     = htmlspecialchars($currency, ENT_XML1);
        $price_str   = number_format($original_price, 2, '.', '');
        $credentials = $client->credentialsXml();

        $xml = '<?xml version="1.0" encoding="utf-8"?>' . "\n" . '<ReviseItemRequest xmlns="urn:ebay:apis:eBLBaseComponents">' . "\n" . $credentials . "\n" . '<Item>' . "\n" . '  <ItemID>' . $item_id_esc . '</ItemID>' . "\n" . '  <DiscountPriceInfo><OriginalRetailPrice currencyID="' . $cur_esc . '">' . $price_str . '</OriginalRetailPrice></DiscountPriceInfo>' . "\n" . '</Item>' . "\n" . '</ReviseItemRequest>';

        [$ok, , $error] = $client->rawRequest('ReviseItem', $xml, $site_id);
        return ['ok' => (bool)$ok, 'error' => (string)($error ?? '')];
    }

    /**
     * The eBay title of a (product, template) pair: prefix + name + suffix,
     * truncated to 80 characters (the eBay limit).
     *
     * The only definition of this rule. The automatic title realignment has
     * to compute EXACTLY what the publication would send: with two
     * definitions of the right title, the sync would correct a gap it
     * invented itself.
     */
    public static function build_title(array $product, array $template): string
    {
        $raw_title = wp_strip_all_tags((string)($product['product'] ?? ''));
        $prefix = !empty($template['title_prefix']) ? trim((string)$template['title_prefix']) . ' ' : '';
        $suffix = !empty($template['title_suffix']) ? ' ' . trim((string)$template['title_suffix']) : '';
        return mb_substr($prefix . $raw_title . $suffix, 0, 80, 'UTF-8');
    }

    /**
     * A CDATA section around free text. A title or a description that holds
     * "]]>" would close the section early and break the whole request, so
     * that sequence is split across two sections.
     */
    private static function cdata(string $text): string
    {
        return '<![CDATA[' . str_replace(']]>', ']]]]><![CDATA[>', $text) . ']]>';
    }

    /**
     * Build Item XML for AddItem/ReviseItem.
     */
    public static function build_item_xml(array $product, array $template, array $images_map, string $currency): string
    {
        // Title (one builder only, see self::build_title).
        $title = self::build_title($product, $template);

        // Description
        $description = $product['full_description'] ?? '';
        if (!empty($template['description_template'])) {
            $description = self::render_description($template['description_template'], $product);
        }
        // Description fallback. eBay REQUIRES a non-empty description (error
        // 106 'A description is required'), so a WooCommerce product without
        // a long description would fail the publish with 'Errors in Input
        // Data'.
        if (trim(wp_strip_all_tags((string)$description)) === '') {
            $description = (string)($product['name'] ?? $product['title'] ?? $product['product'] ?? 'Item');
        }

        // Price
        $ebay_price = LFLISTER_Pricing::calculate((float)$product['price'], $template);

        // Price guard. A price of 0 (product with no price, markup rule that
        // returns 0, empty override) must NEVER go to eBay - neither in an
        // AddItem nor in a Relist. An empty XML is returned: the push callers
        // bail out on it instead of building a credible "0.00" and giving
        // away a production listing.
        if ($ebay_price <= 0) {
            lflister_log(sprintf(
                '[LaFactory Lister WC][price-guard] product=%d template=%d : computed price %.2f <= 0, item XML refused',
                (int)($product['product_id'] ?? 0), (int)($template['template_id'] ?? 0), $ebay_price
            ));
            return '';
        }

        $price_str  = number_format($ebay_price, 2, '.', '');

        // Quantity
        $qty = self::listing_qty($product, $template);

        // Quantity guard, the counterpart of the price guard. A listing with
        // quantity 0 is refused by eBay (515) as long as Out-of-Stock Control
        // is off, and with that option on it would stay online - so billed -
        // for a product that cannot be sold. Either way it has no business
        // being online: the XML is refused here rather than at the far end of
        // the wire.
        if ($qty < 1) {
            lflister_log(sprintf(
                '[LaFactory Lister WC][qty-guard] product=%d template=%d : computed quantity %d < 1, item XML refused',
                (int)($product['product_id'] ?? 0), (int)($template['template_id'] ?? 0), $qty
            ));
            return '';
        }

        // Images
        $max_images  = (int)($template['max_images'] ?? LFLISTER_MAX_IMAGES);
        $picture_xml = self::build_picture_xml($product, $images_map, $max_images);

        // Item specifics
        $specifics_xml = self::build_item_specifics($product['product_features'] ?? [], $template, $product);

        // Subtitle
        $subtitle_xml = !empty($template['subtitle'])
            ? '<SubTitle>' . htmlspecialchars(mb_substr($template['subtitle'], 0, 55, 'UTF-8'), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401) . '</SubTitle>'
            : '';

        // Condition description
        $cond_desc_xml = !empty($template['condition_description'])
            ? '<ConditionDescription>' . htmlspecialchars(mb_substr($template['condition_description'], 0, 1000, 'UTF-8'), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401) . '</ConditionDescription>'
            : '';

        // Store categories
        $storefront_xml = '';
        if (!empty($template['store_category_id'])) {
            $storefront_xml  = '<Storefront>';
            $storefront_xml .= '<StoreCategoryID>' . (int)$template['store_category_id'] . '</StoreCategoryID>';
            if (!empty($template['store_category2_id'])) {
                $storefront_xml .= '<StoreCategoryID2>' . (int)$template['store_category2_id'] . '</StoreCategoryID2>';
            }
            $storefront_xml .= '</Storefront>';
        }

        // Variations
        $variations_xml = '';
        if (($template['use_variations'] ?? 'N') === 'Y' && !empty($product['variations'])) {
            $variations_xml = self::build_variations_xml($product, $template, $images_map, $currency);
            if ($variations_xml) {
                $qty = 0;
            }
        }

        // Shipping
        $shipping_xml = LFLISTER_Shipping::build_xml($product, $template, $currency);

        // Best Offer
        $best_offer_xml = self::build_best_offer_xml($template, $price_str);

        // Listing type
        $listing_type = $template['listing_type'] ?? LFLISTER_LISTING_FIXED;

        // Auction fields
        $auction_xml = '';
        if ($listing_type === LFLISTER_LISTING_AUCTION) {
            $start_price = number_format((float)($template['auction_start_price'] ?? 0.99), 2, '.', '');
            $auction_xml = "<StartPrice currencyID=\"{$currency}\">{$start_price}</StartPrice>";
            // A cleared reserve is "0.00", which empty() calls set: no reserve.
            if ((float)($template['auction_reserve_price'] ?? 0) > 0) {
                $reserve = number_format((float)$template['auction_reserve_price'], 2, '.', '');
                $auction_xml .= "<ReservePrice currencyID=\"{$currency}\">{$reserve}</ReservePrice>";
            }
        }

        // Location - per-site country fallback (eBay US site = US, not WC store country)
        $site_country_defaults = [0 => 'US', 2 => 'CA', 3 => 'GB', 15 => 'AU', 71 => 'FR', 77 => 'DE', 101 => 'IT', 186 => 'ES', 146 => 'NL'];
        $site_id_val = (int)($template['site_id'] ?? 0);
        $country     = strtoupper($template['item_location_country'] ?: ($site_country_defaults[$site_id_val] ?? 'US'));
        $postal_code = $template['postal_code'] ?: (WC()->countries->get_base_postcode() ?? '');
        $location    = $template['item_location_city'] ?: (WC()->countries->get_base_city() ?? '');
        // Location fallback. A WooCommerce store without a city (address
        // field left empty) would produce <Location></Location>, which fails the
        // AddItem (eBay 10009, 'Errors in Input Data'). The fallback is the
        // postal code, then the country (eBay accepts a region as Location).
        if ($location === '' || $location === null) { $location = $postal_code !== '' ? $postal_code : $country; }

        $site = LFLISTER_Categories::get_site_name((int)($template['site_id'] ?? 0));

        $private = ($template['private_listing'] ?? 'N') === 'Y' ? '<PrivateListing>true</PrivateListing>' : '';

        // The SKU is emitted for a single item too, not only in the
        // variations section. Without a <SKU> in the AddItem of a single
        // item, the inbound sync cannot
        // match on product_code and the listing loses the product
        // identity. It is injected here from $product['product_code']
        // (= WooCommerce $product->get_sku()).
        $sku_raw = (string)($product['product_code'] ?? '');
        $sku_xml = '';
        if ($sku_raw !== '') {
            $sku_safe = htmlspecialchars(mb_substr($sku_raw, 0, 50), ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $sku_xml = "<SKU>{$sku_safe}</SKU>";
        }

        $fixed_price_xml = ($listing_type !== LFLISTER_LISTING_AUCTION)
            ? "<StartPrice currencyID=\"{$currency}\">{$price_str}</StartPrice>"
            : '';

        // Category - template or auto-mapped
        $category_id = (int)($template['category'] ?? 0);
        if (!$category_id && !empty($product['category_ids'])) {
            $site_id = (int)($template['site_id'] ?? 0);
            foreach ($product['category_ids'] as $cid) {
                $category_id = LFLISTER_Categories::get_mapped_category((int)$cid, $site_id);
                if ($category_id) break;
            }
        }

        $sec_cat_xml = !empty($template['sec_category'])
            ? "<SecondaryCategory><CategoryID>" . (int)$template['sec_category'] . "</CategoryID></SecondaryCategory>"
            : '';

        $condition_id  = (int)($template['condition_id'] ?? 0);
        $dispatch_days = (int)($template['dispatch_days'] ?? 1);
        // GTC fallback. The ebay_duration column defaults to '' (empty
        // string), so a template without an explicit duration would produce
        // <ListingDuration></ListingDuration> and fail the AddItem (eBay
        // 37/10009, 'Errors in Input Data'). GTC is the sane default for a
        // FixedPriceItem.
        $duration_val  = $template['ebay_duration'] ?? '';
        if ($duration_val === '' || $duration_val === null) { $duration_val = 'GTC'; }
        $duration_esc  = htmlspecialchars($duration_val, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $country_esc   = htmlspecialchars($country, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $postal_esc    = htmlspecialchars($postal_code, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $location_esc  = htmlspecialchars($location, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        // The ship-to locations to exclude, as a comma-separated list of
        // regions such as "Russia,Africa,MiddleEast".
        $excluded_xml = '';
        if (!empty($template['excluded_locations'])) {
            $locs = is_array($template['excluded_locations'])
                ? $template['excluded_locations']
                : array_filter(array_map('trim', explode(',', (string)$template['excluded_locations'])));
            foreach ($locs as $loc) {
                $excluded_xml .= '<ExcludeShipToLocation>' . htmlspecialchars($loc, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</ExcludeShipToLocation>';
            }
        }

        // The style of the hit counter, one of BasicStyle, RetroStyle,
        // GreenLED, HiddenStyle or NoHitCounter.
        $counter_xml = '';
        if (!empty($template['counter_style'])) {
            $counter_xml = '<HitCounter>' . htmlspecialchars((string)$template['counter_style'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</HitCounter>';
        }

        // CompatibilityList (Motors / parts fitment). The per-product
        // override (post meta `_lflister_compatibility_list`) wins over the
        // template-level JSON. Skipped when the category is not an eBay
        // Motors-style one.
        $compat_xml = '';
        $product_compat = '';
        if (!empty($product['product_id'])) {
            $product_compat = (string)get_post_meta((int)$product['product_id'], '_lflister_compatibility_list', true);
        }
        $compat_source = $product_compat !== ''
            ? $product_compat
            : ($template['compatibility_list'] ?? '');
        if (!empty($compat_source)) {
            $compat = is_array($compat_source)
                ? $compat_source
                : json_decode((string)$compat_source, true);
            if (is_array($compat) && $compat) {
                $compat_xml = '<ItemCompatibilityList>';
                foreach (array_slice($compat, 0, 1000) as $entry) {
                    if (!is_array($entry)) continue;
                    $compat_xml .= '<Compatibility>';
                    foreach (['Year', 'Make', 'Model', 'Trim', 'Engine'] as $axis) {
                        $val = (string)($entry[$axis] ?? '');
                        if ($val !== '') {
                            $compat_xml .= '<NameValueList><Name>' . $axis . '</Name><Value>'
                                . htmlspecialchars($val, ENT_XML1 | ENT_QUOTES, 'UTF-8')
                                . '</Value></NameValueList>';
                        }
                    }
                    $compat_xml .= '</Compatibility>';
                }
                $compat_xml .= '</ItemCompatibilityList>';
            }
        }

        $regulatory_xml = '';

        // AutoPay flag. <AutoPay>true</AutoPay> tells eBay to mark the
        // listing as "immediate payment required": the buyer cannot complete
        // checkout without paying through the gateway eBay accepts for the
        // category.
        $auto_pay_xml = (($template['auto_pay'] ?? 'N') === 'Y')
            ? '<AutoPay>true</AutoPay>'
            : '';

        // ScheduleTime (deferred publish).
        // <ScheduleTime>YYYY-MM-DDTHH:MM:SS.000Z</ScheduleTime> tells eBay
        // to keep the listing as Scheduled until that UTC timestamp.
        // schedule_offset_hours = number of hours from "now (UTC)" to the
        // scheduled go-live. 0 = publish immediately (no ScheduleTime).
        // Min eBay allowed = 16 minutes from request, max = 21 days from
        // request. Cap to [1h .. 21d] to avoid API errors at boundaries.
        $schedule_xml = '';
        $offset_h = (int)($template['schedule_offset_hours'] ?? 0);
        if ($offset_h >= 1 && $offset_h <= 21 * 24) {
            $ts = gmdate('Y-m-d\TH:i:s.000\Z', time() + ($offset_h * 3600));
            $schedule_xml = '<ScheduleTime>' . $ts . '</ScheduleTime>';
        }

        // Sales tax + VAT + B2B flag.
        $tax_xml = '';
        // SalesTax and ExcludeShipToLocation are children of ShippingDetails,
        // and an item carries one ShippingDetails only: a second one beside
        // the shipping services is refused, or replaces them.
        $shipping_children = $excluded_xml;
        if (!empty($template['sales_tax_pct']) && (float)$template['sales_tax_pct'] > 0) {
            $shipping_children .= '<SalesTax><SalesTaxPercent>' . number_format((float)$template['sales_tax_pct'], 2, '.', '') . '</SalesTaxPercent></SalesTax>';
        }
        if ($shipping_children !== '') {
            $close = strrpos($shipping_xml, '</ShippingDetails>');
            $shipping_xml = $close !== false
                ? substr_replace($shipping_xml, $shipping_children . "\n", $close, 0)
                : $shipping_xml . '<ShippingDetails>' . $shipping_children . '</ShippingDetails>';
        }
        $excluded_xml = '';
        // One VATDetails container: BusinessSeller is Item.VATDetails.BusinessSeller.
        // BusinessSellerDetails is a response-only container eBay ignores on input.
        $vat_children = '';
        if (!empty($template['vat_pct']) && (float)$template['vat_pct'] > 0) {
            $vat_children .= '<VATPercent>' . number_format((float)$template['vat_pct'], 2, '.', '') . '</VATPercent>';
        }
        if (($template['b2b_listing'] ?? 'N') === 'Y') {
            $vat_children .= '<BusinessSeller>true</BusinessSeller>';
        }
        if ($vat_children !== '') {
            $tax_xml .= '<VATDetails>' . $vat_children . '</VATDetails>';
        }

        return '<Site>' . $site . '</Site>' . "\n" . '<ListingType>' . $listing_type . '</ListingType>' . "\n" . '<Currency>' . $currency . '</Currency>' . "\n" . '<PrimaryCategory>' . "\n" . '    <CategoryID>' . $category_id . '</CategoryID>' . "\n" . '</PrimaryCategory>' . "\n" . $sec_cat_xml . "\n" . '<ConditionID>' . $condition_id . '</ConditionID>' . "\n" . $cond_desc_xml . "\n" . '<CategoryMappingAllowed>true</CategoryMappingAllowed>' . "\n" . '<Country>' . $country_esc . '</Country>' . "\n" . '<PostalCode>' . $postal_esc . '</PostalCode>' . "\n" . '<Location>' . $location_esc . '</Location>' . "\n" . '<Title>' . self::cdata($title) . '</Title>' . "\n" . $subtitle_xml . "\n" . '<Description>' . self::cdata($description) . '</Description>' . "\n" . '<ListingDuration>' . $duration_esc . '</ListingDuration>' . "\n" . '<DispatchTimeMax>' . $dispatch_days . '</DispatchTimeMax>' . "\n" . $private . "\n" . $fixed_price_xml . "\n" . $auction_xml . "\n" . '<Quantity>' . $qty . '</Quantity>' . "\n" . $sku_xml . "\n" . $shipping_xml . "\n" . $picture_xml . "\n" . $specifics_xml . "\n" . $variations_xml . "\n" . $storefront_xml . "\n" . $best_offer_xml . "\n" . $excluded_xml . "\n" . $counter_xml . "\n" . $tax_xml . "\n" . $compat_xml . "\n" . $auto_pay_xml . "\n" . $schedule_xml . "\n" . $regulatory_xml;
    }

    /**
     * AddItems batch API call. Each item carries the UUID of its lineage
     * (LFLISTER_Lineage), so an AddItems sent again after a lost answer cannot
     * list twice: eBay names the listing that holds the UUID, and a live one
     * is taken instead (`Adopted` in the result). A product whose listing
     * another template of the shop keeps live is not sent at all
     * (LFLISTER_Lineage::sibling_live_listing()).
     */
    public static function add_items(array $products, array $template, array $images_map, string $credentials, string $currency, \LFLister\Api\ApiClient $client, int $generation = 0, bool $resent = false): ?array
    {
        $items_xml = '';
        $i = 0;
        $id_map = [];
        $tpl_id  = (int)($template['template_id'] ?? 0);
        $site_id = (int)($template['site_id'] ?? 0);

        $price_refused = [];
        foreach ($products as $pid => $product) {
            $item_xml = self::build_item_xml($product, $template, $images_map, $currency);
            // An empty XML means a price or quantity guard fired. The
            // product leaves the batch instead of being published at 0.00,
            // and the rest of the chunk goes out normally. $i is NOT
            // incremented for it, otherwise the MessageID would not
            // match $id_map when the response comes back.
            if ($item_xml === '') {
                $price_refused[$pid] = self::xml_refusal_message($product, $template);
                continue;
            }
            // A UUID eBay has never seen says nothing of the listing another
            // template of the shop keeps live for this product: that row is
            // asked first. Later generations carry products already asked.
            if ($generation === 0) {
                $sibling = LFLISTER_Lineage::sibling_live_listing((int)$pid, $tpl_id, (int)($template['account_id'] ?? 0), $site_id, $client);
                if ($sibling['verdict'] !== 'none') {
                    $price_refused[$pid] = LFLISTER_Lineage::refuse_for_sibling($sibling);
                    continue;
                }
            }
            $i++;
            $id_map[$i] = $pid;
            $uuid = LFLISTER_Lineage::uuid((int)$pid, $tpl_id, $site_id);
            $items_xml .= "<AddItemRequestContainer>\n<MessageID>{$i}</MessageID>\n<Item>\n<UUID>{$uuid}</UUID>\n{$item_xml}\n</Item>\n</AddItemRequestContainer>\n";
        }

        if ($items_xml === '') {
            // The whole chunk is refused: no eBay call, but the reasons are
            // returned so the caller can write a real error message.
            return ['_errors' => $price_refused];
        }

        $xml = '<?xml version="1.0" encoding="utf-8"?>' . "\n" . '<AddItemsRequest xmlns="urn:ebay:apis:eBLBaseComponents">' . "\n" . '    ' . $credentials . "\n" . '    ' . $items_xml . "\n" . '</AddItemsRequest>';

        [$ok, $result, $error] = $client->rawRequest('AddItems', $xml, (int)$template['site_id']);

        // On Ack=Failure the batched AddItems response still carries the
        // actionable per-item detail inside AddItemResponseContainer->Errors (eg.
        // 21917327 "invalid shipping policy", 21915469 "add a shipping service").
        // rawRequest only surfaces the generic top-level "Errors in Input Data"
        // wrapper, so when the container is present we parse it below instead of
        // throwing the useless wrapper. We only treat the absence of any container
        // as a hard transport/auth failure.
        if (!$result || empty($result->AddItemResponseContainer)) {
            if (!$ok) {
                throw new \Exception(esc_html($error ?: 'AddItems API call failed'));
            }
            return null;
        }

        $out = [];
        $errors = [];
        $count = 0;
        $next_generation = [];
        $resend = [];
        foreach ($result->AddItemResponseContainer as $container) {
            $count++;
            $pid = $id_map[$count] ?? null;
            if ($pid === null) continue;

            // eBay has seen this UUID and names the listing that holds it.
            // Live, or relisted into a live one: that listing IS this
            // publication, unless it carries another product's SKU (another
            // shop on the same eBay account) or another row of the shop
            // tracks it. Ended, or another product: the next UUID generation
            // goes out. Unreadable: nothing is listed on a guess.
            $holder = LFLISTER_Lineage::duplicate_uuid_holder($container);
            if ($holder !== '') {
                $follow = LFLISTER_Lineage::follow_to_live_listing($holder, $client, $site_id);
                if (LFLISTER_Lineage::holder_is_other_product($follow, $products[$pid])) {
                    LFLISTER_Sync::log_event('publish_foreign_uuid', LFLISTER_Sync::STATUS_WARNING, sprintf(
                        'template #%d product #%d: the UUID is held by live item %s of another product (SKU %s), a new identifier goes out',
                        $tpl_id, (int)$pid, $follow['item_id'], $follow['sku']));
                    $follow['verdict'] = 'ended';
                } else {
                    $follow = LFLISTER_Lineage::before_new_listing($follow, $products[$pid], $tpl_id, $client, $site_id);
                }
                if ($follow['verdict'] === 'held') {
                    $errors[$pid] = LFLISTER_Lineage::held_elsewhere($follow);
                    continue;
                }
                if ($follow['verdict'] === 'active') {
                    $out[$pid] = [
                        'ItemID'    => $follow['item_id'],
                        'StartTime' => $follow['start'],
                        'EndTime'   => $follow['end'],
                        'ViewURL'   => $follow['view_url'],
                        'Adopted'   => true,
                    ];
                    LFLISTER_Sync::log_event('publish_adopted', LFLISTER_Sync::STATUS_OK, sprintf(
                        'template #%d product #%d: eBay already lists it as item %s (UUID held by %s), taken instead of listed twice',
                        $tpl_id, (int)$pid, $follow['item_id'], $holder));
                    continue;
                }
                if ($follow['verdict'] === 'ended') {
                    LFLISTER_Lineage::record_ended_holder((int)$pid, $tpl_id, $site_id, $holder);
                    $next_generation[$pid] = $products[$pid];
                    continue;
                }
                $errors[$pid] = sprintf(
                    'eBay already holds a listing for this product (item %s) and its state could not be read (%s): not published again, to avoid a duplicate.',
                    $holder, $follow['error']);
                continue;
            }

            // Blocking errors first, warnings after and named as such: the
            // first message is the one a toast shows, and eBay often sends a
            // harmless warning (219026, shipping cost copied) ahead of the
            // error that actually refused the listing.
            $has_fatal = false;
            $fatal_msgs = [];
            $warning_msgs = [];
            if (!empty($container->Errors)) {
                foreach ($container->Errors as $e) {
                    $is_fatal = (string)($e->SeverityCode ?? 'Error') === 'Error';
                    $has_fatal = $has_fatal || $is_fatal;
                    $code = (string)($e->ErrorCode ?? '');
                    $msg  = (string)($e->LongMessage ?? $e->ShortMessage ?? '');
                    if ($msg === '') {
                        continue;
                    }
                    $label = $is_fatal ? 'Error' : 'Warning';
                    $line = $code !== '' ? "{$label} {$code}: {$msg}" : $msg;
                    if ($is_fatal) {
                        $fatal_msgs[] = $line;
                    } else {
                        $warning_msgs[] = $line;
                    }
                }
            }

            if ($has_fatal) {
                $errors[$pid] = implode('; ', array_merge($fatal_msgs, $warning_msgs)) ?: 'eBay API rejected this listing';
                if (!$resent && self::only_internal_errors($container)) {
                    $resend[$pid] = $products[$pid];
                }
                continue;
            }

            if (!empty($container->ItemID)) {
                // AddItemResponseContainer carries StartTime/EndTime. They
                // are kept: without them listing_end stays empty and the
                // Ended purge has nothing to go by.
                $out[$pid] = [
                    'ItemID'    => (string)$container->ItemID,
                    'StartTime' => isset($container->StartTime) ? (string)$container->StartTime : '',
                    'EndTime'   => isset($container->EndTime) ? (string)$container->EndTime : '',
                ];
            }
        }

        // eBay's internal errors can come with the listing created anyway
        // (sandbox: 10090 then 21919062 on QYV47, items 110590898390 and
        // 110590900062 live). The same UUID goes out once more: eBay lists
        // it, or answers 488 with the listing it already holds, which the
        // lineage above takes.
        if ($resend) {
            try {
                $again = self::add_items($resend, $template, $images_map, $credentials, $currency, $client, $generation, true);
            } catch (\Exception $e) {
                $again = null;
            }
            foreach ((array)$again as $pid => $row) {
                if ($pid !== '_errors') {
                    $out[$pid] = $row;
                    unset($errors[$pid]);
                }
            }
            foreach ((array)($again['_errors'] ?? []) as $pid => $message) {
                $errors[$pid] = $message;
            }
            // Still an internal error: eBay is asked by SKU whether it holds
            // the listing (wallet QYO20451, 10090 twice, item 110590922225 live).
            foreach (array_keys($resend) as $pid) {
                if (!isset($errors[$pid])) {
                    continue;
                }
                $found = LFLISTER_Lineage::before_new_listing(
                    ['verdict' => 'ended', 'item_id' => '', 'start' => '', 'end' => '', 'view_url' => '', 'sku' => '', 'error' => ''],
                    $products[$pid], $tpl_id, $client, $site_id
                );
                if ($found['verdict'] === 'active') {
                    $out[$pid] = ['ItemID' => $found['item_id'], 'StartTime' => $found['start'], 'EndTime' => $found['end'],
                        'ViewURL' => $found['view_url'], 'Adopted' => true];
                    unset($errors[$pid]);
                    LFLISTER_Sync::log_event('publish_adopted', LFLISTER_Sync::STATUS_OK, sprintf(
                        'template #%d product #%d: eBay answered an internal error and lists it as item %s, taken',
                        $tpl_id, (int)$pid, $found['item_id']));
                }
            }
        }

        if ($next_generation) {
            if ($generation + 1 >= LFLISTER_Lineage::MAX_GENERATIONS) {
                foreach (array_keys($next_generation) as $pid) {
                    $errors[$pid] = sprintf(
                        'eBay refused %d successive identifiers for this listing, all held by ended listings: not published, publish again to continue.',
                        LFLISTER_Lineage::MAX_GENERATIONS);
                }
            } else {
                try {
                    $again = self::add_items($next_generation, $template, $images_map, $credentials, $currency, $client, $generation + 1);
                } catch (\Exception $e) {
                    $again = ['_errors' => array_fill_keys(array_keys($next_generation), $e->getMessage())];
                }
                if ($again === null) {
                    $again = ['_errors' => array_fill_keys(array_keys($next_generation), 'AddItems returned no results')];
                }
                $errors += (array)($again['_errors'] ?? []);
                unset($again['_errors']);
                $out += $again;
            }
        }

        // The price-guard refusals join the eBay errors, so the caller
        // writes an Error row with a readable reason.
        $errors = $errors + $price_refused;
        if (!empty($errors)) {
            $out['_errors'] = $errors;
        }

        return !empty($out) ? $out : null;
    }

    /** eBay's internal errors: the request was not judged, the listing may exist. */
    const INTERNAL_ERROR_CODES = ['10007', '10090', '21919062'];

    /**
     * Whether every blocking error of an AddItems container is one of eBay's
     * internal errors, so that sending the same UUID again is safe.
     */
    public static function only_internal_errors($container): bool
    {
        $seen = false;
        foreach ($container->Errors ?? [] as $e) {
            if ((string)($e->SeverityCode ?? 'Error') !== 'Error') {
                continue;
            }
            if (!in_array((string)($e->ErrorCode ?? ''), self::INTERNAL_ERROR_CODES, true)) {
                return false;
            }
            $seen = true;
        }
        return $seen;
    }

    /**
     * VerifyAddItem dry run.
     *
     * Calls VerifyAddItem on a single product to validate the XML, category,
     * policies and item specifics WITHOUT publishing or being charged
     * insertion fees. Returns the same shape as add_items() so the AJAX layer
     * can reuse the error formatter, but never writes ebay_item_id back to
     * the listings table.
     */
    public static function verify_items(array $products, array $template, array $images_map, string $credentials, string $currency, \LFLister\Api\ApiClient $client): array
    {
        $out = ['warnings' => [], 'errors' => [], 'fees' => []];

        foreach ($products as $pid => $product) {
            // The dry run has to refuse exactly what the publication would
            // refuse, otherwise "Verify OK" followed by "publish refused"
            // makes the validation tool a liar.
            $wc_product = wc_get_product((int)$pid);
            if ($wc_product && !self::product_is_publishable($wc_product)) {
                $out['errors'][$pid] = self::publish_refusal_message($wc_product);
                continue;
            }

            $item_xml = self::build_item_xml($product, $template, $images_map, $currency);
            // Price / quantity guards, the same refusal as at publication.
            if ($item_xml === '') {
                $out['errors'][$pid] = self::xml_refusal_message($product, $template);
                continue;
            }

            // VerifyAddItem is a singleton call (not batched), so we issue one
            // request per product. Cheap because eBay does not charge for it.
            $xml = '<?xml version="1.0" encoding="utf-8"?>' . "\n" . '<VerifyAddItemRequest xmlns="urn:ebay:apis:eBLBaseComponents">' . "\n" . '    ' . $credentials . "\n" . '    <Item>' . "\n" . $item_xml . "\n" . '    </Item>' . "\n" . '</VerifyAddItemRequest>';

            [$ok, $result, $error] = $client->rawRequest('VerifyAddItem', $xml, (int)$template['site_id']);
            if (!$ok) {
                $out['errors'][$pid] = $error ?: 'VerifyAddItem API call failed';
                continue;
            }

            // Parse errors / warnings from eBay response.
            $errs = [];
            $warns = [];
            if (!empty($result->Errors)) {
                foreach ($result->Errors as $e) {
                    $sev  = (string)($e->SeverityCode ?? 'Error');
                    $code = (string)($e->ErrorCode ?? '');
                    $msg  = (string)($e->LongMessage ?? $e->ShortMessage ?? '');
                    $line = $code ? "[{$code}] {$msg}" : $msg;
                    if ($sev === 'Warning') {
                        $warns[] = $line;
                    } else {
                        $errs[] = $line;
                    }
                }
            }
            if ($errs)  $out['errors'][$pid]   = implode('; ', $errs);
            if ($warns) $out['warnings'][$pid] = implode('; ', $warns);

            // Estimated listing fees (insertion + value-added features).
            if (!empty($result->Fees->Fee)) {
                // The ListingFee entry is eBay's own total of the others:
                // summing every node counted each fee twice.
                $fee_total = 0.0;
                $listing_fee = null;
                foreach ($result->Fees->Fee as $f) {
                    if ((string)($f->Name ?? '') === 'ListingFee') {
                        $listing_fee = (float)($f->Fee ?? 0);
                        continue;
                    }
                    $fee_total += (float)($f->Fee ?? 0);
                }
                if ($listing_fee !== null) {
                    $fee_total = $listing_fee;
                }
                if ($fee_total > 0) {
                    $out['fees'][$pid] = $fee_total;
                }
            }
        }

        return $out;
    }

    /**
     * Smart revise - only send changed sections.
     */
    public static function revise_item_smart(array &$product, array $template, array $images_map, string $credentials, string $currency, \LFLister\Api\ApiClient $client, array $allowed_sections = []): bool
    {
        // $allowed_sections, empty = every section may be sent. The
        // product-save hook passes the sections its template switches allow,
        // so a frozen price, title or quantity never leaves this way.
        if (empty($product['ebay_item_id'])) return false;

        // Build sections (one title builder only).
        $title     = self::build_title($product, $template);
        $title_xml = '<Title>' . self::cdata($title) . '</Title>';

        // Price
        global $wpdb;
        $listing_currency = $wpdb->get_var($wpdb->prepare(
            "SELECT currency FROM {$wpdb->prefix}lflister_listings WHERE ebay_item_id = %s",
            $product['ebay_item_id']
        ));
        $effective_currency = $listing_currency ?: $currency;
        // Computed in the currency the price is declared in below: a template
        // currency changed since the publication applies to new listings, and
        // the template's figure under this listing's code is a wrong price.
        $ebay_price = LFLISTER_Pricing::calculate(
            (float)$product['price'],
            array_merge($template, ['currency' => $effective_currency])
        );
        $price_str  = number_format($ebay_price, 2, '.', '');
        $price_xml  = "<StartPrice currencyID=\"{$effective_currency}\">{$price_str}</StartPrice>";

        // Quantity
        $qty = self::listing_qty($product, $template);
        $qty_xml = "<Quantity>{$qty}</Quantity>";

        // Description
        $description = $product['full_description'] ?? '';
        if (!empty($template['description_template'])) {
            $description = self::render_description($template['description_template'], $product);
        }
        // Description fallback. eBay REQUIRES a non-empty description (error
        // 106 'A description is required'), so a WooCommerce product without
        // a long description would fail the publish.
        if (trim(wp_strip_all_tags((string)$description)) === '') {
            $description = (string)($product['name'] ?? $product['title'] ?? $product['product'] ?? 'Item');
        }
        $desc_xml = '<Description>' . self::cdata($description) . '</Description>';

        // Shipping
        $shipping_xml = LFLISTER_Shipping::build_xml($product, $template, $effective_currency);

        // Images
        $max_images  = (int)($template['max_images'] ?? LFLISTER_MAX_IMAGES);
        $picture_xml = self::build_picture_xml($product, $images_map, $max_images);

        // Item specifics
        $specifics_xml = self::build_item_specifics($product['product_features'] ?? [], $template, $product);

        // Best Offer
        $best_offer_xml = self::build_best_offer_xml($template, $price_str);

        // Compute hashes
        $new_hashes = [
            'title'       => md5($title_xml),
            'price'       => md5($price_xml),
            'quantity'    => md5($qty_xml),
            'description' => md5($desc_xml),
            'shipping'    => md5($shipping_xml),
            'images'      => md5($picture_xml),
            'specifics'   => md5($specifics_xml),
            'best_offer'  => md5($best_offer_xml),
        ];

        // Load previous hashes
        $old_json = $wpdb->get_var($wpdb->prepare(
            "SELECT revision_hash FROM {$wpdb->prefix}lflister_listings WHERE ebay_item_id = %s",
            $product['ebay_item_id']
        ));
        $old_hashes = !empty($old_json) ? (json_decode($old_json, true) ?: []) : [];

        // Find changed
        $changed = [];
        foreach ($new_hashes as $section => $hash) {
            if (!isset($old_hashes[$section]) || $old_hashes[$section] !== $hash) {
                $changed[] = $section;
            }
        }

        if (empty($changed)) return true; // Nothing changed

        // Sections frozen by the template switches leave the revise. Their
        // hash is not stored either, so the change is detected again and sent
        // once the switch is turned back on.
        $frozen = [];
        if (!empty($allowed_sections)) {
            $frozen = array_values(array_diff($changed, $allowed_sections));
            if (!empty($frozen)) {
                $changed = array_values(array_intersect($changed, $allowed_sections));
                foreach ($frozen as $frozen_section) {
                    unset($new_hashes[$frozen_section]);
                }
                lflister_log(sprintf('[LaFactory Lister WC][sync-gate] revise item=%s : section(s) %s held back by the template switches',
                    (string)$product['ebay_item_id'], implode(', ', $frozen)));
                if (empty($changed)) {
                    return true; // nothing the switches allow has changed
                }
            }
        }

        // Price guard. A ReviseItem pushing <StartPrice>0.00</StartPrice>
        // gives away a live listing. When the computed price is <= 0 the
        // price section leaves the revise: the rest goes out, the hash of
        // that section is not saved, so the next run retries once the price
        // is fixed.
        if ($ebay_price <= 0 && in_array('price', $changed, true)) {
            $changed = array_values(array_diff($changed, ['price']));
            unset($new_hashes['price']);
            lflister_log(sprintf('[LaFactory Lister WC][price-guard] revise item=%s : price section dropped (computed %.2f <= 0)',
                (string)$product['ebay_item_id'], $ebay_price));
            if (empty($changed)) {
                self::note_failure($product, 'Not revised: the computed price is 0.');
                return false;
            }
        }

        // Same treatment for a quantity of 0. Pushing it would fail the
        // WHOLE ReviseItem (error 515), and with it the title, description
        // and price, which are legitimate. Running out of stock is not
        // handled here: LFLISTER_Sync::check_low_stock() ENDS the listing, which
        // is the only correct answer for a listing that costs fees.
        if ($qty < 1 && in_array('quantity', $changed, true)) {
            $changed = array_values(array_diff($changed, ['quantity']));
            unset($new_hashes['quantity']);
            lflister_log(sprintf('[LaFactory Lister WC][qty-guard] revise item=%s : quantity section dropped (computed %d < 1)',
                (string)$product['ebay_item_id'], $qty));
            if (empty($changed)) {
                // Only the quantity moved, to 0: a sell-out, which the stock
                // hook and check_low_stock() answer by ending the listing.
                // The product-save hook reads this flag and does not log it
                // as a failed revision.
                $product['_lflister_sold_out'] = true;
                self::note_failure($product, 'Not revised: the computed quantity is 0.');
                return false;
            }
        }

        // Build minimal XML
        $section_map = [
            'title'       => $title_xml,
            'price'       => $price_xml,
            'quantity'    => $qty_xml,
            'description' => $desc_xml,
            'shipping'    => $shipping_xml,
            'images'      => $picture_xml,
            'specifics'   => $specifics_xml,
            'best_offer'  => $best_offer_xml,
        ];

        $sections_xml = '';
        foreach ($changed as $section) {
            $sections_xml .= $section_map[$section] . "\n";
        }

        $item_id_esc = htmlspecialchars($product['ebay_item_id'], ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401);
        $xml = '<?xml version="1.0" encoding="utf-8"?>' . "\n" . '<ReviseItemRequest xmlns="urn:ebay:apis:eBLBaseComponents">' . "\n" . '    ' . $credentials . "\n" . '    <MessageID>1</MessageID>' . "\n" . '    <Item>' . "\n" . '        <ItemID>' . $item_id_esc . '</ItemID>' . "\n" . '        ' . $sections_xml . "\n" . '    </Item>' . "\n" . '</ReviseItemRequest>';

        [$ok, $revise_result] = $client->rawRequest('ReviseItem', $xml, (int)$template['site_id']);
        if (!$ok) {
            self::note_failure($product, self::ebay_refusal_text($revise_result) ?: 'eBay refused ReviseItem without a reason.');
        }

        // ReviseItemResponse returns StartTime/EndTime. A revise can move
        // the end date (duration change, switch to GTC), so the value is
        // handed back to the caller for save_listing_record to persist.
        if ($ok && $revise_result) {
            if (isset($revise_result->EndTime)) {
                $product['_lflister_listing_end'] = (string)$revise_result->EndTime;
            }
            if (isset($revise_result->StartTime)) {
                $product['_lflister_listing_start'] = (string)$revise_result->StartTime;
            }
        }

        if ($ok) {
            // Never write a mirror price of 0. When the price guard dropped
            // the section, eBay still holds the previous price, so the mirror
            // must keep the previous value instead of falling to 0.
            $fields = [
                'last_sync'     => time(),
                'revision_hash' => wp_json_encode($new_hashes),
                // eBay has just accepted this listing, so the error column
                // is emptied: it only ever holds the latest refusal.
                'last_error'    => '',
            ];
            // A frozen section was not sent, so eBay still holds its
            // previous value and the mirror must not pretend otherwise.
            if ($ebay_price > 0 && !in_array('price', $frozen, true)) {
                $fields['ebay_price'] = $ebay_price;
            }
            // Same for the quantity: when the guard dropped the section, eBay
            // still holds the previous value, and the mirror must not fall to
            // 0 and fake an out-of-stock on the eBay side.
            if ($qty >= 1 && !in_array('quantity', $frozen, true)) {
                $fields['ebay_quantity'] = $qty;
            }
            // The caller's save_listing_record() must keep these too: it
            // recomputes price and quantity, and would write back the very
            // values this revise kept off eBay.
            $product['_lflister_mirror_kept'] = array_keys(array_diff_key(
                ['price' => true, 'quantity' => true],
                array_filter(['price' => isset($fields['ebay_price']), 'quantity' => isset($fields['ebay_quantity'])])
            ));
            // Same rule as save_listing_record: the end date is only written
            // when eBay has just given one.
            $rev_end = self::parse_ebay_time($product['_lflister_listing_end'] ?? null);
            if ($rev_end > 0) {
                $fields['listing_end'] = $rev_end;
            }
            $wpdb->update(LFLISTER_DB::table('listings'), $fields, ['ebay_item_id' => $product['ebay_item_id']]);
        }

        return $ok;
    }

    /**
     * Append a retired eBay item ID to the rolling history kept in the
     * `item_id_history` column of `lflister_listings` (a JSON array).
     */
    public static function append_item_history(int $product_id, int $template_id, string $old_item_id): void
    {
        global $wpdb;
        if (!$product_id || $old_item_id === '') return;
        $tbl = LFLISTER_DB::table('listings');
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT id, item_id_history FROM {$wpdb->prefix}lflister_listings WHERE product_id = %d AND template_id = %d ORDER BY id DESC LIMIT 1",
            $product_id, $template_id
        ), ARRAY_A);
        if (!$row) return;
        $history = [];
        if (!empty($row['item_id_history'])) {
            $decoded = json_decode($row['item_id_history'], true);
            if (is_array($decoded)) $history = $decoded;
        }
        $history[] = ['item_id' => $old_item_id, 'retired_at' => time()];
        if (count($history) > 20) $history = array_slice($history, -20);
        $wpdb->update($tbl, ['item_id_history' => wp_json_encode($history)], ['id' => (int)$row['id']]);
    }

    /**
     * Read the item id history of a product (most recent first).
     */
    public static function get_item_history(int $product_id, int $template_id = 0): array
    {
        global $wpdb;
        $raw = $template_id
            ? $wpdb->get_var($wpdb->prepare("SELECT item_id_history FROM {$wpdb->prefix}lflister_listings WHERE product_id = %d AND template_id = %d ORDER BY id DESC LIMIT 1", $product_id, $template_id))
            : $wpdb->get_var($wpdb->prepare("SELECT item_id_history FROM {$wpdb->prefix}lflister_listings WHERE product_id = %d ORDER BY id DESC LIMIT 1", $product_id));
        if (!$raw) return [];
        $h = json_decode($raw, true);
        return is_array($h) ? array_reverse($h) : [];
    }

    public static function relist_item(array &$product, array $template, array $images_map, string $credentials, string $currency, \LFLister\Api\ApiClient $client): bool
    {
        $item_xml = self::build_item_xml($product, $template, $images_map, $currency);

        $old_item_id = (string)($product['ebay_item_id'] ?? '');
        $site_id     = (int)($template['site_id'] ?? 0);
        $account_id  = (int)($template['account_id'] ?? 0);

        // A DELIBERATELY redundant second lock. The relist is the path that
        // puts a listing that costs fees back online without a human clicking
        // anything, so it must never depend on the export_products() gate
        // alone. Origin 'auto' is assumed: a relist is a side effect by
        // nature.
        $relist_verdict = self::publication_gate(
            (int)($template['template_id'] ?? 0), (int)($product['product_id'] ?? 0)
        );
        if (!$relist_verdict['allowed']) {
            self::log_publication_block($relist_verdict);
            lflister_log("[LaFactory Lister WC][relist] ABORT item={$old_item_id} : " . $relist_verdict['code']);
            self::note_failure($product, (string)($relist_verdict['message'] ?? '') ?: (string)$relist_verdict['code']);
            return false;
        }

        // Price / quantity guards. The auto-relist goes through here, and a
        // production listing is never reopened at 0.00, nor republished (and
        // paid for) with a quantity of 0.
        if ($item_xml === '') {
            lflister_log("[LaFactory Lister WC][relist] ABORT item={$old_item_id} : price/qty guard (nothing publishable)");
            self::note_failure($product, 'Not relisted: the computed price or quantity is 0.');
            return false;
        }

        // eBay relists an item that was already relisted, even while that
        // relist is live: the chain is followed before any RelistItem.
        $guard = LFLISTER_Lineage::relist_guard($product, $client, $site_id);
        $row_status = (string)($product['_listing_row']['status'] ?? '');
        if ($guard === 'live' && $row_status !== 'Ended') {
            // The revise fallback: the listing itself is live, so the revise
            // refusal stands and nothing is relisted.
            self::note_failure($product, "Not relisted: item {$old_item_id} is live on eBay.");
            return false;
        }
        if ($guard === 'adopted' || $guard === 'live') {
            return self::take_over_relist($product, $template, $old_item_id);
        }
        if ($guard !== 'relist') {
            self::note_failure($product, (string)($product['_lflister_lineage_error'] ?? ''));
            // eBay does not know the item: decided like a refused relist.
            if ($guard === 'gone') {
                $product['_lflister_relist_refused'] = true;
            }
            return false;
        }
        // A relist is a new listing: another template of the shop may keep
        // this product live on the same account and site.
        $sibling = LFLISTER_Lineage::sibling_live_listing((int)($product['product_id'] ?? 0), (int)($template['template_id'] ?? 0), $account_id, $site_id, $client);
        if ($sibling['verdict'] !== 'none') {
            self::note_failure($product, LFLISTER_Lineage::refuse_for_sibling($sibling));
            return false;
        }
        if (defined('WP_DEBUG') && WP_DEBUG) {
            lflister_log(sprintf('[LaFactory Lister WC][relist] PRE item=%s account=%d site=%d xml_size=%d currency=%s',
                $old_item_id, $account_id, $site_id, strlen($item_xml), $currency));
        }

        $xml = '<?xml version="1.0" encoding="utf-8"?>' . "\n" . '<RelistItemRequest xmlns="urn:ebay:apis:eBLBaseComponents">' . "\n" . '    ' . $credentials . "\n" . '    <Item>' . "\n" . '        <ItemID>' . $product['ebay_item_id'] . '</ItemID>' . "\n" . '        ' . $item_xml . "\n" . '    </Item>' . "\n" . '</RelistItemRequest>';

        [$ok, $result] = $client->rawRequest('RelistItem', $xml, (int)$template['site_id']);
        if (!$ok) {
            self::note_failure($product, self::ebay_refusal_text($result) ?: 'eBay refused RelistItem without a reason.');
            // An answer from eBay (not a transport or parse failure): the
            // caller decides from eBay's state instead of leaving it stuck.
            if ($result instanceof \SimpleXMLElement && isset($result->Errors)) {
                $product['_lflister_relist_refused'] = true;
            }
        }
        // A relist IS a new listing, with its own StartTime/EndTime. Without
        // capturing them the row put back to Active inherits an empty (or
        // stale) end date and can never be detected as expired again.
        if ($ok && $result) {
            if (isset($result->StartTime)) {
                $product['_lflister_listing_start'] = (string)$result->StartTime;
            }
            if (isset($result->EndTime)) {
                $product['_lflister_listing_end'] = (string)$result->EndTime;
            }
        }
        if ($ok && !empty($result->ItemID)) {
            $new_id = (string)$result->ItemID;
            // Preserve the rolling history of eBay item IDs.
            if ($old_item_id !== '' && $old_item_id !== $new_id) {
                self::append_item_history(
                    (int)($product['product_id'] ?? 0),
                    (int)($template['template_id'] ?? 0),
                    $old_item_id
                );
            }
            $product['ebay_item_id'] = $new_id;
        }

        if (defined('WP_DEBUG') && WP_DEBUG) {
            $new_item_id = (string)($product['ebay_item_id'] ?? '');
            $ack = ($result && isset($result->Ack)) ? (string)$result->Ack : ($ok ? 'Success' : 'Failure');
            lflister_log(sprintf('[LaFactory Lister WC][relist] POST old_item=%s new_item=%s ack=%s ok=%s',
                $old_item_id, $new_item_id, $ack, $ok ? '1' : '0'));
        }

        // A RelistItem Ack=Success can be followed by a silent re-end
        // (PayPalHold warning, GTC expiry, out-of-stock auto-end). Without
        // this verification the mirror marks listings Active while eBay
        // GetItem answers Completed, and the Listings screen shows a badge
        // that lies. GetItem is called again to confirm that ListingStatus is
        // 'Active' before returning true.
        if ($ok && !empty($product['ebay_item_id'])) {
            $verify_xml = '<?xml version="1.0" encoding="utf-8"?>'
                . '<GetItemRequest xmlns="urn:ebay:apis:eBLBaseComponents">'
                . $credentials
                . '<ItemID>' . htmlspecialchars((string)$product['ebay_item_id'], ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401) . '</ItemID>'
                . '</GetItemRequest>';
            [$v_ok, $v_res] = $client->rawRequest('GetItem', $verify_xml, (int)$template['site_id']);
            // This control GetItem is already paid for and carries
            // ListingDetails, so it is used as a fallback when RelistItem
            // returned no EndTime.
            if ($v_ok && isset($v_res->Item->ListingDetails->EndTime)
                && empty($product['_lflister_listing_end'])) {
                $product['_lflister_listing_end'] = (string)$v_res->Item->ListingDetails->EndTime;
                if (isset($v_res->Item->ListingDetails->StartTime)) {
                    $product['_lflister_listing_start'] = (string)$v_res->Item->ListingDetails->StartTime;
                }
            }
            // The same GetItem carries ViewItemURL, the exact URL of the
            // listing in the RIGHT environment. It is the only reliable
            // source for the host: the seller list serves www.ebay.com even
            // for sandbox listings.
            if ($v_ok && !empty($v_res->Item->ListingDetails->ViewItemURL)) {
                $product['_lflister_listing_url'] = (string)$v_res->Item->ListingDetails->ViewItemURL;
            }
            if ($v_ok && isset($v_res->Item->SellingStatus->ListingStatus)) {
                $real_status = (string)$v_res->Item->SellingStatus->ListingStatus;
                if (defined('WP_DEBUG') && WP_DEBUG) {
                    lflister_log("[LaFactory Lister WC] RelistItem post-verify {$product['ebay_item_id']} : eBay says {$real_status}");
                }
                if (!LFLISTER_Lineage::item_is_live((string)$product['ebay_item_id'], $real_status, self::parse_ebay_time($v_res->Item->ListingDetails->EndTime ?? null))) {
                    self::note_failure($product, sprintf('eBay accepted the relist, then reports the listing as %s.', $real_status));
                    return false;
                }
            }
        }

        return $ok;
    }

    /**
     * A listing found live on eBay instead of a relist (a relist of the row's
     * item, or the item itself for an Ended row) is taken over. When another
     * row of this shop tracks it, that row is set right and this one is not
     * written onto the same ItemID.
     */
    private static function take_over_relist(array &$product, array $template, string $old_item_id): bool
    {
        global $wpdb;
        $live_item = (string)$product['ebay_item_id'];
        $tbl = LFLISTER_DB::table('listings');
        $known = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}lflister_listings WHERE ebay_item_id = %s AND NOT (product_id = %d AND template_id = %d) LIMIT 1",
            $live_item, (int)($product['product_id'] ?? 0), (int)($template['template_id'] ?? 0)
        ));
        if ($known > 0) {
            $wpdb->update($tbl, ['status' => 'Active', 'last_sync' => time()], ['id' => $known]);
            $product['ebay_item_id'] = $old_item_id;
            self::note_failure($product, sprintf(
                'Not relisted: item %s is back online as item %s, tracked by listing #%d, now shown as Active.',
                $old_item_id, $live_item, $known));
            return false;
        }
        if ($live_item !== $old_item_id) {
            self::append_item_history((int)($product['product_id'] ?? 0), (int)($template['template_id'] ?? 0), $old_item_id);
        }
        $product['_lflister_adopted'] = true;
        LFLISTER_Sync::log_event('relist_adopted', LFLISTER_Sync::STATUS_OK, sprintf(
            'item %s is live on eBay as item %s: taken over, not relisted twice', $old_item_id, $live_item));
        return true;
    }

    /**
     * Keep the reason of a failed revise or relist on the product row, so the
     * caller can show eBay's words instead of "failed". The first reason wins:
     * when a revise fails and the relist fallback fails after it, the revise
     * is the cause the merchant has to fix.
     */
    private static function note_failure(array &$product, string $reason): void
    {
        $reason = trim($reason);
        if ($reason !== '' && empty($product['_lflister_last_error'])) {
            $product['_lflister_last_error'] = $reason;
        }
    }

    /**
     * eBay's reason for a refused call, blocking errors before warnings and
     * each named by its severity. Empty when the response has no Errors node.
     */
    private static function ebay_refusal_text($response): string
    {
        if (!($response instanceof \SimpleXMLElement) || !isset($response->Errors)) {
            return '';
        }
        $fatal = [];
        $warnings = [];
        foreach ($response->Errors as $e) {
            $msg = trim((string)($e->LongMessage ?? $e->ShortMessage ?? ''));
            if ($msg === '') {
                continue;
            }
            $code = (string)($e->ErrorCode ?? '');
            $is_fatal = (string)($e->SeverityCode ?? 'Error') === 'Error';
            $line = ($is_fatal ? 'Error' : 'Warning') . ($code !== '' ? " {$code}" : '') . ": {$msg}";
            if ($is_fatal) {
                $fatal[] = $line;
            } else {
                $warnings[] = $line;
            }
        }
        return implode('; ', array_merge($fatal, $warnings));
    }

    /**
     * End EVERY Active listing of a product, whatever the marketplace, the
     * template or the account. Reuses end_products() per template group, so
     * the per-account routing and the database update stay in one place.
     *
     * @return array ['ended' => int, 'groups' => int, 'errors' => string[]]
     */
    public static function end_product_everywhere(int $product_id): array
    {
        global $wpdb;
        $out = ['ended' => 0, 'groups' => 0, 'errors' => [], 'results' => []];
        $tpl_ids = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT template_id FROM {$wpdb->prefix}lflister_listings WHERE product_id = %d AND status IN ('Active', 'Ended')",
            $product_id
        ));
        if (empty($tpl_ids)) {
            $out['errors'][] = __('No active listing for this product.', 'lafactory-lister-for-ebay');
            return $out;
        }
        foreach ($tpl_ids as $tid) {
            $out['groups']++;
            try {
                $r = self::end_products([$product_id], (int)$tid);
                $out['ended'] += count((array)($r['ended'] ?? []));
                $out['results'] = array_merge(
                    $out['results'],
                    (array)($r['results'] ?? [])
                );
                foreach ((array)($r['errors'] ?? []) as $e) {
                    $out['errors'][] = $e;
                }
            } catch (\Throwable $e) {
                $out['errors'][] = 'template ' . (int)$tid . ': ' . $e->getMessage();
            }
        }
        return $out;
    }

    /**
     * eBay error codes that mean a listing is already closed or deleted on
     * eBay. When EndItem fails with only these, the item IS effectively ended
     * on eBay, so the local status must still be synced to 'Ended' instead of
     * staying at 'Active' for good.
     *   1047 = "The auction has already been closed."
     *
     * Error 17 is deliberately excluded: it also means "you are not the
     * seller", which proves an account mismatch, not that the listing ended.
     */
    public static function ended_error_codes(): array
    {
        return ['1047'];
    }

    /**
     * True when a failed EndItem response explicitly proves that the item is
     * already ended. A valid XML document or warnings alone are not evidence:
     * at least one Error-severity node must carry a recognized soft code, and
     * every Error-severity node must be soft.
     */
    public static function end_response_is_ended($result): bool
    {
        if (!($result instanceof \SimpleXMLElement) || !isset($result->Errors)) {
            return false;
        }
        $soft = self::ended_error_codes();
        $has_soft_error = false;
        foreach ($result->Errors as $e) {
            if ((string)($e->SeverityCode ?? 'Error') !== 'Error') {
                continue;
            }
            if (!in_array((string)($e->ErrorCode ?? ''), $soft, true)) {
                return false;
            }
            $has_soft_error = true;
        }
        return $has_soft_error;
    }

    /**
     * End one exact local listing and report both sides of the operation.
     *
     * A remote ACK is not enough: ok=true is returned only after the exact
     * local row can be read back as Ended.
     */
    public static function end_listing_by_id(int $listing_id): array
    {
        global $wpdb;

        $out = [
            'ok'           => false,
            'code'         => '',
            'listing_id'   => $listing_id,
            'ebay_item_id' => '',
            'remote_ended' => false,
            'local_ended'  => false,
            'errors'       => [],
        ];
        if ($listing_id <= 0) {
            $out['code'] = 'invalid_listing_id';
            $out['errors'][] = __('Invalid listing ID.', 'lafactory-lister-for-ebay');
            return $out;
        }

        $tbl_l = LFLISTER_DB::table('listings');
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT l.id, l.ebay_item_id, l.status, l.site_id,
                    l.product_id, l.template_id,
                    COALESCE(t.account_id, 0) AS account_id,
                    COALESCE(l.site_id, t.site_id, 0) AS resolved_site_id
               FROM {$wpdb->prefix}lflister_listings l
               LEFT JOIN {$wpdb->prefix}lflister_templates t ON t.template_id = l.template_id
              WHERE l.id = %d",
            $listing_id
        ), ARRAY_A);
        if (!$row) {
            $out['code'] = 'listing_not_found';
            $out['errors'][] = __('Listing not found.', 'lafactory-lister-for-ebay');
            return $out;
        }

        $item_id = trim((string)($row['ebay_item_id'] ?? ''));
        $out['ebay_item_id'] = $item_id;
        // A local Ended flag is not remote proof: it can have been written
        // after a failed EndItem call. Replays therefore execute the same
        // idempotent EndItem proof as active rows.
        $was_locally_ended = (string)$row['status'] === 'Ended';
        if (!in_array((string)$row['status'], ['Active', 'Ended'], true)) {
            $out['code'] = 'listing_not_active';
            $out['errors'][] = __('The listing is not active on eBay.', 'lafactory-lister-for-ebay');
            return $out;
        }
        if ($item_id === '') {
            if ($was_locally_ended) {
                // Idempotent replay after completed cleanup: no live ItemID
                // remains, and the exact local row is still Ended.
                $out['ok'] = true;
                $out['code'] = 'already_ended';
                $out['local_ended'] = true;
                return $out;
            }
            $out['code'] = 'missing_ebay_item_id';
            $out['errors'][] = __('The listing has no eBay ItemID.', 'lafactory-lister-for-ebay');
            return $out;
        }

        // 0 means "the single connected account", as on every other mutation
        // path: a template saved before multi-account carries 0, and its
        // listings could not be ended from this route.
        $account_id = \LFLISTER_OAuth::listing_account_id((int)$row['account_id']);
        if ($account_id <= 0) {
            $out['code'] = 'account_unavailable';
            $out['errors'][] = __('The listing is not linked to an exact eBay account.', 'lafactory-lister-for-ebay');
            return $out;
        }
        if (LFLISTER_Sync::claim_mutation_lock('account:' . $account_id) === null) {
            $out['code'] = 'mutation_busy';
            $out['errors'][] = __('Another eBay mutation is already running for this account.', 'lafactory-lister-for-ebay');
            return $out;
        }

        try {
            $client = \LFLister\Api\ApiClient::fromSettings(
                (int)$row['resolved_site_id'],
                null,
                $account_id
            );
            $credentials = $client->credentialsXml();
            $safe_item_id = htmlspecialchars($item_id, ENT_XML1 | ENT_COMPAT, 'UTF-8');
            $xml = '<?xml version="1.0" encoding="utf-8"?>' . "\n" . '<EndItemRequest xmlns="urn:ebay:apis:eBLBaseComponents">' . "\n" . '    ' . $credentials . "\n" . '    <ItemID>' . $safe_item_id . '</ItemID>' . "\n" . '    <EndingReason>NotAvailable</EndingReason>' . "\n" . '</EndItemRequest>';
            [$remote_ok, $response] = $client->rawRequest('EndItem', $xml);
        } catch (Throwable $e) {
            $out['code'] = 'ebay_request_failed';
            $out['errors'][] = $e->getMessage();
            return $out;
        }

        $out['remote_ended'] = (bool)$remote_ok || self::end_response_is_ended($response);
        if (!$out['remote_ended']) {
            $out['code'] = 'ebay_end_rejected';
            if ($response instanceof SimpleXMLElement && isset($response->Errors)) {
                foreach ($response->Errors as $error) {
                    if ((string)($error->SeverityCode ?? 'Error') !== 'Error') {
                        continue;
                    }
                    $message = trim((string)($error->LongMessage ?? $error->ShortMessage ?? ''));
                    if ($message !== '') {
                        $out['errors'][] = $message;
                    }
                }
            }
            if (empty($out['errors'])) {
                $out['errors'][] = __('eBay did not confirm the end operation.', 'lafactory-lister-for-ebay');
            }
            return $out;
        }

        $updated = $wpdb->update($tbl_l, [
            'status'      => 'Ended',
            'listing_end' => time(),
            'last_sync'   => time(),
        ], [
            'id'           => $listing_id,
            'ebay_item_id' => $item_id,
        ]);
        $stored_status = (string)$wpdb->get_var($wpdb->prepare(
            "SELECT status FROM {$wpdb->prefix}lflister_listings WHERE id = %d AND ebay_item_id = %s",
            $listing_id,
            $item_id
        ));
        $out['local_ended'] = $stored_status === 'Ended';
        if ($updated === false || !$out['local_ended']) {
            $out['code'] = 'local_update_failed';
            $out['errors'][] = __('eBay ended the listing, but the local mirror could not be confirmed as Ended.', 'lafactory-lister-for-ebay');
            return $out;
        }

        $out['ok'] = true;
        $out['code'] = $was_locally_ended ? 'already_ended' : 'ended';
        return $out;
    }

    public static function end_products(
        array $product_ids,
        int $template_id,
        array $restrict_listing_ids = []
    ): array {
        global $wpdb;
        $product_ids = LFLISTER_Sync::strict_positive_ids($product_ids);
        $restrict_listing_ids = LFLISTER_Sync::strict_positive_ids($restrict_listing_ids);
        if ($template_id <= 0 || empty($product_ids)) {
            throw new \UnexpectedValueException(
                esc_html__('Select a template and at least one product.', 'lafactory-lister-for-ebay')
            );
        }

        if (!empty($restrict_listing_ids)) {
            $listings = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}lflister_listings WHERE template_id = %d AND status IN ('Active', 'Ended') AND product_id IN ("
                . implode(',', array_fill(0, count($product_ids), '%d'))
                . ') AND id IN ('
                . implode(',', array_fill(0, count($restrict_listing_ids), '%d'))
                . ') ORDER BY product_id ASC, id ASC',
                array_merge([$template_id], $product_ids, $restrict_listing_ids)
            ), ARRAY_A) ?: [];
        } else {
            $listings = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}lflister_listings WHERE template_id = %d AND status IN ('Active', 'Ended') AND product_id IN ("
                . implode(',', array_fill(0, count($product_ids), '%d'))
                . ') ORDER BY product_id ASC, id ASC',
                array_merge([$template_id], $product_ids)
            ), ARRAY_A) ?: [];
        }

        $found_product_ids = array_values(array_unique(array_map(
            static function (array $listing): int {
                return (int)$listing['product_id'];
            },
            $listings
        )));
        sort($found_product_ids, SORT_NUMERIC);
        $expected_product_ids = $product_ids;
        sort($expected_product_ids, SORT_NUMERIC);
        if ($found_product_ids !== $expected_product_ids) {
            throw new LFLISTER_Selection_Conflict_Exception(
                esc_html__('At least one selected product has no matching listing for this template. Nothing was ended.', 'lafactory-lister-for-ebay'),
                409
            );
        }
        if (!empty($restrict_listing_ids)) {
            $found_listing_ids = array_values(array_unique(array_map(
                static function (array $listing): int {
                    return (int)$listing['id'];
                },
                $listings
            )));
            sort($found_listing_ids, SORT_NUMERIC);
            $expected_listing_ids = $restrict_listing_ids;
            sort($expected_listing_ids, SORT_NUMERIC);
            if ($found_listing_ids !== $expected_listing_ids) {
                throw new LFLISTER_Selection_Conflict_Exception(
                    esc_html__('At least one selected listing is missing or belongs to another template. Nothing was ended.', 'lafactory-lister-for-ebay'),
                    409
                );
            }
        }

        $ended = [];
        $errors = [];
        $results = [];
        $product_ok = array_fill_keys($expected_product_ids, true);
        foreach ($listings as $listing) {
            $pid = (int)$listing['product_id'];
            $result = self::end_listing_by_id((int)$listing['id']);
            $results[] = $result;
            if (!empty($result['ok'])) {
                continue;
            }
            $product_ok[$pid] = false;
            $result_errors = (array)($result['errors'] ?? []);
            if (empty($result_errors)) {
                $result_errors[] = (string)($result['error'] ?? __('EndItem failed without an eBay error message.', 'lafactory-lister-for-ebay'));
            }
            foreach ($result_errors as $error) {
                $errors[] = sprintf(
                    'Product #%d, listing #%d: %s',
                    $pid,
                    (int)$listing['id'],
                    (string)$error
                );
            }
        }
        foreach ($expected_product_ids as $pid) {
            if (!empty($product_ok[$pid])) {
                $ended[] = $pid;
            }
        }

        return [
            'ended'  => array_values(array_unique(array_map('intval', $ended))),
            'errors' => $errors,
            'results' => $results,
        ];
    }

    /**
     * Convert an eBay timestamp into an epoch.
     *
     * eBay returns its dates in ISO-8601 UTC ("YYYY-MM-DDTHH:MM:SS.000Z") in
     * AddItem/RelistItem/ReviseItem (StartTime, EndTime) and in
     * ListingDetails->EndTime for GetItem / GetMyeBaySelling.
     *
     * Returns 0 when the value is absent or unreadable. 0 means "date
     * unknown", NEVER "now": an invented date is undetectable, whereas a 0 is
     * visible and can be backfilled.
     */
    public static function parse_ebay_time($value): int
    {
        if ($value === null) return 0;
        $raw = trim((string)$value);
        if ($raw === '') return 0;
        $ts = strtotime($raw);
        return ($ts === false || $ts <= 0) ? 0 : (int)$ts;
    }

    /**
     * Fall back on `TimeLeft` (an ISO-8601 duration such as "P2DT3H14M52S")
     * when eBay returns the remaining time but no end date.
     * GetMyeBaySelling/ActiveList always provides it, so this fallback covers
     * for free the cases where ListingDetails is missing from the shortened
     * response.
     *
     * @return int end epoch, or 0 when the duration is absent or unreadable.
     */
    public static function end_time_from_time_left($value, ?int $now = null): int
    {
        if ($value === null) return 0;
        $raw = trim((string)$value);
        if ($raw === '' || $raw[0] !== 'P') return 0;
        try {
            $base = new \DateTimeImmutable('@' . ($now ?? time()));
            return (int)$base->add(new \DateInterval($raw))->getTimestamp();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * Save listing record after export.
     *
     * `listing_end` and `listing_start` come from eBay when eBay gives them
     * (`$product['_lflister_listing_end']` / `_lflister_listing_start`, set by
     * add_items(), relist_item() and revise_item_smart()). With no eBay date,
     * NOTHING is written rather than a zero, so a revise never overwrites a
     * known end date with 0.
     */
    public static function save_listing_record(array $product, array $template, string $currency): void
    {
        global $wpdb;
        $table = LFLISTER_DB::table('listings');

        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT id, ebay_item_id, currency FROM {$wpdb->prefix}lflister_listings WHERE product_id = %d AND template_id = %d",
            (int)$product['product_id'], (int)$template['template_id']
        ), ARRAY_A);
        $same_item = $existing && (string)$existing['ebay_item_id'] === (string)$product['ebay_item_id'];
        // A revise leaves the listing in the currency eBay holds it in: the
        // mirror keeps that currency and a price computed in it. A template
        // currency changed since then reaches the next publication only.
        if ($same_item && (string)$existing['currency'] !== '') {
            $currency = (string)$existing['currency'];
        }

        $ebay_price = LFLISTER_Pricing::calculate((float)$product['price'], array_merge($template, ['currency' => $currency]));
        // The same computation as the XML actually sent to eBay
        // (listing_qty). A separate formula could write 0 in the mirror while
        // the listing goes out at 1 for a product with unmanaged stock: the
        // row would read as a quantity mismatch, and an Active row with
        // quantity 0 falls into the auto-relist pool.
        $qty = self::listing_qty($product, $template);

        $data = [
            'ebay_item_id'  => $product['ebay_item_id'],
            'product_id'    => (int)$product['product_id'],
            'template_id'   => (int)$template['template_id'],
            'status'        => 'Active',
            'listing_type'  => $template['listing_type'] ?? LFLISTER_LISTING_FIXED,
            'currency'      => $currency,
            'ebay_price'    => $ebay_price,
            'ebay_quantity' => $qty,
            'last_sync'     => time(),
            // The mode is read on the account of the template, not on the
            // global setting. A fresh ViewItemURL, when eBay gave one,
            // overrides this deduction below.
            'ebay_url'      => self::item_url(
                (string)$product['ebay_item_id'],
                (int)$template['site_id'],
                (int)($template['account_id'] ?? 0)
            ),
            'title'         => mb_substr(wp_strip_all_tags($product['product'] ?? ''), 0, 255, 'UTF-8'),
            // A successful publish/revise must clear any stale error left by
            // an earlier failed attempt, otherwise a healthy Active listing
            // keeps an old "last_error" for ever and the grid shows a phantom
            // error badge.
            'last_error'    => '',
        ];
        // What the revise did not send (frozen, or dropped by its price or
        // quantity guard) is still the previous value on eBay: the mirror
        // keeps it, or a listing still selling 5 would read 0 here and never
        // be pushed again.
        foreach ((array)($product['_lflister_mirror_kept'] ?? []) as $kept) {
            unset($data[$kept === 'price' ? 'ebay_price' : 'ebay_quantity']);
        }

        // The marketplace is a property of the template, known AT THE TIME
        // of the call (AddItems/ReviseItem go out with
        // `(int)$template['site_id']`). Writing it here avoids the GetItem
        // round trip of the backfill, which spends Trading quota to
        // rediscover data we already had.
        if (LFLISTER_DB::column_exists($table, 'site_id')) {
            $data['site_id'] = (int)($template['site_id'] ?? 0);
        }

        // Set seller_id from the account of the template. Without it,
        // sync_listing_statuses (which is scoped by seller_id) does not find
        // the listings published by the plugin, so they get neither the Ended
        // detection nor the quantity refresh.
        $lst_acc_id = (int)($template['account_id'] ?? 0);
        $lst_acc    = [];
        if ($lst_acc_id > 0 && class_exists('LFLISTER_OAuth')) {
            $lst_acc = LFLISTER_OAuth::get_account($lst_acc_id) ?: [];
            if (!empty($lst_acc['seller_id'])) {
                $data['seller_id'] = (string)$lst_acc['seller_id'];
            }
        }

        // The real dates eBay returned for THIS publication.
        $ebay_start = self::parse_ebay_time($product['_lflister_listing_start'] ?? null);
        $ebay_end   = self::parse_ebay_time($product['_lflister_listing_end'] ?? null);
        if ($ebay_end > 0) {
            $data['listing_end'] = $ebay_end;
        }

        // The URL comes from ViewItemURL when eBay gave one, and only when
        // its host matches the mode of the account. Otherwise the deduction
        // stands (item_url), which reads the mode of the ACCOUNT.
        $fresh_url = trim((string)($product['_lflister_listing_url'] ?? ''));
        $acc_mode  = '';
        if ($lst_acc_id > 0 && !empty($lst_acc['listing_mode'])) {
            $acc_mode = (string)$lst_acc['listing_mode'];
        }
        if ($fresh_url !== '' && stripos($fresh_url, 'http') === 0
            && self::view_url_matches_mode($fresh_url, $acc_mode)) {
            $data['ebay_url'] = substr($fresh_url, 0, 512);
        }

        if ($existing) {
            // On an UPDATE, `listing_start` only moves when eBay redated the
            // listing (a relist is a new listing, so a new start). A plain
            // ReviseItem must NOT reset the go-live date to today, which
            // would make the age of a listing unreadable.
            if ($ebay_start > 0) {
                $data['listing_start'] = $ebay_start;
            }
            $wpdb->update($table, $data, ['id' => (int)$existing['id']]);
            $listing_id = (int)$existing['id'];
        } else {
            $data['listing_start'] = $ebay_start > 0 ? $ebay_start : time();
            LFLISTER_DB::insert($table, $data);
            $listing_id = (int)$wpdb->insert_id;
        }

        // A publication under a new ItemID starts the set of variation SKUs
        // eBay holds: the per-SKU stock push sends 0 to any of them the shop
        // withdraws later. Under the same ItemID the per-SKU push keeps it.
        if (!$same_item && ($template['use_variations'] ?? 'N') === 'Y' && !empty($product['variations'])) {
            LFLISTER_Sync::remember_published_variation_skus(
                (int)$data['product_id'],
                $listing_id,
                (string)$data['ebay_item_id'],
                array_column((array)$product['variations'], 'sku'),
                true
            );
        }

        if ($ebay_end <= 0) {
            // When eBay gives no end date, it is logged, so an empty
            // listing_end column never goes unnoticed.
            lflister_log(sprintf(
                '[LaFactory Lister WC][listing_end] item=%s product=%d tpl=%d : eBay returned no EndTime for this call',
                (string)$product['ebay_item_id'], (int)$data['product_id'], (int)$data['template_id']
            ));
        }

        // Store eBay item ID in product meta
        update_post_meta($data['product_id'], '_lflister_ebay_item_id', $data['ebay_item_id']);
        update_post_meta($data['product_id'], '_lflister_listing_status', 'Active');
    }

    /**
     * Write or update a listing record with status='Error' and the raw API error message.
     */
    public static function save_listing_error(array $product, array $template, string $error_msg): void
    {
        global $wpdb;
        $table = LFLISTER_DB::table('listings');

        $product_id  = (int)$product['product_id'];
        $template_id = (int)$template['template_id'];
        $error_msg   = mb_substr($error_msg, 0, 2000, 'UTF-8');

        $existing_row = $wpdb->get_row($wpdb->prepare(
            "SELECT id, ebay_item_id, status FROM {$wpdb->prefix}lflister_listings WHERE product_id = %d AND template_id = %d",
            $product_id, $template_id
        ), ARRAY_A);
        $existing = $existing_row ? (int)$existing_row['id'] : 0;

        $data = [
            'status'     => 'Error',
            'last_error' => $error_msg,
            'last_sync'  => time(),
        ];

        // A listing that exists on eBay keeps its status when a revise or a
        // relist is refused: the refusal changes nothing on eBay. Marked
        // Error, a live listing would leave every query on status 'Active',
        // the stock push on a sale and the status refresh included, and keep
        // selling stock the shop does not have.
        $keeps_status = $existing_row
            && (string)$existing_row['ebay_item_id'] !== ''
            && (string)$existing_row['ebay_item_id'] !== '0'
            && in_array((string)$existing_row['status'], ['Active', 'Ended'], true);
        if ($keeps_status) {
            unset($data['status']);
        }

        // The error row carries the marketplace of the template. The sync
        // backfill cannot fill it later: it only looks at Active listings
        // that have an ebay_item_id, so a "refused on eBay France" error
        // would be displayed with no market.
        if (LFLISTER_DB::column_exists($table, 'site_id')) {
            $data['site_id'] = (int)($template['site_id'] ?? 0);
        }

        if ($existing) {
            $wpdb->update($table, $data, ['id' => $existing]);
        } else {
            LFLISTER_DB::insert($table, $data + [
                'product_id'    => $product_id,
                'template_id'   => $template_id,
                'ebay_item_id'  => 0,
                'listing_type'  => $template['listing_type'] ?? LFLISTER_LISTING_FIXED,
                'currency'      => LFLISTER_Pricing::get_currency($template),
                'ebay_price'    => 0,
                'ebay_quantity' => 0,
                'listing_start' => 0,
                'title'         => mb_substr(wp_strip_all_tags($product['product'] ?? ''), 0, 255, 'UTF-8'),
            ]);
        }

        if (!$keeps_status) {
            update_post_meta($product_id, '_lflister_listing_status', 'Error');
        }
    }

    /**
     * Build picture XML.
     */
    private static function build_picture_xml(array $product, array $images_map, int $max_images = 12): string
    {
        // A template saved with 0 before Templates::save() clamped it: the
        // default, never a listing without pictures.
        if ($max_images < 1) {
            $max_images = (int) LFLISTER_MAX_IMAGES;
        }
        $urls = [];
        foreach ($product['images'] ?? [] as $url) {
            if (count($urls) >= $max_images) break;
            $key = md5($url);
            $urls[] = $images_map[$key] ?? $url;
        }

        if (empty($urls)) return '';

        $xml = "<PictureDetails>\n";
        foreach ($urls as $url) {
            $xml .= "    <PictureURL>" . htmlspecialchars($url, ENT_XML1) . "</PictureURL>\n";
        }
        $xml .= "</PictureDetails>";
        return $xml;
    }

    /**
     * Build item specifics XML from product attributes.
     * Supports template item_specifics in two formats:
     *   - JSON: [{"name":"Book Title","value":"{title}"},...]
     *   - CSV:  "Book Title={title}\nFormat=Paperback"  (one Name=Value per line)
     */
    private static function build_item_specifics(array $features, array $template, array $product = []): string
    {
        $specifics = [];

        // From product attributes
        foreach ($features as $f) {
            if (!empty($f['name']) && !empty($f['value'])) {
                $specifics[$f['name']] = $f['value'];
            }
        }

        // From template item_specifics (JSON or CSV key=value)
        if (!empty($template['item_specifics'])) {
            $raw = trim($template['item_specifics']);

            // Try JSON first
            $tpl_specifics = json_decode($raw, true);
            if (is_array($tpl_specifics)) {
                foreach ($tpl_specifics as $spec) {
                    if (!empty($spec['name'])) {
                        $specifics[$spec['name']] = $spec['value'] ?? '';
                    }
                }
            } else {
                // Fallback: CSV "Name=Value" one per line (or comma-separated)
                $lines = preg_split('/[\n,]+/', $raw);
                foreach ($lines as $line) {
                    $line = trim($line);
                    if ($line === '') continue;
                    $pos = strpos($line, '=');
                    if ($pos !== false) {
                        $name  = trim(substr($line, 0, $pos));
                        $value = trim(substr($line, $pos + 1));
                        if ($name !== '') {
                            $specifics[$name] = $value;
                        }
                    }
                }
            }
        }

        // eBay refuses a multi-SKU listing whose ItemSpecifics repeat a
        // variation axis (21916626, "Variations Specifics and Item Specifics
        // entered for a Multi-SKU item should be different"). The axis is a
        // WooCommerce product attribute, so it would land in both lists by
        // construction. The axes belong to the variations, and only there.
        if (($template['use_variations'] ?? 'N') === 'Y' && !empty($product['variations'])) {
            $axes = [];
            foreach ($product['variations'] as $variation) {
                // The names build_variations_xml() sends (labels), and the
                // attribute keys, which a template specific may still use.
                foreach (array_keys(self::variation_axes($variation)) as $axis_name) {
                    $axes[strtolower($axis_name)] = true;
                }
                foreach (array_keys((array)($variation['attributes'] ?? [])) as $attribute_key) {
                    $axes[strtolower(str_replace(['attribute_', 'pa_'], '', (string)$attribute_key))] = true;
                }
            }
            foreach (array_keys($specifics) as $specific_name) {
                if (isset($axes[strtolower((string)$specific_name)])) {
                    unset($specifics[$specific_name]);
                }
            }
        }

        if (empty($specifics)) return '';

        // Replace tokens in values (same tokens as render_description)
        $token_map = [
            '{title}'        => $product['product'] ?? '',
            '{name}'         => $product['product'] ?? '',
            '{sku}'          => $product['product_code'] ?? '',
            '{price}'        => number_format((float)($product['price'] ?? 0), 2),
            '{weight}'       => $product['weight'] ?? '',
            '{$product.product}'    => $product['product'] ?? '',
            '{$product.product_code}' => $product['product_code'] ?? '',
            '{$product.name}'       => $product['product'] ?? '',
            '{$product.sku}'        => $product['product_code'] ?? '',
        ];

        $xml = "<ItemSpecifics>\n";
        foreach ($specifics as $name => $value) {
            $rendered  = strtr((string)$value, $token_map);
            $name_esc  = htmlspecialchars($name, ENT_XML1);
            $value_esc = htmlspecialchars($rendered, ENT_XML1);
            $xml .= "    <NameValueList>\n";
            $xml .= "        <Name>{$name_esc}</Name>\n";
            $xml .= "        <Value>{$value_esc}</Value>\n";
            $xml .= "    </NameValueList>\n";
        }
        $xml .= "</ItemSpecifics>";
        return $xml;
    }

    /**
     * Build Best Offer XML.
     */
    private static function build_best_offer_xml(array $template, string $price_str): string
    {
        if (($template['enable_best_offer'] ?? 'N') !== 'Y') return '';

        $xml = "<BestOfferDetails>\n<BestOfferEnabled>true</BestOfferEnabled>\n</BestOfferDetails>\n";
        $xml .= "<ListingDetails>\n";

        // A threshold is a POSITIVE price: the decimal column holds "0.00"
        // for a cleared field, which empty() calls set, and an auto-accept
        // price of 0.00 would accept any offer.
        if ((float)($template['best_offer_auto_accept'] ?? 0) > 0) {
            $accept = number_format((float)$template['best_offer_auto_accept'], 2, '.', '');
            $xml .= "<BestOfferAutoAcceptPrice>{$accept}</BestOfferAutoAcceptPrice>\n";
        }
        if ((float)($template['best_offer_auto_decline'] ?? 0) > 0) {
            $decline = number_format((float)$template['best_offer_auto_decline'], 2, '.', '');
            $xml .= "<MinimumBestOfferPrice>{$decline}</MinimumBestOfferPrice>\n";
        }

        $xml .= "</ListingDetails>";
        return $xml;
    }

    /**
     * The axes of one variation, name => value as eBay receives them: the
     * labels built by build_product_data(), or, for a row built before them,
     * the attribute key without its prefix and the stored value.
     *
     * @return array<string,string>
     */
    private static function variation_axes(array $variation): array
    {
        if (isset($variation['axis']) && is_array($variation['axis'])) {
            return array_map('strval', $variation['axis']);
        }
        $axes = [];
        foreach ((array)($variation['attributes'] ?? []) as $key => $value) {
            $axes[ucfirst(str_replace(['attribute_', 'pa_'], '', (string)$key))] = (string)$value;
        }
        return $axes;
    }

    /**
     * The axes of a variation as a buyer reads them: attribute label =>
     * value label (the term name of a global attribute, the text itself for
     * a custom one). An "Any" axis keeps its empty value.
     *
     * @return array<string,string>
     */
    private static function variation_axis_labels(\WC_Product $parent, \WC_Product $variation): array
    {
        $labels_by_key = [];
        foreach ($parent->get_attributes() as $attribute) {
            if ($attribute instanceof \WC_Product_Attribute) {
                $labels_by_key[sanitize_title($attribute->get_name())] = $attribute->is_taxonomy()
                    ? wc_attribute_label($attribute->get_name())
                    : $attribute->get_name();
            }
        }
        $axes = [];
        foreach ($variation->get_attributes() as $key => $value) {
            $key   = (string)$key;
            $value = (string)$value;
            $name  = $labels_by_key[$key] ?? $labels_by_key[sanitize_title($key)] ?? wc_attribute_label($key);
            if ($value !== '' && taxonomy_exists($key)) {
                $term = get_term_by('slug', $value, $key);
                if ($term) {
                    $value = (string)$term->name;
                }
            }
            $axes[(string)$name] = $value;
        }
        return $axes;
    }

    /**
     * Build variations XML for variable products.
     *
     * Names and values are the attribute labels and term names the shop
     * shows, the same words as the item specifics. Variation pictures go in
     * Variations/Pictures, one set per value of the first axis that carries
     * images, the only place eBay reads them.
     */
    private static function build_variations_xml(array $product, array $template, array $images_map, string $currency): string
    {
        if (empty($product['variations'])) return '';

        $xml = "<Variations>\n";

        // Every axis name, and its values, in the order they come.
        $axis_values = [];
        foreach ($product['variations'] as $var) {
            foreach (self::variation_axes($var) as $name => $value) {
                if (!isset($axis_values[$name])) {
                    $axis_values[$name] = [];
                }
                if ($value !== '') {
                    $axis_values[$name][$value] = true;
                }
            }
        }

        // VariationSpecificsSet
        $xml .= "<VariationSpecificsSet>\n";
        foreach ($axis_values as $name => $values) {
            $xml .= "    <NameValueList>\n";
            $xml .= "        <Name>" . htmlspecialchars((string)$name, ENT_XML1) . "</Name>\n";
            foreach (array_keys($values) as $v) {
                $xml .= "        <Value>" . htmlspecialchars((string)$v, ENT_XML1) . "</Value>\n";
            }
            $xml .= "    </NameValueList>\n";
        }
        $xml .= "</VariationSpecificsSet>\n";

        // Individual variations
        $pictures_by_axis = [];
        foreach ($product['variations'] as $var) {
            $var_price = LFLISTER_Pricing::calculate((float)$var['price'], $template);
            $var_price_str = number_format($var_price, 2, '.', '');
            $var_qty = self::variation_listing_qty($var, $template);
            $axes = self::variation_axes($var);

            $xml .= "<Variation>\n";
            $xml .= "    <StartPrice currencyID=\"{$currency}\">{$var_price_str}</StartPrice>\n";
            $xml .= "    <Quantity>{$var_qty}</Quantity>\n";

            if (!empty($var['sku'])) {
                $xml .= "    <SKU>" . htmlspecialchars($var['sku'], ENT_XML1) . "</SKU>\n";
            }

            $xml .= "    <VariationSpecifics>\n";
            foreach ($axes as $name => $value) {
                if ($value === '') continue;
                $xml .= "        <NameValueList>\n";
                $xml .= "            <Name>" . htmlspecialchars((string)$name, ENT_XML1) . "</Name>\n";
                $xml .= "            <Value>" . htmlspecialchars((string)$value, ENT_XML1) . "</Value>\n";
                $xml .= "        </NameValueList>\n";
            }
            $xml .= "    </VariationSpecifics>\n";
            $xml .= "</Variation>\n";

            // Its picture, filed under each of its axis values.
            if (!empty($var['image'])) {
                $img_url = $images_map[md5($var['image'])] ?? $var['image'];
                foreach ($axes as $name => $value) {
                    if ($value !== '' && !isset($pictures_by_axis[$name][$value])) {
                        $pictures_by_axis[$name][$value] = (string)$img_url;
                    }
                }
            }
        }

        // eBay takes pictures for ONE axis: the first one that has some.
        foreach (array_keys($axis_values) as $name) {
            if (empty($pictures_by_axis[$name])) {
                continue;
            }
            $xml .= "<Pictures>\n";
            $xml .= "    <VariationSpecificName>" . htmlspecialchars((string)$name, ENT_XML1) . "</VariationSpecificName>\n";
            foreach ($pictures_by_axis[$name] as $value => $url) {
                $xml .= "    <VariationSpecificPictureSet>\n";
                $xml .= "        <VariationSpecificValue>" . htmlspecialchars((string)$value, ENT_XML1) . "</VariationSpecificValue>\n";
                $xml .= "        <PictureURL>" . htmlspecialchars($url, ENT_XML1) . "</PictureURL>\n";
                $xml .= "    </VariationSpecificPictureSet>\n";
            }
            $xml .= "</Pictures>\n";
            break;
        }

        $xml .= "</Variations>";
        return $xml;
    }

    /**
     * Render description template with placeholders.
     */
    private static function render_description(string $tpl, array $product): string
    {
        return strtr($tpl, [
            // Long-form tokens
            '{$product.product}'          => $product['product'] ?? '',
            '{$product.full_description}' => $product['full_description'] ?? '',
            '{$product.short_description}'=> $product['short_description'] ?? '',
            '{$product.price}'            => number_format((float)($product['price'] ?? 0), 2),
            '{$product.product_code}'     => $product['product_code'] ?? '',
            '{$product.weight}'           => $product['weight'] ?? '',
            '{$product.name}'             => $product['product'] ?? '',
            '{$product.sku}'              => $product['product_code'] ?? '',
            // Short-form tokens (WP plugin convention)
            '{title}'                     => $product['product'] ?? '',
            '{name}'                      => $product['product'] ?? '',
            '{description}'               => $product['full_description'] ?? '',
            '{short_description}'         => $product['short_description'] ?? '',
            '{price}'                     => number_format((float)($product['price'] ?? 0), 2),
            '{sku}'                       => $product['product_code'] ?? '',
            '{weight}'                    => $product['weight'] ?? '',
        ]);
    }

    /**
     * eBay gets its own environment wrong in its own URLs.
     *
     * `GetMyeBaySelling / ActiveList` serves a `https://www.ebay.com/itm/...`
     * URL for a SANDBOX listing, where `GetItem` on the same listing returns
     * `https://www.sandbox.ebay.com/...`. The seller list therefore hands a
     * production host for a test listing, and the link 404s.
     *
     * The host is never guessed: a URL whose host contradicts the mode of
     * the account is REFUSED. A rejected URL
     * leaves the column empty: the next GetItem, which tells the truth, will
     * fill it.
     *
     * @param string $url  ViewItemURL as returned by eBay
     * @param string $mode 'S' sandbox, 'P' production, '' unknown (no verdict)
     */
    public static function view_url_matches_mode(string $url, string $mode): bool
    {
        if ($mode !== 'S' && $mode !== 'P') {
            return true;
        }
        $is_sandbox_url = (stripos($url, 'sandbox.ebay.') !== false);
        return $mode === 'S' ? $is_sandbox_url : !$is_sandbox_url;
    }

    /**
     * Get eBay item URL.
     *
     * 1. The URL eBay gave wins over the one we deduce. `ViewItemURL` carries
     *    the exact host AND the title slug, where the deduction only knows the
     *    host. It is served from `lflister_listings.ebay_url` when the column is
     *    filled, behind a static cache - one query per page, not an N+1 over a
     *    grid of 200 rows.
     * 2. The mode is read on the ACCOUNT that owns the listing. The GLOBAL
     *    setting would give a production listing a sandbox host as soon as
     *    that setting is 'S', so it is only a last resort.
     */
    public static function item_url(string $item_id, int $site_id = 0, int $account_id = 0): string
    {
        static $stored = null;
        global $wpdb;

        $item_id = trim($item_id);
        if ($item_id === '') {
            return '';
        }

        if ($stored === null) {
            $stored = [];
            // Most callers (messages, transactions, stock log) only know the
            // ItemID: the listing row knows its URL, its site and, through
            // its template, its account and so its environment. Without
            // them an eBay.de listing linked to ebay.com and a sandbox one
            // to a 404 on the production host.
            $rows = $wpdb->get_results(
                "SELECT l.ebay_item_id, l.ebay_url, COALESCE(l.site_id, t.site_id, 0) AS site_id, COALESCE(t.account_id, 0) AS account_id FROM {$wpdb->prefix}lflister_listings l LEFT JOIN {$wpdb->prefix}lflister_templates t ON t.template_id = l.template_id WHERE l.ebay_item_id <> ''",
                ARRAY_A
            );
            foreach ((array)$rows as $row) {
                $known = $stored[(string)$row['ebay_item_id']] ?? null;
                if ($known !== null && $known['url'] !== '') continue;
                $stored[(string)$row['ebay_item_id']] = [
                    'url'        => (string)$row['ebay_url'],
                    'site_id'    => (int)$row['site_id'],
                    'account_id' => (int)$row['account_id'],
                ];
            }
        }
        $known = $stored[$item_id] ?? null;
        if ($known !== null) {
            if ($known['url'] !== '') {
                return $known['url'];
            }
            if ($site_id === 0) {
                $site_id = $known['site_id'];
            }
            if ($account_id === 0) {
                $account_id = $known['account_id'];
            }
        }
        // 0 means "the single connected account", whose mode beats the
        // global setting as well.
        if ($account_id === 0 && class_exists('LFLISTER_OAuth') && method_exists('LFLISTER_OAuth', 'listing_account_id')) {
            $account_id = max(0, (int)LFLISTER_OAuth::listing_account_id(0));
        }

        $mode = '';
        if ($account_id > 0 && class_exists('LFLISTER_OAuth')) {
            foreach ((LFLISTER_OAuth::get_accounts() ?: []) as $a) {
                if ((int)($a['account_id'] ?? 0) === $account_id) {
                    $mode = (string)($a['listing_mode'] ?? '');
                    break;
                }
            }
        }
        if ($mode === '') {
            $mode = (string)LFLISTER_Settings::get('listing_mode', 'P');
        }
        $is_sandbox = ($mode === 'S');

        if ($is_sandbox) {
            return "https://www.sandbox.ebay.com/itm/{$item_id}";
        }

        $domains = [
            0 => 'www.ebay.com', 2 => 'www.ebay.ca', 3 => 'www.ebay.co.uk',
            15 => 'www.ebay.com.au', 71 => 'www.ebay.fr', 77 => 'www.ebay.de',
            101 => 'www.ebay.it', 186 => 'www.ebay.es', 146 => 'www.ebay.nl',
        ];
        $domain = $domains[$site_id] ?? 'www.ebay.com';
        return "https://{$domain}/itm/{$item_id}";
    }
}
