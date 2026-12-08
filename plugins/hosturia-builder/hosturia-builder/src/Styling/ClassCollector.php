<?php
/**
 * The classes a document can print.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Styling;

defined( 'ABSPATH' ) || exit;

use Hosturia\Builder\Components\ComponentRegistry;
use Hosturia\Builder\Document\Document;
use Hosturia\Builder\Widgets\AbstractWidget;

/**
 * Collects the class names a document can put on the page: the classes of
 * every element and of its inner parts, plus every class the widgets' own
 * code prints (also markup drawn only on the server, such as post cards,
 * and elements hidden by display conditions at save time). Widgets the
 * index does not know (widget.json files, add-ons) count with the classes
 * of their template and base classes.
 */
final class ClassCollector {

	/**
	 * Constructor.
	 *
	 * @param UtilityIndex $index    Utility index (classes per widget).
	 * @param \Closure     $registry Returns the ComponentRegistry.
	 */
	public function __construct(
		private readonly UtilityIndex $index,
		private readonly \Closure $registry
	) {}

	/**
	 * Unique class names of a document.
	 *
	 * @param Document $document Document.
	 * @return string[]
	 */
	public function collect( Document $document ): array {
		$classes = array();
		$this->walk( $document->nodes(), $classes );

		return array_keys( $classes );
	}

	/**
	 * Add the classes of a list of nodes and their children.
	 *
	 * @param array<int, array<string, mixed>> $nodes   Nodes.
	 * @param array<string, true>              $classes Found classes (by reference).
	 */
	private function walk( array $nodes, array &$classes ): void {
		$seen = array();
		foreach ( $nodes as $node ) {
			foreach ( (array) ( $node['classes'] ?? array() ) as $class_name ) {
				$classes[ (string) $class_name ] = true;
			}
			foreach ( (array) ( $node['targets'] ?? array() ) as $list ) {
				foreach ( (array) $list as $class_name ) {
					$classes[ (string) $class_name ] = true;
				}
			}

			$type = (string) ( $node['type'] ?? '' );
			if ( ! isset( $seen[ $type ] ) ) {
				$seen[ $type ] = true;
				foreach ( $this->widget_classes( $type ) as $class_name ) {
					$classes[ $class_name ] = true;
				}
			}

			$this->walk( (array) ( $node['children'] ?? array() ), $classes );
		}
	}

	/**
	 * Classes a widget's own code prints: from the index for built-in
	 * widgets, otherwise read from its template and base classes.
	 *
	 * @param string $type Widget name.
	 * @return string[]
	 */
	private function widget_classes( string $type ): array {
		$known = $this->index->widget_classes( $type );
		if ( array() !== $known ) {
			return $known;
		}

		$widget = ( $this->registry )()->get( $type );
		if ( ! $widget instanceof AbstractWidget ) {
			return array();
		}
		preg_match_all( '/(?<![\w-])' . preg_quote( $this->index->prefix(), '/' ) . ':[^\s"\'<>{}\\\\]+/', $widget->get_template(), $found );

		return array_values( array_unique( array_merge( $widget->get_base_classes(), $found[0] ) ) );
	}
}
