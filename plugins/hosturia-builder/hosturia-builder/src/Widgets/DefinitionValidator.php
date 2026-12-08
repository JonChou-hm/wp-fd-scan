<?php
/**
 * Validates widget definitions (widget.json files and site exports).
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Widgets;

use Hosturia\Builder\Document\ValidationException;
use Hosturia\Builder\Styling\ClassNameValidator;
use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a raw definition into a clean one or throws a ValidationException
 * with a message that is safe to show.
 *
 * Definition format (widget.json):
 * {
 *   "name": "acme-badge", "title": "Badge", "icon": "square", "category": "custom",
 *   "keywords": [], "isContainer": false, "baseClasses": ["tw:inline-block"],
 *   "template": "<span {{@attrs}}>{{ label }}</span>",
 *   "sections": [ { "id": "content", "tab": "content", "label": "Content" } ],
 *   "controls": [ { "id": "label", "type": "text", "label": "Label", "section": "content", "default": "New" } ]
 * }
 *
 * Templates from the dashboard (untrusted) are sanitized with wp_kses.
 * Templates from files are code, written by a developer, and kept as they are.
 */
final class DefinitionValidator {

	public const RESERVED_PREFIX = 'custom-';

	private const MAX_TEMPLATE_BYTES = 20480;
	private const MAX_SECTIONS       = 20;
	private const MAX_CONTROLS       = 60;
	private const MAX_KEYWORDS       = 10;

	private const NAME_PATTERN     = '/^[a-z][a-z0-9-]{1,63}$/';
	private const ID_PATTERN       = '/^[a-z][a-z0-9_]{0,40}$/';
	private const ICON_PATTERN     = '/^[a-z0-9-]{1,32}$/';
	private const TARGET_PATTERN   = '/^[a-z][a-z0-9_-]{0,30}$/';
	private const CLASSES_TEMPLATE = '/^[A-Za-z0-9_\-:\/\[\]#.%(),!{} ]{1,200}$/';

	// Arguments a control may carry; everything else is dropped.
	private const CONTROL_ARGS = array( 'default', 'options', 'responsive', 'classes', 'class_map', 'target', 'property', 'prefix', 'fields', 'max_items', 'min', 'max', 'step', 'placeholder', 'max_length', 'inline', 'hover', 'units', 'css_var', 'css_unit' );

	/**
	 * Constructor.
	 *
	 * @param ClassNameValidator $classes   Class validator.
	 * @param ControlSanitizer   $sanitizer Setting sanitizer (for defaults).
	 * @param TemplateEngine     $engine    Template engine (syntax check).
	 */
	public function __construct(
		private readonly ClassNameValidator $classes,
		private readonly ControlSanitizer $sanitizer,
		private readonly TemplateEngine $engine
	) {}

	/**
	 * Validate a definition.
	 *
	 * @param mixed     $raw         Decoded definition.
	 * @param bool      $trusted     True for developer files, false for other input.
	 * @param bool|null $filter_html Pass the template through kses (default: when not trusted).
	 * @return array<string, mixed>
	 * @throws ValidationException When the definition is invalid.
	 */
	public function validate( mixed $raw, bool $trusted, ?bool $filter_html = null ): array {
		$filter_html ??= ! $trusted;

		if ( ! is_array( $raw ) ) {
			$this->fail( __( 'The widget definition is not valid.', 'hosturia-builder' ) );
		}

		$name = (string) ( $raw['name'] ?? '' );
		if ( 1 !== preg_match( self::NAME_PATTERN, $name ) || ( ! $trusted && ! str_starts_with( $name, self::RESERVED_PREFIX ) ) ) {
			$this->fail( __( 'The widget name must use lowercase letters, digits and dashes.', 'hosturia-builder' ) );
		}

		$title = mb_substr( sanitize_text_field( (string) ( $raw['title'] ?? '' ) ), 0, 80 );
		if ( '' === $title ) {
			$this->fail( __( 'The widget needs a title.', 'hosturia-builder' ) );
		}

		$sections = $this->sections( $raw['sections'] ?? array() );

		return array(
			'name'        => $name,
			'title'       => $title,
			'icon'        => 1 === preg_match( self::ICON_PATTERN, (string) ( $raw['icon'] ?? '' ) ) ? (string) $raw['icon'] : 'square',
			'category'    => sanitize_key( (string) ( $raw['category'] ?? 'custom' ) ) ?: 'custom', // phpcs:ignore Universal.Operators.DisallowShortTernary.Found
			'keywords'    => $this->keywords( $raw['keywords'] ?? array() ),
			'isContainer' => ! empty( $raw['isContainer'] ),
			'baseClasses' => $this->classes->filter( $raw['baseClasses'] ?? array() ),
			'template'    => $this->template( (string) ( $raw['template'] ?? '' ), ! $filter_html ),
			'sections'    => $sections,
			'controls'    => $this->controls( $raw['controls'] ?? array(), array_column( $sections, 'id' ) ),
		);
	}

	/**
	 * Throw a validation error.
	 *
	 * @param string $message Translated message.
	 * @throws ValidationException Always.
	 */
	private function fail( string $message ): never {
		throw new ValidationException( esc_html( $message ) );
	}

	/**
	 * Keywords: up to ten short strings.
	 *
	 * @param mixed $keywords Raw keywords.
	 * @return string[]
	 */
	private function keywords( mixed $keywords ): array {
		$clean = array();
		foreach ( is_array( $keywords ) ? $keywords : array() as $keyword ) {
			$keyword = mb_substr( sanitize_text_field( is_scalar( $keyword ) ? (string) $keyword : '' ), 0, 40 );
			if ( '' !== $keyword ) {
				$clean[] = $keyword;
			}
		}

		return array_slice( array_values( array_unique( $clean ) ), 0, self::MAX_KEYWORDS );
	}

	/**
	 * Template: size limit, {{@attrs}} required, balanced blocks, kses for dashboard input.
	 *
	 * @param string $template Template.
	 * @param bool   $trusted  Developer file.
	 */
	private function template( string $template, bool $trusted ): string {
		if ( '' === trim( $template ) || strlen( $template ) > self::MAX_TEMPLATE_BYTES ) {
			$this->fail( __( 'The widget template is empty or too large.', 'hosturia-builder' ) );
		}

		if ( ! $trusted ) {
			// kses would drop {{@attrs}} (not an attribute), so protect it as a data attribute.
			$template = str_replace( '{{@attrs}}', 'data-hb-attrs="1"', $template );
			$template = wp_kses( $template, $this->allowed_html() );
			$template = str_replace( 'data-hb-attrs="1"', '{{@attrs}}', $template );
			$this->safe_tags( $template );
		}

		if ( ! str_contains( $template, '{{@attrs}}' ) ) {
			$this->fail( __( 'The widget template must print {{@attrs}} on its main element.', 'hosturia-builder' ) );
		}

		try {
			$this->engine->parse( $template );
		} catch ( InvalidArgumentException $e ) {
			$this->fail( $e->getMessage() );
		}

		return $template;
	}

	/**
	 * Template tags in dashboard or imported templates must be plain tags.
	 *
	 * The kses filter checks the HTML before the tags are replaced. A tag that holds
	 * quotes or angle brackets, or that starts inside an attribute and ends
	 * in the text, would turn checked text back into markup once removed;
	 * a placeholder in a link or source without the url filter could print
	 * a javascript: address. Both are refused.
	 *
	 * @param string $template Template after kses.
	 */
	private function safe_tags( string $template ): void {
		$plain = '/\{\{\s*(?:else|[#\/@]?[A-Za-z0-9_.:\-]+(?:\s+[A-Za-z0-9_.\-]+)?(?:\s*\|\s*[a-z]+)?)\s*\}\}/';

		if ( str_contains( (string) preg_replace( $plain, '', $template ), '{{' ) || str_contains( (string) preg_replace( $plain, '', $template ), '}}' ) ) {
			$this->fail( __( 'The widget template has a placeholder that is not allowed. Use {{ name }}, {{ name | filter }}, {{#if name}}, {{#each name}} or {{@class:part}}.', 'hosturia-builder' ) );
		}

		preg_match_all( '/\s(href|src|srcset|action|formaction|poster|xlink:href|style)\s*=\s*("[^"]*"|\'[^\']*\')/i', $template, $attributes, PREG_SET_ORDER );
		foreach ( $attributes as $attribute ) {
			preg_match_all( '/\{\{([^}]*)\}\}/', $attribute[2], $tags );
			foreach ( $tags[1] as $tag ) {
				$tag = trim( $tag );
				if ( '' === $tag || str_starts_with( $tag, '#' ) || str_starts_with( $tag, '/' ) || 'else' === $tag ) {
					continue;
				}
				if ( 'style' === strtolower( $attribute[1] ) || 1 !== preg_match( '/\|\s*url$/', $tag ) ) {
					$this->fail( __( 'Placeholders in links and image sources need the url filter ({{ link.url | url }}); placeholders in style attributes are not allowed.', 'hosturia-builder' ) );
				}
			}
		}
	}

	/**
	 * Tags allowed in dashboard templates: post HTML plus basic inline SVG.
	 *
	 * @return array<string, array<string, bool>>
	 */
	private function allowed_html(): array {
		$svg = array(
			'class'           => true,
			'viewbox'         => true,
			'fill'            => true,
			'stroke'          => true,
			'stroke-width'    => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
			'width'           => true,
			'height'          => true,
			'aria-hidden'     => true,
			'role'            => true,
			'd'               => true,
			'cx'              => true,
			'cy'              => true,
			'r'               => true,
			'x'               => true,
			'y'               => true,
			'points'          => true,
		);

		return array_merge(
			wp_kses_allowed_html( 'post' ),
			array(
				'svg'      => $svg,
				'path'     => $svg,
				'circle'   => $svg,
				'rect'     => $svg,
				'polyline' => $svg,
				'g'        => $svg,
			)
		);
	}

	/**
	 * Sections: id, tab, label.
	 *
	 * @param mixed $sections Raw sections.
	 * @return array<int, array{id: string, tab: string, label: string}>
	 */
	private function sections( mixed $sections ): array {
		$clean = array();
		$ids   = array();

		foreach ( array_slice( is_array( $sections ) ? $sections : array(), 0, self::MAX_SECTIONS ) as $section ) {
			$id  = sanitize_key( (string) ( $section['id'] ?? '' ) );
			$tab = (string) ( $section['tab'] ?? '' );

			if ( '' === $id || isset( $ids[ $id ] ) || ! in_array( $tab, ControlsBuilder::TABS, true ) || 'advanced' === $tab ) {
				$this->fail( __( 'A section has a missing or duplicate id, or an unknown tab.', 'hosturia-builder' ) );
			}

			$ids[ $id ] = true;
			$clean[]    = array(
				'id'    => $id,
				'tab'   => $tab,
				'label' => mb_substr( sanitize_text_field( (string) ( $section['label'] ?? $id ) ), 0, 60 ),
			);
		}

		return $clean;
	}

	/**
	 * Controls: known types, known sections, safe class patterns, sanitized defaults.
	 *
	 * @param mixed    $controls    Raw controls.
	 * @param string[] $section_ids Valid section ids.
	 * @return array<int, array<string, mixed>>
	 */
	private function controls( mixed $controls, array $section_ids ): array {
		$clean = array();
		$ids   = array();

		foreach ( array_slice( is_array( $controls ) ? $controls : array(), 0, self::MAX_CONTROLS ) as $control ) {
			$control = is_array( $control ) ? $control : array();
			$id      = (string) ( $control['id'] ?? '' );

			if ( 1 !== preg_match( self::ID_PATTERN, $id ) || isset( $ids[ $id ] ) ) {
				/* translators: %s: control id. */
				$this->fail( sprintf( __( 'Invalid or duplicate setting id "%s".', 'hosturia-builder' ), sanitize_key( $id ) ) );
			}
			if ( ! in_array( (string) ( $control['section'] ?? '' ), $section_ids, true ) ) {
				/* translators: %s: control id. */
				$this->fail( sprintf( __( 'The setting "%s" points to an unknown section.', 'hosturia-builder' ), $id ) );
			}

			$ids[ $id ] = true;
			$clean[]    = $this->control( $control, ControlsBuilder::TYPES ) + array( 'section' => (string) $control['section'] );
		}

		return $clean;
	}

	/**
	 * One control (also used for repeater fields).
	 *
	 * @param array<string, mixed> $control Raw control.
	 * @param string[]             $types   Allowed types.
	 * @return array<string, mixed>
	 */
	private function control( array $control, array $types ): array {
		$id   = (string) ( $control['id'] ?? '' );
		$type = (string) ( $control['type'] ?? '' );

		if ( 1 !== preg_match( self::ID_PATTERN, $id ) || ! in_array( $type, $types, true ) ) {
			/* translators: %s: control id. */
			$this->fail( sprintf( __( 'The setting "%s" has an unknown type.', 'hosturia-builder' ), sanitize_key( $id ) ) );
		}

		$clean = array(
			'id'    => $id,
			'type'  => $type,
			'label' => mb_substr( sanitize_text_field( (string) ( $control['label'] ?? $id ) ), 0, 60 ),
		);

		foreach ( self::CONTROL_ARGS as $arg ) {
			if ( array_key_exists( $arg, $control ) ) {
				$clean[ $arg ] = $control[ $arg ];
			}
		}

		$clean = $this->clean_args( $clean );

		if ( 'repeater' === $type ) {
			$fields = array();
			foreach ( (array) ( $clean['fields'] ?? array() ) as $field ) {
				$fields[] = array_merge(
					array( 'default' => null ),
					$this->control( is_array( $field ) ? $field : array(), ControlsBuilder::REPEATER_FIELD_TYPES ),
					array( 'responsive' => false )
				);
			}
			$clean['fields'] = $fields;
		}

		if ( array_key_exists( 'default', $clean ) ) {
			$clean['default'] = $this->sanitizer->sanitize( $clean + array( 'fields' => array() ), $clean['default'] );
		}

		return $clean;
	}

	/**
	 * Sanitize the optional arguments of a control.
	 *
	 * @param array<string, mixed> $control Control with raw args.
	 * @return array<string, mixed>
	 */
	private function clean_args( array $control ): array {
		if ( isset( $control['options'] ) ) {
			$options = array();
			foreach ( (array) $control['options'] as $value => $label ) {
				$options[ sanitize_text_field( (string) $value ) ] = sanitize_text_field( is_scalar( $label ) ? (string) $label : '' );
			}
			$control['options'] = $options;
		}

		if ( isset( $control['classes'] ) && 1 !== preg_match( self::CLASSES_TEMPLATE, (string) $control['classes'] ) ) {
			unset( $control['classes'] );
		}

		if ( isset( $control['class_map'] ) ) {
			$map = array();
			foreach ( (array) $control['class_map'] as $value => $classes ) {
				$list = $this->classes->filter( preg_split( '/\s+/', is_string( $classes ) ? $classes : '', -1, PREG_SPLIT_NO_EMPTY ) );
				$map[ sanitize_text_field( (string) $value ) ] = implode( ' ', $list );
			}
			$control['class_map'] = $map;
		}

		if ( isset( $control['css_var'] ) && 1 !== preg_match( '/^--hb-[a-z0-9-]{1,30}$/', (string) $control['css_var'] ) ) {
			unset( $control['css_var'] );
		}

		if ( isset( $control['css_unit'] ) && ! in_array( $control['css_unit'], array( 'px', '%', 'rem', 'em', 's', 'ms', 'deg', 'vh' ), true ) ) {
			unset( $control['css_unit'] );
		}

		if ( isset( $control['target'] ) && 1 !== preg_match( self::TARGET_PATTERN, (string) $control['target'] ) ) {
			unset( $control['target'] );
		}

		if ( isset( $control['property'] ) && ! in_array( $control['property'], array( 'p', 'm' ), true ) ) {
			$control['property'] = 'p';
		}

		foreach ( array( 'responsive', 'prefix', 'inline', 'hover' ) as $flag ) {
			if ( isset( $control[ $flag ] ) ) {
				$control[ $flag ] = (bool) $control[ $flag ];
			}
		}

		foreach ( array( 'min', 'max', 'step' ) as $number ) {
			if ( isset( $control[ $number ] ) ) {
				$control[ $number ] = is_numeric( $control[ $number ] ) ? $control[ $number ] + 0 : null;
			}
		}

		foreach ( array( 'max_items', 'max_length' ) as $integer ) {
			if ( isset( $control[ $integer ] ) ) {
				$control[ $integer ] = absint( $control[ $integer ] );
			}
		}

		if ( isset( $control['placeholder'] ) ) {
			$control['placeholder'] = sanitize_text_field( (string) $control['placeholder'] );
		}

		return $control;
	}
}
