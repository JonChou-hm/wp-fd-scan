<?php
/**
 * Cost estimates for the order override drawer.
 *
 * One place that asks the backend's Profrakt cost proxy for prices and turns
 * the carrier's cost rows into the provider-neutral shape the admin UI
 * displays. Profrakt evaluates every combination of the `agreements` and
 * `products` it is given, so this class sends one request per agreement with
 * only that agreement's products: no duplicate rows, no "product X is not
 * available for agreement Y" errors, and one carrier call per agreement
 * instead of one per (agreement × product) pair.
 *
 * @package    Wildrobot
 * @subpackage Wildrobot/includes
 */

if (!defined("ABSPATH")) {
    exit();
}

class Wildrobot_Cost_Estimates
{
    const LOG_SOURCE = "wildrobot-consignment";

    /** Seconds to wait for one cost request to the backend. */
    const REQUEST_TIMEOUT = 15;

    /**
     * Estimate costs for a set of agreement/product groups.
     *
     * @param array $groups    List of ['agreement' => int, 'products' => string[]].
     * @param array $consignee ['postcode' => string, 'country' => string, 'address1' => string (optional)].
     * @param array $items     List of ['itemType', 'amount', 'weight', 'length'?, 'width'?, 'height'?, 'volume'?].
     * @return array|WP_Error ['estimations' => array[], 'errors' => array[]]; WP_Error (with a
     *                        'status' in its data) when the input is invalid or every request failed.
     */
    public static function estimate($groups, $consignee, $items)
    {
        if (!wildrobot_has_profrakt_api_key()) {
            return new WP_Error(
                "wildrobot_profrakt_not_configured",
                __("Profrakt API key is not configured", "wildrobot"),
                ["status" => 400],
            );
        }

        $managership_id = wildrobot_get_option("profrakt_managership_id", "");
        if (empty($managership_id)) {
            return new WP_Error(
                "wildrobot_profrakt_not_configured",
                __("Profrakt managership is not configured", "wildrobot"),
                ["status" => 400],
            );
        }

        $groups = self::sanitize_groups($groups);
        if (empty($groups)) {
            return new WP_Error(
                "wildrobot_invalid_request",
                __("No carrier products to estimate", "wildrobot"),
                ["status" => 400],
            );
        }

        $consignee = self::sanitize_consignee($consignee);
        if ($consignee === null) {
            return new WP_Error(
                "wildrobot_invalid_request",
                __("A postcode is required to estimate costs", "wildrobot"),
                ["status" => 400],
            );
        }

        $items = self::sanitize_items($items);
        if ($items === null) {
            return new WP_Error(
                "wildrobot_invalid_request",
                __("Each package needs a weight above 0", "wildrobot"),
                ["status" => 400],
            );
        }

        $request_url = add_query_arg(
            ["env" => wildrobot_get_option("profrakt_env", "production")],
            trailingslashit(wildrobot_get_backend_url()) . "api/v1/profrakt/costs",
        );
        $headers = [
            "x-api-key" => wildrobot_get_api_key(),
            "X-Profrakt-Key" => wildrobot_get_profrakt_api_key(),
            "X-Profrakt-Sender" => $managership_id,
            "Content-Type" => "application/json",
        ];

        $estimations = [];
        $errors = [];
        $first_failure = null;
        $failed_groups = 0;

        foreach ($groups as $group) {
            $result = self::request_group($request_url, $headers, $group, $consignee, $items);

            if (is_wp_error($result)) {
                $failed_groups++;
                if ($first_failure === null) {
                    $first_failure = $result;
                }
                foreach ($group["products"] as $product) {
                    $errors[] = [
                        "agreement" => $group["agreement"],
                        "product" => $product,
                        "message" => $result->get_error_message(),
                    ];
                }
                continue;
            }

            foreach ($result["estimations"] as $estimation) {
                $estimations[] = self::normalize_estimation($estimation, $group["agreement"]);
            }
            foreach ($result["errors"] as $error) {
                $errors[] = [
                    "agreement" => intval($error["agreement"] ?? $group["agreement"]),
                    "product" => (string) ($error["product"] ?? ""),
                    "message" => (string) ($error["message"] ?? __("The product could not be priced", "wildrobot")),
                ];
            }
        }

        if ($first_failure !== null && $failed_groups === count($groups)) {
            return $first_failure;
        }

        return ["estimations" => $estimations, "errors" => $errors];
    }

    /**
     * Turn one Profrakt cost row into the shape the UI renders.
     *
     * Same mapping as checkout pricing: `net` is the freight cost including
     * surcharges (what the shop pays, excl. VAT), `gross` the carrier's list
     * price. Profrakt prices in NOK and does not return a currency.
     *
     * @param array $estimation One entry of Profrakt's MultipleCostResponse.estimations.
     * @param int   $agreement  Agreement the row was requested for (fallback when the row has none).
     * @return array
     */
    public static function normalize_estimation($estimation, $agreement = 0)
    {
        return [
            "agreement" => intval($estimation["agreement"] ?? $agreement),
            "product" => (string) ($estimation["product"] ?? ""),
            "net" => floatval($estimation["freightCostNetIncSurcharges"] ?? 0),
            "netIncVat" => floatval($estimation["freightCostNetIncSurchargesIncVAT"] ?? 0),
            "gross" => floatval($estimation["freightCostGross"] ?? 0),
            "currency" => "NOK",
            "workingDays" => isset($estimation["workingDays"]) ? intval($estimation["workingDays"]) : null,
            "expectedDelivery" => (string) ($estimation["expectedDelivery"] ?? ""),
            "requiresTollDeclaration" => !empty($estimation["requiresTollDeclaration"]),
        ];
    }

    /**
     * POST one agreement's products to the backend cost proxy.
     *
     * @return array|WP_Error ['estimations' => array[], 'errors' => array[]] from Profrakt.
     */
    private static function request_group($request_url, $headers, $group, $consignee, $items)
    {
        $logger = wc_get_logger();
        $body = [
            "agreements" => [$group["agreement"]],
            "products" => $group["products"],
            "consignee" => $consignee,
            "items" => $items,
        ];

        if (wildrobot_is_debug()) {
            $logger->debug("Estimating shipping costs", [
                "source" => self::LOG_SOURCE,
                "url" => $request_url,
                "agreement" => $group["agreement"],
                "products" => $group["products"],
                "consignee" => $consignee,
                "items" => $items,
            ]);
        }

        $response = wp_remote_post($request_url, [
            "headers" => $headers,
            "body" => wp_json_encode($body),
            "timeout" => self::REQUEST_TIMEOUT,
            "sslverify" => wildrobot_should_verify_ssl(),
        ]);

        if (is_wp_error($response)) {
            $logger->error("Cost estimation request failed", [
                "source" => self::LOG_SOURCE,
                "agreement" => $group["agreement"],
                "error" => $response->get_error_message(),
            ]);
            return new WP_Error(
                "wildrobot_cost_request_failed",
                sprintf(__("Request failed: %s", "wildrobot"), $response->get_error_message()),
                ["status" => 500],
            );
        }

        $status_code = intval(wp_remote_retrieve_response_code($response));
        $decoded = json_decode(wp_remote_retrieve_body($response), true);

        if (wildrobot_is_debug()) {
            $logger->debug("Cost estimation response", [
                "source" => self::LOG_SOURCE,
                "agreement" => $group["agreement"],
                "status_code" => $status_code,
                "response" => $decoded,
            ]);
        }

        if ($status_code !== 200 || !is_array($decoded)) {
            $message = is_array($decoded)
                ? $decoded["message"] ?? ($decoded["error"] ?? null)
                : null;
            if (!is_string($message) || $message === "") {
                $message = __("Unknown error from Profrakt", "wildrobot");
            }
            $logger->warning("Cost estimation returned an error", [
                "source" => self::LOG_SOURCE,
                "agreement" => $group["agreement"],
                "status_code" => $status_code,
                "message" => $message,
            ]);
            return new WP_Error("wildrobot_cost_request_failed", $message, [
                "status" => $status_code >= 400 ? $status_code : 500,
            ]);
        }

        return [
            "estimations" => is_array($decoded["estimations"] ?? null) ? $decoded["estimations"] : [],
            "errors" => is_array($decoded["errors"] ?? null) ? $decoded["errors"] : [],
        ];
    }

    /**
     * Keep only well-formed groups: a positive agreement id and at least one
     * product identifier; products are de-duplicated within a group.
     */
    private static function sanitize_groups($groups)
    {
        $clean = [];
        if (!is_array($groups)) {
            return $clean;
        }
        foreach ($groups as $group) {
            if (!is_array($group)) {
                continue;
            }
            $agreement = intval($group["id"] ?? ($group["agreement"] ?? 0));
            if ($agreement <= 0 || !is_array($group["products"] ?? null)) {
                continue;
            }
            $products = [];
            foreach ($group["products"] as $product) {
                $product = is_string($product) ? trim($product) : "";
                if ($product !== "" && !in_array($product, $products, true)) {
                    $products[] = $product;
                }
            }
            if (empty($products)) {
                continue;
            }
            $clean[] = ["agreement" => $agreement, "products" => $products];
        }
        return $clean;
    }

    /**
     * @return array|null Consignee with a postcode, or null when none was given.
     */
    private static function sanitize_consignee($consignee)
    {
        if (!is_array($consignee)) {
            return null;
        }
        $postcode = is_string($consignee["postcode"] ?? null) ? trim($consignee["postcode"]) : "";
        if ($postcode === "") {
            return null;
        }
        $country = is_string($consignee["country"] ?? null) ? strtoupper(trim($consignee["country"])) : "";
        $clean = [
            "postcode" => $postcode,
            "country" => $country !== "" ? $country : "NO",
        ];
        $address = is_string($consignee["address1"] ?? null) ? trim($consignee["address1"]) : "";
        if ($address !== "") {
            $clean["address1"] = $address;
        }
        return $clean;
    }

    /**
     * @return array|null Items with a positive amount and weight, or null when any item is unusable.
     */
    private static function sanitize_items($items)
    {
        if (!is_array($items) || empty($items)) {
            return null;
        }
        $clean = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                return null;
            }
            $weight = floatval($item["weight"] ?? 0);
            if ($weight <= 0) {
                return null;
            }
            $entry = [
                "itemType" => is_string($item["itemType"] ?? null) && $item["itemType"] !== "" ? $item["itemType"] : "package",
                "amount" => max(1, intval($item["amount"] ?? 1)),
                "weight" => $weight,
            ];
            foreach (["length", "width", "height", "volume"] as $dimension) {
                $value = floatval($item[$dimension] ?? 0);
                if ($value > 0) {
                    $entry[$dimension] = $value;
                }
            }
            $clean[] = $entry;
        }
        return $clean;
    }
}
