<?php
/**
 * Validation of the "_dynamic" setting.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Dynamic;

defined( 'ABSPATH' ) || exit;

/**
 * A node stores its dynamic fields in settings._dynamic:
 *
 *   { control_id: { tag, before, after, fallback, options: { key: value } } }
 *
 * Only controls marked "dynamic" may have an entry. Tags are kept even when
 * nothing provides them right now (for example the ACF tags while ACF is
 * inactive): rendering then uses the static value, and the dynamic value
 * comes back when the provider is active again.
 */
final class DynamicSettings {

	public const KEY = '_dynamic';

	private const TAG_PATTERN    = '/^[a-z][a-z0-9_]{1,40}$/';
	private const OPTION_PATTERN = '/^[a-z][a-z0-9_]{0,29}$/';
	private const MAX_TEXT       = 200;
	private const MAX_OPTIONS    = 10;

	/**
	 * Clean a raw _dynamic map.
	 *
	 * @param array<string, array<string, mixed>> $controls Widget controls.
	 * @param mixed                               $raw      Raw value.
	 * @return array<string, array<string, mixed>>
	 */
	public static function sanitize( array $controls, mixed $raw ): array {
		$clean = array();

		foreach ( is_array( $raw ) ? $raw : array() as $control_id => $entry ) {
			if ( ! is_string( $control_id ) || empty( $controls[ $control_id ]['dynamic'] ) || ! is_array( $entry ) ) {
				continue;
			}

			$tag = (string) ( $entry['tag'] ?? '' );
			if ( 1 !== preg_match( self::TAG_PATTERN, $tag ) ) {
				continue;
			}

			$clean[ $control_id ] = array(
				'tag'      => $tag,
				'before'   => self::spaced( $entry['before'] ?? '' ),
				'after'    => self::spaced( $entry['after'] ?? '' ),
				'fallback' => self::text( $entry['fallback'] ?? '' ),
				/**
				 * Filter a dynamic tag's options when a document is saved or
				 * imported (the current user is the one saving).
				 *
				 * @param array<string, string> $options Clean options.
				 * @param string                $tag     Tag id.
				 */
				'options'  => (array) apply_filters( 'hosturia_builder/dynamic/tag_options', self::options( $entry['options'] ?? array() ), $tag ),
			);
		}//end foreach

		return $clean;
	}

	/**
	 * Clean option values: short keys, short plain-text values.
	 *
	 * @param mixed $raw Raw options.
	 * @return array<string, string>
	 */
	private static function options( mixed $raw ): array {
		$clean = array();

		foreach ( is_array( $raw ) ? $raw : array() as $key => $value ) {
			if ( count( $clean ) >= self::MAX_OPTIONS || ! is_string( $key ) || 1 !== preg_match( self::OPTION_PATTERN, $key ) || ! is_scalar( $value ) ) {
				continue;
			}
			$clean[ $key ] = self::spaced( $value );
		}

		return $clean;
	}

	/**
	 * Plain text that keeps one space at either end ("Posted on " + date).
	 *
	 * @param mixed $value Raw value.
	 */
	private static function spaced( mixed $value ): string {
		$raw  = is_scalar( $value ) ? (string) $value : '';
		$text = self::text( $raw );
		if ( '' === $text ) {
			return '';
		}

		return ( 1 === preg_match( '/^\s/u', $raw ) ? ' ' : '' ) . $text . ( 1 === preg_match( '/\s$/u', $raw ) ? ' ' : '' );
	}

	/**
	 * Plain text, length limited.
	 *
	 * @param mixed $value Raw value.
	 */
	private static function text( mixed $value ): string {
		return is_scalar( $value ) ? mb_substr( sanitize_text_field( (string) $value ), 0, self::MAX_TEXT ) : '';
	}
}
