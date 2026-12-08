<?php
/**
 * User-facing settings (`tagduck_settings` option).
 *
 * @package TagDuck
 */

namespace TagDuck;

defined( 'ABSPATH' ) || exit;

/**
 * Accessor and sanitizer for the settings array.
 */
final class Settings {

	public const GROUP = 'tagduck_settings_group';

	public const MAX_KEYWORDS      = 10;
	public const MAX_KEYWORD_CHARS = 50;
	public const MAX_ACCESS_USERS  = 200;

	/** File-name builder limits (the same as the Import screen: 9 text parts + the generated one = 10 tokens). */
	public const MAX_FILENAME_FIELDS = 9;
	public const MAX_FILENAME_CHARS  = 50;

	/**
	 * Defaults.
	 *
	 * @return array{write_caption:bool,write_keywords:bool,context:string,keywords:list<string>,language:string,access_roles:list<string>,access_users:list<int>,default_location:array{skip:bool,lat:?float,lng:?float,keepOwn:bool},default_filename:array{rename:bool,fields:list<string>,lastType:string},woo_context:bool}
	 */
	public static function defaults(): array {
		return array(
			'write_caption'    => false,
			'write_keywords'   => true,
			'context'          => '',
			'keywords'         => array(),
			'language'         => Languages::default_code(),
			'access_roles'     => array( 'administrator', 'editor' ),
			'access_users'     => array(),
			'default_location' => self::no_location(),
			'default_filename' => self::standard_filename(),
			'woo_context'      => true,
		);
	}

	/**
	 * The built-in file-name default: rename, no text parts, the AI name last.
	 *
	 * @return array{rename:bool,fields:list<string>,lastType:string}
	 */
	public static function standard_filename(): array {
		return array(
			'rename'   => true,
			'fields'   => array(),
			'lastType' => 'ai',
		);
	}

	/**
	 * Site default file-name builder for new imports (what Import pre-fills when the person has no last used
	 * template). Anything stored that is not valid reads as the built-in default.
	 *
	 * @return array{rename:bool,fields:list<string>,lastType:string}
	 */
	public static function default_filename(): array {
		$stored = get_option( Options::SETTINGS, array() );
		$raw    = is_array( $stored ) && isset( $stored['default_filename'] ) && is_array( $stored['default_filename'] ) ? $stored['default_filename'] : array();
		$parsed = self::parse_filename( $raw );

		return null === $parsed ? self::standard_filename() : $parsed;
	}

	/**
	 * Validates a file-name builder: at most 9 text parts of at most 50 characters (empty parts are dropped),
	 * the last part is the AI name (`ai`) or a number (`seq`).
	 *
	 * @param array<mixed> $raw Raw value (`rename`, `fields`, `lastType`).
	 * @return array{rename:bool,fields:list<string>,lastType:string}|null Null when it cannot be used.
	 */
	public static function parse_filename( array $raw ): ?array {
		$last = $raw['lastType'] ?? 'ai';
		if ( ! in_array( $last, array( 'ai', 'seq' ), true ) || ! is_array( $raw['fields'] ?? array() ) ) {
			return null;
		}
		$fields = array();
		foreach ( $raw['fields'] ?? array() as $field ) {
			if ( ! is_string( $field ) ) {
				return null;
			}
			$field = trim( sanitize_text_field( $field ) );
			if ( '' === $field ) {
				continue;
			}
			if ( mb_strlen( $field ) > self::MAX_FILENAME_CHARS ) {
				return null;
			}
			$fields[] = $field;
		}
		if ( count( $fields ) > self::MAX_FILENAME_FIELDS ) {
			return null;
		}

		return array(
			'rename'   => array_key_exists( 'rename', $raw ) ? ! empty( $raw['rename'] ) : true,
			'fields'   => $fields,
			'lastType' => $last,
		);
	}

	/**
	 * The "no site default" location: nothing placed, nothing skipped.
	 *
	 * @return array{skip:bool,lat:?float,lng:?float,keepOwn:bool}
	 */
	public static function no_location(): array {
		return array(
			'skip'    => false,
			'lat'     => null,
			'lng'     => null,
			'keepOwn' => false,
		);
	}

	/**
	 * Site default location for new imports (what Import pre-fills when the person has no last used location).
	 * Anything stored that is not valid reads as "no default".
	 *
	 * @return array{skip:bool,lat:?float,lng:?float,keepOwn:bool}
	 */
	public static function default_location(): array {
		$stored = get_option( Options::SETTINGS, array() );
		$raw    = is_array( $stored ) && isset( $stored['default_location'] ) && is_array( $stored['default_location'] ) ? $stored['default_location'] : array();
		$parsed = self::parse_location( $raw );

		return null === $parsed ? self::no_location() : $parsed;
	}

	/**
	 * Validates a location: both coordinates or neither, latitude -90..90, longitude -180..180 (rounded to 6
	 * decimals). "Skip" clears the coordinates and "keep original" (a skipped location keeps nothing).
	 *
	 * @param array<mixed> $raw Raw location (`skip`, `lat`, `lng`, `keepOwn`).
	 * @return array{skip:bool,lat:?float,lng:?float,keepOwn:bool}|null Null when the coordinates are invalid.
	 */
	public static function parse_location( array $raw ): ?array {
		$skip = ! empty( $raw['skip'] );
		$keep = ! empty( $raw['keepOwn'] );
		if ( $skip ) {
			return array(
				'skip'    => true,
				'lat'     => null,
				'lng'     => null,
				'keepOwn' => false,
			);
		}
		$lat = self::coordinate( $raw['lat'] ?? null );
		$lng = self::coordinate( $raw['lng'] ?? null );
		if ( false === $lat || false === $lng || ( null === $lat ) !== ( null === $lng ) ) {
			return null;
		}
		if ( null !== $lat && ( abs( $lat ) > 90 || abs( (float) $lng ) > 180 ) ) {
			return null;
		}

		return array(
			'skip'    => false,
			'lat'     => $lat,
			'lng'     => $lng,
			'keepOwn' => $keep,
		);
	}

	/**
	 * One coordinate: null when empty, false when not a number.
	 *
	 * @param mixed $value Raw value.
	 * @return float|null|false
	 */
	private static function coordinate( $value ) {
		if ( null === $value || ( is_string( $value ) && '' === trim( $value ) ) ) {
			return null;
		}
		if ( is_string( $value ) ) {
			$value = str_replace( ',', '.', trim( $value ) );
		}

		return ( is_int( $value ) || is_float( $value ) || is_string( $value ) ) && is_numeric( $value ) ? round( (float) $value, 6 ) : false;
	}

	/**
	 * Current settings merged over defaults.
	 *
	 * @return array{write_caption:bool,write_keywords:bool,context:string,keywords:list<string>,language:string,access_roles:list<string>,access_users:list<int>,default_location:array{skip:bool,lat:?float,lng:?float,keepOwn:bool},default_filename:array{rename:bool,fields:list<string>,lastType:string},woo_context:bool}
	 */
	public static function get(): array {
		$stored   = get_option( Options::SETTINGS, array() );
		$stored   = is_array( $stored ) ? $stored : array();
		$defaults = self::defaults();

		$language = ( isset( $stored['language'] ) && is_string( $stored['language'] ) ) ? $stored['language'] : '';
		if ( ! self::language_usable( $language ) ) {
			$language = $defaults['language'];
		}

		return array(
			'write_caption'    => ! empty( $stored['write_caption'] ),
			// Never saved = the default (on); saved from the form = what the checkbox said.
			'write_keywords'   => array_key_exists( 'write_keywords', $stored ) ? ! empty( $stored['write_keywords'] ) : $defaults['write_keywords'],
			'context'          => ( isset( $stored['context'] ) && is_string( $stored['context'] ) ) ? $stored['context'] : $defaults['context'],
			'keywords'         => self::parse_keywords( $stored['keywords'] ?? array() ),
			'language'         => $language,
			'access_roles'     => self::access()['roles'],
			'access_users'     => self::access()['users'],
			'default_location' => self::default_location(),
			'default_filename' => self::default_filename(),
			// Never saved = the default (on); saved from the form = what the checkbox said.
			'woo_context'      => array_key_exists( 'woo_context', $stored ) ? ! empty( $stored['woo_context'] ) : $defaults['woo_context'],
		);
	}

	/**
	 * Who may use TagDuck, as stored. A key that is ABSENT means "never saved":
	 * the defaults apply (Administrator + Editor). A stored empty roles list
	 * means "administrators only".
	 *
	 * @return array{roles:list<string>,users:list<int>}
	 */
	public static function access(): array {
		$stored   = get_option( Options::SETTINGS, array() );
		$stored   = is_array( $stored ) ? $stored : array();
		$defaults = self::defaults();

		$roles = $defaults['access_roles'];
		if ( array_key_exists( 'access_roles', $stored ) ) {
			$roles = array();
			foreach ( is_array( $stored['access_roles'] ) ? $stored['access_roles'] : array() as $role ) {
				if ( is_string( $role ) && '' !== $role ) {
					$roles[] = $role;
				}
			}
		}
		$users = $defaults['access_users'];
		if ( array_key_exists( 'access_users', $stored ) ) {
			$users = array();
			foreach ( is_array( $stored['access_users'] ) ? $stored['access_users'] : array() as $id ) {
				if ( is_int( $id ) && $id > 0 ) {
					$users[] = $id;
				}
			}
		}

		return array(
			'roles' => $roles,
			'users' => $users,
		);
	}

	/**
	 * Whether the caption should be written together with alt + description.
	 *
	 * @return bool
	 */
	public static function write_caption(): bool {
		return self::get()['write_caption'];
	}

	/**
	 * Whether the image keywords are written as "Image keywords" terms when a suggestion is accepted / a photo is added (default on).
	 *
	 * @return bool
	 */
	public static function write_keywords(): bool {
		return self::get()['write_keywords'];
	}

	/**
	 * Settings API sanitize callback.
	 *
	 * @param mixed $input Raw submitted value.
	 * @return array{write_caption:bool,write_keywords:bool,context:string,keywords:list<string>,language:string,access_roles:list<string>,access_users:list<int>,default_location:array{skip:bool,lat:?float,lng:?float,keepOwn:bool},default_filename:array{rename:bool,fields:list<string>,lastType:string},woo_context:bool} `language` is '' while no language has been chosen.
	 */
	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();

		$context = isset( $input['context'] ) && is_string( $input['context'] ) ? trim( sanitize_textarea_field( $input['context'] ) ) : '';
		$limit   = Limits::context();
		if ( mb_strlen( $context ) > $limit ) {
			// Never cut silently: the whole save is refused and the previous settings stay.
			add_settings_error(
				Options::SETTINGS,
				'tagduck_context_too_long',
				sprintf(
					/* translators: %d: maximum number of characters. */
					__( 'The default context is longer than %d characters, so nothing was saved. Shorten it and save again.', 'tagduck' ),
					$limit
				),
				'error'
			);

			$kept             = self::get();
			$stored_before    = get_option( Options::SETTINGS, array() );
			$kept['language'] = ( is_array( $stored_before ) && isset( $stored_before['language'] ) && is_string( $stored_before['language'] ) ) ? $stored_before['language'] : '';

			return $kept;
		}

		// A language is persisted only when the stored list is known AND the user chose one from it.
		// Otherwise the field stays unset (or keeps its earlier value) and the site-locale default applies.
		$stored   = get_option( Options::SETTINGS, array() );
		$previous = ( is_array( $stored ) && isset( $stored['language'] ) && is_string( $stored['language'] ) ) ? $stored['language'] : '';
		$language = isset( $input['language'] ) && is_string( $input['language'] ) ? strtolower( trim( sanitize_text_field( $input['language'] ) ) ) : '';
		if ( ! Languages::has_list() ) {
			$language = $previous;
		} elseif ( ! Languages::is_valid( $language ) ) {
			$language = Languages::is_valid( $previous ) ? $previous : '';
		}

		return array(
			'write_caption'    => ! empty( $input['write_caption'] ),
			'write_keywords'   => ! empty( $input['write_keywords'] ),
			'context'          => $context,
			'keywords'         => self::parse_keywords( $input['keywords'] ?? array() ),
			'language'         => $language,
			'access_roles'     => self::sanitize_roles( $input ),
			'access_users'     => self::sanitize_users( $input ),
			'default_location' => self::sanitize_location( $input ),
			'default_filename' => self::sanitize_filename( $input ),
			'woo_context'      => self::sanitize_woo_context( $input ),
		);
	}

	/**
	 * Site default location from the form. Not submitted → unchanged. Invalid coordinates → the previous
	 * location stays and the person is told (the rest of the form is still saved).
	 *
	 * @param array<mixed> $input Submitted settings.
	 * @return array{skip:bool,lat:?float,lng:?float,keepOwn:bool}
	 */
	private static function sanitize_location( array $input ): array {
		if ( ! isset( $input['default_location'] ) || ! is_array( $input['default_location'] ) ) {
			return self::default_location();
		}
		$parsed = self::parse_location( $input['default_location'] );
		if ( null === $parsed ) {
			add_settings_error(
				Options::SETTINGS,
				'tagduck_location_invalid',
				__( 'The default location was not saved: latitude must be between -90 and 90 and longitude between -180 and 180, and both are needed. The previous location was kept.', 'tagduck' ),
				'error'
			);

			return self::default_location();
		}

		return $parsed;
	}

	/**
	 * Whether product details are sent as context. The field exists only while WooCommerce is active, so a save without
	 * it (WooCommerce off, another settings form) must not switch the choice off: not submitted → unchanged.
	 *
	 * @param array<mixed> $input Submitted settings.
	 * @return bool
	 */
	private static function sanitize_woo_context( array $input ): bool {
		if ( ! array_key_exists( 'woo_context', $input ) ) {
			return self::woo_context();
		}

		return ! empty( $input['woo_context'] );
	}

	/**
	 * Whether product details of WooCommerce products are sent as per-image context (the setting; WooCommerce and the
	 * plan are checked where the context is built).
	 *
	 * @return bool
	 */
	public static function woo_context(): bool {
		return self::get()['woo_context'];
	}

	/**
	 * Site default file-name builder from the form. Not submitted → unchanged. Unusable → the previous one stays
	 * and the person is told (the rest of the form is still saved).
	 *
	 * @param array<mixed> $input Submitted settings.
	 * @return array{rename:bool,fields:list<string>,lastType:string}
	 */
	private static function sanitize_filename( array $input ): array {
		if ( ! isset( $input['default_filename'] ) || ! is_array( $input['default_filename'] ) ) {
			return self::default_filename();
		}
		$parsed = self::parse_filename( $input['default_filename'] );
		if ( null === $parsed ) {
			add_settings_error(
				Options::SETTINGS,
				'tagduck_filename_invalid',
				sprintf(
					/* translators: 1: maximum number of text parts, 2: maximum characters per part. */
					__( 'The default file name was not saved: use at most %1$d text parts of at most %2$d characters. The previous one was kept.', 'tagduck' ),
					self::MAX_FILENAME_FIELDS,
					self::MAX_FILENAME_CHARS
				),
				'error'
			);

			return self::default_filename();
		}

		return $parsed;
	}

	/**
	 * Roles allowed to use TagDuck: only roles of this site that exist and have
	 * upload_files; 'administrator' is never stored (always allowed). A value
	 * that is not a list keeps the previous roles.
	 *
	 * @param array<mixed> $input Submitted settings.
	 * @return list<string>
	 */
	private static function sanitize_roles( array $input ): array {
		if ( ! isset( $input['access_roles'] ) || ! is_array( $input['access_roles'] ) ) {
			return self::access()['roles'];
		}
		$known = wp_roles()->roles;
		$out   = array();
		foreach ( $input['access_roles'] as $role ) {
			if ( ! is_string( $role ) ) {
				continue;
			}
			$role = sanitize_key( $role );
			if ( '' === $role || 'administrator' === $role || in_array( $role, $out, true ) ) {
				continue;
			}
			if ( isset( $known[ $role ] ) && ! empty( $known[ $role ]['capabilities']['upload_files'] ) ) {
				$out[] = $role;
			}
		}

		return $out;
	}

	/**
	 * Specific users: unique positive IDs, at most 200, only existing users of
	 * this site that have upload_files (one query). A value that is not a list
	 * keeps the previous users.
	 *
	 * @param array<mixed> $input Submitted settings.
	 * @return list<int>
	 */
	private static function sanitize_users( array $input ): array {
		if ( ! isset( $input['access_users'] ) || ! is_array( $input['access_users'] ) ) {
			return self::access()['users'];
		}
		$ids = array();
		foreach ( $input['access_users'] as $raw ) {
			if ( ! is_scalar( $raw ) ) {
				continue;
			}
			$id = absint( $raw );
			if ( $id > 0 && ! in_array( $id, $ids, true ) ) {
				$ids[] = $id;
			}
			if ( count( $ids ) >= self::MAX_ACCESS_USERS ) {
				break;
			}
		}
		if ( array() === $ids ) {
			return array();
		}
		$found = get_users(
			array(
				'include'        => $ids,
				'fields'         => 'ID',
				'capability__in' => array( 'upload_files' ),
				'blog_id'        => get_current_blog_id(),
				'number'         => self::MAX_ACCESS_USERS,
			)
		);
		$found = array_map( 'intval', $found );

		return array_values( array_filter( $ids, static fn( int $id ): bool => in_array( $id, $found, true ) ) );
	}

	/**
	 * Parses keywords from a textarea (one per line or comma separated) or a
	 * list: trimmed, each at most 50 characters, deduplicated (case-insensitive,
	 * first spelling wins, order kept), at most 10.
	 *
	 * @param mixed $raw Raw value.
	 * @return list<string>
	 */
	public static function parse_keywords( $raw ): array {
		if ( is_string( $raw ) ) {
			$raw = preg_split( '/[\r\n,]+/', $raw );
		}
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$out  = array();
		$seen = array();
		foreach ( $raw as $item ) {
			if ( ! is_string( $item ) ) {
				continue;
			}
			$keyword = trim( mb_substr( trim( sanitize_text_field( $item ) ), 0, self::MAX_KEYWORD_CHARS ) );
			$id      = mb_strtolower( $keyword );
			if ( '' === $keyword || isset( $seen[ $id ] ) ) {
				continue;
			}
			$seen[ $id ] = true;
			$out[]       = $keyword;
			if ( count( $out ) >= self::MAX_KEYWORDS ) {
				break;
			}
		}

		return $out;
	}

	/**
	 * Whether a saved language can still be used (in the list, or no list yet).
	 *
	 * @param string $language Saved language.
	 * @return bool
	 */
	private static function language_usable( string $language ): bool {
		if ( '' === $language ) {
			return false;
		}

		return Languages::has_list() ? Languages::is_valid( $language ) : true;
	}
}
