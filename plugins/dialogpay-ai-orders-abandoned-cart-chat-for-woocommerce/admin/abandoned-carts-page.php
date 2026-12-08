<?php
if (!defined('ABSPATH')) {
    exit;
}

function dialogpay_abandoned_carts_page()
{
    if (!current_user_can('manage_options')) {
        return;
    }

    $carts = [];
    $total_items = 0;
    $per_page = 20;
    $current_page = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
    $offset = ($current_page - 1) * $per_page;

    $search = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
    $status_filter = isset($_GET['status_filter']) ? sanitize_text_field(wp_unslash($_GET['status_filter'])) : '';

    if (class_exists('Dialogpay_Abandoned_Cart_DB')) {
        $total_items = Dialogpay_Abandoned_Cart_DB::get_total_count($search, $status_filter);
        $carts = Dialogpay_Abandoned_Cart_DB::get_all($per_page, $offset, $search, $status_filter);
    }
    ?>
    <div class="wrap">
        <h1 class="wp-heading-inline"><?php esc_html_e('Abandoned Carts', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'); ?></h1>
        <hr class="wp-header-end">

        <form method="get">
            <input type="hidden" name="page" value="<?php echo esc_attr('dialogpay-abandoned-carts'); ?>" />
            <p class="search-box">
                <label class="screen-reader-text" for="abandoned-cart-search-input"><?php esc_html_e('Search Carts:', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'); ?></label>
                <input type="search" id="abandoned-cart-search-input" name="s" value="<?php echo esc_attr($search); ?>">
                <input type="submit" id="search-submit" class="button" value="<?php esc_attr_e('Search Carts', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'); ?>">
            </p>
            <div class="tablenav top">
                <div class="alignleft actions">
                    <select name="status_filter">
                        <option value=""><?php esc_html_e('All Statuses', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'); ?></option>
                        <option value="abandoned" <?php selected($status_filter, 'abandoned'); ?>><?php esc_html_e('Abandoned', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'); ?></option>
                        <option value="recovered" <?php selected($status_filter, 'recovered'); ?>><?php esc_html_e('Recovered', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'); ?></option>
                    </select>
                    <input type="submit" class="button" value="<?php esc_attr_e('Filter', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'); ?>">
                </div>
            </div>
        </form>

        <table class="wp-list-table widefat fixed striped table-view-list">
            <thead>
                <tr>
                    <th scope="col" class="manage-column" style="width: 50px;"><?php esc_html_e('ID', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'); ?></th>
                    <th scope="col" class="manage-column" style="width: 15%;"><?php esc_html_e('Customer Name', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'); ?></th>
                    <th scope="col" class="manage-column" style="width: 15%;"><?php esc_html_e('Contact Info', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'); ?></th>
                    <th scope="col" class="manage-column" style="width: 20%;"><?php esc_html_e('Cart Items', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'); ?></th>
                    <th scope="col" class="manage-column" style="width: 10%;"><?php esc_html_e('Cart Total', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'); ?></th>
                    <th scope="col" class="manage-column" style="width: 10%;"><?php esc_html_e('Status', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'); ?></th>
                    <th scope="col" class="manage-column" style="width: 15%;"><?php esc_html_e('Updated At', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'); ?></th>
                    <th scope="col" class="manage-column" style="width: 10%;"><?php esc_html_e('Action', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($carts)): ?>
                    <tr class="no-items">
                        <td class="colspanchange" colspan="8"><?php esc_html_e('No abandoned carts found.', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'); ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($carts as $index => $cart):
                        $cart_details = json_decode($cart->cart_details, true);
                        $customer_details = json_decode($cart->customer_details, true);

                        $total = isset($cart_details['total']) ? wc_price($cart_details['total']) : '-';

                        $first_name = isset($customer_details['first_name']) ? $customer_details['first_name'] : '';
                        $last_name = isset($customer_details['last_name']) ? $customer_details['last_name'] : '';
                        $customer_name = trim($first_name . ' ' . $last_name);
                        if (empty($customer_name)) {
                            $customer_name = __('N/A', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce');
                        }

                        $recovery_url = site_url('/checkout/?recover_cart=' . rawurlencode($cart->session_id));
                        ?>
                        <tr>
                            <td><strong><?php echo esc_html($offset + $index + 1); ?></strong></td>
                            <td><strong><?php echo esc_html($customer_name); ?></strong></td>
                            <td>
                                <?php if (!empty($cart->customer_email)): ?>
                                    <div><a
                                            href="mailto:<?php echo esc_attr($cart->customer_email); ?>"><?php echo esc_html($cart->customer_email); ?></a>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($cart->customer_phone)): ?>
                                    <div><a
                                            href="tel:<?php echo esc_attr($cart->customer_phone); ?>"><?php echo esc_html($cart->customer_phone); ?></a>
                                    </div>
                                <?php endif; ?>
                                <?php if (empty($cart->customer_email) && empty($cart->customer_phone)): ?>
                                    <span><?php esc_html_e('N/A', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'); ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (!empty($cart_details['items']) && is_array($cart_details['items'])): ?>
                                    <ul style="margin: 0; padding-left: 15px;">
                                        <?php foreach ($cart_details['items'] as $item): ?>
                                            <li>
                                                <strong><?php echo esc_html($item['quantity']); ?>x</strong>
                                                <?php echo esc_html($item['product_name']); ?>
                                                <br><span style="color: #777; font-size: 11px;"><?php esc_html_e('Price:', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'); ?>
                                                    <?php echo wc_price($item['price']); ?></span>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php else: ?>
                                    <em><?php esc_html_e('No items logged', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'); ?></em>
                                <?php endif; ?>
                            </td>
                            <td><?php echo wp_kses_post($total); ?></td>
                            <td>
                                <?php if ($cart->status === 'recovered'): ?>
                                    <span
                                        style="display: inline-block; padding: 3px 8px; border-radius: 4px; background: #c6e1c6; color: #005a00; font-weight: 600; font-size: 12px;"><?php esc_html_e('Recovered', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'); ?></span>
                                <?php else: ?>
                                    <span
                                        style="display: inline-block; padding: 3px 8px; border-radius: 4px; background: #f8c8c6; color: #a00; font-weight: 600; font-size: 12px;"><?php esc_html_e('Abandoned', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'); ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo esc_html(wp_date(get_option('date_format') . ' ' . get_option('time_format'), strtotime($cart->updated_at))); ?>
                            </td>
                            <td>
                                <?php if ($cart->status !== 'recovered'): ?>
                                    <a href="<?php echo esc_url($recovery_url); ?>" class="button button-secondary" target="_blank" rel="noopener noreferrer"
                                        title="<?php esc_attr_e('Copy this link and send it to the user', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'); ?>"><?php esc_html_e('Recover Cart', 'dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce'); ?></a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
        <?php
        $total_pages = ceil($total_items / $per_page);
        if ($total_pages > 1) {
            $page_links = paginate_links([
                'base' => add_query_arg('paged', '%#%'),
                'format' => '',
                'prev_text' => '&laquo;',
                'next_text' => '&raquo;',
                'total' => $total_pages,
                'current' => $current_page
            ]);

            if ($page_links) {
                echo '<div class="tablenav"><div class="tablenav-pages" style="margin: 1em 0">' . wp_kses_post($page_links) . '</div></div>';
            }
        }
        ?>
    </div>
    <?php
}
