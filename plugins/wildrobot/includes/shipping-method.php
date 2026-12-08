<?php

/**
 * Wildrobot Freight Shipping Method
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

// Include the postcode validator class
require_once plugin_dir_path(dirname(__FILE__)) .
    "includes/postcode-validator.php";

/**
 * Wildrobot_Shipping_Method class.
 *
 * @class Wildrobot_Shipping_Method
 * @extends WC_Shipping_Method
 */
if (
    !class_exists("Wildrobot_Shipping_Method") &&
    class_exists("WC_Shipping_Method")
) {
    class Wildrobot_Shipping_Method extends WC_Shipping_Method
    {
        protected $carrier;
        protected $enable_pickup_points;
        protected $require_pickup_point;
        protected $not_selected_pickup_point_text;
        protected $pickup_point_type;
        protected $free_shipping_over_amount;
        protected $from_weight;
        protected $too_weight;
        protected $exclude_classes;
        protected $require_classes;
        protected $some_classes;
        protected $require_user_groups;
        protected $exclude_user_groups;
        protected $min_amount;
        protected $max_amount;
        protected $postcode_include_rules;
        protected $postcode_exclude_rules;
        protected $enable_price_estimation;
        protected $require_price_estimation;
        protected $price_source;
        protected $price_adjustment_type;
        protected $price_adjustment_value;
        protected $price_rounding;
        protected $margin_type;
        protected $margin_value;
        protected $split_weight;

        /**
         * Constructor for your shipping class
         *
         * @access public
         * @return void
         */
        public function __construct($instance_id = 0)
        {
            $this->id = "wildrobot_freight";
            $this->instance_id = absint($instance_id);
            $this->method_title = __("Wildrobot Freight", "wildrobot");
            $this->method_description = __(
                "Ship with your own carrier agreements through WildRobot: carrier price estimates, pickup points and shipping labels in one shipping method.",
                "wildrobot",
            );
            $this->supports = [
                "shipping-zones",
                "instance-settings",
                "instance-settings-modal",
            ];

            $this->init();
        }

        /**
         * Initialize settings
         *
         * @access protected
         * @return void
         */
        protected function init()
        {
            // Load the settings API
            $this->init_form_fields();
            $this->init_settings();

            // Define user-set variables
            $this->title = $this->get_option("title");
            $this->enabled = $this->get_option("enabled");
            $this->tax_status = $this->get_option("tax_status");
            $this->carrier = $this->get_option("carrier", "bring");
            $this->enable_pickup_points = $this->get_option(
                "enable_pickup_points",
                "no",
            );
            $this->require_pickup_point = $this->get_option(
                "require_pickup_point",
                "no",
            );
            $this->pickup_point_type = $this->get_option(
                "pickup_point_type",
                "all",
            );
            $this->not_selected_pickup_point_text = $this->get_option(
                "not_selected_pickup_point_text",
                __("Choose pickup point", "wildrobot"),
            );
            $this->free_shipping_over_amount = $this->get_option(
                "free_shipping_over_amount",
                0,
            );
            $this->from_weight = $this->get_option("from_weight", 0);
            $this->too_weight = $this->get_option("too_weight", 0);
            $this->exclude_classes = $this->get_option("exclude_classes", []);
            $this->require_classes = $this->get_option("require_classes", []);
            $this->some_classes = $this->get_option("some_classes", []);
            $this->min_amount = $this->get_option("min_amount", 0);
            $this->max_amount = $this->get_option("max_amount", 0);
            $this->require_user_groups = $this->get_option(
                "require_user_groups",
                [],
            );
            $this->exclude_user_groups = $this->get_option(
                "exclude_user_groups",
                [],
            );
            $this->postcode_include_rules = $this->get_option(
                "postcode_include_rules",
                "",
            );
            $this->postcode_exclude_rules = $this->get_option(
                "postcode_exclude_rules",
                "",
            );
            $this->enable_price_estimation = $this->get_option(
                "enable_price_estimation",
                "no",
            );
            $this->require_price_estimation = $this->get_option(
                "require_price_estimation",
                "no",
            );
            $this->price_source = $this->get_option(
                "price_source",
                "agreement_net",
            );
            $this->price_adjustment_type = $this->get_option(
                "price_adjustment_type",
                "fixed",
            );
            $this->price_adjustment_value = $this->get_option(
                "price_adjustment_value",
                "0",
            );
            $this->price_rounding = $this->get_option("price_rounding", "none");
            $this->margin_type = $this->get_option("margin_type", "percentage");
            $this->margin_value = $this->get_option("margin_value", "0");
            $this->split_weight = floatval($this->get_option("split_weight", 0));

            // Actions
            add_action("woocommerce_update_options_shipping_" . $this->id, [
                $this,
                "process_admin_options",
            ]);
        }

        /**
         * Calculate shipping.
         *
         * @param array $package (default: array()).
         * @return void
         */
        public function calculate_shipping($package = [])
        {
            // Resolved below: the carrier estimate when enabled and
            // available, otherwise the merchant's fixed cost / formula.
            $cost = null;
            $valid = true;

            $carrier = $this->get_option("carrier", "bring");

            // Debug logging: one compact line per calculation, never the
            // package itself (it carries the customer's address and the
            // product objects). Every line goes to the wildrobot-shipping
            // log and names the method instance.
            $debug_enabled = wildrobot_is_debug();
            $logger = wc_get_logger();
            $log_context = [
                "source" => "wildrobot-shipping",
                "method" => $this->title,
                "instance_id" => $this->instance_id,
            ];
            if ($debug_enabled) {
                $logger->debug(
                    "Calculating rate",
                    $log_context + [
                        "carrier" => $carrier,
                        "items" => $this->get_package_item_qty($package),
                        "weight" => Wildrobot_Cart_Utils::get_package_weight($package),
                        "weight_unit" => get_option("woocommerce_weight_unit"),
                        "subtotal" => Wildrobot_Cart_Utils::get_package_subtotal($package),
                        "postcode" => $package["destination"]["postcode"] ?? "",
                        "country" => $package["destination"]["country"] ?? "",
                    ],
                );
            }

            // First we do the permissive checks
            if ($this->some_classes || $this->require_user_groups) {
                $valid = false;
                $some_class_valid = true;
                $require_user_group_valid = true;
                if ($this->some_classes) {
                    $some_class_valid = false;
                    foreach ($package["contents"] as $cart_item) {
                        $_product = $cart_item["data"] ?? wc_get_product($cart_item["product_id"]);
                        if (!$_product) {
                            continue;
                        }
                        $shipping_class_id = $_product->get_shipping_class_id();
                        if (
                            !empty($shipping_class_id) &&
                            in_array($shipping_class_id, $this->some_classes)
                        ) {
                            if ($debug_enabled) {
                                $logger->debug(
                                    "Shipping class rule matched",
                                    $log_context + [
                                        "rule" => "some_classes",
                                        "product_id" => $cart_item["product_id"],
                                        "shipping_class_id" => $shipping_class_id,
                                    ],
                                );
                            }
                            $some_class_valid = true;
                        }
                    }
                }
                if ($this->require_user_groups) {
                    $require_user_group_valid = false;
                    $user = wp_get_current_user();
                    foreach (
                        $this->require_user_groups
                        as $required_user_group
                    ) {
                        if (
                            in_array($required_user_group, (array) $user->roles)
                        ) {
                            if ($debug_enabled) {
                                $logger->debug(
                                    "User group rule matched",
                                    $log_context + [
                                        "rule" => "require_user_groups",
                                        "user_id" => $user->ID,
                                        "role" => $required_user_group,
                                    ],
                                );
                            }
                            $require_user_group_valid = true;
                            break;
                        }
                    }
                }
                if ($some_class_valid && $require_user_group_valid) {
                    $valid = true;
                }
            }

            // THEN Restrictive checks
            if ($this->exclude_user_groups) {
                $user = wp_get_current_user();
                foreach ($this->exclude_user_groups as $exclude_user_group) {
                    if (in_array($exclude_user_group, (array) $user->roles)) {
                        if ($debug_enabled) {
                            $logger->debug(
                                "Hiding method: user group excluded",
                                $log_context + [
                                    "rule" => "exclude_user_groups",
                                    "user_id" => $user->ID,
                                    "role" => $exclude_user_group,
                                ],
                            );
                        }
                        $valid = false;
                    }
                }
            }

            // Check postcode restrictions
            $has_include_rules = !empty(trim($this->postcode_include_rules));
            $has_exclude_rules = !empty(trim($this->postcode_exclude_rules));

            if ($valid && ($has_include_rules || $has_exclude_rules)) {
                $customer_postcode = isset($package["destination"]["postcode"])
                    ? $package["destination"]["postcode"]
                    : "";

                $failed_postcode_rule = "";

                // Check include rules first (if any)
                if ($has_include_rules) {
                    $valid = Wildrobot_Postcode_Validator::validate(
                        $customer_postcode,
                        "include",
                        $this->postcode_include_rules,
                    );
                    if (!$valid) {
                        $failed_postcode_rule = "include";
                    }
                }

                // Check exclude rules (these take priority - if postcode is excluded, block it)
                if ($valid && $has_exclude_rules) {
                    $valid = Wildrobot_Postcode_Validator::validate(
                        $customer_postcode,
                        "exclude",
                        $this->postcode_exclude_rules,
                    );
                    if (!$valid) {
                        $failed_postcode_rule = "exclude";
                    }
                }

                if ($debug_enabled) {
                    $logger->debug(
                        $valid
                            ? "Postcode rules passed"
                            : "Hiding method: postcode rule failed",
                        $log_context + [
                            "postcode" => $customer_postcode,
                            "has_include_rules" => $has_include_rules,
                            "has_exclude_rules" => $has_exclude_rules,
                            "failed_rule" => $failed_postcode_rule,
                        ],
                    );
                }
            }

            $need_product_based_calculations =
                $this->exclude_classes || $this->require_classes;
            if ($need_product_based_calculations) {
                foreach ($package["contents"] as $cart_item) {
                    $_product = $cart_item["data"] ?? wc_get_product($cart_item["product_id"]);
                    if (!$_product) {
                        continue;
                    }
                    if ($this->exclude_classes) {
                        $shipping_class_id = $_product->get_shipping_class_id();
                        if (!empty($shipping_class_id)) {
                            if (
                                in_array(
                                    $shipping_class_id,
                                    $this->exclude_classes,
                                )
                            ) {
                                if ($debug_enabled) {
                                    $logger->debug(
                                        "Hiding method: shipping class excluded",
                                        $log_context + [
                                            "rule" => "exclude_classes",
                                            "product_id" => $cart_item["product_id"],
                                            "shipping_class_id" => $shipping_class_id,
                                        ],
                                    );
                                }
                                $valid = false;
                            }
                        }
                    }
                    if ($this->require_classes) {
                        $shipping_class_id = $_product->get_shipping_class_id();
                        if (empty($shipping_class_id)) {
                            if ($debug_enabled) {
                                $logger->debug(
                                    "Hiding method: product has no shipping class",
                                    $log_context + [
                                        "rule" => "require_classes",
                                        "product_id" => $cart_item["product_id"],
                                    ],
                                );
                            }
                            $valid = false;
                        } elseif (
                            !in_array(
                                $shipping_class_id,
                                $this->require_classes,
                            )
                        ) {
                            if ($debug_enabled) {
                                $logger->debug(
                                    "Hiding method: shipping class not in required list",
                                    $log_context + [
                                        "rule" => "require_classes",
                                        "product_id" => $cart_item["product_id"],
                                        "shipping_class_id" => $shipping_class_id,
                                    ],
                                );
                            }
                            $valid = false;
                        }
                    }
                }
            }
            // Check weight constraints if set
            if ($this->from_weight > 0 || $this->too_weight > 0) {
                // Get package weight (per-package for multi-shipment compatibility)
                $cart_weight = Wildrobot_Cart_Utils::get_package_weight($package);

                // "from weight" is inclusive, "too weight" is exclusive.
                $below_from_weight =
                    $this->from_weight > 0 && $cart_weight < $this->from_weight;
                $at_or_above_too_weight =
                    $this->too_weight > 0 && $cart_weight >= $this->too_weight;

                if ($debug_enabled) {
                    $logger->debug(
                        $below_from_weight || $at_or_above_too_weight
                            ? "Hiding method: weight outside limits"
                            : "Weight limits passed",
                        $log_context + [
                            "weight" => $cart_weight,
                            "from_weight" => $this->from_weight,
                            "too_weight" => $this->too_weight,
                            "weight_unit" => get_option("woocommerce_weight_unit"),
                        ],
                    );
                }

                if ($below_from_weight || $at_or_above_too_weight) {
                    $valid = false;
                }
            }

            // Check minimum and maximum order amount (per-package for multi-shipment compatibility)
            $total_price = Wildrobot_Cart_Utils::get_package_subtotal($package);
            if (
                $total_price < $this->min_amount ||
                (!empty($this->max_amount) && $total_price > $this->max_amount)
            ) {
                if ($debug_enabled) {
                    $logger->debug(
                        "Hiding method: order amount outside limits",
                        $log_context + [
                            "subtotal" => $total_price,
                            "min_amount" => $this->min_amount,
                            "max_amount" => $this->max_amount,
                        ],
                    );
                }
                $valid = false;
            }

            // Check Profrakt product rules (max_weight, domestic_only, etc.)
            if ($valid && strpos($carrier, "profrakt::") === 0) {
                if (!$this->check_profrakt_rules($carrier, $package)) {
                    $valid = false;
                }
            }

            // Price estimation from Profrakt
            $requires_toll_declaration = false;
            if (
                $valid &&
                $this->enable_price_estimation === "yes" &&
                strpos($carrier, "profrakt::") === 0 &&
                Wildrobot_Cart_Utils::get_package_weight($package) <= 0
            ) {
                // A 0 kg package cannot be priced: the products have no
                // weight and no default package weight is configured. Hide
                // the method rather than charge a made-up (usually free)
                // price; the merchant sees the products in WildRobot
                // settings and this log entry.
                $logger->warning(
                    "Hiding shipping method: package weight is 0. Set product weights or a default package weight in WildRobot settings.",
                    [
                        "source" => "wildrobot-shipping-pricing",
                        "method" => $this->title,
                        "instance_id" => $this->instance_id,
                        "weightless_products" => Wildrobot_Cart_Utils::get_weightless_product_names($package),
                    ],
                );
                $valid = false;
            }

            if (
                $valid &&
                $this->enable_price_estimation === "yes" &&
                strpos($carrier, "profrakt::") === 0
            ) {
                $estimate = $this->get_price_estimate($carrier, $package);
                if ($estimate) {
                    $cost = $this->apply_price_adjustments($estimate, $package);
                    $requires_toll_declaration = !empty($estimate["requiresTollDeclaration"]);
                    if ($debug_enabled) {
                        $logger->debug("Price estimate applied", [
                            "source" => "wildrobot-shipping-pricing",
                            "method" => $this->title,
                            "instance_id" => $this->instance_id,
                            "cost" => $cost,
                            "net" => $estimate["net"] ?? null,
                            "gross" => $estimate["gross"] ?? null,
                        ]);
                    }
                } elseif ($this->require_price_estimation === "yes") {
                    if ($debug_enabled) {
                        $logger->debug(
                            "Hiding method: no price estimate available (require_price_estimation=yes)",
                            [
                                "source" => "wildrobot-shipping-pricing",
                                "method" => $this->title,
                                "instance_id" => $this->instance_id,
                            ],
                        );
                    }
                    $valid = false;
                }
            }

            // Never strand the customer: a method that REQUIRES a pickup
            // point is unusable when none can be offered (backend blocked
            // or unreachable, quota exhausted, none near the postcode).
            // Hide it so the customer picks another method; the merchant
            // sees why in the WildRobot admin notice.
            if ($valid && $this->pickup_points_unavailable($carrier, $package)) {
                $valid = false;
            }

            // Fixed cost / formula ("49,50", "10*[qty]") when no estimate
            // applies. A value that cannot be evaluated must never ship
            // for free: hide the method and tell the merchant in the log.
            if ($valid && $cost === null) {
                $cost_setting = $this->get_option("cost");
                $cost = $this->evaluate_cost($cost_setting, [
                    "qty" => $this->get_package_item_qty($package),
                    "cost" => $total_price,
                ]);
                if ($cost === false) {
                    $logger->warning(
                        "Hiding shipping method: cost setting cannot be evaluated",
                        [
                            "source" => "wildrobot-shipping",
                            "method" => $this->title,
                            "instance_id" => $this->instance_id,
                            "cost" => $cost_setting,
                        ],
                    );
                    $valid = false;
                }
            }

            // Calculate price
            if ($valid) {
                if (
                    (float) $this->free_shipping_over_amount > 0 &&
                    $total_price > (float) $this->free_shipping_over_amount
                ) {
                    $cost = 0;
                }
                $coupons = WC()->cart ? WC()->cart->get_coupons() : [];
                foreach ($coupons as $coupon) {
                    if ($coupon->is_valid() && $coupon->get_free_shipping()) {
                        if ($debug_enabled) {
                            $logger->debug(
                                "Free shipping coupon applied",
                                $log_context + ["coupon" => $coupon->get_code()],
                            );
                        }
                        $cost = 0;
                    }
                }
            }

            if ($valid) {
                $rate_meta = ["carrier" => $carrier];
                // Lets the block checkout know, before it asks the server
                // for pickup points, whether this rate needs them and
                // whether the customer must choose one. Underscore-prefixed
                // so it stays hidden on the order's shipping line.
                if ($this->enable_pickup_points === "yes") {
                    $rate_meta["_wildrobot_pickup_points"] =
                        $this->require_pickup_point === "yes"
                            ? "required"
                            : "optional";
                } else {
                    $rate_meta["_wildrobot_pickup_points"] = "none";
                }
                if ($requires_toll_declaration) {
                    $rate_meta["requiresTollDeclaration"] = true;
                }
                $rate = [
                    "id" => $this->get_rate_id(),
                    "label" => $this->title,
                    "cost" => $cost,
                    "package" => $package,
                    "meta_data" => $rate_meta,
                ];

                // Register the rate
                $this->add_rate($rate);
                do_action(
                    "woocommerce_" . $this->id . "_shipping_add_rate",
                    $this,
                    $rate,
                );
            }
        }

        /**
         * Whether this method requires a pickup point that cannot be
         * offered for the package destination.
         *
         * @param string $carrier The carrier setting value.
         * @param array  $package The WooCommerce shipping package.
         * @return bool True when the method should be hidden.
         */
        private function pickup_points_unavailable($carrier, $package)
        {
            if (
                $this->enable_pickup_points !== "yes" ||
                $this->require_pickup_point !== "yes"
            ) {
                return false;
            }

            $availability = Wildrobot_Pickup_Points::availability_for_package(
                $carrier,
                $this->get_option("pickup_point_type", "all"),
                $package,
            );
            if ($availability["available"]) {
                return false;
            }

            wc_get_logger()->warning(
                "Hiding shipping method: no pickup points can be offered",
                [
                    "source" => "wildrobot-pickup-points",
                    "method" => $this->title,
                    "instance_id" => $this->instance_id,
                    "postcode" => $package["destination"]["postcode"] ?? "",
                    "code" => $availability["code"],
                    "reason" => $availability["reason"],
                ],
            );
            return true;
        }

        /**
         * Validate the Title setting: customers must see a name at checkout.
         *
         * @param string      $key   Field key.
         * @param string|null $value Raw value from the settings form.
         * @return string
         * @throws Exception When the title is blank.
         */
        public function validate_title_field($key, $value)
        {
            $title = $this->validate_text_field($key, $value);
            if ($title === "") {
                throw new Exception(
                    __(
                        "Title was not saved: enter the name customers see at checkout, e.g. Bring pickup point.",
                        "wildrobot",
                    ),
                );
            }
            return $title;
        }

        /**
         * Validate Minimum Order Amount: empty or a non-negative number,
         * not above the Maximum Order Amount saved in the same form.
         *
         * @param string      $key   Field key.
         * @param string|null $value Raw value from the settings form.
         * @return string
         * @throws Exception When the value is invalid or above the maximum.
         */
        public function validate_min_amount_field($key, $value)
        {
            $min = $this->validate_non_negative_number_field($key, $value);
            $max = $this->get_posted_number("max_amount");
            if ($min !== "" && $max > 0 && (float) $min > $max) {
                $this->throw_bound_error(
                    $key,
                    $min,
                    "max_amount",
                    $max,
                    /* translators: 1: field title, 2: rejected value, 3: other field title, 4: other field value */
                    __(
                        '%1$s "%2$s" was not saved: it must be at most %3$s (%4$s).',
                        "wildrobot",
                    ),
                );
            }
            return $min;
        }

        /**
         * Validate Maximum Order Amount: empty or a non-negative number,
         * not below the Minimum Order Amount saved in the same form.
         *
         * @param string      $key   Field key.
         * @param string|null $value Raw value from the settings form.
         * @return string
         * @throws Exception When the value is invalid or below the minimum.
         */
        public function validate_max_amount_field($key, $value)
        {
            $max = $this->validate_non_negative_number_field($key, $value);
            $min = $this->get_posted_number("min_amount");
            if ($max !== "" && (float) $max > 0 && $min > (float) $max) {
                $this->throw_bound_error(
                    $key,
                    $max,
                    "min_amount",
                    $min,
                    /* translators: 1: field title, 2: rejected value, 3: other field title, 4: other field value */
                    __(
                        '%1$s "%2$s" was not saved: it must be at least %3$s (%4$s).',
                        "wildrobot",
                    ),
                );
            }
            return $max;
        }

        /**
         * Validate Free shipping over amount: empty or a non-negative number.
         *
         * @param string      $key   Field key.
         * @param string|null $value Raw value from the settings form.
         * @return string
         * @throws Exception When the value is not a non-negative number.
         */
        public function validate_free_shipping_over_amount_field($key, $value)
        {
            return $this->validate_non_negative_number_field($key, $value);
        }

        /**
         * Validate From weight: empty or a non-negative number, and below
         * the To weight saved in the same form.
         *
         * @param string      $key   Field key.
         * @param string|null $value Raw value from the settings form.
         * @return string
         * @throws Exception When the value is invalid or not below To weight.
         */
        public function validate_from_weight_field($key, $value)
        {
            $from = $this->validate_non_negative_number_field($key, $value);
            $to = $this->get_posted_number("too_weight");
            if ($from !== "" && $to > 0 && (float) $from >= $to) {
                $this->throw_bound_error(
                    $key,
                    $from,
                    "too_weight",
                    $to,
                    /* translators: 1: field title, 2: rejected value, 3: other field title, 4: other field value */
                    __(
                        '%1$s "%2$s" was not saved: it must be lower than %3$s (%4$s).',
                        "wildrobot",
                    ),
                );
            }
            return $from;
        }

        /**
         * Validate To weight: empty or a non-negative number, and above
         * the From weight saved in the same form (To weight is exclusive,
         * so an equal or lower value would match no package at all).
         *
         * @param string      $key   Field key.
         * @param string|null $value Raw value from the settings form.
         * @return string
         * @throws Exception When the value is invalid or not above From weight.
         */
        public function validate_too_weight_field($key, $value)
        {
            $to = $this->validate_non_negative_number_field($key, $value);
            $from = $this->get_posted_number("from_weight");
            if ($to !== "" && (float) $to > 0 && $from >= (float) $to) {
                $this->throw_bound_error(
                    $key,
                    $to,
                    "from_weight",
                    $from,
                    /* translators: 1: field title, 2: rejected value, 3: other field title, 4: other field value */
                    __(
                        '%1$s "%2$s" was not saved: it must be higher than %3$s (%4$s).',
                        "wildrobot",
                    ),
                );
            }
            return $to;
        }

        /**
         * Reject a range bound that conflicts with the other bound.
         *
         * @param string $key       Field key being validated.
         * @param string $value     Its (normalised) value.
         * @param string $other_key Key of the other bound.
         * @param float  $other     Value of the other bound.
         * @param string $template  Translated message with four placeholders.
         * @return void
         * @throws Exception Always.
         */
        private function throw_bound_error($key, $value, $other_key, $other, $template)
        {
            throw new Exception(
                sprintf(
                    $template,
                    $this->get_field_title($key),
                    $value,
                    $this->get_field_title($other_key),
                    $this->format_number($other),
                ),
            );
        }

        /**
         * Another number typed in the form being saved, for cross-field
         * checks. Invalid or empty input counts as 0 (bound not set).
         *
         * @param string $key Field key.
         * @return float
         */
        private function get_posted_number($key)
        {
            $number = $this->parse_non_negative_number(
                $this->get_posted_field_value($key),
            );
            return $number === null ? 0.0 : $number;
        }

        /**
         * Validate Split weight: empty or a non-negative number.
         *
         * @param string      $key   Field key.
         * @param string|null $value Raw value from the settings form.
         * @return string
         * @throws Exception When the value is not a non-negative number.
         */
        public function validate_split_weight_field($key, $value)
        {
            return $this->validate_non_negative_number_field($key, $value);
        }

        /**
         * Validate the include postcode rules.
         *
         * @param string      $key   Field key.
         * @param string|null $value Raw value from the settings form.
         * @return string Normalised rules, one per line.
         * @throws Exception When a rule is not a postcode, range or wildcard.
         */
        public function validate_postcode_include_rules_field($key, $value)
        {
            return $this->validate_postcode_rules_field($key, $value);
        }

        /**
         * Validate the exclude postcode rules.
         *
         * @param string      $key   Field key.
         * @param string|null $value Raw value from the settings form.
         * @return string Normalised rules, one per line.
         * @throws Exception When a rule is not a postcode, range or wildcard.
         */
        public function validate_postcode_exclude_rules_field($key, $value)
        {
            return $this->validate_postcode_rules_field($key, $value);
        }

        /**
         * Validate an amount or weight setting: empty, or a number >= 0 in
         * any decimal notation ("49.50", "49,50", "5 000"). Returns the
         * normalised number as WooCommerce's own price fields do.
         *
         * @param string      $key   Field key.
         * @param string|null $value Raw value from the settings form.
         * @return string "" or the normalised number.
         * @throws Exception When the value is not a non-negative number.
         */
        private function validate_non_negative_number_field($key, $value)
        {
            $raw = trim(wp_unslash((string) $value));
            if ($raw === "") {
                return "";
            }
            $number = $this->parse_non_negative_number($raw);
            if ($number === null) {
                throw new Exception(
                    sprintf(
                        /* translators: 1: field title, 2: rejected value */
                        __(
                            '%1$s "%2$s" was not saved: enter 0 or a positive number, e.g. 100 or 49,50.',
                            "wildrobot",
                        ),
                        $this->get_field_title($key),
                        $raw,
                    ),
                );
            }
            return $this->format_number($number);
        }

        /**
         * Parse a non-negative number typed by the merchant.
         *
         * Accepts "." or "," as decimal separator and ignores spaces used
         * as thousand separators. Letters, negative values and anything
         * else return null.
         *
         * @param string|null $raw The typed value.
         * @return float|null The number, or null when it is not one.
         */
        private function parse_non_negative_number($raw)
        {
            $normalised = str_replace(
                [" ", "\u{00A0}", ","],
                ["", "", "."],
                trim((string) $raw),
            );
            if (!preg_match('/^\d+(\.\d+)?$/', $normalised)) {
                return null;
            }
            return (float) $normalised;
        }

        /**
         * Format a number for storage without trailing zeros ("49.5", "100").
         *
         * @param float $number The number.
         * @return string
         */
        private function format_number($number)
        {
            return rtrim(rtrim(number_format($number, 6, ".", ""), "0"), ".");
        }

        /**
         * Validate a postcode rules textarea.
         *
         * Each rule must be a postcode (1234, SE-12345), a numeric range
         * (1000-2000, low to high) or a wildcard (12*). Blank entries are
         * dropped and the rules are stored one per line.
         *
         * @param string      $key   Field key.
         * @param string|null $value Raw value from the settings form.
         * @return string Normalised rules, one per line.
         * @throws Exception When a rule is not a postcode, range or wildcard.
         */
        private function validate_postcode_rules_field($key, $value)
        {
            $rules = Wildrobot_Postcode_Validator::parse_rules(
                wp_unslash((string) $value),
            );
            $clean = [];
            $invalid = [];
            foreach ($rules as $rule) {
                if (preg_match('/^(\d+)\s*-\s*(\d+)$/', $rule, $m)) {
                    if ((int) $m[1] > (int) $m[2]) {
                        $invalid[] = $rule;
                        continue;
                    }
                    $clean[] = $m[1] . "-" . $m[2];
                    continue;
                }
                if (
                    !preg_match('/^[A-Za-z0-9 *-]+$/', $rule) ||
                    !preg_match('/\d/', $rule)
                ) {
                    $invalid[] = $rule;
                    continue;
                }
                $clean[] = $rule;
            }
            if ($invalid) {
                throw new Exception(
                    sprintf(
                        /* translators: 1: field title, 2: the rejected rules */
                        __(
                            '%1$s was not saved: check "%2$s". Each rule must be a postcode (1234), a range from low to high (1000-2000) or a wildcard (12*), one per line or comma-separated.',
                            "wildrobot",
                        ),
                        $this->get_field_title($key),
                        implode('", "', $invalid),
                    ),
                );
            }
            return implode("\n", $clean);
        }

        /**
         * Raw value of another field in the form being saved.
         *
         * @param string $key Field key.
         * @return string
         */
        private function get_posted_field_value($key)
        {
            $post_data = $this->get_post_data();
            $field_key = $this->get_field_key($key);
            return isset($post_data[$field_key])
                ? wp_unslash((string) $post_data[$field_key])
                : "";
        }

        /**
         * Title of a form field, for error messages.
         *
         * @param string $key Field key.
         * @return string
         */
        private function get_field_title($key)
        {
            $fields = $this->get_instance_form_fields();
            return isset($fields[$key]["title"]) ? $fields[$key]["title"] : $key;
        }

        /**
         * Init form fields.
         */
        public function init_form_fields()
        {
            $weight_unit = get_option("woocommerce_weight_unit");
            $shipping_classes = WC()->shipping()->get_shipping_classes();
            $user_roles = [];
            if (function_exists("get_editable_roles")) {
                foreach (get_editable_roles() as $role_key => $role) {
                    $user_roles[$role_key] = $role["name"];
                }
            }
            $shipping_classes_options = [];
            foreach ($shipping_classes as $shipping_class) {
                $shipping_classes_options[$shipping_class->term_id] =
                    $shipping_class->name;
            }
            $options = [
                "title" => [
                    "title" => __("Title", "wildrobot"),
                    "type" => "text",
                    "description" => __(
                        "This controls the title which the user sees during checkout.",
                        "wildrobot",
                    ),
                    "default" => __("Wildrobot Freight", "wildrobot"),
                    "desc_tip" => true,
                ],
            ];

            $options = array_merge($options, [
                "prices" => [
                    "title" => __("Pricing", "wildrobot"),
                    "type" => "title",
                    "desc_tip" => true,
                ],
                "tax_status" => [
                    "title" => __("Tax Status", "wildrobot"),
                    "type" => "select",
                    "description" => __(
                        "Set whether or not the shipping cost is taxable.",
                        "wildrobot",
                    ),
                    "default" => "taxable",
                    "options" => [
                        "taxable" => __("Taxable", "wildrobot"),
                        "none" => __("None", "wildrobot"),
                    ],
                    "desc_tip" => true,
                ],
                "cost" => [
                    "title" => __("Cost", "wildrobot"),
                    "type" => "text",
                    "description" => __(
                        "Enter a cost (excl. tax), e.g. 49.50 or 49,50, or a formula. Use [qty] for the number of items and [cost] for the order subtotal, e.g. 10*[qty].",
                        "wildrobot",
                    ),
                    "default" => "0",
                    "desc_tip" => true,
                    "sanitize_callback" => [$this, "sanitize_cost"],
                ],
                "min_amount" => [
                    "title" => __("Minimum Order Amount", "wildrobot"),
                    "type" => "price",
                    "description" => __(
                        "Minimum order amount for this shipping method to be available at checkout. Based on subtotal (ie. excluding discounts)",
                        "wildrobot",
                    ),
                    "default" => "0",
                    "desc_tip" => true,
                    "placeholder" => "0",
                ],
                "max_amount" => [
                    "title" => __("Maximum Order Amount", "wildrobot"),
                    "type" => "price",
                    "description" => __(
                        "Maximum order amount for this shipping method to be available at checkout. Based on subtotal (ie. excluding discounts)",
                        "wildrobot",
                    ),
                    "default" => "0",
                    "desc_tip" => true,
                ],
                "free_shipping_over_amount" => [
                    "title" => __("Free shipping over amount", "wildrobot"),
                    "type" => "price",
                    "description" => __(
                        "Free shipping over amount for this shipping method to be available at checkout. Based on subtotal (ie. excluding discounts)",
                        "wildrobot",
                    ),
                    "default" => "0",
                    "desc_tip" => true,
                ],
            ]);

            $options = array_merge($options, [
                "price_estimation_heading" => [
                    "title" => __("Price Estimation", "wildrobot"),
                    "type" => "title",
                    "description" => __(
                        "Estimate shipping cost based on carrier pricing. When enabled, the estimated price from the carrier will be used instead of the fixed cost above.",
                        "wildrobot",
                    ),
                ],
                "enable_price_estimation" => [
                    "title" => __("Enable Price Estimation", "wildrobot"),
                    "type" => "checkbox",
                    "description" => __(
                        "Use carrier price estimates for shipping cost.",
                        "wildrobot",
                    ),
                    "default" => "no",
                    "desc_tip" => true,
                ],
                "require_price_estimation" => [
                    "title" => __("Require Estimate", "wildrobot"),
                    "type" => "checkbox",
                    "description" => __(
                        "Hide this shipping method if no price estimate is available from the carrier.",
                        "wildrobot",
                    ),
                    "default" => "no",
                    "desc_tip" => true,
                ],
                "price_source" => [
                    "title" => __("Price Source", "wildrobot"),
                    "type" => "select",
                    "description" => __(
                        "Which carrier price the estimate starts from. Agreement price (net) is what your carrier agreement charges you, including surcharges. List price (gross) is the carrier's standard price before your agreement discount.",
                        "wildrobot",
                    ),
                    "default" => "agreement_net",
                    "options" => [
                        "agreement_net" => __(
                            "Agreement price (net)",
                            "wildrobot",
                        ),
                        "list_gross" => __("List price (gross)", "wildrobot"),
                    ],
                    "desc_tip" => true,
                ],
                "price_adjustment_type" => [
                    "title" => __("Price Adjustment Type", "wildrobot"),
                    "type" => "select",
                    "description" => __(
                        "How to adjust the estimated price from the carrier.",
                        "wildrobot",
                    ),
                    "default" => "fixed",
                    "options" => [
                        "fixed" => __("Fixed amount", "wildrobot"),
                        "percentage" => __("Percentage", "wildrobot"),
                    ],
                    "desc_tip" => true,
                ],
                "price_adjustment_value" => [
                    "title" => __("Price Adjustment Value", "wildrobot"),
                    "type" => "decimal",
                    "description" => __(
                        "Amount to add to the carrier freight price. Use negative values to subtract. For percentage, enter e.g. 10 for 10%. This adjustment applies to the freight price only, not product costs.",
                        "wildrobot",
                    ),
                    "default" => "0",
                    "desc_tip" => true,
                    "placeholder" => "0",
                ],
                "price_rounding" => [
                    "title" => __("Price Rounding", "wildrobot"),
                    "type" => "select",
                    "description" => __(
                        "How to round the final shipping price.",
                        "wildrobot",
                    ),
                    "default" => "none",
                    "options" => [
                        "none" => __("No rounding", "wildrobot"),
                        "nearest" => __(
                            "Round to nearest whole number",
                            "wildrobot",
                        ),
                        "nearest_ten" => __(
                            "Round to nearest ten",
                            "wildrobot",
                        ),
                        "nearest_nine" => __(
                            "Round to nearest nine (e.g. 49, 59, 99)",
                            "wildrobot",
                        ),
                    ],
                    "desc_tip" => true,
                ],
                "margin_type" => [
                    "title" => __("Margin Type", "wildrobot"),
                    "type" => "select",
                    "description" => __(
                        "Ensures a target margin on the entire order. Calculates: (product cost + freight cost + margin) - order subtotal = shipping price. Only applies when every product in the cart has a cost price set.",
                        "wildrobot",
                    ),
                    "default" => "percentage",
                    "options" => [
                        "fixed" => __("Fixed amount", "wildrobot"),
                        "percentage" => __("Percentage", "wildrobot"),
                    ],
                    "desc_tip" => true,
                ],
                "margin_value" => [
                    "title" => __("Margin Value", "wildrobot"),
                    "type" => "decimal",
                    "description" => __(
                        "Target margin on the total order cost (product cost + freight). For percentage, enter e.g. 15 for 15%. The shipping price is adjusted so the order meets this margin. Set to 0 to disable.",
                        "wildrobot",
                    ),
                    "default" => "0",
                    "desc_tip" => true,
                    "placeholder" => "0",
                ],
            ]);

            $options = array_merge($options, [
                "pickup_points" => [
                    "title" => __("Pickup Points", "wildrobot"),
                    "type" => "title",
                    "desc_tip" => true,
                ],
                "carrier" => [
                    "title" => __("Carrier", "wildrobot"),
                    "type" => "select",
                    "description" => __(
                        "Select the shipping carrier to use.",
                        "wildrobot",
                    ),
                    "default" => "bring",
                    "options" => $this->get_carrier_options(),
                    "desc_tip" => true,
                ],
                "enable_pickup_points" => [
                    "title" => __("Pickup Points", "wildrobot"),
                    "label" => __("Enable pickup points", "wildrobot"),
                    "type" => "checkbox",
                    "description" => __(
                        "Allow customers to choose pickup points for their shipments.",
                        "wildrobot",
                    ),
                    "default" => "yes",
                    "desc_tip" => true,
                ],
                "not_selected_pickup_point_text" => [
                    "title" => __(
                        "Not selected pickup point text",
                        "wildrobot",
                    ),
                    "type" => "text",
                    "description" => __(
                        "Text to display if no pickup point is selected.",
                        "wildrobot",
                    ),
                    "default" => "Choose pickup point",
                    "desc_tip" => true,
                ],
                "require_pickup_point" => [
                    "title" => __("Require pickup point", "wildrobot"),
                    "type" => "checkbox",
                    "description" => __(
                        "Require customers to choose a pickup point in checkout. If not picked, a woocommerce notice will be triggered. Make sure your Theme displays this notice correctly.",
                        "wildrobot",
                    ),
                    "default" => "no",
                    "desc_tip" => true,
                ],
                "pickup_point_type" => [
                    "title" => __("Pickup Point Type", "wildrobot"),
                    "type" => "select",
                    "description" => __(
                        "Select the type of pickup point to use.",
                        "wildrobot",
                    ),
                    "default" => "all",
                    "desc_tip" => true,
                    "options" => [
                        "all" => __("All", "wildrobot"),
                        "manned" => __(
                            "Manned (e.g. Post in Stores)",
                            "wildrobot",
                        ),
                        "unmanned" => __(
                            "Unmanned (e.g. Post Boxes)",
                            "wildrobot",
                        ),
                    ],
                ],
            ]);

            $options = array_merge($options, [
                "weight_based_pricing" => [
                    "title" => __("Weight restriction", "wildrobot"),
                    "type" => "title",
                    "description" => __(
                        "Only offer this shipping method when the package weight is within these limits. Leave both at 0 to offer it for any weight.",
                        "wildrobot",
                    ),
                ],
                "from_weight" => [
                    "title" => sprintf(
                        /* translators: %s: weight unit, e.g. kg */
                        __("From weight (%s)", "wildrobot"),
                        $weight_unit,
                    ),
                    "type" => "number",
                    "custom_attributes" => ["min" => "0", "step" => "any"],
                    "placeholder" => "",
                    "description" => sprintf(
                        /* translators: 1: weight unit, e.g. kg (twice) */
                        __(
                            'Lowest package weight this method is offered for. The limit is inclusive: with 1 %1$s here, a package weighing exactly 1 %1$s still gets this method. Leave at 0 for no lower limit.',
                            "wildrobot",
                        ),
                        $weight_unit,
                    ),
                    "default" => "0",
                    "desc_tip" => true,
                ],
                "too_weight" => [
                    "title" => sprintf(
                        /* translators: %s: weight unit, e.g. kg */
                        __("To weight (%s)", "wildrobot"),
                        $weight_unit,
                    ),
                    "type" => "number",
                    "custom_attributes" => ["min" => "0", "step" => "any"],
                    "placeholder" => "",
                    "description" => sprintf(
                        /* translators: 1: weight unit, e.g. kg (twice) */
                        __(
                            'Package weight at which this method is no longer offered. The limit is exclusive: with 2 %1$s here, packages weighing less than 2 %1$s get this method. Leave at 0 for no upper limit.',
                            "wildrobot",
                        ),
                        $weight_unit,
                    ),
                    "default" => "0",
                    "desc_tip" => true,
                ],
                "package_splitting" => [
                    "title" => __("Package splitting", "wildrobot"),
                    "type" => "title",
                ],
                "split_weight" => [
                    "title" => sprintf(
                        /* translators: %s: weight unit, e.g. kg */
                        __("Split weight (%s)", "wildrobot"),
                        $weight_unit,
                    ),
                    "type" => "number",
                    "custom_attributes" => ["min" => "0", "step" => "any"],
                    "placeholder" => "",
                    "description" => sprintf(
                        /* translators: %s: weight unit, e.g. kg */
                        __(
                            "Split the shipment into several packages when the order weighs more than this. Each package weighs at most this many %s. Leave at 0 to send everything as one package.",
                            "wildrobot",
                        ),
                        $weight_unit,
                    ),
                    "default" => "0",
                    "desc_tip" => true,
                ],
            ]);

            $options = array_merge(
                $options,
                $this->get_shipping_class_form_fields($shipping_classes_options),
            );

            $options = array_merge($options, [
                "title_user_groups" => [
                    "title" => __(
                        "Show shipping method based on customer user group",
                        "wildrobot",
                    ),
                    "type" => "title",
                    "desc_tip" => true,
                ],
                "require_user_groups" => [
                    "title" => __("Require user group", "wildrobot"),
                    "type" => "multiselect",
                    "description" => __(
                        "If you select user groups here, the shipping method will only be visible if the customer has one of these user groups. To remove the mark, hold down CTRL (Windows/Linux) / Command (MacOS) and click with the mouse.",
                        "wildrobot",
                    ),
                    "class" => "wc-enhanced-select",
                    "custom_attributes" => [
                        "data-placeholder" => __(
                            "Any customer (no user group required)",
                            "wildrobot",
                        ),
                    ],
                    "default" => [],
                    "options" => $user_roles,
                    "desc_tip" => true,
                ],
                "exclude_user_groups" => [
                    "title" => __("Exclude user groups", "wildrobot"),
                    "type" => "multiselect",
                    "description" => __(
                        "If you select user groups here, the shipping method will only be visible if the customer does not have one of these user groups. To remove the mark, hold down CTRL (Windows/Linux) / Command (MacOS) and click with the mouse.",
                        "wildrobot",
                    ),
                    "class" => "wc-enhanced-select",
                    "custom_attributes" => [
                        "data-placeholder" => __(
                            "No user group excluded",
                            "wildrobot",
                        ),
                    ],
                    "default" => [],
                    "options" => $user_roles,
                    "desc_tip" => true,
                ],
            ]);

            // Add postcode restrictions (free feature)
            $options = array_merge($options, [
                "postcode_restrictions_title" => [
                    "title" => __("Postcode Restrictions", "wildrobot"),
                    "type" => "title",
                    "description" => __(
                        "Control which postcodes this shipping method is available for. Leave both fields empty to allow all postcodes.",
                        "wildrobot",
                    ),
                ],
                "postcode_include_rules" => [
                    "title" => __("Include Only These Postcodes", "wildrobot"),
                    "type" => "textarea",
                    "description" => __(
                        "If filled, shipping will ONLY be available for these postcodes. One per line or comma-separated. Supports: individual (1234), ranges (1000-2000), wildcards (12*).",
                        "wildrobot",
                    ),
                    "default" => "",
                    "css" => "width:400px; height:150px;",
                    "desc_tip" => true,
                    "placeholder" => "1234\n1000-2000\n12*\n5678,9012",
                ],
                "postcode_exclude_rules" => [
                    "title" => __("Exclude These Postcodes", "wildrobot"),
                    "type" => "textarea",
                    "description" => __(
                        "Shipping will NOT be available for these postcodes. One per line or comma-separated. Supports: individual (1234), ranges (1000-2000), wildcards (12*). Note: Exclude rules take priority over include rules.",
                        "wildrobot",
                    ),
                    "default" => "",
                    "css" => "width:400px; height:150px;",
                    "desc_tip" => true,
                    "placeholder" => "1234\n3000-4000\n99*\n5678,9012",
                ],
            ]);

            $this->instance_form_fields = array_merge(
                $this->instance_form_fields,
                $options,
            );
        }

        /**
         * Form fields for the "show by shipping class" section.
         *
         * With no shipping classes in the shop the three multiselects would
         * render as empty boxes, so the section then shows only a hint that
         * links to WooCommerce > Settings > Shipping > Classes.
         *
         * @param array $shipping_classes_options term_id => name of every shipping class.
         * @return array Form fields keyed by setting id.
         */
        private function get_shipping_class_form_fields(
            $shipping_classes_options
        ) {
            $section = [
                "title" => __(
                    "Show shipping method based on product shipping class",
                    "wildrobot",
                ),
                "type" => "title",
            ];

            if (empty($shipping_classes_options)) {
                $classes_url = admin_url(
                    "admin.php?page=wc-settings&tab=shipping&section=classes",
                );
                $section["description"] = sprintf(
                    /* translators: 1: opening link tag to WooCommerce > Settings > Shipping > Classes, 2: closing link tag */
                    __(
                        "Shipping classes let you show or hide this method depending on the products in the cart. This shop has no shipping classes yet. Create them under %1\$sWooCommerce > Settings > Shipping > Classes%2\$s, assign them to products, then come back here to use them.",
                        "wildrobot",
                    ),
                    '<a href="' .
                        esc_url($classes_url) .
                        '" target="_blank" rel="noopener">',
                    "</a>",
                );

                return ["title_conditional_shipping" => $section];
            }

            $select_hint = __(
                "To remove the mark, hold down CTRL (Windows/Linux) / Command (MacOS) and click with the mouse.",
                "wildrobot",
            );

            return [
                "title_conditional_shipping" => $section,
                "exclude_classes" => [
                    "title" => __("Exclude shipping classes", "wildrobot"),
                    "type" => "multiselect",
                    "description" =>
                        __(
                            "If you select shipping classes here, the shipping method will be removed from the cart and checkout if any of the products have one of these classes.",
                            "wildrobot",
                        ) .
                        " " .
                        $select_hint,
                    "class" => "wc-enhanced-select",
                    "custom_attributes" => [
                        "data-placeholder" => __(
                            "No shipping class excluded",
                            "wildrobot",
                        ),
                    ],
                    "default" => [],
                    "options" => $shipping_classes_options,
                    "desc_tip" => true,
                ],
                "require_classes" => [
                    "title" => __("Require shipping classes", "wildrobot"),
                    "type" => "multiselect",
                    "description" =>
                        __(
                            "If you select shipping classes here, the shipping method will only be visible if all products in the cart have one of these classes.",
                            "wildrobot",
                        ) .
                        " " .
                        $select_hint,
                    "class" => "wc-enhanced-select",
                    "custom_attributes" => [
                        "data-placeholder" => __(
                            "Any product (no shipping class required)",
                            "wildrobot",
                        ),
                    ],
                    "default" => [],
                    "options" => $shipping_classes_options,
                    "desc_tip" => true,
                ],
                "some_classes" => [
                    "title" => __("Some shipping classes", "wildrobot"),
                    "type" => "multiselect",
                    "description" =>
                        __(
                            "If you select shipping classes here, the shipping method will only be visible if at least one product in the cart has one of these classes.",
                            "wildrobot",
                        ) .
                        " " .
                        $select_hint,
                    "class" => "wc-enhanced-select",
                    "custom_attributes" => [
                        "data-placeholder" => __(
                            "Any product (no shipping class required)",
                            "wildrobot",
                        ),
                    ],
                    "default" => [],
                    "options" => $shipping_classes_options,
                    "desc_tip" => true,
                ],
            ];
        }

        /**
         * Validate the Cost setting before it is saved.
         *
         * Accepts a number in any decimal notation ("49.50", "49,50") or a
         * formula using [qty] and [cost]. Anything that cannot be evaluated
         * is rejected with an admin error so the previous value is kept.
         *
         * @param string|null $value Raw value from the settings form.
         * @return string The trimmed value to store.
         * @throws Exception When the value cannot be evaluated.
         */
        public function sanitize_cost($value)
        {
            $value = is_null($value) ? "" : $value;
            $value = wp_kses_post(wp_unslash($value));
            $value = trim(
                str_replace(
                    [
                        get_woocommerce_currency_symbol(),
                        html_entity_decode(get_woocommerce_currency_symbol()),
                    ],
                    "",
                    $value,
                ),
            );

            $dummy_cost = $this->evaluate_cost($value, ["qty" => 1, "cost" => 1]);
            if ($dummy_cost === false) {
                throw new Exception(
                    sprintf(
                        /* translators: %s: the rejected Cost value */
                        __(
                            'Cost "%s" was not saved: enter a number, e.g. 49.50 or 49,50, or a formula using [qty] and [cost], e.g. 10*[qty].',
                            "wildrobot",
                        ),
                        $value,
                    ),
                );
            }

            return $value;
        }

        /**
         * Evaluate the Cost setting for a package.
         *
         * Mirrors WooCommerce's Flat Rate: [qty] and [cost] are expanded,
         * any decimal separator is accepted and the expression is evaluated
         * with WC_Eval_Math.
         *
         * @param string $sum  The cost setting ("49,50", "10*[qty]", ...).
         * @param array  $args Values for the placeholders: 'qty' and 'cost'.
         * @return float|false The cost, or false when the value is invalid.
         */
        private function evaluate_cost($sum, $args)
        {
            include_once WC()->plugin_path() .
                "/includes/libraries/class-wc-eval-math.php";

            $locale = localeconv();
            $decimals = [
                wc_get_price_decimal_separator(),
                $locale["decimal_point"],
                $locale["mon_decimal_point"],
                ",",
            ];

            $sum = str_replace(
                ["[qty]", "[cost]"],
                [$args["qty"], $args["cost"]],
                (string) $sum,
            );

            // Remove whitespace and normalise the decimal separator.
            $sum = preg_replace('/\s+/', "", $sum);
            $sum = str_replace($decimals, ".", $sum);

            // Trim operators that cannot start or end an expression.
            $sum = rtrim(ltrim($sum, "\t\n\r\0\x0B+*/"), "\t\n\r\0\x0B+-*/");

            if ($sum === "") {
                return 0.0;
            }

            $result = WC_Eval_Math::evaluate($sum);
            return $result === false ? false : (float) $result;
        }

        /**
         * Number of shippable items in a package (the [qty] placeholder).
         *
         * @param array $package The WooCommerce shipping package.
         * @return int
         */
        private function get_package_item_qty($package)
        {
            $qty = 0;
            foreach ($package["contents"] ?? [] as $item) {
                $product = $item["data"] ?? null;
                $quantity = (int) ($item["quantity"] ?? 0);
                if ($quantity > 0 && $product && $product->needs_shipping()) {
                    $qty += $quantity;
                }
            }
            return $qty;
        }

        /**
         * Get a price estimate from Profrakt via the WildRobot backend.
         *
         * Cached and batched with the other WildRobot methods of the zone,
         * see Wildrobot_Price_Estimates.
         *
         * @param string $carrier The carrier setting value (e.g. "profrakt::bring2__bring2_parcel_pickup_point").
         * @param array  $package The WooCommerce shipping package.
         * @return array|null The matching estimation array or null on failure.
         */
        private function get_price_estimate($carrier, $package)
        {
            return Wildrobot_Price_Estimates::get(
                $carrier,
                $package,
                $this->split_weight,
                $this->instance_id,
            );
        }

        /**
         * Apply price adjustments to a normalized carrier estimation.
         *
         * Applies: price source selection, adjustment (fixed/percentage),
         * margin calculation, and rounding.
         *
         * @param array $estimation Normalized estimation with 'net', 'gross', and 'raw' keys.
         * @param array $package    The WooCommerce shipping package.
         * @return float The adjusted price.
         */
        private function apply_price_adjustments($estimation, $package)
        {
            $logger = wc_get_logger();
            $debug_enabled = wildrobot_is_debug();

            // Pick base price from price_source setting
            $price =
                $this->price_source === "list_gross"
                    ? $estimation["gross"]
                    : $estimation["net"];

            if ($debug_enabled) {
                $logger->debug("Price estimation base price", [
                    "source" => "wildrobot-shipping-pricing",
                    "price_source" => $this->price_source,
                    "base_price" => $price,
                ]);
            }

            // Apply price adjustment
            $adjustment_value = floatval($this->price_adjustment_value);
            if ($adjustment_value != 0) {
                $price_before = $price;
                if ($this->price_adjustment_type === "percentage") {
                    $price += $price * ($adjustment_value / 100);
                } else {
                    $price += $adjustment_value;
                }
                if ($debug_enabled) {
                    $logger->debug("Price adjustment applied", [
                        "source" => "wildrobot-shipping-pricing",
                        "type" => $this->price_adjustment_type,
                        "value" => $adjustment_value,
                        "price_before" => $price_before,
                        "price_after" => $price,
                    ]);
                }
            }

            // Apply margin: product cost + freight + margin = target total
            // Shipping price = target total - order subtotal
            $margin_value = floatval($this->margin_value);
            if ($margin_value > 0) {
                $price_before = $price;
                $product_costs = 0;
                $all_products_have_cost = true;

                foreach ($package["contents"] as $item) {
                    $cost_price = Wildrobot_Product_Cost_Price::get_cost_price(
                        $item["product_id"],
                    );
                    if ($cost_price === null) {
                        $all_products_have_cost = false;
                        break;
                    }
                    $product_costs += $cost_price * $item["quantity"];
                }

                if ($all_products_have_cost) {
                    $total_cost = $product_costs + $price;
                    if ($this->margin_type === "percentage") {
                        $target_total = $total_cost * (1 + $margin_value / 100);
                    } else {
                        $target_total = $total_cost + $margin_value;
                    }
                    $order_subtotal = Wildrobot_Cart_Utils::get_package_subtotal($package);
                    $price = max(0, $target_total - $order_subtotal);
                    if ($debug_enabled) {
                        $logger->debug("Margin applied", [
                            "source" => "wildrobot-shipping-pricing",
                            "margin_type" => $this->margin_type,
                            "margin_value" => $margin_value,
                            "product_costs" => $product_costs,
                            "freight_cost" => $price_before,
                            "total_cost" => $total_cost,
                            "target_total" => $target_total,
                            "order_subtotal" => $order_subtotal,
                            "shipping_price" => $price,
                        ]);
                    }
                } elseif ($debug_enabled) {
                    $logger->debug(
                        "Margin skipped, not all products have cost price",
                        [
                            "source" => "wildrobot-shipping-pricing",
                        ],
                    );
                }
            }

            // Apply rounding
            $price_before_rounding = $price;
            switch ($this->price_rounding) {
                case "nearest":
                    $price = round($price);
                    break;
                case "nearest_ten":
                    $price = round($price / 10) * 10;
                    break;
                case "nearest_nine":
                    $price = floor($price / 10) * 10 + 9;
                    break;
            }
            if ($debug_enabled && $this->price_rounding !== "none") {
                $logger->debug("Price rounding applied", [
                    "source" => "wildrobot-shipping-pricing",
                    "rounding" => $this->price_rounding,
                    "price_before" => $price_before_rounding,
                    "price_after" => $price,
                ]);
            }

            return max(0, $price);
        }

        /**
         * Check Profrakt product rules against the current cart.
         *
         * Validates carrier agreement rules (max_weight, domestic_only, etc.)
         * to determine if this shipping method should be available.
         *
         * @param string $carrier The carrier setting value (e.g. "profrakt::bring2__bring2_parcel_pickup_point").
         * @param array  $package The WooCommerce shipping package.
         * @return bool True if all rules pass, false if any rule is violated.
         */
        private function check_profrakt_rules($carrier, $package)
        {
            $logger = wc_get_logger();
            $debug_enabled = wildrobot_is_debug();

            // Parse carrier string: "profrakt::carrier_id__product_id"
            $profrakt_part = substr($carrier, strlen("profrakt::"));
            $parts = explode("__", $profrakt_part, 2);
            if (count($parts) !== 2) {
                return true;
            }

            $carrier_id = $parts[0];
            $product_id = $parts[1];

            // Find the product in stored agreements
            $agreements = wildrobot_get_option("profrakt_agreements", []);
            $product_rules = null;
            foreach ($agreements as $agreement) {
                if (
                    ($agreement["carrier"]["identifier"] ?? "") === $carrier_id
                ) {
                    foreach ($agreement["products"] ?? [] as $product) {
                        if (
                            ($product["identifier"] ?? "") === $product_id
                        ) {
                            $product_rules = $product["rules"] ?? [];
                            break 2;
                        }
                    }
                }
            }

            if (empty($product_rules)) {
                return true;
            }

            // Build a map of identifier => value for easy lookup
            $rules = [];
            foreach ($product_rules as $rule) {
                if (isset($rule["identifier"]) && $rule["value"] !== null) {
                    $rules[$rule["identifier"]] = $rule["value"];
                }
            }

            if ($debug_enabled) {
                $logger->debug("Checking Profrakt product rules", [
                    "source" => "wildrobot-shipping",
                    "carrier_id" => $carrier_id,
                    "product_id" => $product_id,
                    "rules" => $rules,
                ]);
            }

            // Check max_weight (per-package weight, default weight applied
            // to weightless items)
            if (!empty($rules["max_weight"])) {
                $max_weight = floatval($rules["max_weight"]);
                $cart_weight = Wildrobot_Cart_Utils::get_package_weight($package);
                if ($cart_weight > $max_weight) {
                    if ($debug_enabled) {
                        $logger->info(
                            "Profrakt rule violated: max_weight",
                            [
                                "source" => "wildrobot-shipping",
                                "max_weight" => $max_weight,
                                "cart_weight" => $cart_weight,
                            ],
                        );
                    }
                    return false;
                }
            }

            // Check domestic_only
            if (($rules["domestic_only"] ?? "") === "true") {
                $shop_country = WC()->countries->get_base_country();
                $destination_country =
                    $package["destination"]["country"] ?? "";
                if (
                    !empty($destination_country) &&
                    $destination_country !== $shop_country
                ) {
                    if ($debug_enabled) {
                        $logger->info(
                            "Profrakt rule violated: domestic_only",
                            [
                                "source" => "wildrobot-shipping",
                                "shop_country" => $shop_country,
                                "destination_country" =>
                                    $destination_country,
                            ],
                        );
                    }
                    return false;
                }
            }

            // Check abroad_only
            if (($rules["abroad_only"] ?? "") === "true") {
                $shop_country = WC()->countries->get_base_country();
                $destination_country =
                    $package["destination"]["country"] ?? "";
                if (
                    !empty($destination_country) &&
                    $destination_country === $shop_country
                ) {
                    if ($debug_enabled) {
                        $logger->info(
                            "Profrakt rule violated: abroad_only",
                            [
                                "source" => "wildrobot-shipping",
                                "shop_country" => $shop_country,
                                "destination_country" =>
                                    $destination_country,
                            ],
                        );
                    }
                    return false;
                }
            }

            // Check per-item dimension rules against products in cart
            $dimension_rules = [
                "max_height" => "height",
                "max_length" => "length",
                "max_width" => "width",
            ];

            foreach ($dimension_rules as $rule_id => $dimension) {
                if (empty($rules[$rule_id])) {
                    continue;
                }
                $max_value = floatval($rules[$rule_id]);

                foreach ($package["contents"] as $cart_item) {
                    $_product =
                        $cart_item["data"] ??
                        wc_get_product($cart_item["product_id"]);
                    if (!$_product) {
                        continue;
                    }
                    $getter = "get_" . $dimension;
                    $item_value = floatval($_product->$getter());
                    if ($item_value > 0 && $item_value > $max_value) {
                        if ($debug_enabled) {
                            $logger->info(
                                "Profrakt rule violated: " . $rule_id,
                                [
                                    "source" => "wildrobot-shipping",
                                    "rule" => $rule_id,
                                    "max" => $max_value,
                                    "product_id" =>
                                        $cart_item["product_id"],
                                    "product_value" => $item_value,
                                ],
                            );
                        }
                        return false;
                    }
                }
            }

            return true;
        }

        /**
         * Get carrier options for the pickup points dropdown.
         * Includes Profrakt products inline as "Profrakt - Carrier — Product".
         *
         * @return array
         */
        private function get_carrier_options(): array
        {
            $options = [
                "bring" => __("Bring", "wildrobot"),
                "postnord" => __("Postnord", "wildrobot"),
            ];

            if (!wildrobot_has_profrakt_api_key()) {
                return $options;
            }

            $agreements = wildrobot_get_option("profrakt_agreements", []);
            foreach ($agreements as $agreement) {
                $carrier_id = $agreement["carrier"]["identifier"] ?? "";
                $carrier_name = $agreement["carrier"]["name"] ?? "";
                $products = $agreement["products"] ?? [];

                foreach ($products as $product) {
                    $product_id = $product["identifier"] ?? "";
                    $product_name = $product["name"] ?? "";
                    if ($carrier_id && $product_id) {
                        $key = "profrakt::" . $carrier_id . "__" . $product_id;
                        $options[$key] =
                            "Profrakt - " .
                            $carrier_name .
                            " — " .
                            $product_name;
                    }
                }
            }

            return $options;
        }
    }
}
