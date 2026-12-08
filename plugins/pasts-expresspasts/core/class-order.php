<?php
if (!defined('ABSPATH')) {
    exit;
}

class Pasts_Express_Order
{
    public const BOX_SIZES = array('XXS' => 1, 'XS' => 2, 'S' => 3, 'M' => 4, 'L' => 5, 'XL' => 6, 'XXL' => 7);
    private static $pasts_express_configs;

    public static function pasts_express_load_admin_scripts($hook)
    {
        global $post;

        if ($hook == 'post-new.php' || $hook == 'post.php') {
            if ($post->post_type === 'shop_order') {
                wp_enqueue_script('pasts_express_post_admin_order', plugins_url('/assets/js/pasts-express-admin-order.js', Pasts_Express_Core::$main_file_path), array('jquery'), PASTS_EXPRESS_VERSION, true);
            }
        }
    }

    public static function pasts_express_after_rate_description($method, $index)
    {
        if (is_cart()) return; // Exit on cart page

        $customer = WC()->session->get('customer');
        if (!isset($customer['country'])) {
            return;
        }

        $shipping_settings = Pasts_Express_Core::get_settings();
        if (!isset($shipping_settings['prices_' . $customer['country']])) {
            return;
        }

        $rate_settings = json_decode($shipping_settings['prices_' . $customer['country']]);
        self::get_configs();

        foreach (self::$pasts_express_configs['method_params'] as $ship_method_values) {
            if (!$ship_method_values['is_shipping_method']) continue;

            if (!empty($rate_settings->{$ship_method_values['key'] . "_description"}) && $method->id === 'post_' . $ship_method_values['key']) {
                echo '<span class="pasts-express-shipping-description">' . wp_kses_post($rate_settings->{$ship_method_values['key'] . "_description"}) . '</span>';
            }
        }
    }

    public static function pasts_express_after_rate_terminals($method)
    {
        // Terminal selector is rendered as a separate checkout/cart field after the shipping methods.
        // This method is kept for backwards compatibility, but is no longer hooked to woocommerce_after_shipping_rate.
    }

    private static function pasts_express_get_checkout_country()
    {
        $customer = WC()->session->get('customer');
        $country = 'LV';

        if (!empty($customer['shipping_country'])) {
            $country = $customer['shipping_country'];
        } elseif (!empty($customer['country'])) {
            $country = $customer['country'];
        }

        $country = mb_strtoupper((string)$country);

        if (!in_array($country, array('LV', 'LT', 'EE'), true)) {
            $country = 'LV';
        }

        return $country;
    }

    private static function pasts_express_get_selected_terminal_shipping_method()
    {
        $selected_shipping_methods = WC()->session->get('chosen_shipping_methods');

        if (empty($selected_shipping_methods)) {
            return '';
        }

        if (!is_array($selected_shipping_methods)) {
            $selected_shipping_methods = array($selected_shipping_methods);
        }

        foreach ($selected_shipping_methods as $selected_shipping_method) {
            $selected_shipping_method = is_scalar($selected_shipping_method) ? (string)$selected_shipping_method : '';

            if (in_array($selected_shipping_method, array('post_pt', 'post_po'), true)) {
                return $selected_shipping_method;
            }
        }

        return '';
    }

    public static function pasts_express_after_shipping_methods_terminal_field()
    {
        $selected_shipping_method = self::pasts_express_get_selected_terminal_shipping_method();

        if (!in_array($selected_shipping_method, array('post_pt', 'post_po'), true)) {
            return;
        }

        $country = self::pasts_express_get_checkout_country();
        $terminal_id = WC()->session->get('post_terminal_id');
        $terminal_id = is_scalar($terminal_id) ? (string)$terminal_id : '';

        if ($selected_shipping_method === 'post_po') {
            $label = Pasts_Express_Core::get_checkout_location_label('post_po');
            $terminal_options = Pasts_Express_Terminals::get_terminals_options($terminal_id, $country, 'post');
        } else {
            $label = Pasts_Express_Core::get_checkout_location_label('post_pt');
            $terminal_options = Pasts_Express_Terminals::get_terminals_options($terminal_id, $country);
        }

        if (empty($terminal_options)) {
            return;
        }

        echo '<tr class="pasts-express-terminal-selection-row">';
        echo '<th>' . esc_html($label) . '</th>';
        echo '<td data-title="' . esc_attr($label) . '">';
        echo wp_kses($terminal_options, Pasts_Express_Helper::get_allowed_html(true));
        echo '</td>';
        echo '</tr>';
    }

    /**
     * Restrict Post Shipping methods if cart products has restricted categories
     */
    public static function pasts_express_restrict_shipping_methods_by_cats($rates)
    {
        if (!is_array($rates)) {
            return array();
        }

        global $woocommerce;
        self::get_configs();
        $settings = get_option(self::$pasts_express_configs['settings_key']);
        $cart_categories_ids = array();

        foreach ($woocommerce->cart->get_cart() as $cart_item) {
            $cats = get_the_terms($cart_item['product_id'], 'product_cat');
            if (empty($cats)) {
                continue;
            }
            foreach ($cats as $cat) {
                $cart_categories_ids[] = $cat->term_id;
                if ($cat->parent != 0) {
                    $cart_categories_ids[] = $cat->parent;
                }
            }
        }
        $cart_categories_ids = array_unique($cart_categories_ids);

        $restricted_categories = $settings['restricted_categories'] ?? array();
        if (!is_array($restricted_categories)) {
            $restricted_categories = [$restricted_categories];
        }

        if (!empty($restricted_categories)) {
            foreach ($cart_categories_ids as $cart_product_categories_id) {
                if (in_array($cart_product_categories_id, $restricted_categories)) {
                    foreach (self::$pasts_express_configs['method_params'] as $ship_method => $ship_method_values) {
                        if (!$ship_method_values['is_shipping_method']) continue;
                        unset($rates['post_' . $ship_method_values['key']]);
                    }
                    break;
                }
            }
        }

        return $rates;
    }

    public static function pasts_express_add_terminal_id_to_order($order_id)
    {
        if (!self::has_valid_checkout_nonce()) {
            return;
        }

        $is_hpos_enabled = class_exists(\Automattic\WooCommerce\Utilities\OrderUtil::class) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
        if ($is_hpos_enabled) {
            $wc_order = wc_get_order($order_id);
        }

        self::get_configs();

        $terminal_input = filter_input(INPUT_POST, 'post_terminal', FILTER_DEFAULT);
        if (is_string($terminal_input) && $order_id) {
            $terminal_id = wc_clean($terminal_input);
            if ($is_hpos_enabled) {
                $wc_order->update_meta_data(self::$pasts_express_configs['meta_keys']['terminal_id'], $terminal_id);
            } else {
                update_post_meta($order_id, self::$pasts_express_configs['meta_keys']['terminal_id'], $terminal_id);
            }
        }

        $shipping_methods_input = filter_input(INPUT_POST, 'shipping_method', FILTER_DEFAULT, FILTER_REQUIRE_ARRAY);
        if (is_array($shipping_methods_input)) {
            $shipping_methods = array_map(
                static function ($method) {
                    return is_scalar($method) ? wc_clean((string) $method) : '';
                },
                $shipping_methods_input
            );
            foreach ($shipping_methods as $ship_method) {
                foreach (self::$pasts_express_configs['method_params'] as $method_values) {
                    if (!$method_values['is_shipping_method']) continue;
                    if ($ship_method == "post_" . $method_values['key']) {
                        if ($is_hpos_enabled) {
                            $wc_order->update_meta_data(self::$pasts_express_configs['meta_keys']['method'], $ship_method);
                        } else {
                            update_post_meta($order_id, self::$pasts_express_configs['meta_keys']['method'], $ship_method);
                        }
                        break;
                    }
                }
            }
        }

        if ($is_hpos_enabled) {
            $wc_order->save();
        }

        self::pasts_express_add_order_note($order_id, $wc_order ?? null);
    }

    public static function pasts_express_validate_order($posted)
    {
        $packages = WC()->shipping->get_packages();
        $chosen_methods = WC()->session->get('chosen_shipping_methods');
        if (is_array($chosen_methods) && in_array('post', $chosen_methods)) {
            foreach ($packages as $i => $package) {
                if ($chosen_methods[$i] != 'post') {
                    continue;
                }

                $shipping_settings = Pasts_Express_Core::get_settings();
                $weightLimit = (int)$shipping_settings['weight'];
                $weight = 0;
                foreach ($package['contents'] as $item_id => $values) {
                    $_product = $values['data'];
                    $weight = $weight + $_product->get_weight() * $values['quantity'];
                }

                $weight = wc_get_weight($weight, 'kg');
                if ($weight > $weightLimit) {
                    /* translators: 1: actual weight in kg, 2: allowed max weight in kg, 3: shipping method label */
                    $message = sprintf(__('Sorry, %1$d kg exceeds the maximum weight of %2$d kg for %3$s', 'pasts-expresspasts'), $weight, $weightLimit, __('Post shipping', 'pasts-expresspasts'));
                    $messageType = "error";
                    if (!wc_has_notice($message, $messageType)) {
                        wc_add_notice($message, $messageType);
                    }
                }
            }
        }
    }

    public static function pasts_express_show_selected_terminal($order)
    {
        self::get_configs();
        $send_method = self::get_post_method($order);

        foreach (self::$pasts_express_configs['method_params'] as $method_key => $method_values) {
            if (!$method_values['is_shipping_method']) continue;
            if ($send_method != 'post_' . $method_values['key']) continue;

            if ($method_values['key'] == 'pt' || $method_values['key'] == 'po' || $method_values['key'] == 'ck') {
                echo '<p>' . esc_html($method_values['title']) . ': ' . esc_html(Pasts_Express_Terminals::get_terminal_address($order)) . '</p>';
            }
        }
    }

    /**
     * Add custom order meta data to make it accessible in Order preview template
     */
    public static function pasts_express_admin_order_add_custom_meta_data($data, $order)
    {
        self::get_configs();
        $send_method = self::get_post_method($order);

        foreach (self::$pasts_express_configs['method_params'] as $method_key => $method_values) {
            if (!$method_values['is_shipping_method']) continue;
            if ($send_method != 'post_' . $method_values['key']) continue;

            if ($method_values['key'] == 'pt' || $method_values['key'] == 'po') {
                $data['shipping_via'] = $method_values['title'] . ': ' . Pasts_Express_Terminals::get_terminal_address($order);
            }
        }

        if ($send_method) {
            $data['post_barcode'] = $order->get_meta(self::$pasts_express_configs['meta_keys']['barcode']);
        }

        return $data;
    }

    public static function pasts_express_bulk_actions($actions)
    {
        $actions['pasts_express_labels'] = __('Print labels', 'pasts-expresspasts');
        $actions['pasts_express_manifest'] = __('Print manifest', 'pasts-expresspasts');
        return $actions;
    }

    public static function pasts_express_handle_bulk_actions($redirect_to, $action, $ids)
    {
        $order_ids = is_array($ids) ? array_values(array_filter(array_map('absint', $ids))) : array();

        if ($action == "pasts_express_labels") {
            $pasts_express_labels = new Pasts_Express_Labels();
            $pasts_express_labels->print_labels($order_ids);
            return 0;
        }

        if ($action == "pasts_express_manifest") {
            $wc_shipping = new WC_Shipping();
            $post = new Pasts_Express_Shipping_Method();
            $post->printBulkManifests($order_ids);
            return 0;
        }

        return $redirect_to;
    }

    public static function pasts_express_label_actions()
    {
        if (!current_user_can('edit_shop_orders')) {
            wp_die(esc_html__('You do not have permission to perform this action.', 'pasts-expresspasts'));
        }
        check_admin_referer('pasts_express_labels', 'pasts_express_labels_nonce');

        $regenerate = false;
        $process = self::get_request_value('process');
        if ($process === 'regenerate') {
            $regenerate = true;
        }
        $post_ids = self::get_request_order_ids();

        $pasts_express_labels = new Pasts_Express_Labels();
        $pasts_express_labels->print_labels($post_ids, true, $regenerate);
    }

    public static function pasts_express_manifest_actions()
    {
        if (!current_user_can('edit_shop_orders')) {
            wp_die(esc_html__('You do not have permission to perform this action.', 'pasts-expresspasts'));
        }
        check_admin_referer('pasts_express_manifest', 'pasts_express_manifest_nonce');

        $post_ids = self::get_request_order_ids();

        $wc_shipping = new WC_Shipping();
        $post = new Pasts_Express_Shipping_Method();
        $post->printBulkManifests($post_ids);
    }

    public static function pasts_express_generate_label()
    {
        if (current_user_can('edit_shop_orders') && check_admin_referer('woocommerce-mark-order-status')) {
            $order_id = isset($_GET['order_id']) ? absint(wp_unslash($_GET['order_id'])) : 0;
            if (!$order_id) {
                wp_safe_redirect(wp_get_referer() ? wp_get_referer() : admin_url('edit.php?post_type=shop_order'));
                exit;
            }
            $pasts_express_labels = new Pasts_Express_Labels();
            $pasts_express_labels->print_labels(array($order_id), false);
        }
        wp_safe_redirect(wp_get_referer() ? wp_get_referer() : admin_url('edit.php?post_type=shop_order'));
        exit;
    }

    /**
     * Add weight to order
     */
    public static function pasts_express_add_cart_weight($order_id)
    {
        global $woocommerce;
        $weight = $woocommerce->cart->cart_contents_weight;
        if (class_exists(\Automattic\WooCommerce\Utilities\OrderUtil::class) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()) {
            $wc_order = wc_get_order($order_id);
            $wc_order->update_meta_data('_cart_weight', $weight);
            $wc_order->save();
        } else {
            update_post_meta($order_id, '_cart_weight', $weight);
        }
    }

    /**
     * Display and edit Post info on the order edit page
     */
    public static function pasts_express_admin_order_display($order, $print_barcode = true)
    {
        self::get_configs();
        $send_method = self::get_post_method($order);
        $is_post = false;
        foreach (self::$pasts_express_configs['method_params'] as $ship_values) {
            if (!$ship_values['is_shipping_method']) continue;

            if ($send_method == 'post_' . $ship_values['key']) {
                $is_post = true;
            }
        }

        if (!$is_post && $send_method !== 'post_c') return;
        global $post_type;
        $only_in_order = true;
        $page = self::get_request_value('page');
        if (
            ($page !== '' && $page != 'wc-orders')
            || strpos($send_method, 'post') === false
            || isset($post_type) && $post_type != 'shop_order'
        ) {
            $only_in_order = false;
        }

        if ($only_in_order) {
            echo '<br class="clear"/>';
            echo '<hr style="margin-top:20px;">';
            echo '<h4>' . esc_html__('Post shipping', 'pasts-expresspasts') . '</h4>';
        }

        echo '<div class="address">';
        foreach (self::$pasts_express_configs['method_params'] as $ship_values) {
            if (!$ship_values['is_shipping_method']) continue;
            if ($send_method != 'post_' . $ship_values['key']) continue;

            $field_value = $order->get_formatted_shipping_address();
            if ($ship_values['key'] == 'pt' || $ship_values['key'] == 'po' || $ship_values['key'] == 'ck') {
                $field_value = Pasts_Express_Terminals::get_terminal_address($order);
            }

            echo '<p><strong class="title">' . esc_html($ship_values['title']) . ':</strong> ' . wp_kses_post($field_value) . '</p>';
        }
        if ($send_method == 'post_c') {
            $field_value = $order->get_formatted_shipping_address();
            echo '<p><strong class="title">' . esc_html__('Pasts courier delivery', 'pasts-expresspasts') . ':</strong> ' . wp_kses_post($field_value) . '</p>';
        }

        if ($print_barcode) {
            $barcode = $order->get_meta('_pasts_express_barcode') ?? '';
            echo esc_html($barcode);
        }
        echo '</div>';

        if (!$only_in_order) {
            return;
        }

        echo '<div class="edit_address">';
        if (in_array($send_method, ['post_pt', 'post_po'])) {
            if ($send_method == 'post_pt') {
                $values = array(
                    'terminal_key' => 'terminal',
                    'change_title' => __('Change parcel terminal', 'pasts-expresspasts'),
                );
            } else {
                $values = array(
                    'terminal_key' => 'post',
                    'change_title' => __('Change Post Customer Service Locations', 'pasts-expresspasts'),
                );
            }

            $all_terminals = Pasts_Express_Terminals::get_terminals_list($values['terminal_key']);
            $selected_terminal = class_exists(\Automattic\WooCommerce\Utilities\OrderUtil::class) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() || $order instanceof WC_Order
                ? $order->get_meta(self::$pasts_express_configs['meta_keys']['terminal_id'])
                : get_post_meta($order->get_id(), self::$pasts_express_configs['meta_keys']['terminal_id'], true);
            $order_country = $order->get_shipping_country();
            if (empty($order_country)) {
                $order_country = $order->get_billing_country();
            }

            echo '<p class="form-field-wide">';
            echo '<label for="post_terminal">' . esc_html($values['change_title']) . '</label>';
            echo '<input type="hidden" id="post-order-country" value="' . esc_attr($order_country) . '">';
            echo '<select id="post_terminal" class="select short" name="post_terminal_id">';
            echo '<option>-</option>';
            foreach ($all_terminals as $country => $country_terminals) {
                foreach ($country_terminals as $county => $terminals) {
                    echo '<optgroup data-country="' . esc_attr($country) . '" label="' . esc_attr($county) . '">';
                    foreach ($terminals as $terminal_id => $terminal_name) {
                        $selected = (($terminal_id == $selected_terminal) && ($country == $order_country)) ? 'selected' : '';
                        echo '<option value="' . esc_attr($terminal_id) . '" ' . selected($selected, 'selected', false) . '>' . esc_html($terminal_name) . '</option>';
                    }
                    echo '</optgroup>';
                }
            }
            echo '</select>';
            echo '</p>';
        } else {
            echo esc_html__('The delivery address is changed in the fields above', 'pasts-expresspasts');
        }

        echo '</div>';
        echo '<hr style="margin-top:20px;">';
    }

    public static function admin_order_box_size_display($order)
    {
        $order_id = $order->get_id();
        $method = self::get_post_method($order);

        if ($method !== 'post_pt') {
            return;
        }

        self::get_configs();
        $is_hpos_enabled = class_exists(\Automattic\WooCommerce\Utilities\OrderUtil::class) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();

        $terminal_id = $is_hpos_enabled
            ? $order->get_meta(self::$pasts_express_configs['meta_keys']['terminal_id'])
            : get_post_meta($order_id, self::$pasts_express_configs['meta_keys']['terminal_id'], true);

        if (substr($terminal_id, 0, 4) === 'ext_') {
            $sizes = array();
            $terminals = Pasts_Express_Terminals::read_ext_terminals_file();
            if (is_array($terminals) && $terminal_id) {
                foreach ($terminals as $terminal) {
                    if ($terminal['id'] == $terminal_id) {
                        $sizes = $terminal['sizes'] ?? array();
                        break;
                    }
                }
            }

            uksort($sizes, function ($a, $b) {
                if (!isset(self::BOX_SIZES[$a]) || !isset(self::BOX_SIZES[$b])) {
                    return 0;
                }
                if (self::BOX_SIZES[$a] > self::BOX_SIZES[$b]) {
                    return 1;
                }
                return -1;
            });
        } else {
            $order_country = $order->get_shipping_country();
            if (empty($order_country)) {
                $order_country = $order->get_billing_country();
            }
            $order_country = mb_strtoupper($order_country);

            if ($order_country !== 'LT') {
                return;
            }

            $sizes = array(
                'Small'  => _x('Small', 'Box size', 'pasts-expresspasts'),
                'Medium' => _x('Medium', 'Box size', 'pasts-expresspasts'),
                'Large'  => _x('Large', 'Box size', 'pasts-expresspasts'),
            );
        }

        $selected_box_size = $order->get_meta(self::$pasts_express_configs['meta_keys']['box_size']);

        $size_is_selected = !empty($selected_box_size);
        $selected_hidden_attr = $size_is_selected ? '' : 'hidden';
        $edit_hidden_attr = $size_is_selected ? '' : 'hidden';
        $select_hidden_attr = $size_is_selected ? 'hidden' : '';
        $edit_button_style = 'margin-left:2px;font-family:Dashicons;text-decoration:none;';
        $box_select_style = 'max-width:100%;';

        ob_start();
        ?>
        <span id="selected_box_size_<?php echo esc_attr((string)$order_id); ?>" <?php echo esc_attr($selected_hidden_attr); ?>><?php echo esc_html($selected_box_size); ?></span>
        <a id="edit_box_size_<?php echo esc_attr((string)$order_id); ?>" class="edit_box_size" href="#<?php echo esc_attr((string)$order_id); ?>" style="<?php echo esc_attr($edit_button_style); ?>" aria-label="<?php echo esc_attr__('Edit box size', 'pasts-expresspasts'); ?>" <?php echo esc_attr($edit_hidden_attr); ?>>&#xf464;</a>
        <label for="box_size_<?php echo esc_attr((string)$order_id); ?>"></label>
        <select id="box_size_<?php echo esc_attr((string)$order_id); ?>" data-order="<?php echo esc_attr((string)$order_id); ?>" name="box_size" class="select box_size" style="<?php echo esc_attr($box_select_style); ?>" <?php echo esc_attr($select_hidden_attr); ?>>
            <option value=""><?php echo esc_html__('Select', 'pasts-expresspasts'); ?></option>
            <?php foreach ($sizes as $size => $size_label) : ?>
                <?php $selected = ($selected_box_size == $size) ? 'selected' : ''; ?>
                <?php $size_label = ($size_label == $size) ? $size_label : "$size - $size_label"; ?>
                <option value="<?php echo esc_attr((string)$size); ?>" <?php echo selected($selected, 'selected', false); ?>><?php echo esc_html($size_label); ?></option>
            <?php endforeach; ?>
        </select>
        <?php
        $html = ob_get_contents();
        ob_end_clean();

        echo wp_kses($html, Pasts_Express_Helper::get_allowed_html());
    }


    public static function pasts_express_set_box_size($request)
    {
        self::get_configs();

        $order_id = absint($request['order_id']);
        $box_size = sanitize_text_field((string)$request['box_size']);
        if (!$order_id) {
            return new WP_Error('invalid_order', __('Invalid order id.', 'pasts-expresspasts'), array('status' => 400));
        }
        if ($box_size !== '' && !preg_match('/^[A-Za-z0-9 _-]{1,32}$/', $box_size)) {
            return new WP_Error('invalid_box_size', __('Invalid box size.', 'pasts-expresspasts'), array('status' => 400));
        }

        $wc_order = wc_get_order($order_id);
        if (!$wc_order) {
            return new WP_Error('order_not_found', __('Order not found.', 'pasts-expresspasts'), array('status' => 404));
        }
        $wc_order->update_meta_data(self::$pasts_express_configs['meta_keys']['box_size'], wc_clean($box_size));
        $wc_order->save();

        return new WP_REST_Response(array(
            'order_id' => $order_id,
            'box_size' => $box_size,
        ), 200);
    }

    public static function pasts_express_admin_order_save_post($post_id)
    {
        global $post_type;
        if ($post_type != 'shop_order') {
            return $post_id;
        }
        if (!self::has_valid_admin_order_nonce()) {
            return $post_id;
        }

        self::get_configs();

        $terminal_input = filter_input(INPUT_POST, 'post_terminal_id', FILTER_DEFAULT);
        if (is_string($terminal_input)) {
            $terminal_id = wc_clean($terminal_input);
            update_post_meta($post_id, self::$pasts_express_configs['meta_keys']['terminal_id'], $terminal_id);
        }

        return $post_id;
    }

    public static function pasts_express_admin_order_save($order_id)
    {
        self::get_configs();
        if (!self::has_valid_admin_order_nonce()) {
            return;
        }

        $terminal_input = filter_input(INPUT_POST, 'post_terminal_id', FILTER_DEFAULT);
        if (!is_string($terminal_input)) {
            return;
        }

        $terminal_id = wc_clean($terminal_input);
        $wc_order = wc_get_order($order_id);
        if (!$wc_order) {
            return;
        }
        $wc_order->update_meta_data(self::$pasts_express_configs['meta_keys']['terminal_id'], $terminal_id);
        $wc_order->save();

        self::pasts_express_add_order_note($order_id, $wc_order);
    }

    public static function pasts_express_checkout_validate_terminal()
    {
        if (!self::has_valid_checkout_nonce()) {
            return;
        }

        $messages = array(
            'pt' => __('Please select parcel terminal.', 'pasts-expresspasts'),
            'po' => __('Please select Post Customer Service Location.', 'pasts-expresspasts'),
            'ck' => __('Please select CircleK station.', 'pasts-expresspasts'),
        );

        $shipping_methods_input = filter_input(INPUT_POST, 'shipping_method', FILTER_DEFAULT, FILTER_REQUIRE_ARRAY);
        $shipping_methods = is_array($shipping_methods_input)
            ? array_map(
                static function ($method) {
                    return is_scalar($method) ? wc_clean((string) $method) : '';
                },
                $shipping_methods_input
            )
            : array();
        $post_terminal_input = filter_input(INPUT_POST, 'post_terminal', FILTER_DEFAULT);
        $post_terminal = is_string($post_terminal_input) ? wc_clean($post_terminal_input) : '';

        foreach ($messages as $key => $message) {
            if (in_array('post_' . $key, $shipping_methods, true)) {
                if (empty($post_terminal)) {
                    wc_add_notice($message, 'error');
                }
            }
        }
    }

    public static function pasts_express_add_order_note($order_id, $order = null)
    {
        if (!isset($order) || !$order instanceof WC_Order) {
            $order = wc_get_order($order_id);
        }

        self::get_configs();
        $send_method = self::get_post_method($order);

        foreach (self::$pasts_express_configs['method_params'] as $method_values) {
            if (!$method_values['is_shipping_method']) continue;
            if ($send_method != 'post_' . $method_values['key']) continue;

            if ($method_values['key'] == 'pt' || $method_values['key'] == 'po') {
                $order->add_order_note('<b>' . $method_values['title'] . '</b>' . ':<br>' . Pasts_Express_Terminals::get_terminal_address($order));
            }
        }
    }

    private static function get_request_value($key)
    {
        $value = filter_input(INPUT_GET, $key, FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        if (null === $value || false === $value) {
            $value = filter_input(INPUT_POST, $key, FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        }

        return is_string($value) ? sanitize_text_field($value) : '';
    }

    private static function get_request_order_ids()
    {
        $post_ids = filter_input(INPUT_GET, 'post', FILTER_DEFAULT, FILTER_REQUIRE_ARRAY);
        if (!is_array($post_ids)) {
            $post_ids = filter_input(INPUT_POST, 'post', FILTER_DEFAULT, FILTER_REQUIRE_ARRAY);
        }
        if (!is_array($post_ids)) {
            $single_post_id = filter_input(INPUT_GET, 'post', FILTER_DEFAULT);
            if (null === $single_post_id || false === $single_post_id) {
                $single_post_id = filter_input(INPUT_POST, 'post', FILTER_DEFAULT);
            }
            if (null !== $single_post_id && false !== $single_post_id) {
                $post_ids = array($single_post_id);
            } else {
                $post_ids = array();
            }
        }

        return array_values(array_filter(array_map('absint', $post_ids)));
    }

    private static function has_valid_checkout_nonce()
    {
        $nonce = filter_input(INPUT_POST, 'woocommerce-process-checkout-nonce', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        if (!is_string($nonce) || $nonce === '') {
            return false;
        }

        return wp_verify_nonce(sanitize_text_field($nonce), 'woocommerce-process_checkout') !== false;
    }

    private static function has_valid_admin_order_nonce()
    {
        $nonce = filter_input(INPUT_POST, 'woocommerce_meta_nonce', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        if (is_string($nonce) && $nonce !== '') {
            return wp_verify_nonce(sanitize_text_field($nonce), 'woocommerce_save_data') !== false;
        }

        $fallback_nonce = filter_input(INPUT_POST, 'meta-box-order-nonce', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        if (is_string($fallback_nonce) && $fallback_nonce !== '') {
            return wp_verify_nonce(sanitize_text_field($fallback_nonce), 'meta-box-order') !== false;
        }

        return false;
    }

    private static function get_post_method($order)
    {
        self::get_configs();
        $wc_order = $order instanceof WC_Order
            ? $order
            : wc_get_order($order->get_id());
        $send_method = "";
        foreach ($wc_order->get_items('shipping') as $shipping_item_obj) {
            $send_method = $shipping_item_obj->get_method_id();
        }
        if ($send_method == 'post' || $send_method == 'pasts-expresspasts') {
            if (class_exists(\Automattic\WooCommerce\Utilities\OrderUtil::class) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()) {
                $send_method = $wc_order->get_meta(self::$pasts_express_configs['meta_keys']['method']);
            } else {
                $send_method = get_post_meta($order->get_id(), self::$pasts_express_configs['meta_keys']['method'], true);
            }
        }
        return $send_method;
    }

    private static function get_configs()
    {
        if (!isset(self::$pasts_express_configs)) {
            self::$pasts_express_configs = Pasts_Express_Core::get_configs();
        }
    }
}
