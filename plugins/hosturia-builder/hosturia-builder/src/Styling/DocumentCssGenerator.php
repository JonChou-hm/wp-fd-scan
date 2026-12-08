<?php
/**
 * A document's CSS, written on the server.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Styling;

defined( 'ABSPATH' ) || exit;

use Hosturia\Builder\Document\Document;

/**
 * The only place a page's CSS is produced: the classes the document can
 * print, each turned into its rule by the ClassResolver (from the plugin's
 * own utility index), in stylesheet order. The shared part (theme
 * variables, reset, keyframes) is the separate hb-base.css file.
 */
final class DocumentCssGenerator {

	/**
	 * Constructor.
	 *
	 * @param ClassCollector $collector Class collector.
	 * @param ClassResolver  $resolver  Class resolver.
	 * @param UtilityIndex   $index     Utility index.
	 */
	public function __construct(
		private readonly ClassCollector $collector,
		private readonly ClassResolver $resolver,
		private readonly UtilityIndex $index
	) {}

	/**
	 * The document's CSS (minified).
	 *
	 * @param Document $document Document.
	 */
	public function generate( Document $document ): string {
		$rules = array();
		foreach ( $this->collector->collect( $document ) as $class_name ) {
			$rule = $this->resolver->resolve( $class_name );
			if ( null !== $rule ) {
				$rules[ $class_name ] = $rule;
			}
		}

		uasort(
			$rules,
			static fn( array $a, array $b ): int => $a[0] <=> $b[0]
		);

		return implode( '', array_column( $rules, 1 ) );
	}

	/**
	 * Version of the rules used: documents generated with another one are
	 * regenerated after an update.
	 */
	public function version(): string {
		return $this->index->version();
	}
}
