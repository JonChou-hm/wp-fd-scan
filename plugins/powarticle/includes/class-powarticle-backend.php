<?php
/**
 * Client for the PowArticle API (Pro plans): licence-based auth, ideas and
 * article generation with the PowArticle key, monthly usage.
 */

if (!defined('ABSPATH')) {
    exit;
}

class PowArticle_Backend {

    const SESSION_OPTION = 'powarticle_backend_session';
    const TIMEOUT = 180;

    /**
     * Base URL of the API, filterable for staging.
     */
    public static function api_url() {
        $url = defined('POWARTICLE_API_URL') ? POWARTICLE_API_URL : 'https://api.powarticle.com/v1';
        return untrailingslashit(apply_filters('powarticle_api_url', $url));
    }

    /**
     * Pro licence present on this site: generation goes through the API.
     */
    public static function is_available() {
        if (!powarticle_is_pro()) {
            return false;
        }
        $license = powarticle_fs()->_get_license();
        return is_object($license) && !empty($license->secret_key);
    }

    /**
     * Cached session: token, expiry and the last usage block returned by the API.
     */
    private static function session() {
        $session = get_option(self::SESSION_OPTION, array());
        return is_array($session) ? $session : array();
    }

    private static function save_session(array $session) {
        update_option(self::SESSION_OPTION, $session, false);
    }

    public static function forget_session() {
        delete_option(self::SESSION_OPTION);
    }

    /**
     * Last known usage block (articles/ideas used and quota), or null.
     */
    public static function cached_usage() {
        $session = self::session();
        return isset($session['usage']) && is_array($session['usage']) ? $session['usage'] : null;
    }

    /**
     * Authenticate with the licence and store the bearer token.
     *
     * @return true|WP_Error
     */
    public static function authenticate() {
        $fs = powarticle_fs();
        $license = $fs->_get_license();
        if (!is_object($license) || empty($license->secret_key)) {
            return new WP_Error('no_license', __('No active Pro licence found on this site.', 'powarticle'));
        }

        $response = self::http('POST', '/auth', array(
            'install_id'     => (int) $fs->get_site()->id,
            'license_key'    => $license->secret_key,
            'site_url'       => home_url(),
            'plugin_version' => POWARTICLE_VERSION,
        ), false);

        if (is_wp_error($response)) {
            return $response;
        }

        self::save_session(array(
            'token'      => $response['access_token'],
            'expires_at' => strtotime($response['expires_at']),
            'plan'       => $response['plan'],
            'usage'      => $response['usage'],
            'fetched_at' => time(),
        ));

        return true;
    }

    /**
     * Fresh usage from the API (cached 5 minutes).
     *
     * @return array|WP_Error
     */
    public static function usage() {
        $session = self::session();
        if (!empty($session['usage']) && !empty($session['fetched_at']) && time() - $session['fetched_at'] < 5 * MINUTE_IN_SECONDS) {
            return $session['usage'];
        }
        $response = self::request('GET', '/usage');
        return is_wp_error($response) ? $response : $response['usage'];
    }

    /**
     * @return array|WP_Error  Same shape as PowArticle_Claude::generate_ideas_with_context()
     */
    public static function generate_ideas($activity, $keywords, $website, $country, $language) {
        $response = self::request('POST', '/ideas', compact('activity', 'keywords', 'website', 'country', 'language'));
        return is_wp_error($response) ? $response : $response['ideas'];
    }

    /**
     * @return array|WP_Error  Same shape as PowArticle_Claude::generate_article()
     */
    public static function generate_article($keyword, $title, $description, $length, $tone, $links = array()) {
        $response = self::request('POST', '/article', compact('keyword', 'title', 'description', 'length', 'tone', 'links'));
        return is_wp_error($response) ? $response : $response['article'];
    }

    /**
     * Authenticated call; re-authenticates once on an expired token.
     *
     * @return array|WP_Error
     */
    private static function request($method, $path, array $body = array(), $retry = true) {
        $session = self::session();
        if (empty($session['token']) || empty($session['expires_at']) || $session['expires_at'] - 60 < time()) {
            $auth = self::authenticate();
            if (is_wp_error($auth)) {
                return $auth;
            }
            $session = self::session();
        }

        $response = self::http($method, $path, $body, $session['token']);

        if (is_wp_error($response) && $response->get_error_code() === 'unauthorized' && $retry) {
            self::forget_session();
            return self::request($method, $path, $body, false);
        }

        if (!is_wp_error($response) && isset($response['usage'])) {
            $session = self::session();
            $session['usage'] = $response['usage'];
            $session['fetched_at'] = time();
            self::save_session($session);
        } elseif (is_wp_error($response) && $response->get_error_code() === 'quota_exceeded') {
            $data = $response->get_error_data();
            if (isset($data['usage'])) {
                $session = self::session();
                $session['usage'] = $data['usage'];
                $session['fetched_at'] = time();
                self::save_session($session);
            }
        }

        return $response;
    }

    /**
     * Raw HTTP call to the API.
     *
     * @return array|WP_Error  Decoded JSON; WP_Error carries the API error code and its extra data.
     */
    private static function http($method, $path, array $body, $token) {
        $args = array(
            'method'  => $method,
            'timeout' => self::TIMEOUT,
            'headers' => array(
                'Accept'     => 'application/json',
                'User-Agent' => 'PowArticle/' . POWARTICLE_VERSION . '; ' . home_url(),
            ),
        );
        if ($token) {
            $args['headers']['Authorization'] = 'Bearer ' . $token;
        }
        if ($method !== 'GET') {
            $args['headers']['Content-Type'] = 'application/json';
            $args['body'] = wp_json_encode($body);
        }

        $response = wp_remote_request(self::api_url() . $path, $args);
        if (is_wp_error($response)) {
            return new WP_Error('network', __('Could not reach the PowArticle service. Please try again.', 'powarticle'));
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true);

        if ($code >= 200 && $code < 300 && is_array($data)) {
            return $data;
        }

        $error_code = isset($data['error']['code']) ? $data['error']['code'] : 'api_error';
        $message = isset($data['error']['message']) ? $data['error']['message'] : sprintf(
            /* translators: %d: HTTP status code */
            __('The PowArticle service returned an error (%d).', 'powarticle'),
            $code
        );
        $extra = is_array($data) && isset($data['error']) ? array_diff_key($data['error'], array('code' => 1, 'message' => 1)) : array();

        return new WP_Error($error_code, $message, $extra);
    }
}
