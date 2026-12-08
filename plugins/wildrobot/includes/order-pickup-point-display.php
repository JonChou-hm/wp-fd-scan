<?php

/**
 * Shows the customer's chosen pickup point after ordering.
 *
 * The pickup point is stored as order meta at checkout (see
 * Wildrobot_Public::save_pickup_point_to_order) but WooCommerce only prints
 * the shipping method title and the home address on the order-received page,
 * in My Account and in the order emails. This class renders a "Pickup point"
 * section in all three places so the customer knows where to collect the
 * parcel.
 *
 * @link       https://wildrobot.no
 * @since      1.4.1
 *
 * @package    Wildrobot
 * @subpackage Wildrobot/includes
 */

if (!defined("ABSPATH")) {
    exit();
}

class Wildrobot_Order_Pickup_Point_Display
{
    /**
     * Renders the pickup point section under the order table on the
     * order-received page (classic and block order-confirmation) and on
     * My Account > Orders > View.
     *
     * Hooked to: woocommerce_order_details_after_order_table
     *
     * @param WC_Order $order The order.
     */
    public function render_order_details($order)
    {
        $points = $this->get_display_points($order);
        if (empty($points)) {
            return;
        }

        $multiple = count($points) > 1;

        echo '<section class="wildrobot-order-pickup-point woocommerce-column">';
        echo '<h2 class="woocommerce-column__title">' .
            esc_html($this->get_heading($points)) .
            "</h2>";
        foreach ($points as $point) {
            // Inline font-style: the block order-confirmation page does not
            // load woocommerce.css, and most themes italicise <address>.
            echo '<address class="wildrobot-order-pickup-point__address" style="font-style:normal">' .
                $this->get_html_lines($point, $multiple, "<br>") .
                "</address>";
        }
        echo "</section>";
    }

    /**
     * Renders the pickup point section in order emails (HTML and plain text).
     *
     * Hooked to: woocommerce_email_after_order_table
     *
     * @param WC_Order $order         The order.
     * @param bool     $sent_to_admin Whether the email goes to the shop admin.
     * @param bool     $plain_text    Whether the email is plain text.
     */
    public function render_email($order, $sent_to_admin = false, $plain_text = false)
    {
        $points = $this->get_display_points($order);
        if (empty($points)) {
            return;
        }

        $heading = $this->get_heading($points);
        $multiple = count($points) > 1;

        if ($plain_text) {
            echo "\n" . wc_strtoupper($heading) . "\n\n";
            foreach ($points as $point) {
                echo implode("\n", $this->get_lines($point, $multiple)) . "\n\n";
            }
            return;
        }

        echo '<div class="wildrobot-order-pickup-point" style="margin-bottom:40px">';
        echo "<h2>" . esc_html($heading) . "</h2>";
        foreach ($points as $point) {
            echo '<address class="address">' .
                $this->get_html_lines($point, $multiple, "<br/>") .
                "</address>";
        }
        echo "</div>";
    }

    /**
     * Section heading, singular or plural depending on the package count.
     *
     * @param array $points Display points from get_display_points().
     * @return string
     */
    private function get_heading($points)
    {
        return count($points) > 1
            ? __("Pickup points", "wildrobot")
            : __("Pickup point", "wildrobot");
    }

    /**
     * Plain text lines for one pickup point: shipping method title (only when
     * the order has several packages), pickup point name, postcode and city.
     *
     * @param array $point       One entry from get_display_points().
     * @param bool  $with_method Whether to prefix the shipping method title.
     * @return string[] Unescaped lines.
     */
    private function get_lines($point, $with_method)
    {
        $lines = [];
        if ($with_method && $point["method"] !== "") {
            $lines[] = $point["method"];
        }
        $lines[] = $point["name"];
        if ($point["address"] !== "") {
            $lines[] = $point["address"];
        }
        return $lines;
    }

    /**
     * Escaped HTML for one pickup point, with the method title in bold.
     *
     * @param array  $point       One entry from get_display_points().
     * @param bool   $with_method Whether to prefix the shipping method title.
     * @param string $separator   Line break markup.
     * @return string
     */
    private function get_html_lines($point, $with_method, $separator)
    {
        $lines = array_map("esc_html", $this->get_lines($point, $with_method));
        if ($with_method && $point["method"] !== "") {
            $lines[0] = "<strong>" . $lines[0] . "</strong>";
        }
        return implode($separator, $lines);
    }

    /**
     * Pickup points saved on the order, ready for display.
     *
     * Reads the per-package `_wildrobot_pickup_points` array and falls back to
     * the flat `_wildrobot_pickup_point_*` keys written by older checkouts.
     * Each package index is matched to the corresponding WildRobot shipping
     * line so multi-package orders can name the method next to each point.
     *
     * @param WC_Order $order The order.
     * @return array[] Each item: name, address (postcode + city), method.
     */
    private function get_display_points($order)
    {
        if (!$order instanceof WC_Order) {
            return [];
        }

        $method_titles = [];
        foreach ($order->get_shipping_methods() as $item) {
            if ($item->get_method_id() === "wildrobot_freight") {
                $method_titles[] = $item->get_name();
            }
        }

        $points = [];
        $stored = $order->get_meta("_wildrobot_pickup_points", true);
        if (is_array($stored)) {
            $package_index = 0;
            foreach ($stored as $point) {
                if (!is_array($point) || empty($point["id"])) {
                    continue;
                }
                $points[] = $this->build_point(
                    $point,
                    $method_titles[$package_index] ?? "",
                );
                $package_index++;
            }
        }

        if (empty($points) && $order->get_meta("_wildrobot_pickup_point_id", true)) {
            $points[] = $this->build_point(
                [
                    "id" => $order->get_meta("_wildrobot_pickup_point_id", true),
                    "name" => $order->get_meta("_wildrobot_pickup_point_name", true),
                    "postcode" => $order->get_meta("_wildrobot_pickup_point_postcode", true),
                    "city" => $order->get_meta("_wildrobot_pickup_point_city", true),
                ],
                $method_titles[0] ?? "",
            );
        }

        return $points;
    }

    /**
     * Normalises one stored pickup point into display fields.
     *
     * @param array  $point  Stored pickup point (id, name, postcode, city, ...).
     * @param string $method Shipping method title for the package.
     * @return array
     */
    private function build_point($point, $method)
    {
        $name = trim((string) ($point["name"] ?? ""));
        $address = trim(
            implode(" ", array_filter([
                trim((string) ($point["postcode"] ?? "")),
                trim((string) ($point["city"] ?? "")),
            ])),
        );

        return [
            "name" => $name !== "" ? $name : (string) $point["id"],
            "address" => $address,
            "method" => (string) $method,
        ];
    }
}
