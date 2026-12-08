<?php
/**
 * Saving a document with its generated CSS.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Styling;

defined( 'ABSPATH' ) || exit;

use Hosturia\Builder\Contracts\LoggerInterface;
use Hosturia\Builder\Data\DocumentRepository;
use Hosturia\Builder\Document\Document;

/**
 * Stores a document together with the CSS the server generates for it (in
 * the documents table and as a file in uploads), and regenerates documents
 * whose CSS was made by an older plugin version. Every save path (editor,
 * imports, tools, upgrades) goes through here; none accepts CSS from a
 * request.
 */
final class DocumentStyleWriter {

	// Key in a document's assets holding the generator version it was made with.
	public const VERSION_KEY = 'generator';

	/**
	 * Constructor.
	 *
	 * @param DocumentRepository   $documents Documents.
	 * @param DocumentCssGenerator $generator CSS generator.
	 * @param CssStore             $store     CSS files.
	 * @param \Closure             $freshness Returns StyleFreshness (assets of a document).
	 * @param LoggerInterface      $logger    Logger.
	 */
	public function __construct(
		private readonly DocumentRepository $documents,
		private readonly DocumentCssGenerator $generator,
		private readonly CssStore $store,
		private readonly \Closure $freshness,
		private readonly LoggerInterface $logger
	) {}

	/**
	 * Save a validated document and its generated CSS. Returns the CSS, or
	 * null when the database refused the save.
	 *
	 * @param int      $post_id  Post id.
	 * @param string   $doc_type Document type (page, header, single, ...).
	 * @param Document $document Validated document.
	 */
	public function save( int $post_id, string $doc_type, Document $document ): ?string {
		$css    = $this->generator->generate( $document );
		$assets = ( $this->freshness )()->assets_for( $document );

		$assets[ self::VERSION_KEY ] = $this->generator->version();

		if ( ! $this->documents->save( $post_id, $doc_type, $document, $css, $assets ) ) {
			$this->logger->error( 'Document could not be saved.', array( 'post_id' => $post_id ) );
			return null;
		}
		if ( ! $this->store->write( $post_id, $css ) ) {
			$this->logger->warning( 'CSS file not writable; CSS will be inlined.', array( 'post_id' => $post_id ) );
		}

		return $css;
	}

	/**
	 * Generate a stored document's CSS again (same content).
	 *
	 * @param int $post_id Post id.
	 */
	public function regenerate( int $post_id ): bool {
		$record = $this->documents->find( $post_id );

		return null !== $record && null !== $this->save( $post_id, $record->doc_type, $record->document );
	}

	/**
	 * Documents to regenerate: made with another generator version, saved in
	 * an older format, or using widgets whose markup changed.
	 *
	 * @return int[]
	 */
	public function stale_ids(): array {
		$stale   = ( $this->freshness )()->stale_post_ids();
		$version = $this->generator->version();
		foreach ( $this->documents->all_assets() as $post_id => $assets ) {
			if ( ( $assets[ self::VERSION_KEY ] ?? '' ) !== $version ) {
				$stale[] = (int) $post_id;
			}
		}

		return array_values( array_unique( array_map( 'intval', $stale ) ) );
	}
}
