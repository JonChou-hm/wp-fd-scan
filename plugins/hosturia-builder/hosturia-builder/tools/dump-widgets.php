<?php
/**
 * Build tool: prints the JSON saved as tools/widget-classes.json, the input
 * of tools/build-utility-index.mjs. For every built-in widget it lists the
 * source files whose class names it can print and the style controls that
 * turn settings into classes; plus the design scales (spacing, colors,
 * breakpoints). Run it after changing widgets (it writes nothing itself):
 *   wp eval-file tools/dump-widgets.php > tools/widget-classes.json   (from the plugin folder)
 *
 * @package Hosturia\Builder
 */

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Build tool, run from WP-CLI only; prints JSON.

use Hosturia\Builder\Components\ComponentRegistry;
use Hosturia\Builder\Core\Config;
use Hosturia\Builder\Core\Plugin;
use Hosturia\Builder\Styling\StyleTokens;

defined( 'ABSPATH' ) || exit;
defined( 'WP_CLI' ) || exit;

// Everything runs inside one function, so the tool adds no global names.
( static function (): void {
	$container = Plugin::container();
	if ( null === $container ) {
		WP_CLI::error( 'Hosturia Builder is not active.' );
	}
	$root     = HOSTURIA_BUILDER_PATH;
	$registry = $container->get( ComponentRegistry::class );

	/**
	 * Plugin source files a class file uses (its own "use" statements of the
	 * plugin namespace), so classes printed by shared helpers count too.
	 *
	 * @param string $file Absolute path of a PHP class file.
	 * @param string $root Plugin folder.
	 * @return string[] Relative paths, the file itself first.
	 */
	$files_of = static function ( string $file, string $root ): array {
		$files = array( substr( $file, strlen( $root ) ) );
		preg_match_all( '/^use Hosturia\\\\Builder\\\\([A-Za-z\\\\]+);/m', (string) file_get_contents( $file ), $uses ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local plugin source file.
		foreach ( $uses[1] as $class ) {
			$path = $root . 'src/' . str_replace( '\\', '/', $class ) . '.php';
			if ( is_readable( $path ) ) {
				$files[] = substr( $path, strlen( $root ) );
			}
		}
		return array_values( array_unique( $files ) );
	};

	$widgets = array();
	foreach ( $registry->all() as $name => $widget ) {
		$file = ( new ReflectionClass( $widget ) )->getFileName();
		// Built-in widgets only: add-ons and widget.json folders bring their own CSS.
		if ( ! is_string( $file ) || ! str_starts_with( $file, $root . 'src/' ) || str_ends_with( $file, 'DefinitionWidget.php' ) ) {
			continue;
		}
		$definition = $widget->to_array();
		$controls   = array();
		foreach ( (array) $definition['controls'] as $control ) {
			$keep = array_intersect_key( $control, array_flip( array( 'id', 'type', 'classes', 'class_map', 'css_var', 'css_unit', 'responsive', 'state', 'property', 'prefix' ) ) );
			if ( isset( $control['options'] ) && is_array( $control['options'] ) ) {
				$keep['options'] = array_map( 'strval', array_keys( $control['options'] ) );
			}
			$controls[] = $keep;
		}
		$widgets[] = array(
			'name'        => $name,
			'files'       => $files_of( $file, $root ),
			'baseClasses' => array_values( (array) $definition['baseClasses'] ),
			'controls'    => $controls,
		);
	}//end foreach

	$out = array(
		'prefix'      => (string) Config::get( 'tailwind.prefix', 'tw' ),
		'spacing'     => array_values( array_map( 'strval', (array) Config::get( 'spacing', array() ) ) ),
		'colors'      => StyleTokens::COLOR_TOKENS,
		'breakpoints' => array_values( array_filter( array_map( static fn( $b ): string => (string) ( $b['variant'] ?? '' ), (array) Config::get( 'breakpoints' ) ) ) ),
		'widgets'     => $widgets,
	);

	echo wp_json_encode( $out, JSON_UNESCAPED_SLASHES ) . "\n";
} )();
