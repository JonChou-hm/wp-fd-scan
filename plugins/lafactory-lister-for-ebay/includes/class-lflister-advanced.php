<?php
/**
 * The eBay operations that the listing screens share: custom policies and
 * seller programs, the link between a product and its listing, scheduling,
 * variation mapping, previews and item specifics.
 */

defined('ABSPATH') || exit;

class LFLISTER_Advanced
{
    // ── Custom Policies (REST Account v1) ────────────────────────────────

    public static function get_custom_policies(int $site_id = 0, int $account_id = 0): array
    {
        return self::account_rest('GET', 'custom_policy', $site_id, [], $account_id);
    }

    public static function create_custom_policy(array $data, int $site_id = 0, int $account_id = 0): array
    {
        return self::account_rest('POST', 'custom_policy', $site_id, $data, $account_id);
    }

    public static function update_custom_policy(string $id, array $data, int $site_id = 0, int $account_id = 0): array
    {
        return self::account_rest('PUT', "custom_policy/{$id}", $site_id, $data, $account_id);
    }

    // ── Seller Programs (REST Account v1) ────────────────────────────────

    public static function get_seller_programs(int $site_id = 0, int $account_id = 0): array
    {
        return self::account_rest('GET', 'program/get_opted_in_programs', $site_id, [], $account_id);
    }

    public static function opt_into_program(string $program_type, int $site_id = 0, int $account_id = 0): array
    {
        $mkid = LFLISTER_Categories::get_marketplace_id($site_id ?: (int)get_option('lflister_site_id', 0));
        return self::account_rest('POST', 'program/opt_in', $site_id, [
            'programType' => $program_type,
            'marketplaceId' => $mkid,
        ], $account_id);
    }

    public static function opt_out_of_program(string $program_type, int $site_id = 0, int $account_id = 0): array
    {
        $mkid = LFLISTER_Categories::get_marketplace_id($site_id ?: (int)get_option('lflister_site_id', 0));
        return self::account_rest('POST', 'program/opt_out', $site_id, [
            'programType' => $program_type,
            'marketplaceId' => $mkid,
        ], $account_id);
    }


    // ── Product Linking ──────────────────────────────────────────────────

    /**
     * Link a WC product to an existing eBay listing.
     *
     * The row written is the one that already holds the eBay item (the
     * unmatched row Match products lists): it gains the product, and keeps
     * its own currency, site, seller and template. A product that already
     * tracks ANOTHER live item on the same template is refused, never
     * overwritten, or that item would stay live on eBay without stock sync.
     * Only an item with no local row at all (CLI) is inserted.
     *
     * @return array{ok:bool,listing_id?:int,error?:string}
     */
    public static function link_product(int $product_id, string $ebay_item_id, int $template_id = 0): array
    {
        global $wpdb;
        $ebay_item_id = (string)preg_replace('/\D+/', '', $ebay_item_id);
        if ($product_id <= 0 || $ebay_item_id === '' || !function_exists('wc_get_product') || !wc_get_product($product_id)) {
            return ['ok' => false, 'error' => __('Pick an existing WooCommerce product and an eBay item.', 'lafactory-lister-for-ebay')];
        }
        $table = LFLISTER_DB::table('listings');

        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT id, template_id FROM {$wpdb->prefix}lflister_listings WHERE ebay_item_id = %s ORDER BY id DESC LIMIT 1",
            $ebay_item_id
        ), ARRAY_A);
        $on_template = $row ? (int)$row['template_id'] : $template_id;
        $other = $wpdb->get_var($wpdb->prepare(
            "SELECT ebay_item_id FROM {$wpdb->prefix}lflister_listings
             WHERE product_id = %d AND template_id = %d AND status = 'Active' AND ebay_item_id <> %s
             LIMIT 1",
            $product_id, $on_template, $ebay_item_id
        ));
        if ($other) {
            return ['ok' => false, 'error' => sprintf(
                /* translators: 1: WooCommerce product ID, 2: eBay item number */
                __('Product #%1$d already tracks the live eBay item %2$s on this template. End or unlink that listing first.', 'lafactory-lister-for-ebay'),
                $product_id, (string)$other
            )];
        }

        if ($row) {
            $written = $wpdb->update($table, ['product_id' => $product_id, 'last_sync' => time()], ['id' => (int)$row['id']]);
            $listing_id = (int)$row['id'];
        } else {
            $written = $wpdb->insert($table, [
                'product_id'   => $product_id,
                'template_id'  => $template_id,
                'ebay_item_id' => $ebay_item_id,
                'status'       => 'Active',
                'last_sync'    => time(),
            ]);
            $listing_id = (int)$wpdb->insert_id;
        }
        if ($written === false) {
            return ['ok' => false, 'error' => __('The link could not be saved.', 'lafactory-lister-for-ebay')];
        }

        return ['ok' => true, 'listing_id' => $listing_id];
    }

    /**
     * Unlink a WC product from eBay (remove local listing record).
     */
    public static function unlink_product(int $product_id, int $template_id = 0, bool $dry_run = false): array
    {
        global $wpdb;
        $table = LFLISTER_DB::table('listings');
        $where = ['product_id' => $product_id];
        if ($template_id) $where['template_id'] = $template_id;

        // The rows about to go, so that a dry run can show them and
        // a real unlink reports what it removed. An Active row is a live eBay
        // listing the plugin stops tracking, never a harmless cleanup.
        $rows = $template_id
            ? $wpdb->get_results($wpdb->prepare(
                "SELECT id, ebay_item_id, template_id, status FROM {$wpdb->prefix}lflister_listings WHERE product_id = %d AND template_id = %d",
                $product_id, $template_id
            ), ARRAY_A)
            : $wpdb->get_results($wpdb->prepare(
                "SELECT id, ebay_item_id, template_id, status FROM {$wpdb->prefix}lflister_listings WHERE product_id = %d",
                $product_id
            ), ARRAY_A);
        $rows = $rows ?: [];
        if ($dry_run) {
            return ['ok' => true, 'dry_run' => true, 'would_delete' => count($rows), 'rows' => $rows];
        }

        $deleted = $wpdb->delete($table, $where);
        return ['ok' => $deleted > 0, 'deleted' => $deleted, 'rows' => $rows];
    }

    /**
     * Get product eBay status (listing info).
     */
    public static function get_product_status(int $product_id): array
    {
        global $wpdb;
        $listings = $wpdb->get_results($wpdb->prepare(
            "SELECT l.*, t.name AS template_name
             FROM {$wpdb->prefix}lflister_listings l
             LEFT JOIN {$wpdb->prefix}lflister_templates t ON t.template_id = l.template_id
             WHERE l.product_id = %d",
            $product_id
        ), ARRAY_A);

        return $listings ?: [];
    }

    // ── Variation Mapping ────────────────────────────────────────────────

    /**
     * Map WC product variations to eBay variation structure.
     */
    public static function map_variations(int $product_id): array
    {
        $product = wc_get_product($product_id);
        if (!$product || !$product->is_type('variable')) {
            return ['error' => 'Not a variable product'];
        }

        $variations = [];
        foreach ($product->get_children() as $child_id) {
            $variation = wc_get_product($child_id);
            if (!$variation) continue;

            $attrs = $variation->get_attributes();
            $specifics = [];
            foreach ($attrs as $attr_name => $attr_value) {
                $label = wc_attribute_label($attr_name, $product);
                $specifics[] = [
                    'Name' => $label,
                    'Value' => $attr_value,
                ];
            }

            $variations[] = [
                'variation_id' => $child_id,
                'sku' => $variation->get_sku() ?: "var-{$child_id}",
                'price' => (float)$variation->get_price(),
                'stock' => LFLISTER_Export::variation_stock($variation),
                'specifics' => $specifics,
                'image_url' => wp_get_attachment_url($variation->get_image_id()) ?: '',
            ];
        }

        return ['variations' => $variations, 'count' => count($variations)];
    }

    /**
     * Build eBay variations XML fragment.
     */
    public static function build_variations_xml(int $product_id): string
    {
        $mapped = self::map_variations($product_id);
        if (empty($mapped['variations'])) return '';

        $xml = "<Variations>\n";

        foreach ($mapped['variations'] as $v) {
            $xml .= "  <Variation>\n";
            $xml .= "    <SKU>" . htmlspecialchars($v['sku'], ENT_XML1) . "</SKU>\n";
            $xml .= "    <StartPrice>" . number_format($v['price'], 2, '.', '') . "</StartPrice>\n";
            $xml .= "    <Quantity>{$v['stock']}</Quantity>\n";
            $xml .= "    <VariationSpecifics>\n";
            foreach ($v['specifics'] as $s) {
                $xml .= "      <NameValueList>\n";
                $xml .= "        <Name>" . htmlspecialchars($s['Name'], ENT_XML1) . "</Name>\n";
                $xml .= "        <Value>" . htmlspecialchars($s['Value'], ENT_XML1) . "</Value>\n";
                $xml .= "      </NameValueList>\n";
            }
            $xml .= "    </VariationSpecifics>\n";
            if ($v['image_url']) {
                $xml .= "    <VariationProductListingDetails>\n";
                $xml .= "      <PictureURL>" . htmlspecialchars($v['image_url'], ENT_XML1) . "</PictureURL>\n";
                $xml .= "    </VariationProductListingDetails>\n";
            }
            $xml .= "  </Variation>\n";
        }

        $xml .= "</Variations>\n";
        return $xml;
    }

    // ── Item Specifics ───────────────────────────────────────────────────

    /**
     * Auto-map WC product attributes to eBay item specifics.
     *
     * Names are matched with similar_text() at 70% or more rather than a strict
     * comparison, so "Marque" maps to "Brand", "Couleur" to "Color" and
     * "Taille" to "Size" without a hand-kept synonym table.
     */
    public static function auto_map_specifics(int $product_id, int $category_id, int $site_id = 0): array
    {
        $product = wc_get_product($product_id);
        if (!$product) return [];

        $site_id = $site_id ?: (int)get_option('lflister_site_id', 0);
        $required = LFLISTER_Categories::get_aspects($category_id, $site_id);

        $wc_attrs = $product->get_attributes();
        $mapped = [];
        $threshold = 70.0; // similar_text percent threshold

        foreach ($required as $aspect) {
            $aspect_name = (string)($aspect['aspect_name'] ?? $aspect['name'] ?? '');
            if ($aspect_name === '') continue;

            $best = null;
            $best_score = 0.0;
            foreach ($wc_attrs as $attr_key => $attr) {
                $label = is_object($attr)
                    ? wc_attribute_label($attr->get_name(), $product)
                    : (string)$attr_key;
                if ($label === '') continue;

                // Exact match wins immediately.
                if (strcasecmp($label, $aspect_name) === 0) {
                    $best = $attr; $best_score = 100.0; break;
                }
                similar_text(
                    mb_strtolower($label),
                    mb_strtolower($aspect_name),
                    $percent
                );
                if ($percent > $best_score) {
                    $best_score = $percent;
                    $best = $attr;
                }
            }

            if ($best && $best_score >= $threshold) {
                if (is_object($best)) {
                    // get_options() holds term IDs for a taxonomy attribute.
                    $options = $best->is_taxonomy()
                        ? wc_get_product_terms($product->get_id(), $best->get_name(), ['fields' => 'names'])
                        : $best->get_options();
                    $value = implode(', ', is_array($options) ? $options : []);
                } else {
                    $value = (string)$best;
                }
                if ($value !== '') {
                    $mapped[] = ['Name' => $aspect_name, 'Value' => $value, '_score' => round($best_score, 1)];
                }
            }
        }

        // Brand / MPN / UPC fallback from meta (these aren't in WC attributes).
        $brand = $product->get_meta('_brand') ?: $product->get_attribute('pa_brand');
        if ($brand && !self::specifics_has($mapped, 'Brand')) {
            $mapped[] = ['Name' => 'Brand', 'Value' => $brand];
        }
        $mpn = $product->get_meta('_mpn') ?: $product->get_attribute('pa_mpn');
        if ($mpn && !self::specifics_has($mapped, 'MPN')) {
            $mapped[] = ['Name' => 'MPN', 'Value' => $mpn];
        }
        $gtin = $product->get_meta('_gtin') ?: $product->get_meta('_ean') ?: $product->get_meta('_upc');
        if ($gtin && !self::specifics_has($mapped, 'UPC')) {
            $mapped[] = ['Name' => 'UPC', 'Value' => $gtin];
        }

        return $mapped;
    }

    private static function specifics_has(array $list, string $name): bool
    {
        foreach ($list as $row) {
            if (strcasecmp((string)($row['Name'] ?? ''), $name) === 0) return true;
        }
        return false;
    }

    // ── Preview ──────────────────────────────────────────────────────────

    /**
     * Build a listing preview (HTML).
     */
    public static function build_preview(int $product_id, int $template_id): array
    {
        $product = wc_get_product($product_id);
        if (!$product) return ['error' => 'Product not found'];

        $template = LFLISTER_Templates::get($template_id);
        if (!$template) return ['error' => 'Template not found'];

        $title = $product->get_name();
        if (!empty($template['title_prefix'])) $title = $template['title_prefix'] . ' ' . $title;
        if (!empty($template['title_suffix'])) $title .= ' ' . $template['title_suffix'];
        $title = mb_substr($title, 0, 80, 'UTF-8');

        $desc = $product->get_description() ?: $product->get_short_description();
        if (!empty($template['description_template'])) {
            $desc = str_replace(
                ['{title}', '{description}', '{price}', '{sku}'],
                [$product->get_name(), $desc, $product->get_price(), $product->get_sku()],
                $template['description_template']
            );
        }

        $images = [];
        $img_ids = array_merge([$product->get_image_id()], $product->get_gallery_image_ids());
        foreach (array_filter($img_ids) as $img_id) {
            $url = wp_get_attachment_url($img_id);
            if ($url) $images[] = $url;
        }

        return [
            'title' => $title,
            'description_html' => $desc,
            'price' => LFLISTER_Pricing::calculate((float)$product->get_price(), $template),
            'quantity' => $product->get_stock_quantity() ?? 1,
            'sku' => $product->get_sku(),
            'images' => $images,
            'category_name' => LFLISTER_Categories::get_path((int)($template['category'] ?? 0), (int)($template['site_id'] ?? 0)),
            'condition' => $template['condition_id'] ?? '1000',
            'listing_type' => $template['listing_type'] ?? 'FixedPriceItem',
            'site' => LFLISTER_Categories::get_site_name($template['site_id'] ?? 0),
        ];
    }

    // ── Account Info ─────────────────────────────────────────────────────

    /**
     * Fetch seller account info from eBay.
     */
    public static function get_account_info(): array
    {
        try {
            $client = \LFLister\Api\ApiClient::fromSettings(null, null, \LFLISTER_OAuth::resolve_account_id_for_seller_api(0, 'advanced'));
            $resp = $client->request('GetUser', ['DetailLevel' => 'ReturnAll']);
            $user = $resp['User'] ?? [];
            return [
                'user_id' => $user['UserID'] ?? '',
                'email' => $user['Email'] ?? '',
                'score' => (int)($user['FeedbackScore'] ?? 0),
                'registration_date' => $user['RegistrationDate'] ?? '',
                'seller_level' => $user['SellerInfo']['SellerLevel'] ?? '',
                'store_name' => $user['SellerInfo']['StoreOwner'] ?? false ? ($user['SellerInfo']['StoreName'] ?? '') : '',
                'site' => $user['Site'] ?? '',
            ];
        } catch (\Exception $e) {
            return ['error' => $e->getMessage()];
        }
    }

    /**
     * Get eBay item details from API.
     */
    public static function get_item(string $item_id): array
    {
        try {
            $client = \LFLister\Api\ApiClient::fromSettings(null, null, \LFLISTER_OAuth::resolve_account_id_for_seller_api(0, 'advanced'));
            return $client->request('GetItem', [
                'ItemID' => $item_id,
                'DetailLevel' => 'ReturnAll',
            ]);
        } catch (\Exception $e) {
            return ['error' => $e->getMessage()];
        }
    }

    /**
     * Search seller's active listings.
     */
    public static function search_items(string $query = '', int $page = 1, int $per_page = 50): array
    {
        try {
            $client = \LFLister\Api\ApiClient::fromSettings(null, null, \LFLISTER_OAuth::resolve_account_id_for_seller_api(0, 'advanced'));
            // eBay refuses a window of exactly 120 days, so the factory caps
            // it at 119 (ApiClient::SELLER_LIST_MAX_SPAN).
            $body = \LFLister\Api\ApiClient::sellerListWindow() + [
                'DetailLevel' => 'ReturnAll',
                'Pagination' => ['EntriesPerPage' => $per_page, 'PageNumber' => $page],
            ];

            $resp = $client->request('GetSellerList', $body);
            $items = [];
            $raw = $resp['ItemArray']['Item'] ?? [];
            if (isset($raw['ItemID'])) $raw = [$raw];

            foreach ($raw as $item) {
                $title = $item['Title'] ?? '';
                if ($query && stripos($title, $query) === false) continue;
                $items[] = [
                    'item_id' => $item['ItemID'] ?? '',
                    'title' => $title,
                    'price' => (float)($item['SellingStatus']['CurrentPrice'] ?? 0),
                    'quantity' => (int)($item['Quantity'] ?? 0),
                    'status' => $item['SellingStatus']['ListingStatus'] ?? '',
                ];
            }

            return ['items' => $items, 'total' => count($items)];
        } catch (\Exception $e) {
            return ['items' => [], 'total' => 0, 'error' => $e->getMessage()];
        }
    }

    // ── REST helper for Account v1 ───────────────────────────────────────

    private static function account_rest(
        string $method,
        string $path,
        int $site_id = 0,
        array $payload = [],
        int $account_id = 0
    ): array {
        if ($account_id <= 0) {
            $account_id = LFLISTER_OAuth::resolve_account_id_for_seller_api(0, 'Account REST');
        }
        $row = $account_id > 0 ? LFLISTER_OAuth::get_account($account_id) : LFLISTER_OAuth::get_default_account();
        if ($account_id > 0 && !$row) {
            return [
                'ok' => false,
                'code' => 'missing_account',
                'error' => __('The selected eBay account no longer exists.', 'lafactory-lister-for-ebay'),
            ];
        }
        $resolved_id = (int)($row['account_id'] ?? $account_id);
        $sandbox = $row
            ? ((string)($row['listing_mode'] ?? 'P') === 'S')
            : \LFLISTER_Plugin::is_sandbox();
        $token = $resolved_id > 0
            ? LFLISTER_OAuth::get_fresh_token($resolved_id)
            : LFLISTER_Policies::get_token_static();
        if (!$token) {
            return [
                'ok' => false,
                'code' => 'missing_token',
                'error' => __('No eBay token for this account.', 'lafactory-lister-for-ebay'),
            ];
        }
        if ($method !== 'GET'
            && LFLISTER_Sync::claim_account_mutation($resolved_id, $sandbox) === null
        ) {
            return LFLISTER_Sync::mutation_busy_result();
        }
        $base = $sandbox
            ? 'https://api.sandbox.ebay.com/sell/account/v1'
            : 'https://api.ebay.com/sell/account/v1';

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

        $resp = wp_remote_request("{$base}/{$path}", $args);
        if (is_wp_error($resp)) return ['ok' => false, 'error' => $resp->get_error_message()];

        $code = wp_remote_retrieve_response_code($resp);
        $body = json_decode(wp_remote_retrieve_body($resp), true) ?: [];

        if ($code >= 400) return ['ok' => false, 'error' => LFLISTER_DB::api_errors_to_text($body, (int) $code)];
        $body['ok'] = true;
        return $body;
    }
}
