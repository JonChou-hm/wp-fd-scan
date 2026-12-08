<?php
namespace Xtra\Addons\Extensions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Base class for extensions (features that add controls/behaviour to every widget or container).
 *
 * Convention: includes/Extensions/Foo_Bar.php => class Xtra\Addons\Extensions\Foo_Bar, id `foo-bar`,
 * assets in assets/src/extensions/foo-bar/ (index.js + index.scss, built to extensions/xtra-foo-bar.min.*,
 * handle `xtra-foo-bar`). Extensions are discovered automatically — no central list to edit.
 */
abstract class Extension_Base {

	/** @var array<string, static> */
	private static array $instances = array();

	/**
	 * @return array{label:string,description:string}
	 */
	abstract public static function get_info(): array;

	/** Register hooks. Only called when the extension is enabled. */
	abstract public function init(): void;

	public static function instance(): self {
		$class = static::class;
		if ( ! isset( self::$instances[ $class ] ) ) {
			self::$instances[ $class ] = new $class();
		}
		return self::$instances[ $class ];
	}

	/** Extension id from its class name: Foo_Bar => foo-bar. */
	public static function get_id(): string {
		$parts = explode( '\\', static::class );
		return strtolower( str_replace( '_', '-', end( $parts ) ) );
	}

	/** Script/style handle for this extension's assets. */
	public static function get_handle(): string {
		return 'xtra-' . static::get_id();
	}

	/** On by default; switched off per extension in Xtra Addons → Settings. */
	public static function is_enabled(): bool {
		$settings = get_option( 'xtra_settings', array() );
		$id       = static::get_id();
		return ! isset( $settings['extensions'][ $id ] ) || 'yes' === $settings['extensions'][ $id ];
	}

	/**
	 * All extension classes found in includes/Extensions/.
	 *
	 * @return array<string, class-string<Extension_Base>> id => class name.
	 */
	public static function discover(): array {
		static $found = null;
		if ( null !== $found ) {
			return $found;
		}
		$found = array();
		foreach ( (array) glob( XTRA_INC . 'Extensions/*.php' ) as $file ) {
			$name = basename( $file, '.php' );
			if ( 'Extension_Base' === $name ) {
				continue;
			}
			require_once $file;
			$class = __NAMESPACE__ . '\\' . $name;
			if ( class_exists( $class ) && is_subclass_of( $class, self::class ) ) {
				$found[ $class::get_id() ] = $class;
			}
		}
		ksort( $found );
		return $found;
	}
}
