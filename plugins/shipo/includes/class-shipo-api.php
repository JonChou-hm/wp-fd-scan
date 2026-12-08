<?php

defined( 'ABSPATH' ) || exit;

class Shipo_API {
    public $api_url;
    private $url_prod = 'https://api.shipo.ro/'; // Privacy Policy: https://shipo.ro/privacy-policy
    private $url_test = 'https://apitest.shipo.ro/'; // Privacy Policy: https://shipo.ro/privacy-policy
    private $api_key;

    public function __construct() {
        $this->api_key = get_option('shipo_api_key');
        $this->api_url = SHIPO_TEST_MODE ? $this->url_test : $this->url_prod;
    }

    private function save_access_token($token, $expires_in) {
        $expiration_time = time() + $expires_in - 60;
        update_option('shipo_access_token', $token, false);
        update_option('shipo_token_expiry', $expiration_time, false);
    }
    

    public function get_access_token() {
        $token = get_option('shipo_access_token');
        $expiry = get_option('shipo_token_expiry');
    
        if (!$token || time() >= $expiry) {
            return $this->refresh_access_token();
        }
    
        return $token;
    }

    private function refresh_access_token() {
        $response = wp_remote_post($this->api_url . 'auth/token', array(
            'headers' => array(
                'auth-key' => $this->api_key,
                'Content-Type' => 'application/json',
            ),
        ));
    
        if (is_wp_error($response)) { 
            return false;
        }
    
        $body = json_decode(wp_remote_retrieve_body($response), true);
    
        if (!empty($body['access_token'])) {
            $this->save_access_token($body['access_token'], $body['expires_in']);
            return $body['access_token'];
        }
    
        return false;
    }
    

    public function request($endpoint, $method = 'GET', $body = array()) {
        $token = $this->get_access_token();
        $url = $this->api_url . $endpoint;
    
        if($method === 'GET' && !empty($body)) {
            $body['token'] = $token;
            $url .= '?' . http_build_query($body);
        }

        $args = array(
            'method'  => $method,
            'headers' => array(
                'Authorization' => 'Bearer ' . $token,
                'Content-Type'  => 'application/json',
            ),
        );
    
        if (!empty($body)) {
            $args['body'] = $method === 'GET' ? $body : json_encode($body);
        }
    
        $response = wp_remote_request($url, $args);
    
        if (is_wp_error($response)) {
            // Log the error
            return false;
        }
    
        $status_code = wp_remote_retrieve_response_code($response);
    
        // If the token is expired, regenerate and repeat the request
        if ($status_code === 401) {
            $token = $this->refresh_access_token();
            if (!$token) {
                return false;
            }
    
            $args['headers']['Authorization'] = 'Bearer ' . $token;
            $response = wp_remote_request($url, $args);
        }
    
        return json_decode(wp_remote_retrieve_body($response), true);
    }
    
}
