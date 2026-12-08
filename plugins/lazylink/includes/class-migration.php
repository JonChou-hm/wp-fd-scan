<?php
/**
 * LazyLink – ThirstyAffiliates (TA) migration data layer.
 *
 * TA's core structure (thirstylink CPT + thirstylink-category taxonomy) is
 * stable across versions, so that part is hardcoded. Its click-tracking
 * table name/columns and its destination-URL postmeta key are NOT reliably
 * stable across TA versions/installs, so those are auto-detected from the
 * live schema and confirmed by the admin at runtime (see tab-import.php)
 * rather than guessed here — this is a production, revenue-earning site,
 * so a wrong guess must fail loudly, not silently redirect real traffic.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// This file queries LazyLink's own custom tables, plus ThirstyAffiliates' own
// tables (its schema, not ours) directly via $wpdb — there is no WordPress
// object-cache equivalent for arbitrary custom tables the way there is for
// posts/options. Table/column identifiers that are interpolated below and
// come from admin-submitted config ($click_table/$click_id_col/$click_date_col)
// are validated against the live DESCRIBE/SHOW TABLES output at each call
// site (see lazylink_db_table_exists()/lazylink_db_table_columns()) before
// use, not assumed safe — see the comments at each query below.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

function lazylink_ta_is_present() {
	return post_type_exists( 'thirstylink' );
}

function lazylink_ta_link_count() {
	$counts = wp_count_posts( 'thirstylink' );
	return isset( $counts->publish ) ? (int) $counts->publish : 0;
}

/**
 * Candidate DB tables that might be TA's click log — any table whose name
 * contains "click" or "thirsty"/"ta_", surfaced for the admin to confirm.
 */
function lazylink_ta_detect_click_tables() {
	global $wpdb;
	$like1 = $wpdb->esc_like( 'click' );
	$like2 = $wpdb->esc_like( 'thirsty' );

	$tables = $wpdb->get_col(
		$wpdb->prepare(
			"SHOW TABLES LIKE %s",
			'%' . $like1 . '%'
		)
	);
	$tables2 = $wpdb->get_col(
		$wpdb->prepare(
			"SHOW TABLES LIKE %s",
			'%' . $like2 . '%'
		)
	);

	return array_values( array_unique( array_merge( $tables, $tables2 ) ) );
}

/**
 * Returns the real column names of $table, or an empty array if $table
 * isn't an actual table in this database (defends against a tampered
 * POST value being interpolated into SQL as an identifier).
 */
function lazylink_db_table_columns( $table ) {
	global $wpdb;

	$real_tables = $wpdb->get_col( 'SHOW TABLES' );
	if ( ! in_array( $table, $real_tables, true ) ) {
		return array();
	}

	$cols = $wpdb->get_results( "DESCRIBE `{$table}`" );
	return wp_list_pluck( $cols, 'Field' );
}

function lazylink_db_table_exists( $table ) {
	global $wpdb;
	return in_array( $table, $wpdb->get_col( 'SHOW TABLES' ), true );
}

/**
 * Distinct postmeta keys present on thirstylink posts — used so the admin
 * can pick the real destination-URL meta key instead of us guessing it.
 *
 * Queries wp_postmeta directly by meta_key (flagged by PHPCS as a possible
 * slow query on a large postmeta table) rather than via WP_Query/get_post_meta
 * in a loop — there is no meta-key-agnostic core API for "every distinct
 * meta_key used on posts of type X", and this only runs once, on-demand, when
 * an admin opens the ThirstyAffiliates import wizard's config step.
 */
function lazylink_ta_detect_meta_keys() {
	global $wpdb;
	// One-time, on-demand admin lookup (see docblock above); no meta-key-agnostic
	// core API covers "every distinct meta_key on posts of type X". The query
	// string spans multiple lines, so both mentions of meta_key below need the
	// disable/enable pair rather than a single-line phpcs:ignore.
	// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key
	return $wpdb->get_col(
		"SELECT DISTINCT pm.meta_key FROM {$wpdb->postmeta} pm
		 INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
		 WHERE p.post_type = 'thirstylink'
		 ORDER BY pm.meta_key ASC"
	);
	// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key
}

/**
 * Best-guess destination-URL meta key and click-log table/columns for a
 * "normal" ThirstyAffiliates (3.x) install, based on the constants TA
 * itself hardcodes (Plugin_Constants::META_DATA_PREFIX . 'destination_url'
 * = '_ta_destination_url'; Plugin_Constants::LINK_CLICK_DB = 'ta_link_clicks'
 * with columns id/link_id/date_clicked). These aren't really "configurable"
 * in TA — they're fixed in its source — so most installs can auto-fill
 * from this. Still verified against the live schema before being
 * recommended (never assumed to exist), and the admin can override either
 * value in the form if their install turns out to differ (e.g. a very old
 * pre-3.0 TA version, or a heavily customized fork).
 */
function lazylink_ta_detect_defaults() {
	global $wpdb;
	$defaults = array(
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- plain return-value array key, not a WP_Query/get_posts() meta_key query arg; no query involved on this line.
		'meta_key' => '',
		'table'    => '',
		'id_col'   => '',
		'date_col' => '',
	);

	if ( in_array( '_ta_destination_url', lazylink_ta_detect_meta_keys(), true ) ) {
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- plain return-value array key, not a WP_Query/get_posts() meta_key query arg; no query involved on this line.
		$defaults['meta_key'] = '_ta_destination_url';
	}

	$candidate_table = $wpdb->prefix . 'ta_link_clicks';
	if ( lazylink_db_table_exists( $candidate_table ) ) {
		$cols = lazylink_db_table_columns( $candidate_table );
		if ( in_array( 'link_id', $cols, true ) && in_array( 'date_clicked', $cols, true ) ) {
			$defaults['table']    = $candidate_table;
			$defaults['id_col']   = 'link_id';
			$defaults['date_col'] = 'date_clicked';
		}
	}

	return $defaults;
}

function lazylink_ta_sample_meta_values( $meta_key, $limit = 5 ) {
	global $wpdb;
	if ( '' === $meta_key ) {
		return array();
	}
	return $wpdb->get_col(
		$wpdb->prepare(
			"SELECT pm.meta_value FROM {$wpdb->postmeta} pm
			 INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			 WHERE p.post_type = 'thirstylink' AND pm.meta_key = %s
			 LIMIT %d",
			$meta_key,
			$limit
		)
	);
}

/**
 * Replicates ThirstyAffiliates' Affiliate_Link::get_toggle_prop_global_value()
 * — resolves a toggle property's "global" fallback, which may itself be a
 * flat yes/no option or a per-category selection.
 *
 * @param string $toggle_prop  'no_follow' | 'new_window' | 'uncloak_link' | 'pass_query_str'.
 * @param array  $link_term_ids thirstylink-category term IDs for this link.
 */
function lazylink_ta_toggle_global_value( $toggle_prop, $link_term_ids ) {
	$global_props     = array(
		'no_follow'      => 'ta_no_follow',
		'new_window'     => 'ta_new_window',
		'uncloak_link'   => '',
		'pass_query_str' => 'ta_pass_query_str',
	);
	$global_props_cat = array(
		'no_follow'      => 'ta_no_follow_category',
		'new_window'     => 'ta_new_window_category',
		'uncloak_link'   => 'ta_category_to_uncloak',
		'pass_query_str' => 'ta_pass_query_str_category',
	);

	if ( ! array_key_exists( $toggle_prop, $global_props ) ) {
		return false;
	}

	$prop_value = ( 'uncloak_link' === $toggle_prop ) ? 'category' : get_option( $global_props[ $toggle_prop ] );

	if ( ! $prop_value ) {
		return false;
	}
	if ( 'category' !== $prop_value || ! array_key_exists( $toggle_prop, $global_props_cat ) ) {
		return 'yes' === $prop_value;
	}

	$prop_cats = maybe_unserialize( get_option( $global_props_cat[ $toggle_prop ], array() ) );
	if ( ! is_array( $prop_cats ) || empty( $prop_cats ) || empty( $link_term_ids ) ) {
		return false;
	}

	$prop_cats = array_map( 'intval', $prop_cats );
	foreach ( $link_term_ids as $tid ) {
		if ( in_array( (int) $tid, $prop_cats, true ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Replicates ThirstyAffiliates' Affiliate_Link::is() — resolves a per-link
 * toggle (raw meta value 'yes' | 'no' | 'global' | '') to a boolean,
 * falling back to the site-wide/per-category setting when 'global'.
 *
 * uncloak_link has a special rule in TA: it's entirely off, regardless of
 * per-link value, unless the 'ta_uncloak_link_per_link' master switch is on.
 */
function lazylink_ta_resolve_toggle( $toggle_prop, $raw_meta_value, $link_term_ids ) {
	if ( 'uncloak_link' === $toggle_prop && 'yes' !== get_option( 'ta_uncloak_link_per_link' ) ) {
		return false;
	}

	$prop_value = ( '' !== $raw_meta_value && null !== $raw_meta_value ) ? $raw_meta_value : 'global';

	if ( 'global' !== $prop_value ) {
		return 'yes' === $prop_value;
	}

	return lazylink_ta_toggle_global_value( $toggle_prop, $link_term_ids );
}

/**
 * All thirstylink posts with name/slug/category/destination resolved,
 * plus their fully-resolved rel/target/link_type (replicating TA's own
 * per-link -> global -> per-category fallback chain, see
 * lazylink_ta_resolve_toggle()), plus (if a click table is configured)
 * their all-time click count and last-click date.
 */
function lazylink_ta_get_links( $url_meta_key, $click_table = '', $click_id_col = '', $click_date_col = '' ) {
	$posts = get_posts(
		array(
			'post_type'      => 'thirstylink',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'ID',
			'order'          => 'ASC',
		)
	);

	$click_stats = array();
	if ( $click_table && lazylink_db_table_exists( $click_table ) ) {
		$id_cols  = lazylink_db_table_columns( $click_table );
		// $click_id_col/$click_date_col come from admin-submitted config
		// (tab-import.php) but are only interpolated into SQL once confirmed,
		// right here, to be real column names on this real table via
		// DESCRIBE — never trusted as-is. $click_table itself was already
		// confirmed a real table name via lazylink_db_table_exists() (SHOW
		// TABLES), not just cast/escaped.
		if ( in_array( $click_id_col, $id_cols, true ) && in_array( $click_date_col, $id_cols, true ) ) {
			global $wpdb;
			$rows = $wpdb->get_results(
				"SELECT `{$click_id_col}` AS pid, COUNT(*) AS cnt, MAX(`{$click_date_col}`) AS last_click
				 FROM `{$click_table}` GROUP BY `{$click_id_col}`"
			);
			foreach ( $rows as $row ) {
				$click_stats[ (int) $row->pid ] = array(
					'count'      => (int) $row->cnt,
					'last_click' => $row->last_click,
				);
			}
		}
	}

	$out = array();
	foreach ( $posts as $post ) {
		$terms       = get_the_terms( $post->ID, 'thirstylink-category' );
		$terms       = ( $terms && ! is_wp_error( $terms ) ) ? $terms : array();
		$term_ids    = wp_list_pluck( $terms, 'term_id' );
		$category    = ! empty( $terms ) ? $terms[0]->name : '';
		$destination = $url_meta_key ? get_post_meta( $post->ID, $url_meta_key, true ) : '';

		$no_follow  = lazylink_ta_resolve_toggle( 'no_follow', get_post_meta( $post->ID, '_ta_no_follow', true ), $term_ids );
		$new_window = lazylink_ta_resolve_toggle( 'new_window', get_post_meta( $post->ID, '_ta_new_window', true ), $term_ids );
		$uncloak    = lazylink_ta_resolve_toggle( 'uncloak_link', get_post_meta( $post->ID, '_ta_uncloak_link', true ), $term_ids );
		$rel_tags   = trim( (string) get_post_meta( $post->ID, '_ta_rel_tags', true ) );

		$rel_parts = array_filter( array_merge( $no_follow ? array( 'nofollow' ) : array(), preg_split( '/\s+/', $rel_tags, -1, PREG_SPLIT_NO_EMPTY ) ) );
		$rel       = implode( ' ', array_unique( $rel_parts ) );
		$target    = $new_window ? '_blank' : '';

		$out[] = array(
			'ta_id'       => $post->ID,
			'name'        => $post->post_title,
			'slug'        => $post->post_name,
			'category'    => $category,
			'destination' => (string) $destination,
			'link_type'   => $uncloak ? 'direct' : 'redirect',
			'rel'         => $rel,
			'target'      => $target,
			'created'     => $post->post_date,
			'clicks'      => isset( $click_stats[ $post->ID ] ) ? $click_stats[ $post->ID ]['count'] : 0,
			'last_click'  => isset( $click_stats[ $post->ID ] ) ? $click_stats[ $post->ID ]['last_click'] : '',
		);
	}

	return $out;
}

/**
 * Inserts a lazylink_links row for each eligible TA link and returns the
 * old-ID => new-ID map. $exclude_ids are TA post IDs to skip entirely.
 *
 * Each link's resolved rel/target (see lazylink_ta_get_links()) is stored as
 * a per-link override only when it differs from LazyLink's global Settings
 * default — most links end up with NULL (use the global default) and only
 * the exceptions (e.g. the one link with no_follow explicitly off) carry
 * an explicit override. This preserves per-link SEO-relevant attributes
 * (nofollow/sponsored/target) instead of flattening every migrated link to
 * one site-wide value.
 *
 * Also records every EXCLUDED link's TA ID (with its destination URL, kept
 * for reference though not rendered) to lazylink_ta_excluded_destinations.
 * Content conversion (see class-content-convert.php) uses this as a known-
 * exclusions list: a <ta> tag pointing at one of these has its tag removed
 * entirely — only the inner text is kept, no link — instead of being left
 * as a dead <ta> tag once ThirstyAffiliates is deactivated and can no
 * longer render it.
 */
function lazylink_ta_import_links( $ta_links, $exclude_ids ) {
	global $wpdb;
	$links_table   = $wpdb->prefix . 'lazylink_links';
	$map           = array();
	$excluded_destinations = array();
	$imported      = 0;
	$skipped       = 0;
	$default_rel   = lazylink_get_default_rel();
	$default_target = lazylink_get_default_target();

	foreach ( $ta_links as $l ) {
		if ( in_array( $l['ta_id'], $exclude_ids, true ) ) {
			$skipped++;
			if ( ! empty( $l['destination'] ) ) {
				$excluded_destinations[ $l['ta_id'] ] = esc_url_raw( $l['destination'] );
			}
			continue;
		}
		if ( empty( $l['destination'] ) || empty( $l['slug'] ) ) {
			$skipped++;
			continue;
		}

		$slug = $l['slug'];
		if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$links_table} WHERE slug = %s", $slug ) ) ) {
			$slug = $slug . '-ta' . $l['ta_id'];
		}

		$rel_override    = ( $l['rel'] !== $default_rel ) ? $l['rel'] : null;
		$target_override = ( $l['target'] !== $default_target ) ? $l['target'] : null;

		$wpdb->insert(
			$links_table,
			array(
				'name'            => $l['name'],
				'slug'            => $slug,
				'destination_url' => esc_url_raw( $l['destination'] ),
				'category'        => $l['category'],
				'link_type'       => $l['link_type'],
				'rel'             => $rel_override,
				'target'          => $target_override,
				'created_at'      => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		$map[ $l['ta_id'] ] = (int) $wpdb->insert_id;
		$imported++;
	}

	update_option( 'lazylink_ta_id_map', $map, false );
	update_option( 'lazylink_ta_excluded_destinations', $excluded_destinations, false );

	$result = array(
		'map'      => $map,
		'imported' => $imported,
		'skipped'  => $skipped,
	);

	// Persisted separately from $GLOBALS['lazylink_import_result'] so the
	// summary ("X imported, Y skipped") survives a plain page refresh, not
	// just the response right after the import runs.
	update_option(
		'lazylink_ta_import_stats',
		array(
			'imported' => $imported,
			'skipped'  => $skipped,
			'when'     => current_time( 'mysql' ),
		),
		false
	);

	return $result;
}

/**
 * Aggregates the configured TA click table into lazylink_clicks_daily for
 * the last $days days, and adds each link's all-time TA click count onto
 * its (already-zero) total_clicks counter. Raw per-click rows are never
 * imported — that's the bloat this migration exists to avoid.
 */
function lazylink_ta_seed_click_history( $click_table, $click_id_col, $click_date_col, $map, $days = 90 ) {
	if ( ! lazylink_db_table_exists( $click_table ) ) {
		return array( 'error' => 'Click table not found.' );
	}
	$cols = lazylink_db_table_columns( $click_table );
	if ( ! in_array( $click_id_col, $cols, true ) || ! in_array( $click_date_col, $cols, true ) ) {
		return array( 'error' => 'Configured columns not found on that table.' );
	}

	global $wpdb;
	$daily_table = $wpdb->prefix . 'lazylink_clicks_daily';
	$links_table = $wpdb->prefix . 'lazylink_links';
	$cutoff      = gmdate( 'Y-m-d H:i:s', strtotime( "-{$days} days" ) );

	// $click_id_col/$click_date_col/$click_table were confirmed real
	// identifiers on this real table via DESCRIBE/SHOW TABLES above, before
	// any interpolation below — never trusted as submitted.
	// Daily breakdown, last $days days.
	$daily_rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT `{$click_id_col}` AS pid, DATE(`{$click_date_col}`) AS d, COUNT(*) AS cnt
			 FROM `{$click_table}` WHERE `{$click_date_col}` >= %s
			 GROUP BY `{$click_id_col}`, DATE(`{$click_date_col}`)",
			$cutoff
		)
	);

	$days_seeded = 0;
	foreach ( $daily_rows as $row ) {
		$pid = (int) $row->pid;
		if ( ! isset( $map[ $pid ] ) ) {
			continue;
		}
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$daily_table} (link_id, date, count) VALUES (%d, %s, %d)
				 ON DUPLICATE KEY UPDATE count = count + VALUES(count)",
				$map[ $pid ],
				$row->d,
				(int) $row->cnt
			)
		);
		$days_seeded++;
	}

	// All-time totals. Same validated identifiers as the daily breakdown above.
	$total_rows = $wpdb->get_results(
		"SELECT `{$click_id_col}` AS pid, COUNT(*) AS cnt FROM `{$click_table}` GROUP BY `{$click_id_col}`"
	);
	$totals_seeded = 0;
	foreach ( $total_rows as $row ) {
		$pid = (int) $row->pid;
		if ( ! isset( $map[ $pid ] ) ) {
			continue;
		}
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$links_table} SET total_clicks = total_clicks + %d WHERE id = %d",
				(int) $row->cnt,
				$map[ $pid ]
			)
		);
		$totals_seeded++;
	}

	$result = array(
		'days_seeded'   => $days_seeded,
		'totals_seeded' => $totals_seeded,
	);

	// Persisted so the summary survives a page refresh, and so the "already
	// seeded" guard in the ta_seed_clicks handler has something to check —
	// this aggregation is additive (count = count + ..., total_clicks =
	// total_clicks + ...), so re-running it would double-count clicks.
	update_option(
		'lazylink_ta_seed_stats',
		array(
			'days_seeded'   => $days_seeded,
			'totals_seeded' => $totals_seeded,
			'when'          => current_time( 'mysql' ),
		),
		false
	);

	return $result;
}
