<?php
/**
 * Force Login functionality for Gozer
 *
 * Contains the main logic to force visitors to log in
 * and all exception handling based on plugin settings.
 *
 * @package Gozer
 * @since   1.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Main function to enforce login requirement.
 *
 * @since 1.0.0
 * @return void
 */
function gozer_force_login() {

	$settings = gozer_get_settings();

	// Check if plugin is enabled.
	if ( empty( $settings['enabled'] ) ) {
		return;
	}

	$request_uri = gozer_get_request_uri();

	// Logged-in users are gated by the minimum capability, when one is set.
	if ( is_user_logged_in() ) {

		$min_capability = isset( $settings['min_capability'] ) ? $settings['min_capability'] : '';

		/**
		 * Filter the minimum capability required to pass for the current request.
		 *
		 * Lets developers tighten or relax the requirement, for example per URL
		 * or per network site. Return an empty string to allow any logged-in
		 * user through. This cannot open a bypass: the value is only handed to
		 * current_user_can().
		 *
		 * @since 2.0.0
		 * @param string $min_capability Capability from settings ('' = none).
		 * @param array  $settings       Plugin settings.
		 * @param string $request_uri    Current request URI.
		 */
		$min_capability = apply_filters( 'gozer_min_capability', $min_capability, $settings, $request_uri );

		// No requirement set, or the user satisfies it: allow through.
		if ( empty( $min_capability ) || current_user_can( $min_capability ) ) {
			return;
		}

		// Logged in but under-privileged. Never redirect to wp-login (the user
		// is already authenticated, so it would loop or bounce to the
		// dashboard); always show a 403 screen instead.
		gozer_block_access( $request_uri, $settings, 'insufficient_role' );
		return;
	}

	// Always allow admin area.
	if ( is_admin() ) {
		return;
	}

	// Always allow login pages.
	if ( gozer_is_login_page( $request_uri ) ) {
		return;
	}

	// Check for valid bypass token.
	if ( gozer_has_valid_bypass_token() ) {
		return;
	}

	// System exceptions.
	if ( ! empty( $settings['allow_rest_api'] ) && defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		return;
	}

	if ( ! empty( $settings['allow_cron'] ) && defined( 'DOING_CRON' ) && DOING_CRON ) {
		return;
	}

	if ( ! empty( $settings['allow_cli'] ) && defined( 'WP_CLI' ) && WP_CLI ) {
		return;
	}

	if ( ! empty( $settings['allow_ajax'] ) && defined( 'DOING_AJAX' ) && DOING_AJAX ) {
		return;
	}

	if ( ! empty( $settings['allow_xmlrpc'] ) && defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
		return;
	}

	// SEO exceptions.
	if ( ! empty( $settings['allow_sitemap'] ) && gozer_is_sitemap( $request_uri ) ) {
		return;
	}

	if ( ! empty( $settings['allow_robots'] ) && gozer_is_robots( $request_uri ) ) {
		return;
	}

	if ( ! empty( $settings['allow_feeds'] ) && is_feed() ) {
		return;
	}

	if ( ! empty( $settings['allow_seo_bots'] ) && gozer_is_search_bot() ) {
		return;
	}

	// Technical exceptions.
	if ( ! empty( $settings['allow_head'] ) && gozer_is_head_request() ) {
		return;
	}

	if ( ! empty( $settings['allow_static'] ) && gozer_is_static_file( $request_uri ) ) {
		return;
	}

	// Custom exceptions.
	if ( ! empty( $settings['allowed_paths'] ) && gozer_is_allowed_path( $request_uri, $settings['allowed_paths'] ) ) {
		return;
	}

	if ( ! empty( $settings['allowed_ips'] ) && gozer_is_allowed_ip( $settings['allowed_ips'] ) ) {
		return;
	}

	if ( ! empty( $settings['allowed_user_agents'] ) && gozer_is_allowed_user_agent( $settings['allowed_user_agents'] ) ) {
		return;
	}

	/**
	 * Action before blocking access.
	 *
	 * @since 1.0.0
	 * @param string $request_uri Current request URI.
	 * @param array  $settings    Plugin settings.
	 */
	do_action( 'gozer_before_block', $request_uri, $settings );

	gozer_block_access( $request_uri, $settings );
}
add_action( 'template_redirect', 'gozer_force_login' );

/**
 * Block access to the current page.
 *
 * @since 1.0.0
 * @param string $request_uri Current request URI.
 * @param array  $settings    Plugin settings.
 * @param string $reason      Why access is blocked: 'not_logged_in' (default)
 *                            or 'insufficient_role'. The latter forces a 403
 *                            screen regardless of the configured redirect type.
 * @return void
 */
function gozer_block_access( $request_uri, $settings, $reason = 'not_logged_in' ) {

	// This runs only after every exception has been ruled out, so the request
	// is really going to be blocked. Make sure no page cache (plugin, host, or
	// CDN) stores this block response and later serves it to the wrong visitor,
	// and that browsers do not cache it either.
	gozer_set_donotcachepage();
	nocache_headers();

	// A logged-in user without the required capability is always shown a 403,
	// no matter the configured redirect type: sending an already-authenticated
	// user to wp-login would loop or bounce them to the dashboard.
	$redirect_type = ( 'insufficient_role' === $reason )
		? '403'
		: ( isset( $settings['redirect_type'] ) ? $settings['redirect_type'] : 'login' );

	switch ( $redirect_type ) {

		case '403':
			status_header( 403 );

			$template = locate_template( '403.php' );

			if ( $template ) {
				include $template;
				exit;
			}

			// Default texts. The not-logged-in case keeps the original copy;
			// the insufficient-role case gets a permission-specific message.
			if ( 'insufficient_role' === $reason ) {
				$default_message = __( 'You do not have permission to view this content.', 'gozer' );
			} else {
				$default_message = __( 'There is no access, only Gozer "The Gozerian". You must be logged in to view this content.', 'gozer' );
			}
			$default_title = __( 'Access denied', 'gozer' );

			// Admin-defined overrides from the settings, when provided.
			$custom_title   = isset( $settings['block_title'] ) ? $settings['block_title'] : '';
			$custom_message = isset( $settings['block_message'] ) ? $settings['block_message'] : '';

			$title   = ( '' !== trim( $custom_title ) ) ? $custom_title : $default_title;
			$message = ( '' !== trim( $custom_message ) ) ? $custom_message : $default_message;

			// The message allows basic HTML (re-sanitized here as defense in
			// depth); the title is plain text and escaped on output.
			wp_die(
				wp_kses_post( $message ),
				esc_html( $title ),
				array(
					'response'  => 403,
					'back_link' => false,
				)
			);
			exit;

		case 'url':
			$custom_url = isset( $settings['redirect_url'] ) ? $settings['redirect_url'] : '';

			if ( ! empty( $custom_url ) && wp_http_validate_url( $custom_url ) ) {
				// wp_safe_redirect only allows the site's own host by default,
				// which would send an external redirect URL to wp-admin instead.
				// Allow the admin-configured host (a trusted setting) so the
				// external redirect actually works.
				add_filter(
					'allowed_redirect_hosts',
					function ( $hosts ) use ( $custom_url ) {
						$host = wp_parse_url( $custom_url, PHP_URL_HOST );
						if ( $host ) {
							$hosts[] = $host;
						}
						return $hosts;
					}
				);
				wp_safe_redirect( esc_url_raw( $custom_url ) );
				exit;
			}
			// Fall through to login if URL is invalid.

		case 'login':
		default:
			// REQUEST_URI already contains the home path on subdirectory
			// installs, so strip it before handing the URI to home_url();
			// otherwise the path is doubled (/web/web/) and the visitor
			// lands on a 404 after logging in.
			$home_path = rtrim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
			$path      = $request_uri;

			if ( '' !== $home_path && ( $path === $home_path || 0 === strpos( $path, $home_path . '/' ) ) ) {
				$path = substr( $path, strlen( $home_path ) );

				if ( '' === $path ) {
					$path = '/';
				}
			}

			$redirect_to = home_url( $path );

			/**
			 * Filter the redirect URL after login.
			 *
			 * @since 1.0.0
			 * @param string $redirect_to URL to redirect after login.
			 * @param string $request_uri Original request URI.
			 */
			$redirect_to = apply_filters( 'gozer_login_redirect', $redirect_to, $request_uri );

			wp_safe_redirect( wp_login_url( $redirect_to ) );
			exit;
	}
}

/**
 * Add login message for redirected users.
 *
 * @since 1.0.0
 * @param string $message Existing login message.
 * @return string Modified login message.
 */
function gozer_login_message( $message ) {

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- redirect_to is WordPress own login parameter, read only to decide whether to print a message. It is never output, followed or trusted here, and a nonce cannot apply to a link a logged-out visitor arrives with.
	if ( empty( $_GET['redirect_to'] ) ) {
		return $message;
	}

	$settings = gozer_get_settings();

	if ( empty( $settings['enabled'] ) ) {
		return $message;
	}

	$custom_message = sprintf(
		'<p class="message">%s</p>',
		esc_html__( 'You must log in to access this site.', 'gozer' )
	);

	/**
	 * Filter the login page message.
	 *
	 * @since 1.0.0
	 * @param string $custom_message The message HTML.
	 */
	$custom_message = apply_filters( 'gozer_login_message', $custom_message );

	return $custom_message . $message;
}
add_filter( 'login_message', 'gozer_login_message' );

/*
 * ==========================================================================
 * SYSTEM ENDPOINT GUARDS (REST API, XML-RPC, AJAX)
 * ==========================================================================
 *
 * gozer_force_login() runs on template_redirect, which never fires for the
 * REST API, XML-RPC or admin-ajax.php. Those endpoints are guarded here so
 * their exceptions actually take effect: when the site is private and the
 * matching exception is turned off, logged-out visitors are blocked.
 */

/**
 * Whether the current visitor is allowed through regardless of the page path.
 *
 * Used by the REST, XML-RPC and AJAX guards, which have no page path to match.
 * Logged-in users always pass (the block editor needs the REST API), as do a
 * valid bypass token and the IP / user-agent whitelists. The path, sitemap,
 * robots and search-bot exceptions do not apply to these endpoints.
 *
 * @since 2.0.0
 * @param array $settings Plugin settings.
 * @return bool True if the visitor must not be blocked.
 */
function gozer_visitor_is_whitelisted( $settings ) {

	if ( is_user_logged_in() ) {
		return true;
	}

	if ( gozer_has_valid_bypass_token() ) {
		return true;
	}

	if ( ! empty( $settings['allowed_ips'] ) && gozer_is_allowed_ip( $settings['allowed_ips'] ) ) {
		return true;
	}

	if ( ! empty( $settings['allowed_user_agents'] ) && gozer_is_allowed_user_agent( $settings['allowed_user_agents'] ) ) {
		return true;
	}

	return false;
}

/**
 * Block the REST API for logged-out visitors.
 *
 * Without this, /wp-json/ keeps exposing posts, users and other data on a site
 * that is supposed to be private. Only applies when the site is private and the
 * REST API exception is off; logged-in users and whitelisted visitors pass.
 *
 * @since 2.0.0
 * @param WP_Error|null|true $result Existing authentication result.
 * @return WP_Error|null|true
 */
function gozer_rest_authentication( $result ) {

	// Respect any decision another handler already made.
	if ( null !== $result ) {
		return $result;
	}

	$settings = gozer_get_settings();

	if ( empty( $settings['enabled'] ) || ! empty( $settings['allow_rest_api'] ) ) {
		return $result;
	}

	if ( gozer_visitor_is_whitelisted( $settings ) ) {
		return $result;
	}

	return new WP_Error(
		'gozer_rest_forbidden',
		__( 'You must be logged in to access this site.', 'gozer' ),
		array( 'status' => rest_authorization_required_code() )
	);
}
add_filter( 'rest_authentication_errors', 'gozer_rest_authentication' );

/**
 * Disable XML-RPC for logged-out visitors.
 *
 * Only applies when the site is private and the XML-RPC exception is off.
 * Logged-in users and whitelisted visitors (IP, user agent, token) pass.
 *
 * @since 2.0.0
 * @param bool $enabled Whether XML-RPC is enabled.
 * @return bool
 */
function gozer_xmlrpc_enabled( $enabled ) {

	$settings = gozer_get_settings();

	if ( empty( $settings['enabled'] ) || ! empty( $settings['allow_xmlrpc'] ) ) {
		return $enabled;
	}

	if ( gozer_visitor_is_whitelisted( $settings ) ) {
		return $enabled;
	}

	return false;
}
add_filter( 'xmlrpc_enabled', 'gozer_xmlrpc_enabled' );

/**
 * Block admin-ajax.php for logged-out visitors.
 *
 * Runs on init because admin-ajax.php does not reach template_redirect. Only
 * applies when the site is private and the AJAX exception is off. Note this
 * also blocks legitimate public (nopriv) AJAX actions, the intended trade-off
 * on a fully private site; logged-in users and whitelisted visitors pass.
 *
 * @since 2.0.0
 * @return void
 */
function gozer_block_ajax() {

	if ( ! wp_doing_ajax() ) {
		return;
	}

	$settings = gozer_get_settings();

	if ( empty( $settings['enabled'] ) || ! empty( $settings['allow_ajax'] ) ) {
		return;
	}

	if ( gozer_visitor_is_whitelisted( $settings ) ) {
		return;
	}

	status_header( 403 );
	nocache_headers();
	wp_die(
		esc_html__( 'You must be logged in to access this site.', 'gozer' ),
		'',
		array( 'response' => 403 )
	);
}
add_action( 'init', 'gozer_block_ajax' );

/**
 * Block machine-readable content surfaces for logged-out visitors.
 *
 * llms.txt and the Markdown twin of a page are served, and the request ended,
 * inside do_parse_request (priority 1 and 2 in the plugins that publish them),
 * which runs before template_redirect. gozer_force_login() never got to see
 * those requests, so a private site handed an anonymous visitor the site
 * title, every entry with its title and excerpt, and the full body of any
 * page. Measured on 2026-12-04 against WordPress 7.2-RC4: /llms.txt answered
 * 200 with 3654 bytes and /hello-world.md 200 with the post body, with the
 * site private and the front end already redirecting to the login.
 *
 * This guard runs first on the same hook so Gozer decides before anything is
 * served, whoever publishes the route. It is a filter, not an action: the
 * value has to be returned untouched or WP::parse_request() short-circuits and
 * the request is never parsed.
 *
 * The exceptions honoured here are the ones that mean something for a real
 * front-end URL: a logged-in user, a bypass token, the IP and user-agent
 * whitelists, an allowed path, a verified search bot and HEAD requests. A bot
 * that may already read every page gains nothing from being denied llms.txt,
 * and an allowed path is how an admin publishes one of these on purpose.
 *
 * @since 2.2.0
 * @param bool $do_parse Whether WordPress should parse the request.
 * @return bool The value received, untouched.
 */
function gozer_block_ai_surfaces( $do_parse ) {

	$settings = gozer_get_settings();

	if ( empty( $settings['enabled'] ) || ! empty( $settings['allow_ai_surfaces'] ) ) {
		return $do_parse;
	}

	$request_uri = gozer_get_request_uri();

	// Nunca gozer_is_ai_surface( $request_uri ): ese valor ya ha pasado por
	// wp_strip_all_tags(), que corta desde un "<" literal y se llevaba la
	// prueba por delante.
	if ( ! gozer_request_is_ai_surface() ) {
		return $do_parse;
	}

	// Logged-in visitors answer to the same minimum capability as the rest of
	// the site. gozer_visitor_is_whitelisted() lets any logged-in user
	// through, which is what the REST and AJAX guards need, but on a site
	// whose minimum is administrator it would hand the content to a
	// subscriber who cannot open a single page.
	if ( is_user_logged_in() ) {

		$min_capability = isset( $settings['min_capability'] ) ? $settings['min_capability'] : '';

		/** This filter is documented in includes/force-login.php */
		$min_capability = apply_filters( 'gozer_min_capability', $min_capability, $settings, $request_uri );

		if ( empty( $min_capability ) || current_user_can( $min_capability ) ) {
			return $do_parse;
		}

		/** This action is documented in includes/force-login.php */
		do_action( 'gozer_before_block', $request_uri, $settings );

		// Exits. Never a redirect to wp-login: the user is already logged in.
		gozer_block_access( $request_uri, $settings, 'insufficient_role' );

		return $do_parse;
	}

	// Bypass token, allowed IPs and allowed user agents.
	if ( gozer_visitor_is_whitelisted( $settings ) ) {
		return $do_parse;
	}

	if ( ! empty( $settings['allowed_paths'] ) && gozer_is_allowed_path( $request_uri, $settings['allowed_paths'] ) ) {
		return $do_parse;
	}

	if ( ! empty( $settings['allow_seo_bots'] ) && gozer_is_search_bot() ) {
		return $do_parse;
	}

	if ( ! empty( $settings['allow_head'] ) && gozer_is_head_request() ) {
		return $do_parse;
	}

	/** This action is documented in includes/force-login.php */
	do_action( 'gozer_before_block', $request_uri, $settings );

	// Exits, so the endpoint further down this hook never runs.
	gozer_block_access( $request_uri, $settings );

	return $do_parse;
}
add_filter( 'do_parse_request', 'gozer_block_ai_surfaces', 0 );
