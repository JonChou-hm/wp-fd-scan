<?php
/**
 * Structured data (JSON-LD) of the widgets on the page.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Seo;

defined( 'ABSPATH' ) || exit;

/**
 * Widgets add schema.org data while they render (for example the
 * Accordion's FAQ); it is printed once at the end of the page with
 * WordPress's own wp_print_inline_script_tag().
 */
final class StructuredData {

	/**
	 * Collected entries.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private static array $entries = array();

	/**
	 * Hook the output.
	 */
	public static function register(): void {
		add_action( 'wp_footer', array( self::class, 'print' ), 20 );
	}

	/**
	 * Add one schema.org object (with its @context and @type).
	 *
	 * @param array<string, mixed> $entry Data.
	 */
	public static function add( array $entry ): void {
		self::$entries[] = $entry;
	}

	/**
	 * Print each collected object as an application/ld+json script.
	 */
	public static function print(): void {
		foreach ( self::$entries as $entry ) {
			$json = wp_json_encode( $entry, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			if ( is_string( $json ) ) {
				wp_print_inline_script_tag( $json, array( 'type' => 'application/ld+json' ) );
			}
		}
		self::$entries = array();
	}
}
