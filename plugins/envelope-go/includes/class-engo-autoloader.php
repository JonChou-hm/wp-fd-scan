<?php defined( 'WPINC' ) || exit;

/**
 * Autoloader classes for WordPress.
 *
 * @link       https://icopydoc.ru
 * @since      0.1.0
 * @version    0.1.0 (10-04-2026)
 *
 * @package    ENGO
 * @subpackage ENGO/includes
 */

/**
 * Autoloader classes for WordPress.
 *
 * This class is a `autoload mu-plugin` that downloads all the php files I need by itself. 
 * Without using composer. It is assumed that the file names are constructed as follows:
 * 
 * - `class-[PREFIX]-[CLASS-NAME].php` - code in the file: `class ENGO_My_Name {...}`;
 * - `trait-[PLUGIN_PREFIX]-t-[TRAIT-NAME].php` - code in the file: `trait ENGO_T_My_Name {...}`;
 * - `interface-[PLUGIN_PREFIX]-i-[INTERFACE-NAME].php` - code in the file: `interface ENGO_I_My_Name`.
 * 
 * Usage example: `new ENGO_Autoload( ENGO_PLUGIN_DIR_PATH, 'ENGO' )`;
 *
 * @since      0.1.0
 * @package    ENGO
 * @subpackage ENGO/includes
 * @author     Maxim Glazunov <icopydoc@gmail.com>
 * @see        https://www.kobzarev.com/programming/autoload/
 */
class ENGO_Autoloader {

	/**
	 * Classmap.
	 * 
	 * @var array
	 */
	private $map;

	/**
	 * The plugin dir path.
	 * 
	 * Example: `/home/p135/www/site.ru/wp-content/plugins/envelope-go/`.
	 * 
	 * @var string
	 */
	private $plugin_dir_path = ENGO_PLUGIN_DIR_PATH;

	/**
	 * The plugin prefix. 
	 * 
	 * Example: `ENGO`.
	 * 
	 * @var string
	 */
	private $prefix = 'ENGO';

	/**
	 * Whether the class map has been updated since the last time the page was loaded.
	 * 
	 * @var bool 
	 */
	private $has_been_update = false;

	/**
	 * Option name for storing classmap in database
	 * 
	 * @var string
	 */
	const OPTION_NAME = 'engo_autoloader_classmap'; // ← Новое: имя опции в БД

	/**
	 * Constructor.
	 * 
	 * @param string $plugin_dir_path
	 * @param string $prefix
	 */
	public function __construct( $plugin_dir_path = '', $prefix = '' ) {

		if ( ! empty( $plugin_dir_path ) ) {
			$this->plugin_dir_path = $plugin_dir_path;
		}
		if ( ! empty( $prefix ) ) {
			$this->prefix = $prefix;
		}

		$this->map = get_option( self::OPTION_NAME, [] );
		$this->map = is_array( $this->map ) ? $this->map : [];

		spl_autoload_register( [ $this, 'autoload' ] );
		add_action( 'shutdown', [ $this, 'update_cache' ] );

	}

	/**
	 * Создаёт/обновляет запись в БД `engo_autoloader_classmap`, если он был изменен с последней загрузки.
	 *                                                        
	 * @return void
	 */
	public function update_cache(): void {

		if ( ! $this->has_been_update ) {
			return;
		}

		// Перед сохранением удаляем записи с несуществующими файлами
		$clean_map = [];
		foreach ( $this->map as $class => $path ) {
			if ( file_exists( $path ) ) {
				$clean_map[ $class ] = $path;
			}
		}

		// Очищаем только ключи (имена классов), а пути проверяем на валидность
		$sanitized_map = [];
		foreach ( $clean_map as $class => $path ) {
			// Проверяем, что имя класса содержит только разрешённые символы
			if ( preg_match( '/^[A-Za-z0-9_\\\\]+$/', $class ) ) {
				// Убеждаемся, что путь существует и находится внутри папки плагина
				if ( file_exists( $path ) && strpos( $path, $this->plugin_dir_path ) === 0 ) {
					// Формально очищаем путь как "путь к файлу" — через realpath()
					$real_path = realpath( $path );
					if ( $real_path ) {
						$sanitized_map[ $class ] = $real_path;
					}
				}
			}
		}
		// Используем update_option с явной сериализацией (она и так есть) + без autoload
		update_option( self::OPTION_NAME, $sanitized_map, false );

	}

	/**
	 * Пытается найти класс или трейт и загрузить его через `require_once`.
	 * 
	 * @param string $class
	 *                                                        
	 * @return void
	 */
	private function autoload( string $class ): void {

		if ( 0 === strpos( $class, $this->get_prefix() ) ) {
			if ( isset( $this->map[ $class ] ) && file_exists( $this->map[ $class ] ) ) {
				// Подключаем файл, который мы нашли в classmap. 
				// Проверка file_exists нужна на случай, если мы захотим удалить, переместить или переименовать файл.
				require_once $this->map[ $class ];
			} else {
				$this->has_been_update = true; // classmap нужно обновить
				$plugin_parts = explode( '\\', $class );
				$name = array_pop( $plugin_parts );
				if ( 1 === preg_match( '/_T_/', $name ) ) {
					$file_name = 'trait-' . $name . '.php';
				} else if ( 1 === preg_match( '/_I_/', $name ) ) {
					$file_name = 'interface-' . $name . '.php';
				} else {
					$file_name = 'class-' . $name . '.php';
				}
				$file_name = strtolower( str_replace( [ '\\', '_' ], [ '/', '-' ], $file_name ) );
				$found_flag = false;
				$all_php_files_arr = $this->get_dir_files( $this->get_plugin_dir_path() );
				for ( $i = 0; $i < count( $all_php_files_arr ); $i++ ) {
					if ( strpos( $all_php_files_arr[ $i ], $file_name ) !== false ) {
						$path = $all_php_files_arr[ $i ];
						$found_flag = true;
						break;
					}
				}
				if ( true === $found_flag ) {
					$this->map[ $class ] = $path; // Обновляем classmap
					require_once $path;
				}
			}
		}

	}

	/**
	 * Получает пути всех файлов и папок в указанной папке.
	 *
	 * @param string $dir                Путь до папки (на конце со слэшем или без).
	 * @param bool   $recursive          Включить вложенные папки или нет?
	 * @param bool   $include_folders    Включить ли в список пути на папки?
	 * 
	 * @return array Вернет массив путей до файлов/папок.
	 */
	private function get_dir_files( $dir, $recursive = true, $include_folders = false ): array {

		if ( ! is_dir( $dir ) ) {
			return [];
		}
		$files_arr = [];
		$dir = rtrim( $dir, '/\\' ); // удалим слэш на конце

		// Проверка наличия константы
		if ( defined( 'GLOB_BRACE' ) ) {
			$pattern = "$dir/{,.}[!.,!..]*";
			$flags = GLOB_BRACE;
		} else {
			$pattern = "$dir/*";
			$flags = 0;
		}

		foreach ( glob( $pattern, $flags ) as $file ) {
			if ( is_dir( $file ) ) {
				if ( $include_folders ) {
					$files_arr[] = $file;
				}
				if ( $recursive ) {
					$files_arr = array_merge(
						$files_arr,
						$this->get_dir_files( $file, $recursive, $include_folders )
					);
				}
			} else {
				$ext = pathinfo( $file, PATHINFO_EXTENSION );
				if ( 'php' === $ext ) {
					// если это php файл, то вносим в список
					$files_arr[] = $file;
				}
			}
		}
		return $files_arr;

	}

	/**
	 * Get the plugin dir path.
	 * 
	 * @return string Example: `/home/p135/www/site.ru/wp-content/plugins/envelope-go/`.
	 */
	private function get_plugin_dir_path() {
		return $this->plugin_dir_path;
	}

	/**
	 * Get the plugin prefix.
	 * 
	 * @return string Example: `ENGO`.
	 */
	private function get_prefix() {
		return $this->prefix;
	}

}