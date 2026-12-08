<?php
/**
 * Fluent builder for widget controls.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Widgets;

use Hosturia\Builder\Dynamic\TagResolver;

use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

/**
 * Collects a widget's controls, grouped in tabs (content, style, advanced)
 * and sections.
 *
 * Example:
 *   $c->tab( 'content' )->section( 'main', __( 'Content', 'my-plugin' ) )
 *     ->control( 'title', 'text', __( 'Title', 'my-plugin' ), array( 'default' => 'Hello' ) );
 *
 * Style controls declare a `classes` pattern (for example "text-{value}"). The
 * editor turns their values into Tailwind classes, per breakpoint.
 */
final class ControlsBuilder {

	public const TABS = array( 'content', 'style', 'advanced' );

	public const TYPES = array( 'text', 'textarea', 'richtext', 'number', 'select', 'toggle', 'color', 'link', 'image', 'spacing', 'classes', 'css_id', 'repeater', 'html', 'length', 'typography', 'background', 'border', 'shadow', 'icon', 'gallery', 'menu', 'datetime' );

	// Types that can have a Hover twin (Normal / Hover switch in the editor).
	public const HOVER_TYPES = array( 'color', 'select', 'background', 'border', 'shadow', 'typography', 'length' );

	// Field types allowed inside a repeater item (content only, no classes).
	public const REPEATER_FIELD_TYPES = array( 'text', 'textarea', 'richtext', 'number', 'select', 'toggle', 'link', 'image', 'icon' );

	private const ID_PATTERN     = '/^_?[a-z][a-z0-9_]{0,40}$/';
	private const TARGET_PATTERN = '/^[a-z][a-z0-9_-]{0,30}$/';

	/**
	 * Current tab.
	 *
	 * @var string
	 */
	private string $tab = 'content';

	/**
	 * Current section id.
	 *
	 * @var string
	 */
	private string $section = '';

	/**
	 * Sections in order.
	 *
	 * @var array<int, array{id: string, tab: string, label: string}>
	 */
	private array $sections = array();

	/**
	 * Controls keyed by id.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $controls = array();

	/**
	 * Switch to a tab.
	 *
	 * @param string $tab content|style|advanced.
	 * @return $this
	 * @throws InvalidArgumentException For an unknown tab.
	 */
	public function tab( string $tab ): self {
		if ( ! in_array( $tab, self::TABS, true ) ) {
			throw new InvalidArgumentException( 'Unknown tab: ' . esc_html( $tab ) );
		}

		$this->tab = $tab;

		return $this;
	}

	/**
	 * Start a section in the current tab.
	 *
	 * @param string $id    Section id.
	 * @param string $label Translated label.
	 * @return $this
	 */
	public function section( string $id, string $label ): self {
		$this->section    = $this->tab . '.' . sanitize_key( $id );
		$this->sections[] = array(
			'id'    => $this->section,
			'tab'   => $this->tab,
			'label' => $label,
		);

		return $this;
	}

	/**
	 * Add a control to the current section.
	 *
	 * Supported args: default, options (value => label), responsive (bool),
	 * classes (pattern with {value}), class_map (value => classes), target
	 * (inner element name, printed with {{@class:name}}), property (spacing: p|m),
	 * prefix (classes: bool), fields and max_items (repeater), min, max, step,
	 * placeholder, max_length, inline (bool: editable by double-click on the canvas),
	 * hover (bool: adds a Hover twin for colors, background, border, shadow…),
	 * units (length: allowed units), dynamic (bool: accepts dynamic tags; set
	 * automatically for content fields of the types TagResolver supports).
	 *
	 * @param string               $id    Setting key (unique in the widget).
	 * @param string               $type  One of self::TYPES.
	 * @param string               $label Translated label.
	 * @param array<string, mixed> $args  Extra arguments.
	 * @return $this
	 * @throws InvalidArgumentException For an unknown type, a duplicate id or a missing section.
	 */
	public function control( string $id, string $type, string $label, array $args = array() ): self {
		if ( ! in_array( $type, self::TYPES, true ) ) {
			throw new InvalidArgumentException( 'Unknown control type: ' . esc_html( $type ) );
		}

		if ( isset( $this->controls[ $id ] ) || 1 !== preg_match( self::ID_PATTERN, $id ) ) {
			throw new InvalidArgumentException( 'Invalid or duplicate control id: ' . esc_html( $id ) );
		}

		if ( '' === $this->section ) {
			throw new InvalidArgumentException( 'Call section() before control().' );
		}

		if ( isset( $args['target'] ) && 1 !== preg_match( self::TARGET_PATTERN, (string) $args['target'] ) ) {
			throw new InvalidArgumentException( 'Invalid target name: ' . esc_html( (string) $args['target'] ) );
		}

		if ( 'repeater' === $type ) {
			$args['fields']    = $this->repeater_fields( (array) ( $args['fields'] ?? array() ) );
			$args['max_items'] = max( 1, min( 100, (int) ( $args['max_items'] ?? 50 ) ) );
			$args['default']   = $args['default'] ?? array();
		}

		$hover = ! empty( $args['hover'] ) && in_array( $type, self::HOVER_TYPES, true );
		unset( $args['hover'] );

		// Content fields can take dynamic tags. Fields that produce CSS classes
		// cannot: their CSS is compiled once, when the page is saved.
		if ( ! isset( $args['dynamic'] ) ) {
			$args['dynamic'] = 'content' === $this->tab
				&& in_array( $type, TagResolver::control_types(), true )
				&& empty( $args['classes'] ) && empty( $args['class_map'] ) && empty( $args['css_var'] )
				&& empty( $args['responsive'] );
		}

		$this->controls[ $id ] = array_merge(
			array(
				'default'    => null,
				'responsive' => false,
			),
			$args,
			array(
				'id'      => $id,
				'type'    => $type,
				'label'   => $label,
				'tab'     => $this->tab,
				'section' => $this->section,
			)
		);

		// The hover twin: same control, its classes get the "hover:" variant.
		if ( $hover ) {
			$this->controls[ $id ]['has_hover'] = true;
			$this->controls[ $id . '_hover' ]   = array_merge(
				$this->controls[ $id ],
				array(
					'id'         => $id . '_hover',
					'default'    => null,
					'responsive' => false,
					'state'      => 'hover',
					'twin'       => $id,
					'has_hover'  => false,
				)
			);
		}

		return $this;
	}

	/**
	 * Normalize repeater fields: list of { id, type, label, default, options, ... }.
	 *
	 * @param array<int, mixed> $fields Raw fields.
	 * @return array<int, array<string, mixed>>
	 * @throws InvalidArgumentException For an invalid field.
	 */
	private function repeater_fields( array $fields ): array {
		$clean = array();
		$ids   = array();

		foreach ( $fields as $field ) {
			$id   = is_array( $field ) ? (string) ( $field['id'] ?? '' ) : '';
			$type = is_array( $field ) ? (string) ( $field['type'] ?? '' ) : '';

			if ( 1 !== preg_match( self::ID_PATTERN, $id ) || isset( $ids[ $id ] ) || ! in_array( $type, self::REPEATER_FIELD_TYPES, true ) ) {
				throw new InvalidArgumentException( 'Invalid repeater field: ' . esc_html( $id ) );
			}

			$ids[ $id ] = true;
			$clean[]    = array_merge(
				array(
					'default'    => null,
					'responsive' => false,
				),
				$field,
				array( 'label' => (string) ( $field['label'] ?? $id ) )
			);
		}

		if ( array() === $clean ) {
			throw new InvalidArgumentException( 'A repeater needs at least one field.' );
		}

		return $clean;
	}

	/**
	 * All controls keyed by id.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function controls(): array {
		return $this->controls;
	}

	/**
	 * All sections in order.
	 *
	 * @return array<int, array{id: string, tab: string, label: string}>
	 */
	public function sections(): array {
		return $this->sections;
	}
}
