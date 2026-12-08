<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Optional KI-Console API client used by the admin status panel.
 */
class KICC_API
{
    /**
     * Loads websites and checks for the current WordPress site.
     *
     * @param string $token API bearer token.
     * @return array<string,mixed>
     */
    public static function get_overview($token)
    {
        $token = trim((string) $token);
        if ('' === $token) {
            return array(
                'ok'      => false,
                'message' => __('No API token is configured.', 'ki-console-connect'),
            );
        }

        $websites_response = self::request(
            $token,
            array(
                'endpoint' => 'websites',
            )
        );

        if (empty($websites_response['ok'])) {
            return $websites_response;
        }

        $websites = isset($websites_response['data']) && is_array($websites_response['data']) ? $websites_response['data'] : array();
        $website = self::match_current_website($websites);
        $checks = array();

        if (is_array($website) && isset($website['id'])) {
            $checks_response = self::request(
                $token,
                array(
                    'endpoint' => 'checks',
                    'id'       => (int) $website['id'],
                )
            );

            if (!empty($checks_response['ok']) && isset($checks_response['data']) && is_array($checks_response['data'])) {
                $checks = $checks_response['data'];
            }
        }

        return array(
            'ok'       => true,
            'websites' => $websites,
            'website'  => $website,
            'checks'   => $checks,
        );
    }

    /**
     * Loads the token-gated plugin status for the current WordPress domain.
     *
     * @param string $token API bearer token.
     * @return array<string,mixed>
     */
    public static function get_plugin_status($token)
    {
        return self::request(
            $token,
            array(
                'endpoint' => 'plugin-status',
                'name'     => self::current_domain(),
            )
        );
    }

    /**
     * Loads generated llms.txt content for an owned KI-Console website.
     *
     * @param string $token API bearer token.
     * @param int    $website_id Website ID.
     * @return array<string,mixed>
     */
    public static function get_plugin_llms($token, $website_id)
    {
        return self::request(
            $token,
            array(
                'endpoint' => 'plugin-llms',
                'id'       => max(0, (int) $website_id),
            )
        );
    }

    /**
     * @param string              $token Bearer token.
     * @param array<string,mixed> $query Query arguments.
     * @return array<string,mixed>
     */
    public static function request($token, $query)
    {
        $url = add_query_arg($query, KICC_API_URL);

        try {
            $response = wp_remote_get(
                $url,
                array(
                    'timeout'     => 8,
                    // redirection=0: der Bearer-Token darf keinem Redirect auf einen
                    // Fremd-Host folgen (verhindert Token-Weitergabe ueber Redirects).
                    'redirection' => 0,
                    'headers'     => array(
                        'Accept'        => 'application/json',
                        'Authorization' => 'Bearer ' . $token,
                        'User-Agent'    => 'KI-Console Connect/' . KICC_VERSION . '; ' . home_url('/'),
                    ),
                )
            );
        } catch (Throwable $exception) {
            return array(
                'ok'         => false,
                'message'    => __('The KI-Console API request failed.', 'ki-console-connect'),
                'status'     => 0,
                'error_code' => 'network_error',
            );
        }

        if (is_wp_error($response)) {
            return array(
                'ok'         => false,
                'message'    => $response->get_error_message(),
                'status'     => 0,
                'error_code' => 'network_error',
            );
        }

        $status = (int) wp_remote_retrieve_response_code($response);
        $body = (string) wp_remote_retrieve_body($response);
        $decoded = array();

        if ('' !== $body && strlen($body) <= 1048576) {
            $json = json_decode($body, true);
            if (is_array($json)) {
                $decoded = $json;
            }
        }

        if ($status < 200 || $status >= 300) {
            $message = __('The KI-Console API returned an error.', 'ki-console-connect');
            $code = 'api_error';
            if (isset($decoded['error']['message'])) {
                $message = sanitize_text_field((string) $decoded['error']['message']);
            }
            if (isset($decoded['error']['code'])) {
                $code = sanitize_key((string) $decoded['error']['code']);
            }

            return array(
                'ok'         => false,
                'message'    => $message,
                'status'     => $status,
                'error_code' => $code,
            );
        }

        if (isset($decoded['ok']) && true !== (bool) $decoded['ok']) {
            $message = __('The KI-Console API returned an error.', 'ki-console-connect');
            $code = 'api_error';
            if (isset($decoded['error']['message'])) {
                $message = sanitize_text_field((string) $decoded['error']['message']);
            }
            if (isset($decoded['error']['code'])) {
                $code = sanitize_key((string) $decoded['error']['code']);
            }

            return array(
                'ok'         => false,
                'message'    => $message,
                'status'     => $status,
                'error_code' => $code,
            );
        }

        return array(
            'ok'   => true,
            'data' => isset($decoded['data']) ? $decoded['data'] : array(),
        );
    }

    /**
     * @return string
     */
    public static function current_domain()
    {
        return self::normalize_domain((string) wp_parse_url(home_url('/'), PHP_URL_HOST));
    }

    /**
     * @param array<int,array<string,mixed>> $websites Websites returned by the API.
     * @return array<string,mixed>|null
     */
    private static function match_current_website($websites)
    {
        $home_host = self::normalize_domain((string) wp_parse_url(home_url('/'), PHP_URL_HOST));
        if ('' === $home_host) {
            return null;
        }

        foreach ($websites as $website) {
            if (!is_array($website) || empty($website['domain'])) {
                continue;
            }

            if ($home_host === self::normalize_domain((string) $website['domain'])) {
                return $website;
            }
        }

        return null;
    }

    /**
     * @param string $domain Domain or URL.
     * @return string
     */
    public static function normalize_domain($domain)
    {
        $domain = trim(strtolower((string) $domain));
        if ('' === $domain) {
            return '';
        }

        if (false !== strpos($domain, '://')) {
            $host = wp_parse_url($domain, PHP_URL_HOST);
            $domain = is_string($host) ? $host : $domain;
        }

        $domain = preg_replace('/^www\./', '', $domain);

        return is_string($domain) ? $domain : '';
    }
}
