<?php

/**
 * Shipping method template definitions.
 *
 * Pre-built configurations for common carrier/product combinations.
 * Each template pre-fills WC shipping method settings and Profrakt config.
 *
 * Every template prices the method from the merchant's carrier agreement
 * (enable_price_estimation + require_price_estimation). A template has no
 * fixed cost, so without an estimate the method would be offered for free;
 * requiring the estimate hides the method instead when none is available.
 *
 * @package    Wildrobot
 * @subpackage Wildrobot/includes
 */

if (!defined("ABSPATH")) {
    exit();
}

/**
 * Get all shipping method templates.
 *
 * @return array Associative array keyed by template ID.
 */
function wildrobot_get_shipping_templates(): array
{
    return [
        "postnord_mailbox" => [
            "id" => "postnord_mailbox",
            "carrier" => "postnord",
            "carrier_name" => "PostNord",
            "product_identifier" => "postnord_30_home_small",
            "name" => "Pakke i postkassen",
            "wc_settings" => [
                "title" => "Pakke i postkassen",
                "enable_pickup_points" => "no",
                "require_pickup_point" => "no",
                "pickup_point_type" => "all",
                "from_weight" => "",
                "too_weight" => "2",
                "enable_price_estimation" => "yes",
                "require_price_estimation" => "yes",
            ],
            "services" => [],
        ],
        "postnord_pickup" => [
            "id" => "postnord_pickup",
            "carrier" => "postnord",
            "carrier_name" => "PostNord",
            "product_identifier" => "postnord_19_collect",
            "name" => "Hentested",
            "wc_settings" => [
                "title" => "PostNord Hentested",
                "enable_pickup_points" => "yes",
                "require_pickup_point" => "yes",
                "pickup_point_type" => "all",
                "from_weight" => "",
                "too_weight" => "",
                "enable_price_estimation" => "yes",
                "require_price_estimation" => "yes",
            ],
            "services" => [],
        ],
        "postnord_home" => [
            "id" => "postnord_home",
            "carrier" => "postnord",
            "carrier_name" => "PostNord",
            "product_identifier" => "postnord_17_home",
            "name" => "Hjemlevering",
            "wc_settings" => [
                "title" => "PostNord Hjemlevering",
                "enable_pickup_points" => "no",
                "require_pickup_point" => "no",
                "pickup_point_type" => "all",
                "from_weight" => "",
                "too_weight" => "",
                "enable_price_estimation" => "yes",
                "require_price_estimation" => "yes",
            ],
            "services" => [],
        ],
        "postnord_business" => [
            "id" => "postnord_business",
            "carrier" => "postnord",
            "carrier_name" => "PostNord",
            "product_identifier" => "postnord_18_parcel",
            "name" => "Bedrift",
            "wc_settings" => [
                "title" => "PostNord Bedrift",
                "enable_pickup_points" => "no",
                "require_pickup_point" => "no",
                "pickup_point_type" => "all",
                "from_weight" => "",
                "too_weight" => "",
                "enable_price_estimation" => "yes",
                "require_price_estimation" => "yes",
            ],
            "services" => [],
        ],
        "bring_pickup" => [
            "id" => "bring_pickup",
            "carrier" => "bring2",
            "carrier_name" => "Bring",
            "product_identifier" => "bring2_parcel_pickup_point",
            "name" => "Hentested",
            "wc_settings" => [
                "title" => "Bring Hentested",
                "enable_pickup_points" => "yes",
                "require_pickup_point" => "yes",
                "pickup_point_type" => "all",
                "from_weight" => "",
                "too_weight" => "",
                "enable_price_estimation" => "yes",
                "require_price_estimation" => "yes",
            ],
            "services" => [],
        ],
        "bring_business" => [
            "id" => "bring_business",
            "carrier" => "bring2",
            "carrier_name" => "Bring",
            "product_identifier" => "bring2_business_parcel",
            "name" => "Bedrift",
            "wc_settings" => [
                "title" => "Bring Bedrift",
                "enable_pickup_points" => "no",
                "require_pickup_point" => "no",
                "pickup_point_type" => "all",
                "from_weight" => "",
                "too_weight" => "",
                "enable_price_estimation" => "yes",
                "require_price_estimation" => "yes",
            ],
            "services" => [],
        ],
        "helthjem_home" => [
            "id" => "helthjem_home",
            "carrier" => "helthjem",
            "carrier_name" => "Helthjem",
            "product_identifier" => "helthjem_home_delivery",
            "name" => "Hjemlevering",
            "wc_settings" => [
                "title" => "Helthjem Hjemlevering",
                "enable_pickup_points" => "no",
                "require_pickup_point" => "no",
                "pickup_point_type" => "all",
                "from_weight" => "",
                "too_weight" => "",
                "enable_price_estimation" => "yes",
                "require_price_estimation" => "yes",
            ],
            "services" => [],
        ],
    ];
}

/**
 * Find matching agreement and product for a template.
 *
 * Searches profrakt_agreements for an agreement whose carrier.identifier
 * matches the template's carrier AND has a product matching product_identifier.
 *
 * @param array $template The template definition.
 * @return array|null Array with 'agreement_id' and 'product_identifier', or null.
 */
function wildrobot_match_template_agreement(array $template): ?array
{
    $agreements = wildrobot_get_option("profrakt_agreements", []);

    foreach ($agreements as $agreement) {
        $carrier_id = $agreement["carrier"]["identifier"] ?? "";
        if ($carrier_id !== $template["carrier"]) {
            continue;
        }

        $products = $agreement["products"] ?? [];
        foreach ($products as $product) {
            if (($product["identifier"] ?? "") === $template["product_identifier"]) {
                return [
                    "agreement_id" => $agreement["id"],
                    "product_identifier" => $product["identifier"],
                ];
            }
        }
    }

    return null;
}
