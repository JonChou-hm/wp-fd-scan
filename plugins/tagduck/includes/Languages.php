<?php
/**
 * Output languages offered by TagDuck (`GET /me` `languages`).
 *
 * @package TagDuck
 */

namespace TagDuck;

defined( 'ABSPATH' ) || exit;

/**
 * The list is never hard-coded: it is stored from the last successful
 * `/me` (option `tagduck_languages`, autoload no) and read from there.
 */
final class Languages {

	public const FALLBACK = 'en';

	/**
	 * Stores the list from a `/me` response. A missing or malformed value
	 * leaves the previously stored list untouched (the API may omit it).
	 *
	 * @param mixed $raw `languages` value of the `/me` body.
	 * @return void
	 */
	public static function store( $raw ): void {
		$list = self::parse( $raw );
		if ( array() === $list ) {
			return;
		}
		update_option( Options::LANGUAGES, $list, false );
	}

	/**
	 * Tolerant parser: keeps entries with a usable code, label falls back to the code.
	 *
	 * @param mixed $raw Raw value.
	 * @return list<array{code:string,label:string}>
	 */
	public static function parse( $raw ): array {
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$list = array();
		$seen = array();
		foreach ( $raw as $item ) {
			if ( ! is_array( $item ) || ! isset( $item['code'] ) || ! is_string( $item['code'] ) ) {
				continue;
			}
			$code = strtolower( trim( sanitize_text_field( $item['code'] ) ) );
			if ( 1 !== preg_match( '/^[a-z0-9_-]{1,20}$/', $code ) || isset( $seen[ $code ] ) ) {
				continue;
			}
			$label         = ( isset( $item['label'] ) && is_string( $item['label'] ) ) ? trim( sanitize_text_field( $item['label'] ) ) : '';
			$seen[ $code ] = true;
			$list[]        = array(
				'code'  => $code,
				'label' => '' !== $label ? $label : $code,
			);
		}

		return $list;
	}

	/**
	 * Stored list (empty before the first successful connection test).
	 *
	 * @return list<array{code:string,label:string}>
	 */
	public static function stored(): array {
		return self::parse( get_option( Options::LANGUAGES, array() ) );
	}

	/**
	 * Codes of the stored list.
	 *
	 * @return list<string>
	 */
	public static function codes(): array {
		return array_map( static fn( array $item ): string => $item['code'], self::stored() );
	}

	/**
	 * Whether a stored list exists.
	 *
	 * @return bool
	 */
	public static function has_list(): bool {
		return array() !== self::stored();
	}

	/**
	 * Whether a language may be saved: in the stored list, or (before any
	 * list exists) English.
	 *
	 * @param string $code Language code.
	 * @return bool
	 */
	public static function is_valid( string $code ): bool {
		if ( '' === $code ) {
			return false;
		}
		return self::has_list() ? in_array( $code, self::codes(), true ) : self::FALLBACK === $code;
	}

	/**
	 * Default language: the site locale's language if it is in the list, else English.
	 *
	 * @return string
	 */
	public static function default_code(): string {
		$locale = strtolower( (string) get_locale() );
		$lang   = (string) preg_split( '/[_-]/', $locale )[0];
		if ( '' !== $lang && in_array( $lang, self::codes(), true ) ) {
			return $lang;
		}

		return self::FALLBACK;
	}

	/**
	 * Options for the dropdown: code => label. Before the first successful
	 * connection test only English and the saved value are offered.
	 *
	 * @param string $saved Currently saved language.
	 * @return array<string,string>
	 */
	public static function choices( string $saved ): array {
		$choices = array();
		foreach ( self::stored() as $item ) {
			$choices[ $item['code'] ] = $item['label'];
		}
		if ( array() === $choices ) {
			$choices[ self::FALLBACK ] = __( 'English', 'tagduck' );
			if ( '' !== $saved && self::FALLBACK !== $saved ) {
				$choices[ $saved ] = $saved;
			}
		}

		return $choices;
	}
}
