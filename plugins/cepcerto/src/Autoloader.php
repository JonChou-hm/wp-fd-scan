<?php
/**
 * Lightweight PSR-4-style autoloader for the CepCerto namespace.
 *
 * @package CepCerto
 */

namespace CepCerto;

final class Autoloader {
	/** @var string */
	private $base_directory;

	/**
	 * @param string $base_directory Absolute path to the src directory.
	 */
	public function __construct( $base_directory ) {
		$this->base_directory = rtrim( (string) $base_directory, '/\\' ) . DIRECTORY_SEPARATOR;
	}

	/** Register this loader. */
	public function register() {
		spl_autoload_register( array( $this, 'load' ) );
	}

	/**
	 * @param string $class Fully qualified class name.
	 * @return void
	 */
	public function load( $class ) {
		$prefix = __NAMESPACE__ . '\\';
		if ( 0 !== strpos( $class, $prefix ) ) {
			return;
		}

		$relative = substr( $class, strlen( $prefix ) );
		$file     = $this->base_directory . str_replace( '\\', DIRECTORY_SEPARATOR, $relative ) . '.php';

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
}
