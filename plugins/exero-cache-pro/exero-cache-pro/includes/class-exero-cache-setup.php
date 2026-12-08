<?php
/**
 * Instalación y desinstalación: advanced-cache.php, WP_CACHE y .htaccess.
 * Todo lo que el plugin agrega lo marca, y al desactivarlo lo quita.
 *
 * @package ExeroCache
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Instalación.
 */
class Exero_Cache_Setup {

	const DROPIN_MARK  = 'EXERO-CACHE-DROPIN';
	const CONFIG_LINE  = "define( 'WP_CACHE', true ); // Added by Exero Cache Pro";
	const HTACCESS_TAG = 'Exero Cache';

	/**
	 * Versión instalada (para aplicar cambios al actualizar).
	 */
	const VERSION_OPTION = 'exero_cache_version';

	/**
	 * Se anota acá cuando el servidor no aceptó las reglas del .htaccess.
	 */
	const HTACCESS_FAILED_OPTION = 'exero_cache_htaccess_failed';

	/**
	 * Al activar el plugin.
	 */
	public static function activate() {
		$base = exero_cache_base_dir();
		foreach ( array( $base, $base . '/pages', $base . '/min' ) as $dir ) {
			if ( wp_mkdir_p( $dir ) ) {
				Exero_Cache_Page::protect_dir( $dir );
			}
		}
		Exero_Cache_Settings::write_config();
		delete_option( self::HTACCESS_FAILED_OPTION );
		self::sync();
		update_option( self::VERSION_OPTION, EXERO_CACHE_VERSION );
		if ( ! wp_next_scheduled( 'exero_cache_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'exero_cache_cleanup' );
		}
	}

	/**
	 * Después de actualizar el plugin (WordPress no avisa con el aviso de
	 * activación): se vuelven a escribir los archivos y se vacía la caché.
	 */
	public static function maybe_upgrade() {
		if ( get_option( self::VERSION_OPTION ) === EXERO_CACHE_VERSION ) {
			return;
		}
		update_option( self::VERSION_OPTION, EXERO_CACHE_VERSION );
		Exero_Cache_Settings::write_config();
		self::sync();
		Exero_Cache_Page::purge_all();
		if ( ! wp_next_scheduled( 'exero_cache_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'exero_cache_cleanup' );
		}
	}

	/**
	 * Al desactivar: deja todo como estaba.
	 */
	public static function deactivate() {
		self::remove_dropin();
		self::remove_wp_cache_constant();
		self::remove_htaccess();
		Exero_Cache_Page::$shutting_down = true;
		Exero_Cache_Page::rrmdir( exero_cache_base_dir() );
		wp_clear_scheduled_hook( 'exero_cache_cleanup' );
	}

	/**
	 * Aplica los ajustes actuales a los archivos del servidor.
	 */
	public static function sync() {
		$s = Exero_Cache_Settings::all();
		if ( $s['page_cache'] ) {
			if ( self::install_dropin() ) {
				self::add_wp_cache_constant();
			}
		} else {
			self::remove_dropin();
			self::remove_wp_cache_constant();
		}
		// Si el servidor ya rechazó las reglas una vez, no se insiste hasta que
		// el usuario vuelva a guardar los ajustes.
		if ( $s['browser_cache'] && ! get_option( self::HTACCESS_FAILED_OPTION ) ) {
			self::add_htaccess();
		} else {
			self::remove_htaccess();
		}
	}

	/* ---------------------------------------------------------------------
	 * advanced-cache.php
	 * ------------------------------------------------------------------- */

	/**
	 * Ruta del drop-in.
	 *
	 * WordPress core only loads this drop-in from WP_CONTENT_DIR (see
	 * wp-settings.php), so that constant is its only valid location.
	 *
	 * @return string
	 */
	public static function dropin_path() {
		return WP_CONTENT_DIR . '/advanced-cache.php';
	}

	/**
	 * Estado del drop-in: ours, other o none.
	 *
	 * @return string
	 */
	public static function dropin_status() {
		$path = self::dropin_path();
		if ( ! file_exists( $path ) ) {
			return 'none';
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
		$content = (string) file_get_contents( $path );
		return false !== strpos( $content, self::DROPIN_MARK ) ? 'ours' : 'other';
	}

	/**
	 * Instala el drop-in (nunca pisa el de otro plugin).
	 *
	 * @return bool
	 */
	public static function install_dropin() {
		$status = self::dropin_status();
		if ( 'other' === $status ) {
			return false;
		}
		$serve   = EXERO_CACHE_DIR . 'includes/serve.php';
		$content = "<?php\n"
			. "// Exero Cache Pro: automatically generated file. Do not edit.\n"
			. '// ' . self::DROPIN_MARK . "\n"
			. "if ( ! defined( 'ABSPATH' ) ) { exit; }\n"
			. '$exero_cache_serve_file = ' . var_export( $serve, true ) . ";\n" // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- Writes a PHP file; not used for debugging.
			. "if ( is_readable( \$exero_cache_serve_file ) ) {\n"
			. "\trequire_once \$exero_cache_serve_file;\n"
			. "\tif ( function_exists( 'exero_cache_serve' ) ) { exero_cache_serve(); }\n"
			. "}\n";

		if ( 'ours' === $status ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
			if ( file_get_contents( self::dropin_path() ) === $content ) {
				return true;
			}
		}
		if ( ! wp_is_writable( dirname( self::dropin_path() ) ) && ! ( file_exists( self::dropin_path() ) && wp_is_writable( self::dropin_path() ) ) ) {
			return false;
		}
		return Exero_Cache_Page::write_file( self::dropin_path(), $content );
	}

	/**
	 * Quita el drop-in solo si es nuestro.
	 */
	public static function remove_dropin() {
		if ( 'ours' === self::dropin_status() ) {
			wp_delete_file( self::dropin_path() );
		}
	}

	/* ---------------------------------------------------------------------
	 * WP_CACHE en wp-config.php
	 * ------------------------------------------------------------------- */

	/**
	 * Ubicación de wp-config.php.
	 *
	 * @return string|false
	 */
	public static function wp_config_path() {
		if ( file_exists( ABSPATH . 'wp-config.php' ) ) {
			return ABSPATH . 'wp-config.php';
		}
		$up = dirname( ABSPATH ) . '/wp-config.php';
		if ( file_exists( $up ) && ! file_exists( dirname( ABSPATH ) . '/wp-settings.php' ) ) {
			return $up;
		}
		return false;
	}

	/**
	 * Agrega WP_CACHE = true, solo si no está definida en ningún lado.
	 *
	 * @return bool
	 */
	public static function add_wp_cache_constant() {
		if ( defined( 'WP_CACHE' ) && WP_CACHE ) {
			return true;
		}
		$path = self::wp_config_path();
		if ( ! $path || ! wp_is_writable( $path ) ) {
			return false;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
		$conf = file_get_contents( $path );
		if ( ! is_string( $conf ) || '' === $conf ) {
			return false;
		}
		if ( preg_match( '/define\s*\(\s*[\'"]WP_CACHE[\'"]/i', $conf ) ) {
			return false; // Ya está definida (aunque sea en false): no se toca.
		}
		if ( preg_match( '/\bdeclare\s*\(/i', $conf ) ) {
			return false; // "declare" tiene que ser la primera instrucción: no se le antepone nada.
		}
		$count = 0;
		$new   = preg_replace( '/^<\?php\s*/', "<?php\n" . self::CONFIG_LINE . "\n", $conf, 1, $count );
		if ( 1 !== $count || ! is_string( $new ) || strlen( $new ) <= strlen( $conf ) ) {
			return false;
		}
		return self::put_wp_config( $path, $new, $conf );
	}

	/**
	 * Escribe wp-config.php y comprueba que haya quedado completo. Si la
	 * escritura falla a mitad de camino (disco lleno, por ejemplo), vuelve a
	 * dejar el contenido original.
	 *
	 * @param string $path     Ruta de wp-config.php.
	 * @param string $content  Contenido nuevo.
	 * @param string $original Contenido anterior.
	 * @return bool
	 */
	private static function put_wp_config( $path, $content, $original ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Written in place to keep the same file and its permissions.
		$bytes = file_put_contents( $path, $content, LOCK_EX );
		if ( strlen( $content ) !== $bytes ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Restores the original content.
			file_put_contents( $path, $original, LOCK_EX );
			return false;
		}
		if ( function_exists( 'wp_opcache_invalidate' ) ) {
			wp_opcache_invalidate( $path, true );
		}
		return true;
	}

	/**
	 * Quita la línea que agregamos.
	 */
	public static function remove_wp_cache_constant() {
		$path = self::wp_config_path();
		if ( ! $path || ! wp_is_writable( $path ) ) {
			return;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
		$conf = file_get_contents( $path );
		if ( ! is_string( $conf ) || false === strpos( $conf, self::CONFIG_LINE ) ) {
			return;
		}
		$new = str_replace( self::CONFIG_LINE . "\n", '', $conf );
		$new = str_replace( self::CONFIG_LINE, '', $new );
		if ( '' === trim( $new ) ) {
			return; // Nunca se deja wp-config.php vacío.
		}
		self::put_wp_config( $path, $new, $conf );
	}

	/* ---------------------------------------------------------------------
	 * .htaccess (solo Apache / LiteSpeed)
	 * ------------------------------------------------------------------- */

	/**
	 * Ruta del .htaccess.
	 *
	 * @return string
	 */
	public static function htaccess_path() {
		if ( ! function_exists( 'get_home_path' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		return get_home_path() . '.htaccess';
	}

	/**
	 * ¿El servidor usa .htaccess?
	 *
	 * @return bool
	 */
	public static function uses_htaccess() {
		global $is_apache;
		return (bool) $is_apache;
	}

	/**
	 * Reglas de caché del navegador y compresión.
	 *
	 * @return array
	 */
	private static function htaccess_rules() {
		// AddOutputFilterByType depende de mod_filter: sin esa comprobación, un
		// servidor que no lo tenga respondería con error 500.
		$rules = array(
			'<IfModule mod_deflate.c>',
			'<IfModule mod_filter.c>',
			'AddOutputFilterByType DEFLATE text/html text/plain text/css text/xml text/javascript application/javascript application/json application/xml image/svg+xml font/ttf font/otf',
			'</IfModule>',
			'</IfModule>',
			'<IfModule mod_expires.c>',
			'ExpiresActive On',
		);
		$long  = array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif', 'image/svg+xml', 'image/x-icon', 'image/vnd.microsoft.icon', 'font/woff', 'font/woff2', 'font/ttf', 'font/otf', 'application/font-woff', 'application/font-woff2', 'video/mp4', 'video/webm' );
		foreach ( $long as $type ) {
			$rules[] = 'ExpiresByType ' . $type . ' "access plus 1 year"';
		}
		foreach ( array( 'text/css', 'text/javascript', 'application/javascript' ) as $type ) {
			$rules[] = 'ExpiresByType ' . $type . ' "access plus 1 month"';
		}
		$rules[] = '</IfModule>';
		return $rules;
	}

	/**
	 * Agrega el bloque al .htaccess.
	 *
	 * @return bool
	 */
	public static function add_htaccess() {
		if ( ! self::uses_htaccess() ) {
			return false;
		}
		$path = self::htaccess_path();
		if ( file_exists( $path ) ? ! wp_is_writable( $path ) : ! wp_is_writable( dirname( $path ) ) ) {
			return false;
		}
		if ( ! function_exists( 'insert_with_markers' ) ) {
			require_once ABSPATH . 'wp-admin/includes/misc.php';
		}

		$rules = self::htaccess_rules();
		if ( extract_from_markers( $path, self::HTACCESS_TAG ) === $rules ) {
			return true; // Ya están escritas tal cual.
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
		$original = file_exists( $path ) ? file_get_contents( $path ) : null;
		if ( ! insert_with_markers( $path, self::HTACCESS_TAG, $rules ) ) {
			return false;
		}

		// Prueba y vuelta atrás: si con las reglas nuevas el sitio responde con
		// error 500, se restaura el archivo tal como estaba.
		if ( self::site_fails() ) {
			if ( is_string( $original ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Restores the original content.
				file_put_contents( $path, $original, LOCK_EX );
			} else {
				wp_delete_file( $path );
			}
			update_option( self::HTACCESS_FAILED_OPTION, 1, false );
			return false;
		}
		return true;
	}

	/**
	 * Pide la portada del propio sitio para saber si sigue respondiendo.
	 * Solo un error 500 cuenta como falla: si el pedido no se puede hacer
	 * (hay servidores que no se dejan consultar a sí mismos), no se asume nada.
	 *
	 * @return bool
	 */
	private static function site_fails() {
		$response = wp_remote_get(
			home_url( '/' ),
			array(
				'timeout'     => 8,
				'redirection' => 0,
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter for requests to the site itself.
				'sslverify'   => apply_filters( 'https_local_ssl_verify', false ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return false;
		}
		return 500 === (int) wp_remote_retrieve_response_code( $response );
	}

	/**
	 * Quita el bloque completo (con sus marcas).
	 */
	public static function remove_htaccess() {
		$path = self::htaccess_path();
		if ( ! is_readable( $path ) || ! wp_is_writable( $path ) ) {
			return;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
		$content = (string) file_get_contents( $path );
		if ( false === strpos( $content, '# BEGIN ' . self::HTACCESS_TAG ) ) {
			return;
		}
		$new = preg_replace( '/\n*# BEGIN ' . preg_quote( self::HTACCESS_TAG, '/' ) . '.*?# END ' . preg_quote( self::HTACCESS_TAG, '/' ) . '\n?/s', '', $content );
		if ( is_string( $new ) ) {
			if ( '' !== $new && "\n" !== substr( $new, -1 ) ) {
				$new .= "\n";
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Written in place to keep the same file and its permissions.
			file_put_contents( $path, $new, LOCK_EX );
		}
	}
}
