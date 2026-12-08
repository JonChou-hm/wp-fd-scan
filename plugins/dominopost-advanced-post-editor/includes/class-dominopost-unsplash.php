<?php
/**
 * Shared Unsplash search helper used by the AI Writer and the editor image picker.
 *
 * Requires the site owner's own Unsplash Access Key (DominoPost → AI Writer → AI & API
 * Configuration). There is deliberately NO built-in key and NO canned fallback photos:
 * when a search cannot be done we say so, instead of inserting unrelated images.
 *
 * @package DominoPost
 */

if (!defined('ABSPATH')) {
    exit;
}

class DominoPost_Unsplash
{
    const API = 'https://api.unsplash.com';

    public static function get_key()
    {
        $options = get_option('dominopost_ai_options', array());
        return isset($options['unsplash_access_key']) ? trim((string) $options['unsplash_access_key']) : '';
    }

    /**
     * Human readable message for an error code returned by search().
     */
    public static function notice($code)
    {
        switch ($code) {
            case 'no_key':
                return __('No Unsplash Access Key is set, so no images were added. Add your free Access Key under AI Writer → SEO & Media → Insert Image (get one at unsplash.com/developers).', 'dominopost-advanced-post-editor');
            case 'invalid_key':
                return __('Unsplash rejected your Access Key, so no images were added. Please check that you pasted your Access Key (not Secret Key) under AI Writer → SEO & Media → Insert Image.', 'dominopost-advanced-post-editor');
            case 'rate_limited':
                return __('Unsplash\'s hourly request limit was reached (free keys allow 50 requests per hour), so some or all images were skipped. Try again later.', 'dominopost-advanced-post-editor');
            case 'network':
                return __('DominoPost could not reach Unsplash, so images were skipped.', 'dominopost-advanced-post-editor');
        }
        return '';
    }

    /**
     * Search photos.
     *
     * @param string $query
     * @param int    $per_page
     * @return array { images: array, error: string }  error is '' | no_key | invalid_key | rate_limited | network | none_found
     */
    public static function search($query, $per_page = 6)
    {
        $key = self::get_key();
        if ($key === '') {
            return array('images' => array(), 'error' => 'no_key');
        }

        $url = add_query_arg(array(
            'query'          => $query,
            'per_page'       => max(1, min(30, (int) $per_page)),
            'orientation'    => 'landscape',
            'content_filter' => 'high',
            'client_id'      => $key,
        ), self::API . '/search/photos');

        $response = wp_remote_get($url, array(
            'timeout'   => 15,
            'sslverify' => self::sslverify(),
            'headers'   => array('Accept-Version' => 'v1'),
        ));
        if (is_wp_error($response)) {
            return array('images' => array(), 'error' => 'network');
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        if ($code === 401) {
            return array('images' => array(), 'error' => 'invalid_key');
        }
        if ($code === 403 || $code === 429) {
            return array('images' => array(), 'error' => 'rate_limited');
        }
        if ($code !== 200) {
            return array('images' => array(), 'error' => 'network');
        }

        $data   = json_decode(wp_remote_retrieve_body($response), true);
        $images = array();
        if (!empty($data['results']) && is_array($data['results'])) {
            foreach ($data['results'] as $item) {
                if (empty($item['urls']['regular'])) {
                    continue;
                }
                $images[] = array(
                    'id'                => (string) $item['id'],
                    'thumb'             => isset($item['urls']['small']) ? $item['urls']['small'] : $item['urls']['regular'],
                    'full'              => $item['urls']['regular'],
                    'photographer'      => isset($item['user']['name']) ? $item['user']['name'] : 'Unsplash',
                    'photographer_url'  => self::utm(isset($item['user']['links']['html']) ? $item['user']['links']['html'] : 'https://unsplash.com'),
                    'alt'               => !empty($item['alt_description']) ? $item['alt_description'] : (!empty($item['description']) ? $item['description'] : $query),
                    'download_location' => isset($item['links']['download_location']) ? $item['links']['download_location'] : '',
                );
            }
        }

        return array('images' => $images, 'error' => $images ? '' : 'none_found');
    }

    /**
     * Unsplash API guidelines ask apps to ping the download endpoint when a photo is used.
     */
    public static function track_download($image)
    {
        if (empty($image['download_location'])) {
            return;
        }
        wp_remote_get(add_query_arg('client_id', self::get_key(), $image['download_location']), array(
            'timeout'   => 3,
            'blocking'  => false,
            'sslverify' => self::sslverify(),
        ));
    }

    public static function utm($url)
    {
        return add_query_arg(array('utm_source' => 'dominopost', 'utm_medium' => 'referral'), $url);
    }

    private static function sslverify()
    {
        // Local development setups often lack a CA bundle.
        $env  = function_exists('wp_get_environment_type') ? wp_get_environment_type() : 'production';
        $host = isset($_SERVER['HTTP_HOST']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_HOST'])) : '';
        if ($env === 'local' || $env === 'development' || preg_match('/(localhost|\.local|\.test|\.ddev)/i', $host)) {
            return false;
        }
        return true;
    }
}
