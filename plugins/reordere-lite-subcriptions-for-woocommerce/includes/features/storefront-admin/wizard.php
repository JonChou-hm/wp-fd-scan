<?php
/**
 * Setup wizard (ReordeRe > Setup wizard; opened once after the first activation from the dashboard,
 * re-runnable from the Storefront settings, the dashboard and the plugins list). Steps: store check
 * (renewal-capable gateways, Stripe saved cards, customer accounts), first product with plans,
 * plan layout, finish with links. Every step can be skipped.
 *
 * @package ReordeRe Lite
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('activated_plugin', function ($plugin, $network) {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check of the bulk-activation flag
    if (plugin_basename(RORDER_LITE_SA_MAIN) === $plugin && !$network && !(defined('WP_CLI') && WP_CLI) && !get_option('rorder_lite_wizard_done') && !isset($_GET['activate-multi'])) {
        set_transient('rorder_lite_wizard_redirect', 1, 60);
    }
}, 10, 2);

add_action('admin_init', function () {
    if (!get_transient('rorder_lite_wizard_redirect') || wp_doing_ajax() || wp_doing_cron() || !current_user_can('manage_woocommerce')) {
        return;
    }
    delete_transient('rorder_lite_wizard_redirect');
    wp_safe_redirect(admin_url('admin.php?page=rorder-lite-setup'));
    exit;
});

add_action('admin_menu', function () {
    $hook = add_submenu_page(RORDER_LITE_SA_MENU, __('Set up subscriptions', 'reordere-lite-subcriptions-for-woocommerce'), __('Setup wizard', 'reordere-lite-subcriptions-for-woocommerce'), 'manage_woocommerce', 'rorder-lite-setup', 'rorder_lite_wizard_page');
    if ($hook) {
        add_action('load-' . $hook, 'rorder_lite_wizard_handle');
    }
}, 21);

function rorder_lite_wizard_steps() {
    return array(
        'store'   => __('Store check', 'reordere-lite-subcriptions-for-woocommerce'),
        'product' => __('First product', 'reordere-lite-subcriptions-for-woocommerce'),
        'layout'  => __('Plan layout', 'reordere-lite-subcriptions-for-woocommerce'),
        'done'    => __('Finish', 'reordere-lite-subcriptions-for-woocommerce'),
    );
}

function rorder_lite_wizard_url($step) {
    return admin_url('admin.php?page=rorder-lite-setup&step=' . $step);
}

function rorder_lite_wizard_handle() {
    if (!isset($_SERVER['REQUEST_METHOD']) || 'POST' !== $_SERVER['REQUEST_METHOD'] || !current_user_can('manage_woocommerce')) {
        return;
    }
    check_admin_referer('rorder_lite_wizard');
    $step = isset($_POST['step']) ? sanitize_key(wp_unslash($_POST['step'])) : '';
    if (isset($_POST['skip_all'])) {
        update_option('rorder_lite_wizard_done', 1, false);
        wp_safe_redirect(admin_url('admin.php?page=rorder-lite-storefront'));
        exit;
    }
    $next = 'store';
    if ('store' === $step) {
        $mode = isset($_POST['accounts']) ? sanitize_key(wp_unslash($_POST['accounts'])) : 'require';
        rorder_lite_save_settings(array('accounts' => $mode));
        $next = 'product';
    } elseif ('product' === $step) {
        $next = 'layout';
        if (!isset($_POST['skip'])) {
            $id = rorder_lite_wizard_create_product(wp_unslash($_POST)); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised field by field inside
            if (is_wp_error($id)) {
                set_transient('rorder_lite_wizard_error', $id->get_error_message(), 60);
                $next = 'product';
            } else {
                update_option('rorder_lite_wizard_product', $id, false);
            }
        }
    } elseif ('layout' === $step) {
        if (!isset($_POST['skip'])) {
            $changes = array('layout' => isset($_POST['layout']) ? sanitize_key(wp_unslash($_POST['layout'])) : 'stacked');
            $accent = isset($_POST['accent']) ? sanitize_hex_color(wp_unslash($_POST['accent'])) : '';
            if ($accent) {
                $changes['accent'] = $accent;
                $changes['badge'] = $accent;
            }
            rorder_lite_save_settings($changes);
        }
        update_option('rorder_lite_wizard_done', 1, false);
        $next = 'done';
    }
    wp_safe_redirect(rorder_lite_wizard_url($next));
    exit;
}

/**
 * Create a published simple subscription product from the wizard form.
 *
 * @return int|WP_Error Product id.
 */
function rorder_lite_wizard_create_product(array $in) {
    $name  = isset($in['name']) && is_string($in['name']) ? sanitize_text_field($in['name']) : '';
    $price = isset($in['price']) && is_string($in['price']) ? wc_format_decimal(sanitize_text_field($in['price'])) : '';
    if ('' === $name || '' === $price || (float) $price <= 0) {
        return new WP_Error('rorder_lite_wizard', __('Enter a product name and a one-time price above zero.', 'reordere-lite-subcriptions-for-woocommerce'));
    }
    $fields = array();
    $plans  = isset($in['plans']) && is_array($in['plans']) ? $in['plans'] : array();
    foreach (array_slice($plans, 0, 4) as $row) {
        if (!is_array($row)) {
            continue;
        }
        $count = isset($row['count']) ? absint($row['count']) : 0;
        $unit  = isset($row['unit']) ? sanitize_key($row['unit']) : '';
        $p     = isset($row['price']) && is_string($row['price']) ? wc_format_decimal(sanitize_text_field($row['price'])) : '';
        if ($count < 1 || !in_array($unit, rorder_lite_sf_units(), true) || '' === $p || (float) $p <= 0) {
            continue;
        }
        $title = isset($row['title']) && is_string($row['title']) ? sanitize_text_field($row['title']) : '';
        $badge = isset($row['badge']) && is_string($row['badge']) ? sanitize_text_field($row['badge']) : '';
        // Keys start at 1, like the product editor's rows.
        $fields[count($fields) + 1] = array(
            '_subs_title'           => '' !== $title ? $title : ucfirst(rorder_lite_sf_every($count, $unit)),
            '_subs_period'          => (string) $count,
            '_subs_period_interval' => $unit,
            '_subs_price_field'     => (string) $p,
            '_subs_price'           => (string) $p,
            '_subs_badge'           => function_exists('mb_substr') ? mb_substr($badge, 0, 30) : substr($badge, 0, 30),
        );
    }
    if (!$fields) {
        return new WP_Error('rorder_lite_wizard', __('Add at least one plan with a period and a price.', 'reordere-lite-subcriptions-for-woocommerce'));
    }
    $product = new WC_Product_Simple();
    $product->set_name($name);
    $product->set_regular_price($price);
    $product->set_status('publish');
    $product->update_meta_data('_enable_subscription', 'yes');
    $product->update_meta_data('_hide_one_time_subscription', empty($in['one_time']) ? 'yes' : 'no');
    $product->update_meta_data('_subscription_discount_type', 'flat');
    $product->update_meta_data('_subscription_fields', $fields);
    $id = $product->save();
    return $id ? $id : new WP_Error('rorder_lite_wizard', __('The product could not be created.', 'reordere-lite-subcriptions-for-woocommerce'));
}

function rorder_lite_wizard_page() {
    if (!current_user_can('manage_woocommerce')) {
        return;
    }
    $steps = rorder_lite_wizard_steps();
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- step navigation only
    $step = isset($_GET['step']) && is_string($_GET['step']) && isset($steps[$_GET['step']]) ? sanitize_key($_GET['step']) : 'store';
    $keys = array_keys($steps);
    echo '<div class="wrap rorder-wizard"><h1>' . esc_html__('Set up subscriptions', 'reordere-lite-subcriptions-for-woocommerce') . '</h1><ol class="rorder-wizard__steps">';
    foreach ($steps as $k => $label) {
        $pos = array_search($k, $keys, true) - array_search($step, $keys, true);
        printf('<li class="%s"%s>%s</li>', esc_attr($pos < 0 ? 'is-done' : (0 === $pos ? 'is-current' : '')), 0 === $pos ? ' aria-current="step"' : '', esc_html($label));
    }
    echo '</ol>';
    $error = get_transient('rorder_lite_wizard_error');
    if ($error) {
        delete_transient('rorder_lite_wizard_error');
        echo '<div class="notice notice-error"><p>' . esc_html($error) . '</p></div>';
    }
    echo '<div class="card rorder-wizard__card">';
    if ('done' !== $step) {
        echo '<form method="post">';
        wp_nonce_field('rorder_lite_wizard');
        echo '<input type="hidden" name="step" value="' . esc_attr($step) . '">';
    }
    call_user_func('rorder_lite_wizard_step_' . $step);
    if ('done' !== $step) {
        echo '<p class="rorder-wizard__actions">';
        submit_button(__('Continue', 'reordere-lite-subcriptions-for-woocommerce'), 'primary', 'continue', false);
        if ('store' !== $step) {
            echo ' <button type="submit" name="skip" value="1" class="button" formnovalidate>' . esc_html__('Skip this step', 'reordere-lite-subcriptions-for-woocommerce') . '</button>';
        }
        echo ' <button type="submit" name="skip_all" value="1" class="button-link" formnovalidate>' . esc_html__('Skip setup', 'reordere-lite-subcriptions-for-woocommerce') . '</button></p></form>';
    }
    echo '</div></div>';
    echo '<style>.rorder-wizard__steps{display:flex;gap:8px;flex-wrap:wrap;list-style:none;margin:16px 0;padding:0;counter-reset:s}.rorder-wizard__steps li{counter-increment:s;padding:6px 12px;border-radius:999px;background:#f0f0f1;color:#50575e;margin:0}.rorder-wizard__steps li:before{content:counter(s) ". "}.rorder-wizard__steps .is-current{background:#2271b1;color:#fff}.rorder-wizard__steps .is-done{background:#d7f0db;color:#1e4620}.rorder-wizard__card{max-width:760px;padding:8px 24px 16px}.rorder-wizard__ok{color:#1e7e34;font-weight:600}.rorder-wizard__warn{color:#b32d2e;font-weight:600}.rorder-wizard__plans input,.rorder-wizard__plans select{max-width:100%}.rorder-wizard__preview{margin-top:12px;max-width:520px}.rorder-wizard input[type=url]{width:100%}</style>';
}

function rorder_lite_wizard_step_store() {
    $gws = array_filter(rorder_lite_gateways(), function ($g) {
        return $g['enabled'];
    });
    $stripe = get_option('woocommerce_stripe_settings', array());
    $stripe_on = is_array($stripe) && isset($stripe['enabled']) && 'yes' === $stripe['enabled'];
    echo '<h2>' . esc_html__('Renewal payments', 'reordere-lite-subcriptions-for-woocommerce') . '</h2>';
    if ($stripe_on && isset($gws['stripe']) && $gws['stripe']['auto']) {
        echo '<p class="rorder-wizard__ok">' . esc_html__('Stripe is enabled with saved cards: renewals are charged automatically.', 'reordere-lite-subcriptions-for-woocommerce') . '</p>';
    } elseif ($stripe_on) {
        echo '<p class="rorder-wizard__warn">' . wp_kses_post(sprintf(
            /* translators: %s: settings link */
            __('Stripe is enabled but "Saved cards" is off, so renewals cannot be charged automatically. Turn it on in the <a href="%s">Stripe settings</a>.', 'reordere-lite-subcriptions-for-woocommerce'),
            esc_url(admin_url('admin.php?page=wc-settings&tab=checkout&section=stripe'))
        )) . '</p>';
    } else {
        echo '<p class="rorder-wizard__warn">' . esc_html__('Stripe with saved cards is not enabled.', 'reordere-lite-subcriptions-for-woocommerce') . '</p>';
        echo '<p>' . esc_html__('Automatic renewals need WooCommerce Stripe Payment Gateway with "Saved cards" on (cards and SEPA Direct Debit; iDEAL and Bancontact also need their "Save as SEPA" setting on), WooCommerce PayPal Payments with saved PayPal accounts or cards, or Razorpay. Other payment methods still work: the customer gets a payment link for each renewal.', 'reordere-lite-subcriptions-for-woocommerce') . '</p>';
    }
    echo '<table class="widefat striped"><thead><tr><th>' . esc_html__('Enabled payment method', 'reordere-lite-subcriptions-for-woocommerce') . '</th><th>' . esc_html__('Renewals', 'reordere-lite-subcriptions-for-woocommerce') . '</th></tr></thead><tbody>';
    if (!$gws) {
        echo '<tr><td colspan="2">' . esc_html__('No payment method is enabled yet.', 'reordere-lite-subcriptions-for-woocommerce') . ' <a href="' . esc_url(admin_url('admin.php?page=wc-settings&tab=checkout')) . '">' . esc_html__('Payment settings', 'reordere-lite-subcriptions-for-woocommerce') . '</a></td></tr>';
    }
    foreach ($gws as $g) {
        echo '<tr><td>' . esc_html($g['title']) . '</td><td>' . esc_html($g['auto'] ? __('Automatic', 'reordere-lite-subcriptions-for-woocommerce') : __('Payment link by email', 'reordere-lite-subcriptions-for-woocommerce')) . '</td></tr>';
    }
    echo '</tbody></table>';
    $mode = rorder_lite_setting('accounts');
    echo '<h2>' . esc_html__('Customer accounts', 'reordere-lite-subcriptions-for-woocommerce') . '</h2><fieldset>';
    printf('<p><label><input type="radio" name="accounts" value="require" %s> %s</label></p>', checked('auto' !== $mode, true, false), esc_html__('Require login: customers log in or create an account at checkout', 'reordere-lite-subcriptions-for-woocommerce'));
    printf('<p><label><input type="radio" name="accounts" value="auto" %s> %s</label></p>', checked('auto', $mode, false), esc_html__('Guest checkout: the account is created automatically from the email address', 'reordere-lite-subcriptions-for-woocommerce'));
    echo '</fieldset>';
}

function rorder_lite_wizard_step_product() {
    echo '<h2>' . esc_html__('Create your first subscription product', 'reordere-lite-subcriptions-for-woocommerce') . '</h2>';
    echo '<p>' . esc_html__('You can add images, a description and more plans in the product editor afterwards.', 'reordere-lite-subcriptions-for-woocommerce') . '</p>';
    echo '<table class="form-table" role="presentation">';
    echo '<tr><th><label for="rw-name">' . esc_html__('Product name', 'reordere-lite-subcriptions-for-woocommerce') . '</label></th><td><input id="rw-name" name="name" class="regular-text" required></td></tr>';
    echo '<tr><th><label for="rw-price">' . esc_html__('One-time price', 'reordere-lite-subcriptions-for-woocommerce') . '</label></th><td><input id="rw-price" name="price" type="number" min="0.01" step="0.01" required> ' . esc_html(get_woocommerce_currency_symbol()) . '</td></tr>';
    echo '<tr><th>' . esc_html__('One-time purchase', 'reordere-lite-subcriptions-for-woocommerce') . '</th><td><label><input type="checkbox" name="one_time" value="1" checked> ' . esc_html__('Also sell without a subscription', 'reordere-lite-subcriptions-for-woocommerce') . '</label></td></tr>';
    echo '</table><h3>' . esc_html__('Plans', 'reordere-lite-subcriptions-for-woocommerce') . '</h3>';
    echo '<table class="widefat rorder-wizard__plans"><thead><tr><th>' . esc_html__('Name', 'reordere-lite-subcriptions-for-woocommerce') . '</th><th>' . esc_html__('Every', 'reordere-lite-subcriptions-for-woocommerce') . '</th><th>' . esc_html__('Unit', 'reordere-lite-subcriptions-for-woocommerce') . '</th><th>' . esc_html__('Price', 'reordere-lite-subcriptions-for-woocommerce') . '</th><th>' . esc_html__('Badge', 'reordere-lite-subcriptions-for-woocommerce') . '</th></tr></thead><tbody>';
    $defaults = array(array(1, 'month', __('Most popular', 'reordere-lite-subcriptions-for-woocommerce')), array(3, 'month', ''), array(1, 'year', __('Best value', 'reordere-lite-subcriptions-for-woocommerce')));
    $units = array('day' => __('Day(s)', 'reordere-lite-subcriptions-for-woocommerce'), 'week' => __('Week(s)', 'reordere-lite-subcriptions-for-woocommerce'), 'month' => __('Month(s)', 'reordere-lite-subcriptions-for-woocommerce'), 'year' => __('Year(s)', 'reordere-lite-subcriptions-for-woocommerce'));
    foreach ($defaults as $i => $d) {
        /* translators: %d: plan number */
        $n = sprintf(__('Plan %d', 'reordere-lite-subcriptions-for-woocommerce'), $i + 1);
        echo '<tr>';
        printf('<td><input name="plans[%1$d][title]" aria-label="%2$s" placeholder="%3$s"></td>', (int) $i, esc_attr($n . ' – ' . __('name', 'reordere-lite-subcriptions-for-woocommerce')), esc_attr(ucfirst(rorder_lite_sf_every($d[0], $d[1]))));
        printf('<td><input name="plans[%1$d][count]" type="number" min="1" value="%2$d" style="width:70px" aria-label="%3$s"></td>', (int) $i, (int) $d[0], esc_attr($n . ' – ' . __('interval', 'reordere-lite-subcriptions-for-woocommerce')));
        printf('<td><select name="plans[%d][unit]" aria-label="%s">', (int) $i, esc_attr($n . ' – ' . __('unit', 'reordere-lite-subcriptions-for-woocommerce')));
        foreach ($units as $u => $l) {
            printf('<option value="%s" %s>%s</option>', esc_attr($u), selected($d[1], $u, false), esc_html($l));
        }
        echo '</select></td>';
        printf('<td><input name="plans[%1$d][price]" type="number" min="0" step="0.01" style="width:100px" aria-label="%2$s"></td>', (int) $i, esc_attr($n . ' – ' . __('price', 'reordere-lite-subcriptions-for-woocommerce')));
        printf('<td><input name="plans[%1$d][badge]" maxlength="30" value="%2$s" aria-label="%3$s"></td>', (int) $i, esc_attr($d[2]), esc_attr($n . ' – ' . __('badge', 'reordere-lite-subcriptions-for-woocommerce')));
        echo '</tr>';
    }
    echo '</tbody></table><p class="description">' . esc_html__('Leave the price empty to leave a plan out. Plan prices are charged every period; the "Save X%" badge is worked out against the one-time price.', 'reordere-lite-subcriptions-for-woocommerce') . '</p>';
}

function rorder_lite_wizard_step_layout() {
    $current = rorder_lite_setting('layout');
    echo '<h2>' . esc_html__('How should plans look on the product page?', 'reordere-lite-subcriptions-for-woocommerce') . '</h2><fieldset>';
    foreach (rorder_lite_sf_layouts() as $k => $label) {
        printf('<p><label><input type="radio" name="layout" value="%s" %s> %s</label></p>', esc_attr($k), checked($current, $k, false), esc_html($label));
    }
    echo '</fieldset><p><label>' . esc_html__('Accent colour', 'reordere-lite-subcriptions-for-woocommerce') . ' <input type="color" name="accent" value="' . esc_attr((string) rorder_lite_setting('accent')) . '"></label></p>';
    $id = (int) get_option('rorder_lite_wizard_product');
    $product = $id ? wc_get_product($id) : null;
    if ($product) {
        echo '<h3>' . esc_html__('Preview', 'reordere-lite-subcriptions-for-woocommerce') . '</h3><div class="rorder-wizard__preview">';
        echo rorder_lite_sf_render_selector($product, 'classic' !== $current ? $current : 'stacked'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts
        echo '</div>';
    }
    echo '<p class="description">' . esc_html__('More options (colours, corner radius, savings badges, shop price text) are under ReordeRe > Storefront.', 'reordere-lite-subcriptions-for-woocommerce') . '</p>';
}

function rorder_lite_wizard_step_done() {
    echo '<h2>' . esc_html__('You are ready to sell subscriptions', 'reordere-lite-subcriptions-for-woocommerce') . '</h2>';
    $id = (int) get_option('rorder_lite_wizard_product');
    $product = $id ? wc_get_product($id) : null;
    if ($product) {
        $plans = rorder_lite_sf_get_plans($product);
        $first = $plans ? reset($plans) : null;
        echo '<p><a class="button button-primary" href="' . esc_url($product->get_permalink()) . '">' . esc_html__('View the product', 'reordere-lite-subcriptions-for-woocommerce') . '</a> <a class="button" href="' . esc_url((string) get_edit_post_link($id)) . '">' . esc_html__('Edit the product', 'reordere-lite-subcriptions-for-woocommerce') . '</a></p>';
        echo '<p><label>' . esc_html__('Checkout link for the first plan (share it in emails or ads)', 'reordere-lite-subcriptions-for-woocommerce') . '<br><input type="url" readonly onfocus="this.select()" value="' . esc_attr(rorder_lite_sf_checkout_url($id, $first ? rorder_lite_sf_plan_ref($first) : '')) . '"></label></p>';
    }
    echo '<ul class="ul-disc">';
    echo '<li><a href="' . esc_url(admin_url('admin.php?page=rorder-lite-storefront')) . '">' . esc_html__('Storefront settings', 'reordere-lite-subcriptions-for-woocommerce') . '</a></li>';
    echo '<li><a href="' . esc_url(admin_url('post-new.php?post_type=product')) . '">' . esc_html__('Add another product', 'reordere-lite-subcriptions-for-woocommerce') . '</a></li>';
    echo '<li><a href="' . esc_url(admin_url('admin.php?page=wc-settings&tab=checkout')) . '">' . esc_html__('Payment settings', 'reordere-lite-subcriptions-for-woocommerce') . '</a></li>';
    echo '</ul>';
}
