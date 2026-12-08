<?php
namespace ChatmanDesign\JustAskWP;

use Exception;
use Firebase\JWT\{JWT, Key};

/**
 * Class Core
 *
 * Entry point for the wp plugin.
 *
 * @package ChatmanDesign\JustAskWP
 * @since 0.1.0
 */
class Core {
	//# Properties

	public static $shortname   = 'justask';
	public static $name        = 'JustAsk';
	public static $slug        = 'justask';
	public static $ai_name     = 'AI';
	public static $api_version = 1;
	public static $api_namespace;
	public static $app_slug;
	public static $app_title;
	public static $capability;


	//# Setup & WordPress hooks

	public static function init( string $main_file ): void {
		// Constants & properties

		self::config_defaults(
			[
				'JUSTASK_ALLOW_ANONYMOUS_USERS' => true,
				'JUSTASK_CAPTCHA_REQUIRED'      => false,
				'JUSTASK_PROXY_URL'             => 'https://api.justaskwp.com',
			]
		);

		self::$capability    = self::prefix( 'access' );
		self::$api_namespace = self::$shortname . '/v' . self::$api_version;

		// Hooks

		\register_activation_hook( $main_file, [ __CLASS__, 'on_activate' ] );
		\register_deactivation_hook( $main_file, [ __CLASS__, 'on_deactivate' ] );
		\add_action( 'init', [ __CLASS__, 'maybe_activate' ], 20 );

		\add_action( 'init', [ __CLASS__, 'add_capability' ] );

		\add_action( 'init', [ __CLASS__, 'rewrite_rule' ] );
		\add_filter( 'query_vars', [ __CLASS__, 'query_vars' ] );
		\add_action( 'template_redirect', [ __CLASS__, 'template_redirect' ] );

		\add_action( 'wp_enqueue_scripts', [ __CLASS__, 'maybe_enqueue_frontend_assets' ] );

		\add_shortcode( 'justask', [ __CLASS__, 'handle_shortcode' ] );

		$float_button_enabled = Admin::get_option( 'float_button_enabled', 'app_settings' );
		if ( $float_button_enabled === 'on' ) {
			\add_action(
				'wp_footer',
				function () {
					$design      = Admin::get_option( 'float_button_design', 'app_settings' );
					$side        = Admin::get_option( 'float_button_side', 'app_settings' );
					$mobile_only = Admin::get_option( 'float_button_mobile_icon_only', 'app_settings' );

					$args = [
						'template'         => 'overlay-drawer',
						'float'            => true,
						'side'             => $side,
						'design'           => $design,
						'mobile_icon_only' => $mobile_only === 'on',
					];

					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- This is a template, not user input.
					echo self::handle_shortcode( $args );
				}
			);
		}

		// Auth/JWT

		\add_action( 'set_auth_cookie', [ __CLASS__, 'on_set_auth_cookie' ], 10, 6 );

		\add_action(
			'rest_api_init',
			function () {
				register_rest_route(
					self::$api_namespace,
					'/jwt',
					[
						'methods'             => \WP_REST_Server::READABLE,
						'callback'            => [ __CLASS__, 'handle_jwt_request' ],
						'permission_callback' => '__return_true',
					]
				);
			}
		);

		// Modules

		LicenseManager::init();

		Admin::init();
		self::$app_slug  = Admin::get_option( 'slug', 'app_settings' );
		self::$app_title = Admin::get_option( 'title', 'app_settings' );

		ConversationHistory::init( $main_file );
		Exporter::init();
		TemplateQueue::init();

		// Built-in Integrations

		Integrations\GoogleTagManagerIntegration::init();
		Integrations\SenseiIntegration::init();
		Integrations\WooCommerceIntegration::init();
	}

	public static function enqueue_assets(): void {
		$paths = self::get_manifest_paths();

		wp_enqueue_script(
			self::$shortname,
			$paths['js'],
			array( 'wp-element' ),
			'0.1.0',
			true
		);
		wp_enqueue_style(
			self::$shortname,
			$paths['css']
		);
	}

	/**
	 * Enqueue shared admin CSS/JS.
	 *
	 * @return string The registered handle, for attaching wp_localize_script() data.
	 */
	public static function enqueue_admin_assets(): string {
		$handle   = self::prefix( 'admin', 'kebab' );
		$css_file = \ChatmanDesign\JustAskWP\BASE_PATH . '/assets/admin/admin.css';
		$js_file  = \ChatmanDesign\JustAskWP\BASE_PATH . '/assets/admin/admin.js';

		wp_enqueue_style(
			$handle,
			\ChatmanDesign\JustAskWP\BASE_URL . '/assets/admin/admin.css',
			[],
			file_exists( $css_file ) ? filemtime( $css_file ) : null
		);

		wp_enqueue_script(
			$handle,
			\ChatmanDesign\JustAskWP\BASE_URL . '/assets/admin/admin.js',
			[ 'jquery' ],
			file_exists( $js_file ) ? filemtime( $js_file ) : null,
			true
		);

		wp_localize_script(
			$handle,
			'justaskAdmin',
			[
				'activeTabKey' => self::prefix( 'activetab' ),
				'restNonce'    => wp_create_nonce( 'wp_rest' ),
				'strings'      => [
					'pinUpdateFailed' => __( 'Could not update pin status. Please try again.', 'justask-ai' ),
					'refreshing'      => __( 'Refreshing…', 'justask-ai' ),
					'refresh'         => __( '↻ Refresh', 'justask-ai' ),
					'refreshFailed'   => __( 'Could not fetch conversation. This conversation may no longer be available from the service.', 'justask-ai' ),
				],
			]
		);

		return $handle;
	}

	public static function add_capability(): void {
		$role = get_role( 'administrator' );

		// Add the custom capability
		if ( $role ) {
			$role->add_cap( self::$capability );
		}
	}

	public static function on_activate(): void {
		\add_option( self::prefix( 'needs_activation' ), true );
	}

	public static function on_deactivate(): void {
		\flush_rewrite_rules();
	}

	public static function maybe_activate(): void {
		if ( ! \get_option( self::prefix( 'needs_activation' ) ) ) {
			return;
		}

		// Initialize default settings
		Admin::init_option_defaults();

		// Add rewrite rules
		self::rewrite_rule();
		\flush_rewrite_rules();

		\delete_option( self::prefix( 'needs_activation' ) );
	}

	public static function rewrite_rule(): void {
		$slug = Admin::get_option( 'slug', 'app_settings' );

		\add_rewrite_rule(
			'^' . $slug . '/?$',
			'index.php?' . self::$shortname . '=1',
			'top'
		);
		\add_filter(
			'wp_reserved_post_slugs',
			function ( array $reserved ) use ( $slug ): array {
				return array_merge( $reserved, [ $slug ] );
			}
		);
	}

	public static function query_vars( $vars ): array {
		$vars[] = self::$shortname;
		return $vars;
	}

	public static function template_redirect(): void {
		if ( \get_query_var( self::$shortname ) ) {
			$allow_anonymous_users = \JUSTASK_ALLOW_ANONYMOUS_USERS; //Admin::get_option('allow_anonymous_users');
			if ( ! $allow_anonymous_users ) {
				self::require_auth();
			}

			require BASE_PATH . '/templates/app.php';
			exit;
		}
	}


	//# Auth/JWT methods

	/**
	 * Check if a user is authorized. Defaults to current user.
	 *
	 * @param  int $user_id
	 * @return bool
	 */
	public static function is_user_authorized( $user_id = null ): bool {
		$user_id = $user_id ?? get_current_user_id();

		return \user_can( $user_id, self::$capability );
	}

	/**
	 * Check if current user is authorized. Does not accept parameters.
	 *
	 * An alternative to is_user_authorized() for use with hooks that try to pass
	 * something unacceptable.
	 *
	 * @return bool
	 */
	public static function is_current_user_authorized(): bool {
		return \current_user_can( self::$capability );
	}

	/**
	 * Exit if the user is not authorized.
	 *
	 * @return bool|void
	 */
	public static function require_auth(): ?bool {
		// Logged in?
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( '/' . self::$app_slug ) );
			exit;
		}

		// Authorized?
		if ( ! self::is_user_authorized() ) {
			status_header( 403 );
			wp_die( \esc_html__( 'Access Denied: You do not have the necessary permissions to access this resource.', 'justask-ai' ) );
		}

		// Everything passed.
		return true;
	}

	/**
	 * Generate a JWT authenticating to the service as a speciifc end user.
	 *
	 * @param WP_User $user WP_User object
	 * @return string|null JWT
	 */
	public static function generate_user_jwt( int $user_id ): ?string {
		$customer_id           = Admin::get_option( 'customer_id' );
		$secret_key            = Admin::get_option( 'proxy_secret' );
		$allow_anonymous_users = \JUSTASK_ALLOW_ANONYMOUS_USERS; //Admin::get_option('allow_anonymous_users');

		if ( $allow_anonymous_users ) {
			$user_id       = $user_id ? $user_id : self::get_anonymous_id();
			$is_authorized = true;
		} else {
			$is_authorized = self::is_user_authorized( $user_id );
		}

		if ( ! $is_authorized ) {
			return null;
		}

		$payload = self::new_jwt_payload( $customer_id, "$user_id", $is_authorized );
		return JWT::encode( $payload, $secret_key, 'HS256', $customer_id );
	}

	/**
	 * Generate a JWT authenticating to the service as the Customer.
	 *
	 * @return string JWT
	 */
	public static function generate_customer_jwt(): string {
		$customer_id = Admin::get_option( 'customer_id' );
		$secret_key  = Admin::get_option( 'proxy_secret' );

		$payload = self::new_jwt_payload( $customer_id, null, true );

		return JWT::encode( $payload, $secret_key, 'HS256', $customer_id );
	}

	/**
	 * Helper to build a JWT payload for authentication.
	 *
	 * @param  string       $iss Issuer claim, must be a Customer UUID to be valid.
	 * @param  string|null  $sub Optional Subject claim, include when authenticating
	 *                           as an end user.
	 * @param  bool         $capability Whether a user is allowed to use the service.
	 *                                  These JWTs are only for using the service so
	 *                                  technically we shouldn't be generating them
	 *                                  unless this is true. Likely will be removed
	 *                                  or replaced with a permissions system soon.
	 * @return array        JWT payload.
	 */
	public static function new_jwt_payload( string $iss, ?string $sub, bool $capability ): array {
		$payload = [
			'iat' => time(),
			'exp' => time() + ( 1 * 60 * 60 ),
			'aud' => 'justask-server',
			'iss' => $iss,
		];
		if ( ! empty( $sub ) ) {
			$payload['sub'] = $sub;
		}
		$payload[ self::$capability ] = $capability;

		return $payload;
	}

	/**
	 * On auth cookie being set after WP login, sets a JWT cookie for authorized users.
	 *
	 * @param string $auth_cookie The authentication cookie.
	 * @param int    $expire      The time the login grace period expires as a UNIX timestamp.
	 * @param int    $expiration  The time when the authentication cookie expires as a UNIX timestamp.
	 * @param int    $user_id     The user ID.
	 * @param string $scheme      The authentication scheme.
	 * @param string $token       The user token.
	 */
	public static function on_set_auth_cookie( $auth_cookie, $expire, $expiration, $user_id, $scheme, $token ): void {
		self::log( '-----' . __FUNCTION__ );
		self::set_jwt_cookie_if_authorized( $user_id );
	}

	/**
	 * Set the JWT auth cookie. DOES NOT CHECK AUTHORIZATION.
	 *
	 * @param  int    $user_id
	 * @param  int    $expiration
	 * @return bool
	 */
	public static function set_jwt_cookie( int $user_id = null, int $expiration = 600 ): bool {
		$user_id = $user_id ?? get_current_user_id();

		return setcookie( self::$shortname . '__jwt', self::generate_user_jwt( $user_id ), time() + $expiration, '/', COOKIE_DOMAIN, false, false );
	}

	public static function set_jwt_cookie_if_authorized( int $user_id = null ): bool {
		if ( self::is_user_authorized( $user_id ) ) {
			return self::set_jwt_cookie( $user_id );
		}

		return false;
	}

	/**
	 * Handle a request to the JWT REST end point.
	 *
	 * Authorization has already been handled by WordPress at this point. This end
	 * point is only for generating user-level tokens.
	 *
	 * @return WP_REST_Response The REST response.
	 */
	public static function handle_jwt_request(): \WP_REST_Response {
		$user_id          = \get_current_user_id();
		$captcha_required = false; // \JUSTASK_CAPTCHA_REQUIRED; // Admin::get_option( 'captcha_required' );
		$user_required    = ! \JUSTASK_ALLOW_ANONYMOUS_USERS; //Admin::get_option('allow_anonymous_users');

		// // Verify CAPTCHA

		// if ( $captcha_required ) {
		// 	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public REST endpoint, no nonce.
		//  $jwt_param = isset( $_GET['jwt'] ) ? \sanitize_text_field( \wp_unslash( $_GET['jwt'] ) ) : false;

		//  if ( $jwt_param ) {
		//      $proxy_secret = Admin::get_option( 'proxy_secret' );

		//      try {
		//          JWT::decode( $jwt_param, new Key( $proxy_secret, 'HS256' ) );

		//          // Decode succeeded
		//          $captcha_jwt_passed = true;
		//      } catch ( \Exception $e ) {
		//          // Decode failed
		//          $captcha_jwt_passed = false;
		//      }
		//  } // if jwt

		// 	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public REST endpoint, no nonce.
		//  $captcha_param = isset( $_GET['captcha'] ) ? \sanitize_text_field( \wp_unslash( $_GET['captcha'] ) ) : false;

		//  if ( $captcha_param ) {
		//      $captcha_secret = Admin::get_option( 'secret_key', 'captcha_settings' );
		//      $remote_ip      = isset( $_SERVER['REMOTE_ADDR'] ) ? \sanitize_text_field( \wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		//      try {
		//          // Get validity from CAPTCHA provider
		//          $captcha_captcha_passed = CloudflareTurnstile::verify( $captcha_param, $captcha_secret, $remote_ip );
		//      } catch ( \Exception $e ) {
		//          // Unable to reach CAPTCHA provider, fallback to allow so provider
		//          // downtime won't impact our service.
		//          $captcha_captcha_passed = true;
		//      }
		//  }
		// } // if/else require captcha

		$captcha_passed = ( $captcha_required ) ? ( $captcha_jwt_passed || $captcha_captcha_passed ) : true;

		// Authenticate user

		if ( $user_required ) {
			$user_passed = self::is_user_authorized( $user_id );
		} else {
			$user_passed = true;
		}

		// Return response

		if ( ! $captcha_passed ) {
			return new \WP_REST_Response( [ 'error' => 'CAPTCHA verification failed.' ], 400 );
		}
		if ( ! $user_passed ) {
			return new \WP_REST_Response( [ 'error' => 'User not logged in or not authorized.' ], 401 );
		}
		return new \WP_REST_Response(
			[
				'jwt'   => self::generate_user_jwt( $user_id ),
				'nonce' => wp_create_nonce( 'wp_rest' ),
			],
			200
		);
	}

	public static function get_anonymous_id(): string {
		\session_start();

		if ( ! isset( $_SESSION['anonymous_id'] ) ) {
			$_SESSION['anonymous_id'] = 'A' . self::random_string();
		}

		return \sanitize_text_field( \wp_unslash( $_SESSION['anonymous_id'] ) );
	}


	//# Utility methods

	public static function get_app_url(): string {
		return \home_url( self::$app_slug );
	}

	public static function get_openai(): \OpenAI\Client {
		$jwt       = self::generate_customer_jwt();
		$proxy_url = \JUSTASK_PROXY_URL; // Admin::require_option('proxy_url');
		return \OpenAI::factory()->withApiKey( $jwt )->withBaseUri( "{$proxy_url}/ai" )->make();
	}

	/**
	 * Get the client asset paths from the manifest file.
	 *
	 * @return array
	 */
	public static function get_manifest_paths(): array {
		$dist_path     = '/lib/justask-react/dist';
		$manifest_file = BASE_PATH . "$dist_path/.vite/manifest.json";
		if ( ! file_exists( $manifest_file ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- This is not user-facing output, it's an exception message for logging/debugging.
			throw new \Exception( "Manifest not found ($manifest_file)", 1 );
		}

		$manifest = json_decode( file_get_contents( $manifest_file ), true );

		$assets_url = BASE_URL . $dist_path . '/';

		return [
			'js'      => $assets_url . $manifest['index.html']['file'],
			'css'     => $assets_url . $manifest['index.html']['css'][0],
			'favicon' => $assets_url . $manifest['src/favicon.png']['file'],
		];
	}

	/**
	 * Handler to display the client embed shortcode.
	 *
	 * @param  array  $atts
	 * @return string
	 */
	public static function handle_shortcode( array $atts ): string {
		$args          = shortcode_atts(
			[
				'label'            => Core::$name,
				'template'         => 'overlay-drawer',
				'width'            => '45rem',
				'float'            => false,
				'side'             => '',
				'design'           => [ 'mode' => 'logo' ],
				'mobile_icon_only' => false,
				'style'            => '',
				'class'            => '',
			],
			$atts
		);
		$args['url']   = \home_url( self::$app_slug );
		$args['float'] = filter_var( $args['float'], FILTER_VALIDATE_BOOLEAN );

		if ( ! empty( $args['url'] ) ) {
			ob_start();
			self::include_template( "embed/{$args['template']}/{$args['template']}", $args );
			return ob_get_clean();
		} else {
			self::log( 'Shortcode failed, URL is empty' );
			return '';
		}
	}

	public static function maybe_enqueue_frontend_assets(): void {
		$float_button_enabled = Admin::get_option( 'float_button_enabled', 'app_settings' );

		$post              = \get_post();
		$shortcode_present = $post && \has_shortcode( $post->post_content, 'justaskwp' );

		if ( $float_button_enabled === 'on' || $shortcode_present ) {
			\wp_enqueue_script(
				'justask-frontend',
				\ChatmanDesign\JustAskWP\BASE_URL . '/templates/embed/overlay-drawer/overlay-drawer.js',
				[ 'jquery' ],
				null
			);
			\wp_enqueue_style(
				'justask-frontend',
				\ChatmanDesign\JustAskWP\BASE_URL . '/templates/embed/overlay-drawer/overlay-drawer.css',
				[],
				null
			);

			$css_vars = Admin\Settings::get_css_variables();
			if ( $css_vars ) {
				\wp_add_inline_style( 'justask-frontend', $css_vars );
			}
		}
	}

	/**
	 * Include a template file.
	 *
	 * @param  string $template_path Relative path to file within `templates/`
	 *                               directory, no extension.
	 * @param  array  $args          Not used in this function but passed to the
	 *                               template file for use in rendering.
	 * @return void
	 */
	public static function include_template( string $template_path, array $args = [] ): void {
		// Add extension
		$template_path .= '.php';

		// Check for theme overrides or default to built-in template
		$template = locate_template( self::$shortname . '/' . $template_path );
		self::log( 'theme template: ' . $template );
		if ( ! $template ) {
			$template = plugin_dir_path( __FILE__ ) . '../templates/' . $template_path;
		}

		self::log( 'final template: ' . $template );
		include $template;
	}

	/**
	 * Locate a static asset in the child or parent theme and return its URL.
	 *
	 * @param string $filename The relative path to the asset (e.g., 'assets/css/style.css').
	 * @return string|false The asset's URL if found, or false if not found.
	 */
	public static function locate_asset( string $filename ): string|false {
		// Check in child theme directory
		$child_path = \implode( '/', [ get_stylesheet_directory(), self::$shortname, $filename ] );
		if ( file_exists( $child_path ) ) {
			return \implode( '/', [ get_stylesheet_directory_uri(), self::$shortname, $filename ] );
		}

		// Check in parent theme directory
		$parent_path = \implode( '/', [ get_template_directory(), self::$shortname, $filename ] );
		if ( file_exists( $parent_path ) ) {
			return \implode( '/', [ get_template_directory_uri(), self::$shortname, $filename ] );
		}

		// Asset not found
		return false;
	}

	/**
	 * Prefix a string with the plugin shortname and convert to a specific case.
	 *
	 * @param  string $text Text to prefix. Defaults to empty string.
	 * @param  string $case_type Case to output as: snake (default), or kebab.
	 * @return string Prefixed text.
	 *
	 * @example
	 * prefix('settings') // justask_settings
	 * prefix('settings', 'kebab') // justask-settings
	 * prefix('settings', 'snake') // justask_settings
	 */
	public static function prefix( string $text = '', string $case_type = 'snake' ): string {
		$text = self::$shortname . '_' . $text;

		switch ( $case_type ) {
			case 'snake':
				return $text;
			case 'kebab':
				return \str_replace( '_', '-', $text );
			default:
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- This is not user-facing output, it's an exception message for logging/debugging.
				throw new \Exception( "Invalid case: $case_type", 1 );
		}
	}

	/**
	 * Log an error message with file and line (only when WP_DEBUG is enabled).
	 *
	 * @param  string $message
	 * @param  mixed $data
	 * @return void
	 */
	public static function log( string $message = '', mixed $data = null ): void {
		if ( ! ( \defined( 'WP_DEBUG' ) && \WP_DEBUG ) ) {
			return;
		}

		// Capture the backtrace
		$trace = debug_backtrace(); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- Logging gated behind WP_DEBUG.

		// Get the file and line number where the error occurred
		$file     = $trace[0]['file'];
		$line     = $trace[0]['line'];
		$function = $trace[1]['function'];

		// Log the error message with file, line, and stack trace
		$error_message = self::$shortname . " LOG: $message from $function in $file on line $line.";
		error_log( $error_message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Logging gated behind WP_DEBUG.

		// Print data if given
		if ( ! is_null( $data ) ) {
			error_log( print_r( $data, true ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log, WordPress.PHP.DevelopmentFunctions.error_log_print_r -- Logging gated behind WP_DEBUG.
		}
	}

	/**
	 * Return a random string of specified length.
	 * Hex alphabet (16 characters) for speed.
	 * Any string with length n will have 16^n options
	 *
	 * @param int $length Default: 32
	 * @return string
	 */
	public static function random_string( int $length = 32 ): string {
		return bin2hex( random_bytes( $length ) );
	}

	/**
	 * Define multiple constants from an array of name/value pairs. Skips constants
	 * that are already defined. Intended for constants that should be overridable
	 * via wp-config.php.
	 *
	 * @param  array $constants
	 * @return void
	 */
	public static function config_defaults( array $constants ): void {
		foreach ( $constants as $key => $default_value ) {
			if ( ! \defined( $key ) ) {
				\define( $key, $default_value );
			}
		}
	}

	/**
	 * Define constant if not already set.
	 *
	 * @param string      $name  Constant name.
	 * @param string|bool $value Constant value.
	 */
	public static function define( $name, $value ) {
		if ( ! \defined( $name ) ) {
			\define( $name, $value );
		}
	}
} // Core
