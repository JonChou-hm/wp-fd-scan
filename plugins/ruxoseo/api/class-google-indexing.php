<?php
/**
 * Google Indexing API Class
 *
 * @package RuxoSEO\API
 * @since 16.1.0
 */

namespace RuxoSEO\API;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Google Indexing class
 */
class Google_Indexing
{
    /**
     * OAuth instance
     *
     * @var Google_OAuth
     */
    private $oauth;

    /**
     * Constructor
     */
    public function __construct()
    {
        $this->oauth = new Google_OAuth();

        // Auto hook into product/post/page publishing and updating
        add_action('transition_post_status', [$this, 'on_post_status_change'], 10, 3);
    }

    /**
     * Handle post status change
     */
    public function on_post_status_change($new_status, $old_status, $post)
    {
        // Only for posts, pages and products
        if (!in_array($post->post_type, ['post', 'page', 'product'], true)) {
            return;
        }

        // Only when publishing or updating published posts
        if ($new_status !== 'publish') {
            return;
        }

        // Check if Auto-Indexing is enabled
        if (!get_option('ruxoseo_google_indexing_auto', true)) {
            return;
        }

        // Check if Google OAuth is authenticated
        if (!$this->oauth->is_authenticated()) {
            return;
        }

        $url = get_permalink($post->ID);
        $this->submit_url($url, 'URL_UPDATED');
    }

    /**
     * Submit URL to Google Indexing API
     *
     * @param string $url URL to submit
     * @param string $type Submission type (URL_UPDATED or URL_DELETED)
     * @return array Status description
     */
    public function submit_url($url, $type = 'URL_UPDATED')
    {
        if (empty($url)) {
            return [
                'success' => false,
                'message' => 'URL-ul este gol.'
            ];
        }

        if (!$this->oauth->is_authenticated()) {
            return [
                'success' => false,
                'message' => 'Contul Google nu este conectat. Accesează Setări -> Google Integration pentru conectare.'
            ];
        }

        $token = $this->oauth->get_access_token();
        if (!$token) {
            return [
                'success' => false,
                'message' => 'Nu s-a putut obține tokenul de acces Google.'
            ];
        }

        $endpoint = 'https://indexing.googleapis.com/v3/urlNotifications:publish';
        
        $body = [
            'url' => $url,
            'type' => $type
        ];

        $response = wp_remote_post($endpoint, [
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Content-Type' => 'application/json'
            ],
            'body' => wp_json_encode($body),
            'timeout' => 15
        ]);

        if (is_wp_error($response)) {
            $err_msg = $response->get_error_message();
            $this->log_submission($url, 'error', $type, $err_msg);
            return [
                'success' => false,
                'message' => 'Eroare rețea/conexiune: ' . $err_msg
            ];
        }

        $code = wp_remote_retrieve_response_code($response);
        $body_response = wp_remote_retrieve_body($response);
        $decoded = json_decode($body_response, true);

        if ($code !== 200) {
            $err_msg = isset($decoded['error']['message']) ? $decoded['error']['message'] : $body_response;
            $this->log_submission($url, 'error', $type, $err_msg);
            return [
                'success' => false,
                'message' => 'Eroare Google API (HTTP ' . $code . '): ' . $err_msg
            ];
        }

        $this->log_submission($url, 'success', $type);
        return [
            'success' => true,
            'message' => 'URL trimis cu succes către Google Indexing API.'
        ];
    }

    /**
     * Log submission results to options and logger
     */
    private function log_submission($url, $status, $type, $error = null)
    {
        $log = get_option('ruxoseo_google_indexing_log', []);
        
        $log[] = [
            'time' => current_time('mysql'),
            'url' => $url,
            'type' => $type,
            'status' => $status,
            'error' => $error
        ];

        // Keep only last 100 entries
        $log = array_slice($log, -100);
        update_option('ruxoseo_google_indexing_log', $log);

        if (class_exists('RuxoSEO\Includes\Logger')) {
            if ($status === 'success') {
                \RuxoSEO\Includes\Logger::info("Google Indexing API: Succes trimitere URL ({$type}): {$url}");
            } else {
                \RuxoSEO\Includes\Logger::error("Google Indexing API: Eșec trimitere URL ({$type}): {$url} | Eroare: {$error}");
            }
        }
    }
}
