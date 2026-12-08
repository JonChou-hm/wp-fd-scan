<?php

/**
 * REST API endpoints for Wildrobot.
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
 * Handles REST API endpoints for the plugin.
 *
 * @package    Wildrobot
 * @subpackage Wildrobot/includes
 */
class Wildrobot_REST_API
{
    /**
     * Register REST API routes.
     */
    public function register_routes()
    {
        register_rest_route("wildrobot/v1", "/test-connection", [
            "methods" => "POST",
            "callback" => [$this, "test_connection"],
            "permission_callback" => [$this, "check_admin_permission"],
        ]);

        register_rest_route("wildrobot/v1", "/register", [
            "methods" => "POST",
            "callback" => [$this, "register_webshop"],
            "permission_callback" => [$this, "check_admin_permission"],
        ]);

        // Pickup points endpoints - proxy to backend
        register_rest_route("wildrobot/v1", "/getPickuppoints", [
            "methods" => "GET",
            "callback" => [$this, "get_pickuppoints"],
            // Admin-only: the sole caller is the order-list override UI
            // (sends the wp_rest cookie nonce). Each call proxies to the
            // backend and consumes paid pickup_lookup quota, so this must
            // never be anonymous.
            "permission_callback" => [$this, "check_admin_permission"],
            "args" => [
                "postalCode" => [
                    "required" => true,
                    "type" => "string",
                    "sanitize_callback" => "sanitize_text_field",
                ],
                "countryCode" => [
                    "required" => false,
                    "type" => "string",
                    "default" => "NO",
                    "sanitize_callback" => "sanitize_text_field",
                ],
                "carrier" => [
                    "required" => true,
                    "type" => "string",
                    "sanitize_callback" => "sanitize_text_field",
                ],
                "address" => [
                    "required" => false,
                    "type" => "string",
                    "default" => "",
                    "sanitize_callback" => "sanitize_text_field",
                ],
                "city" => [
                    "required" => false,
                    "type" => "string",
                    "default" => "",
                    "sanitize_callback" => "sanitize_text_field",
                ],
                "pickupPointType" => [
                    "required" => false,
                    "type" => "string",
                    "default" => "all",
                    "sanitize_callback" => "sanitize_text_field",
                ],
                "profraktCarrier" => [
                    "required" => false,
                    "type" => "string",
                    "default" => "",
                    "sanitize_callback" => "sanitize_text_field",
                ],
                "profraktProduct" => [
                    "required" => false,
                    "type" => "string",
                    "default" => "",
                    "sanitize_callback" => "sanitize_text_field",
                ],
                "limit" => [
                    "required" => false,
                    "type" => "integer",
                    "default" => 10,
                    "sanitize_callback" => "absint",
                ],
            ],
        ]);

        register_rest_route("wildrobot/v1", "/getPickuppoint", [
            "methods" => "GET",
            "callback" => [$this, "get_pickuppoint"],
            // Admin-only — see /getPickuppoints note. Consumes paid quota.
            "permission_callback" => [$this, "check_admin_permission"],
            "args" => [
                "id" => [
                    "required" => true,
                    "type" => "string",
                    "sanitize_callback" => "sanitize_text_field",
                ],
                "countryCode" => [
                    "required" => false,
                    "type" => "string",
                    "default" => "NO",
                    "sanitize_callback" => "sanitize_text_field",
                ],
                "carrier" => [
                    "required" => true,
                    "type" => "string",
                    "sanitize_callback" => "sanitize_text_field",
                ],
            ],
        ]);

        // Profrakt endpoints
        register_rest_route("wildrobot/v1", "/profrakt/validate-key", [
            "methods" => "POST",
            "callback" => [$this, "profrakt_validate_key"],
            "permission_callback" => [$this, "check_admin_permission"],
            "args" => [
                "apiKey" => [
                    "required" => true,
                    "type" => "string",
                    "sanitize_callback" => "sanitize_text_field",
                ],
                "env" => [
                    "required" => false,
                    "type" => "string",
                    "default" => "production",
                    "sanitize_callback" => "sanitize_text_field",
                ],
            ],
        ]);

        register_rest_route("wildrobot/v1", "/profrakt/save-settings", [
            "methods" => "POST",
            "callback" => [$this, "profrakt_save_settings"],
            "permission_callback" => [$this, "check_admin_permission"],
            "args" => [
                "apiKey" => [
                    "required" => true,
                    "type" => "string",
                    "sanitize_callback" => "sanitize_text_field",
                ],
                "env" => [
                    "required" => false,
                    "type" => "string",
                    "default" => "production",
                    "sanitize_callback" => "sanitize_text_field",
                ],
                "managershipId" => [
                    "required" => true,
                    "type" => "string",
                    "sanitize_callback" => "sanitize_text_field",
                ],
                "managerships" => [
                    "required" => false,
                    "type" => "array",
                    "default" => [],
                ],
            ],
        ]);

        // Cost price settings
        register_rest_route("wildrobot/v1", "/settings/cost-price", [
            "methods" => "GET",
            "callback" => [$this, "get_cost_price_settings"],
            "permission_callback" => [$this, "check_admin_permission"],
        ]);

        register_rest_route("wildrobot/v1", "/settings/cost-price", [
            "methods" => "POST",
            "callback" => [$this, "save_cost_price_settings"],
            "permission_callback" => [$this, "check_admin_permission"],
            "args" => [
                "source" => [
                    "required" => true,
                    "type" => "string",
                    "sanitize_callback" => "sanitize_text_field",
                ],
                "customMetaKey" => [
                    "required" => false,
                    "type" => "string",
                    "default" => "",
                    "sanitize_callback" => "sanitize_text_field",
                ],
            ],
        ]);

        register_rest_route("wildrobot/v1", "/profrakt/settings", [
            "methods" => "GET",
            "callback" => [$this, "profrakt_get_settings"],
            "permission_callback" => [$this, "check_admin_permission"],
        ]);

        // Consignment endpoints
        register_rest_route("wildrobot/v1", "/orders/(?P<order_id>\d+)/consignment-draft", [
            "methods" => "GET",
            "callback" => [$this, "get_consignment_draft"],
            "permission_callback" => [$this, "check_admin_permission"],
            "args" => [
                "order_id" => [
                    "required" => true,
                    "type" => "integer",
                    "sanitize_callback" => "absint",
                ],
            ],
        ]);

        register_rest_route("wildrobot/v1", "/orders/(?P<order_id>\d+)/consignment", [
            "methods" => "POST",
            "callback" => [$this, "create_consignment"],
            "permission_callback" => [$this, "check_admin_permission"],
            "args" => [
                "order_id" => [
                    "required" => true,
                    "type" => "integer",
                    "sanitize_callback" => "absint",
                ],
            ],
        ]);

        register_rest_route("wildrobot/v1", "/orders/(?P<order_id>\d+)/consignment", [
            "methods" => "GET",
            "callback" => [$this, "get_consignment"],
            "permission_callback" => [$this, "check_admin_permission"],
            "args" => [
                "order_id" => [
                    "required" => true,
                    "type" => "integer",
                    "sanitize_callback" => "absint",
                ],
            ],
        ]);

        // Return address settings
        register_rest_route("wildrobot/v1", "/settings/return-address", [
            "methods" => "GET",
            "callback" => [$this, "get_return_address_settings"],
            "permission_callback" => [$this, "check_admin_permission"],
        ]);

        register_rest_route("wildrobot/v1", "/settings/return-address", [
            "methods" => "POST",
            "callback" => [$this, "save_return_address_settings"],
            "permission_callback" => [$this, "check_admin_permission"],
            "args" => [
                "company" => [
                    "required" => false,
                    "type" => "string",
                    "default" => "",
                    "sanitize_callback" => "sanitize_text_field",
                ],
                "contact" => [
                    "required" => false,
                    "type" => "string",
                    "default" => "",
                    "sanitize_callback" => "sanitize_text_field",
                ],
                "address1" => [
                    "required" => false,
                    "type" => "string",
                    "default" => "",
                    "sanitize_callback" => "sanitize_text_field",
                ],
                "address2" => [
                    "required" => false,
                    "type" => "string",
                    "default" => "",
                    "sanitize_callback" => "sanitize_text_field",
                ],
                "postcode" => [
                    "required" => false,
                    "type" => "string",
                    "default" => "",
                    "sanitize_callback" => "sanitize_text_field",
                ],
                "city" => [
                    "required" => false,
                    "type" => "string",
                    "default" => "",
                    "sanitize_callback" => "sanitize_text_field",
                ],
                "country" => [
                    "required" => false,
                    "type" => "string",
                    "default" => "NO",
                    "sanitize_callback" => "sanitize_text_field",
                ],
                "phone" => [
                    "required" => false,
                    "type" => "string",
                    "default" => "",
                    "sanitize_callback" => "sanitize_text_field",
                ],
                "email" => [
                    "required" => false,
                    "type" => "string",
                    "default" => "",
                    // Not sanitize_email: that silently turns an invalid address
                    // into an empty string. The handler validates it instead.
                    "sanitize_callback" => "sanitize_text_field",
                ],
            ],
        ]);

        // Shipping settings
        register_rest_route("wildrobot/v1", "/settings/shipping", [
            "methods" => "GET",
            "callback" => [$this, "get_shipping_settings"],
            "permission_callback" => [$this, "check_admin_permission"],
        ]);

        register_rest_route("wildrobot/v1", "/settings/shipping", [
            "methods" => "POST",
            "callback" => [$this, "save_shipping_settings"],
            "permission_callback" => [$this, "check_admin_permission"],
            "args" => [
                "defaultPackageWeight" => [
                    "required" => false,
                    "type" => "string",
                    "default" => "",
                    "sanitize_callback" => "sanitize_text_field",
                ],
            ],
        ]);

        // API key management
        register_rest_route("wildrobot/v1", "/settings/api-key", [
            "methods" => "GET",
            "callback" => [$this, "get_api_key_status"],
            "permission_callback" => [$this, "check_admin_permission"],
        ]);

        register_rest_route("wildrobot/v1", "/settings/api-key", [
            "methods" => "POST",
            "callback" => [$this, "set_api_key"],
            "permission_callback" => [$this, "check_admin_permission"],
            "args" => [
                "apiKey" => [
                    "required" => true,
                    "type" => "string",
                    "sanitize_callback" => "sanitize_text_field",
                ],
            ],
        ]);

        register_rest_route("wildrobot/v1", "/settings/api-key", [
            "methods" => "DELETE",
            "callback" => [$this, "clear_api_key"],
            "permission_callback" => [$this, "check_admin_permission"],
        ]);

        // Cost estimation endpoint
        register_rest_route("wildrobot/v1", "/estimate-costs", [
            "methods" => "POST",
            "callback" => [$this, "estimate_costs"],
            "permission_callback" => [$this, "check_admin_permission"],
        ]);

        // Shipping methods endpoints
        register_rest_route("wildrobot/v1", "/shipping-methods", [
            "methods" => "GET",
            "callback" => [$this, "get_shipping_methods"],
            "permission_callback" => [$this, "check_admin_permission"],
        ]);

        register_rest_route("wildrobot/v1", "/shipping-methods/(?P<instance_id>\d+)/config", [
            "methods" => "POST",
            "callback" => [$this, "save_shipping_method_config"],
            "permission_callback" => [$this, "check_admin_permission"],
            "args" => [
                "instance_id" => [
                    "required" => true,
                    "type" => "integer",
                    "sanitize_callback" => "absint",
                ],
                "agreement_id" => [
                    "required" => false,
                    "type" => ["integer", "null"],
                    "default" => null,
                ],
                "product_identifier" => [
                    "required" => false,
                    "type" => ["string", "null"],
                    "default" => null,
                    "sanitize_callback" => "sanitize_text_field",
                ],
                "services" => [
                    "required" => false,
                    "type" => "array",
                    "default" => [],
                ],
            ],
        ]);

        register_rest_route("wildrobot/v1", "/shipping-zones", [
            "methods" => "GET",
            "callback" => [$this, "get_shipping_zones"],
            "permission_callback" => [$this, "check_admin_permission"],
        ]);

        register_rest_route(
            "wildrobot/v1",
            "/shipping-methods/create-from-template",
            [
                "methods" => "POST",
                "callback" => [$this, "create_from_template"],
                "permission_callback" => [$this, "check_admin_permission"],
                "args" => [
                    "template_id" => [
                        "required" => true,
                        "type" => "string",
                        "sanitize_callback" => "sanitize_text_field",
                    ],
                    "zone_id" => [
                        "required" => true,
                        "type" => "integer",
                        "sanitize_callback" => "absint",
                    ],
                ],
            ],
        );

        // Automation rules settings
        register_rest_route("wildrobot/v1", "/settings/automation-rules", [
            "methods" => "GET",
            "callback" => [$this, "get_automation_rules"],
            "permission_callback" => [$this, "check_admin_permission"],
        ]);

        register_rest_route("wildrobot/v1", "/settings/automation-rules", [
            "methods" => "POST",
            "callback" => [$this, "save_automation_rules"],
            "permission_callback" => [$this, "check_admin_permission"],
        ]);
    }

    /**
     * Check if user has admin permission.
     *
     * @return bool
     */
    public function check_admin_permission()
    {
        return current_user_can("manage_woocommerce");
    }

    /**
     * Test connection to the backend.
     *
     * @param WP_REST_Request $request The request object.
     * @return WP_REST_Response
     */
    public function test_connection($request)
    {
        $backend_url = wildrobot_get_backend_url();
        $api_key = wildrobot_get_api_key();

        if (!wildrobot_has_api_key()) {
            return new WP_REST_Response(
                [
                    "success" => false,
                    "message" => __(
                        "Your shop is not connected to WildRobot yet. Register on the Get Started tab first.",
                        "wildrobot",
                    ),
                ],
                400,
            );
        }

        // Test connection to backend
        $response = wp_remote_get(
            trailingslashit($backend_url) . "api/verify",
            [
                "headers" => [
                    "x-api-key" => $api_key,
                    "Content-Type" => "application/json",
                ],
                "timeout" => 15,
            ],
        );

        if (is_wp_error($response)) {
            return new WP_REST_Response(
                [
                    "success" => false,
                    "message" => sprintf(
                        /* translators: %s: error message from the HTTP request */
                        __("WildRobot could not be reached: %s", "wildrobot"),
                        $response->get_error_message(),
                    ),
                ],
                500,
            );
        }

        $status_code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if (
            $status_code === 200 &&
            isset($body["valid"]) &&
            $body["valid"] === true
        ) {
            return new WP_REST_Response(
                [
                    "success" => true,
                    "message" => __(
                        "Your shop is connected to WildRobot.",
                        "wildrobot",
                    ),
                ],
                200,
            );
        }

        $error_message = isset($body["error"])
            ? $body["error"]
            : __("Unknown error", "wildrobot");
        return new WP_REST_Response(
            [
                "success" => false,
                "message" => sprintf(
                    /* translators: %s: reason given by WildRobot */
                    __(
                        "WildRobot did not accept this shop's key (%s). Paste the key from your WildRobot email on the Advanced tab.",
                        "wildrobot",
                    ),
                    $error_message,
                ),
            ],
            401,
        );
    }

    /**
     * Register webshop with the backend and get API key.
     *
     * @param WP_REST_Request $request The request object.
     * @return WP_REST_Response
     */
    public function register_webshop($request)
    {
        // Registration mints a new key and would silently replace the one
        // this shop already works with. Changing a key is the Advanced
        // tab's job, where the merchant confirms it.
        if (wildrobot_has_api_key()) {
            wc_get_logger()->warning(
                "Refused registration: an API key is already configured",
                [
                    "source" => "wildrobot-api",
                    "key_hint" => wildrobot_mask_secret(
                        wildrobot_get_api_key(),
                    ),
                ],
            );
            return new WP_REST_Response(
                [
                    "success" => false,
                    "message" => __(
                        "This shop is already connected to WildRobot. To use a different account, clear the current key on the Advanced tab first.",
                        "wildrobot",
                    ),
                ],
                409,
            );
        }

        $email = sanitize_email($request->get_param("email"));

        if (empty($email) || !is_email($email)) {
            return new WP_REST_Response(
                [
                    "success" => false,
                    "message" => __(
                        "Please provide a valid email address",
                        "wildrobot",
                    ),
                ],
                400,
            );
        }

        $backend_url = wildrobot_get_backend_url();

        // Get site information to send to backend
        $site_url = get_site_url();
        $site_name = get_bloginfo("name");

        $request_url = trailingslashit($backend_url) . "api/register";
        $request_body = [
            "email" => $email,
            "siteUrl" => $site_url,
            "siteName" => $site_name,
        ];

        if (wildrobot_is_debug()) {
            wc_get_logger()->debug("Registering webshop", ["source" => "wildrobot-api", "url" => $request_url]);
            wc_get_logger()->debug("Registration request body", ["source" => "wildrobot-api", "body" => $request_body]);
        }

        // Register with the backend
        $response = wp_remote_post($request_url, [
            "headers" => [
                "Content-Type" => "application/json",
            ],
            "body" => wp_json_encode($request_body),
            "timeout" => 30,
            "sslverify" => wildrobot_should_verify_ssl(),
        ]);

        if (is_wp_error($response)) {
            $error_message = $response->get_error_message();
            if (wildrobot_is_debug()) {
                wc_get_logger()->error("Registration WP_Error", ["source" => "wildrobot-api", "error" => $error_message]);
            }
            return new WP_REST_Response(
                [
                    "success" => false,
                    "message" => sprintf(
                        __("Registration failed: %s", "wildrobot"),
                        $error_message,
                    ),
                ],
                500,
            );
        }

        $status_code = wp_remote_retrieve_response_code($response);
        $raw_body = wp_remote_retrieve_body($response);
        $body = json_decode($raw_body, true);

        if (wildrobot_is_debug()) {
            wc_get_logger()->debug("Backend registration response", ["source" => "wildrobot-api", "status_code" => $status_code]);
            wc_get_logger()->debug("Backend registration response body", ["source" => "wildrobot-api", "body" => $raw_body]);
        }

        if ($status_code === 200 || $status_code === 201) {
            // Key emailed to existing user — don't save anything
            if (!empty($body["emailSent"])) {
                return new WP_REST_Response(
                    [
                        "success" => true,
                        "emailSent" => true,
                        "message" => __(
                            "A new API key has been sent to your email address. Check your inbox and paste it below.",
                            "wildrobot",
                        ),
                    ],
                    200,
                );
            }

            // Key returned directly (new user or dev fallback)
            if (isset($body["apiKey"])) {
                $api_key = sanitize_text_field($body["apiKey"]);

                // Save the API key to options
                wildrobot_update_option("api_key", $api_key);

                // Backup the API key
                $this->backup_api_key($api_key, $email);

                return new WP_REST_Response(
                    [
                        "success" => true,
                        "emailSent" => false,
                        "message" => __(
                            "Registration successful! Your API key has been saved.",
                            "wildrobot",
                        ),
                    ],
                    200,
                );
            }

            return new WP_REST_Response(
                [
                    "success" => false,
                    "message" => __(
                        "Registration succeeded but no API key was returned",
                        "wildrobot",
                    ),
                ],
                500,
            );
        }

        $error_message = isset($body["message"])
            ? $body["message"]
            : __("Unknown error", "wildrobot");
        return new WP_REST_Response(
            [
                "success" => false,
                "message" => sprintf(
                    __("Registration failed: %s", "wildrobot"),
                    $error_message,
                ),
            ],
            $status_code ?: 500,
        );
    }

    /**
     * Get pickup points from backend.
     *
     * @param WP_REST_Request $request The request object.
     * @return WP_REST_Response
     */
    public function get_pickuppoints($request)
    {
        $backend_url = wildrobot_get_backend_url();
        $api_key = wildrobot_get_api_key();

        if (!wildrobot_has_api_key()) {
            return new WP_REST_Response(
                [
                    "success" => false,
                    "message" => __("API key is not configured", "wildrobot"),
                ],
                400,
            );
        }

        $postal_code = $request->get_param("postalCode");
        $country_code = $request->get_param("countryCode");
        $carrier = $request->get_param("carrier");
        $address = $request->get_param("address");
        $city = $request->get_param("city");
        $pickup_point_type = $request->get_param("pickupPointType");
        $profrakt_carrier = $request->get_param("profraktCarrier");
        $profrakt_product = $request->get_param("profraktProduct");
        $limit = absint($request->get_param("limit"));

        // Build query parameters for backend
        $query_params = [
            "postalCode" => $postal_code,
            "countryCode" => $country_code,
            "carrier" => $carrier,
        ];

        if (!empty($address)) {
            $query_params["address"] = $address;
        }
        if (!empty($city)) {
            $query_params["city"] = $city;
        }
        if (!empty($pickup_point_type) && $pickup_point_type !== "all") {
            $query_params["pickupPointType"] = $pickup_point_type;
        }
        if ($limit > 0) {
            $query_params["limit"] = $limit;
        }

        $headers = [
            "x-api-key" => $api_key,
            "Content-Type" => "application/json",
        ];

        if ($carrier === "profrakt") {
            if (!wildrobot_has_profrakt_api_key()) {
                return new WP_REST_Response(
                    [
                        "success" => false,
                        "message" => __("Profrakt API key is not configured", "wildrobot"),
                    ],
                    400,
                );
            }

            $managership_id = wildrobot_get_option("profrakt_managership_id", "");
            if (empty($managership_id)) {
                return new WP_REST_Response(
                    [
                        "success" => false,
                        "message" => __("Profrakt managership is not configured", "wildrobot"),
                    ],
                    400,
                );
            }

            if (empty($profrakt_carrier) || empty($profrakt_product)) {
                return new WP_REST_Response(
                    [
                        "success" => false,
                        "message" => __("Profrakt carrier and product are required for partner lookup", "wildrobot"),
                    ],
                    400,
                );
            }

            $query_params["profraktCarrier"] = $profrakt_carrier;
            $query_params["profraktProduct"] = $profrakt_product;
            $headers["X-Profrakt-Key"] = wildrobot_get_profrakt_api_key();
            $headers["X-Profrakt-Sender"] = $managership_id;
            $headers["X-Profrakt-Env"] = wildrobot_get_option("profrakt_env", "production");
        }

        $request_url = add_query_arg(
            $query_params,
            trailingslashit($backend_url) . "api/v1/pickup-points",
        );

        if (wildrobot_is_debug()) {
            wc_get_logger()->debug("Getting pickup points", ["source" => "wildrobot-pickup-points", "url" => $request_url]);
        }

        $response = wp_remote_get($request_url, [
            "headers" => $headers,
            "timeout" => 30,
            "sslverify" => wildrobot_should_verify_ssl(),
        ]);

        if (is_wp_error($response)) {
            $error_message = $response->get_error_message();
            if (wildrobot_is_debug()) {
                wc_get_logger()->error("Pickup points request failed", ["source" => "wildrobot-pickup-points", "error" => $error_message]);
            }
            return new WP_REST_Response(
                [
                    "success" => false,
                    "message" => sprintf(
                        __("Failed to fetch pickup points: %s", "wildrobot"),
                        $error_message,
                    ),
                ],
                500,
            );
        }

        $status_code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($status_code !== 200 || (isset($body["success"]) && !$body["success"])) {
            $error_message = isset($body["error"])
                ? $body["error"]
                : (isset($body["message"]) ? $body["message"] : __("Unknown error", "wildrobot"));
            return new WP_REST_Response(
                [
                    "success" => false,
                    "error" => $error_message,
                ],
                $status_code ?: 500,
            );
        }

        // Return the response with pickup points in the expected format
        return new WP_REST_Response([
            "success" => true,
            "pickupPoints" => $body["data"] ?? [],
        ], 200);
    }

    /**
     * Get a single pickup point by ID from backend.
     *
     * @param WP_REST_Request $request The request object.
     * @return WP_REST_Response
     */
    public function get_pickuppoint($request)
    {
        $backend_url = wildrobot_get_backend_url();
        $api_key = wildrobot_get_api_key();

        if (!wildrobot_has_api_key()) {
            return new WP_REST_Response(
                [
                    "success" => false,
                    "message" => __("API key is not configured", "wildrobot"),
                ],
                400,
            );
        }

        $pickup_point_id = $request->get_param("id");
        $country_code = $request->get_param("countryCode");
        $carrier = $request->get_param("carrier");

        $query_params = [
            "id" => $pickup_point_id,
            "countryCode" => $country_code,
            "carrier" => $carrier,
        ];

        $request_url = add_query_arg(
            $query_params,
            trailingslashit($backend_url) . "api/v1/pickup-points",
        );

        if (wildrobot_is_debug()) {
            wc_get_logger()->debug("Getting single pickup point", ["source" => "wildrobot-pickup-points", "url" => $request_url]);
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
            $error_message = $response->get_error_message();
            if (wildrobot_is_debug()) {
                wc_get_logger()->error("Single pickup point request failed", ["source" => "wildrobot-pickup-points", "error" => $error_message]);
            }
            return new WP_REST_Response(
                [
                    "success" => false,
                    "message" => sprintf(
                        __("Failed to fetch pickup point: %s", "wildrobot"),
                        $error_message,
                    ),
                ],
                500,
            );
        }

        $status_code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($status_code !== 200 || (isset($body["success"]) && !$body["success"])) {
            $error_message = isset($body["error"])
                ? $body["error"]
                : (isset($body["message"]) ? $body["message"] : __("Unknown error", "wildrobot"));
            return new WP_REST_Response(
                [
                    "success" => false,
                    "error" => $error_message,
                ],
                $status_code ?: 500,
            );
        }

        // Return the first pickup point from the data array
        $pickup_point = isset($body["data"][0]) ? $body["data"][0] : null;
        return new WP_REST_Response([
            "success" => true,
            "pickupPoint" => $pickup_point,
        ], 200);
    }

    /**
     * Backup API key to WordPress database.
     *
     * @param string $api_key The API key to backup.
     * @param string $email The email associated with the key.
     */
    private function backup_api_key($api_key, $email)
    {
        $backup_keys = get_option("wildrobot_api_key_backups", []);

        $backup_keys[] = [
            "api_key_hint" => substr($api_key, -4),
            "api_key_hash" => wp_hash($api_key),
            "email" => $email,
            "created_at" => current_time("mysql"),
            "site_url" => get_site_url(),
        ];

        // Keep only the last 10 backups
        if (count($backup_keys) > 10) {
            $backup_keys = array_slice($backup_keys, -10);
        }

        update_option("wildrobot_api_key_backups", $backup_keys);
    }

    /**
     * Get API key status (whether set, masked hint).
     *
     * @param WP_REST_Request $request The request object.
     * @return WP_REST_Response
     */
    public function get_api_key_status($request)
    {
        return new WP_REST_Response(
            [
                "success" => true,
                "hasApiKey" => wildrobot_has_api_key(),
                "apiKeyHint" => wildrobot_mask_secret(wildrobot_get_api_key()),
            ],
            200,
        );
    }

    /**
     * Set the WildRobot API key.
     *
     * @param WP_REST_Request $request The request object.
     * @return WP_REST_Response
     */
    public function set_api_key($request)
    {
        $api_key = trim((string) $request->get_param("apiKey"));

        if ($api_key === "") {
            return new WP_REST_Response(
                [
                    "success" => false,
                    "message" => __("Paste a key first", "wildrobot"),
                ],
                400,
            );
        }

        // Never replace a working key with a string the backend does not
        // recognise: check it first, and change nothing when the check fails.
        $check = $this->verify_api_key_with_backend($api_key);
        $logger = wc_get_logger();

        if (!$check["valid"]) {
            $logger->warning("Rejected API key change", [
                "source" => "wildrobot-api",
                "key_hint" => wildrobot_mask_secret($api_key),
                "status_code" => $check["status_code"],
                "reason" => $check["reason"],
            ]);

            return new WP_REST_Response(
                [
                    "success" => false,
                    "message" => $check["message"],
                    "hasApiKey" => wildrobot_has_api_key(),
                    "apiKeyHint" => wildrobot_mask_secret(wildrobot_get_api_key()),
                ],
                $check["status_code"] === 401 ? 400 : 502,
            );
        }

        $replaced = wildrobot_has_api_key() && wildrobot_get_api_key() !== $api_key;
        wildrobot_update_option("api_key", $api_key);

        // A key the backend just accepted makes a recorded key/connection
        // failure stale; quota and billing failures are not about the key.
        $recorded = Wildrobot_Backend_Status::get_error();
        if (
            $recorded !== null &&
            in_array(
                $recorded["code"],
                ["invalid_api_key", "missing_api_key", "backend_unreachable"],
                true,
            )
        ) {
            Wildrobot_Backend_Status::clear();
        }

        $logger->info($replaced ? "API key replaced" : "API key saved", [
            "source" => "wildrobot-api",
            "key_hint" => wildrobot_mask_secret($api_key),
        ]);

        return new WP_REST_Response(
            [
                "success" => true,
                "message" => $replaced
                    ? __("New key checked and saved. Your shop is connected.", "wildrobot")
                    : __("Key checked and saved. Your shop is connected.", "wildrobot"),
                "hasApiKey" => true,
                "apiKeyHint" => wildrobot_mask_secret($api_key),
            ],
            200,
        );
    }

    /**
     * Ask the backend whether an API key is valid before it is stored.
     *
     * @param string $api_key The key to check.
     * @return array {
     *     @type bool   $valid       True when the backend accepted the key.
     *     @type int    $status_code Backend HTTP status, 0 when unreachable.
     *     @type string $reason      Short machine-readable reason for logs.
     *     @type string $message     Merchant-facing explanation when not valid.
     * }
     */
    private function verify_api_key_with_backend(string $api_key): array
    {
        $response = wp_remote_get(
            trailingslashit(wildrobot_get_backend_url()) . "api/verify",
            [
                "headers" => [
                    "x-api-key" => $api_key,
                    "Content-Type" => "application/json",
                ],
                "timeout" => 15,
            ],
        );

        if (is_wp_error($response)) {
            return [
                "valid" => false,
                "status_code" => 0,
                "reason" => $response->get_error_message(),
                "message" => __(
                    "Could not reach WildRobot to check this key, so nothing was changed. Try again in a moment.",
                    "wildrobot",
                ),
            ];
        }

        $status_code = (int) wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($status_code === 200 && !empty($body["valid"])) {
            return [
                "valid" => true,
                "status_code" => 200,
                "reason" => "",
                "message" => "",
            ];
        }

        if ($status_code === 401) {
            return [
                "valid" => false,
                "status_code" => 401,
                "reason" => "invalid_api_key",
                "message" => __(
                    "WildRobot does not recognise this key, so it was not saved. Check that the whole key was pasted and try again.",
                    "wildrobot",
                ),
            ];
        }

        return [
            "valid" => false,
            "status_code" => $status_code,
            "reason" => is_array($body) && isset($body["error"])
                ? (string) $body["error"]
                : "unexpected_response",
            "message" => sprintf(
                /* translators: %d: HTTP status code returned by the backend */
                __(
                    "WildRobot answered with an error (HTTP %d) while checking this key, so nothing was changed. Try again in a moment.",
                    "wildrobot",
                ),
                $status_code,
            ),
        ];
    }

    /**
     * Clear the WildRobot API key.
     *
     * @param WP_REST_Request $request The request object.
     * @return WP_REST_Response
     */
    public function clear_api_key($request)
    {
        wc_get_logger()->info("API key cleared", [
            "source" => "wildrobot-api",
            "key_hint" => wildrobot_mask_secret(wildrobot_get_api_key()),
        ]);

        wildrobot_update_option("api_key", "");

        return new WP_REST_Response(
            [
                "success" => true,
                "message" => __("Key cleared. Your shop is no longer connected to WildRobot.", "wildrobot"),
                "hasApiKey" => false,
                "apiKeyHint" => "",
            ],
            200,
        );
    }

    /**
     * Get cost price settings.
     *
     * @param WP_REST_Request $request The request object.
     * @return WP_REST_Response
     */
    public function get_cost_price_settings($request)
    {
        return new WP_REST_Response(
            [
                "success" => true,
                "settings" => [
                    "source" => wildrobot_get_option("cost_price_source", ""),
                    "customMetaKey" => wildrobot_get_option("cost_price_custom_meta_key", ""),
                    "activeSources" => Wildrobot_Product_Cost_Price::detect_active_sources(),
                ],
            ],
            200,
        );
    }

    /**
     * Save cost price settings.
     *
     * @param WP_REST_Request $request The request object.
     * @return WP_REST_Response
     */
    public function save_cost_price_settings($request)
    {
        $source = $request->get_param("source");

        $valid_sources = ["", "auto", "wc_cog", "alg_wc_cog", "booster", "atum", "wc_core", "custom"];
        if (!in_array($source, $valid_sources, true)) {
            return new WP_REST_Response(
                [
                    "success" => false,
                    "message" => __("Choose one of the listed cost price sources", "wildrobot"),
                ],
                400,
            );
        }

        wildrobot_update_option("cost_price_source", $source);

        $custom_meta_key = $request->get_param("customMetaKey") ?: "";
        wildrobot_update_option("cost_price_custom_meta_key", $custom_meta_key);

        return new WP_REST_Response(
            [
                "success" => true,
                "message" => __("Cost price source saved", "wildrobot"),
            ],
            200,
        );
    }

    /**
     * Validate Profrakt API key and fetch managerships.
     *
     * @param WP_REST_Request $request The request object.
     * @return WP_REST_Response
     */
    public function profrakt_validate_key($request)
    {
        $logger = wc_get_logger();
        $logger->info("Profrakt validate-key request received", [
            "source" => "wildrobot-api",
            "env" => $request->get_param("env"),
            "has_api_key" => !empty($request->get_param("apiKey")),
        ]);

        $profrakt_api_key = $request->get_param("apiKey");
        $env = $request->get_param("env") ?: "production";

        $backend_url = wildrobot_get_backend_url();
        $api_key = wildrobot_get_api_key();

        if (!wildrobot_has_api_key()) {
            return new WP_REST_Response(
                [
                    "success" => false,
                    "message" => __(
                        "Your shop is not connected to WildRobot yet. Register on the Get Started tab first.",
                        "wildrobot",
                    ),
                ],
                400,
            );
        }

        // Call backend proxy with env query param
        $request_url = add_query_arg(
            ["env" => $env],
            trailingslashit($backend_url) . "api/v1/profrakt/profile",
        );

        if (wildrobot_is_debug()) {
            wc_get_logger()->debug("Validating Profrakt key", ["source" => "wildrobot-api", "url" => $request_url]);
        }

        $response = wp_remote_get($request_url, [
            "headers" => [
                "x-api-key" => $api_key,
                "X-Profrakt-Key" => $profrakt_api_key,
                "Content-Type" => "application/json",
            ],
            "timeout" => 30,
            "sslverify" => wildrobot_should_verify_ssl(),
        ]);

        if (is_wp_error($response)) {
            $error_message = $response->get_error_message();
            if (wildrobot_is_debug()) {
                wc_get_logger()->error("Profrakt validation failed", ["source" => "wildrobot-api", "error" => $error_message]);
            }
            return new WP_REST_Response(
                [
                    "success" => false,
                    "message" => sprintf(
                        /* translators: %s: error message from the HTTP request */
                        __("Could not check the Profrakt API key: %s", "wildrobot"),
                        $error_message,
                    ),
                ],
                500,
            );
        }

        $status_code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        $logger->info("Profrakt validation backend response", [
            "source" => "wildrobot-api",
            "status_code" => $status_code,
            "response_body" => $body,
        ]);

        // Profrakt issues keys per environment, so a key it rejects on the selected
        // environment is usually a valid key for the other one. Name the environment
        // and point at the other one instead of calling the key invalid.
        if ($status_code === 401 || $status_code === 403) {
            $logger->warning("Profrakt rejected the key on validate", [
                "source" => "wildrobot-api",
                "env" => $env,
                "status_code" => $status_code,
            ]);
            return new WP_REST_Response(
                [
                    "success" => false,
                    "code" => "carrier_auth_failed",
                    "env" => $env === "test" ? "test" : "production",
                    "message" =>
                        $env === "test"
                            ? __(
                                "Profrakt rejected this API key on the test environment. Keys only work on the environment they were issued for: if this is a production key, choose Production and validate again.",
                                "wildrobot",
                            )
                            : __(
                                "Profrakt rejected this API key on the production environment. Keys only work on the environment they were issued for: if this is a test key, choose Test and validate again.",
                                "wildrobot",
                            ),
                ],
                401,
            );
        }

        if ($status_code !== 200) {
            $error_message = isset($body["error"])
                ? $body["error"]
                : (isset($body["message"]) ? $body["message"] : __("Unknown error", "wildrobot"));
            return new WP_REST_Response(
                [
                    "success" => false,
                    "message" => $error_message,
                ],
                $status_code ?: 500,
            );
        }

        // Only the sender display fields leave the server: the profile also carries
        // the Profrakt key (`keyId`) and the account owner's contact details.
        $managerships = Wildrobot_Profrakt_Senders::sanitize(
            isset($body["managerships"]) ? $body["managerships"] : [],
        );

        return new WP_REST_Response(
            [
                "success" => true,
                "message" => __("Profrakt accepted your key. Choose a sender and save.", "wildrobot"),
                "managerships" => $managerships,
            ],
            200,
        );
    }

    /**
     * Save Profrakt settings and fetch agreements.
     *
     * @param WP_REST_Request $request The request object.
     * @return WP_REST_Response
     */
    public function profrakt_save_settings($request)
    {
        $profrakt_api_key = $request->get_param("apiKey");
        $env = $request->get_param("env") ?: "production";
        $managership_id = $request->get_param("managershipId");

        // Handle __EXISTING__ marker - use saved key
        if ($profrakt_api_key === "__EXISTING__") {
            $profrakt_api_key = wildrobot_get_profrakt_api_key();
            if (empty($profrakt_api_key)) {
                return new WP_REST_Response(
                    [
                        "success" => false,
                        "message" => __(
                            "No Profrakt API key is saved yet. Enter and validate your key first.",
                            "wildrobot",
                        ),
                    ],
                    400,
                );
            }
        }

        $backend_url = wildrobot_get_backend_url();
        $api_key = wildrobot_get_api_key();

        if (!wildrobot_has_api_key()) {
            return new WP_REST_Response(
                [
                    "success" => false,
                    "message" => __(
                        "Your shop is not connected to WildRobot yet. Register on the Get Started tab first.",
                        "wildrobot",
                    ),
                ],
                400,
            );
        }

        // The sender list comes from the client (the result of validate-key). Saving an
        // empty list, or a sender that is not in it, would wipe the stored senders and
        // leave the tab looking disconnected, so refuse it before anything is stored.
        $managerships = Wildrobot_Profrakt_Senders::sanitize($request->get_param("managerships"));
        $sender_known = false;
        foreach ($managerships as $managership) {
            if (isset($managership["id"]) && (string) $managership["id"] === (string) $managership_id) {
                $sender_known = true;
                break;
            }
        }
        if (!$sender_known) {
            wc_get_logger()->warning("Profrakt save-settings rejected: sender not in the submitted sender list", [
                "source" => "wildrobot-api",
                "managership_id" => $managership_id,
                "managership_count" => count($managerships),
            ]);
            return new WP_REST_Response(
                [
                    "success" => false,
                    "message" => __(
                        "The selected sender is missing from the sender list. Validate your Profrakt API key again and choose a sender before saving.",
                        "wildrobot",
                    ),
                ],
                400,
            );
        }

        // Fetch agreements from Profrakt
        $request_url = add_query_arg(
            ["env" => $env],
            trailingslashit($backend_url) . "api/v1/profrakt/agreements",
        );

        if (wildrobot_is_debug()) {
            wc_get_logger()->debug("Fetching Profrakt agreements", ["source" => "wildrobot-api", "url" => $request_url]);
        }

        $response = wp_remote_get($request_url, [
            "headers" => [
                "x-api-key" => $api_key,
                "X-Profrakt-Key" => $profrakt_api_key,
                "X-Profrakt-Sender" => $managership_id,
                "Content-Type" => "application/json",
            ],
            "timeout" => 30,
            "sslverify" => wildrobot_should_verify_ssl(),
        ]);

        if (is_wp_error($response)) {
            $error_message = $response->get_error_message();
            if (wildrobot_is_debug()) {
                wc_get_logger()->error("Profrakt agreements request failed", ["source" => "wildrobot-api", "error" => $error_message]);
            }
            return new WP_REST_Response(
                [
                    "success" => false,
                    "message" => sprintf(
                        /* translators: %s: error message from the HTTP request */
                        __("Could not load your carrier agreements from Profrakt: %s", "wildrobot"),
                        $error_message,
                    ),
                ],
                500,
            );
        }

        $status_code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if (wildrobot_is_debug()) {
            wc_get_logger()->debug("Profrakt agreements response", ["source" => "wildrobot-api", "status_code" => $status_code]);
        }

        if ($status_code !== 200) {
            $error_message = isset($body["error"])
                ? $body["error"]
                : (isset($body["message"]) ? $body["message"] : __("Unknown error", "wildrobot"));
            return new WP_REST_Response(
                [
                    "success" => false,
                    "message" => $error_message,
                ],
                $status_code ?: 500,
            );
        }

        // Extract agreements from response
        $agreements = isset($body["agreements"]) ? $body["agreements"] : [];

        // Log fetched agreements
        $logger = wc_get_logger();
        $logger->info("Fetched Profrakt agreements", [
            "source" => "wildrobot-api",
            "managership_id" => $managership_id,
            "env" => $env,
            "agreement_count" => count($agreements),
            "agreements" => $agreements,
        ]);

        // Save all Profrakt settings
        wildrobot_update_options([
            "profrakt_api_key" => $profrakt_api_key,
            "profrakt_env" => $env,
            "profrakt_managership_id" => $managership_id,
            "profrakt_managerships" => $managerships,
            "profrakt_agreements" => $agreements,
        ]);

        return new WP_REST_Response(
            [
                "success" => true,
                "message" => __("Carrier account saved", "wildrobot"),
                "apiKeyHint" => wildrobot_mask_secret($profrakt_api_key),
                "agreements" => $agreements,
            ],
            200,
        );
    }

    /**
     * Get current Profrakt settings.
     *
     * @param WP_REST_Request $request The request object.
     * @return WP_REST_Response
     */
    public function profrakt_get_settings($request)
    {
        return new WP_REST_Response(
            [
                "success" => true,
                "settings" => [
                    "hasApiKey" => wildrobot_has_profrakt_api_key(),
                    "apiKeyHint" => wildrobot_mask_secret(wildrobot_get_profrakt_api_key()),
                    "env" => wildrobot_get_option("profrakt_env", "production"),
                    "managerships" => Wildrobot_Profrakt_Senders::sanitize(
                        wildrobot_get_option("profrakt_managerships", []),
                    ),
                    "selectedManagership" => wildrobot_get_option("profrakt_managership_id", ""),
                    "agreements" => wildrobot_get_option("profrakt_agreements", []),
                ],
            ],
            200,
        );
    }

    /**
     * Create a consignment for an order via Profrakt.
     *
     * @param WP_REST_Request $request The request object.
     * @return WP_REST_Response
     */
    public function create_consignment($request)
    {
        $order_id = $request->get_param("order_id");
        $order = wc_get_order($order_id);
        $json_body = $request->get_json_params();
        $override = is_array($json_body) && isset($json_body["override"]) && is_array($json_body["override"])
            ? $json_body["override"]
            : null;

        if (!$order) {
            return new WP_REST_Response(
                ["success" => false, "message" => __("Order not found", "wildrobot")],
                404,
            );
        }

        $result = Wildrobot_Consignment::create_for_order($order, $override);

        $response = [
            "success" => $result["success"],
            "message" => $result["message"],
        ];
        if ($result["success"]) {
            $response["consignment"] = $result["consignment"];
        }

        return new WP_REST_Response($response, $result["status"]);
    }

    /**
     * Get automation rules.
     *
     * @param WP_REST_Request $request The request object.
     * @return WP_REST_Response
     */
    public function get_automation_rules($request)
    {
        $rules = wildrobot_get_option("automation_rules", []);
        return new WP_REST_Response(
            [
                "success" => true,
                "rules" => $rules,
                "consignmentStatus" => wildrobot_get_option("consignment_created_status", ""),
            ],
            200,
        );
    }

    /**
     * Save automation rules.
     *
     * @param WP_REST_Request $request The request object.
     * @return WP_REST_Response
     */
    public function save_automation_rules($request)
    {
        $json_body = $request->get_json_params();
        $raw_rules = $json_body["rules"] ?? [];

        if (!is_array($raw_rules)) {
            return new WP_REST_Response(
                ["success" => false, "message" => __("Invalid rules format", "wildrobot")],
                400,
            );
        }

        // Valid order statuses without the "wc-" prefix (e.g. "processing").
        $valid_statuses = array_map(
            static fn($s) => preg_replace('/^wc-/', "", $s),
            array_keys(wc_get_order_statuses()),
        );

        $sanitized = [];
        foreach ($raw_rules as $rule) {
            if (!is_array($rule)) {
                continue;
            }
            $trigger = sanitize_text_field($rule["triggerStatus"] ?? "");
            if (empty($trigger) || !in_array($trigger, $valid_statuses, true)) {
                continue;
            }

            // A rule must name the WildRobot shipping method it applies to.
            // Without one, every order in the shop (including orders shipped
            // by other plugins) would trigger a paid consignment.
            $instance_id = absint($rule["shippingInstanceId"] ?? 0);
            $method = $instance_id > 0 ? WC_Shipping_Zones::get_shipping_method($instance_id) : false;
            if (!$method || $method->id !== "wildrobot_freight") {
                return new WP_REST_Response(
                    [
                        "success" => false,
                        "message" => __(
                            "Each automation rule needs a WildRobot shipping method. Choose one for every rule before saving.",
                            "wildrobot",
                        ),
                    ],
                    400,
                );
            }

            $sanitized[] = [
                "id" => sanitize_text_field($rule["id"] ?? wp_generate_uuid4()),
                "triggerStatus" => $trigger,
                "shippingInstanceId" => $instance_id,
                "enabled" => (bool) ($rule["enabled"] ?? false),
            ];
        }

        wildrobot_update_option("automation_rules", $sanitized);

        // Order status to set after a consignment is created (empty = no change).
        // Validate against real WC statuses so an invalid value can't later
        // make update_status() throw on every consignment.
        $consignment_status = sanitize_text_field($json_body["consignmentStatus"] ?? "");
        if (!empty($consignment_status) && !in_array($consignment_status, $valid_statuses, true)) {
            $consignment_status = "";
        }
        wildrobot_update_option("consignment_created_status", $consignment_status);

        return new WP_REST_Response(
            [
                "success" => true,
                "message" => __("Automation rules saved", "wildrobot"),
                "rules" => $sanitized,
                "consignmentStatus" => $consignment_status,
            ],
            200,
        );
    }

    /**
     * Estimate shipping costs for the override drawer.
     *
     * Body: { agreements: [{ id, products: string[] }], consignee: { postcode, country }, items: [...] }.
     * Each agreement is priced with its own products only; see Wildrobot_Cost_Estimates.
     *
     * @param WP_REST_Request $request The request object.
     * @return WP_REST_Response
     */
    public function estimate_costs($request)
    {
        $json_body = $request->get_json_params();
        if (!is_array($json_body)) {
            return new WP_REST_Response(
                ["success" => false, "message" => __("Invalid request body", "wildrobot")],
                400,
            );
        }

        $result = Wildrobot_Cost_Estimates::estimate(
            $json_body["agreements"] ?? [],
            $json_body["consignee"] ?? [],
            $json_body["items"] ?? [],
        );

        if (is_wp_error($result)) {
            $data = $result->get_error_data();
            return new WP_REST_Response(
                ["success" => false, "message" => $result->get_error_message()],
                intval($data["status"] ?? 500) ?: 500,
            );
        }

        return new WP_REST_Response(
            [
                "success" => true,
                "estimations" => $result["estimations"],
                "errors" => $result["errors"],
            ],
            200,
        );
    }

    /**
     * Get editable consignment draft data for an order.
     *
     * @param WP_REST_Request $request The request object.
     * @return WP_REST_Response
     */
    public function get_consignment_draft($request)
    {
        $order_id = $request->get_param("order_id");
        $order = wc_get_order($order_id);

        if (!$order) {
            return new WP_REST_Response(
                ["success" => false, "message" => __("Order not found", "wildrobot")],
                404,
            );
        }

        $agreements = wildrobot_get_option("profrakt_agreements", []);
        // Draft mode: an order without a usable weight keeps its carrier
        // product and gets a package with weight 0 for the merchant to fill in.
        $payload = Wildrobot_Consignment::build_payload($order, null, true);

        if (is_wp_error($payload)) {
            // The order's shipping method cannot prefill a carrier product.
            // Build a generic draft from order data and tell the drawer why,
            // so it can leave the product unselected and explain that instead
            // of silently picking the first product in the list.
            if ($payload->get_error_code() === "no_wildrobot_shipping") {
                $notice = __(
                    "This order has no WildRobot shipping method, so no carrier product was prefilled. Choose one to send the order manually.",
                    "wildrobot",
                );
            } else {
                $notice = sprintf(
                    /* translators: %s: reason the order's shipping method could not be used */
                    __(
                        "The shipping method on this order could not be used (%s), so no carrier product was prefilled. Choose one to send the order manually.",
                        "wildrobot",
                    ),
                    $payload->get_error_message(),
                );
            }

            $consignee = [
                "name" => trim($order->get_shipping_first_name() . " " . $order->get_shipping_last_name()),
                "address1" => $order->get_shipping_address_1(),
                "postcode" => $order->get_shipping_postcode(),
                "city" => $order->get_shipping_city(),
                "country" => $order->get_shipping_country() ?: "NO",
            ];

            // Calculate weight from order items (default package weight
            // applied to weightless items). When nothing is known the draft
            // says so with weight 0: the drawer asks the merchant for it
            // instead of estimating and sending with an invented weight.
            $total_weight = max(0, Wildrobot_Cart_Utils::get_order_weight($order));

            // Build pickup point service partner if available
            $parts = ["consignee" => $consignee];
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
                $parts["servicePartner"] = $service_partner;
            }

            return new WP_REST_Response(
                [
                    "success" => true,
                    "draft" => [
                        "transportAgreement" => null,
                        "product" => "",
                        "carrierIdentifier" => "",
                        "parts" => $parts,
                        "items" => [
                            [
                                "itemType" => "package",
                                "amount" => 1,
                                "weight" => $total_weight,
                            ],
                        ],
                        "services" => [],
                        "servicePartnerLookupPostcode" => $order->get_shipping_postcode(),
                        "notice" => $notice,
                    ],
                    "agreements" => $agreements,
                ],
                200,
            );
        }

        $consignment = $payload["consignments"][0] ?? null;
        if (!is_array($consignment)) {
            return new WP_REST_Response(
                ["success" => false, "message" => __("Unexpected consignment draft format", "wildrobot")],
                500,
            );
        }

        $transport_agreement = intval($consignment["transportAgreement"] ?? 0);
        $carrier_identifier = "";
        foreach ($agreements as $agreement) {
            if (intval($agreement["id"] ?? 0) !== $transport_agreement) {
                continue;
            }
            $carrier_identifier = $agreement["carrier"]["identifier"] ?? "";
            break;
        }

        $parts = is_array($consignment["parts"] ?? null) ? $consignment["parts"] : [];
        $consignee = is_array($parts["consignee"] ?? null) ? $parts["consignee"] : [];
        $service_partner_lookup_postcode = $consignee["postcode"] ?? "";

        return new WP_REST_Response(
            [
                "success" => true,
                "draft" => [
                    "transportAgreement" => $transport_agreement > 0 ? $transport_agreement : null,
                    "product" => $consignment["product"] ?? "",
                    "carrierIdentifier" => $carrier_identifier,
                    "parts" => $parts,
                    "items" => is_array($consignment["items"] ?? null) ? $consignment["items"] : [],
                    "services" => is_array($consignment["services"] ?? null) ? $consignment["services"] : [],
                    "servicePartnerLookupPostcode" => $service_partner_lookup_postcode,
                ],
                "agreements" => $agreements,
            ],
            200,
        );
    }

    /**
     * Get consignment status for an order.
     *
     * @param WP_REST_Request $request The request object.
     * @return WP_REST_Response
     */
    public function get_consignment($request)
    {
        $order_id = $request->get_param("order_id");
        $order = wc_get_order($order_id);

        if (!$order) {
            return new WP_REST_Response(
                ["success" => false, "message" => __("Order not found", "wildrobot")],
                404,
            );
        }

        $consignment = $order->get_meta("_wildrobot_consignment_data");
        $history = $order->get_meta("_wildrobot_consignment_history");

        return new WP_REST_Response(
            [
                "success" => true,
                "consignment" => $consignment ?: null,
                "history" => is_array($history) ? $history : [],
            ],
            200,
        );
    }

    /**
     * Get shipping settings.
     *
     * @param WP_REST_Request $request The request object.
     * @return WP_REST_Response
     */
    public function get_shipping_settings($request)
    {
        return new WP_REST_Response(
            [
                "success" => true,
                "settings" => [
                    "defaultPackageWeight" => wildrobot_get_option("default_package_weight", ""),
                    "weightUnit" => get_option("woocommerce_weight_unit", "kg"),
                    "weightlessProducts" => Wildrobot_Weightless_Products::report(),
                ],
            ],
            200,
        );
    }

    /**
     * Save shipping settings.
     *
     * @param WP_REST_Request $request The request object.
     * @return WP_REST_Response
     */
    public function save_shipping_settings($request)
    {
        $weight = $request->get_param("defaultPackageWeight");

        // Validate: must be empty or a positive number
        if ($weight !== "" && (!is_numeric($weight) || floatval($weight) < 0)) {
            return new WP_REST_Response(
                [
                    "success" => false,
                    "message" => __("Default package weight must be a positive number or empty", "wildrobot"),
                ],
                400,
            );
        }

        wildrobot_update_option("default_package_weight", $weight);

        return new WP_REST_Response(
            [
                "success" => true,
                "message" => __("Shipping settings saved", "wildrobot"),
            ],
            200,
        );
    }

    /**
     * Get return address settings.
     *
     * @param WP_REST_Request $request The request object.
     * @return WP_REST_Response
     */
    public function get_return_address_settings($request)
    {
        $addr = Wildrobot_Return_Address::normalize(wildrobot_get_option("return_address", []));

        return new WP_REST_Response(
            [
                "success" => true,
                "settings" => $addr,
                "countries" => Wildrobot_Return_Address::countries(),
                "requiredFields" => Wildrobot_Return_Address::REQUIRED_FIELDS,
            ],
            200,
        );
    }

    /**
     * Save return address settings.
     *
     * Trims and upper-cases the input, then refuses (400, with one message per
     * field) an unknown country, an invalid email, postcode or phone, and a
     * half-filled address that lacks the street, postcode or city a label needs.
     *
     * @param WP_REST_Request $request The request object.
     * @return WP_REST_Response
     */
    public function save_return_address_settings($request)
    {
        $addr = Wildrobot_Return_Address::normalize($request->get_params());
        $errors = Wildrobot_Return_Address::validate($addr);

        if (!empty($errors)) {
            return new WP_REST_Response(
                [
                    "success" => false,
                    "message" => __("The return address was not saved. Check the highlighted fields.", "wildrobot"),
                    "errors" => $errors,
                ],
                400,
            );
        }

        wildrobot_update_option("return_address", $addr);

        return new WP_REST_Response(
            [
                "success" => true,
                "message" => Wildrobot_Return_Address::is_blank($addr)
                    ? __("Return address cleared. Labels use the address on file with your carrier.", "wildrobot")
                    : __("Return address saved", "wildrobot"),
                "settings" => $addr,
            ],
            200,
        );
    }

    /**
     * Get all WildRobot shipping method instances across all zones.
     *
     * @param WP_REST_Request $request The request object.
     * @return WP_REST_Response
     */
    public function get_shipping_methods($request)
    {
        $configs = wildrobot_get_option("shipping_method_configs", []);
        $methods = [];

        // Get all zones (including zone 0 = "Locations not covered by your other zones")
        $zones = WC_Shipping_Zones::get_zones();
        $zone_zero = new WC_Shipping_Zone(0);
        $zones[0] = [
            "zone_id" => 0,
            "zone_name" => $zone_zero->get_zone_name(),
            "shipping_methods" => $zone_zero->get_shipping_methods(),
        ];

        // Build a lookup: carrier_identifier -> agreement_id
        $agreements = wildrobot_get_option("profrakt_agreements", []);
        $carrier_to_agreement = [];
        foreach ($agreements as $agreement) {
            $carrier_id = $agreement["carrier"]["identifier"] ?? "";
            if ($carrier_id) {
                $carrier_to_agreement[$carrier_id] = $agreement["id"];
            }
        }

        foreach ($zones as $zone_data) {
            $zone_id = $zone_data["zone_id"];
            $zone_name = $zone_data["zone_name"];
            $shipping_methods = isset($zone_data["shipping_methods"])
                ? $zone_data["shipping_methods"]
                : [];

            foreach ($shipping_methods as $method) {
                if ($method->id !== "wildrobot_freight") {
                    continue;
                }

                $instance_id = $method->get_instance_id();
                $title = $method->get_title();

                $edit_url = admin_url(
                    "admin.php?page=wc-settings&tab=shipping&instance_id=" . $instance_id,
                );

                // Read existing carrier setting from WC instance
                $wc_carrier = $method->get_option("carrier", "");

                // Resolve config: prefer our saved config, fall back to parsing WC carrier setting
                $config = isset($configs[strval($instance_id)])
                    ? $configs[strval($instance_id)]
                    : null;

                if (
                    !$config &&
                    $wc_carrier &&
                    strpos($wc_carrier, "profrakt::") === 0
                ) {
                    // Parse "profrakt::carrier_id__product_id"
                    $profrakt_part = substr($wc_carrier, strlen("profrakt::"));
                    $parts = explode("__", $profrakt_part, 2);
                    if (count($parts) === 2) {
                        $carrier_id = $parts[0];
                        $product_id = $parts[1];
                        $agreement_id = $carrier_to_agreement[$carrier_id] ?? null;
                        if ($agreement_id) {
                            $config = [
                                "agreement_id" => $agreement_id,
                                "product_identifier" => $product_id,
                                "services" => [],
                            ];
                        }
                    }
                }

                $methods[] = [
                    "instance_id" => $instance_id,
                    "title" => $title,
                    "zone_name" => $zone_name,
                    "zone_id" => $zone_id,
                    "display_name" => $zone_name . " - " . $title,
                    "edit_url" => $edit_url,
                    "config" => $config,
                    "wc_carrier" => $wc_carrier,
                ];
            }
        }

        return new WP_REST_Response(
            [
                "success" => true,
                "methods" => $methods,
            ],
            200,
        );
    }

    /**
     * Save Profrakt config for a shipping method instance.
     *
     * @param WP_REST_Request $request The request object.
     * @return WP_REST_Response
     */
    public function save_shipping_method_config($request)
    {
        $instance_id = strval($request->get_param("instance_id"));
        $agreement_id = $request->get_param("agreement_id");
        $product_identifier = $request->get_param("product_identifier");
        $raw_services = $request->get_param("services") ?: [];

        // Sanitize services array
        $services = [];
        foreach ($raw_services as $service) {
            if (!is_array($service) || empty($service["id"])) {
                continue;
            }
            $services[] = [
                "id" => sanitize_text_field($service["id"]),
                "enabled" => !empty($service["enabled"]),
                "message" => isset($service["message"])
                    ? sanitize_text_field($service["message"])
                    : "",
            ];
        }

        $configs = wildrobot_get_option("shipping_method_configs", []);
        $configs[$instance_id] = [
            "agreement_id" => $agreement_id !== null ? absint($agreement_id) : null,
            "product_identifier" => $product_identifier,
            "services" => $services,
        ];

        wildrobot_update_option("shipping_method_configs", $configs);

        return new WP_REST_Response(
            [
                "success" => true,
                "message" => __("Shipping method config saved", "wildrobot"),
                "config" => $configs[$instance_id],
            ],
            200,
        );
    }

    /**
     * Get all WooCommerce shipping zones.
     *
     * @param WP_REST_Request $request The request object.
     * @return WP_REST_Response
     */
    public function get_shipping_zones($request)
    {
        $zones = [];

        // Zone 0 = "Locations not covered by your other zones"
        $zone_zero = new WC_Shipping_Zone(0);
        $zones[] = [
            "zone_id" => 0,
            "zone_name" => $zone_zero->get_zone_name(),
        ];

        foreach (WC_Shipping_Zones::get_zones() as $zone_data) {
            $zones[] = [
                "zone_id" => $zone_data["zone_id"],
                "zone_name" => $zone_data["zone_name"],
            ];
        }

        return new WP_REST_Response(["success" => true, "zones" => $zones], 200);
    }

    /**
     * Create a shipping method from a template.
     *
     * @param WP_REST_Request $request The request object.
     * @return WP_REST_Response
     */
    public function create_from_template($request)
    {
        $template_id = $request->get_param("template_id");
        $zone_id = $request->get_param("zone_id");

        // 1. Look up template
        $templates = wildrobot_get_shipping_templates();
        if (!isset($templates[$template_id])) {
            return new WP_REST_Response(
                ["success" => false, "message" => __("Unknown template", "wildrobot")],
                400,
            );
        }
        $template = $templates[$template_id];

        // 2. Match against user's agreements (carrier AND product)
        $match = wildrobot_match_template_agreement($template);
        if (!$match) {
            return new WP_REST_Response(
                [
                    "success" => false,
                    "message" => sprintf(
                        /* translators: %s: carrier name */
                        __("No matching carrier agreement. Set up %s in the Carriers tab first.", "wildrobot"),
                        $template["carrier_name"],
                    ),
                ],
                403,
            );
        }

        // 3. Validate zone exists
        // Note: WC_Shipping_Zones::get_zone() always returns an object (defaults to zone 0),
        // so we must verify the returned zone's ID matches what was requested.
        $zone = WC_Shipping_Zones::get_zone($zone_id);
        if ($zone_id !== 0 && $zone->get_id() !== $zone_id) {
            return new WP_REST_Response(
                ["success" => false, "message" => __("Shipping zone not found", "wildrobot")],
                400,
            );
        }

        // 4. Create WC shipping method instance
        $instance_id = $zone->add_shipping_method("wildrobot_freight");
        if (!$instance_id) {
            return new WP_REST_Response(
                ["success" => false, "message" => __("Failed to create shipping method", "wildrobot")],
                500,
            );
        }

        // 5. Construct carrier string
        $carrier_string = "profrakt::" . $template["carrier"] . "__" . $template["product_identifier"];

        // 6. Pre-fill WC instance settings
        $option_key = "woocommerce_wildrobot_freight_" . $instance_id . "_settings";
        $settings = get_option($option_key, []);

        // Merge template WC settings
        $wc_settings = $template["wc_settings"];
        $settings["title"] = $wc_settings["title"];
        $settings["carrier"] = $carrier_string;
        $settings["enable_pickup_points"] = $wc_settings["enable_pickup_points"];
        $settings["require_pickup_point"] = $wc_settings["require_pickup_point"];
        $settings["pickup_point_type"] = $wc_settings["pickup_point_type"];
        // Price from the carrier agreement; a template has no fixed cost, so
        // without this the method would ship for free (and require_price_estimation
        // hides it when no estimate is available instead of falling back to 0).
        $settings["enable_price_estimation"] = $wc_settings["enable_price_estimation"];
        $settings["require_price_estimation"] = $wc_settings["require_price_estimation"];

        if ($wc_settings["from_weight"] !== "") {
            $settings["from_weight"] = $wc_settings["from_weight"];
        }
        if ($wc_settings["too_weight"] !== "") {
            $settings["too_weight"] = $wc_settings["too_weight"];
        }

        update_option($option_key, $settings);

        // 7. Save Profrakt config
        $configs = wildrobot_get_option("shipping_method_configs", []);
        $configs[strval($instance_id)] = [
            "agreement_id" => $match["agreement_id"],
            "product_identifier" => $match["product_identifier"],
            "services" => $template["services"],
        ];
        wildrobot_update_option("shipping_method_configs", $configs);

        // 8. Return success
        $logger = wc_get_logger();
        $logger->info("Created shipping method from template", [
            "source" => "wildrobot-shipping",
            "template_id" => $template_id,
            "instance_id" => $instance_id,
            "zone_id" => $zone_id,
            "carrier_string" => $carrier_string,
            "enable_price_estimation" => $settings["enable_price_estimation"],
            "require_price_estimation" => $settings["require_price_estimation"],
        ]);

        return new WP_REST_Response(
            [
                "success" => true,
                "instance_id" => $instance_id,
                "title" => $wc_settings["title"],
                "zone_name" => $zone->get_zone_name(),
                "message" => sprintf(
                    /* translators: 1: shipping method title, 2: shipping zone name, 3: carrier name */
                    __(
                        "\"%1\$s\" was added to %2\$s. Checkout prices are estimated from your %3\$s agreement; use Edit to set a fixed cost or a surcharge instead.",
                        "wildrobot",
                    ),
                    $wc_settings["title"],
                    $zone->get_zone_name(),
                    $template["carrier_name"],
                ),
            ],
            200,
        );
    }
}
