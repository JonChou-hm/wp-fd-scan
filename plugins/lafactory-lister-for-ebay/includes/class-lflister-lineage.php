<?php
/**
 * Listing lineage: the UUID an AddItem carries, and the listing a product
 * already has live on eBay before anything new is listed or relisted.
 *
 * eBay accepts every identical AddItem without a UUID, and it relists an item
 * even while an earlier relist of it is live: both are paid duplicates. A UUID
 * it has seen is refused forever (error 488) with the ItemID that holds it, so
 * the UUID is stable for one publication and salted with the ItemID of the
 * ended holder for the next one. A relist gives a new ItemID, so a listing is
 * followed along ListingDetails.RelistedItemID before anything is decided.
 */

defined('ABSPATH') || exit;

class LFLISTER_Lineage
{
    /** UUID generations one publication may walk through. */
    const MAX_GENERATIONS = 8;

    /** Rows of other templates whose listing eBay is asked about before a new listing. */
    const MAX_SIBLINGS = 8;

    /** A GTC listing renews AT its end date: "Active" stays live this long past it. */
    const RENEWAL_MARGIN = 86400;

    /**
     * Whether eBay's status and end date describe a live listing. GetItem can
     * answer "Active" for a listing that ended months ago (sandbox item
     * 110589700067): past its end date by more than a day, it is ended.
     */
    public static function is_live(string $status, int $end, ?int $now = null): bool
    {
        $now = $now ?? time();
        return $status === 'Active' && !($end > 0 && $end < $now - self::RENEWAL_MARGIN);
    }

    /**
     * Whether this item is live, its own refusals included. eBay can keep
     * calling an item "Active" inside the renewal margin while it refuses to
     * revise it (291, 21916750) or to end it (1047): sandbox item 110590833458,
     * 2026-10-01. Such an item is ended, whatever GetItem says.
     */
    public static function item_is_live(string $item_id, string $status, int $end, ?int $now = null): bool
    {
        return !self::ended_by_ebay($item_id) && self::is_live($status, $end, $now);
    }

    /** Option holding the ItemIDs eBay refused as ended: ItemID => time noted. */
    const ENDED_BY_EBAY_OPTION = 'lflister_ebay_refused_as_ended';

    /** Longer than a GTC cycle: a refused item can stay in the ActiveList 29 days. */
    const ENDED_BY_EBAY_TTL = 40 * 86400;

    /** Whether eBay refused a revise or an end of this item because it is ended. */
    public static function ended_by_ebay(string $item_id): bool
    {
        if ($item_id === '') {
            return false;
        }
        $known = get_option(self::ENDED_BY_EBAY_OPTION, []);
        return is_array($known) && isset($known[$item_id]) && (int) $known[$item_id] > time() - self::ENDED_BY_EBAY_TTL;
    }

    /**
     * eBay refused a call on these items because it holds them as ended
     * (ApiClient::endedRefusals()). They are recorded, and every Active row
     * tracking one of them turns Ended with eBay's reason: left Active, the
     * row is revised and refused forever, and a new publication would adopt
     * the item again.
     *
     * @param string[] $item_ids
     */
    public static function note_ended_by_ebay(array $item_ids, string $call, string $reason): void
    {
        $item_ids = array_values(array_filter(array_map('strval', $item_ids), static function (string $id): bool {
            return (bool) preg_match('/^[0-9]{1,20}$/D', $id);
        }));
        if (!$item_ids) {
            return;
        }
        $now = time();
        $known = get_option(self::ENDED_BY_EBAY_OPTION, []);
        $known = is_array($known) ? $known : [];
        foreach ($known as $id => $at) {
            if ((int) $at <= $now - self::ENDED_BY_EBAY_TTL) {
                unset($known[$id]);
            }
        }
        foreach ($item_ids as $id) {
            $known[$id] = $now;
        }
        if (count($known) > 1000) {
            asort($known);
            $known = array_slice($known, -1000, null, true);
        }
        update_option(self::ENDED_BY_EBAY_OPTION, $known, false);

        global $wpdb;
        $error = mb_substr(sprintf('eBay holds this listing as ended (%s refused: %s).', $call, $reason), 0, 500);
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, product_id, template_id, ebay_item_id FROM {$wpdb->prefix}lflister_listings WHERE status = 'Active' AND ebay_item_id IN (" . implode(',', array_fill(0, count($item_ids), '%s')) . ")",
            ...$item_ids
        ), ARRAY_A);
        $changed = $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}lflister_listings SET status = 'Ended', listing_end = %d, last_sync = %d, last_error = %s WHERE status = 'Active' AND ebay_item_id IN (" . implode(',', array_fill(0, count($item_ids), '%s')) . ")",
            $now, $now, $error, ...$item_ids
        ));
        if ($changed && class_exists('LFLISTER_Sync')) {
            foreach (is_array($rows) ? $rows : [] as $r) {
                LFLISTER_Sync::log_event('listing_ended_by_ebay', LFLISTER_Sync::STATUS_WARNING, sprintf(
                    'listing #%d (product #%d, template #%d): eBay refused %s on item %s as ended, the listing is marked Ended',
                    (int) $r['id'], (int) $r['product_id'], (int) $r['template_id'], $call, (string) $r['ebay_item_id']));
            }
        }
    }

    /** The option holding the ItemID of the last ended holder of a (product, template, site). */
    public static function option_name(int $product_id, int $template_id, int $site_id): string
    {
        return "lflister_additem_uuid_{$product_id}_{$template_id}_{$site_id}";
    }

    /**
     * The UUID an AddItem carries, keyed on the catalogue: a staging copy of
     * the shop and the shop after a change of domain keep the lineage. Two
     * shops on one eBay account number their products each on their own: a
     * live holder carrying another SKU is another product
     * (holder_is_other_product). The "wc|" prefix keeps these UUIDs apart
     * from those of our CS-Cart add-on on a seller both use.
     */
    public static function uuid(int $product_id, int $template_id, int $site_id): string
    {
        $key  = "wc|{$product_id}-{$template_id}-{$site_id}";
        $salt = (string) get_option(self::option_name($product_id, $template_id, $site_id), '');
        return md5($salt === '' ? $key : $key . '-' . $salt);
    }

    /** Salt the next UUID with the ended listing that holds the current one. */
    public static function record_ended_holder(int $product_id, int $template_id, int $site_id, string $holder): void
    {
        update_option(self::option_name($product_id, $template_id, $site_id), $holder, false);
    }

    /**
     * The ItemID eBay names when it refuses a UUID it has seen, or ''.
     * A holder listed by another application is not ours to take.
     */
    public static function duplicate_uuid_holder($container): string
    {
        if (!($container instanceof \SimpleXMLElement) || empty($container->Errors)) {
            return '';
        }
        foreach ($container->Errors as $e) {
            $message = (string) ($e->LongMessage ?? $e->ShortMessage ?? '');
            if ((string) ($e->ErrorCode ?? '') !== '488' && stripos($message, 'UUID has already been used') === false) {
                continue;
            }
            if (preg_match('/isFromSameApplication\s*=\s*(0|false)\b/i', $message)) {
                return '';
            }
            if (preg_match('/item\s*ID\s*=\s*([0-9]{6,20})/i', $message, $m)) {
                return $m[1];
            }
            foreach ($e->ErrorParameters ?? [] as $param) {
                if (preg_match('/^[0-9]{6,20}$/D', trim((string) $param->Value))) {
                    return trim((string) $param->Value);
                }
            }
        }
        return '';
    }

    /**
     * Follow a listing to the one of its relist chain that is live today.
     *
     * @return array{verdict:string,item_id:string,start:string,end:string,view_url:string,sku:string,error:string}
     *   'active' (item_id is live), 'ended' (the whole chain ended), 'gone'
     *   (eBay does not know a listing of the chain) or 'unknown' (unreadable);
     *   sku is the SKU of the listing last read.
     */
    public static function follow_to_live_listing(string $item_id, \LFLister\Api\ApiClient $client, int $site_id): array
    {
        $out = ['verdict' => 'unknown', 'item_id' => $item_id, 'start' => '', 'end' => '', 'view_url' => '', 'sku' => '', 'error' => ''];
        $seen = [];
        while (preg_match('/^[0-9]{1,20}$/D', $item_id) && !isset($seen[$item_id]) && count($seen) < 10) {
            $seen[$item_id] = true;
            $xml = '<?xml version="1.0" encoding="utf-8"?><GetItemRequest xmlns="urn:ebay:apis:eBLBaseComponents">'
                . $client->credentialsXml() . '<ItemID>' . $item_id . '</ItemID>'
                . '<OutputSelector>ItemID,SKU,SellingStatus,ListingDetails</OutputSelector></GetItemRequest>';
            try {
                [$ok, $res, $err] = $client->rawRequest('GetItem', $xml, $site_id);
            } catch (\Throwable $e) {
                return ['verdict' => 'unknown', 'item_id' => $item_id, 'error' => $e->getMessage()] + $out;
            }
            if (!$ok || empty($res->Item)) {
                $gone = self::error_code($res) === '17' || preg_match('/has been deleted|Invalid item ID/i', (string) $err);
                return ['verdict' => $gone ? 'gone' : 'unknown', 'item_id' => $item_id,
                    'error' => (string) $err !== '' ? (string) $err : 'GetItem returned no item'] + $out;
            }
            $status = (string) ($res->Item->SellingStatus->ListingStatus ?? '');
            $out = [
                'verdict'  => 'unknown',
                'item_id'  => $item_id,
                'start'    => (string) ($res->Item->ListingDetails->StartTime ?? ''),
                'end'      => (string) ($res->Item->ListingDetails->EndTime ?? ''),
                'view_url' => (string) ($res->Item->ListingDetails->ViewItemURL ?? ''),
                'sku'      => (string) ($res->Item->SKU ?? ''),
                'error'    => '',
            ];
            $end = LFLISTER_Export::parse_ebay_time($out['end']);
            if (self::item_is_live($item_id, $status, $end)) {
                $out['verdict'] = 'active';
                return $out;
            }
            $next = (string) ($res->Item->ListingDetails->RelistedItemID ?? '');
            if ($next !== '' && $next !== $item_id) {
                $item_id = $next;
                continue;
            }
            if ($status === 'Completed' || $status === 'Ended' || $status === 'Active') {
                $out['verdict'] = 'ended';
            } else {
                $out['error'] = "listing status '{$status}'";
            }
            return $out;
        }
        $out['error'] = 'relist chain too long or looping';
        return $out;
    }

    /**
     * A live listing of this SKU on this site, asked to eBay (GetSellerList).
     * A listing $held() answers a row for (another row of the shop tracks it)
     * is passed over: a live listing nobody tracks is preferred to it.
     *
     * @return array same shape as follow_to_live_listing() plus held_row,
     *   verdict 'active', 'held' (only listings other rows track are live:
     *   item_id and held_row name the first), 'none' or 'unknown'.
     */
    public static function live_listing_by_sku(string $sku, \LFLister\Api\ApiClient $client, int $site_id, ?callable $held = null): array
    {
        $out = ['verdict' => 'unknown', 'item_id' => '', 'start' => '', 'end' => '', 'view_url' => '', 'sku' => $sku, 'error' => '', 'held_row' => []];
        $first_held = [];
        // Every live listing ends inside this window (a GTC one renews every
        // 30 days); eBay refuses a span of 120 days or more.
        $from = gmdate('Y-m-d\TH:i:s\Z', time() - 86400);
        $to   = gmdate('Y-m-d\TH:i:s\Z', time() + 118 * 86400);
        for ($page = 1; $page <= 5; $page++) {
            $xml = '<?xml version="1.0" encoding="utf-8"?><GetSellerListRequest xmlns="urn:ebay:apis:eBLBaseComponents">'
                . $client->credentialsXml()
                . '<GranularityLevel>Coarse</GranularityLevel>'
                . '<EndTimeFrom>' . $from . '</EndTimeFrom><EndTimeTo>' . $to . '</EndTimeTo>'
                . '<SKUArray><SKU>' . htmlspecialchars($sku, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</SKU></SKUArray>'
                . '<Pagination><EntriesPerPage>100</EntriesPerPage><PageNumber>' . $page . '</PageNumber></Pagination>'
                . '</GetSellerListRequest>';
            try {
                [$ok, $res, $err] = $client->rawRequest('GetSellerList', $xml, $site_id);
            } catch (\Throwable $e) {
                $out['error'] = $e->getMessage();
                return $out;
            }
            if (!$ok || !$res) {
                $out['error'] = (string) $err !== '' ? (string) $err : 'GetSellerList failed';
                return $out;
            }
            foreach ($res->ItemArray->Item ?? [] as $item) {
                $end = LFLISTER_Export::parse_ebay_time((string) ($item->ListingDetails->EndTime ?? ''));
                $site = LFLISTER_DB::site_id_from_name((string) ($item->Site ?? ''));
                if (!self::item_is_live((string) $item->ItemID, (string) ($item->SellingStatus->ListingStatus ?? ''), $end)
                    || (string) ($item->SKU ?? '') !== $sku
                    || ($site !== null && $site !== $site_id)) {
                    continue;
                }
                $found = ['verdict' => 'active', 'item_id' => (string) $item->ItemID,
                    'start' => (string) ($item->ListingDetails->StartTime ?? ''),
                    'end' => (string) ($item->ListingDetails->EndTime ?? ''),
                    'view_url' => (string) ($item->ListingDetails->ViewItemURL ?? ''),
                    'sku' => $sku, 'error' => '', 'held_row' => []];
                $row = $held !== null ? $held($found['item_id']) : [];
                if (!$row) {
                    return $found;
                }
                if (!$first_held) {
                    $first_held = ['verdict' => 'held', 'held_row' => $row] + $found;
                }
            }
            if ($page >= (int) ($res->PaginationResult->TotalNumberOfPages ?? 1)) {
                if ($first_held) {
                    return $first_held;
                }
                $out['verdict'] = 'none';
                return $out;
            }
        }
        $out['error'] = 'more than 500 listings of this SKU to search';
        return $out;
    }

    /**
     * Last word before a NEW listing goes out, once the chain says none of it
     * is live: eBay is asked by SKU whether the product is live on this site
     * after all (a relist nobody recorded, a listing made by hand, a chain
     * whose start eBay purged). No SKU: an ended chain is trusted, a gone one
     * is not.
     *
     * A live listing another row of the shop tracks is never this row's: see
     * held_elsewhere().
     *
     * @return array verdict 'active' (take item_id), 'ended' (list anew),
     *   'held' (item_id is live and held_row tracks it: list nothing) or
     *   'unknown' (list nothing)
     */
    public static function before_new_listing(array $follow, array $product, int $template_id, \LFLister\Api\ApiClient $client, int $site_id): array
    {
        $product_id = (int) ($product['product_id'] ?? 0);
        if ($follow['verdict'] === 'active') {
            $row = self::other_row($follow['item_id'], $product_id, $template_id);
            return $row ? ['verdict' => 'held', 'held_row' => $row] + $follow : $follow;
        }
        if ($follow['verdict'] !== 'ended' && $follow['verdict'] !== 'gone') {
            return $follow;
        }
        $sku = mb_substr((string) ($product['product_code'] ?? ''), 0, 50);
        if ($sku === '') {
            return $follow['verdict'] === 'ended' ? $follow : ['verdict' => 'unknown',
                'error' => "item {$follow['item_id']} is unknown to eBay and the product has no SKU to search by"] + $follow;
        }
        $live = self::live_listing_by_sku($sku, $client, $site_id, static function (string $item_id) use ($product_id, $template_id): array {
            return self::other_row($item_id, $product_id, $template_id);
        });
        if ($live['verdict'] === 'active' || $live['verdict'] === 'held') {
            return $live;
        }
        if ($live['verdict'] === 'none') {
            return ['verdict' => 'ended'] + $follow;
        }
        return ['verdict' => 'unknown', 'error' => 'search by SKU: ' . $live['error']] + $follow;
    }

    /**
     * Before any RelistItem. eBay relists an item that was already relisted,
     * even while that relist is live: a paid duplicate.
     *
     * @return string 'relist' (nothing of the chain is live), 'adopted' ($product
     *   now carries the live relist), 'live' (the item itself is live), 'gone'
     *   or 'unknown'; $product['_lflister_lineage_error'] says why for the last two.
     */
    public static function relist_guard(array &$product, \LFLister\Api\ApiClient $client, int $site_id): string
    {
        $own = (string) ($product['ebay_item_id'] ?? '');
        $follow = self::follow_to_live_listing($own, $client, $site_id);
        if ($follow['verdict'] === 'active') {
            if ($follow['item_id'] === $own) {
                return 'live';
            }
            self::take($product, $follow);
            return 'adopted';
        }
        if ($follow['verdict'] === 'ended') {
            return 'relist';
        }
        $product['_lflister_lineage_error'] = $follow['verdict'] === 'gone'
            ? "Not relisted: eBay does not know item {$follow['item_id']}."
            : "Not relisted: the state of item {$follow['item_id']} on eBay could not be read ({$follow['error']}).";
        return $follow['verdict'];
    }

    /**
     * eBay refused to relist the listing of a row (error 196 is also its answer
     * past the 90-day relist window): the decision comes from eBay's state.
     * Live (itself, a relist, or found by SKU): taken over, unless another row
     * of the shop tracks it. All ended: listed anew through AddItem and its
     * UUID lineage. Unreadable: nothing is listed.
     *
     * @return string 'adopted' ($product ready to save), 'republish' or 'failed'
     */
    public static function after_refused_relist(array &$product, int $template_id, \LFLister\Api\ApiClient $client, int $site_id): string
    {
        $follow = self::follow_to_live_listing((string) ($product['ebay_item_id'] ?? ''), $client, $site_id);
        $follow = self::before_new_listing($follow, $product, $template_id, $client, $site_id);
        if ($follow['verdict'] === 'active') {
            self::take($product, $follow);
            return 'adopted';
        }
        if ($follow['verdict'] === 'ended') {
            return 'republish';
        }
        if ($follow['verdict'] === 'held') {
            $product['_lflister_lineage_error'] = self::held_elsewhere($follow);
            return 'failed';
        }
        $product['_lflister_lineage_error'] = "state of item {$follow['item_id']} unreadable: {$follow['error']}";
        return 'failed';
    }

    /**
     * A live listing another row of the shop tracks, met before listing anew.
     * The shop keeps one live listing of a product per account and site
     * (LFLISTER_Sync::cleanup_duplicate_listings ends the others): listing again is
     * a paid duplicate, and taking it puts two rows on one ItemID. That row is
     * set right, since eBay says its listing is live, and the reason is posted.
     *
     * @param array $follow verdict 'held' of before_new_listing()
     * @return string the reason
     */
    public static function held_elsewhere(array $follow): string
    {
        global $wpdb;
        $row = $follow['held_row'];
        $wpdb->update(LFLISTER_DB::table('listings'), ['status' => 'Active', 'last_sync' => time()], ['id' => (int) $row['id']]);
        $msg = sprintf(
            'Not listed: item %s is already live on eBay and tracked by listing #%d (product #%d, template #%d), not listed twice.',
            $follow['item_id'], (int) $row['id'], (int) $row['product_id'], (int) $row['template_id']
        );
        LFLISTER_Sync::log_event('publish_held_elsewhere', LFLISTER_Sync::STATUS_WARNING, $msg);
        return $msg;
    }

    /**
     * Last check before a NEW listing of a product goes out (AddItem, or the
     * RelistItem of an ended row): an Active row of another template of the
     * shop for this product, on the same eBay account and site, which is the
     * grouping of LFLISTER_Sync::cleanup_duplicate_listings(). A first publication
     * under a second template carries a UUID eBay has never seen, so no error
     * 488 says the product is live. eBay confirms the row's listing (or a
     * relist of it) is live before anything is refused: a stale Active row
     * blocks nothing.
     *
     * @return array verdict 'none' (list), 'held' (item_id is live and
     *   held_row tracks it) or 'unknown' (a row's listing could not be read,
     *   error says which); refuse_for_sibling() turns the last two into the
     *   reason
     */
    public static function sibling_live_listing(int $product_id, int $template_id, int $account_id, int $site_id, \LFLister\Api\ApiClient $client): array
    {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT l.*, t.site_id AS template_site_id, t.account_id AS template_account_id FROM {$wpdb->prefix}lflister_listings l LEFT JOIN {$wpdb->prefix}lflister_templates t ON t.template_id = l.template_id WHERE l.product_id = %d AND l.template_id <> %d AND l.status = 'Active' AND l.ebay_item_id > 0 ORDER BY (l.template_id = 0) ASC, l.listing_start DESC, l.last_sync DESC, l.id DESC",
            $product_id, $template_id
        ), ARRAY_A);
        $ours = LFLISTER_OAuth::listing_account_id($account_id);
        $product_tpl = null;
        $unknown = [];
        $asked = 0;
        foreach (is_array($rows) ? $rows : [] as $r) {
            // Site and account as cleanup_duplicate_listings() resolves them:
            // the row's template, then the product's template, then the row.
            if ($r['template_site_id'] === null || $r['template_account_id'] === null) {
                $product_tpl = $product_tpl ?? self::product_template($product_id);
            }
            $site = $r['template_site_id'] ?? $product_tpl['site_id'] ?? $r['site_id'] ?? null;
            $acc  = $r['template_account_id'] ?? $product_tpl['account_id'] ?? null;
            if ($site === null || $acc === null || (int) $site !== $site_id || LFLISTER_OAuth::listing_account_id((int) $acc) !== $ours) {
                continue;
            }
            if (++$asked > self::MAX_SIBLINGS) {
                break;
            }
            $follow = self::follow_to_live_listing((string) $r['ebay_item_id'], $client, $site_id);
            $row = ['id' => (int) $r['id'], 'product_id' => (int) $r['product_id'], 'template_id' => (int) $r['template_id'], 'status' => (string) $r['status']];
            if ($follow['verdict'] === 'active') {
                return ['verdict' => 'held', 'held_row' => $row] + $follow;
            }
            if ($follow['verdict'] === 'unknown' && !$unknown) {
                $unknown = ['verdict' => 'unknown', 'held_row' => $row, 'error' => sprintf(
                    'Not listed: listing #%d (template #%d) tracks item %s of this product on this eBay account and site, and its state could not be read (%s): not listed, to avoid a duplicate.',
                    $row['id'], $row['template_id'], (string) $r['ebay_item_id'], $follow['error']
                )] + $follow;
            }
        }
        return $unknown ?: ['verdict' => 'none'];
    }

    /**
     * The reason a new listing is refused after sibling_live_listing(): a held
     * listing goes through held_elsewhere(), an unreadable one is logged.
     */
    public static function refuse_for_sibling(array $sibling): string
    {
        if ($sibling['verdict'] === 'held') {
            return self::held_elsewhere($sibling);
        }
        LFLISTER_Sync::log_event('publish_sibling_unreadable', LFLISTER_Sync::STATUS_WARNING, (string) $sibling['error']);
        return (string) $sibling['error'];
    }

    /** Site and account of the template the product is assigned to, or []. */
    private static function product_template(int $product_id): array
    {
        global $wpdb;
        $template_id = (int) get_post_meta($product_id, '_lflister_template_id', true);
        if ($template_id <= 0) {
            return [];
        }
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT site_id, account_id FROM {$wpdb->prefix}lflister_templates WHERE template_id = %d",
            $template_id
        ), ARRAY_A);
        return is_array($row) ? $row : [];
    }

    /**
     * Whether a live UUID holder is another product: its SKU is not this one's.
     * Two shops on one eBay account number their products each on their own,
     * so the same (product, template, site) gives the same UUID. Copies of one
     * shop carry the same SKUs and keep sharing the lineage. Case and
     * surrounding spaces are not a difference; a missing SKU on either side
     * proves nothing.
     */
    public static function holder_is_other_product(array $follow, array $product): bool
    {
        $ours = trim(mb_substr((string) ($product['product_code'] ?? ''), 0, 50));
        $theirs = trim((string) ($follow['sku'] ?? ''));
        return $follow['verdict'] === 'active' && $ours !== '' && $theirs !== '' && strcasecmp($ours, $theirs) !== 0;
    }

    /** Point $product at a live listing found on eBay. */
    private static function take(array &$product, array $follow): void
    {
        $product['ebay_item_id'] = $follow['item_id'];
        $product['_lflister_listing_start'] = $follow['start'];
        $product['_lflister_listing_end'] = $follow['end'];
        if ($follow['view_url'] !== '') {
            $product['_lflister_listing_url'] = $follow['view_url'];
        }
    }

    /**
     * The row of this shop, other than the (product, template) pair, that
     * tracks this item, or []. An Error row holds no live listing.
     */
    public static function other_row(string $item_id, int $product_id, int $template_id): array
    {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT id, product_id, template_id, status FROM {$wpdb->prefix}lflister_listings WHERE ebay_item_id = %s AND status IN ('Active', 'Ended') AND NOT (product_id = %d AND template_id = %d) LIMIT 1",
            $item_id, $product_id, $template_id
        ), ARRAY_A);
        return is_array($row) ? $row : [];
    }

    /** The first error code of an eBay answer, or ''. */
    private static function error_code($response): string
    {
        if (!($response instanceof \SimpleXMLElement) || !isset($response->Errors)) {
            return '';
        }
        foreach ($response->Errors as $e) {
            return (string) ($e->ErrorCode ?? '');
        }
        return '';
    }
}
