<?php
/**
 * Deal repository — custom DB tables (indexed queries, JSON payload).
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Deal repository.
 */
class WPEXT_Dealpulse_Deal_Repository {

	const OPTION_KEY = 'wpext_dealpulse_deals';

	/**
	 * Default rule groups.
	 *
	 * @return array<string, array<string, array<string, mixed>>>
	 */
	public static function default_rule_groups() {
		$rule_id = 'rule' . wp_generate_password( 8, false, false );

		return array(
			'group0' => array(
				$rule_id => array(
					'rule_type' => 'general_always',
					'operator'  => '',
					'condition' => '',
				),
			),
		);
	}

	/**
	 * Summary.
	 * @param string|null $locale Optional locale.
	 * @return array<int, array<string, mixed>>
	 */
	public static function all( $locale = null ) {
		$list = WPEXT_Dealpulse_Deal_Table::all();

		if ( null !== $locale && '' !== $locale ) {
			$resolved = WPEXT_Dealpulse_Locale_Registry::resolve_locale( $locale );
			$list     = array_values(
				array_filter(
					$list,
					static function ( $item ) use ( $resolved ) {
						return WPEXT_Dealpulse_Deal_Translation_Service::is_visible_in_admin_locale(
							$item,
							$resolved
						);
					}
				)
			);
			$list     = array_map(
				static function ( $item ) use ( $resolved ) {
					return WPEXT_Dealpulse_Deal_Translation_Service::localize_deal( $item, $resolved );
				},
				$list
			);
		}

		return apply_filters( 'wpext_dealpulse_deals', self::with_display_status( self::prepare_for_admin_list( $list ) ) );
	}

	/**
	 * Normalize settings defaults for admin list/detail reads.
	 *
	 * @param array<int, array<string, mixed>> $list Deal rows.
	 * @return array<int, array<string, mixed>>
	 */
	public static function prepare_for_admin_list( $list ) {
		return array_map(
			static function ( $item ) {
				if ( ! is_array( $item ) ) {
					return $item;
				}

				if ( isset( $item['settings'] ) && is_array( $item['settings'] ) ) {
					$item['settings'] = WPEXT_Dealpulse_Deal_Fields_Registry::merge_settings_with_defaults( $item['settings'] );
				}

				return $item;
			},
			$list
		);
	}

	/**
	 * Attach display status for admin lists.
	 *
	 * @param array<int, array<string, mixed>> $list Deal rows.
	 * @return array<int, array<string, mixed>>
	 */
	public static function with_display_status( $list ) {
		return array_map(
			static function ( $item ) {
				if ( ! is_array( $item ) ) {
					return $item;
				}

				$runtime                  = WPEXT_Dealpulse_Schedule_Resolver::resolve_admin_list_runtime( $item );
				$item['display_status']   = $runtime['display_status'];
				$item['runtime_start_at'] = $runtime['runtime_start_at'];
				$item['runtime_end_at']   = $runtime['runtime_end_at'];
				$item['runtime_start_ts'] = $runtime['runtime_start_at']
					? WPEXT_Dealpulse_Schedule_Resolver::get_store_timestamp( $runtime['runtime_start_at'] )
					: 0;
				$item['runtime_end_ts']   = $runtime['runtime_end_at']
					? WPEXT_Dealpulse_Schedule_Resolver::get_store_timestamp( $runtime['runtime_end_at'] )
					: 0;
				$item['runtime_next_start_at'] = $runtime['runtime_next_start_at'] ?? '';
				$item['runtime_next_end_at']   = $runtime['runtime_next_end_at'] ?? '';
				$item['runtime_next_start_ts'] = ! empty( $runtime['runtime_next_start_at'] )
					? WPEXT_Dealpulse_Schedule_Resolver::get_store_timestamp( $runtime['runtime_next_start_at'] )
					: 0;
				$item['runtime_next_end_ts']   = ! empty( $runtime['runtime_next_end_at'] )
					? WPEXT_Dealpulse_Schedule_Resolver::get_store_timestamp( $runtime['runtime_next_end_at'] )
					: 0;

				return $item;
			},
			$list
		);
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $args Query args.
	 * @return array<int, array<string, mixed>>
	 */
	public static function query_active( $args = array() ) {
		$list = WPEXT_Dealpulse_Deal_Table::query_active( $args );

		return apply_filters( 'wpext_dealpulse_active_deals', $list, $args );
	}

	/**
	 * Summary.
	 * @param int|string  $id Deal id.
	 * @param string|null $locale Optional locale.
	 * @return array<string, mixed>|null
	 */
	public static function get( $id, $locale = null ) {
		$item = WPEXT_Dealpulse_Deal_Table::get( $id );
		if ( ! $item ) {
			return null;
		}

		if (
			null !== $locale
			&& '' !== $locale
			&& WPEXT_Dealpulse_Locale_Registry::is_multilingual_enabled()
		) {
			$item = WPEXT_Dealpulse_Deal_Translation_Service::localize_deal(
				$item,
				WPEXT_Dealpulse_Locale_Registry::resolve_locale( $locale )
			);
		} else {
			$item['locale_variants'] = WPEXT_Dealpulse_Deal_Translation_Service::get_variant_summary(
				(int) $item['id'],
				$item
			);
		}

		return self::enrich_deal( $item );
	}

	/**
	 * Merge defaults + runtime display status for admin/API responses.
	 *
	 * @param array<string, mixed>|null $item Deal row.
	 * @return array<string, mixed>|null
	 */
	public static function enrich_deal( $item ) {
		if ( ! is_array( $item ) ) {
			return $item;
		}

		$prepared = self::prepare_for_admin_list( array( $item ) );

		return self::with_display_status( $prepared )[0];
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $payload Deal data.
	 * @param string|null          $locale  Locale tab used when creating.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function create( $payload, $locale = null ) {
		$now             = current_time( 'mysql' );
		$resolved_locale = WPEXT_Dealpulse_Locale_Registry::resolve_request_locale( $locale );
		if ( null === $resolved_locale ) {
			$resolved_locale = WPEXT_Dealpulse_Locale_Registry::get_default_locale();
		}
		$default_locale = WPEXT_Dealpulse_Locale_Registry::get_default_locale();

		$defaults = array(
			'title'      => __( 'Untitled deal', 'dealpulse' ),
			'status'     => 'inactive',
			'priority'   => 10,
			'event'      => __( 'Always', 'dealpulse' ),
			'category'   => '',
			'rules'      => self::default_rule_groups(),
			'settings'   => WPEXT_Dealpulse_Deal_Fields_Registry::default_settings(),
			'created_at' => $now,
			'updated_at' => $now,
		);

		$merged             = array_merge( $defaults, $payload );
		$merged['settings'] = WPEXT_Dealpulse_Deal_Translation_Service::with_primary_locale(
			$merged['settings'] ?? array(),
			$resolved_locale
		);

		$locale_payload = $merged;
		if ( $resolved_locale !== $default_locale ) {
			$merged['title']  = '';
			$merged['status'] = 'inactive';
		}

		$item = self::sanitize_deal( $merged );

		// Drafts ("Add deal" posts only a title) may have empty dates; an active deal must be
		// complete. Either way the end date must be after the start date.
		$validation = 'active' === $item['status']
			? self::validate_required_fields( $item )
			: self::validate_schedule_window( $item );
		if ( is_wp_error( $validation ) ) {
			return $validation;
		}

		$created = WPEXT_Dealpulse_Deal_Table::insert( $item );

		if ( ! $created ) {
			return new WP_Error( 'db_error', __( 'Could not create deal.', 'dealpulse' ), array( 'status' => 500 ) );
		}

		if ( $resolved_locale !== $default_locale ) {
			WPEXT_Dealpulse_Deal_Translation_Service::save_translation_from_payload(
				(int) $created['id'],
				$resolved_locale,
				self::sanitize_deal( $locale_payload )
			);
		}

		WPEXT_Dealpulse_Deal_Translation_Service::seed_variants(
			(int) $created['id'],
			$created
		);

		if ( class_exists( 'WPEXT_Dealpulse_Deal_Engine' ) ) {
			WPEXT_Dealpulse_Deal_Engine::flush_cache();
		}

		if ( class_exists( 'WPEXT_Dealpulse_Rule_Helpers' ) ) {
			WPEXT_Dealpulse_Rule_Helpers::flush_wc_transients_for_deal_rules( $created );
		}

		if ( WPEXT_Dealpulse_Locale_Registry::is_multilingual_enabled() ) {
			return self::enrich_deal( self::get( $created['id'], $resolved_locale ) );
		}

		return self::enrich_deal( $created );
	}

	/**
	 * Summary.
	 * @param int|string           $id Deal id.
	 * @param array<string, mixed> $payload Partial update.
	 * @param string|null          $locale Active admin locale.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function update( $id, $payload, $locale = null ) {
		$existing = self::get( $id );
		if ( ! $existing ) {
			return new WP_Error( 'deal_not_found', __( 'Deal not found.', 'dealpulse' ), array( 'status' => 404 ) );
		}

		$item = self::sanitize_deal(
			array_merge(
				$existing,
				$payload,
				array(
					'id'         => (int) $existing['id'],
					'updated_at' => current_time( 'mysql' ),
				)
			)
		);

		$validation = self::validate_required_fields( $item );
		if ( is_wp_error( $validation ) ) {
			return $validation;
		}

		$resolved_locale = WPEXT_Dealpulse_Locale_Registry::resolve_request_locale( $locale );
		$default_locale  = WPEXT_Dealpulse_Locale_Registry::get_default_locale();

		if ( null !== $resolved_locale && $resolved_locale !== $default_locale ) {
			WPEXT_Dealpulse_Deal_Translation_Service::save_translation_from_payload(
				(int) $id,
				$resolved_locale,
				$item
			);

			$item = WPEXT_Dealpulse_Deal_Translation_Service::strip_translatable_for_base(
				$item,
				$existing
			);
		}

		$updated = WPEXT_Dealpulse_Deal_Table::update( $id, $item );

		if ( false === $updated ) {
			return new WP_Error( 'db_error', __( 'Could not update deal.', 'dealpulse' ), array( 'status' => 500 ) );
		}

		if ( class_exists( 'WPEXT_Dealpulse_Deal_Engine' ) ) {
			WPEXT_Dealpulse_Deal_Engine::flush_cache();
		}

		if ( class_exists( 'WPEXT_Dealpulse_Rule_Helpers' ) ) {
			WPEXT_Dealpulse_Rule_Helpers::flush_wc_transients_for_deal_rules( $item );
		}

		if ( null !== $resolved_locale ) {
			return self::get( $id, $resolved_locale );
		}

		return self::enrich_deal( $updated );
	}

	/**
	 * Validate required fields for a deal.
	 *
	 * @param array<string, mixed> $item Sanitized deal.
	 * @return true|WP_Error
	 */
	public static function validate_required_fields( $item ) {
		$settings = isset( $item['settings'] ) && is_array( $item['settings'] ) ? $item['settings'] : array();
		$missing  = array();

		$sections = WPEXT_Dealpulse_Deal_Fields_Registry::get_all_sections();

		foreach ( $sections as $tab_id => $tab_sections ) {
			foreach ( $tab_sections as $section ) {
				if ( self::is_section_hidden( $section, $settings, $tab_id ) ) {
					continue;
				}

				foreach ( $section['fields'] ?? array() as $field ) {
					if ( empty( $field['required'] ) ) {
						continue;
					}
					if ( self::is_field_hidden_by_depends( $field, $settings, $tab_id ) ) {
						continue;
					}
					$value = $settings[ $tab_id ][ $field['id'] ] ?? '';
					if ( '' === $value || null === $value || false === $value ) {
						$label     = ! empty( $field['label'] ) ? $field['label'] : $field['id'];
						$missing[] = sprintf(
							/* translators: 1: field label, 2: tab id */
							__( '"%1$s" is required in %2$s tab.', 'dealpulse' ),
							$label,
							$tab_id
						);
					}
				}
			}
		}

		if ( ! empty( $missing ) ) {
			return new WP_Error(
				'validation_error',
				__( 'Please fill in all required fields.', 'dealpulse' ),
				array(
					'status'       => 400,
					'field_errors' => $missing,
				)
			);
		}

		$schedule_validation = self::validate_schedule_window( $item );
		if ( is_wp_error( $schedule_validation ) ) {
			return $schedule_validation;
		}

		return true;
	}

	/**
	 * Ensure one-time deal end is after start.
	 *
	 * @param array<string, mixed> $item Sanitized deal.
	 * @return true|WP_Error
	 */
	private static function validate_schedule_window( $item ) {
		$settings = isset( $item['settings'] ) && is_array( $item['settings'] ) ? $item['settings'] : array();
		$schedule = $settings['schedule'] ?? array();

		/**
		 * Filter the schedule types whose fixed start must be before their end.
		 *
		 * @param string[] $types Schedule type IDs.
		 */
		$fixed_types = (array) apply_filters( 'wpext_dealpulse_fixed_window_schedule_types', array( 'one_time' ) );
		if ( ! in_array( $schedule['schedule_type'] ?? 'one_time', $fixed_types, true ) ) {
			return true;
		}

		$start = WPEXT_Dealpulse_Schedule_Resolver::resolve_deal_start_at( $item );
		$end   = WPEXT_Dealpulse_Schedule_Resolver::resolve_deal_end_at( $item );

		if ( '' === $start || '' === $end ) {
			return true;
		}

		$start_ts = WPEXT_Dealpulse_Schedule_Resolver::get_store_timestamp( $start );
		$end_ts   = WPEXT_Dealpulse_Schedule_Resolver::get_store_timestamp( $end );

		if ( $start_ts >= $end_ts ) {
			return new WP_Error(
				'validation_error',
				__( 'End date & time must be after the start date & time.', 'dealpulse' ),
				array(
					'status'       => 400,
					'field_errors' => array(
						__( 'Update the end date so it is later than the start date.', 'dealpulse' ),
					),
				)
			);
		}

		return true;
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $field    Field definition.
	 * @param array<string, mixed> $settings Deal settings.
	 * @param string               $tab_id   Tab id.
	 * @return bool
	 */
	/**
	 * Summary.
	 * @param array<string, mixed> $section  Section definition.
	 * @param array<string, mixed> $settings Deal settings.
	 * @param string               $tab_id   Tab id.
	 * @return bool
	 */
	private static function is_section_hidden( $section, $settings, $tab_id ) {
		if ( ! empty( $section['schedule_type'] ) ) {
			$tab_values   = isset( $settings[ $tab_id ] ) && is_array( $settings[ $tab_id ] ) ? $settings[ $tab_id ] : array();
			$current_type = $tab_values['schedule_type'] ?? 'one_time';
			return $current_type !== $section['schedule_type'];
		}

		if ( empty( $section['depends_on'] ) || ! is_array( $section['depends_on'] ) ) {
			return false;
		}

		return self::is_field_hidden_by_depends(
			array( 'depends_on' => $section['depends_on'] ),
			$settings,
			$tab_id
		);
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $field    Field definition.
	 * @param array<string, mixed> $settings Deal settings.
	 * @param string               $tab_id   Tab id.
	 * @return bool
	 */
	private static function is_field_hidden_by_depends( $field, $settings, $tab_id ) {
		if ( empty( $field['depends_on'] ) || ! is_array( $field['depends_on'] ) ) {
			return false;
		}

		$rules = isset( $field['depends_on']['field'] )
			? array( $field['depends_on'] )
			: (array) $field['depends_on'];

		$tab_values = isset( $settings[ $tab_id ] ) && is_array( $settings[ $tab_id ] )
			? $settings[ $tab_id ]
			: array();

		foreach ( $rules as $rule ) {
			if ( ! is_array( $rule ) || empty( $rule['field'] ) ) {
				continue;
			}
			if ( ! self::depends_rule_matches( $rule, $tab_values ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $rule   Depends rule.
	 * @param array<string, mixed> $values Tab values.
	 * @return bool
	 */
	private static function depends_rule_matches( $rule, $values ) {
		$actual   = $values[ $rule['field'] ] ?? '';
		$expected = $rule['value'] ?? '';
		$operator = $rule['operator'] ?? '==';

		if ( '!=' === $operator ) {
			return ! self::depends_values_match( $actual, $expected );
		}
		if ( 'contains' === $operator ) {
			if ( is_array( $actual ) ) {
				return in_array( (string) $expected, array_map( 'strval', $actual ), true );
			}
			return false;
		}
		if ( 'in' === $operator && is_array( $expected ) ) {
			return in_array( $actual, $expected, true );
		}

		return self::depends_values_match( $actual, $expected );
	}

	/**
	 * Summary.
	 * @param mixed $actual   Current value.
	 * @param mixed $expected Expected value.
	 * @return bool
	 */
	private static function depends_values_match( $actual, $expected ) {
		if ( is_array( $expected ) ) {
			return in_array( $actual, $expected, true );
		}
		if ( is_bool( $expected ) ) {
			return (bool) $actual === $expected;
		}
		if ( is_array( $actual ) ) {
			return in_array( $expected, $actual, true )
				|| in_array( (string) $expected, array_map( 'strval', $actual ), true );
		}

		return (string) $actual === (string) $expected;
	}

	/**
	 * Summary.
	 * @param int|string $id Deal id.
	 * @return bool|WP_Error
	 */
	public static function delete( $id ) {
		if ( ! self::get( $id ) ) {
			return new WP_Error( 'deal_not_found', __( 'Deal not found.', 'dealpulse' ), array( 'status' => 404 ) );
		}

		$deleted = WPEXT_Dealpulse_Deal_Table::delete( $id );

		if ( ! $deleted ) {
			return new WP_Error( 'db_error', __( 'Could not delete deal.', 'dealpulse' ), array( 'status' => 500 ) );
		}

		if ( class_exists( 'WPEXT_Dealpulse_Deal_Engine' ) ) {
			WPEXT_Dealpulse_Deal_Engine::flush_cache();
		}

		return true;
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $deal Raw deal.
	 * @return array<string, mixed>
	 */
	private static function sanitize_deal( $deal ) {
		$allowed_status = array( 'active', 'inactive' );
		$status         = isset( $deal['status'] ) ? sanitize_key( $deal['status'] ) : 'inactive';
		if ( ! in_array( $status, $allowed_status, true ) ) {
			$status = 'inactive';
		}

		$rules = isset( $deal['rules'] ) && is_array( $deal['rules'] )
			? WPEXT_Dealpulse_Security::sanitize_rule_groups( $deal['rules'] )
			: self::default_rule_groups();
		if ( empty( $rules ) ) {
			$rules = self::default_rule_groups();
		}

		$settings = isset( $deal['settings'] ) && is_array( $deal['settings'] )
			? WPEXT_Dealpulse_Security::sanitize_deal_settings( $deal['settings'] )
			: array();
		$settings = self::sanitize_discount_amount( $settings );

		return array(
			'id'         => isset( $deal['id'] ) ? absint( $deal['id'] ) : 0,
			'title'      => isset( $deal['title'] ) ? sanitize_text_field( $deal['title'] ) : '',
			'status'     => $status,
			'priority'   => isset( $deal['priority'] ) ? absint( $deal['priority'] ) : 10,
			'event'      => isset( $deal['event'] ) ? sanitize_text_field( $deal['event'] ) : '',
			'category'   => isset( $deal['category'] ) ? sanitize_text_field( $deal['category'] ) : '',
			'rules'      => $rules,
			'settings'   => $settings,
			'created_at' => isset( $deal['created_at'] ) ? sanitize_text_field( $deal['created_at'] ) : current_time( 'mysql' ),
			'updated_at' => isset( $deal['updated_at'] ) ? sanitize_text_field( $deal['updated_at'] ) : current_time( 'mysql' ),
		);
	}

	/**
	 * Discount amount is never negative; percentage discounts are clamped to 0..100.
	 *
	 * @param array<string, mixed> $settings Sanitized settings.
	 * @return array<string, mixed>
	 */
	private static function sanitize_discount_amount( $settings ) {
		if ( ! isset( $settings['discount'] ) || ! is_array( $settings['discount'] ) ) {
			return $settings;
		}

		$discount = $settings['discount'];

		foreach ( array( 'discount_amount', 'amount' ) as $key ) {
			if ( ! isset( $discount[ $key ] ) || '' === $discount[ $key ] || ! is_numeric( $discount[ $key ] ) ) {
				continue;
			}

			$amount = max( 0.0, (float) $discount[ $key ] );
			$type   = sanitize_key( (string) ( $discount['discount_type'] ?? 'percentage' ) );

			if ( in_array( $type, array( 'percentage', 'percentage_sale', '' ), true ) ) {
				$amount = min( 100.0, $amount );
			}

			$discount[ $key ] = $amount;
		}

		$settings['discount'] = $discount;

		return $settings;
	}
}
