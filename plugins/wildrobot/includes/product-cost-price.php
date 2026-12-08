<?php

/**
 * Product Cost Price
 *
 * Adds cost price fields to WooCommerce products (simple, variable, bundle, grouped).
 * Supports reading cost prices from third-party plugins with WildRobot override.
 *
 * @link       https://wildrobot.no
 * @since      1.2.0
 *
 * @package    Wildrobot
 * @subpackage Wildrobot/includes
 */

if (!defined("ABSPATH")) {
    exit();
}

class Wildrobot_Product_Cost_Price
{
    /**
     * WildRobot's own meta key for cost price.
     */
    const META_KEY = "_wildrobot_cost_price";

    /**
     * Known external plugin meta keys mapped by source identifier.
     */
    const EXTERNAL_SOURCES = [
        "wc_cog" => [
            "label" => "WooCommerce Cost of Goods",
            "meta_key" => "_wc_cog_cost",
            "class" => "WC_COG",
        ],
        "alg_wc_cog" => [
            "label" => "Cost of Goods for WooCommerce (WPFactory)",
            "meta_key" => "_alg_wc_cog_cost",
            "class" => "Alg_WC_Cost_of_Goods",
        ],
        "booster" => [
            "label" => "Booster for WooCommerce",
            "meta_key" => "_wcj_purchase_price",
            "class" => "WCJ_Purchase_Price",
        ],
        "atum" => [
            "label" => "ATUM Inventory Management",
            "meta_key" => null, // Uses custom table wp_atum_product_data
            "class" => "Atum\\Inc\\Helpers",
        ],
        "wc_core" => [
            "label" => "WooCommerce cost of goods (built in)",
            "meta_key" => null, // Uses $product->get_cogs_value()
            "class" => null,
        ],
        "custom" => [
            "label" => "A field from another plugin",
            "meta_key" => null, // Uses cost_price_custom_meta_key option
            "class" => null,
        ],
    ];

    /**
     * Add cost price field to simple/bundle/grouped products.
     */
    public function add_cost_price_field()
    {
        global $post;

        if (!$post) {
            return;
        }

        $product_id = $post->ID;
        $wildrobot_cost = get_post_meta($product_id, self::META_KEY, true);
        $external = $this->get_external_cost_price($product_id);

        echo '<div class="options_group">';

        woocommerce_wp_text_input([
            "id" => self::META_KEY,
            "value" => $wildrobot_cost,
            "label" =>
                __("Cost price", "wildrobot") .
                " (" .
                get_woocommerce_currency_symbol() .
                ")",
            "placeholder" => $external
                ? wc_format_decimal($external["value"], wc_get_price_decimals())
                : "0.00",
            "desc_tip" => true,
            "description" => __(
                "Product cost/purchase price. Used by WildRobot for profit-based shipping calculations. Overrides any external cost price plugin value.",
                "wildrobot",
            ),
            "type" => "number",
            "data_type" => "price",
            "custom_attributes" => [
                "step" => "0.01",
                "min" => "0",
            ],
        ]);

        if ($external && empty($wildrobot_cost)) {
            printf(
                '<p class="form-field" style="padding-left: 162px;"><em>%s: %s</em></p>',
                esc_html($external["label"]),
                wp_kses_post(wc_price($external["value"])),
            );
        }

        echo "</div>";
    }

    /**
     * Add cost price field for grouped products (Advanced tab).
     * The General tab is hidden for grouped products, so we render there instead.
     */
    public function add_cost_price_field_grouped()
    {
        global $post;

        $product = wc_get_product($post->ID);
        if (!$product || !$product->is_type("grouped")) {
            return;
        }

        $this->add_cost_price_field();
    }

    /**
     * Add cost price field to product variations.
     *
     * @param int   $loop           Variation loop index.
     * @param array $variation_data Variation data.
     * @param WP_Post $variation    Variation post object.
     */
    public function add_variation_cost_price($loop, $variation_data, $variation)
    {
        $wildrobot_cost = get_post_meta(
            $variation->ID,
            self::META_KEY,
            true,
        );
        $external = $this->get_external_cost_price($variation->ID);

        // Fall back to parent external cost if variation has none
        if (!$external) {
            $parent_id = wp_get_post_parent_id($variation->ID);
            if ($parent_id) {
                $external = $this->get_external_cost_price($parent_id);
            }
        }

        woocommerce_wp_text_input([
            "id" => "wildrobot_cost_price[{$loop}]",
            "name" => "wildrobot_cost_price[{$loop}]",
            "label" =>
                __("Cost price", "wildrobot") .
                " (" .
                get_woocommerce_currency_symbol() .
                ")",
            "wrapper_class" => "form-row form-row-first",
            "placeholder" => $external
                ? wc_format_decimal($external["value"], wc_get_price_decimals())
                : "0.00",
            "desc_tip" => true,
            "description" => __(
                "Cost price for this variation. Overrides external plugin values.",
                "wildrobot",
            ),
            "type" => "number",
            "data_type" => "price",
            "value" => $wildrobot_cost,
            "custom_attributes" => [
                "step" => "0.01",
                "min" => "0",
            ],
        ]);
    }

    /**
     * Save cost price for simple/bundle/grouped products.
     *
     * @param int $post_id Product post ID.
     */
    public function save_cost_price($post_id)
    {
        if (!current_user_can('edit_product', $post_id)) {
            return;
        }

        $product = wc_get_product($post_id);
        if (!$product) {
            return;
        }

        $cost_price = isset($_POST[self::META_KEY])
            ? sanitize_text_field(wp_unslash($_POST[self::META_KEY]))
            : "";

        $product->update_meta_data(self::META_KEY, $cost_price);
        $product->save_meta_data();
    }

    /**
     * Save cost price for a product variation.
     *
     * @param int $variation_id Variation ID.
     * @param int $loop         Variation loop index.
     */
    public function save_variation_cost_price($variation_id, $loop)
    {
        if (!current_user_can('edit_product', $variation_id)) {
            return;
        }

        $cost_price = isset($_POST["wildrobot_cost_price"][$loop])
            ? sanitize_text_field(
                wp_unslash($_POST["wildrobot_cost_price"][$loop]),
            )
            : "";

        $variation = wc_get_product($variation_id);
        if ($variation) {
            $variation->update_meta_data(self::META_KEY, $cost_price);
            $variation->save_meta_data();
        }
    }

    /**
     * Get the effective cost price for a product.
     *
     * Priority:
     * 1. WildRobot cost price (always overrides)
     * 2. External plugin cost price (if configured)
     * 3. null (no cost price available)
     *
     * For variations: checks variation first, then falls back to parent.
     *
     * @param WC_Product|int $product Product object or ID.
     * @return float|null Cost price or null if not set.
     */
    public static function get_cost_price($product)
    {
        if (is_numeric($product)) {
            $product = wc_get_product($product);
        }
        if (!$product) {
            return null;
        }

        $product_id = $product->get_id();

        // 1. Check WildRobot's own cost price
        $wildrobot_cost = get_post_meta($product_id, self::META_KEY, true);
        if ($wildrobot_cost !== "" && $wildrobot_cost !== false && is_numeric($wildrobot_cost)) {
            return (float) $wildrobot_cost;
        }

        // 2. For variations, check parent's WildRobot cost price
        if ($product->is_type("variation")) {
            $parent_cost = get_post_meta(
                $product->get_parent_id(),
                self::META_KEY,
                true,
            );
            if ($parent_cost !== "" && $parent_cost !== false && is_numeric($parent_cost)) {
                return (float) $parent_cost;
            }
        }

        // 3. Try external source
        $source = wildrobot_get_option("cost_price_source", "");
        if (empty($source)) {
            return null;
        }

        $external_cost = self::read_external_cost($product_id, $source);
        if ($external_cost !== null) {
            return $external_cost;
        }

        // 4. For variations, try external on parent
        if ($product->is_type("variation")) {
            $external_cost = self::read_external_cost(
                $product->get_parent_id(),
                $source,
            );
            if ($external_cost !== null) {
                return $external_cost;
            }
        }

        return null;
    }

    /**
     * Read cost price from an external plugin's meta.
     *
     * @param int    $product_id Product or variation ID.
     * @param string $source     Source identifier or "auto".
     * @return float|null
     */
    private static function read_external_cost($product_id, $source)
    {
        if ($source === "auto") {
            return self::auto_detect_cost($product_id);
        }

        if ($source === "wc_core") {
            $product = wc_get_product($product_id);
            if ($product && method_exists($product, "get_cogs_value")) {
                $value = $product->get_cogs_value();
                if (is_numeric($value) && (float) $value > 0) {
                    return (float) $value;
                }
            }
            return null;
        }

        if ($source === "atum") {
            return self::read_atum_cost($product_id);
        }

        if ($source === "custom") {
            $custom_key = wildrobot_get_option("cost_price_custom_meta_key", "");
            if (!empty($custom_key)) {
                $value = get_post_meta($product_id, $custom_key, true);
                if ($value !== "" && $value !== false && is_numeric($value)) {
                    return (float) $value;
                }
            }
            return null;
        }

        if (!isset(self::EXTERNAL_SOURCES[$source])) {
            return null;
        }

        $meta_key = self::EXTERNAL_SOURCES[$source]["meta_key"];
        if (!$meta_key) {
            return null;
        }

        $value = get_post_meta($product_id, $meta_key, true);
        if ($value !== "" && $value !== false && is_numeric($value)) {
            return (float) $value;
        }

        return null;
    }

    /**
     * Read cost price from ATUM's custom table.
     *
     * @param int $product_id Product ID.
     * @return float|null
     */
    private static function read_atum_cost($product_id)
    {
        if (!class_exists("Atum\\Inc\\Helpers")) {
            return null;
        }

        try {
            $atum_product = \Atum\Inc\Helpers::get_atum_product($product_id);
            if ($atum_product && method_exists($atum_product, "get_purchase_price")) {
                $value = $atum_product->get_purchase_price();
                if (is_numeric($value) && (float) $value > 0) {
                    return (float) $value;
                }
            }
        } catch (\Exception $e) {
            // ATUM not properly loaded
        }

        return null;
    }

    /**
     * Auto-detect cost price by checking all known external sources.
     *
     * @param int $product_id Product ID.
     * @return float|null
     */
    private static function auto_detect_cost($product_id)
    {
        // Try WooCommerce Core COGS first
        $product = wc_get_product($product_id);
        if ($product && method_exists($product, "get_cogs_value")) {
            $value = $product->get_cogs_value();
            if (is_numeric($value) && (float) $value > 0) {
                return (float) $value;
            }
        }

        // Try each known meta key
        foreach (self::EXTERNAL_SOURCES as $source_config) {
            if (empty($source_config["meta_key"])) {
                continue;
            }
            $value = get_post_meta(
                $product_id,
                $source_config["meta_key"],
                true,
            );
            if ($value !== "" && $value !== false && is_numeric($value)) {
                return (float) $value;
            }
        }

        // Try ATUM
        $atum_cost = self::read_atum_cost($product_id);
        if ($atum_cost !== null) {
            return $atum_cost;
        }

        return null;
    }

    /**
     * Get external cost price info for display in admin.
     *
     * @param int $product_id Product or variation ID.
     * @return array|null Array with 'label' and 'value', or null.
     */
    private function get_external_cost_price($product_id)
    {
        $source = wildrobot_get_option("cost_price_source", "");
        if (empty($source)) {
            return null;
        }

        if ($source === "auto") {
            // Try WooCommerce Core COGS
            $product = wc_get_product($product_id);
            if ($product && method_exists($product, "get_cogs_value")) {
                $value = $product->get_cogs_value();
                if (is_numeric($value) && (float) $value > 0) {
                    return [
                        "label" => self::EXTERNAL_SOURCES["wc_core"]["label"],
                        "value" => (float) $value,
                    ];
                }
            }

            foreach (self::EXTERNAL_SOURCES as $source_config) {
                if (empty($source_config["meta_key"])) {
                    continue;
                }
                $value = get_post_meta(
                    $product_id,
                    $source_config["meta_key"],
                    true,
                );
                if (
                    $value !== "" &&
                    $value !== false &&
                    is_numeric($value)
                ) {
                    return [
                        "label" => $source_config["label"],
                        "value" => (float) $value,
                    ];
                }
            }

            // Try ATUM in auto mode
            $atum_cost = self::read_atum_cost($product_id);
            if ($atum_cost !== null) {
                return [
                    "label" => self::EXTERNAL_SOURCES["atum"]["label"],
                    "value" => $atum_cost,
                ];
            }

            return null;
        }

        if ($source === "wc_core") {
            $product = wc_get_product($product_id);
            if ($product && method_exists($product, "get_cogs_value")) {
                $value = $product->get_cogs_value();
                if (is_numeric($value) && (float) $value > 0) {
                    return [
                        "label" => self::EXTERNAL_SOURCES["wc_core"]["label"],
                        "value" => (float) $value,
                    ];
                }
            }
            return null;
        }

        if ($source === "atum") {
            $atum_cost = self::read_atum_cost($product_id);
            if ($atum_cost !== null) {
                return [
                    "label" => self::EXTERNAL_SOURCES["atum"]["label"],
                    "value" => $atum_cost,
                ];
            }
            return null;
        }

        if ($source === "custom") {
            $custom_key = wildrobot_get_option("cost_price_custom_meta_key", "");
            if (!empty($custom_key)) {
                $value = get_post_meta($product_id, $custom_key, true);
                if ($value !== "" && $value !== false && is_numeric($value)) {
                    return [
                        "label" => sprintf(__("Custom (%s)", "wildrobot"), $custom_key),
                        "value" => (float) $value,
                    ];
                }
            }
            return null;
        }

        if (!isset(self::EXTERNAL_SOURCES[$source])) {
            return null;
        }

        $meta_key = self::EXTERNAL_SOURCES[$source]["meta_key"];
        if (!$meta_key) {
            return null;
        }

        $value = get_post_meta($product_id, $meta_key, true);
        if ($value !== "" && $value !== false && is_numeric($value)) {
            return [
                "label" => self::EXTERNAL_SOURCES[$source]["label"],
                "value" => (float) $value,
            ];
        }

        return null;
    }

    /**
     * Detect which external cost price plugins are active.
     *
     * @return array List of detected source identifiers.
     */
    public static function detect_active_sources()
    {
        $active = [];

        // WooCommerce Core COGS (WC 9.5+)
        if (
            class_exists("WC_Product") &&
            method_exists("WC_Product", "get_cogs_value")
        ) {
            $active[] = "wc_core";
        }

        foreach (self::EXTERNAL_SOURCES as $key => $config) {
            if ($key === "wc_core") {
                continue;
            }
            if (!empty($config["class"]) && class_exists($config["class"])) {
                $active[] = $key;
            }
        }

        return $active;
    }
}
