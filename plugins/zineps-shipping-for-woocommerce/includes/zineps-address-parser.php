<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Uses structured fields to split the current address only when they still match it.
 *
 * @return array with keys 'street', 'number', 'suffix'.
 */
function zineps_get_order_address_components($order)
{
    $shipping_address = $order->get_shipping_address_1();
    $address_type = $shipping_address ? 'shipping' : 'billing';
    $address_line = $shipping_address ?: $order->get_billing_address_1();
    $street = trim((string) $order->get_meta("_{$address_type}_street_name"));
    $number = trim((string) $order->get_meta("_{$address_type}_house_number"));

    if ($street !== '' && ctype_digit($number) && preg_match(
        '/^' . preg_quote($street, '/') . '\s*' . preg_quote($number, '/') . '(?!\d)(.*)$/iu',
        trim($address_line),
        $matches
    )) {
        $suffix = trim($matches[1]);
        $stored_suffix = trim((string) $order->get_meta("_{$address_type}_house_number_suffix"));
        $comparable_suffix = preg_replace('/^-\s*(?=[^\s\d])/u', '', $suffix);
        $comparable_stored_suffix = preg_replace('/^-\s*(?=[^\s\d])/u', '', $stored_suffix);
        if ($stored_suffix !== '' && $comparable_suffix === $comparable_stored_suffix) {
            $suffix = $stored_suffix;
        }

        return [
            'street' => $street,
            'number' => $number,
            'suffix' => $suffix,
        ];
    }

    return zineps_parse_address($address_line);
}

/**
 * Helper function to parse a single address line into street, number, and suffix components.
 *
 * @return array with keys 'street', 'number', 'suffix'.
 */
function zineps_parse_address($address_line)
{
    $street = '';
    $number = '';
    $suffix = '';
    // House number = last space-separated number, so streets that contain a number
    // ("Plein 1813 5") and numeric additions ("31-77") both parse right; fallback covers no-space input.
    if (preg_match('/^(.+)\s+(\d+)\s*(.*)$/', $address_line, $matches)
        || preg_match('/^(\D+)(\d+)\s*(.*)$/', $address_line, $matches)) {
        $street = trim($matches[1]);
        $number = trim($matches[2]);
        $suffix = trim($matches[3]);
    } else {
        $street = $address_line;
    }
    return ['street' => $street, 'number' => $number, 'suffix' => $suffix];
}
