<?php
/**
 * Impact.com API Handler
 */

if (!defined('ABSPATH')) {
    exit;
}

class PBMC_API {
    
    /**
     * API Base URL
     */
    private $api_base_url = 'https://api.impact.com';
    
    /**
     * Account SID
     */
    private $account_sid;
    
    /**
     * Auth Token
     */
    private $auth_token;
    
    /**
     * Constructor
     */
    public function __construct() {
        $settings = get_option('pbmc_settings', array());
        $this->account_sid = isset($settings['account_sid']) ? $settings['account_sid'] : '';
        $this->auth_token = isset($settings['auth_token']) ? $settings['auth_token'] : '';
    }
    
    /**
     * Check if API credentials are configured
     */
    public function is_configured() {
        return !empty($this->account_sid) && !empty($this->auth_token);
    }
    
    /**
     * Test API connection
     */
    public function test_connection() {
        if (!$this->is_configured()) {
            return array(
                'success' => false,
                'message' => 'API credentials not configured'
            );
        }
        
        // Test by trying to list campaigns (Partner endpoint)
        $response = $this->make_request('GET', "/Mediapartners/{$this->account_sid}/Campaigns");
        
        if (is_wp_error($response)) {
            return array(
                'success' => false,
                'message' => $response->get_error_message()
            );
        }
        
        return array(
            'success' => true,
            'message' => 'Connection successful'
        );
    }
    
    /**
     * Get list of programs (brands)
     */
    public function get_programs() {
        if (!$this->is_configured()) {
            return new WP_Error('not_configured', 'API credentials not configured');
        }
        
        // Use Partner endpoint to get campaigns
        $response = $this->make_request('GET', "/Mediapartners/{$this->account_sid}/Campaigns");
        
        if (is_wp_error($response)) {
            return $response;
        }
        
        return $response;
    }
    
    /**
     * Create tracking link
     * 
     * @param string $program_id Program ID
     * @param string $media_partner_id Media Partner ID (optional for Partners)
     * @param string $deep_link Optional deep link URL
     * @param array $params Additional parameters
     */
    public function create_tracking_link($program_id, $media_partner_id = '', $deep_link = '', $params = array()) {
        if (!$this->is_configured()) {
            return new WP_Error('not_configured', 'API credentials not configured');
        }
        
        // Build query parameters
        $query_params = array();
        
        // Add MediaPartnerPropertyId if provided
        if (!empty($media_partner_id)) {
            $query_params['MediaPartnerPropertyId'] = $media_partner_id;
        }
        
        // Add deep link if provided
        if (!empty($deep_link)) {
            $query_params['DeepLink'] = $deep_link;
        }
        
        // Merge additional params
        $query_params = array_merge($query_params, $params);
        
        // Build endpoint URL for Partner
        $endpoint = "/Mediapartners/{$this->account_sid}/Programs/{$program_id}/TrackingLinks";
        
        // Make request
        $response = $this->make_request('POST', $endpoint, $query_params);
        
        if (is_wp_error($response)) {
            return $response;
        }
        
        // Return tracking URL
        if (isset($response['TrackingURL'])) {
            return $response['TrackingURL'];
        }
        
        return new WP_Error('invalid_response', 'Invalid API response');
    }
    
    /**
     * Make API request
     * 
     * @param string $method HTTP method
     * @param string $endpoint API endpoint
     * @param array $query_params Query parameters
     * @param array $body Request body
     */
    private function make_request($method, $endpoint, $query_params = array(), $body = null) {
        // Build URL
        $url = $this->api_base_url . $endpoint;
        
        // Add query parameters
        if (!empty($query_params)) {
            $url = add_query_arg($query_params, $url);
        }
        
        // Build headers
        $headers = array(
            'Accept' => 'application/json',
            'Authorization' => 'Basic ' . base64_encode($this->account_sid . ':' . $this->auth_token)
        );
        
        // Build request args
        $args = array(
            'method' => $method,
            'headers' => $headers,
            'timeout' => 30,
            'redirection' => 5,
            'httpversion' => '1.1',
            'blocking' => true,
            'sslverify' => true
        );
        
        // Add body if provided
        if ($body !== null) {
            $args['body'] = is_array($body) ? json_encode($body) : $body;
            $args['headers']['Content-Type'] = 'application/json';
        }
        
        // Make request
        $response = wp_remote_request($url, $args);
        
        // Check for errors
        if (is_wp_error($response)) {
            return $response;
        }
        
        // Get response code
        $code = wp_remote_retrieve_response_code($response);
        
        // Get response body
        $body = wp_remote_retrieve_body($response);
        
        // Check for error codes
        if ($code < 200 || $code >= 300) {
            $error_message = 'API request failed';
            $error_details = array();
            
            // Try to get error message from response
            $json = json_decode($body, true);
            if (json_last_error() === JSON_ERROR_NONE && !empty($json)) {
                // Try common error message fields
                if (isset($json['Message'])) {
                    $error_message = $json['Message'];
                } elseif (isset($json['message'])) {
                    $error_message = $json['message'];
                } elseif (isset($json['error'])) {
                    $error_message = is_string($json['error']) ? $json['error'] : json_encode($json['error']);
                } elseif (isset($json['error_description'])) {
                    $error_message = $json['error_description'];
                } else {
                    // If no standard error field, show the entire response for debugging
                    $error_message = 'API Error: ' . $body;
                }
                
                // Include full response in error data for debugging
                $error_details = $json;
            } else {
                // If not JSON, include raw body
                $error_message = 'API Error (HTTP ' . $code . '): ' . $body;
            }
            
            return new WP_Error('api_error', $error_message, array(
                'status' => $code,
                'response' => $error_details,
                'raw_body' => $body,
                'url' => $url
            ));
        }
        
        // Decode JSON response
        $json = json_decode($body, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            return new WP_Error('json_error', 'Invalid JSON response');
        }
        
        return $json;
    }
}

