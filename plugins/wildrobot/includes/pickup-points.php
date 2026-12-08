<?php

/**
 * Pickup Points Wrapper Class
 *
 * @link       https://wildrobot.no
 * @since      1.0.0
 *
 * @package    Wildrobot
 * @subpackage Wildrobot/includes
 */

if (!defined("ABSPATH")) {
    exit(); // Exit if accessed directly.
}

/**
 * Pickup Points Wrapper Class
 *
 * A wrapper class to handle pickup points from different carriers like Bring, Postnord, Helthjem
 */
class Wildrobot_Pickup_Points
{
    /**
     * Cache duration in seconds
     *
     * @var int
     */
    private $cache_duration = 600;

    /**
     * Carrier to use
     *
     * @var string
     */
    private $carrier;

    /**
     * Profrakt product identifier (carrier__product format)
     *
     * @var string
     */
    private $profrakt_product = "";

    /**
     * Constructor
     *
     * @param string $carrier Carrier to use (bring, postnord, profrakt)
     * @param string $profrakt_product Profrakt product (carrier__product format)
     */
    public function __construct(
        $carrier = "bring",
        $profrakt_product = ""
    ) {
        $this->carrier = $carrier;
        $this->profrakt_product = $profrakt_product;
    }

    /**
     * Set carrier
     *
     * @param string $carrier Carrier to use (bring, postnord, profrakt)
     * @return void
     */
    public function set_carrier($carrier)
    {
        $this->carrier = $carrier;
    }

    /**
     * Set Profrakt product
     *
     * @param string $profrakt_product Profrakt product (carrier__product format)
     * @return void
     */
    public function set_profrakt_product($profrakt_product)
    {
        $this->profrakt_product = $profrakt_product;
    }

    /**
     * Get pickup points by postal code (calls backend API)
     *
     * The lookup is keyed on carrier, product, postcode, country and type
     * only. The street address and city are deliberately left out: every
     * backend lookup costs the merchant a quota unit, and a customer edits
     * the street line several times while typing. Points are sorted by
     * distance from the postcode instead of the exact street, and one cached
     * lookup serves the checkout selector, the availability check and every
     * address edit within the same postcode.
     *
     * @param string $postal_code Postal code
     * @param string $country_code Country code (default: 'NO')
     * @param string $pickup_point_type Pickup point type (default: 'all')
     * @return array|WP_Error Pickup points or error
     */
    public function get_pickup_points(
        $postal_code,
        $country_code = "NO",
        $pickup_point_type = "all"
    ) {
        $carrier = $this->carrier;
        $debug_enabled = wildrobot_is_debug();
        $logger = wc_get_logger();
        $postal_code = trim((string) $postal_code);
        $country_code = strtoupper(trim((string) $country_code)) ?: "NO";
        $pickup_point_type = $pickup_point_type ?: "all";

        // Transient key (MD5 keeps it under WordPress' 172-char limit).
        $transient_key = "wildrobot_pp_" . md5(
            "{$carrier}_{$this->profrakt_product}_{$postal_code}_{$country_code}_{$pickup_point_type}",
        );

        $cached_data = get_transient($transient_key);
        if (false !== $cached_data) {
            if ($debug_enabled) {
                $logger->info("Cache hit for pickup points", [
                    "source" => "wildrobot-pickup-points",
                    "postcode" => $postal_code,
                    "key" => $transient_key,
                ]);
            }
            return $cached_data;
        }

        // Call the backend API
        $backend_url = wildrobot_get_backend_url();
        $api_key = wildrobot_get_api_key();

        if (!wildrobot_has_api_key()) {
            Wildrobot_Backend_Status::record_error("missing_api_key");
            return new WP_Error(
                "missing_api_key",
                __("API key is not configured", "wildrobot"),
            );
        }

        // Build query parameters
        $query_params = [
            "postalCode" => $postal_code,
            "countryCode" => $country_code,
            "carrier" => $carrier,
        ];

        if ($pickup_point_type !== "all") {
            $query_params["pickupPointType"] = $pickup_point_type;
        }

        // Build headers
        $headers = [
            "x-api-key" => $api_key,
            "Content-Type" => "application/json",
        ];

        // Add Profrakt-specific params and headers
        if ($carrier === "profrakt" && !empty($this->profrakt_product)) {
            $parts = explode("__", $this->profrakt_product, 2);
            if (count($parts) === 2) {
                $query_params["profraktCarrier"] = $parts[0];
                $query_params["profraktProduct"] = $parts[1];
            }

            $headers["X-Profrakt-Key"] = wildrobot_get_profrakt_api_key();
            $headers["X-Profrakt-Sender"] = wildrobot_get_option(
                "profrakt_managership_id",
                "",
            );
            $headers["X-Profrakt-Env"] = wildrobot_get_option(
                "profrakt_env",
                "production",
            );
        }

        $request_url = add_query_arg(
            $query_params,
            trailingslashit($backend_url) . "api/v1/pickup-points",
        );

        if ($debug_enabled) {
            $logger->info(
                "Getting pickup points from backend: " . $request_url,
                ["source" => "wildrobot-pickup-points"],
            );
        }

        $response = wp_remote_get($request_url, [
            "headers" => $headers,
            "timeout" => 30,
            "sslverify" => wildrobot_should_verify_ssl(),
        ]);

        if (is_wp_error($response)) {
            return $this->handle_unreachable($response, "postcode " . $postal_code);
        }

        $status_code = (int) wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($status_code !== 200) {
            return $this->handle_backend_error(
                $status_code,
                $body,
                "postcode " . $postal_code,
            );
        }

        // A successful lookup means the backend is fine again: drop the
        // merchant notice and let hidden shipping methods come back.
        Wildrobot_Backend_Status::clear();

        // The backend returns normalized pickup points in 'data' or 'pickupPoints' key
        $result = $body["data"] ?? ($body["pickupPoints"] ?? $body);

        if ($debug_enabled) {
            $logger->info("Cache miss for pickup points", [
                "source" => "wildrobot-pickup-points",
                "postcode" => $postal_code,
                "key" => $transient_key,
            ]);
        }

        set_transient($transient_key, $result, $this->cache_duration);
        return $result;
    }

    /**
     * Get pickup point by ID (calls backend API)
     *
     * @param string $pickup_point_id Pickup point ID
     * @param string $country_code Country code (default: 'NO')
     * @return array|WP_Error Pickup point details or error
     */
    public function get_pickup_point($pickup_point_id, $country_code = "NO")
    {
        $carrier = $this->carrier;
        $debug_enabled = wildrobot_is_debug();
        $logger = wc_get_logger();

        // Create transient key for this request
        $transient_key = sanitize_key("wildrobot_pickuppoint_{$carrier}_{$pickup_point_id}_{$country_code}");

        // Check if we have cached data
        $cached_data = get_transient($transient_key);
        if (false !== $cached_data) {
            return $cached_data;
        }

        // Call the backend API
        $backend_url = wildrobot_get_backend_url();
        $api_key = wildrobot_get_api_key();

        if (!wildrobot_has_api_key()) {
            Wildrobot_Backend_Status::record_error("missing_api_key");
            return new WP_Error(
                "missing_api_key",
                __("API key is not configured", "wildrobot"),
            );
        }

        $query_params = [
            "id" => $pickup_point_id,
            "countryCode" => $country_code,
            "carrier" => $carrier,
        ];

        $request_url = add_query_arg(
            $query_params,
            trailingslashit($backend_url) . "api/v1/pickup-points",
        );

        if ($debug_enabled) {
            $logger->info(
                "Getting pickup point from backend: " . $request_url,
                ["source" => "wildrobot-pickup-points"],
            );
        }

        $response = wp_remote_get($request_url, [
            "headers" => [
                "x-api-key" => $api_key,
                "Content-Type" => "application/json",
            ],
            "timeout" => 30,
            "sslverify" => wildrobot_should_verify_ssl(),
        ]);

        if (is_wp_error($response)) {
            return $this->handle_unreachable(
                $response,
                "pickup point " . $pickup_point_id,
            );
        }

        $status_code = (int) wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($status_code === 404) {
            // A missing point is not a backend failure — don't record it.
            return new WP_Error(
                "not_found",
                __("Pickup point not found", "wildrobot"),
            );
        }

        if ($status_code !== 200) {
            return $this->handle_backend_error(
                $status_code,
                $body,
                "pickup point " . $pickup_point_id,
            );
        }

        Wildrobot_Backend_Status::clear();

        $result = isset($body["pickupPoint"]) ? $body["pickupPoint"] : $body;

        // Cache the result
        set_transient($transient_key, $result, $this->cache_duration);

        return $result;
    }

    /**
     * Can a customer at this package's destination be offered a pickup
     * point for this shipping method?
     *
     * Used to hide shipping methods that require a pickup point, and to
     * skip the "you must select a pickup point" validation, whenever the
     * lookup fails (backend blocked or unreachable, quota exhausted) or
     * finds nothing. Shares the postcode-keyed cache with the checkout
     * selector, so a postcode costs one quota unit per cache window.
     *
     * @param string $carrier_setting   The method's carrier setting (e.g. "profrakt::bring2__bring2_parcel_pickup_point").
     * @param string $pickup_point_type The method's pickup point type filter.
     * @param array  $package           WooCommerce shipping package.
     * @return array{available: bool, code: string, reason: string}
     */
    public static function availability_for_package(
        $carrier_setting,
        $pickup_point_type,
        $package
    ) {
        static $memo = [];

        $postcode = trim((string) ($package["destination"]["postcode"] ?? ""));
        if ($postcode === "") {
            // Destination unknown yet — nothing to decide, don't hide.
            return ["available" => true, "code" => "", "reason" => ""];
        }
        $country = (string) ($package["destination"]["country"] ?? "");
        if ($country === "") {
            $country = "NO";
        }
        $pickup_point_type = $pickup_point_type ?: "all";

        $memo_key = "{$carrier_setting}|{$pickup_point_type}|{$postcode}|{$country}";
        if (isset($memo[$memo_key])) {
            return $memo[$memo_key];
        }

        $carrier = (string) $carrier_setting;
        $profrakt_product = "";
        if (strpos($carrier, "profrakt::") === 0) {
            $profrakt_product = substr($carrier, strlen("profrakt::"));
            $carrier = "profrakt";
        }

        $api = new self($carrier, $profrakt_product);
        $result = $api->get_pickup_points(
            $postcode,
            $country,
            $pickup_point_type,
        );

        if (is_wp_error($result)) {
            $availability = [
                "available" => false,
                "code" => (string) $result->get_error_code(),
                "reason" => $result->get_error_message(),
            ];
        } elseif (empty($result) || !is_array($result)) {
            $availability = [
                "available" => false,
                "code" => "no_pickup_points",
                "reason" => sprintf(
                    /* translators: %s: postcode */
                    __("No pickup points found near postcode %s.", "wildrobot"),
                    $postcode,
                ),
            ];
        } else {
            $availability = ["available" => true, "code" => "", "reason" => ""];
        }

        $memo[$memo_key] = $availability;
        return $availability;
    }

    /**
     * Transport failure (timeout, DNS, refused): record it for the merchant
     * notice and return a WP_Error with a stable code.
     *
     * @param WP_Error $response Error from wp_remote_get().
     * @param string   $context  What was being looked up (for the log).
     * @return WP_Error
     */
    private function handle_unreachable($response, $context)
    {
        $detail = $response->get_error_message();
        $message = Wildrobot_Backend_Status::message_for_code(
            "backend_unreachable",
            $detail,
        );
        Wildrobot_Backend_Status::record_error("backend_unreachable", $message);
        wc_get_logger()->error("Pickup point lookup failed", [
            "source" => "wildrobot-pickup-points",
            "code" => "backend_unreachable",
            "message" => $message,
            "context" => $context,
        ]);
        return new WP_Error("backend_unreachable", $message);
    }

    /**
     * Non-200 backend response: classify it, record it for the merchant
     * notice, log one readable line and return a WP_Error whose code is
     * the classification (e.g. "trial_exhausted", "invalid_api_key").
     *
     * @param int        $status_code HTTP status.
     * @param array|null $body        Decoded JSON body.
     * @param string     $context     What was being looked up (for the log).
     * @return WP_Error
     */
    private function handle_backend_error($status_code, $body, $context)
    {
        $code = Wildrobot_Backend_Status::code_from_response(
            $status_code,
            $body,
        );
        $detail = is_array($body)
            ? (string) ($body["message"] ?? ($body["error"] ?? ""))
            : "";
        $message = Wildrobot_Backend_Status::message_for_code(
            $code,
            $detail,
            $status_code,
        );
        Wildrobot_Backend_Status::record_error($code, $message, $status_code);
        wc_get_logger()->error("Pickup point lookup failed", [
            "source" => "wildrobot-pickup-points",
            "code" => $code,
            "message" => $message,
            "http_status" => $status_code,
            "backend_error" => $detail,
            "context" => $context,
        ]);
        return new WP_Error($code, $message, ["status" => $status_code]);
    }
}
