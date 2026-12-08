<?php

/**
 * Backend status — remembers the last WildRobot backend failure seen by
 * the plugin and surfaces it to the merchant.
 *
 * Pickup point lookups fail silently from the merchant's point of view:
 * the customer just never sees a selector. This class stores the last
 * failure (a machine-readable code plus a readable message) in a WP
 * option and renders a persistent admin notice that links to the tab
 * where the problem can be fixed (Billing for quota/subscription codes,
 * the plugin settings otherwise). The notice clears itself as soon as a
 * lookup succeeds again.
 *
 * @link       https://wildrobot.no
 * @since      1.4.2
 *
 * @package    Wildrobot
 * @subpackage Wildrobot/includes
 */

if (!defined("ABSPATH")) {
    exit();
}

class Wildrobot_Backend_Status
{
    /** Option holding the last backend error (autoloaded, read on every admin page). */
    const OPTION = "wildrobot_backend_error";

    /** Codes the backend's quota gate returns with HTTP 402. */
    const BILLING_CODES = [
        "no_subscription",
        "subscription_inactive",
        "trial_exhausted",
        "quota_exceeded",
        "subscription_required",
    ];

    /** Re-record an unchanged code at most this often (seconds). */
    const RECORD_THROTTLE = 300;

    public function __construct()
    {
        add_action("admin_notices", [$this, "render_admin_notice"]);
    }

    /**
     * Remember a backend failure. Writes are throttled so a checkout
     * storm of identical failures doesn't hammer the options table.
     *
     * @param string $code        Machine-readable code (see code_from_response()).
     * @param string $message     Merchant-facing explanation.
     * @param int    $http_status Backend HTTP status, 0 when unreachable.
     */
    public static function record_error(
        string $code,
        string $message = "",
        int $http_status = 0
    ): void {
        $current = get_option(self::OPTION, []);
        if (
            is_array($current) &&
            ($current["code"] ?? "") === $code &&
            time() - (int) ($current["time"] ?? 0) < self::RECORD_THROTTLE
        ) {
            return;
        }

        if ($message === "") {
            $message = self::message_for_code($code, "", $http_status);
        }

        update_option(
            self::OPTION,
            [
                "code" => $code,
                "message" => $message,
                "http_status" => $http_status,
                "time" => time(),
            ],
            true,
        );
    }

    /**
     * Forget the last failure. Called after a successful lookup.
     *
     * Also bumps WooCommerce's shipping cache version: shipping methods
     * that were hidden while lookups failed are cached per session, and
     * the bump makes every session recalculate its rates so the methods
     * come back without the customer touching the cart.
     */
    public static function clear(): void
    {
        if (get_option(self::OPTION, false) === false) {
            return;
        }
        delete_option(self::OPTION);
        if (class_exists("WC_Cache_Helper")) {
            WC_Cache_Helper::get_transient_version("shipping", true);
        }
    }

    /**
     * @return array|null ['code','message','http_status','time'] or null.
     */
    public static function get_error(): ?array
    {
        $error = get_option(self::OPTION, false);
        if (!is_array($error) || empty($error["code"])) {
            return null;
        }
        return $error;
    }

    /** Whether the code means "fix it on the Billing tab". */
    public static function is_billing_code(string $code): bool
    {
        return in_array($code, self::BILLING_CODES, true);
    }

    /**
     * Map a non-200 backend response to a stable code.
     *
     * @param int   $status HTTP status.
     * @param mixed $body   Decoded JSON body (array) or null.
     */
    public static function code_from_response(int $status, $body): string
    {
        $body_code = is_array($body)
            ? (string) ($body["code"] ?? ($body["error"] ?? ""))
            : "";

        if ($status === 402) {
            return self::is_billing_code($body_code)
                ? $body_code
                : "subscription_required";
        }
        if ($status === 401) {
            return "invalid_api_key";
        }
        if ($status === 429) {
            return "rate_limited";
        }
        if ($status === 400) {
            return "configuration_error";
        }
        return "backend_error";
    }

    /**
     * Merchant-facing explanation for a code.
     *
     * @param string $code        Code from code_from_response() or a transport code.
     * @param string $detail      Backend-provided message, used where it adds information.
     * @param int    $http_status HTTP status for the generic case.
     */
    public static function message_for_code(
        string $code,
        string $detail = "",
        int $http_status = 0
    ): string {
        switch ($code) {
            case "no_subscription":
                return __(
                    "Pickup point lookups are blocked because no WildRobot subscription is active.",
                    "wildrobot",
                );
            case "trial_exhausted":
                return __(
                    "The free trial quota for pickup point lookups is used up.",
                    "wildrobot",
                );
            case "quota_exceeded":
                return __(
                    "The monthly quota for pickup point lookups is used up.",
                    "wildrobot",
                );
            case "subscription_inactive":
                return __(
                    "The WildRobot subscription is not active, so pickup point lookups are blocked.",
                    "wildrobot",
                );
            case "subscription_required":
                return __(
                    "The WildRobot backend requires an active subscription for pickup point lookups.",
                    "wildrobot",
                );
            case "invalid_api_key":
                return __(
                    "The WildRobot backend rejected this shop's API key.",
                    "wildrobot",
                );
            case "missing_api_key":
                return __(
                    "The plugin is not connected to the WildRobot backend (no API key).",
                    "wildrobot",
                );
            case "rate_limited":
                return __(
                    "The WildRobot backend is rate limiting this shop's API key. Lookups resume within an hour.",
                    "wildrobot",
                );
            case "configuration_error":
                return $detail !== ""
                    ? sprintf(
                        /* translators: %s: error message from the backend */
                        __(
                            "The WildRobot backend rejected the pickup point request: %s",
                            "wildrobot",
                        ),
                        $detail,
                    )
                    : __(
                        "The WildRobot backend rejected the pickup point request.",
                        "wildrobot",
                    );
            case "backend_unreachable":
                return $detail !== ""
                    ? sprintf(
                        /* translators: %s: connection error message */
                        __(
                            "The WildRobot backend could not be reached: %s",
                            "wildrobot",
                        ),
                        $detail,
                    )
                    : __(
                        "The WildRobot backend could not be reached.",
                        "wildrobot",
                    );
            default:
                return $http_status > 0
                    ? sprintf(
                        /* translators: %d: HTTP status code */
                        __(
                            "The WildRobot backend returned an error (HTTP %d).",
                            "wildrobot",
                        ),
                        $http_status,
                    )
                    : __(
                        "The WildRobot backend returned an error.",
                        "wildrobot",
                    );
        }
    }

    /**
     * Persistent admin notice for the last recorded failure.
     * Hooked to: admin_notices.
     */
    public function render_admin_notice()
    {
        if (!current_user_can("manage_woocommerce")) {
            return;
        }
        $error = self::get_error();
        if (!$error || !self::is_merchant_screen()) {
            return;
        }

        $code = (string) $error["code"];
        $billing = self::is_billing_code($code);
        $url = $billing
            ? admin_url("admin.php?page=wildrobot#billing")
            : admin_url("admin.php?page=wildrobot");
        $link_label = $billing
            ? __("Open the Billing tab", "wildrobot")
            : __("Open WildRobot settings", "wildrobot");
        $since = !empty($error["time"])
            ? wp_date(
                get_option("date_format") . " " . get_option("time_format"),
                (int) $error["time"],
            )
            : "";
        ?>
        <div class="notice notice-error wildrobot-backend-notice">
            <p>
                <strong><?php esc_html_e("WildRobot:", "wildrobot"); ?></strong>
                <?php echo esc_html($error["message"]); ?>
                <a href="<?php echo esc_url($url); ?>"><?php echo esc_html(
                    $link_label,
                ); ?></a>
            </p>
            <p>
                <?php esc_html_e(
                    "Customers cannot choose a pickup point until this is resolved, so shipping methods that require one are hidden at checkout. This notice disappears automatically once a lookup succeeds.",
                    "wildrobot",
                ); ?>
                <?php if ($since !== ""): ?>
                    <em><?php echo esc_html(
                        sprintf(
                            /* translators: 1: date/time, 2: error code */
                            __("Last failure: %1\$s (%2\$s)", "wildrobot"),
                            $since,
                            $code,
                        ),
                    ); ?></em>
                <?php endif; ?>
            </p>
        </div>
        <?php
    }

    /**
     * Limit notices to screens where a WooCommerce merchant works, so
     * they don't nag on unrelated admin pages. Shared with the order
     * automation failure notice.
     */
    public static function is_merchant_screen(): bool
    {
        if (!function_exists("get_current_screen")) {
            return true;
        }
        $screen = get_current_screen();
        if (!$screen) {
            return true;
        }
        $id = (string) $screen->id;
        return $id === "dashboard" ||
            strpos($id, "woocommerce") !== false ||
            strpos($id, "wildrobot") !== false ||
            strpos($id, "shop_order") !== false ||
            strpos($id, "wc-") !== false;
    }
}
