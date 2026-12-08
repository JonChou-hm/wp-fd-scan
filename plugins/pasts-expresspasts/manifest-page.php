<?php
if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

if (!function_exists('pasts_express_render_manifest_page')) {
    function pasts_express_render_manifest_page()
    {
        // Prepare
        $shipping_settings = Pasts_Express_Core::get_settings();
        $configs = Pasts_Express_Core::get_configs();
        $page_params = Pasts_Express_Manifest::page_params();

        $orders_data = Pasts_Express_Manifest::page_get_orders();
        $selected_orders = array();
        if (isset($_COOKIE['pasts_express_checked'])) {
            $cookie_raw = sanitize_text_field(wp_unslash($_COOKIE['pasts_express_checked']));
            $cookie_value = json_decode($cookie_raw, true);
            if (is_array($cookie_value)) {
                $selected_orders = array_values(array_filter(array_map('absint', $cookie_value)));
            }
        }
        $manifest_enabled = !isset($shipping_settings['manifest_enable']) || $shipping_settings['manifest_enable'] === 'yes';
        $colspan = ($manifest_enabled) ? 10 : 9;

        $default_pickup_from = !empty($shipping_settings['pick_up_start'])
            ? Pasts_Express_Helper::get_formated_time($shipping_settings['pick_up_start'], '08:00')
            : '08:00';
        $default_pickup_until = !empty($shipping_settings['pick_up_end'])
            ? Pasts_Express_Helper::get_formated_time($shipping_settings['pick_up_end'], '17:00')
            : '17:00';

        $pickup_from_minutes = ((int) substr($default_pickup_from, 0, 2) * 60) + (int) substr($default_pickup_from, 3, 2);
        $pickup_until_minutes = ((int) substr($default_pickup_until, 0, 2) * 60) + (int) substr($default_pickup_until, 3, 2);
        if ($pickup_from_minutes < 480 || $pickup_from_minutes > 900) {
            $default_pickup_from = '08:00';
            $pickup_from_minutes = 480;
        }
        if ($pickup_until_minutes > 1020 || $pickup_until_minutes - $pickup_from_minutes < 120) {
            $pickup_until_minutes = min(1020, $pickup_from_minutes + 120);
            $default_pickup_until = sprintf('%02d:%02d', (int) floor($pickup_until_minutes / 60), $pickup_until_minutes % 60);
        }

        $default_pickup_date = current_time('Y-m-d');
        $default_pickup_timestamp = current_time('timestamp');
        if ((int) wp_date('N', $default_pickup_timestamp) > 5 || $default_pickup_timestamp > strtotime($default_pickup_date . ' ' . $default_pickup_until)) {
            do {
                $default_pickup_timestamp = strtotime('+1 day', $default_pickup_timestamp);
            } while ((int) wp_date('N', $default_pickup_timestamp) > 5);
            $default_pickup_date = wp_date('Y-m-d', $default_pickup_timestamp);
        }

        // Append custom css and js
        do_action('pasts_express_admin_manifest_head');
?>
<div class="wrap page-pasts-express-manifest">
    <h1><?php esc_html_e('Pasts Courier & Locker', 'pasts-expresspasts'); ?></h1>
    <?php
    $label_order_id = absint((string) filter_input(INPUT_GET, 'label', FILTER_SANITIZE_NUMBER_INT));
    if ($label_order_id) {
        $wc_order = wc_get_order($label_order_id);
        if ($wc_order instanceof WC_Order) {
        foreach ($wc_order->get_items() as $item_id => $item) {
            foreach ($wc_order->get_items('shipping') as $items_id => $items) {
                $shipping_method = $items->get_method_id();
            }
            if ($item->get_product()->get_weight() == '' && !in_array($shipping_method, array('post', 'pasts-expresspasts'), true)) {
                /* translators: 1: order id, 2: product name, 3: validation message */
                echo '<div class="error"><p>' . sprintf(esc_html__('Order #%1$s Product %2$s - %3$s', 'pasts-expresspasts'), esc_html((string) $label_order_id), esc_html($item->get_name()), esc_html__('Package content weight cannot be empty', 'pasts-expresspasts')) . '</p></div>';
            }
            $order_country = $wc_order->get_shipping_country();
            if (empty($order_country)) {
                $order_country = $wc_order->get_billing_country();
            }
            $order_country = mb_strtoupper($order_country);
            if ('LT' == $order_country) {
                if ((strlen($wc_order->get_billing_phone()) == 9 && substr($wc_order->get_billing_phone(), 0, 2) == '86') || (strlen($wc_order->get_billing_phone()) == 11 && substr($wc_order->get_billing_phone(), 0, 4) == '3706')) {
                } else {
                    /* translators: %s: order id */
                    echo '<div class="error"><p>' . sprintf(esc_html__('Order #%s phone number does not match format 3706xxxxxxx or 86xxxxxxx', 'pasts-expresspasts'), esc_html((string) $label_order_id)) . '</p></div>';
                }
            }
        }
        }
    } ?>
    <div class="call-courier-container">
        <button id="post-call-btn" class="button action"><?php esc_html_e('Call Pasts courier delivery', 'pasts-expresspasts'); ?></button>
    </div>

    <ul class="nav nav-tabs">
        <?php foreach ($page_params['strings'] as $tab => $tab_title) : ?>
            <li class="nav-item">
                <a class="nav-link <?php echo esc_attr($orders_data['action'] == $tab ? 'active' : ''); ?>" href="<?php echo esc_url(Pasts_Express_Manifest::page_make_link(array('paged' => ($orders_data['action'] == $tab ? $orders_data['paged'] : 1), 'action' => $tab))); ?>"><?php echo esc_html($tab_title); ?></a>
            </li>
        <?php endforeach; ?>
    </ul>

    <?php if ($orders_data['links']) : ?>
        <div class="tablenav">
            <div class="tablenav-pages">
                <?php echo wp_kses_post($orders_data['links']); ?>
            </div>
        </div>
    <?php endif; ?>
    <?php if ($orders_data['is_orders']) : ?>
        <div class="mass-print-container">
            <form id="manifest-print-form" action="admin-post.php" method="GET" target="">
                <input type="hidden" name="action" value="pasts_express_manifest"/>
                <?php wp_nonce_field('pasts_express_manifest', 'pasts_express_manifest_nonce'); ?>
            </form>
            <form id="labels-print-form" action="admin-post.php" method="GET" target="">
                <input type="hidden" name="action" value="pasts_express_labels"/>
                <?php wp_nonce_field('pasts_express_labels', 'pasts_express_labels_nonce'); ?>
            </form>
            <div id="selected-orders" class="selected-orders" style="<?php echo esc_attr((empty($selected_orders)) ? 'display:none' : ''); ?>">
                <span class="title"><?php echo esc_html__('Selected', 'pasts-expresspasts'); ?>:</span>
                <?php foreach ($selected_orders as $order_id) : ?>
                    <span class="item" data-id="<?php echo esc_attr((string)absint($order_id)); ?>"><?php echo esc_html('#' . absint($order_id)); ?><span class="dashicons dashicons-no"></span></span>
                <?php endforeach; ?>
            </div>
            <?php if ($manifest_enabled) : ?>
                <button id="submit_manifest_items_1" title="<?php echo esc_attr__('Generate manifest', 'pasts-expresspasts'); ?>" type="button" class="button action">
                    <?php esc_html_e('Generate manifest', 'pasts-expresspasts'); ?>
                </button>
            <?php endif; ?>
            <button id="submit_manifest_labels_1" title="<?php echo esc_attr__('Print labels', 'pasts-expresspasts'); ?>" type="button" class="button action">
                <?php esc_html_e('Print labels', 'pasts-expresspasts'); ?>
            </button>
        </div>
    <?php endif; ?>

    <div class="table-container">
        <form id="filter-form" class="" action="<?php echo esc_url(Pasts_Express_Manifest::page_make_link(array('action' => $orders_data['action']))); ?>" method="POST">
            <?php wp_nonce_field('pasts_express_labels', 'pasts_express_labels_nonce'); ?>
            <table class="wp-list-table widefat fixed striped posts">
                <thead>

                <tr class="pasts-express-filter">
                    <td class="manage-column column-cb check-column"><input type="checkbox" class="check-all"/></td>
                    <th class="manage-column column-order_id">
                        <input type="text" class="d-inline" name="filter_id" id="filter_id" value="<?php echo esc_attr($orders_data['filters']['id']); ?>" placeholder="<?php echo esc_attr__('ID', 'pasts-expresspasts'); ?>" aria-label="Order ID filter">
                    </th>
                    <th class="manage-column">
                        <input type="text" class="d-inline" name="filter_customer" id="filter_customer" value="<?php echo esc_attr($orders_data['filters']['customer']); ?>" placeholder="<?php echo esc_attr__('Customer', 'pasts-expresspasts'); ?>" aria-label="Order ID filter">
                    </th>
                    <th class="column-order_status">
                        <select class="d-inline" name="filter_status" id="filter_status" aria-label="Order status filter">
                            <option value="-1" selected><?php echo esc_html(_x('All', 'All status', 'pasts-expresspasts')); ?></option>
                            <?php foreach ($orders_data['statuses'] as $status_key => $status) : ?>
                                <option value="<?php echo esc_attr((string)$status_key); ?>" <?php echo selected((string)$status_key, (string)$orders_data['filters']['status'], false); ?>><?php echo esc_html($status); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </th>
                    <th class="column-order_date">
                    </th>
                    <th class="manage-column"></th>
                    <th class="manage-column"></th>
                    <th class="manage-column">
                        <input type="text" class="d-inline" name="filter_barcode" id="filter_barcode" value="<?php echo esc_attr($orders_data['filters']['barcode']); ?>" placeholder="<?php echo esc_attr__('Barcode', 'pasts-expresspasts'); ?>" aria-label="Order barcode filter">
                    </th>
                    <?php if ($manifest_enabled) : ?>
                        <th class="column-manifest_date">
                            <div class='datetimepicker'>
                                <div>
                                    <input name="filter_start_date" type='text' class="" id='datetimepicker1' data-date-format="YYYY-MM-DD" value="<?php echo esc_attr($orders_data['filters']['start_date']); ?>" placeholder="<?php echo esc_attr__('From', 'pasts-expresspasts'); ?>" autocomplete="off"/>
                                </div>
                                <div>
                                    <input name="filter_end_date" type='text' class="" id='datetimepicker2' data-date-format="YYYY-MM-DD" value="<?php echo esc_attr($orders_data['filters']['end_date']); ?>" placeholder="<?php echo esc_attr__('To', 'pasts-expresspasts'); ?>" autocomplete="off"/>
                                </div>
                            </div>
                        </th>
                    <?php endif; ?>
                    <th class="manage-column">
                        <div class="pasts-express-action-buttons-container">
                            <button class="button action" type="submit"><?php esc_html_e('Filter', 'pasts-expresspasts'); ?></button>
                            <button id="clear_filter_btn" class="button action" type="submit"><?php esc_html_e('Reset', 'pasts-expresspasts'); ?></button>
                        </div>
                    </th>
                </tr>

                <tr class="table-header">
                    <td class="manage-column column-cb check-column"></td>
                    <th scope="col" class="column-order_id"><?php esc_html_e('ID', 'pasts-expresspasts'); ?></th>
                    <th scope="col" class="manage-column"><?php esc_html_e('Customer', 'pasts-expresspasts'); ?></th>
                    <th scope="col" class="column-order_status"><?php esc_html_e('Order Status', 'pasts-expresspasts'); ?></th>
                    <th scope="col" class="column-order_date"><?php esc_html_e('Order Date', 'pasts-expresspasts'); ?></th>
                    <th scope="col" class="manage-column"><?php esc_html_e('Service', 'pasts-expresspasts'); ?></th>
                    <th scope="col" class="manage-column"><?php esc_html_e('Box size', 'pasts-expresspasts'); ?></th>
                    <th scope="col" class="manage-column"><?php esc_html_e('Barcode', 'pasts-expresspasts'); ?></th>
                    <?php if ($manifest_enabled) : ?>
                        <th scope="col" class="column-manifest_date"><?php esc_html_e('Manifest date', 'pasts-expresspasts'); ?></th>
                    <?php endif; ?>
                    <th scope="col" class="manage-column"><?php esc_html_e('Actions', 'pasts-expresspasts'); ?></th>
                </tr>

                </thead>
                <tbody>
                <?php $date_tracker = false; ?>
                <?php foreach ($orders_data['orders'] as $order) : ?>
                    <?php
                    $barcode = $order->get_meta($configs['meta_keys']['barcode']);
                    $manifest_date = $order->get_meta($configs['meta_keys']['manifest_date']);
                    $date = wp_date('Y-m-d H:i', strtotime($manifest_date));
                    $manifest_date_old = $order->get_meta($configs['meta_keys']['manifest_date_old']); // Compatible with old
                    $date_old = wp_date('Y-m-d H:i', strtotime($manifest_date_old));
                    $errors = array();
                    foreach ($order->get_items() as $item_id => $item1) {
                        foreach ($order->get_items('shipping') as $items_id => $items1) {
                            $shipping_method1 = $items1->get_method_id();
                            $product = $item1->get_product();
                            if ($product && $product->get_weight() == '' && $shipping_method1 == 'post_c') {
                                $errors[] = '1';
                            }
                        }

                    }
                    $errors = count($errors);
                    $country = $order->get_shipping_country();
                    if (empty($country)) {
                        $country = $order->get_billing_country();
                    }
                    $country = mb_strtoupper($country);
                    if ('LT' == $country || substr($barcode, 0, 2) == 'BE') {
                        if ((strlen($order->get_billing_phone()) != 9 || substr($order->get_billing_phone(), 0, 2) != '86') && (strlen($order->get_billing_phone()) != 11 || substr($order->get_billing_phone(), 0, 4) != '3706')) {
                            $errors = '1';
                        }
                    };


                    ?>
                    <?php if ($orders_data['action'] == 'completed_orders' && $date_tracker !== $date && $date_tracker !== $date_old) : ?>
                        <tr>
                            <td colspan="<?php echo esc_attr((string)$colspan); ?>" class="manifest-date-title">
                                <?php $date_tracker = $date; ?>
                                <?php echo esc_html($date_tracker); ?>
                            </td>
                        </tr>
                    <?php endif; ?>
                    <tr class="data-row">
                        <th scope="row" class="check-column"><input type="checkbox" name="items[]" class="manifest-item" value="<?php echo esc_attr((string)$order->get_id()); ?>" <?php echo checked(in_array($order->get_id(), $selected_orders), true, false); ?>/></th>
                        <td class="manage-column column-order_id">
                            <a href="<?php echo esc_url($order->get_edit_order_url()); ?>">#<?php echo esc_html($order->get_order_number()); ?></a>
                        </td>
                        <td class="column-order_number">
                            <div class="data-grid-cell-content">
                                <?php echo esc_html($order->get_billing_first_name() . ' ' . $order->get_billing_last_name()); ?>
                            </div>
                        </td>
                        <td class="column-order_status">
                            <div class="data-grid-cell-content">
                                <?php echo esc_html(wc_get_order_status_name($order->get_status())); ?>
                            </div>
                        </td>
                        <td class="column-order_date">
                            <div class="data-grid-cell-content">
                                <?php echo esc_html($order->get_date_created()->format('Y-m-d H:i:s')); ?>
                            </div>
                        </td>
                        <td class="manage-column">
                            <div class="data-grid-cell-content">
                                <?php Pasts_Express_Order::pasts_express_admin_order_display($order, false); ?>
                            </div>
                        </td>
                        <td class="manage-column">
                            <div class="data-grid-cell-content">
                                <?php Pasts_Express_Order::admin_order_box_size_display($order); ?>
                            </div>
                        </td>
                        <td class="manage-column">
                            <div class="data-grid-cell-content">
                                <?php if ($barcode) : ?>
                                    <?php echo esc_html($barcode); ?>
                                <?php endif; ?>
                                <?php $error = $order->get_meta($configs['meta_keys']['error']); ?>
                                <?php if ($error) : ?>
                                    <?php if ($barcode) : ?><br/><?php endif; ?>
                                    <span><b><?php esc_html_e('Error', 'pasts-expresspasts'); ?>:</b> <?php echo esc_html($error); ?></span>
                                <?php endif; ?>
                            </div>
                        </td>
                        <?php if ($manifest_enabled) : ?>
                            <td class="column-manifest_date">
                                <div class="data-grid-cell-content">
                                    <?php echo esc_html($manifest_date . $manifest_date_old); ?>
                                </div>
                            </td>
                        <?php endif; ?>
                        <td class="manage-column">
                            <?php if ($errors > 0) {
                                $link = 'admin.php?page=pasts-expresspasts-manifest&label=' . $order->get_id();
                            } else {
                                $link = wp_nonce_url(
                                    admin_url('admin-post.php?action=pasts_express_labels&post=' . $order->get_id()),
                                    'pasts_express_labels',
                                    'pasts_express_labels_nonce'
                                );
                            };

                            if ($errors == 0) {
                                $country = $order->get_shipping_country();
                                if (empty($country)) {
                                    $country = $order->get_billing_country();
                                }
                                $country = mb_strtoupper($country);
                                $zipcode = $order->get_shipping_postcode();
                                if (empty($zipcode)) {
                                    $zipcode = $order->get_billing_postcode();
                                }

                                if ('LT' == $country && (strlen(preg_replace('/[^0-9]/', '', $zipcode)) <= 4) && $order->get_meta('_pasts_express_method') == 'post_c') {
                                    if ($errors == 0) {
                                        $link = 'admin.php?page=pasts-expresspasts-manifest&label=' . $order->get_id();
                                   }
                                } elseif ('LT' == $country && (strlen(preg_replace('/[^0-9]/', '', $zipcode)) <= 4) && $order->get_meta('_pasts_express_method') == 'post_po') {
                                    $link = 'admin.php?page=pasts-expresspasts-manifest&label=' . $order->get_id();
                                } else {

                                    $link = wp_nonce_url(
                                        admin_url('admin-post.php?action=pasts_express_labels&post=' . $order->get_id()),
                                        'pasts_express_labels',
                                        'pasts_express_labels_nonce'
                                    );
                                };
                            } ?>

                            <?php if ($order->get_meta('_pasts_express_method') != 'post_ck' || $barcode) : ?>
                                <a href="<?php echo esc_url($link); ?>" class="button action">
                                    <?php echo esc_html(_x('Print label', 'button', 'pasts-expresspasts')); ?>
                                </a>
                                <?php if ($barcode && !$manifest_date && $order->get_meta('_pasts_express_method') != 'post_ck') : ?>
                                    <?php $regenerate_link = add_query_arg('process', 'regenerate', $link); ?>
                                    <a href="<?php echo esc_url($regenerate_link); ?>" class="button action">
                                        <?php echo esc_html(_x('Regenerate', 'button', 'pasts-expresspasts')); ?>
                                    </a>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>

                <?php if (!$orders_data['orders']) : ?>
                    <tr>
                        <td colspan="<?php echo esc_attr((string)$colspan); ?>">
                            <?php esc_html_e('No orders found', 'pasts-expresspasts'); ?>
                        </td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </form>
    </div>

    <?php if ($orders_data['is_orders']) : ?>
        <div class="mass-print-container">
            <?php if ($manifest_enabled) : ?>
                <button id="submit_manifest_items_2" title="<?php echo esc_attr__('Generate manifest', 'pasts-expresspasts'); ?>" type="button" class="button action">
                    <?php esc_html_e('Generate manifest', 'pasts-expresspasts'); ?>
                </button>
            <?php endif; ?>
            <button id="submit_manifest_labels_2" title="<?php echo esc_attr__('Print labels', 'pasts-expresspasts'); ?>" type="button" class="button action">
                <?php esc_html_e('Print labels', 'pasts-expresspasts'); ?>
            </button>
        </div>
    <?php endif; ?>
    <?php if ($orders_data['links']) : ?>
        <div class="tablenav">
            <div class="tablenav-pages">
                <?php echo wp_kses_post($orders_data['links']); ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- Modal Courier call-->
    <div id="post-courier-modal" class="modal" role="dialog">
        <div class="modal-content">
            <div class="alert-info">
                <p>
                    <span><?php esc_html_e('Important!', 'pasts-expresspasts'); ?></span> <?php esc_html_e('Latest call for same day pickup is until 3 pm.', 'pasts-expresspasts'); ?>
                </p>
                <p><?php esc_html_e('Address and contact information can be changed in Pasts Courier & Locker settings.', 'pasts-expresspasts'); ?></p>
            </div>
            <form id="post-call" action="admin-post.php" method="GET">
                <input type="hidden" name="action" value="pasts_express_call_courier"/>
                <?php wp_nonce_field('pasts_express_call_courier', 'pasts_express_call_courier_nonce'); ?>
                <div><span><?php echo esc_html__("Shop name", 'pasts-expresspasts'); ?>:</span> <?php echo esc_html($shipping_settings['shop_name']); ?></div>
                <div>
                    <span><?php echo esc_html__("Shop phone number", 'pasts-expresspasts'); ?>:</span>
                    <?php echo esc_html($shipping_settings['shop_phone']); ?>
                </div>
                <div>
                    <span><?php echo esc_html__("Shop postcode", 'pasts-expresspasts'); ?>:</span>
                    <?php echo esc_html($shipping_settings['shop_postcode']); ?>
                </div>
                <div>
                    <span><?php echo esc_html__("Shop address", 'pasts-expresspasts'); ?>:</span>
                    <?php echo esc_html($shipping_settings['shop_address'] . ', ' . $shipping_settings['shop_city']); ?>
                </div>
                <div class="post-courier-field">
                    <label for="courier_pickup_date"><?php echo esc_html__("Pickup date", 'pasts-expresspasts'); ?>:</label>
                    <input type="date" id="courier_pickup_date" name="courier_pickup_date" value="<?php echo esc_attr($default_pickup_date); ?>" min="<?php echo esc_attr(current_time('Y-m-d')); ?>" required />
                </div>
                <div class="post-courier-field">
                    <label for="courier_time_from"><?php echo esc_html__("Pickup time from", 'pasts-expresspasts'); ?>:</label>
                    <input type="text" id="courier_time_from" name="courier_time_from" value="<?php echo esc_attr($default_pickup_from); ?>" list="pasts-express-courier-times" inputmode="numeric" pattern="^([01][0-9]|2[0-3]):[0-5][0-9]$" required />
                </div>
                <div class="post-courier-field">
                    <label for="courier_time_to"><?php echo esc_html__("Pickup time to", 'pasts-expresspasts'); ?>:</label>
                    <input type="text" id="courier_time_to" name="courier_time_to" value="<?php echo esc_attr($default_pickup_until); ?>" list="pasts-express-courier-times" inputmode="numeric" pattern="^([01][0-9]|2[0-3]):[0-5][0-9]$" required />
                    <datalist id="pasts-express-courier-times">
                        <?php for ($minutes = 480; $minutes <= 1020; $minutes += 30) : ?>
                            <option value="<?php echo esc_attr(sprintf('%02d:%02d', (int) floor($minutes / 60), $minutes % 60)); ?>"></option>
                        <?php endfor; ?>
                    </datalist>
                </div>
                <div>
                    <span><?php echo esc_html__("Number of parcels", 'pasts-expresspasts'); ?>:</span>
                    <input type="number" id="call_quantity" name="call_quantity" min="0" max="29" step="1" value="<?php echo esc_attr((string)count($selected_orders)); ?>"/>
                </div>
                <div id="post-courier-validation-error" class="post-courier-validation-error" role="alert" aria-live="polite"></div>
                <div class="modal-footer">
                    <button type="submit" id="post-call-confirm-btn" class="button action"><?php esc_html_e('Call Pasts courier delivery', 'pasts-expresspasts'); ?></button>
                    <button type="button" id="post-call-cancel-btn" class="button action"><?php esc_html_e('Cancel', 'pasts-expresspasts'); ?></button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php
    }
}

pasts_express_render_manifest_page();
