<?php
/**
 * Resolves dynamic fields at render time.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Dynamic;

use Hosturia\Builder\Contracts\DynamicTagInterface;
use Hosturia\Builder\Widgets\ControlSanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * Replaces a node's dynamic fields with live values. Values are never stored:
 * they are read from the current query every time the node renders, then
 * sanitized exactly like a value typed in the editor (the widget template
 * escapes them again on output).
 *
 * When a tag is missing (its add-on is off), gives no value, or does not fit
 * the field, the fallback text or the field's normal value is used.
 */
final class TagResolver {

	/**
	 * Tag types each control type accepts.
	 */
	private const ACCEPTS = array(
		'text'     => array( DynamicTagInterface::TYPE_TEXT, DynamicTagInterface::TYPE_NUMBER ),
		'textarea' => array( DynamicTagInterface::TYPE_TEXT, DynamicTagInterface::TYPE_NUMBER ),
		'richtext' => array( DynamicTagInterface::TYPE_TEXT, DynamicTagInterface::TYPE_HTML, DynamicTagInterface::TYPE_NUMBER ),
		'number'   => array( DynamicTagInterface::TYPE_NUMBER ),
		'link'     => array( DynamicTagInterface::TYPE_URL ),
		'image'    => array( DynamicTagInterface::TYPE_IMAGE ),
	);

	/**
	 * Constructor.
	 *
	 * @param DynamicTagRegistry $tags      Tags.
	 * @param ControlSanitizer   $sanitizer Control sanitizer.
	 */
	public function __construct(
		private readonly DynamicTagRegistry $tags,
		private readonly ControlSanitizer $sanitizer
	) {}

	/**
	 * Control types that can take a dynamic value.
	 *
	 * @return string[]
	 */
	public static function control_types(): array {
		return array_keys( self::ACCEPTS );
	}

	/**
	 * Settings with every dynamic field replaced by its value.
	 *
	 * @param array<string, array<string, mixed>> $controls Widget controls.
	 * @param array<string, mixed>                $settings Node settings (with _dynamic).
	 * @return array<string, mixed> Settings without _dynamic.
	 */
	public function apply( array $controls, array $settings ): array {
		$map = (array) ( $settings[ DynamicSettings::KEY ] ?? array() );
		unset( $settings[ DynamicSettings::KEY ] );

		foreach ( $map as $control_id => $entry ) {
			if ( ! isset( $controls[ $control_id ] ) || empty( $controls[ $control_id ]['dynamic'] ) || ! is_array( $entry ) ) {
				continue;
			}

			$value = $this->value( $controls[ $control_id ], $entry, $settings[ $control_id ] ?? null );
			if ( null !== $value ) {
				$settings[ $control_id ] = $value;
			}
		}

		return $settings;
	}

	/**
	 * The final value of one dynamic field, or null to keep the static value.
	 *
	 * @param array<string, mixed> $control Control definition.
	 * @param array<string, mixed> $entry   Dynamic entry { tag, before, after, fallback, options }.
	 * @param mixed                $current The field's static value.
	 * @return mixed
	 */
	public function value( array $control, array $entry, mixed $current ): mixed {
		$tag  = $this->tags->get( (string) ( $entry['tag'] ?? '' ) );
		$type = (string) ( $control['type'] ?? '' );

		if ( null === $tag || ! in_array( $tag->type(), self::ACCEPTS[ $type ] ?? array(), true ) ) {
			return null;
		}

		$raw = $tag->resolve( array_map( 'strval', (array) ( $entry['options'] ?? array() ) ) );

		$value = match ( $type ) {
			'link'   => $this->link( $raw, $current ),
			'image'  => is_array( $raw ) && ! empty( $raw['url'] ) ? $raw : null,
			'number' => is_numeric( $raw ) ? $raw + 0 : null,
			default  => $this->text( $raw, $entry, DynamicTagInterface::TYPE_HTML === $tag->type() && 'richtext' === $type ),
		};

		return null === $value ? null : $this->sanitizer->sanitize( $control, $value );
	}

	/**
	 * Text with before/after, or the fallback when empty.
	 *
	 * @param mixed                $raw   Tag value.
	 * @param array<string, mixed> $entry Entry.
	 * @param bool                 $html  Whether the value is HTML (rich text fields only).
	 */
	private function text( mixed $raw, array $entry, bool $html ): ?string {
		$value = is_scalar( $raw ) ? trim( (string) $raw ) : '';

		if ( '' === $value ) {
			$fallback = (string) ( $entry['fallback'] ?? '' );
			return '' === $fallback ? null : $fallback;
		}

		return (string) ( $entry['before'] ?? '' ) . ( $html ? $value : wp_strip_all_tags( $value ) ) . (string) ( $entry['after'] ?? '' );
	}

	/**
	 * Link value: the URL from the tag, the "new tab" choice from the field.
	 *
	 * @param mixed $raw     Tag value.
	 * @param mixed $current Static link value.
	 * @return array{url: string, new_tab: bool}|null
	 */
	private function link( mixed $raw, mixed $current ): ?array {
		$url = is_string( $raw ) ? trim( $raw ) : '';

		return '' === $url ? null : array(
			'url'     => $url,
			'new_tab' => is_array( $current ) && ! empty( $current['new_tab'] ),
		);
	}
}
