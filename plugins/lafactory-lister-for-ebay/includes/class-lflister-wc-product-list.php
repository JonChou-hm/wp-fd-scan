<?php
/**
 * WooCommerce product list integration.
 *
 * - Adds an "eBay" column showing listing status + item id with click-through.
 * - Quick-edit fields: Template selector + Status (Active/Locked).
 * - Bulk actions: "List on eBay" / "End on eBay" / "Change template".
 */

defined('ABSPATH') || exit;

class LFLISTER_WC_Product_List
{
    public static function init(): void
    {
        // Column.
        add_filter('manage_edit-product_columns', [__CLASS__, 'add_column'], 20);
        add_action('manage_product_posts_custom_column', [__CLASS__, 'render_column'], 10, 2);

        // Quick edit.
        add_action('woocommerce_product_quick_edit_end', [__CLASS__, 'quick_edit_fields']);
        add_action('woocommerce_product_quick_edit_save', [__CLASS__, 'quick_edit_save']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_quick_edit_js']);

        // Bulk actions.
        add_filter('bulk_actions-edit-product', [__CLASS__, 'register_bulk_actions']);
        add_filter('handle_bulk_actions-edit-product', [__CLASS__, 'handle_bulk_actions'], 10, 3);
        add_action('admin_notices', [__CLASS__, 'bulk_notice']);
    }

    public static function add_column(array $columns): array
    {
        $new = [];
        foreach ($columns as $key => $label) {
            $new[$key] = $label;
            if ($key === 'product_tag') {
                $new['lflister_ebay'] = __('eBay', 'lafactory-lister-for-ebay');
            }
        }
        if (!isset($new['lflister_ebay'])) {
            $new['lflister_ebay'] = __('eBay', 'lafactory-lister-for-ebay');
        }
        return $new;
    }

    public static function render_column(string $column, int $post_id): void
    {
        if ($column !== 'lflister_ebay') return;
        $listing = LFLISTER_Frontend::get_active_listing($post_id, false);
        if (!$listing) {
            $had_any = self::had_any_listing($post_id);
            echo $had_any
                ? '<span style="color:#999;" title="' . esc_attr__('Previously listed', 'lafactory-lister-for-ebay') . '">&mdash;</span>'
                : '<span style="color:#bbb;">&middot;</span>';
            return;
        }
        $url = !empty($listing['ebay_url'])
            ? $listing['ebay_url']
            : LFLISTER_Export::item_url((string)$listing['ebay_item_id'], (int)($listing['site_id'] ?? 0));
        printf(
            '<a href="%s" target="_blank" rel="noopener" title="%s"><span style="display:inline-block;width:8px;height:8px;border-radius:50%%;background:#0a8a3a;vertical-align:middle;"></span> %s</a>',
            esc_url($url),
            esc_attr__('Open on eBay', 'lafactory-lister-for-ebay'),
            esc_html((string)$listing['ebay_item_id'])
        );
    }

    protected static function had_any_listing(int $product_id): bool
    {
        global $wpdb;
        return (bool)$wpdb->get_var($wpdb->prepare(
            "SELECT 1 FROM {$wpdb->prefix}lflister_listings WHERE product_id = %d LIMIT 1",
            $product_id
        ));
    }

    public static function quick_edit_fields(): void
    {
        $templates = self::get_template_choices();
        ?>
        <br class="clear" />
        <fieldset class="inline-edit-col">
            <div class="inline-edit-col">
                <label class="alignleft">
                    <span class="title"><?php esc_html_e('eBay template', 'lafactory-lister-for-ebay'); ?></span>
                    <select name="_lflister_template_id">
                        <option value=""><?php esc_html_e('- No change -', 'lafactory-lister-for-ebay'); ?></option>
                        <?php foreach ($templates as $tid => $name) : ?>
                            <option value="<?php echo (int)$tid; ?>"><?php echo esc_html($name); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="alignleft" style="margin-left:1em;">
                    <span class="title"><?php esc_html_e('eBay lock', 'lafactory-lister-for-ebay'); ?></span>
                    <select name="_lflister_lock_listing">
                        <option value=""><?php esc_html_e('- No change -', 'lafactory-lister-for-ebay'); ?></option>
                        <option value="1"><?php esc_html_e('Lock listings (no auto-sync)', 'lafactory-lister-for-ebay'); ?></option>
                        <option value="0"><?php esc_html_e('Unlock listings', 'lafactory-lister-for-ebay'); ?></option>
                    </select>
                </label>
            </div>
        </fieldset>
        <?php
        wp_nonce_field('lflister_quick_edit', '_lflister_qe_nonce');
    }

    public static function quick_edit_save($product): void
    {
        if (!current_user_can('edit_products')) return;
        if (empty($_POST['_lflister_qe_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_lflister_qe_nonce'])), 'lflister_quick_edit')) return;

        $product_id = is_object($product) ? (int)$product->get_id() : (int)$product;
        if (!$product_id) return;

        $template_id = isset($_POST['_lflister_template_id']) ? (int)$_POST['_lflister_template_id'] : 0;
        // '' leaves the lock as it is: a quick edit made for the price or the
        // stock must not unlock the listings of the product.
        $lock        = isset($_POST['_lflister_lock_listing']) ? sanitize_key(wp_unslash($_POST['_lflister_lock_listing'])) : '';

        global $wpdb;
        if ($template_id > 0) {
            // Assign template - re-use the same row pattern that AJAX lflister_assign_template uses.
            $existing = $wpdb->get_var($wpdb->prepare(
                "SELECT product_id FROM {$wpdb->prefix}lflister_template_products WHERE product_id = %d AND template_id = %d",
                $product_id, $template_id
            ));
            if (!$existing) {
                $wpdb->insert(LFLISTER_DB::table('template_products'), [
                    'product_id'  => $product_id,
                    'template_id' => $template_id,
                ]);
            }
            // The assignment table is the source of truth: refresh the meta
            // cache so the product page shows the template assigned here.
            LFLISTER_Templates::refresh_product_template_cache($product_id);
        }
        if ($lock === '1' || $lock === '0') {
            $wpdb->update(
                LFLISTER_DB::table('listings'),
                ['locked' => (int)$lock],
                ['product_id' => $product_id, 'status' => 'Active']
            );
        }
    }

    public static function enqueue_quick_edit_js(string $hook): void
    {
        if ($hook !== 'edit.php') return;
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || $screen->post_type !== 'product') return;
        $js = "jQuery(function($){\n"
            . "  var \$wp_inline_edit = inlineEditPost ? inlineEditPost.edit : null;\n"
            . "  if (!\$wp_inline_edit) return;\n"
            . "  inlineEditPost.edit = function(id){\n"
            . "    \$wp_inline_edit.apply(this, arguments);\n"
            . "    var post_id = 0;\n"
            . "    if (typeof(id) === 'object') post_id = parseInt(this.getId(id));\n"
            . "    if (post_id > 0) {\n"
            . "      var row = $('#edit-' + post_id);\n"
            . "      row.find('select[name=\"_lflister_template_id\"]').val('');\n"
            . "      row.find('select[name=\"_lflister_lock_listing\"]').val('');\n"
            . "    }\n"
            . "  };\n"
            . "});";
        wp_add_inline_script('inline-edit-post', $js);
    }

    public static function register_bulk_actions(array $actions): array
    {
        $actions['lflister_list_on_ebay']    = __('eBay: list selected', 'lafactory-lister-for-ebay');
        $actions['lflister_end_on_ebay']     = __('eBay: end listings', 'lafactory-lister-for-ebay');

        // One entry per template, grouped: the merchant picks the template the
        // products are attached to. WordPress escapes the group label but
        // prints the option labels as they are, so each one is escaped here.
        $templates = self::get_template_choices();
        if ($templates) {
            $group = [];
            foreach ($templates as $tid => $tname) {
                $group["lflister_assign_template_{$tid}"] = sprintf(
                    /* translators: %s: listing template name */
                    __('Assign the template %s', 'lafactory-lister-for-ebay'), esc_html($tname));
            }
            $actions[__('eBay: assign a template', 'lafactory-lister-for-ebay')] = $group;
        }

        // Revise / End / Relist actions are split PER MARKETPLACE. We only
        // generate the actions relevant to each site (Revise/End if that site has
        // Active listings, Relist if it has Ended ones), so a menu never offers a
        // gesture that has no target.
        foreach (self::get_sites_with_listings() as $row) {
            $sid  = (int)$row['site_id'];
            $name = self::site_name($sid);
            if (!empty($row['has_active'])) {
                $actions["lflister_revise_site_{$sid}"] = sprintf(
                    /* translators: %s: eBay marketplace name */
                    __('eBay: revise on %s', 'lafactory-lister-for-ebay'), esc_html($name));
                $actions["lflister_end_site_{$sid}"] = sprintf(
                    /* translators: %s: eBay marketplace name */
                    __('eBay: end on %s', 'lafactory-lister-for-ebay'), esc_html($name));
            }
            if (!empty($row['has_ended'])) {
                $actions["lflister_relist_site_{$sid}"] = sprintf(
                    /* translators: %s: eBay marketplace name */
                    __('eBay: relist on %s', 'lafactory-lister-for-ebay'), esc_html($name));
            }
        }
        return $actions;
    }

    /**
     * Sites that currently have Active and/or Ended listings, with per-status
     * flags.
     *
     * @return array<int,array{site_id:int,has_active:int,has_ended:int}>
     */
    protected static function get_sites_with_listings(): array
    {
        global $wpdb;
        // The site is resolved on 3 levels. A listing imported by the sync
        // carries template_id=0 and site_id NULL (the Site is not in
        // GetMyeBaySelling), but the product is attached to a primary template
        // that knows its site (postmeta _lflister_template_id). COALESCE row site
        // -> template of the row -> primary template of the product keeps those
        // listings in the site list.
        $rows = $wpdb->get_results(
            "SELECT COALESCE(l.site_id, t.site_id, pt.site_id) AS site_id, MAX(IF(l.status='Active',1,0)) AS has_active, MAX(IF(l.status='Ended',1,0)) AS has_ended FROM {$wpdb->prefix}lflister_listings l LEFT JOIN {$wpdb->prefix}lflister_templates t ON t.template_id = l.template_id LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = l.product_id AND pm.meta_key = '_lflister_template_id' LEFT JOIN {$wpdb->prefix}lflister_templates pt ON pt.template_id = CAST(pm.meta_value AS UNSIGNED) WHERE l.status IN ('Active','Ended') AND COALESCE(l.site_id, t.site_id, pt.site_id) IS NOT NULL GROUP BY COALESCE(l.site_id, t.site_id, pt.site_id) ORDER BY site_id ASC",
            ARRAY_A
        );
        return $rows ?: [];
    }

    protected static function site_name(int $site_id): string
    {
        global $wpdb;
        $name  = $wpdb->get_var($wpdb->prepare(
            "SELECT site FROM {$wpdb->prefix}lflister_sites WHERE site_id = %d", $site_id));
        if ($name) {
            return (string)$name;
        }
        $fallback = [
            0 => 'US', 2 => 'Canada', 3 => 'UK', 15 => 'Australia', 16 => 'Austria',
            23 => 'Belgium (FR)', 71 => 'France', 77 => 'Germany', 100 => 'eBay Motors',
            101 => 'Italy', 123 => 'Belgium (NL)', 146 => 'Netherlands', 186 => 'Spain',
            193 => 'Switzerland', 201 => 'Hong Kong', 203 => 'India', 205 => 'Ireland',
            207 => 'Malaysia', 210 => 'Canada (FR)', 211 => 'Philippines', 212 => 'Poland',
            216 => 'Singapore',
        ];
        return $fallback[$site_id] ?? ('site ' . $site_id);
    }

    public static function handle_bulk_actions(string $redirect, string $action, array $post_ids): string
    {
        if (!current_user_can('manage_woocommerce')) return $redirect;
        $is_per_site = (bool)preg_match('/^lflister_(revise|end|relist)_site_(\d+)$/', $action, $site_m);
        $is_assign   = (bool)preg_match('/^lflister_assign_template_(\d+)$/', $action, $assign_m);
        if (!$is_per_site && !$is_assign
            && !in_array($action, ['lflister_list_on_ebay', 'lflister_end_on_ebay'], true)) {
            return $redirect;
        }
        $count = 0;
        $refusals = [];

        // Revise / End / Relist are scoped to ONE marketplace. We only touch the
        // listings of the product whose template carries this site_id (status
        // Active for revise/end, Ended for relist), then we delegate to
        // LFLISTER_Export (export_products = revise/relist smart, end_products = end).
        if ($is_per_site) {
            $op  = $site_m[1];
            $sid = (int)$site_m[2];
            $need_status = ($op === 'relist') ? 'Ended' : 'Active';
            global $wpdb;
            foreach ($post_ids as $pid) {
                // The site is resolved on the same 3 levels as the menu that
                // offers this action (get_sites_with_listings): the listing's
                // own, its template's, the product's primary template's. A
                // listing imported without a template (template_id 0) is
                // reached too.
                $site_rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT l.id, l.template_id FROM {$wpdb->prefix}lflister_listings l LEFT JOIN {$wpdb->prefix}lflister_templates t ON t.template_id = l.template_id LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = l.product_id AND pm.meta_key = '_lflister_template_id' LEFT JOIN {$wpdb->prefix}lflister_templates pt ON pt.template_id = CAST(pm.meta_value AS UNSIGNED) WHERE l.product_id = %d AND COALESCE(l.site_id, t.site_id, pt.site_id) = %d AND l.status = %s",
                    (int)$pid, $sid, $need_status
                ), ARRAY_A) ?: [];
                if ($op === 'end') {
                    $count += self::end_listing_rows(array_column($site_rows, 'id'), $refusals);
                    continue;
                }
                foreach (array_unique(array_map('intval', array_column($site_rows, 'template_id'))) as $tid) {
                    if ($tid <= 0) {
                        $refusals[] = sprintf(
                            /* translators: %d: WooCommerce product ID */
                            __('Product #%d: its listing on this marketplace has no template, so it cannot be revised or relisted from here. Attach it to a template first.', 'lafactory-lister-for-ebay'),
                            (int)$pid
                        );
                        continue;
                    }
                    // revise (Active) or relist (Ended): export_products picks the right call.
                    $template = self::get_template_row($tid);
                    if ($template && class_exists('LFLISTER_Export')) {
                        // A WooCommerce list action is a human click, so the
                        // origin is explicit. The counter only increments
                        // when the publication gate let the call through, so
                        // the notice never reports revisions that did not
                        // happen.
                        $res = LFLISTER_Export::export_products($template, [(int)$pid], ['origin' => 'manual']);
                        if (!empty($res['success'])) $count++;
                        $refusals = array_merge($refusals, self::refusal_messages($res));
                    }
                }
            }
            $param = ($op === 'end') ? 'lflister_bulk_ended' : (($op === 'relist') ? 'lflister_bulk_relisted' : 'lflister_bulk_revised');
            self::remember_result($param, $count);
            self::remember_refusals($refusals);
            if ($count === 0) {
                // No listing in the right status on THIS marketplace. Rather than
                // a green and mute "0 product(s)", we say on which OTHER
                // marketplaces the selected products actually are in that status,
                // so the notice can be acted on.
                $others = self::other_sites_for($post_ids, $need_status, $sid);
                if (!empty($others)) {
                    self::remember_result('lflister_bulk_othersites', implode(', ', $others));
                }
            }
            return $redirect;
        }

        if ($action === 'lflister_list_on_ebay') {
            // Each product is published on the template(s) it is assigned
            // to, with their marketplace, account, currency and markup;
            // never on whichever template sorts first. A product assigned to
            // none is refused and named.
            global $wpdb;
            $choices = self::get_template_choices();
            $by_template = [];
            foreach ($post_ids as $pid) {
                $assigned = array_map('intval', (array)$wpdb->get_col($wpdb->prepare(
                    "SELECT template_id FROM {$wpdb->prefix}lflister_template_products WHERE product_id = %d",
                    (int)$pid
                )));
                $assigned = array_values(array_filter($assigned, static function (int $tid) use ($choices): bool {
                    return isset($choices[$tid]);
                }));
                if (!$assigned) {
                    $refusals[] = sprintf(
                        /* translators: %d: WooCommerce product ID */
                        __('Product #%d is assigned to no template. Assign one with the bulk action "eBay: assign a template", then list it.', 'lafactory-lister-for-ebay'),
                        (int)$pid
                    );
                    continue;
                }
                foreach ($assigned as $tid) {
                    $by_template[$tid][] = (int)$pid;
                }
            }
            foreach ($by_template as $tid => $template_pids) {
                $template = self::get_template_row((int)$tid);
                if (!$template || !class_exists('LFLISTER_Export')) {
                    continue;
                }
                // Explicit origin, and the count comes from the real result
                // rather than count($post_ids): a stopped template or an
                // out-of-stock product sends nothing.
                $res = LFLISTER_Export::export_products($template, $template_pids, ['origin' => 'manual']);
                $count += (int)($res['success'] ?? 0);
                $refusals = array_merge($refusals, self::refusal_messages($res));
            }
            self::remember_result('lflister_bulk_listed', $count);
            self::remember_refusals($refusals);
        } elseif ($action === 'lflister_end_on_ebay') {
            global $wpdb;
            foreach ($post_ids as $pid) {
                // Every live listing of the product, by its own id: a listing
                // without a template (template_id 0) is ended too.
                $listing_ids = $wpdb->get_col($wpdb->prepare(
                    "SELECT id FROM {$wpdb->prefix}lflister_listings WHERE product_id = %d AND status = %s",
                    (int)$pid, 'Active'
                ));
                $count += self::end_listing_rows((array)$listing_ids, $refusals);
            }
            self::remember_result('lflister_bulk_ended', $count);
            self::remember_refusals($refusals);
        } elseif ($is_assign) {
            // Only a template that still exists and is not in the trash.
            $template_id = (int)$assign_m[1];
            if (isset(self::get_template_choices()[$template_id])) {
                global $wpdb;
                foreach ($post_ids as $pid) {
                    $existing = $wpdb->get_var($wpdb->prepare(
                        "SELECT product_id FROM {$wpdb->prefix}lflister_template_products WHERE product_id = %d AND template_id = %d",
                        (int)$pid, $template_id
                    ));
                    if (!$existing) {
                        $wpdb->insert(LFLISTER_DB::table('template_products'), [
                            'product_id'  => (int)$pid,
                            'template_id' => $template_id,
                        ]);
                        $count++;
                        // Same as the quick edit: the product page reads the
                        // template from this cache.
                        LFLISTER_Templates::refresh_product_template_cache((int)$pid);
                    }
                }
            }
            self::remember_result('lflister_bulk_template', $count);
        }
        return $redirect;
    }

    /**
     * Parks the outcome of a bulk action for the current user. The product
     * list reads it once, on the page the bulk action redirects to.
     *
     * @param int|string $value
     */
    private static function remember_result(string $key, $value): void
    {
        $result_key = 'lflister_bulk_result_' . get_current_user_id();
        $result = get_transient($result_key);
        $result = is_array($result) ? $result : [];
        $result[$key] = $value;
        set_transient($result_key, $result, 5 * MINUTE_IN_SECONDS);
    }

    public static function bulk_notice(): void
    {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || $screen->base !== 'edit' || $screen->post_type !== 'product') {
            return;
        }
        $params = ['lflister_bulk_listed', 'lflister_bulk_ended', 'lflister_bulk_revised', 'lflister_bulk_relisted', 'lflister_bulk_template'];
        $result_key = 'lflister_bulk_result_' . get_current_user_id();
        $result = get_transient($result_key);
        if (!is_array($result) || !$result) {
            return;
        }
        delete_transient($result_key);
        $refusal_key = 'lflister_bulk_refusals_' . get_current_user_id();
        $refusals = get_transient($refusal_key);
        $refusals = is_array($refusals) ? $refusals : [];
        if ($refusals) {
            delete_transient($refusal_key);
        }
        foreach ($params as $param) {
            if (!isset($result[$param])) {
                continue;
            }
            $n = (int)$result[$param];
            if ($refusals && $param !== 'lflister_bulk_template') {
                echo '<div class="notice notice-error is-dismissible"><p>'
                    . esc_html__('eBay refused part of this action:', 'lafactory-lister-for-ebay')
                    . '</p><ul style="list-style:disc;margin-left:20px;">';
                foreach ($refusals as $refusal) {
                    echo '<li>' . esc_html($refusal) . '</li>';
                }
                echo '</ul></div>';
                if ($n === 0) {
                    continue;
                }
            }
            // Zero product processed by an eBay action = actionable feedback,
            // never a green "0 product(s)" that looks like a success.
            // lflister_bulk_template stays neutral (0 = already assigned, not
            // an error).
            if ($n === 0 && $param !== 'lflister_bulk_template') {
                $others = (string)($result['lflister_bulk_othersites'] ?? '');
                // Plain text here, escaped once when echoed below.
                $msg = __('No matching eBay listing found for the selected product(s).', 'lafactory-lister-for-ebay');
                if ($others !== '') {
                    $msg .= ' ' . sprintf(
                        /* translators: %s: comma-separated eBay marketplace names */
                        __('They are currently on: %s. Use the matching marketplace action.', 'lafactory-lister-for-ebay'),
                        $others
                    );
                }
                echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html($msg) . '</p></div>';
                continue;
            }
            echo '<div class="updated notice is-dismissible"><p>' . esc_html(self::bulk_done_message($param, $n)) . '</p></div>';
        }
    }

    /** The sentence of a bulk action that went through, whole for the translators. */
    private static function bulk_done_message(string $param, int $n): string
    {
        switch ($param) {
            case 'lflister_bulk_listed':
                /* translators: %d: number of products */
                return sprintf(_n('%d product listed on eBay.', '%d products listed on eBay.', $n, 'lafactory-lister-for-ebay'), $n);
            case 'lflister_bulk_ended':
                /* translators: %d: number of products */
                return sprintf(_n('%d product ended on eBay.', '%d products ended on eBay.', $n, 'lafactory-lister-for-ebay'), $n);
            case 'lflister_bulk_revised':
                /* translators: %d: number of products */
                return sprintf(_n('%d product revised on eBay.', '%d products revised on eBay.', $n, 'lafactory-lister-for-ebay'), $n);
            case 'lflister_bulk_relisted':
                /* translators: %d: number of products */
                return sprintf(_n('%d product relisted on eBay.', '%d products relisted on eBay.', $n, 'lafactory-lister-for-ebay'), $n);
            default:
                /* translators: %d: number of products */
                return sprintf(_n('%d product assigned to the template.', '%d products assigned to the template.', $n, 'lafactory-lister-for-ebay'), $n);
        }
    }

    /**
     * End listing rows by their own id, so a listing without a template is
     * ended like any other. Returns how many eBay confirmed; the reasons of
     * a refusal are collected for the admin notice, never counted as a
     * success.
     *
     * @param array<int,int|string> $listing_ids
     */
    private static function end_listing_rows(array $listing_ids, array &$refusals): int
    {
        $ended = 0;
        foreach ($listing_ids as $listing_id) {
            try {
                $res = LFLISTER_Export::end_listing_by_id((int)$listing_id);
            } catch (\Throwable $e) {
                $refusals[] = $e->getMessage();
                continue;
            }
            if (!empty($res['ok'])) {
                $ended++;
            }
            $refusals = array_merge($refusals, array_map('strval', (array)($res['errors'] ?? [])));
        }
        return $ended;
    }

    /**
     * eBay's refusals and the publication gate's messages of an export result.
     *
     * @return string[]
     */
    private static function refusal_messages($res): array
    {
        if (!is_array($res)) {
            return [];
        }
        $messages = array_map('strval', (array)($res['errors'] ?? []));
        foreach ((array)($res['refused'] ?? []) as $refused) {
            if (!empty($refused['message'])) {
                $messages[] = (string)$refused['message'];
            }
        }
        return $messages;
    }

    /**
     * Keep up to three reasons for the notice shown after the redirect.
     *
     * @param string[] $refusals
     */
    private static function remember_refusals(array $refusals): void
    {
        $refusals = array_values(array_unique(array_filter(array_map('trim', $refusals))));
        if ($refusals) {
            set_transient('lflister_bulk_refusals_' . get_current_user_id(), array_slice($refusals, 0, 3), 5 * MINUTE_IN_SECONDS);
        }
    }

    /**
     * Marketplaces (names) where the given products have listings in $status,
     * excluding $exclude_sid. This is the site-agnostic "where ARE they" lookup
     * that makes the zero-match notice actionable.
     *
     * @param array<int,int|string> $post_ids
     * @return array<int,string>
     */
    protected static function other_sites_for(array $post_ids, string $status, int $exclude_sid): array
    {
        if (empty($post_ids)) {
            return [];
        }
        global $wpdb;
        $args = array_map('intval', array_values($post_ids));
        $args[] = $status;
        // Same 3-level site as get_sites_with_listings().
        $sids = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT COALESCE(l.site_id, t.site_id, pt.site_id) AS sid FROM {$wpdb->prefix}lflister_listings l LEFT JOIN {$wpdb->prefix}lflister_templates t ON t.template_id = l.template_id LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = l.product_id AND pm.meta_key = '_lflister_template_id' LEFT JOIN {$wpdb->prefix}lflister_templates pt ON pt.template_id = CAST(pm.meta_value AS UNSIGNED) WHERE l.product_id IN (" . implode(',', array_fill(0, count($post_ids), '%d')) . ") AND l.status = %s AND COALESCE(l.site_id, t.site_id, pt.site_id) IS NOT NULL",
            $args
        ));
        $names = [];
        foreach ($sids as $s) {
            $s = (int)$s;
            if ($s === $exclude_sid) {
                continue;
            }
            $names[self::site_name($s)] = true;
        }
        return array_keys($names);
    }

    protected static function get_template_choices(): array
    {
        global $wpdb;
        $rows = $wpdb->get_results(
            "SELECT template_id, name FROM {$wpdb->prefix}lflister_templates WHERE deleted_at IS NULL ORDER BY name ASC LIMIT 200",
            ARRAY_A
        );
        $out = [];
        foreach ($rows ?: [] as $r) {
            $out[(int)$r['template_id']] = (string)$r['name'];
        }
        return $out;
    }

    protected static function get_template_row(int $template_id): ?array
    {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}lflister_templates WHERE template_id = %d",
            $template_id
        ), ARRAY_A);
        return $row ?: null;
    }
}
