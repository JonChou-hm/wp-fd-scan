<?php
namespace Xtra\Addons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads and registers enabled Elementor widgets.
 */
final class Loader {

	private static ?Loader $instance = null;

	public static function instance(): self {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {}

	/**
	 * Returns the full map of available widgets, discovered from the folders in widgets/.
	 *
	 * Convention: widgets/Foo_Bar/Foo_Bar.php  =>  slug `xtra-foo-bar`, class Xtra\Addons\Widgets\Foo_Bar.
	 * Adding a widget therefore never requires editing a central list.
	 *
	 * @return array<string, string> slug => absolute path to the widget PHP file.
	 */
	public function get_widget_map(): array {
		static $map = null;

		if ( null !== $map ) {
			return $map;
		}

		$map  = array();
		$dirs = glob( XTRA_WIDGETS . '*', GLOB_ONLYDIR );

		foreach ( is_array( $dirs ) ? $dirs : array() as $dir ) {
			$name = basename( $dir );
			if ( ! file_exists( $dir . '/' . $name . '.php' ) ) {
				continue;
			}
			$map[ 'xtra-' . strtolower( str_replace( '_', '-', $name ) ) ] = $dir . '/' . $name . '.php';
		}

		ksort( $map );

		return $map;
	}

	/**
	 * Human-readable widget title derived from the slug (used where the class is not loaded).
	 */
	public function get_widget_title( string $slug ): string {
		return ucwords( str_replace( '-', ' ', preg_replace( '/^xtra-/', '', $slug ) ) );
	}

	/**
	 * Returns the list of enabled widget slugs based on saved settings.
	 * Falls back to all slugs when no settings are saved yet.
	 *
	 * @return string[]
	 */
	public function get_enabled_slugs(): array {
		$settings = get_option( 'xtra_settings', array() );
		$all      = array_keys( $this->get_widget_map() );

		// Never saved → everything is on. A saved (even empty) list is respected, so "Disable All" really disables all.
		if ( ! isset( $settings['enabled_widgets'] ) || ! is_array( $settings['enabled_widgets'] ) ) {
			return $all;
		}

		// A widget added by a later release is absent from an older saved list. Only widgets that were
		// already known when the list was saved and are missing from it count as switched off.
		$known = isset( $settings['known_widgets'] ) && is_array( $settings['known_widgets'] ) ? $settings['known_widgets'] : $all;

		return array_values( array_unique( array_merge( $settings['enabled_widgets'], array_diff( $all, $known ) ) ) );
	}

	/**
	 * Require and register all enabled widgets with Elementor.
	 *
	 * @param \Elementor\Widgets_Manager $widgets_manager Elementor widgets manager.
	 */
	public function register( \Elementor\Widgets_Manager $widgets_manager ): void {
		$widget_map    = $this->get_widget_map();
		$enabled_slugs = $this->get_enabled_slugs();

		// Register free widgets.
		foreach ( $widget_map as $slug => $file ) {
			if ( ! in_array( $slug, $enabled_slugs, true ) ) {
				continue;
			}

			if ( ! file_exists( $file ) ) {
				continue;
			}

			require_once $file;

			$class_name = $this->slug_to_class( $slug );

			if ( class_exists( $class_name ) ) {
				$widgets_manager->register( new $class_name() );
			}
		}
	}

	/**
	 * Converts a widget slug to its fully-qualified class name.
	 * Example: 'xtra-multi-heading' → 'Xtra\Addons\Widgets\Multi_Heading'
	 *
	 * @param string $slug Widget slug (e.g. 'xtra-multi-heading').
	 * @return string Fully-qualified class name.
	 */
	private function slug_to_class( string $slug ): string {
		// Remove the 'xtra-' prefix.
		$without_prefix = str_replace( 'xtra-', '', $slug );

		// Convert 'multi-heading' → 'Multi_Heading'.
		$parts      = explode( '-', $without_prefix );
		$class_name = implode( '_', array_map( 'ucfirst', $parts ) );

		return 'Xtra\\Addons\\Widgets\\' . $class_name;
	}
}
