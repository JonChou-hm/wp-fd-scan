<?php
/**
 * Tracks whether compiled page CSS still matches the widgets.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Styling;

use Hosturia\Builder\Components\ComponentRegistry;
use Hosturia\Builder\Data\DocumentRepository;
use Hosturia\Builder\Document\Document;
use Hosturia\Builder\Dynamic\DynamicSettings;
use Hosturia\Builder\Widgets\AbstractWidget;

defined( 'ABSPATH' ) || exit;

/**
 * Page CSS is written by the server when a page is saved. When a widget's template
 * changes later (plugin update, widget file edit), pages saved before
 * may miss classes. Each save records the style hash of every widget used;
 * pages whose hashes no longer match are "stale" and can be rebuilt from
 * Hosturia Builder > Tools.
 */
final class StyleFreshness {

	/**
	 * Constructor.
	 *
	 * @param ComponentRegistry  $registry  Widgets.
	 * @param DocumentRepository $documents Documents.
	 */
	public function __construct(
		private readonly ComponentRegistry $registry,
		private readonly DocumentRepository $documents
	) {}

	/**
	 * Assets to store with a document: { widgets: { name: hash } }.
	 *
	 * @param Document $document Document.
	 * @return array<string, mixed>
	 */
	public function assets_for( Document $document ): array {
		$hashes  = array();
		$scripts = array();
		foreach ( $this->widget_names( $document->nodes() ) as $name ) {
			$hashes[ $name ] = $this->registry->style_hash( $name );
			foreach ( array_filter( array_map( 'trim', explode( ',', $this->registry->get( $name )?->get_script() ?? '' ) ) ) as $script ) {
				$scripts[ $script ] = true;
			}
		}
		ksort( $hashes );

		return array(
			'widgets' => $hashes,
			'scripts' => array_keys( $scripts ),
			'dynamic' => $this->has_dynamic( $document->nodes() ),
			'depends' => array_values( array_unique( $this->dependencies( $document->nodes() ) ) ),
		);
	}

	/**
	 * Ids of posts to rebuild: CSS compiled with older widget templates, or
	 * a document saved in an older format (rebuilding saves it upgraded).
	 *
	 * @return int[]
	 */
	public function stale_post_ids(): array {
		$stale = $this->documents->outdated( 500 );

		foreach ( $this->documents->all_assets() as $post_id => $assets ) {
			foreach ( (array) ( $assets['widgets'] ?? array() ) as $name => $hash ) {
				$current = $this->registry->style_hash( (string) $name );
				if ( '' !== $current && $current !== $hash ) {
					$stale[] = $post_id;
					break;
				}
			}
		}

		return array_values( array_unique( $stale ) );
	}

	/**
	 * Whether any node in a tree has dynamic fields (such pages are not
	 * HTML-cached, since their content follows the live query).
	 *
	 * @param array<int, array<string, mixed>> $nodes Nodes.
	 */
	private function has_dynamic( array $nodes ): bool {
		foreach ( $nodes as $node ) {
			$widget = $this->registry->get( (string) ( $node['type'] ?? '' ) );
			if ( ! empty( $node['settings'][ DynamicSettings::KEY ] ) || ! empty( $node['settings']['_condition'] ) || ( $widget instanceof AbstractWidget && $widget->is_dynamic_for( (array) ( $node['settings'] ?? array() ) ) ) || $this->has_dynamic( (array) ( $node['children'] ?? array() ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Documents the widgets of a tree depend on (loop item templates, ...).
	 *
	 * @param array<int, array<string, mixed>> $nodes Nodes.
	 * @return int[]
	 */
	private function dependencies( array $nodes ): array {
		$ids = array();
		foreach ( $nodes as $node ) {
			$widget = $this->registry->get( (string) ( $node['type'] ?? '' ) );
			if ( $widget instanceof AbstractWidget ) {
				$ids = array_merge( $ids, array_map( 'intval', $widget->get_dependencies( (array) ( $node['settings'] ?? array() ) ) ) );
			}
			$ids = array_merge( $ids, $this->dependencies( (array) ( $node['children'] ?? array() ) ) );
		}

		return array_filter( $ids );
	}

	/**
	 * Unique widget names in a node tree.
	 *
	 * @param array<int, array<string, mixed>> $nodes Nodes.
	 * @return string[]
	 */
	private function widget_names( array $nodes ): array {
		$names = array();

		foreach ( $nodes as $node ) {
			$names[ (string) $node['type'] ] = true;
			foreach ( $this->widget_names( (array) ( $node['children'] ?? array() ) ) as $child ) {
				$names[ $child ] = true;
			}
		}

		return array_keys( $names );
	}
}
