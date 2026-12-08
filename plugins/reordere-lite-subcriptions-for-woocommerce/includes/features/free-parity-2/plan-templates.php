<?php
/**
 * Linked plan templates (ReordeRe > Plan templates): a set of plans saved once and linked to many simple
 * products. Saving a template rewrites the plans of every linked product, and a linked product saved later (new
 * regular price, editor changes) gets the template's plans again. Links live in product meta _rorder_lite_plan_template;
 * _rorder_lite_pt_map / _rorder_lite_pt_next_key keep each product's plan row keys and uids stable.
 *
 * Existing subscriptions keep the price they signed up at, unless Billing & renewals > Renewal price follows the
 * product's current price (with its price-change email).
 *
 * @package ReordereLite
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/plan-templates-helpers.php';

define('RORDER_LITE_PT_PAGE', 'rorder-lite-plan-templates');

function rorder_lite_pt_all() {
    $all = get_option('rorder_lite_plan_templates', array());
    return is_array($all) ? $all : array();
}

function rorder_lite_pt_get($id) {
    $all = rorder_lite_pt_all();
    return '' !== (string) $id && isset($all[$id]) ? $all[$id] : null;
}

function rorder_lite_pt_discount_types() {
    return array(
        'flat'       => __('Fixed price per plan', 'reordere-lite-subcriptions-for-woocommerce'),
        'percentage' => __('Percentage off the regular price', 'reordere-lite-subcriptions-for-woocommerce'),
        'amount_off' => __('Amount off the regular price', 'reordere-lite-subcriptions-for-woocommerce'),
    );
}

/** Ids of the products linked to a template. */
function rorder_lite_pt_linked($id) {
    return array_map('intval', get_posts(array('post_type' => 'product', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids', 'meta_key' => '_rorder_lite_plan_template', 'meta_value' => (string) $id))); // phpcs:ignore WordPress.DB.SlowDBQuery -- admin only
}

/** Write a template's plans onto one simple product. Plan titles that could not be applied (price not above 0), or a WP_Error. */
function rorder_lite_pt_apply($product_id, $tpl) {
    static $busy = array();
    $product = wc_get_product($product_id);
    if (!$product || !$product->is_type('simple')) {
        return new WP_Error('rorder_lite_pt_type', __('Only simple products can use plan templates.', 'reordere-lite-subcriptions-for-woocommerce'));
    }
    if (!empty($busy[$product_id])) {
        return array();
    }
    $busy[$product_id] = true;
    $rows = get_post_meta($product_id, '_subscription_fields', true);
    $map = get_post_meta($product_id, '_rorder_lite_pt_map', true);
    $r = rorder_lite_pt_build_rows($tpl, is_array($rows) ? $rows : array(), is_array($map) ? $map : array(), (float) $product->get_regular_price('edit'), (int) get_post_meta($product_id, '_rorder_lite_pt_next_key', true), wc_get_price_decimals());
    if ($r['rows'] !== $rows) {
        update_post_meta($product_id, '_subscription_fields', $r['rows']);
    }
    update_post_meta($product_id, '_rorder_lite_pt_map', $r['map']);
    update_post_meta($product_id, '_rorder_lite_pt_next_key', $r['next_key']);
    update_post_meta($product_id, '_subscription_discount_type', $tpl['discount_type']);
    update_post_meta($product_id, '_enable_subscription', $r['rows'] ? 'yes' : 'no');
    unset($busy[$product_id]);
    return $r['skipped'];
}

/** Link (or with '' unlink) a product. Unlinked products keep their last plans as ordinary product plans. */
function rorder_lite_pt_link($product_id, $template_id) {
    $old = (string) get_post_meta($product_id, '_rorder_lite_plan_template', true);
    if ('' === $template_id || !rorder_lite_pt_get($template_id)) {
        delete_post_meta($product_id, '_rorder_lite_plan_template');
        delete_post_meta($product_id, '_rorder_lite_pt_map');
        return '' !== $old;
    }
    $product = wc_get_product($product_id);
    if (!$product || !$product->is_type('simple')) {
        return new WP_Error('rorder_lite_pt_type', __('Only simple products can use plan templates.', 'reordere-lite-subcriptions-for-woocommerce'));
    }
    if ($old !== $template_id) {
        delete_post_meta($product_id, '_rorder_lite_pt_map'); // a new template matches rows by schedule once
    }
    update_post_meta($product_id, '_rorder_lite_plan_template', $template_id);
    return rorder_lite_pt_apply($product_id, rorder_lite_pt_get($template_id));
}

/* ---------------------------------------------------------------- Keep linked products in step */

function rorder_lite_pt_reapply($product_id) {
    $tpl = rorder_lite_pt_get((string) get_post_meta($product_id, '_rorder_lite_plan_template', true));
    if ($tpl) {
        rorder_lite_pt_apply($product_id, $tpl);
    }
}

// After the product editor's own plan save (priority 10): the template owns the plans.
add_action('woocommerce_process_product_meta', function ($post_id) {
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verified the product form nonce before this action
    if (isset($_POST['_rorder_lite_plan_template']) && current_user_can('edit_post', $post_id)) {
        rorder_lite_pt_link($post_id, sanitize_key(wp_unslash($_POST['_rorder_lite_plan_template']))); // phpcs:ignore WordPress.Security.NonceVerification.Missing
    }
    rorder_lite_pt_reapply($post_id);
}, 99);

// Regular price changed elsewhere (quick edit, REST, imports): percentage and amount-off prices follow.
add_action('woocommerce_update_product', 'rorder_lite_pt_reapply', 99);

add_action('woocommerce_product_options_inventory_product_data', function () {
    $options = array('' => __('None (plans set on this product)', 'reordere-lite-subcriptions-for-woocommerce'));
    foreach (rorder_lite_pt_all() as $id => $t) {
        $options[$id] = $t['name'];
    }
    if (count($options) < 2) {
        return;
    }
    echo '<div class="options_group show_if_simple">';
    woocommerce_wp_select(array(
        'id'          => '_rorder_lite_plan_template',
        'label'       => __('Plan template', 'reordere-lite-subcriptions-for-woocommerce'),
        'options'     => $options,
        'value'       => (string) get_post_meta(get_the_ID(), '_rorder_lite_plan_template', true),
        'desc_tip'    => true,
        'description' => __('Linked products take their subscription plans from the template (ReordeRe > Plan templates); plan edits made here are replaced on save. Choose None to edit plans here again.', 'reordere-lite-subcriptions-for-woocommerce'),
    ));
    echo '</div>';
}, 9);

add_action('admin_notices', function () {
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    $post_id = isset($_GET['post']) ? absint($_GET['post']) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only
    if (!$screen || 'product' !== $screen->id || !$post_id || !current_user_can('edit_post', $post_id)) {
        return;
    }
    $tpl = rorder_lite_pt_get((string) get_post_meta($post_id, '_rorder_lite_plan_template', true));
    if ($tpl) {
        $url = admin_url('admin.php?page=' . RORDER_LITE_PT_PAGE . '&edit=' . rawurlencode($tpl['id']));
        /* translators: %s: template name */
        echo '<div class="notice notice-info"><p>' . esc_html(sprintf(__('This product\'s subscription plans come from the plan template "%s". Edit the template to change them, or set Inventory > Plan template to None.', 'reordere-lite-subcriptions-for-woocommerce'), $tpl['name'])) . ' <a href="' . esc_url($url) . '">' . esc_html__('Edit template', 'reordere-lite-subcriptions-for-woocommerce') . '</a></p></div>';
    }
});

/** The current user may edit every one of these products. */
function rorder_lite_pt_can_edit(array $ids) {
    foreach (array_unique(array_map('intval', $ids)) as $pid) {
        if (!current_user_can('edit_post', $pid)) {
            return false;
        }
    }
    return true;
}

/* ---------------------------------------------------------------- Plan templates screen */

add_action('admin_menu', function () {
    add_submenu_page(RORDER_LITE_SA_MENU, __('Plan templates', 'reordere-lite-subcriptions-for-woocommerce'), __('Plan templates', 'reordere-lite-subcriptions-for-woocommerce'), 'manage_woocommerce', RORDER_LITE_PT_PAGE, 'rorder_lite_pt_render_page');
}, 55);

/** Template from the posted form (sanitised). */
function rorder_lite_pt_from_post(array $in, array $old) {
    $types = rorder_lite_pt_discount_types();
    $units = array('day', 'week', 'month', 'year');
    $tpl = array(
        'id'            => $old ? $old['id'] : 't' . strtolower(wp_generate_password(8, false, false)),
        'name'          => sanitize_text_field(isset($in['name']) ? $in['name'] : ''),
        'discount_type' => isset($in['discount_type'], $types[$in['discount_type']]) ? $in['discount_type'] : 'flat',
        'plans'         => array(),
    );
    $tpl['name'] = '' !== $tpl['name'] ? $tpl['name'] : __('Plan template', 'reordere-lite-subcriptions-for-woocommerce');
    $seen = array();
    foreach (isset($in['plans']) ? (array) $in['plans'] : array() as $p) {
        $p = (array) $p;
        $count = isset($p['count']) ? absint($p['count']) : 0;
        $unit = isset($p['unit']) && in_array($p['unit'], $units, true) ? $p['unit'] : '';
        $raw = isset($p['value']) ? trim((string) $p['value']) : '';
        $value = (float) wc_format_decimal($raw);
        // A fixed price must be above 0; 0% or 0 off is a valid plan at the regular price.
        if ($count < 1 || !$unit || '' === $raw || $value < 0 || ('flat' === $tpl['discount_type'] && $value <= 0)) {
            continue; // empty or unusable row
        }
        $uid = isset($p['uid']) ? preg_replace('/[^a-z0-9]/', '', strtolower((string) $p['uid'])) : '';
        $uid = '' === $uid || isset($seen[$uid]) ? strtolower(wp_generate_password(10, false, false)) : $uid;
        $seen[$uid] = true;
        $badge = sanitize_text_field(isset($p['badge']) ? $p['badge'] : '');
        $title = sanitize_text_field(isset($p['title']) ? $p['title'] : '');
        $tpl['plans'][] = array(
            'uid'    => $uid,
            'title'  => '' !== $title ? $title : ucfirst(rorder_lite_sf_every($count, $unit)),
            'count'  => $count,
            'unit'   => $unit,
            'value'  => 'percentage' === $tpl['discount_type'] ? min(100, $value) : $value,
            'status' => isset($p['status']) && 'draft' === $p['status'] ? 'draft' : 'active',
            'badge'  => function_exists('mb_substr') ? mb_substr($badge, 0, 30) : substr($badge, 0, 30),
        );
    }
    return $tpl;
}

add_action('admin_init', function () {
    // phpcs:disable WordPress.Security.NonceVerification -- nonces are checked below before anything changes
    if (!isset($_REQUEST['page']) || RORDER_LITE_PT_PAGE !== $_REQUEST['page'] || !current_user_can('manage_woocommerce')) {
        return;
    }
    $base = admin_url('admin.php?page=' . RORDER_LITE_PT_PAGE);
    $all = rorder_lite_pt_all();
    $notice = function ($msg, $ok = true) {
        set_transient('rorder_lite_pt_notice_' . get_current_user_id(), array($ok, $msg), 60);
    };
    if (isset($_SERVER['REQUEST_METHOD']) && 'POST' === $_SERVER['REQUEST_METHOD'] && isset($_POST['rorder_lite_pt'])) {
        check_admin_referer('rorder_lite_pt_save');
        $in = wp_unslash((array) $_POST['rorder_lite_pt']); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised field by field in rorder_lite_pt_from_post()
        $want = array_filter(array_map('absint', isset($in['products']) ? (array) $in['products'] : array()));
        $tid = isset($in['id']) && is_string($in['id']) && isset($all[$in['id']]) ? $in['id'] : '';
        // Every product the save touches (linked now, or to be linked) must be editable by this user.
        if (!rorder_lite_pt_can_edit(array_merge($want, '' !== $tid ? rorder_lite_pt_linked($tid) : array()))) {
            $notice(__('Not saved: you cannot edit every product this template is or would be linked to.', 'reordere-lite-subcriptions-for-woocommerce'), false);
            wp_safe_redirect('' !== $tid ? add_query_arg('edit', $tid, $base) : $base);
            exit;
        }
        if (!rorder_db_lock('rorder_lite_plan_templates', 10)) {
            $notice(__('Not saved: another template change is running. Please try again.', 'reordere-lite-subcriptions-for-woocommerce'), false);
            wp_safe_redirect($base);
            exit;
        }
        $all = rorder_lite_pt_all(); // read again under the lock, so a parallel save of another template is kept
        $old = isset($in['id']) && is_string($in['id']) && isset($all[$in['id']]) ? $all[$in['id']] : array();
        $tpl = rorder_lite_pt_from_post($in, $old);
        $all[$tpl['id']] = $tpl;
        update_option('rorder_lite_plan_templates', $all, false);
        rorder_db_unlock('rorder_lite_plan_templates');
        foreach (array_diff(rorder_lite_pt_linked($tpl['id']), $want) as $pid) {
            rorder_lite_pt_link($pid, '');
        }
        $updated = 0;
        $problems = array();
        foreach ($want as $pid) {
            $r = rorder_lite_pt_link($pid, $tpl['id']);
            if (is_wp_error($r)) {
                $problems[] = get_the_title($pid) . ': ' . $r->get_error_message();
                continue;
            }
            $updated++;
            if ($r) {
                /* translators: 1: product, 2: plan names */
                $problems[] = sprintf(__('%1$s: %2$s not offered (the price would not be above 0).', 'reordere-lite-subcriptions-for-woocommerce'), get_the_title($pid), implode(', ', $r));
            }
        }
        /* translators: %d: number of products */
        $notice(sprintf(_n('Template saved and applied to %d product.', 'Template saved and applied to %d products.', $updated, 'reordere-lite-subcriptions-for-woocommerce'), $updated) . ($problems ? ' ' . implode(' ', $problems) : ''), !$problems);
        wp_safe_redirect(add_query_arg('edit', $tpl['id'], $base));
        exit;
    }
    $del = isset($_GET['delete']) ? sanitize_key(wp_unslash($_GET['delete'])) : '';
    if ('' !== $del && isset($all[$del])) {
        check_admin_referer('rorder_lite_pt_delete_' . $del);
        if (!rorder_lite_pt_can_edit(rorder_lite_pt_linked($del))) {
            $notice(__('Not deleted: you cannot edit every product linked to this template.', 'reordere-lite-subcriptions-for-woocommerce'), false);
            wp_safe_redirect($base);
            exit;
        }
        foreach (rorder_lite_pt_linked($del) as $pid) {
            rorder_lite_pt_link($pid, '');
        }
        if (rorder_db_lock('rorder_lite_plan_templates', 10)) {
            $all = rorder_lite_pt_all();
            unset($all[$del]);
            update_option('rorder_lite_plan_templates', $all, false);
            rorder_db_unlock('rorder_lite_plan_templates');
        }
        $notice(__('Template deleted. Its products keep their current plans as ordinary product plans.', 'reordere-lite-subcriptions-for-woocommerce'));
        wp_safe_redirect($base);
        exit;
    }
    // phpcs:enable
});

function rorder_lite_pt_render_page() {
    if (!current_user_can('manage_woocommerce')) {
        return;
    }
    $base = admin_url('admin.php?page=' . RORDER_LITE_PT_PAGE);
    echo '<div class="wrap">';
    $n = get_transient('rorder_lite_pt_notice_' . get_current_user_id());
    if ($n) {
        delete_transient('rorder_lite_pt_notice_' . get_current_user_id());
        printf('<div class="notice notice-%s is-dismissible"><p>%s</p></div>', $n[0] ? 'success' : 'warning', esc_html($n[1]));
    }
    if (isset($_GET['edit'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only
        rorder_lite_pt_render_form(rorder_lite_pt_get(sanitize_key(wp_unslash($_GET['edit'])))); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        echo '</div>';
        return;
    }
    echo '<h1 class="wp-heading-inline">' . esc_html__('Plan templates', 'reordere-lite-subcriptions-for-woocommerce') . '</h1> <a class="page-title-action" href="' . esc_url(add_query_arg('edit', 'new', $base)) . '">' . esc_html__('Add template', 'reordere-lite-subcriptions-for-woocommerce') . '</a><hr class="wp-header-end">';
    echo '<p>' . esc_html__('Save a set of plans once and link it to many products. Editing a template updates the plans of every linked product. Existing subscriptions keep the price they signed up at unless Billing & renewals > Renewal price follows the product\'s current price.', 'reordere-lite-subcriptions-for-woocommerce') . '</p>';
    echo '<table class="wp-list-table widefat fixed striped"><thead><tr><th>' . esc_html__('Template', 'reordere-lite-subcriptions-for-woocommerce') . '</th><th>' . esc_html__('Plans', 'reordere-lite-subcriptions-for-woocommerce') . '</th><th>' . esc_html__('Pricing', 'reordere-lite-subcriptions-for-woocommerce') . '</th><th>' . esc_html__('Linked products', 'reordere-lite-subcriptions-for-woocommerce') . '</th></tr></thead><tbody>';
    $all = rorder_lite_pt_all();
    if (!$all) {
        echo '<tr><td colspan="4">' . esc_html__('No plan templates yet.', 'reordere-lite-subcriptions-for-woocommerce') . '</td></tr>';
    }
    $types = rorder_lite_pt_discount_types();
    foreach ($all as $id => $t) {
        $plans = array();
        foreach ($t['plans'] as $p) {
            $plans[] = $p['title'] . ('draft' === $p['status'] ? ' (' . __('draft', 'reordere-lite-subcriptions-for-woocommerce') . ')' : '');
        }
        $edit = add_query_arg('edit', $id, $base);
        $del = wp_nonce_url(add_query_arg('delete', $id, $base), 'rorder_lite_pt_delete_' . $id);
        printf(
            '<tr><td><strong><a href="%s">%s</a></strong><div class="row-actions visible"><a href="%s">%s</a> | <a href="%s" onclick="return confirm(\'%s\');">%s</a></div></td><td>%s</td><td>%s</td><td>%d</td></tr>',
            esc_url($edit),
            esc_html($t['name']),
            esc_url($edit),
            esc_html__('Edit', 'reordere-lite-subcriptions-for-woocommerce'),
            esc_url($del),
            esc_js(__('Delete this template? Linked products keep their current plans.', 'reordere-lite-subcriptions-for-woocommerce')),
            esc_html__('Delete', 'reordere-lite-subcriptions-for-woocommerce'),
            esc_html(implode(', ', $plans)),
            esc_html(isset($types[$t['discount_type']]) ? $types[$t['discount_type']] : ''),
            count(rorder_lite_pt_linked($id))
        );
    }
    echo '</tbody></table></div>';
}

function rorder_lite_pt_render_form($tpl) {
    wp_enqueue_script('wc-enhanced-select');
    wp_enqueue_style('woocommerce_admin_styles');
    $is_new = !$tpl;
    $tpl = $tpl ? $tpl : array('id' => '', 'name' => '', 'discount_type' => 'flat', 'plans' => array());
    $units = array('day' => __('day(s)', 'reordere-lite-subcriptions-for-woocommerce'), 'week' => __('week(s)', 'reordere-lite-subcriptions-for-woocommerce'), 'month' => __('month(s)', 'reordere-lite-subcriptions-for-woocommerce'), 'year' => __('year(s)', 'reordere-lite-subcriptions-for-woocommerce'));
    $sel = function ($name, $opts, $val, $label) {
        $h = '<select name="' . esc_attr($name) . '" aria-label="' . esc_attr($label) . '">';
        foreach ($opts as $k => $l) {
            $h .= '<option value="' . esc_attr($k) . '"' . selected((string) $val, (string) $k, false) . '>' . esc_html($l) . '</option>';
        }
        return $h . '</select>';
    };
    echo '<h1>' . esc_html($is_new ? __('Add plan template', 'reordere-lite-subcriptions-for-woocommerce') : __('Edit plan template', 'reordere-lite-subcriptions-for-woocommerce')) . '</h1>';
    echo '<p><a href="' . esc_url(admin_url('admin.php?page=' . RORDER_LITE_PT_PAGE)) . '">&larr; ' . esc_html__('All templates', 'reordere-lite-subcriptions-for-woocommerce') . '</a></p>';
    echo '<form method="post">';
    wp_nonce_field('rorder_lite_pt_save');
    echo '<input type="hidden" name="rorder_lite_pt[id]" value="' . esc_attr($tpl['id']) . '"><table class="form-table" role="presentation">';
    echo '<tr><th><label for="rlpt-name">' . esc_html__('Name', 'reordere-lite-subcriptions-for-woocommerce') . '</label></th><td><input id="rlpt-name" class="regular-text" name="rorder_lite_pt[name]" value="' . esc_attr($tpl['name']) . '" required></td></tr>';
    echo '<tr><th><label for="rlpt-type">' . esc_html__('Plan prices', 'reordere-lite-subcriptions-for-woocommerce') . '</label></th><td><select id="rlpt-type" name="rorder_lite_pt[discount_type]">';
    foreach (rorder_lite_pt_discount_types() as $k => $l) {
        printf('<option value="%s"%s>%s</option>', esc_attr($k), selected($tpl['discount_type'], $k, false), esc_html($l));
    }
    echo '</select><p class="description">' . esc_html__('With a percentage or amount off, each product\'s plan price is worked out from its own regular price (and follows it when the price changes).', 'reordere-lite-subcriptions-for-woocommerce') . '</p></td></tr></table>';
    echo '<h2>' . esc_html__('Plans', 'reordere-lite-subcriptions-for-woocommerce') . '</h2><div style="overflow-x:auto"><table class="widefat striped rorder-lite-pt-plans"><thead><tr><th>' . esc_html__('Plan name', 'reordere-lite-subcriptions-for-woocommerce') . '</th><th>' . esc_html__('Bill every', 'reordere-lite-subcriptions-for-woocommerce') . '</th><th>' . esc_html__('Price or discount', 'reordere-lite-subcriptions-for-woocommerce') . '</th><th>' . esc_html__('Badge', 'reordere-lite-subcriptions-for-woocommerce') . '</th><th>' . esc_html__('Status', 'reordere-lite-subcriptions-for-woocommerce') . '</th><th><span class="screen-reader-text">' . esc_html__('Remove', 'reordere-lite-subcriptions-for-woocommerce') . '</span></th></tr></thead><tbody>';
    $plans = $tpl['plans'] ? $tpl['plans'] : array(array('uid' => '', 'title' => '', 'count' => 1, 'unit' => 'month', 'value' => '', 'status' => 'active', 'badge' => ''));
    foreach (array_values($plans) as $i => $p) {
        $n = 'rorder_lite_pt[plans][' . $i . ']';
        echo '<tr class="rorder-lite-pt-row">';
        echo '<td><input type="hidden" name="' . esc_attr($n . '[uid]') . '" value="' . esc_attr($p['uid']) . '"><input name="' . esc_attr($n . '[title]') . '" value="' . esc_attr($p['title']) . '" placeholder="' . esc_attr__('e.g. Monthly', 'reordere-lite-subcriptions-for-woocommerce') . '" aria-label="' . esc_attr__('Plan name', 'reordere-lite-subcriptions-for-woocommerce') . '"></td>';
        echo '<td><input type="number" min="1" class="small-text" name="' . esc_attr($n . '[count]') . '" value="' . esc_attr($p['count']) . '" aria-label="' . esc_attr__('Bill every', 'reordere-lite-subcriptions-for-woocommerce') . '"> ' . $sel($n . '[unit]', $units, $p['unit'], __('Billing unit', 'reordere-lite-subcriptions-for-woocommerce')) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $sel
        echo '<td><input type="number" min="0" step="0.01" class="small-text" name="' . esc_attr($n . '[value]') . '" value="' . esc_attr($p['value']) . '" aria-label="' . esc_attr__('Price or discount', 'reordere-lite-subcriptions-for-woocommerce') . '"></td>';
        echo '<td><input maxlength="30" name="' . esc_attr($n . '[badge]') . '" value="' . esc_attr($p['badge']) . '" aria-label="' . esc_attr__('Badge', 'reordere-lite-subcriptions-for-woocommerce') . '"></td>';
        echo '<td>' . $sel($n . '[status]', array('active' => __('Active', 'reordere-lite-subcriptions-for-woocommerce'), 'draft' => __('Draft (hidden)', 'reordere-lite-subcriptions-for-woocommerce')), $p['status'], __('Status', 'reordere-lite-subcriptions-for-woocommerce')) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $sel
        echo '<td><button type="button" class="button-link rorder-lite-pt-remove">' . esc_html__('Remove', 'reordere-lite-subcriptions-for-woocommerce') . '</button></td></tr>';
    }
    echo '</tbody></table></div><p><button type="button" class="button rorder-lite-pt-add">' . esc_html__('Add plan', 'reordere-lite-subcriptions-for-woocommerce') . '</button></p>';
    echo '<p class="description">' . esc_html__('Fixed price: the plan price. Percentage: percent off the regular price. Amount off: amount taken off the regular price. Draft plans are kept here but not offered.', 'reordere-lite-subcriptions-for-woocommerce') . '</p>';
    echo '<h2>' . esc_html__('Linked products', 'reordere-lite-subcriptions-for-woocommerce') . '</h2><p><select class="wc-product-search" multiple="multiple" style="width:100%;max-width:600px" name="rorder_lite_pt[products][]" data-placeholder="' . esc_attr__('Search for a simple product…', 'reordere-lite-subcriptions-for-woocommerce') . '" data-action="woocommerce_json_search_products" aria-label="' . esc_attr__('Linked products', 'reordere-lite-subcriptions-for-woocommerce') . '">';
    foreach ($tpl['id'] ? rorder_lite_pt_linked($tpl['id']) : array() as $pid) {
        $product = wc_get_product($pid);
        if ($product) {
            echo '<option value="' . (int) $pid . '" selected>' . esc_html(wp_strip_all_tags($product->get_formatted_name())) . '</option>';
        }
    }
    echo '</select></p><p class="description">' . esc_html__('Simple products only. Their plans are replaced by this template\'s plans when you save; removing a product keeps its current plans as ordinary product plans.', 'reordere-lite-subcriptions-for-woocommerce') . '</p>';
    submit_button($is_new ? __('Create template', 'reordere-lite-subcriptions-for-woocommerce') : __('Save and update linked products', 'reordere-lite-subcriptions-for-woocommerce'));
    echo '</form>';
    wp_add_inline_script('wc-enhanced-select', "( function () {
        var init = function () {
            var body = document.querySelector( '.rorder-lite-pt-plans tbody' );
            var add = document.querySelector( '.rorder-lite-pt-add' );
            if ( ! body || ! add ) { return; }
            var seq = body.querySelectorAll( '.rorder-lite-pt-row' ).length;
            add.addEventListener( 'click', function () {
                var rows = body.querySelectorAll( '.rorder-lite-pt-row' );
                var row = rows[ rows.length - 1 ].cloneNode( true );
                seq++;
                row.querySelectorAll( 'input, select' ).forEach( function ( el ) {
                    el.name = el.name.replace( /\\[plans\\]\\[\\d+\\]/, '[plans][' + seq + ']' );
                    if ( 'INPUT' === el.tagName ) { el.value = /\\[count\\]$/.test( el.name ) ? '1' : ''; }
                } );
                body.appendChild( row );
            } );
            body.addEventListener( 'click', function ( e ) {
                if ( e.target.classList.contains( 'rorder-lite-pt-remove' ) && body.querySelectorAll( '.rorder-lite-pt-row' ).length > 1 ) {
                    e.target.closest( 'tr' ).remove();
                }
            } );
        };
        if ( 'loading' === document.readyState ) { document.addEventListener( 'DOMContentLoaded', init ); } else { init(); }
    } )();");
}
