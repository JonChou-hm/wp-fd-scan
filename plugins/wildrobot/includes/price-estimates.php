<?php

/**
 * Carrier price estimates for checkout rates.
 *
 * One place that asks the WildRobot backend for Profrakt cost estimates,
 * batches the products of every WildRobot method in the zone that share a
 * carrier agreement into a single request, and caches the answers for a
 * few minutes so an address edit or a second calculation of the same
 * package does not hit the carrier again.
 *
 * @package    Wildrobot
 * @subpackage Wildrobot/includes
 */

if (!defined("ABSPATH")) {
    exit(); // Exit if accessed directly.
}

class Wildrobot_Price_Estimates
{
    const LOG_SOURCE = "wildrobot-shipping-pricing";

    /** Transient name prefix. */
    const CACHE_PREFIX = "wildrobot_pe_";

    /** How long a successful estimate is reused (seconds). */
    const CACHE_TTL = 600;

    /** How long a failed lookup is remembered (seconds). */
    const FAILURE_TTL = 60;

    /** Request timeout towards the backend (seconds). */
    const REQUEST_TIMEOUT = 6;

    /**
     * Estimates already resolved during this request, keyed by cache key.
     * Holds the normalised estimate, or null when the carrier could not
     * price the product.
     *
     * @var array<string, array|null>
     */
    private static $memo = [];

    /**
     * Products of sibling methods, keyed by zone + carrier + split weight.
     *
     * @var array<string, string[]>
     */
    private static $siblings = [];

    /**
     * Get the estimate for one shipping method instance and package.
     *
     * @param string $carrier      Carrier setting ("profrakt::carrier_id__product_id").
     * @param array  $package      WooCommerce shipping package.
     * @param float  $split_weight Maximum weight per parcel (0 = no split).
     * @param int    $instance_id  Shipping method instance id (for logging).
     * @return array|null Normalised estimate (net, gross, requiresTollDeclaration, raw) or null.
     */
    public static function get($carrier, $package, $split_weight, $instance_id = 0)
    {
        $logger = wc_get_logger();

        $ref = self::parse_carrier($carrier);
        if (!$ref) {
            $logger->warning("Invalid Profrakt carrier format", [
                "source" => self::LOG_SOURCE,
                "carrier" => $carrier,
            ]);
            return null;
        }

        $postcode = trim((string) ($package["destination"]["postcode"] ?? ""));
        if ($postcode === "") {
            return null;
        }
        $country = (string) ($package["destination"]["country"] ?? "NO");
        $items = self::build_split_items(
            Wildrobot_Cart_Utils::get_package_weight($package),
            $split_weight,
        );

        $key = self::cache_key($ref["carrier_id"], $ref["product_id"], $country, $postcode, $items);
        $cached = self::read_cache($key);
        if ($cached !== false) {
            if (wildrobot_is_debug()) {
                $logger->debug("Price estimate served from cache", [
                    "source" => self::LOG_SOURCE,
                    "instance_id" => $instance_id,
                    "product_id" => $ref["product_id"],
                    "postcode" => $postcode,
                    "country" => $country,
                    "estimate_found" => $cached !== null,
                ]);
            }
            return $cached;
        }

        $agreement_id = self::find_agreement_id($ref["carrier_id"]);
        if (!$agreement_id) {
            $logger->warning("No matching Profrakt agreement found", [
                "source" => self::LOG_SOURCE,
                "carrier_id" => $ref["carrier_id"],
            ]);
            return null;
        }

        // Price every product of this agreement that another WildRobot
        // method in the zone will ask for, in the same request.
        $products = self::sibling_products($package, $ref, $split_weight);
        $address = (string) ($package["destination"]["address"] ?? "");

        $estimations = self::request(
            $agreement_id,
            $products,
            $country,
            $postcode,
            $address,
            $items,
            $instance_id,
        );

        // A transport error or a rejected request: remember briefly so a
        // degraded backend costs one timeout per agreement, not one per
        // method per address edit.
        if ($estimations === null) {
            foreach ($products as $product_id) {
                self::write_cache(
                    self::cache_key($ref["carrier_id"], $product_id, $country, $postcode, $items),
                    null,
                );
            }
            return null;
        }

        $result = null;
        foreach ($products as $product_id) {
            $estimate = self::normalise($estimations, $product_id);
            self::write_cache(
                self::cache_key($ref["carrier_id"], $product_id, $country, $postcode, $items),
                $estimate,
            );
            if ($product_id === $ref["product_id"]) {
                $result = $estimate;
            }
        }

        if ($result === null) {
            $logger->warning("No matching estimation found for product", [
                "source" => self::LOG_SOURCE,
                "product_id" => $ref["product_id"],
                "estimations" => $estimations,
            ]);
        }

        return $result;
    }

    /**
     * Split "profrakt::carrier_id__product_id" into its parts.
     *
     * @param string $carrier Carrier setting value.
     * @return array{carrier_id: string, product_id: string}|null
     */
    public static function parse_carrier($carrier)
    {
        if (!is_string($carrier) || strpos($carrier, "profrakt::") !== 0) {
            return null;
        }
        $parts = explode("__", substr($carrier, strlen("profrakt::")), 2);
        if (count($parts) !== 2 || $parts[0] === "" || $parts[1] === "") {
            return null;
        }
        return ["carrier_id" => $parts[0], "product_id" => $parts[1]];
    }

    /**
     * Build a Profrakt items array, splitting into several parcels when a
     * split weight is configured.
     *
     * @param float $total_weight Total weight in the shop's weight unit.
     * @param float $split_weight Maximum weight per parcel (0 = no split).
     * @return array
     */
    public static function build_split_items($total_weight, $split_weight)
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
     * Cache key for one product: carrier reference + merchant account +
     * destination + parcel weights. Deliberately not the Profrakt
     * agreement id, so the same key shape works for other providers.
     *
     * @param string $carrier_id Profrakt carrier identifier.
     * @param string $product_id Profrakt product identifier.
     * @param string $country    Destination country.
     * @param string $postcode   Destination postcode.
     * @param array  $items      Parcel list from build_split_items().
     * @return string
     */
    private static function cache_key($carrier_id, $product_id, $country, $postcode, $items)
    {
        $parts = [
            "profrakt",
            $carrier_id,
            $product_id,
            (string) wildrobot_get_option("profrakt_managership_id", ""),
            (string) wildrobot_get_option("profrakt_env", "production"),
            strtoupper($country),
            preg_replace("/\s+/", "", $postcode),
            $items,
        ];
        return self::CACHE_PREFIX . md5(wp_json_encode($parts));
    }

    /**
     * Read an estimate from the request memo or the transient cache.
     *
     * @param string $key Cache key.
     * @return array|null|false The estimate, null for a cached miss, false when not cached.
     */
    private static function read_cache($key)
    {
        if (array_key_exists($key, self::$memo)) {
            return self::$memo[$key];
        }

        $stored = get_transient($key);
        if (!is_array($stored) || !array_key_exists("estimate", $stored)) {
            return false;
        }

        self::$memo[$key] = $stored["estimate"];
        return $stored["estimate"];
    }

    /**
     * Store an estimate (or a miss) for later calculations.
     *
     * @param string     $key      Cache key.
     * @param array|null $estimate Normalised estimate, or null when unavailable.
     * @return void
     */
    private static function write_cache($key, $estimate)
    {
        self::$memo[$key] = $estimate;

        $ttl = $estimate === null ? self::FAILURE_TTL : self::CACHE_TTL;
        /**
         * Filter how long a price estimate is reused, in seconds.
         *
         * @param int        $ttl      Seconds; 0 disables the cache.
         * @param array|null $estimate The estimate being stored (null for a failed lookup).
         */
        $ttl = (int) apply_filters("wildrobot_price_estimate_cache_ttl", $ttl, $estimate);
        if ($ttl <= 0) {
            return;
        }

        // Wrapped so a stored null is distinguishable from "not cached".
        set_transient($key, ["estimate" => $estimate], $ttl);
    }

    /**
     * Forget every cached estimate for the current request.
     *
     * Transients expire on their own; this only resets the in-request memo
     * so tests and long-running processes can start over.
     *
     * @return void
     */
    public static function reset_memo()
    {
        self::$memo = [];
        self::$siblings = [];
    }

    /**
     * Find the stored agreement id for a carrier.
     *
     * @param string $carrier_id Profrakt carrier identifier.
     * @return int|string|null
     */
    private static function find_agreement_id($carrier_id)
    {
        foreach (wildrobot_get_option("profrakt_agreements", []) as $agreement) {
            if (($agreement["carrier"]["identifier"] ?? "") === $carrier_id) {
                return $agreement["id"] ?? null;
            }
        }
        return null;
    }

    /**
     * Products to price together with the requested one: every enabled
     * WildRobot method in the package's zone that estimates prices on the
     * same carrier with the same parcel split. The requested product comes
     * first.
     *
     * @param array $package      WooCommerce shipping package.
     * @param array $ref          Parsed carrier reference of the requesting method.
     * @param float $split_weight Split weight of the requesting method.
     * @return string[] Unique product identifiers.
     */
    private static function sibling_products($package, $ref, $split_weight)
    {
        $products = [$ref["product_id"]];

        if (!class_exists("WC_Shipping_Zones")) {
            return $products;
        }

        $zone = WC_Shipping_Zones::get_zone_matching_package($package);
        if (!$zone) {
            return $products;
        }

        $memo_key = $zone->get_id() . "|" . $ref["carrier_id"] . "|" . (string) $split_weight;
        if (!isset(self::$siblings[$memo_key])) {
            $found = [];
            foreach ($zone->get_shipping_methods(true) as $method) {
                if ($method->id !== "wildrobot_freight") {
                    continue;
                }
                if ($method->get_option("enable_price_estimation", "no") !== "yes") {
                    continue;
                }
                if (floatval($method->get_option("split_weight", 0)) != $split_weight) {
                    continue;
                }
                $sibling = self::parse_carrier($method->get_option("carrier", ""));
                if ($sibling && $sibling["carrier_id"] === $ref["carrier_id"]) {
                    $found[] = $sibling["product_id"];
                }
            }
            self::$siblings[$memo_key] = $found;
        }

        return array_values(array_unique(array_merge($products, self::$siblings[$memo_key])));
    }

    /**
     * Ask the backend for cost estimates.
     *
     * @param int|string $agreement_id Profrakt agreement id.
     * @param string[]   $products     Product identifiers to price.
     * @param string     $country      Destination country.
     * @param string     $postcode     Destination postcode.
     * @param string     $address      Destination street address (may be empty).
     * @param array      $items        Parcel list.
     * @param int        $instance_id  Requesting shipping method instance (for logging).
     * @return array|null The estimations list, or null when the request failed.
     */
    private static function request($agreement_id, $products, $country, $postcode, $address, $items, $instance_id)
    {
        $logger = wc_get_logger();

        $body = [
            "agreements" => [$agreement_id],
            "products" => $products,
            "consignee" => [
                "postcode" => $postcode,
                "country" => $country,
            ],
            "items" => $items,
        ];
        if ($address !== "") {
            $body["consignee"]["address1"] = $address;
        }

        $request_url = add_query_arg(
            ["env" => wildrobot_get_option("profrakt_env", "production")],
            trailingslashit(wildrobot_get_backend_url()) . "api/v1/profrakt/costs",
        );

        // Log the request without the customer's street address; postcode
        // and country are enough to trace an estimate.
        $logged_body = $body;
        unset($logged_body["consignee"]["address1"]);
        $logger->debug("Requesting price estimate", [
            "source" => self::LOG_SOURCE,
            "instance_id" => $instance_id,
            "url" => $request_url,
            "body" => $logged_body,
        ]);

        /**
         * Filter the timeout of a price estimate request, in seconds.
         *
         * @param int $timeout Seconds.
         */
        $timeout = (int) apply_filters("wildrobot_price_estimate_timeout", self::REQUEST_TIMEOUT);

        $response = wp_remote_post($request_url, [
            "headers" => [
                "x-api-key" => wildrobot_get_api_key(),
                "X-Profrakt-Key" => wildrobot_get_profrakt_api_key(),
                "X-Profrakt-Sender" => wildrobot_get_option("profrakt_managership_id", ""),
                "Content-Type" => "application/json",
            ],
            "body" => wp_json_encode($body),
            "timeout" => max(1, $timeout),
            "sslverify" => wildrobot_should_verify_ssl(),
        ]);

        if (is_wp_error($response)) {
            $logger->error("Price estimate request failed", [
                "source" => self::LOG_SOURCE,
                "error" => $response->get_error_message(),
                "products" => $products,
            ]);
            return null;
        }

        $status_code = wp_remote_retrieve_response_code($response);
        $response_body = json_decode(wp_remote_retrieve_body($response), true);

        if ($status_code !== 200) {
            $logger->warning("Price estimate returned non-200", [
                "source" => self::LOG_SOURCE,
                "status" => $status_code,
                "response" => $response_body,
                "products" => $products,
            ]);
            return null;
        }

        $logger->debug("Price estimate response", [
            "source" => self::LOG_SOURCE,
            "response" => $response_body,
        ]);

        $estimations = $response_body["estimations"] ?? [];
        return is_array($estimations) ? $estimations : [];
    }

    /**
     * Pick the estimation for a product and normalise it.
     *
     * @param array  $estimations Estimations from the backend.
     * @param string $product_id  Product identifier.
     * @return array|null
     */
    private static function normalise($estimations, $product_id)
    {
        foreach ($estimations as $estimation) {
            if (!is_array($estimation) || ($estimation["product"] ?? "") !== $product_id) {
                continue;
            }
            return [
                "net" => floatval($estimation["freightCostNetIncSurcharges"] ?? 0),
                "gross" => floatval($estimation["freightCostGross"] ?? 0),
                "requiresTollDeclaration" => !empty($estimation["requiresTollDeclaration"]),
                "raw" => $estimation,
            ];
        }
        return null;
    }
}
