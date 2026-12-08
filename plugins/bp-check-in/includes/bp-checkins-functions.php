<?php
/**
 * BuddyPress Check In plugin functions file.
 *
 * @link       https://wbcomdesigns.com/
 * @since      1.0.0
 *
 * @package    BuddyPress Check In
 * @subpackage BuddyPress Check In/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Determine whether check-in assets (JS/CSS) should be enqueued.
 *
 * This helper checks if the current context matches any conditions where
 * check-in functionality is expected to be used — such as BuddyPress components,
 * specific shortcodes, or post types. It is used to conditionally load
 * plugin styles and scripts only when needed.
 *
 * Override the logic via the 'bpchk_enqueue_checkins_assets' filter.
 *
 * @since 1.0.0
 *
 * @param WP_Post $post              The current global post object.
 * @param string  $checkin_tab_slug The sanitized slug of the check-in tab.
 * @param string  $current_component The current BuddyPress component (e.g., 'activity').
 *
 * @return bool Whether to enqueue the check-in plugin assets.
 */
function bpchk_enqueue_checkins_assets( $post, $checkin_tab_slug, $current_component ) {
	$request_uri = filter_input( INPUT_SERVER, 'REQUEST_URI', FILTER_SANITIZE_URL );

	$should_enqueue = (
		bp_is_groups_component()
		|| bp_is_activity_component()
		|| bp_is_profile_component()
		|| ( $request_uri && false !== strpos( $request_uri, $checkin_tab_slug ) )
		|| ( isset( $post->post_content ) && has_shortcode( $post->post_content, 'activity-listing' ) )
		|| ( isset( $post->post_content ) && ( has_shortcode( $post->post_content, 'bppfa_postform' ) || has_block( 'bppfa/postform', $post ) ) )
		|| ( is_single() && 'business' === get_post_type() )
		|| 'activity' === $current_component
	);

	/**
	 * Filter whether to enqueue checkin styles.
	 *
	 * @param bool   $should_enqueue       Final result of checkin style logic.
	 * @param object $post                 The current post object.
	 * @param string $checkin_tab_slug     Slug for checkin tab.
	 * @param string $current_component    Current BuddyPress component.
	 */
	return apply_filters( 'bpchk_enqueue_checkins_assets', $should_enqueue, $post, $checkin_tab_slug, $current_component );
}

/**
 * Slug of the member profile Check-ins tab.
 *
 * Built from the tab name. Falls back to 'check-ins' when the name has no
 * slug-safe characters (empty, spaces, '!!!'), since an empty slug makes
 * BuddyPress refuse the tab and matches every URL in the asset check.
 *
 * @since 2.5.2
 *
 * @return string
 */
function bpchk_checkin_tab_slug() {
	global $bpchk_globals;
	$slug = sanitize_title( isset( $bpchk_globals->tab_name ) ? (string) $bpchk_globals->tab_name : '' );

	/**
	 * Filter the member profile Check-ins tab slug.
	 *
	 * @param string $slug Tab slug.
	 */
	return apply_filters( 'bpchk_member_profile_checkin_tab_slug', '' !== $slug ? $slug : 'check-ins' );
}

/**
 * Validate a latitude/longitude pair.
 *
 * A plain is_numeric() check accepts values such as '1e400', which cast to INF and
 * were stored and printed in map links. A pair is valid only when both parts
 * are finite numbers inside the map range and the pair is not exactly 0,0
 * (the value a check-in without a pin carries).
 *
 * @since 2.5.2
 *
 * @param mixed $lat Latitude.
 * @param mixed $lng Longitude.
 * @return array|null array( float $lat, float $lng ), or null when invalid.
 */
function bpchk_valid_coords( $lat, $lng ) {
	$coords = array();
	foreach ( array( $lat, $lng ) as $value ) {
		if ( is_string( $value ) ) {
			$value = trim( $value );
		}
		if ( ! is_numeric( $value ) || ! is_finite( (float) $value ) ) {
			return null;
		}
		$coords[] = (float) $value;
	}

	if ( abs( $coords[0] ) > 90 || abs( $coords[1] ) > 180 || ( 0.0 === $coords[0] && 0.0 === $coords[1] ) ) {
		return null;
	}

	return $coords;
}

/**
 * A group's URL on BuddyPress 12+, older BuddyPress and BuddyBoss.
 *
 * Tests the functions, not the version: bp_get_group_url() exists only in
 * BuddyPress 12+, bp_get_group_permalink() only in BuddyBoss and BuddyPress
 * before 12 (BuddyPress 12+ keeps it in deprecated files a fresh install lacks).
 *
 * @since 2.5.2
 *
 * @param BP_Groups_Group|int $group Group object or ID.
 * @return string Group URL, empty when neither function exists.
 */
function bpchk_get_group_url( $group ) {
	if ( function_exists( 'bp_get_group_url' ) ) {
		return bp_get_group_url( $group );
	}
	if ( function_exists( 'bp_get_group_permalink' ) ) {
		return bp_get_group_permalink( $group );
	}
	return '';
}

/**
 * Whether a viewer may see a check-in's place: the same rule as reading its activity.
 *
 * Covers group access and spam (BuddyPress), plus per-post privacy (onlyme, friends,
 * loggedin) on BuddyBoss. Same rule as Pro's bpchkpro_get_fav_places_page().
 *
 * @since 2.5.2
 *
 * @param object $activity Activity row (BP_Activity_Activity or a bp_activity_get_specific() row).
 * @param int    $user_id  Viewer, 0 when logged out.
 * @return bool
 */
function bpchk_user_can_see_activity( $activity, $user_id ) {
	if ( function_exists( 'bb_activity_user_can_view' ) ) {
		// Pass the ID: bp_activity_get_specific() rows are stdClass, which this function would cast to activity 1.
		$can = bb_activity_user_can_view( (int) $activity->id, $user_id );
	} elseif ( function_exists( 'bp_activity_user_can_read' ) ) {
		$can = bp_activity_user_can_read( $activity, $user_id );
	} else {
		return empty( $activity->hide_sitewide ) && empty( $activity->is_spam );
	}

	// hide_sitewide outside a group keeps a post out of public streams: only its author and moderators.
	return $can && ( empty( $activity->hide_sitewide ) || 'groups' === $activity->component || ( $user_id && (int) $activity->user_id === (int) $user_id ) || bp_current_user_can( 'bp_moderate' ) );
}

/**
 * A member's saved check-in places the current viewer may see, newest first.
 *
 * Spam check-ins are hidden from everyone. The member and moderators get every
 * other place, including ones whose activity was deleted, so they can remove them.
 * Anyone else gets only places whose activity exists and passes
 * bpchk_user_can_see_activity(). Feeds the profile tab count and the tab list, so
 * the two always agree.
 *
 * @since 2.5.2
 *
 * @param int $user_id Member whose places to read.
 * @return array[] Places as stored in bpchk_fav_places, newest first.
 */
function bpchk_get_visible_fav_places( $user_id ) {
	static $visible = array();

	$user_id  = (int) $user_id;
	$viewer   = (int) bp_loggedin_user_id();
	$sees_all = $viewer === $user_id || bp_current_user_can( 'bp_moderate' );

	// The list cannot change during a page load, so one lookup per member and viewer serves the tab count and the list.
	$key = $user_id . ':' . $viewer;
	if ( isset( $visible[ $key ] ) ) {
		return $visible[ $key ];
	}

	$places  = get_user_meta( $user_id, 'bpchk_fav_places', true );
	$places  = is_array( $places ) ? array_reverse( $places ) : array();
	$ids     = array_values( array_unique( array_filter( array_map( 'absint', wp_list_pluck( $places, 'activity_id' ) ) ) ) );
	$matched = array();
	// A place is listed only while its activity still exists and is not spam (a deleted or spam post leaves a row with no date or link). 1000 ids per query keeps the IN() list bounded; the member and moderators see every such place, anyone else only those they may read.
	foreach ( array_chunk( $ids, 1000 ) as $chunk ) {
		$found = bp_activity_get_specific(
			array(
				'activity_ids'      => $chunk,
				'display_comments'  => false,
				'spam'              => 'ham_only',
				'update_meta_cache' => false,
			)
		);
		foreach ( (array) $found['activities'] as $activity ) {
			if ( $sees_all || bpchk_user_can_see_activity( $activity, $viewer ) ) {
				$matched[ (int) $activity->id ] = true;
			}
		}
	}

	$visible[ $key ] = array_values(
		array_filter(
			$places,
			function ( $place ) use ( $matched ) {
				return isset( $matched[ (int) ( $place['activity_id'] ?? 0 ) ] );
			}
		)
	);
	return $visible[ $key ];
}

/**
 * Whether the member profile Check-ins tab is on.
 *
 * Check-ins are activity posts, so the tab needs the Activity component and the
 * "Show the Check-ins tab" setting. The profile tab and the admin-bar link both
 * ask this one question, so they can never disagree.
 *
 * @since 2.5.2
 *
 * @return bool
 */
function bpchk_checkin_tab_enabled() {
	global $bpchk_globals;
	return bp_is_active( 'activity' ) && ! ( isset( $bpchk_globals->tab_visibility ) && '1' !== $bpchk_globals->tab_visibility );
}

/**
 * Label of the member profile Check-ins tab.
 *
 * The default name is stored in English because the tab slug is built from it;
 * it is translated here, at display time.
 *
 * @since 2.5.2
 *
 * @return string
 */
function bpchk_checkin_tab_name() {
	global $bpchk_globals;
	return 'Check-ins' === $bpchk_globals->tab_name ? __( 'Check-ins', 'bp-check-in' ) : $bpchk_globals->tab_name;
}

/**
 * Normalize a legacy toggle option value to the canonical '1' (on) / '' (off).
 *
 * The 2.5.0 card-panel admin UI and the public renderers only honor the literal
 * string '1' as "enabled". Installs configured on older versions stored other
 * truthy strings ( 'all_members', 'yes', 'on', 1, true ) which would otherwise
 * now read as OFF. This helper maps any legacy truthy value to '1' and any falsy
 * value ( '', '0', 0, false, null ) to '' so the migration and the read path
 * always agree on what "enabled" means.
 *
 * @since 2.5.0
 *
 * @param mixed $value Stored toggle value.
 * @return string '1' when enabled, '' when disabled.
 */
function bpchk_normalize_toggle_value( $value ) {
	if ( is_string( $value ) ) {
		$value = trim( $value );
	}

	// Explicit "off" values.
	if ( '' === $value || '0' === $value || 0 === $value || false === $value || null === $value ) {
		return '';
	}

	// Any other non-empty value ( '1', 1, true, 'yes', 'on', 'all_members', ... ) is "on".
	return '1';
}

/**
 * One-time upgrade routine: migrate legacy check-in option values.
 *
 * Runs once per version bump, gated by the stored `bpchk_db_version` option so it
 * executes a single time after an upgrade. The 2.5.0 card-panel migration changed
 * the accepted toggle values to the literal '1'; sites configured on older
 * versions stored other truthy strings ( 'all_members', 'yes', 'on', ... ) in
 * `bpchk_general_settings`, which the new UI/front-end read as OFF. This maps
 * those legacy values to '1' so upgraded sites keep their configured Check-ins tab
 * and profile location field instead of silently losing them.
 *
 * @since 2.5.0
 *
 * @return void
 */
function bpchk_maybe_upgrade() {
	$stored_version = get_option( 'bpchk_db_version', '' );

	// Already migrated to the current version; nothing to do.
	if ( BPCHK_PLUGIN_VERSION === $stored_version ) {
		return;
	}

	$settings = bp_get_option( 'bpchk_general_settings' );

	if ( is_array( $settings ) ) {
		$changed = false;

		foreach ( array( 'tab_visibility', 'enable_location_field' ) as $bpchk_key ) {
			if ( array_key_exists( $bpchk_key, $settings ) ) {
				$normalized = bpchk_normalize_toggle_value( $settings[ $bpchk_key ] );
				if ( $normalized !== $settings[ $bpchk_key ] ) {
					$settings[ $bpchk_key ] = $normalized;
					$changed                = true;
				}
			}
		}

		if ( $changed ) {
			bp_update_option( 'bpchk_general_settings', $settings );
		}
	}

	update_option( 'bpchk_db_version', BPCHK_PLUGIN_VERSION );
}
// Priority 9 so the migration runs before bpchk_plugin_init() (priority 10)
// rebuilds the globals object on the same request.
add_action( 'bp_loaded', 'bpchk_maybe_upgrade', 9 );
