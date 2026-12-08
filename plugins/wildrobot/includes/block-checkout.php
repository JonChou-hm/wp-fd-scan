<?php

/**
 * Block checkout (WooCommerce Blocks / Store API) integration.
 *
 * The block checkout never fires the classic checkout hooks
 * (woocommerce_checkout_process / woocommerce_checkout_order_processed), so
 * pickup point validation and order meta saving go through the Store API
 * checkout hooks instead. The pickup selector UI is mounted client-side by the
 * frontend/block-checkout bundle via a checkout slot-fill.
 *
 * @link       https://wildrobot.no
 * @since      1.3.3
 *
 * @package    Wildrobot
 * @subpackage Wildrobot/includes
 */

if (!defined("ABSPATH")) {
    exit();
}

class Wildrobot_Block_Checkout
{
    /**
     * Public-facing feature class — holds the shared pickup point session
     * logic (validation helper + order meta saving).
     *
     * @var Wildrobot_Public
     */
    private $public;

    public function __construct(Wildrobot_Public $public)
    {
        $this->public = $public;

        // Fires while the Store API checkout route builds the order. Used for
        // both require-pickup-point validation and copying the session pickup
        // selection onto the order.
        add_action(
            "woocommerce_store_api_checkout_update_order_from_request",
            [$this, "validate_and_save_pickup_point"],
            10,
            2,
        );

        // Block checkout never runs the classic order-processed session
        // cleanup; clear the pickup keys when the cart empties instead
        // (successful checkout or manual cart clear).
        add_action("woocommerce_cart_emptied", [
            $this->public,
            "clear_session_pickup_points",
        ]);
    }

    /**
     * Validates the pickup point requirement and persists the session pickup
     * selection on the order for Store API checkouts.
     *
     * @param WC_Order        $order   The order being placed.
     * @param WP_REST_Request $request The Store API request.
     * @throws Automattic\WooCommerce\StoreApi\Exceptions\RouteException When a
     *         required pickup point is missing.
     */
    public function validate_and_save_pickup_point($order, $request)
    {
        // Only act on actual place-order submissions, not draft-order syncs
        // (PUT /wc/store/v1/checkout).
        if ($request->get_method() !== "POST") {
            return;
        }

        $missing = $this->public->get_packages_missing_required_pickup();
        if (
            !empty($missing) &&
            class_exists(
                \Automattic\WooCommerce\StoreApi\Exceptions\RouteException::class,
            )
        ) {
            throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException(
                "wildrobot_pickup_point_required",
                __(
                    "You must select a pickup point for this shipping method.",
                    "wildrobot",
                ),
                400,
            );
        }

        // Keep the session values: a failed payment retry re-validates against
        // them. They are cleared when the cart empties.
        $this->public->save_pickup_point_to_order(
            $order->get_id(),
            [],
            $order,
            false,
        );
    }
}
