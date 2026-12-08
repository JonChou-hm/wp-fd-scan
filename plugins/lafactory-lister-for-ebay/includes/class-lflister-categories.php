<?php
/**
 * eBay category management: sync the tree, then search, browse and map it.
 */

defined('ABSPATH') || exit;

class LFLISTER_Categories
{
    /**
     * Get cached categories for a site.
     */
    public static function get(int $site_id, int $parent_id = 0): array
    {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}lflister_categories WHERE site_id = %d AND parent_id = %d ORDER BY name ASC",
            $site_id, $parent_id
        ), ARRAY_A) ?: [];
    }

    /**
     * Sync categories from the eBay API.
     *
     * A failure returns 0 and fills `$error`, so a caller can tell "eBay
     * refused" from "eBay has nothing to give" instead of reporting both as
     * a success.
     *
     * The reason comes out through `$error`, an optional reference parameter
     * that only a caller able to display it needs to read.
     *
     * @param string|null $error Filled with eBay's own sentence if the sync
     *                           failed; left null if it succeeded.
     */
    public static function sync(int $site_id, ?string &$error = null): int
    {
        $error = null;

        // The Taxonomy REST API first, GetCategories only as a fallback.
        // See the comment block of fetch_tree_rest() for the reason of this
        // order.
        $rest_error = null;
        $rows = self::fetch_tree_rest($site_id, $rest_error);

        if ($rows === null) {
            $trading_error = null;
            $rows = self::fetch_tree_trading($site_id, $trading_error);
            if ($rows === null) {
                // Both reasons, not only the last one: "the new call is not
                // authorised" and "the old one has been withdrawn" call for
                // different actions, and showing only one sends the reader down
                // a false trail.
                $error = sprintf(
                    /* translators: 1: error from the REST Taxonomy API, 2: error from the legacy Trading API */
                    __('Could not import the eBay category tree. Taxonomy API (current): %1$s | Trading GetCategories (legacy): %2$s', 'lafactory-lister-for-ebay'), esc_html($rest_error ?: __('no reason returned', 'lafactory-lister-for-ebay')),
                    esc_html($trading_error ?: __('no reason returned', 'lafactory-lister-for-ebay')));
                lflister_log('[LaFactory Lister WC] ' . $error);
                self::record_sync($site_id, 0, $error);
                return 0;
            }
        }

        // "eBay answered, and the tree is empty" is not a valid result.
        //
        // An eBay marketplace has tens of thousands of categories; it never has
        // zero. An empty tree is reported as a failure, not as a success with
        // zero categories, because everything that comes after (choosing a
        // template category, mapping) needs the tree.
        if (!$rows) {
            $error = sprintf(
                /* translators: %d: eBay site ID */
                __('eBay answered for site %d but the category tree came back empty. A marketplace never has zero categories, so nothing was imported and the previous cache was left untouched.', 'lafactory-lister-for-ebay'), (int)$site_id);
            lflister_log('[LaFactory Lister WC] ' . $error);
            self::record_sync($site_id, 0, $error);
            return 0;
        }

        global $wpdb;
        $table = LFLISTER_DB::table('categories');

        // All or nothing: the old tree is replaced in one transaction, by
        // multi-row batches whose every result is checked. A write that
        // fails half-way must not leave a truncated tree reported as synced,
        // nor count the rows attempted rather than written.
        $count = 0;
        $failure = '';
        $transaction = $wpdb->query('START TRANSACTION') !== false;
        if ($wpdb->delete($table, ['site_id' => $site_id], ['%d']) === false) {
            $failure = $wpdb->last_error ?: 'delete failed';
        }
        foreach ($failure === '' ? array_chunk($rows, 500) : [] as $batch) {
            $values = [];
            foreach ($batch as $row) {
                array_push($values, (int)$row['category_id'], (int)$row['parent_id'], $site_id, (string)$row['name'], (string)$row['leaf']);
            }
            $written = $wpdb->query($wpdb->prepare(
                "REPLACE INTO {$wpdb->prefix}lflister_categories (category_id, parent_id, site_id, name, leaf) VALUES " . implode(', ', array_fill(0, count($batch), '(%d, %d, %d, %s, %s)')),
                ...$values
            ));
            if ($written === false) {
                $failure = $wpdb->last_error ?: 'write failed';
                break;
            }
            $count += count($batch);
        }
        if ($failure !== '') {
            if ($transaction) {
                $wpdb->query('ROLLBACK');
            }
            $error = $transaction
                ? sprintf(
                    /* translators: 1: eBay site ID, 2: database error */
                    __('The eBay category tree of site %1$d could not be written to the local cache (%2$s). The previous cache was kept.', 'lafactory-lister-for-ebay'),
                    (int)$site_id,
                    esc_html($failure)
                )
                : sprintf(
                    /* translators: 1: eBay site ID, 2: database error */
                    __('The eBay category tree of site %1$d could not be written to the local cache (%2$s). The cache may be incomplete: run the category sync again.', 'lafactory-lister-for-ebay'),
                    (int)$site_id,
                    esc_html($failure)
                );
            lflister_log('[LaFactory Lister WC] ' . $error);
            self::record_sync($site_id, 0, $error);
            return 0;
        }
        if ($transaction) {
            $wpdb->query('COMMIT');
        }

        update_option('lflister_categories_synced_' . $site_id, time());
        self::record_sync($site_id, $count, null);
        return $count;
    }

    /**
     * The category tree, through the Taxonomy REST API.
     *
     * eBay can answer `GetCategories` (Trading, XML) with HTTP 410 Gone, which
     * is not a transient failure nor an account problem: it means the resource
     * has been withdrawn.
     *
     * The Taxonomy API is the current path for the same data, and the plugin
     * already talks to it for the aspects (fetch_aspects_rest). GetCategories
     * stays as a fallback: on a shop where it still answers, nothing
     * degrades.
     *
     * @param  string|null $error Reason if the read did not succeed.
     * @return array<int,array{category_id:int,parent_id:int,name:string,leaf:string}>|null
     *         null = the call failed; [] = eBay answered with an empty tree.
     */
    private static function fetch_tree_rest(int $site_id, ?string &$error = null): ?array
    {
        $error = null;

        try {
            $client = \LFLister\Api\ApiClient::fromSettings(
                $site_id, null, \LFLISTER_OAuth::resolve_account_id_for_catalog(0, 'getCategoryTree')
            );
        } catch (\Throwable $e) {
            $error = $e->getMessage();
            return null;
        }

        $token = $client->getToken();
        if ($token === '') {
            $error = __('no usable eBay token for this account', 'lafactory-lister-for-ebay');
            return null;
        }

        $base = $client->isSandbox() ? 'https://api.sandbox.ebay.com' : 'https://api.ebay.com';
        $tree_id = self::get_category_tree_id($site_id);
        $t0 = microtime(true);

        // The full tree of a marketplace: a large document, so a wide timeout.
        // This is a manual import triggered by a click, not a call in the path
        // of a public page.
        $resp = wp_remote_get($base . '/commerce/taxonomy/v1/category_tree/' . $tree_id, [
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Accept'        => 'application/json',
                // The response runs to tens of megabytes: compression is not a
                // luxury, it avoids a timeout on an average connection.
                'Accept-Encoding' => 'application/gzip',
            ],
            'timeout' => 120,
        ]);

        $ms = (int) round((microtime(true) - $t0) * 1000);

        if (is_wp_error($resp)) {
            $error = $resp->get_error_message();
            \LFLISTER_DB::log_api_call('getCategoryTree', 'error', $ms, $error, 'transport');
            return null;
        }

        $code = (int) wp_remote_retrieve_response_code($resp);
        $body = (string) wp_remote_retrieve_body($resp);

        if ($code !== 200) {
            // The body of an eBay REST error carries the real reason
            // ("Insufficient permissions to fulfill the request", a missing
            // scope...). It is returned as is, not as a bare "HTTP 401".
            $detail = trim(mb_substr($body, 0, 300));
            $error  = sprintf('HTTP %d from %s%s', $code, $base . '/commerce/taxonomy/v1/category_tree/' . $tree_id,
                              $detail !== '' ? ' : ' . $detail : ' (empty body)');
            \LFLISTER_DB::log_api_call('getCategoryTree', 'error', $ms, $error,
                                  'http=' . $code . ' bytes=' . strlen($body));
            return null;
        }

        $data = json_decode($body, true);
        if (!is_array($data)) {
            $error = sprintf('unreadable JSON from the Taxonomy API (%d bytes) : %s',
                             strlen($body), json_last_error_msg());
            \LFLISTER_DB::log_api_call('getCategoryTree', 'error', $ms, $error,
                                  'http=200 bytes=' . strlen($body));
            return null;
        }

        \LFLISTER_DB::log_api_call('getCategoryTree', 'ok', $ms, '',
                              'http=200 bytes=' . strlen($body) . ' tree=' . $tree_id);

        $rows = [];
        if (!empty($data['rootCategoryNode'])) {
            self::flatten_tree_node($data['rootCategoryNode'], 0, $rows, 0);
        }
        return $rows;
    }

    /**
     * Flattens the nested tree of the Taxonomy API into the rows of the table.
     *
     * The root (the "categoryId" of the root node) is not a publishable
     * category: it is stored with parent_id 0, as the Trading version does,
     * so that get_path() stops cleanly.
     *
     * @param array $node   eBay `categoryTreeNode` node.
     * @param int   $parent category_id of the parent (0 = root).
     * @param array $rows   Accumulator, passed by reference.
     * @param int   $depth  Current depth.
     */
    private static function flatten_tree_node(array $node, int $parent, array &$rows, int $depth): void
    {
        // Same bound as the `LevelLimit => 6` of the Trading version: beyond
        // that, the tree grows without the plugin knowing what to do with it.
        if ($depth > self::TREE_MAX_DEPTH) {
            return;
        }

        $cat = $node['category'] ?? [];
        $id  = (int) ($cat['categoryId'] ?? 0);

        if ($id > 0) {
            $rows[] = [
                'category_id' => $id,
                'parent_id'   => $parent === $id ? 0 : $parent,
                'name'        => (string) ($cat['categoryName'] ?? ''),
                // eBay only sets `leafCategoryTreeNode` on leaves; having no
                // children is the same fact, and it covers the responses where
                // the flag is missing.
                'leaf'        => (!empty($node['leafCategoryTreeNode']) || empty($node['childCategoryTreeNodes']))
                                 ? 'Y' : 'N',
            ];
        }

        foreach (($node['childCategoryTreeNodes'] ?? []) as $child) {
            if (is_array($child)) {
                self::flatten_tree_node($child, $id, $rows, $depth + 1);
            }
        }
    }

    /** Maximum depth kept, the same as the `LevelLimit => 6` of the Trading call. */
    const TREE_MAX_DEPTH = 6;

    /**
     * The Trading API path (GetCategories), kept as a fallback.
     *
     * @return array<int,array{category_id:int,parent_id:int,name:string,leaf:string}>|null
     */
    private static function fetch_tree_trading(int $site_id, ?string &$error = null): ?array
    {
        $error = null;

        try {
            $client = \LFLister\Api\ApiClient::fromSettings($site_id, null, \LFLISTER_OAuth::resolve_account_id_for_catalog(0, 'GetCategories'));
        } catch (\Throwable $e) {
            lflister_log('[LaFactory Lister WC] Cannot create API client: ' . $e->getMessage());
            $error = $e->getMessage();
            return null;
        }

        try {
            $result = $client->requestRaw('GetCategories', [
                'CategorySiteID'  => $site_id,
                'DetailLevel'     => 'ReturnAll',
                'LevelLimit'      => self::TREE_MAX_DEPTH,
                'ViewAllNodes'    => 'true',
            ]);
        } catch (\Throwable $e) {
            lflister_log('[LaFactory Lister WC] GetCategories failed: ' . $e->getMessage());
            $error = $e->getMessage();
            return null;
        }

        $rows = [];
        foreach (($result->CategoryArray->Category ?? []) as $cat) {
            $cat_id    = (int)$cat->CategoryID;
            $parent_id = (int)$cat->CategoryParentID;
            $rows[] = [
                'category_id' => $cat_id,
                // Skip the root node.
                'parent_id'   => $cat_id === $parent_id ? 0 : $parent_id,
                'name'        => (string)$cat->CategoryName,
                'leaf'        => ((string)($cat->LeafCategory ?? 'false')) === 'true' ? 'Y' : 'N',
            ];
        }
        return $rows;
    }

    /**
     * Verdict of the last category sync of a site.
     *
     * Counting the rows of the table does not tell "never attempted" from
     * "attempted and refused by eBay". A merchant looking at an empty mapping
     * page needs to know which of the two applies.
     */
    const SYNC_STATE_OPTION = 'lflister_categories_sync_state_';

    private static function record_sync(int $site_id, int $count, ?string $error): void
    {
        update_option(self::SYNC_STATE_OPTION . $site_id, [
            'ok'       => $error === null,
            'count'    => $count,
            'error'    => (string) $error,
            'ended_at' => time(),
        ], false);
    }

    /**
     * The same sync, in a form a caller with no reference parameter can
     * consume (REST, `match` expressions).
     *
     * `ok` is false on a failure or an empty import, so a caller never reports
     * zero categories as a success.
     *
     * @return array{ok:bool,synced:int,site_id:int,error:string}
     */
    public static function sync_result(int $site_id): array
    {
        $error  = null;
        $synced = self::sync($site_id, $error);
        return [
            'ok'      => $error === null && $synced > 0,
            'synced'  => $synced,
            'site_id' => $site_id,
            'error'   => (string) $error,
        ];
    }

    /**
     * @return array{ok:bool,count:int,error:string,ended_at:int}|null null if
     *         this site has never been synchronised.
     */
    public static function last_sync(int $site_id): ?array
    {
        $raw = get_option(self::SYNC_STATE_OPTION . $site_id, null);
        if (!is_array($raw)) {
            return null;
        }
        return [
            'ok'       => !empty($raw['ok']),
            'count'    => (int)($raw['count'] ?? 0),
            'error'    => (string)($raw['error'] ?? ''),
            'ended_at' => (int)($raw['ended_at'] ?? 0),
        ];
    }

    /**
     * Number of categories stored locally for one marketplace. Zero means the
     * tree was never downloaded, and every search of that site finds nothing.
     */
    public static function count(int $site_id): int
    {
        global $wpdb;
        $count = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}lflister_categories WHERE site_id = %d",
            $site_id
        ));
        return $count;
    }

    /**
     * Search categories by keyword.
     *
     * Each row carries its full `path`: eBay reuses leaf names ("Mugs" sits
     * under Home & Garden, Collectibles and Pottery & Glass), so a name alone
     * cannot tell the merchant which one they are choosing.
     */
    public static function search(string $query, int $site_id, int $limit = 20): array
    {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}lflister_categories WHERE site_id = %d AND name LIKE %s AND leaf = 'Y' ORDER BY name ASC LIMIT %d",
            $site_id, '%' . $wpdb->esc_like($query) . '%', $limit
        ), ARRAY_A) ?: [];
        foreach ($rows as &$row) {
            $row['path'] = self::get_path((int)$row['category_id'], $site_id);
        }
        unset($row);
        return $rows;
    }

    /**
     * Get full category path (breadcrumb).
     */
    public static function get_path(int $category_id, int $site_id, int $max_depth = 8): string
    {
        global $wpdb;
        $parts = [];
        $current = $category_id;

        for ($i = 0; $i < $max_depth && $current > 0; $i++) {
            $row = $wpdb->get_row($wpdb->prepare(
                "SELECT category_id, parent_id, name FROM {$wpdb->prefix}lflister_categories WHERE category_id = %d AND site_id = %d",
                $current, $site_id
            ), ARRAY_A);

            if (!$row) break;

            array_unshift($parts, $row['name']);
            $current = (int)$row['parent_id'];
        }

        return implode(' > ', $parts);
    }

    /**
     * Last failure reason of suggest(), so that the caller can tell
     * "eBay found nothing" from "the call failed".
     */
    private static $suggest_last_error = '';

    public static function suggest_last_error(): string
    {
        return self::$suggest_last_error;
    }

    /**
     * Suggest categories via eBay API (GetSuggestedCategories).
     *
     * A failure also returns `[]`, but it is logged and kept in
     * suggest_last_error(): an expired token, a disconnected account or an
     * invalid site_id must not look like a search with no result.
     */
    public static function suggest(string $query, int $site_id): array
    {
        self::$suggest_last_error = '';
        $query = trim($query);
        if ($query === '') {
            self::$suggest_last_error = 'empty_query';
            lflister_log('[LaFactory Lister WC][suggest_categories] refused : empty query');
            return [];
        }
        try {
            $client = \LFLister\Api\ApiClient::fromSettings($site_id, null, \LFLISTER_OAuth::resolve_account_id_for_catalog(0, 'GetCategories'));
            $result = $client->requestRaw('GetSuggestedCategories', [
                'Query' => $query,
            ]);

            $suggestions = [];
            if (!empty($result->SuggestedCategoryArray->SuggestedCategory)) {
                foreach ($result->SuggestedCategoryArray->SuggestedCategory as $sc) {
                    $cat = $sc->Category;
                    $suggestions[] = [
                        'category_id' => (string)$cat->CategoryID,
                        'name'        => (string)$cat->CategoryName,
                        'parent_name' => (string)($cat->CategoryParentName ?? ''),
                        'percent'     => (string)($sc->PercentItemFound ?? '0'),
                    ];
                }
            }
            if (empty($suggestions)) {
                // "eBay answered, with no suggestion" is a result, not a
                // failure, but it is still logged, otherwise the two cases stay
                // indistinguishable to the operator.
                lflister_log(sprintf(
                    '[LaFactory Lister WC][suggest_categories] site=%d query="%s" : eBay returned 0 suggestion',
                    $site_id, mb_substr($query, 0, 60)
                ));
            }
            return $suggestions;
        } catch (\Throwable $e) {
            self::$suggest_last_error = $e->getMessage();
            lflister_log(sprintf(
                '[LaFactory Lister WC][suggest_categories] site=%d query="%s" FAILED: %s',
                $site_id, mb_substr($query, 0, 60), $e->getMessage()
            ));
            return [];
        }
    }

    /**
     * Get category aspects (item specifics requirements).
     */
    public static function get_aspects(int $category_id, int $site_id, bool $force_refresh = false): array
    {
        global $wpdb;
        $table = LFLISTER_DB::table('category_aspects');

        if (!$force_refresh) {
            $cached = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}lflister_category_aspects WHERE category_id = %d AND site_id = %d AND cached_at > %d",
                $category_id, $site_id, max(time() - LFLISTER_CACHE_CATEGORIES, self::ASPECTS_VALID_SINCE)
            ), ARRAY_A);

            if (!empty($cached)) {
                return $cached;
            }
        }

        // Fetch from the REST API.
        $aspects = self::fetch_aspects_rest($category_id, $site_id);

        // null means "eBay did not answer" (no token, transport error,
        // HTTP != 200): the cache, stale or not, is kept and returned, and
        // only a real answer rewrites it. Replacing it with nothing would
        // publish the next listing without its item specifics.
        if ($aspects === null) {
            lflister_log(sprintf(
                '[LaFactory Lister WC][aspects] cat=%d site=%d : fetch failed, cached aspects kept as they are',
                $category_id, $site_id
            ));
            return $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}lflister_category_aspects WHERE category_id = %d AND site_id = %d",
                $category_id, $site_id
            ), ARRAY_A) ?: [];
        }

        // Cache the answer.
        $wpdb->delete($table, ['category_id' => $category_id, 'site_id' => $site_id]);
        foreach ($aspects as $aspect) {
            $written = $wpdb->insert($table, [
                'site_id'        => $site_id,
                'category_id'    => $category_id,
                'aspect_name'    => $aspect['name'],
                'required'       => $aspect['required'] ? 'Y' : 'N',
                'selection_mode' => $aspect['selection_mode'] ?? 'FREE_TEXT',
                'value_options'  => self::values_json((array) ($aspect['values'] ?? [])),
                'cached_at'      => time(),
            ]);
            if ($written === false) {
                lflister_log(sprintf('[LaFactory Lister WC][aspects] cat=%d site=%d : aspect "%s" not cached (%s)',
                    $category_id, $site_id, $aspect['name'], $wpdb->last_error));
            }
        }

        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}lflister_category_aspects WHERE category_id = %d AND site_id = %d",
            $category_id, $site_id
        ), ARRAY_A) ?: [];
    }

    /**
     * Aspects cached before this moment are fetched again: an older cache can
     * lack an aspect whose value list outgrew the column.
     */
    const ASPECTS_VALID_SINCE = 1790870400; // 2026-10-01 16:00 UTC

    /** Bytes of a TEXT column, the type of value_options. */
    const VALUE_OPTIONS_MAX_BYTES = 65535;

    /**
     * The value list as stored: whole values only, as many as the column
     * holds. The list only feeds suggestions; the aspect itself, and whether
     * eBay requires it, is never dropped with it.
     */
    public static function values_json(array $values): string
    {
        $values = array_values(array_map('strval', $values));
        $json = (string) wp_json_encode($values);
        if (strlen($json) <= self::VALUE_OPTIONS_MAX_BYTES) {
            return $json;
        }
        $kept = [];
        $bytes = 2;
        foreach ($values as $value) {
            $piece = strlen((string) wp_json_encode($value)) + ($kept ? 1 : 0);
            if ($bytes + $piece > self::VALUE_OPTIONS_MAX_BYTES) {
                break;
            }
            $kept[] = $value;
            $bytes += $piece;
        }
        return (string) wp_json_encode($kept);
    }

    /**
     * Fetch aspects from eBay REST API (Taxonomy API).
     *
     * Returns null when eBay did not answer (token, transport,
     * HTTP != 200) and an array only for a real answer, so that get_aspects()
     * can tell "no aspect required" from "nothing could be fetched".
     */
    private static function fetch_aspects_rest(int $category_id, int $site_id): ?array
    {
        $marketplace_id = self::get_marketplace_id($site_id);

        // The environment (sandbox or production) comes from the resolved
        // account, never from a hard-coded host: a sandbox token sent to
        // production gets a 401. A failure returns null and is logged, so it
        // is never read as "this category requires no attribute".
        try {
            $client = \LFLister\Api\ApiClient::fromSettings(
                $site_id, null, \LFLISTER_OAuth::resolve_account_id_for_catalog(0, 'getItemAspects')
            );
            $token = $client->getToken();
            $base  = $client->isSandbox() ? 'https://api.sandbox.ebay.com' : 'https://api.ebay.com';
        } catch (\Throwable $e) {
            lflister_log('[LaFactory Lister WC][aspects] cat=' . $category_id . ' : ' . $e->getMessage());
            return null;
        }
        if ($token === '') {
            lflister_log('[LaFactory Lister WC][aspects] cat=' . $category_id . ' : no usable eBay token');
            return null;
        }

        $url = $base . "/commerce/taxonomy/v1/category_tree/" .
               self::get_category_tree_id($site_id) .
               "/get_item_aspects_for_category?category_id={$category_id}";

        $response = wp_remote_get($url, [
            'headers' => [
                'Authorization'            => 'Bearer ' . $token,
                'X-EBAY-C-MARKETPLACE-ID'  => $marketplace_id,
                'Content-Type'             => 'application/json',
            ],
            'timeout' => 15,
        ]);

        if (is_wp_error($response)) {
            lflister_log('[LaFactory Lister WC][aspects] cat=' . $category_id . ' : ' . $response->get_error_message());
            return null;
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        if ($code !== 200) {
            lflister_log(sprintf(
                '[LaFactory Lister WC][aspects] cat=%d site=%d : HTTP %d from %s : %s',
                $category_id, $site_id, $code, $base,
                trim(mb_substr((string) wp_remote_retrieve_body($response), 0, 300))
            ));
            return null;
        }

        $data = json_decode(wp_remote_retrieve_body($response), true);
        // A 200 whose body is no JSON object (a proxy page, a truncated
        // answer) is a failed read, not "this category has no aspects":
        // null keeps the cache from storing an empty list.
        if (!is_array($data)) {
            lflister_log(sprintf('[LaFactory Lister WC][aspects] cat=%d site=%d : HTTP 200 without a JSON body from %s', $category_id, $site_id, $base));
            return null;
        }
        $aspects = [];

        if (!empty($data['aspects'])) {
            foreach ($data['aspects'] as $a) {
                $values = [];
                if (!empty($a['aspectValues'])) {
                    foreach ($a['aspectValues'] as $v) {
                        $values[] = $v['localizedValue'] ?? '';
                    }
                }
                $aspects[] = [
                    'name'           => $a['localizedAspectName'] ?? '',
                    'required'       => ($a['aspectConstraint']['aspectRequired'] ?? false) === true,
                    'selection_mode' => $a['aspectConstraint']['aspectMode'] ?? 'FREE_TEXT',
                    'values'         => $values,
                ];
            }
        }

        return $aspects;
    }

    /**
     * Get WC > eBay category mappings.
     */
    public static function get_maps(int $site_id): array
    {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}lflister_category_map WHERE site_id = %d",
            $site_id
        ), ARRAY_A) ?: [];
    }

    /**
     * Save category mappings.
     */
    public static function save_maps(array $maps, int $site_id): array
    {
        global $wpdb;
        $table = LFLISTER_DB::table('category_map');
        $saved = 0;
        $errors = [];

        foreach ($maps as $index => $map) {
            if (!is_array($map)) {
                $errors[] = sprintf('Map %d: invalid row', (int)$index + 1);
                continue;
            }
            $wc_category_id = (int)($map['wc_category_id'] ?? 0);
            $ebay_category_id = (int)($map['ebay_category_id'] ?? 0);
            if ($wc_category_id <= 0 || $ebay_category_id <= 0) {
                $errors[] = sprintf('Map %d: both category IDs are required', (int)$index + 1);
                continue;
            }
            $written = LFLISTER_DB::replace($table, [
                'wc_category_id'    => $wc_category_id,
                'site_id'           => $site_id,
                'ebay_category_id'  => $ebay_category_id,
                'ebay_category_name'=> sanitize_text_field($map['ebay_category_name'] ?? ''),
            ]);
            if ($written === false) {
                $errors[] = sprintf('Map %d: local database write failed (%s)', (int)$index + 1, $wpdb->last_error);
                continue;
            }
            $saved++;
        }

        return [
            'ok'      => empty($errors),
            'partial' => $saved > 0 && !empty($errors),
            'saved'   => $saved,
            'failed'  => count($errors),
            'errors'  => $errors,
        ];
    }

    /** Whether at least one WooCommerce category is mapped for this marketplace. */
    public static function has_mappings(int $site_id): bool
    {
        global $wpdb;
        $found = $wpdb->get_var($wpdb->prepare(
            "SELECT 1 FROM {$wpdb->prefix}lflister_category_map WHERE site_id = %d LIMIT 1",
            $site_id
        ));
        return (bool)$found;
    }

    /**
     * Get mapped eBay category for a WC category.
     */
    public static function get_mapped_category(int $wc_category_id, int $site_id): int
    {
        global $wpdb;
        return (int)$wpdb->get_var($wpdb->prepare(
            "SELECT ebay_category_id FROM {$wpdb->prefix}lflister_category_map WHERE wc_category_id = %d AND site_id = %d",
            $wc_category_id, $site_id
        ));
    }

    /**
     * eBay REST marketplace ID from site_id.
     */
    public static function get_marketplace_id(int $site_id): string
    {
        $map = [
            0 => 'EBAY_US', 2 => 'EBAY_CA', 3 => 'EBAY_GB', 15 => 'EBAY_AU',
            16 => 'EBAY_AT', 23 => 'EBAY_FRBE', 71 => 'EBAY_FR', 77 => 'EBAY_DE',
            100 => 'EBAY_MOTORS', 101 => 'EBAY_IT', 123 => 'EBAY_NLBE',
            146 => 'EBAY_NL', 186 => 'EBAY_ES', 193 => 'EBAY_CH',
            201 => 'EBAY_HK', 203 => 'EBAY_IN', 205 => 'EBAY_IE',
            207 => 'EBAY_MY', 210 => 'EBAY_FRCA', 211 => 'EBAY_PH',
            212 => 'EBAY_PL', 216 => 'EBAY_SG',
        ];
        return $map[$site_id] ?? 'EBAY_US';
    }

    /**
     * Get eBay category tree ID from site_id.
     */
    private static function get_category_tree_id(int $site_id): int
    {
        // Most common mappings
        $map = [
            0 => 0, 2 => 2, 3 => 3, 15 => 15, 16 => 16, 23 => 23,
            71 => 71, 77 => 77, 100 => 100, 101 => 101, 123 => 123,
            146 => 146, 186 => 186, 193 => 193, 201 => 201, 203 => 203,
            205 => 205, 207 => 207, 210 => 210, 211 => 211, 212 => 212, 216 => 216,
        ];
        return $map[$site_id] ?? 0;
    }

    /**
     * eBay Trading API site name.
     */
    public static function get_site_name(int $site_id): string
    {
        $map = [
            0 => 'US', 2 => 'Canada', 3 => 'UK', 15 => 'Australia',
            16 => 'Austria', 23 => 'Belgium_French', 71 => 'France',
            77 => 'Germany', 100 => 'eBayMotors', 101 => 'Italy',
            123 => 'Belgium_Dutch', 146 => 'Netherlands', 186 => 'Spain',
            193 => 'Switzerland', 201 => 'HongKong', 203 => 'India',
            205 => 'Ireland', 207 => 'Malaysia', 210 => 'CanadaFrench',
            211 => 'Philippines', 212 => 'Poland', 216 => 'Singapore',
        ];
        return $map[$site_id] ?? 'US';
    }
}
