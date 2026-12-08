<?php

/**
 * Consignment payload builder for Profrakt API.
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
 * Builds consignment payloads from WooCommerce orders for Profrakt.
 *
 * @package    Wildrobot
 * @subpackage Wildrobot/includes
 */
class Wildrobot_Consignment
{
    /**
     * Build a Profrakt consignment payload from a WooCommerce order.
     *
     * @param WC_Order $order The WooCommerce order.
     * @param array|null $override Optional override fields for consignment.
     * @param bool $for_draft True when building the editable draft for the
     *                        override drawer: an order without a usable weight
     *                        then yields one package with weight 0 for the
     *                        merchant to fill in, instead of an error.
     * @return array|WP_Error The payload array or WP_Error on failure.
     */
    public static function build_payload($order, $override = null, $for_draft = false)
    {
        // Find the wildrobot_freight shipping item. An order can still be sent
        // without one, but only through a manual override that carries the
        // carrier, product and packages itself.
        $wildrobot_shipping = null;
        foreach ($order->get_shipping_methods() as $item) {
            if ($item->get_method_id() === "wildrobot_freight") {
                $wildrobot_shipping = $item;
                break;
            }
        }

        $has_override = is_array($override);

        if (!$wildrobot_shipping && !$has_override) {
            return new WP_Error(
                "no_wildrobot_shipping",
                __("No WildRobot shipping method found on this order. Use Override to send it manually.", "wildrobot"),
                ["status" => 400],
            );
        }

        // Carrier, agreement, services and per-package split weight are derived
        // from the shipping method instance and only apply when the order uses
        // one. For an override-only send the override supplies these instead.
        $product_id = "";
        $agreement_id = null;
        $services = [];
        $split_weight = 0;

        if ($wildrobot_shipping) {
            $instance_id = $wildrobot_shipping->get_instance_id();

            // Load carrier from shipping method instance
            $shipping_method = new Wildrobot_Shipping_Method($instance_id);
            $carrier = $shipping_method->get_option("carrier", "");

            if (strpos($carrier, "profrakt::") !== 0) {
                return new WP_Error(
                    "not_profrakt",
                    __("This shipping method does not use Profrakt", "wildrobot"),
                    ["status" => 400],
                );
            }

            // Parse "profrakt::carrier_id__product_id"
            $profrakt_part = substr($carrier, strlen("profrakt::"));
            $carrier_parts = explode("__", $profrakt_part, 2);
            if (count($carrier_parts) !== 2) {
                return new WP_Error(
                    "invalid_carrier",
                    __("Invalid Profrakt carrier format", "wildrobot"),
                    ["status" => 400],
                );
            }

            $carrier_id = $carrier_parts[0];
            $product_id = $carrier_parts[1];

            // Resolve agreement_id: prefer shipping_method_configs, fall back to agreements lookup
            $configs = wildrobot_get_option("shipping_method_configs", []);
            $config = $configs[strval($instance_id)] ?? null;

            if ($config && !empty($config["agreement_id"])) {
                $agreement_id = $config["agreement_id"];
            } else {
                // Look up from stored agreements by carrier_id
                $agreements = wildrobot_get_option("profrakt_agreements", []);
                foreach ($agreements as $agreement) {
                    if (($agreement["carrier"]["identifier"] ?? "") === $carrier_id) {
                        $agreement_id = $agreement["id"] ?? null;
                        break;
                    }
                }
            }

            if (!$agreement_id) {
                return new WP_Error(
                    "no_agreement",
                    __("No Profrakt agreement found for this carrier", "wildrobot"),
                    ["status" => 400],
                );
            }

            $split_weight = floatval($shipping_method->get_option("split_weight", 0));

            // Build services from shipping method config
            if ($config && !empty($config["services"])) {
                foreach ($config["services"] as $service) {
                    if (!empty($service["enabled"])) {
                        $svc = ["id" => $service["id"]];
                        if (!empty($service["message"])) {
                            $svc["message"] = $service["message"];
                        }
                        $services[] = $svc;
                    }
                }
            }
        }

        // Build consignee from shipping address
        $consignee = [
            "name" => trim($order->get_shipping_first_name() . " " . $order->get_shipping_last_name()),
            "address1" => $order->get_shipping_address_1(),
            "postcode" => $order->get_shipping_postcode(),
            "city" => $order->get_shipping_city(),
            "country" => $order->get_shipping_country(),
        ];

        $address2 = $order->get_shipping_address_2();
        if (!empty($address2)) {
            $consignee["address2"] = $address2;
        }

        $email = $order->get_billing_email();
        if (!empty($email)) {
            $consignee["email"] = $email;
        }

        $phone = $order->get_billing_phone();
        if (!empty($phone)) {
            $consignee["mobile"] = $phone;
        }

        // Build return address (Profrakt parts.returnAddress) if configured.
        // Profrakt's CParts schema uses "returnAddress" (a CPartInfo), not
        // "consignor" — an unknown key is silently dropped by the API.
        $return_address = Wildrobot_Return_Address::normalize(
            wildrobot_get_option("return_address", []),
        );
        $parts_data = ["consignee" => $consignee];

        $missing_fields = [];
        foreach (Wildrobot_Return_Address::REQUIRED_FIELDS as $field) {
            if ($return_address[$field] === "") {
                $missing_fields[] = $field;
            }
        }

        if (!empty($missing_fields) && !Wildrobot_Return_Address::is_blank($return_address)) {
            // Warn when a return address is partially configured but incomplete —
            // it is silently dropped (Profrakt falls back to the on-file address),
            // which is surprising to the merchant who half-filled the form. The
            // country alone is the stored default, not a configured address.
            $provided = array_keys(
                array_filter($return_address, static fn($v) => $v !== ""),
            );
            wc_get_logger()->warning(
                "Return address partially configured — dropped",
                [
                    "source" => "wildrobot-consignment",
                    "missing_fields" => $missing_fields,
                    "provided_keys" => $provided,
                ],
            );
        }

        if (empty($missing_fields)) {
            $sender = [
                "address1" => $return_address["address1"],
                "postcode" => $return_address["postcode"],
                "city"     => $return_address["city"],
                "country"  => $return_address["country"],
            ];
            // CPartInfo has a single "name" field (no "contact"). Prefer the
            // company, fall back to the contact person.
            $name = !empty($return_address["company"])
                ? $return_address["company"]
                : ($return_address["contact"] ?? "");
            if (!empty($name)) {
                $sender["name"] = $name;
            }
            if (!empty($return_address["address2"])) {
                $sender["address2"] = $return_address["address2"];
            }
            if (!empty($return_address["phone"])) {
                $sender["mobile"] = $return_address["phone"];
            }
            if (!empty($return_address["email"])) {
                $sender["email"] = $return_address["email"];
            }
            $parts_data["returnAddress"] = $sender;
        }

        $pickup_point_id = $order->get_meta("_wildrobot_pickup_point_id");
        if (!empty($pickup_point_id)) {
            $service_partner = [
                "number" => intval($pickup_point_id),
                "country" => $order->get_shipping_country(),
            ];

            $pickup_point_name = $order->get_meta("_wildrobot_pickup_point_name");
            if (!empty($pickup_point_name)) {
                $service_partner["name"] = $pickup_point_name;
            }

            $parts_data["servicePartner"] = $service_partner;
        }

        // Build the base packages from the order weight. When the override
        // carries its own packages (the drawer always sends them), or for an
        // override-only send without a WildRobot shipping method, the override
        // supplies the packages and the order weight is not needed.
        $items = [];
        $override_has_items = $has_override && !empty($override["items"]) && is_array($override["items"]);
        if ($wildrobot_shipping && !$override_has_items) {
            // Weightless items count as the default package weight, the
            // same way checkout weighed the cart.
            $total_weight = Wildrobot_Cart_Utils::get_order_weight($order);

            if ($total_weight > 0) {
                // Split into multiple packages when split_weight is configured
                $items = self::build_split_items($total_weight, $split_weight);
            } elseif ($for_draft) {
                // Keep the carrier product and pickup point prefilled; the
                // drawer asks for the weight before estimating or sending.
                $items = [
                    [
                        "itemType" => "package",
                        "amount" => 1,
                        "weight" => 0,
                    ],
                ];
            } else {
                return new WP_Error(
                    "no_weight",
                    __("No weight available — set product weights or configure a default package weight in WildRobot settings", "wildrobot"),
                    ["status" => 400],
                );
            }
        }

        // Build the consignment
        $consignment = [
            "transportAgreement" => $agreement_id,
            "product" => $product_id,
            "parts" => $parts_data,
            "items" => $items,
            "references" => [
                "consignor" => sprintf("Order #%s", $order->get_order_number()),
            ],
        ];

        if (!empty($services)) {
            $consignment["services"] = $services;
        }

        if ($has_override) {
            $consignment = self::apply_override($consignment, $override, $order);
            if (is_wp_error($consignment)) {
                return $consignment;
            }
        }

        // Final completeness check. The override-only path starts from an empty
        // carrier/product/items base, so verify the override actually filled
        // them in before sending an unusable consignment to Profrakt.
        if (
            empty($consignment["transportAgreement"]) ||
            $consignment["product"] === "" ||
            empty($consignment["items"])
        ) {
            return new WP_Error(
                "incomplete_consignment",
                __("Carrier, product and at least one package are required", "wildrobot"),
                ["status" => 400],
            );
        }

        return [
            "consignments" => [$consignment],
        ];
    }

    /**
     * Build a Profrakt items array, splitting into multiple packages when split_weight is set.
     *
     * @param float $total_weight Total order weight.
     * @param float $split_weight Maximum weight per package (0 = no split).
     * @return array
     */
    private static function build_split_items($total_weight, $split_weight)
    {
        if ($split_weight <= 0 || $total_weight <= $split_weight) {
            return [
                [
                    "itemType" => "package",
                    "amount" => 1,
                    "weight" => $total_weight,
                ],
            ];
        }

        $full_count = (int) floor($total_weight / $split_weight);
        $remainder = round($total_weight - $full_count * $split_weight, 3);
        $items = [];

        if ($full_count > 0) {
            $items[] = [
                "itemType" => "package",
                "amount" => $full_count,
                "weight" => $split_weight,
            ];
        }

        if ($remainder > 0.001) {
            $items[] = [
                "itemType" => "package",
                "amount" => 1,
                "weight" => $remainder,
            ];
        }

        return $items;
    }

    /**
     * Create a consignment for an order via the Profrakt backend.
     *
     * Builds the payload, validates credentials, calls the backend, stores the
     * resulting consignment metadata on the order, and adds an order note. This
     * is the shared implementation behind both the REST endpoint and the bulk
     * order action.
     *
     * @param WC_Order   $order    The WooCommerce order.
     * @param array|null $override Optional override fields for the consignment.
     * @return array{success:bool,message:string,consignment:?array,status:int}
     */
    public static function create_for_order($order, $override = null)
    {
        $logger = wc_get_logger();
        $order_id = $order->get_id();

        // Build the payload
        $payload = self::build_payload($order, $override);

        if (is_wp_error($payload)) {
            $logger->warning("Consignment payload build failed", [
                "source" => "wildrobot-consignment",
                "order_id" => $order_id,
                "error" => $payload->get_error_message(),
            ]);
            return [
                "success" => false,
                "message" => $payload->get_error_message(),
                "consignment" => null,
                "status" => $payload->get_error_data()["status"] ?? 400,
            ];
        }

        // Validate Profrakt credentials
        if (!wildrobot_has_profrakt_api_key()) {
            return [
                "success" => false,
                "message" => __("Profrakt API key is not configured", "wildrobot"),
                "consignment" => null,
                "status" => 400,
            ];
        }

        $managership_id = wildrobot_get_option("profrakt_managership_id", "");
        if (empty($managership_id)) {
            return [
                "success" => false,
                "message" => __("Profrakt managership is not configured", "wildrobot"),
                "consignment" => null,
                "status" => 400,
            ];
        }

        // Send to backend
        $backend_url = wildrobot_get_backend_url();
        $api_key = wildrobot_get_api_key();
        $profrakt_env = wildrobot_get_option("profrakt_env", "production");

        $request_url = add_query_arg(
            ["env" => $profrakt_env],
            trailingslashit($backend_url) . "api/v1/profrakt/consignments",
        );

        $logger->info("Creating consignment", [
            "source" => "wildrobot-consignment",
            "order_id" => $order_id,
            "url" => $request_url,
            "payload" => $payload,
        ]);

        $response = wp_remote_post($request_url, [
            "headers" => [
                "x-api-key" => $api_key,
                "X-Profrakt-Key" => wildrobot_get_profrakt_api_key(),
                "X-Profrakt-Sender" => $managership_id,
                "Content-Type" => "application/json",
            ],
            "body" => wp_json_encode($payload),
            "timeout" => 30,
            "sslverify" => wildrobot_should_verify_ssl(),
        ]);

        if (is_wp_error($response)) {
            $error_message = $response->get_error_message();
            $logger->error("Consignment request failed", [
                "source" => "wildrobot-consignment",
                "order_id" => $order_id,
                "error" => $error_message,
            ]);
            return [
                "success" => false,
                "message" => sprintf(__("Request failed: %s", "wildrobot"), $error_message),
                "consignment" => null,
                "status" => 500,
            ];
        }

        $status_code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        $logger->info("Consignment response", [
            "source" => "wildrobot-consignment",
            "order_id" => $order_id,
            "status_code" => $status_code,
            "response" => $body,
        ]);

        if ($status_code !== 200 && $status_code !== 201) {
            // Prefer the descriptive "message" (e.g. "Requires service partner")
            // over the generic HTTP reason phrase in "error" (e.g. "Bad Request").
            $detail = $body["message"] ?? $body["error"] ?? null;
            if (is_array($detail)) {
                $detail = implode("; ", array_map("strval", $detail));
            }
            $error_message = $detail ?: __("Unknown error from Profrakt", "wildrobot");
            return [
                "success" => false,
                "message" => $error_message,
                "consignment" => null,
                "status" => $status_code ?: 500,
            ];
        }

        // Extract consignment data from response
        $consignment = $body["consignment"] ?? null;
        if (!$consignment) {
            return [
                "success" => false,
                "message" => __("Unexpected response format from Profrakt", "wildrobot"),
                "consignment" => null,
                "status" => 500,
            ];
        }

        // Store latest consignment metadata on order
        $order->update_meta_data("_wildrobot_consignment_data", $consignment);
        $order->update_meta_data("_wildrobot_consignment_id", $consignment["id"] ?? "");
        $order->update_meta_data("_wildrobot_consignment_number", $consignment["numberWithChecksum"] ?? "");
        $order->update_meta_data("_wildrobot_tracking_url", $consignment["trackingUrl"] ?? "");
        $order->update_meta_data("_wildrobot_consignment_pdf", $consignment["consignmentPdf"] ?? "");

        // Append to history
        $history = $order->get_meta("_wildrobot_consignment_history");
        if (!is_array($history)) {
            $history = [];
        }
        $history[] = [
            "consignment" => $consignment,
            "created_at" => current_time("c"),
        ];
        $order->update_meta_data("_wildrobot_consignment_history", $history);

        $order->save();

        // Add order note with tracking URL
        $tracking_url = $consignment["trackingUrl"] ?? "";
        $consignment_number = $consignment["numberWithChecksum"] ?? $consignment["number"] ?? "";
        if (!empty($tracking_url)) {
            $order->add_order_note(
                sprintf(
                    __("WildRobot: Consignment created — %s (%s)", "wildrobot"),
                    $consignment_number,
                    $tracking_url,
                ),
            );
        } else {
            $order->add_order_note(
                sprintf(
                    __("WildRobot: Consignment created — %s", "wildrobot"),
                    $consignment_number,
                ),
            );
        }

        // Optionally transition the order to a configured status after a successful consignment.
        // Best-effort: the consignment is already created and paid for, so a
        // bad/invalid status must never bubble an exception that would abort a
        // bulk batch or make the caller think the send failed.
        $post_status = wildrobot_get_option("consignment_created_status", "");
        if (!empty($post_status) && $order->get_status() !== $post_status) {
            try {
                $order->update_status(
                    $post_status,
                    sprintf(
                        __('WildRobot: Order status set to "%1$s" after consignment %2$s was created.', "wildrobot"),
                        $post_status,
                        $consignment_number,
                    ),
                );
                $logger->info("Order status updated after consignment", [
                    "source" => "wildrobot-consignment",
                    "order_id" => $order_id,
                    "new_status" => $post_status,
                ]);
            } catch (\Exception $e) {
                $logger->error("Failed to set order status after consignment (consignment was still created)", [
                    "source" => "wildrobot-consignment",
                    "order_id" => $order_id,
                    "new_status" => $post_status,
                    "error" => $e->getMessage(),
                ]);
            }
        }

        return [
            "success" => true,
            "message" => __("Consignment created successfully", "wildrobot"),
            "consignment" => $consignment,
            "status" => 200,
        ];
    }

    /**
     * Apply a safe subset of override values to a consignment payload.
     *
     * @param array $consignment Base consignment payload.
     * @param array $override Override values from API request.
     * @param WC_Order $order The WooCommerce order.
     * @return array|WP_Error Updated consignment or WP_Error on invalid override.
     */
    private static function apply_override($consignment, $override, $order)
    {
        if (!empty($override["transportAgreement"])) {
            $transport_agreement = absint($override["transportAgreement"]);
            if ($transport_agreement <= 0) {
                return new WP_Error(
                    "invalid_transport_agreement",
                    __("Invalid transport agreement", "wildrobot"),
                    ["status" => 400],
                );
            }
            $consignment["transportAgreement"] = $transport_agreement;
        }

        if (!empty($override["product"])) {
            $consignment["product"] = sanitize_text_field($override["product"]);
        }

        if (array_key_exists("parts", $override) && is_array($override["parts"])) {
            if (array_key_exists("servicePartner", $override["parts"])) {
                $service_partner = self::sanitize_service_partner(
                    $override["parts"]["servicePartner"],
                    $order->get_shipping_country(),
                );

                if (is_wp_error($service_partner)) {
                    return $service_partner;
                }

                if (empty($service_partner)) {
                    unset($consignment["parts"]["servicePartner"]);
                } else {
                    $consignment["parts"]["servicePartner"] = $service_partner;
                }
            }
        }

        if (array_key_exists("items", $override) && is_array($override["items"])) {
            $items = self::sanitize_items($override["items"]);
            if (is_wp_error($items)) {
                return $items;
            }
            $consignment["items"] = $items;
        }

        if (array_key_exists("services", $override) && is_array($override["services"])) {
            $services = self::sanitize_services($override["services"]);
            if (is_wp_error($services)) {
                return $services;
            }
            if (empty($services)) {
                unset($consignment["services"]);
            } else {
                $consignment["services"] = $services;
            }
        }

        return $consignment;
    }

    /**
     * Sanitize an overridden service partner object.
     *
     * @param mixed $raw_service_partner Raw service partner payload.
     * @param string $default_country Country fallback.
     * @return array|null|WP_Error
     */
    private static function sanitize_service_partner($raw_service_partner, $default_country)
    {
        if ($raw_service_partner === null || $raw_service_partner === false) {
            return null;
        }

        if (!is_array($raw_service_partner)) {
            return new WP_Error(
                "invalid_service_partner",
                __("Invalid service partner format", "wildrobot"),
                ["status" => 400],
            );
        }

        $number_raw = $raw_service_partner["number"] ?? "";
        if ($number_raw === "") {
            return null;
        }

        $number = absint($number_raw);
        if ($number <= 0) {
            return new WP_Error(
                "invalid_service_partner_number",
                __("Service partner number must be a positive integer", "wildrobot"),
                ["status" => 400],
            );
        }

        $service_partner = [
            "number" => $number,
            "country" => sanitize_text_field(
                $raw_service_partner["country"] ?? $default_country ?? "NO",
            ),
        ];

        if (!empty($raw_service_partner["name"])) {
            $service_partner["name"] = sanitize_text_field($raw_service_partner["name"]);
        }

        return $service_partner;
    }

    /**
     * Sanitize overridden package items.
     *
     * @param array $raw_items Raw items array from request.
     * @return array|WP_Error
     */
    private static function sanitize_items($raw_items)
    {
        $items = [];

        foreach ($raw_items as $index => $raw_item) {
            if (!is_array($raw_item)) {
                return new WP_Error(
                    "invalid_item",
                    sprintf(__("Item %d has invalid format", "wildrobot"), $index + 1),
                    ["status" => 400],
                );
            }

            $item_type = sanitize_text_field($raw_item["itemType"] ?? "package");
            if ($item_type === "") {
                $item_type = "package";
            }

            $amount = absint($raw_item["amount"] ?? 1);
            if ($amount <= 0) {
                return new WP_Error(
                    "invalid_item_amount",
                    sprintf(__("Item %d amount must be greater than 0", "wildrobot"), $index + 1),
                    ["status" => 400],
                );
            }

            $weight = floatval($raw_item["weight"] ?? 0);
            if ($weight <= 0) {
                return new WP_Error(
                    "invalid_item_weight",
                    sprintf(__("Item %d weight must be greater than 0", "wildrobot"), $index + 1),
                    ["status" => 400],
                );
            }

            $item = [
                "itemType" => $item_type,
                "amount" => $amount,
                "weight" => $weight,
            ];

            foreach (["length", "width", "height"] as $dimension) {
                if (!array_key_exists($dimension, $raw_item)) {
                    continue;
                }
                if ($raw_item[$dimension] === "" || $raw_item[$dimension] === null) {
                    continue;
                }

                $value = floatval($raw_item[$dimension]);
                if ($value <= 0) {
                    return new WP_Error(
                        "invalid_item_dimension",
                        sprintf(
                            __("Item %d %s must be greater than 0", "wildrobot"),
                            $index + 1,
                            $dimension,
                        ),
                        ["status" => 400],
                    );
                }
                $item[$dimension] = $value;
            }

            $items[] = $item;
        }

        if (empty($items)) {
            return new WP_Error(
                "no_items",
                __("At least one package item is required", "wildrobot"),
                ["status" => 400],
            );
        }

        return $items;
    }

    /**
     * Sanitize overridden service list.
     *
     * @param array $raw_services Raw services payload.
     * @return array|WP_Error
     */
    private static function sanitize_services($raw_services)
    {
        $services = [];

        foreach ($raw_services as $service) {
            if (!is_array($service) || empty($service["id"])) {
                continue;
            }

            $entry = [
                "id" => sanitize_text_field($service["id"]),
            ];
            if (!empty($service["message"])) {
                $entry["message"] = sanitize_text_field($service["message"]);
            }
            $services[] = $entry;
        }

        return $services;
    }
}
