<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
/**
 * MySQL named lock. NULL or a non-numeric answer (the SQLite drop-in returns e.g. "1=1") means named locks
 * are not supported: proceed unlocked. Only '0' (timeout, held elsewhere) refuses.
 */
function rorder_db_lock($name, $timeout = 10) {
    global $wpdb;
    $suppress = $wpdb->suppress_errors(true);
    $r = $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $name, $timeout));
    $wpdb->suppress_errors($suppress);
    return (null === $r || !is_numeric($r)) ? true : '1' === (string) $r;
}

function rorder_db_unlock($name) {
    global $wpdb;
    $suppress = $wpdb->suppress_errors(true);
    $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $name));
    $wpdb->suppress_errors($suppress);
}

/**
 * Per-subscription lock: serialises queueing, renewal and pause/resume of one subscription.
 * MySQL also releases it when the connection closes; $release_at_shutdown covers handlers that end in wp_send_json().
 */
function rorder_lock_subscription($subscription_id, $timeout = 10, $release_at_shutdown = false) {
    if (!rorder_db_lock('rorder_sub_' . (int) $subscription_id, $timeout)) {
        return false;
    }
    if ($release_at_shutdown) {
        register_shutdown_function('rorder_unlock_subscription', $subscription_id);
    }
    return true;
}

function rorder_unlock_subscription($subscription_id) {
    rorder_db_unlock('rorder_sub_' . (int) $subscription_id);
}

/**
 * Insert near end-date subscriptions into cron table.
 */
function rorder_insert_near_enddate_subscriptions_to_cron() {
    global $wpdb;

    // Escape table names
    $subscription_details_table = esc_sql($wpdb->prefix . 'subscription_details');
    $cron_order_details_table   = esc_sql($wpdb->prefix . 'subscription_cron_order_details');

    // Get the current date
    $current_date = gmdate('Y-m-d');

    // Overdue renewals (the site was down, a late run) are queued once within the catch-up window and billed
    // once. Before today the window never reaches back past the time this version first ran, so an update bills
    // no date from an earlier day; earlier today stays eligible, as it always was (the queue starts at 00:00 UTC).
    $since = (int) get_option('rorder_lite_catch_up_since');
    if (!$since) {
        $since = time();
        add_option('rorder_lite_catch_up_since', $since);
    }
    $catch_up_days = max(0, (int) apply_filters('rorder_lite_renewal_catch_up_days', 30));
    $from = min(strtotime($current_date . ' 00:00:00 UTC'), max(time() - $catch_up_days * DAY_IN_SECONDS, $since));

    // Query to fetch active subscriptions whose end date is within the next 7 days (or overdue, see above)
    $query = $wpdb->prepare(
        "SELECT id, user_id, product_id, subscription_end_date, order_id, subscription_price, payment_mode
        FROM `{$subscription_details_table}` 
        WHERE sub_status = 'active'
        AND subscription_end_date BETWEEN %s AND DATE_ADD(%s, INTERVAL 7 DAY)", 
        gmdate('Y-m-d H:i:s', $from), $current_date
    );

    // Use caching for database calls
    $cache_key = 'subscriptions_near_end_' . $current_date;
    $subscriptions_near_end = wp_cache_get($cache_key);

    if ($subscriptions_near_end === false) {
        $subscriptions_near_end = $wpdb->get_results($query); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- built with $wpdb->prepare() above; only the plugin's own table name is interpolated.
        wp_cache_set($cache_key, $subscriptions_near_end);
    }

    // Loop through active subscriptions and insert them into the cron_order_details table
    foreach ($subscriptions_near_end as $subscription) {
        if (!rorder_lock_subscription($subscription->id, 0)) {
            continue; // another request is queueing or renewing it (no waiting on page loads)
        }
        // Check if the subscription is already in the cron table with a pending status
        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM `{$cron_order_details_table}` WHERE subscription_id = %d
             AND (sub_status IN ('pending', 'processing') OR (sub_status IN ('failed', 'skipped', 'processed') AND order_renewal_date = %s))",
            $subscription->id,
            $subscription->subscription_end_date
        ));

        // Insert only if it doesn't exist
        if (!$exists) {
            // Insert the subscription into the cron_order_details table
            $insert_result = $wpdb->insert(
                $cron_order_details_table,
                array(
                    'subscription_id' => $subscription->id,
                    'user_id' => $subscription->user_id,
                    'product_id' => $subscription->product_id,
                    'order_id' => $subscription->order_id,
                    'order_amount' => $subscription->subscription_price,
                    'order_renewal_date' => $subscription->subscription_end_date, // Set the renewal date to the end date
                    'order_created_date' => current_time('mysql'),
                    'sub_status' => 'pending',
                    'payment_mode' => $subscription->payment_mode,
                )
            );

            if ($insert_result === false) {
                // Log if insertion fails
                rorder_lite_log('Failed to insert subscription ID: ' . esc_html($subscription->id) . ' into cron_order_details. SQL Error: ' . esc_html($wpdb->last_error));
            } else {
                rorder_lite_log('Subscription ID ' . esc_html($subscription->id) . ' successfully inserted into cron_order_details.');
            }
        }
        rorder_unlock_subscription($subscription->id);
    }
}

// Hook to run the function manually or on an interval
add_action('init', 'rorder_insert_near_enddate_subscriptions_to_cron');

/**
 * Schedule actions based on the cron table.
 */
function rorder_schedule_action_based_on_cron_table() {
    global $wpdb;

    // Escape table names
    $cron_order_details_table = esc_sql($wpdb->prefix . 'subscription_cron_order_details');

    // Get the current date
    $current_date = gmdate('Y-m-d H:i:s');

    // Query to fetch cron entries with 'pending' status and upcoming order_renewal_date
    $query = $wpdb->prepare(
        "SELECT subscription_id, user_id, product_id, order_renewal_date, order_id 
        FROM `{$cron_order_details_table}` 
        WHERE sub_status = 'pending'
        AND order_renewal_date <= %s", 
        $current_date
    );

    // Use caching for database calls
    $cache_key = 'cron_entries_' . $current_date;
    $cron_entries = wp_cache_get($cache_key);

    if ($cron_entries === false) {
        $cron_entries = $wpdb->get_results($query); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- built with $wpdb->prepare() above; only the plugin's own table name is interpolated.
        wp_cache_set($cache_key, $cron_entries);
    }

    if (empty($cron_entries)) {
        // Log that no pending cron entries exist for scheduling
        return;
    }

    // Loop through each pending cron entry and schedule actions
    foreach ($cron_entries as $cron_entry) {
        $renewal_timestamp = strtotime($cron_entry->order_renewal_date);

        // Check if Action is already scheduled
        $is_scheduled = as_next_scheduled_action('process_subscription_renewal', array($cron_entry->subscription_id));

        if (!$is_scheduled) {
            // Schedule the action for renewal on the specified date
            // No Action Scheduler unique flag: older versions match it on hook+group only and would block other subscriptions.
            as_schedule_single_action($renewal_timestamp, 'process_subscription_renewal', array($cron_entry->subscription_id));
            rorder_lite_log('Scheduled action for subscription ID: ' . esc_html($cron_entry->subscription_id) . ' to run on ' . esc_html($cron_entry->order_renewal_date) . '.');
        } else {
            rorder_lite_log('Action already scheduled for subscription ID: ' . esc_html($cron_entry->subscription_id));
        }
    }
}

// Hook to run the function manually
add_action('init', 'rorder_schedule_action_based_on_cron_table');

// Action Scheduler callback function
add_action('process_subscription_renewal', 'rorder_process_subscription_renewal', 10, 1);

/**
 * Process subscription renewal.
 *
 * @param int $subscription_id The subscription ID.
 */
function rorder_add_billing_period($date, $count, $unit) {
    // Months and years keep the day of month but clamp to the month's last day (Jan 31 + 1 month = Feb 28/29).
    $count = max(1, (int) $count);
    $ts = strtotime($date);
    if (in_array($unit, array('month', 'year'), true)) {
        $months = 'year' === $unit ? 12 * $count : $count;
        $y = (int) gmdate('Y', $ts);
        $m = (int) gmdate('n', $ts) + $months;
        $d = (int) gmdate('j', $ts);
        $y += intdiv($m - 1, 12);
        $m = (($m - 1) % 12) + 1;
        $d = min($d, (int) gmdate('t', gmmktime(0, 0, 0, $m, 1, $y)));
        return sprintf('%04d-%02d-%02d %s', $y, $m, $d, gmdate('H:i:s', $ts));
    }
    return gmdate('Y-m-d H:i:s', strtotime('+' . $count . ' ' . $unit, $ts));
}

function rorder_process_subscription_renewal($subscription_id) {
    // One renewal at a time per subscription, from the claim to the date move; pause/resume wait for it.
    if (!rorder_lock_subscription($subscription_id)) {
        return; // the row stays pending and is picked up by the next run
    }
    try {
        rorder_process_subscription_renewal_locked($subscription_id);
    } finally {
        rorder_unlock_subscription($subscription_id);
    }
}

function rorder_process_subscription_renewal_locked($subscription_id) {
    global $wpdb;

    rorder_lite_log('Processing subscription renewal for subscription ID: ' . esc_html($subscription_id));

    // Escape table names
    $cron_order_details_table = esc_sql($wpdb->prefix . 'subscription_cron_order_details');
    $subscription_details_table = esc_sql($wpdb->prefix . 'subscription_details');
    // Fetch the cron entry with 'pending' status
    $cron_entry = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM `{$cron_order_details_table}` WHERE subscription_id = %d AND sub_status = 'pending'",
        $subscription_id
    ));
    $subscription_entry = $wpdb->get_row($wpdb->prepare(
        "SELECT order_id, sub_status, subscription_period, subscription_duration, subscription_end_date FROM `{$subscription_details_table}` WHERE id = %d",
        $subscription_id
    ));
    if (!$cron_entry || !$subscription_entry) {
        return;
    }

    // Claim the queued row before charging, so a repeated or parallel run cannot charge it twice.
    // Failures end as 'failed' (one attempt per period) and never advance the billing date.
    if (!$wpdb->update($cron_order_details_table, array('sub_status' => 'processing'), array('id' => $cron_entry->id, 'sub_status' => 'pending'))) {
        return;
    }
    $finish = function ($status, $order_id = null) use ($wpdb, $cron_order_details_table, $cron_entry) {
        $data = array('sub_status' => $status);
        if ($order_id) {
            $data['order_id'] = $order_id;
            $data['order_created_date'] = current_time('mysql');
        }
        $wpdb->update($cron_order_details_table, $data, array('id' => $cron_entry->id));
    };

    try {

    // Cancelled or paused after the renewal was queued, or queued for a date that is no longer the due date: do not charge.
    if ('active' !== $subscription_entry->sub_status || strtotime($cron_entry->order_renewal_date) !== strtotime($subscription_entry->subscription_end_date)) {
        $finish('skipped');
        return;
    }
    // Same period already being or already renewed by another queued row.
    if ($wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM `{$cron_order_details_table}` WHERE subscription_id = %d AND order_renewal_date = %s AND sub_status IN ('processing', 'processed') AND id <> %d",
        $subscription_id,
        $cron_entry->order_renewal_date,
        $cron_entry->id
    ))) {
        $finish('skipped');
        return;
    }
    // Native Razorpay subscription: Razorpay charges it and its webhook creates the paid renewal order.
    if (function_exists('reordere_get_subscription_meta') && reordere_get_subscription_meta($subscription_id, 'razorpay_subscription_id')) {
        rorder_lite_log('Renewal skipped for subscription ID ' . esc_html($subscription_id) . ': managed by a Razorpay subscription, the webhook creates the renewal order.');
        $finish('skipped');
        return;
    }

    // Fetch the product and user details from the cron table
    $user_id = $cron_entry->user_id;
    $product_id = $cron_entry->product_id;
    $product = wc_get_product($product_id);

    if (!$product) {
        $finish('failed');
        return;
    }

    // Renew at the plan price the customer signed up for, not the product's one-time price.
    $updated_price = (float) $cron_entry->order_amount > 0 ? $cron_entry->order_amount : $product->get_price();

    // Original order (after a renewal the column holds "original,renewal,...").
    $original_order_id = (int) strtok((string) $cron_entry->order_id, ',');
    $original_order = wc_get_order($original_order_id);

    if (!$original_order) {
        $finish('failed');
        return;
    }

    // Get subscription details (period, interval, type) from the original order items
    $subscription_period = '';
    $subscription_duration = '';
    $subscription_type = '';

    foreach ($original_order->get_items() as $item_id => $item) {
        if ($item->get_product_id() == $product_id) {
            $subscription_period = wc_get_order_item_meta($item_id, '_subscription_period', true);
            $subscription_duration = wc_get_order_item_meta($item_id, '_subscription_duration', true);
            $subscription_type = wc_get_order_item_meta($item_id, '_subscription_type', true);
            break;
        }
    }

    // Create the new renewal order (this creates a new WooCommerce order but does not update the subscription details)
    $new_order_id = rorder_create_subscription_renewal_order($user_id, $product_id, $updated_price, $original_order_id, $subscription_id, $subscription_period, $subscription_duration, $subscription_type);
    $order_ids = array();
    $order_ids[] = $subscription_entry->order_id;
    $order_ids[] = $new_order_id;

    if (is_wp_error($new_order_id)) {
        $finish('failed');
        return;
    }

    if (!is_wp_error($new_order_id)) {
        // The renewal order exists: move the billing date one period on (otherwise the subscription stays
        // inside the 7-day window and is renewed again), then mark the queued row processed.
        // An overdue renewal bills once: periods missed while it was overdue are not charged, the next date is
        // the first one after now (otherwise it would be queued and charged again at once).
        $next = rorder_add_billing_period($subscription_entry->subscription_end_date, (int) $subscription_entry->subscription_period, $subscription_entry->subscription_duration);
        $missed = 0;
        while (strtotime($next . ' UTC') <= time() && $missed < 1000) {
            $next = rorder_add_billing_period($next, (int) $subscription_entry->subscription_period, $subscription_entry->subscription_duration);
            $missed++;
        }
        $wpdb->update(
            $subscription_details_table,
            array('subscription_end_date' => $next),
            array('id' => $subscription_id)
        );
        $finish('processed', $new_order_id);
        if ($missed && function_exists('rorder_lite_add_note')) {
            /* translators: 1: due date, 2: order number, 3: number of periods, 4: next payment date */
            rorder_lite_add_note($subscription_id, sprintf(__('Renewal was overdue (due %1$s): billed once with order #%2$d; %3$d missed period(s) were not charged. Next payment %4$s.', 'reordere-lite-subcriptions-for-woocommerce'), $subscription_entry->subscription_end_date, $new_order_id, $missed, $next), 'renewal');
        }
        
        // Convert order IDs array to a comma-separated string
        $order_ids_string = implode(',', $order_ids);

        // Push the order_id to the subscription_details table as a comma-separated string
        $wpdb->update(
            $subscription_details_table,
            array('order_id' => $order_ids_string),  // Update with comma-separated string
            array('id' => $subscription_id)
        );

    } else {
        rorder_lite_log('Failed to create new order for subscription ID ' . esc_html($subscription_id) . '. Error: ' . esc_html($new_order_id->get_error_message()));
    }

    // Log the completion of the action
    rorder_lite_log('Completed processing subscription renewal for ID: ' . esc_html($subscription_id));
    } catch (Throwable $e) {
        // Never leave the claimed row in 'processing'.
        $finish('failed');
        rorder_lite_log('Renewal failed for subscription ID ' . esc_html($subscription_id) . ': ' . esc_html($e->getMessage()));
    }
}

/**
 * Create a subscription renewal order with updated price and subscription details.
 *
 * @param int $user_id The user ID.
 * @param int $product_id The product ID.
 * @param float $updated_price The updated price.
 * @param int $original_order_id The original order ID.
 * @param int $subscription_id The subscription ID.
 * @param string $subscription_period The subscription period.
 * @param string $subscription_duration The subscription duration.
 * @param string $subscription_type The subscription type.
 * @return int|WP_Error The new order ID or WP_Error on failure.
 */
function rorder_create_subscription_renewal_order($user_id, $product_id, $updated_price, $original_order_id, $subscription_id, $subscription_period, $subscription_duration, $subscription_type) {
    global $wpdb;
    if (!class_exists('WC_Order')) {
        return new WP_Error('woocommerce_missing', 'WooCommerce is not installed or activated.');
    }

    rorder_lite_log('Creating new order for User ID: ' . esc_html($user_id) . ', Product ID: ' . esc_html($product_id));

    $product = wc_get_product($product_id);
    if (!$product) {
        return new WP_Error('invalid_product', 'Invalid product ID.');
    }

    // Create a new order for the renewal
    $order = wc_create_order();
    if (is_wp_error($order) || !$order || !$order->get_id()) {
        return is_wp_error($order) ? $order : new WP_Error('order_create_failed', 'Could not create the renewal order.');
    }
    $order->set_customer_id($user_id);
    // Carry over the customer's details and payment method so the gateway can charge and the customer gets emails.
    $original = wc_get_order($original_order_id);
    if ($original) {
        $order->set_currency($original->get_currency());
        $order->set_address($original->get_address('billing'), 'billing');
        $order->set_address($original->get_address('shipping'), 'shipping');
        $order->set_payment_method($original->get_payment_method());
        $order->set_payment_method_title($original->get_payment_method_title());
        // A VAT-exempt sign-up (WooCommerce's order flag, set at checkout) renews without tax, as checkout charged it.
        if ('yes' === $original->get_meta('is_vat_exempt')) {
            $order->update_meta_data('is_vat_exempt', 'yes');
        }
        // Local pickup: checkout taxed at the shop's address; a pickup line (no charge) keeps that tax location.
        $pickup = apply_filters('woocommerce_local_pickup_methods', array('legacy_local_pickup', 'local_pickup'));
        foreach ($original->get_shipping_methods() as $ship) {
            if (in_array($ship->get_method_id(), (array) $pickup, true)) {
                $line = new WC_Order_Item_Shipping();
                $line->set_method_title($ship->get_method_title());
                $line->set_method_id($ship->get_method_id());
                $line->set_instance_id($ship->get_instance_id());
                $line->set_total(0);
                foreach ($ship->get_meta_data() as $m) {
                    $line->add_meta_data($m->key, $m->value, true); // pickup location address (block checkout)
                }
                $order->add_item($line);
                break;
            }
        }
    }

    // Add the product to the order. The price is kept the way the shop enters prices (with tax when prices include
    // tax); the line holds the amount before tax and calculate_totals() adds the tax, so the tax comes off first, as at
    // checkout: the shop's base rate, or with "same price everywhere" (woocommerce_adjust_non_base_location_prices
    // off) the rate of the order's own tax location, the one calculate_totals() adds back. A subscription still at its
    // sign-up price keeps the setting it was sold under (recorded on the sign-up order), in case the shop switched.
    $includes_tax = wc_prices_include_tax();
    $sub_price = $wpdb->get_var($wpdb->prepare("SELECT subscription_price FROM {$wpdb->prefix}subscription_details WHERE id = %d", $subscription_id));
    foreach ($original ? $original->get_items() : array() as $item) {
        if ((int) $item->get_product_id() === (int) $product_id || (int) $item->get_variation_id() === (int) $product_id) {
            $signup = (string) $item->get_meta('_subscription_price');
            if ('' !== $signup && null !== $sub_price && abs((float) $signup - (float) $sub_price) < 0.001) {
                $includes_tax = (bool) $original->get_prices_include_tax();
            }
            break;
        }
    }
    $line_total = (float) $updated_price;
    if ($includes_tax && $product->is_taxable()) {
        $rates = !apply_filters('woocommerce_adjust_non_base_location_prices', true)
            ? WC_Tax::find_rates(array_merge((array) $order->get_taxable_location(), array('tax_class' => $product->get_tax_class())))
            : WC_Tax::get_base_tax_rates($product->get_tax_class('unfiltered'));
        $line_total -= array_sum(WC_Tax::calc_tax($line_total, $rates, true));
    }
    $item_id = $order->add_product($product, 1, array(
        'subtotal' => $line_total,
        'total' => $line_total,
    ));

    // Add subscription-related metadata (period, interval, price, type)
    wc_add_order_item_meta($item_id, '_subscription_period', $subscription_period);
    wc_add_order_item_meta($item_id, '_subscription_duration', $subscription_duration);
    wc_add_order_item_meta($item_id, '_subscription_price', $updated_price);
    wc_add_order_item_meta($item_id, '_subscription_id', $subscription_id);
    wc_add_order_item_meta($item_id, '_subscription_type', $subscription_type);

    $order->calculate_totals();
    $order->add_order_note('Order created for subscription renewal.');

    $payment_method = rorder_get_subscription_renewal_payment_method($subscription_id);
		
	$payment_obj = new Rorder_Payments_Controller();
		
	$charge_customer = $payment_obj->rorder_ts_charge_customers($payment_method, $order->get_id());
 
    $order->save();

    return $order->get_id();
}

/**
 * Get the payment method for subscription renewal.
 *
 * @param int $subscription_id The subscription ID.
 * @return string The payment method.
 */
function rorder_get_subscription_renewal_payment_method($subscription_id){
    global $wpdb;
    $subscription_table = esc_sql($wpdb->prefix . 'subscription_details');
    $SQL = $wpdb->prepare("SELECT payment_mode FROM `{$subscription_table}` WHERE id = %d", $subscription_id);
    $results = $wpdb->get_results($SQL); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- built with $wpdb->prepare() above; only the plugin's own table name is interpolated.

    foreach($results as $result){
        $payment_method = $result->payment_mode;
    }

    return $payment_method;
}

/**
 * Block checkout local pickup: a renewal is taxed at the pickup location, as checkout was. WooCommerce 11.0+ reads
 * the pickup line's _pickup_location_address itself; older versions only during cart sync, which renewals never run,
 * so they fell back to the shop's address. Renewal orders only; same result as WooCommerce's own lookup where it exists.
 */
function rorder_renewal_pickup_tax_location($location, $order) {
    if (!($order instanceof WC_Abstract_Order) || true !== apply_filters('woocommerce_apply_base_tax_for_local_pickup', true)) {
        return $location;
    }
    $renewal = false;
    foreach ($order->get_items() as $item) {
        $renewal = $renewal || (bool) $item->get_meta('_subscription_id');
    }
    if (!$renewal) {
        return $location;
    }
    $pickup = (array) apply_filters('woocommerce_local_pickup_methods', array('legacy_local_pickup', 'local_pickup'));
    foreach ($order->get_shipping_methods() as $ship) {
        $address = in_array($ship->get_method_id(), $pickup, true) ? $ship->get_meta('_pickup_location_address') : null;
        if (is_array($address) && !empty($address['country'])) {
            return array(
                'country'  => $address['country'],
                'state'    => isset($address['state']) ? $address['state'] : '',
                'postcode' => isset($address['postcode']) ? $address['postcode'] : '',
                'city'     => isset($address['city']) ? $address['city'] : '',
            );
        }
    }
    return $location;
}
add_filter('woocommerce_order_get_tax_location', 'rorder_renewal_pickup_tax_location', 20, 2);
