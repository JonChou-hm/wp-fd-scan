<?php
/**
 * Script/style registration with cache-busting.
 *
 * Supports both plain files in assets/ and @wordpress/scripts builds in build/
 * (reads the generated {name}.asset.php for dependencies and version).
 *
 * @package Flowvia\AutoPrintPackingSlips
 */

namespace Flowvia\AutoPrintPackingSlips\Framework;

defined( 'ABSPATH' ) || exit;

final class Assets {

	public function __construct(
		private string $plugin_file,
		private string $handle_prefix,
		private string $version
	) {}

	public function handle( string $name ): string {
		return $this->handle_prefix . '-' . $name;
	}

	public function url( string $relative ): string {
		return plugins_url( ltrim( $relative, '/' ), $this->plugin_file );
	}

	public function path( string $relative ): string {
		return plugin_dir_path( $this->plugin_file ) . ltrim( $relative, '/' );
	}

	/**
	 * Enqueue a script.
	 *
	 * @param string               $name        Handle suffix, e.g. "admin".
	 * @param string               $relative    Path relative to plugin root, e.g. "assets/js/admin.js" or "build/index.js".
	 * @param string[]             $deps        Extra dependencies.
	 * @param array<string, mixed> $data        Data exposed as window[$object_name].
	 * @param string|null          $object_name Defaults to camelCase of the handle.
	 */
	public function script( string $name, string $relative, array $deps = array(), array $data = array(), ?string $object_name = null ): string {
		$handle = $this->handle( $name );
		$asset  = $this->asset_file( $relative );

		wp_enqueue_script(
			$handle,
			$this->url( $relative ),
			array_unique( array_merge( $asset['dependencies'], $deps ) ),
			$asset['version'],
			array( 'in_footer' => true )
		);

		if ( $data ) {
			$object_name ??= lcfirst( str_replace( ' ', '', ucwords( str_replace( array( '-', '_' ), ' ', $handle ) ) ) );
			wp_add_inline_script( $handle, 'window.' . $object_name . ' = ' . wp_json_encode( $data ) . ';', 'before' );
		}

		if ( in_array( 'wp-i18n', $asset['dependencies'], true ) ) {
			wp_set_script_translations( $handle, $this->handle_prefix );
		}

		return $handle;
	}

	/** @param string[] $deps */
	public function style( string $name, string $relative, array $deps = array() ): string {
		$handle = $this->handle( $name );
		wp_enqueue_style( $handle, $this->url( $relative ), $deps, $this->file_version( $relative ) );
		return $handle;
	}

	/** @return array{dependencies: string[], version: string} */
	private function asset_file( string $relative ): array {
		$asset_php = $this->path( preg_replace( '/\.js$/', '.asset.php', $relative ) );
		if ( is_readable( $asset_php ) ) {
			$asset = require $asset_php;
			return array(
				'dependencies' => $asset['dependencies'] ?? array(),
				'version'      => $asset['version'] ?? $this->version,
			);
		}
		return array(
			'dependencies' => array(),
			'version'      => $this->file_version( $relative ),
		);
	}

	private function file_version( string $relative ): string {
		$file = $this->path( $relative );
		if ( 'production' !== wp_get_environment_type() && is_readable( $file ) ) {
			return $this->version . '.' . filemtime( $file );
		}
		return $this->version;
	}
}
