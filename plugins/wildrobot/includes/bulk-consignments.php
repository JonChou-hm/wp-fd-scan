<?php

/**
 * Bulk shipment (consignment) creation for the WooCommerce order list.
 *
 * @link       https://wildrobot.no
 * @since      1.1.0
 *
 * @package    Wildrobot
 * @subpackage Wildrobot/includes
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Handles the "Create shipments" bulk action on the WooCommerce order list.
 * Supports both HPOS and legacy post-based order storage.
 *
 * @package    Wildrobot
 * @subpackage Wildrobot/includes
 */
class Wildrobot_Bulk_Consignments
{
    /**
     * Register "Create shipments" in the bulk actions dropdown.
     *
     * @param array $actions Existing bulk actions.
     * @return array Modified bulk actions.
     */
    public function add_bulk_action($actions)
    {
        $actions['wildrobot_create_shipments'] = __('Create shipments (WildRobot)', 'wildrobot');
        return $actions;
    }

    /**
     * Process the bulk action: create a consignment for each selected order.
     * Orders that already have a consignment are skipped; per-order errors are
     * collected and reported back via an admin notice.
     *
     * @param string $redirect_url URL to redirect to after handling.
     * @param string $action       The bulk action slug.
     * @param int[]  $order_ids    IDs of the selected orders.
     * @return string Redirect URL.
     */
    public function handle_bulk_action($redirect_url, $action, $order_ids)
    {
        if ($action !== 'wildrobot_create_shipments') {
            return $redirect_url;
        }

        $logger  = wc_get_logger();
        $created = 0;
        $skipped = 0;
        $errors  = [];

        foreach ($order_ids as $order_id) {
            $order = wc_get_order(absint($order_id));
            if (!$order) {
                continue;
            }

            // Skip orders that already have a shipment to avoid duplicate
            // (paid) carrier consignments.
            if (!empty($order->get_meta('_wildrobot_consignment_id'))) {
                $skipped++;
                continue;
            }

            $result = Wildrobot_Consignment::create_for_order($order);

            if ($result['success']) {
                $created++;
            } else {
                $errors[] = [
                    'order'   => $order->get_order_number(),
                    'message' => $result['message'],
                ];
            }
        }

        $logger->info('Bulk shipments processed', [
            'source'  => 'wildrobot-order',
            'created' => $created,
            'skipped' => $skipped,
            'failed'  => count($errors),
        ]);

        $key = wp_generate_password(16, false);
        set_transient(
            'wildrobot_bulk_shipments_' . $key,
            [
                'created' => $created,
                'skipped' => $skipped,
                'errors'  => $errors,
            ],
            5 * MINUTE_IN_SECONDS
        );

        return add_query_arg('wildrobot_bulk_shipments', $key, $redirect_url);
    }

    /**
     * Show a summary admin notice after the bulk action runs.
     * Hooked to 'admin_notices'.
     */
    public function show_admin_notice()
    {
        if (empty($_GET['wildrobot_bulk_shipments'])) {
            return;
        }

        $key  = sanitize_key($_GET['wildrobot_bulk_shipments']);
        $data = $key ? get_transient('wildrobot_bulk_shipments_' . $key) : false;
        if (false === $data) {
            return;
        }

        delete_transient('wildrobot_bulk_shipments_' . $key);

        $created = absint($data['created'] ?? 0);
        $skipped = absint($data['skipped'] ?? 0);
        $errors  = is_array($data['errors'] ?? null) ? $data['errors'] : [];

        $lines = [];

        if ($created > 0) {
            $lines[] = sprintf(
                _n('%d shipment created.', '%d shipments created.', $created, 'wildrobot'),
                $created
            );
        }

        if ($skipped > 0) {
            $lines[] = sprintf(
                _n(
                    '%d order skipped (already had a shipment).',
                    '%d orders skipped (already had a shipment).',
                    $skipped,
                    'wildrobot'
                ),
                $skipped
            );
        }

        if (!empty($errors)) {
            $lines[] = sprintf(
                _n(
                    '%d order failed:',
                    '%d orders failed:',
                    count($errors),
                    'wildrobot'
                ),
                count($errors)
            );
        }

        if (empty($lines)) {
            $lines[] = __('No orders were processed.', 'wildrobot');
        }

        // Errors take precedence for the notice colour; otherwise success.
        $notice_class = !empty($errors) ? 'notice-error' : 'notice-success';

        echo '<div class="notice ' . esc_attr($notice_class) . ' is-dismissible">';
        echo '<p><strong>WildRobot:</strong> ' . esc_html(implode(' ', $lines)) . '</p>';

        if (!empty($errors)) {
            echo '<ul style="list-style:disc;margin-left:20px;">';
            foreach ($errors as $error) {
                $order_label = isset($error['order']) ? $error['order'] : '?';
                $message     = isset($error['message']) ? $error['message'] : __('Unknown error', 'wildrobot');
                echo '<li>' . sprintf(
                    /* translators: 1: order number, 2: error message */
                    esc_html__('Order #%1$s — %2$s', 'wildrobot'),
                    esc_html($order_label),
                    esc_html($message)
                ) . '</li>';
            }
            echo '</ul>';
        }

        echo '</div>';
    }
}
