<?php
if (!defined('ABSPATH')) {
    exit;
}


class VounceAI_Config
{
    const DYNAMIC_CONFIG_DEFAULT_TIMEOUT = 86400;
    const DYNAMIC_CONFIG_FAILURE_TIMEOUT = 1200;

    const VOUNCE_PLUGIN_NAME = 'vounce-ai-wordpress';
    const VOUNCE_CACHE_TIMEOUT_ENV_KEY = 'VOUNCE_WP_ROUTES_CACHE_EXP';
    const VOUNCE_USER_AGENT = 'Vounce AI WP Plugin 1.1.5';
    const VOUNCE_VERSION = '1.1.5';

    // WP Admin Pages
    const VOUNCE_AI_ADMIN_PAGE_MAIN = 'vounceai-pages';
    const VounceAI_ADMIN_PAGE_SETTINGS = 'vounceai-pages-settings';
    const VOUNCE_AI_ADMIN_PAGE_DIAGNOSTICS = 'vounceai-pages-diagnostics';

    // Option keys
    const VOUNCE_DYNAMIC_CONFIG_CACHE_KEY = 'vounce-dynamic-config-cache';
    const VOUNCE_ROUTES_CACHE_KEY = 'vounce-route-cache';
    const VOUNCE_TARGET_BACKEND_URL_KEY = 'vounce-target-backend-url';
    const VOUNCE_DYNAMIC_CONFIG_DOMAIN_KEY = 'vounce-dynamic-config-domain';
    const VOUNCE_AI_API_URL_KEY = 'vounce-api-url';
    const VOUNCE_AI_API_CLIENT_ID_KEY = 'vounce-api-client-id';
    const VOUNCE_USER_API_KEY_KEY = 'vounce-user-api-key';
    const VOUNCE_AUTHORIZED_DOMAINS_KEY = 'vounce-authorized-domains';
    const VOUNCE_HAS_AUTHORIZED_KEY = 'vounce-has-authorized';
    const VOUNCE_USER_ID_KEY = 'vounce-user-id';
    const VOUNCE_DOMAIN_ID_KEY = 'vounce-domain-id';
    const VOUNCE_DOMAIN_UUID_KEY = 'vounce-domain-uuid';
    const VOUNCE_CLIENT_ID_KEY = 'vounce-client-id';
    const VOUNCE_PROXY_ERROR_MESSAGE_KEY = 'vounce-proxy-error-message';
    const VOUNCE_ALLOW_PUBLIC_ADDRESS_X_FORWARDED_FOR = 'vounce-allow-public-address-x-forwarded-for';
    const VOUNCE_PLUGIN_VERSION_KEY = 'vounce-plugin-version';
    const VOUNCE_USE_CURL_KEY = 'vounce-use-curl';

    const VOUNCE_LOCK_NAME = 'vounce-sql-lock';

    const VOUNCE_RESPONSE_HEADERS_FORWARDED_KEY = 'vounce-response-headers-forwarded';

    const VOUNCE_DEFAULT_REQUEST_HEADER_ALLOW = '/^(?:Accept|Content-Type|Referer|User-Agent|If-None-Match|Host|X-Forwarded-.+|X-Proxied-For|X-vounce-ai-wordpress-.+|Cookie|Accept-Language|Origin|Access-Control-Request-Headers|Access-Control-Request-Method)$/i';
    const VOUNCE_DEFAULT_REQUEST_HEADER_ADD = array();
    const VOUNCE_DEFAULT_REQUEST_COOKIE_ALLOW = array('ubvs', 'ubpv', 'ubvt', 'hubspotutk');
    const VOUNCE_DEFAULT_RESPONSE_HEADER_ALLOW = array(
        'content-length',
        'content-location',
        'content-type',
        'location',
        'link',
        'set-cookie',
        'cf-ray',
        'cf-cache-status',
        'access-control-allow-origin',
        'access-control-allow-credentials',
        'access-control-allow-headers',
        'access-control-max-age'
    );

    public static function VOUNCE_option_defaults()
    {
        // All options, used by VounceAI_Diagnostics and deactivation hook
        // Arrays are not allowed in class constants, so use a function
        return array(
            VounceAI_Config::VOUNCE_DYNAMIC_CONFIG_CACHE_KEY => array(
                'request_header_allow' => VounceAI_Config::VOUNCE_DEFAULT_REQUEST_HEADER_ALLOW,
                'request_header_add' => VounceAI_Config::VOUNCE_DEFAULT_REQUEST_HEADER_ADD,
                'request_cookie_allow' => VounceAI_Config::VOUNCE_DEFAULT_REQUEST_COOKIE_ALLOW,
                'response_header_allow' => VounceAI_Config::VOUNCE_DEFAULT_RESPONSE_HEADER_ALLOW
            ),
            VounceAI_Config::VOUNCE_ROUTES_CACHE_KEY => array(),
            VounceAI_Config::VOUNCE_TARGET_BACKEND_URL_KEY => VounceAI_Config::default_target_backend_url(),
            VounceAI_Config::VOUNCE_DYNAMIC_CONFIG_DOMAIN_KEY => VounceAI_Config::default_dynamic_config_retrieval_domain(),
            VounceAI_Config::VOUNCE_AI_API_URL_KEY => VounceAI_Config::default_api_url(),
            VounceAI_Config::VOUNCE_AI_API_CLIENT_ID_KEY => VounceAI_Config::default_api_client_id(),
            VounceAI_Config::VOUNCE_USER_API_KEY_KEY => '',
            VounceAI_Config::VOUNCE_AUTHORIZED_DOMAINS_KEY => VounceAI_Config::default_authorized_domains(),
            VounceAI_Config::VOUNCE_HAS_AUTHORIZED_KEY => '',
            VounceAI_Config::VOUNCE_USER_ID_KEY => '',
            VounceAI_Config::VOUNCE_DOMAIN_ID_KEY => '',
            VounceAI_Config::VOUNCE_DOMAIN_UUID_KEY => '',
            VounceAI_Config::VOUNCE_CLIENT_ID_KEY => '',
            VounceAI_Config::VOUNCE_PROXY_ERROR_MESSAGE_KEY => '',
            VounceAI_Config::VOUNCE_ALLOW_PUBLIC_ADDRESS_X_FORWARDED_FOR => 0,
            VounceAI_Config::VOUNCE_USE_CURL_KEY => 1,
            VounceAI_Config::VOUNCE_PLUGIN_VERSION_KEY => VounceAI_Config::VOUNCE_VERSION,
            // headers are expected to be in lowercase to simplify filtering
            VounceAI_Config::VOUNCE_RESPONSE_HEADERS_FORWARDED_KEY => array(
                'x-vounceai-pageid',
                'x-vounceai-variant',
                'x-vounceai-visitorid'
            )
        );
    }

    public static function set_options_if_not_exist()
    {
        $VOUNCE_options = VounceAI_Config::VOUNCE_option_defaults();
        foreach ($VOUNCE_options as $key => $default) {
            if (!get_option($key)) {
                add_option($key, $default);
            }
        }
    }

    public static function is_local_wordpress()
    {
        $host = wp_parse_url(get_home_url(), PHP_URL_HOST);
        return in_array($host, array('localhost', '127.0.0.1', '::1')) || preg_match('/\.local$/i', $host);
    }

    public static function default_target_backend_url()
    {
        $url = getenv('VOUNCE_TARGET_BACKEND_URL');
        if ($url) {
            return $url;
        }
        return VounceAI_Config::is_local_wordpress() ? 'http://localhost:3001/api' : 'https://app.vounceai.com/api';
    }

    public static function target_backend_url()
    {
        $env_url = getenv('VOUNCE_TARGET_BACKEND_URL');
        if ($env_url) {
            return preg_replace('/\/sitemap\.xml\/?$/i', '', rtrim($env_url, '/'));
        }

        $url = get_option(VounceAI_Config::VOUNCE_TARGET_BACKEND_URL_KEY);
        if (!$url || ($url === 'http://localhost:3001/api' && !VounceAI_Config::is_local_wordpress())) {
            $url = 'https://app.vounceai.com/api';
        }

        return preg_replace('/\/sitemap\.xml\/?$/i', '', rtrim($url, '/'));
    }

    public static function default_dynamic_config_retrieval_domain()
    {
        $domain = getenv('VOUNCE_DYNAMIC_CONFIG_DOMAIN');
        return $domain ? $domain : 'wp-config.vounceaipages.com';
    }

    public static function default_api_url()
    {
        $url = getenv('VOUNCE_AI_API_URL');
        return $url ? $url : 'https://api.vounceai.com';
    }

    public static function default_api_client_id()
    {
        $client_id = getenv('VOUNCE_API_CLIENT_ID');
        return $client_id ? $client_id : '660a311881321b9d4e777993e50875dec5da9cc4ef44369d121544b21da52b92';
    }

    public static function default_authorized_domains()
    {
        $domains = getenv('VOUNCE_AUTHORIZED_DOMAINS');
        return $domains ? explode(',', $domains) : array();
    }



    public static function dynamic_config_retrieval_domain()
    {
        $domain = get_option(VounceAI_Config::VOUNCE_DYNAMIC_CONFIG_DOMAIN_KEY, VounceAI_Config::default_dynamic_config_retrieval_domain());

        return VounceAI_Config::add_domain_uuid_subdomain($domain);
    }

    private static function add_domain_uuid_subdomain($domain)
    {
        $subdomain = get_option(VounceAI_Config::VOUNCE_DOMAIN_UUID_KEY);

        if ($subdomain) {
            $domain = $subdomain . '.' . $domain;
        }

        return $domain;
    }

    public static function api_url()
    {
        return get_option(VounceAI_Config::VOUNCE_AI_API_URL_KEY, VounceAI_Config::default_api_url());
    }

    public static function api_client_id()
    {
        return get_option(VounceAI_Config::VOUNCE_AI_API_CLIENT_ID_KEY, VounceAI_Config::default_api_client_id());
    }

    public static function authorized_domains()
    {
        return get_option(VounceAI_Config::VOUNCE_AUTHORIZED_DOMAINS_KEY, VounceAI_Config::default_authorized_domains());
    }

    public static function has_authorized()
    {
        return (bool) get_option(VounceAI_Config::VOUNCE_HAS_AUTHORIZED_KEY);
    }

    public static function debug_loggging_enabled()
    {
        return (defined('VOUNCE_ENABLE_LOCAL_LOGGING') && VOUNCE_ENABLE_LOCAL_LOGGING);
    }

    public static function allow_public_address_x_forwarded_for()
    {
        return get_option(VounceAI_Config::VOUNCE_ALLOW_PUBLIC_ADDRESS_X_FORWARDED_FOR, 0) == 1;
    }

    public static function create_none_response()
    {
        return array(array('status' => 'NONE'));
    }

    public static function create_same_response($etag, $max_age)
    {
        return array(array('status' => 'SAME'), $etag, $max_age);
    }

    public static function create_new_response_proxyable_url_set($etag, $max_age, $proxyable_url_set)
    {
        return array(array('status' => 'NEW'), $etag, $max_age, $proxyable_url_set);
    }

    public static function create_new_response_dynamic_config($etag, $max_age, $request_header_allow, $request_header_add, $request_cookie_allow, $response_header_allow)
    {
        return array(array('status' => 'NEW'), $etag, $max_age, $request_header_allow, $request_header_add, $request_cookie_allow, $response_header_allow);
    }

    public static function create_failure_response($failure_message)
    {
        return array(
            array(
                'status' => 'FAILURE',
                'failure_message' => $failure_message
            )
        );
    }

    public static function use_curl()
    {
        return get_option(VounceAI_Config::VOUNCE_USE_CURL_KEY, 1) == 1;
    }

    public static function domain()
    {
        return wp_parse_url(get_home_url(), PHP_URL_HOST);
    }

    public static function domain_with_port()
    {
        $port = wp_parse_url(get_home_url(), PHP_URL_PORT);
        $host = wp_parse_url(get_home_url(), PHP_URL_HOST);
        if ($port) {
            return $host . ':' . $port;
        } else {
            return $host;
        }
    }

    public static function response_headers_forwarded()
    {
        return get_option(VounceAI_Config::VOUNCE_RESPONSE_HEADERS_FORWARDED_KEY);
    }

   public static function fetch_proxyable_url_set(
    $domain,
    $etag,
    $target_backend
)
{
    $folder_key = get_option(
        VounceAI_Config::VOUNCE_USER_API_KEY_KEY,
        ''
    );

    if (empty($folder_key)) {
        return VounceAI_Config::create_none_response();
    }

    if (!$domain) {

        $failure_message =
            'Domain not provided, not fetching sitemap.xml';

        VounceAI_Logger::warning(
            $failure_message
        );

        return VounceAI_Config::create_failure_response(
            $failure_message
        );
    }

    try {

        $url =
            rtrim(
                $target_backend,
                '/'
            ) .
            '/vounce/api/pages';

        VounceAI_Logger::debug(
            "Retrieving routes from '$url', etag: '$etag', host: '$domain'"
        );

        list(
            $data,
            $http_code,
            $header_size,
            $curl_error
        ) = VounceAI_Config::make_curl_request(
            $url,
            $domain,
            $etag
        );

        list(
            $etag,
            $max_age
        ) = VounceAI_Config::process_headers(
            $data,
            $header_size
        );

        if ($http_code == 200) {

            $body =
                substr(
                    $data,
                    $header_size
                );

            list(
                $success,
                $result
            ) =
                VounceAI_Config::url_list_from_sitemap(
                    $body
                );

            if ($success) {

                VounceAI_Logger::debug(
                    "Retrieved new routes, HTTP code: '$http_code'"
                );

                return VounceAI_Config::create_new_response_proxyable_url_set(
                    $etag,
                    $max_age,
                    $result
                );
            }

            $errors =
                join(
                    ', ',
                    $result
                );

            $failure_message =
                "An error occurred while processing pages, XML errors: '$errors'";

            VounceAI_Logger::warning(
                $failure_message
            );

            return VounceAI_Config::create_failure_response(
                $failure_message
            );
        }

        return VounceAI_Config::handle_non_200_http_response(
            $http_code,
            $etag,
            $max_age,
            $curl_error,
            'routes'
        );

    } catch (Exception $e) {

        $failure_message =
            'An error occurred while retrieving routes; Error: ' .
            $e->getMessage();

        VounceAI_Logger::warning(
            $failure_message
        );

        return VounceAI_Config::create_failure_response(
            $failure_message
        );
    }
}

    public static function url_list_from_sitemap($string)
    {
        if (is_null($string)) {
            return array(false, array('input is null'));
        }

        if (!VounceAI_Diagnostics::is_xml_installed()) {
            return array(false, array('xml extension is not installed'));
        }

        $use_internal_errors = libxml_use_internal_errors(true);
        $sitemap = simplexml_load_string($string);

        if ($sitemap !== false) {
            libxml_use_internal_errors($use_internal_errors);
            $urls = array();

            // Valid XML that is not a valid sitemap.xml will be considered an empty sitemap.xml.
            // We have no easy way to tell the difference between the two.
            if (isset($sitemap->url)) {
                foreach ($sitemap->url as $sitemap_url) {
                    if (isset($sitemap_url->loc)) {
                        $url = (string) $sitemap_url->loc;
                        // URLs come in with protocol and trailing slash, we need just host and path with no
                        // trailing slash internally.
                        $urls[] = wp_parse_url($url, PHP_URL_HOST) . rtrim(wp_parse_url($url, PHP_URL_PATH), '/');
                    }
                }
            }

            return array(true, $urls);
        } else {
            // libXMLError has no default string representation, so keep only scalar details.
            $errors = array_map(function ($error) {
                return sprintf(
                    '%1$s on line %2$d, column %3$d',
                    sanitize_text_field($error->message),
                    absint($error->line),
                    absint($error->column)
                );
            }, libxml_get_errors());
            // Return what we tried to parse for debugging
            $errors[] = "XML content: {$string}";
            libxml_use_internal_errors($use_internal_errors);
            return array(false, $errors);
        }
    }

    public static function read_vounceai_domain_info($domain, $expire_now = false)
{
    // Bail out if curl is not installed to prevent fatal error
    if (!VounceAI_Diagnostics::is_curl_installed()) {
        return array();
    }

    // Do not contact Vounce services until the user has explicitly configured a Folder Key.
    $folder_key = get_option(
        VounceAI_Config::VOUNCE_USER_API_KEY_KEY,
        ''
    );

    if (empty($folder_key)) {
        return array(
            'proxyable_url_set' => array(),
            'proxyable_url_set_fetched_at' => null,
            'failure_message' => '',
            'last_status' => 'NONE',
        );
    }

    $proxyable_url_set = null;
    $cache_max_time_default = 0;

    $target_backend = VounceAI_Config::target_backend_url();

    $domains_info = get_option(
        VounceAI_Config::VOUNCE_ROUTES_CACHE_KEY,
        array()
    );

    if (!is_array($domains_info)) {
        $domains_info = array();
    }

    $domain_info = VounceAI_Util::array_fetch(
        $domains_info,
        $domain,
        array()
    );

    $proxyable_url_set = VounceAI_Util::array_fetch(
        $domain_info,
        'proxyable_url_set'
    );

    $proxyable_url_set_fetched_at = VounceAI_Util::array_fetch(
        $domain_info,
        'proxyable_url_set_fetched_at'
    );

    $proxyable_url_set_cache_timeout = VounceAI_Util::array_fetch(
        $domain_info,
        'proxyable_url_set_cache_timeout'
    );

    $proxyable_url_set_etag = VounceAI_Util::array_fetch(
        $domain_info,
        'proxyable_url_set_etag'
    );

    $cache_max_time = is_null(
        $proxyable_url_set_cache_timeout
    )
        ? $cache_max_time_default
        : $proxyable_url_set_cache_timeout;

    $current_time = time();

    if (
        $expire_now ||
        is_null($proxyable_url_set) ||
        (
            $current_time -
            $proxyable_url_set_fetched_at >
            $cache_max_time
        )
    ) {
        try {
            $can_fetch = VounceAI_Util::get_lock();

            VounceAI_Logger::debug(
                'Locking: ' .
                $can_fetch
            );

            if ($can_fetch) {

                $fetch_etag =
                    $expire_now
                    ? null
                    : $proxyable_url_set_etag;

                $result_array =
                    VounceAI_Config::fetch_proxyable_url_set(
                        $domain,
                        $fetch_etag,
                        $target_backend
                    );

                list(
                    $routes_status,
                    $etag,
                    $max_age,
                    $proxyable_url_set_new
                ) = [
                    $result_array[0] ?? null,
                    $result_array[1] ?? null,
                    $result_array[2] ?? null,
                    $result_array[3] ?? null
                ];

                if (
                    $routes_status['status'] ===
                    'NEW'
                ) {
                    $domain_info['proxyable_url_set'] =
                        $proxyable_url_set_new;

                    $domain_info['proxyable_url_set_etag'] =
                        $etag;

                    $domain_info['proxyable_url_set_cache_timeout'] =
                        $max_age;

                } elseif (
                    $routes_status['status'] ===
                    'SAME'
                ) {

                    $domain_info['proxyable_url_set_cache_timeout'] =
                        $max_age;

                } elseif (
                    $routes_status['status'] ===
                    'NONE'
                ) {

                    $domain_info['proxyable_url_set'] =
                        array();

                    $domain_info['proxyable_url_set_etag'] =
                        null;

                } elseif (
                    $routes_status['status'] ===
                    'FAILURE'
                ) {

                    VounceAI_Logger::warning(
                        'Route fetching failed'
                    );
                }

                $domain_info['proxyable_url_set_fetched_at'] =
                    $current_time;

                $domain_info['last_status'] =
                    $routes_status['status'];

                if (
                    $routes_status['status'] ===
                    'FAILURE'
                ) {
                    $domain_info['failure_message'] =
                        $routes_status['failure_message'];
                }

                $domains_info[$domain] =
                    $domain_info;
				$dynamic_config['request_header_allow'] =
				array_map( 'sanitize_text_field', (array) $dynamic_config['request_header_allow'] );

			$dynamic_config['request_header_add'] =
				array_map( 'sanitize_text_field', (array) $dynamic_config['request_header_add'] );

			$dynamic_config['request_cookie_allow'] =
				array_map( 'sanitize_text_field', (array) $dynamic_config['request_cookie_allow'] );

			$dynamic_config['response_header_allow'] =
				array_map( 'sanitize_text_field', (array) $dynamic_config['response_header_allow'] );
                update_option(
                    VounceAI_Config::VOUNCE_ROUTES_CACHE_KEY,
                    $domains_info,
                    false
                );
            }
        } catch (Exception $e) {

            VounceAI_Logger::warning(
                'Could not update sitemap: ' .
                $e
            );
        }

        $release_result =
            VounceAI_Util::release_lock();

        VounceAI_Logger::debug(
            'Unlocking: ' .
            $release_result
        );
    }

    return VounceAI_Util::array_select_by_key(
        $domain_info,
        array(
            'proxyable_url_set',
            'proxyable_url_set_fetched_at',
            'failure_message',
            'last_status'
        )
    );
}

    // We are using a fetched dynamic config to retrieve information
    // such that we decide what request headers to allow and add,
    // as well as what response headers and request cookies to allow.
   public static function read_vounceai_dynamic_config($domain)
{
    // Check if curl is installed to prevent fatal error
    if (!VounceAI_Diagnostics::is_curl_installed()) {
        return array();
    }

    // Do not contact Vounce services until the user has explicitly configured a Folder Key.
    $folder_key = get_option(
        VounceAI_Config::VOUNCE_USER_API_KEY_KEY,
        ''
    );

    if (empty($folder_key)) {
        return array(
            'request_header_allow'  => VounceAI_Config::VOUNCE_DEFAULT_REQUEST_HEADER_ALLOW,
            'request_header_add'    => VounceAI_Config::VOUNCE_DEFAULT_REQUEST_HEADER_ADD,
            'request_cookie_allow'  => VounceAI_Config::VOUNCE_DEFAULT_REQUEST_COOKIE_ALLOW,
            'response_header_allow' => VounceAI_Config::VOUNCE_DEFAULT_RESPONSE_HEADER_ALLOW,
        );
    }

    $cache_max_time_default = VounceAI_Config::DYNAMIC_CONFIG_DEFAULT_TIMEOUT;
    $dynamic_config = get_option(
        VounceAI_Config::VOUNCE_DYNAMIC_CONFIG_CACHE_KEY,
        array()
    );

    if (!is_array($dynamic_config)) {
        $dynamic_config = array();
    }

    $dynamic_config_fetched_at = VounceAI_Util::array_fetch(
        $dynamic_config,
        'fetched_at'
    );

    $dynamic_config_cache_timeout = VounceAI_Util::array_fetch(
        $dynamic_config,
        'cache_timeout'
    );

    $dynamic_config_etag = VounceAI_Util::array_fetch(
        $dynamic_config,
        'etag'
    );

    $cache_max_time = is_null(
        $dynamic_config_cache_timeout
    )
        ? $cache_max_time_default
        : $dynamic_config_cache_timeout;

    if (
        isset($dynamic_config['last_status']) &&
        (
            $dynamic_config['last_status'] === 'FAILURE' ||
            $dynamic_config['last_status'] === 'NONE'
        )
    ) {
        $cache_max_time =
            VounceAI_Config::DYNAMIC_CONFIG_FAILURE_TIMEOUT;
    }

    $current_time = time();

    if (
        is_null($dynamic_config_fetched_at) ||
        (
            $current_time -
            $dynamic_config_fetched_at >
            $cache_max_time
        )
    ) {
        try {
            $can_fetch = VounceAI_Util::get_lock();

            VounceAI_Logger::debug(
                'Locking: ' .
                $can_fetch
            );

            if ($can_fetch) {

                $result_array =
                    VounceAI_Config::fetch_dynamic_config(
                        $domain,
                        $dynamic_config_etag
                    );

                list(
                    $routes_status,
                    $etag,
                    $max_age,
                    $request_header_allow_new,
                    $request_header_add_new,
                    $request_cookie_allow_new,
                    $response_header_allow_new
                ) = [
                    $result_array[0] ?? null,
                    $result_array[1] ?? null,
                    $result_array[2] ?? null,
                    $result_array[3] ?? null,
                    $result_array[4] ?? null,
                    $result_array[5] ?? null,
                    $result_array[6] ?? null
                ];

                if (
                    $routes_status['status'] ===
                    'NEW'
                ) {

                    $dynamic_config['request_header_allow'] =
                        $request_header_allow_new;

                    $dynamic_config['request_header_add'] =
                        $request_header_add_new;

                    $dynamic_config['request_cookie_allow'] =
                        $request_cookie_allow_new;

                    $dynamic_config['response_header_allow'] =
                        $response_header_allow_new;

                    $dynamic_config['etag'] =
                        $etag;

                    $dynamic_config['cache_timeout'] =
                        $max_age;

                } elseif (
                    $routes_status['status'] ===
                    'SAME'
                ) {

                    $dynamic_config['cache_timeout'] =
                        $max_age;

                } elseif (
                    $routes_status['status'] ===
                    'FAILURE' ||
                    $routes_status['status'] ===
                    'NONE'
                ) {

                    VounceAI_Logger::warning(
                        'Not updating the dynamic config: Fetching failed or 404 was returned'
                    );

                } else {

                    VounceAI_Logger::warning(
                        "Unknown response from dynamic config fetcher: '{$routes_status['status']}'"
                    );
                }

                $dynamic_config['fetched_at'] =
                    $current_time;

                $dynamic_config['last_status'] =
                    $routes_status['status'];

                if (
                    $routes_status['status'] ===
                    'FAILURE'
                ) {
                    $dynamic_config['failure_message'] =
                        $routes_status['failure_message'];
                }

                update_option(
                    VounceAI_Config::VOUNCE_DYNAMIC_CONFIG_CACHE_KEY,
                    $dynamic_config,
                    false
                );
            }

        } catch (Exception $e) {

            VounceAI_Logger::warning(
                'Could not update dynamic config: ' .
                $e
            );

            $dynamic_config['last_status'] =
                'FAILURE';

            $dynamic_config['failure_message'] =
                $e->getMessage();

            update_option(
                VounceAI_Config::VOUNCE_DYNAMIC_CONFIG_CACHE_KEY,
                $dynamic_config,
                false
            );
        }

        $release_result =
            VounceAI_Util::release_lock();

        VounceAI_Logger::debug(
            'Unlocking: ' .
            $release_result
        );
    }

    return VounceAI_Util::array_select_by_key(
        $dynamic_config,
        array(
            'request_header_allow',
            'request_header_add',
            'request_cookie_allow',
            'response_header_allow'
        )
    );
}

 private static function make_curl_request($url, $domain, $etag)
{
    $headers = array(
        'x-forwarded-host' => $domain,
        'x-vounce-folder-key' => get_option(VounceAI_Config::VOUNCE_USER_API_KEY_KEY),
    );

    if (!empty($etag)) {
        $headers['if-none-match'] = $etag;
    }

    $response = wp_remote_get(
        $url,
        array(
            'timeout'     => 5,
            'redirection' => 0,
            'user-agent'  => VounceAI_Config::VOUNCE_USER_AGENT,
            'headers'     => $headers,
        )
    );

    if (is_wp_error($response)) {
        return array(
            '',
            0,
            0,
            $response->get_error_message()
        );
    }

    $http_code = wp_remote_retrieve_response_code($response);
    $response_headers = wp_remote_retrieve_headers($response);
    $body = wp_remote_retrieve_body($response);

    // Reconstruct raw header string to preserve existing logic.
    $header_string = '';

    foreach ($response_headers as $key => $value) {
        $header_string .= $key . ': ' . $value . "\r\n";
    }

    $data = $header_string . "\r\n" . $body;
    $header_size = strlen($header_string . "\r\n");

    return array(
        $data,
        $http_code,
        $header_size,
        null
    );
}

    private static function process_headers($data, $header_size)
    {
        $headers = $data !== null ? substr($data, 0, $header_size) : '';
        $etag = null;
        $max_age = null;

        $matches = array();
        $does_match = preg_match('/ETag: (\S+)/is', $headers, $matches);
        if ($does_match) {
            $etag = $matches[1];
        }

        $matches = array();
        $does_match = preg_match('/Cache-Control: max-age=(\S+)/is', $headers, $matches);
        if ($does_match) {
            $max_age = $matches[1];
        }

        // Make sure Cache-Control header is numeric to avoid errors later on when it is used for comparison
        if (is_numeric($max_age)) {
            $max_age = (int) $max_age;
        } else {
            $max_age = null;
        }

        return array($etag, $max_age);
    }
	


    public static function fetch_dynamic_config($domain, $etag)
    {
			
		 $folder_key = get_option(
				VounceAI_Config::VOUNCE_USER_API_KEY_KEY,
				''
			);

			if ( empty( $folder_key ) ) {
				return VounceAI_Config::create_none_response();
			}

        if (!$domain) {
            $failure_message = 'Domain not provided, not fetching dynamic config';
            VounceAI_Logger::warning($failure_message);
            return VounceAI_Config::create_failure_response($failure_message);
        }

        try {
            $url = 'http://' . VounceAI_Config::dynamic_config_retrieval_domain() . '/v' . VounceAI_Config::VOUNCE_VERSION;
            VounceAI_Logger::debug("Retrieving dynamic config from '$url', etag: '$etag', host: '$domain'");

            list($data, $http_code, $header_size, $curl_error) = VounceAI_Config::make_curl_request($url, $domain, $etag);
            list($etag, $max_age) = VounceAI_Config::process_headers($data, $header_size);

            if ($http_code == 200) {
                $body = substr($data, $header_size);
                $decoded_body = json_decode($body, true);

                if (json_last_error() == JSON_ERROR_NONE) {
                    VounceAI_Logger::debug("Retrieved new dynamic config, HTTP code: '$http_code'");
                    return VounceAI_Config::create_new_response_dynamic_config(
                        $etag,
                        $max_age,
                        $decoded_body['request_header_allow'] ?? null,
                        $decoded_body['request_header_add'] ?? null,
                        $decoded_body['request_cookie_allow'] ?? null,
                        $decoded_body['response_header_allow'] ?? null
                    );
                } else {
                    $failure_message = "An error occurred while processing dynamic config, JSON errors: " . json_last_error_msg();
                    VounceAI_Logger::warning($failure_message);
                    return VounceAI_Config::create_failure_response($failure_message);
                }
            }

            return VounceAI_Config::handle_non_200_http_response($http_code, $etag, $max_age, $curl_error, 'dynamic config');
        } catch (Exception $e) {
            $failure_message = "An error occurred while retrieving dynamic config; Error: " . $e->getMessage();
            VounceAI_Logger::warning($failure_message);
            return VounceAI_Config::create_failure_response($failure_message);
        }
    }

    public static function handle_non_200_http_response($http_code, $etag, $max_age, $curl_error, $context)
    {
        if ($http_code == 304) {
            VounceAI_Logger::debug("$context have not changed, HTTP code: '$http_code'");
            return VounceAI_Config::create_same_response($etag, $max_age);
        }

        if ($http_code == 404) {
            VounceAI_Logger::debug("No $context to retrieve, HTTP code: '$http_code'");
            return VounceAI_Config::create_none_response();
        }

        $failure_message = "An error occurred while retrieving $context;HTTP code: '$http_code';
        Error: " . $curl_error;
        VounceAI_Logger::warning($failure_message);
        return VounceAI_Config::create_failure_response($failure_message);
    }

    public static function is_authorized_domain($domain0)
    {
        $pieces = explode(':', $domain0);
        $domain = $pieces[0];
        return in_array($domain, VounceAI_Config::authorized_domains());
    }

    public static function update_authorization_options($domains, $data)
    {
        update_option(VounceAI_Config::VOUNCE_USER_ID_KEY, $data['user_id']);
        update_option(VounceAI_Config::VOUNCE_DOMAIN_ID_KEY, $data['domain_id']);
        update_option(VounceAI_Config::VOUNCE_DOMAIN_UUID_KEY, $data['domain_uuid']);
        update_option(VounceAI_Config::VOUNCE_CLIENT_ID_KEY, $data['client_id']);
        update_option(VounceAI_Config::VOUNCE_AUTHORIZED_DOMAINS_KEY, $domains);
        update_option(VounceAI_Config::VOUNCE_HAS_AUTHORIZED_KEY, true);
    }

    public static function int_min()
    {
        return (PHP_INT_MAX * -1) - 1;
    }
}
