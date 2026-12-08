<?php
/**
 * Template CRUD.
 */

defined('ABSPATH') || exit;

class LFLISTER_Templates
{
    /**
     * Get a single template.
     */
    public static function get(int $template_id): ?array
    {
        global $wpdb;
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}lflister_templates WHERE template_id = %d",
                $template_id
            ),
            ARRAY_A
        );
        return $row ?: null;
    }

    /**
     * Get templates list with pagination.
     */
    public static function get_list(array $params = []): array
    {
        global $wpdb;

        $status  = !empty($params['status']) ? (string)$params['status'] : '';
        $site_id = !empty($params['site_id']) ? (int)$params['site_id'] : 0;
        $like    = !empty($params['search']) ? '%' . $wpdb->esc_like($params['search']) . '%' : '';

        $total = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}lflister_templates WHERE deleted_at IS NULL AND (%s = '' OR status = %s) AND (%d = 0 OR site_id = %d) AND (%s = '' OR name LIKE %s)",
            $status, $status, $site_id, $site_id, $like, $like
        ));

        // Pagination
        $per_page = max(1, (int)($params['per_page'] ?? 20));
        $page     = max(1, (int)($params['page'] ?? 1));
        $offset   = ($page - 1) * $per_page;

        $col  = 'template_id';
        $desc = true;
        if (!empty($params['orderby'])) {
            $allowed = ['name', 'site_id', 'status', 'template_id', 'created_at'];
            $col  = in_array($params['orderby'], $allowed) ? $params['orderby'] : 'template_id';
            $desc = ($params['order'] ?? 'DESC') !== 'ASC';
        }

        if ($desc) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}lflister_templates WHERE deleted_at IS NULL AND (%s = '' OR status = %s) AND (%d = 0 OR site_id = %d) AND (%s = '' OR name LIKE %s) ORDER BY %i DESC LIMIT %d OFFSET %d",
                $status, $status, $site_id, $site_id, $like, $like, $col, $per_page, $offset
            ), ARRAY_A);
        } else {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}lflister_templates WHERE deleted_at IS NULL AND (%s = '' OR status = %s) AND (%d = 0 OR site_id = %d) AND (%s = '' OR name LIKE %s) ORDER BY %i ASC LIMIT %d OFFSET %d",
                $status, $status, $site_id, $site_id, $like, $like, $col, $per_page, $offset
            ), ARRAY_A);
        }

        return [
            'items'    => $rows ?: [],
            'total'    => $total,
            'page'     => $page,
            'per_page' => $per_page,
            'pages'    => (int)ceil($total / $per_page),
        ];
    }

    /**
     * Create or update a template.
     */
    public static function save(array $data, int $template_id = 0): int
    {
        global $wpdb;
        $table = LFLISTER_DB::table('templates');

        // The update id is accepted through the 2nd parameter or inline in
        // $data['template_id']. The allow list of sanitize_fields drops that
        // key, so without this an inline id would INSERT an empty template
        // instead of updating the existing one.
        if ($template_id <= 0 && !empty($data['template_id'])) {
            $template_id = (int) $data['template_id'];
        }

        // Sanitize
        $fields = self::sanitize_fields($data);

        // sanitize_fields() only casts price_markup_value to float. A markdown
        // of -100 % or below (or a fixed markup of +1000 or more) is refused
        // here, before any write, so the stored template keeps its previous
        // value; 0 is the failure value every caller of save() reads.
        if (isset($fields['price_markup_value']) && class_exists('LFLISTER_Pricing')
            && !LFLISTER_Pricing::markup_value_is_sane((float)$fields['price_markup_value'])) {
            lflister_log(sprintf(
                '[LaFactory Lister WC][templates] save refused for template %d : price_markup_value %.2f is outside the accepted range (-100, +1000)',
                $template_id, (float)$fields['price_markup_value']
            ));
            return 0;
        }

        // "Default account" posts 0. That 0 is resolved to the listing account
        // here, as the migrations do. Kept at 0, the queries scoped by
        // `t.account_id = N` (stock hook, status pull, order line matching)
        // would not see the template's listings.
        $posts_default_account = array_key_exists('account_id', $fields)
            ? (int)$fields['account_id'] === 0
            : $template_id <= 0; // a new template created without the field
        if ($posts_default_account && class_exists('LFLISTER_OAuth')) {
            $fields['account_id'] = LFLISTER_OAuth::listing_account_id(0);
        }

        if ($template_id > 0) {
            $fields = self::keep_stored_business_policies($fields, $template_id);
            $updated = LFLISTER_DB::update($table, $fields, ['template_id' => $template_id]);
            if ($updated === false) {
                lflister_log('[LaFactory Lister WC][templates] update failed for template ' . $template_id . ': ' . $wpdb->last_error);
                return 0;
            }
            // The verdict of the four sync switches is cached for the
            // duration of the request. Without this invalidation, a save
            // followed by a sync within the SAME call would obey the old
            // checkboxes.
            if (class_exists('LFLISTER_Sync')) { LFLISTER_Sync::sync_gates(true); }
            return $template_id;
        }

        // The column defaults free_shipping to 'Y', while the form shows a new
        // template unticked: a creation that does not name it (CLI, import,
        // any caller) gets the form's 'N', never free shipping by omission.
        if (!isset($fields['free_shipping'])) {
            $fields['free_shipping'] = 'N';
        }
        $inserted = LFLISTER_DB::insert($table, $fields);
        if ($inserted === false) {
            lflister_log('[LaFactory Lister WC][templates] insert failed: ' . $wpdb->last_error);
            return 0;
        }
        if (class_exists('LFLISTER_Sync')) { LFLISTER_Sync::sync_gates(true); }
        return (int)$wpdb->insert_id;
    }

    /**
     * Business policy safety net, on the write side.
     *
     * As long as use_business_policies is Y, a profile posted as 0 is never an
     * intention: it is a <select> that failed to display the value and fell
     * back on its first option. "Y with zero profiles" is a state eBay refuses
     * anyway, so there is no legitimate reason to write it. We keep the value
     * in the database and log it.
     *
     * Unticking Business Policies stays possible: use_business_policies goes to
     * N and this guard does not apply.
     *
     * @param  array $fields       Fields already sanitised, ready for the UPDATE
     * @param  int   $template_id  Target template
     * @return array               The same fields, profiles preserved
     */
    private static function keep_stored_business_policies(array $fields, int $template_id): array
    {
        if (($fields['use_business_policies'] ?? '') !== 'Y') {
            return $fields;
        }

        global $wpdb;
        $stored = $wpdb->get_row($wpdb->prepare(
            "SELECT shipping_profile_id, return_profile_id, payment_profile_id FROM {$wpdb->prefix}lflister_templates WHERE template_id = %d",
            $template_id
        ), ARRAY_A);
        if (!$stored) {
            return $fields;
        }

        $kept = [];
        foreach (['shipping_profile_id', 'return_profile_id', 'payment_profile_id'] as $key) {
            if (!array_key_exists($key, $fields)) {
                continue;
            }
            $posted   = trim((string)$fields[$key]);
            $existing = trim((string)($stored[$key] ?? ''));
            if (($posted === '' || $posted === '0') && $existing !== '' && $existing !== '0') {
                $fields[$key] = $existing;
                $kept[] = $key . '=' . $existing;
            }
        }

        if ($kept) {
            lflister_log('[LaFactory Lister WC] [csAP] template ' . $template_id
                . ' posted 0 for business policies while use_business_policies=Y, kept: '
                . implode(', ', $kept));
            if (function_exists('add_settings_error')) {
                add_settings_error(
                    'lflister_templates',
                    'lflister_policy_kept_stored',
                    sprintf(
                        /* translators: %s = list of preserved profile fields */
                        __('Business Policies are enabled: the saved eBay profiles were kept because the form posted an empty value (%s).', 'lafactory-lister-for-ebay'), esc_html(implode(', ', $kept))),
                    'warning'
                );
            }
        }

        return $fields;
    }

    /**
     * Soft-delete a template.
     */
    public static function delete(int $template_id): bool
    {
        global $wpdb;
        return (bool)LFLISTER_DB::update(
            LFLISTER_DB::table('templates'),
            // A date in the database is UTC, written by PHP.
            // `current_time('mysql')` would return the SITE time and could
            // date a deletion before the creation.
            ['deleted_at' => LFLISTER_Time::now()],
            ['template_id' => $template_id]
        );
    }

    /**
     * Restore a soft-deleted template.
     */
    public static function restore(int $template_id): bool
    {
        global $wpdb;
        return (bool)LFLISTER_DB::update(
            LFLISTER_DB::table('templates'),
            ['deleted_at' => null],
            ['template_id' => $template_id]
        );
    }

    /**
     * Permanently delete a template and its associations.
     */
    public static function purge(int $template_id): bool
    {
        global $wpdb;
        // Collect the products concerned BEFORE cutting the link, otherwise
        // their assignment cache would point at a template that does not
        // exist (and the product page would show a phantom template).
        $affected = array_map('intval', (array)$wpdb->get_col($wpdb->prepare(
            "SELECT product_id FROM {$wpdb->prefix}lflister_template_products WHERE template_id = %d",
            $template_id
        )));
        // A soft-deleted template can still carry Active listings; dropping
        // their rows would lose stock sync, order matching and "End" for live
        // listings. Refuse until they are ended.
        $live = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}lflister_listings WHERE template_id = %d AND status = 'Active' AND ebay_item_id <> ''",
            $template_id
        ));
        if ($live > 0) {
            lflister_log(sprintf('[LaFactory Lister WC] purge refused: template #%d still has %d active listing(s)', $template_id, $live));
            return false;
        }
        $wpdb->delete(LFLISTER_DB::table('template_products'), ['template_id' => $template_id]);
        $wpdb->delete(LFLISTER_DB::table('listings'), ['template_id' => $template_id]);
        $ok = (bool)$wpdb->delete(LFLISTER_DB::table('templates'), ['template_id' => $template_id]);
        foreach ($affected as $pid) {
            self::refresh_product_template_cache($pid);
        }
        return $ok;
    }

    /**
     * Purge the template trash after the retention period.
     *
     * `delete()` only sets `deleted_at`; without a purge, trashed templates
     * would stay in the database forever. The retention is computed on
     * `deleted_at`, which is stored in UTC like every other date column.
     *
     * DRY RUN BY DEFAULT. `$execute = false` returns the exact list of what
     * would go, without deleting anything: a merchant must be able to look
     * first, and permanently deleting a template also takes its product
     * assignments and its listing rows with it (cf. purge()).
     *
     * @param int  $days    Retention in days. 0 or less = use the setting.
     * @param bool $execute True to really delete.
     * `disabled` is true when retention is off (template_trash_days = 0) and
     * nothing will ever be purged. Both exit points return it, so a caller
     * can warn the merchant that the trash is kept forever.
     *
     * @return array{days:int,executed:bool,cutoff:string,candidates:array,purged:int,kept:int,disabled:bool}
     */
    public static function purge_trash(int $days = 0, bool $execute = false): array
    {
        global $wpdb;

        if ($days <= 0) {
            $days = (int)LFLISTER_Settings::get('template_trash_days', 30);
        }

        $total_trashed = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}lflister_templates WHERE deleted_at IS NOT NULL");

        if ($days <= 0) {
            // Retention disabled: we SAY so, we do not return a mute 0 that
            // would read as "trash is empty".
            return [
                'days'       => 0,
                'executed'   => false,
                'cutoff'     => '',
                'candidates' => [],
                'purged'     => 0,
                'kept'       => $total_trashed,
                'disabled'   => true,
            ];
        }

        // UTC bound computed in PHP: `deleted_at` carries UTC, and
        // `DATE_SUB(NOW(), ...)` would use the MySQL server time.
        $cutoff = LFLISTER_Time::at(time() - $days * DAY_IN_SECONDS);

        $candidates = $wpdb->get_results($wpdb->prepare(
            "SELECT template_id, name, deleted_at FROM {$wpdb->prefix}lflister_templates
              WHERE deleted_at IS NOT NULL AND deleted_at < %s
              ORDER BY deleted_at ASC",
            $cutoff
        ), ARRAY_A) ?: [];

        $purged = 0;
        if ($execute) {
            foreach ($candidates as $row) {
                if (self::purge((int)$row['template_id'])) {
                    $purged++;
                }
            }
            if ($purged > 0) {
                lflister_log(sprintf(
                    '[LaFactory Lister WC][template-trash] %d template(s) deleted for more than %d day(s) purged (cutoff %s UTC)',
                    $purged, $days, $cutoff
                ));
            }
        }

        return [
            'days'       => $days,
            'executed'   => $execute,
            'cutoff'     => $cutoff,
            'candidates' => $candidates,
            'purged'     => $purged,
            'kept'       => $total_trashed - $purged,
            'disabled'   => false,
        ];
    }

    /**
     * The purge wired onto the daily cron.
     *
     * Always in WRITE mode: this is the only point of the plugin where the
     * retention really applies. The retention comes from the
     * `template_trash_days` setting; at 0, purge_trash() touches nothing.
     */
    public static function cron_purge_trash(): void
    {
        self::purge_trash(0, true);
    }

    /**
     * Get trashed templates.
     */
    public static function get_trashed(): array
    {
        global $wpdb;
        return $wpdb->get_results(
            "SELECT * FROM {$wpdb->prefix}lflister_templates WHERE deleted_at IS NOT NULL ORDER BY deleted_at DESC",
            ARRAY_A
        ) ?: [];
    }

    /**
     * The TABLE is the source of truth, the metas are a derived cache.
     *
     * The product -> template assignment lives in the
     * `lflister_template_products` table (an N-N relation). The
     * `_lflister_template_id` post meta holds a SINGLE value, so it cannot
     * represent a product sold on two marketplaces, and selecting through it
     * instead of the table would miss products.
     *
     * This method is the ONLY place that writes the metas. It recomputes them
     * entirely from the table:
     * `_lflister_template_id`  : the PRIMARY template, for the existing reads;
     * `_lflister_template_ids` : the complete LIST, the only faithful
     *                           representation of a multi-template product;
     * No assignment = metas deleted, not a phantom 0.
     *
     * Definition of the primary:
     *
     *   1. a template in the TRASH is never primary. The primary is the
     *      target of the Publish / Revise / End buttons: pointing them at a
     *      deleted model makes no sense. Trashed models still stay in
     *      `_lflister_template_ids`, which describes the assignment, not the action;
     *   2. an assignment that carries a real listing (`ebay_item_id > 0`)
     *      wins, then the LARGEST id.
     *
     * STABILITY rule: if the cache already points at a valid assignment, we
     * do not touch it. It is an operator's choice, made by hand in the
     * selector on the product page, and any recomputation (an eBay import, a
     * template save, a consistency check) would otherwise erase it silently.
     *
     * $prefer_template_id lets the caller designate the primary (the model that
     * has just published, imported, or been ticked). It is honoured only if it
     * matches a real assignment towards a live model: a made-up id cannot
     * fabricate an attachment.
     *
     * @return int[] the list of template_id after recomputation
     */
    public static function refresh_product_template_cache(int $product_id, int $prefer_template_id = 0): array
    {
        $state = self::compute_product_template_cache($product_id);
        $ids       = $state['ids'];
        $primary   = $state['primary'];
        $eligible  = $state['eligible'];

        // Step 0 - the explicit choice, then the stability of the previous one.
        if ($prefer_template_id > 0 && in_array($prefer_template_id, $eligible, true)) {
            $primary = $prefer_template_id;
        } else {
            $current = (int)get_post_meta($product_id, '_lflister_template_id', true);
            if ($current > 0 && in_array($current, $eligible, true)) {
                $primary = $current;
            }
        }

        if (empty($ids)) {
            delete_post_meta($product_id, '_lflister_template_id');
            delete_post_meta($product_id, '_lflister_template_ids');
            return [];
        }

        if ($primary > 0) {
            update_post_meta($product_id, '_lflister_template_id', $primary);
        } else {
            // Assigned only to deleted models: no action is possible, so no
            // primary. The list itself stays.
            delete_post_meta($product_id, '_lflister_template_id');
        }
        update_post_meta($product_id, '_lflister_template_ids', $ids);

        return $ids;
    }

    /**
     * The state the cache metas SHOULD have for this product, computed from
     * the table. No writing.
     *
     * Shared by refresh_product_template_cache() and the consistency check so
     * both use EXACTLY the same definition of the primary. Otherwise a product
     * assigned only to trashed models, a correct state, would be reported as
     * "missing" and no repair could resolve it.
     *
     * @return array{ids:int[], primary:int, eligible:int[]}
     */
    public static function compute_product_template_cache(int $product_id): array
    {
        global $wpdb;
        if ($product_id <= 0) return ['ids' => [], 'primary' => 0, 'eligible' => []];

        // The list: EVERY assignment, trash included. It describes what the
        // product is attached to, not what can be acted upon.
        $rows = (array)$wpdb->get_results($wpdb->prepare(
            "SELECT tp.template_id, tp.ebay_item_id, t.deleted_at, t.template_id AS tpl_exists
               FROM {$wpdb->prefix}lflister_template_products tp
               LEFT JOIN {$wpdb->prefix}lflister_templates t ON t.template_id = tp.template_id
              WHERE tp.product_id = %d
              ORDER BY tp.template_id ASC",
            $product_id
        ), ARRAY_A);

        $ids = [];
        $candidates = [];
        foreach ($rows as $r) {
            $tid = (int)$r['template_id'];
            if ($tid <= 0) continue;
            $ids[$tid] = $tid;
            // A model missing from the templates table is dead as well.
            if ($r['deleted_at'] === null && $r['tpl_exists'] !== null) {
                $candidates[] = ['tid' => $tid, 'listed' => (int)$r['ebay_item_id'] > 0];
            }
        }
        $ids = array_values($ids);

        // Primary rule: a real listing first, then the largest id.
        $primary = 0;
        if (!empty($candidates)) {
            $listed = array_filter($candidates, static function ($c) { return $c['listed']; });
            $pool = !empty($listed) ? $listed : $candidates;
            $primary = (int)max(array_column($pool, 'tid'));
        }

        // `eligible` = the models that CAN be primary (alive and really
        // assigned). That is what the stability rule must query: keeping the
        // current choice only makes sense if it is still in that set.
        return [
            'ids'      => $ids,
            'primary'  => $primary,
            'eligible' => array_column($candidates, 'tid'),
        ];
    }

    /**
     * Is the product assigned to THIS template? The table, not the meta.
     */
    public static function is_assigned(int $product_id, int $template_id): bool
    {
        global $wpdb;
        if ($product_id <= 0 || $template_id <= 0) return false;
        return (bool)$wpdb->get_var($wpdb->prepare(
            "SELECT 1 FROM {$wpdb->prefix}lflister_template_products WHERE product_id = %d AND template_id = %d LIMIT 1",
            $product_id, $template_id
        ));
    }

    /**
     * Every template of a product, from the table.
     *
     * @return array<int, array{template_id:int,name:string,status:string,site_id:int,deleted_at:?string}>
     */
    public static function get_for_product(int $product_id): array
    {
        global $wpdb;
        if ($product_id <= 0) return [];
        return (array)$wpdb->get_results($wpdb->prepare(
            "SELECT t.template_id, t.name, t.status, t.site_id, t.deleted_at
               FROM {$wpdb->prefix}lflister_template_products tp
               JOIN {$wpdb->prefix}lflister_templates t ON t.template_id = tp.template_id
              WHERE tp.product_id = %d
              ORDER BY t.template_id ASC",
            $product_id
        ), ARRAY_A);
    }

    /**
     * Assign products to a template.
     */
    public static function assign_products(int $template_id, array $product_ids): int
    {
        global $wpdb;
        $table = LFLISTER_DB::table('template_products');
        $count = 0;

        foreach ($product_ids as $pid) {
            $wpdb->replace($table, [
                'template_id' => $template_id,
                'product_id'  => (int)$pid,
            ], ['%d', '%d']);
            $count++;

            // Cache recomputed from the table, never written by hand.
            self::refresh_product_template_cache((int)$pid);
        }

        return $count;
    }

    /**
     * Unassign a product from a template.
     *
     * The cache is RECOMPUTED rather than wiped: the product may stay assigned
     * to another template, and the product page must keep showing it.
     */
    public static function unassign_product(int $product_id, int $template_id): bool
    {
        global $wpdb;
        $wpdb->delete(LFLISTER_DB::table('template_products'), [
            'template_id' => $template_id,
            'product_id'  => $product_id,
        ]);
        self::refresh_product_template_cache($product_id);
        return true;
    }

    /**
     * Get products assigned to a template.
     */
    public static function get_products(int $template_id, array $params = []): array
    {
        global $wpdb;

        $per_page = max(1, (int)($params['per_page'] ?? 20));
        $page     = max(1, (int)($params['page'] ?? 1));
        $offset   = ($page - 1) * $per_page;
        $search   = isset($params['search']) ? trim($params['search']) : '';

        if ($search !== '') {
            // Search the real WooCommerce data: posts.post_title +
            // postmeta._sku. The plugin has no products table of its own.
            $like = '%' . $wpdb->esc_like($search) . '%';
            $total = (int)$wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(DISTINCT tp.product_id) FROM {$wpdb->prefix}lflister_template_products tp
                 JOIN {$wpdb->posts} wp ON wp.ID = tp.product_id
                 LEFT JOIN {$wpdb->postmeta} sku ON sku.post_id = tp.product_id AND sku.meta_key = '_sku'
                 WHERE tp.template_id = %d AND (wp.post_title LIKE %s OR sku.meta_value LIKE %s)",
                $template_id, $like, $like
            ));
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT tp.*, l.ebay_item_id, l.status as listing_status, l.ebay_price, l.ebay_quantity, l.last_sync, l.ebay_url, l.last_error
                 FROM {$wpdb->prefix}lflister_template_products tp
                 LEFT JOIN {$wpdb->prefix}lflister_listings l ON l.product_id = tp.product_id AND l.template_id = tp.template_id
                 JOIN {$wpdb->posts} wp ON wp.ID = tp.product_id
                 LEFT JOIN {$wpdb->postmeta} sku ON sku.post_id = tp.product_id AND sku.meta_key = '_sku'
                 WHERE tp.template_id = %d AND (wp.post_title LIKE %s OR sku.meta_value LIKE %s)
                 ORDER BY tp.product_id DESC
                 LIMIT %d OFFSET %d",
                $template_id, $like, $like, $per_page, $offset
            ), ARRAY_A);
        } else {
            $total = (int)$wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}lflister_template_products WHERE template_id = %d",
                $template_id
            ));
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT tp.*, l.ebay_item_id, l.status as listing_status, l.ebay_price, l.ebay_quantity, l.last_sync, l.ebay_url, l.last_error
                 FROM {$wpdb->prefix}lflister_template_products tp
                 LEFT JOIN {$wpdb->prefix}lflister_listings l ON l.product_id = tp.product_id AND l.template_id = tp.template_id
                 WHERE tp.template_id = %d
                 ORDER BY tp.product_id DESC
                 LIMIT %d OFFSET %d",
                $template_id, $per_page, $offset
            ), ARRAY_A);
        }

        // Enrich with WC product data
        foreach ($rows as &$row) {
            $product = wc_get_product((int)$row['product_id']);
            if ($product) {
                $row['product_name']  = $product->get_name();
                $row['product_price'] = $product->get_price();
                $row['product_stock'] = $product->get_stock_quantity();
                // "Unmanaged stock" must stay distinguishable from "stock at
                // zero". get_stock_quantity() returns null for unmanaged stock,
                // and a caller doing `?? 0` would display a red 0 on a product
                // with UNLIMITED stock.
                $row['product_stock_managed'] = (bool)$product->managing_stock();
                // What Multi-Edit may write, the rule lflister_quickgrid_update
                // applies too.
                $row['product_editable_price'] = self::quickgrid_price_editable($product);
                $row['product_editable_stock'] = self::quickgrid_stock_editable($product);
                $row['product_sku']   = $product->get_sku();
                $row['product_image'] = wp_get_attachment_image_url($product->get_image_id(), 'thumbnail');
            }
        }
        unset($row);

        return [
            'items'    => $rows ?: [],
            'total'    => $total,
            'page'     => $page,
            'per_page' => $per_page,
            'pages'    => (int)ceil($total / $per_page),
        ];
    }

    /**
     * Multi-Edit writes the regular price, so only for a simple product that
     * is not on sale: on sale, the shopper pays the sale price; a variable
     * product has its prices on the variations.
     */
    public static function quickgrid_price_editable($product): bool
    {
        return $product && $product->is_type('simple') && !$product->is_on_sale();
    }

    /**
     * Multi-Edit writes a stock quantity, so only where WooCommerce manages
     * one: on a product without managed stock, a quantity would silently do
     * nothing or turn it out of stock.
     */
    public static function quickgrid_stock_editable($product): bool
    {
        return $product && !$product->is_type('variable') && $product->managing_stock();
    }

    /**
     * Consistency check between the TABLE (source of truth) and the cache
     * metas. Dry run by default.
     *
     * Three families of discrepancy, deliberately distinct in the report:
     * `stale`   : the meta points at a template the product is not assigned
     *                 to;
     * `missing` : the product is assigned in the table but has no meta;
     * `partial` : the product is assigned to SEVERAL templates, which a
     *                 single value cannot represent. This appears as soon as
     *                 the same product is sold on two marketplaces.
     *
     * @param bool $fix false = dry run
     */
    public static function audit_assignment_cache(bool $fix = false): array
    {
        global $wpdb;

        $out = [
            'fix'        => $fix,
            'products'   => 0,
            'stale'      => 0,
            'missing'    => 0,
            'partial'    => 0,
            'repaired'   => 0,
            'details'    => [],
        ];

        // Union of the products seen by the table AND by the metas: an orphan
        // meta (product unassigned everywhere) must come up too.
        $ids = array_map('intval', (array)$wpdb->get_col(
            "SELECT DISTINCT product_id FROM {$wpdb->prefix}lflister_template_products
             UNION
             SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_lflister_template_id'"
        ));
        $ids = array_values(array_filter(array_unique($ids)));
        $out['products'] = count($ids);

        foreach ($ids as $pid) {
            // The expectation comes from compute_product_template_cache(), the
            // SAME function as the recomputation. A check applying its own rule
            // would report gaps no repair could resolve (a product assigned
            // only to trashed models legitimately has NO primary).
            $expected  = self::compute_product_template_cache($pid);
            $table_ids = $expected['ids'];
            $meta_one  = (int)get_post_meta($pid, '_lflister_template_id', true);
            // Judge with the STABILITY RULE, not with the default primary. A
            // primary chosen by hand on the product page is valid as long as it
            // stays eligible: reporting it `stale` would produce a permanent gap
            // that the repair could never resolve (refresh() keeps it).
            $want_one = ($meta_one > 0 && in_array($meta_one, $expected['eligible'], true))
                ? $meta_one
                : $expected['primary'];
            $meta_all  = (array)get_post_meta($pid, '_lflister_template_ids', true);
            $meta_all  = array_values(array_unique(array_filter(array_map('intval', $meta_all))));

            // A primary that is still eligible IS the expectation, so the repair
            // never overwrites a hand-picked choice.
            if ($meta_one > 0 && in_array($meta_one, $expected['eligible'], true)) {
                $want_one = $meta_one;
            }

            $kinds = [];
            if (empty($table_ids)) {
                if ($meta_one > 0 || !empty($meta_all)) $kinds[] = 'stale';
            } else {
                if ($want_one > 0 && $meta_one <= 0) {
                    $kinds[] = 'missing';
                } elseif ($meta_one !== $want_one) {
                    // Covers both directions: a stale primary, and a primary
                    // present while every model is in the trash.
                    $kinds[] = 'stale';
                }
                if (count($table_ids) > 1 && $meta_all !== $table_ids) {
                    $kinds[] = 'partial';
                }
            }
            if (empty($kinds)) continue;

            foreach ($kinds as $k) { $out[$k]++; }
            $out['details'][] = [
                'product_id'  => $pid,
                'kinds'       => $kinds,
                'table'       => $table_ids,
                'expected_primary' => $want_one,
                'meta_one'    => $meta_one,
                'meta_all'    => $meta_all,
                'action'      => $fix ? 'REPAIRED' : 'WOULD REPAIR',
            ];
            if ($fix) {
                self::refresh_product_template_cache($pid);
                $out['repaired']++;
            }
        }

        lflister_log(sprintf(
            '[LaFactory Lister WC][template_assignment_audit] fix=%s products=%d stale=%d missing=%d partial=%d repaired=%d',
            $fix ? 'yes' : 'no', $out['products'], $out['stale'], $out['missing'],
            $out['partial'], $out['repaired']
        ));

        return $out;
    }

    /**
     * Count products assigned to a template.
     */
    public static function count_products(int $template_id): int
    {
        global $wpdb;
        return (int)$wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}lflister_template_products WHERE template_id = %d",
            $template_id
        ));
    }

    /**
     * The completeness checks of a template, shared by the editor's score and
     * the templates list so both show the same percentage. `missing` is the
     * short name listed when the check is not done.
     *
     * @return array<int, array{key: string, label: string, missing: string, done: bool, weight: int, tip: string}>
     */
    public static function completeness_checks(array $tpl): array
    {
        $markup = (string)($tpl['price_markup_type'] ?? '');
        return [
            ['key' => 'name',         'label' => __('Template name set', 'lafactory-lister-for-ebay'),       'missing' => __('Name', 'lafactory-lister-for-ebay'),         'done' => !empty($tpl['name']),                'weight' => 10, 'tip' => __('Give your template a descriptive name', 'lafactory-lister-for-ebay')],
            ['key' => 'category',     'label' => __('eBay category selected', 'lafactory-lister-for-ebay'),  'missing' => __('Category', 'lafactory-lister-for-ebay'),     'done' => (int)($tpl['category'] ?? 0) > 0,    'weight' => 20, 'tip' => __('Choose the most specific category for better visibility', 'lafactory-lister-for-ebay')],
            ['key' => 'listing_type', 'label' => __('Listing type configured', 'lafactory-lister-for-ebay'), 'missing' => __('Listing type', 'lafactory-lister-for-ebay'), 'done' => !empty($tpl['listing_type']),        'weight' => 10, 'tip' => __('Fixed Price or Auction style', 'lafactory-lister-for-ebay')],
            ['key' => 'markup',       'label' => __('Pricing markup set', 'lafactory-lister-for-ebay'),      'missing' => __('Markup', 'lafactory-lister-for-ebay'),       'done' => $markup !== '' && $markup !== 'none', 'weight' => 15, 'tip' => __('Set a markup to ensure profitability', 'lafactory-lister-for-ebay')],
            ['key' => 'shipping',     'label' => __('Shipping configured', 'lafactory-lister-for-ebay'),     'missing' => __('Shipping', 'lafactory-lister-for-ebay'),     'done' => (float)($tpl['shipping_cost'] ?? 0) > 0 || ($tpl['free_shipping'] ?? '') === 'Y' || ($tpl['use_business_policies'] ?? '') === 'Y', 'weight' => 15, 'tip' => __('Set shipping cost or use business policies', 'lafactory-lister-for-ebay')],
            ['key' => 'return',       'label' => __('Return policy defined', 'lafactory-lister-for-ebay'),   'missing' => __('Return policy', 'lafactory-lister-for-ebay'), 'done' => !empty($tpl['return_policy']),       'weight' => 10, 'tip' => __('Listings with returns get more buyer trust', 'lafactory-lister-for-ebay')],
            ['key' => 'condition',    'label' => __('Item condition set', 'lafactory-lister-for-ebay'),      'missing' => __('Condition', 'lafactory-lister-for-ebay'),    'done' => !empty($tpl['condition_id']),        'weight' => 10, 'tip' => __('eBay requires condition for most categories', 'lafactory-lister-for-ebay')],
            ['key' => 'description',  'label' => __('Description template', 'lafactory-lister-for-ebay'),    'missing' => __('Description', 'lafactory-lister-for-ebay'),  'done' => strlen((string)($tpl['description_template'] ?? '')) > 50, 'weight' => 10, 'tip' => __('Add a rich description to improve conversion', 'lafactory-lister-for-ebay')],
        ];
    }

    /**
     * The weighted completeness score of a set of checks, 0 to 100.
     */
    public static function completeness_score(array $checks): int
    {
        $total = 0;
        $earned = 0;
        foreach ($checks as $check) {
            $total += (int)$check['weight'];
            if ($check['done']) {
                $earned += (int)$check['weight'];
            }
        }
        return $total > 0 ? (int)round($earned / $total * 100) : 0;
    }

    /**
     * Clone a template (duplicate it with a new name).
     */
    public static function clone(int $template_id): int
    {
        global $wpdb;
        $source = self::get($template_id);
        if (!$source) return 0;

        unset($source['template_id'], $source['created_at'], $source['updated_at'], $source['deleted_at']);
        $source['name'] = $source['name'] . ' (Copy)';

        LFLISTER_DB::insert(LFLISTER_DB::table('templates'), $source);
        return (int)$wpdb->insert_id;
    }

    /**
     * Bulk status update.
     */
    public static function bulk_update_status(array $ids, string $status): int
    {
        global $wpdb;
        if (empty($ids)) return 0;
        $ids = array_map('intval', $ids);
        return (int)$wpdb->query(
            $wpdb->prepare(
                "UPDATE {$wpdb->prefix}lflister_templates SET status = %s WHERE template_id IN ("
                . implode(',', array_fill(0, count($ids), '%d'))
                . ')',
                array_merge([$status], $ids)
            )
        );
    }

    /**
     * Stop a template and end its live listings.
     *
     * Stopping a template is not only forbidding it to publish tomorrow: it is
     * withdrawing from sale what is online TODAY. The two halves are
     * INSEPARABLE: a "stopped" template must not leave live listings online.
     *
     * auto_relist is forced to 'N' along the way: a stopped template that kept
     * its relist flag would light its listings up again on the next cron if it
     * were resumed by mistake.
     *
     * @param  int  $template_id
     * @param  bool $dry_run true = writes nothing, neither to the database nor to eBay
     * `code` carries the single failure code when every failed listing failed
     * the same way, `remote_error` when they differ, and '' when nothing
     * failed. Callers read it to turn a held mutation lock into HTTP 409
     * instead of LFLISTER_HTTP_UPSTREAM_FAILED.
     *
     * @return array{ok:bool,dry_run:bool,template:array,ended:int,failed:int,listings:array,error:string,code:string}
     */
    public static function stop(int $template_id, bool $dry_run = true): array
    {
        global $wpdb;
        $t0     = microtime(true);
        $report = [
            'ok' => false, 'dry_run' => $dry_run, 'template' => [],
            'ended' => 0, 'failed' => 0, 'listings' => [], 'error' => '', 'code' => '',
        ];

        $tpl = self::get($template_id);
        if (!$tpl) {
            $report['error'] = sprintf(
                /* translators: %d: template ID */
                __('Template #%d does not exist.', 'lafactory-lister-for-ebay'), (int)$template_id);
            return $report;
        }
        $report['template'] = [
            'template_id' => (int)$tpl['template_id'],
            'name'        => (string)$tpl['name'],
            'status'      => (string)$tpl['status'],
        ];

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, ebay_item_id, product_id, ebay_quantity, title
               FROM {$wpdb->prefix}lflister_listings
              WHERE template_id = %d AND status = 'Active' AND ebay_item_id > 0
              ORDER BY id",
            $template_id
        ), ARRAY_A);

        $pids = [];
        foreach ($rows as $r) {
            $pids[] = (int)$r['product_id'];
            $report['listings'][] = [
                'listing_id'    => (int)$r['id'],
                'ebay_item_id'  => (string)$r['ebay_item_id'],
                'product_id'    => (int)$r['product_id'],
                'title'         => (string)$r['title'],
                'ebay_quantity' => (int)$r['ebay_quantity'],
                'action'        => $dry_run ? 'WOULD END' : 'END',
                'result'        => $dry_run ? 'dry-run' : '',
            ];
        }

        if ($dry_run) {
            $report['ok'] = true;
            return $report;
        }

        if ($rows) {
            $failure_codes = [];
            foreach ($rows as $idx => $row) {
                try {
                    $one = LFLISTER_Export::end_listing_by_id((int)$row['id']);
                } catch (\Throwable $e) {
                    $one = [
                        'ok' => false,
                        'code' => 'remote_error',
                        'errors' => [$e->getMessage()],
                    ];
                }
                $line_ok = !empty($one['ok']) && !empty($one['local_ended']);
                $report['listings'][$idx]['result'] = $line_ok ? 'ended' : 'FAILED';
                $report['listings'][$idx]['code'] = (string)($one['code'] ?? '');
                if ($line_ok) {
                    $report['ended']++;
                    continue;
                }
                $report['failed']++;
                $failure_codes[] = (string)($one['code'] ?? 'remote_error');
                foreach ((array)($one['errors'] ?? []) as $message) {
                    $message = trim((string)$message);
                    if ($message !== '') $report['error'] .= ($report['error'] === '' ? '' : ' | ') . $message;
                }
            }
            $failure_codes = array_values(array_unique(array_filter($failure_codes)));
            $report['code'] = count($failure_codes) === 1 ? $failure_codes[0] : ($report['failed'] ? 'remote_error' : '');
        }

        // A template is stopped only when every exact live listing has been
        // confirmed Ended locally. A partial EndItem run leaves it enabled so
        // the remaining live listings are visible and retryable.
        if ($report['failed'] === 0) {
            LFLISTER_DB::update(LFLISTER_DB::table('templates'),
                ['status' => 'D', 'auto_relist' => 'N'],
                ['template_id' => $template_id],
                ['%s', '%s'], ['%d']);
        }
        // Stopping a template means one EndItem per listing at eBay, so the
        // real duration is recorded: a 0 ms Duration would read as a
        // measurement when it is its absence.
        self::log_event('stop_template',
            $report['failed'] ? LFLISTER_Sync::STATUS_WARNING : LFLISTER_Sync::STATUS_OK, sprintf(
            'template #%d "%s" stopped : %d ended, %d failed',
            $template_id, (string)$tpl['name'], $report['ended'], $report['failed']
        ), [
            'duration_ms'     => (int)round((microtime(true) - $t0) * 1000),
            'products_synced' => $report['ended'],
            'started'         => (int)$t0,
        ]);

        $report['ok'] = ($report['failed'] === 0);
        return $report;
    }

    /**
     * The counterpart of stop(): explicitly reactivates a template.
     * Nothing is republished: resuming the sale is one decision, republishing
     * is another.
     */
    public static function resume(int $template_id, bool $dry_run = false): array
    {
        global $wpdb;
        $t0  = microtime(true);
        $tpl = self::get($template_id);
        if (!$tpl) {
            return ['ok' => false, 'dry_run' => $dry_run, 'error' => sprintf(
                /* translators: %d: template ID */
                __('Template #%d does not exist.', 'lafactory-lister-for-ebay'), (int)$template_id)];
        }
        if ($dry_run) {
            return ['ok' => true, 'dry_run' => true, 'was' => (string)$tpl['status'],
                    'template' => ['template_id' => $template_id, 'name' => (string)$tpl['name']],
                    'relisted' => 0, 'note' => 'WOULD SET status=A (no listing is republished)'];
        }
        LFLISTER_DB::update(LFLISTER_DB::table('templates'),
            ['status' => 'A'], ['template_id' => $template_id], ['%s'], ['%d']);
        self::log_event('resume_template', LFLISTER_Sync::STATUS_OK, sprintf(
            'template #%d "%s" resumed (was %s)', $template_id, (string)$tpl['name'], (string)$tpl['status']
        ), ['duration_ms' => (int)round((microtime(true) - $t0) * 1000), 'started' => (int)$t0]);
        return ['ok' => true, 'dry_run' => false, 'was' => (string)$tpl['status'], 'relisted' => 0,
                'template' => ['template_id' => $template_id, 'name' => (string)$tpl['name']]];
    }

    /**
     * One row in lflister_sync_log. Stop and resume are business decisions: they
     * must leave a dated trace, not merely a silent column change.
     *
     * Delegates to LFLISTER_Sync::log_event, the single writer of the log, so a
     * successful stop or resume is never stored in the `errors` column.
     */
    public static function log_event(string $action, string $status, string $message, array $extra = []): void
    {
        LFLISTER_Sync::log_event($action, $status, $message, $extra);
    }

    /**
     * The templates that can be offered in a menu (lightweight list).
     *
     * Trashed templates are excluded. DISABLED templates (status != 'A') are
     * kept in a FILTER, since they still carry live listings and one must be
     * able to find them, but they are MARKED in the label. In an ACTION
     * selector, $include_disabled = false makes them disappear.
     *
     * `label` is the text to display; `name` stays the raw name.
     */
    public static function get_all(bool $include_disabled = true): array
    {
        global $wpdb;
        if ($include_disabled) {
            $rows = $wpdb->get_results(
                "SELECT template_id, name, status FROM {$wpdb->prefix}lflister_templates WHERE deleted_at IS NULL ORDER BY name ASC",
                ARRAY_A
            );
        } else {
            $rows = $wpdb->get_results(
                "SELECT template_id, name, status FROM {$wpdb->prefix}lflister_templates WHERE deleted_at IS NULL AND status = 'A' ORDER BY name ASC",
                ARRAY_A
            );
        }
        $rows = $rows ?: [];
        foreach ($rows as &$row) {
            $label = trim((string)$row['name']);
            if ($label === '') {
                $label = '#' . (int)$row['template_id'];
            }
            if ((string)$row['status'] !== 'A') {
                $label .= ' (' . __('disabled', 'lafactory-lister-for-ebay') . ')';
            }
            $row['label'] = $label;
        }
        unset($row);
        return $rows;
    }

    /**
     * Search WooCommerce products for assignment (AJAX helper).
     */
    public static function search_wc_products(string $query, int $template_id = 0): array
    {
        // The WooCommerce product search covers the title, the content and the
        // SKU, as the field's placeholder promises; a plain `s` search misses
        // the SKU.
        $posts = [];
        if (class_exists('WC_Data_Store')) {
            // WC_Data_Store::__call() forwards to the product data store, which
            // is where search_products() lives.
            /** @var \WC_Product_Data_Store_CPT $store */
            $store = \WC_Data_Store::load('product');
            $posts = array_slice(array_map('intval', (array)$store->search_products($query, '', false, false, 15)), 0, 15);
        }
        if (!$posts) {
            $posts = get_posts([
                's'              => $query,
                'post_type'      => 'product',
                'post_status'    => 'publish',
                'posts_per_page' => 15,
                'fields'         => 'ids',
            ]);
        }
        $results = [];

        foreach ($posts as $post_id) {
            $product = wc_get_product($post_id);
            if (!$product) continue;

            // Skip already assigned.
            // Read from the TABLE. The meta carries only one value, so a
            // product assigned to this template whose meta points at another
            // template would still be offered.
            if ($template_id > 0 && self::is_assigned($post_id, $template_id)) {
                continue;
            }

            $results[] = [
                'id'    => $post_id,
                'name'  => $product->get_name(),
                'sku'   => $product->get_sku(),
                'price' => $product->get_price(),
                'price_text' => html_entity_decode(wp_strip_all_tags(wc_price((float)$product->get_price())), ENT_QUOTES, 'UTF-8'),
                'image' => wp_get_attachment_image_url($product->get_image_id(), 'thumbnail'),
            ];
        }

        return $results;
    }

    /**
     * The template columns a save writes, by kind. sanitize_fields() keeps
     * only these keys, and field_names() hands the same keys to the form
     * handler, which reads nothing else from the request.
     */
    private static function field_lists(): array
    {

        $text_fields = [
            'name', 'status', 'ebay_duration', 'payment_methods', 'shippings',
            'international_shippings', 'return_policy', 'contact_time', 'refund_method',
            'cost_paid_by', 'currency', 'price_markup_type', 'price_rounding',
            'oos_action', 'listing_type', 'postal_code', 'subtitle',
            'title_prefix', 'title_suffix', 'item_location_city', 'item_location_country',
            'qty_mode', 'shipping_type',
            // Shipping exclusions + visitor counter.
            'excluded_locations', 'counter_style',
        ];

        $int_fields = [
            'site_id', 'root_category', 'category', 'root_sec_category', 'sec_category',
            'condition_id', 'dispatch_days', 'max_images', 'store_category_id',
            'store_category2_id', 'shipping_profile_id', 'return_profile_id',
            'payment_profile_id', 'schedule_offset_hours', 'qty_fixed',
            'auto_relist_qty', 'relist_min_stock',
            // Multi-account: the eBay account the template publishes to.
            'account_id',
        ];

        $float_fields = [
            'shipping_cost', 'shipping_cost_additional', 'international_shipping_cost',
            'international_shipping_cost_additional', 'price_markup_value',
            'best_offer_auto_accept', 'best_offer_auto_decline',
            'auction_start_price', 'auction_reserve_price',
            // Tax fields, cast above. Only the keys of these lists reach the
            // UPDATE.
            'sales_tax_pct', 'vat_pct',
        ];

        $yn_fields = [
            'use_as_default', 'free_shipping', 'enable_best_offer', 'auto_relist',
            'private_listing', 'use_business_policies', 'use_variations',
            // AutoPay (immediate payment required).
            'auto_pay',
            // The sync switches normalised above. `$fields` is rebuilt from
            // these lists alone, so a key normalised in `$data` but missing
            // here never reaches the UPDATE.
            'sync_price', 'sync_enabled', 'sync_stock', 'sync_title',
            'b2b_listing', 'use_eps_upload',
        ];

        $text_area_fields = [
            'international_shipping_locations', 'return_policy_descr',
            'condition_description', 'item_specifics', 'description_template',
            'shipping_profile_tiers',
            // compatibility_list, JSON-serialised above.
            'compatibility_list',
        ];

        $lists = [];
        $lists['text'] = $text_fields;
        $lists['int'] = $int_fields;
        $lists['float'] = $float_fields;
        $lists['yn'] = $yn_fields;
        $lists['text_area'] = $text_area_fields;
        return $lists;
    }

    /** Fields stored as post HTML (wp_kses_post), the description templates among them. */
    public static function rich_text_fields(): array
    {
        return self::field_lists()['text_area'];
    }

    /**
     * Every request key save() reads: the columns of field_lists() and the
     * inline template_id.
     *
     * @return string[]
     */
    public static function field_names(): array
    {
        $names = ['template_id'];
        foreach (self::field_lists() as $list) {
            $names = array_merge($names, $list);
        }
        return array_values(array_unique($names));
    }

    /**
     * Sanitize template fields.
     */
    private static function sanitize_fields(array $data): array
    {
        $lists = self::field_lists();
        $text_fields = $lists['text'];
        $int_fields = $lists['int'];
        $float_fields = $lists['float'];
        $yn_fields = $lists['yn'];
        $text_area_fields = $lists['text_area'];

        // Tax, B2B and picture upload fields, normalised before the lists.
        if (isset($data['sales_tax_pct'])) $data['sales_tax_pct'] = (float)$data['sales_tax_pct'];
        if (isset($data['vat_pct']))       $data['vat_pct']       = (float)$data['vat_pct'];
        if (isset($data['b2b_listing']))   $data['b2b_listing']   = in_array($data['b2b_listing'], ['Y','N'], true) ? $data['b2b_listing'] : 'N';
        if (isset($data['use_eps_upload']))$data['use_eps_upload']= in_array($data['use_eps_upload'], ['Y','N'], true) ? $data['use_eps_upload'] : 'N';
        // The flag that authorises realigning published prices. An unticked
        // checkbox arrives absent from the POST, hence the hidden field facing
        // it in the form: without it, unticking never saves anything.
        if (isset($data['sync_price']))    $data['sync_price']    = in_array($data['sync_price'], ['Y','N'], true) ? $data['sync_price'] : 'Y';
        // The three other sync switches, with the same hidden field facing
        // each checkbox.
        if (isset($data['sync_enabled'])) $data['sync_enabled'] = in_array($data['sync_enabled'], ['Y','N'], true) ? $data['sync_enabled'] : 'Y';
        if (isset($data['sync_stock']))   $data['sync_stock']   = in_array($data['sync_stock'],   ['Y','N'], true) ? $data['sync_stock']   : 'Y';
        if (isset($data['sync_title']))   $data['sync_title']   = in_array($data['sync_title'],   ['Y','N'], true) ? $data['sync_title']   : 'N';


        // compatibility_list arrives as array of {Year, Make, Model,
        // Trim, Engine}. Filter empty rows + serialise to JSON, store in
        // text_area-like field. NULL when none.
        if (isset($data['compatibility_list'])) {
            $rows = $data['compatibility_list'];
            if (!is_array($rows)) $rows = [];
            $cleaned = [];
            foreach ($rows as $r) {
                if (!is_array($r)) continue;
                $entry = [];
                foreach (['Year', 'Make', 'Model', 'Trim', 'Engine'] as $k) {
                    $v = sanitize_text_field((string)($r[$k] ?? ''));
                    if ($v !== '') $entry[$k] = $v;
                }
                if (!empty($entry)) $cleaned[] = $entry;
            }
            $data['compatibility_list'] = $cleaned ? wp_json_encode($cleaned) : null;
        }

        $fields = [];

        foreach ($text_fields as $f) {
            if (isset($data[$f])) {
                $fields[$f] = sanitize_text_field($data[$f]);
            }
        }
        foreach ($int_fields as $f) {
            if (isset($data[$f])) {
                $fields[$f] = (int)$data[$f];
            }
        }
        // An emptied "Max Images" field posts '' and casts to 0, which would
        // send every listing without a single picture. The form's own bounds
        // (1 to 24) are the stored ones; empty means the default.
        if (isset($fields['max_images'])) {
            $fields['max_images'] = $fields['max_images'] < 1
                ? (int) LFLISTER_MAX_IMAGES
                : min(24, $fields['max_images']);
        }
        foreach ($float_fields as $f) {
            if (isset($data[$f])) {
                $fields[$f] = (float)$data[$f];
            }
        }
        foreach ($yn_fields as $f) {
            if (isset($data[$f])) {
                $fields[$f] = in_array($data[$f], ['Y', 'N']) ? $data[$f] : 'N';
            }
        }
        foreach ($text_area_fields as $f) {
            if (isset($data[$f])) {
                $fields[$f] = wp_kses_post($data[$f]);
            }
        }
        // A list emptied in the form is NULL above, which isset() skips: it is
        // written as NULL, otherwise the previous fitment list stays and keeps
        // going to eBay.
        if (array_key_exists('compatibility_list', $data) && $data['compatibility_list'] === null) {
            $fields['compatibility_list'] = null;
        }

        return $fields;
    }
}
