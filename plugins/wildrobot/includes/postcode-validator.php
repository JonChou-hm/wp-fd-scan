<?php

/**
 * Postcode Validator for Wildrobot Shipping Method
 *
 * @link       https://wildrobot.no
 * @since      1.0.42
 *
 * @package    Wildrobot
 * @subpackage Wildrobot/includes
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Wildrobot_Postcode_Validator class.
 *
 * Handles validation of postcodes against include/exclude rules
 * Supports individual postcodes, ranges, wildcards, and lists
 *
 * @class Wildrobot_Postcode_Validator
 */
class Wildrobot_Postcode_Validator {

    /**
     * Normalize a postcode for comparison
     * Removes spaces, converts to uppercase
     *
     * @param string $postcode The postcode to normalize
     * @return string Normalized postcode
     */
    public static function normalize_postcode($postcode) {
        if (empty($postcode)) {
            return '';
        }
        
        // Remove all spaces and convert to uppercase
        $normalized = strtoupper(str_replace(' ', '', trim($postcode)));
        
        // Remove common separators used in Nordic countries
        $normalized = str_replace('-', '', $normalized);
        
        return $normalized;
    }

    /**
     * Parse rules from textarea input
     * Handles both newline and comma separated values
     *
     * @param string $rules_text The raw rules text from settings
     * @return array Array of individual rules
     */
    public static function parse_rules($rules_text) {
        if (empty($rules_text)) {
            return array();
        }

        $rules = array();
        
        // Split by newlines first
        $lines = preg_split('/\r\n|\r|\n/', $rules_text);
        
        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line)) {
                continue;
            }
            
            // Check if line contains comma-separated values
            if (strpos($line, ',') !== false) {
                $parts = explode(',', $line);
                foreach ($parts as $part) {
                    $part = trim($part);
                    if (!empty($part)) {
                        $rules[] = $part;
                    }
                }
            } else {
                $rules[] = $line;
            }
        }
        
        return $rules;
    }

    /**
     * Check if a postcode is within a range
     *
     * @param string $postcode The postcode to check
     * @param string $range The range rule (e.g., "1000-2000")
     * @return bool True if postcode is in range
     */
    public static function in_range($postcode, $range) {
        if (strpos($range, '-') === false) {
            return false;
        }
        
        list($start, $end) = explode('-', $range, 2);
        $start = self::normalize_postcode($start);
        $end = self::normalize_postcode($end);
        $postcode = self::normalize_postcode($postcode);
        
        // Convert to integers for numeric comparison
        // Handle both numeric and alphanumeric postcodes
        if (is_numeric($start) && is_numeric($end) && is_numeric($postcode)) {
            $postcode_num = intval($postcode);
            $start_num = intval($start);
            $end_num = intval($end);
            
            return $postcode_num >= $start_num && $postcode_num <= $end_num;
        }
        
        // For alphanumeric postcodes, use string comparison
        return strcmp($postcode, $start) >= 0 && strcmp($postcode, $end) <= 0;
    }

    /**
     * Check if a postcode matches a wildcard pattern
     *
     * @param string $postcode The postcode to check
     * @param string $pattern The wildcard pattern (e.g., "12*", "*99")
     * @return bool True if postcode matches pattern
     */
    public static function matches_wildcard($postcode, $pattern) {
        $postcode = self::normalize_postcode($postcode);
        $pattern = self::normalize_postcode($pattern);
        
        // Convert wildcard pattern to regex
        // First escape everything with preg_quote
        $regex_pattern = preg_quote($pattern, '/');
        
        // Then replace escaped asterisk with regex wildcard
        $regex_pattern = str_replace('\\*', '.*', $regex_pattern);
        
        return preg_match('/^' . $regex_pattern . '$/', $postcode) === 1;
    }

    /**
     * Check if a postcode matches a single rule
     *
     * @param string $postcode The postcode to check
     * @param string $rule The rule to check against
     * @return bool True if postcode matches the rule
     */
    public static function matches_rule($postcode, $rule) {
        if (empty($postcode) || empty($rule)) {
            return false;
        }
        
        // First check for range BEFORE normalizing (since normalize removes dashes)
        $rule_trimmed = trim($rule);
        if (strpos($rule_trimmed, '-') !== false && strpos($rule_trimmed, '-') > 0) {
            // Make sure it's a range and not a negative number or prefix
            $parts = explode('-', $rule_trimmed);
            if (count($parts) == 2 && is_numeric(trim($parts[0])) && is_numeric(trim($parts[1]))) {
                // Pass the original rule with dash to in_range
                return self::in_range($postcode, $rule_trimmed);
            }
        }
        
        // Check for wildcard (before normalizing to preserve *)
        if (strpos($rule, '*') !== false) {
            return self::matches_wildcard($postcode, $rule);
        }
        
        // For direct match, normalize both
        $postcode = self::normalize_postcode($postcode);
        $rule = self::normalize_postcode($rule);
        
        // Direct match
        return $postcode === $rule;
    }

    /**
     * Validate a postcode against all rules
     *
     * @param string $postcode The postcode to validate
     * @param string $mode The validation mode ('include' or 'exclude')
     * @param string $rules The rules text from settings
     * @return bool True if postcode is valid according to rules
     */
    public static function validate($postcode, $mode, $rules) {
        // If mode is disabled, always valid
        if ($mode === 'disabled') {
            return true;
        }
        
        // If no rules provided
        if (empty($rules)) {
            // For include mode with no rules, nothing is allowed
            // For exclude mode with no rules, everything is allowed
            return $mode === 'exclude';
        }
        
        // If no postcode provided, skip validation (show method regardless of mode)
        // This allows all shipping methods to be visible on initial cart load
        if (empty($postcode)) {
            return true;
        }
        
        $rules_array = self::parse_rules($rules);
        
        // If no rules after parsing, always valid for exclude mode
        if (empty($rules_array)) {
            return $mode === 'exclude';
        }
        
        // Check each rule
        foreach ($rules_array as $rule) {
            if (self::matches_rule($postcode, $rule)) {
                // If include mode and matched, it's valid
                // If exclude mode and matched, it's invalid
                return $mode === 'include';
            }
        }
        
        // No matches found
        // If include mode and no matches, it's invalid
        // If exclude mode and no matches, it's valid
        return $mode === 'exclude';
    }
}