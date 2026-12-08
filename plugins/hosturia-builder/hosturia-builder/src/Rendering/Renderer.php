<?php
/**
 * Renders documents to HTML.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Rendering;

use Hosturia\Builder\Dynamic\DynamicSettings;

use Hosturia\Builder\Components\ComponentRegistry;
use Hosturia\Builder\Contracts\LoggerInterface;
use Hosturia\Builder\Contracts\WidgetInterface;
use Hosturia\Builder\Document\Document;
use Hosturia\Builder\Widgets\TemplateEngine;
use Throwable;

defined( 'ABSPATH' ) || exit;

/**
 * The one PHP renderer for pages, templates, loop items and sections.
 * Mirrors assets/src/editor/core/renderer.js (minus editor-only attributes).
 */
final class Renderer {

	/**
	 * Constructor.
	 *
	 * @param ComponentRegistry $registry Widgets.
	 * @param TemplateEngine    $engine   Template engine.
	 * @param LoggerInterface   $logger   Logger.
	 * @param \Closure|null     $dynamic  Returns the TagResolver (built only for nodes with dynamic fields).
	 */
	public function __construct(
		private readonly ComponentRegistry $registry,
		private readonly TemplateEngine $engine,
		private readonly LoggerInterface $logger,
		private readonly ?\Closure $dynamic = null
	) {}

	/**
	 * Render a whole document inside the .hb root element.
	 *
	 * @param Document $document Document.
	 * @param int      $post_id  Post id.
	 * @param string   $tag      Wrapper element (header and footer templates use their own).
	 * @param string   $classes  Wrapper classes.
	 */
	public function render_document( Document $document, int $post_id, string $tag = 'div', string $classes = 'hb alignfull' ): string {
		$context = new RenderContext( $this->engine, $post_id );
		$tag     = in_array( $tag, array( 'div', 'header', 'footer', 'main', 'section', 'aside' ), true ) ? $tag : 'div';

		return '<' . $tag . ' class="' . esc_attr( $classes ) . '" data-hb-document="' . esc_attr( (string) $post_id ) . '">'
			. $this->render_nodes( $document->nodes(), $context )
			. '</' . $tag . '>';
	}

	/**
	 * Render a list of nodes.
	 *
	 * @param array<int, array<string, mixed>> $nodes   Nodes.
	 * @param RenderContext                    $context Context.
	 */
	private function render_nodes( array $nodes, RenderContext $context ): string {
		$html = '';

		foreach ( $nodes as $node ) {
			$html .= $this->render_node( $node, $context );
		}

		return $html;
	}

	/**
	 * Whether a node's display condition lets it show for this request.
	 *
	 * Field rules resolve the dynamic tag bound to "Field to check" in the
	 * current context (post, loop item, archive), like any dynamic value.
	 *
	 * @param WidgetInterface      $widget   Widget.
	 * @param array<string, mixed> $settings Node settings.
	 */
	private function visible( WidgetInterface $widget, array $settings ): bool {
		return DisplayConditions::allows( $widget, $settings, $this->dynamic );
	}

	/**
	 * Render one node. A failing widget is logged and skipped, never fatal.
	 *
	 * @param array<string, mixed> $node    Node.
	 * @param RenderContext        $context Context.
	 */
	private function render_node( array $node, RenderContext $context ): string {
		$widget = $this->registry->get( (string) $node['type'] );
		if ( null === $widget ) {
			return '';
		}

		if ( ! $this->visible( $widget, (array) $node['settings'] ) ) {
			return '';
		}

		$children = $widget->is_container() ? $this->render_nodes( (array) $node['children'], $context ) : '';
		$settings = (array) $node['settings'];

		try {
			if ( ! empty( $settings[ DynamicSettings::KEY ] ) && null !== $this->dynamic ) {
				$settings = ( $this->dynamic )()->apply( $widget->get_controls(), $settings );
			}
			unset( $settings[ DynamicSettings::KEY ] );

			$html = $widget->render(
				array( '_node' => (string) $node['id'] ) + $this->template_data( $widget->get_controls(), $settings ),
				$this->attributes( $widget, $node ),
				$children,
				$context,
				$this->targets( $node )
			);
		} catch ( Throwable $e ) {
			$this->logger->error(
				'Widget failed to render.',
				array(
					'type'  => $node['type'],
					'error' => $e->getMessage(),
				)
			);
			return '';
		}//end try

		/**
		 * Filter a node's HTML.
		 *
		 * @param string               $html    Rendered HTML.
		 * @param array<string, mixed> $node    Node.
		 * @param RenderContext        $context Context.
		 */
		return (string) apply_filters( 'hosturia_builder/render/node_html', $html, $node, $context );
	}

	/**
	 * Settings for the template: responsive values resolve to their desktop
	 * value, and an empty select ("Default") uses the control's default, so a
	 * template never prints an empty tag name or option.
	 *
	 * @param array<string, array<string, mixed>> $controls Controls.
	 * @param array<string, mixed>                $settings Settings.
	 * @return array<string, mixed>
	 */
	private function template_data( array $controls, array $settings ): array {
		foreach ( $controls as $id => $control ) {
			if ( ! empty( $control['responsive'] ) && is_array( $settings[ $id ] ?? null ) ) {
				$settings[ $id ] = $settings[ $id ]['desktop'] ?? '';
			}
			if ( 'select' === ( $control['type'] ?? '' ) && '' === (string) ( $settings[ $id ] ?? '' ) ) {
				$default         = $control['default'] ?? '';
				$settings[ $id ] = is_array( $default ) ? ( $default['desktop'] ?? '' ) : $default;
			}
		}

		return $settings;
	}

	/**
	 * Class strings of named inner elements, for {{@class:name}} slots.
	 *
	 * @param array<string, mixed> $node Node.
	 * @return array<string, string>
	 */
	private function targets( array $node ): array {
		$targets = array();

		foreach ( (array) ( $node['targets'] ?? array() ) as $name => $classes ) {
			$targets[ (string) $name ] = implode( ' ', (array) $classes );
		}

		return $targets;
	}

	/**
	 * Root element attributes: base classes + node classes, the CSS id, and style variables.
	 *
	 * @param WidgetInterface      $widget Widget.
	 * @param array<string, mixed> $node   Node.
	 * @return array<string, string>
	 */
	private function attributes( WidgetInterface $widget, array $node ): array {
		return array(
			'class' => implode( ' ', array_unique( array_merge( $widget->get_base_classes(), (array) $node['classes'] ) ) ),
			'id'    => (string) ( $node['settings']['_css_id'] ?? '' ),
			'style' => StyleVariables::for_node( $widget->get_controls(), (array) $node['settings'] ),
		);
	}
}
