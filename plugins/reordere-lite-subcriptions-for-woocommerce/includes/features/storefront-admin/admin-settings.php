<?php
/**
 * ReordeRe > Storefront: settings of this feature (plan selector look, cart/checkout, customer roles).
 *
 * @package ReordeRe Lite
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('admin_menu', function () {
    add_submenu_page(RORDER_LITE_SA_MENU, __('Storefront settings', 'reordere-lite-subcriptions-for-woocommerce'), __('Storefront', 'reordere-lite-subcriptions-for-woocommerce'), 'manage_woocommerce', 'rorder-lite-storefront', 'rorder_lite_settings_page');
}, 20);

add_action('admin_init', function () {
    register_setting('rorder_lite_settings_group', 'rorder_lite_settings', array('type' => 'array', 'sanitize_callback' => 'rorder_lite_sanitize_settings', 'default' => array()));
});
// Shop managers may save these settings too (options.php asks for manage_options by default).
add_filter('option_page_capability_rorder_lite_settings_group', function () {
    return 'manage_woocommerce';
});

function rorder_lite_settings_page() {
    if (!current_user_can('manage_woocommerce')) {
        return;
    }
    $name = function ($k) {
        return 'rorder_lite_settings[' . $k . ']';
    };
    $v = function ($k) {
        return rorder_lite_setting($k);
    };
    $roles = rorder_lite_assignable_roles();
    echo '<div class="wrap"><h1>' . esc_html__('Storefront settings', 'reordere-lite-subcriptions-for-woocommerce') . '</h1>';
    settings_errors();
    echo '<p><a class="button" href="' . esc_url(admin_url('admin.php?page=rorder-lite-setup')) . '">' . esc_html__('Run the setup wizard', 'reordere-lite-subcriptions-for-woocommerce') . '</a></p>';
    echo '<form method="post" action="options.php">';
    settings_fields('rorder_lite_settings_group');

    echo '<h2>' . esc_html__('Plan selector', 'reordere-lite-subcriptions-for-woocommerce') . '</h2><table class="form-table" role="presentation">';
    echo '<tr><th><label for="rl-layout">' . esc_html__('Layout', 'reordere-lite-subcriptions-for-woocommerce') . '</label></th><td><select id="rl-layout" name="' . esc_attr($name('layout')) . '">';
    foreach (rorder_lite_sf_layouts() as $k => $label) {
        printf('<option value="%s" %s>%s</option>', esc_attr($k), selected($v('layout'), $k, false), esc_html($label));
    }
    echo '</select><p class="description">' . esc_html__('Each product can override this under Product data > Inventory. Themes can override the markup with yourtheme/reordere-lite/plan-selector/<layout>.php. Variable products keep the classic views.', 'reordere-lite-subcriptions-for-woocommerce') . '</p></td></tr>';
    echo '<tr><th><label for="rl-choice">' . esc_html__('Preselected option', 'reordere-lite-subcriptions-for-woocommerce') . '</label></th><td><select id="rl-choice" name="' . esc_attr($name('default_choice')) . '">';
    printf('<option value="subscription" %s>%s</option>', selected($v('default_choice'), 'subscription', false), esc_html__('First subscription plan (one-time purchase listed last)', 'reordere-lite-subcriptions-for-woocommerce'));
    printf('<option value="one-time" %s>%s</option>', selected($v('default_choice'), 'one-time', false), esc_html__('One-time purchase (listed first)', 'reordere-lite-subcriptions-for-woocommerce'));
    echo '</select></td></tr>';
    $raw = get_option('rorder_lite_settings', array());
    printf('<tr><th><label for="rl-heading">%s</label></th><td><input id="rl-heading" class="regular-text" name="%s" value="%s" placeholder="%s"><p class="description">%s</p></td></tr>',
        esc_html__('Heading', 'reordere-lite-subcriptions-for-woocommerce'), esc_attr($name('heading')), esc_attr(is_array($raw) && isset($raw['heading']) ? $raw['heading'] : ''), esc_attr__('Choose how you want to buy', 'reordere-lite-subcriptions-for-woocommerce'),
        esc_html__('Shown above the plans when the product has no Subscription Title of its own.', 'reordere-lite-subcriptions-for-woocommerce'));
    $colours = array(
        'accent' => __('Accent colour', 'reordere-lite-subcriptions-for-woocommerce'),
        'text'   => __('Text colour', 'reordere-lite-subcriptions-for-woocommerce'),
        'border' => __('Border colour', 'reordere-lite-subcriptions-for-woocommerce'),
        'badge'  => __('Badge / ribbon colour', 'reordere-lite-subcriptions-for-woocommerce'),
    );
    foreach ($colours as $k => $label) {
        printf('<tr><th><label for="rl-%1$s">%2$s</label></th><td><input type="color" id="rl-%1$s" name="%3$s" value="%4$s"></td></tr>', esc_attr($k), esc_html($label), esc_attr($name($k)), esc_attr($v($k)));
    }
    printf('<tr><th><label for="rl-radius">%s</label></th><td><input type="number" id="rl-radius" min="0" max="40" name="%s" value="%d"> px</td></tr>', esc_html__('Corner radius', 'reordere-lite-subcriptions-for-woocommerce'), esc_attr($name('radius')), (int) $v('radius'));
    $checks = array(
        'show_savings'  => array(__('Savings badges', 'reordere-lite-subcriptions-for-woocommerce'), __('Show "Save X%" on plans cheaper than the one-time price, with the one-time price struck through.', 'reordere-lite-subcriptions-for-woocommerce')),
        'catalog_price' => array(__('Shop price text', 'reordere-lite-subcriptions-for-woocommerce'), __('Show "From $X / month" for subscription products in the shop, categories and product blocks.', 'reordere-lite-subcriptions-for-woocommerce')),
    );
    foreach ($checks as $k => $c) {
        printf('<tr><th>%1$s</th><td><label><input type="checkbox" name="%2$s" value="yes" %3$s> %4$s</label></td></tr>', esc_html($c[0]), esc_attr($name($k)), checked('yes', $v($k), false), esc_html($c[1]));
    }
    echo '</table>';

    echo '<h2>' . esc_html__('Cart and checkout', 'reordere-lite-subcriptions-for-woocommerce') . '</h2><table class="form-table" role="presentation">';
    printf('<tr><th>%1$s</th><td><label><input type="checkbox" name="%2$s" value="yes" %3$s> %4$s</label></td></tr>', esc_html__('Recurring totals', 'reordere-lite-subcriptions-for-woocommerce'), esc_attr($name('recurring_totals')), checked('yes', $v('recurring_totals'), false),
        esc_html__('Show the recurring amount, billing period and next payment date on the cart and checkout (classic and block).', 'reordere-lite-subcriptions-for-woocommerce'));
    echo '<tr><th>' . esc_html__('Customer accounts', 'reordere-lite-subcriptions-for-woocommerce') . '</th><td><fieldset>';
    printf('<p><label><input type="radio" name="%s" value="require" %s> %s</label></p>', esc_attr($name('accounts')), checked('auto' !== $v('accounts'), true, false), esc_html__('Require login: the customer logs in or creates an account (username/password) at checkout', 'reordere-lite-subcriptions-for-woocommerce'));
    printf('<p><label><input type="radio" name="%s" value="auto" %s> %s</label></p>', esc_attr($name('accounts')), checked('auto', $v('accounts'), false), esc_html__('Guest checkout: the account is created automatically from the email address (a set-password email is sent)', 'reordere-lite-subcriptions-for-woocommerce'));
    echo '<p class="description">' . esc_html__('A subscription always belongs to an account, so the customer can manage it and renewals can be charged.', 'reordere-lite-subcriptions-for-woocommerce') . '</p></fieldset></td></tr></table>';

    echo '<h2>' . esc_html__('Customer roles', 'reordere-lite-subcriptions-for-woocommerce') . '</h2><table class="form-table" role="presentation">';
    $role_fields = array(
        'role_active'   => array(__('Role while a subscription is active', 'reordere-lite-subcriptions-for-woocommerce'), __('Added when a subscription becomes active (on hold and pending cancellation still count). Other roles are kept; administrators are never changed. Only customer-level roles (no capability beyond reading) can be chosen.', 'reordere-lite-subcriptions-for-woocommerce')),
        'role_inactive' => array(__('Role when no subscription is active', 'reordere-lite-subcriptions-for-woocommerce'), __('When the last active subscription is cancelled, paused, expires or becomes inactive, the active role is removed and this role is added.', 'reordere-lite-subcriptions-for-woocommerce')),
    );
    foreach ($role_fields as $k => $f) {
        printf('<tr><th><label for="rl-%1$s">%2$s</label></th><td><select id="rl-%1$s" name="%3$s"><option value="">%4$s</option>', esc_attr($k), esc_html($f[0]), esc_attr($name($k)), esc_html__('Do not change roles', 'reordere-lite-subcriptions-for-woocommerce'));
        foreach ($roles as $rk => $rn) {
            printf('<option value="%s" %s>%s</option>', esc_attr($rk), selected($v($k), $rk, false), esc_html($rn));
        }
        echo '</select><p class="description">' . esc_html($f[1]) . '</p></td></tr>';
    }
    echo '</table>';
    submit_button();
    echo '</form></div>';
}
