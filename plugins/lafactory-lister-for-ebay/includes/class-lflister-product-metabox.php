<?php
/**
 * Metabox showing the eBay item id history on the WC product edit screen.
 * Read-only, written by LFLISTER_Export::append_item_history on every successful
 * relist.
 */

defined('ABSPATH') || exit;

class LFLISTER_Product_Metabox
{
    // The 5 axes below (Year, Make, Model, Trim,
    // Engine) are the fixed enum of eBay's ItemCompatibilityList XML schema.
    // They are not user data, and match the axes of the
    // LFLISTER_Export::build_item_xml ItemCompatibilityList loop.
    private const COMPAT_AXES = ['Year', 'Make', 'Model', 'Trim', 'Engine'];

    public static function init(): void
    {
        add_action('add_meta_boxes', [__CLASS__, 'register']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_assets']);
        add_action('admin_notices', [__CLASS__, 'render_selection_error']);
        // Save the per-product compatibility override.
        add_action('save_post_product', [__CLASS__, 'save_compatibility'], 10, 1);
        // Save the multi-template assignment made from the product screen.
        add_action('save_post_product', [__CLASS__, 'save_templates'], 10, 1);
    }

    /**
     * Keep the product editor functional without loading the full plugin UI.
     */
    public static function enqueue_assets(string $hook): void
    {
        if (!in_array($hook, ['post.php', 'post-new.php'], true)) {
            return;
        }
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || (string)$screen->post_type !== 'product') {
            return;
        }

        wp_enqueue_script(
            'lflister-product-metabox',
            LFLISTER_URL . 'assets/js/product-metabox.js',
            ['jquery'],
            LFLISTER_VERSION,
            true
        );
        wp_localize_script('lflister-product-metabox', 'lflisterProductMetabox', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce('lflister_nonce'),
            'i18n'     => [
                'syncing'     => __('Syncing...', 'lafactory-lister-for-ebay'),
                'sync_failed' => __('The sync did not run. Nothing was changed on eBay.', 'lafactory-lister-for-ebay'),
                'partial'     => __('The stock push was only partly completed.', 'lafactory-lister-for-ebay'),
            ],
        ]);
    }

    /**
     * Records the multi-template assignment.
     *
     * Writes the table through LFLISTER_Templates (the source of truth), never the
     * metas: those are recomputed by refresh_product_template_cache(), which is
     * the only write point of the cache.
     *
     * The hidden `lflister_templates_form` field is indispensable: without it, any
     * product save coming from elsewhere (import, REST, bulk action, autosave)
     * would read as "no template ticked" and could silently detach the product.
     */
    public static function save_templates(int $post_id): void
    {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
        if (empty($_POST['lflister_templates_form'])) return;
        if (!current_user_can('edit_post', $post_id)) return;
        $nonce = isset($_POST['lflister_templates_nonce']) ? sanitize_text_field(wp_unslash($_POST['lflister_templates_nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'lflister_save_templates_' . $post_id)) return;

        // Explicit removals first: detaching then reattaching within the same
        // save must let the attachment win.
        try {
            $drop = LFLISTER_Sync::strict_positive_ids(
                map_deep(wp_unslash($_POST['lflister_unassign_template_ids'] ?? []), 'sanitize_text_field')
            );
        } catch (\UnexpectedValueException $e) {
            set_transient(
                'lflister_template_selection_error_' . get_current_user_id(),
                $e->getMessage(),
                60
            );
            return;
        }
        foreach ($drop as $tid) {
            LFLISTER_Templates::unassign_product($post_id, $tid);
        }

        $add = absint($_POST['lflister_add_template_id'] ?? 0);
        if ($add > 0) {
            LFLISTER_Templates::assign_products($add, [$post_id]);
        }

        // The primary chosen by the operator. It is only honoured if it is
        // still assigned and alive: refresh_product_template_cache() takes
        // care of that, this only proposes it.
        $prefer = absint($_POST['lflister_primary_template_id'] ?? 0);
        LFLISTER_Templates::refresh_product_template_cache($post_id, $prefer);
    }

    public static function render_selection_error(): void
    {
        $key = 'lflister_template_selection_error_' . get_current_user_id();
        $message = (string)get_transient($key);
        if ($message === '') {
            return;
        }
        delete_transient($key);
        echo '<div class="notice notice-error"><p>' . esc_html($message) . '</p></div>';
    }

    public static function register(): void
    {
        add_meta_box(
            'lflister_item_history',
            __('eBay listing history', 'lafactory-lister-for-ebay'),
            [__CLASS__, 'render'],
            'product',
            'side',
            'low'
        );
        // Per-product Compatibility (Motors fitment) override. Empty rows
        // here = fall back to the template-level list.
        add_meta_box(
            'lflister_compatibility',
            __('eBay Part Compatibility', 'lafactory-lister-for-ebay'),
            [__CLASS__, 'render_compatibility'],
            'product',
            'normal',
            'low'
        );
    }


    public static function render_compatibility(\WP_Post $post): void
    {
        $list_json = (string)get_post_meta((int)$post->ID, '_lflister_compatibility_list', true);
        $rows = $list_json !== '' ? json_decode($list_json, true) : [];
        if (!is_array($rows)) $rows = [];
        wp_nonce_field('lflister_save_compatibility_' . (int)$post->ID, 'lflister_compat_nonce');
        echo '<p style="color:#666;margin:0 0 8px;">'
            . esc_html__('Per-product fitment list. Overrides the template-level Compatibility List when at least one row is filled. Leave empty to inherit the template.', 'lafactory-lister-for-ebay')
            . '</p>';
        echo '<table class="widefat" id="lflister-compat-table" style="background:#fff;">';
        echo '<thead><tr>';
        foreach (self::COMPAT_AXES as $axis) {
            // The five axes are the fixed enum of eBay's ItemCompatibilityList
            // schema, not our wording: they travel to eBay exactly as written
            // and a translated header would describe a different field.
            echo '<th style="padding:6px 8px;">' . esc_html($axis) . '</th>';
        }
        echo '<th style="width:30px;"></th></tr></thead><tbody>';
        if (empty($rows)) $rows = [array_fill_keys(self::COMPAT_AXES, '')];
        foreach ($rows as $i => $r) {
            echo '<tr>';
            foreach (self::COMPAT_AXES as $axis) {
                echo '<td style="padding:4px;"><input type="text" name="lflister_compat[' . (int)$i . '][' . esc_attr($axis) . ']" value="' . esc_attr((string)($r[$axis] ?? '')) . '" style="width:100%;" /></td>';
            }
            echo '<td style="padding:4px;text-align:center;"><a href="#" class="lflister-compat-del" title="' . esc_attr__('Remove', 'lafactory-lister-for-ebay') . '">&times;</a></td>';
            echo '</tr>';
        }
        echo '</tbody></table>';
        echo '<p><button type="button" class="button" id="lflister-compat-add">' . esc_html__('Add row', 'lafactory-lister-for-ebay') . '</button></p>';
        ?>
        <?php lflister_view_script('product-metabox-1'); ?>
        <?php
    }

    public static function save_compatibility(int $post_id): void
    {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
        if (!current_user_can('edit_post', $post_id)) return;
        $nonce = sanitize_text_field(wp_unslash($_POST['lflister_compat_nonce'] ?? ''));
        if (!wp_verify_nonce($nonce, 'lflister_save_compatibility_' . $post_id)) return;

        $raw = map_deep(wp_unslash($_POST['lflister_compat'] ?? []), 'sanitize_text_field');
        if (!is_array($raw)) {
            delete_post_meta($post_id, '_lflister_compatibility_list');
            return;
        }
        $cleaned = [];
        foreach ($raw as $row) {
            if (!is_array($row)) continue;
            $entry = [];
            foreach (self::COMPAT_AXES as $axis) {
                $v = sanitize_text_field((string)($row[$axis] ?? ''));
                if ($v !== '') $entry[$axis] = $v;
            }
            if (!empty($entry)) $cleaned[] = $entry;
        }
        if (empty($cleaned)) {
            delete_post_meta($post_id, '_lflister_compatibility_list');
        } else {
            update_post_meta($post_id, '_lflister_compatibility_list', wp_json_encode($cleaned));
        }
    }

    public static function render(\WP_Post $post): void
    {
        $product_id = (int)$post->ID;
        global $wpdb;

        // All the templates of the product, read from the assignment table,
        // not from the single-valued `_lflister_template_id` post meta: a product
        // sold on two marketplaces has two templates.
        // The block is editable because the primary template decides the
        // target of the Publish / Revise / End actions: the operator can
        // designate the primary and detach one template in particular.
        $assigned = LFLISTER_Templates::get_for_product($product_id);
        $primary  = (int)get_post_meta($product_id, '_lflister_template_id', true);

        wp_nonce_field('lflister_save_templates_' . $product_id, 'lflister_templates_nonce');
        echo '<input type="hidden" name="lflister_templates_form" value="1" />';

        echo '<p style="margin:0 0 8px;">';
        echo '<strong>' . esc_html__('eBay templates', 'lafactory-lister-for-ebay') . '</strong><br/>';
        if (empty($assigned)) {
            echo '<span style="color:#777;">' . esc_html__('No template assigned.', 'lafactory-lister-for-ebay') . '</span>';
        } else {
            echo '<table style="width:100%;border-collapse:collapse;font-size:12px;margin-top:4px;">';
            echo '<tr style="text-align:left;color:#666;">'
                . '<th style="padding:2px 4px;">' . esc_html__('Primary', 'lafactory-lister-for-ebay') . '</th>'
                . '<th style="padding:2px 4px;">' . esc_html__('Template', 'lafactory-lister-for-ebay') . '</th>'
                . '<th style="padding:2px 4px;">' . esc_html__('Detach', 'lafactory-lister-for-ebay') . '</th></tr>';
            foreach ($assigned as $tpl) {
                $tid     = (int)$tpl['template_id'];
                $trashed = !empty($tpl['deleted_at']);
                $stopped = ($tpl['status'] ?? 'A') !== 'A';
                $note = $trashed
                    ? __('trashed', 'lafactory-lister-for-ebay')
                    : ($stopped ? __('stopped', 'lafactory-lister-for-ebay') : '');
                echo '<tr style="border-top:1px solid #eee;">';
                // A trashed template cannot be the primary: the radio button
                // is disabled rather than absent, so the reason stays readable
                // next to the "(trashed)" label.
                printf(
                    '<td style="padding:2px 4px;"><input type="radio" name="lflister_primary_template_id" value="%d"%s%s /></td>',
                    (int)$tid,
                    checked($primary, $tid, false),
                    $trashed ? ' disabled="disabled"' : ''
                );
                printf(
                    '<td style="padding:2px 4px;"><a href="%s"><code>#%d</code> %s</a>%s</td>',
                    esc_url(admin_url('admin.php?page=lflister-templates&action=edit&id=' . $tid)),
                    (int)$tid,
                    esc_html((string)$tpl['name']),
                    $note !== '' ? ' <span style="color:#b32d2e;font-size:11px;">(' . esc_html($note) . ')</span>' : ''
                );
                printf(
                    '<td style="padding:2px 4px;"><input type="checkbox" name="lflister_unassign_template_ids[]" value="%d" /></td>',
                    (int)$tid
                );
                echo '</tr>';
            }
            echo '</table>';
            echo '<small style="color:#777;">'
                . esc_html__('Detaching only breaks the local link. The eBay listing stays online until you End it.', 'lafactory-lister-for-ebay')
                . '</small>';
        }

        // Additive: choosing a template never erases the others.
        $available = LFLISTER_Templates::get_list(['per_page' => 200]);
        $already   = array_map(static function ($t) { return (int)$t['template_id']; }, $assigned);
        echo '<br/><label style="display:block;margin-top:8px;font-weight:600;">'
            . esc_html__('Add to a template', 'lafactory-lister-for-ebay') . '</label>';
        echo '<select name="lflister_add_template_id" style="width:100%;"><option value="0">&mdash;</option>';
        foreach (($available['items'] ?? []) as $t) {
            $tid = (int)$t['template_id'];
            if (in_array($tid, $already, true)) continue;
            printf('<option value="%d">#%d %s</option>', (int)$tid, (int)$tid, esc_html((string)$t['name']));
        }
        echo '</select>';
        echo '<small style="color:#777;">'
            . esc_html__('A product sold on several marketplaces has one template per marketplace.', 'lafactory-lister-for-ebay')
            . '</small>';
        echo '</p>';

        // What has not reached eBay yet. Saving this product pushes nothing
        // right away, the update is scheduled for the next sync pass, so the
        // screen says so. The computation goes through
        // LFLISTER_Sync::pending_stock_push(), the same arbiter as the sync: a
        // template capped at 1 on a stock of 100 never appears here, by
        // design.
        $pending = class_exists('LFLISTER_Sync') ? LFLISTER_Sync::pending_stock_push($product_id) : [];
        if (!empty($pending)) {
            echo '<div style="border-left:3px solid #dba617;background:#fcf9e8;padding:8px 10px;margin:0 0 10px;">';
            echo '<p style="margin:0 0 6px;">' . esc_html(sprintf(
                /* translators: %d: number of eBay listings still carrying the old quantity */
                _n(
                    'Stock changed: %d eBay listing still carries the previous quantity. It will be updated at the next scheduled sync.',
                    'Stock changed: %d eBay listings still carry the previous quantity. They will be updated at the next scheduled sync.',
                    count($pending),
                    'lafactory-lister-for-ebay'
                ),
                count($pending)
            )) . '</p>';
            echo '<table style="width:100%;border-collapse:collapse;font-size:12px;margin:0 0 8px;">';
            echo '<tr style="text-align:left;color:#666;">'
                . '<th style="padding:2px 4px;">' . esc_html__('Item ID', 'lafactory-lister-for-ebay') . '</th>'
                . '<th style="padding:2px 4px;">' . esc_html__('Quantity', 'lafactory-lister-for-ebay') . '</th></tr>';
            foreach ($pending as $p) {
                printf(
                    '<tr style="border-top:1px solid #eee;"><td style="padding:2px 4px;"><code>%s</code></td>'
                    . '<td style="padding:2px 4px;">%d &rarr; <strong>%d</strong></td></tr>',
                    esc_html($p['ebay_item_id']),
                    (int)$p['current'],
                    (int)$p['expected']
                );
            }
            echo '</table>';
            printf(
                '<button type="button" class="button lflister-push-stock-now" data-product-id="%d">%s</button>',
                (int)$product_id,
                esc_html__('Push quantities to eBay now', 'lafactory-lister-for-ebay')
            );
            echo '</div>';
        }

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT ebay_item_id, status, listing_start, listing_end, site_id, item_id_history
               FROM {$wpdb->prefix}lflister_listings
              WHERE product_id = %d
              ORDER BY id DESC LIMIT 5",
            $product_id
        ), ARRAY_A);
        if (empty($rows)) {
            echo '<p style="color:#777;">' . esc_html__('No eBay listing recorded yet.', 'lafactory-lister-for-ebay') . '</p>';
            return;
        }
        echo '<ul style="margin:0;padding:0;list-style:none;">';
        foreach ($rows as $r) {
            $url = LFLISTER_Export::item_url((string)$r['ebay_item_id'], (int)($r['site_id'] ?? 0));
            $status_color = $r['status'] === 'Active' ? '#0a8a3a' : '#888';
            echo '<li style="border-bottom:1px solid #eee;padding:6px 0;">';
            echo '<a href="' . esc_url($url) . '" target="_blank" rel="noopener"><code>' . esc_html($r['ebay_item_id']) . '</code></a> ';
            echo '<span style="color:' . esc_attr($status_color) . ';font-weight:600;">' . esc_html($r['status']) . '</span>';
            if (!empty($r['listing_start'])) {
                echo '<br/><small style="color:#888;">' . esc_html(wp_date('Y-m-d', (int)$r['listing_start'])) . '</small>';
            }
            // Display the end date. An Active listing whose end date has
            // passed is flagged as expired.
            $lend = (int)($r['listing_end'] ?? 0);
            if ($lend > 0) {
                $expired = ($r['status'] === 'Active' && $lend < time());
                printf(
                    '<br/><small style="color:%s;">%s %s%s</small>',
                    $expired ? '#b32d2e' : '#888',
                    esc_html__('Ends', 'lafactory-lister-for-ebay'),
                    esc_html(wp_date('Y-m-d H:i', $lend)),
                    $expired ? ' ' . esc_html__('(expired)', 'lafactory-lister-for-ebay') : ''
                );
            }
            $hist = !empty($r['item_id_history']) ? json_decode($r['item_id_history'], true) : [];
            if (is_array($hist) && $hist) {
                /* translators: %d: number of earlier eBay item IDs of this listing */
                echo '<br/><small style="color:#888;">' . esc_html(sprintf(_n('%d previous ID', '%d previous IDs', count($hist), 'lafactory-lister-for-ebay'), count($hist))) . ' :</small>';
                echo '<ul style="margin:2px 0 0 12px;padding:0;list-style:disc;font-size:11px;color:#666;">';
                foreach (array_reverse($hist) as $h) {
                    $when = !empty($h['retired_at']) ? wp_date('Y-m-d', (int)$h['retired_at']) : '';
                    echo '<li><code>' . esc_html($h['item_id'] ?? '') . '</code> <span style="color:#aaa;">' . esc_html($when) . '</span></li>';
                }
                echo '</ul>';
            }
            echo '</li>';
        }
        echo '</ul>';
    }
}
