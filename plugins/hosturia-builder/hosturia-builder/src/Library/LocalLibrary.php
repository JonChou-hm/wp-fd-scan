<?php
/**
 * The built-in design library.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Library;

defined( 'ABSPATH' ) || exit;

/**
 * Sections and full pages shipped inside the plugin (library/ folder):
 * catalog.php lists them, designs/<id>.json holds each design (with its
 * Arabic text), images/ the pictures the designs use and thumbs/ the card
 * pictures. Nothing is loaded from another site.
 *
 * A design marks its pictures as "{{hb-library}}/images/<file>"; that
 * becomes the plugin's own URL here, and the importer copies the file into
 * the media library when the design is inserted.
 */
final class LocalLibrary {

	public const DIR = 'library';

	private const TOKEN = '{{hb-library}}/';

	/**
	 * Catalog cache for this request.
	 *
	 * @var array<int, array<string, mixed>>|null
	 */
	private ?array $catalog = null;

	/**
	 * Catalog items, titles in the user's language, with card pictures.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function manifest(): array {
		return array_map( array( $this, 'summary' ), $this->catalog() );
	}

	/**
	 * One design: its catalog fields, its document (picture addresses on
	 * this site) and the local files of its pictures, or null.
	 *
	 * @param string $id Design id.
	 * @return array{id: string, title: string, kind: string, document: array<string, mixed>, files: array<string, string>}|null
	 */
	public function item( string $id ): ?array {
		$entry = $this->find( $id );
		if ( null === $entry ) {
			return null;
		}

		$json     = file_get_contents( $this->path( 'designs/' . $entry['id'] . '.json' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file shipped with the plugin.
		$document = json_decode( (string) $json, true );
		if ( ! is_array( $document ) || ! is_array( $document['nodes'] ?? null ) ) {
			return null;
		}

		$files = array();

		return array(
			'id'       => (string) $entry['id'],
			'title'    => (string) $this->summary( $entry )['title'],
			'kind'     => (string) $entry['kind'],
			'document' => $this->resolve( $document, $files ),
			'files'    => $files,
		);
	}

	/**
	 * The catalog shipped with the plugin.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function catalog(): array {
		if ( null === $this->catalog ) {
			$file          = $this->path( 'catalog.php' );
			$list          = is_readable( $file ) ? require $file : array();
			$this->catalog = is_array( $list ) ? array_values( array_filter( $list, 'is_array' ) ) : array();
		}

		return $this->catalog;
	}

	/**
	 * A catalog entry by id (ids are checked against the catalog, so a
	 * request can never name another file).
	 *
	 * @param string $id Design id.
	 * @return array<string, mixed>|null
	 */
	private function find( string $id ): ?array {
		foreach ( $this->catalog() as $entry ) {
			if ( ( $entry['id'] ?? '' ) === $id && 1 === preg_match( '/^[a-z0-9-]{1,80}$/', $id ) ) {
				return $entry;
			}
		}

		return null;
	}

	/**
	 * Catalog fields for the editor.
	 *
	 * @param array<string, mixed> $entry Catalog entry.
	 * @return array<string, mixed>
	 */
	private function summary( array $entry ): array {
		$titles = (array) ( $entry['titles'] ?? array() );
		$locale = get_user_locale();
		$thumb  = 'thumbs/' . $entry['id'] . '.webp';
		$size   = is_readable( $this->path( $thumb ) ) ? wp_getimagesize( $this->path( $thumb ) ) : false;

		return array(
			'id'        => (string) $entry['id'],
			'title'     => (string) ( $titles[ $locale ] ?? $titles[ substr( $locale, 0, 2 ) ] ?? $entry['title'] ?? '' ),
			'kind'      => 'template' === ( $entry['kind'] ?? '' ) ? 'template' : 'block',
			'category'  => sanitize_key( (string) ( $entry['category'] ?? '' ) ),
			'tags'      => array_values( array_map( 'strval', (array) ( $entry['tags'] ?? array() ) ) ),
			'thumbnail' => false === $size ? null : array(
				'url'    => $this->url( $thumb ),
				'width'  => (int) $size[0],
				'height' => (int) $size[1],
			),
		);
	}

	/**
	 * Replace the picture token with this site's URL, collecting the local
	 * file of every picture used.
	 *
	 * @param mixed                 $value Document part.
	 * @param array<string, string> $files URL => local file (by reference).
	 * @return mixed
	 */
	private function resolve( mixed $value, array &$files ): mixed {
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $child ) {
				$value[ $key ] = $this->resolve( $child, $files );
			}
			return $value;
		}
		if ( ! is_string( $value ) || ! str_contains( $value, self::TOKEN ) ) {
			return $value;
		}

		return (string) preg_replace_callback(
			'#' . preg_quote( self::TOKEN, '#' ) . '(images/[A-Za-z0-9._-]+)#',
			function ( array $m ) use ( &$files ): string {
				$url = $this->url( $m[1] );
				if ( is_readable( $this->path( $m[1] ) ) ) {
					$files[ $url ] = $this->path( $m[1] );
				}
				return $url;
			},
			$value
		);
	}

	/**
	 * Absolute path of a library file.
	 *
	 * @param string $relative Path inside the library folder.
	 */
	private function path( string $relative ): string {
		return HOSTURIA_BUILDER_PATH . self::DIR . '/' . $relative;
	}

	/**
	 * Public URL of a library file.
	 *
	 * @param string $relative Path inside the library folder.
	 */
	private function url( string $relative ): string {
		return HOSTURIA_BUILDER_URL . self::DIR . '/' . $relative;
	}
}
