<?php
/**
 * Session Management
 * 
 * Handles visitor and session tracking
 * 
 * @package SFR_Analytics
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

class SFRAN_Session {
    
    /**
     * Get session hash
     */
    public static function get_session_hash() {
        $cookie_name = 'sfran_session';
        $timeout = get_option('sfran_session_timeout', 1800); // Default 30 min
        
        if (isset($_COOKIE[$cookie_name])) {
            $cookie_value = sanitize_text_field(wp_unslash($_COOKIE[$cookie_name]));
            
            if (self::validate_session_hash($cookie_value)) {
                // Renew session cookie on activity
                setcookie(
                    $cookie_name,
                    $cookie_value,
                    time() + $timeout,
                    COOKIEPATH,
                    COOKIE_DOMAIN,
                    is_ssl(),
                    true // HttpOnly
                );
                
                return $cookie_value;
            }
        }
        
        // Create new session
        $session_hash = hash('sha256', uniqid('sfran_', true) . wp_rand() . time());
        
        setcookie(
            $cookie_name,
            $session_hash,
            time() + $timeout,
            COOKIEPATH,
            COOKIE_DOMAIN,
            is_ssl(),
            true // HttpOnly
        );
        
        return $session_hash;
    }
    
    /**
     * Validate session hash format
     */
    private static function validate_session_hash($hash) {
        // Validate format (64 character hex string)
        return preg_match('/^[a-f0-9]{64}$/', $hash) === 1;
    }
    
    /**
     * Get visitor hash
     */
    public static function get_visitor_hash() {
        // Get IP address
        $ip = sfran_get_client_ip();
        
        // Option to anonymize IP
        if (get_option('sfran_anonymize_ip', false)) {
            $ip = self::anonymize_ip($ip);
        }
        
        $ua = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';
        
        // Add daily salt to reset visitor counts daily (privacy)
        $daily_salt = gmdate('Y-m-d');
        
        return hash('sha256', $ip . $ua . $daily_salt . wp_salt('nonce'));
    }
    
    /**
     * Anonymize IP address
     */
    private static function anonymize_ip($ip) {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return preg_replace('/\.\d+$/', '.0', $ip);
        } elseif (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            // IPv6 anonymization
            return substr($ip, 0, strrpos($ip, ':') + 1) . '0000';
        }
        return $ip;
    }
}
