<?php
class AutoArticle_API {
    public function __construct() {}

    public function verify_membership($email, $password) {
        $url = AUTOARTICLE_API_URL . '?' . http_build_query(array(
            'action' => 'verify_membership',
            'email' => $email,
            'password' => $password,
            'external' => 1
        ));
        
        $response = wp_remote_get($url);

        if (is_wp_error($response)) {
            return false;
        }

        $body = wp_remote_retrieve_body($response);

        if (strpos($body, '<style>') !== false) {
            return false;
        }

        $decoded_body = json_decode($body, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return false;
        }

        if (isset($decoded_body['error'])) {
            return false;
        }

        return $decoded_body;
    }
    
    public function check_ip_limit() {
        $url = AUTOARTICLE_API_URL . '?' . http_build_query(array(
            'action' => 'check_ip_limit',
            'external' => 1
        ));
        
        $response = wp_remote_get($url, array('timeout' => 15));

        if (is_wp_error($response)) {
            return false;
        }

        $body = wp_remote_retrieve_body($response);

        if (strpos($body, '<style>') !== false) {
            return false;
        }

        $decoded_body = json_decode($body, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return false;
        }

        if (isset($decoded_body['error'])) {
            return false;
        }

        return $decoded_body;
    }

    /**
     * Get the latest number of articles remaining for a user
     * 
     * @param string $email User email
     * @param string $password User password
     * @return int Number of articles remaining or 0 on error
     */
    public function get_articles_remaining($email = '', $password = '') {
        if (!empty($email) && !empty($password)) {
            // Authenticated user flow
            $url = AUTOARTICLE_API_URL . '?' . http_build_query(array(
                'action' => 'get_articles_remaining',
                'email' => $email,
                'password' => $password,
                'external' => 1
            ));
        } else {
            // Anonymous user flow - check IP-based limit
            $url = AUTOARTICLE_API_URL . '?' . http_build_query(array(
                'action' => 'check_ip_limit',
                'external' => 1
            ));
        }
        
        $response = wp_remote_get($url, array('timeout' => 15));
        
        if (is_wp_error($response)) {
            return 0;
        }
        
        $body = wp_remote_retrieve_body($response);
        
        if (strpos($body, '<style>') !== false) {
            return 0;
        }
        
        $decoded_body = json_decode($body, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return 0;
        }
        
        if (isset($decoded_body['error'])) {
            return 0;
        }
        
        return isset($decoded_body['articles_remaining']) ? intval($decoded_body['articles_remaining']) : 0;
    }

    public function generate_article($params) {
        // Check if email and password are provided for authenticated user
        $is_authenticated = !empty($params['email']) && !empty($params['password']);
        
        if ($is_authenticated) {
            // Authenticated user flow
            $email = $params['email'];
            $password = $params['password'];
            
            $verify_response = $this->verify_membership($email, $password);

            if (!$verify_response || !isset($verify_response['success']) || $verify_response['success'] != 1) {
                return false;
            }

            if (!isset($verify_response['articles_remaining']) || $verify_response['articles_remaining'] <= 0) {
                 // Return the error structure from the verification response if possible
                return array_merge($verify_response, ['error' => 'No articles remaining in your quota. Please upgrade your membership or wait for your quota to reset.']); 
            }
            
            $request_params = array(
                'external' => 1,
                'email' => $email,
                'password' => $password,
                'custom' => $params['custom'],
                'style' => $params['style'],
                'image_style' => $params['image_style'],
                'image_size' => $params['image_size'] ?? 'square',
                'language' => $params['language'] ?? 'en',
                'topic_usage' => $params['topic_usage'] ?? 'exact_match'
            );
        } else {
            // Anonymous user flow (Free tier)
            // Check IP limit before proceeding
            $ip_check = $this->check_ip_limit();

            if (!$ip_check || !isset($ip_check['success']) || $ip_check['success'] != 1) {
                return false;
            }
            
            if (!isset($ip_check['articles_remaining']) || $ip_check['articles_remaining'] <= 0) {
                return array_merge($ip_check, ['error' => 'Free tier limit reached. Please create an account to generate more articles.']);
            }
            
            $request_params = array(
                'external' => 1,
                'custom' => $params['custom'],
                'style' => $params['style'],
                'image_style' => $params['image_style'],
                'image_size' => $params['image_size'] ?? 'square',
                'language' => $params['language'] ?? 'en',
                'topic_usage' => $params['topic_usage'] ?? 'exact_match'
            );
        }
        
        $url = AUTOARTICLE_API_URL . '?' . http_build_query($request_params);
        $response = wp_remote_get($url, array('timeout' => 120));

        if (is_wp_error($response)) {
             // Return the WP_Error object itself so the calling function can log it
             return $response; 
        }

        $body = wp_remote_retrieve_body($response);

        if (strpos($body, '<style>') !== false) {
            return false;
        }

        $decoded_body = json_decode($body, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return false;
        }

        // Don't return false if there's an error, return the actual error response
        // if (isset($decoded_body['error'])) {
        //    return false; 
        // }
        return $decoded_body;
    }
} 