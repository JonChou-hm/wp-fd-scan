<?php
/**
 * Export and import of builder designs.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Transfer;

use Hosturia\Builder\Data\DocumentRepository;
use Hosturia\Builder\Data\TemplateRepository;
use Hosturia\Builder\Document\Document;
use Hosturia\Builder\Frontend\PageController;
use Hosturia\Builder\Library\Importer;
use Hosturia\Builder\Styling\StyleFreshness;
use Hosturia\Builder\ThemeBuilder\TemplatePostType;
use Hosturia\Builder\ThemeBuilder\TemplateSettings;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * One design (template or page) as a portable JSON array:
 *
 *   { format: "hosturia-builder", version: 1, kind: "template"|"page",
 *     source: "example.com", title, type, slug, settings, document }
 *
 * Imports are never trusted: the document goes through the same validation
 * as a save (via the library Importer) and its CSS is written by the server
 * (any CSS in a file is ignored); template settings go through
 * TemplateSettings. Imported templates arrive
 * as inactive drafts, so nothing changes on the live site by surprise.
 */
final class TemplateTransfer {

	public const FORMAT  = 'hosturia-builder';
	public const VERSION = 1;

	/**
	 * Constructor.
	 *
	 * @param TemplateRepository $templates Templates.
	 * @param TemplateSettings   $settings  Template settings sanitizer.
	 * @param DocumentRepository $documents Documents.
	 * @param \Closure           $importer  Returns the library Importer (validation, images).
	 * @param \Closure           $writer    Returns the DocumentStyleWriter (saves with generated CSS).
	 */
	public function __construct(
		private readonly TemplateRepository $templates,
		private readonly TemplateSettings $settings,
		private readonly DocumentRepository $documents,
		private readonly \Closure $importer,
		private readonly \Closure $writer
	) {}

	/**
	 * Export a template or page, or null when it has no builder document.
	 *
	 * @param int $post_id Post id.
	 * @return array<string, mixed>|null
	 */
	public function export( int $post_id ): ?array {
		$record = $this->documents->find( $post_id );
		$post   = get_post( $post_id );
		if ( null === $record || ! $post instanceof \WP_Post ) {
			return null;
		}

		$is_template = TemplatePostType::name() === $post->post_type;

		return array(
			'format'   => self::FORMAT,
			'version'  => self::VERSION,
			'kind'     => $is_template ? 'template' : 'page',
			'source'   => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
			'title'    => $post->post_title,
			'type'     => $post->post_type,
			'slug'     => $post->post_name,
			'settings' => $is_template ? $this->templates->settings( $post_id ) : null,
			'document' => $record->document->to_array(),
		);
	}

	/**
	 * Import a template as a new inactive draft.
	 *
	 * @param mixed $data Decoded JSON.
	 * @return int|WP_Error New template id.
	 */
	public function import_template( mixed $data ): int|WP_Error {
		$check = $this->check( $data, 'template' );
		if ( is_wp_error( $check ) ) {
			return $check;
		}

		$settings = $this->settings->sanitize( $data['settings'] ?? null );
		if ( null === $settings ) {
			return new WP_Error( 'hosturia_builder_import_type', __( 'This template type is not available on this site.', 'hosturia-builder' ), array( 'status' => 400 ) );
		}

		$document = $this->document( $data );
		if ( is_wp_error( $document ) ) {
			return $document;
		}

		$id = wp_insert_post(
			array(
				'post_type'   => TemplatePostType::name(),
				'post_status' => 'draft',
				'post_title'  => $this->title( $data ),
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}

		$settings['active'] = false;
		$this->templates->save_settings( (int) $id, $settings );
		$this->save_document( (int) $id, (string) $settings['type'], $document );

		return (int) $id;
	}

	/**
	 * Import a page design into an existing page, or a new draft page.
	 *
	 * @param mixed $data    Decoded JSON (kind "page").
	 * @param int   $post_id Target post (0: create a draft of the exported type).
	 * @return int|WP_Error Post id.
	 */
	public function import_page( mixed $data, int $post_id = 0 ): int|WP_Error {
		$check = $this->check( $data, 'page' );
		if ( is_wp_error( $check ) ) {
			return $check;
		}

		$document = $this->document( $data );
		if ( is_wp_error( $document ) ) {
			return $document;
		}

		if ( 0 === $post_id ) {
			$type   = in_array( $data['type'] ?? '', array( 'page', 'post' ), true ) ? (string) $data['type'] : 'page';
			$object = get_post_type_object( $type );
			if ( null === $object || ! current_user_can( $object->cap->create_posts ) ) {
				return new WP_Error( 'hosturia_builder_import_forbidden', __( 'Sorry, you are not allowed to create this content.', 'hosturia-builder' ), array( 'status' => 403 ) );
			}
			$post_id = wp_insert_post(
				array(
					'post_type'   => $type,
					'post_status' => 'draft',
					'post_title'  => $this->title( $data ),
					'post_name'   => sanitize_title( (string) ( $data['slug'] ?? '' ) ),
				),
				true
			);
			if ( is_wp_error( $post_id ) ) {
				return $post_id;
			}
		}

		$this->save_document( (int) $post_id, 'page', $document );

		return (int) $post_id;
	}

	/**
	 * Check the file format and kind.
	 *
	 * @param mixed  $data Decoded JSON.
	 * @param string $kind Expected kind.
	 * @return true|WP_Error
	 */
	private function check( mixed $data, string $kind ): bool|WP_Error {
		if ( ! is_array( $data ) || self::FORMAT !== ( $data['format'] ?? '' ) || (int) ( $data['version'] ?? 0 ) > self::VERSION ) {
			return new WP_Error( 'hosturia_builder_import_format', __( 'This is not a Hosturia Builder export file.', 'hosturia-builder' ), array( 'status' => 400 ) );
		}
		if ( ( $data['kind'] ?? '' ) !== $kind ) {
			return new WP_Error( 'hosturia_builder_import_kind', __( 'This file contains another kind of design.', 'hosturia-builder' ), array( 'status' => 400 ) );
		}

		return true;
	}

	/**
	 * Validated document (images copied from the source site when possible).
	 *
	 * @param array<string, mixed> $data Decoded JSON.
	 * @return Document|WP_Error
	 */
	private function document( array $data ): Document|WP_Error {
		$source = strtolower( (string) preg_replace( '/[^a-z0-9.\-]/i', '', (string) ( $data['source'] ?? '' ) ) );
		$nodes  = ( $this->importer )()->nodes( array( 'document' => (array) ( $data['document'] ?? array() ) ), current_user_can( 'upload_files' ), '' === $source ? array() : array( $source ) );

		return is_wp_error( $nodes ) ? $nodes : new Document( HOSTURIA_BUILDER_SCHEMA_VERSION, $nodes );
	}

	/**
	 * Save a document; its CSS is generated on this site (a "css" value in
	 * the file is never used).
	 *
	 * @param int      $post_id  Post id.
	 * @param string   $doc_type Document type.
	 * @param Document $document Document.
	 */
	private function save_document( int $post_id, string $doc_type, Document $document ): void {
		( $this->writer )()->save( $post_id, $doc_type, $document );
		update_post_meta( $post_id, PageController::META_ENABLED, '1' );
	}

	/**
	 * Title from the file.
	 *
	 * @param array<string, mixed> $data Decoded JSON.
	 */
	private function title( array $data ): string {
		$title = sanitize_text_field( (string) ( $data['title'] ?? '' ) );

		return '' === $title ? __( 'Imported design', 'hosturia-builder' ) : mb_substr( $title, 0, 120 );
	}
}
