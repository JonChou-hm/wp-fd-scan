<?php defined( 'WPINC' ) || exit;

/**
 * Writes plugin logs.
 *
 * @link       https://icopydoc.ru
 * @since      0.1.0
 * @version    0.8.0 (19-11-2026)
 *
 * @package    ENGO
 * @subpackage ENGO/includes/core
 */

/**
 * Writes plugin logs.
 *
 * The recommended way is to use the static method:
 *
 *    `ENGO_Error_Log::record( sprintf( '%1$s line: %2$s', 'Text', __LINE__ ) );`
 *
 * The legacy approach using the constructor is still supported for backward compatibility:
 *
 *    `new ENGO_Error_Log( sprintf( '%1$s line: %2$s', 'Text', __LINE__ ) );`
 *
 * However, using the constructor is deprecated and may be removed in a future version.
 *
 * @since      0.1.0
 * @package    ENGO
 * @subpackage ENGO/includes/core
 * @author     Maxim Glazunov <icopydoc@gmail.com>
 */
final class ENGO_Error_Log {

	/**
	 * Cache for the logging status to avoid repeated option lookups.
	 * 
	 * @var bool|null null if status is not yet determined, true if logs are enabled, false otherwise.
	 */
	protected static $logs_enabled = null;

	/**
	 * Flag: directories protected from direct HTTP access during this request.
	 * 
	 * @var array<string, true>
	 */
	protected static $protected_dirs = [];

	/**
	 * Cached log file name.
	 * 
	 * @var string|null
	 */
	protected static $log_file_name = null;

	/**
	 * The text to write to the log file.
	 * 
	 * @var mixed
	 */
	protected $text_to_log;

	/**
	 * Writes plugin logs.
	 * 
	 * Example: `ENGO_Error_Log::record( 'Текст' );`.
	 * 
	 * @param mixed $text_to_log The text to write to the log file.
	 * @param string $log_dir_name Example: `/home/site.ru/public_html/wp-content/uploads/envelope-go/`.
	 * 
	 * @return void
	 */
	public function __construct( $text_to_log, $log_dir_name = ENGO_PLUGIN_UPLOADS_DIR_PATH ) {

		_deprecated_function( 'ENGO_Error_Log::__construct', '0.8.0', 'ENGO_Error_Log::record()' );
		// вызов оставлен для обратной совместимости
		$this->text_to_log = $text_to_log;
		self::record( $text_to_log, $log_dir_name );

	}

	/**
	 * The magic method `__toString`.
	 * 
	 * @return mixed
	 */
	public function __toString() {

		try {
			return self::get_array_as_string( $this->get_text_to_log() );
		} catch (Exception $e) {
			return 'Error in __toString: ' . $e->getMessage();
		}

	}

	/**
	 * Returns the randomized log file name.
	 *
	 * The random suffix is generated once and stored in the DB option
	 * (non-autoloaded). This makes the log URL unpredictable and prevents
	 * unauthenticated access on servers where .htaccess is ignored (nginx).
	 *
	 * @version 0.8.0
	 * 
	 * @return string Example: `envelope-go-k3x9f2pq8w1a.log`
	 */
	public static function get_log_file_name() {

		if ( null !== self::$log_file_name ) {
			return self::$log_file_name;
		}

		if ( is_multisite() ) {
			$suffix = get_blog_option( get_current_blog_id(), 'engo_log_suffix', '' );
		} else {
			$suffix = get_option( 'engo_log_suffix', '' );
		}

		if ( '' === $suffix || ! is_string( $suffix ) || ! ctype_alnum( $suffix ) ) {
			$suffix = wp_generate_password( 12, false ); // a-z, A-Z, 0-9
			if ( is_multisite() ) {
				update_blog_option( get_current_blog_id(), 'engo_log_suffix', $suffix );
			} else {
				update_option( 'engo_log_suffix', $suffix, false ); // false = без автозагрузки
			}
		}

		self::$log_file_name = 'envelope-go-' . $suffix . '.log';
		return self::$log_file_name;

	}

	/**
	 * Creates the log directory and protects it from direct HTTP access.
	 *
	 * Adds an .htaccess denying access to *.log files (Apache) and an
	 * index.php preventing directory listing. Feed files (.xml) remain
	 * publicly accessible - Yandex needs to download them.
	 *
	 * @version 0.8.0
	 * 
	 * @param string $dir_path Example: `/home/site.ru/public_html/wp-content/uploads/envelope-go/`.
	 * 
	 * @return void
	 */
	public static function protect_log_dir( $dir_path ) {

		if ( isset( self::$protected_dirs[ $dir_path ] ) ) {
			return;
		}

		if ( ! wp_mkdir_p( $dir_path ) ) {
			return;
		}

		$htaccess_path = trailingslashit( $dir_path ) . '.htaccess';
		if ( ! file_exists( $htaccess_path ) ) {
			@file_put_contents( $htaccess_path,
				"# ENGO: deny direct access to log files\n"
				. "<FilesMatch \"\\.log\$\">\n"
				. "\t<IfModule mod_authz_core.c>\n"
				. "\t\tRequire all denied\n"
				. "\t</IfModule>\n"
				. "\t<IfModule !mod_authz_core.c>\n"
				. "\t\tOrder deny,allow\n"
				. "\t\tDeny from all\n"
				. "\t</IfModule>\n"
				. "</FilesMatch>\n"
			);
		}

		$index_path = trailingslashit( $dir_path ) . 'index.php';
		if ( ! file_exists( $index_path ) ) {
			@file_put_contents( $index_path, "<?php // Silence is golden.\n" );
		}

		self::$protected_dirs[ $dir_path ] = true;

	}

	/**
	 * Writes data to a log file.
	 *
	 * Performs the following checks and actions:
	 * - Checks if logging is enabled in plugin settings
	 * - Ensures text encoding is UTF-8
	 * - Creates the log directory if it doesn't exist
	 * - Writes data to the log file with exclusive lock (LOCK_EX)
	 *
	 * @since 0.8.0
	 * @param mixed $text_to_log The text to write to the log file.
	 * @param string $log_dir_name Example: `/home/site.ru/public_html/wp-content/uploads/envelope-go/`.
	 * 
	 * @return void
	 */
	public static function record( $text_to_log, $log_dir_name = ENGO_PLUGIN_UPLOADS_DIR_PATH ) {

		if ( false === self::keeplogs_status() ) {
			return;
		}

		self::protect_log_dir( $log_dir_name );

		// /home/site.ru/public_html/wp-content/uploads/envelope-go/envelope-go-[SUFIX].log
		$log_file_path = trailingslashit( $log_dir_name ) . self::get_log_file_name();

		if ( is_array( $text_to_log ) || is_object( $text_to_log ) ) {
			$r = self::get_array_as_string( $text_to_log );
			$text_to_log_str = $r;
		} else if ( true === $text_to_log ) {
			$text_to_log_str = '(boolean)true';
		} else if ( false === $text_to_log ) {
			$text_to_log_str = '(boolean)false';
		} else if ( null === $text_to_log ) {
			$text_to_log_str = '(null)';
		} else {
			$text_to_log_str = $text_to_log;
		}
		unset( $text_to_log );

		// Проверяем и устанавливаем кодировку
		if ( 'UTF-8' !== mb_detect_encoding( $text_to_log_str, [ 'UTF-8' ], true ) ) {
			$text_to_log_str = mb_convert_encoding( $text_to_log_str, 'UTF-8', 'auto' );
		}

		// Готовим полную строку для записи
		$full_text = '[' . gmdate( 'Y-m-d H:i:s' ) . '] ' . $text_to_log_str . PHP_EOL;

		// Записываем данные с эксклюзивной блокировкой
		$result = file_put_contents(
			$log_file_path,
			$full_text,
			FILE_APPEND | LOCK_EX
		);
		if ( false === $result ) {
			error_log( "ENGO: ENGO_Error_Log: Failed to write to log file: $log_file_path" );
		}

	}

	/**
	 * Checks whether logging is enabled.
	 *
	 * Uses caching to avoid repeated database queries or option lookups.
	 * On multisite, uses blog-specific option; on single site, uses global option.
	 * 
	 * @return bool `true` - if logging is enabled (`enabled`), `false` - otherwise.
	 */
	protected static function keeplogs_status() {

		// Return cached result if already determined
		if ( self::$logs_enabled !== null ) {
			return self::$logs_enabled;
		}

		// Get the option value depending on network mode
		if ( is_multisite() ) {
			$v = get_blog_option( get_current_blog_id(), 'engo_keeplogs', 'disabled' );
		} else {
			$v = get_option( 'engo_keeplogs', 'disabled' );
		}

		// Cache the boolean result
		self::$logs_enabled = ( 'enabled' === $v );

		return self::$logs_enabled;

	}

	/**
	 * Converts data to a string.
	 * 
	 * @param mixed $text
	 * @param string $new_line
	 * @param int $i
	 * @param string $res
	 * 
	 * @return string
	 */
	protected static function get_array_as_string( $text, $new_line = PHP_EOL, $i = 0, $res = '' ) {

		$tab = str_repeat( '---', $i );
		if ( is_object( $text ) ) {
			$text = (array) $text;
		}
		if ( is_array( $text ) ) {
			$i++;
			foreach ( $text as $key => $value ) {
				if ( is_array( $value ) ) { // массив
					$res .= $new_line . $tab . "[$key] => (" . gettype( $value ) . ")";
					$res .= $tab . self::get_array_as_string( $value, $new_line, $i );
				} else if ( is_object( $value ) ) { // объект
					$res .= $new_line . $tab . "[$key] => (" . gettype( $value ) . ")";
					$value = (array) $value;
					$res .= $tab . self::get_array_as_string( $value, $new_line, $i );
				} else if ( is_bool( $value ) ) { // boolean
					if ( true === $value ) {
						$res .= $new_line . $tab . "[$key] => (boolean)true";
					} else {
						$res .= $new_line . $tab . "[$key] => (boolean)false";
					}
				} else {
					$value_str = $value;
					// защита от записи секретов в общедоступный лог (CVE-фикс)
					if ( preg_match( '/api[-_]?key|authorization|token|secret|password|bearer/i',
						(string) $key ) ) {
						$value_str = '***masked***';
					}
					$res .= $new_line . $tab . "[$key] => (" . gettype( $value ) . ")" . $value_str;
				}
			}
		} else {
			$res .= $new_line . $tab . $text;
		}
		return $res;

	}

	/**
	 * Reads the last portion of the log file.
	 *
	 * WP_Filesystem API does not support partial reads (seek), so direct
	 * file functions are used. The file lives in the uploads directory,
	 * which is writable by the web server by design.
	 *
	 * @version 0.8.0
	 * @param string $log_file_path Full path to the log file.
	 * @param int    $tail_size     How many bytes to read from the end.
	 * @return string|false File tail, empty string if the file is empty, false on failure.
	 */
	public static function read_tail( $log_file_path, $tail_size = 102400 ) {

		$file_size = (int) filesize( $log_file_path );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- WP_Filesystem does not support partial reads (SEEK_END); the file is in the writable uploads directory
		$fh = fopen( $log_file_path, 'rb' );
		if ( false === $fh ) {
			return false;
		}

		if ( $file_size > $tail_size ) {
			fseek( $fh, -$tail_size, SEEK_END );
		}
		$content = stream_get_contents( $fh );
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- see fopen note above

		if ( false === $content || '' === $content ) {
			return '';
		}

		if ( $file_size > $tail_size ) {
			$first_eol = strpos( $content, "\n" );
			if ( false !== $first_eol ) {
				$content = substr( $content, $first_eol + 1 );
			}
		}

		return $content;

	}

	/**
	 * Get the text to write to the log file.
	 * 
	 * @return mixed
	 */
	protected function get_text_to_log() {
		return $this->text_to_log;
	}

}
