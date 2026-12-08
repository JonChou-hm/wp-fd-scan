<?php
/**
 * Google APIs handler class (Search Console, OAuth)
 */

if (!defined('ABSPATH')) {
    exit;
}

class PowArticle_Google {
    
    /**
     * Google Client ID
     */
    private $client_id;
    
    /**
     * Google Client Secret  
     */
    private $client_secret;
    
    /**
     * Constructor
     */
    public function __construct() {
        // Get saved credentials
        $this->client_id = get_option('powarticle_google_client_id', '');
        $this->client_secret = PowArticle_Admin::get_encrypted_option('powarticle_google_client_secret');
    }
    
    /**
     * Get OAuth URL
     */
    public function get_auth_url() {
        $redirect_uri = admin_url('admin-ajax.php?action=powarticle_google_callback');
        
        $params = array(
            'client_id' => $this->client_id,
            'redirect_uri' => $redirect_uri,
            'response_type' => 'code',
            'scope' => 'https://www.googleapis.com/auth/webmasters.readonly https://www.googleapis.com/auth/userinfo.email https://www.googleapis.com/auth/userinfo.profile',
            'access_type' => 'offline',
            'prompt' => 'consent'
        );
        
        return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params);
    }
    
    /**
     * Exchange code for access token
     */
    public function exchange_code($code) {
        $redirect_uri = admin_url('admin-ajax.php?action=powarticle_google_callback');
        
        $body = array(
            'code' => $code,
            'client_id' => $this->client_id,
            'client_secret' => $this->client_secret,
            'redirect_uri' => $redirect_uri,
            'grant_type' => 'authorization_code'
        );
        
        $response = wp_remote_post('https://oauth2.googleapis.com/token', array(
            'body' => $body,
            'timeout' => 30
        ));
        
        if (is_wp_error($response)) {
            return $response;
        }
        
        $data = json_decode(wp_remote_retrieve_body($response), true);
        
        if (isset($data['error'])) {
            return new WP_Error('oauth_error', $data['error_description'] ?? $data['error']);
        }
        
        // Save tokens
        if (isset($data['access_token'])) {
            update_option('powarticle_google_access_token', $data['access_token']);
        }
        if (isset($data['refresh_token'])) {
            update_option('powarticle_google_refresh_token', $data['refresh_token']);
        }
        
        // Get user info
        $this->get_user_info($data['access_token']);
        
        return $data;
    }
    
    /**
     * Get user info
     */
    private function get_user_info($access_token) {
        $response = wp_remote_get('https://www.googleapis.com/oauth2/v1/userinfo', array(
            'headers' => array(
                'Authorization' => 'Bearer ' . $access_token
            )
        ));
        
        if (!is_wp_error($response)) {
            $user_data = json_decode(wp_remote_retrieve_body($response), true);
            
            if (isset($user_data['email'])) {
                update_option('powarticle_google_email', $user_data['email']);
            }
        }
    }
    
    /**
     * Get Search Console properties
     */
    public function get_properties() {
        $access_token = get_option('powarticle_google_access_token');
        
        if (empty($access_token)) {
            return new WP_Error('not_authenticated', __('Not authenticated with Google', 'powarticle'));
        }
        
        $data = $this->api_request('https://searchconsole.googleapis.com/webmasters/v3/sites');
        
        if (is_wp_error($data)) {
            return $data;
        }
        
        return $data['siteEntry'] ?? array();
    }
    
    /**
     * Get Search Console data
     */
    public function get_search_data($site_url, $start_date = null, $end_date = null) {
        $access_token = get_option('powarticle_google_access_token');
        
        if (empty($access_token)) {
            return new WP_Error('not_authenticated', __('Not authenticated with Google', 'powarticle'));
        }
        
        // Default date range: last 28 days
        if (!$start_date) {
            $start_date = gmdate('Y-m-d', strtotime('-28 days'));
        }
        if (!$end_date) {
            $end_date = gmdate('Y-m-d', strtotime('-1 day'));
        }
        
        $body = array(
            'startDate' => $start_date,
            'endDate' => $end_date,
            'dimensions' => array('page', 'query'),
            'rowLimit' => 1000,
            'dataState' => 'all'
        );
        
        $url = 'https://searchconsole.googleapis.com/webmasters/v3/sites/' . urlencode($site_url) . '/searchAnalytics/query';
        
        $data = $this->api_request($url, $body);
        
        if (is_wp_error($data)) {
            return $data;
        }
        
        // Cache the data
        $this->cache_search_data($site_url, $data['rows'] ?? array());
        
        return $data;
    }
    
    /**
     * Authenticated request to a Google API. On a 401 the access token is
     * refreshed once and the request replayed.
     */
    private function api_request($url, $json_body = null, $retry = true) {
        $access_token = get_option('powarticle_google_access_token');
        $args = array(
            'headers' => array('Authorization' => 'Bearer ' . $access_token),
            'timeout' => 30
        );
        
        if ($json_body !== null) {
            $args['headers']['Content-Type'] = 'application/json';
            $args['body'] = wp_json_encode($json_body);
            $response = wp_remote_post($url, $args);
        } else {
            $response = wp_remote_get($url, $args);
        }
        
        if (is_wp_error($response)) {
            return $response;
        }
        
        $code = wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true);
        
        if ($code === 401 && $retry && $this->refresh_access_token()) {
            return $this->api_request($url, $json_body, false);
        }
        
        if (isset($data['error'])) {
            return new WP_Error('api_error', $data['error']['message'] ?? __('Google API error', 'powarticle'));
        }
        
        return is_array($data) ? $data : array();
    }
    
    /**
     * Cache search data
     */
    private function cache_search_data($property_url, $rows) {
        global $wpdb;
        $table = $wpdb->prefix . 'powarticle_gsc_cache';
        
        // Clear old cache for this property
        $wpdb->delete($table, array('property_url' => $property_url));
        
        // Insert new data
        foreach ($rows as $row) {
            $page_url = $row['keys'][0] ?? '';
            $query = $row['keys'][1] ?? '';
            
            $wpdb->insert(
                $table,
                array(
                    'property_url' => $property_url,
                    'page_url' => $page_url,
                    'query' => $query,
                    'clicks' => $row['clicks'] ?? 0,
                    'impressions' => $row['impressions'] ?? 0,
                    'ctr' => $row['ctr'] ?? 0,
                    'position' => $row['position'] ?? 0
                ),
                array('%s', '%s', '%s', '%d', '%d', '%f', '%f')
            );
        }
    }
    
    /**
     * Get cached keywords
     */
    public function get_top_keywords($limit = 20) {
        global $wpdb;
        $table = $wpdb->prefix . 'powarticle_gsc_cache';
        
        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT query as keyword, SUM(clicks) as clicks, SUM(impressions) as impressions, 
                    AVG(ctr) as ctr, AVG(position) as position
             FROM $table
             WHERE query != ''
             GROUP BY query
             ORDER BY clicks DESC
             LIMIT %d",
            $limit
        ));
        
        return $results;
    }
    
    /**
     * Refresh access token
     */
    private function refresh_access_token() {
        $refresh_token = get_option('powarticle_google_refresh_token');
        
        if (empty($refresh_token)) {
            return false;
        }
        
        $body = array(
            'refresh_token' => $refresh_token,
            'client_id' => $this->client_id,
            'client_secret' => $this->client_secret,
            'grant_type' => 'refresh_token'
        );
        
        $response = wp_remote_post('https://oauth2.googleapis.com/token', array(
            'body' => $body,
            'timeout' => 30
        ));
        
        if (!is_wp_error($response)) {
            $data = json_decode(wp_remote_retrieve_body($response), true);
            
            if (isset($data['access_token'])) {
                update_option('powarticle_google_access_token', $data['access_token']);
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Check if connected
     */
    public function is_connected() {
        $access_token = get_option('powarticle_google_access_token');
        return !empty($access_token);
    }
    
    /**
     * Disconnect
     */
    public function disconnect() {
        delete_option('powarticle_google_access_token');
        delete_option('powarticle_google_refresh_token');
        delete_option('powarticle_google_email');
        
        // Clear cache
        global $wpdb;
        $table = $wpdb->prefix . 'powarticle_gsc_cache';
        $wpdb->query("TRUNCATE TABLE $table");
        
        return true;
    }
}