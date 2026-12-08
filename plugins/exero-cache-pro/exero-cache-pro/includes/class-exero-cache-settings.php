<?php
/**
 * Ajustes del plugin.
 *
 * @package ExeroCache
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Guarda, valida y exporta los ajustes.
 */
class Exero_Cache_Settings {

	const OPTION = 'exero_cache_settings';

	/**
	 * Valores por defecto: prudentes para no romper nada al activar.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'page_cache'      => 1,
			'lifetime'        => 10,
			'mobile_separate' => 0,
			'exclude_urls'    => '',
			'optimize_mode'   => 'off',
			'minify_css'      => 1,
			'minify_js'       => 1,
			'minify_html'     => 1,
			'exclude_assets'  => '',
			'img_compress'    => 1,
			'img_quality'     => 82,
			'img_max_width'   => 2560,
			'img_webp'        => 0,
			'browser_cache'   => 1,
		);
	}

	/**
	 * Todos los ajustes.
	 *
	 * @return array
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		$all   = wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );

		// La caché de páginas todavía no está preparada para redes multisitio.
		if ( is_multisite() ) {
			$all['page_cache'] = 0;
		}
		return $all;
	}

	/**
	 * Un ajuste.
	 *
	 * @param string $key Clave.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Convierte un textarea en lista de líneas no vacías.
	 *
	 * @param string $text Texto.
	 * @return array
	 */
	public static function lines( $text ) {
		$out = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
			$line = trim( $line );
			if ( '' !== $line ) {
				$out[] = $line;
			}
		}
		return $out;
	}

	/**
	 * Valida lo que llega del formulario.
	 *
	 * @param mixed $in Datos.
	 * @return array
	 */
	public static function sanitize( $in ) {
		$in  = is_array( $in ) ? $in : array();
		$out = array();

		foreach ( array( 'page_cache', 'mobile_separate', 'minify_css', 'minify_js', 'minify_html', 'img_compress', 'img_webp', 'browser_cache' ) as $key ) {
			$out[ $key ] = empty( $in[ $key ] ) ? 0 : 1;
		}

		$lifetime        = isset( $in['lifetime'] ) ? (int) $in['lifetime'] : 10;
		$out['lifetime'] = in_array( $lifetime, array( 2, 6, 10, 12, 24, 48, 168 ), true ) ? $lifetime : 10;

		$mode                 = isset( $in['optimize_mode'] ) ? (string) $in['optimize_mode'] : 'off';
		$out['optimize_mode'] = in_array( $mode, array( 'off', 'test', 'on' ), true ) ? $mode : 'off';

		$quality            = isset( $in['img_quality'] ) ? (int) $in['img_quality'] : 82;
		$out['img_quality'] = min( 95, max( 50, $quality ) );

		$width                = isset( $in['img_max_width'] ) ? (int) $in['img_max_width'] : 2560;
		$out['img_max_width'] = in_array( $width, array( 0, 1280, 1600, 1920, 2560 ), true ) ? $width : 2560;

		// WordPress ya quita las barras antes de llamar a esta función.
		$out['exclude_urls']   = isset( $in['exclude_urls'] ) ? sanitize_textarea_field( $in['exclude_urls'] ) : '';
		$out['exclude_assets'] = isset( $in['exclude_assets'] ) ? sanitize_textarea_field( $in['exclude_assets'] ) : '';

		return $out;
	}

	/**
	 * Ruta del archivo de configuración que lee advanced-cache.php.
	 *
	 * @return string
	 */
	public static function config_file() {
		return exero_cache_base_dir() . '/config.php';
	}

	/**
	 * Dominios propios del sitio (con y sin www), en minúsculas y sin puerto.
	 * Con una lista vacía no se restringe ningún dominio.
	 *
	 * @return array
	 */
	public static function site_hosts() {
		$hosts = array();
		foreach ( array( home_url(), site_url() ) as $url ) {
			$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
			if ( '' === $host ) {
				continue;
			}
			// Dominios con acentos o eñes: el navegador los envía en otra
			// codificación, así que no se puede comparar. Mejor no restringir.
			if ( preg_match( '/[^a-z0-9.\-]/', $host ) ) {
				return array();
			}
			$bare    = 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : $host;
			$hosts[] = $bare;
			$hosts[] = 'www.' . $bare;
		}
		/**
		 * Permite sumar dominios (por ejemplo, un dominio por idioma).
		 *
		 * @param array $hosts Dominios en minúsculas, sin puerto.
		 */
		$hosts = apply_filters( 'exero_cache_hosts', array_values( array_unique( $hosts ) ) );
		return is_array( $hosts ) ? array_values( array_filter( array_map( 'strval', $hosts ) ) ) : array();
	}

	/**
	 * Escribe la configuración que necesita el drop-in (que corre sin base de datos).
	 *
	 * @return bool
	 */
	public static function write_config() {
		$s      = self::all();
		$config = array(
			'page_cache' => (int) $s['page_cache'],
			'lifetime'   => (int) $s['lifetime'],
			'mobile'     => (int) $s['mobile_separate'],
			'no_cache'   => self::lines( $s['exclude_urls'] ),
			'hosts'      => self::site_hosts(),
			'charset'    => get_option( 'blog_charset' ) ? get_option( 'blog_charset' ) : 'UTF-8',
		);

		$dir = exero_cache_base_dir();
		if ( ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		Exero_Cache_Page::protect_dir( $dir );

		$php = "<?php\n// Exero Cache Pro: automatically generated file.\nif ( ! defined( 'ABSPATH' ) ) { exit; }\nreturn " . var_export( $config, true ) . ";\n"; // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- Writes a PHP configuration file; not used for debugging.

		$ok = Exero_Cache_Page::write_file( self::config_file(), $php );
		exero_cache_read_config( true );
		return $ok;
	}
}
