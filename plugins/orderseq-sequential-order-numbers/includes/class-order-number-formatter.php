<?php
/**
 * Order Number Formatter
 *
 * Handles formatting of sequential order numbers with prefixes, suffixes,
 * number padding, and dynamic date macros.
 */

if (!defined('ABSPATH')) {
    exit;
}

class WC_SON_Order_Number_Formatter {

    /**
     * Format an order sequence integer into a styled order number string.
     *
     * @param int            $sequence_number The raw integer sequence number.
     * @param WC_Order|null  $order           Optional order object for context.
     * @return string The formatted order number.
     */
    public static function format($sequence_number, $order = null) {
        $prefix  = get_option('wc_son_prefix', '');
        $suffix  = get_option('wc_son_suffix', '');
        $padding = absint(get_option('wc_son_padding', 0));

        // Format sequence with padding
        $number_str = (string) $sequence_number;
        if ($padding > 0 && strlen($number_str) < $padding) {
            $number_str = str_pad($number_str, $padding, '0', STR_PAD_LEFT);
        }

        // Determine date context for macros
        $timestamp = current_time('timestamp');
        if ($order instanceof WC_Order) {
            $order_date = $order->get_date_created();
            if ($order_date) {
                $timestamp = $order_date->getTimestamp();
            }
        }

        // Replace macros in prefix and suffix
        $formatted_prefix = self::replace_macros($prefix, $timestamp);
        $formatted_suffix = self::replace_macros($suffix, $timestamp);

        $final_number = $formatted_prefix . $number_str . $formatted_suffix;

        /**
         * Filter formatted order number.
         *
         * @param string   $final_number    Formatted string.
         * @param int      $sequence_number Raw integer.
         * @param WC_Order $order           Order instance.
         */
        return apply_filters('wc_son_formatted_order_number', $final_number, $sequence_number, $order);
    }

    /**
     * Replace dynamic date and context macros.
     *
     * @param string $template  String containing macros (e.g., ORD-[YYYY]-).
     * @param int    $timestamp Unix timestamp.
     * @return string Parsed string.
     */
    public static function replace_macros($template, $timestamp) {
        if (empty($template)) {
            return '';
        }

        $format_date = function($format, $ts) {
            return function_exists('wp_date') ? wp_date($format, $ts) : gmdate($format, $ts);
        };

        $replacements = [
            '{YYYY}' => $format_date('Y', $timestamp),
            '{YY}'   => $format_date('y', $timestamp),
            '{MM}'   => $format_date('m', $timestamp),
            '{M}'    => $format_date('n', $timestamp),
            '{DD}'   => $format_date('d', $timestamp),
            '{D}'    => $format_date('j', $timestamp),
        ];

        return str_replace(array_keys($replacements), array_values($replacements), $template);
    }

    /**
     * Generate a sample preview using current settings.
     *
     * @param int $sample_number Integer for preview.
     * @return string Preview string.
     */
    public static function get_preview($sample_number = 1001) {
        return self::format($sample_number);
    }
}
