<?php
/**
 * The widget template engine (PHP side).
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Widgets;

use Hosturia\Builder\Icons\IconLibrary;
use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

/**
 * A tiny logic-less template language shared with the editor
 * (assets/src/editor/core/template-engine.js must stay identical in behavior).
 *
 *   {{ path }}            escaped text
 *   {{ path | attr }}     escaped attribute value
 *   {{ path | url }}      safe URL
 *   {{ path | html }}     sanitized HTML (wp_kses_post)
 *   {{ path | icon }}     inline SVG of a library icon ('' for unknown names)
 *   {{ path | image:size }} lazy responsive <img> for an image value (default size: large)
 *   {{ path | encode }}   URL-encoded value (for query strings)
 *   {{#if path}} … {{else}} … {{/if}}
 *   {{#each path}} … {{ this }} / {{ item.key }} / {{ @index }} … {{/each}}
 *   {{@children}} {{@attrs}}   pre-built safe HTML from the renderer
 *   {{@class:name}}            classes of a named inner element (style controls with a "target")
 *   {{ _node }}                the element id (unique per element: radio names, popover ids)
 *
 * Every output is escaped, so a template can never print raw user input.
 */
final class TemplateEngine {

	private const TAG = '/(\{\{.*?\}\})/s';

	/**
	 * Parsed templates keyed by md5 of the source.
	 *
	 * @var array<string, array<int, array<int, mixed>>>
	 */
	private array $compiled = array();

	/**
	 * Render a template.
	 *
	 * @param string                $template Template source.
	 * @param array<string, mixed>  $data     Template data.
	 * @param array<string, string> $slots    Safe HTML for {{@name}} tags.
	 */
	public function render( string $template, array $data, array $slots = array() ): string {
		$key = md5( $template );

		if ( ! isset( $this->compiled[ $key ] ) ) {
			$this->compiled[ $key ] = $this->parse( $template );
		}

		return $this->render_nodes( $this->compiled[ $key ], array( $data ), $slots );
	}

	/**
	 * Parse a template into a tree. Throws on unbalanced blocks.
	 *
	 * @param string $template Template source.
	 * @return array<int, array<int, mixed>>
	 * @throws InvalidArgumentException When blocks are not balanced.
	 */
	public function parse( string $template ): array {
		$parts = preg_split( self::TAG, $template, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY );
		$root  = array();
		$stack = array( array( 'nodes' => &$root ) );

		foreach ( false === $parts ? array() : $parts as $part ) {
			if ( ! str_starts_with( $part, '{{' ) || ! str_ends_with( $part, '}}' ) ) {
				$this->append( $stack, array( 'text', $part ) );
				continue;
			}

			$tag = trim( substr( $part, 2, -2 ) );

			if ( str_starts_with( $tag, '#if ' ) || str_starts_with( $tag, '#each ' ) ) {
				$kind    = str_starts_with( $tag, '#if ' ) ? 'if' : 'each';
				$block   = array(
					'kind'  => $kind,
					'path'  => trim( substr( $tag, 'if' === $kind ? 4 : 6 ) ),
					'nodes' => array(),
					'else'  => array(),
				);
				$stack[] = &$block;
				unset( $block );
				continue;
			}

			if ( 'else' === $tag ) {
				$top = count( $stack ) - 1;
				if ( $top < 1 || 'if' !== $stack[ $top ]['kind'] ) {
					throw new InvalidArgumentException( 'Template error: {{else}} outside {{#if}}.' );
				}
				$stack[ $top ]['in_else'] = true;
				continue;
			}

			if ( '/if' === $tag || '/each' === $tag ) {
				$top = count( $stack ) - 1;
				if ( $top < 1 || substr( $tag, 1 ) !== $stack[ $top ]['kind'] ) {
					throw new InvalidArgumentException( 'Template error: unexpected {{' . esc_html( $tag ) . '}}.' );
				}
				$block = array_pop( $stack );
				$this->append( $stack, array( $block['kind'], $block['path'], $block['nodes'], $block['else'] ) );
				continue;
			}

			// Slot tags: attrs, children, and class:name for inner elements.
			if ( 1 === preg_match( '/^@[a-z]+(?::[a-z][a-z0-9_-]{0,30})?$/', $tag ) && '@index' !== $tag ) {
				$this->append( $stack, array( 'slot', substr( $tag, 1 ) ) );
				continue;
			}

			$pieces = array_map( 'trim', explode( '|', $tag, 2 ) );
			$this->append( $stack, array( 'var', $pieces[0], $pieces[1] ?? 'text' ) );
		}//end foreach

		if ( count( $stack ) !== 1 ) {
			throw new InvalidArgumentException( 'Template error: missing {{/if}} or {{/each}}.' );
		}

		return $root;
	}

	/**
	 * Append a node to the innermost open block.
	 *
	 * @param array<int, array<string, mixed>> $stack Open blocks.
	 * @param array<int, mixed>                $node  Node.
	 */
	private function append( array &$stack, array $node ): void {
		$top = count( $stack ) - 1;

		if ( ! empty( $stack[ $top ]['in_else'] ) ) {
			$stack[ $top ]['else'][] = $node;
			return;
		}

		$stack[ $top ]['nodes'][] = $node;
	}

	/**
	 * Render a list of nodes.
	 *
	 * @param array<int, array<int, mixed>> $nodes  Nodes.
	 * @param array<int, mixed>             $scopes Scope stack (innermost last).
	 * @param array<string, string>         $slots  Slots.
	 */
	private function render_nodes( array $nodes, array $scopes, array $slots ): string {
		$html = '';

		foreach ( $nodes as $node ) {
			switch ( $node[0] ) {
				case 'text':
					$html .= $node[1];
					break;

				case 'var':
					$html .= $this->output( $this->resolve( $node[1], $scopes ), $node[2] );
					break;

				case 'slot':
					$html .= $slots[ $node[1] ] ?? '';
					break;

				case 'if':
					$branch = $this->is_truthy( $this->resolve( $node[1], $scopes ) ) ? $node[2] : $node[3];
					$html  .= $this->render_nodes( $branch, $scopes, $slots );
					break;

				case 'each':
					$items = $this->resolve( $node[1], $scopes );
					foreach ( is_array( $items ) ? array_values( $items ) : array() as $index => $item ) {
						$scope = array(
							'this'   => $item,
							'@index' => $index,
						);
						if ( is_array( $item ) ) {
							$scope += $item;
						}
						$html .= $this->render_nodes( $node[2], array_merge( $scopes, array( $scope ) ), $slots );
					}
					break;
			}//end switch
		}//end foreach

		return $html;
	}

	/**
	 * Resolve a dot path against the scope stack, innermost scope first.
	 *
	 * @param string            $path   Dot path.
	 * @param array<int, mixed> $scopes Scopes.
	 * @return mixed
	 */
	private function resolve( string $path, array $scopes ): mixed {
		$segments = explode( '.', $path );
		$first    = array_shift( $segments );

		for ( $i = count( $scopes ) - 1; $i >= 0; $i-- ) {
			if ( ! is_array( $scopes[ $i ] ) || ! array_key_exists( $first, $scopes[ $i ] ) ) {
				continue;
			}

			$value = $scopes[ $i ][ $first ];
			foreach ( $segments as $segment ) {
				if ( ! is_array( $value ) || ! array_key_exists( $segment, $value ) ) {
					return null;
				}
				$value = $value[ $segment ];
			}

			return $value;
		}

		return null;
	}

	/**
	 * Same truthiness rules as the JS engine.
	 *
	 * @param mixed $value Value.
	 */
	private function is_truthy( mixed $value ): bool {
		if ( is_array( $value ) ) {
			return array() !== $value;
		}

		return null !== $value && false !== $value && '' !== $value && 0 !== $value && 0.0 !== $value && '0' !== $value;
	}

	/**
	 * A lazy, responsive image. Media library images get srcset and sizes
	 * from WordPress; other URLs become a plain <img>. The editor prints the
	 * plain version (same classes, so CSS is identical).
	 *
	 * @param array<string, mixed> $image Image value { id, url, alt, width, height }.
	 * @param string               $size  WordPress image size.
	 */
	public static function image( array $image, string $size ): string {
		$id    = (int) ( $image['id'] ?? 0 );
		$alt   = (string) ( $image['alt'] ?? '' );
		$class = 'tw:block tw:h-full tw:w-full tw:object-cover';

		if ( $id > 0 ) {
			$html = wp_get_attachment_image(
				$id,
				sanitize_key( $size ),
				false,
				array(
					'class'    => $class,
					'loading'  => 'lazy',
					'decoding' => 'async',
				) + ( '' === $alt ? array() : array( 'alt' => $alt ) )
			);
			if ( '' !== $html ) {
				return $html;
			}
		}

		$url = (string) ( $image['url'] ?? '' );
		if ( '' === $url ) {
			return '';
		}

		$size_attrs = ! empty( $image['width'] ) && ! empty( $image['height'] ) ? ' width="' . absint( $image['width'] ) . '" height="' . absint( $image['height'] ) . '"' : '';

		return '<img class="' . $class . '" src="' . esc_url( $url ) . '" alt="' . esc_attr( $alt ) . '"' . $size_attrs . ' loading="lazy" decoding="async">';
	}

	/**
	 * Escape a value for its output context.
	 *
	 * @param mixed  $value  Value.
	 * @param string $filter text|attr|url|html.
	 */
	private function output( mixed $value, string $filter ): string {
		list( $filter, $argument ) = array_pad( explode( ':', $filter, 2 ), 2, '' );

		if ( 'image' === $filter ) {
			return is_array( $value ) ? self::image( $value, '' === $argument ? 'large' : $argument ) : '';
		}

		if ( is_bool( $value ) ) {
			$value = $value ? '1' : '';
		}

		if ( ! is_scalar( $value ) ) {
			return '';
		}

		$value = (string) $value;

		return match ( $filter ) {
			'attr'  => esc_attr( $value ),
			'url'   => esc_url( $value ),
			'html'  => wp_kses_post( $value ),
			'icon'   => IconLibrary::svg( $value ),
			'encode' => esc_attr( rawurlencode( $value ) ),
			default => esc_html( $value ),
		};
	}
}
