<?php
namespace ChatmanDesign\JustAskWP;

/**
 * Class TemplateQueue
 *
 * @package ChatmanDesign\JustAskWP
 * @since 0.4.0
 */
class TemplateQueue {
	private static $queue = [];

	public static function init(): void {
		add_action( 'wp_footer', [ __CLASS__, 'render' ] );
	}

	public static function add( string $name ): void {
		if ( ! in_array( $name, self::$queue, true ) ) {
			self::$queue[] = $name;
		}
	}

	public static function remove( string $name ): void {
		self::$queue = array_filter(
			self::$queue,
			function ( $item ) use ( $name ) {
				return $item !== $name;
			}
		);
	}

	public static function render(): void {
		foreach ( self::$queue as $name ) {
			Core::include_template( $name );
		}
	}
}
