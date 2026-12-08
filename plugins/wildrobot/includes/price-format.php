<?php

/**
 * Price format
 *
 * Exposes the shop's WooCommerce price display settings to the Svelte apps so
 * amounts rendered in the browser look like every other price in the shop.
 * Server-side output should use wc_price() directly.
 *
 * @link       https://wildrobot.no
 * @since      1.4.7
 *
 * @package    Wildrobot
 * @subpackage Wildrobot/includes
 */

if (!defined("ABSPATH")) {
    exit();
}

class Wildrobot_Price_Format
{
    /**
     * Currencies whose symbol the apps may need besides the shop currency:
     * carrier prices and the WildRobot subscription are billed in NOK.
     */
    const EXTRA_CURRENCIES = ["NOK"];

    /**
     * WooCommerce > Settings > General price options, as wc_price() reads them.
     *
     * Symbols are decoded: WooCommerce stores them as HTML entities, which a
     * text node in the browser would show literally.
     *
     * @return array {
     *     @type string $code              Shop currency code, e.g. "NOK".
     *     @type array  $symbols           Currency code => symbol.
     *     @type string $position          left|right|left_space|right_space.
     *     @type int    $decimals          Number of decimals.
     *     @type string $decimalSeparator  Decimal separator.
     *     @type string $thousandSeparator Thousand separator.
     * }
     */
    public static function settings_for_frontend()
    {
        $code = get_woocommerce_currency();

        $symbols = [];
        foreach (array_unique(array_merge([$code], self::EXTRA_CURRENCIES)) as $currency) {
            $symbols[$currency] = html_entity_decode(
                get_woocommerce_currency_symbol($currency),
                ENT_QUOTES,
                "UTF-8",
            );
        }

        return [
            "code" => $code,
            "symbols" => $symbols,
            "position" => get_option("woocommerce_currency_pos", "left"),
            "decimals" => wc_get_price_decimals(),
            "decimalSeparator" => wc_get_price_decimal_separator(),
            "thousandSeparator" => wc_get_price_thousand_separator(),
        ];
    }
}
