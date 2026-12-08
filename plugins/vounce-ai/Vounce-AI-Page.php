<?php
if (!defined('ABSPATH')) {
    exit;
}


/*
Plugin Name: Vounce AI
Plugin URI: https://vounceai.com
Description: Publish Vounce AI to WordPress.
Version: 1.1.6
Author: Vounce AI
License: GPLv2 or later
Text Domain: vounce-ai
Requires PHP: 8.0
Requires at least: 6.0
Tested up to: 7.0
*/

require_once dirname(__FILE__) . '/VounceAI_Compatibility.php';
require_once dirname(__FILE__) . '/VounceAI_Diagnostics.php';
require_once dirname(__FILE__) . '/VounceAI_Util.php';
require_once dirname(__FILE__) . '/VounceAI_Config.php';
require_once dirname(__FILE__) . '/VounceAI_Logger.php';
require_once dirname(__FILE__) . '/VounceAI_HTTP.php';
require_once dirname(__FILE__) . '/VounceAI_Icon.php';
require_once dirname(__FILE__) . '/VounceAI_WP_List_Table.php';
require_once dirname(__FILE__) . '/VounceAI_Page_Table.php';
require_once dirname(__FILE__) . '/VounceAI_Template.php';

register_activation_hook(__FILE__, function () {
    VounceAI_Config::set_options_if_not_exist();
});

register_deactivation_hook(__FILE__, function () {
    foreach (VounceAI_Config::VOUNCE_option_defaults() as $key => $value_not_needed) {
        delete_option($key);
    }
});

add_action('init', function () {
    VounceAI_Logger::setup_logger();

    $domain = VounceAI_Config::domain();

    // Access is controlled by the Folder Key validated against the backend.
    // If no folder key has been saved yet, there is nothing to proxy.
    if (!get_option(VounceAI_Config::VOUNCE_USER_API_KEY_KEY)) {
        VounceAI_Logger::info('No Folder Key configured; plugin is inactive.');
        return;
    }

    VounceAI_Logger::debug_var('domain', $domain);

    $start = microtime(true);

    // $current_* = request from client to WordPress
    // $target_*  = request from WordPress to Page Server

    $current_protocol = VounceAI_HTTP::get_current_protocol($_SERVER, is_ssl());
    $current_method = strtoupper(
        sanitize_key(
            wp_unslash(
                VounceAI_Util::array_fetch(
                    $_SERVER,
                    'REQUEST_METHOD',
                    'GET'
                )
            )
        )
    );
    if (
        ! in_array(
            $current_method,
            array( 'GET', 'POST', 'HEAD', 'OPTIONS', 'PUT', 'PATCH', 'DELETE' ),
            true
        )
    ) {
        $current_method = 'GET';
    }

    $current_path = esc_url_raw(
        wp_unslash(
            VounceAI_Util::array_fetch(
                $_SERVER,
                'REQUEST_URI',
                '/'
            )
        )
    );
    if ( '' === $current_path || '/' !== substr( $current_path, 0, 1 ) ) {
        $current_path = '/';
    }
    $current_url = $current_protocol . '://' . $domain . $current_path;
    $current_user_agent = substr(
        sanitize_text_field(
            wp_unslash(
                VounceAI_Util::array_fetch(
                    $_SERVER,
                    'HTTP_USER_AGENT',
                    ''
                )
            )
        ),
        0,
        500
    );

    VounceAI_Logger::debug_var('current_protocol', $current_protocol);
    VounceAI_Logger::debug_var('current_method', $current_method);
    VounceAI_Logger::debug_var('current_path', $current_path);
    VounceAI_Logger::debug_var('current_url', $current_url);
    VounceAI_Logger::debug_var('current_user_agent', $current_user_agent);

    $target_backend = VounceAI_Config::target_backend_url();
    $target_url = rtrim($target_backend, '/') . $current_path;

    VounceAI_Logger::debug_var('target_backend', $target_backend);
    VounceAI_Logger::debug_var('target_url', $target_url);

    // Proxy /clone-images/ requests directly to the Node.js image server.
    // Generated pages reference images with relative paths like /clone-images/...
    // When viewed via WordPress, the browser resolves these against the WP domain,
    // so we must intercept and proxy them to the Vounce AI backend.
    if ($current_method === 'GET' && strpos($current_path, '/clone-images/') === 0) {
        $target_backend = VounceAI_Config::target_backend_url();
        $image_target_url = rtrim($target_backend, '/') . $current_path;
        VounceAI_Logger::debug("Proxying clone-image request: $current_path to $image_target_url");
		$response = wp_remote_get(
		$image_target_url,
		array(
			'headers' => array(
				'x-vounce-folder-key' =>
					get_option(
						VounceAI_Config::VOUNCE_USER_API_KEY_KEY
					),
			),
			'timeout'    => 15,
			'redirection' => 0,
		)
	);

	if ( is_wp_error( $response ) ) {

		VounceAI_Logger::warning(
			sprintf(
				'clone-image proxy failed for %s: %s',
				$image_target_url,
				$response->get_error_message()
			)
		);

		http_response_code( 502 );
		exit;

	} else {

		$http_code = wp_remote_retrieve_response_code(
			$response
		);

		$mime_type = wp_remote_retrieve_header(
			$response,
			'content-type'
		);

		$image_data = wp_remote_retrieve_body(
			$response
		);

		http_response_code(
			$http_code
		);

		if ( ! empty( $mime_type ) ) {
			header(
				'Content-Type: ' .
				sanitize_text_field(
					$mime_type
				)
			);
		}

		header(
			'Cache-Control: public, max-age=86400'
		);

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary image data returned from authenticated Vounce service.
		echo $image_data;
		exit;
	}
        
    }
	
    $domain_info = VounceAI_Config::read_vounceai_domain_info($domain, false);
    $proxyable_url_set = VounceAI_Util::array_fetch($domain_info, 'proxyable_url_set', array());

    ////////////////////

    $url_purpose = VounceAI_HTTP::get_url_purpose(
        $proxyable_url_set,
        $current_method,
        $current_url
    );
    if ($url_purpose == null) {
        VounceAI_Logger::debug("ignoring request to URL " . $current_url);
    } elseif (is_user_logged_in() && VounceAI_Util::is_wordpress_preview($_GET)) {
        VounceAI_Logger::debug("Serving Wordpress Preview instead of landing page on root");
    } elseif ($url_purpose == 'HealthCheck') {
        $http_host = sanitize_text_field(
            wp_unslash(
                VounceAI_Util::array_fetch(
                    $_SERVER,
                    'HTTP_HOST',
                    ''
                )
            )
        );

        if (VounceAI_Config::domain_with_port() !== $http_host) {
            http_response_code(412);
        }

        header('Content-Type: application/json');
        $version = VounceAI_Config::VOUNCE_VERSION;
        echo wp_json_encode(
            array(
                'VOUNCE_wordpress' => array(
                    'version' => $version,
                ),
            )
        );
        exit(0);
    } else {
        // Disable caching plugins. This should take care of:
        //   - W3 Total Cache
        //   - WP Super Cache
        //   - ZenCache (Previously QuickCache)
        if (!defined('DONOTCACHEPAGE')) {
            define('DONOTCACHEPAGE', true);
        }

        if (!defined('DONOTCDN')) {
            define('DONOTCDN', true);
        }

        if (!defined('DONOTCACHEDB')) {
            define('DONOTCACHEDB', true);
        }

        if (!defined('DONOTMINIFY')) {
            define('DONOTMINIFY', true);
        }

        if (!defined('DONOTCACHEOBJECT')) {
            define('DONOTCACHEOBJECT', true);
        }

        VounceAI_Logger::debug("perform ''" . $url_purpose . "'' on received URL " . $current_url);

        $current_headers = function_exists( 'getallheaders' )
		? array_change_key_case( getallheaders(), CASE_LOWER )
		: array();

        // Make sure we don't get cached by Wordpress hosts like WPEngine
        header('Cache-Control: max-age=0; private');

        // For landing pages: buffer the HTML so we can rewrite image URLs.
        // Relative paths like /clone-images/... in the HTML are resolved by the
	        // browser against the WordPress domain, but those images only exist on
        // the Vounce AI Node.js backend. We replace them with absolute URLs here
        // so the browser fetches images directly from the correct server.
        $is_landing_page = ($url_purpose === 'ViewLandingPage');
        if ($is_landing_page) {
            ob_start();
            $path_suffix = $current_path;
            if (strpos($path_suffix, '/wordpress/') !== 0 && $path_suffix !== '/wordpress') {
                $path_suffix = '/wordpress' . (strpos($path_suffix, '/') === 0 ? '' : '/') . $path_suffix;
            }
            $target_url = rtrim($target_backend, '/') . $path_suffix;
            VounceAI_Logger::debug("Rewrote target URL for landing page: $target_url");
        }

        list($success, $message) = VounceAI_HTTP::stream_request(
            $current_method,
            $target_url,
            $current_user_agent,
            $current_headers,
            $current_protocol,
            $domain
        );

        if ($is_landing_page) {
            $html = ob_get_clean();
            $image_base = rtrim(VounceAI_Config::target_backend_url(), '/');

            // Rewrite /clone-images/ in src="", src='', url(""), url('') and plain occurrences
            $html = str_replace('src="/clone-images/', 'src="' . $image_base . '/clone-images/', $html);
            $html = str_replace("src='/clone-images/", "src='" . $image_base . '/clone-images/', $html);
            $html = str_replace('href="/clone-images/', 'href="' . $image_base . '/clone-images/', $html);
            $html = str_replace("href='/clone-images/", "href='" . $image_base . '/clone-images/', $html);
            $html = str_replace('url("/clone-images/', 'url("' . $image_base . '/clone-images/', $html);
            $html = str_replace("url('/clone-images/", "url('" . $image_base . '/clone-images/', $html);
            $html = str_replace('url(/clone-images/', 'url(' . $image_base . '/clone-images/', $html);
            // Catch any remaining unquoted occurrences (e.g. in inline JS strings)
            $html = str_replace("'/clone-images/", "'" . $image_base . '/clone-images/', $html);
            $html = str_replace('"/clone-images/', '"' . $image_base . '/clone-images/', $html);

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Full HTML document returned from authenticated Vounce AI service.
			echo $html;
        }

        if ($success === false) {
            update_option(VounceAI_Config::VOUNCE_PROXY_ERROR_MESSAGE_KEY, $message);
        }

        $end = microtime(true);
        $time_taken = ($end - $start) * 1000;

        VounceAI_Logger::debug_var('time_taken', $time_taken);
        VounceAI_Logger::debug("proxying for $current_url done successfully -- took $time_taken ms");

        exit(0);
    }
}, VounceAI_Config::int_min());

add_action('admin_init', function () {
    $current_version = VounceAI_Config::VOUNCE_VERSION;
    $saved_version = get_option(VounceAI_Config::VOUNCE_PLUGIN_VERSION_KEY);

    if ($saved_version != $current_version) {
        VounceAI_Config::set_options_if_not_exist();
        update_option(VounceAI_Config::VOUNCE_PLUGIN_VERSION_KEY, $current_version);

        // Reset target backend URL to default when upgrading from old versions
        if (version_compare($saved_version, '1.1.0', '<')) {
            update_option(VounceAI_Config::VOUNCE_TARGET_BACKEND_URL_KEY, VounceAI_Config::default_target_backend_url());
        }
    }

    VounceAI_Util::clear_flash();

    // Disable incompatible scripts

    // WPML
    wp_dequeue_script('installer-admin');

    // Enqueue our own scripts

    // Main page
     wp_enqueue_script(
      'ub-rx',
      plugins_url('js/rx.lite.compat.min.js', __FILE__),
      array(),
      '1.1.1',
      true
    );

    wp_enqueue_script(
      'set-vounceai-domains-js',
      plugins_url('js/set-vounceai-domains.js', __FILE__),
      array('jquery', 'ub-rx'),
      '1.1.1',
      true
    );

    wp_enqueue_script(
      'vounceai-page-js',
      plugins_url('js/vounceai-page.js', __FILE__),
      array('jquery'),
      '1.1.1',
      true
    );

    // Diagnostics page
    wp_enqueue_script(
      'vounceai-diagnostics-js',
      plugins_url('js/vounceai-diagnostics.js', __FILE__),
      array('jquery', 'clipboard'),
      '1.1.1',
      true
    );
    // Re-enable incompatible scripts

    // WPML
    wp_enqueue_script('installer-admin');

    wp_enqueue_style(
        'vounceai-pages-css',
        plugins_url('css/vounceai-pages.css', __FILE__)
    );

    // Plugin settings
    register_setting(
        VounceAI_Config::VounceAI_ADMIN_PAGE_SETTINGS,
        VounceAI_Config::VOUNCE_RESPONSE_HEADERS_FORWARDED_KEY,
        array(
            'sanitize_callback' => function ($input_value) {
               return array_filter(
					array_map(
						'sanitize_text_field',
						array_map(
							'trim',
							explode(
								PHP_EOL,
								strtolower( (string) $input_value )
							)
						)
					)
				);
            }
        )
    );

    add_settings_section('default', null, null, VounceAI_Config::VounceAI_ADMIN_PAGE_SETTINGS);

    add_settings_field(
        VounceAI_Config::VOUNCE_RESPONSE_HEADERS_FORWARDED_KEY,
        'Response Headers Forwarded',
        function ($args) {
            $defaults = VounceAI_Config::VOUNCE_option_defaults();
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Template renderer outputs escaped admin HTML.
        $response_headers = get_option(
                VounceAI_Config::VOUNCE_RESPONSE_HEADERS_FORWARDED_KEY
            );

            $default_headers = isset(
                $defaults[VounceAI_Config::VOUNCE_RESPONSE_HEADERS_FORWARDED_KEY]
            )
                ? $defaults[VounceAI_Config::VOUNCE_RESPONSE_HEADERS_FORWARDED_KEY]
                : array();

			$sanitized_response_headers = array();

				foreach ( (array) $response_headers as $header ) {
					$sanitized_response_headers[] = sanitize_text_field(
						(string) $header
					);
				}

				$sanitized_default_headers = array();

				foreach ( (array) $default_headers as $header ) {
					$sanitized_default_headers[] = sanitize_text_field(
						(string) $header
					);
				}

				// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped
				echo VounceAI_Template::render(
					'settings_response_headers_forwarded',
					array(
						'value'   => $sanitized_response_headers,
						'default' => $sanitized_default_headers,
					)
				);
				// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
        },
        VounceAI_Config::VounceAI_ADMIN_PAGE_SETTINGS,
        'default'
    );

    // User API Key setting
    register_setting(
        VounceAI_Config::VounceAI_ADMIN_PAGE_SETTINGS,
        VounceAI_Config::VOUNCE_USER_API_KEY_KEY,
        array(
            'sanitize_callback' => function ($input_value) {
                $input_value = sanitize_text_field($input_value);
                if (empty($input_value)) {
                    return $input_value;
                }

                $target_backend = VounceAI_Config::target_backend_url();
                $domain = VounceAI_Config::domain();
                $url = rtrim($target_backend, '/') . '/vounce/api/pages?handshake=true';

                $response = wp_remote_get($url, array(
                    'headers' => array(
                        'x-vounce-folder-key' => $input_value,
                        'x-forwarded-host' => $domain,
                        'x-vounce-handshake' => 'true',
                    ),
                    'timeout' => 15,
                ));

                if (is_wp_error($response)) {
                    // In case of timeout or connection failure, let it pass so they aren't blocked from settings.
                    return $input_value;
                }

                $code = wp_remote_retrieve_response_code($response);
                if ($code === 403) {
                    add_settings_error(
                        VounceAI_Config::VounceAI_ADMIN_PAGE_SETTINGS,
                        'ub-user-api-key-error',
                        'This key is already in use, unlink it to use this key.',
                        'error'
                    );
                    // Prevent saving by returning the currently saved option
                    return get_option(VounceAI_Config::VOUNCE_USER_API_KEY_KEY);
                }

                if ($code === 401) {
                    add_settings_error(
                        VounceAI_Config::VounceAI_ADMIN_PAGE_SETTINGS,
                        'ub-user-api-key-error',
                        'Invalid Folder Key.',
                        'error'
                    );
                    // Prevent saving by returning the currently saved option
                    return get_option(VounceAI_Config::VOUNCE_USER_API_KEY_KEY);
                }

                return $input_value;
            }
        )
    );
    add_settings_field(
        VounceAI_Config::VOUNCE_USER_API_KEY_KEY,
        'Vounce Folder Key',
        function ($args) {
            $value = esc_attr(get_option(VounceAI_Config::VOUNCE_USER_API_KEY_KEY));
            printf(
                '<input type="text" name="%1$s" value="%2$s" class="regular-text" />',
                esc_attr(VounceAI_Config::VOUNCE_USER_API_KEY_KEY),
                esc_attr($value)
            );
            echo "<p class='description'>Enter your Folder Key generated from the Vounce Dashboard.</p>";
        },
        VounceAI_Config::VounceAI_ADMIN_PAGE_SETTINGS,
        'default'
    );

    // Target Backend URL setting is hidden from users and shown as static text.
    register_setting(
        VounceAI_Config::VounceAI_ADMIN_PAGE_SETTINGS,
        VounceAI_Config::VOUNCE_TARGET_BACKEND_URL_KEY,
        array('sanitize_callback' => 'esc_url_raw')
    );
    add_settings_field(
        VounceAI_Config::VOUNCE_TARGET_BACKEND_URL_KEY,
        'Target Backend URL',
        function ($args) {
            $value = esc_attr(VounceAI_Config::target_backend_url());
            // Derive display host from the stored URL so it shows the correct domain
            // for any installation (Vounce AI, FRD Studio, etc.) without hardcoding.
           $parsed_url = wp_parse_url(
				$value
			);

			$display_host = isset(
				$parsed_url['host']
			)
				? $parsed_url['host']
				: $value;
            // Hidden input so the value is still submitted with the form (no validation error),
            // but the user only sees a friendly read-only label.
            printf(
                '<input type="hidden" name="%1$s" value="%2$s" />',
                esc_attr(VounceAI_Config::VOUNCE_TARGET_BACKEND_URL_KEY),
                esc_attr($value)
            );
            echo "<p style='margin:0; font-size:14px; font-weight:500; color:#1d2327;'>" . esc_html($display_host) . "</p>";
        },
        VounceAI_Config::VounceAI_ADMIN_PAGE_SETTINGS,
        'default'
    );

}, 0);

add_action('admin_menu', function () {
    // Main admin page
    $print_admin_panel = function () {
        $domain = VounceAI_Config::domain();
        $domain_info = VounceAI_Config::read_vounceai_domain_info($domain, false);

      $sanitized_domain = sanitize_text_field(
			(string) $domain
		);

		$sanitized_domain_info = array();

		foreach ( (array) $domain_info as $key => $value ) {
			if ( $key === 'proxyable_url_set' && is_array( $value ) ) {
				$sanitized_domain_info[$key] = array_map('sanitize_text_field', $value);
			} else {
				$sanitized_domain_info[
					sanitize_key( $key )
				] = is_scalar( $value )
					? sanitize_text_field(
						(string) $value
					)
					: '';
			}
		}

		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped
		echo VounceAI_Template::render(
			'main',
			array(
				'domain_info' =>
					$sanitized_domain_info,

				'domain' =>
					esc_html(
						$sanitized_domain
					),
			)
		);
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
    };

    add_menu_page(
        'Vounce AI Pages',
        'Vounce AI Pages',
        'manage_options',
        VounceAI_Config::VOUNCE_AI_ADMIN_PAGE_MAIN,
        $print_admin_panel,
        VounceAI_Icon::base64_encoded_svg()
    );

    // Settings page
    $print_settings_panel = function () {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Template renderer outputs escaped admin HTML.
        echo VounceAI_Template::render(
			'settings'
		);
    };

    // Diagnostics page
   $print_diagnostics_panel = function () {

	$domain = sanitize_text_field(
		(string) VounceAI_Config::domain()
	);

	$domain_info = VounceAI_Config::read_vounceai_domain_info(
		$domain,
		false
	);

	$failure_message = sanitize_text_field(
		(string) VounceAI_Util::array_fetch(
			$domain_info,
			'failure_message',
			''
		)
	);

	$checks = VounceAI_Diagnostics::checks(
		$domain,
		(array) $domain_info
	);

	$details = VounceAI_Diagnostics::details(
		$domain,
		(array) $domain_info
	);

	$sanitized_checks = array();

	foreach ( (array) $checks as $check ) {
		$sanitized_checks[] = sanitize_text_field(
			(string) $check
		);
	}

	$sanitized_details = array();

	foreach ( (array) $details as $detail ) {
		$sanitized_details[] = sanitize_text_field(
			(string) $detail
		);
	}

	// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped
	echo VounceAI_Template::render(
		'diagnostics',
		array(
			'checks' => $sanitized_checks,

			'details' => $sanitized_details,

			'domain' => esc_html(
				$domain
			),

			'permalink_url' => esc_url(
				admin_url(
					'options-permalink.php'
				)
			),

			'curl_error_message' => esc_html(
				$failure_message
			),
		)
	);
	// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
};

    add_submenu_page(
        VounceAI_Config::VOUNCE_AI_ADMIN_PAGE_MAIN,
        'Vounce AI Pages',
        'Pages',
        'manage_options',
        VounceAI_Config::VOUNCE_AI_ADMIN_PAGE_MAIN,
        $print_admin_panel
    );

    add_submenu_page(
        VounceAI_Config::VOUNCE_AI_ADMIN_PAGE_MAIN,
        'Vounce AI Pages Settings',
        'Settings',
        'manage_options',
        VounceAI_Config::VounceAI_ADMIN_PAGE_SETTINGS,
        $print_settings_panel
    );

    add_submenu_page(
        VounceAI_Config::VOUNCE_AI_ADMIN_PAGE_MAIN,
        'Vounce AI Pages Diagnostics',
        'Diagnostics',
        'manage_options',
        VounceAI_Config::VOUNCE_AI_ADMIN_PAGE_DIAGNOSTICS,
        $print_diagnostics_panel
    );
});
add_action( 'admin_post_set_vounceai_domains', function () {

    // Verify user capability.
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die(
            esc_html__( 'You do not have permission to perform this action.', 'vounce-ai' )
        );
    }

    // Verify nonce.
    if (
        ! isset( $_POST['vounceai_set_domains_nonce'] ) ||
        ! wp_verify_nonce(
            sanitize_text_field(
                wp_unslash( $_POST['vounceai_set_domains_nonce'] )
            ),
            'vounceai_set_domains_action'
        )
    ) {
        wp_die(
            esc_html__( 'Security check failed.', 'vounce-ai' )
        );
    }

    $domains_list = sanitize_text_field(
        wp_unslash(
            VounceAI_Util::array_fetch( $_POST, 'domains', '' )
        )
    );

    $domains = array_filter(
        array_map( 'trim', explode( ',', $domains_list ) ),
        function ( $domain ) {
            return $domain === VounceAI_Config::domain();
        }
    );

    if ( ! empty( $domains ) && is_array( $domains ) ) {

        $authorization = 'success';

        $has_authorized = get_option(
            VounceAI_Config::VOUNCE_HAS_AUTHORIZED_KEY,
            false
        );

        $data = array(
            'domain_name'         => VounceAI_Config::domain(),
            'first_authorization' => ! $has_authorized,
            'user_id'             => sanitize_text_field(
                wp_unslash(
                    VounceAI_Util::array_fetch( $_POST, 'user_id', '' )
                )
            ),
            'client_id'           => sanitize_text_field(
                wp_unslash(
                    VounceAI_Util::array_fetch( $_POST, 'client_id', '' )
                )
            ),
            'domain_id'           => sanitize_text_field(
                wp_unslash(
                    VounceAI_Util::array_fetch( $_POST, 'domain_id', '' )
                )
            ),
            'domain_uuid'         => sanitize_text_field(
                wp_unslash(
                    VounceAI_Util::array_fetch( $_POST, 'domain_uuid', '' )
                )
            ),
        );

        VounceAI_Config::update_authorization_options(
            $domains,
            $data
        );

    } else {

        // Empty domains = cloud unlinked this domain.
        update_option(
            VounceAI_Config::VOUNCE_USER_API_KEY_KEY,
            ''
        );

        update_option(
            VounceAI_Config::VOUNCE_AUTHORIZED_DOMAINS_KEY,
            array()
        );

        update_option(
            VounceAI_Config::VOUNCE_HAS_AUTHORIZED_KEY,
            ''
        );

        update_option(
            VounceAI_Config::VOUNCE_USER_ID_KEY,
            ''
        );

        update_option(
            VounceAI_Config::VOUNCE_DOMAIN_ID_KEY,
            ''
        );

        update_option(
            VounceAI_Config::VOUNCE_DOMAIN_UUID_KEY,
            ''
        );

        update_option(
            VounceAI_Config::VOUNCE_CLIENT_ID_KEY,
            ''
        );

        $authorization = 'failure';
    }

    VounceAI_Util::set_flash(
        'authorization',
        $authorization
    );

    wp_safe_redirect(
        admin_url(
            'admin.php?page=' .
            VounceAI_Config::VOUNCE_AI_ADMIN_PAGE_MAIN
        )
    );

    exit;
} );


add_action( 'admin_post_flush_vounceai_pages', function () {

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die(
            esc_html__( 'You do not have permission to perform this action.', 'vounce-ai' )
        );
    }

    check_admin_referer(
        'flush_vounceai_pages_action',
        'flush_vounceai_pages_nonce'
    );

    $domain = VounceAI_Config::domain();

    VounceAI_Config::read_vounceai_domain_info(
        $domain,
        true
    );

    wp_safe_redirect(
        admin_url(
            'admin.php?page=' .
            VounceAI_Config::VOUNCE_AI_ADMIN_PAGE_MAIN
        )
    );

    exit;
} );

// Unlink domain: clears all authorization options so the folder key is no longer tied to this domain.
add_action('admin_post_unlink_vounceai_domain', function () {
    if ( ! current_user_can( 'manage_options' ) ) {
		wp_die(
			esc_html__( 'You do not have permission to perform this action.', 'vounce-ai' )
		);
	}
    check_admin_referer('unlink_vounceai_domain_nonce');

    update_option(VounceAI_Config::VOUNCE_USER_API_KEY_KEY, '');
    update_option(VounceAI_Config::VOUNCE_AUTHORIZED_DOMAINS_KEY, array());
    update_option(VounceAI_Config::VOUNCE_HAS_AUTHORIZED_KEY, '');
    update_option(VounceAI_Config::VOUNCE_USER_ID_KEY, '');
    update_option(VounceAI_Config::VOUNCE_DOMAIN_ID_KEY, '');
    update_option(VounceAI_Config::VOUNCE_DOMAIN_UUID_KEY, '');
    update_option(VounceAI_Config::VOUNCE_CLIENT_ID_KEY, '');

    VounceAI_Util::set_flash('authorization', 'unlinked');
    wp_safe_redirect(
    admin_url(
        'admin.php?page=' .
        VounceAI_Config::VOUNCE_AI_ADMIN_PAGE_MAIN
    )
);

exit;
});
