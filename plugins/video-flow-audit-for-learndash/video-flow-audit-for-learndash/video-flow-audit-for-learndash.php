<?php
/**
 * Plugin Name:       Video Flow Audit for LearnDash
 * Plugin URI:        https://wpvideoflow.com/video-flow-audit-for-learndash/
 * Description:       Audit LearnDash course videos and images and identify configuration and usage issues.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      8.0
 * Author:            Bekk Digital Studio
 * Author URI:        https://wpvideoflow.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       video-flow-audit-for-learndash
 */

defined( 'ABSPATH' ) || exit;

define( 'VFLDAUDIT_VERSION', '1.0.0' );
define( 'VFLDAUDIT_PLUGIN_FILE', __FILE__ );
define( 'VFLDAUDIT_MENU_SLUG', 'learndash-video-flow-audit' );

require_once plugin_dir_path( __FILE__ ) . 'includes/compat.php';

// Why the plugin is idle (companion active / LearnDash missing): one line in
// its own row on the Plugins screen, never an admin notice.
add_filter( 'plugin_row_meta', 'vfldaudit_plugin_row_meta', 10, 2 );

// The commercial "Video Flow for LearnDash" already includes this audit view
// (and a full Course Media manager). When it is active, stay completely
// dormant — don't load Core, don't register a menu.
if ( vfldaudit_companion_plugin_active() ) {
	return;
}

require_once plugin_dir_path( __FILE__ ) . 'lib/video-flow-core/video-flow-core.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/adapters/learndash.php';

if ( is_admin() ) {
	require_once plugin_dir_path( __FILE__ ) . 'includes/admin-audit-page.php';
}

/**
 * Register the "Course Media Audit" screen under the LearnDash LMS menu.
 */
add_action(
	'admin_menu',
	function () {
		$hook = add_submenu_page(
			'learndash-lms',
			__( 'Video Flow Audit for LearnDash', 'video-flow-audit-for-learndash' ),
			__( 'Course Media Audit', 'video-flow-audit-for-learndash' ),
			'manage_options',
			VFLDAUDIT_MENU_SLUG,
			'vfldaudit_render_page'
		);
		if ( $hook ) {
			$GLOBALS['vfldaudit_page_hook'] = $hook;
		}
	},
	99
);

/*
|--------------------------------------------------------------------------
| Scan cache invalidation
|--------------------------------------------------------------------------
*
* Core caches each course's video and image list for 5 minutes. With shared
* course steps one lesson/topic belongs to several courses, so a change to it
* must refresh every one of them — including a course it was just removed
* from, and the courses of a step that is being deleted (its meta is gone by
* the time `deleted_post` fires). Both are remembered beforehand.
*/

// Courses a lesson / topic belonged to just before it was saved or deleted
// (post ID => course IDs).
$GLOBALS['vfldaudit_step_courses_before_save'] = array();

/**
 * Remember a step's courses before it is saved or deleted.
 *
 * @param int $post_id Post about to be updated / deleted.
 */
function vfldaudit_remember_step_courses( $post_id ): void {
	if ( in_array( get_post_type( (int) $post_id ), array( 'sfwd-lessons', 'sfwd-topic' ), true ) ) {
		$GLOBALS['vfldaudit_step_courses_before_save'][ (int) $post_id ] = vfldaudit_ld_step_course_ids( (int) $post_id );
	}
}
add_action( 'pre_post_update', 'vfldaudit_remember_step_courses' );
add_action( 'before_delete_post', 'vfldaudit_remember_step_courses' );

/**
 * Bust the video + image caches of every course a saved / deleted course,
 * lesson or topic belongs to, and the course-list roll-up.
 *
 * @param int $post_id Saved / deleted post ID.
 */
function vfldaudit_bust_scan_caches( $post_id ): void {
	$post_id = (int) $post_id;
	if ( ! function_exists( 'vfldaudit_core_invalidate_course_counts_cache' ) ) {
		return;
	}

	$type       = get_post_type( $post_id );
	$remembered = $GLOBALS['vfldaudit_step_courses_before_save'][ $post_id ] ?? null;
	unset( $GLOBALS['vfldaudit_step_courses_before_save'][ $post_id ] );

	if ( 'sfwd-courses' === $type ) {
		$courses = array( $post_id );
	} elseif ( in_array( $type, array( 'sfwd-lessons', 'sfwd-topic' ), true ) ) {
		$courses = array_merge( vfldaudit_ld_step_course_ids( $post_id ), (array) $remembered );
	} elseif ( null !== $remembered ) {
		// A step that was just deleted: the post and its meta are gone.
		$courses = $remembered;
	} else {
		return;
	}

	foreach ( array_unique( array_filter( array_map( 'intval', $courses ) ) ) as $course_id ) {
		delete_transient( 'vfldaudit_course_videos_' . $course_id );
		delete_transient( vfldaudit_core_course_images_cache_key( $course_id ) );
	}
	vfldaudit_core_invalidate_course_counts_cache();
}
add_action( 'save_post', 'vfldaudit_bust_scan_caches' );
add_action( 'deleted_post', 'vfldaudit_bust_scan_caches' );
add_action( 'trashed_post', 'vfldaudit_bust_scan_caches' );
add_action( 'untrashed_post', 'vfldaudit_bust_scan_caches' );

/**
 * Invalidate every cached course image list when a Media Library item
 * changes (alt text, delete) — one image may be used in many courses. Bumps
 * the version that Core puts in every image cache key, which also works with
 * a persistent object cache (where transients never reach wp_options); the
 * old entries simply expire. A microsecond timestamp instead of old + 1, so
 * two concurrent bumps can never write the same version.
 */
function vfldaudit_bust_image_caches(): void {
	update_option( 'vfldaudit_course_images_cache_ver', (int) ( microtime( true ) * 1000000 ), false );
}
add_action( 'edit_attachment', 'vfldaudit_bust_image_caches' );
add_action( 'delete_attachment', 'vfldaudit_bust_image_caches' );
