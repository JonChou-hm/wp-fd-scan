<?php

/**
 * The public-facing functionality of the plugin.
 *
 * @link       https://wildrobot.no
 * @since      1.0.0
 *
 * @package    Wildrobot
 * @subpackage Wildrobot/public
 */

if (!defined("ABSPATH")) {
    exit();
}

/**
 * The public-facing functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the public-facing stylesheet and JavaScript.
 *
 * @package    Wildrobot
 * @subpackage Wildrobot/public
 * @author     Robertosnap <robin@wildrobot.no>
 */
class Wildrobot_Public
{
    /**
     * The ID of this plugin.
     *
     * @since    1.0.0
     * @access   private
     * @var      string    $plugin_name    The ID of this plugin.
     */
    private $plugin_name;

    /**
     * The version of this plugin.
     *
     * @since    1.0.0
     * @access   private
     * @var      string    $version    The current version of this plugin.
     */
    private $version;

    /**
     * Initialize the class and set its properties.
     *
     * @since    1.0.0
     * @param      string    $plugin_name       The name of the plugin.
     * @param      string    $version    The version of this plugin.
     */
    public function __construct($plugin_name, $version)
    {
        $this->plugin_name = $plugin_name;
        $this->version = $version;

        // Frontend assets — Svelte pickup-point bundle on cart/checkout
        add_action("wp_enqueue_scripts", [$this, "enqueue_styles"]);
        add_action("wp_enqueue_scripts", [$this, "enqueue_scripts"]);

        // Cart
        add_action("woocommerce_cart_totals_after_shipping", [
            $this,
            "insert_pickup_container",
        ]);
        // Checkout
        add_action(
            "woocommerce_review_order_after_shipping",
            [$this, "insert_pickup_container"],
            1,
        );
        // AJAX - Get pickup points
        add_action("wp_ajax_wildrobot_get_pickup_points", [
            $this,
            "ajax_get_pickup_points",
        ]);
        add_action("wp_ajax_nopriv_wildrobot_get_pickup_points", [
            $this,
            "ajax_get_pickup_points",
        ]);
        // AJAX - Save pickup point
        add_action("wp_ajax_wildrobot_save_pickup_point", [
            $this,
            "save_pickup_point_to_session",
        ]);
        add_action("wp_ajax_nopriv_wildrobot_save_pickup_point", [
            $this,
            "save_pickup_point_to_session",
        ]);
        // AJAX - Per-package pickup point data for block checkout (computed
        // server-side from the WC session, mirroring insert_pickup_container)
        add_action("wp_ajax_wildrobot_get_checkout_pickup_data", [
            $this,
            "ajax_get_checkout_pickup_data",
        ]);
        add_action("wp_ajax_nopriv_wildrobot_get_checkout_pickup_data", [
            $this,
            "ajax_get_checkout_pickup_data",
        ]);

        // Save pickup point to order
        add_action(
            "woocommerce_checkout_order_processed",
            [$this, "save_pickup_point_to_order"],
            10,
            3,
        );

        // Stop checkout if pickup point is not set.
        // woocommerce_checkout_process fires during validation, before the
        // order is created — an error notice added here aborts checkout.
        add_action("woocommerce_checkout_process", [
            $this,
            "stop_checkout_if_pickup_point_not_set",
        ]);

        // Kustom Checkout (Klarna Checkout for WooCommerce) compatibility
        // kco_wc_before_extra_fields fires on the KCO checkout page (replaces woocommerce_review_order_after_shipping)
        add_action("kco_wc_before_extra_fields", [
            $this,
            "insert_pickup_container_kco",
        ]);
        // kco_wc_confirm_klarna_order fires in the customer's browser on the thank-you redirect,
        // ensuring the pickup point is saved even when woocommerce_checkout_order_processed
        // fires server-side (without a WC session) during the Klarna push callback.
        add_action("kco_wc_confirm_klarna_order", [
            $this,
            "save_pickup_point_to_order_from_kco",
        ]);
    }

    public function save_pickup_point_to_session()
    {
        check_ajax_referer("wildrobot_select_pickuppoint", "nonce");

        $pickup_point_id = sanitize_text_field(wp_unslash($_POST["pickup_point_id"] ?? ""));
        $pickup_point_carrier = sanitize_text_field(
            wp_unslash($_POST["pickup_point_carrier"] ?? ""),
        );
        $pickup_point_type = sanitize_text_field(wp_unslash($_POST["pickup_point_type"] ?? ""));
        $pickup_point_name = sanitize_text_field(wp_unslash($_POST["pickup_point_name"] ?? ""));

        $pickup_point_postcode = sanitize_text_field(
            wp_unslash($_POST["pickup_point_postcode"] ?? ""),
        );
        $pickup_point_city = sanitize_text_field(wp_unslash($_POST["pickup_point_city"] ?? ""));
        $pickup_point_country = sanitize_text_field(
            wp_unslash($_POST["pickup_point_country"] ?? ""),
        );
        $package_index = absint($_POST["package_index"] ?? 0);

        if (!WC()->session) {
            wp_send_json_error(["message" => "Session not available"]);
            return;
        }

        $chosen_shipping_methods = maybe_serialize(
            WC()->session->get("chosen_shipping_methods"),
        );

        // Store pickup point data per package for multi-shipment support
        $pickup_points = WC()->session->get("wildrobot_pickup_points", []);
        if (!is_array($pickup_points)) {
            $pickup_points = [];
        }
        $pickup_points[$package_index] = [
            "id" => $pickup_point_id,
            "carrier" => $pickup_point_carrier,
            "type" => $pickup_point_type,
            "name" => $pickup_point_name,
            "postcode" => $pickup_point_postcode,
            "city" => $pickup_point_city,
            "country" => $pickup_point_country,
        ];
        WC()->session->set("wildrobot_pickup_points", $pickup_points);

        // Backward compat: also store flat session keys (used by single-package flows)
        WC()->session->set("wildrobot_pickup_point_id", $pickup_point_id);
        WC()->session->set(
            "wildrobot_pickup_point_carrier",
            $pickup_point_carrier,
        );
        WC()->session->set("wildrobot_pickup_point_type", $pickup_point_type);
        WC()->session->set("wildrobot_pickup_point_name", $pickup_point_name);

        WC()->session->set(
            "wildrobot_pickup_point_postcode",
            $pickup_point_postcode,
        );
        WC()->session->set("wildrobot_pickup_point_city", $pickup_point_city);
        WC()->session->set(
            "wildrobot_pickup_point_country",
            $pickup_point_country,
        );

        WC()->session->set(
            "wildrobot_pickup_point_for_chosen_shipping_methods",
            $chosen_shipping_methods,
        );

        wp_send_json_success();
    }

    /**
     * AJAX handler to get pickup points for frontend
     */
    public function ajax_get_pickup_points()
    {
        check_ajax_referer("wildrobot_select_pickuppoint", "nonce");

        $carrier = sanitize_text_field(wp_unslash($_POST["carrier"] ?? ""));
        $postcode = sanitize_text_field(wp_unslash($_POST["postcode"] ?? ""));
        $country_code = sanitize_text_field(wp_unslash($_POST["country_code"] ?? "NO"));
        $pickup_point_type = sanitize_text_field(
            wp_unslash($_POST["pickup_point_type"] ?? "all"),
        );
        $profrakt_product = sanitize_text_field(
            wp_unslash($_POST["profrakt_product"] ?? ""),
        );

        if (empty($carrier) || empty($postcode)) {
            wp_send_json_error([
                "message" => __(
                    "Carrier and postcode are required",
                    "wildrobot",
                ),
            ]);
            return;
        }

        // Parse combined carrier value if needed
        if (strpos($carrier, "profrakt::") === 0) {
            $profrakt_product = substr($carrier, strlen("profrakt::"));
            $carrier = "profrakt";
        }

        $pickup_points_api = new Wildrobot_Pickup_Points(
            $carrier,
            $profrakt_product,
        );
        $pickup_points = $pickup_points_api->get_pickup_points(
            $postcode,
            $country_code,
            $pickup_point_type,
        );

        if (is_wp_error($pickup_points)) {
            wp_send_json_error([
                "message" => $pickup_points->get_error_message(),
            ]);
            return;
        }

        wp_send_json_success([
            "pickup_points" => $pickup_points,
        ]);
    }

    /**
     * Copies the session pickup point selection onto the order meta.
     *
     * @param int        $order_id        The order ID.
     * @param array      $posted_data     Checkout posted data (unused).
     * @param WC_Order   $order           The order.
     * @param bool       $cleanup_session Whether to unset the session keys after
     *                                    saving. Block checkout passes false so a
     *                                    failed payment retry still validates;
     *                                    its session is cleared on cart empty.
     */
    public function save_pickup_point_to_order(
        $order_id,
        $posted_data,
        $order,
        $cleanup_session = true
    ) {
        if (!WC()->session) {
            return;
        }

        // Multi-package: read per-package pickup points array
        $pickup_points = WC()->session->get("wildrobot_pickup_points", []);
        if (is_array($pickup_points) && !empty($pickup_points)) {
            // Filter out entries without an id
            $valid_points = array_filter($pickup_points, function ($point) {
                return !empty($point["id"]);
            });

            if (!empty($valid_points)) {
                // Store the full array for multi-package orders
                $order->update_meta_data(
                    "_wildrobot_pickup_points",
                    $valid_points,
                );

                // Backward compat: also store flat keys from the first pickup point
                $first_point = reset($valid_points);
                $order->update_meta_data(
                    "_wildrobot_pickup_point_id",
                    $first_point["id"],
                );
                $order->update_meta_data(
                    "_wildrobot_pickup_point_carrier",
                    $first_point["carrier"] ?? "",
                );
                $order->update_meta_data(
                    "_wildrobot_pickup_point_type",
                    $first_point["type"] ?? "",
                );
                $order->update_meta_data(
                    "_wildrobot_pickup_point_name",
                    $first_point["name"] ?? "",
                );
                $order->update_meta_data(
                    "_wildrobot_pickup_point_postcode",
                    $first_point["postcode"] ?? "",
                );
                $order->update_meta_data(
                    "_wildrobot_pickup_point_city",
                    $first_point["city"] ?? "",
                );
                $order->update_meta_data(
                    "_wildrobot_pickup_point_country",
                    $first_point["country"] ?? "",
                );

                $order->save();
            }
        }

        // Save requiresTollDeclaration from shipping rate meta to order meta
        foreach ($order->get_shipping_methods() as $shipping_item) {
            if ($shipping_item->get_method_id() === "wildrobot_freight") {
                if ($shipping_item->get_meta("requiresTollDeclaration")) {
                    $order->update_meta_data(
                        "_wildrobot_requires_toll_declaration",
                        true,
                    );
                    $order->save();
                }
                break;
            }
        }

        // A required pickup point may legitimately be missing when the
        // lookup failed at checkout — tell the merchant on the order.
        $this->flag_missing_required_pickup($order);

        if ($cleanup_session) {
            $this->clear_session_pickup_points();
        }
    }

    /**
     * Removes all wildrobot pickup point keys from the WC session.
     */
    public function clear_session_pickup_points()
    {
        if (!WC()->session) {
            return;
        }

        WC()->session->__unset("wildrobot_pickup_points");
        WC()->session->__unset("wildrobot_pickup_point_id");
        WC()->session->__unset("wildrobot_pickup_point_carrier");
        WC()->session->__unset("wildrobot_pickup_point_type");
        WC()->session->__unset("wildrobot_pickup_point_name");
        WC()->session->__unset("wildrobot_pickup_point_postcode");
        WC()->session->__unset("wildrobot_pickup_point_city");
        WC()->session->__unset("wildrobot_pickup_point_country");
        WC()->session->__unset(
            "wildrobot_pickup_point_for_chosen_shipping_methods",
        );
    }

    /**
     * Returns package indexes whose chosen wildrobot method requires a pickup
     * point but has none selected in the session. Shared by classic checkout
     * validation and the Store API (block checkout) validation.
     *
     * @return int[] Package indexes missing a required pickup point.
     */
    public function get_packages_missing_required_pickup()
    {
        $missing = [];
        if (!WC()->session) {
            return $missing;
        }

        $pickup_points = $this->get_session_pickup_points();

        foreach (
            $this->get_chosen_methods_requiring_pickup()
            as $package_index => $shipping_method
        ) {
            $package_pickup = $pickup_points[$package_index] ?? [];
            if (!empty($package_pickup["id"])) {
                continue;
            }

            // Only block the order when the customer could actually have
            // chosen a pickup point. If the lookup fails (backend blocked
            // or unreachable, quota exhausted) or finds nothing, the
            // customer must not be stranded: let the order through. The
            // merchant is notified via the admin notice and the order is
            // flagged in flag_missing_required_pickup().
            if ($this->pickup_points_available($package_index, $shipping_method)) {
                $missing[] = $package_index;
            }
        }

        return $missing;
    }

    /**
     * Chosen wildrobot shipping methods that require a pickup point, keyed
     * by package index.
     *
     * @return array<int, Wildrobot_Shipping_Method>
     */
    private function get_chosen_methods_requiring_pickup()
    {
        $methods = [];
        if (!WC()->session) {
            return $methods;
        }

        $chosen_shipping_methods = WC()->session->get(
            "chosen_shipping_methods",
        ) ?? [];
        $registered_methods = WC()->shipping()->get_shipping_methods();
        if (!isset($registered_methods["wildrobot_freight"])) {
            return $methods;
        }

        foreach ($chosen_shipping_methods as $package_index => $chosen_method) {
            if (
                !is_string($chosen_method) ||
                strpos($chosen_method, "wildrobot_freight") === false
            ) {
                continue;
            }
            $parts = explode(":", $chosen_method, 2);
            if (count($parts) < 2 || $parts[0] !== "wildrobot_freight") {
                continue;
            }
            $shipping_method = new Wildrobot_Shipping_Method($parts[1]);
            if ($shipping_method->get_option("require_pickup_point") !== "yes") {
                continue;
            }
            $methods[$package_index] = $shipping_method;
        }

        return $methods;
    }

    /**
     * Per-package pickup point selections stored in the WC session.
     *
     * @return array
     */
    private function get_session_pickup_points()
    {
        $pickup_points = WC()->session
            ? WC()->session->get("wildrobot_pickup_points", [])
            : [];
        return is_array($pickup_points) ? $pickup_points : [];
    }

    /**
     * Whether pickup points can currently be offered for a package. Uses
     * the same (cached) lookup the shipping method uses to hide itself.
     *
     * @param int                       $package_index   Package index.
     * @param Wildrobot_Shipping_Method $shipping_method The chosen method.
     * @return bool
     */
    private function pickup_points_available($package_index, $shipping_method)
    {
        $packages = WC()->cart ? WC()->cart->get_shipping_packages() : [];
        $package = $packages[$package_index] ?? null;
        if (!$package) {
            return true;
        }

        $availability = Wildrobot_Pickup_Points::availability_for_package(
            $shipping_method->get_option("carrier"),
            $shipping_method->get_option("pickup_point_type", "all"),
            $package,
        );
        if (!$availability["available"]) {
            wc_get_logger()->warning(
                "Pickup point requirement skipped: none can be offered",
                [
                    "source" => "wildrobot-pickup-points",
                    "package_index" => $package_index,
                    "method" => $shipping_method->get_option("title"),
                    "code" => $availability["code"],
                    "reason" => $availability["reason"],
                ],
            );
        }
        return $availability["available"];
    }

    /**
     * Flags an order that was placed with a pickup-point-required method
     * but no pickup point (the lookup failed or found nothing at checkout),
     * so the merchant chooses one before sending.
     *
     * @param WC_Order $order The order.
     */
    private function flag_missing_required_pickup($order)
    {
        $pickup_points = $this->get_session_pickup_points();

        foreach (
            $this->get_chosen_methods_requiring_pickup()
            as $package_index => $shipping_method
        ) {
            if (!empty($pickup_points[$package_index]["id"])) {
                continue;
            }

            $error = Wildrobot_Backend_Status::get_error();
            $reason = $error
                ? (string) $error["message"]
                : __(
                    "No pickup points were available for the customer's postcode.",
                    "wildrobot",
                );

            $order->update_meta_data("_wildrobot_pickup_point_missing", $reason);
            $order->save();
            $order->add_order_note(
                sprintf(
                    /* translators: 1: shipping method title, 2: reason */
                    __(
                        'WildRobot: the customer could not choose a pickup point for "%1$s" (%2$s). Choose a pickup point before sending this order.',
                        "wildrobot",
                    ),
                    $shipping_method->get_option("title"),
                    $reason,
                ),
            );
        }
    }

    public function stop_checkout_if_pickup_point_not_set()
    {
        $missing = $this->get_packages_missing_required_pickup();
        if (!empty($missing)) {
            wc_add_notice(
                __(
                    "You must select a pickup point for this shipping method.",
                    "wildrobot",
                ),
                "error",
            );
        }
    }

    /**
     * Renders pickup point selectors on the Kustom Checkout page.
     * Hooked to: kco_wc_before_extra_fields (Klarna Checkout for WooCommerce plugin).
     *
     * Classic checkout uses woocommerce_review_order_after_shipping which does not fire in KCO;
     * this method uses the KCO-specific hook instead. Renders a <div> wrapper (not a <tr>)
     * because there is no surrounding table in the KCO template. If the customer has not yet
     * entered a postcode (it lives inside the Klarna iframe), the container is still rendered
     * with an empty pickupPoints array so the JS address-change handler can populate it later.
     */
    public function insert_pickup_container_kco()
    {
        $packages = WC()->shipping()->get_packages();
        $registered_methods = WC()->shipping()->get_shipping_methods();
        $session_pickup_points = WC()->session
            ? WC()->session->get("wildrobot_pickup_points", [])
            : [];
        if (!is_array($session_pickup_points)) {
            $session_pickup_points = [];
        }

        if (!WC()->session) {
            return;
        }

        foreach ($packages as $package_index => $package) {
            $chosen_method =
                WC()->session->chosen_shipping_methods[$package_index] ?? "";

            if (
                empty($chosen_method) ||
                strpos($chosen_method, "wildrobot_freight") === false
            ) {
                continue;
            }

            if (!isset($registered_methods["wildrobot_freight"])) {
                continue;
            }

            $parts = explode(":", $chosen_method, 2);
            $instance_id = $parts[1] ?? "";
            $shipping_method = new Wildrobot_Shipping_Method($instance_id);

            if ($shipping_method->get_option("enable_pickup_points") !== "yes") {
                continue;
            }

            $carrier_raw = $shipping_method->get_option("carrier");
            $pickup_point_type = $shipping_method->get_option(
                "pickup_point_type",
            );

            $carrier = $carrier_raw;
            $profrakt_product = "";
            if (strpos($carrier_raw, "profrakt::") === 0) {
                $carrier = "profrakt";
                $profrakt_product = substr(
                    $carrier_raw,
                    strlen("profrakt::"),
                );
            }

            $postcode = $package["destination"]["postcode"] ?? "";
            $country = $package["destination"]["country"] ?? "";

            // Fetch pickup points if we already have a postcode (e.g. returning customer).
            // If not, leave the array empty — the JS kco_shipping_address_changed handler
            // will fetch and inject them once the customer fills in the Klarna iframe.
            $pickup_points = [];
            if (!empty($postcode)) {
                $pp_api = new Wildrobot_Pickup_Points($carrier, $profrakt_product);
                $result = $pp_api->get_pickup_points(
                    $postcode,
                    $country,
                    $pickup_point_type,
                );
                if (!is_wp_error($result) && is_array($result)) {
                    $pickup_points = $result;
                }
            }

            $current_pickup_point_id =
                $session_pickup_points[$package_index]["id"] ?? "";

            $pickup_point_data = [
                "pickupPoints" => $pickup_points,
                "ajaxUrl" => admin_url("admin-ajax.php"),
                "nonce" => wp_create_nonce("wildrobot_select_pickuppoint"),
                "carrier" => $carrier,
                "currentPickupPointId" => $current_pickup_point_id,
                "pluginUrl" => plugin_dir_url(__DIR__) . "app/static/images",
                "packageIndex" => $package_index,
                "openingHoursText" => __("Opening hours", "wildrobot"),
                "changeText" => __("Change pickup point", "wildrobot"),
                // Extra keys consumed by the JS kco_shipping_address_changed handler
                "pickupPointType" => $pickup_point_type,
                "profraktProduct" => $profrakt_product,
            ];
            ?>
			<div class="wildrobot-kco-pickup-section" style="margin:1em 0">
				<strong><?php echo esc_html(apply_filters(
        "wildrobot_pickup_point_table_label",
        __("Pickup point", "wildrobot"),
    )); ?></strong>
				<div class="wildrobot-pickuppoint-container"
					data-props='<?php echo esc_attr(
        wp_json_encode($pickup_point_data),
    ); ?>'></div>
				<?php if (empty($postcode)) : ?>
					<p class="wildrobot-kco-no-postcode" style="margin:.5em 0 0;color:#666;font-size:.9em;">
						<?php esc_html_e(
        "Enter your address above to see available pickup points.",
        "wildrobot",
    ); ?>
					</p>
				<?php endif; ?>
			</div>
			<?php
        }
    }

    /**
     * Saves the pickup point to an order confirmed through Kustom Checkout.
     * Hooked to: kco_wc_confirm_klarna_order (fires in the customer's browser on the
     * thank-you page redirect, so WC()->session is available).
     *
     * Acts as a guaranteed fallback: if woocommerce_checkout_order_processed already ran
     * with session access the meta is already set and we return immediately; if it ran
     * server-side (Klarna push callback, no session) this method saves what was missed.
     */
    public function save_pickup_point_to_order_from_kco($order_id)
    {
        $order = wc_get_order($order_id);
        if (!$order || !WC()->session) {
            return;
        }

        // Already saved by woocommerce_checkout_order_processed — nothing to do.
        if (!empty($order->get_meta("_wildrobot_pickup_point_id"))) {
            return;
        }

        $this->save_pickup_point_to_order($order_id, [], $order);
    }

    /**
     * Builds the Svelte selector props for one shipping package.
     *
     * Returns null when the package's chosen method is not a wildrobot method
     * with pickup points enabled or when the destination has no postcode. A
     * failed lookup or one that finds nothing still returns props (with an
     * empty pickupPoints list and, for failures, a customer-safe error text)
     * so the selector can show an error or empty state.
     *
     * @param int   $package_index The package index.
     * @param array $package       The shipping package.
     * @return array|null Props for the PickupPointSelector component.
     */
    public function get_package_pickup_point_data($package_index, $package)
    {
        if (!WC()->session) {
            return null;
        }

        $registered_methods = WC()->shipping()->get_shipping_methods();
        if (!isset($registered_methods["wildrobot_freight"])) {
            return null;
        }

        $chosen_method =
            WC()->session->chosen_shipping_methods[$package_index] ?? "";
        if (
            empty($chosen_method) ||
            strpos($chosen_method, "wildrobot_freight") === false
        ) {
            return null;
        }

        $parts = explode(":", $chosen_method, 2);
        $instance_id = $parts[1] ?? "";
        $shipping_method = new Wildrobot_Shipping_Method($instance_id);

        // get_option() returns the string "no" (truthy) when disabled,
        // so compare explicitly against "yes" — matches the KCO path.
        if ($shipping_method->get_option("enable_pickup_points") !== "yes") {
            return null;
        }

        $carrier_raw = $shipping_method->get_option("carrier");
        $pickup_point_type = $shipping_method->get_option("pickup_point_type");

        // Parse combined carrier value
        $carrier = $carrier_raw;
        $profrakt_product = "";
        if (strpos($carrier_raw, "profrakt::") === 0) {
            $carrier = "profrakt";
            $profrakt_product = substr($carrier_raw, strlen("profrakt::"));
        }

        $postcode = $package["destination"]["postcode"] ?? "";
        $country = $package["destination"]["country"] ?? "";
        if (empty($postcode)) {
            return null;
        }

        $logger = wc_get_logger();
        $wildrobot_pickup_points = new Wildrobot_Pickup_Points(
            $carrier,
            $profrakt_product,
        );
        $pickup_points = $wildrobot_pickup_points->get_pickup_points(
            $postcode,
            $country,
            $pickup_point_type,
        );

        // A failed or empty lookup still returns selector props: the customer
        // must see why nothing is offered instead of an empty shipping row.
        // The technical reason stays in the log; only a customer-safe text
        // is sent to the browser.
        $error_text = "";
        if (is_wp_error($pickup_points)) {
            $logger->error("Error getting pickup points", [
                "source" => "wildrobot-pickup-points",
                "postcode" => $postcode,
                "package_index" => $package_index,
                "error" => $pickup_points->get_error_message(),
            ]);
            $pickup_points = [];
            $error_text = __(
                "Pickup points could not be loaded right now. Please try again.",
                "wildrobot",
            );
        } elseif (!is_array($pickup_points)) {
            $pickup_points = [];
        }

        if (!empty($pickup_points)) {
            $logger->debug(
                "Received pickup points for postal code " . $postcode,
                [
                    "source" => "wildrobot-pickup-points",
                    "pickup_points" => $pickup_points,
                    "package_index" => $package_index,
                ],
            );
        }

        $session_pickup_points = WC()->session->get(
            "wildrobot_pickup_points",
            [],
        );
        if (!is_array($session_pickup_points)) {
            $session_pickup_points = [];
        }

        return [
            "pickupPoints" => $pickup_points,
            "ajaxUrl" => admin_url("admin-ajax.php"),
            "nonce" => wp_create_nonce("wildrobot_select_pickuppoint"),
            "carrier" => $carrier,
            "currentPickupPointId" =>
                $session_pickup_points[$package_index]["id"] ?? "",
            "pluginUrl" => plugin_dir_url(__DIR__) . "app/static/images",
            "packageIndex" => $package_index,
            "requirePickupPoint" =>
                $shipping_method->get_option("require_pickup_point") === "yes",
            "notSelectedText" => $shipping_method->get_option(
                "not_selected_pickup_point_text",
                __("Choose pickup point", "wildrobot"),
            ),
            "error" => $error_text,
            "emptyText" => __(
                "No pickup points found for your area.",
                "wildrobot",
            ),
            "retryText" => __("Try again", "wildrobot"),
            "openingHoursText" => __("Opening hours", "wildrobot"),
            "changeText" => __("Change pickup point", "wildrobot"),
        ];
    }

    /**
     * AJAX handler returning pickup point data for every shipping package.
     * Used by the block checkout integration, where there is no server-rendered
     * container — the client asks for the current session's package data
     * whenever the address or selected shipping rate changes.
     */
    public function ajax_get_checkout_pickup_data()
    {
        check_ajax_referer("wildrobot_select_pickuppoint", "nonce");

        if (!WC()->cart || !WC()->session) {
            wp_send_json_error(["message" => "Cart not available"]);
            return;
        }

        // Populate shipping packages for this request (admin-ajax does not
        // run checkout rendering, so packages are not calculated yet).
        WC()->cart->calculate_shipping();

        $packages_data = [];
        foreach (
            WC()->shipping()->get_packages()
            as $package_index => $package
        ) {
            $data = $this->get_package_pickup_point_data(
                $package_index,
                $package,
            );
            if ($data !== null) {
                $packages_data[] = $data;
            }
        }

        wp_send_json_success(["packages" => $packages_data]);
    }

    /**
     * Adds pickup point selection to cart totals if enabled.
     * Renders one pickup point selector per package that uses wildrobot_freight.
     * Hooked to: woocommerce_cart_totals_after_shipping, woocommerce_review_order_after_shipping
     */
    public function insert_pickup_container()
    {
        $packages = WC()->shipping()->get_packages();
        $logger = wc_get_logger();

        foreach ($packages as $package_index => $package) {
            $pickup_point_data = $this->get_package_pickup_point_data(
                $package_index,
                $package,
            );
            if ($pickup_point_data === null) {
                continue;
            }

            $pickup_points = $pickup_point_data["pickupPoints"];
            $current_pickup_point_identifier =
                $pickup_point_data["currentPickupPointId"];

            $pickup_point_options = [
                "" => $pickup_point_data["notSelectedText"],
            ];
            foreach ($pickup_points as $index => $pickup_point) {
                if (!is_array($pickup_point)) {
                    $logger->warning(
                        "Invalid pickup point at index {$index}",
                        [
                            "source" => "wildrobot-pickup-points",
                            "expected" => "array",
                            "got" => gettype($pickup_point),
                            "value" => $pickup_point,
                        ],
                    );
                    continue;
                }
                if (
                    !isset(
                        $pickup_point["id"],
                        $pickup_point["name"],
                        $pickup_point["postcode"],
                        $pickup_point["city"],
                    )
                ) {
                    $missing_keys = array_diff(
                        ["id", "name", "postcode", "city"],
                        array_keys($pickup_point),
                    );
                    $logger->warning(
                        "Pickup point at index {$index} missing required keys",
                        [
                            "source" => "wildrobot-pickup-points",
                            "missing_keys" => $missing_keys,
                            "available_keys" => array_keys($pickup_point),
                            "pickup_point" => $pickup_point,
                        ],
                    );
                    continue;
                }
                $pickup_point_options[$pickup_point["id"]] =
                    $pickup_point["name"] .
                    " " .
                    $pickup_point["postcode"] .
                    " " .
                    $pickup_point["city"];
            }

            ?>
		<tr class="wildrobot-pickuppoint-row">
			<th><?php echo esc_html(apply_filters(
       "wildrobot_pickup_point_table_label",
       __("Pickup point", "wildrobot"),
   )); ?></th>
			<td>
				<div class="wildrobot-pickuppoint-container"
					data-props='<?php echo esc_attr(wp_json_encode($pickup_point_data)); ?>'></div>
				<noscript>
					<?php woocommerce_form_field(
         "wildrobot_select_pickuppoint_" . $package_index,
         [
             "type" => "select",
             "class" => [
                 "wildrobot_select_pickuppoint form-row-wide",
             ],
             "required" => false,
             "options" => $pickup_point_options,
             "default" => $current_pickup_point_identifier,
         ],
     ); ?>
				</noscript>
			</td>
		</tr>
<?php
        }
    }

    /**
     * Register the stylesheets for the public-facing side of the site.
     *
     * @since    1.0.0
     */
    public function enqueue_styles()
    {
        // Enqueue Svelte pickup points styles on cart/checkout
        if (is_cart() || is_checkout()) {
            $this->enqueue_svelte_bundle("frontend/pickup-points", "style");
        }
    }

    /**
     * Register the JavaScript for the public-facing side of the site.
     *
     * @since    1.0.0
     */
    public function enqueue_scripts()
    {
        // Enqueue Svelte pickup points on cart/checkout
        if (is_cart() || is_checkout()) {
            $this->enqueue_svelte_bundle("frontend/pickup-points", "script");
        }

        // Block checkout (WC Blocks): the pickup selector mounts via a
        // checkout slot-fill instead of server-rendered containers.
        if (
            (is_cart() && has_block("woocommerce/cart")) ||
            (is_checkout() && has_block("woocommerce/checkout"))
        ) {
            // The bundle is an ES module, which WooCommerce's dependency
            // detection cannot attribute a window.wc.* read to (no
            // document.currentScript). A classic bridge script declares the
            // WooCommerce dependencies, reads the global and passes it on.
            $bridge_handle = $this->enqueue_block_checkout_bridge();
            if (!$bridge_handle) {
                return;
            }
            $handle = $this->enqueue_svelte_bundle(
                "frontend/block-checkout",
                "script",
                [
                    "wp-plugins",
                    "wp-element",
                    "wp-data",
                    "wc-blocks-checkout",
                    "wc-blocks-data-store",
                    $bridge_handle,
                ],
            );
            if ($handle) {
                // Printed before the bridge, which extends the same object.
                wp_add_inline_script(
                    $bridge_handle,
                    "window.wildrobotBlockCheckout = " .
                        wp_json_encode([
                            "ajaxUrl" => admin_url("admin-ajax.php"),
                            "nonce" => wp_create_nonce(
                                "wildrobot_select_pickuppoint",
                            ),
                            "i18n" => [
                                "loading" => __(
                                    "Loading pickup points…",
                                    "wildrobot",
                                ),
                                "loadFailed" => __(
                                    "Pickup points could not be loaded right now. Please try again.",
                                    "wildrobot",
                                ),
                                "retry" => __("Try again", "wildrobot"),
                                "requiredLoading" => __(
                                    "Pickup points are still loading. Please wait a moment and try again.",
                                    "wildrobot",
                                ),
                                "requiredUnavailable" => __(
                                    "This shipping method needs a pickup point, but none could be loaded. Try again or choose another shipping method.",
                                    "wildrobot",
                                ),
                            ],
                        ]) .
                        ";",
                    "before",
                );
            }
        }
    }

    /**
     * Enqueue the classic companion script of the block-checkout bundle.
     *
     * It reads window.wc.blocksCheckout on behalf of the module bundle, so
     * WooCommerce's dependency detection sees a registered classic script
     * with wc-blocks-checkout and wc-blocks-data-store declared.
     *
     * @return string|null The script handle, or null when the file is missing.
     */
    private function enqueue_block_checkout_bridge()
    {
        $file = "frontend/block-checkout-bridge.js";
        $path = plugin_dir_path(__DIR__) . "app/dist/" . $file;
        if (!file_exists($path)) {
            return null;
        }
        $handle = "wildrobot-block-checkout-bridge";
        wp_enqueue_script(
            $handle,
            plugin_dir_url(__DIR__) . "app/dist/" . $file,
            ["wc-blocks-checkout", "wc-blocks-data-store"],
            filemtime($path),
            true,
        );
        return $handle;
    }

    /**
     * Helper to enqueue a Svelte bundle.
     *
     * @param string $bundle The bundle name (e.g., 'frontend/pickup-points').
     * @param string $type   Either 'script', 'style', or 'both'.
     * @param array  $deps   Script dependencies (registered WP handles).
     * @return string|null The script handle if a script was enqueued.
     */
    private function enqueue_svelte_bundle($bundle, $type = "both", $deps = [])
    {
        $dist_path = plugin_dir_path(__DIR__) . "app/dist/";
        $dist_url = plugin_dir_url(__DIR__) . "app/dist/";

        $js_file = $bundle . ".js";
        $handle = "wildrobot-" . str_replace("/", "-", $bundle);
        $script_enqueued = false;

        if (
            ($type === "script" || $type === "both") &&
            file_exists($dist_path . $js_file)
        ) {
            $script_enqueued = true;
            wp_enqueue_script(
                $handle,
                $dist_url . $js_file,
                $deps,
                filemtime($dist_path . $js_file),
                true,
            );

            // Add type="module" to the script tag
            add_filter(
                "script_loader_tag",
                function ($tag, $script_handle) use ($handle) {
                    if ($script_handle === $handle) {
                        return str_replace(
                            " src=",
                            ' type="module" src=',
                            $tag,
                        );
                    }
                    return $tag;
                },
                10,
                2,
            );
        }

        if ($type === "style" || $type === "both") {
            $this->enqueue_shared_styles();
        }

        return $script_enqueued ? $handle : null;
    }

    /**
     * Enqueue shared Tailwind/DaisyUI styles (only loads once).
     */
    private function enqueue_shared_styles()
    {
        static $enqueued = false;
        if ($enqueued) {
            return;
        }

        $dist_path = plugin_dir_path(__DIR__) . "app/dist/";
        $dist_url = plugin_dir_url(__DIR__) . "app/dist/";

        // Check for tailwind.css in root
        if (file_exists($dist_path . "tailwind.css")) {
            wp_enqueue_style(
                "wildrobot-styles",
                $dist_url . "tailwind.css",
                [],
                filemtime($dist_path . "tailwind.css"),
            );
            $enqueued = true;
            return;
        }

        // Fallback: find CSS in assets folder
        $css_files = glob($dist_path . "assets/*.css");
        if (!empty($css_files)) {
            $css_file = basename($css_files[0]);
            wp_enqueue_style(
                "wildrobot-styles",
                $dist_url . "assets/" . $css_file,
                [],
                filemtime($css_files[0]),
            );
            $enqueued = true;
        }
    }
}
