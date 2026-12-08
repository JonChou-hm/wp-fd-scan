<?php
/**
 * LearnDash adapter for Video Flow Core.
 *
 * Teaches the LMS-agnostic Core scanner about LearnDash's course hierarchy:
 *
 *   Course (post_type=sfwd-courses)
 *   └─ Lesson (post_type=sfwd-lessons)
 *      └─ Topic (post_type=sfwd-topic)
 *
 * With "Shared course steps" on, one lesson/topic can belong to several
 * courses: the structure lives in each course's step tree, and a step only
 * carries one `ld_course_<course_id>` meta row per course. Everything here
 * reads LearnDash's own step API, so both modes are handled.
 *
 * The built-in lesson/topic video ("Video Progression") lives in the post's
 * settings array (`_sfwd-lessons` / `_sfwd-topic` meta) and is read via
 * learndash_get_setting(). "Materials" is an HTML field in the same array.
 *
 * Read-only: nothing in this file writes to the database. LearnDash's step
 * API (learndash_course_get_children_of_step() and friends,
 * learndash_get_courses_for_step()) is deliberately NOT used: it rebuilds and
 * saves step meta on read. The step tree is read from stored meta instead.
 *
 * @package VideoFlowAuditForLearnDash
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'plugins_loaded',
	function () {
		if ( ! defined( 'LEARNDASH_VERSION' ) || ! function_exists( 'vfldaudit_core_register_lms_adapter' ) ) {
			return;
		}

		vfldaudit_core_register_lms_adapter(
			'learndash',
			array(
				'label'                => 'LearnDash',
				'course_post_type'     => 'sfwd-courses',
				'content_post_types'   => array( 'sfwd-lessons', 'sfwd-topic' ),
				'get_content_post_ids' => 'vfldaudit_ld_content_post_ids',
				'resolve_course_id'    => 'vfldaudit_ld_resolve_course_id',
				'get_used_in_label'    => 'vfldaudit_ld_used_in_label',
				'list_course_ids'      => 'vfldaudit_ld_list_course_ids',
				'get_video_field_text' => 'vfldaudit_ld_video_field_text',
				'get_attachment_ids'   => 'vfldaudit_ld_material_attachment_ids',
			)
		);
	},
	// After Core's own loader (plugins_loaded priority 3).
	5
);

/**
 * Lessons and topics of a course in curriculum order (each lesson followed
 * by its topics), lessons shared with other courses included.
 *
 * Read straight from the course's stored step tree (`ld_course_steps` meta,
 * `steps.h`). LearnDash's own step API is deliberately not used: when the
 * tree is missing, legacy or marked dirty, its loader rebuilds and saves
 * `ld_course_steps` / `_ld_course_steps_count`, which this read-only plugin
 * must never do. When the stored tree cannot be trusted (none yet, or dirty
 * without shared steps — see vfldaudit_ld_stored_lesson_tree()), the steps
 * are found from their own course links instead
 * (vfldaudit_ld_linked_step_ids()).
 *
 * @return int[]
 */
function vfldaudit_ld_content_post_ids( int $course_id ): array {
	$tree = vfldaudit_ld_stored_lesson_tree( $course_id );
	if ( null === $tree ) {
		return vfldaudit_ld_linked_step_ids( $course_id );
	}

	$ids = array();
	foreach ( $tree as $lesson_id => $children ) {
		$ids[] = (int) $lesson_id;
		if ( is_array( $children ) && isset( $children['sfwd-topic'] ) && is_array( $children['sfwd-topic'] ) ) {
			foreach ( array_keys( $children['sfwd-topic'] ) as $topic_id ) {
				$ids[] = (int) $topic_id;
			}
		}
	}

	// A stored tree can be stale (steps deleted since): keep live steps only.
	return array_values(
		array_filter(
			array_unique( $ids ),
			static function ( int $id ): bool {
				return $id > 0 && in_array( get_post_type( $id ), array( 'sfwd-lessons', 'sfwd-topic' ), true );
			}
		)
	);
}

/**
 * The lessons level of a course's stored step tree (`ld_course_steps` meta,
 * `steps.h.sfwd-lessons`), or null when it cannot be trusted as-is:
 * - no tree stored yet, or an empty one;
 * - the tree is marked dirty (`ld_course_steps_dirty`) while shared course
 *   steps are off — LearnDash would rebuild it from the steps' own
 *   `course_id` / `lesson_id` meta, which is what the fallback reads.
 * With shared steps on, LearnDash's rebuild of a dirty tree only drops steps
 * that no longer exist, which vfldaudit_ld_content_post_ids() also does, so
 * the stored tree is used.
 *
 * @return array<int|string,mixed>|null
 */
function vfldaudit_ld_stored_lesson_tree( int $course_id ): ?array {
	$meta = get_post_meta( $course_id, 'ld_course_steps', true );
	if ( ! is_array( $meta ) || empty( $meta['steps']['h']['sfwd-lessons'] ) || ! is_array( $meta['steps']['h']['sfwd-lessons'] ) ) {
		return null;
	}

	$dirty = get_post_meta( $course_id, 'ld_course_steps_dirty', true );
	if ( is_scalar( $dirty ) && absint( $dirty ) === $course_id && ! vfldaudit_ld_shared_steps_enabled() ) {
		return null;
	}

	return $meta['steps']['h']['sfwd-lessons'];
}

/**
 * Is LearnDash's "Shared course steps" setting on? Read from the option
 * directly (no LearnDash API, see the file header).
 */
function vfldaudit_ld_shared_steps_enabled(): bool {
	$settings = get_option( 'learndash_settings_courses_management_display', array() );
	return is_array( $settings ) && 'yes' === ( $settings['course_builder_shared_steps'] ?? '' );
}

/**
 * Fallback for a course without a trustworthy stored step tree: lessons and
 * topics that link themselves to the course (`ld_course_<id>` with shared
 * steps, or the legacy `course_id` meta), lessons by menu order, each
 * followed by its topics (legacy `lesson_id` meta); unplaced topics go last.
 *
 * @return int[]
 */
function vfldaudit_ld_linked_step_ids( int $course_id ): array {
	$steps = get_posts(
		array(
			'post_type'      => array( 'sfwd-lessons', 'sfwd-topic' ),
			'post_status'    => array( 'publish', 'draft', 'private', 'future', 'pending' ),
			'posts_per_page' => -1,
			'orderby'        => array(
				'menu_order' => 'ASC',
				'ID'         => 'ASC',
			),
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- scoped to one course's steps, fallback only.
			'meta_query'     => array(
				'relation' => 'OR',
				array(
					'key'   => 'ld_course_' . $course_id,
					'value' => (string) $course_id,
				),
				array(
					'key'   => 'course_id',
					'value' => (string) $course_id,
				),
			),
		)
	);

	$lessons = array();
	$topics  = array();
	foreach ( $steps as $step ) {
		if ( 'sfwd-lessons' === $step->post_type ) {
			$lessons[] = (int) $step->ID;
		} else {
			$parent                    = get_post_meta( $step->ID, 'lesson_id', true );
			$topics[ (int) $step->ID ] = is_scalar( $parent ) ? (int) $parent : 0;
		}
	}

	$ids = array();
	foreach ( $lessons as $lesson_id ) {
		$ids[] = $lesson_id;
		foreach ( $topics as $topic_id => $parent ) {
			if ( $parent === $lesson_id ) {
				$ids[] = $topic_id;
				unset( $topics[ $topic_id ] );
			}
		}
	}

	return array_merge( $ids, array_keys( $topics ) );
}

/**
 * Every course a lesson/topic belongs to, for cache invalidation: the
 * `ld_course_<id>` meta rows of shared steps plus the legacy `course_id`
 * meta. These are the same rows learndash_get_courses_for_step() reads, but
 * that function also *writes* (it repairs missing rows), so it must not be
 * called from this read-only plugin.
 *
 * @return int[]
 */
function vfldaudit_ld_step_course_ids( int $post_id ): array {
	$course_ids = array();
	foreach ( array_keys( (array) get_post_meta( $post_id ) ) as $key ) {
		if ( preg_match( '/^ld_course_(\d+)$/', (string) $key, $m ) ) {
			$course_ids[] = (int) $m[1];
		}
	}

	$legacy = get_post_meta( $post_id, 'course_id', true );
	if ( is_scalar( $legacy ) && (int) $legacy > 0 ) {
		$course_ids[] = (int) $legacy;
	}

	return array_values( array_unique( array_filter( $course_ids ) ) );
}

/**
 * The course a lesson/topic belongs to — the lowest course ID when it is
 * shared, for a stable answer (0 if unknown).
 */
function vfldaudit_ld_resolve_course_id( int $post_id ): int {
	if ( 'sfwd-courses' === get_post_type( $post_id ) ) {
		return $post_id;
	}
	$course_ids = array();
	foreach ( array_keys( (array) get_post_meta( $post_id ) ) as $key ) {
		if ( preg_match( '/^ld_course_(\d+)$/', (string) $key, $m ) ) {
			$course_ids[] = (int) $m[1];
		}
	}
	if ( $course_ids ) {
		return (int) min( $course_ids );
	}

	// Legacy (non-shared steps) link.
	$legacy = get_post_meta( $post_id, 'course_id', true );
	return is_scalar( $legacy ) ? (int) $legacy : 0;
}

/**
 * "Course → Lesson" (or "Course → Lesson → Topic") for the "Used in" column.
 * Uses the stored titles: get_the_title() would run wptexturize and turn
 * " - " into "&#8211;", which then double-escapes in the admin UI.
 */
function vfldaudit_ld_used_in_label( int $post_id, int $course_id ): string {
	$course_title = $course_id ? (string) get_post_field( 'post_title', $course_id ) : '';
	if ( $post_id === $course_id ) {
		return $course_title;
	}

	$parts = array( $course_title );
	if ( $course_id && 'sfwd-topic' === get_post_type( $post_id ) ) {
		$lesson_id = vfldaudit_ld_topic_lesson_id( $course_id, $post_id );
		if ( $lesson_id > 0 ) {
			$parts[] = (string) get_post_field( 'post_title', $lesson_id );
		}
	}
	$parts[] = (string) get_post_field( 'post_title', $post_id );

	return implode(
		' → ',
		array_filter(
			$parts,
			static function ( string $part ): bool {
				return '' !== $part;
			}
		)
	);
}

/**
 * The lesson a topic sits under in a course, from the stored step tree
 * when it can be trusted (vfldaudit_ld_stored_lesson_tree()), else the
 * legacy `lesson_id` meta. 0 if unknown.
 */
function vfldaudit_ld_topic_lesson_id( int $course_id, int $topic_id ): int {
	$tree = vfldaudit_ld_stored_lesson_tree( $course_id );
	if ( null !== $tree ) {
		foreach ( $tree as $lesson_id => $children ) {
			if ( is_array( $children ) && isset( $children['sfwd-topic'] ) && is_array( $children['sfwd-topic'] ) && array_key_exists( $topic_id, $children['sfwd-topic'] ) ) {
				return (int) $lesson_id;
			}
		}
	}
	$legacy = get_post_meta( $topic_id, 'lesson_id', true );
	return is_scalar( $legacy ) ? (int) $legacy : 0;
}

/**
 * All LearnDash course IDs, by title, optionally filtered by author.
 *
 * @return int[]
 */
function vfldaudit_ld_list_course_ids( int $author_id = 0 ): array {
	$args = array(
		'post_type'      => 'sfwd-courses',
		'posts_per_page' => -1,
		'post_status'    => array( 'publish', 'draft', 'private', 'future' ),
		'fields'         => 'ids',
		'orderby'        => 'title',
		'order'          => 'ASC',
	);
	if ( $author_id > 0 ) {
		$args['author'] = $author_id;
	}
	return array_values( array_filter( array_map( 'intval', (array) get_posts( $args ) ) ) );
}

/**
 * Raw value of LearnDash's built-in lesson/topic video field. Returned even
 * when Video Progression is switched off, so the inventory covers every
 * stored video.
 *
 * @return string[]
 */
function vfldaudit_ld_video_field_text( WP_Post $post ): array {
	if ( ! in_array( $post->post_type, array( 'sfwd-lessons', 'sfwd-topic' ), true ) ) {
		return array();
	}

	// Read the settings array directly: learndash_get_setting() can write
	// (it migrates some legacy course settings on read).
	$settings = get_post_meta( $post->ID, '_' . $post->post_type, true );
	$url      = is_array( $settings ) ? ( $settings[ $post->post_type . '_lesson_video_url' ] ?? '' ) : '';
	return is_scalar( $url ) && '' !== trim( (string) $url ) ? array( (string) $url ) : array();
}

/*
|--------------------------------------------------------------------------
| MATERIALS — LearnDash's "Materials" setting (course / lesson / topic)
|--------------------------------------------------------------------------
*
* An HTML field in the post's settings array (`_<post_type>` meta →
* `<post_type>_<course|lesson|topic>_materials`), shown only while
* `…_materials_enabled` is 'on'. Files are linked in that HTML, not attached
* by ID, so they are resolved from their URLs.
*/

/** Short name LearnDash uses in the materials setting keys. */
const VFLDAUDIT_MATERIALS_SHORT = array(
	'sfwd-courses' => 'course',
	'sfwd-lessons' => 'lesson',
	'sfwd-topic'   => 'topic',
	'sfwd-quiz'    => 'quiz',
);

/**
 * The post's Materials HTML, or '' when it has none or Materials are off.
 */
function vfldaudit_ld_materials_html( WP_Post $post ): string {
	$short = VFLDAUDIT_MATERIALS_SHORT[ $post->post_type ] ?? '';
	if ( '' === $short ) {
		return '';
	}
	$settings = get_post_meta( $post->ID, '_' . $post->post_type, true );
	if ( ! is_array( $settings ) || 'on' !== ( $settings[ $post->post_type . '_' . $short . '_materials_enabled' ] ?? '' ) ) {
		return '';
	}
	$html = $settings[ $post->post_type . '_' . $short . '_materials' ] ?? '';
	return is_string( $html ) ? $html : '';
}

/**
 * The Media Library attachment a link in Materials points at, or 0. Matches
 * the uploads path on a root-relative link or one of this site's own host
 * names (home / site / uploads host and its www / non-www form); links to
 * other sites give 0. A sized variant resolves to its original. Cached per
 * request.
 */
function vfldaudit_ld_material_url_to_attachment_id( string $url ): int {
	static $base  = null;
	static $path  = null;
	static $hosts = array();
	static $found = array();
	if ( null === $base ) {
		$base = rtrim( (string) wp_get_upload_dir()['baseurl'], '/' );
		$path = rtrim( (string) wp_parse_url( $base, PHP_URL_PATH ), '/' ) . '/';
		foreach ( array( $base, home_url(), site_url() ) as $own ) {
			$host = strtolower( (string) wp_parse_url( $own, PHP_URL_HOST ) );
			if ( '' !== $host ) {
				$hosts[ $host ] = true;
				$hosts[ 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : 'www.' . $host ] = true;
			}
		}
	}
	if ( isset( $found[ $url ] ) ) {
		return $found[ $url ];
	}

	$host     = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
	$url_path = (string) wp_parse_url( $url, PHP_URL_PATH );
	$id       = 0;
	if ( ( '' === $host || isset( $hosts[ $host ] ) ) && '/' !== $path && 0 === stripos( $url_path, $path ) ) {
		$id = vfldaudit_core_image_src_to_attachment_id( '', $base . '/' . rawurldecode( substr( $url_path, strlen( $path ) ) ) );
	}
	$found[ $url ] = $id;
	return $id;
}

/**
 * Media Library attachments linked or shown in the post's Materials — the
 * Core image scanner's `get_attachment_ids` callback (images are listed,
 * other files counted). External links are ignored.
 *
 * @return int[]
 */
function vfldaudit_ld_material_attachment_ids( WP_Post $post ): array {
	$html = vfldaudit_ld_materials_html( $post );
	if ( '' === $html ) {
		return array();
	}

	$ids = array();
	if ( preg_match_all( '/\bwp-image-(\d+)\b/', $html, $m ) ) {
		$ids = array_map( 'intval', $m[1] );
	}
	// A protected-materials link (?vfld_material=<id>) left behind by the
	// companion plugin still points at a real attachment.
	if ( preg_match_all( '/[?&](?:amp;|#0?38;)?vfld_material=(\d+)/', $html, $m ) ) {
		$ids = array_merge( $ids, array_map( 'intval', $m[1] ) );
	}
	if ( preg_match_all( '/\b(?:href|src)=["\']([^"\']+)["\']/i', $html, $m ) ) {
		foreach ( $m[1] as $url ) {
			$ids[] = vfldaudit_ld_material_url_to_attachment_id( html_entity_decode( $url ) );
		}
	}

	// Only real attachments (a wp-image-N class may point at any post).
	return array_values(
		array_filter(
			array_unique( $ids ),
			static function ( $id ) {
				return $id > 0 && 'attachment' === get_post_type( $id );
			}
		)
	);
}
