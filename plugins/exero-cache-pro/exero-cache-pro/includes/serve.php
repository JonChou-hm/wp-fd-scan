<?php
/**
 * Entrega una página desde la caché, antes de que cargue WordPress.
 *
 * Se llama desde wp-content/advanced-cache.php (modo rápido) o, si ese
 * archivo no se pudo instalar, desde el propio plugin (modo compatible).
 *
 * @package ExeroCache
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/cache-key.php';

if ( ! function_exists( 'exero_cache_serve' ) ) {
	/**
	 * Si existe una copia válida de la página, la envía y termina.
	 */
	function exero_cache_serve() {
		if ( defined( 'EXERO_CACHE_SERVE_TRIED' ) ) {
			return;
		}
		define( 'EXERO_CACHE_SERVE_TRIED', true );

		$config = exero_cache_read_config();
		if ( empty( $config['page_cache'] ) || ! exero_cache_request_allowed() ) {
			return;
		}

		$file = exero_cache_file_for_request( $config );
		if ( ! $file || ! is_file( $file ) ) {
			return;
		}

		$lifetime = max( 1, isset( $config['lifetime'] ) ? (int) $config['lifetime'] : 10 ) * 3600;
		$mtime    = filemtime( $file );
		if ( ! $mtime || ( time() - $mtime ) > $lifetime ) {
			return;
		}

		if ( headers_sent() ) {
			return;
		}

		$charset = ! empty( $config['charset'] ) ? preg_replace( '/[^A-Za-z0-9\-_]/', '', (string) $config['charset'] ) : 'UTF-8';
		header( 'Content-Type: text/html; charset=' . $charset );
		header( 'X-Exero-Cache: HIT' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Runs before WordPress loads: WP_Filesystem does not exist yet.
		readfile( $file );
		exit;
	}
}
