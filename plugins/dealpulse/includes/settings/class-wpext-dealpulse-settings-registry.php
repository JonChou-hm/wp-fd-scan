<?php // phpcs:ignore Class file names should be based on the class name with "class-" prepended.
if ( ! defined( 'ABSPATH' ) ) {
/**
 * class-wpext-dealpulse-settings-registry.
 *
 * @package WPEXT_Dealpulse
 */
	exit;
}

/**
 * PHP-driven settings tabs + field schema (sidebar + sections).
 *
 * Add or override tabs with filter: {@see 'wpext_dealpulse_settings_tabs'}.
 *
 * Conditional fields: set `depends_on` on any field (same shape as deals).
 * Helpers: {@see WPEXT_Dealpulse_Settings_Fields_Helper::dep_value()},
 * {@see WPEXT_Dealpulse_Settings_Fields_Helper::dep_enabled()},
 * {@see WPEXT_Dealpulse_Settings_Fields_Helper::dep_contains()}.
 * Always set `default` on controlling and dependent fields.
 *
 * @package WPEXT_Dealpulse
 */

/** Option key for tabbed form values (flat per tab). */
if ( ! defined( 'WPEXT_DEALPULSE_TABS_OPTION_NAME' ) ) {
	define( 'WPEXT_DEALPULSE_TABS_OPTION_NAME', 'wpext_dealpulse_tabs_settings' );
}

/**
 * Sections used for defaults, sanitization, and schema lookup for one tab.
 * When `subsections` is non-empty, only those inner sections are used (horizontal sub-tabs).
 *
 * @param array<string, mixed> $tab Tab definition.
 *
 * @return array<int, array<string, mixed>>
 */
function wpext_dealpulse_tab_iter_sections( $tab ) {
	$tab = is_array( $tab ) ? $tab : array();
	if ( ! empty( $tab['subsections'] ) && is_array( $tab['subsections'] ) ) {
		$sections = array();
		foreach ( $tab['subsections'] as $sub ) {
			foreach ( $sub['sections'] ?? array() as $sec ) {
				if ( is_array( $sec ) ) {
					$sections[] = $sec;
				}
			}
		}

		return $sections;
	}

	return isset( $tab['sections'] ) && is_array( $tab['sections'] ) ? $tab['sections'] : array();
}

/**
 * Registered tabs (slug => config built from list).
 *
 * Optional `subsections`: array of `{ id, label, sections }` for inner horizontal tabs.
 *
 * @return array<int, array<string, mixed>>
 */
function wpext_dealpulse_get_settings_tabs_registry() {
	$tabs = array(
		array(
			'slug'     => 'general_settings',
			'label'    => __( 'General settings', 'dealpulse' ),
			'sections' => array(
				array(
					'id'          => 'wpext_deal_pulse_hide',
					'title'       => __( 'Hide if the counter 00', 'dealpulse' ),
					'description' => __( 'Automatically hide countdown units when the remaining time drops below a threshold.', 'dealpulse' ),
					'fields'      => array(
						array(
							'id'          => 'wpext_deal_pulse_hide_days',
							'type'        => 'toggle',
							'label'       => __( 'Hide Days', 'dealpulse' ),
							'description' => __( 'Hide the days unit when less than 24 hours remain on the countdown timer.', 'dealpulse' ),
							'default'     => false,
						),
						array(
							'id'          => 'wpext_deal_pulse_hide_hours',
							'type'        => 'toggle',
							'label'       => __( 'Hide Hours', 'dealpulse' ),
							'description' => __( 'Hide the hours unit when less than 1 hour remains on the countdown timer.', 'dealpulse' ),
							'default'     => false,
						),
						array(
							'id'          => 'wpext_deal_reload_page_on_end',
							'type'        => 'toggle',
							'label'       => __( 'Reload Page', 'dealpulse' ),
							'description' => __( 'Reload the current page when the countdown timer reaches zero.', 'dealpulse' ),
							'default'     => false,
						),
					),
				),

			),
		),
	);

	return apply_filters( 'wpext_dealpulse_settings_tabs', $tabs );
}

/**
 * Slugs from registry (order preserved).
 *
 * @return string[]
 */
function wpext_dealpulse_settings_tab_slugs() {
	$slugs = array();
	foreach ( wpext_dealpulse_get_settings_tabs_registry() as $tab ) {
		if ( ! empty( $tab['slug'] ) ) {
			$slugs[] = sanitize_key( $tab['slug'] );
		}
	}

	return $slugs;
}

/**
 * Flat defaults for all fields keyed by tab slug.
 *
 * @return array<string, array<string, mixed>>
 */
function wpext_dealpulse_settings_tabs_defaults() {
	$defaults = array();
	foreach ( wpext_dealpulse_get_settings_tabs_registry() as $tab ) {
		$slug = isset( $tab['slug'] ) ? sanitize_key( $tab['slug'] ) : '';
		if ( '' === $slug ) {
			continue;
		}
		$defaults[ $slug ] = array();
		foreach ( wpext_dealpulse_tab_iter_sections( $tab ) as $section ) {
			if ( empty( $section['fields'] ) || ! is_array( $section['fields'] ) ) {
				continue;
			}
			foreach ( $section['fields'] as $field ) {
				$fid = isset( $field['id'] ) ? sanitize_key( $field['id'] ) : '';
				if ( '' === $fid ) {
					continue;
				}
				if ( isset( $field['default'] ) ) {
					$defaults[ $slug ][ $fid ] = $field['default'];
				}
			}
		}
	}

	return $defaults;
}

/**
 * Saved tab values merged with defaults.
 *
 * @return array<string, array<string, mixed>>
 */
function wpext_dealpulse_get_tabs_settings_values() {
	$saved    = get_option( WPEXT_DEALPULSE_TABS_OPTION_NAME, array() );
	$saved    = is_array( $saved ) ? $saved : array();
	$defaults = wpext_dealpulse_settings_tabs_defaults();
	$out      = array();

	foreach ( $defaults as $slug => $fields ) {
		$tab_saved    = isset( $saved[ $slug ] ) && is_array( $saved[ $slug ] ) ? $saved[ $slug ] : array();
		$out[ $slug ] = array_merge( $fields, $tab_saved );
	}

	// Legacy tab slug had a trailing space before 1.0.1.
	if ( isset( $saved['general_settings '] ) && is_array( $saved['general_settings '] ) ) {
		$out['general_settings'] = array_merge(
			$out['general_settings'] ?? array(),
			$saved['general_settings ']
		);
	}

	return $out;
}

/**
 * Field schema by tab + field id.
 *
 * @param string $tab_slug Tab slug.
 * @param string $field_id Field id.
 *
 * @return array<string, mixed>|null
 */
function wpext_dealpulse_find_field_schema( $tab_slug, $field_id ) {
	$tab_slug = sanitize_key( $tab_slug );
	$field_id = sanitize_key( $field_id );

	foreach ( wpext_dealpulse_get_settings_tabs_registry() as $tab ) {
		if ( sanitize_key( $tab['slug'] ?? '' ) !== $tab_slug ) {
			continue;
		}
		foreach ( wpext_dealpulse_tab_iter_sections( $tab ) as $section ) {
			if ( empty( $section['fields'] ) ) {
				continue;
			}
			foreach ( $section['fields'] as $field ) {
				if ( sanitize_key( $field['id'] ?? '' ) === $field_id ) {
					return $field;
				}
			}
		}
	}

	return null;
}

/**
 * Allowed option values for select/radio/checkbox/multiselect.
 *
 * @param array<string, mixed> $field Field schema.
 *
 * @return string[]
 */
function wpext_dealpulse_field_allowed_values( $field ) {
	$allowed = array();
	if ( empty( $field['options'] ) || ! is_array( $field['options'] ) ) {
		return $allowed;
	}
	foreach ( $field['options'] as $opt ) {
		if ( isset( $opt['value'] ) ) {
			$allowed[] = (string) $opt['value'];
		}
	}

	return $allowed;
}

/**
 * Sanitize one field value from schema.
 *
 * @param array<string, mixed> $field Field schema.
 * @param mixed                $value Raw value.
 *
 * @return mixed
 */
function wpext_dealpulse_sanitize_settings_field_value( $field, $value ) {
	$type = isset( $field['type'] ) ? sanitize_key( $field['type'] ) : 'text';

	/**
	 * Short-circuit sanitizing for field types registered by an add-on.
	 *
	 * @param mixed                $sanitized Sanitized value, or null to use the built-in rules.
	 * @param array<string, mixed> $field     Field schema.
	 * @param mixed                $value     Raw value.
	 */
	$custom = apply_filters( 'wpext_dealpulse_sanitize_custom_field_value', null, $field, $value );
	if ( null !== $custom ) {
		return $custom;
	}

	switch ( $type ) {
		case 'textarea':
			$field_id = isset( $field['id'] ) ? sanitize_key( $field['id'] ) : '';
			if ( 'custom_css' === $field_id ) {
				return class_exists( 'WPEXT_Dealpulse_Security' )
					? WPEXT_Dealpulse_Security::sanitize_css_value( (string) $value )
					: sanitize_textarea_field( (string) $value );
			}

			return sanitize_textarea_field( (string) $value );

		case 'css':
			return class_exists( 'WPEXT_Dealpulse_Security' )
				? WPEXT_Dealpulse_Security::sanitize_css_value( (string) $value )
				: sanitize_textarea_field( (string) $value );

		case 'email':
			return sanitize_email( (string) $value );

		case 'url':
			return esc_url_raw( (string) $value );

		case 'number':
			if ( ( '' === $value || null === $value ) && ( ! isset( $field['default'] ) || '' === $field['default'] || null === $field['default'] ) ) {
				return '';
			}
			$num = is_numeric( $value ) ? (float) $value : 0;
			if ( isset( $field['min'] ) ) {
				$num = max( (float) $field['min'], $num );
			}
			if ( isset( $field['max'] ) ) {
				$num = min( (float) $field['max'], $num );
			}
			if ( isset( $field['step'] ) && (float) $field['step'] >= 1 ) {
				return (int) round( $num );
			}

			return $num;

		case 'toggle':
			return rest_sanitize_boolean( $value );

		case 'checkbox':
			return rest_sanitize_boolean( $value );

		case 'enable':
		case 'yes_no':
			$value = is_bool( $value ) ? ( $value ? 'yes' : 'no' ) : (string) $value;
			$value = strtolower( sanitize_key( $value ) );

			return in_array( $value, array( 'yes', 'no' ), true ) ? $value : (string) ( $field['default'] ?? 'no' );

		case 'show_hide':
			$value = (string) $value;
			$value = strtolower( sanitize_key( $value ) );

			return in_array( $value, array( 'show', 'hide' ), true ) ? $value : (string) ( $field['default'] ?? 'hide' );

		case 'password':
			return sanitize_text_field( is_string( $value ) ? trim( $value ) : '' );

		case 'select':
		case 'radio':
			$value   = (string) $value;
			$allowed = wpext_dealpulse_field_allowed_values( $field );

			return in_array( $value, $allowed, true ) ? $value : ( isset( $field['default'] ) ? (string) $field['default'] : '' );

		case 'checkbox_group':
		case 'multiselect':
		case 'options_search_multiselect':
			if ( ! is_array( $value ) ) {
				$value = array();
			}
			$allowed = wpext_dealpulse_field_allowed_values( $field );
			$clean   = array();
			foreach ( $value as $v ) {
				$s = (string) $v;
				if ( in_array( $s, $allowed, true ) ) {
					$clean[] = $s;
				}
			}

			return array_values( array_unique( $clean ) );

		case 'search_multiselect':
			if ( ! is_array( $value ) ) {
				$value = array();
			}
			$allow_free = ! empty( $field['allow_free_text'] );
			$allowed    = wpext_dealpulse_field_allowed_values( $field );
			$has_static = ! empty( $allowed );
			$clean      = array();
			$seen       = array();

			foreach ( $value as $item ) {
				if ( is_string( $item ) || is_numeric( $item ) ) {
					$key   = (string) $item;
					$label = $key;
				} elseif ( is_array( $item ) ) {
					$key   = isset( $item['key'] ) ? (string) $item['key'] : '';
					$label = isset( $item['label'] ) ? (string) $item['label'] : $key;
				} else {
					continue;
				}

				$key   = sanitize_text_field( $key );
				$label = sanitize_text_field( $label );
				if ( '' === $key || '' === $label ) {
					continue;
				}
				if ( strlen( $key ) > 191 || strlen( $label ) > 500 ) {
					continue;
				}

				// Static option list without free text: only whitelisted keys.
				if ( $has_static && ! $allow_free && ! in_array( $key, $allowed, true ) ) {
					continue;
				}

				$dedupe = strtolower( $key );
				if ( isset( $seen[ $dedupe ] ) ) {
					continue;
				}
				$seen[ $dedupe ] = true;

				$clean[] = array(
					'key'   => $key,
					'label' => $label,
				);
				if ( count( $clean ) >= 100 ) {
					break;
				}
			}

			return $clean;

		case 'color':
			$s = sanitize_hex_color( (string) $value );
			if ( $s ) {
				return $s;
			}
			$s = (string) $value;
			if ( preg_match( '/^#[0-9A-Fa-f]{6}$/', $s ) ) {
				return $s;
			}

			return isset( $field['default'] ) ? (string) $field['default'] : '#000000';

		case 'image':
			$id = absint( $value );
			if ( $id && 'attachment' === get_post_type( $id ) ) {
				return $id;
			}

			return 0;

		case 'hidden':
			return isset( $field['default'] ) ? $field['default'] : $value;

		case 'html':
		case 'link_buttons':
			return null;

		case 'text':
		default:
			return sanitize_text_field( (string) $value );
	}
}

/**
 * Sanitize payload for one tab.
 *
 * @param string               $tab_slug Tab slug.
 * @param array<string, mixed> $patch Raw fields.
 *
 * @return array<string, mixed>|WP_Error
 */
function wpext_dealpulse_sanitize_tab_patch( $tab_slug, $patch ) {
	$tab_slug = sanitize_key( $tab_slug );
	$slugs    = wpext_dealpulse_settings_tab_slugs();

	if ( ! in_array( $tab_slug, $slugs, true ) ) {
		return new WP_Error( 'invalid_tab', __( 'Unknown settings tab.', 'dealpulse' ), array( 'status' => 400 ) );
	}

	if ( ! is_array( $patch ) ) {
		return new WP_Error( 'invalid_payload', __( 'Invalid settings payload.', 'dealpulse' ), array( 'status' => 400 ) );
	}

	$merged  = wpext_dealpulse_get_tabs_settings_values();
	$current = isset( $merged[ $tab_slug ] ) ? $merged[ $tab_slug ] : array();
	$out     = $current;

	foreach ( $patch as $key => $raw_val ) {
		$fid = sanitize_key( $key );
		if ( '' === $fid ) {
			continue;
		}
		$schema = wpext_dealpulse_find_field_schema( $tab_slug, $fid );
		if ( null === $schema ) {
			continue;
		}
		$ftype = isset( $schema['type'] ) ? sanitize_key( $schema['type'] ) : 'text';
		if ( 'html' === $ftype || 'link_buttons' === $ftype ) {
			continue;
		}
		$out[ $fid ] = wpext_dealpulse_sanitize_settings_field_value( $schema, $raw_val );
	}

	return $out;
}

/**
 * Persist merged tab values (full store).
 *
 * @param array<string, array<string, mixed>> $all_tabs All tabs.
 *
 * @return bool
 */
function wpext_dealpulse_update_tabs_settings_values( $all_tabs ) {
	return update_option( WPEXT_DEALPULSE_TABS_OPTION_NAME, $all_tabs, false );
}
