<?php
if (!defined('ABSPATH')) {
    exit;
}


class VounceAI_HTTP
{
    public static $form_confirmation_url_regex = '/(.+)\/[a-z]+-form_confirmation\.html/i';
    public static $lightbox_url_regex = '/(.+)\/[a-z]+-[0-9]+-lightbox\.html/i';
    public static $variant_url_regex = '/(.+)\/[a-z]+\.html/i';
    public static $pie_htc_url = '/PIE.htc';
    public static $location_header_regex = '/^(?:Location):/i';

    public static function is_public_ip_address($ip_address)
    {
        return filter_var(
            $ip_address,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE + FILTER_FLAG_NO_RES_RANGE
        );
    }

    // Removes last public IP address from an array of IP addresses, along with any private IP
    // addresses that come after it, as long as there is at least one remaining public IP address.
    private static function remove_last_public_ip_address($ip_addresses)
    {
        $public_ip_address_indexes = array();
        foreach ($ip_addresses as $index => $ip_address) {
            if (VounceAI_HTTP::is_public_ip_address($ip_address)) {
                $public_ip_address_indexes[] = $index;
            }
        }

        if (count($public_ip_address_indexes) < 2) {
            return $ip_addresses;
        }

        return array_slice(
            $ip_addresses,
            0,
            $public_ip_address_indexes[count($public_ip_address_indexes) - 1]
        );
    }

    private static function get_last_public_ip_address($ip_addresses)
    {
        for ($i = count($ip_addresses) - 1; $i >= 0; $i--) {
            if (VounceAI_HTTP::is_public_ip_address($ip_addresses[$i])) {
                return $ip_addresses[$i];
            }
        }
        return null;
    }

    private static function split_header_values($values)
    {
        return array_filter(array_map('trim', explode(',', $values ?: '')));
    }

    public static function cookie_string_from_array($cookies)
    {
        $join_cookie_values = function ($k, $v) {
            return $k . '=' . $v;
        };
        $cookie_strings = array_map(
            $join_cookie_values,
            array_keys($cookies),
            $cookies
        );
        return join('; ', $cookie_strings);
    }

    public static function get_forwarded_headers(
        $domain,
        $current_protocol,
        $current_forwarded_for,
        $current_forwarded_proto,
        $current_remote_ip
    ) {
        $current_forwarded_for = VounceAI_HTTP::split_header_values($current_forwarded_for);
        $target_forwarded_for = $current_forwarded_for;
        if (VounceAI_Util::array_fetch($current_forwarded_for, count($current_forwarded_for) - 1) !== $current_remote_ip) {
            $target_forwarded_for = array_merge($current_forwarded_for, array($current_remote_ip));
        }
        if (VounceAI_Config::allow_public_address_x_forwarded_for()) {
            $target_forwarded_for = VounceAI_HTTP::remove_last_public_ip_address($target_forwarded_for);
        }

        $target_forwarded_host = $domain;

        $target_forwarded_proto = ($current_forwarded_proto ? $current_forwarded_proto . ', ' : '') .
            $current_protocol;

        $target_proxied_for = VounceAI_HTTP::get_last_public_ip_address($target_forwarded_for)
            ?: $target_forwarded_for[0];

        return array(
            'x-forwarded-for' => implode(', ', $target_forwarded_for),
            'x-forwarded-host' => $target_forwarded_host,
            'x-forwarded-proto' => $target_forwarded_proto,
            'x-proxied-for' => $target_proxied_for
        );
    }

    public static function stream_headers_function($dynamic_config)
    {
        $header_filter = VounceAI_HTTP::create_curl_response_header_filter($dynamic_config);

        return function ($curl, $header_line) use ($header_filter) {
            if ($header_filter($header_line)) {
                header($header_line, false);
            }

            return strlen($header_line);
        };
    }

    public static function stream_response_function()
    {
        return function ($curl, $string) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Streaming proxied response body from authenticated Vounce AI backend; this is a full HTML document, not user-submitted post content, so wp_kses_post() would incorrectly strip <script>/<style> tags and HTML-encode JS syntax.
			echo $string;
			return strlen($string);
		};
    }

    public static function get_current_protocol($server_global, $wp_is_ssl)
    {
        $https = VounceAI_Util::array_fetch($server_global, 'HTTPS', 'off');
        if ($wp_is_ssl || !is_null($https) && $https !== 'off') {
            return 'https';
        }

        $request_scheme = VounceAI_Util::array_fetch($server_global, 'REQUEST_SCHEME');
        if (VounceAI_HTTP::is_valid_protocol($request_scheme)) {
            return $request_scheme;
        }

        $script_uri = VounceAI_Util::array_fetch($server_global, 'SCRIPT_URI');
        $script_uri_scheme = $script_uri !== null ? wp_parse_url($script_uri, PHP_URL_SCHEME) : null;
        if (VounceAI_HTTP::is_valid_protocol($script_uri_scheme)) {
            return $script_uri_scheme;
        }

        return 'http';
    }

    public static function determine_protocol($server_global, $wp_is_ssl)
    {
        $forwarded_proto = VounceAI_Util::array_fetch($server_global, 'HTTP_X_FORWARDED_PROTO');
        $first_valid_forwarded_proto = VounceAI_Util::array_fetch(
            array_values(
                array_filter(
                    VounceAI_HTTP::split_header_values($forwarded_proto),
                    array('VounceAI_HTTP', 'is_valid_protocol')
                )
            ),
            0
        );

        $request_scheme = VounceAI_Util::array_fetch($server_global, 'REQUEST_SCHEME');
        $script_uri = VounceAI_Util::array_fetch($server_global, 'SCRIPT_URI');
        $script_uri_scheme = $script_uri !== null ? wp_parse_url($script_uri, PHP_URL_SCHEME) : null;
        $https = VounceAI_Util::array_fetch($server_global, 'HTTPS', 'off');

        VounceAI_Logger::debug_var('VounceAI_HTTP::forwarded_proto', $forwarded_proto);
        VounceAI_Logger::debug_var('VounceAI_HTTP::first_valid_forwarded_proto', $first_valid_forwarded_proto);
        VounceAI_Logger::debug_var('VounceAI_HTTP::request_scheme', $request_scheme);
        VounceAI_Logger::debug_var('VounceAI_HTTP::script_uri', $script_uri);
        VounceAI_Logger::debug_var('VounceAI_HTTP::script_uri_scheme', $script_uri_scheme);
        VounceAI_Logger::debug_var('VounceAI_HTTP::https', $https);

        if ($first_valid_forwarded_proto) {
            return $first_valid_forwarded_proto;
        }

        return VounceAI_HTTP::get_current_protocol($server_global, $wp_is_ssl);
    }

    private static function is_valid_protocol($protocol)
    {
        return $protocol === 'http' || $protocol === 'https';
    }

    public static function convert_headers_to_curl($headers)
    {
        $req_headers = array();
        array_walk($headers, function (&$v, $k) use (&$req_headers) {
            $req_headers[] = $k . ": " . $v;
        });

        return $req_headers;
    }

    public static function stream_request(
        $target_method,
        $target_url,
        $target_user_agent,
        $current_headers,
        $current_protocol,
        $domain
    ) {
        header("X-vounceai-Plugin: 1", false);
        $dynamic_config = VounceAI_Config::read_vounceai_dynamic_config($domain);

        if (VounceAI_Config::use_curl()) {
            return VounceAI_HTTP::stream_request_curl(
                $target_method,
                $target_url,
                $target_user_agent,
                $current_headers,
                $current_protocol,
                $domain,
                $dynamic_config
            );
        } else {
            return VounceAI_HTTP::stream_request_wp_remote(
                $target_method,
                $target_url,
                $target_user_agent,
                $current_headers,
                $current_protocol,
                $domain,
                $dynamic_config
            );
        }
    }

    private static function stream_request_wp_remote(
        $target_method,
        $target_url,
        $target_user_agent,
        $current_headers,
        $current_protocol,
        $domain,
        $dynamic_config
    ) {
        $args = array(
            'method' => $target_method,
            'user-agent' => $target_user_agent,
            'redirection' => 0,
            'timeout' => 30,
            'headers' => array_merge(
                VounceAI_HTTP::prepare_request_headers($current_headers, $current_protocol, $domain, $dynamic_config),
                array(
                    'x-vounce-ai-wordpress-remote-request' => '1',
                    'accept-encoding' => null
                )
            )
        );
        if ($target_method == 'POST') {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Proxying the raw request body to the Vounce AI backend.
            $args['body'] = file_get_contents('php://input');
        }

        $resp = wp_remote_request($target_url, $args);
        if (is_wp_error($resp)) {
            $message = "Error proxying to '" . $target_url . "': " . $resp->get_error_message();
            VounceAI_Logger::warning($message);
            http_response_code(500);
            return array(false, $message);
        } else {
            http_response_code($resp['response']['code']);
            $response_headers = $resp['headers'];
            VounceAI_HTTP::set_response_headers($response_headers, $dynamic_config);
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Streaming proxied response body.
			echo $resp['body'];            
			return array(true, null);
        }
    }

    public static function prepare_request_headers($current_headers, $current_protocol, $domain, $dynamic_config)
    {
        $request_header_allow = VounceAI_Util::array_fetch($dynamic_config, 'request_header_allow', VounceAI_Config::VOUNCE_DEFAULT_REQUEST_HEADER_ALLOW);
        $request_header_add = VounceAI_Util::array_fetch($dynamic_config, 'request_header_add', VounceAI_Config::VOUNCE_DEFAULT_REQUEST_HEADER_ADD);
        $request_cookie_allow = VounceAI_Util::array_fetch($dynamic_config, 'request_cookie_allow', VounceAI_Config::VOUNCE_DEFAULT_REQUEST_COOKIE_ALLOW);

        $current_forwarded_for = VounceAI_Util::array_fetch($current_headers, 'x-forwarded-for');
        $current_forwarded_proto = VounceAI_Util::array_fetch($current_headers, 'x-forwarded-proto');
        $current_remote_ip = VounceAI_Util::array_fetch($_SERVER, 'REMOTE_ADDR');

        unset($current_headers['host']);

        $merged_headers = array_merge(
            VounceAI_HTTP::sanitize_cookies($current_headers, $request_cookie_allow),
            VounceAI_HTTP::get_forwarded_headers(
                $domain,
                $current_protocol,
                $current_forwarded_for,
                $current_forwarded_proto,
                $current_remote_ip
            ),
            VounceAI_HTTP::get_common_headers()
        );

        $target_headers = array();
        array_walk($merged_headers, function ($v, $k) use (&$target_headers, $request_header_allow) {
            if (preg_match($request_header_allow, $k)) {
                $target_headers[$k] = $v;
            }
        });

        foreach ($request_header_add as $key => $value) {
            $target_headers[$key] = $value;
        }

        $target_headers['x-vounce-folder-key'] = get_option(VounceAI_Config::VOUNCE_USER_API_KEY_KEY);

        return $target_headers;
    }

    private static function get_common_headers()
    {
        $backend_url = VounceAI_Config::target_backend_url();
        $backend_host = wp_parse_url($backend_url, PHP_URL_HOST);

        $headers = array(
            'host' => $backend_host,
            'x-vounce-ai-wordpress-plugin-version' => VounceAI_Config::VOUNCE_VERSION,
        );

        try {
            $os_info = implode(' ', array_map('php_uname', array('s', 'r', 'm')));
            $curl_version = curl_version();
            $headers = array_merge($headers, array(
                'x-vounce-ai-wordpress-wordpress-version' => VounceAI_Diagnostics::wordpress_version(),
                'x-vounce-ai-wordpress-php-version' => phpversion(),
                'x-vounce-ai-wordpress-curl-version' => $curl_version['version'],
                'x-vounce-ai-wordpress-ssl-version' => $curl_version['ssl_version'],
                'x-vounce-ai-wordpress-allow-public-addr-xff' => VounceAI_Config::allow_public_address_x_forwarded_for() ? '1' : '0',
                'x-vounce-ai-wordpress-os' => $os_info,
            ));
        } catch (Throwable $e) {
            VounceAI_Logger::warning('Failed to build diagnostic headers: ' . $e);
        }

        try {
            $headers['x-vounce-ai-wordpress-sni-support'] = VounceAI_Diagnostics::has_sni() ? '1' : '0';
        } catch (Throwable $e) {
            VounceAI_Logger::warning('Failed to build SNI diagnostic header: ' . $e);
        }

        return $headers;
    }

    public static function sanitize_cookies($headers, $request_cookie_allow)
    {
        $cookie_key = "Cookie";
        if (!array_key_exists($cookie_key, $headers)) {
            $cookie_key = "cookie";
            if (!array_key_exists($cookie_key, $headers)) {
                return $headers;
            }
        }

        $cookies_to_forward = VounceAI_Util::array_select_by_key(
            VounceAI_HTTP::cookie_array_from_string($headers[$cookie_key]),
            $request_cookie_allow
        );

        $headers[$cookie_key] = VounceAI_HTTP::cookie_string_from_array($cookies_to_forward);
        return $headers;
    }

    public static function cookie_array_from_string($cookie_string)
    {
        $cookie_kv_array = array();
        $cookie_flat_array = explode('; ', $cookie_string);
        foreach ($cookie_flat_array as $itm) {
            list($key, $val) = explode('=', $itm, 2);
            $cookie_kv_array[$key] = $val;
        }
        return $cookie_kv_array;
    }

    public static function set_response_headers($headers, $dynamic_config)
    {
        $header_filter = VounceAI_HTTP::create_response_header_filter($dynamic_config);

        foreach ($headers as $h_key => $h_value) {
            if ($header_filter($h_key)) {
                if (is_array($h_value)) {
                    foreach ($h_value as $header_item) {
                        header($h_key . ': ' . $header_item, false);
                    }
                } else {
                    header($h_key . ': ' . $h_value, false);
                }
            }
        }
    }

    private static function stream_request_curl(
        $target_method,
        $target_url,
        $target_user_agent,
        $current_headers,
        $current_protocol,
        $domain,
        $dynamic_config
    ) {
        return self::stream_request_wp_remote(
            $target_method,
            $target_url,
            $target_user_agent,
            $current_headers,
            $current_protocol,
            $domain,
            $dynamic_config
        );
    }

    private static function is_location_response_header_set()
    {
        $resp_headers = headers_list();
        foreach ($resp_headers as $value) {
            if (preg_match(VounceAI_HTTP::$location_header_regex, $value)) {
                return true;
            }
        }
        return false;
    }

    public static function is_extract_url_proxyable(
        $proxyable_url_set,
        $extract_regex,
        $match_position,
        $url
    ) {
        $matches = array();
        $does_match = preg_match(
            $extract_regex,
            $url,
            $matches
        );

        return $does_match && in_array($matches[1], $proxyable_url_set);
    }

    public static function is_confirmation_dialog($proxyable_url_set, $url_without_protocol)
    {
        return VounceAI_HTTP::is_extract_url_proxyable(
            $proxyable_url_set,
            VounceAI_HTTP::$form_confirmation_url_regex,
            1,
            $url_without_protocol
        );
    }

    public static function is_lightbox($proxyable_url_set, $url_without_protocol)
    {
        return VounceAI_HTTP::is_extract_url_proxyable(
            $proxyable_url_set,
            VounceAI_HTTP::$lightbox_url_regex,
            1,
            $url_without_protocol
        );
    }

    public static function is_variant($proxyable_url_set, $url_without_protocol)
    {
        return VounceAI_HTTP::is_extract_url_proxyable(
            $proxyable_url_set,
            VounceAI_HTTP::$variant_url_regex,
            1,
            $url_without_protocol
        );
    }

    public static function is_tracking_link($proxyable_url_set, $url_without_protocol)
    {
        return VounceAI_HTTP::is_extract_url_proxyable(
            $proxyable_url_set,
            "/^(.+)?\/(clkn|clkg)\/?/",
            1,
            $url_without_protocol
        );
    }

    public static function get_url_purpose($proxyable_url_set, $http_method, $url)
    {
        $host = wp_parse_url($url, PHP_URL_HOST);
        $path = rtrim(wp_parse_url($url, PHP_URL_PATH), '/');
        $url_without_protocol = $host . $path;

        VounceAI_Logger::debug_var('get_url_purpose $host', $host);
        VounceAI_Logger::debug_var('get_url_purpose $path', $path);
        VounceAI_Logger::debug_var('get_url_purpose $url_without_protocol', $url_without_protocol);

        if ($http_method == 'GET' && $path == '/_ubhc') {
            return 'HealthCheck';
        } elseif (preg_match("/^\/_ub\/[\w.-]/", $path)) {
            return "GenericProxyableRequest";
        } elseif ($http_method == "POST" &&
            preg_match("/^\/(fsn|fsg|fs)\/?$/", $path)) {
            return "SubmitLead";
        } elseif ($http_method == "GET" &&
              VounceAI_HTTP::is_tracking_link($proxyable_url_set, $url_without_protocol)) {
            return "TrackClick";
        } elseif (($http_method == "GET" || $http_method == "POST") &&
               (in_array($url_without_protocol, $proxyable_url_set) ||
                VounceAI_HTTP::is_confirmation_dialog($proxyable_url_set, $url_without_protocol) ||
                VounceAI_HTTP::is_lightbox($proxyable_url_set, $url_without_protocol) ||
                VounceAI_HTTP::is_variant($proxyable_url_set, $url_without_protocol))) {
            return "ViewLandingPage";
        } elseif ($http_method == "GET" && $path == VounceAI_HTTP::$pie_htc_url) {
            return "ViewLandingPage";
        } else {
            return null;
        }
    }

    private static function create_curl_response_header_filter($dynamic_config)
    {
        $blocklist_regex = '/^connection:/i';
        $config_headers_forwarded = VounceAI_Config::response_headers_forwarded();

        if ($config_headers_forwarded === array('*')) {
            return function ($header) use ($blocklist_regex) {
                return !preg_match($blocklist_regex, $header);
            };
        }

        $allowlist = array_merge($config_headers_forwarded, VounceAI_Util::array_fetch($dynamic_config, 'response_header_allow', array()));
        $allowlist_regex = '/^('.implode('|', $allowlist).'):/i';
        return function ($header) use ($blocklist_regex, $allowlist_regex) {
            return preg_match($allowlist_regex, $header) && !preg_match($blocklist_regex, $header);
        };
    }

    private static function create_response_header_filter($dynamic_config)
    {
        $config_headers_forwarded = VounceAI_Config::response_headers_forwarded();

        if ($config_headers_forwarded === array('*')) {
            return function ($header) {
                return strcasecmp($header, 'connection') !== 0;
            };
        }

        $allowlist = array_merge($config_headers_forwarded, VounceAI_Util::array_fetch($dynamic_config, 'response_header_allow', array()));

        return function ($header) use ($allowlist) {
            $header = strtolower($header);
            return $header !== 'connection' && in_array($header, $allowlist);
        };
    }
}
