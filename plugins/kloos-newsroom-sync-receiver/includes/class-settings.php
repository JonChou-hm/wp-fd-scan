<?php
/**
 * Receiver settings storage and sanitisation.
 *
 * @package WPNewsSync\Receiver
 */

namespace WPNewsSync\Receiver;

defined( 'ABSPATH' ) || exit;

/**
 * Single source of truth for Receiver settings (Options API, one array option).
 *
 * Secrets are NOT stored here; see Credentials.
 */
final class Settings {

	/**
	 * Option name.
	 */
	public const OPTION = 'knsrcv_settings';

	/**
	 * Per-request cache.
	 *
	 * @var array<string, mixed>|null
	 */
	private static ?array $cache = null;

	/**
	 * Default values. Every setting the plugin reads must have an entry here.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'central_site_id'          => '',
			'central_site_url'         => '',
			'import_status'            => 'publish',
			'test_mode'                => false,
			'default_author'           => 0,
			'fallback_categories'      => array( 'stiri', 'social', 'informatii', 'diverse' ),
			'create_fallback_category' => false,
			'allow_category_creation'  => false,
			'category_map'             => array(),
			'seo_provider'             => 'auto',
			'seo_priority'             => array( 'rank_math', 'yoast' ),
			'clear_empty_seo'          => false,
			'canonical_behavior'       => 'local',
			'update_policy'            => 'all',
			'keep_central_slug'        => false,
			'use_central_date'         => true,
			'delete_on_central_delete' => false,
			'lock_imported_posts'      => false,
			'max_request_age'          => 300,
			'replay_protection'        => true,
			'rate_limit_per_minute'    => 60,
			'max_image_size_mb'        => 10,
			'log_retention_days'       => 30,
			'delete_data_on_uninstall' => false,
		);
	}

	/**
	 * All settings merged over the defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, array() );
			self::$cache = array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
		}

		return self::$cache;
	}

	/**
	 * Reads one setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed Null for unknown keys.
	 */
	public static function get( string $key ) {
		$all = self::all();

		return $all[ $key ] ?? null;
	}

	/**
	 * Sanitises and stores settings. Keys missing from $input keep their current value,
	 * except boolean settings, which a form omits when unchecked: pass $from_form = true
	 * to treat missing booleans as false.
	 *
	 * @param array<string, mixed> $input     Raw input.
	 * @param bool                 $from_form Whether $input comes from an HTML form.
	 * @return array<string, mixed> The stored settings.
	 */
	public static function update( array $input, bool $from_form = false ): array {
		$clean = self::sanitize( $input, self::all(), $from_form );

		update_option( self::OPTION, $clean, true );
		self::flush_cache();

		return $clean;
	}

	/**
	 * Settings API sanitize_callback for the settings form: sanitises against the current values, without saving.
	 * An unchecked checkbox is absent from a submitted form and therefore false. Values the form does not contain
	 * (the category mapping, for example) are kept.
	 *
	 * @param mixed $input Submitted values.
	 * @return array<string, mixed>
	 */
	public static function sanitize_form( $input ): array {
		return self::sanitize( is_array( $input ) ? $input : array(), self::all(), true );
	}

	/**
	 * Drops the per-request cache.
	 *
	 * @return void
	 */
	public static function flush_cache(): void {
		self::$cache = null;
	}

	/**
	 * Sanitises settings input against a base of current values.
	 *
	 * @param array<string, mixed> $input     Raw input.
	 * @param array<string, mixed> $current   Current (already clean) settings.
	 * @param bool                 $from_form Treat missing booleans as false.
	 * @return array<string, mixed>
	 */
	public static function sanitize( array $input, array $current, bool $from_form = false ): array {
		$defaults = self::defaults();
		$out      = array_merge( $defaults, $current );

		foreach ( $defaults as $key => $default ) {
			$present = array_key_exists( $key, $input );

			if ( is_bool( $default ) ) {
				if ( $present ) {
					$out[ $key ] = self::to_bool( $input[ $key ] );
				} elseif ( $from_form ) {
					$out[ $key ] = false;
				}
				continue;
			}

			if ( ! $present ) {
				continue;
			}

			$out[ $key ] = self::sanitize_value( $key, $input[ $key ], $default );
		}

		return $out;
	}

	/**
	 * Sanitises a single non-boolean value.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $value   Raw value.
	 * @param mixed  $fallback Default value, used when the input is invalid.
	 * @return mixed
	 */
	private static function sanitize_value( string $key, $value, $fallback ) {
		switch ( $key ) {
			case 'central_site_id':
				$id = is_string( $value ) ? preg_replace( '/[^A-Za-z0-9._-]/', '', $value ) : '';
				return substr( (string) $id, 0, 64 );

			case 'central_site_url':
				$url = is_string( $value ) ? esc_url_raw( trim( $value ), array( 'https', 'http' ) ) : '';
				return untrailingslashit( $url );

			case 'import_status':
				return self::one_of( $value, array( 'publish', 'draft', 'pending' ), $fallback );

			case 'seo_provider':
				return self::one_of( $value, array( 'auto', 'rank_math', 'yoast', 'none' ), $fallback );

			case 'canonical_behavior':
				return self::one_of( $value, array( 'local', 'central', 'none' ), $fallback );

			case 'update_policy':
				return self::one_of( $value, array( 'all', 'central_controlled' ), $fallback );

			case 'default_author':
				return absint( $value );

			case 'fallback_categories':
				return self::slug_list( $value, $fallback );

			case 'seo_priority':
				$list = self::slug_list( $value, array() );
				$list = array_values( array_intersect( $list, array( 'rank_math', 'yoast' ) ) );
				foreach ( $fallback as $provider ) {
					if ( ! in_array( $provider, $list, true ) ) {
						$list[] = $provider;
					}
				}
				return $list;

			case 'category_map':
				return self::category_map( $value );

			case 'max_request_age':
				return max( 30, min( 3600, absint( $value ) ) );

			case 'rate_limit_per_minute':
				return min( 100000, absint( $value ) );

			case 'max_image_size_mb':
				return max( 1, min( 100, absint( $value ) ) );

			case 'log_retention_days':
				return in_array( absint( $value ), array( 0, 7, 30, 90 ), true ) ? absint( $value ) : $fallback;
		}

		return $fallback;
	}

	/**
	 * Casts common truthy representations to bool.
	 *
	 * @param mixed $value Raw value.
	 * @return bool
	 */
	private static function to_bool( $value ): bool {
		return in_array( $value, array( true, 1, '1', 'true', 'on', 'yes' ), true );
	}

	/**
	 * Returns $value if it is in $allowed, otherwise $default.
	 *
	 * @param mixed    $value   Raw value.
	 * @param string[] $allowed Allowed values.
	 * @param string   $fallback Value returned when $value is not allowed.
	 * @return string
	 */
	private static function one_of( $value, array $allowed, string $fallback ): string {
		return is_string( $value ) && in_array( $value, $allowed, true ) ? $value : $fallback;
	}

	/**
	 * Normalises a list (array or comma/newline separated string) to unique slugs, order kept.
	 *
	 * @param mixed    $value   Raw value.
	 * @param string[] $fallback Returned when nothing usable is provided.
	 * @return string[]
	 */
	private static function slug_list( $value, array $fallback ): array {
		if ( is_string( $value ) ) {
			$value = preg_split( '/[\s,]+/', $value, -1, PREG_SPLIT_NO_EMPTY );
		}

		if ( ! is_array( $value ) ) {
			return $fallback;
		}

		$slugs = array();
		foreach ( $value as $item ) {
			if ( ! is_string( $item ) ) {
				continue;
			}
			$slug = sanitize_title( $item );
			if ( '' !== $slug && ! in_array( $slug, $slugs, true ) ) {
				$slugs[] = $slug;
			}
		}

		return $slugs ? $slugs : $fallback;
	}

	/**
	 * Normalises the explicit category map: central slug => local term ID.
	 *
	 * @param mixed $value Raw value.
	 * @return array<string, int>
	 */
	private static function category_map( $value ): array {
		$map = array();

		if ( ! is_array( $value ) ) {
			return $map;
		}

		foreach ( $value as $central_slug => $term_id ) {
			$slug = sanitize_title( (string) $central_slug );
			$id   = absint( $term_id );
			if ( '' !== $slug && $id > 0 ) {
				$map[ $slug ] = $id;
			}
		}

		return $map;
	}
}
