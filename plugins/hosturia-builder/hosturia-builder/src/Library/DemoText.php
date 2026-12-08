<?php
/**
 * Demo text of library items in the site's language.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Library;

defined( 'ABSPATH' ) || exit;

/**
 * Library items are written in English and carry their demo text in other
 * languages as { language: { node id: { setting path: text } } }. On an
 * Arabic site, an inserted block starts with Arabic text.
 *
 * Only existing text settings are replaced (never new keys), and the
 * result goes through the document validator like any import.
 */
final class DemoText {

	/**
	 * The nodes with the texts of a language, when the item has them.
	 *
	 * @param array<int, array<string, mixed>> $nodes        Nodes.
	 * @param mixed                            $translations Item translations.
	 * @param string                           $locale       Site locale (ar, ar_EG, en_US, ...).
	 * @return array<int, array<string, mixed>>
	 */
	public static function apply( array $nodes, mixed $translations, string $locale ): array {
		if ( ! is_array( $translations ) ) {
			return $nodes;
		}

		$texts = $translations[ $locale ] ?? $translations[ substr( $locale, 0, 2 ) ] ?? null;

		return is_array( $texts ) && array() !== $texts ? self::walk( $nodes, $texts ) : $nodes;
	}

	/**
	 * Replace texts in a node list, children included.
	 *
	 * @param array<int, array<string, mixed>>     $nodes Nodes.
	 * @param array<string, array<string, string>> $texts Node id => path => text.
	 * @return array<int, array<string, mixed>>
	 */
	private static function walk( array $nodes, array $texts ): array {
		foreach ( $nodes as $index => $node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}
			$id = (string) ( $node['id'] ?? '' );
			if ( isset( $texts[ $id ] ) && is_array( $texts[ $id ] ) && is_array( $node['settings'] ?? null ) ) {
				foreach ( $texts[ $id ] as $path => $text ) {
					if ( is_string( $text ) ) {
						$node['settings'] = self::set( $node['settings'], explode( '.', (string) $path ), $text );
					}
				}
			}
			if ( is_array( $node['children'] ?? null ) ) {
				$node['children'] = self::walk( $node['children'], $texts );
			}
			$nodes[ $index ] = $node;
		}

		return $nodes;
	}

	/**
	 * Set a text at a path (items.0.title) when a text is already there.
	 *
	 * @param array<string|int, mixed> $settings Settings (or a part of them).
	 * @param array<int, string>       $path     Path parts.
	 * @param string                   $text     New text.
	 * @return array<string|int, mixed>
	 */
	private static function set( array $settings, array $path, string $text ): array {
		$key = array_shift( $path );
		$key = 1 === preg_match( '/^\d+$/', (string) $key ) ? (int) $key : (string) $key;

		if ( ! array_key_exists( $key, $settings ) ) {
			return $settings;
		}
		if ( array() === $path ) {
			if ( is_string( $settings[ $key ] ) ) {
				$settings[ $key ] = $text;
			}
		} elseif ( is_array( $settings[ $key ] ) ) {
			$settings[ $key ] = self::set( $settings[ $key ], $path, $text );
		}

		return $settings;
	}
}
