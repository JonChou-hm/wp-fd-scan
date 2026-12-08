<?php

class VounceAI_Diagnostics
{
    const SUPPORTED_PHP_VERSION = '8.0';
    const SUPPORTED_WP_VERSION = '6.0';

    public static function checks($domain, $domain_info)
    {
        return array_merge(self::domain_checks($domain, $domain_info), self::system_checks());
    }

    public static function domain_checks($domain, $domain_info)
    {
        $dynamic_config = get_option(VounceAI_Config::VOUNCE_DYNAMIC_CONFIG_CACHE_KEY, array());
        $uuid = get_option(VounceAI_Config::VOUNCE_DOMAIN_UUID_KEY, '');

        $result = array(
            'Folder Key Configured'  => (bool) get_option(VounceAI_Config::VOUNCE_USER_API_KEY_KEY),
            'Can Fetch Page Listing'  => VounceAI_Diagnostics::last_status_success($domain_info)
        );

        if (VounceAI_Config::has_authorized()) {
            $result['Domain UUID'] = $uuid !== '';
        }

        if (isset($dynamic_config['last_status'])) {
            $result['Dynamic Config Retrieval'] = $dynamic_config['last_status'] !== 'FAILURE';
        }

        return $result;
    }

    public static function system_checks()
    {
        return array(
            'Curl Support'                => self::is_curl_installed(),
            'XML Support'                 => self::is_xml_installed(),
            'Permalink Structure'         => get_option('permalink_structure', '') !== '',
            'Supported PHP Version'       => version_compare(
                phpversion(),
                VounceAI_Diagnostics::SUPPORTED_PHP_VERSION,
                '>='
            ),
            'Supported Wordpress Version' => version_compare(
                VounceAI_Diagnostics::wordpress_version(),
                VounceAI_Diagnostics::SUPPORTED_WP_VERSION,
                '>='
            ),
            'SNI Support' => self::has_sni(),
        );
    }

    public static function has_sni()
    {
        return defined('OPENSSL_TLSEXT_SERVER_NAME') && OPENSSL_TLSEXT_SERVER_NAME;
    }

    public static function is_curl_installed()
    {
        return function_exists('curl_init');
    }

    public static function is_xml_installed()
    {
        return function_exists('simplexml_load_string');
    }

    public static function should_show_warning($domain, $domain_info)
    {
        $domain_issue = in_array(false, self::domain_checks($domain, $domain_info));
        $system_issue = in_array(false, self::system_checks());
        if (VounceAI_Config::has_authorized()) {
            return $domain_issue || $system_issue;
        } else {
            return $system_issue;
        }
    }

    /**
     * Format a variable as condensed human-readable output
     * Example: non-assoc arrays are output as [foo, bar] and assoc looks like
     * [
     *     foo: 'bar'
     *     baz: NULL
     * ]
     * @param mixed $var
     * @param int $level
     * @return string
     */
    private static function pp($var, $level = 1)
    {
        $str = '';
        if (is_array($var)) {
            $simple = empty($var) ? true : array_keys($var) === range(0, count($var) -1);
            $str .= '[';
            if ($simple) {
                $str .= implode(', ', $var);
            } else {
                foreach ($var as $key => $value) {
                    $str .= "\n" . str_repeat('  ', $level) . "$key: " . self::pp($value, $level + 1);
                }
            }
            $str .= ']';
        } else {
            $str = var_export($var, true);
        }
        return $str;
    }

    public static function details($domain, $domain_info)
    {
        return array(
        'PHP Version'             => phpversion(),
        'WordPress Version'       => VounceAI_Diagnostics::wordpress_version(),
        'vounceai Plugin Version' => '1.0',
        'Checks'                  => self::pp(VounceAI_Diagnostics::checks($domain, $domain_info)),
        'Options'                 => self::pp(VounceAI_Diagnostics::ub_options()),
        'Permalink Structure'     => get_option('permalink_structure', ''),
        'Domain'                  => $domain,
        'Folder Key Set'          => self::pp((bool) get_option(VounceAI_Config::VOUNCE_USER_API_KEY_KEY)),
        'Has Authorized'          => self::pp(VounceAI_Config::has_authorized()),
        'Active Plugins'          => self::pp(get_option('active_plugins')),
        'Plugin Details'          => self::pp(get_plugins()),
        'Curl Version'            => self::pp(VounceAI_Diagnostics::curl_version()),
        'SNI Support'             => self::has_sni(),
        'Configuration Options'   => self::pp(self::phpConfig()),
        'Extensions'              => self::pp(get_loaded_extensions()),
        'Operating System'        => php_uname(),
        );
    }

    private static function phpConfig()
    {
        return ini_get_all(null, false);
    }

    private static function ub_options()
    {
        $ub_options = array();
        array_walk(VounceAI_Config::VOUNCE_option_defaults(), function ($v, $k) use (&$ub_options) {
            $ub_options[$k] = get_option($k, $v);
        });
        return $ub_options;
    }

    private static function curl_version()
    {
        if (function_exists('curl_version')) {
            return curl_version();
        } else {
            return 'N/A';
        }
    }

    public static function wordpress_version()
    {
        global $wp_version;
        return $wp_version;
    }

    private static function last_status_success($domain_info)
    {
        $last_status = VounceAI_Util::array_fetch($domain_info, 'last_status');
        return $last_status !== null && $last_status !== 'FAILURE';
    }

    /**
     * Perform a sitemap request with default parameters to test communication with vounceai
     * @return array
     */
    public static function testSiteMapRequest()
    {
        $res = VounceAI_Config::fetch_proxyable_url_set(VounceAI_Config::domain(), null, VounceAI_Config::target_backend_url());
        if (!is_array($res) || !isset($res[0])) {
            return array(
                'status' => 'ERROR',
                'result' => var_export($res, true),
            );
        }
        return $res[0];
    }

    /**
     * Retrieve environment details relevant at plugin activation time
     * @return array
     */
    public static function installationDetails()
    {
        return array(
            'php'                 => phpversion(),
            'wordpress'           => VounceAI_Diagnostics::wordpress_version(),
            'plugin_version'      => '1.0',
            'curl_installed'      => self::is_curl_installed(),
            'xml_installed'       => self::is_xml_installed(),
            'sni_support'         => self::has_sni(),
            'permalink_structure' => get_option('permalink_structure'),
            'domain'              => VounceAI_Config::domain(),
            'active_plugins'      => get_option('active_plugins'),
            'curl_version'        => VounceAI_Diagnostics::curl_version(),
            'php_config' => VounceAI_Util::array_select_by_key(
                self::phpConfig(),
                array(
                    'allow_url_fopen', 'cgi.discard_path', 'cgi.fix_pathinfo', 'curl.cainfo', 'default_charset',
                    'default_socket_timeout', 'disable_functions', 'display_errors', 'error_reporting',
                    'enable_post_data_reading', 'file_uploads', 'implicit_flush', 'memory_limit', 'max_execution_time',
                    'max_input_time', 'opcache.enable', 'openssl.cafile', 'openssl.capath', 'output_buffering',
                    'output_encoding', 'output_handler', 'post_max_size', 'short_open_tag', 'upload_max_filesize',
                )
            ),
            'php_extensions'      => get_loaded_extensions(),
            'os'                  => php_uname(),
        );
    }
}
