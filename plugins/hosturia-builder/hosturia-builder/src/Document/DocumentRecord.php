<?php
/**
 * A document as stored in the hosturia_builder_documents table.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Document;

defined( 'ABSPATH' ) || exit;

/**
 * Stored document plus its compiled CSS and the front-end scripts it needs.
 */
final class DocumentRecord {

	/**
	 * Constructor.
	 *
	 * @param int      $post_id    Post id.
	 * @param string   $doc_type   Document type (page, header, footer, ...).
	 * @param Document $document   The document.
	 * @param string   $css        Compiled, sanitized CSS.
	 * @param string   $css_hash   MD5 of the CSS.
	 * @param string   $updated_at GMT datetime of the last save.
	 * @param string[] $scripts    Front-end script modules used by its widgets.
	 * @param bool     $dynamic    Whether it has dynamic fields (never HTML-cached).
	 * @param int[]    $depends    Documents shown inside it (their CSS loads with it).
	 */
	public function __construct(
		public readonly int $post_id,
		public readonly string $doc_type,
		public readonly Document $document,
		public readonly string $css,
		public readonly string $css_hash,
		public readonly string $updated_at,
		public readonly array $scripts = array(),
		public readonly bool $dynamic = false,
		public readonly array $depends = array()
	) {}
}
