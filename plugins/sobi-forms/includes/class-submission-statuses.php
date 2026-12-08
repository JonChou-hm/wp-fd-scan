<?php
/**
 * Global submission statuses and per-form pipelines (#064 statuses).
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin tables; table names from Sobiforms_DB only.

/**
 * CRUD for sobiforms_submission_statuses and submission status_id.
 */
final class Sobiforms_Submission_Statuses {

	const MAX_NAME_LENGTH = 100;
	const MAX_SLUG_LENGTH = 64;
	const DEFAULT_COLOR   = '#e63232';
	const SLUG_NEW        = 'new';
	const SLUG_CLOSED     = 'closed';

	/**
	 * Semantic colors for the seeded default pipeline (slug => hex).
	 *
	 * @return array<string, string>
	 */
	private static function provisioned_status_colors() {
		return array(
			self::SLUG_NEW             => '#277da1', // Cerulean — new
			'in-progress'              => '#66418a', // Velvet Orchid — active / open
			'waiting-for-client'       => '#f8961e', // Carrot Orange — waiting
			self::SLUG_CLOSED          => '#646970', // Admin gray — closed
		);
	}

	/**
	 * Colors assigned on first seed (palette slots 0–3) — used to detect unchanged defaults.
	 *
	 * @return array<string, string>
	 */
	private static function legacy_provisioned_seed_colors() {
		$palette = Sobiforms_Submission_Tags::palette();

		return array(
			self::SLUG_NEW       => $palette[0],
			'in-progress'        => $palette[1],
			'waiting-for-client' => $palette[2],
			self::SLUG_CLOSED    => $palette[3],
		);
	}

	/**
	 * @return bool
	 */
	public static function ui_enabled() {
		return Sobiforms_Inbox_Pro_Settings::statuses_enabled();
	}

	/**
	 * @return string
	 */
	public static function table_name() {
		return Sobiforms_DB::statuses_table_name();
	}

	/**
	 * Next unused palette color based on existing statuses.
	 *
	 * @return string
	 */
	public static function next_color() {
		$used = array();
		foreach ( self::list_all() as $status ) {
			$used[] = (string) ( $status['color'] ?? '' );
		}

		return Sobiforms_Submission_Tags::next_palette_color( $used );
	}

	/**
	 * Seed the default pipeline once. Idempotent — never re-adds optional
	 * defaults after the catalog has been customized (only ensures New exists).
	 *
	 * @return void
	 */
	public static function seed_defaults() {
		if ( ! empty( self::list_all() ) ) {
			self::ensure_minimum_pipeline();
			return;
		}

		$colors   = self::provisioned_status_colors();
		$defaults = array(
			array(
				'slug'       => self::SLUG_NEW,
				'name'       => 'New',
				'color'      => $colors[ self::SLUG_NEW ],
				'sort_order' => 0,
			),
			array(
				'slug'       => 'in-progress',
				'name'       => 'In Progress',
				'color'      => $colors['in-progress'],
				'sort_order' => 1,
			),
			array(
				'slug'       => 'waiting-for-client',
				'name'       => 'Waiting for client',
				'color'      => $colors['waiting-for-client'],
				'sort_order' => 2,
			),
			array(
				'slug'       => self::SLUG_CLOSED,
				'name'       => 'Closed',
				'color'      => $colors[ self::SLUG_CLOSED ],
				'sort_order' => 3,
			),
		);

		foreach ( $defaults as $status ) {
			self::insert_row( $status );
		}
	}

	/**
	 * Ensure the catalog always has a New status.
	 *
	 * @return void
	 */
	public static function ensure_minimum_pipeline() {
		if ( self::get_by_slug( self::SLUG_NEW ) ) {
			return;
		}

		$colors = self::provisioned_status_colors();
		self::insert_row(
			array(
				'slug'       => self::SLUG_NEW,
				'name'       => 'New',
				'color'      => $colors[ self::SLUG_NEW ],
				'sort_order' => 0,
			)
		);
	}

	/**
	 * Update provisioned default status colors when they still match the original seed palette.
	 *
	 * @return void
	 */
	public static function refresh_provisioned_status_colors() {
		$target = self::provisioned_status_colors();
		$legacy = self::legacy_provisioned_seed_colors();

		foreach ( self::list_all() as $status ) {
			$slug = (string) ( $status['slug'] ?? '' );
			if ( ! isset( $target[ $slug ], $legacy[ $slug ] ) ) {
				continue;
			}

			$current = strtolower(
				Sobiforms_Submission_Tags::sanitize_color( (string) ( $status['color'] ?? '' ) )
			);
			$legacy_color = strtolower( Sobiforms_Submission_Tags::sanitize_color( $legacy[ $slug ] ) );
			$new_color    = strtolower( Sobiforms_Submission_Tags::sanitize_color( $target[ $slug ] ) );

			if ( $current === $new_color || $current !== $legacy_color ) {
				continue;
			}

			self::update( (int) $status['id'], array( 'color' => $target[ $slug ] ) );
		}
	}

	/**
	 * Assign the default status to rows that have none.
	 *
	 * @return void
	 */
	public static function backfill_submission_status_ids() {
		$default_id = self::default_status_id();
		if ( ! $default_id ) {
			return;
		}

		global $wpdb;
		$table = Sobiforms_DB::table_name();

		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET status_id = %d WHERE status_id = 0",
				$default_id
			)
		);
	}

	/**
	 * @return int
	 */
	public static function default_status_id() {
		$status = self::get_by_slug( self::SLUG_NEW );
		return $status ? (int) $status['id'] : 0;
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public static function list_all() {
		global $wpdb;
		$table = self::table_name();

		$rows = $wpdb->get_results(
			"SELECT * FROM {$table} ORDER BY sort_order ASC, id ASC",
			ARRAY_A
		);

		if ( ! is_array( $rows ) ) {
			return array();
		}

		return array_map( array( __CLASS__, 'normalize_row' ), $rows );
	}

	/**
	 * @param int $status_id Status ID.
	 * @return array<string, mixed>|null
	 */
	public static function get_by_id( $status_id ) {
		$status_id = absint( $status_id );
		if ( ! $status_id ) {
			return null;
		}

		global $wpdb;
		$table = self::table_name();
		$row   = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $status_id ),
			ARRAY_A
		);

		return is_array( $row ) ? self::normalize_row( $row ) : null;
	}

	/**
	 * @param string $slug Status slug.
	 * @return array<string, mixed>|null
	 */
	public static function get_by_slug( $slug ) {
		$slug = sanitize_key( (string) $slug );
		if ( '' === $slug ) {
			return null;
		}

		global $wpdb;
		$table = self::table_name();
		$row   = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE slug = %s", $slug ),
			ARRAY_A
		);

		return is_array( $row ) ? self::normalize_row( $row ) : null;
	}

	/**
	 * Find a status by display name (case-insensitive).
	 *
	 * @param string $name       Display name.
	 * @param int    $exclude_id Status ID to ignore.
	 * @return array<string, mixed>|null
	 */
	public static function get_by_name( $name, $exclude_id = 0 ) {
		$name = self::sanitize_name( $name );
		if ( '' === $name ) {
			return null;
		}

		global $wpdb;
		$table      = self::table_name();
		$exclude_id = absint( $exclude_id );

		if ( $exclude_id ) {
			$row = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM {$table} WHERE LOWER(name) = LOWER(%s) AND id <> %d LIMIT 1",
					$name,
					$exclude_id
				),
				ARRAY_A
			);
		} else {
			$row = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM {$table} WHERE LOWER(name) = LOWER(%s) LIMIT 1",
					$name
				),
				ARRAY_A
			);
		}

		return is_array( $row ) ? self::normalize_row( $row ) : null;
	}

	/**
	 * @param string $name  Display name.
	 * @param string $color Optional hex.
	 * @return array<string, mixed>|null
	 */
	public static function create( $name, $color = '' ) {
		$name = self::sanitize_name( $name );
		if ( '' === $name ) {
			return null;
		}

		$existing = self::get_by_name( $name );
		if ( $existing ) {
			return $existing;
		}

		$previous_ids = array_map(
			static function ( $status ) {
				return (int) $status['id'];
			},
			self::list_all()
		);

		$sort = 0;
		foreach ( self::list_all() as $status ) {
			$sort = max( $sort, (int) $status['sort_order'] + 1 );
		}

		$id = null;
		for ( $attempt = 0; $attempt < 8; $attempt++ ) {
			$slug = self::generate_unique_slug( $name );
			$id   = self::insert_row(
				array(
					'slug'       => $slug,
					'name'       => $name,
					'color'      => Sobiforms_Submission_Tags::sanitize_color( $color ? $color : self::next_color() ),
					'sort_order' => $sort,
				)
			);
			if ( $id ) {
				break;
			}
			if ( self::get_by_slug( $slug ) ) {
				continue;
			}
			break;
		}

		if ( ! $id ) {
			return null;
		}

		// Keep the new status off every form until it is opted in per pipeline.
		self::pin_inheriting_forms_to_statuses( $previous_ids );

		return self::get_by_id( $id );
	}

	/**
	 * Freeze forms that still inherit the global catalog onto an explicit subset.
	 *
	 * Used when a new catalog status is created so it is not auto-enabled on
	 * every form. Forms already on a custom pipeline are left unchanged.
	 *
	 * @param int[] $status_ids Status IDs to keep enabled.
	 * @return void
	 */
	private static function pin_inheriting_forms_to_statuses( array $status_ids ) {
		$status_ids = array_values(
			array_unique(
				array_filter(
					array_map( 'absint', $status_ids )
				)
			)
		);
		if ( empty( $status_ids ) ) {
			return;
		}

		global $wpdb;
		$table = Sobiforms_DB::forms_table_name();
		$rows  = $wpdb->get_results(
			"SELECT id, inbox_status_config FROM {$table}",
			ARRAY_A
		);

		if ( ! is_array( $rows ) ) {
			return;
		}

		foreach ( $rows as $row ) {
			$form_id = absint( $row['id'] ?? 0 );
			if ( ! $form_id ) {
				continue;
			}

			$decoded = is_string( $row['inbox_status_config'] ?? null )
				? json_decode( (string) $row['inbox_status_config'], true )
				: null;
			$config  = self::normalize_form_config( is_array( $decoded ) ? $decoded : array() );

			// Custom pipelines already opt in explicitly — leave them alone.
			if ( 'custom' === $config['mode'] && ! empty( $config['status_ids'] ) ) {
				continue;
			}

			self::save_form_config(
				$form_id,
				array(
					'mode'       => 'custom',
					'status_ids' => $status_ids,
				)
			);
		}
	}

	/**
	 * @param int                  $status_id Status ID.
	 * @param array<string, mixed> $fields    name, color.
	 * @return array<string, mixed>|null
	 */
	public static function update( $status_id, array $fields ) {
		$status = self::get_by_id( $status_id );
		if ( ! $status ) {
			return null;
		}

		$data   = array();
		$format = array();

		if ( array_key_exists( 'name', $fields ) ) {
			$name = self::sanitize_name( (string) $fields['name'] );
			if ( '' === $name ) {
				return null;
			}
			if ( self::get_by_name( $name, (int) $status['id'] ) ) {
				return null;
			}
			$data['name'] = $name;
			$format[]     = '%s';
		}

		if ( array_key_exists( 'color', $fields ) ) {
			$data['color'] = Sobiforms_Submission_Tags::sanitize_color( (string) $fields['color'] );
			$format[]      = '%s';
		}

		if ( empty( $data ) ) {
			return $status;
		}

		global $wpdb;
		$wpdb->update(
			self::table_name(),
			$data,
			array( 'id' => (int) $status['id'] ),
			$format,
			array( '%d' )
		);

		return self::get_by_id( (int) $status['id'] );
	}

	/**
	 * Move a status up or down in sort_order.
	 *
	 * @param int    $status_id Status ID.
	 * @param string $direction up|down.
	 * @return bool
	 */
	public static function move( $status_id, $direction ) {
		$status_id = absint( $status_id );
		$status    = self::get_by_id( $status_id );
		if ( ! $status || self::SLUG_NEW === $status['slug'] ) {
			return false;
		}

		$statuses = self::list_all();
		$index    = null;
		foreach ( $statuses as $i => $row ) {
			if ( (int) $row['id'] === $status_id ) {
				$index = $i;
				break;
			}
		}

		if ( null === $index ) {
			return false;
		}

		$swap = 'up' === $direction ? $index - 1 : $index + 1;
		if ( ! isset( $statuses[ $swap ] ) ) {
			return false;
		}

		// Never swap with the locked default "New" status.
		if ( self::SLUG_NEW === $statuses[ $swap ]['slug'] ) {
			return false;
		}

		global $wpdb;
		$table = self::table_name();
		$wpdb->update(
			$table,
			array( 'sort_order' => (int) $statuses[ $swap ]['sort_order'] ),
			array( 'id' => (int) $statuses[ $index ]['id'] ),
			array( '%d' ),
			array( '%d' )
		);
		$wpdb->update(
			$table,
			array( 'sort_order' => (int) $statuses[ $index ]['sort_order'] ),
			array( 'id' => (int) $statuses[ $swap ]['id'] ),
			array( '%d' ),
			array( '%d' )
		);

		return true;
	}

	/**
	 * Persist an explicit status order (drag-and-drop).
	 * The default "New" status is always forced to sort_order 0.
	 *
	 * @param array<int> $ordered_ids Status IDs in desired order.
	 * @return bool
	 */
	public static function reorder( $ordered_ids ) {
		$ordered_ids = array_values( array_filter( array_map( 'absint', (array) $ordered_ids ) ) );
		if ( empty( $ordered_ids ) ) {
			return false;
		}

		$existing   = self::list_all();
		$default_id = self::default_status_id();
		$known      = array();
		foreach ( $existing as $status ) {
			$known[ (int) $status['id'] ] = true;
		}

		$seen  = array();
		$final = array();
		foreach ( $ordered_ids as $id ) {
			if ( ! isset( $known[ $id ] ) || isset( $seen[ $id ] ) ) {
				continue;
			}
			if ( $default_id && $id === $default_id ) {
				continue;
			}
			$seen[ $id ] = true;
			$final[]     = $id;
		}

		foreach ( $existing as $status ) {
			$id = (int) $status['id'];
			if ( $default_id && $id === $default_id ) {
				continue;
			}
			if ( ! isset( $seen[ $id ] ) ) {
				$final[] = $id;
			}
		}

		if ( $default_id ) {
			array_unshift( $final, $default_id );
		}

		if ( empty( $final ) ) {
			return false;
		}

		global $wpdb;
		$table = self::table_name();
		foreach ( $final as $sort_order => $id ) {
			$wpdb->update(
				$table,
				array( 'sort_order' => (int) $sort_order ),
				array( 'id' => (int) $id ),
				array( '%d' ),
				array( '%d' )
			);
		}

		return true;
	}

	/**
	 * Ensure the default "New" status is sort_order 0.
	 *
	 * @return void
	 */
	public static function ensure_default_first() {
		self::ensure_minimum_pipeline();

		$default_id = self::default_status_id();
		if ( ! $default_id ) {
			return;
		}

		$statuses = self::list_all();
		if ( empty( $statuses ) || (int) $statuses[0]['id'] === $default_id ) {
			return;
		}

		$ids = array();
		foreach ( $statuses as $status ) {
			$ids[] = (int) $status['id'];
		}
		self::reorder( $ids );
	}

	/**
	 * Whether a status may be deleted (not New).
	 *
	 * @param int $status_id Status ID.
	 * @return bool
	 */
	public static function can_delete( $status_id ) {
		$status = self::get_by_id( $status_id );
		if ( ! $status || self::SLUG_NEW === $status['slug'] ) {
			return false;
		}

		return true;
	}

	/**
	 * How many submissions currently use this status.
	 *
	 * @param int $status_id Status ID.
	 * @return int
	 */
	public static function count_submissions( $status_id ) {
		$status_id = absint( $status_id );
		if ( ! $status_id ) {
			return 0;
		}

		global $wpdb;
		$subs  = Sobiforms_DB::table_name();
		$count = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$subs} WHERE status_id = %d",
				$status_id
			)
		);

		return absint( $count );
	}

	/**
	 * Delete a custom status and reassign its submissions.
	 *
	 * @param int $status_id       Status ID to delete.
	 * @param int $reassign_to_id  Target status ID. Falls back to New when missing/invalid.
	 * @return bool
	 */
	public static function delete( $status_id, $reassign_to_id = 0 ) {
		if ( ! self::can_delete( $status_id ) ) {
			return false;
		}

		$status         = self::get_by_id( $status_id );
		$default_id     = self::default_status_id();
		$reassign_to_id = absint( $reassign_to_id );
		$target         = $reassign_to_id ? self::get_by_id( $reassign_to_id ) : null;

		if ( ! $target || (int) $target['id'] === (int) $status['id'] ) {
			$reassign_to_id = $default_id;
		}

		if ( ! $reassign_to_id || $reassign_to_id === (int) $status['id'] ) {
			return false;
		}

		global $wpdb;
		$subs = Sobiforms_DB::table_name();
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$subs} SET status_id = %d WHERE status_id = %d",
				$reassign_to_id,
				(int) $status['id']
			)
		);

		self::remove_status_from_form_configs( (int) $status['id'] );

		$deleted = $wpdb->delete(
			self::table_name(),
			array( 'id' => (int) $status['id'] ),
			array( '%d' )
		);

		return false !== $deleted && (int) $deleted > 0;
	}

	/**
	 * Drop a status id from every form's custom pipeline.
	 *
	 * @param int $status_id Status ID.
	 * @return void
	 */
	private static function remove_status_from_form_configs( $status_id ) {
		$status_id = absint( $status_id );
		if ( ! $status_id ) {
			return;
		}

		global $wpdb;
		$table = Sobiforms_DB::forms_table_name();
		$rows  = $wpdb->get_results(
			"SELECT id, inbox_status_config FROM {$table} WHERE inbox_status_config != '' AND inbox_status_config IS NOT NULL",
			ARRAY_A
		);

		if ( ! is_array( $rows ) ) {
			return;
		}

		foreach ( $rows as $row ) {
			$decoded = json_decode( (string) ( $row['inbox_status_config'] ?? '' ), true );
			if ( ! is_array( $decoded ) || empty( $decoded['status_ids'] ) || ! is_array( $decoded['status_ids'] ) ) {
				continue;
			}

			$ids = array_values(
				array_filter(
					array_map( 'absint', $decoded['status_ids'] ),
					static function ( $id ) use ( $status_id ) {
						return $id && $id !== $status_id;
					}
				)
			);

			if ( $ids === array_map( 'absint', $decoded['status_ids'] ) ) {
				continue;
			}

			self::save_form_config(
				(int) $row['id'],
				array(
					'mode'       => $decoded['mode'] ?? 'inherit',
					'status_ids' => $ids,
				)
			);
		}
	}

	/**
	 * @param int $form_id Form ID.
	 * @return array{mode: string, status_ids: int[]}
	 */
	public static function get_form_config( $form_id ) {
		$form_id = absint( $form_id );
		if ( ! $form_id ) {
			return self::default_form_config();
		}

		global $wpdb;
		$table = Sobiforms_DB::forms_table_name();
		$raw   = $wpdb->get_var(
			$wpdb->prepare( "SELECT inbox_status_config FROM {$table} WHERE id = %d", $form_id )
		);

		$decoded = is_string( $raw ) ? json_decode( $raw, true ) : null;
		return self::normalize_form_config( is_array( $decoded ) ? $decoded : array() );
	}

	/**
	 * @param int                  $form_id Form ID.
	 * @param array<string, mixed> $config  mode + status_ids.
	 * @return bool
	 */
	public static function save_form_config( $form_id, array $config ) {
		$form_id = absint( $form_id );
		if ( ! $form_id ) {
			return false;
		}

		$normalized = self::normalize_form_config( $config );
		$json       = wp_json_encode( $normalized );
		if ( ! is_string( $json ) ) {
			return false;
		}

		global $wpdb;
		$updated = $wpdb->update(
			Sobiforms_DB::forms_table_name(),
			array( 'inbox_status_config' => $json ),
			array( 'id' => $form_id ),
			array( '%s' ),
			array( '%d' )
		);

		if ( false === $updated ) {
			return false;
		}

		Sobiforms_Form_Repository::flush_form_cache( $form_id );
		return true;
	}

	/**
	 * Statuses allowed on a form (custom subset or the full catalog).
	 *
	 * @param int $form_id Form ID. 0 = full catalog.
	 * @return array<int, array<string, mixed>>
	 */
	public static function pipeline_for_form( $form_id ) {
		$catalog = self::list_all();
		$form_id = absint( $form_id );
		if ( ! $form_id ) {
			return $catalog;
		}

		$config = self::get_form_config( $form_id );
		if ( 'custom' !== $config['mode'] || empty( $config['status_ids'] ) ) {
			return $catalog;
		}

		$allowed = array_fill_keys( $config['status_ids'], true );
		$pipeline = array();
		foreach ( $catalog as $status ) {
			if ( isset( $allowed[ (int) $status['id'] ] ) ) {
				$pipeline[] = $status;
			}
		}

		return ! empty( $pipeline ) ? $pipeline : $catalog;
	}

	/**
	 * @param int $submission_id Submission ID.
	 * @param int $status_id     Target status.
	 * @return bool
	 */
	public static function set_submission_status( $submission_id, $status_id ) {
		$submission_id = absint( $submission_id );
		$status_id     = absint( $status_id );
		if ( ! $submission_id || ! $status_id ) {
			return false;
		}

		$row = Sobiforms_Submission_Store::get_by_id( $submission_id );
		if ( ! $row ) {
			return false;
		}

		$next = self::get_by_id( $status_id );
		if ( ! $next || ! self::status_allowed_for_form( (int) $row['form_id'], $status_id ) ) {
			return false;
		}

		$current_id = absint( $row['status_id'] ?? 0 );
		if ( $current_id === $status_id ) {
			return true;
		}

		global $wpdb;
		$updated = $wpdb->update(
			Sobiforms_DB::table_name(),
			array( 'status_id' => $status_id ),
			array( 'id' => $submission_id ),
			array( '%d' ),
			array( '%d' )
		);

		if ( false === $updated ) {
			return false;
		}

		$previous = $current_id ? self::get_by_id( $current_id ) : null;
		$actor    = Sobiforms_Inbox_Actor::current();
		Sobiforms_Submission_Timeline::insert_event(
			$submission_id,
			Sobiforms_Submission_Timeline::EVENT_STATUS,
			array_merge(
				array(
					'from_status_id' => $previous ? (int) $previous['id'] : 0,
					'to_status_id'   => (int) $next['id'],
					'from_label'     => $previous ? (string) $previous['name'] : '',
					'to_label'       => (string) $next['name'],
					'from_color'     => $previous ? (string) $previous['color'] : '',
					'to_color'       => (string) $next['color'],
				),
				Sobiforms_Inbox_Actor::author_payload_fields( $actor )
			),
			Sobiforms_Inbox_Actor::timeline_user_id( $actor )
		);

		return true;
	}

	/**
	 * @param int[] $submission_ids Submission IDs.
	 * @param int   $status_id      Target status.
	 * @return int Updated count.
	 */
	public static function bulk_set( array $submission_ids, $status_id ) {
		$count = 0;
		foreach ( $submission_ids as $submission_id ) {
			if ( self::set_submission_status( (int) $submission_id, $status_id ) ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * @param mixed $raw Status ID.
	 * @return string
	 */
	public static function parse_filter( $raw ) {
		$id = absint( $raw );
		return $id > 0 ? (string) $id : '';
	}

	/**
	 * @param array<string, mixed> $config Raw config.
	 * @return array{mode: string, status_ids: int[]}
	 */
	public static function normalize_form_config( array $config ) {
		$mode = isset( $config['mode'] ) ? sanitize_key( (string) $config['mode'] ) : 'inherit';
		if ( 'custom' !== $mode ) {
			$mode = 'inherit';
		}

		$ids = array();
		if ( isset( $config['status_ids'] ) && is_array( $config['status_ids'] ) ) {
			foreach ( $config['status_ids'] as $id ) {
				$id = absint( $id );
				if ( $id ) {
					$ids[] = $id;
				}
			}
		}

		$ids = array_values( array_unique( $ids ) );
		if ( 'custom' === $mode && empty( $ids ) ) {
			$mode = 'inherit';
		}

		return array(
			'mode'       => $mode,
			'status_ids' => $ids,
		);
	}

	/**
	 * @param array<string, mixed> $status Status row.
	 * @return array<string, mixed>
	 */
	public static function serialize_status( array $status ) {
		return array(
			'id'    => (int) ( $status['id'] ?? 0 ),
			'slug'  => (string) ( $status['slug'] ?? '' ),
			'name'  => (string) ( $status['name'] ?? '' ),
			'color' => (string) ( $status['color'] ?? self::DEFAULT_COLOR ),
		);
	}

	/**
	 * @param array<int, array<string, mixed>> $statuses Status rows.
	 * @return array<int, array<string, mixed>>
	 */
	public static function serialize_statuses( array $statuses ) {
		return array_map( array( __CLASS__, 'serialize_status' ), $statuses );
	}

	/**
	 * Whether a status is enabled for a form's pipeline.
	 *
	 * @param int $form_id   Form ID.
	 * @param int $status_id Status ID.
	 * @return bool
	 */
	public static function status_allowed_for_form( $form_id, $status_id ) {
		foreach ( self::pipeline_for_form( $form_id ) as $status ) {
			if ( (int) $status['id'] === absint( $status_id ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @return array{mode: string, status_ids: int[]}
	 */
	private static function default_form_config() {
		return array(
			'mode'       => 'inherit',
			'status_ids' => array(),
		);
	}

	/**
	 * @param array<string, mixed> $status Status fields.
	 * @return int Insert ID.
	 */
	private static function insert_row( array $status ) {
		global $wpdb;
		$inserted = $wpdb->insert(
			self::table_name(),
			array(
				'slug'       => sanitize_key( (string) $status['slug'] ),
				'name'       => self::sanitize_name( (string) $status['name'] ),
				'color'      => Sobiforms_Submission_Tags::sanitize_color( (string) $status['color'] ),
				'sort_order' => absint( $status['sort_order'] ?? 0 ),
			),
			array( '%s', '%s', '%s', '%d' )
		);

		return $inserted ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * @param array<string, mixed> $row Raw row.
	 * @return array<string, mixed>
	 */
	private static function normalize_row( array $row ) {
		return array(
			'id'         => (int) ( $row['id'] ?? 0 ),
			'slug'       => sanitize_key( (string) ( $row['slug'] ?? '' ) ),
			'name'       => self::sanitize_name( (string) ( $row['name'] ?? '' ) ),
			'color'      => Sobiforms_Submission_Tags::sanitize_color( (string) ( $row['color'] ?? self::DEFAULT_COLOR ) ),
			'sort_order' => (int) ( $row['sort_order'] ?? 0 ),
		);
	}

	/**
	 * @param string $name Raw name.
	 * @return string
	 */
	private static function sanitize_name( $name ) {
		$name = sanitize_text_field( (string) $name );
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $name, 0, self::MAX_NAME_LENGTH );
		}
		return substr( $name, 0, self::MAX_NAME_LENGTH );
	}

	/**
	 * @param string $name       Display name.
	 * @param int    $exclude_id Status ID to ignore (when renaming).
	 * @return string
	 */
	private static function generate_unique_slug( $name, $exclude_id = 0 ) {
		$base = sanitize_key( sanitize_title( (string) $name ) );
		$base = substr( $base, 0, self::MAX_SLUG_LENGTH );
		if ( '' === $base ) {
			$base = 'status';
		}

		$slug       = $base;
		$i          = 2;
		$exclude_id = absint( $exclude_id );

		while ( self::slug_exists( $slug, $exclude_id ) ) {
			$suffix = '-' . $i;
			$slug   = substr( $base, 0, self::MAX_SLUG_LENGTH - strlen( $suffix ) ) . $suffix;
			++$i;
			if ( $i > 1000 ) {
				$slug = substr( $base, 0, max( 1, self::MAX_SLUG_LENGTH - 9 ) ) . '-' . wp_generate_password( 8, false, false );
				break;
			}
		}

		return $slug;
	}

	/**
	 * @param string $slug       Slug to check.
	 * @param int    $exclude_id Status ID to ignore.
	 * @return bool
	 */
	private static function slug_exists( $slug, $exclude_id = 0 ) {
		$slug = sanitize_key( (string) $slug );
		if ( '' === $slug ) {
			return true;
		}

		$existing = self::get_by_slug( $slug );
		if ( ! $existing ) {
			return false;
		}

		return absint( $exclude_id ) !== (int) ( $existing['id'] ?? 0 );
	}

	/**
	 * Repair duplicate status slugs (keeps lowest id, renames the rest).
	 *
	 * @return int Number of rows renamed.
	 */
	public static function dedupe_slugs() {
		global $wpdb;

		$table = self::table_name();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$dupes = $wpdb->get_col( "SELECT slug FROM {$table} GROUP BY slug HAVING COUNT(*) > 1" );
		if ( ! is_array( $dupes ) || empty( $dupes ) ) {
			return 0;
		}

		$renamed = 0;
		foreach ( $dupes as $slug ) {
			$slug = sanitize_key( (string) $slug );
			if ( '' === $slug ) {
				continue;
			}

			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, name FROM {$table} WHERE slug = %s ORDER BY id ASC",
					$slug
				),
				ARRAY_A
			);
			if ( ! is_array( $rows ) || count( $rows ) < 2 ) {
				continue;
			}

			array_shift( $rows );
			foreach ( $rows as $row ) {
				$id   = absint( $row['id'] ?? 0 );
				$name = (string) ( $row['name'] ?? $slug );
				if ( ! $id ) {
					continue;
				}
				$new_slug = self::generate_unique_slug( $name, $id );
				$updated  = $wpdb->update(
					$table,
					array( 'slug' => $new_slug ),
					array( 'id' => $id ),
					array( '%s' ),
					array( '%d' )
				);
				if ( false !== $updated ) {
					++$renamed;
				}
			}
		}

		return $renamed;
	}
}
