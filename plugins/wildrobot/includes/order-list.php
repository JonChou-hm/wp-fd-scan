<?php

/**
 * Order list customizations.
 *
 * @link       https://wildrobot.no
 * @since      1.1.0
 *
 * @package    Wildrobot
 * @subpackage Wildrobot/includes
 */

if (!defined("ABSPATH")) {
    exit();
}

/**
 * Handles the Wildrobot column in the WooCommerce orders list.
 *
 * @package    Wildrobot
 * @subpackage Wildrobot/includes
 */
class Wildrobot_Order_List
{
    /**
     * Add Wildrobot column to order list.
     *
     * @param array $columns The existing columns.
     * @return array Modified columns.
     */
    public function add_column($columns)
    {
        $new_columns = [];
        foreach ($columns as $key => $value) {
            $new_columns[$key] = $value;
            // Add after the order_status column
            if ($key === "order_status") {
                $new_columns["wildrobot_actions"] = __(
                    "Wildrobot",
                    "wildrobot",
                );
            }
        }
        return $new_columns;
    }

    /**
     * Render the Wildrobot column content.
     *
     * @param string $column The column name.
     * @param int|WC_Order $post_id_or_order The post ID or order object.
     */
    public function render_column($column, $post_id_or_order)
    {
        if ($column !== "wildrobot_actions") {
            return;
        }

        // Handle both HPOS and legacy post-based orders
        if ($post_id_or_order instanceof WC_Order) {
            $order = $post_id_or_order;
            $order_id = $order->get_id();
        } else {
            $order_id = $post_id_or_order;
            $order = wc_get_order($order_id);
        }

        // Check if any shipping item uses wildrobot_freight
        $has_wildrobot_shipping = false;
        if ($order) {
            foreach ($order->get_shipping_methods() as $item) {
                if ($item->get_method_id() === "wildrobot_freight") {
                    $has_wildrobot_shipping = true;
                    break;
                }
            }
        }

        // Get latest consignment data
        $consignment = null;
        if ($order) {
            $consignment_id = $order->get_meta("_wildrobot_consignment_id");
            if (!empty($consignment_id)) {
                $consignment = [
                    "id" => $consignment_id,
                    "trackingUrl" => $order->get_meta("_wildrobot_tracking_url"),
                    "consignmentPdf" => $order->get_meta("_wildrobot_consignment_pdf"),
                ];
            }
        }

        $props = [
            "orderId" => $order_id,
            "restUrl" => rest_url("wildrobot/v1"),
            "nonce" => wp_create_nonce("wp_rest"),
            "hasWildrobotShipping" => $has_wildrobot_shipping,
            "consignment" => $consignment,
            "currency" => Wildrobot_Price_Format::settings_for_frontend(),
        ];

        echo '<div data-wildrobot-order-button data-props="' .
            esc_attr(wp_json_encode($props)) .
            '"></div>';
    }

    /**
     * Enqueue assets for the order list.
     *
     * @param string $hook The current admin page hook.
     */
    public function enqueue_assets($hook)
    {
        // Legacy (non-HPOS): edit.php with edit-shop_order screen
        if ($hook === "edit.php") {
            $screen = get_current_screen();
            if ($screen && $screen->id === "edit-shop_order") {
                Wildrobot_Svelte_Assets::enqueue_bundle("admin/order-button");
            }
            return;
        }

        // HPOS: woocommerce_page_wc-orders without 'id' param means list view
        // Detail view has ?page=wc-orders&action=edit&id=123
        $order_id = isset($_GET["id"])
            ? absint(wp_unslash($_GET["id"]))
            : 0;
        if ($hook === "woocommerce_page_wc-orders" && !$order_id) {
            Wildrobot_Svelte_Assets::enqueue_bundle("admin/order-button");
        }
    }
}
