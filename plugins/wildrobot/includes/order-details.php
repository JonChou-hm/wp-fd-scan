<?php

/**
 * Order details page customizations.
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
 * Handles Wildrobot display on the order details/edit page.
 *
 * @package    Wildrobot
 * @subpackage Wildrobot/includes
 */
class Wildrobot_Order_Details
{
    /**
     * Display pickup point info on the order details page.
     * Supports both multi-package (array) and legacy (single) pickup point storage.
     *
     * The "no pickup point" warning is only shown when the order's WildRobot
     * shipping method actually offers pickup points. Mailbox and business
     * deliveries, and orders shipped with other methods, render nothing
     * (unless a pickup point or a toll declaration is stored on the order).
     *
     * @param WC_Order $order The order object.
     */
    public function display_pickup_point($order)
    {
        // Try multi-package pickup points first
        $pickup_points_array = $order->get_meta('_wildrobot_pickup_points', true);
        $pickup_points_props = [];

        if (is_array($pickup_points_array) && !empty($pickup_points_array)) {
            foreach ($pickup_points_array as $index => $point) {
                if (empty($point['id'])) {
                    continue;
                }
                $address_parts = array_filter([
                    $point['postcode'] ?? '',
                    $point['city'] ?? '',
                ]);
                $pickup_points_props[] = [
                    'id' => $point['id'],
                    'name' => $point['name'] ?: $point['id'],
                    'address' => implode(' ', $address_parts),
                    'carrier' => $point['carrier'] ?? '',
                ];
            }
        }

        // Fallback to legacy single pickup point
        if (empty($pickup_points_props)) {
            $pickup_point_id = $order->get_meta('_wildrobot_pickup_point_id', true);
            if ($pickup_point_id) {
                $pickup_point_name = $order->get_meta('_wildrobot_pickup_point_name', true);
                $pickup_point_address = $order->get_meta('_wildrobot_pickup_point_address', true);
                $pickup_point_city = $order->get_meta('_wildrobot_pickup_point_city', true);
                $pickup_points_props[] = [
                    'id' => $pickup_point_id,
                    'name' => $pickup_point_name ?: $pickup_point_id,
                    'address' => trim($pickup_point_address . ', ' . $pickup_point_city, ', '),
                    'carrier' => $order->get_meta('_wildrobot_pickup_point_carrier', true),
                ];
            }
        }

        $pickup_points_enabled = $this->order_offers_pickup_points($order);
        $requires_toll_declaration = (bool) $order->get_meta('_wildrobot_requires_toll_declaration', true);

        if (empty($pickup_points_props) && !$pickup_points_enabled && !$requires_toll_declaration) {
            return;
        }

        $props = [
            'orderId' => $order->get_id(),
            // Keep backward-compatible 'pickupPoint' (first one) for existing Svelte component
            'pickupPoint' => !empty($pickup_points_props) ? $pickup_points_props[0] : null,
            // New: all pickup points for multi-package display
            'pickupPoints' => $pickup_points_props,
            'pickupPointsEnabled' => $pickup_points_enabled,
            // Reason recorded at checkout when a required pickup point could not be chosen
            'pickupPointMissingReason' => (string) $order->get_meta('_wildrobot_pickup_point_missing', true),
            'requiresTollDeclaration' => $requires_toll_declaration,
        ];

        echo '<div id="wildrobot-order-details" data-props="' . esc_attr(wp_json_encode($props)) . '"></div>';
    }

    /**
     * Whether any WildRobot shipping line on the order uses a method instance
     * with pickup points enabled.
     *
     * @param WC_Order $order The order object.
     * @return bool
     */
    private function order_offers_pickup_points($order)
    {
        foreach ($order->get_shipping_methods() as $item) {
            if ($item->get_method_id() !== 'wildrobot_freight') {
                continue;
            }
            $shipping_method = new Wildrobot_Shipping_Method($item->get_instance_id());
            if ($shipping_method->get_option('enable_pickup_points') === 'yes') {
                return true;
            }
        }

        return false;
    }

    /**
     * Register the WildRobot actions meta box on the order edit screen.
     * Supports both HPOS and legacy post-based order screens.
     */
    public function register_meta_box()
    {
        $screen = function_exists('wc_get_page_screen_id')
            ? wc_get_page_screen_id('shop-order')
            : 'shop_order';

        // ID must differ from the inner #wildrobot-order-actions mount target —
        // WP reuses the meta box ID on the postbox wrapper div.
        add_meta_box(
            'wildrobot-order-actions-box',
            __('WildRobot', 'wildrobot'),
            [$this, 'render_meta_box'],
            $screen,
            'side',
            'high'
        );
    }

    /**
     * Render the WildRobot actions meta box (send/override buttons + sent status).
     *
     * @param WP_Post|WC_Order $post_or_order The post or order object.
     */
    public function render_meta_box($post_or_order)
    {
        $order = $post_or_order instanceof WC_Order
            ? $post_or_order
            : wc_get_order($post_or_order->ID);
        if (!$order) {
            return;
        }

        $has_wildrobot_shipping = false;
        foreach ($order->get_shipping_methods() as $item) {
            if ($item->get_method_id() === 'wildrobot_freight') {
                $has_wildrobot_shipping = true;
                break;
            }
        }

        $history = $order->get_meta('_wildrobot_consignment_history');
        $sent_count = is_array($history) ? count($history) : 0;

        $consignment = null;
        $consignment_id = $order->get_meta('_wildrobot_consignment_id');
        if (!empty($consignment_id)) {
            $sent_at = '';
            if (is_array($history) && !empty($history)) {
                $last = end($history);
                $sent_at = $last['created_at'] ?? '';
            }
            $consignment = [
                'id' => $consignment_id,
                'number' => $order->get_meta('_wildrobot_consignment_number'),
                'trackingUrl' => $order->get_meta('_wildrobot_tracking_url'),
                'consignmentPdf' => $order->get_meta('_wildrobot_consignment_pdf'),
                'sentAt' => $sent_at,
            ];
        }

        $props = [
            'orderId' => $order->get_id(),
            'restUrl' => rest_url('wildrobot/v1'),
            'nonce' => wp_create_nonce('wp_rest'),
            'hasWildrobotShipping' => $has_wildrobot_shipping,
            'consignment' => $consignment,
            'sentCount' => $sent_count,
            'currency' => Wildrobot_Price_Format::settings_for_frontend(),
        ];

        echo '<div id="wildrobot-order-actions" data-props="' . esc_attr(wp_json_encode($props)) . '"></div>';
    }

    /**
     * Enqueue assets for the order details page.
     *
     * @param string $hook The current admin page hook.
     */
    public function enqueue_assets($hook)
    {
        // Legacy (non-HPOS): post.php with shop_order screen
        if ($hook === 'post.php') {
            $screen = get_current_screen();
            if ($screen && $screen->id === 'shop_order') {
                Wildrobot_Svelte_Assets::enqueue_bundle('admin/order-details');
            }
            return;
        }

        // HPOS: woocommerce_page_wc-orders WITH 'id' param means detail view
        // List view has just ?page=wc-orders without id
        $order_id = isset($_GET['id'])
            ? absint(wp_unslash($_GET['id']))
            : 0;
        if ($hook === 'woocommerce_page_wc-orders' && $order_id) {
            Wildrobot_Svelte_Assets::enqueue_bundle('admin/order-details');
        }
    }
}
