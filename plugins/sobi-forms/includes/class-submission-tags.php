<?php
/**
 * Global submission tags — registry and assignments (#064 tags).
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin tables; table names from Sobiforms_DB only.

/**
 * CRUD for sobiforms_submission_tags and tag assignments.
 */
final class Sobiforms_Submission_Tags {

	const MAX_NAME_LENGTH = 100;
	const MAX_SLUG_LENGTH = 64;
	const DEFAULT_COLOR   = '#a7aaad';

	/**
	 * Color palette for statuses (and legacy tag rows). Tags no longer pick colors in UI.
	 *
	 * @var string[]
	 */
	private static $palette = array(
		'#e63232', // Cinnabar
		'#f3722c', // Pumpkin Spice
		'#f8961e', // Carrot Orange
		'#ffd043', // Golden Pollen
		'#7fc96b', // Moss Green
		'#43aa8b', // Seaweed
		'#277da1', // Cerulean
		'#3b498e', // French Blue
		'#66418a', // Velvet Orchid
	);

	/**
	 * Shared color palette for tags and statuses.
	 *
	 * @return string[]
	 */
	public static function palette() {
		return self::$palette;
	}

	/**
	 * Next palette color not already used, then cycle.
	 *
	 * @param string[] $used_colors Hex colors already in use.
	 * @return string
	 */
	public static function next_palette_color( array $used_colors = array() ) {
		$palette = self::palette();
		$used    = array();
		foreach ( $used_colors as $color ) {
			$normalized = self::sanitize_color( (string) $color );
			$used[ strtolower( $normalized ) ] = true;
		}

		foreach ( $palette as $color ) {
			if ( empty( $used[ strtolower( $color ) ] ) ) {
				return $color;
			}
		}

		return $palette[ count( $used_colors ) % count( $palette ) ];
	}

	/**
	 * Neutral color for new tags (no per-tag palette in UI).
	 *
	 * @return string
	 */
	public static function next_color() {
		return self::DEFAULT_COLOR;
	}

	/**
	 * @return string
	 */
	public static function tags_table_name() {
		return Sobiforms_DB::tags_table_name();
	}

	/**
	 * @return string
	 */
	public static function assignments_table_name() {
		return Sobiforms_DB::tag_assignments_table_name();
	}

	/**
	 * List all tags ordered by name.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function list_all() {
		global $wpdb;
		$table = self::tags_table_name();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			"SELECT * FROM {$table} ORDER BY name ASC, id ASC",
			ARRAY_A
		);

		if ( ! is_array( $rows ) ) {
			return array();
		}

		return array_map( array( __CLASS__, 'normalize_row' ), $rows );
	}

	/**
	 * Tags that are assigned to at least one submission (optional form scope).
	 *
	 * @param int $form_id Filter by form (0 = all forms).
	 * @return array<int, array<string, mixed>>
	 */
	public static function list_with_assignments( $form_id = 0 ) {
		global $wpdb;

		$tags_table  = self::tags_table_name();
		$assignments = self::assignments_table_name();
		$subs_table  = Sobiforms_DB::table_name();
		$form_id     = absint( $form_id );

		$sql = "SELECT DISTINCT t.* FROM {$tags_table} t
			INNER JOIN {$assignments} a ON a.tag_id = t.id
			INNER JOIN {$subs_table} s ON s.id = a.submission_id";
		$args = array();

		if ( $form_id ) {
			$sql   .= ' WHERE s.form_id = %d';
			$args[] = $form_id;
		}

		$sql .= ' ORDER BY t.name ASC, t.id ASC';

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = empty( $args )
			? $wpdb->get_results( $sql, ARRAY_A )
			: $wpdb->get_results( $wpdb->prepare( $sql, ...$args ), ARRAY_A );

		if ( ! is_array( $rows ) ) {
			return array();
		}

		return array_map( array( __CLASS__, 'normalize_row' ), $rows );
	}

	/**
	 * Tags for inbox filter chips — assigned tags plus the active filter tag when set.
	 *
	 * @param int $form_id         Inbox form filter (0 = all).
	 * @param int $active_tag_id   Tag ID from URL filter to keep visible when selected.
	 * @return array<int, array<string, mixed>>
	 */
	public static function list_for_inbox_filter_chips( $form_id = 0, $active_tag_id = 0 ) {
		$tags    = self::list_with_assignments( $form_id );
		$by_id   = array();
		foreach ( $tags as $tag ) {
			$by_id[ (int) ( $tag['id'] ?? 0 ) ] = $tag;
		}

		$active_tag_id = absint( $active_tag_id );
		if ( $active_tag_id && ! isset( $by_id[ $active_tag_id ] ) ) {
			$active = self::get_by_id( $active_tag_id );
			if ( $active ) {
				$tags[] = $active;
			}
		}

		return $tags;
	}

	/**
	 * @param int $tag_id Tag ID.
	 * @return array<string, mixed>|null
	 */
	public static function get_by_id( $tag_id ) {
		$tag_id = absint( $tag_id );
		if ( ! $tag_id ) {
			return null;
		}

		global $wpdb;
		$table = self::tags_table_name();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $tag_id ),
			ARRAY_A
		);

		return is_array( $row ) ? self::normalize_row( $row ) : null;
	}

	/**
	 * @param string $slug Tag slug.
	 * @return array<string, mixed>|null
	 */
	public static function get_by_slug( $slug ) {
		$slug = sanitize_key( (string) $slug );
		if ( '' === $slug ) {
			return null;
		}

		global $wpdb;
		$table = self::tags_table_name();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE slug = %s", $slug ),
			ARRAY_A
		);

		return is_array( $row ) ? self::normalize_row( $row ) : null;
	}

	/**
	 * Find a tag by display name (case-insensitive).
	 *
	 * @param string $name       Display name.
	 * @param int    $exclude_id Tag ID to ignore.
	 * @return array<string, mixed>|null
	 */
	public static function get_by_name( $name, $exclude_id = 0 ) {
		$name = self::sanitize_name( $name );
		if ( '' === $name ) {
			return null;
		}

		global $wpdb;
		$table      = self::tags_table_name();
		$exclude_id = absint( $exclude_id );

		if ( $exclude_id ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$row = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM {$table} WHERE LOWER(name) = LOWER(%s) AND id <> %d LIMIT 1",
					$name,
					$exclude_id
				),
				ARRAY_A
			);
		} else {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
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
	 * Create a global tag with auto slug (fixed neutral color).
	 *
	 * @param string      $name  Display name.
	 * @param string|null $color Ignored — tags use {@see DEFAULT_COLOR}.
	 * @return array<string, mixed>|null
	 */
	public static function create( $name, $color = null ) {
		$name = self::sanitize_name( $name );
		if ( '' === $name ) {
			return null;
		}

		$existing = self::get_by_name( $name );
		if ( $existing ) {
			return $existing;
		}

		unset( $color );
		$stored_color = self::DEFAULT_COLOR;

		global $wpdb;

		for ( $attempt = 0; $attempt < 8; $attempt++ ) {
			$slug = self::generate_unique_slug( $name );

			$inserted = $wpdb->insert(
				self::tags_table_name(),
				array(
					'slug'  => $slug,
					'name'  => $name,
					'color' => $stored_color,
				),
				array( '%s', '%s', '%s' )
			);

			if ( $inserted ) {
				return self::get_by_id( (int) $wpdb->insert_id );
			}

			// Duplicate slug race (or missing unique index) — try the next suffix.
			if ( false === $inserted && self::get_by_slug( $slug ) ) {
				continue;
			}

			break;
		}

		return null;
	}

	/**
	 * Update tag name. Color changes are ignored (tags are neutral gray in UI).
	 *
	 * @param int         $tag_id Tag ID.
	 * @param string|null $name   New name (null = unchanged).
	 * @param string|null $color  Ignored.
	 * @return array<string, mixed>|null
	 */
	public static function update( $tag_id, $name = null, $color = null ) {
		unset( $color );
		$tag = self::get_by_id( $tag_id );
		if ( ! $tag ) {
			return null;
		}

		$fields = array();
		$format = array();

		if ( null !== $name ) {
			$sanitized = self::sanitize_name( $name );
			if ( '' === $sanitized ) {
				return null;
			}
			if ( self::get_by_name( $sanitized, (int) $tag['id'] ) ) {
				return null;
			}
			$fields['name'] = $sanitized;
			$format[]       = '%s';
		}

		if ( empty( $fields ) ) {
			return $tag;
		}

		global $wpdb;

		$updated = $wpdb->update(
			self::tags_table_name(),
			$fields,
			array( 'id' => (int) $tag['id'] ),
			$format,
			array( '%d' )
		);

		if ( false === $updated ) {
			return null;
		}

		return self::get_by_id( (int) $tag['id'] );
	}

	/**
	 * Delete a tag and all assignments.
	 *
	 * @param int $tag_id Tag ID.
	 * @return bool
	 */
	public static function delete( $tag_id ) {
		$tag_id = absint( $tag_id );
		if ( ! $tag_id || ! self::get_by_id( $tag_id ) ) {
			return false;
		}

		global $wpdb;

		$wpdb->delete(
			self::assignments_table_name(),
			array( 'tag_id' => $tag_id ),
			array( '%d' )
		);

		$deleted = $wpdb->delete(
			self::tags_table_name(),
			array( 'id' => $tag_id ),
			array( '%d' )
		);

		return false !== $deleted;
	}

	/**
	 * Apply a tag to a submission (idempotent).
	 *
	 * @param int $submission_id Submission ID.
	 * @param int $tag_id        Tag ID.
	 * @return bool True when assigned or already assigned.
	 */
	public static function apply_to_submission( $submission_id, $tag_id ) {
		$submission_id = absint( $submission_id );
		$tag_id        = absint( $tag_id );

		if ( ! $submission_id || ! $tag_id ) {
			return false;
		}

		$tag = self::get_by_id( $tag_id );
		if ( ! $tag || ! Sobiforms_Submission_Store::get_by_id( $submission_id ) ) {
			return false;
		}

		if ( self::submission_has_tag( $submission_id, $tag_id ) ) {
			return true;
		}

		global $wpdb;

		$inserted = $wpdb->insert(
			self::assignments_table_name(),
			array(
				'submission_id' => $submission_id,
				'tag_id'        => $tag_id,
			),
			array( '%d', '%d' )
		);

		if ( ! $inserted ) {
			return false;
		}

		self::log_tag_event( $submission_id, 'added', $tag );

		return true;
	}

	/**
	 * Remove a tag from a submission.
	 *
	 * @param int $submission_id Submission ID.
	 * @param int $tag_id        Tag ID.
	 * @return bool
	 */
	public static function remove_from_submission( $submission_id, $tag_id ) {
		$submission_id = absint( $submission_id );
		$tag_id        = absint( $tag_id );

		if ( ! $submission_id || ! $tag_id ) {
			return false;
		}

		$tag = self::get_by_id( $tag_id );
		if ( ! $tag || ! self::submission_has_tag( $submission_id, $tag_id ) ) {
			return false;
		}

		global $wpdb;

		$deleted = $wpdb->delete(
			self::assignments_table_name(),
			array(
				'submission_id' => $submission_id,
				'tag_id'        => $tag_id,
			),
			array( '%d', '%d' )
		);

		if ( ! $deleted ) {
			return false;
		}

		self::log_tag_event( $submission_id, 'removed', $tag );

		return true;
	}

	/**
	 * Bulk apply a tag to submissions.
	 *
	 * @param int[] $submission_ids Submission IDs.
	 * @param int   $tag_id         Tag ID.
	 * @return int Number of submissions updated.
	 */
	public static function bulk_apply( array $submission_ids, $tag_id ) {
		$count = 0;
		foreach ( array_unique( array_map( 'absint', $submission_ids ) ) as $submission_id ) {
			if ( $submission_id && self::apply_to_submission( $submission_id, $tag_id ) ) {
				++$count;
			}
		}

		return $count;
	}

	/**
	 * Bulk remove a tag from submissions.
	 *
	 * @param int[] $submission_ids Submission IDs.
	 * @param int   $tag_id         Tag ID.
	 * @return int Number of submissions updated.
	 */
	public static function bulk_remove( array $submission_ids, $tag_id ) {
		$count = 0;
		foreach ( array_unique( array_map( 'absint', $submission_ids ) ) as $submission_id ) {
			if ( $submission_id && self::remove_from_submission( $submission_id, $tag_id ) ) {
				++$count;
			}
		}

		return $count;
	}

	/**
	 * Tags assigned to one submission.
	 *
	 * @param int $submission_id Submission ID.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_for_submission( $submission_id ) {
		$submission_id = absint( $submission_id );
		if ( ! $submission_id ) {
			return array();
		}

		global $wpdb;
		$tags_table = self::tags_table_name();
		$assign     = self::assignments_table_name();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT t.* FROM {$tags_table} t
				INNER JOIN {$assign} a ON a.tag_id = t.id
				WHERE a.submission_id = %d
				ORDER BY t.name ASC, t.id ASC",
				$submission_id
			),
			ARRAY_A
		);

		if ( ! is_array( $rows ) ) {
			return array();
		}

		return array_map( array( __CLASS__, 'normalize_row' ), $rows );
	}

	/**
	 * Batch-load tags for list rows.
	 *
	 * @param int[] $submission_ids Submission IDs.
	 * @return array<int, array<int, array<string, mixed>>>
	 */
	public static function map_for_submissions( array $submission_ids ) {
		$submission_ids = array_values(
			array_unique(
				array_filter( array_map( 'absint', $submission_ids ) )
			)
		);

		$map = array();
		foreach ( $submission_ids as $submission_id ) {
			$map[ $submission_id ] = array();
		}

		if ( empty( $submission_ids ) ) {
			return $map;
		}

		global $wpdb;
		$tags_table = self::tags_table_name();
		$assign     = self::assignments_table_name();
		$placeholders = implode( ',', array_fill( 0, count( $submission_ids ), '%d' ) );

		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- IN (%d,%d,…) built from count; table names already covered by file-level disable.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT a.submission_id, t.* FROM {$assign} a
				INNER JOIN {$tags_table} t ON t.id = a.tag_id
				WHERE a.submission_id IN ({$placeholders})
				ORDER BY t.name ASC, t.id ASC",
				...$submission_ids
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

		if ( ! is_array( $rows ) ) {
			return $map;
		}

		foreach ( $rows as $row ) {
			$submission_id = (int) ( $row['submission_id'] ?? 0 );
			if ( ! $submission_id ) {
				continue;
			}

			unset( $row['submission_id'] );
			$map[ $submission_id ][] = self::normalize_row( $row );
		}

		return $map;
	}

	/**
	 * Serialize a tag row for inbox JSON.
	 *
	 * @param array<string, mixed> $tag Tag row.
	 * @return array<string, mixed>
	 */
	public static function serialize_tag( array $tag ) {
		return array(
			'id'    => (int) ( $tag['id'] ?? 0 ),
			'slug'  => (string) ( $tag['slug'] ?? '' ),
			'name'  => (string) ( $tag['name'] ?? '' ),
			'color' => (string) ( $tag['color'] ?? self::DEFAULT_COLOR ),
		);
	}

	/**
	 * @param array<int, array<string, mixed>> $tags Tag rows.
	 * @return array<int, array<string, mixed>>
	 */
	public static function serialize_tags( array $tags ) {
		return array_map( array( __CLASS__, 'serialize_tag' ), $tags );
	}

	/**
	 * @param string $name Raw name.
	 * @return string
	 */
	public static function sanitize_name( $name ) {
		$name = sanitize_text_field( (string) $name );
		if ( strlen( $name ) > self::MAX_NAME_LENGTH ) {
			$name = substr( $name, 0, self::MAX_NAME_LENGTH );
		}

		return trim( $name );
	}

	/**
	 * @param string $color Raw hex (#rgb / #rrggbb) or rgb(). Always returns #rrggbb.
	 * @return string
	 */
	public static function sanitize_color( $color ) {
		$color = trim( (string) $color );
		if ( '' === $color ) {
			return self::DEFAULT_COLOR;
		}

		$hex = sanitize_hex_color( $color );
		if ( $hex ) {
			return $hex;
		}

		// Expand #rgb shorthand when sanitize_hex_color rejects it.
		if ( preg_match( '/^#([0-9a-fA-F]{3})$/', $color, $m ) ) {
			$raw      = $m[1];
			$expanded = $raw[0] . $raw[0] . $raw[1] . $raw[1] . $raw[2] . $raw[2];
			$hex      = sanitize_hex_color( '#' . $expanded );
			if ( $hex ) {
				return $hex;
			}
		}

		if ( preg_match(
			'/^rgb\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})\s*\)$/i',
			$color,
			$m
		) ) {
			$r = min( 255, max( 0, (int) $m[1] ) );
			$g = min( 255, max( 0, (int) $m[2] ) );
			$b = min( 255, max( 0, (int) $m[3] ) );
			return sprintf( '#%02x%02x%02x', $r, $g, $b );
		}

		return self::DEFAULT_COLOR;
	}

	/**
	 * Pick the next palette color for a new tag (unused first, then cycle).
	 *
	 * @param string $slug Unused; kept for backward compatibility.
	 * @return string
	 */
	public static function auto_color( $slug = '' ) {
		unset( $slug );

		return self::next_color();
	}

	/**
	 * @param int $submission_id Submission ID.
	 * @param int $tag_id        Tag ID.
	 * @return bool
	 */
	private static function submission_has_tag( $submission_id, $tag_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$found = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT submission_id FROM ' . self::assignments_table_name() . ' WHERE submission_id = %d AND tag_id = %d LIMIT 1',
				absint( $submission_id ),
				absint( $tag_id )
			)
		);

		return ! empty( $found );
	}

	/**
	 * Build a unique slug from a display name.
	 *
	 * @param string $name       Base name.
	 * @param int    $exclude_id Tag ID to ignore (when renaming).
	 * @return string
	 */
	private static function generate_unique_slug( $name, $exclude_id = 0 ) {
		$base = sanitize_key( sanitize_title( (string) $name ) );
		if ( '' === $base ) {
			$base = 'tag';
		}

		if ( strlen( $base ) > self::MAX_SLUG_LENGTH ) {
			$base = substr( $base, 0, self::MAX_SLUG_LENGTH );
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
	 * Whether a slug is already taken.
	 *
	 * @param string $slug       Slug to check.
	 * @param int    $exclude_id Tag ID to ignore.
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
	 * Repair duplicate slugs (keeps lowest id, renames the rest).
	 *
	 * @return int Number of rows renamed.
	 */
	public static function dedupe_slugs() {
		global $wpdb;

		$table = self::tags_table_name();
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

			array_shift( $rows ); // Keep the first row.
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

	/**
	 * @param array<string, mixed> $row Raw DB row.
	 * @return array<string, mixed>
	 */
	private static function normalize_row( array $row ) {
		return array(
			'id'    => (int) ( $row['id'] ?? 0 ),
			'slug'  => sanitize_key( (string) ( $row['slug'] ?? '' ) ),
			'name'  => self::sanitize_name( (string) ( $row['name'] ?? '' ) ),
			'color' => self::sanitize_color( (string) ( $row['color'] ?? self::DEFAULT_COLOR ) ),
		);
	}

	/**
	 * @param int                  $submission_id Submission ID.
	 * @param string               $action        added|removed.
	 * @param array<string, mixed> $tag           Tag row.
	 * @return void
	 */
	private static function log_tag_event( $submission_id, $action, array $tag ) {
		if ( ! class_exists( 'Sobiforms_Submission_Timeline' ) ) {
			return;
		}

		$actor = Sobiforms_Inbox_Actor::current();
		Sobiforms_Submission_Timeline::insert_event(
			$submission_id,
			Sobiforms_Submission_Timeline::EVENT_TAG,
			array_merge(
				array(
					'action'    => sanitize_key( $action ),
					'tag_id'    => (int) ( $tag['id'] ?? 0 ),
					'tag_name'  => (string) ( $tag['name'] ?? '' ),
					'tag_color' => (string) ( $tag['color'] ?? self::DEFAULT_COLOR ),
				),
				Sobiforms_Inbox_Actor::author_payload_fields( $actor )
			),
			Sobiforms_Inbox_Actor::timeline_user_id( $actor )
		);
	}
}
