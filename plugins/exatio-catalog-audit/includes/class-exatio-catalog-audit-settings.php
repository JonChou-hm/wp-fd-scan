<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles plugin settings defaults, sanitization and persistence.
 */
class Exatio_Catalog_Audit_Settings {

	/**
	 * Cached settings payload.
	 *
	 * @var array<string,mixed>|null
	 */
	private $cache = null;

	/**
	 * Returns normalized full settings payload.
	 *
	 * @return array<string,mixed>
	 */
	public function get() {
		if ( is_array( $this->cache ) ) {
			return $this->cache;
		}

		$raw = get_option( EXATIO_CATALOG_AUDIT_SETTINGS_OPTION, array() );
		if ( ! is_array( $raw ) ) {
			$raw = array();
		}

		$this->cache = $this->sanitize( $raw, false );

		return $this->cache;
	}

	/**
	 * Updates settings from request payload.
	 *
	 * @param array<string,mixed> $request Raw request array.
	 *
	 * @return array<string,mixed>
	 */
	public function update_from_request( array $request ) {
		$sanitized = $this->sanitize( $request, true );

		$current_raw = get_option( EXATIO_CATALOG_AUDIT_SETTINGS_OPTION, array() );
		if ( is_array( $current_raw ) ) {
			foreach ( $current_raw as $key => $value ) {
				$key = sanitize_key( (string) $key );
				if ( '' === $key || array_key_exists( $key, $sanitized ) ) {
					continue;
				}

				$sanitized[ $key ] = $this->sanitize_unknown_setting_value( $value );
			}
		}

		update_option( EXATIO_CATALOG_AUDIT_SETTINGS_OPTION, $sanitized, false );
		$this->cache = $sanitized;

		return $sanitized;
	}

	/**
	 * Returns single setting value.
	 *
	 * @param string $key      Setting key.
	 * @param mixed  $fallback Fallback value.
	 *
	 * @return mixed
	 */
	public function get_value( $key, $fallback = null ) {
		$key      = sanitize_key( (string) $key );
		$settings = $this->get();

		if ( '' === $key || ! array_key_exists( $key, $settings ) ) {
			return $fallback;
		}

		return $settings[ $key ];
	}

	/**
	 * Returns short-description minimum length threshold.
	 *
	 * @return int
	 */
	public function get_short_description_min_chars() {
		return max( 1, absint( $this->get_value( 'short_description_min_chars', 50 ) ) );
	}

	/**
	 * Returns whether broken-image HTTP checks are enabled.
	 *
	 * @return bool
	 */
	public function is_broken_image_http_check_enabled() {
		return (bool) $this->get_value( 'enable_broken_image_http_check', false );
	}

	/**
	 * Returns timeout for broken-image HTTP checks.
	 *
	 * @return int
	 */
	public function get_broken_image_http_timeout() {
		return max( 1, absint( $this->get_value( 'broken_image_http_timeout', 4 ) ) );
	}

	/**
	 * Returns whether the admin bar reminder badge should render.
	 *
	 * @return bool
	 */
	public function is_admin_bar_badge_enabled() {
		return (bool) $this->get_value( 'enable_admin_bar_badge', true );
	}

	/**
	 * Returns settings schema.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public function get_schema() {
		$schema = array(
			'short_description_min_chars' => array(
				'type'    => 'int',
				'default' => 50,
				'min'     => 10,
				'max'     => 500,
			),
			'enable_broken_image_http_check' => array(
				'type'    => 'bool',
				'default' => false,
			),
			'broken_image_http_timeout' => array(
				'type'    => 'int',
				'default' => 4,
				'min'     => 1,
				'max'     => 20,
			),
			'enable_admin_bar_badge' => array(
				'type'    => 'bool',
				'default' => true,
			),
		);

		$schema = apply_filters( 'exatio_catalog_audit_settings_schema', $schema );

		if ( ! is_array( $schema ) ) {
			return array();
		}

		$normalized = array();
		foreach ( $schema as $key => $rules ) {
			$key = sanitize_key( (string) $key );
			if ( '' === $key || ! is_array( $rules ) ) {
				continue;
			}

			$type = isset( $rules['type'] ) ? sanitize_key( (string) $rules['type'] ) : 'string';
			if ( ! in_array( $type, array( 'int', 'bool', 'string', 'key' ), true ) ) {
				$type = 'string';
			}

			$normalized[ $key ] = array(
				'type'    => $type,
				'default' => array_key_exists( 'default', $rules ) ? $rules['default'] : '',
				'min'     => isset( $rules['min'] ) ? (int) $rules['min'] : null,
				'max'     => isset( $rules['max'] ) ? (int) $rules['max'] : null,
			);
		}

		return $normalized;
	}

	/**
	 * Returns normalized default settings.
	 *
	 * @return array<string,mixed>
	 */
	public function get_defaults() {
		$defaults = array();
		foreach ( $this->get_schema() as $key => $rules ) {
			$defaults[ $key ] = $this->normalize_value_by_rules(
				array_key_exists( 'default', $rules ) ? $rules['default'] : null,
				$rules
			);
		}

		return $defaults;
	}

	/**
	 * Sanitizes and normalizes full settings payload.
	 *
	 * @param array<string,mixed> $input             Raw settings payload.
	 * @param bool                $missing_bools_off Whether missing bool fields should be treated as unchecked (false).
	 *
	 * @return array<string,mixed>
	 */
	public function sanitize( array $input, $missing_bools_off = false ) {
		$schema   = $this->get_schema();
		$defaults = $this->get_defaults();
		$output   = $defaults;
		$missing_bools_off = (bool) $missing_bools_off;

		foreach ( $schema as $key => $rules ) {
			$has_input = array_key_exists( $key, $input );
			if ( ! $has_input ) {
				if ( $missing_bools_off && 'bool' === $rules['type'] ) {
					$output[ $key ] = false;
				}
				continue;
			}

			$output[ $key ] = $this->normalize_value_by_rules( $input[ $key ], $rules );
		}

		$output = apply_filters( 'exatio_catalog_audit_settings_sanitized', $output, $input, $schema );

		if ( ! is_array( $output ) ) {
			$output = $defaults;
		}

		return array_merge( $defaults, $output );
	}

	/**
	 * Normalizes single setting value by schema rules.
	 *
	 * @param mixed                    $value Raw value.
	 * @param array<string,mixed>      $rules Field schema.
	 *
	 * @return mixed
	 */
	private function normalize_value_by_rules( $value, array $rules ) {
		$type = isset( $rules['type'] ) ? sanitize_key( (string) $rules['type'] ) : 'string';

		switch ( $type ) {
			case 'bool':
				if ( is_string( $value ) ) {
					$value = strtolower( trim( $value ) );
				}

				return in_array( $value, array( 1, '1', true, 'true', 'yes', 'on' ), true );
			case 'int':
				$value = (int) $value;
				if ( isset( $rules['min'] ) && null !== $rules['min'] ) {
					$value = max( (int) $rules['min'], $value );
				}
				if ( isset( $rules['max'] ) && null !== $rules['max'] ) {
					$value = min( (int) $rules['max'], $value );
				}

				return $value;
			case 'key':
				return sanitize_key( (string) $value );
			case 'string':
			default:
				return sanitize_text_field( (string) $value );
		}
	}

	/**
	 * Sanitizes unknown option value recursively when preserving foreign keys.
	 *
	 * @param mixed $value Raw value.
	 *
	 * @return mixed
	 */
	private function sanitize_unknown_setting_value( $value ) {
		if ( is_array( $value ) ) {
			$normalized = array();
			foreach ( $value as $key => $child ) {
				$normalized[ sanitize_key( (string) $key ) ] = $this->sanitize_unknown_setting_value( $child );
			}

			return $normalized;
		}

		if ( is_scalar( $value ) || null === $value ) {
			return sanitize_text_field( (string) $value );
		}

		return '';
	}
}
