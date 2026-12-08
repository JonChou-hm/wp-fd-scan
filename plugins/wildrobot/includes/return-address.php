<?php

/**
 * Return address: normalisation, validation and the country list.
 *
 * The return address is optional as a whole (an empty one means "use the
 * address on file with the carrier"), but once any field is filled in, the
 * fields a label needs (address, postcode, city) become required. The
 * country is always stored as an upper-case ISO 3166-1 alpha-2 code that
 * WooCommerce knows.
 *
 * @link       https://wildrobot.no
 * @since      1.4.5
 *
 * @package    Wildrobot
 * @subpackage Wildrobot/includes
 */

if (!defined("ABSPATH")) {
    exit();
}

class Wildrobot_Return_Address
{
    /**
     * Fields in the order they are stored.
     *
     * @var string[]
     */
    const FIELDS = [
        "company",
        "contact",
        "address1",
        "address2",
        "postcode",
        "city",
        "country",
        "phone",
        "email",
    ];

    /**
     * Fields a carrier needs before the address can go on a label.
     *
     * @var string[]
     */
    const REQUIRED_FIELDS = ["address1", "postcode", "city"];

    /**
     * Fallback country when the shop's base country is unavailable.
     */
    const FALLBACK_COUNTRY = "NO";

    /**
     * The country the form starts with: the shop's base country.
     *
     * @return string Upper-case ISO 3166-1 alpha-2 code.
     */
    public static function default_country(): string
    {
        $country = function_exists("WC") && isset(WC()->countries)
            ? (string) WC()->countries->get_base_country()
            : "";

        return $country !== "" ? strtoupper($country) : self::FALLBACK_COUNTRY;
    }

    /**
     * Countries the merchant can pick from, as the admin form lists them.
     *
     * @return array<int, array{code: string, name: string}>
     */
    public static function countries(): array
    {
        if (!function_exists("WC") || !isset(WC()->countries)) {
            return [["code" => self::FALLBACK_COUNTRY, "name" => "Norway"]];
        }

        $list = [];
        foreach (WC()->countries->get_countries() as $code => $name) {
            $list[] = ["code" => (string) $code, "name" => html_entity_decode((string) $name)];
        }

        return $list;
    }

    /**
     * Whether a country code is one WooCommerce knows.
     *
     * @param string $code Upper-case ISO 3166-1 alpha-2 code.
     * @return bool
     */
    public static function is_known_country(string $code): bool
    {
        if (!function_exists("WC") || !isset(WC()->countries)) {
            return (bool) preg_match('/^[A-Z]{2}$/', $code);
        }

        return array_key_exists($code, WC()->countries->get_countries());
    }

    /**
     * Trim every field and upper-case the country code.
     *
     * Unknown keys are dropped, missing keys become empty strings, and an
     * empty country falls back to the shop's base country.
     *
     * @param mixed $input Raw address (request params or the stored option).
     * @return array<string, string>
     */
    public static function normalize($input): array
    {
        $addr = [];
        foreach (self::FIELDS as $field) {
            $value = is_array($input) && isset($input[$field]) ? $input[$field] : "";
            $addr[$field] = is_scalar($value) ? trim((string) $value) : "";
        }

        $addr["country"] = strtoupper($addr["country"]);
        if ($addr["country"] === "") {
            $addr["country"] = self::default_country();
        }

        if ($addr["postcode"] !== "" && function_exists("wc_format_postcode")) {
            $addr["postcode"] = wc_format_postcode($addr["postcode"], $addr["country"]);
        }

        return $addr;
    }

    /**
     * Whether any field other than the country is filled in.
     *
     * @param array<string, string> $addr Normalised address.
     * @return bool
     */
    public static function is_blank(array $addr): bool
    {
        foreach (self::FIELDS as $field) {
            if ($field !== "country" && $addr[$field] !== "") {
                return false;
            }
        }

        return true;
    }

    /**
     * Validate a normalised address.
     *
     * @param array<string, string> $addr Normalised address (see normalize()).
     * @return array<string, string> Field => message; empty when the address is valid.
     */
    public static function validate(array $addr): array
    {
        $errors = [];

        if (!self::is_known_country($addr["country"])) {
            $errors["country"] = __("Choose a country from the list.", "wildrobot");
        }

        if (self::is_blank($addr)) {
            return $errors;
        }

        if ($addr["address1"] === "") {
            $errors["address1"] = __("Address is required.", "wildrobot");
        }

        if ($addr["postcode"] === "") {
            $errors["postcode"] = __("Postcode is required.", "wildrobot");
        } elseif (
            class_exists("WC_Validation") &&
            !WC_Validation::is_postcode($addr["postcode"], $addr["country"])
        ) {
            $errors["postcode"] = __("Enter a valid postcode for the selected country.", "wildrobot");
        }

        if ($addr["city"] === "") {
            $errors["city"] = __("City is required.", "wildrobot");
        }

        if ($addr["email"] !== "" && !is_email($addr["email"])) {
            $errors["email"] = __("Enter a valid email address.", "wildrobot");
        }

        if (
            $addr["phone"] !== "" &&
            class_exists("WC_Validation") &&
            !WC_Validation::is_phone($addr["phone"])
        ) {
            $errors["phone"] = __("Enter a valid phone number.", "wildrobot");
        }

        return $errors;
    }
}
