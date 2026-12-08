<?php

/**
 * Billing — REST endpoints exposed to the Svelte admin UI.
 *
 * This class is a thin proxy: each WordPress REST endpoint forwards to
 * the backend's authenticated /api/v1/billing/* endpoints, adding the
 * site's API key and the site URL header. The browser never sees the
 * API key — only the WP REST nonce.
 *
 * Backend endpoints proxied:
 *   GET  /api/v1/billing/plans
 *   GET  /api/v1/billing/status
 *   POST /api/v1/billing/checkout
 *   POST /api/v1/billing/portal
 *
 * @package Wildrobot
 */

if (!defined("ABSPATH")) {
    exit;
}

class Wildrobot_Billing
{
    /** Register REST routes. Hooked on `rest_api_init`. */
    public function register_routes()
    {
        register_rest_route("wildrobot/v1", "/billing/plans", [
            "methods" => "GET",
            "callback" => [$this, "get_plans"],
            "permission_callback" => [$this, "check_admin_permission"],
        ]);

        register_rest_route("wildrobot/v1", "/billing/status", [
            "methods" => "GET",
            "callback" => [$this, "get_status"],
            "permission_callback" => [$this, "check_admin_permission"],
        ]);

        register_rest_route("wildrobot/v1", "/billing/checkout", [
            "methods" => "POST",
            "callback" => [$this, "create_checkout"],
            "permission_callback" => [$this, "check_admin_permission"],
            // No body args. The new plugin sells exactly one plan
            // (Flex); the backend picks it server-side. If we ever
            // re-introduce multi-plan signup, reintroduce price_id.
        ]);

        register_rest_route("wildrobot/v1", "/billing/portal", [
            "methods" => "POST",
            "callback" => [$this, "open_portal"],
            "permission_callback" => [$this, "check_admin_permission"],
        ]);
    }

    /** Same permission gate the rest of the plugin's admin REST uses. */
    public function check_admin_permission()
    {
        return current_user_can("manage_woocommerce");
    }

    /** GET /wp-json/wildrobot/v1/billing/plans */
    public function get_plans($request)
    {
        return $this->proxy_get("plans");
    }

    /** GET /wp-json/wildrobot/v1/billing/status */
    public function get_status($request)
    {
        return $this->proxy_get("status");
    }

    /** POST /wp-json/wildrobot/v1/billing/checkout */
    public function create_checkout($request)
    {
        // Server-built return URL — never trust the browser. Lands the
        // user back on the Billing tab where /status will pick up the
        // checkout=success/cancel query param.
        // Plan is server-controlled on the backend (Flex only).
        return $this->proxy_post("checkout", [
            "return_url" => $this->billing_tab_url(),
        ]);
    }

    /** POST /wp-json/wildrobot/v1/billing/portal */
    public function open_portal($request)
    {
        $return_url = $this->billing_tab_url();
        return $this->proxy_post("portal", [
            "return_url" => $return_url,
        ]);
    }

    /* ─── helpers ────────────────────────────────────────────────────── */

    /** URL of the Billing tab in the WordPress admin. */
    private function billing_tab_url()
    {
        // The admin page uses a hash for tab routing in Svelte.
        return admin_url("admin.php?page=wildrobot#billing");
    }

    /**
     * Build common headers for backend calls. Includes the site URL so
     * the backend can stamp it onto the Stripe customer's metadata for
     * support / debugging.
     */
    private function backend_headers()
    {
        return [
            "x-api-key" => wildrobot_get_api_key(),
            "x-wildrobot-site-url" => home_url(),
            "Content-Type" => "application/json",
            "Accept" => "application/json",
        ];
    }

    /** GET proxy. Returns WP_REST_Response with the backend's body verbatim. */
    private function proxy_get($path)
    {
        $logger = wc_get_logger();

        if (!wildrobot_has_api_key()) {
            return new WP_REST_Response(
                ["error" => "no_api_key"],
                400,
            );
        }

        $url =
            trailingslashit(wildrobot_get_backend_url()) .
            "api/v1/billing/" .
            $path;

        $response = wp_remote_get($url, [
            "headers" => $this->backend_headers(),
            "timeout" => 15,
        ]);

        if (is_wp_error($response)) {
            $logger->error("Backend GET failed", [
                "source" => "wildrobot-api",
                "path" => $path,
                "error" => $response->get_error_message(),
            ]);
            return new WP_REST_Response(
                ["error" => "backend_unreachable"],
                502,
            );
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if ($code >= 500) {
            $logger->warning("Backend GET non-2xx", [
                "source" => "wildrobot-api",
                "path" => $path,
                "code" => $code,
                "body" => $body,
            ]);
        }

        return new WP_REST_Response($data ?? ["error" => "invalid_response"], $code);
    }

    /** POST proxy. Same shape as proxy_get. */
    private function proxy_post($path, $body)
    {
        $logger = wc_get_logger();

        if (!wildrobot_has_api_key()) {
            return new WP_REST_Response(
                ["error" => "no_api_key"],
                400,
            );
        }

        $url =
            trailingslashit(wildrobot_get_backend_url()) .
            "api/v1/billing/" .
            $path;

        $response = wp_remote_post($url, [
            "headers" => $this->backend_headers(),
            "body" => wp_json_encode($body),
            "timeout" => 30,
        ]);

        if (is_wp_error($response)) {
            $logger->error("Backend POST failed", [
                "source" => "wildrobot-api",
                "path" => $path,
                "error" => $response->get_error_message(),
            ]);
            return new WP_REST_Response(
                ["error" => "backend_unreachable"],
                502,
            );
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if ($code >= 500) {
            $logger->warning("Backend POST non-2xx", [
                "source" => "wildrobot-api",
                "path" => $path,
                "code" => $code,
                "body" => $body,
            ]);
        }

        return new WP_REST_Response($data ?? ["error" => "invalid_response"], $code);
    }
}
