<?php
/**
 * Installation, drop-in, configuration, and web-server integration.
 *
 * @package BrighteryCacheKing
 */

defined( 'ABSPATH' ) || exit;

final class BRIGHTERY_CACHE_KING_Installer {
	const DROPIN_SIGNATURE  = 'Brightery Cache King advanced cache drop-in';
	const HTACCESS_BEGIN    = '# BEGIN Brightery Cache King';
	const HTACCESS_END      = '# END Brightery Cache King';
	const WP_CONFIG_BEGIN   = '// BEGIN Brightery Cache King';
	const WP_CONFIG_END     = '// END Brightery Cache King';

	/**
	 * Activate the plugin.
	 *
	 * @param bool $network_wide Whether this is a network activation.
	 * @return void
	 */
	public static function activate( $network_wide = false ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$pro = 'brightery-cache-king-pro/brightery-cache-king-pro.php';
		if ( is_plugin_active( $pro ) || ( is_multisite() && is_plugin_active_for_network( $pro ) ) ) {
			wp_die(
				esc_html__( 'Brightery Cache King Pro is active. Deactivate Pro before activating the Free edition.', 'brightery-cache-king' ),
				esc_html__( 'Cache King activation blocked', 'brightery-cache-king' ),
				array( 'back_link' => true, 'response' => 400 )
			);
		}

		if ( is_multisite() && $network_wide ) {
			$site_ids = get_sites( array( 'fields' => 'ids', 'number' => 0 ) );
			foreach ( $site_ids as $site_id ) {
				switch_to_blog( $site_id );
				add_option( BRIGHTERY_CACHE_KING_Utils::OPTION_SETTINGS, BRIGHTERY_CACHE_KING_Utils::defaults(), '', false );
				restore_current_blog();
			}
		} else {
			add_option( BRIGHTERY_CACHE_KING_Utils::OPTION_SETTINGS, BRIGHTERY_CACHE_KING_Utils::defaults(), '', false );
		}

		self::setup();
		BRIGHTERY_CACHE_KING_Warmer::token();
		BRIGHTERY_CACHE_KING_Warmer::schedule_home();
		update_option( BRIGHTERY_CACHE_KING_Utils::OPTION_VERSION, BRIGHTERY_CACHE_KING_VERSION, false );
	}

	/**
	 * Deactivate cleanly while retaining user settings for reactivation.
	 *
	 * @return void
	 */
	public static function deactivate() {
		BRIGHTERY_CACHE_KING_Warmer::cancel_queue();
		wp_clear_scheduled_hook( BRIGHTERY_CACHE_KING_Warmer::HOME_HOOK );
		self::remove_htaccess_rules();
		self::remove_dropin();
		self::remove_wp_cache_constant();
		BRIGHTERY_CACHE_KING_Utils::delete_tree( BRIGHTERY_CACHE_KING_Utils::cache_root(), true );
	}

	/**
	 * Remove settings and generated files when WordPress deletes the plugin.
	 *
	 * @return void
	 */
	public static function uninstall() {
		self::deactivate();

		if ( is_multisite() ) {
			$site_ids = get_sites( array( 'fields' => 'ids', 'number' => 0 ) );
			foreach ( $site_ids as $site_id ) {
				switch_to_blog( $site_id );
				self::delete_options();
				restore_current_blog();
			}
		} else {
			self::delete_options();
		}
	}

	/**
	 * Build or repair every integration owned by the plugin.
	 *
	 * @return array<int,array{type:string,message:string}>
	 */
	public static function setup() {
		$messages = array();

		if ( ! self::create_cache_files() ) {
			$messages[] = self::message( 'error', __( 'The cache directory could not be created or written.', 'brightery-cache-king' ) );
		}

		$wp_cache = self::enable_wp_cache();
		if ( true !== $wp_cache ) {
			$messages[] = self::message( 'warning', $wp_cache );
		}

		$dropin = self::install_dropin();
		if ( true !== $dropin ) {
			$messages[] = self::message( 'warning', $dropin );
		}

		if ( ! self::write_config() ) {
			$messages[] = self::message( 'error', __( 'The early-cache configuration file could not be written.', 'brightery-cache-king' ) );
		}
		if ( ! self::write_nginx_example() ) {
			$messages[] = self::message( 'warning', __( 'The Nginx configuration example could not be written.', 'brightery-cache-king' ) );
		}

		$htaccess = self::install_htaccess_rules();
		if ( is_string( $htaccess ) && '' !== $htaccess ) {
			$messages[] = self::message( 'info', $htaccess );
		}

		update_option( BRIGHTERY_CACHE_KING_Utils::OPTION_SETUP_MESSAGES, $messages, false );
		return $messages;
	}

	/**
	 * Create cache directories and their defensive .htaccess file.
	 *
	 * @return bool
	 */
	private static function create_cache_files() {
		$root  = BRIGHTERY_CACHE_KING_Utils::cache_root();
		$pages = BRIGHTERY_CACHE_KING_Utils::pages_root();
		$filesystem = BRIGHTERY_CACHE_KING_Utils::filesystem();
		if ( ( ! is_dir( $pages ) && ! wp_mkdir_p( $pages ) ) || ! $filesystem->is_writable( $root ) ) {
			return false;
		}

		$settings = BRIGHTERY_CACHE_KING_Utils::settings();
		$ttl      = (int) $settings['browser_ttl'];
		$rules    = "Options -Indexes\n";
		$rules   .= "<IfModule mod_headers.c>\n";
		$rules   .= "  <FilesMatch \"\\.html$\">\n";
		$rules   .= "    Header always set X-Brightery-Cache \"HIT\"\n";
		$rules   .= "    Header always set X-Brightery-Cache-Mode \"STATIC\"\n";
		$rules   .= '    Header always set Cache-Control "public, max-age=' . $ttl . ', must-revalidate"' . "\n";
		$rules   .= "  </FilesMatch>\n";
		$rules   .= "</IfModule>\n";
		$rules   .= "<FilesMatch \"^(config\\.php|nginx\\.conf\\.example|.*\\.(?:tmp|lock))$\">\n";
		$rules   .= "  <IfModule mod_authz_core.c>\n    Require all denied\n  </IfModule>\n";
		$rules   .= "  <IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n  </IfModule>\n";
		$rules   .= "</FilesMatch>\n";

		$index = "<?php\n// Silence is golden.\n";
		return BRIGHTERY_CACHE_KING_Utils::atomic_write( $root . '/.htaccess', $rules )
			&& BRIGHTERY_CACHE_KING_Utils::atomic_write( $root . '/index.php', $index );
	}

	/**
	 * Write the PHP array used by the pre-WordPress drop-in.
	 *
	 * @return bool
	 */
	public static function write_config() {
		$settings = BRIGHTERY_CACHE_KING_Utils::settings();
		$sites    = self::site_map();
		$config   = array(
			'version'            => BRIGHTERY_CACHE_KING_VERSION,
			'enabled'            => (bool) $settings['enabled'],
			'gzip'               => (bool) $settings['gzip'],
			'browser_ttl'         => (int) $settings['browser_ttl'],
			'pages_root'          => BRIGHTERY_CACHE_KING_Utils::pages_root(),
			'sites'               => $sites,
			'excluded_paths'      => BRIGHTERY_CACHE_KING_Utils::lines( $settings['excluded_paths'] ),
			'ignored_query_args'  => BRIGHTERY_CACHE_KING_Utils::lines( $settings['ignored_query_args'] ),
			'excluded_cookies'    => BRIGHTERY_CACHE_KING_Utils::lines( $settings['excluded_cookies'] ),
			'warm_token_hash'      => hash( 'sha256', BRIGHTERY_CACHE_KING_Warmer::token() ),
		);

		$encoded_config = wp_json_encode( $config );
		if ( false === $encoded_config ) {
			return false;
		}

		$content  = "<?php\n";
		$content .= "/** Brightery Cache King generated configuration. */\n";
		$content .= "defined( 'ABSPATH' ) || exit;\n";
		$content .= 'return json_decode( ' . self::php_string_literal( $encoded_config ) . ", true );\n";

		return BRIGHTERY_CACHE_KING_Utils::atomic_write( BRIGHTERY_CACHE_KING_Utils::config_file(), $content );
	}

	/**
	 * Build the allowed host-to-home-path map.
	 *
	 * @return array<string,string>
	 */
	private static function site_map() {
		$sites = array();

		if ( is_multisite() ) {
			$site_ids = get_sites( array( 'fields' => 'ids', 'number' => 0 ) );
			foreach ( $site_ids as $site_id ) {
				switch_to_blog( $site_id );
				$site = BRIGHTERY_CACHE_KING_Utils::current_site();
				if ( '' !== $site['host'] ) {
					$sites[ $site['host'] ] = self::normalize_home_path( $site['path'] );
				}
				restore_current_blog();
			}
		} else {
			$site = BRIGHTERY_CACHE_KING_Utils::current_site();
			if ( '' !== $site['host'] ) {
				$sites[ $site['host'] ] = self::normalize_home_path( $site['path'] );
			}
		}

		return $sites;
	}

	/** @return string */
	private static function normalize_home_path( $path ) {
		$path = '/' . trim( (string) $path, '/' );
		return '/' === $path ? '/' : $path . '/';
	}

	/**
	 * Install the advanced-cache.php drop-in unless another plugin owns it.
	 *
	 * @return true|string
	 */
	private static function install_dropin() {
		$dropin = trailingslashit( WP_CONTENT_DIR ) . 'advanced-cache.php';
		$filesystem = BRIGHTERY_CACHE_KING_Utils::filesystem();
		if ( file_exists( $dropin ) ) {
			$existing = (string) $filesystem->get_contents( $dropin );
			if ( false === strpos( $existing, self::DROPIN_SIGNATURE ) ) {
				return __( 'Another plugin owns advanced-cache.php. Cache King will generate pages, but early delivery is unavailable until that conflict is removed.', 'brightery-cache-king' );
			}
		}

		$runtime = BRIGHTERY_CACHE_KING_DIR . 'includes/class-brightery-cache-king-dropin.php';
		$content = "<?php\n";
		$content .= '/** ' . self::DROPIN_SIGNATURE . ". */\n";
		$content .= "defined( 'ABSPATH' ) || exit;\n";
		$content .= '$brightery_cache_king_runtime = ' . self::php_string_literal( $runtime ) . ";\n";
		$content .= '$brightery_cache_king_config = ' . self::php_string_literal( BRIGHTERY_CACHE_KING_Utils::config_file() ) . ";\n";
		$content .= "if ( is_file( \$brightery_cache_king_runtime ) ) {\n";
		$content .= "    require_once \$brightery_cache_king_runtime;\n";
		$content .= "    if ( class_exists( 'BRIGHTERY_CACHE_KING_Dropin', false ) ) {\n";
		$content .= "        BRIGHTERY_CACHE_KING_Dropin::serve( \$brightery_cache_king_config );\n";
		$content .= "    }\n}\n";

		return self::atomic_external_write( $dropin, $content ) ? true : __( 'advanced-cache.php could not be installed. Check wp-content permissions.', 'brightery-cache-king' );
	}

	/**
	 * Enable the WordPress WP_CACHE switch without changing an existing definition.
	 *
	 * @return true|string
	 */
	private static function enable_wp_cache() {
		$config_file = self::wp_config_file();
		$filesystem  = BRIGHTERY_CACHE_KING_Utils::filesystem();
		if ( ! $config_file || ! $filesystem->is_readable( $config_file ) ) {
			return __( 'wp-config.php could not be found. Add define( \'WP_CACHE\', true ); manually for early cache delivery.', 'brightery-cache-king' );
		}

		$content = (string) $filesystem->get_contents( $config_file );
		if ( preg_match( '/define\s*\(\s*[\'\"]WP_CACHE[\'\"]\s*,\s*true\s*\)/i', $content ) ) {
			return true;
		}
		if ( preg_match( '/define\s*\(\s*[\'\"]WP_CACHE[\'\"]/i', $content ) ) {
			return __( 'WP_CACHE is already defined as a non-true value. Change it to true manually to enable early cache delivery.', 'brightery-cache-king' );
		}

		$block = self::WP_CONFIG_BEGIN . "\ndefine( 'WP_CACHE', true );\n" . self::WP_CONFIG_END . "\n\n";
		$tokens = array( '/* That\'s all', "require_once ABSPATH . 'wp-settings.php'", 'require_once(ABSPATH . \'wp-settings.php\')' );
		$offset = false;
		foreach ( $tokens as $token ) {
			$offset = strpos( $content, $token );
			if ( false !== $offset ) {
				break;
			}
		}

		if ( false === $offset ) {
			$closing_tag = strrpos( $content, '?>' );
			$new_content = false === $closing_tag
				? $content . "\n" . $block
				: substr( $content, 0, $closing_tag ) . $block . substr( $content, $closing_tag );
		} else {
			$new_content = substr( $content, 0, $offset ) . $block . substr( $content, $offset );
		}
		if ( ! self::atomic_external_write( $config_file, $new_content ) ) {
			return __( 'wp-config.php is not writable. Add define( \'WP_CACHE\', true ); manually for early cache delivery.', 'brightery-cache-king' );
		}

		update_option( BRIGHTERY_CACHE_KING_Utils::OPTION_OWNS_WP_CACHE, 1, false );
		return true;
	}

	/**
	 * Add direct static-file rules before the WordPress rewrite block.
	 *
	 * @return true|string
	 */
	private static function install_htaccess_rules() {
		self::remove_htaccess_rules();

		$settings = BRIGHTERY_CACHE_KING_Utils::settings();
		if ( empty( $settings['enabled'] ) || empty( $settings['direct_delivery'] ) ) {
			return true;
		}
		if ( is_multisite() ) {
			return __( 'Multisite uses early PHP delivery; direct .htaccess delivery is intentionally disabled for network safety.', 'brightery-cache-king' );
		}
		if ( ! self::server_supports_htaccess() ) {
			return __( 'Direct static delivery is unavailable on this server, so Cache King will use its early drop-in mode.', 'brightery-cache-king' );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		$home_path = get_home_path();
		$htaccess  = trailingslashit( $home_path ) . '.htaccess';
		$cache     = wp_normalize_path( BRIGHTERY_CACHE_KING_Utils::pages_root() );
		$home      = wp_normalize_path( $home_path );
		if ( 0 !== strpos( $cache, $home ) ) {
			return __( 'The cache directory is outside the public WordPress path, so direct static delivery cannot be enabled.', 'brightery-cache-king' );
		}

		$relative_cache = ltrim( substr( $cache, strlen( $home ) ), '/' );
		$site           = BRIGHTERY_CACHE_KING_Utils::current_site();
		$host           = $site['host'];
		if ( '' === $host ) {
			return __( 'The site host could not be resolved for direct static delivery.', 'brightery-cache-king' );
		}

		$cookie_patterns = array_map( 'preg_quote', BRIGHTERY_CACHE_KING_Utils::lines( $settings['excluded_cookies'] ) );
		$cookie_regex    = implode( '|', $cookie_patterns );
		$host_regex      = preg_quote( $host, '#' ) . '(?::[0-9]+)?';
		$absolute_base   = rtrim( $cache, '/' ) . '/' . $host;
		$relative_base   = rtrim( $relative_cache, '/' ) . '/' . $host;

		$rewrite_base = '/' . trim( $site['path'], '/' );
		$rewrite_base = '/' === $rewrite_base ? '/' : $rewrite_base . '/';
		$end_flag     = self::apache_supports_end_flag() ? 'END' : 'L';
		$rules        = self::HTACCESS_BEGIN . "\n<IfModule mod_rewrite.c>\nRewriteEngine On\n";
		$rules       .= 'RewriteBase ' . $rewrite_base . "\n";
		$targets = array(
			array( '^$', 'index.html', 'index.html' ),
		);
		if ( get_option( 'permalink_structure' ) ) {
			$targets[] = array( '^(.+)/$', '$1/index.html', '$1/index.html' );
			$targets[] = array( '^(.+)$', '$1.html', '$1.html' );
		}

		foreach ( $targets as $target ) {
			$rules .= "RewriteCond %{REQUEST_METHOD} ^(?:GET|HEAD)$\n";
			$rules .= "RewriteCond %{QUERY_STRING} ^$\n";
			$rules .= "RewriteCond %{HTTP:X-Brightery-Cache-Warm} ^$\n";
			if ( '' !== $cookie_regex ) {
				$rules .= 'RewriteCond %{HTTP:Cookie} !(' . $cookie_regex . ") [NC]\n";
			}
			$rules .= 'RewriteCond %{HTTP_HOST} ^' . $host_regex . "$ [NC]\n";
			$rules .= 'RewriteCond ' . self::escape_htaccess_path( $absolute_base . '/' . $target[1] ) . " -f\n";
			$rules .= 'RewriteRule ' . $target[0] . ' ' . $relative_base . '/' . $target[2] . ' [' . $end_flag . "]\n";
		}
		$rules .= "</IfModule>\n" . self::HTACCESS_END . "\n\n";

		$filesystem = BRIGHTERY_CACHE_KING_Utils::filesystem();
		$content    = file_exists( $htaccess ) ? (string) $filesystem->get_contents( $htaccess ) : '';
		$offset  = strpos( $content, '# BEGIN WordPress' );
		$content = false === $offset ? $rules . $content : substr( $content, 0, $offset ) . $rules . substr( $content, $offset );

		return self::atomic_external_write( $htaccess, $content ) ? true : __( '.htaccess is not writable; early drop-in mode remains active.', 'brightery-cache-king' );
	}

	/**
	 * Remove only the marker block owned by this plugin.
	 *
	 * @return bool
	 */
	public static function remove_htaccess_rules() {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$htaccess = trailingslashit( get_home_path() ) . '.htaccess';
		$filesystem = BRIGHTERY_CACHE_KING_Utils::filesystem();
		if ( ! file_exists( $htaccess ) || ! $filesystem->is_readable( $htaccess ) ) {
			return true;
		}

		$content = (string) $filesystem->get_contents( $htaccess );
		$clean   = preg_replace( '/^' . preg_quote( self::HTACCESS_BEGIN, '/' ) . '.*?' . preg_quote( self::HTACCESS_END, '/' ) . "\R*/ms", '', $content );
		if ( $clean === $content ) {
			return true;
		}
		return self::atomic_external_write( $htaccess, $clean );
	}

	/** @return bool */
	private static function server_supports_htaccess() {
		global $is_apache;
		if ( ! empty( $is_apache ) ) {
			return true;
		}
		$software = self::server_software();
		return false !== strpos( $software, 'apache' ) || false !== strpos( $software, 'litespeed' );
	}

	/** @return bool */
	private static function apache_supports_end_flag() {
		$version = '';
		if ( function_exists( 'apache_get_version' ) ) {
			$version = (string) apache_get_version();
		} else {
			$version = self::server_software();
		}
		return preg_match( '/Apache\/(\d+\.\d+)/i', $version, $matches )
			&& version_compare( $matches[1], '2.4', '>=' );
	}

	/** @return string */
	private static function server_software() {
		return isset( $_SERVER['SERVER_SOFTWARE'] )
			? strtolower( sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) )
			: '';
	}

	/**
	 * Exact Nginx location-body directives for no-PHP cache delivery.
	 *
	 * These lines must be merged into the site's existing location / block.
	 *
	 * @return string
	 */
	public static function nginx_rules() {
		$settings = BRIGHTERY_CACHE_KING_Utils::settings();
		$site     = BRIGHTERY_CACHE_KING_Utils::current_site();
		$content  = wp_parse_url( content_url( 'cache/brightery-cache-king/pages/' . $site['host'] ), PHP_URL_PATH );
		$content  = '/' . ltrim( (string) $content, '/' );
		$home     = '/' . trim( $site['path'], '/' );
		$home     = '/' === $home ? '/' : $home . '/';
		$cookies  = array_map( 'preg_quote', BRIGHTERY_CACHE_KING_Utils::lines( $settings['excluded_cookies'] ) );
		$regex    = implode( '|', $cookies );

		$rules  = '# Brightery Cache King ' . BRIGHTERY_CACHE_KING_VERSION . " — merge inside the existing location / block.\n";
		$rules .= "set \$brightery_cache_king_skip 0;\n";
		$rules .= "set \$brightery_cache_king_cache_uri \$uri;\n";
		if ( '/' !== $home ) {
			$prefix = preg_quote( rtrim( $home, '/' ), '#' );
			$rules .= "set \$brightery_cache_king_cache_uri /__brightery_cache_king_bypass__;\n";
			$rules .= 'if ($uri ~ "^' . $prefix . '(?<brightery_cache_king_relative>/.*)$") { set $brightery_cache_king_cache_uri $brightery_cache_king_relative; }' . "\n";
		}
		$rules .= "if (\$request_method !~ \"^(GET|HEAD)\$\") { set \$brightery_cache_king_skip 1; }\n";
		$rules .= "if (\$query_string != \"\") { set \$brightery_cache_king_skip 1; }\n";
		$rules .= 'if ($host != "' . $site['host'] . '") { set $brightery_cache_king_skip 1; }' . "\n";
		if ( '' !== $regex ) {
			$rules .= 'if ($http_cookie ~* "(' . str_replace( '"', '\\"', $regex ) . ')") { set $brightery_cache_king_skip 1; }' . "\n";
		}
		$rules .= 'if ($http_x_brightery_cache_warm != "") { set $brightery_cache_king_skip 1; }' . "\n";
		$rules .= "if (\$brightery_cache_king_skip = 1) { set \$brightery_cache_king_cache_uri /__brightery_cache_king_bypass__; }\n";
		$rules .= 'try_files ' . $content . '$brightery_cache_king_cache_uri/index.html ' . $content . '$brightery_cache_king_cache_uri.html $uri $uri/ /index.php?$args;' . "\n";
		return $rules;
	}

	/** @return bool */
	private static function write_nginx_example() {
		$content  = "# Add the following directives inside the site's existing Nginx location / block.\n";
		$content .= "# Test with: nginx -t && systemctl reload nginx\n\n";
		$content .= self::nginx_rules();
		return BRIGHTERY_CACHE_KING_Utils::atomic_write( BRIGHTERY_CACHE_KING_Utils::cache_root() . '/nginx.conf.example', $content );
	}

	/** @return string */
	private static function escape_htaccess_path( $path ) {
		return str_replace( array( ' ', '#' ), array( '\\ ', '\\#' ), $path );
	}

	/**
	 * Return a health snapshot for the admin screen.
	 *
	 * @return array<string,mixed>
	 */
	public static function status() {
		$dropin         = trailingslashit( WP_CONTENT_DIR ) . 'advanced-cache.php';
		$filesystem     = BRIGHTERY_CACHE_KING_Utils::filesystem();
		$dropin_content = file_exists( $dropin ) ? (string) $filesystem->get_contents( $dropin ) : '';
		$direct         = false;

		require_once ABSPATH . 'wp-admin/includes/file.php';
		$htaccess = trailingslashit( get_home_path() ) . '.htaccess';
		if ( file_exists( $htaccess ) ) {
			$direct = false !== strpos( (string) $filesystem->get_contents( $htaccess ), self::HTACCESS_BEGIN );
		}

		global $is_apache, $is_nginx;
		$software = self::server_software();
		$server   = ! empty( $is_apache ) || false !== strpos( $software, 'apache' ) || false !== strpos( $software, 'litespeed' )
			? 'apache'
			: ( ! empty( $is_nginx ) || false !== strpos( $software, 'nginx' ) ? 'nginx' : 'other' );
		$direct = $direct && 'apache' === $server;

		return array(
			'wp_cache'       => defined( 'WP_CACHE' ) && WP_CACHE,
			'dropin'         => false !== strpos( $dropin_content, self::DROPIN_SIGNATURE ),
			'dropin_conflict'=> '' !== $dropin_content && false === strpos( $dropin_content, self::DROPIN_SIGNATURE ),
			'cache_writable' => $filesystem->is_dir( BRIGHTERY_CACHE_KING_Utils::cache_root() ) && $filesystem->is_writable( BRIGHTERY_CACHE_KING_Utils::cache_root() ),
			'direct'         => $direct,
			'mode'           => $direct ? 'static' : 'early',
			'server'         => $server,
			'nginx_rules'    => self::nginx_rules(),
		);
	}

	/** Remove the drop-in only when it belongs to this plugin. */
	private static function remove_dropin() {
		$dropin = trailingslashit( WP_CONTENT_DIR ) . 'advanced-cache.php';
		$filesystem = BRIGHTERY_CACHE_KING_Utils::filesystem();
		if ( file_exists( $dropin ) ) {
			$content = (string) $filesystem->get_contents( $dropin );
			if ( false !== strpos( $content, self::DROPIN_SIGNATURE ) ) {
				wp_delete_file( $dropin );
			}
		}
	}

	/** Remove the exact wp-config marker only when Cache King added it. */
	private static function remove_wp_cache_constant() {
		if ( ! get_option( BRIGHTERY_CACHE_KING_Utils::OPTION_OWNS_WP_CACHE ) ) {
			return;
		}

		$config_file = self::wp_config_file();
		$filesystem  = BRIGHTERY_CACHE_KING_Utils::filesystem();
		$removed = false;
		if ( $config_file && $filesystem->is_readable( $config_file ) ) {
			$content = (string) $filesystem->get_contents( $config_file );
			$clean   = preg_replace( '/^' . preg_quote( self::WP_CONFIG_BEGIN, '/' ) . '.*?' . preg_quote( self::WP_CONFIG_END, '/' ) . "\R*/ms", '', $content );
			if ( $clean === $content ) {
				$removed = true;
			} else {
				$removed = self::atomic_external_write( $config_file, $clean );
			}
		}
		if ( $removed ) {
			delete_option( BRIGHTERY_CACHE_KING_Utils::OPTION_OWNS_WP_CACHE );
		}
	}

	/** @return string|false */
	private static function wp_config_file() {
		$root   = trailingslashit( ABSPATH ) . 'wp-config.php';
		$parent = dirname( untrailingslashit( ABSPATH ) ) . '/wp-config.php';
		if ( file_exists( $root ) ) {
			return $root;
		}
		if ( file_exists( $parent ) && ! file_exists( dirname( untrailingslashit( ABSPATH ) ) . '/wp-settings.php' ) ) {
			return $parent;
		}
		return false;
	}

	/**
	 * Atomic writer for wp-config.php, .htaccess, and the drop-in.
	 *
	 * @param string $file    Destination.
	 * @param string $content New content.
	 * @return bool
	 */
	private static function atomic_external_write( $file, $content ) {
		$directory = dirname( $file );
		$filesystem = BRIGHTERY_CACHE_KING_Utils::filesystem();
		if ( ! $filesystem->is_dir( $directory ) || ! $filesystem->is_writable( $directory ) && ! $filesystem->is_writable( $file ) ) {
			return false;
		}

		$temp = $directory . '/.' . basename( $file ) . '.brightery-cache-king-' . wp_generate_password( 8, false, false ) . '.tmp';
		if ( ! $filesystem->put_contents( $temp, $content, 0644 ) ) {
			return false;
		}
		if ( ! $filesystem->move( $temp, $file, true ) ) {
			$filesystem->delete( $temp, false, 'f' );
			return false;
		}
		return true;
	}

	/** @return string */
	private static function php_string_literal( $value ) {
		return "'" . str_replace( array( '\\', "'" ), array( '\\\\', "\\'" ), (string) $value ) . "'";
	}

	/** @return array{type:string,message:string} */
	private static function message( $type, $message ) {
		return array( 'type' => $type, 'message' => $message );
	}

	/** Delete all database options owned by this plugin. */
	private static function delete_options() {
		delete_option( BRIGHTERY_CACHE_KING_Utils::OPTION_SETTINGS );
		delete_option( BRIGHTERY_CACHE_KING_Utils::OPTION_VERSION );
		delete_option( BRIGHTERY_CACHE_KING_Utils::OPTION_LAST_PURGE );
		delete_option( BRIGHTERY_CACHE_KING_Utils::OPTION_SETUP_MESSAGES );
		delete_option( BRIGHTERY_CACHE_KING_Utils::OPTION_OWNS_WP_CACHE );
		delete_option( BRIGHTERY_CACHE_KING_Utils::OPTION_WARM_TOKEN );
		delete_option( BRIGHTERY_CACHE_KING_Utils::OPTION_WARM_QUEUE );
		delete_option( BRIGHTERY_CACHE_KING_Utils::OPTION_WARM_PROGRESS );
	}
}
