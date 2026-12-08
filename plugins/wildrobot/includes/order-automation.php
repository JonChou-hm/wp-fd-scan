<?php

/**
 * Order Automation
 *
 * Listens to WooCommerce order status transitions and, when an enabled rule
 * matches, creates the consignment for the order in the background.
 *
 * The status-change hook only decides whether a rule matches and queues an
 * Action Scheduler job; the Profrakt call itself runs in that job so a slow
 * or failing carrier request never blocks checkout or the order screen. A
 * failed automatic send is written to the order as a note and surfaced to
 * the merchant as an admin notice on the order screens.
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
 * Evaluates automation rules on order status changes and sends consignments automatically.
 *
 * @package    Wildrobot
 * @subpackage Wildrobot/includes
 */
class Wildrobot_Order_Automation
{
    /** Action Scheduler hook that performs the deferred send. */
    const SEND_ACTION = "wildrobot_automation_send";

    /** Action Scheduler group for this plugin's jobs. */
    const ACTION_GROUP = "wildrobot";

    /** Option holding automatic sends that failed, keyed by order id (autoloaded). */
    const FAILURES_OPTION = "wildrobot_automation_failures";

    /** Keep at most this many failures in the notice. */
    const MAX_FAILURES = 20;

    /** Query arg + nonce action used by the notice's Dismiss link. */
    const DISMISS_ARG = "wildrobot_dismiss_automation_failures";

    /**
     * Queue an automatic send when an order status change matches a rule.
     *
     * Hooked to: woocommerce_order_status_changed.
     *
     * @param int      $order_id    The order ID.
     * @param string   $from_status Previous status (without wc- prefix).
     * @param string   $to_status   New status (without wc- prefix).
     * @param WC_Order $order       The WooCommerce order object.
     */
    public function maybe_auto_send(int $order_id, string $from_status, string $to_status, WC_Order $order): void
    {
        $rule = self::find_matching_rule($order, $to_status);
        if ($rule === null) {
            return;
        }

        $logger = wc_get_logger();
        $rule_id = (string) ($rule["id"] ?? "");

        // Prevent double-sending: skip if this order already has a consignment.
        // This also stops the recursion when create_for_order() sets the
        // "status after consignment" and fires this hook again.
        if (!empty($order->get_meta("_wildrobot_consignment_id"))) {
            $logger->info("Automation skipped — consignment already exists", [
                "source" => "wildrobot-automation",
                "order_id" => $order_id,
                "rule_id" => $rule_id,
            ]);
            return;
        }

        $args = [$order_id, $rule_id];
        if (as_has_scheduled_action(self::SEND_ACTION, $args, self::ACTION_GROUP)) {
            $logger->info("Automation skipped — send already queued", [
                "source" => "wildrobot-automation",
                "order_id" => $order_id,
                "rule_id" => $rule_id,
            ]);
            return;
        }

        $action_id = as_enqueue_async_action(self::SEND_ACTION, $args, self::ACTION_GROUP);

        $logger->info("Automation rule matched — send queued", [
            "source" => "wildrobot-automation",
            "order_id" => $order_id,
            "rule_id" => $rule_id,
            "trigger_status" => $to_status,
            "action_id" => $action_id,
        ]);

        $order->add_order_note(
            sprintf(
                /* translators: %s: order status name */
                __(
                    'WildRobot: Order reached "%s" — the consignment is being created automatically in the background.',
                    "wildrobot",
                ),
                wc_get_order_status_name($to_status),
            ),
        );
    }

    /**
     * Create the consignment for an order that matched a rule.
     *
     * Hooked to: wildrobot_automation_send (Action Scheduler).
     *
     * @param int|string $order_id The order ID.
     * @param string     $rule_id  ID of the rule that queued the send (for logs).
     */
    public function send_for_order($order_id, $rule_id = ""): void
    {
        $order_id = (int) $order_id;
        $rule_id = (string) $rule_id;
        $logger = wc_get_logger();

        $order = wc_get_order($order_id);
        if (!$order) {
            $logger->warning("Automation send skipped — order not found", [
                "source" => "wildrobot-automation",
                "order_id" => $order_id,
                "rule_id" => $rule_id,
            ]);
            return;
        }

        // The order may have been sent manually between queueing and running.
        if (!empty($order->get_meta("_wildrobot_consignment_id"))) {
            $logger->info("Automation send skipped — consignment already exists", [
                "source" => "wildrobot-automation",
                "order_id" => $order_id,
                "rule_id" => $rule_id,
            ]);
            return;
        }

        $result = Wildrobot_Consignment::create_for_order($order);

        if (!empty($result["success"])) {
            $consignment_number = $result["consignment"]["numberWithChecksum"]
                ?? $result["consignment"]["number"]
                ?? "";
            $logger->info("Automation sent consignment successfully", [
                "source" => "wildrobot-automation",
                "order_id" => $order_id,
                "rule_id" => $rule_id,
                "consignment_number" => $consignment_number,
            ]);
            self::clear_failure($order_id);
            return;
        }

        $message = (string) ($result["message"] ?? "");
        if ($message === "") {
            $message = __("Unknown error", "wildrobot");
        }

        $logger->error("Automation failed to send consignment", [
            "source" => "wildrobot-automation",
            "order_id" => $order_id,
            "rule_id" => $rule_id,
            "error" => $message,
        ]);

        $order->add_order_note(
            sprintf(
                /* translators: %s: error message */
                __(
                    "WildRobot: Automatic send failed — %s. No consignment was created; create it from this order when the problem is fixed.",
                    "wildrobot",
                ),
                $message,
            ),
        );

        self::record_failure($order, $message);
    }

    /**
     * Find the first enabled rule that matches an order reaching a status.
     *
     * A rule only matches orders shipped with the WildRobot shipping method
     * instance it names; rules without a method never match.
     *
     * @param WC_Order $order  The order.
     * @param string   $status New status (without wc- prefix).
     * @return array|null The rule, or null when none matches.
     */
    public static function find_matching_rule(WC_Order $order, string $status): ?array
    {
        $rules = wildrobot_get_option("automation_rules", []);
        if (!is_array($rules) || empty($rules)) {
            return null;
        }

        $order_instances = [];
        foreach ($order->get_shipping_methods() as $shipping_item) {
            if ($shipping_item->get_method_id() === "wildrobot_freight") {
                $order_instances[] = (int) $shipping_item->get_instance_id();
            }
        }
        if (empty($order_instances)) {
            return null;
        }

        foreach ($rules as $rule) {
            if (!is_array($rule) || empty($rule["enabled"])) {
                continue;
            }
            if (($rule["triggerStatus"] ?? "") !== $status) {
                continue;
            }
            $required_instance = (int) ($rule["shippingInstanceId"] ?? 0);
            if ($required_instance <= 0) {
                continue;
            }
            if (in_array($required_instance, $order_instances, true)) {
                return $rule;
            }
        }

        return null;
    }

    /**
     * Remember a failed automatic send so the merchant sees it in wp-admin.
     *
     * @param WC_Order $order   The order.
     * @param string   $message Why the send failed.
     */
    public static function record_failure(WC_Order $order, string $message): void
    {
        $failures = get_option(self::FAILURES_OPTION, []);
        if (!is_array($failures)) {
            $failures = [];
        }

        unset($failures[$order->get_id()]);
        $failures[$order->get_id()] = [
            "order_number" => $order->get_order_number(),
            "message" => $message,
            "time" => time(),
        ];

        // Keep the newest entries only.
        if (count($failures) > self::MAX_FAILURES) {
            $failures = array_slice($failures, -self::MAX_FAILURES, null, true);
        }

        update_option(self::FAILURES_OPTION, $failures, true);
    }

    /**
     * Forget a failure once the order has a consignment.
     *
     * @param int $order_id The order ID.
     */
    public static function clear_failure(int $order_id): void
    {
        $failures = get_option(self::FAILURES_OPTION, []);
        if (!is_array($failures) || !isset($failures[$order_id])) {
            return;
        }
        unset($failures[$order_id]);
        if (empty($failures)) {
            delete_option(self::FAILURES_OPTION);
        } else {
            update_option(self::FAILURES_OPTION, $failures, true);
        }
    }

    /**
     * Failures that are still relevant: the order exists and has no consignment.
     *
     * @return array<int, array{order_number:string,message:string,time:int,edit_url:string}>
     */
    public static function get_open_failures(): array
    {
        $failures = get_option(self::FAILURES_OPTION, []);
        if (!is_array($failures) || empty($failures)) {
            return [];
        }

        $open = [];
        $changed = false;
        foreach ($failures as $order_id => $failure) {
            $order = wc_get_order((int) $order_id);
            if (!$order || !empty($order->get_meta("_wildrobot_consignment_id"))) {
                $changed = true;
                continue;
            }
            $open[(int) $order_id] = [
                "order_number" => (string) ($failure["order_number"] ?? $order->get_order_number()),
                "message" => (string) ($failure["message"] ?? ""),
                "time" => (int) ($failure["time"] ?? 0),
                "edit_url" => $order->get_edit_order_url(),
            ];
        }

        if ($changed) {
            if (empty($open)) {
                delete_option(self::FAILURES_OPTION);
            } else {
                update_option(
                    self::FAILURES_OPTION,
                    array_map(
                        static function ($failure) {
                            unset($failure["edit_url"]);
                            return $failure;
                        },
                        $open,
                    ),
                    true,
                );
            }
        }

        return $open;
    }

    /**
     * Handle the notice's Dismiss link.
     *
     * Hooked to: admin_init.
     */
    public function maybe_dismiss_failures(): void
    {
        if (empty($_GET[self::DISMISS_ARG]) || !current_user_can("manage_woocommerce")) {
            return;
        }
        if (!wp_verify_nonce(sanitize_key($_GET["_wpnonce"] ?? ""), self::DISMISS_ARG)) {
            return;
        }
        delete_option(self::FAILURES_OPTION);
        wp_safe_redirect(remove_query_arg([self::DISMISS_ARG, "_wpnonce"]));
        exit();
    }

    /**
     * Admin notice listing orders whose automatic send failed.
     *
     * Hooked to: admin_notices.
     */
    public function render_admin_notice(): void
    {
        if (!current_user_can("manage_woocommerce") || !Wildrobot_Backend_Status::is_merchant_screen()) {
            return;
        }
        $failures = self::get_open_failures();
        if (empty($failures)) {
            return;
        }

        $dismiss_url = wp_nonce_url(add_query_arg(self::DISMISS_ARG, "1"), self::DISMISS_ARG);
        $date_format = get_option("date_format") . " " . get_option("time_format");
        ?>
        <div class="notice notice-error wildrobot-automation-notice">
            <p>
                <strong><?php esc_html_e("WildRobot:", "wildrobot"); ?></strong>
                <?php echo esc_html(
                    sprintf(
                        /* translators: %d: number of orders */
                        _n(
                            "Automatic sending failed for %d order. No consignment was created for it.",
                            "Automatic sending failed for %d orders. No consignment was created for them.",
                            count($failures),
                            "wildrobot",
                        ),
                        count($failures),
                    ),
                ); ?>
                <?php esc_html_e(
                    "Fix the problem and send each order from its order page.",
                    "wildrobot",
                ); ?>
                <a href="<?php echo esc_url($dismiss_url); ?>"><?php esc_html_e("Dismiss", "wildrobot"); ?></a>
            </p>
            <ul style="list-style:disc;margin-left:20px;">
                <?php foreach ($failures as $failure): ?>
                    <li>
                        <a href="<?php echo esc_url($failure["edit_url"]); ?>"><?php echo esc_html(
                            sprintf(
                                /* translators: %s: order number */
                                __("Order #%s", "wildrobot"),
                                $failure["order_number"],
                            ),
                        ); ?></a>
                        — <?php echo esc_html($failure["message"]); ?>
                        <?php if ($failure["time"] > 0): ?>
                            <em>(<?php echo esc_html(wp_date($date_format, $failure["time"])); ?>)</em>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php
    }
}
