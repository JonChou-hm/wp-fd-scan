<?php

namespace SEO_OCD\common;

defined( 'ABSPATH' ) || exit;

class Enqueue {

	protected static array $scripts = array();
	protected static array $styles  = array();

	/**
	 * Register a script. The handle is inferred from the filename (without .js).
	 */
	public static function register_script( string $filename, array $deps = array(), bool $module = false ): void {
		$handle = 'seo-ocd-' . basename( $filename, '.js' );
		self::$scripts[] = compact( 'handle', 'filename', 'deps', 'module' );
	}

	/**
	 * Register a style. The handle is inferred from the filename (without .css).
	 */
	public static function register_style( string $filename, array $deps = array() ): void {
		$handle = 'seo-ocd-' . basename( $filename, '.css' );
		self::$styles[] = compact( 'handle', 'filename', 'deps' );
	}

	/**
	 * Hook into WordPress enqueue system.
	 */
	public static function init(): void {
		\add_action( 'admin_enqueue_scripts', [ self::class, 'enqueue_assets' ] );
		// Fallback for older WP versions that don't honor wp_script_add_data('type','module')
		\add_filter( 'script_loader_tag', [ self::class, 'ensure_module_type_attribute' ], 10, 3 );
	}

	/**
	 * Enqueue all registered assets (only on this plugin's admin page).
	 */
	public static function enqueue_assets( string $hook ): void {
		// Only load on the plugin's admin page
		if ( 'toplevel_page_seo_ocd' !== $hook ) {
			return;
		}
		$plugin_file = defined( 'SEO_OCD_PLUGIN_FILE' ) ? SEO_OCD_PLUGIN_FILE : __DIR__ . '/../../seo-outdated-content-detector.php';
		$plugin_dir  = \plugin_dir_path( $plugin_file );

		foreach ( self::$styles as $style ) {
			$style_path = $plugin_dir . 'dist/css/' . $style['filename'];
			if ( file_exists( $style_path ) ) {
				$version = (string) filemtime( $style_path );
				\wp_enqueue_style(
					$style['handle'],
					\plugins_url( 'dist/css/' . $style['filename'], $plugin_file ),
					$style['deps'],
					$version
				);
			}
		}

		foreach ( self::$scripts as $script ) {
			$script_path = $plugin_dir . 'dist/js/' . $script['filename'];
			$version     = file_exists( $script_path ) ? (string) filemtime( $script_path ) : ( defined( 'SEO_OCD_VERSION' ) ? SEO_OCD_VERSION : null );
			\wp_enqueue_script(
				$script['handle'],
				\plugins_url( 'dist/js/' . $script['filename'], $plugin_file ),
				$script['deps'],
				$version,
				true
			);

			if ( ! empty( $script['module'] ) ) {
				\wp_script_add_data( $script['handle'], 'type', 'module' );
			}

			// Localize REST metadata on the entrypoint script only
			if ( 'seo-ocd-report-table' === $script['handle'] ) {
				\wp_localize_script(
					$script['handle'],
					'seoOcd',
					array(
						'restUrl'   => \rest_url( 'seo-ocd/v1' ),
						'restNonce' => \wp_create_nonce( 'wp_rest' ),
					)
				);
			}
		}
	}

	/**
	 * Ensure the generated script tag has type="module" for our module scripts
	 * without destroying other attributes WP adds (id, crossorigin, etc.).
	 */
	public static function ensure_module_type_attribute( string $tag, string $handle, string $src ): string {
		foreach ( self::$scripts as $script ) {
			if ( $script['handle'] === $handle && ! empty( $script['module'] ) ) {
				// If already module, leave as-is
				if ( preg_match( '/\stype=["\']module["\']/', $tag ) ) {
					return $tag;
				}
				// Replace legacy type attribute if present
				if ( preg_match( '/\stype=["\']text\/javascript["\']/', $tag ) ) {
					return (string) preg_replace( '/\stype=["\']text\/javascript["\']/', ' type="module"', $tag, 1 );
				}
				// Otherwise, inject a type attribute conservatively
				return str_replace( '<script ', '<script type="module" ', $tag );
			}
		}
		return $tag;
	}
}
