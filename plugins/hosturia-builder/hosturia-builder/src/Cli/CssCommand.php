<?php
/**
 * WP-CLI: page styles.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Cli;

defined( 'ABSPATH' ) || exit;

use Hosturia\Builder\Data\DocumentRepository;
use Hosturia\Builder\Styling\DocumentStyleWriter;
use WP_CLI;

/**
 * Regenerates the CSS the server writes for builder pages and templates.
 */
final class CssCommand {

	/**
	 * Constructor.
	 *
	 * @param \Closure $writer    Returns the DocumentStyleWriter.
	 * @param \Closure $documents Returns the DocumentRepository.
	 */
	public function __construct(
		private readonly \Closure $writer,
		private readonly \Closure $documents
	) {}

	/**
	 * Regenerate page styles.
	 *
	 * ## OPTIONS
	 *
	 * [--all]
	 * : Every builder document, not only the ones made with an older version.
	 *
	 * ## EXAMPLES
	 *
	 *     wp hosturia-builder css regenerate
	 *     wp hosturia-builder css regenerate --all
	 *
	 * @param array<int, string>   $args       Positional arguments.
	 * @param array<string, mixed> $assoc_args Options.
	 */
	public function regenerate( array $args, array $assoc_args ): void {
		/** Writer. @var DocumentStyleWriter $writer */
		$writer = ( $this->writer )();
		/** Documents. @var DocumentRepository $documents */
		$documents = ( $this->documents )();

		$ids = empty( $assoc_args['all'] ) ? $writer->stale_ids() : array_map( 'intval', array_keys( $documents->all_assets() ) );
		$ok  = 0;
		foreach ( $ids as $post_id ) {
			if ( $writer->regenerate( (int) $post_id ) ) {
				++$ok;
			} else {
				WP_CLI::warning( "Document $post_id could not be regenerated." );
			}
		}

		WP_CLI::success( "$ok of " . count( $ids ) . ' documents regenerated.' );
	}
}
