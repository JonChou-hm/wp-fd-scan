<?php
/**
 * Imports library items.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Library;

use Hosturia\Builder\Contracts\LoggerInterface;
use Hosturia\Builder\Core\Config;
use Hosturia\Builder\Document\DocumentValidator;
use Hosturia\Builder\Document\Migrator;
use Hosturia\Builder\Document\ValidationException;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Imported JSON is never trusted: it goes through the same DocumentValidator
 * (widgets, settings, classes) as a save. Images of the built-in library are
 * copied from the plugin folder. Images of an export file the user uploads
 * are downloaded only from the site that made the file (no redirects to other
 * hosts), only real images, and only up to a size limit. An image already
 * imported is reused.
 */
final class Importer {

	public const META_SOURCE = '_hosturia_builder_library_source';

	/**
	 * Images imported in this run (source URL => image value).
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $imported = array();

	/**
	 * Images processed in this run.
	 *
	 * @var int
	 */
	private int $count = 0;

	/**
	 * Extra hosts images may come from in this run (the source site of an import).
	 *
	 * @var string[]
	 */
	private array $hosts = array();

	/**
	 * Pictures of a built-in design: URL => local file.
	 *
	 * @var array<string, string>
	 */
	private array $local = array();

	/**
	 * Constructor.
	 *
	 * @param DocumentValidator $validator Validator.
	 * @param LoggerInterface   $logger    Logger.
	 */
	public function __construct(
		private readonly DocumentValidator $validator,
		private readonly LoggerInterface $logger
	) {}

	/**
	 * Validated nodes of an item, with images imported when allowed.
	 *
	 * @param array<string, mixed> $item          A built-in design (with its local "files") or an import file.
	 * @param bool                 $import_images Copy images to the media library.
	 * @param string[]             $extra_hosts   Hosts images may be downloaded from (https only), such as the site an export file came from.
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	public function nodes( array $item, bool $import_images, array $extra_hosts = array() ): array|WP_Error {
		$this->hosts = array_values( array_filter( array_map( 'strtolower', $extra_hosts ) ) );
		// Pictures of built-in designs: URL => file inside the plugin (copied, never downloaded).
		$this->local = array_filter( (array) ( $item['files'] ?? array() ), static fn( $file ): bool => is_string( $file ) && is_readable( $file ) );
		$migrated    = Migrator::migrate( (int) ( $item['document']['version'] ?? 1 ), (array) ( $item['document']['nodes'] ?? array() ) );

		// Demo text in the site's language (validated below like everything else).
		$migrated['nodes'] = DemoText::apply( $migrated['nodes'], $item['document']['translations'] ?? null, get_locale() );

		try {
			$document = $this->validator->validate(
				array(
					'version' => $migrated['version'],
					'nodes'   => $migrated['nodes'],
				)
			);
		} catch ( ValidationException $e ) {
			return new WP_Error( 'hosturia_builder_library_invalid', $e->getMessage(), array( 'status' => 422 ) );
		}

		$nodes = $document->nodes();
		if ( $import_images ) {
			$nodes = $this->images_in_nodes( $nodes );
		}

		return $nodes;
	}

	/**
	 * Walk nodes and import image values in their settings.
	 *
	 * @param array<int, array<string, mixed>> $nodes Nodes.
	 * @return array<int, array<string, mixed>>
	 */
	private function images_in_nodes( array $nodes ): array {
		foreach ( $nodes as $index => $node ) {
			$nodes[ $index ]['settings'] = $this->images_in_value( (array) ( $node['settings'] ?? array() ) );
			$nodes[ $index ]['children'] = $this->images_in_nodes( (array) ( $node['children'] ?? array() ) );
		}

		return $nodes;
	}

	/**
	 * Replace image values ({ url, id, ... }) found anywhere in a settings tree.
	 *
	 * @param array<int|string, mixed> $value Settings or a nested value.
	 * @return array<int|string, mixed>
	 */
	private function images_in_value( array $value ): array {
		if ( isset( $value['url'] ) && is_string( $value['url'] ) && array_key_exists( 'id', $value ) ) {
			return $this->image( $value );
		}

		foreach ( $value as $key => $child ) {
			if ( is_array( $child ) ) {
				$value[ $key ] = $this->images_in_value( $child );
			}
		}

		return $value;
	}

	/**
	 * Import one image, or return it unchanged when it is not from the library.
	 *
	 * @param array<string, mixed> $image Image value.
	 * @return array<string, mixed>
	 */
	private function image( array $image ): array {
		$url  = (string) $image['url'];
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );

		// Built-in pictures (local files), or https pictures from the site an import file came from.
		$local = isset( $this->local[ $url ] );
		if ( ! $local && ( ! in_array( $host, $this->hosts, true ) || 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) ) ) {
			return $image;
		}
		if ( isset( $this->imported[ $url ] ) ) {
			return $this->imported[ $url ];
		}

		$existing = $this->existing( $url );
		if ( 0 === $existing ) {
			if ( $this->count >= (int) Config::get( 'library.max_images' ) ) {
				return $image;
			}
			++$this->count;
			$existing = $this->sideload( $url, (string) ( $image['alt'] ?? '' ) );
		}

		if ( 0 === $existing ) {
			return $image;
		}

		$meta                   = wp_get_attachment_metadata( $existing );
		$this->imported[ $url ] = array(
			'id'     => $existing,
			'url'    => (string) wp_get_attachment_url( $existing ),
			'alt'    => (string) ( $image['alt'] ?? '' ),
			'width'  => (int) ( $meta['width'] ?? 0 ),
			'height' => (int) ( $meta['height'] ?? 0 ),
		);

		return $this->imported[ $url ];
	}

	/**
	 * Attachment already imported from this URL, or 0.
	 *
	 * @param string $url Source URL.
	 */
	private function existing( string $url ): int {
		$found = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => self::META_SOURCE, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Import only, never on the front end.
				'meta_value'     => $url, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'no_found_rows'  => true,
			)
		);

		return (int) ( $found[0] ?? 0 );
	}

	/**
	 * Copy a built-in picture to a temporary file (the media library moves it).
	 *
	 * @param string $source Picture inside the plugin folder.
	 * @return string Temporary file, or '' on failure.
	 */
	private function copy_local( string $source ): string {
		$file = wp_tempnam( basename( $source ) );
		if ( ! copy( $source, $file ) ) {
			wp_delete_file( $file );
			return '';
		}

		return $file;
	}

	/**
	 * Download an image to a temporary file (safe request, size limited).
	 *
	 * @param string $url URL.
	 * @return string Temporary file, or '' on failure.
	 */
	private function download( string $url ): string {
		$max  = (int) Config::get( 'library.max_image_bytes' );
		$file = wp_tempnam( $url );

		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => (int) Config::get( 'library.timeout' ),
				'stream'              => true,
				'filename'            => $file,
				'limit_response_size' => $max + 1,
				'redirection'         => 0,
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) || ! is_file( $file ) || filesize( $file ) > $max ) {
			wp_delete_file( $file );
			$this->logger->warning( 'Library image download failed or too large.', array( 'code' => is_wp_error( $response ) ? $response->get_error_code() : (int) wp_remote_retrieve_response_code( $response ) ) );
			return '';
		}

		return $file;
	}

	/**
	 * Download, check and add an image to the media library.
	 *
	 * @param string $url URL.
	 * @param string $alt Alt text.
	 */
	private function sideload( string $url, string $alt ): int {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		// Only image file names, and never more than the size limit is downloaded.
		if ( 1 !== preg_match( '/\.(?:jpe?g|png|gif|webp|avif)$/i', (string) wp_parse_url( $url, PHP_URL_PATH ) ) ) {
			return 0;
		}
		$file = isset( $this->local[ $url ] ) ? $this->copy_local( $this->local[ $url ] ) : $this->download( $url );
		if ( '' === $file ) {
			return 0;
		}

		$name  = sanitize_file_name( basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) );
		$check = wp_check_filetype_and_ext( $file, $name );
		$type  = (string) ( $check['type'] ?? '' );

		if ( ! str_starts_with( $type, 'image/' ) || 'image/svg+xml' === $type || filesize( $file ) > (int) Config::get( 'library.max_image_bytes' ) ) {
			wp_delete_file( $file );
			$this->logger->warning( 'Library image refused (type or size).', array( 'type' => $type ) );
			return 0;
		}

		$id = media_handle_sideload(
			array(
				'name'     => $name,
				'tmp_name' => $file,
			),
			0
		);

		if ( is_wp_error( $id ) ) {
			wp_delete_file( $file );
			$this->logger->warning( 'Library image could not be added.', array( 'code' => $id->get_error_code() ) );
			return 0;
		}

		update_post_meta( $id, self::META_SOURCE, $url );
		if ( '' !== $alt ) {
			update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( $alt ) );
		}

		return (int) $id;
	}
}
