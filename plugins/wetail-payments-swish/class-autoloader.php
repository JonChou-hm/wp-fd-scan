<?php
/**
 * Autoloader
 *
 * @package Wetail\Swish
 */

namespace Wetail\Payments\Swish;

/**
 * PSR-4 compliant autoloader
 *
 * @param $path
 */

/**
 * Stim edition
 *
 * Allows to load all necessary classes in non-"namespace" dependent way
 *
 * uses args:
 *  - dir : initial directory for lookup, by default set to current
 *  - path : relative path to folder containing sub-folders with all classes to load (e.g. "includes")
 *  - prefix : class name prefix to lookup for (e.g. "class")
 *  - separator : symbol separating class prefix from class name, default "-"
 */

if ( class_exists( __NAMESPACE__ . '\Autoloader' ) ) {
	return Autoloader::init();
}

/**
 * Initialize autoloader
 *
 * @param array $args
 *
 * @return self
 */
final class Autoloader {

	/**
	 * Initialize autoloader
	 *
	 * @param array $args autoloader arguments.
	 * @return self
	 */
	public static function init( $args = array() ) {
		return new Autoloader( $args );
	}

	/**
	 * List of classes to load from
	 *
	 * @var array
	 */
	protected $list = array();

	/**
	 * Dynamically assigned args from calling side
	 *
	 * @var array
	 */
	private $args = array();

	/**
	 * Default paths and prefix
	 */
	const DEFAULTS = array(
		'prefix'    => 'class',
		'dir'       => __DIR__,
		'path'      => 'includes',
		'separator' => '-',
	);

	/**
	 * __Autoloader constructor.
	 *
	 * @param array $args autoloader arguments.
	 */
	public function __construct( $args = array() ) {

		$this->args = array_merge( self::DEFAULTS, $args );
		$mask       = rtrim( $this->args['dir'], '/' ) . '/'
				. trim( $this->args['path'], '/' ) . '/'
				. trim( $this->args['prefix'], $this->args['separator'] )
				. $this->args['separator']
				. '*.php';

		$this->list = $this->index( self::rglob( $mask ) );

		if ( ! function_exists( 'get_plugins' ) ) {
			require_once \ABSPATH . 'wp-admin/includes/plugin.php';
		}

		spl_autoload_register( array( $this, 'load' ) );
	}

	/**
	 * Recursively finds pathnames matching a specified pattern.
	 *
	 * @param string $mask The search pattern, typically including wildcards.
	 * @param int    $flags Optional flags to customize the glob() behavior.
	 *
	 * @return array An array of matching file paths.
	 */
	private static function rglob( $mask, $flags = 0 ) {
		$files = glob( $mask, $flags );
		foreach ( glob( dirname( $mask ) . '/*', \GLOB_ONLYDIR | \GLOB_NOSORT ) as $dir ) {
			$files = array_merge( $files, self::rglob( $dir . '/' . basename( $mask ), $flags ) );
		}
		return $files;
	}

	/**
	 * Indexes the provided files by extracting a specific part of each filename.
	 *
	 * @param array $files Array of files to be indexed.
	 *
	 * @return array Associative array where the keys are extracted indices and values are the file paths.
	 */
	private function index( $files ) {
		$r      = array();
		$prefix = trim( $this->args['prefix'], $this->args['separator'] ) . $this->args['separator'];
		foreach ( $files as $file ) {
			$parts       = explode( '/', $file );
			$last_part   = end( $parts );
			$index       = substr( $last_part, strpos( $last_part, $prefix ) + strlen( $prefix ) );
			$index       = substr( $index, 0, strlen( $index ) - 4 );
			$r[ $index ] = $file;
		}
		return $r;
	}

	/**
	 * Find the file path corresponding to a given class name.
	 *
	 * @param string $class_name The fully qualified name of the class to find.
	 *
	 * @return string The path to the file containing the class.
	 * @throws \Exception If the file corresponding to the class is not found.
	 */
	private function find_file( $class_name ) {

		// This will prevent looping into our files not from our namespace.
		if ( __NAMESPACE__ !== substr( $class_name, 0, strlen( __NAMESPACE__ ) ) ) {
			return '';
		}

		$parts = explode( '\\', $class_name );
		$index = strtolower( str_replace( '_', $this->args['separator'], ltrim( end( $parts ), '_' ) ) );
		if ( empty( $this->list[ $index ] ) || ! file_exists( $this->list[ $index ] ) ) {
			throw new \Exception(
				'File for class <b>"' . esc_html( $class_name )
				. '"</b> with index <i>"' . esc_html( $index )
				. '"</i> not found!',
				0
			);
		}

		return $this->list[ $index ];
	}

	/**
	 * Loads the specified class by locating and including its corresponding file.
	 *
	 * @param string $class_name The name of the class to be loaded.
	 *
	 * @return void
	 */
	public function load( $class_name ) {
		try {
			$file = $this->find_file( $class_name );
		} catch ( \Exception $e ) {
			die( esc_html( basename( __DIR__ ) ) . ' AUTOLOADER EXCEPTION <br/>' . esc_html( $e->getMessage() ) );
		} finally {
			if ( empty( $file ) ) {
				return;
			}
			require_once $file;
		}
	}
}
