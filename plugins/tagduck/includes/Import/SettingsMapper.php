<?php
/**
 * What the user chose on the Import screen → the `POST /jobs` body.
 *
 * @package TagDuck
 */

namespace TagDuck\Import;

use TagDuck\Languages;
use TagDuck\Limits;
use TagDuck\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Pure mapping and validation. Nothing is guessed: an invalid or unavailable value is an error naming the
 * field, never silently changed. Every limit is TagDuck's (api-v1 `POST /jobs`).
 */
final class SettingsMapper {

	public const MAX_TOKENS     = 10;
	public const MAX_TOKEN_TEXT = 50;

	/**
	 * Defaults of a new import.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array(
			'language'  => '',
			'context'   => '',
			'keywords'  => array(),
			'rename'    => true,
			'template'  => array(
				array(
					'type' => 'generated',
					'mode' => 'ai',
				),
			),
			'location'  => array(
				'skip'    => false,
				'lat'     => null,
				'lng'     => null,
				'keepOwn' => false,
			),
			'licensing' => false,
		);
	}

	/**
	 * Validates raw settings.
	 *
	 * @param mixed              $raw      Settings from the request.
	 * @param array<string,bool> $features What the plan allows: `licensing`.
	 * @return array{settings:array<string,mixed>,error:string} `error` names the first invalid field ('' = fine).
	 */
	public static function normalize( $raw, array $features ): array {
		$settings = self::defaults();
		$raw      = is_array( $raw ) ? $raw : array();
		$fail     = static fn( string $field ): array => array(
			'settings' => $settings,
			'error'    => $field,
		);

		$language = isset( $raw['language'] ) && is_string( $raw['language'] ) ? sanitize_text_field( $raw['language'] ) : '';
		if ( ! Languages::is_valid( $language ) ) {
			return $fail( 'language' );
		}
		$settings['language'] = $language;

		$context = isset( $raw['context'] ) && is_string( $raw['context'] ) ? trim( sanitize_textarea_field( $raw['context'] ) ) : '';
		if ( mb_strlen( $context ) > Limits::context() ) {
			return $fail( 'context' );
		}
		$settings['context']  = $context;
		$settings['keywords'] = Settings::parse_keywords( $raw['keywords'] ?? array() );

		$settings['rename'] = ! array_key_exists( 'rename', $raw ) || (bool) $raw['rename'];
		if ( $settings['rename'] ) {
			$template = self::template( $raw['template'] ?? null );
			if ( null === $template ) {
				return $fail( 'template' );
			}
			$settings['template'] = $template;
		} else {
			$settings['template'] = array();
		}

		$location = isset( $raw['location'] ) && is_array( $raw['location'] ) ? $raw['location'] : array();
		$skip     = ! empty( $location['skip'] );
		$lat      = isset( $location['lat'] ) && is_numeric( $location['lat'] ) ? (float) $location['lat'] : null;
		$lng      = isset( $location['lng'] ) && is_numeric( $location['lng'] ) ? (float) $location['lng'] : null;
		if ( ( null === $lat ) !== ( null === $lng ) || ( null !== $lat && ( abs( $lat ) > 90 || abs( (float) $lng ) > 180 ) ) ) {
			return $fail( 'location' );
		}
		$settings['location'] = array(
			'skip'    => $skip,
			'lat'     => $skip ? null : $lat,
			'lng'     => $skip ? null : $lng,
			'keepOwn' => ! $skip && ! empty( $location['keepOwn'] ),
		);

		$settings['licensing'] = ! empty( $raw['licensing'] );
		if ( $settings['licensing'] && empty( $features['licensing'] ) ) {
			return $fail( 'licensing' );
		}

		return array(
			'settings' => $settings,
			'error'    => '',
		);
	}

	/**
	 * Filename template: at most 10 tokens, text tokens 1–50 characters, exactly one generated token and it is the last.
	 *
	 * @param mixed $raw Raw template.
	 * @return list<array<string,string>>|null Null when invalid.
	 */
	private static function template( $raw ): ?array {
		if ( ! is_array( $raw ) || array() === $raw || count( $raw ) > self::MAX_TOKENS ) {
			return null;
		}
		$out   = array();
		$count = count( $raw );
		foreach ( array_values( $raw ) as $index => $token ) {
			if ( ! is_array( $token ) || ! isset( $token['type'] ) ) {
				return null;
			}
			if ( 'text' === $token['type'] ) {
				$value = isset( $token['value'] ) && is_string( $token['value'] ) ? trim( sanitize_text_field( $token['value'] ) ) : '';
				if ( '' === $value || mb_strlen( $value ) > self::MAX_TOKEN_TEXT ) {
					return null;
				}
				$out[] = array(
					'type'  => 'text',
					'value' => $value,
				);
			} elseif ( 'generated' === $token['type'] && $index === $count - 1 && isset( $token['mode'] ) && in_array( $token['mode'], array( 'ai', 'sequential' ), true ) ) {
				$out[] = array(
					'type' => 'generated',
					'mode' => (string) $token['mode'],
				);
			} else {
				return null;
			}
		}

		return 'generated' === end( $out )['type'] ? $out : null;
	}

	/**
	 * The `POST /jobs` body.
	 *
	 * @param array<string,mixed> $settings Normalised settings.
	 * @return array<string,mixed>
	 */
	public static function job_body( array $settings ): array {
		$body = array(
			'mode'     => 'full',
			'language' => $settings['language'],
		);
		if ( '' !== $settings['context'] ) {
			$body['context'] = $settings['context'];
		}
		if ( array() !== $settings['keywords'] ) {
			$body['mustHaveKeywords'] = $settings['keywords'];
		}
		// "Rename files" off sends no template: TagDuck names the file itself; the plugin keeps the original name (see the Media Library step).
		if ( $settings['rename'] && array() !== $settings['template'] ) {
			$body['filenameTemplate'] = $settings['template'];
		}
		$location = $settings['location'];
		if ( $location['skip'] ) {
			$body['skipGeotagging'] = true;
		} else {
			if ( null !== $location['lat'] ) {
				$body['defaultLatitude']  = $location['lat'];
				$body['defaultLongitude'] = $location['lng'];
			}
			if ( $location['keepOwn'] ) {
				$body['keepOriginalLocationWhereExists'] = true;
			}
		}
		if ( $settings['licensing'] ) {
			$body['includeLicensingInfo'] = true;
		}

		return $body;
	}

	/**
	 * Whether a per-photo custom context is allowed and valid.
	 *
	 * @param mixed $note     Custom context from the request.
	 * @param bool  $allowed  Whether the plan allows per-photo custom context.
	 * @return string|null Cleaned text ('' = none), null when invalid or not allowed.
	 */
	public static function note( $note, bool $allowed ): ?string {
		if ( null === $note || '' === $note ) {
			return '';
		}
		if ( ! $allowed || ! is_string( $note ) ) {
			return null;
		}
		$note = trim( sanitize_textarea_field( $note ) );

		return mb_strlen( $note ) > Limits::per_image() ? null : $note;
	}
}
